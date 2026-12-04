-- ALPHA GARAGE: Add avatar_path column to users for profile picture uploads
-- Idempotent migration: safe to run multiple times.

SET @col_avatar = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'users'
    AND COLUMN_NAME = 'avatar_path'
);
SET @sql = IF(
  @col_avatar = 0,
  'ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER email',
  'SELECT 1'
);
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
