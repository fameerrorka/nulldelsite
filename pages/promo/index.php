<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__, 2) . '/includes/promocodes.php';

if (!is_logged_in()) {
    header('Location: /auth/login?redirect=' . rawurlencode('/promo'));
    exit;
}

$user = current_user($pdo);
nm_promo_ensure_tables($pdo);

$error = '';
$success = '';
$limit = nm_promo_user_activate_limit();
$used = nm_promo_user_activation_count($pdo, (int)$user['id']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела.';
    } else {
        $res = nm_promo_activate_for_user($pdo, $user, (string)($_POST['code'] ?? ''), false);
        if (!empty($res['ok'])) {
            $success = (string)$res['message'];
            $used = nm_promo_user_activation_count($pdo, (int)$user['id']);
        } else {
            $error = (string)($res['message'] ?? 'Ошибка');
        }
    }
}

$mine = [];
try {
    $st = $pdo->prepare(
        'SELECT code, category, created_at FROM promo_activations WHERE user_id = ? ORDER BY id DESC LIMIT 30'
    );
    $st->execute([(int)$user['id']]);
    $mine = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$pageTitle = 'Промокод';
$activeNav = '';
$canPanel = nm_user_can_manage_promos($user);
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/promo/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
