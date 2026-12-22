<?php
/**
 * POST handlers for treatment record creation and the deletion approval flow.
 * Include before any output, from a page that has already authorized access to
 * the appointment and set $treatmentAppointment / $treatmentAppointmentId.
 */

require_once __DIR__ . '/treatment-records.php';

/**
 * @return array{type:string,message:string}|null null when no action was posted
 */
function handleTreatmentRecordActions(array $appointment, int $appointmentId): ?array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['treatment_action'])) {
        return null;
    }
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        return ['type' => 'danger', 'message' => 'Security check failed. Please refresh the page and try again.'];
    }
    $action = (string)$_POST['treatment_action'];
    $role = (string)($_SESSION['role'] ?? '');

    if (!treatmentCanAccessAppointment($appointment)) {
        return ['type' => 'danger', 'message' => 'You are not allowed to change this appointment.'];
    }

    // Server-side timing rules: pending, future-dated, completed, cancelled and
    // no-show appointments cannot create or modify treatment records, even via
    // a directly submitted POST request.
    $window = treatmentRecordingWindow($appointment);

    if ($action === 'add_record') {
        if (!treatmentCanWrite()) {
            return ['type' => 'danger', 'message' => 'You are not allowed to add treatment records.'];
        }
        if (!$window['can_create']) {
            return ['type' => 'danger', 'message' => $window['message'] ?: 'Treatment records are unavailable for this appointment.'];
        }
        $result = createTreatmentRecord($appointmentId, $_POST, $_FILES);
        if ($result['ok']) {
            $message = 'Treatment record saved.';
            if ($result['images'] > 0) {
                $message .= ' ' . $result['images'] . ' image(s) uploaded.';
            }
            return ['type' => 'success', 'message' => $message];
        }
        return ['type' => 'danger', 'message' => $result['error'] ?: 'Could not save the treatment record.'];
    }

    if ($action === 'request_deletion') {
        if ($role !== 'receptionist') {
            return ['type' => 'danger', 'message' => 'Only receptionists use the approval request flow.'];
        }
        if (!$window['can_modify']) {
            return ['type' => 'danger', 'message' => $window['message'] ?: 'Treatment records are read-only for this appointment.'];
        }
        return treatmentRequestDeletion($appointment, $appointmentId, $_POST);
    }

    if ($action === 'delete_direct') {
        if (!in_array($role, ['admin', 'dentist'], true)) {
            return ['type' => 'danger', 'message' => 'You are not allowed to delete this record.'];
        }
        if (!$window['can_modify']) {
            return ['type' => 'danger', 'message' => $window['message'] ?: 'Treatment records are read-only for this appointment.'];
        }
        return treatmentDeleteDirect($appointment, $appointmentId, $_POST);
    }

    if ($action === 'review_deletion') {
        if (!in_array($role, ['admin', 'dentist'], true)) {
            return ['type' => 'danger', 'message' => 'You are not allowed to review deletion requests.'];
        }
        return treatmentReviewDeletion((int)($_POST['request_id'] ?? 0), (string)($_POST['decision'] ?? ''), (string)($_POST['review_notes'] ?? ''));
    }

    return ['type' => 'danger', 'message' => 'Unknown action.'];
}

