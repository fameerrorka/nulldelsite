<?php
/** @var string $email */
/** @var bool $sent */
/** @var string $debugToken */
?>
<main id="main-content" class="auth">
 <div class="auth__panel auth__panel--verify">
 <div class="auth__icon <?= $sent ? 'is-ok' : 'is-warn' ?>" aria-hidden="true">
 <?php if ($sent): ?>
 <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
 <path d="M4 6.5A2.5 2.5 0 0 1 6.5 4h11A2.5 2.5 0 0 1 20 6.5v11a2.5 2.5 0 0 1-2.5 2.5h-11A2.5 2.5 0 0 1 4 17.5v-11Z" stroke="currentColor" stroke-width="1.6"/>
 <path d="m5 7 7 5 7-5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
 </svg>
 <?php else: ?>
 <svg width="40" height="40" viewBox="0 0 24 24" fill="none">
 <path d="M12 8v5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
 <circle cx="12" cy="16.5" r="1" fill="currentColor"/>
 <path d="M12 3.5 2.8 19.2A1.2 1.2 0 0 0 3.85 21h16.3a1.2 1.2 0 0 0 1.05-1.8L12 3.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/>
 </svg>
 <?php endif; ?>
 </div>

 <div class="auth__brand">NULL<span>MARKET</span></div>
 <h1 class="auth__title"><?= $sent ? 'Письмо отправлено' : 'Не удалось отправить' ?></h1>
 <p class="auth__sub">
 <?php if ($sent): ?>
 Открыли ящик<?= $email !== '' ? ' <strong>' . e($email) . '</strong>' : '' ?> и перейдите по кнопке в письме, чтобы подтвердить аккаунт.
 <?php else: ?>
 Аккаунт создан, но почтовый сервер не принял письмо<?= $email !== '' ? ' на <strong>' . e($email) . '</strong>' : '' ?>.
 Проверьте SMTP в config / переменных окружения и запросите письмо снова позже.
 <?php endif; ?>
 </p>

 <ul class="auth__steps">
 <li><span class="auth__step-n">1</span> Откройте почту</li>
 <li><span class="auth__step-n">2</span> Найдите письмо от NULLMARKET</li>
 <li><span class="auth__step-n">3</span> Нажмите «Подтвердить аккаунт»</li>
 </ul>

 <?php if ($debugToken !== ''): ?>
 <div class="auth__alert auth__alert--soft">
 Debug: <a href="/auth/verify?token=<?= e($debugToken) ?>">открыть ссылку подтверждения</a>
 </div>
 <?php endif; ?>

 <p class="auth__foot"><a href="/auth/login">Перейти ко входу</a></p>
 </div>
</main>
