# Working on this repo (TMF3973 Group G03)

## One-time setup
```bash
git clone https://github.com/<org-or-owner>/zus-coffee.git
cd zus-coffee
cp config/config.sample.php config/config.php    # your own local settings
```
Import `database/schema_mysql.sql` into your local MySQL, then open
`http://localhost/zus/`.

`config/config.php` is git-ignored. If `git status` ever shows it, stop and
tell the team lead - it holds the database and Gmail passwords.

## Day to day
```bash
git checkout main
git pull                       # always start from the latest main
git checkout -b fr05-cart      # one branch per requirement, not per person
# ... work ...
php tests/selftest.php         # must still say 59 passed
git add -A
git commit -m "FR-05: add cart quantity update"
git push -u origin fr05-cart
```
Then open a pull request on GitHub and ask one teammate to review it. Merging
to `main` deploys to the live host automatically (see
`.github/workflows/deploy.yml`).

## Who owns what
| Area | Files |
|---|---|
| Account, session, access control (FR-01, MF-01, NFR-02) | `includes/`, `api/session.php`, `api/login.php`, `api/register.php`, `api/logout.php`, `api/members.php`, `login.html`, `register.html` |
| Menu and customisation (FR-02, FR-03) | `menu.html`, a new `api/products.php` |
| Outlet and fulfilment (FR-04) | `outlets` table, a new `api/outlets.php` |
| Cart and checkout (FR-05, FR-06) | new `api/cart.php`, `api/checkout.php`, `templates/customer-cart.html` |
| Orders and tracking (FR-07) | `customer/orders.php`, `templates/customer-orders.html`, `api/orders.php` |
| Product admin and reports (FR-08, 5.iii-5.v) | `admin/products.php`, `admin/reports.php` and their templates |
| Order queue (FR-09) | `staff/orders.php`, `templates/staff-orders.html` |

Touching a file outside your area? Say so in the pull request so the owner can
look at it.

## Rules that keep the security marks
1. Every protected page starts with `require_perm('...')` or `require_role('...')`.
2. Every query goes through `db_run($sql, [':param' => $value])`.
3. Every value printed into HTML goes through `e()` (PHP) or `UI.esc()` (JS).
4. Never add `style="..."` to markup - the Content-Security-Policy blocks it.
   Use a class from `assets/css/zus.css`.
5. Never commit a password, an API key or `config/config.php`.
