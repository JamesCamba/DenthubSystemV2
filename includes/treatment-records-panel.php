<?php
/**
 * Treatment records, before/after images, deletion approvals and appointment
 * history. Expects:
 *   $recordAppointment     appointment row (with patient/branch details)
 *   $recordAppointmentId   int
 *   $recordPatientView     bool (read-only patient view)
 *   $recordMessage         optional ['type'=>..., 'message'=>...]
 */
require_once __DIR__ . '/treatment-records.php';
require_once __DIR__ . '/treatment-media.php';

$recordAppointmentId = (int)($recordAppointmentId ?? 0);
$recordPatientView = !empty($recordPatientView);
$role = (string)($_SESSION['role'] ?? '');

if (!function_exists('dhTreatmentHistorySummary')) {
    /** Presentation-only: the concise first line of a treatment_added history entry. */
    function dhTreatmentHistorySummary(string $details): string
    {
        $details = trim($details);
        if (preg_match('/^(Treatment record #\d+ \([^)]*\))(?: with (\d+) image\(s\))?\./u', $details, $m)) {
            return $m[1] . ' with ' . (int)($m[2] ?? 0) . ' image(s).';
        }
        if ($details === '') {
            return 'Treatment record updated.';
        }
        return mb_strlen($details) > 160 ? rtrim(mb_substr($details, 0, 157)) . '...' : $details;
    }
}

$records = treatmentRecordsForAppointment($recordAppointmentId);
$imagesByRecord = treatmentImagesForRecords(array_map(function ($r) { return (int)$r['record_id']; }, $records));
$history = appointmentHistoryFor($recordAppointmentId, $recordPatientView);
$window = treatmentRecordingWindow($recordAppointment);
$canAccessRecords = treatmentCanAccessAppointment($recordAppointment);
$canWrite = !$recordPatientView && $canAccessRecords && treatmentCanWrite() && $window['can_create'];
$canModify = !$recordPatientView && $canAccessRecords && in_array($role, ['admin', 'dentist'], true) && $window['can_modify'];
$canApprove = !$recordPatientView && in_array($role, ['admin', 'dentist'], true) && treatmentCanApproveDeletion((int)$recordAppointment['branch_id']);
$canRequestDelete = !$recordPatientView && $canAccessRecords && $role === 'receptionist' && $window['can_modify'];
$canDeleteImages = $canModify;
$pending = $canApprove ? treatmentPendingDeletionRequests((int)$recordAppointment['branch_id']) : [];

