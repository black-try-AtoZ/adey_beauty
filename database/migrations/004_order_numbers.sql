-- Customer-facing order numbers, separate from internal AUTO_INCREMENT IDs.
-- Apply after migrations 001, 002 and 003, during a short order-creation maintenance window.

CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @order_number_column_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'orders'
          AND COLUMN_NAME = 'order_number'
    ),
    'SELECT 1',
    'ALTER TABLE orders ADD COLUMN order_number VARCHAR(32) DEFAULT NULL AFTER id'
);
PREPARE order_number_column_stmt FROM @order_number_column_sql;
EXECUTE order_number_column_stmt;
DEALLOCATE PREPARE order_number_column_stmt;

SET @order_number_index_sql = IF(
    EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'orders'
          AND INDEX_NAME = 'uq_orders_order_number'
    ),
    'SELECT 1',
    'ALTER TABLE orders ADD UNIQUE KEY uq_orders_order_number (order_number)'
);
PREPARE order_number_index_stmt FROM @order_number_index_sql;
EXECUTE order_number_index_stmt;
DEALLOCATE PREPARE order_number_index_stmt;

CREATE TABLE IF NOT EXISTS order_number_sequences (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    last_number BIGINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO order_number_sequences (id, last_number) VALUES (1, 0);
INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('004_order_numbers');
