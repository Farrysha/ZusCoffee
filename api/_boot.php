<?php
/**
 * Shared bootstrap for every endpoint in api/.
 * One require gives the endpoint: config, PDO, the hardened session, the RBAC
 * matrix, the auth functions and the JSON helpers.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

// Endpoints answer JSON; they never render a page.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
