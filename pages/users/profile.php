<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__, 2) . '/includes/legacy_bootstrap.php';

$params = $GLOBALS['route_params'] ?? [];
$publicId = preg_replace('/\D+/', '', (string)($params['id'] ?? '')) ?? '';
$profile = $publicId !== '' ? find_user_by_public_id($pdo, $publicId) : null;
if (!$profile) {
 http_response_code(404);
 require dirname(__DIR__) . '/404.php';
 exit;
}

$viewer = current_user($pdo);
$isOwner = $viewer && (int)$viewer['id'] === (int)$profile['id'];
$rank = nm_user_rank_badge($profile);
$roleInfo = nm_role_info($profile['admin_role'] ?? null);
$letter = mb_strtoupper(mb_substr((string)$profile['username'], 0, 1, 'UTF-8'), 'UTF-8');
$pid = (string)($profile['public_id'] ?? '');
$created = !empty($profile['created_at']) ? date('d.m.Y', strtotime((string)$profile['created_at'])) : ' - ';
$banned = !empty($profile['is_banned']);

$products = [];
$reviews = [];
try {
 $st = $pdo->prepare('SELECT id, title, price, status FROM nm_lots WHERE user_id = ? ORDER BY id DESC LIMIT 12');
 $st->execute([(int)$profile['id']]);
 $products = $st->fetchAll() ?: [];
} catch (Throwable $e) {
 try {
 $st = $pdo->prepare('SELECT id, title, price, status FROM lots WHERE user_id = ? ORDER BY id DESC LIMIT 12');
 $st->execute([(int)$profile['id']]);
 $products = $st->fetchAll() ?: [];
 } catch (Throwable $e2) {}
}

$pageTitle = (string)$profile['username'] . ' - профиль';
$user = $viewer;
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/users/profile.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
