<?php
/**
 * Denthub Dental Clinic - Treatment / procedure records.
 *
 * Dentists and receptionists add procedure records with optional before/after
 * images. Receptionists cannot delete without approval; admins and dentists can
 * approve or reject. Deletions are soft, and every step is written to the
 * appointment history.
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/booking-rules.php';
require_once __DIR__ . '/notifications.php';

if (!defined('TREATMENT_IMAGE_MAX_BYTES')) {
    define('TREATMENT_IMAGE_MAX_BYTES', 5242880); // 5 MB per image
}
if (!defined('TREATMENT_IMAGE_MAX_FILES')) {
    define('TREATMENT_IMAGE_MAX_FILES', 4);
}

/** True when the signed-in staff account may write treatment records. */
function treatmentCanWrite(): bool
{
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['dentist', 'receptionist', 'admin'], true);
}

/** Human-readable role label for treatment record attribution. */
function treatmentRoleLabel($role): string
{
    $role = strtolower(trim((string)$role));
    $labels = [
        'admin' => 'Admin',
        'dentist' => 'Dentist',
        'receptionist' => 'Receptionist',
        'staff' => 'Staff',
        'patient' => 'Patient',
    ];
    if (isset($labels[$role])) {
        return $labels[$role];
    }
    return $role !== '' ? ucfirst(str_replace('_', ' ', $role)) : 'Staff';
}

/** "Name (Role)" using the creator stored on the record. */
function treatmentCreatorName(array $record): string
{
    $name = trim((string)($record['created_by_name'] ?? ''));
    if ($name === '') {
        $name = 'Staff';
    }
    return $name . ' (' . treatmentRoleLabel($record['created_by_role'] ?? '') . ')';
}

/** "by Name (Role)" label using the creator stored on the record. */
function treatmentCreatorLabel(array $record): string
{
    return 'by ' . treatmentCreatorName($record);
}

/**
 * Load an appointment with the contextual fields needed for authorization.
 */
function treatmentAppointment(int $appointmentId): ?array
{
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT a.*, p.first_name, p.last_name, s.service_name, b.branch_name,
                d.user_id AS dentist_user_id, u.full_name AS dentist_name
         FROM appointments a
         JOIN patients p ON p.patient_id = a.patient_id
         JOIN services s ON s.service_id = a.service_id
         LEFT JOIN branches b ON b.branch_id = a.branch_id
         LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
         LEFT JOIN users u ON u.user_id = d.user_id
         WHERE a.appointment_id = ?"
    );
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

/** Session dentist_id, or null. */
function treatmentSessionDentistId(): ?int
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    if (($_SESSION['role'] ?? '') !== 'dentist') {
        return $cache = null;
    }
    $db = getDB();
    $stmt = $db->prepare('SELECT dentist_id FROM dentists WHERE user_id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $cache = $row ? (int)$row['dentist_id'] : null;
}

/**
 * Can the current staff session access this appointment's records?
 * Admin: any. Dentist: own appointments only. Receptionist: own branch only.
 */
function treatmentCanAccessAppointment(array $appointment): bool
{
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin' || $role === 'staff') {
        return true;
    }
    if ($role === 'dentist') {
        return (int)($appointment['dentist_id'] ?? 0) === (int)(treatmentSessionDentistId() ?? 0);
    }
    if ($role === 'receptionist') {
        return (int)($appointment['branch_id'] ?? 0) === (int)($_SESSION['branch_id'] ?? 0);
    }
    return false;
}

/** Can the current staff session delete/approve for this record's branch? */
function treatmentCanApproveDeletion(int $branchId): bool
{
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin') {
        return true;
    }
    if ($role === 'dentist') {
        return $branchId === (int)($_SESSION['branch_id'] ?? 0);
    }
    return false;
}

