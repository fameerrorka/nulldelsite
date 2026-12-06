<?php
declare(strict_types=1);
http_response_code(403);
$pageTitle = '403 - Доступ запрещён';
$activeNav = '';
$user = function_exists('current_user') ? current_user($pdo ?? null) : null;
if (!defined('NM_HEADER_SENT')) {
    require dirname(__DIR__) . '/includes/header.php';
}
require dirname(__DIR__) . '/templates/403.php';
require dirname(__DIR__) . '/includes/footer.php';
exit;
