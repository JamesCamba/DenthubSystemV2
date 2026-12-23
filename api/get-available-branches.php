<?php
/**
 * API: Get branches that have any available slots for a given date.
 * Uses duration-aware conflict checks and the exact 1-hour rule for today.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/booking-rules.php';

header('Content-Type: application/json');

$date = $_GET['date'] ?? '';

if (empty($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['success' => false, 'message' => 'Invalid or missing date']);
    exit;
}

try {
    $db = getDB();

    $now = bookingNow();
    $today = $now->format('Y-m-d');
    $cutoffTime = bookingEarliestMoment($now)->format('H:i:s');

    $sql = "
        WITH day AS (
            SELECT ?::date AS d
        ),
        active_branches AS (
            SELECT b.branch_id, b.branch_name, b.address
            FROM branches b
            WHERE b.is_active = TRUE
        ),
        windows AS (
            SELECT
                dent.branch_id,
                dent.dentist_id,
                GREATEST(
                    TIME '10:00:00',
                    COALESCE(coh.open_time, TIME '10:00:00'),
                    COALESCE(ms.start_time, ds.start_time, TIME '10:00:00')
                ) AS start_time,
                LEAST(
                    TIME '18:00:00',
                    COALESCE(coh.close_time, TIME '18:00:00'),
                    COALESCE(ms.end_time, ds.end_time, TIME '18:00:00')
                ) AS end_time
            FROM dentists dent
            JOIN users u
              ON u.user_id = dent.user_id
            JOIN day ON TRUE
            LEFT JOIN clinic_operating_hours coh
              ON coh.branch_id = dent.branch_id
            LEFT JOIN doctor_monthly_schedules ms
              ON ms.doctor_id = dent.dentist_id
             AND ms.schedule_date = day.d
             AND ms.branch_id = dent.branch_id
            LEFT JOIN dentist_schedules ds
              ON ds.dentist_id = dent.dentist_id
             AND ds.day_of_week = EXTRACT(DOW FROM day.d)
             AND ds.is_available = TRUE
            WHERE dent.is_active = TRUE
              AND u.is_active = TRUE
              AND day.d >= ?::date
        ),
        available AS (
            SELECT
                w.branch_id,
                COUNT(*) AS slots_count
            FROM windows w
            JOIN time_slots ts
              ON ts.is_active = TRUE
             AND ts.slot_time >= w.start_time
             AND ts.slot_time <  w.end_time
            WHERE w.start_time < w.end_time
              AND ((SELECT d FROM day) > ?::date OR ts.slot_time >= ?::time)
              AND NOT EXISTS (
                    SELECT 1
                    FROM blocked_dates bd2
                    WHERE bd2.block_date = (SELECT d FROM day)
                      AND bd2.branch_id = w.branch_id
                      AND bd2.is_active = TRUE
                )
              AND NOT EXISTS (
                    SELECT 1
                    FROM appointments a
                    WHERE a.status IN ('pending', 'confirmed')
                      AND a.dentist_id = w.dentist_id
                      AND tsrange(
                            a.appointment_date + a.appointment_time,
                            a.appointment_date + a.appointment_time
                                + make_interval(mins => GREATEST(COALESCE(a.duration_minutes, 30), 1)),
                            '[)')
                          && tsrange(
                            (SELECT d FROM day) + ts.slot_time,
                            (SELECT d FROM day) + ts.slot_time + make_interval(mins => 30),
                            '[)')
                )
            GROUP BY w.branch_id
        )
        SELECT
            ab.branch_id,
            ab.branch_name,
            ab.address,
            COALESCE(av.slots_count, 0) AS slots_count
        FROM active_branches ab
        LEFT JOIN available av ON av.branch_id = ab.branch_id
        ORDER BY ab.branch_name;
    ";

    $stmt = $db->prepare($sql);
    $stmt->bind_param("ssss", $date, $today, $today, $cutoffTime);
    $stmt->execute();
    $res = $stmt->get_result();

    $branches = [];
    while ($row = $res->fetch_assoc()) {
        $branches[] = [
            'branch_id' => (int)$row['branch_id'],
            'branch_name' => $row['branch_name'],
            'address' => $row['address'],
            'slots' => (int)$row['slots_count'],
            'has_slots' => ((int)$row['slots_count'] > 0),
        ];
    }

    echo json_encode([
        'success' => true,
        'date' => $date,
        'branches' => $branches,
    ]);
} catch (Throwable $e) {
    error_log('get-available-branches error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
