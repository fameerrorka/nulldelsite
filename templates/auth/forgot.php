<?php /** @var string $error */ /** @var string $success */ /** @var string $emailVal */ ?>
<main id="main-content" class="auth">
 <div class="auth__panel">
 <div class="auth__brand">NULL<span>MARKET</span></div>
 <h1 class="auth__title">Сброс пароля</h1>
 <p class="auth__sub">Укажите email - пришлём ссылку для нового пароля</p>

 <?php if ($error !== ''): ?><div class="auth__alert" role="alert"><?= e($error) ?></div><?php endif; ?>
 <?php if ($success !== ''): ?><div class="auth__alert auth__alert--soft"><?= e($success) ?></div><?php endif; ?>

 <form class="auth__form" method="post" action="/auth/forgot" novalidate>
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <label class="auth__label">
 <span>Email</span>
 <input class="auth__input" type="email" name="email" required value="<?= e($emailVal) ?>" autocomplete="email" />
 </label>
 <button class="auth__submit" type="submit">Отправить ссылку</button>
 </form>
 <p class="auth__foot"><a href="/auth/login">Вернуться ко входу</a></p>
 </div>
</main>
