
<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header(
    'Content-Type: application/json; charset=UTF-8'
);

header('Cache-Control: no-store');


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
// 3. KIỂM TRA PHƯƠNG THỨC POST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    respond([

        'success' => false,

        'message' =>
            'Phương thức không hợp lệ.'

    ], 405);

}


// ==========================================
// 4. KIỂM TRA TOKEN CSRF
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
// 5. XÓA TOKEN GHI NHỚ ĐĂNG NHẬP
// ==========================================

// Tên cookie phải trùng với login.php.

$rememberCookieName = 'remember_login';

$rememberCookie =
    $_COOKIE[$rememberCookieName] ?? '';

if (is_string($rememberCookie)
    && $rememberCookie !== '') {

    try {

        require_once
    __DIR__ . '/../../config/config.php';

require_once
    __DIR__ . '/../../config/database.php';

        // Token có cấu trúc selector:validator.

        $parts = explode(
            ':',
            $rememberCookie,
            2
        );

        if (
            count($parts) === 2
            && preg_match(
                '/^[a-f0-9]{32}$/i',
                $parts[0]
            )
            && isset($_SESSION['user_id'])
        ) {

            $statement = $pdo->prepare(

                "DELETE FROM remember_tokens

                 WHERE selector = :selector

                 AND user_id = :user_id"

            );

            $statement->execute([

                'selector' => $parts[0],

                'user_id' => $_SESSION['user_id']

            ]);

        } else {

            throw new RuntimeException(
                'Cấu trúc cookie không hợp lệ.'
            );

        }

    } catch (Throwable $e) {

        error_log(
            'LOGOUT ERROR: ' . $e->getMessage()
        );

        respond([

            'success' => false,

            'message' =>
                'Không thể thu hồi token đăng nhập.'

        ], 500);

    }

}


// ==========================================
// 6. XÓA COOKIE GHI NHỚ ĐĂNG NHẬP
// ==========================================

setcookie(

    $rememberCookieName,

    '',

    [

        'expires' => time() - 3600,

        'path' => '/',

        'httponly' => true,

        'samesite' => 'Lax'

    ]

);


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
// 10. THÔNG BÁO THÀNH CÔNG
// ==========================================

respond([

    'success' => true,

    'message' => 'Đăng xuất thành công.'

]);
