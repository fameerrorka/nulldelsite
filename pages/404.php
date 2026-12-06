<?php
declare(strict_types=1);
/** @var PDO|null $pdo */

$pageTitle = '404 - страница не найдена';
$activeNav = '';
$user = current_user($pdo ?? null);
$theme = resolve_theme($user);

require dirname(__DIR__) . '/includes/header.php';
require dirname(__DIR__) . '/templates/404.php';
require dirname(__DIR__) . '/includes/footer.php';
