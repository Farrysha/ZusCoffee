# Account, Session & Access Control module
**ZUS Coffee E-Commerce Web Application — TMF3973 Web Application Development, Group G03**

Covers **FR-01 (Account Registration and Login)**, **MF-01 (Account and Access
Management)** and **NFR-02 (Role-Based Access Control)** for all four user
classes in the SRS: Guest User, Registered Customer, Outlet Staff,
Administrator.

Stack: PHP 8 + PDO, MySQL *or* Supabase/PostgreSQL, hand-written HTML5/CSS3
and plain JavaScript. No front-end or back-end framework, no CMS, no Composer
package — which keeps the group inside "Other Requirements" 2 and 3 of the
project brief.

> **Note on the number of roles.** The brief asks for three user types (Public,
> Registered Member, Administrator). The SRS adds Outlet Staff as a fourth
> class (Table 3.2). This module implements all four: Guest = Public User,
> Registered Customer = Registered Member, plus Outlet Staff and
> Administrator. The three required types are therefore present, and the extra
> role is what FR-09 needs.

---

## 1. File map

```
index.php                  entry point (requirement 9: site starts at index.php)
register.php               member registration        FR-01 AC-1, AC-2
login.php                  login; ?portal=staff for staff/admin   FR-01 AC-3
logout.php                 POST + CSRF logout         FR-01 AC-5
verify.php                 e-mail verification link
menu.php                   PLACEHOLDER (FR-02 owner) - shows the guest boundary
403.php                    access denied page         FR-01 AC-4
.htaccess                  no directory listing, blocked file types, headers

config/
  config.sample.php        copy to config.php and fill in (git-ignored)
  db.php                   PDO factory, prepared-statement helpers
  .htaccess               "Require all denied"

includes/
  bootstrap.php            one require for every page
  security.php             e(), CSRF, security headers, traversal + redirect guards
  validate.php             name / e-mail / password rules (requirement 3)
  session.php              hardened sessions, timeouts, fingerprint, revocation
  rbac.php                 THE permission matrix + page guards      NFR-02
  auth.php                 register, login, throttling, logout, password change
  mailer.php               SMTP client for Gmail app password + templates
  flash.php                one-shot messages across a redirect
  rbac_matrix_stub.php     test-only shim (not used by the application)

partials/                  the three page shells
  icons.php                inline SVG icon set, brand lock-up, alert boxes
  auth_header/footer.php   split-screen auth shell   (SRS Fig. 4.1.2.1, 4.1.3.1)
  app_header/footer.php    customer storefront chrome (SRS Fig. 4.1.2.7)
  admin_header/footer.php  staff + admin workspace shell (SRS Fig. 4.1.3.2)

customer/dashboard.php     member landing page
customer/profile.php       edit profile + change password (requirement 4.i)
customer/orders.php        PLACEHOLDER (FR-07 owner) with the required filter
staff/orders.php           outlet order queue, scoped to the staff's outlet
admin/dashboard.php        account/access figures from the live database
admin/members.php          read registered members, suspend / reactivate  (5.ii)
admin/audit.php            access log - evidence for demo & QA

assets/css/zus.css         the whole design system (one stylesheet)
assets/js/validate.js      live validation, show/hide password, sidebar, countdown
assets/img/*.svg           original illustrations + placeholder monogram

database/schema_mysql.sql       XAMPP / InfinityFree / ByetHost
database/schema_postgres.sql    Supabase
tools/create_account.php        one-time staff/admin seeding - DELETE BEFORE SUBMISSION
tests/selftest.php              59 automated checks, no database needed
```

---

## 2. Design

### 2.1 Roles and permissions

`guest` is **not** a database row — it is the absence of a session. Only
`customer`, `staff` and `admin` exist in `users.role`.

Pages never test a role name. They ask for a permission:

```php
require_perm('cart.manage');       // one line at the top of a page
require_role('admin');             // or a role, where that reads better
require_owner_or_perm($ownerId, 'order.view_all');   // object-level check
```

The whole matrix lives in `includes/rbac.php`:

