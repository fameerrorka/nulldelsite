<?php
/** @var string $error */
/** @var string $success */
/** @var bool $valid */
/** @var string $token */
?>
<main id="main-content" class="auth">
 <div class="auth__panel">
 <div class="auth__brand">NULL<span>MARKET</span></div>
 <h1 class="auth__title">Новый пароль</h1>
 <p class="auth__sub">Придумайте надёжный пароль для аккаунта</p>

 <?php if ($error !== ''): ?><div class="auth__alert" role="alert"><?= e($error) ?></div><?php endif; ?>
 <?php if ($success !== ''): ?><div class="auth__alert auth__alert--soft"><?= e($success) ?></div><?php endif; ?>

 <?php if ($valid): ?>
 <form class="auth__form" method="post" action="/auth/reset" novalidate>
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="token" value="<?= e($token) ?>" />
 <label class="auth__label">
 <span>Новый пароль</span>
 <div class="auth__pass">
 <input class="auth__input" type="password" name="password" required minlength="8" data-pass-input autocomplete="new-password" />
 <button type="button" class="auth__pass-toggle" data-pass-toggle aria-label="Показать пароль" title="Показать пароль">
 <svg class="auth__eye auth__eye--show" width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="3.2" stroke="currentColor" stroke-width="1.7"/></svg>
 <svg class="auth__eye auth__eye--hide" width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M3 3l18 18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M9.9 5.2A10.3 10.3 0 0 1 12 5c6 0 9.5 7 9.5 7a17.4 17.4 0 0 1-3.2 3.9M6.2 6.2A17.2 17.2 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.2 3.6-.6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
 </button>
 </div>
 </label>
 <label class="auth__label">
 <span>Повтор пароля</span>
 <div class="auth__pass">
 <input class="auth__input" type="password" name="password2" required minlength="8" data-pass-input autocomplete="new-password" />
 <button type="button" class="auth__pass-toggle" data-pass-toggle aria-label="Показать пароль" title="Показать пароль">
 <svg class="auth__eye auth__eye--show" width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="3.2" stroke="currentColor" stroke-width="1.7"/></svg>
 <svg class="auth__eye auth__eye--hide" width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M3 3l18 18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><path d="M9.9 5.2A10.3 10.3 0 0 1 12 5c6 0 9.5 7 9.5 7a17.4 17.4 0 0 1-3.2 3.9M6.2 6.2A17.2 17.2 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.2 3.6-.6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
 </button>
 </div>
 </label>
 <button class="auth__submit" type="submit">Сохранить пароль</button>
 </form>
 <?php else: ?>
 <p class="auth__foot"><a href="/auth/forgot">Запросить новую ссылку</a> · <a href="/auth/login">Войти</a></p>
 <?php endif; ?>
 </div>
</main>
