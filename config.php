<?php
/**
 * QR Rewards configuration. Edit the values marked  <-- CHANGE.
 * (Blocked from direct web access by the .htaccess in this folder.)
 */
return [
    // Address people use to reach this site. QR codes are built from it.
    // For testing with a phone on your Wi-Fi use your PC's LAN IP, e.g. http://192.168.1.20/qr_rewards
    'app_url' => 'http://localhost/qr_rewards',                         // <-- CHANGE if needed

    // Google Cloud Console -> APIs & Services -> Credentials -> OAuth client ID (Web application)
    'google_client_id' => '15237108980-do54dcd2dps5k1v069bo06cepjjlj4ek.apps.googleusercontent.com',  // <-- CHANGE

    // Google accounts that become admins when they log in (must be verified Google emails).
    'admin_emails' => [
        'aisamshaikh2006@gmail.com',                                   // <-- CHANGE
    ],

    // Secret used to sign QR tokens. 64+ random characters. Generate one with:
    //   php -r "echo bin2hex(random_bytes(32));"
    // If you change it later, every already-printed QR stops working.
    'app_secret' => 'a8f5f167f44f4964e6c998dee827110c4b2a9d1e7f3c8b6a5d0e2f4c1a9b8e7d', 

    'db' => [
        'host'    => 'localhost',
        'name'    => 'qr_rewards',
        'user'    => 'root',     // WAMP default. Better: the 'qr_app' user from schema.sql
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'timezone'            => 'Asia/Kolkata',   // display timezone (database stays UTC)
    'session_name'        => 'qrr_session',
    'max_qty_per_batch'   => 500,
    'max_coins_per_qr'    => 10000,
    'redeem_max_failures' => 10,   // failed scans allowed ...
    'redeem_window_minutes' => 10, // ... per user/IP in this window

    // Optional: full path to cacert.pem if PHP's curl can't verify Google's HTTPS (common on WAMP).
    // Example: 'C:/wamp64/bin/php/cacert.pem'   (see README, Troubleshooting)
    'ca_bundle' => 'C:/wamp64/bin/php/cacert.pem',

    'debug' => true,   // set false when not developing
];
