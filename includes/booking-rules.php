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
    $dentistId = !empty($data['dentist_id']) ? (int)$data['dentist_id'] : null;
    $serviceId = (int)$data['service_id'];
    $patientId = (int)$data['patient_id'];
    $reason = (string)($data['reason'] ?? '');
    $status = in_array(($data['status'] ?? 'pending'), ['pending', 'confirmed'], true) ? $data['status'] : 'pending';
    $createdBy = !empty($data['created_by_user_id']) ? (int)$data['created_by_user_id'] : null;
    $duration = max(5, (int)($check['service']['duration_minutes'] ?? 30));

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
            // Serialize requests for the same dentist/day. A null dentist locks on
            // the branch/day so "any dentist" bookings cannot collide either.
            $lockKey = $dentistId !== null
                ? 'denthub:appt:dentist:' . $dentistId . ':' . $date
                : 'denthub:appt:branch:' . $branchId . ':' . $date;
            bookingStatement($pdo, 'SELECT pg_advisory_xact_lock(hashtext(?))', [$lockKey]);

            $stage = 'overlap_check';
            if ($dentistId !== null) {
                // GREATEST(..., 1) mirrors the exclusion constraint exactly: a
                // zero/negative stored duration would otherwise build an empty
                // tsrange and raise 22000 inside the transaction.
                $overlap = bookingStatement(
                    $pdo,
                    "SELECT 1 FROM appointments
                     WHERE dentist_id = ?
                       AND status IN ('pending','confirmed')
                       AND tsrange(appointment_date + appointment_time,
                                   appointment_date + appointment_time + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1)),
                                   '[)')
                           && tsrange(?::date + ?::time,
                                      ?::date + ?::time + make_interval(mins => ?),
                                      '[)')
                     LIMIT 1",
                    [$dentistId, $date, $time, $date, $time, $duration]
                );
            } else {
                $overlap = bookingStatement(
                    $pdo,
                    "SELECT 1 FROM appointments
                     WHERE branch_id = ?
                       AND appointment_date = ?
                       AND appointment_time = ?
                       AND dentist_id IS NULL
                       AND status IN ('pending','confirmed')
                     LIMIT 1",
                    [$branchId, $date, $time]
                );
            }
            if ($overlap->fetchColumn()) {
                $pdo->rollBack();
                return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please choose another time.', 'appointment_number' => null, 'duplicate' => true];
            }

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
                return ['ok' => false, 'appointment_id' => 0, 'error' => 'That time slot was just booked. Please choose another time.', 'appointment_number' => null, 'duplicate' => true];
            }

            // Everything else is a real failure: keep the full detail (SQLSTATE,
            // driver message and the booking context) in the server log, and give
            // the patient a safe message that matches what they can do about it.
            error_log(sprintf(
                'createAppointmentAtomic failed: attempt=%d stage=%s sqlstate=%s detail=%s patient=%d dentist=%s service=%d branch=%d date=%s time=%s duration=%d message=%s',
                $attempt,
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
                $patientMessage = 'That appointment could not be accepted. Please choose another date or time.';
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
