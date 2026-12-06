<main id="main-content" class="mk">
  <div class="mk-wrap">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Escrow</div>
        <h1>Сделки</h1>
        <p>Оплата удерживается до подтверждения покупателем.</p>
      </div>
      <a class="cr-btn cr-btn--ghost" href="/market">Биржа</a>
    </header>
    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>
    <div class="pr-card">
      <div class="pr-table-wrap">
        <table class="pr-table">
          <thead><tr><th>ID</th><th>Лот</th><th>Стороны</th><th>Сумма</th><th>Статус</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($orders as $o): $isBuyer = (int)$o['buyer_id'] === (int)$user['id']; ?>
            <tr>
              <td>#<?= (int)$o['id'] ?></td>
              <td><?= e($o['lot_title'] ?? '—') ?></td>
              <td class="pr-sub">Покуп: <?= e($o['buyer_name'] ?? '') ?><br>Прод: <?= e($o['seller_name'] ?? '') ?></td>
              <td><?= e(number_format((float)$o['amount'], 0, '.', ' ')) ?> ₽</td>
              <td><?= e($o['status']) ?></td>
              <td class="pr-actions">
                <?php if (!$isBuyer && $o['status']==='paid'): ?>
                  <form method="post" style="display:inline">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>" />
                    <input type="hidden" name="action" value="deliver" />
                    <button class="pr-mini" type="submit">Выдано</button>
                  </form>
                <?php endif; ?>
                <?php if ($isBuyer && in_array($o['status'], ['paid','delivered'], true)): ?>
                  <form method="post" style="display:inline" onsubmit="return confirm('Подтвердить получение?');">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>" />
                    <button class="pr-mini" name="action" value="confirm">Подтвердить</button>
                  </form>
                <?php endif; ?>
                <?php if (in_array($o['status'], ['pending','paid'], true)): ?>
                  <form method="post" style="display:inline" onsubmit="return confirm('Отменить и вернуть средства?');">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>" />
                    <button class="pr-mini pr-mini--danger" name="action" value="cancel">Отмена</button>
                  </form>
                <?php endif; ?>
                <a class="pr-mini" href="/messages?order=<?= (int)$o['id'] ?>">Чат</a>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$orders): ?><tr><td colspan="6" class="pr-empty">Сделок нет</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>
