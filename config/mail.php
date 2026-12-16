<?php

require_once __DIR__ . '/config.php';

// ========================================
// 1. CẤU HÌNH GỬI EMAIL SMTP
// ========================================

define('SMTP_HOST', 'smtp.gmail.com');

define('SMTP_PORT', 587);

define(
    'SMTP_USERNAME',
    trim(getenv('SMTP_USERNAME') ?: '')
);

define(
    'SMTP_PASSWORD',
    getenv('SMTP_PASSWORD') ?: ''
);

define('SMTP_TIMEOUT', 15);


// ========================================
// 2. KIỂM TRA CẤU HÌNH SMTP
// ========================================

function isSmtpConfigured(): bool
{
    return

        filter_var(
            SMTP_USERNAME,
            FILTER_VALIDATE_EMAIL
        ) !== false

        && SMTP_PASSWORD !== '';
}


// ========================================
// 3. HÀM GỬI EMAIL KHÔI PHỤC MẬT KHẨU
// ========================================

function sendResetEmail(
    string $email,
    string $resetLink
): bool
{
    // Kiểm tra địa chỉ email người nhận.

    if (!filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    )) {

        error_log(
            'MAIL_ERROR: Invalid recipient.'
        );

        return false;
    }

    // Kiểm tra cấu hình SMTP.

    if (!isSmtpConfigured()) {

        error_log(
            'MAIL_ERROR: SMTP is not configured.'
        );

        return false;
    }

    // Kiểm tra thư viện PHPMailer.

    $autoloadPath =
        ROOT_PATH . '/vendor/autoload.php';

    if (!is_file($autoloadPath)) {

        error_log(
            'MAIL_ERROR: Composer dependencies missing.'
        );

        return false;
    }

    try {

        require_once $autoloadPath;

        $mail =
            new \PHPMailer\PHPMailer\PHPMailer(true);

        // =================================
        // 4. THIẾT LẬP KẾT NỐI SMTP
        // =================================

        $mail->isSMTP();

        $mail->Host = SMTP_HOST;

        $mail->Port = SMTP_PORT;

        $mail->SMTPAuth = true;

        $mail->Username = SMTP_USERNAME;

        $mail->Password = SMTP_PASSWORD;

        $mail->SMTPSecure =
            \PHPMailer\PHPMailer\PHPMailer
                ::ENCRYPTION_STARTTLS;

        $mail->Timeout = SMTP_TIMEOUT;

        $mail->Timelimit = 30;

        $mail->SMTPDebug = 0;

        $mail->CharSet = 'UTF-8';

        $mail->Encoding = 'base64';


        // =================================
        // 5. NGƯỜI GỬI VÀ NGƯỜI NHẬN
        // =================================

        $mail->setFrom(
            SMTP_USERNAME,
            APP_NAME
        );

        $mail->addAddress($email);


        // =================================
        // 6. NỘI DUNG EMAIL
        // =================================

        $mail->isHTML(false);

        $mail->Subject =
            'Khôi phục mật khẩu Campus Lost & Found';

        $mail->Body =

            "Xin chào,\n\n"

            . "Hệ thống Campus Lost & Found - QNU "
            . "đã nhận được yêu cầu đặt lại mật khẩu "
            . "cho tài khoản của bạn.\n\n"

            . "Vui lòng truy cập liên kết sau:\n"

            . $resetLink

            . "\n\nLiên kết có hiệu lực trong 30 phút "
            . "và chỉ được sử dụng một lần.\n\n"

            . "Nếu bạn không thực hiện yêu cầu này, "
            . "vui lòng bỏ qua email.\n\n"

            . "Trân trọng,\n"

            . "Campus Lost & Found - QNU";


        // =================================
        // 7. GỬI EMAIL
        // =================================

        return $mail->send();


    } catch (Throwable $error) {

        // Không ghi mật khẩu SMTP hoặc
        // liên kết chứa token vào nhật ký.

        error_log(

            'MAIL_ERROR: Password reset delivery failed. '

            . get_class($error)

        );

        return false;
    }
}