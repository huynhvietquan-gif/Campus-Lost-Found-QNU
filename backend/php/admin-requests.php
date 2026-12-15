<?php

require_once __DIR__ . '/../../includes/admin-auth.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 1. KIỂM TRA DỮ LIỆU ĐẦU VÀO
// ==========================================

function arText(array $source, string $key): string
{
    $value = $source[$key] ?? '';

    if (!is_string($value)) {

        adminFail('Dữ liệu không hợp lệ.');

    }

    return trim($value);
}

function arId(array $source, string $key): int
{
    $id = filter_var(

        $source[$key] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );

    if (!$id) {

        adminFail('Mã dữ liệu không hợp lệ.');

    }

    return (int)$id;
}

// ==========================================
// 2. TÊN TRẠNG THÁI
// ==========================================

function arStatusLabel(string $status): string
{
    $labels = [

        'processing' => 'Đang xử lý',

        'confirmed' => 'Đã xác nhận',

        'cancelled' => 'Đã hủy',

        'disputed' => 'Đang tranh chấp',

        'rejected' => 'Bị từ chối',

        'completed' => 'Đã xác nhận'

    ];

    return $labels[$status] ?? $status;
}

// ==========================================
// 3. TÌM KIẾM VÀ BỘ LỌC
// ==========================================

function arFilters(): array
{
    $where = ['1 = 1'];

    $params = [];

    $keyword = arText($_GET, 'keyword');

    $status = arText($_GET, 'status');

    $type = arText($_GET, 'type');

    if (mb_strlen($keyword) > 200) {

        adminFail('Từ khóa tìm kiếm quá dài.');

    }

    if ($keyword !== '') {

    // Xử lý ký tự đặc biệt trong câu lệnh LIKE
    $escapedKeyword = str_replace(
        ['!', '%', '_'],
        ['!!', '!%', '!_'],
        $keyword
    );

    $search = '%' . $escapedKeyword . '%';

        $where[] = "(
    CONCAT(
        'YC',
        LPAD(
            r.id,
            GREATEST(
                3,
                CHAR_LENGTH(CAST(r.id AS CHAR))
            ),
            '0'
        )
    ) LIKE ? ESCAPE '!'
    OR p.title LIKE ? ESCAPE '!'
    OR requester.full_name LIKE ? ESCAPE '!'
    OR owner.full_name LIKE ? ESCAPE '!'
)";

        array_push(

            $params,

            $search,
            $search,
            $search,
            $search

        );

    }

    // Lọc trạng thái yêu cầu

    if ($status !== '' && $status !== 'all') {

        $allowed = [

            'processing',
            'confirmed',
            'cancelled',
            'disputed',
            'rejected',
            'completed'

        ];

        if (!in_array($status, $allowed, true)) {

            adminFail('Trạng thái không hợp lệ.');

        }

        // Yêu cầu đã hoàn tất vẫn hiển thị
        // nhãn Đã xác nhận theo đặc tả.

        if ($status === 'confirmed') {

            $where[] =

                "r.status IN ('confirmed', 'completed')";

        } else {

            $where[] = 'r.status = ?';

            $params[] = $status;

        }

    }

    // Lọc loại yêu cầu

    if ($type !== '' && $type !== 'all') {

        if (!in_array($type, ['claim', 'return'], true)) {

            adminFail('Loại yêu cầu không hợp lệ.');

        }

        $where[] = 'r.request_type = ?';

        $params[] = $type;

    }

    return [

        implode(' AND ', $where),

        $params

    ];
}

// ==========================================
// 4. LƯU LỊCH SỬ XỬ LÝ
// ==========================================

function arHistory(

    PDO $pdo,

    int $requestId,

    int $adminId,

    string $action,

    string $oldStatus,

    string $newStatus,

    string $note

): void
{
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

        $adminId,

        $action,

        $oldStatus,

        $newStatus,

        $note

    ]);
}

// ==========================================
// 5. LƯU NHẬT KÝ ADMIN
// ==========================================

