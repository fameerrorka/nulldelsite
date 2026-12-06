<?php
declare(strict_types=1);
/** @var PDO $pdo */ /** @var array $routeVars */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_v2_ensure_tables($pdo);
$id = (int)($routeVars['id'] ?? 0);
$st = $pdo->prepare(
  'SELECT l.*, u.username, u.public_id FROM nm_lots l LEFT JOIN users u ON u.id = l.seller_id WHERE l.id = ? AND l.status != \'deleted\' LIMIT 1'
);
$st->execute([$id]);
$lot = $st->fetch(PDO::FETCH_ASSOC);
if (!$lot) { http_response_code(404); require dirname(__DIR__) . '/404.php'; exit; }

$user = current_user($pdo);
$error = ''; $success = !empty($_GET['ok']) ? 'Лот сохранён.' : '';
$cats = nm_lot_categories();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } else {
    $action = (string)($_POST['action'] ?? 'buy');
    if ($action === 'buy') {
      $note = trim((string)($_POST['buyer_note'] ?? ''));
      $res = nm_order_create($pdo, $user, $lot, $note);
      if (!empty($res['ok'])) {
        header('Location: /market/orders?ok=1');
        exit;
      }
      $error = (string)($res['message'] ?? 'Ошибка');
    }
  }
}

$premSeller = nm_user_premium($pdo, (int)$lot['seller_id']);
$pageTitle = $lot['title'];
$activeNav = 'market';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/lot.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
