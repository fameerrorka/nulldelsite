<?php
/** @var array $convs */ /** @var array $messages */ /** @var ?array $activeConv */
/** @var int $activeId */ /** @var array $user */ /** @var string $error */
?>
<main class="mk msg">
  <div class="msg-layout">
    <aside class="msg-list">
      <div class="msg-list__head">Сообщения</div>
      <?php foreach ($convs as $c): ?>
        <a class="msg-item <?= (int)$c['id'] === $activeId ? 'is-active' : '' ?>" href="/messages?c=<?= (int)$c['id'] ?>">
          <strong><?= e($c['peer_name'] ?? ('User #' . $c['peer_id'])) ?></strong>
          <span><?= !empty($c['last_message_at']) ? e(date('d.m H:i', strtotime((string)$c['last_message_at']))) : '' ?></span>
        </a>
      <?php endforeach; ?>
      <?php if (!$convs): ?><div class="pr-empty">Пока нет диалогов</div><?php endif; ?>
    </aside>
    <section class="msg-thread">
      <?php if (!$activeConv): ?>
        <div class="msg-empty">Выберите диалог слева</div>
      <?php else: ?>
        <div class="msg-thread__head">
          Диалог с <?= e($activeConv['peer_name'] ?? ('#' . $activeConv['peer_id'])) ?>
        </div>
        <div class="msg-thread__body">
          <?php foreach ($messages as $m): ?>
            <div class="msg-bubble <?= (int)$m['sender_id'] === (int)$user['id'] ? 'is-me' : '' ?>">
              <div><?= nl2br(e((string)$m['body'])) ?></div>
              <time><?= e(date('d.m H:i', strtotime((string)$m['created_at']))) ?></time>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if ($error): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="msg-compose">
          <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="conversation_id" value="<?= (int)$activeId ?>" />
          <textarea name="body" rows="2" required placeholder="Сообщение…"></textarea>
          <button class="cr-btn cr-btn--primary" type="submit">Отправить</button>
        </form>
      <?php endif; ?>
    </section>
  </div>
</main>
