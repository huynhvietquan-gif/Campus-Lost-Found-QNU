<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');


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

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {

    fail('Phương thức không được hỗ trợ.', 405);

}


// ==========================================
// 4. KIỂM TRA ĐĂNG NHẬP
// ==========================================

$userId = filter_var(

    $_SESSION['user_id'] ?? null,

    FILTER_VALIDATE_INT,

    ['options' => ['min_range' => 1]]

);

if (!$userId) {

    fail('Bạn cần đăng nhập.', 401);

}


// ==========================================
// 5. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');


// ==========================================
// 6. KIỂM TRA TÀI KHOẢN
// ==========================================

try {

    $statement = $pdo->prepare(

        "SELECT id, full_name, role, status

         FROM users

         WHERE id = ?

         LIMIT 1"

    );

    $statement->execute([$userId]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['status'] !== 'active') {

        fail('Tài khoản không còn hoạt động.', 401);

    }

    if ($user['role'] !== 'user') {

        fail('Bạn không có quyền truy cập.', 403);

    }


    // ======================================
    // 7. CSRF TOKEN
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =

            bin2hex(random_bytes(32));

    }

    $csrfToken = $_SESSION['csrf_token'];

    if ($method === 'POST') {

        $token = $_POST['csrf_token'] ?? '';

        if (

            !is_string($token)

            || !hash_equals($csrfToken, $token)

        ) {

            fail('Phiên làm việc không hợp lệ.', 403);

        }

    }

    session_write_close();


    // ======================================
    // 8. GET: LẤY DANH SÁCH TIN CỦA TÔI
    // ======================================

    if ($method === 'GET') {

        $statement = $pdo->prepare(

            "SELECT

                p.id,

                p.title,

                p.post_type,

                p.location,

                p.event_time,

                p.description,

                p.status,

                p.rejection_reason,

                p.is_hidden,

                p.approved_at,

                p.created_at,

                p.updated_at,

                c.name AS category_name,

                (

                    SELECT pi.image_path

                    FROM post_images pi

                    WHERE pi.post_id = p.id

                    ORDER BY pi.sort_order ASC, pi.id ASC

                    LIMIT 1

                ) AS image_path,

                (

                    SELECT COUNT(*)

                    FROM requests r

                    WHERE r.post_id = p.id

                ) AS request_count,

                (

                    SELECT COUNT(*)

                    FROM requests r

                    WHERE r.post_id = p.id

                    AND r.status IN (

                        'processing',

                        'confirmed',

                        'disputed'

                    )

                ) AS active_request_count

             FROM posts p

             INNER JOIN categories c

                ON c.id = p.category_id

             WHERE p.user_id = ?

             AND p.deleted_at IS NULL

             ORDER BY p.created_at DESC, p.id DESC"

        );

        $statement->execute([$userId]);

        $posts = $statement->fetchAll(PDO::FETCH_ASSOC);


        // ==================================
        // 9. KIỂM TRA QUYỀN SỬA, XÓA
        // ==================================

        foreach ($posts as &$post) {

            $post['id'] = (int) $post['id'];

            $post['request_count'] =

                (int) $post['request_count'];

            $post['active_request_count'] =

                (int) $post['active_request_count'];

            $post['can_edit'] =

                $post['status'] !== 'returned'

                && (int) $post['is_hidden'] === 0

                && $post['active_request_count'] === 0;

            $post['can_delete'] =

                $post['active_request_count'] === 0;

        }

        unset($post);


        // ==================================
        // 10. LẤY DANH SÁCH YÊU CẦU ĐẾN
        // ==================================

        $statement = $pdo->prepare(

            "SELECT

                r.id,

                r.post_id,

                r.request_type,

                r.status,

                r.created_at,

                r.updated_at,

                p.title,

                p.status AS post_status,

                u.full_name AS requester_name

             FROM requests r

             INNER JOIN posts p

                ON p.id = r.post_id

             INNER JOIN users u

                ON u.id = r.requester_id

             WHERE p.user_id = ?

             AND p.deleted_at IS NULL

             ORDER BY r.created_at DESC, r.id DESC"

        );

        $statement->execute([$userId]);

        $requests =

            $statement->fetchAll(PDO::FETCH_ASSOC);


        // ==================================
        // 11. THỐNG KÊ
        // ==================================

        $totalPosts = count($posts);

        $pendingPosts = 0;

        $activePosts = 0;

        foreach ($posts as $post) {

            if ($post['status'] === 'pending') {

                $pendingPosts++;

            }

            if (

                in_array(

                    $post['status'],

                    ['searching', 'finding_owner'],

                    true

                )

                && (int) $post['is_hidden'] === 0

                && $post['approved_at'] !== null

            ) {

                $activePosts++;

            }

        }

        $totalRequests = count($requests);


        // ==================================
        // 12. TRẢ VỀ DỮ LIỆU
        // ==================================

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'statistics' => [

                'total_posts' => $totalPosts,

                'pending_posts' => $pendingPosts,

                'active_posts' => $activePosts,

                'total_requests' => $totalRequests

            ],

            'posts' => $posts,

            'requests' => $requests

        ]);

    }


    // ======================================
    // 13. POST: KIỂM TRA HÀNH ĐỘNG
    // ======================================

    $action = $_POST['action'] ?? '';

    if ($action !== 'delete') {

        fail('Hành động không hợp lệ.');

    }


    // ======================================
    // 14. KIỂM TRA MÃ BÀI ĐĂNG
    // ======================================

    $postId = filter_var(

        $_POST['post_id'] ?? null,

        FILTER_VALIDATE_INT,

        ['options' => ['min_range' => 1]]

    );

    if (!$postId) {

        fail('Mã bài đăng không hợp lệ.');

    }


    // ======================================
    // 15. BẮT ĐẦU TRANSACTION
    // ======================================

    $pdo->beginTransaction();


    // ======================================
    // 16. KIỂM TRA QUYỀN SỞ HỮU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            id,

            user_id,

            title,

            status

         FROM posts

         WHERE id = ?

         AND user_id = ?

         AND deleted_at IS NULL

         LIMIT 1

         FOR UPDATE"

    );

    $statement->execute([

        $postId,

        $userId

    ]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        $pdo->rollBack();

        fail(

            'Không tìm thấy bài đăng thuộc quyền quản lý của bạn.',

            404

        );

    }


    // ======================================
    // 17. KIỂM TRA YÊU CẦU ĐANG HOẠT ĐỘNG
    // ======================================

    $statement = $pdo->prepare(

        "SELECT id

         FROM requests

         WHERE post_id = ?

         AND status IN (

             'processing',

             'confirmed',

             'disputed'

         )

         LIMIT 1

         FOR UPDATE"

    );

    $statement->execute([$postId]);

    if ($statement->fetch()) {

        $pdo->rollBack();

        fail(

            'Không thể xóa bài đăng khi vẫn còn yêu cầu chưa hoàn tất.',

            409

        );

    }


    // ======================================
    // 18. XÓA MỀM BÀI ĐĂNG
    // ======================================

    $statement = $pdo->prepare(

        "UPDATE posts

         SET

             deleted_at = NOW(),

             updated_at = NOW()

         WHERE id = ?

         AND user_id = ?

         AND deleted_at IS NULL"

    );

    $statement->execute([

        $postId,

        $userId

    ]);


    // ======================================
    // 19. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'message' => 'Xóa bài đăng thành công.'

    ]);


// ==========================================
// 20. XỬ LÝ LỖI
// ==========================================

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(

        'MY_POSTS: ' . $error->getMessage()

    );

    fail(

        'Không thể xử lý dữ liệu. Vui lòng thử lại.',

        500

    );

}