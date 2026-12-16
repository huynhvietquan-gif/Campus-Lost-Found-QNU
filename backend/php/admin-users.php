<?php

require_once __DIR__ . '/../../includes/admin-auth.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 1. KIỂM TRA DỮ LIỆU ĐẦU VÀO
// ==========================================

function auText(array $source, string $key): string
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
// 2. XÂY DỰNG BỘ LỌC TÀI KHOẢN
// ==========================================

function auFilters(): array
{
    $where = ['1 = 1'];

    $params = [];

    $keyword = auText($_GET, 'keyword');

    $role = auText($_GET, 'role');

    $status = auText($_GET, 'status');

    // Tìm kiếm theo họ tên, MSSV hoặc email

    if (mb_strlen($keyword) > 200) {

        adminFail('Từ khóa tìm kiếm quá dài.');

    }

    if ($keyword !== '') {

        $where[] = "(
            u.full_name LIKE ?
            OR u.student_code LIKE ?
            OR u.email LIKE ?
        )";

        $search = '%' . $keyword . '%';

        array_push(
            $params,
            $search,
            $search,
            $search
        );

    }

    // Lọc theo vai trò

    if ($role !== '' && $role !== 'all') {

        if (!in_array($role, ['user', 'admin'], true)) {

            adminFail('Vai trò không hợp lệ.');

        }

        $where[] = 'u.role = ?';

        $params[] = $role;

    }

    // Lọc theo trạng thái

    if ($status === '' || $status === 'all') {

        // Mặc định không hiển thị tài khoản đã xóa

        $where[] = "u.status <> 'deleted'";

    } else {

        $allowedStatuses = [
            'active',
            'locked',
            'deleted'
        ];

        if (!in_array(
            $status,
            $allowedStatuses,
            true
        )) {

            adminFail('Trạng thái không hợp lệ.');

        }

        $where[] = 'u.status = ?';

        $params[] = $status;

    }

    return [
        implode(' AND ', $where),
        $params
    ];
}

// ==========================================
// 3. LƯU NHẬT KÝ QUẢN TRỊ
// ==========================================

function auLog(
    PDO $pdo,
    int $adminId,
    int $userId,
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
        ) VALUES (?, ?, 'user', ?, ?)"
    );

    $statement->execute([
        $adminId,
        $action,
        $userId,
        $description
    ]);
}

// ==========================================
// 4. THU HỒI TOKEN ĐĂNG NHẬP
// ==========================================

function auRevokeTokens(PDO $pdo, int $userId): void
{
    // Xóa token ghi nhớ đăng nhập

    $statement = $pdo->prepare(
        "DELETE FROM remember_tokens
         WHERE user_id = ?"
    );

    $statement->execute([$userId]);

    // Vô hiệu hóa liên kết đặt lại mật khẩu

    $statement = $pdo->prepare(
        "UPDATE password_resets
         SET used_at = NOW()
         WHERE user_id = ?
         AND used_at IS NULL"
    );

    $statement->execute([$userId]);
}

// ==========================================
// 5. KIỂM TRA YÊU CẦU NHẬN ĐỒ CHƯA HOÀN TẤT
// ==========================================

function auHasActiveRequests(
    PDO $pdo,
    int $userId
): bool
{
    $statement = $pdo->prepare(
        "SELECT r.id
         FROM requests r
         JOIN posts p ON p.id = r.post_id
         WHERE (
            r.requester_id = ?
            OR p.user_id = ?
         )
         AND r.status IN (
            'processing',
            'confirmed',
            'disputed'
         )
         LIMIT 1"
    );

    $statement->execute([
        $userId,
        $userId
    ]);

    return (bool)$statement->fetchColumn();
}

// ==========================================
// 6. BẢO VỆ DỮ LIỆU KHI XUẤT CSV
// ==========================================

function auCsvValue($value): string
{
    $value = (string)$value;

    if (preg_match('/^[\s]*[=+\-@]/u', $value)) {

        return "'" . $value;

    }

    return $value;
}

// ==========================================
// 7. XỬ LÝ YÊU CẦU
// ==========================================

