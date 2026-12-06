<?php
declare(strict_types=1);
/** @var PDO $pdo */ /** @var array $routeVars */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$id = (int)($routeVars['id'] ?? 0);
$st = $pdo->prepare('SELECT * FROM nm_lots WHERE id = ? AND seller_id = ? AND status != \'deleted\' LIMIT 1');
$st->execute([$id, (int)$user['id']]);
$lot = $st->fetch(PDO::FETCH_ASSOC);
if (!$lot) { http_response_code(404); require dirname(__DIR__) . '/404.php'; exit; }
$cats = nm_lot_categories();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify($_POST['csrf'] ?? null)) $error = 'Сессия устарела.';
  else {
    $title = trim((string)($_POST['title'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $category = (string)($_POST['category'] ?? 'other');
    $price = (float)($_POST['price'] ?? 0);
    $stock = max(0, (int)($_POST['stock'] ?? 0));
    $delivery = (string)($_POST['delivery_type'] ?? 'manual');
    if ($title === '' || $price < 1 || !isset($cats[$category])) $error = 'Проверьте поля.';
    else {
      $pdo->prepare(
        'UPDATE nm_lots SET title=?, description=?, category=?, price=?, stock=?, delivery_type=?, status = IF(? > 0 AND status = \'sold_out\', \'active\', status), updated_at=NOW() WHERE id=? AND seller_id=?'
      )->execute([$title, $desc, $category, $price, $stock, $delivery, $stock, $id, (int)$user['id']]);
      header('Location: /market/lot/' . $id . '?ok=1'); exit;
    }
  }
}
$pageTitle = 'Редактировать лот';
$activeNav = 'market';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/form.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
