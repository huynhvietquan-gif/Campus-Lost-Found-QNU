
<?php

// ==========================================
// 1. KHỞI TẠO SESSION
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}


// ==========================================
// 2. CẤU HÌNH PHẢN HỒI JSON
// ==========================================

header('Content-Type: application/json; charset=UTF-8');

header('Cache-Control: no-store');


// ==========================================
// 3. HÀM TRẢ KẾT QUẢ
// ==========================================

function respond(
    array $data,
    int $status = 200
): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


// ==========================================
// 4. TẠO TOKEN CSRF
// ==========================================

if (empty($_SESSION['csrf_token'])) {

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

}


// ==========================================
// 5. XỬ LÝ PHƯƠNG THỨC GET
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    respond([

        'success' => true,

        'csrf_token' => $_SESSION['csrf_token']

    ]);

}


// ==========================================
// 6. KIỂM TRA PHƯƠNG THỨC POST
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    respond([

        'success' => false,

        'message' => 'Phương thức không hợp lệ.'

    ], 405);

}


// ==========================================
// 7. KIỂM TRA TOKEN CSRF
// ==========================================

$csrfToken = $_POST['csrf_token'] ?? '';

if (
    !is_string($csrfToken) ||
    !hash_equals(
        $_SESSION['csrf_token'],
        $csrfToken
    )
) {

    respond([

        'success' => false,

        'message' =>
            'Phiên làm việc không hợp lệ. '
            . 'Vui lòng tải lại trang.'

    ], 403);

}


// ==========================================
// 8. HÀM NHẬN DỮ LIỆU
// ==========================================

function getPostString(string $key): string
{
    $value = $_POST[$key] ?? '';

    return is_string($value)
        ? $value
        : '';
}


// ==========================================
// 9. NHẬN THÔNG TIN ĐĂNG KÝ
// ==========================================

$fullName = trim(
    getPostString('full_name')
);

// Chuẩn hóa khoảng trắng trong họ tên.
if (mb_check_encoding($fullName, 'UTF-8')) {

    $fullName = preg_replace(
        '/\s+/u',
        ' ',
        $fullName
    ) ?? $fullName;

}

$studentCode = trim(
    getPostString('student_code')
);

$email = strtolower(
    trim(getPostString('email'))
);

$password = getPostString('password');

$confirmPassword = getPostString(
    'confirm_password'
);

$agreeTerms = getPostString('agree_terms');

$errors = [];


// ==========================================
// 10. KIỂM TRA HỌ VÀ TÊN
// ==========================================

if ($fullName === '') {

    $errors['full_name'] =
        'Vui lòng nhập họ và tên.';

} elseif (
    !mb_check_encoding($fullName, 'UTF-8') ||
    mb_strlen($fullName, 'UTF-8') < 2 ||
    mb_strlen($fullName, 'UTF-8') > 100
) {

    $errors['full_name'] =
        'Họ tên phải có từ 2 đến 100 ký tự.';

} elseif (
    !preg_match(
        "/^[\p{L}\p{M} .'-]+$/u",
        $fullName
    ) ||
    !preg_match('/\p{L}/u', $fullName)
) {

    $errors['full_name'] =
        'Họ tên không đúng định dạng.';

}


// ==========================================
// 11. KIỂM TRA MÃ SỐ SINH VIÊN
// ==========================================

if (
    !preg_match(
        '/^[0-9]{6,30}$/',
        $studentCode
    )
) {

    $errors['student_code'] =
        'MSSV phải gồm từ 6 đến 30 chữ số.';

}


// ==========================================
// 12. KIỂM TRA EMAIL SINH VIÊN
// ==========================================

if (
    strlen($email) > 150 ||
    !filter_var(
        $email,
        FILTER_VALIDATE_EMAIL
    )
) {

    $errors['email'] =
        'Email không đúng định dạng.';

} else {

    $emailDomain = substr(
        strrchr($email, '@'),
        1
    );

    if ($emailDomain !== 'st.qnu.edu.vn') {

        $errors['email'] =
            'Vui lòng sử dụng email @st.qnu.edu.vn.';

    }

}


// ==========================================
// 13. KIỂM TRA MẬT KHẨU
// ==========================================

if (
    !mb_check_encoding($password, 'UTF-8') ||
    mb_strlen($password, 'UTF-8') < 8
) {

    $errors['password'] =
        'Mật khẩu phải có ít nhất 8 ký tự.';

} elseif (
    strlen($password) > 72 ||
    strpos($password, "\0") !== false
) {

    $errors['password'] =
        'Mật khẩu không hợp lệ hoặc vượt quá 72 byte.';

}


// ==========================================
// 14. KIỂM TRA XÁC NHẬN MẬT KHẨU
// ==========================================

if (
    $confirmPassword === '' ||
    $confirmPassword !== $password
) {

    $errors['confirm_password'] =
        'Mật khẩu xác nhận không khớp.';

}


// ==========================================
// 15. KIỂM TRA ĐIỀU KHOẢN
// ==========================================

if ($agreeTerms !== '1') {

    $errors['agree_terms'] =
        'Bạn cần đồng ý với điều khoản sử dụng.';

}


// ==========================================
// 16. TRẢ VỀ LỖI NHẬP LIỆU
// ==========================================

if (!empty($errors)) {

    respond([

        'success' => false,

        'message' =>
            'Vui lòng kiểm tra lại thông tin đăng ký.',

        'errors' => $errors

    ], 422);

}


// ==========================================
// 17. GIỚI HẠN TẦN SUẤT ĐĂNG KÝ
// ==========================================

