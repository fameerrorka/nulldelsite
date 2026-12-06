<?php
/** @var array $cats */ /** @var string $error */ /** @var ?array $lot */
$isEdit = !empty($lot);
?>
<main id="main-content" class="mk">
  <div class="mk-wrap mk-wrap--narrow">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Marketplace</div>
        <h1><?= $isEdit ? 'Редактировать лот' : 'Новый лот' ?></h1>
      </div>
      <a class="cr-btn cr-btn--ghost" href="/market/my">Назад</a>
    </header>
    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="mk-form pr-card">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
      <label class="pr-field"><span>Название</span>
        <input name="title" required maxlength="190" value="<?= e((string)($lot['title'] ?? $_POST['title'] ?? '')) ?>" />
      </label>
      <label class="pr-field"><span>Категория</span>
        <div class="nm-select">
          <select name="category" data-nm-select required>
            <?php foreach ($cats as $k => $label): ?>
              <option value="<?= e($k) ?>" <?= (($lot['category'] ?? $_POST['category'] ?? '') === $k) ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </label>
      <label class="pr-field"><span>Описание</span>
        <textarea name="description" rows="6"><?= e((string)($lot['description'] ?? $_POST['description'] ?? '')) ?></textarea>
      </label>
      <div class="pr-row">
        <label class="pr-field"><span>Цена, ₽</span>
          <input type="number" name="price" min="1" step="1" required value="<?= e((string)($lot['price'] ?? $_POST['price'] ?? '100')) ?>" />
        </label>
        <label class="pr-field"><span>Количество</span>
          <input type="number" name="stock" min="1" required value="<?= e((string)($lot['stock'] ?? $_POST['stock'] ?? '1')) ?>" />
        </label>
      </div>
      <label class="pr-field"><span>Выдача</span>
        <div class="nm-select">
          <select name="delivery_type" data-nm-select>
            <?php $dt = $lot['delivery_type'] ?? $_POST['delivery_type'] ?? 'manual'; ?>
            <option value="manual" <?= $dt==='manual'?'selected':'' ?>>Вручную после оплаты</option>
            <option value="auto_text" <?= $dt==='auto_text'?'selected':'' ?>>Автотекст (после оплаты)</option>
          </select>
        </div>
      </label>
      <button class="cr-btn cr-btn--primary" type="submit"><?= $isEdit ? 'Сохранить' : 'Опубликовать' ?></button>
    </form>
  </div>
</main>
