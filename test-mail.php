
<?php

// ==========================================
// 1. KHAI BÁO THƯ VIỆN PHPMAILER
// ==========================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/vendor/autoload.php';


// ==========================================
// 2. LẤY THÔNG TIN SMTP
// ==========================================

$username = getenv('SMTP_USERNAME');

$password = getenv('SMTP_PASSWORD');

if (!$username || !$password) {

    exit('Chưa cấu hình SMTP.');

}


// ==========================================
// 3. KHỞI TẠO PHPMAILER
// ==========================================

$mail = new PHPMailer(true);

try {

    // Cấu hình máy chủ Gmail

    $mail->isSMTP();

    $mail->Host = 'smtp.gmail.com';

    $mail->SMTPAuth = true;

    $mail->Username = $username;

    $mail->Password = $password;

    $mail->SMTPSecure =
        PHPMailer::ENCRYPTION_STARTTLS;

    $mail->Port = 587;

    $mail->CharSet = 'UTF-8';


    // ======================================
    // 4. THÔNG TIN NGƯỜI GỬI
    // ======================================

    $mail->setFrom(
        $username,
        'Campus Lost & Found'
    );


    // ======================================
    // 5. THÔNG TIN NGƯỜI NHẬN
    // ======================================

    $mail->addAddress($username);


    // ======================================
    // 6. NỘI DUNG EMAIL
    // ======================================

    $mail->isHTML(true);

    $mail->Subject =
        'Kiểm tra gửi email - Campus Lost & Found';

    $mail->Body = '
        <h2>Campus Lost & Found - QNU</h2>

        <p>Xin chào!</p>

        <p>Hệ thống đã gửi email thành công.</p>

        <p>Chức năng SMTP đang hoạt động.</p>
    ';

    $mail->AltBody =
        'Kiểm tra gửi email thành công.';


    // ======================================
    // 7. THỰC HIỆN GỬI EMAIL
    // ======================================

    $mail->send();

    echo 'Gửi email thành công!';

} catch (Exception $e) {

    echo 'Gửi email thất bại: ';

    echo htmlspecialchars(
        $mail->ErrorInfo,
        ENT_QUOTES,
        'UTF-8'
    );

}
