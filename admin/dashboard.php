<?php

// ==========================================
// 1. KIỂM TRA QUYỀN QUẢN TRỊ
// ==========================================

require_once __DIR__ . '/../includes/admin-auth.php';

try {

    requireAdmin($pdo, false);

    session_write_close();

    header('Cache-Control: no-store');

    header('X-Content-Type-Options: nosniff');


    // ======================================
    // 2. TẢI GIAO DIỆN ADMIN
    // ======================================

    $file = __DIR__ . '/../frontend/html/admin.html';

    if (!is_file($file)) {

        http_response_code(500);

        exit('Không tìm thấy giao diện Admin.');

    }

    header('Content-Type: text/html; charset=UTF-8');

    readfile($file);

} catch (Throwable $error) {

    error_log('ADMIN: ' . $error->getMessage());

    http_response_code(500);

    exit('Không thể tải trang quản trị.');

}