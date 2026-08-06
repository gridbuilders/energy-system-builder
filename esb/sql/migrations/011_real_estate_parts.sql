-- =========================================================================
-- 011: Real Estate Parts.
-- =========================================================================
-- "Real Estate is further divided into subparts. So far, we have assumed
-- full south-facing sun, but most buildings are limited and panels must be
-- added where they are able." A Real Estate Part is a named sub-area of a
-- property (roof face, carport, ground mount) with its own maximum area
-- and an efficiency percentage relative to full south-facing performance.
--
-- SCOPE NOTE: this migration only adds the Parts themselves (name, max
-- area, efficiency) and their CRUD. It deliberately does NOT yet add the
-- ability to assign a System's panel groups to specific Parts, or teach
-- calc.php to size against per-Part area/efficiency constraints - that's
-- real engineering-calculation surface area (today a System has one
-- undifferentiated panel_count; splitting that across Parts means storing
-- and summing generation contributions per Part) and deserves its own
-- focused pass rather than being bundled into standing up the entity.
-- PSH/location_id also still hasn't moved here for the same reason
-- described in migration 010 - it's threaded through system_edit.php's
-- save/validate/form logic in several places, not just a single clean
-- calc.php seam.
-- =========================================================================

CREATE TABLE IF NOT EXISTS real_estate_parts (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    real_estate_id      INT UNSIGNED NOT NULL,
    name                VARCHAR(100) NOT NULL,                  -- e.g. "South Roof", "Carport", "Ground Mount West"
    max_area_sqft       DECIMAL(10,2) NOT NULL DEFAULT 0,
    efficiency_percent  DECIMAL(5,2)  NOT NULL DEFAULT 100.00,   -- % of full south-facing performance; 100 = default/max
    notes               TEXT NULL,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (real_estate_id) REFERENCES real_estate(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
