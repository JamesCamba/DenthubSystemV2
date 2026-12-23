<?php
/**
 * Denthub Dental Clinic - Helper Functions
 */

require_once __DIR__ . '/database.php';

// Optional external libraries (loaded via Composer in config.php)
use voku\helper\PhoneticAlgorithms;

// Generate patient number
function generatePatientNumber() {
    $db = getDB();
    // PostgreSQL syntax: SUBSTRING(string FROM start) and INTEGER instead of UNSIGNED
    $result = $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(patient_number FROM 4) AS INTEGER)), 0) + 1 AS next_num FROM patients");
    $row = $result->fetch_assoc();
    return 'PAT' . str_pad($row['next_num'], 6, '0', STR_PAD_LEFT);
}

// Generate appointment number
function generateAppointmentNumber() {
    $db = getDB();
    // PostgreSQL syntax: SUBSTRING(string FROM start) and INTEGER instead of UNSIGNED
    $result = $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(appointment_number FROM 4) AS INTEGER)), 0) + 1 AS next_num FROM appointments");
    $row = $result->fetch_assoc();
    return 'APT' . str_pad($row['next_num'], 6, '0', STR_PAD_LEFT);
}

// Generate lab case number
function generateCaseNumber() {
    $db = getDB();
    // PostgreSQL syntax: SUBSTRING(string FROM start) and INTEGER instead of UNSIGNED
    $result = $db->query("SELECT COALESCE(MAX(CAST(SUBSTRING(case_number FROM 4) AS INTEGER)), 0) + 1 AS next_num FROM lab_cases");
    $row = $result->fetch_assoc();
    return 'LAB' . str_pad($row['next_num'], 6, '0', STR_PAD_LEFT);
}

// PostgreSQL booleans arrive through the compatibility layer as 't'/'f'.
// !empty('f') is true, so boolean columns must be read through this helper.
function dbBool($value) {
    if (is_bool($value)) {
        return $value;
    }
    if ($value === null) {
        return false;
    }
    return in_array(strtolower((string)$value), ['1', 't', 'true', 'y', 'yes', 'on'], true);
}

// Format date for display
function formatDate($date, $format = DISPLAY_DATE_FORMAT) {
    if (empty($date) || $date === '0000-00-00') return '-';
    return date($format, strtotime($date));
}

// Format time for display
function formatTime($time, $format = DISPLAY_TIME_FORMAT) {
    if (empty($time)) return '-';
    return date($format, strtotime($time));
}

// Format datetime for display (assumes input is in app local time)
function formatDateTime($datetime) {
    if (empty($datetime)) return '-';
    return date(DISPLAY_DATE_FORMAT . ' ' . DISPLAY_TIME_FORMAT, strtotime($datetime));
}

/**
 * Format datetime stored in UTC (e.g. from Neon/PostgreSQL) for display in app timezone (Asia/Manila).
 * Use for created_at, updated_at from database.
 */
function formatDateTimeUtcToApp($datetime) {
    if (empty($datetime)) return '-';
    $tz = defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila';
    try {
        $utc = new DateTimeZone('UTC');
        $appTz = new DateTimeZone($tz);
        $dt = new DateTime($datetime, $utc);
        $dt->setTimezone($appTz);
        return $dt->format(DISPLAY_DATE_FORMAT . ' ' . DISPLAY_TIME_FORMAT);
    } catch (Exception $e) {
        return date(DISPLAY_DATE_FORMAT . ' ' . DISPLAY_TIME_FORMAT, strtotime($datetime));
    }
}

/** Current datetime in app timezone for filenames (e.g. backup_2026-02-08_18-50-55.sql) */
function appNow($format = 'Y-m-d_H-i-s') {
    $tz = defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila';
    try {
        $dt = new DateTime('now', new DateTimeZone($tz));
        return $dt->format($format);
    } catch (Exception $e) {
        return date($format);
    }
}

/**
 * Tables that store backups. They must not be included in a backup,
 * or each new dump copies every previous dump and the size doubles.
 */
function databaseBackupExcludedTables() {
    return ['database_backups'];
}

function buildPgDumpCommand($host, $port, $user, $dbname) {
    $parts = [
        'pg_dump',
        '-h', escapeshellarg($host),
        '-p', (string)(int)$port,
        '-U', escapeshellarg($user),
        '-d', escapeshellarg($dbname),
        '--no-owner',
        '--no-acl',
    ];
    foreach (databaseBackupExcludedTables() as $table) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            continue;
        }
        // Schema-qualified and plain names, both the table and its rows.
        // Leaving this table in the dump copies every older dump into the new one.
        foreach (['public.' . $table, $table] as $pattern) {
            $quoted = escapeshellarg($pattern);
            $parts[] = '--exclude-table=' . $quoted;
            $parts[] = '--exclude-table-data=' . $quoted;
        }
    }
    return implode(' ', $parts) . ' 2>/dev/null';
}

/**
 * True when a dump still contains the backup archive table.
 * Line-anchored so text stored in other tables is not treated as a match.
 */
function backupDumpIncludesExcludedTables($sql) {
    if (!is_string($sql) || $sql === '') {
        return false;
    }
    foreach (databaseBackupExcludedTables() as $table) {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $table)) {
            continue;
        }
        $q = preg_quote($table, '/');
        $name = '(?:(?:"public"|public)\s*\.\s*)?(?:"' . $q . '"|' . $q . ')';
        $patterns = [
            '/^CREATE TABLE\s+(?:ONLY\s+)?' . $name . '\b/mi',
            '/^COPY\s+' . $name . '\b/mi',
            '/^INSERT INTO\s+' . $name . '\b/mi',
            '/^-- Data for Name:\s+' . $q . ';/mi',
            '/^-- Name:\s+' . $q . '; Type: TABLE;/mi',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sql)) {
                return true;
            }
        }
    }
    return false;
}

/**
 * Full backup of current clinic data. The database_backups table is omitted
 * so stored archives are not copied into the new archive.
 */
function generateDatabaseBackupContent() {
    $host = DB_HOST;
    $port = (int)DB_PORT;
    $dbname = DB_NAME;
    $user = DB_USER;
    $pass = DB_PASS;
    $ssl = defined('DB_SSLMODE') ? DB_SSLMODE : 'require';

    $previousPassword = getenv('PGPASSWORD');
    $previousSsl = getenv('PGSSLMODE');
    putenv('PGPASSWORD=' . $pass);
    putenv('PGSSLMODE=' . $ssl);
    $content = @shell_exec(buildPgDumpCommand($host, $port, $user, $dbname));
    if ($previousPassword === false) {
        putenv('PGPASSWORD');
    } else {
        putenv('PGPASSWORD=' . $previousPassword);
    }
    if ($previousSsl === false) {
        putenv('PGSSLMODE');
    } else {
        putenv('PGSSLMODE=' . $previousSsl);
    }

    if (!is_string($content) || strlen($content) < 100 || backupDumpIncludesExcludedTables($content)) {
        $pdo = new PDO(
            sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', $host, $port, $dbname, $ssl),
            $user,
            $pass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $content = buildPhpDatabaseBackup($pdo);
        if (backupDumpIncludesExcludedTables($content)) {
            throw new RuntimeException('Backup still includes the database backup table.');
        }
    }

    return $content;
}

function buildPhpDatabaseBackup($pdo) {
    $excluded = array_fill_keys(array_map('strtolower', databaseBackupExcludedTables()), true);
    $content = "-- Denthub Backup (PHP fallback)\n-- " . appNow('Y-m-d H:i:s') . " (" . (defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila') . ")\n";
    $content .= "-- Excluded tables: " . implode(', ', databaseBackupExcludedTables()) . "\n\n";
    $tables = $pdo->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        if (isset($excluded[strtolower($table)])) {
            continue;
        }
        $content .= "\n-- Table: $table\n";
        $rows = $pdo->query('SELECT * FROM "' . str_replace('"', '""', $table) . '"')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = array_keys($row);
            $vals = array_map(function ($v) use ($pdo) {
                return $v === null ? 'NULL' : $pdo->quote($v);
            }, array_values($row));
            $content .= 'INSERT INTO "' . $table . '" ("' . implode('","', $cols) . '") VALUES (' . implode(',', $vals) . ");\n";
        }
    }
    return $content;
}

