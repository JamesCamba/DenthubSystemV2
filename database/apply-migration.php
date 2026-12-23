<?php
/**
 * Apply a SQL migration file with the application's own database settings.
 *
 * Usage (CLI only):
 *   php database/apply-migration.php database/migration_major_revision_2026_12.sql
 *   php database/apply-migration.php --verify-only
 *
 * The migration file runs as a single transaction (it contains its own
 * BEGIN/COMMIT), so a failure leaves nothing half-applied. After applying, this
 * script re-reads the catalog and checks the objects the migration is supposed
 * to leave behind. A failing check is reported per item and exits non-zero.
 *
 * --verify-only runs just those catalog checks (all read-only): nothing is
 * executed, no DDL, no data change. Useful to inspect production before
 * deciding whether the migration is still needed.
 *
 * The application never runs migrations automatically; this script is the
 * explicit, repeatable step.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    if (!headers_sent()) {
        http_response_code(403);
    }
    exit("CLI only\n");
}

require_once __DIR__ . '/../includes/config.php';

/** Session guards: fail fast on a lock wait instead of hanging forever. */
const MIGRATION_LOCK_TIMEOUT = '60s';
const MIGRATION_STATEMENT_TIMEOUT = '15min';

$usage = <<<TXT
Usage:
  php database/apply-migration.php <file.sql>
  php database/apply-migration.php --verify-only

Options:
  --verify-only  Do not execute the migration. Only run the post-migration
                 schema checks against the configured database (read-only).
  -h, --help     Show this help.
TXT;

$file = null;
$verifyOnly = false;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        echo $usage . PHP_EOL;
        exit(0);
    }
    if ($arg === '--verify-only') {
        $verifyOnly = true;
        continue;
    }
    if (str_starts_with($arg, '-')) {
        fwrite(STDERR, 'Unknown option: ' . $arg . PHP_EOL . $usage . PHP_EOL);
        exit(2);
    }
    if ($file !== null) {
        fwrite(STDERR, 'Only one migration file may be given.' . PHP_EOL . $usage . PHP_EOL);
        exit(2);
    }
    $file = $arg;
}

if ($file === null && !$verifyOnly) {
    fwrite(STDERR, 'No migration file given.' . PHP_EOL . $usage . PHP_EOL);
    exit(2);
}

$sql = '';
if ($file !== null) {
    if (!is_file($file) || !is_readable($file)) {
        fwrite(STDERR, 'Migration file not found or not readable: ' . $file . PHP_EOL);
        exit(2);
    }
    $sql = (string) file_get_contents($file);
    if (trim($sql) === '') {
        fwrite(STDERR, 'Migration file is empty: ' . $file . PHP_EOL);
        exit(2);
    }
}

/**
 * Catalog checks describing the state the migration must leave behind. Each
 * query returns a single boolean, and none of them writes anything.
 *
 * @return array<string, string>
 */
