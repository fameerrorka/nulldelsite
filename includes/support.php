<?php
declare(strict_types=1);

function nm_support_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS nm_tickets (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS nm_ticket_replies (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ticket_id BIGINT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            is_staff TINYINT(1) NOT NULL DEFAULT 0,
            body TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_reply_ticket (ticket_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

/** Типы проблем в стиле FunPay / Discord / Play2Go */
function nm_support_types(): array
{
    return [
        'account' => [
            'label' => 'Аккаунт и доступ',
            'desc'  => 'Вход, почта, блокировка, восстановление',
        ],
        'payment' => [
            'label' => 'Оплата и баланс',
            'desc'  => 'Пополнение, списание, ошибки платежа',
        ],
        'withdraw' => [
            'label' => 'Вывод средств',
            'desc'  => 'Заявки на вывод, задержки, реквизиты',
        ],
        'deal' => [
            'label' => 'Сделка / эскроу',
            'desc'  => 'Проблема по заказу на бирже, спор со стороной',
        ],
        'lot' => [
            'label' => 'Лот / объявление',
            'desc'  => 'Модерация лота, отклонение, ошибка публикации',
        ],
        'fraud' => [
            'label' => 'Мошенничество / жалоба',
            'desc'  => 'Подозрительная активность, обман, токсичность',
        ],
        'premium' => [
            'label' => 'Premium-подписка',
            'desc'  => 'VIP / Ruby / Titan, не применились бонусы',
        ],
        'promo' => [
            'label' => 'Промокод',
            'desc'  => 'Не активируется, лимит, неверное начисление',
        ],
        'bug' => [
            'label' => 'Ошибка сайта',
            'desc'  => 'Баг интерфейса, 500, сломанный сценарий',
        ],
        'security' => [
            'label' => 'Безопасность',
            'desc'  => 'Чужой вход, утечка, подозрительные действия',
        ],
        'staff' => [
            'label' => 'Заявка в состав',
            'desc'  => 'Отклик на роль в команде NULLMARKET',
        ],
        'other' => [
            'label' => 'Другое',
            'desc'  => 'Вопрос, который не подходит под категории выше',
        ],
    ];
}

function nm_support_priorities(): array
{
    return [
        'low' => [
            'label' => 'Низкий',
            'hint'  => 'Не срочно, можно ответить в порядке очереди',
            'color' => '#94a3b8',
        ],
        'normal' => [
            'label' => 'Обычный',
            'hint'  => 'Стандартный приоритет обращения',
            'color' => '#60a5fa',
        ],
        'high' => [
            'label' => 'Высокий',
            'hint'  => 'Мешает пользоваться сервисом',
            'color' => '#fbbf24',
        ],
        'urgent' => [
            'label' => 'Срочный',
            'hint'  => 'Деньги, безопасность, активный спор',
            'color' => '#f43f5e',
        ],
    ];
}

function nm_support_statuses(): array
{
    return [
        'open'         => 'Открыт',
        'pending_user' => 'Ждём ответа',
        'pending_staff'=> 'В работе',
        'resolved'     => 'Решён',
        'closed'       => 'Закрыт',
    ];
}

function nm_support_gen_public_id(PDO $pdo): string
{
    for ($i = 0; $i < 12; $i++) {
        $id = (string)random_int(10000, 99999);
        $st = $pdo->prepare('SELECT 1 FROM nm_tickets WHERE public_id = ? LIMIT 1');
        $st->execute([$id]);
        if (!$st->fetchColumn()) {
            return $id;
        }
    }
    return (string)random_int(10000, 99999);
}

function nm_support_create(PDO $pdo, array $user, array $payload): array
{
    nm_support_ensure_tables($pdo);
    $types = nm_support_types();
    $prios = nm_support_priorities();

    $type = (string)($payload['type'] ?? 'other');
    $priority = (string)($payload['priority'] ?? 'normal');
    $subject = trim((string)($payload['subject'] ?? ''));
    $body = trim((string)($payload['body'] ?? ''));
    $orderId = (int)($payload['related_order_id'] ?? 0);
    $lotId = (int)($payload['related_lot_id'] ?? 0);

    if (!isset($types[$type])) {
        return ['ok' => false, 'message' => 'Выберите тип проблемы.'];
    }
    if (!isset($prios[$priority])) {
        return ['ok' => false, 'message' => 'Выберите приоритет.'];
    }
    if ($subject === '' || mb_strlen($subject) < 4) {
        return ['ok' => false, 'message' => 'Тема слишком короткая.'];
    }
    if ($body === '' || mb_strlen($body) < 10) {
        return ['ok' => false, 'message' => 'Опишите проблему подробнее (минимум 10 символов).'];
    }
    if (mb_strlen($subject) > 190) {
        return ['ok' => false, 'message' => 'Тема слишком длинная.'];
    }

    // staff applications get high by default policy? keep user choice but cap urgent for non-security/deal
    if ($priority === 'urgent' && !in_array($type, ['security', 'deal', 'payment', 'withdraw', 'fraud'], true)) {
        $priority = 'high';
    }

    $publicId = nm_support_gen_public_id($pdo);
    $st = $pdo->prepare(
        'INSERT INTO nm_tickets
        (public_id, user_id, type, priority, subject, body, status, related_order_id, related_lot_id, created_at)
        VALUES (?,?,?,?,?,?,\'open\',?,?,NOW())'
    );
    $st->execute([
        $publicId,
        (int)$user['id'],
        $type,
        $priority,
        $subject,
        $body,
        $orderId > 0 ? $orderId : null,
        $lotId > 0 ? $lotId : null,
    ]);
    $id = (int)$pdo->lastInsertId();

    // first message = body snapshot in replies for thread UX
    $pdo->prepare(
        'INSERT INTO nm_ticket_replies (ticket_id, user_id, is_staff, body, created_at) VALUES (?,?,0,?,NOW())'
    )->execute([$id, (int)$user['id'], $body]);

    return ['ok' => true, 'id' => $id, 'public_id' => $publicId, 'message' => 'Обращение создано.'];
}

function nm_support_user_tickets(PDO $pdo, int $userId, int $limit = 50): array
{
    nm_support_ensure_tables($pdo);
    $st = $pdo->prepare(
        'SELECT * FROM nm_tickets WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int)$limit
    );
    $st->execute([$userId]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function nm_support_get(PDO $pdo, int $id): ?array
{
    nm_support_ensure_tables($pdo);
    $st = $pdo->prepare('SELECT * FROM nm_tickets WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function nm_support_replies(PDO $pdo, int $ticketId): array
{
    $st = $pdo->prepare(
        'SELECT r.*, u.username
         FROM nm_ticket_replies r
         LEFT JOIN users u ON u.id = r.user_id
         WHERE r.ticket_id = ?
         ORDER BY r.id ASC'
    );
    $st->execute([$ticketId]);
    return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function nm_support_reply(PDO $pdo, array $user, int $ticketId, string $body, bool $asStaff = false): array
{
    nm_support_ensure_tables($pdo);
    $body = trim($body);
    if ($body === '' || mb_strlen($body) < 1) {
        return ['ok' => false, 'message' => 'Пустое сообщение.'];
    }
    $ticket = nm_support_get($pdo, $ticketId);
    if (!$ticket) {
        return ['ok' => false, 'message' => 'Тикет не найден.'];
    }
    $uid = (int)$user['id'];
    $isOwner = (int)$ticket['user_id'] === $uid;
    if (!$isOwner && !$asStaff) {
        return ['ok' => false, 'message' => 'Нет доступа.'];
    }
    if (in_array((string)$ticket['status'], ['closed'], true) && !$asStaff) {
        return ['ok' => false, 'message' => 'Тикет закрыт.'];
    }

    $pdo->prepare(
        'INSERT INTO nm_ticket_replies (ticket_id, user_id, is_staff, body, created_at) VALUES (?,?,?,?,NOW())'
    )->execute([$ticketId, $uid, $asStaff ? 1 : 0, $body]);

    $status = $asStaff ? 'pending_user' : 'pending_staff';
    $pdo->prepare('UPDATE nm_tickets SET status = ?, last_reply_at = NOW(), updated_at = NOW() WHERE id = ?')
        ->execute([$status, $ticketId]);

    return ['ok' => true, 'message' => 'Сообщение отправлено.'];
}
