<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

header('Cache-Control: private, no-store');

header('X-Content-Type-Options: nosniff');

header('X-Frame-Options: DENY');

header('Referrer-Policy: no-referrer');

header("Content-Security-Policy: default-src 'none'; sandbox");


// ==========================================
// 2. HÀM TRẢ VỀ LỖI
// ==========================================

function evidenceError(

    string $message,

    int $status = 400

): void {

    http_response_code($status);

    header('Content-Type: text/plain; charset=UTF-8');

    echo $message;

    exit;
}


// ==========================================
// 3. KIỂM TRA PHƯƠNG THỨC
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {

    evidenceError(

        'Phương thức không được hỗ trợ.',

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

    evidenceError('Bạn cần đăng nhập.', 401);

}


// ==========================================
// 5. KIỂM TRA ID BẰNG CHỨNG
// ==========================================

$evidenceId = filter_var(

    $_GET['id'] ?? null,

    FILTER_VALIDATE_INT,

    ['options' => ['min_range' => 1]]

);

if (!$evidenceId) {

    evidenceError('Mã bằng chứng không hợp lệ.');

}


// ==========================================
// 6. KẾT NỐI DATABASE
// ==========================================

require_once __DIR__ . '/../../config/database.php';


// ==========================================
// 7. THƯ MỤC LƯU BẰNG CHỨNG
// ==========================================

$evidenceDirectory =

    '/Applications/XAMPP/xamppfiles/private/'

    . 'campus_lost_found/evidence';


// ==========================================
// 8. XỬ LÝ CHÍNH
// ==========================================

try {

    // Kiểm tra tài khoản.

    $statement = $pdo->prepare(

        "SELECT id, role, status

         FROM users

         WHERE id = ?

         LIMIT 1"

    );

    $statement->execute([$userId]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['status'] !== 'active') {

        evidenceError(

            'Tài khoản không còn hoạt động.',

            401

        );

    }

    session_write_close();


    // ======================================
    // 9. LẤY THÔNG TIN BẰNG CHỨNG
    // ======================================

    $statement = $pdo->prepare(

        "SELECT

            e.id,

            e.file_path,

            e.original_name,

            e.mime_type,

            e.file_size,

            r.requester_id,

            p.user_id AS owner_id

         FROM request_evidence e

         INNER JOIN requests r

            ON r.id = e.request_id

         INNER JOIN posts p

            ON p.id = r.post_id

         WHERE e.id = ?

         LIMIT 1"

    );

    $statement->execute([$evidenceId]);

    $evidence = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$evidence) {

        evidenceError('Không tìm thấy bằng chứng.', 404);

    }


    // ======================================
    // 10. KIỂM TRA QUYỀN TRUY CẬP
    // ======================================

    $isAdmin = $user['role'] === 'admin';

    $isRequester =

        $user['role'] === 'user'

        && (int) $evidence['requester_id'] === $userId;

    $isOwner =

        $user['role'] === 'user'

        && (int) $evidence['owner_id'] === $userId;

    if (!$isAdmin && !$isRequester && !$isOwner) {

        evidenceError('Không tìm thấy bằng chứng.', 404);

    }


    // ======================================
    // 11. KIỂM TRA TÊN TỆP
    // ======================================

    $filename = $evidence['file_path'];

    if (!preg_match(

        '/^[a-f0-9]{48}\.(jpg|jpeg|png|webp|pdf)$/iD',

        $filename

    )) {

        evidenceError('Đường dẫn tệp không hợp lệ.', 404);

    }


    // ======================================
    // 12. KIỂM TRA ĐƯỜNG DẪN THỰC
    // ======================================

    $baseDirectory = realpath($evidenceDirectory);

    if ($baseDirectory === false) {

        evidenceError('Không tìm thấy tệp bằng chứng.', 404);

    }

    $filePath = realpath(

        $baseDirectory . DIRECTORY_SEPARATOR . $filename

    );

    if (

        $filePath === false

        || dirname($filePath) !== $baseDirectory

        || !is_file($filePath)

        || !is_readable($filePath)

    ) {

        evidenceError('Không tìm thấy tệp bằng chứng.', 404);

    }


    // ======================================
    // 13. KIỂM TRA MIME TYPE
    // ======================================

    $allowedTypes = [

        'image/jpeg',

        'image/png',

        'image/webp',

        'application/pdf'

    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $actualMime = $finfo->file($filePath);

    if (

        !in_array($actualMime, $allowedTypes, true)

        || $actualMime !== $evidence['mime_type']

    ) {

        evidenceError('Định dạng tệp không hợp lệ.', 415);

    }


    // ======================================
    // 14. CHUẨN BỊ TÊN TỆP HIỂN THỊ
    // ======================================

    $originalName = basename(

        str_replace(

            '\\',

            '/',

            $evidence['original_name']

        )

    );

    $originalName = preg_replace(

        '/[\x00-\x1F\x7F]/',

        '',

        $originalName

    );

    if ($originalName === '') {

        $originalName = $filename;

    }

    $disposition = $actualMime === 'application/pdf'

        ? 'attachment'

        : 'inline';


    // ======================================
    // 15. TRẢ VỀ NỘI DUNG TỆP
    // ======================================

    header('Content-Type: ' . $actualMime);

    header('Content-Length: ' . filesize($filePath));

    header(

        'Content-Disposition: '

        . $disposition

        . '; filename="' . $filename . '"'

        . "; filename*=UTF-8''"

        . rawurlencode($originalName)

    );

    readfile($filePath);

    exit;


// ==========================================
// 16. XỬ LÝ LỖI
// ==========================================

} catch (Throwable $error) {

    error_log(

        'REQUEST_EVIDENCE: ' . $error->getMessage()

    );

    evidenceError(

        'Không thể mở tệp bằng chứng.',

        500

    );

}