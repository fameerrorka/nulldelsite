<header class="as-head">
  <div>
    <div class="as-kicker">Support</div>
    <h1 class="as-title">Обращения</h1>
    <p class="as-sub">Тикеты пользователей из /me/tickets. Приоритет и статус видны сразу.</p>
  </div>
</header>
<div class="as-card as-card--flush">
  <table class="as-table">
    <thead>
      <tr><th>ID</th><th>Тема</th><th>Статус</th><th>Приоритет</th><th>Создан</th></tr>
    </thead>
    <tbody>
    <?php foreach (($data['tickets'] ?? []) as $t): ?>
      <tr>
        <td>#<?= e((string)($t['public_id'] ?? $t['id'])) ?></td>
        <td><?= e((string)($t['subject'] ?? 'Без темы')) ?></td>
        <td><span class="as-pill"><?= e((string)($t['status'] ?? '—')) ?></span></td>
        <td><?= e((string)($t['priority'] ?? '—')) ?></td>
        <td><?= e(!empty($t['created_at']) ? date('d.m.Y H:i', strtotime((string)$t['created_at'])) : '—') ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (empty($data['tickets'])): ?>
      <tr><td colspan="5" class="as-empty">Тикетов пока нет</td></tr>
    <?php endif; ?>
    </tbody>
  </table>
</div>
