<?php
declare(strict_types=1);

$config = require __DIR__ . '/config.php';
date_default_timezone_set($config['app']['timezone'] ?? 'Europe/Moscow');

if (!empty($config['app']['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

function nm_connect_mysql(array $c): PDO
{
    $user    = (string)($c['username'] ?? 'root');
    $pass    = (string)($c['password'] ?? '');
    $port    = (int)($c['port'] ?? 3306);
    $dbName  = (string)($c['database'] ?? 'nullmarket_db');
    $charset = (string)($c['charset'] ?? 'utf8mb4');
    $hosts   = [];
    $h0      = (string)($c['host'] ?? '127.0.0.1');
    foreach ([$h0, '127.0.0.1', 'localhost'] as $h) {
        if ($h !== '' && !in_array($h, $hosts, true)) {
            $hosts[] = $h;
        }
    }
    $last = null;
    foreach ($hosts as $host) {
        try {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbName, $charset);
            return new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 5,
            ]);
        } catch (Throwable $e) {
            $last = $e;
        }
    }
    throw $last instanceof Throwable ? $last : new RuntimeException('DB connection failed');
}

try {
    $pdo = nm_connect_mysql($config['db'] ?? []);
} catch (Throwable $e) {
    if (!empty($config['app']['debug'])) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo "DB error: " . $e->getMessage();
        exit;
    }
    http_response_code(503);
    echo 'Сервис временно недоступен';
    exit;
}
