<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

// ========================================
// CẤU HÌNH GỬI EMAIL SMTP
// ========================================

define('SMTP_HOST', 'smtp.gmail.com');

define('SMTP_PORT', 587);

define('SMTP_USERNAME', getenv('SMTP_USERNAME') ?: '');

define('SMTP_PASSWORD', getenv('SMTP_PASSWORD') ?: '');


// ========================================
// HÀM GỬI EMAIL KHÔI PHỤC MẬT KHẨU
// ========================================

function sendResetEmail(
    string $email,
    string $resetLink
): bool
{
    try {

        require_once ROOT_PATH . '/vendor/autoload.php';

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

        $mail->isSMTP();

        $mail->Host = SMTP_HOST;

        $mail->SMTPAuth = true;

        $mail->Username = SMTP_USERNAME;

        $mail->Password = SMTP_PASSWORD;

        $mail->SMTPSecure =
            \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;

        $mail->Port = SMTP_PORT;

        $mail->CharSet = 'UTF-8';

        $mail->setFrom(
            SMTP_USERNAME,
            APP_NAME
        );

        $mail->addAddress($email);

        $mail->isHTML(false);

        $mail->Subject =
            'Khôi phục mật khẩu Campus Lost & Found';

        $mail->Body =
            "Bạn đã yêu cầu đặt lại mật khẩu.\n\n"
            . "Truy cập liên kết sau:\n"
            . $resetLink
            . "\n\nLiên kết có hiệu lực trong 30 phút."
            . "\nNếu không yêu cầu, hãy bỏ qua email này.";

        return $mail->send();

    } catch (Throwable $e) {

        error_log($e->getMessage());

        return false;

    }
}

// ========================================
// KHỞI TẠO PHIÊN LÀM VIỆC
// ========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}


// ========================================
// CẤU HÌNH PHẢN HỒI JSON
// ========================================

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');


// ========================================
// TẠO TOKEN BẢO MẬT CSRF
// ========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

}


// ========================================
// XỬ LÝ YÊU CẦU GET
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    echo json_encode([

        'success' => true,

        'csrf_token' => $_SESSION['csrf_token']

    ], JSON_UNESCAPED_UNICODE);

    exit;

}
// ========================================
// XỬ LÝ YÊU CẦU POST
// ========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Phương thức không hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);

    exit;

}


// ========================================
// KIỂM TRA TOKEN BẢO MẬT CSRF
// ========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    empty($_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $csrfToken)
) {

    http_response_code(403);

    echo json_encode([
        'success' => false,
        'message' => 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.'
    ], JSON_UNESCAPED_UNICODE);

    exit;

}


// ========================================
// TIẾP NHẬN EMAIL
// ========================================

$email = trim((string) ($_POST['email'] ?? ''));


// ========================================
// KIỂM TRA EMAIL
// ========================================

if (
    empty($email) ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Vui lòng nhập email hợp lệ.'
    ], JSON_UNESCAPED_UNICODE);

    exit;

}


// ========================================
// XỬ LÝ KHÔI PHỤC MẬT KHẨU
// ========================================

try {

    // ====================================
    // 1. TÌM TÀI KHOẢN TRONG DATABASE
    // ====================================

    $sql = "
        SELECT id, full_name, email
        FROM users
        WHERE email = :email
        AND status = 'active'
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'email' => $email
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);


    // ====================================
    // 2. THÔNG BÁO CHUNG ĐỂ BẢO MẬT
    // ====================================

    $successMessage =
        'Nếu email đã được đăng ký, '
        . 'liên kết đặt lại mật khẩu sẽ được gửi '
        . 'đến hộp thư của bạn.';


    // ====================================
    // 3. KIỂM TRA TÀI KHOẢN
    // ====================================

    if (!$user) {

        echo json_encode([
            'success' => true,
            'message' => $successMessage
        ], JSON_UNESCAPED_UNICODE);

        exit;

    }


    // ====================================
    // 4. TẠO TOKEN ĐẶT LẠI MẬT KHẨU
    // ====================================

    $token = bin2hex(random_bytes(32));

    $tokenHash = hash('sha256', $token);


    // ====================================
    // 5. THỜI GIAN HẾT HẠN: 30 PHÚT
    // ====================================

    $expiresAt = date(
        'Y-m-d H:i:s',
        time() + 1800
    );


    // ====================================
    // 6. VÔ HIỆU HÓA TOKEN CŨ
    // ====================================

    $pdo->beginTransaction();

    $sql = "
        UPDATE password_resets
        SET used_at = NOW()
        WHERE user_id = :user_id
        AND used_at IS NULL
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'user_id' => $user['id']
    ]);


    // ====================================
    // 7. LƯU TOKEN MỚI VÀO DATABASE
    // ====================================

    $sql = "
        INSERT INTO password_resets (
            user_id,
            token_hash,
            expires_at
        )
        VALUES (
            :user_id,
            :token_hash,
            :expires_at
        )
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([

        'user_id' => $user['id'],

        'token_hash' => $tokenHash,

        'expires_at' => $expiresAt

    ]);

    $pdo->commit();


    // ====================================
    // 8. TẠO LIÊN KẾT ĐẶT LẠI MẬT KHẨU
    // ====================================

    $resetLink =
        rtrim(BASE_URL, '/')
        . '/frontend/html/reset-password.html'
        . '?token='
        . urlencode($token);


    // ====================================
    // 9. GỬI EMAIL KHÔI PHỤC MẬT KHẨU
    // ====================================

    $isSent = sendResetEmail(
        $user['email'],
        $resetLink
    );


    // ====================================
    // 10. KIỂM TRA KẾT QUẢ GỬI EMAIL
    // ====================================

    if (!$isSent) {

        // Vô hiệu hóa token nếu gửi email thất bại

        $stmt = $pdo->prepare("
            UPDATE password_resets
            SET used_at = NOW()
            WHERE token_hash = :token_hash
        ");

        $stmt->execute([
            'token_hash' => $tokenHash
        ]);

        error_log('Không thể gửi email khôi phục mật khẩu.');

    }


    // ====================================
    // 11. TRẢ VỀ KẾT QUẢ JSON
    // ====================================

    echo json_encode([
        'success' => true,
        'message' => $successMessage
    ], JSON_UNESCAPED_UNICODE);


} catch (Throwable $e) {

    // Hủy giao dịch nếu có lỗi

    if (
        isset($pdo) &&
        $pdo instanceof PDO &&
        $pdo->inTransaction()
    ) {

        $pdo->rollBack();

    }

    // Ghi lỗi vào nhật ký máy chủ

    error_log(
        'Forgot password error: '
        . $e->getMessage()
    );

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'Hệ thống đang gặp lỗi. Vui lòng thử lại sau.'
    ], JSON_UNESCAPED_UNICODE);

}

exit;
