<?php
/** @var array $lots */ /** @var array $cats */ /** @var string $q */ /** @var string $cat */
/** @var int $total */ /** @var int $page */ /** @var int $per */
?>
<main id="main-content" class="mk">
  <div class="mk-wrap">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Marketplace</div>
        <h1>Биржа лотов</h1>
        <p>Покупайте и продавайте с эскроу: оплата резервируется до подтверждения сделки.</p>
      </div>
      <?php if (!empty($user)): ?>
        <div class="mk-head__actions">
          <a class="cr-btn cr-btn--ghost" href="/market/my">Мои лоты</a>
          <a class="cr-btn cr-btn--primary" href="/market/create">Создать лот</a>
        </div>
      <?php else: ?>
        <a class="cr-btn cr-btn--primary" href="/auth/login?redirect=/market">Войти</a>
      <?php endif; ?>
    </header>

    <form class="mk-filters" method="get" action="/market">
      <div class="nm-select">
        <select name="cat" data-nm-select>
          <option value="">Все категории</option>
          <?php foreach ($cats as $k => $label): ?>
            <option value="<?= e($k) ?>" <?= $cat === $k ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Поиск по названию" />
      <button class="cr-btn cr-btn--primary" type="submit">Найти</button>
    </form>

    <div class="mk-grid">
      <?php foreach ($lots as $lot): ?>
        <a class="mk-card" href="/market/lot/<?= (int)$lot['id'] ?>">
          <div class="mk-card__top">
            <span class="mk-chip"><?= e($cats[$lot['category']] ?? $lot['category']) ?></span>
            <strong class="mk-price"><?= e(number_format((float)$lot['price'], 0, '.', ' ')) ?> ₽</strong>
          </div>
          <h3><?= e($lot['title']) ?></h3>
          <p><?= e(mb_strimwidth(strip_tags((string)$lot['description']), 0, 120, '…')) ?></p>
          <div class="mk-card__meta">
            <span><?= e($lot['username'] ?? 'Продавец') ?></span>
            <span>остаток <?= (int)$lot['stock'] ?></span>
          </div>
        </a>
      <?php endforeach; ?>
      <?php if (!$lots): ?>
        <div class="mk-empty">Лотов пока нет. Станьте первым продавцом.</div>
      <?php endif; ?>
    </div>

    <?php if ($total > $per): $pages = (int)ceil($total / $per); ?>
      <nav class="mk-pager">
        <?php for ($i = 1; $i <= min($pages, 12); $i++): ?>
          <a class="<?= $i === $page ? 'is-on' : '' ?>" href="?page=<?= $i ?>&q=<?= e(urlencode($q)) ?>&cat=<?= e(urlencode($cat)) ?>"><?= $i ?></a>
        <?php endfor; ?>
      </nav>
    <?php endif; ?>
  </div>
</main>
