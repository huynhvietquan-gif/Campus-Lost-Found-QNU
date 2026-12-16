
<?php

// ==========================================
// 1. CẤU HÌNH THÔNG TIN WEBSITE
// ==========================================

define('APP_NAME', 'Campus Lost & Found');

define('UNIVERSITY_NAME', 'Đại học Quy Nhơn');

// Đường dẫn truy cập website
define('BASE_URL', 'http://localhost/timkiemdothatlac');

// Đường dẫn thư mục gốc
define('ROOT_PATH', dirname(__DIR__));
// ==========================================
// CẤU HÌNH THƯ MỤC BẰNG CHỨNG RIÊNG TƯ
// ==========================================

// Tự động xác định thư mục cài đặt XAMPP.
// Tương thích Windows và macOS khi dự án
// được đặt trực tiếp trong thư mục htdocs.

define('XAMPP_ROOT', dirname(ROOT_PATH, 2));

// Thư mục lưu bằng chứng nằm ngoài htdocs.
// Không cho phép truy cập trực tiếp qua URL.

define(
    'EVIDENCE_PATH',
    XAMPP_ROOT . '/private/campus_lost_found/evidence'
);


// ==========================================
// 2. CẤU HÌNH CƠ SỞ DỮ LIỆU MYSQL
// ==========================================

// Địa chỉ máy chủ MySQL
define('DB_HOST', '127.0.0.1');

// Cổng kết nối MySQL
define('DB_PORT', '3306');

// Tên cơ sở dữ liệu đã import
define('DB_NAME', 'campus_lost_found');

// Tên tài khoản MySQL
define('DB_USER', 'root');

// Mật khẩu MySQL
define('DB_PASS', '');


// ==========================================
// 3. CẤU HÌNH GHI NHỚ ĐĂNG NHẬP
// ==========================================

// Ghi nhớ đăng nhập trong 30 ngày
define('REMEMBER_DAYS', 30);


// ==========================================
// 4. CẤU HÌNH MÚI GIỜ
// ==========================================

date_default_timezone_set('Asia/Ho_Chi_Minh');


// ==========================================
// 5. CẤU HÌNH HIỂN THỊ LỖI HỆ THỐNG
// ==========================================

define(
    'APP_DEBUG',
    getenv('APP_DEBUG') === '1'
);

error_reporting(E_ALL);

ini_set('log_errors', '1');

ini_set(
    'display_errors',
    '0'
);


// ==========================================
// 6. KHỞI TẠO SESSION
// ==========================================

if (
    PHP_SAPI !== 'cli'
    && session_status() === PHP_SESSION_NONE
) {

    ini_set('session.use_strict_mode', '1');

ini_set('session.use_only_cookies', '1');

ini_set('session.use_trans_sid', '0');

ini_set('session.cookie_httponly', '1');

session_set_cookie_params([

        'lifetime' => 0,

        'path' => '/',

        'secure' => !empty($_SERVER['HTTPS'])
                    && $_SERVER['HTTPS'] !== 'off',

        'httponly' => true,

        'samesite' => 'Lax'

    ]);

    session_start();

}
