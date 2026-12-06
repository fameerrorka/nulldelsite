<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_guest();

$pageTitle = 'Вход - NULLMARKET';
$activeNav = '';
$error = '';
$loginValue = '';

$redirect = (string)($_GET['redirect'] ?? $_POST['redirect'] ?? '/');
if ($redirect === '' || str_starts_with($redirect, '//') || !str_starts_with($redirect, '/')) {
 $redirect = '/';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела. Обновите страницу и попробуйте снова.';
 } elseif (!auth_rate_limit('login:' . ($_SERVER['REMOTE_ADDR'] ?? 'x'))) {
 $error = 'Слишком много попыток. Подождите несколько минут.';
 } else {
 $loginValue = trim((string)($_POST['login'] ?? ''));
 $password = (string)($_POST['password'] ?? '');

 if ($loginValue === '' || $password === '') {
 $error = 'Введите логин и пароль.';
 } else {
 try {
 $st = $pdo->prepare(
 'SELECT id, username, email, password_hash, password, theme
 FROM users
 WHERE username = ? OR email = ?
 LIMIT 1'
 );
 $st->execute([$loginValue, $loginValue]);
 $row = $st->fetch();
 } catch (Throwable $e) {
 // password column name variants
 try {
 $st = $pdo->prepare(
 'SELECT id, username, email, password, theme
 FROM users WHERE username = ? OR email = ? LIMIT 1'
 );
 $st->execute([$loginValue, $loginValue]);
 $row = $st->fetch() ?: null;
 } catch (Throwable $e2) {
 $row = null;
 $error = 'Ошибка базы данных. Проверьте миграции.';
 }
 }

 if (!$error && !$row) {
 $error = 'Неверный логин или пароль.';
 } elseif (!$error && $row) {
 $hash = (string)($row['password_hash'] ?? $row['password'] ?? '');
 $ok = false;
 if ($hash !== '' && str_starts_with($hash, '$')) {
 $ok = password_verify($password, $hash);
 } elseif ($hash !== '') {
 // legacy plain / md5 - only for migration period
 $ok = hash_equals($hash, $password) || hash_equals($hash, md5($password));
 }
 if (!$ok) {
 $error = 'Неверный логин или пароль.';
 } else {
 // email verify временно отключено (все считаются подтверждёнными)
 if (false) {
 } else {
 session_regenerate_id(true);
 $_SESSION['user_id'] = (int)$row['id'];
 $theme = in_array(($row['theme'] ?? ''), ['dark', 'light'], true)
 ? (string)$row['theme']
 : 'dark';
 $_SESSION['theme'] = $theme;
 setcookie('nm_theme', $theme, [
 'expires' => time() + 86400 * 365,
 'path' => '/',
 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
 'httponly' => false,
 'samesite' => 'Lax',
 ]);
 // rehash if legacy
 if ($hash !== '' && !str_starts_with($hash, '$2y$') && !str_starts_with($hash, '$argon')) {
 try {
 $new = password_hash($password, PASSWORD_DEFAULT);
 $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
 ->execute([$new, (int)$row['id']]);
 } catch (Throwable $e) {
 }
 }
 nm_remember_login_device(
 $pdo,
 (int)$row['id'],
 (string)($row['email'] ?? ''),
 (string)($row['username'] ?? '')
 );
 redirect($redirect);
 }
 }
 }
 }
 }
}

$user = null;
$theme = resolve_theme(null);
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/auth/login.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
