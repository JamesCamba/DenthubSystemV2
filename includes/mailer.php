<?php
/**
 * Denthub Dental Clinic - Email Mailer Service
 * Handles all email sending functionality
 */

require_once __DIR__ . '/config.php';

// Composer's vendor folder is not present in every environment (for example a
// fresh local checkout). HTTP API drivers still work; only the SMTP fallback
// needs PHPMailer, so a missing vendor folder must not fatal the page.
$dhPhpMailerBase = __DIR__ . '/../vendor/phpmailer/phpmailer/src';
if (is_file($dhPhpMailerBase . '/PHPMailer.php')) {
    require_once $dhPhpMailerBase . '/PHPMailer.php';
    require_once $dhPhpMailerBase . '/SMTP.php';
    require_once $dhPhpMailerBase . '/Exception.php';
}

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class Mailer {
    private $mail;
    private $driver;
    private $apiKey;
    private $fromEmail;
    private $fromName;
    
    public function __construct() {
        if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
            $this->mail = new PHPMailer(true);
        } else {
            // Placeholder so the existing try/catch fallbacks return false
            // instead of raising a fatal error.
            $this->mail = new class {
                public $Subject = '';
                public $Body = '';
                public $AltBody = '';
                public $ErrorInfo = '';
                public function clearAddresses() {}
                public function addAddress($address, $name = '') {}
                public function isHTML($isHtml = true) {}
                public function send() { throw new \Exception('PHPMailer is not installed'); }
            };
        }
        
        // Decide how to send mail:
        // - 'maileroo' (HTTP API, works on free hosting; simple setup - RECOMMENDED for free tier)
        // - 'sendgrid' (HTTP API, works on free hosting; student-friendly, no company required)
        // - 'brevo'    (HTTP API, works on free hosting; supports sender verification)
        // - 'resend'   (HTTP API, but requires verified domain to email others)
        // - 'smtp'     (default, uses PHPMailer + SMTP - blocked on free hosting)
        $this->driver   = strtolower(getenv('MAIL_DRIVER') ?: 'smtp');
        
        // API key and settings depend on driver
        if ($this->driver === 'maileroo') {
            $this->apiKey = getenv('MAILEROO_API_KEY') ?: '';
            // Maileroo requires using their domain alias (e.g., denthub@93832b22d815d4ec.maileroo.org)
            // DO NOT use Gmail addresses - Maileroo requires their domain
            $this->fromEmail = getenv('MAILEROO_FROM_EMAIL') ?: 'denthub@93832b22d815d4ec.maileroo.org';
            $this->fromName = getenv('MAILEROO_FROM_NAME') ?: 'Denthub Dental Clinic';
        } elseif ($this->driver === 'sendgrid') {
            $this->apiKey = getenv('SENDGRID_API_KEY') ?: '';
            $this->fromEmail = getenv('SENDGRID_FROM_EMAIL') ?: (getenv('MAIL_USERNAME') ?: 'dentalclinicdenthub@gmail.com');
            $this->fromName = getenv('SENDGRID_FROM_NAME') ?: 'Denthub Dental Clinic';
        } elseif ($this->driver === 'brevo') {
            $this->apiKey = getenv('BREVO_API_KEY') ?: '';
            $this->fromEmail = getenv('BREVO_FROM_EMAIL') ?: (getenv('MAIL_USERNAME') ?: 'dentalclinicdenthub@gmail.com');
            $this->fromName = getenv('BREVO_FROM_NAME') ?: 'Denthub Dental Clinic';
        } elseif ($this->driver === 'resend') {
            $this->apiKey = getenv('RESEND_API_KEY') ?: '';
            // For Resend, avoid gmail.com addresses (requires domain verification)
            $resendFromEmail = getenv('RESEND_FROM_EMAIL');
            if (empty($resendFromEmail) || strpos($resendFromEmail, '@gmail.com') !== false) {
                $this->fromEmail = 'onboarding@resend.dev';
            } else {
                $this->fromEmail = $resendFromEmail ?: (getenv('MAIL_USERNAME') ?: 'dentalclinicdenthub@gmail.com');
            }
            $this->fromName = getenv('RESEND_FROM_NAME') ?: 'Denthub Dental Clinic';
        } else {
            // SMTP driver
            $this->apiKey = '';
            $this->fromEmail = getenv('MAIL_USERNAME') ?: 'dentalclinicdenthub@gmail.com';
            $this->fromName = 'Denthub Dental Clinic';
        }

        // Only configure SMTP when we are actually using it
        if ($this->driver === 'smtp') {
            $this->configure();
        }
    }
    
    private function configure() {
        // Read SMTP settings from environment (for Railway/hosting platforms)
        $host       = getenv('MAIL_HOST') ?: 'smtp.gmail.com';
        $username   = getenv('MAIL_USERNAME') ?: 'dentalclinicdenthub@gmail.com';
        $password   = getenv('MAIL_PASSWORD') ?: 'hakp xtdl gksu ooxs';
        $port       = getenv('MAIL_PORT') ?: 587;
        $encryption = strtolower(getenv('MAIL_ENCRYPTION') ?: 'tls');

        // Server settings
        $this->mail->isSMTP();
        $this->mail->Host       = $host;
        $this->mail->SMTPAuth   = true;
        $this->mail->Username   = $username;
        $this->mail->Password   = $password;

        // Map generic encryption string to PHPMailer constant
        if ($encryption === 'ssl') {
            $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            // 'tls' / 'starttls' / default
            $this->mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }

        $this->mail->Port       = (int)$port;
        $this->mail->CharSet    = 'UTF-8';
        
        // Sender info
        $this->mail->setFrom($username, $this->fromName ?: 'Denthub Dental Clinic');
    }
    
    /**
     * Send verification code email
     * @param string $to Recipient email
     * @param string $code 6-digit verification code
     * @param string $name Recipient name
     * @param string $purpose 'registration' or 'password_reset' (optional, for subject customization)
     */
    public function sendVerificationCode($to, $code, $name = '', $purpose = 'registration') {
        if ($purpose === 'password_reset') {
            $subject = 'Password Reset Verification Code - Denthub Dental Clinic';
            $text    = "Your password reset verification code is: $code\n\nThis code will expire in 10 minutes.\n\nIf you did not request a password reset, please ignore this email.";
        } elseif ($purpose === 'email_change_old') {
            $subject = 'Verify Your Current Email - Denthub Dental Clinic';
            $text    = "You requested to change your email. Your verification code is: $code\n\nThis code will expire in 10 minutes.\n\nIf you did not request this, please secure your account.";
        } elseif ($purpose === 'email_change') {
            $subject = 'Verify Your New Email - Denthub Dental Clinic';
            $text    = "Your verification code to confirm your new email is: $code\n\nThis code will expire in 10 minutes.";
        } else {
            $subject = 'Email Verification Code - Denthub Dental Clinic';
            $text    = "Your verification code is: $code\n\nThis code will expire in 10 minutes.";
        }
        $html    = $this->getVerificationTemplate($code, $name, $purpose);

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        // Fallback: SMTP/PHPMailer (works on local/dev or paid hosting)
        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;

            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }
    
    /**
     * Send dentist account creation email
     */
    public function sendDentistAccountEmail($to, $name, $username, $tempPassword, $email) {
        return $this->sendUserAccountEmail($to, $name, $username, $tempPassword, $email, 'dentist');
    }

    /**
     * Send staff account credentials (admin or dentist) after an admin creates the user.
     */
    public function sendUserAccountEmail($to, $name, $username, $tempPassword, $email, $role = 'admin') {
        $role = strtolower((string)$role);
        $roleLabel = $role === 'dentist' ? 'Dentist' : ($role === 'receptionist' ? 'Receptionist' : 'Admin');
        $subject = 'Your Denthub Dental Clinic ' . $roleLabel . ' Account - Welcome!';
        $html    = $this->getUserAccountTemplate($name, $username, $tempPassword, $email, $roleLabel);
        $text    = "Welcome to Denthub Dental Clinic!\n\nYour {$roleLabel} account has been created.\nUsername: $username\nTemporary Password: $tempPassword\nEmail: $email\n\nPlease login and change your password immediately.\n\nContact: dentalclinicdenthub@gmail.com";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;

            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }
    
    /**
     * Appointment reminder (1 day / 1 hour before). Reuses the existing
     * Brevo/SendGrid/Resend/SMTP transport configured for this mailer.
     */
    public function sendAppointmentReminder($to, $name, $appointmentData, $whenLabel = 'soon') {
        $subject = 'Appointment reminder - Denthub Dental Clinic';
        $rows = '';
        $labels = [
            'appointment_number' => 'Reference',
            'service' => 'Service',
            'date' => 'Date',
            'time' => 'Time',
            'dentist' => 'Dentist',
            'branch' => 'Branch',
        ];
        foreach ($labels as $key => $label) {
            if (!empty($appointmentData[$key])) {
                $rows .= '<tr><td style="padding:6px 0;color:#333;font-weight:bold;">' . $label . ':</td><td style="padding:6px 0;color:#666;">' . htmlspecialchars((string)$appointmentData[$key]) . '</td></tr>';
            }
        }
        $html = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:0 auto;padding:24px;">'
            . '<h2 style="color:#0b5ed7;margin:0 0 8px;">Appointment reminder</h2>'
            . '<p style="color:#333;">Hi ' . htmlspecialchars($name) . ',</p>'
            . '<p style="color:#333;">This is a reminder that your dental appointment is <strong>' . htmlspecialchars($whenLabel) . '</strong>.</p>'
            . '<table style="width:100%;border-collapse:collapse;margin:16px 0;">' . $rows . '</table>'
            . '<p style="color:#666;font-size:13px;">Please arrive a few minutes early. To reschedule, open your Denthub dashboard or call the clinic.</p>'
            . '<p style="color:#999;font-size:12px;">Denthub Dental Clinic</p></div>';
        $text = 'Appointment reminder (' . $whenLabel . ')\n\n'
            . 'Reference: ' . ($appointmentData['appointment_number'] ?? '') . "\n"
            . 'Date: ' . ($appointmentData['date'] ?? '') . "\n"
            . 'Time: ' . ($appointmentData['time'] ?? '') . "\n"
            . 'Service: ' . ($appointmentData['service'] ?? '') . "\n";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }
        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body = $html;
            $this->mail->AltBody = $text;
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Send appointment confirmation email
     */
    public function sendAppointmentConfirmation($to, $name, $appointmentData) {
        $subject = 'Appointment Confirmation - Denthub Dental Clinic';
        $html    = $this->getAppointmentConfirmationTemplate($name, $appointmentData);
        $text    = "Your appointment has been confirmed.\n\nReference: {$appointmentData['appointment_number']}\nDate: {$appointmentData['date']}\nTime: {$appointmentData['time']}\nService: {$appointmentData['service']}";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;

            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Send appointment reschedule notification to patient
     */
    public function sendAppointmentRescheduled($to, $name, $appointmentData) {
        $subject = 'Appointment Rescheduled - Denthub Dental Clinic';
        $html    = $this->getAppointmentRescheduledTemplate($name, $appointmentData);
        $text    = "Your appointment has been rescheduled.\n\nReference: {$appointmentData['appointment_number']}\nNew Date: {$appointmentData['date']}\nNew Time: {$appointmentData['time']}\nService: {$appointmentData['service']}";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Send appointment cancellation notification to patient
     */
    public function sendAppointmentCancellation($to, $name, $appointmentData) {
        $subject = 'Appointment Cancelled - Denthub Dental Clinic';
        $html    = $this->getAppointmentCancellationTemplate($name, $appointmentData);
        $text    = "Your appointment has been cancelled.\n\nReference: {$appointmentData['appointment_number']}\nDate: {$appointmentData['date']}\nTime: {$appointmentData['time']}\nService: {$appointmentData['service']}\n\nPlease contact the clinic to reschedule if needed.";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Send appointment no-show notification to patient
     */
    public function sendAppointmentNoShow($to, $name, $appointmentData) {
        $subject = 'Appointment Marked as No Show - Denthub Dental Clinic';
        $html    = $this->getAppointmentNoShowTemplate($name, $appointmentData);
        $text    = "Your appointment was marked as no show.\n\nReference: {$appointmentData['appointment_number']}\nDate: {$appointmentData['date']}\nTime: {$appointmentData['time']}\nService: {$appointmentData['service']}\n\nIf you would like to schedule a new appointment, please contact the clinic.";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;

            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }

    /**
     * Send appointment cancellation due to a blocked clinic date.
     * Uses existing drivers (including Brevo) just like other templates.
     */
    public function sendBlockedDateCancellation($to, $name, $appointmentData, $reason) {
        $subject = 'Your Denthub appointment has been cancelled';
        $html    = $this->getBlockedDateCancellationTemplate($name, $appointmentData, $reason);
        $text    = "Dear " . ($name ?: 'Valued Patient') . ", your appointment on " .
                   ($appointmentData['date'] ?? '') . " at " . ($appointmentData['time'] ?? '') .
                   " has been cancelled because: " . ($reason ?: 'clinic is closed') .
                   ". Please log in to rebook at your convenience.";

        if ($this->driver === 'maileroo' && $this->apiKey) {
            return $this->sendViaMaileroo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'sendgrid' && $this->apiKey) {
            return $this->sendViaSendGrid($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'brevo' && $this->apiKey) {
            return $this->sendViaBrevo($to, $subject, $html, $text, $name);
        }
        if ($this->driver === 'resend' && $this->apiKey) {
            return $this->sendViaResend($to, $subject, $html, $text, $name);
        }

        try {
            $this->mail->clearAddresses();
            $this->mail->addAddress($to, $name);
            $this->mail->isHTML(true);
            $this->mail->Subject = $subject;
            $this->mail->Body    = $html;
            $this->mail->AltBody = $text;
            $this->mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Mailer Error: {$this->mail->ErrorInfo}");
            return false;
        }
    }
    
    /**
     * Get verification code email template
     * Uses separate templates for registration, forgot password, and email change.
     */
    private function getVerificationTemplate($code, $name, $purpose = 'registration') {
        $name = $name ?: 'Valued Patient';
        $templatesDir = __DIR__ . '/../templates/';
        $templateFile = 'email_verification.html'; // fallback
        switch ($purpose) {
            case 'password_reset':
                $templateFile = 'email_forgot_password.html';
                break;
            case 'email_change_old':
                $templateFile = 'email_change_old.html';
                break;
            case 'email_change':
                $templateFile = 'email_change_new.html';
                break;
            case 'registration':
            default:
                $templateFile = 'email_registration.html';
                if (!file_exists($templatesDir . $templateFile)) {
                    $templateFile = 'email_verification.html';
                }
                break;
        }
        $templatePath = $templatesDir . $templateFile;
        if (!file_exists($templatePath)) {
            if ($purpose === 'password_reset') {
                return "RESET PASSWORD\n\nHello $name,\n\nYour password reset verification code is: $code\n\nThis code will expire in 10 minutes.";
            }
            if ($purpose === 'email_change_old') {
                return "VERIFY CURRENT EMAIL\n\nHello $name,\n\nYour verification code is: $code\n\nThis code will expire in 10 minutes.";
            }
            if ($purpose === 'email_change') {
                return "VERIFY NEW EMAIL\n\nHello $name,\n\nYour verification code is: $code\n\nThis code will expire in 10 minutes.";
            }
            return "REGISTER\n\nHello $name,\n\nYour verification code is: $code\n\nThis code will expire in 10 minutes.";
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{CODE}}', htmlspecialchars($code), $template);
        return $template;
    }
    
    /**
     * Staff account email. Prefers user_account.html, then the older dentist template.
     */
    private function getUserAccountTemplate($name, $username, $tempPassword, $email, $roleLabel) {
        $loginUrl = APP_URL . '/login.php';
        $templatePath = __DIR__ . '/../templates/user_account.html';
        if (!file_exists($templatePath)) {
            $templatePath = __DIR__ . '/../templates/dentist_account.html';
        }
        if (!file_exists($templatePath)) {
            return "Hello $name,\n\nYour {$roleLabel} account has been created.\nUsername: $username\nPassword: $tempPassword\n\nLogin at: $loginUrl";
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{USERNAME}}', htmlspecialchars($username), $template);
        $template = str_replace('{{PASSWORD}}', htmlspecialchars($tempPassword), $template);
        $template = str_replace('{{EMAIL}}', htmlspecialchars($email), $template);
        $template = str_replace('{{LOGIN_URL}}', htmlspecialchars($loginUrl), $template);
        $template = str_replace('{{ROLE_LABEL}}', htmlspecialchars($roleLabel), $template);
        $template = str_replace('{{ROLE_BADGE}}', htmlspecialchars(strtoupper($roleLabel)), $template);
        $template = str_replace('{{YEAR}}', date('Y'), $template);
        $template = str_replace('<?php echo date(\'Y\'); ?>', date('Y'), $template);
        return $template;
    }

    /**
     * Get dentist account creation email template
     */
    private function getDentistAccountTemplate($name, $username, $tempPassword, $email) {
        return $this->getUserAccountTemplate($name, $username, $tempPassword, $email, 'Dentist');
    }
    
    /**
     * Get appointment rescheduled email template
     */
    private function getAppointmentRescheduledTemplate($name, $appointmentData) {
        $templatePath = __DIR__ . '/../templates/appointment_rescheduled.html';
        if (!file_exists($templatePath)) {
            return "Hello $name,\n\nYour appointment has been rescheduled.\nNew Date: " . ($appointmentData['date'] ?? '') . "\nNew Time: " . ($appointmentData['time'] ?? '') . "\nService: " . ($appointmentData['service'] ?? '');
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{APPOINTMENT_NUMBER}}', htmlspecialchars($appointmentData['appointment_number'] ?? ''), $template);
        $template = str_replace('{{SERVICE}}', htmlspecialchars($appointmentData['service'] ?? ''), $template);
        $template = str_replace('{{DATE}}', htmlspecialchars($appointmentData['date'] ?? ''), $template);
        $template = str_replace('{{TIME}}', htmlspecialchars($appointmentData['time'] ?? ''), $template);
        $dentistRow = !empty($appointmentData['dentist']) ? '<tr><td style="padding: 8px 0; color: #333333; font-weight: bold;">Dentist:</td><td style="padding: 8px 0; color: #666666;">' . htmlspecialchars($appointmentData['dentist']) . '</td></tr>' : '';
        $template = str_replace('{{DENTIST_ROW}}', $dentistRow, $template);
        return $template;
    }

    /**
     * Get appointment confirmation email template
     */
    private function getAppointmentConfirmationTemplate($name, $appointmentData) {
        $templatePath = __DIR__ . '/../templates/appointment_confirmation.html';
        if (!file_exists($templatePath)) {
            // Fallback to simple text template
            return "Hello $name,\n\nYour appointment has been confirmed.\nReference: " . ($appointmentData['appointment_number'] ?? '') . "\nDate: " . ($appointmentData['date'] ?? '') . "\nTime: " . ($appointmentData['time'] ?? '');
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{APPOINTMENT_NUMBER}}', htmlspecialchars($appointmentData['appointment_number'] ?? ''), $template);
        $template = str_replace('{{SERVICE}}', htmlspecialchars($appointmentData['service'] ?? ''), $template);
        $template = str_replace('{{DATE}}', htmlspecialchars($appointmentData['date'] ?? ''), $template);
        $template = str_replace('{{TIME}}', htmlspecialchars($appointmentData['time'] ?? ''), $template);
        
        $dentistRow = '';
        if (!empty($appointmentData['dentist'])) {
            $dentistRow = '<tr><td style="padding: 8px 0; color: #333333; font-weight: bold;">Dentist:</td><td style="padding: 8px 0; color: #666666;">' . htmlspecialchars($appointmentData['dentist']) . '</td></tr>';
        }
        $template = str_replace('{{DENTIST_ROW}}', $dentistRow, $template);
        
        return $template;
    }

    /**
     * Get appointment cancellation email template
     */
    private function getAppointmentCancellationTemplate($name, $appointmentData) {
        $templatePath = __DIR__ . '/../templates/appointment_cancelled.html';
        if (!file_exists($templatePath)) {
            return "Hello $name,\n\nYour appointment has been cancelled.\nReference: " . ($appointmentData['appointment_number'] ?? '') . "\nDate: " . ($appointmentData['date'] ?? '') . "\nTime: " . ($appointmentData['time'] ?? '') . "\n\nPlease contact the clinic to reschedule if needed.";
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{APPOINTMENT_NUMBER}}', htmlspecialchars($appointmentData['appointment_number'] ?? ''), $template);
        $template = str_replace('{{SERVICE}}', htmlspecialchars($appointmentData['service'] ?? ''), $template);
        $template = str_replace('{{DATE}}', htmlspecialchars($appointmentData['date'] ?? ''), $template);
        $template = str_replace('{{TIME}}', htmlspecialchars($appointmentData['time'] ?? ''), $template);
        $dentistRow = !empty($appointmentData['dentist']) ? '<tr><td style="padding: 8px 0; color: #333333; font-weight: bold;">Dentist:</td><td style="padding: 8px 0; color: #666666;">' . htmlspecialchars($appointmentData['dentist']) . '</td></tr>' : '';
        $template = str_replace('{{DENTIST_ROW}}', $dentistRow, $template);
        return $template;
    }

    /**
     * Get appointment no-show email template
     */
    private function getAppointmentNoShowTemplate($name, $appointmentData) {
        $templatePath = __DIR__ . '/../templates/appointment_no_show.html';
        if (!file_exists($templatePath)) {
            return "Hello $name,<br><br>Your appointment on " . htmlspecialchars($appointmentData['date'] ?? '') .
                " at " . htmlspecialchars($appointmentData['time'] ?? '') . " was marked as no show.<br><br>" .
                "Reference: " . htmlspecialchars($appointmentData['appointment_number'] ?? '') . "<br>" .
                "Service: " . htmlspecialchars($appointmentData['service'] ?? '') . "<br><br>" .
                "If you would like to schedule a new appointment, please contact the clinic.";
        }
        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', htmlspecialchars($name), $template);
        $template = str_replace('{{APPOINTMENT_NUMBER}}', htmlspecialchars($appointmentData['appointment_number'] ?? ''), $template);
        $template = str_replace('{{SERVICE}}', htmlspecialchars($appointmentData['service'] ?? ''), $template);
        $template = str_replace('{{DATE}}', htmlspecialchars($appointmentData['date'] ?? ''), $template);
        $template = str_replace('{{TIME}}', htmlspecialchars($appointmentData['time'] ?? ''), $template);
        $dentistRow = !empty($appointmentData['dentist']) ? '<tr><td style="padding: 8px 0; color: #333333; font-weight: bold;">Dentist:</td><td style="padding: 8px 0; color: #666666;">' . htmlspecialchars($appointmentData['dentist']) . '</td></tr>' : '';
        $template = str_replace('{{DENTIST_ROW}}', $dentistRow, $template);
        return $template;
    }

    /**
     * Get blocked-date cancellation email template.
     * Fallbacks to a simple text-style HTML if the template file is missing.
     */
    private function getBlockedDateCancellationTemplate($name, $appointmentData, $reason) {
        $templatePath = __DIR__ . '/../templates/appointment_blocked_date_cancelled.html';
        $safeName  = htmlspecialchars($name ?: 'Valued Patient');
        $safeDate  = htmlspecialchars($appointmentData['date'] ?? '');
        $safeTime  = htmlspecialchars($appointmentData['time'] ?? '');
        $safeReason = htmlspecialchars($reason ?: 'clinic is closed');

        if (!file_exists($templatePath)) {
            return "Dear {$safeName},<br><br>" .
                "Your appointment on {$safeDate} at {$safeTime} has been cancelled because: {$safeReason}.<br><br>" .
                "Please log in to rebook at your convenience.";
        }

        $template = file_get_contents($templatePath);
        $template = str_replace('{{NAME}}', $safeName, $template);
        $template = str_replace('{{DATE}}', $safeDate, $template);
        $template = str_replace('{{TIME}}', $safeTime, $template);
        $template = str_replace('{{REASON}}', $safeReason, $template);
        return $template;
    }

    /**
     * Send email via Resend HTTP API (works on Railway free/hobby)
     */
    private function sendViaResend($to, $subject, $html, $text, $name = '') {
        if (empty($this->apiKey)) {
            error_log('Resend Error: RESEND_API_KEY not configured');
            return false;
        }

        // Use the fromEmail set in constructor, but double-check it's not gmail.com
        // If it is, force use of Resend's test sender
        $fromEmail = $this->fromEmail;
        if (empty($fromEmail) || strpos($fromEmail, '@gmail.com') !== false || strpos($fromEmail, '@gmail') !== false) {
            // Force use of Resend's test sender which works without domain verification
            $fromEmail = 'onboarding@resend.dev';
            error_log('Resend Warning: Invalid from email detected, forcing onboarding@resend.dev');
        } else {
            $fromEmail = trim($fromEmail);
        }

        $fromName  = $this->fromName ?: 'Denthub Dental Clinic';
        $payload = [
            'from' => sprintf('%s <%s>', $fromName, $fromEmail),
            'to' => [$to],
            'subject' => $subject,
            'html' => $html,
            'text' => $text,
        ];
        
        // Debug log to help troubleshoot
        error_log("Resend Debug: Driver={$this->driver}, From={$fromEmail}, To={$to}, API Key present=" . (!empty($this->apiKey) ? 'yes' : 'no'));

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false || $httpCode >= 400) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log("Resend Error: HTTP $httpCode - $error - Response: $response");
            return false;
        }
        curl_close($ch);
        return true;
    }

    /**
     * Send email via Brevo HTTP API (works on free hosting; supports sender verification)
     * Brevo allows you to verify your Gmail address and send FROM it to ANY recipient
     */
    private function sendViaBrevo($to, $subject, $html, $text, $name = '') {
        if (empty($this->apiKey)) {
            error_log('Brevo Error: BREVO_API_KEY not configured');
            return false;
        }

        $fromEmail = trim($this->fromEmail);
        $fromName  = $this->fromName ?: 'Denthub Dental Clinic';
        
        // Brevo API payload
        $payload = [
            'sender' => [
                'name' => $fromName,
                'email' => $fromEmail
            ],
            'to' => [
                [
                    'email' => $to,
                    'name' => $name ?: ''
                ]
            ],
            'subject' => $subject,
            'htmlContent' => $html,
            'textContent' => $text
        ];

        $ch = curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'api-key: ' . $this->apiKey,
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false || $httpCode >= 400) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log("Brevo Error: HTTP $httpCode - $error - Response: $response");
            return false;
        }
        curl_close($ch);
        return true;
    }

    /**
     * Send email via SendGrid HTTP API (works on free hosting; student-friendly, no company required)
     * SendGrid free tier: 100 emails/day
     */
    private function sendViaSendGrid($to, $subject, $html, $text, $name = '') {
        if (empty($this->apiKey)) {
            error_log('SendGrid Error: SENDGRID_API_KEY not configured');
            return false;
        }

        $fromEmail = trim($this->fromEmail);
        $fromName  = $this->fromName ?: 'Denthub Dental Clinic';
        
        // SendGrid API payload
        $payload = [
            'personalizations' => [
                [
                    'to' => [
                        [
                            'email' => $to,
                            'name' => $name ?: ''
                        ]
                    ],
                    'subject' => $subject
                ]
            ],
            'from' => [
                'email' => $fromEmail,
                'name' => $fromName
            ],
            'content' => [
                [
                    'type' => 'text/html',
                    'value' => $html
                ],
                [
                    'type' => 'text/plain',
                    'value' => $text
                ]
            ]
        ];

        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $this->apiKey,
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($response === false || $httpCode >= 400) {
            $error = curl_error($ch);
            curl_close($ch);
            error_log("SendGrid Error: HTTP $httpCode - $error - Response: $response");
            return false;
        }
        curl_close($ch);
        return true;
    }

    /**
     * Send email via Maileroo HTTP API (works on free hosting; simple setup)
     * Maileroo API: https://smtp.maileroo.com/api/v2/emails
     */
    private function sendViaMaileroo($to, $subject, $html, $text, $name = '') {
        if (empty($this->apiKey)) {
            error_log('Maileroo Error: MAILEROO_API_KEY not configured');
            return false;
        }

        // Get and validate from email
        $fromEmail = is_string($this->fromEmail) ? trim($this->fromEmail) : '';
        if (empty($fromEmail)) {
            // Fallback to environment variable or default Maileroo domain
            $fromEmail = trim(getenv('MAILEROO_FROM_EMAIL') ?: 'denthub@93832b22d815d4ec.maileroo.org');
        }
        
        $fromName = is_string($this->fromName) ? trim($this->fromName) : 'Denthub Dental Clinic';
        if (empty($fromName)) {
            $fromName = 'Denthub Dental Clinic';
        }
        
        // Validate email addresses
        if (empty($fromEmail) || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            error_log("Maileroo Error: Invalid from email - value: " . var_export($this->fromEmail, true) . ", after trim: " . var_export($fromEmail, true));
            return false;
        }
        
        if (empty($to) || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            error_log("Maileroo Error: Invalid to email: {$to}");
            return false;
        }
        
        // Maileroo API payload (correct format: address and display_name)
        $payload = [
            'from' => [
                'address' => (string)$fromEmail,
                'display_name' => (string)$fromName
            ],
            'to' => [
                [
                    'address' => (string)$to,
                    'display_name' => (string)($name ?: '')
                ]
            ],
            'subject' => (string)$subject,
            'html' => (string)$html,
            'plain' => (string)$text  // Maileroo uses 'plain' not 'text'
        ];

        // Debug log
        error_log("Maileroo Debug: Driver = {$this->driver}, API Key present = " . (!empty($this->apiKey) ? 'yes' : 'no'));
        error_log("Maileroo Debug: From email = '{$fromEmail}' (type: " . gettype($fromEmail) . ")");
        error_log("Maileroo Debug: From name = '{$fromName}'");
        error_log("Maileroo Debug: To email = '{$to}'");
        error_log("Maileroo Debug: Payload JSON: " . json_encode($payload, JSON_PRETTY_PRINT));

        // Maileroo API endpoint
        $apiUrl = 'https://smtp.maileroo.com/api/v2/emails';
        
        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'X-Api-Key: ' . $this->apiKey,
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_VERBOSE, false); // Set to true for detailed curl info if needed

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        
        // Always log the full response for debugging
        error_log("Maileroo API Response: HTTP $httpCode - Body: " . ($response ?: '(empty)'));
        
        if ($response === false) {
            error_log("Maileroo Error: cURL failed - {$curlError}");
            return false;
        }
        
        // Parse response
        $responseData = json_decode($response, true);
        
        // Check for HTTP errors
        if ($httpCode >= 400) {
            $errorMsg = 'Unknown error';
            if (is_array($responseData)) {
                $errorMsg = $responseData['message'] ?? $responseData['error'] ?? json_encode($responseData);
            } else {
                $errorMsg = $response ?: 'Empty response';
            }
            error_log("Maileroo Error: HTTP $httpCode - {$errorMsg}");
            return false;
        }
        
        // Check response data for success/error indicators
        if (is_array($responseData)) {
            // Maileroo might return success: true or a data object
            if (isset($responseData['success']) && $responseData['success'] === true) {
                $referenceId = $responseData['data']['reference_id'] ?? 'N/A';
                $message = $responseData['message'] ?? 'Email queued';
                error_log("Maileroo Success: Email queued for delivery to {$to}");
                error_log("Maileroo Reference ID: {$referenceId}");
                error_log("Maileroo Message: {$message}");
                error_log("Maileroo Note: If email not received, check: 1) Spam folder, 2) Maileroo dashboard (reference_id: {$referenceId}), 3) Gmail filters");
                return true;
            }
            
            // Check for error messages
            if (isset($responseData['error']) || isset($responseData['message'])) {
                $errorMsg = $responseData['error'] ?? $responseData['message'] ?? 'Unknown error';
                error_log("Maileroo Error in response: {$errorMsg} - Full response: " . json_encode($responseData));
                return false;
            }
            
            // If response has data field, might be success
            if (isset($responseData['data']) && $httpCode === 200) {
                error_log("Maileroo Success: Email sent to {$to} - Response data: " . json_encode($responseData['data']));
                return true;
            }
        }
        
        // If we got HTTP 200-299 and no explicit error, check if response is empty or has content
        if ($httpCode >= 200 && $httpCode < 300) {
            // Empty response on 200 might indicate success for some APIs
            if (empty($response) || trim($response) === '') {
                error_log("Maileroo Success: HTTP $httpCode with empty response (assuming success) - Email sent to {$to}");
                return true;
            }
            
            // If response is not JSON or doesn't have error, assume success
            if (!is_array($responseData) || (!isset($responseData['error']) && !isset($responseData['message']))) {
                error_log("Maileroo Success: HTTP $httpCode - Email sent to {$to} - Response: " . substr($response, 0, 200));
                return true;
            }
        }
        
        // Unexpected response
        error_log("Maileroo Warning: Unexpected response - HTTP $httpCode - Response: " . substr($response, 0, 500));
        return false;
    }
}

// Helper function for easy access
function getMailer() {
    return new Mailer();
}
