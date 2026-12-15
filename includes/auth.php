
<?php
require_once __DIR__ . '/../config/database.php';
function clearRememberCookie(): void
{
    setcookie(

        'remember_login',

        '',

        [

            'expires' => time() - 3600,

            'path' => '/timkiemdothatlac/',

            'secure' =>
                !empty($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off',

            'httponly' => true,

            'samesite' => 'Lax'

        ]

    );

    unset($_COOKIE['remember_login']);
}


function currentUser(PDO $pdo): ?array
{
    if (!empty($_SESSION['user_id'])) {
        $statement = $pdo->prepare(
            "SELECT id, full_name, email,
                    student_code, role, status
             FROM users
             WHERE id = :id
               AND status = 'active'
             LIMIT 1"
        );

        $statement->execute([
            'id' => $_SESSION['user_id']
        ]);

        $user = $statement->fetch();

        if ($user) {
            $_SESSION['role'] = $user['role'];
            return $user;
        }

        unset(
            $_SESSION['user_id'],
            $_SESSION['role'],
            $_SESSION['full_name']
        );
    }
    return null;
}


function restoreRememberLogin(PDO $pdo): ?array
{
    $cookie = $_COOKIE['remember_login'] ?? '';

    if ($cookie === '') {
        return null;
    }

    if (

        !is_string($cookie)

        || !preg_match(

            '/^([a-f0-9]{32}):([a-f0-9]{64})$/D',

            $cookie,

            $matches

        )

    ) {

        clearRememberCookie();

        return null;
    }

    $selector = $matches[1];

    $validator = $matches[2];

    $statement = $pdo->prepare(

        "SELECT

            remember_tokens.id AS token_id,

            remember_tokens.token_hash,

            remember_tokens.expires_at,

            users.id,

            users.full_name,

            users.email,

            users.student_code,

            users.role,

            users.status

         FROM remember_tokens

         INNER JOIN users
            ON users.id = remember_tokens.user_id

         WHERE remember_tokens.selector = :selector

         AND remember_tokens.expires_at > NOW()

         AND users.status = 'active'

         AND users.role IN ('user', 'admin')

         LIMIT 1"

    );

    $statement->execute([

        'selector' => $selector

    ]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$user) {

        clearRememberCookie();

        return null;
    }

    $hash = hash('sha256', $validator);

    if (!hash_equals($user['token_hash'], $hash)) {

        clearRememberCookie();

        return null;
    }

    // Tạo Validator mới sau mỗi lần
    // khôi phục phiên đăng nhập.

    $newValidator = bin2hex(random_bytes(32));

    $newHash = hash('sha256', $newValidator);

    $update = $pdo->prepare(

        "UPDATE remember_tokens

         INNER JOIN users

            ON users.id = remember_tokens.user_id

         SET remember_tokens.token_hash = :new_hash

         WHERE remember_tokens.id = :id

         AND remember_tokens.token_hash = :old_hash

         AND remember_tokens.expires_at > NOW()

         AND users.status = 'active'"

    );

    $update->execute([

        'new_hash' => $newHash,

        'id' => $user['token_id'],

        'old_hash' => $hash

    ]);

    if ($update->rowCount() !== 1) {

        // Token có thể đã được luân chuyển
        // bởi một yêu cầu đồng thời.

        return null;
    }

    setcookie(

        'remember_login',

        $selector . ':' . $newValidator,

        [

            'expires' => strtotime(
                $user['expires_at']
            ),

            'path' => '/timkiemdothatlac/',

            'httponly' => true,

            'samesite' => 'Lax',

            'secure' =>
                !empty($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off'

        ]

    );

    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) $user['id'];

    $_SESSION['full_name'] = $user['full_name'];

    $_SESSION['role'] = $user['role'];

    $_SESSION['login_time'] = time();

    $_SESSION['login_attempts'] = 0;

    $_SESSION['login_locked_until'] = 0;

    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));

    return currentUser($pdo);
}

function authenticatedUser(PDO $pdo): ?array
{
    $user = currentUser($pdo);
    if ($user) {
        return $user;
    }
    return restoreRememberLogin($pdo);
}

function requireLogin(PDO $pdo): array
{
    $user = authenticatedUser($pdo);
    if (!$user) {
        header(
            'Location: ' . BASE_URL . '/frontend/html/login.html'
        );
        exit;
    }
    return $user;
}


function requireAdmin(PDO $pdo): array
{
    $user = requireLogin($pdo);
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Bạn không có quyền truy cập trang này.');
    }
    return $user;
}
