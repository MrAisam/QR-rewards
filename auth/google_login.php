<?php
declare(strict_types=1);

/**
 * Receives the Google ID token (JWT) from the browser, verifies it with Google,
 * creates/updates the user, starts a session, and redeems a pending QR if there is one.
 * Responds with JSON.
 */
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/redeem.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (!is_post()) {
    json_out(['ok' => false, 'error' => 'POST only.'], 405);
}

$csrf = $_POST['csrf'] ?? '';
if (!is_string($csrf) || !hash_equals(csrf_token(), $csrf)) {
    json_out(['ok' => false, 'error' => 'Session expired. Refresh the page and try again.'], 419);
}

$credential = $_POST['credential'] ?? '';
if (!is_string($credential) || $credential === '' || strlen($credential) > 4096) {
    json_out(['ok' => false, 'error' => 'Missing Google credential.'], 400);
}

/**
 * Ask Google to validate the token. (Fine for a learning project. For production use the
 * official google/apiclient library, which verifies the signature locally.)
 */
function verify_google_token(string $idToken): ?array
{
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
    $ca = (string) config('ca_bundle', '');
    if ($ca !== '') {
        $opts[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false) {
        error_log('Google tokeninfo curl error: ' . curl_error($ch));
    }
    curl_close($ch);

    if ($body === false || $code !== 200) {
        return null;
    }
    $claims = json_decode($body, true);
    return is_array($claims) ? $claims : null;
}

$claims = verify_google_token($credential);
if ($claims === null) {
    json_out(['ok' => false, 'error' => 'Could not verify your Google login. Please try again.'], 401);
}

// ---- validate the claims ourselves (never trust, always check) ----
$validIssuer = in_array($claims['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true);
$validAud    = hash_equals((string) config('google_client_id'), (string) ($claims['aud'] ?? ''));
$notExpired  = (int) ($claims['exp'] ?? 0) > time();
$emailOk     = in_array($claims['email_verified'] ?? '', ['true', true], true);
$sub         = (string) ($claims['sub'] ?? '');
$email       = strtolower(trim((string) ($claims['email'] ?? '')));

if (!$validIssuer || !$validAud || !$notExpired || !$emailOk || $sub === '' || $email === '') {
    json_out(['ok' => false, 'error' => 'Google login was rejected.'], 401);
}

$name    = mb_substr((string) ($claims['name'] ?? ''), 0, 255) ?: null;
$picture = mb_substr((string) ($claims['picture'] ?? ''), 0, 512) ?: null;
$isAdminEmail = in_array($email, array_map('strtolower', (array) config('admin_emails', [])), true);

$pdo = db();

// ---- find or create the user (identity = Google "sub", not email) ----
$st = $pdo->prepare('SELECT id, role, status FROM users WHERE google_sub = ?');
$st->execute([$sub]);
$user = $st->fetch();

if (!$user) {
    $pdo->prepare(
        'INSERT INTO users (google_sub, email, name, picture, role, last_login_at) VALUES (?,?,?,?,?,UTC_TIMESTAMP())'
    )->execute([$sub, $email, $name, $picture, $isAdminEmail ? 'admin' : 'user']);
    $userId = (int) $pdo->lastInsertId();
} else {
    $userId = (int) $user['id'];
    if ($user['status'] !== 'active') {
        json_out(['ok' => false, 'error' => 'This account has been blocked.'], 403);
    }
    $pdo->prepare('UPDATE users SET name = ?, picture = ?, last_login_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$name, $picture, $userId]);
    try {
        $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $userId]);
    } catch (PDOException $e) {
        // email already used by another row: keep the old one
    }
    if ($isAdminEmail && $user['role'] !== 'admin') {
        $pdo->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$userId]);
    }
}

// ---- log in: new session id defeats session fixation ----
$pending = $_SESSION['pending_qr'] ?? null;
session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
unset($_SESSION['pending_qr']);

// ---- credit the QR that brought them here (valid for 30 minutes) ----
if (is_array($pending) && isset($pending['token'], $pending['at']) && time() - (int) $pending['at'] < 1800) {
    $result = redeem_qr($userId, (string) $pending['token']);
    flash($result['ok'] ? 'success' : 'error', $result['message']);
}

$u = current_user();
json_out([
    'ok'       => true,
    'redirect' => url(($u && $u['role'] === 'admin' && !$pending) ? 'admin/index.php' : 'dashboard.php'),
]);
