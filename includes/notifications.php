<?php
/**
 * Denthub Dental Clinic - In-system notification center and appointment history.
 *
 * Notifications are database-backed and scoped to one recipient (staff user or
 * patient). Reminder rows are de-duplicated by a unique dedupe_key, so running
 * the reminder job repeatedly never creates a second 1-day/1-hour reminder.
 */

require_once __DIR__ . '/database.php';

/** Recipient descriptor for the signed-in session. */
function notificationSessionRecipient(): ?array
{
    if (isset($_SESSION['user_id'])) {
        return ['user_id' => (int)$_SESSION['user_id'], 'patient_id' => null];
    }
    if (isset($_SESSION['patient_id'])) {
        return ['user_id' => null, 'patient_id' => (int)$_SESSION['patient_id']];
    }
    return null;
}

/** Name/role/id of the person performing an action, for history entries. */
function notificationActor(): array
{
    if (isset($_SESSION['user_id'])) {
        return [
            'user_id' => (int)$_SESSION['user_id'],
            'patient_id' => null,
            'name' => (string)($_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Staff'),
            'role' => (string)($_SESSION['role'] ?? 'staff'),
        ];
    }
    if (isset($_SESSION['patient_id'])) {
        return [
            'user_id' => null,
            'patient_id' => (int)$_SESSION['patient_id'],
            'name' => (string)($_SESSION['patient_name'] ?? 'Patient'),
            'role' => 'patient',
        ];
    }
    return ['user_id' => null, 'patient_id' => null, 'name' => 'System', 'role' => 'system'];
}

/**
 * Insert one notification. Returns the new id, or 0 when it already exists
 * (same dedupe_key) or could not be stored.
 */
function createNotification(array $data): int
{
    $userId = !empty($data['recipient_user_id']) ? (int)$data['recipient_user_id'] : null;
    $patientId = !empty($data['recipient_patient_id']) ? (int)$data['recipient_patient_id'] : null;
    if ($userId === null && $patientId === null) {
        return 0;
    }

    try {
        $pdo = getDB()->getPDO();
        $stmt = $pdo->prepare(
            "INSERT INTO notifications
                (recipient_user_id, recipient_patient_id, type, title, message,
                 appointment_id, patient_id, treatment_record_id, action_url, dedupe_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT DO NOTHING
             RETURNING notification_id"
        );
        $stmt->execute([
            $userId,
            $patientId,
            substr((string)($data['type'] ?? 'general'), 0, 50),
            substr((string)($data['title'] ?? 'Notification'), 0, 150),
            (string)($data['message'] ?? ''),
            !empty($data['appointment_id']) ? (int)$data['appointment_id'] : null,
            !empty($data['patient_id']) ? (int)$data['patient_id'] : null,
            !empty($data['treatment_record_id']) ? (int)$data['treatment_record_id'] : null,
            $data['action_url'] ?? null,
            !empty($data['dedupe_key']) ? substr((string)$data['dedupe_key'], 0, 190) : null,
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return (int)($row['notification_id'] ?? 0);
    } catch (Throwable $e) {
        error_log('createNotification failed: ' . $e->getMessage());
        return 0;
    }
}

/** Append one appointment history row. Never throws into the caller. */
function appointmentHistoryLog(int $appointmentId, string $action, string $details = '', string $visibility = 'staff', ?array $actor = null): void
{
    if ($appointmentId <= 0) {
        return;
    }
    $actor = $actor ?? notificationActor();
    try {
        $pdo = getDB()->getPDO();
        $stmt = $pdo->prepare(
            "INSERT INTO appointment_history
                (appointment_id, action, details, actor_user_id, actor_patient_id, actor_name, actor_role, visibility)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $appointmentId,
            substr($action, 0, 50),
            $details !== '' ? $details : null,
            $actor['user_id'] ?? null,
            $actor['patient_id'] ?? null,
            $actor['name'] ?? null,
            $actor['role'] ?? null,
            $visibility === 'patient' ? 'patient' : 'staff',
        ]);
    } catch (Throwable $e) {
        error_log('appointmentHistoryLog failed: ' . $e->getMessage());
    }
}

/** Chronological history for one appointment, optionally patient-safe only. */
function appointmentHistoryFor(int $appointmentId, bool $patientView = false): array
{
    try {
        $db = getDB();
        $sql = "SELECT history_id, action, details, actor_name, actor_role, visibility, created_at
                FROM appointment_history
                WHERE appointment_id = ?";
        if ($patientView) {
            $sql .= " AND visibility = 'patient'";
        }
        $sql .= " ORDER BY created_at ASC, history_id ASC";
        $stmt = $db->prepare($sql);
        $stmt->bind_param('i', $appointmentId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/** Appointment plus the display details used in every notification. */
function appointmentNotificationContext(int $appointmentId): ?array
{
    try {
        $db = getDB();
        $stmt = $db->prepare(
            "SELECT a.appointment_id, a.appointment_number, a.patient_id, a.dentist_id,
                    a.branch_id, a.service_id, a.appointment_date, a.appointment_time,
                    a.status, a.reason_for_visit, a.notes,
                    p.first_name, p.last_name, p.email AS patient_email,
                    pa.email AS account_email,
                    s.service_name, b.branch_name,
                    u.full_name AS dentist_name, d.user_id AS dentist_user_id
             FROM appointments a
             JOIN patients p ON p.patient_id = a.patient_id
             LEFT JOIN patient_accounts pa ON pa.patient_id = p.patient_id
             JOIN services s ON s.service_id = a.service_id
             LEFT JOIN branches b ON b.branch_id = a.branch_id
             LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
             LEFT JOIN users u ON u.user_id = d.user_id
             WHERE a.appointment_id = ?"
        );
        $stmt->bind_param('i', $appointmentId);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc() ?: null;
    } catch (Throwable $e) {
        error_log('appointmentNotificationContext failed: ' . $e->getMessage());
        return null;
    }
}

/** Active staff user ids for a branch, optionally limited to some roles. */
function notificationBranchRecipients(int $branchId, array $roles): array
{
    if ($branchId <= 0 || !$roles) {
        return [];
    }
    $clean = array_values(array_intersect($roles, ['admin', 'dentist', 'receptionist', 'staff']));
    if (!$clean) {
        return [];
    }
    try {
        $db = getDB();
        $placeholders = implode(',', array_fill(0, count($clean), '?'));
        $sql = "SELECT user_id FROM users WHERE is_active = TRUE AND branch_id = ? AND role IN ($placeholders)";
        $stmt = $db->prepare($sql);
        $types = 'i' . str_repeat('s', count($clean));
        $params = array_merge([$branchId], $clean);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $ids = [];
        while ($row = $res->fetch_assoc()) {
            $ids[] = (int)$row['user_id'];
        }
        return $ids;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Fan out one appointment event to the roles that should receive it.
 *
 * Events: created, rescheduled, cancelled, confirmed, completed, no_show,
 *         updated, reminder_24h, reminder_1h, treatment_added, follow_up.
 */
function notifyAppointmentEvent(int $appointmentId, string $event, array $options = []): void
{
    $apt = appointmentNotificationContext($appointmentId);
    if (!$apt) {
        return;
    }

    $patientName = trim(($apt['first_name'] ?? '') . ' ' . ($apt['last_name'] ?? ''));
    $when = formatDate($apt['appointment_date']) . ' at ' . formatTime($apt['appointment_time']);
    $ref = $apt['appointment_number'];
    $service = $apt['service_name'];
    $branch = $apt['branch_name'] ?? '';
    $dentistName = $apt['dentist_name'] ?: 'To be assigned';
    $patientNote = trim((string)($apt['reason_for_visit'] ?? ''));
    $appointmentUrl = 'view-appointment.php?id=' . $appointmentId;

    $staffLine = sprintf('%s · %s · %s · %s%s', $patientName, $when, $service, $branch, $patientNote !== '' ? ' · Concern: ' . $patientNote : '');
    $patientLine = sprintf('%s · %s · %s · %s', $ref, $when, $service, $dentistName);
    $eventKey = $options['event_key'] ?? $event;

    $titles = [
        'created' => ['Appointment booked', 'New appointment assigned', 'New appointment'],
        'rescheduled' => ['Appointment rescheduled', 'Appointment rescheduled', 'Appointment rescheduled'],
        'cancelled' => ['Appointment cancelled', 'Appointment cancelled', 'Appointment cancelled'],
        'confirmed' => ['Appointment confirmed', 'Appointment confirmed', 'Appointment confirmed'],
        'completed' => ['Visit completed', 'Visit completed', 'Visit completed'],
        'no_show' => ['Appointment marked no-show', 'Patient marked no-show', 'Patient marked no-show'],
        'updated' => ['Appointment updated', 'Appointment updated', 'Appointment updated'],
        'reminder_24h' => ['Reminder: appointment tomorrow', 'Reminder: appointment tomorrow', 'Reminder: appointment tomorrow'],
        'reminder_1h' => ['Reminder: appointment in 1 hour', 'Reminder: appointment in 1 hour', 'Reminder: appointment in 1 hour'],
        'treatment_added' => ['Treatment record added', 'Treatment record added', 'Treatment record added'],
        'follow_up' => ['Follow-up suggested', '', 'Follow-up suggested'],
    ];
    $patientTitle = $titles[$event][0] ?? 'Appointment update';
    $dentistTitle = $titles[$event][1] ?? '';
    $frontDeskTitle = $titles[$event][2] ?? '';

    $type = 'appointment_' . $event;

    // Patient
    if (!in_array($event, ['treatment_added'], true) || !empty($options['notify_patient'])) {
        createNotification([
            'recipient_patient_id' => (int)$apt['patient_id'],
            'type' => $type,
            'title' => $patientTitle,
            'message' => $patientLine,
            'appointment_id' => $appointmentId,
            'patient_id' => (int)$apt['patient_id'],
            'treatment_record_id' => $options['treatment_record_id'] ?? null,
            'action_url' => $appointmentUrl,
            'dedupe_key' => 'appt-' . $appointmentId . '-' . $eventKey . '-p' . (int)$apt['patient_id'],
        ]);
    }

    // Assigned dentist
    if (!empty($apt['dentist_user_id']) && $dentistTitle !== '') {
        createNotification([
            'recipient_user_id' => (int)$apt['dentist_user_id'],
            'type' => $type,
            'title' => $dentistTitle,
            'message' => $staffLine,
            'appointment_id' => $appointmentId,
            'patient_id' => (int)$apt['patient_id'],
            'treatment_record_id' => $options['treatment_record_id'] ?? null,
            'action_url' => $appointmentUrl,
            'dedupe_key' => 'appt-' . $appointmentId . '-' . $eventKey . '-u' . (int)$apt['dentist_user_id'],
        ]);
    }

    // Receptionists at the branch
    if ($frontDeskTitle !== '') {
        foreach (notificationBranchRecipients((int)$apt['branch_id'], ['receptionist']) as $userId) {
            createNotification([
                'recipient_user_id' => $userId,
                'type' => $type,
                'title' => $frontDeskTitle,
                'message' => $staffLine,
                'appointment_id' => $appointmentId,
                'patient_id' => (int)$apt['patient_id'],
                'treatment_record_id' => $options['treatment_record_id'] ?? null,
                'action_url' => $appointmentUrl,
                'dedupe_key' => 'appt-' . $appointmentId . '-' . $eventKey . '-u' . $userId,
            ]);
        }
    }

    // Admins only for cancellations/no-shows and pending approvals: important,
    // not every routine confirmation.
    if (in_array($event, ['cancelled', 'no_show'], true)) {
        foreach (notificationBranchRecipients((int)$apt['branch_id'], ['admin']) as $userId) {
            createNotification([
                'recipient_user_id' => $userId,
                'type' => $type,
                'title' => $dentistTitle !== '' ? $dentistTitle : $patientTitle,
                'message' => $staffLine,
                'appointment_id' => $appointmentId,
                'patient_id' => (int)$apt['patient_id'],
                'action_url' => $appointmentUrl,
                'dedupe_key' => 'appt-' . $appointmentId . '-' . $eventKey . '-u' . $userId,
            ]);
        }
    }
}

/** Fetch notifications for the API/dropdown. */
function notificationList(array $recipient, string $filter = 'all', string $search = '', int $limit = 20): array
{
    $limit = max(1, min(50, $limit));
    $filter = in_array($filter, ['all', 'unread', 'read'], true) ? $filter : 'all';
    $search = trim($search);

    $where = [];
    $params = [];
    if (!empty($recipient['user_id'])) {
        $where[] = 'recipient_user_id = ?';
        $params[] = (int)$recipient['user_id'];
    } else {
        $where[] = 'recipient_patient_id = ?';
        $params[] = (int)$recipient['patient_id'];
    }
    if ($filter === 'unread') {
        $where[] = 'is_read = FALSE';
    } elseif ($filter === 'read') {
        $where[] = 'is_read = TRUE';
    }
    if ($search !== '') {
        $where[] = '(title ILIKE ? OR message ILIKE ? OR type ILIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    try {
        $db = getDB();
        $sql = "SELECT notification_id, type, title, message, appointment_id, patient_id,
                       treatment_record_id, action_url, is_read, created_at
                FROM notifications
                WHERE " . implode(' AND ', $where) . "
                ORDER BY created_at DESC, notification_id DESC
                LIMIT $limit";
        $stmt = $db->prepare($sql);
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['is_read'] = dbBool($row['is_read']);
            $rows[] = $row;
        }
        return $rows;
    } catch (Throwable $e) {
        error_log('notificationList failed: ' . $e->getMessage());
        return [];
    }
}

function notificationUnreadCount(array $recipient): int
{
    try {
        $db = getDB();
        if (!empty($recipient['user_id'])) {
            $stmt = $db->prepare('SELECT COUNT(*) AS c FROM notifications WHERE recipient_user_id = ? AND is_read = FALSE');
            $stmt->bind_param('i', $recipient['user_id']);
        } else {
            $stmt = $db->prepare('SELECT COUNT(*) AS c FROM notifications WHERE recipient_patient_id = ? AND is_read = FALSE');
            $stmt->bind_param('i', $recipient['patient_id']);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return (int)($row['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function notificationMarkRead(int $notificationId, array $recipient, bool $read = true): bool
{
    try {
        $db = getDB();
        if (!empty($recipient['user_id'])) {
            $stmt = $db->prepare('UPDATE notifications SET is_read = ?, read_at = CASE WHEN ? THEN CURRENT_TIMESTAMP ELSE NULL END WHERE notification_id = ? AND recipient_user_id = ?');
            $flag = $read ? 'true' : 'false';
            $stmt->bind_param('ssii', $flag, $flag, $notificationId, $recipient['user_id']);
        } else {
            $stmt = $db->prepare('UPDATE notifications SET is_read = ?, read_at = CASE WHEN ? THEN CURRENT_TIMESTAMP ELSE NULL END WHERE notification_id = ? AND recipient_patient_id = ?');
            $flag = $read ? 'true' : 'false';
            $stmt->bind_param('ssii', $flag, $flag, $notificationId, $recipient['patient_id']);
        }
        return $stmt->execute();
    } catch (Throwable $e) {
        error_log('notificationMarkRead failed: ' . $e->getMessage());
        return false;
    }
}

function notificationMarkAllRead(array $recipient): bool
{
    try {
        $db = getDB();
        if (!empty($recipient['user_id'])) {
            $stmt = $db->prepare('UPDATE notifications SET is_read = TRUE, read_at = CURRENT_TIMESTAMP WHERE recipient_user_id = ? AND is_read = FALSE');
            $stmt->bind_param('i', $recipient['user_id']);
        } else {
            $stmt = $db->prepare('UPDATE notifications SET is_read = TRUE, read_at = CURRENT_TIMESTAMP WHERE recipient_patient_id = ? AND is_read = FALSE');
            $stmt->bind_param('i', $recipient['patient_id']);
        }
        return $stmt->execute();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Generate 1-day and 1-hour reminders exactly once per appointment/recipient.
 * Safe to run on every cron tick.
 *
 * @return array{reminder_24h:int,reminder_1h:int,emails_sent:int}
 */
function generateAppointmentReminders(): array
{
    $db = getDB();
    $pdo = $db->getPDO();
    $now = bookingNow();
    $today = $now->format('Y-m-d');
    $tomorrow = $now->modify('+1 day')->format('Y-m-d');
    $stats = ['reminder_24h' => 0, 'reminder_1h' => 0, 'emails_sent' => 0];

    $sql = "SELECT a.appointment_id
            FROM appointments a
            WHERE a.status IN ('pending','confirmed')
              AND (
                    a.appointment_date = ?
                 OR (a.appointment_date = ?
                     AND a.appointment_time BETWEEN ?::time AND ?::time)
              )
            ORDER BY a.appointment_date, a.appointment_time";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $tomorrow,
        $today,
        $now->format('H:i:s'),
        $now->modify('+60 minutes')->format('H:i:s'),
    ]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    foreach ($ids as $appointmentId) {
        $apt = appointmentNotificationContext((int)$appointmentId);
        if (!$apt) {
            continue;
        }
        $when = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $apt['appointment_date'] . ' ' . $apt['appointment_time']);
        if (!$when) {
            continue;
        }
        $hoursAway = ($when->getTimestamp() - $now->getTimestamp()) / 3600;
        $kind = $apt['appointment_date'] === $tomorrow ? 'reminder_24h' : ($hoursAway > 0 && $hoursAway <= 1.01 ? 'reminder_1h' : null);
        if ($kind === null) {
            continue;
        }

        $eventKey = $kind . '-' . $apt['appointment_date'] . '-' . substr($apt['appointment_time'], 0, 5);
        $patientDedupe = 'appt-' . (int)$appointmentId . '-' . $eventKey . '-p' . (int)$apt['patient_id'];

        $check = $pdo->prepare(
            "SELECT notification_id, email_sent_at, email_attempted_at FROM notifications
             WHERE dedupe_key = ? LIMIT 1"
        );
        $check->execute([$patientDedupe]);
        $row = $check->fetch(PDO::FETCH_ASSOC);

        // Existing reminder: never create it again, and never re-send its email.
        if (!$row) {
            notifyAppointmentEvent((int)$appointmentId, $kind, ['event_key' => $eventKey]);
            $check->execute([$patientDedupe]);
            $row = $check->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $stats[$kind]++;
            }
        }

        if (!$row || !empty($row['email_sent_at']) || !empty($row['email_attempted_at'])) {
            continue;
        }

        $email = $apt['patient_email'] ?: $apt['account_email'];
        $sent = false;
        if (!empty($email)) {
            try {
                require_once __DIR__ . '/mailer.php';
                $sent = (bool)getMailer()->sendAppointmentReminder(
                    $email,
                    trim($apt['first_name'] . ' ' . $apt['last_name']),
                    [
                        'appointment_number' => $apt['appointment_number'],
                        'service' => $apt['service_name'],
                        'date' => formatDate($apt['appointment_date']),
                        'time' => formatTime($apt['appointment_time']),
                        'dentist' => $apt['dentist_name'] ?: 'To be assigned',
                        'branch' => $apt['branch_name'] ?? '',
                    ],
                    $kind === 'reminder_24h' ? 'tomorrow' : 'in 1 hour'
                );
            } catch (Throwable $e) {
                error_log('Reminder email failed: ' . $e->getMessage());
            }
        }

        // Record the attempt either way so a cron tick cannot resend it.
        $mark = $pdo->prepare(
            'UPDATE notifications SET email_attempted_at = CURRENT_TIMESTAMP'
            . ($sent ? ', email_sent_at = CURRENT_TIMESTAMP' : '')
            . ' WHERE notification_id = ?'
        );
        $mark->execute([(int)$row['notification_id']]);
        if ($sent) {
            $stats['emails_sent']++;
        }
    }

    return $stats;
}
