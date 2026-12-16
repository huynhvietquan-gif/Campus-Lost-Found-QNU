
<?php

// ==========================================
// 1. NẠP FILE CẤU HÌNH
// ==========================================

require_once __DIR__ . '/config.php';


// ==========================================
// 2. TẠO CHUỖI KẾT NỐI MYSQL
// ==========================================

$dsn = 'mysql:host=' . DB_HOST
     . ';port=' . DB_PORT
     . ';dbname=' . DB_NAME
     . ';charset=utf8mb4';


// ==========================================
// 3. CẤU HÌNH PDO
// ==========================================

$options = [

    // Báo lỗi khi thực hiện truy vấn
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,

    // Trả dữ liệu dưới dạng mảng kết hợp
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

    // Sử dụng Prepared Statement thực
    PDO::ATTR_EMULATE_PREPARES => false

];


// ==========================================
// 4. KẾT NỐI CƠ SỞ DỮ LIỆU
// ==========================================

try {

    $pdo = new PDO(

        $dsn,

        DB_USER,

        DB_PASS,

        $options

    );

    // Đồng bộ múi giờ Việt Nam
    $pdo->exec("SET time_zone = '+07:00'");


// ==========================================
// 5. XỬ LÝ KHI KẾT NỐI THẤT BẠI
// ==========================================

} catch (PDOException $e) {

    error_log($e->getMessage());

    http_response_code(500);

    header('Content-Type: application/json; charset=UTF-8');

    echo json_encode([

        'success' => false,

        'message' => APP_DEBUG
            ? 'Lỗi kết nối database: ' . $e->getMessage()
            : 'Không thể kết nối cơ sở dữ liệu.'

    ], JSON_UNESCAPED_UNICODE);

    exit;

}
