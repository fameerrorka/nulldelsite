CREATE TABLE IF NOT EXISTS nm_tickets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_id VARCHAR(16) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  type VARCHAR(64) NOT NULL DEFAULT 'other',
  priority VARCHAR(16) NOT NULL DEFAULT 'normal',
  subject VARCHAR(190) NOT NULL,
  body TEXT NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'open',
  assignee_id INT UNSIGNED NULL,
  related_order_id BIGINT UNSIGNED NULL,
  related_lot_id BIGINT UNSIGNED NULL,
  meta_json TEXT NULL,
  last_reply_at DATETIME NULL,
  closed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_ticket_public (public_id),
  KEY idx_ticket_user (user_id, status),
  KEY idx_ticket_status (status, priority),
  KEY idx_ticket_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nm_ticket_replies (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id BIGINT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  is_staff TINYINT(1) NOT NULL DEFAULT 0,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reply_ticket (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
