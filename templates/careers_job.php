<?php
/** @var array $job */
/** @var string $error */
/** @var string $success */
/** @var array|null $user */
?>
<main id="main-content" class="cr cr--job">
    <div class="cr-job-hero">
        <div class="cr-job-hero__bg" aria-hidden="true"></div>
        <div class="cr-job-hero__inner">
            <a class="cr-job-back" href="/careers#jobs">Все вакансии</a>
            <div class="cr-job-hero__tags">
                <span><?= e($job['dept']) ?></span>
                <span><?= e($job['type']) ?></span>
                <span><?= e($job['load']) ?></span>
            </div>
            <h1><?= e($job['title']) ?></h1>
            <p><?= e($job['summary']) ?></p>
            <a class="cr-btn cr-btn--primary" href="#apply">Откликнуться</a>
        </div>
    </div>

    <div class="cr-wrap cr-job-layout">
        <article class="cr-job-article">
            <section>
                <h2>О роли</h2>
                <p><?= e($job['about']) ?></p>
            </section>
            <section>
                <h2>Чем предстоит заниматься</h2>
                <ul>
                    <?php foreach ($job['responsibilities'] as $item): ?>
                        <li><?= e($item) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <section>
                <h2>Что важно для нас</h2>
                <ul>
                    <?php foreach ($job['requirements'] as $item): ?>
                        <li><?= e($item) ?></li>
                    <?php endforeach; ?>
                </ul>
            </section>
            <section>
                <h2>Формат</h2>
                <p>Удалённая работа. График согласуем под направление. Главное - стабильная связь и готовность доводить задачи.</p>
            </section>
        </article>

        <aside class="cr-job-side" id="apply">
            <div class="cr-job-side__card">
                <h2>Отклик на вакансию</h2>
                <p class="cr-job-side__sub"><?= e($job['title']) ?> · <?= e($job['dept']) ?></p>

                <?php if ($error !== ''): ?>
                    <div class="cr-alert cr-alert--err"><?= e($error) ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="cr-alert cr-alert--ok"><?= e($success) ?></div>
                <?php endif; ?>

                <form method="post" action="/careers/jobs/<?= e($job['id']) ?>#apply" class="cr-job-form">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />

                    <label class="cr-field">
                        <span>Имя / ник *</span>
                        <input type="text" name="name" required maxlength="120"
                               value="<?= e((string)($user['username'] ?? '')) ?>" />
                    </label>
                    <label class="cr-field">
                        <span>Контакт (Telegram / email) *</span>
                        <input type="text" name="contact" required maxlength="190"
                               placeholder="@username или mail@example.com"
                               value="<?= e((string)($user['email'] ?? '')) ?>" />
                    </label>
                    <div class="cr-job-form__row">
                        <label class="cr-field">
                            <span>Возраст</span>
                            <input type="text" name="age" maxlength="16" placeholder="19" />
                        </label>
                        <label class="cr-field">
                            <span>Город</span>
                            <input type="text" name="city" maxlength="80" placeholder="Необязательно" />
                        </label>
                    </div>
                    <label class="cr-field">
                        <span>Сколько часов в неделю готов уделять</span>
                        <input type="text" name="hours" maxlength="80" placeholder="например 15-20" />
                    </label>
                    <label class="cr-field">
                        <span>Опыт *</span>
                        <textarea name="experience" required minlength="20" placeholder="Где уже работал: поддержка, модерация, контент, QA, другое"></textarea>
                    </label>
                    <label class="cr-field">
                        <span>Почему эта роль *</span>
                        <textarea name="motivation" required minlength="20" placeholder="Почему NULLMARKET и почему именно это направление"></textarea>
                    </label>
                    <label class="cr-field">
                        <span>О себе *</span>
                        <textarea name="about" required minlength="40" placeholder="Сильные стороны, онлайн, что важно знать о тебе"></textarea>
                    </label>
                    <label class="cr-field">
                        <span>Ссылки (портфолио / соцсети)</span>
                        <input type="text" name="portfolio" maxlength="255" placeholder="Необязательно" />
                    </label>

                    <button type="submit" class="cr-btn cr-btn--primary cr-btn--block">Отправить заявку</button>
                    <p class="cr-job-form__note">Ответ не мгновенный. Пишем, если отклик подходит по тону и опыту.</p>
                </form>
            </div>
        </aside>
    </div>
</main>
