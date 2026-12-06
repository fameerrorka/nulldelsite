<?php
declare(strict_types=1);

/**
 * Совместимость legacy profile.php / admin.php с rewrite-ядром.
 */

if (!function_exists('is_logged_in')) {
 function is_logged_in(): bool
 {
 nm_session_start();
 return !empty($_SESSION['user_id']);
 }
}

if (!function_exists('verify_csrf')) {
 function verify_csrf($token): bool
 {
 return csrf_verify(is_string($token) ? $token : null);
 }
}

if (!function_exists('nm_user_by_public_id')) {
 function nm_user_by_public_id(PDO $pdo, string $publicId): ?array
 {
 if (function_exists('find_user_by_public_id')) {
 return find_user_by_public_id($pdo, $publicId);
 }
 try {
 $st = $pdo->prepare('SELECT * FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$publicId]);
 $row = $st->fetch();
 return $row ?: null;
 } catch (Throwable $e) {
 return null;
 }
 }
}

if (!function_exists('nm_role_label')) {
 function nm_role_label(string $code): string
 {
 $info = function_exists('nm_role_info') ? nm_role_info($code) : null;
 if ($info && !empty($info['title'])) {
 return (string)$info['title'];
 }
 return $code === 'user' ? 'Пользователь' : $code;
 }
}

if (!function_exists('nm_profile_role_label')) {
 function nm_profile_role_label(string $code): string
 {
 return nm_role_label($code);
 }
}

if (!function_exists('nm_role_class')) {
 function nm_role_class(string $code): string
 {
 $info = function_exists('nm_role_info') ? nm_role_info($code) : null;
 if ($info && !empty($info['badge'])) {
 return (string)$info['badge'];
 }
 return preg_replace('/[^a-z0-9_\-]/i', '', $code) ?: 'user';
 }
}

if (!function_exists('nm_display_username')) {
 function nm_display_username(string $username, string $badge = ''): string
 {
 if (in_array(mb_strtolower($username, 'UTF-8'), ['system', 'nullmarket'], true)) {
 return 'NullMarket';
 }
 return $username;
 }
}

if (!function_exists('nm_is_system_account')) {
 function nm_is_system_account(string $username, string $badge = ''): bool
 {
 $u = mb_strtolower(trim($username), 'UTF-8');
 return in_array($u, ['system', 'nullmarket'], true) || $badge === 'system';
 }
}

if (!function_exists('nm_is_nullbot_account')) {
 function nm_is_nullbot_account(string $username, int $id = 0, string $publicId = ''): bool
 {
 $u = mb_strtolower(trim($username), 'UTF-8');
 return in_array($u, ['nullbot', 'null_bot'], true);
 }
}

if (!function_exists('nm_presence_statuses')) {
 function nm_presence_statuses(): array
 {
 return [
 'online' => ['label' => 'Онлайн', 'color' => '#23a55a', 'icon' => ''],
 'offline' => ['label' => 'Оффлайн', 'color' => '#80848e', 'icon' => ''],
 'idle' => ['label' => 'АФК', 'color' => '#f0b232', 'icon' => ''],
 'dnd' => ['label' => 'Не беспокоить', 'color' => '#f23f43', 'icon' => ''],
 ];
 }
}

// header/footer aliases for legacy require paths
if (!defined('NM_REWRITE_ROOT')) {
 define('NM_REWRITE_ROOT', dirname(__DIR__));
}
