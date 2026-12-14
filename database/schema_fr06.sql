-- =====================================================================
-- ZUS Coffee E-Commerce Web Application (TMF3973 G03)
-- Module: FR-06 Dummy checkout & simulated payment  (MF-04, EI-01, C-01, NFR-03)
-- Owner: Member 5 - Darrel Deo Jaip (106946)
-- Dialect: MySQL / MariaDB
-- =====================================================================
-- Import AFTER database/schema_mysql.sql (users, outlets).
-- Cart and menu tables come from database/schema_fr03_fr04.sql.
-- Safe to import twice.
--
-- Only a SUCCESSFUL simulated payment inserts into `orders`.
-- A declined or cancelled payment does not: the cart tables are left as they are.
-- `checkout_tokens.token` is the idempotency key (NFR-03). Replaying it
-- returns the original result instead of placing a second order.
--
-- Hand-off for Member 6 (FR-07 / FR-09):
--   orders.user_id, orders.outlet_id, orders.status
--   status is exactly Pending | Preparing | Ready | Completed
--   new paid orders start as Pending
--   line snapshots live in order_items (the cart is emptied on success)
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS orders (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_code         VARCHAR(16)   NOT NULL,          -- ZUS + yymmdd + sequence, e.g. ZUS261214001
    user_id            INT UNSIGNED  NOT NULL,
    outlet_id          INT UNSIGNED  NOT NULL,
    status             ENUM('Pending','Preparing','Ready','Completed') NOT NULL DEFAULT 'Pending',
    fulfilment_mode    ENUM('pickup','delivery') NOT NULL,
    outlet_name        VARCHAR(100)  NOT NULL,
    outlet_address     VARCHAR(200)  NOT NULL,
    recipient_name     VARCHAR(100)      NULL,
    recipient_phone    VARCHAR(20)       NULL,
    address_line       VARCHAR(150)      NULL,
    postcode           CHAR(5)           NULL,
    area_name          VARCHAR(80)       NULL,
    subtotal           DECIMAL(8,2)  NOT NULL,
    delivery_fee       DECIMAL(6,2)  NOT NULL DEFAULT 0.00,
    total              DECIMAL(8,2)  NOT NULL,
    payment_last4      CHAR(4)       NOT NULL,          -- demo card only; full number is never stored
    prep_minutes       SMALLINT UNSIGNED NOT NULL,
    eta_minutes        SMALLINT UNSIGNED NOT NULL,
    idempotency_token  CHAR(64)      NOT NULL,
    created_at         DATETIME      NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_code (order_code),
    UNIQUE KEY uq_orders_token (idempotency_token),
    KEY idx_orders_user (user_id, created_at),
    KEY idx_orders_outlet_status (outlet_id, status),
    CONSTRAINT fk_orders_user   FOREIGN KEY (user_id)   REFERENCES users (id)    ON DELETE CASCADE,
    CONSTRAINT fk_orders_outlet FOREIGN KEY (outlet_id) REFERENCES outlets (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id         BIGINT UNSIGNED NOT NULL,
    product_id       INT UNSIGNED  NOT NULL,            -- snapshot; no FK so a later catalog edit cannot erase history
    product_name     VARCHAR(100)  NOT NULL,
    quantity         TINYINT UNSIGNED NOT NULL,
    unit_price       DECIMAL(8,2)  NOT NULL,
    line_total       DECIMAL(8,2)  NOT NULL,
    options_summary  VARCHAR(255)  NOT NULL,
    options_json     TEXT          NOT NULL,
    barista_note     VARCHAR(120)      NULL,
    image            VARCHAR(60)   NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id)
        REFERENCES orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per checkout attempt. outcome stays open until pay / decline / cancel.
CREATE TABLE IF NOT EXISTS checkout_tokens (
    token       CHAR(64)     NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    outcome     ENUM('open','paid','failed','cancelled','expired') NOT NULL DEFAULT 'open',
    order_id    BIGINT UNSIGNED NULL,
    detail      VARCHAR(200)     NULL,
    expires_at  DATETIME     NOT NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (token),
    KEY idx_checkout_user (user_id, outcome),
    CONSTRAINT fk_checkout_user  FOREIGN KEY (user_id)  REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_checkout_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Daily sequence so two payments cannot be given the same order code.
CREATE TABLE IF NOT EXISTS order_daily_seq (
    seq_date  DATE NOT NULL,
    last_no   INT UNSIGNED NOT NULL,
    PRIMARY KEY (seq_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
