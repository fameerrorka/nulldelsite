<?php
declare(strict_types=1);
/** @var PDO|null $pdo */

nm_session_start();
$pageTitle = 'Подтвердите email - NULLMARKET';
$activeNav = '';
$email = (string)($_SESSION['pending_verify_email'] ?? '');
$sent = !empty($_SESSION['verify_mail_sent']);
$debugToken = '';
if (!empty(app_config()['app']['debug'])) {
 $debugToken = (string)($_SESSION['last_verify_token'] ?? '');
}
$user = current_user($pdo ?? null);
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/auth/verify-sent.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
