-- =========================================================================
-- Energy System Builder (ESB) - MySQL schema
-- Import with:  mysql -u root -p esb < schema.sql
-- (create the database first: CREATE DATABASE esb CHARACTER SET utf8mb4;)
-- =========================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------------------------------
-- Users (multi-user support)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100)  NOT NULL,
    email           VARCHAR(190)  NOT NULL UNIQUE,
    account_type    ENUM('standard','commercial') NOT NULL DEFAULT 'standard',
    password_hash   VARCHAR(255)  NOT NULL,
    created_at      TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Contacts: independent person identities (owners, decision-makers,
-- tenants). Not owned by any single Real Estate/System - a Contact is
-- assigned to a Real Estate via real_estate.contact_id below. Available to
-- every account tier; see contacts.php.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contacts (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    first_name    VARCHAR(100) NOT NULL DEFAULT '',
    middle_name   VARCHAR(100) NOT NULL DEFAULT '',
    last_name     VARCHAR(100) NOT NULL DEFAULT '',
    phone1        VARCHAR(30)  NOT NULL DEFAULT '',
    phone2        VARCHAR(30)  NOT NULL DEFAULT '',
    email         VARCHAR(190) NOT NULL DEFAULT '',
    notes         TEXT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Real Estate: the fixed physical property (the "noun" that can't move).
-- Contacts and Systems may change over time, but the Real Estate stays
-- put. One Real Estate can host more than one System (e.g. rooftop panels
-- + a separately-sited battery hub). See real_estate.php.
--
-- PSH/location_id is NOT here yet - it's still on `inputs` per System.
-- See the note in migration 010 for why that's a deliberately separate,
-- later step (Real Estate Parts).
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS real_estate (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id            INT UNSIGNED NOT NULL,
    name               VARCHAR(150) NOT NULL DEFAULT '',   -- optional label; address is used for display if blank
    street_number      VARCHAR(20)  NOT NULL DEFAULT '',
    street_name        VARCHAR(150) NOT NULL DEFAULT '',
    unit               VARCHAR(50)  NOT NULL DEFAULT '',
    city               VARCHAR(100) NOT NULL DEFAULT '',
    state              VARCHAR(100) NOT NULL DEFAULT '',
    zip                VARCHAR(20)  NOT NULL DEFAULT '',
    country            VARCHAR(100) NOT NULL DEFAULT '',
    contact_id         INT UNSIGNED NULL,
    -- Mutually Exclusive Roles: whether this property consumes and/or produces
    -- within a microgrid. usage/production share and usage_priority are
    -- meaningful only when this Real Estate has Systems on a microgrid.
    is_consumer        BOOLEAN NOT NULL DEFAULT 1,
    is_producer        BOOLEAN NOT NULL DEFAULT 1,
    usage_share_percent      DECIMAL(6,2) NULL,
    production_share_percent DECIMAL(6,2) NULL,
    usage_priority            TINYINT UNSIGNED NULL,   -- 1 (highest) - 4 (lowest); NULL = not a consumer
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Real Estate Parts: named sub-areas of a property (roof face, carport,
-- ground mount), each with its own maximum area and an efficiency
-- percentage relative to full south-facing performance (e.g. a west-facing
-- roof section might only be 50% as productive). See real_estate.php.
--
-- Not yet wired into panel-group assignment or the sizing engine - see the
-- scope note in migration 011.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS real_estate_parts (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    real_estate_id      INT UNSIGNED NOT NULL,
    name                VARCHAR(100) NOT NULL,
    max_area_sqft       DECIMAL(10,2) NOT NULL DEFAULT 0,
    efficiency_percent  DECIMAL(5,2)  NOT NULL DEFAULT 100.00,
    notes               TEXT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (real_estate_id) REFERENCES real_estate(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Systems: permanent/semi-permanent infrastructure. Each user can build
-- multiple system designs (solar/battery/wind), each assigned to a Real
-- Estate (its physical location - see above). A System may later have
-- many Projects (units of work) performed on it - see the `projects` table
-- further down, which is a completely separate concept from this one.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS systems (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    name            VARCHAR(150) NOT NULL,     -- free-text description; differentiates systems at the same Real Estate
    real_estate_id  INT UNSIGNED NOT NULL,

    -- Per-System (not per-Real-Estate) since one property can host more
    -- than one System with different dispatch/ownership. producer_rights
    -- only matters once a System is on a microgrid ("For non-grid systems,
    -- this option is not available") - it's still stored either way, just
    -- not shown in the UI until relevant.
    producer_rights ENUM('real_estate', 'grid') NOT NULL DEFAULT 'real_estate',
    owner_type      ENUM('real_estate', 'grid') NOT NULL DEFAULT 'real_estate',

    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (real_estate_id) REFERENCES real_estate(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Microgrids: a named rollup of existing systems, for portfolio-style
-- reporting (e.g. "all of our community's sites combined"). Deliberately
-- has no hardware fields of its own - a microgrid never has its own
-- equipment, only members, and stays a pure sum of what those member
-- systems already have. Systems are completely unaware of microgrids
-- (no FK on `systems`); membership lives entirely in the join table
-- below, so assigning/unassigning never touches a system's own data.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS microgrids (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NOT NULL,
    name            VARCHAR(150) NOT NULL,
    buy_price_per_kwh   DECIMAL(8,4) NOT NULL DEFAULT 0.1500,  -- $/kWh paid when importing from the grid
    sell_price_per_kwh  DECIMAL(8,4) NOT NULL DEFAULT 0.1000,  -- $/kWh received when exporting surplus to the grid
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS microgrid_systems (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    microgrid_id    INT UNSIGNED NOT NULL,
    system_id       INT UNSIGNED NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_microgrid_system (microgrid_id, system_id),
    FOREIGN KEY (microgrid_id) REFERENCES microgrids(id) ON DELETE CASCADE,
    FOREIGN KEY (system_id) REFERENCES systems(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Preset / reference databases
-- user_id IS NULL  = global preset (seeded below, visible to everyone)
-- user_id = <id>   = a custom entry added by that user only
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS panel_db (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id         INT UNSIGNED NULL,
    brand           VARCHAR(100) NOT NULL,
    model           VARCHAR(150) NOT NULL,
    watts           DECIMAL(8,2) NOT NULL,
    vmp             DECIMAL(6,2) NOT NULL,
    imp             DECIMAL(6,2) NOT NULL,
    voc             DECIMAL(6,2) NOT NULL,
    isc             DECIMAL(6,2) NOT NULL,
    length_in       DECIMAL(6,2) NOT NULL,
    width_in        DECIMAL(6,2) NOT NULL,
    area_sqft       DECIMAL(8,3) GENERATED ALWAYS AS ((length_in * width_in) / 144) STORED,
    price_usd       DECIMAL(10,2) NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mppt_db (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id              INT UNSIGNED NULL,
    brand                VARCHAR(100) NOT NULL,
    model                VARCHAR(150) NOT NULL,
    compatible_voltages  VARCHAR(50)  NOT NULL,   -- free text, e.g. "12/24/36/48V"
    max_charge_current   DECIMAL(6,2) NOT NULL,   -- amps
    max_pv_voc           DECIMAL(6,2) NULL,
    max_pv_power_12v     DECIMAL(8,2) NULL,       -- watts, NULL = not supported at this bank voltage
    max_pv_power_24v     DECIMAL(8,2) NULL,
    max_pv_power_48v     DECIMAL(8,2) NULL,
    price_usd            DECIMAL(10,2) NULL,
    notes                TEXT NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS battery_db (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NULL,
    brand               VARCHAR(100) NOT NULL,
    model                VARCHAR(150) NOT NULL,
    nominal_voltage      DECIMAL(6,2) NOT NULL,
    capacity_ah          DECIMAL(8,2) NOT NULL,
    capacity_kwh         DECIMAL(8,3) GENERATED ALWAYS AS ((nominal_voltage * capacity_ah) / 1000) STORED,
    recommended_dod      DECIMAL(4,3) NOT NULL DEFAULT 0.800,
    chemistry            VARCHAR(50)  NOT NULL,
    max_parallel_units   INT UNSIGNED NULL,        -- manufacturer cap; NULL = no known limit
    price_usd            DECIMAL(10,2) NULL,
    notes                TEXT NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS location_db (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NULL,
    country     VARCHAR(100) NOT NULL DEFAULT '',
    state       VARCHAR(100) NOT NULL DEFAULT '',
    city        VARCHAR(100) NOT NULL DEFAULT '',
    name        VARCHAR(255) NOT NULL,  -- kept in sync as "Country, State, City" whenever the three above change
    psh_jan DECIMAL(4,2) NOT NULL, psh_feb DECIMAL(4,2) NOT NULL, psh_mar DECIMAL(4,2) NOT NULL,
    psh_apr DECIMAL(4,2) NOT NULL, psh_may DECIMAL(4,2) NOT NULL, psh_jun DECIMAL(4,2) NOT NULL,
    psh_jul DECIMAL(4,2) NOT NULL, psh_aug DECIMAL(4,2) NOT NULL, psh_sep DECIMAL(4,2) NOT NULL,
    psh_oct DECIMAL(4,2) NOT NULL, psh_nov DECIMAL(4,2) NOT NULL, psh_dec DECIMAL(4,2) NOT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Inputs: every adjustable field, one row per system (1:1)
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inputs (
    id                       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    system_id                INT UNSIGNED NOT NULL UNIQUE,

    -- Battery bank configuration
    system_voltage           INT UNSIGNED NOT NULL DEFAULT 48,
    battery_id               INT UNSIGNED NOT NULL,
    dod_limit                DECIMAL(4,3) NOT NULL DEFAULT 0.800,
    days_autonomy            DECIMAL(4,1) NOT NULL DEFAULT 2.0,

    -- Location & consumption
    annual_kwh               DECIMAL(10,2) NOT NULL DEFAULT 10950,
    location_id              INT UNSIGNED NOT NULL,
    buy_price_per_kwh        DECIMAL(8,4) NOT NULL DEFAULT 0.1500,  -- used only when this system isn't in a microgrid
    sell_price_per_kwh       DECIMAL(8,4) NOT NULL DEFAULT 0.1000,
    sizing_method             VARCHAR(20) NOT NULL DEFAULT 'annual_average',
        -- 'annual_average' sizes the array to the year-round average PSH
        -- (cheaper, but below-average months may run a deficit); 'worst_month'
        -- sizes to the lowest-PSH month so every month is covered.

    -- System losses & load assumptions
    system_loss_pct          DECIMAL(4,3) NOT NULL DEFAULT 0.200,
    derate_factor            DECIMAL(4,3) NOT NULL DEFAULT 0.800,
    peak_load_w              DECIMAL(10,2) NOT NULL DEFAULT 3000,
    inverter_safety_factor   DECIMAL(4,2) NOT NULL DEFAULT 1.25,
    surge_multiplier         DECIMAL(4,2) NOT NULL DEFAULT 2.00,

    -- Solar panel selection - NULL means "None" (a storage-only / central
    -- battery asset with no panels of its own; see 007 migration)
    panel_id                 INT UNSIGNED NULL,

    -- Charge controller selection - NULL means "None" (only relevant when
    -- panel_id is also set; a system with no panels needs no controller)
    mppt_id                  INT UNSIGNED NULL,
    mppt_safety_factor       DECIMAL(4,2) NOT NULL DEFAULT 1.25,

    -- Backup generator (activates only when the grid/line is unavailable -
    -- e.g. an outage - sized independently of the day-to-day source mix)
    generator_id              INT UNSIGNED NULL,
    generator_backup_hours    DECIMAL(6,1) NOT NULL DEFAULT 24,

    updated_at               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (system_id) REFERENCES systems(id)  ON DELETE CASCADE,
    FOREIGN KEY (battery_id) REFERENCES battery_db(id),
    FOREIGN KEY (location_id) REFERENCES location_db(id),
    FOREIGN KEY (panel_id) REFERENCES panel_db(id),
    FOREIGN KEY (mppt_id) REFERENCES mppt_db(id),
    FOREIGN KEY (generator_id) REFERENCES generator_db(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Calculations: persisted sizing-engine output snapshot, one row per
-- system (1:1). Recomputed and overwritten every time inputs are saved.
-- Monthly generation/consumption is cheap to derive from this snapshot +
-- location_db on the fly, so it isn't duplicated into its own table.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS calculations (
    id                        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    system_id                 INT UNSIGNED NOT NULL UNIQUE,

    daily_kwh_raw             DECIMAL(10,3),
    daily_kwh_adjusted        DECIMAL(10,3),
    daily_ah_demand           DECIMAL(10,2),

    array_w_needed            DECIMAL(10,2),
    panel_count                INT UNSIGNED,
    array_w_actual              DECIMAL(10,2),
    array_area_sqft              DECIMAL(10,2),
    array_area_sqm                DECIMAL(10,2),
    panel_layout_json             TEXT NULL,

    bank_ah_needed                 DECIMAL(10,2),
    batteries_series                INT UNSIGNED,
    batteries_parallel               INT UNSIGNED,
    batteries_total                   INT UNSIGNED,
    bank_ah_actual                     DECIMAL(10,2),
    bank_kwh_actual                     DECIMAL(10,3),
    battery_exceeds_max                  TINYINT(1) NOT NULL DEFAULT 0,
    independent_banks_needed              INT UNSIGNED,
    parallel_per_bank                      INT UNSIGNED,

    inverter_cont_w                         DECIMAL(10,2),
    inverter_surge_w                         DECIMAL(10,2),

    mppt_amp_power_method                     DECIMAL(10,2),
    mppt_amp_current_method                    DECIMAL(10,2),
    mppt_amp_recommended                        DECIMAL(10,2),
    controllers_needed                           INT UNSIGNED,
    panels_per_controller                         INT UNSIGNED,
    watts_per_controller                           DECIMAL(10,2),
    amps_per_controller                             DECIMAL(10,2),

    cost_panels                                      DECIMAL(10,2),
    cost_controllers                                  DECIMAL(10,2),
    cost_batteries                                     DECIMAL(10,2),
    cost_total                                          DECIMAL(10,2),

    calculated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (system_id) REFERENCES systems(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET FOREIGN_KEY_CHECKS = 1;

-- -------------------------------------------------------------------------
-- Energy source mix: how much of daily demand each source targets. Any
-- percent not claimed here is implicitly supplied by (or, if the total
-- exceeds 100%, exported to) the grid/line - that remainder is always
-- computed on the fly, never stored as its own row.
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wind_db (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NULL,
    brand            VARCHAR(100) NOT NULL,
    model            VARCHAR(150) NOT NULL,
    rated_watts      DECIMAL(10,2) NOT NULL,          -- per-turbine rated output
    capacity_factor  DECIMAL(5,3) NOT NULL DEFAULT 0.300, -- assumed typical (0-1) - see notes
    price_usd        DECIMAL(10,2) NULL,
    notes            TEXT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS generator_db (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NULL,
    brand            VARCHAR(100) NOT NULL,
    model            VARCHAR(150) NOT NULL,
    rated_watts      DECIMAL(10,2) NOT NULL,          -- continuous rating
    surge_watts      DECIMAL(10,2) NULL,
    fuel_type        VARCHAR(30) NOT NULL,             -- Gasoline / Propane / Diesel / Natural Gas
    fuel_burn_gph    DECIMAL(6,3) NULL,                -- gallons/hour at rated load, approx
    price_usd        DECIMAL(10,2) NULL,
    notes            TEXT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS energy_sources (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    system_id        INT UNSIGNED NOT NULL,
    source_type      VARCHAR(20) NOT NULL,          -- 'solar' | 'wind' | 'other'
    label            VARCHAR(100) NULL,
    target_percent   DECIMAL(6,2) NOT NULL DEFAULT 0,
    priority         INT NOT NULL DEFAULT 1,         -- dispatch order: lower = used first
    wind_id          INT UNSIGNED NULL,              -- wind only: FK into wind_db
    rated_watts      DECIMAL(10,2) NULL,             -- wind only, legacy fallback if wind_id not set
    capacity_factor  DECIMAL(5,3) NULL,              -- wind only, legacy fallback if wind_id not set
    price_usd        DECIMAL(10,2) NULL,             -- wind only, legacy fallback if wind_id not set
    sort_order       INT NOT NULL DEFAULT 0,
    FOREIGN KEY (system_id) REFERENCES systems(id) ON DELETE CASCADE,
    FOREIGN KEY (wind_id) REFERENCES wind_db(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Projects: units of work ("verbs") performed on a System. A System can
-- have many Projects over its lifetime (install, expansion, maintenance
-- visit, etc). See includes/workproject.php.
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

    -- Payment fields (commercial tier - gated in the app, not the DB, so
    -- the schema never needs to change again if a user upgrades tiers)
    payment_method            VARCHAR(30)   NOT NULL DEFAULT '',
    payment_status             VARCHAR(20)   NOT NULL DEFAULT 'unpaid',
    total_amount                DECIMAL(10,2) NOT NULL DEFAULT 0,
    paid_amount                  DECIMAL(10,2) NOT NULL DEFAULT 0,

    notes                     TEXT NULL,
    created_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (system_id) REFERENCES systems(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS project_actions (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id   INT UNSIGNED NOT NULL,
    description  VARCHAR(255) NOT NULL,
    is_done      TINYINT(1) NOT NULL DEFAULT 0,
    sort_order   INT NOT NULL DEFAULT 0,
    created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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
-- Commercial-tier scaffolding: Payments (PayPal) + CRM. Tables always
-- exist; every page that reads/writes them is gated behind
-- account_type = 'commercial' in the app (see includes/auth.php).
-- -------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payment_settings (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id             INT UNSIGNED NOT NULL UNIQUE,
    paypal_client_id    VARCHAR(255) NOT NULL DEFAULT '',
    paypal_client_secret VARCHAR(255) NOT NULL DEFAULT '',
    paypal_mode         ENUM('sandbox','live') NOT NULL DEFAULT 'sandbox',
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_logs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED NOT NULL,
    project_id    INT UNSIGNED NULL,
    direction     ENUM('request','response') NOT NULL,
    endpoint      VARCHAR(255) NOT NULL,
    http_status   SMALLINT UNSIGNED NULL,
    payload       LONGTEXT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =========================================================================
-- Seed data: global presets (user_id = NULL), matching the reference
-- spreadsheet this app was ported from.
-- =========================================================================

INSERT INTO panel_db (user_id, brand, model, watts, vmp, imp, voc, isc, length_in, width_in, price_usd) VALUES
(NULL, 'Canadian Solar', 'CS6R-400MS',      400, 41.4, 9.67,  49.5, 10.26, 68.6, 44.7, 219.99),
(NULL, 'Jinko Solar',    'Tiger Neo 405',   405, 31.3, 12.94, 37.4, 13.77, 70.6, 41.5, 209.99),
(NULL, 'REC',            'Alpha Pure-R 430',430, 34.1, 12.62, 40.3, 13.50, 69.6, 41.7, 319.99),
(NULL, 'Q CELLS',        'Q.PEAK DUO 400',  400, 37.5, 10.67, 44.6, 11.29, 68.8, 44.6, 229.99),
(NULL, 'LG',              'NeON2 365',       365, 39.6, 9.22,  47.3, 9.88,  66.5, 40.0, 189.99),
(NULL, 'Renogy',           '200W Mono 12V',   200, 20.5, 9.76,  24.7, 10.55, 58.0, 26.7, 139.99);

INSERT INTO mppt_db (user_id, brand, model, compatible_voltages, max_charge_current, max_pv_voc, max_pv_power_12v, max_pv_power_24v, max_pv_power_48v, price_usd, notes) VALUES
(NULL, 'Eco-Worthy', '60A MPPT OLED Controller (standalone)', '12/24/36/48V', 60, NULL, 780, 1560, 3120, 149.99,
 'Also supports 36V @ 2340W. Confirm max PV Voc with datasheet before wiring strings.'),
(NULL, 'Eco-Worthy', '3500W 48V AIO Inverter w/ 80A MPPT', '48V only', 80, 145, NULL, NULL, 4400, 499.99,
 'All-in-one inverter+charger+MPPT combo, not a standalone controller. Battery voltage range 40-60VDC.'),
(NULL, 'Victron', 'SmartSolar MPPT 100/50', '12/24V auto', 50, 100, 700, 1400, NULL, 259.99,
 'Max PV short-circuit current 60A. Premium standalone unit, no 48V option.');

INSERT INTO battery_db (user_id, brand, model, nominal_voltage, capacity_ah, recommended_dod, chemistry, max_parallel_units, price_usd, notes) VALUES
(NULL, 'Eco-Worthy', 'Cubix100 51.2V 100Ah Server Rack Battery', 51.2, 100, 0.800, 'LiFePO4', 15, 829.99,
 '100A BMS + 125A breaker, 6000 cycles @ 80% DoD, UL1973/UL9540A listed, Bluetooth/WiFi + RS485/CAN monitoring. Manufacturer pages show 15-32 max parallel units depending on revision - confirm with current datasheet.');

INSERT INTO location_db (user_id, country, state, city, name, psh_jan,psh_feb,psh_mar,psh_apr,psh_may,psh_jun,psh_jul,psh_aug,psh_sep,psh_oct,psh_nov,psh_dec) VALUES
(NULL, 'United States', 'Alabama', 'Huntsville', 'United States, Alabama, Huntsville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Alabama', 'Birmingham', 'United States, Alabama, Birmingham', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Alabama', 'Montgomery', 'United States, Alabama, Montgomery', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Alabama', 'Mobile', 'United States, Alabama, Mobile', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Alabama', 'Tuscaloosa', 'United States, Alabama, Tuscaloosa', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Alaska', 'Anchorage', 'United States, Alaska, Anchorage', 0.5,1.5,3.2,4.8,5.5,5.6,5.2,4.2,2.8,1.5,0.6,0.3),
(NULL, 'United States', 'Alaska', 'Fairbanks', 'United States, Alaska, Fairbanks', 0.5,1.5,3.2,4.8,5.5,5.6,5.2,4.2,2.8,1.5,0.6,0.3),
(NULL, 'United States', 'Alaska', 'Juneau', 'United States, Alaska, Juneau', 0.5,1.5,3.2,4.8,5.5,5.6,5.2,4.2,2.8,1.5,0.6,0.3),
(NULL, 'United States', 'Alaska', 'Wasilla', 'United States, Alaska, Wasilla', 0.5,1.5,3.2,4.8,5.5,5.6,5.2,4.2,2.8,1.5,0.6,0.3),
(NULL, 'United States', 'Alaska', 'Sitka', 'United States, Alaska, Sitka', 0.5,1.5,3.2,4.8,5.5,5.6,5.2,4.2,2.8,1.5,0.6,0.3),
(NULL, 'United States', 'Arizona', 'Phoenix', 'United States, Arizona, Phoenix', 4.5,5.2,6.1,6.8,7.1,7.2,6.8,6.5,6.1,5.8,4.8,4.2),
(NULL, 'United States', 'Arizona', 'Tucson', 'United States, Arizona, Tucson', 4.5,5.2,6.1,6.8,7.1,7.2,6.8,6.5,6.1,5.8,4.8,4.2),
(NULL, 'United States', 'Arizona', 'Mesa', 'United States, Arizona, Mesa', 4.5,5.2,6.1,6.8,7.1,7.2,6.8,6.5,6.1,5.8,4.8,4.2),
(NULL, 'United States', 'Arizona', 'Chandler', 'United States, Arizona, Chandler', 4.5,5.2,6.1,6.8,7.1,7.2,6.8,6.5,6.1,5.8,4.8,4.2),
(NULL, 'United States', 'Arizona', 'Gilbert', 'United States, Arizona, Gilbert', 4.5,5.2,6.1,6.8,7.1,7.2,6.8,6.5,6.1,5.8,4.8,4.2),
(NULL, 'United States', 'Arkansas', 'Little Rock', 'United States, Arkansas, Little Rock', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Arkansas', 'Fayetteville', 'United States, Arkansas, Fayetteville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Arkansas', 'Fort Smith', 'United States, Arkansas, Fort Smith', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Arkansas', 'Springdale', 'United States, Arkansas, Springdale', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Arkansas', 'Jonesboro', 'United States, Arkansas, Jonesboro', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'California', 'Los Angeles', 'United States, California, Los Angeles', 4.2,4.8,5.6,6.2,6.6,6.8,6.9,6.7,6,5.3,4.5,3.9),
(NULL, 'United States', 'California', 'San Diego', 'United States, California, San Diego', 4.2,4.8,5.6,6.2,6.6,6.8,6.9,6.7,6,5.3,4.5,3.9),
(NULL, 'United States', 'California', 'San Jose', 'United States, California, San Jose', 2.8,3.6,4.7,5.6,6.3,6.8,7,6.5,5.7,4.5,3.1,2.5),
(NULL, 'United States', 'California', 'San Francisco', 'United States, California, San Francisco', 2.8,3.6,4.7,5.6,6.3,6.8,7,6.5,5.7,4.5,3.1,2.5),
(NULL, 'United States', 'California', 'Fresno', 'United States, California, Fresno', 2.8,3.6,4.7,5.6,6.3,6.8,7,6.5,5.7,4.5,3.1,2.5),
(NULL, 'United States', 'Colorado', 'Denver', 'United States, Colorado, Denver', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Colorado', 'Colorado Springs', 'United States, Colorado, Colorado Springs', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Colorado', 'Aurora', 'United States, Colorado, Aurora', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Colorado', 'Fort Collins', 'United States, Colorado, Fort Collins', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Colorado', 'Lakewood', 'United States, Colorado, Lakewood', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Connecticut', 'Bridgeport', 'United States, Connecticut, Bridgeport', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Connecticut', 'Stamford', 'United States, Connecticut, Stamford', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Connecticut', 'New Haven', 'United States, Connecticut, New Haven', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Connecticut', 'Hartford', 'United States, Connecticut, Hartford', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Connecticut', 'Waterbury', 'United States, Connecticut, Waterbury', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Delaware', 'Wilmington', 'United States, Delaware, Wilmington', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Delaware', 'Dover', 'United States, Delaware, Dover', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Delaware', 'Newark', 'United States, Delaware, Newark', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Delaware', 'Middletown', 'United States, Delaware, Middletown', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Delaware', 'Milford', 'United States, Delaware, Milford', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Florida', 'Jacksonville', 'United States, Florida, Jacksonville', 4.1,4.7,5.3,5.9,6,5.6,5.5,5.5,5,4.7,4.3,3.9),
(NULL, 'United States', 'Florida', 'Miami', 'United States, Florida, Miami', 4.1,4.7,5.3,5.9,6,5.6,5.5,5.5,5,4.7,4.3,3.9),
(NULL, 'United States', 'Florida', 'Tampa', 'United States, Florida, Tampa', 4.1,4.7,5.3,5.9,6,5.6,5.5,5.5,5,4.7,4.3,3.9),
(NULL, 'United States', 'Florida', 'Orlando', 'United States, Florida, Orlando', 4.1,4.7,5.3,5.9,6,5.6,5.5,5.5,5,4.7,4.3,3.9),
(NULL, 'United States', 'Florida', 'St. Petersburg', 'United States, Florida, St. Petersburg', 4.1,4.7,5.3,5.9,6,5.6,5.5,5.5,5,4.7,4.3,3.9),
(NULL, 'United States', 'Georgia', 'Atlanta', 'United States, Georgia, Atlanta', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Georgia', 'Columbus', 'United States, Georgia, Columbus', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Georgia', 'Augusta', 'United States, Georgia, Augusta', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Georgia', 'Macon', 'United States, Georgia, Macon', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Georgia', 'Savannah', 'United States, Georgia, Savannah', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Hawaii', 'Honolulu', 'United States, Hawaii, Honolulu', 5.1,5.5,5.8,6,6.2,6.3,6.4,6.4,6.1,5.6,5.1,4.8),
(NULL, 'United States', 'Hawaii', 'East Honolulu', 'United States, Hawaii, East Honolulu', 5.1,5.5,5.8,6,6.2,6.3,6.4,6.4,6.1,5.6,5.1,4.8),
(NULL, 'United States', 'Hawaii', 'Pearl City', 'United States, Hawaii, Pearl City', 5.1,5.5,5.8,6,6.2,6.3,6.4,6.4,6.1,5.6,5.1,4.8),
(NULL, 'United States', 'Hawaii', 'Hilo', 'United States, Hawaii, Hilo', 5.1,5.5,5.8,6,6.2,6.3,6.4,6.4,6.1,5.6,5.1,4.8),
(NULL, 'United States', 'Hawaii', 'Waipahu', 'United States, Hawaii, Waipahu', 5.1,5.5,5.8,6,6.2,6.3,6.4,6.4,6.1,5.6,5.1,4.8),
(NULL, 'United States', 'Idaho', 'Boise', 'United States, Idaho, Boise', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Idaho', 'Meridian', 'United States, Idaho, Meridian', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Idaho', 'Nampa', 'United States, Idaho, Nampa', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Idaho', 'Caldwell', 'United States, Idaho, Caldwell', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Idaho', 'Idaho Falls', 'United States, Idaho, Idaho Falls', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Illinois', 'Chicago', 'United States, Illinois, Chicago', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Illinois', 'Aurora', 'United States, Illinois, Aurora', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Illinois', 'Joliet', 'United States, Illinois, Joliet', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Illinois', 'Naperville', 'United States, Illinois, Naperville', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Illinois', 'Rockford', 'United States, Illinois, Rockford', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Indiana', 'Indianapolis', 'United States, Indiana, Indianapolis', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Indiana', 'Fort Wayne', 'United States, Indiana, Fort Wayne', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Indiana', 'Evansville', 'United States, Indiana, Evansville', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Indiana', 'Fishers', 'United States, Indiana, Fishers', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Indiana', 'South Bend', 'United States, Indiana, South Bend', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Iowa', 'Des Moines', 'United States, Iowa, Des Moines', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Iowa', 'Cedar Rapids', 'United States, Iowa, Cedar Rapids', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Iowa', 'Davenport', 'United States, Iowa, Davenport', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Iowa', 'Sioux City', 'United States, Iowa, Sioux City', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Iowa', 'Iowa City', 'United States, Iowa, Iowa City', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kansas', 'Wichita', 'United States, Kansas, Wichita', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kansas', 'Overland Park', 'United States, Kansas, Overland Park', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kansas', 'Kansas City', 'United States, Kansas, Kansas City', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kansas', 'Olathe', 'United States, Kansas, Olathe', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kansas', 'Topeka', 'United States, Kansas, Topeka', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Kentucky', 'Louisville', 'United States, Kentucky, Louisville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Kentucky', 'Lexington', 'United States, Kentucky, Lexington', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Kentucky', 'Bowling Green', 'United States, Kentucky, Bowling Green', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Kentucky', 'Owensboro', 'United States, Kentucky, Owensboro', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Kentucky', 'Covington', 'United States, Kentucky, Covington', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Louisiana', 'New Orleans', 'United States, Louisiana, New Orleans', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Louisiana', 'Baton Rouge', 'United States, Louisiana, Baton Rouge', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Louisiana', 'Shreveport', 'United States, Louisiana, Shreveport', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Louisiana', 'Lafayette', 'United States, Louisiana, Lafayette', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Louisiana', 'Lake Charles', 'United States, Louisiana, Lake Charles', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Maine', 'Portland', 'United States, Maine, Portland', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Maine', 'Lewiston', 'United States, Maine, Lewiston', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Maine', 'Bangor', 'United States, Maine, Bangor', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Maine', 'South Portland', 'United States, Maine, South Portland', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Maine', 'Auburn', 'United States, Maine, Auburn', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Maryland', 'Baltimore', 'United States, Maryland, Baltimore', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Maryland', 'Frederick', 'United States, Maryland, Frederick', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Maryland', 'Gaithersburg', 'United States, Maryland, Gaithersburg', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Maryland', 'Rockville', 'United States, Maryland, Rockville', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Maryland', 'Bowie', 'United States, Maryland, Bowie', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Massachusetts', 'Boston', 'United States, Massachusetts, Boston', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Massachusetts', 'Worcester', 'United States, Massachusetts, Worcester', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Massachusetts', 'Springfield', 'United States, Massachusetts, Springfield', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Massachusetts', 'Cambridge', 'United States, Massachusetts, Cambridge', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Massachusetts', 'Lowell', 'United States, Massachusetts, Lowell', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Michigan', 'Detroit', 'United States, Michigan, Detroit', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Michigan', 'Grand Rapids', 'United States, Michigan, Grand Rapids', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Michigan', 'Warren', 'United States, Michigan, Warren', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Michigan', 'Sterling Heights', 'United States, Michigan, Sterling Heights', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Michigan', 'Ann Arbor', 'United States, Michigan, Ann Arbor', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Minnesota', 'Minneapolis', 'United States, Minnesota, Minneapolis', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Minnesota', 'Saint Paul', 'United States, Minnesota, Saint Paul', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Minnesota', 'Rochester', 'United States, Minnesota, Rochester', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Minnesota', 'Duluth', 'United States, Minnesota, Duluth', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Minnesota', 'Bloomington', 'United States, Minnesota, Bloomington', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Mississippi', 'Jackson', 'United States, Mississippi, Jackson', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Mississippi', 'Gulfport', 'United States, Mississippi, Gulfport', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Mississippi', 'Southaven', 'United States, Mississippi, Southaven', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Mississippi', 'Hattiesburg', 'United States, Mississippi, Hattiesburg', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Mississippi', 'Biloxi', 'United States, Mississippi, Biloxi', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Missouri', 'Kansas City', 'United States, Missouri, Kansas City', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Missouri', 'Saint Louis', 'United States, Missouri, Saint Louis', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Missouri', 'Springfield', 'United States, Missouri, Springfield', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Missouri', 'Columbia', 'United States, Missouri, Columbia', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Missouri', 'Independence', 'United States, Missouri, Independence', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Montana', 'Billings', 'United States, Montana, Billings', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Montana', 'Missoula', 'United States, Montana, Missoula', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Montana', 'Great Falls', 'United States, Montana, Great Falls', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Montana', 'Bozeman', 'United States, Montana, Bozeman', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Montana', 'Butte', 'United States, Montana, Butte', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Nebraska', 'Omaha', 'United States, Nebraska, Omaha', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Nebraska', 'Lincoln', 'United States, Nebraska, Lincoln', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Nebraska', 'Bellevue', 'United States, Nebraska, Bellevue', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Nebraska', 'Grand Island', 'United States, Nebraska, Grand Island', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Nebraska', 'Kearney', 'United States, Nebraska, Kearney', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Nevada', 'Las Vegas', 'United States, Nevada, Las Vegas', 3.8,4.6,5.6,6.4,7,7.3,7.1,6.7,6,5.2,4.1,3.5),
(NULL, 'United States', 'Nevada', 'Henderson', 'United States, Nevada, Henderson', 3.8,4.6,5.6,6.4,7,7.3,7.1,6.7,6,5.2,4.1,3.5),
(NULL, 'United States', 'Nevada', 'North Las Vegas', 'United States, Nevada, North Las Vegas', 3.8,4.6,5.6,6.4,7,7.3,7.1,6.7,6,5.2,4.1,3.5),
(NULL, 'United States', 'Nevada', 'Reno', 'United States, Nevada, Reno', 3.8,4.6,5.6,6.4,7,7.3,7.1,6.7,6,5.2,4.1,3.5),
(NULL, 'United States', 'Nevada', 'Sparks', 'United States, Nevada, Sparks', 3.8,4.6,5.6,6.4,7,7.3,7.1,6.7,6,5.2,4.1,3.5),
(NULL, 'United States', 'New Hampshire', 'Manchester', 'United States, New Hampshire, Manchester', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New Hampshire', 'Nashua', 'United States, New Hampshire, Nashua', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New Hampshire', 'Concord', 'United States, New Hampshire, Concord', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New Hampshire', 'Rochester', 'United States, New Hampshire, Rochester', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New Hampshire', 'Dover', 'United States, New Hampshire, Dover', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New Jersey', 'Newark', 'United States, New Jersey, Newark', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'New Jersey', 'Jersey City', 'United States, New Jersey, Jersey City', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'New Jersey', 'Paterson', 'United States, New Jersey, Paterson', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'New Jersey', 'Elizabeth', 'United States, New Jersey, Elizabeth', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'New Jersey', 'Lakewood', 'United States, New Jersey, Lakewood', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'New Mexico', 'Albuquerque', 'United States, New Mexico, Albuquerque', 4.3,5,5.9,6.6,7,7.1,6.6,6.3,5.9,5.6,4.6,4),
(NULL, 'United States', 'New Mexico', 'Las Cruces', 'United States, New Mexico, Las Cruces', 4.3,5,5.9,6.6,7,7.1,6.6,6.3,5.9,5.6,4.6,4),
(NULL, 'United States', 'New Mexico', 'Rio Rancho', 'United States, New Mexico, Rio Rancho', 4.3,5,5.9,6.6,7,7.1,6.6,6.3,5.9,5.6,4.6,4),
(NULL, 'United States', 'New Mexico', 'Santa Fe', 'United States, New Mexico, Santa Fe', 4.3,5,5.9,6.6,7,7.1,6.6,6.3,5.9,5.6,4.6,4),
(NULL, 'United States', 'New Mexico', 'Roswell', 'United States, New Mexico, Roswell', 4.3,5,5.9,6.6,7,7.1,6.6,6.3,5.9,5.6,4.6,4),
(NULL, 'United States', 'New York', 'New York', 'United States, New York, New York', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New York', 'Buffalo', 'United States, New York, Buffalo', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New York', 'Rochester', 'United States, New York, Rochester', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New York', 'Yonkers', 'United States, New York, Yonkers', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'New York', 'Syracuse', 'United States, New York, Syracuse', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'North Carolina', 'Charlotte', 'United States, North Carolina, Charlotte', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'North Carolina', 'Raleigh', 'United States, North Carolina, Raleigh', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'North Carolina', 'Greensboro', 'United States, North Carolina, Greensboro', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'North Carolina', 'Durham', 'United States, North Carolina, Durham', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'North Carolina', 'Winston-Salem', 'United States, North Carolina, Winston-Salem', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'North Dakota', 'Fargo', 'United States, North Dakota, Fargo', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'North Dakota', 'Bismarck', 'United States, North Dakota, Bismarck', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'North Dakota', 'Grand Forks', 'United States, North Dakota, Grand Forks', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'North Dakota', 'Minot', 'United States, North Dakota, Minot', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'North Dakota', 'West Fargo', 'United States, North Dakota, West Fargo', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Ohio', 'Columbus', 'United States, Ohio, Columbus', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Ohio', 'Cleveland', 'United States, Ohio, Cleveland', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Ohio', 'Cincinnati', 'United States, Ohio, Cincinnati', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Ohio', 'Toledo', 'United States, Ohio, Toledo', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Ohio', 'Akron', 'United States, Ohio, Akron', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Oklahoma', 'Oklahoma City', 'United States, Oklahoma, Oklahoma City', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Oklahoma', 'Tulsa', 'United States, Oklahoma, Tulsa', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Oklahoma', 'Norman', 'United States, Oklahoma, Norman', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Oklahoma', 'Broken Arrow', 'United States, Oklahoma, Broken Arrow', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Oklahoma', 'Edmond', 'United States, Oklahoma, Edmond', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Oregon', 'Portland', 'United States, Oregon, Portland', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Oregon', 'Salem', 'United States, Oregon, Salem', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Oregon', 'Eugene', 'United States, Oregon, Eugene', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Oregon', 'Gresham', 'United States, Oregon, Gresham', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Oregon', 'Hillsboro', 'United States, Oregon, Hillsboro', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Pennsylvania', 'Philadelphia', 'United States, Pennsylvania, Philadelphia', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Pennsylvania', 'Pittsburgh', 'United States, Pennsylvania, Pittsburgh', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Pennsylvania', 'Allentown', 'United States, Pennsylvania, Allentown', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Pennsylvania', 'Reading', 'United States, Pennsylvania, Reading', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Pennsylvania', 'Erie', 'United States, Pennsylvania, Erie', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Puerto Rico', 'San Juan', 'United States, Puerto Rico, San Juan', 7.5,8,9.5,9,8,8.5,9,8.5,8,7.5,6.8,7),
(NULL, 'United States', 'Rhode Island', 'Providence', 'United States, Rhode Island, Providence', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Rhode Island', 'Cranston', 'United States, Rhode Island, Cranston', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Rhode Island', 'Warwick', 'United States, Rhode Island, Warwick', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Rhode Island', 'Pawtucket', 'United States, Rhode Island, Pawtucket', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Rhode Island', 'East Providence', 'United States, Rhode Island, East Providence', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'South Carolina', 'Charleston', 'United States, South Carolina, Charleston', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'South Carolina', 'Columbia', 'United States, South Carolina, Columbia', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'South Carolina', 'North Charleston', 'United States, South Carolina, North Charleston', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'South Carolina', 'Mount Pleasant', 'United States, South Carolina, Mount Pleasant', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'South Carolina', 'Rock Hill', 'United States, South Carolina, Rock Hill', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'South Dakota', 'Sioux Falls', 'United States, South Dakota, Sioux Falls', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'South Dakota', 'Rapid City', 'United States, South Dakota, Rapid City', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'South Dakota', 'Aberdeen', 'United States, South Dakota, Aberdeen', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'South Dakota', 'Brookings', 'United States, South Dakota, Brookings', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'South Dakota', 'Watertown', 'United States, South Dakota, Watertown', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Tennessee', 'Nashville', 'United States, Tennessee, Nashville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Tennessee', 'Memphis', 'United States, Tennessee, Memphis', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Tennessee', 'Knoxville', 'United States, Tennessee, Knoxville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Tennessee', 'Chattanooga', 'United States, Tennessee, Chattanooga', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Tennessee', 'Clarksville', 'United States, Tennessee, Clarksville', 3.2,3.9,4.8,5.5,5.8,5.7,5.6,5.4,4.8,4.4,3.6,3),
(NULL, 'United States', 'Texas', 'Houston', 'United States, Texas, Houston', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Texas', 'San Antonio', 'United States, Texas, San Antonio', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Texas', 'Dallas', 'United States, Texas, Dallas', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Texas', 'Austin', 'United States, Texas, Austin', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Texas', 'Fort Worth', 'United States, Texas, Fort Worth', 3.5,4.1,4.9,5.5,5.8,6.2,6.3,6.1,5.4,4.8,3.9,3.3),
(NULL, 'United States', 'Utah', 'Salt Lake City', 'United States, Utah, Salt Lake City', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Utah', 'West Valley City', 'United States, Utah, West Valley City', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Utah', 'West Jordan', 'United States, Utah, West Jordan', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Utah', 'Provo', 'United States, Utah, Provo', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Utah', 'Orem', 'United States, Utah, Orem', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Vermont', 'Burlington', 'United States, Vermont, Burlington', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Vermont', 'South Burlington', 'United States, Vermont, South Burlington', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Vermont', 'Rutland', 'United States, Vermont, Rutland', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Vermont', 'Barre', 'United States, Vermont, Barre', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Vermont', 'Montpelier', 'United States, Vermont, Montpelier', 2.3,3,4,4.7,5.1,5.3,5.4,5,4.3,3.4,2.4,2),
(NULL, 'United States', 'Virginia', 'Virginia Beach', 'United States, Virginia, Virginia Beach', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Virginia', 'Chesapeake', 'United States, Virginia, Chesapeake', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Virginia', 'Norfolk', 'United States, Virginia, Norfolk', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Virginia', 'Richmond', 'United States, Virginia, Richmond', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Virginia', 'Newport News', 'United States, Virginia, Newport News', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Washington', 'Seattle', 'United States, Washington, Seattle', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Washington', 'Spokane', 'United States, Washington, Spokane', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Washington', 'Tacoma', 'United States, Washington, Tacoma', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Washington', 'Vancouver', 'United States, Washington, Vancouver', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'Washington', 'Bellevue', 'United States, Washington, Bellevue', 1.6,2.4,3.5,4.5,5.3,5.7,6.3,5.7,4.6,3,1.8,1.3),
(NULL, 'United States', 'West Virginia', 'Charleston', 'United States, West Virginia, Charleston', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'West Virginia', 'Huntington', 'United States, West Virginia, Huntington', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'West Virginia', 'Morgantown', 'United States, West Virginia, Morgantown', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'West Virginia', 'Parkersburg', 'United States, West Virginia, Parkersburg', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'West Virginia', 'Wheeling', 'United States, West Virginia, Wheeling', 2.8,3.5,4.4,5.1,5.4,5.6,5.6,5.3,4.6,3.9,3,2.5),
(NULL, 'United States', 'Wisconsin', 'Milwaukee', 'United States, Wisconsin, Milwaukee', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Wisconsin', 'Madison', 'United States, Wisconsin, Madison', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Wisconsin', 'Green Bay', 'United States, Wisconsin, Green Bay', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Wisconsin', 'Kenosha', 'United States, Wisconsin, Kenosha', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Wisconsin', 'Racine', 'United States, Wisconsin, Racine', 2.5,3.2,4.1,4.9,5.3,5.7,5.8,5.3,4.6,3.6,2.6,2.1),
(NULL, 'United States', 'Wyoming', 'Cheyenne', 'United States, Wyoming, Cheyenne', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Wyoming', 'Casper', 'United States, Wyoming, Casper', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Wyoming', 'Gillette', 'United States, Wyoming, Gillette', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Wyoming', 'Laramie', 'United States, Wyoming, Laramie', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Wyoming', 'Rock Springs', 'United States, Wyoming, Rock Springs', 2.2,3,4.2,5,5.6,6,6.5,5.9,4.8,3.5,2.3,1.8),
(NULL, 'United States', 'Puerto Rico', 'San Juan', 'United States, Puerto Rico, San Juan', 7.5,8.0,9.5,9.0,8.0,8.5,9.0,8.5,8.0,7.5,6.8,7.0);

INSERT INTO wind_db (user_id, brand, model, rated_watts, capacity_factor, price_usd, notes) VALUES
(NULL, 'Automaxx', 'Windmill 400W 12V', 400, 0.200, 299.99,
 'Cut-in ~6.7 mph (3 m/s). Small residential/off-grid kit - urban/suburban sites are usually turbulent and low-yield; get a site-specific capacity factor before buying.'),
(NULL, 'Ryse Energy (Primus)', 'AIR 40', 160, 0.300, 999.99,
 'Rated 160W @ 28 mph (12.5 m/s); ~40 kWh/month at a good ~13 mph average-wind site (~30% capacity factor). Charges a battery bank directly - cannot connect straight to an inverter.');

INSERT INTO generator_db (user_id, brand, model, rated_watts, surge_watts, fuel_type, fuel_burn_gph, price_usd, notes) VALUES
(NULL, 'Champion Power Equipment', '100891 - 7500W Dual Fuel', 7500, 9375, 'Gasoline', 0.770, 1049.99,
 'Burn rate shown is gasoline @ ~50% load (7.7 gal tank = 10 hrs); scales roughly with load. Also runs on propane at reduced output: 6750W running / 8400W surge, ~5.5 hrs on a 20 lb tank at 50% load.');
