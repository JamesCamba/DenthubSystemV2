<?php
/**
 * Denthub Dental Clinic - Patient Login
 */
// Prevent browser caching
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

require_once 'includes/config.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// Redirect if already logged in
if (isPatientLoggedIn()) {
    header('Location: patient/dashboard.php');
    exit;
}

if (isLoggedIn()) {
    // Redirect based on role
    $role = $_SESSION['role'];
    if ($role === 'admin' || $role === 'staff') {
        header('Location: admin/dashboard.php');
    } elseif ($role === 'dentist') {
        header('Location: dentist/dashboard.php');
    } elseif ($role === 'receptionist') {
        header('Location: receptionist/dashboard.php');
    } else {
        header('Location: admin/dashboard.php');
    }
    exit;
}

$error = '';
$login_identifier = getLoginClientIdentifier();
$attempt_type = 'unified';
$show_captcha = false;
$ip_address = getClientIpAddress();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = sanitize($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    // For reCAPTCHA v2 we only care about g-recaptcha-response.
    $captcha_token = $_POST['g-recaptcha-response'] ?? '';

    if (isIpLoginBlocked($ip_address)) {
        $error = 'Too many failed attempts from this network. Please try again later.';
    } elseif (isLoginLocked($login_identifier, $attempt_type)) {
        $mins = ceil((getLoginLockedUntil($login_identifier, $attempt_type) - time()) / 60);
        $error = 'Too many failed attempts. Please try again in ' . $mins . ' minute(s).';
    } elseif (empty($identifier) || empty($password)) {
        $error = 'Please enter email/username and password.';
    } else {
        if (loginNeedsCaptcha($login_identifier, $attempt_type)) {
            $has_captcha_key = defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== '';
            if ($has_captcha_key) {
                if ($captcha_token === '') {
                    $error = 'Please complete the verification below.';
                    $show_captcha = true;
                    recordCaptchaFailureAndMaybeLock($login_identifier, $attempt_type);
                } elseif (!verifyRecaptchaV2($captcha_token)) {
                    $error = 'Verification failed. Please try again.';
                    $show_captcha = true;
                    recordCaptchaFailureAndMaybeLock($login_identifier, $attempt_type);
                } else {
                    // CAPTCHA solved – reset attempt counter for this device.
                    recordLoginCaptchaPassed($login_identifier, $attempt_type, true);
                    clearCaptchaFailures($login_identifier, $attempt_type);
                }
            } else {
                // No configured key; treat as passed but still record marker.
                recordLoginCaptchaPassed($login_identifier, $attempt_type, false);
            }
        }

        if ($error === '') {
            if (patientLogin($identifier, $password)) {
                clearLoginAttempts($login_identifier, $attempt_type);
                header('Location: patient/dashboard.php');
                exit;
            }
            if (login($identifier, $password)) {
                clearLoginAttempts($login_identifier, $attempt_type);
                if (!empty($_SESSION['must_change_password'])) {
                    header('Location: admin/force-password-change.php');
                    exit;
                }
                $role = $_SESSION['role'] ?? '';
                if ($role === 'admin' || $role === 'staff') {
                    header('Location: admin/dashboard.php');
                } elseif ($role === 'dentist') {
                    header('Location: dentist/dashboard.php');
                } elseif ($role === 'receptionist') {
                    header('Location: receptionist/dashboard.php');
                } else {
                    header('Location: admin/dashboard.php');
                }
                exit;
            }
            $lockInfo = recordFailedLoginAttempt($login_identifier, $attempt_type);
            $just_locked = !empty($lockInfo['locked']);
            $lock_minutes = (int)($lockInfo['lock_minutes'] ?? 0);
            // IP-level tracking for global abuse detection (mirror account lock duration)
            recordFailedLoginIp($ip_address, $lock_minutes);
            if ($just_locked && $lock_minutes > 0) {
                $error = 'Too many failed attempts. This device is temporarily locked for ' . $lock_minutes . ' minute(s).';
            } else {
                $error = 'Invalid email/username or password.';
                logActivity('login_failed', 'Attempt: ' . substr($identifier, 0, 100), null, null, $identifier, null, 'guest');
                if (loginNeedsCaptcha($login_identifier, $attempt_type)) {
                    $show_captcha = true;
                }
            }
        }
    }
} else {
    $show_captcha = loginNeedsCaptcha($login_identifier, $attempt_type);
}

