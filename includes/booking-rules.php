<?php
/**
 * Denthub Dental Clinic - Booking rules
 *
 * One implementation of the booking window shared by patient booking,
 * admin creation, rescheduling and availability listing:
 *  - Asia/Manila server time, never a browser-supplied clock
 *  - same-day booking allowed only at least 3 hours ahead
 *  - clinic hours, blocked dates, dentist branch and dentist schedule
 *  - atomic insert/reschedule protected by a transaction + advisory lock
 *    and by the appointments_no_dentist_overlap exclusion constraint
 */

require_once __DIR__ . '/database.php';

if (!defined('BOOKING_LEAD_MINUTES')) {
    define('BOOKING_LEAD_MINUTES', 180);
}

/** Current time in the clinic timezone. */
function bookingNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila'));
}

/** Normalize "H:i" / "H:i:s" to "H:i:s". Returns null for an invalid value. */
function normalizeBookingTime($time): ?string
{
    if (!is_string($time) || trim($time) === '') {
        return null;
    }
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', trim($time), $m)) {
        return null;
    }
    return sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
}

/** Normalize a date; returns null when invalid or impossible (e.g. 2026-02-30). */
function normalizeBookingDate($date): ?string
{
    if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return null;
    }
    return $date;
}

/**
 * Earliest bookable appointment moment: now + 3 hours, rounded up to the next
 * whole minute. A slot exactly 3 hours ahead is allowed.
 */
function bookingEarliestMoment(): DateTimeImmutable
{
    // Round down to the minute: a slot at the exact 3-hour mark is allowed even
    // though the server clock carries seconds.
    $earliest = bookingNow()->modify('+' . BOOKING_LEAD_MINUTES . ' minutes');
    return $earliest->setTime((int)$earliest->format('H'), (int)$earliest->format('i'), 0);
}

/**
 * Validate the 3-hour lead rule for a date/time.
 * Returns null when the slot is eligible, otherwise a human-readable message.
 */
function bookingLeadTimeError(string $date, string $time): ?string
{
    $appointment = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $date . ' ' . $time,
        new DateTimeZone(defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila')
    );
    if (!$appointment) {
        return 'Invalid appointment date or time.';
    }
    if ($appointment < bookingEarliestMoment()) {
        return 'Appointments must be booked at least 3 hours ahead of the current Philippine time.';
    }
    return null;
}

/** True when a slot is inside the clinic's bookable window. */
function bookingIsClinicSlot(string $date, string $time, int $branchId): bool
{
    [$open, $close] = getClinicOperatingHours($branchId);
    return $time >= $open && $time < $close;
}

/**
 * Full synchronous validation for a new appointment.
 *
 * @param array $input date, time, branch_id, dentist_id, service_id
 * @return array{ok:bool,error:?string,date:?string,time:?string,service:?array}
 */
function validateBookingRequest(array $input): array
{
    $db = getDB();
    $date = normalizeBookingDate($input['date'] ?? '');
    $time = normalizeBookingTime($input['time'] ?? '');
    $branchId = (int)($input['branch_id'] ?? 0);
    $dentistId = !empty($input['dentist_id']) ? (int)$input['dentist_id'] : null;
    $serviceId = (int)($input['service_id'] ?? 0);

    if ($date === null || $time === null) {
        return ['ok' => false, 'error' => 'Please choose a valid appointment date and time.', 'date' => $date, 'time' => $time, 'service' => null];
    }
    if ($branchId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a branch.', 'date' => $date, 'time' => $time, 'service' => null];
    }
    if ($serviceId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a service.', 'date' => $date, 'time' => $time, 'service' => null];
    }

    $stmt = $db->prepare('SELECT service_id, service_name, duration_minutes, is_active FROM services WHERE service_id = ?');
    $stmt->bind_param('i', $serviceId);
    $stmt->execute();
    $service = $stmt->get_result()->fetch_assoc();
    if (!$service || empty($service['is_active'])) {
        return ['ok' => false, 'error' => 'That service is not available.', 'date' => $date, 'time' => $time, 'service' => null];
    }

    if ($error = bookingLeadTimeError($date, $time)) {
        return ['ok' => false, 'error' => $error, 'date' => $date, 'time' => $time, 'service' => $service];
    }
    if (!bookingIsClinicSlot($date, $time, $branchId)) {
        return ['ok' => false, 'error' => 'That time is outside the clinic\'s operating hours.', 'date' => $date, 'time' => $time, 'service' => $service];
    }
    if (isDateBlocked($date, $branchId)) {
        return ['ok' => false, 'error' => 'The clinic is closed on the selected date.', 'date' => $date, 'time' => $time, 'service' => $service];
    }

    if ($dentistId !== null) {
        if (!dentistIsAssignedToBranch($dentistId, $branchId)) {
            return ['ok' => false, 'error' => 'That dentist is not assigned to the selected branch.', 'date' => $date, 'time' => $time, 'service' => $service];
        }
        [$start, $end] = getDoctorWorkingWindow($date, $dentistId, $branchId);
        if ($start === null || $end === null) {
            return ['ok' => false, 'error' => 'That dentist is not available on the selected date.', 'date' => $date, 'time' => $time, 'service' => $service];
        }
        if ($time < $start || $time >= $end) {
            return ['ok' => false, 'error' => 'That time is outside the dentist\'s working hours.', 'date' => $date, 'time' => $time, 'service' => $service];
        }
    }

    return ['ok' => true, 'error' => null, 'date' => $date, 'time' => $time, 'service' => $service];
}

