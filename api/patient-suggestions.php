<?php
/**
 * Denthub Dental Clinic - Patient search suggestions.
 *
 * Role-scoped autocomplete for the Patients search fields:
 *  - Admin / staff : all patients
 *  - Receptionist  : patients with an appointment at their assigned branch
 *  - Dentist       : patients with an appointment assigned to this dentist
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not signed in.', 'suggestions' => []]);
    exit;
}

$role = (string)($_SESSION['role'] ?? '');
if (!in_array($role, ['admin', 'staff', 'receptionist', 'dentist'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Not allowed.', 'suggestions' => []]);
    exit;
}

$q = trim((string)($_GET['q'] ?? ''));
if ($q === '' || mb_strlen($q) > 100) {
    echo json_encode(['success' => true, 'suggestions' => []]);
    exit;
}

$db = getDB();
$like = '%' . $q . '%';
$searchSql = "(p.first_name ILIKE ? OR p.last_name ILIKE ? OR (p.first_name || ' ' || p.last_name) ILIKE ? OR (p.last_name || ', ' || p.first_name) ILIKE ? OR p.patient_number ILIKE ? OR p.phone ILIKE ?)";

$sql = '';
$params = [];
$types = '';

if ($role === 'admin' || $role === 'staff') {
    $sql = "SELECT DISTINCT p.patient_id, p.patient_number, p.first_name, p.last_name
            FROM patients p
            WHERE $searchSql
            ORDER BY p.last_name ASC, p.first_name ASC
            LIMIT 8";
    $params = [$like, $like, $like, $like, $like, $like];
    $types = 'ssssss';
} elseif ($role === 'receptionist') {
    $branchId = (int)($_SESSION['branch_id'] ?? 0);
    if ($branchId <= 0) {
        echo json_encode(['success' => true, 'suggestions' => []]);
        exit;
    }
    $sql = "SELECT DISTINCT p.patient_id, p.patient_number, p.first_name, p.last_name
            FROM patients p
            JOIN appointments a ON a.patient_id = p.patient_id
            WHERE a.branch_id = ? AND $searchSql
            ORDER BY p.last_name ASC, p.first_name ASC
            LIMIT 8";
    $params = array_merge([$branchId], [$like, $like, $like, $like, $like, $like]);
    $types = 'issssss';
} elseif ($role === 'dentist') {
    $stmt = $db->prepare('SELECT dentist_id FROM dentists WHERE user_id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $dentist = $stmt->get_result()->fetch_assoc();
    $dentistId = (int)($dentist['dentist_id'] ?? 0);
    if ($dentistId <= 0) {
        echo json_encode(['success' => true, 'suggestions' => []]);
        exit;
    }
    $sql = "SELECT DISTINCT p.patient_id, p.patient_number, p.first_name, p.last_name
            FROM patients p
            JOIN appointments a ON a.patient_id = p.patient_id
            WHERE a.dentist_id = ? AND $searchSql
            ORDER BY p.last_name ASC, p.first_name ASC
            LIMIT 8";
    $params = array_merge([$dentistId], [$like, $like, $like, $like, $like, $like]);
    $types = 'issssss';
}

$suggestions = [];
try {
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $suggestions[] = [
            'id' => (int)$row['patient_id'],
            'patient_number' => (string)$row['patient_number'],
            'name' => (string)($row['last_name'] . ', ' . $row['first_name']),
        ];
    }
} catch (Throwable $e) {
    error_log('patient-suggestions failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not load suggestions.', 'suggestions' => []]);
    exit;
}

echo json_encode(['success' => true, 'suggestions' => $suggestions], JSON_UNESCAPED_UNICODE);
