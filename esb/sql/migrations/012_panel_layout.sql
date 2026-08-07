-- =========================================================================
-- 012: Panel layout across Real Estate Parts.
-- =========================================================================
-- Stores the sizing engine's panel-per-Part breakdown (see plan_panel_layout()
-- in calc.php) so system_edit.php can display it without recomputing.
-- NULL when the System's Real Estate has no Parts defined - in that case
-- the sizing engine behaves exactly as it always has (single undifferentiated
-- 100%-efficiency array), fully backward compatible with every System sized
-- before this migration.
-- =========================================================================

ALTER TABLE calculations
    ADD COLUMN panel_layout_json TEXT NULL AFTER array_area_sqm;