function migrationChecks(): array
{
    return [
        'notification center table' => "SELECT to_regclass('public.notifications') IS NOT NULL",
        'notification email tracking column' => "SELECT EXISTS (
             SELECT 1 FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'notifications'
               AND column_name = 'email_attempted_at')",
        'notification dedupe unique index' => "SELECT EXISTS (
             SELECT 1 FROM pg_index i
             JOIN pg_class c ON c.oid = i.indexrelid
             WHERE i.indrelid = 'public.notifications'::regclass
               AND c.relname = 'notifications_dedupe_key_key'
               AND i.indisunique)",
        'appointment history table' => "SELECT to_regclass('public.appointment_history') IS NOT NULL",
        'appointment history append-only trigger' => "SELECT EXISTS (
             SELECT 1 FROM pg_trigger
             WHERE tgrelid = to_regclass('public.appointment_history')
               AND tgname = 'appointment_history_no_update'
               AND tgenabled <> 'D')",
        'appointment history actor FKs use SET NULL' => "SELECT
             (SELECT count(*) FROM pg_constraint
               WHERE conrelid = to_regclass('public.appointment_history')
                 AND contype = 'f'
                 AND pg_get_constraintdef(oid) ILIKE '%actor_user_id%'
                 AND pg_get_constraintdef(oid) ILIKE '%ON DELETE SET NULL%') = 1
             AND
             (SELECT count(*) FROM pg_constraint
               WHERE conrelid = to_regclass('public.appointment_history')
                 AND contype = 'f'
                 AND pg_get_constraintdef(oid) ILIKE '%actor_patient_id%'
                 AND pg_get_constraintdef(oid) ILIKE '%ON DELETE SET NULL%') = 1",
        'treatment records tables' => "SELECT to_regclass('public.treatment_records') IS NOT NULL
             AND to_regclass('public.treatment_record_images') IS NOT NULL",
        'deletion requests table' => "SELECT to_regclass('public.deletion_requests') IS NOT NULL",
        'deletion request requester survives account deletion' => "SELECT
             (SELECT is_nullable FROM information_schema.columns
               WHERE table_schema = 'public' AND table_name = 'deletion_requests'
                 AND column_name = 'requested_by_user_id') = 'YES'
             AND EXISTS (
               SELECT 1 FROM pg_constraint
               WHERE conrelid = to_regclass('public.deletion_requests')
                 AND contype = 'f'
                 AND pg_get_constraintdef(oid) ILIKE '%requested_by_user_id%'
                 AND pg_get_constraintdef(oid) ILIKE '%ON DELETE SET NULL%')",
        'dentist/service uniqueness' => "SELECT EXISTS (
             SELECT 1 FROM pg_index i
             WHERE i.indrelid = to_regclass('public.dentist_service_mastery')
               AND i.indisunique
               AND i.indnkeyatts = 2
               AND (pg_get_indexdef(i.indexrelid) ILIKE '%(dentist_id, service_id)%'
                    OR pg_get_indexdef(i.indexrelid) ILIKE '%(service_id, dentist_id)%'))",
        // The guard has to overlap ABSOLUTE timestamp ranges, not time-of-day
        // buckets. Its structure comes from the catalog - GiST access method,
        // key 1 = dentist_id with the '=' exclusion operator, key 2 = a single
        // expression with '&&' - and the complete rendered definition must
        // equal one fixed expected definition. Both sides are reduced to their
        // ordered token stream (each quoted literal or quoted identifier one
        // token, each run of other non-space text one token) and concatenated,
        // which discards whitespace only: case, parentheses, casts and the exact
        // contents of every literal stay significant, so 'PENDING' can never
        // satisfy 'pending' and (a + b) + c can never satisfy a + (b + c).
        // Two renderings of the status predicate are accepted: a constraint
        // created from `status IN (...)` renders
        // ANY ((ARRAY['pending'...])::text[]) and one restored from a dump of
        // that rendering comes back as ANY (ARRAY[('pending'...)::text, ...]).
        // They describe the identical check; nothing else is tolerated.
        // That equality is what pins the exact tsrange expression
        // (appointment_date + appointment_time,
        // GREATEST(COALESCE(duration_minutes, 30), 1), '[)'), the status
        // predicate, and the absence of an appointment_date equality element or
        // a '2000-01-01' anchor. The expected texts and the token pattern below
        // must stay in sync with migration_major_revision_2026_12.sql.
        'appointment overlap guard uses absolute timestamps' => <<<'SQL'
