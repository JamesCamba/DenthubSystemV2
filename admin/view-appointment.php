<?php
/**
 * Denthub Dental Clinic - Admin View Appointment Details
 * Admin can open any appointment and keeps all administrative controls.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/notifications.php';
require_once '../includes/treatment-record-actions.php';
require_once '../includes/appointment-detail-shared.php';
require_once '../includes/booking-rules.php';

requireRole(['admin', 'staff']);
$isAdmin = hasRole('admin');

$appointment_id = intval($_GET['id'] ?? 0);
$db = getDB();

$stmt = $db->prepare("SELECT a.*, p.*, s.service_name, s.price, u.full_name AS dentist_name, b.branch_name
                      FROM appointments a
                      JOIN patients p ON a.patient_id = p.patient_id
                      JOIN services s ON a.service_id = s.service_id
                      LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
                      LEFT JOIN users u ON d.user_id = u.user_id
                      LEFT JOIN branches b ON a.branch_id = b.branch_id
                      WHERE a.appointment_id = ?");
$stmt->bind_param("i", $appointment_id);
$stmt->execute();
$appointment = $stmt->get_result()->fetch_assoc();

if (!$appointment) {
    header('Location: appointments.php');
    exit;
}

$status_error = '';
$reschedule_error = '';
$assign_error = '';

// Admin-only process to assign a dentist to an existing unassigned active appointment.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_dentist'])) {
    if (!$isAdmin) {
        $assign_error = 'Only an admin can assign a dentist.';
    } elseif (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $assign_error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $assignDentistId = (int)($_POST['assign_dentist_id'] ?? 0);
        $assigned = assignDentistToAppointment($appointment_id, $assignDentistId, $_SESSION['user_id'] ?? null);
        if ($assigned['ok']) {
            header('Location: view-appointment.php?id=' . $appointment_id . '&assigned=1');
            exit;
        }
        $assign_error = $assigned['error'] ?: 'The dentist could not be assigned. Please try again.';
    }
}

// Handle status update (use centralized function so confirmation/cancellation emails are sent)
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

// Handle reschedule
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reschedule'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $reschedule_error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $new_date = sanitize($_POST['reschedule_date'] ?? '');
        $new_time = sanitize($_POST['reschedule_time'] ?? '');
        $is_reschedulable = in_array($appointment['status'], ['pending', 'confirmed'], true);

        if ($is_reschedulable && $new_date && $new_time) {
            $options = [
                'expected_date' => sanitize($_POST['original_date'] ?? ''),
                'expected_time' => sanitize($_POST['original_time'] ?? ''),
                'expected_status' => sanitize($_POST['original_status'] ?? ''),
            ];
            if (rescheduleAppointment($appointment_id, $new_date, $new_time, $_SESSION['user_id'] ?? null, $options)) {
                header('Location: view-appointment.php?id=' . $appointment_id . '&rescheduled=1');
                exit;
            }
            $reschedule_error = rescheduleAppointmentLastError() ?: 'Failed to reschedule. Please ensure the slot is available.';
        } else {
            $reschedule_error = 'Failed to reschedule. Please ensure the slot is available.';
        }
    }
}

$assignmentNotice = '';
$assignDentists = [];
$appointmentActive = in_array($appointment['status'], ['pending', 'confirmed'], true);
$appointmentTime = normalizeBookingTime((string)($appointment['appointment_time'] ?? ''));
$appointmentScheduled = $appointmentTime !== null
    ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$appointment['appointment_date'] . ' ' . $appointmentTime, bookingNow()->getTimezone())
    : false;
$canManageDentist = $isAdmin && $appointmentActive && $appointmentScheduled && $appointmentScheduled > bookingNow();
$currentDentistId = (int)($appointment['dentist_id'] ?? 0);
if ($canManageDentist) {
    $assignList = getDentists(true, (int)$appointment['service_id'], (int)$appointment['branch_id']);
    while ($d = $assignList->fetch_assoc()) {
        if ((int)$d['dentist_id'] === $currentDentistId) {
            continue;
        }
        $assignDentists[] = $d;
    }
    if (!$assignDentists) {
        $assignmentNotice = $currentDentistId > 0
            ? 'No other active dentists are qualified for this service at this branch.'
            : 'No active dentists are qualified for this service at this branch.';
    }
}

$recordMessage = handleTreatmentRecordActions($appointment, $appointment_id);
$recordAppointment = $appointment;
$recordAppointmentId = $appointment_id;
$recordPatientView = false;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Appointment - <?php echo APP_NAME; ?></title>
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
            <h1 class="denthub-page-title mb-0">Appointment Details</h1>
            <a href="appointments.php" class="btn btn-secondary">Back to Appointments</a>
        </div>

        <?php if (isset($_GET['updated'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Appointment status updated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['unchanged'])): ?>
            <div class="alert alert-info alert-dismissible fade show">
                No changes were made; the appointment already has this status.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($status_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo htmlspecialchars($status_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['rescheduled'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Appointment rescheduled successfully. Patient has been notified.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($reschedule_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo htmlspecialchars($reschedule_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['assigned'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Dentist assignment updated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($assign_error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo htmlspecialchars($assign_error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($canManageDentist): ?>
            <div class="card mb-4">
                <div class="card-header"><h5 class="mb-0"><?php echo $currentDentistId > 0 ? 'Reassign Dentist' : 'Assign a Dentist'; ?></h5></div>
                <div class="card-body">
                    <?php if ($currentDentistId > 0): ?>
                        <p class="text-muted">Change the dentist for this active appointment. The appointment ID, number, patient, service, date, time and status stay the same. Current dentist: <strong><?php echo htmlspecialchars((string)($appointment['dentist_name'] ?? ('#' . $currentDentistId))); ?></strong>.</p>
                    <?php else: ?>
                        <p class="text-muted">This active appointment has no assigned dentist. Assign a qualified dentist so it can be managed and rescheduled.</p>
                    <?php endif; ?>
                    <?php if (!$assignDentists): ?>
                        <div class="alert alert-warning mb-0"><?php echo htmlspecialchars($assignmentNotice ?: 'No active dentists are qualified for this service at this branch.'); ?></div>
                    <?php else: ?>
                        <form method="POST" action="" class="row g-2 align-items-end">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="assign_dentist" value="1">
                            <div class="col-md-8">
                                <label class="form-label" for="assign_dentist_id"><?php echo $currentDentistId > 0 ? 'New dentist' : 'Dentist'; ?> <span class="text-danger">*</span></label>
                                <select class="form-select" name="assign_dentist_id" id="assign_dentist_id" required>
                                    <option value="">Select dentist...</option>
                                    <?php foreach ($assignDentists as $d): ?>
                                        <option value="<?php echo (int)$d['dentist_id']; ?>"><?php echo htmlspecialchars($d['full_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary"><?php echo $currentDentistId > 0 ? 'Reassign Dentist' : 'Assign Dentist'; ?></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <?php dhAppointmentInfoCard($appointment, $appointment_id); ?>
            </div>
            <div class="col-lg-4">
                <?php dhAppointmentPatientCard($appointment, 'view-patient.php?id=' . (int)$appointment['patient_id'], 'View patient records', true); ?>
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
