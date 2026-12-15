<?php

require_once __DIR__ . '/../../includes/admin-auth.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 1. KIỂM TRA THAM SỐ NGÀY
// ==========================================

function arReadDate(string $key): string
{
    $value = $_GET[$key] ?? '';

if (
    !is_string($value) ||
    !mb_check_encoding($value, 'UTF-8') ||
    strpos($value, "\0") !== false
) {

    adminFail('Tham số ngày không hợp lệ.');

}

    $value = trim($value);

    if ($value === '') {

        return '';

    }

    $date = DateTimeImmutable::createFromFormat(

        '!Y-m-d',

        $value

    );

    if (

        !$date ||

        $date->format('Y-m-d') !== $value ||

        $value < '1000-01-01' ||

        $value > '9999-12-30'

    ) {

        adminFail('Ngày không hợp lệ.');

    }

    return $value;
}

// ==========================================
// 2. TÍNH TỶ LỆ PHẦN TRĂM
// ==========================================

function arPercent(int $value, int $total): float
{
    if ($total <= 0) {

        return 0;

    }

    return round(

        $value / $total * 100,

        2

    );
}

// ==========================================
// 3. KHỞI TẠO NHÓM THỐNG KÊ
// ==========================================

function arEmptyGroup(string $label): array
{
    return [

        'label' => $label,

        'count' => 0,

        'returned' => 0,

        'processing' => 0,

        'rejected' => 0,

        'return_rate' => 0

    ];
}

// ==========================================
// 4. XỬ LÝ API BÁO CÁO
// ==========================================

