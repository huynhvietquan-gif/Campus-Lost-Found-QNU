
<?php
require_once __DIR__ . '/../config/database.php';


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
    if (
        !is_string($cookie) ||
        !preg_match(
            '/^([a-f0-9]{32}):([a-f0-9]{64})$/',
            $cookie,
            $matches
        )
    ) {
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
         LIMIT 1"
    );
    $statement->execute([
        'selector' => $selector
    ]);

    $user = $statement->fetch();

    if (!$user) {
        return null;
    }

    $hash = hash('sha256', $validator);
    if (!hash_equals($user['token_hash'], $hash)) {
        return null;
    }

    $newValidator = bin2hex(random_bytes(32));
    $newHash = hash('sha256', $newValidator);
    $update = $pdo->prepare(
        "UPDATE remember_tokens
         SET token_hash = :new_hash
         WHERE id = :id
           AND token_hash = :old_hash
           AND expires_at > NOW()"
    );

    $update->execute([
        'new_hash' => $newHash,
        'id' => $user['token_id'],
        'old_hash' => $hash
    ]);

    if ($update->rowCount() !== 1) {
        return null;
    }

    setcookie(
        'remember_login',
        $selector . ':' . $newValidator,
        [
            'expires' => strtotime($user['expires_at']),
            'path' => '/timkiemdothatlac/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS'])
                        && $_SERVER['HTTPS'] !== 'off'
        ]
    );

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];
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
