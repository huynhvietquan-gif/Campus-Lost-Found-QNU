<?php

// ==========================================
// 1. KHỞI TẠO
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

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
// 5. KIỂM TRA ID BÀI ĐĂNG
// ==========================================

$postId = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    ['options' => ['min_range' => 1]]

);

if (!$postId) {

    fail('Mã bài đăng không hợp lệ.');

}


// ==========================================
// 6. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';


// ==========================================
// 7. HÀM LẤY BÀI ĐĂNG THUỘC SỞ HỮU
// ==========================================

function getOwnedPost(

    PDO $pdo,

    int $postId,

    int $userId,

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

            AND user_id = ?

            AND deleted_at IS NULL

            LIMIT 1";

    if ($lock) {

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$postId, $userId]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        throw new DomainException(

            'Bạn không có quyền xử lý bài đăng này.',

            404

        );

    }

    return $post;
}


// ==========================================
// 8. KIỂM TRA BÀI ĐĂNG CÔNG KHAI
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
// 9. HÀM LƯU LỊCH SỬ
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
// 10. HÀM GỬI THÔNG BÁO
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
// 11. XỬ LÝ CHÍNH
// ==========================================

try {

    // Kiểm tra tài khoản đang hoạt động.

    $statement = $pdo->prepare(

        "SELECT id, role, status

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
    // 12. CSRF TOKEN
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
    // 13. GET: LẤY DANH SÁCH YÊU CẦU
    // ======================================

    if ($method === 'GET') {

        $post = getOwnedPost(

            $pdo,

            $postId,

            $userId

        );


        // Lấy ảnh đại diện bài đăng.

        $statement = $pdo->prepare(

            "SELECT image_path

             FROM post_images

             WHERE post_id = ?

             ORDER BY sort_order ASC, id ASC

             LIMIT 1"

        );

        $statement->execute([$postId]);

        $imagePath = $statement->fetchColumn();


        // Lấy các yêu cầu thuộc bài đăng.

        $statement = $pdo->prepare(

            "SELECT

                r.id,

                r.requester_id,

                r.request_type,

                r.identification_details,

                r.message,

                r.status,

                r.response_message,

                r.created_at,

                r.confirmed_at,

                r.completed_at,

                u.full_name AS requester_name

             FROM requests r

             INNER JOIN users u

                ON u.id = r.requester_id

             WHERE r.post_id = ?

             ORDER BY r.created_at DESC, r.id DESC"

        );

        $statement->execute([$postId]);

        $requests =

            $statement->fetchAll(PDO::FETCH_ASSOC);


        // Lấy bằng chứng của từng yêu cầu.
        // Không trả về đường dẫn lưu tệp riêng tư.

        $statement = $pdo->prepare(

            "SELECT

                e.id,

                e.request_id,

                e.original_name,

                e.mime_type,

                e.file_size,

                e.created_at

             FROM request_evidence e

             INNER JOIN requests r

                ON r.id = e.request_id

             WHERE r.post_id = ?

             ORDER BY e.id ASC"

        );

        $statement->execute([$postId]);

        $evidenceRows =

            $statement->fetchAll(PDO::FETCH_ASSOC);

        $evidenceMap = [];

        foreach ($evidenceRows as $evidence) {

            $evidenceMap[$evidence['request_id']][] = [

                'id' => (int) $evidence['id'],

                'original_name' => $evidence['original_name'],

                'mime_type' => $evidence['mime_type'],

                'file_size' => (int) $evidence['file_size'],

                'created_at' => $evidence['created_at']

            ];

        }

        foreach ($requests as &$item) {

            $item['id'] = (int) $item['id'];

            $item['requester_id'] =

                (int) $item['requester_id'];

            $item['evidence'] =

                $evidenceMap[$item['id']] ?? [];

        }

        unset($item);


        // Trả dữ liệu cho JavaScript.

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'post' => [

                'id' => (int) $post['id'],

                'title' => $post['title'],

                'post_type' => $post['post_type'],

                'location' => $post['location'],

                'event_time' => $post['event_time'],

                'status' => $post['status'],

                'image_path' => $imagePath ?: null,

                'is_public' => isPublicPost($post)

            ],

            'requests' => $requests

        ]);

    }


    // ======================================
    // 14. POST: NHẬN THAO TÁC XỬ LÝ
    // ======================================

    $requestId = filter_var(

        $_POST['request_id'] ?? null,

        FILTER_VALIDATE_INT,

        ['options' => ['min_range' => 1]]

    );

    $action = $_POST['action'] ?? '';

    $reason = $_POST['reason'] ?? '';

    if (!$requestId) {

        fail('Mã yêu cầu không hợp lệ.');

    }

    if (

        !is_string($action)

        || !in_array(

            $action,

            ['confirm', 'reject', 'supplement', 'dispute'],

            true

        )

    ) {

        fail('Thao tác không hợp lệ.');

    }

    if (!is_string($reason)) {

        fail('Nội dung xử lý không hợp lệ.');

    }

    $reason = trim($reason);

    if (mb_strlen($reason) > 1000) {

        fail('Nội dung không được vượt quá 1000 ký tự.');

    }

    if ($action !== 'confirm' && $reason === '') {

        fail('Vui lòng cung cấp nội dung hoặc lý do xử lý.');

    }


    // ======================================
    // 15. BẮT ĐẦU TRANSACTION
    // ======================================

    $pdo->beginTransaction();


    // Khóa bài đăng trước khi xử lý yêu cầu.

    $post = getOwnedPost(

        $pdo,

        $postId,

        $userId,

        true

    );

    if (

        !isPublicPost($post)

        || !in_array(

            $post['status'],

            ['searching', 'finding_owner'],

            true

        )

    ) {

        throw new DomainException(

            'Bài đăng hiện không đủ điều kiện xử lý yêu cầu.',

            409

        );

    }


    // ======================================
    // 16. KIỂM TRA YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            id,

            post_id,

            requester_id,

            request_type,

            status

         FROM requests

         WHERE id = ?

         AND post_id = ?

         LIMIT 1

         FOR UPDATE"

    );

    $statement->execute([$requestId, $postId]);

    $item = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$item) {

        throw new DomainException(

            'Không tìm thấy yêu cầu thuộc bài đăng này.',

            404

        );

    }

    $oldStatus = $item['status'];

    $newStatus = $oldStatus;

    $requesterId = (int) $item['requester_id'];

    $notificationType = '';

    $notificationTitle = '';

    $notificationMessage = '';

    $resultMessage = '';

    if (

        ($action !== 'dispute' && $oldStatus !== 'processing')

        || (

            $action === 'dispute'

            && !in_array(

                $oldStatus,

                ['processing', 'confirmed'],

                true

            )

        )

    ) {

        throw new DomainException(

            'Trạng thái yêu cầu đã thay đổi hoặc không còn phù hợp.',

            409

        );

    }


    // ======================================
