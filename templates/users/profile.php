<?php
if (!function_exists('nm_user_premium') && is_file(dirname(__DIR__, 2) . '/includes/marketplace.php')) {
  require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
}
?>
<?php
/** @var array $profile */
/** @var bool $isOwner */
/** @var array|null $rank */
/** @var array|null $roleInfo */
/** @var string $letter */
/** @var string $pid */
/** @var string $created */
/** @var bool $banned */
/** @var array $products */
/** @var array $reviews */
?>
<main id="main-content" class="fp-profile">
 <div class="fp-profile__shell">
 <section class="fp-profile__banner-card">
 <div class="fp-profile__banner" aria-hidden="true"></div>
 <div class="fp-profile__identity">
 <div class="fp-profile__avatar-wrap">
 <div class="fp-profile__avatar"><?= e($letter) ?></div>
 <span class="fp-profile__status <?= $banned ? 'is-offline' : 'is-online' ?>"></span>
 </div>
 <div class="fp-profile__who">
 <div class="fp-profile__name-line">
 <h1 class="fp-profile__nick"><?= e((string)$profile['username']) ?></h1>
 <span class="fp-profile__tag">#<?= e($pid) ?></span>
 </div>
 <div class="fp-profile__badges">
 <?php if ($banned): ?>
 <span class="fp-badge fp-badge--ban">Заблокирован</span>
 <?php elseif ($rank): ?>
 <?= nm_render_rank_badge($rank) ?>
 <?php if (!empty($roleInfo['title'])): ?>
 <span class="fp-badge fp-badge--role"><?= e($roleInfo['title']) ?></span>
 <?php endif; ?>
 <?php else: ?>
 <span class="fp-badge fp-badge--role">Пользователь</span>
 <?php endif; ?>
 <span class="fp-badge fp-badge--muted">с <?= e($created) ?></span>
 <?php if ($isOwner): ?>
 <span class="fp-badge fp-badge--you">Это вы</span>
 <?php endif; ?>
 </div>
 </div>
 <?php if ($isOwner): ?>
 <div class="fp-profile__actions">
 <a class="fp-btn fp-btn--primary" href="/settings">Настройки</a>
 <?php if (nm_user_admin_level($profile) >= 1): ?>
 <a class="fp-btn fp-btn--ghost" href="/admin">Админ-панель</a>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 </div>
 </section>

 <div class="fp-profile__layout">
 <aside class="fp-side">
 <div class="fp-card">
 <div class="fp-card__head">О пользователе</div>
 <ul class="fp-info">
 <li><span class="fp-info__k">ID</span><span class="fp-info__v">#<?= e($pid) ?></span></li>
 <li><span class="fp-info__k">Роль</span><span class="fp-info__v"><?= e($roleInfo['title'] ?? 'Пользователь') ?></span></li>
 <?php if ($rank): ?>
 <li><span class="fp-info__k">Группа</span><span class="fp-info__v"><?= e($rank['label']) ?></span></li>
 <?php endif; ?>
 <li><span class="fp-info__k">На сайте с</span><span class="fp-info__v"><?= e($created) ?></span></li>
 <li><span class="fp-info__k">Статус</span><span class="fp-info__v"><?= $banned ? 'Заблокирован' : 'Активен' ?></span></li>
 </ul>
 </div>
 </aside>
 <div class="fp-main">
 <section class="fp-card">
 <div class="fp-card__head">Товары</div>
 <?php if (!$products): ?>
 <p class="fp-muted">Пока нет активных товаров.</p>
 <?php else: ?>
 <div class="fp-products">
 <?php foreach ($products as $p): ?>
 <article class="fp-product">
 <div class="fp-product__title"><?= e((string)($p['title'] ?? 'Товар')) ?></div>
 <div class="fp-product__meta">
 <span><?= e(number_format((float)($p['price'] ?? 0), 0, '.', ' ')) ?> ₽</span>
 </div>
 </article>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 </section>
 <section class="fp-card">
 <div class="fp-card__head">Отзывы</div>
 <p class="fp-muted">Отзывов пока нет.</p>
 </section>
 </div>
 </div>
 </div>
</main>
