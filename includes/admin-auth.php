<?php

// ==========================================
// 1. KHỞI TẠO SESSION VÀ DATABASE
// ==========================================

if (session_status() === PHP_SESSION_NONE) {

    session_start();

}

require_once __DIR__ . '/../config/database.php';


// ==========================================
// 2. HÀM PHẢN HỒI JSON DÀNH CHO ADMIN
// ==========================================

function adminRespond(array $data, int $status = 200): void
{

    http_response_code($status);

    header('Content-Type: application/json; charset=UTF-8');

    header('Cache-Control: no-store');

    header('X-Content-Type-Options: nosniff');

    echo json_encode(

        $data,

        JSON_UNESCAPED_UNICODE

        | JSON_INVALID_UTF8_SUBSTITUTE

    );

    exit;

}


// ==========================================
// 3. HÀM THÔNG BÁO LỖI
// ==========================================

function adminFail(string $message, int $status = 400): void
{

    adminRespond([

        'success' => false,

        'message' => $message

    ], $status);

}


// ==========================================
// 4. KIỂM TRA QUYỀN QUẢN TRỊ
// ==========================================

function requireAdmin(PDO $pdo, bool $api = true): array
{

    $userId = filter_var(

        $_SESSION['user_id'] ?? null,

        FILTER_VALIDATE_INT,

        ['options' => ['min_range' => 1]]

    );

    $user = false;

    if ($userId) {

        $statement = $pdo->prepare(

            "SELECT

                id,

                full_name,

                email,

                avatar,

                role,

                status

             FROM users

             WHERE id = ?

             LIMIT 1"

        );

        $statement->execute([$userId]);

        $user = $statement->fetch(PDO::FETCH_ASSOC);

    }


    // Kiểm tra tài khoản đăng nhập

    if (!$user || $user['status'] !== 'active') {

        if ($api) {

            adminFail('Bạn cần đăng nhập.', 401);

        }

        header(

            'Location: /timkiemdothatlac/frontend/html/login.html'

        );

        exit;

    }


    // Sinh viên không được truy cập Admin

    if ($user['role'] !== 'admin') {

        if ($api) {

            adminFail('Bạn không có quyền quản trị.', 403);

        }

        header(

            'Location: /timkiemdothatlac/backend/php/home.php'

        );

        exit;

    }


    // Tạo token bảo mật nếu chưa tồn tại

    if (empty($_SESSION['csrf_token'])) {

        $_SESSION['csrf_token'] =

            bin2hex(random_bytes(32));

    }

    return $user;

}


// ==========================================
// 5. KIỂM TRA TOKEN CSRF
// Dùng cho các API cập nhật ở giai đoạn sau
// ==========================================

function requireAdminCsrf(): void
{

    $token = $_POST['csrf_token'] ?? '';

    if (

        !is_string($token)

        || empty($_SESSION['csrf_token'])

        || !hash_equals($_SESSION['csrf_token'], $token)

    ) {

        adminFail('Phiên làm việc không hợp lệ.', 403);

    }

}