// 17. CHẤP THUẬN YÊU CẦU
// ======================================

if ($action === 'confirm') {

    // Kiểm tra các yêu cầu khác của cùng bài đăng.
    $statement = $pdo->prepare(

        "SELECT id, status
         FROM requests
         WHERE post_id = ?
         AND id <> ?
         AND status IN (
             'confirmed',
             'disputed',
             'completed'
         )
         LIMIT 1
         FOR UPDATE"

    );

    $statement->execute([
        $postId,
        $requestId
    ]);

    $conflictingRequest = $statement->fetch(
        PDO::FETCH_ASSOC
    );

    if ($conflictingRequest) {

        switch ($conflictingRequest['status']) {

            case 'confirmed':

                $conflictMessage =
                    'Bài đăng đã có yêu cầu được xác nhận.';

                break;

            case 'disputed':

                $conflictMessage =
                    'Bài đăng đang có yêu cầu tranh chấp. '
                    . 'Vui lòng chờ quản trị viên xử lý.';

                break;

            case 'completed':

                $conflictMessage =
                    'Đồ vật đã hoàn tất quá trình trao trả.';

                break;

            default:

                $conflictMessage =
                    'Bài đăng không đủ điều kiện xác nhận.';

        }

        throw new DomainException(
            $conflictMessage,
            409
        );

    }

    // Kiểm tra tài khoản người yêu cầu.
    $statement = $pdo->prepare(

        "SELECT id
         FROM users
         WHERE id = ?
         AND status = 'active'
         AND role = 'user'
         LIMIT 1"

    );

    $statement->execute([$requesterId]);

    if (!$statement->fetch()) {

        throw new DomainException(

            'Tài khoản người yêu cầu không còn hoạt động.',

            409

        );

    }

    $newStatus = 'confirmed';

    // Cập nhật trạng thái có điều kiện.
    $statement = $pdo->prepare(

        "UPDATE requests

         SET status = 'confirmed',

             response_message = ?,

             confirmed_at = NOW(),

             requester_contact_consent = 0,

             owner_contact_consent = 0,

             requester_handover_confirmed = 0,

             owner_handover_confirmed = 0,

             updated_at = NOW()

         WHERE id = ?

         AND post_id = ?

         AND requester_id = ?

         AND status = 'processing'

         AND completed_at IS NULL"

    );

    $statement->execute([

        $reason !== '' ? $reason : null,

        $requestId,

        $postId,

        $requesterId

    ]);

    // Không lưu lịch sử nếu cập nhật thất bại.
    if ($statement->rowCount() !== 1) {

        throw new DomainException(

            'Trạng thái yêu cầu đã thay đổi. '
            . 'Vui lòng tải lại trang.',

            409

        );

    }

    $notificationType = 'request_confirmed';

    $notificationTitle = 'Yêu cầu đã được xác nhận';

    $notificationMessage =

        'Yêu cầu liên quan đến đồ vật "'

        . $post['title']

        . '" đã được người đăng chấp thuận. '
        . 'Bạn có thể tiếp tục quy trình trao trả.';

    $resultMessage = 'Chấp thuận yêu cầu thành công.';

}