// ---- LOGIN PAGE HTML ----
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/login-modern.css">
</head>
<body>
<div class="auth-page">

  <!-- LEFT: Image + branding -->
  <div class="auth-left">
    <!-- Tooth watermark -->
    <svg class="auth-left-deco" viewBox="0 0 200 200" xmlns="http://www.w3.org/2000/svg" fill="currentColor">
      <path d="M100 10 C60 10, 20 40, 20 80 C20 110, 35 130, 50 160 C65 190, 80 195, 100 180 C120 195, 135 190, 150 160 C165 130, 180 110, 180 80 C180 40, 140 10, 100 10 Z"/>
    </svg>

    <div class="auth-left-content">
      <!-- Brand -->
      <div class="auth-brand">
        <img src="assets/images/logobluetransparent.png" alt="<?php echo APP_NAME; ?>" onerror="this.style.display='none'">
        <div>
          <span class="auth-brand-text">Denthub</span>
          <span class="auth-brand-sub">Dental Care Center</span>
        </div>
      </div>

      <h2 class="auth-left-tagline">Your Smile is Our <span>Priority.</span></h2>
      <p class="auth-left-sub">
        Modern, painless dental care with patient-centered service.<br>
        Serving Metro Manila across two branches.
      </p>
    </div>
  </div>

  <!-- RIGHT: Login form -->
  <div class="auth-right">
    <div class="auth-card">

      <!-- Logo / heading -->
      <div class="auth-card-logo">
        <img src="assets/images/logobluetransparent.png" alt="<?php echo APP_NAME; ?>" onerror="this.style.display='none'">
        <h1 class="auth-card-title">Login</h1>
        <p class="auth-card-subtitle">Login to access your account</p>
      </div>

      <div class="auth-divider"></div>

      <?php if ($error): ?>
        <div class="auth-alert auth-alert-danger">
          <i class="bi bi-exclamation-circle me-1"></i><?php echo htmlspecialchars($error); ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($show_captcha) && defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== ''): ?>
        <div class="auth-alert auth-alert-info">
          <i class="bi bi-shield-check me-1"></i>Please complete the verification below to continue.
        </div>
      <?php endif; ?>

      <form method="POST" action="" id="loginForm">

        <!-- Email / Username -->
        <div style="margin-bottom:1.1rem;">
          <label class="auth-label">
            <i class="bi bi-envelope"></i> Email or Username
          </label>
          <input type="text"
                 class="auth-input"
                 name="email"
                 required
                 autofocus
                 placeholder="Enter email or username"
                 value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>

        <!-- Password -->
        <div style="margin-bottom:0.5rem;">
          <label class="auth-label">
            <i class="bi bi-lock"></i> Password
          </label>
          <div class="auth-input-group">
            <input type="password"
                   class="auth-input"
                   name="password"
                   id="loginPassword"
                   required
                   placeholder="Enter password">
            <button type="button" class="auth-eye-btn" onclick="toggleAuthPassword('loginPassword','loginPassIcon')">
              <i class="bi bi-eye" id="loginPassIcon"></i>
            </button>
          </div>
        </div>

        <!-- Forgot -->
        <div style="text-align:right; margin-bottom:1.25rem;">
          <a href="forgot-password.php" class="auth-forgot">Forgot Password?</a>
        </div>

        <?php if (!empty($show_captcha) && defined('RECAPTCHA_SITE_KEY') && RECAPTCHA_SITE_KEY !== ''): ?>
          <div style="margin-bottom:1.1rem;">
            <div class="g-recaptcha" data-sitekey="<?php echo htmlspecialchars(RECAPTCHA_SITE_KEY); ?>"></div>
          </div>
        <?php endif; ?>

        <button type="submit" class="auth-btn auth-btn-primary">
          <i class="bi bi-box-arrow-in-right"></i> Login
        </button>

      </form>

      <div class="auth-footer">
        <p style="margin-bottom:0.3rem;">
          Don't have an account? <a href="register.php">Register here</a>
        </p>
        <a href="index.php" class="auth-footer-sep" style="color:#64748b; font-size:0.82rem;">&#8592; Back to Home</a>
      </div>

    </div><!-- /auth-card -->
  </div><!-- /auth-right -->

</div><!-- /auth-page -->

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
</script>
</body>
</html>

