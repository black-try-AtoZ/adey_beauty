-- Chapa hosted checkout attempts and webhook delivery deduplication.
-- Adds new tables only; existing orders, payments, and receipts are preserved.
-- Requires migrations 001 and 002 to have been applied first.

CREATE TABLE IF NOT EXISTS chapa_payment_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    user_id INT NOT NULL,
    merchant_reference VARCHAR(20) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chapa_reference VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    idempotency_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    amount_minor BIGINT UNSIGNED NOT NULL,
    currency CHAR(3) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'ETB',
    mode VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'test',
    status VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'INITIALIZING',
    checkout_url VARCHAR(2048) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_chapa_attempt_merchant_reference (merchant_reference),
    UNIQUE KEY uq_chapa_attempt_provider_reference (chapa_reference),
    UNIQUE KEY uq_chapa_attempt_idempotency_key (idempotency_key),
    KEY idx_chapa_attempt_order_created (order_id, created_at),
    KEY idx_chapa_attempt_user (user_id),
    CONSTRAINT fk_chapa_attempt_order
        FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE RESTRICT,
    CONSTRAINT fk_chapa_attempt_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS chapa_webhook_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    payload_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    merchant_reference VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
    event_type VARCHAR(100) NOT NULL,
    processing_result VARCHAR(32) NOT NULL,
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    processed_at DATETIME DEFAULT NULL,
    UNIQUE KEY uq_chapa_webhook_payload_hash (payload_sha256),
    KEY idx_chapa_webhook_merchant_reference (merchant_reference, received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('003_chapa_payments');
