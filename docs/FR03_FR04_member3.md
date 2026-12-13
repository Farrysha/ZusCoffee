# FR-03 / FR-04 module: Item Customisation + Outlet & Fulfilment
**Member 3: Nurirzam Zeana Binti Muhammad Zamri (102885), TMF3973 Group G03**

Covers **FR-03 / MF-02** (item details, customisation, live price) and
**FR-04 / MF-03 / EI-03** (pickup or delivery, outlet selector with hours and
live prep time, delivery address validation, delivery fee). Built on the
team's FR-01 core: same `db_run()`, `can()`, `clean()`, `api_csrf_guard()`,
`UI.esc`/`ZUS.post`, same `zus.css` tokens. No team file is modified.

## 1. Files (all new)

```
database/schema_fr03_fr04.sql   products, option_groups, options, product_option_groups,
                                option_rules, outlet_details, delivery_zones,
                                cart_items, cart_fulfilment  + demo seed
includes/customize.php          catalogue_load(), customize_quote()  <- authoritative price
includes/fulfilment.php         outlet_status(), outlet_prep(), delivery_fee_cents(), validators
includes/cart_store.php         HAND-OFF to Member 4: cart_add_item(), cart_save_fulfilment(),
                                cart_snapshot(), cart_mode(), cart_require_customer()
api/_order_boot.php             team _boot.php + module includes + JSON 403 guard
api/product-options.php         GET product + options + rules (public)
api/cart-add.php                POST add customised item (customer only; guest 401, staff 403)
api/outlets.php                 GET outlets with live status; ?zones=ID delivery areas
api/fulfilment.php              GET saved choice + cart summary; POST save choice
product.html                    FR-03 page   (product.html?id=1 ... 8)
fulfilment.html                 FR-04 page
assets/css/order.css            module styles, zus.css tokens + gold accent
assets/js/customize.js          live price, option toggling, add to cart
assets/js/fulfilment.js         mode toggle, live outlet refresh, fee, validation
tests/selftest_order.php        59 checks, no database needed
```

## 2. Install (after the team's `schema_mysql.sql`)
1. phpMyAdmin → `zus_coffee` → Import → `database/schema_fr03_fr04.sql`
   (safe to import twice).
2. Open `product.html?id=1` and `fulfilment.html`.
3. `php tests/selftest_order.php` → **59 passed, 0 failed**;
   `php tests/selftest.php` still **59 passed**.

## 3. Hand-off contract for Member 4 (Amirul, FR-05 Cart)

```php
require_once __DIR__ . '/../includes/cart_store.php';
$cart = cart_snapshot();   // the logged-in customer's cart from MySQL
// $cart['items'][n]: id, item_hash, product_id, name, image, quantity,
//                    unit_price, line_total, options[], summary, note
// $cart['fulfilment']: mode, outlet_id, outlet_name, area, address_line,
//                    postcode, delivery_fee, prep_minutes, eta_minutes
```
* Update or remove a line with `WHERE id = :id AND user_id = :uid` (ownership).
* At checkout (FR-06), re-price each line with `customize_quote()` and
  recompute the fee with `delivery_fee_cents($km, $subtotalCents)`, since
  the free-delivery rule depends on the final subtotal.
* Cart link used by my pages: `customer/cart.php`. Change it in
  `product.html` and `fulfilment.html` if the cart page has another name.

## 4. Small asks to other owners
* **FR-01 (RBAC):** following the SRS, guests are **view only**. My module does
  not use `cart.preview`; it can be removed from the guest row in
  `includes/rbac.php` if the group wants the matrix to say the same thing.
* **FR-02 (menu):** link each drink to `product.html?id=<products.id>`. If you
  create `products` yourself, keep the columns `id, name, category,
  description, base_price, image, is_active`.
* **FR-09 (orders):** prep time reads `orders(outlet_id, status)` for statuses
  `Pending`/`Preparing` once that table exists; until then the queue counts 0.
* **Repo:** `README.md` still contains `<<<<<<< HEAD` / `>>>>>>> origin/main`
  merge-conflict markers. The team lead should resolve them.

## 5. Business rules (demo values)
| Rule | Value |
|---|---|
| Large / Extra shot / Oat / Soy | +RM 2.00 / +2.00 / +2.00 / +1.50 |
| Whipped cream / Caramel / Gula Melaka | +RM 1.50 / +1.00 / +1.50, max 2 add-ons |
| Conflicts | Hot ✕ Whipped cream · No Sugar ✕ Caramel · No Sugar ✕ Gula Melaka |
| Quantity | 1–10 per line; same drink + options + note merges into one line |
| Barista note | optional, ≤120 chars, letters (any language), digits, `. , ! ? ' - ( ) /` |
| Delivery fee | RM 3.00 first 3 km + RM 0.80 per started km, max 10 km, free from RM 40 |
| Prep time | outlet base + 4 min at peak (7–9:30, 12–2, 5–7) + 2 min per open order (cap 20) |
| Status | Open / Closing soon (≤30 min) / Closed, in Asia/Kuching time |
| Who can order | Customer only. Guest: view options, prices, outlets, fees; button says "Log in to order" (server 401). Staff/Admin: view only (server 403) |

## 6. Demo script (5 minutes)
1. `product.html?id=1`: click Large, Oat, Caramel → total moves RM 11.90 → 13.90 → 15.90 → 16.90 with no reload.
2. Tick Whipped cream, then switch to **Hot** → whipped cream is removed, struck out, gold hint explains why.
3. Pick **No Sugar** → Caramel and Gula Melaka lock. Tick 2 add-ons → third locks.
4. Type `<b>` in the note → inline error. Add to cart → toast with server price.
5. DevTools → Network → show the POST body has **no price**; phpMyAdmin → `cart_items` row.
6. `fulfilment.html`: switch to Delivery → Waterfront greys out ("pickup only").
   Type postcode 93350 → area list narrows → fee and ETA update → Confirm.
7. Show `cart_fulfilment` row. Log out → as a guest the button says "Log in to order" and leads to login.
   Log in as staff → Add to cart is disabled; `auth_audit_log` has the denials.
