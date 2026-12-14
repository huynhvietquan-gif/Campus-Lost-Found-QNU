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
// CHUYỂN ĐỔI DUNG LƯỢNG PHP SANG BYTE
// ==========================================

function iniSizeToBytes(string $value): int
{
    $value = trim($value);

    if ($value === '') {
        return 0;
    }

    $unit = strtolower(substr($value, -1));
    $number = (float) $value;

    switch ($unit) {

        case 'g':
            return (int) ($number * 1024 * 1024 * 1024);

        case 'm':
            return (int) ($number * 1024 * 1024);

        case 'k':
            return (int) ($number * 1024);

        default:
            return (int) $number;

    }
}
// ==========================================
// PHÂN LOẠI LỖI TẢI TỆP BẰNG CHỨNG
// ==========================================

function evidenceUploadError(int $error): string
{
    switch ($error) {

        case UPLOAD_ERR_INI_SIZE:

            return 'Dung lượng tệp vượt quá giới hạn '
                . 'tải lên của máy chủ ('
                . ini_get('upload_max_filesize')
                . ').';

        case UPLOAD_ERR_FORM_SIZE:

            return 'Dung lượng tệp vượt quá giới hạn '
                . 'cho phép của biểu mẫu.';

        case UPLOAD_ERR_PARTIAL:

            return 'Tệp chưa được tải lên hoàn chỉnh. '
                . 'Vui lòng kiểm tra kết nối và thử lại.';

        case UPLOAD_ERR_NO_FILE:

            return 'Chưa chọn tệp bằng chứng.';

        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:

            error_log(
                'REQUEST_CREATE_UPLOAD_ERROR: ' . $error
            );

            return 'Máy chủ chưa thể tiếp nhận tệp. '
                . 'Vui lòng thử lại hoặc liên hệ quản trị viên.';

        default:

            return 'Đã xảy ra lỗi khi tải tệp bằng chứng.';

    }
}
//===================================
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
// KIỂM TRA GIỚI HẠN DUNG LƯỢNG POST
// ==========================================

if ($method === 'POST') {

    $postMaxSize = iniSizeToBytes(
        (string) ini_get('post_max_size')
    );

    $contentLength = (int) (
        $_SERVER['CONTENT_LENGTH'] ?? 0
    );

    if (
        $postMaxSize > 0
        && $contentLength > $postMaxSize
    ) {

        fail(
            'Tổng dung lượng dữ liệu gửi lên vượt quá '
            . 'giới hạn của máy chủ ('
            . ini_get('post_max_size')
            . '). Vui lòng giảm dung lượng bằng chứng '
            . 'và thử lại.',
            413
        );

    }

}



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
// 7. CẤU HÌNH BẰNG CHỨNG
// ==========================================

$evidenceDirectory = EVIDENCE_PATH;

$uploadedPaths = [];
$requestType = '';


// ==========================================
// 8. KIỂM TRA TÀI KHOẢN
// ==========================================

