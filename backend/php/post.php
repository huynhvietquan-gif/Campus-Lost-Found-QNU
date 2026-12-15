<?php


// CHỨC NĂNG ĐĂNG TIN
// ==========================================

ini_set('display_errors', '0');

ini_set('log_errors', '1');

error_reporting(E_ALL);


// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Cache-Control: no-store');


// ==========================================
// 2. HÀM TRẢ VỀ JSON
// ==========================================

function respond(
    array $data,
    int $status = 200
): void
{
    http_response_code($status);

    header(
        'Content-Type: application/json; charset=UTF-8'
    );

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// ==========================================
// 3. XÁC ĐỊNH LOẠI YÊU CẦU
// ==========================================

$method = $_SERVER['REQUEST_METHOD'];

$action = $_GET['action'] ?? '';

if (!is_string($action)) {
    respond(['success' => false, 'message' => 'Thao tác không hợp lệ.'], 400);
}

$isApi = $method !== 'GET'
         || $action !== '';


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

    if ($isApi) {

        respond([
            'success' => false,
            'message' => 'Bạn cần đăng nhập.'
        ], 401);

    }

    header('Location: /timkiemdothatlac/frontend/html/login.html');

    exit;

}


// ==========================================
// 5. KHAI BÁO GIỚI HẠN HÌNH ẢNH
// ==========================================



const MAX_IMAGE_PIXELS = 25000000;


// ==========================================
// 6. KẾT NỐI CƠ SỞ DỮ LIỆU
// ==========================================

$savedFiles = [];

