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
        $allowed_statuses = array_keys(getAvailableStatusOptions($current_status, $appointment['appointment_date']));
        if (in_array($status, $allowed_statuses, true) && updateAppointmentStatus($appointment_id, $status, $notes, $_SESSION['user_id'] ?? null)) {
            header('Location: view-appointment.php?id=' . $appointment_id . '&updated=1');
            exit;
        }
        $status_error = 'That status change is not allowed.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reschedule'])) {
    $new_date = sanitize($_POST['reschedule_date'] ?? '');
    $new_time = sanitize($_POST['reschedule_time'] ?? '');
    if (in_array($appointment['status'], ['pending', 'confirmed'], true) && rescheduleAppointment($appointment_id, $new_date, $new_time, $_SESSION['user_id'] ?? null)) {
        header('Location: view-appointment.php?id=' . $appointment_id . '&rescheduled=1');
        exit;
    }
    $reschedule_error = 'Failed to reschedule. The slot may be outside the 3-hour window, the dentist\'s schedule, or already taken.';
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
                <div class="card mb-4">
                    <div class="card-header"><h5 class="mb-0">Appointment information</h5></div>
                    <div class="card-body">
                        <dl class="row mb-0 dh-detail-list">
                            <dt class="col-sm-4">Patient</dt><dd class="col-sm-8"><?php echo htmlspecialchars($appointment['first_name'] . ' ' . $appointment['last_name']); ?> <span class="text-muted">(<?php echo htmlspecialchars($appointment['patient_number']); ?>)</span></dd>
                            <dt class="col-sm-4">Service</dt><dd class="col-sm-8"><?php echo htmlspecialchars($appointment['service_name']); ?></dd>
                            <dt class="col-sm-4">Date</dt><dd class="col-sm-8"><?php echo formatDate($appointment['appointment_date']); ?></dd>
                            <dt class="col-sm-4">Time</dt><dd class="col-sm-8"><?php echo formatTime($appointment['appointment_time']); ?></dd>
                            <dt class="col-sm-4">Branch</dt><dd class="col-sm-8"><?php echo htmlspecialchars($appointment['branch_name'] ?? ''); ?></dd>
                            <dt class="col-sm-4">Dentist</dt><dd class="col-sm-8"><?php echo htmlspecialchars($appointment['dentist_name'] ?: 'Not assigned'); ?></dd>
                            <dt class="col-sm-4">Patient notes</dt><dd class="col-sm-8"><?php echo $appointment['reason_for_visit'] ? nl2br(htmlspecialchars($appointment['reason_for_visit'])) : '<span class="text-muted">None</span>'; ?></dd>
                        </dl>

                        <hr>
                        <form method="POST" data-status-form data-appointment-ref="<?php echo htmlspecialchars($appointment['appointment_number']); ?>" data-current-status="<?php echo htmlspecialchars($appointment['status']); ?>" data-patient-name="<?php echo htmlspecialchars(trim($appointment['first_name'] . ' ' . $appointment['last_name'])); ?>" data-appointment-schedule="<?php echo htmlspecialchars(formatDate($appointment['appointment_date']) . ' at ' . formatTime($appointment['appointment_time'])); ?>">
                            <div class="row g-2 align-items-end">
                                <div class="col-sm-5">
                                    <label class="form-label">Status</label>
                                    <?php
                                    $statusOptions = getAvailableStatusOptions($appointment['status'], $appointment['appointment_date']);
                                    $isLocked = in_array($appointment['status'], ['completed', 'cancelled', 'no_show'], true);
                                    ?>
                                    <?php if ($isLocked): ?>
                                        <p class="mb-0"><span class="badge bg-<?php echo getStatusBadge($appointment['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $appointment['status'])); ?></span> <small class="text-muted">locked</small></p>
                                    <?php else: ?>
                                        <select class="form-select" name="status">
                                            <?php foreach ($statusOptions as $value => $label): ?>
                                                <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $appointment['status'] === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    <?php endif; ?>
                                </div>
                                <?php if (!$isLocked): ?>
                                <div class="col-sm-7">
                                    <label class="form-label">Notes</label>
                                    <input type="text" class="form-control" name="notes" maxlength="500" value="<?php echo htmlspecialchars($appointment['notes'] ?? ''); ?>">
                                </div>
                                <div class="col-12">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="update_status" value="1">
                                    <button class="btn btn-primary btn-sm">Update status</button>
                                </div>
                                <?php endif; ?>
                            </div>
                        </form>

                        <?php if (in_array($appointment['status'], ['pending', 'confirmed'], true)): ?>
                        <hr>
                        <h6>Reschedule</h6>
                        <form method="POST" class="row g-2 align-items-end" id="rescheduleForm">
                            <input type="hidden" name="reschedule" value="1">
                            <div class="col-6 col-md-4">
                                <label class="form-label small mb-0">New date</label>
                                <input type="date" class="form-control form-control-sm" name="reschedule_date" id="reschedule_date" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label small mb-0">New time</label>
                                <select class="form-select form-select-sm" name="reschedule_time" id="reschedule_time" required>
                                    <option value="">Select time…</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-warning btn-sm">Reschedule</button>
                            </div>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>

                <?php include '../includes/treatment-records-panel.php'; ?>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Patient</h5></div>
                    <div class="card-body">
                        <p class="mb-1"><strong><?php echo htmlspecialchars($appointment['first_name'] . ' ' . $appointment['last_name']); ?></strong></p>
                        <p class="mb-1 text-muted"><?php echo htmlspecialchars($appointment['patient_number']); ?></p>
                        <p class="mb-1"><strong>Phone:</strong> <?php echo htmlspecialchars(maskPhone($appointment['phone'] ?? '')); ?></p>
                        <?php if (!empty($appointment['email'])): ?>
                            <p class="mb-1"><strong>Email:</strong> <?php echo htmlspecialchars(maskEmail($appointment['email'])); ?></p>
                        <?php endif; ?>
                        <a href="view-patient.php?id=<?php echo (int)$appointment['patient_id']; ?>" class="btn btn-sm btn-outline-primary w-100 mt-3">View patient records</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/status-confirm-modal.php'; ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var dateInput = document.getElementById('reschedule_date');
            var timeSelect = document.getElementById('reschedule_time');
            if (!dateInput || !timeSelect) { return; }
            var appointmentId = <?php echo (int)$appointment_id; ?>;
            var dentistId = <?php echo !empty($appointment['dentist_id']) ? (int)$appointment['dentist_id'] : 'null'; ?>;
            var branchId = <?php echo (int)($appointment['branch_id'] ?? $branchId); ?>;
            dateInput.addEventListener('change', function () {
                var date = this.value;
                timeSelect.innerHTML = '<option value="">Loading…</option>';
                if (!date) { timeSelect.innerHTML = '<option value="">Select time…</option>'; return; }
                var url = '../api/get-available-slots.php?date=' + encodeURIComponent(date) + '&branch_id=' + branchId + '&exclude_appointment_id=' + appointmentId;
                if (dentistId) { url += '&dentist_id=' + dentistId; }
                fetch(url).then(function (r) { return r.json(); }).then(function (data) {
                    timeSelect.innerHTML = '<option value="">Select time…</option>';
                    if (data.success && data.slots) {
                        data.slots.forEach(function (slot) {
                            var option = document.createElement('option');
                            option.value = slot.slot_time;
                            option.textContent = slot.display_time;
                            timeSelect.appendChild(option);
                        });
                    }
                }).catch(function () {
                    timeSelect.innerHTML = '<option value="">Error loading slots</option>';
                });
            });
        });
    </script>
</body>
</html>
