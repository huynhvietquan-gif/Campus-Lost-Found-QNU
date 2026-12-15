<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

require_once __DIR__ . '/../../config/config.php';

header(
    'Content-Type: application/json; charset=UTF-8'
);

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');


// ==========================================
// 2. HÀM PHẢN HỒI JSON
// ==========================================

function respond(
    array $data,
    int $status = 200
): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// ==========================================
// 3. KIỂM TRA PHƯƠNG THỨC
// ==========================================

if (
    ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
) {

    header('Allow: POST');

    respond([

        'success' => false,

        'message' =>
            'Phương thức không hợp lệ.'

    ], 405);

}


// ==========================================
// 4. KIỂM TRA CSRF TOKEN
// ==========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (

    !is_string($csrfToken)

    || empty($_SESSION['csrf_token'])

    || !hash_equals(

        $_SESSION['csrf_token'],

        $csrfToken

    )

) {

    respond([

        'success' => false,

        'message' =>
            'Phiên làm việc không hợp lệ.'

    ], 403);

}


// ==========================================
// 5. THU HỒI TOKEN GHI NHỚ ĐĂNG NHẬP
// ==========================================

$rememberCookieName = 'remember_login';

$rememberCookie =
    $_COOKIE[$rememberCookieName] ?? '';

$secureCookie =

    !empty($_SERVER['HTTPS'])

    && $_SERVER['HTTPS'] !== 'off';

$revocationFailed = false;

if (

    is_string($rememberCookie)

    && preg_match(

        '/^([a-f0-9]{32}):([a-f0-9]{64})$/D',

        $rememberCookie,

        $matches

    )

) {

    try {

        require_once
            __DIR__ . '/../../config/database.php';

        $statement = $pdo->prepare(

            "DELETE FROM remember_tokens
             WHERE selector = :selector
             AND token_hash = :token_hash"

        );

        $statement->execute([

            'selector' => $matches[1],

            'token_hash' => hash(
                'sha256',
                $matches[2]
            )

        ]);

    } catch (Throwable $error) {

        $revocationFailed = true;

        error_log(

            'LOGOUT_TOKEN_ERROR: '

            . $error->getMessage()

        );

    }

}


// ==========================================
// 6. XÓA COOKIE GHI NHỚ ĐĂNG NHẬP
// ==========================================

// Đường dẫn phải trùng với login.php.

setcookie(

    $rememberCookieName,

    '',

    [

        'expires' => time() - 3600,

        'path' => '/timkiemdothatlac/',

        'secure' => $secureCookie,

        'httponly' => true,

        'samesite' => 'Lax'

    ]

);

// Xóa thêm Cookie ở đường dẫn cũ
// để tương thích với phiên bản trước.

setcookie(

    $rememberCookieName,

    '',

    [

        'expires' => time() - 3600,

        'path' => '/',

        'secure' => $secureCookie,

        'httponly' => true,

        'samesite' => 'Lax'

    ]

);

unset($_COOKIE[$rememberCookieName]);


// ==========================================
// 7. XÓA DỮ LIỆU SESSION
// ==========================================

$_SESSION = [];


// ==========================================
// 8. XÓA COOKIE SESSION
// ==========================================

if (ini_get('session.use_cookies')) {

    $params = session_get_cookie_params();

    setcookie(

        session_name(),

        '',

        [

            'expires' => time() - 3600,

            'path' => $params['path'],

            'domain' => $params['domain'],

            'secure' => $params['secure'],

            'httponly' => $params['httponly'],

            'samesite' =>
                $params['samesite'] ?? 'Lax'

        ]

    );

}


// ==========================================
// 9. HỦY PHIÊN ĐĂNG NHẬP
// ==========================================

session_destroy();


// ==========================================
// 10. TRẢ KẾT QUẢ
// ==========================================

respond([

    'success' => true,

    'message' => $revocationFailed

        ? 'Đã đăng xuất khỏi trình duyệt. '
          . 'Không thể thu hồi token trên máy chủ.'

        : 'Đăng xuất thành công.',

    'token_revoked' => !$revocationFailed

]);