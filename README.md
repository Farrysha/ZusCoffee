# Account, Session & Access Control module
**ZUS Coffee E-Commerce Web Application — TMF3973 Web Application Development, Group G03**

Covers **FR-01 (Account Registration and Login)**, **MF-01 (Account and Access
Management)** and **NFR-02 (Role-Based Access Control)** for all four user
classes in the SRS: Guest User, Registered Customer, Outlet Staff,
Administrator.

Front end: **HTML5, CSS3 and plain JavaScript**. Back end: **PHP 8 + PDO** over
**MySQL / MariaDB** (a PostgreSQL schema is included for Supabase). No CMS, no
front-end or back-end framework, no Composer package — which keeps the group
inside "Other Requirements" 2 and 3 of the project brief.

> **Number of roles.** The brief asks for three user types (Public, Registered
> Member, Administrator). The SRS adds Outlet Staff as a fourth class
> (Table 3.2). This module implements all four: Guest = Public User,
> Registered Customer = Registered Member, plus Outlet Staff and Administrator.

---

## 1. How it is put together

Three layers, so each part of the team works in the language it knows:

```
  BROWSER                           SERVER                        DATABASE
  ─────────────────────────         ───────────────────────       ──────────
  index.html                        api/session.php               users
  login.html                        api/login.php                 user_sessions
  register.html       fetch()       api/register.php      PDO     login_attempts
  menu.html          ──────────►    api/members.php     ────────► auth_audit_log
  templates/*.html    JSON          api/stats.php                 outlets
  assets/css/zus.css                api/audit.php
  assets/js/*.js                    api/account.php
                                    includes/  (session, RBAC, validation)
```

* **Pages are HTML.** `index.html`, `login.html`, `register.html`, `menu.html`
  and `verify.html` are ordinary HTML files — open them in VS Code and they
  read like web pages. The screens that need a guard (`customer/`, `staff/`,
  `admin/`) are 12-line PHP files whose markup lives in `templates/*.html`,
  also plain HTML.
* **Styling is one stylesheet**, `assets/css/zus.css`.
* **Behaviour is JavaScript**, in `assets/js/`. Forms submit with `fetch()`,
  tables search and page without a reload, the password checklist ticks as you
  type — this is where the rubric's LU4 marks live.
* **Security is PHP.** Password hashing, sessions, the permission matrix,
  prepared statements, CSRF, throttling and the audit trail all run on the
  server, where the browser cannot reach them.

### Why the guard stays in PHP
A static page can be opened by anyone, so access control cannot live in
JavaScript — a visitor could edit it. Here, `admin/members.php` calls
`require_perm('member.view')` **before** any HTML is sent, and
`api/members.php` repeats the check before any data is read. A customer who
types the admin URL gets a 403 page; a customer who calls the endpoint
directly with `fetch` gets `403 {"ok":false}`. Both are recorded in the audit
log.

### What a request looks like
```
1. Browser  GET  /admin/members.php
2. PHP      session_boot()  -> cookie checked, timeouts, fingerprint
            require_perm('member.view')  -> 403 + audit entry if not allowed
            render_page('admin-members.html', ...)  -> HTML, no data yet
3. Browser  assets/js/workspace.js runs
            fetch('../api/members.php?q=&sort=newest&page=1')
4. PHP      same guard again, prepared statement, JSON out
5. Browser  UI.esc() on every value, rows written into the table
```

---

## 2. File map

