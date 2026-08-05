-- =========================================================================
-- Migration: energy source mix (solar / wind / other %, line/grid = remainder)
-- Safe to run against an existing database - only adds a new table.
-- =========================================================================

CREATE TABLE IF NOT EXISTS energy_sources (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id       INT UNSIGNED NOT NULL,
    source_type      VARCHAR(20) NOT NULL,          -- 'solar' | 'wind' | 'other'
    label            VARCHAR(100) NULL,
    target_percent   DECIMAL(6,2) NOT NULL DEFAULT 0,  -- % of total daily demand this source targets
    rated_watts      DECIMAL(10,2) NULL,             -- wind only: per-turbine rated output
    capacity_factor  DECIMAL(5,3) NULL,              -- wind only: assumed capacity factor (0-1)
    price_usd        DECIMAL(10,2) NULL,             -- wind only: per-turbine price
    sort_order       INT NOT NULL DEFAULT 0,
    FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Any % of daily demand not claimed by a row here is implicitly supplied by
-- (or, if the rows total over 100%, exported to) the grid/line - that
-- remainder is always computed on the fly, never stored as its own row.
