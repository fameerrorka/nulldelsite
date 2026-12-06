<main id="main-content" class="mk">
  <div class="mk-wrap mk-wrap--narrow">
    <a class="mk-back" href="/market">← К бирже</a>
    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>
    <article class="mk-lot pr-card">
      <div class="mk-lot__top">
        <span class="mk-chip"><?= e($cats[$lot['category']] ?? $lot['category']) ?></span>
        <div class="mk-price mk-price--lg"><?= e(number_format((float)$lot['price'], 0, '.', ' ')) ?> ₽</div>
      </div>
      <h1><?= e($lot['title']) ?></h1>
      <div class="mk-lot__seller">
        Продавец:
        <a href="/users/<?= e((string)$lot['public_id']) ?>/"><?= e($lot['username'] ?? 'user') ?></a>
        <?= nm_premium_badge_html($premSeller ?? null) ?>
      </div>
      <div class="mk-lot__body"><?= nl2br(e((string)$lot['description'])) ?></div>
      <div class="mk-lot__meta">Остаток: <?= (int)$lot['stock'] ?> · Статус: <?= e($lot['status']) ?></div>

      <?php if ($user && (int)$user['id'] !== (int)$lot['seller_id'] && $lot['status']==='active' && (int)$lot['stock']>0): ?>
        <form method="post" class="mk-buy" onsubmit="return confirm('Оплатить и зарезервировать средства в эскроу?');">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="action" value="buy" />
          <label class="pr-field"><span>Комментарий продавцу</span>
            <input name="buyer_note" maxlength="500" placeholder="Необязательно" />
          </label>
          <button class="cr-btn cr-btn--primary" type="submit">Купить · эскроу</button>
          <p class="pr-hint">Сумма спишется с баланса и будет удерживаться до подтверждения получения.</p>
        </form>
      <?php elseif (!$user): ?>
        <a class="cr-btn cr-btn--primary" href="/auth/login?redirect=/market/lot/<?= (int)$lot['id'] ?>">Войти чтобы купить</a>
      <?php endif; ?>
    </article>
  </div>
</main>
