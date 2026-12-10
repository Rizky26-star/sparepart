<?php
declare(strict_types=1);

/**
 * Konfigurasi koneksi PDO MySQL.
 * Untuk hosting cPanel/subdomain, buat file config/database.local.php
 * yang me-return array ['host' => ..., 'port' => ..., 'dbname' => ..., 'username' => ..., 'password' => ...].
 */
function db_config(): array
{
    $defaults = [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => getenv('DB_PORT') ?: '3306',
        'dbname'   => getenv('DB_NAME') ?: 'db_sparepart_motor',
        'username' => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'charset'  => 'utf8mb4',
    ];

    $localFile = __DIR__ . '/database.local.php';
    if (is_file($localFile)) {
        $local = require $localFile;
        if (is_array($local)) {
            return array_merge($defaults, $local);
        }
    }

    return $defaults;
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}
