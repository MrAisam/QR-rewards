# TEST.md: Manual Test Plan

Simple checks of the main features from the admin side and the user side. All tests were run by hand on a local WAMP setup.

**Tested by:** ____________  **Date:** ____________  **Browser:** ____________

## Setup used

- WAMP running, `database/schema.sql` imported, Google Client ID and `app_secret` set in `config.php`.
- **Admin account:** a Google account listed in `admin_emails`.
- **User account:** a different Google account (added as a Test user in Google Cloud Console), opened in an Incognito window so both could be logged in at once.
- To "scan" a QR on the same PC: on the **QR codes** page, right-click a card, choose **Inspect**, copy the `data-url` value, and paste it into the address bar.

## Admin side

| # | Test | Expected result | Result |
|---|---|---|---|
| A1 | Log in with the admin Google account | Lands on the Overview page with the admin menu | Pass |
| A2 | Generate a batch (label `Test`, 50 coins, 5 QRs) | Success message and the 5 new QR codes are shown | Pass |
| A3 | Submit the form with invalid values (0 coins, empty label) | Error message shown, nothing is created | Pass |
| A4 | Open the QR codes page | QR codes appear in a grid of cards with coins and a status badge | Pass |
| A5 | Click Download on a QR | A PNG image is downloaded | Pass |
| A6 | Filter by batch and by status | Only matching QR codes are shown | Pass |
| A7 | Revoke an available QR | Status changes to Revoked | Pass |
| A8 | Check the Overview counts after users claim codes | "Already used" goes up, "Still available" goes down, coins given out is correct | Pass |
| A9 | Check a redeemed QR card | Shows Redeemed and the email of the user who claimed it | Pass |

## User side

| # | Test | Expected result | Result |
|---|---|---|---|
| U1 | Open the site while logged out | Login page with the Google button | Pass |
| U2 | Log in with the user account | Goes to My coins page showing the balance | Pass |
| U3 | Open a QR link while logged out, then sign in | Coins are added automatically after login | Pass |
| U4 | Open a QR link while logged in and click Claim coins | Coins are added and the new balance is shown | Pass |
| U5 | Open My coins after claiming | History lists the claimed QR with the right amount | Pass |
| U6 | Open the same QR link again | Shows "Already used", no coins added | Pass |
| U7 | A different user opens the used QR link | Shows "Already used", balance unchanged | Pass |
| U8 | Change one character in a QR link | Shows "Invalid QR code" | Pass |
| U9 | Open a QR the admin revoked | Shows "No longer valid", no coins added | Pass |
| U10 | Click Log out | Returns to the login page | Pass |

## Access checks

| # | Test | Expected result | Result |
|---|---|---|---|
| S1 | Normal user opens the admin page (`/admin/index.php`) | "403 - Admins only." | Pass |
| S2 | Logged-out visitor opens an admin or My coins page | Redirected to the login page | Pass |
| S3 | Open `config.php` in the browser | "403 Forbidden", file contents not shown | Pass |

## Summary

| Area | Tests | Passed | Failed |
|---|---|---|---|
| Admin | 9 | 9 | 0 |
| User | 10 | 10 | 0 |
| Access | 3 | 3 | 0 |

## Not tested

- Two people claiming the same QR at the exact same second (the database is built to prevent it, but it was not tested by hand).
- Scanning with a phone over Wi-Fi, and HTTPS.
- Automated tests.
