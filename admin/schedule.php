<?php
/**
 * Denthub Dental Clinic - Clinic Schedule / Blocked Dates (Admin)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/mailer.php';

requireRole('admin');

$db = getDB();
$error = '';
$success = '';
$pending_block_confirmation = null;

// Branch list for tabs and dropdown
$branches_list = [];
$br = $db->query("SELECT branch_id, branch_name FROM branches WHERE is_active = TRUE ORDER BY branch_id");
while ($row = $br->fetch_assoc()) {
    $branches_list[] = $row;
}

// Selected branch for viewing blocked dates (from GET or first branch)
$view_branch_id = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : (isset($branches_list[0]) ? (int)$branches_list[0]['branch_id'] : 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_block'])) {
        $block_date = $_POST['block_date'] ?? '';
        $reason = sanitize($_POST['reason'] ?? '');
        $branch_id = isset($_POST['branch_id']) ? (int)$_POST['branch_id'] : 0;
        $confirm_block = !empty($_POST['confirm_block']);
        $notify_patients = isset($_POST['notify_patients']) && $_POST['notify_patients'] === '1';

        if (empty($block_date)) {
            $error = 'Please select a date to block.';
        } elseif ($branch_id <= 0) {
            $error = 'Please select a branch.';
        } else {
            $check = $db->prepare("SELECT block_id FROM blocked_dates WHERE block_date = ? AND branch_id = ?");
            $check->bind_param("si", $block_date, $branch_id);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error = 'This date is already configured for this branch.';
            } else {
                // Check for existing appointments on this date/branch that will be affected
                $confStmt = $db->prepare("
                    SELECT COUNT(*) AS cnt
                    FROM appointments
                    WHERE appointment_date = ?
                      AND branch_id = ?
                      AND status IN ('pending', 'confirmed')
                ");
                $confStmt->bind_param("si", $block_date, $branch_id);
                $confStmt->execute();
                $confRow = $confStmt->get_result()->fetch_assoc();
                $affected_count = (int)($confRow['cnt'] ?? 0);

                if ($affected_count > 0 && !$confirm_block) {
                    // Show confirmation UI to admin before proceeding
                    $pending_block_confirmation = [
                        'block_date' => $block_date,
                        'reason' => $reason,
                        'branch_id' => $branch_id,
                        'affected_count' => $affected_count,
                    ];
                } else {
                    // Proceed with blocking the date
                    $stmt = $db->prepare("INSERT INTO blocked_dates (block_date, reason, branch_id, is_active) 
                                          VALUES (?, ?, ?, TRUE)");
                    $stmt->bind_param("ssi", $block_date, $reason, $branch_id);
                    if ($stmt->execute()) {
                        $success = 'Date blocked successfully.';

                        // If there are affected appointments and admin confirmed, cancel them
                        if ($affected_count > 0 && $confirm_block) {
                            $mailer = getMailer();
                            $cancelReason = $reason ?: 'Clinic is closed on this date.';

                            // Fetch all affected appointments with patient & service details
                            $aptStmt = $db->prepare("
                                SELECT a.appointment_id,
                                       a.appointment_number,
                                       a.appointment_date,
                                       a.appointment_time,
                                       a.patient_id,
                                       p.first_name,
                                       p.last_name,
                                       COALESCE(p.email, pa.email) AS patient_email,
                                       s.service_name,
                                       u.full_name AS dentist_name
                                FROM appointments a
                                JOIN patients p ON a.patient_id = p.patient_id
                                LEFT JOIN patient_accounts pa ON pa.patient_id = p.patient_id
                                JOIN services s ON a.service_id = s.service_id
                                LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
                                LEFT JOIN users u ON d.user_id = u.user_id
                                WHERE a.appointment_date = ?
                                  AND a.branch_id = ?
                                  AND a.status IN ('pending', 'confirmed')
                            ");
                            $aptStmt->bind_param("si", $block_date, $branch_id);
                            $aptStmt->execute();
                            $aptResult = $aptStmt->get_result();

                            while ($apt = $aptResult->fetch_assoc()) {
                                $appointment_id = (int)$apt['appointment_id'];

                                // Cancel the appointment and record the cancellation reason
                                $upd = $db->prepare("
                                    UPDATE appointments
                                    SET status = 'cancelled',
                                        cancellation_reason = ?,
                                        updated_at = NOW()
                                    WHERE appointment_id = ?
                                      AND status IN ('pending', 'confirmed')
                                ");
                                $upd->bind_param("si", $cancelReason, $appointment_id);
                                $upd->execute();

                                // Optionally notify the patient via email
                                if ($notify_patients && !empty($apt['patient_email'])) {
                                    $patient_name = trim(($apt['first_name'] ?? '') . ' ' . ($apt['last_name'] ?? ''));
                                    $appointmentData = [
                                        'appointment_number' => $apt['appointment_number'],
                                        'service' => $apt['service_name'],
                                        'date' => formatDate($apt['appointment_date']),
                                        'time' => formatTime($apt['appointment_time']),
                                        'dentist' => $apt['dentist_name'] ?? 'TBD',
                                    ];
                                    try {
                                        $mailer->sendBlockedDateCancellation(
                                            $apt['patient_email'],
                                            $patient_name,
                                            $appointmentData,
                                            $cancelReason
                                        );
                                    } catch (Exception $e) {
                                        error_log('Failed to send blocked-date cancellation email: ' . $e->getMessage());
                                    }
                                }
                            }
                        }
                    } else {
                        $error = 'Error blocking date. Please try again.';
                    }
                }
            }
        }
    }

    if (isset($_POST['toggle_block'])) {
        $block_id  = intval($_POST['block_id'] ?? 0);
        $branch_id = intval($_POST['branch_id'] ?? $view_branch_id);
        $is_active = intval($_POST['is_active'] ?? 0) ? 'true' : 'false';

        if ($block_id > 0) {
            $stmt = $db->prepare("UPDATE blocked_dates SET is_active = CAST(? AS BOOLEAN) WHERE block_id = ? AND branch_id = ?");
            $stmt->bind_param("sii", $is_active, $block_id, $branch_id);
            $stmt->execute();
            $success = 'Schedule updated successfully.';
        }
    }
}

// Load blocked dates for selected branch
$stmt = $db->prepare("SELECT * FROM blocked_dates WHERE branch_id = ? ORDER BY block_date ASC");
$stmt->bind_param("i", $view_branch_id);
$stmt->execute();
$blocked_dates = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title"><i class="bi bi-calendar-week me-2"></i> Clinic Schedule / Closed Dates</h1>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="row">
            <div class="col-lg-5 mb-4">
                <div class="card denthub-card-rounded shadow-sm">
                    <div class="schedule-tab-block text-white">
                        <h5 class="mb-0"><i class="bi bi-calendar-x me-2"></i> Block a Date</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($pending_block_confirmation)): ?>
                            <div class="alert alert-warning">
                                <p class="mb-2">
                                    This will affect <strong><?php echo (int)$pending_block_confirmation['affected_count']; ?></strong>
                                    patient(s) with appointments on
                                    <strong><?php echo formatDate($pending_block_confirmation['block_date']); ?></strong>.
                                </p>
                                <p class="mb-3">Do you want to proceed and cancel those appointments?</p>
                                <div class="d-flex flex-wrap gap-2">
                                    <form method="POST" action="">
                                        <input type="hidden" name="branch_id" value="<?php echo (int)$pending_block_confirmation['branch_id']; ?>">
                                        <input type="hidden" name="block_date" value="<?php echo htmlspecialchars($pending_block_confirmation['block_date']); ?>">
                                        <input type="hidden" name="reason" value="<?php echo htmlspecialchars($pending_block_confirmation['reason']); ?>">
                                        <input type="hidden" name="add_block" value="1">
                                        <input type="hidden" name="confirm_block" value="1">
                                        <input type="hidden" name="notify_patients" value="1">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            Cancel &amp; Notify Patients
                                        </button>
                                    </form>
                                    <form method="POST" action="">
                                        <input type="hidden" name="branch_id" value="<?php echo (int)$pending_block_confirmation['branch_id']; ?>">
                                        <input type="hidden" name="block_date" value="<?php echo htmlspecialchars($pending_block_confirmation['block_date']); ?>">
                                        <input type="hidden" name="reason" value="<?php echo htmlspecialchars($pending_block_confirmation['reason']); ?>">
                                        <input type="hidden" name="add_block" value="1">
                                        <input type="hidden" name="confirm_block" value="1">
                                        <input type="hidden" name="notify_patients" value="0">
                                        <button type="submit" class="btn btn-outline-danger btn-sm">
                                            Cancel Without Email
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label class="form-label">Branch <span class="text-danger">*</span></label>
                                <select class="form-select" name="branch_id" required>
                                    <?php foreach ($branches_list as $b): ?>
                                        <option value="<?php echo (int)$b['branch_id']; ?>"><?php echo htmlspecialchars($b['branch_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Date to Block <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="block_date"
                                       min="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Reason (optional)</label>
                                <input type="text" class="form-control" name="reason"
                                       placeholder="Holiday, maintenance, etc.">
                            </div>
                            <div class="d-grid">
                                <button type="submit" name="add_block" value="1" class="btn btn-primary">
                                    Block Date
                                </button>
                            </div>
                            <small class="text-muted d-block mt-2">
                                Blocked dates will be unavailable for patients when booking appointments for that branch.
                            </small>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 mb-4">
                <div class="card denthub-card-rounded shadow-sm">
                    <ul class="nav nav-tabs border-0">
                        <?php foreach ($branches_list as $b): 
                            $bid = (int)$b['branch_id'];
                            $active = ($bid === $view_branch_id);
                        ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $active ? 'active' : ''; ?> schedule-tab-blocked text-white rounded-0" 
                               href="?branch_id=<?php echo $bid; ?>">
                                <i class="bi bi-calendar-event me-2"></i> Blocked Dates (<?php echo htmlspecialchars($b['branch_name']); ?>)
                            </a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="card-body">
                        <?php if ($blocked_dates->num_rows > 0): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Reason</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($row = $blocked_dates->fetch_assoc()): ?>
                                            <tr>
                                                <td><?php echo formatDate($row['block_date']); ?></td>
                                                <td><?php echo htmlspecialchars($row['reason'] ?? ''); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $row['is_active'] ? 'danger' : 'secondary'; ?>">
                                                        <?php echo $row['is_active'] ? 'Active (Blocked)' : 'Inactive'; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <form method="POST" action="" class="d-inline">
                                                        <input type="hidden" name="block_id" value="<?php echo $row['block_id']; ?>">
                                                        <input type="hidden" name="branch_id" value="<?php echo $view_branch_id; ?>">
                                                        <input type="hidden" name="is_active" value="<?php echo $row['is_active'] ? 0 : 1; ?>">
                                                        <button type="submit" name="toggle_block" value="1"
                                                                class="btn btn-sm btn-outline-<?php echo $row['is_active'] ? 'secondary' : 'success'; ?>">
                                                            <?php echo $row['is_active'] ? 'Deactivate' : 'Activate'; ?>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php else: ?>
                            <p class="text-muted mb-0">No blocked dates configured for this branch.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
