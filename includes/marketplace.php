<?php
declare(strict_types=1);

function nm_v2_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $sqlFile = dirname(__DIR__) . '/sql/migration_v2_marketplace.sql';
    if (!is_file($sqlFile)) return;
    try {
        $sql = file_get_contents($sqlFile);
        if ($sql === false) return;
        // strip comments lines
        foreach (preg_split('/;\s*\n/', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '' || str_starts_with($stmt, '--')) continue;
            try { $pdo->exec($stmt); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {}

    // ensure balance column
    try {
        $pdo->exec('ALTER TABLE users ADD COLUMN balance DECIMAL(12,2) NOT NULL DEFAULT 0');
    } catch (Throwable $e) {}
    try {
        $pdo->exec('ALTER TABLE users ADD COLUMN premium_plan VARCHAR(16) NULL');
    } catch (Throwable $e) {}
    try {
        $pdo->exec('ALTER TABLE users ADD COLUMN premium_until DATETIME NULL');
    } catch (Throwable $e) {}
}

function nm_lot_categories(): array
{
    return [
        'accounts'  => 'Аккаунты',
        'currency'  => 'Валюта',
        'items'     => 'Предметы',
        'services'  => 'Услуги',
        'boost'     => 'Буст / прокачка',
        'other'     => 'Другое',
    ];
}

function nm_wallet_balance(PDO $pdo, int $userId): float
{
    $st = $pdo->prepare('SELECT COALESCE(balance,0) FROM users WHERE id = ? LIMIT 1');
    $st->execute([$userId]);
    return (float)$st->fetchColumn();
}

function nm_wallet_credit(PDO $pdo, int $userId, float $amount, string $type, ?string $refType = null, ?int $refId = null, ?string $meta = null): bool
{
    if ($amount == 0.0) return true;
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET balance = COALESCE(balance,0) + ? WHERE id = ?')->execute([$amount, $userId]);
        $bal = nm_wallet_balance($pdo, $userId);
        $pdo->prepare(
            'INSERT INTO nm_wallet_tx (user_id, type, amount, balance_after, ref_type, ref_id, meta) VALUES (?,?,?,?,?,?,?)'
        )->execute([$userId, $type, $amount, $bal, $refType, $refId, $meta]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return false;
    }
}

function nm_wallet_debit(PDO $pdo, int $userId, float $amount, string $type, ?string $refType = null, ?int $refId = null, ?string $meta = null): bool
{
    if ($amount <= 0) return false;
    $bal = nm_wallet_balance($pdo, $userId);
    if ($bal < $amount) return false;
    return nm_wallet_credit($pdo, $userId, -$amount, $type, $refType, $refId, $meta);
}

function nm_premium_plans(): array
{
    return [
        'vip' => [
            'key' => 'vip',
            'name' => 'VIP',
            'price' => 299,
            'days' => 30,
            'color' => '#fbbf24',
            'perks' => ['Значок VIP у ника', 'Приоритет в поддержке', 'До 10 активных лотов'],
        ],
        'ruby' => [
            'key' => 'ruby',
            'name' => 'Ruby',
            'price' => 699,
            'days' => 30,
            'color' => '#f43f5e',
            'perks' => ['Значок Ruby', 'Сниженная комиссия', 'До 25 лотов', 'Приоритет поддержки'],
        ],
        'titan' => [
            'key' => 'titan',
            'name' => 'Titan',
            'price' => 1499,
            'days' => 30,
            'color' => '#a78bfa',
            'perks' => ['Значок Titan', 'Минимальная комиссия', 'Без лимита лотов', 'Выделенный приоритет'],
        ],
    ];
}

function nm_user_premium(PDO $pdo, int $userId): ?array
{
    try {
        $st = $pdo->prepare(
            'SELECT plan, ends_at FROM nm_subscriptions
             WHERE user_id = ? AND is_active = 1 AND ends_at > NOW()
             ORDER BY FIELD(plan, \'titan\',\'ruby\',\'vip\'), ends_at DESC LIMIT 1'
        );
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
        $st = $pdo->prepare('SELECT premium_plan AS plan, premium_until AS ends_at FROM users WHERE id = ? AND premium_until > NOW() LIMIT 1');
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row && !empty($row['plan']) ? $row : null;
    } catch (Throwable $e) {
        return null;
    }
}

function nm_premium_badge_html(?array $prem): string
{
    if (!$prem || empty($prem['plan'])) return '';
    $plan = strtolower((string)$prem['plan']);
    $plans = nm_premium_plans();
    if (!isset($plans[$plan])) return '';
    $name = $plans[$plan]['name'];
    $color = $plans[$plan]['color'];
    return '<span class="prem-badge prem-badge--' . e($plan) . '" style="--prem:' . e($color) . '" title="Подписка ' . e($name) . '">' . e($name) . '</span>';
}

function nm_fee_rate(?array $prem): float
{
    $plan = strtolower((string)($prem['plan'] ?? ''));
    return match ($plan) {
        'titan' => 0.03,
        'ruby' => 0.05,
        'vip' => 0.07,
        default => 0.10,
    };
}

function nm_order_create(PDO $pdo, array $buyer, array $lot, string $note = ''): array
{
    $buyerId = (int)$buyer['id'];
    $sellerId = (int)$lot['seller_id'];
    if ($buyerId === $sellerId) {
        return ['ok' => false, 'message' => 'Нельзя купить свой лот.'];
    }
    if (($lot['status'] ?? '') !== 'active' || (int)($lot['stock'] ?? 0) < 1) {
        return ['ok' => false, 'message' => 'Лот недоступен.'];
    }
    $price = (float)$lot['price'];
    if ($price <= 0) {
        return ['ok' => false, 'message' => 'Некорректная цена.'];
    }
    $prem = nm_user_premium($pdo, $sellerId);
    $feeRate = nm_fee_rate($prem);
    $fee = round($price * $feeRate, 2);

    $bal = nm_wallet_balance($pdo, $buyerId);
    if ($bal < $price) {
        return ['ok' => false, 'message' => 'Недостаточно средств на балансе.'];
    }

    try {
        $pdo->beginTransaction();
        // re-check stock
        $st = $pdo->prepare('SELECT stock, status FROM nm_lots WHERE id = ? FOR UPDATE');
        $st->execute([(int)$lot['id']]);
        $live = $st->fetch(PDO::FETCH_ASSOC);
        if (!$live || $live['status'] !== 'active' || (int)$live['stock'] < 1) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Лот уже недоступен.'];
        }
        if (!nm_wallet_debit($pdo, $buyerId, $price, 'order_hold', 'order', null, 'Эскроу: резерв оплаты')) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Не удалось зарезервировать средства.'];
        }
        $ins = $pdo->prepare(
            'INSERT INTO nm_orders (lot_id, buyer_id, seller_id, amount, fee, status, escrow_held, buyer_note, paid_at, created_at)
             VALUES (?,?,?,?,?,\'paid\',1,?,NOW(),NOW())'
        );
        $ins->execute([(int)$lot['id'], $buyerId, $sellerId, $price, $fee, $note !== '' ? $note : null]);
        $orderId = (int)$pdo->lastInsertId();
        // fix ref on last tx is optional
        $pdo->prepare('UPDATE nm_lots SET stock = stock - 1, status = IF(stock - 1 <= 0, \'sold_out\', status), updated_at = NOW() WHERE id = ?')
            ->execute([(int)$lot['id']]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Заказ создан. Средства в эскроу до подтверждения.', 'order_id' => $orderId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Ошибка создания заказа.'];
    }
}

function nm_order_confirm(PDO $pdo, array $user, int $orderId): array
{
    $st = $pdo->prepare('SELECT * FROM nm_orders WHERE id = ? LIMIT 1');
    $st->execute([$orderId]);
    $order = $st->fetch(PDO::FETCH_ASSOC);
    if (!$order) return ['ok' => false, 'message' => 'Заказ не найден.'];
    if ((int)$order['buyer_id'] !== (int)$user['id']) {
        return ['ok' => false, 'message' => 'Подтвердить может только покупатель.'];
    }
    if (!in_array($order['status'], ['paid', 'delivered'], true)) {
        return ['ok' => false, 'message' => 'Заказ нельзя подтвердить в этом статусе.'];
    }
    $payout = (float)$order['amount'] - (float)$order['fee'];
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE nm_orders SET status = \'confirmed\', escrow_held = 0, confirmed_at = NOW(), updated_at = NOW() WHERE id = ?')
            ->execute([$orderId]);
        nm_wallet_credit($pdo, (int)$order['seller_id'], $payout, 'order_payout', 'order', $orderId, 'Выплата с эскроу');
        $pdo->commit();
        return ['ok' => true, 'message' => 'Сделка подтверждена. Продавцу отправлена выплата.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Ошибка подтверждения.'];
    }
}

