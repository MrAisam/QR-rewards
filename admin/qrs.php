<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();
$pdo = db();

// ---- filters (all validated / whitelisted) ----
const STATUS_FILTERS = ['all', 'available', 'redeemed', 'revoked', 'expired'];
$src = is_post() ? $_POST : $_GET;
$batchId = filter_var($src['batch'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
$statusIn = $src['status'] ?? 'all';
$status  = is_string($statusIn) && in_array($statusIn, STATUS_FILTERS, true) ? $statusIn : 'all';
$page    = max(1, (int) filter_var($src['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]]));
$perPage = 48;

$filters = array_filter(['batch' => $batchId ?: null, 'status' => $status !== 'all' ? $status : null, 'page' => $page > 1 ? $page : null]);

// ---- revoke action ----
if (is_post() && ($_POST['action'] ?? '') === 'revoke') {
    csrf_verify();
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id) {
        $st = $pdo->prepare("UPDATE qr_codes SET status = 'revoked' WHERE id = ? AND status = 'active'");
        $st->execute([$id]);
        if ($st->rowCount() === 1) {
            audit((int) $admin['id'], 'qr.revoke', 'qr_code', $id);
            flash('success', "QR #{$id} revoked.");
        } else {
            flash('error', 'That QR could not be revoked (already used or revoked).');
        }
    }
    header('Location: ' . url('admin/qrs.php') . ($filters ? '?' . http_build_query($filters) : ''));
    exit;
}

// ---- query ----
$where = [];
$params = [];
if ($batchId) {
    $where[] = 'q.batch_id = ?';
    $params[] = $batchId;
}
switch ($status) {
    case 'available': $where[] = "q.status = 'active' AND (q.expires_at IS NULL OR q.expires_at > NOW())"; break;
    case 'expired':   $where[] = "q.status = 'active' AND q.expires_at <= NOW()"; break;
    case 'redeemed':  $where[] = "q.status = 'redeemed'"; break;
    case 'revoked':   $where[] = "q.status = 'revoked'"; break;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT COUNT(*) FROM qr_codes q $whereSql");
$st->execute($params);
$total = (int) $st->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);

$st = $pdo->prepare(
    "SELECT q.id, q.public_id, q.coin_value, q.status, q.expires_at, q.redeemed_at,
            (q.expires_at IS NOT NULL AND q.expires_at <= NOW()) AS is_expired,
            b.label AS batch_label, u.email AS redeemed_email
       FROM qr_codes q
       JOIN qr_batches b ON b.id = q.batch_id
       LEFT JOIN users u ON u.id = q.redeemed_by
       $whereSql
      ORDER BY q.id DESC
      LIMIT ? OFFSET ?"
);
foreach ($params as $i => $p) {
    $st->bindValue($i + 1, $p, PDO::PARAM_INT);
}
$st->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$st->bindValue(count($params) + 2, ($page - 1) * $perPage, PDO::PARAM_INT);
$st->execute();
$codes = $st->fetchAll();

$batchList = $pdo->query('SELECT id, label, quantity FROM qr_batches ORDER BY id DESC LIMIT 100')->fetchAll();

function page_link(array $filters, int $page): string
{
    $f = $filters;
    $f['page'] = $page;
    if ($page <= 1) {
        unset($f['page']);
    }
    return url('admin/qrs.php') . ($f ? '?' . http_build_query($f) : '');
}

$pageTitle = 'QR codes';
$active = 'qrs';
$extraScripts = [
    'https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js',
    url('assets/qr-grid.js'),
];
require __DIR__ . '/../includes/header.php';
?>
<div class="row between wrap-row">
    <h1>QR codes <small class="muted">(<?= $total ?>)</small></h1>
    <div class="actions">
        <button type="button" class="btn ghost" onclick="window.print()">🖨 Print</button>
        <a class="btn" href="<?= e(url('admin/generate.php')) ?>">+ Generate</a>
    </div>
</div>

<form method="get" class="filters card">
    <label>Batch
        <select name="batch">
            <option value="">All batches</option>
            <?php foreach ($batchList as $b): ?>
                <option value="<?= (int) $b['id'] ?>" <?= $batchId === (int) $b['id'] ? 'selected' : '' ?>>
                    <?= e($b['label']) ?> (<?= (int) $b['quantity'] ?>)
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Status
        <select name="status">
            <?php foreach (STATUS_FILTERS as $sf): ?>
                <option value="<?= e($sf) ?>" <?= $status === $sf ? 'selected' : '' ?>><?= e(ucfirst($sf)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <button class="btn small">Filter</button>
</form>

<?php if (!$codes): ?>
    <p class="card muted">No QR codes match these filters.</p>
<?php else: ?>
    <div class="qr-grid">
        <?php foreach ($codes as $c):
            $state = $c['status'] === 'redeemed' ? 'redeemed'
                : ($c['status'] === 'revoked' ? 'revoked'
                : ((int) $c['is_expired'] === 1 ? 'expired' : 'available'));
            ?>
            <article class="qr-card is-<?= e($state) ?>">
                <div class="qr-box" data-url="<?= e(qr_url($c['public_id'])) ?>" data-name="qr-<?= (int) $c['id'] ?>"></div>
                <div class="qr-meta">
                    <strong><?= (int) $c['coin_value'] ?> coins</strong>
                    <span class="badge <?= e($state) ?>"><?= e(ucfirst($state)) ?></span>
                </div>
                <div class="qr-sub">#<?= (int) $c['id'] ?> · <?= e($c['batch_label']) ?></div>
                <?php if ($state === 'redeemed'): ?>
                    <div class="qr-sub"><?= e($c['redeemed_email']) ?><br><?= e(fmt_dt($c['redeemed_at'])) ?></div>
                <?php elseif ($c['expires_at']): ?>
                    <div class="qr-sub">Expires <?= e(fmt_dt($c['expires_at'])) ?></div>
                <?php endif; ?>
                <div class="qr-actions no-print">
                    <button type="button" class="btn small ghost js-download">Download</button>
                    <?php if ($state === 'available'): ?>
                        <form method="post" onsubmit="return confirm('Revoke this QR? It can no longer be redeemed.');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="revoke">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <input type="hidden" name="batch" value="<?= (int) $batchId ?>">
                            <input type="hidden" name="status" value="<?= e($status) ?>">
                            <input type="hidden" name="page" value="<?= (int) $page ?>">
                            <button class="btn small danger">Revoke</button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="pager no-print">
            <?php if ($page > 1): ?><a class="btn small ghost" href="<?= e(page_link($filters, $page - 1)) ?>">← Prev</a><?php endif; ?>
            <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn small ghost" href="<?= e(page_link($filters, $page + 1)) ?>">Next →</a><?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
