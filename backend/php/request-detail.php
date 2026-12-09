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


// Hàm trả về thông báo lỗi

function fail(string $message, int $status = 400): void
{

    respond([

        'success' => false,

        'message' => $message

    ], $status);

}


// ==========================================
// 3. KIỂM TRA PHƯƠNG THỨC HTTP
// ==========================================

$method = $_SERVER['REQUEST_METHOD'];


// File này chỉ thực hiện lấy dữ liệu.
// Không xử lý cập nhật liên hệ hoặc trao trả.
// Các nghiệp vụ đó được chuyển sang handover.php.

if ($method !== 'GET') {

    header('Allow: GET');

    fail(

        'Vui lòng thực hiện thao tác tại trang trao trả đồ vật.',

        405

    );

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
// 6. KẾT NỐI CƠ SỞ DỮ LIỆU
// ==========================================

require_once __DIR__ . '/../../config/database.php';


// Thư mục lưu bằng chứng riêng tư.
// Không nằm trong thư mục htdocs.

$evidenceDirectory =

    '/Applications/XAMPP/xamppfiles/private/campus_lost_found/evidence';


// ==========================================
// 7. KIỂM TRA TÀI KHOẢN
// ==========================================

try {

    $statement = $pdo->prepare(

        "SELECT

            id,

            full_name,

            role,

            status

         FROM users

         WHERE id = ?

         LIMIT 1"

    );

    $statement->execute([$userId]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);


    // Kiểm tra tài khoản còn hoạt động

    if (!$user || $user['status'] !== 'active') {

        fail('Tài khoản không còn hoạt động.', 401);

    }


    // Chỉ sinh viên được truy cập chức năng này

    if ($user['role'] !== 'user') {

        fail('Bạn không có quyền truy cập.', 403);

    }


    // ======================================
    // 8. KHỞI TẠO CSRF TOKEN
    // ======================================

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =

            bin2hex(random_bytes(32));

    }

    $csrfToken = $_SESSION['csrf_token'];


    // Giải phóng khóa session

    session_write_close();


    // ======================================
    // 9. KIỂM TRA QUYỀN TRUY CẬP YÊU CẦU
    // ======================================

    // Người dùng chỉ được xem chi tiết
    // những yêu cầu do chính mình gửi.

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


    // Không tìm thấy hoặc không có quyền truy cập

    if (!$postId) {

        fail('Không tìm thấy yêu cầu của bạn.', 404);

    }

    $postId = (int) $postId;


    // ======================================
    // 10. XEM BẰNG CHỨNG RIÊNG TƯ
    // ======================================

    if (($_GET['action'] ?? '') === 'evidence') {


        // Kiểm tra mã bằng chứng

        $evidenceId = filter_var(

            $_GET['evidence_id'] ?? null,

            FILTER_VALIDATE_INT,

            ['options' => ['min_range' => 1]]

        );

        if (!$evidenceId) {

            fail('Mã bằng chứng không hợp lệ.');

        }


        // Lấy bằng chứng thuộc yêu cầu của người dùng

        $statement = $pdo->prepare(

            "SELECT

                e.file_path,

                e.mime_type

             FROM request_evidence e

             INNER JOIN requests r

                ON r.id = e.request_id

             WHERE e.id = ?

             AND e.request_id = ?

             AND r.requester_id = ?

             LIMIT 1"

        );

        $statement->execute([

            $evidenceId,

            $requestId,

            $userId

        ]);

        $evidence = $statement->fetch(PDO::FETCH_ASSOC);


        if (!$evidence) {

            fail('Không tìm thấy bằng chứng.', 404);

        }


        // ==================================
        // KIỂM TRA TÊN TỆP
        // ==================================

        $fileName = $evidence['file_path'];


        // Chỉ cho phép tên tệp được hệ thống tạo.
        // Ngăn truy cập ra ngoài thư mục bằng chứng.

        if (!preg_match(

            '/^[a-f0-9]{48}\.(jpg|png|webp|pdf)$/D',

            $fileName

        )) {

            fail('Tệp bằng chứng không hợp lệ.', 404);

        }


        // Xác định đường dẫn tệp

        $filePath =

            $evidenceDirectory . '/' . $fileName;


        // Các định dạng hình ảnh được hỗ trợ

        $allowedMimeTypes = [

            'image/jpeg',

            'image/png',

            'image/webp',
            'application/pdf'

        ];


        // Kiểm tra tệp có tồn tại hay không

        if (

            !is_file($filePath)

            || !is_readable($filePath)

            || !in_array(

                $evidence['mime_type'],

                $allowedMimeTypes,

                true

            )

        ) {

            fail('Không thể đọc bằng chứng.', 404);

        }


        // Kiểm tra định dạng thực tế của tệp

        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $actualMimeType = $finfo->file($filePath);

        if ($actualMimeType !== $evidence['mime_type']) {

            fail('Định dạng bằng chứng không hợp lệ.', 404);

        }


        // Trả hình ảnh về trình duyệt

        header(

            'Content-Type: ' . $actualMimeType

        );

        $disposition = $actualMimeType === 'application/pdf'

            ? 'attachment'

            : 'inline';

        header('Content-Disposition: ' . $disposition);

        header(

            'Content-Length: ' . filesize($filePath)

        );

        readfile($filePath);

        exit;

    }


    // ======================================
    // 11. LẤY CHI TIẾT YÊU CẦU
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            r.id,

            r.post_id,

            r.request_type,

            r.status,

            r.identification_details,

            r.message,

            r.response_message,

            r.requester_contact_consent,

            r.owner_contact_consent,

            r.requester_handover_confirmed,

            r.owner_handover_confirmed,

            r.created_at,

            r.confirmed_at,

            r.completed_at,

            p.title,

            p.location,

            p.event_time,

            p.status AS post_status,

            p.approved_at,

            p.is_hidden,

            p.deleted_at,

            u.full_name AS owner_name,

            u.status AS owner_status,

            (

                SELECT pi.image_path

                FROM post_images pi

                WHERE pi.post_id = p.id

                ORDER BY pi.sort_order ASC, pi.id ASC

                LIMIT 1

            ) AS image_path

         FROM requests r

         INNER JOIN posts p

            ON p.id = r.post_id

         INNER JOIN users u

            ON u.id = p.user_id

         WHERE r.id = ?

         AND r.requester_id = ?

         LIMIT 1"

    );

    $statement->execute([

        $requestId,

        $userId

    ]);

    $request = $statement->fetch(PDO::FETCH_ASSOC);


    if (!$request) {

        fail('Không tìm thấy yêu cầu.', 404);

    }


    // ======================================
    // 12. KIỂM TRA TRẠNG THÁI BÀI ĐĂNG
    // ======================================

    // Chỉ hiển thị hình ảnh và đường dẫn bài đăng
    // khi bài đăng vẫn được công khai.

    $postPublic =

        (int) $request['is_hidden'] === 0

        && $request['deleted_at'] === null

        && $request['approved_at'] !== null

        && $request['owner_status'] === 'active'

        && in_array(

            $request['post_status'],

            [

                'searching',

                'finding_owner',

                'returned'

            ],

            true

        );


    // ======================================
    // 13. KIỂM TRA TRANH CHẤP
    // ======================================

    // Nếu đồ vật có yêu cầu đang tranh chấp,
    // việc trao trả phải tạm thời dừng lại.

    $statement = $pdo->prepare(

        "SELECT id

         FROM requests

         WHERE post_id = ?

         AND status = 'disputed'

         LIMIT 1"

    );

    $statement->execute([$postId]);

    $hasDispute =

        $statement->fetchColumn() !== false;


    // ======================================
    // 14. KIỂM TRA ĐIỀU KIỆN TRAO TRẢ
    // ======================================

    // Các điều kiện này chỉ phục vụ hiển thị.
    // handover.php sẽ kiểm tra lại khi thực hiện
    // bất kỳ thao tác cập nhật nào.

    $canContact =

        $request['status'] === 'confirmed'

        && $postPublic

        && !$hasDispute

        && in_array(

            $request['post_status'],

            [

                'searching',

                'finding_owner'

            ],

            true

        );


    $canHandover =

        $canContact

        && (int) $request['requester_handover_confirmed'] === 0;


    // Không lấy email hoặc số điện thoại tại đây.
    // Thông tin liên hệ chỉ được cung cấp bởi
    // handover.php khi đủ điều kiện.

    $contact = null;


    // ======================================
    // 15. LẤY DANH SÁCH BẰNG CHỨNG
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            id,

            original_name,

            mime_type,

            file_size,

            created_at

         FROM request_evidence

         WHERE request_id = ?

         ORDER BY id ASC"

    );

    $statement->execute([$requestId]);

    $evidence = $statement->fetchAll(PDO::FETCH_ASSOC);


    // ======================================
    // 16. TRẢ DỮ LIỆU VỀ JAVASCRIPT
    // ======================================

    respond([

        'success' => true,

        'csrf_token' => $csrfToken,

        'request' => [


            // Mã yêu cầu và bài đăng

            'id' => (int) $request['id'],

            'post_id' => (int) $request['post_id'],


            // Thông tin đồ vật

            'title' => $request['title'],

            'location' => $request['location'],

            'event_time' => $request['event_time'],


            // Loại và trạng thái yêu cầu

            'request_type' => $request['request_type'],

            'status' => $request['status'],


            // Thông tin xác minh

            'identification_details' =>

                $request['identification_details'],

            'message' => $request['message'],

            'response_message' =>

                $request['response_message'],


            // Các mốc thời gian

            'created_at' => $request['created_at'],

            'confirmed_at' => $request['confirmed_at'],

            'completed_at' => $request['completed_at'],


            // Thông tin người đăng

            'owner_name' => $request['owner_name'],


            // Hình ảnh đồ vật

            'image_path' => $postPublic

                ? $request['image_path']

                : null,


            // Trạng thái công khai bài đăng

            'post_public' => $postPublic,


            // Trạng thái đồng ý chia sẻ liên hệ

            'requester_contact_consent' =>

                (bool) $request['requester_contact_consent'],

            'owner_contact_consent' =>

                (bool) $request['owner_contact_consent'],


            // Trạng thái xác nhận bàn giao

            'requester_handover_confirmed' =>

                (bool) $request['requester_handover_confirmed'],

            'owner_handover_confirmed' =>

                (bool) $request['owner_handover_confirmed'],


            // Trạng thái tranh chấp

            'has_dispute' => $hasDispute,


            // Điều kiện thực hiện chức năng

            'can_contact' => $canContact,

            'can_handover' => $canHandover,


            // Không cung cấp thông tin liên hệ
            // thông qua API chi tiết yêu cầu

            'contact' => $contact

        ],


        // Danh sách bằng chứng xác minh

        'evidence' => $evidence

    ]);


// ==========================================
// 17. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $error) {


    // Ghi lỗi vào nhật ký máy chủ

    error_log(

        'REQUEST_DETAIL: ' . $error->getMessage()

    );


    // Không hiển thị lỗi cơ sở dữ liệu
    // trực tiếp cho người dùng.

    fail(

        'Không thể tải chi tiết yêu cầu. Vui lòng thử lại.',

        500

    );

}