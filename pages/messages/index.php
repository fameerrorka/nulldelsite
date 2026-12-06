<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_session_start();
if (!is_logged_in()) { header('Location: /auth/login?redirect=/messages'); exit; }
$user = current_user($pdo);
nm_v2_ensure_tables($pdo);
$uid = (int)$user['id'];
$activeId = isset($_GET['c']) ? (int)$_GET['c'] : 0;
$error = ''; $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } else {
    $cid = (int)($_POST['conversation_id'] ?? 0);
    $body = trim((string)($_POST['body'] ?? ''));
    if ($cid <= 0 || $body === '') {
      $error = 'Введите сообщение.';
    } else {
      // verify participant
      $st = $pdo->prepare('SELECT * FROM nm_conversations WHERE id = ? AND (user_a = ? OR user_b = ?) LIMIT 1');
      $st->execute([$cid, $uid, $uid]);
      $conv = $st->fetch(PDO::FETCH_ASSOC);
      if (!$conv) {
        $error = 'Диалог не найден.';
      } else {
        nm_msg_send($pdo, $cid, $uid, $body);
        header('Location: /messages?c=' . $cid);
        exit;
      }
    }
  }
}

$convs = [];
try {
  $st = $pdo->prepare(
    'SELECT c.*,
      CASE WHEN c.user_a = ? THEN c.user_b ELSE c.user_a END AS peer_id,
      u.username AS peer_name, u.public_id AS peer_public
     FROM nm_conversations c
     LEFT JOIN users u ON u.id = CASE WHEN c.user_a = ? THEN c.user_b ELSE c.user_a END
     WHERE c.user_a = ? OR c.user_b = ?
     ORDER BY COALESCE(c.last_message_at, c.created_at) DESC
     LIMIT 100'
  );
  $st->execute([$uid, $uid, $uid, $uid]);
  $convs = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {}

$messages = [];
$activeConv = null;
if ($activeId > 0) {
  foreach ($convs as $c) {
    if ((int)$c['id'] === $activeId) { $activeConv = $c; break; }
  }
  if ($activeConv) {
    $st = $pdo->prepare('SELECT * FROM nm_messages WHERE conversation_id = ? ORDER BY id ASC LIMIT 200');
    $st->execute([$activeId]);
    $messages = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    try {
      $pdo->prepare('UPDATE nm_messages SET is_read = 1 WHERE conversation_id = ? AND sender_id <> ?')->execute([$activeId, $uid]);
    } catch (Throwable $e) {}
  }
}

$pageTitle = 'Сообщения';
$activeNav = 'messages';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/messages/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
