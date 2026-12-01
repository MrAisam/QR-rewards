<?php
declare(strict_types=1);

/**
 * QR landing page:  /r.php?c=<token>
 *  - not logged in  -> remember the QR, show Google login; coins are credited right after login
 *  - logged in      -> show the reward and a "Claim" button (a POST, so link-preview bots can't spend codes)
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/redeem.php';

$raw   = $_POST['c'] ?? $_GET['c'] ?? '';
$token = is_string($raw) ? substr($raw, 0, 80) : '';
$publicId = qr_parse_token($token);
$user = current_user();

$result = null;   // set after a claim attempt
$qr = null;       // public info shown to logged-in users

if (is_post()) {
    csrf_verify();
    if (!$user) {
        redirect('index.php');
    }
    $result = redeem_qr((int) $user['id'], $token);
    $user = current_user();   // not cached stale: re-read balance below
} elseif ($publicId !== null && !$user) {
    $_SESSION['pending_qr'] = ['token' => $token, 'at' => time()];
}

if ($publicId !== null && $user && $result === null) {
    $st = db()->prepare(
        'SELECT coin_value, status, (expires_at IS NOT NULL AND expires_at <= NOW()) AS is_expired
           FROM qr_codes WHERE public_id = ?'
    );
    $st->execute([$publicId]);
    $qr = $st->fetch() ?: null;
}

$pageTitle = 'Reward QR';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow center">
<?php if ($result !== null): ?>
    <div class="big-icon"><?= $result['ok'] ? '🎉' : '⚠️' ?></div>
    <h1><?= $result['ok'] ? '+' . (int) $result['coins'] . ' coins' : 'Not credited' ?></h1>
    <p class="<?= $result['ok'] ? 'ok-text' : 'error-text' ?>"><?= e($result['message']) ?></p>
    <?php if ($result['ok']): ?><p class="muted">New balance: <strong><?= (int) $result['balance'] ?></strong> coins</p><?php endif; ?>
    <a class="btn" href="<?= e(url('dashboard.php')) ?>">Go to my coins</a>

<?php elseif ($publicId === null): ?>
    <div class="big-icon">❌</div>
    <h1>Invalid QR code</h1>
    <p class="muted">This code isn't recognised. Make sure you scanned the whole code.</p>

<?php elseif (!$user): ?>
    <div class="big-icon">🎁</div>
    <h1>You found a reward!</h1>
    <p class="muted">Sign in with Google and your coins will be added automatically.</p>
    <div class="google-slot"><?php require __DIR__ . '/includes/google_button.php'; ?></div>

<?php elseif ($qr === null): ?>
    <div class="big-icon">❌</div>
    <h1>Invalid QR code</h1>
    <p class="muted">This code isn't recognised.</p>

<?php elseif ($qr['status'] === 'redeemed'): ?>
    <div class="big-icon">✅</div><h1>Already used</h1>
    <p class="muted">This QR code has already been redeemed.</p>
<?php elseif ($qr['status'] === 'revoked' || (int) $qr['is_expired'] === 1): ?>
    <div class="big-icon">⏰</div><h1>No longer valid</h1>
    <p class="muted">This QR code has expired or was cancelled.</p>

<?php else: ?>
    <div class="big-icon">🎁</div>
    <h1><?= (int) $qr['coin_value'] ?> coins</h1>
    <p class="muted">Hi <?= e($user['name'] ?: $user['email']) ?>, tap below to add them to your balance.</p>
    <form method="post" action="<?= e(url('r.php')) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="c" value="<?= e($token) ?>">
        <button class="btn big">Claim coins</button>
    </form>
<?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
