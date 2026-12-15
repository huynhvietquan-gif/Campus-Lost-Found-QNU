<?php

require_once __DIR__ . '/../../includes/admin-auth.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

// ==========================================
// 1. HÀM KIỂM TRA DỮ LIỆU
// ==========================================

function acText(array $source, string $key): string
{
    $value = $source[$key] ?? '';

    if (
        !is_string($value)
        || !mb_check_encoding($value, 'UTF-8')
        || strpos($value, "\0") !== false
    ) {

        adminFail(
            'Dữ liệu không hợp lệ.',
            422
        );

    }

    return trim($value);
}

function acId(): int
{
    $id = filter_var(

        $_POST['id'] ?? null,

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );

    if (!$id) {

        adminFail('Mã danh mục không hợp lệ.');

    }

    return (int)$id;
}

// ==========================================
// 2. LẤY DANH SÁCH DANH MỤC
// ==========================================

function acGetCategories(PDO $pdo): array
{
    $statement = $pdo->query(

        "SELECT

            c.id,
            c.name,
            c.description,
            c.icon,
            c.status,
            c.created_at,
            c.updated_at,

            (
                SELECT COUNT(*)

                FROM posts p

                WHERE p.category_id = c.id

                AND p.deleted_at IS NULL

            ) AS post_count

         FROM categories c

         ORDER BY c.id ASC"

    );

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

// ==========================================
// 3. CẤU HÌNH MẶC ĐỊNH
// ==========================================

function acDefaultSettings(): array
{
    return [

        'site_name' => 'Campus Lost & Found',

        'university_name' => 'Đại học Quy Nhơn',

        'support_email' => '',

        'content_rules' =>
            'Đăng tin trung thực, không xâm phạm quyền riêng tư.',

        'max_post_images' => '5',

        'max_image_size_mb' => '5',

        'notification_enabled' => '1',

        'notify_pending_post' => '1',

        'notify_dispute' => '1',

        'notify_moderation' => '1'

    ];
}

// ==========================================
// 4. LẤY CẤU HÌNH TỪ DATABASE
// ==========================================

function acGetSettings(PDO $pdo): array
{
    $settings = acDefaultSettings();

    $statement = $pdo->query(

        "SELECT

            setting_key,
            setting_value,
            updated_at

         FROM system_settings"

    );

    $lastUpdated = null;

    while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {

        $key = $row['setting_key'];

        if (array_key_exists($key, $settings)) {

            $settings[$key] = $row['setting_value'];

            if (
                !$lastUpdated ||
                $row['updated_at'] > $lastUpdated
            ) {

                $lastUpdated = $row['updated_at'];

            }

        }

    }

    $settings['updated_at'] = $lastUpdated;

    return $settings;
}

// ==========================================
// 5. LƯU NHẬT KÝ QUẢN TRỊ
// ==========================================

function acLog(

    PDO $pdo,

    int $adminId,

    string $action,

    string $targetType,

    ?int $targetId,

    array $description

): void
{
    $statement = $pdo->prepare(

        "INSERT INTO admin_logs (

            admin_id,
            action,
            target_type,
            target_id,
            description

        ) VALUES (?, ?, ?, ?, ?)"

    );

    $statement->execute([

        $adminId,

        $action,

        $targetType,

        $targetId,

        json_encode(

            $description,

            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR

        )

    ]);
}

// ==========================================
// 6. KIỂM TRA TÊN DANH MỤC TRÙNG
// ==========================================

function acCheckDuplicate(

    PDO $pdo,

    string $name,

    int $excludeId = 0

): void
{
    $statement = $pdo->prepare(

        "SELECT id

         FROM categories

         WHERE name = ?

         AND id <> ?

         LIMIT 1"

    );

    $statement->execute([

        $name,

        $excludeId

    ]);

    if ($statement->fetchColumn()) {

        adminFail(

            'Tên danh mục đã được sử dụng.',

            409

        );

    }
}

// ==========================================
// 7. XỬ LÝ API
// ==========================================

