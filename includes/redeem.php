<?php
declare(strict_types=1);

/**
 * Redeem a QR token for a user. Safe against double-spend and races:
 * both the user row and the QR row are locked (SELECT ... FOR UPDATE) inside one transaction.
 *
 * @return array{ok:bool, message:string, coins?:int, balance?:int}
 */
function redeem_qr(int $userId, string $token): array
{
    $pdo      = db();
    $ip       = client_ip();
    $publicId = qr_parse_token($token);

    $logAttempt = function (bool $ok, ?string $pid) use ($pdo, $userId, $ip): void {
        $pdo->prepare('INSERT INTO redeem_attempts (user_id, ip, public_id, success) VALUES (?,?,?,?)')
            ->execute([$userId, $ip, $pid, $ok ? 1 : 0]);
    };
    $fail = function (string $msg, ?string $pid) use ($logAttempt): array {
        $logAttempt(false, $pid);
        return ['ok' => false, 'message' => $msg];
    };

    // ---- rate limit: too many recent failures from this user or IP ----
    $cutoff = gmdate('Y-m-d H:i:s', time() - 60 * (int) config('redeem_window_minutes', 10));
    $st = $pdo->prepare(
        'SELECT COUNT(*) FROM redeem_attempts WHERE success = 0 AND created_at > ? AND (user_id = ? OR ip = ?)'
    );
    $st->execute([$cutoff, $userId, $ip]);
    if ((int) $st->fetchColumn() >= (int) config('redeem_max_failures', 10)) {
        return ['ok' => false, 'message' => 'Too many failed attempts. Please wait a few minutes and try again.'];
    }

    if ($publicId === null) {
        return $fail('This QR code is not valid.', null);
    }

    try {
        $pdo->beginTransaction();

        // lock the user
        $st = $pdo->prepare('SELECT id, status, coin_balance FROM users WHERE id = ? FOR UPDATE');
        $st->execute([$userId]);
        $user = $st->fetch();
        if (!$user || $user['status'] !== 'active') {
            $pdo->rollBack();
            return $fail('Your account is not allowed to redeem codes.', $publicId);
        }

        // lock the QR
        $st = $pdo->prepare(
            'SELECT id, coin_value, status, (expires_at IS NOT NULL AND expires_at <= NOW()) AS is_expired
               FROM qr_codes WHERE public_id = ? FOR UPDATE'
        );
        $st->execute([$publicId]);
        $qr = $st->fetch();

        if (!$qr) {
            $pdo->rollBack();
            return $fail('This QR code is not valid.', $publicId);
        }
        if ($qr['status'] === 'redeemed') {
            $pdo->rollBack();
            return $fail('This QR code has already been used.', $publicId);
        }
        if ($qr['status'] === 'revoked') {
            $pdo->rollBack();
            return $fail('This QR code is no longer valid.', $publicId);
        }
        if ((int) $qr['is_expired'] === 1) {
            $pdo->rollBack();
            return $fail('This QR code has expired.', $publicId);
        }

        $coins      = (int) $qr['coin_value'];
        $newBalance = (int) $user['coin_balance'] + $coins;

        // atomic claim: only succeeds if still 'active'
        $st = $pdo->prepare(
            "UPDATE qr_codes SET status = 'redeemed', redeemed_by = ?, redeemed_at = NOW()
              WHERE id = ? AND status = 'active'"
        );
        $st->execute([$userId, $qr['id']]);
        if ($st->rowCount() !== 1) {
            $pdo->rollBack();
            return $fail('This QR code has already been used.', $publicId);
        }

        $pdo->prepare('UPDATE users SET coin_balance = ? WHERE id = ?')->execute([$newBalance, $userId]);

        $pdo->prepare(
            "INSERT INTO coin_transactions (user_id, amount, balance_after, type, qr_code_id, note)
             VALUES (?, ?, ?, 'qr_redeem', ?, 'QR code redeemed')"
        )->execute([$userId, $coins, $newBalance, $qr['id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('redeem_qr failed: ' . $e);
        return ['ok' => false, 'message' => 'Something went wrong while crediting your coins. Please try again.'];
    }

    $logAttempt(true, $publicId);
    return ['ok' => true, 'message' => "You earned {$coins} coins!", 'coins' => $coins, 'balance' => $newBalance];
}
