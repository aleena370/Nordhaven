-- =====================================================================
-- NORDHAVEN  |  migrations/001_users.sql
-- Adds accounts. Safe to run once on top of the existing nordhaven_db
-- (it does not touch products, orders, etc.).
--   phpMyAdmin: select nordhaven_db -> Import, or SQL tab -> paste.
-- =====================================================================

USE nordhaven_db;

CREATE TABLE IF NOT EXISTS users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name           VARCHAR(100) NOT NULL,
  email          VARCHAR(160) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('customer','admin') NOT NULL DEFAULT 'customer',
  created_at     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- FIRST ADMIN USER  (pick ONE option)
-- =====================================================================
-- Never store a plain-text password. The hash must come from PHP's
-- password_hash(), which is why there is no ready-made hash below.
--
-- OPTION A (easiest): run the one-time CLI script, then delete it:
--     C:\xampp\php\php.exe C:\xampp\htdocs\nordhaven\setup\create_admin.php
--
-- OPTION B: generate a hash yourself, then insert it.
--   1) In Command Prompt (replace the password; use a long one):
--        C:\xampp\php\php.exe -r "echo password_hash('CHANGE-ME-to-a-long-passphrase', PASSWORD_DEFAULT);"
--      It prints something like  $2y$10$....  (60 characters).
--   2) Paste it below, remove the leading "-- ", and run it:
--
-- INSERT INTO users (name, email, password_hash, role)
-- VALUES ('Store Admin', 'admin@nordhaven.local', 'PASTE_THE_HASH_HERE', 'admin');
--
-- To promote an existing customer later:
--   UPDATE users SET role = 'admin' WHERE email = 'someone@example.com';
