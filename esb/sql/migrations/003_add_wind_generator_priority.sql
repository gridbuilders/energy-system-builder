-- =========================================================================
-- Migration: wind product database, backup generator database + selection,
-- and adjustable dispatch priority on the energy source mix.
-- Run this after 001 and 002. Safe against an existing database - only
-- adds tables/columns, nothing is dropped or renamed.
-- =========================================================================

CREATE TABLE IF NOT EXISTS wind_db (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id          INT UNSIGNED NULL,
    brand            VARCHAR(100) NOT NULL,
    model            VARCHAR(150) NOT NULL,
    rated_watts      DECIMAL(10,2) NOT NULL,
    capacity_factor  DECIMAL(5,3) NOT NULL DEFAULT 0.300,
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
    rated_watts      DECIMAL(10,2) NOT NULL,
    surge_watts      DECIMAL(10,2) NULL,
    fuel_type        VARCHAR(30) NOT NULL,
    fuel_burn_gph    DECIMAL(6,3) NULL,
    price_usd        DECIMAL(10,2) NULL,
    notes            TEXT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE energy_sources
  ADD COLUMN priority INT NOT NULL DEFAULT 1 AFTER target_percent,
  ADD COLUMN wind_id INT UNSIGNED NULL AFTER priority,
  ADD CONSTRAINT fk_energy_sources_wind FOREIGN KEY (wind_id) REFERENCES wind_db(id);

ALTER TABLE inputs
  ADD COLUMN generator_id INT UNSIGNED NULL AFTER mppt_safety_factor,
  ADD COLUMN generator_backup_hours DECIMAL(6,1) NOT NULL DEFAULT 24 AFTER generator_id,
  ADD CONSTRAINT fk_inputs_generator FOREIGN KEY (generator_id) REFERENCES generator_db(id);

-- Seed the same starter presets as a fresh install, so existing databases
-- have something to select from immediately.
INSERT INTO wind_db (user_id, brand, model, rated_watts, capacity_factor, price_usd, notes) VALUES
(NULL, 'Automaxx', 'Windmill 400W 12V', 400, 0.200, 299.99,
 'Cut-in ~6.7 mph (3 m/s). Small residential/off-grid kit - urban/suburban sites are usually turbulent and low-yield; get a site-specific capacity factor before buying.'),
(NULL, 'Ryse Energy (Primus)', 'AIR 40', 160, 0.300, 999.99,
 'Rated 160W @ 28 mph (12.5 m/s); ~40 kWh/month at a good ~13 mph average-wind site (~30% capacity factor). Charges a battery bank directly - cannot connect straight to an inverter.');

INSERT INTO generator_db (user_id, brand, model, rated_watts, surge_watts, fuel_type, fuel_burn_gph, price_usd, notes) VALUES
(NULL, 'Champion Power Equipment', '100891 - 7500W Dual Fuel', 7500, 9375, 'Gasoline', 0.770, 1049.99,
 'Burn rate shown is gasoline @ ~50% load (7.7 gal tank = 10 hrs); scales roughly with load. Also runs on propane at reduced output: 6750W running / 8400W surge, ~5.5 hrs on a 20 lb tank at 50% load.');
