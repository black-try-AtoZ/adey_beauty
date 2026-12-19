-- Login throttling buckets; keys are SHA-256 hashes, not raw emails or IP addresses.
CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auth_login_attempts (
    bucket_key CHAR(64) NOT NULL PRIMARY KEY,
    attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL,
    blocked_until DATETIME NULL,
    INDEX idx_auth_login_blocked_until (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('008_login_rate_limits');