try {

    // Chỉ tài khoản Admin đang hoạt động
    // mới được truy cập báo cáo.

    $admin = requireAdmin($pdo);

    session_write_close();

    // API chỉ đọc dữ liệu, không thay đổi database.

    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

        header('Allow: GET');

        adminFail(

            'Phương thức không hợp lệ.',

            405

        );

    }

    // ======================================
    // 5. ĐỌC BỘ LỌC
    // ======================================

    $from = arReadDate('from');

    $to = arReadDate('to');

    if (

        $from !== '' &&

        $to !== '' &&

        $from > $to

    ) {

        adminFail(

            'Ngày bắt đầu không được lớn hơn ngày kết thúc.'

        );

    }

    $rawCategory = $_GET['category_id'] ?? '';

    if (!is_string($rawCategory)) {

        adminFail('Loại đồ vật không hợp lệ.');

    }

    $categoryId = null;

    if ($rawCategory !== '') {

        $categoryId = filter_var(

            $rawCategory,

            FILTER_VALIDATE_INT,

            [

                'options' => [

                    'min_range' => 1

                ]

            ]

        );

        if ($categoryId === false) {

            adminFail('Loại đồ vật không hợp lệ.');

        }

    }

    // ======================================
    // 6. LẤY DANH SÁCH DANH MỤC
    // ======================================

    // Bao gồm danh mục đã ngừng sử dụng
    // để vẫn thống kê được các bài đăng cũ.

    $categoryStatement = $pdo->query(

        "SELECT

            id,

            name,

            status

         FROM categories

         ORDER BY id ASC"

    );

    $categories = $categoryStatement->fetchAll(

        PDO::FETCH_ASSOC

    );

    $categoryName = 'Tất cả loại đồ vật';

    if ($categoryId !== null) {

        $exists = false;

        foreach ($categories as $category) {

            if ((int)$category['id'] === $categoryId) {

                $exists = true;

                $categoryName = $category['name'];

                break;

            }

        }

        if (!$exists) {

            adminFail(

                'Không tìm thấy loại đồ vật.',

                404

            );

        }

    }

    // ======================================
    // 7. XÂY DỰNG ĐIỀU KIỆN TRUY VẤN
    // ======================================

    // Không thống kê các bài đã bị xóa mềm.
    // Bài bị ẩn vẫn được tính trong báo cáo quản trị.

    $conditions = [

        'p.deleted_at IS NULL'

    ];

    $params = [];

    // Thống kê theo ngày đăng tin (created_at).

    if ($from !== '') {

        $conditions[] =

            'p.created_at >= :from_date';

        $params['from_date'] =

            $from . ' 00:00:00';

    }

    if ($to !== '') {

        // Dùng ngày kế tiếp để bao gồm
        // toàn bộ ngày kết thúc.

        $nextDate = (

            new DateTimeImmutable($to)

        )->modify('+1 day')->format('Y-m-d');

        $conditions[] =

            'p.created_at < :to_date';

        $params['to_date'] =

            $nextDate . ' 00:00:00';

    }

    if ($categoryId !== null) {

        $conditions[] =

            'p.category_id = :category_id';

        $params['category_id'] = $categoryId;

    }

    $where = implode(' AND ', $conditions);

    // ======================================
    // 8. TRUY VẤN THỐNG KÊ
    // ======================================

    // Chỉ cần một truy vấn tổng hợp.
    // Các chỉ số và biểu đồ được tính
    // từ cùng một tập dữ liệu.

    $sql =

        "SELECT

            p.category_id,

            p.status,

            COUNT(*) AS quantity

         FROM posts p

         WHERE $where

         GROUP BY

            p.category_id,

            p.status";

    $statement = $pdo->prepare($sql);

    $statement->execute($params);

    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

    // ======================================
    // 9. KHỞI TẠO TRẠNG THÁI
    // ======================================

    $statuses = [

        'pending' => 0,

        'searching' => 0,

        'finding_owner' => 0,

        'returned' => 0,

        'rejected' => 0

    ];

    // ======================================
    // 10. NHÓM DANH MỤC THEO SR-7.2
    // ======================================

    // Database gốc:
    // ID 1: Điện thoại
    // ID 2: Ví tiền
    // ID 3: Balo - Túi xách
    // ID 4: Laptop
    //
    // Những danh mục còn lại thuộc nhóm Khác.
    // Dùng ID để việc đổi tên danh mục không
    // làm thay đổi nhóm thống kê.

    $categoryMapping = [

        1 => 'phone',

        2 => 'wallet',

        3 => 'backpack',

        4 => 'laptop'

    ];

    $groups = [

        'phone' => arEmptyGroup('Điện thoại'),

        'wallet' => arEmptyGroup('Ví'),

        'backpack' => arEmptyGroup('Balo'),

        'laptop' => arEmptyGroup('Laptop'),

        'other' => arEmptyGroup('Khác')

    ];

    // ======================================
    // 11. TỔNG HỢP DỮ LIỆU
    // ======================================

    foreach ($rows as $row) {

        $status = $row['status'];

        $quantity = (int)$row['quantity'];

        $id = (int)$row['category_id'];

       if (!array_key_exists($status, $statuses)) {

    throw new RuntimeException(
        'Phát hiện trạng thái bài đăng không hợp lệ.'
    );

}

        // Tổng số tin theo từng trạng thái.

        $statuses[$status] += $quantity;

        // Xác định nhóm đồ vật.

        $groupKey =

            $categoryMapping[$id] ?? 'other';

        $groups[$groupKey]['count'] += $quantity;

        // Số tin đã trả lại.

        if ($status === 'returned') {

            $groups[$groupKey]['returned'] += $quantity;

        }

        // Số tin bị từ chối.

        elseif ($status === 'rejected') {

            $groups[$groupKey]['rejected'] += $quantity;

        }

        // Số tin đang xử lý.

        elseif (in_array(

            $status,

            [

                'pending',

                'searching',

                'finding_owner'

            ],

            true

        )) {

            $groups[$groupKey]['processing'] += $quantity;

        }

    }

    // ======================================
    // 12. TÍNH THỐNG KÊ TỔNG QUAN
    // ======================================

    $total = array_sum($statuses);

    $returned = $statuses['returned'];

    $processing =

        $statuses['pending']

        + $statuses['searching']

        + $statuses['finding_owner'];

    $rejected = $statuses['rejected'];

    $summary = [

        'total' => $total,

        'returned' => $returned,

        'processing' => $processing,

        'rejected' => $rejected,

        'pending' => $statuses['pending'],

        'return_rate' => arPercent(

            $returned,

            $total

        )

    ];

    // ======================================
    // 13. TÍNH TỶ LỆ THEO LOẠI ĐỒ VẬT
    // ======================================

    foreach ($groups as $key => $group) {

        $groups[$key]['return_rate'] = arPercent(

            $group['returned'],

            $group['count']

        );

    }

    // ======================================
    // 14. TRẢ KẾT QUẢ JSON
    // ======================================

    adminRespond([

        'success' => true,

        'summary' => $summary,

        'categories' => $categories,

        'category_chart' => array_values($groups),

        'statuses' => $statuses,

        'filters' => [

            'from' => $from,

            'to' => $to,

            'category_id' => $categoryId,

            'category_name' => $categoryName

        ],

        'updated_at' => date('d/m/Y H:i:s')

    ]);

} catch (Throwable $error) {

    // Ghi lỗi vào nhật ký máy chủ.
    // Không trả chi tiết lỗi SQL cho trình duyệt.

    error_log(

        'ADMIN_REPORTS: ' . $error->getMessage()

    );

    adminFail(

        'Không thể tải báo cáo thống kê. Vui lòng thử lại.',

        500

    );

}