try {

    $statement = $pdo->prepare(

        "SELECT id, full_name, student_code,
                email, role, status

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

        fail('Bạn không có quyền gửi yêu cầu.', 403);

    }


    // ======================================
    // 9. KHỞI TẠO CSRF TOKEN
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));

    }

    $csrfToken = $_SESSION['csrf_token'];


    // ======================================
    // 10. KIỂM TRA CSRF KHI GỬI
    // ======================================

    if ($method === 'POST') {

        $submittedToken =
            $_POST['csrf_token'] ?? '';

        if (

            !is_string($submittedToken)

            || !hash_equals(
                $csrfToken,
                $submittedToken
            )

        ) {

            fail(
                'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.',
                403
            );

        }

    }

    session_write_close();


    // ======================================
    // 11. LẤY THÔNG TIN BÀI ĐĂNG
    // ======================================

    $sql = "

        SELECT

            p.id,

            p.user_id,

            p.title,

            p.post_type,

            p.status,

            p.location,

            p.event_time,

            p.approved_at,

            p.is_hidden,

            p.deleted_at,

            u.full_name AS owner_name,

            u.status AS owner_status,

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

        WHERE p.id = ?

        LIMIT 1

    ";


    // Khóa bài đăng trong transaction khi gửi.
    // Ngăn hai yêu cầu trùng được tạo đồng thời.

    if ($method === 'POST') {

        $pdo->beginTransaction();

        $sql .= " FOR UPDATE";

    }

    $statement = $pdo->prepare($sql);

    $statement->execute([$postId]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);


    // ======================================
    // 12. KIỂM TRA ĐIỀU KIỆN BÀI ĐĂNG
    // ======================================

    if (

        !$post

        || (int) $post['is_hidden'] === 1

        || $post['deleted_at'] !== null

        || $post['approved_at'] === null

        || $post['owner_status'] !== 'active'

    ) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        fail(
            'Bài đăng không tồn tại hoặc chưa được công khai.',
            404
        );

    }

    if ((int) $post['user_id'] === (int) $userId) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        fail(
            'Bạn không thể gửi yêu cầu cho bài đăng của chính mình.',
            403
        );

    }


    // ======================================
    // 13. XÁC ĐỊNH LOẠI YÊU CẦU
    // ======================================

    if (

        $post['post_type'] === 'found'

        && $post['status'] === 'finding_owner'

    ) {

        $requestType = 'claim';

    } elseif (

        $post['post_type'] === 'lost'

        && $post['status'] === 'searching'

    ) {

        $requestType = 'return';

    } else {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        fail(
            'Bài đăng hiện không tiếp nhận yêu cầu mới.',
            409
        );

    }


    // ======================================
    // 14. KIỂM TRA YÊU CẦU TRÙNG
    // ======================================

    // Kiểm tra yêu cầu chưa hoàn tất của người dùng
    $duplicateSql = "

        SELECT id, status

        FROM requests

        WHERE post_id = ?

        AND requester_id = ?

        AND status IN (
            'processing',
            'confirmed',
            'disputed'
        )

        ORDER BY id DESC

        LIMIT 1

    ";

    // Đọc dữ liệu hiện tại trong transaction khi gửi yêu cầu
    if ($method === 'POST') {

        $duplicateSql .= " FOR UPDATE";

    }

    $duplicateStatement = $pdo->prepare($duplicateSql);
    $duplicateStatement->execute([

        $postId,

        $userId

    ]);

    $existingRequest = $duplicateStatement->fetch(
    PDO::FETCH_ASSOC
);

    if ($existingRequest) {

        if ($pdo->inTransaction()) {

            $pdo->rollBack();

        }

        // Xác định thông báo theo trạng thái yêu cầu
        switch ($existingRequest['status']) {

            case 'processing':

                $duplicateMessage =
                    'Bạn đã có yêu cầu đang xử lý đối với đồ vật này. '
                    . 'Vui lòng theo dõi tại mục Yêu cầu của tôi.';

                break;

            case 'confirmed':

                $duplicateMessage =
                    'Yêu cầu của bạn đã được xác nhận. '
                    . 'Vui lòng tiếp tục thực hiện quy trình trao trả.';

                break;

            case 'disputed':

                $duplicateMessage =
                    'Yêu cầu của bạn đang trong quá trình tranh chấp. '
                    . 'Vui lòng chờ kết quả xử lý.';

                break;

            default:

                $duplicateMessage =
                    'Bạn đã có yêu cầu chưa hoàn tất '
                    . 'đối với đồ vật này.';

        }

        respond([

            'success' => false,

            'code' => 'DUPLICATE_REQUEST',

            'message' => $duplicateMessage,

            'request_id' => (int) $existingRequest['id'],

            'request_status' => $existingRequest['status']

        ], 409);

    }


    // ======================================
    // 15. GET: TẢI DỮ LIỆU BIỂU MẪU
    // ======================================

    if ($method === 'GET') {

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'request_type' => $requestType,

            'user' => [

                'full_name' => $user['full_name'],

                'student_code' => $user['student_code'],

                'email' => $user['email']

            ],

            'post' => [

                'id' => (int) $post['id'],

                'title' => $post['title'],

                'location' => $post['location'],

                'event_time' => $post['event_time'],

                'status' => $post['status'],

                'owner_name' => $post['owner_name'],

                'image_path' => $post['image_path']

            ]

        ]);

    }


    // ======================================
    // 16. POST: KIỂM TRA DỮ LIỆU
    // ======================================

    $details = $_POST['identification_details'] ?? '';

    $message = $_POST['message'] ?? '';

    if (!is_string($details) || !is_string($message)) {

        throw new InvalidArgumentException(
            'Dữ liệu gửi lên không hợp lệ.'
        );

    }

    $details = trim($details);

    $message = trim($message);

    if (

        mb_strlen($details) < 10

        || mb_strlen($details) > 1000

    ) {

        throw new InvalidArgumentException(

            'Đặc điểm nhận dạng phải từ 10 đến 1000 ký tự.'

        );

    }


    if (mb_strlen($message) > 500) {

        throw new InvalidArgumentException(

            'Lời nhắn không được vượt quá 500 ký tự.'

        );

    }


    // ======================================
    // 17. KIỂM TRA FILE BẰNG CHỨNG
    // ======================================

    $files = $_FILES['evidence'] ?? null;

    $validFiles = [];

    $allowedMimeTypes = [

        'image/jpeg' => 'jpg',

        'image/png' => 'png',

        'application/pdf' => 'pdf'

    ];

    if ($files !== null) {

        foreach (['name', 'tmp_name', 'error', 'size'] as $key) {

            if (!isset($files[$key]) || !is_array($files[$key])) {

                throw new InvalidArgumentException(
                    'Dữ liệu bằng chứng không hợp lệ.'
                );

            }

        }

        if (count($files['name']) > 5) {

            throw new InvalidArgumentException(
                'Chỉ được tải lên tối đa 5 tệp bằng chứng.'
            );

        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($files['name'] as $index => $name) {

            $error = $files['error'][$index] ?? null;

            if ($error === UPLOAD_ERR_NO_FILE) {

                continue;

            }

            if ($error !== UPLOAD_ERR_OK) {

                $fileLabel = is_string($name)
                    ? mb_substr(basename($name), 0, 100)
                    : 'Không xác định';

                $errorMessage = evidenceUploadError(
                    is_int($error) ? $error : -1
                );

                throw new InvalidArgumentException(
                    'Tệp "' . $fileLabel . '": ' . $errorMessage
                );

            }

            $tmpName = $files['tmp_name'][$index] ?? '';

            if (

                !is_string($tmpName)

                || !is_uploaded_file($tmpName)

                || !is_string($name)

            ) {

                throw new InvalidArgumentException(
                    'Tệp tải lên không hợp lệ.'
                );

            }

            // ==========================================
// KIỂM TRA DUNG LƯỢNG THỰC TẾ CỦA TỆP
// ==========================================

            $size = filesize($tmpName);

            $fileLabel = mb_substr(
                basename($name),
                0,
                100
            );

            $maxEvidenceSize = 10 * 1024 * 1024;

            // Không thể xác định dung lượng
            if ($size === false) {

                throw new InvalidArgumentException(
                    'Không thể xác định dung lượng tệp "'
                    . $fileLabel . '".'
                );

            }

            // Không chấp nhận tệp rỗng
            if ($size <= 0) {

                throw new InvalidArgumentException(
                    'Tệp "' . $fileLabel
                    . '" không có dữ liệu.'
                );

            }

            // Kiểm tra giới hạn dung lượng
            if ($size > $maxEvidenceSize) {

                throw new InvalidArgumentException(
                    'Tệp "' . $fileLabel
                    . '" vượt quá dung lượng cho phép 10MB.'
                );

            }

            // Xác định định dạng thực tế của tệp
            $mime = $finfo->file($tmpName);

            if (!isset($allowedMimeTypes[$mime])) {

                throw new InvalidArgumentException(

                    'Chỉ chấp nhận tệp JPG, PNG hoặc PDF.'

                );

            }


            // Chỉ kiểm tra kích thước đối với hình ảnh
            if ($mime !== 'application/pdf') {

                $imageInfo = @getimagesize($tmpName);

                if (

                    !$imageInfo

                    || $imageInfo[0] * $imageInfo[1] > 25000000

                ) {

                    throw new InvalidArgumentException(

                        'Hình ảnh không hợp lệ hoặc có kích thước quá lớn.'

                    );

                }

            }

            $validFiles[] = [

                'tmp_name' => $tmpName,

                'original_name' => mb_substr(
                    basename($name),
                    0,
                    255
                ),

                'mime_type' => $mime,

                'extension' => $allowedMimeTypes[$mime],

                'file_size' => $size

            ];

        }

    }


            // ======================================
        // 18. KIỂM TRA BẰNG CHỨNG BẮT BUỘC
        // ======================================

        if (count($validFiles) === 0) {

            throw new InvalidArgumentException(

                $requestType === 'claim'

                    ? 'Vui lòng cung cấp bằng chứng sở hữu.'

                    : 'Vui lòng cung cấp bằng chứng về đồ vật đã nhặt được.'

            );

        }


    // ======================================
    // 19. LƯU YÊU CẦU
    // ======================================

    $insertRequest = $pdo->prepare(

        "INSERT INTO requests (

            post_id,

            requester_id,

            request_type,

            identification_details,

            message,

            status

        ) VALUES (?, ?, ?, ?, ?, 'processing')"

    );

    $insertRequest->execute([

        $postId,

        $userId,

        $requestType,

        $details,

        $message !== '' ? $message : null

    ]);

    $requestId = (int) $pdo->lastInsertId();


    // ======================================
    // 20. LƯU HÌNH ẢNH BẰNG CHỨNG
    // ======================================

    if (count($validFiles) > 0) {

        if (

            !is_dir($evidenceDirectory)

            || !is_writable($evidenceDirectory)

        ) {

            throw new RuntimeException(

                'Thư mục lưu bằng chứng chưa được cấu hình.'

            );

        }

        $insertEvidence = $pdo->prepare(

            "INSERT INTO request_evidence (

                request_id,

                uploaded_by,

                file_path,

                original_name,

                mime_type,

                file_size

            ) VALUES (?, ?, ?, ?, ?, ?)"

        );

        foreach ($validFiles as $file) {

            $fileName =

                bin2hex(random_bytes(24))

                . '.'

                . $file['extension'];

            $destination =

                $evidenceDirectory . '/' . $fileName;

            if (!move_uploaded_file(

                $file['tmp_name'],

                $destination

            )) {

                throw new RuntimeException(
                    'Không thể lưu ảnh bằng chứng.'
                );

            }

            $uploadedPaths[] = $destination;

            if (!chmod($destination, 0600)) {

                throw new RuntimeException(
                    'Không thể thiết lập quyền bảo mật cho ảnh.'
                );

            }

            $insertEvidence->execute([

                $requestId,

                $userId,

                $fileName,

                $file['original_name'],

                $file['mime_type'],

                $file['file_size']

            ]);

        }

    }


    // ======================================
    // 21. LƯU LỊCH SỬ XỬ LÝ
    // ======================================

    $historyStatement = $pdo->prepare(

        "INSERT INTO request_history (

            request_id,

            actor_id,

            action,

            old_status,

            new_status,

            note

        ) VALUES (?, ?, 'create', NULL, 'processing', ?)"

    );

    $historyStatement->execute([

        $requestId,

        $userId,

        'Người dùng gửi yêu cầu mới.'

    ]);


    // ======================================
    // 22. GỬI THÔNG BÁO CHO NGƯỜI ĐĂNG
    // ======================================

    if ($requestType === 'claim') {

        $notificationTitle = 'Yêu cầu nhận lại đồ mới';

        $notificationMessage =

            $user['full_name']

            . ' đã gửi yêu cầu nhận lại đồ vật "'

            . $post['title']

            . '". Vui lòng kiểm tra thông tin xác minh.';

        $successMessage =
            'Gửi yêu cầu nhận lại thành công';

    } else {

        $notificationTitle = 'Yêu cầu hoàn trả đồ mới';

        $notificationMessage =

            $user['full_name']

            . ' thông báo đã nhặt được đồ vật "'

            . $post['title']

            . '". Vui lòng kiểm tra thông tin xác minh.';

        $successMessage =
            'Gửi yêu cầu trả đồ thành công';

    }

    $notificationStatement = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id,

            request_id,

            is_read

        ) VALUES (?, ?, ?, 'new_request', ?, ?, 0)"

    );

    $notificationStatement->execute([

        $post['user_id'],

        $notificationTitle,

        $notificationMessage,

        $postId,

        $requestId

    ]);


    // ======================================
    // 23. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'request_id' => $requestId,

        'message' => $successMessage

    ], 201);


// ==========================================
// 24. XỬ LÝ LỖI DỮ LIỆU
// ==========================================

} catch (InvalidArgumentException $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    foreach ($uploadedPaths as $path) {

        if (is_file($path)) {

            @unlink($path);

        }

    }

    fail($error->getMessage(), 422);


// ==========================================
// 25. XỬ LÝ LỖI HỆ THỐNG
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

        'REQUEST_CREATE: ' . $error->getMessage()

    );

    fail(

        'Không thể gửi yêu cầu. Vui lòng thử lại.',

        500

    );

}