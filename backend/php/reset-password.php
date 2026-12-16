
<?php

// ========================================
// 1. CẤU HÌNH XỬ LÝ LỖI
// ========================================

ini_set('display_errors', '0');
ini_set('log_errors', '1');

error_reporting(E_ALL);


// ========================================
// 2. NẠP FILE CẤU HÌNH VÀ DATABASE
// ========================================

require_once __DIR__ . '/../../config/config.php';

require_once __DIR__ . '/../../config/database.php';


// ========================================
// 3. KHỞI TẠO PHIÊN LÀM VIỆC
// ========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}


// ========================================
// 4. CẤU HÌNH PHẢN HỒI JSON
// ========================================

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

// 1. Hàm trả kết quả

function respond(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// 2. Khởi tạo CSRF

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    respond([
        'csrf_token' => $_SESSION['csrf_token']
    ]);

}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    respond([
        'success' => false,
        'message' => 'Phương thức không hợp lệ.'
    ], 405);

}


// 3. Kiểm tra CSRF

$csrf = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrf) ||
    !hash_equals($_SESSION['csrf_token'], $csrf)
) {

    respond([
        'success' => false,
        'message' => 'Phiên làm việc không hợp lệ.'
    ], 403);

}


// 4. Kiểm tra token khôi phục

$token = $_POST['token'] ?? '';

if (
    !is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/D', $token)
) {

    respond([
        'success' => false,
        'message' => 'Liên kết không hợp lệ.'
    ], 410);

}

$tokenHash = hash('sha256', $token);

$action = $_POST['action'] ?? '';


// 5. Tìm token trong database

try {

    $sql = "SELECT
                password_resets.id,
                password_resets.user_id
            FROM password_resets
            INNER JOIN users
                ON users.id = password_resets.user_id
            WHERE password_resets.token_hash = :token_hash
              AND password_resets.used_at IS NULL
              AND password_resets.expires_at > NOW()
              AND users.status = 'active'
            LIMIT 1";

    $statement = $pdo->prepare($sql);

    $statement->execute([
        'token_hash' => $tokenHash
    ]);

    $reset = $statement->fetch();

    if (!$reset) {

        respond([
            'success' => false,
            'message' =>
                'Liên kết đã hết hạn hoặc đã được sử dụng.'
        ], 410);

    }


    // 6. Chỉ kiểm tra liên kết

    if ($action === 'validate') {

        respond([
            'success' => true
        ]);

    }

    if ($action !== 'reset') {

        respond([
            'success' => false,
            'message' => 'Thao tác không hợp lệ.'
        ], 400);

    }


    // 7. Nhận mật khẩu mới

    $password = $_POST['password'] ?? '';

    $confirm = $_POST['confirm_password'] ?? '';

    if (
        !is_string($password) ||
        !is_string($confirm) ||
        !mb_check_encoding($password, 'UTF-8') ||
        mb_strlen($password, 'UTF-8') < 8 ||
        strlen($password) > 72 ||
        strpos($password, "\0") !== false
    ) {

        respond([
            'success' => false,
            'message' => 'Mật khẩu mới không hợp lệ.'
        ], 422);

    }

    if ($password !== $confirm) {

        respond([
            'success' => false,
            'message' => 'Mật khẩu xác nhận không khớp.'
        ], 422);

    }


    // 8. Băm mật khẩu

    $passwordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );


    // 9. Bắt đầu giao dịch

    $pdo->beginTransaction();

    // Khóa tài khoản để tránh cập nhật đồng thời

    $lock = $pdo->prepare(
        "SELECT id FROM users
         WHERE id = :id
           AND status = 'active'
         FOR UPDATE"
    );

    $lock->execute([
        'id' => $reset['user_id']
    ]);

    if (!$lock->fetch()) {

        $pdo->rollBack();

        respond([
            'success' => false,
            'message' => 'Tài khoản không còn hoạt động.'
        ], 410);

    }


    // 10. Đánh dấu token đã sử dụng

    // 10. Đánh dấu token đã sử dụng

$consume = $pdo->prepare(
    "UPDATE password_resets
     SET used_at = NOW()
     WHERE id = :id
       AND user_id = :user_id
       AND token_hash = :token_hash
       AND used_at IS NULL
       AND expires_at > NOW()"
);

$consume->execute([
    'id' => $reset['id'],
    'user_id' => $reset['user_id'],
    'token_hash' => $tokenHash
]);

if ($consume->rowCount() !== 1) {

    $pdo->rollBack();

    respond([
        'success' => false,
        'message' =>
            'Liên kết không còn hiệu lực.'
    ], 410);
}


    // 11. Cập nhật mật khẩu

    // 11. Cập nhật mật khẩu

$update = $pdo->prepare(
    "UPDATE users
     SET password = :password,
         updated_at = NOW()
     WHERE id = :id
       AND status = 'active'"
);

$update->execute([
    'password' => $passwordHash,
    'id' => $reset['user_id']
]);

if ($update->rowCount() !== 1) {

    $pdo->rollBack();

    respond([
        'success' => false,
        'message' =>
            'Không thể cập nhật mật khẩu.'
    ], 409);
}


    // 12. Vô hiệu hóa token khôi phục còn lại

    $invalidate = $pdo->prepare(
        "UPDATE password_resets
         SET used_at = NOW()
         WHERE user_id = :user_id
           AND used_at IS NULL"
    );

    $invalidate->execute([
        'user_id' => $reset['user_id']
    ]);


    // 13. Thu hồi token ghi nhớ đăng nhập

    $delete = $pdo->prepare(
        "DELETE FROM remember_tokens
         WHERE user_id = :user_id"
    );

    $delete->execute([
        'user_id' => $reset['user_id']
    ]);

    $pdo->commit();


    // 14. Xóa trạng thái đăng nhập hiện tại

    $_SESSION = [];

    session_regenerate_id(true);

    setcookie(
        'remember_login',
        '',
        [
            'expires' => time() - 3600,
            'path' => '/timkiemdothatlac/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS'])
                        && $_SERVER['HTTPS'] !== 'off'
        ]
    );

    $_SESSION['reset_success'] = true;


    // 15. Trả kết quả thành công

    respond([
        'success' => true,
        'message' => 'Đặt lại mật khẩu thành công.'
    ]);

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log($e->getMessage());

    respond([
        'success' => false,
        'message' => 'Hệ thống đang gặp sự cố.'
    ], 500);

}