// ======================================
// 18. TỪ CHỐI YÊU CẦU
// ======================================

elseif ($action === 'reject') {

    $newStatus = 'rejected';

    $statement = $pdo->prepare(

        "UPDATE requests

         SET status = 'rejected',

             response_message = ?,

             requester_contact_consent = 0,

             owner_contact_consent = 0,

             requester_handover_confirmed = 0,

             owner_handover_confirmed = 0,

             updated_at = NOW()

         WHERE id = ?

         AND post_id = ?

         AND requester_id = ?

         AND status = 'processing'

         AND completed_at IS NULL"

    );

    $statement->execute([

        $reason,

        $requestId,

        $postId,

        $requesterId

    ]);

    if ($statement->rowCount() !== 1) {

        throw new DomainException(

            'Không thể từ chối do trạng thái '
            . 'yêu cầu đã thay đổi.',

            409

        );

    }

    $notificationType = 'request_rejected';

    $notificationTitle = 'Yêu cầu bị từ chối';

    $notificationMessage =

        'Yêu cầu liên quan đến đồ vật "'

        . $post['title']

        . '" đã bị từ chối. Lý do: '

        . $reason;

    $resultMessage = 'Từ chối yêu cầu thành công.';

}


// ======================================
// 19. YÊU CẦU BỔ SUNG THÔNG TIN
// ======================================

elseif ($action === 'supplement') {

    // Tích hợp với chức năng bổ sung bằng chứng
    // đã xây dựng trong Update 2.6.

    require_once __DIR__
        . '/../../includes/request-supplement.php';

    $supplementPermission = getSupplementPermission(

        $pdo,

        $requestId,

        $requesterId

    );

    // Không gửi thêm thông báo khi người dùng
    // chưa phản hồi yêu cầu bổ sung trước đó.
    if ($supplementPermission['allowed']) {

        throw new DomainException(

            'Đã có yêu cầu bổ sung bằng chứng chưa được phản hồi. '
            . 'Vui lòng chờ người yêu cầu cung cấp thông tin.',

            409

        );

    }

    // Giữ nguyên trạng thái Đang xử lý.
    $statement = $pdo->prepare(

        "UPDATE requests

         SET response_message = ?,

             updated_at = NOW()

         WHERE id = ?

         AND post_id = ?

         AND requester_id = ?

         AND status = 'processing'

         AND completed_at IS NULL"

    );

    $statement->execute([

        'Yêu cầu bổ sung: ' . $reason,

        $requestId,

        $postId,

        $requesterId

    ]);

    // Không sử dụng rowCount tại đây vì nội dung
    // bổ sung có thể giống nội dung trước đó.

    $notificationType = 'evidence_required';

    $notificationTitle = 'Cần bổ sung bằng chứng';

    $notificationMessage =

        'Người đăng đồ vật "'

        . $post['title']

        . '" yêu cầu bổ sung thông tin: '

        . $reason

        . '. Vui lòng truy cập chi tiết yêu cầu '
        . 'để bổ sung bằng chứng.';

    $resultMessage =

        'Đã gửi yêu cầu bổ sung thông tin.';

}


