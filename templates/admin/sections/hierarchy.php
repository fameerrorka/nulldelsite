<header class="as-head">
 <div>
 <div class="as-kicker">Structure</div>
 <h1 class="as-title">Иерархия</h1>
 </div>
</header>
<div class="as-card">
 <?php foreach (($data['byLevel'] ?? nm_roles_by_level()) as $lvl => $roles): ?>
 <div class="as-level">
 <div class="as-level__h">LVL <?= (int)$lvl ?></div>
 <div class="as-pills">
 <?php foreach ($roles as $r): ?>
 <span class="as-pill"><?= e($r['title']) ?></span>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endforeach; ?>
</div>
