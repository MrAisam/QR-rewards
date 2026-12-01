<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

$admin = require_admin();

$maxQty   = (int) config('max_qty_per_batch', 500);
$maxCoins = (int) config('max_coins_per_qr', 10000);

$errors = [];
$in = ['label' => '', 'coins' => '', 'qty' => '', 'product_ref' => '', 'expires' => ''];

if (is_post()) {
    csrf_verify();

    foreach ($in as $k => $_) {
        $in[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';
    }

    if ($in['label'] === '' || mb_strlen($in['label']) > 100) {
        $errors[] = 'Label is required (max 100 characters).';
    }
    $coins = filter_var($in['coins'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maxCoins]]);
    if ($coins === false) {
        $errors[] = "Coins per QR must be a whole number from 1 to {$maxCoins}.";
    }
    $qty = filter_var($in['qty'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maxQty]]);
    if ($qty === false) {
        $errors[] = "Quantity must be a whole number from 1 to {$maxQty}.";
    }
    if (mb_strlen($in['product_ref']) > 64) {
        $errors[] = 'Product reference is too long (max 64).';
    }

    $expiresUtc = null;
    if ($in['expires'] !== '') {
        $d = DateTime::createFromFormat('Y-m-d\TH:i', $in['expires'], new DateTimeZone((string) config('timezone')));
        if (!$d || $d->getTimestamp() <= time()) {
            $errors[] = 'Expiry must be a valid date in the future (or leave it empty).';
        } else {
            $expiresUtc = gmdate('Y-m-d H:i:s', $d->getTimestamp());
        }
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $pdo->prepare(
                'INSERT INTO qr_batches (label, product_ref, coin_value, quantity, expires_at, created_by)
                 VALUES (?,?,?,?,?,?)'
            )->execute([$in['label'], $in['product_ref'] ?: null, $coins, $qty, $expiresUtc, $admin['id']]);
            $batchId = (int) $pdo->lastInsertId();

            $ins = $pdo->prepare(
                'INSERT INTO qr_codes (batch_id, public_id, coin_value, expires_at) VALUES (?,?,?,?)'
            );
            for ($i = 0; $i < $qty; $i++) {
                $ins->execute([$batchId, bin2hex(random_bytes(16)), $coins, $expiresUtc]);
            }

            audit((int) $admin['id'], 'batch.create', 'qr_batch', $batchId, [
                'label' => $in['label'], 'coins' => $coins, 'qty' => $qty,
            ]);
            $pdo->commit();

            flash('success', "Generated {$qty} QR codes worth {$coins} coins each.");
            redirect('admin/qrs.php?batch=' . $batchId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('generate failed: ' . $e);
            $errors[] = 'Could not generate the codes. Please try again.';
        }
    }
}

$pageTitle = 'Generate QR codes';
$active = 'generate';
require __DIR__ . '/../includes/header.php';
?>
<h1>Generate QR codes</h1>

<?php foreach ($errors as $err): ?>
    <p class="notice error"><?= e($err) ?></p>
<?php endforeach; ?>

<form method="post" class="card form" autocomplete="off">
    <?= csrf_field() ?>

    <label>Batch label
        <input name="label" required maxlength="100" value="<?= e($in['label']) ?>" placeholder="e.g. Diwali promo - Bolts 10mm">
    </label>

    <div class="grid2">
        <label>Coins per QR
            <input name="coins" type="number" required min="1" max="<?= $maxCoins ?>" value="<?= e($in['coins']) ?>" placeholder="50">
        </label>
        <label>How many QR codes
            <input name="qty" type="number" required min="1" max="<?= $maxQty ?>" value="<?= e($in['qty']) ?>" placeholder="25">
        </label>
    </div>

    <div class="grid2">
        <label>Product reference <small class="muted">(optional)</small>
            <input name="product_ref" maxlength="64" value="<?= e($in['product_ref']) ?>" placeholder="SKU / lot number">
        </label>
        <label>Expires on <small class="muted">(optional)</small>
            <input name="expires" type="datetime-local" value="<?= e($in['expires']) ?>">
        </label>
    </div>

    <button class="btn big">Generate</button>
    <p class="muted small-text">Each code is single-use. You'll be taken to the generated codes right after.</p>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
