ALTER TABLE users
  ADD COLUMN email_verified_at DATETIME NULL DEFAULT NULL AFTER email,
  ADD COLUMN verify_token VARCHAR(64) NULL DEFAULT NULL AFTER email_verified_at,
  ADD COLUMN verify_token_expires DATETIME NULL DEFAULT NULL AFTER verify_token;
