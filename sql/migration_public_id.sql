-- Публичный 5-значный ID пользователя
ALTER TABLE users
  ADD COLUMN public_id VARCHAR(10) NULL AFTER id;

UPDATE users
SET public_id = LPAD(FLOOR(10000 + RAND() * 89999), 5, '0')
WHERE public_id IS NULL OR public_id = '';

-- при коллизиях прони ещё раз вручную / скриптом
ALTER TABLE users
  MODIFY public_id VARCHAR(10) NOT NULL;

ALTER TABLE users
  ADD UNIQUE KEY uq_users_public_id (public_id);
