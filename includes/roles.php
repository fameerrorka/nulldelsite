<?php
declare(strict_types=1);

/**
 * Иерархия администрации NULLMARKET (1-11)
 * key => [level, title, group_badge]
 */
function nm_roles_catalog(): array
{
 return [
 // 11 - Красная Администрация
 'founder' => [
 'level' => 11,
 'title' => 'Основатель',
 'access' => 'fd',
 'badge' => 'red_admin',
 ],
 'director' => [
 'level' => 11,
 'title' => 'Директор',
 'access' => 'fd',
 'badge' => 'red_admin',
 ],
 'spec_admin' => [
 'level' => 11,
 'title' => 'Спец. Администратор',
 'access' => 'full',
 'badge' => 'red_admin',
 ],

 // 10 - партнёрские (новые названия)
 'partner_ops' => [
 'level' => 10,
 'title' => 'Партнёр · Operations',
 'badge' => 'red_admin',
 ],
 'partner_community' => [
 'level' => 10,
 'title' => 'Партнёр · Community',
 'badge' => 'red_admin',
 ],
 'partner_support' => [
 'level' => 10,
 'title' => 'Партнёр · Support',
 'badge' => 'red_admin',
 ],
 'partner_media' => [
 'level' => 10,
 'title' => 'Партнёр · Media',
 'badge' => 'red_admin',
 ],

 // 9 - Тех. Администрация
 'tech_admin' => [
 'level' => 9,
 'title' => 'Тех. Администратор',
 'badge' => 'tech_admin',
 ],
 'developer' => [
 'level' => 9,
 'title' => 'Разработчик',
 'badge' => 'tech_admin',
 ],

 // 8 - Руководство
 'head_hr' => [
 'level' => 8,
 'title' => 'Руководитель Кадров',
 'badge' => 'company_lead',
 ],
 'head_moderation' => [
 'level' => 8,
 'title' => 'Руководитель Модерации',
 'badge' => 'company_lead',
 ],
 'head_support' => [
 'level' => 8,
 'title' => 'Руководитель Тех. Поддержки',
 'badge' => 'company_lead',
 ],
 'head_community' => [
 'level' => 8,
 'title' => 'Руководитель Комьюнити',
 'badge' => 'company_lead',
 ],

 // 7
 'deputy_hr' => [
 'level' => 7,
 'title' => 'Заместитель Руководителя Кадров',
 'badge' => 'company_lead',
 ],
 'deputy_moderation' => [
 'level' => 7,
 'title' => 'Заместитель Руководителя Модерации',
 'badge' => 'company_lead',
 ],
 'deputy_support' => [
 'level' => 7,
 'title' => 'Заместитель Руководителя Тех. Поддержки',
 'badge' => 'company_lead',
 ],
 'deputy_community' => [
 'level' => 7,
 'title' => 'Заместитель Руководителя Комьюнити',
 'badge' => 'company_lead',
 ],

 // 6
 'curator' => [
 'level' => 6,
 'title' => 'Куратор',
 'badge' => 'curator',
 ],

 // 5 - Старший Администратор
 'media_admin' => [
 'level' => 5,
 'title' => 'Медиа Администратор',
 'badge' => 'senior_admin',
 ],
 'gs_events' => [
 'level' => 5,
 'title' => 'ГС Мероприятий',
 'badge' => 'senior_admin',
 ],
 'gs_amnesty' => [
 'level' => 5,
 'title' => 'ГС Амнистий',
 'badge' => 'senior_admin',
 ],
 'gs_complaints' => [
 'level' => 5,
 'title' => 'ГС Жалоб',
 'badge' => 'senior_admin',
 ],
 'gs_tech' => [
 'level' => 5,
 'title' => 'ГС Тех. Раздела',
 'badge' => 'senior_admin',
 ],

 // 4 - Администратор
 'zgs_events' => [
 'level' => 4,
 'title' => 'ЗГС Мероприятий',
 'badge' => 'admin',
 ],
 'zgs_amnesty' => [
 'level' => 4,
 'title' => 'ЗГС Амнистий',
 'badge' => 'admin',
 ],
 'zgs_tech' => [
 'level' => 4,
 'title' => 'ЗГС Тех. Раздела',
 'badge' => 'admin',
 ],
 'zgs_complaints' => [
 'level' => 4,
 'title' => 'ЗГС Жалоб',
 'badge' => 'admin',
 ],

 // 3 - Мл. Администратор
 'junior_supervisor' => [
 'level' => 3,
 'title' => 'Следящий За Младшим Составом',
 'badge' => 'junior_admin',
 ],

 // 2 - Хелпер (старшие сотрудники)
 'senior_support' => [
 'level' => 2,
 'title' => 'Ст. Сотрудник Тех. Поддержки',
 'badge' => 'helper',
 ],
 'senior_moderator' => [
 'level' => 2,
 'title' => 'Ст. Модератор',
 'badge' => 'helper',
 ],
 'senior_community' => [
 'level' => 2,
 'title' => 'Ст. Сотрудник Комьюнити',
 'badge' => 'helper',
 ],
 'senior_hr' => [
 'level' => 2,
 'title' => 'Ст. Сотрудник Кадров',
 'badge' => 'helper',
 ],

 // 1 - Хелпер
 'support_agent' => [
 'level' => 1,
 'title' => 'Сотрудник Тех. Поддержки',
 'badge' => 'helper',
 ],
 'moderator' => [
 'level' => 1,
 'title' => 'Модератор',
 'badge' => 'helper',
 ],
 'community_agent' => [
 'level' => 1,
 'title' => 'Сотрудник Комьюнити',
 'badge' => 'helper',
 ],
 'hr_agent' => [
 'level' => 1,
 'title' => 'Сотрудник Кадров',
 'badge' => 'helper',
 ],
 'tester' => [
 'level' => 1,
 'title' => 'Тестировщик',
 'badge' => 'helper',
 ],
 ];
}