// ==========================================
// 17. GIỚI HẠN TẦN SUẤT ĐĂNG KÝ
// ==========================================

$registerCooldown = 3;

$currentTime = time();

$lastAttempt = (int) (
    $_SESSION['last_register_attempt'] ?? 0
);

$elapsedTime = $currentTime - $lastAttempt;

if ($elapsedTime < $registerCooldown) {

    $retryAfter = $registerCooldown - $elapsedTime;

    header('Retry-After: ' . $retryAfter);

    respond([

        'success' => false,

        'message' =>
            'Vui lòng chờ '
            . $retryAfter
            . ' giây trước khi thử lại.',

        'retry_after' => $retryAfter

    ], 429);

}

$_SESSION['last_register_attempt'] = $currentTime;


// ==========================================
// 18. XỬ LÝ CƠ SỞ DỮ LIỆU
// ==========================================

try {

    // 18.1. Kết nối file cấu hình

    require_once __DIR__ . '/../../config/config.php';

require_once __DIR__ . '/../../config/database.php';


    // Kiểm tra kết nối PDO

    if (
        !isset($pdo) ||
        !($pdo instanceof PDO)
    ) {

        throw new RuntimeException(
            'Không tìm thấy kết nối PDO.'
        );

    }


    // 18.2. Kiểm tra trùng mã số sinh viên

    $checkStudent = $pdo->prepare(

        "SELECT id
         FROM users
         WHERE student_code = :student_code
         LIMIT 1"

    );

    $checkStudent->execute([

        'student_code' => $studentCode

    ]);

    if ($checkStudent->fetch()) {

        $errors['student_code'] =
            'Mã số sinh viên đã được đăng ký.';

    }


    // 18.3. Kiểm tra trùng email

    $checkEmail = $pdo->prepare(

        "SELECT id
         FROM users
         WHERE email = :email
         LIMIT 1"

    );

    $checkEmail->execute([

        'email' => $email

    ]);

    if ($checkEmail->fetch()) {

        $errors['email'] =
            'Email này đã được đăng ký.';

    }


    // 18.4. Trả về lỗi trùng thông tin

    if (!empty($errors)) {

        respond([

            'success' => false,

            'message' =>
                'Thông tin tài khoản đã tồn tại.',

            'errors' => $errors

        ], 409);

    }


    // 18.5. Băm mật khẩu

    $passwordHash = password_hash(

        $password,

        PASSWORD_DEFAULT

    );

    if ($passwordHash === false) {

        throw new RuntimeException(
            'Không thể băm mật khẩu.'
        );

    }


    // 18.6. Câu lệnh thêm tài khoản

    $sql = "INSERT INTO users (

                full_name,

                student_code,

                email,

                password,

                role,

                status

            ) VALUES (

                :full_name,

                :student_code,

                :email,

                :password,

                'user',

                'active'

            )";


    // 18.7. Thực thi câu lệnh SQL

    $statement = $pdo->prepare($sql);

    $statement->execute([

        'full_name' => $fullName,

        'student_code' => $studentCode,

        'email' => $email,

        'password' => $passwordHash

    ]);


    // 18.8. Lấy ID tài khoản vừa tạo

    $userId = (int) $pdo->lastInsertId();


    // 18.9. Tạo lại token CSRF

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));


    // 18.10. Thông báo đăng ký thành công

    respond([

        'success' => true,

        'message' =>
            'Đăng ký thành công! '
            . 'Hệ thống sẽ chuyển sang trang đăng nhập.',

        'user_id' => $userId

    ], 201);


// ==========================================
// 19. XỬ LÝ LỖI MYSQL
// ==========================================

// ==========================================
// 19. XỬ LÝ LỖI MYSQL
// ==========================================

} catch (PDOException $e) {

    $mysqlErrorCode = (int) (
        $e->errorInfo[1] ?? 0
    );

    if ($mysqlErrorCode === 1062) {

        $duplicateErrors = [];

        try {

            // Kiểm tra lại mã số sinh viên.
            $statement = $pdo->prepare(

                "SELECT id
                 FROM users
                 WHERE student_code = ?
                 LIMIT 1"

            );

            $statement->execute([
                $studentCode
            ]);

            if ($statement->fetchColumn()) {

                $duplicateErrors['student_code'] =
                    'Mã số sinh viên đã được đăng ký.';

            }

            // Kiểm tra lại email.
            $statement = $pdo->prepare(

                "SELECT id
                 FROM users
                 WHERE email = ?
                 LIMIT 1"

            );

            $statement->execute([
                $email
            ]);

            if ($statement->fetchColumn()) {

                $duplicateErrors['email'] =
                    'Email này đã được đăng ký.';

            }

        } catch (Throwable $checkError) {

            error_log(
                'REGISTER_DUPLICATE_CHECK: '
                . $checkError->getMessage()
            );

        }

        respond([

            'success' => false,

            'message' =>
                'Email hoặc mã số sinh viên đã tồn tại.',

            'errors' => $duplicateErrors

        ], 409);

    }

    error_log(

        'REGISTER_DATABASE_ERROR: '
        . $e->getMessage()

    );

    respond([

        'success' => false,

        'message' =>
            'Không thể tạo tài khoản. '
            . 'Vui lòng thử lại sau.'

    ], 500);


// ==========================================
// 20. XỬ LÝ LỖI HỆ THỐNG
// ==========================================

} catch (Throwable $e) {

    error_log($e->getMessage());

    respond([

        'success' => false,

        'message' =>
            'Hệ thống đang gặp sự cố.'

    ], 500);

}
