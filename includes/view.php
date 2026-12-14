<?php
/**
 * Tiny view layer.
 *
 * Page markup lives in templates/*.html as real HTML files - no PHP tags, so
 * anyone on the team can open one in VS Code (or GitHub) and edit it like a
 * normal web page. PHP only does three things here:
 *   1. runs the access guard before a byte is sent,
 *   2. drops the HTML body into the matching layout,
 *   3. replaces a handful of {{PLACEHOLDERS}} that must come from the server
 *      (base URL, CSRF token, the permission-aware navigation).
 * Everything else - names, figures, tables - is filled in the browser by
 * assets/js/*.js from the JSON endpoints in api/.
 */
declare(strict_types=1);

require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/../partials/icons.php';

/**
 * @param string $template file name inside templates/, e.g. 'admin-members.html'
 * @param array{title?:string,layout?:string,nav?:string,workbar?:string} $opts
 */
function render_page(string $template, array $opts = []): void
{
    $layout = $opts['layout'] ?? 'app';          // app | workspace | bare
    $body   = read_template($template);
    $shell  = read_template('layout-' . $layout . '.html');

    $html = str_replace('{{CONTENT}}', $body, $shell);
    echo fill_placeholders($html, $opts);
}

/** Templates are read, never included, so a stray <?php in one cannot run. */
function read_template(string $name): string
{
    $safe = basename($name);                      // no traversal, ever
    $path = __DIR__ . '/../templates/' . $safe;
    if (!is_file($path)) {
        error_log('[ZUS] missing template: ' . $safe);
        http_response_code(500);
        exit('Page template missing.');
    }
    return (string) file_get_contents($path);
}

function fill_placeholders(string $html, array $opts): string
{
    $role = current_role();
    $me   = current_user();

    $map = [
        '{{BASE_URL}}'   => e(BASE_URL),
        '{{APP_NAME}}'   => e(APP_NAME),
        '{{APP_SHORT}}'  => e(APP_NAME_SHORT),
        '{{TITLE}}'      => e($opts['title'] ?? APP_NAME),
        '{{CSRF}}'       => e(csrf_token()),
        '{{ROLE}}'       => e($role),
        '{{ROLE_LABEL}}' => e(role_label($role)),
        '{{USER_NAME}}'  => e($me['full_name'] ?? ''),
        '{{INITIALS}}'   => e(mb_strtoupper(mb_substr((string) ($me['full_name'] ?? 'U'), 0, 2))),
        '{{WORKBAR}}'    => e($opts['workbar'] ?? 'Workspace'),
        '{{IDLE_LEFT}}'  => (string) session_remaining_idle(),
        '{{IDLE_MAX}}'   => (string) (int) floor(SESSION_IDLE_MAX / 60),
        '{{YEAR}}'       => date('Y'),
        '{{FLASH}}'      => flash_render(),      // one-shot messages set by PHP
        '{{NAV}}'        => nav_html($opts['nav'] ?? ''),
        '{{SIDENAV}}'    => sidenav_html($opts['nav'] ?? ''),
        '{{SUBTITLE}}'   => e($opts['subtitle'] ?? ''),
    ];

    return strtr($html, $map);
}

/**
 * Storefront navigation. Built from the permission matrix, so each role only
 * sees what it may open - the server still re-checks on the target page.
 */
function nav_html(string $current): string
{
    $items = [
        ['home',   'index.html',               'Home',       null],
        ['menu',   'menu.html',                'Menu',       'catalog.view'],
        ['cart', 'customer/cart.php', 'Cart', 'cart.manage'],
        ['orders', 'customer/orders.php',      'My orders',  'order.view_own'],
        ['home',     'index.html',              'Home',       null],
        ['menu',     'menu.html',               'Menu',       'catalog.view'],
        ['checkout', 'customer/checkout.php',   'Checkout',   'checkout.submit'],
        ['orders',   'customer/orders.php',     'My orders',  'order.view_own'],
        ['queue',  'staff/orders.php',         'Order queue','orderqueue.view'],
        ['admin',  'admin/dashboard.php',      'Admin',      'member.view'],
    ];

    $html = '';
    foreach ($items as [$key, $href, $label, $perm]) {
        if ($perm !== null && !can($perm)) {
            continue;
        }
        $html .= '<a href="' . e(BASE_URL) . '/' . $href . '"'
            . ($current === $key ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    }
    return $html;
}

/** Workspace sidebar for Outlet Staff and Administrator. */
function sidenav_html(string $current): string
{
    $groups = [
        'Workspace' => [
            ['dashboard', 'admin/dashboard.php', 'Dashboard', 'grid',  'member.view'],
            ['orders',    'staff/orders.php',    'Orders',    'bag',   'orderqueue.view'],
            ['products',  'admin/products.php',  'Products',  'box',   'product.manage'],
            ['members',   'admin/members.php',   'Customers', 'users', 'member.view'],
            ['reports',   'admin/reports.php',   'Reports',   'chart', 'report.view'],
        ],
        'Security' => [
            ['audit',   'admin/audit.php',       'Access log',  'shield',   'audit.view'],
            ['profile', 'customer/profile.php',  'My password', 'settings', 'profile.edit'],
            ['store',   'index.html',            'Back to store', 'store',  null],
        ],
    ];

    $html = '';
    foreach ($groups as $heading => $items) {
        $links = '';
        foreach ($items as [$key, $href, $label, $ico, $perm]) {
            if ($perm !== null && !can($perm)) {
                continue;
            }
            $links .= '<a href="' . e(BASE_URL) . '/' . $href . '"'
                . ($current === $key ? ' aria-current="page"' : '') . '>'
                . icon($ico, '', 19) . '<span>' . e($label) . '</span></a>';
        }
        if ($links !== '') {
            $html .= '<p class="sidebar__section u-m0">' . e($heading) . '</p>'
                . '<nav class="sidebar__nav">' . $links . '</nav>';
        }
    }
    return $html;
}
