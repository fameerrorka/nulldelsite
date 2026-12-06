<?php
declare(strict_types=1);
/** @var PDO|null $pdo */

nm_session_start();
require_once dirname(__DIR__) . '/includes/careers_jobs.php';

$user = current_user($pdo ?? null);
$pageTitle = 'Карьера - NULLMARKET';
$activeNav = 'careers';
$error = '';
$success = '';

$jobsByDept = nm_careers_jobs_by_dept();
$openRoles = array_values(nm_careers_jobs());

require dirname(__DIR__) . '/includes/header.php';
require dirname(__DIR__) . '/templates/careers.php';
require dirname(__DIR__) . '/includes/footer.php';
