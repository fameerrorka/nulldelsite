<?php
declare(strict_types=1);

nm_session_start();
$user = current_user($pdo ?? null);
$pageTitle = 'О компании - NULLMARKET';
$activeNav = 'company';
require dirname(__DIR__) . '/includes/header.php';
require dirname(__DIR__) . '/templates/company.php';
require dirname(__DIR__) . '/includes/footer.php';