/**
 * Mask email for display: first char + *** + last char of local + @domain (e.g. j***n@example.com)
 */
function maskEmail($email) {
    if (empty($email) || !is_string($email)) return '-';
    $at = strpos($email, '@');
    if ($at === false) return substr($email, 0, 1) . '***';
    $local = substr($email, 0, $at);
    $domain = substr($email, $at);
    $len = strlen($local);
    if ($len <= 1) return $local . '***' . $domain;
    return substr($local, 0, 1) . '***' . substr($local, -1) . $domain;
}

/**
 * Mask phone for display: first 2 digits + asterisks + last digit (e.g. 09********3)
 */
function maskPhone($phone) {
    if (empty($phone) || !is_string($phone)) return '-';
    $digits = preg_replace('/\D/', '', $phone);
    $len = strlen($digits);
    if ($len <= 3) return str_repeat('*', $len);
    return substr($digits, 0, 2) . str_repeat('*', $len - 3) . substr($digits, -1);
}

/**
 * Log activity for admin audit (who did what). Uses activity_log table.
 * @param string $action_type e.g. login_success, login_failed, password_changed, email_changed, phone_changed, appointment_status_changed
 * @param string $details Optional description (e.g. "Appointment APT000001 → confirmed")
 * @param int|null $actor_user_id Staff/dentist/admin user_id (fetches username, full_name, role if not provided)
 * @param int|null $actor_patient_id Patient id (stores as Patient role)
 * @param string|null $actor_username Override username (e.g. for failed login we have identifier)
 * @param string|null $actor_full_name Override full name
 * @param string|null $actor_role Override role (e.g. 'Patient', 'guest')
 */
