-- Chapa reconciliation: keep merchant amount separate from provider service/device fee.
-- Each addition is conditional so a partially completed migration can be safely resumed.
CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @provider_amount_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chapa_payment_attempts'
              AND COLUMN_NAME='provider_amount_minor'),
    'SELECT 1',
    'ALTER TABLE chapa_payment_attempts ADD COLUMN provider_amount_minor BIGINT UNSIGNED DEFAULT NULL'
);
PREPARE provider_amount_stmt FROM @provider_amount_sql;
EXECUTE provider_amount_stmt;
DEALLOCATE PREPARE provider_amount_stmt;

SET @service_fee_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chapa_payment_attempts'
              AND COLUMN_NAME='service_fee_minor'),
    'SELECT 1',
    'ALTER TABLE chapa_payment_attempts ADD COLUMN service_fee_minor BIGINT UNSIGNED NOT NULL DEFAULT 0'
);
PREPARE service_fee_stmt FROM @service_fee_sql;
EXECUTE service_fee_stmt;
DEALLOCATE PREPARE service_fee_stmt;

SET @processor_reference_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chapa_payment_attempts'
              AND COLUMN_NAME='processor_reference'),
    'SELECT 1',
    'ALTER TABLE chapa_payment_attempts ADD COLUMN processor_reference VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL'
);
PREPARE processor_reference_stmt FROM @processor_reference_sql;
EXECUTE processor_reference_stmt;
DEALLOCATE PREPARE processor_reference_stmt;

SET @provider_payment_method_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='chapa_payment_attempts'
              AND COLUMN_NAME='provider_payment_method'),
    'SELECT 1',
    'ALTER TABLE chapa_payment_attempts ADD COLUMN provider_payment_method VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL'
);
PREPARE provider_payment_method_stmt FROM @provider_payment_method_sql;
EXECUTE provider_payment_method_stmt;
DEALLOCATE PREPARE provider_payment_method_stmt;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('009_chapa_fee_and_reference_reconciliation');
