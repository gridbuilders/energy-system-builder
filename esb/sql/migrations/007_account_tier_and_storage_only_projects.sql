-- =========================================================================
-- 007: Account Tier setting + Storage-Only ("battery-only") Projects
-- =========================================================================
-- Part A - Account Tier (Prompt 1, item 1):
--   Adds users.account_type ('standard' | 'commercial'). 'standard' is the
--   free/community tier; 'commercial' is reserved for gating future
--   paid/commercial-only features. Every existing user defaults to
--   'standard'.
-- -------------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN account_type ENUM('standard','commercial') NOT NULL DEFAULT 'standard' AFTER email;

-- -------------------------------------------------------------------------
-- Part B - Storage-Only Projects (battery/central-storage-only microgrid
-- assets, no panels of their own):
--   A microgrid may include a member project that is nothing but a central
--   battery bank (e.g. a shared storage hub fed by other members' arrays).
--   That project has no solar panel and therefore no charge controller
--   either, so both FKs must become nullable. NULL = "None" selected on
--   the Inputs form.
-- -------------------------------------------------------------------------
ALTER TABLE inputs
    MODIFY COLUMN panel_id INT UNSIGNED NULL,
    MODIFY COLUMN mppt_id  INT UNSIGNED NULL;

-- Note: inputs.annual_kwh already allows 0 at the database level (no CHECK
-- constraint) - the "must be > 0" rule lived only in project_edit.php's
-- validation and has been relaxed there to allow a battery-only asset with
-- no metered load of its own.
