<?php

// ==========================================
// 1. KHỞI TẠO VÀ KIỂM TRA QUYỀN
// ==========================================

require_once __DIR__ . '/../../includes/admin-auth.php';

try {

    $admin = requireAdmin($pdo);

    $csrfToken = $_SESSION['csrf_token'];

    session_write_close();


    // ======================================
    // 2. CHỈ CHẤP NHẬN PHƯƠNG THỨC GET
    // ======================================

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

        header('Allow: GET');

        adminFail('Phương thức không hợp lệ.', 405);

    }

    $action = $_GET['action'] ?? 'statistics';

if (
    !is_string($action) ||
    !in_array(
        $action,
        ['profile', 'statistics'],
        true
    )
) {

    adminFail('Chức năng không hợp lệ.');

}


    // ======================================
    // 3. LẤY THÔNG TIN ADMIN
    // ======================================

    if ($action === 'profile') {

        $statement = $pdo->prepare(

            "SELECT COUNT(*)

             FROM notifications

             WHERE user_id = ?

             AND is_read = 0"

        );

        $statement->execute([$admin['id']]);

        $unreadCount = (int) $statement->fetchColumn();

        adminRespond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'user' => [

                'id' => (int) $admin['id'],

                'full_name' => $admin['full_name'],

                'email' => $admin['email'],

                'role' => $admin['role']

            ],

            'unread_count' => $unreadCount

        ]);

    }


    if ($action !== 'statistics') {

        adminFail('Chức năng không hợp lệ.');

    }


    // ======================================
    // 4. THỐNG KÊ TỔNG QUAN
    // SR-7.1
    // ======================================

    // Không tính những bài đăng đã bị xóa mềm.
    // Các bài bị ẩn vẫn được tính để phục vụ quản trị.

    $statement = $pdo->query(

        "SELECT

            COUNT(*) AS total,

            COALESCE(SUM(status = 'pending'), 0)
                AS pending,

            COALESCE(SUM(status = 'searching'), 0)
                AS searching,

            COALESCE(SUM(status = 'finding_owner'), 0)
                AS finding_owner,

            COALESCE(SUM(status = 'returned'), 0)
                AS returned,

            COALESCE(SUM(status = 'rejected'), 0)
                AS rejected

         FROM posts

         WHERE deleted_at IS NULL"

    );

    $statistics = $statement->fetch(PDO::FETCH_ASSOC);

    foreach ($statistics as $key => $value) {

        $statistics[$key] = (int) $value;

    }


    // Tin đang xử lý bao gồm các tin chưa hoàn tất
    // và chưa bị từ chối.

    $statistics['processing'] =

        $statistics['pending']

        + $statistics['searching']

        + $statistics['finding_owner'];


    // ======================================
    // 5. THỐNG KÊ THEO LOẠI ĐỒ VẬT
    // SR-7.2
    // ======================================

    // Gom các danh mục ngoài 4 loại chính vào Khác.

    $categoryTotals = [

        'Điện thoại' => 0,

        'Ví' => 0,

        'Balo' => 0,

        'Laptop' => 0,

        'Khác' => 0

    ];

    $statement = $pdo->query(

        "SELECT

            c.name,

            COUNT(p.id) AS total

         FROM categories c

         LEFT JOIN posts p

            ON p.category_id = c.id

            AND p.deleted_at IS NULL

         GROUP BY c.id, c.name"

    );

    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {

        $name = mb_strtolower(trim($row['name']), 'UTF-8');

        $group = 'Khác';

        if (strpos($name, 'điện thoại') !== false) {

            $group = 'Điện thoại';

        } elseif (

            $name === 'ví'

            || strpos($name, 'ví ') === 0

        ) {

            $group = 'Ví';

        } elseif (

            strpos($name, 'balo') !== false

            || strpos($name, 'ba lô') !== false

        ) {

            $group = 'Balo';

        } elseif (strpos($name, 'laptop') !== false) {

            $group = 'Laptop';

        }

        $categoryTotals[$group] += (int) $row['total'];

    }

    $categories = [];

    foreach ($categoryTotals as $name => $total) {

        $categories[] = [

            'name' => $name,

            'total' => $total

        ];

    }


    // ======================================
    // 6. CÔNG VIỆC CẦN ƯU TIÊN
    // ======================================

    $priority = [];


    // Ưu tiên các yêu cầu đang tranh chấp

    $statement = $pdo->query(

        "SELECT

            r.id,

            p.title,

            u.full_name AS requester_name,

            owner.full_name AS owner_name

         FROM requests r

         INNER JOIN posts p

            ON p.id = r.post_id

         INNER JOIN users u

            ON u.id = r.requester_id

         INNER JOIN users owner

            ON owner.id = p.user_id

         WHERE r.status = 'disputed'

         ORDER BY r.updated_at ASC, r.id ASC

         LIMIT 3"

    );

    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $priority[] = [

            'id' => (int) $row['id'],

            'kind' => 'request',

            'title' =>

                'Yêu cầu YC-'

                . str_pad((string) $row['id'], 3, '0', STR_PAD_LEFT)

                . ' · '

                . $row['title'],

            'subtitle' =>

                $row['requester_name']

                . ' → '

                . $row['owner_name']

        ];

    }


    // Bổ sung các tin chờ duyệt lâu nhất

    $statement = $pdo->query(

        "SELECT

            p.id,

            p.title,

            u.full_name,

            u.student_code

         FROM posts p

         INNER JOIN users u

            ON u.id = p.user_id

         WHERE p.status = 'pending'

         AND p.deleted_at IS NULL

         ORDER BY p.created_at ASC, p.id ASC

         LIMIT 3"

    );

    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {

        $priority[] = [

            'id' => (int) $row['id'],

            'kind' => 'post',

            'title' => $row['title'],

            'subtitle' =>

                $row['full_name']

                . ' · '

                . ($row['student_code'] ?? '')

        ];

    }


    // ======================================
    // 7. TRẢ DỮ LIỆU VỀ JAVASCRIPT
    // ======================================

    adminRespond([

        'success' => true,

        'statistics' => $statistics,

        'categories' => $categories,

        'priority' => array_slice($priority, 0, 3)

    ]);

} catch (Throwable $error) {

    error_log(

        'ADMIN_DASHBOARD: ' . $error->getMessage()

    );

    adminFail(

        'Không thể tải dữ liệu quản trị. Vui lòng thử lại.',

        500

    );

}