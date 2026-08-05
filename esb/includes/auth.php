<?php

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $user = null;
    if ($user !== null) {
        return $user;
    }
    $stmt = db()->prepare('SELECT id, name, email, account_type, created_at FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch() ?: null;
    if (!$user) {
        // Session pointed at a user that no longer exists.
        unset($_SESSION['user_id']);
    }
    return $user;
}

/** True if the given user (array from current_user()) is on the commercial tier. */
function is_commercial_account(?array $user): bool
{
    return ($user['account_type'] ?? 'standard') === 'commercial';
}

/**
 * Updates the current user's account tier. Only 'standard' or 'commercial'
 * are accepted; anything else is silently ignored.
 */
function set_account_type(int $userId, string $accountType): void
{
    if (!in_array($accountType, ['standard', 'commercial'], true)) {
        return;
    }
    $stmt = db()->prepare('UPDATE users SET account_type = ? WHERE id = ?');
    $stmt->execute([$accountType, $userId]);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash_set('error', 'Please log in to continue.');
        redirect('login.php');
    }
    return $user;
}

function attempt_login(string $email, string $password): bool
{
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
    $stmt->execute([trim(strtolower($email))]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, $row['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = $row['id'];
    return true;
}

/**
 * Registers a new user. Returns the new user id, or a string error message.
 */
function register_user(string $name, string $email, string $password): int|string
{
    $name = trim($name);
    $email = trim(strtolower($email));

    if ($name === '' || $email === '' || $password === '') {
        return 'All fields are required.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }

    $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        return 'An account with that email already exists.';
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = db()->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$name, $email, $hash]);

    $userId = (int) db()->lastInsertId();
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    return $userId;
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