function arLog(

    PDO $pdo,

    int $adminId,

    int $requestId,

    string $action,

    string $note

): void
{
    $statement = $pdo->prepare(

        "INSERT INTO admin_logs (

            admin_id,
            action,
            target_type,
            target_id,
            description

        ) VALUES (?, ?, 'request', ?, ?)"

    );

    $statement->execute([

        $adminId,

        $action,

        $requestId,

        $note

    ]);
}

// ==========================================
// 6. GỬI THÔNG BÁO
// ==========================================

function arNotify(

    PDO $pdo,

    int $userId,

    string $title,

    string $message,

    string $type,

    int $postId,

    int $requestId

): void
{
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
// 7. BẢO VỆ DỮ LIỆU CSV
// ==========================================

function arCsvValue($value): string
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

    // Chỉ cho phép Admin đang hoạt động

    $admin = requireAdmin($pdo);

    $adminId = (int)$admin['id'];

    $csrfToken = $_SESSION['csrf_token'];

    $method = $_SERVER['REQUEST_METHOD'];

    // Câu lệnh JOIN dùng chung

    $join = "

        FROM requests r

        JOIN posts p
            ON p.id = r.post_id

        JOIN users requester
            ON requester.id = r.requester_id

        JOIN users owner
            ON owner.id = p.user_id

    ";

    // ======================================
    // 9. PHƯƠNG THỨC GET
    // ======================================

    if ($method === 'GET') {

        session_write_close();

        $action = arText($_GET, 'action');

        // ----------------------------------
        // 9.1. DANH SÁCH YÊU CẦU
        // ----------------------------------

        if ($action === 'list') {

            [$where, $params] = arFilters();

            $perPage = 8;

            $page = max(

                1,

                (int)arText($_GET, 'page')

            );

            $statement = $pdo->prepare(

                "SELECT COUNT(*)

                 $join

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

            // Lấy dữ liệu danh sách

            $statement = $pdo->prepare(

                "SELECT

                    r.id,
                    r.request_type,
                    r.status,
                    r.created_at,
                    p.title,
                    requester.full_name AS requester_name,
                    owner.full_name AS owner_name

                 $join

                 WHERE $where

                 ORDER BY r.created_at DESC, r.id DESC

                 LIMIT $perPage OFFSET $offset"

            );

            $statement->execute($params);

            $requests = $statement->fetchAll(

                PDO::FETCH_ASSOC

            );

            // Thống kê toàn bộ yêu cầu

            $statistics = $pdo->query(

                "SELECT

                    COUNT(*) AS total,

                    COALESCE(
                        SUM(status = 'processing'), 0
                    ) AS processing,

                    COALESCE(
                        SUM(
                            status IN (
                                'confirmed',
                                'completed'
                            )
                        ), 0
                    ) AS confirmed,

                    COALESCE(
                        SUM(status = 'cancelled'), 0
                    ) AS cancelled

                 FROM requests"

            )->fetch(PDO::FETCH_ASSOC);

            foreach ($statistics as $key => $value) {

                $statistics[$key] = (int)$value;

            }

            adminRespond([

                'success' => true,

                'csrf_token' => $csrfToken,

                'requests' => $requests,

                'statistics' => $statistics,

                'total' => $total,

                'page' => $page,

                'per_page' => $perPage

            ]);

        }

        // ----------------------------------
        // 9.2. CHI TIẾT YÊU CẦU
        // ----------------------------------

        if ($action === 'detail') {

            $id = arId($_GET, 'id');

            $statement = $pdo->prepare(

                "SELECT

                    r.id,
                    r.post_id,
                    r.requester_id,
                    r.request_type,
                    r.status,
                    r.identification_details,
                    r.message,
                    r.response_message,
                    r.requester_handover_confirmed,
                    r.owner_handover_confirmed,
                    r.created_at,
                    r.confirmed_at,
                    r.completed_at,

                    p.title,
                    p.location,
                    p.status AS post_status,
                    p.user_id AS owner_id,

                    requester.full_name AS requester_name,

                    owner.full_name AS owner_name,

                    EXISTS (

                        SELECT 1

                        FROM requests other

                        WHERE other.post_id = r.post_id

                        AND other.status = 'disputed'

                    ) AS has_dispute

                 $join

                 WHERE r.id = ?"

            );

            $statement->execute([$id]);

            $request = $statement->fetch(

                PDO::FETCH_ASSOC

            );

            if (!$request) {

                adminFail(

                    'Không tìm thấy yêu cầu.',

                    404

                );

            }

            // Lấy bằng chứng xác minh

            $statement = $pdo->prepare(

                "SELECT

                    id,
                    original_name,
                    mime_type,
                    file_size,
                    description,
                    created_at

                 FROM request_evidence

                 WHERE request_id = ?

                 ORDER BY created_at ASC, id ASC"

            );

            $statement->execute([$id]);

            $evidence = $statement->fetchAll(

                PDO::FETCH_ASSOC

            );

            // Lấy lịch sử xử lý

            $statement = $pdo->prepare(

                "SELECT

                    h.id,
                    h.action,
                    h.old_status,
                    h.new_status,
                    h.note,
                    h.created_at,

                    u.full_name AS actor_name

                 FROM request_history h

                 LEFT JOIN users u

                    ON u.id = h.actor_id

                 WHERE h.request_id = ?

                 ORDER BY h.created_at DESC, h.id DESC"

            );

            $statement->execute([$id]);

            $history = $statement->fetchAll(

                PDO::FETCH_ASSOC

            );

            adminRespond([

                'success' => true,

                'csrf_token' => $csrfToken,

                'request' => $request,

                'evidence' => $evidence,

                'history' => $history

            ]);

        }

        // ----------------------------------
        // 9.3. XEM BẰNG CHỨNG RIÊNG TƯ
        // ----------------------------------

        if ($action === 'evidence') {

            $id = arId($_GET, 'id');

            $evidenceId = arId($_GET, 'evidence_id');

            $statement = $pdo->prepare(

                "SELECT

                    file_path,
                    mime_type

                 FROM request_evidence

                 WHERE id = ?

                 AND request_id = ?"

            );

            $statement->execute([

                $evidenceId,

                $id

            ]);

            $evidence = $statement->fetch(

                PDO::FETCH_ASSOC

            );

            if (!$evidence) {

                adminFail(

                    'Không tìm thấy bằng chứng.',

                    404

                );

            }

            // Thư mục bằng chứng nằm ngoài htdocs

            $directory = EVIDENCE_PATH;

            $filename = $evidence['file_path'];

            // Ngăn truy cập đường dẫn tùy ý

            if (!preg_match(

                '/^[a-f0-9]{48}\.(jpg|jpeg|png|webp|pdf)$/D',

                $filename

            )) {

                adminFail(

                    'Tệp bằng chứng không hợp lệ.',

                    404

                );

            }

            $allowedTypes = [

                'jpg' => 'image/jpeg',

                'jpeg' => 'image/jpeg',

                'png' => 'image/png',

                'webp' => 'image/webp',

                'pdf' => 'application/pdf'

            ];

            $extension = strtolower(

                pathinfo($filename, PATHINFO_EXTENSION)

            );

            $mime = $allowedTypes[$extension] ?? null;

            if (
                !$mime ||
                $mime !== $evidence['mime_type']
            ) {

                adminFail(

                    'Định dạng tệp không hợp lệ.',

                    404

                );

            }

            $base = realpath($directory);

            $path = realpath(

                $directory . DIRECTORY_SEPARATOR . $filename

            );

            if (
                !$base ||
                !$path ||
                !str_starts_with(
                    $path,
                    $base . DIRECTORY_SEPARATOR
                ) ||
                !is_file($path) ||
                !is_readable($path)
            ) {

                adminFail(

                    'Tệp bằng chứng không tồn tại.',

                    404

                );

            }

            // Kiểm tra MIME thực tế của tệp

            $finfo = new finfo(FILEINFO_MIME_TYPE);

            if ($finfo->file($path) !== $mime) {

                adminFail(

                    'Nội dung tệp không hợp lệ.',

                    404

                );

            }

            header('Content-Type: ' . $mime);

            header('Cache-Control: no-store');

            header('X-Content-Type-Options: nosniff');

            header("Content-Security-Policy: default-src 'none'");

            header('Referrer-Policy: no-referrer');

            header('Content-Length: ' . filesize($path));

            $disposition = $extension === 'pdf'
                ? 'attachment'
                : 'inline';

            header(

                'Content-Disposition: '
                . $disposition
                . '; filename="bang-chung-'
                . $evidenceId
                . '.'
                . $extension
                . '"'

            );

            readfile($path);

            exit;

        }

        // ----------------------------------
        // 9.4. XUẤT DANH SÁCH CSV
        // ----------------------------------

        if ($action === 'export') {

            [$where, $params] = arFilters();

            $statement = $pdo->prepare(

                "SELECT

                    r.id,
                    r.request_type,
                    r.status,
                    r.created_at,

                    p.title,

                    requester.full_name AS requester_name,

                    owner.full_name AS owner_name

                 $join

                 WHERE $where

                 ORDER BY r.created_at DESC, r.id DESC"

            );

            $statement->execute($params);

            header(

                'Content-Type: text/csv; charset=UTF-8'

            );

            header(

                'Content-Disposition: attachment; '
                . 'filename="danh-sach-yeu-cau-'
                . date('Y-m-d')
                . '.csv"'

            );

            header('Cache-Control: no-store');

            header('X-Content-Type-Options: nosniff');

            $output = fopen('php://output', 'w');

            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, [

                'Mã yêu cầu',
                'Đồ vật',
                'Loại yêu cầu',
                'Người yêu cầu',
                'Người đăng',
                'Ngày gửi',
                'Trạng thái',
                'Kết quả trao trả'

            ]);

            while (

                $item = $statement->fetch(PDO::FETCH_ASSOC)

            ) {

                $row = [

                    'YC' . str_pad(

                        (string)$item['id'],

                        3,

                        '0',

                        STR_PAD_LEFT

                    ),

                    $item['title'],

                    $item['request_type'] === 'claim'
                        ? 'Yêu cầu nhận lại'
                        : 'Yêu cầu hoàn trả',

                    $item['requester_name'],

                    $item['owner_name'],

                    $item['created_at'],

                    arStatusLabel($item['status']),

                    $item['status'] === 'completed'
                        ? 'Đã hoàn tất'
                        : 'Chưa hoàn tất'

                ];

                fputcsv(

                    $output,

                    array_map('arCsvValue', $row)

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

        adminFail(

            'Phương thức không hợp lệ.',

            405

        );

    }

    requireAdminCsrf();

    session_write_close();

    $id = arId($_POST, 'id');

    $action = arText($_POST, 'action');

    $note = arText($_POST, 'note');

    $target = arText($_POST, 'target');

    $expectedStatus = arText(

        $_POST,

        'expected_status'

    );

    $allowedActions = [

        'note',
        'evidence',
        'dispute',
        'resume',
        'confirm',
        'reject'

    ];

    if (!in_array($action, $allowedActions, true)) {

        adminFail('Thao tác không hợp lệ.');

    }

    if ($note === '' || mb_strlen($note) > 2000) {

        adminFail(

            'Nội dung xử lý phải từ 1 đến 2000 ký tự.'

        );

    }

    // ======================================
    // 11. KIỂM TRA YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT post_id

         FROM requests

         WHERE id = ?"

    );

    $statement->execute([$id]);

    $postId = $statement->fetchColumn();

    if (!$postId) {

        adminFail(

            'Không tìm thấy yêu cầu.',

            404

        );

    }

    $postId = (int)$postId;

    $pdo->beginTransaction();

    // Khóa bài đăng trước để đồng nhất
    // với chức năng trao trả bên User.

    $statement = $pdo->prepare(

        "SELECT *

         FROM posts

         WHERE id = ?

         FOR UPDATE"

    );

    $statement->execute([$postId]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    // Khóa yêu cầu đang được xử lý

    $statement = $pdo->prepare(

        "SELECT *

         FROM requests

         WHERE id = ?

         AND post_id = ?

         FOR UPDATE"

    );

    $statement->execute([

        $id,

        $postId

    ]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post || !$request) {

        $pdo->rollBack();

        adminFail(

            'Dữ liệu yêu cầu không tồn tại.',

            404

        );

    }

    if ($request['status'] !== $expectedStatus) {

        $pdo->rollBack();

        adminFail(

            'Trạng thái yêu cầu vừa thay đổi. '
            . 'Vui lòng tải lại thông tin.',

            409

        );

    }

    $oldStatus = $request['status'];

    $newStatus = $oldStatus;

    $requesterId = (int)$request['requester_id'];

    $ownerId = (int)$post['user_id'];

    $active = in_array(

        $oldStatus,

        ['processing', 'confirmed', 'disputed'],

        true

    );

    // Không thay đổi yêu cầu đã kết thúc

    if ($action !== 'note' && !$active) {

        $pdo->rollBack();

        adminFail(

            'Yêu cầu đã kết thúc, chỉ có thể ghi chú.',

            409

        );

    }

    if (
        $action !== 'note' &&
        $post['status'] === 'returned'
    ) {

        $pdo->rollBack();

        adminFail(

            'Đồ vật đã được trao trả.',

            409

        );

    }

    $historyAction = '';

    $message = '';

    $notificationType = 'system';

    $notificationTitle = '';

    $notificationMessage = '';

    $recipients = [];

    // ======================================
    // 12. GHI NHẬN KẾT QUẢ XÁC MINH
    // ======================================

    if ($action === 'note') {

        $historyAction = 'admin_note';

        $message = 'Đã lưu nội dung xác minh.';

    }

    // ======================================
    // 13. YÊU CẦU BỔ SUNG BẰNG CHỨNG
    // ======================================

    elseif ($action === 'evidence') {

    // Kiểm tra bài đăng còn đủ điều kiện xác minh
    if (
        (int)$post['is_hidden'] === 1 ||
        $post['deleted_at'] !== null ||
        !$post['approved_at'] ||
        !in_array(
            $post['status'],
            ['searching', 'finding_owner'],
            true
        )
    ) {

        $pdo->rollBack();

        adminFail(
            'Bài đăng không còn đủ điều kiện bổ sung bằng chứng.',
            409
        );

    }

    if (!in_array(

        $target,

        ['requester', 'owner', 'both'],

        true

    )) {

            $pdo->rollBack();

            adminFail(

                'Đối tượng nhận thông báo không hợp lệ.'

            );

        }

        if (
            $target === 'requester' ||
            $target === 'both'
        ) {

            $recipients[] = $requesterId;

        }

        if (
            $target === 'owner' ||
            $target === 'both'
        ) {

            $recipients[] = $ownerId;

        }

       // Kiểm tra yêu cầu bổ sung trùng lặp

foreach (array_unique($recipients) as $recipientId) {

    // Lấy thông báo bổ sung bằng chứng gần nhất
    $statement = $pdo->prepare(

        "SELECT id, message

         FROM notifications

         WHERE request_id = ?

         AND user_id = ?

         AND notification_type = 'evidence_required'

         ORDER BY id DESC

         LIMIT 1"

    );

    $statement->execute([
        $id,
        $recipientId
    ]);

    $latestNotification =
        $statement->fetch(PDO::FETCH_ASSOC);

    $newMessage =

        'Quản trị viên yêu cầu bổ sung bằng chứng '
        . 'cho đồ vật "' . $post['title'] . '". '
        . 'Nội dung: ' . $note;

    // Kiểm tra thông báo có nội dung giống nhau
    if (
        $latestNotification &&
        $latestNotification['message'] === $newMessage
    ) {

        $marker = '[supplement:'
            . (int)$latestNotification['id']
            . ']';

        $statement = $pdo->prepare(

            "SELECT id

             FROM request_history

             WHERE request_id = ?

             AND actor_id = ?

             AND action = 'supplement_evidence'

             AND note LIKE ?

             LIMIT 1"

        );

        $statement->execute([

            $id,

            $recipientId,

            $marker . '%'

        ]);

        // Chặn gửi trùng nếu người dùng chưa bổ sung
        if (!$statement->fetchColumn()) {

            $pdo->rollBack();

            adminFail(

                'Đã có yêu cầu bổ sung bằng chứng '
                . 'với nội dung này chưa được thực hiện.',

                409

            );

        }

    }

}

// Tạm dừng trao trả nếu yêu cầu đã xác nhận

if ($oldStatus === 'confirmed') {

    $newStatus = 'disputed';

}

        $historyAction = 'admin_evidence';

        $notificationType = 'evidence_required';

        $notificationTitle =

            'Yêu cầu bổ sung bằng chứng';

        $notificationMessage =

            'Quản trị viên yêu cầu bổ sung bằng chứng '
            . 'cho đồ vật "' . $post['title'] . '". '
            . 'Nội dung: ' . $note;

        $message =

            'Đã gửi yêu cầu bổ sung bằng chứng.';

        // Thông báo cho cả hai bên nếu tạm dừng trao trả

        if ($newStatus !== $oldStatus) {

            foreach (

                array_diff(
                    [$requesterId, $ownerId],
                    $recipients
                ) as $otherUser

            ) {

                arNotify(

                    $pdo,

                    $otherUser,

                    'Tạm dừng trao trả đồ vật',

                    'Yêu cầu đang được Admin xác minh bổ sung.',

                    'request_disputed',

                    $postId,

                    $id

                );

            }

        }

    }

    // ======================================
    // 14. ĐÁNH DẤU TRANH CHẤP
    // ======================================

    elseif ($action === 'dispute') {

        if (!in_array(

            $oldStatus,

            ['processing', 'confirmed'],

            true

        )) {

            $pdo->rollBack();

            adminFail(

                'Không thể chuyển trạng thái yêu cầu này.'

            );

        }

        $newStatus = 'disputed';

        $historyAction = 'admin_dispute';

        $notificationType = 'request_disputed';

        $notificationTitle =

            'Yêu cầu đang được xác minh tranh chấp';

        $notificationMessage =

            'Quản trị viên đang xem xét yêu cầu liên quan '
            . 'đến đồ vật "' . $post['title'] . '".';

        $recipients = [

            $requesterId,

            $ownerId

        ];

        $message =

            'Đã chuyển yêu cầu sang Đang tranh chấp.';

    }

    // ======================================
    // 15. TIẾP TỤC XỬ LÝ
    // ======================================

    elseif ($action === 'resume') {

        if ($oldStatus !== 'disputed') {

            $pdo->rollBack();

            adminFail(

                'Chỉ áp dụng với yêu cầu đang tranh chấp.'

            );

        }

        $newStatus = 'processing';

        $historyAction = 'admin_resume';

        $notificationTitle =

            'Yêu cầu được tiếp tục xử lý';

        $notificationMessage =

            'Quản trị viên đã chuyển yêu cầu về '
            . 'trạng thái Đang xử lý.';

        $recipients = [

            $requesterId,

            $ownerId

        ];

        $message =

            'Đã chuyển yêu cầu về Đang xử lý.';

    }

    // ======================================
    // 16. XÁC NHẬN KẾT QUẢ XÁC MINH
    // ======================================

    elseif ($action === 'confirm') {

        if ($oldStatus !== 'disputed') {

            $pdo->rollBack();

            adminFail(

                'Chỉ xác minh kết quả tranh chấp tại đây.'

            );

        }

        // Bài đăng phải còn hợp lệ

        $validPost =

            !$post['is_hidden'] &&

            !$post['deleted_at'] &&

            $post['approved_at'] &&

            (

                (
                    $post['post_type'] === 'found' &&
                    $post['status'] === 'finding_owner' &&
                    $request['request_type'] === 'claim'
                )

                ||

                (
                    $post['post_type'] === 'lost' &&
                    $post['status'] === 'searching' &&
                    $request['request_type'] === 'return'
                )

            );

        if (!$validPost) {

            $pdo->rollBack();

            adminFail(

                'Bài đăng không còn đủ điều kiện trao trả.',

                409

            );

        }

        // Kiểm tra hai tài khoản còn hoạt động

        $statement = $pdo->prepare(

            "SELECT COUNT(*)

             FROM users

             WHERE id IN (?, ?)

             AND role = 'user'

             AND status = 'active'"

        );

        $statement->execute([

            $requesterId,

            $ownerId

        ]);

        if ((int)$statement->fetchColumn() !== 2) {

            $pdo->rollBack();

            adminFail(

                'Hai tài khoản phải đang hoạt động.',

                409

            );

        }

        // Không xác nhận nếu còn tranh chấp khác
        // hoặc đã có người nhận phù hợp khác.

        $statement = $pdo->prepare(

            "SELECT id

             FROM requests

             WHERE post_id = ?

             AND id <> ?

             AND status IN (

                'confirmed',
                'completed',
                'disputed'

             )

             LIMIT 1

             FOR UPDATE"

        );

        $statement->execute([

            $postId,

            $id

        ]);

        if ($statement->fetchColumn()) {

            $pdo->rollBack();

            adminFail(

                'Còn yêu cầu đã xác nhận hoặc tranh chấp khác. '
                . 'Vui lòng giải quyết trước.',

                409

            );

        }

        $newStatus = 'confirmed';

        $historyAction = 'admin_confirm';

        $notificationType = 'request_confirmed';

        $notificationTitle =

            'Kết quả xác minh đã được xác nhận';

        $notificationMessage =

            'Quản trị viên đã xác nhận kết quả xác minh. '
            . 'Hai bên có thể tiến hành trao trả đồ vật.';

        $recipients = [

            $requesterId,

            $ownerId

        ];

        $message =

            'Đã xác nhận kết quả xác minh.';

    }

    // ======================================
    // 17. TỪ CHỐI YÊU CẦU TRANH CHẤP
    // ======================================

    elseif ($action === 'reject') {

        if ($oldStatus !== 'disputed') {

            $pdo->rollBack();

            adminFail(

                'Chỉ từ chối yêu cầu tranh chấp tại đây.'

            );

        }

        $newStatus = 'rejected';

        $historyAction = 'admin_reject';

        $notificationType = 'request_rejected';

        $notificationTitle =

            'Kết quả xử lý yêu cầu nhận đồ';

        $notificationMessage =

            'Quản trị viên đã từ chối yêu cầu. '
            . 'Lý do: ' . $note;

        $recipients = [

            $requesterId,

            $ownerId

        ];

        $message =

            'Đã từ chối yêu cầu.';

    }

    // ======================================
    // 18. CẬP NHẬT TRẠNG THÁI
    // ======================================

    if ($newStatus !== $oldStatus) {

        // Khi trạng thái thay đổi, thu hồi đồng ý
        // chia sẻ liên hệ và yêu cầu xác nhận lại
        // việc bàn giao sau khi giải quyết tranh chấp.

        $statement = $pdo->prepare(

            "UPDATE requests

             SET

                status = ?,

                response_message = ?,

                requester_contact_consent = 0,

                owner_contact_consent = 0,

                requester_handover_confirmed = 0,

                owner_handover_confirmed = 0,

                confirmed_at = CASE

                    WHEN ? = 'confirmed'

                    THEN NOW()

                    ELSE NULL

                END

             WHERE id = ?"

        );

        $statement->execute([

            $newStatus,

            $note,

            $newStatus,

            $id

        ]);

    }

    // ======================================
    // 19. LƯU LỊCH SỬ VÀ NHẬT KÝ
    // ======================================

    $historyNote = $note;

    if ($action === 'evidence') {

        $targetLabels = [

            'requester' => 'Người yêu cầu',

            'owner' => 'Người đăng',

            'both' => 'Cả hai bên'

        ];

        $historyNote =

            'Đối tượng: ' . $targetLabels[$target]
            . '. Nội dung: ' . $note;

    }

    arHistory(

        $pdo,

        $id,

        $adminId,

        $historyAction,

        $oldStatus,

        $newStatus,

        $historyNote

    );

    arLog(

        $pdo,

        $adminId,

        $id,

        $historyAction,

        json_encode([

            'old_status' => $oldStatus,

            'new_status' => $newStatus,

            'note' => $historyNote

        ], JSON_UNESCAPED_UNICODE)

    );

    // ======================================
    // 20. GỬI THÔNG BÁO
    // ======================================

    foreach (array_unique($recipients) as $userId) {

        arNotify(

            $pdo,

            $userId,

            $notificationTitle,

            $notificationMessage,

            $notificationType,

            $postId,

            $id

        );

    }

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

        'ADMIN_REQUESTS: ' . $error->getMessage()

    );

    adminFail(

        'Không thể xử lý yêu cầu. Vui lòng thử lại.',

        500

    );

}