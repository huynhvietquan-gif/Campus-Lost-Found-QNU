<?php

// ==========================================
// 1. KHỞI TẠO SESSION VÀ HEADER BẢO MẬT
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Resource-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; sandbox");


// ==========================================
// 2. HÀM PHẢN HỒI LỖI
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

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {

    header('Allow: GET');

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

$evidenceDirectory = EVIDENCE_PATH;

$fileHandle = null;


// ==========================================
// 7. XỬ LÝ TRUY CẬP BẰNG CHỨNG
// ==========================================

try {

    // ======================================
    // 8. KIỂM TRA TÀI KHOẢN
    // ======================================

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

    if (!in_array($user['role'], ['user', 'admin'], true)) {

        evidenceError(
            'Tài khoản không có quyền truy cập.',
            403
        );
    }

    session_write_close();


    // ======================================
    // 9. LẤY BẰNG CHỨNG THEO QUYỀN TRUY CẬP
    // ======================================

    $isAdmin = $user['role'] === 'admin';

    $sql = "

        SELECT
            e.id,
            e.request_id,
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

    ";

    $parameters = [$evidenceId];

    // Sinh viên chỉ được truy cập bằng chứng
    // thuộc yêu cầu của mình hoặc bài đăng của mình.

    if (!$isAdmin) {

        $sql .= "

            AND (
                r.requester_id = ?
                OR p.user_id = ?
            )

        ";

        $parameters[] = $userId;
        $parameters[] = $userId;
    }

    $sql .= " LIMIT 1";

    $statement = $pdo->prepare($sql);

    $statement->execute($parameters);

    $evidence = $statement->fetch(PDO::FETCH_ASSOC);

    // Không phân biệt giữa bằng chứng không tồn tại
    // và bằng chứng không thuộc quyền truy cập.

    if (!$evidence) {

        evidenceError(
            'Không tìm thấy bằng chứng.',
            404
        );
    }


    // ======================================
    // 10. KIỂM TRA TÊN TỆP
    // ======================================

    $filename = $evidence['file_path'];

    if (
        !is_string($filename)
        || !preg_match(
            '/^[a-f0-9]{48}\.(jpg|jpeg|png|webp|pdf)$/iD',
            $filename
        )
    ) {

        evidenceError(
            'Không tìm thấy tệp bằng chứng.',
            404
        );
    }


    // ======================================
    // 11. KIỂM TRA THƯ MỤC LƯU TRỮ
    // ======================================

    $baseDirectory = realpath($evidenceDirectory);

    if (
        $baseDirectory === false
        || !is_dir($baseDirectory)
    ) {

        error_log('REQUEST_EVIDENCE: Invalid storage directory');

        evidenceError(
            'Không tìm thấy tệp bằng chứng.',
            404
        );
    }

    // Không cho phép thư mục bằng chứng
    // nằm bên trong DocumentRoot của Apache.

    $documentRoot = realpath(
        $_SERVER['DOCUMENT_ROOT'] ?? ''
    );

    if ($documentRoot !== false) {

        $documentPrefix = rtrim(
            $documentRoot,
            DIRECTORY_SEPARATOR
        ) . DIRECTORY_SEPARATOR;

        if (
            $baseDirectory === $documentRoot
            || strpos(
                $baseDirectory,
                $documentPrefix
            ) === 0
        ) {

            error_log(
                'REQUEST_EVIDENCE: Storage is inside DocumentRoot'
            );

            evidenceError(
                'Thư mục lưu trữ chưa được cấu hình an toàn.',
                500
            );
        }
    }


    // ======================================
    // 12. KIỂM TRA ĐƯỜNG DẪN THỰC
    // ======================================

    $candidatePath = $baseDirectory
        . DIRECTORY_SEPARATOR
        . $filename;

    // Không cho phép symbolic link.

    if (is_link($candidatePath)) {

        evidenceError(
            'Không tìm thấy tệp bằng chứng.',
            404
        );
    }

    $filePath = realpath($candidatePath);

    if (
        $filePath === false
        || dirname($filePath) !== $baseDirectory
        || !is_file($filePath)
        || !is_readable($filePath)
    ) {

        evidenceError(
            'Không tìm thấy tệp bằng chứng.',
            404
        );
    }


    // ======================================
    // 13. KIỂM TRA ĐỊNH DẠNG TỆP
    // ======================================

    $allowedTypes = [

        'jpg'  => 'image/jpeg',

        'jpeg' => 'image/jpeg',

        'png'  => 'image/png',

        'webp' => 'image/webp',

        'pdf'  => 'application/pdf'

    ];

    $extension = strtolower(
        pathinfo($filename, PATHINFO_EXTENSION)
    );

    $expectedMime = $allowedTypes[$extension] ?? null;

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $actualMime = $finfo->file($filePath);

    // Đối chiếu MIME thực tế, phần mở rộng
    // và MIME đã lưu trong database.

    if (
        !$expectedMime
        || $actualMime !== $expectedMime
        || $actualMime !== $evidence['mime_type']
    ) {

        error_log(
            'REQUEST_EVIDENCE: MIME mismatch, evidence ID '
            . $evidenceId
        );

        evidenceError(
            'Định dạng tệp không hợp lệ.',
            415
        );
    }


    // ======================================
    // 14. MỞ TỆP VÀ KIỂM TRA DUNG LƯỢNG
    // ======================================

    $fileHandle = @fopen($filePath, 'rb');

    if ($fileHandle === false) {

        evidenceError(
            'Không thể mở tệp bằng chứng.',
            404
        );
    }

    $fileInfo = fstat($fileHandle);

    $actualSize = $fileInfo['size'] ?? false;

    $maxFileSize = 10 * 1024 * 1024;

    if (
        $actualSize === false
        || $actualSize <= 0
        || $actualSize > $maxFileSize
        || $actualSize !== (int) $evidence['file_size']
    ) {

        fclose($fileHandle);

        $fileHandle = null;

        error_log(
            'REQUEST_EVIDENCE: File size mismatch, evidence ID '
            . $evidenceId
        );

        evidenceError(
            'Tệp bằng chứng không hợp lệ.',
            415
        );
    }


    // ======================================
    // 15. CHUẨN BỊ TÊN TỆP HIỂN THỊ
    // ======================================

    $originalName = basename(

        str_replace(
            '\\',
            '/',
            (string) $evidence['original_name']
        )

    );

    $originalName = preg_replace(
        '/[\x00-\x1F\x7F]/',
        '',
        $originalName
    );

    if (!$originalName) {

        $originalName = 'bang-chung-' . $evidenceId;
    }

    // Đảm bảo tên tải xuống có phần mở rộng
    // phù hợp với nội dung thực tế.

    $downloadName = pathinfo(
        $originalName,
        PATHINFO_FILENAME
    );

    if (!$downloadName) {

        $downloadName = 'bang-chung-' . $evidenceId;
    }

    $downloadName = mb_substr(
        $downloadName,
        0,
        150
    ) . '.' . $extension;

    $fallbackName = 'bang-chung-'
        . $evidenceId
        . '.'
        . $extension;

    // PDF bắt buộc tải xuống.
    // Hình ảnh được phép hiển thị trực tiếp.

    $disposition = $actualMime === 'application/pdf'
        ? 'attachment'
        : 'inline';


    // ======================================
    // 16. TRẢ VỀ NỘI DUNG TỆP
    // ======================================

    // Loại bỏ dữ liệu thừa trong output buffer.

    while (ob_get_level() > 0) {

        if (!@ob_end_clean()) {
            break;
        }
    }

    header('Content-Type: ' . $actualMime);

    header('Content-Length: ' . $actualSize);

    header(

        'Content-Disposition: '

        . $disposition

        . '; filename="' . $fallbackName . '"'

        . "; filename*=UTF-8''"

        . rawurlencode($downloadName)

    );

    fpassthru($fileHandle);

    fclose($fileHandle);

    $fileHandle = null;

    exit;


// ==========================================
// 17. XỬ LÝ LỖI
// ==========================================

} catch (Throwable $error) {

    if (is_resource($fileHandle)) {

        fclose($fileHandle);
    }

    error_log(
        'REQUEST_EVIDENCE: '
        . $error->getMessage()
    );

    if (!headers_sent()) {

        evidenceError(
            'Không thể mở tệp bằng chứng.',
            500
        );
    }

    exit;
}