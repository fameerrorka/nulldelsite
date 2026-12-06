<?php
declare(strict_types=1);
/** @var PDO $pdo */

require_once dirname(__DIR__, 2) . '/includes/support.php';
nm_session_start();
if (!is_logged_in()) {
    header('Location: /auth/login?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/me/tickets'));
    exit;
}

$user = current_user($pdo);
nm_support_ensure_tables($pdo);

$publicId = (string)($routeVars['id'] ?? ($_GET['id'] ?? ''));
$publicId = preg_replace('/[^0-9A-Za-z]/', '', $publicId) ?? '';

$ticket = null;
if ($publicId !== '') {
    $st = $pdo->prepare('SELECT * FROM nm_tickets WHERE public_id = ? LIMIT 1');
    $st->execute([$publicId]);
    $ticket = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!$ticket) {
    http_response_code(404);
    require dirname(__DIR__) . '/404.php';
    exit;
}

$lvl = (int)($user['admin_level'] ?? 0);
$isOwner = (int)$ticket['user_id'] === (int)$user['id'];
if (!$isOwner && $lvl < 1) {
    http_response_code(403);
    require dirname(__DIR__) . '/403.php';
    exit;
}

$types = nm_support_types();
$priorities = nm_support_priorities();
$statuses = nm_support_statuses();
$error = '';
$success = !empty($_GET['ok']) ? 'Обращение создано.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела.';
    } else {
        $action = (string)($_POST['action'] ?? 'reply');
        if ($action === 'close' && $isOwner) {
            $pdo->prepare("UPDATE nm_tickets SET status = 'closed', closed_at = NOW(), updated_at = NOW() WHERE id = ?")
                ->execute([(int)$ticket['id']]);
            $ticket = nm_support_get($pdo, (int)$ticket['id']);
            $success = 'Обращение закрыто.';
        } else {
            $asStaff = $lvl >= 1 && !$isOwner;
            $res = nm_support_reply($pdo, $user, (int)$ticket['id'], (string)($_POST['body'] ?? ''), $asStaff);
            if (!empty($res['ok'])) {
                header('Location: /me/tickets/' . rawurlencode((string)$ticket['public_id']));
                exit;
            }
            $error = (string)($res['message'] ?? 'Ошибка');
        }
    }
}

$replies = nm_support_replies($pdo, (int)$ticket['id']);

$pageTitle = 'Тикет #' . ($ticket['public_id'] ?? $ticket['id']);
$activeNav = '';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/support/ticket.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
