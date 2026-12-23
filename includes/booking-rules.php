<?php
/**
 * Denthub Dental Clinic - Booking rules
 *
 * One implementation of the booking window shared by patient booking,
 * admin creation, rescheduling, dentist assignment and availability listing:
 *  - Asia/Manila server time, never a browser-supplied clock
 *  - same-day booking allowed only at least 1 hour ahead
 *  - clinic hours, blocked dates, dentist branch, service qualification and schedule
 *  - a specific dentist is always required for an active appointment
 *  - atomic insert/reschedule protected by a transaction + advisory lock,
 *    the appointments_no_dentist_overlap exclusion constraint and the
 *    active-appointment-requires-dentist check constraint
 */

require_once __DIR__ . '/database.php';

if (!defined('BOOKING_LEAD_MINUTES')) {
    define('BOOKING_LEAD_MINUTES', 60);
}

/** Current time in the clinic timezone. */
function bookingNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila'));
}

/** Read a PostgreSQL boolean value coming through the compatibility layer. */
function bookingDbTrue($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if ($value === null) {
        return false;
    }
    return in_array(strtolower((string)$value), ['1', 't', 'true', 'y', 'yes', 'on'], true);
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
 * Stored appointment duration for a service. This is the same calculation
 * createAppointmentAtomic() stores in appointments.duration_minutes.
 */
function bookingDurationForService($serviceDuration): int
{
    return max(5, (int)($serviceDuration ?? 30));
}

/**
 * Earliest bookable appointment moment: the actual current time plus the
 * configured lead time. Seconds are kept exactly as they are; nothing is
 * rounded down or truncated.
 *
 * An optional $now lets callers and tests supply a fixed clock; when omitted
 * the real Asia/Manila time is used.
 */
function bookingEarliestMoment(?DateTimeImmutable $now = null): DateTimeImmutable
{
    $base = $now ?? bookingNow();
    return $base->modify('+' . BOOKING_LEAD_MINUTES . ' minutes');
}

/**
 * Validate the 1-hour lead rule for a date/time.
 * Returns null when the slot is eligible, otherwise a human-readable message.
 *
 * The appointment's full date and time (including seconds) is compared with
 * the actual current time plus BOOKING_LEAD_MINUTES. A slot exactly 60 minutes
 * ahead is allowed; 59 minutes 59 seconds ahead is rejected.
 */
function bookingLeadTimeError(string $date, string $time, ?DateTimeImmutable $now = null): ?string
{
    $appointment = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i:s',
        $date . ' ' . $time,
        new DateTimeZone(defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila')
    );
    if (!$appointment) {
        return 'Invalid appointment date or time.';
    }
    if ($appointment < bookingEarliestMoment($now)) {
        return 'Appointments must be booked at least 1 hour ahead of the current Philippine time.';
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
    $dentistId = !empty($input['dentist_id']) ? (int)$input['dentist_id'] : 0;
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
    if ($dentistId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a dentist.', 'date' => $date, 'time' => $time, 'service' => null];
    }

    $stmt = $db->prepare('SELECT service_id, service_name, duration_minutes, is_active FROM services WHERE service_id = ?');
    $stmt->bind_param('i', $serviceId);
    $stmt->execute();
    $service = $stmt->get_result()->fetch_assoc();
    if (!$service || !bookingDbTrue($service['is_active'] ?? null)) {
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

    if (!dentistIsAssignedToBranch($dentistId, $branchId)) {
        return ['ok' => false, 'error' => 'That dentist is not available for the selected branch.', 'date' => $date, 'time' => $time, 'service' => $service];
    }
    if (!dentistIsEligibleForService($dentistId, $serviceId)) {
        return ['ok' => false, 'error' => 'That dentist is not qualified for the selected service.', 'date' => $date, 'time' => $time, 'service' => $service];
    }
    [$start, $end] = getDoctorWorkingWindow($date, $dentistId, $branchId);
    if ($start === null || $end === null) {
        return ['ok' => false, 'error' => 'That dentist is not available on the selected date.', 'date' => $date, 'time' => $time, 'service' => $service];
    }
    if ($time < $start || $time >= $end) {
        return ['ok' => false, 'error' => 'That time is outside the dentist\'s working hours.', 'date' => $date, 'time' => $time, 'service' => $service];
    }

    return ['ok' => true, 'error' => null, 'date' => $date, 'time' => $time, 'service' => $service];
}

/**
 * Revalidate every booking rule on an existing PDO connection. Used after the
 * advisory lock has been acquired, immediately before writing, so a request
 * that waited on a lock and crossed the 1-hour boundary (or whose dentist,
 * service or schedule changed) is rejected.
 *
 * @param PDO $pdo Connection that owns the open transaction.
 * @return string|null Error message, or null when everything is valid.
 */
function bookingValidateOnPdo(
    PDO $pdo,
    string $date,
    string $time,
    int $branchId,
    int $dentistId,
    int $serviceId,
    ?DateTimeImmutable $now = null,
    bool $enforceLeadTime = true,
    bool $requireActiveService = true
): ?string {
    if ($enforceLeadTime) {
        if ($error = bookingLeadTimeError($date, $time, $now)) {
            return $error;
        }
    }

    $serviceSql = 'SELECT duration_minutes, is_active FROM services WHERE service_id = ?';
    if ($requireActiveService) {
        $serviceSql .= ' AND is_active = TRUE';
    }
    $service = bookingStatement($pdo, $serviceSql, [$serviceId])->fetch(PDO::FETCH_ASSOC);
    if (!$service) {
        return 'That service is not available.';
    }

    $branch = bookingStatement(
        $pdo,
        'SELECT 1 FROM branches WHERE branch_id = ? AND is_active = TRUE',
        [$branchId]
    )->fetchColumn();
    if (!$branch) {
        return 'That branch is not available.';
    }

    $hours = bookingStatement(
        $pdo,
        'SELECT open_time, close_time FROM clinic_operating_hours WHERE branch_id = ?',
        [$branchId]
    )->fetch(PDO::FETCH_ASSOC);
    $open = '10:00:00';
    $close = '18:00:00';
    if ($hours) {
        $storedOpen = $hours['open_time'] ?? $open;
        $storedClose = $hours['close_time'] ?? $close;
        if ($storedOpen < $storedClose) {
            $open = $storedOpen;
            $close = $storedClose;
        }
    }
    if ($time < $open || $time >= $close) {
        return 'That time is outside the clinic\'s operating hours.';
    }

    $blocked = bookingStatement(
        $pdo,
        'SELECT 1 FROM blocked_dates WHERE block_date = ? AND branch_id = ? AND is_active = TRUE LIMIT 1',
        [$date, $branchId]
    )->fetchColumn();
    if ($blocked) {
        return 'The clinic is closed on the selected date.';
    }

    // FOR SHARE serializes this check with dentist deactivation: deactivation
    // takes FOR UPDATE on the same rows, so either it commits first and this
    // validation sees is_active = FALSE, or this booking commits first and the
    // deactivation then sees the new future appointment and refuses.
    $dentist = bookingStatement(
        $pdo,
        'SELECT d.dentist_id
           FROM dentists d
           JOIN users u ON u.user_id = d.user_id
          WHERE d.dentist_id = ?
            AND d.branch_id = ?
            AND d.is_active = TRUE
            AND u.is_active = TRUE
          LIMIT 1
          FOR SHARE OF d, u',
        [$dentistId, $branchId]
    )->fetchColumn();
    if (!$dentist) {
        return 'That dentist is not available for the selected branch.';
    }

    $mastery = bookingStatement(
        $pdo,
        'SELECT 1 FROM dentist_service_mastery WHERE dentist_id = ? AND service_id = ? LIMIT 1',
        [$dentistId, $serviceId]
    )->fetchColumn();
    if (!$mastery) {
        return 'That dentist is not qualified for the selected service.';
    }

    // Level 2 - monthly schedule for this date/branch.
    $monthly = bookingStatement(
        $pdo,
        'SELECT start_time, end_time
           FROM doctor_monthly_schedules
          WHERE doctor_id = ?
            AND schedule_date = ?
            AND branch_id = ?
          LIMIT 1',
        [$dentistId, $date, $branchId]
    )->fetch(PDO::FETCH_ASSOC);
    if ($monthly) {
        $start = max($open, $monthly['start_time']);
        $end = min($close, $monthly['end_time']);
        if ($start >= $end || $time < $start || $time >= $end) {
            return 'That time is outside the dentist\'s working hours.';
        }
        return null;
    }

    // Weekly template schedule.
    $dayOfWeek = (int)date('w', strtotime($date));
    $weekly = bookingStatement(
        $pdo,
        'SELECT start_time, end_time
           FROM dentist_schedules
          WHERE dentist_id = ?
            AND day_of_week = ?
            AND is_available = TRUE
          LIMIT 1',
        [$dentistId, $dayOfWeek]
    )->fetch(PDO::FETCH_ASSOC);
    if ($weekly) {
        $start = max($open, $weekly['start_time']);
        $end = min($close, $weekly['end_time']);
        if ($start >= $end || $time < $start || $time >= $end) {
            return 'That time is outside the dentist\'s working hours.';
        }
        return null;
    }

    // Level 1 - system default 10:00-18:00, clamped to clinic hours.
    $start = max($open, '10:00:00');
    $end = min($close, '18:00:00');
    if ($start >= $end || $time < $start || $time >= $end) {
        return 'That time is outside the dentist\'s working hours.';
    }

    return null;
}

/**
 * Duration-aware overlap check for one dentist, excluding an appointment id
 * when it is the appointment being rescheduled/reassigned.
 *
 * Existing appointment ranges use GREATEST(COALESCE(duration_minutes, 30), 1),
 * the exact expression of the appointments_no_dentist_overlap constraint.
 */
function bookingHasOverlapOnPdo(
    PDO $pdo,
    int $dentistId,
    string $date,
    string $time,
    int $candidateDurationMinutes,
    ?int $excludeAppointmentId = null
): bool {
    $sql = "SELECT 1
              FROM appointments a
             WHERE a.dentist_id = ?
               AND a.status IN ('pending', 'confirmed')";
    $params = [$dentistId];
    if ($excludeAppointmentId !== null && $excludeAppointmentId > 0) {
        $sql .= ' AND a.appointment_id <> ?';
        $params[] = $excludeAppointmentId;
    }
    $sql .= " AND tsrange(
                    a.appointment_date + a.appointment_time,
                    a.appointment_date + a.appointment_time
                        + make_interval(mins => GREATEST(COALESCE(a.duration_minutes, 30), 1)),
                    '[)')
                && tsrange(
                    ?::date + ?::time,
                    ?::date + ?::time + make_interval(mins => GREATEST(?, 1)),
                    '[)')
             LIMIT 1";
    $params[] = $date;
    $params[] = $time;
    $params[] = $date;
    $params[] = $time;
    $params[] = $candidateDurationMinutes;

    return (bool)bookingStatement($pdo, $sql, $params)->fetchColumn();
}

/**
 * Run one statement of the booking transaction on the raw PDO handle.
 *
 * pdo_pgsql defers the Parse of a prepared statement and can report a failure
 * only on the command that follows it. That is how a statement failing inside
 * an open transaction ends up looking like "25P02 current transaction is
 * aborted" on the INSERT instead of its own SQLSTATE. Preparing, binding,
 * executing and then verifying the statement state here keeps the real error
 * attached to the stage that caused it.
 *
 * @throws RuntimeException when the statement did not complete.
 */
function bookingStatement(PDO $pdo, string $sql, array $params = []): PDOStatement
{
    $stmt = $pdo->prepare($sql);
    foreach (array_values($params) as $index => $value) {
        if ($value === null) {
            $stmt->bindValue($index + 1, null, PDO::PARAM_NULL);
        } elseif (is_int($value)) {
            $stmt->bindValue($index + 1, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($index + 1, $value, PDO::PARAM_STR);
        }
    }
    if (!$stmt->execute()) {
        $info = $stmt->errorInfo();
        throw new RuntimeException(sprintf(
            'Booking statement failed: sqlstate=%s detail=%s',
            $info[0] ?? 'n/a',
            $info[2] ?? 'unknown error'
        ));
    }
    return bookingVerify($stmt);
}

/** Throw when an already executed statement did not complete. */
function bookingVerify(PDOStatement $stmt): PDOStatement
{
    $state = $stmt->errorCode();
    if ($state !== null && $state !== '' && $state !== '00000') {
        $info = $stmt->errorInfo();
        throw new RuntimeException(sprintf(
            'Booking statement failed: sqlstate=%s detail=%s',
            $state,
            $info[2] ?? 'unknown error'
        ));
    }
    return $stmt;
}

/**
 * Next appointment number, read with a plain PDO statement.
 *
 * Deliberately not generateAppointmentNumber(): that helper goes through the
 * MySQLi compatibility layer, which swallows query errors and returns an
 * empty result. Inside an open transaction a swallowed failure leaves the
 * transaction aborted, so the INSERT that follows fails with 25P02 and the
 * patient only ever sees a generic message.
 *
 * Only values that really follow the APT###### format take part in the MAX():
 * CAST on a stray or legacy value raises 22P02 inside the transaction, which
 * aborts it and hides the cause behind the next statement's 25P02.
 *
 * The caller must hold the dedicated appointment-number advisory lock so two
 * transactions on different dentist locks cannot compute the same number.
 */
function nextAppointmentNumber(PDO $pdo): string
{
    $row = bookingStatement(
        $pdo,
        "SELECT COALESCE(MAX(CAST(SUBSTRING(appointment_number FROM 4) AS BIGINT)), 0) + 1 AS next_num
           FROM appointments
          WHERE appointment_number ~ '^APT[0-9]{1,15}\$'"
    )->fetch(PDO::FETCH_ASSOC);

    return 'APT' . str_pad((string)(int)($row['next_num'] ?? 1), 6, '0', STR_PAD_LEFT);
}

/** Appointment-number advisory transaction lock key. */
function bookingNumberLockKey(): string
{
    return 'denthub:appt:number';
}

/** Dentist/day advisory transaction lock key shared by booking, reschedule and assignment. */
function bookingDentistLockKey(int $dentistId, string $date): string
{
    return 'denthub:appt:dentist:' . $dentistId . ':' . $date;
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
    $check = validateBookingRequest($data);
    if (!$check['ok']) {
        return ['ok' => false, 'appointment_id' => 0, 'error' => $check['error'], 'appointment_number' => null, 'duplicate' => false];
    }

    $date = $check['date'];
    $time = $check['time'];
    $branchId = (int)$data['branch_id'];
    $dentistId = (int)$data['dentist_id'];
    $serviceId = (int)$data['service_id'];
    $patientId = (int)$data['patient_id'];
    $reason = (string)($data['reason'] ?? '');
    $status = in_array(($data['status'] ?? 'pending'), ['pending', 'confirmed'], true) ? $data['status'] : 'pending';
    $createdBy = !empty($data['created_by_user_id']) ? (int)$data['created_by_user_id'] : null;
    $duration = bookingDurationForService($check['service']['duration_minutes'] ?? null);

    // Run the transaction on its own connection with client-side (emulated)
    // prepares. pdo_pgsql releases every server-side prepared statement by
    // running `DEALLOCATE pdo_stmt_N`. Neon's pooled endpoint (PgBouncer,
    // transaction pooling) tracks protocol-level prepared statements and
    // renames them on the server, so that DEALLOCATE fails (SQLSTATE 26000);
    // PostgreSQL aborts the open transaction, pdo_pgsql discards the error,
    // and the statement that follows fails with 25P02 - which is why the
    // booking used to die on the statement after the advisory lock. Emulated
    // prepares create no server-side statement, so nothing is deallocated
    // inside the transaction.
    $pdo = Database::createPDO(true);

    // A failed attempt is always rolled back, so nothing is written and one
    // clean retry cannot double-book. The retry only runs for 25P02, i.e. a
    // transaction that was already aborted before the statement that failed;
    // every other failure carries its own SQLSTATE and is reported as before.
    for ($attempt = 1; $attempt <= 2; $attempt++) {
        $appointmentId = 0;
        $number = null;
        $stage = 'begin_transaction';

        try {
            $pdo->beginTransaction();

            // A pooled session that arrives in an aborted transaction fails
            // every statement with 25P02; report that against this stage
            // instead of the first booking statement.
            $stage = 'begin_transaction_probe';
            bookingStatement($pdo, 'SELECT 1')->fetchColumn();

            $stage = 'advisory_lock';
            // Same lock key as rescheduling and dentist assignment: one
            // assigned dentist, one appointment date, one serialized slot.
            bookingStatement(
                $pdo,
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                [bookingDentistLockKey($dentistId, $date)]
            );

            // Revalidate after the lock is held. This catches a request that
            // waited on the lock and crossed the 1-hour boundary, and any
            // dentist/service/schedule change since the first check.
            $stage = 'revalidate';
            $recheck = bookingValidateOnPdo($pdo, $date, $time, $branchId, $dentistId, $serviceId);
            if ($recheck !== null) {
                $pdo->rollBack();
                return ['ok' => false, 'appointment_id' => 0, 'error' => $recheck, 'appointment_number' => null, 'duplicate' => false];
            }

            $stage = 'overlap_check';
            if (bookingHasOverlapOnPdo($pdo, $dentistId, $date, $time, $duration)) {
                $pdo->rollBack();
                return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.', 'appointment_number' => null, 'duplicate' => true];
            }

            // Serialize appointment-number allocation across every dentist and
            // date. The lock is released at commit, so the next transaction
            // sees this committed number.
            $stage = 'number_lock';
            bookingStatement(
                $pdo,
                'SELECT pg_advisory_xact_lock(hashtext(?))',
                [bookingNumberLockKey()]
            );

            $stage = 'appointment_number';
            $number = nextAppointmentNumber($pdo);

            // Cheap probe. If a statement above aborted the transaction without
            // raising, it is reported here - with the stage that is still
            // accurate - instead of as a misleading 25P02 on the INSERT.
            $stage = 'preflight';
            bookingStatement($pdo, 'SELECT 1')->fetchColumn();

            $stage = 'appointment_insert';
            $insert = bookingStatement(
                $pdo,
                "INSERT INTO appointments
                    (appointment_number, patient_id, dentist_id, service_id, branch_id,
                     appointment_date, appointment_time, reason_for_visit, status,
                     created_by, duration_minutes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 RETURNING appointment_id, appointment_number",
                [$number, $patientId, $dentistId, $serviceId, $branchId, $date, $time, $reason, $status, $createdBy, $duration]
            );
            $row = $insert->fetch(PDO::FETCH_ASSOC);
            $appointmentId = (int)($row['appointment_id'] ?? 0);
            $number = $row['appointment_number'] ?? $number;

            $stage = 'commit';
            $pdo->commit();

            return ['ok' => $appointmentId > 0, 'appointment_id' => $appointmentId, 'error' => null, 'appointment_number' => $number, 'duplicate' => false];
        } catch (Throwable $e) {
            // Capture the original exception before attempting rollback.
            $state = $e instanceof PDOException
                ? (string)($e->errorInfo[0] ?? $e->getCode())
                : '';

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
                return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.', 'appointment_number' => null, 'duplicate' => true];
            }

            // Everything else is a real failure: keep the full detail (SQLSTATE,
            // driver message and the booking context) in the server log, and give
            // the patient a safe message that matches what they can do about it.
            error_log(sprintf(
                'createAppointmentAtomic failed: attempt=%d stage=%s sqlstate=%s detail=%s patient=%d dentist=%d service=%d branch=%d date=%s time=%s duration=%d message=%s',
                $attempt,
                $stage,
                $state !== '' ? $state : 'n/a',
                $detail,
                $patientId,
                $dentistId,
                $serviceId,
                $branchId,
                (string)$date,
                (string)$time,
                $duration,
                $e->getMessage()
            ));

            if ($state === '25P02' && $attempt === 1 && !$pdo->inTransaction()) {
                // 25P02 here means the transaction was already aborted before the
                // stage that failed, so the client side is not the cause (a
                // pooled connection can arrive in that state). Nothing was
                // written; retry once on a brand new connection.
                error_log('createAppointmentAtomic: transaction was already aborted before stage ' . $stage . '; retrying once on a fresh connection');
                try {
                    $pdo = Database::createPDO(true);
                } catch (Throwable $connectionError) {
                    error_log('createAppointmentAtomic: fresh connection failed, reusing the current one: ' . $connectionError->getMessage());
                }
                continue;
            }

            $patientMessage = 'We could not complete the appointment. Please try again or call the clinic.';
            if ($state === '23503') {
                // Foreign key: a selected patient, dentist, service or branch is gone.
                $patientMessage = 'Some of the selected details are no longer available. Please choose the branch, service and dentist again.';
            } elseif ($state === '23514') {
                $patientMessage = 'That appointment needs an assigned dentist. Please choose a dentist and try again.';
            } elseif (in_array($state, ['25P02', '42501', '42P01', '42703', '08000', '08001', '08003', '08006', '08007', '57P01', '57P02', '57P03'], true)) {
                // Aborted transaction, privileged/missing object, or a dropped
                // connection: nothing the patient can fix by editing the form.
                $patientMessage = 'The online booking service is temporarily unavailable. Please try again shortly or call the clinic.';
            }

            return ['ok' => false, 'appointment_id' => 0, 'error' => $patientMessage, 'appointment_number' => null, 'duplicate' => false];
        }
    }

    return ['ok' => false, 'appointment_id' => 0, 'error' => 'The online booking service is temporarily unavailable. Please try again shortly or call the clinic.', 'appointment_number' => null, 'duplicate' => false];
}

/**
 * Future pending/confirmed appointments assigned to a dentist.
 *
 * "Future" is judged with the clinic timezone (Asia/Manila), not a
 * browser-supplied clock. Used before deactivation so an Admin must reassign
 * these appointments first.
 *
 * @return array<int, array<string, mixed>>
 */
function dentistFutureActiveAppointments(int $dentistId, ?PDO $pdo = null): array
{
    if ($dentistId <= 0) {
        return [];
    }
    $now = bookingNow()->format('Y-m-d H:i:s');
    $sql = "SELECT a.appointment_id, a.appointment_number, a.appointment_date, a.appointment_time,
                   a.status, p.first_name, p.last_name
              FROM appointments a
              JOIN patients p ON p.patient_id = a.patient_id
             WHERE a.dentist_id = ?
               AND a.status IN ('pending', 'confirmed')
               AND (a.appointment_date + a.appointment_time) > ?::timestamp
             ORDER BY a.appointment_date, a.appointment_time, a.appointment_id";

    if ($pdo instanceof PDO) {
        return bookingStatement($pdo, $sql, [$dentistId, $now])->fetchAll(PDO::FETCH_ASSOC);
    }

    $db = getDB();
    $stmt = $db->prepare($sql);
    $stmt->bind_param('is', $dentistId, $now);
    $stmt->execute();
    $result = $stmt->get_result();
    $rows = [];
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    return $rows;
}

/**
 * Deactivate or reactivate a dentist account using the existing is_active
 * convention on both users and dentists.
 *
 * Deactivation is refused while the dentist still has future pending or
 * confirmed appointments. No appointment, treatment record or dentist row is
 * ever deleted or edited here.
 *
 * @return array{ok:bool,error:?string,appointments:array<int,array<string,mixed>>}
 */
function setDentistAccountActive(int $dentistId, bool $active, ?int $actorUserId = null): array
{
    if ($dentistId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a valid dentist account.', 'appointments' => []];
    }

    $pdo = Database::createPDO(true);
    try {
        $pdo->beginTransaction();
        bookingStatement($pdo, 'SELECT 1')->fetchColumn();

        $row = bookingStatement(
            $pdo,
            "SELECT d.dentist_id, d.user_id, d.is_active AS dentist_active,
                    u.role, u.is_active AS user_active, u.full_name
               FROM dentists d
               JOIN users u ON u.user_id = d.user_id
              WHERE d.dentist_id = ?
              FOR UPDATE OF d, u",
            [$dentistId]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Dentist account not found.', 'appointments' => []];
        }
        if ((string)$row['role'] !== 'dentist') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This account is no longer a dentist account.', 'appointments' => []];
        }

        if (!$active) {
            $future = dentistFutureActiveAppointments($dentistId, $pdo);
            if ($future) {
                $pdo->rollBack();
                $count = count($future);
                return [
                    'ok' => false,
                    'error' => 'This dentist still has ' . $count
                        . ' future pending or confirmed appointment(s). Reassign them to another active dentist first.',
                    'appointments' => $future,
                ];
            }
        }

        // Cast explicitly: the compatibility layer binds values as strings.
        bookingStatement(
            $pdo,
            'UPDATE dentists SET is_active = CAST(? AS BOOLEAN) WHERE dentist_id = ?',
            [$active ? 'true' : 'false', $dentistId]
        );
        bookingStatement(
            $pdo,
            'UPDATE users SET is_active = CAST(? AS BOOLEAN), updated_at = NOW() WHERE user_id = ?',
            [$active ? 'true' : 'false', (int)$row['user_id']]
        );

        $pdo->commit();

        if (function_exists('logActivity')) {
            logActivity(
                $active ? 'dentist_reactivated' : 'dentist_deactivated',
                ($active ? 'Reactivated' : 'Deactivated') . " dentist account #{$dentistId} ({$row['full_name']})",
                $actorUserId,
                null
            );
        }

        return ['ok' => true, 'error' => null, 'appointments' => []];
    } catch (Throwable $e) {
        $state = $e instanceof PDOException ? (string)($e->errorInfo[0] ?? $e->getCode()) : '';
        $detail = $e instanceof PDOException ? (string)($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $rollbackError) {
                error_log('setDentistAccountActive rollback failed: ' . $rollbackError->getMessage());
            }
        }
        error_log(sprintf('setDentistAccountActive failed: dentist=%d active=%d sqlstate=%s detail=%s', $dentistId, $active ? 1 : 0, $state, $detail));
        return ['ok' => false, 'error' => 'The dentist account could not be updated. Please try again.', 'appointments' => []];
    }
}

/** Deactivate a dentist account; refused while future active appointments exist. */
function deactivateDentistAccount(int $dentistId, ?int $actorUserId = null): array
{
    return setDentistAccountActive($dentistId, false, $actorUserId);
}

/** Reactivate a deactivated dentist account. */
function reactivateDentistAccount(int $dentistId, ?int $actorUserId = null): array
{
    return setDentistAccountActive($dentistId, true, $actorUserId);
}

/**
 * Assign a specific dentist to an existing future pending/confirmed appointment,
 * or reassign an already assigned appointment to a different dentist. Only the
 * dentist_id is changed; appointment id, number, patient, service, date/time,
 * status and every other field are preserved.
 *
 * Uses the same dedicated PDO connection, transaction, advisory lock, rule
 * revalidation and overlap check as booking and rescheduling.
 *
 * @return array{ok:bool,error:?string,reassigned:bool}
 */
function assignDentistToAppointment(int $appointmentId, int $dentistId, ?int $actorUserId = null): array
{
    if ($appointmentId <= 0) {
        return ['ok' => false, 'error' => 'Invalid appointment.', 'reassigned' => false];
    }
    if ($dentistId <= 0) {
        return ['ok' => false, 'error' => 'Please choose a dentist.', 'reassigned' => false];
    }

    $pdo = Database::createPDO(true);
    try {
        $pdo->beginTransaction();
        bookingStatement($pdo, 'SELECT 1')->fetchColumn();

        $apt = bookingStatement(
            $pdo,
            'SELECT appointment_id, appointment_number, patient_id, dentist_id, service_id, branch_id,
                    appointment_date, appointment_time, status, duration_minutes
               FROM appointments
              WHERE appointment_id = ?
              FOR UPDATE',
            [$appointmentId]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$apt) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Appointment not found.', 'reassigned' => false];
        }
        if (!in_array($apt['status'], ['pending', 'confirmed'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Only pending or confirmed appointments can be assigned a dentist.', 'reassigned' => false];
        }
        $currentDentistId = !empty($apt['dentist_id']) ? (int)$apt['dentist_id'] : null;
        if ($currentDentistId === $dentistId) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This appointment already has that dentist assigned.', 'reassigned' => false];
        }
        $reassigned = $currentDentistId !== null;

        $date = (string)$apt['appointment_date'];
        $time = normalizeBookingTime((string)$apt['appointment_time']);
        if ($time === null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'The appointment time is invalid.', 'reassigned' => false];
        }

        $now = bookingNow();
        $scheduled = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $date . ' ' . $time,
            $now->getTimezone()
        );
        if (!$scheduled || $scheduled <= $now) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Only future appointments can be assigned a dentist.', 'reassigned' => false];
        }

        bookingStatement(
            $pdo,
            'SELECT pg_advisory_xact_lock(hashtext(?))',
            [bookingDentistLockKey($dentistId, $date)]
        );

        $branchId = (int)$apt['branch_id'];
        $serviceId = (int)$apt['service_id'];
        $ruleError = bookingValidateOnPdo(
            $pdo,
            $date,
            $time,
            $branchId,
            $dentistId,
            $serviceId,
            $now,
            false,
            false
        );
        if ($ruleError !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $ruleError, 'reassigned' => false];
        }

        $duration = $apt['duration_minutes'] !== null
            ? max(1, (int)$apt['duration_minutes'])
            : 30;
        if (bookingHasOverlapOnPdo($pdo, $dentistId, $date, $time, $duration, $appointmentId)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.', 'reassigned' => false];
        }

        $updated = bookingStatement(
            $pdo,
            "UPDATE appointments
                SET dentist_id = ?, updated_at = NOW()
              WHERE appointment_id = ?
                AND dentist_id IS NOT DISTINCT FROM ?
                AND status IN ('pending', 'confirmed')",
            [$dentistId, $appointmentId, $currentDentistId]
        );
        if ($updated->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This appointment changed. Please refresh the page and try again.', 'reassigned' => false];
        }

        $pdo->commit();

        if (function_exists('logActivity')) {
            logActivity(
                $reassigned ? 'appointment_dentist_reassigned' : 'appointment_dentist_assigned',
                "Appointment {$apt['appointment_number']} " . ($reassigned ? 'reassigned' : 'assigned') . " to dentist #{$dentistId}",
                $actorUserId,
                null
            );
        }
        if (function_exists('appointmentHistoryLog')) {
            appointmentHistoryLog(
                $appointmentId,
                $reassigned ? 'dentist_reassigned' : 'dentist_assigned',
                ($reassigned ? 'Dentist changed from #' . $currentDentistId . ' to #' : 'Dentist #') . $dentistId . '.',
                'staff'
            );
        }

        return ['ok' => true, 'error' => null, 'reassigned' => $reassigned];
    } catch (Throwable $e) {
        $state = $e instanceof PDOException ? (string)($e->errorInfo[0] ?? $e->getCode()) : '';
        $detail = $e instanceof PDOException ? (string)($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $rollbackError) {
                error_log('assignDentistToAppointment rollback failed: ' . $rollbackError->getMessage());
            }
        }
        error_log(sprintf('assignDentistToAppointment failed: sqlstate=%s detail=%s message=%s', $state, $detail, $e->getMessage()));
        if ($state === '23P01' || ($state === '23505' && stripos($detail, 'appointment_number') === false)) {
            return ['ok' => false, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.', 'reassigned' => false];
        }
        return ['ok' => false, 'error' => 'The dentist could not be assigned. Please try again.', 'reassigned' => false];
    }
}
