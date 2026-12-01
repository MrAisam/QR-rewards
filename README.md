# QR Rewards (PHP + MySQL, for WAMP)

Users scan a QR code, sign in with Google, and get the QR's coins. Admins see how many QRs are used/left, generate new batches, and browse every QR in a flexbox grid.

## 1. Install (WAMP)

1. Copy the `qr_rewards` folder to `C:\wamp64\www\qr_rewards`.
2. Start WAMP (icon green). Open **phpMyAdmin** -> **Import** -> choose `database/schema.sql` -> **Go**. This creates the `qr_rewards` database and tables.
3. Open `config.php` and set:
   - `app_secret`: run `php -r "echo bin2hex(random_bytes(32));"` and paste the result.
   - `google_client_id` (see step 2 below).
   - `admin_emails`: the Google account(s) that should be admins.
4. Visit `http://localhost/qr_rewards/`.

Requirements: PHP 8.1+, extensions `pdo_mysql` and `curl` (both on by default in WAMP), MySQL 8 or MariaDB 10.4+.

## 2. Google login setup (5 minutes, free)

1. https://console.cloud.google.com -> create a project.
2. **APIs & Services -> OAuth consent screen**: External, fill app name + your email. Add yourself under **Test users**.
3. **Credentials -> Create credentials -> OAuth client ID -> Web application**.
4. **Authorized JavaScript origins**: add `http://localhost`  (and `http://YOUR-LAN-IP` if testing from a phone).
   No redirect URI is needed: this app uses Google's JavaScript button.
5. Copy the Client ID into `config.php`.

## 3. Try it

1. Log in with your admin Google account -> you land on **Overview**.
2. **Generate** -> e.g. label "Test", 50 coins, 5 QRs.
3. On **QR codes**, scan one with your phone, or open its link. (Phones can't reach `localhost`: set `app_url` in `config.php` to `http://<your-PC-LAN-IP>/qr_rewards`, allow Apache through the Windows firewall, and add that origin in Google Console. Google may require `localhost` or HTTPS, so the simplest test is opening the QR URL on the same PC.)
4. Log in with a different Google account and claim it. Scan the same QR again: "already used".

## 4. What protects it

| Risk | Defence |
|---|---|
| SQL injection | PDO real prepared statements everywhere (`ATTR_EMULATE_PREPARES=false`), whitelisted filters |
| XSS | Every output goes through `e()`; no user HTML is ever printed raw |
| CSRF | Per-session token on every POST (login, claim, generate, revoke, logout) |
| Forged / guessed QR | Token = random 128-bit id + HMAC signature; bad signatures are rejected before touching the DB; DB leak alone is not enough to redeem |
| Double redeem / race | Transaction + `SELECT ... FOR UPDATE` + atomic `UPDATE ... WHERE status='active'` + `UNIQUE(qr_code_id)` in the ledger |
| Fake Google login | ID token verified with Google; issuer, audience (your client id), expiry and `email_verified` all checked |
| Session fixation | `session_regenerate_id(true)` on login; HttpOnly + SameSite cookies |
| Link-preview bots spending codes | Claiming is a POST button, never a GET |
| Brute-forcing codes | Failed attempts are logged; 10 failures / 10 min per user or IP are blocked |
| Privilege abuse | Role is read from the DB on every request; admin pages call `require_admin()`; admin actions are written to `audit_log` |
| Config / SQL exposed | `.htaccess` denies `config.php`, `*.sql`, `includes/` |
| Over-powered DB account | Optional least-privilege `qr_app` user in `schema.sql` (no DELETE/DROP) |

Known simplifications (fine for learning, fix before real use): token verification calls Google's `tokeninfo` endpoint (use `google/apiclient` in production), HTTPS is not enforced, there is no CAPTCHA, and the QR library loads from a CDN.

## 5. Room to grow

- **Spend coins / rewards catalog**: add a `rewards` table and insert negative `coin_transactions` (`type='spend'`); the ledger and balance logic already support it.
- **Product-level tracking**: `qr_batches.product_ref` is ready for SKU/lot numbers.
- **More roles** (e.g. `distributor`): extend `users.role` or add a `roles` table.
- **Other login providers**: users are keyed by `google_sub`; add an `auth_identities` table when you need more than Google.
- **Reports/export**: everything is already normalised (users, batches, codes, ledger, audit).

## Troubleshooting

- **"Could not verify your Google login"** and the PHP error log mentions *SSL certificate*: download https://curl.se/ca/cacert.pem, save it as `C:\wamp64\bin\php\cacert.pem`, set `ca_bundle` in `config.php` to that path (or `curl.cainfo` in php.ini), restart WAMP. Don't disable certificate checks.
- **Google button doesn't appear / "origin not allowed"**: the exact origin (`http://localhost`) must be in *Authorized JavaScript origins*; changes take a few minutes.
- **"Setup needed" message**: you haven't set `app_secret` yet.
- **Blank page**: keep `'debug' => true` while developing and check `C:\wamp64\logs\php_error.log`.
