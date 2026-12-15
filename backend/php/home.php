
<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

require_once __DIR__ . '/../../config/config.php';


// ==========================================
// 2. XÁC ĐỊNH LOẠI YÊU CẦU
// ==========================================

$action = $_GET['action'] ?? '';

$isApi = $action === 'dashboard';

header('Cache-Control: no-store');

if ($isApi) {

    header(
        'Content-Type: application/json; charset=UTF-8'
    );

}


// ==========================================
// 3. HÀM TRẢ VỀ JSON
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
// 4. HÀM YÊU CẦU ĐĂNG NHẬP
// ==========================================

function requireLogin(bool $isApi): void
{
    if ($isApi) {

        respond([

            'success' => false,

            'message' =>
                'Bạn cần đăng nhập để tiếp tục.'

        ], 401);

    }

    header(
        'Location: /timkiemdothatlac/frontend/html/login.html'
    );

    exit;
}


// ==========================================
// 5. KIỂM TRA PHIÊN ĐĂNG NHẬP
// ==========================================

$userId = filter_var(

    $_SESSION['user_id'] ?? null,

    FILTER_VALIDATE_INT,

    [

        'options' => [

            'min_range' => 1

        ]

    ]

);

if ($userId === false) {

    requireLogin($isApi);

}


// ==========================================
// 6. KIỂM TRA PHƯƠNG THỨC HTTP
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    respond([

        'success' => false,

        'message' =>
            'Phương thức không hợp lệ.'

    ], 405);

}


// ==========================================
// 7. KẾT NỐI CƠ SỞ DỮ LIỆU
// ==========================================

try {


    require_once
        __DIR__ . '/../../config/database.php';

    if (
        !isset($pdo)
        || !($pdo instanceof PDO)
    ) {

        throw new RuntimeException(
            'Không tìm thấy kết nối PDO.'
        );

    }


    // ======================================
    // 8. LẤY THÔNG TIN TÀI KHOẢN
    // ======================================

    $userSql = "

        SELECT

            id,

            full_name,
            avatar,

            student_code,

            email,

            role,

            status

        FROM users

        WHERE id = :id

        LIMIT 1

    ";

    $userStatement =
        $pdo->prepare($userSql);

    $userStatement->execute([

        'id' => $userId

    ]);

    $user = $userStatement->fetch(
        PDO::FETCH_ASSOC
    );


    // ======================================
    // 9. KIỂM TRA TRẠNG THÁI TÀI KHOẢN
    // ======================================

    if (
        !$user
        || $user['status'] !== 'active'
    ) {

        $_SESSION = [];

        session_destroy();

        requireLogin($isApi);

    }


    // ======================================
    // 10. PHÂN QUYỀN QUẢN TRỊ VIÊN
    // ======================================

    if ($user['role'] === 'admin') {

        if ($isApi) {

            respond([

                'success' => false,

                'message' =>
                    'Vui lòng truy cập trang quản trị.',

                'redirect' =>
                    '/timkiemdothatlac/admin/dashboard.php'

            ], 403);

        }

        header(
                'Location: /timkiemdothatlac/admin/dashboard.php'
            );

        exit;

    }

    if ($user['role'] !== 'user') {

        respond([

            'success' => false,

            'message' =>
                'Bạn không có quyền truy cập.'

        ], 403);

    }


    // ======================================
    // 11. KHỞI TẠO TOKEN CSRF
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));

    }


    // ======================================
    // 12. HIỂN THỊ GIAO DIỆN HTML
    // ======================================

    if (!$isApi) {

        header(
            'Content-Type: text/html; charset=UTF-8'
        );

        readfile(
            __DIR__ . '/../../frontend/html/home.html'
        );

        exit;

    }
    // Giải phóng khóa session trước khi truy vấn thống kê.

$csrfToken = $_SESSION['csrf_token'];

