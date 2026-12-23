<?php
/**
 * Denthub Dental Clinic - Add New Appointment (Admin / Receptionist)
 *
 * Uses the same dynamic availability APIs as patient booking. Every new
 * appointment requires a specific, qualified dentist.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/booking-rules.php';
require_once '../includes/notifications.php';

requireRole(['admin', 'receptionist']);

$db = getDB();
$error = '';
$success = '';
$isReceptionist = (($_SESSION['role'] ?? '') === 'receptionist');
$staffBranchId = (int)($_SESSION['branch_id'] ?? 0);

$branches = [];
$branchStmt = $db->query("SELECT branch_id, branch_name FROM branches WHERE is_active = TRUE ORDER BY branch_name");
while ($row = $branchStmt->fetch_assoc()) {
    $branches[] = $row;
}

// Branch choices: admin may choose any active branch; receptionist is fixed
// to the branch in the session.
$formBranchId = $isReceptionist ? $staffBranchId : $staffBranchId;
if (!$isReceptionist && isset($_POST['branch_id'])) {
    $formBranchId = (int)$_POST['branch_id'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $service_id = intval($_POST['service_id'] ?? 0);
        $dentist_id = !empty($_POST['dentist_id']) ? intval($_POST['dentist_id']) : null;
        $appointment_date = $_POST['appointment_date'] ?? '';
        $appointment_time = $_POST['appointment_time'] ?? '';
        $reason_for_visit = sanitize($_POST['reason_for_visit'] ?? '');

        if ($isReceptionist) {
            $branch_id = $staffBranchId;
            if ($branch_id <= 0) {
                $error = 'Your account has no assigned branch.';
            }
        } else {
            $branch_id = (int)($_POST['branch_id'] ?? 0);
            $branchCheck = $db->prepare('SELECT 1 FROM branches WHERE branch_id = ? AND is_active = TRUE LIMIT 1');
            $branchCheck->bind_param('i', $branch_id);
            $branchCheck->execute();
            if ($branch_id <= 0 || $branchCheck->get_result()->num_rows === 0) {
                $error = 'Please choose a valid branch.';
            }
        }

        if (empty($error) && (empty($patient_id) || empty($service_id) || !$dentist_id || empty($appointment_date) || empty($appointment_time))) {
            $error = 'Please fill in all required fields, including a specific dentist.';
        } elseif (empty($error) && !dentistIsAssignedToBranch($dentist_id, $branch_id)) {
            $error = 'That dentist is not available for the selected branch.';
        } elseif (empty($error) && !dentistIsEligibleForService($dentist_id, $service_id)) {
            $error = 'That dentist is not qualified for the selected service.';
        } elseif (empty($error)) {
            $created = createAppointmentAtomic([
                'patient_id' => $patient_id,
                'service_id' => $service_id,
                'branch_id' => $branch_id,
                'dentist_id' => $dentist_id,
                'date' => $appointment_date,
                'time' => $appointment_time,
                'reason' => $reason_for_visit,
                'status' => 'confirmed',
                'created_by_user_id' => $_SESSION['user_id'] ?? null,
            ]);
            if ($created['ok']) {
                $newId = (int)$created['appointment_id'];
                appointmentHistoryLog($newId, 'booked', 'Appointment created at the front desk.', 'patient');
                notifyAppointmentEvent($newId, 'created', ['event_key' => 'created']);
                header('Location: appointments.php');
                exit;
            }
            $error = $created['error'] ?: 'We could not create the appointment. Please try again.';
        }
    }
}

// Selected patient (prefill from view-patient or after a validation error)
$selectedPatient = null;
$selectedPatientId = (int)($_POST['patient_id'] ?? ($_GET['patient_id'] ?? 0));
if ($selectedPatientId > 0) {
    $stmt = $db->prepare('SELECT patient_id, patient_number, first_name, last_name FROM patients WHERE patient_id = ?');
    $stmt->bind_param('i', $selectedPatientId);
    $stmt->execute();
    $selectedPatient = $stmt->get_result()->fetch_assoc();
    if (!$selectedPatient) {
        $selectedPatientId = 0;
    }
}

// Search patients
$patient_search = $_GET['patient_search'] ?? '';
$patients_list = null;
if ($patient_search) {
    $stmt = $db->prepare("SELECT * FROM patients WHERE first_name LIKE ? OR last_name LIKE ? OR patient_number LIKE ? OR phone LIKE ? LIMIT 20");
    $search_param = "%$patient_search%";
    $stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
    $stmt->execute();
    $patients_list = $stmt->get_result();
}

$initialDate = (string)($_POST['appointment_date'] ?? '');
$initialService = (int)($_POST['service_id'] ?? 0);
$initialDentist = (int)($_POST['dentist_id'] ?? 0);
$minDate = bookingNow()->format('Y-m-d');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Appointment - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h2 class="mb-4">Add New Appointment</h2>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-body">
                <form method="POST" action="" id="staffAppointmentForm">
                    <?php echo csrfField(); ?>

                    <!-- 1. Patient -->
                    <div class="mb-4">
                        <label class="form-label">Search Patient <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="patient_search" placeholder="Search by name, patient number, or phone..." value="<?php echo htmlspecialchars($patient_search); ?>">
                            <button type="button" class="btn btn-primary" onclick="searchPatient()">Search</button>
                        </div>
                        <input type="hidden" name="patient_id" id="patient_id" value="<?php echo $selectedPatient ? (int)$selectedPatient['patient_id'] : ''; ?>" required>
                        <div id="patient_results" class="mt-2">
                            <?php if ($selectedPatient): ?>
                                <div class="alert alert-success mb-0">
                                    Selected: <?php echo htmlspecialchars($selectedPatient['patient_number'] . ' - ' . $selectedPatient['first_name'] . ' ' . $selectedPatient['last_name']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- 2. Branch -->
                    <div class="mb-3">
                        <label class="form-label">Branch <span class="text-danger">*</span></label>
                        <?php if ($isReceptionist): ?>
                            <?php
                            $branchName = 'Your assigned branch';
                            foreach ($branches as $b) {
                                if ((int)$b['branch_id'] === $staffBranchId) {
                                    $branchName = $b['branch_name'];
                                    break;
                                }
                            }
                            ?>
                            <input type="hidden" name="branch_id" id="branch_id" value="<?php echo (int)$staffBranchId; ?>">
                            <input type="text" class="form-control" value="<?php echo htmlspecialchars($branchName); ?>" readonly>
                        <?php else: ?>
                            <select class="form-select" name="branch_id" id="branch_id" required>
                                <option value="">Select branch...</option>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo (int)$b['branch_id']; ?>" <?php echo $formBranchId === (int)$b['branch_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($b['branch_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                    </div>

                    <!-- 3. Service -->
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Service <span class="text-danger">*</span></label>
                            <select class="form-select" name="service_id" id="service_id" required disabled>
                                <option value="">Select branch first</option>
                            </select>
                            <div class="text-danger small mt-1 d-none" id="serviceError"></div>
                        </div>

                        <!-- 4. Dentist (specific, required) -->
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Dentist <span class="text-danger">*</span></label>
                            <select class="form-select" name="dentist_id" id="dentist_id" required disabled>
                                <option value="">Select service first</option>
                            </select>
                            <div class="text-danger small mt-1 d-none" id="dentistError"></div>
                        </div>
                    </div>

                    <!-- 5. Date -->
                    <div class="mb-3">
                        <label class="form-label">Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="appointment_date" id="appointment_date" required min="<?php echo htmlspecialchars($minDate); ?>" value="<?php echo htmlspecialchars($initialDate); ?>">
                        <small class="text-muted">Same-day slots are available when they are at least 1 hour ahead of the current Philippine time.</small>
                    </div>

                    <!-- 6. Time -->
                    <div class="mb-3">
                        <label class="form-label">Time <span class="text-danger">*</span></label>
                        <select class="form-select" name="appointment_time" id="appointment_time" required disabled>
                            <option value="">Select dentist and date first</option>
                        </select>
                        <div class="text-danger small mt-1 d-none" id="timeError"></div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Reason for Visit (Optional)</label>
                        <textarea class="form-control" name="reason_for_visit" rows="3"><?php echo htmlspecialchars((string)($_POST['reason_for_visit'] ?? '')); ?></textarea>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                        <a href="appointments.php" class="btn btn-secondary">Cancel</a>
                        <button type="submit" class="btn btn-primary">Create Appointment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const IS_RECEPTIONIST = <?php echo $isReceptionist ? 'true' : 'false'; ?>;
        const INITIAL_SERVICE = <?php echo $initialService > 0 ? $initialService : 'null'; ?>;
        const INITIAL_DENTIST = <?php echo $initialDentist > 0 ? $initialDentist : 'null'; ?>;

        const branchSelect = document.getElementById('branch_id');
        const serviceSelect = document.getElementById('service_id');
        const dentistSelect = document.getElementById('dentist_id');
        const dateInput = document.getElementById('appointment_date');
        const timeSelect = document.getElementById('appointment_time');
        const serviceError = document.getElementById('serviceError');
        const dentistError = document.getElementById('dentistError');
        const timeError = document.getElementById('timeError');

        function showError(el, msg) {
            if (!el) return;
            el.textContent = msg || '';
            el.classList.toggle('d-none', !msg);
        }

        function currentBranchId() {
            return branchSelect ? branchSelect.value : '';
        }

        function resetService() {
            serviceSelect.value = '';
            serviceSelect.disabled = true;
            serviceSelect.innerHTML = '<option value="">Select branch first</option>';
            showError(serviceError, '');
        }

        function resetDentist() {
            dentistSelect.value = '';
            dentistSelect.disabled = true;
            dentistSelect.innerHTML = '<option value="">Select service first</option>';
            showError(dentistError, '');
        }

        function resetTime() {
            timeSelect.value = '';
            timeSelect.disabled = true;
            timeSelect.innerHTML = '<option value="">Select dentist and date first</option>';
            showError(timeError, '');
        }

        async function loadServices(branchId, date, preserveId) {
            if (!branchId) {
                resetService();
                return false;
            }
            serviceSelect.disabled = true;
            serviceSelect.innerHTML = '<option value="">Loading services...</option>';
            try {
                let url = `../api/get-available-services.php?branch_id=${encodeURIComponent(branchId)}`;
                if (date) url += `&date=${encodeURIComponent(date)}`;
                const res = await fetch(url);
                const data = await res.json();
                if (!data.success) {
                    showError(serviceError, data.message || 'Unable to load services.');
                    resetService();
                    return false;
                }
                const list = data.services || [];
                serviceSelect.innerHTML = '<option value="">Select service...</option>';
                let preserved = false;
                list.forEach(function (svc) {
                    const opt = document.createElement('option');
                    opt.value = svc.service_id;
                    opt.textContent = svc.service_name;
                    if (date && !svc.has_slots) {
                        opt.disabled = true;
                        opt.classList.add('text-muted');
                    }
                    serviceSelect.appendChild(opt);
                    if (preserveId && String(svc.service_id) === String(preserveId) && !opt.disabled) {
                        preserved = true;
                    }
                });
                serviceSelect.disabled = false;
                if (preserved) {
                    serviceSelect.value = String(preserveId);
                } else {
                    serviceSelect.value = '';
                }
                return preserved;
            } catch (e) {
                console.error(e);
                showError(serviceError, 'Error loading services.');
                resetService();
                return false;
            }
        }

        async function loadDentists(branchId, serviceId, date, preserveId) {
            if (!branchId || !serviceId) {
                resetDentist();
                return false;
            }
            dentistSelect.disabled = true;
            dentistSelect.innerHTML = '<option value="">Loading dentists...</option>';
            try {
                let url = `../api/get-dentists-by-service.php?branch_id=${encodeURIComponent(branchId)}&service_id=${encodeURIComponent(serviceId)}`;
                if (date) url += `&date=${encodeURIComponent(date)}`;
                const res = await fetch(url);
                const data = await res.json();
                if (!data.success) {
                    showError(dentistError, data.message || 'Unable to load dentists.');
                    resetDentist();
                    return false;
                }
                const list = data.dentists || [];
                if (!list.length) {
                    dentistSelect.innerHTML = '<option value="">No eligible dentists available</option>';
                    showError(dentistError, date ? 'No dentists have availability for this date, branch, and service.' : 'No dentists are qualified for this service at this branch.');
                    dentistSelect.disabled = true;
                    return false;
                }
                dentistSelect.innerHTML = '<option value="">Select dentist...</option>';
                let preserved = false;
                list.forEach(function (d) {
                    const opt = document.createElement('option');
                    opt.value = d.dentist_id;
                    opt.textContent = d.full_name;
                    dentistSelect.appendChild(opt);
                    if (preserveId && String(d.dentist_id) === String(preserveId)) {
                        preserved = true;
                    }
                });
                dentistSelect.disabled = false;
                if (preserved) {
                    dentistSelect.value = String(preserveId);
                } else {
                    dentistSelect.value = '';
                }
                return preserved;
            } catch (e) {
                console.error(e);
                showError(dentistError, 'Error loading dentists.');
                resetDentist();
                return false;
            }
        }

        async function loadSlots(branchId, dentistId, serviceId, date) {
            if (!branchId || !dentistId || !date) {
                resetTime();
                return;
            }
            timeSelect.disabled = true;
            timeSelect.innerHTML = '<option value="">Loading slots...</option>';
            showError(timeError, '');
            try {
                let url = `../api/get-available-slots.php?date=${encodeURIComponent(date)}&branch_id=${encodeURIComponent(branchId)}&dentist_id=${encodeURIComponent(dentistId)}`;
                if (serviceId) url += `&service_id=${encodeURIComponent(serviceId)}`;
                const res = await fetch(url);
                const data = await res.json();
                timeSelect.innerHTML = '<option value="">Select time...</option>';
                if (data.success && data.slots && data.slots.length > 0) {
                    data.slots.forEach(function (slot) {
                        const opt = document.createElement('option');
                        opt.value = slot.slot_time;
                        opt.textContent = slot.display_time;
                        timeSelect.appendChild(opt);
                    });
                    timeSelect.disabled = false;
                } else {
                    const opt = document.createElement('option');
                    opt.value = '';
                    opt.textContent = data.message || 'No available slots for this combination.';
                    opt.disabled = true;
                    timeSelect.appendChild(opt);
                    timeSelect.disabled = true;
                    showError(timeError, 'No available time slots. Please adjust your selections.');
                }
            } catch (e) {
                console.error(e);
                timeSelect.innerHTML = '<option value="">Error loading slots</option>';
                timeSelect.disabled = true;
                showError(timeError, 'Error loading time slots.');
            }
        }

        async function refreshForDate(preserveService, preserveDentist) {
            const branchId = currentBranchId();
            const date = dateInput.value;
            resetTime();
            if (!branchId) {
                resetService();
                resetDentist();
                return;
            }
            const wantedService = preserveService !== undefined ? preserveService : serviceSelect.value;
            const wantedDentist = preserveDentist !== undefined ? preserveDentist : dentistSelect.value;

            const serviceOk = await loadServices(branchId, date, wantedService);
            if (!serviceOk) {
                resetDentist();
                return;
            }
            const dentistOk = await loadDentists(branchId, serviceSelect.value, date, wantedDentist);
            if (!dentistOk) {
                return;
            }
            await loadSlots(branchId, dentistSelect.value, serviceSelect.value, date);
        }

        if (branchSelect) {
            branchSelect.addEventListener('change', async function () {
                resetService();
                resetDentist();
                resetTime();
                const branchId = currentBranchId();
                if (!branchId) return;
                const serviceOk = await loadServices(branchId, dateInput.value, null);
                if (serviceOk) {
                    await loadDentists(branchId, serviceSelect.value, dateInput.value, null);
                }
            });
        }
        serviceSelect.addEventListener('change', async function () {
            resetDentist();
            resetTime();
            const branchId = currentBranchId();
            const serviceId = serviceSelect.value;
            if (!branchId || !serviceId) return;
            const dentistOk = await loadDentists(branchId, serviceId, dateInput.value, null);
            if (dentistOk) {
                await loadSlots(branchId, dentistSelect.value, serviceId, dateInput.value);
            }
        });
        dentistSelect.addEventListener('change', async function () {
            resetTime();
            const branchId = currentBranchId();
            const dentistId = dentistSelect.value;
            if (!branchId || !dentistId) return;
            await loadSlots(branchId, dentistId, serviceSelect.value, dateInput.value);
        });
        dateInput.addEventListener('change', async function () {
            const wantedService = serviceSelect.value;
            const wantedDentist = dentistSelect.value;
            await refreshForDate(wantedService, wantedDentist);
        });

        document.addEventListener('DOMContentLoaded', async function () {
            const branchId = currentBranchId();
            if (!branchId) return;
            await refreshForDate(INITIAL_SERVICE, INITIAL_DENTIST);
        });

        document.getElementById('staffAppointmentForm').addEventListener('submit', function (e) {
            if (!document.getElementById('patient_id').value) {
                e.preventDefault();
                alert('Please select a patient.');
                return;
            }
            if (!currentBranchId() || !serviceSelect.value || !dentistSelect.value || !dateInput.value || !timeSelect.value) {
                e.preventDefault();
                alert('Please select a branch, service, dentist, date and time.');
            }
        });

        function searchPatient() {
            const search = document.getElementById('patient_search').value;
            if (search.length < 2) {
                alert('Please enter at least 2 characters');
                return;
            }
            window.location.href = '?patient_search=' + encodeURIComponent(search);
        }

        <?php if ($patients_list && $patients_list->num_rows > 0): ?>
            const resultsDiv = document.getElementById('patient_results');
            resultsDiv.innerHTML = '<div class="list-group"><?php
                while ($p = $patients_list->fetch_assoc()):
                    echo '<button type="button" class="list-group-item list-group-item-action" onclick="selectPatient(' . (int)$p['patient_id'] . ', \'' . addslashes(htmlspecialchars($p['first_name'] . ' ' . $p['last_name'])) . '\')">';
                    echo htmlspecialchars($p['patient_number'] . ' - ' . $p['first_name'] . ' ' . $p['last_name'] . ' (' . maskPhone($p['phone'] ?? '') . ')');
                    echo '</button>';
                endwhile;
            ?></div>';
        <?php endif; ?>

        function selectPatient(id, name) {
            document.getElementById('patient_id').value = id;
            document.getElementById('patient_results').innerHTML = '<div class="alert alert-success mb-0">Selected: ' + name + '</div>';
        }
    </script>
</body>
</html>
