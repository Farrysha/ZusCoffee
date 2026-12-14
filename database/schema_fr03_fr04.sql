-- =====================================================================
-- ZUS Coffee E-Commerce Web Application (TMF3973 G03)
-- Module : MF-02 Item Details & Customisation   (FR-03)
--          MF-03 Outlet & Fulfilment Selection  (FR-04, EI-03)
-- Owner  : Member 3 - Nurirzam Zeana Binti Muhammad Zamri (102885)
-- Dialect: MySQL 5.7+/8 and MariaDB 10.x  (XAMPP, InfinityFree, ByetHost)
-- ---------------------------------------------------------------------
-- Run AFTER database/schema_mysql.sql (it needs `users` and `outlets`).
-- phpMyAdmin -> zus_coffee -> Import -> this file.
--
-- Design rules used in this file
--   * Prices live in the database, never in the browser. The JavaScript
--     shows a live total for speed, but api/cart-add.php recomputes the
--     price from these tables before anything is saved (price tampering).
--   * Options, their price deltas and the conflict rules are DATA, not
--     if-statements. Adding "Hazelnut syrup +RM1.50" is one INSERT.
--   * Existing tables owned by teammates are not altered. Extra outlet
--     fields go into `outlet_details` (1:1 with `outlets`), so FR-01's
--     `outlets` table and its ids stay exactly as they are.
--   * All prices and outlet data below are DEMO values for the prototype,
--     not ZUS Coffee's real menu prices or outlet list.
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. products  (shared with FR-02 Menu owner)
--    CREATE ... IF NOT EXISTS: if the FR-02 owner already created
--    `products`, this is skipped. FR-03 only needs the columns
--    id, name, category, description, base_price, image, is_active.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS products (
    id               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    name             VARCHAR(100)  NOT NULL,
    category         ENUM('coffee','non-coffee','food') NOT NULL DEFAULT 'coffee',
    description      VARCHAR(255)      NULL,
    base_price       DECIMAL(8,2)  NOT NULL,          -- RM, before options
    image            VARCHAR(60)       NULL,          -- file name in assets/img/
    is_active        TINYINT(1)    NOT NULL DEFAULT 1,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_products_name (name),
    KEY idx_products_cat (category, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. option_groups : one row per customisation question (MF-02)
--    selection  single -> radio buttons, exactly one answer
--               multi  -> checkboxes, 0..max_select answers
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS option_groups (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code         VARCHAR(30)  NOT NULL,              -- key used in the JSON payload
    label        VARCHAR(60)  NOT NULL,
    selection    ENUM('single','multi') NOT NULL DEFAULT 'single',
    is_required  TINYINT(1)   NOT NULL DEFAULT 1,
    max_select   TINYINT UNSIGNED NOT NULL DEFAULT 1,
    sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_option_groups_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. options : the answers, each with a price delta in RM
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS options (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    group_id     INT UNSIGNED NOT NULL,
    code         VARCHAR(30)  NOT NULL,
    label        VARCHAR(60)  NOT NULL,
    price_delta  DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    is_default   TINYINT(1)   NOT NULL DEFAULT 0,
    is_active    TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_options_group_code (group_id, code),
    CONSTRAINT fk_options_group FOREIGN KEY (group_id)
        REFERENCES option_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. product_option_groups : which questions a product asks
--    (an Americano has no milk, a chocolate has no espresso shot,
--     a croissant has no options at all)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS product_option_groups (
    product_id INT UNSIGNED NOT NULL,
    group_id   INT UNSIGNED NOT NULL,
    PRIMARY KEY (product_id, group_id),
    CONSTRAINT fk_pog_product FOREIGN KEY (product_id)
        REFERENCES products (id) ON DELETE CASCADE,
    CONSTRAINT fk_pog_group FOREIGN KEY (group_id)
        REFERENCES option_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. option_rules : pairs of options that cannot be chosen together.
--    Drives the "dynamic option toggling" on the page AND is re-checked
--    on the server, so a hand-crafted request cannot bypass it.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS option_rules (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    option_id     INT UNSIGNED NOT NULL,      -- when THIS is selected ...
    blocks_id     INT UNSIGNED NOT NULL,      -- ... THIS becomes unavailable
    reason        VARCHAR(120) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_option_rules_pair (option_id, blocks_id),
    CONSTRAINT fk_rules_option FOREIGN KEY (option_id) REFERENCES options (id) ON DELETE CASCADE,
    CONSTRAINT fk_rules_blocks FOREIGN KEY (blocks_id) REFERENCES options (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 6. outlet_details : 1:1 extension of FR-01's `outlets` table (MF-03)
--    closes_at <= opens_at means the outlet closes after midnight.
--    is_24h = 1 ignores both times.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS outlet_details (
    outlet_id        INT UNSIGNED NOT NULL,
    address          VARCHAR(200) NOT NULL,
    phone            VARCHAR(20)      NULL,
    opens_at         TIME         NOT NULL DEFAULT '08:00:00',
    closes_at        TIME         NOT NULL DEFAULT '22:00:00',
    is_24h           TINYINT(1)   NOT NULL DEFAULT 0,
    base_prep_min    TINYINT UNSIGNED NOT NULL DEFAULT 8,   -- quiet-hour prep time
    accepts_delivery TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (outlet_id),
    CONSTRAINT fk_outlet_details_outlet FOREIGN KEY (outlet_id)
        REFERENCES outlets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. delivery_zones : areas an outlet delivers to, with road distance.
--    The delivery fee is calculated from distance_km on the server
--    (includes/fulfilment.php -> delivery_fee_cents()).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS delivery_zones (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    outlet_id    INT UNSIGNED NOT NULL,
    area_name    VARCHAR(80)  NOT NULL,
    postcode     CHAR(5)      NOT NULL,
    distance_km  DECIMAL(4,1) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_zone (outlet_id, postcode, area_name),
    KEY idx_zone_postcode (postcode),
    CONSTRAINT fk_zones_outlet FOREIGN KEY (outlet_id)
        REFERENCES outlets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 8. cart_items : HAND-OFF TABLE to Member 4 (FR-05 Shopping Cart)
--    One row per distinct customised drink in a customer's cart.
--    Guests have no user id, so their cart lives in $_SESSION['cart']
--    only (see includes/cart_store.php) and is merged in after login.
--
--    item_hash = sha256(product id + chosen options + barista note), so
--    adding the same drink twice increases quantity instead of adding a
--    duplicate row (UNIQUE user_id + item_hash).
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cart_items (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          INT UNSIGNED  NOT NULL,
    product_id       INT UNSIGNED  NOT NULL,
    product_name     VARCHAR(100)  NOT NULL,     -- snapshot for the cart page
    quantity         TINYINT UNSIGNED NOT NULL DEFAULT 1,
    unit_price       DECIMAL(8,2)  NOT NULL,     -- base + option deltas, server-computed
    line_total       DECIMAL(8,2)  NOT NULL,     -- unit_price x quantity
    options_json     TEXT          NOT NULL,     -- structured selections, see cart_store.php
    options_summary  VARCHAR(255)  NOT NULL,     -- "Iced, Large, Oat Milk ..." for display
    barista_note     VARCHAR(120)      NULL,
    item_hash        CHAR(64)      NOT NULL,
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP
                                   ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cart_user_item (user_id, item_hash),
    KEY idx_cart_user (user_id),
    CONSTRAINT fk_cart_user    FOREIGN KEY (user_id)    REFERENCES users (id)    ON DELETE CASCADE,
    CONSTRAINT fk_cart_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 9. cart_fulfilment : HAND-OFF TABLE to Member 4 / FR-06 Checkout
--    One row per customer: how and where the current cart is fulfilled.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cart_fulfilment (
    user_id          INT UNSIGNED NOT NULL,
    mode             ENUM('pickup','delivery') NOT NULL,
    outlet_id        INT UNSIGNED NOT NULL,
    zone_id          INT UNSIGNED     NULL,       -- delivery only
    recipient_name   VARCHAR(100)     NULL,
    recipient_phone  VARCHAR(20)      NULL,
    address_line     VARCHAR(150)     NULL,
    postcode         CHAR(5)          NULL,
    distance_km      DECIMAL(4,1)     NULL,
    delivery_fee     DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    prep_minutes     SMALLINT UNSIGNED NOT NULL,
    eta_minutes      SMALLINT UNSIGNED NOT NULL,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
                                  ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_cf_user   FOREIGN KEY (user_id)   REFERENCES users (id)          ON DELETE CASCADE,
    CONSTRAINT fk_cf_outlet FOREIGN KEY (outlet_id) REFERENCES outlets (id),
    CONSTRAINT fk_cf_zone   FOREIGN KEY (zone_id)   REFERENCES delivery_zones (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =====================================================================
-- SEED DATA  (demo values for the prototype)
-- =====================================================================

-- Products. Fixed ids so product.html?id=1 always works in the demo.
INSERT INTO products (id, name, category, description, base_price, image) VALUES
 (1, 'CEO Latte',          'coffee',     'Our signature double-shot latte, smooth and bold.',          11.90, 'iced-latte.svg'),
 (2, 'Spanish Latte',      'coffee',     'Espresso with sweetened milk for a creamy finish.',          12.90, 'iced-latte.svg'),
 (3, 'Americano',          'coffee',     'Espresso topped with water. Clean, simple, no milk.',         7.90, 'hot-latte.svg'),
 (4, 'Buttercreme Latte',  'coffee',     'Latte with a buttery cream note.',                           12.90, 'iced-latte.svg'),
 (5, 'Gula Melaka Latte',  'coffee',     'Espresso, milk and Malaysian palm sugar.',                   12.90, 'iced-latte.svg'),
 (6, 'Velvet Chocolate',   'non-coffee', 'Rich chocolate with milk. No coffee.',                       10.90, 'hot-latte.svg'),
 (7, 'Matcha Latte',       'non-coffee', 'Japanese matcha whisked into milk.',                         12.90, 'iced-latte.svg'),
 (8, 'Butter Croissant',   'food',       'Flaky all-butter croissant, warmed on request.',              6.90, 'logo-monogram.svg')
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Option groups (the seven customisation questions in FR-03 / MF-02)
INSERT INTO option_groups (id, code, label, selection, is_required, max_select, sort_order) VALUES
 (1, 'temperature', 'Temperature',   'single', 1, 1, 1),
 (2, 'size',        'Cup Size',      'single', 1, 1, 2),
 (3, 'espresso',    'Espresso Shot', 'single', 1, 1, 3),
 (4, 'sugar',       'Sugar Level',   'single', 1, 1, 4),
 (5, 'milk',        'Milk Type',     'single', 1, 1, 5),
 (6, 'addons',      'Add-ons',       'multi',  0, 2, 6)
ON DUPLICATE KEY UPDATE label = VALUES(label);

INSERT INTO options (id, group_id, code, label, price_delta, is_default, sort_order) VALUES
 -- temperature
 ( 1, 1, 'iced',        'Iced',            0.00, 1, 1),
 ( 2, 1, 'hot',         'Hot',             0.00, 0, 2),
 -- size
 ( 3, 2, 'regular',     'Regular',         0.00, 1, 1),
 ( 4, 2, 'large',       'Large',           2.00, 0, 2),
 -- espresso
 ( 5, 3, 'standard',    'Standard',        0.00, 1, 1),
 ( 6, 3, 'extra',       'Extra Shot',      2.00, 0, 2),
 -- sugar
 ( 7, 4, 'normal',      'Normal',          0.00, 1, 1),
 ( 8, 4, 'less',        'Less Sugar',      0.00, 0, 2),
 ( 9, 4, 'half',        'Half Sugar',      0.00, 0, 3),
 (10, 4, 'none',        'No Sugar',        0.00, 0, 4),
 -- milk
 (11, 5, 'fresh',       'Fresh Milk',      0.00, 1, 1),
 (12, 5, 'oat',         'Oat Milk',        2.00, 0, 2),
 (13, 5, 'soy',         'Soy Milk',        1.50, 0, 3),
 -- add-ons (max 2)
 (14, 6, 'whipped',     'Whipped Cream',   1.50, 0, 1),
 (15, 6, 'caramel',     'Caramel Drizzle', 1.00, 0, 2),
 (16, 6, 'gula_melaka', 'Gula Melaka',     1.50, 0, 3)
ON DUPLICATE KEY UPDATE label = VALUES(label), price_delta = VALUES(price_delta);

-- Which questions each product asks
INSERT IGNORE INTO product_option_groups (product_id, group_id) VALUES
 -- milk-based coffees: all six groups
 (1,1),(1,2),(1,3),(1,4),(1,5),(1,6),
 (2,1),(2,2),(2,3),(2,4),(2,5),(2,6),
 (4,1),(4,2),(4,3),(4,4),(4,5),(4,6),
 (5,1),(5,2),(5,3),(5,4),(5,5),(5,6),
 -- Americano: no milk, no add-ons
 (3,1),(3,2),(3,3),(3,4),
 -- non-coffee: no espresso shot
 (6,1),(6,2),(6,4),(6,5),(6,6),
 (7,1),(7,2),(7,4),(7,5),(7,6);
 -- product 8 (croissant): no groups -> quantity + note only

-- Conflict rules (dynamic option toggling)
INSERT IGNORE INTO option_rules (option_id, blocks_id, reason) VALUES
 ( 2, 14, 'Whipped cream melts on hot drinks, so it is for iced drinks only.'),
 (10, 15, 'Caramel drizzle is a sugar syrup, so it is not offered with No Sugar.'),
 (10, 16, 'Gula Melaka is palm sugar, so it is not offered with No Sugar.');

-- Outlets: ids 1-3 come from schema_mysql.sql (FR-01). Two more for FR-04.
INSERT INTO outlets (id, name, city) VALUES
 (4, 'ZUS Coffee Kuching Waterfront', 'Kuching'),
 (5, 'ZUS Coffee Batu Kawa Drive-Thru', 'Kuching')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO outlet_details
 (outlet_id, address, phone, opens_at, closes_at, is_24h, base_prep_min, accepts_delivery) VALUES
 (1, 'Jalan Datuk Mohammad Musa, 94300 Kota Samarahan', '082-000 101', '08:00', '22:00', 0,  7, 1),
 (2, 'Vivacity Megamall, Jalan Wan Alwi, 93350 Kuching', '082-000 102', '10:00', '22:00', 0, 10, 1),
 (3, 'Jalan Song, 93350 Kuching',                        '082-000 103', '07:30', '23:00', 0,  8, 1),
 (4, 'Main Bazaar, 93000 Kuching',                       '082-000 104', '08:00', '00:00', 0,  9, 0),
 (5, 'Jalan Batu Kawa, 93250 Kuching',                   '082-000 105', '00:00', '00:00', 1,  6, 1)
ON DUPLICATE KEY UPDATE address = VALUES(address);

-- Delivery zones (demo distances, road km from the outlet)
INSERT IGNORE INTO delivery_zones (outlet_id, area_name, postcode, distance_km) VALUES
 (1, 'UNIMAS Campus',          '94300',  1.2),
 (1, 'Desa Ilmu',              '94300',  2.8),
 (1, 'Taman Samarindah',       '94300',  6.5),
 (2, 'Tabuan Jaya',            '93350',  2.1),
 (2, 'Jalan Wan Alwi',         '93350',  0.8),
 (2, 'BDC Stutong',            '93350',  4.6),
 (2, 'Kuching City Centre',    '93000',  7.9),
 (3, 'Jalan Song',             '93350',  0.6),
 (3, 'Tabuan Jaya',            '93350',  3.4),
 (3, 'Kenyalang Park',         '93300',  5.2),
 (3, 'Petra Jaya',             '93050',  9.4),
 (5, 'Batu Kawa',              '93250',  1.0),
 (5, 'Matang Jaya',            '93050',  4.9),
 (5, 'Kuching City Centre',    '93000',  8.7);
