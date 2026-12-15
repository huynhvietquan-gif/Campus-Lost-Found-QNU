<?php

// ==========================================
// 1. KHỞI TẠO
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: private, no-store');

header('X-Content-Type-Options: nosniff');

date_default_timezone_set('Asia/Ho_Chi_Minh');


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
// 5. KIỂM TRA MÃ YÊU CẦU
// ==========================================

$requestId = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    ['options' => ['min_range' => 1]]

);

if (!$requestId) {

    fail('Mã yêu cầu không hợp lệ.');

}


// ==========================================
// 6. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';


// ==========================================
// 7. HÀM LƯU LỊCH SỬ
// ==========================================

function saveHistory(

    PDO $pdo,

    int $requestId,

    int $actorId,

    string $action,

    string $oldStatus,

    string $newStatus,

    string $note

): void {

    $statement = $pdo->prepare(

        "INSERT INTO request_history (

            request_id,

            actor_id,

            action,

            old_status,

            new_status,

            note

        ) VALUES (?, ?, ?, ?, ?, ?)"

    );

    $statement->execute([

        $requestId,

        $actorId,

        $action,

        $oldStatus,

        $newStatus,

        $note

    ]);
}


// ==========================================
// 8. HÀM GỬI THÔNG BÁO
// ==========================================

function sendNotification(

    PDO $pdo,

    int $userId,

    string $title,

    string $message,

    string $type,

    int $postId,

    int $requestId

): void {

    $statement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id,

            request_id

        ) VALUES (?, ?, ?, ?, ?, ?)"

    );

    $statement->execute([

        $userId,

        $title,

        $message,

        $type,

        $postId,

        $requestId

    ]);
}


// ==========================================
// 9. KIỂM TRA BÀI ĐĂNG CÔNG KHAI
// ==========================================

function isPublicPost(array $post): bool
{
    return

        in_array(

            $post['status'],

            ['searching', 'finding_owner', 'returned'],

            true

        )

        && !empty($post['approved_at'])

        && (int) $post['is_hidden'] === 0

        && empty($post['deleted_at']);
}


// ==========================================
// 10. KIỂM TRA TRANH CHẤP
// ==========================================

function hasDispute(

    PDO $pdo,

    int $postId,

    bool $lock = false

): bool {

    $sql = "SELECT id

            FROM requests

            WHERE post_id = ?

            AND status = 'disputed'

            LIMIT 1";

    if ($lock) {

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$postId]);

    return (bool) $statement->fetchColumn();
}


// ==========================================
// 11. LẤY THÔNG TIN TÀI KHOẢN
// ==========================================

function getUser(PDO $pdo, int $id): array
{
    $statement = $pdo->prepare(

        "SELECT

            id,

            full_name,

            email,

            phone,

            role,

            status

         FROM users

         WHERE id = ?

         LIMIT 1"

    );

    $statement->execute([$id]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$user) {

        throw new DomainException(

            'Không tìm thấy tài khoản liên quan.',

            404

        );

    }

    return $user;
}


// ==========================================
// 12. LẤY THÔNG TIN BÀI ĐĂNG
// ==========================================

function getPost(

    PDO $pdo,

    int $postId,

    bool $lock = false

): array {

    $sql = "SELECT

                id,

                user_id,

                title,

                post_type,

                location,

                event_time,

                status,

                approved_at,

                is_hidden,

                deleted_at

            FROM posts

            WHERE id = ?

            LIMIT 1";

    if ($lock) {

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$postId]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        throw new DomainException(

            'Không tìm thấy bài đăng.',

            404

        );

    }

    return $post;
}


// ==========================================
// 13. LẤY THÔNG TIN YÊU CẦU
// ==========================================

function getRequest(

    PDO $pdo,

    int $requestId,

    int $postId,

    bool $lock = false

): array {

    $sql = "SELECT

                id,

                post_id,

                requester_id,

                request_type,

                status,

                requester_contact_consent,

                owner_contact_consent,

                requester_handover_confirmed,

                owner_handover_confirmed,

                confirmed_at,

                completed_at

            FROM requests

            WHERE id = ?

            AND post_id = ?

            LIMIT 1";

    if ($lock) {

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$requestId, $postId]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$request) {

        throw new DomainException(

            'Không tìm thấy yêu cầu.',

            404

        );

    }

    return $request;
}


