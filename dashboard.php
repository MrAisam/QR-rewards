<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();

$st = db()->prepare(
    'SELECT amount, balance_after, type, note, created_at
       FROM coin_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 25'
);
$st->execute([$user['id']]);
$history = $st->fetchAll();

$pageTitle = 'My coins';
$active = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<section class="card balance">
    <?php if ($user['picture']): ?>
        <img class="avatar" src="<?= e($user['picture']) ?>" alt="" referrerpolicy="no-referrer" width="64" height="64">
    <?php endif; ?>
    <div>
        <p class="muted">Hello, <?= e($user['name'] ?: $user['email']) ?></p>
        <p class="coins-big"><?= number_format((int) $user['coin_balance']) ?> <span>coins</span></p>
    </div>
</section>

<section class="card">
    <h2>Recent activity</h2>
    <?php if (!$history): ?>
        <p class="muted">No coins yet. Scan a reward QR code to get started!</p>
    <?php else: ?>
        <table class="table">
            <thead><tr><th>When</th><th>What</th><th class="num">Coins</th><th class="num">Balance</th></tr></thead>
            <tbody>
            <?php foreach ($history as $h): ?>
                <tr>
                    <td><?= e(fmt_dt($h['created_at'])) ?></td>
                    <td><?= e($h['note'] ?: $h['type']) ?></td>
                    <td class="num <?= $h['amount'] > 0 ? 'ok-text' : 'error-text' ?>"><?= ($h['amount'] > 0 ? '+' : '') . (int) $h['amount'] ?></td>
                    <td class="num"><?= (int) $h['balance_after'] ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