SELECT EXISTS (
    SELECT 1
    FROM pg_constraint c
    JOIN pg_class i  ON i.oid = c.conindid
    JOIN pg_am    am ON am.oid = i.relam
    WHERE c.conrelid = to_regclass('public.appointments')
      AND c.contype = 'x'
      AND am.amname = 'gist'
      AND array_length(c.conkey, 1) = 2
      AND c.conkey[2] = 0
      AND (SELECT a.attname FROM pg_attribute a
            WHERE a.attrelid = c.conrelid AND a.attnum = c.conkey[1]) = 'dentist_id'
      AND (SELECT o.oprname FROM pg_operator o WHERE o.oid = c.conexclop[1]) = '='
      AND (SELECT o.oprname FROM pg_operator o WHERE o.oid = c.conexclop[2]) = '&&'
      AND strpos(pg_get_constraintdef(c.oid), '''[)''') > 0
      AND (SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
             FROM regexp_matches(pg_get_constraintdef(c.oid), $re$'(?:[^']|'')*'|"(?:[^"]|"")*"|\S+$re$, 'g')
                  WITH ORDINALITY AS m(arr, ord))
          IN (SELECT string_agg(m2.arr[1], '' ORDER BY m2.ord)
                FROM (VALUES
                        ($def$EXCLUDE USING gist (
                    dentist_id WITH =,
                    tsrange((appointment_date + appointment_time),
                            ((appointment_date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                            '[)'::text) WITH &&
                )$def$ || ' ' || $p$WHERE ((((status)::text = ANY ((ARRAY['pending'::character varying, 'confirmed'::character varying])::text[])) AND (dentist_id IS NOT NULL)))$p$),
                        ($def$EXCLUDE USING gist (
                    dentist_id WITH =,
                    tsrange((appointment_date + appointment_time),
                            ((appointment_date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                            '[)'::text) WITH &&
                )$def$ || ' ' || $p$WHERE ((((status)::text = ANY (ARRAY[('pending'::character varying)::text, ('confirmed'::character varying)::text])) AND (dentist_id IS NOT NULL)))$p$)
                     ) AS v(def),
                     regexp_matches(v.def, $re$'(?:[^']|'')*'|"(?:[^"]|"")*"|\S+$re$, 'g')
                     WITH ORDINALITY AS m2(arr, ord)
               GROUP BY v.def)
)
SQL,
        // A leftover day-scoped guard would keep rejecting bookings that only
        // look like a conflict, so its absence is verified too - matched on the
        // exact definition dumped into backup_2026-12-01_20-07-34.sql, not on
        // fragments that a different constraint could also contain.
        'legacy day-scoped overlap constraint removed' => <<<'SQL'
SELECT NOT EXISTS (
    SELECT 1
    FROM pg_constraint c
    JOIN pg_class i  ON i.oid = c.conindid
    JOIN pg_am    am ON am.oid = i.relam
    WHERE c.conrelid = to_regclass('public.appointments')
      AND c.contype = 'x'
      AND am.amname = 'gist'
      AND array_length(c.conkey, 1) = 3
      AND c.conkey[3] = 0
      AND (SELECT a.attname FROM pg_attribute a
            WHERE a.attrelid = c.conrelid AND a.attnum = c.conkey[1]) = 'dentist_id'
      AND (SELECT a.attname FROM pg_attribute a
            WHERE a.attrelid = c.conrelid AND a.attnum = c.conkey[2]) = 'appointment_date'
      AND (SELECT o.oprname FROM pg_operator o WHERE o.oid = c.conexclop[1]) = '='
      AND (SELECT o.oprname FROM pg_operator o WHERE o.oid = c.conexclop[2]) = '='
      AND (SELECT o.oprname FROM pg_operator o WHERE o.oid = c.conexclop[3]) = '&&'
      AND (SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
             FROM regexp_matches(pg_get_constraintdef(c.oid), $re$'(?:[^']|'')*'|"(?:[^"]|"")*"|\S+$re$, 'g')
                  WITH ORDINALITY AS m(arr, ord))
          IN (SELECT string_agg(m2.arr[1], '' ORDER BY m2.ord)
                FROM (VALUES
                        ($def$EXCLUDE USING gist (
                    dentist_id WITH =,
                    appointment_date WITH =,
                    tsrange(('2000-01-01'::date + appointment_time),
                            (('2000-01-01'::date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                            '[)'::text) WITH &&
                )$def$ || ' ' || $p$WHERE ((((status)::text = ANY ((ARRAY['pending'::character varying, 'confirmed'::character varying])::text[])) AND (dentist_id IS NOT NULL)))$p$),
                        ($def$EXCLUDE USING gist (
                    dentist_id WITH =,
                    appointment_date WITH =,
                    tsrange(('2000-01-01'::date + appointment_time),
                            (('2000-01-01'::date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                            '[)'::text) WITH &&
                )$def$ || ' ' || $p$WHERE ((((status)::text = ANY (ARRAY[('pending'::character varying)::text, ('confirmed'::character varying)::text])) AND (dentist_id IS NOT NULL)))$p$)
                     ) AS v(def),
                     regexp_matches(v.def, $re$'(?:[^']|'')*'|"(?:[^"]|"")*"|\S+$re$, 'g')
                     WITH ORDINALITY AS m2(arr, ord)
               GROUP BY v.def)
)
SQL,
        'role check permitting receptionist' => "SELECT EXISTS (
             SELECT 1 FROM pg_constraint
             WHERE conrelid = to_regclass('public.users')
               AND contype = 'c'
               AND pg_get_constraintdef(oid) ILIKE '%''receptionist''%')",
        'active appointments require an assigned dentist' => "SELECT EXISTS (
             SELECT 1 FROM pg_constraint
             WHERE conrelid = to_regclass('public.appointments')
               AND contype = 'c'
               AND conname = 'appointments_active_requires_dentist'
               AND convalidated = TRUE
               AND pg_get_constraintdef(oid) ILIKE '%dentist_id IS NOT NULL%'
               AND pg_get_constraintdef(oid) ILIKE '%pending%'
               AND pg_get_constraintdef(oid) ILIKE '%confirmed%')",
        'dentist appointment foreign key prevents silent nulling' => "SELECT EXISTS (
             SELECT 1 FROM pg_constraint
             WHERE conrelid = to_regclass('public.appointments')
               AND contype = 'f'
               AND conname = 'appointments_dentist_id_fkey'
               AND confrelid = to_regclass('public.dentists')
               AND confdeltype = 'r'
               AND convalidated = TRUE)",
        'dentist records cannot be permanently deleted' => "SELECT EXISTS (
             SELECT 1 FROM pg_trigger
             WHERE tgrelid = to_regclass('public.dentists')
               AND tgname = 'dentists_prevent_delete'
               AND tgenabled <> 'D'
               AND NOT tgisinternal)",
        'dentist user accounts cannot be permanently deleted' => "SELECT EXISTS (
             SELECT 1 FROM pg_trigger
             WHERE tgrelid = to_regclass('public.users')
               AND tgname = 'users_prevent_dentist_delete'
               AND tgenabled <> 'D'
               AND NOT tgisinternal)",
    ];
}

