<?php
declare(strict_types=1);

/**
 * Cấu hình kết nối MySQL mặc định cho Laragon.
 * Có thể ghi đè bằng biến môi trường DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS.
 */
function get_db_config(): array
{
    return [
        'host' => getenv('DB_HOST') !== false ? getenv('DB_HOST') : '127.0.0.1',
        'port' => getenv('DB_PORT') !== false ? getenv('DB_PORT') : '3306',
        'dbname' => getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'moc_studio',
        'user' => getenv('DB_USER') !== false ? getenv('DB_USER') : 'root',
        'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'charset' => 'utf8mb4',
    ];
}

/**
 * Tạo kết nối PDO tới MySQL server (chưa chọn database), dùng cho setup.php.
 */
function get_server_pdo(): PDO
{
    $cfg = get_db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['charset']
    );

    return new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

/**
 * Kết nối PDO singleton tới database moc_studio.
 */
function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = get_db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}
