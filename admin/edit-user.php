<?php
/**
 * Denthub Dental Clinic - Edit User (Admin Only)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/booking-rules.php';

requireRole('admin');

$db = getDB();
$error = '';
$success = '';
$blockedAppointments = [];

$user_id = intval($_GET['id'] ?? 0);
if ($user_id <= 0) {
    header('Location: users.php');
    exit;
}

// Fetch user
$stmt = $db->prepare("SELECT u.*, d.dentist_id, d.license_number
                      FROM users u
                      LEFT JOIN dentists d ON u.user_id = d.user_id
                      WHERE u.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header('Location: users.php');
    exit;
}

$dentist_id = $user['dentist_id'] ?? null;

// Fetch branches
$branches = $db->query("SELECT * FROM branches WHERE is_active = TRUE");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = sanitize($_POST['username'] ?? '');
    $email = sanitize($_POST['email'] ?? '');
    $full_name = sanitize($_POST['full_name'] ?? '');
    $role = sanitize($_POST['role'] ?? $user['role']);
    if (!in_array($role, ['admin', 'dentist', 'staff', 'receptionist'], true)) {
        $role = $user['role'];
    }
    $phone = sanitize($_POST['phone'] ?? '');
    // An account's branch is fixed at creation. Ignore any branch_id sent in the
    // request and keep the branch already stored on the account.
    $existing_branch_id = (int)($user['branch_id'] ?? 0);
    // PostgreSQL: is_active is boolean – store as text and cast in SQL
    $is_active = isset($_POST['is_active']) ? 'true' : 'false';

    $license_number = sanitize($_POST['license_number'] ?? '');

    $existingRole = (string)($user['role'] ?? '');
    $newIsActive = isset($_POST['is_active']);
    if ($existingRole === 'dentist' && !empty($dentist_id) && (!$newIsActive || $role !== 'dentist')) {
        $blockedAppointments = dentistFutureActiveAppointments((int)$dentist_id);
    }

    if (empty($username) || empty($email) || empty($full_name)) {
        $error = 'Please fill in all required fields.';
    } elseif (!validateEmail($email)) {
        $error = 'Invalid email address.';
    } elseif ($blockedAppointments) {
        $error = 'This dentist still has ' . count($blockedAppointments)
            . ' future pending or confirmed appointment(s). Reassign them to another active dentist before deactivating this account or changing its role.';
    } else {
        // Check uniqueness of username/email for other users
        $checkStmt = $db->prepare("SELECT user_id FROM users WHERE (username = ? OR email = ?) AND user_id <> ?");
        $checkStmt->bind_param("ssi", $username, $email, $user_id);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $error = 'Username or email already exists for another user.';
        } else {
            // Update user (PostgreSQL boolean cast for is_active)
            $updStmt = $db->prepare("UPDATE users 
                                     SET username = ?, email = ?, full_name = ?, role = ?, phone = ?, is_active = CAST(? AS BOOLEAN)
                                     WHERE user_id = ?");
            $updStmt->bind_param("ssssssi", $username, $email, $full_name, $role, $phone, $is_active, $user_id);

            if ($updStmt->execute()) {
                // Handle dentist-specific data
                if ($role === 'dentist') {
                    // Ensure dentist record exists and keep its is_active in sync
                    // with the account status. Never delete the dentist record.
                    if (!$dentist_id) {
                        $dStmt = $db->prepare("INSERT INTO dentists (user_id, license_number, branch_id, is_active)
                                               VALUES (?, ?, ?, CAST(? AS BOOLEAN))");
                        $dStmt->bind_param("isis", $user_id, $license_number, $existing_branch_id, $is_active);
                        if ($dStmt->execute()) {
                            $dentist_id = $db->insert_id;
                        }
                    } else {
                        $dStmt = $db->prepare("UPDATE dentists
                                               SET license_number = ?, is_active = CAST(? AS BOOLEAN)
                                               WHERE dentist_id = ?");
                        $dStmt->bind_param("ssi", $license_number, $is_active, $dentist_id);
                        $dStmt->execute();
                    }

                    // Every dentist performs every active service; keep links complete.
                    if ($dentist_id) {
                        $mIns = $db->prepare("INSERT INTO dentist_service_mastery (dentist_id, service_id)
                                             SELECT ?, service_id FROM services WHERE is_active = TRUE
                                             ON CONFLICT (dentist_id, service_id) DO NOTHING");
                        $mIns->bind_param("i", $dentist_id);
                        $mIns->execute();
                    }
                } else {
                    // If role is not dentist, optionally deactivate dentist record
                    if ($dentist_id) {
                        $dStmt = $db->prepare("UPDATE dentists SET is_active = FALSE WHERE dentist_id = ?");
                        $dStmt->bind_param("i", $dentist_id);
                        $dStmt->execute();
                    }
                }

                $success = 'User updated successfully.';

                // Refresh user data
                header('Location: edit-user.php?id=' . $user_id . '&updated=1');
                exit;
            } else {
                $error = 'Error updating user. Please try again.';
            }
        }
    }
}

// Reload latest data when redirected with updated flag
if (isset($_GET['updated'])) {
    $success = 'User updated successfully.';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title">Edit User</h1>
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div></div>
            <a href="users.php" class="btn btn-secondary">
                <i class="bi bi-arrow-left"></i> Back to Users
            </a>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <?php echo htmlspecialchars($error); ?>
                <?php if ($blockedAppointments): ?>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($blockedAppointments as $appointment): ?>
                            <li>
                                <a href="view-appointment.php?id=<?php echo (int)$appointment['appointment_id']; ?>">
                                    <?php echo htmlspecialchars((string)$appointment['appointment_number']); ?>
                                </a>
                                &mdash; <?php echo htmlspecialchars((string)$appointment['appointment_date'] . ' ' . substr((string)$appointment['appointment_time'], 0, 5)); ?>
                                (<?php echo htmlspecialchars(ucfirst((string)$appointment['status'])); ?>)
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="card denthub-card-rounded shadow-sm">
            <div class="denthub-card-header text-white">
                <h5 class="mb-0">Edit User</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <div class="row">
                        <div class="col-lg-6">
                            <h6 class="text-primary border-bottom pb-2 mb-3">User Details</h6>
                            <div class="mb-3">
                                <label class="form-label">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="username" required
                                       value="<?php echo htmlspecialchars($_POST['username'] ?? $user['username']); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" required
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? $user['email']); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="full_name" required
                                       value="<?php echo htmlspecialchars($_POST['full_name'] ?? $user['full_name']); ?>">
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Role <span class="text-danger">*</span></label>
                                <select class="form-select" name="role" id="role" required>
                                    <option value="admin" <?php echo (($user['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                                    <option value="dentist" <?php echo (($user['role'] ?? '') === 'dentist') ? 'selected' : ''; ?>>Dentist</option>
                                    <option value="receptionist" <?php echo (($user['role'] ?? '') === 'receptionist') ? 'selected' : ''; ?>>Receptionist</option>
                                    <option value="staff" <?php echo (($user['role'] ?? '') === 'staff') ? 'selected' : ''; ?>>Staff</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="tel" class="form-control" name="phone" maxlength="11" pattern="09[0-9]{9}" placeholder="09XXXXXXXXX"
                                       value="<?php echo htmlspecialchars($_POST['phone'] ?? $user['phone']); ?>">
                            </div>
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_active" id="is_active"
                                           <?php echo (($user['is_active'] ?? true) ? 'checked' : ''); ?>>
                                    <label class="form-check-label" for="is_active">
                                        Account is active
                                    </label>
                                </div>
                            </div>
                            <?php
                            // Branch is now managed by dentists themselves from their dashboard;
                            // keep it read-only in this admin form to avoid overriding doctor choices.
                            $branches->data_seek(0);
                            $selectedBranchName = '';
                            while ($branch = $branches->fetch_assoc()) {
                                if ((int)$branch['branch_id'] === (int)$user['branch_id']) {
                                    $selectedBranchName = $branch['branch_name'];
                                    break;
                                }
                            }
                            ?>
                            <div class="mb-3">
                                <label class="form-label">Branch (assigned at account creation)</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($selectedBranchName ?: 'Not set'); ?>" disabled>
                            </div>
                        </div>
                        <div class="col-lg-6" id="dentistFieldsCol" style="display: none;">
                            <h6 class="text-primary border-bottom pb-2 mb-3">Dentist Information</h6>
                            <div class="mb-3">
                                <label class="form-label">License Number</label>
                                <input type="text" class="form-control" name="license_number"
                                       value="<?php echo htmlspecialchars($_POST['license_number'] ?? ($user['license_number'] ?? '')); ?>">
                            </div>
                            <div class="alert alert-light border py-2">
                                <i class="bi bi-check2-circle text-success me-1"></i>
                                All active services are linked to every dentist automatically.
                            </div>
                        </div>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-3">
                        <a href="users.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('role').addEventListener('change', function() {
            const col = document.getElementById('dentistFieldsCol');
            col.style.display = (this.value === 'dentist') ? 'block' : 'none';
        });
        document.getElementById('role').dispatchEvent(new Event('change'));
    </script>
</body>
</html>

