<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/support.php';
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__, 2) . '/includes/legacy_bootstrap.php';

if (!is_logged_in()) {
 header('Location: /auth/login?redirect=' . rawurlencode('/root/admin'));
 exit;
}

$user = current_user($pdo);
nm_require_admin_level(1, $user);

$section = (string)($_GET['section'] ?? ($GLOBALS['routeVars']['section'] ?? ($GLOBALS['route_params']['section'] ?? 'overview')));
$section = preg_replace('/[^a-z0-9_\-]/', '', strtolower($section)) ?: 'overview';
$staffId = (int)($_GET['staff'] ?? 0);

$allowed = ['overview','online','users','user','staff','staff_profile','hierarchy','tickets','ticket','orders','lots','premium','finance','roles','maintenance','settings'];
if (!in_array($section, $allowed, true)) {
 $section = 'overview';
}

// ---------- data loaders ----------
function adm_fetch_users(PDO $pdo, string $q = '', int $limit = 80): array
{
 try {
 if ($q !== '') {
 $st = $pdo->prepare(
 'SELECT id, public_id, username, email, role, admin_level, admin_role, created_at, is_banned
 FROM users
 WHERE username LIKE ? OR email LIKE ? OR public_id LIKE ?
 ORDER BY id DESC LIMIT ' . (int)$limit
 );
 $like = '%' . $q . '%';
 $st->execute([$like, $like, $like]);
 return $st->fetchAll() ?: [];
 }
 return $pdo->query(
 'SELECT id, public_id, username, email, role, admin_level, admin_role, created_at, is_banned
 FROM users ORDER BY id DESC LIMIT ' . (int)$limit
 )->fetchAll() ?: [];
 } catch (Throwable $e) {
 return [];
 }
}

function adm_fetch_staff(PDO $pdo): array
{
 try {
 return $pdo->query(
 'SELECT id, public_id, username, email, admin_level, admin_role, staff_since, created_at, role
 FROM users WHERE COALESCE(admin_level,0) > 0
 ORDER BY admin_level DESC, username ASC LIMIT 300'
 )->fetchAll() ?: [];
 } catch (Throwable $e) {
 return [];
 }
}

function adm_fetch_tickets(PDO $pdo, int $limit = 60): array
{
 try {
 return $pdo->query(
 "SELECT id, user_id, subject, status, priority, department, created_at, updated_at
 FROM tickets ORDER BY id DESC LIMIT " . (int)$limit
 )->fetchAll() ?: [];
 } catch (Throwable $e) {
 return [];
 }
}

function adm_online_by_day(PDO $pdo, int $days = 14): array
{
 $out = [];
 $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
 // try staff activity / login logs tables if exist
 $queries = [
 "SELECT DATE(created_at) d, COUNT(DISTINCT user_id) c FROM nm_logs
 WHERE created_at >= ? AND (action LIKE '%login%' OR action LIKE '%auth%')
 GROUP BY d",
 "SELECT DATE(last_seen_at) d, COUNT(DISTINCT user_id) c FROM user_login_devices
 WHERE last_seen_at >= ? GROUP BY d",
 "SELECT DATE(created_at) d, COUNT(*) c FROM tickets WHERE created_at >= ? GROUP BY d",
 ];
 foreach ($queries as $sql) {
 try {
 $st = $pdo->prepare($sql);
 $st->execute([$from . ' 00:00:00']);
 $rows = $st->fetchAll() ?: [];
 if ($rows) {
 foreach ($rows as $r) {
 $out[(string)$r['d']] = (int)$r['c'];
 }
 break;
 }
 } catch (Throwable $e) {
 continue;
 }
 }
 // fill empty days
 $filled = [];
 for ($i = $days - 1; $i >= 0; $i--) {
 $d = date('Y-m-d', strtotime("-{$i} days"));
 $filled[$d] = $out[$d] ?? 0;
 }
 return $filled;
}

$q = trim((string)($_GET['q'] ?? ''));
$data = [
 'users' => [],
 'staff' => [],
 'tickets' => [],
 'online' => [],
 'staff_one' => null,
 'byLevel' => nm_roles_by_level(),
];

