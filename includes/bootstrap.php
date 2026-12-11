<?php
/**
 * Single entry point for every page of the account/access module.
 * One require line gives a page: config, PDO, security headers, a hardened
 * session, the RBAC matrix, auth functions and flash messages.
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

if (APP_ENV === 'production') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/rbac.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/flash.php';
require_once __DIR__ . '/../partials/icons.php';   // icon(), brand_mark(), alert_box()
require_once __DIR__ . '/response.php';            // json_ok(), session_payload()
require_once __DIR__ . '/view.php';                // render_page()

session_boot();          // also sends the security headers