$services = getServices();
?>
<div class="dh-tr" id="treatmentRecords">
    <?php if (!empty($recordMessage)): ?>
        <div class="alert alert-<?php echo htmlspecialchars($recordMessage['type']); ?> py-2"><?php echo htmlspecialchars($recordMessage['message']); ?></div>
    <?php endif; ?>

    <?php if (!$recordPatientView && !$window['can_create']): ?>
    <div class="card mb-3 dh-tr-unavailable dh-tr-unavailable--<?php echo htmlspecialchars($window['state']); ?>">
        <div class="card-body d-flex align-items-start gap-2">
            <i class="bi bi-lock-fill dh-tr-unavailable-icon" aria-hidden="true"></i>
            <div>
                <strong class="d-block">Treatment recording unavailable</strong>
                <span class="dh-tr-unavailable-text"><?php echo htmlspecialchars($window['message']); ?></span>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canApprove && $pending): ?>
    <div class="card mb-3 dh-tr-approvals">
        <div class="card-header"><h6 class="mb-0"><i class="bi bi-shield-check me-2"></i>Deletion requests awaiting your approval</h6></div>
        <div class="card-body p-0">
            <?php foreach ($pending as $req): ?>
                <div class="dh-tr-approval">
                    <div class="dh-tr-approval-info">
                        <strong><?php echo htmlspecialchars(str_replace('_', ' ', $req['record_type'])); ?> #<?php echo (int)$req['record_id']; ?></strong>
                        <span><?php echo htmlspecialchars($req['service_name'] ?? ''); ?> · appointment #<?php echo (int)($req['appointment_id'] ?? 0); ?></span>
                        <span class="text-muted small">Requested by <?php echo htmlspecialchars($req['requested_by_name']); ?> (<?php echo htmlspecialchars($req['requested_by_role']); ?>) · <?php echo htmlspecialchars(formatDateTimeUtcToApp($req['created_at'])); ?></span>
                        <?php if (!empty($req['reason'])): ?>
                            <span class="dh-tr-reason">“<?php echo htmlspecialchars($req['reason']); ?>”</span>
                        <?php endif; ?>
                    </div>
                    <form method="POST" class="dh-tr-approval-actions">
                        <?php echo csrfField(); ?>
                        <input type="hidden" name="treatment_action" value="review_deletion">
                        <input type="hidden" name="request_id" value="<?php echo (int)$req['request_id']; ?>">
                        <input type="text" class="form-control form-control-sm" name="review_notes" maxlength="500" placeholder="Note (optional)">
                        <button class="btn btn-sm btn-success" name="decision" value="approve" data-tr-confirm-approve data-service="<?php echo htmlspecialchars($req['service_name'] ?? ''); ?>">Approve</button>
                        <button class="btn btn-sm btn-outline-danger" name="decision" value="reject">Reject</button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h6 class="mb-0"><i class="bi bi-clipboard2-pulse me-2"></i><?php echo $recordPatientView ? 'Treatment records' : 'Procedure records'; ?></h6>
            <span class="badge bg-secondary"><?php echo count($records); ?></span>
        </div>
        <div class="card-body">
            <?php if (!$records): ?>
                <p class="text-muted mb-0">No treatment records yet.</p>
            <?php endif; ?>
            <?php foreach ($records as $record): ?>
                <?php $images = $imagesByRecord[(int)$record['record_id']] ?? []; ?>
                <article class="dh-tr-record">
                    <header class="dh-tr-record-head">
                        <div class="dh-tr-service-block">
                            <span class="dh-tr-label">Service</span>
                            <strong class="dh-tr-service"><?php echo htmlspecialchars($record['service_name']); ?></strong>
                        </div>
                        <?php if (!empty($record['follow_up_date'])): ?>
                            <span class="badge bg-info text-dark"><i class="bi bi-calendar-plus me-1"></i>Follow-up <?php echo htmlspecialchars(formatDate($record['follow_up_date'])); ?></span>
                        <?php endif; ?>
                    </header>
                    <dl class="dh-tr-meta">
                        <div class="dh-tr-meta-item">
                            <dt class="dh-tr-label">Date</dt>
                            <dd><?php echo htmlspecialchars(formatDateTimeUtcToApp($record['created_at'])); ?></dd>
                        </div>
                        <div class="dh-tr-meta-item">
                            <dt class="dh-tr-label">Recorded by</dt>
                            <dd><?php echo htmlspecialchars(treatmentCreatorName($record)); ?></dd>
                        </div>
                    </dl>
                    <div class="dh-tr-section">
                        <span class="dh-tr-label">Treatment Details</span>
                        <p class="dh-tr-details"><?php echo nl2br(htmlspecialchars($record['treatment_details'])); ?></p>
                    </div>
                    <?php if (!empty($record['notes'])): ?>
                        <div class="dh-tr-section">
                            <span class="dh-tr-label">Notes</span>
                            <p class="dh-tr-notes"><?php echo nl2br(htmlspecialchars($record['notes'])); ?></p>
                        </div>
                    <?php endif; ?>

                    <?php echo treatmentMediaGallery($images, $canDeleteImages, (string)$record['service_name']); ?>

                    <?php if (!$recordPatientView): ?>
                        <div class="dh-tr-actions">
                            <?php if ($canModify): ?>
                                <form method="POST" class="dh-tr-delete-form" data-tr-confirm-form data-service="<?php echo htmlspecialchars($record['service_name']); ?>" data-date="<?php echo htmlspecialchars(formatDateTimeUtcToApp($record['created_at'])); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="treatment_action" value="delete_direct">
                                    <input type="hidden" name="record_type" value="treatment_record">
                                    <input type="hidden" name="record_id" value="<?php echo (int)$record['record_id']; ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete record</button>
                                </form>
                            <?php elseif ($canRequestDelete): ?>
                                <details class="dh-tr-request">
                                    <summary class="btn btn-sm btn-outline-warning">Request deletion</summary>
                                    <form method="POST" class="dh-tr-request-form">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="treatment_action" value="request_deletion">
                                        <input type="hidden" name="record_type" value="treatment_record">
                                        <input type="hidden" name="record_id" value="<?php echo (int)$record['record_id']; ?>">
                                        <input type="text" class="form-control form-control-sm" name="reason" maxlength="1000" placeholder="Reason for deletion" required>
                                        <button class="btn btn-sm btn-warning">Submit request</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($canWrite): ?>
    <div class="card mb-3">
        <div class="card-header"><h6 class="mb-0"><i class="bi bi-plus-circle me-2"></i>Add procedure record</h6></div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data" class="dh-tr-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="treatment_action" value="add_record">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="trService">Service performed <span class="text-danger">*</span></label>
                        <select class="form-select" id="trService" name="service_id" required>
                            <?php $services->data_seek(0); while ($service = $services->fetch_assoc()): ?>
                                <option value="<?php echo (int)$service['service_id']; ?>" <?php echo (int)$service['service_id'] === (int)$recordAppointment['service_id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($service['service_name']); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="trFollowUp">Suggested follow-up date <span class="text-muted small">(optional)</span></label>
                        <input type="date" class="form-control" id="trFollowUp" name="follow_up_date" min="<?php echo htmlspecialchars(date('Y-m-d')); ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="trDetails">Treatment details <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="trDetails" name="treatment_details" rows="3" maxlength="4000" required placeholder="Procedure performed, materials used, outcome…"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="trNotes">Notes <span class="text-muted small">(optional)</span></label>
                        <textarea class="form-control" id="trNotes" name="notes" rows="2" maxlength="4000"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="dh-tr-upload-grid">
                            <section class="dh-tr-upload-card dh-tr-upload-card--before" aria-label="Before image upload">
                                <header class="dh-tr-upload-head">
                                    <div class="dh-tr-upload-title-wrap">
                                        <span class="dh-tr-kind-badge dh-tr-kind-before">Before</span>
                                        <span class="dh-tr-upload-title">Before images</span>
                                    </div>
                                    <span class="dh-tr-upload-count" data-tr-count="before">0 of 4 selected</span>
                                </header>
                                <label class="dh-tr-drop" for="trBefore">
                                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                                    <span class="dh-tr-drop-title">Choose before images</span>
                                    <span class="dh-tr-drop-hint">JPEG, PNG or WebP · up to 4 images · 5 MB each</span>
                                </label>
                                <input type="file" class="dh-tr-file-input" id="trBefore" name="before_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                                <p class="dh-tr-upload-note" data-tr-note="before" hidden>Only the first 4 images are kept.</p>
                                <div class="dh-tr-pending" data-tr-pending="before" aria-live="polite"></div>
                            </section>
                            <section class="dh-tr-upload-card dh-tr-upload-card--after" aria-label="After image upload">
                                <header class="dh-tr-upload-head">
                                    <div class="dh-tr-upload-title-wrap">
                                        <span class="dh-tr-kind-badge dh-tr-kind-after">After</span>
                                        <span class="dh-tr-upload-title">After images</span>
                                    </div>
                                    <span class="dh-tr-upload-count" data-tr-count="after">0 of 4 selected</span>
                                </header>
                                <label class="dh-tr-drop" for="trAfter">
                                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                                    <span class="dh-tr-drop-title">Choose after images</span>
                                    <span class="dh-tr-drop-hint">JPEG, PNG or WebP · up to 4 images · 5 MB each</span>
                                </label>
                                <input type="file" class="dh-tr-file-input" id="trAfter" name="after_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                                <p class="dh-tr-upload-note" data-tr-note="after" hidden>Only the first 4 images are kept.</p>
                                <div class="dh-tr-pending" data-tr-pending="after" aria-live="polite"></div>
                            </section>
                        </div>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i>Save record</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><h6 class="mb-0"><i class="bi bi-clock-history me-2"></i>Appointment history</h6></div>
        <div class="card-body">
            <?php if (!$history): ?>
                <p class="text-muted mb-0">No history recorded yet.</p>
            <?php else: ?>
                <ol class="dh-tr-history">
                    <?php foreach ($history as $entry): ?>
                        <?php $isTreatmentEntry = ($entry['action'] ?? '') === 'treatment_added'; ?>
                        <li>
                            <span class="dh-tr-history-dot" aria-hidden="true"></span>
                            <?php if ($isTreatmentEntry): ?>
                                <div class="dh-tr-history-treatment">
                                    <strong class="dh-tr-history-headline">
                                        <?php echo htmlspecialchars(formatDateTimeUtcToApp($entry['created_at'])); ?>
                                        <?php if (!$recordPatientView && !empty($entry['actor_name'])): ?>
                                            · <?php echo htmlspecialchars($entry['actor_name']); ?> (<?php echo htmlspecialchars(treatmentRoleLabel($entry['actor_role'] ?? '')); ?>)
                                        <?php endif; ?>
                                    </strong>
                                    <p class="mb-0 dh-tr-history-details"><?php echo htmlspecialchars(dhTreatmentHistorySummary((string)($entry['details'] ?? ''))); ?></p>
                                </div>
                            <?php else: ?>
                                <div>
                                    <strong><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $entry['action']))); ?></strong>
                                    <span class="dh-tr-history-meta">
                                        <?php echo htmlspecialchars(formatDateTimeUtcToApp($entry['created_at'])); ?>
                                        <?php if (!$recordPatientView && !empty($entry['actor_name'])): ?>
                                            · <?php echo htmlspecialchars($entry['actor_name']); ?> (<?php echo htmlspecialchars(ucfirst((string)$entry['actor_role'])); ?>)
                                        <?php endif; ?>
                                    </span>
                                    <?php if (!empty($entry['details'])): ?>
                                        <p class="mb-0 dh-tr-history-details"><?php echo nl2br(htmlspecialchars($entry['details'])); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php echo treatmentMediaAssets(!$recordPatientView, ($canModify || ($canApprove && $pending))); ?>

