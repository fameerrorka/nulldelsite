<?php
/** @var string $error */
/** @var string $success */
/** @var array $assignable */
/** @var array $user */
$myBadge = nm_user_rank_badge($user);
?>
<main id="main-content" class="adm">
 <div class="adm__shell">
 <nav class="adm__nav" aria-label="Разделы админки">
 <a href="/admin">Обзор</a>
 <a href="/admin/roles" class="is-active">Роли</a>
 <a href="/careers">Карьера</a>
 </nav>

 <header class="adm__top">
 <div>
 <div class="adm__eyebrow">Staff Console</div>
 <h1 class="adm__title">Назначение ролей</h1>
 <div class="adm__sub">
 <?php if ($myBadge): ?><?= nm_render_rank_badge($myBadge) ?><?php endif; ?>
 </div>
 </div>
 <a class="fp-btn fp-btn--ghost" href="/admin">Назад</a>
 </header>

 <?php if ($error): ?><div class="fp-alert fp-alert--err"><?= e($error) ?></div><?php endif; ?>
 <?php if ($success): ?><div class="fp-alert fp-alert--ok"><?= e($success) ?></div><?php endif; ?>

 <section class="adm__card">
 <div class="adm__card-head">Выдать должность</div>
 <form method="post" class="fp-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <div class="fp-form__grid">
 <label class="fp-field">
 <span>Public ID пользователя</span>
 <input type="text" name="public_id" required placeholder="86359" pattern="[0-9]{4,10}" />
 </label>
 <label class="fp-field">
 <span>Должность</span>
 <select name="role_key" required>
 <option value="">Выберите</option>
 <?php foreach ($assignable as $lvl => $roles): ?>
 <optgroup label="LVL <?= (int)$lvl ?>">
 <?php foreach ($roles as $r): ?>
 <option value="<?= e($r['key']) ?>"><?= e($r['title']) ?> (<?= (int)$lvl ?>)</option>
 <?php endforeach; ?>
 </optgroup>
 <?php endforeach; ?>
 </select>
 </label>
 </div>
 <div class="fp-form__foot">
 <button class="fp-btn fp-btn--primary" type="submit">Выдать роль</button>
 </div>
 </form>
 </section>
 </div>
</main>
