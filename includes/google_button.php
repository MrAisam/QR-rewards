<?php
/** Partial: "Continue with Google" button + One Tap. Include inside a page body. */
$clientId = (string) config('google_client_id', '');
$configured = $clientId !== '' && !str_starts_with($clientId, 'YOUR_CLIENT_ID');
?>
<?php if (!$configured): ?>
    <p class="notice warn">Google login isn't configured yet. Set <code>google_client_id</code> in <code>config.php</code>.</p>
<?php else: ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    <div id="g_id_onload"
         data-client_id="<?= e($clientId) ?>"
         data-callback="onGoogleCredential"
         data-context="signin"
         data-auto_prompt="true"
         data-itp_support="true"></div>
    <div class="g_id_signin"
         data-type="standard" data-size="large" data-theme="outline"
         data-text="continue_with" data-shape="pill" data-logo_alignment="left"></div>
    <p id="login-error" class="notice error" hidden></p>
    <script>
        async function onGoogleCredential(resp) {
            const box = document.getElementById('login-error');
            box.hidden = true;
            try {
                const res = await fetch(<?= json_encode(url('auth/google_login.php')) ?>, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Accept': 'application/json'},
                    body: new URLSearchParams({credential: resp.credential, csrf: <?= json_encode(csrf_token()) ?>})
                });
                const data = await res.json();
                if (data.ok) { window.location.href = data.redirect; return; }
                box.textContent = data.error || 'Login failed.';
            } catch (err) {
                box.textContent = 'Network error. Please try again.';
            }
            box.hidden = false;
        }
    </script>
<?php endif; ?>
