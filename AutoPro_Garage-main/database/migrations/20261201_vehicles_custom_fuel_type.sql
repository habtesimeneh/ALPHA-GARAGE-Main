-- ALPHA GARAGE: Allow custom fuel_type values on vehicles (matching vehicle_type VARCHAR(40))
-- Safe, idempotent forward migration: preserves all existing ENUM values.

ALTER TABLE vehicles
  MODIFY COLUMN fuel_type VARCHAR(40) NOT NULL DEFAULT 'Petrol';