try {

    // Kiểm tra phiên đăng nhập và quyền Admin

    $admin = requireAdmin($pdo);

    $csrfToken = $_SESSION['csrf_token'];

    $method = $_SERVER['REQUEST_METHOD'];

    // ======================================
    // 8. PHƯƠNG THỨC GET
    // ======================================

    if ($method === 'GET') {

        session_write_close();

        $action = auText($_GET, 'action');

        // ----------------------------------
        // 8.1. DANH SÁCH TÀI KHOẢN
        // ----------------------------------

        if ($action === 'list') {

            [$where, $params] = auFilters();

            $perPage = 6;

            $page = max(
                1,
                (int)auText($_GET, 'page')
            );

            // Đếm số tài khoản theo bộ lọc

            $statement = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM users u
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

            // Không lấy mật khẩu hoặc token

            $statement = $pdo->prepare(
                "SELECT
                    u.id,
                    u.full_name,
                    u.student_code,
                    u.email,
                    u.phone,
                    u.avatar,
                    u.role,
                    u.status,
                    u.created_at
                 FROM users u
                 WHERE $where
                 ORDER BY u.created_at DESC, u.id DESC
                 LIMIT $perPage OFFSET $offset"
            );

            $statement->execute($params);

            $users = $statement->fetchAll(
                PDO::FETCH_ASSOC
            );

            foreach ($users as &$user) {

                $user['id'] = (int)$user['id'];

                $user['is_current_admin'] =
                    $user['id'] === (int)$admin['id'];

            }

            unset($user);

            // Thống kê toàn bộ tài khoản chưa bị xóa

            $statistics = $pdo->query(
                "SELECT
                    COUNT(*) AS total,
                    COALESCE(
                        SUM(status = 'active'), 0
                    ) AS active,
                    COALESCE(
                        SUM(status = 'locked'), 0
                    ) AS locked
                 FROM users
                 WHERE status <> 'deleted'"
            )->fetch(PDO::FETCH_ASSOC);

            foreach ($statistics as $key => $value) {

                $statistics[$key] = (int)$value;

            }

            adminRespond([
                'success' => true,
                'csrf_token' => $csrfToken,
                'users' => $users,
                'statistics' => $statistics,
                'total' => $total,
                'page' => $page,
                'per_page' => $perPage
            ]);

        }

        // ----------------------------------
        // 8.2. XEM CHI TIẾT TÀI KHOẢN
        // ----------------------------------

        if ($action === 'detail') {

            $id = filter_var(
                $_GET['id'] ?? null,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1
                    ]
                ]
            );

            if (!$id) {

                adminFail('Mã tài khoản không hợp lệ.');

            }

            $statement = $pdo->prepare(
                "SELECT
                    id,
                    full_name,
                    student_code,
                    email,
                    phone,
                    avatar,
                    role,
                    status,
                    last_login,
                    created_at,
                    updated_at
                 FROM users
                 WHERE id = ?"
            );

            $statement->execute([$id]);

            $user = $statement->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$user) {

                adminFail(
                    'Không tìm thấy tài khoản.',
                    404
                );

            }

            // Đếm số bài đăng của người dùng

            $statement = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM posts
                 WHERE user_id = ?
                 AND deleted_at IS NULL"
            );

            $statement->execute([$id]);

            $totalPosts = (int)$statement->fetchColumn();

            // Đếm số yêu cầu đã gửi

            $statement = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM requests
                 WHERE requester_id = ?"
            );

            $statement->execute([$id]);

            $totalRequests =
                (int)$statement->fetchColumn();

            adminRespond([
                'success' => true,
                'csrf_token' => $csrfToken,
                'user' => $user,
                'statistics' => [
                    'posts' => $totalPosts,
                    'requests' => $totalRequests
                ]
            ]);

        }

        // ----------------------------------
        // 8.3. XUẤT DANH SÁCH CSV
        // ----------------------------------

        if ($action === 'export') {

            [$where, $params] = auFilters();

            $statement = $pdo->prepare(
                "SELECT
                    u.full_name,
                    u.student_code,
                    u.email,
                    u.phone,
                    u.role,
                    u.status,
                    u.created_at
                 FROM users u
                 WHERE $where
                 ORDER BY u.created_at DESC, u.id DESC"
            );

            $statement->execute($params);

            header(
                'Content-Type: text/csv; charset=UTF-8'
            );

            header(
                'Content-Disposition: attachment; '
                . 'filename="danh-sach-tai-khoan-'
                . date('Y-m-d')
                . '.csv"'
            );

            header('Cache-Control: no-store');

            header('X-Content-Type-Options: nosniff');

            $output = fopen('php://output', 'w');

            // BOM giúp Excel đọc tiếng Việt

            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'STT',
                'Họ và tên',
                'MSSV',
                'Email',
                'Số điện thoại',
                'Vai trò',
                'Trạng thái',
                'Ngày đăng ký'
            ]);

            $labels = [
                'active' => 'Hoạt động',
                'locked' => 'Bị khóa',
                'deleted' => 'Đã xóa'
            ];

            $index = 1;

            while (
                $user = $statement->fetch(PDO::FETCH_ASSOC)
            ) {

                $values = [
                    $index++,
                    $user['full_name'],
                    $user['student_code'],
                    $user['email'],
                    $user['phone'],
                    $user['role'] === 'admin'
                        ? 'Admin'
                        : 'User',
                    $labels[$user['status']],
                    $user['created_at']
                ];

                fputcsv(
                    $output,
                    array_map('auCsvValue', $values)
                );

            }

            fclose($output);

            exit;

        }

        adminFail('Chức năng không hợp lệ.');

    }

    // ======================================
    // 9. PHƯƠNG THỨC POST
    // ======================================

    if ($method !== 'POST') {

        header('Allow: GET, POST');

        adminFail(
            'Phương thức không hợp lệ.',
            405
        );

    }

    requireAdminCsrf();

    session_write_close();

    $action = auText($_POST, 'action');

    $reason = auText($_POST, 'reason');

    $expectedStatus = auText(
        $_POST,
        'expected_status'
    );

    $id = filter_var(
        $_POST['id'] ?? null,
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1
            ]
        ]
    );

    if (
    !$id ||
    !in_array(
        $action,
        ['lock', 'unlock', 'delete'],
        true
    )
) {

    adminFail('Thao tác không hợp lệ.');

}

