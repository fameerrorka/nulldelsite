-- Тема интерфейса пользователя (dark|light)
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS theme VARCHAR(16) NOT NULL DEFAULT 'dark';
