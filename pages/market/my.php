<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/market/my'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST['csrf'] ?? null)) {
  $id = (int)($_POST['id'] ?? 0);
  $action = (string)($_POST['action'] ?? '');
  $st = $pdo->prepare('SELECT * FROM nm_lots WHERE id = ? AND seller_id = ? LIMIT 1');
  $st->execute([$id, (int)$user['id']]);
  $lot = $st->fetch(PDO::FETCH_ASSOC);
  if ($lot) {
    if ($action === 'pause') {
      $pdo->prepare('UPDATE nm_lots SET status = \'paused\', updated_at = NOW() WHERE id = ?')->execute([$id]);
    } elseif ($action === 'activate') {
      $pdo->prepare('UPDATE nm_lots SET status = \'active\', updated_at = NOW() WHERE id = ?')->execute([$id]);
    } elseif ($action === 'delete') {
      $pdo->prepare('UPDATE nm_lots SET status = \'deleted\', updated_at = NOW() WHERE id = ?')->execute([$id]);
    }
  }
  header('Location: /market/my'); exit;
}

$st = $pdo->prepare("SELECT * FROM nm_lots WHERE seller_id = ? AND status != 'deleted' ORDER BY id DESC");
$st->execute([(int)$user['id']]);
$lots = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
$cats = nm_lot_categories();

$pageTitle = 'Мои лоты';
$activeNav = 'market';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/my.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
