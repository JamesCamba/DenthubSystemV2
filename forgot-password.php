<?php
/**
 * Denthub Dental Clinic - Forgot Password with OTP
 */
require_once 'includes/config.php';
require_once 'includes/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';
require_once 'includes/mailer.php';

// Simple rate limiting for password reset attempts
if (!isset($_SESSION['reset_attempts'])) {
    $_SESSION['reset_attempts'] = 0;
}
if (!isset($_SESSION['reset_block_until'])) {
    $_SESSION['reset_block_until'] = 0;
}
if (!isset($_SESSION['reset_resend_count'])) {
    $_SESSION['reset_resend_count'] = 0;
}
if (!isset($_SESSION['reset_next_resend_at'])) {
    $_SESSION['reset_next_resend_at'] = 0;
}

$error = '';
$success = '';
$step = $_GET['step'] ?? 'request'; // request, verify, reset

// Handle resend code request
if ($step === 'verify' && isset($_POST['resend_code'])) {
    $email = sanitize($_POST['email'] ?? '');
    $now = time();

    if ($now < $_SESSION['reset_block_until']) {
        $error = 'Too many attempts. Please try again in 1 hour.';
    } elseif ($now < ($_SESSION['reset_next_resend_at'] ?? 0)) {
        $waitSecs = $_SESSION['reset_next_resend_at'] - $now;
        $waitMins = max(1, ceil($waitSecs / 60));
        $error = 'Please wait ' . $waitMins . ' minute(s) before requesting another code.';
    } elseif (empty($email)) {
        $error = 'Email address is required.';
    } else {
        $_SESSION['reset_attempts']++;
        if ($_SESSION['reset_attempts'] > 5) {
            $_SESSION['reset_block_until'] = time() + 3600;
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
        $db = getDB();
        
        // Check if email exists in patient_accounts
        $stmt = $db->prepare("SELECT account_id FROM patient_accounts WHERE email = ? AND is_verified = TRUE");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            $error = 'Email not found or account not verified.';
        } else {
            // Generate new verification code
            $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
            $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes'));
            
            // Invalidate old codes for this email
            $invalidateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE email = ? AND purpose = 'password_reset'");
            $invalidateStmt->bind_param("s", $email);
            $invalidateStmt->execute();
            
            // Save new verification code
            $codeStmt = $db->prepare("INSERT INTO email_verification_codes (email, verification_code, purpose, expires_at) 
                                      VALUES (?, ?, 'password_reset', ?)");
            $codeStmt->bind_param("sss", $email, $verification_code, $expires_at);
            
            if ($codeStmt->execute()) {
                // Get patient name for email
                $patientStmt = $db->prepare("SELECT p.first_name, p.last_name FROM patients p 
                                           JOIN patient_accounts pa ON p.patient_id = pa.patient_id 
                                           WHERE pa.email = ?");
                $patientStmt->bind_param("s", $email);
                $patientStmt->execute();
                $patientResult = $patientStmt->get_result();
                $patient = $patientResult->fetch_assoc();
                $patient_name = ($patient ? $patient['first_name'] . ' ' . $patient['last_name'] : 'Valued Patient');
                
                // Send verification email
                $mailer = getMailer();
                
                if ($mailer->sendVerificationCode($email, $verification_code, $patient_name, 'password_reset')) {
                    $success = 'Verification code has been resent to your email.';
                    $_SESSION['reset_resend_count'] = (int)$_SESSION['reset_resend_count'] + 1;
                    $cooldownMinutes = 5;
                    if ($_SESSION['reset_resend_count'] >= 2 && $_SESSION['reset_resend_count'] < 3) {
                        $cooldownMinutes = 15;
                    } elseif ($_SESSION['reset_resend_count'] >= 3) {
                        $cooldownMinutes = 30;
                    }
                    $_SESSION['reset_next_resend_at'] = $now + ($cooldownMinutes * 60);
                } else {
                    $error = 'Failed to resend verification email. Please try again.';
                }
            } else {
                $error = 'Error generating verification code. Please try again.';
            }
        }
        }
    }
}

// Handle password reset request
if ($step === 'request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    
    if (time() < $_SESSION['reset_block_until']) {
        $error = 'Too many attempts. Please try again in 1 hour.';
    } elseif (empty($email)) {
        $error = 'Please enter your email address.';
    } elseif (!validateAllowedEmailDomain($email)) {
        $error = 'Please use a valid Gmail or Yahoo email address.';
    } else {
        $_SESSION['reset_attempts']++;
        if ($_SESSION['reset_attempts'] > 5) {
            $_SESSION['reset_block_until'] = time() + 3600;
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
            $db = getDB();
            
            // Check if email exists in patient_accounts (verified accounts only)
            $stmt = $db->prepare("SELECT account_id FROM patient_accounts WHERE email = ? AND is_verified = TRUE");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 0) {
                $error = 'Email not found or account not verified.';
            } else {
                // Generate 6-digit verification code
                $verification_code = str_pad(rand(0, 999999), 6, '0', STR_PAD_LEFT);
                $expires_at = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                // Invalidate any old codes for this email
                $invalidateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE email = ? AND purpose = 'password_reset'");
                $invalidateStmt->bind_param("s", $email);
                $invalidateStmt->execute();
                
                // Save verification code
                $codeStmt = $db->prepare("INSERT INTO email_verification_codes (email, verification_code, purpose, expires_at) 
                                          VALUES (?, ?, 'password_reset', ?)");
                $codeStmt->bind_param("sss", $email, $verification_code, $expires_at);
                
                if (!$codeStmt->execute()) {
                    $error = 'Error generating verification code. Please try again.';
                } else {
                    // Get patient name for email
                    $patientStmt = $db->prepare("SELECT p.first_name, p.last_name FROM patients p 
                                               JOIN patient_accounts pa ON p.patient_id = pa.patient_id 
                                               WHERE pa.email = ?");
                    $patientStmt->bind_param("s", $email);
                    $patientStmt->execute();
                    $patientResult = $patientStmt->get_result();
                    $patient = $patientResult->fetch_assoc();
                    $patient_name = ($patient ? $patient['first_name'] . ' ' . $patient['last_name'] : 'Valued Patient');
                    
                    // Send verification email
                    $mailer = getMailer();
                    
                    if ($mailer->sendVerificationCode($email, $verification_code, $patient_name, 'password_reset')) {
                        // Store email in session for verification step
                        $_SESSION['password_reset_email'] = $email;
                        header('Location: forgot-password.php?step=verify&email=' . urlencode($email));
                        exit;
                    } else {
                        // Email sending failed - delete verification code
                        $deleteCodeStmt = $db->prepare("DELETE FROM email_verification_codes WHERE email = ? AND verification_code = ?");
                        $deleteCodeStmt->bind_param("ss", $email, $verification_code);
                        $deleteCodeStmt->execute();
                        $error = 'Failed to send verification email. Please try again.';
                    }
                }
            }
        }
    }
}

// Handle verification code submission
if ($step === 'verify' && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['resend_code'])) {
    $email = sanitize($_POST['email'] ?? '');
    $code = sanitize($_POST['verification_code'] ?? '');
    
    if (time() < $_SESSION['reset_block_until']) {
        $error = 'Too many attempts. Please try again in 1 hour.';
    } elseif (empty($email) || empty($code)) {
        $error = 'Please enter the verification code.';
    } else {
        $_SESSION['reset_attempts']++;
        if ($_SESSION['reset_attempts'] > 5) {
            $_SESSION['reset_block_until'] = time() + 3600;
            $error = 'Too many attempts. Please try again in 1 hour.';
        } else {
            $db = getDB();
            $stmt = $db->prepare("SELECT * FROM email_verification_codes 
                                  WHERE email = ? AND verification_code = ? 
                                  AND is_used = FALSE AND expires_at > NOW() 
                                  AND purpose = 'password_reset'
                                  ORDER BY created_at DESC LIMIT 1");
            $stmt->bind_param("ss", $email, $code);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $verification = $result->fetch_assoc();
                
                // Mark code as used
                $updateStmt = $db->prepare("UPDATE email_verification_codes SET is_used = TRUE WHERE code_id = ?");
                $updateStmt->bind_param("i", $verification['code_id']);
                $updateStmt->execute();
                
                // Store verified email in session for password reset step
                $_SESSION['password_reset_verified'] = $email;
                header('Location: forgot-password.php?step=reset&email=' . urlencode($email));
                exit;
            } else {
                $error = 'Invalid or expired verification code. Please try again.';
            }
        }
    }
}

// Handle password reset
if ($step === 'reset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    // Verify session
    if (!isset($_SESSION['password_reset_verified']) || $_SESSION['password_reset_verified'] !== $email) {
        $error = 'Session expired. Please start over.';
        $step = 'request';
    } elseif (empty($password) || empty($confirm_password)) {
        $error = 'Please enter and confirm your new password.';
    } elseif (strlen($password) < PASSWORD_MIN_LENGTH) {
        $error = 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters long.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        $db = getDB();
        
        // Get patient_id for logging
        $pidStmt = $db->prepare("SELECT patient_id FROM patient_accounts WHERE email = ? AND is_verified = TRUE");
        $pidStmt->bind_param("s", $email);
        $pidStmt->execute();
        $pidRow = $pidStmt->get_result()->fetch_assoc();
        $patient_id_for_log = $pidRow ? (int)$pidRow['patient_id'] : null;

        // Update password
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE patient_accounts SET password_hash = ? WHERE email = ? AND is_verified = TRUE");
        $stmt->bind_param("ss", $password_hash, $email);
        
        if ($stmt->execute()) {
            logActivity('password_changed', 'Patient password reset via forgot-password', null, $patient_id_for_log);
            // Clear session
            unset($_SESSION['password_reset_verified']);
            unset($_SESSION['password_reset_email']);
            
            $success = 'Password reset successfully! You can now <a href="login.php">login</a> with your new password.';
            $step = 'complete';
        } else {
            $error = 'Error updating password. Please try again.';
        }
    }
}
?>

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/forgot-modern.css">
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
      <h2 class="auth-left-tagline">Reset Your <span>Password.</span></h2>
      <p class="auth-left-sub">
        Follow the steps to regain access to your account securely.
      </p>
    </div>
  </div>

  <!-- RIGHT: Form -->
  <div class="auth-right">
    <div class="auth-card">

      <div class="auth-card-logo">
        <img src="assets/images/logobluetransparent.png" alt="<?php echo APP_NAME; ?>" onerror="this.style.display='none'">
        <h1 class="auth-card-title">Reset Password</h1>
        <p class="auth-card-subtitle">Enter your email to receive a verification code</p>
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
        <!-- VERIFY STEP -->
        <div class="auth-alert auth-alert-info">
          <i class="bi bi-envelope-check me-1"></i>
          Verification code sent to <strong><?php echo htmlspecialchars(maskEmail($_GET['email'] ?? '')); ?></strong>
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
              <i class="bi bi-check-circle"></i> Verify Code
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

      <?php elseif ($step === 'reset'): ?>
        <!-- RESET STEP -->
        <?php if (!isset($_SESSION['password_reset_verified']) || $_SESSION['password_reset_verified'] !== ($_GET['email'] ?? '')): ?>
          <div class="auth-alert auth-alert-danger">Session expired. Please start over.</div>
          <a href="forgot-password.php" class="auth-btn auth-btn-primary" style="text-decoration:none;">
            <i class="bi bi-arrow-left"></i> Start Over
          </a>
        <?php else: ?>
          <form method="POST" action="">
            <input type="hidden" name="email" value="<?php echo htmlspecialchars($_GET['email'] ?? ''); ?>">
            <div style="margin-bottom:1rem;">
              <label class="auth-label"><i class="bi bi-lock"></i> New Password <span style="color:#ef4444;">*</span></label>
              <div class="auth-input-group">
                <input type="password"
                       class="auth-input"
                       name="password"
                       id="newPassword"
                       required
                       minlength="<?php echo PASSWORD_MIN_LENGTH; ?>">
                <button type="button" class="auth-eye-btn" onclick="toggleAuthPassword('newPassword','newPassIcon')">
                  <i class="bi bi-eye" id="newPassIcon"></i>
                </button>
              </div>
              <span class="auth-field-hint">Minimum <?php echo PASSWORD_MIN_LENGTH; ?> characters</span>
            </div>
            <div style="margin-bottom:1.25rem;">
              <label class="auth-label"><i class="bi bi-lock-fill"></i> Confirm New Password <span style="color:#ef4444;">*</span></label>
              <div class="auth-input-group">
                <input type="password"
                       class="auth-input"
                       name="confirm_password"
                       id="confirmPassword"
                       required>
                <button type="button" class="auth-eye-btn" onclick="toggleAuthPassword('confirmPassword','confirmPassIcon')">
                  <i class="bi bi-eye" id="confirmPassIcon"></i>
                </button>
              </div>
            </div>
            <button type="submit" class="auth-btn auth-btn-primary">
              <i class="bi bi-check-lg"></i> Reset Password
            </button>
          </form>
        <?php endif; ?>

      <?php elseif ($step === 'complete'): ?>
        <!-- COMPLETE STEP -->
        <div style="text-align:center; padding:1.5rem 0;">
          <i class="bi bi-check-circle-fill" style="font-size:3.5rem; color:#10b981;"></i>
          <h3 style="color:#6ee7b7; margin-top:0.75rem; font-family:'Outfit',sans-serif;">Password Reset Complete!</h3>
          <p style="color:#94a3b8; margin:0.5rem 0 1.5rem;">Your password has been successfully reset. You can now login with your new password.</p>
          <a href="login.php" class="auth-btn auth-btn-primary" style="text-decoration:none; display:inline-flex; justify-content:center;">
            <i class="bi bi-box-arrow-in-right"></i> Go to Login
          </a>
        </div>

      <?php else: ?>
        <!-- REQUEST STEP -->
        <form method="POST" action="">
          <div style="margin-bottom:1.25rem;">
            <label class="auth-label"><i class="bi bi-envelope"></i> Email Address <span style="color:#ef4444;">*</span></label>
            <input type="email"
                   class="auth-input"
                   name="email"
                   required
                   autofocus
                   placeholder="Enter your registered email">
            <span class="auth-field-hint">We'll send a verification code to this email</span>
          </div>
          <button type="submit" class="auth-btn auth-btn-primary">
            <i class="bi bi-send"></i> Send Verification Code
          </button>
        </form>
      <?php endif; ?>

      <div class="auth-footer">
        <p style="margin-bottom:0.3rem;">
          Remember your password? <a href="login.php">Login here</a>
        </p>
        <a href="index.php" class="auth-footer-sep" style="color:#64748b; font-size:0.82rem;">&#8592; Back to Home</a>
      </div>

    </div><!-- /auth-card -->
  </div><!-- /auth-right -->

</div><!-- /auth-page -->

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
</script>
</body>
</html>
