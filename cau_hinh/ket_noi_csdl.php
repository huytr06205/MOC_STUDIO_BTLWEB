<?php
declare(strict_types=1);

/**
 * Cấu hình kết nối cơ sở dữ liệu MySQL (mặc định dùng cho Laragon / XAMPP).
 * Bạn có thể chỉnh trực tiếp dbname, user, pass tại đây nếu đổi môi trường.
 */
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

/**
 * Tạo đối tượng kết nối PDO tới MySQL.
 * Truyền $dbname = null khi muốn kết nối ở mức máy chủ (ví dụ khi tạo database mới).
 */
function make_pdo(array $cfg, ?string $dbname = null): PDO
{
    $dsn = sprintf(
        'mysql:host=%s;port=%s;%scharset=%s',
        $cfg['host'],
        $cfg['port'],
        $dbname ? "dbname={$dbname};" : '',
        $cfg['charset']
    );
    return new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,       // Báo lỗi dưới dạng ngoại lệ (dễ kiểm soát)
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,  // Trả kết quả dạng mảng kết hợp
        PDO::ATTR_EMULATE_PREPARES => false,               // Dùng Prepared Statement thật của MySQL
    ]);
}

/** Lấy kết nối ở mức máy chủ MySQL (chưa chọn database). */
function get_server_pdo(): PDO
{
    return make_pdo(get_db_config());
}

/** Lấy kết nối PDO dùng chung (singleton) tới database của dự án. */
function get_pdo(): PDO
{
    static $pdo = null;
    return $pdo ??= make_pdo($cfg = get_db_config(), $cfg['dbname']);
}
