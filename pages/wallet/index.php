<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/wallet'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } else {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'demo_topup') {
      // demo top-up for testing (safe small amounts)
      $amount = (float)str_replace(',', '.', (string)($_POST['amount'] ?? '0'));
      if ($amount < 10 || $amount > 50000) {
        $error = 'Сумма от 10 до 50 000 ₽.';
      } elseif (nm_wallet_credit($pdo, (int)$user['id'], $amount, 'topup', 'demo', null, 'demo_topup')) {
        $success = 'Баланс пополнен на ' . number_format($amount, 0, '.', ' ') . ' ₽.';
        $user = current_user($pdo);
      } else {
        $error = 'Не удалось пополнить.';
      }
    }
  }
}

$balance = nm_wallet_balance($pdo, (int)$user['id']);
$txs = [];
try {
  $st = $pdo->prepare('SELECT * FROM nm_wallet_tx WHERE user_id = ? ORDER BY id DESC LIMIT 50');
  $st->execute([(int)$user['id']]);
  $txs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$pageTitle = 'Кошелёк';
$activeNav = 'wallet';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/wallet/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
