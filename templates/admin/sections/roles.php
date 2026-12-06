<?php
$myLevel = nm_user_admin_level($user);
$assignable = [];
foreach (nm_roles_by_level() as $lvl => $roles) {
 if ($myLevel >= 11 || $lvl < $myLevel) {
 $assignable[$lvl] = $roles;
 }
}
?>
<header class="as-head">
 <div>
 <div class="as-kicker">Roles</div>
 <h1 class="as-title">Назначение ролей</h1>
 </div>
</header>
<div class="as-card">
 <form method="post" class="as-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <label class="as-field">
 <span>Public ID</span>
 <input name="public_id" required pattern="[0-9]{4,10}" placeholder="86359" />
 </label>
 <label class="as-field">
 <span>Должность</span>
 <select name="role_key" required>
 <option value="">Выберите</option>
 <?php foreach ($assignable as $lvl => $roles): ?>
 <optgroup label="LVL <?= (int)$lvl ?>">
 <?php foreach ($roles as $r): ?>
 <option value="<?= e($r['key']) ?>"><?= e($r['title']) ?></option>
 <?php endforeach; ?>
 </optgroup>
 <?php endforeach; ?>
 </select>
 </label>
 <button class="as-btn as-btn--primary" type="submit">Выдать</button>
 </form>
</div>