function nm_badge_meta(): array
{
 return [
 'red_admin' => [
 'label' => 'Красная Администрация',
 'class' => 'nm-rank nm-rank--red',
 ],
 'tech_admin' => [
 'label' => 'Тех. Администрация',
 'class' => 'nm-rank nm-rank--tech',
 ],
 'company_lead' => [
 'label' => 'Руководство компании',
 'class' => 'nm-rank nm-rank--lead',
 ],
 'curator' => [
 'label' => 'Куратор',
 'class' => 'nm-rank nm-rank--curator',
 ],
 'senior_admin' => [
 'label' => 'Старший Администратор',
 'class' => 'nm-rank nm-rank--senior',
 ],
 'admin' => [
 'label' => 'Администратор',
 'class' => 'nm-rank nm-rank--admin',
 ],
 'junior_admin' => [
 'label' => 'Мл. Администратор',
 'class' => 'nm-rank nm-rank--junior',
 ],
 'helper' => [
 'label' => 'Хелпер',
 'class' => 'nm-rank nm-rank--helper',
 ],
 ];
}

function nm_role_info(?string $roleKey): ?array
{
 if (!$roleKey) {
 return null;
 }
 $cat = nm_roles_catalog();
 return $cat[$roleKey] ?? null;
}

function nm_user_admin_level(array $user): int
{
 if (isset($user['admin_level'])) {
 return max(0, (int)$user['admin_level']);
 }
 $info = nm_role_info($user['admin_role'] ?? ($user['role'] ?? null));
 return $info ? (int)$info['level'] : 0;
}

function nm_user_rank_badge(array $user): ?array
{
 $level = nm_user_admin_level($user);
 if ($level <= 0) {
 return null;
 }
 $badgeKey = match (true) {
 $level >= 10 => 'red_admin',
 $level === 9 => 'tech_admin',
 $level >= 7 => 'company_lead',
 $level === 6 => 'curator',
 $level === 5 => 'senior_admin',
 $level === 4 => 'admin',
 $level === 3 => 'junior_admin',
 default => 'helper',
 };
 $meta = nm_badge_meta()[$badgeKey];
 $info = nm_role_info($user['admin_role'] ?? null);
 return [
 'key' => $badgeKey,
 'label' => $meta['label'],
 'class' => $meta['class'],
 'level' => $level,
 'title' => $info['title'] ?? ('LVL ' . $level),
 ];
}

function nm_roles_by_level(): array
{
 $out = [];
 foreach (nm_roles_catalog() as $key => $row) {
 $lvl = (int)$row['level'];
 $out[$lvl][] = ['key' => $key] + $row;
 }
 krsort($out);
 return $out;
}

function nm_require_admin_level(int $min, ?array $user): void
{
 if (!$user || nm_user_admin_level($user) < $min) {
 http_response_code(403);
 $pageTitle = 'Нет доступа';
 require dirname(__DIR__) . '/includes/header.php';
 echo '<main class="auth"><div class="auth__panel"><h1 class="auth__title">Нет доступа</h1><p class="auth__sub">Нужен уровень администрации ' . (int)$min . '+.</p><p class="auth__foot"><a href="/">На главную</a></p></div></main>';
 require dirname(__DIR__) . '/includes/footer.php';
 exit;
 }
}


function nm_render_rank_badge(?array $badge, string $size = '', bool $showLevel = false): string
{
 if (!$badge) {
 return '';
 }
 // единый размер: без --lg / --sm визуального разброса
 $cls = trim((string)($badge['class'] ?? 'nm-rank'));
 $label = htmlspecialchars((string)($badge['label'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $lvl = (int)($badge['level'] ?? 0);
 // по умолчанию LVL не пишем на плашке группы (Красная Администрация - без · 11 LVL)
 $lvlHtml = ($showLevel && $lvl > 0)
 ? '<span class="nm-rank__lvl">' . $lvl . '</span>'
 : '';
 return '<span class="' . htmlspecialchars($cls, ENT_QUOTES) . '">'
 . '<span class="nm-rank__dot" aria-hidden="true"></span>'
 . '<span class="nm-rank__text">' . $label . '</span>'
 . $lvlHtml
 . '</span>';
}

