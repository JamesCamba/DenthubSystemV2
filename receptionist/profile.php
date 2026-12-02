<?php
/**
 * Denthub Dental Clinic - Receptionist Profile / account settings
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireRole('receptionist');

$db = getDB();
$user = getCurrentUser();
$message = null;
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current = (string)($_POST['current_password'] ?? '');
    $new = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if (!password_verify($current, (string)$user['password_hash'])) {
        $message = 'Your current password is incorrect.';
        $messageType = 'danger';
    } elseif (strlen($new) < PASSWORD_MIN_LENGTH) {
        $message = 'The new password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
        $messageType = 'danger';
    } elseif ($new !== $confirm) {
        $message = 'The new passwords do not match.';
        $messageType = 'danger';
    } elseif (!validatePasswordStrength($new)) {
        $message = 'Use at least one uppercase letter, one lowercase letter and one number.';
        $messageType = 'danger';
    } else {
        $hash = password_hash($new, PASSWORD_DEFAULT);
        $stmt = $db->prepare('UPDATE users SET password_hash = ?, must_change_password = FALSE WHERE user_id = ?');
        $stmt->bind_param('si', $hash, $user['user_id']);
        if ($stmt->execute()) {
            $_SESSION['must_change_password'] = false;
            logActivity('password_changed', 'Receptionist changed their password', (int)$user['user_id']);
            $message = 'Password updated.';
        } else {
            $message = 'Could not update your password.';
            $messageType = 'danger';
        }
    }
}

$branchName = '';
if (!empty($user['branch_id'])) {
    $stmt = $db->prepare('SELECT branch_name FROM branches WHERE branch_id = ?');
    $stmt->bind_param('i', $user['branch_id']);
    $stmt->execute();
    $branchName = (string)($stmt->get_result()->fetch_assoc()['branch_name'] ?? '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4"><i class="bi bi-person-gear me-2"></i>Profile</h1>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Account</h5></div>
                    <div class="card-body">
                        <dl class="row mb-0 dh-detail-list">
                            <dt class="col-4">Name</dt><dd class="col-8"><?php echo htmlspecialchars($user['full_name']); ?></dd>
                            <dt class="col-4">Username</dt><dd class="col-8"><?php echo htmlspecialchars($user['username']); ?></dd>
                            <dt class="col-4">Email</dt><dd class="col-8"><?php echo htmlspecialchars($user['email']); ?></dd>
                            <dt class="col-4">Role</dt><dd class="col-8"><span class="badge bg-warning text-dark">Receptionist</span></dd>
                            <dt class="col-4">Branch</dt><dd class="col-8"><?php echo htmlspecialchars($branchName ?: 'Not assigned'); ?></dd>
                            <dt class="col-4">Account created</dt><dd class="col-8"><?php echo htmlspecialchars(formatDateTimeUtcToApp($user['created_at'] ?? '')); ?></dd>
                        </dl>
                        <p class="small text-muted mt-3 mb-0">Your branch assignment can only be changed by an administrator.</p>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Change password</h5></div>
                    <div class="card-body">
                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label" for="current_password">Current password</label>
                                <input type="password" class="form-control" id="current_password" name="current_password" required autocomplete="current-password">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="new_password">New password</label>
                                <input type="password" class="form-control" id="new_password" name="new_password" minlength="<?php echo (int)PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="confirm_password">Confirm new password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" minlength="<?php echo (int)PASSWORD_MIN_LENGTH; ?>" required autocomplete="new-password">
                            </div>
                            <button class="btn btn-primary" name="change_password" value="1">Update password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
