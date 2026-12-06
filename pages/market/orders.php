<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/market/orders'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$uid = (int)$user['id'];
$error = ''; $success = !empty($_GET['ok']) ? 'Заказ создан. Средства в эскроу.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST['csrf'] ?? null)) {
  $oid = (int)($_POST['order_id'] ?? 0);
  $action = (string)($_POST['action'] ?? '');
  $note = trim((string)($_POST['note'] ?? ''));
  $res = match ($action) {
    'confirm' => nm_order_confirm($pdo, $user, $oid),
    'deliver' => nm_order_deliver($pdo, $user, $oid, $note),
    'cancel' => nm_order_cancel_refund($pdo, $user, $oid),
    default => ['ok' => false, 'message' => 'Неизвестное действие'],
  };
  if (!empty($res['ok'])) $success = (string)$res['message'];
  else $error = (string)($res['message'] ?? 'Ошибка');
}

$st = $pdo->prepare(
  'SELECT o.*, l.title AS lot_title,
          bu.username AS buyer_name, su.username AS seller_name
   FROM nm_orders o
   LEFT JOIN nm_lots l ON l.id = o.lot_id
   LEFT JOIN users bu ON bu.id = o.buyer_id
   LEFT JOIN users su ON su.id = o.seller_id
   WHERE o.buyer_id = ? OR o.seller_id = ?
   ORDER BY o.id DESC LIMIT 100'
);
$st->execute([$uid, $uid]);
$orders = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Сделки';
$activeNav = 'market';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/orders.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
