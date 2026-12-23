<?php
/**
 * Shared appointment detail presentation for Admin, Receptionist and Dentist.
 *
 * Main Appointment Information uses the Receptionist layout. Patient
 * information, treatment records and history use the Dentist-style sections.
 * Each role keeps its own page-level authorization, queries and POST handlers.
 */

require_once __DIR__ . '/booking-rules.php';

if (!function_exists('dhAppointmentInfoCard')) {
    /**
     * Receptionist-style Appointment Information card with status and reschedule controls.
     */
    function dhAppointmentInfoCard(array $appointment, int $appointmentId): void
    {
        $isLocked = in_array($appointment['status'], ['completed', 'cancelled', 'no_show'], true);
        $statusOptions = getAvailableStatusOptions($appointment['status'], $appointment['appointment_date'], $appointment['appointment_time'] ?? null);
        $patientName = trim(($appointment['first_name'] ?? '') . ' ' . ($appointment['last_name'] ?? ''));
        $patientNameJs = htmlspecialchars($patientName, ENT_QUOTES, 'UTF-8');
        $refJs = htmlspecialchars((string)($appointment['appointment_number'] ?? ''), ENT_QUOTES, 'UTF-8');
        $statusJs = htmlspecialchars((string)($appointment['status'] ?? ''), ENT_QUOTES, 'UTF-8');
        $scheduleJs = htmlspecialchars(formatDate($appointment['appointment_date']) . ' at ' . formatTime($appointment['appointment_time']), ENT_QUOTES, 'UTF-8');
        ?>
        <div class="card mb-4 dh-appt-card">
            <div class="card-header"><h5 class="mb-0">Appointment Information</h5></div>
            <div class="card-body">
                <dl class="row mb-0 dh-detail-list">
                    <dt class="col-sm-4">Patient</dt>
                    <dd class="col-sm-8">
                        <?php echo htmlspecialchars($patientName); ?>
                        <span class="text-muted">(<?php echo htmlspecialchars((string)($appointment['patient_number'] ?? '')); ?>)</span>
                    </dd>
                    <dt class="col-sm-4">Service</dt>
                    <dd class="col-sm-8"><?php echo htmlspecialchars((string)$appointment['service_name']); ?></dd>
                    <dt class="col-sm-4">Date</dt>
                    <dd class="col-sm-8"><?php echo formatDate($appointment['appointment_date']); ?></dd>
                    <dt class="col-sm-4">Time</dt>
                    <dd class="col-sm-8"><?php echo formatTime($appointment['appointment_time']); ?></dd>
                    <dt class="col-sm-4">Branch</dt>
                    <dd class="col-sm-8"><?php echo htmlspecialchars((string)($appointment['branch_name'] ?? '')); ?></dd>
                    <dt class="col-sm-4">Dentist</dt>
                    <dd class="col-sm-8"><?php echo htmlspecialchars($appointment['dentist_name'] ?: 'Not assigned'); ?></dd>
                    <dt class="col-sm-4">Reference #</dt>
                    <dd class="col-sm-8"><code><?php echo htmlspecialchars((string)$appointment['appointment_number']); ?></code></dd>
                    <dt class="col-sm-4">Patient notes</dt>
                    <dd class="col-sm-8">
                        <?php echo !empty($appointment['reason_for_visit']) ? nl2br(htmlspecialchars($appointment['reason_for_visit'])) : '<span class="text-muted">None</span>'; ?>
                    </dd>
                </dl>

                <hr>
                <?php if ($isLocked): ?>
                    <p class="mb-0">
                        <span class="badge bg-<?php echo getStatusBadge($appointment['status']); ?>">
                            <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$appointment['status']))); ?>
                        </span>
                        <small class="text-muted">Status is locked and cannot be changed.</small>
                    </p>
                <?php else: ?>
                    <form method="POST" action="" data-status-form
                          data-appointment-ref="<?php echo $refJs; ?>"
                          data-current-status="<?php echo $statusJs; ?>"
                          data-patient-name="<?php echo $patientNameJs; ?>"
                          data-appointment-schedule="<?php echo $scheduleJs; ?>">
                        <div class="row g-2 align-items-end">
                            <div class="col-sm-4">
                                <label class="form-label" for="dhStatusSelect">Status</label>
                                <select class="form-select" name="status" id="dhStatusSelect">
                                    <?php foreach ($statusOptions as $value => $label): ?>
                                        <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $appointment['status'] === $value ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-8">
                                <label class="form-label" for="dhStatusNotes">Notes</label>
                                <textarea class="form-control" name="notes" id="dhStatusNotes" rows="2" maxlength="500"><?php echo htmlspecialchars((string)($appointment['notes'] ?? '')); ?></textarea>
                            </div>
                            <div class="col-12">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="update_status" value="1">
                                <button type="submit" class="btn btn-primary btn-sm">Update status</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>

                <?php if (in_array($appointment['status'], ['pending', 'confirmed'], true)): ?>
                    <hr>
                    <h6>Reschedule</h6>
                    <?php if (empty($appointment['dentist_id'])): ?>
                        <div class="alert alert-warning mb-0">
                            This appointment has no assigned dentist. An admin must assign a dentist before it can be rescheduled.
                        </div>
                    <?php else: ?>
                    <form method="POST" action="" class="row g-2 align-items-end" id="rescheduleForm">
                        <input type="hidden" name="reschedule" value="1">
                        <input type="hidden" name="original_date" value="<?php echo htmlspecialchars((string)$appointment['appointment_date']); ?>">
                        <input type="hidden" name="original_time" value="<?php echo htmlspecialchars((string)$appointment['appointment_time']); ?>">
                        <input type="hidden" name="original_status" value="<?php echo htmlspecialchars((string)$appointment['status']); ?>">
                        <?php echo csrfField(); ?>
                        <div class="col-6 col-md-4">
                            <label class="form-label small mb-0" for="reschedule_date">New date</label>
                            <input type="date" class="form-control form-control-sm" name="reschedule_date" id="reschedule_date" required min="<?php echo bookingNow()->format('Y-m-d'); ?>">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label small mb-0" for="reschedule_time">New time</label>
                            <select class="form-select form-select-sm" name="reschedule_time" id="reschedule_time" required>
                                <option value="">Select time…</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <button type="submit" class="btn btn-warning btn-sm">Reschedule</button>
                        </div>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Dentist-style patient information card with the authorized patient records link.
     */
    function dhAppointmentPatientCard(array $appointment, string $profileUrl, string $profileLabel = 'View patient records', bool $showSensitiveToggle = true): void
    {
        $phone = (string)($appointment['phone'] ?? '');
        $email = (string)($appointment['email'] ?? '');
        ?>
        <div class="card dh-appt-patient">
            <div class="card-header"><h5 class="mb-0">Patient Information</h5></div>
            <div class="card-body">
                <p class="mb-1"><strong><?php echo htmlspecialchars(trim(($appointment['first_name'] ?? '') . ' ' . ($appointment['last_name'] ?? ''))); ?></strong></p>
                <p class="mb-2 text-muted"><?php echo htmlspecialchars((string)($appointment['patient_number'] ?? '')); ?></p>
                <p class="mb-1">
                    <strong>Phone:</strong><br>
                    <?php if ($showSensitiveToggle): ?>
                        <span class="sensitive-value">
                            <span class="sensitive-masked"><?php echo htmlspecialchars(maskPhone($phone)); ?></span>
                            <span class="sensitive-full d-none"><?php echo htmlspecialchars($phone); ?></span>
                            <button type="button" class="btn btn-sm btn-outline-secondary sensitive-toggle ms-1" aria-label="Show phone">
                                <i class="bi bi-eye"></i>
                            </button>
                        </span>
                    <?php else: ?>
                        <?php echo htmlspecialchars(maskPhone($phone)); ?>
                    <?php endif; ?>
                </p>
                <?php if ($email !== ''): ?>
                    <p class="mb-1">
                        <strong>Email:</strong><br>
                        <?php if ($showSensitiveToggle): ?>
                            <span class="sensitive-value">
                                <span class="sensitive-masked"><?php echo htmlspecialchars(maskEmail($email)); ?></span>
                                <span class="sensitive-full d-none"><?php echo htmlspecialchars($email); ?></span>
                                <button type="button" class="btn btn-sm btn-outline-secondary sensitive-toggle ms-1" aria-label="Show email">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </span>
                        <?php else: ?>
                            <?php echo htmlspecialchars(maskEmail($email)); ?>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
                <a href="<?php echo htmlspecialchars($profileUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-outline-primary w-100 mt-3">
                    <?php echo htmlspecialchars($profileLabel); ?>
                </a>
            </div>
        </div>
        <?php
    }

    /**
     * Shared scripts: sensitive value toggles and reschedule slot loading.
     * IDs used by the shared markup: reschedule_date, reschedule_time, rescheduleForm.
     */
    function dhAppointmentDetailScripts(array $appointment, int $appointmentId): void
    {
        $dentistIdJs = !empty($appointment['dentist_id']) ? (string)(int)$appointment['dentist_id'] : 'null';
        $branchIdJs = (string)(int)($appointment['branch_id'] ?? 0);
        $serviceIdJs = (string)(int)($appointment['service_id'] ?? 0);
        ?>
        <script>
        (function () {
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('.sensitive-toggle');
                if (!btn) { return; }
                var container = btn.closest('.sensitive-value');
                if (!container) { return; }
                var masked = container.querySelector('.sensitive-masked');
                var full = container.querySelector('.sensitive-full');
                var icon = btn.querySelector('i');
                var isShowing = full && !full.classList.contains('d-none');
                if (isShowing) {
                    if (full) { full.classList.add('d-none'); }
                    if (masked) { masked.classList.remove('d-none'); }
                    if (icon) {
                        icon.classList.remove('bi-eye-slash');
                        icon.classList.add('bi-eye');
                    }
                    btn.setAttribute('aria-label', 'Show value');
                } else {
                    if (full) { full.classList.remove('d-none'); }
                    if (masked) { masked.classList.add('d-none'); }
                    if (icon) {
                        icon.classList.remove('bi-eye');
                        icon.classList.add('bi-eye-slash');
                    }
                    btn.setAttribute('aria-label', 'Hide value');
                }
            });
        })();

        document.addEventListener('DOMContentLoaded', function () {
            var dateInput = document.getElementById('reschedule_date');
            var timeSelect = document.getElementById('reschedule_time');
            if (!dateInput || !timeSelect) { return; }

            var appointmentId = <?php echo (int)$appointmentId; ?>;
            var dentistId = <?php echo $dentistIdJs; ?>;
            var branchId = <?php echo $branchIdJs; ?>;
            var serviceId = <?php echo $serviceIdJs; ?>;

            dateInput.addEventListener('change', function () {
                var date = this.value;
                timeSelect.innerHTML = '<option value="">Loading…</option>';
                if (!date) {
                    timeSelect.innerHTML = '<option value="">Select time…</option>';
                    return;
                }
                if (!branchId) {
                    timeSelect.innerHTML = '<option value="">Select time…</option>';
                    return;
                }
                if (!dentistId) {
                    timeSelect.innerHTML = '<option value="">No dentist assigned</option>';
                    return;
                }
                var url = '../api/get-available-slots.php?date=' + encodeURIComponent(date)
                    + '&branch_id=' + branchId
                    + '&dentist_id=' + dentistId
                    + '&exclude_appointment_id=' + appointmentId;
                if (serviceId) { url += '&service_id=' + serviceId; }
                fetch(url)
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        timeSelect.innerHTML = '<option value="">Select time…</option>';
                        if (data.success && data.slots) {
                            data.slots.forEach(function (slot) {
                                var option = document.createElement('option');
                                option.value = slot.slot_time;
                                option.textContent = slot.display_time;
                                timeSelect.appendChild(option);
                            });
                        }
                    })
                    .catch(function () {
                        timeSelect.innerHTML = '<option value="">Error loading slots</option>';
                    });
            });
        });
        </script>
        <?php
    }
}
