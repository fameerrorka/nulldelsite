<?php
/** @var array $jobsByDept */
/** @var array $openRoles */
$total = count($openRoles);
?>
<main id="main-content" class="cr">
    <section class="cr-hero">
        <div class="cr-hero__glow" aria-hidden="true"></div>
        <div class="cr-hero__noise" aria-hidden="true"></div>
        <div class="cr-hero__inner">
            <div class="cr-pill"><i></i> Мы нанимаем</div>
            <h1>Работай в<br><span>NULLMARKET</span></h1>
            <p class="cr-hero__lead">
                NULLMARKET - цифровая площадка для покупки и продажи игровых товаров.
                Мы ищем людей, которым близки ясность, спокойный тон и ответственность за результат.
            </p>
            <div class="cr-hero__actions">
                <a class="cr-btn cr-btn--primary" href="#jobs">Смотреть вакансии</a>
                <a class="cr-btn cr-btn--ghost" href="#life">Как устроена работа</a>
            </div>
            <div class="cr-hero__stats">
                <div class="cr-hero__stat"><strong><?= (int)$total ?></strong><span>открытых ролей</span></div>
                <div class="cr-hero__stat"><strong><?= count($jobsByDept) ?></strong><span>направлений</span></div>
                <div class="cr-hero__stat"><strong>Remote</strong><span>формат</span></div>
            </div>
        </div>
    </section>

    <div class="cr-wrap">
        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">Почему NULLMARKET</div>
                <h2 class="cr-block__title">Это не «чат с ролями». Это сервис с реальными пользователями</h2>
                <p class="cr-block__sub">
                    Каждый день на площадке происходят сделки, споры, вопросы по доступу и статусам.
                    От того, как команда отвечает и принимает решения, зависит, вернутся ли люди снова.
                </p>
            </div>
            <div class="cr-story">
                <div class="cr-story__text">
                    <p>Мы строим NULLMARKET как продукт: интерфейс, платежи, модерация контента, поддержка и коммуникации. Здесь мало декоративной работы - почти всё, что ты делаешь, рано или поздно касается пользователя.</p>
                    <p>Нам важны люди, которые умеют объяснять сложное просто, не теряют спокойствие в спорных кейсах и не исчезают посередине задачи. Опыт желателен, но ещё важнее аккуратность и честный онлайн.</p>
                    <p>Команда распределённая. Связь, дисциплина и понятный статус работы ценятся выше громких обещаний. Если тебе ближе «сделать нормально», тебе будет здесь комфортно.</p>
                </div>
                <div class="cr-story__panel">
                    <div class="cr-story__item">
                        <strong>Живой прод</strong>
                        <span>Изменения и решения видны пользователям. Это про ответственность, а не про бесконечные черновики.</span>
                    </div>
                    <div class="cr-story__item">
                        <strong>Процессы без театра</strong>
                        <span>Короткие статусы, понятные эскалации, меньше хаоса в чатах и дублирующих вопросов.</span>
                    </div>
                    <div class="cr-story__item">
                        <strong>Рост через практику</strong>
                        <span>Чем увереннее закрываешь задачи, тем шире зона ответственности. Без искусственных барьеров.</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="cr-block" id="life">
            <div class="cr-block__head">
                <div class="cr-kicker">Как мы работаем</div>
                <h2 class="cr-block__title">Формат, который держит сервис</h2>
            </div>
            <div class="cr-values">
                <article class="cr-value">
                    <div class="cr-value__n">01</div>
                    <h3>Факты важнее ощущений</h3>
                    <p>Разбираем ситуации по данным и переписке. Меньше догадок - больше прозрачных выводов для пользователя и команды.</p>
                </article>
                <article class="cr-value">
                    <div class="cr-value__n">02</div>
                    <h3>Тон уважительный</h3>
                    <p>Даже в сложных тикетах пишем спокойно и по делу. Сервис запоминается не только скоростью, но и стилем ответа.</p>
                </article>
                <article class="cr-value">
                    <div class="cr-value__n">03</div>
                    <h3>Доводим до конца</h3>
                    <p>Открыл задачу - закрой с понятным статусом. Полуоткрытые хвосты ломают доверие быстрее долгого ответа.</p>
                </article>
            </div>
        </section>

        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">Кому будет комфортно</div>
                <h2 class="cr-block__title">Мы ищем не «универсальных солдат», а людей по задачам</h2>
                <p class="cr-block__sub">Ниже - ориентиры. Это не чек-лист идеального кандидата, а картина ожиданий.</p>
            </div>
            <div class="cr-perks">
                <article class="cr-perk">
                    <h3>Поддержка и модерация</h3>
                    <p>Умеешь читать между строк, сохранять тон и опираться на правила. Не боишься объёма однотипных кейсов и умеешь отделять срочное от шума.</p>
                </article>
                <article class="cr-perk">
                    <h3>Community и контент</h3>
                    <p>Пишешь по-человечески, чувствуешь ритм аудитории, не скатываешься в канцелярит. Можешь упаковать анонс так, чтобы его дочитали.</p>
                </article>
                <article class="cr-perk">
                    <h3>Кадры и QA</h3>
                    <p>Системность, аккуратность, уважение к чужому времени. В кадрах - к кандидатам. В QA - к пользователям, которые не должны ловить баг первыми.</p>
                </article>
            </div>
        </section>

        <section class="cr-block" id="depts">
            <div class="cr-block__head">
                <div class="cr-kicker">Направления</div>
                <h2 class="cr-block__title">Пять контуров, где можно усилить команду</h2>
                <p class="cr-block__sub">Выбери блок, чтобы сразу перейти к вакансиям направления.</p>
            </div>
            <div class="cr-dept-nav">
                <?php foreach ($jobsByDept as $dept => $list): ?>
                    <a class="cr-dept-nav__item" href="#dept-<?= e(md5($dept)) ?>">
                        <strong><?= e($dept) ?></strong>
                        <span><?= count($list) ?> вакансий</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">Что делает каждое направление</div>
                <h2 class="cr-block__title">Коротко о задачах контуров</h2>
            </div>
            <div class="cr-depts">
                <article class="cr-dept">
                    <div class="cr-dept__tag">Кадры</div>
                    <h3>Люди и онбординг</h3>
                    <p>Скрининг, интервью, ввод в процессы. Чтобы новичок не оставался один с доступами и правилами.</p>
                    <ul>
                        <li>Разбор входящих заявок</li>
                        <li>Онбординг и чек-листы</li>
                        <li>Порядок в статусах кандидатов</li>
                    </ul>
                </article>
                <article class="cr-dept">
                    <div class="cr-dept__tag">Модерация</div>
                    <h3>Правила и безопасность</h3>
                    <p>Объявления, жалобы, споры, паттерны нарушений. Решения должны быть повторяемыми и спокойными.</p>
                    <ul>
                        <li>Триаж репортов</li>
                        <li>Разбор спорных сделок</li>
                        <li>Единый стандарт решений</li>
                    </ul>
                </article>
                <article class="cr-dept">
                    <div class="cr-dept__tag">Тех. Поддержка</div>
                    <h3>Ответы пользователям</h3>
                    <p>Тикеты, доступы, оплаты, статусы. Ясный язык и навык эскалировать вовремя.</p>
                    <ul>
                        <li>Первая линия обращений</li>
                        <li>Платежные и аккаунтные кейсы</li>
                        <li>Контроль качества ответов</li>
                    </ul>
                </article>
                <article class="cr-dept">
                    <div class="cr-dept__tag">Комьюнити</div>
                    <h3>Тон и коммуникации</h3>
                    <p>Публичные каналы, контент, активности, справка. Голос площадки без «как бот».</p>
                    <ul>
                        <li>Контент и анонсы</li>
                        <li>Общение с аудиторией</li>
                        <li>Сбор обратной связи</li>
                    </ul>
                </article>
                <article class="cr-dept">
                    <div class="cr-dept__tag">Тестировщики</div>
                    <h3>Качество до релиза</h3>
                    <p>Сценарии, регресс, платежные пути, UI. Баг-репорт должен быть воспроизводимым.</p>
                    <ul>
                        <li>Смоук и регресс</li>
                        <li>UI и адаптив</li>
                        <li>Критичные флоу оплат</li>
                    </ul>
                </article>
                <article class="cr-dept">
                    <div class="cr-dept__tag">Рядом</div>
                    <h3>Продукт и сервис целиком</h3>
                    <p>Направления пересекаются: support кормит QA кейсами, community ловит тон, кадры усиливают смены.</p>
                    <ul>
                        <li>Общие стандарты общения</li>
                        <li>Эскалации без хаоса</li>
                        <li>Общий интерес к стабильности</li>
                    </ul>
                </article>
            </div>
        </section>

        <section class="cr-block" id="jobs">
            <div class="cr-block__head">
                <div class="cr-kicker">Вакансии</div>
                <h2 class="cr-block__title">Открытые позиции</h2>
                <p class="cr-block__sub">Нажми на карточку - откроется страница роли с описанием и полной формой отклика.</p>
            </div>

            <?php foreach ($jobsByDept as $dept => $list): ?>
                <div class="cr-dept-block" id="dept-<?= e(md5($dept)) ?>">
                    <div class="cr-dept-block__head">
                        <h3><?= e($dept) ?></h3>
                        <span><?= count($list) ?></span>
                    </div>
                    <div class="cr-job-grid">
                        <?php foreach ($list as $job): ?>
                            <a class="cr-job-card" href="/careers/jobs/<?= e($job['id']) ?>">
                                <div class="cr-job-card__top">
                                    <span class="cr-job-card__dept"><?= e($job['dept']) ?></span>
                                    <span class="cr-job-card__go">Подробнее</span>
                                </div>
                                <h4 class="cr-job-card__title"><?= e($job['title']) ?></h4>
                                <p class="cr-job-card__sum"><?= e($job['summary']) ?></p>
                                <div class="cr-job-card__meta">
                                    <span><?= e($job['type']) ?></span>
                                    <span><?= e($job['load']) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">Процесс</div>
                <h2 class="cr-block__title">Как проходит отбор</h2>
                <p class="cr-block__sub">Короткий и понятный путь. Без квестов ради квестов.</p>
            </div>
            <div class="cr-steps">
                <article class="cr-step">
                    <div class="cr-step__n">1</div>
                    <h3>Вакансия</h3>
                    <p>Открой роль, прочитай задачи и ожидания. Если откликается - заполни форму на странице.</p>
                </article>
                <article class="cr-step">
                    <div class="cr-step__n">2</div>
                    <h3>Скрининг</h3>
                    <p>Читаем вручную: адекватность, грамотность, релевантность, честный онлайн.</p>
                </article>
                <article class="cr-step">
                    <div class="cr-step__n">3</div>
                    <h3>Разговор</h3>
                    <p>Короткое интервью по задачам направления. Можно спросить про формат и нагрузку.</p>
                </article>
                <article class="cr-step">
                    <div class="cr-step__n">4</div>
                    <h3>Старт</h3>
                    <p>Онбординг, доступы, первые задачи рядом с наставником. С понятным статусом с первого дня.</p>
                </article>
            </div>
        </section>

        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">Практика</div>
                <h2 class="cr-block__title">Что обычно ждут на старте</h2>
            </div>
            <div class="cr-perks">
                <article class="cr-perk">
                    <h3>Удалёнка</h3>
                    <p>Работаешь из удобного места. Нужны стабильный интернет, мессенджер и готовность быть на связи в согласованные окна.</p>
                </article>
                <article class="cr-perk">
                    <h3>Гибкий график</h3>
                    <p>Смены и нагрузка зависят от направления. Важно не пропадать и предупреждать, если что-то меняется.</p>
                </article>
                <article class="cr-perk">
                    <h3>Обратная связь</h3>
                    <p>После старта разбираем сильные стороны и зоны роста. Без публичных унижений и «разбора полётов ради шоу».</p>
                </article>
            </div>
        </section>

        <section class="cr-block">
            <div class="cr-quote">
                <p>«Хороший ответ пользователю - это не шаблон из трёх строк. Это ясность, спокойствие и ощущение, что человеком занимаются.»</p>
                <span>Подход команды NULLMARKET к поддержке</span>
            </div>
        </section>

        <section class="cr-band">
            <h2>Готов усиливать площадку, а не просто «быть в чате»?</h2>
            <p>Выбери вакансию, заполни форму на её странице. Если отклик подойдёт по тону и опыту - напишем.</p>
            <a class="cr-btn cr-btn--primary" href="#jobs">К вакансиям</a>
        </section>

        <section class="cr-block">
            <div class="cr-block__head">
                <div class="cr-kicker">FAQ</div>
                <h2 class="cr-block__title">Частые вопросы</h2>
            </div>
            <div class="cr-faq">
                <details open>
                    <summary>Это работа на сайте или набор ради статуса?</summary>
                    <p>Это работа с живым продуктом: пользователи, сделки, контент, поддержка и развитие площадки. Статусные роли ради галочки мы не раздаём.</p>
                </details>
                <details>
                    <summary>Нужен ли опыт?</summary>
                    <p>Для части ролей достаточно сильной мотивации и грамотной коммуникации. Для сложных направлений опыт желателен - опиши его в заявке.</p>
                </details>
                <details>
                    <summary>Сколько ждать ответ?</summary>
                    <p>Заявки разбирают вручную. Если отклик подходит, напишем на контакт из формы. При большом потоке ответ может занять время.</p>
                </details>
                <details>
                    <summary>Можно ли совмещать с учёбой или другой работой?</summary>
                    <p>Да, если честно обозначаешь доступный онлайн. Главное - не пропадать в согласованные окна и доводить задачи.</p>
                </details>
                <details>
                    <summary>Что писать в заявке?</summary>
                    <p>Опыт, сильные стороны, сколько часов в неделю готов уделять, почему интересен NULLMARKET и выбран роль. Лучше одна конкретная заявка, чем пять шаблонных.</p>
                </details>
                <details>
                    <summary>Где почитать о компании?</summary>
                    <p>На странице <a href="/company">Компания</a> - хронология с 2024 года и то, как устроена работа сейчас.</p>
                </details>
            </div>
        </section>
    </div>
</main>
