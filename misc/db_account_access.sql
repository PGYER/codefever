-- Existing sessions have no version and must sign in again. Empty addresses
-- belong to phone-only accounts and do not participate in uniqueness checks.
SET @ddl = IF(EXISTS(
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cc_users' AND COLUMN_NAME = 'u_auth_version'
), 'SELECT 1', 'ALTER TABLE cc_users ADD COLUMN u_auth_version CHAR(32) NOT NULL DEFAULT ''''');
PREPARE migration FROM @ddl;
EXECUTE migration;
DEALLOCATE PREPARE migration;

SET @ddl = IF(EXISTS(
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'cc_users' AND INDEX_NAME = 'unique_login_email'
), 'SELECT 1', 'ALTER TABLE cc_users
    ADD COLUMN u_login_email VARCHAR(255) GENERATED ALWAYS AS (NULLIF(u_email, '''')) VIRTUAL,
    ADD UNIQUE INDEX unique_login_email (u_login_email)');
PREPARE migration FROM @ddl;
EXECUTE migration;
DEALLOCATE PREPARE migration;
