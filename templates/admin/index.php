<?php
/** @var array $user */
/** @var array $byLevel */
/** @var array $staff */
/** @var array $stats */
$myLevel = nm_user_admin_level($user);
$myBadge = nm_user_rank_badge($user);
?>
<main id="main-content" class="adm">
 <div class="adm__shell">
 <nav class="adm__nav" aria-label="Разделы админки">
 <a href="/admin" class="is-active">Обзор</a>
 <?php if ($myLevel >= 7): ?>
 <a href="/admin/roles">Роли</a>
 <?php endif; ?>
 <a href="/careers">Карьера</a>
 </nav>

 <header class="adm__top">
 <div>
 <div class="adm__eyebrow">NULLMARKET · Staff Console</div>
 <h1 class="adm__title">Админ-панель</h1>
 <div class="adm__sub">
 <span><?= e((string)$user['username']) ?></span>
 <?php if ($myBadge): ?>
 <?= nm_render_rank_badge($myBadge) ?>
 <?php endif; ?>
 </div>
 </div>
 <div class="adm__actions">
 <?php if ($myLevel >= 7): ?>
 <a class="fp-btn fp-btn--primary" href="/admin/roles">Назначить роль</a>
 <?php endif; ?>
 <a class="fp-btn fp-btn--ghost" href="<?= e(user_profile_url($user)) ?>">Мой профиль</a>
 </div>
 </header>

 <div class="adm__stats">
 <div class="adm__stat">
 <div class="adm__stat-n"><?= (int)$stats['staff'] ?></div>
 <div class="adm__stat-l">В составе</div>
 </div>
 <div class="adm__stat">
 <div class="adm__stat-n"><?= (int)$stats['lvl11'] ?></div>
 <div class="adm__stat-l">Красная адм.</div>
 </div>
 <div class="adm__stat">
 <div class="adm__stat-n"><?= (int)$stats['helpers'] ?></div>
 <div class="adm__stat-l">Хелперы 1-2</div>
 </div>
 </div>

 <div class="adm__grid">
 <section class="adm__card">
 <div class="adm__card-head">Иерархия должностей</div>
 <div class="adm__levels">
 <?php foreach ($byLevel as $lvl => $roles): ?>
 <div class="adm__level">
 <div class="adm__level-label">Уровень <?= (int)$lvl ?></div>
 <div class="adm__pills">
 <?php foreach ($roles as $r): ?>
 <span class="adm__pill">
 <span class="adm__pill-lvl"><?= (int)$lvl ?></span>
 <?= e((string)$r['title']) ?>
 </span>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endforeach; ?>
 </div>
 </section>

 <section class="adm__card">
 <div class="adm__card-head">
 <span>Состав</span>
 <span><?= count($staff) ?></span>
 </div>
 <?php if (!$staff): ?>
 <p class="adm__empty">Пока пусто. Выполните SQL-миграцию ролей.</p>
 <?php else: ?>
 <div class="adm__table-wrap">
 <table class="adm__table">
 <thead>
 <tr>
 <th>Ник</th>
 <th>ID</th>
 <th>Уровень</th>
 <th>Должность</th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($staff as $s):
 $info = nm_role_info($s['admin_role'] ?? null);
 $title = $info['title'] ?? (string)($s['admin_role'] ?? ' - ');
 $b = nm_user_rank_badge($s);
 ?>
 <tr>
 <td>
 <a href="/users/<?= e((string)$s['public_id']) ?>/"><?= e((string)$s['username']) ?></a>
 </td>
 <td>#<?= e((string)$s['public_id']) ?></td>
 <td><?php if ($b): ?><?= nm_render_rank_badge($b) ?><?php else: ?><?= (int)$s['admin_level'] ?><?php endif; ?></td>
 <td><?= e($title) ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>
 </section>
 </div>
 </div>
</main>
