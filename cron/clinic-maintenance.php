<?php
/**
 * Denthub Dental Clinic - Clinic booking window maintenance
 *
 * Initializes/repairs the bookable window: active time_slots (10:00-18:00,
 * 30-minute starts, last start 17:30), clinic_operating_hours per branch and
 * the weekly dentist_schedules template rows.
 *
 * These are the write statements that used to run on every calendar and
 * slot-fetching request (see ensureClinicBookingWindow() in
 * includes/functions.php). They now run only here, so read-only pages perform
 * no writes.
 *
 * Run it:
 *   - CLI:  php cron/clinic-maintenance.php
 *   - HTTP: https://your-app.onrender.com/cron/clinic-maintenance.php?key=YOUR_MAINTENANCE_KEY
 *     (Render Cron Job or an external cron, e.g. once a day)
 *
 * The HTTP form requires the CLINIC_MAINTENANCE_KEY environment variable to be
 * set and to match the "key" query parameter.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';

$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    header('Content-Type: application/json');

    $key = $_GET['key'] ?? '';
    $expectedKey = getenv('CLINIC_MAINTENANCE_KEY') ?: '';

    if (empty($expectedKey) || !hash_equals($expectedKey, (string)$key)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
}

try {
    ensureClinicBookingWindow();

    $db = getDB();
    $slots = $db->query("SELECT COUNT(*) AS c FROM time_slots WHERE is_active = TRUE")->fetch_assoc();
    $hours = $db->query("SELECT COUNT(*) AS c FROM clinic_operating_hours")->fetch_assoc();
    $schedules = $db->query("SELECT COUNT(*) AS c FROM dentist_schedules WHERE is_available = TRUE")->fetch_assoc();

    $result = [
        'success' => true,
        'message' => 'Clinic booking window synchronized',
        'active_time_slots' => (int)($slots['c'] ?? 0),
        'branches_with_hours' => (int)($hours['c'] ?? 0),
        'active_dentist_schedules' => (int)($schedules['c'] ?? 0),
    ];

    if ($isCli) {
        foreach ($result as $name => $value) {
            echo $name . ': ' . (is_bool($value) ? ($value ? 'true' : 'false') : $value) . PHP_EOL;
        }
    } else {
        echo json_encode($result);
    }
} catch (Throwable $e) {
    error_log('clinic-maintenance error: ' . $e->getMessage());
    if ($isCli) {
        echo 'Error: ' . $e->getMessage() . PHP_EOL;
        exit(1);
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Maintenance failed']);
}
