<?php
declare(strict_types=1);
/** @var PDO $pdo */

require_once dirname(__DIR__, 2) . '/includes/support.php';
nm_session_start();
if (!is_logged_in()) {
    header('Location: /auth/login?redirect=' . rawurlencode('/me/tickets'));
    exit;
}

$user = current_user($pdo);
nm_support_ensure_tables($pdo);

$types = nm_support_types();
$priorities = nm_support_priorities();
$statuses = nm_support_statuses();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу.';
    } else {
        $res = nm_support_create($pdo, $user, [
            'type' => (string)($_POST['type'] ?? 'other'),
            'priority' => (string)($_POST['priority'] ?? 'normal'),
            'subject' => (string)($_POST['subject'] ?? ''),
            'body' => (string)($_POST['body'] ?? ''),
            'related_order_id' => (int)($_POST['related_order_id'] ?? 0),
            'related_lot_id' => (int)($_POST['related_lot_id'] ?? 0),
        ]);
        if (!empty($res['ok'])) {
            header('Location: /me/tickets/' . rawurlencode((string)$res['public_id']));
            exit;
        }
        $error = (string)($res['message'] ?? 'Не удалось создать обращение.');
    }
}

$tickets = nm_support_user_tickets($pdo, (int)$user['id']);

$pageTitle = 'Поддержка';
$activeNav = '';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/support/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
