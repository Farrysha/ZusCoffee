<?php
/**
 * ZUS Coffee E-Commerce - configuration
 * ---------------------------------------------------------------
 * Copy this file to  config/config.php  and fill in your own values.
 * config.php is git-ignored so no password ever reaches GitHub.
 */

// ---------- application ------------------------------------------------
define('APP_NAME', 'ZUS Coffee');
define('APP_NAME_SHORT', 'ZUS');        // used by the brand lock-up
define('APP_ENV',  'development');          // development | production
define('BASE_URL', 'http://localhost/zus'); // no trailing slash

// ---------- database ---------------------------------------------------
// XAMPP / InfinityFree / ByetHost  -> 'mysql'
// Supabase                         -> 'pgsql'
define('DB_DRIVER', 'mysql');

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');                  // Supabase pooler: 6543 (or 5432)
define('DB_NAME', 'zus_coffee');            // Supabase: postgres
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_SSL',  false);                   // true for Supabase

/* --- Supabase example -------------------------------------------------
define('DB_DRIVER', 'pgsql');
define('DB_HOST', 'aws-0-ap-southeast-1.pooler.supabase.com');
define('DB_PORT', '6543');
define('DB_NAME', 'postgres');
define('DB_USER', 'postgres.xxxxxxxxxxxx');
define('DB_PASS', 'your-db-password');
define('DB_SSL',  true);
---------------------------------------------------------------------- */

// ---------- sessions ---------------------------------------------------
define('SESSION_NAME',      'ZUSSESSID');
define('SESSION_IDLE_MAX',  1800);   // 30 min of inactivity  -> logout
define('SESSION_ABS_MAX',   28800);  //  8 h total lifetime   -> logout
define('SESSION_REGEN_EVERY', 600);  // rotate the session id every 10 min

// ---------- password policy (project requirement 3.iii) ----------------
define('PWD_MIN_LEN', 6);
define('PWD_MAX_LEN', 8);

// ---------- login throttling ------------------------------------------
define('LOGIN_MAX_FAILS',  5);   // per e-mail AND per IP
define('LOGIN_WINDOW_MIN', 15);  // counted over this many minutes
define('LOGIN_LOCK_MIN',   15);  // lock-out duration

// ---------- e-mail verification ---------------------------------------
// true  = new customers must click the e-mail link before they can log in
// false = account is active immediately (safer for the live demo if the
//         hosting provider blocks outbound SMTP)
define('REQUIRE_EMAIL_VERIFICATION', false);
define('VERIFY_TOKEN_TTL_HOURS', 24);

// ---------- outgoing mail (Gmail app password) -------------------------
define('MAIL_ENABLED',   true);
define('MAIL_FROM',      'zus.g03.unimas@gmail.com');
define('MAIL_FROM_NAME', 'ZUS Coffee (G03)');
define('SMTP_HOST',      'smtp.gmail.com');
define('SMTP_PORT',      465);          // 465 = SSL, 587 = STARTTLS
define('SMTP_SECURE',    'ssl');        // ssl | tls | ''
define('SMTP_USER',      'zus.g03.unimas@gmail.com');
define('SMTP_PASS',      'xxxx xxxx xxxx xxxx');   // 16-char Google app password
define('MAIL_LOG_FILE',  __DIR__ . '/../storage/mail.log');

// ---------- one-time account seeding ----------------------------------
// tools/create_account.php refuses to run unless this key is in the URL.
// Change it, and delete the whole tools/ folder before final submission.
define('SETUP_KEY', 'change-this-setup-key');
