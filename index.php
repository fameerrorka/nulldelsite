<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';

nm_session_start();

$routes = require __DIR__ . '/router.php';

$uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$uri = '/' . trim($uri, '/');
if ($uri === '//' || $uri === '') {
    $uri = '/';
}

$matched   = null;
$routeVars = [];

foreach ($routes as $route) {
    $allowed = is_array($route['method'])
        ? array_map('strtoupper', $route['method'])
        : [strtoupper((string)$route['method'])];

    if (!in_array($method, $allowed, true)) {
        continue;
    }
    if (preg_match($route['pattern'], $uri, $m)) {
        $matched = $route;
        foreach ($m as $k => $v) {
            if (!is_int($k)) {
                $routeVars[$k] = $v;
            }
        }
        break;
    }
}

if (!$matched) {
    http_response_code(404);
    require __DIR__ . '/pages/404.php';
    exit;
}

$GLOBALS['route_params'] = $routeVars;
$GLOBALS['routeVars'] = $routeVars;
require __DIR__ . '/' . $matched['handler'];
