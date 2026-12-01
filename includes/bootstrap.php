<?php
declare(strict_types=1);

/**
 * Loaded by every page: config, security headers, session, DB, helpers.
 */

$GLOBALS['CONFIG'] = require __DIR__ . '/../config.php';

function config(string $key, mixed $default = null): mixed
{
    $val = $GLOBALS['CONFIG'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($val) || !array_key_exists($part, $val)) {
            return $default;
        }
        $val = $val[$part];
    }
    return $val;
}

date_default_timezone_set((string) config('timezone', 'Asia/Kolkata'));

// ---- error handling -------------------------------------------------------
if (config('debug', false)) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $e): void {
        error_log((string) $e);
        http_response_code(500);
        echo 'Something went wrong. Please try again later.';
    });
}

// ---- refuse to run with the placeholder secret ----------------------------
$secret = (string) config('app_secret', '');
if (str_contains($secret, 'CHANGE_ME') || strlen($secret) < 32) {
    http_response_code(500);
    exit('Setup needed: open config.php and set a long random "app_secret" (see comment there).');
}

// ---- security headers -----------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ---- session --------------------------------------------------------------
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name((string) config('session_name', 'qrr_session'));
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// ---- database -------------------------------------------------------------
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $c   = (array) config('db');
    $dsn = "mysql:host={$c['host']};dbname={$c['name']};charset={$c['charset']}";
    $pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,   // real prepared statements = real SQL-injection protection
    ]);
    $pdo->exec("SET time_zone = '+00:00'");       // everything in the DB is UTC
    return $pdo;
}

// ---- small helpers --------------------------------------------------------
/** HTML-escape. Use on EVERY value printed into a page. */
function e(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Host-relative URL inside this app, e.g. url('admin/qrs.php') => /qr_rewards/admin/qrs.php */
function url(string $path = ''): string
{
    $base = rtrim((string) parse_url((string) config('app_url'), PHP_URL_PATH), '/');
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function client_ip(): string
{
    // REMOTE_ADDR only: X-Forwarded-For can be spoofed unless you run behind a trusted proxy.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function fmt_dt(?string $utc): string
{
    if (!$utc) {
        return '-';
    }
    $d = new DateTime($utc, new DateTimeZone('UTC'));
    $d->setTimezone(new DateTimeZone((string) config('timezone', 'Asia/Kolkata')));
    return $d->format('d M Y, H:i');
}

// ---- CSRF -----------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): void
{
    $t = $_POST['csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(419);
        exit('Invalid or expired form. Please go back, refresh the page and try again.');
    }
}

// ---- flash messages -------------------------------------------------------
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---- auth -----------------------------------------------------------------
/** The logged-in user, re-read from the DB every request (so blocking/demoting takes effect at once). */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['user_id'])) {
        $st = db()->prepare(
            "SELECT id, email, name, picture, role, status, coin_balance
               FROM users WHERE id = ? AND status = 'active'"
        );
        $st->execute([(int) $_SESSION['user_id']]);
        $user = $st->fetch() ?: null;
        if ($user === null) {
            unset($_SESSION['user_id']);
        }
    }
    return $user;
}

function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        redirect('index.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('403 - Admins only.');
    }
    return $u;
}

// ---- QR tokens ------------------------------------------------------------
// Token in the QR URL = public_id + "." + first 32 chars of base64url(HMAC-SHA256(secret, public_id)).
// Forged tokens are rejected without touching the database.
function qr_sign(string $publicId): string
{
    $mac = hash_hmac('sha256', 'qr:' . $publicId, (string) config('app_secret'), true);
    return substr(rtrim(strtr(base64_encode($mac), '+/', '-_'), '='), 0, 32);
}

function qr_token(string $publicId): string
{
    return $publicId . '.' . qr_sign($publicId);
}

/** Returns the public_id if the token is well-formed AND correctly signed, else null. */
function qr_parse_token(string $token): ?string
{
    if (!preg_match('/^([a-f0-9]{32})\.([A-Za-z0-9_-]{32})$/', $token, $m)) {
        return null;
    }
    return hash_equals(qr_sign($m[1]), $m[2]) ? $m[1] : null;
}

function qr_url(string $publicId): string
{
    return rtrim((string) config('app_url'), '/') . '/r.php?c=' . qr_token($publicId);
}

// ---- audit log ------------------------------------------------------------
function audit(?int $actorId, string $action, string $entity, ?int $entityId = null, array $meta = []): void
{
    $st = db()->prepare(
        'INSERT INTO audit_log (actor_user_id, action, entity, entity_id, ip, meta) VALUES (?,?,?,?,?,?)'
    );
    $st->execute([$actorId, $action, $entity, $entityId, client_ip(), $meta ? json_encode($meta) : null]);
}
