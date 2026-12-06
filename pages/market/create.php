<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/market/create'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$cats = nm_lot_categories();
$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } else {
    $title = trim((string)($_POST['title'] ?? ''));
    $desc = trim((string)($_POST['description'] ?? ''));
    $category = (string)($_POST['category'] ?? 'other');
    $price = (float)str_replace(',', '.', (string)($_POST['price'] ?? '0'));
    $stock = max(1, (int)($_POST['stock'] ?? 1));
    $delivery = (string)($_POST['delivery_type'] ?? 'manual');
    if ($title === '' || mb_strlen($title) > 190) $error = 'Укажите название лота.';
    elseif (!isset($cats[$category])) $error = 'Некорректная категория.';
    elseif ($price < 1) $error = 'Минимальная цена 1 ₽.';
    else {
      $pdo->prepare(
        'INSERT INTO nm_lots (seller_id, title, description, category, price, stock, status, delivery_type, created_at)
         VALUES (?,?,?,?,?,?,\'active\',?,NOW())'
      )->execute([(int)$user['id'], $title, $desc, $category, $price, $stock, $delivery]);
      $id = (int)$pdo->lastInsertId();
      header('Location: /market/lot/' . $id . '?ok=1');
      exit;
    }
  }
}

$pageTitle = 'Создать лот';
$activeNav = 'market';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/form.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
