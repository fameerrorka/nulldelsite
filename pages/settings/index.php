<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_auth();

$user = current_user($pdo);
if (!$user) {
 redirect('/auth/login');
}

$error = '';
$success = '';
$profile = $user;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела.';
 } else {
 $action = (string)($_POST['action'] ?? 'save_profile');
 if ($action === 'save_profile') {
 $newName = trim((string)($_POST['username'] ?? ''));
 $newEmail = trim((string)($_POST['email'] ?? ''));
 $newTheme = (string)($_POST['theme'] ?? 'dark');
 if (!preg_match('/^[a-zA-Z0-9_.]{3,32}$/', $newName)) {
 $error = 'Ник: 3-32 символа.';
 } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
 $error = 'Некорректный email.';
 } elseif (!in_array($newTheme, ['dark', 'light'], true)) {
 $error = 'Некорректная тема.';
 } else {
 try {
 $st = $pdo->prepare('SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1');
 $st->execute([$newName, $newEmail, (int)$user['id']]);
 if ($st->fetch()) {
 $error = 'Ник или email уже заняты.';
 } else {
 $pdo->prepare('UPDATE users SET username = ?, email = ?, theme = ? WHERE id = ?')
 ->execute([$newName, $newEmail, $newTheme, (int)$user['id']]);
 save_user_theme($pdo, (int)$user['id'], $newTheme);
 $success = 'Сохранено.';
 $user = current_user($pdo) ?? $user;
 $profile = $user;
 }
 } catch (Throwable $e) {
 $error = 'Не удалось сохранить.';
 }
 }
 } elseif ($action === 'change_password') {
 $cur = (string)($_POST['current_password'] ?? '');
 $n1 = (string)($_POST['new_password'] ?? '');
 $n2 = (string)($_POST['new_password2'] ?? '');
 if (strlen($n1) < 8) {
 $error = 'Новый пароль не короче 8 символов.';
 } elseif ($n1 !== $n2) {
 $error = 'Пароли не совпадают.';
 } else {
 $st = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
 $st->execute([(int)$user['id']]);
 $row = $st->fetch() ?: [];
 $hash = (string)($row['password'] ?? '');
 $ok = $hash && ((str_starts_with($hash, '$') && password_verify($cur, $hash)) || hash_equals($hash, $cur));
 if (!$ok) {
 $error = 'Текущий пароль неверный.';
 } else {
 $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
 ->execute([password_hash($n1, PASSWORD_DEFAULT), (int)$user['id']]);
 $success = 'Пароль обновлён.';
 }
 }
 }
 }
}

$pageTitle = 'Настройки - NULLMARKET';
$activeNav = '';
$theme = resolve_theme($user);
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/settings/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
