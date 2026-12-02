-- =====================================================================
-- Denthub Dental Clinic - Major Revision Migration
-- File: database/migration_major_revision_2026_12.sql
--
-- Repeatable: every statement is guarded, so running it twice is safe.
-- Additive: it does NOT delete or reset existing appointment/patient data,
-- and it no longer deletes duplicate rows (it refuses and tells you instead).
--
-- Design rules used throughout this file:
--   * Never swallow an error. Guarded blocks raise, so the whole
--     transaction aborts and nothing is half-applied.
--   * Never create something the database already has under another name
--     (the live database already carries `unique_dentist_service`), and
--     replace the day-scoped `appointments_no_overlap` instead of keeping it.
--   * Never destroy audit rows to satisfy a foreign key.
--
-- Apply with:
--   php database/apply-migration.php database/migration_major_revision_2026_12.sql
-- (or: psql "$DATABASE_URL" -f database/migration_major_revision_2026_12.sql)
-- =====================================================================

BEGIN;

-- ---------------------------------------------------------------------
-- 1. Notification center
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.notifications (
    notification_id      SERIAL PRIMARY KEY,
    recipient_user_id    INTEGER REFERENCES public.users(user_id) ON DELETE CASCADE,
    recipient_patient_id INTEGER REFERENCES public.patients(patient_id) ON DELETE CASCADE,
    type                 VARCHAR(50) NOT NULL,
    title                VARCHAR(150) NOT NULL,
    message              TEXT NOT NULL,
    appointment_id       INTEGER REFERENCES public.appointments(appointment_id) ON DELETE CASCADE,
    patient_id           INTEGER REFERENCES public.patients(patient_id) ON DELETE SET NULL,
    treatment_record_id  INTEGER,
    action_url           TEXT,
    is_read              BOOLEAN NOT NULL DEFAULT FALSE,
    read_at              TIMESTAMP,
    email_sent_at        TIMESTAMP,
    dedupe_key           VARCHAR(190),
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT notifications_recipient_check
        CHECK (recipient_user_id IS NOT NULL OR recipient_patient_id IS NOT NULL)
);

-- Delivery tracking: an attempt is recorded so a cron tick never retries/resends.
ALTER TABLE public.notifications ADD COLUMN IF NOT EXISTS email_attempted_at TIMESTAMP;