/**
 * Run the catalog checks and print one line per item.
 *
 * @return int number of failed checks
 */
function runVerification(PDO $pdo): int
{
    $failures = 0;
    $total = 0;

    foreach (migrationChecks() as $label => $checkSql) {
        $total++;
        try {
            $value = $pdo->query($checkSql)->fetchColumn();
            $ok = ($value === true || $value === 1 || $value === '1' || $value === 't');
            $error = null;
        } catch (Throwable $e) {
            $ok = false;
            $error = $e->getMessage();
        }

        if ($ok) {
            echo '  [ OK ] ' . $label . PHP_EOL;
        } else {
            $failures++;
            echo '  [FAIL] ' . $label . ($error !== null ? ' -- ' . $error : '') . PHP_EOL;
        }
    }

    echo PHP_EOL . sprintf(
        '%d/%d checks passed%s',
        $total - $failures,
        $total,
        $failures === 0 ? '.' : ' -- schema does not match the migration.'
    ) . PHP_EOL;

    return $failures;
}

/**
 * Print a database error with the failing line from the migration file. The
 * whole file is sent as one script, so PostgreSQL's LINE numbers match the
 * file's line numbers.
 */
function reportSqlError(PDOException $e, string $file, string $sql): void
{
    fwrite(STDERR, PHP_EOL . 'Migration FAILED -- the transaction was rolled back, nothing was changed.' . PHP_EOL);
    fwrite(STDERR, 'File:     ' . $file . PHP_EOL);

    $sqlState = is_string($e->getCode()) ? $e->getCode() : '';
    $message = $e->getMessage();

    if ($sqlState !== '') {
        fwrite(STDERR, 'SQLSTATE: ' . $sqlState . PHP_EOL);
    }
    if (isset($e->errorInfo[1])) {
        fwrite(STDERR, 'Driver code: ' . $e->errorInfo[1] . PHP_EOL);
    }
    fwrite(STDERR, 'Message:  ' . $message . PHP_EOL);

    if (preg_match('/LINE (\d+):/', $message, $m) === 1) {
        $lineNo = (int) $m[1];
        $lines = preg_split("/\r\n|\n|\r/", $sql);
        $start = max(1, $lineNo - 3);
        $end = min(count($lines), $lineNo + 3);

        fwrite(STDERR, PHP_EOL . 'Context (' . $file . ', line ' . $lineNo . '):' . PHP_EOL);
        for ($i = $start; $i <= $end; $i++) {
            $marker = $i === $lineNo ? '>> ' : '   ';
            fwrite(STDERR, sprintf('%s%4d | %s%s', $marker, $i, $lines[$i - 1], PHP_EOL));
        }
    }
}

