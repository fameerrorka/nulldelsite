<?php
/** @var array $categories */
/** @var array $promos */
/** @var array $recent */
/** @var string $error */
/** @var string $success */
?>
<main id="main-content" class="pr">
    <div class="pr-wrap">
        <header class="pr-head">
            <div>
                <div class="pr-kicker">Owner panel</div>
                <h1>Промокоды</h1>
                <p>Создание, сроки, лимиты и журнал активаций. Доступ только для владельца панели.</p>
            </div>
            <a class="cr-btn cr-btn--ghost" href="/promo">Страница активации</a>
        </header>

        <?php if ($error !== ''): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
        <?php if ($success !== ''): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

        <div class="pr-grid">
            <section class="pr-card">
                <h2>Создать промокод</h2>
                <form method="post" class="pr-form" id="promoCreateForm">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                    <input type="hidden" name="action" value="create" />

                    <label class="pr-field">
                        <span>Код</span>
                        <input name="code" required maxlength="64" placeholder="WELCOME2026" style="text-transform:uppercase" />
                    </label>
                    <label class="pr-field">
                        <span>Название (внутр.)</span>
                        <input name="title" maxlength="190" placeholder="Опционально" />
                    </label>
                    <label class="pr-field">
                        <span>Категория</span>
                        <select name="category" id="promoCategory" required>
                            <option value="">Выберите</option>
                            <?php foreach ($categories as $key => $cat): ?>
                                <option value="<?= e($key) ?>"><?= e($cat['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <p class="pr-hint" id="promoCatDesc">Параметры появятся после выбора категории.</p>
                    <div id="promoParams" class="pr-params"></div>

                    <div class="pr-row">
                        <label class="pr-field">
                            <span>Макс. активаций (0 = без лимита)</span>
                            <input type="number" name="max_uses" min="0" value="100" />
                        </label>
                        <label class="pr-field pr-check">
                            <span><input type="checkbox" name="is_active" checked /> Активен</span>
                        </label>
                    </div>
                    <div class="pr-row">
                        <label class="pr-field">
                            <span>Начало</span>
                            <input type="datetime-local" name="starts_at" />
                        </label>
                        <label class="pr-field">
                            <span>Окончание</span>
                            <input type="datetime-local" name="ends_at" />
                        </label>
                    </div>
                    <button class="cr-btn cr-btn--primary" type="submit">Создать</button>
                </form>
            </section>

            <section class="pr-card">
                <h2>Последние активации</h2>
                <div class="pr-table-wrap">
                    <table class="pr-table">
                        <thead>
                        <tr><th>Когда</th><th>Код</th><th>Юзер</th><th>Категория</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td><?= e(date('d.m H:i', strtotime((string)$r['created_at']))) ?></td>
                                <td><code><?= e((string)$r['code']) ?></code></td>
                                <td><?= e((string)($r['username'] ?? ('#' . $r['user_id']))) ?></td>
                                <td><?= e((string)$r['category']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$recent): ?>
                            <tr><td colspan="4" class="pr-empty">Пока пусто</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <section class="pr-card" style="margin-top:16px">
            <h2>Все промокоды</h2>
            <div class="pr-table-wrap">
                <table class="pr-table">
                    <thead>
                    <tr>
                        <th>Код</th><th>Категория</th><th>Использовано</th><th>Срок</th><th>Статус</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($promos as $p): ?>
                        <tr>
                            <td>
                                <code><?= e((string)$p['code']) ?></code>
                                <?php if (!empty($p['title'])): ?><div class="pr-sub"><?= e((string)$p['title']) ?></div><?php endif; ?>
                            </td>
                            <td><?= e($categories[$p['category']]['label'] ?? (string)$p['category']) ?></td>
                            <td>
                                <?= (int)$p['used_count'] ?><?= (int)$p['max_uses'] > 0 ? ' / ' . (int)$p['max_uses'] : '' ?>
                            </td>
                            <td class="pr-sub">
                                <?php
                                $s = $p['starts_at'] ? date('d.m.Y H:i', strtotime((string)$p['starts_at'])) : '—';
                                $e = $p['ends_at'] ? date('d.m.Y H:i', strtotime((string)$p['ends_at'])) : '∞';
                                echo e($s . ' → ' . $e);
                                ?>
                            </td>
                            <td><?= (int)$p['is_active'] ? 'Активен' : 'Выкл' ?></td>
                            <td class="pr-actions">
                                <form method="post" style="display:inline">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="toggle" />
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                                    <button class="pr-mini" type="submit">On/Off</button>
                                </form>
                                <form method="post" style="display:inline" onsubmit="return confirm('Удалить промокод?');">
                                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>" />
                                    <button class="pr-mini pr-mini--danger" type="submit">Удалить</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$promos): ?>
                        <tr><td colspan="6" class="pr-empty">Промокодов пока нет</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
<script>
(function () {
  var cats = <?= json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var sel = document.getElementById('promoCategory');
  var box = document.getElementById('promoParams');
  var desc = document.getElementById('promoCatDesc');
  if (!sel || !box) return;
  function render() {
    var key = sel.value;
    box.innerHTML = '';
    if (!key || !cats[key]) {
      desc.textContent = 'Параметры появятся после выбора категории.';
      return;
    }
    desc.textContent = cats[key].desc || '';
    var fields = cats[key].fields || {};
    Object.keys(fields).forEach(function (fname) {
      var meta = fields[fname];
      var lab = document.createElement('label');
      lab.className = 'pr-field';
      var span = document.createElement('span');
      span.textContent = meta.label + (meta.required ? ' *' : '');
      lab.appendChild(span);
      if (meta.type === 'checkbox') {
        var row = document.createElement('span');
        row.innerHTML = '<input type="checkbox" name="param_' + fname + '" /> Да';
        lab.appendChild(row);
      } else {
        var input = document.createElement('input');
        input.name = 'param_' + fname;
        input.type = meta.type === 'number' ? 'number' : 'text';
        if (meta.min != null) input.min = meta.min;
        if (meta.max != null) input.max = meta.max;
        if (meta.required) input.required = true;
        lab.appendChild(input);
      }
      box.appendChild(lab);
    });
  }
  sel.addEventListener('change', render);
  render();
})();
</script>
