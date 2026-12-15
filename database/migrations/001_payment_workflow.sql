-- Payment workflow schema expansion for the existing adey_beauty schema.
-- Run only after reviewing database/migrations/README.md and backing up the database.
-- This migration intentionally does not rewrite existing order rows.

CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Keep order payment values constrained while including every method and
-- status currently persisted by the application.
ALTER TABLE orders
    MODIFY COLUMN payment_method ENUM(
        'Telebirr',
        'CBE Birr',
        'Cash on Delivery',
        'Chapa'
    ) NOT NULL;

ALTER TABLE orders
    MODIFY COLUMN payment_status ENUM(
        'Pending',
        'Paid',
        'Awaiting Payment',
        'Rejected',
        'Failed',
        'Cancelled',
        'Incomplete'
    ) NOT NULL DEFAULT 'Pending';

CREATE TABLE IF NOT EXISTS checkout_idempotency (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    idempotency_token VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    order_id INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_checkout_idempotency_user_token (user_id, idempotency_token),
    UNIQUE KEY uq_checkout_idempotency_order (order_id),
    CONSTRAINT fk_checkout_idempotency_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT,
    CONSTRAINT fk_checkout_idempotency_order
        FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_receipts (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    payment_method VARCHAR(255) NOT NULL,
    cloudinary_public_id VARCHAR(255) NOT NULL,
    secure_receipt_url VARCHAR(2048) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(127) NOT NULL,
    file_size_bytes BIGINT UNSIGNED NOT NULL,
    customer_transaction_reference VARCHAR(255) DEFAULT NULL,
    submitted_amount DECIMAL(10,2) NOT NULL,
    review_status VARCHAR(32) NOT NULL DEFAULT 'Pending',
    submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_receipts_order_submitted (order_id, submitted_at),
    KEY idx_payment_receipts_review_status (review_status, submitted_at),
    CONSTRAINT fk_payment_receipts_order
        FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    telebirr_account_name VARCHAR(190) DEFAULT NULL,
    telebirr_account_number VARCHAR(80) DEFAULT NULL,
    cbe_birr_account_name VARCHAR(190) DEFAULT NULL,
    cbe_birr_account_number VARCHAR(80) DEFAULT NULL,
    customer_instructions TEXT DEFAULT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    updated_by_user_id INT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_payment_settings_updated_by (updated_by_user_id),
    CONSTRAINT fk_payment_settings_updated_by
        FOREIGN KEY (updated_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_audit_log (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    event_type VARCHAR(64) NOT NULL,
    previous_payment_status VARCHAR(255) DEFAULT NULL,
    new_payment_status VARCHAR(255) DEFAULT NULL,
    actor_type ENUM('customer', 'administrator', 'system') NOT NULL,
    actor_id INT DEFAULT NULL,
    transaction_reference_id VARCHAR(255) DEFAULT NULL,
    rejection_reason TEXT DEFAULT NULL,
    metadata_json LONGTEXT DEFAULT NULL,
    event_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_payment_audit_order_event (order_id, event_at),
    KEY idx_payment_audit_event_type (event_type),
    KEY idx_payment_audit_actor_id (actor_id),
    CONSTRAINT fk_payment_audit_order
        FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_audit_actor
        FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The marker is written only after all schema changes above have succeeded.
-- Every statement in this migration is safe to re-run against the resulting schema.
INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('001_payment_workflow');
