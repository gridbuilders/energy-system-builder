-- =========================================================================
-- Migration: add array design-basis setting (sizing_method)
-- Run this once against an existing database that was created before this
-- column existed. Safe to run - it only adds a column with a default, so
-- existing projects keep behaving exactly as before (annual_average).
-- =========================================================================

ALTER TABLE inputs
  ADD COLUMN sizing_method VARCHAR(20) NOT NULL DEFAULT 'annual_average'
  AFTER location_id;