function nm_order_deliver(PDO $pdo, array $user, int $orderId, string $note = ''): array
{
    $st = $pdo->prepare('SELECT * FROM nm_orders WHERE id = ? LIMIT 1');
    $st->execute([$orderId]);
    $order = $st->fetch(PDO::FETCH_ASSOC);
    if (!$order) return ['ok' => false, 'message' => 'Заказ не найден.'];
    if ((int)$order['seller_id'] !== (int)$user['id']) {
        return ['ok' => false, 'message' => 'Только продавец может отметить выдачу.'];
    }
    if ($order['status'] !== 'paid') {
        return ['ok' => false, 'message' => 'Неверный статус заказа.'];
    }
    $pdo->prepare('UPDATE nm_orders SET status = \'delivered\', seller_note = ?, delivered_at = NOW(), updated_at = NOW() WHERE id = ?')
        ->execute([$note !== '' ? $note : null, $orderId]);
    return ['ok' => true, 'message' => 'Отмечено: товар выдан. Ждём подтверждения покупателя.'];
}

function nm_order_cancel_refund(PDO $pdo, array $user, int $orderId): array
{
    $st = $pdo->prepare('SELECT * FROM nm_orders WHERE id = ? LIMIT 1');
    $st->execute([$orderId]);
    $order = $st->fetch(PDO::FETCH_ASSOC);
    if (!$order) return ['ok' => false, 'message' => 'Заказ не найден.'];
    $uid = (int)$user['id'];
    if ($uid !== (int)$order['buyer_id'] && $uid !== (int)$order['seller_id']) {
        return ['ok' => false, 'message' => 'Нет доступа.'];
    }
    if (!in_array($order['status'], ['pending', 'paid'], true)) {
        return ['ok' => false, 'message' => 'Отмена недоступна.'];
    }
    try {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE nm_orders SET status = \'refunded\', escrow_held = 0, updated_at = NOW() WHERE id = ?')->execute([$orderId]);
        nm_wallet_credit($pdo, (int)$order['buyer_id'], (float)$order['amount'], 'order_refund', 'order', $orderId, 'Возврат с эскроу');
        $pdo->prepare('UPDATE nm_lots SET stock = stock + 1, status = IF(status = \'sold_out\', \'active\', status), updated_at = NOW() WHERE id = ?')
            ->execute([(int)$order['lot_id']]);
        $pdo->commit();
        return ['ok' => true, 'message' => 'Заказ отменён, средства возвращены покупателю.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return ['ok' => false, 'message' => 'Ошибка отмены.'];
    }
}

