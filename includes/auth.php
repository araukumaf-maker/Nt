<?php
declare(strict_types=1);

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/config.php';

/**
 * Start a hardened PHP session for admin authentication and CSRF protection.
 */
function nt_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $currentSavePath = session_save_path();
    if ($currentSavePath === '' || !is_writable($currentSavePath)) {
        $tmpDir = sys_get_temp_dir();
        if (is_dir($tmpDir) && is_writable($tmpDir)) {
            session_save_path($tmpDir);
        }
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
    );

    session_name('NTABHAY_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Check whether the current session is authenticated as admin.
 */
function nt_is_admin(): bool
{
    nt_start_session();
    return !empty($_SESSION['nt_admin_logged_in']);
}

/**
 * Verify password against NT_ADMIN_PASSWORD (supports plain text or password_hash).
 */
function nt_verify_admin_password(string $input): bool
{
    $configured = (string) NT_ADMIN_PASSWORD;
    if ($configured === '' || $input === '') {
        return false;
    }

    if (str_starts_with($configured, '$2y$') || str_starts_with($configured, '$argon2')) {
        return password_verify($input, $configured);
    }

    return hash_equals($configured, $input);
}

/**
 * Attempt admin login and rotate the session ID on success.
 */
function nt_login(string $password): bool
{
    nt_start_session();
    if (!nt_verify_admin_password($password)) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['nt_admin_logged_in'] = true;
    $_SESSION['nt_csrf'] = bin2hex(random_bytes(32));
    return true;
}

/**
 * Log out the current admin session.
 */
function nt_logout(): void
{
    nt_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Return or generate the per-session CSRF token.
 */
function nt_csrf_token(): string
{
    nt_start_session();
    if (empty($_SESSION['nt_csrf']) || !is_string($_SESSION['nt_csrf'])) {
        $_SESSION['nt_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['nt_csrf'];
}

/**
 * Validate a submitted CSRF token against the session token.
 */
function nt_verify_csrf(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals(nt_csrf_token(), $token);
}
