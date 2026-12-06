<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/roles.php';
require_once __DIR__ . '/includes/legacy_bootstrap.php';

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_config(): array
{
    static $cfg;
    $cfg ??= require __DIR__ . '/config.php';
    return $cfg;
}

function app_name(): string
{
    return (string)(app_config()['app']['name'] ?? 'NULLMARKET');
}

function nm_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $cfg = app_config();
    $name = (string)($cfg['session']['name'] ?? 'nullmarket_sid');
    session_name($name);
    session_set_cookie_params([
        'lifetime' => (int)($cfg['session']['lifetime'] ?? 86400 * 30),
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly'  => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function is_logged_in(): bool
{
    nm_session_start();
    return !empty($_SESSION['user_id']);
}

function current_user(?PDO $pdo = null): ?array
{
    if (!is_logged_in()) {
        return null;
    }
    if (!$pdo instanceof PDO) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, public_id, username, email, role, balance, theme, created_at, email_verified_at, admin_level, admin_role, staff_since
             FROM users WHERE id = ? LIMIT 1'
        );
        $st->execute([(int)$_SESSION['user_id']]);
        $row = $st->fetch();
        if (!$row) {
            // try without theme column
            $st = $pdo->prepare(
                'SELECT id, public_id, username, email, role, balance, created_at
                 FROM users WHERE id = ? LIMIT 1'
            );
            $st->execute([(int)$_SESSION['user_id']]);
            $row = $st->fetch() ?: null;
            if ($row) {
                $row['theme'] = $_SESSION['theme'] ?? 'dark';
            }
        }
        return $row ?: null;
    } catch (Throwable $e) {
        try {
            $st = $pdo->prepare(
                'SELECT id, public_id, username, email, role, balance, created_at
                 FROM users WHERE id = ? LIMIT 1'
            );
            $st->execute([(int)$_SESSION['user_id']]);
            $row = $st->fetch() ?: null;
            if ($row) {
                $row['theme'] = $_SESSION['theme'] ?? 'dark';
            }
            return $row;
        } catch (Throwable $e2) {
            return null;
        }
    }
}

