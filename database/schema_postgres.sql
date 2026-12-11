-- =====================================================================
-- ZUS Coffee E-Commerce Web Application (TMF3973 G03)
-- Module: MF-01 Account and Access Management  (FR-01, NFR-02)
-- Dialect: PostgreSQL  (Supabase)
-- =====================================================================
-- Paste into the Supabase SQL editor, or:
--   psql "$SUPABASE_CONN" -f database/schema_postgres.sql
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS outlets (
    id         SERIAL PRIMARY KEY,
    name       VARCHAR(100) NOT NULL UNIQUE,
    city       VARCHAR(60)  NOT NULL,
    is_active  SMALLINT     NOT NULL DEFAULT 1,
    created_at TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS users (
    id                SERIAL PRIMARY KEY,
    full_name         VARCHAR(100) NOT NULL,
    email             VARCHAR(190) NOT NULL UNIQUE,
    phone             VARCHAR(20),
    password_hash     VARCHAR(255) NOT NULL,
    role              VARCHAR(10)  NOT NULL DEFAULT 'customer'
                      CHECK (role IN ('customer','staff','admin')),
    status            VARCHAR(10)  NOT NULL DEFAULT 'pending'
                      CHECK (status IN ('pending','active','suspended')),
    outlet_id         INTEGER REFERENCES outlets (id) ON DELETE SET NULL,
    email_verified_at TIMESTAMPTZ,
    verify_token      CHAR(64) UNIQUE,
    verify_expires_at TIMESTAMPTZ,
    last_login_at     TIMESTAMPTZ,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT NOW(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_users_role_status ON users (role, status);

CREATE TABLE IF NOT EXISTS user_sessions (
    id              BIGSERIAL PRIMARY KEY,
    user_id         INTEGER  NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    session_hash    CHAR(64) NOT NULL UNIQUE,
    ip_address      VARCHAR(45),
    user_agent_hash CHAR(64),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    last_seen_at    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    revoked_at      TIMESTAMPTZ,
    revoke_reason   VARCHAR(40)
);
CREATE INDEX IF NOT EXISTS idx_sessions_user ON user_sessions (user_id, revoked_at);

CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGSERIAL PRIMARY KEY,
    email        VARCHAR(190) NOT NULL,
    ip_address   VARCHAR(45),
    success      SMALLINT     NOT NULL DEFAULT 0,
    attempted_at TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_attempts_email_time ON login_attempts (email, attempted_at);
CREATE INDEX IF NOT EXISTS idx_attempts_ip_time    ON login_attempts (ip_address, attempted_at);

CREATE TABLE IF NOT EXISTS auth_audit_log (
    id         BIGSERIAL PRIMARY KEY,
    user_id    INTEGER,
    event      VARCHAR(40)  NOT NULL,
    detail     VARCHAR(255),
    ip_address VARCHAR(45),
    created_at TIMESTAMPTZ  NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_audit_event_time ON auth_audit_log (event, created_at);

-- keep users.updated_at current (MySQL does this with ON UPDATE)
CREATE OR REPLACE FUNCTION set_updated_at() RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = NOW();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at BEFORE UPDATE ON users
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

INSERT INTO outlets (id, name, city) VALUES
    (1, 'ZUS Coffee UNIMAS',        'Kota Samarahan'),
    (2, 'ZUS Coffee Vivacity Mall', 'Kuching'),
    (3, 'ZUS Coffee Jalan Song',    'Kuching')
ON CONFLICT (id) DO NOTHING;
SELECT setval('outlets_id_seq', (SELECT MAX(id) FROM outlets));

-- NOTE on Supabase: this module connects with the SERVICE/Postgres
-- credentials over PDO, so Row Level Security is not the access-control
-- layer here - PHP enforces NFR-02. If you later expose these tables to
-- the browser through the Supabase REST API, enable RLS first.
