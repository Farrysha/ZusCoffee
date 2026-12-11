-- =====================================================================
-- ZUS Coffee E-Commerce Web Application (TMF3973 G03)
-- Module: MF-01 Account and Access Management  (FR-01, NFR-02)
-- Dialect: MySQL / MariaDB  (XAMPP, InfinityFree, ByetHost)
-- =====================================================================
-- Run once:  mysql -u root -p zus_coffee < database/schema_mysql.sql
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS outlets (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name         VARCHAR(100) NOT NULL,
    city         VARCHAR(60)  NOT NULL,
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_outlets_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- users : one table for every authenticated role (FR-01)
--   role    : customer | staff | admin   ('guest' is NOT stored - a guest
--             is simply the absence of a session, see includes/rbac.php)
--   status  : pending  -> registered but e-mail not yet verified
--             active   -> may log in
--             suspended-> blocked by an administrator
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    full_name         VARCHAR(100) NOT NULL,
    email             VARCHAR(190) NOT NULL,
    phone             VARCHAR(20)      NULL,
    password_hash     VARCHAR(255) NOT NULL,
    role              ENUM('customer','staff','admin') NOT NULL DEFAULT 'customer',
    status            ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
    outlet_id         INT UNSIGNED     NULL,   -- staff are tied to one outlet
    email_verified_at DATETIME         NULL,
    verify_token      CHAR(64)         NULL,
    verify_expires_at DATETIME         NULL,
    last_login_at     DATETIME         NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                   ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),          -- enforces AC-2 "duplicate e-mail"
    UNIQUE KEY uq_users_verify_token (verify_token),
    KEY idx_users_role_status (role, status),
    CONSTRAINT fk_users_outlet FOREIGN KEY (outlet_id)
        REFERENCES outlets (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- user_sessions : server-side record of every live session.
-- Lets the system (a) force-logout a user, (b) prove to the examiner
-- that logout really terminates the session (FR-01 AC-5).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_sessions (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NOT NULL,
    session_hash    CHAR(64)     NOT NULL,   -- sha256(PHP session id), never the raw id
    ip_address      VARCHAR(45)      NULL,
    user_agent_hash CHAR(64)         NULL,
    created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_seen_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at      DATETIME         NULL,
    revoke_reason   VARCHAR(40)      NULL,   -- logout | timeout | fingerprint | admin
    PRIMARY KEY (id),
    UNIQUE KEY uq_sessions_hash (session_hash),
    KEY idx_sessions_user (user_id, revoked_at),
    CONSTRAINT fk_sessions_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- login_attempts : brute-force throttling (NFR-02 / rubric "Security")
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email        VARCHAR(190) NOT NULL,
    ip_address   VARCHAR(45)      NULL,
    success      TINYINT(1)   NOT NULL DEFAULT 0,
    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_attempts_email_time (email, attempted_at),
    KEY idx_attempts_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- auth_audit_log : evidence trail for the demo & QA session
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS auth_audit_log (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id    INT UNSIGNED     NULL,
    event      VARCHAR(40)  NOT NULL,   -- register | login_ok | login_fail | logout | denied ...
    detail     VARCHAR(255)     NULL,
    ip_address VARCHAR(45)      NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_event_time (event, created_at),
    KEY idx_audit_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Seed outlets so a staff account can be attached to one (FR-04 owner
-- may replace this table later - keep the id values if you do).
-- ---------------------------------------------------------------------
INSERT INTO outlets (id, name, city) VALUES
    (1, 'ZUS Coffee UNIMAS',        'Kota Samarahan'),
    (2, 'ZUS Coffee Vivacity Mall', 'Kuching'),
    (3, 'ZUS Coffee Jalan Song',    'Kuching')
ON DUPLICATE KEY UPDATE name = VALUES(name);