try {

    require_once
    __DIR__ . '/../../config/config.php';

require_once
    __DIR__ . '/../../config/database.php';
    require_once __DIR__ . '/../../includes/system-settings.php';

$settings = getSystemSettings($pdo);

$maxImages = (int) $settings['max_post_images'];

$maxSizeMb = (int) $settings['max_image_size_mb'];

$maxSize = $maxSizeMb * 1024 * 1024;

    if (
        !isset($pdo) ||
        !($pdo instanceof PDO)
    ) {

        throw new RuntimeException(
            'Không tìm thấy kết nối PDO.'
        );

    }


    // ======================================
    // 7. KIỂM TRA TÀI KHOẢN
    // ======================================

    $userStatement = $pdo->prepare(

        "SELECT id, full_name, role, status
         FROM users
         WHERE id = :id
         LIMIT 1"

    );

    $userStatement->execute([

        'id' => $userId

    ]);

    $user = $userStatement->fetch(
        PDO::FETCH_ASSOC
    );

    if (
        !$user ||
        $user['status'] !== 'active'
    ) {

        $_SESSION = [];

        session_destroy();

        if ($isApi) {

            respond([
                'success' => false,
                'message' =>
                    'Tài khoản không còn hoạt động.'
            ], 401);

        }

        header('Location: /timkiemdothatlac/frontend/html/login.html');

        exit;

    }

    if ($user['role'] !== 'user') {

        if ($user['role'] === 'admin') {

            if (!$isApi) {

                header(
                    'Location: ../admin/dashboard.php'
                );

                exit;

            }

            respond([
                'success' => false,
                'message' =>
                    'Vui lòng truy cập trang quản trị.',
                'redirect' =>
                    '../admin/dashboard.php'
            ], 403);

        }

        respond([
            'success' => false,
            'message' =>
                'Bạn không có quyền đăng tin.'
        ], 403);

    }


    // ======================================
    // 8. KHỞI TẠO TOKEN CSRF
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));

    }


    // ======================================
    // 9. HIỂN THỊ TRANG HTML
    // ======================================

    // Truy cap truc tiep: chuyen ve bo khung trang chu.
    // home.js se doc page=post va khoi tao noi dung dang tin.
    if ($method === 'GET' && $action === '') {
        header('Location: /timkiemdothatlac/backend/php/home.php?page=post', true, 302);
        exit;
    }


    // ======================================
    // 10. LẤY DỮ LIỆU KHỞI TẠO
    // ======================================

    if ($method === 'GET' && $action === 'init') {

        $categoryStatement = $pdo->query(

            "SELECT id, name
             FROM categories
             WHERE status = 'active'
             ORDER BY name ASC"

        );

        $categories =
            $categoryStatement->fetchAll(
                PDO::FETCH_ASSOC
            );

        respond([

            'success' => true,

            'csrf_token' =>
                $_SESSION['csrf_token'],

            'user' => [

                'id' => (int) $user['id'],

                'full_name' => $user['full_name']

            ],

            'categories' => $categories,

            'max_images' => $maxImages,

            'max_image_size_mb' => $maxSizeMb

        ]);

    }


    // ======================================
    // 11. KIỂM TRA PHƯƠNG THỨC HTTP
    // ======================================

    if ($method !== 'POST') {

        respond([
            'success' => false,
            'message' =>
                'Phương thức không hợp lệ.'
        ], 405);

    }


    // ====================================== 
    // ======================================

    if (
        empty($_POST) &&
        empty($_FILES) &&
        (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
    ) {

        respond([
            'success' => false,
            'message' =>
                'Dữ liệu tải lên vượt quá giới hạn máy chủ.'
        ], 413);

    }


    // ======================================
    // 13. KIỂM TRA TOKEN CSRF
    // ======================================

    $csrf = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrf) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $csrf
        )
    ) {

        respond([
            'success' => false,
            'message' =>
                'Phiên làm việc không hợp lệ. '
                . 'Vui lòng tải lại trang.'
        ], 403);

    }

    if (($_POST['action'] ?? '') !== 'create') {

        respond([
            'success' => false,
            'message' =>
                'Thao tác không hợp lệ.'
        ], 400);

    }


    // ======================================
    // 14. NHẬN DỮ LIỆU TỪ BIỂU MẪU
    // ======================================

    $requiredFields = [

        'post_type',

        'title',

        'category_id',

        'location',

        'event_date',

        'event_time',

        'description'

    ];

    foreach ($requiredFields as $field) {

        if (
            !isset($_POST[$field]) ||
            !is_string($_POST[$field])
        ) {

            respond([
                'success' => false,
                'message' =>
                    'Dữ liệu biểu mẫu không hợp lệ.'
            ], 422);

        }

    }

    $postType = trim($_POST['post_type']);

    $title = trim($_POST['title']);

    $location = trim($_POST['location']);

    $eventDate = trim($_POST['event_date']);

    $eventTime = trim($_POST['event_time']);

    $description = trim($_POST['description']);

    $categoryId = filter_var(

        $_POST['category_id'],

        FILTER_VALIDATE_INT,

        [
            'options' => [
                'min_range' => 1
            ]
        ]

    );


    // ======================================
    // 15. KIỂM TRA LOẠI TIN
    // ======================================

    if (!in_array(
        $postType,
        ['lost', 'found'],
        true
    )) {

        respond([
            'success' => false,
            'message' =>
                'Loại tin không hợp lệ.'
        ], 422);

    }


    // ======================================
    // 16. KIỂM TRA NỘI DUNG
    // ======================================

    foreach (
        [$title, $location, $description]
        as $value
    ) {

        if (!mb_check_encoding($value, 'UTF-8')) {

            respond([
                'success' => false,
                'message' =>
                    'Nội dung chứa ký tự không hợp lệ.'
            ], 422);

        }

    }

    if (
        mb_strlen($title, 'UTF-8') < 3 ||
        mb_strlen($title, 'UTF-8') > 200
    ) {

        respond([
            'success' => false,
            'message' =>
                'Tên đồ vật phải từ 3 đến 200 ký tự.'
        ], 422);

    }

    if (
        mb_strlen($location, 'UTF-8') < 3 ||
        mb_strlen($location, 'UTF-8') > 255
    ) {

        respond([
            'success' => false,
            'message' =>
                'Địa điểm phải từ 3 đến 255 ký tự.'
        ], 422);

    }

    if (
        mb_strlen($description, 'UTF-8') < 10 ||
        mb_strlen($description, 'UTF-8') > 3000
    ) {

        respond([
            'success' => false,
            'message' =>
                'Mô tả phải từ 10 đến 3000 ký tự.'
        ], 422);

    }


    // ======================================
    // 17. KIỂM TRA DANH MỤC
    // ======================================

    if (!$categoryId) {

        respond([
            'success' => false,
            'message' =>
                'Vui lòng chọn loại đồ vật.'
        ], 422);

    }

    $checkCategory = $pdo->prepare(

        "SELECT id
         FROM categories
         WHERE id = :id
         AND status = 'active'
         LIMIT 1"

    );

    $checkCategory->execute([

        'id' => $categoryId

    ]);

    if (!$checkCategory->fetch()) {

        respond([
            'success' => false,
            'message' =>
                'Danh mục không tồn tại hoặc đã bị ẩn.'
        ], 422);

    }


    // ======================================
    // 18. KIỂM TRA NGÀY VÀ THỜI GIAN
    // ======================================

    $timezone = new DateTimeZone(
        'Asia/Ho_Chi_Minh'
    );

    $dateTimeString =
        $eventDate . ' ' . $eventTime;

    $eventDateTime =
        DateTimeImmutable::createFromFormat(

            '!Y-m-d H:i',

            $dateTimeString,

            $timezone

        );

    if (
        !$eventDateTime ||
        $eventDateTime->format('Y-m-d H:i')
            !== $dateTimeString
    ) {

        respond([
            'success' => false,
            'message' =>
                'Ngày hoặc thời gian không hợp lệ.'
        ], 422);

    }

    $now = new DateTimeImmutable(
        'now',
        $timezone
    );

    if ($eventDateTime > $now) {

        respond([
            'success' => false,
            'message' =>
                'Thời gian không được ở tương lai.'
        ], 422);

    }

    $eventTimeForDatabase =
        $eventDateTime->format(
            'Y-m-d H:i:s'
        );


    // ======================================
    // 19. KIỂM TRA HÌNH ẢNH TẢI LÊN
    // ======================================

    $validatedImages = [];

    $allowedMimeTypes = [

        'image/jpeg' => 'jpg',

        'image/png' => 'png',

        'image/webp' => 'webp'

    ];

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

        respond([
            'success' => false,
            'message' =>
                'Dữ liệu hình ảnh không hợp lệ.'
        ], 422);

    }

}

