-- =====================================================================
-- Denthub Dental Clinic - Require an assigned dentist on active appointments
-- File: database/migration_require_dentist_and_booking_fixes.sql
--
-- Preflight:
--   Active appointments (pending / confirmed) with dentist_id IS NULL must be
--   resolved first by an Admin using Admin > View Appointment > Assign a Dentist.
--   This migration NEVER assigns, edits or deletes an existing appointment.
--   If any active unassigned row exists it raises an error and rolls back.
--
-- Historical completed / cancelled / no_show rows are not touched and may keep
-- dentist_id NULL.
--
-- Apply with:
--   php database/apply-migration.php database/migration_require_dentist_and_booking_fixes.sql
-- =====================================================================

BEGIN;

DO $$
DECLARE
    unassigned_count bigint := 0;
    sample_ids       text;
    constraint_def   text;
BEGIN
    -- Preflight: list and refuse if active unassigned appointments exist.
    SELECT count(*) INTO unassigned_count
    FROM public.appointments
    WHERE status IN ('pending', 'confirmed')
      AND dentist_id IS NULL;

    IF unassigned_count > 0 THEN
        SELECT string_agg(appointment_id::text, ', ' ORDER BY appointment_id)
          INTO sample_ids
        FROM (
            SELECT appointment_id
            FROM public.appointments
            WHERE status IN ('pending', 'confirmed')
              AND dentist_id IS NULL
            ORDER BY appointment_id
            LIMIT 10
        ) s;

        RAISE EXCEPTION
            'Cannot require a dentist on active appointments: % pending/confirmed appointment(s) have no assigned dentist (first ids: %).',
            unassigned_count, COALESCE(sample_ids, 'none')
            USING HINT = 'No appointment was changed. Use Admin > View Appointment > Assign a Dentist for each listed appointment, then re-run this migration.';
    END IF;

    -- Add the check constraint once; verify an existing one is the intended rule.
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conrelid = 'public.appointments'::regclass
          AND conname = 'appointments_active_requires_dentist'
    ) THEN
        ALTER TABLE public.appointments
            ADD CONSTRAINT appointments_active_requires_dentist
            CHECK (status NOT IN ('pending', 'confirmed') OR dentist_id IS NOT NULL);
        RAISE NOTICE 'Added appointments_active_requires_dentist check constraint.';
    ELSE
        SELECT pg_get_constraintdef(oid) INTO constraint_def
        FROM pg_constraint
        WHERE conrelid = 'public.appointments'::regclass
          AND conname = 'appointments_active_requires_dentist';

        IF constraint_def IS NULL
           OR position('dentist_id IS NOT NULL' in constraint_def) = 0
           OR position('pending' in constraint_def) = 0
           OR position('confirmed' in constraint_def) = 0 THEN
            RAISE EXCEPTION
                'Existing constraint appointments_active_requires_dentist does not match the required rule: %',
                COALESCE(constraint_def, '<missing>')
                USING HINT = 'Inspect and resolve the constraint manually. Nothing was changed.';
        END IF;
        RAISE NOTICE 'Constraint appointments_active_requires_dentist already present.';
    END IF;

    -- Post-check inside the same transaction.
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conrelid = 'public.appointments'::regclass
          AND contype = 'c'
          AND conname = 'appointments_active_requires_dentist'
          AND convalidated = TRUE
    ) THEN
        RAISE EXCEPTION 'Post-migration check failed: appointments_active_requires_dentist is missing or not validated.';
    END IF;

    SELECT count(*) INTO unassigned_count
    FROM public.appointments
    WHERE status IN ('pending', 'confirmed')
      AND dentist_id IS NULL;
    IF unassigned_count > 0 THEN
        RAISE EXCEPTION 'Post-migration check failed: active appointments without a dentist still exist.';
    END IF;

    RAISE NOTICE 'Post-migration self-check passed.';
END $$;

COMMIT;
