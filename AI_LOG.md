# AI_LOG.md

AI tool used: Claude (claude.ai). The first version of the app was generated in one chat, and the documentation and tests were produced in a second chat.

## Key interactions

### 1. Generating the app (prompt)

**Prompt (summary):** Build a website for users and an admin. Users reach it from a QR code, log in with Google, and get the coins from that QR. The admin can see how many QRs are used and left, and generate new QRs with a simple form. Show generated QRs in a flexbox grid. Design the database with security in mind and room to grow; suggest the language and use SQL / phpMyAdmin if suitable; give me a folder to place in WAMP.

**Result:** A PHP + MySQL app with Google login, an admin overview, a generate form, a QR grid, a signed-token system and a transaction-based redeem function.

**What I did:** Read the code and schema to understand the security choices before relying on them (signed QR tokens, single-use claim, unique ledger row).

### 2. Asking for the README and basic tests (prompt)

**Prompt (summary):** Make a proper README and a very basic test file covering the admin and user features.

**Result:** The AI read the real code files first and wrote the README and `TEST.md` from them.

**What I did:** Ran the tests by hand and recorded the results in `TEST.md`.

### 3. AI was wrong: secrets kept in a committed file

- **What happened:** The generated app keeps the Google Client ID, `app_secret` and database password in `config.php`, and the README told me to edit that file directly.
- **How I noticed:** While comparing the project to the assignment rules, which say to include `.env.example` with placeholders and never commit secrets. Committing the edited `config.php` would have published them.
- **How it was fixed:** Added `config.example.php` (placeholders only), `.env.example`, and a `.gitignore` that excludes `config.php`. The README now tells people to copy the example file and fill in their own values.

### 4. AI was wrong: no easy way to get a QR link for testing

- **What happened:** The README said to "scan one with your phone, or open its link", but the admin page only draws the QR image and never shows the link as text. A phone also cannot open `localhost`.
- **How I noticed:** When I tried to test the user side, I had no link to open on my PC.
- **How it was fixed:** I used the browser's Inspect tool to copy the `data-url` attribute of the QR card, and documented this in the README and `TEST.md`. A possible later improvement is a "Copy link" button on each card.

### 5. Asking how to test the user side (prompt)

**Prompt (summary):** I could only sign in as the admin set in the config. How do I test a normal user?

**Result:** Two options were suggested: add a second Google account as a Test user in Google Cloud Console and use an Incognito window, or temporarily change my own role in phpMyAdmin.

**What I learned:** Google apps in Testing mode only allow listed Test users. Also, the app promotes admins from the email list but never demotes them, so my email has to be removed from `admin_emails` before testing as a normal user with the same account.