/** Receptionist asks for a record or image to be removed. */
function treatmentRequestDeletion(array $appointment, int $appointmentId, array $input): array
{
    if (($_SESSION['role'] ?? '') !== 'receptionist') {
        return ['type' => 'danger', 'message' => 'Only receptionists use the approval request flow.'];
    }
    $type = (string)($input['record_type'] ?? '');
    $recordId = (int)($input['record_id'] ?? 0);
    $reason = trim((string)($input['reason'] ?? ''));
    if (!in_array($type, ['treatment_record', 'treatment_image'], true) || $recordId <= 0) {
        return ['type' => 'danger', 'message' => 'Invalid deletion request.'];
    }
    if (mb_strlen($reason) > 1000) {
        return ['type' => 'danger', 'message' => 'Please keep the reason under 1000 characters.'];
    }

    $db = getDB();
    if ($type === 'treatment_record') {
        $stmt = $db->prepare('SELECT record_id, appointment_id FROM treatment_records WHERE record_id = ? AND is_deleted = FALSE');
        $stmt->bind_param('i', $recordId);
    } else {
        $stmt = $db->prepare('SELECT tri.image_id AS record_id, tr.appointment_id FROM treatment_record_images tri JOIN treatment_records tr ON tr.record_id = tri.record_id WHERE tri.image_id = ? AND tri.is_deleted = FALSE');
        $stmt->bind_param('i', $recordId);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row || (int)$row['appointment_id'] !== $appointmentId) {
        return ['type' => 'danger', 'message' => 'That record does not belong to this appointment.'];
    }

    try {
        $pdo = getDB()->getPDO();
        $stmt = $pdo->prepare(
            "INSERT INTO deletion_requests (record_type, record_id, requested_by_user_id, reason)
             VALUES (?, ?, ?, ?)
             ON CONFLICT DO NOTHING
             RETURNING request_id"
        );
        $stmt->execute([$type, $recordId, (int)$_SESSION['user_id'], $reason !== '' ? $reason : null]);
        $new = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$new) {
            return ['type' => 'warning', 'message' => 'A deletion request for this item is already pending.'];
        }
        $requestId = (int)$new['request_id'];
    } catch (Throwable $e) {
        error_log('treatmentRequestDeletion failed: ' . $e->getMessage());
        return ['type' => 'danger', 'message' => 'Could not submit the deletion request.'];
    }

    appointmentHistoryLog($appointmentId, 'deletion_requested', 'Deletion requested for ' . str_replace('_', ' ', $type) . ' #' . $recordId . ($reason !== '' ? ' — ' . $reason : ''), 'staff');

    // Admins and the branch dentists authorize the deletion.
    $approvers = array_merge(
        notificationBranchRecipients((int)$appointment['branch_id'], ['admin', 'dentist'])
    );
    foreach (array_unique($approvers) as $userId) {
        createNotification([
            'recipient_user_id' => $userId,
            'type' => 'deletion_request',
            'title' => 'Deletion approval needed',
            'message' => 'A receptionist requested deletion of ' . str_replace('_', ' ', $type) . ' for ' . $appointment['appointment_number'] . ' (' . trim($appointment['first_name'] . ' ' . $appointment['last_name']) . ').',
            'appointment_id' => $appointmentId,
            'patient_id' => (int)$appointment['patient_id'],
            'action_url' => 'view-appointment.php?id=' . $appointmentId,
            'dedupe_key' => 'deletion-' . $requestId . '-u' . $userId,
        ]);
    }

    return ['type' => 'success', 'message' => 'Deletion request submitted. An admin or dentist must approve it before anything is removed.'];
}

/** Admin/dentist removes a record or image immediately (soft delete + history). */
function treatmentDeleteDirect(array $appointment, int $appointmentId, array $input): array
{
    $role = (string)($_SESSION['role'] ?? '');
    if (!in_array($role, ['admin', 'dentist'], true)) {
        return ['type' => 'danger', 'message' => 'You are not allowed to delete this record.'];
    }
    if ($role === 'dentist' && (int)($appointment['branch_id'] ?? 0) !== (int)($_SESSION['branch_id'] ?? 0)) {
        return ['type' => 'danger', 'message' => 'You are not allowed to delete records outside your branch.'];
    }
    $type = (string)($input['record_type'] ?? '');
    $recordId = (int)($input['record_id'] ?? 0);
    if (!in_array($type, ['treatment_record', 'treatment_image'], true) || $recordId <= 0) {
        return ['type' => 'danger', 'message' => 'Invalid delete request.'];
    }

    $pdo = getDB()->getPDO();
    try {
        if ($type === 'treatment_record') {
            $stmt = $pdo->prepare('UPDATE treatment_records SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE record_id = ? AND appointment_id = ? AND is_deleted = FALSE');
            $stmt->execute([(int)$_SESSION['user_id'], $recordId, $appointmentId]);
            $pdo->prepare('UPDATE treatment_record_images SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE record_id = ? AND is_deleted = FALSE')
                ->execute([(int)$_SESSION['user_id'], $recordId]);
        } else {
            $stmt = $pdo->prepare('UPDATE treatment_record_images SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE image_id = ? AND record_id IN (SELECT record_id FROM treatment_records WHERE appointment_id = ?) AND is_deleted = FALSE');
            $stmt->execute([(int)$_SESSION['user_id'], $recordId, $appointmentId]);
        }
        if ($stmt->rowCount() < 1) {
            return ['type' => 'warning', 'message' => 'That item was already removed.'];
        }
    } catch (Throwable $e) {
        error_log('treatmentDeleteDirect failed: ' . $e->getMessage());
        return ['type' => 'danger', 'message' => 'Could not delete the item.'];
    }

    appointmentHistoryLog($appointmentId, 'record_deleted', ucfirst(str_replace('_', ' ', $type)) . ' #' . $recordId . ' deleted.', 'staff');
    return ['type' => 'success', 'message' => 'Item removed. The history entry is preserved.'];
}

