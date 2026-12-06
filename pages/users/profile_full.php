<?php
declare(strict_types=1);

foreach ([
 __DIR__ . '/includes/nm_hierarchy_roles.php',
 __DIR__ . '/nm_hierarchy_roles.php',
 __DIR__ . '/../includes/nm_hierarchy_roles.php',
 __DIR__ . '/../nm_hierarchy_roles.php',
] as $__hr) {
 if (is_file($__hr)) { require_once $__hr; break; }
}

foreach ([
 __DIR__ . '/includes/nm_profile_badges.php',
 __DIR__ . '/../includes/nm_profile_badges.php',
 __DIR__ . '/nm_profile_badges.php',
] as $__pb) {
 if (is_file($__pb)) { require_once $__pb; break; }
}

$publicId = '';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
$path = rtrim($path, '/');

if (preg_match('#^/users/([A-Za-z0-9]+)$#', $path, $m)) {
 $identifier = $m[1];
 try {
 if (preg_match('/^\d{8}$/', $identifier)) {
 $publicId = $identifier;
 } else {
 $stmt = $pdo->prepare('SELECT public_id FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([(int)$identifier]);
 $found = $stmt->fetchColumn();
 if ($found) $publicId = (string)$found;
 }
 } catch (Throwable $e) {}
}

if ($publicId === '' && !empty($GLOBALS['route_public_id']) && preg_match('/^\d{8}$/', (string)$GLOBALS['route_public_id'])) {
 $publicId = (string)$GLOBALS['route_public_id'];
}

if ($publicId === '' && !empty($GLOBALS['route_id']) && preg_match('/^\d{1,7}$/', (string)$GLOBALS['route_id'])) {
 try {
 $stmt = $pdo->prepare('SELECT public_id FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([(int)$GLOBALS['route_id']]);
 $found = $stmt->fetchColumn();
 if ($found) $publicId = (string)$found;
 } catch (Throwable $e) {}
}

if ($publicId === '') {
 http_response_code(404);
 $pageTitle = 'NULLMARKET // Профиль не найден';
 $activeNav = '';
 require __DIR__ . '/../header.php';
 ?>
 <section class="hero">
 <div class="badge">Ошибка 404</div>
 <h1><span>Пользователь</span><br><span class="outline">не</span><br><span class="accent">найден</span></h1>
 <p>Пользователя с таким ID не существует.</p>
 <div class="hero-actions">
 <a href="/" class="btn-primary">На главную</a>
 <a href="/users/list" class="btn-outline">Все пользователи</a>
 </div>
 </section>
 <?php
 require __DIR__ . '/../footer.php';
 exit;
}

$profile = nm_user_by_public_id($pdo, $publicId);

if (!$profile) {
 http_response_code(404);
 $pageTitle = 'NULLMARKET // Профиль не найден';
 $activeNav = '';
 require __DIR__ . '/../header.php';
 ?>
 <section class="hero">
 <div class="badge">Ошибка 404</div>
 <h1><span>Пользователь</span><br><span class="outline">не</span><br><span class="accent">найден</span></h1>
 <p>Пользователя с таким ID не существует.</p>
 <div class="hero-actions">
 <a href="/" class="btn-primary">На главную</a>
 <a href="/users/list" class="btn-outline">Все пользователи</a>
 </div>
 </section>
 <?php
 require __DIR__ . '/../footer.php';
 exit;
}

$viewer = current_user($pdo);
$isOwner = $viewer && (int)$viewer['id'] === (int)$profile['id'];
$grantedProfileBadges = function_exists('nm_profile_badges_of_user') ? nm_profile_badges_of_user($pdo, (int)$profile['id']) : [];

$custRoleCode = '';
$custRoleInfo = null;
try {
 try { $pdo->exec("ALTER TABLE users ADD COLUMN cust_role VARCHAR(64) NULL DEFAULT NULL"); } catch (Throwable $e) {}
 $stmt = $pdo->prepare('SELECT cust_role FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([(int)$profile['id']]);
 $custRoleCode = mb_strtolower(trim((string)($stmt->fetchColumn() ?: '')), 'UTF-8');
 if ($custRoleCode !== '' && $custRoleCode !== 'none') {
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS qq_custom_roles (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(64) NOT NULL,
 label VARCHAR(120) NOT NULL,
 color VARCHAR(32) NOT NULL DEFAULT '#94a3b8',
 gradient VARCHAR(255) NOT NULL DEFAULT 'linear-gradient(135deg,#64748b,#475569)',
 rank_val INT NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_qq_role_code (code)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 $stR = $pdo->prepare(
 'SELECT label, color, gradient FROM qq_custom_roles WHERE code = ? AND is_active = 1 LIMIT 1'
 );
 $stR->execute([$custRoleCode]);
 $rowR = $stR->fetch(PDO::FETCH_ASSOC);
 if ($rowR) {
 $custRoleInfo = [
 'label' => (string)$rowR['label'],
 'color' => (string)($rowR['color'] ?: '#94a3b8'),
 'gradient' => (string)($rowR['gradient'] ?: 'linear-gradient(135deg,#64748b,#475569)'),
 ];
 }
 }
} catch (Throwable $e) {
 $custRoleCode = '';
 $custRoleInfo = null;
}

foreach ([
 'ALTER TABLE users ADD COLUMN profile_badge VARCHAR(128) NULL DEFAULT NULL',
 'ALTER TABLE users ADD COLUMN profile_badge_asset VARCHAR(512) NULL DEFAULT NULL',
] as $sql) {
 try { $pdo->exec($sql); } catch (Throwable $e) {}
}

try {
 $stmt = $pdo->prepare(
 'SELECT avatar, avatar_updated_at, avatar_decoration, avatar_decoration_asset,
 profile_badge, profile_badge_asset
 FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([(int)$profile['id']]);
 $av = $stmt->fetch();
 if ($av) {
 if (empty($profile['avatar'])) {
 $profile['avatar'] = $av['avatar'] ?? null;
 $profile['avatar_updated_at'] = $av['avatar_updated_at'] ?? null;
 }
 $profile['avatar_decoration'] = $av['avatar_decoration'] ?? null;
 $profile['avatar_decoration_asset'] = $av['avatar_decoration_asset'] ?? null;
 $profile['profile_badge'] = $av['profile_badge'] ?? null;
 $profile['profile_badge_asset'] = $av['profile_badge_asset'] ?? null;
 }
} catch (Throwable $e) {}

$username = (string)$profile['username'];
$badge = (string)($profile['badge'] ?? 'user');
$premiumRole = (string)($profile['premium_role'] ?? '');
$joinedAt = !empty($profile['created_at']) ? date('d.m.Y', strtotime((string)$profile['created_at'])) : ' - ';

$ageBadge = null;
$ageYears = 0;
$ageBadgeList = [
 1 => ['name' => 'Зернышко', 'file' => 'year_1.svg', 'rarity' => 'Обычный'],
 2 => ['name' => 'Росток', 'file' => 'year_2.svg', 'rarity' => 'Обычный'],
 3 => ['name' => 'Молодое дерево', 'file' => 'year_3.svg', 'rarity' => 'Необычный'],
 4 => ['name' => 'Бутон', 'file' => 'year_4.svg', 'rarity' => 'Необычный'],
 5 => ['name' => 'Цветок', 'file' => 'year_5.svg', 'rarity' => 'Редкий'],
 6 => ['name' => 'Секвоя', 'file' => 'year_6.svg', 'rarity' => 'Редкий'],
 7 => ['name' => 'Гигантская секвоя', 'file' => 'year_7.svg', 'rarity' => 'Эпический'],
 8 => ['name' => 'Сосна остистая', 'file' => 'year_8.svg', 'rarity' => 'Эпический'],
 9 => ['name' => 'Строматолит', 'file' => 'year_9.svg', 'rarity' => 'Легендарный'],
 10 => ['name' => 'Ископаемое', 'file' => 'year_10.svg', 'rarity' => 'Мифический'],
];
$ageTierDates = [];
try {
 $createdRaw = (string)($profile['created_at'] ?? '');
 if ($createdRaw !== '') {
 $createdTs = strtotime($createdRaw);
 if ($createdTs !== false && $createdTs > 0) {
 $now = new DateTimeImmutable('now');
 $createdDt = (new DateTimeImmutable('@' . $createdTs))->setTimezone($now->getTimezone());
 $diff = $createdDt->diff($now);
 $ageYears = max(0, (int)$diff->y);
 for ($tYear = 1; $tYear <= 10; $tYear++) {
 $unlockDt = $createdDt->modify('+' . $tYear . ' years');
 $ageTierDates[$tYear] = $unlockDt->format('d.m.Y');
 }
 if ($ageYears >= 1) {
 $tier = min(10, $ageYears);
 $meta = $ageBadgeList[$tier];
 $ageBadge = [
 'years' => $ageYears,
 'tier' => $tier,
 'name' => $meta['name'],
 'file' => $meta['file'],
 'url' => '/assets/age_badges/' . $meta['file'],
 'rarity' => $meta['rarity'],
 'since' => $ageTierDates[$tier] ?? $createdDt->format('d.m.Y'),
 'registered' => $createdDt->format('d.m.Y'),
 'label_years' => $ageYears >= 10
 ? 'От 10 лет'
 : ($ageYears === 1 ? '1 год' : ($ageYears >= 2 && $ageYears <= 4 ? $ageYears . ' года' : $ageYears . ' лет')),
 ];
 }
 }
 }
} catch (Throwable $e) {
 $ageBadge = null;
 $ageYears = 0;
 $ageTierDates = [];
}

$initials = mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8');
if (mb_strlen($username, 'UTF-8') > 1) {
 $initials .= mb_strtoupper(mb_substr($username, 1, 1, 'UTF-8'), 'UTF-8');
}


if (!function_exists('nm_profile_media_url')) {
 function nm_profile_media_url(?string $raw): string {
 $raw = trim((string)$raw);
 if ($raw === '') return '';
 if (preg_match('#^(https?:)?//#i', $raw) || str_starts_with($raw, 'data:')) {
 if (str_starts_with($raw, '//')) return 'https:' . $raw;
 return $raw;
 }
 $raw = str_replace('\\\\', '/', $raw);
 if (str_starts_with($raw, '/')) return $raw;
 // relative paths
 if (str_starts_with($raw, 'uploads/') || str_starts_with($raw, 'assets/')) {
 return '/' . ltrim($raw, '/');
 }
 // bare filename → avatars
 if (!str_contains($raw, '/')) {
 return '/uploads/avatars/' . rawurlencode($raw);
 }
 return '/' . ltrim($raw, '/');
 }
}

$avatarUrl = '';
if (!empty($profile['avatar'])) {
 $rawAv = trim((string)$profile['avatar']);
 if (preg_match('#^(https?:)?//#i', $rawAv) || str_starts_with($rawAv, 'data:')) {
 $avatarUrl = $rawAv;
 } elseif (str_starts_with($rawAv, '/uploads/') || str_starts_with($rawAv, '/assets/')) {
 $avatarUrl = $rawAv;
 } elseif (str_starts_with($rawAv, 'uploads/')) {
 $avatarUrl = '/' . ltrim($rawAv, '/');
 } else {
 $avatarFile = basename($rawAv);
 $avatarUrl = '/uploads/avatars/' . rawurlencode($avatarFile);
 if ($avatarFile !== $rawAv && str_contains($rawAv, '/')) {
 $avatarUrl = '/' . ltrim(str_replace('\\', '/', $rawAv), '/');
 if (!str_starts_with($avatarUrl, '/uploads') && !str_starts_with($avatarUrl, '/assets')) {
 $avatarUrl = '/uploads/avatars/' . rawurlencode($avatarFile);
 }
 }
 }
 if (!empty($profile['avatar_updated_at']) && !str_contains($avatarUrl, '?')) {
 $avatarUrl .= '?v=' . urlencode((string)strtotime((string)$profile['avatar_updated_at']));
 }
}
if ($avatarUrl !== '' && function_exists('nm_profile_media_url')) {
 $base = $avatarUrl;
 $q = '';
 if (str_contains($avatarUrl, '?')) {
 [$base, $qs] = explode('?', $avatarUrl, 2);
 $q = '?' . $qs;
 }
 $avatarUrl = nm_profile_media_url($base) . $q;
}


$decorationUrl = '';
if (!empty($profile['avatar_decoration_asset'])) {
 $decorationUrl = function_exists('nm_profile_media_url')
 ? nm_profile_media_url((string)$profile['avatar_decoration_asset'])
 : (string)$profile['avatar_decoration_asset'];
}

if ($decorationUrl === '') {
 try {
 $stF = $pdo->prepare('SELECT qq_frame, avatar_decoration, avatar_decoration_asset FROM users WHERE id = ? LIMIT 1');
 $stF->execute([(int)$profile['id']]);
 $fr = $stF->fetch(PDO::FETCH_ASSOC) ?: [];
 if (!empty($fr['avatar_decoration_asset'])) {
 $decorationUrl = function_exists('nm_profile_media_url')
 ? nm_profile_media_url((string)$fr['avatar_decoration_asset'])
 : (string)$fr['avatar_decoration_asset'];
 $profile['avatar_decoration'] = $fr['avatar_decoration'] ?? $profile['avatar_decoration'] ?? null;
 $profile['avatar_decoration_asset'] = $fr['avatar_decoration_asset'];
 }
 $code = trim((string)($fr['qq_frame'] ?? $fr['avatar_decoration'] ?? $profile['avatar_decoration'] ?? ''));
 if ($decorationUrl === '' && $code !== '') {
 $asset = '';
 if (function_exists('qq_frame_asset')) {
 $asset = (string)qq_frame_asset($code);
 } elseif (function_exists('qq_frames')) {
 $asset = (string)((qq_frames()[$code]['asset'] ?? ''));
 }
 if ($asset === '') {
 $asset = 'https://discordshop.ru/images/' . rawurlencode($code) . '.png';
 }
 if ($asset !== '') {
 $decorationUrl = function_exists('nm_profile_media_url') ? nm_profile_media_url($asset) : $asset;
 $profile['avatar_decoration'] = $code;
 $profile['avatar_decoration_asset'] = $asset;
 try {
 $pdo->prepare(
 'UPDATE users SET avatar_decoration = ?, avatar_decoration_asset = ? WHERE id = ?'
 )->execute([$code, $asset, (int)$profile['id']]);
 } catch (Throwable $e) {}
 }
 }
 } catch (Throwable $e) {}
}

if ($decorationUrl !== '' && function_exists('nm_profile_media_url')) {
 $decorationUrl = nm_profile_media_url($decorationUrl);
} elseif ($decorationUrl !== '' && !preg_match('#^(https?:)?//#i', $decorationUrl) && !str_starts_with($decorationUrl, 'data:') && !str_starts_with($decorationUrl, '/')) {
 $decorationUrl = '/' . ltrim(str_replace('\\', '/', $decorationUrl), '/');
}

$badgeUrl = '';
if (!empty($profile['profile_badge_asset'])) {
 $rawBg = trim((string)$profile['profile_badge_asset']);
 $badgeUrl = function_exists('nm_profile_media_url') ? nm_profile_media_url($rawBg) : (
 (preg_match('#^(https?:)?//#i', $rawBg) || str_starts_with($rawBg, 'data:') || str_starts_with($rawBg, '/'))
 ? $rawBg
 : ('/' . ltrim(str_replace('\\', '/', $rawBg), '/'))
 );
}

$badgeKey = mb_strtolower($badge, 'UTF-8');
$roleInfo = [
 'label' => (function_exists('nm_profile_role_label') ? nm_profile_role_label($badgeKey) : nm_role_label($badgeKey)),
 'class' => nm_role_class($badgeKey),
];

/* System → NullMarket: без админ-плашек/рамок, только «Официально» */
$isNullBotProfile = function_exists('nm_is_nullbot_account')
 ? nm_is_nullbot_account($username, (int)($profile['id'] ?? 0), (string)($profile['public_id'] ?? $publicId ?? ''))
 : (in_array(mb_strtolower(trim((string)$username), 'UTF-8'), ['nullbot', 'null_bot'], true));
$isOfficialSystem = false;
if (!$isNullBotProfile) {
 $isOfficialSystem = function_exists('nm_is_system_account')
 ? nm_is_system_account($username, $badgeKey)
 : (in_array(mb_strtolower(trim((string)$username), 'UTF-8'), ['system', 'nullmarket'], true));
}
if ($isNullBotProfile) {
 $isStaffRole = false;
 // свой ник NullBot, роль «Бот», без плашки Официально
 if (function_exists('nm_role_label')) {
 $roleInfo = ['label' => nm_role_label('bot'), 'class' => 'bot'];
 }
}
if ($isOfficialSystem) {
 $username = function_exists('nm_display_username') ? nm_display_username($username, $badgeKey) : 'NullMarket';
 $roleInfo = ['label' => 'Официально', 'class' => 'official'];
 $badgeKey = 'system';
 $decorationUrl = '';
 $badgeUrl = '';
 $profile['qq_frame'] = null;
 $profile['avatar_decoration'] = null;
 $profile['avatar_decoration_asset'] = null;
 $profile['profile_badge'] = null;
 $profile['profile_badge_asset'] = null;
 $profileTitle = '';
 $profileTitleNum = 0;
 $custRoleInfo = null;
 $isStaffRole = false;
 $premiumInfo = null;
 $premiumRole = '';
 $ageBadge = null;
 $ageYears = 0;
 $grantedProfileBadges = [];
 $profileMedals = [];
 $verificationInfo = null;
 $verificationId = 0;
 // статус без «особых» режимов - просто онлайн/оффлайн точка без подписи медалей
 if (function_exists('nm_presence_statuses')) {
 $presenceCode = 'online';
 $presenceMeta = nm_presence_statuses()['online'] ?? ['label' => 'Онлайн', 'color' => '#23a55a', 'icon' => ''];
 $presenceLabel = (string)$presenceMeta['label'];
 $presenceColor = (string)$presenceMeta['color'];
 $presenceIcon = '';
 }
}

$roleStaffKeys = [
 'junior_tester','junior_community_tester','tester','active_tester','community_tester',
 'senior_tester','senior_community_tester','advanced_tester',
 'super_tester','super_community_tester','ultra_tester','ultra_community_tester',
 'support_trainee','tech_support','pro_support',
 'smm_manager','pr_manager','senior_pr_manager',
 'content_moderator','content_label_moderator','senior_content_moderator','senior_content_label_moderator',
 'recruiter','recruiting_specialist','idea_manager','project_manager',
 'partner_sales_specialist','partner_manager',
 'usb_employee','senior_usb_employee','community_manager','client_manager',
 'deputy_head_sales','deputy_head_dev','deputy_head_hr',
 'head_tech_support','head_moderation','head_testers','head_management','head_hr','head_dev','head_sales',
 'head_marketing','head_analytics','head_community','head_legal','head_finance','head_content','head_partner_sales',
 'board_of_directors','acting_gen_dir','gen_dir','owner',
 'developer','lead_developer','tech_admin','security_specialist',
];
$isStaffRole = in_array($badgeKey, $roleStaffKeys, true)
 || (function_exists('nm_admin_level') && nm_admin_level($badgeKey) >= 1)
 || in_array($badgeKey, ['founder','director','spec_admin','tech_admin','developer','curator','media_admin','system','bot'], true);

$extraBadgeList = [
 ['id' => 'staff', 'name' => 'Сотрудник', 'file' => 'badge_staff.svg', 'rarity' => 'Служебный', 'desc' => 'Значок сотрудника NULLMARKET.', 'unlock' => 'staff'],
];
$extraOwned = [
 'staff' => !empty($isStaffRole),
];

if ($isStaffRole) {
 $roleDesc = $roleInfo['label'] . ' - сотрудник NULLMARKET.';
} elseif ($badgeKey === 'user' || $badgeKey === '') {
 $roleDesc = 'Пользователь платформы NULLMARKET.';
} else {
 $roleDesc = $roleInfo['label'] . ' на NULLMARKET.';
}

$reviews = [];
$ratingSum = 0;
$ratingCount = 0;
$ratingAvg = 0.0;
$ratingDist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

try {
 $stmt = $pdo->prepare(
 'SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_rating
 FROM reviews WHERE to_user_id = ?'
 );
 $stmt->execute([(int)$profile['id']]);
 $row = $stmt->fetch() ?: [];
 $ratingCount = (int)($row['cnt'] ?? 0);
 $ratingAvg = $ratingCount > 0 ? round((float)$row['avg_rating'], 1) : 0.0;

 $stmt = $pdo->prepare(
 'SELECT rating, COUNT(*) AS c FROM reviews WHERE to_user_id = ? GROUP BY rating'
 );
 $stmt->execute([(int)$profile['id']]);
 foreach (($stmt->fetchAll() ?: []) as $rd) {
 $star = max(1, min(5, (int)$rd['rating']));
 $ratingDist[$star] = (int)$rd['c'];
 $ratingSum += $star * (int)$rd['c'];
 }

 $stmt = $pdo->prepare(
 'SELECT r.rating, r.text, r.created_at,
 u.username AS author, u.public_id AS author_public_id
 FROM reviews r
 JOIN users u ON u.id = r.from_user_id
 WHERE r.to_user_id = ?
 ORDER BY r.created_at DESC
 LIMIT 30'
 );
 $stmt->execute([(int)$profile['id']]);
 foreach (($stmt->fetchAll() ?: []) as $r) {
 $reviews[] = [
 'author' => (string)$r['author'],
 'author_public_id' => (string)$r['author_public_id'],
 'rating' => (int)$r['rating'],
 'date' => date('d.m.Y', strtotime((string)$r['created_at'])),
 'text' => (string)($r['text'] ?? ''),
 ];
 }
} catch (Throwable $e) {
 $reviews = [];
}

$premiumMap = [
 'STANDARD' => ['label' => 'STANDARD', 'class' => 'standard', 'rarity' => 'Обычная', 'color' => '#8a8a8e'],
 'PREMIUM' => ['label' => 'PREMIUM', 'class' => 'premium', 'rarity' => 'Редкая', 'color' => '#60a5fa'],
 'CORPORATE' => ['label' => 'CORPORATE', 'class' => 'corporate', 'rarity' => 'Повышенной Редкости', 'color' => '#34d399'],
 'ENTERPRISE' => ['label' => 'ENTERPRISE', 'class' => 'enterprise', 'rarity' => 'Эпическая', 'color' => '#c084fc'],
 'SOVEREIGN' => ['label' => 'SOVEREIGN', 'class' => 'sovereign', 'rarity' => 'Легендарная', 'color' => '#fbbf24'],
 'VOID' => ['label' => 'VOID', 'class' => 'void', 'rarity' => 'Мифриловая', 'color' => '#a855f7'],
 'NULL' => ['label' => 'NULL', 'class' => 'null', 'rarity' => 'Мифическая', 'color' => '#ff4444'],
];
$premiumInfo = $premiumMap[strtoupper($premiumRole)] ?? null;

$verificationMap = [
 1 => ['title' => 'Подтверждённый аккаунт', 'short' => 'Подтверждён', 'color' => 'gray', 'icon_file' => 'ver1.png', 'description' => 'Базовое подтверждение личности.'],
 2 => ['title' => 'Бизнес-аккаунт', 'short' => 'Бизнес', 'color' => 'blue', 'icon_file' => 'ver2.png', 'description' => 'Официальный бизнес-профиль.'],
 3 => ['title' => 'Медиа-партнёр', 'short' => 'Медиа', 'color' => 'green', 'icon_file' => 'ver3.png', 'description' => 'Партнёр платформы.'],
 4 => ['title' => 'Амбассадор', 'short' => 'Амбассадор', 'color' => 'red', 'icon_file' => 'ver4.png', 'description' => 'Амбассадор NULLMARKET.'],
 5 => ['title' => 'Медиа-партнёр PRO', 'short' => 'Медиа PRO', 'color' => 'purple', 'icon_file' => 'ver5.png', 'description' => 'Медиа PRO.'],
 6 => ['title' => 'Начинающий продавец', 'short' => 'Начинающий', 'color' => 'gray', 'icon_file' => 'ver6.png', 'description' => 'Начинающий продавец.'],
 7 => ['title' => 'Опытный продавец', 'short' => 'Опытный', 'color' => 'green', 'icon_file' => 'ver7.png', 'description' => 'Опытный продавец.'],
 8 => ['title' => 'Топ-продавец', 'short' => 'Топ', 'color' => 'blue', 'icon_file' => 'ver8.png', 'description' => 'Топ-продавец.'],
 9 => ['title' => 'Золотой продавец', 'short' => 'Золото', 'color' => 'gold', 'icon_file' => 'ver9.png', 'description' => 'Золотой продавец.'],
 10 => ['title' => 'Платиновый продавец', 'short' => 'Платина', 'color' => 'purple', 'icon_file' => 'ver10.png', 'description' => 'Платиновый продавец.'],
 11 => ['title' => 'Кибер-защитник', 'short' => 'Кибер-защитник','color' => 'green', 'icon_file' => 'ver11.png', 'description' => 'Кибер-защитник.'],
 12 => ['title' => 'NULL Fest Участник', 'short' => 'NULL Fest', 'color' => 'purple', 'icon_file' => 'ver12.png', 'description' => 'NULL Fest.'],
 13 => ['title' => 'Ранний сторонник', 'short' => 'Ранний', 'color' => 'amber', 'icon_file' => 'ver13.png', 'description' => 'Ранний сторонник.'],
 14 => ['title' => 'Выпускник модераторской программы', 'short' => 'Модератор', 'color' => 'burgundy', 'icon_file' => 'ver14.png', 'description' => 'Модератор.'],
 15 => ['title' => 'Контрибьютор', 'short' => 'Контрибьютор', 'color' => 'blue', 'icon_file' => 'ver15.png', 'description' => 'Контрибьютор.'],
 16 => ['title' => 'Системный Аккаунт', 'short' => 'Система', 'color' => 'teal', 'icon_file' => 'ver16.png', 'description' => 'Система.'],
 17 => ['title' => 'Главный Тестировщик', 'short' => 'Главный тестер','color' => 'purple', 'icon_file' => 'ver17.png', 'description' => 'Главный тестер.'],
 18 => ['title' => 'Мастер Модерации', 'short' => 'Мастер модерации','color' => 'red', 'icon_file' => 'ver18.png', 'description' => 'Мастер модерации.'],
 19 => ['title' => 'Легенда NULLMARKET', 'short' => 'Легенда', 'color' => 'owner', 'icon_file' => 'ver19.png', 'description' => 'Легенда.'],
 20 => ['title' => 'Владелец NULLMARKET', 'short' => 'Владелец', 'color' => 'owner', 'icon_file' => 'ver20.png', 'description' => 'Владелец.'],
 21 => ['title' => 'Технический администратор','short' => 'Тех. админ', 'color' => 'teal', 'icon_file' => 'ver21.png', 'description' => 'Тех. админ.'],
 22 => ['title' => 'Системный оператор', 'short' => 'Оператор', 'color' => 'teal', 'icon_file' => 'ver22.png', 'description' => 'Оператор.'],
];

$verificationId = 0;
try {
 $stmt = $pdo->prepare(
 'SELECT `level` FROM `user_verifications`
 WHERE `user_id` = ?
 ORDER BY `created_at` DESC, `id` DESC
 LIMIT 1'
 );
 $stmt->execute([(int)$profile['id']]);
 $verificationId = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
 $verificationId = 0;
}
$verificationInfo = $verificationMap[$verificationId] ?? null;

$profileMedals = [];
try {
 $pdo->exec(
 'CREATE TABLE IF NOT EXISTS user_medals (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 medal_id VARCHAR(64) NOT NULL,
 medal_name VARCHAR(128) NULL,
 medal_color VARCHAR(32) NULL,
 medal_rarity VARCHAR(32) NULL,
 medal_how VARCHAR(255) NULL,
 medal_desc VARCHAR(512) NULL,
 medal_shape VARCHAR(32) NULL,
 is_main TINYINT(1) NOT NULL DEFAULT 0,
 awarded_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_user_medal (user_id, medal_id),
 KEY idx_user (user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
 );
} catch (Throwable $e) {}
try {
 $stmt = $pdo->prepare(
 'SELECT medal_id, medal_name, medal_color, medal_rarity, medal_how, medal_desc, medal_shape, is_main
 FROM user_medals WHERE user_id = ?
 ORDER BY is_main DESC, created_at ASC
 LIMIT 5'
 );
 $stmt->execute([(int)$profile['id']]);
 $profileMedals = $stmt->fetchAll() ?: [];
} catch (Throwable $e) {
 $profileMedals = [];
}

$profileTitle = '';
$profileTitleNum = 0;
$profileTitleRarity = 'common';
$titleRarityColors = [
 'common' => '#94a3b8',
 'rare' => '#60a5fa',
 'epic' => '#c084fc',
 'legendary' => '#fbbf24',
 'mythic' => '#f43f5e',
];
try {
 foreach ([
 'ALTER TABLE users ADD COLUMN profile_title VARCHAR(128) NULL DEFAULT NULL',
 'ALTER TABLE users ADD COLUMN profile_title_num INT NULL DEFAULT NULL',
 'ALTER TABLE users ADD COLUMN profile_title_id VARCHAR(128) NULL DEFAULT NULL',
 'ALTER TABLE users ADD COLUMN profile_title_rarity VARCHAR(32) NULL DEFAULT NULL',
 
 'ALTER TABLE users ADD COLUMN profile_status VARCHAR(128) NULL DEFAULT NULL',
 ] as $sql) {
 try { $pdo->exec($sql); } catch (Throwable $e) {}
 }
 $stmt = $pdo->prepare(
 'SELECT profile_title, profile_title_num, profile_title_id, profile_title_rarity,
 profile_status, profile_status_num, profile_status_id
 FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([(int)$profile['id']]);
 $stRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
 $profileTitle = trim((string)($stRow['profile_title'] ?? ''));
 $profileTitleNum = (int)($stRow['profile_title_num'] ?? 0);
 $profileTitleRarity = strtolower(trim((string)($stRow['profile_title_rarity'] ?? 'common')));
 
 if ($profileTitle === '' && !empty($stRow['profile_status'])) {
 $profileTitle = trim((string)$stRow['profile_status']);
 $profileTitleNum = (int)($stRow['profile_status_num'] ?? 0);
 }
 if (!isset($titleRarityColors[$profileTitleRarity])) {
 $profileTitleRarity = 'common';
 }
} catch (Throwable $e) {
 $profileTitle = '';
 $profileTitleNum = 0;
 $profileTitleRarity = 'common';
}
$profileTitleColor = $titleRarityColors[$profileTitleRarity] ?? '#94a3b8';

if (!function_exists('nm_profile_medal_svg')) {
 function nm_profile_medal_svg(array $row, int $size = 48): string
 {
 $c = htmlspecialchars((string)($row['medal_color'] ?? '#c9843a'), ENT_QUOTES, 'UTF-8');
 $uid = preg_replace('/[^a-z0-9]/i', '', (string)($row['medal_id'] ?? 'm'));
 $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="'.$size.'" height="'.$size.'" viewBox="0 0 64 64">'
 . '<defs><radialGradient id="pg'.$uid.'" cx="35%" cy="30%" r="70%">'
 . '<stop offset="0%" stop-color="'.$c.'" stop-opacity="0.75"/>'
 . '<stop offset="100%" stop-color="#0a0c12" stop-opacity="0.95"/>'
 . '</radialGradient></defs>'
 . '<circle cx="32" cy="34" r="22" fill="url(#pg'.$uid.')" stroke="'.$c.'" stroke-width="2.5"/>'
 . '<circle cx="32" cy="34" r="14" fill="none" stroke="'.$c.'" stroke-width="1" opacity="0.4"/>'
 . '<path d="M32 20 L35 30 H45 L37 36 L40 46 L32 40 L24 46 L27 36 L19 30 H29 Z" fill="'.$c.'" opacity="0.9"/>'
 . '</svg>';
 return 'data:image/svg+xml;base64,' . base64_encode($svg);
 }
}

if (!function_exists('nm_presence_statuses')) {
 function nm_presence_statuses(): array {
 return [
 'online' => ['label' => 'Онлайн', 'color' => '#3dd68c', 'icon' => ''],
 'offline' => ['label' => 'Оффлайн', 'color' => '#6b7280', 'icon' => ''],
 'dnd' => ['label' => 'Не беспокоить', 'color' => '#f43f5e', 'icon' => ''],
 'idle' => ['label' => 'Неактивен', 'color' => '#fbbf24', 'icon' => ''],
 'away' => ['label' => 'Отошёл', 'color' => '#fb923c', 'icon' => ''],
 'busy' => ['label' => 'Занят', 'color' => '#ef4444', 'icon' => ''],
 'looking' => ['label' => 'В поиске', 'color' => '#2dd4bf', 'icon' => ''],
 'invisible' => ['label' => 'Невидимый', 'color' => '#52525b', 'icon' => ''],
 'focus' => ['label' => 'В фокусе', 'color' => '#6366f1', 'icon' => ''],
 'brb' => ['label' => 'Скоро вернусь', 'color' => '#a78bfa', 'icon' => ''],
 'vacation' => ['label' => 'В отпуске', 'color' => '#38bdf8', 'icon' => ''],
 'meeting' => ['label' => 'На встрече', 'color' => '#e879f9', 'icon' => ''],
 'trading' => ['label' => 'В сделке', 'color' => '#34d399', 'icon' => ''],
 'sleep' => ['label' => 'Сплю', 'color' => '#64748b', 'icon' => ''],
 'support' => ['label' => 'На линии', 'color' => '#22d3ee', 'icon' => ''],
 'moderation' => ['label' => 'На модерации', 'color' => '#f472b6', 'icon' => ''],
 ];
 }
}
if (!function_exists('nm_presence_icon_svg')) {
 function nm_presence_icon_svg(string $icon, int $size = 12): string {
 if ($icon === '' || $icon === 'online' || $icon === 'offline') {
 return '';
 }
 $s = max(8, min(28, $size));
 $gid = 'pf' . substr(md5((string)mt_rand()), 0, 6);
 return '<svg viewBox="0 0 24 24" width="' . $s . '" height="' . $s . '" aria-hidden="true"><defs><linearGradient id="' . $gid . '" x1="0%" y1="100%" x2="80%" y2="0%"><stop offset="0%" stop-color="#f59e0b"/><stop offset="45%" stop-color="#f97316"/><stop offset="100%" stop-color="#fff7ed"/></linearGradient></defs><path fill="url(#' . $gid . ')" d="M12 2c1.2 3.2-.4 5.1-1.8 6.6C8.4 10.4 7 12.1 7 15a5 5 0 0 0 10 0c0-2.3-1-4.2-2.2-5.7C13.4 7.5 12.6 6 12 2z"/><path fill="rgba(255,255,255,.35)" d="M12 11.2c.6 1.4.1 2.3-.6 3-.8.8-1.4 1.6-1.4 2.8a2.8 2.8 0 0 0 5.6 0c0-1.1-.4-2-1-2.8-.7-.9-1.2-1.7-1.6-3z"/></svg>';
 }
}

$ONLINE_TTL = 300;
$isOnline = false;
$presenceCode = 'offline';
$presenceMeta = nm_presence_statuses()['offline'];

try {
 $pdo->exec("ALTER TABLE users ADD COLUMN presence_status VARCHAR(32) NOT NULL DEFAULT 'online'");
} catch (Throwable $e) {}

$rawPresence = 'online';
try {
 $stP = $pdo->prepare('SELECT presence_status FROM users WHERE id = ? LIMIT 1');
 $stP->execute([(int)$profile['id']]);
 $rawPresence = (string)($stP->fetchColumn() ?: 'online');
} catch (Throwable $e) {
 $rawPresence = 'online';
}
if ($rawPresence === 'streaming' || $rawPresence === 'working') {
 $rawPresence = 'busy';
}
if (!isset(nm_presence_statuses()[$rawPresence])) {
 $rawPresence = 'online';
}

if (!empty($isOwner)) {
 try {
 $pdo->prepare(
 'UPDATE users SET last_seen = NOW(), last_activity = NOW() WHERE id = ?'
 )->execute([(int)$profile['id']]);
 } catch (Throwable $e) {
 try {
 $pdo->exec('ALTER TABLE users ADD COLUMN last_seen DATETIME NULL');
 $pdo->exec('ALTER TABLE users ADD COLUMN last_activity DATETIME NULL');
 $pdo->prepare(
 'UPDATE users SET last_seen = NOW(), last_activity = NOW() WHERE id = ?'
 )->execute([(int)$profile['id']]);
 } catch (Throwable $e2) {}
 }
 $isOnline = ($rawPresence !== 'offline' && $rawPresence !== 'invisible');
 $presenceCode = $rawPresence === 'invisible' ? 'invisible' : $rawPresence;
} else {
 $activityOnline = false;
 try {
 $stmt = $pdo->prepare(
 'SELECT last_seen, last_activity, last_online, updated_at FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([(int)$profile['id']]);
 $act = $stmt->fetch() ?: [];
 $best = 0;
 foreach (['last_seen', 'last_activity', 'last_online'] as $col) {
 if (!empty($act[$col])) {
 $ts = strtotime((string)$act[$col]);
 if ($ts && $ts > $best) $best = $ts;
 }
 }
 if ($best > 0) {
 $activityOnline = (time() - $best) < $ONLINE_TTL;
 }
 } catch (Throwable $e) {
 $activityOnline = false;
 }

 if ($rawPresence === 'invisible') {
 $presenceCode = 'offline';
 $isOnline = false;
 } elseif (in_array($rawPresence, ['dnd','idle','away','busy','looking','focus','brb','vacation','meeting','trading','sleep','support','moderation'], true)) {
 if ($activityOnline) {
 $presenceCode = $rawPresence;
 $isOnline = true;
 } else {
 $presenceCode = 'offline';
 $isOnline = false;
 }
 } elseif ($rawPresence === 'offline') {
 $presenceCode = 'offline';
 $isOnline = false;
 } else {
 $isOnline = $activityOnline;
 $presenceCode = $activityOnline ? 'online' : 'offline';
 }
}
$presenceMeta = nm_presence_statuses()[$presenceCode] ?? nm_presence_statuses()['offline'];
$presenceLabel = (string)$presenceMeta['label'];
$presenceColor = (string)$presenceMeta['color'];
$presenceIcon = (string)($presenceMeta['icon'] ?? '');

$sanctionTypeMap = [
 'trade' => ['label' => 'Торговая блокировка', 'short' => 'Торговля', 'desc' => 'Запрет на продажу и участие в сделках как продавец.', 'color' => '#ef4444'],
 'buy' => ['label' => 'Блокировка покупок', 'short' => 'Покупки', 'desc' => 'Запрет на покупки на платформе.', 'color' => '#f43f5e'],
 'listing' => ['label' => 'Блокировка объявлений', 'short' => 'Объявления', 'desc' => 'Запрет на создание и редактирование лотов.', 'color' => '#f97316'],
 'market' => ['label' => 'Блокировка маркетплейса', 'short' => 'Маркетплейс', 'desc' => 'Полное ограничение маркетплейса: лоты и сделки.', 'color' => '#ff4444'],
 'chat' => ['label' => 'Блокировка чата', 'short' => 'Чат', 'desc' => 'Запрет на отправку личных сообщений.', 'color' => '#a855f7'],
 'community' => ['label' => 'Блокировка сообщества', 'short' => 'Сообщество', 'desc' => 'Ограничение публичных действий и взаимодействия.', 'color' => '#3b82f6'],
 'review' => ['label' => 'Блокировка отзывов', 'short' => 'Отзывы', 'desc' => 'Запрет оставлять и изменять отзывы.', 'color' => '#6366f1'],
 'withdraw' => ['label' => 'Блокировка вывода', 'short' => 'Вывод', 'desc' => 'Запрет на вывод средств с баланса.', 'color' => '#eab308'],
 'promo' => ['label' => 'Блокировка промокодов', 'short' => 'Промокоды', 'desc' => 'Запрет на использование промокодов.', 'color' => '#14b8a6'],
 'escrow' => ['label' => 'Блокировка эскроу', 'short' => 'Эскроу', 'desc' => 'Ограничение сделок через эскроу.', 'color' => '#06b6d4'],
 'payment' => ['label' => 'Блокировка платежей', 'short' => 'Платежи', 'desc' => 'Ограничение платёжных операций.', 'color' => '#0ea5e9'],
 'trust' => ['label' => 'Пониженное доверие', 'short' => 'Доверие', 'desc' => 'Пониженный уровень доверия. Усиленный контроль сделок.', 'color' => '#f59e0b'],
 'spam' => ['label' => 'Метка спама', 'short' => 'Спам', 'desc' => 'Метка спама. Повышенный контроль контента.', 'color' => '#fb7185'],
 'fraud' => ['label' => 'Подозрение в мошенничестве', 'short' => 'Мошенничество', 'desc' => 'Подозрение в мошенничестве. Усиленный контроль.', 'color' => '#dc2626'],
 'multi' => ['label' => 'Мультиаккаунт', 'short' => 'Мультиакк', 'desc' => 'Связанные аккаунты под наблюдением.', 'color' => '#c026d3'],
 'api' => ['label' => 'Блокировка автоматизации', 'short' => 'Автоматизация', 'desc' => 'Запрет на ботов, скрипты и массовые действия.', 'color' => '#64748b'],
 'support' => ['label' => 'Ограничение поддержки', 'short' => 'Поддержка', 'desc' => 'Ограниченный доступ к обращениям в поддержку.', 'color' => '#38bdf8'],
 'profile' => ['label' => 'Блокировка профиля', 'short' => 'Профиль', 'desc' => 'Ограничение редактирования профиля и публичности.', 'color' => '#94a3b8'],
];

$sanctionTypeMap['vac'] = $sanctionTypeMap['fraud'];
$sanctionTypeMap['scam'] = $sanctionTypeMap['fraud'];

$activeSanctions = [];
try {
 $pdo->exec(
 'CREATE TABLE IF NOT EXISTS user_sanctions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 type VARCHAR(32) NOT NULL,
 reason TEXT NULL,
 issued_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 INDEX idx_user_active (user_id, is_active),
 INDEX idx_type (type)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
 );
 $pdo->exec(
 'UPDATE user_sanctions SET is_active = 0
 WHERE is_active = 1 AND expires_at IS NOT NULL AND expires_at < NOW()'
 );
 $stmt = $pdo->prepare(
 'SELECT s.id, s.type, s.reason, s.created_at, s.expires_at, s.issued_by,
 u.username AS issuer_name
 FROM user_sanctions s
 LEFT JOIN users u ON u.id = s.issued_by
 WHERE s.user_id = ? AND s.is_active = 1
 ORDER BY s.created_at DESC'
 );
 $stmt->execute([(int)$profile['id']]);
 foreach (($stmt->fetchAll() ?: []) as $row) {
 $t = mb_strtolower((string)$row['type'], 'UTF-8');
 if (!isset($sanctionTypeMap[$t])) continue;
 $info = $sanctionTypeMap[$t];
 $activeSanctions[] = [
 'id' => (int)$row['id'],
 'type' => $t,
 'label' => $info['label'],
 'short' => $info['short'],
 'desc' => $info['desc'],
 'color' => $info['color'],
 'reason' => (string)($row['reason'] ?? ''),
 'created' => !empty($row['created_at']) ? date('d.m.Y H:i', strtotime((string)$row['created_at'])) : ' - ',
 'expires' => !empty($row['expires_at']) ? date('d.m.Y H:i', strtotime((string)$row['expires_at'])) : null,
 'issuer' => (string)($row['issuer_name'] ?? ''),
 ];
 }
} catch (Throwable $e) {
 $activeSanctions = [];
}

$isAccountBanned = false;
$isAccountFrozen = false;
$banReason = '';
$banExpiresAt = null; 
$banCreatedAt = null;

try {
 $stmt = $pdo->prepare(
 'SELECT * FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([(int)$profile['id']]);
 $uRow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
 if ($uRow) {
 $acctSt = mb_strtolower(trim((string)($uRow['account_status'] ?? '')), 'UTF-8');
 $flag = 0;
 foreach (['is_banned', 'banned', 'is_blocked', 'blocked'] as $col) {
 if (array_key_exists($col, $uRow) && (int)$uRow[$col] === 1) {
 $flag = 1;
 break;
 }
 }
 if (!$flag && !empty($uRow['status']) && in_array(mb_strtolower((string)$uRow['status'], 'UTF-8'), ['banned', 'blocked', 'ban', 'disabled'], true)) {
 $flag = 1;
 }
 if (!$flag && !empty($uRow['banned_at'])) {
 $flag = 1;
 }
 
 if (!$flag && $acctSt === 'banned') {
 $flag = 1;
 }

 $expRaw = $uRow['ban_expires_at'] ?? $uRow['ban_until'] ?? $uRow['blocked_until'] ?? null;
 $expTs = !empty($expRaw) ? strtotime((string)$expRaw) : false;

 if ($flag) {
 $isAccountBanned = true;
 $banReason = trim((string)($uRow['ban_reason'] ?? $uRow['blocked_reason'] ?? $uRow['reason'] ?? ''));
 if ($expTs && $expTs > time()) {
 $banExpiresAt = date('d.m.Y H:i', $expTs);
 } elseif ($expTs && $expTs <= time()) {
 
 $isAccountBanned = false;
 }
 $crRaw = $uRow['banned_at'] ?? $uRow['blocked_at'] ?? null;
 if (!empty($crRaw)) {
 $banCreatedAt = date('d.m.Y H:i', strtotime((string)$crRaw));
 }
 }

 
 if (!$isAccountBanned && $acctSt === 'frozen') {
 $isAccountFrozen = true;
 $banReason = trim((string)($uRow['ban_reason'] ?? ''));
 if ($expTs && $expTs > time()) {
 $banExpiresAt = date('d.m.Y H:i', $expTs);
 } elseif ($expTs && $expTs <= time()) {
 $isAccountFrozen = false;
 }
 }
 }
} catch (Throwable $e) {
 
}

if (!$isAccountBanned) {
 foreach ($activeSanctions as $san) {
 if (in_array($san['type'], ['ban', 'full', 'account', 'permanent', 'block'], true)) {
 $isAccountBanned = true;
 $isAccountFrozen = false;
 if ($banReason === '' && $san['reason'] !== '') {
 $banReason = $san['reason'];
 }
 if ($banExpiresAt === null && !empty($san['expires'])) {
 $banExpiresAt = $san['expires'];
 }
 if ($banCreatedAt === null && !empty($san['created'])) {
 $banCreatedAt = $san['created'];
 }
 break;
 }
 }
}

if ($isAccountBanned || $isAccountFrozen) {
 $decorationUrl = '';
 $badgeUrl = '';
 $profileMedals = [];
 $premiumInfo = null;
 $profileTitle = '';
 $profileTitleNum = 0;
 $verificationInfo = null;
 $custRoleInfo = null;
 $custRoleCode = '';
}

if (!empty($isOfficialSystem)) {
 $isAccountBanned = false;
 $isAccountFrozen = false;
 $activeSanctions = [];
 $profileMedals = [];
 $ageBadge = null;
 $ageYears = 0;
 $grantedProfileBadges = [];
 $premiumInfo = null;
 $premiumRole = '';
 $verificationInfo = null;
 $verificationId = 0;
 $profileTitle = '';
 $profileTitleNum = 0;
 $custRoleInfo = null;
 $custRoleCode = '';
 $badgeUrl = '';
 $decorationUrl = '';
 $banReason = '';
 $banExpiresAt = null;
 $banCreatedAt = null;
 $profile['qq_frame'] = null;
 $profile['avatar_decoration'] = null;
 $profile['avatar_decoration_asset'] = null;
 $profile['profile_badge'] = null;
 $profile['profile_badge_asset'] = null;
}

$stats = ['sales' => 0, 'purchases' => 0];
$uid = (int)$profile['id'];
$doneStatuses = "('completed','confirmed','done','success','finished','delivered')";

$hasStatCols = false;
$st = ['stat_sales' => null, 'stat_purchases' => null];
try {
 $stmt = $pdo->prepare(
 'SELECT stat_sales, stat_purchases FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([$uid]);
 $row = $stmt->fetch();
 if ($row !== false) {
 $hasStatCols = true;
 $st = $row;
 if ($st['stat_sales'] !== null && $st['stat_sales'] !== '') {
 $stats['sales'] = max(0, (int)$st['stat_sales']);
 }
 if ($st['stat_purchases'] !== null && $st['stat_purchases'] !== '') {
 $stats['purchases'] = max(0, (int)$st['stat_purchases']);
 }
 }
} catch (Throwable $e) {
 $hasStatCols = false;
}

$needSales = !$hasStatCols || $st['stat_sales'] === null || $st['stat_sales'] === '';
$needPurchases = !$hasStatCols || $st['stat_purchases'] === null || $st['stat_purchases'] === '';

if ($needSales || $needPurchases) {
 try {
 if ($needSales) {
 foreach ([
 "SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status IN $doneStatuses",
 "SELECT COUNT(*) FROM orders WHERE seller_id = ? AND status = 'completed'",
 "SELECT COUNT(*) FROM orders WHERE seller_id = ?",
 "SELECT COUNT(*) FROM deals WHERE seller_id = ? AND status IN $doneStatuses",
 "SELECT COUNT(*) FROM sales WHERE seller_id = ?",
 ] as $sql) {
 try {
 $stmt = $pdo->prepare($sql);
 $stmt->execute([$uid]);
 $stats['sales'] = (int)$stmt->fetchColumn();
 break;
 } catch (Throwable $e) { continue; }
 }
 }
 if ($needPurchases) {
 foreach ([
 "SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND status IN $doneStatuses",
 "SELECT COUNT(*) FROM orders WHERE buyer_id = ? AND status = 'completed'",
 "SELECT COUNT(*) FROM orders WHERE buyer_id = ?",
 "SELECT COUNT(*) FROM orders WHERE user_id = ? AND status IN $doneStatuses",
 "SELECT COUNT(*) FROM deals WHERE buyer_id = ? AND status IN $doneStatuses",
 "SELECT COUNT(*) FROM purchases WHERE user_id = ?",
 ] as $sql) {
 try {
 $stmt = $pdo->prepare($sql);
 $stmt->execute([$uid]);
 $stats['purchases'] = (int)$stmt->fetchColumn();
 break;
 } catch (Throwable $e) { continue; }
 }
 }
 } catch (Throwable $e) {}
}

$lots = [];
$lotsByCategory = [];
$lotsCount = 0;
try {
 $uidLot = (int)$uid;
 
 $stmt = $pdo->prepare(
 "SELECT COUNT(*) FROM nm_lots WHERE seller_id = ? AND status = 'active'"
 );
 $stmt->execute([$uidLot]);
 $lotsCount = (int)$stmt->fetchColumn();

 $stmt = $pdo->prepare(
 "SELECT l.id, l.title, l.description, l.price, l.stock, l.cover_url, l.created_at,
 g.name AS game_name, g.slug AS game_slug,
 c.name AS category_name, c.slug AS category_slug
 FROM nm_lots l
 LEFT JOIN nm_games g ON g.id = l.game_id
 LEFT JOIN nm_game_categories c ON c.id = l.category_id
 WHERE l.seller_id = ? AND l.status = 'active'
 ORDER BY g.name ASC, c.name ASC, l.id DESC
 LIMIT 100"
 );
 $stmt->execute([$uidLot]);
 $lots = $stmt->fetchAll() ?: [];

 foreach ($lots as $lot) {
 $game = trim((string)($lot['game_name'] ?? ''));
 $sub = trim((string)($lot['category_name'] ?? ''));
 if ($game === '') $game = 'Без игры';
 
 $groupKey = $sub !== '' ? ($game . ' · ' . $sub) : $game;
 $lot['_href'] = '/lot/' . (int)$lot['id'];
 $lot['_delivery'] = '';
 $lotsByCategory[$groupKey][] = $lot;
 }

 
 if ($lotsCount === 0 && empty($lots)) {
 try {
 $stmt = $pdo->prepare(
 'SELECT COUNT(*) FROM items WHERE seller_id = ? AND status = "active"'
 );
 $stmt->execute([$uidLot]);
 $lotsCount = (int)$stmt->fetchColumn();

 $stmt = $pdo->prepare(
 'SELECT id, title, description, category, price, stock, delivery, created_at
 FROM items
 WHERE seller_id = ? AND status = "active"
 ORDER BY category ASC, id DESC
 LIMIT 40'
 );
 $stmt->execute([$uidLot]);
 $lots = $stmt->fetchAll() ?: [];
 foreach ($lots as $lot) {
 $cat = (string)($lot['category'] ?? 'Другое');
 $lot['_href'] = '/item/' . (int)$lot['id'];
 $lot['_delivery'] = (string)($lot['delivery'] ?? '');
 $lotsByCategory[$cat][] = $lot;
 }
 } catch (Throwable $e2) {}
 }
} catch (Throwable $e) {
 
 try {
 $stmt = $pdo->prepare(
 'SELECT COUNT(*) FROM items WHERE seller_id = ? AND status = "active"'
 );
 $stmt->execute([(int)$uid]);
 $lotsCount = (int)$stmt->fetchColumn();

 $stmt = $pdo->prepare(
 'SELECT id, title, description, category, price, stock, delivery, created_at
 FROM items
 WHERE seller_id = ? AND status = "active"
 ORDER BY category ASC, id DESC
 LIMIT 40'
 );
 $stmt->execute([(int)$uid]);
 $lots = $stmt->fetchAll() ?: [];
 foreach ($lots as $lot) {
 $cat = (string)($lot['category'] ?? 'Другое');
 $lot['_href'] = '/item/' . (int)$lot['id'];
 $lot['_delivery'] = (string)($lot['delivery'] ?? '');
 $lotsByCategory[$cat][] = $lot;
 }
 } catch (Throwable $e3) {
 $lots = [];
 $lotsByCategory = [];
 $lotsCount = 0;
 }
}

$pageTitle = 'NULLMARKET // ' . $username;
$activeNav = '';
require __DIR__ . '/../header.php';
?>

<style>
:root {
 --p-bg: #0b0b0e;
 --p-card: #121216;
 --p-card2: #18181c;
 --p-card3: #1e1e24;
 --p-border: #2a2a32;
 --p-text: #ececf1;
 --p-muted: #9b9ba8;
 --p-dim: #6b6b78;
 --p-green: #3dd68c;
 --p-green2: #1faa68;
 --p-gold: #f5c542;
 --p-blue: #5b9cf5;
 --p-purple: #a78bfa;
}

.p {
 max-width: 1080px;
 margin: 0 auto;
 padding: 20px 16px 60px;
 font-family: Inter, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
 color: var(--p-text);
 font-size: 14px;
 line-height: 1.5;
 position: relative;
}

/* ========== PROFILE CARD (+ badge background) ========== */
.p-card {
 position: relative;
 isolation: isolate;
 overflow: hidden;
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 20px;
 padding: 28px 28px 24px;
 margin-bottom: 16px;
 display: flex;
 gap: 24px;
 align-items: center;
 flex-wrap: wrap;
 box-shadow: 0 12px 36px -12px rgba(0,0,0,.5);
}
.p-card.has-badge-bg {
 background: rgba(18,18,22,.55);
 border-color: rgba(255,255,255,.12);
}
.p-card-bg {
 position: absolute;
 inset: 0;
 width: 100%;
 height: 100%;
 object-fit: cover;
 object-position: center center;
 z-index: 0;
 pointer-events: none;
 opacity: 1;
 filter: saturate(1.3) brightness(1.1) contrast(1.05);
}
.p-card-bg-fade {
 position: absolute;
 inset: 0;
 z-index: 0;
 pointer-events: none;
 background:
 linear-gradient(105deg,
 rgba(18,18,22,.82) 0%,
 rgba(18,18,22,.45) 42%,
 rgba(18,18,22,.35) 65%,
 rgba(18,18,22,.7) 100%),
 linear-gradient(180deg,
 rgba(18,18,22,.2) 0%,
 transparent 50%,
 rgba(18,18,22,.45) 100%);
}
.p-card > *:not(.p-card-bg):not(.p-card-bg-fade) {
 position: relative;
 z-index: 1;
}

.p-avatar {
 width: 120px;
 height: 120px;
 border-radius: 50%;
 background: linear-gradient(145deg, var(--p-green), var(--p-green2));
 display: flex;
 align-items: center;
 justify-content: center;
 font-size: 2.5rem;
 font-weight: 800;
 color: #fff;
 position: relative;
 flex-shrink: 0;
 border: 4px solid var(--p-card2);
 box-shadow:
 0 0 0 3px rgba(61,214,140,.25),
 0 12px 32px -8px rgba(0,0,0,.5);
 overflow: visible;
}
.p-avatar img.p-avatar-photo {
 width: 100%;
 height: 100%;
 object-fit: cover;
 display: block;
 border-radius: 50%;
 position: absolute;
 inset: 0;
 z-index: 1;
}
.p-avatar-deco {
 position: absolute;
 inset: -20%;
 width: 140%;
 height: 140%;
 object-fit: contain;
 pointer-events: none;
 z-index: 2;
 filter: drop-shadow(0 6px 16px rgba(0,0,0,.4));
}
.p-avatar-dot {
 position: absolute;
 right: 6px;
 bottom: 6px;
 width: 22px;
 height: 22px;
 border-radius: 50%;
 border: 3px solid var(--p-card);
 z-index: 3;
}
.p-avatar-dot.on { background: var(--p-green); box-shadow: 0 0 10px rgba(61,214,140,.6); }
.p-avatar-dot.p-presence {
 width: 22px; height: 22px; border-radius: 50%;
 background: var(--ps-color, #6b7280);
 box-shadow:
 0 0 0 3px rgba(10,10,12,.96),
 0 0 0 5px color-mix(in srgb, var(--ps-color) 28%, transparent),
 0 0 14px color-mix(in srgb, var(--ps-color) 55%, transparent);
 display: inline-flex; align-items: center; justify-content: center;
 border: 2.5px solid #0a0a0c;
}
.p-avatar-dot.p-presence svg { display: block; pointer-events: none; filter: drop-shadow(0 1px 1px rgba(0,0,0,.35)); }
.p-meta .p-presence-text { font-weight: 600; }
.p-side-row .p-presence-side {
 display: inline-flex; align-items: center; gap: 6px; font-weight: 600;
}
.p-side-row .p-presence-side i {
 width: 10px; height: 10px; border-radius: 50%;
 background: var(--ps-color); display: inline-block;
 box-shadow: 0 0 6px color-mix(in srgb, var(--ps-color) 50%, transparent);
}
.p-avatar-dot.off { background: var(--p-dim); }

.p-info { flex: 1; min-width: 200px; }
.p-medals {
 display: inline-flex; align-items: center; gap: 4px; margin-left: 6px; flex-wrap: wrap; vertical-align: middle;
}
.p-medal {
 width: 28px; height: 28px; padding: 0; border: 0; background: transparent; cursor: pointer;
 border-radius: 50%; transition: transform .2s, filter .2s;
 filter: drop-shadow(0 0 6px color-mix(in srgb, var(--mc, #c9843a) 40%, transparent));
}
.p-medal:hover { transform: scale(1.15); }
.p-medal img { width: 28px; height: 28px; display: block; }
.p-medal.is-main {
 width: 32px; height: 32px;
 filter: drop-shadow(0 0 10px color-mix(in srgb, var(--mc, #c9843a) 55%, transparent));
}
.p-medal.is-main img { width: 32px; height: 32px; }
.p-name-row {
 display: flex;
 align-items: center;
 gap: 8px;
 flex-wrap: wrap;
 margin-bottom: 4px;
}
.p-name-row {
 display: flex;
 align-items: center;
 gap: 8px;
 flex-wrap: wrap;
}
.p-name {
 line-height: 1;
 display: inline-flex;
 align-items: center;
}

.p-age {
 width: 22px;
 height: 22px;
 flex-shrink: 0;
 border: none;
 background: transparent;
 padding: 0;
 margin: 0;
 cursor: pointer;
 display: inline-flex;
 align-items: center;
 justify-content: center;
 border-radius: 6px;
 vertical-align: middle;
 line-height: 0;
}
.p-age img {
 width: 22px;
 height: 22px;
 object-fit: contain;
 display: block;
 pointer-events: none;
}
.p-age:hover { filter: brightness(1.12); }
.p-age-modal {
 position: fixed;
 inset: 0;
 z-index: 12000;
 display: none;
 align-items: center;
 justify-content: center;
 padding: 18px;
 background: rgba(0,0,0,.65);
 backdrop-filter: blur(10px);
}
.p-age-modal.is-open { display: flex; }
.p-age-sheet {
 width: min(640px, 100%);
 max-height: min(90vh, 780px);
 overflow: auto;
 background: #111214;
 border: 1px solid rgba(255,255,255,.08);
 border-radius: 16px;
 box-shadow: 0 28px 90px rgba(0,0,0,.6);
 color: #f2f3f5;
}
.p-age-sheet-head {
 display: flex;
 align-items: flex-start;
 justify-content: space-between;
 gap: 12px;
 padding: 16px 16px 12px;
 border-bottom: 1px solid rgba(255,255,255,.06);
}
.p-age-head-left {
 display: flex;
 gap: 12px;
 align-items: flex-start;
 min-width: 0;
}
.p-age-head-av {
 width: 40px;
 height: 40px;
 border-radius: 50%;
 overflow: hidden;
 flex-shrink: 0;
 background: #2b2d31;
 display: grid;
 place-items: center;
 font-weight: 800;
 color: #fff;
}
.p-age-head-av img { width: 100%; height: 100%; object-fit: cover; display: block; }
.p-age-sheet-head h2 {
 margin: 0 0 4px;
 font-size: 1rem;
 font-weight: 800;
}
.p-age-sheet-head p {
 margin: 0;
 font-size: .8rem;
 color: #b5bac1;
 line-height: 1.4;
}
.p-age-x {
 width: 32px; height: 32px;
 border-radius: 8px;
 border: none;
 background: transparent;
 color: #b5bac1;
 font-size: 1.25rem;
 cursor: pointer;
 line-height: 1;
 flex-shrink: 0;
}
.p-age-x:hover { background: rgba(255,255,255,.06); color: #fff; }
.p-age-body {
 display: grid;
 grid-template-columns: 200px 1fr;
 min-height: 320px;
}
.p-age-side {
 padding: 12px;
 border-right: 1px solid rgba(255,255,255,.06);
 background: #0e0f11;
}
.p-age-grid {
 display: grid !important;
 grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
 gap: 8px !important;
 width: 100%;
}
.p-age-cell {
 width: 100%;
 aspect-ratio: 1 / 1;
 border-radius: 12px;
 border: 1px solid transparent;
 background: rgba(255,255,255,.03);
 display: grid !important;
 place-items: center;
 cursor: pointer;
 padding: 6px;
 min-height: 42px;
}
.p-age-cell img {
 width: 26px;
 height: 26px;
 object-fit: contain;
 display: block;
 opacity: .28;
 filter: grayscale(.35);
}
.p-age-cell.is-owned img { opacity: 1; filter: none; }
.p-age-cell.is-active {
 border-color: rgba(88,101,242,.75);
 background: rgba(88,101,242,.14);
 box-shadow: 0 0 0 1px rgba(88,101,242,.28);
}
.p-age-cell.is-locked { cursor: default; }
.p-age-main {
 padding: 20px 18px 14px;
 display: flex;
 flex-direction: column;
 align-items: center;
 text-align: center;
}
.p-age-main-icon {
 width: 120px;
 height: 120px;
 margin-bottom: 12px;
 display: grid;
 place-items: center;
}
.p-age-main-icon img {
 width: 112px;
 height: 112px;
 object-fit: contain;
 display: block;
 filter: drop-shadow(0 8px 18px rgba(0,0,0,.35));
}
.p-age-kicker {
 margin: 0 0 6px;
 font-size: .78rem;
 color: #b5bac1;
 font-weight: 650;
}
.p-age-main-name {
 margin: 0 0 8px;
 font-size: 1.45rem;
 font-weight: 800;
 letter-spacing: -.02em;
 text-transform: uppercase;
}
.p-age-main-sub {
 margin: 0 0 14px;
 font-size: .84rem;
 color: #b5bac1;
}
.p-age-rarity {
 display: inline-flex;
 padding: 3px 10px;
 border-radius: 999px;
 font-size: .7rem;
 font-weight: 800;
 letter-spacing: .04em;
 text-transform: uppercase;
 background: rgba(245,158,11,.14);
 color: #fbbf24;
 border: 1px solid rgba(245,158,11,.35);
 margin-left: 6px;
 vertical-align: middle;
}
.p-age-tip {
 width: 100%;
 padding: 12px 14px;
 border-radius: 12px;
 background: rgba(255,255,255,.04);
 border: 1px solid rgba(255,255,255,.06);
 font-size: .84rem;
 color: #dbdee1;
 text-align: left;
 line-height: 1.45;
 margin-bottom: 14px;
}
.p-age-progress {
 width: 100%;
 text-align: left;
 margin-top: auto;
 padding-top: 8px;
 border-top: 1px solid rgba(255,255,255,.06);
}
.p-age-progress-title {
 font-size: .8rem;
 font-weight: 700;
 color: #dbdee1;
 margin: 0 0 10px;
}
.p-age-progress-grid {
 display: grid;
 grid-template-columns: repeat(4, minmax(0, 1fr));
 gap: 10px 8px;
}
.p-age-prog-item {
 display: flex;
 flex-direction: column;
 align-items: center;
 gap: 4px;
 text-align: center;
 opacity: .35;
}
.p-age-prog-item.is-owned { opacity: 1; }
.p-age-prog-item img {
 width: 28px;
 height: 28px;
 object-fit: contain;
 display: block;
}
.p-age-prog-item span {
 font-size: .68rem;
 line-height: 1.2;
 color: #b5bac1;
 font-weight: 650;
}
.p-age-prog-item {
 border: none;
 background: transparent;
 cursor: pointer;
 font: inherit;
}
.p-age-prog-item:disabled { cursor: default; }
.p-age-got {
 display: block;
 font-style: normal;
 font-weight: 600;
 font-size: .62rem;
 color: #949ba4;
 margin-top: 2px;
}
.p-age-prog-item strong {
 display: block;
 color: #f2f3f5;
 font-size: .72rem;
 font-weight: 800;
}
.p-age-foot {
 padding: 12px 16px 16px;
 border-top: 1px solid rgba(255,255,255,.06);
}
.p-age-foot-btn {
 width: 100%;
 padding: 11px 14px;
 border-radius: 10px;
 border: none;
 background: #5865f2;
 color: #fff !important;
 font: inherit;
 font-weight: 700;
 font-size: .9rem;
 cursor: pointer;
}
.p-age-foot-btn:hover { filter: brightness(1.06); }
@media (max-width: 620px) {
 .p-age-body { grid-template-columns: 1fr; }
 .p-age-side { border-right: 0; border-bottom: 1px solid rgba(255,255,255,.06); }
 .p-age-progress-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

@media (max-width: 560px) {
 .p-age-body { grid-template-columns: 1fr; }
 .p-age-side { border-right: 0; border-bottom: 1px solid rgba(255,255,255,.06); }
}

.p-name {
 margin: 0;
 font-size: 1.55rem;
 font-weight: 800;
 color: #fff;
 letter-spacing: -.02em;
 line-height: 1.2;
}
.p-ver {
 width: 24px;
 height: 24px;
 flex-shrink: 0;
 border-radius: 50%;
 border: 1px solid var(--p-border);
 background: var(--p-card2);
 padding: 0;
 cursor: pointer;
 overflow: hidden;
 display: inline-flex;
 align-items: center;
 justify-content: center;
}
.p-ver img { width: 100%; height: 100%; object-fit: contain; display: block; }
.p-ver-green { border-color: rgba(61,214,140,.5); background: rgba(61,214,140,.12); }
.p-ver-blue { border-color: rgba(91,156,245,.5); background: rgba(91,156,245,.12); }
.p-ver-gold { border-color: rgba(245,197,66,.5); background: rgba(245,197,66,.12); }
.p-ver-red { border-color: rgba(239,68,68,.5); background: rgba(239,68,68,.12); }
.p-ver-purple { border-color: rgba(167,139,250,.5); background: rgba(167,139,250,.12); }
.p-ver-gray { border-color: rgba(160,160,168,.4); background: rgba(160,160,168,.1); }
.p-ver-amber { border-color: rgba(249,115,22,.5); background: rgba(249,115,22,.12); }
.p-ver-burgundy { border-color: rgba(220,38,38,.5); background: rgba(220,38,38,.12); }
.p-ver-owner, .p-ver-teal {
 border-color: rgba(245,197,66,.7);
 background: linear-gradient(135deg, rgba(239,68,68,.3), rgba(168,85,247,.3));
}

.p-meta {
 font-size: .85rem;
 color: var(--p-muted);
 margin-bottom: 10px;
}
.p-meta .on { color: var(--p-green); font-weight: 600; }
.p-meta code {
 background: var(--p-card3);
 padding: 2px 6px;
 border-radius: 4px;
 font-size: .78rem;
 color: var(--p-dim);
}

/* ===== Плашки ролей (admin hierarchy) + премиум (premium.php) ===== */

.p-title {
 display: inline-flex; align-items: center; gap: 4px;
 padding: 5px 12px;
 border-radius: 8px;
 font-size: .72rem;
 font-weight: 800;
 letter-spacing: .02em;
 color: var(--pt-c, #93c5fd);
 background: color-mix(in srgb, var(--pt-c, #60a5fa) 18%, rgba(15,23,42,.92));
 border: 1px solid color-mix(in srgb, var(--pt-c, #60a5fa) 55%, transparent);
 box-shadow: 0 0 14px color-mix(in srgb, var(--pt-c, #60a5fa) 22%, transparent);
 white-space: nowrap;
}
.p-title-num {
 opacity: .9;
 font-variant-numeric: tabular-nums;
}
.p-title.r-common { --pt-c: #94a3b8; }
.p-title.r-rare { --pt-c: #60a5fa; }
.p-title.r-epic { --pt-c: #c084fc; }
.p-title.r-legendary { --pt-c: #fbbf24; }
.p-title.r-mythic { --pt-c: #f43f5e; }

.p-badges {
 display: flex;
 flex-wrap: wrap;
 gap: 6px;
 align-items: center;
}

.p-badges .fp-badge-cust {
 font-weight: 800;
 letter-spacing: .02em;
}
.p-badges .fp-badge,
.p-badges .p-badge,
.p-badges .p-role-chip {
 display: inline-flex !important;
 align-items: center !important;
 justify-content: center !important;
 text-align: center !important;
 margin: 0 !important;
 padding: 4px 11px !important;
 min-height: 22px !important;
 height: auto !important;
 line-height: 1.2 !important;
 border-radius: 999px !important;
 font-size: 11px !important;
 font-weight: 700 !important;
 letter-spacing: .045em !important;
 text-transform: uppercase !important;
 white-space: nowrap !important;
 border: 1px solid transparent !important;
 box-sizing: border-box !important;
 vertical-align: middle !important;
 transition: transform .12s ease, filter .12s ease, box-shadow .12s ease !important;
}

button.p-role-chip {
 font: inherit;
 cursor: pointer;
 appearance: none;
 -webkit-appearance: none;
 background: inherit;
}
button.p-role-chip:hover {
 filter: brightness(1.12);
 transform: translateY(-1px);
}

/* ---------- Базовые ---------- */
.p-badges .fp-badge-user,
.p-badges .p-badge-user {
 color: #b0b0b8 !important;
 border-color: rgba(140,140,150,.4) !important;
 background: rgba(40,40,48,.95) !important;
}

/* ---------- PREMIUM (из premium.php) ---------- */
.p-badges .fp-badge-standard {
 color: #c8c8ce !important;
 border-color: rgba(138,138,142,.45) !important;
 background: rgba(138,138,142,.14) !important;
}
.p-badges .fp-badge-premium {
 color: #60a5fa !important;
 border-color: rgba(96,165,250,.5) !important;
 background: rgba(96,165,250,.16) !important;
}
.p-badges .fp-badge-corporate {
 color: #34d399 !important;
 border-color: rgba(52,211,153,.5) !important;
 background: rgba(52,211,153,.16) !important;
}
.p-badges .fp-badge-enterprise {
 color: #c084fc !important;
 border-color: rgba(192,132,252,.5) !important;
 background: rgba(192,132,252,.16) !important;
}
.p-badges .fp-badge-sovereign {
 color: #fbbf24 !important;
 border-color: rgba(251,191,36,.55) !important;
 background: rgba(251,191,36,.16) !important;
 box-shadow: 0 0 12px rgba(251,191,36,.2);
}
.p-badges .fp-badge-void {
 color: #c084fc !important;
 border-color: rgba(168,85,247,.55) !important;
 background: rgba(168,85,247,.18) !important;
 box-shadow: 0 0 14px rgba(168,85,247,.25);
}
.p-badges .fp-badge-null {
 color: #ff6b6b !important;
 border-color: rgba(255,68,68,.55) !important;
 background: rgba(255,68,68,.16) !important;
 box-shadow: 0 0 14px rgba(255,68,68,.25);
}

/* ---------- ТОП-МЕНЕДЖМЕНТ (admin: gen_dir, board, tech_admin) - золото/огненный ---------- */
.p-badges .fp-badge-owner,
.p-badges .fp-badge-gen_dir,
.p-badges .fp-badge-acting_gen_dir,
.p-badges .fp-badge-board_of_directors {
 color: #fff !important;
 border-color: rgba(251,191,36,.7) !important;
 background: linear-gradient(135deg, rgba(239,68,68,.42), rgba(168,85,247,.42)) !important;
 box-shadow: 0 0 16px rgba(168,85,247,.3);
}
.p-badges .fp-badge-tech_admin {
 color: #22d3ee !important;
 border-color: rgba(34,211,238,.55) !important;
 background: rgba(34,211,238,.18) !important;
 box-shadow: 0 0 12px rgba(34,211,238,.25);
}

/* ---------- РУКОВОДИТЕЛИ ОТДЕЛОВ (head_*) - янтарный ---------- */
.p-badges .fp-badge-head_tech_support,
.p-badges .fp-badge-head_moderation,
.p-badges .fp-badge-head_testers,
.p-badges .fp-badge-head_management,
.p-badges .fp-badge-head_hr,
.p-badges .fp-badge-head_dev,
.p-badges .fp-badge-head_sales,
.p-badges .fp-badge-head_marketing,
.p-badges .fp-badge-head_analytics,
.p-badges .fp-badge-head_community,
.p-badges .fp-badge-head_legal,
.p-badges .fp-badge-head_finance,
.p-badges .fp-badge-head_content,
.p-badges .fp-badge-head_partner_sales {
 color: #fbbf24 !important;
 border-color: rgba(251,191,36,.5) !important;
 background: rgba(251,191,36,.15) !important;
}

/* ---------- ЗАМЕСТИТЕЛИ (deputy_*) - мягкое золото ---------- */
.p-badges .fp-badge-deputy_head_sales,
.p-badges .fp-badge-deputy_head_dev,
.p-badges .fp-badge-deputy_head_hr {
 color: #fcd34d !important;
 border-color: rgba(252,211,77,.45) !important;
 background: rgba(252,211,77,.12) !important;
}

/* ---------- ПОДДЕРЖКА (support) - голубой ---------- */
.p-badges .fp-badge-support_trainee,
.p-badges .fp-badge-tech_support,
.p-badges .fp-badge-pro_support {
 color: #38bdf8 !important;
 border-color: rgba(56,189,248,.5) !important;
 background: rgba(56,189,248,.15) !important;
}

/* ---------- МОДЕРАЦИЯ - розовый/красный ---------- */
.p-badges .fp-badge-moderator,
.p-badges .fp-badge-senior_moderator,
.p-badges .fp-badge-content_moderator,
.p-badges .fp-badge-content_label_moderator,
.p-badges .fp-badge-senior_content_moderator,
.p-badges .fp-badge-senior_content_label_moderator {
 color: #fb7185 !important;
 border-color: rgba(251,113,133,.5) !important;
 background: rgba(251,113,133,.15) !important;
}

/* ---------- ТЕСТИРОВЩИКИ КОМЬЮНИТИ - градиенты ---------- */
.p-badges .fp-badge-junior_tester,
.p-badges .fp-badge-junior_community_tester {
 color: #e2e8f0 !important;
 border-color: rgba(148,163,184,.55) !important;
 background: linear-gradient(135deg, rgba(100,116,139,.35), rgba(51,65,85,.25)) !important;
 box-shadow: 0 0 12px -4px rgba(148,163,184,.4);
}
.p-badges .fp-badge-community_tester,
.p-badges .fp-badge-tester,
.p-badges .fp-badge-active_tester {
 color: #7dd3fc !important;
 border-color: rgba(56,189,248,.55) !important;
 background: linear-gradient(135deg, rgba(14,165,233,.4), rgba(2,132,199,.2)) !important;
 box-shadow: 0 0 14px -4px rgba(56,189,248,.5);
}
.p-badges .fp-badge-senior_tester,
.p-badges .fp-badge-senior_community_tester,
.p-badges .fp-badge-advanced_tester {
 color: #a5b4fc !important;
 border-color: rgba(129,140,248,.6) !important;
 background: linear-gradient(135deg, rgba(99,102,241,.45), rgba(79,70,229,.25)) !important;
 box-shadow: 0 0 16px -4px rgba(99,102,241,.55);
}
.p-badges .fp-badge-super_tester,
.p-badges .fp-badge-super_community_tester {
 color: #f0abfc !important;
 border-color: rgba(232,121,249,.65) !important;
 background: linear-gradient(135deg, rgba(192,38,211,.5), rgba(147,51,234,.3)) !important;
 box-shadow: 0 0 18px -3px rgba(192,38,211,.55);
}
.p-badges .fp-badge-ultra_tester,
.p-badges .fp-badge-ultra_community_tester {
 color: #fde68a !important;
 border-color: rgba(251,191,36,.7) !important;
 background: linear-gradient(135deg, rgba(245,158,11,.55), rgba(217,70,239,.35), rgba(59,130,246,.3)) !important;
 box-shadow: 0 0 22px -2px rgba(251,191,36,.55), 0 0 28px -6px rgba(217,70,239,.35);
 text-shadow: 0 0 8px rgba(251,191,36,.35);
}

/* ---------- DEV - cyan ---------- */
.p-badges .fp-badge-developer,
.p-badges .fp-badge-lead_developer,
.p-badges .fp-badge-security_specialist {
 color: #22d3ee !important;
 border-color: rgba(34,211,238,.5) !important;
 background: rgba(34,211,238,.15) !important;
}

/* ---------- SMM / PR / МАРКЕТИНГ - оранжевый ---------- */
.p-badges .fp-badge-smm_manager,
.p-badges .fp-badge-pr_manager,
.p-badges .fp-badge-senior_pr_manager {
 color: #fb923c !important;
 border-color: rgba(251,146,60,.5) !important;
 background: rgba(251,146,60,.15) !important;
}

/* ---------- HR / РЕКРУТИНГ - фиолетовый ---------- */
.p-badges .fp-badge-recruiter,
.p-badges .fp-badge-recruiting_specialist,
.p-badges .fp-badge-hr_manager {
 color: #a78bfa !important;
 border-color: rgba(167,139,250,.5) !important;
 background: rgba(167,139,250,.15) !important;
}

/* ---------- МЕНЕДЖЕРЫ / ПРОДАЖИ - лайм ---------- */
.p-badges .fp-badge-client_manager,
.p-badges .fp-badge-community_manager,
.p-badges .fp-badge-partner_sales_specialist,
.p-badges .fp-badge-partner_manager,
.p-badges .fp-badge-idea_manager,
.p-badges .fp-badge-project_manager {
 color: #a3e635 !important;
 border-color: rgba(163,230,53,.45) !important;
 background: rgba(163,230,53,.14) !important;
}

/* ---------- USB / SECURITY - индиго ---------- */
.p-badges .fp-badge-usb_employee,
.p-badges .fp-badge-senior_usb_employee {
 color: #818cf8 !important;
 border-color: rgba(129,140,248,.5) !important;
 background: rgba(129,140,248,.15) !important;
}

/* ---------- seller / trader (торговые) - зелёный ---------- */
.p-badges .fp-badge-seller,
.p-badges .fp-badge-trader {
 color: #3dd68c !important;
 border-color: rgba(61,214,140,.5) !important;
 background: rgba(61,214,140,.15) !important;
}

.p-actions {
 display: flex;
 gap: 8px;
 flex-shrink: 0;
}
.p-btn {
 display: inline-flex;
 align-items: center;
 justify-content: center;
 padding: 10px 16px;
 border-radius: 10px;
 font-size: .85rem;
 font-weight: 600;
 font-family: inherit;
 cursor: pointer;
 text-decoration: none;
 border: 1px solid transparent;
 transition: .15s;
}
.p-btn-primary {
 background: var(--p-green2);
 color: #fff;
}
.p-btn-primary:hover {
 background: var(--p-green);
 color: #0b0b0e;
}
.p-btn-outline {
 background: var(--p-card2);
 color: var(--p-text);
 border-color: var(--p-border);
}
.p-btn-outline:hover {
 border-color: var(--p-green);
 color: #fff;
}

/* ========== STATS ========== */
.p-stats {
 display: grid;
 grid-template-columns: repeat(5, 1fr);
 gap: 10px;
 margin-bottom: 18px;
}
.p-stat {
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 14px;
 padding: 14px 12px;
 text-align: center;
 transition: border-color .15s;
}
.p-stat:hover { border-color: rgba(61,214,140,.3); }
.p-stat-val {
 font-size: 1.25rem;
 font-weight: 800;
 color: #fff;
 line-height: 1.2;
}
.p-stat-val.gold { color: var(--p-gold); }
.p-stat-val.green { color: var(--p-green); }
.p-stat-lbl {
 font-size: .68rem;
 font-weight: 600;
 text-transform: uppercase;
 letter-spacing: .05em;
 color: var(--p-dim);
 margin-top: 4px;
}

/* ========== LAYOUT ========== */
.p-layout {
 display: grid;
 grid-template-columns: 1fr 280px;
 gap: 14px;
 align-items: start;
}

.p-section-title {
 font-size: 1rem;
 font-weight: 800;
 color: #fff;
 margin: 0 0 12px;
 display: flex;
 align-items: center;
 justify-content: space-between;
}
.p-section-title span {
 font-size: .8rem;
 font-weight: 600;
 color: var(--p-dim);
}

.p-group {
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 14px;
 margin-bottom: 10px;
 overflow: hidden;
}
.p-group-h {
 padding: 10px 16px;
 font-size: .88rem;
 font-weight: 700;
 color: var(--p-blue);
 background: var(--p-card2);
 border-bottom: 1px solid var(--p-border);
}
.p-table { width: 100%; border-collapse: collapse; }
.p-table th {
 padding: 8px 16px;
 font-size: .68rem;
 font-weight: 600;
 text-transform: uppercase;
 letter-spacing: .04em;
 color: var(--p-dim);
 text-align: left;
 border-bottom: 1px solid var(--p-border);
}
.p-table th:last-child { text-align: right; }
.p-table td {
 padding: 12px 16px;
 border-bottom: 1px solid rgba(42,42,50,.6);
 vertical-align: middle;
}
.p-table tr:last-child td { border-bottom: none; }
.p-table tr:hover td { background: rgba(255,255,255,.02); }
.p-lot-title {
 color: #fff;
 text-decoration: none;
 font-weight: 600;
 font-size: .9rem;
}
.p-lot-title:hover { color: var(--p-green); }
.p-lot-meta { display: flex; gap: 6px; margin-top: 4px; flex-wrap: wrap; }
.p-lot-tag {
 font-size: .68rem;
 color: var(--p-dim);
 background: var(--p-card2);
 padding: 2px 7px;
 border-radius: 4px;
}
.p-lot-price {
 font-weight: 800;
 color: #fff;
 font-size: .95rem;
 white-space: nowrap;
 text-align: right;
}

.p-empty {
 padding: 36px 20px;
 text-align: center;
 background: var(--p-card);
 border: 1px dashed var(--p-border);
 border-radius: 14px;
 color: var(--p-dim);
}
.p-empty strong {
 display: block;
 color: var(--p-muted);
 margin-bottom: 4px;
 font-size: .95rem;
}

/* ========== REVIEWS ========== */
.p-rev-sum {
 display: flex;
 gap: 20px;
 align-items: center;
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 14px;
 padding: 16px 20px;
 margin-bottom: 10px;
 flex-wrap: wrap;
}
.p-rev-big {
 font-size: 2rem;
 font-weight: 800;
 color: var(--p-gold);
 line-height: 1;
}
.p-rev-stars { color: var(--p-gold); font-size: .9rem; margin: 4px 0; }
.p-rev-cnt { font-size: .78rem; color: var(--p-dim); }

.p-rev {
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 12px;
 padding: 14px 16px;
 margin-bottom: 8px;
}
.p-rev-top {
 display: flex;
 justify-content: space-between;
 gap: 8px;
 margin-bottom: 4px;
 flex-wrap: wrap;
}
.p-rev-author {
 font-weight: 700;
 color: #fff;
 text-decoration: none;
 font-size: .88rem;
}
.p-rev-author:hover { color: var(--p-green); }
.p-rev-date { font-size: .75rem; color: var(--p-dim); }
.p-rev-stars-row { color: var(--p-gold); font-size: .78rem; margin-bottom: 4px; }
.p-rev-text {
 font-size: .85rem;
 color: var(--p-text);
 white-space: pre-wrap;
 word-break: break-word;
}

/* ========== SIDEBAR ========== */
.p-side { display: flex; flex-direction: column; gap: 12px; }
.p-side-card {
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 14px;
 padding: 16px;
}
.p-side-title {
 font-size: .7rem;
 font-weight: 700;
 text-transform: uppercase;
 letter-spacing: .08em;
 color: var(--p-dim);
 margin-bottom: 12px;
 padding-bottom: 10px;
 border-bottom: 1px solid var(--p-border);
}
.p-side-row {
 display: flex;
 justify-content: space-between;
 align-items: center;
 padding: 6px 0;
 font-size: .85rem;
}
.p-side-row span:first-child { color: var(--p-muted); }
.p-side-row span:last-child { color: #fff; font-weight: 700; }
.p-side-row .gold { color: var(--p-gold); }
.p-side-row .green { color: var(--p-green); }
.p-side-about {
 font-size: .84rem;
 color: var(--p-muted);
 line-height: 1.55;
 margin: 0;
}
.p-side-about strong { color: #fff; }

/* ========== ACCOUNT BANNED (VK-style) ========== */
.p.is-banned .p-card {
 opacity: .95;
 filter: grayscale(.25);
}
.p.is-banned .p-avatar-photo,
.p.is-banned .p-avatar {
 filter: grayscale(1) contrast(.9);
 opacity: .7;
}
.p.is-frozen .p-avatar-photo,
.p.is-frozen .p-avatar {
 filter: grayscale(.85) brightness(1.05) sepia(.15) hue-rotate(180deg);
 opacity: .75;
}
.p.is-banned .p-avatar-deco,
.p.is-banned .p-card-bg,
.p.is-banned .p-card-bg-fade,
.p.is-banned .p-medals,
.p.is-banned .p-ver,
.p.is-banned .fp-badge:not(.fp-badge-banned):not(.p-role-chip),
.p.is-banned .p-title,
.p.is-frozen .p-avatar-deco,
.p.is-frozen .p-card-bg,
.p.is-frozen .p-card-bg-fade,
.p.is-frozen .p-medals,
.p.is-frozen .p-ver,
.p.is-frozen .fp-badge:not(.fp-badge-frozen):not(.p-role-chip),
.p.is-frozen .p-title {
 display: none !important;
}
.p.is-banned .p-role-chip,
.p.is-frozen .p-role-chip { display: none !important; }
.p.is-banned .p-presence,
.p.is-banned .p-presence-text,
.p.is-frozen .p-presence,
.p.is-frozen .p-presence-text {
 display: none !important;
}

/* Ник: бан - красный; заморозка - голубой + зачёркивание */
.p-name.nm-user-banned,
.nm-user-banned {
 color: #f87171 !important;
 text-decoration: none !important;
}
.p-name.nm-user-frozen,
.nm-user-frozen {
 color: #60a5fa !important;
 text-decoration: line-through !important;
 text-decoration-color: rgba(96,165,250,.55) !important;
 text-decoration-thickness: 1.5px;
}

/* Плашка «Заблокирован» - в духе admin users */
.fp-badge-banned {
 display: inline-flex !important;
 align-items: center;
 padding: 3px 12px;
 border-radius: 999px;
 font-size: .72rem;
 font-weight: 800;
 letter-spacing: .02em;
 border: 1px solid rgba(248,113,113,.35) !important;
 background: linear-gradient(135deg, #7f1d1d, #450a0a) !important;
 color: #fecaca !important;
 text-shadow: 0 1px 2px rgba(0,0,0,.4);
 box-shadow: 0 0 0 1px rgba(239,68,68,.12), 0 4px 12px rgba(127,29,29,.25);
 cursor: default;
}

.p-ban-banner,
.p-freeze-banner {
 position: relative;
 overflow: hidden;
 border-radius: 14px;
 margin: 0 0 14px;
 padding: 12px 14px;
 backdrop-filter: blur(14px) saturate(1.15);
 -webkit-backdrop-filter: blur(14px) saturate(1.15);
}
.p-ban-banner {
 background: linear-gradient(135deg, rgba(80,16,22,.5), rgba(24,12,14,.65));
 border: 1px dashed rgba(248,113,113,.5);
 box-shadow: inset 0 1px 0 rgba(254,202,202,.08), 0 10px 28px rgba(80,10,16,.22);
}
.p-freeze-banner {
 background: linear-gradient(135deg, rgba(30,58,120,.45), rgba(14,18,28,.65));
 border: 1px dashed rgba(96,165,250,.5);
 box-shadow: inset 0 1px 0 rgba(191,219,254,.08), 0 10px 28px rgba(15,30,80,.22);
}
.p-ban-banner-row,
.p-freeze-banner-row {
 position: relative;
 display: flex;
 align-items: flex-start;
 gap: 12px;
}
.p-ban-banner-icon,
.p-freeze-banner-icon {
 flex-shrink: 0;
 width: 36px;
 height: 36px;
 border-radius: 10px;
 display: grid;
 place-items: center;
}
.p-ban-banner-icon {
 color: #fecaca;
 background: rgba(127,29,29,.35);
 border: 1px dashed rgba(248,113,113,.45);
}
.p-freeze-banner-icon {
 color: #bfdbfe;
 background: rgba(30,64,175,.32);
 border: 1px dashed rgba(96,165,250,.45);
}
.p-ban-banner-icon svg,
.p-freeze-banner-icon svg { width: 18px; height: 18px; display: block; }
.p-ban-banner-body,
.p-freeze-banner-body { min-width: 0; flex: 1; text-align: left; }
.p-ban-banner-title,
.p-freeze-banner-title {
 margin: 0 0 4px;
 font-size: .95rem;
 font-weight: 750;
 letter-spacing: -.01em;
 line-height: 1.25;
}
.p-ban-banner-title { color: #fee2e2; }
.p-freeze-banner-title { color: #eff6ff; }
.p-ban-banner-sub,
.p-freeze-banner-sub {
 margin: 0;
 font-size: .82rem;
 line-height: 1.5;
}
.p-ban-banner-sub { color: rgba(254,226,226,.86); }
.p-freeze-banner-sub { color: rgba(219,234,254,.88); }
.p-freeze-banner-until {
 display: inline-block;
 margin-top: 6px;
 font-size: .75rem;
 font-weight: 650;
 color: #93c5fd;
}

.fp-badge-frozen {
 display: inline-flex !important;
 align-items: center;
 padding: 3px 12px;
 border-radius: 999px;
 font-size: .72rem;
 font-weight: 800;
 letter-spacing: .02em;
 background: linear-gradient(135deg,#3b82f6,#1e3a8a)!important;
 color: #fff!important;
 border: 1px solid rgba(147,197,253,.4)!important;
 box-shadow: 0 2px 10px rgba(37,99,235,.4), inset 0 1px 0 rgba(255,255,255,.2)!important;
 text-shadow: 0 1px 2px rgba(0,0,0,.35);
}
.p.is-frozen .p-stats,
.p.is-frozen .p-main,
.p.is-frozen .p-side-card:not(.p-side-card-keep),
.p.is-frozen .p-avatar-deco,
.p.is-frozen .p-card-bg,
.p.is-frozen .p-medals { opacity: .55; }
.p.is-frozen .p-avatar-photo { filter: grayscale(.35) brightness(.9); }
.p-name.nm-user-frozen {
 color: #60a5fa !important;
 text-decoration: line-through;
 text-decoration-color: rgba(96,165,250,.55);
 text-decoration-thickness: 1.5px;
}
.p.is-banned .p-stats,
.p.is-banned .p-main .p-group,
.p.is-banned .p-main .p-table,
.p.is-banned .p-main .p-rev,
.p.is-banned .p-main .p-rev-sum,
.p.is-banned .p-actions,
.p.is-frozen .p-stats,
.p.is-frozen .p-main .p-group,
.p.is-frozen .p-main .p-table,
.p.is-frozen .p-main .p-rev,
.p.is-frozen .p-main .p-rev-sum,
.p.is-frozen .p-actions {
 display: none !important;
}
.p.is-banned .p-main .p-section-title,
.p.is-frozen .p-main .p-section-title {
 opacity: .5;
}
.p-ban-empty {
 text-align: center;
 padding: 40px 16px;
 color: #71717a;
 font-size: .9rem;
}

/* ========== NULL SANCTIONS banners ========== */
.p-sanction {
 background: linear-gradient(135deg, rgba(239,68,68,.18), rgba(127,29,29,.12));
 border: 1px solid rgba(239,68,68,.55);
 border-radius: 14px;
 padding: 14px 16px;
 margin-bottom: 0;
 box-shadow: 0 0 24px -8px rgba(239,68,68,.35);
}
.p-sanction + .p-sanction { margin-top: 8px; }
.p-sanction-top {
 display: flex;
 align-items: center;
 gap: 10px;
 margin-bottom: 6px;
}
.p-sanction-icon {
 width: 28px;
 height: 28px;
 border-radius: 8px;
 background: rgba(239,68,68,.25);
 border: 1px solid rgba(239,68,68,.5);
 display: flex;
 align-items: center;
 justify-content: center;
 font-size: 14px;
 flex-shrink: 0;
}
.p-sanction-label {
 font-size: .82rem;
 font-weight: 800;
 letter-spacing: .02em;
 color: #f87171;
 line-height: 1.2;
}
.p-sanction-meta {
 font-size: .72rem;
 color: var(--p-dim);
 margin-top: 2px;
}
.p-sanction-reason {
 font-size: .8rem;
 color: var(--p-text);
 margin-top: 8px;
 padding-top: 8px;
 border-top: 1px solid rgba(239,68,68,.25);
 line-height: 1.45;
 word-break: break-word;
}
.p-sanction-expires {
 display: inline-block;
 margin-top: 6px;
 font-size: .72rem;
 font-weight: 600;
 color: #fca5a5;
 background: rgba(239,68,68,.12);
 padding: 2px 8px;
 border-radius: 6px;
}

/* ========== MODALS ========== */
.p-modal {
 position: fixed;
 inset: 0;
 background: rgba(0,0,0,.78);
 backdrop-filter: blur(10px);
 display: none;
 align-items: center;
 justify-content: center;
 z-index: 9999;
 padding: 16px;
}
.p-modal.is-open { display: flex; }
.p-modal-card {
 background: var(--p-card);
 border: 1px solid var(--p-border);
 border-radius: 16px;
 padding: 28px 24px;
 max-width: 380px;
 width: 100%;
 text-align: center;
 position: relative;
}
.p-modal-x {
 position: absolute;
 top: 10px;
 right: 10px;
 width: 30px;
 height: 30px;
 border-radius: 50%;
 border: 1px solid var(--p-border);
 background: var(--p-card2);
 color: var(--p-muted);
 cursor: pointer;
 font-size: 15px;
}
.p-modal-icon {
 width: 68px;
 height: 68px;
 margin: 0 auto 14px;
 border-radius: 50%;
 border: 2px solid var(--p-border);
 overflow: hidden;
 background: var(--p-card2);
}
.p-modal-icon img { width: 100%; height: 100%; object-fit: contain; }
.p-modal-icon--role {
 display: flex;
 align-items: center;
 justify-content: center;
 border: none !important;
 background: transparent !important;
}
.p-modal-icon--role img { width: 48px; height: 48px; object-fit: contain; }
.p-modal-title { font-size: 1.15rem; font-weight: 800; color: #fff; margin: 0 0 8px; }
.p-modal-badge {
 display: inline-block;
 padding: 3px 12px;
 border-radius: 999px;
 font-size: .68rem;
 font-weight: 700;
 text-transform: uppercase;
 background: var(--p-card2);
 border: 1px solid var(--p-border);
 color: var(--p-muted);
 margin-bottom: 12px;
}
.p-modal-desc { font-size: .88rem; color: var(--p-text); margin: 0; line-height: 1.55; }

@media (max-width: 860px) {
 .p-layout { grid-template-columns: 1fr; }
 .p-stats { grid-template-columns: repeat(3, 1fr); }
}
@media (max-width: 520px) {
 .p-stats { grid-template-columns: repeat(2, 1fr); }
 .p-card { flex-direction: column; text-align: center; padding: 22px 18px; }
 .p-name-row, .p-badges { justify-content: center; }
 .p-actions { width: 100%; }
 .p-btn { flex: 1; }
}
</style>

<div class="p<?= !empty($isOfficialSystem) ? ' nm-official-system' : '' ?><?= empty($isOfficialSystem) && !empty($isAccountBanned) ? ' is-banned' : (empty($isOfficialSystem) && !empty($isAccountFrozen) ? ' is-frozen' : '') ?>">

 <?php if (empty($isOfficialSystem) && !empty($isAccountBanned)): ?>
 <div class="p-ban-banner" role="status">
 <div class="p-ban-banner-row">
 <div class="p-ban-banner-icon" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><path d="M4.93 4.93l14.14 14.14"/></svg>
 </div>
 <div class="p-ban-banner-body">
 <h2 class="p-ban-banner-title">Этот аккаунт заблокирован</h2>
 <p class="p-ban-banner-sub">Вы не можете просматривать этот профиль. Доступ ограничен из‑за нарушения правил. Информация об аккаунте скрыта.</p>
 </div>
 </div>
 </div>
 <?php elseif (empty($isOfficialSystem) && !empty($isAccountFrozen)): ?>
 <div class="p-freeze-banner" role="status">
 <div class="p-freeze-banner-row">
 <div class="p-freeze-banner-icon" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 2v20M2 12h20M4.93 4.93l14.14 14.14M19.07 4.93L4.93 19.07"/></svg>
 </div>
 <div class="p-freeze-banner-body">
 <h2 class="p-freeze-banner-title">Этот аккаунт временно ограничен</h2>
 <p class="p-freeze-banner-sub">Профиль находится на проверке. Часть информации скрыта до завершения проверки.</p>
 <?php if (!empty($banExpiresAt)): ?>
 <div class="p-freeze-banner-until">Ограничение действует до <?= e($banExpiresAt) ?></div>
 <?php endif; ?>
 </div>
 </div>
 </div>
 <?php endif; ?>

 <div class="p-card<?= $badgeUrl !== '' ? ' has-badge-bg' : '' ?>">
 <?php if ($badgeUrl !== ''): ?>
 <img class="p-card-bg" src="<?= e($badgeUrl) ?>" alt="" loading="lazy">
 <div class="p-card-bg-fade"></div>
 <?php endif; ?>
 <div class="p-avatar">
 <?php if ($avatarUrl !== ''): ?>
 <img class="p-avatar-photo" src="<?= e($avatarUrl) ?>" alt="<?= e($username) ?>" loading="lazy">
 <?php else: ?>
 <?= e($initials) ?>
 <?php endif; ?>
 <?php if ($decorationUrl !== ''): ?>
 <img class="p-avatar-deco" src="<?= e($decorationUrl) ?>" alt="" loading="lazy">
 <?php endif; ?>
 <i class="p-avatar-dot p-presence <?= $presenceCode === 'online' ? 'on' : ($presenceCode === 'offline' ? 'off' : '') ?>"
 style="--ps-color:<?= e($presenceColor) ?>"
 title="<?= e($presenceLabel) ?>"><?php if ($presenceIcon !== ''): ?><?= nm_presence_icon_svg($presenceIcon, 13) ?><?php endif; ?></i>
 </div>

 <div class="p-info">
 <div class="p-name-row">
 <h1 class="p-name<?= !empty($isAccountBanned) ? ' nm-user-banned' : (!empty($isAccountFrozen) ? ' nm-user-frozen' : '') ?>"><?= e($username) ?></h1>
 <?php if (!empty($ageBadge) && empty($isOfficialSystem)): ?>
 <button type="button"
 class="p-age"
 title="<?= e($ageBadge['name']) ?> · <?= e($ageBadge['label_years']) ?>"
 data-age-open
 aria-label="Значок возраста аккаунта">
 <img src="<?= e($ageBadge['url']) ?>" alt="<?= e($ageBadge['name']) ?>" width="22" height="22" loading="lazy">
 </button>
 <?php endif; ?>
 <?php if ($verificationInfo && empty($isOfficialSystem)): ?>
 <button type="button" class="p-ver p-ver-<?= e($verificationInfo['color']) ?>"
 title="<?= e($verificationInfo['title']) ?>"
 data-vopen
 data-vtitle="<?= e($verificationInfo['title']) ?>"
 data-vbadge="<?= e($verificationInfo['short']) ?>"
 data-vdesc="<?= e($verificationInfo['description']) ?>"
 data-vicon="/../assets/img/<?= e($verificationInfo['icon_file']) ?>">
 <img src="/../assets/img/<?= e($verificationInfo['icon_file']) ?>" alt="" loading="lazy">
 </button>
 <?php endif; ?>
 <?php if (!empty($profileMedals) && empty($isOfficialSystem)): ?>
 <span class="p-medals">
 <?php foreach ($profileMedals as $pm):
 $pmName = (string)($pm['medal_name'] ?? $pm['medal_id']);
 $pmColor = (string)($pm['medal_color'] ?? '#c9843a');
 $pmRarity = (string)($pm['medal_rarity'] ?? '');
 $pmHow = (string)($pm['medal_how'] ?? '');
 $pmDesc = (string)($pm['medal_desc'] ?? '');
 $isMain = !empty($pm['is_main']);
 ?>
 <button type="button"
 class="p-medal<?= $isMain ? ' is-main' : '' ?>"
 style="--mc:<?= e($pmColor) ?>"
 title="<?= e($pmName) ?>"
 data-mopen
 data-mtitle="<?= e($pmName) ?>"
 data-mbadge="<?= e($pmRarity) ?>"
 data-mdesc="<?= e($pmDesc !== '' ? $pmDesc : $pmHow) ?>"
 data-mhow="<?= e($pmHow) ?>"
 data-micon="<?= e(nm_profile_medal_svg($pm, 96)) ?>">
 <img src="<?= e(nm_profile_medal_svg($pm, 64)) ?>" alt="<?= e($pmName) ?>" loading="lazy">
 </button>
 <?php endforeach; ?>
 </span>
 <?php endif; ?>
 </div>
 <div class="p-meta">
 <span class="p-presence-text" style="color:<?= e($presenceColor) ?>"><?= e(mb_strtolower($presenceLabel, 'UTF-8')) ?></span>
 · ID <code><?= e($profile['public_id']) ?></code>
 · с <?= e($joinedAt) ?>
 <?php if ($ratingCount > 0): ?>
 · <strong style="color:var(--p-gold)"><?= e(number_format($ratingAvg, 1, '.', '')) ?> ★</strong>
 <?php endif; ?>
 </div>

 <div class="p-badges">
 <?php if (!empty($isAccountBanned)): ?>
 <span class="fp-badge fp-badge-banned" title="Аккаунт заблокирован">Заблокирован</span>
 <?php elseif (!empty($isAccountFrozen)): ?>
 <span class="fp-badge fp-badge-frozen" title="Аккаунт заморожен">Заморожен</span>
 <?php else: ?>
 <?php if (!empty($isOfficialSystem)): ?>
 <a href="/help/" class="fp-badge nm-official-badge p-role-chip" id="nmOfficialBadge"
 aria-describedby="nmOfficialTip">
 <span class="nm-official-ico" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 10.99h7c-.53 4.12-3.28 7.79-7 8.94V12H5V6.3l7-3.11v8.8z"/></svg>
 </span>
 <span>Официально</span>
 </a>
 <?php else: ?>
 <button type="button"
 class="fp-badge fp-badge-<?= e($badgeKey) ?> p-role-chip"
 title="<?= e($roleInfo['label']) ?>"
 data-ropen
 data-rtitle="<?= e($roleInfo['label']) ?>"
 data-rkey="<?= e($badgeKey) ?>"
 data-rdesc="<?= e($roleDesc) ?>"
 data-rstaff="<?= !empty($isStaffRole) ? '1' : '0' ?>"
 <?php
 if (function_exists('nm_role_gradient')) {
 [$__c1,$__c2] = nm_role_gradient($badgeKey);
 echo ' style="background:linear-gradient(135deg,'.e($__c1).','.e($__c2).')!important;color:#fff!important;border:none!important;"';
 }
 ?>>
 <?= e($roleInfo['label']) ?>
 </button>
 <?php endif; ?>
 <?php if (!empty($custRoleInfo)): ?>
 <span class="fp-badge fp-badge-cust fp-badge-cust-<?= e($custRoleCode) ?>"
 title="Кастомная роль: <?= e((string)$custRoleInfo['label']) ?>"
 style="background:<?= e((string)$custRoleInfo['gradient']) ?>;color:#fff;border:none;text-shadow:0 1px 2px rgba(0,0,0,.35);box-shadow:0 0 0 1px rgba(255,255,255,.12),0 4px 12px rgba(0,0,0,.25);">
 <?= e((string)$custRoleInfo['label']) ?>
 </span>
 <?php endif; ?>
 <?php if ($premiumInfo && empty($isOfficialSystem)): ?>
 <span class="fp-badge fp-badge-<?= e(mb_strtolower((string)$premiumInfo['label'], 'UTF-8')) ?>">
 <?= e($premiumInfo['label']) ?>
 </span>
 <?php endif; ?>
 <?php if ($profileTitle !== ''): ?>
 <span class="p-title r-<?= e($profileTitleRarity) ?>" title="Титул · <?= e($profileTitleRarity) ?>" style="--pt-c:<?= e($profileTitleColor) ?>">
 <?= e($profileTitle) ?><?php if ($profileTitleNum > 0): ?> <span class="p-title-num">#<?= (int)$profileTitleNum ?></span><?php endif; ?>
 </span>
 <?php endif; ?>
 <?php endif; ?>
 </div>
 </div>

 <div class="p-actions">
 <?php if ($isOwner): ?>
 <a href="/account/settings" class="p-btn p-btn-outline">Настройки</a>
 <a href="/marketplace" class="p-btn p-btn-primary">Создать</a>
 <?php else: ?>
 <form method="post" action="/messages/start/<?= (int)$profile['id'] ?>" style="margin:0">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
 <button type="submit" class="p-btn p-btn-primary">Написать</button>
 </form>
 <?php endif; ?>
 </div>

 </div>

 <div class="p-stats">
 <div class="p-stat">
 <div class="p-stat-val gold"><?= $ratingCount > 0 ? e(number_format($ratingAvg, 1, '.', '')) : ' - ' ?></div>
 <div class="p-stat-lbl">Рейтинг</div>
 </div>
 <div class="p-stat">
 <div class="p-stat-val"><?= (int)$ratingCount ?></div>
 <div class="p-stat-lbl">Отзывов</div>
 </div>
 <div class="p-stat">
 <div class="p-stat-val green"><?= (int)$stats['sales'] ?></div>
 <div class="p-stat-lbl">Продаж</div>
 </div>
 <div class="p-stat">
 <div class="p-stat-val"><?= (int)$stats['purchases'] ?></div>
 <div class="p-stat-lbl">Покупок</div>
 </div>
 <div class="p-stat">
 <div class="p-stat-val"><?= (int)$lotsCount ?></div>
 <div class="p-stat-lbl">Лотов</div>
 </div>
 </div>

 <div class="p-layout">
 <div class="p-main">
 <?php if (!empty($isAccountBanned) || !empty($isAccountFrozen)): ?>
 <div class="p-ban-empty">
 <?= !empty($isAccountFrozen)
 ? 'Контент профиля скрыт: аккаунт временно ограничен и находится на проверке.'
 : 'Контент профиля скрыт: аккаунт заблокирован, информация недоступна.' ?>
 </div>
 <?php else: ?>
 <div class="p-section-title">
 Предложения
 <span><?= (int)$lotsCount ?></span>
 </div>

 <?php if (empty($lotsByCategory)): ?>
 <div class="p-empty"><strong>Нет предложений</strong>Лоты не выставлены</div>
 <?php else: ?>
 <?php foreach ($lotsByCategory as $cat => $catLots): ?>
 <div class="p-group">
 <div class="p-group-h"><?= e($cat) ?></div>
 <table class="p-table">
 <thead><tr><th>Описание</th><th>Цена</th></tr></thead>
 <tbody>
 <?php foreach ($catLots as $lot):
 $lotHref = (string)($lot['_href'] ?? ('/lot/' . (int)$lot['id']));
 $lotDel = (string)($lot['_delivery'] ?? ($lot['delivery'] ?? ''));
 ?>
 <tr>
 <td>
 <a class="p-lot-title" href="<?= e($lotHref) ?>"><?= e((string)$lot['title']) ?></a>
 <div class="p-lot-meta">
 <?php if ($lotDel !== ''): ?>
 <span class="p-lot-tag"><?= e($lotDel) ?></span>
 <?php endif; ?>
 <span class="p-lot-tag"><?= (int)($lot['stock'] ?? 0) ?> шт.</span>
 </div>
 </td>
 <td class="p-lot-price"><?= number_format((float)($lot['price'] ?? 0), 0, '.', ' ') ?> ₽</td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>

 <div class="p-section-title" style="margin-top:20px" id="reviews">
 Отзывы
 <span><?= (int)$ratingCount ?></span>
 </div>
 <?php if (empty($reviews)): ?>
 <div class="p-empty"><strong>Нет отзывов</strong></div>
 <?php else: ?>
 <div class="p-rev-sum">
 <div>
 <div class="p-rev-big"><?= e(number_format($ratingAvg, 1, '.', '')) ?></div>
 <div class="p-rev-stars"><?= str_repeat('★', (int)round($ratingAvg)) ?><?= str_repeat('☆', 5 - (int)round($ratingAvg)) ?></div>
 <div class="p-rev-cnt"><?= (int)$ratingCount ?> отзывов</div>
 </div>
 </div>
 <?php foreach (array_slice($reviews, 0, 4) as $r): ?>
 <div class="p-rev">
 <div class="p-rev-top">
 <a class="p-rev-author" href="/users/<?= e($r['author_public_id']) ?>/"><?= e($r['author']) ?></a>
 <span class="p-rev-date"><?= e($r['date']) ?></span>
 </div>
 <div class="p-rev-stars-row"><?= str_repeat('★', (int)$r['rating']) ?><?= str_repeat('☆', 5 - (int)$r['rating']) ?></div>
 <?php if ($r['text'] !== ''): ?>
 <div class="p-rev-text"><?= e(mb_strimwidth($r['text'], 0, 160, '…', 'UTF-8')) ?></div>
 <?php endif; ?>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>
 <?php endif; ?>
 </div>

 <aside class="p-side">
 <?php if (!empty($activeSanctions)): ?>
 <?php foreach ($activeSanctions as $san): ?>
 <div class="p-sanction">
 <div class="p-sanction-top">
 <div class="p-sanction-icon">⚠</div>
 <div>
 <div class="p-sanction-label" style="color:<?= e($san['color']) ?>"><?= e($san['label']) ?></div>
 <div class="p-sanction-meta"><?= e($san['short']) ?> · с <?= e($san['created']) ?></div>
 </div>
 </div>
 <div class="p-sanction-reason">
 <?= e($san['desc']) ?>
 <?php if ($san['reason'] !== ''): ?>
 <br><strong>Причина:</strong> <?= e($san['reason']) ?>
 <?php endif; ?>
 </div>
 <?php if ($san['expires']): ?>
 <div class="p-sanction-expires">До <?= e($san['expires']) ?></div>
 <?php else: ?>
 <div class="p-sanction-expires">Бессрочно</div>
 <?php endif; ?>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>

 <div class="p-side-card">
 <div class="p-side-title">Информация</div>
 <div class="p-side-row"><span>Статус</span><span class="p-presence-side" style="--ps-color:<?= e($presenceColor) ?>;color:<?= e($presenceColor) ?>"><i></i><?= e($presenceLabel) ?></span></div>
 <div class="p-side-row"><span>Рейтинг</span><span class="gold"><?= $ratingCount > 0 ? e(number_format($ratingAvg, 1, '.', '')) . ' ★' : ' - ' ?></span></div>
 <div class="p-side-row"><span>Отзывы</span><span><?= (int)$ratingCount ?></span></div>
 <div class="p-side-row"><span>Продажи</span><span><?= (int)$stats['sales'] ?></span></div>
 <div class="p-side-row"><span>Лоты</span><span><?= (int)$lotsCount ?></span></div>
 <div class="p-side-row"><span>На сайте с</span><span style="font-size:.8rem"><?= e($joinedAt) ?></span></div>
 </div>

 <div class="p-side-card">
 <div class="p-side-title">О продавце</div>
 <p class="p-side-about">
 <strong><?= e($username) ?></strong> - на NULLMARKET с <?= e($joinedAt) ?>.
 Роль: <strong><?= e($roleInfo['label']) ?></strong><?php if ($premiumInfo && empty($isOfficialSystem)): ?>,
 подписка <strong style="color:<?= e($premiumInfo['color']) ?>"><?= e($premiumInfo['label']) ?></strong><?php endif; ?>.
 </p>
 <p class="p-side-about" style="margin-top:10px">
 Сделки через эскроу. Оплата - после подтверждения.
 </p>
 </div>
 </aside>
 </div>
</div>

<div class="p-age-modal" id="pAgeModal" aria-hidden="true">
 <div class="p-age-sheet" role="dialog" aria-modal="true" aria-labelledby="pAgeTitle">
 <div class="p-age-sheet-head">
 <div class="p-age-head-left">
 <div class="p-age-head-av">
 <?php if ($avatarUrl !== ''): ?>
 <img src="<?= e($avatarUrl) ?>" alt="">
 <?php else: ?>
 <?= e($initials) ?>
 <?php endif; ?>
 </div>
 <div>
 <h2 id="pAgeTitle"><?= $isOwner ? 'Ваши значки' : ('Значки пользователя ' . e($username)) ?></h2>
 <p><?= $isOwner
 ? 'Просматривайте свою коллекцию и узнавайте, какие ещё значки можно получить.'
 : 'Посмотрите, что есть в этой коллекции, и узнайте, какие ещё можно получить.' ?></p>
 </div>
 </div>
 <button type="button" class="p-age-x" data-age-close aria-label="Закрыть">×</button>
 </div>
 <div class="p-age-body">
 <aside class="p-age-side">
 <div class="p-age-grid" id="pAgeGrid">
 <?php if (!empty($ageBadge) && empty($isOfficialSystem)): ?>
 <button type="button"
 class="p-age-cell is-owned is-active"
 data-age-tier="<?= (int)$ageBadge['tier'] ?>"
 data-age-name="<?= e($ageBadge['name']) ?>"
 data-age-url="<?= e($ageBadge['url']) ?>"
 data-age-rarity="<?= e($ageBadge['rarity']) ?>"
 data-age-years="<?= e($ageBadge['label_years']) ?>"
 data-age-owned="1"
 data-age-since="<?= e($ageBadge['since']) ?>"
 data-age-kind="age"
 data-age-tip="Возраст учётной записи · <?= e($ageBadge['name']) ?>. Ниже - все уровни возраста."
 title="<?= e($ageBadge['name']) ?> · <?= e($ageBadge['label_years']) ?>">
 <img src="<?= e($ageBadge['url']) ?>" alt="<?= e($ageBadge['name']) ?>" width="26" height="26" loading="lazy">
 </button>
 <?php endif; ?>
 <?php
 $__catPb = function_exists('nm_profile_badges_catalog') ? nm_profile_badges_catalog() : [];
 foreach ($grantedProfileBadges as $__gb):
 $__meta = $__catPb[$__gb['badge_code']] ?? null;
 if (!$__meta) continue;
 if (($__gb['badge_code'] ?? '') === 'staff') continue;
 $__url = function_exists('nm_profile_badge_asset') ? nm_profile_badge_asset($__meta['file']) : ('/assets/profile_badges/' . $__meta['file']);
 $__since = !empty($__gb['created_at']) ? date('d.m.Y', strtotime((string)$__gb['created_at'])) : '';
 ?>
 <button type="button"
 class="p-age-cell is-owned"
 data-age-kind="other"
 data-age-name="<?= e($__meta['name']) ?>"
 data-age-url="<?= e($__url) ?>"
 data-age-rarity="<?= e($__meta['rarity']) ?>"
 data-age-years="<?= e($__meta['rarity']) ?>"
 data-age-owned="1"
 data-age-since="<?= e($__since) ?>"
 data-age-tip="<?= e($__meta['desc']) ?>"
 title="<?= e($__meta['name']) ?>">
 <img src="<?= e($__url) ?>" alt="<?= e($__meta['name']) ?>" width="26" height="26" loading="lazy">
 </button>
 <?php endforeach; ?>
 <?php foreach ($extraBadgeList as $ex):
 $exOwned = !empty($extraOwned[$ex['unlock']]);
 $exUrl = '/assets/age_badges/' . $ex['file'];
 ?>
 <button type="button"
 class="p-age-cell<?= $exOwned ? ' is-owned' : ' is-locked' ?>"
 data-age-tier="extra-<?= e($ex['id']) ?>"
 data-age-name="<?= e($ex['name']) ?>"
 data-age-url="<?= e($exUrl) ?>"
 data-age-rarity="<?= e($ex['rarity']) ?>"
 data-age-years="<?= e($ex['rarity']) ?>"
 data-age-owned="<?= $exOwned ? '1' : '0' ?>"
 data-age-since=""
 data-age-kind="other"
 data-age-tip="<?= e($ex['desc']) ?>"
 <?= $exOwned ? '' : 'disabled' ?>
 title="<?= e($ex['name']) ?>">
 <img src="<?= e($exUrl) ?>" alt="<?= e($ex['name']) ?>" width="26" height="26" loading="lazy">
 </button>
 <?php endforeach; ?>
 </div>
 </aside>
 <div class="p-age-main">
 <div class="p-age-main-icon">
 <img id="pAgeIcon" src="<?= e($ageBadge['url'] ?? '/assets/age_badges/year_1.svg') ?>" alt="" width="108" height="108">
 </div>
 <p class="p-age-kicker">Возраст учётной записи</p>
 <h3 class="p-age-main-name" id="pAgeName"><?= e($ageBadge['name'] ?? 'Зернышко') ?></h3>
 <p class="p-age-main-sub" id="pAgeSub">
 <?php if ($ageBadge && empty($isOfficialSystem)): ?>
 <?= e($ageBadge['label_years']) ?> · Получен <?= e($ageBadge['since']) ?>
 <span class="p-age-rarity" id="pAgeRarity"><?= e($ageBadge['rarity']) ?></span>
 <?php else: ?>
 Значок появится через год с момента регистрации
 <?php endif; ?>
 </p>
 <div class="p-age-tip" id="pAgeTip">
 <?php if ($ageBadge && empty($isOfficialSystem)): ?>
 Используйте учётную запись NULLMARKET дольше, чтобы открывать новые значки возраста.
 <?php else: ?>
 Используйте учётную запись NULLMARKET в течение 1 года, чтобы открыть первый значок.
 <?php endif; ?>
 </div>
 <div class="p-age-progress" id="pAgeProgress">
 <div class="p-age-progress-title">Прогресс возраста<?= $isOwner ? '' : (' · ' . e($username)) ?></div>
 <div class="p-age-progress-grid">
 <?php foreach ($ageBadgeList as $tier => $meta):
 $owned = $ageYears >= (int)$tier;
 $url = '/assets/age_badges/' . $meta['file'];
 $yLabel = (int)$tier >= 10 ? 'От 10 лет' : ((int)$tier === 1 ? '1 год' : ((int)$tier >= 2 && (int)$tier <= 4 ? (int)$tier . ' года' : (int)$tier . ' лет'));
 $gotAt = $ageTierDates[(int)$tier] ?? '';
 ?>
 <button type="button"
 class="p-age-prog-item<?= $owned ? ' is-owned' : '' ?>"
 <?= $owned ? '' : 'disabled' ?>
 data-age-tier="<?= (int)$tier ?>"
 data-age-name="<?= e($meta['name']) ?>"
 data-age-url="<?= e($url) ?>"
 data-age-rarity="<?= e($meta['rarity']) ?>"
 data-age-years="<?= e($yLabel) ?>"
 data-age-owned="<?= $owned ? '1' : '0' ?>"
 data-age-since="<?= $owned ? e($gotAt) : '' ?>"
 data-age-kind="age"
 data-age-tip="Уровень возраста · <?= e($meta['name']) ?><?= $gotAt !== '' ? ('. Получен ' . e($gotAt)) : '' ?>">
 <img src="<?= e($url) ?>" alt="" width="28" height="28" loading="lazy">
 <span><strong><?= e($meta['name']) ?></strong><?= e($yLabel) ?><?php if ($owned && $gotAt !== ''): ?><em class="p-age-got"><?= e($gotAt) ?></em><?php endif; ?></span>
 </button>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 </div>
 <div class="p-age-foot">
 <button type="button" class="p-age-foot-btn" data-age-close><?= $isOwner ? 'Посмотреть свои значки' : 'Закрыть' ?></button>
 </div>
 </div>
</div>
<div class="p-modal" id="pVModal">
 <div class="p-modal-card">
 <button type="button" class="p-modal-x" data-vclose>×</button>
 <div class="p-modal-icon"><img src="" alt="" id="pVImg"></div>
 <h2 class="p-modal-title" id="pVTitle"> - </h2>
 <div class="p-modal-badge" id="pVBadge"> - </div>
 <p class="p-modal-desc" id="pVDesc"> - </p>
 </div>
</div>

<div class="p-modal" id="pRModal">
 <div class="p-modal-card">
 <button type="button" class="p-modal-x" data-rclose>×</button>
 <div class="p-modal-icon p-modal-icon--role" id="pRIconWrap">
 <img src="https://cdn.jsdelivr.net/gh/mezotv/discord-badges@main/assets/discord-staff.svg" alt="Staff" width="48" height="48" loading="lazy">
 </div>
 <h2 class="p-modal-title" id="pRTitle"> - </h2>
 <div class="p-modal-badge" id="pRBadge">Сотрудник NULLMARKET</div>
 <p class="p-modal-desc" id="pRDesc"> - </p>
 </div>
</div>

<div class="p-modal" id="pMModal">
 <div class="p-modal-card">
 <button type="button" class="p-modal-x" data-mclose>×</button>
 <div class="p-modal-icon"><img src="" alt="" id="pMImg"></div>
 <h2 class="p-modal-title" id="pMTitle"> - </h2>
 <div class="p-modal-badge" id="pMBadge"> - </div>
 <p class="p-modal-desc" id="pMDesc"> - </p>
 <p class="p-modal-desc" id="pMHow" style="margin-top:8px;opacity:.7;font-size:.8rem"></p>
 </div>
</div>

<script>
(function () {
 var m = document.getElementById('pVModal');
 var rm = document.getElementById('pRModal');
 var mm = document.getElementById('pMModal');
 function openV(el) {
 if (!m) return;
 document.getElementById('pVImg').src = el.getAttribute('data-vicon') || '';
 document.getElementById('pVTitle').textContent = el.getAttribute('data-vtitle') || '';
 document.getElementById('pVBadge').textContent = el.getAttribute('data-vbadge') || '';
 document.getElementById('pVDesc').textContent = el.getAttribute('data-vdesc') || '';
 m.classList.add('is-open');
 }
 function closeV() { if (m) m.classList.remove('is-open'); }
 function openR(el) {
 if (!rm) return;
 document.getElementById('pRTitle').textContent = el.getAttribute('data-rtitle') || '';
 var isStaff = el.getAttribute('data-rstaff') === '1';
 document.getElementById('pRBadge').textContent = isStaff ? 'Сотрудник NULLMARKET' : 'Участник';
 document.getElementById('pRDesc').textContent = el.getAttribute('data-rdesc') || '';
 rm.classList.add('is-open');
 }
 function closeR() { if (rm) rm.classList.remove('is-open'); }
 function openM(el) {
 if (!mm) return;
 document.getElementById('pMImg').src = el.getAttribute('data-micon') || '';
 document.getElementById('pMTitle').textContent = el.getAttribute('data-mtitle') || '';
 document.getElementById('pMBadge').textContent = el.getAttribute('data-mbadge') || 'Медаль';
 document.getElementById('pMDesc').textContent = el.getAttribute('data-mdesc') || '';
 document.getElementById('pMHow').textContent = el.getAttribute('data-mhow') || '';
 mm.classList.add('is-open');
 }
 function closeM() { if (mm) mm.classList.remove('is-open'); }
 document.querySelectorAll('[data-vopen]').forEach(function (b) {
 b.addEventListener('click', function (e) { e.preventDefault(); openV(b); });
 });
 document.querySelectorAll('[data-ropen]').forEach(function (b) {
 b.addEventListener('click', function (e) { e.preventDefault(); openR(b); });
 });
 document.querySelectorAll('[data-mopen]').forEach(function (b) {
 b.addEventListener('click', function (e) { e.preventDefault(); openM(b); });
 });
 if (m) {
 m.querySelectorAll('[data-vclose]').forEach(function (b) { b.addEventListener('click', closeV); });
 m.addEventListener('click', function (e) { if (e.target === m) closeV(); });
 }
 if (rm) {
 rm.querySelectorAll('[data-rclose]').forEach(function (b) { b.addEventListener('click', closeR); });
 rm.addEventListener('click', function (e) { if (e.target === rm) closeR(); });
 }
 if (mm) {
 mm.querySelectorAll('[data-mclose]').forEach(function (b) { b.addEventListener('click', closeM); });
 mm.addEventListener('click', function (e) { if (e.target === mm) closeM(); });
 }
 document.addEventListener('keydown', function (e) {
 if (e.key === 'Escape') { closeV(); closeR(); closeM(); }
 });
})();

(function () {
 var modal = document.getElementById('pAgeModal');
 if (!modal) return;
 var icon = document.getElementById('pAgeIcon');
 var nameEl = document.getElementById('pAgeName');
 var subEl = document.getElementById('pAgeSub');
 var tipEl = document.getElementById('pAgeTip');
 var rarityEl = document.getElementById('pAgeRarity');

 function openAge() {
 modal.classList.add('is-open');
 modal.setAttribute('aria-hidden', 'false');
 var prog = document.getElementById('pAgeProgress');
 var active = modal.querySelector('.p-age-cell.is-active');
 var kind = active ? (active.getAttribute('data-age-kind') || 'age') : 'age';
 if (prog) prog.style.display = (kind === 'age') ? '' : 'none';
 }
 function closeAge() {
 modal.classList.remove('is-open');
 modal.setAttribute('aria-hidden', 'true');
 }
 function selectCell(btn) {
 if (!btn || btn.getAttribute('data-age-owned') !== '1') return;
 modal.querySelectorAll('.p-age-cell').forEach(function (c) { c.classList.remove('is-active'); });
 if (btn.classList.contains('p-age-cell')) btn.classList.add('is-active');
 var url = btn.getAttribute('data-age-url') || '';
 var nm = btn.getAttribute('data-age-name') || '';
 var years = btn.getAttribute('data-age-years') || '';
 var rarity = btn.getAttribute('data-age-rarity') || '';
 var since = btn.getAttribute('data-age-since') || '';
 var kind = btn.getAttribute('data-age-kind') || 'age';
 if (icon) icon.src = url;
 if (nameEl) nameEl.textContent = nm;
 if (subEl) {
 subEl.innerHTML = years + (since ? ' · Получен ' + since : '') +
 (rarity ? ' <span class="p-age-rarity">' + rarity + '</span>' : '');
 }
 if (tipEl) {
 var tip = btn.getAttribute('data-age-tip');
 tipEl.textContent = tip || ('Возраст учётной записи · ' + nm + '. Чем дольше аккаунт, тем выше значок.');
 }
 var prog = document.getElementById('pAgeProgress');
 if (prog) {
 if (kind === 'age') prog.style.display = '';
 else prog.style.display = 'none';
 }
 }
 document.querySelectorAll('[data-age-open]').forEach(function (b) {
 b.addEventListener('click', function (e) {
 e.preventDefault();
 e.stopPropagation();
 openAge();
 });
 });
 modal.querySelectorAll('[data-age-close]').forEach(function (b) {
 b.addEventListener('click', closeAge);
 });
 modal.addEventListener('click', function (e) {
 if (e.target === modal) closeAge();
 });
 modal.querySelectorAll('.p-age-cell, .p-age-prog-item').forEach(function (b) {
 b.addEventListener('click', function () { selectCell(b); });
 });
 document.addEventListener('keydown', function (e) {
 if (e.key === 'Escape') closeAge();
 });
})();

</script>

<?php if (function_exists('nm_role_gradients_css')): ?>
<style><?= nm_role_gradients_css() ?>
/* Official badge + fixed body tooltip (no overflow clip) */
.nm-official-badge{
 display:inline-flex!important;align-items:center;gap:6px;
 height:22px;padding:0 8px 0 6px!important;border-radius:4px!important;
 text-decoration:none!important;font-weight:500!important;font-size:12px!important;
 line-height:22px;letter-spacing:0;color:#fff!important;
 background:#5865f2!important;
 border:none!important;box-shadow:none!important;
 position:relative;cursor:pointer;vertical-align:middle;
 font-family:inherit;
}
.nm-official-badge:hover{filter:brightness(1.08);color:#fff!important;text-decoration:none!important}
.nm-official-badge .nm-official-ico{
 display:inline-flex;width:14px;height:14px;align-items:center;justify-content:center;
 margin-right:2px;opacity:1;color:#fff;
}
.nm-official-badge .nm-official-ico svg{width:14px;height:14px;display:block}
.nm-official-tip{
 position:fixed;z-index:99999;width:min(320px,calc(100vw - 16px));
 padding:12px 14px;border-radius:8px;pointer-events:none;
 background:#1b1c20;color:#dbdee1;border:1px solid #3a3c43;
 box-shadow:0 12px 32px rgba(0,0,0,.45);
 font-size:12px;line-height:1.45;text-align:left;white-space:normal;
 opacity:0;visibility:hidden;transition:opacity .12s ease;
}
.nm-official-tip.is-on{opacity:1;visibility:visible}
.nm-official-tip .nm-ot-title{color:#fff;font-weight:700;font-size:13px;margin-bottom:4px}
.nm-official-tip .nm-ot-sub{color:#b5bac1;margin-bottom:8px}
.nm-official-tip .nm-ot-sub b{color:#fff}
.nm-official-tip .nm-ot-body{color:#b5bac1;margin-bottom:8px}
.nm-official-tip .nm-ot-list{color:#b5bac1;margin:0 0 8px;display:grid;gap:3px}
.nm-official-tip .nm-ot-foot{color:#949ba4;font-size:11px;border-top:1px solid #3a3c43;padding-top:8px}
.nm-official-system .p-avatar-deco,
.nm-official-system .avatar-decoration,
.nm-official-system .qq-frame,
.nm-official-system .p-ban-banner,
.nm-official-system .p-freeze-banner,
.nm-official-system .fp-badge-banned,
.nm-official-system .fp-badge-frozen,
.nm-official-system .p-title,
.nm-official-system .fp-badge-cust,
.nm-official-system .p-age,
.nm-official-system .p-medals{display:none!important}
.nm-official-system.is-banned,
.nm-official-system.is-frozen{filter:none!important}
</style>
<?php endif; ?>


<div id="nmOfficialTip" class="nm-official-tip" role="tooltip" hidden>
 <div class="nm-ot-title">Официальный аккаунт платформы</div>
 <div class="nm-ot-sub">Профиль принадлежит <b>NULLMARKET</b></div>
 <div class="nm-ot-body">Это аккаунт самой платформы: системные уведомления, служебные операции и официальные ответы пользователям.</div>
 <div class="nm-ot-list">
 <div>• Не является сотрудником состава</div>
 <div>• Не участвует в стафф-рейтингах и онлайне</div>
 <div>• Сообщения от имени сервиса NULLMARKET</div>
 </div>
 <div class="nm-ot-foot">Значки и роли - в разделе Help</div>
</div>
<script>
(function(){
 var badge = document.getElementById('nmOfficialBadge');
 var tip = document.getElementById('nmOfficialTip');
 if (!badge || !tip) return;
 if (tip.parentNode !== document.body) document.body.appendChild(tip);
 function place(){
 var r = badge.getBoundingClientRect();
 var tw = tip.offsetWidth || 300;
 var left = Math.min(Math.max(8, r.left), window.innerWidth - tw - 8);
 var top = r.bottom + 10;
 tip.style.left = left + 'px';
 tip.style.top = top + 'px';
 }
 function show(){ tip.hidden = false; tip.classList.add('is-on'); place(); }
 function hide(){ tip.classList.remove('is-on'); tip.hidden = true; }
 badge.addEventListener('mouseenter', show);
 badge.addEventListener('mouseleave', hide);
 badge.addEventListener('focus', show);
 badge.addEventListener('blur', hide);
 window.addEventListener('scroll', function(){ if (!tip.hidden) place(); }, true);
 window.addEventListener('resize', function(){ if (!tip.hidden) place(); });
})();
</script>

<?php require __DIR__ . '/../footer.php'; ?>