function nm_conv_get_or_create(PDO $pdo, int $a, int $b, ?int $orderId = null): int
{
    $u1 = min($a, $b);
    $u2 = max($a, $b);
    $st = $pdo->prepare('SELECT id FROM nm_conversations WHERE user_a = ? AND user_b = ? AND ((order_id IS NULL AND ? IS NULL) OR order_id = ?) LIMIT 1');
    $st->execute([$u1, $u2, $orderId, $orderId]);
    $id = $st->fetchColumn();
    if ($id) return (int)$id;
    $pdo->prepare('INSERT INTO nm_conversations (user_a, user_b, order_id, created_at) VALUES (?,?,?,NOW())')
        ->execute([$u1, $u2, $orderId]);
    return (int)$pdo->lastInsertId();
}

function nm_msg_send(PDO $pdo, int $convId, int $senderId, string $body): bool
{
    $body = trim($body);
    if ($body === '' || mb_strlen($body) > 4000) return false;
    $pdo->prepare('INSERT INTO nm_messages (conversation_id, sender_id, body, created_at) VALUES (?,?,?,NOW())')
        ->execute([$convId, $senderId, $body]);
    $pdo->prepare('UPDATE nm_conversations SET last_message_at = NOW() WHERE id = ?')->execute([$convId]);
    return true;
}
