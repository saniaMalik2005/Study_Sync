
<?php
date_default_timezone_set('Asia/Dhaka');

// Error handler
require_once __DIR__ . '/errors.php';

// Secure session
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Project base URL
define('BASE_URL', '/StudySync');

// Output escaping
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Redirect
function redirect(string $path): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    header('Location: ' . BASE_URL . '/' . ltrim($path, '/'));
    exit;
}

// CSRF protection
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';

    return !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

// Flash messages
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function get_flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);

        return $flash;
    }

    return null;
}

// Login check
function is_logged_in(): bool
{
    return isset($_SESSION['user_id']);
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

// Admin check
function is_admin(): bool
{
    return is_logged_in()
        && ($_SESSION['user_role'] ?? '') === 'admin';
}

function require_admin(): void
{
    require_login();

    require_once __DIR__ . '/../classes/User.php';

    $role = null;

    try {
        $role = (new User())->getRole((int)$_SESSION['user_id']);
    } catch (PDOException $ex) {
        error_log($ex->getMessage());
    }

    $_SESSION['user_role'] = $role ?? 'student';

    if ($role !== 'admin') {
        set_flash('danger', 'You do not have permission to open that page.');
        redirect('dashboard.php');
    }
}

// Theme management
function current_theme(): string
{
    $allowed = ['light', 'dark'];

    if (is_logged_in()) {
        if (!isset($_SESSION['theme'])) {
            try {
                require_once __DIR__ . '/../classes/Preferences.php';

                $saved = (new Preferences())->getTheme(
                    (int)$_SESSION['user_id']
                );

                $_SESSION['theme'] = in_array($saved, $allowed, true)
                    ? $saved
                    : 'dark';

            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $_SESSION['theme'] = 'dark';
            }
        }

        return $_SESSION['theme'];
    }

    $cookie = $_COOKIE['theme'] ?? 'dark';

    return in_array($cookie, $allowed, true)
        ? $cookie
        : 'dark';
}
