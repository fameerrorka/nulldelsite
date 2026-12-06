<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_guest();

$pageTitle = 'Сброс пароля - NULLMARKET';
$activeNav = '';
$error = '';
$success = '';
$emailVal = '';
$pageScripts = ['/assets/js/auth.js'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела.';
 } elseif (!auth_rate_limit('forgot:' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 5, 600)) {
 $error = 'Слишком много запросов. Подождите.';
 } else {
 $emailVal = trim((string)($_POST['email'] ?? ''));
 if (!filter_var($emailVal, FILTER_VALIDATE_EMAIL)) {
 $error = 'Укажите корректный email.';
 } else {
 try {
 $st = $pdo->prepare('SELECT id, username, email FROM users WHERE email = ? LIMIT 1');
 $st->execute([$emailVal]);
 $row = $st->fetch();
 // всегда одинаковый ответ
 $success = 'Если аккаунт существует, мы отправили письмо со ссылкой для сброса пароля.';
 if ($row) {
 $token = create_password_reset_token($pdo, (int)$row['id']);
 if ($token) {
 nm_send_password_reset_mail((string)$row['email'], (string)$row['username'], $token);
 }
 }
 } catch (Throwable $e) {
 $error = 'Не удалось обработать запрос. Проверьте миграцию reset_token.';
 }
 }
 }
}

$user = null;
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/auth/forgot.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
