<?php
/**
 * Denthub Dental Clinic - Receptionist Appointment Details (branch scoped)
 * Includes treatment records, before/after images, deletion requests and history.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/notifications.php';
require_once '../includes/treatment-record-actions.php';
require_once '../includes/appointment-detail-shared.php';

requireRole('receptionist');

$branchId = (int)($_SESSION['branch_id'] ?? 0);
$appointment_id = (int)($_GET['id'] ?? 0);
$db = getDB();

$stmt = $db->prepare(
    "SELECT a.*, p.*, s.service_name, s.price, u.full_name AS dentist_name, b.branch_name
     FROM appointments a
     JOIN patients p ON a.patient_id = p.patient_id
     JOIN services s ON a.service_id = s.service_id
     LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
     LEFT JOIN users u ON d.user_id = u.user_id
     LEFT JOIN branches b ON a.branch_id = b.branch_id
     WHERE a.appointment_id = ? AND a.branch_id = ?"
);
$stmt->bind_param('ii', $appointment_id, $branchId);
$stmt->execute();
$appointment = $stmt->get_result()->fetch_assoc();

if (!$appointment) {
    header('Location: appointments.php');
    exit;
}

$recordMessage = null;
$reschedule_error = '';
$status_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $status_error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $status = sanitize($_POST['status']);
        $notes = sanitize($_POST['notes'] ?? '');
        $current_status = $appointment['status'];
        if ($status === $current_status) {
            header('Location: view-appointment.php?id=' . $appointment_id . '&unchanged=1');
            exit;
        }
        $allowed_statuses = array_keys(getAvailableStatusOptions($current_status, $appointment['appointment_date'], $appointment['appointment_time'] ?? null));
        if (in_array($status, $allowed_statuses, true) && updateAppointmentStatus($appointment_id, $status, $notes, $_SESSION['user_id'] ?? null)) {
            header('Location: view-appointment.php?id=' . $appointment_id . '&updated=1');
            exit;
        }
        $status_error = 'That status change is not allowed.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reschedule'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $reschedule_error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $new_date = sanitize($_POST['reschedule_date'] ?? '');
        $new_time = sanitize($_POST['reschedule_time'] ?? '');
        if (in_array($appointment['status'], ['pending', 'confirmed'], true) && $new_date && $new_time) {
            $options = [
                'expected_date' => sanitize($_POST['original_date'] ?? ''),
                'expected_time' => sanitize($_POST['original_time'] ?? ''),
                'expected_status' => sanitize($_POST['original_status'] ?? ''),
            ];
            if (rescheduleAppointment($appointment_id, $new_date, $new_time, $_SESSION['user_id'] ?? null, $options)) {
                header('Location: view-appointment.php?id=' . $appointment_id . '&rescheduled=1');
                exit;
            }
            $reschedule_error = rescheduleAppointmentLastError() ?: 'Failed to reschedule. The slot may be outside the 1-hour window, the dentist\'s schedule, or already taken.';
        } else {
            $reschedule_error = 'Failed to reschedule. The slot may be outside the 1-hour window, the dentist\'s schedule, or already taken.';
        }
    }
}

$recordMessage = handleTreatmentRecordActions($appointment, $appointment_id);
$recordAppointment = $appointment;
$recordAppointmentId = $appointment_id;
$recordPatientView = false;

$services = getServices();
$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Details - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h1 class="denthub-page-title mb-0">Appointment <?php echo htmlspecialchars($appointment['appointment_number']); ?></h1>
            <a href="appointments.php" class="btn btn-secondary">Back to appointments</a>
        </div>

        <?php if (isset($_GET['updated'])): ?>
            <div class="alert alert-success alert-dismissible fade show">Appointment status updated.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if (isset($_GET['unchanged'])): ?>
            <div class="alert alert-info alert-dismissible fade show">No changes were made; the appointment already has this status.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($status_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo htmlspecialchars($status_error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if (isset($_GET['rescheduled'])): ?>
            <div class="alert alert-success alert-dismissible fade show">Appointment rescheduled. The patient and dentist have been notified.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if ($reschedule_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show"><?php echo htmlspecialchars($reschedule_error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <?php dhAppointmentInfoCard($appointment, $appointment_id); ?>
            </div>
            <div class="col-lg-4">
                <?php dhAppointmentPatientCard($appointment, 'view-patient.php?id=' . (int)$appointment['patient_id'], 'View patient records', false); ?>
            </div>
        </div>

        <div class="mt-4">
            <?php include '../includes/treatment-records-panel.php'; ?>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/status-confirm-modal.php'; ?>
    <?php dhAppointmentDetailScripts($appointment, $appointment_id); ?>
</body>
</html>
