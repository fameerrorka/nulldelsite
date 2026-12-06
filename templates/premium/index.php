<?php
/** @var array $plans */ /** @var ?array $current */ /** @var string $error */ /** @var string $success */ /** @var array $user */
?>
<main class="nitro" id="main-content">
  <section class="nitro-hero">
    <div class="nitro-hero__glow" aria-hidden="true"></div>
    <div class="nitro-hero__glow nitro-hero__glow--2" aria-hidden="true"></div>
    <div class="nitro-hero__inner">
      <div class="nitro-pill">NULLMARKET Premium</div>
      <h1>Разблокируй больше<br><span>с Premium</span></h1>
      <p>
        Значок у ника, сниженная комиссия, больше лотов и приоритет в поддержке.
        Подписка отдельно от роли пользователя — просто статус рядом с профилем.
      </p>
      <?php if ($current): ?>
        <div class="nitro-active">
          Активно: <strong><?= e(strtoupper((string)$current['plan'])) ?></strong>
          до <?= e(date('d.m.Y H:i', strtotime((string)$current['ends_at']))) ?>
        </div>
      <?php else: ?>
        <div class="nitro-hero__cta">
          <a class="nitro-btn nitro-btn--primary" href="#plans">Смотреть планы</a>
          <a class="nitro-btn nitro-btn--ghost" href="/wallet">Пополнить баланс</a>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="nitro-perks">
    <div class="nitro-wrap">
      <h2>Что даёт Premium</h2>
      <div class="nitro-perk-grid">
        <article class="nitro-perk">
          <div class="nitro-perk__ico">◆</div>
          <h3>Значок у ника</h3>
          <p>VIP, Ruby или Titan отображается рядом с именем — отдельно от админ-роли.</p>
        </article>
        <article class="nitro-perk">
          <div class="nitro-perk__ico">◇</div>
          <h3>Комиссия ниже</h3>
          <p>Чем выше план, тем выгоднее сделки на бирже для продавца.</p>
        </article>
        <article class="nitro-perk">
          <div class="nitro-perk__ico">▣</div>
          <h3>Больше лотов</h3>
          <p>Расширенный лимит активных объявлений — от VIP до безлимита на Titan.</p>
        </article>
        <article class="nitro-perk">
          <div class="nitro-perk__ico">★</div>
          <h3>Приоритет поддержки</h3>
          <p>Обращения обрабатываются выше в очереди, когда это критично.</p>
        </article>
      </div>
    </div>
  </section>

  <section class="nitro-plans" id="plans">
    <div class="nitro-wrap">
      <div class="nitro-plans__head">
        <h2>Выбери свой план</h2>
        <p>Оплата с баланса кошелька. Срок — 30 дней с момента покупки.</p>
      </div>

      <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
      <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

      <div class="nitro-plan-grid">
        <?php
          $order = ['vip', 'ruby', 'titan'];
          $featured = 'ruby';
          foreach ($order as $key):
            if (!isset($plans[$key])) continue;
            $p = $plans[$key];
            $isFeatured = $key === $featured;
        ?>
          <article class="nitro-plan <?= $isFeatured ? 'is-featured' : '' ?>" style="--plan: <?= e($p['color']) ?>">
            <?php if ($isFeatured): ?><div class="nitro-plan__badge">Популярный</div><?php endif; ?>
            <div class="nitro-plan__name"><?= e($p['name']) ?></div>
            <div class="nitro-plan__price">
              <span class="nitro-plan__num"><?= e(number_format((float)$p['price'], 0, '.', ' ')) ?></span>
              <span class="nitro-plan__cur">₽</span>
              <span class="nitro-plan__per">/ <?= (int)$p['days'] ?> дней</span>
            </div>
            <ul class="nitro-plan__list">
              <?php foreach ($p['perks'] as $perk): ?>
                <li><?= e($perk) ?></li>
              <?php endforeach; ?>
            </ul>
            <form method="post">
              <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
              <input type="hidden" name="plan" value="<?= e($key) ?>" />
              <button class="nitro-btn <?= $isFeatured ? 'nitro-btn--primary' : 'nitro-btn--soft' ?>" type="submit">
                Купить <?= e($p['name']) ?>
              </button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="nitro-compare">
    <div class="nitro-wrap">
      <h2>Сравнение</h2>
      <div class="nitro-table-wrap">
        <table class="nitro-table">
          <thead>
            <tr>
              <th>Возможность</th>
              <th>VIP</th>
              <th>Ruby</th>
              <th>Titan</th>
            </tr>
          </thead>
          <tbody>
            <tr><td>Значок у ника</td><td>VIP</td><td>Ruby</td><td>Titan</td></tr>
            <tr><td>Приоритет поддержки</td><td>✓</td><td>✓</td><td>✓+</td></tr>
            <tr><td>Лимит лотов</td><td>10</td><td>25</td><td>∞</td></tr>
            <tr><td>Комиссия</td><td>ниже</td><td>ещё ниже</td><td>минимальная</td></tr>
            <tr><td>Выделенный приоритет</td><td>—</td><td>—</td><td>✓</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <section class="nitro-footer-cta">
    <div class="nitro-wrap nitro-footer-cta__box">
      <h2>Готов усилить аккаунт?</h2>
      <p>Пополни баланс и активируй план. Значок появится у ника сразу после оплаты.</p>
      <div class="nitro-hero__cta">
        <a class="nitro-btn nitro-btn--primary" href="#plans">К планам</a>
        <a class="nitro-btn nitro-btn--ghost" href="/wallet">Кошелёк</a>
      </div>
    </div>
  </section>
</main>
