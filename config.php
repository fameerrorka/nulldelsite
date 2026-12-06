<?php
declare(strict_types=1);

return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'nullmarket_db',
        'username' => 'root',
        'password' => 'add159kjo',
        'charset'  => 'utf8mb4',
    ],
    'app' => [
        'name'     => 'NULLMARKET',
        'tagline'  => 'B2P-биржа цифровых товаров',
        'version'  => '2.0.3',
        'debug'    => true,
        'base_url' => '',
        'timezone' => 'Europe/Moscow',
    ],
    'session' => [
        'name'     => 'nullmarket_sid',
        'lifetime' => 86400 * 30,
    ],

    
    'mail' => [
        // Gmail: smtp.gmail.com + пароль приложения (не обычный пароль Google)
        'host'       => getenv('NM_SMTP_HOST') ?: 'smtp.gmail.com',
        'port'       => (int)(getenv('NM_SMTP_PORT') ?: 587),
        'encryption' => getenv('NM_SMTP_ENCRYPTION') ?: 'tls',
        'username'   => getenv('NM_SMTP_USER') ?: '',       // ваш@gmail.com
        'password'   => getenv('NM_SMTP_PASS') ?: '',       // App Password 16 символов
        'from_email' => getenv('NM_MAIL_FROM') ?: (getenv('NM_SMTP_USER') ?: 'noreply@nullmarket.pro'),
        'from_name'  => getenv('NM_MAIL_FROM_NAME') ?: 'NULLMARKET',
    ],
];
