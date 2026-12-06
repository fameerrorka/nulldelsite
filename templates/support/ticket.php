<?php
/** @var array $ticket */ /** @var array $replies */
/** @var array $types */ /** @var array $priorities */ /** @var array $statuses */
/** @var array $user */ /** @var string $error */ /** @var string $success */
$prio = $priorities[$ticket['priority']] ?? ['label' => $ticket['priority'], 'color' => '#94a3b8'];
$typeLabel = $types[$ticket['type']]['label'] ?? $ticket['type'];
$statusLabel = $statuses[$ticket['status']] ?? $ticket['status'];
$closed = in_array((string)$ticket['status'], ['closed', 'resolved'], true);
?>
<main class="mk sp">
  <div class="mk-wrap mk-wrap--narrow">
    <header class="mk-head">
      <div>
        <div class="mk-kicker">Ticket</div>
        <h1>#<?= e((string)$ticket['public_id']) ?></h1>
        <p><?= e((string)$ticket['subject']) ?></p>
      </div>
      <a class="cr-btn cr-btn--ghost" href="/me/tickets">К списку</a>
    </header>

    <div class="sp-meta-bar">
      <span class="sp-prio" style="--p:<?= e($prio['color']) ?>"><?= e($prio['label']) ?></span>
      <span class="mk-chip"><?= e((string)$typeLabel) ?></span>
      <span class="mk-chip"><?= e((string)$statusLabel) ?></span>
      <span class="pr-hint"><?= e(date('d.m.Y H:i', strtotime((string)$ticket['created_at']))) ?></span>
    </div>

    <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

    <section class="pr-card sp-thread">
      <?php foreach ($replies as $r): ?>
        <article class="sp-msg <?= !empty($r['is_staff']) ? 'is-staff' : 'is-user' ?>">
          <div class="sp-msg__head">
            <strong><?= !empty($r['is_staff']) ? 'Поддержка' : e((string)($r['username'] ?? 'Вы')) ?></strong>
            <time><?= e(date('d.m.Y H:i', strtotime((string)$r['created_at']))) ?></time>
          </div>
          <div class="sp-msg__body"><?= nl2br(e((string)$r['body'])) ?></div>
        </article>
      <?php endforeach; ?>
    </section>

    <?php if (!$closed): ?>
      <section class="pr-card" style="margin-top:12px">
        <form method="post" class="pr-form">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="action" value="reply" />
          <label class="pr-field">
            <span>Ответ</span>
            <textarea name="body" rows="4" required placeholder="Дополните обращение…"></textarea>
          </label>
          <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button class="cr-btn cr-btn--primary" type="submit">Отправить</button>
            <?php if ((int)$ticket['user_id'] === (int)$user['id']): ?>
              <button class="cr-btn cr-btn--ghost" type="submit" name="action" value="close" onclick="return confirm('Закрыть обращение?')">Закрыть тикет</button>
            <?php endif; ?>
          </div>
        </form>
      </section>
    <?php else: ?>
      <p class="pr-hint" style="margin-top:12px">Обращение закрыто. Создайте новое, если проблема осталась.</p>
    <?php endif; ?>
  </div>
</main>
