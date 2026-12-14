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


// ==========================================
// 6. HÀM KIỂM TRA QUYỀN HỦY
// ==========================================

function canCancelRequest(array $request): bool
{
    return in_array(

        $request['status'],

        ['processing', 'confirmed', 'disputed'],

        true

    )

    && $request['completed_at'] === null

    && $request['post_status'] !== 'returned'

    && (int) $request['requester_handover_confirmed'] === 0

    && (int) $request['owner_handover_confirmed'] === 0;
}


// ==========================================
// 7. KIỂM TRA TÀI KHOẢN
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
    // 8. KHỞI TẠO CSRF TOKEN
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =

            bin2hex(random_bytes(32));

    }

    $csrfToken = $_SESSION['csrf_token'];


    // ======================================
    // 9. KIỂM TRA CSRF KHI GỬI POST
    // ======================================

    if ($method === 'POST') {

        $submittedToken =

            $_POST['csrf_token'] ?? '';

        if (

            !is_string($submittedToken)

            || !hash_equals(

                $csrfToken,

                $submittedToken

            )

        ) {

            fail(

                'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.',

                403

            );

        }

    }

    session_write_close();


    // ======================================
    // 10. GET: LẤY DANH SÁCH YÊU CẦU
    // ======================================

    if ($method === 'GET') {

        $statement = $pdo->prepare(

            "SELECT

                r.id,

                r.post_id,

                r.request_type,

                r.status,

                r.message,

                r.response_message,

                r.created_at,

                r.updated_at,

                r.confirmed_at,

                r.completed_at,

                r.requester_handover_confirmed,

                r.owner_handover_confirmed,

                p.title,

                p.location,

                p.event_time,

                p.status AS post_status,

                p.is_hidden,

                p.deleted_at,

                u.full_name AS owner_name,

                CASE

                    WHEN p.is_hidden = 0

                    AND p.deleted_at IS NULL

                    AND p.approved_at IS NOT NULL

                    AND p.status IN (
                        'searching',
                        'finding_owner',
                        'returned'
                    )

                    AND u.status = 'active'

                    THEN (

                        SELECT pi.image_path

                        FROM post_images pi

                        WHERE pi.post_id = p.id

                        ORDER BY pi.sort_order ASC, pi.id ASC

                        LIMIT 1

                    )

                    ELSE NULL

                END AS image_path

             FROM requests r

             INNER JOIN posts p
                ON p.id = r.post_id

             INNER JOIN users u
                ON u.id = p.user_id

             WHERE r.requester_id = ?

             ORDER BY r.created_at DESC, r.id DESC"

        );

        $statement->execute([$userId]);

        $requests = $statement->fetchAll(PDO::FETCH_ASSOC);


        // ==================================
        // 11. XỬ LÝ DỮ LIỆU TRẢ VỀ
        // ==================================

        foreach ($requests as &$request) {

            $request['id'] = (int) $request['id'];

            $request['post_id'] = (int) $request['post_id'];

            $request['can_cancel'] =

                canCancelRequest($request);

            unset(

                $request['requester_handover_confirmed'],

                $request['owner_handover_confirmed'],

                $request['is_hidden'],

                $request['deleted_at']

            );

        }

        unset($request);

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'requests' => $requests

        ]);

    }


    // ======================================
    // 12. POST: KIỂM TRA HÀNH ĐỘNG
    // ======================================

    $action = $_POST['action'] ?? '';

    if ($action !== 'cancel') {

        fail('Hành động không hợp lệ.');

    }

    $requestId = filter_var(

        $_POST['request_id'] ?? null,

        FILTER_VALIDATE_INT,

        ['options' => ['min_range' => 1]]

    );

    if (!$requestId) {

        fail('Mã yêu cầu không hợp lệ.');

    }


    // ======================================
    // 13. TÌM BÀI ĐĂNG CỦA YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT post_id

         FROM requests

         WHERE id = ?

         AND requester_id = ?

         LIMIT 1"

    );

    $statement->execute([

        $requestId,

        $userId

    ]);

    $postId = $statement->fetchColumn();

    if (!$postId) {

        fail('Không tìm thấy yêu cầu của bạn.', 404);

    }


    // ======================================
    // 14. BẮT ĐẦU TRANSACTION
    // ======================================

    $pdo->beginTransaction();


    // Khóa bài đăng trước để tránh xung đột
    // với chức năng xác nhận trao trả sau này.

    $postStatement = $pdo->prepare(

        "SELECT

            id,

            user_id,

            title,

            status

         FROM posts

         WHERE id = ?

         LIMIT 1

         FOR UPDATE"

    );

    $postStatement->execute([$postId]);

    $post = $postStatement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        $pdo->rollBack();

        fail('Không tìm thấy bài đăng.', 404);

    }


    // ======================================
    // 15. KHÓA VÀ KIỂM TRA YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            id,

            post_id,

            requester_id,

            status,

            completed_at,

            requester_handover_confirmed,

            owner_handover_confirmed

         FROM requests

         WHERE id = ?

         AND requester_id = ?

         AND post_id = ?

         LIMIT 1

         FOR UPDATE"

    );

    $statement->execute([

        $requestId,

        $userId,

        $postId

    ]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$request) {

        $pdo->rollBack();

        fail('Không tìm thấy yêu cầu của bạn.', 404);

    }

    $request['post_status'] = $post['status'];
        if ($request['status'] === 'cancelled') {

        $pdo->rollBack();

        respond([

            'success' => true,

            'message' => 'Yêu cầu này đã được hủy trước đó.',

            'request_id' => $requestId,

            'status' => 'cancelled',

            'already_cancelled' => true

        ]);

    }

    if (!canCancelRequest($request)) {

        $pdo->rollBack();

        fail(

            'Yêu cầu này không còn đủ điều kiện để hủy.',

            409

        );

    }

    $oldStatus = $request['status'];


    // ======================================
    // 16. CẬP NHẬT TRẠNG THÁI ĐÃ HỦY
    // ======================================

    $updateStatement = $pdo->prepare(

    "UPDATE requests

     SET status = 'cancelled',

         requester_contact_consent = 0,

         owner_contact_consent = 0,

         updated_at = NOW()

     WHERE id = ?

     AND requester_id = ?

     AND post_id = ?

     AND status = ?

     AND completed_at IS NULL

     AND requester_handover_confirmed = 0

     AND owner_handover_confirmed = 0"

        );

        $updateStatement->execute([

            $requestId,

            $userId,

            $postId,

            $oldStatus

        ]);

        // Chỉ tiếp tục khi cập nhật thành công đúng một yêu cầu.
        if ($updateStatement->rowCount() !== 1) {

            $pdo->rollBack();

            fail(

                'Trạng thái yêu cầu đã thay đổi. '
                . 'Vui lòng tải lại trang và thử lại.',

                409

            );

        }


    // ======================================
    // 17. LƯU LỊCH SỬ XỬ LÝ
    // ======================================

    $historyStatement = $pdo->prepare(

        "INSERT INTO request_history (

            request_id,

            actor_id,

            action,

            old_status,

            new_status,

            note

        ) VALUES (?, ?, 'cancel', ?, 'cancelled', ?)"

    );

    $historyStatement->execute([

        $requestId,

        $userId,

        $oldStatus,

        'Người gửi đã xác nhận hủy yêu cầu.'

    ]);


    // ======================================
    // 18. GỬI THÔNG BÁO CHO NGƯỜI ĐĂNG
    // ======================================

    $notificationTitle = 'Yêu cầu đã được hủy';

    $notificationMessage =

        $user['full_name']

        . ' đã hủy yêu cầu đối với đồ vật "'

        . $post['title']

        . '".';

    $notificationStatement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id,

            request_id,

            is_read

        ) VALUES (

            ?, ?, ?, 'request_cancelled', ?, ?, 0

        )"

    );

    $notificationStatement->execute([

        $post['user_id'],

        $notificationTitle,

        $notificationMessage,

        $postId,

        $requestId

    ]);


    // ======================================
    // 19. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'message' => 'Hủy yêu cầu thành công.',

        'request_id' => $requestId,

        'status' => 'cancelled'

    ]);


// ==========================================
// 20. XỬ LÝ LỖI
// ==========================================

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(

        'MY_REQUESTS: ' . $error->getMessage()

    );

    fail(

        'Không thể xử lý yêu cầu. Vui lòng thử lại.',

        500

    );

}