<?php
/** GET api/verify.php?token=... - e-mail verification. */
require __DIR__ . '/_boot.php';

$result = verify_email_token(clean($_GET['token'] ?? '', 64));
json_out(['ok' => $result['ok'], 'message' => $result['message']], $result['ok'] ? 200 : 400);
