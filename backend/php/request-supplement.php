<?php

// ==========================================
// 1. KHỞI TẠO SESSION VÀ HEADER
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');

header('X-Content-Type-Options: nosniff');


// ==========================================
// 2. HÀM PHẢN HỒI API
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

$method = $_SERVER['REQUEST_METHOD'] ?? '';

if (!in_array($method, ['GET', 'POST'], true)) {

    header('Allow: GET, POST');

    fail('Phương thức không hợp lệ.', 405);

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
// 5. KIỂM TRA MÃ YÊU CẦU
// ==========================================

$requestId = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    ['options' => ['min_range' => 1]]

);

if (!$requestId) {

    fail('Mã yêu cầu không hợp lệ.');

}


// ==========================================
// 6. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';

require_once __DIR__
    . '/../../includes/request-supplement.php';

$uploadedPaths = [];

try {

    // ======================================
    // 7. KIỂM TRA TÀI KHOẢN
    // ======================================

    $statement = $pdo->prepare(

        "SELECT id, role, status

         FROM users

         WHERE id = ?

         LIMIT 1"

    );

    $statement->execute([$userId]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (

        !$user

        || $user['status'] !== 'active'

        || $user['role'] !== 'user'

    ) {

        fail('Tài khoản không có quyền thực hiện.', 403);

    }


    // ======================================
    // 8. KIỂM TRA CSRF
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

            fail(

                'Phiên xác thực không hợp lệ hoặc dữ liệu quá lớn.',

                403

            );

        }

    }

    session_write_close();


    // ======================================
    // 9. KIỂM TRA QUYỀN SỞ HỮU YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT post_id

         FROM requests

         WHERE id = ?

         AND requester_id = ?

         LIMIT 1"

    );

    $statement->execute([
        $requestId,
        $userId
    ]);

    $postId = $statement->fetchColumn();

    if (!$postId) {

        fail('Không tìm thấy yêu cầu.', 404);

    }

    $postId = (int) $postId;


    // ======================================
    // 10. GET: KIỂM TRA QUYỀN BỔ SUNG
    // ======================================

    if ($method === 'GET') {

        respond([

            'success' => true,

            'csrf_token' => $csrfToken,

            'permission' => getSupplementPermission(

                $pdo,

                $requestId,

                $userId

            )

        ]);

    }


    // ======================================
    // 11. KIỂM TRA NỘI DUNG BỔ SUNG
    // ======================================

    $note = $_POST['note'] ?? '';

    if (!is_string($note)) {

        fail('Nội dung bổ sung không hợp lệ.');

    }

    $note = trim($note);

    if (mb_strlen($note) > 1000) {

        fail(

            'Nội dung bổ sung không được vượt quá 1000 ký tự.'

        );

    }


    // ======================================
    // 12. KIỂM TRA TỆP BẰNG CHỨNG
    // ======================================

    $files = $_FILES['evidence'] ?? null;

    if (!is_array($files)) {

        fail('Vui lòng chọn tệp bằng chứng.');

    }

    foreach (

        ['name', 'tmp_name', 'error', 'size']

        as $key

    ) {

        if (

            !isset($files[$key])

            || !is_array($files[$key])

        ) {

            fail('Dữ liệu tệp không hợp lệ.');

        }

    }

    if (count($files['name']) > 5) {

        fail('Chỉ được bổ sung tối đa 5 tệp mỗi lần.');

    }

    $allowedMimeTypes = [

        'image/jpeg' => 'jpg',

        'image/png' => 'png',

        'application/pdf' => 'pdf'

    ];

    $maxFileSize = 10 * 1024 * 1024;

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $validFiles = [];

    foreach ($files['name'] as $index => $name) {

        $error = $files['error'][$index] ?? null;

        if ($error === UPLOAD_ERR_NO_FILE) {

            continue;

        }

        if ($error !== UPLOAD_ERR_OK) {

            fail('Có tệp bằng chứng tải lên thất bại.');

        }

        $tmpName = $files['tmp_name'][$index] ?? '';

        if (

            !is_string($name)

            || !is_string($tmpName)

            || !is_uploaded_file($tmpName)

        ) {

            fail('Tệp tải lên không hợp lệ.');

        }

        $size = filesize($tmpName);

        if (

            $size === false

            || $size <= 0

            || $size > $maxFileSize

        ) {

            fail(

                'Mỗi tệp phải có dung lượng từ 1 byte đến 10MB.'

            );

        }

        $mimeType = $finfo->file($tmpName);

        if (!isset($allowedMimeTypes[$mimeType])) {

            fail('Chỉ chấp nhận tệp JPG, PNG hoặc PDF.');

        }

        // Kiểm tra nội dung thực tế của ảnh.
        if ($mimeType !== 'application/pdf') {

            $imageInfo = @getimagesize($tmpName);

            if (

                !$imageInfo

                || ($imageInfo[0] * $imageInfo[1]) > 25000000

            ) {

                fail('Hình ảnh không hợp lệ hoặc quá lớn.');

            }

        }

        $validFiles[] = [

            'tmp_name' => $tmpName,

            'original_name' => mb_substr(

                basename($name),

                0,

                255

            ),

            'mime_type' => $mimeType,

            'extension' => $allowedMimeTypes[$mimeType],

            'file_size' => $size

        ];

    }

    if (!$validFiles) {

        fail('Vui lòng cung cấp ít nhất một tệp bằng chứng.');

    }


    // ======================================
    // 13. KIỂM TRA THƯ MỤC LƯU TRỮ
    // ======================================

    $directory = EVIDENCE_PATH;

    if (

        !is_dir($directory)

        || !is_writable($directory)

    ) {

        fail('Thư mục lưu bằng chứng chưa được cấu hình.', 500);

    }


    // ======================================
    // 14. BẮT ĐẦU TRANSACTION
    // ======================================

    $pdo->beginTransaction();

    // Khóa bài đăng trước.
    $statement = $pdo->prepare(

        "SELECT id, user_id, title

         FROM posts

         WHERE id = ?

         FOR UPDATE"

    );

    $statement->execute([$postId]);

    $post = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$post) {

        $pdo->rollBack();

        fail('Bài đăng không còn tồn tại.', 404);

    }

    // Khóa yêu cầu sau.
    $statement = $pdo->prepare(

        "SELECT id, status

         FROM requests

         WHERE id = ?

         AND post_id = ?

         AND requester_id = ?

         FOR UPDATE"

    );

    $statement->execute([

        $requestId,

        $postId,

        $userId

    ]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$request) {

        $pdo->rollBack();

        fail('Không tìm thấy yêu cầu.', 404);

    }


    // ======================================
    // 15. KIỂM TRA LẠI QUYỀN BỔ SUNG
    // ======================================

    $permission = getSupplementPermission(

        $pdo,

        $requestId,

        $userId

    );

    if (!$permission['allowed']) {

        $pdo->rollBack();

        fail(

            'Yêu cầu không còn đủ điều kiện bổ sung bằng chứng.',

            409

        );

    }

    // Ngăn gửi nhầm cho thông báo mới hơn.
    $notificationId = filter_var(

        $_POST['notification_id'] ?? null,

        FILTER_VALIDATE_INT

    );

    if (

        !$notificationId

        || $notificationId !== $permission['notification_id']

    ) {

        $pdo->rollBack();

        fail('Thông tin xác minh đã thay đổi. Vui lòng tải lại.', 409);

    }


    // ======================================
    // 16. LƯU TỆP BẰNG CHỨNG
    // ======================================

    $insertEvidence = $pdo->prepare(

        "INSERT INTO request_evidence (

            request_id,

            uploaded_by,

            file_path,

            original_name,

            mime_type,

            file_size,

            description,

            created_at

        ) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"

    );

    foreach ($validFiles as $file) {

        $fileName = bin2hex(random_bytes(24))

            . '.'

            . $file['extension'];

        $destination = $directory . '/' . $fileName;

        if (!move_uploaded_file(

            $file['tmp_name'],

            $destination

        )) {

            throw new RuntimeException(

                'Không thể lưu tệp bằng chứng.'

            );

        }

        $uploadedPaths[] = $destination;

        if (!chmod($destination, 0600)) {

            throw new RuntimeException(

                'Không thể thiết lập quyền bảo vệ tệp.'

            );

        }

        $insertEvidence->execute([

            $requestId,

            $userId,

            $fileName,

            $file['original_name'],

            $file['mime_type'],

            $file['file_size'],

            $note

        ]);

    }


    // ======================================
    // 17. LƯU LỊCH SỬ XỬ LÝ
    // ======================================

    $historyNote =

        '[supplement:' . $notificationId . '] '

        . 'Đã bổ sung '

        . count($validFiles)

        . ' tệp bằng chứng.';

    if ($note !== '') {

        $historyNote .= ' Nội dung: ' . $note;

    }

    $statement = $pdo->prepare(

        "INSERT INTO request_history (

            request_id,

            actor_id,

            action,

            old_status,

            new_status,

            note,

            created_at

        ) VALUES (?, ?, ?, ?, ?, ?, NOW())"

    );

    $statement->execute([

        $requestId,

        $userId,

        'supplement_evidence',

        $request['status'],

        $request['status'],

        $historyNote

    ]);


    // ======================================
    // 18. CẬP NHẬT THỜI GIAN XỬ LÝ
    // ======================================

    $statement = $pdo->prepare(

        "UPDATE requests

         SET updated_at = NOW()

         WHERE id = ?"

    );

    $statement->execute([$requestId]);


    // ======================================
    // 19. GỬI THÔNG BÁO
    // ======================================

    $recipients = [

        (int) $post['user_id']

    ];

    // Thông báo cho Admin đang hoạt động.
    $statement = $pdo->query(

        "SELECT id

         FROM users

         WHERE role = 'admin'

         AND status = 'active'"

    );

    foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {

        $recipients[] = (int) $id;

    }

    $recipients = array_unique($recipients);

    $insertNotification = $pdo->prepare(

        "INSERT INTO notifications (

            user_id,

            title,

            message,

            notification_type,

            post_id,

            request_id,

            is_read,

            created_at

        ) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())"

    );

    foreach ($recipients as $recipientId) {

        if ($recipientId === $userId) {

            continue;

        }

        $insertNotification->execute([

            $recipientId,

            'Đã bổ sung bằng chứng',

            'Người yêu cầu đã bổ sung bằng chứng cho đồ vật "'

                . $post['title']

                . '". Vui lòng kiểm tra lại.',

            'system',

            $postId,

            $requestId

        ]);

    }


    // ======================================
    // 20. HOÀN TẤT TRANSACTION
    // ======================================

    $pdo->commit();

    respond([

        'success' => true,

        'message' => 'Bổ sung bằng chứng thành công.',

        'request_id' => $requestId,

        'uploaded_count' => count($validFiles)

    ]);

} catch (Throwable $error) {

    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    // Xóa tệp đã lưu nếu transaction thất bại.
    foreach ($uploadedPaths as $path) {

        if (is_file($path)) {

            @unlink($path);

        }

    }

    error_log(

        'REQUEST_SUPPLEMENT_ERROR: '

        . $error->getMessage()

    );

    fail(

        'Không thể bổ sung bằng chứng. Vui lòng thử lại.',

        500

    );

}