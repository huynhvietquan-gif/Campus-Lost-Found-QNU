
<?php

require_once __DIR__ . '/config.php';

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
