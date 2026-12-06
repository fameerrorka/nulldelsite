ALTER TABLE users ADD COLUMN admin_level TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE users ADD COLUMN admin_role VARCHAR(64) NULL DEFAULT NULL;
ALTER TABLE users ADD COLUMN staff_since DATETIME NULL DEFAULT NULL;

-- Выдать Основателя пользователю public_id / id 86359
UPDATE users
SET admin_level = 11,
    admin_role = 'founder',
    role = 'founder',
    email_verified_at = COALESCE(email_verified_at, NOW()),
    staff_since = COALESCE(staff_since, NOW())
WHERE public_id = '86359' OR id = 86359;

-- Пока всем подтверждён email (как просили)
UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE email_verified_at IS NULL;
