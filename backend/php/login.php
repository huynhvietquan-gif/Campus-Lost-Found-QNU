
<?php

// ==========================================
// 1. KHỞI TẠO VÀ KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/auth.php';

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');


// ==========================================
// 2. HÀM TRẢ VỀ KẾT QUẢ JSON
// ==========================================

function jsonResponse(
    array $data,
    int $statusCode = 200
): void
{
    http_response_code($statusCode);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// ==========================================
// 3. XÁC ĐỊNH TRANG THEO VAI TRÒ
// ==========================================

function getRedirectUrl(string $role): string
{
    if ($role === 'admin') {
        return BASE_URL . '/admin/dashboard.php';
    }

    return BASE_URL . '/backend/php/home.php';
}


// ==========================================
// 4. KHỞI TẠO TOKEN CHỐNG CSRF
// ==========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

}


// ==========================================
// 5. XỬ LÝ YÊU CẦU GET
// ==========================================


if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    $currentUser = authenticatedUser($pdo);

    if ($currentUser) {

        jsonResponse([

            'success' => true,

            'redirect' => getRedirectUrl(
                $currentUser['role']
            )

        ]);

    }

    jsonResponse([

        'success' => true,

        'csrf_token' => $_SESSION['csrf_token']

    ]);

}



// ==========================================
// 6. CHỈ CHẤP NHẬN PHƯƠNG THỨC POST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    jsonResponse([

        'success' => false,

        'message' => 'Phương thức không hợp lệ.'

    ], 405);

}


// ==========================================
// 7. KIỂM TRA TOKEN CSRF
// ==========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    !hash_equals(
        $_SESSION['csrf_token'],
        $csrfToken
    )
) {

    jsonResponse([

        'success' => false,

        'message' =>
            'Phiên làm việc không hợp lệ. '
            . 'Vui lòng tải lại trang.'

    ], 403);

}


// ==========================================
// 8. NHẬN DỮ LIỆU TỪ BIỂU MẪU
// ==========================================

$identifier = $_POST['identifier'] ?? '';

$password = $_POST['password'] ?? '';

$remember = ($_POST['remember'] ?? '0') === '1';

if (
    !is_string($identifier) ||
    !is_string($password)
) {

    jsonResponse([

        'success' => false,

        'message' => 'Dữ liệu không hợp lệ.'

    ], 400);

}

$identifier = trim($identifier);


// ==========================================
// 9. KIỂM TRA DỮ LIỆU ĐẦU VÀO
// ==========================================

if ($identifier === '' || $password === '') {

    jsonResponse([

        'success' => false,

        'message' =>
            'Vui lòng nhập đầy đủ thông tin đăng nhập.'

    ], 422);

}

if (
    strlen($identifier) > 150 ||
    strlen($password) > 1024
) {

    jsonResponse([

        'success' => false,

        'message' => 'Dữ liệu vượt quá giới hạn cho phép.'

    ], 422);

}


// ==========================================
// 10. GIỚI HẠN SỐ LẦN ĐĂNG NHẬP
// ==========================================

if (!isset($_SESSION['login_attempts'])) {

    $_SESSION['login_attempts'] = 0;

}

if (!isset($_SESSION['login_locked_until'])) {

    $_SESSION['login_locked_until'] = 0;

}

if ($_SESSION['login_locked_until'] > time()) {

    $remainingSeconds =

        (int) $_SESSION['login_locked_until']
        - time();

    header(
        'Retry-After: ' . $remainingSeconds
    );

    jsonResponse([

        'success' => false,

        'message' =>
            'Bạn đã đăng nhập sai quá nhiều lần. '
            . 'Vui lòng thử lại sau '
            . $remainingSeconds
            . ' giây.',

        'retry_after' => $remainingSeconds

    ], 429);

}

if (
    $_SESSION['login_locked_until'] !== 0 &&
    $_SESSION['login_locked_until'] <= time()
) {

    $_SESSION['login_attempts'] = 0;

    $_SESSION['login_locked_until'] = 0;

}


// ==========================================
// 11. HÀM GHI NHẬN ĐĂNG NHẬP THẤT BẠI
// ==========================================

function recordFailedLogin(): void
{
    $_SESSION['login_attempts']++;

    if ($_SESSION['login_attempts'] >= 5) {

        $_SESSION['login_locked_until'] =
            time() + 300;

    }
}


// ==========================================
// 12. TRUY VẤN TÀI KHOẢN
// ==========================================