CREATE UNIQUE INDEX IF NOT EXISTS notifications_dedupe_key_key
    ON public.notifications (dedupe_key)
    WHERE dedupe_key IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_notifications_user_unread
    ON public.notifications (recipient_user_id, is_read, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_notifications_patient_unread
    ON public.notifications (recipient_patient_id, is_read, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_notifications_appointment
    ON public.notifications (appointment_id);

-- ---------------------------------------------------------------------
-- 2. Appointment history / audit trail
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.appointment_history (
    history_id        SERIAL PRIMARY KEY,
    appointment_id    INTEGER NOT NULL REFERENCES public.appointments(appointment_id) ON DELETE CASCADE,
    action            VARCHAR(50) NOT NULL,
    details           TEXT,
    actor_user_id     INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    actor_patient_id  INTEGER REFERENCES public.patients(patient_id) ON DELETE SET NULL,
    actor_name        VARCHAR(150),
    actor_role        VARCHAR(30),
    visibility        VARCHAR(20) NOT NULL DEFAULT 'staff',
    created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT appointment_history_visibility_check
        CHECK (visibility IN ('staff', 'patient'))
);

CREATE INDEX IF NOT EXISTS idx_appointment_history_appointment
    ON public.appointment_history (appointment_id, created_at);

-- History is append-only for the application, but PostgreSQL must still be
-- able to run its own FK maintenance when the actor account is deleted
-- (ON DELETE SET NULL issues an UPDATE). So the trigger blocks every change
-- except clearing actor_user_id / actor_patient_id; the actor's identity is
-- kept in actor_name / actor_role, so the trail stays readable.
CREATE OR REPLACE FUNCTION public.denthub_block_history_update() RETURNS trigger
    LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.history_id       IS DISTINCT FROM OLD.history_id
       OR NEW.appointment_id IS DISTINCT FROM OLD.appointment_id
       OR NEW.action         IS DISTINCT FROM OLD.action
       OR NEW.details        IS DISTINCT FROM OLD.details
       OR NEW.actor_name     IS DISTINCT FROM OLD.actor_name
       OR NEW.actor_role     IS DISTINCT FROM OLD.actor_role
       OR NEW.visibility     IS DISTINCT FROM OLD.visibility
       OR NEW.created_at     IS DISTINCT FROM OLD.created_at
       -- actor references may be cleared (FK SET NULL), never re-pointed or set
       OR (NEW.actor_user_id    IS DISTINCT FROM OLD.actor_user_id    AND NEW.actor_user_id    IS NOT NULL)
       OR (NEW.actor_patient_id IS DISTINCT FROM OLD.actor_patient_id AND NEW.actor_patient_id IS NOT NULL)
    THEN
        RAISE EXCEPTION 'appointment_history is append-only (history_id %)', OLD.history_id
            USING ERRCODE = 'restrict_violation';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS appointment_history_no_update ON public.appointment_history;
CREATE TRIGGER appointment_history_no_update
    BEFORE UPDATE ON public.appointment_history
    FOR EACH ROW EXECUTE FUNCTION public.denthub_block_history_update();

-- If an older version of this table used ON DELETE CASCADE for the actor
-- references, deleting a staff account would erase audit history. Re-point
-- those two foreign keys at ON DELETE SET NULL (idempotent, no data removed).
DO $$
DECLARE
    fk           record;
    user_ok      boolean := false;
    patient_ok   boolean := false;
BEGIN
    FOR fk IN
        SELECT c.conname, pg_get_constraintdef(c.oid) AS def
        FROM pg_constraint c
        WHERE c.conrelid = 'public.appointment_history'::regclass
          AND c.contype = 'f'
          AND (pg_get_constraintdef(c.oid) ILIKE '%actor_user_id%'
               OR pg_get_constraintdef(c.oid) ILIKE '%actor_patient_id%')
    LOOP
        IF fk.def ILIKE '%actor_user_id%' THEN
            IF fk.def ILIKE '%ON DELETE SET NULL%' THEN
                user_ok := true;
            ELSE
                EXECUTE format('ALTER TABLE public.appointment_history DROP CONSTRAINT %I', fk.conname);
                RAISE NOTICE 'Dropped % (%) so audit rows survive account deletion.', fk.conname, fk.def;
            END IF;
        ELSIF fk.def ILIKE '%actor_patient_id%' THEN
            IF fk.def ILIKE '%ON DELETE SET NULL%' THEN
                patient_ok := true;
            ELSE
                EXECUTE format('ALTER TABLE public.appointment_history DROP CONSTRAINT %I', fk.conname);
                RAISE NOTICE 'Dropped % (%) so audit rows survive patient deletion.', fk.conname, fk.def;
            END IF;
        END IF;
    END LOOP;

    IF NOT user_ok THEN
        ALTER TABLE public.appointment_history
            ADD CONSTRAINT appointment_history_actor_user_id_fkey
            FOREIGN KEY (actor_user_id) REFERENCES public.users(user_id) ON DELETE SET NULL;
        RAISE NOTICE 'Added appointment_history_actor_user_id_fkey (ON DELETE SET NULL).';
    END IF;

    IF NOT patient_ok THEN
        ALTER TABLE public.appointment_history
            ADD CONSTRAINT appointment_history_actor_patient_id_fkey
            FOREIGN KEY (actor_patient_id) REFERENCES public.patients(patient_id) ON DELETE SET NULL;
        RAISE NOTICE 'Added appointment_history_actor_patient_id_fkey (ON DELETE SET NULL).';
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 3. Treatment / procedure records
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS public.treatment_records (
    record_id           SERIAL PRIMARY KEY,
    appointment_id      INTEGER REFERENCES public.appointments(appointment_id) ON DELETE SET NULL,
    patient_id          INTEGER NOT NULL REFERENCES public.patients(patient_id) ON DELETE CASCADE,
    dentist_id          INTEGER REFERENCES public.dentists(dentist_id) ON DELETE SET NULL,
    branch_id           INTEGER NOT NULL REFERENCES public.branches(branch_id),
    service_id          INTEGER REFERENCES public.services(service_id) ON DELETE SET NULL,
    service_name        VARCHAR(150) NOT NULL,
    treatment_details   TEXT NOT NULL,
    notes               TEXT,
    follow_up_date      DATE,
    created_by_user_id  INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    created_by_role     VARCHAR(30),
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_deleted          BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by_user_id  INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_treatment_records_patient
    ON public.treatment_records (patient_id, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_treatment_records_appointment
    ON public.treatment_records (appointment_id);

CREATE INDEX IF NOT EXISTS idx_treatment_records_branch
    ON public.treatment_records (branch_id, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_treatment_records_follow_up
    ON public.treatment_records (follow_up_date)
    WHERE follow_up_date IS NOT NULL AND is_deleted = FALSE;

-- Image metadata + bytes. Bytes are stored in PostgreSQL on purpose: the
-- application runs on Render with an ephemeral filesystem and no object
-- storage is configured, so the database is the only durable, private store.
-- Images are served only through an authenticated PHP endpoint.
CREATE TABLE IF NOT EXISTS public.treatment_record_images (
    image_id            SERIAL PRIMARY KEY,
    record_id           INTEGER NOT NULL REFERENCES public.treatment_records(record_id) ON DELETE CASCADE,
    image_kind          VARCHAR(10) NOT NULL,
    original_name       VARCHAR(255),
    mime_type           VARCHAR(100) NOT NULL,
    file_size           INTEGER NOT NULL,
    width               INTEGER,
    height              INTEGER,
    image_data          BYTEA NOT NULL,
    uploaded_by_user_id INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_deleted          BOOLEAN NOT NULL DEFAULT FALSE,
    deleted_at          TIMESTAMP,
    deleted_by_user_id  INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    CONSTRAINT treatment_record_images_kind_check CHECK (image_kind IN ('before', 'after'))
);

CREATE INDEX IF NOT EXISTS idx_treatment_images_record
    ON public.treatment_record_images (record_id, image_kind, created_at);

-- ---------------------------------------------------------------------
-- 4. Deletion approval workflow
-- ---------------------------------------------------------------------
-- requested_by_user_id is nullable on purpose: a deletion request is part of
-- the audit trail, so deleting the requester's account must not delete it.
CREATE TABLE IF NOT EXISTS public.deletion_requests (
    request_id            SERIAL PRIMARY KEY,
    record_type           VARCHAR(20) NOT NULL,
    record_id             INTEGER NOT NULL,
    requested_by_user_id  INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    reason                TEXT,
    status                VARCHAR(20) NOT NULL DEFAULT 'pending',
    reviewed_by_user_id   INTEGER REFERENCES public.users(user_id) ON DELETE SET NULL,
    reviewed_at           TIMESTAMP,
    review_notes          TEXT,
    created_at            TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT deletion_requests_type_check CHECK (record_type IN ('treatment_record', 'treatment_image')),
    CONSTRAINT deletion_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected'))
);

CREATE UNIQUE INDEX IF NOT EXISTS deletion_requests_one_pending
    ON public.deletion_requests (record_type, record_id)
    WHERE status = 'pending';

CREATE INDEX IF NOT EXISTS idx_deletion_requests_status
    ON public.deletion_requests (status, created_at DESC);

-- Reconcile an older CASCADE / NOT NULL definition (created by an earlier
-- version of this migration) without touching any request row.
ALTER TABLE public.deletion_requests ALTER COLUMN requested_by_user_id DROP NOT NULL;

DO $$
DECLARE
    fk       record;
    has_null boolean := false;
BEGIN
    FOR fk IN
        SELECT c.conname, pg_get_constraintdef(c.oid) AS def
        FROM pg_constraint c
        WHERE c.conrelid = 'public.deletion_requests'::regclass
          AND c.contype = 'f'
          AND pg_get_constraintdef(c.oid) ILIKE '%requested_by_user_id%'
    LOOP
        IF fk.def ILIKE '%ON DELETE SET NULL%' THEN
            has_null := true;
        ELSE
            EXECUTE format('ALTER TABLE public.deletion_requests DROP CONSTRAINT %I', fk.conname);
            RAISE NOTICE 'Dropped % (%) so approved/rejected requests survive account deletion.',
                fk.conname, fk.def;
        END IF;
    END LOOP;

    IF NOT has_null THEN
        ALTER TABLE public.deletion_requests
            ADD CONSTRAINT deletion_requests_requested_by_fkey
            FOREIGN KEY (requested_by_user_id) REFERENCES public.users(user_id) ON DELETE SET NULL;
        RAISE NOTICE 'Added deletion_requests_requested_by_fkey (ON DELETE SET NULL).';
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 5. Dentist service mastery: keep one row per dentist/service, link all
--    active services. No row is deleted here: the database already has a
--    unique key on (dentist_id, service_id) and, if it does not, duplicate
--    rows have to be merged deliberately by an operator.
-- ---------------------------------------------------------------------
DO $$
DECLARE
    existing_index text;
    duplicate_pairs bigint;
BEGIN
    SELECT ci.relname INTO existing_index
    FROM pg_index i
    JOIN pg_class ci ON ci.oid = i.indexrelid
    WHERE i.indrelid = 'public.dentist_service_mastery'::regclass
      AND i.indisunique
      AND i.indnkeyatts = 2
      AND (pg_get_indexdef(i.indexrelid) ILIKE '%(dentist_id, service_id)%'
           OR pg_get_indexdef(i.indexrelid) ILIKE '%(service_id, dentist_id)%')
    ORDER BY ci.relname
    LIMIT 1;

    IF existing_index IS NOT NULL THEN
        RAISE NOTICE 'Reusing unique index "%.%" for dentist/service pairs; no duplicate index created.',
            'public.dentist_service_mastery', existing_index;
    ELSE
        SELECT count(*) INTO duplicate_pairs
        FROM (
            SELECT 1
            FROM public.dentist_service_mastery
            GROUP BY dentist_id, service_id
            HAVING count(*) > 1
        ) d;

        IF duplicate_pairs > 0 THEN
            RAISE EXCEPTION
                'Cannot make dentist_service_mastery unique: % duplicate dentist/service pair(s) exist.', duplicate_pairs
                USING HINT = 'Inspect with: SELECT dentist_id, service_id, count(*) FROM public.dentist_service_mastery GROUP BY 1, 2 HAVING count(*) > 1;';
        END IF;

        CREATE UNIQUE INDEX dentist_service_mastery_unique
            ON public.dentist_service_mastery (dentist_id, service_id);
        RAISE NOTICE 'Created dentist_service_mastery_unique (dentist_id, service_id).';
    END IF;
END $$;

INSERT INTO public.dentist_service_mastery (dentist_id, service_id)
SELECT d.dentist_id, s.service_id
FROM public.dentists d
CROSS JOIN public.services s
WHERE s.is_active = TRUE
ON CONFLICT (dentist_id, service_id) DO NOTHING;

-- ---------------------------------------------------------------------
-- 6. Appointments: faster range/overlap lookups and a hard overlap guard
-- ---------------------------------------------------------------------
CREATE INDEX IF NOT EXISTS idx_appointments_dentist_date_time
    ON public.appointments (dentist_id, appointment_date, appointment_time);

CREATE INDEX IF NOT EXISTS idx_appointments_branch_date_time
    ON public.appointments (branch_id, appointment_date, appointment_time);

-- The existing unique index only blocks an identical start time. A GiST
-- exclusion constraint blocks any overlapping active appointment for the same
-- dentist, even when two requests arrive at the same moment.
--
-- The guard is decided on ABSOLUTE timestamps, so it also covers appointments
-- that run past midnight.
--
-- An older guard, `appointments_no_overlap`, compared `appointment_date WITH =`
-- plus a fixed `'2000-01-01'` anchor, i.e. time-of-day only inside one calendar
-- date. It let a 23:30 appointment of 90 minutes collide with a 00:15 one on the
-- next day, and it rejected two harmless same-date appointments where the early
-- one can never reach the late one. That exact shape is detected, dropped and
-- replaced below; the shape is matched on its definition, never on its name.
--
-- Any other exclusion constraint on public.appointments that takes part in range
-- overlap (`&&`) and is neither the known legacy shape nor the intended shape
-- aborts the migration: nothing is dropped on a guess.
--
-- Recognition is structural, not a search for fragments:
--   * the access method must be GiST (pg_class.relam -> pg_am.amname);
--   * key 1 must be the column `dentist_id` (pg_constraint.conkey ->
--     pg_attribute.attname) with the `=` exclusion operator, and key 2 must be
--     an expression (conkey = 0) with `&&`, taken from pg_constraint.conexclop;
--   * the complete definition from pg_get_constraintdef() must equal one of the
--     accepted renderings of one fixed expected definition. Both sides are
--     reduced to their ordered token stream - every quoted literal or quoted
--     identifier is one token, every run of other non-space text is one token -
--     concatenated back together, which discards whitespace only. Letter case,
--     parentheses, casts and the exact contents of every literal survive, so
--     'PENDING' can never satisfy 'pending' and
--     (a + b) + c can never satisfy a + (b + c). Equality of the whole rendered
--     definition is what pins the exact tsrange expression
--     (appointment_date + appointment_time,
--     GREATEST(COALESCE(duration_minutes, 30), 1), '[)'), the status predicate
--     and the absence of any appointment_date equality element or '2000-01-01'
--     anchor; the three structural tests above make sure the comparison cannot
--     be satisfied by an expression bolted onto a different key layout. The
--     '[)' bound is asserted on the raw definition as well.
--
--     The status predicate has two rendered forms, and they are the only
--     difference a constraint's history can make: created from
--     `status IN (...)` it renders ANY ((ARRAY['pending'...])::text[]), and
--     restored from a dump of that rendering it comes back as
--     ANY (ARRAY[('pending'...)::text, ...]). Both are accepted verbatim for
--     each guard, so a dump/restore cycle does not make this migration reject
--     the guard it wrote itself.
--
-- The pre-flight overlap scan runs ALWAYS, before any constraint is touched, so
-- a database whose legacy guard merely hid the problem is still checked. It uses
-- the intended semantics exactly (absolute ranges, no date window) and never
-- changes an appointment.
DO $$
DECLARE
    con             record;
    def_canon       text;
    canon_text      text;
    intended_canons text[];
    legacy_canons   text[];
    predicates      text[];
    i               integer;
    nkeys           integer;
    key1_col        text;
    key2_col        text;
    key1_op         text;
    key2_op         text;
    key3_op         text;
    is_gist         boolean;
    is_intended     boolean;
    is_legacy       boolean;
    intended_ok     boolean := false;
    legacy_name     text;
    overlap_pairs   bigint;
    sample_pairs    text;
    -- One quoted literal, one quoted identifier, or one run of other
    -- non-space text. Every definition comparison in this block reduces both
    -- sides with this one pattern.
    token_pattern   constant text := $re$'(?:[^']|'')*'|"(?:[^"]|"")*"|\S+$re$;
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'btree_gist') THEN
        RAISE EXCEPTION 'Cannot enforce the appointment overlap guard: extension btree_gist is not installed.'
            USING HINT = 'Run: CREATE EXTENSION IF NOT EXISTS btree_gist; then re-run this migration.';
    END IF;

    -- The guard bodies this file accepts, written the way PostgreSQL renders
    -- them through pg_get_constraintdef(), then reduced exactly like a stored
    -- definition: tokenise with token_pattern and concatenate the tokens, so
    -- only whitespace is discarded. Case, parentheses, casts, operators and the
    -- contents of every literal (including the '[)' bound and both status
    -- strings) have to survive that reduction unchanged.
    --
    -- Two renderings of the status predicate exist for the same constraint, and
    -- they are the only difference its creation history can make: a constraint
    -- created from `status IN (...)` renders
    --     ANY ((ARRAY['pending'::character varying, ...])::text[])
    -- while the same constraint restored from a dump of that rendering comes
    -- back as
    --     ANY (ARRAY[('pending'::character varying)::text, ...])
    -- Both describe the identical check, so both are listed verbatim below; no
    -- other difference is tolerated.
    predicates := ARRAY[
        $p$WHERE ((((status)::text = ANY ((ARRAY['pending'::character varying, 'confirmed'::character varying])::text[])) AND (dentist_id IS NOT NULL)))$p$,
        $p$WHERE ((((status)::text = ANY (ARRAY[('pending'::character varying)::text, ('confirmed'::character varying)::text])) AND (dentist_id IS NOT NULL)))$p$
    ];

    intended_canons := ARRAY[]::text[];
    legacy_canons   := ARRAY[]::text[];

    FOR i IN 1 .. array_length(predicates, 1) LOOP
        SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
          INTO canon_text
          FROM regexp_matches(
                $def$EXCLUDE USING gist (
                        dentist_id WITH =,
                        tsrange((appointment_date + appointment_time),
                                ((appointment_date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                                '[)'::text) WITH &&
                    )$def$ || ' ' || predicates[i],
                token_pattern, 'g') WITH ORDINALITY AS m(arr, ord);
        intended_canons[i] := canon_text;

        -- Verbatim definition of the old day-scoped guard, as dumped by
        -- pg_dump 17.x into backup_2026-12-01_20-07-34.sql.
        SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
          INTO canon_text
          FROM regexp_matches(
                $def$EXCLUDE USING gist (
                        dentist_id WITH =,
                        appointment_date WITH =,
                        tsrange(('2000-01-01'::date + appointment_time),
                                (('2000-01-01'::date + appointment_time) + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1))),
                                '[)'::text) WITH &&
                    )$def$ || ' ' || predicates[i],
                token_pattern, 'g') WITH ORDINALITY AS m(arr, ord);
        legacy_canons[i] := canon_text;
    END LOOP;

    -- Classify every exclusion constraint on appointments: catalog structure
    -- first, then the complete definition.
    FOR con IN
        SELECT c.conname,
               c.conrelid,
               c.conindid,
               c.conkey,
               c.conexclop,
               pg_get_constraintdef(c.oid) AS def
        FROM pg_constraint c
        WHERE c.conrelid = 'public.appointments'::regclass
          AND c.contype = 'x'
        ORDER BY c.conname
    LOOP
        -- Same reduction as the expected definitions above: whitespace is
        -- ignored, everything else - case, parentheses, operators, casts,
        -- literal contents - is compared unchanged.
        SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
          INTO def_canon
          FROM regexp_matches(con.def, token_pattern, 'g')
               WITH ORDINALITY AS m(arr, ord);

        is_gist := EXISTS (
            SELECT 1
            FROM pg_class i
            JOIN pg_am am ON am.oid = i.relam
            WHERE i.oid = con.conindid
              AND am.amname = 'gist'
        );

        nkeys    := COALESCE(array_length(con.conkey, 1), 0);
        key1_col := CASE WHEN nkeys >= 1 AND con.conkey[1] > 0 THEN
                         (SELECT a.attname FROM pg_attribute a
                           WHERE a.attrelid = con.conrelid AND a.attnum = con.conkey[1])
                     END;
        key2_col := CASE WHEN nkeys >= 2 AND con.conkey[2] > 0 THEN
                         (SELECT a.attname FROM pg_attribute a
                           WHERE a.attrelid = con.conrelid AND a.attnum = con.conkey[2])
                     END;
        key1_op  := (SELECT o.oprname FROM pg_operator o WHERE o.oid = con.conexclop[1]);
        key2_op  := (SELECT o.oprname FROM pg_operator o WHERE o.oid = con.conexclop[2]);
        key3_op  := (SELECT o.oprname FROM pg_operator o WHERE o.oid = con.conexclop[3]);

        -- No range overlap operator: not an overlap guard, leave it alone.
        IF strpos(con.def, '&&') = 0 THEN
            RAISE NOTICE 'Leaving unrelated exclusion constraint "%" untouched.', con.conname;
            CONTINUE;
        END IF;

        -- Intended guard: GiST, exactly two keys, key 1 is dentist_id WITH =,
        -- key 2 is an expression WITH &&, and the whole definition is the
        -- absolute-timestamp guard above (which also rules out an
        -- appointment_date equality element and the '2000-01-01' anchor).
        is_intended := is_gist
            AND nkeys = 2
            AND key1_col = 'dentist_id'
            AND key1_op = '='
            AND con.conkey[2] = 0
            AND key2_op = '&&'
            AND strpos(con.def, '''[)''') > 0
            AND def_canon = ANY (intended_canons);

        -- Legacy guard: GiST, three keys (dentist_id WITH =, appointment_date
        -- WITH =, anchored tsrange WITH &&) and the exact definition from the
        -- 2026-12-01 dump, so it cannot be confused with anything else.
        is_legacy := is_gist
            AND nkeys = 3
            AND key1_col = 'dentist_id'
            AND key1_op = '='
            AND key2_col = 'appointment_date'
            AND key2_op = '='
            AND con.conkey[3] = 0
            AND key3_op = '&&'
            AND strpos(con.def, '''[)''') > 0
            AND def_canon = ANY (legacy_canons);

        IF is_intended THEN
            intended_ok := true;
            RAISE NOTICE 'Keeping appointment overlap guard "%": %', con.conname, con.def;
        ELSIF is_legacy THEN
            IF legacy_name IS NOT NULL THEN
                RAISE EXCEPTION
                    'Two legacy day-scoped appointment overlap constraints found ("%" and "%"); refusing to guess which one to replace.', legacy_name, con.conname
                    USING HINT = 'Drop one of them manually, then re-run this migration. Nothing has been changed.';
            END IF;
            legacy_name := con.conname;
            RAISE NOTICE 'Found legacy day-scoped overlap constraint "%": %', con.conname, con.def;
        ELSE
            RAISE EXCEPTION
                'Unexpected exclusion constraint "%" on public.appointments: %', con.conname, con.def
                USING HINT = 'It takes part in range overlap (&&) but matches neither the known legacy day-scoped guard nor the intended absolute-timestamp guard. Nothing was dropped or added. Inspect it, decide whether it is still needed, then re-run.';
        END IF;
    END LOOP;

    -- Pre-flight, always, with the exact intended semantics: absolute timestamp
    -- ranges, every active pair, no date window. Each pair is counted once
    -- (b.appointment_id > a.appointment_id) and up to ten pairs are reported.
    SELECT max(total), string_agg(pair, ', ' ORDER BY pair)
      INTO overlap_pairs, sample_pairs
    FROM (
        SELECT a.appointment_id || '/' || b.appointment_id AS pair,
               count(*) OVER () AS total
        FROM public.appointments a
        JOIN public.appointments b
          ON b.dentist_id = a.dentist_id
         AND b.appointment_id > a.appointment_id
         AND b.status IN ('pending', 'confirmed')
         AND tsrange(
                 b.appointment_date + b.appointment_time,
                 b.appointment_date + b.appointment_time
                     + make_interval(mins => GREATEST(COALESCE(b.duration_minutes, 30), 1)),
                 '[)')
             && tsrange(
                 a.appointment_date + a.appointment_time,
                 a.appointment_date + a.appointment_time
                     + make_interval(mins => GREATEST(COALESCE(a.duration_minutes, 30), 1)),
                 '[)')
        WHERE a.status IN ('pending', 'confirmed')
          AND a.dentist_id IS NOT NULL
        ORDER BY a.appointment_id, b.appointment_id
        LIMIT 10
    ) s;

    IF COALESCE(overlap_pairs, 0) > 0 THEN
        RAISE EXCEPTION
            'Cannot enforce the appointment overlap guard: % overlapping active appointment pair(s) already exist (appointment ids, first pairs: %).',
            overlap_pairs, COALESCE(sample_pairs, 'none reported')
            USING HINT = 'No appointment was changed. Cancel or reschedule one appointment of each pair, then re-run this migration. To list every pair: SELECT a.appointment_id AS keep_id, b.appointment_id AS conflict_id, a.dentist_id, a.appointment_date, a.appointment_time FROM public.appointments a JOIN public.appointments b ON b.dentist_id = a.dentist_id AND b.appointment_id > a.appointment_id AND b.status IN (''pending'',''confirmed'') AND tsrange(b.appointment_date + b.appointment_time, b.appointment_date + b.appointment_time + make_interval(mins => GREATEST(COALESCE(b.duration_minutes,30),1)), ''[)'') && tsrange(a.appointment_date + a.appointment_time, a.appointment_date + a.appointment_time + make_interval(mins => GREATEST(COALESCE(a.duration_minutes,30),1)), ''[)'') WHERE a.status IN (''pending'',''confirmed'') AND a.dentist_id IS NOT NULL ORDER BY 1,2;';
    END IF;

    IF NOT intended_ok THEN
        IF EXISTS (
            SELECT 1 FROM pg_constraint
            WHERE conrelid = 'public.appointments'::regclass
              AND conname = 'appointments_no_dentist_overlap'
        ) THEN
            RAISE EXCEPTION 'Cannot add appointments_no_dentist_overlap: a constraint with that name already exists but is not the intended guard.'
                USING HINT = 'Inspect it with \d public.appointments and resolve it manually. Nothing has been changed.';
        END IF;

        IF legacy_name IS NOT NULL THEN
            EXECUTE format('ALTER TABLE public.appointments DROP CONSTRAINT %I', legacy_name);
            RAISE NOTICE 'Dropped legacy day-scoped overlap constraint "%".', legacy_name;
        END IF;

        ALTER TABLE public.appointments
            ADD CONSTRAINT appointments_no_dentist_overlap
            EXCLUDE USING gist (
                dentist_id WITH =,
                tsrange(
                    appointment_date + appointment_time,
                    appointment_date + appointment_time
                        + make_interval(mins => GREATEST(COALESCE(duration_minutes, 30), 1)),
                    '[)'
                ) WITH &&
            )
            WHERE (status IN ('pending', 'confirmed') AND dentist_id IS NOT NULL);

        -- Re-read what the server actually stored and compare it with the
        -- expected definition, so a shape this file did not intend is reported
        -- here instead of surviving until the verification step.
        SELECT (SELECT string_agg(m.arr[1], '' ORDER BY m.ord)
                  FROM regexp_matches(pg_get_constraintdef(c.oid), token_pattern, 'g')
                       WITH ORDINALITY AS m(arr, ord))
          INTO def_canon
          FROM pg_constraint c
         WHERE c.conrelid = 'public.appointments'::regclass
           AND c.conname = 'appointments_no_dentist_overlap';

        IF def_canon IS NULL OR NOT (def_canon = ANY (intended_canons)) THEN
            RAISE EXCEPTION
                'appointments_no_dentist_overlap was created with a definition this migration does not expect: %',
                (SELECT pg_get_constraintdef(c.oid) FROM pg_constraint c
                  WHERE c.conrelid = 'public.appointments'::regclass
                    AND c.conname = 'appointments_no_dentist_overlap')
                USING HINT = 'Nothing is committed: the transaction rolls back. Do not edit the constraint by hand; report the definition above, because the expected text in this block has to be aligned with this PostgreSQL version.';
        END IF;

        RAISE NOTICE 'Added appointments_no_dentist_overlap (absolute timestamp ranges).';
    ELSIF legacy_name IS NOT NULL THEN
        -- The intended guard was already in place, but the day-scoped one still
        -- rejects legitimate bookings; it is superseded and removed.
        EXECUTE format('ALTER TABLE public.appointments DROP CONSTRAINT %I', legacy_name);
        RAISE NOTICE 'Dropped legacy day-scoped overlap constraint "%" (superseded).', legacy_name;
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 7. Role support for receptionist
-- ---------------------------------------------------------------------
-- Reconciles an existing users_role_check (or any role-enumerating check on
-- the same column, whatever its name) instead of only testing for the name:
-- a check that still lists four roles would reject the receptionist role.
DO $$
DECLARE
    role_type  text;
    conflicting record;
    adequate   boolean := false;
    unexpected text;
BEGIN
    SELECT format_type(a.atttypid, a.atttypmod) INTO role_type
    FROM pg_attribute a
    WHERE a.attrelid = 'public.users'::regclass
      AND a.attname = 'role'
      AND NOT a.attisdropped;

    IF role_type IS NULL THEN
        RAISE EXCEPTION 'public.users.role does not exist; cannot enable the receptionist role.';
    END IF;

    SELECT string_agg(DISTINCT role, ', ' ORDER BY role) INTO unexpected
    FROM public.users
    WHERE role IS NOT NULL
      AND role NOT IN ('admin', 'dentist', 'staff', 'receptionist', 'patient');

    IF unexpected IS NOT NULL THEN
        RAISE EXCEPTION 'public.users holds role value(s) the new rule would reject: %', unexpected
            USING HINT = 'Map those rows to a supported role before re-running this migration.';
    END IF;

    FOR conflicting IN
        SELECT c.conname, pg_get_constraintdef(c.oid) AS def
        FROM pg_constraint c
        WHERE c.conrelid = 'public.users'::regclass
          AND c.contype = 'c'
          AND (c.conname = 'users_role_check'
               OR (pg_get_constraintdef(c.oid) ILIKE '%role%'
                   AND pg_get_constraintdef(c.oid) ILIKE '%ANY%'
                   AND pg_get_constraintdef(c.oid) ILIKE '%ARRAY%'))
    LOOP
        IF conflicting.def ILIKE '%''admin''%'
           AND conflicting.def ILIKE '%''dentist''%'
           AND conflicting.def ILIKE '%''staff''%'
           AND conflicting.def ILIKE '%''receptionist''%'
           AND conflicting.def ILIKE '%''patient''%' THEN
            adequate := true;
            RAISE NOTICE 'Role rule "%" already permits every supported role; leaving it untouched.',
                conflicting.conname;
        ELSE
            EXECUTE format('ALTER TABLE public.users DROP CONSTRAINT %I', conflicting.conname);
            RAISE NOTICE 'Dropped outdated role rule "%": %', conflicting.conname, conflicting.def;
        END IF;
    END LOOP;

    IF NOT adequate THEN
        ALTER TABLE public.users
            ADD CONSTRAINT users_role_check
            CHECK (role IN ('admin', 'dentist', 'staff', 'receptionist', 'patient'));
        RAISE NOTICE 'Added users_role_check (admin, dentist, staff, receptionist, patient).';
    END IF;
END $$;

-- ---------------------------------------------------------------------
-- 8. Post-migration self-check (inside the transaction: anything missing
--    aborts the whole migration instead of leaving a half-applied schema)
-- ---------------------------------------------------------------------
DO $$
DECLARE
    missing text[] := ARRAY[]::text[];
BEGIN
    IF to_regclass('public.notifications') IS NULL THEN
        missing := missing || 'table public.notifications';
    END IF;
    IF to_regclass('public.appointment_history') IS NULL THEN
        missing := missing || 'table public.appointment_history';
    END IF;
    IF to_regclass('public.treatment_records') IS NULL THEN
        missing := missing || 'table public.treatment_records';
    END IF;
    IF to_regclass('public.treatment_record_images') IS NULL THEN
        missing := missing || 'table public.treatment_record_images';
    END IF;
    IF to_regclass('public.deletion_requests') IS NULL THEN
        missing := missing || 'table public.deletion_requests';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'notifications'
          AND column_name = 'email_attempted_at'
    ) THEN
        missing := missing || 'column public.notifications.email_attempted_at';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_index i
        JOIN pg_class ci ON ci.oid = i.indexrelid
        WHERE i.indrelid = 'public.notifications'::regclass
          AND ci.relname = 'notifications_dedupe_key_key'
          AND i.indisunique
    ) THEN
        missing := missing || 'unique index public.notifications_dedupe_key_key';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_trigger
        WHERE tgrelid = 'public.appointment_history'::regclass
          AND tgname = 'appointment_history_no_update'
          AND tgenabled <> 'D'
    ) THEN
        missing := missing || 'trigger appointment_history_no_update';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.appointments'::regclass
          AND contype = 'x'
          AND pg_get_constraintdef(oid) ILIKE '%&&%'
          AND pg_get_constraintdef(oid) ILIKE '%dentist_id%'
    ) THEN
        missing := missing || 'appointment overlap exclusion constraint';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.users'::regclass
          AND contype = 'c'
          AND pg_get_constraintdef(oid) ILIKE '%''receptionist''%'
    ) THEN
        missing := missing || 'users role check permitting receptionist';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_index i
        WHERE i.indrelid = 'public.dentist_service_mastery'::regclass
          AND i.indisunique
          AND i.indnkeyatts = 2
          AND (pg_get_indexdef(i.indexrelid) ILIKE '%(dentist_id, service_id)%'
               OR pg_get_indexdef(i.indexrelid) ILIKE '%(service_id, dentist_id)%')
    ) THEN
        missing := missing || 'unique dentist/service index on dentist_service_mastery';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'public.deletion_requests'::regclass
          AND contype = 'f'
          AND pg_get_constraintdef(oid) ILIKE '%requested_by_user_id%'
          AND pg_get_constraintdef(oid) ILIKE '%ON DELETE SET NULL%'
    ) THEN
        missing := missing || 'deletion_requests.requested_by_user_id ON DELETE SET NULL';
    END IF;

    IF array_length(missing, 1) IS NOT NULL THEN
        RAISE EXCEPTION 'Post-migration self-check failed. Missing: %', array_to_string(missing, '; ');
    END IF;

    RAISE NOTICE 'Post-migration self-check passed.';
END $$;

COMMIT;
