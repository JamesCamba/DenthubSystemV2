<?php
/**
 * Authenticated treatment image stream. Images are never on a public path.
 * Auth: admin any, dentist/receptionist own branch, patient own record.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$imageId = (int)($_GET['id'] ?? 0);
if ($imageId <= 0) {
    http_response_code(400);
    exit('Invalid image');
}

if (!isLoggedIn() && !isPatientLoggedIn()) {
    http_response_code(401);
    exit('Authentication required');
}

try {
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT tri.image_id, tri.mime_type, tri.file_size, tri.image_data, tri.is_deleted,
                tr.patient_id, tr.branch_id, tr.dentist_id
         FROM treatment_record_images tri
         JOIN treatment_records tr ON tr.record_id = tri.record_id
         WHERE tri.image_id = ?"
    );
    $stmt->bind_param('i', $imageId);
    $stmt->execute();
    $image = $stmt->get_result()->fetch_assoc();
} catch (Throwable $e) {
    error_log('treatment-image lookup failed: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load image');
}

if (!$image || dbBool($image['is_deleted'])) {
    http_response_code(404);
    exit('Image not found');
}

$allowed = false;
if (isPatientLoggedIn()) {
    $allowed = (int)$image['patient_id'] === (int)$_SESSION['patient_id'];
} elseif (isLoggedIn()) {
    $role = (string)$_SESSION['role'];
    if ($role === 'admin' || $role === 'staff') {
        $allowed = true;
    } elseif ($role === 'dentist') {
        $allowed = (int)$image['branch_id'] === (int)($_SESSION['branch_id'] ?? 0);
    } elseif ($role === 'receptionist') {
        $allowed = (int)$image['branch_id'] === (int)($_SESSION['branch_id'] ?? 0);
    }
}

if (!$allowed) {
    http_response_code(403);
    exit('Not authorized');
}

$mime = in_array($image['mime_type'], ['image/jpeg', 'image/png', 'image/webp'], true) ? $image['mime_type'] : 'application/octet-stream';
$data = $image['image_data'];
if (is_resource($data)) {
    $data = stream_get_contents($data);
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen((string)$data));
header('Content-Disposition: inline; filename="treatment-image-' . $imageId . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300, no-transform');
echo $data;
