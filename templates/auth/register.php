<?php
/** @var string $error */
/** @var string $username */
/** @var string $email */
?>
<main id="main-content" class="auth">
 <div class="auth__panel">
 <div class="auth__brand">NULL<span>MARKET</span></div>
 <h1 class="auth__title">Создать аккаунт</h1>
 <p class="auth__sub">После регистрации подтвердите email</p>

 <?php if ($error !== ''): ?>
 <div class="auth__alert" role="alert"><?= e($error) ?></div>
 <?php endif; ?>

 <form class="auth__form" method="post" action="/auth/register" autocomplete="on" novalidate>
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />

 <label class="auth__label">
 <span>Никнейм</span>
 <input class="auth__input" type="text" name="username" required maxlength="32"
 pattern="[a-zA-Z0-9_.]{3,32}" value="<?= e($username) ?>" autocomplete="username" />
 </label>

 <label class="auth__label">
 <span>Email</span>
 <input class="auth__input" type="email" name="email" required maxlength="190"
 value="<?= e($email) ?>" autocomplete="email" />
 </label>

 <label class="auth__label">
 <span>Пароль</span>
 <div class="auth__pass">
 <input class="auth__input" type="password" name="password" required minlength="8" maxlength="128"
 autocomplete="new-password" data-pass-input />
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

 <label class="auth__label">
 <span>Повтор пароля</span>
 <div class="auth__pass">
 <input class="auth__input" type="password" name="password2" required minlength="8" maxlength="128"
 autocomplete="new-password" data-pass-input />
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
                <label class="auth-field">
                    <span>Промокод <small style="opacity:.65">(необязательно)</small></span>
                    <input type="text" name="promo_code" maxlength="64" placeholder="Если есть" autocomplete="off" />
                </label>


 <button class="auth__submit" type="submit">Зарегистрироваться</button>
 </form>

 <p class="auth__foot">
 Уже есть аккаунт? <a href="/auth/login">Войти</a>
 </p>
 </div>
</main>
