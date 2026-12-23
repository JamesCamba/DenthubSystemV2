-- =====================================================================
-- Denthub Dental Clinic - Protect dentist accounts and appointment history
-- File: database/migration_protect_dentist_accounts.sql
--
-- Changes:
--   1. appointments_dentist_id_fkey: ON DELETE SET NULL -> ON DELETE RESTRICT
--      so deleting a dentist can never silently erase an appointment's
--      dentist relationship.
--   2. BEFORE DELETE triggers on dentists and on users (role = 'dentist')
--      that reject permanent deletion of a dentist account.
--
-- No existing row is changed or deleted. Deactivation uses is_active and
-- does not touch the dentist row or any appointment.
--
-- Apply with:
--   php database/apply-migration.php database/migration_protect_dentist_accounts.sql
-- =====================================================================

BEGIN;

-- One function for both triggers. On public.users it only blocks rows whose
-- role is 'dentist'; on public.dentists it always blocks deletion. to_jsonb
-- avoids referencing a column that does not exist on the other table.
CREATE OR REPLACE FUNCTION public.prevent_dentist_account_delete()
RETURNS trigger
LANGUAGE plpgsql
AS $$
BEGIN
    IF TG_TABLE_NAME = 'users' AND COALESCE(to_jsonb(OLD)->>'role', '') <> 'dentist' THEN
        RETURN OLD;
    END IF;
    RAISE EXCEPTION 'Dentist accounts cannot be deleted. Deactivate the account instead.'
        USING ERRCODE = 'check_violation';
END;
$$;

DO $$
DECLARE
    fk record;
BEGIN
    -- Preflight: inspect the exact existing foreign key before touching it.
    SELECT c.oid, c.confdeltype, c.confrelid, c.convalidated,
           pg_get_constraintdef(c.oid) AS def
      INTO fk
      FROM pg_constraint c
     WHERE c.conrelid = 'public.appointments'::regclass
       AND c.contype = 'f'
       AND c.conname = 'appointments_dentist_id_fkey';

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Foreign key appointments_dentist_id_fkey was not found on public.appointments.'
            USING HINT = 'Inspect pg_constraint on public.appointments before applying this migration. Nothing was changed.';
    END IF;

    IF fk.confrelid <> 'public.dentists'::regclass
       OR fk.def NOT ILIKE 'FOREIGN KEY (dentist_id) REFERENCES dentists(dentist_id)%' THEN
        RAISE EXCEPTION 'appointments_dentist_id_fkey is not the expected dentist_id foreign key: %', fk.def
            USING HINT = 'Inspect the constraint manually. Nothing was changed.';
    END IF;

    IF fk.confdeltype = 'r' THEN
        RAISE NOTICE 'appointments_dentist_id_fkey already uses ON DELETE RESTRICT.';
    ELSE
        EXECUTE 'ALTER TABLE public.appointments DROP CONSTRAINT appointments_dentist_id_fkey';
        ALTER TABLE public.appointments
            ADD CONSTRAINT appointments_dentist_id_fkey
            FOREIGN KEY (dentist_id)
            REFERENCES public.dentists(dentist_id)
            ON DELETE RESTRICT;
        RAISE NOTICE 'Changed appointments_dentist_id_fkey from "%" to ON DELETE RESTRICT.', fk.def;
    END IF;

    IF NOT EXISTS (
        SELECT 1
          FROM pg_constraint c
         WHERE c.conrelid = 'public.appointments'::regclass
           AND c.contype = 'f'
           AND c.conname = 'appointments_dentist_id_fkey'
           AND c.confrelid = 'public.dentists'::regclass
           AND c.confdeltype = 'r'
           AND c.convalidated
    ) THEN
        RAISE EXCEPTION 'Post-change check failed: appointments_dentist_id_fkey is not a validated ON DELETE RESTRICT foreign key.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
          FROM pg_trigger
         WHERE tgrelid = 'public.dentists'::regclass
           AND tgname = 'dentists_prevent_delete'
           AND NOT tgisinternal
    ) THEN
        CREATE TRIGGER dentists_prevent_delete
            BEFORE DELETE ON public.dentists
            FOR EACH ROW
            EXECUTE FUNCTION public.prevent_dentist_account_delete();
        RAISE NOTICE 'Added dentists_prevent_delete trigger.';
    ELSE
        RAISE NOTICE 'Trigger dentists_prevent_delete already exists.';
    END IF;

    IF NOT EXISTS (
        SELECT 1
          FROM pg_trigger
         WHERE tgrelid = 'public.users'::regclass
           AND tgname = 'users_prevent_dentist_delete'
           AND NOT tgisinternal
    ) THEN
        CREATE TRIGGER users_prevent_dentist_delete
            BEFORE DELETE ON public.users
            FOR EACH ROW
            EXECUTE FUNCTION public.prevent_dentist_account_delete();
        RAISE NOTICE 'Added users_prevent_dentist_delete trigger.';
    ELSE
        RAISE NOTICE 'Trigger users_prevent_dentist_delete already exists.';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM pg_trigger
         WHERE tgrelid = 'public.dentists'::regclass
           AND tgname = 'dentists_prevent_delete'
           AND tgenabled <> 'D' AND NOT tgisinternal
    ) OR NOT EXISTS (
        SELECT 1 FROM pg_trigger
         WHERE tgrelid = 'public.users'::regclass
           AND tgname = 'users_prevent_dentist_delete'
           AND tgenabled <> 'D' AND NOT tgisinternal
    ) THEN
        RAISE EXCEPTION 'Post-change check failed: dentist deletion protection triggers are missing or disabled.';
    END IF;

    RAISE NOTICE 'Dentist account deletion protection is installed.';
END $$;

COMMIT;
