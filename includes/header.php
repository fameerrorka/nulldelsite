<?php
declare(strict_types=1);

/** @var PDO|null $pdo */

$config = require dirname(__DIR__) . '/config.php';
$pageTitle = $pageTitle ?? ($config['app']['name'] ?? 'NULLMARKET');
$activeNav = $activeNav ?? '';
$pageScripts = $pageScripts ?? [];
$user = function_exists('current_user') ? current_user($pdo ?? null) : null;
$theme = function_exists('resolve_theme') ? resolve_theme($user) : 'dark';

$navItems = [
 ['id' => 'home', 'href' => '/', 'label' => 'Главная'],
 ['id' => 'market', 'href' => '/market', 'label' => 'Биржа'],
 ['id' => 'premium', 'href' => '/premium', 'label' => 'Premium'],
];


require dirname(__DIR__) . '/templates/header.php';