try {

    // Kiểm tra quyền Admin

    $admin = requireAdmin($pdo);

    $adminId = (int)$admin['id'];

    $csrfToken = $_SESSION['csrf_token'];

    $method = $_SERVER['REQUEST_METHOD'];

    // ======================================
    // 8. PHƯƠNG THỨC GET
    // ======================================

    if ($method === 'GET') {

        session_write_close();

        adminRespond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'categories' => acGetCategories($pdo),

            'settings' => acGetSettings($pdo)

        ]);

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

    $action = acText($_POST, 'action');

    // ======================================
    // 10. THÊM HOẶC CHỈNH SỬA DANH MỤC
    // ======================================

    if (
        $action === 'create_category' ||
        $action === 'update_category'
    ) {

        $name = acText($_POST, 'name');

        $description = acText(
            $_POST,
            'description'
        );

        // Chuẩn hóa khoảng trắng trong tên danh mục.

$name = trim(
    preg_replace('/\s+/u', ' ', $name) ?? ''
);

// Kiểm tra tên danh mục.

if (
    $name === ''
    || mb_strlen($name, 'UTF-8') > 100
    || preg_match('/[\x00-\x1F\x7F]/u', $name)
) {

    adminFail(
        'Tên danh mục phải từ 1 đến 100 ký tự hợp lệ.',
        422
    );

}

// Kiểm tra mô tả theo cấu trúc database.

if (mb_strlen($description, 'UTF-8') > 255) {

    adminFail(
        'Mô tả không được vượt quá 255 ký tự.',
        422
    );

}

        $id = $action === 'update_category'
            ? acId()
            : 0;

        acCheckDuplicate($pdo, $name, $id);

        $pdo->beginTransaction();

        // ----------------------------------
        // 10.1. Thêm danh mục mới
        // ----------------------------------

        if ($action === 'create_category') {

            $statement = $pdo->prepare(

                "INSERT INTO categories (

                    name,
                    description,
                    icon,
                    status

                ) VALUES (?, ?, 'package', 'active')"

            );

            $statement->execute([

                $name,

                $description

            ]);

            $id = (int)$pdo->lastInsertId();

            acLog(

                $pdo,

                $adminId,

                'create_category',

                'category',

                $id,

                [
                    'name' => $name,
                    'description' => $description
                ]

            );

            $message = 'Thêm danh mục thành công.';

        }

        // ----------------------------------
        // 10.2. Chỉnh sửa danh mục
        // ----------------------------------

        else {

            $statement = $pdo->prepare(

                "SELECT *

                 FROM categories

                 WHERE id = ?

                 FOR UPDATE"

            );

            $statement->execute([$id]);

            $old = $statement->fetch(PDO::FETCH_ASSOC);
            // Kiểm tra danh mục có thực sự thay đổi không.

            if (
                $old['name'] === $name
                && ($old['description'] ?? '') === $description
            ) {

                $pdo->rollBack();

                adminRespond([

                    'success' => true,

                    'message' => 'Thông tin danh mục không thay đổi.',

                    'unchanged' => true

                ]);

            }

            if (!$old) {

                $pdo->rollBack();

                adminFail(

                    'Không tìm thấy danh mục.',

                    404

                );

            }

            $statement = $pdo->prepare(

                "UPDATE categories

                 SET name = ?,

                     description = ?

                 WHERE id = ?"

            );

            $statement->execute([

                $name,

                $description,

                $id

            ]);

            acLog(

                $pdo,

                $adminId,

                'update_category',

                'category',

                $id,

                [

                    'old_name' => $old['name'],

                    'new_name' => $name,

                    'old_description' => $old['description'],

                    'new_description' => $description

                ]

            );

            $message = 'Cập nhật danh mục thành công.';

        }

        $pdo->commit();

        adminRespond([

            'success' => true,

            'message' => $message

        ]);

    }

    // ======================================
    // 11. THAY ĐỔI TRẠNG THÁI DANH MỤC
    // ======================================

    if ($action === 'change_status') {

        $id = acId();

        $status = acText($_POST, 'status');

        if (!in_array(

            $status,

            ['active', 'inactive'],

            true

        )) {

            adminFail('Trạng thái không hợp lệ.');

        }

        $pdo->beginTransaction();

        $statement = $pdo->prepare(

            "SELECT *

             FROM categories

             WHERE id = ?

             FOR UPDATE"

        );

        $statement->execute([$id]);

        $category = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$category) {

            $pdo->rollBack();

            adminFail(

                'Không tìm thấy danh mục.',

                404

            );

        }

        if ($category['status'] === $status) {

            $pdo->rollBack();

            adminRespond([

                'success' => true,

                'message' => 'Trạng thái không thay đổi.'

            ]);

        }

        // Không xóa danh mục khỏi database.
        // Giữ nguyên liên kết với các bài đăng cũ.

        $statement = $pdo->prepare(

            "UPDATE categories

            SET status = ?,

                updated_at = NOW()

            WHERE id = ?

            AND status = ?"

        );

        $statement->execute([

            $status,

            $id,

            $category['status']

        ]);

        if ($statement->rowCount() !== 1) {

            $pdo->rollBack();

            adminFail(

                'Trạng thái danh mục đã thay đổi. '
                . 'Vui lòng tải lại dữ liệu.',

                409

            );

        }

        acLog(

            $pdo,

            $adminId,

            $status === 'active'
                ? 'activate_category'
                : 'deactivate_category',

            'category',

            $id,

            [

                'name' => $category['name'],

                'old_status' => $category['status'],

                'new_status' => $status

            ]

        );

        $pdo->commit();

        adminRespond([

            'success' => true,

            'message' => $status === 'active'

                ? 'Đã khôi phục danh mục.'

                : 'Đã ngừng sử dụng danh mục.'

        ]);

    }

    // ======================================
    // 12. LƯU CÀI ĐẶT HỆ THỐNG
    // ======================================

    if ($action === 'save_settings') {

        $settings = [];

        foreach (acDefaultSettings() as $key => $default) {

            $settings[$key] = acText($_POST, $key);

        }

        // Kiểm tra thông tin website

        if (
            $settings['site_name'] === '' ||
            mb_strlen($settings['site_name']) > 100
        ) {

            adminFail('Tên website không hợp lệ.');

        }

        if (
            $settings['university_name'] === '' ||
            mb_strlen($settings['university_name']) > 150
        ) {

            adminFail('Tên đơn vị không hợp lệ.');

        }

        // Email hỗ trợ có thể để trống

        if (
            $settings['support_email'] !== '' &&
            (
                !filter_var(

                    $settings['support_email'],

                    FILTER_VALIDATE_EMAIL

                ) ||
                mb_strlen($settings['support_email']) > 150
            )
        ) {

            adminFail('Email hỗ trợ không hợp lệ.');

        }

        // Kiểm tra quy định nội dung

        if (
            $settings['content_rules'] === '' ||
            mb_strlen($settings['content_rules']) > 5000
        ) {

            adminFail(

                'Quy định nội dung phải từ 1 đến 5000 ký tự.'

            );

        }

        // Giới hạn tối đa 5 ảnh theo đặc tả SR-3.1

        $maxImages = filter_var(

            $settings['max_post_images'],

            FILTER_VALIDATE_INT,

            [

                'options' => [

                    'min_range' => 1,

                    'max_range' => 5

                ]

            ]

        );

        if ($maxImages === false) {

            adminFail(

                'Số lượng ảnh phải từ 1 đến 5.'

            );

        }

        // Dung lượng ảnh tối đa 5 MB

        $maxSize = filter_var(

            $settings['max_image_size_mb'],

            FILTER_VALIDATE_INT,

            [

                'options' => [

                    'min_range' => 1,

                    'max_range' => 5

                ]

            ]

        );

        if ($maxSize === false) {

            adminFail(

                'Dung lượng ảnh phải từ 1 đến 5 MB.'

            );

        }

        $settings['max_post_images'] =
            (string)$maxImages;

        $settings['max_image_size_mb'] =
            (string)$maxSize;

        // Kiểm tra cấu hình thông báo

        $notificationKeys = [

            'notification_enabled',

            'notify_pending_post',

            'notify_dispute',

            'notify_moderation'

        ];

        foreach ($notificationKeys as $key) {

            if (!in_array(

                $settings[$key],

                ['0', '1'],

                true

            )) {

                adminFail(

                    'Cấu hình thông báo không hợp lệ.'

                );

            }

        }

        // ==================================
        // 13. LƯU CẤU HÌNH VÀO DATABASE
        // ==================================

        $descriptions = [

            'site_name' => 'Tên website',

            'university_name' => 'Tên trường đại học',

            'support_email' => 'Email hỗ trợ',

            'content_rules' => 'Quy định nội dung',

            'max_post_images' => 'Số lượng ảnh tối đa',

            'max_image_size_mb' => 'Dung lượng ảnh tối đa',

            'notification_enabled' => 'Thông báo tùy chọn',

            'notify_pending_post' => 'Thông báo tin chờ duyệt',

            'notify_dispute' => 'Thông báo tranh chấp',

            'notify_moderation' => 'Thông báo bổ sung kiểm duyệt'

        ];

        $pdo->beginTransaction();

        $oldSettings = acGetSettings($pdo);

        $statement = $pdo->prepare(

            "INSERT INTO system_settings (

                setting_key,
                setting_value,
                description,
                updated_by

            ) VALUES (?, ?, ?, ?)

            ON DUPLICATE KEY UPDATE

                setting_value = VALUES(setting_value),

                updated_by = VALUES(updated_by),

                updated_at = NOW()"

        );

        foreach ($settings as $key => $value) {

            $statement->execute([

                $key,

                $value,

                $descriptions[$key],

                $adminId

            ]);

        }

        acLog(

            $pdo,

            $adminId,

            'update_settings',

            'settings',

            null,

            [

                'old_settings' => $oldSettings,

                'new_settings' => $settings

            ]

        );

        $pdo->commit();

        adminRespond([

            'success' => true,

            'message' => 'Lưu cài đặt hệ thống thành công.',

            'settings' => acGetSettings($pdo)

        ]);

    }

    adminFail('Thao tác không hợp lệ.');

} catch (Throwable $error) {

    if (
        isset($pdo) &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    // Xử lý trường hợp trùng tên do nhiều
    // quản trị viên thao tác cùng lúc.

    if (
        $error instanceof PDOException

        && (int)($error->errorInfo[1] ?? 0) === 1062

        && in_array(

            $action ?? '',

            ['create_category', 'update_category'],

            true

        )
    ) {

        adminFail(

            'Tên danh mục đã được sử dụng.',

            409

        );

    }

    error_log(

        'ADMIN_CATEGORIES: ' . $error->getMessage()

    );

    adminFail(

        'Không thể xử lý dữ liệu. Vui lòng thử lại.',

        500

    );

}