
<?php

// 1. Khởi tạo session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// 2. Hàm trả kết quả
function reply(array $data, int $status = 200): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function fail(string $message, int $status): void
{
    reply([
        'success' => false,
        'message' => $message
    ], $status);
}

// 3. Kiểm tra đăng nhập
$id = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id) {
    fail('Bạn cần đăng nhập.', 401);
}

$method = $_SERVER['REQUEST_METHOD'];

if (!in_array($method, ['GET', 'POST'], true)) {
    fail('Phương thức không hợp lệ.', 405);
}

$newFile = null;

try {

    // 4. Kết nối database
    require_once __DIR__ . '/../../config/config.php';
    require_once __DIR__ . '/../../config/database.php';

    // 5. Lấy thông tin người dùng
    $sql = "SELECT id,
                   full_name,
                   student_code,
                   email,
                   phone,
                   avatar,
                   role,
                   status
            FROM users
            WHERE id = :id
            LIMIT 1";

    $stmt = $pdo->prepare($sql);

    $stmt->execute(['id' => $id]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || $user['status'] !== 'active') {
        fail('Phiên đăng nhập không hợp lệ.', 401);
    }

    if ($user['role'] !== 'user') {
        fail('Bạn không có quyền truy cập.', 403);
    }

    // 6. Khởi tạo CSRF
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));
    }

    // 7. Cập nhật hồ sơ
    if ($method === 'POST') {

        $token = $_POST['csrf_token'] ?? null;

        if (
            !is_string($token)
            || !hash_equals(
                $_SESSION['csrf_token'],
                $token
            )
        ) {
            fail('Token CSRF không hợp lệ.', 403);
        }
        // ==========================================
// 7.1. XỬ LÝ ĐỔI MẬT KHẨU
// ==========================================

if (($_POST['action'] ?? '') === 'change_password') {

    $currentPassword =
        $_POST['current_password'] ?? '';

    $newPassword =
        $_POST['new_password'] ?? '';

    $confirmPassword =
        $_POST['confirm_password'] ?? '';

    // Kiểm tra kiểu dữ liệu.

    if (
        !is_string($currentPassword)
        || !is_string($newPassword)
        || !is_string($confirmPassword)
    ) {
        fail('Dữ liệu không hợp lệ.', 422);
    }

    // Kiểm tra mật khẩu hiện tại.

    if (
        $currentPassword === ''
        || strlen($currentPassword) > 72
        || strpos($currentPassword, "\0") !== false
    ) {
        fail(
            'Vui lòng nhập mật khẩu hiện tại hợp lệ.',
            422
        );
    }

    // Kiểm tra mật khẩu mới.

    if (
        !mb_check_encoding($newPassword, 'UTF-8')
        || mb_strlen($newPassword, 'UTF-8') < 8
        || strlen($newPassword) > 72
        || strpos($newPassword, "\0") !== false
    ) {
        fail(
            'Mật khẩu mới phải có ít nhất 8 ký tự '
            . 'và không vượt quá 72 byte.',
            422
        );
    }

    if ($newPassword !== $confirmPassword) {
        fail(
            'Mật khẩu xác nhận không khớp.',
            422
        );
    }

    // Giới hạn thao tác đổi mật khẩu liên tục.

    $now = time();

    $lastAttempt = (int) (
        $_SESSION['last_password_change_attempt'] ?? 0
    );

    if ($now - $lastAttempt < 3) {

        header('Retry-After: 3');

        fail(
            'Vui lòng chờ vài giây trước khi thử lại.',
            429
        );
    }

    $_SESSION['last_password_change_attempt'] = $now;

    try {

        $pdo->beginTransaction();

        // Khóa tài khoản trước khi cập nhật.

        $statement = $pdo->prepare(
            "SELECT password
             FROM users
             WHERE id = ?
               AND status = 'active'
               AND role = 'user'
             FOR UPDATE"
        );

        $statement->execute([$id]);

        $account = $statement->fetch(
            PDO::FETCH_ASSOC
        );

        if (!$account) {

            $pdo->rollBack();

            fail(
                'Tài khoản không còn hoạt động.',
                401
            );
        }

        // Xác minh mật khẩu hiện tại.

        if (
            !password_verify(
                $currentPassword,
                $account['password']
            )
        ) {

            $pdo->rollBack();

            fail(
                'Mật khẩu hiện tại không chính xác.',
                422
            );
        }

        // Không sử dụng lại mật khẩu hiện tại.

        if (
            password_verify(
                $newPassword,
                $account['password']
            )
        ) {

            $pdo->rollBack();

            fail(
                'Mật khẩu mới phải khác mật khẩu hiện tại.',
                422
            );
        }

        // Băm mật khẩu mới.

        $passwordHash = password_hash(
            $newPassword,
            PASSWORD_DEFAULT
        );

        // Cập nhật mật khẩu.

        $statement = $pdo->prepare(
            "UPDATE users
             SET password = ?,
                 updated_at = NOW()
             WHERE id = ?
               AND status = 'active'"
        );

        $statement->execute([
            $passwordHash,
            $id
        ]);

        if ($statement->rowCount() !== 1) {

            throw new RuntimeException(
                'Password update failed.'
            );
        }

        // Vô hiệu hóa liên kết khôi phục mật khẩu cũ.

        $statement = $pdo->prepare(
            "UPDATE password_resets
             SET used_at = NOW()
             WHERE user_id = ?
               AND used_at IS NULL"
        );

        $statement->execute([$id]);

        // Thu hồi toàn bộ Remember Token.

        $statement = $pdo->prepare(
            "DELETE FROM remember_tokens
             WHERE user_id = ?"
        );

        $statement->execute([$id]);

        $pdo->commit();

        // Tạo lại Session ID.

        session_regenerate_id(true);

        // Tạo CSRF Token mới.

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));

        // Xóa Cookie ghi nhớ đăng nhập.

        foreach (['/timkiemdothatlac/', '/'] as $cookiePath) {

            setcookie(
                'remember_login',
                '',
                [
                    'expires' => time() - 3600,
                    'path' => $cookiePath,
                    'httponly' => true,
                    'samesite' => 'Lax',
                    'secure' =>
                        !empty($_SERVER['HTTPS'])
                        && $_SERVER['HTTPS'] !== 'off'
                ]
            );
        }

        unset($_COOKIE['remember_login']);

        reply([
            'success' => true,
            'message' => 'Đổi mật khẩu thành công.',
            'csrf_token' => $_SESSION['csrf_token']
        ]);

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'CHANGE_PASSWORD: '
            . $error->getMessage()
        );

        fail(
            'Không thể đổi mật khẩu. Vui lòng thử lại.',
            500
        );
    }
}

        if (
            !is_string($_POST['full_name'] ?? null)
            || !is_string($_POST['phone'] ?? null)
        ) {
            fail('Dữ liệu không hợp lệ.', 422);
        }

        $name = trim($_POST['full_name']);

        $phone = trim($_POST['phone']);

        // Kiểm tra dữ liệu UTF-8.
        if (
            !mb_check_encoding($name, 'UTF-8')
            || !mb_check_encoding($phone, 'UTF-8')
        ) {
            fail('Dữ liệu không hợp lệ.', 422);
        }

        // Chuẩn hóa khoảng trắng trong họ tên.
        $name = trim(
            preg_replace('/\s+/u', ' ', $name) ?? $name
        );

        // Chuẩn hóa số điện thoại.
        $phone = preg_replace(
            '/[ .-]+/',
            '',
            $phone
        ) ?? $phone;

        // 8. Kiểm tra dữ liệu

        if (
            $name === ''
            || mb_strlen($name, 'UTF-8') > 100
            || preg_match('/[\x00-\x1F\x7F]/u', $name)
        ) {

            fail(
                'Họ tên phải từ 1 đến 100 ký tự hợp lệ.',
                422
            );
        }

        if (
            $phone !== ''
            && !preg_match(
                '/^\+?[0-9]{9,15}$/D',
                $phone
            )
        ) {

            fail(
                'Số điện thoại không hợp lệ.',
                422
            );
        }

        
        // 9. Xử lý ảnh đại diện

