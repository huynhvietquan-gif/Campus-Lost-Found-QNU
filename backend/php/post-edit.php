<?php

// ==========================================
// 1. KHỞI TẠO SESSION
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
// 5. KIỂM TRA MÃ BÀI ĐĂNG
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
// 7. CẤU HÌNH HÌNH ẢNH
// ==========================================

require_once __DIR__ . '/../../includes/system-settings.php';

$maxImages = 5;

$maxSizeMb = 5;

$maxSize = $maxSizeMb * 1024 * 1024;

$uploadDirectory =

    __DIR__ . '/../../uploads/posts/';

$uploadedPaths = [];

$removedPaths = [];

$allowedTypes = [

    'image/jpeg' => 'jpg',

    'image/png' => 'png',

    'image/webp' => 'webp'

];


// ==========================================
// 8. HÀM LẤY DỮ LIỆU CHUỖI
// ==========================================

function getPostText(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value)

        ? trim($value)

        : '';
}


// ==========================================
// 9. HÀM KIỂM TRA QUYỀN CHỈNH SỬA
// ==========================================

function getEditablePost(

    PDO $pdo,

    int $postId,

    int $userId,

    bool $lock = false

): array {

    $sql = "SELECT *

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

            'Không tìm thấy bài đăng thuộc quyền quản lý của bạn.',

            404

        );

    }

    if ($post['status'] === 'returned') {

        throw new DomainException(

            'Không thể chỉnh sửa bài đăng đã trả lại.',

            409

        );

    }

    if ((int) $post['is_hidden'] === 1) {

        throw new DomainException(

            'Bài đăng đang bị quản trị viên ẩn.',

            409

        );

    }

    $sql = "SELECT id

            FROM requests

            WHERE post_id = ?

            AND status IN (

                'processing',

                'confirmed',

                'disputed'

            )

            LIMIT 1";

    if ($lock) {

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$postId]);

    if ($statement->fetch()) {

        throw new DomainException(

            'Không thể chỉnh sửa khi bài đăng có yêu cầu chưa hoàn tất.',

            409

        );

    }

    return $post;
}


// ==========================================
// 10. HÀM LẤY DANH SÁCH ẢNH
// ==========================================

function getPostImages(PDO $pdo, int $postId): array
{
    $statement = $pdo->prepare(

        "SELECT

            id,

            image_path,

            original_name,

            file_size,

            sort_order

         FROM post_images

         WHERE post_id = ?

         ORDER BY sort_order ASC, id ASC"

    );

    $statement->execute([$postId]);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}


// ==========================================
// 11. TẠO MÃ PHIÊN BẢN BÀI ĐĂNG
// ==========================================

function getPostVersion(array $post, array $images): string
{
    return hash(

        'sha256',

        serialize([$post, $images])

    );
}


// ==========================================
// 12. XỬ LÝ CHÍNH
// ==========================================