```
index.html                 main page - requirement 9 ("index.html or index.php")
login.html                 customer + staff portals in one page (SRS 4.1.2.1, 4.1.3.1)
register.html              member registration (requirement 3)
menu.html                  PLACEHOLDER (FR-02 owner) - shows the guest boundary
verify.html                e-mail verification landing page
403.php                    access denied page (rendered by the guard)
.htaccess                  entry point, no directory listing, blocked file types, headers

api/                       the JSON endpoints - this is the PHP the front end talks to
  _boot.php                one require: config, PDO, session, RBAC, JSON helpers
  session.php              who am I, what may I do, CSRF token
  register.php             FR-01 AC-1, AC-2
  login.php                FR-01 AC-3      logout.php   FR-01 AC-5
  check-email.php          live "already registered?" check
  account.php              own profile (GET + POST)      password.php  change own password
  members.php              read members (5.ii)           member-status.php  suspend/reactivate
  audit.php                access log       stats.php    dashboard figures
  verify.php               e-mail verification

templates/                 page markup - pure HTML, no PHP tags
  layout-app.html          storefront shell (SRS 4.1.2.7)
  layout-workspace.html    staff + admin shell (SRS 4.1.3.2)
  customer-dashboard.html  customer-orders.html  customer-profile.html
  admin-dashboard.html     admin-members.html    admin-audit.html
  staff-orders.html        403.html

assets/
  css/zus.css              the whole design system, one file
  js/api.js                fetch wrapper: CSRF token, session, error handling
  js/ui.js                 escaping, alerts, toasts, password reveal, drawer, logout
  js/validate.js           the form rules, mirrored from includes/validate.php
  js/auth.js               login and registration screens
  js/account.js            customer dashboard, profile, password
  js/workspace.js          admin dashboard, member table, access log
  js/home.js               index.html permission list
  img/*.svg                original illustrations + placeholder monogram

includes/                  the security core (unchanged by the HTML rewrite)
  bootstrap.php            one require for every page and endpoint
  security.php             e(), CSRF, security headers, traversal + redirect guards
  validate.php             name / e-mail / password rules (requirement 3)
  session.php              hardened sessions, timeouts, fingerprint, revocation
  rbac.php                 THE permission matrix + page guards        NFR-02
  auth.php                 register, login, throttling, logout, password change
  response.php             JSON helpers, API CSRF, session payload
  view.php                 render_page(): guard -> template -> layout
  mailer.php               SMTP client for a Gmail app password
  flash.php                one-shot messages across a redirect

customer/dashboard.php  orders.php  profile.php     12-16 line guarded controllers
staff/orders.php
admin/dashboard.php     members.php  audit.php

config/config.sample.php   copy to config.php (git-ignored) and fill in
config/db.php              PDO factory, prepared-statement helpers
database/schema_mysql.sql       XAMPP / InfinityFree / ByetHost / Hostinger
database/schema_postgres.sql    Supabase
tools/create_account.php        one-time staff/admin seeding - DELETE BEFORE SUBMISSION
tests/selftest.php              59 automated checks, no database needed
.github/workflows/deploy.yml    push to main -> lint, self-test, FTP upload
.github/CONTRIBUTING.md         branch, review and ownership rules for the group
```

---

## 3. Design

### 3.1 Roles and permissions

`guest` is **not** a database row — it is the absence of a session. Only
`customer`, `staff` and `admin` exist in `users.role`.

Pages and endpoints never test a role name; they ask for a permission:

```php
require_perm('cart.manage');                          // page or endpoint guard
require_role('admin');                                // where a role reads better
require_owner_or_perm($ownerId, 'order.view_all');    // object-level check
```

| Permission | Guest | Customer | Staff | Admin |
|---|:--:|:--:|:--:|:--:|
| `catalog.view`, `product.customize`, `outlet.select`, `account.register` | ✓ | ✓ | ✓ | ✓ |
| `cart.preview` | ✓ | | | |
| `cart.manage`, `checkout.submit` | | ✓ | | |
| `order.view_own`, `receipt.view_own` | | ✓ | | |
| `profile.edit` | | ✓ | ✓ | ✓ |
| `orderqueue.view`, `order.update_status` | | | ✓ | ✓ |
| `member.view`, `member.suspend` | | | | ✓ |
| `product.manage` | | | | ✓ |
| `order.view_all`, `report.view`, `audit.view` | | | | ✓ |

Two deliberate decisions:

* **Staff is not a superset of Customer.** An outlet staff account cannot check
  out. FR-09 AC-3 limits staff to order viewing and status updates.
* **Role is not enough for order records.** FR-07 AC-2 requires that a customer
  cannot read another customer's orders, so single-record pages use
  `require_owner_or_perm()`.

### 3.2 Database

