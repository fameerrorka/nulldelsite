<?php
$online = $data['online'] ?? [];
$maxO = max(1, ...array_values($online ?: [1]));
$staff = $data['staff'] ?? adm_fetch_staff($pdo);
?>
<header class="as-head">
 <div>
 <div class="as-kicker">Activity</div>
 <h1 class="as-title">Онлайн администрации</h1>
 <p class="as-sub">Активность по дням (логи входов / устройства / обращения - что доступно в БД).</p>
 </div>
</header>
<div class="as-card">
 <div class="as-card__h">Последние 14 дней</div>
 <div class="as-bars as-bars--tall">
 <?php foreach ($online as $d => $c): ?>
 <div class="as-bar" title="<?= e($d) ?>: <?= (int)$c ?>">
 <div class="as-bar__val"><?= (int)$c ?></div>
 <div class="as-bar__fill" style="height:<?= (int)round(($c / $maxO) * 100) ?>%"></div>
 <span><?= e(date('d.m', strtotime($d))) ?></span>
 </div>
 <?php endforeach; ?>
 </div>
</div>
<div class="as-card" style="margin-top:16px">
 <div class="as-card__h">Состав (для сверки)</div>
 <div class="as-chips">
 <?php foreach ($staff as $s):
 $info = nm_role_info($s['admin_role'] ?? null);
 ?>
 <a class="as-chip-link" href="/admin?section=staff_profile&staff=<?= (int)$s['id'] ?>">
 <?= e((string)$s['username']) ?>
 <small><?= e($info['title'] ?? '') ?></small>
 </a>
 <?php endforeach; ?>
 </div>
</div>
