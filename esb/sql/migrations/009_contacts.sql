-- =========================================================================
-- 009: Contacts as an independent entity.
-- =========================================================================
-- Previously, "owner" details (name/phone/email) were duplicated directly
-- onto every `systems` row, and customers.php derived a CRM view by
-- grouping systems on those fields. Per the App Structure plan, Contacts
-- are now a real, independent identity: a Contact exists on its own and is
-- *assigned to* infrastructure, rather than being data that infrastructure
-- happens to carry.
--
-- NOTE ON SEQUENCING: the App Structure plan ultimately links Contacts to
-- a future "Real Estate" entity, not directly to Systems. Real Estate
-- doesn't exist yet (that's the next structural sprint). As an interim
-- step, this migration puts `contact_id` directly on `systems` - when Real
-- Estate is introduced, address AND contact_id both relocate from
-- `systems` to `real_estate` in one move, since today one System still
-- implies one physical location. Nothing here needs to be re-migrated
-- twice: contact_id just changes which table holds the FK.
-- =========================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- -------------------------------------------------------------------------
-- Part A: the contacts table itself.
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

ALTER TABLE systems
    ADD COLUMN contact_id INT UNSIGNED NULL AFTER owner_email,
    ADD CONSTRAINT fk_systems_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL;

-- -------------------------------------------------------------------------
-- Part B: backfill - one Contact per unique owner already on file, then
-- point every System that had that owner's info at the new Contact row.
--
-- Grouped first by email (the stronger identity key), then by full name
-- for the remaining systems that had a name but no email. A system with
-- neither is left with contact_id = NULL - there was nothing to migrate.
--
-- Caveat: if the same owner's name/phone were entered slightly differently
-- across two of their systems (e.g. a typo), MySQL's GROUP BY picks one
-- row's values arbitrarily to seed the Contact. This is a one-time,
-- one-shot backfill - review the new Contacts list after migrating and
-- merge/correct any duplicates by hand.
-- -------------------------------------------------------------------------
INSERT INTO contacts (user_id, first_name, middle_name, last_name, phone1, phone2, email)
SELECT user_id, owner_first_name, owner_middle_name, owner_last_name, owner_phone1, owner_phone2, owner_email
FROM systems
WHERE TRIM(owner_email) <> ''
GROUP BY user_id, LOWER(TRIM(owner_email));

INSERT INTO contacts (user_id, first_name, middle_name, last_name, phone1, phone2, email)
SELECT user_id, owner_first_name, owner_middle_name, owner_last_name, owner_phone1, owner_phone2, owner_email
FROM systems
WHERE TRIM(owner_email) = ''
  AND (TRIM(owner_first_name) <> '' OR TRIM(owner_last_name) <> '')
GROUP BY user_id, LOWER(TRIM(CONCAT(owner_first_name, ' ', owner_middle_name, ' ', owner_last_name)));

UPDATE systems s
JOIN contacts c
  ON c.user_id = s.user_id
 AND TRIM(s.owner_email) <> ''
 AND LOWER(TRIM(c.email)) = LOWER(TRIM(s.owner_email))
SET s.contact_id = c.id;

UPDATE systems s
JOIN contacts c
  ON c.user_id = s.user_id
 AND (c.email IS NULL OR TRIM(c.email) = '')
 AND LOWER(TRIM(CONCAT(c.first_name, ' ', c.middle_name, ' ', c.last_name)))
     = LOWER(TRIM(CONCAT(s.owner_first_name, ' ', s.owner_middle_name, ' ', s.owner_last_name)))
SET s.contact_id = c.id
WHERE s.contact_id IS NULL
  AND TRIM(s.owner_email) = ''
  AND (TRIM(s.owner_first_name) <> '' OR TRIM(s.owner_last_name) <> '');

-- -------------------------------------------------------------------------
-- Part C: owner_* is now fully superseded by contacts - drop it so there's
-- a single source of truth (no risk of a system's inline fields drifting
-- out of sync with its linked Contact).
-- -------------------------------------------------------------------------
ALTER TABLE systems
    DROP COLUMN owner_first_name,
    DROP COLUMN owner_middle_name,
    DROP COLUMN owner_last_name,
    DROP COLUMN owner_phone1,
    DROP COLUMN owner_phone2,
    DROP COLUMN owner_email;

SET FOREIGN_KEY_CHECKS = 1;
