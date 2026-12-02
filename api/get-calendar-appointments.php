<?php
/**
 * API: Detailed appointments for a date range (Admin and Dentist calendars only).
 * Params: branch_id, start=YYYY-MM-DD, end=YYYY-MM-DD, optional dentist_id (admin)
 *
 * Role scoping is derived from the session, not only from the request:
 * - dentists always receive only their own appointments;
 * - admin/staff receive the selected branch (optionally filtered by dentist).
 * Patient accounts are rejected: they must never receive appointment details.
 *
 * One joined query per request (no N+1), plus one query for blocked dates.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

// Read-only endpoint: release the session lock immediately.
session_write_close();

$branch_id = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : 0;
$start = $_GET['start'] ?? '';
$end = $_GET['end'] ?? '';
$dentist_filter = isset($_GET['dentist_id']) ? (int)$_GET['dentist_id'] : 0;

if ($branch_id <= 0 || $start === '' || $end === '') {
    echo json_encode(['success' => false, 'message' => 'branch_id, start and end are required']);
    exit;
}

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
    echo json_encode(['success' => false, 'message' => 'Invalid date format']);
    exit;
}

if ($start > $end) {
    echo json_encode(['success' => false, 'message' => 'start must be on or before end']);
    exit;
}

// A single week is the normal request; cap the range so one call stays cheap.
$range_days = (int)((strtotime($end) - strtotime($start)) / 86400) + 1;
if ($range_days < 1 || $range_days > 31) {
    echo json_encode(['success' => false, 'message' => 'Date range must be between 1 and 31 days']);
    exit;
}

try {
    if (!isLoggedIn()) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Authentication required']);
        exit;
    }

    $session_role = $_SESSION['role'] ?? '';
    if ($session_role === 'dentist') {
        $role = 'dentist';
    } elseif ($session_role === 'admin' || $session_role === 'staff') {
        $role = 'admin';
    } elseif ($session_role === 'receptionist') {
        // Receptionists only ever see their own branch.
        $role = 'admin';
        $branch_id = (int)($_SESSION['branch_id'] ?? 0);
    } else {
        // Patient sessions must not reach appointment details.
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Not authorized']);
        exit;
    }

    $db = getDB();

    $dentist_id = null;
    if ($role === 'dentist') {
        $stmt = $db->prepare("SELECT d.dentist_id FROM dentists d WHERE d.user_id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $dent = $stmt->get_result()->fetch_assoc();
        if (!$dent) {
            echo json_encode(['success' => false, 'message' => 'Dentist not found']);
            exit;
        }
        $dentist_id = (int)$dent['dentist_id'];
    }

    $sql = "
        SELECT
            a.appointment_id,
            a.appointment_number,
            a.appointment_date,
            a.appointment_time,
            a.status,
            a.reason_for_visit,
            a.notes,
            p.patient_number,
            p.first_name,
            p.last_name,
            p.phone,
            p.email,
            s.service_name,
            s.duration_minutes,
            b.branch_name,
            u.full_name AS dentist_name
        FROM appointments a
        JOIN patients p ON p.patient_id = a.patient_id
        JOIN services s ON s.service_id = a.service_id
        LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
        LEFT JOIN users u ON u.user_id = d.user_id
        LEFT JOIN branches b ON b.branch_id = a.branch_id
        WHERE a.appointment_date BETWEEN ? AND ?
          AND a.branch_id = ?
    ";

    $params = [$start, $end, $branch_id];
    $types  = "ssi";

    if ($role === 'dentist') {
        $sql .= " AND a.dentist_id = ? ";
        $params[] = $dentist_id;
        $types   .= "i";
    } elseif ($dentist_filter > 0) {
        $sql .= " AND a.dentist_id = ? ";
        $params[] = $dentist_filter;
        $types   .= "i";
    }

    $sql .= " ORDER BY a.appointment_date, a.appointment_time, a.appointment_id ";

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    // Clinic close time is resolved once per request and clamped like the
    // availability queries (default close 6:00 PM).
    [$open_time, $close_time] = getClinicOperatingHours($branch_id);
    $close_parts = explode(':', $close_time);
    $close_minutes = min(((int)$close_parts[0]) * 60 + (int)($close_parts[1] ?? 0), 18 * 60);

    $appointments = [];
    while ($row = $res->fetch_assoc()) {
        $time_parts = explode(':', $row['appointment_time']);
        $start_minutes = ((int)$time_parts[0]) * 60 + (int)($time_parts[1] ?? 0);

        $duration = (int)($row['duration_minutes'] ?? 30);
        if ($duration < 30) {
            $duration = 30;
        } elseif ($duration > 240) {
            $duration = 240;
        }

        $end_minutes = min($start_minutes + $duration, $close_minutes);
        if ($end_minutes <= $start_minutes) {
            $end_minutes = min($start_minutes + 30, 24 * 60);
        }

        $end_time = sprintf('%02d:%02d:00', intdiv($end_minutes, 60), $end_minutes % 60);

        $status = $row['status'];
        $patient_name = trim($row['first_name'] . ' ' . $row['last_name']);

        $appointments[] = [
            'appointment_id' => (int)$row['appointment_id'],
            'appointment_number' => $row['appointment_number'],
            'appointment_date' => $row['appointment_date'],
            'start_time' => $row['appointment_time'],
            'end_time' => $end_time,
            'start_display' => formatTime($row['appointment_time']),
            'end_display' => formatTime($end_time),
            'date_display' => formatDate($row['appointment_date']),
            'status' => $status,
            'status_label' => ucwords(str_replace('_', ' ', $status)),
            'patient_name' => $patient_name,
            'patient_number' => $row['patient_number'],
            'phone' => $row['phone'],
            'email' => $row['email'],
            'service_name' => $row['service_name'],
            'duration_minutes' => $duration,
            'dentist_name' => $row['dentist_name'] ?? '',
            'branch_name' => $row['branch_name'] ?? '',
            'reason_for_visit' => $row['reason_for_visit'] ?? '',
            'notes' => $row['notes'] ?? '',
        ];
    }

    // Blocked dates for the same week (one extra query, no per-day queries).
    $closures = [];
    $stmt = $db->prepare("
        SELECT block_date, reason
        FROM blocked_dates
        WHERE branch_id = ?
          AND is_active = TRUE
          AND block_date BETWEEN ?::date AND ?::date
    ");
    $stmt->bind_param("iss", $branch_id, $start, $end);
    $stmt->execute();
    $blocked = $stmt->get_result();
    while ($row = $blocked->fetch_assoc()) {
        $closures[$row['block_date']] = $row['reason'] ?? 'Clinic closed';
    }

    echo json_encode([
        'success' => true,
        'role' => $role,
        'branch_id' => $branch_id,
        'start' => $start,
        'end' => $end,
        'appointments' => $appointments,
        'closures' => $closures,
    ]);
} catch (Throwable $e) {
    error_log('get-calendar-appointments error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
