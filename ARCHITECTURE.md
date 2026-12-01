# ARCHITECTURE.md

## 1. Stack and why

| Part | Choice | Why |
|---|---|---|
| Language | PHP 8.1+ (no framework) | Runs directly on WAMP with nothing to install, and is easy to read for a learning project. |
| Database | MySQL / MariaDB via phpMyAdmin | Comes with WAMP. Relational tables fit users, codes and a coin ledger, and transactions give safe single-use redemption. |
| Web server | Apache (WAMP) | Already part of the setup; `.htaccess` hides private files. |
| Login | Google Identity Services | Quick one-click login, no passwords to store or leak. |
| QR images | `qrcodejs` in the browser | No server image library needed. |
| Pages | Server-rendered HTML + one CSS file | Simple. Admin QR cards use a flexbox grid. |

## 2. How the system fits together

```mermaid
flowchart LR
    C[Customer phone / browser] -->|scan QR| R[r.php]
    R -->|not logged in| G[Google login]
    G -->|ID token| A[auth/google_login.php]
    A -->|verify token| GG[(Google)]
    A --> DB[(MySQL)]
    R -->|Claim| RD[includes/redeem.php]
    RD --> DB
    O[Factory owner] --> AD[admin/ pages]
    AD --> DB
```

## 3. What happens when a QR is claimed

```mermaid
flowchart TD
    A[Customer opens QR link] --> B{Signature valid?}
    B -- No --> X1[Invalid QR]
    B -- Yes --> C{Logged in?}
    C -- No --> D[Google login, QR is remembered]
    D --> E
    C -- Yes --> E[Press Claim]
    E --> F{Too many failed attempts?}
    F -- Yes --> X2[Blocked for a few minutes]
    F -- No --> G{QR status}
    G -- used / revoked / expired --> X3[Show error]
    G -- active --> H[Mark QR redeemed, add coins, write ledger row]
    H --> I[Coins credited]
```

## 4. Data model

```mermaid
erDiagram
    users ||--o{ qr_batches : creates
    qr_batches ||--|{ qr_codes : contains
    users |o--o{ qr_codes : redeems
    users ||--o{ coin_transactions : has
    qr_codes |o--o| coin_transactions : "credited once"
    users |o--o{ redeem_attempts : makes
    users |o--o{ audit_log : performs

    users {
        bigint id PK
        varchar google_sub UK
        varchar email UK
        enum role "user or admin"
        enum status "active or blocked"
        bigint coin_balance
    }
    qr_batches {
        bigint id PK
        varchar label
        varchar product_ref
        int coin_value
        int quantity
        datetime expires_at
        bigint created_by FK
    }
    qr_codes {
        bigint id PK
        bigint batch_id FK
        char public_id UK
        int coin_value
        enum status "active, redeemed, revoked"
        bigint redeemed_by FK
        datetime redeemed_at
    }
    coin_transactions {
        bigint id PK
        bigint user_id FK
        bigint amount
        bigint balance_after
        enum type
        bigint qr_code_id UK
    }
    redeem_attempts {
        bigint id PK
        bigint user_id
        varchar ip
        tinyint success
    }
    audit_log {
        bigint id PK
        bigint actor_user_id
        varchar action
        varchar entity
    }
```

**Tables in one line each**

- `users`: people who logged in with Google. Identified by Google's permanent id, not email. Role is `user` or `admin`.
- `qr_batches`: one row per press of the admin Generate button.
- `qr_codes`: one row per QR. Stores a random id and a status (active, redeemed, revoked).
- `coin_transactions`: a list of every coin change. Rows are only added, never edited. `qr_code_id` is unique, so one QR can only ever give coins once.
- `redeem_attempts`: records each claim attempt, used to block repeated failures.
- `audit_log`: records admin actions such as creating a batch or revoking a QR.

## 5. How fraud and reuse are prevented

1. **Signed links.** The link holds a random id plus a secret signature made with `app_secret`. Made-up links fail before touching the database.
2. **Single use, three layers.** Inside one database transaction the app (a) locks the QR row, (b) only updates it if its status is still `active`, and (c) the unique `qr_code_id` in `coin_transactions` rejects a second credit even if something else goes wrong.
3. **Claim is a button.** Opening a link never gives coins, so chat-app link previews cannot use up codes.
4. **Verified login.** Google's token is checked for issuer, audience (our Client ID), expiry and verified email.
5. **Rate limit.** 10 failed attempts in 10 minutes per user or IP are blocked.
6. **Other protections.** Prepared statements (SQL injection), output escaping (XSS), CSRF tokens on every form, new session id on login, and admin role checked from the database on every request.

## 6. Room to grow

- Rewards catalogue: spending coins adds negative rows to `coin_transactions` (type `spend`).
- Product tracking: `qr_batches.product_ref` is ready for a SKU or lot number.
- More roles or login providers: extend `users.role` or add an identities table.