<script>
(function () {
    var configs = [
        { kind: 'before', input: document.getElementById('trBefore') },
        { kind: 'after', input: document.getElementById('trAfter') }
    ];
    if (!configs[0].input && !configs[1].input) { return; }

    var MAX_FILES = 4;
    var supportsDataTransfer = typeof window.DataTransfer !== 'undefined';
    var filesByKind = { before: [], after: [] };
    var urlsByKind = { before: [], after: [] };
    var overflowByKind = { before: false, after: false };

    function fileKey(file) {
        return [file.name, file.size, file.lastModified].join('|');
    }

    function isImage(file) {
        return /^image\//.test(file.type || '');
    }

    function syncInput(input, files) {
        if (!supportsDataTransfer || !input) { return; }
        var dt = new DataTransfer();
        files.forEach(function (file) { dt.items.add(file); });
        input.files = dt.files;
    }

    function revokeUrls(kind) {
        urlsByKind[kind].forEach(function (url) { URL.revokeObjectURL(url); });
        urlsByKind[kind] = [];
    }

    function render(kind) {
        var pending = document.querySelector('[data-tr-pending="' + kind + '"]');
        var countEl = document.querySelector('[data-tr-count="' + kind + '"]');
        var noteEl = document.querySelector('[data-tr-note="' + kind + '"]');
        var label = kind === 'after' ? 'After' : 'Before';
        var files = filesByKind[kind];

        if (countEl) {
            countEl.textContent = files.length + ' of ' + MAX_FILES + ' selected';
        }
        if (noteEl) {
            noteEl.hidden = !overflowByKind[kind];
        }
        if (!pending) { return; }

        revokeUrls(kind);
        pending.innerHTML = '';

        files.forEach(function (file, index) {
            var card = document.createElement('figure');
            card.className = 'dh-tr-pending-card';

            var img = document.createElement('img');
            var url = URL.createObjectURL(file);
            urlsByKind[kind].push(url);
            img.src = url;
            img.alt = label + ' preview: ' + file.name;
            card.appendChild(img);

            var badge = document.createElement('span');
            badge.className = 'dh-tr-kind-badge dh-tr-kind-' + kind;
            badge.textContent = label;
            card.appendChild(badge);

            if (supportsDataTransfer) {
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'dh-tr-pending-remove';
                remove.setAttribute('aria-label', 'Remove ' + label.toLowerCase() + ' image ' + file.name);
                remove.title = 'Remove selected image';
                remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
                remove.addEventListener('click', function () {
                    var at = filesByKind[kind].indexOf(file);
                    if (at === -1) { return; }
                    filesByKind[kind].splice(at, 1);
                    overflowByKind[kind] = false;
                    syncInput(configs.filter(function (c) { return c.kind === kind; })[0].input, filesByKind[kind]);
                    render(kind);
                });
                card.appendChild(remove);
            }

            var caption = document.createElement('figcaption');
            caption.textContent = file.name;
            caption.title = file.name;
            card.appendChild(caption);

            pending.appendChild(card);
        });
    }

    configs.forEach(function (config) {
        if (!config.input) { return; }
        config.input.addEventListener('change', function () {
            var kind = config.kind;
            var picked = Array.prototype.slice.call(config.input.files || []).filter(isImage);
            var existing = filesByKind[kind].slice();
            var keys = {};
            existing.forEach(function (file) { keys[fileKey(file)] = true; });
            var overflow = false;

            picked.forEach(function (file) {
                var key = fileKey(file);
                if (keys[key]) { return; }
                if (existing.length >= MAX_FILES) {
                    overflow = true;
                    return;
                }
                keys[key] = true;
                existing.push(file);
            });

            filesByKind[kind] = existing.slice(0, MAX_FILES);
            overflowByKind[kind] = overflow;
            syncInput(config.input, filesByKind[kind]);
            render(kind);
        });
    });
})();
</script>