| Table | Purpose |
|---|---|
| `users` | one row per authenticated account; `role`, `status`, `outlet_id`, bcrypt `password_hash` |
| `outlets` | outlet list so a staff account can be scoped (FR-04 owner may replace it) |
| `user_sessions` | server-side record of every live session: `sha256(session id)`, IP, UA hash, `revoked_at` |
| `login_attempts` | brute-force throttling, per e-mail and per IP |
| `auth_audit_log` | register / login / denial / lock-out trail |

`users.email` carries a UNIQUE index, so a duplicate registration is refused by
the database even if two people submit at the same instant (FR-01 AC-2).

### 3.3 Session lifecycle

1. **Login** — `password_verify()`, then `session_regenerate_id(true)` (defeats
   session fixation), `$_SESSION` populated, a row written to `user_sessions`.
2. **Every request** — idle timeout (30 min), absolute lifetime (8 h),
   user-agent + IP fingerprint, and the `user_sessions` row must still be live.
   The session id rotates every 10 minutes.
3. **Logout** — the row is revoked, `$_SESSION` emptied, cookie expired,
   `session_destroy()`. Protected pages then bounce to the login page.
4. **Forced logout** — suspending a member, or changing a password, revokes
   that account's other sessions immediately.

Cookie: `HttpOnly`, `SameSite=Lax`, `Secure` once the prototype is on HTTPS.

### 3.4 Registration rules (requirement 3)

| Field | Rule |
|---|---|
| Full name | letters only; spaces, `-` and `'` allowed *between* words, 3–100 chars |
| Email | `FILTER_VALIDATE_EMAIL`, max 190 chars, lower-cased, unique |
| Password | 6–8 characters, ≥1 uppercase, ≥1 number, ≥1 special `!@#$%^&*()-_=+[]{};:,.?`, no spaces, `type="password"` |
| Phone | optional, 8–15 digits, optional leading `+` |

The rules exist twice on purpose: `includes/validate.php` decides,
`assets/js/validate.js` gives instant feedback. Passwords are stored as
**bcrypt, cost 12**.

### 3.5 Interface

Rebuilt from the SRS figures, so the prototype and the report show the same
product:

| SRS figure | Implemented as |
|---|---|
| 4.1.2.1 Account Registration and Log In | `login.html`, `register.html` — navy brand panel left, form column right |
| 4.1.3.1 Admin Login | `login.html?portal=staff` — same page, admin copy and a feature list |
| 4.1.2.7 Order History | `templates/layout-app.html` + `customer-orders.html` |
| 4.1.3.2 Admin Dashboard | `templates/layout-workspace.html` + `admin-dashboard.html` |

Design tokens (navy `#111A3F`, cream `#FAF5EE`, accent `#2F4BA0`, radii,
shadows) sit at the top of `zus.css`; change a colour once and every page
follows. Typography uses the system sans plus a serif stack for display
headings, so no web font is downloaded.

`assets/img/iced-latte.svg` and `hot-latte.svg` are original illustrations
drawn for this project. `logo-monogram.svg` is a **neutral placeholder, not the
ZUS Coffee logo** — replace it with the group's own artwork if the lecturer
allows brand assets.

**No inline styles anywhere.** The Content-Security-Policy is
`style-src 'self'`, which blocks every `style="..."` attribute — inline styles
are one of the ways a stored-XSS payload gets rendered. Spacing and sizing live
in utility classes at the bottom of the stylesheet.

**Responsiveness** (LU2 & 3, NFR-06): flexbox and grid with percentage and
`minmax()` widths, `clamp()` typography, SVG media, `min-width:0` on every grid
child, `prefers-reduced-motion` and print rules. Verified at 390 px, 820 px and
1440 px: **0 px of horizontal overflow on every screen**. On a phone the
workspace sidebar becomes a drawer behind the hamburger button.

---

## 4. Setting it up

### XAMPP (local)

1. Copy the folder to `C:\xampp\htdocs\zus`.
2. phpMyAdmin → **New** → database `zus_coffee` → **Import**
   `database/schema_mysql.sql`.
3. Open `config/config.php` and check `BASE_URL` and the `DB_*` values (the
   defaults match XAMPP). Set `MAIL_ENABLED` to `false` until step 6.