/**
 * When may treatment records be created or modified for an appointment?
 *
 * Uses the appointment's scheduled date and the clinic timezone (bookingNow),
 * never the database clock, so comparisons stay consistent.
 *
 * @return array{state:string,can_create:bool,can_modify:bool,message:string,date:?string}
 */
function treatmentRecordingWindow(array $appointment): array
{
    $today = bookingNow()->format('Y-m-d');
    $rawDate = (string)($appointment['appointment_date'] ?? '');
    $date = normalizeTreatmentDate(substr($rawDate, 0, 10));
    $status = strtolower(trim((string)($appointment['status'] ?? '')));
    $prettyDate = $date !== null ? formatDate($date) : 'the scheduled date';

    if ($status === 'pending') {
        return [
            'state' => 'pending',
            'can_create' => false,
            'can_modify' => false,
            'message' => 'Treatment records are unavailable until the appointment is confirmed and the scheduled appointment date arrives.',
            'date' => $date,
        ];
    }
    if ($status === 'confirmed') {
        if ($date === null) {
            return [
                'state' => 'confirmed_unknown',
                'can_create' => false,
                'can_modify' => false,
                'message' => 'Treatment records are unavailable until the scheduled appointment date arrives.',
                'date' => null,
            ];
        }
        if ($date > $today) {
            return [
                'state' => 'confirmed_future',
                'can_create' => false,
                'can_modify' => false,
                'message' => 'Treatment recording will become available on the scheduled appointment date (' . $prettyDate . ').',
                'date' => $date,
            ];
        }
        if ($date === $today) {
            return [
                'state' => 'confirmed_today',
                'can_create' => true,
                'can_modify' => true,
                'message' => '',
                'date' => $date,
            ];
        }
        return [
            'state' => 'confirmed_past',
            'can_create' => false,
            'can_modify' => false,
            'message' => 'Treatment recording is only available on the scheduled appointment date (' . $prettyDate . ').',
            'date' => $date,
        ];
    }
    if ($status === 'completed') {
        return [
            'state' => 'completed',
            'can_create' => false,
            'can_modify' => false,
            'message' => 'This appointment is completed. Existing treatment records are viewable but read-only.',
            'date' => $date,
        ];
    }
    if ($status === 'cancelled' || $status === 'no_show') {
        return [
            'state' => $status,
            'can_create' => false,
            'can_modify' => false,
            'message' => 'Treatment records are unavailable for cancelled or missed appointments.',
            'date' => $date,
        ];
    }
    return [
        'state' => 'unavailable',
        'can_create' => false,
        'can_modify' => false,
        'message' => 'Treatment records are unavailable for this appointment.',
        'date' => $date,
    ];
}

/** Validate one uploaded image and return normalized bytes + metadata. */
function treatmentReadImage(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'skip' => true];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'One image could not be uploaded. Please try again.'];
    }
    if (($file['size'] ?? 0) <= 0 || $file['size'] > TREATMENT_IMAGE_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Each image must be 5 MB or smaller.'];
    }
    $tmp = $file['tmp_name'] ?? '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Invalid image upload.'];
    }

    $info = @getimagesize($tmp);
    $allowed = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($allowed[$info[2]])) {
        return ['ok' => false, 'error' => 'Only JPEG, PNG or WebP images are allowed.'];
    }
    $mime = $allowed[$info[2]];

    // Re-encode when GD is available: strips metadata, blocks polyglot files and
    // caps the stored dimensions. Falls back to the validated original bytes.
    if (function_exists('imagecreatefromstring')) {
        $raw = file_get_contents($tmp);
        $image = @imagecreatefromstring($raw);
        if ($image === false) {
            return ['ok' => false, 'error' => 'One image could not be processed.'];
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $max = 1600;
        if ($width > $max || $height > $max) {
            $ratio = min($max / max(1, $width), $max / max(1, $height));
            $newW = max(1, (int)round($width * $ratio));
            $newH = max(1, (int)round($height * $ratio));
            $resized = imagecreatetruecolor($newW, $newH);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newW, $newH, $width, $height);
            imagedestroy($image);
            $image = $resized;
            $width = $newW;
            $height = $newH;
        }
        ob_start();
        if ($mime === 'image/png') {
            imagepng($image, null, 6);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            imagewebp($image, null, 82);
        } else {
            $mime = 'image/jpeg';
            imagejpeg($image, null, 82);
        }
        $bytes = ob_get_clean();
        imagedestroy($image);
        if (!is_string($bytes) || $bytes === '') {
            return ['ok' => false, 'error' => 'One image could not be processed.'];
        }
    } else {
        $bytes = file_get_contents($tmp);
        $width = (int)($info[0] ?? 0);
        $height = (int)($info[1] ?? 0);
    }

    if (strlen($bytes) > TREATMENT_IMAGE_MAX_BYTES) {
        return ['ok' => false, 'error' => 'Each image must be 5 MB or smaller after processing.'];
    }

    return [
        'ok' => true,
        'skip' => false,
        'data' => $bytes,
        'mime' => $mime,
        'width' => $width,
        'height' => $height,
        'size' => strlen($bytes),
        'name' => substr(preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($file['name'] ?? 'image')) ?: 'image', 0, 200),
    ];
}