if (!in_array(
    $expectedStatus,
    ['active', 'locked', 'deleted'],
    true
)) {

    adminFail('Trạng thái tài khoản không hợp lệ.');

}

    if ($reason === '' || mb_strlen($reason) > 1000) {

        adminFail(
            'Lý do phải từ 1 đến 1000 ký tự.'
        );

    }

    // ======================================
    // 10. KIỂM TRA TÀI KHOẢN
    // ======================================

    $pdo->beginTransaction();

    $statement = $pdo->prepare(
        "SELECT
            id,
            full_name,
            role,
            status
         FROM users
         WHERE id = ?
         FOR UPDATE"
    );

    $statement->execute([$id]);

    $user = $statement->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$user) {

        $pdo->rollBack();

        adminFail(
            'Không tìm thấy tài khoản.',
            404
        );

    }

    // Không được khóa hoặc xóa tài khoản Admin

    if (
        $user['role'] === 'admin' ||
        (int)$user['id'] === (int)$admin['id']
    ) {

        $pdo->rollBack();

        adminFail(
            'Không được thay đổi trạng thái tài khoản Admin.',
            403
        );

    }

    // Kiểm tra trạng thái hiện tại

    if ($user['status'] !== $expectedStatus) {

        $pdo->rollBack();

        adminFail(
            'Trạng thái tài khoản vừa thay đổi. '
            . 'Vui lòng mở lại thông tin chi tiết.',
            409
        );

    }

    if ($user['status'] === 'deleted') {

        $pdo->rollBack();

        adminFail(
            'Tài khoản này đã bị xóa.',
            409
        );

    }

    $oldStatus = $user['status'];

    $newStatus = $oldStatus;

    $message = '';

    // ======================================
    // 11. KHÓA TÀI KHOẢN
    // ======================================

    if ($action === 'lock') {

        if ($oldStatus !== 'active') {

            $pdo->rollBack();

            adminFail(
                'Tài khoản không ở trạng thái hoạt động.'
            );

        }

        $newStatus = 'locked';

        $message = 'Khóa tài khoản thành công.';

    }

    // ======================================
    // 12. MỞ KHÓA TÀI KHOẢN
    // ======================================

    elseif ($action === 'unlock') {

        if ($oldStatus !== 'locked') {

            $pdo->rollBack();

            adminFail(
                'Tài khoản không ở trạng thái bị khóa.'
            );

        }

        $newStatus = 'active';

        $message = 'Mở khóa tài khoản thành công.';

    }

    // ======================================
    // 13. XÓA MỀM TÀI KHOẢN
    // ======================================

    elseif ($action === 'delete') {

        // Yêu cầu khóa trước khi xóa.
        // Giảm nguy cơ phát sinh yêu cầu mới.

        if ($oldStatus !== 'locked') {

            $pdo->rollBack();

            adminFail(
                'Vui lòng khóa tài khoản trước khi xóa.',
                409
            );

        }

        // Không xóa nếu còn yêu cầu chưa giải quyết

        if (auHasActiveRequests($pdo, (int)$id)) {

            $pdo->rollBack();

            adminFail(
                'Tài khoản còn yêu cầu nhận đồ chưa hoàn tất. '
                . 'Vui lòng xử lý tại mục Giám sát yêu cầu '
                . 'nhận đồ trước khi xóa.',
                409
            );

        }

        // Giữ dữ liệu để bảo toàn lịch sử bài đăng
        // và các khóa ngoại trong cơ sở dữ liệu.

        $newStatus = 'deleted';

        $message = 'Xóa tài khoản thành công.';

    }

    // ======================================
    // 14. CẬP NHẬT TRẠNG THÁI
    // ======================================

    $statement = $pdo->prepare(
        "UPDATE users
         SET status = ?
         WHERE id = ?"
    );

    $statement->execute([
        $newStatus,
        $id
    ]);

    // Thu hồi token khi khóa hoặc xóa tài khoản

    if (
        $newStatus === 'locked' ||
        $newStatus === 'deleted'
    ) {

        auRevokeTokens($pdo, (int)$id);

    }

    // ======================================
    // 15. LƯU NHẬT KÝ QUẢN TRỊ
    // ======================================

    auLog(
        $pdo,
        (int)$admin['id'],
        (int)$id,
        $action,
        json_encode([
            'full_name' => $user['full_name'],
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'reason' => $reason
        ], JSON_UNESCAPED_UNICODE)
    );

    $pdo->commit();

    adminRespond([
        'success' => true,
        'message' => $message
    ]);

} catch (Throwable $error) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    error_log(
        'ADMIN_USERS: ' . $error->getMessage()
    );

    adminFail(
        'Không thể xử lý dữ liệu. Vui lòng thử lại.',
        500
    );

}