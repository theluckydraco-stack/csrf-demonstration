<?php
declare(strict_types=1);

// Keep PHP diagnostics in the server log, not in HTTP response bodies.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

function text(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function posted(string $name): string
{
    $value = $_POST[$name] ?? '';
    return is_string($value) ? $value : '';
}
function deny(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message . "\n");
}
function returnToAccount(): never
{
    header('Location: /account/', true, 303);
    exit;
}
function requireToken(): void
{
    if (!hash_equals($_SESSION['csrf_token'], posted('csrf_token'))) {
        deny(403, 'Forbidden: missing or invalid CSRF token.');
    }
}

$vulnerable = getenv('DEMO_MODE') === 'vulnerable';
$dataDirectory = dirname(__DIR__, 2) . '/data';
$database = $dataDirectory . '/demo.sqlite';
if (!is_file($database)) {
    deny(503, 'Run php init.php first.');
}
// The built-in server changes its working directory to the requested script.
// Resolve session files from this source file rather than from that directory.
$sessionDirectory = $dataDirectory . '/sessions';
if ((!is_dir($sessionDirectory) && !@mkdir($sessionDirectory, 0700, true)
        && !is_dir($sessionDirectory)) || !is_writable($sessionDirectory)) {
    deny(503, 'Session storage is unavailable. Check the project folder permissions.');
}
session_save_path($sessionDirectory);

header('Cache-Control: no-store');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('COMM047_SESSION');
session_set_cookie_params([
    'path' => '/account/',
    'secure' => false, // The development servers use loopback HTTP.
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (!session_start()) {
    deny(503, 'Session storage is unavailable. Check the project folder permissions.');
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

$db = new PDO('sqlite:' . $database);
$userId = $_SESSION['user_id'] ?? null;
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = posted('action');
    if ($action === 'login') {
        requireToken();
        $lookup = $db->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $lookup->execute([posted('username')]);
        $account = $lookup->fetch(PDO::FETCH_ASSOC);
        if ($account && password_verify(posted('password'), $account['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            returnToAccount();
        }
        http_response_code(401);
        $loginError = 'Invalid username or password.';
    } elseif ($action === 'update_email') {
        if ($userId === null) {
            deny(401, 'Sign in before changing the notification email.');
        }
        if (!$vulnerable) {
            requireToken();
        }
        $email = posted('email');
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            deny(400, 'Enter a valid email address.');
        }
        $update = $db->prepare('UPDATE users SET notification_email = ? WHERE id = ?');
        $update->execute([$email, $userId]);
        returnToAccount();
    } elseif ($action === 'logout') {
        requireToken();
        $_SESSION = [];
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => '/account/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_destroy();
        returnToAccount();
    } else {
        deny(400, 'Unknown action.');
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, POST');
    deny(405, 'Method not allowed.');
}

$account = null;
if ($userId !== null) {
    $lookup = $db->prepare('SELECT username, notification_email FROM users WHERE id = ?');
    $lookup->execute([$userId]);
    $account = $lookup->fetch(PDO::FETCH_ASSOC);
}
$token = text($_SESSION['csrf_token']);
?>
<!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Site A | Notification settings</title>
<main>
    <h1>Site A — Notification settings</h1>
    <p>Demo mode: <?= $vulnerable ? 'Vulnerable' : 'Protected' ?></p>
    <?php if (!$account): ?>
        <h2>Sign in</h2>
        <?php if ($loginError !== ''): ?>
            <p role="alert"><?= text($loginError) ?></p>
        <?php endif; ?>
        <form method="post" action="/account/">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <p><label>Username <input name="username" autocomplete="username" required></label></p>
            <p><label>Password <input type="password" name="password" autocomplete="current-password" required></label></p>
            <button type="submit">Sign in</button>
        </form>
    <?php else: ?>
        <p>Signed in as <?= text($account['username']) ?></p>
        <p>Saved notification email: <strong id="saved-email"><?= text($account['notification_email']) ?></strong></p>
        <form method="post" action="/account/">
            <input type="hidden" name="action" value="update_email">
            <?php if (!$vulnerable): ?>
                <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <?php endif; ?>
            <label>New email <input type="email" name="email" maxlength="254" required></label>
            <button type="submit">Save email</button>
        </form>
        <form method="post" action="/account/">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= $token ?>">
            <p><button type="submit">Sign out</button></p>
        </form>
    <?php endif; ?>
</main>
</html>
