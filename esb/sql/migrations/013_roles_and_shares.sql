-- =========================================================================
-- 013: Mutually Exclusive Roles, Usage/Production Share, Producer Rights.
-- =========================================================================
-- "There are two main roles in a grid: Production and Consumption. To be
-- part of a grid, you must either consume energy, produce energy, or
-- both." Role, Usage Share, Production Share, and Usage Priority are all
-- modeled as properties of the Real Estate ("Each real estate has its own
-- usage share") rather than per-microgrid-relationship values - today one
-- Real Estate's Systems are expected to sit on a single microgrid in
-- practice, and this matches the doc's literal wording. If a property ever
-- needs to participate in two microgrids with different shares, that's a
-- follow-up refinement, not a blocker here.
--
-- Producer Rights and hardware ownership are per-System (not per Real
-- Estate) because a single property can host more than one System, each
-- potentially owned/dispatched differently (e.g. resident-owned rooftop
-- panels feeding the grid first, vs. a grid-owned central battery hub).
--
-- SCOPE NOTE: this migration adds the data model and surfaces it for
-- editing/display. The actual dividend-payment math ("Payment = (profit -
-- costs - grid margin) / production share") is real financial-calculation
-- surface area with its own open questions (billing cycles, margin
-- configuration) - that's the next sprint, not bundled in here.
-- =========================================================================

ALTER TABLE real_estate
    ADD COLUMN is_consumer BOOLEAN NOT NULL DEFAULT 1,
    ADD COLUMN is_producer BOOLEAN NOT NULL DEFAULT 1,
    ADD COLUMN usage_share_percent DECIMAL(6,2) NULL,       -- % of a microgrid's total usage; NULL = not applicable
    ADD COLUMN production_share_percent DECIMAL(6,2) NULL,  -- % of a microgrid's production credit; NULL = not applicable
    ADD COLUMN usage_priority TINYINT UNSIGNED NULL;        -- 1 (highest) - 4 (lowest); NULL = "no usage" (not a consumer)

ALTER TABLE systems
    ADD COLUMN producer_rights ENUM('real_estate', 'grid') NOT NULL DEFAULT 'real_estate',
    ADD COLUMN owner_type ENUM('real_estate', 'grid') NOT NULL DEFAULT 'real_estate';
