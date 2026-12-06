<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_guest();

$pageTitle = 'Новый пароль - NULLMARKET';
$activeNav = '';
$error = '';
$success = '';
$token = trim((string)($_GET['token'] ?? $_POST['token'] ?? ''));
$pageScripts = ['/assets/js/auth.js'];
$valid = false;
$userId = 0;

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
 try {
 $st = $pdo->prepare(
 'SELECT id FROM users WHERE reset_token = ? AND reset_token_expires > NOW() LIMIT 1'
 );
 $st->execute([$token]);
 $row = $st->fetch();
 if ($row) {
 $valid = true;
 $userId = (int)$row['id'];
 }
 } catch (Throwable $e) {
 $error = 'Ошибка базы. Нужны колонки reset_token / reset_token_expires.';
 }
}

if (!$valid && $error === '') {
 $error = 'Ссылка недействительна или устарела.';
}

if ($valid && $_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела.';
 } else {
 $p1 = (string)($_POST['password'] ?? '');
 $p2 = (string)($_POST['password2'] ?? '');
 if (strlen($p1) < 8) {
 $error = 'Пароль не короче 8 символов.';
 } elseif ($p1 !== $p2) {
 $error = 'Пароли не совпадают.';
 } else {
 $hash = password_hash($p1, PASSWORD_DEFAULT);
 $pdo->prepare(
 'UPDATE users SET password = ?, reset_token = NULL, reset_token_expires = NULL WHERE id = ?'
 )->execute([$hash, $userId]);
 $success = 'Пароль обновлён. Теперь можно войти.';
 $valid = false;
 }
 }
}

$user = null;
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/auth/reset.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
