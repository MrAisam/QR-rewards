<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if ($u = current_user()) {
    redirect($u['role'] === 'admin' ? 'admin/index.php' : 'dashboard.php');
}

$pageTitle = 'Sign in';
require __DIR__ . '/includes/header.php';
?>
<section class="card narrow center">
    <h1>Welcome 👋</h1>
    <p class="muted">Scan a reward QR code to earn coins. Sign in with Google to see your balance.</p>
    <div class="google-slot"><?php require __DIR__ . '/includes/google_button.php'; ?></div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
