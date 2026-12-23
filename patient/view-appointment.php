<?php
/**
 * Denthub Dental Clinic - Patient View Appointment
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/notifications.php';
require_once '../includes/booking-rules.php';
require_once '../includes/treatment-records.php';

requirePatientLogin();

$appointment_id = intval($_GET['id'] ?? 0);
$db = getDB();

$stmt = $db->prepare("SELECT a.*, p.first_name, p.last_name, p.phone, p.email, 
                      s.service_name, d.dentist_id, u.full_name as dentist_name
                      FROM appointments a
                      JOIN patients p ON a.patient_id = p.patient_id
                      JOIN services s ON a.service_id = s.service_id
                      LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
                      LEFT JOIN users u ON d.user_id = u.user_id
                      WHERE a.appointment_id = ? AND a.patient_id = ?");
$stmt->bind_param("ii", $appointment_id, $_SESSION['patient_id']);
$stmt->execute();
$appointment = $stmt->get_result()->fetch_assoc();

if (!$appointment) {
    header('Location: dashboard.php');
    exit;
}

$reschedule_error = '';

// Handle reschedule (patient)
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
                'enforce_patient_window' => true,
            ];
            if (rescheduleAppointment($appointment_id, $new_date, $new_time, null, $options)) {
                header('Location: view-appointment.php?id=' . $appointment_id . '&rescheduled=1');
                exit;
            }
            $reschedule_error = rescheduleAppointmentLastError() ?: 'Failed to reschedule. Please ensure the slot is available.';
        } else {
            $reschedule_error = 'Failed to reschedule. Please ensure the slot is available.';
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
    <title>View Appointment - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app">
    <?php require_once '../includes/patient-sidebar.php'; ?>

    <main class="denthub-main">
    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card shadow">
                    <div class="card-header denthub-card-header">
                        <h4 class="mb-0">Appointment Details</h4>
                    </div>
                    <div class="card-body">
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Reference Number:</strong></div>
                            <div class="col-sm-8"><span class="ref-number"><?php echo htmlspecialchars($appointment['appointment_number']); ?></span></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Service:</strong></div>
                            <div class="col-sm-8"><?php echo htmlspecialchars($appointment['service_name']); ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Date:</strong></div>
                            <div class="col-sm-8"><?php echo formatDate($appointment['appointment_date']); ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Time:</strong></div>
                            <div class="col-sm-8"><?php echo formatTime($appointment['appointment_time']); ?></div>
                        </div>
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Status:</strong></div>
                            <div class="col-sm-8">
                                <span class="badge bg-<?php echo getStatusBadge($appointment['status']); ?>">
                                    <?php echo ucfirst($appointment['status']); ?>
                                </span>
                            </div>
                        </div>
                        <?php if ($appointment['dentist_name']): ?>
                        <div class="row mb-3">
                            <div class="col-sm-4"><strong>Dentist:</strong></div>
                            <div class="col-sm-8"><?php echo htmlspecialchars($appointment['dentist_name']); ?></div>
                        </div>
                        <?php endif; ?>
                        <?php if ($appointment['reason_for_visit']): ?>
                        <div class="row">
                            <div class="col-sm-4"><strong>Reason for Visit:</strong></div>
                            <div class="col-sm-8"><?php echo nl2br(htmlspecialchars($appointment['reason_for_visit'])); ?></div>
                        </div>
                        <?php endif; ?>

                        <?php if (isset($_GET['rescheduled'])): ?>
                        <div class="alert alert-success alert-dismissible fade show">
                            Your appointment has been rescheduled successfully. You will receive a confirmation email.
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($reschedule_error)): ?>
                        <div class="alert alert-danger alert-dismissible fade show">
                            <?php echo htmlspecialchars($reschedule_error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                        <?php endif; ?>

                        <?php 
                        $is_reschedulable = in_array($appointment['status'], ['pending', 'confirmed']);
                        if ($is_reschedulable): 
                        ?>
                        <hr>
                        <h6 class="mb-2">Reschedule Appointment</h6>
                        <?php if (empty($appointment['dentist_id'])): ?>
                            <div class="alert alert-warning">
                                This appointment has no assigned dentist. An admin must assign a dentist before it can be rescheduled.
                            </div>
                        <?php else: ?>
                        <form method="POST" action="" id="rescheduleForm" class="row g-2 align-items-end mb-3">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="reschedule" value="1">
                            <input type="hidden" name="original_date" value="<?php echo htmlspecialchars((string)$appointment['appointment_date']); ?>">
                            <input type="hidden" name="original_time" value="<?php echo htmlspecialchars((string)$appointment['appointment_time']); ?>">
                            <input type="hidden" name="original_status" value="<?php echo htmlspecialchars((string)$appointment['status']); ?>">
                            <div class="col-auto">
                                <label class="form-label small mb-0">New Date</label>
                                <input type="date" class="form-control form-control-sm" name="reschedule_date" id="reschedule_date" required min="<?php echo bookingNow()->format('Y-m-d'); ?>" max="<?php echo bookingNow()->modify('+6 months')->format('Y-m-d'); ?>">
                            </div>
                            <div class="col-auto">
                                <label class="form-label small mb-0">New Time</label>
                                <select class="form-select form-select-sm" name="reschedule_time" id="reschedule_time" required>
                                    <option value="">Select time...</option>
                                </select>
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn btn-warning btn-sm">Reschedule</button>
                            </div>
                        </form>
                        <?php endif; ?>
                        <?php endif; ?>

                        <hr>

                        <?php
                        $recordAppointment = $appointment;
                        $recordAppointmentId = $appointment_id;
                        $recordPatientView = true;
                        $recordMessage = null;
                        include '../includes/treatment-records-panel.php';
                        ?>

                        <hr>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="records.php" class="btn btn-outline-secondary">Back to Records</a>
                            <a href="dashboard.php" class="btn btn-primary">Back to Dashboard</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            var rescheduleDate = document.getElementById('reschedule_date');
            var rescheduleTime = document.getElementById('reschedule_time');
            if (!rescheduleDate || !rescheduleTime) return;
            var appointmentId = <?php echo (int)$appointment_id; ?>;
            var dentistId = <?php echo !empty($appointment['dentist_id']) ? (int)$appointment['dentist_id'] : 'null'; ?>;
            var branchId = <?php echo (int)($appointment['branch_id'] ?? 1); ?>;
            var serviceId = <?php echo (int)($appointment['service_id'] ?? 0); ?>;
            rescheduleDate.addEventListener('change', function() {
                var date = this.value;
                rescheduleTime.innerHTML = '<option value="">Loading...</option>';
                if (!date) { rescheduleTime.innerHTML = '<option value="">Select time...</option>'; return; }
                if (!dentistId) {
                    rescheduleTime.innerHTML = '<option value="">No dentist assigned</option>';
                    return;
                }
                var url = '../api/get-available-slots.php?date=' + encodeURIComponent(date) + '&branch_id=' + branchId + '&dentist_id=' + dentistId + '&exclude_appointment_id=' + appointmentId;
                if (serviceId) url += '&service_id=' + serviceId;
                fetch(url).then(function(r) { return r.json(); }).then(function(data) {
                    rescheduleTime.innerHTML = '<option value="">Select time...</option>';
                    if (data.success && data.slots) {
                        data.slots.forEach(function(s) {
                            var opt = document.createElement('option');
                            opt.value = s.slot_time;
                            opt.textContent = s.display_time;
                            rescheduleTime.appendChild(opt);
                        });
                    }
                }).catch(function() {
                    rescheduleTime.innerHTML = '<option value="">Error loading slots</option>';
                });
            });
        });
    </script>
    </main>
</body>
</html>