try {

    $sql = "SELECT
                id,
                full_name,
                student_code,
                email,
                password,
                role,
                status
            FROM users
            WHERE email = :email
               OR student_code = :student_code
            LIMIT 1";

    $statement = $pdo->prepare($sql);

    $statement->execute([

        'email' => $identifier,

        'student_code' => $identifier

    ]);

    $user = $statement->fetch();


    // ======================================
    // 13. KIỂM TRA MẬT KHẨU
    // ======================================

    if (
        !$user ||
        !password_verify(
            $password,
            $user['password']
        )
    ) {

        recordFailedLogin();

        jsonResponse([

            'success' => false,

            'message' =>
                'Email, mã số sinh viên '
                . 'hoặc mật khẩu không chính xác.'

        ], 401);

    }


    // ======================================
    // 14. KIỂM TRA TRẠNG THÁI TÀI KHOẢN
    // ======================================

    if ($user['status'] !== 'active') {

        jsonResponse([

            'success' => false,

            'message' =>
                'Tài khoản không còn hoạt động. '
                . 'Vui lòng liên hệ quản trị viên.'

        ], 403);

    }


    // ======================================
    // 15. CẬP NHẬT THỜI GIAN ĐĂNG NHẬP
    // ======================================

    // ======================================
// 15. CẬP NHẬT THÔNG TIN ĐĂNG NHẬP
// ======================================

$pdo->beginTransaction();

// Khóa bản ghi tài khoản để kiểm tra
// trạng thái mới nhất trước khi đăng nhập.

$lockStatement = $pdo->prepare(

    "SELECT password, status, role
     FROM users
     WHERE id = :id
     LIMIT 1
     FOR UPDATE"

);

$lockStatement->execute([

    'id' => $user['id']

]);

$currentAccount = $lockStatement->fetch(
    PDO::FETCH_ASSOC
);

if (
    !$currentAccount
    || $currentAccount['status'] !== 'active'
    || !in_array(
        $currentAccount['role'],
        ['user', 'admin'],
        true
    )
    || !hash_equals(
        $currentAccount['password'],
        $user['password']
    )
) {

    $pdo->rollBack();

    jsonResponse([

        'success' => false,

        'message' =>
            'Thông tin tài khoản đã thay đổi. '
            . 'Vui lòng đăng nhập lại.'

    ], 409);

}

$user['role'] = $currentAccount['role'];

// Tự động nâng cấp bản băm mật khẩu
// nếu thuật toán hoặc cấu hình đã thay đổi.

if (
    password_needs_rehash(
        $currentAccount['password'],
        PASSWORD_DEFAULT
    )
) {

    $newPasswordHash = password_hash(
        $password,
        PASSWORD_DEFAULT
    );

    $updateStatement = $pdo->prepare(

        "UPDATE users
         SET password = :password,
             last_login = NOW(),
             updated_at = NOW()
         WHERE id = :id"

    );

    $updateStatement->execute([

        'password' => $newPasswordHash,

        'id' => $user['id']

    ]);

} else {

    $updateStatement = $pdo->prepare(

        "UPDATE users
         SET last_login = NOW()
         WHERE id = :id"

    );

    $updateStatement->execute([

        'id' => $user['id']

    ]);

}


    // ======================================
    // 16. XỬ LÝ GHI NHỚ ĐĂNG NHẬP
    // ======================================

    // Thu hồi token ghi nhớ cũ của thiết bị

    $oldCookie = $_COOKIE['remember_login'] ?? '';

    if (
        is_string($oldCookie) &&
        preg_match(
            '/^([a-f0-9]{32}):([a-f0-9]{64})$/D',
            $oldCookie,
            $matches
        )
    ) {

        $deleteStatement = $pdo->prepare(

            "DELETE FROM remember_tokens
            WHERE selector = :selector
            AND token_hash = :token_hash"

        );

        $deleteStatement->execute([

            'selector' => $matches[1],

            'token_hash' => hash(
                'sha256',
                $matches[2]
            )

        ]);

    }

    $cookieValue = '';

    $cookieExpiry = time() - 3600;

    if ($remember) {

        // Tạo mã nhận diện ngẫu nhiên

        $selector = bin2hex(random_bytes(16));

        // Tạo token xác thực ngẫu nhiên

        $validator = bin2hex(random_bytes(32));

        // Chỉ lưu bản băm của token vào MySQL

        $tokenHash = hash('sha256', $validator);

        // Thời gian hết hạn: 30 ngày

        $cookieExpiry =
            time() + REMEMBER_DAYS * 86400;

        $expiresAt = date(
            'Y-m-d H:i:s',
            $cookieExpiry
        );

        $tokenStatement = $pdo->prepare(
            "INSERT INTO remember_tokens (
                user_id,
                selector,
                token_hash,
                expires_at
            )
            VALUES (
                :user_id,
                :selector,
                :token_hash,
                :expires_at
            )"
        );

        $tokenStatement->execute([

            'user_id' => $user['id'],

            'selector' => $selector,

            'token_hash' => $tokenHash,

            'expires_at' => $expiresAt

        ]);

        $cookieValue =
            $selector . ':' . $validator;

    }

    $pdo->commit();

    setcookie(

        'remember_login',

        $cookieValue,

        [

            'expires' => $cookieExpiry,

            'path' => '/timkiemdothatlac/',

            'secure' =>
                !empty($_SERVER['HTTPS']) &&
                $_SERVER['HTTPS'] !== 'off',

            'httponly' => true,

            'samesite' => 'Lax'

        ]

    );


    // ======================================
    // 17. TẠO SESSION ĐĂNG NHẬP
    // ======================================

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];

    $_SESSION['full_name'] = $user['full_name'];

    $_SESSION['role'] = $user['role'];

    $_SESSION['login_time'] = time();

    $_SESSION['login_attempts'] = 0;

    $_SESSION['login_locked_until'] = 0;

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));


    // ======================================
    // 18. TRẢ KẾT QUẢ CHO JAVASCRIPT
    // ======================================

    jsonResponse([

        'success' => true,

        'message' => 'Đăng nhập thành công.',

        'redirect' => getRedirectUrl($user['role'])

    ]);


// ==========================================
// 19. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log($exception->getMessage());

    jsonResponse([

        'success' => false,

        'message' =>
            'Hệ thống đang gặp sự cố. '
            . 'Vui lòng thử lại sau.'

    ], 500);

}