/** Approve or reject a pending deletion request. */
function treatmentReviewDeletion(int $requestId, string $decision, string $notes): array
{
    if ($requestId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        return ['type' => 'danger', 'message' => 'Invalid review.'];
    }
    $db = getDB();
    $stmt = $db->prepare('SELECT * FROM deletion_requests WHERE request_id = ? AND status = ?');
    $pending = 'pending';
    $stmt->bind_param('is', $requestId, $pending);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();
    if (!$req) {
        return ['type' => 'warning', 'message' => 'That request is no longer pending.'];
    }

    // Resolve the branch and appointment for authorization.
    if ($req['record_type'] === 'treatment_record') {
        $lookup = $db->prepare('SELECT tr.*, a.appointment_id FROM treatment_records tr LEFT JOIN appointments a ON a.appointment_id = tr.appointment_id WHERE tr.record_id = ?');
        $lookup->bind_param('i', $req['record_id']);
    } else {
        $lookup = $db->prepare('SELECT tr.*, a.appointment_id, tri.image_id FROM treatment_record_images tri JOIN treatment_records tr ON tr.record_id = tri.record_id LEFT JOIN appointments a ON a.appointment_id = tr.appointment_id WHERE tri.image_id = ?');
        $lookup->bind_param('i', $req['record_id']);
    }
    $lookup->execute();
    $record = $lookup->get_result()->fetch_assoc();
    if (!$record) {
        return ['type' => 'danger', 'message' => 'The referenced record no longer exists.'];
    }
    if (!treatmentCanApproveDeletion((int)$record['branch_id'])) {
        return ['type' => 'danger', 'message' => 'You are not authorized to review this deletion.'];
    }

    $pdo = $db->getPDO();
    try {
        $pdo->beginTransaction();
        $status = $decision === 'approve' ? 'approved' : 'rejected';
        $upd = $pdo->prepare('UPDATE deletion_requests SET status = ?, reviewed_by_user_id = ?, reviewed_at = CURRENT_TIMESTAMP, review_notes = ? WHERE request_id = ? AND status = ?');
        $upd->execute([$status, (int)$_SESSION['user_id'], $notes !== '' ? $notes : null, $requestId, 'pending']);
        if ($upd->rowCount() < 1) {
            $pdo->rollBack();
            return ['type' => 'warning', 'message' => 'That request was already reviewed.'];
        }

        if ($decision === 'approve') {
            if ($req['record_type'] === 'treatment_record') {
                $pdo->prepare('UPDATE treatment_records SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE record_id = ?')
                    ->execute([(int)$_SESSION['user_id'], (int)$req['record_id']]);
                $pdo->prepare('UPDATE treatment_record_images SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE record_id = ?')
                    ->execute([(int)$_SESSION['user_id'], (int)$req['record_id']]);
            } else {
                $pdo->prepare('UPDATE treatment_record_images SET is_deleted = TRUE, deleted_at = CURRENT_TIMESTAMP, deleted_by_user_id = ? WHERE image_id = ?')
                    ->execute([(int)$_SESSION['user_id'], (int)$req['record_id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('treatmentReviewDeletion failed: ' . $e->getMessage());
        return ['type' => 'danger', 'message' => 'Could not save the review.'];
    }

    $appointmentId = (int)($record['appointment_id'] ?? 0);
    if ($appointmentId > 0) {
        appointmentHistoryLog(
            $appointmentId,
            'deletion_' . $status,
            'Deletion request #' . $requestId . ' for ' . str_replace('_', ' ', $req['record_type']) . ' #' . $req['record_id'] . ' was ' . $status . ($notes !== '' ? ' — ' . $notes : ''),
            'staff'
        );
    }

    // requested_by_user_id is nullable: the audit row survives the requester's
    // deletion via ON DELETE SET NULL. With no requester there is nobody to
    // notify, so skip the notification instead of coercing NULL to user 0.
    if (!empty($req['requested_by_user_id'])) {
        createNotification([
            'recipient_user_id' => (int)$req['requested_by_user_id'],
            'type' => 'deletion_review',
            'title' => 'Deletion request ' . $status,
            'message' => 'Your deletion request for ' . str_replace('_', ' ', $req['record_type']) . ' #' . $req['record_id'] . ' was ' . $status . '.',
            'appointment_id' => $appointmentId ?: null,
            'patient_id' => (int)$record['patient_id'],
            'action_url' => $appointmentId ? 'view-appointment.php?id=' . $appointmentId : null,
            'dedupe_key' => 'deletion-review-' . $requestId,
        ]);
    }

    return ['type' => 'success', 'message' => 'Deletion request ' . $status . '.'];
}
