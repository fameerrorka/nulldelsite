<?php /** @var float $balance */ /** @var array $txs */ /** @var string $error */ /** @var string $success */ ?>
<main class="mk">
  <div class="mk-wrap mk-wrap--narrow">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Finance</div>
        <h1>Кошелёк</h1>
        <p>Баланс используется для покупок на бирже. При сделке сумма уходит в эскроу до подтверждения.</p>
      </div>
    </header>

    <div class="mk-balance-card">
      <div class="mk-balance-card__label">Доступно</div>
      <div class="mk-balance-card__val"><?= e(number_format($balance, 2, '.', ' ')) ?> ₽</div>
    </div>

    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

    <section class="pr-card" style="margin-top:14px">
      <h2>Пополнить (демо)</h2>
      <p class="pr-hint">Для теста: зачисление на баланс без платёжного шлюза.</p>
      <form method="post" class="pr-form" style="margin-top:12px">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
        <input type="hidden" name="action" value="demo_topup" />
        <label class="pr-field"><span>Сумма ₽</span>
          <input type="number" name="amount" min="10" max="50000" step="1" value="1000" required />
        </label>
        <button class="cr-btn cr-btn--primary" type="submit">Пополнить</button>
      </form>
    </section>

    <section class="pr-card" style="margin-top:14px">
      <h2>История операций</h2>
      <div class="pr-table-wrap">
        <table class="pr-table">
          <thead><tr><th>Когда</th><th>Тип</th><th>Сумма</th><th>Остаток</th></tr></thead>
          <tbody>
          <?php foreach ($txs as $tx): ?>
            <tr>
              <td><?= e(date('d.m.Y H:i', strtotime((string)$tx['created_at']))) ?></td>
              <td><?= e((string)$tx['type']) ?></td>
              <td class="<?= (float)$tx['amount'] < 0 ? 'mk-neg' : 'mk-pos' ?>">
                <?= e(number_format((float)$tx['amount'], 2, '.', ' ')) ?> ₽
              </td>
              <td><?= e(number_format((float)$tx['balance_after'], 2, '.', ' ')) ?> ₽</td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$txs): ?><tr><td colspan="4" class="pr-empty">Пока пусто</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>
