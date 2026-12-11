<?php
/**
 * PDO connection factory.
 *
 * Every query in this module goes through PDO prepared statements, which is
 * the project's defence against SQL injection (requirement 7.ii): user input
 * is never concatenated into SQL, it travels as a bound parameter.
 *
 * ATTR_EMULATE_PREPARES is switched OFF so the statement is really prepared
 * by the database server, not string-interpolated by the driver.
 */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (DB_DRIVER === 'pgsql') {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
            DB_HOST, DB_PORT, DB_NAME, DB_SSL ? 'require' : 'prefer'
        );
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_HOST, DB_PORT, DB_NAME
        );
    }

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Never echo $e->getMessage() to the browser: it leaks host names,
        // user names and file paths (NFR-05 "without exposing sensitive
        // system information").
        error_log('[ZUS] DB connection failed: ' . $e->getMessage());
        http_response_code(503);
        exit('The service is temporarily unavailable. Please try again shortly.');
    }

    return $pdo;
}

/** Last inserted id, portable across MySQL and PostgreSQL. */
function db_last_id(string $pgSequence): int
{
    return (int) (DB_DRIVER === 'pgsql'
        ? db()->lastInsertId($pgSequence)
        : db()->lastInsertId());
}

/** Prepare + execute in one call. */
function db_run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

/** SQL expression for "now minus N minutes", portable. */
function db_minutes_ago(int $minutes): string
{
    return DB_DRIVER === 'pgsql'
        ? "NOW() - INTERVAL '" . $minutes . " minutes'"
        : 'DATE_SUB(NOW(), INTERVAL ' . $minutes . ' MINUTE)';
}