| Permission | Guest | Customer | Staff | Admin |
|---|:--:|:--:|:--:|:--:|
| `catalog.view`, `product.customize`, `outlet.select`, `account.register` | ✓ | ✓ | ✓ | ✓ |
| `cart.preview` | ✓ | | | |
| `cart.manage`, `checkout.submit` | | ✓ | | |
| `order.view_own`, `receipt.view_own`, `profile.edit` | | ✓ | | |
| `orderqueue.view`, `order.update_status` | | | ✓ | ✓ |
| `member.view`, `member.suspend` | | | | ✓ |
| `product.manage` | | | | ✓ |
| `order.view_all`, `report.view`, `audit.view` | | | | ✓ |

Two deliberate decisions:

* **Staff is not a superset of Customer.** An outlet staff account cannot
  check out as a customer. FR-09 AC-3 limits staff to "authorised order
  viewing and status updates".
* **Role is not enough for order records.** FR-07 AC-2 requires that a
  customer cannot read another customer's orders, so single-record pages must
  use `require_owner_or_perm()`, not just `require_perm()`.

### 2.2 Interface design

The HTML and CSS are rebuilt from the interface figures in the SRS, so the
prototype and the report show the same product:

| SRS figure | Implemented as |
|---|---|
| 4.1.2.1 Account Registration and Log In | `login.php`, `register.php` - split screen: navy brand panel left, form column right |
| 4.1.3.1 Admin Login | `login.php?portal=staff` - same shell, admin copy and a three-item feature list |
| 4.1.2.7 Order History | `partials/app_header.php` + `customer/orders.php` - top nav, serif headline, filter pills, record cards |
| 4.1.3.2 Admin Dashboard | `partials/admin_header.php` + `admin/dashboard.php` - navy sidebar, white top bar, stat tiles, data tables |

Three shells cover every page, so a teammate adding a screen picks one and
writes only the content:

```php
require __DIR__ . '/partials/auth_header.php';    // signed-out pages
require __DIR__ . '/partials/app_header.php';     // guest + customer pages
require __DIR__ . '/partials/admin_header.php';   // staff + admin workspace
```

**Design tokens** (top of `assets/css/zus.css`): navy `#111A3F` / `#16204A`,
cream `#FAF5EE`, accent blue `#2F4BA0`, status green / amber / red, radii and
shadows. Change a colour once there and every page follows.

**Typography** uses the system sans for the interface and a serif stack
(`Playfair Display`, falling back to Georgia) for display headings. No web font
is downloaded, which keeps the page fast and avoids widening the
Content-Security-Policy. To use the exact SRS fonts, drop the `.woff2` files in
`assets/fonts/` and add an `@font-face` block - `default-src 'self'` already
allows them.

**Navigation renders from the permission matrix.** The sidebar and the top nav
only show links the current role may use, so an outlet staff account does not
even see the administrator sections - and `require_perm()` on the target page
is what actually enforces it (the menu is convenience, not security).

**Images.** `assets/img/iced-latte.svg` and `hot-latte.svg` are original
illustrations drawn for this project (about 3 KB each, sharp at any size) and
sit in the auth panels where the figures show product photography. Swap in a
photograph by replacing the file and keeping the 3:2 box.
`assets/img/logo-monogram.svg` is a **neutral placeholder monogram, not the ZUS
Coffee logo** - replace it with the group's own artwork if the lecturer allows
brand assets, or leave it as is.

**No inline styles anywhere.** The CSP in `includes/security.php` is
`style-src 'self'`, which blocks every `style="..."` attribute - inline styles
are one of the ways a stored-XSS payload gets rendered. Spacing and sizing live
in utility classes at the bottom of the stylesheet, and the one value that has
to be dynamic (the activity bars on the admin dashboard) uses a `<progress>`
element instead.

**Responsiveness** (rubric LU2 & 3, NFR-06): flexbox and CSS grid with
percentage and `minmax()` widths, `clamp()` typography, SVG and `max-width:100%`
media, `min-width:0` on every grid child so a wide table never forces the page
sideways, and `prefers-reduced-motion` plus print rules. Verified with an
automated check at 390 px, 820 px and 1440 px: **0 px of horizontal overflow on
every screen**. On a phone the workspace sidebar becomes a slide-over drawer
behind the hamburger button; nothing is hidden, the layout only widens.