4. Open `http://localhost/zus/` — the storefront, with a **Guest** chip.
5. Create the first administrator and a staff account:
   `http://localhost/zus/tools/create_account.php?key=<SETUP_KEY from config.php>`
   Passwords must satisfy the five rules — `Zus@123` works, `admin123` does not.
6. Gmail: 2-Step Verification → App passwords → paste the 16 characters into
   `SMTP_PASS`, set `MAIL_FROM` and `SMTP_USER` to the same address, and set
   `MAIL_ENABLED` back to `true`.
7. `C:\xampp\php\php.exe tests\selftest.php` → **59 passed, 0 failed**.

### Supabase / PostgreSQL

Run `database/schema_postgres.sql`, then switch `config.php` to the `pgsql`
block in `config.sample.php`. Every query in the module is portable; only
`config.php` changes.

> Free InfinityFree and ByetHost accounts block **outbound** connections, which
> breaks both Supabase (5432/6543) and Gmail SMTP (465/587) from the server.
> On those hosts use the host's own MySQL. Mail falls back to
> `storage/mail.log` so registration never fails, but the rubric asks for a
> working e-mail notification, so prove it on the live URL early.

---

## 5. Working as a group: GitHub → live host

GitHub holds the code; the PHP + MySQL host runs it. GitHub Pages cannot run
PHP, so it is not the live site.

```
teammate's laptop ──push──► GitHub (main)  ──GitHub Action (FTP)──► InfinityFree
                                                                      │
                                                            MySQL on the same host
```

