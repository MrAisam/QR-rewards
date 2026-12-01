<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

$avail = "(status = 'active' AND (expires_at IS NULL OR expires_at > NOW()))";
$s = $pdo->query(
    "SELECT COUNT(*)                                                   AS total,
            COALESCE(SUM(status = 'redeemed'), 0)                      AS redeemed,
            COALESCE(SUM(status = 'revoked'), 0)                       AS revoked,
            COALESCE(SUM($avail), 0)                                   AS available,
            COALESCE(SUM(status = 'active' AND expires_at <= NOW()), 0) AS expired,
            COALESCE(SUM(CASE WHEN status = 'redeemed' THEN coin_value END), 0) AS coins_redeemed,
            COALESCE(SUM(CASE WHEN $avail THEN coin_value END), 0)     AS coins_available
       FROM qr_codes"
)->fetch();
$userCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$pct = (int) $s['total'] > 0 ? round(100 * (int) $s['redeemed'] / (int) $s['total']) : 0;

$batches = $pdo->query(
    "SELECT b.id, b.label, b.coin_value, b.quantity, b.created_at,
            COALESCE(SUM(q.status = 'redeemed'), 0) AS redeemed
       FROM qr_batches b LEFT JOIN qr_codes q ON q.batch_id = b.id
      GROUP BY b.id, b.label, b.coin_value, b.quantity, b.created_at
      ORDER BY b.id DESC LIMIT 8"
)->fetchAll();

$recent = $pdo->query(
    "SELECT t.created_at, t.amount, u.email, q.public_id
       FROM coin_transactions t
       JOIN users u ON u.id = t.user_id
       LEFT JOIN qr_codes q ON q.id = t.qr_code_id
      WHERE t.type = 'qr_redeem'
      ORDER BY t.id DESC LIMIT 8"
)->fetchAll();

$pageTitle = 'Admin overview';
$active = 'admin';
require __DIR__ . '/../includes/header.php';
?>
<h1>Overview</h1>

<section class="stats">
    <div class="stat"><span class="stat-n"><?= (int) $s['total'] ?></span><span class="stat-l">QR codes generated</span></div>
    <div class="stat good"><span class="stat-n"><?= (int) $s['available'] ?></span><span class="stat-l">Still available</span></div>
    <div class="stat used"><span class="stat-n"><?= (int) $s['redeemed'] ?></span><span class="stat-l">Already used</span></div>
    <div class="stat"><span class="stat-n"><?= (int) $s['expired'] + (int) $s['revoked'] ?></span><span class="stat-l">Expired / revoked</span></div>
    <div class="stat"><span class="stat-n"><?= number_format((int) $s['coins_redeemed']) ?></span><span class="stat-l">Coins given out</span></div>
    <div class="stat"><span class="stat-n"><?= number_format((int) $s['coins_available']) ?></span><span class="stat-l">Coins still claimable</span></div>
    <div class="stat"><span class="stat-n"><?= $userCount ?></span><span class="stat-l">Registered users</span></div>
</section>

<section class="card">
    <div class="row between"><strong>Usage</strong><span class="muted"><?= $pct ?>% used</span></div>
    <div class="bar"><div class="bar-fill" style="width: <?= $pct ?>%"></div></div>
    <p class="actions">
        <a class="btn" href="<?= e(url('admin/generate.php')) ?>">+ Generate QR codes</a>
        <a class="btn ghost" href="<?= e(url('admin/qrs.php')) ?>">View all QR codes</a>
    </p>
</section>

<div class="two-col">
    <section class="card">
        <h2>Latest batches</h2>
        <?php if (!$batches): ?>
            <p class="muted">Nothing yet. Generate your first batch!</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Batch</th><th class="num">Coins</th><th class="num">Used / Total</th></tr></thead>
                <tbody>
                <?php foreach ($batches as $b): ?>
                    <tr>
                        <td><a href="<?= e(url('admin/qrs.php?batch=' . (int) $b['id'])) ?>"><?= e($b['label']) ?></a><br>
                            <small class="muted"><?= e(fmt_dt($b['created_at'])) ?></small></td>
                        <td class="num"><?= (int) $b['coin_value'] ?></td>
                        <td class="num"><?= (int) $b['redeemed'] ?> / <?= (int) $b['quantity'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Latest redemptions</h2>
        <?php if (!$recent): ?>
            <p class="muted">No QR code has been redeemed yet.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>User</th><th class="num">Coins</th><th>When</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td><?= e($r['email']) ?></td>
                        <td class="num">+<?= (int) $r['amount'] ?></td>
                        <td><?= e(fmt_dt($r['created_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
