
<?php
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/Database.php';

// Capture the active session details before destroying the session.
$userId = isset($_SESSION['user_id'])
    ? (int) $_SESSION['user_id']
    : 0;

$bridgeId = isset($_SESSION['mcp_bridge_id'])
    ? (string) $_SESSION['mcp_bridge_id']
    : '';

// Revoke the database-backed MCP browser session.
if (
    $userId > 0 &&
    preg_match('/^[a-f0-9]{64}$/', $bridgeId)
) {
    try {
        $db = Database::getConnection();

        $stmt = $db->prepare(
            "UPDATE mcp_bridge_sessions
             SET revoked_at = UTC_TIMESTAMP(),
                 expires_at = UTC_TIMESTAMP()
             WHERE id = ?
               AND user_id = ?
               AND revoked_at IS NULL"
        );

        $stmt->execute([$bridgeId, $userId]);
    } catch (Throwable $e) {
        // Logout must continue even if database revocation fails.
        error_log('StudySync MCP logout revocation error: ' . $e->getMessage());
    }
}

// Clear all PHP session data.
$_SESSION = [];

// Expire the session cookie.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the old session.
session_destroy();

// Start a fresh session for the logout message.
session_start();

set_flash('success', 'You have been logged out.');

redirect('login.php');
