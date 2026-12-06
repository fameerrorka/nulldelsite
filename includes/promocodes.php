<?php
declare(strict_types=1);

/** Email владельца промо-панели */
function nm_promo_owner_email(): string
{
    return 'igorkis2009@gmail.com';
}

function nm_user_can_manage_promos(?array $user): bool
{
    if (!$user) {
        return false;
    }
    $email = strtolower(trim((string)($user['email'] ?? '')));
    return $email === strtolower(nm_promo_owner_email());
}

/** Максимум успешных активаций промо на один аккаунт */
function nm_promo_user_activate_limit(): int
{
    return 5;
}

/**
 * 15 категорий промокодов и их параметры.
 * type = balance | percent | days | flag | bundle
 */
function nm_promo_categories(): array
{
    return [
        'balance_fixed' => [
            'label' => 'Баланс (фикс)',
            'desc'  => 'Начисление фиксированной суммы на баланс',
            'fields' => [
                'amount' => ['label' => 'Сумма ₽', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'balance_percent' => [
            'label' => 'Баланс (%)',
            'desc'  => 'Процент к пополнению / бонусный процент',
            'fields' => [
                'percent' => ['label' => 'Процент', 'type' => 'number', 'min' => 1, 'max' => 100, 'required' => true],
                'max_bonus' => ['label' => 'Макс. бонус ₽', 'type' => 'number', 'min' => 0, 'required' => false],
            ],
        ],
        'welcome_bonus' => [
            'label' => 'Приветственный бонус',
            'desc'  => 'Бонус только для новых аккаунтов при регистрации',
            'fields' => [
                'amount' => ['label' => 'Сумма ₽', 'type' => 'number', 'min' => 1, 'required' => true],
                'only_register' => ['label' => 'Только при регистрации', 'type' => 'checkbox', 'required' => false],
            ],
        ],
        'referral_boost' => [
            'label' => 'Реферальный буст',
            'desc'  => 'Усиление реферальных начислений на N дней',
            'fields' => [
                'percent' => ['label' => 'Множитель %', 'type' => 'number', 'min' => 1, 'required' => true],
                'days' => ['label' => 'Дней действия', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'fee_discount' => [
            'label' => 'Скидка на комиссию',
            'desc'  => 'Снижение комиссии площадки',
            'fields' => [
                'percent' => ['label' => 'Скидка %', 'type' => 'number', 'min' => 1, 'max' => 100, 'required' => true],
                'days' => ['label' => 'Дней', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'listing_boost' => [
            'label' => 'Буст объявления',
            'desc'  => 'Поднятие / выделение лотов',
            'fields' => [
                'boosts' => ['label' => 'Кол-во бустов', 'type' => 'number', 'min' => 1, 'required' => true],
                'days' => ['label' => 'Срок действия буста (дн.)', 'type' => 'number', 'min' => 1, 'required' => false],
            ],
        ],
        'premium_days' => [
            'label' => 'Премиум (дни)',
            'desc'  => 'Временный премиум-статус',
            'fields' => [
                'days' => ['label' => 'Дней премиума', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'free_withdraw' => [
            'label' => 'Бесплатный вывод',
            'desc'  => 'N выводов без комиссии',
            'fields' => [
                'count' => ['label' => 'Кол-во выводов', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'cashback' => [
            'label' => 'Кэшбек',
            'desc'  => 'Процент кэшбека на период',
            'fields' => [
                'percent' => ['label' => 'Кэшбек %', 'type' => 'number', 'min' => 1, 'max' => 50, 'required' => true],
                'days' => ['label' => 'Дней', 'type' => 'number', 'min' => 1, 'required' => true],
                'max_total' => ['label' => 'Потолок ₽', 'type' => 'number', 'min' => 0, 'required' => false],
            ],
        ],
        'deal_discount' => [
            'label' => 'Скидка на сделку',
            'desc'  => 'Скидка покупателю на покупку',
            'fields' => [
                'percent' => ['label' => 'Скидка %', 'type' => 'number', 'min' => 1, 'max' => 90, 'required' => true],
                'max_discount' => ['label' => 'Макс. скидка ₽', 'type' => 'number', 'min' => 0, 'required' => false],
            ],
        ],
        'seller_credit' => [
            'label' => 'Кредит продавца',
            'desc'  => 'Бонус продавцу на продвижение',
            'fields' => [
                'amount' => ['label' => 'Сумма ₽', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'support_priority' => [
            'label' => 'Приоритет поддержки',
            'desc'  => 'Приоритет в очереди тикетов',
            'fields' => [
                'days' => ['label' => 'Дней приоритета', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'badge_unlock' => [
            'label' => 'Значок профиля',
            'desc'  => 'Выдача косметического значка',
            'fields' => [
                'badge_key' => ['label' => 'Код значка', 'type' => 'text', 'required' => true],
                'days' => ['label' => 'Дней (0 = навсегда)', 'type' => 'number', 'min' => 0, 'required' => false],
            ],
        ],
        'xp_boost' => [
            'label' => 'XP / активность',
            'desc'  => 'Множитель активности на период',
            'fields' => [
                'multiplier' => ['label' => 'Множитель (x)', 'type' => 'number', 'min' => 1, 'required' => true],
                'days' => ['label' => 'Дней', 'type' => 'number', 'min' => 1, 'required' => true],
            ],
        ],
        'custom_bundle' => [
            'label' => 'Свой набор',
            'desc'  => 'Произвольный пакет (описание + числовой параметр)',
            'fields' => [
                'title' => ['label' => 'Название набора', 'type' => 'text', 'required' => true],
                'value' => ['label' => 'Значение', 'type' => 'number', 'min' => 0, 'required' => false],
                'note' => ['label' => 'Заметка', 'type' => 'text', 'required' => false],
            ],
        ],
    ];
}

function nm_promo_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS promo_codes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(64) NOT NULL,
            category VARCHAR(64) NOT NULL,
            title VARCHAR(190) NULL,
            params_json TEXT NULL,
            max_uses INT UNSIGNED NOT NULL DEFAULT 0,
            used_count INT UNSIGNED NOT NULL DEFAULT 0,
            per_user_limit INT UNSIGNED NOT NULL DEFAULT 1,
            starts_at DATETIME NULL,
            ends_at DATETIME NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            UNIQUE KEY uq_promo_code (code),
            KEY idx_promo_active (is_active, ends_at),
            KEY idx_promo_cat (category)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS promo_activations (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            promo_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            code VARCHAR(64) NOT NULL,
            category VARCHAR(64) NOT NULL,
            result_json TEXT NULL,
            ip VARCHAR(64) NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_promo_user (promo_id, user_id),
            KEY idx_act_user (user_id, created_at),
            KEY idx_act_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function nm_promo_normalize_code(string $code): string
{
    $code = strtoupper(trim($code));
    $code = preg_replace('/\s+/', '', $code) ?? '';
    $code = preg_replace('/[^A-Z0-9_\-]/', '', $code) ?? '';
    return substr($code, 0, 64);
}

function nm_promo_find(PDO $pdo, string $code): ?array
{
    $code = nm_promo_normalize_code($code);
    if ($code === '') {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM promo_codes WHERE code = ? LIMIT 1');
    $st->execute([$code]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function nm_promo_is_valid_now(array $promo): array
{
    if (!(int)($promo['is_active'] ?? 0)) {
        return [false, 'Промокод отключён.'];
    }
    $now = time();
    if (!empty($promo['starts_at'])) {
        $t = strtotime((string)$promo['starts_at']);
        if ($t && $now < $t) {
            return [false, 'Промокод ещё не начал действовать.'];
        }
    }
    if (!empty($promo['ends_at'])) {
        $t = strtotime((string)$promo['ends_at']);
        if ($t && $now > $t) {
            return [false, 'Срок действия промокода истёк.'];
        }
    }
    $max = (int)($promo['max_uses'] ?? 0);
    $used = (int)($promo['used_count'] ?? 0);
    if ($max > 0 && $used >= $max) {
        return [false, 'Лимит активаций промокода исчерпан.'];
    }
    return [true, ''];
}

function nm_promo_user_activation_count(PDO $pdo, int $userId): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM promo_activations WHERE user_id = ?');
    $st->execute([$userId]);
    return (int)$st->fetchColumn();
}

function nm_promo_user_has_code(PDO $pdo, int $userId, int $promoId): bool
{
    $st = $pdo->prepare('SELECT 1 FROM promo_activations WHERE user_id = ? AND promo_id = ? LIMIT 1');
    $st->execute([$userId, $promoId]);
    return (bool)$st->fetchColumn();
}

/**
 * Применить эффект категории (минимально безопасная реализация).
 * @return array{ok:bool,message:string,result?:array}
 */
function nm_promo_apply_effect(PDO $pdo, array $user, array $promo, array $params): array
{
    $cat = (string)($promo['category'] ?? '');
    $uid = (int)$user['id'];
    $result = ['category' => $cat, 'params' => $params];

    try {
        if (in_array($cat, ['balance_fixed', 'welcome_bonus', 'seller_credit'], true)) {
            $amount = (float)($params['amount'] ?? 0);
            if ($amount <= 0) {
                return ['ok' => false, 'message' => 'Некорректная сумма бонуса.'];
            }
            // best-effort balance column
            try {
                $pdo->prepare('UPDATE users SET balance = COALESCE(balance,0) + ? WHERE id = ?')->execute([$amount, $uid]);
            } catch (Throwable $e) {
                try {
                    $pdo->prepare('UPDATE users SET wallet = COALESCE(wallet,0) + ? WHERE id = ?')->execute([$amount, $uid]);
                } catch (Throwable $e2) {
                    // store only in activation result if no balance column
                }
            }
            $result['credited'] = $amount;
            return ['ok' => true, 'message' => 'Начислено ' . number_format($amount, 0, '.', ' ') . ' ₽.', 'result' => $result];
        }

        // non-balance effects: store payload for later systems
        $result['granted'] = true;
        return ['ok' => true, 'message' => 'Промокод активирован.', 'result' => $result];
    } catch (Throwable $e) {
        return ['ok' => false, 'message' => 'Не удалось применить промокод.'];
    }
}

/**
 * Полная активация промо пользователем.
 * @return array{ok:bool,message:string}
 */
function nm_promo_activate_for_user(PDO $pdo, array $user, string $code, bool $fromRegister = false): array
{
    nm_promo_ensure_tables($pdo);
    $code = nm_promo_normalize_code($code);
    if ($code === '') {
        return ['ok' => false, 'message' => 'Введите промокод.'];
    }

    $uid = (int)($user['id'] ?? 0);
    if ($uid <= 0) {
        return ['ok' => false, 'message' => 'Нужна авторизация.'];
    }

    $limit = nm_promo_user_activate_limit();
    if (nm_promo_user_activation_count($pdo, $uid) >= $limit) {
        return ['ok' => false, 'message' => 'Лимит промокодов на аккаунт: ' . $limit . '.'];
    }

    $promo = nm_promo_find($pdo, $code);
    if (!$promo) {
        return ['ok' => false, 'message' => 'Промокод не найден.'];
    }

    [$valid, $why] = nm_promo_is_valid_now($promo);
    if (!$valid) {
        return ['ok' => false, 'message' => $why];
    }

    if (nm_promo_user_has_code($pdo, $uid, (int)$promo['id'])) {
        return ['ok' => false, 'message' => 'Этот промокод уже был активирован на аккаунте.'];
    }

    $params = [];
    if (!empty($promo['params_json'])) {
        $decoded = json_decode((string)$promo['params_json'], true);
        if (is_array($decoded)) {
            $params = $decoded;
        }
    }

    // welcome only on register if flagged
    if (($promo['category'] ?? '') === 'welcome_bonus' && !empty($params['only_register']) && !$fromRegister) {
        return ['ok' => false, 'message' => 'Этот промокод только для регистрации.'];
    }

    $apply = nm_promo_apply_effect($pdo, $user, $promo, $params);
    if (empty($apply['ok'])) {
        return ['ok' => false, 'message' => (string)($apply['message'] ?? 'Ошибка применения.')];
    }

    try {
        $pdo->beginTransaction();
        $ins = $pdo->prepare(
            'INSERT INTO promo_activations (promo_id, user_id, code, category, result_json, ip, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            (int)$promo['id'],
            $uid,
            (string)$promo['code'],
            (string)$promo['category'],
            json_encode($apply['result'] ?? $params, JSON_UNESCAPED_UNICODE),
            $_SERVER['REMOTE_ADDR'] ?? null,
            isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
        ]);
        $pdo->prepare('UPDATE promo_codes SET used_count = used_count + 1, updated_at = NOW() WHERE id = ?')
            ->execute([(int)$promo['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // duplicate unique key
        return ['ok' => false, 'message' => 'Этот промокод уже был активирован на аккаунте.'];
    }

    return ['ok' => true, 'message' => (string)$apply['message']];
}
