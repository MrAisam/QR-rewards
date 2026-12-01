-- =====================================================================
--  QR Rewards  -  database schema   (MySQL 8 / MariaDB 10.4+, InnoDB)
--  Import via phpMyAdmin:  Import tab -> choose this file -> Go
-- =====================================================================
--  DESIGN NOTES
--  * users.google_sub is the stable Google account id (email can change),
--    so it is the real identity key. Email is stored for display/admin.
--  * qr_codes stores only a random public_id. The URL token printed in the
--    QR is  public_id + "." + HMAC(app_secret, public_id).  A database leak
--    alone therefore can NOT be used to forge or redeem codes.
--  * "One QR = one redemption" is enforced three ways:
--      1) atomic UPDATE ... WHERE status='active' inside a transaction
--      2) row locks (SELECT ... FOR UPDATE) in the app
--      3) UNIQUE(qr_code_id) in coin_transactions (DB-level backstop)
--  * coin_transactions is an append-only ledger. users.coin_balance is a
--    cached total that is only changed in the same transaction as a ledger
--    row. Future features (spending coins, refunds) just add ledger rows.
--  * All times are stored in UTC; the app converts for display.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS qr_rewards
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE qr_rewards;

-- ---------------------------------------------------------------------
-- USERS  (people who log in with Google; admins are users with role=admin)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  google_sub    VARCHAR(64)  NOT NULL,                       -- Google's permanent user id
  email         VARCHAR(255) NOT NULL,
  name          VARCHAR(255) NULL,
  picture       VARCHAR(512) NULL,
  role          ENUM('user','admin')     NOT NULL DEFAULT 'user',
  status        ENUM('active','blocked') NOT NULL DEFAULT 'active',
  coin_balance  BIGINT UNSIGNED NOT NULL DEFAULT 0,          -- cached; ledger is the source of truth
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_google_sub (google_sub),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- QR BATCHES  (one admin "Generate" form submission = one batch)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS qr_batches (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  label       VARCHAR(100) NOT NULL,                         -- e.g. "Diwali promo - Bolts 10mm"
  product_ref VARCHAR(64)  NULL,                             -- future: SKU / lot / product line
  coin_value  INT UNSIGNED NOT NULL,                         -- coins per QR in this batch
  quantity    INT UNSIGNED NOT NULL,
  expires_at  DATETIME NULL,                                 -- NULL = never expires
  created_by  BIGINT UNSIGNED NOT NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_batches_created_by (created_by),
  CONSTRAINT fk_batches_user FOREIGN KEY (created_by) REFERENCES users(id),
  CONSTRAINT chk_batches_coin CHECK (coin_value > 0),
  CONSTRAINT chk_batches_qty  CHECK (quantity > 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- QR CODES
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS qr_codes (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id    BIGINT UNSIGNED NOT NULL,
  public_id   CHAR(32) NOT NULL,                             -- random hex (128-bit); NOT the full secret token
  coin_value  INT UNSIGNED NOT NULL,                         -- copied from batch so later edits can't change issued codes
  status      ENUM('active','redeemed','revoked') NOT NULL DEFAULT 'active',
  expires_at  DATETIME NULL,                                 -- copied from batch
  redeemed_by BIGINT UNSIGNED NULL,
  redeemed_at DATETIME NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_qr_public_id (public_id),
  KEY idx_qr_batch (batch_id),
  KEY idx_qr_status (status, expires_at),
  KEY idx_qr_redeemed_by (redeemed_by),
  CONSTRAINT fk_qr_batch FOREIGN KEY (batch_id)    REFERENCES qr_batches(id),
  CONSTRAINT fk_qr_user  FOREIGN KEY (redeemed_by) REFERENCES users(id),
  CONSTRAINT chk_qr_coin CHECK (coin_value > 0),
  -- a redeemed code must say who/when; an unredeemed one must not
  CONSTRAINT chk_qr_redeem_consistency CHECK (
    (status = 'redeemed' AND redeemed_by IS NOT NULL AND redeemed_at IS NOT NULL)
    OR (status <> 'redeemed' AND redeemed_by IS NULL AND redeemed_at IS NULL)
  )
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- COIN LEDGER  (append-only; never UPDATE or DELETE rows here)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS coin_transactions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       BIGINT UNSIGNED NOT NULL,
  amount        BIGINT NOT NULL,                             -- signed: + credit, - debit
  balance_after BIGINT UNSIGNED NOT NULL,
  type          ENUM('qr_redeem','admin_adjust','spend','refund') NOT NULL,
  qr_code_id    BIGINT UNSIGNED NULL,
  note          VARCHAR(255) NULL,
  meta          JSON NULL,                                   -- room for future fields (order id, reward id...)
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tx_qr_code (qr_code_id),                     -- a QR can only ever produce ONE credit
  KEY idx_tx_user (user_id, id),
  CONSTRAINT fk_tx_user FOREIGN KEY (user_id)    REFERENCES users(id),
  CONSTRAINT fk_tx_qr   FOREIGN KEY (qr_code_id) REFERENCES qr_codes(id),
  CONSTRAINT chk_tx_amount CHECK (amount <> 0)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- REDEEM ATTEMPTS  (rate-limiting + abuse detection)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS redeem_attempts (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    BIGINT UNSIGNED NULL,
  ip         VARCHAR(45) NOT NULL,
  public_id  CHAR(32) NULL,
  success    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_attempts_user (user_id, created_at),
  KEY idx_attempts_ip   (ip, created_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- AUDIT LOG  (who did what: generated batches, revoked codes, ...)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_log (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_user_id BIGINT UNSIGNED NULL,
  action        VARCHAR(50) NOT NULL,                        -- e.g. 'batch.create', 'qr.revoke'
  entity        VARCHAR(50) NOT NULL,
  entity_id     BIGINT UNSIGNED NULL,
  ip            VARCHAR(45) NULL,
  meta          JSON NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_actor (actor_user_id),
  KEY idx_audit_entity (entity, entity_id)
) ENGINE=InnoDB;

-- =====================================================================
--  OPTIONAL BUT RECOMMENDED: a least-privilege database user.
--  The app never needs DELETE, DROP or ALTER, so do not give them.
--  Uncomment, change the password, then put the same values in config.php.
-- =====================================================================
-- CREATE USER 'qr_app'@'localhost' IDENTIFIED BY 'change-this-password';
-- GRANT SELECT, INSERT, UPDATE ON qr_rewards.* TO 'qr_app'@'localhost';
-- FLUSH PRIVILEGES;