$expectedKeys = array_keys($files['name']);

foreach ($requiredFields as $field) {

    if (
        array_keys($files[$field]) !== $expectedKeys ||
        array_values($files[$field]) !== $files[$field]
    ) {

        respond([
            'success' => false,
            'message' =>
                'Cấu trúc dữ liệu hình ảnh không hợp lệ.'
        ], 422);

    }

}

        $totalFiles = count($files['name']);

        if ($totalFiles > $maxImages) {

            respond([
                'success' => false,
                'message' =>
                    'Chỉ được tải tối đa ' . $maxImages . ' hình ảnh.'
            ], 422);

        }

        $fileInfo = new finfo(
            FILEINFO_MIME_TYPE
        );

        for ($i = 0; $i < $totalFiles; $i++) {

           if (
    !is_string($files['name'][$i]) ||
    !is_string($files['type'][$i]) ||
    !is_string($files['tmp_name'][$i]) ||
    !is_int($files['error'][$i]) ||
    !is_int($files['size'][$i]) ||
    $files['size'][$i] < 0
) {

    respond([
        'success' => false,
        'message' =>
            'Thông tin tệp tải lên không hợp lệ.'
    ], 422);

}

$error = $files['error'][$i];
            if ($error === UPLOAD_ERR_NO_FILE) {

                continue;

            }

            if ($error !== UPLOAD_ERR_OK) {

                respond([
                    'success' => false,
                    'message' =>
                        'Có lỗi khi tải hình ảnh lên.'
                ], 422);

            }

            $tmpName = $files['tmp_name'][$i];

            if (
                !is_string($tmpName) ||
                !is_uploaded_file($tmpName)
            ) {

                respond([
                    'success' => false,
                    'message' =>
                        'Tệp tải lên không hợp lệ.'
                ], 422);

            }

            $size = filesize($tmpName);

            if (
                $size === false ||
                $size <= 0 ||
                $size > $maxSize
            ) {

                respond([
                    'success' => false,
                    'message' =>
                        'Mỗi ảnh không được vượt quá '
                        . $maxSizeMb . ' MB.'
                ], 422);

            }

            // Kiểm tra loại tệp thực tế

            $mimeType = $fileInfo->file(
                $tmpName
            );

            if (!isset(
                $allowedMimeTypes[$mimeType]
            )) {

                respond([
                    'success' => false,
                    'message' =>
                        'Chỉ hỗ trợ ảnh JPG, PNG và WEBP.'
                ], 422);

            }

            // Kiểm tra cấu trúc và kích thước ảnh

            $imageInfo = @getimagesize(
                $tmpName
            );

            if (
                $imageInfo === false ||
                ($imageInfo['mime'] ?? '') !== $mimeType ||
                $imageInfo[0] <= 0 ||
                $imageInfo[1] <= 0 ||
                $imageInfo[0] * $imageInfo[1]
                    > MAX_IMAGE_PIXELS
            ) {

                respond([
                    'success' => false,
                    'message' =>
                        'Hình ảnh không hợp lệ '
                        . 'hoặc có kích thước quá lớn.'
                ], 422);

            }

           $originalName = $files['name'][$i];

if (!mb_check_encoding(
    $originalName,
    'UTF-8'
)) {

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

            $validatedImages[] = [

                'tmp_name' => $tmpName,

                'original_name' =>
                    mb_substr(
                        $originalName,
                        0,
                        255,
                        'UTF-8'
                    ),

                'size' => $size,

                'extension' =>
                    $allowedMimeTypes[$mimeType]

            ];

        }

    }


    // ======================================
    // 20. CHUẨN BỊ THƯ MỤC LƯU ẢNH
    // ======================================

    $uploadDirectory =
        ROOT_PATH . '/uploads/posts/';

    if (!empty($validatedImages)) {

        if (!is_dir($uploadDirectory)) {

            if (
                !mkdir(
                    $uploadDirectory,
                    0755,
                    true
                ) &&
                !is_dir($uploadDirectory)
            ) {

                throw new RuntimeException(
                    'Không thể tạo thư mục lưu ảnh.'
                );

            }

        }

        if (!is_writable($uploadDirectory)) {

            throw new RuntimeException(
                'Thư mục uploads/posts không có quyền ghi.'
            );

        }

    }


    // ======================================
    // 21. BẮT ĐẦU GIAO DỊCH DATABASE
    // ======================================

    $pdo->beginTransaction();

    // Kiem tra lai tai khoan va danh muc trong giao dich.
    $lockUser = $pdo->prepare("SELECT id FROM users WHERE id = :id AND status = 'active' AND role = 'user' FOR UPDATE");
    $lockUser->execute(['id' => $userId]);
    if (!$lockUser->fetch()) {
        $pdo->rollBack();
        respond(['success' => false, 'message' => 'Tài khoản không còn quyền đăng tin.'], 403);
    }
    $lockCategory = $pdo->prepare("SELECT id FROM categories WHERE id = :id AND status = 'active' FOR UPDATE");
    $lockCategory->execute(['id' => $categoryId]);
    if (!$lockCategory->fetch()) {
        $pdo->rollBack();
        respond(['success' => false, 'message' => 'Danh mục không còn hoạt động.'], 422);
    }


    // ======================================
    // 22. LƯU BÀI ĐĂNG
    // ======================================

    $insertPost = $pdo->prepare(

        "INSERT INTO posts (

            user_id,

            category_id,

            title,

            post_type,

            location,

            event_time,

            description,

            status

        ) VALUES (

            :user_id,

            :category_id,

            :title,

            :post_type,

            :location,

            :event_time,

            :description,

            'pending'

        )"

    );

    $insertPost->execute([

        'user_id' => $userId,

        'category_id' => $categoryId,

        'title' => $title,

        'post_type' => $postType,

        'location' => $location,

        'event_time' => $eventTimeForDatabase,

        'description' => $description

    ]);

    $postId = (int) $pdo->lastInsertId();


    // ======================================
    // 23. LƯU HÌNH ẢNH
    // ======================================

    $insertImage = $pdo->prepare(

        "INSERT INTO post_images (

            post_id,

            image_path,

            original_name,

            file_size,

            sort_order

        ) VALUES (

            :post_id,

            :image_path,

            :original_name,

            :file_size,

            :sort_order

        )"

    );

    foreach ($validatedImages as $index => $image) {

        // Tạo tên ảnh ngẫu nhiên

        $fileName =

            bin2hex(random_bytes(24))

            . '.'

            . $image['extension'];

        $destination =
            $uploadDirectory . $fileName;

        if (!move_uploaded_file(

            $image['tmp_name'],

            $destination

        )) {

            throw new RuntimeException(
                'Không thể lưu hình ảnh.'
            );

        }

        // Ghi nhớ để xóa nếu giao dịch thất bại

        $savedFiles[] = $destination;

        // Chỉ lưu đường dẫn tương đối vào MySQL

        $relativePath =
            'uploads/posts/' . $fileName;

        $insertImage->execute([

            'post_id' => $postId,

            'image_path' => $relativePath,

            'original_name' =>
                $image['original_name'],

            'file_size' => $image['size'],

            'sort_order' => $index + 1

        ]);

    }


    // ======================================
    // 24. THÔNG BÁO CHO QUẢN TRỊ VIÊN
    // ======================================

    $notificationStatement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id

        )

        SELECT

            id,

            :title,

            :message,

            'system',

            :post_id

        FROM users

        WHERE role = 'admin'

        AND status = 'active'"

    );

    $notificationStatement->execute([

        'title' => 'Có bài đăng mới cần duyệt',

        'message' =>

            $user['full_name']

            . ' vừa đăng tin: '

            . $title,

        'post_id' => $postId

    ]);


    // ======================================
    // 25. HOÀN TẤT GIAO DỊCH
    // ======================================

    $pdo->commit();

    $savedFiles = [];


    // ======================================
    // 26. TRẢ KẾT QUẢ THÀNH CÔNG
    // ======================================

    respond([

        'success' => true,

        'message' =>

            'Đăng tin thành công! '

            . 'Bài đăng đang chờ quản trị viên duyệt.',

        'post_id' => $postId,

        'status' => 'pending'

    ], 201);


// ==========================================
// 27. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $e) {

    // Hủy giao dịch nếu xảy ra lỗi

    if (
        isset($pdo) &&
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    // Xóa các ảnh đã lưu nếu bài đăng thất bại

    foreach ($savedFiles as $file) {

        if (is_file($file)) {

            if (!unlink($file)) {

                error_log(
                    'POST CLEANUP ERROR: ' . $file
                );

            }

        }

    }

    // Ghi lỗi vào nhật ký Apache

    error_log(

        'POST ERROR: '

        . $e->getMessage()

    );

    if ($isApi) {

        respond([

            'success' => false,

            'message' =>

                'Hệ thống đang gặp sự cố. '

                . 'Vui lòng thử lại sau.'

        ], 500);

    }

    http_response_code(500);

    header(
        'Content-Type: text/plain; charset=UTF-8'
    );

    echo 'Không thể tải trang đăng tin.';

}