/**
 * Store a treatment record (and optional images) for an appointment.
 *
 * @return array{ok:bool,error:?string,record_id:int,images:int}
 */
function createTreatmentRecord(int $appointmentId, array $input, array $files = []): array
{
    $apt = treatmentAppointment($appointmentId);
    if (!$apt) {
        return ['ok' => false, 'error' => 'Appointment not found.', 'record_id' => 0, 'images' => 0];
    }
    if (!treatmentCanWrite() || !treatmentCanAccessAppointment($apt)) {
        return ['ok' => false, 'error' => 'You are not allowed to add a record for this appointment.', 'record_id' => 0, 'images' => 0];
    }
    $window = treatmentRecordingWindow($apt);
    if (!$window['can_create']) {
        return ['ok' => false, 'error' => $window['message'] ?: 'Treatment records are unavailable for this appointment.', 'record_id' => 0, 'images' => 0];
    }

    $serviceId = (int)($input['service_id'] ?? 0);
    $details = trim((string)($input['treatment_details'] ?? ''));
    $notes = trim((string)($input['notes'] ?? ''));
    $followUp = trim((string)($input['follow_up_date'] ?? ''));

    if ($details === '') {
        return ['ok' => false, 'error' => 'Treatment details are required.', 'record_id' => 0, 'images' => 0];
    }
    if (mb_strlen($details) > 4000 || mb_strlen($notes) > 4000) {
        return ['ok' => false, 'error' => 'Treatment details and notes must be 4000 characters or fewer.', 'record_id' => 0, 'images' => 0];
    }

    $serviceName = (string)$apt['service_name'];
    if ($serviceId > 0) {
        $db = getDB();
        $stmt = $db->prepare('SELECT service_name FROM services WHERE service_id = ?');
        $stmt->bind_param('i', $serviceId);
        $stmt->execute();
        $svc = $stmt->get_result()->fetch_assoc();
        if (!$svc) {
            return ['ok' => false, 'error' => 'Please choose a valid service.', 'record_id' => 0, 'images' => 0];
        }
        $serviceName = $svc['service_name'];
    } else {
        $serviceId = (int)$apt['service_id'];
    }

    if ($followUp !== '') {
        $date = normalizeTreatmentDate($followUp);
        $today = bookingNow()->format('Y-m-d');
        $limit = bookingNow()->modify('+2 years')->format('Y-m-d');
        if ($date === null || $date < $today || $date > $limit) {
            return ['ok' => false, 'error' => 'The suggested follow-up date must be today or later.', 'record_id' => 0, 'images' => 0];
        }
        $followUp = $date;
    } else {
        $followUp = null;
    }

    // Validate images before touching the database.
    $pendingImages = [];
    foreach (['before' => 'before_images', 'after' => 'after_images'] as $kind => $field) {
        $list = $files[$field] ?? null;
        if (!$list || !isset($list['name'])) {
            continue;
        }
        $names = is_array($list['name']) ? $list['name'] : [$list['name']];
        if (count($names) > TREATMENT_IMAGE_MAX_FILES) {
            return ['ok' => false, 'error' => 'Upload at most ' . TREATMENT_IMAGE_MAX_FILES . ' images per type.', 'record_id' => 0, 'images' => 0];
        }
        foreach (array_keys($names) as $i) {
            $single = [
                'name' => $list['name'][$i] ?? '',
                'type' => $list['type'][$i] ?? '',
                'tmp_name' => $list['tmp_name'][$i] ?? '',
                'error' => $list['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $list['size'][$i] ?? 0,
            ];
            $read = treatmentReadImage($single);
            if (!empty($read['skip'])) {
                continue;
            }
            if (empty($read['ok'])) {
                return ['ok' => false, 'error' => $read['error'] ?? 'Invalid image.', 'record_id' => 0, 'images' => 0];
            }
            $read['kind'] = $kind;
            $pendingImages[] = $read;
        }
    }

    $pdo = getDB()->getPDO();
    $recordId = 0;
    try {
        $pdo->beginTransaction();
        $insert = $pdo->prepare(
            "INSERT INTO treatment_records
                (appointment_id, patient_id, dentist_id, branch_id, service_id, service_name,
                 treatment_details, notes, follow_up_date, created_by_user_id, created_by_role)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             RETURNING record_id"
        );
        $insert->execute([
            $appointmentId,
            (int)$apt['patient_id'],
            $apt['dentist_id'] ?: null,
            (int)$apt['branch_id'],
            $serviceId ?: null,
            $serviceName,
            $details,
            $notes !== '' ? $notes : null,
            $followUp,
            (int)($_SESSION['user_id'] ?? 0) ?: null,
            (string)($_SESSION['role'] ?? ''),
        ]);
        $recordId = (int)($insert->fetch(PDO::FETCH_ASSOC)['record_id'] ?? 0);

        if ($recordId > 0 && $pendingImages) {
            $img = $pdo->prepare(
                "INSERT INTO treatment_record_images
                    (record_id, image_kind, original_name, mime_type, file_size, width, height, image_data, uploaded_by_user_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($pendingImages as $image) {
                $img->bindValue(1, $recordId, PDO::PARAM_INT);
                $img->bindValue(2, $image['kind']);
                $img->bindValue(3, $image['name']);
                $img->bindValue(4, $image['mime']);
                $img->bindValue(5, (int)$image['size'], PDO::PARAM_INT);
                $img->bindValue(6, (int)$image['width'], PDO::PARAM_INT);
                $img->bindValue(7, (int)$image['height'], PDO::PARAM_INT);
                $img->bindValue(8, $image['data'], PDO::PARAM_LOB);
                $img->bindValue(9, (int)($_SESSION['user_id'] ?? 0) ?: null, PDO::PARAM_INT);
                $img->execute();
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('createTreatmentRecord failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Could not save the treatment record. Please try again.', 'record_id' => 0, 'images' => 0];
    }

    appointmentHistoryLog(
        $appointmentId,
        'treatment_added',
        'Treatment record #' . $recordId . ' (' . $serviceName . ')' . ($pendingImages ? ' with ' . count($pendingImages) . ' image(s)' : '') . '. ' . $details,
        'patient'
    );

    notifyAppointmentEvent($appointmentId, 'treatment_added', [
        'event_key' => 'treatment-' . $recordId,
        'treatment_record_id' => $recordId,
        'notify_patient' => true,
    ]);

    if ($followUp !== null) {
        notifyAppointmentEvent($appointmentId, 'follow_up', [
            'event_key' => 'followup-' . $recordId,
        ]);
    }

    return ['ok' => true, 'error' => null, 'record_id' => $recordId, 'images' => count($pendingImages)];
}

function normalizeTreatmentDate(string $date): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return ($dt && $dt->format('Y-m-d') === $date) ? $date : null;
}

/** Records visible to the current staff session, newest first. */
function treatmentRecordsForAppointment(int $appointmentId, bool $includeDeleted = false): array
{
    $db = getDB();
    $sql = "SELECT tr.*, u.full_name AS created_by_name
            FROM treatment_records tr
            LEFT JOIN users u ON u.user_id = tr.created_by_user_id
            WHERE tr.appointment_id = ?";
    if (!$includeDeleted) {
        $sql .= " AND tr.is_deleted = FALSE";
    }
    $sql .= " ORDER BY tr.created_at ASC, tr.record_id ASC";
    $stmt = $db->prepare($sql);
    $stmt->bind_param('i', $appointmentId);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
    return $rows;
}

/** Image metadata for a set of records (never the bytes). */
function treatmentImagesForRecords(array $recordIds, bool $includeDeleted = false): array
{
    $recordIds = array_values(array_filter(array_map('intval', $recordIds)));
    if (!$recordIds) {
        return [];
    }
    $db = getDB();
    $placeholders = implode(',', array_fill(0, count($recordIds), '?'));
    $sql = "SELECT image_id, record_id, image_kind, original_name, mime_type, file_size, width, height, created_at, is_deleted
            FROM treatment_record_images
            WHERE record_id IN ($placeholders)";
    if (!$includeDeleted) {
        $sql .= " AND is_deleted = FALSE";
    }
    $sql .= " ORDER BY record_id, image_kind, created_at";
    $stmt = $db->prepare($sql);
    $stmt->bind_param(str_repeat('i', count($recordIds)), ...$recordIds);
    $stmt->execute();
    $res = $stmt->get_result();
    $byRecord = [];
    while ($row = $res->fetch_assoc()) {
        $byRecord[(int)$row['record_id']][] = $row;
    }
    return $byRecord;
}

/** Pending deletion requests, optionally limited to a branch. */
function treatmentPendingDeletionRequests(?int $branchId = null): array
{
    $db = getDB();
    $sql = "SELECT * FROM (
                SELECT dr.request_id, dr.record_type, dr.record_id, dr.reason, dr.created_at,
                       u.full_name AS requested_by_name, u.role AS requested_by_role,
                       COALESCE(tr.patient_id, tri_tr.patient_id) AS patient_id,
                       COALESCE(tr.branch_id, tri_tr.branch_id) AS branch_id,
                       COALESCE(tr.appointment_id, tri_tr.appointment_id) AS appointment_id,
                       COALESCE(tr.service_name, tri_tr.service_name) AS service_name
                FROM deletion_requests dr
                JOIN users u ON u.user_id = dr.requested_by_user_id
                LEFT JOIN treatment_records tr
                       ON dr.record_type = 'treatment_record' AND tr.record_id = dr.record_id
                LEFT JOIN treatment_record_images tri
                       ON dr.record_type = 'treatment_image' AND tri.image_id = dr.record_id
                LEFT JOIN treatment_records tri_tr ON tri_tr.record_id = tri.record_id
                WHERE dr.status = 'pending'
            ) pending";
    $params = [];
    if ($branchId !== null) {
        $sql .= " WHERE branch_id = ?";
        $params[] = $branchId;
    }
    $sql .= " ORDER BY created_at ASC";
    try {
        $stmt = $db->prepare($sql);
        if ($params) {
            $stmt->bind_param('i', $params[0]);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    } catch (Throwable $e) {
        error_log('treatmentPendingDeletionRequests failed: ' . $e->getMessage());
        return [];
    }
}