// ======================================
// 20. BÁO CÁO TRANH CHẤP
// ======================================

elseif ($action === 'dispute') {

    // Kiểm tra có Admin đang hoạt động để xử lý.
    $statement = $pdo->query(

        "SELECT COUNT(*)

         FROM users

         WHERE role = 'admin'

         AND status = 'active'"

    );

    if ((int) $statement->fetchColumn() === 0) {

        throw new DomainException(

            'Hiện chưa có quản trị viên hoạt động. '
            . 'Vui lòng liên hệ quản trị hệ thống.',

            409

        );

    }

    $newStatus = 'disputed';

    // Tạm dừng toàn bộ quá trình trao trả.
    $statement = $pdo->prepare(

        "UPDATE requests

         SET status = 'disputed',

             response_message = ?,

             requester_contact_consent = 0,

             owner_contact_consent = 0,

             requester_handover_confirmed = 0,

             owner_handover_confirmed = 0,

             updated_at = NOW()

         WHERE id = ?

         AND post_id = ?

         AND requester_id = ?

         AND status = ?

         AND status IN ('processing', 'confirmed')

         AND completed_at IS NULL"

    );

    $statement->execute([

        $reason,

        $requestId,

        $postId,

        $requesterId,

        $oldStatus

    ]);

    if ($statement->rowCount() !== 1) {

        throw new DomainException(

            'Không thể báo cáo tranh chấp '
            . 'do trạng thái yêu cầu đã thay đổi.',

            409

        );

    }

    $notificationType = 'request_disputed';

    $notificationTitle = 'Yêu cầu đang tranh chấp';

    $notificationMessage =

        'Yêu cầu liên quan đến đồ vật "'

        . $post['title']

        . '" đang được báo cáo tranh chấp. '
        . 'Quá trình trao trả được tạm dừng '
        . 'để quản trị viên hỗ trợ xử lý.';

    $resultMessage =

        'Đã gửi báo cáo tranh chấp đến quản trị viên.';


    // Thông báo cho tất cả Admin đang hoạt động.
    $statement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id,

            request_id

        )

        SELECT

            id,

            ?,

            ?,

            'request_disputed',

            ?,

            ?

        FROM users

        WHERE role = 'admin'

        AND status = 'active'"

    );

    $statement->execute([

        'Có yêu cầu cần giải quyết tranh chấp',

        'Bài đăng "' . $post['title']

            . '" có yêu cầu tranh chấp. Nội dung: '

            . $reason,

        $postId,

        $requestId

    ]);

    // Đảm bảo thông báo tranh chấp được tạo.
    if ($statement->rowCount() < 1) {

        throw new DomainException(

            'Không thể chuyển báo cáo đến quản trị viên.',

            409

        );

    }

}


    // ======================================
    // 21. GỬI THÔNG BÁO CHO NGƯỜI YÊU CẦU
    // ======================================

    sendNotification(

        $pdo,

        $requesterId,

        $notificationTitle,

        $notificationMessage,

        $notificationType,

        $postId,

        $requestId

    );


    // ======================================
    // 22. LƯU LỊCH SỬ XỬ LÝ
    // ======================================

    saveHistory(

        $pdo,

        $requestId,

        $userId,

        $action,

        $oldStatus,

        $newStatus,

        $reason

    );


    // ======================================
    // 23. HOÀN TẤT
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'message' => $resultMessage,

        'request_id' => $requestId,

        'status' => $newStatus

    ]);


// ==========================================
// 24. XỬ LÝ LỖI NGHIỆP VỤ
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
// 25. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(

        'REQUEST_PROCESS: ' . $error->getMessage()

    );

    fail(

        'Không thể xử lý yêu cầu. Vui lòng thử lại.',

        500

    );

}