try {
    $settings = getSystemSettings($pdo);

$maxImages = (int) $settings['max_post_images'];

$maxSizeMb = (int) $settings['max_image_size_mb'];

$maxSize = $maxSizeMb * 1024 * 1024;

    // Kiểm tra tài khoản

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
    // 13. CSRF TOKEN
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
    // 14. GET: LẤY THÔNG TIN BÀI ĐĂNG
    // ======================================

    if ($method === 'GET') {

        $pdo->beginTransaction();

        $post = getEditablePost(

            $pdo,

            $postId,

            $userId,

            true

        );

        $images = getPostImages($pdo, $postId);

        $version = getPostVersion($post, $images);

        $statement = $pdo->prepare(

            "SELECT id, name

             FROM categories

             WHERE status = 'active'

             OR id = ?

             ORDER BY name ASC"

        );

        $statement->execute([$post['category_id']]);

        $categories =

            $statement->fetchAll(PDO::FETCH_ASSOC);

        $pdo->commit();

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'version' => $version,

            'post' => [

                'id' => (int) $post['id'],

                'title' => $post['title'],

                'post_type' => $post['post_type'],

                'category_id' => $post['category_id'],

                'location' => $post['location'],

                'event_time' => $post['event_time'],

                'description' => $post['description'],

                'status' => $post['status'],

                'rejection_reason' => $post['rejection_reason']

            ],

            'categories' => $categories,

            'images' => $images,
            'max_images' => $maxImages,

'max_image_size_mb' => $maxSizeMb

        ]);

    }


    // ======================================
    // 15. POST: NHẬN DỮ LIỆU CHỈNH SỬA
    // ======================================

    $title = getPostText('title');

    $location = getPostText('location');

    $description = getPostText('description');

    $eventDate = getPostText('event_date');

    $eventTime = getPostText('event_time');

    $submittedVersion = getPostText('version');

    $categoryId = filter_var(

        $_POST['category_id'] ?? null,

        FILTER_VALIDATE_INT,

        ['options' => ['min_range' => 1]]

    );


    // ======================================
    // 16. KIỂM TRA DỮ LIỆU
    // ======================================

    if ($title === '' || mb_strlen($title) > 200) {

        fail('Tên đồ vật không hợp lệ.');

    }

    if (!$categoryId) {

        fail('Vui lòng chọn loại đồ vật.');

    }

    if ($location === '' || mb_strlen($location) > 255) {

        fail('Địa điểm không hợp lệ.');

    }

    if (

        $description === ''

        || mb_strlen($description) > 3000

    ) {

        fail('Mô tả đồ vật không hợp lệ.');

    }

    $dateTime = DateTime::createFromFormat(

        '!Y-m-d H:i',

        $eventDate . ' ' . $eventTime

    );

    if (

        !$dateTime

        || $dateTime->format('Y-m-d H:i')

            !== $eventDate . ' ' . $eventTime

    ) {

        fail('Thời gian không hợp lệ.');

    }

    $eventDateTime =

        $dateTime->format('Y-m-d H:i:s');

    if ($dateTime > new DateTime()) {

        fail('Thời gian mất hoặc nhặt được không được ở tương lai.');

    }


    // ======================================
    // 17. NHẬN DANH SÁCH ẢNH CŨ CẦN GIỮ
    // ======================================

    $keepImages = json_decode(

        getPostText('keep_images'),

        true

    );

    if (

        !is_array($keepImages)

        || count($keepImages) > $maxImages

    ) {

        fail('Danh sách hình ảnh không hợp lệ.');

    }

    $keepIds = [];

    foreach ($keepImages as $imageId) {

        $validId = filter_var(

            $imageId,

            FILTER_VALIDATE_INT,

            ['options' => ['min_range' => 1]]

        );

        if (!$validId) {

            fail('Mã hình ảnh không hợp lệ.');

        }

        $keepIds[] = $validId;

    }

    if (count(array_unique($keepIds)) !== count($keepIds)) {

        fail('Danh sách hình ảnh bị trùng.');

    }


    // ======================================
    // 18. KIỂM TRA ẢNH MỚI
    // ======================================

    $newFiles = [];

    if (isset($_FILES['images'])) {

        $files = $_FILES['images'];

        $requiredFields = [
    'name',
    'type',
    'tmp_name',
    'error',
    'size'
];

foreach ($requiredFields as $field) {

    if (
        !isset($files[$field]) ||
        !is_array($files[$field])
    ) {

        fail('Dữ liệu tải ảnh không hợp lệ.');

    }

}

$expectedKeys = array_keys($files['name']);

foreach ($requiredFields as $field) {

    if (
        array_keys($files[$field]) !== $expectedKeys ||
        array_values($files[$field]) !== $files[$field]
    ) {

        fail('Cấu trúc dữ liệu hình ảnh không hợp lệ.');

    }

}

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($files['error'] as $index => $error) {

    if (
        !is_string($files['name'][$index]) ||
        !is_string($files['type'][$index]) ||
        !is_string($files['tmp_name'][$index]) ||
        !is_int($error) ||
        !is_int($files['size'][$index]) ||
        $files['size'][$index] < 0
    ) {

        fail('Thông tin tệp tải lên không hợp lệ.');

    }

    if ($error === UPLOAD_ERR_NO_FILE) {

        continue;

    }

            if ($error !== UPLOAD_ERR_OK) {

                fail('Có lỗi khi tải hình ảnh lên.');

            }

            $temporaryPath = $files['tmp_name'][$index];

$fileSize = $files['size'][$index];

            if (

                !is_string($temporaryPath)

                || !is_uploaded_file($temporaryPath)

            ) {

                fail('Tệp tải lên không hợp lệ.');

            }

            if ($fileSize <= 0 || $fileSize > $maxSize) {

                fail(
    'Mỗi hình ảnh không được vượt quá '
    . $maxSizeMb . ' MB.'
);

            }

            $mimeType = $finfo->file($temporaryPath);

            if (!isset($allowedTypes[$mimeType])) {

                fail('Chỉ hỗ trợ hình ảnh JPG, PNG và WEBP.');

            }

            $imageInfo = @getimagesize($temporaryPath);

            if (

                !$imageInfo

                || ($imageInfo['mime'] ?? '') !== $mimeType

                || $imageInfo[0] * $imageInfo[1] > 25000000

            ) {

                fail('Nội dung hoặc kích thước ảnh không hợp lệ.');

            }

            $originalName = $files['name'][$index];

if (!mb_check_encoding($originalName, 'UTF-8')) {

    $originalName = 'image';

}

$originalName = basename(
    str_replace('\\', '/', $originalName)
);

$originalName = preg_replace(
    '/\p{C}/u',
    '',
    $originalName
) ?? '';

$originalName = trim($originalName);

if (
    $originalName === '' ||
    $originalName === '.' ||
    $originalName === '..'
) {

    $originalName = 'image';

}

            $newFiles[] = [

                'temporary_path' => $temporaryPath,

                'extension' => $allowedTypes[$mimeType],

                'original_name' => mb_substr($originalName, 0, 255),

                'file_size' => $fileSize

            ];

        }

    }

    if (count($keepIds) + count($newFiles) > $maxImages) {

        fail(
    'Tổng số hình ảnh không được vượt quá '
    . $maxImages . '.'
);

    }


    // ======================================
    // 19. BẮT ĐẦU TRANSACTION
    // ======================================

    $pdo->beginTransaction();

    $post = getEditablePost(

        $pdo,

        $postId,

        $userId,

        true

    );

    $currentImages = getPostImages($pdo, $postId);


    // Kiểm tra dữ liệu có bị thay đổi từ nơi khác không

    $currentVersion = getPostVersion(

        $post,

        $currentImages

    );

    if (!hash_equals($currentVersion, $submittedVersion)) {

        throw new DomainException(

            'Bài đăng đã được cập nhật. Vui lòng tải lại trang.',

            409

        );

    }


    // ======================================
    // 20. KIỂM TRA DANH MỤC
    // ======================================

    $statement = $pdo->prepare(

        "SELECT id

         FROM categories

         WHERE id = ?

         AND (

             status = 'active'

             OR id = ?

         )

         LIMIT 1"

    );

    $statement->execute([

        $categoryId,

        $post['category_id']

    ]);

    if (!$statement->fetch()) {

        throw new DomainException(

            'Loại đồ vật không còn hợp lệ.',

            400

        );

    }


    // ======================================
    // 21. KIỂM TRA QUYỀN SỞ HỮU ẢNH
    // ======================================

    $imageMap = [];

    $currentIds = [];

    foreach ($currentImages as $image) {

        $id = (int) $image['id'];

        $imageMap[$id] = $image;

        $currentIds[] = $id;

    }

    foreach ($keepIds as $id) {

        if (!isset($imageMap[$id])) {

            throw new DomainException(

                'Hình ảnh không thuộc bài đăng này.',

                403

            );

        }

    }


    // ======================================
    // 22. KIỂM TRA NỘI DUNG THAY ĐỔI
    // ======================================

    // Nếu người dùng không đổi ngày hoặc giờ,
    // giữ nguyên cả phần giây của dữ liệu cũ.

    if (

        substr($post['event_time'], 0, 16)

        === substr($eventDateTime, 0, 16)

    ) {

        $eventDateTime = $post['event_time'];

    }

    $textChanged =

        $title !== $post['title']

        || $categoryId !== (int) $post['category_id']

        || $location !== $post['location']

        || $eventDateTime !== $post['event_time']

        || $description !== $post['description'];

    $imagesChanged =

        $keepIds !== $currentIds

        || count($newFiles) > 0;

    $hasChanges = $textChanged || $imagesChanged;

    $needsReview =

        $hasChanges

        || $post['status'] === 'rejected';


    // Không thay đổi nội dung

    if (!$needsReview) {

        $pdo->commit();

        respond([

            'success' => true,

            'message' => 'Không có nội dung nào thay đổi.',

            'status' => $post['status']

        ]);

    }


    // ======================================
    // 23. LƯU HÌNH ẢNH MỚI
    // ======================================

    $savedImages = [];

    if (count($newFiles) > 0) {

        if (

            !is_dir($uploadDirectory)

            || !is_writable($uploadDirectory)

        ) {

            throw new RuntimeException(

                'Thư mục uploads/posts không có quyền ghi.'

            );

        }

        foreach ($newFiles as $file) {

            $filename =

                bin2hex(random_bytes(24))

                . '.'

                . $file['extension'];

            $destination = $uploadDirectory . $filename;

            if (!move_uploaded_file(

                $file['temporary_path'],

                $destination

            )) {

                throw new RuntimeException(

                    'Không thể lưu hình ảnh.'

                );

            }

            $uploadedPaths[] = $destination;

            $savedImages[] = [

                'image_path' => 'uploads/posts/' . $filename,

                'original_name' => $file['original_name'],

                'file_size' => $file['file_size']

            ];

        }

    }


    // ======================================
    // 24. CẬP NHẬT DANH SÁCH ẢNH
    // ======================================

    if ($imagesChanged) {

        // Xóa những ảnh không còn được giữ lại.

        $deleteStatement = $pdo->prepare(

            "DELETE FROM post_images

             WHERE id = ?

             AND post_id = ?"

        );

        foreach ($currentImages as $image) {

            $id = (int) $image['id'];

            if (!in_array($id, $keepIds, true)) {

                $deleteStatement->execute([

                    $id,

                    $postId

                ]);

                $removedPaths[] = $image['image_path'];

            }

        }


        // Giữ nguyên thứ tự tương đối của các ảnh cũ.

        $keptImages = array_values(

            array_filter(

                $currentImages,

                function ($image) use ($keepIds) {

                    return in_array(

                        (int) $image['id'],

                        $keepIds,

                        true

                    );

                }

            )

        );

        $sortOrder = 1;

        $updateImage = $pdo->prepare(

            "UPDATE post_images

             SET sort_order = ?

             WHERE id = ?

             AND post_id = ?"

        );

        foreach ($keptImages as $image) {

            $updateImage->execute([

                $sortOrder,

                $image['id'],

                $postId

            ]);

            $sortOrder++;

        }


        // Thêm các ảnh mới vào cuối danh sách.

        $insertImage = $pdo->prepare(

            "INSERT INTO post_images (

                post_id,

                image_path,

                original_name,

                file_size,

                sort_order

             ) VALUES (?, ?, ?, ?, ?)"

        );

        foreach ($savedImages as $image) {

            $insertImage->execute([

                $postId,

                $image['image_path'],

                $image['original_name'],

                $image['file_size'],

                $sortOrder

            ]);

            $sortOrder++;

        }

    }


    // ======================================
    // 25. CẬP NHẬT BÀI ĐĂNG
    // ======================================

    $statement = $pdo->prepare(

        "UPDATE posts

         SET

             title = ?,

             category_id = ?,

             location = ?,

             event_time = ?,

             description = ?,

             status = 'pending',

             rejection_reason = NULL,

             approved_by = NULL,

             approved_at = NULL,

             updated_at = NOW()

         WHERE id = ?

         AND user_id = ?

         AND deleted_at IS NULL"

    );

    $statement->execute([

        $title,

        $categoryId,

        $location,

        $eventDateTime,

        $description,

        $postId,

        $userId

    ]);


    // ======================================
    // 26. THÔNG BÁO CHO ADMIN
    // ======================================

    $statement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id

         )

         SELECT

             id,

             ?,

             ?,

             'system',

             ?

         FROM users

         WHERE role = 'admin'

         AND status = 'active'"

    );

    $statement->execute([

        'Bài đăng cần kiểm duyệt lại',

        'Bài đăng \"' . $title

            . '\" đã được cập nhật và đang chờ kiểm duyệt.',

        $postId

    ]);


    // ======================================
    // 27. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    // Không xóa ảnh mới nếu có lỗi sau khi commit.

    $uploadedPaths = [];


    // ======================================
    // 28. XÓA TỆP ẢNH CŨ KHÔNG CÒN SỬ DỤNG
    // ======================================

    foreach ($removedPaths as $path) {

        if (!preg_match(

            '~^uploads/posts/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$~i',

            $path

        )) {

            continue;

        }

        try {

            $statement = $pdo->prepare(

                "SELECT COUNT(*)

                 FROM post_images

                 WHERE image_path = ?"

            );

            $statement->execute([$path]);

            if ((int) $statement->fetchColumn() === 0) {

                $absolutePath =

                    __DIR__ . '/../../' . $path;

                if (is_file($absolutePath)) {

                    @unlink($absolutePath);

                }

            }

        } catch (Throwable $cleanupError) {

            error_log(

                'POST_EDIT_CLEANUP: '

                . $cleanupError->getMessage()

            );

        }

    }


    // ======================================
    // 29. TRẢ VỀ KẾT QUẢ
    // ======================================

    respond([

        'success' => true,

        'message' =>

            'Lưu thay đổi thành công. '

            . 'Bài đăng đang chờ quản trị viên kiểm duyệt.',

        'status' => 'pending'

    ]);


// ==========================================
// 30. XỬ LÝ LỖI NGHIỆP VỤ
// ==========================================

} catch (DomainException $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    foreach ($uploadedPaths as $path) {

        if (is_file($path)) {

            @unlink($path);

        }

    }

    $status = $error->getCode();

    if (!in_array($status, [400, 403, 404, 409], true)) {

        $status = 400;

    }

    fail($error->getMessage(), $status);


// ==========================================
// 31. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    foreach ($uploadedPaths as $path) {

        if (is_file($path)) {

            @unlink($path);

        }

    }

    error_log(

        'POST_EDIT: ' . $error->getMessage()

    );

    fail(

        'Không thể lưu thay đổi. Vui lòng thử lại.',

        500

    );

}