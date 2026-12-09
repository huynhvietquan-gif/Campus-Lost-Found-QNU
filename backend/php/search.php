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
// 5. NẠP CƠ SỞ DỮ LIỆU
// ==========================================

require_once __DIR__ . '/../../config/database.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 6. HÀM ĐỌC THAM SỐ
// ==========================================

function getParameter(
    string $name,
    string $default = ''
): string
{
    $value = $_GET[$name] ?? $default;

    if (!is_string($value)) {

        fail('Tham số tìm kiếm không hợp lệ.');

    }

    return trim($value);
}

// ==========================================
// 7. KIỂM TRA NGÀY HỢP LỆ
// ==========================================

function validDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $value
    );

    return $date !== false
        && $date->format('Y-m-d') === $value;
}

// ==========================================
// 8. THỰC HIỆN NGHIỆP VỤ
// ==========================================

try {

    // Kiểm tra trạng thái tài khoản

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

    $action = getParameter('action', 'search');

    // Điều kiện bài đăng được công khai

    $publicCondition = "

        p.status IN (
            'searching',
            'finding_owner',
            'returned'
        )

        AND p.approved_at IS NOT NULL

        AND p.is_hidden = 0

        AND p.deleted_at IS NULL

        AND u.status = 'active'

    ";

    // ======================================
    // 9. TẢI DANH MỤC VÀ KHU VỰC
    // ======================================

    if ($action === 'init') {

        $categoryStatement = $pdo->query(

            "SELECT id, name
             FROM categories
             WHERE status = 'active'
             ORDER BY name ASC"

        );

        $categories = $categoryStatement->fetchAll();

        $locationStatement = $pdo->query(

            "SELECT DISTINCT p.location

             FROM posts p

             INNER JOIN users u
                ON u.id = p.user_id

             WHERE $publicCondition

             ORDER BY p.location ASC"

        );

        $locations = $locationStatement->fetchAll(
            PDO::FETCH_COLUMN
        );

        respond([

            'success' => true,

            'categories' => $categories,

            'locations' => $locations

        ]);

    }

    if ($action !== 'search') {

        fail('Chức năng không hợp lệ.');

    }

    // ======================================
    // 10. NHẬN THAM SỐ TÌM KIẾM
    // ======================================

    $keyword = getParameter('keyword');

    $categoryId = getParameter('category_id');

    $location = getParameter('location');

    $postType = getParameter('post_type');

    $status = getParameter('status');

    $time = getParameter('time');

    $fromDate = getParameter('from_date');

    $toDate = getParameter('to_date');

    $limit = filter_var(

        getParameter('limit', '4'),

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1,
                'max_range' => 24
            ]
        ]

    );

    $offset = filter_var(

        getParameter('offset', '0'),

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 0,
                'max_range' => 1000000
            ]
        ]

    );

    if ($limit === false || $offset === false) {

        fail('Tham số phân trang không hợp lệ.');

    }

    if (mb_strlen($keyword) > 200) {

        fail('Từ khóa không được vượt quá 200 ký tự.');

    }

    if (mb_strlen($location) > 255) {

        fail('Khu vực không hợp lệ.');

    }

    // ======================================
    // 11. XÂY DỰNG ĐIỀU KIỆN TÌM KIẾM
    // ======================================

    $conditions = [$publicCondition];

    $params = [];

    // Tìm kiếm theo tên và mô tả

    if ($keyword !== '') {

        $escapedKeyword = strtr($keyword, [

            '!' => '!!',

            '%' => '!%',

            '_' => '!_'

        ]);

        $conditions[] = "

            (
                p.title LIKE ? ESCAPE '!'

                OR p.description LIKE ? ESCAPE '!'
            )

        ";

        $params[] = '%' . $escapedKeyword . '%';

        $params[] = '%' . $escapedKeyword . '%';

    }

    // Lọc theo danh mục

    if ($categoryId !== '') {

        $validCategory = filter_var(

            $categoryId,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1
                ]
            ]

        );

        if ($validCategory === false) {

            fail('Danh mục không hợp lệ.');

        }

        $conditions[] = 'p.category_id = ?';

        $params[] = $validCategory;

    }

    // Lọc theo khu vực

    if ($location !== '') {

        $conditions[] = 'p.location = ?';

        $params[] = $location;

    }

    // Lọc theo loại tin

    if ($postType !== '') {

        if (!in_array(
            $postType,
            ['lost', 'found'],
            true
        )) {

            fail('Loại tin không hợp lệ.');

        }

        $conditions[] = 'p.post_type = ?';

        $params[] = $postType;

    }

    // Lọc theo trạng thái

    if ($status !== '') {

        if (!in_array(

            $status,

            [
                'searching',
                'finding_owner',
                'returned'
            ],

            true

        )) {

            fail('Trạng thái không hợp lệ.');

        }

        $conditions[] = 'p.status = ?';

        $params[] = $status;

    }

    // ======================================
    // 12. LỌC THEO THỜI GIAN
    // ======================================

    $today = new DateTimeImmutable('today');

    if ($time === 'today') {

        $conditions[] = 'p.event_time >= ?';

        $conditions[] = 'p.event_time < ?';

        $params[] = $today->format('Y-m-d H:i:s');

        $params[] = $today
            ->modify('+1 day')
            ->format('Y-m-d H:i:s');

    } elseif ($time === '7days') {

        $conditions[] = 'p.event_time >= ?';

        $conditions[] = 'p.event_time < ?';

        $params[] = $today
            ->modify('-6 days')
            ->format('Y-m-d H:i:s');

        $params[] = $today
            ->modify('+1 day')
            ->format('Y-m-d H:i:s');

    } elseif ($time === '30days') {

        $conditions[] = 'p.event_time >= ?';

        $conditions[] = 'p.event_time < ?';

        $params[] = $today
            ->modify('-29 days')
            ->format('Y-m-d H:i:s');

        $params[] = $today
            ->modify('+1 day')
            ->format('Y-m-d H:i:s');

    } elseif ($time === 'custom') {

        if (
            !validDate($fromDate)
            || !validDate($toDate)
        ) {

            fail('Khoảng thời gian không hợp lệ.');

        }

        if ($fromDate > $toDate) {

            fail(
                'Ngày bắt đầu không được lớn hơn ngày kết thúc.'
            );

        }

        $endDate = new DateTimeImmutable($toDate);

        $conditions[] = 'p.event_time >= ?';

        $conditions[] = 'p.event_time < ?';

        $params[] = $fromDate . ' 00:00:00';

        $params[] = $endDate
            ->modify('+1 day')
            ->format('Y-m-d H:i:s');

    } elseif ($time !== '') {

        fail('Bộ lọc thời gian không hợp lệ.');

    }

    $where = implode(' AND ', $conditions);

    // ======================================
    // 13. ĐẾM TỔNG SỐ BÀI ĐĂNG
    // ======================================

    $countStatement = $pdo->prepare(

        "SELECT COUNT(*)

         FROM posts p

         INNER JOIN users u
            ON u.id = p.user_id

         WHERE $where"

    );

    $countStatement->execute($params);

    $total = (int) $countStatement->fetchColumn();

    // ======================================
    // 14. LẤY DANH SÁCH BÀI ĐĂNG
    // ======================================

    $sql = "

        SELECT

            p.id,

            p.title,

            p.post_type,

            p.status,

            p.location,

            p.event_time,

            p.created_at,

            c.name AS category_name,

            (
                SELECT pi.image_path

                FROM post_images pi

                WHERE pi.post_id = p.id

                ORDER BY pi.sort_order ASC

                LIMIT 1

            ) AS image_path

        FROM posts p

        INNER JOIN users u
            ON u.id = p.user_id

        INNER JOIN categories c
            ON c.id = p.category_id

        WHERE $where

        ORDER BY p.created_at DESC, p.id DESC

        LIMIT ? OFFSET ?

    ";

    $statement = $pdo->prepare($sql);

    $position = 1;

    foreach ($params as $value) {

        $statement->bindValue(

            $position++,

            $value,

            is_int($value)
                ? PDO::PARAM_INT
                : PDO::PARAM_STR

        );

    }

    $statement->bindValue(

        $position++,

        $limit,

        PDO::PARAM_INT

    );

    $statement->bindValue(

        $position,

        $offset,

        PDO::PARAM_INT

    );

    $statement->execute();

    $posts = $statement->fetchAll();

    // ======================================
    // 15. TRẢ VỀ KẾT QUẢ
    // ======================================

    respond([

        'success' => true,

        'total' => $total,

        'posts' => $posts,

        'has_more' =>
            ($offset + count($posts)) < $total

    ]);

} catch (Throwable $error) {

    error_log(

        'SEARCH: ' . $error->getMessage()

    );

    fail(

        'Không thể tải dữ liệu tìm kiếm. Vui lòng thử lại.',

        500

    );

}