-- =========================================================================
-- 008: Rename Projects -> Systems, add a real Project Management feature,
-- and lay the DB groundwork for commercial-tier Payments + CRM.
-- =========================================================================
-- Vocabulary shift:
--   SYSTEM  = permanent/semi-permanent infrastructure (the "noun"). This is
--             what the app used to call a "project" - a single solar/
--             battery/wind design with its own inputs & calculated results.
--   PROJECT = a unit of work performed on a System (the "verb") - e.g.
--             "Install battery bank", "Q1 maintenance visit". A System can
--             have many Projects over its life.
-- =========================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------------------------------
-- Part A: rename the old `projects` (infrastructure) table to `systems`,
-- and every column/table that pointed at it via project_id.
-- -------------------------------------------------------------------------
RENAME TABLE projects TO systems;

ALTER TABLE systems
    ADD COLUMN street_number     VARCHAR(20)  NOT NULL DEFAULT '' AFTER name,
    ADD COLUMN street_name       VARCHAR(150) NOT NULL DEFAULT '' AFTER street_number,
    ADD COLUMN unit              VARCHAR(50)  NOT NULL DEFAULT '' AFTER street_name,
    ADD COLUMN city              VARCHAR(100) NOT NULL DEFAULT '' AFTER unit,
    ADD COLUMN state             VARCHAR(100) NOT NULL DEFAULT '' AFTER city,
    ADD COLUMN zip               VARCHAR(20)  NOT NULL DEFAULT '' AFTER state,
    ADD COLUMN country           VARCHAR(100) NOT NULL DEFAULT '' AFTER zip,
    ADD COLUMN owner_first_name  VARCHAR(100) NOT NULL DEFAULT '' AFTER country,
    ADD COLUMN owner_middle_name VARCHAR(100) NOT NULL DEFAULT '' AFTER owner_first_name,
    ADD COLUMN owner_last_name   VARCHAR(100) NOT NULL DEFAULT '' AFTER owner_middle_name,
    ADD COLUMN owner_phone1      VARCHAR(30)  NOT NULL DEFAULT '' AFTER owner_last_name,
    ADD COLUMN owner_phone2      VARCHAR(30)  NOT NULL DEFAULT '' AFTER owner_phone1,
    ADD COLUMN owner_email       VARCHAR(190) NOT NULL DEFAULT '' AFTER owner_phone2;

-- All four tables that referenced the old `projects.id` as project_id now
-- reference `systems.id` as system_id. CHANGE COLUMN keeps the FK intact
-- (InnoDB just relabels it) - no need to drop/re-add constraints.
ALTER TABLE inputs           CHANGE COLUMN project_id system_id INT UNSIGNED NOT NULL;
ALTER TABLE calculations     CHANGE COLUMN project_id system_id INT UNSIGNED NOT NULL;
ALTER TABLE energy_sources   CHANGE COLUMN project_id system_id INT UNSIGNED NOT NULL;

RENAME TABLE microgrid_projects TO microgrid_systems;
ALTER TABLE microgrid_systems CHANGE COLUMN project_id system_id INT UNSIGNED NOT NULL;
-- The UNIQUE key from the old table (uniq_microgrid_project) still exists
-- under its old name after the rename - that's cosmetic only, left as-is.

-- -------------------------------------------------------------------------
-- Part B: the *new* Project Management feature - work performed on a
-- System. This table intentionally reuses the now-free name "projects".
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
    id                       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id                  INT UNSIGNED NOT NULL,
    system_id                INT UNSIGNED NOT NULL,
    name                     VARCHAR(150) NOT NULL,

    start_date               DATE NULL,
    expected_completion_date DATE NULL,
    end_date                 DATE NULL,

    manager_name             VARCHAR(150) NOT NULL DEFAULT '',
    manager_email            VARCHAR(190) NOT NULL DEFAULT '',
    manager_phone            VARCHAR(30)  NOT NULL DEFAULT '',

    status                   ENUM('backlog','in_progress','completed') NOT NULL DEFAULT 'backlog',

    -- Payment fields (commercial tier - see Part C). Present on every
    -- install/community deployment too so the standard version's schema
    -- never needs another migration if a user later upgrades to commercial.
    payment_method            VARCHAR(30)   NOT NULL DEFAULT '',   -- '', 'cash', 'check', 'paypal', 'other'
    payment_status             VARCHAR(20)   NOT NULL DEFAULT 'unpaid', -- 'unpaid','partial','paid'
    total_amount                DECIMAL(10,2) NOT NULL DEFAULT 0,
    paid_amount                  DECIMAL(10,2) NOT NULL DEFAULT 0,

    notes                     TEXT NULL,
    created_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (system_id) REFERENCES systems(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Actions (checklist/task items) assigned to a project.
CREATE TABLE IF NOT EXISTS project_actions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id   INT UNSIGNED NOT NULL,
    description  VARCHAR(255) NOT NULL,
    is_done      TINYINT(1) NOT NULL DEFAULT 0,
    sort_order   INT NOT NULL DEFAULT 0,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Materials (parts/hardware line items) assigned to a project.
CREATE TABLE IF NOT EXISTS project_materials (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id    INT UNSIGNED NOT NULL,
    description   VARCHAR(255) NOT NULL,
    quantity      DECIMAL(10,2) NOT NULL DEFAULT 1,
    unit_cost_usd DECIMAL(10,2) NOT NULL DEFAULT 0,
    sort_order    INT NOT NULL DEFAULT 0,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Part C: Commercial-tier scaffolding - Payments (PayPal) + CRM.
-- Tables exist for every install (so no future migration is needed when a
-- standard/community user upgrades to commercial), but every page that
-- reads/writes them is gated behind account_type = 'commercial' in the app.
-- -------------------------------------------------------------------------

-- One row per user: their PayPal vendor API credentials + mode. In a real
-- production deployment, client_secret should be encrypted at rest (or,
-- better, kept out of the DB entirely in favor of an env var/secrets
-- manager) - it's stored here in plain text purely to keep this reference
-- app simple; see includes/payments.php for where to change that.
CREATE TABLE IF NOT EXISTS payment_settings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL UNIQUE,
    paypal_client_id    VARCHAR(255) NOT NULL DEFAULT '',
    paypal_client_secret VARCHAR(255) NOT NULL DEFAULT '',
    paypal_mode         ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox',
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Raw request/response audit log for every PayPal API call, for support
-- and dispute troubleshooting.
CREATE TABLE IF NOT EXISTS payment_logs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    project_id    INT UNSIGNED NULL,
    direction     ENUM('request','response') NOT NULL,
    endpoint      VARCHAR(255) NOT NULL,
    http_status   SMALLINT UNSIGNED NULL,
    payload       LONGTEXT NULL,       -- raw JSON body, secrets redacted before logging
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- Note on CRM: there is deliberately no new `customers` table. Owner
-- contact details already live directly on `systems` (added in Part A per
-- the System Owner Details requirement) - the CRM view (customers.php)
-- simply aggregates and searches across those fields, grouping systems by
-- owner email. If/when a user needs a customer to exist independently of
-- any system (e.g. a prospect with no site yet), that's the natural point
-- to split owner_* out into a real `customers` table with a system.customer_id
-- FK - deferred until there's an actual need for it.
