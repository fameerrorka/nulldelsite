<?php
declare(strict_types=1);

/**
 * NULLMARKET route table
 * Each route: name, method (string|array), pattern (regex), handler (relative path)
 */
return [
    [
        'name'    => 'home',
        'method'  => 'GET',
        'pattern' => '#^/$#',
        'handler' => 'pages/home.php',
    ],
    [
        'name'    => 'auth_login',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/auth/login/?$#',
        'handler' => 'pages/auth/login.php',
    ],
    [
        'name'    => 'auth_register',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/auth/register/?$#',
        'handler' => 'pages/auth/register.php',
    ],
    [
        'name'    => 'auth_logout',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/auth/logout/?$#',
        'handler' => 'pages/auth/logout.php',
    ],
    [
        'name'    => 'auth_forgot',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/auth/forgot/?$#',
        'handler' => 'pages/auth/forgot.php',
    ],
    [
        'name'    => 'auth_reset',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/auth/reset/?$#',
        'handler' => 'pages/auth/reset.php',
    ],
    [
        'name'    => 'auth_verify',
        'method'  => 'GET',
        'pattern' => '#^/auth/verify/?$#',
        'handler' => 'pages/auth/verify.php',
    ],
    [
        'name'    => 'auth_verify_sent',
        'method'  => 'GET',
        'pattern' => '#^/auth/verify-sent/?$#',
        'handler' => 'pages/auth/verify-sent.php',
    ],
    [
        'name'    => 'api_theme',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/api/theme/?$#',
        'handler' => 'pages/api/theme.php',
    ],
    [
        'name'    => 'user_profile',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/users/(?P<id>[0-9A-Za-z]{1,16})/?$#',
        'handler' => 'pages/users/profile.php',
    ],
    [
        'name'    => 'settings',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/settings/?$#',
        'handler' => 'pages/settings/index.php',
    ],
    [
        'name'    => 'company',
        'method'  => 'GET',
        'pattern' => '#^/company/?$#',
        'handler' => 'pages/company.php',
    ],
    [
        'name'    => 'careers',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/careers/?$#',
        'handler' => 'pages/careers.php',
    ],
    [
        'name'    => 'careers_job',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/careers/jobs/(?P<slug>[\w\-]+)/?$#',
        'handler' => 'pages/careers_job.php',
    ],
    [
        'name'    => 'market_index',
        'method'  => 'GET',
        'pattern' => '#^/market/?$#',
        'handler' => 'pages/market/index.php',
    ],
    [
        'name'    => 'market_create',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/market/create/?$#',
        'handler' => 'pages/market/create.php',
    ],
    [
        'name'    => 'market_my',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/market/my/?$#',
        'handler' => 'pages/market/my.php',
    ],
    [
        'name'    => 'market_orders',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/market/orders/?$#',
        'handler' => 'pages/market/orders.php',
    ],
    [
        'name'    => 'market_lot',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/market/lot/(?P<id>\d+)/?$#',
        'handler' => 'pages/market/lot.php',
    ],
    [
        'name'    => 'market_edit',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/market/edit/(?P<id>\d+)/?$#',
        'handler' => 'pages/market/edit.php',
    ],
    [
        'name'    => 'wallet',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/wallet/?$#',
        'handler' => 'pages/wallet/index.php',
    ],
    [
        'name'    => 'premium',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/premium/?$#',
        'handler' => 'pages/premium/index.php',
    ],
    [
        'name'    => 'messages',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/messages/?$#',
        'handler' => 'pages/messages/index.php',
    ],
    [
        'name'    => 'me_tickets',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/me/tickets/?$#',
        'handler' => 'pages/support/index.php',
    ],
    [
        'name'    => 'me_ticket_view',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/me/tickets/(?P<id>[0-9A-Za-z]+)/?$#',
        'handler' => 'pages/support/ticket.php',
    ],
    [
        'name'    => 'promo_index',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/promo/?$#',
        'handler' => 'pages/promo/index.php',
    ],
    [
        'name'    => 'promo_panel',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/promo/panel/?$#',
        'handler' => 'pages/promo/panel.php',
    ],
    [
        'name'    => 'admin_redirect',
        'method'  => 'GET',
        'pattern' => '#^/admin/?$#',
        'handler' => 'pages/admin/redirect.php',
    ],
    [
        'name'    => 'root_admin',
        'method'  => ['GET', 'POST'],
        'pattern' => '#^/root/admin(?:/(?P<section>[\w\-]+))?(?:/(?P<sub>[\w\-]+))?(?:/(?P<id>[\w\-]+))?/?$#',
        'handler' => 'pages/admin/index.php',
    ],
];