/**
 * Next appointment number, read with a plain PDO statement.
 *
 * Deliberately not generateAppointmentNumber(): that helper goes through the
 * MySQLi compatibility layer, which swallows query errors and returns an
 * empty result. Inside an open transaction a swallowed failure leaves the
 * transaction aborted, so the INSERT that follows fails with 25P02 and the
 * patient only ever sees a generic message.
 */
function nextAppointmentNumber(PDO $pdo): string
{
    $row = $pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(appointment_number FROM 4) AS INTEGER)), 0) + 1 AS next_num FROM appointments"
    )->fetch(PDO::FETCH_ASSOC);

    return 'APT' . str_pad((string)(int)($row['next_num'] ?? 1), 6, '0', STR_PAD_LEFT);
}

/**
 * Create an appointment atomically.
 *
 * @param array $data patient_id, service_id, branch_id, dentist_id, date, time,
 *                    reason, created_by_user_id (nullable), status
 * @return array{ok:bool,appointment_id:int,error:?string,appointment_number:?string,duplicate:bool}
 */
function createAppointmentAtomic(array $data): array
{
    $db = getDB();
    $check = validateBookingRequest($data);
    if (!$check['ok']) {
        return ['ok' => false, 'appointment_id' => 0, 'error' => $check['error'], 'appointment_number' => null, 'duplicate' => false];
    }

    $date = $check['date'];
    $time = $check['time'];
    $branchId = (int)$data['branch_id'];
    $dentistId = !empty($data['dentist_id']) ? (int)$data['dentist_id'] : null;
    $serviceId = (int)$data['service_id'];
    $patientId = (int)$data['patient_id'];
    $reason = (string)($data['reason'] ?? '');
    $status = in_array(($data['status'] ?? 'pending'), ['pending', 'confirmed'], true) ? $data['status'] : 'pending';
    $createdBy = !empty($data['created_by_user_id']) ? (int)$data['created_by_user_id'] : null;
    $duration = max(5, (int)($check['service']['duration_minutes'] ?? 30));

    $pdo = $db->getPDO();
    $appointmentId = 0;
    $number = null;
    $stage = 'begin_transaction';

    try {
        $pdo->beginTransaction();
        $stage = 'advisory_lock';
        // Serialize requests for the same dentist/day. A null dentist locks on
        // the branch/day so "any dentist" bookings cannot collide either.
        $lockKey = $dentistId !== null
            ? 'denthub:appt:dentist:' . $dentistId . ':' . $date
            : 'denthub:appt:branch:' . $branchId . ':' . $date;
        $lockStmt = $pdo->prepare('SELECT pg_advisory_xact_lock(hashtext(?))');
        $lockStmt->execute([$lockKey]);

        $stage = 'overlap_check';
        if ($dentistId !== null) {
            $overlap = $pdo->prepare(
                "SELECT 1 FROM appointments
                 WHERE dentist_id = ?
                   AND status IN ('pending','confirmed')
                   AND tsrange(appointment_date + appointment_time,
                               appointment_date + appointment_time + make_interval(mins => COALESCE(duration_minutes, 30)),
                               '[)')
                       && tsrange(?::date + ?::time,
                                  ?::date + ?::time + make_interval(mins => ?),
                                  '[)')
                 LIMIT 1"
            );
            $overlap->execute([$dentistId, $date, $time, $date, $time, $duration]);
        } else {
            $overlap = $pdo->prepare(
                "SELECT 1 FROM appointments
                 WHERE branch_id = ?
                   AND appointment_date = ?
                   AND appointment_time = ?
                   AND dentist_id IS NULL
                   AND status IN ('pending','confirmed')
                 LIMIT 1"
            );
            $overlap->execute([$branchId, $date, $time]);
        }
        if ($overlap->fetchColumn()) {
            $pdo->rollBack();
            return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please choose another time.', 'appointment_number' => null, 'duplicate' => true];
        }
        $stage = 'appointment_number';
        $number = nextAppointmentNumber($pdo);
        $stage = 'appointment_insert';
        $insert = $pdo->prepare(
            "INSERT INTO appointments
                (appointment_number, patient_id, dentist_id, service_id, branch_id,
                 appointment_date, appointment_time, reason_for_visit, status,
                 created_by, duration_minutes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             RETURNING appointment_id, appointment_number"
        );
        $insert->execute([$number, $patientId, $dentistId, $serviceId, $branchId, $date, $time, $reason, $status, $createdBy, $duration]);
        $row = $insert->fetch(PDO::FETCH_ASSOC);
        $appointmentId = (int)($row['appointment_id'] ?? 0);
        $number = $row['appointment_number'] ?? $number;

        $stage = 'commit';
        $pdo->commit();
        } catch (Throwable $e) {
            // Capture the original exception before attempting rollback.
            $state = $e instanceof PDOException
                ? (string)($e->errorInfo[0] ?? $e->getCode())
                : (string)$e->getCode();

            $detail = $e instanceof PDOException
                ? (string)($e->errorInfo[2] ?? $e->getMessage())
                : $e->getMessage();

            if ($pdo->inTransaction()) {
                try {
                    $pdo->rollBack();
                } catch (Throwable $rollbackError) {
                    error_log(
                        'createAppointmentAtomic rollback failed: ' .
                        $rollbackError->getMessage()
                    );
                }
            }

        // 23P01 = exclusion constraint (absolute-timestamp overlap guard),
        // 23505 = unique index. A 23505 on appointment_number is not a slot
        // conflict, so the constraint detail decides the message.
        $isSlotConflict = $state === '23P01'
            || ($state === '23505' && stripos($detail, 'appointment_number') === false);

        if ($isSlotConflict) {
            error_log(sprintf('createAppointmentAtomic conflict: sqlstate=%s detail=%s', $state, $detail));
            return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please choose another time.', 'appointment_number' => null, 'duplicate' => true];
        }

        // Everything else is a real failure: keep the full detail (SQLSTATE,
        // driver message and the booking context) in the server log, and give
        // the patient a safe message that matches what they can do about it.
        error_log(sprintf(
            'createAppointmentAtomic failed: stage=%s sqlstate=%s detail=%s patient=%d dentist=%s service=%d branch=%d date=%s time=%s duration=%d message=%s',
            $stage,
            $state !== '' ? $state : 'n/a',
            $detail,
            $patientId,
            $dentistId === null ? 'none' : (string)$dentistId,
            $serviceId,
            $branchId,
            (string)$date,
            (string)$time,
            $duration,
            $e->getMessage()
        ));

        $patientMessage = 'We could not complete the appointment. Please try again or call the clinic.';
        if ($state === '23503') {
            // Foreign key: a selected patient, dentist, service or branch is gone.
            $patientMessage = 'Some of the selected details are no longer available. Please choose the branch, service and dentist again.';
        } elseif ($state === '23514') {
            $patientMessage = 'That appointment could not be accepted. Please choose another date or time.';
        } elseif (in_array($state, ['25P02', '42501', '42P01', '42703', '08000', '08001', '08003', '08006', '08007', '57P01', '57P02', '57P03'], true)) {
            // Aborted transaction, privileged/missing object, or a dropped
            // connection: nothing the patient can fix by editing the form.
            $patientMessage = 'The online booking service is temporarily unavailable. Please try again shortly or call the clinic.';
        }

        return ['ok' => false, 'appointment_id' => 0, 'error' => $patientMessage, 'appointment_number' => null, 'duplicate' => false];
    }

    return ['ok' => $appointmentId > 0, 'appointment_id' => $appointmentId, 'error' => null, 'appointment_number' => $number, 'duplicate' => false];
}
