<?php
$s = $data['staff_one'] ?? null;
if (!$s): ?>
 <header class="as-head"><h1 class="as-title">Сотрудник не найден</h1></header>
 <a class="as-btn" href="/admin?section=staff">К составу</a>
<?php return; endif;
$b = nm_user_rank_badge($s);
$info = nm_role_info($s['admin_role'] ?? null);
$letter = mb_strtoupper(mb_substr((string)$s['username'], 0, 1, 'UTF-8'), 'UTF-8');
$since = !empty($s['staff_since']) ? date('d.m.Y', strtotime((string)$s['staff_since'])) : (!empty($s['created_at']) ? date('d.m.Y', strtotime((string)$s['created_at'])) : ' - ');
?>
<header class="as-head">
 <div>
 <a class="as-back" href="/admin?section=staff">← Состав</a>
 <div class="as-kicker">Staff profile</div>
 <h1 class="as-title"><?= e((string)$s['username']) ?></h1>
 </div>
 <a class="as-btn" href="/users/<?= e((string)$s['public_id']) ?>/">Публичный профиль</a>
</header>

<div class="as-sp">
 <div class="as-sp__hero">
 <div class="as-sp__av"><?= e($letter) ?></div>
 <div>
 <div class="as-sp__name"><?= e((string)$s['username']) ?></div>
 <div class="as-sp__meta">#<?= e((string)$s['public_id']) ?> · в составе с <?= e($since) ?></div>
 <div class="as-sp__badges">
 <?php if ($b): ?><?= nm_render_rank_badge($b) ?><?php endif; ?>
 <?php if ($info): ?><span class="as-chip"><?= e($info['title']) ?></span><?php endif; ?>
 </div>
 </div>
 </div>
 <div class="as-grid-2">
 <div class="as-card">
 <div class="as-card__h">Должность</div>
 <dl class="as-dl">
 <div><dt>Роль</dt><dd><?= e($info['title'] ?? ' - ') ?></dd></div>
 <div><dt>Уровень</dt><dd><?= (int)($s['admin_level'] ?? 0) ?> LVL</dd></div>
 <div><dt>Код</dt><dd><code><?= e((string)($s['admin_role'] ?? ' - ')) ?></code></dd></div>
 <div><dt>Email</dt><dd><?= e((string)($s['email'] ?? ' - ')) ?></dd></div>
 </dl>
 </div>
 <div class="as-card">
 <div class="as-card__h">Карьера</div>
 <p class="as-muted">Дата вступления в состав считается с первой staff-роли (staff_since).</p>
 <p class="as-muted" style="margin-top:10px">Назначения, наказания и онлайн по дням появятся при наличии логов в БД.</p>
 </div>
 </div>
</div>
