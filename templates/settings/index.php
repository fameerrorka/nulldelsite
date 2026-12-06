<?php
/** @var array $profile */
/** @var string $error */
/** @var string $success */
?>
<main id="main-content" class="fp-profile settings-page">
 <div class="fp-profile__shell">
 <h1 class="settings-title">Настройки</h1>
 <p class="settings-sub">Управление аккаунтом · ID #<?= e((string)($profile['public_id'] ?? '')) ?></p>

 <?php if ($error !== ''): ?><div class="fp-alert fp-alert--err"><?= e($error) ?></div><?php endif; ?>
 <?php if ($success !== ''): ?><div class="fp-alert fp-alert--ok"><?= e($success) ?></div><?php endif; ?>

 <section class="fp-card">
 <div class="fp-card__head">Профиль</div>
 <form method="post" class="fp-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="action" value="save_profile" />
 <div class="fp-form__grid">
 <label class="fp-field"><span>Никнейм</span>
 <input type="text" name="username" required value="<?= e((string)$profile['username']) ?>" /></label>
 <label class="fp-field"><span>Email</span>
 <input type="email" name="email" required value="<?= e((string)$profile['email']) ?>" /></label>
 <label class="fp-field"><span>Тема</span>
 <select name="theme">
 <option value="dark" <?= (($profile['theme'] ?? '') === 'dark') ? 'selected' : '' ?>>Тёмная</option>
 <option value="light" <?= (($profile['theme'] ?? '') === 'light') ? 'selected' : '' ?>>Светлая</option>
 </select>
 </label>
 </div>
 <div class="fp-form__foot">
 <button class="fp-btn fp-btn--primary" type="submit">Сохранить</button>
 <a class="fp-btn fp-btn--ghost" href="<?= e(user_profile_url($profile)) ?>">К профилю</a>
 </div>
 </form>
 </section>

 <section class="fp-card">
 <div class="fp-card__head">Безопасность</div>
 <form method="post" class="fp-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="action" value="change_password" />
 <div class="fp-form__grid">
 <label class="fp-field"><span>Текущий пароль</span>
 <input type="password" name="current_password" required autocomplete="current-password" /></label>
 <label class="fp-field"><span>Новый пароль</span>
 <input type="password" name="new_password" required minlength="8" autocomplete="new-password" /></label>
 <label class="fp-field"><span>Повтор</span>
 <input type="password" name="new_password2" required minlength="8" autocomplete="new-password" /></label>
 </div>
 <div class="fp-form__foot">
 <button class="fp-btn fp-btn--ghost" type="submit">Сменить пароль</button>
 </div>
 </form>
 </section>
 </div>
</main>