### 2.2 Database

| Table | Purpose |
|---|---|
| `users` | one row per authenticated account; `role`, `status`, `outlet_id`, bcrypt `password_hash`, verification token |
| `outlets` | outlet list so a staff account can be scoped (FR-04 owner may replace it — keep the ids) |
| `user_sessions` | server-side record of every live session: `sha256(session id)`, IP, UA hash, `revoked_at` |
| `login_attempts` | brute-force throttling, per e-mail and per IP |
| `auth_audit_log` | register / login / denial / lock-out trail |

`users.email` carries a UNIQUE index, so a duplicate registration is refused
by the database even if two people submit at the same instant (FR-01 AC-2).

### 2.3 Session lifecycle

1. **Login** — password verified with `password_verify()`, then
   `session_regenerate_id(true)` (defeats session fixation), `$_SESSION`
   populated, a row written to `user_sessions`, `users.last_login_at` updated.
2. **Every request** — `session_boot()` checks: idle timeout (30 min),
   absolute lifetime (8 h), user-agent + IP fingerprint, and that the
   `user_sessions` row is still live. The session id is rotated every 10 min.
3. **Logout** — the row is marked `revoked_at`, `$_SESSION` is emptied, the
   cookie is expired and `session_destroy()` runs. Protected pages then 302 to
   the login page (FR-01 AC-5).
4. **Forced logout** — suspending a member in `admin/members.php`, or changing
   a password, revokes that user's other sessions immediately.

The cookie is `HttpOnly`, `SameSite=Lax`, and `Secure` as soon as the
prototype is served over HTTPS.

### 2.4 Registration rules (project requirement 3)

| Field | Rule |
|---|---|
| Full name | letters only; spaces, `-` and `'` allowed *between* words, 3–100 chars |
| Email | `FILTER_VALIDATE_EMAIL`, max 190 chars, stored lower-case, unique |
| Password | 6–8 characters, ≥1 uppercase, ≥1 number, ≥1 special `!@#$%^&*()-_=+[]{};:,.?`, no spaces, `type="password"` so it stays hidden |
| Phone | optional, 8–15 digits, optional leading `+` |
| Terms | must be checked |

Rules live once in `includes/validate.php` (server, authoritative) and are
mirrored in `assets/js/validate.js` for the live checklist. Passwords are
stored as **bcrypt, cost 12** — never plain text, never MD5/SHA-1.

---

## 3. Setting it up

### XAMPP (local development)

1. Copy the folder to `C:\xampp\htdocs\zus`.
2. In phpMyAdmin create database `zus_coffee`, then import
   `database/schema_mysql.sql`.
3. Open `config/config.php` (already in the zip, with XAMPP defaults) and set
   `BASE_URL`, `DB_*` and the mail settings. It is git-ignored, so push
   `config.sample.php` to GitHub instead of it.
4. Create the first administrator:
   `http://localhost/zus/tools/create_account.php?key=YOUR_SETUP_KEY`
   (the key is `SETUP_KEY` in `config.php`). Make an admin, then a staff
   account attached to an outlet.
5. `php tests/selftest.php` — expect `59 passed, 0 failed`.

### Supabase (PostgreSQL)

Run `database/schema_postgres.sql` in the Supabase SQL editor, then switch
`config.php` to the `pgsql` block shown in `config.sample.php`
(`DB_SSL = true`, pooler port 6543). Nothing else changes — every query in
this module is portable.

