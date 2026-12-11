<?php
/**
 * GET api/session.php
 * Who am I, what may I do, and the CSRF token for this session.
 * Every HTML page calls this first - it is what fills the header, the
 * sidebar and the role chip without any server-side templating.
 */
require __DIR__ . '/_boot.php';
json_ok(session_payload());
