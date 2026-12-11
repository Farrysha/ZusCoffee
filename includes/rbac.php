<?php
/**
 * Role-Based Access Control  -  NFR-02, and the "able to set user
 * permissions to view files and data" line of the project rubric.
 *
 * Four user classes from SRS Table 3.2:
 *
 *   guest    not logged in            browse, register, log in
 *   customer logged-in member         own cart, own checkout, own orders
 *   staff    outlet staff account     order queue + status updates only
 *   admin    system administrator     members, products, all orders, reports
 *
 * The matrix below is the single place where permissions are defined. Pages
 * never test the role name directly, they ask  require_perm('orders.manage').
 * Adding a feature means adding one permission string here, not editing
 * if-statements all over the project.
 */
declare(strict_types=1);

// Loaded through includes/bootstrap.php, which pulls in session.php first.
// The guard keeps this file usable on its own (and lets tests/selftest.php
// exercise the matrix without opening a session).
if (!function_exists('current_role')) {
    require_once __DIR__ . '/session.php';
}

/** Permissions shared by everyone, including visitors who are not logged in. */
const PERMS_PUBLIC = [
    'catalog.view',          // FR-02 browse menu, search, categories
    'product.customize',     // FR-03 preview options (guest may preview only)
    'outlet.select',         // FR-04
    'account.register',
];

const ROLE_PERMISSIONS = [
    'guest' => [
        'cart.preview',      // guest may build a cart but is sent to register
    ],

    'customer' => [
        'cart.manage',       // FR-05 add / update / remove
        'checkout.submit',   // FR-06 simulated payment
        'order.view_own',    // FR-07 own confirmation, status, history
        'receipt.view_own',
        'profile.edit',
    ],

    'staff' => [
        'orderqueue.view',   // FR-09 incoming orders for the staff's outlet
        'order.update_status',
        'profile.edit',      // everyone with an account may edit their own
    ],

    'admin' => [
        'member.view',           // rubric 5.ii  read actions on member accounts
        'member.suspend',
        'product.manage',        // FR-08 create / read / update / delete
        'order.view_all',        // FR-09 all outlets
        'order.update_status',
        'orderqueue.view',
        'report.view',           // rubric 5.iv / 5.v  summary + report
        'audit.view',
        'profile.edit',
    ],
];

/** Where each role lands after a successful login. */
const ROLE_HOME = [
    'customer' => 'customer/dashboard.php',
    'staff'    => 'staff/orders.php',
    'admin'    => 'admin/dashboard.php',
    'guest'    => 'index.html',
];

function role_label(string $role): string
{
    return [
        'guest'    => 'Guest User',
        'customer' => 'Registered Customer',
        'staff'    => 'Outlet Staff',
        'admin'    => 'Administrator',
    ][$role] ?? 'Unknown';
}

/** Compact label for table cells, where the full name would wrap. */
function role_label_short(string $role): string
{
    return [
        'guest'    => 'Guest',
        'customer' => 'Customer',
        'staff'    => 'Staff',
        'admin'    => 'Admin',
    ][$role] ?? 'Unknown';
}

function role_home(string $role): string
{
    return ROLE_HOME[$role] ?? 'index.php';
}

/** Full permission list of a role (public permissions are always included). */
function permissions_for(string $role): array
{
    return array_values(array_unique(array_merge(
        PERMS_PUBLIC,
        ROLE_PERMISSIONS[$role] ?? []
    )));
}

/** The one function every feature should ask. */
function can(string $permission, ?string $role = null): bool
{
    return in_array($permission, permissions_for($role ?? current_role()), true);
}

function has_role(string ...$roles): bool
{
    return in_array(current_role(), $roles, true);
}

/* ------------------------------------------------------------------ *
 * Guards. Call one at the very top of a protected page, before output.
 * ------------------------------------------------------------------ */

/** Any logged-in role. Guests are sent to the login page with a return path. */
function require_login(): void
{
    if (!is_logged_in()) {
        $target = $_SERVER['REQUEST_URI'] ?? '/';
        redirect('login.html?next=' . urlencode($target) . '&reason=login_required');
    }
}

/** Restrict a page to specific roles, e.g. require_role('admin'). */
function require_role(string ...$roles): void
{
    require_login();
    if (!has_role(...$roles)) {
        deny('role', implode('|', $roles));
    }
}

/** Restrict a page or an action to holders of one permission. */
function require_perm(string $permission): void
{
    if (!can($permission)) {
        if (!is_logged_in()) {
            $target = $_SERVER['REQUEST_URI'] ?? '/';
            redirect('login.html?next=' . urlencode($target) . '&reason=login_required');
        }
        deny('perm', $permission);
    }
}

/**
 * Object-level check. Role alone is not enough for FR-07 AC-2: a customer
 * may read orders, but only their own. Pass the owner id of the record.
 */
function require_owner_or_perm(int $ownerId, string $elevatedPerm): void
{
    require_login();
    if (current_user_id() === $ownerId || can($elevatedPerm)) {
        return;
    }
    deny('ownership', 'record owner ' . $ownerId);
}

/** Render 403 and stop. Logged so denials can be shown during the QA demo. */
function deny(string $kind, string $needed = ''): never
{
    log_auth_event(
        current_user_id(),
        'access_denied',
        $kind . ' ' . $needed . ' on ' . ($_SERVER['REQUEST_URI'] ?? '')
    );
    http_response_code(403);
    $GLOBALS['denied_requirement'] = $needed;
    require __DIR__ . '/../403.php';
    exit;
}
