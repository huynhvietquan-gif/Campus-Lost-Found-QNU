
<?php

// 1. Khởi tạo session
// 1. Khởi tạo cấu hình và session
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// 2. Hàm trả về JSON
function reply(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function fail(string $message, int $status): void
{
    reply([
        'success' => false,
        'message' => $message
    ], $status);
}

// 3. Kiểm tra đăng nhập
$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$userId) {
    fail('Bạn cần đăng nhập.', 401);
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    fail('Phương thức không hợp lệ.', 405);
}

try {

    // 4. Kết nối database
    require_once __DIR__ . '/../../config/config.php';
    require_once __DIR__ . '/../../config/database.php';

    // 5. Kiểm tra quyền người dùng
    $statement = $pdo->prepare(
        'SELECT role, status FROM users WHERE id = ?'
    );

    $statement->execute([$userId]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['status'] !== 'active') {
        fail('Phiên đăng nhập không hợp lệ.', 401);
    }

    if ($user['role'] !== 'user') {
        fail('Không có quyền truy cập.', 403);
    }

    // 6. Khởi tạo CSRF token
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));
    }

    // 7. Xử lý cập nhật thông báo
    if ($method === 'POST') {

        $token = $_POST['csrf_token'] ?? null;

        if (
            !is_string($token)
            || !hash_equals(
                $_SESSION['csrf_token'],
                $token
            )
        ) {
            fail('CSRF không hợp lệ.', 403);
        }

        $action = $_POST['action'] ?? '';

        // Đánh dấu tất cả đã đọc
        if ($action === 'read_all') {

            $sql = "UPDATE notifications
                    SET is_read = 1,
                        read_at = COALESCE(read_at, NOW())
                    WHERE user_id = ?
                    AND is_read = 0";

            $statement = $pdo->prepare($sql);

            $statement->execute([$userId]);

        // Đánh dấu một thông báo đã đọc
        } elseif ($action === 'read') {

            $notificationId = filter_var(
                $_POST['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (!$notificationId) {
                fail('Mã thông báo không hợp lệ.', 422);
            }

            $sql = "UPDATE notifications
                    SET is_read = 1,
                        read_at = COALESCE(read_at, NOW())
                    WHERE user_id = ?
                    AND id = ?";

            $statement = $pdo->prepare($sql);

            $statement->execute([
                $userId,
                $notificationId
            ]);

        } else {
            fail('Thao tác không hợp lệ.', 400);
        }
    }

    // 8. Thống kê thông báo
    $sql = "SELECT COUNT(*) AS total,
            COALESCE(
                SUM(
                    CASE WHEN is_read = 0
                    THEN 1 ELSE 0 END
                ), 0
            ) AS unread
            FROM notifications
            WHERE user_id = ?";

    $statement = $pdo->prepare($sql);

    $statement->execute([$userId]);

    $statistics = $statement->fetch(PDO::FETCH_ASSOC);

        // 9. Lọc và phân trang thông báo

    $filter = $_GET['filter'] ?? 'all';

    $allowedFilters = [
        'all',
        'unread',
        'new',
        'request',
        'post'
    ];

    if (
        !is_string($filter)
        || !in_array($filter, $allowedFilters, true)
    ) {
        fail('Bộ lọc không hợp lệ.', 422);
    }

    $limit = 20;

    $cursor = null;

    if (isset($_GET['before_id'])) {

        $cursor = filter_var(
            $_GET['before_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (!$cursor) {
            fail('Tham số phân trang không hợp lệ.', 422);
        }
    }

    $conditions = [
        'n.user_id = ?'
    ];

    $parameters = [
        $userId
    ];

    if ($filter === 'unread') {

        $conditions[] = 'n.is_read = 0';

    } elseif ($filter === 'new') {

        $conditions[] =
            "n.notification_type = 'new_request'";

    } elseif ($filter === 'post') {

        $conditions[] =
            "n.notification_type IN (
                'post_approved',
                'post_rejected'
            )";

    } elseif ($filter === 'request') {

        $conditions[] =
            "n.notification_type IN (
                'request_confirmed',
                'request_rejected',
                'request_cancelled',
                'request_disputed',
                'evidence_required',
                'handover_completed'
            )";
    }

    if ($cursor !== null) {

        $conditions[] = 'n.id < ?';

        $parameters[] = $cursor;
    }

    $where = implode(' AND ', $conditions);

    $sql = "
        SELECT
            n.id,
            n.title,
            n.message,
            n.notification_type,
            n.created_at,
            n.is_read,
            n.post_id,
            n.request_id,

            r.id AS related_request_id,
            r.requester_id,
            r.post_id AS request_post_id,

            p.id AS related_post_id,
            p.user_id AS post_owner_id,
            p.status AS post_status,
            p.is_hidden,
            p.deleted_at

        FROM notifications n

        LEFT JOIN requests r
            ON r.id = n.request_id

        LEFT JOIN posts p
            ON p.id = COALESCE(
                r.post_id,
                n.post_id
            )

        WHERE $where

        ORDER BY n.id DESC

        LIMIT 21
    ";

    $statement = $pdo->prepare($sql);

    $statement->execute($parameters);

    $rows = $statement->fetchAll(
        PDO::FETCH_ASSOC
    );

    $hasMore = count($rows) > $limit;

    if ($hasMore) {
        array_pop($rows);
    }

    $items = [];

    foreach ($rows as $row) {

        // Xác định nội dung liên quan

        $target = null;

        $postId = (int) (
            $row['related_post_id'] ?? 0
        );

        $requestId = (int) (
            $row['related_request_id'] ?? 0
        );

        $ownerId = (int) (
            $row['post_owner_id'] ?? 0
        );

        $requesterId = (int) (
            $row['requester_id'] ?? 0
        );

        if (
            $requestId > 0
            && $requesterId === $userId
        ) {

            $target = [
                'page' => 'request-detail',
                'id' => $requestId
            ];

        } elseif (
            $requestId > 0
            && $postId > 0
            && $ownerId === $userId
            && $row['deleted_at'] === null
        ) {

            $target = [
                'page' => 'request-process',
                'id' => $postId,
                'request_id' => $requestId
            ];

        } elseif (
            $postId > 0
            && $ownerId === $userId
            && $row['deleted_at'] === null
        ) {

            $target = [
                'page' => 'my-posts'
            ];

        } elseif (
            $postId > 0
            && $row['deleted_at'] === null
            && (int) $row['is_hidden'] === 0
            && in_array(
                $row['post_status'],
                [
                    'searching',
                    'finding_owner',
                    'returned'
                ],
                true
            )
        ) {

            $target = [
                'page' => 'detail',
                'id' => $postId
            ];
        }

        $items[] = [

            'id' => (int) $row['id'],

            'title' => $row['title'],

            'message' => $row['message'],

            'type' => $row['notification_type'],

            'created_at' => $row['created_at'],

            'is_read' => (bool) $row['is_read'],

            'target' => $target
        ];
    }

    $nextCursor = null;

    if ($hasMore && !empty($items)) {

        $nextCursor =
            $items[count($items) - 1]['id'];
    }

    // 10. Trả dữ liệu

    reply([

        'success' => true,

        'csrf_token' => $_SESSION['csrf_token'],

        'total' => (int) $statistics['total'],

        'unread' => (int) $statistics['unread'],

        'items' => $items,

        'pagination' => [

            'limit' => $limit,

            'has_more' => $hasMore,

            'next_cursor' => $nextCursor

        ]

    ]);

} catch (Throwable $error) {

    error_log(
        'NOTIFICATIONS: ' . $error->getMessage()
    );

    fail(
        'Không thể tải thông báo. Vui lòng thử lại.',
        500
    );
}
