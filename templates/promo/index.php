<?php
/** @var string $error */
/** @var string $success */
/** @var int $limit */
/** @var int $used */
/** @var array $mine */
/** @var bool $canPanel */
?>
<main id="main-content" class="pr">
    <div class="pr-wrap pr-wrap--narrow">
        <header class="pr-head">
            <div>
                <div class="pr-kicker">Rewards</div>
                <h1>Активация промокода</h1>
                <p>Один и тот же код нельзя ввести дважды. Лимит на аккаунт: <?= (int)$limit ?> промокодов.</p>
            </div>
            <?php if (!empty($canPanel)): ?>
                <a class="cr-btn cr-btn--ghost" href="/promo/panel">Панель</a>
            <?php endif; ?>
        </header>

        <div class="pr-card">
            <div class="pr-limit">Использовано <strong><?= (int)$used ?></strong> из <strong><?= (int)$limit ?></strong></div>
            <?php if ($error !== ''): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
            <?php if ($success !== ''): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>

            <?php if ($used >= $limit): ?>
                <p class="pr-hint">Лимит активаций на аккаунт исчерпан.</p>
            <?php else: ?>
                <form method="post" class="pr-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
                    <label class="pr-field">
                        <span>Промокод</span>
                        <input name="code" required maxlength="64" placeholder="Введите код" style="text-transform:uppercase" />
                    </label>
                    <button class="cr-btn cr-btn--primary" type="submit">Активировать</button>
                </form>
            <?php endif; ?>
        </div>

        <section class="pr-card" style="margin-top:14px">
            <h2>Ваши активации</h2>
            <?php if (!$mine): ?>
                <p class="pr-hint">Пока ничего не активировали.</p>
            <?php else: ?>
                <ul class="pr-list">
                    <?php foreach ($mine as $m): ?>
                        <li>
                            <code><?= e((string)$m['code']) ?></code>
                            <span><?= e(date('d.m.Y H:i', strtotime((string)$m['created_at']))) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</main>