function csrf_token(): string
{
    nm_session_start();
    if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_verify(?string $token): bool
{
    nm_session_start();
    if (!$token || empty($_SESSION['csrf'])) {
        return false;
    }
    return hash_equals((string)$_SESSION['csrf'], $token);
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

/** Guest → cookie; user → session + DB */
function resolve_theme(?array $user = null): string
{
    nm_session_start();
    if ($user && !empty($user['theme']) && in_array($user['theme'], ['dark', 'light'], true)) {
        return $user['theme'];
    }
    if (!empty($_SESSION['theme']) && in_array($_SESSION['theme'], ['dark', 'light'], true)) {
        return (string)$_SESSION['theme'];
    }
    if (!empty($_COOKIE['nm_theme']) && in_array($_COOKIE['nm_theme'], ['dark', 'light'], true)) {
        return (string)$_COOKIE['nm_theme'];
    }
    return 'dark';
}

function save_user_theme(PDO $pdo, int $userId, string $theme): bool
{
    if (!in_array($theme, ['dark', 'light'], true)) {
        return false;
    }
    nm_session_start();
    $_SESSION['theme'] = $theme;
    setcookie('nm_theme', $theme, [
        'expires'  => time() + 86400 * 365,
        'path'     => '/',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => false,
        'samesite' => 'Lax',
    ]);
    try {
        $st = $pdo->prepare('UPDATE users SET theme = ? WHERE id = ?');
        $st->execute([$theme, $userId]);
        return true;
    } catch (Throwable $e) {
        // column may not exist yet
        return false;
    }
}

function auth_rate_limit(string $key, int $max = 8, int $window = 300): bool
{
    nm_session_start();
    $bucket = $_SESSION['auth_rl'][$key] ?? ['n' => 0, 't' => time()];
    if (time() - (int)$bucket['t'] > $window) {
        $bucket = ['n' => 0, 't' => time()];
    }
    $bucket['n'] = (int)$bucket['n'] + 1;
    $_SESSION['auth_rl'][$key] = $bucket;
    return $bucket['n'] <= $max;
}

function home_stats(PDO $pdo): array
{
    $out = [
        'users'       => 0,
        'listings'    => 0,
        'deals'       => 0,
        'success_pct' => null,
    ];
    try {
        $out['users'] = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    } catch (Throwable $e) {
    }

    foreach (['listings', 'nm_lots', 'lots', 'products', 'market_lots'] as $t) {
        try {
            $out['listings'] = (int)$pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            if ($out['listings'] > 0) {
                break;
            }
        } catch (Throwable $e) {
        }
    }

    foreach (['deals', 'orders', 'transactions'] as $t) {
        try {
            $out['deals'] = (int)$pdo->query("SELECT COUNT(*) FROM `{$t}`")->fetchColumn();
            if ($out['deals'] > 0) {
                break;
            }
        } catch (Throwable $e) {
        }
    }

    return $out;
}

function require_guest(): void
{
    if (is_logged_in()) {
        redirect('/');
    }
}

function require_auth(): void
{
    if (!is_logged_in()) {
        redirect('/auth/login?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
    }
}


function generate_public_id(PDO $pdo): string
{
    for ($i = 0; $i < 40; $i++) {
        $id = (string)random_int(10000, 99999);
        try {
            $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
            $st->execute([$id]);
            if (!$st->fetch()) {
                return $id;
            }
        } catch (Throwable $e) {
            // column missing  -  still return random
            return $id;
        }
    }
    // fallback almost unique
    return (string)random_int(10000, 99999);
}

function find_user_by_public_id(PDO $pdo, string $publicId): ?array
{
    $publicId = preg_replace('/\D+/', '', $publicId) ?? '';
    if (strlen($publicId) < 4 || strlen($publicId) > 10) {
        return null;
    }
    try {
        $st = $pdo->prepare(
            'SELECT id, public_id, username, email, role, balance, theme, created_at, is_banned, admin_level, admin_role, staff_since
             FROM users WHERE public_id = ? LIMIT 1'
        );
        $st->execute([$publicId]);
        $row = $st->fetch();
        return $row ?: null;
    } catch (Throwable $e) {
        try {
            $st = $pdo->prepare(
                'SELECT id, public_id, username, email, role, balance, theme, created_at, admin_level, admin_role, staff_since
                 FROM users WHERE public_id = ? LIMIT 1'
            );
            $st->execute([$publicId]);
            $row = $st->fetch();
            if ($row) {
                $row['is_banned'] = 0;
            }
            return $row ?: null;
        } catch (Throwable $e2) {
            return null;
        }
    }
}

function user_profile_url(array $user): string
{
    $pid = (string)($user['public_id'] ?? '');
    if ($pid === '') {
        return '/users/' . (int)($user['id'] ?? 0) . '/';
    }
    return '/users/' . $pid . '/';
}


function nm_app_base_url(): string
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $host = $_SERVER['HTTP_HOST'] ?? 'nullmarket.pro';
    return ($https ? 'https' : 'http') . '://' . $host;
}

/* replaced below */

function create_email_verify_token(PDO $pdo, int $userId): ?string
{
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + 86400);
    try {
        $st = $pdo->prepare('UPDATE users SET verify_token = ?, verify_token_expires = ?, email_verified_at = NULL WHERE id = ?');
        $st->execute([$token, $expires, $userId]);
        return $token;
    } catch (Throwable $e) {
        return null;
    }
}

function nm_send_verification_mail(string $email, string $username, string $token): bool
{
    if (!function_exists('nm_mail_send')) {
        require_once __DIR__ . '/includes/mailer.php';
    }
    $link = nm_app_base_url() . '/auth/verify?token=' . urlencode($token);
    $lead = 'Здравствуйте, <strong style="color:#fff;">' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8')
        . '</strong>! Остался один шаг  -  подтвердите email, чтобы активировать аккаунт на NULLMARKET.';
    $html = nm_mail_layout(
        'Подтвердите email',
        $lead,
        'Подтвердить аккаунт',
        $link,
        'Ссылка действует 24 часа. Если вы не регистрировались на NULLMARKET  -  игнорируйте письмо.'
    );
    $text = "Подтвердите email: {$link}\nСсылка 24 часа.";
    $res = nm_mail_send($email, 'Подтверждение аккаунта NULLMARKET', $html, $text);
    return !empty($res['ok']);
}

function nm_send_password_reset_mail(string $email, string $username, string $token): bool
{
    if (!function_exists('nm_mail_send')) {
        require_once __DIR__ . '/includes/mailer.php';
    }
    $link = nm_app_base_url() . '/auth/reset?token=' . urlencode($token);
    $lead = 'Здравствуйте, <strong style="color:#fff;">' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8')
        . '</strong>! Мы получили запрос на сброс пароля. Если это вы  -  нажмите кнопку ниже.';
    $html = nm_mail_layout(
        'Сброс пароля',
        $lead,
        'Сбросить пароль',
        $link,
        'Ссылка действует 1 час. Если запрос отправляли не вы  -  просто проигнорируйте письмо, пароль не изменится.'
    );
    $text = "Сброс пароля: {$link}\nСсылка 1 час.";
    $res = nm_mail_send($email, 'Сброс пароля NULLMARKET', $html, $text);
    return !empty($res['ok']);
}

function nm_send_new_device_mail(string $email, string $username, array $meta): bool
{
    if (!function_exists('nm_mail_send')) {
        require_once __DIR__ . '/includes/mailer.php';
    }
    $ip = htmlspecialchars((string)($meta['ip'] ?? ' - '), ENT_QUOTES, 'UTF-8');
    $ua = htmlspecialchars((string)($meta['ua'] ?? ' - '), ENT_QUOTES, 'UTF-8');
    $when = htmlspecialchars((string)($meta['when'] ?? date('d.m.Y H:i')), ENT_QUOTES, 'UTF-8');
    $city = htmlspecialchars((string)($meta['city'] ?? ''), ENT_QUOTES, 'UTF-8');

    $lead = 'Здравствуйте, <strong style="color:#fff;">' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8')
        . '</strong>! Зафиксирован вход в аккаунт с нового устройства или IP.'
        . '<div style="margin-top:14px;padding:14px 16px;border-radius:12px;background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.06);">'
        . '<div style="margin:0 0 8px;font-size:13px;color:#949ba4;">IP</div><div style="margin:0 0 12px;color:#fff;font-weight:700;">' . $ip . ($city !== '' ? ' · ' . $city : '') . '</div>'
        . '<div style="margin:0 0 8px;font-size:13px;color:#949ba4;">Когда (МСК)</div><div style="margin:0 0 12px;color:#fff;font-weight:700;">' . $when . '</div>'
        . '<div style="margin:0 0 8px;font-size:13px;color:#949ba4;">Устройство</div><div style="margin:0;color:#fff;font-weight:600;font-size:13px;line-height:1.4;">' . $ua . '</div>'
        . '</div>';

    $html = nm_mail_layout(
        'Новый вход в аккаунт',
        $lead,
        'Открыть настройки безопасности',
        nm_app_base_url() . '/settings',
        'Если это были не вы  -  сразу смените пароль и завершите другие сессии.'
    );
    $text = "Новый вход\nIP: {$ip}\nКогда: {$when}\nUA: {$ua}\nНастройки: " . nm_app_base_url() . '/settings';
    $res = nm_mail_send($email, 'Новый вход в NULLMARKET', $html, $text);
    return !empty($res['ok']);
}

function nm_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
        if (empty($_SERVER[$k])) {
            continue;
        }
        $v = (string)$_SERVER[$k];
        if ($k === 'HTTP_X_FORWARDED_FOR') {
            $v = trim(explode(',', $v)[0]);
        }
        return $v;
    }
    return '0.0.0.0';
}

