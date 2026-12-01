# QR Rewards: Customer Loyalty Rewards System

A loyalty system for a factory that sells products in boxes. Each box carries a unique single-use QR code. The customer scans it, signs in with Google, and the coins on that QR are added to their balance. The factory owner gets an admin panel to generate codes, see how many are used or left, and manage them.

> **Deployed link:** _not deployed. Runs locally on WAMP (see setup below)._
> Replace this line with the URL if you deploy it.

## What it does

**Customer side**
- Scan a QR, which opens `r.php?c=<token>`.
- Sign in with Google (one click). If they were not signed in, the coins are credited automatically right after login.
- If already signed in, they see the reward and press **Claim coins**.
- A **My coins** page shows the balance and recent activity.

**Factory owner (admin) side**
- **Overview:** QR codes generated, still available, already used, expired/revoked, coins given out, coins still claimable, registered users, plus latest batches and latest redemptions.
- **Generate:** a simple form (batch label, coins per QR, quantity, optional product reference and expiry date).
- **QR codes:** every code shown as a card in a flexbox grid with status badge, who redeemed it and when, filters by batch/status, pagination, PNG download, print view, and a **Revoke** button.

## How the three assignment questions are answered

| Question | Answer in this project |
|---|---|
| How does a customer prove they bought a product? | The QR is printed inside the box. Only someone who opened the box can scan it, and the code is tied to their verified Google account when claimed. |
| How are fraud and code reuse prevented? | Signed tokens (forged codes are rejected), single-use enforcement in the database, rate limiting on failed attempts, CSRF protection, verified Google login. Details below. |
| How does the owner view, manage and monitor? | Admin Overview, Generate form, QR grid with filters and revoke, and an `audit_log` of admin actions. |

## Tech stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.1+ (plain PHP, no framework) |
| Database | MySQL 8 / MariaDB 10.4+ (managed with phpMyAdmin) |
| Server | Apache via WAMP |
| Login | Google Identity Services (JavaScript button, ID token verified server-side) |
| QR drawing | `qrcodejs` loaded from a CDN, drawn in the browser |
| Frontend | Server-rendered HTML, one CSS file, flexbox grid |

See `ARCHITECTURE.md` for the reasons behind these choices, the data model and diagrams.

## Project structure

```
qr_rewards/
├── index.php            Login page
├── r.php                QR landing page (login + claim)
├── dashboard.php        User balance and history
├── logout.php
├── config.example.php   Settings template (placeholders only, safe to commit)
├── config.php           Your real settings (copy of the template, git-ignored)
├── auth/google_login.php   Verifies the Google token, creates the session
├── admin/
│   ├── index.php        Overview and stats
│   ├── generate.php     Generate QR batches
│   └── qrs.php          QR grid, filters, revoke
├── includes/            bootstrap (DB, session, CSRF, helpers), redeem logic, layout partials
├── assets/              style.css, qr-grid.js
└── database/schema.sql  Database schema
```

## Setup and run (WAMP on Windows)

**Requirements:** PHP 8.1+ with `pdo_mysql` and `curl` (both on by default in WAMP), MySQL 8 or MariaDB 10.4+, a Google account.

1. **Copy the project** to `C:\wamp64\www\qr_rewards`.
2. **Create the database:** start WAMP, open phpMyAdmin, go to **Import**, choose `database/schema.sql`, click **Go**. This creates the `qr_rewards` database and all tables.
3. **Get a Google Client ID** (free, about 5 minutes):
   1. Go to https://console.cloud.google.com and create a project.
   2. **APIs & Services → OAuth consent screen:** choose External, fill in the app name and your email, and add every Google account you will test with under **Test users**.
   3. **Credentials → Create credentials → OAuth client ID → Web application.**
   4. Under **Authorized JavaScript origins** add `http://localhost`. No redirect URI is needed.
   5. Copy the Client ID.
4. **Create `config.php`:** copy `config.example.php` to `config.php` (the real `config.php` is git-ignored so your secrets are never committed), then edit it:
   - `google_client_id`: the ID from step 3.
   - `admin_emails`: the Google account(s) that should become admins.
   - `app_secret`: run `php -r "echo bin2hex(random_bytes(32));"` and paste the result. If you change it later, every printed QR stops working.
5. **Open** `http://localhost/qr_rewards/`.

### Quick try-out

1. Log in with the admin Google account. You land on **Overview**.
2. **Generate** a batch, e.g. label `Test`, 50 coins, 5 QRs.
3. On **QR codes**, right-click a card, choose **Inspect**, and copy the `data-url` of its `.qr-box` element. Open that link in the browser (a phone cannot reach `localhost`, so this is the simplest way to "scan" on the same PC).
4. Log in as a different Google account and claim it. Open the same link again and you will see "Already used".

More step-by-step checks are in `TEST.md`.

## Security measures

| Risk | Defence |
|---|---|
| SQL injection | PDO real prepared statements (`ATTR_EMULATE_PREPARES=false`), whitelisted filters |
| XSS | Every printed value goes through `e()` (HTML escaping) |
| CSRF | Per-session token on every POST (login, claim, generate, revoke, logout) |
| Forged or guessed QR | Token = random 128-bit id + HMAC signature; bad signatures are rejected before touching the database |
| Double redeem / race condition | Transaction + `SELECT ... FOR UPDATE` + atomic `UPDATE ... WHERE status='active'` + `UNIQUE(qr_code_id)` in the coin ledger |
| Fake Google login | ID token verified with Google; issuer, audience, expiry and `email_verified` all checked |
| Session fixation | `session_regenerate_id(true)` on login; HttpOnly and SameSite cookies |
| Link-preview bots spending codes | Claiming is a POST button, never a GET link |
| Brute-forcing codes | Failed attempts are logged; 10 failures in 10 minutes per user or IP are blocked |
| Privilege abuse | Role is read from the DB on every request; admin pages call `require_admin()`; admin actions go to `audit_log` |
| Files exposed | `.htaccess` denies `config.php`, `*.sql`, `*.md` and the `includes/` folder |

## Known limitations

This is a learning project. Before real use: enforce HTTPS, verify Google tokens with the official `google/apiclient` library instead of the `tokeninfo` endpoint, add CAPTCHA, host the QR library locally instead of a CDN, and move secrets out of `config.php` into real environment variables.

## Possible extensions

- Rewards catalogue where users spend coins (the ledger already supports `spend` rows).
- Product-level tracking through `qr_batches.product_ref`.
- More roles (e.g. distributor) and other login providers.
- Reports and CSV export.

## Troubleshooting

- **"Could not verify your Google login" and the PHP log mentions an SSL certificate:** download https://curl.se/ca/cacert.pem, save it as `C:\wamp64\bin\php\cacert.pem`, set `ca_bundle` in `config.php` to that path, and restart WAMP.
- **Google button missing or "origin not allowed":** the exact origin (`http://localhost`) must be listed under Authorized JavaScript origins. Changes can take a few minutes.
- **"Setup needed" message:** `app_secret` in `config.php` has not been set yet.
- **Blank page:** keep `'debug' => true` while developing and check `C:\wamp64\logs\php_error.log`.

## Documentation

| File | Contents |
|---|---|
| `.env.example` | Placeholder list of the settings (real values go in `config.php`) |
| `ASSUMPTIONS.md` | Every gap in the brief and the choice made |
| `ARCHITECTURE.md` | Stack reasons, data model, diagrams |
| `AI_LOG.md` | Key AI prompts and the cases where the AI was wrong |
| `TEST.md` | Manual test plan and results |
