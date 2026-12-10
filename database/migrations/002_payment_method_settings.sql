-- Add per-method settings without changing existing account details.
-- Each column is checked independently so this script safely resumes after a
-- partial run and can be re-applied without requiring MySQL-specific
-- ADD COLUMN IF NOT EXISTS syntax.

SET @payment_settings_column_sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'payment_settings'
          AND COLUMN_NAME = 'telebirr_enabled'
    ),
    'SELECT 1',
    'ALTER TABLE payment_settings ADD COLUMN telebirr_enabled TINYINT(1) NOT NULL DEFAULT 0'
);
PREPARE payment_settings_column_stmt FROM @payment_settings_column_sql;
EXECUTE payment_settings_column_stmt;
DEALLOCATE PREPARE payment_settings_column_stmt;

SET @payment_settings_column_sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'payment_settings'
          AND COLUMN_NAME = 'cbe_birr_enabled'
    ),
    'SELECT 1',
    'ALTER TABLE payment_settings ADD COLUMN cbe_birr_enabled TINYINT(1) NOT NULL DEFAULT 0'
);
PREPARE payment_settings_column_stmt FROM @payment_settings_column_sql;
EXECUTE payment_settings_column_stmt;
DEALLOCATE PREPARE payment_settings_column_stmt;

SET @payment_settings_column_sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'payment_settings'
          AND COLUMN_NAME = 'telebirr_instructions'
    ),
    'SELECT 1',
    'ALTER TABLE payment_settings ADD COLUMN telebirr_instructions TEXT DEFAULT NULL'
);
PREPARE payment_settings_column_stmt FROM @payment_settings_column_sql;
EXECUTE payment_settings_column_stmt;
DEALLOCATE PREPARE payment_settings_column_stmt;

SET @payment_settings_column_sql = IF(
    EXISTS(
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'payment_settings'
          AND COLUMN_NAME = 'cbe_birr_instructions'
    ),
    'SELECT 1',
    'ALTER TABLE payment_settings ADD COLUMN cbe_birr_instructions TEXT DEFAULT NULL'
);
PREPARE payment_settings_column_stmt FROM @payment_settings_column_sql;
EXECUTE payment_settings_column_stmt;
DEALLOCATE PREPARE payment_settings_column_stmt;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('002_payment_method_settings');
