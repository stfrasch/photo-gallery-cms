<?php
declare(strict_types=1);

// Use an admin-specific cookie and a short idle timeout to isolate dashboard sessions.
$sessionCookieName = 'atelier_gallery';
$sessionCookieSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'admin.php') {
    session_name($sessionCookieName);
    $sessionCookieOptions = [
        'httponly' => true,
        'secure' => $sessionCookieSecure,
        'samesite' => 'Lax',
        'path' => '/admin.php',
    ];
    session_set_cookie_params($sessionCookieOptions);
    session_start();

    if (isset($_COOKIE[session_name()])) {
        setcookie(
            session_name(),
            '',
            array_replace($sessionCookieOptions, ['expires' => time() - 3600, 'path' => '/'])
        );
        setcookie(session_name(), session_id(), $sessionCookieOptions);
    }

    $now = time();
    if (isset($_SESSION['admin_id'])) {
        $lastActivity = $_SESSION['last_activity'] ?? null;
        // Missing, invalid, future, or five-minute-old activity timestamps expire the session.
        if (!is_int($lastActivity) || $lastActivity > $now || $now - $lastActivity >= 300) {
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION['session_expired'] = true;
        } else {
            $_SESSION['last_activity'] = $now;
        }
    }
} elseif (isset($_COOKIE[$sessionCookieName])) {
    // Public pages remove stale admin cookies before rendering.
    setcookie($sessionCookieName, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => true,
        'secure' => $sessionCookieSecure,
        'samesite' => 'Lax',
    ]);
}

// Environment variables allow deployment-specific database credentials without code changes.
$dbHost = getenv('DB_HOST') ?: '127.0.0.1';
$dbName = getenv('DB_NAME') ?: 'atelier_gallery';
$dbUser = getenv('DB_USER') ?: '<youruser>';
$dbPassword = getenv('DB_PASSWORD') ?: '<yourpwd>';

$pdo = new PDO(
    "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
    $dbUser,
    $dbPassword,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

function h(?string $value): string
{
    // Escape text for HTML output; null values render as an empty string.
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals(csrf_token(), $submittedToken)) {
        http_response_code(400);
        exit('The form expired. Please go back, refresh the page, and try again.');
    }
}

function is_admin(): bool
{
    return isset($_SESSION['admin_id']);
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}
