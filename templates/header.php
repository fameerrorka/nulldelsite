<?php
declare(strict_types=1);
/** @var string $pageTitle */
/** @var string $activeNav */
/** @var array $navItems */
/** @var array|null $user */
/** @var array $pageScripts */
?>
<!DOCTYPE html>
<html lang="ru" data-theme="<?= e($theme ?? 'dark') ?>">
<head>
 <meta charset="UTF-8" />
 <meta name="viewport" content="width=device-width, initial-scale=1.0" />
 <title><?= e($pageTitle) ?></title>
 <meta name="description" content="NULLMARKET - игровая платформа и B2P-биржа цифровых товаров." />
 <script src="/assets/js/theme-boot.js"></script>
 <meta name="csrf-token" content="<?= e(csrf_token()) ?>" />
 <link rel="preconnect" href="https://fonts.googleapis.com" />
 <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
 <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
 <!-- без @import: каждый файл отдельно, чтобы header.css точно грузился -->
 <link rel="stylesheet" href="/assets/css/theme.css" />
 <link rel="stylesheet" href="/assets/css/base.css" />
 <link rel="stylesheet" href="/assets/css/header.css" />
 <link rel="stylesheet" href="/assets/css/footer.css" />
 <link rel="stylesheet" href="/assets/css/legacy-home.css" />
 <link rel="stylesheet" href="/assets/css/home.css" />
 <link rel="stylesheet" href="/assets/css/auth.css" />
 <link rel="stylesheet" href="/assets/css/404.css" />
 <link rel="stylesheet" href="/assets/css/profile.css" />
 <link rel="stylesheet" href="/assets/css/admin.css" />
 <link rel="stylesheet" href="/assets/css/careers.css" />
    <link rel="stylesheet" href="/assets/css/promo.css" />
    <link rel="stylesheet" href="/assets/css/market.css" />
    <link rel="stylesheet" href="/assets/css/nm-ui.css" />
 <link rel="stylesheet" href="/assets/css/ranks.css" />
    <link rel="stylesheet" href="/assets/css/premium.css" />
</head>
<body class="has-dc-header">
<a class="nm-skip" href="#main-content">К содержимому</a>

<header class="dc-header" id="nmHeader">
 <div class="dc-header__bar">
 <!-- LOGO -->
 <a href="/" class="dc-header__brand" aria-label="NULLMARKET">
 <span class="dc-header__mark" aria-hidden="true">N</span>
 <span class="dc-header__word"><b>NULL</b>MARKET</span>
 </a>

 <!-- NAV -->
 <nav class="dc-header__nav" id="nmHeaderNav" aria-label="Основное меню">
 <?php foreach ($navItems as $item): ?>
 <a
 href="<?= e($item['href']) ?>"
 class="dc-header__link<?= ($activeNav === $item['id']) ? ' is-active' : '' ?>"
 <?= $activeNav === $item['id'] ? 'aria-current="page"' : '' ?>
 ><?= e($item['label']) ?></a>
 <?php endforeach; ?>
 </nav>

 <!-- RIGHT: theme + auth -->
 <div class="dc-header__right">
 <button type="button" class="dc-header__theme" data-theme-toggle aria-label="Сменить тему" title="Тема">
 <svg class="dc-header__theme-moon" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
 <path d="M21 14.3A8.5 8.5 0 0 1 9.7 3 7.2 7.2 0 1 0 21 14.3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
 </svg>
 <svg class="dc-header__theme-sun" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
 <circle cx="12" cy="12" r="4.2" stroke="currentColor" stroke-width="1.8"/>
 <path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.05 5.05l1.55 1.55M17.4 17.4l1.55 1.55M5.05 18.95l1.55-1.55M17.4 6.6l1.55-1.55" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
 </svg>
 </button>

 <?php if ($user): ?>
 <div class="dc-header__user" data-user-menu>
 <button type="button" class="dc-header__user-btn" id="nmUserBtn" aria-expanded="false" aria-haspopup="true">
 <span class="dc-header__avatar"><?= e(mb_strtoupper(mb_substr((string)($user['username'] ?? 'U'), 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
 <span class="dc-header__uname"><?= e((string)($user['username'] ?? 'Профиль')) ?></span>
 </button>
 <div class="dc-header__menu" id="nmUserMenu" hidden>
 <a href="<?= e(user_profile_url($user)) ?>">Профиль</a>
 <?php if (nm_user_admin_level($user) >= 1): ?>
 <a href="/admin">Админ-панель</a>
 <?php endif; ?>
 <a href="/settings">Настройки</a>
 <a href="/wallet">Кошелёк</a>
 <a href="/market">Мои товары</a>
 <a href="/support">Поддержка</a>
 <div class="dc-header__menu-sep"></div>
 <a href="/auth/logout" class="is-danger">Выйти</a>
 </div>
 </div>
 <?php else: ?>
 <a href="/auth/login" class="dc-header__login">Авторизация</a>
 <?php endif; ?>

 <button type="button" class="dc-header__burger" id="nmBurger" aria-label="Меню" aria-expanded="false" aria-controls="nmHeaderNav">
 <span></span><span></span><span></span>
 </button>
 </div>
 </div>
</header>
