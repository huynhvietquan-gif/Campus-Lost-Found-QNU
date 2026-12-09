
<?php

// 1. Đọc cấu hình SMTP từ Apache

$username = getenv('SMTP_USERNAME');

$password = getenv('SMTP_PASSWORD');


// 2. Kiểm tra cấu hình

if ($username && $password) {

    echo "Cấu hình SMTP thành công!";

} else {

    echo "Chưa nhận được cấu hình SMTP.";

}

?>
