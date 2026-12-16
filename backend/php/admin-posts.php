<?php

require_once __DIR__ . '/../../includes/admin-auth.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 1. HÀM LẤY DỮ LIỆU CHUỖI
// ==========================================

function apText(array $source, string $key): string
{
    $value = $source[$key] ?? '';

    if (
        !is_string($value) ||
        !mb_check_encoding($value, 'UTF-8')
    ) {
        adminFail('Dữ liệu không hợp lệ.');
    }

    return trim($value);
}

// ==========================================
// 2. KIỂM TRA NGÀY
// ==========================================

function apValidDate(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);

    return $date && $date->format('Y-m-d') === $value;
}

// ==========================================
// 3. XÂY DỰNG ĐIỀU KIỆN TÌM KIẾM
// ==========================================

function apFilters(): array
{
    $where = ['p.deleted_at IS NULL'];

    $params = [];

    $keyword = apText($_GET, 'keyword');

    $type = apText($_GET, 'post_type');

    $category = apText($_GET, 'category_id');

    $status = apText($_GET, 'status');

    $from = apText($_GET, 'from_date');

    $to = apText($_GET, 'to_date');

    if (mb_strlen($keyword) > 200) {
        adminFail('Từ khóa quá dài.');
    }

    if ($keyword !== '') {

        $where[] = "(
            p.title LIKE ?
            OR u.full_name LIKE ?
            OR u.student_code LIKE ?
            OR CONCAT('TD-', LPAD(p.id, 3, '0')) LIKE ?
            OR CAST(p.id AS CHAR) = ?
        )";

        $search = '%' . $keyword . '%';

        array_push(
            $params,
            $search,
            $search,
            $search,
            $search,
            $keyword
        );

    }

    if ($type !== '' && $type !== 'all') {

        if (!in_array($type, ['lost', 'found'], true)) {
            adminFail('Loại tin không hợp lệ.');
        }

        $where[] = 'p.post_type = ?';

        $params[] = $type;

    }

    if ($category !== '' && $category !== 'all') {

        if (!ctype_digit($category) || (int)$category < 1) {
            adminFail('Danh mục không hợp lệ.');
        }

        $where[] = 'p.category_id = ?';

        $params[] = (int)$category;

    }

    if ($status === 'approved') {

        $where[] = "p.status IN (
            'searching',
            'finding_owner'
        )";

    } elseif ($status !== '' && $status !== 'all') {

        $allowed = [
            'pending',
            'searching',
            'finding_owner',
            'returned',
            'rejected'
        ];

        if (!in_array($status, $allowed, true)) {
            adminFail('Trạng thái không hợp lệ.');
        }

        $where[] = 'p.status = ?';

        $params[] = $status;

    }

    if ($from !== '') {

        if (!apValidDate($from)) {
            adminFail('Ngày bắt đầu không hợp lệ.');
        }

        $where[] = 'p.created_at >= ?';

        $params[] = $from . ' 00:00:00';

    }

    if ($to !== '') {

        if (!apValidDate($to)) {
            adminFail('Ngày kết thúc không hợp lệ.');
        }

        $where[] = 'p.created_at <= ?';

        $params[] = $to . ' 23:59:59';

    }

    if ($from !== '' && $to !== '' && $from > $to) {

        adminFail(
            'Ngày bắt đầu không được lớn hơn ngày kết thúc.'
        );

    }

    return [
        implode(' AND ', $where),
        $params
    ];
}

// ==========================================
// 4. TẠO PHIÊN BẢN BÀI ĐĂNG
// Tránh ghi đè khi bài đăng vừa được thay đổi
// ==========================================

function apVersion(array $post): string
{
    $fields = [
        'id',
        'title',
        'category_id',
        'location',
        'event_time',
        'description',
        'post_type',
        'status',
        'is_hidden',
        'deleted_at',
        'rejection_reason',
        'approved_at',
        'approved_by',
        'updated_at'
    ];

    $data = [];

    foreach ($fields as $field) {

        $data[$field] = $post[$field] ?? null;

    }

    return hash('sha256', serialize($data));
}

// ==========================================
// 5. GỬI THÔNG BÁO CHO NGƯỜI ĐĂNG
// ==========================================

function apNotify(
    PDO $pdo,
    int $userId,
    int $postId,
    string $title,
    string $message,
    string $type
): void
{
    $statement = $pdo->prepare(
        "INSERT INTO notifications (
            user_id,
            title,
            message,
            notification_type,
            post_id
        ) VALUES (?, ?, ?, ?, ?)"
    );

    $statement->execute([
        $userId,
        $title,
        $message,
        $type,
        $postId
    ]);
}

