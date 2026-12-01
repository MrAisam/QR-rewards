# ASSUMPTIONS.md

The brief left many gaps. Each one below lists what was assumed and why.

| # | Gap in the brief | What I assumed | Why |
|---|---|---|---|
| 1 | How does a customer prove they bought the product? | A unique QR code is printed inside each box. Scanning it counts as proof of purchase. | The brief says products are sold in boxes, and a code inside the box can only be seen by someone who opened it. |
| 2 | How many times can a QR be used? | Exactly once. | Stops sharing and reuse of codes. |
| 3 | What are the "rewards"? | Coins. Each QR adds a fixed number of coins to the customer's balance. | Simple and easy to extend later. A catalogue of things to spend coins on is outside this version. |
| 4 | Who sets the coin value? | The admin, when generating a batch. All QRs in a batch have the same value, and it is copied to each QR so it cannot change later. | Keeps the form simple and issued codes safe from later edits. |
| 5 | How do customers log in? | Google login only. | The client asked for a quick login, and Google avoids storing passwords. |
| 6 | Who is the admin? | Anyone whose verified Google email is in `admin_emails` in `config.php`. | One factory owner, so no admin signup page is needed. |
| 7 | Can customers see anything else? | Only their balance and last 25 transactions. | Enough to show that coins were credited. |
| 8 | Can the owner cancel a code? | Yes, an unused code can be revoked. | Useful if a batch is printed wrongly or lost. |
| 9 | Do QR codes expire? | Optional. The admin can set an expiry date, or leave it empty for no expiry. | Promotions are often time-limited. |
| 10 | Limits on batches | Max 500 QRs per batch and 10,000 coins per QR. | Prevents typing mistakes and keeps pages fast. |
| 11 | How are guessed or fake QR codes stopped? | Each QR link has a secret signature, so made-up links are rejected. Too many failed attempts (10 in 10 minutes) are temporarily blocked. | The factory pays real value for coins, so guessing must be impractical. |
| 12 | Should opening the link give coins? | No. A person must be logged in and press **Claim**. | Link-preview bots (WhatsApp, etc.) open links automatically and could use up codes. |
| 13 | How are QR images made? | Drawn in the browser with a JavaScript library. | No image library is needed on the server. |
| 14 | Time zone | Stored in UTC, shown in Asia/Kolkata. | Avoids confusion when times are compared. |
| 15 | Blocking users | A `status` field (active / blocked) exists, but there is no screen for it; it is changed in phpMyAdmin. | Kept for the future without building extra screens. |
| 16 | Deployment | Runs locally on WAMP only. | The project is for learning, and Google login needs extra setup for a public site (HTTPS). |
| 17 | Testing | A manual test plan (`TEST.md`) instead of automated tests. | The app uses plain PHP with no test framework set up. |
| 18 | Secrets | Real values go in `config.php`, which is not committed. A placeholder copy, `config.example.php`, is committed, along with `.env.example`. | The assignment says never to commit secrets. |
