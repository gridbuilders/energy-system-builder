-- =========================================================================
-- Migration: electricity buy/sell pricing.
--
-- A microgrid dictates one uniform buy/sell rate for all its member
-- projects (a grid should price consistently); a standalone project
-- (not in any microgrid) prices itself. The application layer decides
-- which rate applies per project - both columns exist on both tables so
-- a project's own rate is preserved even if it's later removed from a
-- microgrid.
-- =========================================================================

ALTER TABLE inputs
  ADD COLUMN buy_price_per_kwh DECIMAL(8,4) NOT NULL DEFAULT 0.1500 AFTER location_id,
  ADD COLUMN sell_price_per_kwh DECIMAL(8,4) NOT NULL DEFAULT 0.1000 AFTER buy_price_per_kwh;

ALTER TABLE microgrids
  ADD COLUMN buy_price_per_kwh DECIMAL(8,4) NOT NULL DEFAULT 0.1500 AFTER name,
  ADD COLUMN sell_price_per_kwh DECIMAL(8,4) NOT NULL DEFAULT 0.1000 AFTER buy_price_per_kwh;