// ==========================================
// 14. XỬ LÝ CHÍNH
// ==========================================

try {

    $user = getUser($pdo, $userId);

    if ($user['status'] !== 'active') {

        fail('Tài khoản không còn hoạt động.', 401);

    }

    if ($user['role'] !== 'user') {

        fail('Bạn không có quyền truy cập.', 403);

    }


    // ======================================
    // 15. KIỂM TRA CSRF TOKEN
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
    // 16. KIỂM TRA QUYỀN TRUY CẬP
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            r.post_id

         FROM requests r

         INNER JOIN posts p

            ON p.id = r.post_id

         WHERE r.id = ?

         AND (

            r.requester_id = ?

            OR p.user_id = ?

         )

         LIMIT 1"

    );

    $statement->execute([

        $requestId,

        $userId,

        $userId

    ]);

    $postId = $statement->fetchColumn();

    if (!$postId) {

        fail('Không tìm thấy yêu cầu.', 404);

    }

    $postId = (int) $postId;


    // ======================================
    // 17. KHÓA DỮ LIỆU KHI CẬP NHẬT
    // ======================================

    if ($method === 'POST') {

        $pdo->beginTransaction();

    }

    $lock = $method === 'POST';


    // Khóa bài đăng trước, yêu cầu sau.

    $post = getPost(

        $pdo,

        $postId,

        $lock

    );

    $item = getRequest(

        $pdo,

        $requestId,

        $postId,

        $lock

    );

    $ownerId = (int) $post['user_id'];

    $requesterId = (int) $item['requester_id'];

    if (

        $userId !== $ownerId

        && $userId !== $requesterId

    ) {

        throw new DomainException(

            'Bạn không có quyền truy cập yêu cầu này.',

            403

        );

    }


    // ======================================
    // 18. XÁC ĐỊNH VAI TRÒ
    // ======================================

    $isOwner = $userId === $ownerId;

    $partnerId = $isOwner

        ? $requesterId

        : $ownerId;

    $partner = getUser($pdo, $partnerId);


    // Tên cột chỉ lấy từ danh sách cố định.

    $consentColumn = $isOwner

        ? 'owner_contact_consent'

        : 'requester_contact_consent';

    $partnerConsentColumn = $isOwner

        ? 'requester_contact_consent'

        : 'owner_contact_consent';

    $confirmColumn = $isOwner

        ? 'owner_handover_confirmed'

        : 'requester_handover_confirmed';

    $partnerConfirmColumn = $isOwner

        ? 'requester_handover_confirmed'

        : 'owner_handover_confirmed';


    // ======================================
    // 19. KIỂM TRA ĐIỀU KIỆN TRAO TRẢ
    // ======================================

    $disputed = hasDispute(

        $pdo,

        $postId,

        $lock

    );

    $validType = (

        $item['request_type'] === 'claim'

        && $post['post_type'] === 'found'

        && $post['status'] === 'finding_owner'

    ) || (

        $item['request_type'] === 'return'

        && $post['post_type'] === 'lost'

        && $post['status'] === 'searching'

    );

    $canManage =

        $item['status'] === 'confirmed'

        && isPublicPost($post)

        && $validType

        && !$disputed

        && $partner['status'] === 'active'

        && $partner['role'] === 'user';

    $myConsent =

        (int) $item[$consentColumn] === 1;

    $partnerConsent =

        (int) $item[$partnerConsentColumn] === 1;

    $myConfirmed =

        (int) $item[$confirmColumn] === 1;

    $partnerConfirmed =

        (int) $item[$partnerConfirmColumn] === 1;

    $contactVisible =

        $canManage

        && $myConsent

        && $partnerConsent;


    // ======================================
    // 20. GET: HIỂN THỊ THÔNG TIN
    // ======================================

    if ($method === 'GET') {

        $statement = $pdo->prepare(

            "SELECT image_path

             FROM post_images

             WHERE post_id = ?

             ORDER BY sort_order ASC, id ASC

             LIMIT 1"

        );

        $statement->execute([$postId]);

        $imagePath = $statement->fetchColumn();

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'request' => [

                'id' => (int) $item['id'],

                'request_type' => $item['request_type'],

                'status' => $item['status'],

                'confirmed_at' => $item['confirmed_at'],

                'completed_at' => $item['completed_at']

            ],

            'post' => [

                'id' => $postId,

                'title' => $post['title'],

                'location' => $post['location'],

                'event_time' => $post['event_time'],

                'status' => $post['status'],

                'is_public' => isPublicPost($post),

                'image_path' => isPublicPost($post)

                    ? ($imagePath ?: null)

                    : null

            ],

            'partner' => [

                'full_name' => $partner['full_name'],

                'email' => $contactVisible

                    ? $partner['email']

                    : null,

                'phone' => $contactVisible

                    ? $partner['phone']

                    : null

            ],

            'state' => [

                'is_owner' => $isOwner,

                'can_manage' => $canManage,

                'has_dispute' => $disputed,

                'my_consent' => $myConsent,

                'partner_consent' => $partnerConsent,

                'contact_visible' => $contactVisible,

                'my_confirmed' => $myConfirmed,

                'partner_confirmed' => $partnerConfirmed

            ]

        ]);

    }


    // ======================================
    // 21. POST: KIỂM TRA THAO TÁC
    // ======================================

    $action = $_POST['action'] ?? '';

    if (

        !is_string($action)

        || !in_array(

            $action,

            ['consent', 'withdraw', 'confirm'],

            true

        )

    ) {

        throw new DomainException(

            'Thao tác không hợp lệ.',

            400

        );

    }

    if (!$canManage) {

        throw new DomainException(

            'Yêu cầu hiện không đủ điều kiện trao trả đồ vật.',

            409

        );

    }

    $resultMessage = '';

    $isCompleted = false;


    // ======================================
    // 22. ĐỒNG Ý CHIA SẺ LIÊN HỆ
    // ======================================

    if ($action === 'consent') {

        if (!$myConsent) {

            $statement = $pdo->prepare(

                "UPDATE requests

                 SET $consentColumn = 1

                 WHERE id = ?"

            );

            $statement->execute([$requestId]);

            saveHistory(

                $pdo,

                $requestId,

                $userId,

                'contact_consent',

                'confirmed',

                'confirmed',

                'Người dùng đồng ý chia sẻ thông tin liên hệ.'

            );

            sendNotification(

                $pdo,

                $partnerId,

                'Đồng ý chia sẻ thông tin liên hệ',

                $user['full_name']

                    . ' đã đồng ý chia sẻ thông tin liên hệ để trao trả đồ vật "'

                    . $post['title'] . '".',

                'system',

                $postId,

                $requestId

            );

        }

        $resultMessage = $partnerConsent

            ? 'Hai bên đã đồng ý chia sẻ thông tin liên hệ.'

            : 'Đã đồng ý chia sẻ. Đang chờ bên còn lại.';

    }


    // ======================================
    // 23. NGỪNG CHIA SẺ LIÊN HỆ
    // ======================================

    elseif ($action === 'withdraw') {

        if ($myConsent) {

            $statement = $pdo->prepare(

                "UPDATE requests

                 SET $consentColumn = 0

                 WHERE id = ?"

            );

            $statement->execute([$requestId]);

            saveHistory(

                $pdo,

                $requestId,

                $userId,

                'contact_withdraw',

                'confirmed',

                'confirmed',

                'Người dùng ngừng chia sẻ thông tin liên hệ.'

            );

            sendNotification(

                $pdo,

                $partnerId,

                'Cập nhật quyền chia sẻ liên hệ',

                'Bên còn lại đã ngừng chia sẻ thông tin liên hệ đối với đồ vật "'

                    . $post['title'] . '".',

                'system',

                $postId,

                $requestId

            );

        }

        $resultMessage =

            'Đã ngừng chia sẻ thông tin liên hệ.';

    }


    // ======================================
    // 24. XÁC NHẬN TRAO TRẢ
    // ======================================

    elseif ($action === 'confirm') {

        // Kiểm tra không có yêu cầu xác nhận khác.

        $statement = $pdo->prepare(

            "SELECT id

             FROM requests

             WHERE post_id = ?

             AND id <> ?

             AND status IN ('confirmed', 'completed')

             LIMIT 1

             FOR UPDATE"

        );

        $statement->execute([$postId, $requestId]);

        if ($statement->fetchColumn()) {

            throw new DomainException(

                'Bài đăng có yêu cầu xác nhận khác cần được kiểm tra.',

                409

            );

        }


        // Không xác nhận trùng.

        if (!$myConfirmed) {

            $statement = $pdo->prepare(

                "UPDATE requests

                 SET $confirmColumn = 1

                 WHERE id = ?"

            );

            $statement->execute([$requestId]);

            saveHistory(

                $pdo,

                $requestId,

                $userId,

                'handover_confirm',

                'confirmed',

                'confirmed',

                'Người dùng xác nhận đã bàn giao đồ vật.'

            );

        }


        // ==================================
        // 25. KIỂM TRA CẢ HAI BÊN
        // ==================================

        $updatedRequest = getRequest(

            $pdo,

            $requestId,

            $postId,

            true

        );

        $bothConfirmed =

            (int) $updatedRequest['owner_handover_confirmed'] === 1

            && (int) $updatedRequest['requester_handover_confirmed'] === 1;

        if (!$bothConfirmed) {

            if (!$myConfirmed) {

                sendNotification(

                    $pdo,

                    $partnerId,

                    'Đang chờ xác nhận trao trả',

                    $user['full_name']

                        . ' đã xác nhận bàn giao đồ vật "'

                        . $post['title']

                        . '". Vui lòng xác nhận sau khi trao trả thực tế.',

                    'system',

                    $postId,

                    $requestId

                );

            }

            $resultMessage =

                'Bạn đã xác nhận. Đang chờ bên còn lại.';

        } else {


            // ==============================
            // 26. KIỂM TRA TRANH CHẤP LẦN CUỐI
            // ==============================

            if (hasDispute($pdo, $postId, true)) {

                throw new DomainException(

                    'Không thể hoàn tất khi đang có tranh chấp.',

                    409

                );

            }


                        // ==============================
            // 27. HOÀN TẤT YÊU CẦU
            // ==============================

            // Kiểm tra các yêu cầu có trạng thái
            // xung đột trên cùng một bài đăng.

            $statement = $pdo->prepare(

                "SELECT id

                 FROM requests

                 WHERE post_id = ?

                 AND id <> ?

                 AND status IN (

                    'confirmed',

                    'disputed',

                    'completed'

                 )

                 ORDER BY id ASC

                 LIMIT 1

                 FOR UPDATE"

            );

            $statement->execute([

                $postId,

                $requestId

            ]);

            if ($statement->fetchColumn() !== false) {

                throw new DomainException(

                    'Đồ vật đang có yêu cầu xác nhận khác hoặc đang xảy ra tranh chấp.',

                    409

                );

            }


            // Chỉ hoàn tất khi cả hai bên đã xác nhận.

            $statement = $pdo->prepare(

                "UPDATE requests

                 SET status = 'completed',

                     completed_at = NOW(),

                     requester_contact_consent = 0,

                     owner_contact_consent = 0

                 WHERE id = ?

                 AND post_id = ?

                 AND status = 'confirmed'

                 AND completed_at IS NULL

                 AND requester_handover_confirmed = 1

                 AND owner_handover_confirmed = 1"

            );

            $statement->execute([

                $requestId,

                $postId

            ]);

            if ($statement->rowCount() !== 1) {

                throw new DomainException(

                    'Trạng thái yêu cầu đã thay đổi hoặc chưa đủ điều kiện hoàn tất.',

                    409

                );

            }


            // ==============================
            // 28. CẬP NHẬT BÀI ĐĂNG
            // ==============================

            $statement = $pdo->prepare(

                "UPDATE posts

                 SET status = 'returned',

                     returned_at = NOW()

                 WHERE id = ?

                 AND status IN (

                    'searching',

                    'finding_owner'

                 )

                 AND approved_at IS NOT NULL

                 AND returned_at IS NULL

                 AND is_hidden = 0

                 AND deleted_at IS NULL"

            );

            $statement->execute([$postId]);

            if ($statement->rowCount() !== 1) {

                throw new DomainException(

                    'Bài đăng không còn đủ điều kiện để xác nhận trao trả.',

                    409

                );

            }


            // Lưu lịch sử hoàn tất yêu cầu.

            saveHistory(

                $pdo,

                $requestId,

                $userId,

                'handover_completed',

                'confirmed',

                'completed',

                'Cả hai bên đã xác nhận bàn giao đồ vật thành công.'

            );


            // ==============================
            // 29. LẤY CÁC YÊU CẦU CÒN LẠI
            // ==============================

            $statement = $pdo->prepare(

                "SELECT

                    id,

                    requester_id,

                    status

                 FROM requests

                 WHERE post_id = ?

                 AND id <> ?

                 AND status = 'processing'

                 ORDER BY id ASC

                 FOR UPDATE"

            );

            $statement->execute([

                $postId,

                $requestId

            ]);

            $otherRequests =

                $statement->fetchAll(PDO::FETCH_ASSOC);


            // ==============================
            // 30. ĐÓNG CÁC YÊU CẦU CÒN LẠI
            // ==============================

            $closeStatement = $pdo->prepare(

                "UPDATE requests

                 SET status = 'cancelled',

                     response_message = ?,

                     requester_contact_consent = 0,

                     owner_contact_consent = 0,

                     requester_handover_confirmed = 0,

                     owner_handover_confirmed = 0

                 WHERE id = ?

                 AND post_id = ?

                 AND status = 'processing'"

            );

            $closeReason =

                'Yêu cầu được hệ thống đóng vì đồ vật đã được trao trả thành công.';

            foreach ($otherRequests as $other) {

                $otherId = (int) $other['id'];

                $closeStatement->execute([

                    $closeReason,

                    $otherId,

                    $postId

                ]);

                if ($closeStatement->rowCount() !== 1) {

                    throw new DomainException(

                        'Trạng thái yêu cầu liên quan đã thay đổi. Vui lòng thử lại.',

                        409

                    );

                }


                // Lưu lịch sử đóng yêu cầu.

                saveHistory(

                    $pdo,

                    $otherId,

                    $userId,

                    'auto_close',

                    $other['status'],

                    'cancelled',

                    $closeReason

                );


                // Thông báo cho người gửi yêu cầu.

                sendNotification(

                    $pdo,

                    (int) $other['requester_id'],

                    'Yêu cầu đã được đóng',

                    'Đồ vật "' . $post['title']

                        . '" đã được trao trả. Yêu cầu của bạn được hệ thống đóng.',

                    'request_cancelled',

                    $postId,

                    $otherId

                );

            }


            // ==============================
            // 31. THÔNG BÁO HOÀN TẤT
            // ==============================

            foreach ([$ownerId, $requesterId] as $recipientId) {

                sendNotification(

                    $pdo,

                    $recipientId,

                    'Trao trả đồ vật thành công',

                    'Đồ vật "' . $post['title']

                        . '" đã được cả hai bên xác nhận trao trả thành công.',

                    'handover_completed',

                    $postId,

                    $requestId

                );

            }

            $isCompleted = true;

            $resultMessage =

                'Trao trả đồ vật thành công. Bài đăng đã chuyển sang Đã trả lại.';

        }

    }


    // ======================================
    // 32. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'message' => $resultMessage,

        'completed' => $isCompleted

    ]);


// ==========================================
// 33. XỬ LÝ LỖI NGHIỆP VỤ
// ==========================================

} catch (DomainException $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    $status = $error->getCode();

    if (!in_array($status, [400, 403, 404, 409], true)) {

        $status = 400;

    }

    fail($error->getMessage(), $status);


// ==========================================
// 34. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(

        'HANDOVER: ' . $error->getMessage()

    );

    fail(

        'Không thể xử lý việc trao trả. Vui lòng thử lại.',

        500

    );

}