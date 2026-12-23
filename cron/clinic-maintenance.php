<?php
/**
 * Denthub Dental Clinic - Clinic booking window maintenance
 *
 * Initializes/repairs the bookable window: active time_slots (10:00-18:00,
 * 30-minute starts, last start 17:30), clinic_operating_hours per branch and
 * the weekly dentist_schedules template rows.
 *
 * Also runs the automatic No Show job for confirmed appointments past their
 * branch's closing time plus one hour, and the 1-day/1-hour reminders.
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
require_once __DIR__ . '/../includes/notifications.php';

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

    // Appointment reminders (1 day / 1 hour). Deduplicated in the database, so
    // running this job every few minutes never creates duplicate reminders.
    $reminders = ['reminder_24h' => 0, 'reminder_1h' => 0, 'emails_sent' => 0];
    try {
        $reminders = generateAppointmentReminders();
    } catch (Throwable $reminderError) {
        error_log('clinic-maintenance reminders: ' . $reminderError->getMessage());
    }

    // Automatic No Show for confirmed appointments that were never updated.
    // Safe to run repeatedly: updateAppointmentStatus() only transitions rows
    // that are still confirmed, and notifications use a stable dedupe key.
    $noShow = ['marked' => 0];
    try {
        $noShow = autoMarkConfirmedNoShow();
    } catch (Throwable $noShowError) {
        error_log('clinic-maintenance no-show: ' . $noShowError->getMessage());
    }

    $result = [
        'success' => true,
        'message' => 'Clinic booking window synchronized',
        'active_time_slots' => (int)($slots['c'] ?? 0),
        'branches_with_hours' => (int)($hours['c'] ?? 0),
        'active_dentist_schedules' => (int)($schedules['c'] ?? 0),
        'no_show_marked' => (int)($noShow['marked'] ?? 0),
        'reminders_24h' => (int)$reminders['reminder_24h'],
        'reminders_1h' => (int)$reminders['reminder_1h'],
        'reminder_emails_sent' => (int)$reminders['emails_sent'],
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