try {
    $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s;sslmode=%s', DB_HOST, DB_PORT, DB_NAME, DB_SSLMODE);
    // Optional libpq connection options (environment only, e.g. Neon SNI
    // endpoint=... or an isolated test search_path). Production leaves it unset.
    $pgsqlOptions = getenv('DB_PGSQL_OPTIONS');
    if (is_string($pgsqlOptions) && trim($pgsqlOptions) !== '') {
        $dsn .= ';options=' . trim($pgsqlOptions);
    }
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, 'Cannot connect to ' . DB_HOST . ':' . DB_PORT . '/' . DB_NAME . ': ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$serverVersion = (string) $pdo->query('SHOW server_version')->fetchColumn();
$databaseName = (string) $pdo->query('SELECT current_database()')->fetchColumn();

echo 'Target:   ' . DB_USER . '@' . DB_HOST . ':' . DB_PORT . '/' . $databaseName
    . ' (PostgreSQL ' . $serverVersion . ')' . PHP_EOL;

try {
    $pdo->exec("SET lock_timeout = '" . MIGRATION_LOCK_TIMEOUT . "'");
    $pdo->exec("SET statement_timeout = '" . MIGRATION_STATEMENT_TIMEOUT . "'");
} catch (PDOException $e) {
    fwrite(STDERR, 'Cannot set session timeouts: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

if ($verifyOnly) {
    echo 'Mode:     verify only (no statements executed)' . PHP_EOL . PHP_EOL;
} else {
    echo 'File:     ' . realpath($file) . PHP_EOL;
    echo 'SHA-256:  ' . hash('sha256', $sql) . PHP_EOL;
    echo 'Mode:     applying' . PHP_EOL . PHP_EOL;

    $startedAt = microtime(true);

    try {
        $pdo->exec($sql);
    } catch (Throwable $e) {
        // The file's own BEGIN/COMMIT means the failure aborted its transaction;
        // roll back explicitly so the connection is never left in aborted state.
        try {
            $pdo->exec('ROLLBACK');
        } catch (Throwable $rollbackError) {
            fwrite(STDERR, 'Note: ROLLBACK reported: ' . $rollbackError->getMessage() . PHP_EOL);
        }

        if ($e instanceof PDOException) {
            reportSqlError($e, $file, $sql);
        } else {
            fwrite(STDERR, PHP_EOL . 'Migration FAILED: ' . $e->getMessage() . PHP_EOL);
        }
        exit(1);
    }

    echo 'Applied in ' . number_format(microtime(true) - $startedAt, 2) . "s. Verifying..." . PHP_EOL . PHP_EOL;
}

$failed = runVerification($pdo);

if ($failed > 0) {
    fwrite(STDERR, PHP_EOL . 'Verification failed: ' . $failed . ' check(s) did not match the expected schema.' . PHP_EOL);
    if (!$verifyOnly) {
        fwrite(STDERR, 'The migration itself ran without an error; review the failing checks above.' . PHP_EOL);
    }
    exit(1);
}

exit(0);