if (in_array($section, ['overview', 'users', 'user'], true)) {
 $data['users'] = adm_fetch_users($pdo, $q);
}
if (in_array($section, ['overview', 'staff', 'staff_profile', 'hierarchy', 'roles'], true)) {
 $data['staff'] = adm_fetch_staff($pdo);
}
if (in_array($section, ['overview', 'tickets', 'ticket'], true)) {
 $data['tickets'] = adm_fetch_tickets($pdo);
}
if ($section === 'online' || $section === 'overview') {
 $data['online'] = adm_online_by_day($pdo, 14);
}
if (($section === 'staff_profile' || $section === 'staff') && $staffId > 0) {
 try {
 $st = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
 $st->execute([$staffId]);
 $data['staff_one'] = $st->fetch() ?: null;
 } catch (Throwable $e) {
 $data['staff_one'] = null;
 }
}

// roles assign
$error = '';
$success = '';
if ($section === 'roles' && $_SERVER['REQUEST_METHOD'] === 'POST' && nm_user_admin_level($user) >= 7) {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела.';
 } else {
 $targetPid = preg_replace('/\D+/', '', (string)($_POST['public_id'] ?? '')) ?? '';
 $roleKey = (string)($_POST['role_key'] ?? '');
 $info = nm_role_info($roleKey);
 $target = $targetPid !== '' ? find_user_by_public_id($pdo, $targetPid) : null;
 $myLevel = nm_user_admin_level($user);
 if (!$target || !$info) {
 $error = 'Пользователь или роль не найдены.';
 } elseif ((int)$info['level'] >= $myLevel && $myLevel < 11) {
 $error = 'Нельзя выдать роль своего или более высокого уровня.';
 } else {
 try {
 $pdo->prepare(
 'UPDATE users SET admin_level = ?, admin_role = ?, role = ?, staff_since = COALESCE(staff_since, NOW()) WHERE id = ?'
 )->execute([(int)$info['level'], $roleKey, $roleKey, (int)$target['id']]);
 $success = 'Роль выдана: ' . $info['title'];
 $data['staff'] = adm_fetch_staff($pdo);
 } catch (Throwable $e) {
 $error = 'Ошибка сохранения роли.';
 }
 }
 }
}


// user update (admin 4+)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'user_update') {
  if (!csrf_verify($_POST['csrf'] ?? null)) {
    $error = 'Сессия устарела.';
  } elseif ($adminLevel < 4) {
    $error = 'Недостаточно прав (нужен 4+ lvl).';
  } else {
    $uid = (int)($_POST['user_id'] ?? 0);
    $username = trim((string)($_POST['username'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $balance = (float)str_replace(',', '.', (string)($_POST['balance'] ?? '0'));
    $prem = trim((string)($_POST['premium_plan'] ?? ''));
    $premUntil = trim((string)($_POST['premium_until'] ?? ''));
    if ($uid <= 0 || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $error = 'Проверьте ник и email.';
    } else {
      try {
        $pdo->prepare('UPDATE users SET username = ?, email = ?, balance = ? WHERE id = ?')
          ->execute([$username, $email, $balance, $uid]);
        if ($prem === '') {
          try { $pdo->prepare('UPDATE users SET premium_plan = NULL, premium_until = NULL WHERE id = ?')->execute([$uid]); } catch (Throwable $e) {}
        } else {
          $until = $premUntil !== '' ? date('Y-m-d H:i:s', strtotime($premUntil) ?: time()) : date('Y-m-d H:i:s', time()+30*86400);
          try { $pdo->prepare('UPDATE users SET premium_plan = ?, premium_until = ? WHERE id = ?')->execute([$prem, $until, $uid]); } catch (Throwable $e) {}
          try {
            $pdo->prepare('INSERT INTO nm_subscriptions (user_id, plan, starts_at, ends_at, is_active, created_at) VALUES (?,?,NOW(),?,1,NOW())')
              ->execute([$uid, $prem, $until]);
          } catch (Throwable $e) {}
        }
        $success = 'Пользователь сохранён.';
      } catch (Throwable $e) {
        $error = 'Ошибка сохранения пользователя.';
      }
    }
  }
}


try {
  nm_support_ensure_tables($pdo);
} catch (Throwable $e) {}
try {
  if (!isset($data) || !is_array($data)) $data = [];
  $data['tickets'] = $pdo->query('SELECT id, public_id, subject, status, priority, created_at FROM nm_tickets ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  if (!isset($data['tickets'])) $data['tickets'] = [];
}

$pageTitle = 'Админ-панель - NULLMARKET';
$activeNav = '';
$theme = resolve_theme($user);
$adminSection = $section;

require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/admin/shell.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