> **Hosting warning, worth deciding as a team before 18 Dec.** The brief wants
> the prototype on a free PHP **+ MySQL** host (InfinityFree, ByetHost,
> TinkerHost, Hostinger). Free InfinityFree/ByetHost accounts normally block
> **outbound** connections, which breaks both Supabase (port 5432/6543) and
> Gmail SMTP (465/587) from the server. Two safe paths:
> 1. **Host's own MySQL** for the live prototype (set `DB_DRIVER = 'mysql'`
>    with the host's credentials) and keep Supabase for local development; or
> 2. a host that allows outbound traffic (Hostinger's paid tier, or any VPS).
>
> Either way the code is the same file — only `config.php` differs. Test the
> real host early: `MAIL_ENABLED` falls back to `storage/mail.log` so
> registration never fails, but the rubric asks for a working e-mail
> notification, so this needs proving on the live URL.

### Gmail notification

Google account → 2-Step Verification → App passwords → 16-character password
into `SMTP_PASS`. `MAIL_FROM` and `SMTP_USER` must be the same Gmail address.
`includes/mailer.php` speaks SMTP directly (SSL on 465, or STARTTLS on 587),
so no library needs uploading.

---

## 4. Security measures, mapped to the brief

| Requirement 7 / rubric row | Where | How |
|---|---|---|
| SQL injection | `config/db.php`, every query | PDO prepared statements, `ATTR_EMULATE_PREPARES = false`; `ORDER BY` and `LIMIT` from whitelists and casts, never from input |
| XSS | `includes/security.php` `e()`, every template | escaping on output with `ENT_QUOTES`, plus a `Content-Security-Policy` that forbids inline script |
| Directory traversal | `safe_path()`, root `.htaccess` | realpath confinement + `basename()`; `Options -Indexes`; rewrite rule rejecting `../`, `%2e%2e`, `php://`, `file://` |
| File inclusion | `safe_view()`, `login.php` portals | no variable ever reaches `include`; the portal key is matched against a fixed array |
| Securing files and folders | `.htaccess` in `config/`, `includes/`, `database/`, `storage/` | `Require all denied`; `*.sql`, `*.log`, `*.md`, dotfiles unreachable from the web |
| Form filtering and validation | `includes/validate.php` | server-side rules are authoritative; JS mirrors them for UX |
| Error handling | `config/db.php`, `bootstrap.php` | exceptions logged, generic message to the user; `display_errors` off in production |
| E-mail notification | `includes/mailer.php` | welcome/verification mail, lock-out notice, staff invite |
| Verify member vs administrator | `includes/rbac.php` | permission matrix + `require_perm` / `require_role` on every protected page |
| User permissions on files and data | `require_owner_or_perm()`, `staff/orders.php` | record ownership and outlet scoping, not only role |
| Extras | | CSRF token on every POST, bcrypt cost 12, login throttling (5 fails → 15 min), identical error text for wrong e-mail and wrong password, timing-equalised password check, session fixation + hijack defences, audit log |

---

## 5. Test checklist (use this in the demo & QA)

### FR-01 acceptance criteria

| # | Criterion | How to show it | Expected |
|---|---|---|---|
| 1 | Valid unique details create an account | Register with `Ailin Najwa` / `ailin@test.com` / `Zus@123` | success flash, row in `users` with `role='customer'`, welcome e-mail (or entry in `storage/mail.log`) |
| 2 | Invalid e-mail / duplicate / empty rejected, no account created | Submit `ailin@test` · the same e-mail twice · an empty form · `Ahmad123` as the name · `zus1234` as the password | inline errors, `SELECT COUNT(*) FROM users` unchanged |
| 2b | Client-side bypass still blocked | Disable JavaScript, or `curl -X POST .../register.php -d "full_name=Bad1&email=x&password=abc"` | rejected by `validate.php` (and by the CSRF check) |
| 3 | Valid login creates a session; invalid creates none | Log in correctly, then with a wrong password | role badge + dashboard; wrong case gives *Invalid email or password* and no `user_sessions` row |
| 4 | Unauthorised access is blocked | As **guest** open `/admin/dashboard.php` → 302 to login. As **customer** open `/admin/members.php` and `/staff/orders.php` → **403**. As **staff** open `/admin/members.php` → **403**. Then check `admin/audit.php` | each denial appears as `access_denied` |
| 5 | Logout terminates the session | Log out, press **Back**, then re-open the dashboard URL | redirected to login; `user_sessions.revoked_at` is set |

### NFR-02 testing conditions ("test all four roles on permitted and restricted functions, including direct protected URLs")

| URL typed directly | Guest | Customer | Staff | Admin |
|---|:--:|:--:|:--:|:--:|
| `/menu.php` | ✓ | ✓ | ✓ | ✓ |
| `/customer/dashboard.php` | → login | ✓ | 403 | 403 |
| `/customer/orders.php` | → login | ✓ (own only) | 403 | 403 |
| `/staff/orders.php` | → login | **403** | ✓ (own outlet) | ✓ (all outlets) |
| `/admin/dashboard.php` | → login | **403** | **403** | ✓ |
| `/admin/members.php` | → login | **403** | **403** | ✓ |
| `/tools/create_account.php` | 404 | 404 | 404 | needs `SETUP_KEY` |
| `/config/config.php` | 403 | 403 | 403 | 403 |

Customers must not reach other customers' records: once the `orders` table
exists, log in as customer A and open customer B's order id — the
`require_owner_or_perm()` call returns 403.

### Other checks

* `php tests/selftest.php` → **59 passed, 0 failed** (password policy, name
  rules, permission matrix, traversal and open-redirect guards).
* Throttling: six wrong passwords in a row → *Too many failed attempts…*, and
  a lock-out notice e-mail.
* Idle timeout: log in, wait 30 minutes (or lower `SESSION_IDLE_MAX` to 60 for
  the demo), click a link → signed out with a notice.
* Responsiveness (NFR-06): Chrome DevTools at 360 px, 768 px, 1280 px — no
  horizontal scrolling, nothing overlapping; the nav wraps under the brand on
  a phone.

---

## 6. Integration contract for the other task owners

Add **one** require and **one** guard at the top of a new page:

```php
require_once __DIR__ . '/includes/bootstrap.php';   // ../includes from a subfolder
require_perm('cart.manage');                        // pick from the matrix
```

Then:

| You need | Use |
|---|---|
| current user id for a `WHERE user_id = ?` | `current_user_id()` |
| the role, for a branch in the UI | `current_role()`, `can('…')` |
| a CSRF token in your form | `<?= csrf_field() ?>` and `csrf_guard();` on POST |
| to print any value into HTML | `<?= e($value) ?>` — always |
| a query | `db_run($sql, [':param' => $value])` — never string concatenation |
| to send mail | `send_mail($to, $name, $subject, mail_layout($heading, $html))` |
| the staff's outlet | `$_SESSION['outlet_id']` |
| a new permission | add it to `ROLE_PERMISSIONS` in `includes/rbac.php` — do not invent role checks in your page |

Orders table expectations from this module: `orders.user_id` → `users.id`,
`orders.outlet_id` → `outlets.id`, status in
`Pending | Preparing | Ready | Completed` (FR-09 AC-2).

---

## 7. Not included (say so in the demo if asked)

* Password reset by e-mail — the SRS admin screen mentions "recover forgotten
  credentials"; the token table and mailer are already here, so it is a small
  addition if the group wants it.
* Two-factor authentication, OAuth/social login (the brief forbids
  "Log in with Google/Facebook" for the hosting account and it is out of scope
  here too).
* Supabase Row Level Security — this module connects server-side with PDO and
  enforces access in PHP. If anyone later calls Supabase from the browser,
  enable RLS first.

---

## 8. Before submission (1 Jan 2027, 5 pm)

- [ ] `config/config.php` filled in for the **live host**, and not committed
      (it is in `.gitignore`; share `config.sample.php` instead).
- [ ] `assets/img/logo-monogram.svg` replaced with the group's own mark, or
      left as the neutral placeholder - the real ZUS Coffee logo is not in the
      prototype on purpose.
- [ ] `APP_ENV = 'production'` so errors are logged, not displayed.
- [ ] **Delete the `tools/` folder** and change `SETUP_KEY`.
- [ ] Working admin + staff + customer accounts on the live URL, with the
      credentials written in the report.
- [ ] Prototype reachable at the hosted URL starting from `index.php`.
- [ ] **AI tools usage report** — the brief requires declaring which AI tool
      was used, for which part, the prompts, and what the group did with the
      output. This module was drafted with AI assistance from the rubric and
      the SRS, so it must appear in that table with the prompt used and the
      changes the group made (configuration values, outlet names, integration
      with each member's pages, test evidence).