function nm_remember_login_device(PDO $pdo, int $userId, string $email, string $username): void
{
    $ip = nm_client_ip();
    $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? 'unknown'), 0, 250);
    $when = date('d.m.Y H:i');

    // known devices table optional
    $isNew = true;
    try {
        $st = $pdo->prepare('SELECT id FROM user_login_devices WHERE user_id = ? AND ip = ? LIMIT 1');
        $st->execute([$userId, $ip]);
        if ($st->fetch()) {
            $isNew = false;
            $pdo->prepare('UPDATE user_login_devices SET last_seen_at = NOW(), user_agent = ? WHERE user_id = ? AND ip = ?')
                ->execute([$ua, $userId, $ip]);
        } else {
            $pdo->prepare('INSERT INTO user_login_devices (user_id, ip, user_agent, first_seen_at, last_seen_at) VALUES (?, ?, ?, NOW(), NOW())')
                ->execute([$userId, $ip, $ua]);
        }
    } catch (Throwable $e) {
        // fallback session fingerprint
        nm_session_start();
        $key = 'known_ips';
        $known = $_SESSION[$key] ?? [];
        if (!is_array($known)) {
            $known = [];
        }
        if (in_array($ip, $known, true)) {
            $isNew = false;
        } else {
            $known[] = $ip;
            $_SESSION[$key] = array_slice($known, -20);
            // first login in session lifetime after register  -  skip mail if only one total login attempt
            if (count($known) <= 1 && empty($_SESSION['had_prior_login'])) {
                $isNew = false;
            }
        }
        $_SESSION['had_prior_login'] = 1;
    }

    if ($isNew && $email !== '') {
        nm_send_new_device_mail($email, $username, [
            'ip' => $ip,
            'ua' => $ua,
            'when' => $when,
        ]);
    }
}

function create_password_reset_token(PDO $pdo, int $userId): ?string
{
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', time() + 3600);
    try {
        $st = $pdo->prepare('UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?');
        $st->execute([$token, $expires, $userId]);
        return $token;
    } catch (Throwable $e) {
        return null;
    }
}