// ==========================================
// 6. LƯU NHẬT KÝ QUẢN TRỊ
// ==========================================

function apLog(
    PDO $pdo,
    int $adminId,
    int $postId,
    string $action,
    string $description
): void
{
    $statement = $pdo->prepare(
        "INSERT INTO admin_logs (
            admin_id,
            action,
            target_type,
            target_id,
            description
        ) VALUES (?, ?, 'post', ?, ?)"
    );

    $statement->execute([
        $adminId,
        $action,
        $postId,
        $description
    ]);
}

// ==========================================
// 7. NGĂN CÔNG THỨC ĐỘC HẠI TRONG CSV
// ==========================================

function apCsvValue($value): string
{
    $value = (string)$value;

    if (preg_match('/^[\s]*[=+\-@]/u', $value)) {

        return "'" . $value;

    }

    return $value;
}

// ==========================================
// 8. XỬ LÝ YÊU CẦU
// ==========================================

try {

    $admin = requireAdmin($pdo);

    $csrfToken = $_SESSION['csrf_token'];

    $method = $_SERVER['REQUEST_METHOD'];

    // ======================================
    // 9. PHƯƠNG THỨC GET
    // ======================================

    if ($method === 'GET') {

        session_write_close();

        $action = apText($_GET, 'action');

        // ----------------------------------
        // 9.1. DANH SÁCH TIN ĐĂNG
        // ----------------------------------

        if ($action === 'list') {

            [$where, $params] = apFilters();

            $perPage = 6;

            $page = max(
                1,
                (int)apText($_GET, 'page')
            );

            $statement = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 WHERE $where"
            );

            $statement->execute($params);

            $total = (int)$statement->fetchColumn();

            $totalPages = max(
                1,
                (int)ceil($total / $perPage)
            );

            $page = min($page, $totalPages);

            $offset = ($page - 1) * $perPage;

            $statement = $pdo->prepare(
                "SELECT
                    p.id,
                    p.title,
                    p.location,
                    p.post_type,
                    p.status,
                    p.is_hidden,
                    p.created_at,
                    u.full_name,
                    u.student_code,
                    (
                        SELECT pi.image_path
                        FROM post_images pi
                        WHERE pi.post_id = p.id
                        ORDER BY pi.sort_order, pi.id
                        LIMIT 1
                    ) AS image_path
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 WHERE $where
                 ORDER BY p.created_at DESC, p.id DESC
                 LIMIT $perPage OFFSET $offset"
            );

            $statement->execute($params);

            $posts = $statement->fetchAll(PDO::FETCH_ASSOC);

            // Thống kê toàn bộ tin chưa bị xóa

            $statistics = $pdo->query(
                "SELECT
                    COUNT(*) AS total,
                    COALESCE(SUM(status = 'pending'), 0)
                        AS pending,
                    COALESCE(SUM(status IN (
                        'searching', 'finding_owner'
                    )), 0) AS approved,
                    COALESCE(SUM(status = 'returned'), 0)
                        AS returned,
                    COALESCE(SUM(status = 'rejected'), 0)
                        AS rejected
                 FROM posts
                 WHERE deleted_at IS NULL"
            )->fetch(PDO::FETCH_ASSOC);

            foreach ($statistics as $key => $value) {

                $statistics[$key] = (int)$value;

            }

            $categories = $pdo->query(
                "SELECT id, name, status
                 FROM categories
                 ORDER BY name ASC"
            )->fetchAll(PDO::FETCH_ASSOC);

            adminRespond([
                'success' => true,
                'csrf_token' => $csrfToken,
                'posts' => $posts,
                'statistics' => $statistics,
                'categories' => $categories,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage
            ]);

        }

        // ----------------------------------
        // 9.2. CHI TIẾT BÀI ĐĂNG
        // ----------------------------------

        if ($action === 'detail') {

            $id = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );

            if (!$id) {
                adminFail('Mã tin không hợp lệ.');
            }

            $statement = $pdo->prepare(
                "SELECT
                    p.*,
                    u.full_name,
                    u.student_code,
                    c.name AS category_name
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 JOIN categories c ON c.id = p.category_id
                 WHERE p.id = ?
                 AND p.deleted_at IS NULL"
            );

            $statement->execute([$id]);

            $post = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$post) {
                adminFail('Không tìm thấy bài đăng.', 404);
            }

            $post['version'] = apVersion($post);

            $statement = $pdo->prepare(
                "SELECT id, image_path
                 FROM post_images
                 WHERE post_id = ?
                 ORDER BY sort_order, id"
            );

            $statement->execute([$id]);

            adminRespond([
                'success' => true,
                'csrf_token' => $csrfToken,
                'post' => $post,
                'images' => $statement->fetchAll(
                    PDO::FETCH_ASSOC
                )
            ]);

        }

        // ----------------------------------
        // 9.3. XUẤT DANH SÁCH CSV
        // ----------------------------------

        if ($action === 'export') {

            [$where, $params] = apFilters();

            $statement = $pdo->prepare(
                "SELECT
                    p.id,
                    p.title,
                    p.post_type,
                    c.name AS category_name,
                    u.full_name,
                    u.student_code,
                    p.location,
                    p.created_at,
                    p.status,
                    p.is_hidden
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 JOIN categories c ON c.id = p.category_id
                 WHERE $where
                 ORDER BY p.created_at DESC"
            );

            $statement->execute($params);

            header('Content-Type: text/csv; charset=UTF-8');

            header(
                'Content-Disposition: attachment; filename="tin-dang-'
                . date('Y-m-d') . '.csv"'
            );

            header('Cache-Control: no-store');

            header('X-Content-Type-Options: nosniff');

            $output = fopen('php://output', 'w');

            // BOM để Excel đọc đúng tiếng Việt

            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'Mã tin',
                'Tên đồ vật',
                'Loại tin',
                'Danh mục',
                'Người đăng',
                'MSSV',
                'Địa điểm',
                'Ngày đăng',
                'Trạng thái',
                'Hiển thị'
            ]);

            $labels = [
                'pending' => 'Chờ duyệt',
                'searching' => 'Đang tìm kiếm',
                'finding_owner' => 'Đang tìm chủ',
                'returned' => 'Đã trả lại',
                'rejected' => 'Bị từ chối'
            ];

            while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {

                $values = [

                    'TD-' . str_pad(
                        (string)$row['id'],
                        3,
                        '0',
                        STR_PAD_LEFT
                    ),

                    $row['title'],

                    $row['post_type'] === 'lost'
                        ? 'Mất đồ'
                        : 'Nhặt được',

                    $row['category_name'],

                    $row['full_name'],

                    $row['student_code'],

                    $row['location'],

                    $row['created_at'],

                    $labels[$row['status']],

                    $row['is_hidden']
                        ? 'Đang ẩn'
                        : 'Không bị ẩn'

                ];

                fputcsv(
                    $output,
                    array_map('apCsvValue', $values)
                );

            }

            fclose($output);

            exit;

        }

        adminFail('Chức năng không hợp lệ.');

    }

    // ======================================
    // 10. PHƯƠNG THỨC POST
    // ======================================

    if ($method !== 'POST') {

        header('Allow: GET, POST');

        adminFail('Phương thức không hợp lệ.', 405);

    }

    requireAdminCsrf();

    session_write_close();

    $action = apText($_POST, 'action');

    $reason = apText($_POST, 'reason');

    $version = apText($_POST, 'version');

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $allowedActions = [
        'approve',
        'reject',
        'request_update',
        'hide',
        'show',
        'delete',
        'edit'
    ];

    if (!$id || !in_array($action, $allowedActions, true)) {

        adminFail('Thao tác không hợp lệ.');

    }

    if ($reason === '' || mb_strlen($reason) > 1000) {

        adminFail('Lý do phải từ 1 đến 1000 ký tự.');

    }

    // ======================================
    // 11. KHÓA BÀI ĐĂNG TRONG TRANSACTION
    // ======================================

    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        "SELECT *
         FROM posts
         WHERE id = ?
         AND deleted_at IS NULL
         FOR UPDATE"
    );

    $statement->execute([$id]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        $pdo->rollBack();

        adminFail('Không tìm thấy bài đăng.', 404);

    }

    if (!hash_equals(apVersion($post), $version)) {

        $pdo->rollBack();

        adminFail(
            'Bài đăng vừa được thay đổi. Vui lòng mở lại chi tiết.',
            409
        );

    }

    // Kiểm tra các yêu cầu chưa hoàn tất

    $statement = $pdo->prepare(
        "SELECT id
         FROM requests
         WHERE post_id = ?
         AND status IN (
            'processing',
            'confirmed',
            'disputed'
         )
         FOR UPDATE"
    );

    $statement->execute([$id]);

    $hasActiveRequests = (bool)$statement->fetchColumn();

    if (
        $hasActiveRequests &&
        in_array(
            $action,
            ['edit', 'hide', 'delete', 'request_update', 'reject'],
            true
        )
    ) {

        $pdo->rollBack();

        adminFail(
            'Bài đăng đang có yêu cầu chưa giải quyết. '
            . 'Vui lòng xử lý tại mục Giám sát yêu cầu nhận đồ trước.',
            409
        );

    }

    $notificationType = 'system';

    $notificationTitle = 'Cập nhật bài đăng';

    $message = '';

    $oldStatus = $post['status'];

    $newStatus = $oldStatus;

    // ======================================
    // 12. DUYỆT BÀI ĐĂNG
    // ======================================

    if ($action === 'approve') {

    if ($post['status'] !== 'pending') {

        $pdo->rollBack();

        adminFail('Chỉ được duyệt tin đang chờ duyệt.');

    }

    // Kiểm tra loại tin

    if (!in_array(
        $post['post_type'],
        ['lost', 'found'],
        true
    )) {

        $pdo->rollBack();

        adminFail('Loại bài đăng không hợp lệ.');

    }

    // Kiểm tra trạng thái tài khoản người đăng

    $statement = $pdo->prepare(
        "SELECT status
         FROM users
         WHERE id = ?
         FOR UPDATE"
    );

    $statement->execute([$post['user_id']]);

    $ownerStatus = $statement->fetchColumn();

    if ($ownerStatus !== 'active') {

        $pdo->rollBack();

        adminFail(
            'Không thể duyệt tin vì tài khoản người đăng '
            . 'không còn hoạt động.',
            409
        );

    }

    // Kiểm tra trạng thái danh mục

    $statement = $pdo->prepare(
        "SELECT status
         FROM categories
         WHERE id = ?
         FOR UPDATE"
    );

    $statement->execute([$post['category_id']]);

    $categoryStatus = $statement->fetchColumn();

    if ($categoryStatus !== 'active') {

        $pdo->rollBack();

        adminFail(
            'Không thể duyệt tin vì danh mục '
            . 'không còn hoạt động.',
            409
        );

    }

    $newStatus = $post['post_type'] === 'lost'
        ? 'searching'
        : 'finding_owner';

        $statement = $pdo->prepare(
    "UPDATE posts
     SET status = 'rejected',
         rejection_reason = ?,
         approved_by = NULL,
         approved_at = NULL,
         is_hidden = 0
     WHERE id = ?"
);

        $statement->execute([
            $newStatus,
            $admin['id'],
            $id
        ]);

        $notificationType = 'post_approved';

        $notificationTitle = 'Bài đăng đã được duyệt';

        $message = 'Bài đăng "' . $post['title']
            . '" đã được quản trị viên phê duyệt.';

    }

    // ======================================
    // 13. TỪ CHỐI BÀI ĐĂNG
    // ======================================

    elseif ($action === 'reject') {

        if ($post['status'] !== 'pending') {

            $pdo->rollBack();

            adminFail('Chỉ được từ chối tin đang chờ duyệt.');

        }

        $newStatus = 'rejected';

        $statement = $pdo->prepare(
            "UPDATE posts
             SET status = 'rejected',
                 rejection_reason = ?,
                 approved_by = NULL,
                 approved_at = NULL
             WHERE id = ?"
        );

        $statement->execute([$reason, $id]);

        $notificationType = 'post_rejected';

        $notificationTitle = 'Bài đăng bị từ chối';

        $message = 'Bài đăng "' . $post['title']
            . '" bị từ chối. Lý do: ' . $reason;

    }

    // ======================================
    // 14. YÊU CẦU CẬP NHẬT
    // ======================================

    elseif ($action === 'request_update') {

        if ($post['status'] === 'returned') {

            $pdo->rollBack();

            adminFail('Tin đã trả lại không thể yêu cầu cập nhật.');

        }

        // Chuyển về Bị từ chối để người đăng
        // chỉnh sửa và gửi duyệt lại.

        $newStatus = 'rejected';

        $statement = $pdo->prepare(
            "UPDATE posts
             SET status = 'rejected',
                 rejection_reason = ?,
                 approved_by = NULL,
                 approved_at = NULL
             WHERE id = ?"
        );

        $statement->execute([$reason, $id]);

        $notificationTitle = 'Yêu cầu cập nhật bài đăng';

        $message = 'Vui lòng cập nhật bài đăng "'
            . $post['title']
            . '" và gửi duyệt lại. Nội dung cần sửa: '
            . $reason;

    }

    // ======================================
    // 15. ẨN HOẶC HIỆN LẠI TIN
    // ======================================

    elseif ($action === 'hide' || $action === 'show') {

    $hidden = $action === 'hide' ? 1 : 0;

    if ((int)$post['is_hidden'] === $hidden) {

        $pdo->rollBack();

        adminFail(
            $hidden === 1
                ? 'Bài đăng đã được ẩn trước đó.'
                : 'Bài đăng hiện không bị ẩn.',
            409
        );

    }

    $statement = $pdo->prepare(
        "UPDATE posts
         SET is_hidden = ?
         WHERE id = ?"
    );

        $statement->execute([$hidden, $id]);

        $notificationTitle = $hidden
            ? 'Bài đăng đã bị ẩn'
            : 'Bài đăng đã được bỏ ẩn';

        $message = $notificationTitle
            . ': "' . $post['title']
            . '". Lý do: ' . $reason;

    }

    // ======================================
    // 16. XÓA MỀM BÀI ĐĂNG
    // ======================================

    elseif ($action === 'delete') {

        $statement = $pdo->prepare(
            "UPDATE posts
             SET deleted_at = NOW(),
                 is_hidden = 1
             WHERE id = ?"
        );

        $statement->execute([$id]);

        $notificationTitle = 'Bài đăng đã bị xóa';

        $message = 'Bài đăng "' . $post['title']
            . '" đã bị xóa bởi quản trị viên. Lý do: '
            . $reason;

    }

    // ======================================
    // 17. CHỈNH SỬA NỘI DUNG
    // ======================================

    elseif ($action === 'edit') {

        if ($post['status'] === 'returned') {

            $pdo->rollBack();

            adminFail('Không chỉnh sửa tin đã trả lại.');

        }

        $title = apText($_POST, 'title');

        $location = apText($_POST, 'location');

        $description = apText($_POST, 'description');

        $eventTime = apText($_POST, 'event_time');

        $categoryId = filter_var(
            $_POST['category_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if (
            $title === '' ||
            mb_strlen($title) > 200 ||
            $location === '' ||
            mb_strlen($location) > 255 ||
            $description === '' ||
            mb_strlen($description) > 3000 ||
            !$categoryId
        ) {

            $pdo->rollBack();

            adminFail('Nội dung chỉnh sửa không hợp lệ.');

        }

        $date = DateTime::createFromFormat(
            '!Y-m-d\TH:i',
            $eventTime
        );

        if (
            !$date ||
            $date->format('Y-m-d\TH:i') !== $eventTime ||
            $date->getTimestamp() > time()
        ) {

            $pdo->rollBack();

            adminFail('Thời gian đồ vật không hợp lệ.');

        }

        $statement = $pdo->prepare(
    "SELECT id
     FROM categories
     WHERE id = ?
     AND (status = 'active' OR id = ?)
     FOR UPDATE"
);

        $statement->execute([
            $categoryId,
            $post['category_id']
        ]);

        if (!$statement->fetchColumn()) {

            $pdo->rollBack();

            adminFail('Danh mục không hợp lệ.');

        }

        // Giữ nguyên loại tin và trạng thái hiện tại.

        $statement = $pdo->prepare(
            "UPDATE posts
             SET title = ?,
                 category_id = ?,
                 location = ?,
                 event_time = ?,
                 description = ?
             WHERE id = ?"
        );

        $statement->execute([
            $title,
            $categoryId,
            $location,
            $date->format('Y-m-d H:i:s'),
            $description,
            $id
        ]);

        $notificationTitle = 'Bài đăng đã được chỉnh sửa';

        $message = 'Quản trị viên đã chỉnh sửa bài đăng "'
            . $post['title']
            . '". Lý do: ' . $reason;

    }

    // ======================================
    // 18. THÔNG BÁO VÀ LƯU NHẬT KÝ
    // ======================================

    apNotify(
        $pdo,
        (int)$post['user_id'],
        (int)$id,
        $notificationTitle,
        $message,
        $notificationType
    );

    apLog(
        $pdo,
        (int)$admin['id'],
        (int)$id,
        $action,
        json_encode([
            'reason' => $reason,
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'before' => $post
        ], JSON_UNESCAPED_UNICODE)
    );

    $pdo->commit();

    adminRespond([
        'success' => true,
        'message' => 'Thực hiện thao tác thành công.'
    ]);

} catch (Throwable $error) {

    if (isset($pdo) && $pdo->inTransaction()) {

        $pdo->rollBack();

    }

    error_log(
        'ADMIN_POSTS: ' . $error->getMessage()
    );

    adminFail(
        'Không thể xử lý dữ liệu. Vui lòng thử lại.',
        500
    );

}