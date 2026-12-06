<?php
declare(strict_types=1);

/** @var array $pageScripts */
$config = $config ?? (require dirname(__DIR__) . '/config.php');
$appVersion = (string)($config['app']['version'] ?? '1.0.1');
$pageScripts = $pageScripts ?? [];

require dirname(__DIR__) . '/templates/footer.php';
