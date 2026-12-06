<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/premium'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$plans = nm_premium_plans();
$current = nm_user_premium($pdo, (int)$user['id']);
$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } else {
    $plan = (string)($_POST['plan'] ?? '');
    if (!isset($plans[$plan])) {
      $error = 'Неизвестный план.';
    } else {
      $p = $plans[$plan];
      $price = (float)$p['price'];
      if (!nm_wallet_debit($pdo, (int)$user['id'], $price, 'premium_buy', 'subscription', null, $plan)) {
        $error = 'Недостаточно средств на балансе.';
      } else {
        $starts = date('Y-m-d H:i:s');
        $ends = date('Y-m-d H:i:s', time() + ((int)$p['days'] * 86400));
        // deactivate older same or lower? keep simple: insert active
        $pdo->prepare(
          'INSERT INTO nm_subscriptions (user_id, plan, starts_at, ends_at, is_active, created_at)
           VALUES (?,?,?,?,1,NOW())'
        )->execute([(int)$user['id'], $plan, $starts, $ends]);
        try {
          $pdo->prepare('UPDATE users SET premium_plan = ?, premium_until = ? WHERE id = ?')
            ->execute([$plan, $ends, (int)$user['id']]);
        } catch (Throwable $e) {}
        $success = 'Подписка ' . $p['name'] . ' активирована на ' . (int)$p['days'] . ' дней.';
        $current = nm_user_premium($pdo, (int)$user['id']);
        $user = current_user($pdo);
      }
    }
  }
}

$pageTitle = 'Premium';
$activeNav = 'premium';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/premium/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