### One-time, by the team lead
1. Create the repository and push this folder (`config/config.php` is
   git-ignored, so no password leaves anyone's laptop).
2. Settings → Collaborators → add all seven members.
3. Settings → Branches → protect `main`: require a pull request and one review.
4. Settings → Secrets and variables → **Actions** → add `FTP_SERVER`,
   `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_DIR` from the hosting control panel.
5. Upload once by hand (or let the Action run), then create
   `config/config.php` **on the host** with the live database credentials. The
   deploy never overwrites it.

### Every member, every time
```bash
git checkout main && git pull
git checkout -b fr05-cart          # one branch per requirement
# ... work, then:
php tests/selftest.php             # must still say 59 passed
git add -A && git commit -m "FR-05: add cart quantity update"
git push -u origin fr05-cart
```
Open a pull request, one teammate reviews, merge to `main` → the Action lints
every PHP file, runs the self-test, and uploads to the host. `.github/CONTRIBUTING.md`
has the area ownership table and the rules that keep the security marks.

### If you would rather not use the Action
FileZilla works the same way: connect with the host's FTP details and drag the
folder into `/htdocs/`. Upload **everything except** `config/config.php`,
`tools/`, `tests/`, `database/` and `.github/`. The Action simply does this for
you on every merge, which also means nobody can forget a file before the demo.

As a bonus, the commit history is evidence of individual contribution for the
peer-graded part of the mark, and it satisfies "proof of group discussion".

---

## 6. Security measures, mapped to the brief

| Requirement 7 / rubric row | Where | How |
|---|---|---|
| SQL injection | `config/db.php`, every query | PDO prepared statements, `ATTR_EMULATE_PREPARES = false`; `ORDER BY` and `LIMIT` from whitelists and casts |
| XSS | `e()` in PHP, `UI.esc()` in JavaScript, CSP | escaping on output in both layers — server data is escaped again before it is written into the DOM |
| Directory traversal | `safe_path()`, `read_template()` uses `basename()`, root `.htaccess` | realpath confinement, `Options -Indexes`, rewrite rule rejecting `../`, `%2e%2e`, `php://`, `file://` |
| File inclusion | `render_page()` whitelist | templates are **read**, never `include`d, so a stray `<?php` in one cannot execute |
| Securing files and folders | `.htaccess` in `config/`, `includes/`, `database/`, `storage/`, `templates/` | `Require all denied`; `*.sql`, `*.log`, `*.md`, dotfiles unreachable from the web |
| Form filtering and validation | `includes/validate.php` + every endpoint | server-side rules are authoritative; JS mirrors them for speed |
| CSRF | `includes/response.php` | token in an `X-CSRF-Token` header for the fetch path; same-origin check for the no-JavaScript fallback; `SameSite=Lax` cookie behind both |
| Error handling | `config/db.php`, `bootstrap.php` | exceptions logged, generic message to the user, `display_errors` off in production |
| E-mail notification | `includes/mailer.php` | welcome/verification mail, lock-out notice, staff invite — raw SMTP, no library to upload |
| Verify member vs administrator | `includes/rbac.php` | permission matrix + `require_perm` on **both** the page and the endpoint |
| User permissions on files and data | `require_owner_or_perm()`, outlet scoping | record ownership, not only role |
| Extras | | bcrypt cost 12, login throttling (5 fails → 15 min), identical error text for wrong e-mail and wrong password, timing-equalised password check, session fixation and hijack defences, audit log |

---

## 7. Test checklist (use this in the demo & QA)

### FR-01 acceptance criteria

| # | Criterion | How to show it | Expected |
|---|---|---|---|
| 1 | Valid unique details create an account | `register.html` → `Ailin Najwa` / `ailin@test.com` / `Zus@123` | success, row in `users`, welcome e-mail (or `storage/mail.log`) |
| 2 | Invalid / duplicate / empty rejected | type an existing e-mail — the field flags it **while you type**; submit `Ahmad123` as a name, `zus1234` as a password, an empty form | inline errors, `SELECT COUNT(*) FROM users` unchanged |
| 2b | Client-side bypass still blocked | `curl -X POST .../api/register.php -d "full_name=Bad1&email=x&password=abc"` | rejected by `validate.php` and by the CSRF/origin check |
| 3 | Valid login creates a session | log in on `login.html` | no page reload, lands on the role's dashboard; wrong password gives *Invalid email or password* and no `user_sessions` row |
| 4 | Unauthorised access is blocked | as **customer**, type `/admin/members.php` → **403**; then in DevTools run `fetch('/zus/api/members.php')` → **403 JSON** | both appear in `admin/audit.php` as `access_denied` |
| 5 | Logout terminates the session | log out, press **Back**, re-open the dashboard URL | bounced to `login.html`; `user_sessions.revoked_at` set |

### NFR-02 — "test all four roles on permitted and restricted functions, including direct protected URLs"

| URL typed directly | Guest | Customer | Staff | Admin |
|---|:--:|:--:|:--:|:--:|
| `/index.html`, `/menu.html` | ✓ | ✓ | ✓ | ✓ |
| `/customer/dashboard.php` | → login | ✓ | 403 | 403 |
| `/customer/orders.php` | → login | ✓ (own only) | 403 | 403 |
| `/staff/orders.php` | → login | **403** | ✓ (own outlet) | ✓ (all outlets) |
| `/admin/dashboard.php`, `/admin/members.php` | → login | **403** | **403** | ✓ |
| `/api/members.php` (called directly) | 403 JSON | **403 JSON** | **403 JSON** | ✓ JSON |
| `/templates/admin-members.html` | 403 | 403 | 403 | 403 |
| `/tools/create_account.php` | 404 | 404 | 404 | needs `SETUP_KEY` |
| `/config/config.php` | 403 | 403 | 403 | 403 |

### Interactivity (rubric LU4) — show these in the demo
* Registration: the five password rules tick as you type, and the e-mail field
  says "already registered" **without submitting the form**.
* Login: no page reload — the browser goes straight to the right dashboard.
* `login.html`: the "Staff & admin login" link swaps the whole panel and copy
  in place, without fetching a new page.
* Members table: typing in the search box re-queries the server and redraws the
  rows; suspending a member updates that row's badge and button in place and
  ends that member's live session.
* Access log: changing the event filter re-queries without a reload.
* Customer dashboard: the session countdown ticks down live.

### Automated
* `php tests/selftest.php` → **59 passed, 0 failed** (password policy, name and
  e-mail rules, permission matrix for all four roles, traversal and
  open-redirect guards).
* Throttling: six wrong passwords → *Too many failed attempts…* plus a lock-out
  e-mail.
* Idle timeout: lower `SESSION_IDLE_MAX` to 60 for the demo, wait, click a link.

---

## 8. Adding to it (for the other task owners)

**A new page**
```php
<?php                                   // admin/products.php
require_once __DIR__ . '/../includes/bootstrap.php';
require_perm('product.manage');

render_page('admin-products.html', [
    'title'   => 'Products',
    'layout'  => 'workspace',           // or 'app' for customer pages
    'nav'     => 'products',
    'workbar' => 'Catalogue',
]);
```
Write the markup in `templates/admin-products.html` as plain HTML, and the
behaviour in `assets/js/`.

**A new endpoint**
```php
<?php                                   // api/products.php
require __DIR__ . '/_boot.php';
require_perm('catalog.view');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('product.manage');
    api_csrf_guard();
    // ...
}
json_ok(['products' => $rows]);
```

**From JavaScript**
```js
ZUS.get('api/products.php', { category: 'coffee' }).then(function (data) {
    if (!data.ok) { UI.flash('error', data.error); return; }
    list.innerHTML = data.products.map(function (p) {
        return '<li>' + UI.esc(p.name) + '</li>';   // always UI.esc()
    }).join('');
});
```

| You need | Use |
|---|---|
| the current user id for a `WHERE user_id = ?` | `current_user_id()` |
| the role in the UI | `ZUS.can('cart.manage')` in JS, `can('cart.manage')` in PHP |
| a query | `db_run($sql, [':param' => $value])` — never concatenation |
| to print a value | `e($value)` in PHP, `UI.esc(value)` in JS |
| mail | `send_mail($to, $name, $subject, mail_layout($heading, $html))` |
| a new permission | add it to `ROLE_PERMISSIONS` in `includes/rbac.php` |
| spacing or sizing | a utility class in `zus.css` — **never** `style="..."` |

Orders table expectations: `orders.user_id` → `users.id`, `orders.outlet_id` →
`outlets.id`, status in `Pending | Preparing | Ready | Completed` (FR-09 AC-2).

---

## 9. Not included
* Password reset by e-mail (the token table and the mailer are already there).
* Two-factor authentication and social login (the brief forbids
  "Log in with Google/Facebook" for the hosting account).
* Supabase Row Level Security — this module connects server-side with PDO and
  enforces access in PHP. If anyone later calls Supabase from the browser,
  enable RLS first.

## 10. Before submission (1 Jan 2027, 5 pm)
- [ ] `config/config.php` filled in on the **live host**, never committed.
- [ ] `APP_ENV` set to `'production'` so errors are logged, not displayed.
- [ ] **Delete the `tools/` folder** and change `SETUP_KEY`.
- [ ] Working admin + staff + customer accounts on the live URL, credentials in
      the report.
- [ ] Prototype reachable at the hosted URL, starting at `index.html`.
- [ ] `assets/img/logo-monogram.svg` replaced with the group's own mark, or
      left as the neutral placeholder.
- [ ] **AI tools usage report** — the brief requires declaring which AI tool was
      used, for which part, the prompts, and what the group did with the output.
      This module was drafted with AI assistance from the rubric and the SRS, so
      it belongs in that table with the prompts used and the changes the group
      made (configuration, outlet names, integration with each member's pages,
      test evidence).

## 11. Second draft changes

### FR-04 Outlet & Fulfilment (Nurirzam Zeana, 102885)
Changed after feedback on the first draft, to make the step from fulfilment to
checkout smoother (merged in PR #9).

* **Confirmation pop-up.** After the customer presses *Confirm pickup* or
  *Confirm delivery* on `fulfilment.html`, a pop-up now shows a short summary
  (outlet, delivery address, delivery fee, ready/arrival time, cart). It
  replaces the green banner and the row of buttons under the summary.
* **Auto-redirect to checkout.** If the cart has items, the pop-up counts down
  5 seconds and opens `customer/checkout.php` (FR-06). The customer can press
  *Proceed to checkout* to go straight away, or *Stay on this page* / Esc /
  click outside to cancel.
* **Empty cart.** No redirect; the main button becomes *Add a drink*.
* **Files changed:** `fulfilment.html`, `assets/js/fulfilment.js`,
  `assets/css/order.css`. No database or API changes.

=======
# ZusCoffee
A project prototype dummy e-commerce Zus Coffee for TMF3973 Web Application Development
