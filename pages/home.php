<?php
declare(strict_types=1);

/** @var PDO|null $pdo */

$pageTitle = 'NULLMARKET // Игровая платформа';
$activeNav = 'home';
$pageScripts = ['/assets/js/home.js'];

$statUsers = 0;
$statSuccessPct = 0;

if (isset($pdo) && $pdo instanceof PDO) {
 try {
 $statUsers = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
 } catch (Throwable $e) {
 $statUsers = 0;
 }

 try {
 $totalOrders = (int)$pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
 $okOrders = (int)$pdo->query(
 "SELECT COUNT(*) FROM orders WHERE status IN ('completed','confirmed','done')"
 )->fetchColumn();
 $statSuccessPct = $totalOrders > 0
 ? (int)round(($okOrders / $totalOrders) * 100)
 : 0;
 if ($statSuccessPct > 100) {
 $statSuccessPct = 100;
 }
 } catch (Throwable $e) {
 $statSuccessPct = 0;
 }
}

if (!function_exists('nm_home_stat_fmt')) {
 function nm_home_stat_fmt(int $n): string
 {
 if ($n < 0) {
 $n = 0;
 }
 if ($n >= 1000000) {
 $v = $n / 1000000;
 return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . 'M+';
 }
 if ($n >= 1000) {
 $v = $n / 1000;
 return rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . 'K';
 }
 return (string)$n;
 }
}

$statUsersLabel = nm_home_stat_fmt($statUsers);
$statSuccessLabel = $statSuccessPct . '%';

require dirname(__DIR__) . '/includes/header.php';
require dirname(__DIR__) . '/templates/home.php';
require dirname(__DIR__) . '/includes/footer.php';
