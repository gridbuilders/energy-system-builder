-- =========================================================================
-- 010: Real Estate as an independent entity.
-- =========================================================================
-- "Real Estate: the fixed property address that can't move. Contacts and
-- Systems may change, but the Real Estate stays the same." A System is now
-- *assigned to* a Real Estate rather than owning its own address/contact
-- directly - this is what lets more than one System (e.g. panels on one
-- roof + a central battery hub elsewhere) share a single physical
-- property, which migration 009's interim systems.contact_id design
-- couldn't express.
--
-- SCOPE NOTE - PSH/location is deliberately NOT moved here. Conceptually
-- it belongs on Real Estate too (it's a property of the location, not of
-- an individual System's engineering inputs), but `inputs.location_id`
-- feeds directly into the sizing engine's validation/save path on
-- system_edit.php. Relocating it cleanly means reworking that form and
-- calc entry point, which is exactly the kind of work the upcoming Real
-- Estate Parts sprint already has to do (it needs to attach
-- area/orientation data to specific parts of a property). Bundling it into
-- *this* migration would mean touching calc-adjacent code and the new
-- entity-split migration in the same pass - kept separate on purpose.
-- =========================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------------------------------
-- Part A: the real_estate table itself. A short temporary column
-- (migrated_from_system_id) makes the one-time backfill below traceable;
-- it's dropped again at the end of this migration.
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
    migrated_from_system_id INT UNSIGNED NULL,             -- dropped at the end of this migration
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -------------------------------------------------------------------------
-- Part B: one Real Estate per existing System, carrying over that
-- System's address + contact_id (added in migration 009) as a starting
-- point. Nothing is deduplicated here (unlike the Contacts backfill in
-- 009) - today's data really is one address per System, so a 1:1 copy is
-- the correct starting point. Users can consolidate multiple Systems onto
-- one Real Estate afterward via real_estate.php.
-- -------------------------------------------------------------------------
INSERT INTO real_estate
    (user_id, name, street_number, street_name, unit, city, state, zip, country, contact_id, migrated_from_system_id)
SELECT user_id, name, street_number, street_name, unit, city, state, zip, country, contact_id, id
FROM systems;

ALTER TABLE systems
    ADD COLUMN real_estate_id INT UNSIGNED NULL AFTER name;

UPDATE systems s
JOIN real_estate re ON re.migrated_from_system_id = s.id
SET s.real_estate_id = re.id;

ALTER TABLE real_estate DROP COLUMN migrated_from_system_id;

-- -------------------------------------------------------------------------
-- Part C: address + contact_id are now fully superseded on `systems` - a
-- single source of truth lives on real_estate instead. Every system now
-- has a real_estate_id (Part B guarantees 100% coverage), so this can be
-- safely made NOT NULL.
-- -------------------------------------------------------------------------
ALTER TABLE systems
    MODIFY COLUMN real_estate_id INT UNSIGNED NOT NULL,
    ADD CONSTRAINT fk_systems_real_estate FOREIGN KEY (real_estate_id) REFERENCES real_estate(id),
    DROP COLUMN street_number,
    DROP COLUMN street_name,
    DROP COLUMN unit,
    DROP COLUMN city,
    DROP COLUMN state,
    DROP COLUMN zip,
    DROP COLUMN country,
    DROP FOREIGN KEY fk_systems_contact,   -- the named contact_id FK added in migration 009
    DROP COLUMN contact_id;

SET FOREIGN_KEY_CHECKS = 1;
