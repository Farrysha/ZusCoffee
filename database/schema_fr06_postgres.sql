-- =====================================================================
-- FR-06 Dummy checkout & simulated payment
-- Owner: Member 5 - Darrel Deo Jaip (106946)
-- Dialect: PostgreSQL (Supabase)
-- Import AFTER schema_postgres.sql. Cart/menu tables are MySQL-first
-- in schema_fr03_fr04.sql; this file is the orders half only.
-- =====================================================================

CREATE TABLE IF NOT EXISTS orders (
    id                 BIGSERIAL PRIMARY KEY,
    order_code         VARCHAR(16)  NOT NULL UNIQUE,
    user_id            INTEGER      NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    outlet_id          INTEGER      NOT NULL REFERENCES outlets (id),
    status             VARCHAR(12)  NOT NULL DEFAULT 'Pending'
                       CHECK (status IN ('Pending','Preparing','Ready','Completed')),
    fulfilment_mode    VARCHAR(10)  NOT NULL
                       CHECK (fulfilment_mode IN ('pickup','delivery')),
    outlet_name        VARCHAR(100) NOT NULL,
    outlet_address     VARCHAR(200) NOT NULL,
    recipient_name     VARCHAR(100),
    recipient_phone    VARCHAR(20),
    address_line       VARCHAR(150),
    postcode           CHAR(5),
    area_name          VARCHAR(80),
    subtotal           NUMERIC(8,2) NOT NULL,
    delivery_fee       NUMERIC(6,2) NOT NULL DEFAULT 0,
    total              NUMERIC(8,2) NOT NULL,
    payment_last4      CHAR(4)      NOT NULL,
    prep_minutes       SMALLINT     NOT NULL,
    eta_minutes        SMALLINT     NOT NULL,
    idempotency_token  CHAR(64)     NOT NULL UNIQUE,
    created_at         TIMESTAMP    NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_orders_user ON orders (user_id, created_at);
CREATE INDEX IF NOT EXISTS idx_orders_outlet_status ON orders (outlet_id, status);

CREATE TABLE IF NOT EXISTS order_items (
    id               BIGSERIAL PRIMARY KEY,
    order_id         BIGINT       NOT NULL REFERENCES orders (id) ON DELETE CASCADE,
    product_id       INTEGER      NOT NULL,
    product_name     VARCHAR(100) NOT NULL,
    quantity         SMALLINT     NOT NULL,
    unit_price       NUMERIC(8,2) NOT NULL,
    line_total       NUMERIC(8,2) NOT NULL,
    options_summary  VARCHAR(255) NOT NULL,
    options_json     TEXT         NOT NULL,
    barista_note     VARCHAR(120),
    image            VARCHAR(60)  NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_order_items_order ON order_items (order_id);

CREATE TABLE IF NOT EXISTS checkout_tokens (
    token       CHAR(64) PRIMARY KEY,
    user_id     INTEGER     NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    outcome     VARCHAR(12) NOT NULL DEFAULT 'open'
                CHECK (outcome IN ('open','paid','failed','cancelled','expired')),
    order_id    BIGINT      REFERENCES orders (id) ON DELETE SET NULL,
    detail      VARCHAR(200),
    expires_at  TIMESTAMP   NOT NULL,
    created_at  TIMESTAMP   NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_checkout_user ON checkout_tokens (user_id, outcome);

CREATE TABLE IF NOT EXISTS order_daily_seq (
    seq_date  DATE PRIMARY KEY,
    last_no   INTEGER NOT NULL
);
