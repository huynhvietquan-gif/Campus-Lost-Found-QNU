
<?php

// 1. Khởi tạo session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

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

    // 9. Lấy danh sách thông báo
    $sql = "SELECT *
            FROM notifications
            WHERE user_id = ?
            ORDER BY created_at DESC, id DESC";

    $statement = $pdo->prepare($sql);

    $statement->execute([$userId]);

    $items = [];

    while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {

        $items[] = [
            'id' => (int) $row['id'],

            'title' =>
                $row['title'] ?? 'Thông báo',

            'message' =>
                $row['message'] ?? $row['content'] ?? '',

            'type' =>
                $row['notification_type'] ?? $row['type'] ?? '',

            'created_at' => $row['created_at'],

            'is_read' => (bool) $row['is_read']
        ];
    }

    // 10. Trả dữ liệu
    reply([
        'success' => true,

        'csrf_token' => $_SESSION['csrf_token'],

        'total' => (int) $statistics['total'],

        'unread' => (int) $statistics['unread'],

        'items' => $items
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
