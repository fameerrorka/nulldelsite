<?php
/** @var array $types */
/** @var array $priorities */
/** @var array $statuses */
/** @var array $tickets */
/** @var string $error */
/** @var string $success */
?>
<main class="mk sp">
  <div class="mk-wrap">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Support</div>
        <h1>Центр поддержки</h1>
        <p>Создайте обращение по типу проблемы. Укажите приоритет — так проще маршрутизировать заявку.</p>
      </div>
    </header>

    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

    <div class="sp-grid">
      <section class="pr-card">
        <h2>Новое обращение</h2>
        <form method="post" class="pr-form" id="supportCreate">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />

          <label class="pr-field">
            <span>Тип проблемы</span>
            <div class="nm-select">
              <select name="type" data-nm-select required id="spType">
                <?php foreach ($types as $key => $t): ?>
                  <option value="<?= e($key) ?>"><?= e($t['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </label>
          <p class="pr-hint" id="spTypeHint"><?= e($types['account']['desc'] ?? '') ?></p>

          <label class="pr-field">
            <span>Приоритет</span>
            <div class="nm-select">
              <select name="priority" data-nm-select required>
                <?php foreach ($priorities as $key => $p): ?>
                  <option value="<?= e($key) ?>" <?= $key === 'normal' ? 'selected' : '' ?>><?= e($p['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </label>

          <label class="pr-field">
            <span>Тема</span>
            <input name="subject" maxlength="190" required placeholder="Кратко: в чём суть" />
          </label>

          <label class="pr-field">
            <span>Описание</span>
            <textarea name="body" rows="7" required placeholder="Что произошло, ID заказа/лота если есть, что уже пробовали…"></textarea>
          </label>

          <div class="pr-row">
            <label class="pr-field">
              <span>ID заказа (если есть)</span>
              <input type="number" name="related_order_id" min="0" placeholder="необязательно" />
            </label>
            <label class="pr-field">
              <span>ID лота (если есть)</span>
              <input type="number" name="related_lot_id" min="0" placeholder="необязательно" />
            </label>
          </div>

          <button class="cr-btn cr-btn--primary" type="submit">Создать тикет</button>
        </form>
      </section>

      <section class="pr-card">
        <h2>Мои обращения</h2>
        <?php if (!$tickets): ?>
          <p class="pr-hint">Пока пусто — создайте первое обращение слева.</p>
        <?php else: ?>
          <div class="sp-ticket-list">
            <?php foreach ($tickets as $t): ?>
              <?php
                $prio = $priorities[$t['priority']] ?? null;
                $type = $types[$t['type']]['label'] ?? $t['type'];
                $st = $statuses[$t['status']] ?? $t['status'];
              ?>
              <a class="sp-ticket" href="/me/tickets/<?= e((string)$t['public_id']) ?>">
                <div class="sp-ticket__top">
                  <strong>#<?= e((string)$t['public_id']) ?></strong>
                  <span class="sp-prio" style="--p:<?= e($prio['color'] ?? '#94a3b8') ?>"><?= e($prio['label'] ?? $t['priority']) ?></span>
                </div>
                <div class="sp-ticket__subj"><?= e((string)$t['subject']) ?></div>
                <div class="sp-ticket__meta">
                  <span><?= e((string)$type) ?></span>
                  <span><?= e((string)$st) ?></span>
                  <span><?= e(date('d.m.Y H:i', strtotime((string)$t['created_at']))) ?></span>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</main>
<script>
(function(){
  var types = <?= json_encode(array_map(fn($t) => $t['desc'], $types), JSON_UNESCAPED_UNICODE) ?>;
  var sel = document.getElementById('spType');
  var hint = document.getElementById('spTypeHint');
  if (!sel || !hint) return;
  function sync(){ hint.textContent = types[sel.value] || ''; }
  sel.addEventListener('change', sync);
  sync();
})();
</script>
