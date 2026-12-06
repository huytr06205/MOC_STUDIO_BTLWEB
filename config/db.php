<?php
declare(strict_types=1);

function get_db_config(): array
{
    return [
        'host' => getenv('DB_HOST') ?: '127.0.0.1',
        'port' => getenv('DB_PORT') ?: '3306',
        'dbname' => getenv('DB_NAME') ?: 'moc_studio',
        'user' => getenv('DB_USER') ?: 'root',
        'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'charset' => 'utf8mb4',
    ];
}

function make_pdo(array $cfg, ?string $dbname = null): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%s;%scharset=%s', $cfg['host'], $cfg['port'], $dbname ? "dbname={$dbname};" : '', $cfg['charset']);
    return new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function get_server_pdo(): PDO
{
    return make_pdo(get_db_config());
}

function get_pdo(): PDO
{
    static $pdo = null;
    return $pdo ??= make_pdo($cfg = get_db_config(), $cfg['dbname']);
}
