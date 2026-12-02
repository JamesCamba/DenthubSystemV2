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

$recordAppointmentId = (int)($recordAppointmentId ?? 0);
$recordPatientView = !empty($recordPatientView);
$role = (string)($_SESSION['role'] ?? '');

$records = treatmentRecordsForAppointment($recordAppointmentId);
$imagesByRecord = treatmentImagesForRecords(array_map(function ($r) { return (int)$r['record_id']; }, $records));
$history = appointmentHistoryFor($recordAppointmentId, $recordPatientView);
$canWrite = !$recordPatientView && treatmentCanWrite() && treatmentCanAccessAppointment($recordAppointment);
$canApprove = !$recordPatientView && in_array($role, ['admin', 'dentist'], true) && treatmentCanApproveDeletion((int)$recordAppointment['branch_id']);
$canRequestDelete = !$recordPatientView && $role === 'receptionist';
$pending = $canApprove ? treatmentPendingDeletionRequests((int)$recordAppointment['branch_id']) : [];

$services = getServices();
?>
<div class="dh-tr" id="treatmentRecords">
    <?php if (!empty($recordMessage)): ?>
        <div class="alert alert-<?php echo htmlspecialchars($recordMessage['type']); ?> py-2"><?php echo htmlspecialchars($recordMessage['message']); ?></div>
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
                        <input type="hidden" name="treatment_action" value="review_deletion">
                        <input type="hidden" name="request_id" value="<?php echo (int)$req['request_id']; ?>">
                        <input type="text" class="form-control form-control-sm" name="review_notes" maxlength="500" placeholder="Note (optional)">
                        <button class="btn btn-sm btn-success" name="decision" value="approve" onclick="return confirm('Approve this deletion? The record is kept in history.')">Approve</button>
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
                        <div>
                            <strong><?php echo htmlspecialchars($record['service_name']); ?></strong>
                            <span class="text-muted small d-block">
                                <?php echo htmlspecialchars(formatDateTimeUtcToApp($record['created_at'])); ?>
                                <?php if (!$recordPatientView): ?>
                                    · by <?php echo htmlspecialchars($record['created_by_name'] ?: 'Staff'); ?> (<?php echo htmlspecialchars(ucfirst((string)$record['created_by_role'])); ?>)
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if (!empty($record['follow_up_date'])): ?>
                            <span class="badge bg-info text-dark"><i class="bi bi-calendar-plus me-1"></i>Follow-up <?php echo htmlspecialchars(formatDate($record['follow_up_date'])); ?></span>
                        <?php endif; ?>
                    </header>
                    <p class="dh-tr-details"><?php echo nl2br(htmlspecialchars($record['treatment_details'])); ?></p>
                    <?php if (!empty($record['notes'])): ?>
                        <p class="dh-tr-notes"><strong>Notes:</strong> <?php echo nl2br(htmlspecialchars($record['notes'])); ?></p>
                    <?php endif; ?>

                    <?php if ($images): ?>
                        <div class="dh-tr-gallery">
                            <?php foreach (['before' => 'Before', 'after' => 'After'] as $kind => $label): ?>
                                <?php
                                $kindImages = array_values(array_filter($images, function ($img) use ($kind) {
                                    return $img['image_kind'] === $kind;
                                }));
                                if (!$kindImages) { continue; }
                                ?>
                                <div class="dh-tr-gallery-group">
                                    <span class="dh-tr-gallery-label"><?php echo $label; ?></span>
                                    <div class="dh-tr-thumbs">
                                        <?php foreach ($kindImages as $image): ?>
                                            <a href="../api/treatment-image.php?id=<?php echo (int)$image['image_id']; ?>" target="_blank" rel="noopener" class="dh-tr-thumb">
                                                <img src="../api/treatment-image.php?id=<?php echo (int)$image['image_id']; ?>" alt="<?php echo $label; ?> procedure image" loading="lazy">
                                            </a>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!$recordPatientView): ?>
                        <div class="dh-tr-actions">
                            <?php if (in_array($role, ['admin', 'dentist'], true)): ?>
                                <form method="POST" onsubmit="return confirm('Delete this treatment record? It stays in the audit history.')">
                                    <input type="hidden" name="treatment_action" value="delete_direct">
                                    <input type="hidden" name="record_type" value="treatment_record">
                                    <input type="hidden" name="record_id" value="<?php echo (int)$record['record_id']; ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete record</button>
                                </form>
                            <?php elseif ($canRequestDelete): ?>
                                <details class="dh-tr-request">
                                    <summary class="btn btn-sm btn-outline-warning">Request deletion</summary>
                                    <form method="POST" class="dh-tr-request-form">
                                        <input type="hidden" name="treatment_action" value="request_deletion">
                                        <input type="hidden" name="record_type" value="treatment_record">
                                        <input type="hidden" name="record_id" value="<?php echo (int)$record['record_id']; ?>">
                                        <input type="text" class="form-control form-control-sm" name="reason" maxlength="1000" placeholder="Reason for deletion" required>
                                        <button class="btn btn-sm btn-warning">Submit request</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                        <?php if ($images && in_array($role, ['admin', 'dentist'], true)): ?>
                            <div class="dh-tr-image-admin">
                                <?php foreach ($images as $image): ?>
                                    <form method="POST" onsubmit="return confirm('Delete this image? It stays in the audit history.')">
                                        <input type="hidden" name="treatment_action" value="delete_direct">
                                        <input type="hidden" name="record_type" value="treatment_image">
                                        <input type="hidden" name="record_id" value="<?php echo (int)$image['image_id']; ?>">
                                        <button class="btn btn-sm btn-link text-danger p-0">Remove <?php echo htmlspecialchars($image['image_kind']); ?> image #<?php echo (int)$image['image_id']; ?></button>
                                    </form>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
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
                    <div class="col-md-6">
                        <label class="form-label" for="trBefore">Before images <span class="text-muted small">(optional, max 4)</span></label>
                        <input type="file" class="form-control" id="trBefore" name="before_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="trAfter">After images <span class="text-muted small">(optional, max 4)</span></label>
                        <input type="file" class="form-control" id="trAfter" name="after_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                    </div>
                    <div class="col-12 dh-tr-previews" id="dhTrPreviews" aria-live="polite"></div>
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
                        <li>
                            <span class="dh-tr-history-dot" aria-hidden="true"></span>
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
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('dhTrPreviews');
    if (!input) { return; }
    var before = document.getElementById('trBefore');
    var after = document.getElementById('trAfter');
    function preview() {
        input.innerHTML = '';
        [['Before', before], ['After', after]].forEach(function (pair) {
            if (!pair[1] || !pair[1].files) { return; }
            Array.prototype.forEach.call(pair[1].files, function (file) {
                if (!/^image\//.test(file.type)) { return; }
                var fig = document.createElement('figure');
                fig.className = 'dh-tr-preview';
                var img = document.createElement('img');
                img.alt = pair[0] + ' preview';
                img.src = URL.createObjectURL(file);
                img.onload = function () { URL.revokeObjectURL(img.src); };
                var cap = document.createElement('figcaption');
                cap.textContent = pair[0];
                fig.appendChild(img);
                fig.appendChild(cap);
                input.appendChild(fig);
            });
        });
    }
    [before, after].forEach(function (el) { if (el) { el.addEventListener('change', preview); } });
})();
</script>
