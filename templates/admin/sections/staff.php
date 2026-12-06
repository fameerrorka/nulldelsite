<header class="as-head">
 <div>
 <div class="as-kicker">Administration</div>
 <h1 class="as-title">Состав</h1>
 <p class="as-sub">Сотрудники с admin_level &gt; 0. Откройте стафф-профиль для деталей.</p>
 </div>
</header>
<div class="as-staff-grid">
 <?php foreach (($data['staff'] ?? []) as $s):
 $b = nm_user_rank_badge($s);
 $info = nm_role_info($s['admin_role'] ?? null);
 $letter = mb_strtoupper(mb_substr((string)$s['username'], 0, 1, 'UTF-8'), 'UTF-8');
 ?>
 <a class="as-staff-card" href="/admin?section=staff_profile&staff=<?= (int)$s['id'] ?>">
 <div class="as-staff-card__av"><?= e($letter) ?></div>
 <div class="as-staff-card__body">
 <div class="as-staff-card__name"><?= e((string)$s['username']) ?></div>
 <div class="as-staff-card__role"><?= e($info['title'] ?? 'Сотрудник') ?></div>
 <?php if ($b): ?><div class="as-staff-card__badge"><?= nm_render_rank_badge($b) ?></div><?php endif; ?>
 </div>
 <div class="as-staff-card__id">#<?= e((string)$s['public_id']) ?></div>
 </a>
 <?php endforeach; ?>
 <?php if (empty($data['staff'])): ?>
 <div class="as-empty">Состав пуст - выполните SQL миграцию ролей.</div>
 <?php endif; ?>
</div>
