<?php
/** @var string $error */
/** @var string $loginValue */
/** @var string $redirect */
?>
<main id="main-content" class="auth">
 <div class="auth__panel">
 <div class="auth__brand">NULL<span>MARKET</span></div>
 <h1 class="auth__title">С возвращением</h1>
 <p class="auth__sub">Войдите в аккаунт, чтобы продолжить</p>

 <?php if ($error !== ''): ?>
 <div class="auth__alert" role="alert"><?= e($error) ?></div>
 <?php endif; ?>

 <form class="auth__form" method="post" action="/auth/login" autocomplete="on" novalidate>
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="redirect" value="<?= e($redirect) ?>" />

 <label class="auth__label">
 <span>Логин или email</span>
 <input class="auth__input" type="text" name="login" required maxlength="120"
 value="<?= e($loginValue) ?>" autocomplete="username" />
 </label>

 <label class="auth__label">
 <span>Пароль</span>
 <div class="auth__pass">
 <input class="auth__input" type="password" name="password" required minlength="6" maxlength="128"
 autocomplete="current-password" data-pass-input />
 <button type="button" class="auth__pass-toggle" data-pass-toggle aria-label="Показать пароль" title="Показать пароль">
 <svg class="auth__eye auth__eye--show" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
 <path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
 <circle cx="12" cy="12" r="3.2" stroke="currentColor" stroke-width="1.7"/>
 </svg>
 <svg class="auth__eye auth__eye--hide" width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
 <path d="M3 3l18 18" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
 <path d="M9.9 5.2A10.3 10.3 0 0 1 12 5c6 0 9.5 7 9.5 7a17.4 17.4 0 0 1-3.2 3.9M6.2 6.2A17.2 17.2 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.2 3.6-.6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
 <path d="M9.9 9.9a3.2 3.2 0 0 0 4.2 4.2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/>
 </svg>
 </button>
 </div>
 </label>

 <div class="auth__row"><a class="auth__link" href="/auth/forgot">Забыли пароль?</a></div>
 <button class="auth__submit" type="submit">Войти</button>
 </form>

 <p class="auth__foot">
 Нет аккаунта? <a href="/auth/register">Регистрация</a>
 </p>
 </div>
</main>
