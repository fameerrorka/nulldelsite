<main id="main-content" class="mk">
  <div class="mk-wrap">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Seller</div>
        <h1>Мои лоты</h1>
      </div>
      <a class="cr-btn cr-btn--primary" href="/market/create">Создать лот</a>
    </header>
    <div class="pr-card">
      <div class="pr-table-wrap">
        <table class="pr-table">
          <thead><tr><th>Лот</th><th>Цена</th><th>Остаток</th><th>Статус</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($lots as $lot): ?>
            <tr>
              <td>
                <a href="/market/lot/<?= (int)$lot['id'] ?>"><strong><?= e($lot['title']) ?></strong></a>
                <div class="pr-sub"><?= e($cats[$lot['category']] ?? $lot['category']) ?></div>
              </td>
              <td><?= e(number_format((float)$lot['price'], 0, '.', ' ')) ?> ₽</td>
              <td><?= (int)$lot['stock'] ?></td>
              <td><?= e($lot['status']) ?></td>
              <td class="pr-actions">
                <a class="pr-mini" href="/market/edit/<?= (int)$lot['id'] ?>">Изменить</a>
                <form method="post" style="display:inline">
                  <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                  <input type="hidden" name="id" value="<?= (int)$lot['id'] ?>" />
                  <?php if ($lot['status'] === 'active'): ?>
                    <button class="pr-mini" name="action" value="pause">Пауза</button>
                  <?php else: ?>
                    <button class="pr-mini" name="action" value="activate">Вкл</button>
                  <?php endif; ?>
                  <button class="pr-mini pr-mini--danger" name="action" value="delete" onclick="return confirm('Удалить лот?')">Удалить</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$lots): ?><tr><td colspan="5" class="pr-empty">Лотов нет</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</main>