$path = $user['avatar'];

$upload = $_FILES['avatar'] ?? null;

if ($upload !== null) {

    // Kiểm tra cấu trúc dữ liệu tải lên.
    if (
        !is_array($upload)
        || !is_int($upload['error'] ?? null)
        || !is_string($upload['tmp_name'] ?? null)
    ) {
        fail(
            'Dữ liệu ảnh đại diện không hợp lệ.',
            422
        );
    }

    if ($upload['error'] !== UPLOAD_ERR_NO_FILE) {

        // Kiểm tra lỗi dung lượng.
        if (
            $upload['error'] === UPLOAD_ERR_INI_SIZE
            || $upload['error'] === UPLOAD_ERR_FORM_SIZE
        ) {

            fail(
                'Ảnh đại diện vượt quá giới hạn dung lượng.',
                422
            );
        }

        // Kiểm tra lỗi tải lên.
        if (
            $upload['error'] !== UPLOAD_ERR_OK
            || !is_uploaded_file($upload['tmp_name'])
        ) {

            fail(
                'Không thể tải ảnh đại diện lên.',
                422
            );
        }

        // Kiểm tra dung lượng thực tế.
        $actualSize = filesize(
            $upload['tmp_name']
        );

        $maxSize = 2 * 1024 * 1024;

        if (
            $actualSize === false
            || $actualSize <= 0
        ) {

            fail(
                'Tệp ảnh không có dữ liệu.',
                422
            );
        }

        if ($actualSize > $maxSize) {

            fail(
                'Ảnh đại diện không được vượt quá 2MB.',
                422
            );
        }

        // Kiểm tra MIME thực tế.
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        $mime = $finfo->file(
            $upload['tmp_name']
        );

        $allowedTypes = [

            'image/jpeg' => 'jpg',

            'image/png' => 'png'

        ];

        $ext = $allowedTypes[$mime] ?? null;

        // Kiểm tra cấu trúc và kích thước ảnh.
        $info = @getimagesize(
            $upload['tmp_name']
        );

        if (
            !$ext
            || !$info
            || ($info['mime'] ?? '') !== $mime
            || $info[0] <= 0
            || $info[1] <= 0
            || $info[0] > 4096
            || $info[1] > 4096
        ) {

            fail(
                'Ảnh JPG/PNG không hợp lệ.',
                422
            );
        }

        // Kiểm tra thư mục lưu ảnh.
        $dir = ROOT_PATH . '/uploads/avatars';

        if (
            !is_dir($dir)
            && !mkdir($dir, 0755, true)
            && !is_dir($dir)
        ) {

            throw new RuntimeException(
                'Không thể tạo thư mục ảnh.'
            );
        }

        if (!is_writable($dir)) {

            throw new RuntimeException(
                'Thư mục ảnh không có quyền ghi.'
            );
        }

        // Tạo tên ảnh ngẫu nhiên.
        $filename =

            bin2hex(random_bytes(24))

            . '.'

            . $ext;

        $target = $dir . '/' . $filename;

        // Lưu ảnh đại diện.
        if (
            !move_uploaded_file(
                $upload['tmp_name'],
                $target
            )
        ) {

            throw new RuntimeException(
                'Không thể lưu ảnh đại diện.'
            );
        }

        $newFile = $target;

        $path = 'uploads/avatars/' . $filename;
    }
}

        // 10. Cập nhật database

        $pdo->beginTransaction();

        // Khóa tài khoản để tránh cập nhật đồng thời.
        $lockStatement = $pdo->prepare(

            "SELECT avatar, status, role
            FROM users
            WHERE id = :id
            FOR UPDATE"

        );

        $lockStatement->execute([

            'id' => $id

        ]);

        $currentUser = $lockStatement->fetch(
            PDO::FETCH_ASSOC
        );

        // Kiểm tra lại trạng thái tài khoản.
        if (
            !$currentUser
            || $currentUser['status'] !== 'active'
            || $currentUser['role'] !== 'user'
        ) {

            throw new RuntimeException(
                'Tài khoản không còn quyền cập nhật.'
            );
        }

        // Lấy đường dẫn ảnh cũ mới nhất.
        $oldAvatar = $currentUser['avatar'];

        // Nếu không tải ảnh mới thì giữ ảnh hiện tại.
        if ($newFile === null) {

            $path = $oldAvatar;
        }

        // Cập nhật thông tin hồ sơ.
        $sql = "UPDATE users

                SET full_name = :name,

                    phone = :phone,

                    avatar = :avatar,

                    updated_at = NOW()

                WHERE id = :id

                AND status = 'active'

                AND role = 'user'";

        $update = $pdo->prepare($sql);

        $update->execute([

            'name' => $name,

            'phone' => $phone,

            'avatar' => $path,

            'id' => $id

        ]);

        // Hoàn tất cập nhật database.
        $pdo->commit();

        // Đánh dấu ảnh mới đã được lưu thành công.
        $newFile = null;


        // ==========================================
        // 10.1. XÓA ẢNH ĐẠI DIỆN CŨ
        // ==========================================

        if (
            is_string($oldAvatar)
            && $oldAvatar !== $path
            && preg_match(
                '~^uploads/avatars/[a-f0-9]{48}\.(jpg|png)$~D',
                $oldAvatar
            )
        ) {

            try {

                // Kiểm tra ảnh cũ còn được sử dụng không.
                $checkAvatar = $pdo->prepare(

                    "SELECT COUNT(*)
                    FROM users
                    WHERE avatar = ?"

                );

                $checkAvatar->execute([$oldAvatar]);

                $referenceCount = (int)
                    $checkAvatar->fetchColumn();

                if ($referenceCount === 0) {

                    $avatarDirectory = realpath(
                        ROOT_PATH . '/uploads/avatars'
                    );

                    $oldFile = ROOT_PATH . '/' . $oldAvatar;

                    $realOldFile = realpath($oldFile);

                    if (
                        $avatarDirectory !== false
                        && $realOldFile !== false
                        && dirname($realOldFile) === $avatarDirectory
                        && is_file($realOldFile)
                        && !is_link($oldFile)
                    ) {

                        if (!@unlink($realOldFile)) {

                            error_log(
                                'PROFILE: Cannot remove old avatar.'
                            );
                        }
                    }
                }

            } catch (Throwable $cleanupError) {

                // Không báo cập nhật thất bại vì
                // database đã được cập nhật thành công.

                error_log(
                    'PROFILE_AVATAR_CLEANUP: '
                    . $cleanupError->getMessage()
                );
            }
        }


        // ==========================================
        // 10.2. ĐỒNG BỘ THÔNG TIN TRẢ VỀ
        // ==========================================

        $user['full_name'] = $name;

        $user['phone'] = $phone;

        $user['avatar'] = $path;

        $_SESSION['full_name'] = $name;
            }

    unset($user['status']);

    // 11. Kiểm tra đường dẫn ảnh
    if (
        !is_string($user['avatar'])
        || !preg_match(
            '~^uploads/avatars/[a-zA-Z0-9_-]+\.(jpg|jpeg|png)$~D',
            $user['avatar']
        )
    ) {
        $user['avatar'] = null;
    }

    // 12. Trả kết quả
    reply([
        'success' => true,

        'user' => $user,

        'csrf_token' => $_SESSION['csrf_token'],

        'message' => $method === 'POST'
            ? 'Cập nhật hồ sơ thành công.'
            : ''
    ]);

} catch (Throwable $error) {

    // Hoàn tác nếu transaction chưa hoàn tất.
    if (
        isset($pdo)
        && $pdo instanceof PDO
        && $pdo->inTransaction()
    ) {

        $pdo->rollBack();
    }

    // Xóa ảnh mới nếu cập nhật thất bại.
    if (
        is_string($newFile)
        && is_file($newFile)
        && !is_link($newFile)
    ) {

        if (!@unlink($newFile)) {

            error_log(
                'PROFILE: Cannot remove temporary avatar.'
            );
        }
    }

    error_log(

        'PROFILE: '

        . $error->getMessage()

    );

    fail(

        'Không thể xử lý hồ sơ. Vui lòng thử lại.',

        500

    );
}
