<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// ==========================================
// 2. HÀM TRẢ VỀ JSON
// ==========================================

function respond(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(

        $data,

        JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE

    );

    exit;
}

function fail(string $message, int $status = 400): void
{
    respond([

        'success' => false,

        'message' => $message

    ], $status);
}

// ==========================================
// 3. KIỂM TRA PHƯƠNG THỨC
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    fail('Phương thức không được hỗ trợ.', 405);

}

// ==========================================
// 4. KIỂM TRA ĐĂNG NHẬP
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

if (!$userId) {

    fail('Bạn cần đăng nhập để tiếp tục.', 401);

}

// ==========================================
// 5. KIỂM TRA MÃ BÀI ĐĂNG
// ==========================================

$postId = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    [
        'options' => [
            'min_range' => 1
        ]
    ]

);

if (!$postId) {

    fail('Mã bài đăng không hợp lệ.');

}

// ==========================================
// 6. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';

// ==========================================
// 7. XỬ LÝ NGHIỆP VỤ
// ==========================================

try {

    // Kiểm tra tài khoản hiện tại

    $userStatement = $pdo->prepare(

        "SELECT id, role, status
         FROM users
         WHERE id = ?
         LIMIT 1"

    );

    $userStatement->execute([$userId]);

    $user = $userStatement->fetch();

    if (!$user || $user['status'] !== 'active') {

        fail('Tài khoản không còn hoạt động.', 401);

    }

    if ($user['role'] !== 'user') {

        fail('Bạn không có quyền truy cập.', 403);

    }

    session_write_close();

    // ======================================
    // 8. LẤY THÔNG TIN BÀI ĐĂNG
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            p.id,

            p.user_id,

            p.title,

            p.post_type,

            p.location,

            p.event_time,

            p.description,

            p.status,

            p.created_at,

            c.name AS category_name,

            u.full_name AS owner_name

         FROM posts p

         INNER JOIN categories c
            ON c.id = p.category_id

         INNER JOIN users u
            ON u.id = p.user_id

         WHERE p.id = ?

         AND p.status IN (
            'searching',
            'finding_owner',
            'returned'
         )

         AND p.approved_at IS NOT NULL

         AND p.is_hidden = 0

         AND p.deleted_at IS NULL

         AND u.status = 'active'

         LIMIT 1"

    );

    $statement->execute([$postId]);

    $post = $statement->fetch();

    if (!$post) {

        fail(

            'Bài đăng không tồn tại hoặc chưa được công khai.',

            404

        );

    }

    // ======================================
    // 9. LẤY DANH SÁCH HÌNH ẢNH
    // ======================================

    $imageStatement = $pdo->prepare(

        "SELECT image_path

         FROM post_images

         WHERE post_id = ?

         ORDER BY sort_order ASC, id ASC

         LIMIT 5"

    );

    $imageStatement->execute([$postId]);

    $images = $imageStatement->fetchAll(
        PDO::FETCH_COLUMN
    );

    // ======================================
    // 10. KIỂM TRA CHỦ BÀI ĐĂNG
    // ======================================

    $isOwner =
        (int) $post['user_id'] === (int) $userId;

    // ======================================
    // 11. TRẢ VỀ THÔNG TIN
    // ======================================

    respond([

        'success' => true,

        'post' => [

            'id' => (int) $post['id'],

            'title' => $post['title'],

            'post_type' => $post['post_type'],

            'location' => $post['location'],

            'event_time' => $post['event_time'],

            'description' => $post['description'],

            'status' => $post['status'],

            'created_at' => $post['created_at'],

            'category_name' => $post['category_name'],

            'owner_name' => $post['owner_name'],

            'is_owner' => $isOwner,

            'images' => $images

        ]

    ]);

} catch (Throwable $error) {

    error_log(

        'DETAIL: ' . $error->getMessage()

    );

    fail(

        'Không thể tải thông tin đồ vật. Vui lòng thử lại.',

        500

    );

}