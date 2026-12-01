<?php
/** @var string $pageTitle  @var string $active */
$navUser = current_user();
$pageTitle = $pageTitle ?? 'QR Rewards';
$active = $active ?? '';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> · QR Rewards</title>
    <link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= e(url($navUser ? 'dashboard.php' : 'index.php')) ?>">▣ QR Rewards</a>
    <?php if ($navUser): ?>
        <nav>
            <a href="<?= e(url('dashboard.php')) ?>" class="<?= $active === 'dashboard' ? 'on' : '' ?>">My coins</a>
            <?php if ($navUser['role'] === 'admin'): ?>
                <a href="<?= e(url('admin/index.php')) ?>"    class="<?= $active === 'admin' ? 'on' : '' ?>">Overview</a>
                <a href="<?= e(url('admin/generate.php')) ?>" class="<?= $active === 'generate' ? 'on' : '' ?>">Generate</a>
                <a href="<?= e(url('admin/qrs.php')) ?>"      class="<?= $active === 'qrs' ? 'on' : '' ?>">QR codes</a>
            <?php endif; ?>
        </nav>
        <form method="post" action="<?= e(url('logout.php')) ?>" class="logout">
            <?= csrf_field() ?>
            <span class="who"><?= e($navUser['name'] ?: $navUser['email']) ?></span>
            <button class="btn small ghost">Log out</button>
        </form>
    <?php endif; ?>
</header>
<main class="wrap">
<?php foreach (take_flashes() as $f): ?>
    <p class="notice <?= e($f['type']) ?>"><?= e($f['msg']) ?></p>
<?php endforeach; ?>
