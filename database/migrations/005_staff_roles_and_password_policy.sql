-- Role-based staff access and mandatory first-login password changes.
-- Apply after migration 001 has created payment_workflow_migrations and payment_audit_log.

CREATE TABLE IF NOT EXISTS payment_workflow_migrations (
    migration_id VARCHAR(100) NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @role_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='role'),
    'SELECT 1',
    "ALTER TABLE users ADD COLUMN role ENUM('administrator','cashier','customer') NOT NULL DEFAULT 'customer' AFTER is_admin"
);
PREPARE role_column_stmt FROM @role_column_sql;
EXECUTE role_column_stmt;
DEALLOCATE PREPARE role_column_stmt;

SET @must_change_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='must_change_password'),
    'SELECT 1',
    'ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0'
);
PREPARE must_change_column_stmt FROM @must_change_column_sql;
EXECUTE must_change_column_stmt;
DEALLOCATE PREPARE must_change_column_stmt;

SET @password_changed_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='password_changed_at'),
    'SELECT 1',
    'ALTER TABLE users ADD COLUMN password_changed_at DATETIME DEFAULT NULL'
);
PREPARE password_changed_column_stmt FROM @password_changed_column_sql;
EXECUTE password_changed_column_stmt;
DEALLOCATE PREPARE password_changed_column_stmt;

SET @auth_version_column_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='auth_version'),
    'SELECT 1',
    'ALTER TABLE users ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 1'
);
PREPARE auth_version_column_stmt FROM @auth_version_column_sql;
EXECUTE auth_version_column_stmt;
DEALLOCATE PREPARE auth_version_column_stmt;

-- Idempotently promote legacy administrators after adding the role column.
-- Never overwrite an existing cashier or administrator role on a retry.
UPDATE users
SET role='administrator'
WHERE is_admin=1
  AND role='customer';

-- Expand audit actors before cashier payment actions are enabled.
ALTER TABLE payment_audit_log
    MODIFY COLUMN actor_type ENUM('customer','administrator','cashier','system') NOT NULL;

SET @users_role_index_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND INDEX_NAME='idx_users_role_created'),
    'SELECT 1',
    'ALTER TABLE users ADD KEY idx_users_role_created (role,created_at)'
);
PREPARE users_role_index_stmt FROM @users_role_index_sql;
EXECUTE users_role_index_stmt;
DEALLOCATE PREPARE users_role_index_stmt;

INSERT IGNORE INTO payment_workflow_migrations (migration_id)
VALUES ('005_staff_roles_and_password_policy');