session_write_close();


    // ======================================
    // 13. THỐNG KÊ TIN ĐÃ ĐĂNG
    // ======================================

    $postSql = "

        SELECT

            COUNT(*) AS total_posts,

            COALESCE(

                SUM(
                    CASE
                        WHEN status = 'pending'
                        THEN 1
                        ELSE 0
                    END
                ),

                0

            ) AS pending_posts,

            COALESCE(

                SUM(
                    CASE
                        WHEN status = 'returned'
                        THEN 1
                        ELSE 0
                    END
                ),

                0

            ) AS returned_posts

        FROM posts

        WHERE user_id = :user_id

        AND deleted_at IS NULL

    ";

    $postStatement =
        $pdo->prepare($postSql);

    $postStatement->execute([

        'user_id' => $userId

    ]);

    $postStatistics =
        $postStatement->fetch(
            PDO::FETCH_ASSOC
        );


    // ======================================
    // 14. THỐNG KÊ YÊU CẦU NHẬN ĐỒ
    // ======================================

    $requestSql = "

        SELECT COUNT(*)

        FROM requests

        WHERE requester_id = :user_id

        AND request_type = 'claim'

    ";

    $requestStatement =
        $pdo->prepare($requestSql);

    $requestStatement->execute([

        'user_id' => $userId

    ]);

    $totalRequests =
        (int) $requestStatement->fetchColumn();


    // ======================================
    // 15. ĐẾM THÔNG BÁO CHƯA ĐỌC
    // ======================================

    $notificationSql = "

        SELECT COUNT(*)

        FROM notifications

        WHERE user_id = :user_id

        AND is_read = 0

    ";

    $notificationStatement =
        $pdo->prepare($notificationSql);

    $notificationStatement->execute([

        'user_id' => $userId

    ]);

    $unreadNotifications =
        (int) $notificationStatement->fetchColumn();


    // ======================================
    // 16. LẤY TIN THẤT LẠC GẦN ĐÂY
    // ======================================

    $recentSql = "

        SELECT

            p.id,

            p.title,

            p.post_type,

            p.location,

            p.event_time,

            p.status,

            p.created_at,

            (

                SELECT pi.image_path

                FROM post_images AS pi

                WHERE pi.post_id = p.id

                ORDER BY

                    pi.sort_order ASC,

                    pi.id ASC

                LIMIT 1

            ) AS image_path

        FROM posts AS p

        WHERE p.status IN (

            'searching',

            'finding_owner'

        )

        AND p.approved_at IS NOT NULL

        AND p.is_hidden = 0

        AND p.deleted_at IS NULL

        ORDER BY

            p.created_at DESC,

            p.id DESC

        LIMIT 4

    ";

    $recentStatement =
        $pdo->prepare($recentSql);

    $recentStatement->execute();

    $recentPosts =
        $recentStatement->fetchAll(
            PDO::FETCH_ASSOC
        );


    // ======================================
    // 17. CHUẨN HÓA DỮ LIỆU THỐNG KÊ
    // ======================================

    $statistics = [

        'total_posts' =>
            (int) $postStatistics['total_posts'],

        'total_requests' =>
            $totalRequests,

        'pending_posts' =>
            (int) $postStatistics['pending_posts'],

        'returned_posts' =>
            (int) $postStatistics['returned_posts']

    ];


    // ======================================
    // 18. TRẢ DỮ LIỆU CHO JAVASCRIPT
    // ======================================

    respond([

        'success' => true,

        'csrf_token' =>
            $csrfToken,

        'user' => [

            'id' => (int) $user['id'],

            'full_name' => $user['full_name'],
            'avatar' => $user['avatar'],

            'role' => $user['role']

        ],

        'statistics' =>
            $statistics,

        'unread_notifications' =>
            $unreadNotifications,

        'recent_posts' =>
            $recentPosts

    ]);


// ==========================================
// 19. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $e) {

    error_log(

        'HOME ERROR: '
        . $e->getMessage()

    );

    if ($isApi) {

        respond([

            'success' => false,

            'message' =>
                'Không thể tải dữ liệu trang chủ.'

        ], 500);

    }
    http_response_code(500);

    header(
        'Content-Type: text/plain; charset=UTF-8'
    );

    echo 'Hệ thống đang gặp sự cố.';

}
