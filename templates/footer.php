<?php
declare(strict_types=1);
/** @var string $appVersion */
/** @var array $pageScripts */
?>
<footer class="site-footer" class="nm-footer" role="contentinfo">
 <div class="nm-footer__inner">
 <div class="nm-footer__brand">
 <div class="nm-header__logo">
 <span class="nm-header__logo-null">NULL</span><span class="nm-header__logo-market">MARKET</span>
 </div>
 <p class="nm-footer__text">Игровая платформа и биржа цифровых товаров. Сделки между людьми - с правилами и поддержкой.</p>
 </div>
 <div class="nm-footer__col">
 <div class="nm-footer__title">Площадка</div>
 <a href="/">Главная</a>
 <a href="/market">Биржа</a>
 <a href="/support">Поддержка</a>
 </div>
 <div class="nm-footer__col">
 <div class="nm-footer__title">Аккаунт</div>
 <a href="/auth/login">Войти</a>
 <a href="/auth/register">Регистрация</a>
 </div>
 <div class="nm-footer__col">
 <div class="nm-footer__title">Документы</div>
 <a href="/legal/terms">Условия</a>
 <a href="/legal/privacy">Конфиденциальность</a>
 <a href="/legal/rules">Правила</a>
 </div>
 </div>
 <div class="nm-footer__bottom">
 <span>© <?= date('Y') ?> NULLMARKET</span>
 <span>v<?= e($appVersion) ?></span>
 </div>
</footer>

<script src="/assets/js/theme.js" defer></script>
<script src="/assets/js/header.js" defer></script>
<script src="/assets/js/auth.js" defer></script>
<?php foreach ($pageScripts as $src): ?>
<script src="<?= e($src) ?>" defer></script>
<?php endforeach; ?>
    <script src="/assets/js/nm-ui.js" defer></script>
</body>
</html>
