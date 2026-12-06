<?php
declare(strict_types=1);
/** @var PDO $pdo */

header('Content-Type: application/json; charset=utf-8');

nm_session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
 http_response_code(405);
 echo json_encode(['ok' => false, 'error' => 'method']);
 exit;
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
 $data = $_POST;
}

$theme = (string)($data['theme'] ?? '');
$token = (string)($data['csrf'] ?? '');

if (!csrf_verify($token)) {
 http_response_code(403);
 echo json_encode(['ok' => false, 'error' => 'csrf']);
 exit;
}

if (!in_array($theme, ['dark', 'light'], true)) {
 http_response_code(400);
 echo json_encode(['ok' => false, 'error' => 'theme']);
 exit;
}

$_SESSION['theme'] = $theme;
setcookie('nm_theme', $theme, [
 'expires' => time() + 86400 * 365,
 'path' => '/',
 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
 'httponly' => false,
 'samesite' => 'Lax',
]);

$user = current_user($pdo);
if ($user) {
 save_user_theme($pdo, (int)$user['id'], $theme);
}

echo json_encode(['ok' => true, 'theme' => $theme, 'stored' => $user ? 'db' : 'session']);
exit;