function logActivity($action_type, $details = '', $actor_user_id = null, $actor_patient_id = null, $actor_username = null, $actor_full_name = null, $actor_role = null) {
    try {
        $db = getDB();
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
        if (is_string($ip) && strpos($ip, ',') !== false) $ip = trim(explode(',', $ip)[0]);
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

        if ($actor_user_id && $actor_username === null) {
            $stmt = $db->prepare("SELECT username, full_name, role FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $actor_user_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $actor_username = $row['username'];
                $actor_full_name = $row['full_name'];
                $actor_role = $row['role'];
            }
        }
        if ($actor_patient_id && $actor_full_name === null) {
            $stmt = $db->prepare("SELECT first_name, last_name FROM patients WHERE patient_id = ?");
            $stmt->bind_param("i", $actor_patient_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            if ($row) {
                $actor_full_name = trim($row['first_name'] . ' ' . $row['last_name']);
                $actor_role = $actor_role ?: 'Patient';
            }
        }

        $actor_type = $actor_patient_id ? 'patient' : ($actor_user_id ? 'user' : 'guest');
        $aid = $actor_patient_id ?: $actor_user_id;
        $aid = $aid !== null ? (int)$aid : null;

        $stmt = $db->prepare("INSERT INTO activity_log (action_type, actor_type, actor_id, username, full_name, role, details, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssissssss",
            $action_type,
            $actor_type,
            $aid,
            $actor_username ?? '',
            $actor_full_name ?? '',
            $actor_role ?? '',
            $details,
            substr($ip, 0, 45),
            substr($ua, 0, 500)
        );
        $stmt->execute();
    } catch (Exception $e) {
        error_log('logActivity failed: ' . $e->getMessage());
    }
}

// Clinic bookable window: Monday–Sunday 10:00–18:00, 30-minute starts, last slot 17:30.
//
// This initializes/repairs time_slots, clinic_operating_hours and the default
// dentist_schedules template. Dentist schedules are only seeded for a dentist with
// no rows at all, so a day/schedule that was switched off is never re-enabled.
// It executes five write statements, so it must never run on a read-only page:
// doing that turned every calendar/slot request into a write transaction against
// the database. It is now invoked only by the maintenance entry point
// cron/clinic-maintenance.php (re-runnable by hand at any time).
function ensureClinicBookingWindow() {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $db = getDB();

    // Slot rows are start times. 18:00 is closing time, so the last bookable start is 17:30.
    $db->query("
        INSERT INTO time_slots (slot_time, is_active)
        SELECT gs::time, TRUE
        FROM generate_series(
            TIMESTAMP '2000-01-01 10:00:00',
            TIMESTAMP '2000-01-01 17:30:00',
            INTERVAL '30 minutes'
        ) AS gs
        ON CONFLICT (slot_time) DO UPDATE SET is_active = TRUE
    ");
    $db->query("
        UPDATE time_slots
        SET is_active = FALSE
        WHERE slot_time < TIME '10:00:00'
           OR slot_time > TIME '17:30:00'
    ");
    $db->query("
        INSERT INTO clinic_operating_hours (branch_id, open_time, close_time)
        SELECT b.branch_id, TIME '10:00:00', TIME '18:00:00'
        FROM branches b
        ON CONFLICT (branch_id) DO UPDATE
        SET open_time = EXCLUDED.open_time,
            close_time = EXCLUDED.close_time,
            updated_at = CURRENT_TIMESTAMP
    ");
    // Legacy weekday template was 09:00–17:00 (last slot 16:30). Align its hours to
    // 10:00–18:00, but never touch is_available: a day the dentist deliberately
    // turned off must stay off after the migration.
    $db->query("
        UPDATE dentist_schedules
        SET start_time = TIME '10:00:00',
            end_time = TIME '18:00:00'
        WHERE start_time = TIME '09:00:00'
          AND end_time = TIME '17:00:00'
    ");
    // Seed the default weekly template only for dentists that have no schedule rows
    // at all. A missing single day is the dentist's day off (dentist/schedule.php
    // deletes the rows for unchecked days), so it must not be re-created here.
    $db->query("
        INSERT INTO dentist_schedules (dentist_id, day_of_week, start_time, end_time, is_available)
        SELECT d.dentist_id, dow.day_of_week, TIME '10:00:00', TIME '18:00:00', TRUE
        FROM dentists d
        CROSS JOIN (SELECT generate_series(0, 6) AS day_of_week) dow
        WHERE d.is_active = TRUE
          AND NOT EXISTS (
              SELECT 1
              FROM dentist_schedules ds
              WHERE ds.dentist_id = d.dentist_id
          )
    ");

    return true;
}

// Fetch clinic operating hours for a branch (falls back to system defaults if not configured)
function getClinicOperatingHours($branch_id) {
    // Memoized per request: availability pages resolve the same branch hours
    // several times (calendar, day slots, slot counts). No writes here anymore.
    static $cache = [];
    $branch_id = (int)$branch_id;
    if (isset($cache[$branch_id])) {
        return $cache[$branch_id];
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT open_time, close_time FROM clinic_operating_hours WHERE branch_id = ?");
    $stmt->bind_param("i", $branch_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    // System-level default base schedule (Level 1)
    $defaultOpen = '10:00:00';
    $defaultClose = '18:00:00';

    if ($row) {
        // Ensure stored hours are sensible
        $open = $row['open_time'] ?? $defaultOpen;
        $close = $row['close_time'] ?? $defaultClose;
        if ($open >= $close) {
            $open = $defaultOpen;
            $close = $defaultClose;
        }
        $cache[$branch_id] = [$open, $close];
        return $cache[$branch_id];
    }

    $cache[$branch_id] = [$defaultOpen, $defaultClose];
    return $cache[$branch_id];
}

function dentistIsAssignedToBranch($dentist_id, $branch_id) {
    static $cache = [];
    $dentist_id = (int)$dentist_id;
    $branch_id = (int)$branch_id;
    if ($dentist_id <= 0 || $branch_id <= 0) {
        return false;
    }
    $key = $dentist_id . '|' . $branch_id;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $db = getDB();
    $stmt = $db->prepare("SELECT 1 FROM dentists d JOIN users u ON u.user_id = d.user_id WHERE d.dentist_id = ? AND d.branch_id = ? AND d.is_active = TRUE AND u.is_active = TRUE LIMIT 1");
    $stmt->bind_param("ii", $dentist_id, $branch_id);
    $stmt->execute();
    $cache[$key] = $stmt->get_result()->num_rows > 0;
    return $cache[$key];
}

/** True when the dentist is qualified (service mastery) for the service. */
function dentistIsEligibleForService($dentist_id, $service_id) {
    static $cache = [];
    $dentist_id = (int)$dentist_id;
    $service_id = (int)$service_id;
    if ($dentist_id <= 0 || $service_id <= 0) {
        return false;
    }
    $key = $dentist_id . '|' . $service_id;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $db = getDB();
    $stmt = $db->prepare("
        SELECT 1
        FROM dentist_service_mastery dsm
        JOIN services s ON s.service_id = dsm.service_id
        WHERE dsm.dentist_id = ?
          AND dsm.service_id = ?
          AND s.is_active = TRUE
        LIMIT 1
    ");
    $stmt->bind_param("ii", $dentist_id, $service_id);
    $stmt->execute();
    $cache[$key] = $stmt->get_result()->num_rows > 0;
    return $cache[$key];
}

function denthubPagination($page, $totalPages, array $query = [], $pageParam = 'page', $id = '') {
    $page = max(1, (int)$page);
    $totalPages = max(1, (int)$totalPages);
    $page = min($page, $totalPages);
    unset($query['ajax']);

    $prev = $query;
    $prev[$pageParam] = $page - 1;
    $next = $query;
    $next[$pageParam] = $page + 1;

    $idAttr = $id !== '' ? ' id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '"' : '';
    $html = '<div class="denthub-table-pagination"' . $idAttr . '>';
    $html .= '<span class="page-info">Page ' . $page . ' of ' . $totalPages . '</span>';
    if ($page <= 1) {
        $html .= '<span class="btn btn-sm btn-outline-primary denthub-page-arrow disabled" aria-disabled="true" aria-label="Previous page"><i class="bi bi-chevron-left"></i></span>';
    } else {
        $html .= '<a class="btn btn-sm btn-outline-primary denthub-page-arrow" href="?' . htmlspecialchars(http_build_query($prev), ENT_QUOTES, 'UTF-8') . '" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>';
    }
    if ($page >= $totalPages) {
        $html .= '<span class="btn btn-sm btn-outline-primary denthub-page-arrow disabled" aria-disabled="true" aria-label="Next page"><i class="bi bi-chevron-right"></i></span>';
    } else {
        $html .= '<a class="btn btn-sm btn-outline-primary denthub-page-arrow" href="?' . htmlspecialchars(http_build_query($next), ENT_QUOTES, 'UTF-8') . '" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>';
    }
    $html .= '</div>';
    return $html;
}

// Compute the effective working window for a doctor on a given date and branch,
// respecting Level 2 (monthly schedule), weekly schedule, and Level 1 defaults,
// all clamped inside clinic operating hours.
function getDoctorWorkingWindow($date, $dentist_id, $branch_id) {
    if (!dentistIsAssignedToBranch($dentist_id, $branch_id)) {
        return [null, null];
    }
    $db = getDB();
    [$clinicOpen, $clinicClose] = getClinicOperatingHours($branch_id);

    // Level 2 - monthly override
    $stmt = $db->prepare("
        SELECT start_time, end_time
        FROM doctor_monthly_schedules
        WHERE doctor_id = ?
          AND schedule_date = ?
          AND branch_id = ?
        LIMIT 1
    ");
    $stmt->bind_param("isi", $dentist_id, $date, $branch_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row) {
        $start = max($clinicOpen, $row['start_time']);
        $end = min($clinicClose, $row['end_time']);
        if ($start < $end) {
            return [$start, $end];
        }
        // If invalid after clamping, treat as no availability
        return [null, null];
    }

    // Weekly schedule (existing table) - used as a template
    $day_of_week = date('w', strtotime($date));
    $stmt = $db->prepare("
        SELECT start_time, end_time
        FROM dentist_schedules
        WHERE dentist_id = ?
          AND day_of_week = ?
          AND is_available = TRUE
        LIMIT 1
    ");
    $stmt->bind_param("ii", $dentist_id, $day_of_week);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if ($row) {
        $start = max($clinicOpen, $row['start_time']);
        $end = min($clinicClose, $row['end_time']);
        if ($start < $end) {
            return [$start, $end];
        }
        return [null, null];
    }

    // Level 1 - system default (Monday–Sunday 10:00–18:00), clamped to clinic hours
    $defaultStart = '10:00:00';
    $defaultEnd = '18:00:00';
    $start = max($clinicOpen, $defaultStart);
    $end = min($clinicClose, $defaultEnd);
    if ($start < $end) {
        return [$start, $end];
    }

    return [null, null];
}

// Get available time slots for a date using the hierarchical schedule model.
// $exclude_appointment_id: when rescheduling, exclude this appointment so its current slot shows as available.
function getAvailableTimeSlots($date, $dentist_id = null, $service_id = null, $branch_id = 1, $exclude_appointment_id = null) {
    $db = getDB();
    require_once __DIR__ . '/booking-rules.php';

    $date = normalizeBookingDate((string)$date);
    if ($date === null) {
        return [];
    }
    if ($date < bookingNow()->format('Y-m-d')) {
        return [];
    }
    if (isDateBlocked($date, $branch_id)) {
        return [];
    }

    // If a specific dentist is selected, compute their working window first.
    $windowStart = null;
    $windowEnd = null;
    if ($dentist_id !== null) {
        [$windowStart, $windowEnd] = getDoctorWorkingWindow($date, $dentist_id, $branch_id);
        if ($windowStart === null || $windowEnd === null) {
            return [];
        }
    } else {
        // Fallback branch window when no dentist is supplied.
        [$windowStart, $windowEnd] = getClinicOperatingHours($branch_id);
    }

    // Candidate duration: the same duration createAppointmentAtomic() stores.
    // Without a service, use the system fallback of 30 minutes.
    $candidateDuration = bookingDurationForService(30);
    if ($service_id !== null && (int)$service_id > 0) {
        $svcStmt = $db->prepare('SELECT duration_minutes FROM services WHERE service_id = ?');
        $svcId = (int)$service_id;
        $svcStmt->bind_param('i', $svcId);
        $svcStmt->execute();
        $svc = $svcStmt->get_result()->fetch_assoc();
        if ($svc) {
            $candidateDuration = bookingDurationForService($svc['duration_minutes'] ?? null);
        }
    }

    // Duration-aware conflict check: overlapping existing ranges block the slot,
    // while a slot starting exactly at an appointment end stays available.
    $sql = "
        SELECT ts.slot_id, ts.slot_time
        FROM time_slots ts
        WHERE ts.is_active = TRUE
          AND ts.slot_time >= ?
          AND ts.slot_time < ?
          AND NOT EXISTS (
              SELECT 1
              FROM appointments a
              WHERE a.status IN ('pending', 'confirmed')
    ";

    $params = [$windowStart, $windowEnd];
    $types  = "ss";

    if ($dentist_id !== null) {
        $sql .= " AND a.dentist_id = ?";
        $params[] = (int)$dentist_id;
        $types   .= "i";
    } else {
        $sql .= " AND a.branch_id = ?";
        $params[] = (int)$branch_id;
        $types   .= "i";
    }

    if ($exclude_appointment_id !== null && (int)$exclude_appointment_id > 0) {
        $sql .= " AND a.appointment_id <> ?";
        $params[] = (int)$exclude_appointment_id;
        $types   .= "i";
    }

    $sql .= "
                AND tsrange(
                        a.appointment_date + a.appointment_time,
                        a.appointment_date + a.appointment_time
                            + make_interval(mins => GREATEST(COALESCE(a.duration_minutes, 30), 1)),
                        '[)')
                    && tsrange(
                        ?::date + ts.slot_time,
                        ?::date + ts.slot_time + make_interval(mins => GREATEST(?, 1)),
                        '[)')
          )
        ORDER BY ts.slot_time
    ";

    $params[] = $date;
    $params[] = $date;
    $params[] = $candidateDuration;
    $types   .= "ssi";

    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $availableSlots = [];
    while ($row = $result->fetch_assoc()) {
        // Exact 1-hour rule for today, with full seconds in Asia/Manila.
        $normalized = normalizeBookingTime($row['slot_time']);
        if ($normalized === null || bookingLeadTimeError($date, $normalized) !== null) {
            continue;
        }
        $availableSlots[] = $row;
    }

    return $availableSlots;
}

/**
 * Per-request cache of blocked-date lookups, shared by isDateBlocked() and
 * getBlockReason() so asking for both costs one query instead of two.
 */
function &blockedDateCache() {
    static $cache = [];
    return $cache;
}

/**
 * Batch-load blocked dates for a branch in one query and seed the cache above.
 * Purely an optimization: getBlockedDateInfo() still answers on a cache miss.
 */
function primeBlockedDateCache(array $dates, $branch_id = 1) {
    $branch_id = (int)$branch_id;
    $cache = &blockedDateCache();
    $missing = [];
    foreach ($dates as $date) {
        $date = (string)$date;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            continue;
        }
        if (!array_key_exists($date . '|' . $branch_id, $cache)) {
            $missing[$date] = $date;
        }
    }
    if (empty($missing)) {
        return;
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT block_date, reason FROM blocked_dates WHERE branch_id = ? AND is_active = TRUE AND block_date = ANY(?::date[])");
    $datesLiteral = '{' . implode(',', $missing) . '}';
    $stmt->bind_param("is", $branch_id, $datesLiteral);
    $stmt->execute();
    $res = $stmt->get_result();

    $found = [];
    while ($row = $res->fetch_assoc()) {
        $found[substr((string)$row['block_date'], 0, 10)] = $row['reason'] ?? '';
    }
    foreach ($missing as $date) {
        $cache[$date . '|' . $branch_id] = array_key_exists($date, $found)
            ? ['blocked' => true, 'reason' => $found[$date]]
            : ['blocked' => false, 'reason' => ''];
    }
}

/**
 * Blocked flag + reason for a date/branch in one lookup (memoized per request).
 *
 * @return array{blocked: bool, reason: string}
 */
function getBlockedDateInfo($date, $branch_id = 1) {
    $branch_id = (int)$branch_id;
    $cache = &blockedDateCache();
    $key = $date . '|' . $branch_id;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $db = getDB();
    $stmt = $db->prepare("SELECT reason FROM blocked_dates WHERE block_date = ? AND branch_id = ? AND is_active = TRUE LIMIT 1");
    $stmt->bind_param("si", $date, $branch_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    $cache[$key] = $row
        ? ['blocked' => true, 'reason' => $row['reason'] ?? '']
        : ['blocked' => false, 'reason' => ''];
    return $cache[$key];
}

// Check if date is blocked
function isDateBlocked($date, $branch_id = 1) {
    $info = getBlockedDateInfo($date, $branch_id);
    return $info['blocked'];
}

/**
 * Optional helper: get block reason for a date/branch (used for calendar tooltips).
 */
function getBlockReason($date, $branch_id = 1) {
    $info = getBlockedDateInfo($date, $branch_id);
    return $info['reason'];
}

/**
 * Get total available bookable slots for a date and branch.
 * A "slot" is a time_slots entry where:
 * - there is at least one active dentist scheduled at that time for that branch
 * - AND there is no pending/confirmed appointment for that dentist at that time
 * - AND the date is not blocked for that branch.
 *
 * When $dentist_id is provided, only that dentist's slots are counted.
 */
function getAvailableSlotCountForDateAndBranch($date, $branch_id, $dentist_id = null) {
    // Memoized per request; the work is done by getAvailableSlotCountsForDates().
    static $cache = [];
    $key = $date . '|' . (int)$branch_id . '|' . ($dentist_id === null ? 'all' : (int)$dentist_id);
    if (!array_key_exists($key, $cache)) {
        $counts = getAvailableSlotCountsForDates([$date], $branch_id, $dentist_id);
        $cache[$key] = (int)($counts[$date] ?? 0);
    }
    return $cache[$key];
}

/**
 * Available slot counts for several dates of one branch (and optional dentist)
 * in a single query. The counting rules are identical to
 * getAvailableSlotCountForDateAndBranch(); blocked dates count as 0.
 *
 * @param string[] $dates YYYY-MM-DD
 * @return array<string,int> date => count
 */
function getAvailableSlotCountsForDates(array $dates, $branch_id, $dentist_id = null) {
    $branch_id = (int)$branch_id;

    $normalized = [];
    foreach ($dates as $date) {
        $date = (string)$date;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $normalized[$date] = $date;
        }
    }
    if (empty($normalized)) {
        return [];
    }

    // One query for all requested dates; blocked dates resolve to 0 below.
    primeBlockedDateCache($normalized, $branch_id);

    require_once __DIR__ . '/booking-rules.php';
    $now = bookingNow();
    $today = $now->format('Y-m-d');
    $cutoffTime = bookingEarliestMoment($now)->format('H:i:s');

    $counts = [];
    $openDates = [];
    foreach ($normalized as $date) {
        $counts[$date] = 0;
        if ($date >= $today && !isDateBlocked($date, $branch_id)) {
            $openDates[] = $date;
        }
    }
    if (empty($openDates)) {
        return $counts;
    }

    // Resolve clinic operating hours once (with PHP fallback defaults).
    [$open_time, $close_time] = getClinicOperatingHours($branch_id);

    $sql = "
        WITH dates AS (
            SELECT unnest(?::date[]) AS d
        ),
        active_dentists AS (
            SELECT d.dentist_id
            FROM dentists d
            JOIN users u ON u.user_id = d.user_id
            WHERE d.is_active = TRUE
              AND u.is_active = TRUE
              AND d.branch_id = ?
    ";

    $params = ['{' . implode(',', $openDates) . '}', $branch_id];
    $types  = "si";

    if ($dentist_id !== null) {
        $sql .= " AND d.dentist_id = ? ";
        $params[] = $dentist_id;
        $types   .= "i";
    }

    $sql .= "
        ),
        windows AS (
            SELECT
                ad.dentist_id,
                dates.d AS appointment_date,
                GREATEST(
                    COALESCE(ms.start_time, ds.start_time, TIME '10:00:00'),
                    GREATEST(?::time, TIME '10:00:00')
                ) AS start_time,
                LEAST(
                    COALESCE(ms.end_time, ds.end_time, TIME '18:00:00'),
                    LEAST(?::time, TIME '18:00:00')
                ) AS end_time
            FROM active_dentists ad
            CROSS JOIN dates
            LEFT JOIN doctor_monthly_schedules ms
              ON ms.doctor_id = ad.dentist_id
             AND ms.schedule_date = dates.d
             AND ms.branch_id = ?
            LEFT JOIN dentist_schedules ds
              ON ds.dentist_id = ad.dentist_id
             AND ds.day_of_week = EXTRACT(DOW FROM dates.d)
             AND ds.is_available = TRUE
        ),
        counted AS (
            SELECT w.appointment_date, COUNT(*) AS slots_count
            FROM time_slots ts
            JOIN windows w
              ON ts.slot_time >= w.start_time
             AND ts.slot_time <  w.end_time
            WHERE ts.is_active = TRUE
              AND w.appointment_date >= ?::date
              AND (w.appointment_date <> ?::date OR ts.slot_time >= ?::time)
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
                            w.appointment_date + ts.slot_time,
                            w.appointment_date + ts.slot_time + make_interval(mins => 30),
                            '[)')
              )
            GROUP BY w.appointment_date
        )
        SELECT dates.d AS appointment_date, COALESCE(c.slots_count, 0) AS slots_count
        FROM dates
        LEFT JOIN counted c ON c.appointment_date = dates.d
    ";

    $params[] = $open_time;   // GREATEST(open_time, '10:00')
    $params[] = $close_time;  // LEAST(close_time, '18:00')
    $params[] = $branch_id;   // monthly schedule branch
    $params[] = $today;       // only today and future dates count
    $params[] = $today;       // today uses the exact 1-hour cutoff
    $params[] = $cutoffTime;  // earliest slot time for today (with seconds)
    $types   .= "ssisss";

    $db = getDB();
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        $date = substr((string)$row['appointment_date'], 0, 10);
        if (array_key_exists($date, $counts)) {
            $counts[$date] = (int)($row['slots_count'] ?? 0);
        }
    }

    return $counts;
}

// Get services list
function getServices($active_only = true) {
    $db = getDB();
    $sql = "SELECT * FROM services";
    if ($active_only) {
        // PostgreSQL: is_active is a boolean
        $sql .= " WHERE is_active = TRUE";
    }
    $sql .= " ORDER BY service_name";
    return $db->query($sql);
}

// Get dentists list (optionally by branch and/or service)
function getDentists($active_only = true, $service_id = null, $branch_id = null) {
    $db = getDB();
    $sql = "SELECT DISTINCT d.*, u.full_name, u.email, u.phone 
            FROM dentists d 
            JOIN users u ON d.user_id = u.user_id";
    
    $where = [];
    if ($active_only) {
        $where[] = "d.is_active = TRUE AND u.is_active = TRUE";
    }
    if ($branch_id !== null && $branch_id > 0) {
        $where[] = "d.branch_id = " . intval($branch_id);
    }
    if ($service_id) {
        $sql .= " JOIN dentist_service_mastery dsm ON d.dentist_id = dsm.dentist_id";
        $where[] = "dsm.service_id = " . intval($service_id);
    }
    
    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    
    $sql .= " ORDER BY u.full_name";
    return $db->query($sql);
}

// Get appointment status badge class
function getStatusBadge($status) {
    $badges = [
        'pending' => 'warning',
        'confirmed' => 'info',
        'completed' => 'success',
        'cancelled' => 'danger',
        'no_show' => 'dark'
    ];
    return $badges[$status] ?? 'secondary';
}

/**
 * Centralized appointment status update with business rules.
 *
 * Rules:
 * - New appointments start as 'pending'.
 * - From 'pending' you can go to 'confirmed' or 'cancelled'.
 * - From 'confirmed' you can go to 'completed', 'cancelled' or 'no_show'.
 * - Once 'completed', 'cancelled', or 'no_show', the record is locked.
 * - When moving to 'no_show', patient's no_show_count / last_no_show_date are updated.
 */
function updateAppointmentStatus($appointment_id, $new_status, $notes = null, $changed_by_user_id = null) {
    $db = getDB();
    require_once __DIR__ . '/notifications.php';

    // Fetch current appointment with full details for email (patient_email from patients or patient_accounts)
    $stmt = $db->prepare("
        SELECT a.appointment_id, a.patient_id, a.status, a.appointment_date, a.appointment_time, 
               a.appointment_number, p.first_name, p.last_name, 
               COALESCE(p.email, pa.email) as patient_email,
               s.service_name, u.full_name as dentist_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        LEFT JOIN patient_accounts pa ON p.patient_id = pa.patient_id
        JOIN services s ON a.service_id = s.service_id
        LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
        LEFT JOIN users u ON d.user_id = u.user_id
        WHERE a.appointment_id = ?
    ");
    $stmt->bind_param("i", $appointment_id);
    $stmt->execute();
    $apt = $stmt->get_result()->fetch_assoc();

    if (!$apt) {
        return false;
    }

    $current = $apt['status'];
    // Use the same time-aware option list as the UI so frontend and backend agree.
    $allowed = array_keys(getAvailableStatusOptions($current, $apt['appointment_date'] ?? null, $apt['appointment_time'] ?? null));

    if (!in_array($new_status, $allowed, true)) {
        // Invalid transition
        return false;
    }

    // If already locked, do nothing
    if (in_array($current, ['completed', 'cancelled', 'no_show'], true)) {
        return $current === $new_status;
    }

    // Guard the transition on the current status so a retry, a double click or a
    // concurrent cron run cannot apply the change (and its notifications) twice.
    $notesSql = $notes !== null ? ", notes = ?" : "";
    $params = [$new_status, $appointment_id, $current];
    $types  = "sis";

    if ($notes !== null) {
        $params = [$new_status, $notes, $appointment_id, $current];
        $types  = "ssis";
    }

    $sql = "UPDATE appointments SET status = ?{$notesSql}, updated_at = NOW() WHERE appointment_id = ? AND status = ?";
    $updateStmt = $db->prepare($sql);
    $updateStmt->bind_param($types, ...$params);
    $ok = $updateStmt->execute();

    if (!$ok || (int)($updateStmt->affected_rows ?? 0) < 1) {
        return false;
    }

    logActivity('appointment_status_changed', "Appointment {$apt['appointment_number']} → " . $new_status, $changed_by_user_id, null);

    // Send confirmation email when status changes to 'confirmed'
    if ($new_status === 'confirmed' && $current !== 'confirmed' && !empty($apt['patient_email'])) {
        // Only send email if transitioning TO confirmed (not if already confirmed)
        require_once __DIR__ . '/mailer.php';
        $mailer = getMailer();
        
        $patient_name = trim($apt['first_name'] . ' ' . $apt['last_name']);
        $appointment_data = [
            'appointment_number' => $apt['appointment_number'],
            'service' => $apt['service_name'],
            'date' => formatDate($apt['appointment_date']),
            'time' => formatTime($apt['appointment_time']),
            'dentist' => $apt['dentist_name'] ?? 'TBD'
        ];
        
        // Send email (fail silently if email sending fails - don't block status update)
        try {
            $mailer->sendAppointmentConfirmation($apt['patient_email'], $patient_name, $appointment_data);
        } catch (Exception $e) {
            error_log("Failed to send appointment confirmation email: " . $e->getMessage());
        }
    }

    // Notify patient when appointment is cancelled (by staff/dentist)
    if ($new_status === 'cancelled' && $current !== 'cancelled' && !empty($apt['patient_email'])) {
        require_once __DIR__ . '/mailer.php';
        $mailer = getMailer();
        $patient_name = trim($apt['first_name'] . ' ' . $apt['last_name']);
        $appointment_data = [
            'appointment_number' => $apt['appointment_number'],
            'service' => $apt['service_name'],
            'date' => formatDate($apt['appointment_date']),
            'time' => formatTime($apt['appointment_time']),
            'dentist' => $apt['dentist_name'] ?? 'TBD'
        ];
        try {
            $mailer->sendAppointmentCancellation($apt['patient_email'], $patient_name, $appointment_data);
        } catch (Exception $e) {
            error_log("Failed to send appointment cancellation email: " . $e->getMessage());
        }
    }

    // Notify patient when appointment is marked no-show (manual or automatic).
    if ($new_status === 'no_show' && $current !== 'no_show' && !empty($apt['patient_email'])) {
        require_once __DIR__ . '/mailer.php';
        $mailer = getMailer();
        $patient_name = trim($apt['first_name'] . ' ' . $apt['last_name']);
        $appointment_data = [
            'appointment_number' => $apt['appointment_number'],
            'service' => $apt['service_name'],
            'date' => formatDate($apt['appointment_date']),
            'time' => formatTime($apt['appointment_time']),
            'dentist' => $apt['dentist_name'] ?? 'TBD'
        ];
        try {
            $mailer->sendAppointmentNoShow($apt['patient_email'], $patient_name, $appointment_data);
        } catch (Exception $e) {
            error_log("Failed to send appointment no-show email: " . $e->getMessage());
        }
    }

    // Handle no-show tracking when transitioning to no_show
    if ($new_status === 'no_show' && $apt['patient_id']) {
        $patient_id = (int)$apt['patient_id'];
        $date = $apt['appointment_date'] ?: date('Y-m-d');

        // Increment no_show_count and set last_no_show_date
        $nsStmt = $db->prepare("
            UPDATE patients
            SET no_show_count = COALESCE(no_show_count, 0) + 1,
                last_no_show_date = GREATEST(COALESCE(last_no_show_date, '1900-01-01'), ?)
            WHERE patient_id = ?
        ");
        $nsStmt->bind_param("si", $date, $patient_id);
        $nsStmt->execute();
    }

    // Keep the appointment history and in-system notifications in sync with the
    // status change (the emails above are unchanged).
    if (function_exists('appointmentHistoryLog')) {
        $event = in_array($new_status, ['confirmed', 'cancelled', 'completed', 'no_show'], true) ? $new_status : 'updated';
        $historyVisibility = in_array($new_status, ['pending', 'confirmed', 'cancelled', 'completed', 'no_show'], true) ? 'patient' : 'staff';
        appointmentHistoryLog(
            (int)$appointment_id,
            'status_' . $new_status,
            'Status changed from ' . $current . ' to ' . $new_status . ($notes ? ' — ' . $notes : ''),
            $historyVisibility
        );
        // No-show notifications use a stable key so a retry cannot duplicate them.
        $eventKey = $new_status === 'no_show' ? 'no_show' : ($event . '-' . $new_status . '-' . time());
        notifyAppointmentEvent((int)$appointment_id, $event, ['event_key' => $eventKey]);
    }

    return true;
}

/**
 * Reschedule an appointment (change date and/or time).
 * Only for pending/confirmed appointments. Sends reschedule confirmation email.
 */
function rescheduleAppointmentAttempt($appointment_id, $new_date, $new_time, $rescheduled_by_user_id = null, array $options = []): array
{
    require_once __DIR__ . '/booking-rules.php';

    $appointment_id = (int)$appointment_id;
    if ($appointment_id <= 0) {
        return ['ok' => false, 'error' => 'Invalid appointment.'];
    }

    $new_date = normalizeBookingDate($new_date);
    $new_time_str = normalizeBookingTime($new_time);
    if ($new_date === null || $new_time_str === null) {
        return ['ok' => false, 'error' => 'Please choose a valid appointment date and time.'];
    }

    // Patient rescheduling follows the same six-month booking window as booking.
    if (!empty($options['enforce_patient_window'])) {
        $maxDate = bookingNow()->modify('+6 months')->format('Y-m-d');
        if ($new_date > $maxDate) {
            return ['ok' => false, 'error' => 'Selected date is outside the allowed booking window.'];
        }
    }

    $locked = null;
    $info = [];
    $pdo = Database::createPDO(true);

    try {
        $pdo->beginTransaction();
        bookingStatement($pdo, 'SELECT 1')->fetchColumn();

        // Lock the appointment row first so two reschedules of the same record
        // are serialized and a stale form is rejected instead of overwriting.
        $locked = bookingStatement(
            $pdo,
            'SELECT appointment_id, appointment_number, patient_id, dentist_id, service_id, branch_id,
                    appointment_date, appointment_time, status, duration_minutes
               FROM appointments
              WHERE appointment_id = ?
              FOR UPDATE',
            [$appointment_id]
        )->fetch(PDO::FETCH_ASSOC);

        if (!$locked) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Appointment not found.'];
        }
        if (!in_array($locked['status'], ['pending', 'confirmed'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Only pending or confirmed appointments can be rescheduled.'];
        }
        if (empty($locked['dentist_id'])) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This appointment has no assigned dentist. An admin must assign a dentist before it can be rescheduled.'];
        }

        // Stale-form guard: compare the locked row with the state the submitted
        // form was rendered from.
        $expectedDate = array_key_exists('expected_date', $options) ? normalizeBookingDate((string)$options['expected_date']) : null;
        $expectedTime = array_key_exists('expected_time', $options) ? normalizeBookingTime((string)$options['expected_time']) : null;
        $expectedStatus = array_key_exists('expected_status', $options) ? (string)$options['expected_status'] : null;
        if ($expectedDate !== null || $expectedTime !== null || $expectedStatus !== null) {
            $lockedDate = normalizeBookingDate((string)$locked['appointment_date']);
            $lockedTime = normalizeBookingTime((string)$locked['appointment_time']);
            if ($lockedDate !== $expectedDate
                || $lockedTime !== $expectedTime
                || ($expectedStatus !== null && $locked['status'] !== $expectedStatus)) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'This appointment was changed by another request. Please refresh the page and try again.'];
            }
        }

        $dentistId = (int)$locked['dentist_id'];
        $branchId = (int)$locked['branch_id'];
        $serviceId = (int)$locked['service_id'];

        // Same advisory lock key as new booking and dentist assignment.
        bookingStatement(
            $pdo,
            'SELECT pg_advisory_xact_lock(hashtext(?))',
            [bookingDentistLockKey($dentistId, $new_date)]
        );

        // Revalidate every rule on this same PDO connection after the lock,
        // using the current time: a request that waited and crossed the 1-hour
        // boundary is rejected here.
        $ruleError = bookingValidateOnPdo($pdo, $new_date, $new_time_str, $branchId, $dentistId, $serviceId);
        if ($ruleError !== null) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => $ruleError];
        }

        if (!empty($options['enforce_patient_window'])) {
            $maxDate = bookingNow()->modify('+6 months')->format('Y-m-d');
            if ($new_date > $maxDate) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => 'Selected date is outside the allowed booking window.'];
            }
        }

        // Exclude the appointment being rescheduled from its own conflict check.
        $duration = $locked['duration_minutes'] !== null
            ? max(1, (int)$locked['duration_minutes'])
            : 30;
        if (bookingHasOverlapOnPdo($pdo, $dentistId, $new_date, $new_time_str, $duration, $appointment_id)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.'];
        }

        $info = bookingStatement(
            $pdo,
            "SELECT p.first_name, p.last_name, COALESCE(p.email, pa.email) AS patient_email,
                    s.service_name, u.full_name AS dentist_name
               FROM appointments a
               JOIN patients p ON p.patient_id = a.patient_id
               LEFT JOIN patient_accounts pa ON pa.patient_id = p.patient_id
               JOIN services s ON s.service_id = a.service_id
               LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
               LEFT JOIN users u ON u.user_id = d.user_id
              WHERE a.appointment_id = ?",
            [$appointment_id]
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $updated = bookingStatement(
            $pdo,
            "UPDATE appointments
                SET appointment_date = ?, appointment_time = ?, status = 'pending', updated_at = NOW()
              WHERE appointment_id = ?
                AND appointment_date = ?
                AND appointment_time = ?
                AND status = ?",
            [
                $new_date,
                $new_time_str,
                $appointment_id,
                $locked['appointment_date'],
                $locked['appointment_time'],
                $locked['status'],
            ]
        );
        if ($updated->rowCount() !== 1) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This appointment was changed by another request. Please refresh the page and try again.'];
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $state = $e instanceof PDOException ? (string)($e->errorInfo[0] ?? $e->getCode()) : '';
        $detail = $e instanceof PDOException ? (string)($e->errorInfo[2] ?? $e->getMessage()) : $e->getMessage();
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
            } catch (Throwable $rollbackError) {
                error_log('rescheduleAppointment rollback failed: ' . $rollbackError->getMessage());
            }
        }
        error_log(sprintf('rescheduleAppointment failed: appointment=%d sqlstate=%s detail=%s message=%s', $appointment_id, $state, $detail, $e->getMessage()));

        if ($state === '23P01' || ($state === '23505' && stripos($detail, 'appointment_number') === false)) {
            return ['ok' => false, 'error' => 'That time slot was just booked. Please refresh the available slots and choose another time.'];
        }
        return ['ok' => false, 'error' => 'The appointment could not be rescheduled. Your original appointment was not changed. Please try again.'];
    }

    logActivity('appointment_rescheduled', "Appointment {$locked['appointment_number']} → {$new_date} {$new_time_str}", $rescheduled_by_user_id, $locked['patient_id']);

    if (function_exists('appointmentHistoryLog')) {
        appointmentHistoryLog(
            (int)$appointment_id,
            'rescheduled',
            'Moved from ' . $locked['appointment_date'] . ' ' . $locked['appointment_time'] . ' to ' . $new_date . ' ' . $new_time_str . '.',
            'patient'
        );
        notifyAppointmentEvent((int)$appointment_id, 'rescheduled', [
            'event_key' => 'rescheduled-' . $new_date . '-' . substr($new_time_str, 0, 5) . '-' . time(),
        ]);
    }

    if (!empty($info['patient_email'])) {
        require_once __DIR__ . '/mailer.php';
        $mailer = getMailer();
        $patient_name = trim(($info['first_name'] ?? '') . ' ' . ($info['last_name'] ?? ''));
        $appointment_data = [
            'appointment_number' => $locked['appointment_number'],
            'service' => $info['service_name'] ?? '',
            'date' => formatDate($new_date),
            'time' => formatTime($new_time_str),
            'dentist' => $info['dentist_name'] ?? 'TBD'
        ];
        try {
            $mailer->sendAppointmentRescheduled($info['patient_email'], $patient_name, $appointment_data);
        } catch (Exception $e) {
            error_log("Failed to send reschedule email: " . $e->getMessage());
        }
    }

    return ['ok' => true, 'error' => null];
}

/** Backwards-compatible boolean wrapper; see rescheduleAppointmentLastError(). */
function rescheduleAppointment($appointment_id, $new_date, $new_time, $rescheduled_by_user_id = null, array $options = [])
{
    $result = rescheduleAppointmentAttempt($appointment_id, $new_date, $new_time, $rescheduled_by_user_id, $options);
    $GLOBALS['denthub_reschedule_last_error'] = (string)($result['error'] ?? '');
    return !empty($result['ok']);
}

/** Error message from the most recent rescheduleAppointment() call. */
function rescheduleAppointmentLastError(): string
{
    return (string)($GLOBALS['denthub_reschedule_last_error'] ?? '');
}

/**
 * Automatic No Show job for confirmed appointments that were never updated.
 *
 * Runs from cron/clinic-maintenance.php (not from page views). Only confirmed
 * appointments past their branch's closing time plus one hour are marked
 * no_show. Pending, completed, cancelled and existing no_show rows are never
 * touched. updateAppointmentStatus() guards the transition on status, so
 * repeated runs cannot duplicate notifications or emails.
 *
 * @return array{marked:int}
 */
function autoMarkConfirmedNoShow() {
    require_once __DIR__ . '/booking-rules.php';

    $db = getDB();
    $now = bookingNow();
    $today = $now->format('Y-m-d');
    $marked = 0;

    $stmt = $db->prepare("
        SELECT appointment_id, branch_id, appointment_date, appointment_time
        FROM appointments
        WHERE status = 'confirmed'
          AND appointment_date <= ?
        ORDER BY appointment_date ASC, appointment_time ASC
    ");
    $stmt->bind_param("s", $today);
    $stmt->execute();
    $result = $stmt->get_result();

    $candidates = [];
    while ($row = $result->fetch_assoc()) {
        $candidates[] = $row;
    }

    $deadlineCache = [];
    foreach ($candidates as $row) {
        $branchId = (int)$row['branch_id'];
        if (!isset($deadlineCache[$branchId])) {
            [$open, $close] = getClinicOperatingHours($branchId);
            $deadlineCache[$branchId] = $close;
        }
        $close = $deadlineCache[$branchId];
        $closeDt = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $row['appointment_date'] . ' ' . $close,
            $now->getTimezone()
        );
        $scheduled = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i:s',
            $row['appointment_date'] . ' ' . $row['appointment_time'],
            $now->getTimezone()
        );
        if (!$closeDt || !$scheduled) {
            continue;
        }
        $deadline = $closeDt->modify('+1 hour');
        if ($now < $deadline || $now < $scheduled) {
            continue;
        }
        if (updateAppointmentStatus((int)$row['appointment_id'], 'no_show', null, null)) {
            $marked++;
        }
    }

    return ['marked' => $marked];
}

// Get lab case status badge class
function getLabStatusBadge($status) {
    $badges = [
        'pending' => 'warning',
        'in_progress' => 'info',
        'ready_for_pickup' => 'primary',
        'completed' => 'success',
        'cancelled' => 'danger'
    ];
    return $badges[$status] ?? 'secondary';
}

/**
 * Format bytes into human-readable size.
 * - &lt; 1 MB  → KB
 * - 1–999 MB → MB
 * - ≥ 1 GB   → GB
 */
function formatBytes($bytes) {
    $bytes = (float)$bytes;
    if ($bytes <= 0) {
        return '0 KB';
    }

    $kb = $bytes / 1024;
    $mb = $kb / 1024;
    $gb = $mb / 1024;

    if ($mb < 1) {
        return number_format(max($kb, 1), 0) . ' KB';
    }

    if ($gb < 1) {
        return number_format($mb, 1) . ' MB';
    }

    return number_format($gb, 2) . ' GB';
}

// Get available status options based on current status and the appointment's
// scheduled date and time in the clinic timezone. Both the UI and
// updateAppointmentStatus() use this list, so frontend and backend agree.
function getAvailableStatusOptions($current_status, $appointment_date = null, $appointment_time = null) {
    require_once __DIR__ . '/booking-rules.php';

    $options = [];
    $now = bookingNow();
    $is_past = false;

    if ($appointment_date) {
        $appt_date = date('Y-m-d', strtotime($appointment_date));
        if ($appt_date < $now->format('Y-m-d')) {
            $is_past = true;
        } elseif ($appt_date === $now->format('Y-m-d') && $appointment_time) {
            $normTime = normalizeBookingTime((string)$appointment_time);
            if ($normTime !== null) {
                $scheduled = DateTimeImmutable::createFromFormat(
                    '!Y-m-d H:i:s',
                    $appt_date . ' ' . $normTime,
                    $now->getTimezone()
                );
                $is_past = $scheduled && $scheduled <= $now;
            }
        }
    }

    switch ($current_status) {
        case 'pending':
            if ($is_past) {
                // Passed pending appointments cannot be confirmed; staff resolve
                // them with the existing completed/cancelled workflow. Pending is
                // never marked No Show.
                $options = [
                    'pending' => 'Pending',
                    'completed' => 'Completed',
                    'cancelled' => 'Cancelled'
                ];
            } else {
                // Upcoming pending appointments (including later today) can be confirmed.
                $options = [
                    'pending' => 'Pending',
                    'confirmed' => 'Confirmed',
                    'cancelled' => 'Cancelled'
                ];
            }
            break;

        case 'confirmed':
            if ($is_past) {
                // Scheduled time has passed: staff can complete, cancel or mark no-show.
                $options = [
                    'confirmed' => 'Confirmed',
                    'completed' => 'Completed',
                    'cancelled' => 'Cancelled',
                    'no_show' => 'No Show'
                ];
            } else {
                // Upcoming confirmed appointments cannot be completed or marked no-show yet.
                $options = [
                    'confirmed' => 'Confirmed',
                    'cancelled' => 'Cancelled'
                ];
            }
            break;

        case 'completed':
        case 'cancelled':
        case 'no_show':
            // Locked - no changes allowed
            $options = [
                $current_status => ucfirst(str_replace('_', ' ', $current_status))
            ];
            break;

        default:
            $options = [
                'pending' => 'Pending',
                'confirmed' => 'Confirmed',
                'cancelled' => 'Cancelled'
            ];
    }

    return $options;
}

// Sanitize input
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Validate email
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate allowed email provider.
 * Only allow common providers we explicitly support (e.g. Gmail, Yahoo).
 */
function validateAllowedEmailDomain($email) {
    if (!validateEmail($email)) {
        return false;
    }
    $atPos = strrpos($email, '@');
    if ($atPos === false) {
        return false;
    }
    $domain = strtolower(substr($email, $atPos + 1));
    $allowed = [
        'gmail.com',
        'yahoo.com',
        'yahoo.com.ph'
    ];
    return in_array($domain, $allowed, true);
}

// Validate phone
function validatePhone($phone) {
    return preg_match('/^[0-9+\-\s()]+$/', $phone);
}

/**
 * Validate password strength.
 * Rules:
 * - 8 to 12 characters
 * - At least 1 uppercase letter
 * - At least 1 digit
 * - At least 1 special character
 */
function validatePasswordStrength($password) {
    if (!is_string($password)) return false;
    $len = strlen($password);
    if ($len < 8 || $len > 12) return false;
    if (!preg_match('/[A-Z]/', $password)) return false;
    if (!preg_match('/[0-9]/', $password)) return false;
    if (!preg_match('/[\W_]/', $password)) return false;
    return true;
}

// Can this patient book online based on recent no-shows?
// Returns true if allowed, false if patient must call the clinic.
function canBookOnline($patient_id) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT no_show_count, last_no_show_date
        FROM patients
        WHERE patient_id = ?
          AND no_show_count >= 2
          AND last_no_show_date >= (CURRENT_DATE - INTERVAL '30 days')
    ");
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res->num_rows === 0;
}

/**
 * Check if patient already has an upcoming appointment with status pending or confirmed.
 * Upcoming = appointment_date in the future, or today with time in the future.
 */
function hasUpcomingAppointment($patient_id) {
    require_once __DIR__ . '/booking-rules.php';
    $db = getDB();
    $now = bookingNow();
    $today = $now->format('Y-m-d');
    $currentTime = $now->format('H:i:s');
    $sql = "
        SELECT 1
        FROM appointments
        WHERE patient_id = ?
          AND status IN ('pending', 'confirmed')
          AND (
                appointment_date > ?
             OR (appointment_date = ? AND appointment_time >= ?)
          )
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->bind_param("isss", $patient_id, $today, $today, $currentTime);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res->num_rows > 0;
}

/**
 * Log changes to patient contact information.
 * Expects patient_audit_log table to exist in the database.
 */
function logPatientChange($patient_id, $field, $old_value, $new_value, $changed_by = null) {
    if ($old_value === $new_value) {
        return;
    }
    $db = getDB();
    $stmt = $db->prepare("
        INSERT INTO patient_audit_log (patient_id, changed_field, old_value, new_value, changed_by)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("isssi", $patient_id, $field, $old_value, $new_value, $changed_by);
    $stmt->execute();
}

/**
 * Compute phonetic keys for a name using Metaphone 3 / Double Metaphone
 * via voku/phonetic-algorithms.
 */
function getMetaphone3Keys($first_name, $last_name) {
    if (!class_exists(PhoneticAlgorithms::class)) {
        // Fallback to built-in metaphone if library is not available
        return [
            'first' => metaphone($first_name),
            'last'  => metaphone($last_name),
        ];
    }

    $phonetic = new PhoneticAlgorithms();
    $first = $phonetic->doubleMetaphone($first_name);
    $last  = $phonetic->doubleMetaphone($last_name);

    // Use primary codes, trimmed to 20 chars as per schema
    return [
        'first' => substr($first['primary'] ?? '', 0, 20),
        'last'  => substr($last['primary'] ?? '', 0, 20),
    ];
}

