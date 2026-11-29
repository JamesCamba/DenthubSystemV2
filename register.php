<?php
/**
 * Denthub Dental Clinic - Patient Registration with Email Verification
 */
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';
require_once 'includes/mailer.php';

// Simple rate limiting to prevent OTP/registration brute force
if (!isset($_SESSION['register_attempts'])) {
    $_SESSION['register_attempts'] = 0;
}
if (!isset($_SESSION['register_block_until'])) {
    $_SESSION['register_block_until'] = 0;
}
if (!isset($_SESSION['register_resend_count'])) {
    $_SESSION['register_resend_count'] = 0;
}
if (!isset($_SESSION['register_next_resend_at'])) {
    $_SESSION['register_next_resend_at'] = 0;
}

$error = '';
$success = '';
$errors = [];
$step = $_GET['step'] ?? 'register'; // register, verify

$reg_ip = getClientIpAddress();
if ($step === 'register' && isIpRegistrationBlocked($reg_ip)) {
    $error = 'Too many registrations from this network. Please try again later.';
}

// Handle resend code request
if ($step === 'verify' && isset($_POST['resend_code'])) {
    $email = sanitize($_POST['email'] ?? '');
    $now = time();

    if ($now < $_SESSION['register_block_until']) {
        $error = 'Too many attempts. Please try again in 1 hour.';
    } elseif ($now < ($_SESSION['register_next_resend_at'] ?? 0)) {
        $waitSecs = $_SESSION['register_next_resend_at'] - $now;
        $waitMins = max(1, ceil($waitSecs / 60));
        $error = 'Please wait ' . $waitMins . ' minute(s) before requesting another code.';
    } elseif (empty($email)) {
        $error = 'Email address is required.';
    } else {
        $_SESSION['register_attempts']++;
        if ($_SESSION['register_attempts'] > 5) {
            $_SESSION['register_block_until'] = time() + 3600; // 1 hour
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
            // Check if there's pending registration data in session
            if (isset($_SESSION['pending_registration']) && $_SESSION['pending_registration']['email'] === $email) {
                $db = getDB();
                
                // Generate new verification code
                $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
                $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                // Invalidate old codes for this email
                $invalidateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE email = ? AND purpose = 'registration'");
                $invalidateStmt->bind_param("s", $email);
                $invalidateStmt->execute();
                
                // Save new verification code
                $codeStmt = $db->prepare("INSERT INTO email_verification_codes (email, verification_code, purpose, expires_at) 
                                          VALUES (?, ?, 'registration', ?)");
                $codeStmt->bind_param("sss", $email, $verification_code, $expires_at);
                
                if ($codeStmt->execute()) {
                    // Send verification email
                    $mailer = getMailer();
                    $patient_name = $_SESSION['pending_registration']['first_name'] . ' ' . $_SESSION['pending_registration']['last_name'];
                    
                    if ($mailer->sendVerificationCode($email, $verification_code, $patient_name)) {
                        $success = 'Verification code has been resent to your email.';
                        // Cooldown sequence: 5 mins, then 15, then 30 for subsequent resends
                        $_SESSION['register_resend_count'] = (int)$_SESSION['register_resend_count'] + 1;
                        $cooldownMinutes = 5;
                        if ($_SESSION['register_resend_count'] >= 2 && $_SESSION['register_resend_count'] < 3) {
                            $cooldownMinutes = 15;
                        } elseif ($_SESSION['register_resend_count'] >= 3) {
                            $cooldownMinutes = 30;
                        }
                        $_SESSION['register_next_resend_at'] = $now + ($cooldownMinutes * 60);
                    } else {
                        $error = 'Failed to resend verification email. Please try again.';
                    }
                } else {
                    $error = 'Error generating verification code. Please try again.';
                }
            } else {
                $error = 'No pending registration found. Please register again.';
            }
        }
    }
}

// Handle verification code submission
if ($step === 'verify' && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['resend_code'])) {
    $email = sanitize($_POST['email'] ?? '');
    $code  = sanitize($_POST['verification_code'] ?? '');

    if (time() < $_SESSION['register_block_until']) {
        $error = 'Too many attempts. Please try again in 1 hour.';
    } elseif (empty($email) || empty($code)) {
        $error = 'Please enter the verification code.';
    } else {
        $_SESSION['register_attempts']++;

        if ($_SESSION['register_attempts'] > 5) {
            $_SESSION['register_block_until'] = time() + 3600;
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM email_verification_codes 
                                  WHERE email = ? AND verification_code = ? 
                                  AND is_used = FALSE AND expires_at > NOW() 
                                  AND purpose = 'registration'
                                  ORDER BY created_at DESC LIMIT 1");
            $stmt->bind_param("ss", $email, $code);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows === 1) {
                $verification = $result->fetch_assoc();

                // Check if we have pending registration data
                if (!isset($_SESSION['pending_registration']) || $_SESSION['pending_registration']['email'] !== $email) {
                    $error = 'Registration session expired. Please register again.';
                } else {
                    $reg_data = $_SESSION['pending_registration'];

                    // Mark code as used (PostgreSQL boolean)
                    $updateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE code_id = ?");
                    $updateStmt->bind_param("i", $verification['code_id']);
                    $updateStmt->execute();

                    // NOW create patient record (only after verification)
                    $patient_number = generatePatientNumber();
                    $phone_hash     = $reg_data['phone'] ? hash('sha256', $reg_data['phone']) : null;
                    $first_meta     = $reg_data['first_name_metaphone'] ?? null;
                    $last_meta      = $reg_data['last_name_metaphone'] ?? null;

                    $stmt = $db->prepare("INSERT INTO patients (patient_number, first_name, last_name, middle_name, email, phone, birthdate, gender, address, phone_hash, first_name_metaphone, last_name_metaphone, suffix) 
                                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param(
                        "sssssssssssss",
                        $patient_number,
                        $reg_data['first_name'],
                        $reg_data['last_name'],
                        $reg_data['middle_name'],
                        $reg_data['email'],
                        $reg_data['phone'],
                        $reg_data['birthdate'],
                        $reg_data['gender'],
                        $reg_data['address'],
                        $phone_hash,
                        $first_meta,
                        $last_meta,
                        $reg_data['suffix'] ?? null
                    );

                    if ($stmt->execute()) {
                        $patient_id = $db->insert_id;

                        // Create patient account (verified)
                        $password_hash      = password_hash($reg_data['password'], PASSWORD_DEFAULT);
                        $verification_token = bin2hex(random_bytes(32));

                        $accountStmt = $db->prepare("INSERT INTO patient_accounts (patient_id, email, password_hash, verification_token, is_verified) 
                                                      VALUES (?, ?, ?, ?, TRUE)");
                        $accountStmt->bind_param("isss", $patient_id, $reg_data['email'], $password_hash, $verification_token);

                        if ($accountStmt->execute()) {
                            // Clear pending registration data
                            unset($_SESSION['pending_registration']);

                            $success = 'Email verified successfully! You can now <a href="login.php">login</a>.';
                            $step    = 'complete';
                        } else {
                            // Rollback: delete patient record if account creation fails
                            $deleteStmt = $db->prepare("DELETE FROM patients WHERE patient_id = ?");
                            $deleteStmt->bind_param("i", $patient_id);
                            $deleteStmt->execute();
                            $error = 'Error creating account. Please try again.';
                        }
                    } else {
                        $error = 'Error creating patient record. Please try again.';
                    }
                }
            } else {
                $error = 'Invalid or expired verification code. Please try again.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'register') {
    $first_name = sanitize($_POST['first_name'] ?? '');
    $last_name = sanitize($_POST['last_name'] ?? '');
    $middle_name = sanitize($_POST['middle_name'] ?? '');
    $suffix = sanitize($_POST['suffix'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $phone = sanitize($_POST['phone'] ?? '');
    $birthdate = $_POST['birthdate'] ?? '';
    $gender = $_POST['gender'] ?? '';
    $address = sanitize($_POST['address'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    $captcha_token = $_POST['g-recaptcha-response'] ?? '';
    $accept_terms = isset($_POST['accept_terms']) ? (bool)$_POST['accept_terms'] : false;

    // Validation (collect field-specific errors)
    $nameFields = [
        'first_name' => ['label' => 'First name', 'required' => true, 'value' => trim($_POST['first_name'] ?? '')],
        'last_name' => ['label' => 'Last name', 'required' => true, 'value' => trim($_POST['last_name'] ?? '')],
        'middle_name' => ['label' => 'Middle name', 'required' => false, 'value' => trim($_POST['middle_name'] ?? '')],
        'suffix' => ['label' => 'Suffix', 'required' => false, 'value' => trim($_POST['suffix'] ?? '')],
    ];
    foreach ($nameFields as $field => $meta) {
        $rawName = $meta['value'];
        if ($rawName === '') {
            if ($meta['required']) {
                $errors[$field] = $meta['label'] . ' is required.';
            }
            continue;
        }
        if (mb_strlen($rawName) > 50 || preg_match('/\d/u', $rawName) || !preg_match("/^[\p{L}][\p{L}\s.'\-]*$/u", $rawName)) {
            $errors[$field] = $meta['label'] . ' can only contain letters (no numbers) and must be 50 characters or fewer.';
        }
    }
    if (empty($email)) {
        $errors['email'] = 'Email is required.';
    } elseif (!validateAllowedEmailDomain($email)) {
        $errors['email'] = 'Please use a valid Gmail or Yahoo email address.';
    }
    $phone_raw = preg_replace('/\D+/', '', trim($_POST['phone'] ?? ''));
    $phone = $phone_raw;
    if ($phone_raw === '') {
        $errors['phone'] = 'Phone number is required.';
    } elseif (!preg_match('/^09[0-9]{9}$/', $phone_raw)) {
        $errors['phone'] = 'Phone number must be 11 digits and start with 09.';
    }
    $address_raw = trim($_POST['address'] ?? '');
    if (mb_strlen($address_raw) > 200) {
        $errors['address'] = 'Address must be 200 characters or fewer.';
    }
    if (empty($password)) {
        $errors['password'] = 'Password is required.';
    } elseif (!validatePasswordStrength($password)) {
        $errors['password'] = 'Password must be 8â€“12 chars with at least 1 uppercase letter, 1 number, and 1 special character.';
    }
    if (empty($confirm_password)) {
        $errors['confirm_password'] = 'Please confirm your password.';
    } elseif ($password !== $confirm_password) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }
    if (!empty($birthdate)) {
        $birth_ts = strtotime($birthdate);
        if ($birth_ts === false) {
            $errors['birthdate'] = 'Invalid birthdate.';
        } else {
            $today = new DateTimeImmutable('today');
            $dob = new DateTimeImmutable($birthdate);
            $age = (int)$dob->diff($today)->y;
            if ($age < 18 || $age > 90) {
                $errors['birthdate'] = 'You must be between 18 and 90 years old.';
            }
        }
    }
    if (defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== '' && $captcha_token === '') {
        $errors['captcha'] = 'Please complete the verification below.';
    } elseif (defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== '' && !verifyRecaptchaV2($captcha_token)) {
        $errors['captcha'] = 'Verification failed. Please try again.';
    }
    if (!$accept_terms) {
        $errors['accept_terms'] = 'You must read and agree to the Terms & Agreement before creating an account.';
    }
    if (isIpRegistrationBlocked($reg_ip)) {
        $error = 'Too many registrations from this network. Please try again later.';
    }

    if (empty($errors) && empty($error)) {
        if (time() < $_SESSION['register_block_until']) {
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
            $_SESSION['register_attempts']++;
            if ($_SESSION['register_attempts'] > 5) {
                $_SESSION['register_block_until'] = time() + 3600;
                $error = 'Too many attempts. Please try again in 1 hour.';
            } else {
                $db = getDB();
                
                // Check if email already exists in patient_accounts (verified accounts)
                $stmt = $db->prepare("SELECT account_id FROM patient_accounts WHERE email = ? AND is_verified = TRUE");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $errors['email'] = 'Email already registered. Please login instead.';
                } else {
                    // Duplicate prevention using Metaphone 3 and birthdate window
                    $metaKeys = getMetaphone3Keys($first_name, $last_name);
                    if (!empty($birthdate)) {
                        $dupStmt = $db->prepare("
                            SELECT patient_id, first_name, last_name, birthdate
                            FROM patients
                            WHERE first_name_metaphone = ?
                              AND last_name_metaphone = ?
                              AND birthdate IS NOT NULL
                              AND ?::date BETWEEN (birthdate - INTERVAL '30 days') AND (birthdate + INTERVAL '30 days')
                            LIMIT 1
                        ");
                        $dupStmt->bind_param("sss", $metaKeys['first'], $metaKeys['last'], $birthdate);
                        $dupStmt->execute();
                        $dup = $dupStmt->get_result()->fetch_assoc();
                        if ($dup) {
                            $dupName = $dup['first_name'] . ' ' . $dup['last_name'];
                            $dupDob  = $dup['birthdate'];
                            $errors['birthdate'] = 'Possible duplicate found: ' . htmlspecialchars($dupName) . ' (born ' . htmlspecialchars($dupDob) . '). Please contact the clinic before creating a new account.';
                        }
                    }

                    // Only proceed if no duplicate was found
                    if (empty($errors) && empty($error)) {
                        // Store registration data in session (NOT in database yet), include metaphone keys
                    $_SESSION['pending_registration'] = [
                        'first_name' => $first_name,
                        'last_name' => $last_name,
                        'middle_name' => $middle_name,
                        'suffix' => $suffix,
                        'email' => $email,
                        'phone' => $phone,
                        'birthdate' => $birthdate ?: null,
                        'gender' => $gender ?: null,
                        'address' => $address ?: null,
                        'password' => $password,
                        'first_name_metaphone' => $metaKeys['first'],
                        'last_name_metaphone' => $metaKeys['last'],
                    ];
                    
                    // Generate 6-digit verification code
                    $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
                    $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                    
                    // Invalidate any old codes for this email
                    $invalidateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE email = ? AND purpose = 'registration'");
                    $invalidateStmt->bind_param("s", $email);
                    $invalidateStmt->execute();
                    
                    // Save verification code
                    $codeStmt = $db->prepare("INSERT INTO email_verification_codes (email, verification_code, purpose, expires_at) 
                                              VALUES (?, ?, 'registration', ?)");
                    $codeStmt->bind_param("sss", $email, $verification_code, $expires_at);
                    
                    if (!$codeStmt->execute()) {
                        $error = 'Error generating verification code. Please try again.';
                    } else {
                        // Send verification email
                        $mailer = getMailer();
                        $patient_name = $first_name . ' ' . $last_name;
                        
                        if ($mailer->sendVerificationCode($email, $verification_code, $patient_name, 'registration')) {
                            // Count successful "start registration" events per IP (OTP sent).
                            if (!recordRegistrationForIp($reg_ip)) {
                                // Roll back code/session if IP just got blocked at threshold
                                $deleteCodeStmt = $db->prepare("DELETE FROM email_verification_codes WHERE email = ? AND verification_code = ?");
                                $deleteCodeStmt->bind_param("ss", $email, $verification_code);
                                $deleteCodeStmt->execute();
                                unset($_SESSION['pending_registration']);
                                $error = 'Too many registrations from this network. Please try again later.';
                            } else {
                            // Email sent successfully - Redirect to verification step
                            header('Location: register.php?step=verify&email=' . urlencode($email));
                            exit;
                            }
                        } else {
                            // Email sending failed - delete verification code
                            $deleteCodeStmt = $db->prepare("DELETE FROM email_verification_codes WHERE email = ? AND verification_code = ?");
                            $deleteCodeStmt->bind_param("ss", $email, $verification_code);
                            $deleteCodeStmt->execute();
                            unset($_SESSION['pending_registration']);
                            $error = 'Failed to send verification email. Please check your email address and try again.';
                        }
                    }
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/register-modern.css">
</head>
<body>
<div class="auth-page">

  <!-- LEFT: Image + branding -->
  <div class="auth-left">
    <svg class="auth-left-deco" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" fill="currentColor">
      <path d="M100 10 C60 10, 20 40, 20 80 C20 110, 35 130, 50 160 C65 190, 80 195, 100 180 C120 195, 135 190, 150 160 C165 130, 180 110, 180 80 C180 40, 140 10, 100 10 Z"/>
    </svg>
    <div class="auth-left-content">
      <div class="auth-brand">
        <img src="assets/images/logobluetransparent.png" alt="<?php echo APP_NAME; ?>" onerror="this.style.display='none'">
        <div>
          <span class="auth-brand-text">Denthub</span>
          <span class="auth-brand-sub">Dental Care Center</span>
        </div>
      </div>
      <h2 class="auth-left-tagline">Join Our <span>Patient Community.</span></h2>
      <p class="auth-left-sub">
        Create your free account and book appointments online anytime, from both our Caloocan and Tondo branches.
      </p>
    </div>
  </div>

  <!-- RIGHT: Register form -->
  <div class="auth-right">
    <div class="auth-card">

      <div class="auth-card-logo">
        <img src="assets/images/logobluetransparent.png" alt="<?php echo APP_NAME; ?>" onerror="this.style.display='none'">
        <h1 class="auth-card-title">Create Account</h1>
        <p class="auth-card-subtitle">Register to book appointments online</p>
      </div>

      <div class="auth-divider"></div>

      <?php if ($error): ?>
        <div class="auth-alert auth-alert-danger">
          <i class="bi bi-exclamation-circle me-1"></i><?php echo $error; ?>
        </div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="auth-alert auth-alert-success">
          <i class="bi bi-check-circle me-1"></i><?php echo $success; ?>
        </div>
      <?php endif; ?>

      <?php if ($step === 'verify'): ?>
        <!-- ========== VERIFY STEP ========== -->
        <div class="auth-alert auth-alert-info">
          <i class="bi bi-envelope-check me-1"></i>
          A verification code has been sent to <strong><?php echo htmlspecialchars(maskEmail($_GET['email'] ?? '')); ?></strong>
        </div>
        <form method="POST" action="" id="verifyForm">
          <input type="hidden" name="email" value="<?php echo htmlspecialchars($_GET['email'] ?? ''); ?>">
          <div style="margin-bottom:1.1rem;">
            <label class="auth-label"><i class="bi bi-shield-lock"></i> Verification Code</label>
            <input type="text"
                   class="auth-input auth-otp-input"
                   name="verification_code"
                   maxlength="6"
                   pattern="[0-9]{6}"
                   required
                   autofocus
                   placeholder="000000">
            <span class="auth-field-hint">Enter the 6-digit code sent to your email</span>
            <?php if (!empty($error)): ?>
              <span class="auth-field-error"><?php echo $error; ?></span>
            <?php endif; ?>
          </div>
          <div style="display:flex; flex-direction:column; gap:0.65rem;">
            <button type="submit" class="auth-btn auth-btn-primary">
              <i class="bi bi-check-circle"></i> Verify Email
            </button>
            <button type="button" class="auth-btn auth-btn-outline" onclick="document.getElementById('resendForm').submit();">
              <i class="bi bi-arrow-clockwise"></i> Resend Code
            </button>
          </div>
        </form>
        <form method="POST" action="" id="resendForm" style="display:none;">
          <input type="hidden" name="email" value="<?php echo htmlspecialchars($_GET['email'] ?? ''); ?>">
          <input type="hidden" name="resend_code" value="1">
        </form>

      <?php elseif ($step === 'complete'): ?>
        <!-- ========== COMPLETE STEP ========== -->
        <div style="text-align:center; padding:1.5rem 0;">
          <i class="bi bi-check-circle-fill" style="font-size:3.5rem; color:#10b981;"></i>
          <h3 style="color:#6ee7b7; margin-top:0.75rem; font-family:'Outfit',sans-serif;">Registration Complete!</h3>
          <p style="color:#94a3b8; margin:0.5rem 0 1.5rem;">Your email has been verified. You can now login to your account.</p>
          <a href="login.php" class="auth-btn auth-btn-primary" style="text-decoration:none; display:inline-flex;">
            <i class="bi bi-box-arrow-in-right"></i> Go to Login
          </a>
        </div>

      <?php else: ?>
        <!-- ========== REGISTER STEP ========== -->
        <form method="POST" action="">

          <!-- First Name / Last Name / Suffix -->
          <div class="auth-row-3" style="margin-bottom:0;">
            <div class="auth-field-col" style="margin-bottom:1rem;">
              <label class="auth-label">First Name <span style="color:#ef4444;">*</span></label>
              <input type="text"
                     class="auth-input js-name-input"
                     name="first_name"
                     required
                     maxlength="50"
                     autocomplete="given-name"
                     title="Letters only, up to 50 characters"
                     value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
              <?php if (!empty($errors['first_name'])): ?>
                <span class="auth-field-error"><?php echo $errors['first_name']; ?></span>
              <?php endif; ?>
            </div>
            <div class="auth-field-col" style="margin-bottom:1rem;">
              <label class="auth-label">Last Name <span style="color:#ef4444;">*</span></label>
              <input type="text"
                     class="auth-input js-name-input"
                     name="last_name"
                     required
                     maxlength="50"
                     autocomplete="family-name"
                     title="Letters only, up to 50 characters"
                     value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
              <?php if (!empty($errors['last_name'])): ?>
                <span class="auth-field-error"><?php echo $errors['last_name']; ?></span>
              <?php endif; ?>
            </div>
            <div class="auth-field-col" style="margin-bottom:1rem;">
              <label class="auth-label">Suffix</label>
              <input type="text"
                     class="auth-input js-name-input"
                     name="suffix"
                     placeholder="Jr, Sr"
                     maxlength="50"
                     autocomplete="honorific-suffix"
                     title="Letters only, up to 50 characters"
                     value="<?php echo htmlspecialchars($_POST['suffix'] ?? ''); ?>">
              <?php if (!empty($errors['suffix'])): ?>
                <span class="auth-field-error"><?php echo $errors['suffix']; ?></span>
              <?php endif; ?>
            </div>
          </div>

          <!-- Middle Name -->
          <div style="margin-bottom:1rem;">
            <label class="auth-label">Middle Name</label>
            <input type="text"
                   class="auth-input js-name-input"
                   name="middle_name"
                   maxlength="50"
                   autocomplete="additional-name"
                   title="Letters only, up to 50 characters"
                   value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>">
            <?php if (!empty($errors['middle_name'])): ?>
              <span class="auth-field-error"><?php echo $errors['middle_name']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Email -->
          <div style="margin-bottom:1rem;">
            <label class="auth-label"><i class="bi bi-envelope"></i> Email <span style="color:#ef4444;">*</span></label>
            <input type="email"
                   class="auth-input"
                   name="email"
                   required
                   placeholder="yourname@gmail.com"
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
            <span class="auth-field-hint">Use a valid Gmail or Yahoo email address</span>
            <?php if (!empty($errors['email'])): ?>
              <span class="auth-field-error"><?php echo $errors['email']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Phone -->
          <div style="margin-bottom:1rem;">
            <label class="auth-label"><i class="bi bi-phone"></i> Phone Number <span style="color:#ef4444;">*</span></label>
            <input type="tel"
                   class="auth-input"
                   name="phone"
                   required
                   maxlength="11"
                   pattern="09[0-9]{9}"
                   placeholder="09XXXXXXXXX"
                   inputmode="numeric"
                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
            <span class="auth-field-hint">Philippines mobile number â€” 11 digits (e.g. 09161234567)</span>
            <?php if (!empty($errors['phone'])): ?>
              <span class="auth-field-error"><?php echo $errors['phone']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Birthdate / Gender -->
          <div class="auth-row" style="margin-bottom:0;">
            <div style="margin-bottom:1rem;">
              <label class="auth-label"><i class="bi bi-calendar"></i> Birthdate</label>
              <?php
                $today  = new DateTime('today');
                $maxDob = $today->modify('-18 years')->format('Y-m-d');
                $minDob = (new DateTime('today'))->modify('-90 years')->format('Y-m-d');
              ?>
              <input type="date"
                     class="auth-input"
                     name="birthdate"
                     min="<?php echo $minDob; ?>"
                     max="<?php echo $maxDob; ?>"
                     value="<?php echo htmlspecialchars($_POST['birthdate'] ?? ''); ?>">
              <?php if (!empty($errors['birthdate'])): ?>
                <span class="auth-field-error"><?php echo $errors['birthdate']; ?></span>
              <?php endif; ?>
            </div>
            <div style="margin-bottom:1rem;">
              <label class="auth-label"><i class="bi bi-person"></i> Gender</label>
              <select class="auth-input auth-select" name="gender">
                <option value="">Select...</option>
                <option value="Male"   <?php echo (($_POST['gender'] ?? '') === 'Male')   ? 'selected' : ''; ?>>Male</option>
                <option value="Female" <?php echo (($_POST['gender'] ?? '') === 'Female') ? 'selected' : ''; ?>>Female</option>
                <option value="Other"  <?php echo (($_POST['gender'] ?? '') === 'Other')  ? 'selected' : ''; ?>>Other</option>
              </select>
            </div>
          </div>

          <!-- Address -->
          <div style="margin-bottom:1rem;">
            <div class="auth-label-row">
              <label class="auth-label"><i class="bi bi-geo-alt"></i> Address</label>
              <span class="auth-char-count" id="addressCount">0/200</span>
            </div>
            <textarea class="auth-input auth-textarea" name="address" id="addressInput" maxlength="200"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
            <?php if (!empty($errors['address'])): ?>
              <span class="auth-field-error"><?php echo $errors['address']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Password -->
          <div style="margin-bottom:1rem;">
            <label class="auth-label"><i class="bi bi-lock"></i> Password <span style="color:#ef4444;">*</span></label>
            <div class="auth-input-group">
              <input type="password"
                     class="auth-input"
                     name="password"
                     id="regPassword"
                     required
                     minlength="<?php echo PASSWORD_MIN_LENGTH; ?>"
                     maxlength="12">
              <button type="button" class="auth-eye-btn" onclick="toggleAuthPassword('regPassword','regPassIcon')">
                <i class="bi bi-eye" id="regPassIcon"></i>
              </button>
            </div>
            <span class="auth-field-hint">8â€“12 characters, at least 1 uppercase, 1 number &amp; 1 special character</span>
            <?php if (!empty($errors['password'])): ?>
              <span class="auth-field-error"><?php echo $errors['password']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Confirm Password -->
          <div style="margin-bottom:1rem;">
            <label class="auth-label"><i class="bi bi-lock-fill"></i> Confirm Password <span style="color:#ef4444;">*</span></label>
            <div class="auth-input-group">
              <input type="password"
                     class="auth-input"
                     name="confirm_password"
                     id="regConfirmPassword"
                     required>
              <button type="button" class="auth-eye-btn" onclick="toggleAuthPassword('regConfirmPassword','regConfirmIcon')">
                <i class="bi bi-eye" id="regConfirmIcon"></i>
              </button>
            </div>
            <?php if (!empty($errors['confirm_password'])): ?>
              <span class="auth-field-error"><?php echo $errors['confirm_password']; ?></span>
            <?php endif; ?>
          </div>

          <!-- Terms & Agreement -->
          <div style="margin-bottom:1rem;">
            <div class="auth-check-wrap">
              <input class="auth-check-input" type="checkbox" name="accept_terms" id="accept_terms" value="1"
                     <?php echo !empty($_POST['accept_terms']) ? 'checked' : ''; ?> required>
              <label class="auth-check-label" for="accept_terms">
                I have read and agree to the
                <button type="button" class="auth-link" onclick="document.getElementById('termsModal').style.display='flex'">
                  Terms &amp; Agreement
                </button>
                for using <?php echo APP_NAME; ?>.
              </label>
            </div>
            <?php if (!empty($errors['accept_terms'])): ?>
              <span class="auth-field-error"><?php echo $errors['accept_terms']; ?></span>
            <?php endif; ?>
          </div>

          <!-- reCAPTCHA -->
          <?php if (defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== ''): ?>
          <div style="margin-bottom:1rem; overflow:hidden;">
            <div class="g-recaptcha auth-recaptcha" data-sitekey="<?php echo htmlspecialchars(RECAPTCHA_SITE_KEY); ?>"></div>
            <?php if (!empty($errors['captcha'])): ?>
              <span class="auth-field-error"><?php echo $errors['captcha']; ?></span>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <button type="submit" class="auth-btn auth-btn-primary">
            <i class="bi bi-person-check"></i> Register
          </button>

        </form>
        <?php endif; ?>

      <div class="auth-footer">
        <p style="margin-bottom:0.3rem;">
          Already have an account? <a href="login.php">Login here</a>
        </p>
        <a href="index.php" class="auth-footer-sep" style="color:#64748b; font-size:0.82rem;">&#8592; Back to Home</a>
      </div>

    </div><!-- /auth-card -->
  </div><!-- /auth-right -->
</div><!-- /auth-page -->

<!-- Terms & Agreement Modal (dark) -->
<div id="termsModal" style="display:none; position:fixed; inset:0; z-index:9999; align-items:center; justify-content:center; background:rgba(0,0,0,0.75);">
  <div style="background:#0b1a30; border:1px solid rgba(56,189,248,0.25); border-radius:14px; max-width:600px; width:92%; max-height:80vh; display:flex; flex-direction:column; overflow:hidden;">
    <div style="padding:1.25rem 1.5rem; border-bottom:1px solid rgba(56,189,248,0.2); display:flex; justify-content:space-between; align-items:center;">
      <h5 style="color:#fff; margin:0; font-family:'Outfit',sans-serif;">Terms &amp; Agreement</h5>
      <button onclick="document.getElementById('termsModal').style.display='none'"
              style="background:none; border:none; color:#94a3b8; font-size:1.25rem; cursor:pointer; line-height:1;">&#x2715;</button>
    </div>
    <div style="padding:1.5rem; overflow-y:auto; color:#94a3b8; font-size:0.875rem; line-height:1.7;">
      <p class="small text-muted mb-3">Please read these terms carefully. By creating an account and booking appointments, you agree to the conditions below.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">1. Acceptable Use</h6>
      <p style="margin-bottom:1rem;">You agree to use <?php echo APP_NAME; ?> only for legitimate dental appointment scheduling. Creating fake accounts or submitting spam, fake bookings, or abusive content is strictly prohibited. We reserve the right to review suspicious activity and take appropriate action, including account suspension.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">2. Appointment Policies</h6>
      <p style="margin-bottom:1rem;">When you book an appointment, you agree to our scheduling rules, including any cancellation windows and no-show policies set by the clinic. Repeated no-shows or late cancellations may limit your ability to book online and can affect future scheduling privileges.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">3. Data Handling &amp; Privacy</h6>
      <p style="margin-bottom:1rem;">We collect your personal information only for clinic operations, appointment scheduling, and communication about your care. Your data is stored in secure systems with access limited to authorized clinic personnel. We do not sell your personal data.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">4. Medical &amp; Emergency Disclaimer</h6>
      <p style="margin-bottom:1rem;">This system is intended only for scheduling and managing dental appointments. It does not provide medical diagnosis, treatment, or emergency services. For emergencies, contact your local emergency services.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">5. Account Suspension &amp; Termination</h6>
      <p style="margin-bottom:1rem;">The clinic reserves the right to suspend or delete accounts that violate these terms, including abusive behavior, fraudulent use, security violations, or attempts to disrupt system operations.</p>
      <h6 style="color:#e2e8f0; font-weight:700; margin-bottom:0.4rem;">6. Security, Logging &amp; IP Address</h6>
      <p style="margin-bottom:0;">For security and fraud prevention, the system may record device and network details such as IP address, browser information, and login activity. These logs are visible only to authorized administrators.</p>
    </div>
    <div style="padding:1rem 1.5rem; border-top:1px solid rgba(56,189,248,0.2); text-align:right;">
      <button onclick="document.getElementById('termsModal').style.display='none'"
              style="background:rgba(56,189,248,0.15); border:1px solid rgba(56,189,248,0.3); color:#7dd3fc; border-radius:8px; padding:0.5rem 1.25rem; cursor:pointer; font-size:0.875rem;">
        Close
      </button>
    </div>
  </div>
</div>

<?php if (defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== ''): ?>
<script src="https://www.google.com/recaptcha/api.js" async defer></script>
<?php endif; ?>
<script>
  function toggleAuthPassword(fieldId, iconId) {
    const field = document.getElementById(fieldId);
    const icon  = document.getElementById(iconId);
    if (field.type === 'password') {
      field.type = 'text';
      icon.classList.replace('bi-eye','bi-eye-slash');
    } else {
      field.type = 'password';
      icon.classList.replace('bi-eye-slash','bi-eye');
    }
  }

  // Names: letters only, 50 characters. Phone: digits only, 11 max.
  document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.js-name-input').forEach(function(input) {
      input.addEventListener('input', function() {
        const cleaned = this.value.replace(/[0-9]/g, '').slice(0, 50);
        if (cleaned !== this.value) this.value = cleaned;
      });
    });

    const phoneInput = document.querySelector('input[name="phone"]');
    if (phoneInput) {
      phoneInput.addEventListener('input', function() {
        this.value = this.value.replace(/[^0-9]/g, '').slice(0, 11);
      });
    }

    const addressInput = document.getElementById('addressInput');
    const addressCount = document.getElementById('addressCount');
    if (addressInput && addressCount) {
      const updateAddressCount = function() {
        if (addressInput.value.length > 200) {
          addressInput.value = addressInput.value.slice(0, 200);
        }
        addressCount.textContent = addressInput.value.length + '/200';
      };
      addressInput.addEventListener('input', updateAddressCount);
      updateAddressCount();
    }

    // Birthdate validation
    const birthdateInput = document.querySelector('input[name="birthdate"]');
    if (birthdateInput) {
      birthdateInput.addEventListener('input', function() {
        const selectedDate = new Date(this.value);
        const currentYear  = new Date().getFullYear();
        if (selectedDate.getFullYear() > currentYear) {
          this.setCustomValidity('Birthdate year cannot exceed current year');
        } else if (selectedDate > new Date()) {
          this.setCustomValidity('Birthdate cannot be in the future');
        } else {
          this.setCustomValidity('');
        }
      });
    }
  });
</script>
</body>
</html>
