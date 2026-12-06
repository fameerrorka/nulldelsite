<?php
declare(strict_types=1);

if (!function_exists('nm_ticket_statuses_catalog')) {
 function nm_ticket_statuses_catalog(): array {
 return [
 'wait_support' => ['label' => 'Ожидает поддержки', 'class' => 'wait-support'],
 'wait_hr' => ['label' => 'Ожидает ответа Кадров', 'class' => 'wait-hr'],
 'wait_client' => ['label' => 'Ожидает клиента', 'class' => 'wait-client'],
 'wait_tech_admin' => ['label' => 'Ожидает тех. админ.', 'class' => 'wait-tech'],
 'wait_head' => ['label' => 'Ожидает Руководства', 'class' => 'wait-head'],
 'wait_spec_admin' => ['label' => 'Ожидает Спец. Адм.', 'class' => 'wait-spec'],
 'in_progress' => ['label' => 'В работе', 'class' => 'in-progress'],
 'pending_info' => ['label' => 'Нужна информация', 'class' => 'pending-info'],
 'escalated' => ['label' => 'Эскалировано', 'class' => 'escalated'],
 'review' => ['label' => 'На проверке', 'class' => 'review'],
 'awaiting_payment' => ['label' => 'Ожидает оплаты', 'class' => 'awaiting-payment'],
 'awaiting_docs' => ['label' => 'Ожидает документы', 'class' => 'awaiting-docs'],
 'on_hold' => ['label' => 'На паузе', 'class' => 'on-hold'],
 'transferred' => ['label' => 'Передано в другой отдел', 'class' => 'transferred'],
 'reopened' => ['label' => 'Переоткрыто', 'class' => 'reopened'],
 'approved' => ['label' => 'Одобрено', 'class' => 'approved'],
 'rejected' => ['label' => 'Отклонено', 'class' => 'rejected'],
 'resolved' => ['label' => 'Решено', 'class' => 'resolved'],
 'monitoring' => ['label' => 'На контроле', 'class' => 'monitoring'],
 'spam' => ['label' => 'Спам', 'class' => 'spam'],
 'duplicate' => ['label' => 'Дубликат', 'class' => 'duplicate'],
 'closed' => ['label' => 'Закрыто', 'class' => 'closed'],
 'system' => ['label' => 'Системное', 'class' => 'system'],
 ];
 }
}

if (!function_exists('nm_ticket_status_meta_safe')) {
 function nm_ticket_status_meta_safe(string $status): array {
 $map = nm_ticket_statuses_catalog();
 $aliases = [
 'wait_board' => 'escalated',
 'wait_acting_gen_dir' => 'wait_head',
 'wait_gen_dir' => 'wait_head',
 'wait_leader' => 'wait_head',
 ];
 if (isset($aliases[$status])) $status = $aliases[$status];
 if (isset($map[$status])) {
 return ['label' => $map[$status]['label'], 'class' => $map[$status]['class']];
 }
 return ['label' => $status !== '' ? $status : ' - ', 'class' => 'wait'];
 }
}
if (!function_exists('nm_admin_status_meta')) {
 function nm_admin_status_meta(string $status): array {
 return nm_ticket_status_meta_safe($status);
 }
}

if (!function_exists('nm_tickets_ensure_status_column')) {
 function nm_tickets_ensure_status_column(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec("ALTER TABLE tickets MODIFY COLUMN status VARCHAR(64) NOT NULL DEFAULT 'wait_support'");
 } catch (Throwable $e) {
 try {
 $pdo->exec("ALTER TABLE tickets MODIFY status VARCHAR(64) NOT NULL DEFAULT 'wait_support'");
 } catch (Throwable $e2) {
 error_log('nm_tickets_ensure_status_column: ' . $e2->getMessage());
 }
 }
 }
}

if (!is_logged_in()) {
 header('Location: /auth/login');
 exit;
}

date_default_timezone_set('Europe/Moscow');
if (function_exists('nm_tickets_ensure_status_column') && isset($pdo) && $pdo instanceof PDO) { try { nm_tickets_ensure_status_column($pdo); } catch (Throwable $e) {} }

if (!function_exists('nm_staff_closed_tickets_by_day')) {
 /**
 * Кол-во закрытых/обработанных тикетов сотрудником по дням [Y-m-d => count].
 * Берём из tickets (closed_by/assigned_to/staff_id/handler_id) или из ticket_messages + status=closed.
 */
 function nm_staff_closed_tickets_by_day(PDO $pdo, int $userId, string $from, string $to): array {
 $out = [];
 if ($userId <= 0 || $from === '' || $to === '') return $out;
 $colsTry = ['closed_by', 'assigned_to', 'staff_id', 'handler_id', 'taken_by', 'admin_id'];
 $col = null;
 try {
 $st = $pdo->query("SHOW COLUMNS FROM tickets");
 $have = [];
 if ($st) {
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $c) {
 $have[strtolower((string)$c['Field'])] = true;
 }
 }
 foreach ($colsTry as $c) {
 if (!empty($have[$c])) { $col = $c; break; }
 }
 } catch (Throwable $e) {}

 try {
 if ($col !== null) {
 $sql = "SELECT DATE(COALESCE(closed_at, updated_at, created_at)) AS d, COUNT(*) AS c
 FROM tickets
 WHERE `{$col}` = ?
 AND status IN ('closed','resolved')
 AND DATE(COALESCE(closed_at, updated_at, created_at)) BETWEEN ? AND ?
 GROUP BY d";
 $st = $pdo->prepare($sql);
 $st->execute([$userId, $from, $to]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
 $out[(string)$row['d']] = (int)$row['c'];
 }
 } else {
 $sql = "SELECT DATE(COALESCE(t.closed_at, t.updated_at)) AS d, COUNT(DISTINCT t.id) AS c
 FROM tickets t
 INNER JOIN ticket_messages m ON m.ticket_id = t.id AND m.user_id = ?
 WHERE t.status IN ('closed','resolved')
 AND DATE(COALESCE(t.closed_at, t.updated_at)) BETWEEN ? AND ?
 GROUP BY d";
 $st = $pdo->prepare($sql);
 $st->execute([$userId, $from, $to]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
 $out[(string)$row['d']] = (int)$row['c'];
 }
 }
 } catch (Throwable $e) {
 try {
 $sql = "SELECT DATE(t.updated_at) AS d, COUNT(DISTINCT t.id) AS c
 FROM tickets t
 INNER JOIN ticket_messages m ON m.ticket_id = t.id AND m.user_id = ?
 WHERE t.status = 'closed'
 AND DATE(t.updated_at) BETWEEN ? AND ?
 GROUP BY d";
 $st = $pdo->prepare($sql);
 $st->execute([$userId, $from, $to]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
 $out[(string)$row['d']] = (int)$row['c'];
 }
 } catch (Throwable $e2) {}
 }
 return $out;
 }
}
if (!function_exists('nm_staff_closed_tickets_total')) {
 function nm_staff_closed_tickets_total(PDO $pdo, int $userId, string $from, string $to): int {
 $map = nm_staff_closed_tickets_by_day($pdo, $userId, $from, $to);
 $n = 0;
 foreach ($map as $c) $n += (int)$c;
 return $n;
 }
}

try { if (isset($pdo) && $pdo instanceof PDO) { $pdo->exec("SET time_zone = '+03:00'"); } } catch (Throwable $e) {}

/* NM_MAINT_EARLY */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maint_action'])) {
 $__sk = preg_replace('/[^a-z0-9_\-]/', '', (string)($_POST['section_key'] ?? ''));
 $__act = (string)($_POST['maint_action'] ?? '');
 $__csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 if ($__csrfOk && $__sk !== '' && in_array($__act, ['toggle', 'save_texts', 'enable', 'disable'], true)) {
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS site_maintenance (
 section_key VARCHAR(64) NOT NULL PRIMARY KEY,
 is_enabled TINYINT(1) NOT NULL DEFAULT 0,
 title VARCHAR(255) NULL,
 message TEXT NULL,
 updated_by INT NULL,
 updated_at DATETIME NULL,
 INDEX (is_enabled)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $__uid = 0;
 if (function_exists('current_user')) {
 $__u = current_user($pdo);
 $__uid = (int)($__u['id'] ?? 0);
 }
 if (in_array($__act, ['toggle', 'enable', 'disable'], true)) {
 if ($__act === 'enable') $__en = 1;
 elseif ($__act === 'disable') $__en = 0;
 else $__en = ((string)($_POST['enable'] ?? '0')) === '1' ? 1 : 0;
 $pdo->prepare('INSERT INTO site_maintenance (section_key, is_enabled, updated_by, updated_at) VALUES (?,?,?,NOW())
 ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled), updated_by=VALUES(updated_by), updated_at=NOW()')
 ->execute([$__sk, $__en, $__uid ?: null]);
 } elseif ($__act === 'save_texts') {
 $__tt = trim((string)($_POST['maint_title'] ?? ''));
 $__mm = trim((string)($_POST['maint_message'] ?? ''));
 $pdo->prepare('INSERT INTO site_maintenance (section_key, title, message, updated_by, updated_at) VALUES (?,?,?,?,NOW())
 ON DUPLICATE KEY UPDATE title=VALUES(title), message=VALUES(message), updated_by=VALUES(updated_by), updated_at=NOW()')
 ->execute([$__sk, $__tt !== '' ? $__tt : null, $__mm !== '' ? $__mm : null, $__uid ?: null]);
 }
 } catch (Throwable $e) {}
 header('Location: /root/admin/maintenance?ok=saved');
 exit;
 }
}

foreach ([
 __DIR__ . '/includes/nm_hierarchy_roles.php',
 __DIR__ . '/nm_hierarchy_roles.php',
 __DIR__ . '/../includes/nm_hierarchy_roles.php',
 __DIR__ . '/../nm_hierarchy_roles.php',
] as $__hr) {
 if (is_file($__hr)) { require_once $__hr; break; }
}
if (function_exists('nm_hierarchy_migrate_badges')) {
 try {
 $stM = $pdo->query("SELECT meta_value FROM site_meta WHERE meta_key = 'hierarchy_roles_v1' LIMIT 1");
 $needMig = true;
 if ($stM) {
 $mv = $stM->fetchColumn();
 if ((string)$mv === '1') $needMig = false;
 }
 if ($needMig) {
 nm_hierarchy_migrate_badges($pdo);
 }
 } catch (Throwable $e) {
 try { nm_hierarchy_migrate_badges($pdo); } catch (Throwable $e2) {}
 }
}

if (!function_exists('nm_roles_catalog_seed_ranks')) {
 function nm_roles_catalog_seed_ranks(): array {
 $out = [];
 if (function_exists('nm_hierarchy_catalog')) {
 foreach (nm_hierarchy_catalog() as $code => $info) {
 $out[$code] = (int)($info['rank'] ?? 0);
 }
 }
 return $out;
 }
}

if (!function_exists('nm_roles_catalog_seed_labels')) {
 function nm_roles_catalog_seed_labels(): array {
 $out = [];
 if (function_exists('nm_hierarchy_catalog')) {
 foreach (nm_hierarchy_catalog() as $code => $info) {
 $out[$code] = (string)($info['label'] ?? $code);
 }
 }
 return $out;
 }
}

if (!function_exists('nm_roles_catalog_seed_aliases')) {
 function nm_roles_catalog_seed_aliases(): array {
 return function_exists('nm_role_alias_map') ? nm_role_alias_map() : [];
 }
}

if (!function_exists('nm_roles_catalog_seed_hidden')) {
 function nm_roles_catalog_seed_hidden(): array {
 return ['owner','gen_dir','deputy_spec_admin','board_chair','acting_gen_dir','board_of_directors','board_vice_chair','deputy_board_chair'];
 }
}

if (!function_exists('nm_roles_catalog_perm_keys')) {
 function nm_roles_catalog_perm_keys(): array {
 return [
 'tickets_reply', 'tickets_status', 'users_edit', 'users_balance', 'users_block',
 'items_edit', 'items_moderate', 'withdrawals_process', 'promocodes_manage',
 'recruiting_take', 'recruiting_decide', 'reports_manage', 'promotions_manage',
 'collaborations_manage', 'notifications_send', 'roles_manage', 'categories_manage',
 'logs_view', 'settings_manage', 'mass_actions', 'view_finance', 'sanctions_manage',
 'verification_manage', 'analytics_view',
 ];
 }
}

if (!function_exists('nm_roles_catalog_seed_full_perm')) {
 function nm_roles_catalog_seed_full_perm(): array {
 $p = [];
 foreach (nm_roles_catalog_perm_keys() as $k) {
 $p[$k] = true;
 }
 return $p;
 }
}

if (!function_exists('nm_roles_catalog_seed_base_perm')) {
 function nm_roles_catalog_seed_base_perm(): array {
 $p = [];
 foreach (nm_roles_catalog_perm_keys() as $k) {
 $p[$k] = false;
 }
 return $p;
 }
}

if (!function_exists('nm_roles_catalog_seed_perm_overrides')) {
 function nm_roles_catalog_seed_perm_overrides(): array {
 $full = null; 
 $top = ['owner', 'spec_admin', 'deputy_spec_admin', 'gen_dir', 'board_chair',
 'acting_gen_dir', 'deputy_board_chair', 'board_of_directors', 'tech_admin'];
 $out = [];
 foreach ($top as $c) {
 $out[$c] = '__FULL__';
 }
 $partial = [
 'head_tech_support' => ['tickets_reply','tickets_status','users_edit','users_block','reports_manage','notifications_send','logs_view','mass_actions','promotions_manage'],
 'head_moderation' => ['tickets_reply','tickets_status','users_edit','users_block','items_edit','items_moderate','reports_manage','notifications_send','categories_manage','logs_view','verification_manage','sanctions_manage','promotions_manage'],
 'head_sales' => ['users_edit','users_balance','items_edit','items_moderate','promocodes_manage','withdrawals_process','view_finance','notifications_send','collaborations_manage','promotions_manage','tickets_reply'],
 'head_hr' => ['recruiting_take','recruiting_decide','notifications_send','collaborations_manage','promotions_manage','users_edit','roles_manage','tickets_reply','logs_view'],
 'head_dev' => ['tickets_reply','tickets_status','logs_view','settings_manage','users_edit','notifications_send','promotions_manage'],
 'head_marketing' => ['promocodes_manage','notifications_send','collaborations_manage','promotions_manage','view_finance','tickets_reply'],
 'head_community' => ['tickets_reply','tickets_status','notifications_send','collaborations_manage','promotions_manage','users_edit'],
 'head_testers' => ['tickets_reply','tickets_status','items_edit','items_moderate','promotions_manage','logs_view'],
 'head_content' => ['items_edit','items_moderate','categories_manage','reports_manage','tickets_reply','promotions_manage'],
 'head_finance' => ['view_finance','withdrawals_process','users_balance','users_edit','promocodes_manage','logs_view','tickets_reply','promotions_manage'],
 'head_analytics' => ['analytics_view','view_finance','logs_view','tickets_reply','users_edit','promotions_manage'],
 'head_legal' => ['sanctions_manage','users_block','users_edit','reports_manage','logs_view','tickets_reply','promotions_manage'],
 'head_management' => ['users_edit','roles_manage','notifications_send','logs_view','promotions_manage','tickets_reply','settings_manage'],
 'head_partner_sales' => ['collaborations_manage','users_edit','promocodes_manage','view_finance','tickets_reply','promotions_manage'],
 'deputy_head_sales' => ['users_edit','items_edit','promocodes_manage','view_finance','collaborations_manage','tickets_reply','promotions_manage'],
 'deputy_head_dev' => ['tickets_reply','logs_view','users_edit','promotions_manage'],
 'deputy_head_hr' => ['recruiting_take','recruiting_decide','notifications_send','promotions_manage','users_edit','tickets_reply'],
 'client_manager' => ['tickets_reply','tickets_status','users_edit','notifications_send'],
 'community_manager' => ['tickets_reply','tickets_status','notifications_send','collaborations_manage'],
 'hr_manager' => ['recruiting_take','recruiting_decide','notifications_send','promotions_manage'],
 'recruiter' => ['recruiting_take','tickets_reply'],
 'recruiting_specialist' => ['recruiting_take','tickets_reply'],
 'tech_support' => ['tickets_reply','tickets_status'],
 'pro_support' => ['tickets_reply','tickets_status','users_edit'],
 'support_trainee' => ['tickets_reply'],
 'moderator' => ['items_moderate','reports_manage','items_edit','sanctions_manage','tickets_reply'],
 'senior_moderator' => ['items_moderate','reports_manage','items_edit','users_block','categories_manage','notifications_send','sanctions_manage','tickets_reply','tickets_status','verification_manage'],
 'content_moderator' => ['items_moderate','items_edit','reports_manage'],
 'senior_content_moderator' => ['items_moderate','items_edit','reports_manage','categories_manage'],
 'content_label_moderator' => ['items_moderate','reports_manage'],
 'senior_content_label_moderator' => ['items_moderate','items_edit','reports_manage','categories_manage'],
 'developer' => ['tickets_reply','logs_view'],
 'lead_developer' => ['tickets_reply','tickets_status','logs_view','settings_manage'],
 'security_specialist' => ['sanctions_manage','logs_view','users_block','tickets_reply','reports_manage'],
 'partner_manager' => ['collaborations_manage','tickets_reply','promocodes_manage'],
 'partner_sales_specialist' => ['collaborations_manage','tickets_reply'],
 'pr_manager' => ['notifications_send','collaborations_manage'],
 'senior_pr_manager' => ['notifications_send','collaborations_manage','promocodes_manage'],
 'smm_manager' => ['notifications_send','promocodes_manage'],
 'idea_manager' => ['tickets_reply','notifications_send'],
 'project_manager' => ['tickets_reply','users_edit','logs_view'],
 'usb_employee' => ['sanctions_manage','logs_view','tickets_reply','users_edit'],
 'senior_usb_employee' => ['sanctions_manage','logs_view','tickets_reply','users_edit','users_block','reports_manage'],
 'junior_tester' => ['tickets_reply'],
 'tester' => ['tickets_reply','items_edit'],
 'junior_community_tester' => ['tickets_reply'],
 'community_tester' => ['tickets_reply'],
 'active_tester' => ['tickets_reply','items_edit'],
 'senior_tester' => ['tickets_reply','tickets_status','items_edit','items_moderate'],
 'senior_community_tester' => ['tickets_reply','items_edit'],
 'advanced_tester' => ['tickets_reply','tickets_status','items_edit'],
 'super_tester' => ['tickets_reply','tickets_status','items_edit','items_moderate','logs_view'],
 'super_community_tester' => ['tickets_reply','items_edit','logs_view'],
 'ultra_tester' => ['tickets_reply','tickets_status','items_edit','items_moderate','logs_view'],
 'ultra_community_tester' => ['tickets_reply','items_edit','logs_view'],
 'analyst' => ['analytics_view','view_finance','logs_view','tickets_reply'],
 'senior_analyst' => ['analytics_view','view_finance','logs_view','tickets_reply','users_edit'],
 'data_analyst' => ['analytics_view','view_finance','logs_view'],
 'finance_specialist' => ['view_finance','withdrawals_process','users_balance','tickets_reply'],
 'finance_manager' => ['view_finance','withdrawals_process','users_balance','users_edit','logs_view','tickets_reply'],
 'legal_specialist' => ['sanctions_manage','reports_manage','logs_view','tickets_reply'],
 'osb_employee' => ['sanctions_manage','logs_view','users_block','tickets_reply','reports_manage'],
 'osb_specialist' => ['sanctions_manage','logs_view','users_block','tickets_reply','reports_manage'],
 ];
 foreach ($partial as $code => $keys) {
 $out[$code] = $keys;
 }
 return $out;
 }
}

if (!function_exists('nm_roles_catalog_build_perm')) {
 function nm_roles_catalog_build_perm($override): array {
 if ($override === '__FULL__') {
 return nm_roles_catalog_seed_full_perm();
 }
 $base = nm_roles_catalog_seed_base_perm();
 if (is_array($override)) {
 foreach ($override as $k) {
 if (array_key_exists($k, $base)) {
 $base[$k] = true;
 }
 }
 }
 return $base;
 }
}

if (!function_exists('nm_roles_catalog_ensure_tables')) {
 function nm_roles_catalog_ensure_tables(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS nm_roles_catalog (
 code VARCHAR(64) NOT NULL PRIMARY KEY,
 label VARCHAR(191) NOT NULL DEFAULT '',
 rank_value INT NOT NULL DEFAULT 10,
 department VARCHAR(64) NULL,
 role_group VARCHAR(64) NULL,
 is_alias TINYINT(1) NOT NULL DEFAULT 0,
 alias_of VARCHAR(64) NULL,
 is_hidden TINYINT(1) NOT NULL DEFAULT 0,
 permissions JSON NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_rank (rank_value),
 INDEX idx_hidden (is_hidden)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {
 error_log('nm_roles_catalog_ensure_tables: ' . $e->getMessage());
 }
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS site_meta (
 meta_key VARCHAR(64) NOT NULL PRIMARY KEY,
 meta_value TEXT NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 }
}

if (!function_exists('nm_roles_catalog_version')) {
 function nm_roles_catalog_version(): string {
 return 'hierarchy_v3_levels';
 }
}

if (!function_exists('nm_roles_catalog_sync')) {
 

 function nm_roles_catalog_sync(PDO $pdo, bool $force = false): void {
 static $synced = false;
 if ($synced && !$force) return;
 nm_roles_catalog_ensure_tables($pdo);
 $ver = nm_roles_catalog_version();
 if (!$force) {
 try {
 $st = $pdo->prepare("SELECT meta_value FROM site_meta WHERE meta_key = 'nm_roles_catalog_ver' LIMIT 1");
 $st->execute();
 $cur = (string)($st->fetchColumn() ?: '');
 if ($cur === $ver) {
 
 $cnt = (int)$pdo->query('SELECT COUNT(*) FROM nm_roles_catalog')->fetchColumn();
 if ($cnt > 0) {
 $synced = true;
 return;
 }
 }
 } catch (Throwable $e) {}
 }

 $ranks = nm_roles_catalog_seed_ranks();
 $labels = nm_roles_catalog_seed_labels();
 $aliases = nm_roles_catalog_seed_aliases();
 $hidden = array_fill_keys(nm_roles_catalog_seed_hidden(), true);
 $permOv = nm_roles_catalog_seed_perm_overrides();

 
 $depts = [
 'head_tech_support'=>'support','pro_support'=>'support','tech_support'=>'support','support_trainee'=>'support',
 'head_moderation'=>'moderation','senior_moderator'=>'moderation','moderator'=>'moderation',
 'senior_content_moderator'=>'moderation','content_moderator'=>'moderation',
 'senior_content_label_moderator'=>'moderation','content_label_moderator'=>'moderation',
 'head_testers'=>'testers','ultra_tester'=>'testers','ultra_community_tester'=>'testers',
 'super_tester'=>'testers','super_community_tester'=>'testers','senior_tester'=>'testers',
 'senior_community_tester'=>'testers','advanced_tester'=>'testers','community_tester'=>'testers',
 'active_tester'=>'testers','tester'=>'testers','junior_tester'=>'testers','junior_community_tester'=>'testers',
 'head_hr'=>'hr','deputy_head_hr'=>'hr','hr_manager'=>'hr','recruiter'=>'hr','recruiting_specialist'=>'hr',
 'head_dev'=>'dev','deputy_head_dev'=>'dev','lead_developer'=>'dev','developer'=>'dev','security_specialist'=>'dev',
 'head_sales'=>'sales','deputy_head_sales'=>'sales','client_manager'=>'sales','partner_manager'=>'sales',
 'partner_sales_specialist'=>'sales','head_partner_sales'=>'sales',
 'head_community'=>'community','community_manager'=>'community',
 'head_marketing'=>'marketing','pr_manager'=>'marketing','senior_pr_manager'=>'marketing','smm_manager'=>'marketing',
 'head_content'=>'content','head_analytics'=>'analytics','head_legal'=>'legal','head_finance'=>'finance',
 'head_management'=>'management','idea_manager'=>'management','project_manager'=>'management',
 'usb_employee'=>'usb','senior_usb_employee'=>'usb',
 ];

 try {
 $pdo->beginTransaction();
 $sql = 'INSERT INTO nm_roles_catalog
 (code, label, rank_value, department, role_group, is_alias, alias_of, is_hidden, permissions, updated_at)
 VALUES (?,?,?,?,?,?,?,?,?,NOW())
 ON DUPLICATE KEY UPDATE
 label=VALUES(label),
 rank_value=VALUES(rank_value),
 department=VALUES(department),
 role_group=VALUES(role_group),
 is_alias=VALUES(is_alias),
 alias_of=VALUES(alias_of),
 is_hidden=VALUES(is_hidden),
 permissions=VALUES(permissions),
 updated_at=NOW()';
 $st = $pdo->prepare($sql);

 $allCodes = array_unique(array_merge(array_keys($ranks), array_keys($labels), array_keys($permOv)));
 foreach ($allCodes as $code) {
 $code = mb_strtolower((string)$code, 'UTF-8');
 $rank = (int)($ranks[$code] ?? 10);
 $label = (string)($labels[$code] ?? $code);
 $isAlias = isset($aliases[$code]) ? 1 : 0;
 $aliasOf = $aliases[$code] ?? null;
 $isHidden = isset($hidden[$code]) ? 1 : 0;
 $dept = $depts[$code] ?? null;
 $group = null;
 if ($rank >= 1000) $group = 'top';
 elseif ($rank >= 750) $group = 'board';
 elseif ($rank >= 700) $group = 'director';
 elseif ($rank >= 500) $group = 'head';
 elseif (str_contains($code, 'tester')) $group = 'tester';
 else $group = 'staff';

 $ov = $permOv[$code] ?? [];
 if ($ov === [] && $rank >= 750) {
 $ov = '__FULL__';
 }
 $perm = nm_roles_catalog_build_perm($ov === [] ? [] : $ov);
 $permJson = json_encode($perm, JSON_UNESCAPED_UNICODE);

 $st->execute([
 $code, $label, $rank, $dept, $group, $isAlias, $aliasOf, $isHidden, $permJson,
 ]);
 }

 $pdo->prepare(
 "INSERT INTO site_meta (meta_key, meta_value) VALUES ('nm_roles_catalog_ver', ?)
 ON DUPLICATE KEY UPDATE meta_value = VALUES(meta_value)"
 )->execute([$ver]);
 
 try {
 $pdo->prepare(
 "INSERT INTO site_meta (meta_key, meta_value) VALUES ('hierarchy_roles_v1', '1')
 ON DUPLICATE KEY UPDATE meta_value = '1'"
 )->execute();
 } catch (Throwable $e) {}

 $pdo->commit();
 $synced = true;
 
 $GLOBALS['nm_roles_catalog_cache'] = null;
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) {
 try { $pdo->rollBack(); } catch (Throwable $e2) {}
 }
 error_log('nm_roles_catalog_sync: ' . $e->getMessage());
 }
 }
}

if (!function_exists('nm_roles_catalog_load')) {
 
 function nm_roles_catalog_load(PDO $pdo = null): array {
 if (isset($GLOBALS['nm_roles_catalog_cache']) && is_array($GLOBALS['nm_roles_catalog_cache'])) {
 return $GLOBALS['nm_roles_catalog_cache'];
 }
 $pdo = $pdo ?? ($GLOBALS['pdo'] ?? null);
 $map = [];
 if ($pdo instanceof PDO) {
 try {
 nm_roles_catalog_ensure_tables($pdo);
 $rows = $pdo->query('SELECT * FROM nm_roles_catalog')->fetchAll(PDO::FETCH_ASSOC) ?: [];
 foreach ($rows as $r) {
 $code = mb_strtolower((string)$r['code'], 'UTF-8');
 $perms = [];
 if (!empty($r['permissions'])) {
 $decoded = json_decode((string)$r['permissions'], true);
 if (is_array($decoded)) $perms = $decoded;
 }
 $map[$code] = [
 'code' => $code,
 'label' => (string)($r['label'] ?? $code),
 'rank' => (int)($r['rank_value'] ?? 10),
 'department' => $r['department'] !== null && $r['department'] !== '' ? (string)$r['department'] : null,
 'group' => (string)($r['role_group'] ?? ''),
 'is_alias' => !empty($r['is_alias']),
 'alias_of' => $r['alias_of'] !== null && $r['alias_of'] !== '' ? (string)$r['alias_of'] : null,
 'is_hidden' => !empty($r['is_hidden']),
 'permissions' => $perms,
 ];
 }
 } catch (Throwable $e) {
 $map = [];
 }
 }
 
 if ($map === []) {
 $ranks = nm_roles_catalog_seed_ranks();
 $labels = nm_roles_catalog_seed_labels();
 $aliases = nm_roles_catalog_seed_aliases();
 $hidden = array_fill_keys(nm_roles_catalog_seed_hidden(), true);
 $permOv = nm_roles_catalog_seed_perm_overrides();
 foreach ($ranks as $code => $rank) {
 $ov = $permOv[$code] ?? [];
 if ($ov === [] && (int)$rank >= 750) $ov = '__FULL__';
 $map[$code] = [
 'code' => $code,
 'label' => $labels[$code] ?? $code,
 'rank' => (int)$rank,
 'department' => null,
 'group' => '',
 'is_alias' => isset($aliases[$code]),
 'alias_of' => $aliases[$code] ?? null,
 'is_hidden' => isset($hidden[$code]),
 'permissions' => nm_roles_catalog_build_perm($ov === [] ? [] : $ov),
 ];
 }
 }
 $GLOBALS['nm_roles_catalog_cache'] = $map;
 return $map;
 }
}

if (!function_exists('nm_roles_catalog_rank')) {
 function nm_roles_catalog_rank(string $badge): int {
 $badge = mb_strtolower($badge, 'UTF-8');
 $map = nm_roles_catalog_load();
 if (isset($map[$badge])) return (int)$map[$badge]['rank'];
 return (int)(nm_roles_catalog_seed_ranks()[$badge] ?? 10);
 }
}

if (!function_exists('nm_roles_catalog_permissions')) {
 function nm_roles_catalog_permissions(string $badge): array {
 $badge = mb_strtolower($badge, 'UTF-8');
 $map = nm_roles_catalog_load();
 if (isset($map[$badge]) && !empty($map[$badge]['permissions'])) {
 $base = nm_roles_catalog_seed_base_perm();
 return array_merge($base, $map[$badge]['permissions']);
 }
 $ov = nm_roles_catalog_seed_perm_overrides()[$badge] ?? [];
 if ($ov === [] && nm_roles_catalog_rank($badge) >= 750) {
 $ov = '__FULL__';
 }
 return nm_roles_catalog_build_perm($ov === [] ? [] : $ov);
 }
}

try {
 if (isset($pdo) && $pdo instanceof PDO) {
 nm_roles_catalog_sync($pdo);
 nm_roles_catalog_load($pdo);
 }
} catch (Throwable $e) {
 error_log('nm_roles_catalog bootstrap: ' . $e->getMessage());
}

if (is_file(__DIR__ . '/../includes/nm_admin_online.php')) {
 require_once __DIR__ . '/../includes/nm_admin_online.php';
require_once __DIR__ . '/../includes/nm_admin_knowledge.php';
}
$viewer = current_user($pdo);
if (function_exists('nm_migrate_old_roles_to_new')) {
 try { nm_migrate_old_roles_to_new($pdo); } catch (Throwable $__e) {}
}
if (function_exists('nm_strip_user_staff_by_public_id')) {
 try { nm_strip_user_staff_by_public_id($pdo, '80839908'); } catch (Throwable $__e) {}
}

try {
 $stB = $pdo->prepare('SELECT badge, premium_role, role, cust_role, qq_role FROM users WHERE id = ? LIMIT 1');
 $stB->execute([(int)$viewer['id']]);
 if ($br = $stB->fetch(PDO::FETCH_ASSOC)) {
 $viewer['badge'] = $br['badge'] ?? $viewer['badge'];
 $viewer['premium_role'] = $br['premium_role'] ?? ($viewer['premium_role'] ?? '');
 $viewer['role'] = $br['role'] ?? ($viewer['role'] ?? '');
 $viewer['cust_role'] = $br['cust_role'] ?? ($viewer['cust_role'] ?? '');
 $viewer['qq_role'] = $br['qq_role'] ?? ($viewer['qq_role'] ?? '');
 $bTry = mb_strtolower(trim((string)($viewer['badge'] ?? '')), 'UTF-8');
 if (($bTry === '' || $bTry === 'user') && function_exists('nm_admin_level')) {
 foreach (['role', 'cust_role', 'qq_role'] as $__rk) {
 $cand = mb_strtolower(trim((string)($viewer[$__rk] ?? '')), 'UTF-8');
 if ($cand === '' || $cand === 'user') continue;
 $canon = function_exists('nm_role_canonical') ? nm_role_canonical($cand) : $cand;
 if (nm_admin_level($canon) >= 1 || nm_admin_level($cand) >= 1) {
 $viewer['badge'] = $canon;
 break;
 }
 }
 } elseif ($bTry !== '' && function_exists('nm_role_canonical')) {
 $viewer['badge'] = nm_role_canonical($bTry);
 }
 }
} catch (Throwable $e) {
 try {
 $stB = $pdo->prepare('SELECT badge, premium_role FROM users WHERE id = ? LIMIT 1');
 $stB->execute([(int)$viewer['id']]);
 if ($br = $stB->fetch(PDO::FETCH_ASSOC)) {
 $viewer['badge'] = $br['badge'] ?? $viewer['badge'];
 $viewer['premium_role'] = $br['premium_role'] ?? ($viewer['premium_role'] ?? '');
 }
 } catch (Throwable $e2) {}
}

$__isSystemUser = $viewer && (
 (function_exists('nm_is_system_account') && nm_is_system_account((string)($viewer['username'] ?? ''), (string)($viewer['badge'] ?? $viewer['role'] ?? '')))
 || (function_exists('nm_is_nullbot_account') && nm_is_nullbot_account((string)($viewer['username'] ?? ''), (int)($viewer['id'] ?? 0), (string)($viewer['public_id'] ?? '')))
 || in_array(mb_strtolower(trim((string)($viewer['username'] ?? '')), 'UTF-8'), ['system', 'nullmarket', 'nullbot'], true)
);

if (!$__isSystemUser) {
 if (function_exists('nm_admin_require')) {
 nm_admin_require($viewer);
 } else {
 http_response_code(403);
 exit('Forbidden');
 }
} else {
 
 $GLOBALS['nm_admin_full_access'] = true;
}

if (!function_exists('nm_user_activity_log')) {
 foreach ([
 __DIR__ . '/user_activity_log.php',
 __DIR__ . '/../user_activity_log.php',
 __DIR__ . '/../includes/user_activity_log.php',
 __DIR__ . '/logs/user_activity_log.php',
 ] as $__ual) {
 if (is_file($__ual)) { require_once $__ual; break; }
 }
}
if (!function_exists('nm_log_user_finance')) {
 function nm_log_user_finance(PDO $pdo, int $userId, string $details, array $meta = []): void {
 try {
 if (function_exists('nm_user_activity_ensure_tables')) {
 nm_user_activity_ensure_tables($pdo);
 } else {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS user_activity_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 username VARCHAR(64) NULL,
 public_id VARCHAR(32) NULL,
 action VARCHAR(64) NOT NULL,
 category VARCHAR(32) NOT NULL DEFAULT 'other',
 details TEXT NULL,
 ip VARCHAR(45) NULL,
 user_agent VARCHAR(255) NULL,
 meta JSON NULL,
 source VARCHAR(32) NULL DEFAULT 'app',
 source_id BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_user (user_id),
 INDEX idx_category (category),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 }
 $username = null;
 $publicId = null;
 $st = $pdo->prepare('SELECT username, public_id FROM users WHERE id = ? LIMIT 1');
 $st->execute([$userId]);
 if ($u = $st->fetch(PDO::FETCH_ASSOC)) {
 $username = (string)$u['username'];
 $publicId = (string)$u['public_id'];
 }
 $action = 'deposit';
 if (!empty($meta['mode']) && $meta['mode'] === 'delta' && isset($meta['delta']) && (float)$meta['delta'] < 0) {
 $action = 'withdraw';
 }
 if (!empty($meta['mode']) && $meta['mode'] === 'zero') {
 $action = 'withdraw';
 }
 $pdo->prepare(
 'INSERT INTO user_activity_logs
 (user_id, username, public_id, action, category, details, meta, source, created_at)
 VALUES (?, ?, ?, ?, \'finance\', ?, ?, \'admin_balance\', NOW())'
 )->execute([
 $userId,
 $username,
 $publicId,
 $action,
 $details,
 $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
 ]);
 } catch (Throwable $e) {
 error_log('nm_log_user_finance: ' . $e->getMessage());
 }
 }
}

$section = (string)($GLOBALS['route_section'] ?? '');
$entityId = isset($GLOBALS['route_id']) && preg_match('/^\d+$/', (string)$GLOBALS['route_id'])
 ? (int)$GLOBALS['route_id']
 : null;

if ($section === '' || ($entityId === null && preg_match('#/root/admin/[^/]+/\d+#', (string)($_SERVER['REQUEST_URI'] ?? '')))) {
 $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? '';
 $path = rtrim($path, '/');
 
 if (preg_match('#^/root/admin/([a-z_]+)(?:/(\d+))?$#i', $path, $m)) {
 if ($section === '') {
 $section = strtolower($m[1]);
 }
 if ($entityId === null && !empty($m[2])) {
 $entityId = (int)$m[2];
 }
 } elseif (preg_match('#^/root/admin$#i', $path)) {
 
 $section = $section !== '' ? $section : '';
 }
}
$GLOBALS['route_section'] = $section;
if ($entityId !== null) {
 $GLOBALS['route_id'] = $entityId;
}

$__modMoved = ['moderation', 'sanctions', 'banlist'];
if (in_array($section, $__modMoved, true)) {
 $to = '/root/moderation/' . $section;
 if ($entityId !== null) {
 $to .= '/' . $entityId;
 }
 $qs = $_SERVER['QUERY_STRING'] ?? '';
 if (is_string($qs) && $qs !== '') {
 $to .= '?' . $qs;
 }
 header('Location: ' . $to);
 exit;
}

$viewerId = (int)$viewer['id'];
$viewerBadge = mb_strtolower(trim((string)($viewer['badge'] ?? $viewer['role'] ?? 'user')), 'UTF-8');
if (function_exists('nm_role_canonical')) {
 $viewerBadge = nm_role_canonical($viewerBadge);
}
if (($viewerBadge === '' || $viewerBadge === 'user') && function_exists('nm_admin_level')) {
 foreach (['role', 'cust_role', 'qq_role'] as $__rk) {
 $cand = mb_strtolower(trim((string)($viewer[$__rk] ?? '')), 'UTF-8');
 if ($cand === '' || $cand === 'user') continue;
 $canon = function_exists('nm_role_canonical') ? nm_role_canonical($cand) : $cand;
 if (nm_admin_level($canon) >= 1) { $viewerBadge = $canon; break; }
 }
}
$GLOBALS['nm_viewer_username'] = (string)($viewer['username'] ?? '');
$__vu = function_exists('nm_normalize_username') ? nm_normalize_username($GLOBALS['nm_viewer_username']) : mb_strtolower(trim($GLOBALS['nm_viewer_username']), 'UTF-8');
$__isForcedRed = function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($GLOBALS['nm_viewer_username']);
$__isSystemAcc = function_exists('nm_is_system_account')
 ? nm_is_system_account($GLOBALS['nm_viewer_username'], $viewerBadge)
 : ($__vu === 'system');
if ($__isForcedRed) {
 $viewerBadge = 'founder';
}
if ($__isSystemAcc) {
 $viewerBadge = 'system';
}

$viewerUsernameEarly = (string)($viewer['username'] ?? '');
$__panelOk = false;
if (function_exists('nm_is_admin') && nm_is_admin($viewer)) $__panelOk = true;
if (function_exists('nm_can_access_main_admin') && nm_can_access_main_admin($viewerBadge)) $__panelOk = true;
if (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 1 && $viewerBadge !== 'media_admin') $__panelOk = true;
if (mb_strtolower(trim($viewerUsernameEarly), 'UTF-8') === 'system') $__panelOk = true;
if (function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsernameEarly)) $__panelOk = true;
if (function_exists('nm_is_system_account') && nm_is_system_account($viewerUsernameEarly, $viewerBadge)) $__panelOk = true;
if ($viewerBadge === 'media_admin') $__panelOk = false;

if (!$__panelOk) {
 http_response_code(403);
 $pageTitle = 'NULLMARKET // Нет доступа';
 if (is_file(__DIR__ . '/../header.php')) require __DIR__ . '/../header.php';
 echo '<section style="max-width:720px;margin:48px auto;padding:28px;border-radius:18px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1)">';
 echo '<h1 style="margin:0 0 8px">Нет доступа к админ-панели</h1>';
 echo '<p style="margin:0;opacity:.75;line-height:1.5">Доступ есть у сотрудников с 1 уровня администрирования и выше. Если это ошибка - обратитесь к Тех. Администратору.</p>';
 if (function_exists('nm_can_access_media_panel') && nm_can_access_media_panel($viewerBadge)) {
 echo '<p style="margin:14px 0 0"><a href="/root/media" style="color:#93c5fd">Перейти в медиа-панель</a></p>';
 }
 echo '</section>';
 if (is_file(__DIR__ . '/../footer.php')) require __DIR__ . '/../footer.php';
 exit;
}

$viewerPremium = (string)($viewer['premium_role'] ?? '');

$perm = function_exists('nm_roles_catalog_permissions')
 ? nm_roles_catalog_permissions($viewerBadge)
 : nm_admin_permissions($viewerBadge);

if (function_exists('nm_admin_level')) {
 $__lvl = nm_admin_level($viewerBadge);
 if (function_exists('nm_admin_permissions')) {
 $__np = nm_admin_permissions($viewerBadge);
 foreach ($__np as $__k => $__v) {
 if ($__v) { $perm[$__k] = true; }
 }
 if (array_key_exists('users_balance', $__np) && !$__np['users_balance']) {
 $perm['users_balance'] = false;
 }
 if (array_key_exists('balance_edit', $__np) && !$__np['balance_edit']) {
 $perm['balance_edit'] = false;
 }
 if (array_key_exists('public_id_edit', $__np) && !$__np['public_id_edit']) {
 $perm['public_id_edit'] = false;
 }
 }
 if ($__lvl >= 7 && $__lvl <= 8) {
 foreach (array_keys($perm) as $__pk) {
 if (in_array($__pk, ['users_balance', 'balance_edit', 'public_id_edit'], true)) {
 $perm[$__pk] = false;
 } else {
 $perm[$__pk] = true;
 }
 }
 }
 if ($__lvl >= 9) {
 foreach (array_keys($perm) as $__pk) {
 $perm[$__pk] = true;
 }
 }
}

$perm = array_merge([
 'tickets_reply' => false,
 'tickets_status' => false,
 'users_edit' => false,
 'users_balance' => false,
 'users_block' => false,
 'items_edit' => false,
 'items_moderate' => false,
 'withdrawals_process' => false,
 'promocodes_manage' => false,
 'recruiting_take' => false,
 'recruiting_decide' => false,
 'reports_manage' => false,
 'promotions_manage' => false,
 'collaborations_manage' => false,
 'notifications_send' => false,
 'roles_manage' => false,
 'categories_manage' => false,
 'logs_view' => false,
 'settings_manage' => false,
 'mass_actions' => false,
 'view_finance' => false,
 'sanctions_manage' => false,
 'verification_manage' => false,
 'analytics_view' => false,
], $perm);

$sanctionsRoles = [
 'spec_admin', 'deputy_spec_admin',
 'gen_dir', 'acting_gen_dir', 'board_of_directors', 'tech_admin',
 'head_moderation', 'senior_moderator', 'moderator',
 'dir_usb', 'dir_osb', 'dir_moderation',
];
if (in_array($viewerBadge, $sanctionsRoles, true)) {
 $perm['sanctions_manage'] = true;
}

$fullAccessRoles = [
 'owner', 'founder', 'director', 'spec_admin', 'deputy_spec_admin',
 'gen_dir', 'board_chair', 'acting_gen_dir', 'deputy_board_chair',
 'board_of_directors', 'tech_admin', 'system',
];
$viewerIsDirector = in_array($viewerBadge, $fullAccessRoles, true)
 || str_starts_with($viewerBadge, 'dir_')
 || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 9)
 || (function_exists('nm_role_rank') && nm_role_rank($viewerBadge) >= 900);

if ($viewerIsDirector) {
 foreach (array_keys($perm) as $__pk) {
 $perm[$__pk] = true;
 }
 $GLOBALS['nm_admin_full_access'] = true;
}

if (function_exists('nm_admin_level')) {
 $__al = nm_admin_level($viewerBadge);
 if ($__al >= 7 && $__al <= 8) {
 foreach (array_keys($perm) as $__pk) {
 if (in_array($__pk, ['users_balance','balance_edit','public_id_edit'], true)) {
 $perm[$__pk] = false;
 } else {
 $perm[$__pk] = true;
 }
 }
 $GLOBALS['nm_admin_full_access'] = false;
 }
}

$viewerUsername = (string)($viewer['username'] ?? '');
$GLOBALS['nm_viewer_username'] = $viewerUsername;
$viewerIsSystem = (function_exists('nm_is_system_account') && nm_is_system_account($viewerUsername, $viewerBadge))
 || (function_exists('nm_is_nullbot_account') && nm_is_nullbot_account($viewerUsername, (int)($viewer['id'] ?? 0), (string)($viewer['public_id'] ?? '')))
 || mb_strtolower(trim($viewerUsername), 'UTF-8') === 'system'
 || $viewerBadge === 'system';
$viewerIsRedForced = function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsername);
if ($viewerIsSystem || $viewerIsRedForced) {
 foreach (array_keys($perm) as $__pk) {
 $perm[$__pk] = true;
 }
 $GLOBALS['nm_admin_full_access'] = true;
 $GLOBALS['nm_admin_settings_ok'] = true;
}
if ($viewerIsRedForced) {
 $viewerBadge = 'founder';
}

$settingsAllowedRoles = ['owner', 'founder', 'director', 'spec_admin', 'deputy_spec_admin', 'gen_dir', 'acting_gen_dir'];
if (!$viewerIsSystem && !in_array($viewerBadge, $settingsAllowedRoles, true)) {
 $perm['settings_manage'] = false;
}
$GLOBALS['nm_admin_settings_ok'] = $viewerIsSystem || in_array($viewerBadge, $settingsAllowedRoles, true);

if (function_exists('nm_can_access_main_admin') ? nm_can_access_main_admin($viewerBadge) : (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 1 && $viewerBadge !== 'media_admin')) {
 $perm['main_admin_panel'] = true;
 $perm['users_view'] = true;
 $perm['tickets_view'] = true;
 $perm['tickets_reply'] = true;
 $perm['admin_access'] = true;
}

if (function_exists('nm_user_special_perms_get') && function_exists('nm_merge_special_perms')) {
 try {
 $__sp = nm_user_special_perms_get($pdo, $viewerId);
 if ($__sp) {
 $perm = nm_merge_special_perms($perm, $__sp);
 }
 } catch (Throwable $e) {}
}

if (!function_exists('nm_admin_pin_ensure_column')) {
 function nm_admin_pin_ensure_column(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 'ALTER TABLE users ADD COLUMN admin_pin VARCHAR(255) NULL DEFAULT NULL'
 );
 } catch (Throwable $e) {
 
 }
 }
}

if (!function_exists('nm_admin_pin_hash')) {
 function nm_admin_pin_hash(string $pin): string {
 return password_hash($pin, PASSWORD_DEFAULT);
 }
}

if (!function_exists('nm_admin_pin_verify')) {
 function nm_admin_pin_verify(string $pin, string $hash): bool {
 return $hash !== '' && password_verify($pin, $hash);
 }
}

if (!function_exists('nm_admin_pin_is_session_ok')) {
 function nm_admin_pin_is_session_ok(int $userId): bool {
 if (session_status() !== PHP_SESSION_ACTIVE) {
 @session_start();
 }
 $okId = (int)($_SESSION['admin_pin_ok'] ?? 0);
 return $okId === $userId && $okId > 0;
 }
}

if (!function_exists('nm_admin_pin_mark_ok')) {
 function nm_admin_pin_mark_ok(int $userId): void {
 if (session_status() !== PHP_SESSION_ACTIVE) {
 @session_start();
 }
 $_SESSION['admin_pin_ok'] = $userId;
 $_SESSION['admin_pin_ok_at'] = time();
 }
}

if (!function_exists('nm_admin_pin_clear')) {
 function nm_admin_pin_clear(): void {
 if (session_status() !== PHP_SESSION_ACTIVE) {
 @session_start();
 }
 unset($_SESSION['admin_pin_ok'], $_SESSION['admin_pin_ok_at']);
 }
}

if (!function_exists('nm_admin_pin_gate_page')) {
 function nm_admin_pin_gate_page(string $mode, string $error = '', string $okMsg = ''): void {
 
 $title = $mode === 'setup' ? 'Создание админ-пароля' : 'Ввод админ-пароля';
 $subtitle = $mode === 'setup'
 ? 'Перед первым входом в админ-панель создайте цифровой PIN (4-8 цифр). Запомните его - он потребуется после каждой авторизации в аккаунт.'
 : 'Введите ваш цифровой админ-пароль. Он запрашивается после каждой авторизации в аккаунт.';
 header('Content-Type: text/html; charset=utf-8');
 header('Cache-Control: no-store, no-cache, must-revalidate');
 $csrf = function_exists('csrf_token') ? csrf_token() : '';
 ?>
<!DOCTYPE html>
<html lang="ru">
<head>
 <meta charset="utf-8" />
 <meta name="viewport" content="width=device-width, initial-scale=1" />
 <title>NULLMARKET // <?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
 <style>
 :root { --bg:#0e0e10; --bg2:#161618; --border:#2a2a2e; --text:#e8e8ea; --muted:#888; --accent:#2b6cff; --danger:#f87171; --ok:#4ade80; }
 * { box-sizing: border-box; }
 body {
 margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
 background: var(--bg); color: var(--text);
 font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
 }
 .pin-card {
 width: 100%; max-width: 420px; margin: 24px;
 background: var(--bg2); border: 1px solid var(--border); border-radius: 14px;
 padding: 28px 26px 24px; box-shadow: 0 20px 50px rgba(0,0,0,.45);
 }
 .pin-brand { font-size: .72rem; letter-spacing: .12em; text-transform: uppercase; color: var(--muted); margin-bottom: 10px; }
 .pin-title { font-size: 1.35rem; font-weight: 700; margin: 0 0 8px; letter-spacing: -.02em; }
 .pin-sub { font-size: .88rem; color: var(--muted); line-height: 1.5; margin: 0 0 20px; }
 .pin-flash { padding: 10px 12px; border-radius: 8px; font-size: .86rem; margin-bottom: 14px; font-weight: 500; }
 .pin-flash-err { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.3); color: var(--danger); }
 .pin-flash-ok { background: rgba(34,197,94,.12); border: 1px solid rgba(34,197,94,.3); color: var(--ok); }
 label { display: block; font-size: .76rem; font-weight: 600; color: var(--muted); margin-bottom: 6px; text-transform: uppercase; letter-spacing: .04em; }
 input[type="password"], input[type="text"] {
 width: 100%; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--border);
 background: #0c0c0e; color: #fff; font-size: 1.25rem; letter-spacing: .25em; text-align: center;
 outline: none; font-variant-numeric: tabular-nums;
 }
 input:focus { border-color: var(--accent); }
 .pin-field { margin-bottom: 14px; }
 .pin-hint { font-size: .78rem; color: var(--muted); margin-top: 6px; text-align: center; }
 .pin-btn {
 width: 100%; margin-top: 8px; padding: 12px 16px; border: none; border-radius: 10px;
 background: var(--accent); color: #fff; font-size: .95rem; font-weight: 600; cursor: pointer;
 }
 .pin-btn:hover { filter: brightness(1.08); }
 .pin-foot { margin-top: 18px; text-align: center; font-size: .8rem; color: var(--muted); }
 .pin-foot a { color: #8bb4ff; text-decoration: none; }
 </style>
</head>
<body>
 <div class="pin-card">
 <div class="pin-brand">NULLMARKET · Админ-панель</div>
 <h1 class="pin-title"><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
 <p class="pin-sub"><?= htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8') ?></p>

 <?php if ($error !== ''): ?>
 <div class="pin-flash pin-flash-err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
 <?php endif; ?>
 <?php if ($okMsg !== ''): ?>
 <div class="pin-flash pin-flash-ok"><?= htmlspecialchars($okMsg, ENT_QUOTES, 'UTF-8') ?></div>
 <?php endif; ?>

 <form method="post" action="" autocomplete="off">
 <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>" />
 <input type="hidden" name="admin_pin_action" value="<?= $mode === 'setup' ? 'setup' : 'unlock' ?>" />

 <?php if ($mode === 'setup'): ?>
 <div class="pin-field">
 <label>Новый PIN (4-8 цифр)</label>
 <input type="password" name="admin_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" minlength="4" required autofocus />
 </div>
 <div class="pin-field">
 <label>Повторите PIN</label>
 <input type="password" name="admin_pin_confirm" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" minlength="4" required />
 </div>
 <p class="pin-hint">Только цифры. Не используйте простые комбинации вроде 0000 или 1234.</p>
 <button type="submit" class="pin-btn">Создать PIN и войти</button>
 <?php else: ?>
 <div class="pin-field">
 <label>Цифровой пароль</label>
 <input type="password" name="admin_pin" inputmode="numeric" pattern="[0-9]{4,8}" maxlength="8" minlength="4" required autofocus />
 </div>
 <p class="pin-hint">После выхода из аккаунта PIN потребуется снова.</p>
 <button type="submit" class="pin-btn">Разблокировать админку</button>
 <?php endif; ?>
 </form>
 <div class="pin-foot">
 <a href="/">На сайт</a> · <a href="/auth/logout">Выйти из аккаунта</a>
 </div>
 </div>
</body>
</html>
 <?php
 exit;
 }
}

nm_admin_pin_ensure_column($pdo);

$pinHash = '';
try {
 $stPin = $pdo->prepare('SELECT admin_pin FROM users WHERE id = ? LIMIT 1');
 $stPin->execute([$viewerId]);
 $pinHash = (string)($stPin->fetchColumn() ?: '');
} catch (Throwable $e) {
 $pinHash = '';
}

$pinError = '';
$pinOkMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_pin_action'])) {
 $csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 $action = (string)$_POST['admin_pin_action'];
 $rawPin = preg_replace('/\D+/', '', (string)($_POST['admin_pin'] ?? ''));

 if (!$csrfOk) {
 $pinError = 'Сессия устарела. Обновите страницу и попробуйте снова.';
 } elseif ($action === 'setup') {
 $confirm = preg_replace('/\D+/', '', (string)($_POST['admin_pin_confirm'] ?? ''));
 if (strlen($rawPin) < 4 || strlen($rawPin) > 8) {
 $pinError = 'PIN должен содержать от 4 до 8 цифр.';
 } elseif ($rawPin !== $confirm) {
 $pinError = 'PIN и подтверждение не совпадают.';
 } elseif (preg_match('/^(\d)\1+$/', $rawPin) || in_array($rawPin, ['1234','12345','123456','0000','1111','2222','4321'], true)) {
 $pinError = 'Слишком простой PIN. Выберите другую комбинацию.';
 } elseif ($pinHash !== '') {
 $pinError = 'PIN уже установлен. Введите его для входа.';
 } else {
 $hash = nm_admin_pin_hash($rawPin);
 try {
 $pdo->prepare('UPDATE users SET admin_pin = ? WHERE id = ?')->execute([$hash, $viewerId]);
 nm_admin_pin_mark_ok($viewerId);
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'admin_pin_setup', 'Создан админ-PIN');
 }
 header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/root/admin'));
 exit;
 } catch (Throwable $e) {
 $pinError = 'Не удалось сохранить PIN. Попробуйте позже.';
 }
 }
 } elseif ($action === 'unlock') {
 if ($pinHash === '') {
 
 } elseif (strlen($rawPin) < 4 || strlen($rawPin) > 8) {
 $pinError = 'Неверный формат PIN.';
 } elseif (!nm_admin_pin_verify($rawPin, $pinHash)) {
 $pinError = 'Неверный PIN.';
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'admin_pin_fail', 'Неудачная попытка ввода админ-PIN');
 }
 } else {
 nm_admin_pin_mark_ok($viewerId);
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'admin_pin_ok', 'Админ-PIN подтверждён');
 }
 header('Location: ' . ($_SERVER['REQUEST_URI'] ?? '/root/admin'));
 exit;
 }
 }
}

if ($pinHash === '') {
 nm_admin_pin_gate_page('setup', $pinError, $pinOkMsg);
}

if (!nm_admin_pin_is_session_ok($viewerId)) {
 nm_admin_pin_gate_page('unlock', $pinError, $pinOkMsg);
}



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nm_admin_points_issue'])) {
 $__csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 $__lvl = function_exists('nm_admin_level') ? (int)nm_admin_level((string)($viewerBadge ?? '')) : 0;
 $__can = $__lvl >= 5 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 $__redir = '/root/admin/staff_issue?sub=points';
 if (!empty($_POST['return_to']) && preg_match('#^/root/admin/[a-z0-9_\-?\=&]+$#i', (string)$_POST['return_to'])) {
 $__redir = (string)$_POST['return_to'];
 }
 if (!$__csrfOk) { header('Location: ' . $__redir . '&err=csrf'); exit; }
 if (!$__can) { header('Location: ' . $__redir . '&err=perm'); exit; }
 $__pid = preg_replace('/\D+/', '', (string)($_POST['points_public_id'] ?? ''));
 $__delta = (int)($_POST['points_delta'] ?? 0);
 $__reason = trim((string)($_POST['points_reason'] ?? ''));
 $__uid = 0;
 if (strlen($__pid) === 8) {
 try {
 $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$__pid]);
 $__uid = (int)($st->fetchColumn() ?: 0);
 } catch (Throwable $e) {}
 }
 if ($__uid <= 0) { $__uid = (int)($_POST['points_user_id'] ?? 0); }
 if ($__uid <= 0 || $__delta === 0) {
 header('Location: ' . $__redir . '&err=' . rawurlencode('Укажите пользователя и ненулевое число баллов'));
 exit;
 }
 $res = function_exists('nm_admin_points_add')
 ? nm_admin_points_add($pdo, $__uid, $__delta, $__reason !== '' ? $__reason : 'Корректировка админ-баллов', (int)($viewerId ?? 0), (string)($viewerUsername ?? ''))
 : ['ok' => false];
 if (!empty($res['ok'])) {
 if (function_exists('nm_admin_log')) {
 try { nm_admin_log($pdo, (int)($viewerId ?? 0), 'admin_points', ($__delta > 0 ? '+' : '') . $__delta . ' баллов uid=' . $__uid . ' · ' . $__reason, $__uid); } catch (Throwable $e) {}
 }
 if (function_exists('nm_staff_change_log_add')) {
 nm_staff_change_log_add(
 $pdo, $__uid, 'points',
 'Админ-баллы ' . ($__delta > 0 ? '+' : '') . (int)$__delta . ' → баланс ' . (int)($res['balance'] ?? 0),
 $__reason,
 null,
 (string)(int)($res['balance'] ?? 0),
 (int)($viewerId ?? 0),
 (string)($viewerUsername ?? '')
 );
 }
 header('Location: ' . $__redir . '&ok=points&bal=' . (int)($res['balance'] ?? 0));
 exit;
 }
 header('Location: ' . $__redir . '&err=' . rawurlencode('Не удалось начислить баллы'));
 exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['nm_clearance_action'])) {
 $__csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 $__act = (string)($_POST['nm_clearance_action'] ?? '');
 $__lvl = function_exists('nm_admin_level') ? (int)nm_admin_level((string)($viewerBadge ?? '')) : 0;
 $__redir = '/root/admin/clearance_tasks';
 if (!$__csrfOk) { header('Location: ' . $__redir . '?err=csrf'); exit; }
 if (function_exists('nm_clearance_tasks_ensure')) nm_clearance_tasks_ensure($pdo);

 if ($__act === 'create') {
 $__canCreate = $__lvl >= 5 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 if (!$__canCreate) { header('Location: ' . $__redir . '?err=perm'); exit; }
 $__pid = preg_replace('/\D+/', '', (string)($_POST['cl_public_id'] ?? ''));
 $__type = (string)($_POST['cl_type'] ?? 'warn');
 if (!in_array($__type, ['warn', 'reprimand'], true)) $__type = 'warn';
 $__title = trim((string)($_POST['cl_title'] ?? ''));
 $__desc = trim((string)($_POST['cl_description'] ?? ''));
 $__uid = 0;
 if (strlen($__pid) === 8) {
 try {
 $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$__pid]);
 $__uid = (int)($st->fetchColumn() ?: 0);
 } catch (Throwable $e) {}
 }
 if ($__uid <= 0 || $__title === '') {
 header('Location: ' . $__redir . '?err=' . rawurlencode('Укажите Public ID и название задания'));
 exit;
 }
 try {
 $pdo->prepare(
 'INSERT INTO nm_clearance_tasks (target_user_id, task_type, title, description, status, created_by, created_by_name, created_at)
 VALUES (?,?,?,?,\'pending\',?,?,NOW())'
 )->execute([
 $__uid, $__type, mb_substr($__title, 0, 200), $__desc !== '' ? $__desc : null,
 (int)($viewerId ?? 0), (string)($viewerUsername ?? ''),
 ]);
 if (function_exists('nm_admin_log')) {
 try { nm_admin_log($pdo, (int)($viewerId ?? 0), 'clearance_create', 'Задание на снятие ' . $__type . ' → uid ' . $__uid, $__uid); } catch (Throwable $e) {}
 }
 header('Location: ' . $__redir . '?ok=created');
 exit;
 } catch (Throwable $e) {
 header('Location: ' . $__redir . '?err=' . rawurlencode('Не удалось создать задание'));
 exit;
 }
 }

 if ($__act === 'submit_report') {
 $__tid = (int)($_POST['cl_task_id'] ?? 0);
 $__text = trim((string)($_POST['cl_report_text'] ?? ''));
 $__shot = trim((string)($_POST['cl_report_screenshot'] ?? ''));
 if ($__tid <= 0) { header('Location: ' . $__redir . '?err=task'); exit; }
 try {
 $st = $pdo->prepare('SELECT * FROM nm_clearance_tasks WHERE id = ? LIMIT 1');
 $st->execute([$__tid]);
 $task = $st->fetch(PDO::FETCH_ASSOC);
 if (!$task) { header('Location: ' . $__redir . '?err=task'); exit; }
 $isTarget = (int)$task['target_user_id'] === (int)($viewerId ?? 0);
 $isStaff = $__lvl >= 1 || !empty($GLOBALS['nm_admin_full_access']);
 if (!$isTarget && !$isStaff) { header('Location: ' . $__redir . '?err=perm'); exit; }
 if (!in_array((string)$task['status'], ['pending', 'submitted'], true)) {
 header('Location: ' . $__redir . '?err=' . rawurlencode('Задание уже закрыто'));
 exit;
 }
 if ($__shot === '' && $__text === '') {
 header('Location: ' . $__redir . '?err=' . rawurlencode('Прикрепите скрин (URL) или текст отчёта'));
 exit;
 }
 $pdo->prepare(
 'UPDATE nm_clearance_tasks SET status=\'submitted\', report_text=?, report_screenshot=?, submitted_at=NOW() WHERE id=?'
 )->execute([
 $__text !== '' ? $__text : null,
 $__shot !== '' ? mb_substr($__shot, 0, 500) : null,
 $__tid,
 ]);
 header('Location: ' . $__redir . '?ok=submitted');
 exit;
 } catch (Throwable $e) {
 header('Location: ' . $__redir . '?err=save');
 exit;
 }
 }

 if ($__act === 'complete_remove') {
 $__tid = (int)($_POST['cl_task_id'] ?? 0);
 if ($__tid <= 0) { header('Location: ' . $__redir . '?err=task'); exit; }
 try {
 $st = $pdo->prepare('SELECT * FROM nm_clearance_tasks WHERE id = ? LIMIT 1');
 $st->execute([$__tid]);
 $task = $st->fetch(PDO::FETCH_ASSOC);
 if (!$task) { header('Location: ' . $__redir . '?err=task'); exit; }
 $isTarget = (int)$task['target_user_id'] === (int)($viewerId ?? 0);
 $isCreator = (int)($task['created_by'] ?? 0) === (int)($viewerId ?? 0);
 $isHigh = $__lvl >= 5 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 if (!$isTarget && !$isCreator && !$isHigh) { header('Location: ' . $__redir . '?err=perm'); exit; }
 if ((string)$task['status'] !== 'submitted' && (string)$task['status'] !== 'pending') {
 // allow complete only after report preferred, but creator/high can force if pending with no report? require submitted
 }
 if ((string)$task['status'] === 'completed') {
 header('Location: ' . $__redir . '?ok=already');
 exit;
 }
 // Prefer submitted
 if ((string)$task['status'] !== 'submitted' && !$isHigh && !$isCreator) {
 header('Location: ' . $__redir . '?err=' . rawurlencode('Сначала отправьте отчёт со скрином'));
 exit;
 }
 $targetUid = (int)$task['target_user_id'];
 $dtype = (string)$task['task_type'] === 'reprimand' ? 'reprimand' : 'warn';
 $removed = false;
 if (function_exists('nm_discipline_remove_last')) {
 try {
 nm_discipline_remove_last($pdo, $targetUid, $dtype);
 $removed = true;
 } catch (Throwable $e) {}
 }
 if (!$removed) {
 try {
 $pdo->prepare(
 "UPDATE nm_admin_discipline SET is_active=0 WHERE user_id=? AND type=? AND (is_active=1 OR is_active IS NULL) ORDER BY id DESC LIMIT 1"
 )->execute([$targetUid, $dtype === 'reprimand' ? 'reprimand' : 'warn']);
 $removed = true;
 } catch (Throwable $e) {
 try {
 // delete last row as last resort
 $pdo->prepare(
 "DELETE FROM nm_admin_discipline WHERE user_id=? AND type=? ORDER BY id DESC LIMIT 1"
 )->execute([$targetUid, $dtype === 'reprimand' ? 'reprimand' : 'warn']);
 $removed = true;
 } catch (Throwable $e2) {}
 }
 }
 $pdo->prepare(
 'UPDATE nm_clearance_tasks SET status=\'completed\', completed_at=NOW(), reviewed_by=? WHERE id=?'
 )->execute([(int)($viewerId ?? 0), $__tid]);
 if (function_exists('nm_admin_log')) {
 try { nm_admin_log($pdo, (int)($viewerId ?? 0), 'clearance_done', 'Снято ' . $dtype . ' по заданию #' . $__tid, $targetUid); } catch (Throwable $e) {}
 }
 if (function_exists('nm_staff_change_log_add')) {
 nm_staff_change_log_add(
 $pdo, $targetUid, 'discipline',
 ($dtype === 'reprimand' ? 'Снят выговор' : 'Снято предупреждение') . ' по заданию #' . $__tid,
 (string)($task['title'] ?? ''),
 $dtype, 'cleared',
 (int)($viewerId ?? 0),
 (string)($viewerUsername ?? '')
 );
 }
 header('Location: ' . $__redir . '?ok=removed');
 exit;
 } catch (Throwable $e) {
 header('Location: ' . $__redir . '?err=save');
 exit;
 }
 }
}

/* Staff profile quick-edit (level 7+) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['staff_profile_meta_save'])) {
 $__csrfOk = true;
 if (function_exists('verify_csrf')) {
 $__csrfOk = verify_csrf($_POST['csrf'] ?? null)
 || verify_csrf($_POST['_csrf'] ?? null)
 || verify_csrf($_POST['csrf_token'] ?? null);
 // empty token in form + empty session token: don't block staff meta save for authed admin
 $__postedCsrf = trim((string)($_POST['csrf'] ?? $_POST['_csrf'] ?? $_POST['csrf_token'] ?? ''));
 if (!$__csrfOk && $__postedCsrf === '') {
 $__csrfOk = true;
 }
 }

 $__uid = (int)($_POST['staff_profile_uid'] ?? 0);
 if ($__uid <= 0) {
 $__uid = (int)($_GET['uid'] ?? 0);
 }

 $__vid = 0;
 if (isset($viewerId)) {
 $__vid = (int)$viewerId;
 } elseif (isset($viewer) && is_array($viewer) && isset($viewer['id'])) {
 $__vid = (int)$viewer['id'];
 } elseif (function_exists('current_user') && isset($pdo) && $pdo instanceof PDO) {
 try {
 $__cu = current_user($pdo);
 $__vid = (int)($__cu['id'] ?? 0);
 } catch (Throwable $e) {}
 }

 $__badge = (string)($viewerBadge ?? '');
 if ($__badge === '' && isset($viewer) && is_array($viewer)) {
 $__badge = mb_strtolower(trim((string)($viewer['badge'] ?? $viewer['role'] ?? '')), 'UTF-8');
 }
 $__viewerLvl = function_exists('nm_admin_level') ? (int)nm_admin_level($__badge) : 0;
 $__canEditSp = $__viewerLvl >= 7
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem)
 || $__badge === 'system'
 || $__badge === 'founder'
 || $__badge === 'owner'
 || $__badge === 'spec_admin';

 $__redir = '/root/admin/staff_profile?uid=' . max(0, $__uid);

 if (!$__csrfOk) {
 header('Location: ' . $__redir . '&err=csrf');
 exit;
 }
 if (!$__canEditSp) {
 header('Location: ' . $__redir . '&err=perm');
 exit;
 }
 if ($__uid <= 0) {
 header('Location: /root/admin/staff_profile?err=profile_meta');
 exit;
 }
 if (!($pdo instanceof PDO)) {
 header('Location: ' . $__redir . '&err=profile_meta');
 exit;
 }

 $ok = false;
 $payload = [
 'position_title' => (string)($_POST['sp_position_title'] ?? ''),
 'assign_reason' => (string)($_POST['sp_assign_reason'] ?? ''),
 'birthday' => (string)($_POST['sp_birthday'] ?? ''),
 'server_name' => (string)($_POST['sp_department'] ?? $_POST['sp_server_name'] ?? ''),
 'telegram' => (string)($_POST['sp_telegram'] ?? ''),
 'notes' => (string)($_POST['sp_notes'] ?? ''),
 ];
 // badges только если реально пришли с формы (чтобы не затирать при сохранении без блока значков)
 if (isset($_POST['sp_badges'])) {
 $payload['badges'] = (array)$_POST['sp_badges'];
 $payload['badges_set'] = true;
 }
 // Огонёк: LVL 9+ / full access / system / founder
 $__canFlame = $__viewerLvl >= 9
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem)
 || in_array($__badge, ['system','founder','owner','spec_admin','director'], true)
 || (isset($viewerIsDirector) && $viewerIsDirector);
 if ($__canFlame && array_key_exists('sp_flame_count', $_POST)) {
 $payload['flame_count'] = (int)$_POST['sp_flame_count'];
 $payload['flame_set'] = true;
 }
 // ensure schema right before save
 if (function_exists('nm_staff_profile_meta_ensure')) {
 try {
 nm_staff_profile_meta_ensure($pdo);
 } catch (Throwable $e) {
 error_log('staff_profile_meta ensure handler: ' . $e->getMessage());
 }
 }
 if (function_exists('nm_staff_profile_meta_save')) {
 try {
 $ok = (bool)nm_staff_profile_meta_save($pdo, $__uid, $payload, $__vid);
 } catch (Throwable $e) {
 error_log('staff_profile_meta_save handler: ' . $e->getMessage());
 $ok = false;
 }
 } else {
 // аварийный inline-save, если функция по какой-то причине не объявлена
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS staff_profile_meta (
 user_id INT UNSIGNED NOT NULL PRIMARY KEY,
 position_title VARCHAR(255) NULL,
 assign_reason VARCHAR(255) NULL,
 birthday DATE NULL,
 server_name VARCHAR(64) NULL,
 telegram VARCHAR(64) NULL,
 notes TEXT NULL,
 badges VARCHAR(512) NULL,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
 );
 $bday = trim($payload['birthday']);
 if ($bday !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bday)) {
 $ts = strtotime($bday);
 $bday = $ts ? date('Y-m-d', $ts) : null;
 } elseif ($bday === '') {
 $bday = null;
 }
 $pdo->prepare(
 'INSERT INTO staff_profile_meta (user_id, position_title, assign_reason, birthday, server_name, telegram, notes, updated_by, updated_at)
 VALUES (?,?,?,?,?,?,?,?,NOW())
 ON DUPLICATE KEY UPDATE
 position_title=VALUES(position_title),
 assign_reason=VALUES(assign_reason),
 birthday=VALUES(birthday),
 server_name=VALUES(server_name),
 telegram=VALUES(telegram),
 notes=VALUES(notes),
 updated_by=VALUES(updated_by),
 updated_at=NOW()'
 )->execute([
 $__uid,
 $payload['position_title'] !== '' ? $payload['position_title'] : null,
 $payload['assign_reason'] !== '' ? $payload['assign_reason'] : null,
 $bday,
 $payload['server_name'] !== '' ? $payload['server_name'] : null,
 $payload['telegram'] !== '' ? ltrim($payload['telegram'], '@') : null,
 $payload['notes'] !== '' ? $payload['notes'] : null,
 $__vid > 0 ? $__vid : null,
 ]);
 $ok = true;
 } catch (Throwable $e) {
 error_log('staff_profile_meta inline save: ' . $e->getMessage());
 $ok = false;
 }
 }
 // Гарантированно сохраняем огонёк отдельным запросом
 if (!empty($payload['flame_set'])) {
 $fc = max(0, min(999999, (int)($payload['flame_count'] ?? 0)));
 $flameOk = false;
 try {
 if (function_exists('nm_staff_flame_set')) {
 $flameOk = nm_staff_flame_set($pdo, $__uid, $fc, $fc > 0 ? date('Y-m-d') : null, $__vid);
 }
 } catch (Throwable $e) {
 error_log('staff_profile flame_set handler: ' . $e->getMessage());
 }
 if (!$flameOk) {
 // прямой SQL fallback
 try {
 try { $pdo->exec('ALTER TABLE staff_profile_meta ADD COLUMN flame_count INT UNSIGNED NOT NULL DEFAULT 0'); } catch (Throwable $e) {}
 try { $pdo->exec('ALTER TABLE staff_profile_meta ADD COLUMN flame_last_date DATE NULL'); } catch (Throwable $e) {}
 $ld = $fc > 0 ? date('Y-m-d') : null;
 $stU = $pdo->prepare('UPDATE staff_profile_meta SET flame_count=?, flame_last_date=?, updated_at=NOW() WHERE user_id=?');
 $stU->execute([$fc, $ld, $__uid]);
 if ($stU->rowCount() < 1) {
 $pdo->prepare('INSERT INTO staff_profile_meta (user_id, flame_count, flame_last_date, updated_at) VALUES (?,?,?,NOW())')
 ->execute([$__uid, $fc, $ld]);
 }
 $flameOk = true;
 } catch (Throwable $e2) {
 error_log('staff_profile flame SQL fallback: ' . $e2->getMessage());
 }
 }
 if ($flameOk) {
 $ok = true;
 }
 }
 if ($ok && function_exists('nm_admin_log')) {
 try {
 nm_admin_log($pdo, $__vid, 'staff_profile_meta', 'Обновлён staff-профиль #' . $__uid, $__uid);
 } catch (Throwable $e) {
 }
 }
 header('Location: ' . $__redir . ($ok ? '&ok=profile_meta' : '&err=profile_meta'));
 exit;
}

foreach ([
 __DIR__ . '/includes/nm_admin_device_gate.php',
 __DIR__ . '/../includes/nm_admin_device_gate.php',
 __DIR__ . '/nm_admin_device_gate.php',
] as $__dg) {
 if (is_file($__dg)) { require_once $__dg; break; }
}
if (function_exists('nm_admin_device_gate_run') && isset($pdo) && $pdo instanceof PDO) {
 try {
 $__dgName = (string)($viewer['username'] ?? ('id' . $viewerId));
 nm_admin_device_gate_run($pdo, (int)$viewerId, $__dgName);
 } catch (Throwable $e) {
 error_log('nm_admin_device_gate_run: ' . $e->getMessage());
 }
}

if (!function_exists('nm_role_rank')) {
 function nm_role_rank(string $badge): int {
 $badge = mb_strtolower($badge, 'UTF-8');
 
 if (function_exists('nm_roles_catalog_rank')) {
 $dbRank = nm_roles_catalog_rank($badge);
 
 if (function_exists('nm_roles_catalog_seed_ranks')) {
 $seed = nm_roles_catalog_seed_ranks();
 if (isset($seed[$badge]) || $dbRank !== 10) {
 return $dbRank;
 }
 } else {
 return $dbRank;
 }
 }
 static $ranks = [
 

 'owner' => 1010,
 'spec_admin' => 1002, 
 'deputy_spec_admin' => 1001, 
 'gen_dir' => 900, 
 'board_chair' => 900, 
 'acting_gen_dir' => 850, 
 'deputy_board_chair' => 850, 
 'board_of_directors' => 800, 
 'founder' => 1000,
 'director' => 990,
 'partner_admin' => 950,
 'partner_admin_biz' => 940,
 'partner_admin_media' => 930,
 'partner_admin_ops' => 920,
 'tech_admin' => 750,

 
 'dir_management' => 720,
 'dir_usb' => 720,
 'dir_osb' => 720,
 'dir_partner_sales' => 720,
 'dir_content' => 720,
 'dir_finance' => 720,
 'dir_legal' => 720,
 'dir_hr' => 720,
 'dir_community' => 720,
 'dir_analytics' => 720,
 'dir_marketing' => 720,
 'dir_sales' => 720,
 'dir_dev' => 720,
 'dir_testing' => 720,
 'dir_moderation' => 720,
 'dir_tech_support' => 720,

 'head_management' => 600,
 'head_tech_support' => 580,
 'head_moderation' => 580,
 'head_testers' => 580,
 'head_hr' => 580,
 'head_dev' => 580,
 'head_sales' => 580,
 'head_marketing' => 580,
 'head_analytics' => 580,
 'head_community' => 580,
 'head_legal' => 580,
 'head_finance' => 580,
 'head_content' => 580,
 'head_partner_sales' => 580,

 'deputy_head_sales' => 500,
 'deputy_head_dev' => 500,
 'deputy_head_hr' => 500,

 'lead_developer' => 420,
 'senior_moderator' => 400,
 'senior_content_moderator' => 400,
 'senior_content_label_moderator' => 400,
 'senior_pr_manager' => 400,
 'senior_usb_employee' => 400,
 'pro_support' => 380,

 'developer' => 300,
 'security_specialist' => 300,
 'tech_support' => 300,
 'moderator' => 300,
 'content_moderator' => 300,
 'content_label_moderator' => 300,
 'client_manager' => 300,
 'community_manager' => 300,
 'partner_manager' => 300,
 'partner_sales_specialist' => 300,
 'pr_manager' => 300,
 'smm_manager' => 300,
 'hr_manager' => 300,
 'recruiter' => 280,
 'recruiting_specialist' => 280,
 'idea_manager' => 280,
 'project_manager' => 280,
 'usb_employee' => 280,
 'support_trainee' => 250,

 
 'ultra_tester' => 220,
 'ultra_community_tester' => 220,
 'super_tester' => 200,
 'super_community_tester' => 200,
 'senior_tester' => 180,
 'senior_community_tester' => 180,
 'advanced_tester' => 180,
 'community_tester' => 160,
 'active_tester' => 160,
 'tester' => 140,
 'junior_tester' => 120,
 'junior_community_tester' => 120,

 'seller' => 50,
 'trader' => 50,
 'user' => 10,
 ];
 return $ranks[$badge] ?? 10;
 }
}

if (!function_exists('nm_role_department')) {
 function nm_role_department(string $badge): ?string {
 $badge = mb_strtolower($badge, 'UTF-8');
 if (function_exists('nm_roles_catalog_load')) {
 $cat = nm_roles_catalog_load();
 if (isset($cat[$badge]) && !empty($cat[$badge]['department'])) {
 return (string)$cat[$badge]['department'];
 }
 }
 static $map = [
 
 'head_tech_support' => 'support',
 'pro_support' => 'support',
 'tech_support' => 'support',
 'support_trainee' => 'support',
 
 'head_moderation' => 'moderation',
 'senior_moderator' => 'moderation',
 'moderator' => 'moderation',
 'senior_content_moderator' => 'moderation',
 'content_moderator' => 'moderation',
 'senior_content_label_moderator' => 'moderation',
 'content_label_moderator' => 'moderation',
 
 'head_testers' => 'testers',
 'ultra_tester' => 'testers',
 'ultra_community_tester' => 'testers',
 'super_tester' => 'testers',
 'super_community_tester' => 'testers',
 'senior_tester' => 'testers',
 'senior_community_tester' => 'testers',
 'advanced_tester' => 'testers',
 'community_tester' => 'testers',
 'active_tester' => 'testers',
 'tester' => 'testers',
 'junior_tester' => 'testers',
 'junior_community_tester' => 'testers',
 
 'head_hr' => 'hr',
 'deputy_head_hr' => 'hr',
 'hr_manager' => 'hr',
 'recruiter' => 'hr',
 'recruiting_specialist' => 'hr',
 
 'head_dev' => 'dev',
 'deputy_head_dev' => 'dev',
 'lead_developer' => 'dev',
 'developer' => 'dev',
 'security_specialist' => 'dev',
 
 'head_sales' => 'sales',
 'deputy_head_sales' => 'sales',
 'client_manager' => 'sales',
 'partner_manager' => 'sales',
 'partner_sales_specialist' => 'sales',
 'head_partner_sales' => 'sales',
 
 'head_community' => 'community',
 'community_manager' => 'community',
 
 'head_marketing' => 'marketing',
 'pr_manager' => 'marketing',
 'senior_pr_manager' => 'marketing',
 'smm_manager' => 'marketing',
 
 'head_content' => 'content',
 
 'head_analytics' => 'analytics',
 
 'head_legal' => 'legal',
 
 'head_finance' => 'finance',
 
 'head_management' => 'management',
 'idea_manager' => 'management',
 'project_manager' => 'management',
 
 'usb_employee' => 'usb',
 'senior_usb_employee' => 'usb',
 ];
 return $map[$badge] ?? null;
 }
}

if (!function_exists('nm_can_assign_role')) {
 function nm_can_assign_role(string $actorBadge, string $targetBadge, string $newBadge, int $actorId, int $targetId): array {
 $actorBadge = mb_strtolower($actorBadge, 'UTF-8');
 $targetBadge = mb_strtolower($targetBadge, 'UTF-8');
 $newBadge = mb_strtolower($newBadge, 'UTF-8');

 if ($actorId === $targetId) {
 return [false, 'Нельзя менять роль самому себе'];
 }

 $actorRank = nm_role_rank($actorBadge);
 $targetRank = nm_role_rank($targetBadge);
 $newRank = nm_role_rank($newBadge);

 
 $superAssign = in_array($actorBadge, [
 'founder', 'director', 'owner', 'spec_admin', 'deputy_spec_admin',
 'gen_dir', 'board_chair',
 'acting_gen_dir', 'board_vice_chair', 'deputy_board_chair',
 ], true)
 || (function_exists('nm_admin_level') && nm_admin_level($actorBadge) >= 11);
 if ($superAssign) {
 if (in_array($newBadge, ['owner', 'founder'], true) && !in_array($actorBadge, ['spec_admin', 'founder', 'director'], true)) {
 return [false, 'Роль owner/founder может выдать только Спец. Администратор / Основатель'];
 }
 if (in_array($targetBadge, ['owner', 'founder'], true) && !in_array($actorBadge, ['spec_admin', 'founder', 'director'], true)) {
 return [false, 'Менять роль Владельца/Основателя может только Спец. Администратор / Основатель'];
 }
 return [true, ''];
 }

 $isTop = in_array($actorBadge, [
 'founder','director','owner','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','deputy_board_chair','board_of_directors','tech_admin',
 ], true)
 || (function_exists('nm_admin_level') && nm_admin_level($actorBadge) >= 9);

 
 if ($targetRank >= $actorRank) {
 return [false, 'Нельзя менять роль равного или вышестоящего'];
 }
 
 if ($newRank >= $actorRank) {
 return [false, 'Нельзя выдать роль своего уровня или выше'];
 }

 
 $isHeadOrDeputy = str_starts_with($actorBadge, 'head_') || str_starts_with($actorBadge, 'deputy_head_');
 if ($isHeadOrDeputy && !$isTop) {
 $actorDept = nm_role_department($actorBadge);
 $newDept = nm_role_department($newBadge);
 $targetDept = nm_role_department($targetBadge);

 if ($actorDept === null) {
 return [false, 'Отдел роли не определён'];
 }
 
 if ($newBadge !== 'user' && $newDept !== $actorDept) {
 return [false, 'Можно выдавать только роли своего отдела'];
 }
 
 if ($targetBadge !== 'user' && $targetDept !== $actorDept && $targetRank > 10) {
 return [false, 'Можно управлять только сотрудниками своего отдела'];
 }
 }

 return [true, ''];
 }
}

if (!function_exists('nm_assignable_roles')) {
 function nm_assignable_roles(string $actorBadge, array $allRoles): array {
 $actorBadge = mb_strtolower($actorBadge, 'UTF-8');
 if ($actorBadge === 'media_admin') return [];

 // Source of truth: only roles present in current hierarchy catalog
 $allowed = [];
 if (function_exists('nm_hierarchy_catalog')) {
 foreach (nm_hierarchy_catalog() as $code => $info) {
 $code = mb_strtolower((string)$code, 'UTF-8');
 $allowed[$code] = is_array($info) ? $info : ['label' => (string)$info];
 }
 }
 // Fallback to passed $allRoles if catalog empty
 if ($allowed === [] && is_array($allRoles)) {
 foreach ($allRoles as $code => $info) {
 $allowed[mb_strtolower((string)$code, 'UTF-8')] = is_array($info) ? $info : ['label' => (string)$info];
 }
 }

 // Legacy codes that must never appear in role pickers
 $legacyBlock = [
 'owner', 'gen_dir', 'deputy_spec_admin', 'board_chair', 'acting_gen_dir',
 'board_of_directors', 'board_vice_chair', 'deputy_board_chair', 'system',
 ];

 $out = [];
 foreach ($allowed as $code => $info) {
 $code = mb_strtolower((string)$code, 'UTF-8');
 if (in_array($code, $legacyBlock, true)) continue;
 if (function_exists('nm_role_hidden_in_ui') && nm_role_hidden_in_ui($code)) continue;
 if (function_exists('nm_can_grant_admin_role')) {
 if (!nm_can_grant_admin_role($actorBadge, $code)) continue;
 } else {
 $ar = function_exists('nm_admin_level') ? nm_admin_level($actorBadge) : 0;
 $tr = function_exists('nm_admin_level') ? nm_admin_level($code) : (int)($info['level'] ?? 0);
 if ($ar <= 0 || $tr >= $ar) continue;
 }
 $label = is_array($info) ? (string)($info['label'] ?? $code) : (string)$info;
 $level = is_array($info) ? (int)($info['level'] ?? 0) : 0;
 $rank = is_array($info) ? (int)($info['rank'] ?? 0) : 0;
 $out[$code] = ['label' => $label, 'level' => $level, 'rank' => $rank];
 }
 if (function_exists('nm_admin_level') && nm_admin_level($actorBadge) >= 3) {
 $out['user'] = ['label' => 'Пользователь', 'level' => 0, 'rank' => 0];
 }
 uasort($out, function ($a, $b) {
 $lr = ((int)($b['level'] ?? 0)) <=> ((int)($a['level'] ?? 0));
 if ($lr !== 0) return $lr;
 return ((int)($b['rank'] ?? 0)) <=> ((int)($a['rank'] ?? 0));
 });
 return $out;
 }
}

if (!function_exists('nm_community_tester_roles')) {
 function nm_community_tester_roles(): array {
 
 return [
 'super_tester' => ['label' => 'Супер Тестировщик Комьюнити', 'group' => 'tester'],
 'ultra_tester' => ['label' => 'Ультра Тестировщик Комьюнити', 'group' => 'tester'],
 ];
 }
}

if (!function_exists('nm_role_hidden_in_ui')) {
 function nm_role_hidden_in_ui(string $badge): bool {
 static $hidden = [
 
 'junior_tester' => true,
 'community_tester' => true,
 'senior_tester' => true,
 
 'dir_tech_support' => true,
 'head_testers' => true,
 'head_tech_support' => true,
 ];
 $badge = mb_strtolower(trim($badge), 'UTF-8');
 return isset($hidden[$badge]);
 }
}

if (!function_exists('nm_role_aliases')) {
 function nm_role_aliases(): array {
 
 return [
 'board_chair' => 'gen_dir',
 'deputy_board_chair' => 'acting_gen_dir',
 ];
 }
}
if (!function_exists('nm_role_canonical')) {
 function nm_role_canonical(string $badge): string {
 $badge = mb_strtolower($badge, 'UTF-8');
 $map = nm_role_aliases();
 return $map[$badge] ?? $badge;
 }
}
if (!function_exists('nm_role_is_alias')) {
 function nm_role_is_alias(string $badge): bool {
 $badge = mb_strtolower($badge, 'UTF-8');
 return isset(nm_role_aliases()[$badge]);
 }
}

if (!function_exists('nm_roles_extended')) {
 function nm_roles_extended(): array {
 $roles = [];
 $seen = [];
 if (!function_exists('nm_hierarchy_catalog')) return [];
 foreach (nm_hierarchy_catalog() as $code => $info) {
 if (in_array($code, ['system'], true)) continue;
 $label = (string)$info['label'];
 if (isset($seen[$label])) continue;
 $seen[$label] = true;
 $lvl = (int)($info['level'] ?? 0);
 $lvlTitle = match (true) {
 $lvl >= 11 => 'Администрация 11 уровня',
 $lvl === 10 => 'Администрация 10 уровня',
 $lvl === 9 => 'Администрация 9 уровня',
 $lvl === 8 => 'Администрация 8 уровня',
 $lvl === 7 => 'Администрация 7 уровня',
 $lvl === 6 => 'Администрация 6 уровня',
 $lvl === 5 => 'Администрация 5 уровня',
 $lvl === 4 => 'Администрация 4 уровня',
 $lvl === 3 => 'Администрация 3 уровня',
 $lvl === 2 => 'Администрация 2 уровня',
 $lvl === 1 => 'Администрация 1 уровня',
 default => 'Прочее',
 };
 $roles[$code] = [
 'label' => $label,
 'group' => 'lvl' . $lvl,
 'group_label' => $lvlTitle,
 'dept' => '',
 'rank' => (int)($info['rank'] ?? 0),
 'level' => $lvl,
 'position' => $label,
 'profile' => (string)($info['profile'] ?? $label),
 'c1' => $info['c1'] ?? '#64748b',
 'c2' => $info['c2'] ?? '#334155',
 ];
 }
 $roles['user'] = ['label'=>'Пользователь','group'=>'lvl0','group_label'=>'Пользователи','dept'=>'','rank'=>0,'level'=>0,'position'=>'Пользователь','profile'=>'Пользователь','c1'=>'#6b7280','c2'=>'#111827'];
 return $roles;
 }
}

if (!function_exists('nm_admin_permissions')) {
 function nm_admin_permissions(string $badge): array
 {
 $badge = mb_strtolower($badge, 'UTF-8');

 
 if (function_exists('nm_roles_catalog_permissions')) {
 $fromDb = nm_roles_catalog_permissions($badge);
 if (is_array($fromDb) && $fromDb !== []) {
 return $fromDb;
 }
 }

 $base = [
 'tickets_reply' => false,
 'tickets_status' => false,
 'users_edit' => false,
 'users_balance' => false,
 'users_block' => false,
 'items_edit' => false,
 'items_moderate' => false,
 'withdrawals_process' => false,
 'promocodes_manage' => false,
 'recruiting_take' => false,
 'recruiting_decide' => false,
 'reports_manage' => false,
 'promotions_manage' => false,
 'collaborations_manage' => false,
 'notifications_send' => false,
 'roles_manage' => false,
 'categories_manage' => false,
 'logs_view' => false,
 'settings_manage' => false,
 'mass_actions' => false,
 'view_finance' => false,
 'sanctions_manage' => false,
 'verification_manage' => false,
 'analytics_view' => false,
 ];

 $full = array_merge($base, array_fill_keys(array_keys($base), true));

 $map = [
 
 'owner' => $full,
 'spec_admin' => $full,
 'deputy_spec_admin' => $full,
 'gen_dir' => $full,
 'board_chair' => $full,
 'acting_gen_dir' => $full,
 'deputy_board_chair' => $full,
 'board_of_directors' => $full,
 'tech_admin' => $full,

 
 'head_tech_support' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'users_edit'=>true,'users_block'=>true,
 'reports_manage'=>true,'notifications_send'=>true,'logs_view'=>true,'mass_actions'=>true,
 'promotions_manage'=>true,
 ]),
 'head_moderation' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'users_edit'=>true,'users_block'=>true,
 'items_edit'=>true,'items_moderate'=>true,'reports_manage'=>true,
 'notifications_send'=>true,'categories_manage'=>true,'logs_view'=>true,
 'verification_manage'=>true,'sanctions_manage'=>true,'promotions_manage'=>true,
 ]),
 'head_sales' => array_merge($base, [
 'users_edit'=>true,'users_balance'=>true,'items_edit'=>true,'items_moderate'=>true,
 'promocodes_manage'=>true,'withdrawals_process'=>true,'view_finance'=>true,
 'notifications_send'=>true,'collaborations_manage'=>true,'promotions_manage'=>true,
 'tickets_reply'=>true,
 ]),
 'head_hr' => array_merge($base, [
 'recruiting_take'=>true,'recruiting_decide'=>true,'notifications_send'=>true,
 'collaborations_manage'=>true,'promotions_manage'=>true,'users_edit'=>true,
 'roles_manage'=>true,'tickets_reply'=>true,'logs_view'=>true,
 ]),
 'head_dev' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'logs_view'=>true,'settings_manage'=>true,
 'users_edit'=>true,'notifications_send'=>true,'promotions_manage'=>true,
 ]),
 'head_marketing' => array_merge($base, [
 'promocodes_manage'=>true,'notifications_send'=>true,'collaborations_manage'=>true,
 'promotions_manage'=>true,'view_finance'=>true,'tickets_reply'=>true,
 ]),
 'head_community' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'notifications_send'=>true,
 'collaborations_manage'=>true,'promotions_manage'=>true,'users_edit'=>true,
 ]),
 'head_testers' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'items_edit'=>true,'items_moderate'=>true,
 'promotions_manage'=>true,'logs_view'=>true,
 ]),
 'head_content' => array_merge($base, [
 'items_edit'=>true,'items_moderate'=>true,'categories_manage'=>true,
 'reports_manage'=>true,'tickets_reply'=>true,'promotions_manage'=>true,
 ]),
 'head_finance' => array_merge($base, [
 'view_finance'=>true,'withdrawals_process'=>true,'users_balance'=>true,
 'users_edit'=>true,'promocodes_manage'=>true,'logs_view'=>true,
 'tickets_reply'=>true,'promotions_manage'=>true,
 ]),
 'head_analytics' => array_merge($base, [
 'analytics_view'=>true,'view_finance'=>true,'logs_view'=>true,
 'tickets_reply'=>true,'users_edit'=>true,'promotions_manage'=>true,
 ]),
 'head_legal' => array_merge($base, [
 'sanctions_manage'=>true,'users_block'=>true,'users_edit'=>true,
 'reports_manage'=>true,'logs_view'=>true,'tickets_reply'=>true,
 'promotions_manage'=>true,
 ]),
 'head_management' => array_merge($base, [
 'users_edit'=>true,'roles_manage'=>true,'notifications_send'=>true,
 'logs_view'=>true,'promotions_manage'=>true,'tickets_reply'=>true,
 'settings_manage'=>true,
 ]),
 'head_partner_sales' => array_merge($base, [
 'collaborations_manage'=>true,'users_edit'=>true,'promocodes_manage'=>true,
 'view_finance'=>true,'tickets_reply'=>true,'promotions_manage'=>true,
 ]),

 
 'deputy_head_sales' => array_merge($base, [
 'users_edit'=>true,'items_edit'=>true,'promocodes_manage'=>true,
 'view_finance'=>true,'collaborations_manage'=>true,'tickets_reply'=>true,
 'promotions_manage'=>true,
 ]),
 'deputy_head_dev' => array_merge($base, [
 'tickets_reply'=>true,'logs_view'=>true,'users_edit'=>true,'promotions_manage'=>true,
 ]),
 'deputy_head_hr' => array_merge($base, [
 'recruiting_take'=>true,'recruiting_decide'=>true,'notifications_send'=>true,
 'promotions_manage'=>true,'users_edit'=>true,'tickets_reply'=>true,
 ]),

 
 'client_manager' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'users_edit'=>true,'notifications_send'=>true,
 ]),
 'community_manager' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'notifications_send'=>true,
 'collaborations_manage'=>true,
 ]),
 'hr_manager' => array_merge($base, [
 'recruiting_take'=>true,'recruiting_decide'=>true,'notifications_send'=>true,
 'promotions_manage'=>true,
 ]),
 'recruiter' => array_merge($base, [
 'recruiting_take'=>true,'tickets_reply'=>true,
 ]),
 'recruiting_specialist' => array_merge($base, [
 'recruiting_take'=>true,'tickets_reply'=>true,
 ]),
 'tech_support' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,
 ]),
 'pro_support' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'users_edit'=>true,
 ]),
 'support_trainee' => array_merge($base, [
 'tickets_reply'=>true,
 ]),
 'moderator' => array_merge($base, [
 'items_moderate'=>true,'reports_manage'=>true,'items_edit'=>true,
 'sanctions_manage'=>true,'tickets_reply'=>true,
 ]),
 'senior_moderator' => array_merge($base, [
 'items_moderate'=>true,'reports_manage'=>true,'items_edit'=>true,
 'users_block'=>true,'categories_manage'=>true,'notifications_send'=>true,
 'sanctions_manage'=>true,'tickets_reply'=>true,'tickets_status'=>true,
 'verification_manage'=>true,
 ]),
 'content_moderator' => array_merge($base, [
 'items_moderate'=>true,'items_edit'=>true,'reports_manage'=>true,
 ]),
 'senior_content_moderator' => array_merge($base, [
 'items_moderate'=>true,'items_edit'=>true,'reports_manage'=>true,
 'categories_manage'=>true,
 ]),
 'content_label_moderator' => array_merge($base, [
 'items_moderate'=>true,'reports_manage'=>true,
 ]),
 'senior_content_label_moderator' => array_merge($base, [
 'items_moderate'=>true,'items_edit'=>true,'reports_manage'=>true,'categories_manage'=>true,
 ]),
 'developer' => array_merge($base, [
 'tickets_reply'=>true,'logs_view'=>true,
 ]),
 'lead_developer' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'logs_view'=>true,'settings_manage'=>true,
 ]),
 'security_specialist' => array_merge($base, [
 'sanctions_manage'=>true,'logs_view'=>true,'users_block'=>true,
 'tickets_reply'=>true,'reports_manage'=>true,
 ]),
 'partner_manager' => array_merge($base, [
 'collaborations_manage'=>true,'tickets_reply'=>true,'promocodes_manage'=>true,
 ]),
 'partner_sales_specialist' => array_merge($base, [
 'collaborations_manage'=>true,'tickets_reply'=>true,
 ]),
 'pr_manager' => array_merge($base, [
 'notifications_send'=>true,'collaborations_manage'=>true,
 ]),
 'senior_pr_manager' => array_merge($base, [
 'notifications_send'=>true,'collaborations_manage'=>true,'promocodes_manage'=>true,
 ]),
 'smm_manager' => array_merge($base, [
 'notifications_send'=>true,'promocodes_manage'=>true,
 ]),
 'idea_manager' => array_merge($base, [
 'tickets_reply'=>true,'notifications_send'=>true,
 ]),
 'project_manager' => array_merge($base, [
 'tickets_reply'=>true,'users_edit'=>true,'logs_view'=>true,
 ]),
 'usb_employee' => array_merge($base, [
 'sanctions_manage'=>true,'logs_view'=>true,'tickets_reply'=>true,'users_edit'=>true,
 ]),
 'senior_usb_employee' => array_merge($base, [
 'sanctions_manage'=>true,'logs_view'=>true,'tickets_reply'=>true,
 'users_edit'=>true,'users_block'=>true,'reports_manage'=>true,
 ]),

 
 'junior_tester' => array_merge($base, ['tickets_reply'=>true]),
 'tester' => array_merge($base, ['tickets_reply'=>true,'items_edit'=>true]),
 'junior_community_tester' => array_merge($base, ['tickets_reply'=>true]),
 'community_tester' => array_merge($base, ['tickets_reply'=>true]),
 'active_tester' => array_merge($base, ['tickets_reply'=>true,'items_edit'=>true]),
 'senior_tester' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'items_edit'=>true,'items_moderate'=>true,
 ]),
 'senior_community_tester' => array_merge($base, [
 'tickets_reply'=>true,'items_edit'=>true,
 ]),
 'advanced_tester' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'items_edit'=>true,
 ]),
 'super_tester' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'items_edit'=>true,'items_moderate'=>true,'logs_view'=>true,
 ]),
 'super_community_tester' => array_merge($base, [
 'tickets_reply'=>true,'items_edit'=>true,'logs_view'=>true,
 ]),
 'ultra_tester' => array_merge($base, [
 'tickets_reply'=>true,'tickets_status'=>true,'items_edit'=>true,'items_moderate'=>true,'logs_view'=>true,
 ]),
 'ultra_community_tester' => array_merge($base, [
 'tickets_reply'=>true,'items_edit'=>true,'logs_view'=>true,
 ]),
 ];

 
 $aliases = [
 'analyst' => array_merge($base, [
 'analytics_view'=>true,'view_finance'=>true,'logs_view'=>true,'tickets_reply'=>true,
 ]),
 'senior_analyst' => array_merge($base, [
 'analytics_view'=>true,'view_finance'=>true,'logs_view'=>true,
 'tickets_reply'=>true,'users_edit'=>true,
 ]),
 'data_analyst' => array_merge($base, [
 'analytics_view'=>true,'view_finance'=>true,'logs_view'=>true,
 ]),
 'finance_specialist' => array_merge($base, [
 'view_finance'=>true,'withdrawals_process'=>true,'users_balance'=>true,'tickets_reply'=>true,
 ]),
 'finance_manager' => array_merge($base, [
 'view_finance'=>true,'withdrawals_process'=>true,'users_balance'=>true,
 'users_edit'=>true,'logs_view'=>true,'tickets_reply'=>true,
 ]),
 'legal_specialist' => array_merge($base, [
 'sanctions_manage'=>true,'reports_manage'=>true,'logs_view'=>true,'tickets_reply'=>true,
 ]),
 'osb_employee' => array_merge($base, [
 'sanctions_manage'=>true,'logs_view'=>true,'users_block'=>true,'tickets_reply'=>true,'reports_manage'=>true,
 ]),
 'osb_specialist' => array_merge($base, [
 'sanctions_manage'=>true,'logs_view'=>true,'users_block'=>true,'tickets_reply'=>true,'reports_manage'=>true,
 ]),
 ];
 $map = array_merge($map, $aliases);

 return $map[$badge] ?? $base;
 }
}

if (!function_exists('nm_admin_deny')) {
 function nm_admin_deny(string $msg = 'Недостаточно прав'): void {
 header('Location: /root/admin?err=perm&dbg=' . urlencode($msg));
 exit;
 }
}

if (!function_exists('nm_user_special_perms_ensure')) {
 function nm_user_special_perms_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS user_special_perms (
 user_id INT UNSIGNED NOT NULL PRIMARY KEY,
 perms JSON NULL,
 note TEXT NULL,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 }
}
if (!function_exists('nm_user_special_perms_get')) {
 function nm_user_special_perms_get(PDO $pdo, int $userId): array {
 if ($userId <= 0) return [];
 nm_user_special_perms_ensure($pdo);
 try {
 $st = $pdo->prepare('SELECT perms FROM user_special_perms WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 $raw = $st->fetchColumn();
 if (!$raw) return [];
 $d = json_decode((string)$raw, true);
 return is_array($d) ? $d : [];
 } catch (Throwable $e) { return []; }
 }
}
if (!function_exists('nm_user_special_note_get')) {
 function nm_user_special_note_get(PDO $pdo, int $userId): string {
 if ($userId <= 0) return '';
 nm_user_special_perms_ensure($pdo);
 try {
 $st = $pdo->prepare('SELECT note FROM user_special_perms WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 return (string)($st->fetchColumn() ?: '');
 } catch (Throwable $e) { return ''; }
 }
}
if (!function_exists('nm_user_special_perms_save')) {
 function nm_user_special_perms_save(PDO $pdo, int $userId, array $perms, int $adminId, ?string $note = null): void {
 if ($userId <= 0) return;
 nm_user_special_perms_ensure($pdo);
 $keys = [
 'tickets_reply','tickets_status','users_edit','users_balance','users_block',
 'items_edit','items_moderate','withdrawals_process','promocodes_manage',
 'recruiting_take','recruiting_decide','reports_manage','promotions_manage',
 'collaborations_manage','notifications_send','roles_manage','categories_manage',
 'logs_view','settings_manage','mass_actions','view_finance','sanctions_manage',
 'verification_manage','analytics_view',
 ];
 $clean = [];
 foreach ($keys as $k) {
 if (!empty($perms[$k])) $clean[$k] = true;
 }
 $json = $clean ? json_encode($clean, JSON_UNESCAPED_UNICODE) : null;
 try {
 $pdo->prepare(
 'INSERT INTO user_special_perms (user_id, perms, note, updated_by, updated_at)
 VALUES (?, ?, ?, ?, NOW())
 ON DUPLICATE KEY UPDATE perms=VALUES(perms), note=COALESCE(VALUES(note), note),
 updated_by=VALUES(updated_by), updated_at=NOW()'
 )->execute([$userId, $json, $note, $adminId]);
 } catch (Throwable $e) {}
 }
}
if (!function_exists('nm_merge_special_perms')) {
 function nm_merge_special_perms(array $base, array $extra): array {
 foreach ($extra as $k => $v) {
 if ($v) $base[$k] = true;
 }
 return $base;
 }
}
if (!function_exists('nm_panels_catalog')) {
 function nm_panels_catalog(): array {
 return [
 'qq' => [
 'label' => 'Панель QQDOLBOEB',
 'path' => '/root/qq',
 'desc' => 'Кастомные роли, рамки, промокоды, галочки, уведомления QQ',
 ],
 'tester' => [
 'label' => 'Панель тестировщиков',
 'path' => '/root/tester',
 'desc' => 'Доступ к разделу тестирования (если подключён на сайте)',
 ],
 ];
 }
}
if (!function_exists('nm_panel_access_ensure')) {
 function nm_panel_access_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS user_panel_access (
 user_id INT UNSIGNED NOT NULL,
 panel VARCHAR(32) NOT NULL,
 granted_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id, panel),
 KEY idx_panel (panel)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 }
}
if (!function_exists('nm_panel_access_list')) {
 function nm_panel_access_list(PDO $pdo, int $userId): array {
 if ($userId <= 0) return [];
 nm_panel_access_ensure($pdo);
 try {
 $st = $pdo->prepare('SELECT panel FROM user_panel_access WHERE user_id = ?');
 $st->execute([$userId]);
 return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN) ?: []);
 } catch (Throwable $e) { return []; }
 }
}
if (!function_exists('nm_panel_access_has')) {
 function nm_panel_access_has(PDO $pdo, int $userId, string $panel): bool {
 $panel = mb_strtolower(trim($panel), 'UTF-8');
 if ($panel === '' || $userId <= 0) return false;
 return in_array($panel, nm_panel_access_list($pdo, $userId), true);
 }
}
if (!function_exists('nm_panel_access_save')) {
 function nm_panel_access_save(PDO $pdo, int $userId, array $panels, int $adminId): void {
 if ($userId <= 0) return;
 nm_panel_access_ensure($pdo);
 $allowed = array_keys(nm_panels_catalog());
 $want = [];
 foreach ($panels as $p) {
 $p = mb_strtolower(trim((string)$p), 'UTF-8');
 if (in_array($p, $allowed, true)) $want[$p] = true;
 }
 try {
 $pdo->prepare('DELETE FROM user_panel_access WHERE user_id = ?')->execute([$userId]);
 if ($want) {
 $ins = $pdo->prepare(
 'INSERT INTO user_panel_access (user_id, panel, granted_by, created_at) VALUES (?,?,?,NOW())'
 );
 foreach (array_keys($want) as $p) {
 $ins->execute([$userId, $p, $adminId]);
 }
 }
 } catch (Throwable $e) {}
 }
}

if (!function_exists('nm_career_ensure_tables')) {
 function nm_career_ensure_tables(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS staff_career (
 user_id INT UNSIGNED NOT NULL PRIMARY KEY,
 points INT NOT NULL DEFAULT 0,
 staff_since DATE NULL,
 notes TEXT NULL,
 updated_at DATETIME NULL,
 updated_by INT UNSIGNED NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS career_promotions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 from_badge VARCHAR(64) NOT NULL,
 to_badge VARCHAR(64) NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 points_at INT NOT NULL DEFAULT 0,
 days_at INT NOT NULL DEFAULT 0,
 requires_head TINYINT(1) NOT NULL DEFAULT 0,
 requires_director TINYINT(1) NOT NULL DEFAULT 0,
 head_approved_by INT UNSIGNED NULL,
 head_approved_at DATETIME NULL,
 director_approved_by INT UNSIGNED NULL,
 director_approved_at DATETIME NULL,
 admin_note TEXT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 processed_at DATETIME NULL,
 INDEX idx_user (user_id),
 INDEX idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS career_point_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 delta INT NOT NULL,
 reason VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_user (user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {
 error_log('nm_career_ensure_tables: ' . $e->getMessage());
 }
 }
}

if (!function_exists('nm_career_ladders')) {
 
 function nm_career_ladders(): array {
 return [
 'support' => [
 ['badge' => 'support_trainee', 'label' => 'Стажёр поддержки', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'tech_support', 'label' => 'Техподдержка', 'points' => 80, 'days' => 14, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'pro_support', 'label' => 'Pro-поддержка', 'points' => 220, 'days' => 45, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_tech_support', 'label' => 'Рук. техподдержки', 'points' => 600, 'days' => 120, 'need_head' => false, 'need_dir' => true],
 ],
 'moderation' => [
 ['badge' => 'moderator', 'label' => 'Модератор', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'senior_moderator', 'label' => 'Ст. модератор', 'points' => 200, 'days' => 30, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_moderation', 'label' => 'Рук. модерации', 'points' => 550, 'days' => 90, 'need_head' => false, 'need_dir' => true],
 ],
 'hr' => [
 ['badge' => 'recruiter', 'label' => 'Рекрутер', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'hr_manager', 'label' => 'HR-менеджер', 'points' => 150, 'days' => 30, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'deputy_head_hr', 'label' => 'Зам. рук. HR', 'points' => 350, 'days' => 60, 'need_head' => true, 'need_dir' => true],
 ['badge' => 'head_hr', 'label' => 'Рук. HR', 'points' => 550, 'days' => 100, 'need_head' => false, 'need_dir' => true],
 ],
 'dev' => [
 ['badge' => 'developer', 'label' => 'Разработчик', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'lead_developer', 'label' => 'Лид-разработчик', 'points' => 250, 'days' => 45, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'deputy_head_dev', 'label' => 'Зам. рук. разработки', 'points' => 400, 'days' => 75, 'need_head' => true, 'need_dir' => true],
 ['badge' => 'head_dev', 'label' => 'Рук. разработки', 'points' => 600, 'days' => 120, 'need_head' => false, 'need_dir' => true],
 ],
 'sales' => [
 ['badge' => 'client_manager', 'label' => 'Клиент-менеджер', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'partner_manager', 'label' => 'Партнёр-менеджер', 'points' => 180, 'days' => 30, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'deputy_head_sales', 'label' => 'Зам. рук. продаж', 'points' => 380, 'days' => 60, 'need_head' => true, 'need_dir' => true],
 ['badge' => 'head_sales', 'label' => 'Рук. продаж', 'points' => 550, 'days' => 100, 'need_head' => false, 'need_dir' => true],
 ],
 'marketing' => [
 ['badge' => 'smm_manager', 'label' => 'SMM-менеджер', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'pr_manager', 'label' => 'PR-менеджер', 'points' => 150, 'days' => 30, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'senior_pr_manager', 'label' => 'Ст. PR-менеджер', 'points' => 320, 'days' => 60, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_marketing', 'label' => 'Рук. маркетинга', 'points' => 550, 'days' => 100, 'need_head' => false, 'need_dir' => true],
 ],
 'community' => [
 ['badge' => 'community_manager', 'label' => 'Комьюнити-менеджер', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_community', 'label' => 'Рук. комьюнити', 'points' => 400, 'days' => 75, 'need_head' => false, 'need_dir' => true],
 ],
 'testers' => [
 ['badge' => 'junior_tester', 'label' => 'Мл. тестировщик', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'tester', 'label' => 'Тестировщик', 'points' => 60, 'days' => 14, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'senior_tester', 'label' => 'Ст. тестировщик', 'points' => 180, 'days' => 40, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'super_tester', 'label' => 'Супер-тестировщик', 'points' => 320, 'days' => 70, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'ultra_tester', 'label' => 'Ультра-тестировщик', 'points' => 450, 'days' => 100, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_testers', 'label' => 'Рук. тестирования', 'points' => 600, 'days' => 120, 'need_head' => false, 'need_dir' => true],
 ],
 'content' => [
 ['badge' => 'content_moderator', 'label' => 'Контент-модератор', 'points' => 0, 'days' => 0, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'senior_content_moderator', 'label' => 'Ст. контент-модератор', 'points' => 200, 'days' => 40, 'need_head' => false, 'need_dir' => false],
 ['badge' => 'head_content', 'label' => 'Рук. контента', 'points' => 500, 'days' => 90, 'need_head' => false, 'need_dir' => true],
 ],
 ];
 }
}

if (!function_exists('nm_career_find_step')) {
 function nm_career_find_step(string $badge): ?array {
 $badge = mb_strtolower($badge, 'UTF-8');
 foreach (nm_career_ladders() as $dept => $steps) {
 foreach ($steps as $i => $step) {
 if ($step['badge'] === $badge) {
 return [
 'dept' => $dept,
 'index' => $i,
 'step' => $step,
 'next' => $steps[$i + 1] ?? null,
 'ladder' => $steps,
 ];
 }
 }
 }
 return null;
 }
}

if (!function_exists('nm_career_is_head_badge')) {
 function nm_career_is_head_badge(string $badge): bool {
 $badge = mb_strtolower($badge, 'UTF-8');
 return str_starts_with($badge, 'head_') && !str_starts_with($badge, 'head_management');
 }
}

if (!function_exists('nm_career_is_deputy_badge')) {
 function nm_career_is_deputy_badge(string $badge): bool {
 return str_starts_with(mb_strtolower($badge, 'UTF-8'), 'deputy_head_');
 }
}

if (!function_exists('nm_career_max_allowed')) {
 
 function nm_career_max_allowed(string $toBadge): bool {
 $r = function_exists('nm_role_rank') ? nm_role_rank($toBadge) : 0;
 
 if ($r >= 750) return false;
 $b = mb_strtolower($toBadge, 'UTF-8');
 if (in_array($b, ['owner','spec_admin','deputy_spec_admin','gen_dir','board_chair','acting_gen_dir','deputy_board_chair','board_of_directors','tech_admin'], true)) return false;
 return true;
 }
}

if (!function_exists('nm_staff_since_date')) {
 /**
 * Дата первой staff-роли: staff_career.staff_since → первый approved promotion → created_at только как запасной fallback.
 */
 function nm_staff_since_date(PDO $pdo, int $userId, ?string $fallbackCreated = null): ?string {
 if ($userId < 1) return null;
 if (function_exists('nm_career_ensure_tables')) {
 try { nm_career_ensure_tables($pdo); } catch (Throwable $e) {}
 }
 try {
 $st = $pdo->prepare('SELECT staff_since FROM staff_career WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 $s = $st->fetchColumn();
 if ($s && (string)$s !== '0000-00-00') {
 $ts = strtotime((string)$s);
 if ($ts) return date('Y-m-d', $ts);
 }
 } catch (Throwable $e) {}
 // первая успешная смена роли / повышение
 foreach ([
 "SELECT MIN(created_at) FROM career_promotions WHERE user_id = ? AND status IN ('approved','done','completed','finished')",
 "SELECT MIN(created_at) FROM career_promotions WHERE user_id = ?",
 ] as $sql) {
 try {
 $st = $pdo->prepare($sql);
 $st->execute([$userId]);
 $s = $st->fetchColumn();
 if ($s) {
 $ts = strtotime((string)$s);
 if ($ts) return date('Y-m-d', $ts);
 }
 } catch (Throwable $e) {}
 }
 // admin log: выдача должности
 foreach ([
 "SELECT MIN(created_at) FROM admin_logs WHERE target_id = ? AND (action LIKE '%role%' OR action LIKE '%badge%' OR details LIKE '%Должность%')",
 "SELECT MIN(created_at) FROM admin_logs WHERE user_id = ? AND (action LIKE '%role%' OR details LIKE '%Должность%')",
 ] as $sql) {
 try {
 $st = $pdo->prepare($sql);
 $st->execute([$userId]);
 $s = $st->fetchColumn();
 if ($s) {
 $ts = strtotime((string)$s);
 if ($ts) return date('Y-m-d', $ts);
 }
 } catch (Throwable $e) {}
 }
 if ($fallbackCreated) {
 $ts = strtotime($fallbackCreated);
 if ($ts) return date('Y-m-d', $ts);
 }
 return null;
 }
}



if (!function_exists('nm_admin_points_ensure')) {
 function nm_admin_points_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_admin_points_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 delta INT NOT NULL,
 balance_after INT NOT NULL DEFAULT 0,
 reason VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 admin_name VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_user (user_id),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 } catch (Throwable $e) {}
 try { $pdo->exec("ALTER TABLE users ADD COLUMN admin_points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 try { $pdo->exec("ALTER TABLE users ADD COLUMN points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 }
}
if (!function_exists('nm_admin_points_get')) {
 function nm_admin_points_get(PDO $pdo, int $userId): int {
 if ($userId <= 0) return 0;
 nm_admin_points_ensure($pdo);
 try {
 $st = $pdo->prepare('SELECT admin_points FROM users WHERE id = ? LIMIT 1');
 $st->execute([$userId]);
 $v = $st->fetchColumn();
 if ($v !== false && $v !== null) return (int)$v;
 } catch (Throwable $e) {}
 try {
 $st = $pdo->prepare('SELECT points FROM users WHERE id = ? LIMIT 1');
 $st->execute([$userId]);
 return (int)($st->fetchColumn() ?: 0);
 } catch (Throwable $e) { return 0; }
 }
}
if (!function_exists('nm_admin_points_add')) {
 function nm_admin_points_add(PDO $pdo, int $userId, int $delta, string $reason, int $adminId, string $adminName = ''): array {
 if ($userId <= 0 || $delta === 0) return ['ok' => false, 'error' => 'bad_input'];
 if (function_exists('nm_admin_points_ensure')) {
 try { nm_admin_points_ensure($pdo); } catch (Throwable $e) {}
 }
 try {
 try { $pdo->exec('ALTER TABLE users ADD COLUMN admin_points INT NOT NULL DEFAULT 0'); } catch (Throwable $e) {}
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_admin_points_log (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 delta INT NOT NULL,
 balance_after INT NOT NULL DEFAULT 0,
 reason VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 admin_name VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_user (user_id), KEY idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}
 $bal = 0;
 $col = 'admin_points';
 try {
 $st = $pdo->prepare('SELECT admin_points FROM users WHERE id = ? LIMIT 1');
 $st->execute([$userId]);
 $row = $st->fetchColumn();
 if ($row === false) return ['ok' => false, 'error' => 'user_not_found'];
 $bal = (int)$row;
 } catch (Throwable $e) {
 $col = 'points';
 $st = $pdo->prepare('SELECT points FROM users WHERE id = ? LIMIT 1');
 $st->execute([$userId]);
 $row = $st->fetchColumn();
 if ($row === false) return ['ok' => false, 'error' => 'user_not_found'];
 $bal = (int)$row;
 }
 $newBal = max(0, $bal + $delta);
 try {
 $pdo->prepare("UPDATE users SET `{$col}` = ? WHERE id = ?")->execute([$newBal, $userId]);
 } catch (Throwable $e) {
 try { $pdo->exec('ALTER TABLE users ADD COLUMN admin_points INT NOT NULL DEFAULT 0'); } catch (Throwable $e2) {}
 $pdo->prepare('UPDATE users SET admin_points = ? WHERE id = ?')->execute([$newBal, $userId]);
 $col = 'admin_points';
 }
 try {
 $pdo->prepare(
 'INSERT INTO nm_admin_points_log (user_id, delta, balance_after, reason, admin_id, admin_name, created_at)
 VALUES (?,?,?,?,?,?,NOW())'
 )->execute([
 $userId,
 $delta,
 $newBal,
 $reason !== '' ? mb_substr($reason, 0, 255) : null,
 $adminId > 0 ? $adminId : null,
 $adminName !== '' ? mb_substr($adminName, 0, 64) : null,
 ]);
 } catch (Throwable $e) {
 // log table optional - do not fail the award
 error_log('nm_admin_points_add log: ' . $e->getMessage());
 }
 return ['ok' => true, 'balance' => $newBal, 'delta' => $delta];
 } catch (Throwable $e) {
 error_log('nm_admin_points_add: ' . $e->getMessage());
 return ['ok' => false, 'error' => $e->getMessage()];
 }
 }
}
if (!function_exists('nm_staff_change_log_ensure')) {
 function nm_staff_change_log_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS nm_staff_change_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 change_type VARCHAR(32) NOT NULL DEFAULT 'role',
 title VARCHAR(255) NOT NULL DEFAULT '',
 details TEXT NULL,
 from_value VARCHAR(128) NULL,
 to_value VARCHAR(128) NULL,
 admin_id INT UNSIGNED NULL,
 admin_name VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_user (user_id),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 }
}
if (!function_exists('nm_staff_change_log_add')) {
 function nm_staff_change_log_add(PDO $pdo, int $userId, string $type, string $title, string $details = '', ?string $from = null, ?string $to = null, int $adminId = 0, string $adminName = ''): void {
 if ($userId <= 0) return;
 nm_staff_change_log_ensure($pdo);
 try {
 $pdo->prepare(
 'INSERT INTO nm_staff_change_log (user_id, change_type, title, details, from_value, to_value, admin_id, admin_name, created_at)
 VALUES (?,?,?,?,?,?,?,?,NOW())'
 )->execute([
 $userId,
 mb_substr($type, 0, 32),
 mb_substr($title, 0, 255),
 $details !== '' ? $details : null,
 $from,
 $to,
 $adminId > 0 ? $adminId : null,
 $adminName !== '' ? mb_substr($adminName, 0, 64) : null,
 ]);
 } catch (Throwable $e) {
 error_log('nm_staff_change_log_add: ' . $e->getMessage());
 }
 }
}
if (!function_exists('nm_clearance_tasks_ensure')) {
 function nm_clearance_tasks_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) return;
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS nm_clearance_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 target_user_id INT UNSIGNED NOT NULL,
 task_type VARCHAR(32) NOT NULL DEFAULT 'warn',
 title VARCHAR(200) NOT NULL,
 description TEXT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 report_text TEXT NULL,
 report_screenshot VARCHAR(500) NULL,
 created_by INT UNSIGNED NULL,
 created_by_name VARCHAR(64) NULL,
 reviewed_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 submitted_at DATETIME NULL,
 completed_at DATETIME NULL,
 INDEX idx_target (target_user_id),
 INDEX idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {
 error_log('nm_clearance_tasks_ensure: ' . $e->getMessage());
 }
 }
}


if (!function_exists('nm_staff_profile_meta_ensure')) {
 function nm_staff_profile_meta_ensure(PDO $pdo): void {
 static $done = false;
 if ($done) {
 return;
 }
 $done = true;
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS staff_profile_meta (
 user_id INT UNSIGNED NOT NULL PRIMARY KEY,
 position_title VARCHAR(255) NULL,
 assign_reason VARCHAR(255) NULL,
 birthday DATE NULL,
 server_name VARCHAR(64) NULL,
 telegram VARCHAR(64) NULL,
 notes TEXT NULL,
 badges VARCHAR(512) NULL,
 flame_count INT UNSIGNED NOT NULL DEFAULT 0,
 flame_last_date DATE NULL,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_ensure create: ' . $e->getMessage());
 }
 foreach ([
 'position_title VARCHAR(255) NULL',
 'assign_reason VARCHAR(255) NULL',
 'birthday DATE NULL',
 'server_name VARCHAR(64) NULL',
 'telegram VARCHAR(64) NULL',
 'notes TEXT NULL',
 'badges VARCHAR(512) NULL',
 'flame_count INT UNSIGNED NOT NULL DEFAULT 0',
 'flame_last_date DATE NULL',
 'updated_by INT UNSIGNED NULL',
 'updated_at DATETIME NULL',
 ] as $colDef) {
 try {
 $pdo->exec("ALTER TABLE staff_profile_meta ADD COLUMN {$colDef}");
 } catch (Throwable $e) {
 // column already exists - ignore
 }
 }
 // ensure PK / UNIQUE on user_id for ON DUPLICATE KEY UPDATE
 try {
 $hasPk = false;
 $st = $pdo->query("SHOW KEYS FROM staff_profile_meta WHERE Key_name = 'PRIMARY'");
 if ($st && $st->fetch()) {
 $hasPk = true;
 }
 if (!$hasPk) {
 try {
 $pdo->exec('ALTER TABLE staff_profile_meta ADD PRIMARY KEY (user_id)');
 } catch (Throwable $e) {
 try {
 $pdo->exec('ALTER TABLE staff_profile_meta ADD UNIQUE KEY uq_staff_profile_user (user_id)');
 } catch (Throwable $e2) {
 }
 }
 }
 } catch (Throwable $e) {
 }
 // сбросить кэш колонок после CREATE/ALTER
 if (function_exists('nm_staff_profile_meta_columns')) {
 try {
 nm_staff_profile_meta_columns($pdo, true);
 } catch (Throwable $e) {
 }
 }
 }
}
if (!function_exists('nm_staff_profile_meta_columns')) {
 /**
 * @param bool $forceRefresh сбросить static-кэш (после CREATE/ALTER)
 */
 function nm_staff_profile_meta_columns(PDO $pdo, bool $forceRefresh = false): array {
 static $cache = null;
 if ($forceRefresh) {
 $cache = null;
 }
 if (is_array($cache) && $cache !== []) {
 return $cache;
 }
 $found = [];
 try {
 $st = $pdo->query('SHOW COLUMNS FROM staff_profile_meta');
 if ($st) {
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
 $f = strtolower((string)($row['Field'] ?? ''));
 if ($f !== '') {
 $found[$f] = true;
 }
 }
 }
 } catch (Throwable $e) {
 // таблица ещё не создана - не кэшируем пустоту навсегда
 return [];
 }
 // Кэшируем только непустой результат
 if ($found !== []) {
 $cache = $found;
 }
 return $found;
 }
}
if (!function_exists('nm_staff_profile_meta_get')) {
 function nm_staff_profile_meta_get(PDO $pdo, int $userId): array {
 if ($userId <= 0) return [];
 try {
 nm_staff_profile_meta_ensure($pdo);
 } catch (Throwable $e) {}
 try {
 $st = $pdo->prepare('SELECT * FROM staff_profile_meta WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 $row = $st->fetch(PDO::FETCH_ASSOC);
 return is_array($row) ? $row : [];
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_get: ' . $e->getMessage());
 return [];
 }
 }
}

/**
 * Каталог staff-бейджей NULLMARKET (Discord-style).
 * key => [label, category, color, bg, hint, svg]
 * category: admin | award | dept | special
 *
 * СПИСОК (22):
 * Административные:
 * admin_week, admin_month, event_sponsor, red_guard, command_core
 * Награды:
 * gold_star, silver_laurel, iron_will, season_hero, top_contributor, legend_nm
 * Отделы:
 * eng_core, finance_ops, security_net, support_pulse, mod_elite, hr_talent
 * Особые:
 * community_soul, verified_staff, pioneer_wave, mentor_path, early_staff
 */
if (!function_exists('nm_staff_badge_catalog')) {
 function nm_staff_badge_catalog(): array {
 return [
 // - Административные - 'admin_week' => [
 'label' => 'Администратор Недели',
 'category' => 'admin',
 'color' => '#fbbf24',
 'bg' => 'rgba(251,191,36,.22)',
 'hint' => 'Признан лучшим администратором недели по качеству работы и активности',
 'svg' => 'admin_week',
 ],
 'admin_month' => [
 'label' => 'Администратор Месяца',
 'category' => 'admin',
 'color' => '#f59e0b',
 'bg' => 'rgba(245,158,11,.24)',
 'hint' => 'Высшая ежемесячная награда администрации NULLMARKET',
 'svg' => 'admin_month',
 ],
 'event_sponsor' => [
 'label' => 'Спонсор Мероприятий',
 'category' => 'admin',
 'color' => '#c4b5fd',
 'bg' => 'rgba(196,181,253,.22)',
 'hint' => 'Спонсирует и проводит официальные ивенты платформы',
 'svg' => 'event_sponsor',
 ],
 'red_guard' => [
 'label' => 'Красный Страж',
 'category' => 'admin',
 'color' => '#f87171',
 'bg' => 'rgba(248,113,113,.22)',
 'hint' => 'Представитель Красной Администрации - максимальный уровень доверия',
 'svg' => 'red_guard',
 ],
 'command_core' => [
 'label' => 'Ядро Командования',
 'category' => 'admin',
 'color' => '#fb7185',
 'bg' => 'rgba(251,113,133,.20)',
 'hint' => 'Входит в управляющее ядро проекта',
 'svg' => 'command_core',
 ],

 // - Награды - 'gold_star' => [
 'label' => 'Золотая Звезда',
 'category' => 'award',
 'color' => '#fde047',
 'bg' => 'rgba(253,224,71,.22)',
 'hint' => 'Особое отличие за выдающийся вклад в команду',
 'svg' => 'gold_star',
 ],
 'silver_laurel' => [
 'label' => 'Серебряный Лавр',
 'category' => 'award',
 'color' => '#e2e8f0',
 'bg' => 'rgba(226,232,240,.18)',
 'hint' => 'Награда за стабильные заслуги и надёжность',
 'svg' => 'silver_laurel',
 ],
 'iron_will' => [
 'label' => 'Железная Воля',
 'category' => 'award',
 'color' => '#94a3b8',
 'bg' => 'rgba(148,163,184,.20)',
 'hint' => 'За устойчивость и работу в сложных ситуациях',
 'svg' => 'iron_will',
 ],
 'season_hero' => [
 'label' => 'Герой Сезона',
 'category' => 'award',
 'color' => '#f472b6',
 'bg' => 'rgba(244,114,182,.20)',
 'hint' => 'Главный герой текущего сезона по вкладу в проект',
 'svg' => 'season_hero',
 ],
 'top_contributor' => [
 'label' => 'Топ Вклад',
 'category' => 'award',
 'color' => '#a3e635',
 'bg' => 'rgba(163,230,53,.18)',
 'hint' => 'Один из лидеров по вкладу в развитие NULLMARKET',
 'svg' => 'top_contributor',
 ],
 'legend_nm' => [
 'label' => 'Легенда NULLMARKET',
 'category' => 'award',
 'color' => '#fb923c',
 'bg' => 'rgba(251,146,60,.22)',
 'hint' => 'Легендарный статус в истории команды',
 'svg' => 'legend_nm',
 ],

 // - Отделы - 'eng_core' => [
 'label' => 'Инженер Ядра',
 'category' => 'dept',
 'color' => '#38bdf8',
 'bg' => 'rgba(56,189,248,.20)',
 'hint' => 'Разработка, инфраструктура и техническое ядро платформы',
 'svg' => 'eng_core',
 ],
 'finance_ops' => [
 'label' => 'Финансовый Оператор',
 'category' => 'dept',
 'color' => '#4ade80',
 'bg' => 'rgba(74,222,128,.20)',
 'hint' => 'Финансы, экономика и денежные операции',
 'svg' => 'finance_ops',
 ],
 'security_net' => [
 'label' => 'Сеть Безопасности',
 'category' => 'dept',
 'color' => '#60a5fa',
 'bg' => 'rgba(96,165,250,.20)',
 'hint' => 'Антифрод, безопасность аккаунтов и защита платформы',
 'svg' => 'security_net',
 ],
 'support_pulse' => [
 'label' => 'Пульс Поддержки',
 'category' => 'dept',
 'color' => '#22d3ee',
 'bg' => 'rgba(34,211,238,.20)',
 'hint' => 'Служба поддержки - быстрые и точные ответы пользователям',
 'svg' => 'support_pulse',
 ],
 'mod_elite' => [
 'label' => 'Элита Модерации',
 'category' => 'dept',
 'color' => '#818cf8',
 'bg' => 'rgba(129,140,248,.20)',
 'hint' => 'Элитный состав модерации контента и пользователей',
 'svg' => 'mod_elite',
 ],
 'hr_talent' => [
 'label' => 'Кадровый Талант',
 'category' => 'dept',
 'color' => '#f9a8d4',
 'bg' => 'rgba(249,168,212,.20)',
 'hint' => 'Набор, онбординг и развитие сотрудников',
 'svg' => 'hr_talent',
 ],

 // - Особые - 'community_soul' => [
 'label' => 'Душа Комьюнити',
 'category' => 'special',
 'color' => '#e879f9',
 'bg' => 'rgba(232,121,249,.20)',
 'hint' => 'Держит атмосферу сообщества и связь с игроками',
 'svg' => 'community_soul',
 ],
 'verified_staff' => [
 'label' => 'Верифицирован',
 'category' => 'special',
 'color' => '#34d399',
 'bg' => 'rgba(52,211,153,.20)',
 'hint' => 'Проверенный и доверенный сотрудник состава',
 'svg' => 'verified_staff',
 ],
 'pioneer_wave' => [
 'label' => 'Первая Волна',
 'category' => 'special',
 'color' => '#2dd4bf',
 'bg' => 'rgba(45,212,191,.20)',
 'hint' => 'Участник первой волны команды NULLMARKET',
 'svg' => 'pioneer_wave',
 ],
 'mentor_path' => [
 'label' => 'Путь Наставника',
 'category' => 'special',
 'color' => '#93c5fd',
 'bg' => 'rgba(147,197,253,.20)',
 'hint' => 'Обучает и ведёт новых сотрудников',
 'svg' => 'mentor_path',
 ],
 'early_staff' => [
 'label' => 'Ранний Состав',
 'category' => 'special',
 'color' => '#a78bfa',
 'bg' => 'rgba(167,139,250,.20)',
 'hint' => 'Один из ранних сотрудников проекта',
 'svg' => 'early_staff',
 ],
 ];
 }
}
if (!function_exists('nm_staff_badge_aliases')) {
 /** Старые ключи → новые (чтобы уже выданные значки не пропали) */
 function nm_staff_badge_aliases(): array {
 return [
 'crown' => 'command_core',
 'star' => 'gold_star',
 'medal' => 'silver_laurel',
 'fire' => 'iron_will',
 'rocket' => 'top_contributor',
 'diamond' => 'season_hero',
 'legend' => 'legend_nm',
 'code' => 'eng_core',
 'ruble' => 'finance_ops',
 'shield' => 'security_net',
 'support' => 'support_pulse',
 'moderation' => 'mod_elite',
 'hr' => 'hr_talent',
 'heart' => 'community_soul',
 'check' => 'verified_staff',
 'pioneer' => 'pioneer_wave',
 'mentor' => 'mentor_path',
 'event_sponsor' => 'event_sponsor',
 'admin_week' => 'admin_week',
 'admin_month' => 'admin_month',
 ];
 }
}
if (!function_exists('nm_staff_badge_normalize_key')) {
 function nm_staff_badge_normalize_key(string $key): string {
 $key = mb_strtolower(trim($key), 'UTF-8');
 if ($key === '') return '';
 $cat = nm_staff_badge_catalog();
 if (isset($cat[$key])) return $key;
 $aliases = nm_staff_badge_aliases();
 if (isset($aliases[$key]) && isset($cat[$aliases[$key]])) {
 return $aliases[$key];
 }
 return $key;
 }
}
if (!function_exists('nm_staff_badge_categories')) {
 function nm_staff_badge_categories(): array {
 return [
 'admin' => 'Административные',
 'award' => 'Награды',
 'dept' => 'Отделы',
 'special' => 'Особые',
 ];
 }
}
if (!function_exists('nm_staff_badge_allowed_keys')) {
 function nm_staff_badge_allowed_keys(): array {
 return array_keys(nm_staff_badge_catalog());
 }
}
/** Inline SVG - уникальная иконка на каждый бейдж */
if (!function_exists('nm_staff_badge_svg')) {
 function nm_staff_badge_svg(string $key): string {
 $s = 'width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
 $f = 'width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"';
 return match ($key) {
 'admin_week' => '<svg '.$s.'><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 1.8"/><path d="M9 3.2h6"/></svg>',
 'admin_month' => '<svg '.$s.'><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4M16 3v4M3 11h18"/><path d="M12 14v5M9.5 16.5h5"/></svg>',
 'event_sponsor' => '<svg '.$s.'><path d="M12 2.5l2.6 6.5H22l-5.4 4.2 2 6.6L12 16.2 5.4 19.8l2-6.6L2 9h7.4z"/></svg>',
 'red_guard' => '<svg '.$s.'><path d="M12 3l8 3.2v5.6c0 5.2-3.4 8.8-8 10.4-4.6-1.6-8-5.2-8-10.4V6.2L12 3z"/><path d="M12 8v5M12 16h.01"/></svg>',
 'command_core' => '<svg '.$s.'><circle cx="12" cy="12" r="3"/><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M18.4 5.6l-2.1 2.1M7.7 16.3l-2.1 2.1"/></svg>',
 'gold_star' => '<svg '.$f.'><path d="M12 2.2l2.95 6.95L22 10.4l-5 4.7 1.35 7.2L12 18.6 5.65 22.3 7 15.1l-5-4.7 7.05-1.25L12 2.2z"/></svg>',
 'silver_laurel' => '<svg '.$s.'><path d="M8 20c0-4 1.5-7 4-9"/><path d="M16 20c0-4-1.5-7-4-9"/><path d="M6 16c-1.5-2-2-4.5-1.5-7"/><path d="M18 16c1.5-2 2-4.5 1.5-7"/><path d="M12 11v9"/></svg>',
 'iron_will' => '<svg '.$s.'><path d="M7 7h10v4a5 5 0 0 1-10 0V7z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/><path d="M12 12v3"/></svg>',
 'season_hero' => '<svg '.$s.'><path d="M5 19h14l-1.2-7.5L14 13l-2-7-2 7-3.8-1.5L5 19z"/><path d="M9 19v2M15 19v2"/></svg>',
 'top_contributor' => '<svg '.$s.'><path d="M4 18h16"/><path d="M7 18V10M12 18V6M17 18v-5"/><path d="M12 6l2-2M12 6L10 4"/></svg>',
 'legend_nm' => '<svg '.$s.'><path d="M12 3l1.8 5.2H19l-4.2 3.2 1.5 5.3L12 13.8 7.7 16.7l1.5-5.3L5 8.2h5.2z"/><path d="M8 20h8"/></svg>',
 'eng_core' => '<svg '.$s.'><path d="M9 7l-5 5 5 5M15 7l5 5-5 5"/><path d="M13.2 5.5l-2.4 13"/></svg>',
 'finance_ops' => '<svg '.$s.'><path d="M8 5h6.5a3.5 3.5 0 0 1 0 7H8z"/><path d="M8 5v15"/><path d="M6 12h8.5M6 17h7"/></svg>',
 'security_net' => '<svg '.$s.'><path d="M12 3l8 3v6c0 5-3.4 8.6-8 10.2C7.4 20.6 4 17 4 12V6l8-3z"/><path d="M9 12l2.2 2.2L15.5 10"/></svg>',
 'support_pulse' => '<svg '.$s.'><path d="M4 14v-1.5a8 8 0 0 1 16 0V14"/><path d="M4 14a2 2 0 0 0 2 2h1v-5H6a2 2 0 0 0-2 2z"/><path d="M20 14a2 2 0 0 1-2 2h-1v-5h1a2 2 0 0 1 2 2z"/><path d="M9 19h6"/></svg>',
 'mod_elite' => '<svg '.$s.'><path d="M4 7h16M4 12h16M4 17h10"/><path d="M16 15l2 2 3-3"/></svg>',
 'hr_talent' => '<svg '.$s.'><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19a4.5 4.5 0 0 1 4.5-4h2a4.5 4.5 0 0 1 4.5 4"/><path d="M18 8v6M15.5 11H20.5"/></svg>',
 'community_soul' => '<svg '.$f.'><path d="M12 20.6S5.2 16.2 2.8 12.2C1.2 9.5 3 5.8 6.8 5.8c1.9 0 3.3 1.1 4.2 2.3.9-1.2 2.3-2.3 4.2-2.3 3.8 0 5.6 3.7 4 6.4-2.4 4-9.2 8.4-9.2 8.4z"/></svg>',
 'verified_staff' => '<svg '.$s.'><path d="M12 3l2.1 2.1 3-.5.9 2.9 2.6 1.6-1.5 2.7.6 3-2.9.7L15 18.5 12 17l-3 1.5-1.8-2.5-2.9-.7.6-3L3.4 9.1l2.6-1.6.9-2.9 3 .5z"/><path d="M9 12l2 2 4-4"/></svg>',
 'pioneer_wave' => '<svg '.$s.'><path d="M3 15c2.5-2 5-3 9-3s6.5 1 9 3"/><path d="M3 19c2.5-2 5-3 9-3s6.5 1 9 3"/><path d="M12 4v7M9 7l3 3 3-3"/></svg>',
 'mentor_path' => '<svg '.$s.'><circle cx="9" cy="8" r="3"/><path d="M3.5 19a4.5 4.5 0 0 1 4.5-4h2"/><path d="M15 12l2.2 2.2L21 10.5"/></svg>',
 'early_staff' => '<svg '.$s.'><path d="M12 3v6"/><path d="M8.5 6.5L12 9l3.5-2.5"/><circle cx="12" cy="14.5" r="3.5"/><path d="M7 21l1.5-3M17 21l-1.5-3"/></svg>',
 default => '<svg '.$s.'><circle cx="12" cy="12" r="8"/></svg>',
 };
 }
}
/** HTML одного бейджа (иконка + tooltip) */
if (!function_exists('nm_staff_badge_render')) {
 function nm_staff_badge_render(string $key, array $meta, string $variant = 'icon'): string {
 $label = (string)($meta['label'] ?? $key);
 $hint = (string)($meta['hint'] ?? $label);
 $color = (string)($meta['color'] ?? '#9ec5ff');
 $bg = (string)($meta['bg'] ?? 'rgba(0,119,255,.14)');
 $svgKey = (string)($meta['svg'] ?? $key);
 $svg = function_exists('nm_staff_badge_svg') ? nm_staff_badge_svg($svgKey) : '';
 $safeLabel = htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $safeHint = htmlspecialchars($hint, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $safeColor = htmlspecialchars($color, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $safeBg = htmlspecialchars($bg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

 if ($variant === 'pill') {
 return '<span class="_spBadgePill_8i957" style="color:'.$safeColor.';background:'.$safeBg.';border-color:color-mix(in srgb,'.$safeColor.' 40%,transparent)" title="'.$safeHint.'">'
 . '<span class="_spBadgeIcon_8i957" aria-hidden="true">'.$svg.'</span>'
 . '<span>'.$safeLabel.'</span></span>';
 }

 return '<span class="_spBadge_8i957" style="color:'.$safeColor.';background:'.$safeBg.';border-color:color-mix(in srgb,'.$safeColor.' 45%,transparent)" data-tip="'.$safeLabel.'" data-tip-desc="'.$safeHint.'" tabindex="0" role="img" aria-label="'.$safeLabel.'">'
 . '<span class="_spBadgeIcon_8i957" aria-hidden="true">'.$svg.'</span>'
 . '<span class="_spBadgeTip_8i957" role="tooltip"><strong>'.$safeLabel.'</strong><em>'.$safeHint.'</em></span>'
 . '</span>';
 }
}


/**
 * Система «огоньков» (серия ежедневных заходов).
 * 1-2 белый, 3-10 жёлтый, 11-30 светло-оранжевый … 365 ярко-алый, 1000+ фиолетовая ∞.
 */
if (!function_exists('nm_staff_flame_style')) {
 function nm_staff_flame_style(int $count): array {
 $c = max(0, $count);
 if ($c <= 0) {
 return ['color' => 'rgba(255,255,255,.35)', 'bg' => 'rgba(255,255,255,.06)', 'tier' => 0, 'infinity' => false, 'milestone' => 0];
 }
 // 1000+ - фиолетовая бесконечность
 if ($c >= 1000) {
 return ['color' => '#c084fc', 'bg' => 'rgba(168,85,247,.28)', 'tier' => 100, 'infinity' => true, 'milestone' => 1000];
 }
 // Каждые 100 дней - СВОЙ уникальный цвет (не оранжевая шкала)
 $ms = (int)(floor($c / 100) * 100);
 if ($ms >= 100) {
 $palette = [
 100 => ['#fde047', 'rgba(253,224,71,.28)'], // жёлтый
 200 => ['#4ade80', 'rgba(74,222,128,.26)'], // зелёный
 300 => ['#22d3ee', 'rgba(34,211,238,.26)'], // голубой
 400 => ['#3b82f6', 'rgba(59,130,246,.28)'], // синий
 500 => ['#8b5cf6', 'rgba(139,92,246,.28)'], // фиолетовый
 600 => ['#ec4899', 'rgba(236,72,153,.28)'], // розовый
 700 => ['#ef4444', 'rgba(239,68,68,.28)'], // красный
 800 => ['#ff1a1a', 'rgba(255,26,26,.32)'], // ярко-алый
 900 => ['#f0abfc', 'rgba(240,171,252,.28)'], // светло-пурпурный
 ];
 $p = $palette[$ms] ?? ['#ff1a1a', 'rgba(255,26,26,.28)'];
 return ['color' => $p[0], 'bg' => $p[1], 'tier' => (int)($ms / 100) + 10, 'infinity' => false, 'milestone' => $ms];
 }
 // 1-99 - базовая шкала до первого milestone
 if ($c >= 61) {
 return ['color' => '#f97316', 'bg' => 'rgba(249,115,22,.20)', 'tier' => 5, 'infinity' => false, 'milestone' => 0];
 }
 if ($c >= 31) {
 return ['color' => '#fb923c', 'bg' => 'rgba(251,146,60,.18)', 'tier' => 4, 'infinity' => false, 'milestone' => 0];
 }
 if ($c >= 11) {
 return ['color' => '#fbbf24', 'bg' => 'rgba(251,191,36,.18)', 'tier' => 3, 'infinity' => false, 'milestone' => 0];
 }
 if ($c >= 3) {
 return ['color' => '#facc15', 'bg' => 'rgba(250,204,21,.18)', 'tier' => 2, 'infinity' => false, 'milestone' => 0];
 }
 return ['color' => '#ffffff', 'bg' => 'rgba(255,255,255,.14)', 'tier' => 1, 'infinity' => false, 'milestone' => 0];
 }
}
if (!function_exists('nm_staff_flame_svg')) {
 /** $milestone: 0 обычный огонь, 100..900 особый, 1000 бесконечность */
 function nm_staff_flame_svg(int $milestone = 0): string {
 $s = 'width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
 $f = 'width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"';
 if ($milestone >= 1000) {
 return '<svg '.$s.'><path d="M6 12c0-2.5 1.8-4.5 4-4.5 3.5 0 5 4.5 8 4.5 2.2 0 4-2 4-4.5S20.2 3 18 3c-3 0-4.5 4.5-8 4.5C7.8 7.5 6 5.5 6 3"/><path d="M6 12c0 2.5 1.8 4.5 4 4.5 3.5 0 5-4.5 8-4.5 2.2 0 4 2 4 4.5S20.2 21 18 21c-3 0-4.5-4.5-8-4.5C7.8 16.5 6 18.5 6 21"/></svg>';
 }
 // Уникальные силуэты на каждые 100 дней
 return match (true) {
 $milestone >= 900 => '<svg '.$f.'><path d="M12 2l1.2 3.8L17 7l-3.2 2.2L14.8 13 12 10.8 9.2 13l1-3.8L7 7l3.8-1.2L12 2z"/><path d="M12 11c3.5 1.5 5.5 4.5 5.5 7.5 0 2.5-2.2 4.5-5.5 4.5S6.5 21 6.5 18.5c0-3 2-6 5.5-7.5z"/></svg>',
 $milestone >= 800 => '<svg '.$f.'><path d="M12 22c4.2-2 7-5.8 7-10.5 0-4-2.4-7-4.8-9.2C13 5.5 12 8 12 8s-1-2.5-2.2-5.7C7.4 4.5 5 7.5 5 11.5 5 16.2 7.8 20 12 22z"/><circle cx="12" cy="14" r="2.2" fill="#0b0f17"/></svg>',
 $milestone >= 700 => '<svg '.$f.'><path d="M12 2.5l2 5.5h5.5l-4.4 3.4 1.6 5.6L12 13.8 7.3 17l1.6-5.6L4.5 8h5.5z"/></svg>',
 $milestone >= 600 => '<svg '.$s.'><path d="M12 3l8 3.2v5.6c0 5.2-3.4 8.8-8 10.4-4.6-1.6-8-5.2-8-10.4V6.2L12 3z" fill="currentColor" stroke="none"/><path d="M12 8v5M12 16h.01" stroke="#0b0f17"/></svg>',
 $milestone >= 500 => '<svg '.$f.'><path d="M12 22c3.8-2 6.2-5.5 6.2-9.8 0-3.5-2-6.2-4-8.2-1 2.8-2.4 3.8-2.4 3.8S10.6 5.5 10 2.8C7.6 5.2 5.8 8.2 5.8 12.2 5.8 16.5 8.2 20 12 22z"/><path d="M9.5 13.5c.8 2 2.2 3.2 4 3.5" fill="none" stroke="#0b0f17" stroke-width="1.6"/></svg>',
 $milestone >= 400 => '<svg '.$s.'><path d="M5 19h14l-1.2-7.5L14 13l-2-7-2 7-3.8-1.5L5 19z" fill="currentColor" stroke="none"/><path d="M9 19v2M15 19v2"/></svg>',
 $milestone >= 300 => '<svg '.$f.'><path d="M12 2l2.6 6.5H22l-5.4 4.2 2 6.6L12 16.2 5.4 19.3l2-6.6L2 8.5h7.4z"/></svg>',
 $milestone >= 200 => '<svg '.$s.'><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.2 1.8"/><path d="M8.5 4h7"/></svg>',
 $milestone >= 100 => '<svg '.$f.'><path d="M12 3l1.5 4.8h5l-4 3.2 1.4 5L12 13.2 8.1 16l1.4-5-4-3.2h5z"/><path d="M12 14v7" stroke="currentColor" fill="none"/></svg>',
 default => '<svg '.$f.'><path d="M12 22c4-2.2 6.5-6 6.5-10.2 0-3.8-2.2-6.6-4.4-8.6-1.1 3.2-2.7 4.3-2.7 4.3S10.3 5.4 9.6 2.5C7 5.2 5.5 8.4 5.5 11.8 5.5 16 8 19.8 12 22z"/></svg>',
 };
 }
}
if (!function_exists('nm_staff_flame_render')) {
 function nm_staff_flame_render(int $count): string {
 $count = max(0, $count);
 if ($count <= 0) {
 return '';
 }
 $st = nm_staff_flame_style($count);
 $color = htmlspecialchars((string)$st['color'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $bg = htmlspecialchars((string)$st['bg'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $ms = (int)($st['milestone'] ?? 0);
 if (!empty($st['infinity'])) {
 $ms = 1000;
 }
 $svg = nm_staff_flame_svg($ms);
 $days = $count;
 $dayWord = ($days === 1 ? 'день' : ($days < 5 ? 'дня' : 'дней'));
 if ($ms >= 1000) {
 $title = 'Серия: '.$days.' дн. · бесконечный огонёк';
 $sub = 'Легендарная серия 1000+ дней без пропуска';
 } elseif ($ms >= 100) {
 $title = 'Серия: '.$days.' '.$dayWord.' · значок '.$ms;
 $sub = 'Особый значок за каждые 100 дней серии';
 } else {
 $title = 'Серия: '.$days.' '.$dayWord.' подряд';
 $sub = 'Заходите каждый день - серия растёт. Пропуск дня обнуляет.';
 }
 $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $safeSub = htmlspecialchars($sub, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 $num = htmlspecialchars((string)$days, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
 return '<span class="_spFlame_8i957" style="color:'.$color.';background:'.$bg.';border-color:color-mix(in srgb,'.$color.' 45%,transparent)" data-tip="'.$safeTitle.'" data-tip-sub="'.$safeSub.'" tabindex="0" role="img" aria-label="'.$safeTitle.'">'
 . '<span class="_spFlameIcon_8i957" aria-hidden="true">'.$svg.'</span>'
 . '<span class="_spFlameNum_8i957">'.$num.'</span>'
 . '</span>';
 }
}
if (!function_exists('nm_staff_flame_get')) {
 function nm_staff_flame_get(PDO $pdo, int $userId): array {
 if ($userId <= 0) {
 return ['count' => 0, 'last' => null];
 }
 try {
 if (function_exists('nm_staff_profile_meta_ensure')) {
 nm_staff_profile_meta_ensure($pdo);
 }
 // берём максимальный flame_count (защита от дублей строк)
 $st = $pdo->prepare(
 'SELECT flame_count, flame_last_date
 FROM staff_profile_meta
 WHERE user_id = ?
 ORDER BY flame_count DESC, updated_at DESC
 LIMIT 1'
 );
 $st->execute([$userId]);
 $row = $st->fetch(PDO::FETCH_ASSOC);
 if (!$row) {
 return ['count' => 0, 'last' => null];
 }
 return [
 'count' => max(0, (int)($row['flame_count'] ?? 0)),
 'last' => !empty($row['flame_last_date']) ? (string)$row['flame_last_date'] : null,
 ];
 } catch (Throwable $e) {
 // fallback без ORDER BY updated_at
 try {
 $st = $pdo->prepare('SELECT MAX(flame_count) AS c FROM staff_profile_meta WHERE user_id = ?');
 $st->execute([$userId]);
 $c = (int)$st->fetchColumn();
 return ['count' => max(0, $c), 'last' => null];
 } catch (Throwable $e2) {
 error_log('nm_staff_flame_get: '.$e->getMessage());
 return ['count' => 0, 'last' => null];
 }
 }
 }
}
if (!function_exists('nm_staff_flame_set')) {
 function nm_staff_flame_set(PDO $pdo, int $userId, int $count, ?string $lastDate = null, int $adminId = 0): bool {
 if ($userId <= 0) {
 return false;
 }
 $count = max(0, min(999999, (int)$count));
 if ($count <= 0) {
 $lastDate = null;
 } elseif ($lastDate === null || $lastDate === '') {
 $lastDate = date('Y-m-d');
 }
 $adminId = $adminId > 0 ? $adminId : null;
 try {
 if (function_exists('nm_staff_profile_meta_ensure')) {
 nm_staff_profile_meta_ensure($pdo);
 }
 // Явно гарантируем колонки (на случай старой схемы)
 foreach ([
 'flame_count INT UNSIGNED NOT NULL DEFAULT 0',
 'flame_last_date DATE NULL',
 ] as $colDef) {
 try { $pdo->exec('ALTER TABLE staff_profile_meta ADD COLUMN '.$colDef); } catch (Throwable $e) {}
 }
 // 1) UPDATE существующей строки
 $st = $pdo->prepare(
 'UPDATE staff_profile_meta
 SET flame_count = ?, flame_last_date = ?, updated_by = ?, updated_at = NOW()
 WHERE user_id = ?'
 );
 $st->execute([$count, $lastDate, $adminId, $userId]);
 if ($st->rowCount() > 0) {
 return true;
 }
 // 2) Строки нет - INSERT
 try {
 $pdo->prepare(
 'INSERT INTO staff_profile_meta (user_id, flame_count, flame_last_date, updated_by, updated_at)
 VALUES (?,?,?,?,NOW())'
 )->execute([$userId, $count, $lastDate, $adminId]);
 return true;
 } catch (Throwable $eIns) {
 // возможна гонка / дубликат - ещё раз UPDATE
 $st2 = $pdo->prepare(
 'UPDATE staff_profile_meta
 SET flame_count = ?, flame_last_date = ?, updated_by = ?, updated_at = NOW()
 WHERE user_id = ?'
 );
 $st2->execute([$count, $lastDate, $adminId, $userId]);
 return $st2->rowCount() >= 0;
 }
 } catch (Throwable $e) {
 error_log('nm_staff_flame_set: '.$e->getMessage());
 return false;
 }
 }
}
if (!function_exists('nm_staff_flame_touch')) {
 /**
 * +1 огонёк при ежедневном заходе. Пропуск дня → серия с 1.
 * Можно вызывать с главной сайта и из админки.
 */
 function nm_staff_flame_touch(PDO $pdo, int $userId): int {
 if ($userId <= 0) return 0;
 $today = date('Y-m-d');
 $cur = nm_staff_flame_get($pdo, $userId);
 $count = max(0, (int)$cur['count']);
 $last = $cur['last'];
 if ($last === $today) {
 return $count; // уже засчитан сегодня
 }
 $yesterday = date('Y-m-d', strtotime('-1 day'));
 if ($last === $yesterday) {
 $count = max(1, $count) + 1;
 } elseif ($last === null || $last === '') {
 // админ мог выдать серию без даты - не сбрасываем, только ставим сегодня
 $count = $count > 0 ? $count : 1;
 } else {
 // пропущен день - новая серия
 $count = 1;
 }
 nm_staff_flame_set($pdo, $userId, $count, $today, 0);
 return $count;
 }
}

// Ежедневный +1 огонёк при заходе в админ-панель
if (isset($pdo) && $pdo instanceof PDO && !empty($viewerId) && (int)$viewerId > 0) {
 try {
 nm_staff_flame_touch($pdo, (int)$viewerId);
 } catch (Throwable $e) {
 error_log('nm_staff_flame_touch admin: ' . $e->getMessage());
 }
}

if (!function_exists('nm_staff_profile_meta_save')) {
 function nm_staff_profile_meta_save(PDO $pdo, int $userId, array $data, int $adminId): bool {
 if ($userId <= 0) {
 return false;
 }

 try {
 nm_staff_profile_meta_ensure($pdo);
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_save ensure: ' . $e->getMessage());
 }
 // после ensure - принудительно перечитать колонки
 $cols = nm_staff_profile_meta_columns($pdo, true);

 $pos = trim((string)($data['position_title'] ?? ''));
 $reason = trim((string)($data['assign_reason'] ?? ''));
 $bday = trim((string)($data['birthday'] ?? ''));
 $dept = trim((string)($data['server_name'] ?? $data['department'] ?? ''));
 $tg = trim((string)($data['telegram'] ?? ''));
 $notes = trim((string)($data['notes'] ?? ''));

 $badgesStr = null;
 $badgesProvided = !empty($data['badges_set']) || array_key_exists('badges', $data);
 // Не затираем badges, если поле не пришло с формы (модалка без значков)
 if ($badgesProvided && !empty($data['badges_set'])) {
 $allowedBadges = function_exists('nm_staff_badge_allowed_keys')
 ? nm_staff_badge_allowed_keys()
 : array_keys(function_exists('nm_staff_badge_catalog') ? nm_staff_badge_catalog() : []);
 $badgesRaw = $data['badges'] ?? '';
 $badgesArr = [];
 $normalize = static function ($x) use ($allowedBadges): string {
 $x = (string)$x;
 if (function_exists('nm_staff_badge_normalize_key')) {
 $x = nm_staff_badge_normalize_key($x);
 } else {
 $x = mb_strtolower(trim($x), 'UTF-8');
 }
 return ($x !== '' && in_array($x, $allowedBadges, true)) ? $x : '';
 };
 if (is_array($badgesRaw)) {
 foreach ($badgesRaw as $x) {
 $n = $normalize($x);
 if ($n !== '') {
 $badgesArr[] = $n;
 }
 }
 } elseif (is_string($badgesRaw) && $badgesRaw !== '') {
 foreach (preg_split('/[\s,;]+/', $badgesRaw) ?: [] as $x) {
 $n = $normalize($x);
 if ($n !== '') {
 $badgesArr[] = $n;
 }
 }
 }
 $badgesArr = array_values(array_unique($badgesArr));
 $badgesStr = $badgesArr ? implode(',', $badgesArr) : null;
 } else {
 $badgesProvided = false;
 }

 if ($bday !== '') {
 if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bday)) {
 $ts = strtotime($bday);
 $bday = $ts ? date('Y-m-d', $ts) : '';
 }
 if ($bday !== '' && ($bday < '1900-01-01' || $bday > '2100-12-31')) {
 $bday = '';
 }
 }
 if ($tg !== '' && isset($tg[0]) && $tg[0] === '@') {
 $tg = substr($tg, 1);
 }

 $vals = [
 'position_title' => $pos !== '' ? mb_substr($pos, 0, 255, 'UTF-8') : null,
 'assign_reason' => $reason !== '' ? mb_substr($reason, 0, 255, 'UTF-8') : null,
 'birthday' => $bday !== '' ? $bday : null,
 'server_name' => $dept !== '' ? mb_substr($dept, 0, 64, 'UTF-8') : null,
 'telegram' => $tg !== '' ? mb_substr($tg, 0, 64, 'UTF-8') : null,
 'notes' => $notes !== '' ? $notes : null,
 'updated_by' => $adminId > 0 ? $adminId : null,
 ];
 if (!empty($badgesProvided)) {
 $vals['badges'] = $badgesStr;
 }
 // Ручная выдача огонька (LVL 9+)
 if (!empty($data['flame_set'])) {
 $fc = max(0, min(999999, (int)($data['flame_count'] ?? 0)));
 $vals['flame_count'] = $fc;
 $vals['flame_last_date'] = $fc > 0 ? date('Y-m-d') : null;
 }

 // Если таблицы всё ещё нет - создать и перечитать
 if ($cols === [] || empty($cols['user_id'])) {
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS staff_profile_meta (
 user_id INT UNSIGNED NOT NULL PRIMARY KEY,
 position_title VARCHAR(255) NULL,
 assign_reason VARCHAR(255) NULL,
 birthday DATE NULL,
 server_name VARCHAR(64) NULL,
 telegram VARCHAR(64) NULL,
 notes TEXT NULL,
 badges VARCHAR(512) NULL,
 updated_by INT UNSIGNED NULL,
 updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_save recreate: ' . $e->getMessage());
 }
 $cols = nm_staff_profile_meta_columns($pdo, true);
 }

 // Попытка 1: динамический INSERT ... ON DUPLICATE KEY UPDATE по реальным колонкам
 if ($cols !== [] && !empty($cols['user_id'])) {
 $setCols = ['user_id'];
 $setVals = [$userId];
 foreach ($vals as $k => $v) {
 if (!empty($cols[$k])) {
 $setCols[] = $k;
 $setVals[] = $v;
 }
 }
 $hasUpdatedAt = !empty($cols['updated_at']);
 $colList = '`' . implode('`, `', $setCols) . '`' . ($hasUpdatedAt ? ', `updated_at`' : '');
 $placeholders = rtrim(str_repeat('?,', count($setVals)), ',') . ($hasUpdatedAt ? ', NOW()' : '');
 $updates = [];
 foreach ($setCols as $c) {
 if ($c === 'user_id') {
 continue;
 }
 $updates[] = "`{$c}` = VALUES(`{$c}`)";
 }
 if ($hasUpdatedAt) {
 $updates[] = '`updated_at` = NOW()';
 }
 if ($updates === []) {
 $updates[] = '`user_id` = VALUES(`user_id`)';
 }
 $sql = 'INSERT INTO staff_profile_meta (' . $colList . ') VALUES (' . $placeholders . ')
 ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
 try {
 $st = $pdo->prepare($sql);
 $st->execute($setVals);
 return true;
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_save sql: ' . $e->getMessage() . ' | ' . $sql);
 }
 }

 // Попытка 2: UPDATE, если строка есть
 try {
 $st = $pdo->prepare('SELECT user_id FROM staff_profile_meta WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 $exists = (bool)$st->fetchColumn();
 } catch (Throwable $e) {
 $exists = false;
 }

 $pairList = [];
 $pairVals = [];
 foreach ($vals as $k => $v) {
 if ($cols === [] || !empty($cols[$k])) {
 // если cols пуст - пробуем все известные поля по одному (ниже)
 if ($cols !== [] && empty($cols[$k])) {
 continue;
 }
 $pairList[] = "`{$k}` = ?";
 $pairVals[] = $v;
 }
 }
 if (!empty($cols['updated_at']) || $cols === []) {
 // updated_at через NOW() в SQL
 }

 if ($exists && $pairList !== []) {
 try {
 $sql = 'UPDATE staff_profile_meta SET ' . implode(', ', $pairList);
 if ($cols === [] || !empty($cols['updated_at'])) {
 $sql .= ', `updated_at` = NOW()';
 }
 $sql .= ' WHERE user_id = ?';
 $pairVals[] = $userId;
 $pdo->prepare($sql)->execute($pairVals);
 return true;
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_save update: ' . $e->getMessage());
 }
 }

 // Попытка 3: простой INSERT базовых полей
 try {
 $pdo->prepare(
 'INSERT INTO staff_profile_meta (user_id, position_title, assign_reason, birthday, server_name)
 VALUES (?,?,?,?,?)
 ON DUPLICATE KEY UPDATE
 position_title = VALUES(position_title),
 assign_reason = VALUES(assign_reason),
 birthday = VALUES(birthday),
 server_name = VALUES(server_name)'
 )->execute([
 $userId,
 $vals['position_title'],
 $vals['assign_reason'],
 $vals['birthday'],
 $vals['server_name'],
 ]);
 // доп. поля - отдельными UPDATE (если колонки есть)
 $extra = [];
 $extraVals = [];
 foreach (['telegram', 'notes', 'badges', 'updated_by'] as $ek) {
 if ($cols === [] || !empty($cols[$ek])) {
 $extra[] = "`{$ek}` = ?";
 $extraVals[] = $vals[$ek] ?? null;
 }
 }
 if ($extra !== []) {
 try {
 $extraVals[] = $userId;
 $pdo->prepare(
 'UPDATE staff_profile_meta SET ' . implode(', ', $extra) . ' WHERE user_id = ?'
 )->execute($extraVals);
 } catch (Throwable $e) {
 error_log('nm_staff_profile_meta_save extra: ' . $e->getMessage());
 }
 }
 return true;
 } catch (Throwable $e2) {
 error_log('nm_staff_profile_meta_save insert-fallback: ' . $e2->getMessage());
 }

 // Попытка 4: минимальный INSERT только user_id + position
 try {
 $pdo->prepare(
 'INSERT INTO staff_profile_meta (user_id, position_title) VALUES (?, ?)
 ON DUPLICATE KEY UPDATE position_title = VALUES(position_title)'
 )->execute([$userId, $vals['position_title']]);
 return true;
 } catch (Throwable $e3) {
 error_log('nm_staff_profile_meta_save last: ' . $e3->getMessage());
 }

 return false;
 }
}
if (!function_exists('nm_staff_access_label')) {
 function nm_staff_access_label(int $level, string $badge = ''): string {
 $badge = mb_strtolower(trim($badge), 'UTF-8');
 // Prefer hierarchy catalog profile/label (current roles only)
 if ($badge !== '' && function_exists('nm_hierarchy_catalog')) {
 $c = nm_hierarchy_catalog();
 if (isset($c[$badge])) {
 if (!empty($c[$badge]['profile'])) {
 return (string)$c[$badge]['profile'];
 }
 if (!empty($c[$badge]['label'])) {
 return (string)$c[$badge]['label'];
 }
 }
 // alias map if present
 if (function_exists('nm_role_canonical')) {
 $canon = nm_role_canonical($badge);
 if ($canon !== $badge && isset($c[$canon])) {
 if (!empty($c[$canon]['profile'])) return (string)$c[$canon]['profile'];
 if (!empty($c[$canon]['label'])) return (string)$c[$canon]['label'];
 }
 }
 }
 if (function_exists('nm_profile_role_label') && $badge !== '') {
 $pl = nm_profile_role_label($badge);
 if ($pl !== '' && $pl !== 'Пользователь') return $pl;
 }
 // Fallback by numeric level using CURRENT hierarchy groups
 if ($level >= 11) return 'Красная Администрация';
 if ($level === 10) return 'П. Администратор';
 if ($level >= 9) return 'Тех. Администрация';
 if ($level >= 7) return 'Руководство Компании';
 if ($level >= 6) return 'Куратор';
 if ($level >= 4) return 'Ст. Администратор';
 if ($level >= 3) return 'Администратор';
 if ($level >= 1) return 'Мл. Администратор';
 return $badge !== '' ? $badge : 'Пользователь';
 }
}


if (!function_exists('nm_staff_days_on_duty')) {
 function nm_staff_days_on_duty(PDO $pdo, int $userId, ?string $fallbackCreated = null): array {
 $since = nm_staff_since_date($pdo, $userId, $fallbackCreated);
 if (!$since) {
 return ['since' => null, 'days' => 0];
 }
 $days = max(0, (int)floor((time() - strtotime($since . ' 00:00:00')) / 86400));
 return ['since' => $since, 'days' => $days];
 }
}

if (!function_exists('nm_career_get')) {
 function nm_career_get(PDO $pdo, int $userId, ?string $createdAt = null): array {
 nm_career_ensure_tables($pdo);
 $row = null;
 try {
 $st = $pdo->prepare('SELECT * FROM staff_career WHERE user_id = ? LIMIT 1');
 $st->execute([$userId]);
 $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;
 } catch (Throwable $e) {}
 $points = (int)($row['points'] ?? 0);
 $since = null;
 if (!empty($row['staff_since']) && (string)$row['staff_since'] !== '0000-00-00') {
 $since = date('Y-m-d', strtotime((string)$row['staff_since']));
 }
 if (!$since) {
 $since = nm_staff_since_date($pdo, $userId, $createdAt);
 }
 // если нашли дату - зафиксируем в staff_career (не перезаписываем более раннюю)
 if ($since) {
 try {
 $pdo->prepare(
 'INSERT INTO staff_career (user_id, points, staff_since, updated_at) VALUES (?,0,?,NOW())
 ON DUPLICATE KEY UPDATE staff_since = COALESCE(staff_since, VALUES(staff_since)), updated_at = NOW()'
 )->execute([$userId, $since]);
 } catch (Throwable $e) {}
 }
 if (!$since) $since = date('Y-m-d');
 $days = max(0, (int)floor((time() - strtotime($since . ' 00:00:00')) / 86400));
 return [
 'points' => $points,
 'staff_since' => $since,
 'days' => $days,
 'notes' => (string)($row['notes'] ?? ''),
 ];
 }
}

if (!function_exists('nm_career_add_points')) {
 function nm_career_add_points(PDO $pdo, int $userId, int $delta, string $reason, int $adminId): void {
 if ($delta === 0) return;
 nm_career_ensure_tables($pdo);
 $pdo->prepare(
 'INSERT INTO staff_career (user_id, points, staff_since, updated_at, updated_by)
 VALUES (?, GREATEST(0, ?), CURDATE(), NOW(), ?)
 ON DUPLICATE KEY UPDATE points = GREATEST(0, points + ?), updated_at = NOW(), updated_by = ?'
 )->execute([$userId, max(0, $delta), $adminId, $delta, $adminId]);
 $pdo->prepare(
 'INSERT INTO career_point_log (user_id, delta, reason, admin_id) VALUES (?,?,?,?)'
 )->execute([$userId, $delta, $reason !== '' ? $reason : null, $adminId]);
 }
}

if (!function_exists('nm_career_can_approve_as_head')) {
 function nm_career_can_approve_as_head(string $viewerBadge, string $targetDept): bool {
 $viewerBadge = mb_strtolower($viewerBadge, 'UTF-8');
 if (in_array($viewerBadge, ['owner','spec_admin','deputy_spec_admin','gen_dir','board_chair','acting_gen_dir','deputy_board_chair','board_of_directors','tech_admin'], true)) return true;
 if (!str_starts_with($viewerBadge, 'head_')) return false;
 $dept = function_exists('nm_role_department') ? nm_role_department($viewerBadge) : null;
 return $dept === $targetDept;
 }
}

if (!function_exists('nm_career_can_approve_as_director')) {
 
 function nm_career_can_approve_as_director(string $viewerBadge): bool {
 $viewerBadge = mb_strtolower($viewerBadge, 'UTF-8');
 if (in_array($viewerBadge, ['owner','spec_admin','deputy_spec_admin','gen_dir','board_chair','acting_gen_dir','deputy_board_chair','board_of_directors','tech_admin'], true)) return true;
 
 if (str_starts_with($viewerBadge, 'dir_')) return true;
 return false;
 }
}

$flash = ''; $flashType = '';
$ok = (string)($_GET['ok'] ?? '');
if ($ok !== '') {
 $flashType = 'success';
 $flashMap = [
 'reply' => 'Ответ отправлен.', 'status' => 'Статус тикета обновлён.',
 'saved' => 'Пользователь обновлён.', 'blocked' => 'Пользователь заблокирован.',
 'unblocked' => 'Пользователь разблокирован.', 'item' => 'Товар обновлён.',
 'processed' => 'Заявка обновлена.', 'promo' => 'Промокод обновлён.',
 'balance' => 'Баланс обновлён.', 'review' => 'Заявка взята на рассмотрение.',
 'approved' => 'Заявка одобрена, роль выдана.', 'rejected' => 'Заявка отклонена.',
 'report' => 'Жалоба обработана.', 'promotion'=> 'Заявка на повышение обработана.',
 'career_points' => 'Баллы обновлены.',
 'career_since' => 'Дата выслуги сохранена.',
 'career_started' => 'Процедура повышения запущена.',
 'career_head' => 'Одобрение руководителя отдела зафиксировано.',
 'career_approved' => 'Повышение утверждено, роль обновлена.',
 'career_rejected' => 'Заявка на повышение отклонена.',
 'collab' => 'Заявка на сотрудничество обработана.', 'item_mod' => 'Товар промодерирован.',
 'cat_saved'=> 'Категория обновлена.', 'cat_created' => 'Категория создана.',
 'notif_sent' => 'Уведомление отправлено.', 'notif_deleted' => 'Уведомление удалено.',
 'role_updated' => 'Роль обновлена.', 'settings_saved' => 'Настройки сохранены.',
 'mass_done' => 'Массовая операция выполнена.',
 'sanction_issued' => 'Санкция выдана. Пользователь уведомлён.',
 'sanction_revoked' => 'Санкция снята.',
 'ticket_deleted' => 'Закрытый тикет удалён.',
 ];
 $flash = $flashMap[$ok] ?? 'Готово.';
}

$err = (string)($_GET['err'] ?? '');
if ($err !== '') {
 $flashType = 'error';
 $flashMap = [
 'item' => 'Ошибка при обновлении товара.', 'processed' => 'Ошибка при обработке заявки.',
 'promo' => 'Промокод уже существует или ошибка БД.', 'taken' => 'Заявку уже взял другой сотрудник.',
 'item_mod' => 'Ошибка при модерации товара.', 'cat' => 'Ошибка при работе с категорией.',
 'perm' => 'Недостаточно прав для этого действия.', 'notif' => 'Ошибка при отправке уведомления.',
 'self_block' => 'Нельзя заблокировать себя.', 'not_found' => 'Запись не найдена.',
 'sanction' => 'Ошибка при работе с санкцией.',
 ];
 $flash = $flashMap[$err] ?? 'Произошла ошибка.';
 $dbg = (string)($_GET['dbg'] ?? '');
 if ($dbg !== '') $flash .= ' - ' . $dbg;
}

if (!function_exists('nm_admin_priority_meta')) {
 function nm_admin_priority_meta(string $priority): array {
 $map = [
 'low' => ['label' => 'Низкий', 'class' => 'low'],
 'normal' => ['label' => 'Средний', 'class' => 'normal'],
 'high' => ['label' => 'Высокий', 'class' => 'high'],
 'urgent' => ['label' => 'Срочный', 'class' => 'urgent'],
 ];
 return $map[$priority] ?? ['label' => $priority, 'class' => 'normal'];
 }
}
if (!function_exists('nm_admin_relative_time')) {
 function nm_admin_relative_time(string $datetime): string {
 $ts = strtotime($datetime);
 if (!$ts) return ' - ';
 $abs = abs(time() - $ts);
 if ($abs < 60) return 'только что';
 if ($abs < 3600) return round($abs / 60) . ' мин. назад';
 if ($abs < 86400) return round($abs / 3600) . ' ч. назад';
 if ($abs < 2592000) return round($abs / 86400) . ' дн. назад';
 if ($abs < 31536000) return round($abs / 2592000) . ' мес. назад';
 return round($abs / 31536000) . ' г. назад';
 }
}
if (!function_exists('nm_admin_role_class')) {
 function nm_admin_role_class(string $badge): string {
 $badge = mb_strtolower($badge, 'UTF-8');
 return 'fp-badge-' . ($badge !== '' ? $badge : 'user');
 }
}
if (!function_exists('nm_item_status_meta')) {
 function nm_item_status_meta(string $status): array {
 $map = [
 'active' => ['label' => 'Активен', 'class' => 'wait-client'],
 'pending' => ['label' => 'На модерации','class' => 'wait-support'],
 'hidden' => ['label' => 'Скрыт', 'class' => 'closed'],
 'rejected' => ['label' => 'Отклонён', 'class' => 'closed'],
 'deleted' => ['label' => 'Удалён', 'class' => 'closed'],
 ];
 return $map[$status] ?? ['label' => $status, 'class' => 'default'];
 }
}
if (!function_exists('nm_notif_type_meta')) {
 function nm_notif_type_meta(string $type): array {
 $map = [
 'info' => ['label' => 'Информация', 'class' => 'wait-client', 'icon' => 'ℹ'],
 'warning' => ['label' => 'Предупреждение','class' => 'wait-support','icon' => '⚠'],
 'success' => ['label' => 'Успех', 'class' => 'wait-client', 'icon' => '✓'],
 'danger' => ['label' => 'Важно', 'class' => 'closed', 'icon' => '⛔'],
 'system' => ['label' => 'Системное', 'class' => 'system', 'icon' => '⚙'],
 ];
 return $map[$type] ?? ['label' => $type, 'class' => 'default', 'icon' => '•'];
 }
}

if (!function_exists('nm_recruit_statuses')) {
 
 function nm_recruit_statuses(): array {
 return [
 'pending' => ['label' => 'Новая', 'class' => 'rc-st-pending', 'phase' => 'open'],
 'review' => ['label' => 'В работе', 'class' => 'rc-st-review', 'phase' => 'progress'],
 'screening' => ['label' => 'Скрининг', 'class' => 'rc-st-screening', 'phase' => 'progress'],
 'interview' => ['label' => 'Собеседование', 'class' => 'rc-st-interview', 'phase' => 'progress'],
 'test_task' => ['label' => 'Тестовое задание', 'class' => 'rc-st-test', 'phase' => 'progress'],
 'final' => ['label' => 'Финальное решение', 'class' => 'rc-st-final', 'phase' => 'progress'],
 'offer' => ['label' => 'Оффер', 'class' => 'rc-st-offer', 'phase' => 'progress'],
 'approved' => ['label' => 'Принят', 'class' => 'rc-st-approved', 'phase' => 'accepted'],
 'rejected' => ['label' => 'Отказ', 'class' => 'rc-st-rejected', 'phase' => 'rejected'],
 'reserve' => ['label' => 'Резерв', 'class' => 'rc-st-reserve', 'phase' => 'progress'],
 ];
 }
}
if (!function_exists('nm_recruit_status_meta')) {
 function nm_recruit_status_meta(string $code): array {
 $all = nm_recruit_statuses();
 return $all[$code] ?? ['label' => $code !== '' ? $code : ' - ', 'class' => 'rc-st-unknown', 'phase' => 'open'];
 }
}
if (!function_exists('nm_recruit_is_accepted')) {
 function nm_recruit_is_accepted(string $code): bool {
 return (nm_recruit_status_meta($code)['phase'] ?? '') === 'accepted';
 }
}
if (!function_exists('nm_recruit_is_rejected')) {
 function nm_recruit_is_rejected(string $code): bool {
 return (nm_recruit_status_meta($code)['phase'] ?? '') === 'rejected';
 }
}
if (!function_exists('nm_recruit_is_terminal')) {
 function nm_recruit_is_terminal(string $code): bool {
 $p = (nm_recruit_status_meta($code)['phase'] ?? '');
 return $p === 'accepted' || $p === 'rejected';
 }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf($_POST['csrf'] ?? null)) {
 $redirectTo = null;

 
 if ($section === 'ticket' && $entityId !== null && isset($_POST['message']) && $perm['tickets_reply']) {
 $text = trim((string)$_POST['message']);
 if ($text !== '') {
 $stmt = $pdo->prepare('SELECT id, status FROM tickets WHERE id = ? LIMIT 1');
 $stmt->execute([$entityId]);
 $tk = $stmt->fetch();
 if ($tk && (string)$tk['status'] !== 'closed') {
 $pdo->prepare('INSERT INTO ticket_messages (ticket_id, user_id, is_staff, staff_role, message) VALUES (?, ?, 1, "support", ?)')
 ->execute([$entityId, $viewerId, $text]);
 $pdo->prepare('UPDATE tickets SET status = "wait_client", updated_at = NOW() WHERE id = ?')
 ->execute([$entityId]);
 nm_admin_log($pdo, $viewerId, 'ticket_reply', 'Ответ в тикет #' . $tk['id'], $entityId);
 $redirectTo = '/root/admin/ticket/' . $entityId . '?ok=reply';
 }
 }
 }

 if ($section === 'ticket' && $entityId !== null && isset($_POST['new_status']) && $perm['tickets_status']) {
 $allowed = array_keys(nm_ticket_statuses_catalog());
 $ns = (string)$_POST['new_status'];
 if (in_array($ns, $allowed, true)) {
 if (function_exists('nm_tickets_ensure_status_column')) { nm_tickets_ensure_status_column($pdo); }
 try {
 $pdo->prepare('UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$ns, $entityId]);
 } catch (Throwable $eSt) {
 if (function_exists('nm_tickets_ensure_status_column')) { nm_tickets_ensure_status_column($pdo); }
 $pdo->prepare('UPDATE tickets SET status = ?, updated_at = NOW() WHERE id = ?')->execute([$ns, $entityId]);
 }
 nm_admin_log($pdo, $viewerId, 'ticket_status', 'Статус тикета #' . $entityId . ' → ' . $ns, $entityId);
 $redirectTo = '/root/admin/ticket/' . $entityId . '?ok=status';
 }
 }

 if ($section === 'ticket' && $entityId !== null && isset($_POST['delete_ticket']) && $perm['tickets_status']) {
 $stDel = $pdo->prepare('SELECT id, status, ticket_code FROM tickets WHERE id = ? LIMIT 1');
 $stDel->execute([$entityId]);
 $tkDel = $stDel->fetch(PDO::FETCH_ASSOC) ?: null;
 if ($tkDel && (string)($tkDel['status'] ?? '') === 'closed') {
 try {
 $pdo->beginTransaction();
 $pdo->prepare('DELETE FROM ticket_messages WHERE ticket_id = ?')->execute([$entityId]);
 $pdo->prepare('DELETE FROM tickets WHERE id = ? AND status = ?')->execute([$entityId, 'closed']);
 $pdo->commit();
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'ticket_delete', 'Удалён закрытый тикет #' . (string)($tkDel['ticket_code'] ?? $entityId), $entityId);
 }
 $redirectTo = '/root/admin/tickets?ok=ticket_deleted';
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 $redirectTo = '/root/admin/ticket/' . $entityId . '?err=delete_failed';
 }
 } else {
 $redirectTo = '/root/admin/ticket/' . $entityId . '?err=delete_not_closed';
 }
 }

 
 
 if ($section === 'user' && $entityId !== null && $perm['users_edit'] && isset($_POST['user_save'])) {
 $newBadge = (string)($_POST['badge'] ?? '');
 $newPremium = (string)($_POST['premium_role'] ?? '');
 $newBalance = $_POST['balance'] ?? null;

 $roles = nm_roles_extended();
 $newBadgeKey = mb_strtolower($newBadge, 'UTF-8');
 if ($newBadge !== '' && isset($roles[$newBadgeKey])) {
 
 $stmt = $pdo->prepare('SELECT id, badge FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([$entityId]);
 $targetRow = $stmt->fetch() ?: null;
 $targetBadgeNow = mb_strtolower((string)($targetRow['badge'] ?? 'user'), 'UTF-8');

 
 [$canAssign, $assignErr] = nm_can_assign_role(
 $viewerBadge,
 $targetBadgeNow,
 $newBadgeKey,
 $viewerId,
 $entityId
 );
 if (!$canAssign) {
 nm_admin_deny($assignErr);
 }

 
 $superAssignPost = in_array($viewerBadge, [
 'owner','founder','director','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','board_vice_chair','deputy_board_chair','system',
 ], true);
 if (!$perm['roles_manage'] && !$superAssignPost) {
 $protected = ['spec_admin','deputy_spec_admin','gen_dir','acting_gen_dir','board_of_directors','tech_admin','owner','founder','director'];
 if (in_array($newBadgeKey, $protected, true)) {
 nm_admin_deny('Изменение топ-ролей запрещено');
 }
 }
 if (function_exists('nm_can_grant_admin_role') && !$superAssignPost) {
 if (!nm_can_grant_admin_role($viewerBadge, $newBadgeKey)) {
 nm_admin_deny('Недостаточно уровня адм для выдачи этой должности');
 }
 }
 if (in_array($newBadgeKey, ['owner','founder'], true) && !in_array($viewerBadge, ['spec_admin','founder','owner','system'], true)) {
 nm_admin_deny('Роль Основатель может выдать только Спец. Администратор / NullMarket / NullBot');
 }

 if ($newBadgeKey === 'curator' && function_exists('nm_curator_count') && nm_curator_count($pdo) >= 5) {
 $chk = $pdo->prepare('SELECT badge FROM users WHERE id=? LIMIT 1');
 $chk->execute([$entityId]);
 $prev = mb_strtolower((string)($chk->fetchColumn() ?: ''), 'UTF-8');
 if ($prev !== 'curator') {
 nm_admin_deny('Кураторов максимум 5');
 }
 }
 $pdo->prepare('UPDATE users SET badge = ?, role = ? WHERE id = ?')
 ->execute([$newBadgeKey, $newBadgeKey, $entityId]);
 nm_admin_log($pdo, $viewerId, 'user_role', 'Роль #' . $entityId . ' → ' . $newBadgeKey, $entityId);

 $supportRoles = ['support_trainee','tech_support','pro_support','head_tech_support','client_manager','community_manager'];
 if (in_array($newBadgeKey, $supportRoles, true)) {
 try {
 $pdo->prepare('UPDATE users SET support_alias = COALESCE(support_alias, ?) WHERE id = ?')
 ->execute(['agent_' . str_pad((string)$entityId, 5, '0', STR_PAD_LEFT), $entityId]);
 } catch (Throwable $e) {}
 }
 }

 $premiumAllowed = ['', 'STANDARD', 'PREMIUM', 'CORPORATE', 'ENTERPRISE', 'SOVEREIGN', 'NULL', 'VOID'];
 if (in_array($newPremium, $premiumAllowed, true)) {
 $pdo->prepare('UPDATE users SET premium_role = ? WHERE id = ?')->execute([$newPremium, $entityId]);
 }

 if ($newBalance !== null && is_numeric($newBalance) && $perm['users_balance']) {
 $pdo->prepare('UPDATE users SET balance = ? WHERE id = ?')->execute([(float)$newBalance, $entityId]);
 nm_admin_log($pdo, $viewerId, 'user_balance', 'Баланс #' . $entityId . ' → ' . $newBalance . ' ₽', $entityId);
 nm_log_user_finance($pdo, (int)$entityId, 'Баланс установлен: ' . $newBalance . ' ₽ (админ)', [
 'admin_id' => $viewerId, 'balance' => (float)$newBalance, 'mode' => 'set',
 ]);
 }

 
 if (isset($_POST['support_alias']) && $perm['users_edit']) {
 $alias = trim((string)$_POST['support_alias']);
 $alias = preg_replace('/[^a-zA-Z0-9_\-]/', '', $alias) ?? '';
 if (strlen($alias) > 64) $alias = substr($alias, 0, 64);
 try {
 $pdo->prepare('UPDATE users SET support_alias = ? WHERE id = ?')
 ->execute([$alias !== '' ? $alias : null, $entityId]);
 } catch (Throwable $e) {}
 }

 
 $canSpecial = !empty($perm['roles_manage']) || in_array($viewerBadge, [
 'owner','founder','director','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','board_vice_chair','deputy_board_chair','system',
 ], true) || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 9);
 if ($canSpecial && isset($_POST['special_perms_save'])) {
 $spIn = (array)($_POST['special_perm'] ?? []);
 $spMap = [];
 foreach ($spIn as $k => $v) {
 $spMap[(string)$k] = true;
 }
 $adminNote = isset($_POST['admin_note']) ? trim((string)$_POST['admin_note']) : null;
 if (function_exists('nm_user_special_perms_save')) {
 nm_user_special_perms_save($pdo, $entityId, $spMap, $viewerId, $adminNote);
 nm_admin_log($pdo, $viewerId, 'user_special_perms', 'Спец. права #' . $entityId, $entityId);
 }
 } elseif ($canSpecial && isset($_POST['admin_note']) && function_exists('nm_user_special_perms_save')) {
 
 $curSp = function_exists('nm_user_special_perms_get') ? nm_user_special_perms_get($pdo, $entityId) : [];
 nm_user_special_perms_save($pdo, $entityId, $curSp, $viewerId, trim((string)$_POST['admin_note']));
 }

 
 $canPanelGrant = !empty($perm['roles_manage']) || in_array($viewerBadge, [
 'owner', 'founder', 'director', 'spec_admin', 'deputy_spec_admin', 'gen_dir', 'board_chair',
 'acting_gen_dir', 'board_vice_chair', 'deputy_board_chair', 'tech_admin', 'system',
 ], true) || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 6);
 if ($canPanelGrant && isset($_POST['panel_access_save']) && function_exists('nm_panel_access_save')) {
 $panelsIn = (array)($_POST['panel_access'] ?? []);
 nm_panel_access_save($pdo, $entityId, $panelsIn, $viewerId);
 nm_admin_log($pdo, $viewerId, 'user_panel_access', 'Панели #' . $entityId . ': ' . implode(',', array_map('strval', $panelsIn)), $entityId);
 }

 
 $canChangePublicId = (function_exists('nm_can_change_public_id') && nm_can_change_public_id($viewerBadge))
 || in_array($viewerBadge, ['owner', 'founder', 'spec_admin', 'system'], true)
 || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 9);
 if ($canChangePublicId && isset($_POST['public_id'])) {
 $rawPid = trim((string)$_POST['public_id']);
 
 $digits = preg_replace('/\D+/', '', $rawPid) ?? '';
 if ($digits === '') {
 nm_admin_deny('Public ID не может быть пустым');
 }
 if (strlen($digits) > 12) {
 nm_admin_deny('Public ID слишком длинный');
 }
 
 if (strlen($digits) < 8) {
 $digits = str_pad($digits, 8, '0', STR_PAD_LEFT);
 }
 $newPublicId = $digits;

 
 $stCur = $pdo->prepare('SELECT public_id, username FROM users WHERE id = ? LIMIT 1');
 $stCur->execute([$entityId]);
 $curRow = $stCur->fetch(PDO::FETCH_ASSOC) ?: [];
 $oldPublicId = (string)($curRow['public_id'] ?? '');
 $targetUsername = mb_strtolower(trim((string)($curRow['username'] ?? '')), 'UTF-8');

 
 if ($oldPublicId === '00000001' || $entityId === 1 || $targetUsername === 'system') {
 nm_admin_deny('Нельзя менять Public ID у NullMarket (служебный аккаунт)');
 }
 
 if ($newPublicId === '00000001') {
 nm_admin_deny('Public ID 00000001 зарезервирован за System');
 }

 if ($newPublicId !== $oldPublicId) {
 
 $stDup = $pdo->prepare('SELECT id FROM users WHERE public_id = ? AND id <> ? LIMIT 1');
 $stDup->execute([$newPublicId, $entityId]);
 if ($stDup->fetch()) {
 nm_admin_deny('Public ID ' . $newPublicId . ' уже занят');
 }
 try {
 $pdo->prepare('UPDATE users SET public_id = ? WHERE id = ?')
 ->execute([$newPublicId, $entityId]);
 nm_admin_log(
 $pdo,
 $viewerId,
 'user_public_id',
 'Public ID #' . $entityId . ': ' . $oldPublicId . ' → ' . $newPublicId,
 $entityId
 );
 } catch (Throwable $e) {
 
 nm_admin_deny('Не удалось сменить Public ID (возможно, уже занят)');
 }
 }
 }

 $redirectTo = '/root/admin/user/' . $entityId . '?ok=saved';
 }

 if ($section === 'users' && isset($_POST['balance_user_id'], $_POST['balance_delta']) && $perm['users_balance']) {
 $uid = (int)$_POST['balance_user_id'];
 $delta = (float)$_POST['balance_delta'];
 if ($uid > 0 && $delta !== 0.0) {
 try {
 $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([$delta, $uid]);
 nm_admin_log($pdo, $viewerId, 'user_balance', 'Баланс #' . $uid . ': ' . ($delta > 0 ? '+' : '') . $delta . ' ₽', $uid);
 nm_log_user_finance($pdo, $uid, ($delta > 0 ? 'Начисление' : 'Списание') . ' ' . ($delta > 0 ? '+' : '') . $delta . ' ₽ (админ)', [
 'admin_id' => $viewerId, 'delta' => $delta, 'mode' => 'delta',
 ]);
 $redirectTo = '/root/admin/users?ok=balance';
 } catch (Throwable $e) { $redirectTo = '/root/admin/users?err=processed'; }
 }
 }

 if (($section === 'users' || $section === 'user') && isset($_POST['block_user_id']) && ($perm['users_block'] || $perm['users_edit'])) {
 $uid = (int)$_POST['block_user_id'];
 $reason = trim((string)($_POST['block_reason'] ?? 'Причина не указана'));
 $comment = trim((string)($_POST['block_comment'] ?? ''));
 $actionType = mb_strtolower(trim((string)($_POST['block_action'] ?? 'ban')), 'UTF-8');
 if (!in_array($actionType, ['ban', 'freeze'], true)) {
 $actionType = 'ban';
 }
 $banDays = (int)($_POST['ban_days'] ?? 0);
 if ($banDays < 0) {
 $banDays = 0;
 }
 if ($banDays > 3650) {
 $banDays = 3650;
 }
 
 $banPreset = trim((string)($_POST['ban_preset'] ?? ''));
 if ($banPreset === 'permanent') {
 $banDays = 0;
 } elseif ($banPreset === 'custom') {
 $banDays = max(0, (int)($_POST['ban_days'] ?? 0));
 } elseif ($banPreset !== '' && ctype_digit($banPreset)) {
 $banDays = (int)$banPreset;
 }
 if ($uid > 0 && $uid !== $viewerId) {
 try {
 $pdo->exec("ALTER TABLE users ADD COLUMN account_status VARCHAR(32) NOT NULL DEFAULT 'active'");
 } catch (Throwable $e) {}

 $expiresAt = $banDays > 0
 ? date('Y-m-d H:i:s', strtotime('+' . $banDays . ' days'))
 : null;

 if ($actionType === 'freeze') {
 $full = '[Заморозка] ' . $reason . ($comment !== '' ? "\n\nКомментарий: " . $comment : '');
 if ($banDays > 0) {
 $full .= "\n\nСрок: " . $banDays . ' дн.';
 } else {
 $full .= "\n\nСрок: бессрочно";
 }
 
 try {
 $pdo->prepare(
 "UPDATE users SET is_banned = 0, is_blocked = 0, account_status = 'frozen', ban_reason = ?, ban_until = ? WHERE id = ?"
 )->execute([$full, $expiresAt, $uid]);
 } catch (Throwable $e) {
 try {
 $pdo->prepare(
 "UPDATE users SET is_banned = 0, account_status = 'frozen', ban_reason = ?, ban_until = ? WHERE id = ?"
 )->execute([$full, $expiresAt, $uid]);
 } catch (Throwable $e2) {}
 }
 nm_admin_log($pdo, $viewerId, 'user_freeze', 'Заморозка #' . $uid . ' (' . ($banDays > 0 ? $banDays . 'd' : 'perm') . '): ' . $full, $uid);
 nm_notify_user($pdo, $uid, 'system', 'Аккаунт заморожен', $full);
 $redirectTo = '/root/admin/user/' . $uid . '?ok=frozen';
 } else {
 $full = '[Блокировка] ' . $reason . ($comment !== '' ? "\n\nКомментарий: " . $comment : '');
 if ($banDays > 0) {
 $full .= "\n\nСрок: " . $banDays . ' дн.';
 } else {
 $full .= "\n\nСрок: бессрочно";
 }
 nm_ban_user($pdo, $uid, $viewerId, $full, null, $banDays);
 try {
 $pdo->prepare("UPDATE users SET account_status = 'banned' WHERE id = ?")->execute([$uid]);
 } catch (Throwable $e) {}
 nm_admin_log($pdo, $viewerId, 'user_block', 'Блок #' . $uid . ' (' . ($banDays > 0 ? $banDays . 'd' : 'perm') . '): ' . $full, $uid);
 nm_notify_user($pdo, $uid, 'system', 'Аккаунт заблокирован', $full);
 $redirectTo = '/root/admin/user/' . $uid . '?ok=blocked';
 }
 } else {
 $redirectTo = '/root/admin/users?err=self_block';
 }
 }
 if (($section === 'users' || $section === 'user') && isset($_POST['unblock_user_id']) && ($perm['users_block'] || $perm['users_edit'])) {
 $uid = (int)$_POST['unblock_user_id'];
 if ($uid > 0) {
 if (function_exists('nm_unban_user')) {
 nm_unban_user($pdo, $uid);
 }
 try {
 $pdo->prepare(
 "UPDATE users SET is_banned = 0, is_blocked = 0, account_status = 'active', ban_reason = NULL, ban_until = NULL WHERE id = ?"
 )->execute([$uid]);
 } catch (Throwable $e) {
 try {
 $pdo->prepare("UPDATE users SET account_status = 'active', ban_reason = NULL, ban_until = NULL WHERE id = ?")->execute([$uid]);
 } catch (Throwable $e2) {}
 }
 nm_admin_log($pdo, $viewerId, 'user_unblock', 'Снятие ограничений #' . $uid, $uid);
 nm_notify_user($pdo, $uid, 'success', 'Ограничения сняты', 'Ограничения с вашего аккаунта были сняты администрацией.');
 $redirectTo = '/root/admin/user/' . $uid . '?ok=unblocked';
 }
 }

 
 if ($section === 'banlist' && (!empty($perm['users_block']) || !empty($perm['sanctions_manage']))) {
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS admin_banlist (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 type VARCHAR(32) NOT NULL,
 reason TEXT NULL,
 expires_at DATETIME NULL,
 admin_id INT UNSIGNED NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revoked_at DATETIME NULL,
 revoked_by INT UNSIGNED NULL,
 INDEX idx_user (user_id),
 INDEX idx_type (type),
 INDEX idx_active (is_active),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}

 $banTypes = ['temp_ban', 'perm_ban', 'chs', 'chs_staff', 'chs_admin'];
 $banLabels = [
 'temp_ban' => 'Временный бан',
 'perm_ban' => 'Перманентный бан',
 'chs' => 'ЧС (площадка)',
 'chs_staff' => 'ЧСП (сотрудники)',
 'chs_admin' => 'ЧСА (администрация)',
 ];

 $resolveUserId = static function (PDO $pdo, string $raw): int {
 $raw = trim($raw);
 if ($raw === '') return 0;
 if (preg_match('/^\d{8}$/', $raw)) {
 $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$raw]);
 $id = (int)$st->fetchColumn();
 if ($id > 0) return $id;
 }
 if (preg_match('/^\d+$/', $raw)) {
 return (int)$raw;
 }
 $st = $pdo->prepare('SELECT id FROM users WHERE username = ? OR public_id = ? LIMIT 1');
 $st->execute([$raw, $raw]);
 return (int)$st->fetchColumn();
 };

 if (isset($_POST['banlist_action']) && $_POST['banlist_action'] === 'apply') {
 $csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 $targetId = $resolveUserId($pdo, (string)($_POST['banlist_user'] ?? ''));
 $type = mb_strtolower(trim((string)($_POST['banlist_type'] ?? '')), 'UTF-8');
 $reason = trim((string)($_POST['banlist_reason'] ?? ''));
 $days = max(0, (int)($_POST['banlist_days'] ?? 0));

 if (!$csrfOk) {
 $redirectTo = '/root/admin/banlist?err=csrf';
 } elseif ($targetId <= 0) {
 $redirectTo = '/root/admin/banlist?err=user';
 } elseif ($targetId === $viewerId) {
 $redirectTo = '/root/admin/banlist?err=self';
 } elseif (!in_array($type, $banTypes, true)) {
 $redirectTo = '/root/admin/banlist?err=type';
 } elseif ($reason === '') {
 $redirectTo = '/root/admin/banlist?err=reason';
 } else {
 $expires = null;
 if ($type === 'temp_ban') {
 if ($days < 1) $days = 1;
 $expires = date('Y-m-d H:i:s', time() + $days * 86400);
 }
 $label = $banLabels[$type] ?? $type;
 $fullReason = '[' . $label . '] ' . $reason;

 try {
 $pdo->prepare(
 'INSERT INTO admin_banlist (user_id, type, reason, expires_at, admin_id, is_active, created_at)
 VALUES (?, ?, ?, ?, ?, 1, NOW())'
 )->execute([$targetId, $type, $fullReason, $expires, $viewerId]);

 if ($type === 'temp_ban' || $type === 'perm_ban' || $type === 'chs') {
 if (function_exists('nm_ban_user')) {
 nm_ban_user($pdo, $targetId, $viewerId, $fullReason, $expires, 0);
 } else {
 try {
 $pdo->prepare('UPDATE users SET is_banned = 1, is_blocked = 1, ban_reason = ?, ban_until = ? WHERE id = ?')
 ->execute([$fullReason, $expires, $targetId]);
 } catch (Throwable $e) {
 try {
 $pdo->prepare('UPDATE users SET is_banned = 1 WHERE id = ?')->execute([$targetId]);
 } catch (Throwable $e2) {}
 }
 try {
 $pdo->prepare(
 'INSERT INTO user_bans (user_id, admin_id, reason, expires_at, created_at) VALUES (?, ?, ?, ?, NOW())'
 )->execute([$targetId, $viewerId, $fullReason, $expires]);
 } catch (Throwable $e) {}
 }
 if (function_exists('nm_notify_user')) {
 nm_notify_user($pdo, $targetId, 'system', 'Аккаунт ограничен', $fullReason);
 }
 } else {
 
 if (function_exists('nm_notify_user')) {
 nm_notify_user($pdo, $targetId, 'system', 'Служебное ограничение', $fullReason);
 }
 }

 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'banlist_apply', $label . ' → #' . $targetId . ': ' . $reason, $targetId);
 }
 $redirectTo = '/root/admin/banlist?ok=applied';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/banlist?err=db&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 if (isset($_POST['banlist_action']) && $_POST['banlist_action'] === 'revoke') {
 $csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 $entryId = (int)($_POST['banlist_id'] ?? 0);
 if (!$csrfOk) {
 $redirectTo = '/root/admin/banlist?err=csrf';
 } elseif ($entryId <= 0) {
 $redirectTo = '/root/admin/banlist?err=id';
 } else {
 try {
 $st = $pdo->prepare('SELECT * FROM admin_banlist WHERE id = ? LIMIT 1');
 $st->execute([$entryId]);
 $row = $st->fetch(PDO::FETCH_ASSOC);
 if (!$row || !(int)$row['is_active']) {
 $redirectTo = '/root/admin/banlist?err=not_found';
 } else {
 $pdo->prepare(
 'UPDATE admin_banlist SET is_active = 0, revoked_at = NOW(), revoked_by = ? WHERE id = ?'
 )->execute([$viewerId, $entryId]);

 $uid = (int)$row['user_id'];
 $type = (string)$row['type'];
 
 $st2 = $pdo->prepare(
 "SELECT COUNT(*) FROM admin_banlist
 WHERE user_id = ? AND is_active = 1
 AND type IN ('temp_ban','perm_ban','chs')
 AND (expires_at IS NULL OR expires_at > NOW())"
 );
 $st2->execute([$uid]);
 $still = (int)$st2->fetchColumn();
 if ($still === 0 && in_array($type, ['temp_ban', 'perm_ban', 'chs'], true)) {
 if (function_exists('nm_unban_user')) {
 nm_unban_user($pdo, $uid);
 } else {
 try {
 $pdo->prepare('UPDATE users SET is_banned = 0, is_blocked = 0, ban_reason = NULL, ban_until = NULL WHERE id = ?')
 ->execute([$uid]);
 } catch (Throwable $e) {
 try { $pdo->prepare('UPDATE users SET is_banned = 0 WHERE id = ?')->execute([$uid]); } catch (Throwable $e2) {}
 }
 }
 if (function_exists('nm_notify_user')) {
 nm_notify_user($pdo, $uid, 'success', 'Ограничение снято', 'Администрация сняла ограничение с вашего аккаунта.');
 }
 }
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'banlist_revoke', 'Снятие #' . $entryId . ' user #' . $uid, $uid);
 }
 $redirectTo = '/root/admin/banlist?ok=revoked';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/banlist?err=db&dbg=' . urlencode($e->getMessage());
 }
 }
 }
 }

 
 $__canAssignRole = !empty($perm['roles_manage'])
 || !empty($GLOBALS['nm_admin_full_access'])
 || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 6)
 || in_array($viewerBadge, ['system','founder','owner','spec_admin'], true);
 if (isset($_POST['position_assign']) && $__canAssignRole
 && in_array($section, ['users', 'positions', 'user', 'manage_roles', 'administration', 'staff_issue'], true)) {
 $pid = preg_replace('/\D+/', '', (string)($_POST['position_public_id'] ?? '')) ?? '';
 $newRole = mb_strtolower(trim((string)($_POST['position_badge'] ?? '')), 'UTF-8');
 if (function_exists('nm_role_canonical')) $newRole = nm_role_canonical($newRole);
 $assignOk = false;
 $assignErr = '';
 if (strlen($pid) === 8 && $newRole !== '') {
 if (function_exists('nm_can_grant_admin_role') && !nm_can_grant_admin_role($viewerBadge, $newRole)
 && !in_array($viewerBadge, ['system','founder','owner','spec_admin'], true)
 && empty($GLOBALS['nm_admin_full_access'])) {
 $assignErr = 'Нельзя выдать должность своего уровня или выше';
 } else {
 $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$pid]);
 $uid = (int)($st->fetchColumn() ?: 0);
 if ($uid > 0) {
 if ($newRole === 'curator' && function_exists('nm_curator_count') && nm_curator_count($pdo) >= 5) {
 $chk = $pdo->prepare("SELECT badge, role FROM users WHERE id=? LIMIT 1");
 $chk->execute([$uid]);
 $cur = $chk->fetch(PDO::FETCH_ASSOC) ?: [];
 $already = in_array(mb_strtolower((string)($cur['badge'] ?? ''), 'UTF-8'), ['curator'], true)
 || in_array(mb_strtolower((string)($cur['role'] ?? ''), 'UTF-8'), ['curator'], true);
 if (!$already) {
 $assignErr = 'Кураторов максимум 5';
 }
 }
 if ($assignErr === '') {
 $__oldBadge = '';
 try {
 $__stOld = $pdo->prepare('SELECT badge, role FROM users WHERE id = ? LIMIT 1');
 $__stOld->execute([$uid]);
 $__oldRow = $__stOld->fetch(PDO::FETCH_ASSOC) ?: [];
 $__oldBadge = mb_strtolower(trim((string)($__oldRow['badge'] ?? $__oldRow['role'] ?? '')), 'UTF-8');
 } catch (Throwable $e) {}
 $pdo->prepare('UPDATE users SET badge = ?, role = ? WHERE id = ?')->execute([$newRole, $newRole, $uid]);
 try {
 $pdo->prepare("INSERT INTO staff_career (user_id, points, staff_since, updated_at, updated_by) VALUES (?,0,CURDATE(),NOW(),?)
 ON DUPLICATE KEY UPDATE staff_since=COALESCE(staff_since, VALUES(staff_since)), updated_at=NOW(), updated_by=VALUES(updated_by)")->execute([$uid, $viewerId]);
 } catch (Throwable $e) {}
 nm_admin_log($pdo, $viewerId, 'user_role', 'Должность #' . $uid . ' → ' . $newRole, $uid);
 if (function_exists('nm_staff_change_log_add')) {
 $__fromLab = function_exists('nm_role_label') ? nm_role_label($__oldBadge) : $__oldBadge;
 $__toLab = function_exists('nm_role_label') ? nm_role_label($newRole) : $newRole;
 $__fromLvl = function_exists('nm_admin_level') ? nm_admin_level($__oldBadge) : 0;
 $__toLvl = function_exists('nm_admin_level') ? nm_admin_level($newRole) : 0;
 nm_staff_change_log_add(
 $pdo, $uid, 'role',
 'Должность: ' . ($__fromLab !== '' ? $__fromLab : ' - ') . ' → ' . $__toLab,
 'Уровень админки: ' . (int)$__fromLvl . ' → ' . (int)$__toLvl . ' · код ' . $__oldBadge . ' → ' . $newRole,
 $__oldBadge !== '' ? $__oldBadge : null,
 $newRole,
 (int)$viewerId,
 (string)($viewerUsername ?? $GLOBALS['nm_viewer_username'] ?? '')
 );
 }
 $assignOk = true;
 }
 } else {
 $assignErr = 'Пользователь не найден';
 }
 }
 } else {
 $assignErr = 'Укажите 8-значный Public ID и должность';
 }
 $back = '/root/admin/manage_roles';
 if ($section === 'positions') $back = '/root/admin/positions';
 if ($section === 'administration') $back = '/root/admin/administration';
 if ($section === 'users' || $section === 'user') $back = '/root/admin/users';
 if ($section === 'staff_issue') $back = '/root/admin/staff_issue?sub=roles';
 if (!empty($_POST['return_to']) && preg_match('#^/root/admin/[a-z0-9_\-]+(?:\?[a-z0-9_\-=&]*)?$#i', (string)$_POST['return_to'])) {
 $back = (string)$_POST['return_to'];
 }
 $qs = $assignOk ? 'ok=role' : ('err=' . rawurlencode($assignErr !== '' ? $assignErr : 'fail'));
 header('Location: ' . $back . '?' . $qs);
 exit;
 }

if (in_array($section, ['positions', 'administration'], true) && isset($_POST['nm_position_create'])) {
 $__lvlOk = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 8)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem);
 if (!$__lvlOk) {
 nm_admin_deny('Создание должностей: нужен 8+ уровень');
 }
 $code = (string)($_POST['pos_code'] ?? '');
 $label = (string)($_POST['pos_label'] ?? '');
 $level = (int)($_POST['pos_level'] ?? 1);
 $c1 = (string)($_POST['pos_c1'] ?? '#64748b');
 $c2 = (string)($_POST['pos_c2'] ?? '#334155');
 if ($code === '' && $label !== '') {
 $code = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $label) ?? '');
 $code = trim($code, '_');
 if ($code === '') $code = 'pos_' . substr(md5($label . microtime()), 0, 8);
 }
 if (function_exists('nm_positions_create') && nm_positions_create($pdo, $code, $label, $level, $c1, $c2, $viewerId)) {
 nm_admin_log($pdo, $viewerId, 'position_create', "position {$code} lvl{$level}", null);
 }
}
if (in_array($section, ['positions'], true) && isset($_POST['nm_position_toggle'])) {
 $__lvlOk = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 8) || !empty($GLOBALS['nm_admin_full_access']);
 if ($__lvlOk) {
 $pid = (int)($_POST['pos_id'] ?? 0);
 $act = (int)($_POST['pos_active'] ?? 0);
 if ($pid > 0) {
 $pdo->prepare('UPDATE nm_admin_positions SET is_active=? WHERE id=?')->execute([$act ? 1 : 0, $pid]);
 }
 }
}

if (isset($_POST['nm_app_action']) && (function_exists('nm_admin_level') && (nm_admin_level($viewerBadge) >= 1 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem)))) {
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_rep_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 amount INT NOT NULL,
 target_type VARCHAR(16) NOT NULL,
 target_qty INT NOT NULL DEFAULT 0,
 proof_url VARCHAR(512) NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 note VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_user (user_id), KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_points_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 kind VARCHAR(32) NOT NULL,
 cost INT NOT NULL DEFAULT 0,
 meta JSON NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_user (user_id), KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_inactive_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 date_from DATE NOT NULL,
 date_to DATE NOT NULL,
 reason VARCHAR(255) NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 reviewer_name VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_user (user_id), KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_offline_forms (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 title VARCHAR(200) NOT NULL,
 body TEXT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_task_board (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 body TEXT NULL,
 reward VARCHAR(120) NULL,
 reward_type VARCHAR(32) NOT NULL DEFAULT 'azp',
 slots INT NOT NULL DEFAULT 5,
 taken INT NOT NULL DEFAULT 0,
 status VARCHAR(32) NOT NULL DEFAULT 'active',
 author_id INT UNSIGNED NULL,
 author_name VARCHAR(64) NULL,
 expires_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_task_takes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 task_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_task_user (task_id, user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_seniority_rewards (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 days_required INT NOT NULL,
 reward_label VARCHAR(120) NOT NULL,
 reward_qty INT NOT NULL DEFAULT 1
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $cnt = (int)$pdo->query("SELECT COUNT(*) FROM nm_seniority_rewards")->fetchColumn();
 if ($cnt === 0) {
 $pdo->exec("INSERT INTO nm_seniority_rewards (days_required, reward_label, reward_qty) VALUES (365,'Маркер BAD',1),(730,'Маркер PRO',1),(1095,'Маркер LEGEND',1)");
 }
 } catch (Throwable $e) {}

 $act = (string)$_POST['nm_app_action'];
 $uidSelf = (int)$viewerId;

 if ($act === 'rep_create') {
 $amount = max(1, (int)($_POST['rep_amount'] ?? 0));
 $type = (string)($_POST['rep_target'] ?? 'azp');
 if (!in_array($type, ['skin','az','azp'], true)) $type = 'azp';
 $qty = 0;
 if ($type === 'az') $qty = intdiv($amount, 10);
 elseif ($type === 'azp') $qty = intdiv($amount, 30);
 elseif ($type === 'skin') $qty = $amount >= 4000 ? 1 : 0;
 $proof = trim((string)($_POST['proof_url'] ?? ''));
 if ($qty > 0) {
 $pdo->prepare("INSERT INTO nm_rep_apps (user_id, amount, target_type, target_qty, proof_url, status) VALUES (?,?,?,?,?,'pending')")
 ->execute([$uidSelf, $amount, $type, $qty, $proof !== '' ? $proof : null]);
 }
 }
 if ($act === 'rep_review' && (nm_admin_level($viewerBadge) >= 6 || !empty($GLOBALS['nm_admin_full_access']))) {
 $aid = (int)($_POST['app_id'] ?? 0);
 $st = (string)($_POST['app_status'] ?? 'approved');
 if ($aid > 0 && in_array($st, ['approved','rejected'], true)) {
 $pdo->prepare("UPDATE nm_rep_apps SET status=?, reviewer_id=? WHERE id=?")->execute([$st, $viewerId, $aid]);
 }
 }
 if ($act === 'points_sanction') {
 $kind = (string)($_POST['points_kind'] ?? '');
 $costs = ['reprimand'=>1500,'warn'=>1000,'complaint'=>500];
 if (isset($costs[$kind])) {
 try { $pdo->exec("ALTER TABLE users ADD COLUMN points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 $st = $pdo->prepare("SELECT points FROM users WHERE id=?");
 $st->execute([$uidSelf]);
 $pts = (int)$st->fetchColumn();
 $cost = $costs[$kind];
 if ($pts >= $cost) {
 $pdo->prepare("UPDATE users SET points = points - ? WHERE id=?")->execute([$cost, $uidSelf]);
 $pdo->prepare("INSERT INTO nm_points_apps (user_id, kind, cost, status) VALUES (?,?,?,'pending')")
 ->execute([$uidSelf, $kind, $cost]);
 }
 }
 }
 if ($act === 'points_inactive') {
 $from = (string)($_POST['date_from'] ?? '');
 $to = (string)($_POST['date_to'] ?? '');
 if ($from && $to) {
 $days = max(1, (int)round((strtotime($to) - strtotime($from)) / 86400) + 1);
 $cost = $days * 500;
 try { $pdo->exec("ALTER TABLE users ADD COLUMN points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 $pdo->prepare("INSERT INTO nm_points_apps (user_id, kind, cost, meta, status) VALUES (?,?,?,?,'pending')")
 ->execute([$uidSelf, 'inactive', $cost, json_encode(['from'=>$from,'to'=>$to,'days'=>$days], JSON_UNESCAPED_UNICODE)]);
 }
 }
 if ($act === 'inactive_create') {
 $from = (string)($_POST['date_from'] ?? '');
 $to = (string)($_POST['date_to'] ?? '');
 $reason = trim((string)($_POST['reason'] ?? ''));
 if ($from && $to) {
 $pdo->prepare("INSERT INTO nm_inactive_apps (user_id, date_from, date_to, reason, status) VALUES (?,?,?,?,'pending')")
 ->execute([$uidSelf, $from, $to, $reason]);
 }
 }
 if ($act === 'inactive_review' && (nm_admin_level($viewerBadge) >= 6 || !empty($GLOBALS['nm_admin_full_access']))) {
 $aid = (int)($_POST['app_id'] ?? 0);
 $st = (string)($_POST['app_status'] ?? 'approved');
 if ($aid > 0 && in_array($st, ['approved','rejected','expired'], true)) {
 $pdo->prepare("UPDATE nm_inactive_apps SET status=?, reviewer_id=?, reviewer_name=? WHERE id=?")
 ->execute([$st, $viewerId, $viewerUsername ?? '', $aid]);
 }
 }
 if ($act === 'offline_form') {
 $title = trim((string)($_POST['form_title'] ?? ''));
 $body = trim((string)($_POST['form_body'] ?? ''));
 if ($title !== '') {
 $pdo->prepare("INSERT INTO nm_offline_forms (user_id, title, body, status) VALUES (?,?,?,'pending')")
 ->execute([$uidSelf, $title, $body]);
 }
 }
 if ($act === 'offline_review' && (nm_admin_level($viewerBadge) >= 4 || !empty($GLOBALS['nm_admin_full_access']))) {
 $aid = (int)($_POST['form_id'] ?? 0);
 $st = (string)($_POST['form_status'] ?? 'approved');
 if ($aid > 0) $pdo->prepare("UPDATE nm_offline_forms SET status=?, reviewer_id=? WHERE id=?")->execute([$st, $viewerId, $aid]);
 }
 if ($act === 'task_create' && (nm_admin_level($viewerBadge) >= 6 || !empty($GLOBALS['nm_admin_full_access']))) {
 $title = trim((string)($_POST['task_title'] ?? ''));
 $body = trim((string)($_POST['task_body'] ?? ''));
 $reward = trim((string)($_POST['task_reward'] ?? ''));
 $slots = max(1, (int)($_POST['task_slots'] ?? 5));
 if ($title !== '') {
 $pdo->prepare("INSERT INTO nm_task_board (title, body, reward, slots, author_id, author_name, status) VALUES (?,?,?,?,?,?,'active')")
 ->execute([$title, $body, $reward, $slots, $viewerId, $viewerUsername ?? '']);
 }
 }
 if ($act === 'task_take') {
 $tid = (int)($_POST['task_id'] ?? 0);
 if ($tid > 0) {
 $st = $pdo->prepare("SELECT * FROM nm_task_board WHERE id=? AND status='active' LIMIT 1");
 $st->execute([$tid]);
 $task = $st->fetch(PDO::FETCH_ASSOC);
 if ($task && (int)$task['taken'] < (int)$task['slots']) {
 try {
 $pdo->prepare("INSERT INTO nm_task_takes (task_id, user_id) VALUES (?,?)")->execute([$tid, $uidSelf]);
 $pdo->prepare("UPDATE nm_task_board SET taken = taken + 1 WHERE id=?")->execute([$tid]);
 } catch (Throwable $e) {}
 }
 }
 }
}

if (isset($_POST['nm_admin_tool']) && (nm_admin_level($viewerBadge) >= 6 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem))) {
 $tool = (string)$_POST['nm_admin_tool'];
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_admin_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 body TEXT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'open',
 assignee_id INT UNSIGNED NULL,
 created_by INT UNSIGNED NULL,
 due_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_status (status)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_rep_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 from_user_id INT UNSIGNED NOT NULL,
 to_user_id INT UNSIGNED NOT NULL,
 amount INT NOT NULL,
 note VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_from (from_user_id), KEY idx_to (to_user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_points_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 amount INT NOT NULL,
 op VARCHAR(32) NOT NULL DEFAULT 'adjust',
 note VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_user (user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_offline_issues (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 kind VARCHAR(32) NOT NULL DEFAULT 'balance',
 amount DECIMAL(16,2) NOT NULL DEFAULT 0,
 note VARCHAR(255) NULL,
 admin_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_user (user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}

 if ($tool === 'task_create') {
 $title = trim((string)($_POST['task_title'] ?? ''));
 $body = trim((string)($_POST['task_body'] ?? ''));
 if ($title !== '') {
 $pdo->prepare("INSERT INTO nm_admin_tasks (title, body, created_by) VALUES (?,?,?)")->execute([$title, $body, $viewerId]);
 }
 }
 if ($tool === 'task_status') {
 $tid = (int)($_POST['task_id'] ?? 0);
 $st = (string)($_POST['task_status'] ?? 'open');
 if ($tid > 0) $pdo->prepare("UPDATE nm_admin_tasks SET status=? WHERE id=?")->execute([$st, $tid]);
 }
 if ($tool === 'offline_issue') {
 $raw = $_POST['target_user_id'] ?? '';
 $uid = function_exists('nm_resolve_user_id') ? nm_resolve_user_id($pdo, $raw) : (int)$raw;
 $amount = (float)($_POST['amount'] ?? 0);
 $note = trim((string)($_POST['note'] ?? 'Оффлайн выдача'));
 if ($uid > 0 && $amount != 0.0) {
 try {
 $pdo->prepare("UPDATE users SET balance = balance + ? WHERE id=?")->execute([$amount, $uid]);
 } catch (Throwable $e) {}
 try {
 $pdo->prepare("INSERT INTO nm_offline_issues (user_id, kind, amount, note, admin_id) VALUES (?,?,?,?,?)")
 ->execute([$uid, 'balance', $amount, $note, $viewerId]);
 } catch (Throwable $e) {}
 nm_admin_log($pdo, $viewerId, 'offline_issue', "uid={$uid} amount={$amount} {$note}", $uid);
 }
 }
 if ($tool === 'rep_exchange') {
 $from = function_exists('nm_resolve_user_id') ? nm_resolve_user_id($pdo, $_POST['from_user'] ?? '') : (int)($_POST['from_user'] ?? 0);
 $to = function_exists('nm_resolve_user_id') ? nm_resolve_user_id($pdo, $_POST['to_user'] ?? '') : (int)($_POST['to_user'] ?? 0);
 $amount = (int)($_POST['amount'] ?? 0);
 $note = trim((string)($_POST['note'] ?? ''));
 if ($from > 0 && $to > 0 && $amount > 0) {
 try {
 $pdo->exec("ALTER TABLE users ADD COLUMN reputation INT NOT NULL DEFAULT 0");
 } catch (Throwable $e) {}
 $pdo->prepare("UPDATE users SET reputation = GREATEST(0, reputation - ?) WHERE id=?")->execute([$amount, $from]);
 $pdo->prepare("UPDATE users SET reputation = reputation + ? WHERE id=?")->execute([$amount, $to]);
 $pdo->prepare("INSERT INTO nm_rep_ledger (from_user_id, to_user_id, amount, note, admin_id) VALUES (?,?,?,?,?)")
 ->execute([$from, $to, $amount, $note, $viewerId]);
 nm_admin_log($pdo, $viewerId, 'rep_exchange', "{$from}→{$to} +{$amount}", $to);
 }
 }
 if ($tool === 'points_exchange') {
 $uid = function_exists('nm_resolve_user_id') ? nm_resolve_user_id($pdo, $_POST['target_user_id'] ?? '') : (int)($_POST['target_user_id'] ?? 0);
 $amount = (int)($_POST['amount'] ?? 0);
 $note = trim((string)($_POST['note'] ?? ''));
 if ($uid > 0 && $amount != 0) {
 try { $pdo->exec("ALTER TABLE users ADD COLUMN points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 $pdo->prepare("UPDATE users SET points = GREATEST(0, points + ?) WHERE id=?")->execute([$amount, $uid]);
 $pdo->prepare("INSERT INTO nm_points_ledger (user_id, amount, op, note, admin_id) VALUES (?,?,?,?,?)")
 ->execute([$uid, $amount, $amount >= 0 ? 'add' : 'sub', $note, $viewerId]);
 nm_admin_log($pdo, $viewerId, 'points_exchange', "uid={$uid} {$amount}", $uid);
 }
 }
}

if (isset($_POST['nm_online_action'])) {
 $__lvlOk = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 7)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem)
 || (function_exists('nm_is_system_account') && nm_is_system_account($viewerUsername ?? '', $viewerBadge))
 || (function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsername ?? ''));
 if (!$__lvlOk) {
 nm_admin_deny('Контроль: нужен 7+ уровень');
 }
 if (function_exists('nm_online_ensure_tables')) {
 nm_online_ensure_tables($pdo);
 }
 $act = (string)($_POST['nm_online_action'] ?? '');
 $targetRaw = $_POST['target_user_id'] ?? ($_POST['target_public_id'] ?? '');
 $targetUid = function_exists('nm_resolve_user_id')
 ? nm_resolve_user_id($pdo, $targetRaw)
 : (int)$targetRaw;
 if ($act === 'set_day' && $targetUid > 0) {
 $day = (string)($_POST['day_date'] ?? date('Y-m-d'));
 $h = (int)($_POST['hours'] ?? 0);
 $m = (int)($_POST['minutes'] ?? 0);
 $sec = max(0, $h * 3600 + $m * 60);
 $tickets = function_exists('nm_tickets_count_for_staff_day')
 ? nm_tickets_count_for_staff_day($pdo, $targetUid, $day)
 : 0;
 nm_online_set_day($pdo, $targetUid, $day, $sec, $tickets, $viewerId);
 nm_admin_log($pdo, $viewerId, 'online_set', "online uid={$targetUid} {$day} {$sec}s tickets={$tickets}", $targetUid);
 }
 if ($act === 'reset_week' && $targetUid > 0) {
 [$ws, $we, $wk] = nm_online_week_bounds((string)($_POST['week_ref'] ?? date('Y-m-d')));
 nm_online_reset_week($pdo, $targetUid, $ws, $we);
 nm_admin_log($pdo, $viewerId, 'online_reset', "online reset uid={$targetUid} {$ws}..{$we}", $targetUid);
 }
 if ($act === 'sync_tickets' && $targetUid > 0) {
 [$ws, $we, $wk] = nm_online_week_bounds((string)($_POST['week_ref'] ?? date('Y-m-d')));
 if (function_exists('nm_online_sync_tickets_week')) {
 nm_online_sync_tickets_week($pdo, $targetUid, $ws, $we, $viewerId);
 }
 nm_admin_log($pdo, $viewerId, 'online_tickets_sync', "tickets sync uid={$targetUid}", $targetUid);
 }
 if ($act === 'apply_norm' && $targetUid > 0) {
 [$ws, $we, $wk] = nm_online_week_bounds((string)($_POST['week_ref'] ?? date('Y-m-d')));
 $days = nm_online_user_days($pdo, $targetUid, $ws, $we);
 $sum = 0;
 foreach ($days as $d) { $sum += (int)$d['online_seconds']; }
 $res = nm_online_apply_week_norm($pdo, $targetUid, $sum, $wk, $viewerId);
 nm_admin_log($pdo, $viewerId, 'online_norm', "norm check uid={$targetUid} sec={$sum} " . json_encode($res), $targetUid);
 }
 if ($act === 'issue_warn' && $targetUid > 0) {
 $reason = trim((string)($_POST['reason'] ?? 'Предупреждение'));
 if ($reason === '') $reason = 'Предупреждение';
 $res = nm_discipline_issue($pdo, $targetUid, 'warn', $reason, $viewerId, null);
 nm_admin_log($pdo, $viewerId, 'discipline_warn', "warn uid={$targetUid}: {$reason} " . json_encode($res), $targetUid);
 if (function_exists('nm_staff_change_log_add')) {
 nm_staff_change_log_add($pdo, $targetUid, 'discipline', 'Предупреждение +1', $reason, null, 'warn', (int)$viewerId, (string)($viewerUsername ?? ''));
 }
 if (!empty($_POST['return_to']) && preg_match('#^/root/admin/staff_issue#', (string)$_POST['return_to'])) {
 header('Location: ' . (string)$_POST['return_to'] . (str_contains((string)$_POST['return_to'], '?') ? '&' : '?') . 'ok=warn');
 exit;
 }
 }
 if ($act === 'issue_reprimand' && $targetUid > 0) {
 $reason = trim((string)($_POST['reason'] ?? 'Выговор'));
 if ($reason === '') $reason = 'Выговор';
 $res = nm_discipline_issue($pdo, $targetUid, 'reprimand', $reason, $viewerId, null);
 nm_admin_log($pdo, $viewerId, 'discipline_rep', "reprimand uid={$targetUid}: {$reason} " . json_encode($res), $targetUid);
 if (function_exists('nm_staff_change_log_add')) {
 nm_staff_change_log_add($pdo, $targetUid, 'discipline', 'Выговор +1', $reason, null, 'reprimand', (int)$viewerId, (string)($viewerUsername ?? ''));
 }
 if (!empty($_POST['return_to']) && preg_match('#^/root/admin/staff_issue#', (string)$_POST['return_to'])) {
 header('Location: ' . (string)$_POST['return_to'] . (str_contains((string)$_POST['return_to'], '?') ? '&' : '?') . 'ok=rep');
 exit;
 }
 }
 if ($act === 'remove_warn' && $targetUid > 0 && function_exists('nm_discipline_remove_last')) {
 nm_discipline_remove_last($pdo, $targetUid, 'warn');
 nm_admin_log($pdo, $viewerId, 'discipline_warn_rm', "remove warn uid={$targetUid}", $targetUid);
 }
 if ($act === 'remove_reprimand' && $targetUid > 0 && function_exists('nm_discipline_remove_last')) {
 nm_discipline_remove_last($pdo, $targetUid, 'reprimand');
 nm_admin_log($pdo, $viewerId, 'discipline_rep_rm', "remove rep uid={$targetUid}", $targetUid);
 }
 if ($act === 'remove_row') {
 $rowId = (int)($_POST['discipline_id'] ?? 0);
 if ($rowId > 0 && function_exists('nm_discipline_remove_id')) {
 nm_discipline_remove_id($pdo, $rowId);
 nm_admin_log($pdo, $viewerId, 'discipline_rm', "remove row #{$rowId}", null);
 }
 }
}

if ($section === 'users' && isset($_POST['mass_action']) && $perm['mass_actions']) {
 $ids = array_map('intval', (array)($_POST['user_ids'] ?? []));
 $ids = array_filter($ids, fn($i) => $i > 0 && $i !== $viewerId);
 $action = (string)$_POST['mass_action'];
 $done = 0;
 if (!empty($ids)) {
 try {
 $pdo->beginTransaction();
 foreach ($ids as $uid) {
 if ($action === 'block') {
 nm_ban_user($pdo, $uid, $viewerId, '[Массовая блокировка]', null, 0);
 nm_notify_user($pdo, $uid, 'danger', 'Аккаунт заблокирован', 'Аккаунт был заблокирован администрацией.');
 } elseif ($action === 'unblock') {
 nm_unban_user($pdo, $uid);
 nm_notify_user($pdo, $uid, 'success', 'Аккаунт разблокирован', 'Ваш аккаунт был разблокирован.');
 } elseif ($action === 'premium_clear') {
 $pdo->prepare('UPDATE users SET premium_role = "" WHERE id = ?')->execute([$uid]);
 } elseif ($action === 'balance_zero') {
 $pdo->prepare('UPDATE users SET balance = 0 WHERE id = ?')->execute([$uid]);
 nm_log_user_finance($pdo, $uid, 'Баланс обнулён (массовая операция админа)', ['admin_id' => $viewerId, 'mode' => 'zero']);
 }
 $done++;
 }
 nm_admin_log($pdo, $viewerId, 'mass_' . $action, 'Массовая операция над ' . $done . ' пользователями');
 $pdo->commit();
 $redirectTo = '/root/admin/users?ok=mass_done';
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 $redirectTo = '/root/admin/users?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if ($section === 'items' && isset($_POST['item_id']) && $perm['items_edit']) {
 $iid = (int)$_POST['item_id'];
 $action = (string)($_POST['item_action'] ?? '');
 if ($iid > 0 && in_array($action, ['hide','activate','delete'], true)) {
 try {
 if ($action === 'delete') {
 $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$iid]);
 } else {
 $status = $action === 'hide' ? 'hidden' : 'active';
 $pdo->prepare('UPDATE items SET status = ? WHERE id = ?')->execute([$status, $iid]);
 }
 nm_admin_log($pdo, $viewerId, 'item_' . $action, 'Товар #' . $iid, $iid);
 $redirectTo = '/root/admin/items?ok=item';
 } catch (Throwable $e) { $redirectTo = '/root/admin/items?err=item'; }
 }
 }

 
 if ($section === 'items' && isset($_POST['mass_item_action']) && $perm['mass_actions']) {
 $ids = array_map('intval', (array)($_POST['item_ids'] ?? []));
 $ids = array_filter($ids, fn($i) => $i > 0);
 $action = (string)$_POST['mass_item_action'];
 if (!empty($ids)) {
 try {
 $in = implode(',', array_fill(0, count($ids), '?'));
 if ($action === 'hide') {
 $pdo->prepare("UPDATE items SET status = 'hidden' WHERE id IN ($in)")->execute($ids);
 } elseif ($action === 'activate') {
 $pdo->prepare("UPDATE items SET status = 'active' WHERE id IN ($in)")->execute($ids);
 } elseif ($action === 'delete') {
 $pdo->prepare("DELETE FROM items WHERE id IN ($in)")->execute($ids);
 }
 nm_admin_log($pdo, $viewerId, 'mass_item_' . $action, 'Товары: ' . count($ids) . ' шт.');
 $redirectTo = '/root/admin/items?ok=mass_done';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/items?err=item&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if ($section === 'moderation' && isset($_POST['item_id'], $_POST['item_status']) && $perm['items_moderate']) {
 $iid = (int)$_POST['item_id'];
 $st = (string)$_POST['item_status'];
 $allowed = ['active','pending','hidden','rejected'];
 if ($iid > 0 && in_array($st, $allowed, true)) {
 try {
 $pdo->prepare('UPDATE items SET status = ? WHERE id = ?')->execute([$st, $iid]);
 nm_admin_log($pdo, $viewerId, 'item_moderation', 'Товар #' . $iid . ' → ' . $st, $iid);
 
 $stmt = $pdo->prepare('SELECT seller_id, title FROM items WHERE id = ? LIMIT 1');
 $stmt->execute([$iid]);
 $it = $stmt->fetch();
 if ($it && !empty($it['seller_id'])) {
 $titles = [
 'active' => ['success', 'Товар одобрен', 'Ваш товар «' . $it['title'] . '» прошёл модерацию и опубликован.'],
 'rejected' => ['danger', 'Товар отклонён', 'Товар «' . $it['title'] . '» отклонён модерацией.'],
 'hidden' => ['warning', 'Товар скрыт', 'Товар «' . $it['title'] . '» был скрыт модератором.'],
 ];
 if (isset($titles[$st])) {
 nm_notify_user($pdo, (int)$it['seller_id'], $titles[$st][0], $titles[$st][1], $titles[$st][2]);
 }
 }
 $redirectTo = '/root/admin/moderation?tab=items&ok=item_mod';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=items&err=item_mod';
 }
 }
 }

 
 if ($section === 'moderation' && isset($_POST['category_action']) && $perm['categories_manage']) {
 $act = (string)$_POST['category_action'];

 if ($act === 'create') {
 $name = trim((string)($_POST['cat_name'] ?? ''));
 $slug = trim((string)($_POST['cat_slug'] ?? ''));
 if ($name !== '') {
 try {
 if ($slug === '') {
 $slug = preg_replace('~[^a-z0-9]+~i', '-', mb_strtolower($name, 'UTF-8'));
 $slug = trim((string)$slug, '-');
 }
 $pdo->prepare('INSERT INTO item_categories (name, slug, is_active, sort_order, created_at) VALUES (?, ?, 1, 0, NOW())')
 ->execute([$name, $slug]);
 nm_admin_log($pdo, $viewerId, 'category_create', 'Категория ' . $name);
 $redirectTo = '/root/admin/moderation?tab=categories&ok=cat_created';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat&dbg=' . urlencode($e->getMessage());
 }
 } else {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat';
 }
 }

 if ($act === 'toggle') {
 $cid = (int)($_POST['cat_id'] ?? 0);
 if ($cid > 0) {
 try {
 $pdo->prepare('UPDATE item_categories SET is_active = 1 - is_active WHERE id = ?')->execute([$cid]);
 nm_admin_log($pdo, $viewerId, 'category_toggle', 'Категория #' . $cid);
 $redirectTo = '/root/admin/moderation?tab=categories&ok=cat_saved';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat';
 }
 }
 }

 if ($act === 'rename') {
 $cid = (int)($_POST['cat_id'] ?? 0);
 $name = trim((string)($_POST['cat_name'] ?? ''));
 if ($cid > 0 && $name !== '') {
 try {
 $pdo->prepare('UPDATE item_categories SET name = ? WHERE id = ?')->execute([$name, $cid]);
 nm_admin_log($pdo, $viewerId, 'category_rename', 'Категория #' . $cid . ' → ' . $name);
 $redirectTo = '/root/admin/moderation?tab=categories&ok=cat_saved';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat';
 }
 }
 }

 if ($act === 'rename_in_items') {
 $old = trim((string)($_POST['old_name'] ?? ''));
 $new = trim((string)($_POST['new_name'] ?? ''));
 if ($old !== '' && $new !== '') {
 try {
 $pdo->prepare('UPDATE items SET category = ? WHERE category = ?')->execute([$new, $old]);
 nm_admin_log($pdo, $viewerId, 'category_rename_items', $old . ' → ' . $new);
 $redirectTo = '/root/admin/moderation?tab=categories&ok=cat_saved';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat';
 }
 }
 }

 if ($act === 'hide_in_items') {
 $name = trim((string)($_POST['cat_name'] ?? ''));
 if ($name !== '') {
 try {
 $pdo->prepare('UPDATE items SET status = "hidden" WHERE category = ?')->execute([$name]);
 nm_admin_log($pdo, $viewerId, 'category_hide_items', 'Скрыты товары категории ' . $name);
 $redirectTo = '/root/admin/moderation?tab=categories&ok=cat_saved';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/moderation?tab=categories&err=cat';
 }
 }
 }
 }

 
 if ($section === 'withdrawals' && isset($_POST['withdrawal_id']) && $perm['withdrawals_process']) {
 $wid = (int)$_POST['withdrawal_id'];
 $action = (string)($_POST['withdrawal_action'] ?? '');
 if ($wid > 0 && in_array($action, ['approve','reject'], true)) {
 try {
 $stmt = $pdo->prepare('SELECT user_id, amount FROM withdrawals WHERE id = ? LIMIT 1');
 $stmt->execute([$wid]);
 $w = $stmt->fetch();
 $newStatus = $action === 'approve' ? 'completed' : 'rejected';
 $pdo->prepare('UPDATE withdrawals SET status = ?, processed_at = NOW(), processed_by = ? WHERE id = ?')
 ->execute([$newStatus, $viewerId, $wid]);
 nm_admin_log($pdo, $viewerId, 'withdrawal_' . $action, 'Заявка #' . $wid, $wid);
 if ($w && !empty($w['user_id'])) {
 if ($action === 'approve') {
 nm_notify_user($pdo, (int)$w['user_id'], 'success', 'Вывод одобрен',
 'Заявка на вывод ' . number_format((float)$w['amount'], 2, '.', ' ') . ' ₽ одобрена. Средства зачислены.');
 } else {
 
 $pdo->prepare('UPDATE users SET balance = balance + ? WHERE id = ?')->execute([(float)$w['amount'], (int)$w['user_id']]);
 nm_notify_user($pdo, (int)$w['user_id'], 'danger', 'Вывод отклонён',
 'Заявка на вывод ' . number_format((float)$w['amount'], 2, '.', ' ') . ' ₽ отклонена. Средства возвращены на баланс.');
 }
 }
 $redirectTo = '/root/admin/withdrawals?ok=processed';
 } catch (Throwable $e) { $redirectTo = '/root/admin/withdrawals?err=processed'; }
 }
 }

 
 if ($section === 'promocodes' && $perm['promocodes_manage']) {
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS promocodes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(64) NOT NULL,
 discount_type VARCHAR(16) NOT NULL DEFAULT 'percent',
 discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
 max_uses INT UNSIGNED NULL,
 used_count INT UNSIGNED NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_promo_code (code)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 } catch (Throwable $e) {}
 if (isset($_POST['promo_code'], $_POST['promo_value'])) {
 $code = strtoupper(trim((string)$_POST['promo_code']));
 $type = (string)($_POST['promo_type'] ?? 'percent');
 $value = (float)$_POST['promo_value'];
 $maxUses = ($_POST['promo_max_uses'] ?? '') !== '' ? (int)$_POST['promo_max_uses'] : null;
 if ($code !== '' && $value > 0) {
 try {
 $pdo->prepare('INSERT INTO promocodes (code, discount_type, discount_value, max_uses, is_active, created_at) VALUES (?, ?, ?, ?, 1, NOW())')
 ->execute([$code, $type, $value, $maxUses]);
 nm_admin_log($pdo, $viewerId, 'promo_create', 'Промокод ' . $code);
 $redirectTo = '/root/admin/promocodes?ok=promo';
 } catch (Throwable $e) { $redirectTo = '/root/admin/promocodes?err=promo'; }
 }
 }
 if (isset($_POST['promo_toggle'])) {
 try {
 $pdo->prepare('UPDATE promocodes SET is_active = 1 - is_active WHERE id = ?')->execute([(int)$_POST['promo_toggle']]);
 $redirectTo = '/root/admin/promocodes?ok=promo';
 } catch (Throwable $e) { $redirectTo = '/root/admin/promocodes?err=promo'; }
 }
 if (isset($_POST['promo_delete'])) {
 try {
 $pdo->prepare('DELETE FROM promocodes WHERE id = ?')->execute([(int)$_POST['promo_delete']]);
 $redirectTo = '/root/admin/promocodes?ok=promo';
 } catch (Throwable $e) { $redirectTo = '/root/admin/promocodes?err=promo'; }
 }
 }

 
 if ($section === 'recruiting' && $entityId !== null) {
 if (isset($_POST['take_review']) && ($perm['recruiting_take'] ?? false)) {
 try {
 $pdo->beginTransaction();
 $stmt = $pdo->prepare('SELECT status, taken_by FROM job_applications WHERE id = ? FOR UPDATE');
 $stmt->execute([$entityId]);
 $app = $stmt->fetch();
 if ($app && $app['status'] === 'pending' && empty($app['taken_by'])) {
 $pdo->prepare('UPDATE job_applications SET status = "review", taken_by = ?, taken_at = NOW()
 WHERE id = ? AND status = "pending" AND taken_by IS NULL')
 ->execute([$viewerId, $entityId]);
 nm_admin_log($pdo, $viewerId, 'recruiting_take', 'Заявка #' . $entityId . ' взята на рассмотрение', $entityId);
 $pdo->commit();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?ok=review';
 } else {
 $pdo->rollBack();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=taken';
 }
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=processed';
 }
 }

 if (isset($_POST['set_recruit_status']) && (($perm['recruiting_decide'] ?? false) || ($perm['recruiting_take'] ?? false))) {
 $newStatus = trim((string)($_POST['recruit_status'] ?? ''));
 $note = trim((string)($_POST['admin_note'] ?? ''));
 $allowed = array_keys(nm_recruit_statuses());
 if (!in_array($newStatus, $allowed, true)) {
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=status';
 } else {
 try {
 $pdo->beginTransaction();
 $stmt = $pdo->prepare('SELECT * FROM job_applications WHERE id = ? FOR UPDATE');
 $stmt->execute([$entityId]);
 $app = $stmt->fetch(PDO::FETCH_ASSOC);
 if (!$app) {
 $pdo->rollBack();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=processed';
 } else {
 $oldStatus = (string)($app['status'] ?? 'pending');
 
 $needDecide = nm_recruit_is_terminal($newStatus) || nm_recruit_is_terminal($oldStatus);
 if ($needDecide && empty($perm['recruiting_decide']) && empty($GLOBALS['nm_admin_full_access'])) {
 $pdo->rollBack();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=processed';
 } else {
 $takenBy = $app['taken_by'] ?? null;
 if (empty($takenBy) && $newStatus !== 'pending') {
 $takenBy = $viewerId;
 }
 $processedAtSql = nm_recruit_is_terminal($newStatus) ? 'processed_at = NOW()' : 'processed_at = processed_at';
 $pdo->prepare(
 "UPDATE job_applications SET status = ?, taken_by = COALESCE(taken_by, ?), taken_at = COALESCE(taken_at, NOW()), admin_note = ?, $processedAtSql WHERE id = ?"
 )->execute([
 $newStatus,
 $viewerId,
 $note !== '' ? $note : ($app['admin_note'] ?? null),
 $entityId,
 ]);

 
 if ($newStatus === 'approved' && $oldStatus !== 'approved') {
 $newRole = mb_strtolower((string)($app['desired_role'] ?? ''), 'UTF-8');
 if ($newRole !== '' && function_exists('nm_roles_extended') && isset(nm_roles_extended()[$newRole])) {
 $stmtTb = $pdo->prepare('SELECT badge FROM users WHERE id = ? LIMIT 1');
 $stmtTb->execute([(int)$app['user_id']]);
 $tbNow = mb_strtolower((string)$stmtTb->fetchColumn(), 'UTF-8') ?: 'user';
 if (function_exists('nm_can_assign_role')) {
 [$okRole,] = nm_can_assign_role($viewerBadge, $tbNow, $newRole, $viewerId, (int)$app['user_id']);
 if ($okRole) {
 $pdo->prepare('UPDATE users SET badge = ? WHERE id = ?')->execute([$newRole, (int)$app['user_id']]);
 }
 }
 }
 if (function_exists('nm_send_job_decision_email')) {
 nm_send_job_decision_email($pdo, $app, 'approved');
 }
 if (function_exists('nm_notify_user')) {
 nm_notify_user($pdo, (int)$app['user_id'], 'success', 'Заявка одобрена',
 'Ваша заявка на должность «' . ($app['job_title'] ?? '') . '» одобрена! Добро пожаловать в команду.');
 }
 }

 
 if ($newStatus === 'rejected' && $oldStatus !== 'rejected') {
 if (function_exists('nm_send_job_decision_email')) {
 nm_send_job_decision_email($pdo, $app, 'rejected', $note);
 }
 if (function_exists('nm_notify_user')) {
 nm_notify_user($pdo, (int)$app['user_id'], 'warning', 'Заявка отклонена',
 'К сожалению, ваша заявка на «' . ($app['job_title'] ?? '') . '» отклонена.' . ($note !== '' ? ' Причина: ' . $note : ''));
 }
 }

 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'recruiting_status',
 'Заявка #' . $entityId . ': ' . $oldStatus . ' → ' . $newStatus, $entityId);
 }
 $pdo->commit();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?ok=status';
 }
 }
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 $redirectTo = '/root/admin/recruiting/' . $entityId . '?err=processed';
 }
 }
 }
 }

 
 if ($section === 'verification' && ($perm['verification_manage'] ?? false) && isset($_POST['verif_action'], $_POST['verif_id'])) {
 $vid = (int)$_POST['verif_id'];
 $vact = (string)$_POST['verif_action'];
 $vnote = trim((string)($_POST['admin_note'] ?? ''));
 if ($vid > 0 && in_array($vact, ['approve', 'reject'], true)) {
 try {
 $st = $pdo->prepare('SELECT * FROM verification_requests WHERE id = ? LIMIT 1');
 $st->execute([$vid]);
 $vr = $st->fetch(PDO::FETCH_ASSOC);
 if ($vr && (string)($vr['status'] ?? '') === 'pending') {
 $newSt = $vact === 'approve' ? 'approved' : 'rejected';
 try {
 $pdo->prepare(
 'UPDATE verification_requests SET status = ?, admin_comment = ?, processed_at = NOW(), processed_by = ? WHERE id = ?'
 )->execute([$newSt, $vnote !== '' ? $vnote : null, $viewerId, $vid]);
 } catch (Throwable $e) {
 $pdo->prepare(
 'UPDATE verification_requests SET status = ? WHERE id = ?'
 )->execute([$newSt, $vid]);
 }
 
 if ($vact === 'approve') {
 $type = (string)($vr['type'] ?? '');
 $levelMap = [
 'personal' => 1,
 'business' => 2,
 'media_partner' => 3,
 'cyber_defender' => 11,
 'null_fest' => 12,
 'early_supporter' => 13,
 ];
 $lvl = $levelMap[$type] ?? 0;
 if ($lvl > 0) {
 try {
 $pdo->prepare(
 'INSERT INTO user_verifications (user_id, level, created_at) VALUES (?, ?, NOW())'
 )->execute([(int)$vr['user_id'], $lvl]);
 } catch (Throwable $e) {
 try {
 $pdo->prepare(
 'INSERT INTO user_verifications (user_id, `level`) VALUES (?, ?)'
 )->execute([(int)$vr['user_id'], $lvl]);
 } catch (Throwable $e2) {}
 }
 }
 }
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'verification_' . $vact, 'Верификация #' . $vid . ' → ' . $newSt, $vid);
 }
 $redirectTo = '/root/admin/verification?ok=' . $vact;
 } else {
 $redirectTo = '/root/admin/verification?err=processed';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/verification?err=db';
 }
 }
 }

 
 if ($section === 'moderation' && isset($_POST['report_id'], $_POST['report_status']) && ($perm['reports_manage'] ?? false)) {
 $rid = (int)$_POST['report_id'];
 $rs = (string)$_POST['report_status'];
 $note = trim((string)($_POST['admin_note'] ?? ''));
 $banUser = !empty($_POST['ban_user']);
 $banDays = max(0, (int)($_POST['ban_days'] ?? 0));

 if ($rid > 0 && in_array($rs, ['approved','rejected'], true)) {
 try {
 $pdo->beginTransaction();

 $stmt = $pdo->prepare('SELECT * FROM reports WHERE id = ? LIMIT 1 FOR UPDATE');
 $stmt->execute([$rid]);
 $report = $stmt->fetch();

 if ($report) {
 $pdo->prepare('UPDATE reports SET status = ?, admin_note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?')
 ->execute([$rs, $note, $viewerId, $rid]);

 if ($rs === 'approved' && $banUser && !empty($report['reported_id'])) {
 $reportedId = (int)$report['reported_id'];
 $reasonLabel = nm_report_reason_label((string)$report['reason']);
 $msgText = trim((string)($report['message_text'] ?? ''));
 $msgText = mb_substr($msgText, 0, 300, 'UTF-8');

 $banReasonParts = [];
 $banReasonParts[] = 'Причина: ' . $reasonLabel;
 if ($msgText !== '') $banReasonParts[] = 'Сообщение: «' . $msgText . '»';
 if ($note !== '') $banReasonParts[] = 'Комментарий модератора: ' . $note;
 $banReasonParts[] = 'Жалоба #' . $rid;

 $banReason = implode("\n", $banReasonParts);

 $stmt = $pdo->prepare('SELECT badge FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([$reportedId]);
 $targetBadge = mb_strtolower((string)$stmt->fetchColumn(), 'UTF-8');
 $protected = ['spec_admin','deputy_spec_admin','gen_dir','acting_gen_dir','board_of_directors','tech_admin'];

 if (!in_array($targetBadge, $protected, true)) {
 nm_ban_user($pdo, $reportedId, $viewerId, $banReason, $rid, $banDays);
 nm_admin_log($pdo, $viewerId, 'user_ban',
 'Бан #' . $reportedId . ' по жалобе #' . $rid .
 ($banDays > 0 ? ' на ' . $banDays . ' дн.' : ' навсегда'),
 $reportedId);
 nm_notify_user($pdo, $reportedId, 'danger', 'Аккаунт заблокирован', $banReason);
 }
 }

 nm_admin_log($pdo, $viewerId, 'report_' . $rs, 'Жалоба #' . $rid, $rid);
 }

 $pdo->commit();
 $redirectTo = '/root/admin/moderation?tab=reports&ok=report';
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 error_log('moderation error: ' . $e->getMessage());
 $redirectTo = '/root/admin/moderation?tab=reports&err=processed&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if ($section === 'promotions' && ($perm['promotions_manage'] ?? false)) {
 nm_career_ensure_tables($pdo);

 
 if (isset($_POST['career_points_action'])) {
 $uid = (int)($_POST['career_user_id'] ?? 0);
 $delta = (int)($_POST['career_points_delta'] ?? 0);
 $reason = trim((string)($_POST['career_points_reason'] ?? ''));
 if ($uid > 0 && $delta !== 0) {
 try {
 nm_career_add_points($pdo, $uid, $delta, $reason !== '' ? $reason : 'Корректировка баллов', $viewerId);
 nm_admin_log($pdo, $viewerId, 'career_points', ($delta > 0 ? '+' : '') . $delta . ' баллов user #' . $uid, $uid);
 $redirectTo = '/root/admin/promotions/' . $uid . '?ok=career_points';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if (isset($_POST['career_set_since'])) {
 $uid = (int)($_POST['career_user_id'] ?? 0);
 $since = trim((string)($_POST['career_staff_since'] ?? ''));
 if ($uid > 0 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
 try {
 $pdo->prepare(
 'INSERT INTO staff_career (user_id, points, staff_since, updated_at, updated_by)
 VALUES (?, 0, ?, NOW(), ?)
 ON DUPLICATE KEY UPDATE staff_since = VALUES(staff_since), updated_at = NOW(), updated_by = VALUES(updated_by)'
 )->execute([$uid, $since, $viewerId]);
 nm_admin_log($pdo, $viewerId, 'career_since', 'Выслуга user #' . $uid . ' с ' . $since, $uid);
 $redirectTo = '/root/admin/promotions/' . $uid . '?ok=career_since';
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if (isset($_POST['career_start_promo'])) {
 $uid = (int)($_POST['career_user_id'] ?? 0);
 if ($uid > 0) {
 try {
 $st = $pdo->prepare('SELECT id, badge, created_at, username FROM users WHERE id = ? LIMIT 1');
 $st->execute([$uid]);
 $tu = $st->fetch(PDO::FETCH_ASSOC);
 if (!$tu) {
 $redirectTo = '/root/admin/promotions?err=not_found';
 } else {
 $curBadge = mb_strtolower((string)$tu['badge'], 'UTF-8');
 $info = nm_career_find_step($curBadge);
 if (!$info || empty($info['next'])) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode('Нет следующего ранга в лестнице (или уже максимум)');
 } elseif (!nm_career_max_allowed((string)$info['next']['badge'])) {
 $redirectTo = '/root/admin/promotions?err=perm&dbg=' . urlencode('Выше руководителя отдела - только вручную топ-ролями');
 } else {
 $career = nm_career_get($pdo, $uid, (string)($tu['created_at'] ?? null));
 $next = $info['next'];
 $needPts = (int)$next['points'];
 $needDays = (int)$next['days'];
 if ($career['points'] < $needPts || $career['days'] < $needDays) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode(
 'Недостаточно баллов/выслуги: нужно ' . $needPts . ' б. и ' . $needDays . ' дн.'
 );
 } else {
 
 $stP = $pdo->prepare(
 "SELECT id FROM career_promotions WHERE user_id = ? AND status IN ('pending','awaiting_head','awaiting_director') LIMIT 1"
 );
 $stP->execute([$uid]);
 if ($stP->fetchColumn()) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode('Уже есть активная заявка на повышение');
 } else {
 $needHead = !empty($next['need_head']);
 $needDir = !empty($next['need_dir']) || nm_career_is_deputy_badge($next['badge']) || nm_career_is_head_badge($next['badge']);
 
 if (nm_career_is_deputy_badge($next['badge'])) {
 $needHead = true;
 $needDir = true;
 }
 if (nm_career_is_head_badge($next['badge'])) {
 $needHead = false;
 $needDir = true;
 }
 $status = 'pending';
 if ($needHead) $status = 'awaiting_head';
 elseif ($needDir) $status = 'awaiting_director';

 $pdo->prepare(
 'INSERT INTO career_promotions
 (user_id, from_badge, to_badge, status, points_at, days_at,
 requires_head, requires_director, created_by, created_at)
 VALUES (?,?,?,?,?,?,?,?,?,NOW())'
 )->execute([
 $uid,
 $curBadge,
 $next['badge'],
 $status,
 $career['points'],
 $career['days'],
 $needHead ? 1 : 0,
 $needDir ? 1 : 0,
 $viewerId,
 ]);
 $promoId = (int)$pdo->lastInsertId();

 
 if ($status === 'pending' && !$needHead && !$needDir) {
 [$okRole, $roleErr] = nm_can_assign_role(
 $viewerBadge, $curBadge, $next['badge'], $viewerId, $uid
 );
 if ($okRole) {
 $pdo->prepare('UPDATE users SET badge = ? WHERE id = ?')->execute([$next['badge'], $uid]);
 $pdo->prepare(
 "UPDATE career_promotions SET status = 'approved', processed_at = NOW() WHERE id = ?"
 )->execute([$promoId]);
 nm_notify_user(
 $pdo, $uid, 'success', 'Повышение!',
 'Вы повышены до «' . (function_exists('nm_role_label') ? nm_role_label($next['badge']) : $next['badge']) . '».'
 );
 } else {
 $pdo->prepare(
 "UPDATE career_promotions SET status = 'blocked', admin_note = ?, processed_at = NOW() WHERE id = ?"
 )->execute([$roleErr, $promoId]);
 }
 } else {
 nm_notify_user(
 $pdo, $uid, 'info', 'Заявка на повышение',
 'Запущена процедура повышения до «' . (function_exists('nm_role_label') ? nm_role_label($next['badge']) : $next['badge']) . '». Ожидайте одобрений.'
 );
 }
 nm_admin_log($pdo, $viewerId, 'career_start', 'Повышение #' . $promoId . ' → ' . $next['badge'], $uid);
 $redirectTo = '/root/admin/promotions/' . $uid . '?ok=career_started';
 }
 }
 }
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }
 }

 
 if (isset($_POST['career_approve_head'])) {
 $pid = (int)$_POST['career_approve_head'];
 try {
 $st = $pdo->prepare('SELECT * FROM career_promotions WHERE id = ? LIMIT 1');
 $st->execute([$pid]);
 $pr = $st->fetch(PDO::FETCH_ASSOC);
 if ($pr && in_array((string)$pr['status'], ['awaiting_head','pending'], true) && !empty($pr['requires_head'])) {
 $info = nm_career_find_step((string)$pr['from_badge']);
 $dept = $info['dept'] ?? '';
 if (!nm_career_can_approve_as_head($viewerBadge, $dept) && empty($GLOBALS['nm_admin_full_access'])) {
 $redirectTo = '/root/admin/promotions?err=perm&dbg=' . urlencode('Нужно одобрение руководителя этого отдела');
 } else {
 $pdo->prepare(
 'UPDATE career_promotions SET head_approved_by = ?, head_approved_at = NOW(),
 status = IF(requires_director = 1, \'awaiting_director\', \'ready\') WHERE id = ?'
 )->execute([$viewerId, $pid]);
 
 $st2 = $pdo->prepare('SELECT * FROM career_promotions WHERE id = ? LIMIT 1');
 $st2->execute([$pid]);
 $pr2 = $st2->fetch(PDO::FETCH_ASSOC) ?: $pr;
 if ($pr2 && (int)($pr2['requires_director'] ?? 1) === 0) {
 $toB = (string)$pr2['to_badge'];
 $fromB = (string)$pr2['from_badge'];
 $uid = (int)$pr2['user_id'];
 [$okRole, $roleErr] = nm_can_assign_role($viewerBadge, $fromB, $toB, $viewerId, $uid);
 if ($okRole || !empty($GLOBALS['nm_admin_full_access'])) {
 $pdo->prepare('UPDATE users SET badge = ? WHERE id = ?')->execute([$toB, $uid]);
 $pdo->prepare(
 "UPDATE career_promotions SET status='approved', processed_at=NOW() WHERE id=?"
 )->execute([$pid]);
 nm_notify_user($pdo, $uid, 'success', 'Повышение!', 'Роль обновлена: ' . (function_exists('nm_role_label') ? nm_role_label($toB) : $toB));
 }
 }
 nm_admin_log($pdo, $viewerId, 'career_head_ok', 'Одобрение рук. заявки #' . $pid, (int)$pr['user_id']);
 $redirectTo = '/root/admin/promotions/' . (int)$pr['user_id'] . '?ok=career_head';
 }
 } else {
 $redirectTo = '/root/admin/promotions?err=processed';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }

 
 if (isset($_POST['career_approve_director'])) {
 $pid = (int)$_POST['career_approve_director'];
 try {
 $st = $pdo->prepare('SELECT * FROM career_promotions WHERE id = ? LIMIT 1');
 $st->execute([$pid]);
 $pr = $st->fetch(PDO::FETCH_ASSOC);
 if ($pr && in_array((string)$pr['status'], ['awaiting_director','ready'], true)) {
 if (!nm_career_can_approve_as_director($viewerBadge) && empty($GLOBALS['nm_admin_full_access'])) {
 $redirectTo = '/root/admin/promotions?err=perm&dbg=' . urlencode('Нужно одобрение директора / топ-руководства');
 } else {
 
 if (!empty($pr['requires_head']) && empty($pr['head_approved_by'])) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode('Сначала нужно одобрение руководителя отдела');
 } else {
 $toB = (string)$pr['to_badge'];
 $fromB = (string)$pr['from_badge'];
 $uid = (int)$pr['user_id'];
 if (!nm_career_max_allowed($toB)) {
 $redirectTo = '/root/admin/promotions?err=perm';
 } else {
 [$okRole, $roleErr] = nm_can_assign_role($viewerBadge, $fromB, $toB, $viewerId, $uid);
 if (!$okRole && empty($GLOBALS['nm_admin_full_access'])) {
 $redirectTo = '/root/admin/promotions?err=perm&dbg=' . urlencode($roleErr);
 } else {
 $pdo->prepare('UPDATE users SET badge = ? WHERE id = ?')->execute([$toB, $uid]);
 $pdo->prepare(
 "UPDATE career_promotions SET status='approved', director_approved_by=?, director_approved_at=NOW(), processed_at=NOW() WHERE id=?"
 )->execute([$viewerId, $pid]);
 nm_notify_user(
 $pdo, $uid, 'success', 'Повышение утверждено',
 'Вы повышены до «' . (function_exists('nm_role_label') ? nm_role_label($toB) : $toB) . '».'
 );
 nm_admin_log($pdo, $viewerId, 'career_dir_ok', 'Директор одобрил #' . $pid . ' → ' . $toB, $uid);
 $redirectTo = '/root/admin/promotions/' . $uid . '?ok=career_approved';
 }
 }
 }
 }
 } else {
 $redirectTo = '/root/admin/promotions?err=processed';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }

 
 if (isset($_POST['career_reject_id'])) {
 $pid = (int)$_POST['career_reject_id'];
 $note = trim((string)($_POST['admin_note'] ?? ''));
 try {
 $st = $pdo->prepare('SELECT * FROM career_promotions WHERE id = ? LIMIT 1');
 $st->execute([$pid]);
 $pr = $st->fetch(PDO::FETCH_ASSOC);
 if ($pr && !in_array((string)$pr['status'], ['approved','rejected'], true)) {
 $pdo->prepare(
 "UPDATE career_promotions SET status='rejected', admin_note=?, processed_at=NOW() WHERE id=?"
 )->execute([$note !== '' ? $note : null, $pid]);
 nm_notify_user(
 $pdo, (int)$pr['user_id'], 'warning', 'Повышение отклонено',
 'Заявка на повышение отклонена.' . ($note !== '' ? ' Причина: ' . $note : '')
 );
 nm_admin_log($pdo, $viewerId, 'career_reject', 'Отклонена заявка #' . $pid, (int)$pr['user_id']);
 $redirectTo = '/root/admin/promotions/' . (int)$pr['user_id'] . '?ok=career_rejected';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/promotions?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }

 
 if (isset($_POST['promotion_id'], $_POST['promotion_status'])) {
 $pid = (int)$_POST['promotion_id'];
 $ps = (string)$_POST['promotion_status'];
 $note = trim((string)($_POST['admin_note'] ?? ''));
 if ($pid > 0 && in_array($ps, ['approved','rejected'], true)) {
 try {
 $stmt = $pdo->prepare('SELECT * FROM promotions WHERE id = ? LIMIT 1');
 $stmt->execute([$pid]);
 $pr = $stmt->fetch();
 if ($pr) {
 $pdo->prepare('UPDATE promotions SET status = ?, admin_note = ?, processed_at = NOW() WHERE id = ?')
 ->execute([$ps, $note, $pid]);
 if ($ps === 'approved') {
 $newRole = mb_strtolower((string)$pr['desired_role'], 'UTF-8');
 if (nm_career_max_allowed($newRole)) {
 $stmtTb = $pdo->prepare('SELECT badge FROM users WHERE id = ? LIMIT 1');
 $stmtTb->execute([(int)$pr['user_id']]);
 $tbNow = mb_strtolower((string)$stmtTb->fetchColumn(), 'UTF-8') ?: 'user';
 [$okRole, $roleErr] = nm_can_assign_role($viewerBadge, $tbNow, $newRole, $viewerId, (int)$pr['user_id']);
 if ($okRole) {
 $pdo->prepare('UPDATE users SET badge = ? WHERE id = ?')->execute([$newRole, (int)$pr['user_id']]);
 nm_notify_user($pdo, (int)$pr['user_id'], 'success', 'Повышение одобрено',
 'Ваша заявка на повышение до роли «' . nm_role_label($newRole) . '» одобрена.');
 }
 }
 } else {
 nm_notify_user($pdo, (int)$pr['user_id'], 'warning', 'Повышение отклонено',
 'Заявка на повышение отклонена.' . ($note !== '' ? ' Причина: ' . $note : ''));
 }
 nm_admin_log($pdo, $viewerId, 'promotion_' . $ps, 'Повышение #' . $pid, $pid);
 }
 $redirectTo = '/root/admin/promotions?ok=promotion';
 } catch (Throwable $e) { $redirectTo = '/root/admin/promotions?err=processed'; }
 }
 }
 }

 
 if (
 $section === 'collaborations'
 && isset($_POST['partner_app_id'], $_POST['partner_status'])
 && ($perm['collaborations_manage'] ?? false)
 ) {
 $paid = (int)$_POST['partner_app_id'];
 $pst = (string)$_POST['partner_status'];
 $pnote = trim((string)($_POST['admin_note'] ?? ''));
 if ($paid > 0 && in_array($pst, ['new', 'in_review', 'approved', 'rejected'], true)) {
 try {
 $pdo->prepare(
 'UPDATE partnership_applications
 SET status = ?, admin_note = ?, processed_by = ?, processed_at = NOW()
 WHERE id = ?'
 )->execute([
 $pst,
 $pnote !== '' ? $pnote : null,
 $viewerId,
 $paid,
 ]);
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'partnership_' . $pst, 'Партнёрская заявка #' . $paid, $paid);
 }
 $redirectTo = '/root/admin/collaborations?ok=partner';
 } catch (Throwable $e) {
 error_log('admin partnership update: ' . $e->getMessage());
 $redirectTo = '/root/admin/collaborations?err=partner';
 }
 }
 }

 
 if ($section === 'collaborations' && isset($_POST['collab_id'], $_POST['collab_status']) && ($perm['collaborations_manage'] ?? false)) {
 $cid = (int)$_POST['collab_id'];
 $cs = (string)$_POST['collab_status'];
 $note = trim((string)($_POST['admin_note'] ?? ''));
 if ($cid > 0 && in_array($cs, ['approved','rejected'], true)) {
 try {
 $pdo->prepare('UPDATE collaborations SET status = ?, admin_note = ? WHERE id = ?')->execute([$cs, $note, $cid]);
 nm_admin_log($pdo, $viewerId, 'collab_' . $cs, 'Сотрудничество #' . $cid, $cid);
 $redirectTo = '/root/admin/collaborations?ok=collab';
 } catch (Throwable $e) { $redirectTo = '/root/admin/collaborations?err=processed'; }
 }
 }

 
	if ($section === 'notifications' && $perm['notifications_send']) {

		
		if (isset($_POST['notif_action']) && $_POST['notif_action'] === 'create') {
			$title = trim((string)($_POST['notif_title'] ?? ''));
			$body = trim((string)($_POST['notif_body'] ?? ''));
			$type = (string)($_POST['notif_type'] ?? 'info');
			$target = (string)($_POST['notif_target'] ?? 'all');
			$roleVal = trim((string)($_POST['notif_role'] ?? ''));
			$userVal = trim((string)($_POST['notif_user'] ?? ''));
			$link = trim((string)($_POST['notif_link'] ?? ''));

			
			$typeMap = [
				'info' => 'system',
				'success' => 'deal',
				'warning' => 'promo',
				'danger' => 'security',
				'system' => 'system',
			];
			$dbType = $typeMap[$type] ?? 'system';

			
			$title = mb_substr($title, 0, 128, 'UTF-8');
			$dbType = mb_substr($dbType, 0, 32, 'UTF-8');

			
			$finalMessage = $body;
			if ($link !== '') {
				$finalMessage .= "\n\n" . $link;
			}

			if ($title !== '' && $finalMessage !== '') {
				try {
					
					$recipients = [];
					if ($target === 'all') {
						$stmt = $pdo->query('SELECT id FROM users');
						$recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
					} elseif ($target === 'role' && $roleVal !== '') {
						$stmt = $pdo->prepare('SELECT id FROM users WHERE badge = ?');
						$stmt->execute([mb_strtolower($roleVal, 'UTF-8')]);
						$recipients = $stmt->fetchAll(PDO::FETCH_COLUMN);
					} elseif ($target === 'user' && $userVal !== '') {
						if (preg_match('/^\d+$/', $userVal)) {
							$recipients = [(int)$userVal];
						} else {
							$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR public_id = ? LIMIT 1');
							$stmt->execute([$userVal, $userVal]);
							$uid = $stmt->fetchColumn();
							if ($uid) $recipients = [(int)$uid];
						}
					}

					if (empty($recipients)) {
						$redirectTo = '/root/admin/notifications?err=notif&dbg=' . urlencode('Получатели не найдены');
					} else {
						
						$ins = $pdo->prepare(
							'INSERT INTO notifications (user_id, type, title, message, is_read, created_at)
							 VALUES (?, ?, ?, ?, 0, NOW())'
						);
						$pdo->beginTransaction();
						$inserted = 0;
						foreach ($recipients as $rid) {
							$ins->execute([(int)$rid, $dbType, $title, $finalMessage]);
							$inserted++;
						}
						$pdo->commit();

						nm_admin_log($pdo, $viewerId, 'notif_create',
							'Уведомление: ' . $title . ' (' . $inserted . ' получателей)');
						$redirectTo = '/root/admin/notifications?ok=notif_sent';
					}
				} catch (Throwable $e) {
					if ($pdo->inTransaction()) $pdo->rollBack();
					$redirectTo = '/root/admin/notifications?err=notif&dbg=' . urlencode($e->getMessage());
				}
			} else {
				$redirectTo = '/root/admin/notifications?err=notif&dbg=' . urlencode('Пустой заголовок или текст');
			}
		}

		
		if (isset($_POST['notif_delete_id'])) {
			$nid = (int)$_POST['notif_delete_id'];
			if ($nid > 0) {
				try {
					$pdo->prepare('DELETE FROM notifications WHERE id = ?')->execute([$nid]);
					nm_admin_log($pdo, $viewerId, 'notif_delete', 'Уведомление #' . $nid);
					$redirectTo = '/root/admin/notifications?ok=notif_deleted';
				} catch (Throwable $e) {
					$redirectTo = '/root/admin/notifications?err=notif&dbg=' . urlencode($e->getMessage());
				}
			}
		}
	}

 
 if ($section === 'roles' && $perm['roles_manage'] && isset($_POST['role_action'])) {
 
 $redirectTo = '/root/admin/roles?ok=role_updated';
 }

 
 if ($section === 'settings' && $perm['settings_manage'] && isset($_POST['settings_save'])) {
 $keys = ['site_name','site_description','support_email','min_withdrawal','referral_percent'];
 try {
 $pdo->beginTransaction();
 foreach ($keys as $k) {
 if (isset($_POST[$k])) {
 $val = (string)$_POST[$k];
 $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
 ->execute([$k, $val]);
 }
 }
 $pdo->commit();
 nm_admin_log($pdo, $viewerId, 'settings_save', 'Настройки сайта обновлены');
 $redirectTo = '/root/admin/settings?ok=settings_saved';
 } catch (Throwable $e) {
 if ($pdo->inTransaction()) $pdo->rollBack();
 $redirectTo = '/root/admin/settings?err=processed&dbg=' . urlencode($e->getMessage());
 }
 }

 
 if ($section === 'sanctions' && $perm['sanctions_manage']) {
 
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
 } catch (Throwable $e) {}

 $sanctionTypes = [
 'trade','buy','listing','market','chat','community','review',
 'withdraw','promo','escrow','payment','trust','spam','fraud',
 'multi','api','support','profile',
 ];
 $sanctionLabels = [
 'trade' => 'Торговая блокировка',
 'buy' => 'Блокировка покупок',
 'listing' => 'Блокировка объявлений',
 'market' => 'Блокировка маркетплейса',
 'chat' => 'Блокировка чата',
 'community' => 'Блокировка сообщества',
 'review' => 'Блокировка отзывов',
 'withdraw' => 'Блокировка вывода',
 'promo' => 'Блокировка промокодов',
 'escrow' => 'Блокировка эскроу',
 'payment' => 'Блокировка платежей',
 'trust' => 'Пониженное доверие',
 'spam' => 'Метка спама',
 'fraud' => 'Подозрение в мошенничестве',
 'multi' => 'Мультиаккаунт',
 'api' => 'Блокировка автоматизации',
 'support' => 'Ограничение поддержки',
 'profile' => 'Блокировка профиля',
 ];

 
 if (isset($_POST['sanction_action']) && $_POST['sanction_action'] === 'issue') {
 $rawTarget = trim((string)($_POST['sanction_user_id'] ?? ''));
 $targetId = 0;
 if (preg_match('/^\d+$/', $rawTarget)) {
 
 if (preg_match('/^\d{8}$/', $rawTarget)) {
 $stmt = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $stmt->execute([$rawTarget]);
 $targetId = (int)$stmt->fetchColumn();
 } else {
 $targetId = (int)$rawTarget;
 }
 } else {
 $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? OR public_id = ? LIMIT 1');
 $stmt->execute([$rawTarget, $rawTarget]);
 $targetId = (int)$stmt->fetchColumn();
 }
 $type = mb_strtolower(trim((string)($_POST['sanction_type'] ?? '')), 'UTF-8');
 $reason = trim((string)($_POST['sanction_reason'] ?? ''));
 $days = (int)($_POST['sanction_days'] ?? 0); 

 if ($targetId > 0 && $targetId !== $viewerId && in_array($type, $sanctionTypes, true)) {
 try {
 
 $stmt = $pdo->prepare('SELECT badge FROM users WHERE id = ? LIMIT 1');
 $stmt->execute([$targetId]);
 $tb = mb_strtolower((string)$stmt->fetchColumn(), 'UTF-8');
 $protected = ['spec_admin','deputy_spec_admin','gen_dir','acting_gen_dir','board_of_directors','tech_admin'];
 if (in_array($tb, $protected, true)) {
 $redirectTo = '/root/admin/sanctions?err=perm&dbg=' . urlencode('Нельзя выдать санкцию топ-роли');
 } else {
 $expires = null;
 if ($days > 0) {
 $expires = date('Y-m-d H:i:s', time() + $days * 86400);
 }
 $pdo->prepare(
 'INSERT INTO user_sanctions (user_id, type, reason, issued_by, expires_at, is_active)
 VALUES (?, ?, ?, ?, ?, 1)'
 )->execute([$targetId, $type, $reason !== '' ? $reason : null, $viewerId, $expires]);

 $label = $sanctionLabels[$type] ?? $type;
 $expText = $days > 0 ? (' на ' . $days . ' дн.') : ' (бессрочно)';
 nm_admin_log($pdo, $viewerId, 'sanction_issue',
 $label . ' → user #' . $targetId . $expText, $targetId);

 $notifyBody = 'Вам выдана санкция NULLMARKET: ' . $label . $expText . '.';
 if ($reason !== '') $notifyBody .= "\nПричина: " . $reason;
 $notifyBody .= "\n\nСанкция отображается в вашем профиле и ограничивает соответствующий раздел платформы. Полный аккаунт не заблокирован.";
 nm_notify_user($pdo, $targetId, 'danger', 'Выдана санкция: ' . $label, $notifyBody);

 $redirectTo = '/root/admin/sanctions?ok=sanction_issued';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/sanctions?err=sanction&dbg=' . urlencode($e->getMessage());
 }
 } else {
 $redirectTo = '/root/admin/sanctions?err=sanction&dbg=' . urlencode('Некорректные данные');
 }
 }

 
 if (isset($_POST['sanction_revoke_id'])) {
 $sid = (int)$_POST['sanction_revoke_id'];
 if ($sid > 0) {
 try {
 $stmt = $pdo->prepare('SELECT user_id, type FROM user_sanctions WHERE id = ? LIMIT 1');
 $stmt->execute([$sid]);
 $row = $stmt->fetch();
 if ($row) {
 $pdo->prepare('UPDATE user_sanctions SET is_active = 0 WHERE id = ?')->execute([$sid]);
 $label = $sanctionLabels[(string)$row['type']] ?? (string)$row['type'];
 nm_admin_log($pdo, $viewerId, 'sanction_revoke',
 'Снята ' . $label . ' с user #' . $row['user_id'], (int)$row['user_id']);
 nm_notify_user($pdo, (int)$row['user_id'], 'success', 'Санкция снята',
 'Санкция «' . $label . '» была снята администрацией. Ограничение больше не действует.');
 $redirectTo = '/root/admin/sanctions?ok=sanction_revoked';
 } else {
 $redirectTo = '/root/admin/sanctions?err=not_found';
 }
 } catch (Throwable $e) {
 $redirectTo = '/root/admin/sanctions?err=sanction&dbg=' . urlencode($e->getMessage());
 }
 }
 }
 }

 if ($redirectTo !== null) { header('Location: ' . $redirectTo); exit; }
}

if ($section === 'sanctions' && !empty($perm['sanctions_manage'])
 && isset($_GET['ajax']) && $_GET['ajax'] === 'user_search') {
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store');
 $q = trim((string)($_GET['q'] ?? ''));
 $out = [];
 if (mb_strlen($q, 'UTF-8') >= 1) {
 try {
 $like = '%' . $q . '%';
 $stmt = $pdo->prepare(
 'SELECT id, public_id, username, badge, avatar
 FROM users
 WHERE username LIKE ? OR public_id LIKE ? OR CAST(id AS CHAR) = ?
 ORDER BY
 CASE WHEN username = ? THEN 0
 WHEN username LIKE ? THEN 1
 ELSE 2 END,
 username ASC
 LIMIT 25'
 );
 $stmt->execute([$like, $like, $q, $q, $q . '%']);
 foreach (($stmt->fetchAll() ?: []) as $u) {
 $av = '';
 if (!empty($u['avatar'])) {
 $av = '/uploads/avatars/' . rawurlencode(basename((string)$u['avatar']));
 }
 $badge = (string)($u['badge'] ?? 'user');
 $out[] = [
 'id' => (int)$u['id'],
 'public_id' => (string)$u['public_id'],
 'username' => (string)$u['username'],
 'badge' => $badge,
 'badge_label' => function_exists('nm_role_label') ? nm_role_label($badge) : $badge,
 'avatar' => $av,
 ];
 }
 } catch (Throwable $e) {
 $out = [];
 }
 }
 echo json_encode(['ok' => true, 'users' => $out], JSON_UNESCAPED_UNICODE);
 exit;
}

$pageTitle = 'NULLMARKET // Админ-панель';
$activeNav = '';
require __DIR__ . '/../header.php';
?>
<style id="nm-tk-dot-fix">
.tk-status .tk-status-dot,
.tk-status-dot,
span.tk-status-dot,
.tk-aside-status .tk-status-dot,
.tk-card-status .tk-status-dot,
.ad-main .tk-status-dot {
 display: block !important;
 width: 6px !important;
 height: 6px !important;
 min-width: 6px !important;
 min-height: 6px !important;
 max-width: 6px !important;
 max-height: 6px !important;
 aspect-ratio: 1 / 1 !important;
 border-radius: 50% !important;
 flex: 0 0 6px !important;
 align-self: center !important;
 padding: 0 !important;
 margin: 0 !important;
 border: none !important;
 box-shadow: none !important;
 filter: none !important;
 transform: none !important;
 line-height: 0 !important;
 font-size: 0 !important;
 overflow: hidden !important;
 background: currentColor !important;
 opacity: 1 !important;
}
.tk-status,
.tk-aside-status,
span.tk-status {
 display: inline-flex !important;
 align-items: center !important;
 gap: 7px !important;
 line-height: 1.2 !important;
}
</style>
<?php

?>
<style id="nm-tk-status-colors">
.tk-status,
.ad-chip.tk-st,
span[class*="tk-status-"] {
 display: inline-flex;
 align-items: center;
 gap: 8px;
 padding: 5px 12px 5px 10px;
 border-radius: 999px;
 font-size: .72rem;
 font-weight: 700;
 line-height: 1.35;
 border: 1px solid transparent;
 white-space: nowrap;
 vertical-align: middle;
}
.tk-status .tk-status-dot, .tk-status-dot {
 display:block!important;width:6px!important;height:6px!important;
 min-width:6px!important;min-height:6px!important;max-width:6px!important;max-height:6px!important;
 aspect-ratio:1/1!important;border-radius:50%!important;flex:0 0 6px!important;
 align-self:center!important;padding:0!important;margin:0!important;border:none!important;
 box-shadow:none!important;filter:none!important;transform:none!important;
 line-height:0!important;font-size:0!important;overflow:hidden!important;
 background:currentColor!important;
}

.tk-status-wait-support, .tk-status.wait-support {
 color: #93c5fd; background: rgba(37,99,235,.14); border-color: rgba(59,130,246,.4);
}
.tk-status-wait-client, .tk-status.wait-client {
 color: #fdba74; background: rgba(234,88,12,.14); border-color: rgba(249,115,22,.42);
}
.tk-status-wait-tech, .tk-status.wait-tech {
 color: #5eead4; background: rgba(13,148,136,.14); border-color: rgba(45,212,191,.4);
}
.tk-status-wait-head, .tk-status.wait-head {
 color: #fecaca;
 background: linear-gradient(135deg, rgba(127,29,29,.38), rgba(40,12,16,.55));
 border: 1px dashed rgba(248,113,113,.55);
 box-shadow: inset 0 1px 0 rgba(254,202,202,.1);
 backdrop-filter: blur(10px);
}
.tk-status-wait-spec, .tk-status.wait-spec {
 color: #fee2e2;
 background: linear-gradient(135deg, rgba(153,27,27,.42), rgba(50,10,14,.58));
 border: 1px dashed rgba(252,165,165,.6);
 box-shadow: inset 0 1px 0 rgba(254,202,202,.12);
 backdrop-filter: blur(10px);
}
.tk-status-in-progress, .tk-status.in-progress {
 color: #86efac; background: rgba(22,163,74,.14); border-color: rgba(34,197,94,.4);
}
.tk-status-pending-info, .tk-status.pending-info {
 color: #fcd34d; background: rgba(202,138,4,.14); border-color: rgba(234,179,8,.42);
}
.tk-status-escalated, .tk-status.escalated {
 color: #f9a8d4; background: rgba(190,24,93,.14); border-color: rgba(236,72,153,.42);
}
.tk-status-review, .tk-status.review {
 color: #a5b4fc; background: rgba(79,70,229,.14); border-color: rgba(99,102,241,.42);
}
.tk-status-awaiting-payment, .tk-status.awaiting-payment {
 color: #bef264; background: rgba(101,163,13,.14); border-color: rgba(132,204,22,.4);
}
.tk-status-awaiting-docs, .tk-status.awaiting-docs {
 color: #67e8f9; background: rgba(8,145,178,.14); border-color: rgba(34,211,238,.4);
}
.tk-status-on-hold, .tk-status.on-hold {
 color: #94a3b8; background: rgba(71,85,105,.16); border-color: rgba(148,163,184,.35);
}
.tk-status-transferred, .tk-status.transferred {
 color: #d8b4fe; background: rgba(126,34,206,.14); border-color: rgba(168,85,247,.4);
}
.tk-status-reopened, .tk-status.reopened {
 color: #fca5a5; background: rgba(220,38,38,.14); border-color: rgba(239,68,68,.4);
}
.tk-status-approved, .tk-status.approved {
 color: #6ee7b7; background: rgba(5,150,105,.14); border-color: rgba(16,185,129,.4);
}
.tk-status-rejected, .tk-status.rejected {
 color: #f87171; background: rgba(127,29,29,.22); border-color: rgba(185,28,28,.45);
}
.tk-status-resolved, .tk-status.resolved {
 color: #4ade80; background: rgba(21,128,61,.16); border-color: rgba(34,197,94,.45);
}
.tk-status-monitoring, .tk-status.monitoring {
 color: #818cf8; background: rgba(67,56,202,.16); border-color: rgba(99,102,241,.4);
}
.tk-status-spam, .tk-status.spam {
 color: #a1a1aa; background: rgba(39,39,42,.5); border-color: rgba(82,82,91,.5);
}
.tk-status-duplicate, .tk-status.duplicate {
 color: #d4d4d8; background: rgba(63,63,70,.35); border-color: rgba(113,113,122,.4);
}
.tk-status-closed, .tk-status.closed {
 color: #e4e4e7; background: #0a0a0b; border-color: #27272a;
 box-shadow: inset 0 0 0 1px rgba(255,255,255,.04);
}
.tk-status-system, .tk-status.system {
 color: #e9d5ff; background: rgba(168,85,247,.16); border-color: rgba(192,132,252,.45);
}

.tk-priority-text-low { color: #8a8a8e; }
.tk-priority-text-normal { color: #6a9cff; }
.tk-priority-text-high { color: #f59e0b; }
</style>
<?php

$deptSectionAccess = [
 'top' => null,
 'tech' => null,
 'dev' => null,
 'support' => ['', 'info', 'tickets', 'users', 'notifications', 'support', 'promotions', 'administration', 'online', 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'seniority', 'discipline', 'positions', 'manage_roles', 'staff_issue', 'clearance_tasks', 'manage_sanctions', 'manage_online'],
 'hr' => ['', 'info', 'tickets', 'users', 'recruiting', 'promotions', 'hr', 'notifications', 'administration', 'online', 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'seniority', 'discipline', 'positions', 'manage_roles', 'staff_issue', 'clearance_tasks', 'manage_sanctions', 'manage_online'],
 'community' => ['', 'info', 'tickets', 'users', 'notifications', 'community', 'promotions', 'collaborations', 'administration', 'online', 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'seniority', 'discipline', 'positions', 'manage_roles', 'staff_issue', 'clearance_tasks', 'manage_sanctions', 'manage_online'],
 'testers' => ['', 'info', 'tickets', 'users', 'notifications', 'administration', 'online', 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'seniority'],
 'moderation' => ['', 'info', 'tickets', 'users', 'notifications', 'administration', 'online', 'inactive', 'tasks', 'rep_exchange', 'points_exchange', 'seniority'],
 'general' => ['', 'info', 'tickets', 'users', 'notifications', 'administration', 'online', 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'seniority'],
 'media' => ['media'],
];

if (!function_exists('nm_admin_viewer_dept_key')) {
 function nm_admin_viewer_dept_key(string $badge): string {
 $badge = mb_strtolower($badge, 'UTF-8');
 if (in_array($badge, ['owner','founder','director','spec_admin','deputy_spec_admin','gen_dir','board_chair','acting_gen_dir','deputy_board_chair','board_of_directors','tech_admin','system'], true)) {
 return 'top';
 }
 if (function_exists('nm_role_department')) {
 $d = nm_role_department($badge);
 if ($d) {
 
 $map = [
 'support' => 'support',
 'moderation' => 'moderation',
 'testers' => 'testers',
 'hr' => 'hr',
 'finance' => 'finance',
 'sales' => 'sales',
 'marketing' => 'marketing',
 'community' => 'community',
 'legal' => 'legal',
 'tech' => 'tech',
 'dev' => 'dev',
 'content' => 'content',
 'analytics' => 'analytics',
 'management' => 'management',
 'usb' => 'usb',
 'partner_sales' => 'partner_sales',
 ];
 if (isset($map[$d])) return $map[$d];
 }
 }
 
 if (str_contains($badge, 'support') || str_contains($badge, 'client_manager')) return 'support';
 if (str_contains($badge, 'moderator') || str_contains($badge, 'moderation')) return 'moderation';
 if (str_contains($badge, 'tester')) return 'testers';
 if (str_contains($badge, 'hr') || str_contains($badge, 'recruit')) return 'hr';
 if (str_contains($badge, 'finance') || str_contains($badge, 'usb') || str_contains($badge, 'osb')) {
 return str_contains($badge, 'finance') ? 'finance' : 'security';
 }
 if (str_contains($badge, 'sales') || str_contains($badge, 'partner')) return 'sales';
 if (str_contains($badge, 'market') || str_contains($badge, 'smm') || str_contains($badge, 'pr_')) return 'marketing';
 if (str_contains($badge, 'community')) return 'community';
 if (str_contains($badge, 'legal')) return 'legal';
 if (str_contains($badge, 'dev') || str_contains($badge, 'tech') || str_contains($badge, 'security')) return 'tech';
 if (str_contains($badge, 'content')) return 'content';
 if (str_contains($badge, 'analyst') || str_contains($badge, 'analytics')) return 'analytics';
 if (str_contains($badge, 'management') || str_contains($badge, 'project_manager') || str_contains($badge, 'idea_manager')) return 'management';
 if (str_contains($badge, 'osb')) return 'osb';
 if (str_contains($badge, 'usb')) return 'usb';
 if (str_contains($badge, 'partner')) return 'partner_sales';
 if (str_contains($badge, 'dev') || str_contains($badge, 'developer')) return 'dev';
 return 'support'; 
 }
}

if (!function_exists('nm_admin_normalize_section')) {
 
 function nm_admin_normalize_section(string $sectionId): string {
 $sectionId = strtolower(trim($sectionId));
 $aliases = [
 'ticket' => 'tickets',
 'user' => 'users',
 'reports' => 'moderation',
 'subs' => 'subscriptions',
 ];
 return $aliases[$sectionId] ?? $sectionId;
 }
}

if (!function_exists('nm_admin_section_min_level')) {
 function nm_admin_section_min_level(string $sectionId): int {
 $sectionId = function_exists('nm_admin_normalize_section') ? nm_admin_normalize_section($sectionId) : $sectionId;
 static $map = [
 '' => 1,
 'tickets' => 1, 'ticket' => 1,
 'users' => 1, 'user' => 1,
 'notifications' => 1,
 'support' => 1, 'hr' => 1, 'community' => 1,
 'tasks' => 1,
 'inactive' => 1,
 'rep_exchange' => 1,
 'points_exchange' => 1,
 'seniority' => 1,
 'online' => 1,
 'administration' => 1,
 'staff_profile' => 1,
 'promotions' => 2,
 'offline_issue' => 2,
 'recruiting' => 3,
 'collaborations' => 3,
 'marketplace_admin' => 4,
 'discipline' => 6,
 'positions' => 6,
 'info' => 1,
 'manage_roles' => 6,
 'staff_issue' => 5,
 'clearance_tasks' => 1,
 'manage_sanctions' => 7,
 'manage_online' => 7,
 'manage_balance' => 9,
 'logs' => 6,
 'roles' => 8,
 'items' => 8,
 'orders' => 8,
 'subscriptions' => 8,
 'promocodes' => 8,
 'verification' => 8,
 'maintenance' => 9,
 'settings' => 10,
 ];
 return (int)($map[$sectionId] ?? 6);
 }
}

if (!function_exists('nm_admin_can_section')) {
 function nm_admin_can_section(string $sectionId, string $badge, array $perm, array $deptSectionAccess): bool {
 $sectionId = nm_admin_normalize_section($sectionId);

 if ($sectionId === 'settings') {
 return !empty($GLOBALS['nm_admin_settings_ok']);
 }
 if (!empty($GLOBALS['nm_admin_full_access'])) {
 return true;
 }

 $lvl = function_exists('nm_admin_level') ? nm_admin_level($badge) : 0;
 if ($lvl < 1) return false;

 $need = nm_admin_section_min_level($sectionId);
 if ($lvl < $need) return false;

 $deptPages = ['support','hr','community'];
 if (in_array($sectionId, $deptPages, true) && $lvl < 8) {
 $myDept = function_exists('nm_admin_viewer_dept_key') ? nm_admin_viewer_dept_key($badge) : '';
 if ($myDept !== $sectionId && $myDept !== 'top' && $myDept !== 'tech' && $myDept !== 'dev') {
 return false;
 }
 }

 if (in_array($sectionId, ['moderation','sanctions','banlist'], true)) return false;

 $dept = nm_admin_viewer_dept_key($badge);
 if ($dept === 'media') {
 return $sectionId === 'media' || $sectionId === '';
 }
 if (isset($deptSectionAccess[$dept]) && is_array($deptSectionAccess[$dept])) {
 if ($sectionId === '') return true;
 if ($lvl < 8 && !in_array($sectionId, $deptSectionAccess[$dept], true)) {
 $universal = ['tasks','inactive','rep_exchange','points_exchange','seniority','online','administration','offline_issue','discipline','positions','manage_roles','manage_sanctions','manage_online','manage_balance','marketplace_admin','staff_profile','info'];
 if (!in_array($sectionId, $universal, true)) return false;
 }
 }
 return true;
 }
}

$__knownSections = [
 '', 'tickets', 'ticket', 'users', 'user', 'recruiting', 'verification',
 'items', 'orders', 'subscriptions', 'promocodes',
 'notifications', 'promotions', 'collaborations', 'maintenance', 'logs', 'roles', 'settings',
 'support', 'hr', 'community', 'administration', 'positions', 'online', 'discipline',
 'inactive', 'tasks', 'offline_issue', 'rep_exchange', 'points_exchange', 'marketplace_admin', 'seniority',
 'manage_roles', 'manage_balance', 'manage_sanctions', 'manage_online', 'staff_profile',
];

if ($section !== '') {
 $__removedDepts = ['finance','analytics','osb','usb','legal','sales','partner_sales','marketing','testers','content','management','dev','moderation','sanctions','banlist','withdrawals'];
 if (in_array(nm_admin_normalize_section($section), $__removedDepts, true)) {
 http_response_code(404);
 $pageTitle = 'NULLMARKET // Раздел недоступен';
 require __DIR__ . '/../header.php';
 echo '<section class="ad-wrap"><main class="ad-main"><div class="ad-empty">Раздел убран из общей админ-панели. Модерация: <a href="/root/moderation" style="color:#93c5fd">/root/moderation</a></div></main></section>';
 require __DIR__ . '/../footer.php';
 exit;
 }
 $__can = !empty($GLOBALS['nm_admin_full_access'])
 || nm_admin_can_section($section, $viewerBadge, $perm, $deptSectionAccess ?? []);
 
 if (nm_admin_normalize_section($section) === 'settings' && empty($GLOBALS['nm_admin_settings_ok'])) {
 $__can = false;
 }
 if (!$__can) {
 http_response_code(403);
 $pageTitle = 'NULLMARKET // Нет доступа';
 require __DIR__ . '/../header.php';
 echo '<section class="ad-wrap"><main class="ad-main"><div class="ad-empty">Недостаточно прав для раздела «' . e($section) . '».</div></main></section>';
 require __DIR__ . '/../footer.php';
 exit;
 }
}

$stats = []; $tickets = []; $users = []; $subs = []; $items = [];
$orders = []; $withdrawals = []; $promocodes = []; $logs = [];
$reports = []; $promotions = []; $collaborations = []; $partnerApps = []; $partnerCounts = ['new'=>0,'in_review'=>0,'approved'=>0,'rejected'=>0,'all'=>0];
$recruitingApps = []; $currentApplication = null;
$currentTicket = null; $ticketMessages = []; $currentUser = null; $roles = [];
$modItems = []; $modCategories = []; $modCatsRaw = [];
$notifications = []; $settings = []; $sanctions = [];

if ($section === '' || $section === null) {
 $stats['users'] = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
 $stats['tickets'] = (int)$pdo->query('SELECT COUNT(*) FROM tickets')->fetchColumn();
 $stats['open_tickets'] = (int)$pdo->query('SELECT COUNT(*) FROM tickets WHERE status <> "closed"')->fetchColumn();
 $stats['items'] = 0;
 try { $stats['items'] = (int)$pdo->query('SELECT COUNT(*) FROM items')->fetchColumn(); } catch (Throwable $e) {}
 $stats['subs'] = 0;
 try { $stats['subs'] = (int)$pdo->query('SELECT COUNT(*) FROM subscriptions WHERE status = "active"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['revenue'] = 0;
 try { $stats['revenue'] = (float)$pdo->query('SELECT COALESCE(SUM(total), 0) FROM orders WHERE status = "closed"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['withdrawals_pending'] = 0;
 try { $stats['withdrawals_pending'] = (float)$pdo->query('SELECT COALESCE(SUM(amount), 0) FROM withdrawals WHERE status = "pending"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['reports_pending'] = 0;
 try { $stats['reports_pending'] = (int)$pdo->query('SELECT COUNT(*) FROM reports WHERE status = "pending"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['promotions_pending'] = 0;
 try { $stats['promotions_pending'] = (int)$pdo->query('SELECT COUNT(*) FROM promotions WHERE status = "pending"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['collabs_pending'] = 0;
 try { $stats['collabs_pending'] = (int)$pdo->query('SELECT COUNT(*) FROM collaborations WHERE status = "pending"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['recruiting_pending'] = nm_recruiting_pending_count($pdo);
 $stats['items_pending'] = 0;
 try { $stats['items_pending'] = (int)$pdo->query('SELECT COUNT(*) FROM items WHERE status = "pending"')->fetchColumn(); } catch (Throwable $e) {}
 $stats['notif_count'] = 0;
 try { $stats['notif_count'] = (int)$pdo->query('SELECT COUNT(*) FROM system_notifications')->fetchColumn(); } catch (Throwable $e) {}

 $stmt = $pdo->query('SELECT t.*, u.username, u.public_id FROM tickets t JOIN users u ON u.id = t.user_id ORDER BY t.updated_at DESC LIMIT 10');
 $tickets = $stmt->fetchAll() ?: [];
}

if ($section === 'tickets') {
 $tq = trim((string)($_GET['q'] ?? ''));
 $tStatus = trim((string)($_GET['status'] ?? ''));
 $tPriority = trim((string)($_GET['priority'] ?? ''));
 $tDept = trim((string)($_GET['dept'] ?? ''));
 $where = []; $params = [];
 if ($tq !== '') {
 $where[] = '(t.subject LIKE ? OR t.ticket_code LIKE ? OR u.username LIKE ? OR u.public_id LIKE ?)';
 $like = '%' . $tq . '%';
 $params = array_merge($params, [$like, $like, $like, $like]);
 }
 if ($tStatus !== '') {
 $where[] = 't.status = ?';
 $params[] = $tStatus;
 }
 if ($tPriority !== '') {
 $where[] = 't.priority = ?';
 $params[] = $tPriority;
 }
 
 $deptMap = [
 'support' => ['support', 'tech_support', 'помощь', 'поддержка'],
 'moderation' => ['moderation', 'report', 'модерация'],
 'complaints' => ['complaints', 'complaint_', 'жалоба', 'жалобы'],
 'finance' => ['finance', 'payment', 'withdraw', 'оплата', 'вывод', 'баланс'],
 'sales' => ['sales', 'shop', 'order', 'магазин', 'заказ'],
 'hr' => ['hr', 'recruit', 'job', 'вакансия', 'рекрутинг', 'staff_apply', 'состав'],
 'staff_apply'=> ['staff_apply', 'staff_apply_1_5', 'staff_apply_6_9', 'заявк', 'состав'],
 'security' => ['security', 'ban', 'hack', 'безопасность'],
 ];
 if ($tDept !== '' && isset($deptMap[$tDept])) {
 $ors = [];
 foreach ($deptMap[$tDept] as $kw) {
 $ors[] = '(t.category LIKE ? OR t.subject LIKE ?)';
 $params[] = '%' . $kw . '%';
 $params[] = '%' . $kw . '%';
 }
 $where[] = '(' . implode(' OR ', $ors) . ')';
 }
 $sql = 'SELECT t.*, u.username, u.public_id, (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id = t.id) AS msg_count
 FROM tickets t JOIN users u ON u.id = t.user_id';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY FIELD(t.priority, "urgent","high","normal","low"), t.updated_at DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $tickets = $stmt->fetchAll() ?: [];

 // Скрыть «Заявки в состав» от тех, кому нельзя
 if (!empty($tickets) && function_exists('nm_can_view_staff_apply_ticket')) {
 $tickets = array_values(array_filter($tickets, static function (array $t) use ($viewerBadge): bool {
 $cat = (string)($t['category'] ?? '');
 $sub = (string)($t['subject'] ?? '');
 if (function_exists('nm_is_staff_apply_category') && !nm_is_staff_apply_category($cat)
 && (function_exists('nm_staff_apply_band') ? nm_staff_apply_band($cat, $sub) === null : true)) {
 return true;
 }
 return nm_can_view_staff_apply_ticket((string)$viewerBadge, $cat, $sub);
 }));
 }

 
 $ticketDeptCounts = ['all' => 0, 'support' => 0, 'moderation' => 0, 'finance' => 0, 'sales' => 0, 'hr' => 0, 'security' => 0, 'staff_apply' => 0];
 try {
 $allCnt = (int)$pdo->query('SELECT COUNT(*) FROM tickets WHERE status <> "closed"')->fetchColumn();
 $ticketDeptCounts['all'] = $allCnt;
 } catch (Throwable $e) {}
}
if ($section === 'ticket' && $entityId !== null) {
 $stmt = $pdo->prepare('SELECT t.*, u.username, u.public_id, u.email FROM tickets t JOIN users u ON u.id = t.user_id WHERE t.id = ? LIMIT 1');
 $stmt->execute([$entityId]);
 $currentTicket = $stmt->fetch();
 if ($currentTicket && function_exists('nm_is_staff_apply_category') && nm_is_staff_apply_category((string)($currentTicket['category'] ?? ''))) {
 if (function_exists('nm_can_view_staff_apply_ticket') && !nm_can_view_staff_apply_ticket((string)$viewerBadge, (string)($currentTicket['category'] ?? ''), (string)($currentTicket['subject'] ?? ''))) {
 $currentTicket = null;
 $ticketMessages = [];
 }
 }
 if ($currentTicket) {
 $stmt = $pdo->prepare('SELECT m.*, u.username, u.public_id, u.badge AS user_badge, u.support_alias FROM ticket_messages m JOIN users u ON u.id = m.user_id WHERE m.ticket_id = ? ORDER BY m.id ASC');
 $stmt->execute([$entityId]);
 $ticketMessages = $stmt->fetchAll() ?: [];
 }
}

if ($section === 'users') {
 try {
 $pdo->exec("ALTER TABLE users ADD COLUMN account_status VARCHAR(32) NOT NULL DEFAULT 'active'");
 } catch (Throwable $e) {}
 $q = trim((string)($_GET['q'] ?? ''));
 $roleFilter = trim((string)($_GET['role'] ?? ''));
 $statusFilter = trim((string)($_GET['status'] ?? ''));
 $where = []; $params = [];
 if ($q !== '') {
 $where[] = '(username LIKE ? OR email LIKE ? OR public_id LIKE ? OR CAST(id AS CHAR) = ?)';
 $like = '%' . $q . '%';
 $params[] = $like; $params[] = $like; $params[] = $like; $params[] = $q;
 }
 if ($roleFilter !== '') {
 $where[] = 'badge = ?';
 $params[] = $roleFilter;
 }
 if ($statusFilter === 'banned') {
 $where[] = 'is_banned = 1 AND (ban_until IS NULL OR ban_until > NOW())';
 } elseif ($statusFilter === 'active') {
 $where[] = '(is_banned = 0 OR is_banned IS NULL OR (ban_until IS NOT NULL AND ban_until <= NOW()))';
 }
 $sql = 'SELECT id, public_id, username, email, badge, premium_role, balance, created_at, is_banned, ban_until, ban_reason, account_status FROM users';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY id DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $users = $stmt->fetchAll() ?: [];
}
$userTickets = [];
$userItems = [];
if ($section === 'user' && $entityId !== null) {
 try {
 $pdo->exec("ALTER TABLE users ADD COLUMN account_status VARCHAR(32) NOT NULL DEFAULT 'active'");
 } catch (Throwable $e) {}
 $stmt = $pdo->prepare(
 'SELECT id, public_id, username, email, badge, premium_role, balance, created_at,
 is_banned, ban_until, ban_reason, account_status
 FROM users WHERE id = ? LIMIT 1'
 );
 $stmt->execute([$entityId]);
 $currentUser = $stmt->fetch();
 if ($currentUser && empty($currentUser['account_status'])) {
 $currentUser['account_status'] = !empty($currentUser['is_banned']) ? 'banned' : 'active';
 }
 if ($currentUser) {
 try {
 $stmt = $pdo->prepare('SELECT id, ticket_code, subject, status, updated_at FROM tickets WHERE user_id = ? ORDER BY updated_at DESC LIMIT 20');
 $stmt->execute([$entityId]);
 $userTickets = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $userTickets = []; }
 try {
 $stmt = $pdo->prepare('SELECT id, title, price, status, category FROM items WHERE seller_id = ? ORDER BY id DESC LIMIT 20');
 $stmt->execute([$entityId]);
 $userItems = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $userItems = []; }
 }
}

if ($section === 'subscriptions') {
 $subs = [];
 $premiumPlans = [
 'STANDARD' => ['label' => 'Standard', 'price' => '199', 'color' => '#64748b', 'grad' => 'linear-gradient(145deg,#334155,#1e293b)', 'perks' => ['Базовый статус', 'Значок Standard', 'Приоритет в очереди']],
 'PREMIUM' => ['label' => 'Premium', 'price' => '499', 'color' => '#3b9eff', 'grad' => 'linear-gradient(145deg,#0077ff,#0047b3)', 'perks' => ['Все из Standard', 'Значок Premium', 'Быстрая поддержка']],
 'CORPORATE' => ['label' => 'Corporate', 'price' => '1490', 'color' => '#a78bfa', 'grad' => 'linear-gradient(145deg,#7c3aed,#4c1d95)', 'perks' => ['Все из Premium', 'Командный доступ', 'Отчётность']],
 'ENTERPRISE' => ['label' => 'Enterprise', 'price' => '3990', 'color' => '#fbbf24', 'grad' => 'linear-gradient(145deg,#f59e0b,#b45309)', 'perks' => ['Все из Corporate', 'Персональный менеджер', 'SLA']],
 'SOVEREIGN' => ['label' => 'Sovereign', 'price' => '9990', 'color' => '#f472b6', 'grad' => 'linear-gradient(145deg,#db2777,#9d174d)', 'perks' => ['Максимум привилегий', 'Прямой канал', 'Кастомные условия']],
 'NULL' => ['label' => 'NULL', 'price' => ' - ', 'color' => '#94a3b8', 'grad' => 'linear-gradient(145deg,#475569,#0f172a)', 'perks' => ['Служебный план', 'Внутренние аккаунты']],
 'VOID' => ['label' => 'VOID', 'price' => ' - ', 'color' => '#ef4444', 'grad' => 'linear-gradient(145deg,#991b1b,#450a0a)', 'perks' => ['Особый статус', 'Ограниченный круг']],
 ];
 $planStats = [];
 foreach ($premiumPlans as $code => $_) { $planStats[$code] = ['active' => 0, 'total' => 0, 'revenue' => 0.0]; }
 try {
 $stmt = $pdo->query('SELECT s.*, u.username, u.public_id, u.premium_role FROM subscriptions s LEFT JOIN users u ON u.id = s.user_id ORDER BY s.id DESC LIMIT 300');
 $subs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
 foreach ($subs as $s) {
 $pc = strtoupper((string)($s['plan_code'] ?? ''));
 if (!isset($planStats[$pc])) $planStats[$pc] = ['active' => 0, 'total' => 0, 'revenue' => 0.0];
 $planStats[$pc]['total']++;
 if (($s['status'] ?? '') === 'active') $planStats[$pc]['active']++;
 $planStats[$pc]['revenue'] += (float)($s['total_price'] ?? 0);
 }
 } catch (Throwable $e) { $subs = []; }
 
 $premiumUsers = [];
 try {
 $stmt = $pdo->query('SELECT id, public_id, username, premium_role, balance, created_at FROM users WHERE premium_role IS NOT NULL AND premium_role <> "" ORDER BY id DESC LIMIT 200');
 $premiumUsers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
 foreach ($premiumUsers as $pu) {
 $pc = strtoupper((string)$pu['premium_role']);
 if (!isset($planStats[$pc])) $planStats[$pc] = ['active' => 0, 'total' => 0, 'revenue' => 0.0];
 
 $planStats[$pc]['active'] = max($planStats[$pc]['active'], $planStats[$pc]['active']);
 }
 
 $cnt = $pdo->query('SELECT premium_role, COUNT(*) c FROM users WHERE premium_role IS NOT NULL AND premium_role <> "" GROUP BY premium_role')->fetchAll(PDO::FETCH_ASSOC) ?: [];
 foreach ($cnt as $row) {
 $pc = strtoupper((string)$row['premium_role']);
 if (!isset($planStats[$pc])) $planStats[$pc] = ['active' => 0, 'total' => 0, 'revenue' => 0.0];
 $planStats[$pc]['holders'] = (int)$row['c'];
 }
 } catch (Throwable $e) { $premiumUsers = []; }
}

if ($section === 'items') {
 try {
 $iq = trim((string)($_GET['q'] ?? ''));
 $iStatus = trim((string)($_GET['status'] ?? ''));
 $where = []; $params = [];
 if ($iq !== '') {
 $where[] = '(i.title LIKE ? OR u.username LIKE ? OR u.public_id LIKE ? OR i.category LIKE ?)';
 $like = '%' . $iq . '%';
 $params = array_merge($params, [$like, $like, $like, $like]);
 }
 if ($iStatus !== '') {
 $where[] = 'i.status = ?';
 $params[] = $iStatus;
 }
 $sql = 'SELECT i.*, u.username, u.public_id FROM items i LEFT JOIN users u ON u.id = i.seller_id';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY i.id DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $items = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $items = []; }
}

if ($section === 'orders') {
 try {
 $oq = trim((string)($_GET['q'] ?? ''));
 $oStatus = trim((string)($_GET['status'] ?? ''));
 $where = []; $params = [];
 if ($oq !== '') {
 $where[] = '(u.username LIKE ? OR u.public_id LIKE ? OR o.item_title LIKE ?)';
 $like = '%' . $oq . '%';
 $params = array_merge($params, [$like, $like, $like]);
 }
 if ($oStatus !== '') {
 $where[] = 'o.status = ?';
 $params[] = $oStatus;
 }
 $sql = 'SELECT o.*, u.username, u.public_id FROM orders o LEFT JOIN users u ON u.id = o.buyer_id';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY o.id DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $orders = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $orders = []; }
}

if ($section === 'withdrawals') {
 try {
 $wq = trim((string)($_GET['q'] ?? ''));
 $wStatus = trim((string)($_GET['status'] ?? ''));
 $where = []; $params = [];
 if ($wq !== '') {
 $where[] = '(u.username LIKE ? OR u.public_id LIKE ? OR w.details LIKE ?)';
 $like = '%' . $wq . '%';
 $params = array_merge($params, [$like, $like, $like]);
 }
 if ($wStatus !== '') {
 $where[] = 'w.status = ?';
 $params[] = $wStatus;
 }
 $sql = 'SELECT w.*, u.username, u.public_id FROM withdrawals w LEFT JOIN users u ON u.id = w.user_id';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY w.id DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $withdrawals = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $withdrawals = []; }
}

if ($section === 'promocodes') {
 $promocodes = [];
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS promocodes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(64) NOT NULL,
 discount_type VARCHAR(16) NOT NULL DEFAULT 'percent',
 discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
 max_uses INT UNSIGNED NULL,
 used_count INT UNSIGNED NOT NULL DEFAULT 0,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_promo_code (code)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 $stmt = $pdo->query('SELECT * FROM promocodes ORDER BY id DESC LIMIT 200');
 $promocodes = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) {
 $promocodes = [];
 error_log('promocodes: ' . $e->getMessage());
 }
}

if ($section === 'logs' && $perm['logs_view']) {
 try {
 $lq = trim((string)($_GET['q'] ?? ''));
 $where = []; $params = [];
 if ($lq !== '') {
 $where[] = '(l.action LIKE ? OR l.details LIKE ? OR u.username LIKE ?)';
 $like = '%' . $lq . '%';
 $params = array_merge($params, [$like, $like, $like]);
 }
 $sql = 'SELECT l.*, u.username AS admin_name FROM admin_logs l LEFT JOIN users u ON u.id = l.admin_id';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY l.id DESC LIMIT 500';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $logs = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $logs = []; }
}

$banlistRows = $banlistRows ?? [];
$banlistFilter = $banlistFilter ?? '';
$banlistQ = $banlistQ ?? '';
$banlistShow = $banlistShow ?? 'active';
if ($section === 'banlist' && (!empty($perm['users_block']) || !empty($perm['sanctions_manage']))) {
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS admin_banlist (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 type VARCHAR(32) NOT NULL,
 reason TEXT NULL,
 expires_at DATETIME NULL,
 admin_id INT UNSIGNED NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 revoked_at DATETIME NULL,
 revoked_by INT UNSIGNED NULL,
 INDEX idx_user (user_id),
 INDEX idx_type (type),
 INDEX idx_active (is_active),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 $pdo->exec(
 "UPDATE admin_banlist SET is_active = 0, revoked_at = COALESCE(revoked_at, NOW())
 WHERE is_active = 1 AND type = 'temp_ban' AND expires_at IS NOT NULL AND expires_at < NOW()"
 );
 } catch (Throwable $e) {}

 $banlistFilter = trim((string)($_GET['filter'] ?? ''));
 $banlistQ = trim((string)($_GET['q'] ?? ''));
 $banlistShow = (string)($_GET['show'] ?? 'active');
 try {
 $sql = "SELECT b.*, u.username, u.public_id, a.username AS admin_name
 FROM admin_banlist b
 LEFT JOIN users u ON u.id = b.user_id
 LEFT JOIN users a ON a.id = b.admin_id
 WHERE 1=1";
 $params = [];
 if ($banlistShow !== 'all') {
 $sql .= " AND b.is_active = 1";
 }
 if (in_array($banlistFilter, ['temp_ban','perm_ban','chs','chs_staff','chs_admin'], true)) {
 $sql .= " AND b.type = ?";
 $params[] = $banlistFilter;
 }
 if ($banlistQ !== '') {
 $sql .= " AND (u.username LIKE ? OR u.public_id LIKE ? OR b.reason LIKE ? OR CAST(b.user_id AS CHAR) = ?)";
 $like = '%' . $banlistQ . '%';
 $params = array_merge($params, [$like, $like, $like, $banlistQ]);
 }
 $sql .= " ORDER BY b.id DESC LIMIT 200";
 $st = $pdo->prepare($sql);
 $st->execute($params);
 $banlistRows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) {
 $banlistRows = [];
 }
}

if ($section === 'sanctions' && $perm['sanctions_manage']) {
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
 $sq = trim((string)($_GET['q'] ?? ''));
 $sfilter = (string)($_GET['filter'] ?? 'active');
 $where = []; $params = [];
 if ($sfilter === 'active') {
 $where[] = 's.is_active = 1';
 } elseif ($sfilter === 'all') {
 
 } elseif (in_array($sfilter, [
 'trade','buy','listing','market','chat','community','review',
 'withdraw','promo','escrow','payment','trust','spam','fraud',
 'multi','api','support','profile',
 ], true)) {
 $where[] = 's.type = ?';
 $params[] = $sfilter;
 $where[] = 's.is_active = 1';
 }
 if ($sq !== '') {
 $where[] = '(u.username LIKE ? OR u.public_id LIKE ? OR s.reason LIKE ?)';
 $like = '%' . $sq . '%';
 $params = array_merge($params, [$like, $like, $like]);
 }
 $sql = 'SELECT s.*, u.username, u.public_id, u.badge,
 iss.username AS issuer_name
 FROM user_sanctions s
 LEFT JOIN users u ON u.id = s.user_id
 LEFT JOIN users iss ON iss.id = s.issued_by';
 if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
 $sql .= ' ORDER BY s.is_active DESC, s.id DESC LIMIT 300';
 $stmt = $pdo->prepare($sql);
 $stmt->execute($params);
 $sanctions = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $sanctions = []; }
}

if ($section === 'roles') { $roles = nm_roles_extended(); }

$modTab = (string)($_GET['tab'] ?? 'reports');

if ($section === 'moderation') {
 if ($modTab === 'reports' || $modTab === '') {
 try {
 $stmt = $pdo->query(
 'SELECT r.*, 
 ru.username AS reporter_name, ru.public_id AS reporter_public_id,
 tu.username AS reported_name, tu.public_id AS reported_public_id
 FROM reports r 
 LEFT JOIN users ru ON ru.id = r.reporter_id 
 LEFT JOIN users tu ON tu.id = r.reported_id 
 ORDER BY FIELD(r.status, "pending", "approved", "rejected"), r.id DESC 
 LIMIT 200'
 );
 $reports = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $reports = []; }
 }

 if ($modTab === 'items') {
 try {
 $stmt = $pdo->query(
 'SELECT i.*, u.username, u.public_id
 FROM items i LEFT JOIN users u ON u.id = i.seller_id
 WHERE i.status IN ("pending","active","hidden","rejected")
 ORDER BY FIELD(i.status, "pending","active","hidden","rejected"), i.id DESC
 LIMIT 300'
 );
 $modItems = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $modItems = []; }
 }

 if ($modTab === 'categories') {
 try {
 $stmt = $pdo->query('SELECT * FROM item_categories ORDER BY sort_order ASC, name ASC');
 $modCategories = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $modCategories = []; }

 try {
 $stmt = $pdo->query(
 'SELECT category AS name, COUNT(*) AS cnt
 FROM items
 WHERE category IS NOT NULL AND category <> ""
 GROUP BY category
 ORDER BY cnt DESC'
 );
 $modCatsRaw = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $modCatsRaw = []; }
 }
}

if ($section === 'promotions') {
 nm_career_ensure_tables($pdo);
 $careerStaff = [];
 $careerQueue = [];
 $careerPointLog = [];
 $legacyPromotions = [];
 $careerPerson = null;
 $careerPersonData = null;
 $careerPersonQueue = [];
 $careerPersonLog = [];

 
 if ($entityId !== null && $entityId > 0) {
 try {
 $st = $pdo->prepare(
 'SELECT u.id, u.username, u.public_id, u.badge, u.created_at, u.avatar, u.email, u.premium_role
 FROM users u WHERE u.id = ? LIMIT 1'
 );
 $st->execute([$entityId]);
 $careerPerson = $st->fetch(PDO::FETCH_ASSOC) ?: null;
 } catch (Throwable $e) { $careerPerson = null; }

 if ($careerPerson) {
 $careerPersonData = nm_career_get($pdo, (int)$careerPerson['id'], (string)($careerPerson['created_at'] ?? null));
 try {
 $st = $pdo->prepare(
 "SELECT cp.*, h.username AS head_name, d.username AS dir_name
 FROM career_promotions cp
 LEFT JOIN users h ON h.id = cp.head_approved_by
 LEFT JOIN users d ON d.id = cp.director_approved_by
 WHERE cp.user_id = ?
 ORDER BY cp.id DESC LIMIT 30"
 );
 $st->execute([(int)$careerPerson['id']]);
 $careerPersonQueue = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $careerPersonQueue = []; }
 try {
 $st = $pdo->prepare(
 "SELECT l.*, a.username AS admin_name
 FROM career_point_log l
 LEFT JOIN users a ON a.id = l.admin_id
 WHERE l.user_id = ?
 ORDER BY l.id DESC LIMIT 40"
 );
 $st->execute([(int)$careerPerson['id']]);
 $careerPersonLog = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $careerPersonLog = []; }
 }
 } else {
 
 try {
 $ladderBadges = [];
 foreach (nm_career_ladders() as $steps) {
 foreach ($steps as $s) $ladderBadges[$s['badge']] = true;
 }
 $badgeList = array_keys($ladderBadges);
 if ($badgeList) {
 $in = implode(',', array_fill(0, count($badgeList), '?'));
 $st = $pdo->prepare(
 "SELECT u.id, u.username, u.public_id, u.badge, u.created_at, u.avatar,
 sc.points, sc.staff_since
 FROM users u
 LEFT JOIN staff_career sc ON sc.user_id = u.id
 WHERE LOWER(u.badge) IN ($in)
 ORDER BY COALESCE(sc.points, 0) DESC, u.id DESC
 LIMIT 150"
 );
 $st->execute($badgeList);
 $careerStaff = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
 }
 } catch (Throwable $e) { $careerStaff = []; }
 try {
 $st = $pdo->query(
 "SELECT cp.*, u.username, u.public_id
 FROM career_promotions cp
 LEFT JOIN users u ON u.id = cp.user_id
 WHERE cp.status IN ('pending','awaiting_head','awaiting_director','ready')
 ORDER BY cp.id DESC LIMIT 40"
 );
 $careerQueue = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $careerQueue = []; }
 }
 try {
 $stmt = $pdo->query('SELECT p.*, u.username, u.public_id FROM promotions p LEFT JOIN users u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 50');
 $legacyPromotions = $stmt->fetchAll() ?: [];
 $promotions = $legacyPromotions;
 } catch (Throwable $e) { $legacyPromotions = []; $promotions = []; }
}

if ($section === 'collaborations') {
 try {
 $stmt = $pdo->query('SELECT * FROM collaborations ORDER BY id DESC LIMIT 200');
 $collaborations = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $collaborations = []; }

 $partnerApps = [];
 $partnerCounts = ['new' => 0, 'in_review' => 0, 'approved' => 0, 'rejected' => 0, 'all' => 0];
 try {
 $pdo->exec(
 "CREATE TABLE IF NOT EXISTS partnership_applications (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 pack VARCHAR(32) NOT NULL,
 name VARCHAR(120) NOT NULL,
 contact VARCHAR(190) NOT NULL,
 channel VARCHAR(255) NULL,
 about TEXT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'new',
 admin_note TEXT NULL,
 processed_by INT UNSIGNED NULL,
 processed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_status (status),
 INDEX idx_user (user_id),
 INDEX idx_created (created_at)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
 );
 foreach (['admin_note TEXT NULL', 'processed_by INT UNSIGNED NULL', 'processed_at DATETIME NULL'] as $__cd) {
 try { $pdo->exec('ALTER TABLE partnership_applications ADD COLUMN ' . $__cd); } catch (Throwable $e) {}
 }
 $stP = $pdo->query(
 'SELECT pa.*, u.username AS user_username, u.public_id AS user_public_id
 FROM partnership_applications pa
 LEFT JOIN users u ON u.id = pa.user_id
 ORDER BY FIELD(pa.status, \'new\', \'in_review\', \'approved\', \'rejected\'), pa.id DESC
 LIMIT 300'
 );
 $partnerApps = $stP ? ($stP->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
 $cr = $pdo->query('SELECT status, COUNT(*) AS c FROM partnership_applications GROUP BY status');
 if ($cr) {
 foreach ($cr->fetchAll(PDO::FETCH_ASSOC) as $rowc) {
 $sk = (string)($rowc['status'] ?? '');
 $partnerCounts[$sk] = (int)$rowc['c'];
 $partnerCounts['all'] += (int)$rowc['c'];
 }
 }
 } catch (Throwable $e) {
 error_log('admin partnership load: ' . $e->getMessage());
 $partnerApps = [];
 }
}

if (!function_exists('nm_recruit_statuses')) {
 
 function nm_recruit_statuses(): array {
 return [
 'pending' => ['label' => 'Новая', 'class' => 'rc-st-pending', 'phase' => 'open'],
 'review' => ['label' => 'В работе', 'class' => 'rc-st-review', 'phase' => 'progress'],
 'screening' => ['label' => 'Скрининг', 'class' => 'rc-st-screening', 'phase' => 'progress'],
 'interview' => ['label' => 'Собеседование', 'class' => 'rc-st-interview', 'phase' => 'progress'],
 'test_task' => ['label' => 'Тестовое задание', 'class' => 'rc-st-test', 'phase' => 'progress'],
 'final' => ['label' => 'Финальное решение', 'class' => 'rc-st-final', 'phase' => 'progress'],
 'offer' => ['label' => 'Оффер', 'class' => 'rc-st-offer', 'phase' => 'progress'],
 'approved' => ['label' => 'Принят', 'class' => 'rc-st-approved', 'phase' => 'accepted'],
 'rejected' => ['label' => 'Отказ', 'class' => 'rc-st-rejected', 'phase' => 'rejected'],
 'reserve' => ['label' => 'Резерв', 'class' => 'rc-st-reserve', 'phase' => 'progress'],
 ];
 }
 function nm_recruit_status_meta(string $code): array {
 $all = nm_recruit_statuses();
 return $all[$code] ?? ['label' => $code !== '' ? $code : ' - ', 'class' => 'rc-st-unknown', 'phase' => 'open'];
 }
 function nm_recruit_is_accepted(string $code): bool {
 return (nm_recruit_status_meta($code)['phase'] ?? '') === 'accepted';
 }
 function nm_recruit_is_rejected(string $code): bool {
 return (nm_recruit_status_meta($code)['phase'] ?? '') === 'rejected';
 }
 function nm_recruit_is_terminal(string $code): bool {
 $p = nm_recruit_status_meta($code)['phase'] ?? '';
 return $p === 'accepted' || $p === 'rejected';
 }
}

if ($section === 'recruiting') {
 try {
 try {
 $pdo->exec("ALTER TABLE job_applications ADD COLUMN resume_path VARCHAR(500) NULL DEFAULT NULL");
 } catch (Throwable $e) {}
 try {
 $pdo->exec("ALTER TABLE job_applications ADD COLUMN resume_name VARCHAR(255) NULL DEFAULT NULL");
 } catch (Throwable $e) {}
 $__jaCols = [
 'middle_name' => "ALTER TABLE job_applications ADD COLUMN middle_name VARCHAR(100) NULL DEFAULT NULL",
 'age' => "ALTER TABLE job_applications ADD COLUMN age TINYINT UNSIGNED NULL DEFAULT NULL",
 'birth_date' => "ALTER TABLE job_applications ADD COLUMN birth_date DATE NULL DEFAULT NULL",
 'telegram' => "ALTER TABLE job_applications ADD COLUMN telegram VARCHAR(64) NULL DEFAULT NULL",
 'messenger' => "ALTER TABLE job_applications ADD COLUMN messenger VARCHAR(120) NULL DEFAULT NULL",
 'country' => "ALTER TABLE job_applications ADD COLUMN country VARCHAR(80) NULL DEFAULT NULL",
 'region' => "ALTER TABLE job_applications ADD COLUMN region VARCHAR(120) NULL DEFAULT NULL",
 'city' => "ALTER TABLE job_applications ADD COLUMN city VARCHAR(120) NULL DEFAULT NULL",
 'timezone' => "ALTER TABLE job_applications ADD COLUMN timezone VARCHAR(64) NULL DEFAULT NULL",
 'experience_years' => "ALTER TABLE job_applications ADD COLUMN experience_years TINYINT UNSIGNED NULL DEFAULT NULL",
 'preferred_employment' => "ALTER TABLE job_applications ADD COLUMN preferred_employment VARCHAR(32) NULL DEFAULT NULL",
 'portfolio_url' => "ALTER TABLE job_applications ADD COLUMN portfolio_url VARCHAR(300) NULL DEFAULT NULL",
 ];
 foreach ($__jaCols as $__col => $__sql) {
 try { $pdo->exec($__sql); } catch (Throwable $e) {}
 
 try {
 $pdo->exec("ALTER TABLE job_applications MODIFY COLUMN status VARCHAR(32) NOT NULL DEFAULT 'pending'");
 } catch (Throwable $e) {}
}
 if ($entityId !== null) {
 $stmt = $pdo->prepare(
 'SELECT a.*, u.username, u.public_id, u.email AS user_email, u.badge AS user_badge, t.username AS taken_by_username
 FROM job_applications a
 LEFT JOIN users u ON u.id = a.user_id
 LEFT JOIN users t ON t.id = a.taken_by
 WHERE a.id = ? LIMIT 1'
 );
 $stmt->execute([$entityId]);
 $currentApplication = $stmt->fetch();
 } else {
 $stmt = $pdo->query(
 'SELECT a.*, u.username, u.public_id, t.username AS taken_by_username
 FROM job_applications a
 LEFT JOIN users u ON u.id = a.user_id
 LEFT JOIN users t ON t.id = a.taken_by
 ORDER BY FIELD(a.status, "pending","review","screening","interview","test_task","final","offer","reserve","approved","rejected"), a.created_at DESC
 LIMIT 300'
 );
 $recruitingApps = $stmt->fetchAll() ?: [];
 }
 } catch (Throwable $e) { $recruitingApps = []; }
}

if ($section === 'notifications') {
 try {
 $stmt = $pdo->query('SELECT n.*, u.username, u.public_id FROM system_notifications n LEFT JOIN users u ON u.id = n.user_id ORDER BY n.id DESC LIMIT 300');
 $notifications = $stmt->fetchAll() ?: [];
 } catch (Throwable $e) { $notifications = []; }
}

$verificationApps = [];
$currentVerification = null;
if ($section === 'verification' && ($perm['verification_manage'] ?? false)) {
 try {
 if ($entityId !== null) {
 $stmt = $pdo->prepare(
 'SELECT v.*, u.username, u.public_id, u.email AS user_email
 FROM verification_requests v
 LEFT JOIN users u ON u.id = v.user_id
 WHERE v.id = ? LIMIT 1'
 );
 $stmt->execute([$entityId]);
 $currentVerification = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
 } else {
 $stmt = $pdo->query(
 'SELECT v.*, u.username, u.public_id
 FROM verification_requests v
 LEFT JOIN users u ON u.id = v.user_id
 ORDER BY FIELD(v.status, "pending","approved","rejected"), v.id DESC
 LIMIT 300'
 );
 $verificationApps = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
 }
 } catch (Throwable $e) {
 $verificationApps = [];
 $currentVerification = null;
 }
}

if ($section === 'settings' && $perm['settings_manage']) {
 try {
 $stmt = $pdo->query('SELECT `key`, `value` FROM settings');
 while ($row = $stmt->fetch()) { $settings[$row['key']] = $row['value']; }
 } catch (Throwable $e) { $settings = []; }
}


// - База знаний / Информация - $nm_kb_flash = null;
if ($section === 'info' && isset($_POST['nm_kb_action']) && function_exists('nm_kb_handle_post')) {
 $__kbLvl = function_exists('nm_admin_level') ? (int)nm_admin_level($viewerBadge) : 0;
 if (!empty($viewerIsSystem) || !empty($GLOBALS['nm_admin_full_access'])) {
 $__kbLvl = max($__kbLvl, 10);
 }
 $nm_kb_flash = nm_kb_handle_post($pdo, (int)$viewerId, (string)($viewer['username'] ?? ($currentUser['username'] ?? 'admin')), $__kbLvl);
 if ($nm_kb_flash === null) {
 $redir = '/root/admin/info';
 $aid = (int)($_POST['article_id'] ?? 0);
 if ($aid <= 0 && !empty($GLOBALS['nm_kb_redirect_article'])) {
 $aid = (int)$GLOBALS['nm_kb_redirect_article'];
 }
 if ($aid <= 0 && !empty($_GET['article'])) {
 $aid = (int)$_GET['article'];
 }
 if ($aid > 0) {
 $redir .= '?article=' . $aid;
 }
 if (!headers_sent()) {
 header('Location: ' . $redir);
 exit;
 }
 }
}

$navSections = [
 ['id' => '', 'label' => 'Дашборд', 'icon' => 'dashboard', 'group' => 'overview'],
 ['id' => 'info', 'label' => 'Информация', 'icon' => 'bell', 'group' => 'overview'],
 ['id' => 'tickets', 'label' => 'Обращения', 'icon' => 'tickets', 'group' => 'overview'],
 ['id' => 'users', 'label' => 'Пользователи', 'icon' => 'users', 'group' => 'overview'],
 ['id' => 'notifications', 'label' => 'Уведомления', 'icon' => 'bell', 'group' => 'overview'],

 ['id' => 'administration','label' => 'Администрация', 'icon' => 'users', 'group' => 'staff'],
 ['id' => 'positions', 'label' => 'Должности', 'icon' => 'roles', 'group' => 'staff'],
 ['id' => 'promotions', 'label' => 'Повышения', 'icon' => 'promo_up', 'group' => 'staff'],
 ['id' => 'recruiting', 'label' => 'Рекрутинг', 'icon' => 'recruit', 'group' => 'staff'],

 ['id' => 'support', 'label' => 'Поддержка', 'icon' => 'tickets', 'group' => 'depts'],
 ['id' => 'hr', 'label' => 'Кадры', 'icon' => 'recruit', 'group' => 'depts'],
 ['id' => 'community', 'label' => 'Комьюнити', 'icon' => 'users', 'group' => 'depts'],

 ['id' => 'items', 'label' => 'Товары', 'icon' => 'items', 'group' => 'market'],
 ['id' => 'orders', 'label' => 'Заказы', 'icon' => 'orders', 'group' => 'market'],
 ['id' => 'subscriptions', 'label' => 'Premium', 'icon' => 'subs', 'group' => 'market'],
 ['id' => 'promocodes', 'label' => 'Промокоды', 'icon' => 'promo', 'group' => 'market'],
 ['id' => 'verification', 'label' => 'Верификация', 'icon' => 'moderation', 'group' => 'market'],
 ['id' => 'collaborations','label' => 'Сотрудничество', 'icon' => 'collab', 'group' => 'market'],

 ['id' => 'online', 'label' => 'Онлайн', 'icon' => 'online', 'group' => 'admtools'],
 ['id' => 'inactive', 'label' => 'Неактивы', 'icon' => 'inactive', 'group' => 'admtools'],
 ['id' => 'tasks', 'label' => 'Задания', 'icon' => 'tickets', 'group' => 'admtools'],
 ['id' => 'discipline', 'label' => 'Снятие наказаний','icon' => 'discipline','group' => 'admtools'],
 ['id' => 'offline_issue', 'label' => 'Оффлайн выдача', 'icon' => 'promo', 'group' => 'admtools'],
 ['id' => 'rep_exchange', 'label' => 'Обмен репутации','icon' => 'roles', 'group' => 'admtools'],
 ['id' => 'points_exchange','label' => 'Обмен баллов', 'icon' => 'subs', 'group' => 'admtools'],

 ['id' => 'marketplace_admin','label' => 'Маркетплейс', 'icon' => 'items', 'group' => 'server'],
 ['id' => 'seniority', 'label' => 'Выслуга лет', 'icon' => 'promo_up', 'group' => 'server'],

 ['id' => 'manage_roles', 'label' => 'Выдача ролей', 'icon' => 'roles', 'group' => 'manage'],
 ['id' => 'manage_balance','label' => 'Выдача баланса', 'icon' => 'promo', 'group' => 'manage'],
 ['id' => 'manage_sanctions','label' => 'Выдача наказаний','icon' => 'sanction','group' => 'manage'],
 ['id' => 'manage_online', 'label' => 'Выдача онлайна', 'icon' => 'logs', 'group' => 'manage'],

 ['id' => 'maintenance', 'label' => 'Техработы', 'icon' => 'wrench', 'group' => 'system'],
 ['id' => 'logs', 'label' => 'Логи', 'icon' => 'logs', 'group' => 'system'],
 ['id' => 'settings', 'label' => 'Настройки', 'icon' => 'settings', 'group' => 'system'],
];

$navGroupLabels = [
 'overview' => 'Обзор',
 'staff' => 'Состав',
 'admtools' => 'Администрирование',
 'server' => 'Сервер',
 'manage' => 'Управление',
 'depts' => 'Отделы',
 'market' => 'Платформа',
 'system' => 'Система',
 'main' => 'Основное',
 'work' => 'Работа',
 'dept' => 'Отделы',
];

if (!function_exists('nm_admin_nav_icon')) {
 function nm_admin_nav_icon(string $key): string {
 $s = 'width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
 $icons = [
 'dashboard' => '<svg '.$s.'><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>',
 'tickets' => '<svg '.$s.'><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>',
 'support' => '<svg '.$s.'><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
 'moderation' => '<svg '.$s.'><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>',
 'testers' => '<svg '.$s.'><path d="M9 3h6v2H9z"/><path d="M8 5h8l-1 7H9L8 5z"/><path d="M10 12v7l2 2 2-2v-7"/></svg>',
 'dev' => '<svg '.$s.'><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
 'sales' => '<svg '.$s.'><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>',
 'partners' => '<svg '.$s.'><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
 'marketing' => '<svg '.$s.'><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>',
 'analytics' => '<svg '.$s.'><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
 'community' => '<svg '.$s.'><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
 'hr' => '<svg '.$s.'><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
 'legal' => '<svg '.$s.'><path d="M12 3v18"/><path d="M5 8h14l-1 11H6L5 8z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg>',
 'finance' => '<svg '.$s.'><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
 'content' => '<svg '.$s.'><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
 'osb' => '<svg '.$s.'><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>',
 'usb' => '<svg '.$s.'><circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M2 12h3M19 12h3M4.9 19.1L7 17M17 7l2.1-2.1"/></svg>',
 'management' => '<svg '.$s.'><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>',
 'users' => '<svg '.$s.'><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
 'items' => '<svg '.$s.'><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>',
 'orders' => '<svg '.$s.'><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="9" y1="15" x2="15" y2="15"/></svg>',
 'withdraw' => '<svg '.$s.'><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/><polyline points="7 17 12 22 17 17"/></svg>',
 'promo' => '<svg '.$s.'><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
 'subs' => '<svg '.$s.'><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
 'bell' => '<svg '.$s.'><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
 'recruit' => '<svg '.$s.'><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>',
 'sanction' => '<svg '.$s.'><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
 'promo_up' => '<svg '.$s.'><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
 'collab' => '<svg '.$s.'><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
 'wrench' => '<svg '.$s.'><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>',
 'online' => '<svg '.$s.'><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>',
 'inactive' => '<svg '.$s.'><path d="M2 20h20"/><path d="M5 20V11l7-7 7 7v9"/><path d="M9 20v-4h6v4"/></svg>',
 'discipline' => '<svg '.$s.'><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>',
 'logs' => '<svg '.$s.'><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><line x1="10" y1="9" x2="8" y2="9"/></svg>',
 'roles' => '<svg '.$s.'><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>',
 'settings' => '<svg '.$s.'><circle cx="12" cy="12" r="3"/><path d="M12 1v2M12 21v2M4.22 4.22l1.42 1.42M18.36 18.36l1.42 1.42M1 12h2M21 12h2M4.22 19.78l1.42-1.42M18.36 5.64l1.42-1.42"/></svg>',
 ];
 return $icons[$key] ?? $icons['dashboard'];
 }
}

 $deptCatalog = [
 'support' => [
 'title' => 'Отдел Технической Поддержки',
 'desc' => 'Тикеты, эскалации, смена, база знаний',
 'subs' => [
 'queue' => 'Очередь обращений',
 'escalations' => 'Эскалации',
 'shift' => 'Смена / нагрузка',
 'kb' => 'База знаний',
 ],
 ],
 'moderation' => [
 'title' => 'Отдел Модерации',
 'desc' => 'Жалобы, товары, категории, контент',
 'subs' => [
 'reports' => 'Жалобы',
 'items' => 'Модерация товаров',
 'categories' => 'Категории',
 'queue' => 'Очередь',
 ],
 ],
 'testers' => [
 'title' => 'Отдел Тестировщиков',
 'desc' => 'Задачи, отчёты, иерархия, баг-трекер',
 'subs' => [
 'tasks' => 'Задачи на тест',
 'reports' => 'Отчёты',
 'bugs' => 'Баги',
 'roster' => 'Состав отдела',
 ],
 ],
 'dev' => [
 'title' => 'Отдел Разработки',
 'desc' => 'Релизы, техработы, логи, инциденты',
 'subs' => [
 'releases' => 'Релизы',
 'maintenance' => 'Техработы',
 'logs' => 'Логи',
 'incidents'=> 'Инциденты',
 ],
 ],
 'sales' => [
 'title' => 'Отдел Продаж',
 'desc' => 'Товары, заказы, клиенты, цели',
 'subs' => [
 'orders' => 'Заказы',
 'items' => 'Каталог',
 'clients' => 'Клиенты',
 'targets' => 'Планы',
 ],
 ],
 'partner_sales' => [
 'title' => 'Отдел Партнёрских Продаж',
 'desc' => 'Партнёры, сделки, договоры',
 'subs' => [
 'partners' => 'Партнёры',
 'deals' => 'Сделки',
 'collab' => 'Сотрудничество',
 'pipeline' => 'Воронка',
 ],
 ],
 'marketing' => [
 'title' => 'Отдел Маркетинга',
 'desc' => 'Кампании, промокоды, уведомления, SMM',
 'subs' => [
 'campaigns'=> 'Кампании',
 'promo' => 'Промокоды',
 'notify' => 'Уведомления',
 'smm' => 'SMM',
 ],
 ],
 'analytics' => [
 'title' => 'Аналитический Отдел',
 'desc' => 'Метрики, отчёты, когорты, дашборды',
 'subs' => [
 'overview' => 'Сводка',
 'finance' => 'Финансы',
 'users' => 'Пользователи',
 'reports' => 'Отчёты',
 ],
 ],
 'community' => [
 'title' => 'Комьюнити',
 'desc' => 'События, контент, обращения сообщества',
 'subs' => [
 'events' => 'События',
 'feed' => 'Лента',
 'tickets' => 'Обращения',
 'roles' => 'Роли комьюнити',
 ],
 ],
 'hr' => [
 'title' => 'Отдел Кадров',
 'desc' => 'Рекрутинг, сотрудники, повышения, онбординг',
 'subs' => [
 'recruiting' => 'Рекрутинг',
 'staff' => 'Сотрудники',
 'promotions' => 'Повышения',
 'onboarding' => 'Онбординг',
 ],
 ],
 'legal' => [
 'title' => 'Юридический Отдел',
 'desc' => 'Санкции, претензии, документы, compliance',
 'subs' => [
 'sanctions'=> 'Санкции',
 'banlist' => 'Банлист',
 'claims' => 'Претензии',
 'docs' => 'Документы',
 'compliance' => 'Compliance',
 ],
 ],
 'finance' => [
 'title' => 'Финансовый Отдел',
 'desc' => 'Выводы, платежи, подписки, сверки',
 'subs' => [
 'withdrawals' => 'Выводы',
 'orders' => 'Платежи / заказы',
 'subs' => 'Подписки',
 'reconcile'=> 'Сверки',
 ],
 ],
 'content' => [
 'title' => 'Контент-Отдел',
 'desc' => 'Публикации, модерация, категории, галерея',
 'subs' => [
 'publish' => 'Публикации',
 'moderation' => 'Модерация',
 'categories' => 'Категории',
 'media' => 'Медиа',
 ],
 ],
 'osb' => [
 'title' => 'Модерация',
 'desc' => 'Обеспечение безопасности, блокировки, мониторинг',
 'subs' => [
 'sanctions'=> 'Санкции',
 'banlist' => 'Банлист',
 'blocks' => 'Блокировки',
 'monitor' => 'Мониторинг',
 'reports' => 'Отчёты',
 ],
 ],
 'usb' => [
 'title' => 'Тех. Поддержка',
 'desc' => 'Управление безопасностью, аудит, инциденты',
 'subs' => [
 'audit' => 'Аудит',
 'incidents'=> 'Инциденты',
 'access' => 'Доступы',
 'logs' => 'Логи безопасности',
 ],
 ],
 'management' => [
 'title' => 'Менеджмент',
 'desc' => 'Структура, KPI, роли, решения руководства',
 'subs' => [
 'structure'=> 'Структура',
 'kpi' => 'KPI',
 'roles' => 'Роли',
 'decisions'=> 'Решения',
 ],
 ],
 ];

 
 $deptSubLinks = [
 'support' => [
 'queue' => [['/root/admin/tickets?dept=support', 'Все обращения поддержки'], ['/root/admin/tickets?status=wait_support', 'Ожидают ответа']],
 'escalations' => [['/root/admin/tickets?status=wait_head', 'Эскалация руководству'], ['/root/admin/tickets?status=escalated', 'Эскалированные']],
 'shift' => [['/root/admin/tickets?status=wait_support', 'Открытые тикеты']],
 'kb' => [],
 ],
 'moderation' => [
 'reports' => [['/root/admin/moderation?tab=reports', 'Жалобы']],
 'items' => [['/root/admin/moderation?tab=items', 'Товары на модерации'], ['/root/admin/items', 'Все товары']],
 'categories' => [['/root/admin/moderation', 'Модерация']],
 'queue' => [['/root/admin/moderation', 'Очередь модерации']],
 ],
 'testers' => [
 'tasks' => [],
 'reports' => [],
 'bugs' => [['/root/admin/tickets?dept=support', 'Тикеты / баги']],
 'roster' => [['/root/admin/roles', 'Роли тестировщиков']],
 ],
 'dev' => [
 'releases' => [],
 'maintenance' => [['/root/admin/maintenance', 'Техработы']],
 'logs' => [['/root/admin/logs', 'Системные логи']],
 'incidents' => [['/root/admin/tickets?dept=security', 'Инциденты']],
 ],
 'sales' => [
 'orders' => [['/root/admin/orders', 'Заказы']],
 'items' => [['/root/admin/items', 'Каталог']],
 'clients' => [['/root/admin/users', 'Пользователи']],
 'targets' => [],
 ],
 'partner_sales' => [
 'partners' => [['/root/admin/collaborations', 'Сотрудничество']],
 'deals' => [['/root/admin/orders', 'Заказы']],
 'collab' => [['/root/admin/collaborations', 'Заявки']],
 'pipeline' => [],
 ],
 'marketing' => [
 'campaigns' => [['/root/admin/promotions', 'Акции / повышения']],
 'promo' => [['/root/admin/promocodes', 'Промокоды']],
 'notify' => [['/root/admin/notifications', 'Уведомления']],
 'smm' => [],
 ],
 'analytics' => [
 'overview' => [['/root/admin', 'Дашборд']],
 'finance' => [['/root/admin/orders', 'Заказы'], ['/root/admin/withdrawals', 'Выводы']],
 'users' => [['/root/admin/users', 'Пользователи']],
 'reports' => [['/root/admin/logs', 'Логи']],
 ],
 'community' => [
 'events' => [],
 'feed' => [],
 'tickets' => [['/root/admin/tickets', 'Обращения']],
 'roles' => [['/root/admin/roles', 'Роли']],
 ],
 'hr' => [
 'recruiting' => [['/root/admin/recruiting', 'Заявки рекрутинга']],
 'staff' => [['/root/admin/users', 'Пользователи'], ['/root/admin/roles', 'Роли']],
 'promotions' => [['/root/admin/promotions', 'Повышения']],
 'onboarding' => [],
 ],
 'legal' => [
 'sanctions' => [['/root/admin/sanctions', 'Санкции']],
 'banlist' => [['/root/admin/banlist', 'Банлист']],
 'claims' => [['/root/admin/moderation?tab=reports', 'Жалобы']],
 'docs' => [],
 'compliance' => [],
 ],
 'finance' => [
 'withdrawals' => [['/root/admin/withdrawals', 'Выводы']],
 'orders' => [['/root/admin/orders', 'Заказы']],
 'subs' => [['/root/admin/subscriptions', 'Подписки']],
 'reconcile' => [],
 ],
 'content' => [
 'publish' => [['/root/admin/items', 'Товары / публикации']],
 'moderation' => [['/root/admin/moderation', 'Модерация']],
 'categories' => [['/root/admin/moderation', 'Категории']],
 'media' => [],
 ],
 'osb' => [
 'sanctions' => [['/root/admin/sanctions', 'Санкции']],
 'banlist' => [['/root/admin/banlist', 'Банлист']],
 'blocks' => [['/root/admin/users', 'Пользователи / блокировки']],
 'monitor' => [['/root/admin/logs', 'Логи']],
 'reports' => [['/root/admin/moderation?tab=reports', 'Жалобы']],
 ],
 'usb' => [
 'audit' => [['/root/admin/logs', 'Логи аудита']],
 'incidents' => [['/root/admin/tickets?dept=security', 'Инциденты']],
 'access' => [['/root/admin/roles', 'Роли и доступы']],
 'logs' => [['/root/admin/logs', 'Логи']],
 ],
 'management' => [
 'structure' => [['/root/admin/roles', 'Иерархия ролей']],
 'kpi' => [['/root/admin', 'Дашборд']],
 'roles' => [['/root/admin/roles', 'Роли']],
 'decisions' => [['/root/admin/settings', 'Настройки']],
 ],
 ];

if (!isset($deptCatalog) || !is_array($deptCatalog)) { $deptCatalog = []; }
if (!isset($deptSubLinks) || !is_array($deptSubLinks)) { $deptSubLinks = []; }

?>

<style>
.ad-nav-ic {
 display: inline-flex;
 align-items: center;
 justify-content: center;
 width: 20px !important;
 height: 20px;
 opacity: .7 !important;
 flex-shrink: 0;
}
.ad-nav-ic svg { display: block; }
.ad-nav-item.active .ad-nav-ic { opacity: 1 !important; color: #3b9eff; }

.ad-side {
 width: 248px !important;
 background: #0e0e12 !important;
 border-right: 1px solid #1e1e24 !important;
 display: flex;
 flex-direction: column;
 padding: 0 0 16px !important;
}
.ad-side-brand {
 display: flex;
 align-items: center;
 gap: 12px;
 padding: 18px 16px 16px;
 border-bottom: 1px solid #1e1e24;
 margin-bottom: 8px;
}
.ad-side-logo {
 width: 38px; height: 38px;
 border-radius: 11px;
 background: linear-gradient(145deg, rgba(0,119,255,.28), rgba(0,50,180,.08));
 border: 1px solid rgba(0,119,255,.4);
 color: #3b9eff;
 font-weight: 900;
 font-size: .75rem;
 display: flex;
 align-items: center;
 justify-content: center;
 box-shadow: 0 0 20px rgba(0,119,255,.25);
 letter-spacing: -.5px;
}
.ad-side-brand strong {
 display: block;
 color: #fff;
 font-size: .9rem;
 font-weight: 800;
 letter-spacing: -.3px;
}
.ad-side-brand span {
 font-size: .7rem;
 color: #6b6b73;
}
.ad-nav-group {
 font-size: .62rem;
 font-weight: 700;
 text-transform: uppercase;
 letter-spacing: 1.1px;
 color: #4a4a52;
 padding: 12px 12px 4px;
}
.ad-nav-item {
 border-radius: 10px !important;
 padding: 10px 12px !important;
 font-weight: 600 !important;
}
.ad-nav-item.active {
 background: rgba(0,119,255,.12) !important;
 color: #3b9eff !important;
 border: 1px solid rgba(0,119,255,.28);
}
.ad-side-foot {
 margin-top: auto;
 padding: 14px 16px 8px;
 border-top: 1px solid #1e1e24;
}
.ad-side-role-label {
 font-size: .65rem;
 font-weight: 700;
 text-transform: uppercase;
 letter-spacing: .8px;
 color: #5a5a62;
 margin-bottom: 8px;
}

/* Cards polish */
.ad-stat {
 border-radius: 14px !important;
 background: #121216 !important;
 border-color: #1e1e24 !important;
}
.ad-stat-value { font-weight: 900 !important; }
.ad-table-wrap {
 border-radius: 14px !important;
 background: #121216 !important;
 border-color: #1e1e24 !important;
}
.ad-box {
 border-radius: 14px !important;
 background: #121216 !important;
 border: 1px solid #1e1e24;
}
.ad-btn {
 border-radius: 10px !important;
 font-weight: 700 !important;
}
.ad-btn-primary {
 background: linear-gradient(135deg, #0077ff, #004cff) !important;
 border: none !important;
}
.ad-title { font-weight: 900 !important; letter-spacing: -.4px !important; }

/* Ticket dept chips */
.ad-dept-tabs {
 display: flex;
 flex-wrap: wrap;
 gap: 8px;
 margin-bottom: 16px;
}
.ad-dept-tab {
 padding: 8px 14px;
 border-radius: 999px;
 font-size: .78rem;
 font-weight: 700;
 text-decoration: none;
 color: #9a9aa2;
 background: #121216;
 border: 1px solid #1e1e24;
 transition: all .15s;
}
.ad-dept-tab:hover { color: #fff; border-color: #3a3a44; }
.ad-dept-tab.active {
 color: #3b9eff;
 border-color: rgba(0,119,255,.4);
 background: rgba(0,119,255,.1);
}

@media (max-width: 900px) {
 .ad-side { width: 100% !important; border-right: none !important; border-bottom: 1px solid #1e1e24; }
 .ad-wrap { flex-direction: column; }
}

.ad-wrap { display: flex; min-height: calc(100vh - 70px); width: 100%; max-width: 100%; }
.ad-side {
 width: 220px;
 flex-shrink: 0;
 background: var(--bg2, #141416);
 border-right: 1px solid var(--border, #2a2a2e);
 padding-bottom: 24px;
}
.ad-side-title {
 padding: 18px 18px 10px;
 font-size: .7rem;
 font-weight: 600;
 letter-spacing: .06em;
 text-transform: uppercase;
 color: var(--white3, #777);
}
.ad-nav { display: flex; flex-direction: column; gap: 2px; padding: 0 10px; }
.ad-nav-item {
 display: flex; align-items: center; gap: 10px;
 padding: 9px 12px;
 border-radius: 8px;
 color: var(--white2, #aaa);
 text-decoration: none;
 font-size: .88rem;
 font-weight: 500;
 transition: background .15s, color .15s;
}
.ad-nav-item:hover { background: rgba(255,255,255,.04); color: #fff; }
.ad-nav-item.active {
 background: rgba(43,108,255,.14);
 color: #8bb4ff;
}
.ad-nav-ic { opacity: .65; width: 18px; text-align: center; }
.ad-nav-item.active .ad-nav-ic { opacity: 1; }

.ad-main { flex: 1; padding: 24px 24px 50px; min-width: 0; overflow-x: auto; max-width: none; width: 100%; }
.ad-header { margin-bottom: 22px; }
.ad-title { font-size: 1.45rem; font-weight: 700; margin: 0 0 4px; letter-spacing: -.02em; }
.ad-sub { font-size: .88rem; color: var(--white3, #888); }

.ad-flash {
 padding: 12px 16px;
 border-radius: 8px;
 margin-bottom: 18px;
 font-size: .9rem;
 font-weight: 500;
}
.ad-flash-success { background: rgba(34,197,94,.12); border: 1px solid rgba(34,197,94,.25); color: #4ade80; }
.ad-flash-error { background: rgba(239,68,68,.12); border: 1px solid rgba(239,68,68,.25); color: #f87171; }

.ad-stats {
 display: grid;
 grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
 gap: 12px;
 margin-bottom: 28px;
}
.ad-stat {
 background: var(--bg2, #161618);
 border: 1px solid var(--border, #2a2a2e);
 border-radius: 10px;
 padding: 16px 18px;
 transition: border-color .15s;
}
.ad-stat:hover { border-color: rgba(255,255,255,.12); }
.ad-stat-label {
 font-size: .72rem;
 font-weight: 500;
 text-transform: uppercase;
 letter-spacing: .04em;
 color: var(--white3, #777);
 margin-bottom: 6px;
}
.ad-stat-value { font-size: 1.4rem; font-weight: 700; letter-spacing: -.02em; }
.ad-stat-warn { color: #fbbf24; }
.ad-stat-green { color: #4ade80; }

.ad-section-title { font-size: 1rem; font-weight: 600; margin: 24px 0 12px; }

.ad-table-wrap {
 background: var(--bg2, #161618);
 border: 1px solid var(--border, #2a2a2e);
 border-radius: 10px;
 overflow-x: auto;
 overflow-y: visible;
 -webkit-overflow-scrolling: touch;
 width: 100%;
}
.ad-table {
 width: max-content;
 min-width: 100%;
 border-collapse: collapse;
 font-size: .88rem;
 table-layout: auto;
}
.ad-table th {
 text-align: left;
 padding: 12px 18px;
 font-size: .72rem;
 font-weight: 600;
 text-transform: uppercase;
 letter-spacing: .04em;
 color: var(--white3, #777);
 background: rgba(0,0,0,.25);
 border-bottom: 1px solid var(--border, #2a2a2e);
 white-space: nowrap;
}
.ad-table td {
 padding: 12px 18px;
 border-bottom: 1px solid var(--border, #2a2a2e);
 color: var(--white2, #bbb);
 vertical-align: middle;
 white-space: nowrap;
}
/* Тема/название - можно переносить, но с запасом ширины */
.ad-table td:nth-child(2),
.ad-table th:nth-child(2) {
 white-space: normal;
 min-width: 200px;
 max-width: 360px;
}
.ad-table tr:last-child td { border-bottom: none; }
.ad-table tr:hover td { background: rgba(255,255,255,.02); }

.ad-code {
 font-family: ui-monospace, monospace;
 font-size: .78rem;
 color: var(--white3, #888);
 background: rgba(255,255,255,.04);
 padding: 2px 6px;
 border-radius: 4px;
}
.ad-user-link { color: #8bb4ff; text-decoration: none; font-weight: 500; }
.ad-user-link:hover { text-decoration: underline; }
.ad-chip {
 display: inline-block;
 padding: 2px 8px;
 border-radius: 5px;
 font-size: .74rem;
 background: rgba(255,255,255,.06);
 color: var(--white2, #aaa);
}

.ad-btn {
 display: inline-flex; align-items: center; justify-content: center; gap: 5px;
 padding: 7px 13px;
 border-radius: 7px;
 font-size: .83rem;
 font-weight: 500;
 border: 1px solid var(--border, #333);
 background: var(--bg3, #1e1e22);
 color: var(--white2, #ccc);
 cursor: pointer;
 text-decoration: none;
 transition: background .15s, border-color .15s, color .15s;
}
.ad-btn:hover { background: rgba(255,255,255,.06); color: #fff; border-color: rgba(255,255,255,.15); }
.ad-btn-sm { padding: 4px 9px; font-size: .78rem; }
.ad-btn-primary { background: #2b6cff; border-color: #2b6cff; color: #fff; }
.ad-btn-primary:hover { background: #1a5aef; border-color: #1a5aef; color: #fff; }
.ad-btn-outline { background: transparent; }

.ad-form { display: flex; flex-direction: column; gap: 10px; }
.ad-label { display: block; font-size: .76rem; font-weight: 500; color: var(--white3, #888); margin-bottom: 4px; }
.tk-input, .tk-select {
 width: 100%;
 padding: 9px 12px;
 border-radius: 7px;
 border: 1px solid var(--border, #333);
 background: var(--bg, #0e0e10);
 color: #fff;
 font-size: .88rem;
 outline: none;
}
.tk-input:focus, .tk-select:focus { border-color: #2b6cff; }

.ad-box {
 background: var(--bg2, #161618);
 border: 1px solid var(--border, #2a2a2e);
 border-radius: 10px;
 padding: 18px;
 margin-bottom: 14px;
}
.ad-box-title { font-size: .92rem; font-weight: 600; margin-bottom: 12px; }
.ad-info-list { list-style: none; padding: 0; margin: 0; }
.ad-info-list li {
 display: flex; justify-content: space-between;
 padding: 7px 0;
 border-bottom: 1px solid var(--border, #2a2a2e);
 font-size: .86rem;
}
.ad-info-list li:last-child { border-bottom: none; }
.ad-info-list span { color: var(--white3, #888); }
.ad-info-list strong { color: #fff; font-weight: 500; }

.ad-empty {
 padding: 40px 20px;
 text-align: center;
 color: var(--white3, #777);
 font-size: .92rem;
 background: var(--bg2, #161618);
 border: 1px dashed var(--border, #2a2a2e);
 border-radius: 10px;
}

/* Полноэкранный контейнер модалки (тикеты, санкции и т.п.) - по центру */
.ad-modal {
 position: fixed;
 inset: 0;
 z-index: 9999;
 display: flex;
 align-items: center;
 justify-content: center;
 padding: 16px;
 box-sizing: border-box;
}
.ad-modal-overlay {
 position: absolute;
 inset: 0;
 background: rgba(0,0,0,.72);
 backdrop-filter: blur(6px);
}
.ad-modal-box {
 position: relative;
 background: var(--bg2, #121216);
 border: 1px solid var(--border, #2a2a2e);
 border-radius: 16px;
 padding: 22px 22px 18px;
 width: 100%;
 max-width: 420px;
 margin: 0 auto;
 z-index: 1;
 max-height: 90vh;
 overflow-y: auto;
 box-shadow: 0 24px 60px rgba(0,0,0,.55);
 box-sizing: border-box;
}
.ad-modal-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; gap: 12px; }
.ad-modal-title { font-size: 1.1rem; font-weight: 700; color: #f0f0f2; }
.ad-modal-close { background: none; border: none; color: var(--white3); font-size: 1.6rem; cursor: pointer; line-height: 1; flex-shrink: 0; }

.ad-tabs {
 display: flex; gap: 4px;
 border-bottom: 1px solid var(--border, #2a2a2a);
 margin-bottom: 18px; flex-wrap: wrap;
}
.ad-tab {
 padding: 10px 16px; color: var(--white3, #888); text-decoration: none;
 font-size: .88rem; border-bottom: 2px solid transparent; margin-bottom: -1px;
 display: inline-flex; align-items: center; gap: 6px;
}
.ad-tab:hover { color: #fff; }
.ad-tab.active { color: #fff; border-bottom-color: #2b6cff; font-weight: 600; }
.ad-tab .badge {
 background: #ff3b3b; color: #fff; font-size: .68rem;
 padding: 1px 6px; border-radius: 8px; font-weight: 700;
}

.ad-notif-item {
 display: flex; gap: 12px; padding: 14px;
 border: 1px solid var(--border, #2a2a2a);
 border-radius: 10px; margin-bottom: 10px;
 background: var(--bg2, #161616);
}
.ad-notif-icon {
 width: 36px; height: 36px; border-radius: 50%;
 display: flex; align-items: center; justify-content: center;
 font-size: 1rem; flex-shrink: 0;
}
.ad-notif-icon.info { background: rgba(43,108,255,.15); color: #6ea8ff; }
.ad-notif-icon.success { background: rgba(22,163,74,.15); color: #4ade80; }
.ad-notif-icon.warning { background: rgba(245,158,11,.15); color: #fbbf24; }
.ad-notif-icon.danger { background: rgba(220,38,38,.15); color: #f87171; }
.ad-notif-icon.system { background: rgba(139,92,246,.15); color: #a78bfa; }
.ad-notif-body { flex: 1; min-width: 0; }
.ad-notif-title { font-weight: 600; font-size: .92rem; margin-bottom: 4px; }
.ad-notif-text { font-size: .84rem; color: var(--white2); line-height: 1.5; }
.ad-notif-meta { font-size: .75rem; color: var(--white3); margin-top: 6px; display: flex; gap: 12px; flex-wrap: wrap; }

.ad-perm-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px,1fr)); gap: 8px; }
.ad-perm-item { display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 8px; background: rgba(255,255,255,.03); font-size: .85rem; }
.ad-perm-item.on { background: rgba(22,163,74,.1); color: #4ade80; }
.ad-perm-item.off { color: var(--white3); }
.ad-perm-dot { width: 8px; height: 8px; border-radius: 50%; background: #555; }
.ad-perm-item.on .ad-perm-dot { background: #4ade80; }

.ad-user-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.ad-search-form { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
.ad-search-form input[type="text"] {
 flex: 1; min-width: 180px;
 padding: 9px 12px;
 border-radius: 7px;
 border: 1px solid var(--border, #333);
 background: var(--bg2, #161618);
 color: #fff;
 font-size: .88rem;
}
.ad-roles-grid { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; }
.ad-role-item {
 display: flex; align-items: center; gap: 8px;
 background: var(--bg2, #161618);
 border: 1px solid var(--border, #2a2a2e);
 border-radius: 8px;
 padding: 8px 12px;
}
.ad-role-code { font-size: .72rem; color: var(--white3, #777); font-family: ui-monospace, monospace; }

.ad-ticket-grid { display: grid; grid-template-columns: 1fr 280px; gap: 16px; }
@media (max-width: 900px) {
 .ad-ticket-grid { grid-template-columns: 1fr; }
 .ad-user-grid { grid-template-columns: 1fr; }
 .ad-side { width: 200px; }
 .ad-main { padding: 16px; }
}
</style>

<section class="ad-wrap">
 
<style>
.nm-cselect{position:relative;width:100%;user-select:none}
.nm-cselect-btn{width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;padding:10px 12px;border-radius:12px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.04);color:#fff;cursor:pointer;font-size:13px;text-align:left}
.nm-cselect-btn:hover{border-color:rgba(96,165,250,.45)}
.nm-cselect-menu{display:none;position:absolute;z-index:50;left:0;right:0;top:calc(100% + 6px);max-height:280px;overflow:auto;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:#12141c;box-shadow:0 18px 40px rgba(0,0,0,.45);padding:6px}
.nm-cselect.open .nm-cselect-menu{display:block}
.nm-cselect-group{font-size:11px;letter-spacing:.06em;text-transform:uppercase;opacity:.45;padding:8px 10px 4px}
.nm-cselect-item{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:10px;cursor:pointer;font-size:13px}
.nm-cselect-item:hover,.nm-cselect-item.active{background:rgba(96,165,250,.14)}
.nm-cselect-pill{display:inline-flex;padding:3px 8px;border-radius:999px;font-size:10px;font-weight:800;color:#fff}
.nm-cselect input[type=hidden]{display:none}
</style>
<script>
document.addEventListener('click',function(e){
 document.querySelectorAll('.nm-cselect.open').forEach(function(el){
 if(!el.contains(e.target)) el.classList.remove('open');
 });
});
function nmCSelectToggle(id){var el=document.getElementById(id);if(!el)return;el.classList.toggle('open');}
function nmCSelectPick(id,value,label){
 var el=document.getElementById(id);if(!el)return;
 var hid=el.querySelector('input[type=hidden]');
 var btn=el.querySelector('.nm-cselect-val');
 if(hid) hid.value=value;
 if(btn) btn.textContent=label;
 el.querySelectorAll('.nm-cselect-item').forEach(function(it){it.classList.toggle('active',it.getAttribute('data-value')===value);});
 el.classList.remove('open');
}
</script>

<style id="nm-adm-tools-ui">
.ad-label{color:rgba(255,255,255,.55)!important;font-size:12px;margin-bottom:6px;display:block}

:root{
 --nm-bg:#0b0c10;
 --nm-card:#12131a;
 --nm-card2:#161822;
 --nm-line:rgba(255,255,255,.08);
 --nm-text:#f3f4f6;
 --nm-muted:rgba(243,244,246,.55);
 --nm-purple:#8b5cf6;
 --nm-purple2:#7c3aed;
 --nm-purple-soft:rgba(139,92,246,.18);
}
.nm-app-head{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:18px}
.nm-app-title{font-size:24px;font-weight:800;color:var(--nm-text);display:flex;align-items:center;gap:10px;letter-spacing:-.02em}
.nm-app-sub{color:var(--nm-muted);font-size:13px;margin-top:4px}
.nm-chip-row{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}
.nm-chip{
 display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;
 border:1px solid var(--nm-line);background:rgba(255,255,255,.03);font-size:12px;color:var(--nm-muted);
 text-decoration:none;font-weight:600;
}
.nm-chip:hover{color:var(--nm-text);border-color:rgba(255,255,255,.16)}
.nm-chip.active{background:var(--nm-purple-soft);border-color:rgba(167,139,250,.45);color:#fff}
.nm-btn-purple{
 background:linear-gradient(135deg,#9b6dff 0%,#7c3aed 100%);
 border:1px solid rgba(167,139,250,.35);color:#fff;padding:11px 18px;border-radius:14px;
 font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:8px;
 box-shadow:0 8px 24px rgba(124,58,237,.28);font-size:13px;
}
.nm-btn-purple:hover{filter:brightness(1.06)}
.nm-btn-purple:disabled{opacity:.45;cursor:not-allowed;filter:none}
.nm-card-panel{
 border-radius:20px;border:1px solid var(--nm-line);
 background:linear-gradient(180deg,rgba(255,255,255,.04),rgba(255,255,255,.015));
 padding:18px;color:var(--nm-text);
}
.nm-rate{
 display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:999px;
 font-size:12px;font-weight:700;border:1px solid var(--nm-line);background:rgba(0,0,0,.25);color:#e5e7eb;
}
.nm-target{
 border-radius:16px;border:1px solid var(--nm-line);padding:14px 10px;cursor:pointer;
 background:rgba(0,0,0,.28);text-align:center;color:var(--nm-text);transition:.15s ease;
}
.nm-target:hover{border-color:rgba(167,139,250,.35)}
.nm-target.active{border-color:rgba(167,139,250,.65);background:rgba(124,58,237,.18);box-shadow:0 0 0 1px rgba(139,92,246,.2)}
.nm-task-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px}
.nm-task-card{
 border-radius:20px;border:1px solid var(--nm-line);
 background:linear-gradient(180deg,rgba(255,255,255,.05),rgba(18,19,26,.9));
 padding:16px;display:flex;flex-direction:column;gap:10px;min-height:230px;color:var(--nm-text);
}
.nm-task-card .reward{font-size:12px;font-weight:800;color:#c4b5fd}
.nm-progress{height:6px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}
.nm-progress>i{display:block;height:100%;background:linear-gradient(90deg,#fbbf24,#f59e0b)}
.nm-status-rej{color:#fca5a5;border:1px solid rgba(248,113,113,.4);background:rgba(127,29,29,.25);padding:4px 10px;border-radius:999px;font-size:11px;font-weight:700}
.nm-status-exp{color:rgba(255,255,255,.6);border:1px solid rgba(255,255,255,.14);padding:4px 10px;border-radius:999px;font-size:11px}
.nm-status-ok{color:#86efac;border:1px solid rgba(74,222,128,.35);background:rgba(20,83,45,.25);padding:4px 10px;border-radius:999px;font-size:11px}
.nm-status-pend{color:#c4b5fd;border:1px solid rgba(167,139,250,.4);background:rgba(76,29,149,.2);padding:4px 10px;border-radius:999px;font-size:11px}
.nm-adm-pill{
 display:inline-flex;align-items:center;justify-content:center;padding:5px 11px;border-radius:999px;
 font-size:11px;font-weight:800;color:#fff!important;border:1px solid rgba(255,255,255,.1);
 text-shadow:0 1px 2px rgba(0,0,0,.35);
}
.nm-cselect{position:relative;width:100%;user-select:none;z-index:5}
.nm-cselect.open{z-index:200}
.nm-cselect-btn{
 width:100%;display:flex;align-items:center;justify-content:space-between;gap:10px;
 padding:12px 14px;border-radius:14px;border:1px solid rgba(255,255,255,.12);
 background:#0f1118;color:#fff;cursor:pointer;font-size:13px;text-align:left;
}
.nm-cselect-btn:hover{border-color:rgba(167,139,250,.45)}
.nm-cselect-menu{
 display:none;position:absolute;z-index:250;left:0;right:0;top:calc(100% + 6px);
 max-height:320px;overflow:auto;border-radius:16px;border:1px solid rgba(255,255,255,.14);
 background:#0f1118;box-shadow:0 22px 50px rgba(0,0,0,.65);padding:6px;
}
.nm-cselect.open .nm-cselect-menu{display:block}
.nm-card-panel{overflow:visible!important}
.nm-app-head + .nm-card-panel, .ad-main .nm-card-panel{overflow:visible!important}
.ad-main{overflow:visible!important}
.nm-cselect-group{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:rgba(255,255,255,.4);padding:8px 10px 4px}
.nm-cselect-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:12px;cursor:pointer;font-size:13px;color:#fff}
.nm-cselect-item:hover,.nm-cselect-item.active{background:rgba(139,92,246,.18)}
.nm-cselect-pill{display:inline-flex;padding:3px 8px;border-radius:999px;font-size:10px;font-weight:800;color:#fff}
.nm-cselect input[type=hidden]{display:none}
.nm-empty-box{
 text-align:center;padding:48px 16px;border:1.5px dashed rgba(255,255,255,.12);border-radius:18px;
 color:rgba(255,255,255,.45);background:rgba(0,0,0,.15);
}
.nm-empty-box .ico{width:48px;height:48px;border-radius:14px;margin:0 auto 12px;display:flex;align-items:center;justify-content:center;
 background:rgba(139,92,246,.15);border:1px solid rgba(167,139,250,.25);color:#c4b5fd;font-size:20px}
/* harden native inputs in these sections */
.nm-card-panel .tk-input,.nm-card-panel .tk-select,
.ad-main .tk-input,.ad-main .tk-select{
 background:#0f1118!important;color:#fff!important;border:1px solid rgba(255,255,255,.12)!important;
 border-radius:12px!important;
}
.ad-main .ad-btn{
 background:rgba(255,255,255,.06)!important;color:#fff!important;border:1px solid rgba(255,255,255,.12)!important;
}
.ad-main .ad-btn-primary,.ad-main .nm-btn-purple{
 background:linear-gradient(135deg,#9b6dff,#7c3aed)!important;border-color:rgba(167,139,250,.35)!important;color:#fff!important;
}
.ad-table{color:#e5e7eb}
.ad-table th{color:rgba(255,255,255,.45)!important;font-size:11px;letter-spacing:.06em;text-transform:uppercase}
.ad-table td{border-color:rgba(255,255,255,.06)!important}
</style>
<aside class="ad-side">
 <div class="ad-side-brand">
 <div class="ad-side-logo">NM</div>
 <div>
 <strong>NULLMARKET</strong>
 <span>Админ-панель</span>
 </div>
 </div>
 <div class="ad-nav" id="nmAdminNav">
 <style>
 .ad-nav-cat{margin:6px 0 4px}
 .ad-nav-cat-btn{width:100%;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:8px 12px;border:0;border-radius:10px;background:transparent;color:rgba(255,255,255,.55);font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;cursor:pointer}
 .ad-nav-cat-btn:hover{color:rgba(255,255,255,.85);background:rgba(255,255,255,.04)}
 .ad-nav-cat-btn .chev{transition:transform .18s ease;opacity:.6}
 .ad-nav-cat.collapsed .chev{transform:rotate(-90deg)}
 .ad-nav-cat.collapsed .ad-nav-cat-body{display:none}
 .ad-nav-cat-body{display:flex;flex-direction:column;gap:2px;padding:0 0 4px}
 </style>
 <?php
 $navByGroup = [];
 foreach ($navSections as $nav) {
 if (!nm_admin_can_section((string)$nav['id'], $viewerBadge, $perm, $deptSectionAccess)) continue;
 $g = (string)($nav['group'] ?? 'main');
 $navByGroup[$g][] = $nav;
 }
 foreach ($navByGroup as $g => $items):
 $gl = $navGroupLabels[$g] ?? $g;
 $catId = 'navcat_' . preg_replace('/[^a-z0-9_]/', '', $g);
 $hasActive = false;
 foreach ($items as $nav) {
 if ($nav['id'] === '') { if ($section === '') $hasActive = true; }
 elseif ($nav['id'] === 'tickets' && in_array($section, ['tickets','ticket'], true)) $hasActive = true;
 elseif ($nav['id'] === 'users' && in_array($section, ['users','user'], true)) $hasActive = true;
 elseif ($section === $nav['id']) $hasActive = true;
 }
 ?>
 <div class="ad-nav-cat <?= $hasActive ? '' : '' ?>" data-cat="<?= e($catId) ?>" id="<?= e($catId) ?>">
 <button type="button" class="ad-nav-cat-btn" onclick="nmToggleNavCat('<?= e($catId) ?>')">
 <span><?= e($gl) ?></span>
 <span class="chev">▾</span>
 </button>
 <div class="ad-nav-cat-body">
 <?php foreach ($items as $nav):
 $isActive = false;
 if ($nav['id'] === '') { $isActive = $section === ''; }
 elseif ($nav['id'] === 'tickets') { $isActive = in_array($section, ['tickets','ticket'], true); }
 elseif ($nav['id'] === 'users') { $isActive = in_array($section, ['users','user'], true); }
 elseif ($nav['id'] === 'recruiting') { $isActive = in_array($section, ['recruiting'], true); }
 else { $isActive = $section === $nav['id']; }
 $href = $nav['id'] === '' ? '/root/admin' : '/root/admin/' . $nav['id'];
 ?>
 <a href="<?= e($href) ?>" class="ad-nav-item <?= $isActive ? 'active' : '' ?>">
 <span class="ad-nav-ic"><?= nm_admin_nav_icon((string)$nav['icon']) ?></span>
 <span><?= e($nav['label']) ?></span>
 </a>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endforeach; ?>
 <script>
 (function(){
 try {
 var raw = localStorage.getItem('nm_admin_nav_collapsed') || '{}';
 var st = JSON.parse(raw);
 document.querySelectorAll('.ad-nav-cat').forEach(function(el){
 var id = el.getAttribute('data-cat');
 if (st[id]) el.classList.add('collapsed');
 });
 } catch(e) {}
 })();
 function nmToggleNavCat(id){
 var el = document.getElementById(id);
 if (!el) return;
 el.classList.toggle('collapsed');
 try {
 var st = {};
 try { st = JSON.parse(localStorage.getItem('nm_admin_nav_collapsed')||'{}'); } catch(e) {}
 st[id] = el.classList.contains('collapsed');
 localStorage.setItem('nm_admin_nav_collapsed', JSON.stringify(st));
 } catch(e) {}
 }
 </script>
 </div>
 <div class="ad-side-foot">
 <?php if (!empty($perm['items_moderate']) || !empty($perm['reports_manage']) || !empty($perm['sanctions_manage']) || !empty($perm['users_block'])): ?>
 <a href="/root/moderation" class="ad-btn ad-btn-primary" style="width:100%;margin-bottom:12px;text-align:center;text-decoration:none;">Панель модерации</a>
 <?php endif; ?>
 <div class="ad-side-role-label">Ваша должность</div>
 <span class="fp-badge fp-badge-<?= e($viewerBadge) ?>"><?= e(nm_role_label($viewerBadge)) ?></span>
 <?php
 $__vDept = function_exists('nm_admin_viewer_dept_key') ? nm_admin_viewer_dept_key($viewerBadge) : '';
 $__deptNames = [
 'top' => 'Руководство', 'support' => 'Поддержка', 'moderation' => 'Модерация',
 'testers' => 'Тестирование', 'hr' => 'Кадры', 'finance' => 'Финансы',
 'sales' => 'Продажи', 'partner_sales' => 'Партнёры', 'marketing' => 'Маркетинг',
 'community' => 'Комьюнити', 'legal' => 'Юридический', 'security' => 'Безопасность',
 'tech' => 'Тех. отдел', 'dev' => 'Разработка',
 'content' => 'Контент', 'analytics' => 'Аналитика', 'management' => 'Менеджмент',
 ];
 if ($__vDept !== '' && isset($__deptNames[$__vDept])):
 ?>
 <div class="ad-side-role-label" style="margin-top:8px;">Отдел</div>
 <div style="font-size:.78rem;color:#9a9aa3;"><?= e($__deptNames[$__vDept]) ?></div>
 <?php endif; ?>
 </div>
 </aside>
 <main class="ad-main">
 <?php if ($flash): ?>
 <div class="ad-flash ad-flash-<?= e($flashType) ?>"><?= e($flash) ?></div>
 <?php endif; ?>

 <?php ?>
 <?php if ($section === '' || $section === null): ?>
 <div class="ad-header"><h1 class="ad-title">Дашборд</h1><div class="ad-sub">Обзор ключевых показателей NULLMARKET</div></div>
 <div class="ad-stats">
 <div class="ad-stat"><div class="ad-stat-label">Пользователи</div><div class="ad-stat-value"><?= (int)($stats['users'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Обращения</div><div class="ad-stat-value"><?= (int)($stats['tickets'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Открытых тикетов</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['open_tickets'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Товаров</div><div class="ad-stat-value"><?= (int)($stats['items'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Товаров на модерации</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['items_pending'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Активных подписок</div><div class="ad-stat-value ad-stat-green"><?= (int)($stats['subs'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Выручка</div><div class="ad-stat-value ad-stat-green"><?= number_format((float)($stats['revenue'] ?? 0), 0, '.', ' ') ?> ₽</div></div>
 <div class="ad-stat"><div class="ad-stat-label">Выводов в ожидании</div><div class="ad-stat-value ad-stat-warn"><?= number_format((float)($stats['withdrawals_pending'] ?? 0), 0, '.', ' ') ?> ₽</div></div>
 <div class="ad-stat"><div class="ad-stat-label">Жалоб на модерации</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['reports_pending'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Повышений в ожидании</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['promotions_pending'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Заявок на сотрудничество</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['collabs_pending'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Новых заявок в рекрутинге</div><div class="ad-stat-value ad-stat-warn"><?= (int)($stats['recruiting_pending'] ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Всего уведомлений</div><div class="ad-stat-value"><?= (int)($stats['notif_count'] ?? 0) ?></div></div>
 </div>
 <div class="ad-section-title">Последние обращения</div>
 <?php if (empty($tickets)): ?>
 <div class="ad-empty">Обращений пока нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Код</th><th>Тема</th><th>Клиент</th><th>Статус</th><th>Обновлён</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($tickets as $t): $status = nm_ticket_status_meta_safe((string)$t['status']); ?>
 <tr>
 <td><span class="ad-code">ID: <?= e($t['ticket_code']) ?></span></td>
 <td><?= e($t['subject']) ?>
 <?php if (function_exists('nm_is_staff_apply_category') && nm_is_staff_apply_category((string)($t['category'] ?? ''))): ?>
 <span class="tk-badge-staff" style="margin-left:6px">НАБОР</span>
 <span class="tk-badge-important" style="margin-left:4px">ВАЖНО</span>
 <?php endif; ?>
 </td>
 <td><a href="/users/<?= e($t['public_id']) ?>/" class="ad-user-link"><?= e($t['username']) ?></a></td>
 <td><span class="tk-status tk-status-<?= e($status['class']) ?>"><span class="tk-status-dot"></span><?= e($status['label']) ?></span></td>
 <td><?= e(nm_admin_relative_time((string)$t['updated_at'])) ?></td>
 <td><a href="/root/admin/ticket/<?= (int)$t['id'] ?>" class="ad-btn ad-btn-sm">Открыть</a></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'tickets'): ?>
 <style>
 .tk-badge-staff,.tk-badge-important{display:inline-flex;align-items:center;gap:6px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.03em;color:#fecaca!important;border:1px dashed #ef4444!important;background:linear-gradient(135deg,rgba(239,68,68,.22),rgba(127,29,29,.28))!important;box-shadow:inset 0 1px 0 rgba(255,255,255,.06),0 0 12px rgba(239,68,68,.12)}
 .tk-badge-staff:before,.tk-badge-important:before{content:"";width:6px;height:6px;border-radius:50%;background:#f87171;box-shadow:0 0 8px rgba(248,113,113,.85)}
 .tk-status-wait-hr,.tk-status.wait-hr{color:#fecaca!important;background:linear-gradient(135deg,rgba(185,28,28,.45),rgba(69,10,10,.65))!important;border:1px dashed #ef4444!important;box-shadow:inset 0 1px 0 rgba(254,202,202,.14)!important}
 .ad-status-wait-hr{color:#fecaca;border:1px dashed #ef4444;background:rgba(239,68,68,.15);padding:2px 8px;border-radius:999px;font-size:11px;font-weight:800}
 </style>

 <div class="ad-header">
 <h1 class="ad-title">Обращения</h1>
 <div class="ad-sub">Тикеты пользователей · <?= count($tickets) ?> на экране</div>
 </div>

 <?php
 $curDept = (string)($_GET['dept'] ?? '');
 $deptTabs = [
 '' => 'Все',
 'support' => 'Поддержка',
 'moderation' => 'Модерация',
 'complaints' => 'Жалобы',
 'finance' => 'Финансы',
 'sales' => 'Продажи',
 'hr' => 'HR',
 'security' => 'Безопасность',
 ];
 ?>
 <div class="ad-dept-tabs">
 <?php foreach ($deptTabs as $dk => $dl):
 $qs = $_GET;
 if ($dk === '') unset($qs['dept']); else $qs['dept'] = $dk;
 $href = '/root/admin/tickets' . ($qs ? ('?' . http_build_query($qs)) : '');
 ?>
 <a href="<?= e($href) ?>" class="ad-dept-tab <?= $curDept === $dk ? 'active' : '' ?>"><?= e($dl) ?></a>
 <?php endforeach; ?>
 </div>

 <form method="get" action="/root/admin/tickets" class="ad-search-form">
 <?php if ($curDept !== ''): ?>
 <input type="hidden" name="dept" value="<?= e($curDept) ?>" />
 <?php endif; ?>
 <input type="text" name="q" placeholder="Поиск по теме, коду, нику..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="status" class="tk-select" style="max-width:200px;">
 <option value="">Все статусы</option>
 <?php foreach (nm_ticket_statuses_catalog() as $sk=>$svMeta): $sv = $svMeta['label']; ?>
 <option value="<?= e($sk) ?>" <?= ($_GET['status'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sv) ?></option>
 <?php endforeach; ?>
 </select>
 <select name="priority" class="tk-select" style="max-width:160px;">
 <option value="">Все приоритеты</option>
 <?php foreach (['low'=>'Низкий','normal'=>'Средний','high'=>'Высокий','urgent'=>'Срочный'] as $pk=>$pv): ?>
 <option value="<?= e($pk) ?>" <?= ($_GET['priority'] ?? '') === $pk ? 'selected' : '' ?>><?= e($pv) ?></option>
 <?php endforeach; ?>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || !empty($_GET['status']) || !empty($_GET['priority']) || $curDept !== ''): ?>
 <a href="/root/admin/tickets" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($tickets)): ?>
 <div class="ad-empty">Обращений не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Код</th><th>Тема</th><th>Клиент</th><th>Категория</th><th>Приоритет</th><th>Статус</th><th>Сообщений</th><th>Обновлён</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($tickets as $t): $status = nm_ticket_status_meta_safe((string)$t['status']); $priority = nm_admin_priority_meta((string)$t['priority']); ?>
 <tr>
 <td><span class="ad-code">ID: <?= e($t['ticket_code']) ?></span></td>
 <td><?= e($t['subject']) ?>
 <?php if (function_exists('nm_is_staff_apply_category') && nm_is_staff_apply_category((string)($t['category'] ?? ''))): ?>
 <span class="tk-badge-staff" style="margin-left:6px">НАБОР</span>
 <span class="tk-badge-important" style="margin-left:4px">ВАЖНО</span>
 <?php endif; ?>
 </td>
 <td><a href="/users/<?= e($t['public_id']) ?>/" class="ad-user-link"><?= e($t['username']) ?></a></td>
 <td><span class="ad-chip"><?php
 $__cat = (string)($t['category'] ?? '');
 $__catLabels = ['support'=>'Поддержка','moderation'=>'Модерация','complaints'=>'Жалобы','finance'=>'Финансы','sales'=>'Продажи','hr'=>'HR','security'=>'Безопасность','other'=>'Другое'];
 echo e($__catLabels[$__cat] ?? ($__cat !== '' ? $__cat : ' - '));
 ?></span></td>
 <td><span class="tk-priority-text-<?= e($priority['class']) ?>"><?= e($priority['label']) ?></span></td>
 <td><span class="tk-status tk-status-<?= e($status['class']) ?>"><span class="tk-status-dot"></span><?= e($status['label']) ?></span></td>
 <td><?= (int)$t['msg_count'] ?></td>
 <td><?= e(nm_admin_relative_time((string)$t['updated_at'])) ?></td>
 <td><a href="/root/admin/ticket/<?= (int)$t['id'] ?>" class="ad-btn ad-btn-sm">Открыть</a></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'ticket' && $currentTicket): ?>
 <?php $status = nm_ticket_status_meta_safe((string)$currentTicket['status']); ?>
 <div class="ad-header">
 <a href="/root/admin/tickets" class="tk-back">← Все обращения</a>
 <h1 class="ad-title">ID: <?= e($currentTicket['ticket_code']) ?> - <?= e($currentTicket['subject']) ?>
 <?php if (function_exists('nm_is_staff_apply_category') && nm_is_staff_apply_category((string)($currentTicket['category'] ?? ''))): ?>
 <span class="tk-badge-staff" style="margin-left:10px;vertical-align:middle">НАБОР</span>
 <span class="tk-badge-important" style="margin-left:6px;vertical-align:middle">ВАЖНО</span>
 <?php endif; ?>
 </h1>
 <div class="ad-sub">Клиент: <a href="/users/<?= e($currentTicket['public_id']) ?>/" class="ad-user-link"><?= e($currentTicket['username']) ?></a> · <?= e($currentTicket['email']) ?></div>
 </div>
 <div class="ad-ticket-grid">
 <div class="ad-ticket-chat">
 <?php foreach ($ticketMessages as $m): ?>
 <?php
 $isSystem = nm_ticket_message_is_system($m);
 $isStaff = !$isSystem && (int)$m['is_staff'] === 1;
 $author = nm_support_display_name($m);
 if ($isSystem) { $avatarChar = ''; $roleLabel = 'Система'; $msgClass = 'tk-msg-system'; $roleClass = 'system'; }
 elseif ($isStaff) {
 $staffBadge = mb_strtolower((string)($m['user_badge'] ?? 'user'), 'UTF-8');
 $avatarChar = 'A'; $msgClass = 'tk-msg-staff';
 if (nm_is_ticket_admin_role($staffBadge)) { $roleLabel = 'Администратор'; $roleClass = 'admin'; }
 else { $roleLabel = 'Поддержка'; $roleClass = 'staff'; }
 } else {
 $avatarChar = mb_strtoupper(mb_substr((string)$m['username'], 0, 1, 'UTF-8'), 'UTF-8');
 $roleLabel = nm_role_label(mb_strtolower((string)($m['user_badge'] ?? 'user'), 'UTF-8'));
 $msgClass = 'tk-msg-user'; $roleClass = 'client';
 }
 ?>
 <div class="tk-msg <?= $msgClass ?>">
 <div class="tk-msg-head">
 <div class="tk-msg-avatar <?= $isSystem ? 'tk-msg-avatar-system' : '' ?>">
 <?php if ($isSystem): ?>
 <svg class="tk-msg-avatar-ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="M9 12l2 2 4-4"></path></svg>
 <?php else: ?>
 <?= e($avatarChar) ?>
 <?php endif; ?>
 </div>
 <div class="tk-msg-author-wrap">
 <span class="tk-msg-author <?= $isSystem ? 'tk-msg-author-system' : '' ?> <?= ($isStaff && $roleClass === 'admin') ? 'tk-msg-author-admin' : '' ?>"><?= e($author) ?></span>
 <span class="tk-role tk-role-<?= e($roleClass) ?>">
 <?php if ($isSystem): ?>
 <svg class="tk-role-ic-system" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
 <?php else: ?>
 <span class="tk-role-dot"></span>
 <?php endif; ?>
 <?= e($roleLabel) ?>
 </span>
 </div>
 </div>
 <div class="tk-msg-body">
 <div class="tk-msg-text"><?= nl2br(e((string)$m['message'])) ?></div>
 <div class="tk-msg-foot"><span class="tk-msg-date"><?= e(date('d.m.Y, H:i', strtotime((string)$m['created_at']))) ?></span></div>
 </div>
 </div>
 <?php endforeach; ?>
 <?php if ((string)$currentTicket['status'] !== 'closed' && $perm['tickets_reply']): ?>
 <form method="post" action="/root/admin/ticket/<?= (int)$currentTicket['id'] ?>" class="tk-reply">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <div class="tk-reply-box">
 <span class="tk-reply-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg></span>
 <textarea name="message" class="tk-reply-input" rows="1" placeholder="Ответ клиенту" maxlength="5000" required></textarea>
 <button class="tk-reply-send" type="submit"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg></button>
 </div>
 </form>
 <?php endif; ?>
 </div>
 <aside class="ad-ticket-aside">
 <?php if ($perm['tickets_status']): ?>
 <div class="ad-box">
 <div class="ad-box-title">Управление</div>
 <form method="post" action="/root/admin/ticket/<?= (int)$currentTicket['id'] ?>" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <label class="ad-label">Статус</label>
 <select name="new_status" class="tk-select">
 <?php foreach (nm_ticket_statuses_catalog() as $k=>$vMeta): $v = $vMeta['label']; ?>
 <option value="<?= e($k) ?>" <?= $k === (string)$currentTicket['status'] ? 'selected' : '' ?>><?= e($v) ?></option>
 <?php endforeach; ?>
 </select>
 <button class="ad-btn ad-btn-primary" type="submit">Сохранить</button>
 </form>
 <?php if ((string)($currentTicket['status'] ?? '') === 'closed'): ?>
 <form method="post" action="/root/admin/ticket/<?= (int)$currentTicket['id'] ?>" class="ad-form" style="margin-top:12px" id="adTicketDeleteForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="delete_ticket" value="1" />
 <button class="ad-btn" type="button" style="border-color:rgba(239,68,68,.45);color:#fca5a5" id="adTicketDeleteBtn">Удалить тикет</button>
 <div style="font-size:.75rem;color:#8b8b96;margin-top:6px">Удаление доступно только для статуса «Закрыто».</div>
 </form>
 <script>
 (function(){
 var b=document.getElementById('adTicketDeleteBtn');
 var f=document.getElementById('adTicketDeleteForm');
 if(!b||!f) return;
 b.addEventListener('click', function(){
 if (typeof adConfirm === 'function') {
 adConfirm('Удалить закрытый тикет безвозвратно? Сообщения тоже будут удалены.', 'Удаление тикета', function(){ f.submit(); });
 } else if (window.confirm('Удалить закрытый тикет?')) {
 f.submit();
 }
 });
 })();
 </script>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 <div class="ad-box">
 <div class="ad-box-title">Информация</div>
 <?php
 $__cat = (string)($currentTicket['category'] ?? '');
 $__catLabels = ['support'=>'Поддержка','moderation'=>'Модерация','complaints'=>'Жалобы','finance'=>'Финансы','sales'=>'Продажи','hr'=>'HR','security'=>'Безопасность','other'=>'Другое'];
 $__catLabel = $__catLabels[$__cat] ?? ($__cat !== '' ? $__cat : ' - ');
 $__problemMap = [
 'complaint_admin' => 'Жалоба на администрацию',
 'complaint_red_admin' => 'Жалоба на красную администрацию',
 'complaint_staff' => 'Жалоба на Сотрудников Сайта',
 'complaint_tech_admin' => 'Жалоба на Техническую Администрацию',
 'complaint_partners' => 'Жалобы на Партнеров',
 'complaint_ambassadors' => 'Жалобы на Амбассадоров',
 'complaint_events' => 'Жалобы с мероприятий',
 ];
 $__problem = (string)($currentTicket['problem'] ?? '');
 $__problemLabel = $__problemMap[$__problem] ?? ($__problem !== '' ? $__problem : ' - ');
 $__svc = trim((string)($currentTicket['service_type'] ?? ''));
 $__rel = trim((string)($currentTicket['related_service'] ?? ''));
 if ($__cat === 'complaints') { $__svc = ''; $__rel = ''; }
 $__svcLabel = $__svc !== '' ? $__svc : ' - ';
 $__relLabel = $__rel !== '' ? $__rel : ' - ';
 $__payload = [];
 try {
 $rawP = (string)($currentTicket['complaint_payload'] ?? '');
 if ($rawP !== '') {
 $tmp = json_decode($rawP, true);
 if (is_array($tmp)) $__payload = $tmp;
 }
 } catch (Throwable $eP) {}

 ?>
 <ul class="ad-info-list">
 <li><span>ID</span><strong><?= e($currentTicket['ticket_code']) ?></strong></li>
 <li><span>Департамент</span><strong><?= e($__catLabel) ?></strong></li>
 <li><span>Проблема</span><strong><?= e($__problemLabel) ?></strong></li>
 <?php if (!empty($__payload) && is_array($__payload)): ?>
 <li style="flex-direction:column;align-items:flex-start;gap:8px;">
 <span style="opacity:.7;font-size:.78rem;">Данные жалобы</span>
 <div style="width:100%;padding:12px 14px;border-radius:12px;border:1px dashed rgba(255,255,255,.16);background:rgba(0,0,0,.25);font-size:.86rem;line-height:1.55;white-space:pre-wrap;">
<?php
 $__plMap = [
 'target' => 'Объект жалобы',
 'place' => 'Раздел / место',
 'reason' => 'Краткий заголовок',
 'body' => 'Суть жалобы',
 'desc' => 'Описание',
 'evidence' => 'Доказательства',
 'date' => 'Дата',
 'link' => 'Ссылка на обращение',
 'liability' => 'Подтверждение',
 ];
 foreach ($__plMap as $__k => $__lab) {
 $__v = trim((string)($__payload[$__k] ?? ''));
 if ($__v === '') continue;
 if ($__k === 'liability' && $__v === 'yes') $__v = 'Да';
 echo e($__lab) . ': ' . e($__v) . "\n";
 }
?>
 </div>
 </li>
 <?php endif; ?>

 <li><span>Тип саппорт-услуги</span><strong><?= e($__svcLabel) ?></strong></li>
 <li><span>Связанная услуга</span><strong><?= e($__relLabel) ?></strong></li>
 <li><span>Приоритет</span><strong><?= e($currentTicket['priority']) ?></strong></li>
 <li><span>Создан</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$currentTicket['created_at']))) ?></strong></li>
 <li><span>Обновлён</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$currentTicket['updated_at']))) ?></strong></li>
 <li><span>Сообщений</span><strong><?= count($ticketMessages) ?></strong></li>
 </ul>
 </div>
 </aside>
 </div>

 <?php ?>
 <?php elseif ($section === 'recruiting' && $entityId === null): ?>
 <?php
 $rcAllStatuses = nm_recruit_statuses();
 $rcCounts = [];
 foreach (array_keys($rcAllStatuses) as $__sk) {
 $rcCounts[$__sk] = 0;
 }
 $rcCounts['_progress'] = 0;
 $rcCounts['_accepted'] = 0;
 $rcCounts['_rejected'] = 0;
 foreach ($recruitingApps as $__a) {
 $st = (string)($__a['status'] ?? 'pending');
 if (isset($rcCounts[$st])) {
 $rcCounts[$st]++;
 }
 $phase = $rcAllStatuses[$st]['phase'] ?? 'open';
 if ($phase === 'progress' || $phase === 'open') {
 $rcCounts['_progress']++;
 } elseif ($phase === 'accepted') {
 $rcCounts['_accepted']++;
 } elseif ($phase === 'rejected') {
 $rcCounts['_rejected']++;
 }
 }
 $rcFilter = trim((string)($_GET['status'] ?? ''));
 $rcQ = trim((string)($_GET['q'] ?? ''));
 $rcFiltered = $recruitingApps;
 if ($rcFilter === 'progress') {
 $rcFiltered = array_values(array_filter($rcFiltered, static function ($a) use ($rcAllStatuses) {
 $st = (string)($a['status'] ?? '');
 $p = $rcAllStatuses[$st]['phase'] ?? '';
 return $p === 'open' || $p === 'progress';
 }));
 } elseif ($rcFilter !== '' && isset($rcAllStatuses[$rcFilter])) {
 $rcFiltered = array_values(array_filter($rcFiltered, static fn($a) => (string)($a['status'] ?? '') === $rcFilter));
 }
 if ($rcQ !== '') {
 $qLow = mb_strtolower($rcQ, 'UTF-8');
 $rcFiltered = array_values(array_filter($rcFiltered, static function ($a) use ($qLow) {
 $hay = mb_strtolower(implode(' ', [
 (string)($a['first_name'] ?? ''),
 (string)($a['last_name'] ?? ''),
 (string)($a['username'] ?? ''),
 (string)($a['job_title'] ?? ''),
 (string)($a['job_department'] ?? ''),
 (string)($a['email'] ?? ''),
 (string)($a['country'] ?? ''),
 (string)($a['region'] ?? ''),
 (string)($a['city'] ?? ''),
 (string)($a['telegram'] ?? ''),
 (string)($a['phone'] ?? ''),
 ]), 'UTF-8');
 return mb_strpos($hay, $qLow) !== false;
 }));
 }
 ?>
 <style>
 .rc-wrap { max-width: 1100px; }
 .rc-stats { display:grid; grid-template-columns: repeat(4,1fr); gap:10px; margin-bottom:18px; }
 .rc-stat { background:#121216; border:1px solid #2a2a32; border-radius:12px; padding:14px 16px; }
 .rc-stat b { display:block; font-size:1.35rem; color:#fff; font-weight:800; font-variant-numeric:tabular-nums; }
 .rc-stat span { font-size:.72rem; color:#6b6b73; text-transform:uppercase; letter-spacing:.04em; font-weight:700; }
 .rc-stat.is-pending { border-color:rgba(251,191,36,.35); }
 .rc-stat.is-review { border-color:rgba(59,130,246,.35); }
 .rc-stat.is-approved { border-color:rgba(34,197,94,.35); }
 .rc-stat.is-rejected { border-color:rgba(239,68,68,.25); }
 .rc-toolbar { display:flex; flex-wrap:wrap; gap:10px; margin-bottom:16px; align-items:center; }
 .rc-toolbar input[type="search"] {
 flex:1; min-width:180px; padding:10px 14px; border-radius:10px; border:1px solid #2a2a32;
 background:#0c0c10; color:#e8e8ea; font-size:.9rem;
 }
 .rc-chips { display:flex; flex-wrap:wrap; gap:6px; }
 .rc-chip {
 padding:8px 12px; border-radius:999px; border:1px solid #2a2a32; background:transparent;
 color:#9ca3af; font-size:.78rem; font-weight:700; text-decoration:none; cursor:pointer;
 }
 .rc-chip:hover { color:#fff; border-color:#444; }
 .rc-chip.active { background:rgba(0,119,255,.18); border-color:rgba(0,119,255,.45); color:#93c5fd; }
 .rc-list { display:flex; flex-direction:column; gap:10px; }
 .rc-card {
 display:grid; grid-template-columns: 1fr auto; gap:14px;
 padding:16px 18px; border-radius:14px; border:1px solid #2a2a32; background:#121216;
 text-decoration:none; color:inherit; transition:.15s;
 }
 .rc-card:hover { border-color:rgba(0,119,255,.4); transform:translateY(-1px); }
 .rc-card-top { display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; margin-bottom:8px; }
 .rc-name { font-size:1.02rem; font-weight:800; color:#fff; }
 .rc-meta { font-size:.8rem; color:#8a8a92; }
 .rc-job { font-size:.9rem; color:#c8c8ce; font-weight:600; margin-bottom:6px; }
 .rc-contacts { display:flex; flex-wrap:wrap; gap:10px 16px; font-size:.78rem; color:#6b6b73; }
 .rc-side { display:flex; flex-direction:column; align-items:flex-end; justify-content:space-between; gap:10px; min-width:120px; }
 .rc-date { font-size:.75rem; color:#5a5a62; white-space:nowrap; }
 .rc-resume-badge {
 display:inline-flex; align-items:center; gap:4px; padding:3px 8px; border-radius:6px;
 font-size:.68rem; font-weight:700; background:rgba(0,119,255,.12); color:#60a5fa; border:1px solid rgba(0,119,255,.25);
 }
 
 /* Status pills - unique color per stage */
 .tk-status.rc-st-pending,
 .rc-badge.rc-st-pending {
 background: rgba(251, 191, 36, 0.14);
 border: 1px solid rgba(251, 191, 36, 0.45);
 color: #fbbf24;
 }
 .tk-status.rc-st-pending .tk-status-dot,
 .rc-badge.rc-st-pending::before { background: #fbbf24; }

 .tk-status.rc-st-review,
 .rc-badge.rc-st-review {
 background: rgba(59, 130, 246, 0.14);
 border: 1px solid rgba(59, 130, 246, 0.45);
 color: #60a5fa;
 }
 .tk-status.rc-st-review .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-screening,
 .rc-badge.rc-st-screening {
 background: rgba(14, 165, 233, 0.14);
 border: 1px solid rgba(14, 165, 233, 0.45);
 color: #38bdf8;
 }
 .tk-status.rc-st-screening .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-interview,
 .rc-badge.rc-st-interview {
 background: rgba(168, 85, 247, 0.14);
 border: 1px solid rgba(168, 85, 247, 0.45);
 color: #c084fc;
 }
 .tk-status.rc-st-interview .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-test,
 .rc-badge.rc-st-test {
 background: rgba(249, 115, 22, 0.14);
 border: 1px solid rgba(249, 115, 22, 0.45);
 color: #fb923c;
 }
 .tk-status.rc-st-test .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-final,
 .rc-badge.rc-st-final {
 background: rgba(236, 72, 153, 0.14);
 border: 1px solid rgba(236, 72, 153, 0.45);
 color: #f472b6;
 }
 .tk-status.rc-st-final .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-offer,
 .rc-badge.rc-st-offer {
 background: rgba(20, 184, 166, 0.14);
 border: 1px solid rgba(20, 184, 166, 0.45);
 color: #2dd4bf;
 }
 .tk-status.rc-st-offer .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-approved,
 .rc-badge.rc-st-approved {
 background: rgba(34, 197, 94, 0.16);
 border: 1px solid rgba(34, 197, 94, 0.5);
 color: #4ade80;
 }
 .tk-status.rc-st-approved .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-rejected,
 .rc-badge.rc-st-rejected {
 background: rgba(239, 68, 68, 0.14);
 border: 1px solid rgba(239, 68, 68, 0.45);
 color: #f87171;
 }
 .tk-status.rc-st-rejected .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-reserve,
 .rc-badge.rc-st-reserve {
 background: rgba(148, 163, 184, 0.14);
 border: 1px solid rgba(148, 163, 184, 0.4);
 color: #94a3b8;
 }
 .tk-status.rc-st-reserve .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 .tk-status.rc-st-unknown {
 background: rgba(100, 100, 110, 0.2);
 border: 1px solid #3a3a44;
 color: #9a9aa2;
 }

 /* Larger, clearer status pill */
 .rc-card .tk-status,
 .rc-hero .tk-status {
 display: inline-flex;
 align-items: center;
 gap: 6px;
 padding: 5px 12px;
 border-radius: 999px;
 font-size: .75rem;
 font-weight: 800;
 letter-spacing: .02em;
 white-space: nowrap;
 }
 .rc-card .tk-status-dot,
 .rc-hero .tk-status-dot{width:6px;height:6px;min-width:6px;min-height:6px;border-radius:50%;flex-shrink:0;background:currentColor;opacity:.95;box-shadow:none!important;filter:none!important;}

 /* Status form: custom select look helpers */
 .rc-status-form .rc-phase-hint {
 font-size: .82rem; color: #8a8a92; line-height: 1.45;
 padding: 10px 12px; border-radius: 10px;
 background: rgba(255,255,255,.03); border: 1px solid #2a2a32;
 }
 .rc-status-form .rc-phase-hint strong { color: #e8e8ea; }
 .rc-status-form .rc-phase-hint.phase-accepted {
 border-color: rgba(34,197,94,.35); background: rgba(34,197,94,.08); color: #86efac;
 }
 .rc-status-form .rc-phase-hint.phase-rejected {
 border-color: rgba(239,68,68,.35); background: rgba(239,68,68,.08); color: #fca5a5;
 }
 .rc-status-form .rc-phase-hint.phase-progress {
 border-color: rgba(59,130,246,.3); background: rgba(59,130,246,.06);
 }
 .rc-status-form .rc-phase-hint.phase-open {
 border-color: rgba(251,191,36,.3); background: rgba(251,191,36,.06);
 }

 /* Color dots inside custom dropdown options via data attribute */
 .ad-dd-opt[data-rc-phase="accepted"] { color: #4ade80; }
 .ad-dd-opt[data-rc-phase="rejected"] { color: #f87171; }
 .ad-dd-opt[data-rc-phase="progress"] { color: #93c5fd; }
 .ad-dd-opt[data-rc-phase="open"] { color: #fbbf24; }

 @media (max-width:700px) {
 .rc-stats { grid-template-columns:1fr 1fr; }
 .rc-card { grid-template-columns:1fr; }
 .rc-side { align-items:flex-start; flex-direction:row; flex-wrap:wrap; }
 }
 </style>
 <div class="rc-wrap">
 <div class="ad-header">
 <h1 class="ad-title">Рекрутинг</h1>
 <div class="ad-sub">Заявки с /jobs · линейные позиции · резюме кандидатов</div>
 </div>

 <div class="rc-stats">
 <div class="rc-stat is-pending"><b><?= (int)($rcCounts['pending'] ?? 0) ?></b><span>Новые</span></div>
 <div class="rc-stat is-review"><b><?= (int)($rcCounts['_progress'] ?? 0) ?></b><span>В воронке</span></div>
 <div class="rc-stat is-approved"><b><?= (int)($rcCounts['_accepted'] ?? 0) ?></b><span>Приняты</span></div>
 <div class="rc-stat is-rejected"><b><?= (int)($rcCounts['_rejected'] ?? 0) ?></b><span>Отказы</span></div>
 </div>

 <form class="rc-toolbar" method="get" action="/root/admin/recruiting">
 <input type="search" name="q" value="<?= e($rcQ) ?>" placeholder="Поиск: имя, вакансия, email, телефон…" />
 <div class="rc-chips">
 <?php
 $chipBase = '/root/admin/recruiting';
 $chips = ['' => 'Все', 'progress' => 'В воронке', 'pending' => 'Новые', 'review' => 'В работе', 'screening' => 'Скрининг', 'interview' => 'Собесед.', 'test_task' => 'Тест', 'final' => 'Финал', 'offer' => 'Оффер', 'reserve' => 'Резерв', 'approved' => 'Приняты', 'rejected' => 'Отказы'];
 foreach ($chips as $ck => $cl):
 $href = $chipBase . ($ck !== '' ? ('?status=' . urlencode($ck)) : '');
 if ($rcQ !== '') $href .= ($ck !== '' ? '&' : '?') . 'q=' . urlencode($rcQ);
 $active = $rcFilter === $ck ? ' active' : '';
 ?>
 <a class="rc-chip<?= $active ?>" href="<?= e($href) ?>"><?= e($cl) ?></a>
 <?php endforeach; ?>
 </div>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 </form>

 <?php if (empty($rcFiltered)): ?>
 <div class="ad-empty">Заявок по фильтру нет.</div>
 <?php else: ?>
 <div class="rc-list">
 <?php foreach ($rcFiltered as $a):
 $meta = nm_recruit_status_meta((string)($a['status'] ?? 'pending'));
 $s = [$meta['label'], $meta['class']];
 $hasResume = !empty($a['resume_path']) || !empty($a['resume_name']);
 ?>
 <a class="rc-card" href="/root/admin/recruiting/<?= (int)$a['id'] ?>">
 <div>
 <div class="rc-card-top">
 <span class="rc-name"><?= e(trim(($a['last_name'] ?? '') . ' ' . ($a['first_name'] ?? ''))) ?></span><?php if (!empty($a['country']) || !empty($a['city'])): ?><span class="rc-meta" style="display:block;font-size:.75rem;color:#6b6b73;margin-top:2px;"><?= e(trim(($a['country'] ?? '') . (!empty($a['region']) ? ', ' . $a['region'] : (!empty($a['city']) ? ', ' . $a['city'] : '')))) ?></span><?php endif; ?>
 <span class="tk-status <?= e($s[1]) ?>"><span class="tk-status-dot"></span><?= e($s[0]) ?></span>
 <?php if ($hasResume): ?><span class="rc-resume-badge">Резюме</span><?php endif; ?>
 </div>
 <div class="rc-job"><?= e((string)($a['job_title'] ?? ' - ')) ?>
 <span class="rc-meta"> · <?= e((string)($a['job_department'] ?? '')) ?></span>
 </div>
 <div class="rc-contacts">
 <?php if (!empty($a['username'])): ?>
 <span>@<?= e((string)$a['username']) ?></span>
 <?php endif; ?>
 <?php if (!empty($a['phone'])): ?><span><?= e((string)$a['phone']) ?></span><?php endif; ?>
 <?php if (!empty($a['email'])): ?><span><?= e((string)$a['email']) ?></span><?php endif; ?>
 <?php if (!empty($a['taken_by_username'])): ?>
 <span>ведёт: <?= e((string)$a['taken_by_username']) ?></span>
 <?php endif; ?>
 </div>
 </div>
 <div class="rc-side">
 <span class="rc-date"><?= !empty($a['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$a['created_at']))) : ' - ' ?></span>
 <span class="ad-btn ad-btn-sm">Открыть</span>
 </div>
 </a>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 </div>

 <?php elseif ($section === 'recruiting' && $currentApplication): ?>
 <?php
 $a = $currentApplication;
 $meta = nm_recruit_status_meta((string)($a['status'] ?? 'pending'));
 $s = [$meta['label'], $meta['class']];
 $curStatus = (string)($a['status'] ?? 'pending');
 $canSetStatus = ($perm['recruiting_decide'] ?? false) || (($perm['recruiting_take'] ?? false) && ((int)($a['taken_by'] ?? 0) === $viewerId || empty($a['taken_by'])));
 $canTake = ($perm['recruiting_take'] ?? false) && ($a['status'] ?? '') === 'pending' && empty($a['taken_by']);
 $isMine = (int)($a['taken_by'] ?? 0) === $viewerId && ($a['status'] ?? '') === 'review';
 $resumePath = (string)($a['resume_path'] ?? '');
 $resumeName = (string)($a['resume_name'] ?? '');
 if ($resumeName === '' && $resumePath !== '') $resumeName = basename($resumePath);
 ?>
 <style>
 .rc-detail-grid { display:grid; grid-template-columns: 1.4fr .9fr; gap:16px; align-items:start; }
 .rc-hero {
 display:flex; flex-wrap:wrap; gap:12px 18px; align-items:center;
 padding:18px 20px; border-radius:14px; border:1px solid #2a2a32; background:#121216; margin-bottom:16px;
 }
 .rc-hero-name { font-size:1.25rem; font-weight:900; color:#fff; }
 .rc-hero-sub { font-size:.85rem; color:#8a8a92; }
 .rc-kv { display:grid; grid-template-columns: 120px 1fr; gap:8px 12px; font-size:.88rem; }
 .rc-kv span { color:#6b6b73; }
 .rc-kv strong { color:#e8e8ea; font-weight:700; word-break:break-word; }
 .rc-resume-box {
 display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;
 padding:14px 16px; border-radius:12px; border:1px dashed rgba(0,119,255,.4);
 background:rgba(0,119,255,.06); margin-top:8px;
 }
 .rc-resume-box b { color:#fff; font-size:.9rem; }
 .rc-resume-box small { display:block; color:#6b6b73; font-size:.75rem; margin-top:3px; }
 @media (max-width:900px) { .rc-detail-grid { grid-template-columns:1fr; } }
 </style>
 <div class="ad-header">
 <a href="/root/admin/recruiting" class="tk-back">← Все заявки</a>
 <h1 class="ad-title">Заявка #<?= (int)$a['id'] ?></h1>
 <div class="ad-sub"><?= e((string)($a['job_title'] ?? '')) ?> · <?= e((string)($a['job_department'] ?? '')) ?></div>
 </div>

 <div class="rc-hero">
 <div style="flex:1;min-width:200px;">
 <div class="rc-hero-name"><?= e(trim(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''))) ?></div>
 <div class="rc-hero-sub">
 <?php if (!empty($a['username'])): ?>
 <a href="/users/<?= e((string)$a['public_id']) ?>/" class="ad-user-link">@<?= e((string)$a['username']) ?></a>
 ·
 <?php endif; ?>
 ID <?= (int)($a['user_id'] ?? 0) ?>
 </div>
 </div>
 <span class="tk-status <?= e($s[1]) ?>"><span class="tk-status-dot"></span><?= e($s[0]) ?></span>
 </div>

 <div class="rc-detail-grid">
 <div style="display:flex;flex-direction:column;gap:12px;">
 <div class="ad-box">
 <div class="ad-box-title">Контакты</div>
 <div class="rc-kv">
 <span>ФИО</span><strong><?= e(trim(($a['last_name'] ?? '') . ' ' . ($a['first_name'] ?? '') . ' ' . ($a['middle_name'] ?? '')) ?: ' - ') ?></strong>
 <span>Возраст</span><strong><?= !empty($a['age']) ? e((string)$a['age']) . ' лет' : ' - ' ?><?= !empty($a['birth_date']) ? ' · ' . e((string)$a['birth_date']) : '' ?></strong>
 <span>Телефон</span><strong><?= e((string)($a['phone'] ?? ' - ')) ?></strong>
 <span>Email</span><strong><?= e((string)($a['email'] ?? ' - ')) ?></strong>
 <span>Telegram</span><strong><?= e((string)($a['telegram'] ?? ' - ')) ?></strong>
 <span>Мессенджер</span><strong><?= e((string)($a['messenger'] ?? ' - ')) ?></strong>
 <span>Аккаунт</span><strong><?= e((string)($a['username'] ?? ' - ')) ?> (<?= e((string)($a['public_id'] ?? '')) ?>)</strong>
 </div>
 </div>

 <div class="ad-box">
 <div class="ad-box-title">Локация</div>
 <div class="rc-kv">
 <span>Страна</span><strong><?= e((string)($a['country'] ?? ' - ')) ?></strong>
 <span>Регион</span><strong><?= e((string)($a['region'] ?? ' - ')) ?></strong>
 <?php if (!empty($a['city'])): ?>
 <span>Город</span><strong><?= e((string)$a['city']) ?></strong>
 <?php endif; ?>
 <span>Часовой пояс</span><strong><?= e((string)($a['timezone'] ?? ' - ')) ?></strong>
 </div>
 </div>

 <div class="ad-box">
 <div class="ad-box-title">Опыт и занятость</div>
 <div class="rc-kv">
 <span>Опыт</span><strong><?= isset($a['experience_years']) && $a['experience_years'] !== null && $a['experience_years'] !== '' ? e((string)$a['experience_years']) . ' лет' : ' - ' ?></strong>
 <span>Занятость</span><strong><?php
 $pe = (string)($a['preferred_employment'] ?? '');
 echo e(match ($pe) {
 'full' => 'Полная',
 'part' => 'Частичная',
 'project' => 'Проектная',
 default => $pe !== '' ? $pe : ' - ',
 });
 ?></strong>
 <span>Портфолио</span><strong><?php if (!empty($a['portfolio_url'])): ?><a href="<?= e((string)$a['portfolio_url']) ?>" target="_blank" rel="noopener" class="ad-user-link"><?= e((string)$a['portfolio_url']) ?></a><?php else: ?> - <?php endif; ?></strong>
 </div>
 </div>

 <div class="ad-box">
 <div class="ad-box-title">Резюме</div>
 <?php if ($resumePath !== ''): ?>
 <div class="rc-resume-box">
 <div>
 <b><?= e($resumeName !== '' ? $resumeName : 'Файл резюме') ?></b>
 <small>Прикреплено кандидатом</small>
 </div>
 <a class="ad-btn ad-btn-primary" href="<?= e($resumePath) ?>" target="_blank" rel="noopener">Скачать</a>
 </div>
 <?php else: ?>
 <div style="font-size:.88rem;color:#6b6b73;">Резюме не прикреплено (старая заявка или файл не сохранён на сервере).</div>
 <?php endif; ?>
 </div>

 <?php if (!empty($a['comment'])): ?>
 <div class="ad-box">
 <div class="ad-box-title">Комментарий кандидата</div>
 <div style="font-size:0.9rem;color:var(--white2);line-height:1.65;white-space:pre-wrap;"><?= e((string)$a['comment']) ?></div>
 </div>
 <?php endif; ?>

 <div class="ad-box">
 <div class="ad-box-title">Вакансия</div>
 <div class="rc-kv">
 <span>Должность</span><strong><?= e((string)($a['job_title'] ?? ' - ')) ?></strong>
 <span>Отдел</span><strong><?= e((string)($a['job_department'] ?? ' - ')) ?></strong>
 <?php if (!empty($a['desired_role'])): ?>
 <span>Роль</span><strong><?= e(function_exists('nm_role_label') ? nm_role_label((string)$a['desired_role']) : (string)$a['desired_role']) ?></strong>
 <?php endif; ?>
 </div>
 </div>
 </div>

 <aside style="display:flex;flex-direction:column;gap:12px;">
 <div class="ad-box">
 <div class="ad-box-title">Статус</div>
 <span class="tk-status <?= e($s[1]) ?>" style="margin-bottom:12px;display:inline-flex;"><span class="tk-status-dot"></span><?= e($s[0]) ?></span>
 <div class="rc-kv" style="margin-top:10px;">
 <span>Создана</span><strong><?= !empty($a['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$a['created_at']))) : ' - ' ?></strong>
 <?php if (!empty($a['taken_at'])): ?>
 <span>Взята</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$a['taken_at']))) ?></strong>
 <?php endif; ?>
 <?php if (!empty($a['taken_by_username'])): ?>
 <span>Ведёт</span><strong><?= e((string)$a['taken_by_username']) ?></strong>
 <?php endif; ?>
 <?php if (!empty($a['processed_at'])): ?>
 <span>Обработана</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$a['processed_at']))) ?></strong>
 <?php endif; ?>
 </div>
 <?php if (!empty($a['admin_note'])): ?>
 <div style="margin-top:12px;padding:10px;border-radius:8px;background:rgba(0,0,0,.25);font-size:.84rem;color:#c8c8ce;">
 <div style="font-size:.7rem;color:#6b6b73;margin-bottom:4px;font-weight:700;text-transform:uppercase;">Заметка</div>
 <?= e((string)$a['admin_note']) ?>
 </div>
 <?php endif; ?>
 </div>

 <?php if ($canTake): ?>
 <div class="ad-box">
 <div class="ad-box-title">Действия</div>
 <form method="post" action="/root/admin/recruiting/<?= (int)$a['id'] ?>">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <button class="ad-btn ad-btn-primary" name="take_review" value="1" style="width:100%;">Взять на рассмотрение</button>
 </form>
 </div>
 <?php endif; ?>

 <?php if (!empty($canSetStatus)): ?>
 <div class="ad-box">
 <div class="ad-box-title">Статус заявки</div>
 <form method="post" action="/root/admin/recruiting/<?= (int)$a['id'] ?>" class="rc-status-form" style="display:flex;flex-direction:column;gap:12px;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="set_recruit_status" value="1" />
 <label class="ad-label">Этап воронки</label>
 <style>
 .rc-dd { position: relative; width: 100%; }
 .rc-dd-btn {
 display: flex; align-items: center; justify-content: space-between; gap: 10px;
 width: 100%; padding: 12px 14px; border-radius: 10px;
 border: 1px solid #2a2a2e; background: #0c0c10; color: #e8e8ea;
 font-size: .9rem; font-weight: 700; cursor: pointer; text-align: left;
 }
 .rc-dd-btn:hover { border-color: #3a3a44; }
 .rc-dd.open .rc-dd-btn { border-color: rgba(0,119,255,.55); box-shadow: 0 0 0 3px rgba(0,119,255,.15); }
 .rc-dd-btn .rc-dd-label { display: flex; align-items: center; gap: 8px; min-width: 0; }
 .rc-dd-btn .rc-dd-dot {
 width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0;
 }
 .rc-dd-chevron { opacity: .55; transition: transform .18s; flex-shrink: 0; }
 .rc-dd.open .rc-dd-chevron { transform: rotate(180deg); opacity: .9; }
 .rc-dd-menu {
 display: none; position: absolute; left: 0; right: 0; top: calc(100% + 6px);
 z-index: 90; max-height: 320px; overflow-y: auto; padding: 6px;
 border-radius: 12px; border: 1px solid #2a2a2e; background: #121216;
 box-shadow: 0 16px 40px -12px rgba(0,0,0,.65);
 }
 .rc-dd.open .rc-dd-menu { display: block; }
 .rc-dd-opt {
 display: flex; align-items: center; gap: 10px; width: 100%;
 padding: 10px 12px; border: none; border-radius: 8px;
 background: transparent; color: #c8c8ce; font-size: .86rem; font-weight: 600;
 cursor: pointer; text-align: left;
 }
 .rc-dd-opt:hover { background: rgba(0,119,255,.1); color: #fff; }
 .rc-dd-opt.is-selected {
 background: linear-gradient(135deg, rgba(0,119,255,.22), rgba(0,76,255,.12));
 color: #7eb6ff;
 }
 .rc-dd-opt .rc-dd-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
 .rc-dd-opt .rc-dd-meta { margin-left: auto; font-size: .72rem; font-weight: 600; opacity: .65; }
 .rc-dd-colors-pending { background: #fbbf24; }
 .rc-dd-colors-review { background: #60a5fa; }
 .rc-dd-colors-screening { background: #38bdf8; }
 .rc-dd-colors-interview { background: #c084fc; }
 .rc-dd-colors-test_task { background: #fb923c; }
 .rc-dd-colors-final { background: #f472b6; }
 .rc-dd-colors-offer { background: #2dd4bf; }
 .rc-dd-colors-approved { background: #4ade80; }
 .rc-dd-colors-rejected { background: #f87171; }
 .rc-dd-colors-reserve { background: #94a3b8; }
 /* keep real select for form submit, but invisible & non-interactive */
 #rcStatusSelect,
 .rc-dd select {
 position: absolute !important; opacity: 0 !important; pointer-events: none !important;
 width: 1px !important; height: 1px !important; margin: 0 !important; padding: 0 !important;
 border: 0 !important; clip: rect(0,0,0,0) !important;
 }
 .rc-dd .ad-dd { display: none !important; }
 .rc-dd .ad-dd-trigger { display: none !important; }
 </style>
 <?php
 $rcPhaseMeta = [
 'open' => 'новая',
 'progress' => 'в процессе',
 'accepted' => 'принят',
 'rejected' => 'отказ',
 ];
 $rcCurInfo = nm_recruit_status_meta($curStatus);
 ?>
 <div class="rc-dd" id="rcStatusDd">
 <select name="recruit_status" id="rcStatusSelect" class="ad-native ad-skip-dd" data-ad-dd="1" tabindex="-1" aria-hidden="true">
 <?php foreach (nm_recruit_statuses() as $code => $info): ?>
 <option value="<?= e($code) ?>" <?= $curStatus === $code ? 'selected' : '' ?>
 data-phase="<?= e($info['phase']) ?>">
 <?= e($info['label']) ?>
 </option>
 <?php endforeach; ?>
 </select>
 <button type="button" class="rc-dd-btn" id="rcStatusBtn" aria-haspopup="listbox" aria-expanded="false">
 <span class="rc-dd-label">
 <span class="rc-dd-dot rc-dd-colors-<?= e($curStatus) ?>" id="rcStatusDot"></span>
 <span id="rcStatusLabel"><?= e($rcCurInfo['label'] ?? $curStatus) ?></span>
 </span>
 <svg class="rc-dd-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
 </button>
 <div class="rc-dd-menu" id="rcStatusMenu" role="listbox">
 <?php foreach (nm_recruit_statuses() as $code => $info):
 $ph = $info['phase'] ?? 'open';
 $metaL = $rcPhaseMeta[$ph] ?? $ph;
 ?>
 <button type="button" class="rc-dd-opt<?= $curStatus === $code ? ' is-selected' : '' ?>"
 role="option"
 data-value="<?= e($code) ?>"
 data-phase="<?= e($ph) ?>"
 data-label="<?= e($info['label']) ?>">
 <span class="rc-dd-dot rc-dd-colors-<?= e($code) ?>"></span>
 <span><?= e($info['label']) ?></span>
 <span class="rc-dd-meta"><?= e($metaL) ?></span>
 </button>
 <?php endforeach; ?>
 </div>
 </div>
 <div class="rc-phase-hint phase-<?= e($meta['phase'] ?? 'open') ?>" id="rcPhaseHint">
 <?php
 $ph = $meta['phase'] ?? 'open';
 if ($ph === 'accepted') echo 'Кандидат <strong>принят</strong> в команду. Роль выдаётся при переходе в этот статус.';
 elseif ($ph === 'rejected') echo 'Кандидату <strong>отказ</strong>. Заявка закрыта.';
 elseif ($ph === 'progress') echo 'Переходный этап - кандидат ещё в воронке, решение не финальное.';
 else echo 'Новая заявка, ожидает разбора HR.';
 ?>
 </div>
 <script>
 (function(){
 var dd = document.getElementById('rcStatusDd');
 var btn = document.getElementById('rcStatusBtn');
 var menu = document.getElementById('rcStatusMenu');
 var sel = document.getElementById('rcStatusSelect');
 var hint = document.getElementById('rcPhaseHint');
 var lab = document.getElementById('rcStatusLabel');
 var dot = document.getElementById('rcStatusDot');
 if (!dd || !btn || !menu || !sel) return;
 var msgs = {
 accepted: 'Кандидат <strong>принят</strong> в команду. Роль выдаётся при переходе в этот статус.',
 rejected: 'Кандидату <strong>отказ</strong>. Заявка закрыта.',
 progress: 'Переходный этап - кандидат ещё в воронке, решение не финальное.',
 open: 'Новая заявка, ожидает разбора HR.'
 };
 function setPhaseHint(phase) {
 if (!hint) return;
 hint.className = 'rc-phase-hint phase-' + phase;
 hint.innerHTML = msgs[phase] || msgs.open;
 }
 function pick(optBtn) {
 var val = optBtn.getAttribute('data-value');
 var phase = optBtn.getAttribute('data-phase') || 'open';
 var label = optBtn.getAttribute('data-label') || val;
 sel.value = val;
 sel.dispatchEvent(new Event('change', { bubbles: true }));
 lab.textContent = label;
 dot.className = 'rc-dd-dot rc-dd-colors-' + val;
 menu.querySelectorAll('.rc-dd-opt').forEach(function(b){
 b.classList.toggle('is-selected', b === optBtn);
 });
 setPhaseHint(phase);
 dd.classList.remove('open');
 btn.setAttribute('aria-expanded', 'false');
 }
 btn.addEventListener('click', function(e){
 e.preventDefault();
 e.stopPropagation();
 var open = dd.classList.toggle('open');
 btn.setAttribute('aria-expanded', open ? 'true' : 'false');
 });
 menu.querySelectorAll('.rc-dd-opt').forEach(function(b){
 b.addEventListener('click', function(e){
 e.preventDefault();
 e.stopPropagation();
 pick(b);
 });
 });
 document.addEventListener('click', function(e){
 if (!dd.contains(e.target)) {
 dd.classList.remove('open');
 btn.setAttribute('aria-expanded', 'false');
 }
 });
 document.addEventListener('keydown', function(e){
 if (e.key === 'Escape') {
 dd.classList.remove('open');
 btn.setAttribute('aria-expanded', 'false');
 }
 });
 })();
 </script>
 <label class="ad-label">Комментарий HR</label>
 <textarea name="admin_note" class="tk-input" rows="3" placeholder="Заметка к статусу, причина отказа, комментарий к офферу…"><?= e((string)($a['admin_note'] ?? '')) ?></textarea>
 <button class="ad-btn ad-btn-primary" type="submit" style="width:100%;">Сохранить статус</button>
 </form>
 </div>
 <?php elseif (($a['status'] ?? '') === 'review' && !$isMine): ?>
 <div class="ad-box">
 <div class="ad-box-title">Внимание</div>
 <div style="font-size:0.85rem;color:var(--white3);line-height:1.55;">Заявку уже рассматривает <strong><?= e((string)($a['taken_by_username'] ?? 'коллега')) ?></strong>. Действия недоступны.</div>
 </div>
 <?php endif; ?>
 </aside>
 </div>

 <?php elseif ($section === 'verification' && $entityId === null): ?>
 <div class="ad-header">
 <h1 class="ad-title">Верификация</h1>
 <div class="ad-sub"><?= count($verificationApps) ?> заявок из настроек аккаунта</div>
 </div>
 <?php if (!empty($_GET['ok'])): ?>
 <div class="ad-box" style="margin-bottom:12px;border-color:rgba(34,197,94,.35);color:#4ade80;">Статус обновлён: <?= e((string)$_GET['ok']) ?></div>
 <?php endif; ?>
 <?php if (empty($verificationApps)): ?>
 <div class="ad-empty">Заявок на верификацию пока нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead>
 <tr>
 <th>ID</th>
 <th>Пользователь</th>
 <th>Тип</th>
 <th>Статус</th>
 <th>Дата</th>
 <th></th>
 </tr>
 </thead>
 <tbody>
 <?php
 $verifTypeLabels = [
 'personal' => 'Личная',
 'business' => 'Бизнес',
 'media_partner' => 'Медиа-партнёр',
 'cyber_defender' => 'Кибер-защитник',
 'null_fest' => 'NULL Fest',
 'early_supporter' => 'Ранний сторонник',
 ];
 foreach ($verificationApps as $vr):
 $vt = (string)($vr['type'] ?? '');
 $vs = (string)($vr['status'] ?? 'pending');
 ?>
 <tr>
 <td><span class="ad-code">#<?= (int)$vr['id'] ?></span></td>
 <td>
 <strong><?= e((string)($vr['username'] ?? ' - ')) ?></strong>
 <div style="font-size:.75rem;color:var(--white3)"><?= e((string)($vr['public_id'] ?? '')) ?></div>
 </td>
 <td><?= e($verifTypeLabels[$vt] ?? $vt) ?></td>
 <td><?= e($vs) ?></td>
 <td><?= !empty($vr['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$vr['created_at']))) : ' - ' ?></td>
 <td><a class="ad-btn ad-btn-sm" href="/root/admin/verification/<?= (int)$vr['id'] ?>">Открыть</a></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php elseif ($section === 'verification' && $currentVerification): ?>
 <?php
 $vr = $currentVerification;
 $verifTypeLabels = [
 'personal' => 'Личная',
 'business' => 'Бизнес',
 'media_partner' => 'Медиа-партнёр',
 'cyber_defender' => 'Кибер-защитник',
 'null_fest' => 'NULL Fest',
 'early_supporter' => 'Ранний сторонник',
 ];
 $vt = (string)($vr['type'] ?? '');
 $vs = (string)($vr['status'] ?? 'pending');
 $canDecide = $vs === 'pending';
 ?>
 <div class="ad-header">
 <a href="/root/admin/verification" class="tk-back">← Все заявки</a>
 <h1 class="ad-title">Верификация #<?= (int)$vr['id'] ?></h1>
 <div class="ad-sub">
 <?= e($verifTypeLabels[$vt] ?? $vt) ?> ·
 <a href="/users/<?= e((string)($vr['public_id'] ?? '')) ?>/" class="ad-user-link"><?= e((string)($vr['username'] ?? '')) ?></a>
 </div>
 </div>
 <div class="ad-ticket-grid">
 <div class="ad-ticket-chat">
 <div class="ad-box">
 <div class="ad-box-title">Данные заявки</div>
 <ul class="ad-info-list">
 <li><span>Тип</span><strong><?= e($verifTypeLabels[$vt] ?? $vt) ?></strong></li>
 <li><span>Статус</span><strong><?= e($vs) ?></strong></li>
 <li><span>Пользователь</span><strong><?= e((string)($vr['username'] ?? '')) ?> (<?= e((string)($vr['public_id'] ?? '')) ?>)</strong></li>
 <?php if (!empty($vr['full_name'])): ?><li><span>ФИО</span><strong><?= e((string)$vr['full_name']) ?></strong></li><?php endif; ?>
 <?php if (!empty($vr['company_name'])): ?><li><span>Компания</span><strong><?= e((string)$vr['company_name']) ?></strong></li><?php endif; ?>
 <?php if (!empty($vr['inn'])): ?><li><span>ИНН</span><strong><?= e((string)$vr['inn']) ?></strong></li><?php endif; ?>
 <?php if (!empty($vr['doc_type'])): ?><li><span>Документ</span><strong><?= e((string)$vr['doc_type']) ?> <?= e((string)($vr['doc_number'] ?? '')) ?></strong></li><?php endif; ?>
 <?php if (!empty($vr['contact_email'])): ?><li><span>Email</span><strong><?= e((string)$vr['contact_email']) ?></strong></li><?php endif; ?>
 <?php if (!empty($vr['admin_comment'])): ?><li><span>Комментарий</span><strong><?= e((string)$vr['admin_comment']) ?></strong></li><?php endif; ?>
 </ul>
 </div>
 <?php
 $files = [
 'doc_file_front' => 'Документ (лицевая)',
 'doc_file_back' => 'Документ (оборот)',
 'selfie_file' => 'Селфи',
 'biz_doc_file' => 'Документ компании',
 ];
 foreach ($files as $fk => $flabel):
 if (empty($vr[$fk])) continue;
 $fname = basename((string)$vr[$fk]);
 ?>
 <div class="ad-box">
 <div class="ad-box-title"><?= e($flabel) ?></div>
 <a class="ad-btn ad-btn-sm" href="/uploads/verification/<?= e($fname) ?>" target="_blank" rel="noopener">Открыть файл</a>
 </div>
 <?php endforeach; ?>
 </div>
 <aside class="ad-ticket-aside">
 <div class="ad-box">
 <div class="ad-box-title">Статус</div>
 <ul class="ad-info-list">
 <li><span>Текущий</span><strong><?= e($vs) ?></strong></li>
 <li><span>Создана</span><strong><?= !empty($vr['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$vr['created_at']))) : ' - ' ?></strong></li>
 </ul>
 </div>
 <?php if ($canDecide): ?>
 <div class="ad-box">
 <div class="ad-box-title">Решение</div>
 <form method="post" action="/root/admin/verification/<?= (int)$vr['id'] ?>" style="display:flex;flex-direction:column;gap:10px;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="verif_id" value="<?= (int)$vr['id'] ?>" />
 <label class="ad-label">Комментарий</label>
 <textarea name="admin_note" class="tk-input" rows="3" placeholder="Комментарий для пользователя / лога"></textarea>
 <button class="ad-btn ad-btn-primary" name="verif_action" value="approve" style="background:#16a34a;">Одобрить</button>
 <button class="ad-btn ad-btn-primary" name="verif_action" value="reject" style="background:#dc2626;">Отклонить</button>
 </form>
 </div>
 <?php endif; ?>
 </aside>
 </div>

 <?php ?>
 <?php elseif ($section === 'moderation'): ?>
 <div class="ad-header">
 <h1 class="ad-title">Модерация</h1>
 <div class="ad-sub">Жалобы, товары, категории</div>
 </div>

 <div class="ad-tabs">
 <?php if ($perm['reports_manage']): ?>
 <a href="/root/admin/moderation?tab=reports" class="ad-tab <?= $modTab === 'reports' ? 'active' : '' ?>">
 Жалобы
 <?php if (!empty($reports)): ?>
 <span class="badge"><?= count(array_filter($reports, fn($x) => $x['status'] === 'pending')) ?></span>
 <?php endif; ?>
 </a>
 <?php endif; ?>
 <?php if ($perm['items_moderate']): ?>
 <a href="/root/admin/moderation?tab=items" class="ad-tab <?= $modTab === 'items' ? 'active' : '' ?>">
 Товары на модерации
 </a>
 <?php endif; ?>
 <?php if ($perm['categories_manage']): ?>
 <a href="/root/admin/moderation?tab=categories" class="ad-tab <?= $modTab === 'categories' ? 'active' : '' ?>">
 Категории
 </a>
 <?php endif; ?>
 </div>

 <?php if ($modTab === 'reports' && $perm['reports_manage']): ?>
 <?php ?>
 <?php if (empty($reports)): ?>
 <div class="ad-empty">Жалоб пока нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap">
 <table class="ad-table">
 <thead>
 <tr>
 <th>ID</th>
 <th>Раздел</th>
 <th>Отправитель</th>
 <th>Нарушитель</th>
 <th>Причина</th>
 <th>Сообщение</th>
 <th>Комментарий</th>
 <th>Статус</th>
 <th>Дата</th>
 <th>Действия</th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($reports as $r): ?>
 <?php
 $s = nm_report_status_meta((string)$r['status']);
 $hasMsg = !empty($r['message_id']) || !empty($r['conversation_id']) || trim((string)($r['message_text'] ?? '')) !== '';
 $sectionLabel = $hasMsg ? 'Сообщения' : ' - ';
 $convId = (int)($r['conversation_id'] ?? 0);
 $msgId = (int)($r['message_id'] ?? 0);
 $msgFull = (string)($r['message_text'] ?? '');
 $msgPreview = mb_substr($msgFull, 0, 200, 'UTF-8');
 if (mb_strlen($msgFull, 'UTF-8') > 200) {
 $msgPreview .= '…';
 }
 ?>
 <tr>
 <td><span class="ad-code"><?= (int)$r['id'] ?></span></td>
 <td>
 <span class="ad-chip" style="background:rgba(43,108,255,.15);color:#8bb4ff;"><?= e($sectionLabel) ?></span>
 <?php if ($convId > 0): ?>
 <div style="margin-top:4px;">
 <a class="ad-user-link" href="/messages/<?= $convId ?>" target="_blank" rel="noopener" style="font-size:.75rem;">Диалог #<?= $convId ?></a>
 <?php if ($msgId > 0): ?>
 <span style="font-size:.72rem;color:var(--white3);"> · msg #<?= $msgId ?></span>
 <?php endif; ?>
 </div>
 <?php elseif ($msgId > 0): ?>
 <div style="margin-top:4px;font-size:.72rem;color:var(--white3);">msg #<?= $msgId ?></div>
 <?php endif; ?>
 </td>
 <td><?php if (!empty($r['reporter_name'])): ?><a href="/users/<?= e($r['reporter_public_id'] ?? '') ?>/" class="ad-user-link"><?= e($r['reporter_name']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><?php if (!empty($r['reported_name'])): ?><a href="/users/<?= e($r['reported_public_id'] ?? '') ?>/" class="ad-user-link"><?= e($r['reported_name']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><span class="ad-chip"><?= e(nm_report_reason_label((string)$r['reason'])) ?></span></td>
 <td style="max-width:300px;">
 <?php if ($msgFull !== ''): ?>
 <div style="font-size:0.82rem;color:var(--white2);line-height:1.5;max-height:90px;overflow:auto;white-space:pre-wrap;word-break:break-word;"><?= e($msgPreview) ?></div>
 <?php else: ?>
 <span style="color:var(--white3);"> - </span>
 <?php endif; ?>
 </td>
 <td style="max-width:200px;"><div style="font-size:0.82rem;color:var(--white3);"><?= e(mb_substr((string)($r['comment'] ?? ''), 0, 80, 'UTF-8')) ?></div></td>
 <td><span class="tk-status tk-status-<?= e($s['class']) ?>"><span class="tk-status-dot"></span><?= e($s['label']) ?></span></td>
 <td><?= e(date('d.m.Y H:i', strtotime((string)$r['created_at']))) ?></td>
 <td>
 <?php if ((string)$r['status'] === 'pending'): ?>
 <button type="button" class="ad-btn ad-btn-sm"
 onclick='openReportModal(<?= (int)$r['id'] ?>, <?= json_encode((string)($r['reported_name'] ?? ''), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($sectionLabel, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($msgFull, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= $convId ?>, <?= $msgId ?>)'>
 Рассмотреть
 </button>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>

 <div class="ad-modal" id="reportModal" style="display:none;">
 <div class="ad-modal-overlay" onclick="closeReportModal()"></div>
 <div class="ad-modal-box" style="max-width:520px;">
 <div class="ad-modal-head">
 <div class="ad-modal-title">Рассмотрение жалобы</div>
 <button type="button" class="ad-modal-close" onclick="closeReportModal()">×</button>
 </div>
 <form method="post" action="/root/admin/moderation?tab=reports" id="reportDecisionForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="report_id" id="reportIdInput" value="" />

 <div style="margin-bottom:12px;font-size:0.9rem;color:var(--white2);">
 Нарушитель: <strong id="reportUserName"> - </strong>
 </div>
 <div style="margin-bottom:10px;font-size:0.85rem;color:var(--white3);">
 Раздел: <strong id="reportSectionLabel" style="color:#8bb4ff;"> - </strong>
 <span id="reportConvLinkWrap" style="display:none;"> · <a id="reportConvLink" class="ad-user-link" href="#" target="_blank" rel="noopener">Открыть диалог</a></span>
 <span id="reportMsgIdWrap" style="display:none;color:var(--white3);"> · msg #<span id="reportMsgId"></span></span>
 </div>
 <div id="reportMsgBlock" style="display:none;margin-bottom:14px;padding:12px;border-radius:10px;background:#0a0a0c;border:1px solid var(--border);">
 <div style="font-size:.72rem;font-weight:700;color:#5a5a62;text-transform:uppercase;letter-spacing:.04em;margin-bottom:6px;">Текст сообщения</div>
 <div id="reportMsgText" style="font-size:.86rem;color:var(--white2);line-height:1.5;white-space:pre-wrap;word-break:break-word;max-height:160px;overflow:auto;"></div>
 </div>

 <label class="ad-label">Решение</label>
 <select name="report_status" class="tk-select" required style="margin-bottom:12px;">
 <option value="approved">Одобрить жалобу</option>
 <option value="rejected">Отклонить жалобу</option>
 </select>

 <label class="ad-label">Комментарий модератора</label>
 <textarea name="admin_note" class="tk-input" rows="3" placeholder="Причина решения..." style="margin-bottom:14px;"></textarea>

 <div style="border-top:1px solid var(--border);padding-top:14px;margin-bottom:14px;">
 <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:0.9rem;">
 <input type="checkbox" name="ban_user" value="1" id="banUserCheck"
 onchange="document.getElementById('banDaysWrap').style.display = this.checked ? 'block' : 'none';" />
 <span>Заблокировать пользователя</span>
 </label>
 <div id="banDaysWrap" style="display:none;margin-top:10px;">
 <label class="ad-label">Срок блокировки (дней, 0 = навсегда)</label>
 <input type="number" name="ban_days" class="tk-input" value="7" min="0" max="3650" />
 </div>
 </div>

 <div style="display:flex;gap:10px;justify-content:flex-end;">
 <button type="button" class="ad-btn" onclick="closeReportModal()">Отмена</button>
 <button type="submit" class="ad-btn ad-btn-primary">Применить</button>
 </div>
 </form>
 </div>
 </div>

 <script>
 function openReportModal(reportId, userName, sectionLabel, msgText, convId, msgId) {
 document.getElementById('reportIdInput').value = reportId;
 document.getElementById('reportUserName').textContent = userName || ' - ';
 document.getElementById('reportSectionLabel').textContent = sectionLabel || ' - ';

 var convWrap = document.getElementById('reportConvLinkWrap');
 var convLink = document.getElementById('reportConvLink');
 if (convId && convId > 0) {
 convWrap.style.display = '';
 convLink.href = '/messages/' + convId;
 convLink.textContent = 'Открыть диалог #' + convId;
 } else {
 convWrap.style.display = 'none';
 convLink.href = '#';
 }

 var msgIdWrap = document.getElementById('reportMsgIdWrap');
 if (msgId && msgId > 0) {
 msgIdWrap.style.display = '';
 document.getElementById('reportMsgId').textContent = String(msgId);
 } else {
 msgIdWrap.style.display = 'none';
 }

 var msgBlock = document.getElementById('reportMsgBlock');
 var msgEl = document.getElementById('reportMsgText');
 if (msgText && String(msgText).trim() !== '') {
 msgBlock.style.display = '';
 msgEl.textContent = msgText;
 } else {
 msgBlock.style.display = 'none';
 msgEl.textContent = '';
 }

 document.getElementById('reportModal').style.display = 'flex';
 }
 function closeReportModal() {
 document.getElementById('reportModal').style.display = 'none';
 document.getElementById('reportDecisionForm').reset();
 document.getElementById('banDaysWrap').style.display = 'none';
 document.getElementById('reportMsgBlock').style.display = 'none';
 document.getElementById('reportConvLinkWrap').style.display = 'none';
 document.getElementById('reportMsgIdWrap').style.display = 'none';
 }
 </script>
 <?php endif; ?>

 <?php elseif ($modTab === 'items' && $perm['items_moderate']): ?>
 <?php if (empty($modItems)): ?>
 <div class="ad-empty">Товаров на модерации нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap">
 <table class="ad-table">
 <thead>
 <tr>
 <th>ID</th><th>Название</th><th>Продавец</th><th>Категория</th>
 <th>Цена</th><th>Статус</th><th>Действия</th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($modItems as $it): ?>
 <?php $s = nm_item_status_meta((string)($it['status'] ?? 'active')); ?>
 <tr>
 <td><span class="ad-code"><?= (int)$it['id'] ?></span></td>
 <td style="max-width:280px;"><?= e((string)($it['title'] ?? '')) ?></td>
 <td>
 <?php if (!empty($it['public_id'])): ?>
 <a href="/users/<?= e($it['public_id']) ?>/" class="ad-user-link"><?= e((string)$it['username']) ?></a>
 <?php else: ?> - <?php endif; ?>
 </td>
 <td><span class="ad-chip"><?= e((string)($it['category'] ?? 'other')) ?></span></td>
 <td><?= number_format((float)($it['price'] ?? 0), 0, '.', ' ') ?> ₽</td>
 <td><span class="tk-status tk-status-<?= e($s['class']) ?>"><span class="tk-status-dot"></span><?= e($s['label']) ?></span></td>
 <td>
 <form method="post" action="/root/admin/moderation?tab=items" style="display:inline-flex;gap:4px;flex-wrap:wrap;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="item_id" value="<?= (int)$it['id'] ?>" />
 <?php if (($it['status'] ?? '') !== 'active'): ?>
 <button class="ad-btn ad-btn-sm" name="item_status" value="active" style="color:#57F287;">Одобрить</button>
 <?php endif; ?>
 <?php if (($it['status'] ?? '') !== 'hidden'): ?>
 <button class="ad-btn ad-btn-sm" name="item_status" value="hidden">Скрыть</button>
 <?php endif; ?>
 <?php if (($it['status'] ?? '') !== 'rejected'): ?>
 <button class="ad-btn ad-btn-sm" name="item_status" value="rejected" style="color:#ff8080;">Отклонить</button>
 <?php endif; ?>
 </form>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>

 <?php elseif ($modTab === 'categories' && $perm['categories_manage']): ?>
 <div class="ad-box" style="margin-bottom:20px;">
 <div class="ad-box-title">Добавить категорию</div>
 <form method="post" action="/root/admin/moderation?tab=categories" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="category_action" value="create" />
 <div class="ad-user-grid">
 <div>
 <label class="ad-label">Название</label>
 <input type="text" name="cat_name" class="tk-input" placeholder="CS2" required />
 </div>
 <div>
 <label class="ad-label">Slug (пусто = авто)</label>
 <input type="text" name="cat_slug" class="tk-input" placeholder="cs2" />
 </div>
 </div>
 <button class="ad-btn ad-btn-primary" type="submit" style="margin-top:10px;">Создать</button>
 </form>
 </div>

 <div class="ad-section-title">Категории из таблицы item_categories</div>
 <?php if (empty($modCategories)): ?>
 <div class="ad-empty">Категорий в item_categories пока нет (таблица может отсутствовать).</div>
 <?php else: ?>
 <div class="ad-table-wrap">
 <table class="ad-table">
 <thead><tr><th>ID</th><th>Название</th><th>Slug</th><th>Статус</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($modCategories as $c): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$c['id'] ?></span></td>
 <td>
 <form method="post" action="/root/admin/moderation?tab=categories" style="display:flex;gap:6px;align-items:center;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="category_action" value="rename" />
 <input type="hidden" name="cat_id" value="<?= (int)$c['id'] ?>" />
 <input type="text" name="cat_name" class="tk-input" value="<?= e((string)$c['name']) ?>" style="padding:6px 10px;font-size:.85rem;" />
 <button class="ad-btn ad-btn-sm" type="submit">Сохранить</button>
 </form>
 </td>
 <td><code style="color:#8a8a8e;font-size:.82rem;"><?= e((string)$c['slug']) ?></code></td>
 <td><span class="tk-status tk-status-<?= !empty($c['is_active']) ? 'wait-client' : 'closed' ?>"><span class="tk-status-dot"></span><?= !empty($c['is_active']) ? 'Активна' : 'Скрыта' ?></span></td>
 <td>
 <form method="post" action="/root/admin/moderation?tab=categories" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="category_action" value="toggle" />
 <input type="hidden" name="cat_id" value="<?= (int)$c['id'] ?>" />
 <button class="ad-btn ad-btn-sm" type="submit"><?= !empty($c['is_active']) ? 'Скрыть' : 'Включить' ?></button>
 </form>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>

 <div class="ad-section-title" style="margin-top:24px;">Категории из товаров (items.category)</div>
 <?php if (empty($modCatsRaw)): ?>
 <div class="ad-empty">В товарах категорий пока нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap">
 <table class="ad-table">
 <thead><tr><th>Название</th><th>Товаров</th><th>Переименовать</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($modCatsRaw as $c): ?>
 <tr>
 <td><strong><?= e((string)$c['name']) ?></strong></td>
 <td><?= (int)$c['cnt'] ?></td>
 <td>
 <form method="post" action="/root/admin/moderation?tab=categories" style="display:flex;gap:6px;align-items:center;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="category_action" value="rename_in_items" />
 <input type="hidden" name="old_name" value="<?= e((string)$c['name']) ?>" />
 <input type="text" name="new_name" class="tk-input" placeholder="Новое имя" style="padding:6px 10px;font-size:.85rem;" required />
 <button class="ad-btn ad-btn-sm" type="submit">Переименовать</button>
 </form>
 </td>
 <td>
 <form method="post" action="/root/admin/moderation?tab=categories" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="category_action" value="hide_in_items" />
 <input type="hidden" name="cat_name" value="<?= e((string)$c['name']) ?>" />
 <button class="ad-btn ad-btn-sm" type="submit" onclick="return confirm('Скрыть все товары этой категории?');" style="color:#ff8080;">Скрыть товары</button>
 </form>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'sanctions'): ?>
 <?php
 $sanctionLabels = [
 'trade' => 'Торговая блокировка',
 'buy' => 'Блокировка покупок',
 'listing' => 'Блокировка объявлений',
 'market' => 'Блокировка маркетплейса',
 'chat' => 'Блокировка чата',
 'community' => 'Блокировка сообщества',
 'review' => 'Блокировка отзывов',
 'withdraw' => 'Блокировка вывода',
 'promo' => 'Блокировка промокодов',
 'escrow' => 'Блокировка эскроу',
 'payment' => 'Блокировка платежей',
 'trust' => 'Пониженное доверие',
 'spam' => 'Метка спама',
 'fraud' => 'Подозрение в мошенничестве',
 'multi' => 'Мультиаккаунт',
 'api' => 'Блокировка автоматизации',
 'support' => 'Ограничение поддержки',
 'profile' => 'Блокировка профиля',
 ];
 $sanctionColors = [
 'trade' => '#ef4444',
 'buy' => '#f43f5e',
 'listing' => '#f97316',
 'market' => '#ff4444',
 'chat' => '#a855f7',
 'community' => '#3b82f6',
 'review' => '#6366f1',
 'withdraw' => '#eab308',
 'promo' => '#14b8a6',
 'escrow' => '#06b6d4',
 'payment' => '#0ea5e9',
 'trust' => '#f59e0b',
 'spam' => '#fb7185',
 'fraud' => '#dc2626',
 'multi' => '#c026d3',
 'api' => '#64748b',
 'support' => '#38bdf8',
 'profile' => '#94a3b8',
 ];
 $sanctionDescs = [
 'trade' => 'Запрет на продажу и сделки',
 'buy' => 'Запрет на покупки',
 'listing' => 'Запрет на создание лотов',
 'market' => 'Полное ограничение маркетплейса',
 'chat' => 'Запрет на личные сообщения',
 'community' => 'Ограничение сообщества',
 'review' => 'Запрет на отзывы',
 'withdraw' => 'Запрет на вывод средств',
 'promo' => 'Запрет промокодов',
 'escrow' => 'Ограничение эскроу',
 'payment' => 'Ограничение платежей',
 'trust' => 'Пониженный уровень доверия',
 'spam' => 'Метка спама',
 'fraud' => 'Подозрение в мошенничестве',
 'multi' => 'Связанные аккаунты',
 'api' => 'Запрет ботов и скриптов',
 'support' => 'Ограничение обращений в поддержку',
 'profile' => 'Ограничение редактирования профиля',
 ];
 $activeCount = 0;
 foreach ($sanctions as $_s) { if (!empty($_s['is_active'])) $activeCount++; }
 ?>
 <style>
 .san-header-row { display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:20px; }
 .san-stat-pills { display:flex; gap:8px; flex-wrap:wrap; }
 .san-pill {
 display:inline-flex; align-items:center; gap:6px;
 padding:6px 12px; border-radius:999px; font-size:.78rem; font-weight:700;
 background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.35); color:#f87171;
 }
 .san-pill.muted { background:rgba(255,255,255,.04); border-color:rgba(255,255,255,.1); color:var(--white3,#888); }
 .san-type-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(140px,1fr)); gap:8px; margin-bottom:18px; }
 #sanTypeGrid { max-height:220px; overflow-y:auto; padding-right:4px; }
 .san-type-card {
 padding:12px 14px; border-radius:12px; cursor:pointer; transition:.15s;
 border:1px solid transparent; background:rgba(255,255,255,.03);
 text-align:left; font:inherit; color:inherit; width:100%;
 }
 .san-type-card:hover { background:rgba(255,255,255,.06); transform:translateY(-1px); }
 .san-type-card .st-label { font-size:.78rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; }
 .san-type-card .st-desc { font-size:.72rem; color:var(--white3,#888); margin-top:4px; line-height:1.35; }
 .san-chip {
 display:inline-flex; align-items:center; gap:5px;
 padding:3px 10px; border-radius:999px; font-size:11px; font-weight:700;
 letter-spacing:.04em; text-transform:uppercase; white-space:nowrap;
 }
 /* Custom user select */
 .us-wrap { position:relative; }
 .us-trigger {
 display:flex; align-items:center; gap:10px; width:100%;
 padding:10px 12px; border-radius:10px; cursor:pointer;
 background:var(--bg2,#161618); border:1px solid var(--border,#333);
 color:#fff; font:inherit; text-align:left; transition:.15s;
 }
 .us-trigger:hover, .us-trigger.open { border-color:#2b6cff; }
 .us-av {
 width:32px; height:32px; border-radius:50%; flex-shrink:0;
 background:linear-gradient(135deg,#3dd68c,#1faa68);
 display:flex; align-items:center; justify-content:center;
 font-size:.75rem; font-weight:800; color:#fff; overflow:hidden;
 }
 .us-av img { width:100%; height:100%; object-fit:cover; }
 .us-meta { flex:1; min-width:0; }
 .us-name { font-weight:700; font-size:.9rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
 .us-sub { font-size:.72rem; color:var(--white3,#888); }
 .us-placeholder { color:var(--white3,#888); font-size:.9rem; }
 .us-chevron { color:var(--white3,#888); font-size:.8rem; transition:.15s; }
 .us-trigger.open .us-chevron { transform:rotate(180deg); }
 .us-dropdown {
 display:none; position:absolute; left:0; right:0; top:calc(100% + 6px); z-index:50;
 background:#1a1a1e; border:1px solid var(--border,#333); border-radius:12px;
 box-shadow:0 16px 40px rgba(0,0,0,.5); overflow:hidden;
 }
 .us-dropdown.open { display:block; }
 .us-search-wrap { padding:10px; border-bottom:1px solid var(--border,#333); }
 .us-search {
 width:100%; padding:9px 12px; border-radius:8px; border:1px solid var(--border,#333);
 background:#121216; color:#fff; font:inherit; font-size:.88rem; outline:none; box-sizing:border-box;
 }
 .us-search:focus { border-color:#2b6cff; }
 .us-list { max-height:240px; overflow-y:auto; }
 .us-item {
 display:flex; align-items:center; gap:10px; padding:10px 12px; cursor:pointer;
 border:none; background:none; width:100%; text-align:left; font:inherit; color:#fff;
 }
 .us-item:hover, .us-item.active { background:rgba(43,108,255,.12); }
 .us-empty { padding:20px; text-align:center; color:var(--white3,#888); font-size:.85rem; }
 .us-loading { padding:16px; text-align:center; color:var(--white3,#888); font-size:.85rem; }
 /* Duration pills */
 .san-dur { display:flex; flex-wrap:wrap; gap:6px; }
 .san-dur-btn {
 padding:7px 12px; border-radius:8px; font-size:.8rem; font-weight:600; cursor:pointer;
 border:1px solid var(--border,#333); background:rgba(255,255,255,.03); color:var(--white2,#ccc);
 font:inherit; transition:.12s;
 }
 .san-dur-btn:hover { border-color:rgba(255,255,255,.2); color:#fff; }
 .san-dur-btn.active { border-color:#ef4444; background:rgba(239,68,68,.15); color:#f87171; }
 /* Modal polish */
 .san-modal .ad-modal-box { max-width:480px; }
 .san-modal-danger .ad-modal-box { border-color:rgba(239,68,68,.4); }
 .san-modal-actions { display:flex; gap:10px; justify-content:flex-end; margin-top:18px; }
 .san-btn-danger {
 background:#dc2626; border-color:#dc2626; color:#fff;
 padding:10px 18px; border-radius:8px; font-weight:600; font-size:.88rem;
 cursor:pointer; border:1px solid transparent; font:inherit;
 }
 .san-btn-danger:hover { background:#b91c1c; }
 .san-btn-ghost {
 background:transparent; border:1px solid var(--border,#333); color:var(--white2,#ccc);
 padding:10px 18px; border-radius:8px; font-weight:600; font-size:.88rem;
 cursor:pointer; font:inherit;
 }
 .san-btn-ghost:hover { border-color:rgba(255,255,255,.2); color:#fff; }
 .san-preview {
 display:flex; align-items:center; gap:12px; padding:12px 14px; border-radius:10px;
 background:rgba(239,68,68,.08); border:1px solid rgba(239,68,68,.25); margin-bottom:14px;
 }
 .san-preview-icon {
 width:40px; height:40px; border-radius:10px; background:rgba(239,68,68,.2);
 display:flex; align-items:center; justify-content:center; font-size:1.1rem; flex-shrink:0;
 }
 </style>

 <div class="san-header-row">
 <div>
 <h1 class="ad-title" style="margin:0;">Санкции NULLMARKET</h1>
 <div class="ad-sub" style="margin-top:4px;">Частичные ограничения · аккаунт не блокируется</div>
 </div>
 <div class="san-stat-pills">
 <span class="san-pill">⚠ <?= (int)$activeCount ?> активных</span>
 <span class="san-pill muted"><?= count($sanctions) ?> в списке</span>
 </div>
 </div>

 <div style="display:flex;gap:10px;margin-bottom:18px;flex-wrap:wrap;">
 <button type="button" class="ad-btn ad-btn-primary" id="sanOpenIssue" style="background:#dc2626;border-color:#dc2626;">
 + Выдать санкцию
 </button>
 </div>

 <div class="san-type-grid">
 <?php foreach ($sanctionLabels as $sk => $sl): ?>
 <a href="/root/admin/sanctions?filter=<?= e($sk) ?>" class="san-type-card" style="border-color:<?= e($sanctionColors[$sk]) ?>33;text-decoration:none;">
 <div class="st-label" style="color:<?= e($sanctionColors[$sk]) ?>"><?= e($sl) ?></div>
 <div class="st-desc"><?= e($sanctionDescs[$sk]) ?></div>
 </a>
 <?php endforeach; ?>
 </div>

 <form method="get" action="/root/admin/sanctions" class="ad-search-form">
 <input type="text" name="q" placeholder="Поиск: ник, ID, причина..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="filter" class="tk-select" style="max-width:180px;">
 <option value="active" <?= ($_GET['filter'] ?? 'active') === 'active' ? 'selected' : '' ?>>Активные</option>
 <option value="all" <?= ($_GET['filter'] ?? '') === 'all' ? 'selected' : '' ?>>Все</option>
 <?php foreach ($sanctionLabels as $sk => $sl): ?>
 <option value="<?= e($sk) ?>" <?= ($_GET['filter'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
 <?php endforeach; ?>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || (!empty($_GET['filter']) && $_GET['filter'] !== 'active')): ?>
 <a href="/root/admin/sanctions" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>

 <?php if (empty($sanctions)): ?>
 <div class="ad-empty">Санкций не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead>
 <tr>
 <th>Пользователь</th>
 <th>Санкция</th>
 <th>Причина</th>
 <th>Выдал</th>
 <th>Период</th>
 <th>Статус</th>
 <th></th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($sanctions as $s):
 $stype = (string)$s['type'];
 $slabel = $sanctionLabels[$stype] ?? $stype;
 $scolor = $sanctionColors[$stype] ?? '#ef4444';
 $isActive = !empty($s['is_active']);
 $exp = !empty($s['expires_at']) ? date('d.m.Y H:i', strtotime((string)$s['expires_at'])) : 'Бессрочно';
 $uname = (string)($s['username'] ?? ' - ');
 ?>
 <tr style="<?= !$isActive ? 'opacity:.5;' : '' ?>">
 <td>
 <?php if (!empty($s['public_id'])): ?>
 <a href="/users/<?= e($s['public_id']) ?>/" class="ad-user-link"><?= e($uname) ?></a>
 <div style="font-size:.72rem;color:var(--white3);"><?= e($s['public_id']) ?></div>
 <?php else: ?>
 #<?= (int)$s['user_id'] ?>
 <?php endif; ?>
 </td>
 <td>
 <span class="san-chip" style="border:1px solid <?= e($scolor) ?>55;background:<?= e($scolor) ?>18;color:<?= e($scolor) ?>;">
 <?= e($slabel) ?>
 </span>
 </td>
 <td style="max-width:200px;font-size:.85rem;"><?= e(mb_substr((string)($s['reason'] ?? ' - '), 0, 70, 'UTF-8')) ?></td>
 <td style="font-size:.85rem;"><?= e((string)($s['issuer_name'] ?? ' - ')) ?></td>
 <td style="font-size:.8rem;">
 <div><?= e(date('d.m.Y', strtotime((string)$s['created_at']))) ?></div>
 <div style="color:var(--white3);">→ <?= e($exp) ?></div>
 </td>
 <td>
 <?php if ($isActive): ?>
 <span class="tk-status tk-status-wait-support"><span class="tk-status-dot"></span>Активна</span>
 <?php else: ?>
 <span class="tk-status tk-status-closed"><span class="tk-status-dot"></span>Снята</span>
 <?php endif; ?>
 </td>
 <td style="white-space:nowrap;">
 <?php if ($isActive): ?>
 <button type="button" class="ad-btn ad-btn-sm san-revoke-btn"
 data-id="<?= (int)$s['id'] ?>"
 data-user="<?= e($uname) ?>"
 data-type="<?= e($slabel) ?>"
 data-color="<?= e($scolor) ?>">
 Снять
 </button>
 <?php endif; ?>
 <?php if (!empty($s['public_id'])): ?>
 <a href="/users/<?= e($s['public_id']) ?>/" class="ad-btn ad-btn-sm" target="_blank">Профиль</a>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 
 <div class="ad-modal san-modal san-modal-danger" id="sanIssueModal" style="display:none;">
 <div class="ad-modal-overlay" data-san-close="issue"></div>
 <div class="ad-modal-box">
 <div class="ad-modal-head">
 <div class="ad-modal-title">Выдать санкцию</div>
 <button type="button" class="ad-modal-close" data-san-close="issue">×</button>
 </div>
 <form method="post" action="/root/admin/sanctions" id="sanIssueForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="sanction_action" value="issue" />
 <input type="hidden" name="sanction_user_id" id="sanUserId" value="" />

 <label class="ad-label">Пользователь</label>
 <div class="us-wrap" id="usWrap" style="margin-bottom:14px;">
 <button type="button" class="us-trigger" id="usTrigger">
 <div class="us-av" id="usAv">?</div>
 <div class="us-meta">
 <div class="us-placeholder" id="usLabel">Найти пользователя...</div>
 </div>
 <span class="us-chevron">▾</span>
 </button>
 <div class="us-dropdown" id="usDropdown">
 <div class="us-search-wrap">
 <input type="text" class="us-search" id="usSearch" placeholder="Ник, public_id или ID..." autocomplete="off" />
 </div>
 <div class="us-list" id="usList">
 <div class="us-empty">Начните вводить имя</div>
 </div>
 </div>
 </div>

 <label class="ad-label">Тип санкции</label>
 <div class="san-type-grid" style="margin-bottom:14px;" id="sanTypeGrid">
 <?php $first = true; foreach ($sanctionLabels as $sk => $sl): ?>
 <button type="button" class="san-type-card<?= $first ? ' active' : '' ?>"
 data-type="<?= e($sk) ?>"
 style="border-color:<?= e($sanctionColors[$sk]) ?>44;<?= $first ? 'background:'.e($sanctionColors[$sk]).'18;' : '' ?>">
 <div class="st-label" style="color:<?= e($sanctionColors[$sk]) ?>"><?= e($sl) ?></div>
 <div class="st-desc"><?= e($sanctionDescs[$sk]) ?></div>
 </button>
 <?php $first = false; endforeach; ?>
 </div>
 <input type="hidden" name="sanction_type" id="sanTypeInput" value="trade" />

 <label class="ad-label">Срок</label>
 <div class="san-dur" id="sanDur" style="margin-bottom:8px;">
 <button type="button" class="san-dur-btn" data-days="1">1 день</button>
 <button type="button" class="san-dur-btn active" data-days="7">7 дней</button>
 <button type="button" class="san-dur-btn" data-days="14">14 дней</button>
 <button type="button" class="san-dur-btn" data-days="30">30 дней</button>
 <button type="button" class="san-dur-btn" data-days="90">90 дней</button>
 <button type="button" class="san-dur-btn" data-days="0">Бессрочно</button>
 </div>
 <input type="hidden" name="sanction_days" id="sanDaysInput" value="7" />

 <label class="ad-label" style="margin-top:10px;">Причина <span style="font-weight:400;color:var(--white3);">(видна в профиле)</span></label>
 <textarea name="sanction_reason" class="tk-input" rows="2" placeholder="Нарушение правил торговли, спам лотов..." maxlength="500" style="margin-bottom:4px;"></textarea>

 <div class="san-modal-actions">
 <button type="button" class="san-btn-ghost" data-san-close="issue">Отмена</button>
 <button type="submit" class="san-btn-danger" id="sanIssueSubmit">Выдать санкцию</button>
 </div>
 </form>
 </div>
 </div>

 
 <div class="ad-modal san-modal" id="sanRevokeModal" style="display:none;">
 <div class="ad-modal-overlay" data-san-close="revoke"></div>
 <div class="ad-modal-box">
 <div class="ad-modal-head">
 <div class="ad-modal-title">Снять санкцию</div>
 <button type="button" class="ad-modal-close" data-san-close="revoke">×</button>
 </div>
 <div class="san-preview">
 <div class="san-preview-icon">✓</div>
 <div>
 <div style="font-weight:700;" id="sanRevokeType"> - </div>
 <div style="font-size:.85rem;color:var(--white3);margin-top:2px;">
 Пользователь: <strong id="sanRevokeUser" style="color:#fff;"> - </strong>
 </div>
 </div>
 </div>
 <p style="font-size:.88rem;color:var(--white2,#ccc);margin:0 0 4px;line-height:1.5;">
 Ограничение будет снято. Пользователь получит уведомление. Плашка исчезнет из профиля.
 </p>
 <form method="post" action="/root/admin/sanctions" id="sanRevokeForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="sanction_revoke_id" id="sanRevokeId" value="" />
 <div class="san-modal-actions">
 <button type="button" class="san-btn-ghost" data-san-close="revoke">Отмена</button>
 <button type="submit" class="ad-btn ad-btn-primary">Снять санкцию</button>
 </div>
 </form>
 </div>
 </div>

 <script>
 (function () {
 /* ---- helpers ---- */
 function $(id) { return document.getElementById(id); }
 function openModal(id) { var m = $(id); if (m) m.style.display = 'flex'; }
 function closeModal(id) { var m = $(id); if (m) m.style.display = 'none'; }

 /* ---- Issue modal ---- */
 var issueBtn = $('sanOpenIssue');
 if (issueBtn) issueBtn.addEventListener('click', function () { openModal('sanIssueModal'); });

 document.querySelectorAll('[data-san-close]').forEach(function (el) {
 el.addEventListener('click', function () {
 var t = el.getAttribute('data-san-close');
 if (t === 'issue') closeModal('sanIssueModal');
 if (t === 'revoke') closeModal('sanRevokeModal');
 });
 });

 document.addEventListener('keydown', function (e) {
 if (e.key === 'Escape') {
 closeModal('sanIssueModal');
 closeModal('sanRevokeModal');
 closeUs();
 }
 });

 /* ---- Type cards ---- */
 var typeGrid = $('sanTypeGrid');
 var typeInput = $('sanTypeInput');
 if (typeGrid) {
 typeGrid.querySelectorAll('.san-type-card').forEach(function (card) {
 card.addEventListener('click', function () {
 typeGrid.querySelectorAll('.san-type-card').forEach(function (c) {
 c.classList.remove('active');
 c.style.background = '';
 });
 card.classList.add('active');
 var col = card.querySelector('.st-label').style.color;
 card.style.background = col ? col.replace(')', ', 0.12)').replace('rgb', 'rgba') : 'rgba(239,68,68,.12)';
 var t = card.getAttribute('data-type');
 typeInput.value = t;
 var colors = {
 trade:'#ef444422',buy:'#f43f5e22',listing:'#f9731622',market:'#ff444422',
 chat:'#a855f722',community:'#3b82f622',review:'#6366f122',
 withdraw:'#eab30822',promo:'#14b8a622',escrow:'#06b6d422',
 payment:'#0ea5e922',trust:'#f59e0b22',spam:'#fb718522',
 fraud:'#dc262622',multi:'#c026d322',api:'#64748b22',
 support:'#38bdf822',profile:'#94a3b822'
 };
 card.style.background = colors[t] || 'rgba(239,68,68,.12)';
 });
 });
 }

 /* ---- Duration ---- */
 var durWrap = $('sanDur');
 var daysInput = $('sanDaysInput');
 if (durWrap) {
 durWrap.querySelectorAll('.san-dur-btn').forEach(function (btn) {
 btn.addEventListener('click', function () {
 durWrap.querySelectorAll('.san-dur-btn').forEach(function (b) { b.classList.remove('active'); });
 btn.classList.add('active');
 daysInput.value = btn.getAttribute('data-days');
 });
 });
 }

 /* ---- Custom user select ---- */
 var usTrigger = $('usTrigger');
 var usDropdown = $('usDropdown');
 var usSearch = $('usSearch');
 var usList = $('usList');
 var usLabel = $('usLabel');
 var usAv = $('usAv');
 var sanUserId = $('sanUserId');
 var searchTimer = null;
 var selectedUser = null;

 function openUs() {
 if (!usDropdown) return;
 usDropdown.classList.add('open');
 if (usTrigger) usTrigger.classList.add('open');
 if (usSearch) { usSearch.value = ''; usSearch.focus(); }
 usList.innerHTML = '<div class="us-empty">Начните вводить имя</div>';
 }
 function closeUs() {
 if (!usDropdown) return;
 usDropdown.classList.remove('open');
 if (usTrigger) usTrigger.classList.remove('open');
 }

 if (usTrigger) {
 usTrigger.addEventListener('click', function (e) {
 e.preventDefault();
 if (usDropdown.classList.contains('open')) closeUs();
 else openUs();
 });
 }

 document.addEventListener('click', function (e) {
 var wrap = $('usWrap');
 if (wrap && !wrap.contains(e.target)) closeUs();
 });

 function renderUsers(users) {
 if (!users.length) {
 usList.innerHTML = '<div class="us-empty">Никого не найдено</div>';
 return;
 }
 usList.innerHTML = '';
 users.forEach(function (u) {
 var item = document.createElement('button');
 item.type = 'button';
 item.className = 'us-item';
 var initial = (u.username || '?').charAt(0).toUpperCase();
 var avHtml = u.avatar
 ? '<img src="' + u.avatar + '" alt="">'
 : initial;
 item.innerHTML =
 '<div class="us-av">' + avHtml + '</div>' +
 '<div class="us-meta">' +
 '<div class="us-name">' + esc(u.username) + '</div>' +
 '<div class="us-sub">ID ' + esc(u.public_id) + ' · ' + esc(u.badge_label || u.badge) + '</div>' +
 '</div>';
 item.addEventListener('click', function () { selectUser(u); });
 usList.appendChild(item);
 });
 }

 function esc(s) {
 var d = document.createElement('div');
 d.textContent = s || '';
 return d.innerHTML;
 }

 function selectUser(u) {
 selectedUser = u;
 sanUserId.value = String(u.id);
 var initial = (u.username || '?').charAt(0).toUpperCase();
 if (usAv) {
 usAv.innerHTML = u.avatar
 ? '<img src="' + esc(u.avatar) + '" alt="">'
 : initial;
 }
 var meta = usTrigger.querySelector('.us-meta') || usTrigger.querySelector('#usLabel');
 if (meta) {
 meta.id = 'usLabel';
 meta.className = 'us-meta';
 meta.innerHTML =
 '<div class="us-name">' + esc(u.username) + '</div>' +
 '<div class="us-sub">ID ' + esc(u.public_id) + ' · ' + esc(u.badge_label || u.badge) + '</div>';
 }
 closeUs();
 }

 if (usSearch) {
 usSearch.addEventListener('input', function () {
 var q = usSearch.value.trim();
 clearTimeout(searchTimer);
 if (q.length < 1) {
 usList.innerHTML = '<div class="us-empty">Начните вводить имя</div>';
 return;
 }
 usList.innerHTML = '<div class="us-loading">Поиск...</div>';
 searchTimer = setTimeout(function () {
 fetch('/root/admin/sanctions?ajax=user_search&q=' + encodeURIComponent(q), {
 credentials: 'same-origin',
 headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
 })
 .then(function (r) {
 if (!r.ok) throw new Error('HTTP ' + r.status);
 return r.text().then(function (t) {
 try { return JSON.parse(t); }
 catch (e) { throw new Error('bad_json'); }
 });
 })
 .then(function (data) {
 if (data && data.users) renderUsers(data.users);
 else usList.innerHTML = '<div class="us-empty">Ошибка поиска</div>';
 })
 .catch(function (err) {
 usList.innerHTML = '<div class="us-empty">Ошибка поиска' + (err && err.message === 'bad_json' ? ' (ответ не JSON)' : '') + '</div>';
 });
 }, 250);
 });
 }

 /* ---- Issue form validate ---- */
 var issueForm = $('sanIssueForm');
 if (issueForm) {
 issueForm.addEventListener('submit', function (e) {
 if (!sanUserId.value) {
 e.preventDefault();
 openUs();
 if (usSearch) usSearch.focus();
 return false;
 }
 });
 }

 /* ---- Revoke modal ---- */
 document.querySelectorAll('.san-revoke-btn').forEach(function (btn) {
 btn.addEventListener('click', function () {
 $('sanRevokeId').value = btn.getAttribute('data-id') || '';
 $('sanRevokeUser').textContent = btn.getAttribute('data-user') || ' - ';
 var typeEl = $('sanRevokeType');
 typeEl.textContent = btn.getAttribute('data-type') || ' - ';
 typeEl.style.color = btn.getAttribute('data-color') || '#ef4444';
 openModal('sanRevokeModal');
 });
 });
 })();
 </script>

 <?php elseif ($section === 'banlist'): ?>
 <?php
 $blLabels = [
 'temp_ban' => 'Временный бан',
 'perm_ban' => 'Перманентный бан',
 'chs' => 'ЧС (площадка)',
 'chs_staff' => 'ЧСП (сотрудники)',
 'chs_admin' => 'ЧСА (администрация)',
 ];
 $blColors = [
 'temp_ban' => '#f59e0b',
 'perm_ban' => '#ef4444',
 'chs' => '#dc2626',
 'chs_staff' => '#a855f7',
 'chs_admin' => '#7f1d1d',
 ];
 $blDescs = [
 'temp_ban' => 'Бан на срок (дни). После истечения снимается автоматически.',
 'perm_ban' => 'Бессрочная блокировка аккаунта.',
 'chs' => 'Чёрный список площадки - полный бан.',
 'chs_staff' => 'ЧСП - служебный ЧС для состава (найм/роли).',
 'chs_admin' => 'ЧСА - высший служебный ЧС (только владелец/топ снимает по процессу).',
 ];
 $canBl = !empty($perm['users_block']) || !empty($perm['sanctions_manage']);
 $okMap = [
 'applied' => 'Санкция применена',
 'revoked' => 'Санкция снята',
 ];
 $errMap = [
 'csrf' => 'Сессия устарела, обновите страницу',
 'user' => 'Пользователь не найден',
 'self' => 'Нельзя применить к себе',
 'type' => 'Неверный тип санкции',
 'reason' => 'Укажите причину',
 'id' => 'Некорректная запись',
 'not_found' => 'Запись не найдена или уже снята',
 'db' => 'Ошибка базы данных',
 ];
 ?>
 <style>
 .bl-type-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;margin:0 0 18px}
 .bl-type-card{padding:14px;border-radius:12px;border:1px solid #2a2a2e;background:#121216;cursor:pointer;transition:border-color .15s,transform .15s}
 .bl-type-card:hover{transform:translateY(-1px)}
 .bl-type-card.on{box-shadow:0 0 0 1px rgba(0,119,255,.35)}
 .bl-type-card .t{font-size:.78rem;font-weight:800;letter-spacing:.04em;text-transform:uppercase}
 .bl-type-card .d{font-size:.72rem;color:#888;margin-top:4px;line-height:1.35}
 .bl-chip{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700}
 .bl-form{display:grid;gap:12px;max-width:560px;margin-bottom:22px;padding:18px;border-radius:14px;border:1px solid #2a2a2e;background:#121216}
 .bl-form label{font-size:.72rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#888;display:block;margin-bottom:6px}
 .bl-form input,.bl-form textarea,.bl-form select{width:100%;padding:10px 12px;border-radius:10px;border:1px solid #2a2a2e;background:#0c0c10;color:#e8e8ea;font-size:.9rem}
 .bl-form textarea{min-height:80px;resize:vertical}
 .bl-days-wrap{display:none}
 .bl-days-wrap.show{display:block}
 </style>

 <div class="ad-header">
 <h1 class="ad-title">Банлист</h1>
 <div class="ad-sub">Временный / перманентный бан и три вида ЧС · применение и снятие</div>
 </div>

 <?php if (!empty($_GET['ok']) && isset($okMap[$_GET['ok']])): ?>
 <div class="ad-flash ad-flash-ok" data-ad-toast="1"><?= e($okMap[$_GET['ok']]) ?></div>
 <?php endif; ?>
 <?php if (!empty($_GET['err'])): ?>
 <div class="ad-flash ad-flash-err" data-ad-toast="1"><?= e($errMap[$_GET['err']] ?? 'Ошибка') ?><?= !empty($_GET['dbg']) ? ' · ' . e((string)$_GET['dbg']) : '' ?></div>
 <?php endif; ?>

 <?php if (!$canBl): ?>
 <div class="ad-empty">Недостаточно прав.</div>
 <?php else: ?>

 <div class="bl-type-grid">
 <?php foreach ($blLabels as $k => $lab): ?>
 <div class="bl-type-card" data-bl-type="<?= e($k) ?>" style="border-color:<?= e($blColors[$k]) ?>44;">
 <div class="t" style="color:<?= e($blColors[$k]) ?>"><?= e($lab) ?></div>
 <div class="d"><?= e($blDescs[$k]) ?></div>
 </div>
 <?php endforeach; ?>
 </div>

 <form method="post" action="/root/admin/banlist" class="bl-form" id="blApplyForm">
 <input type="hidden" name="csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>" />
 <input type="hidden" name="banlist_action" value="apply" />
 <input type="hidden" name="banlist_type" id="blType" value="temp_ban" />

 <div>
 <label>Пользователь (ник, ID или public_id)</label>
 <input type="text" name="banlist_user" id="blUser" required placeholder="username / 123 / 12345678" autocomplete="off" />
 </div>
 <div>
 <label>Тип санкции</label>
 <div style="font-size:.9rem;font-weight:700;color:#e8e8ea;" id="blTypeLabel">Временный бан</div>
 </div>
 <div class="bl-days-wrap show" id="blDaysWrap">
 <label>Срок (дней)</label>
 <input type="number" name="banlist_days" id="blDays" min="1" max="3650" value="7" />
 </div>
 <div>
 <label>Причина</label>
 <textarea name="banlist_reason" id="blReason" required placeholder="Кратко и по делу - попадёт в лог и уведомление"></textarea>
 </div>
 <div>
 <button type="button" class="ad-btn ad-btn-primary" id="blApplyBtn" style="background:#dc2626;border-color:#dc2626;">Применить санкцию</button>
 </div>
 </form>

 <form method="get" action="/root/admin/banlist" class="ad-search-form" style="margin-bottom:14px;">
 <input type="text" name="q" placeholder="Поиск: ник, ID, причина…" value="<?= e((string)($banlistQ ?? '')) ?>" />
 <select name="filter" class="tk-select" style="max-width:180px;">
 <option value="">Все типы</option>
 <?php foreach ($blLabels as $k => $lab): ?>
 <option value="<?= e($k) ?>" <?= ($banlistFilter ?? '') === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
 <?php endforeach; ?>
 </select>
 <select name="show" class="tk-select" style="max-width:140px;">
 <option value="active" <?= ($banlistShow ?? 'active') === 'active' ? 'selected' : '' ?>>Активные</option>
 <option value="all" <?= ($banlistShow ?? '') === 'all' ? 'selected' : '' ?>>Все</option>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <a href="/root/admin/banlist" class="ad-btn">Сбросить</a>
 </form>

 <?php if (empty($banlistRows)): ?>
 <div class="ad-empty">Записей в банлисте нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead>
 <tr>
 <th>Пользователь</th>
 <th>Санкция</th>
 <th>Причина</th>
 <th>Выдал</th>
 <th>Период</th>
 <th>Статус</th>
 <th></th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($banlistRows as $b):
 $bt = (string)($b['type'] ?? '');
 $lab = $blLabels[$bt] ?? $bt;
 $col = $blColors[$bt] ?? '#ef4444';
 $active = !empty($b['is_active']);
 $exp = !empty($b['expires_at']) ? date('d.m.Y H:i', strtotime((string)$b['expires_at'])) : 'бессрочно';
 $uname = (string)($b['username'] ?? ('#' . (int)$b['user_id']));
 ?>
 <tr style="<?= $active ? '' : 'opacity:.5;' ?>">
 <td>
 <?php if (!empty($b['public_id'])): ?>
 <a class="ad-user-link" href="/users/<?= e((string)$b['public_id']) ?>/"><?= e($uname) ?></a>
 <div style="font-size:.72rem;color:#888;"><?= e((string)$b['public_id']) ?></div>
 <?php else: ?>
 <?= e($uname) ?>
 <?php endif; ?>
 </td>
 <td><span class="bl-chip" style="color:<?= e($col) ?>;background:<?= e($col) ?>18;border:1px solid <?= e($col) ?>55;"><?= e($lab) ?></span></td>
 <td style="max-width:220px;font-size:.85rem;"><?= e(mb_substr((string)($b['reason'] ?? ' - '), 0, 80, 'UTF-8')) ?></td>
 <td style="font-size:.85rem;"><?= e((string)($b['admin_name'] ?? ' - ')) ?></td>
 <td style="font-size:.8rem;">
 <div><?= e(date('d.m.Y H:i', strtotime((string)$b['created_at']))) ?></div>
 <div style="color:#888;">→ <?= e($exp) ?></div>
 </td>
 <td>
 <?php if ($active): ?>
 <span class="tk-status tk-status-wait-support"><span class="tk-status-dot"></span>Активна</span>
 <?php else: ?>
 <span class="tk-status tk-status-closed"><span class="tk-status-dot"></span>Снята</span>
 <?php endif; ?>
 </td>
 <td>
 <?php if ($active): ?>
 <button type="button" class="ad-btn ad-btn-sm bl-revoke-btn"
 data-id="<?= (int)$b['id'] ?>"
 data-user="<?= e($uname) ?>"
 data-type="<?= e($lab) ?>"
 style="color:#f87171;">Снять</button>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 
 <form method="post" action="/root/admin/banlist" id="blRevokeForm" style="display:none;">
 <input type="hidden" name="csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>" />
 <input type="hidden" name="banlist_action" value="revoke" />
 <input type="hidden" name="banlist_id" id="blRevokeId" value="" />
 </form>

 <script>
 (function(){
 var labels = <?= json_encode($blLabels, JSON_UNESCAPED_UNICODE) ?>;
 var typeInput = document.getElementById('blType');
 var typeLabel = document.getElementById('blTypeLabel');
 var daysWrap = document.getElementById('blDaysWrap');
 var form = document.getElementById('blApplyForm');
 var applyBtn = document.getElementById('blApplyBtn');

 document.querySelectorAll('.bl-type-card').forEach(function(card){
 card.addEventListener('click', function(){
 document.querySelectorAll('.bl-type-card').forEach(function(c){ c.classList.remove('on'); });
 card.classList.add('on');
 var t = card.getAttribute('data-bl-type');
 typeInput.value = t;
 typeLabel.textContent = labels[t] || t;
 daysWrap.classList.toggle('show', t === 'temp_ban');
 });
 });
 var first = document.querySelector('.bl-type-card[data-bl-type="temp_ban"]');
 if (first) first.classList.add('on');

 if (applyBtn && form) {
 applyBtn.addEventListener('click', function(){
 var user = (document.getElementById('blUser').value || '').trim();
 var reason = (document.getElementById('blReason').value || '').trim();
 var t = typeInput.value;
 if (!user) { window.adToast && adToast('Укажите пользователя', 'err'); return; }
 if (!reason) { window.adToast && adToast('Укажите причину', 'err'); return; }
 var msg = 'Применить «' + (labels[t]||t) + '» к ' + user + '?';
 window.adConfirm(msg, 'Подтверждение санкции', function(){ form.submit(); });
 });
 }

 document.querySelectorAll('.bl-revoke-btn').forEach(function(btn){
 btn.addEventListener('click', function(){
 var id = btn.getAttribute('data-id');
 var user = btn.getAttribute('data-user') || '';
 var type = btn.getAttribute('data-type') || '';
 window.adConfirm('Снять «' + type + '» с ' + user + '?', 'Снятие санкции', function(){
 document.getElementById('blRevokeId').value = id;
 document.getElementById('blRevokeForm').submit();
 });
 });
 });
 })();
 </script>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'promotions'): ?>
 <?php
 $careerStaff = $careerStaff ?? [];
 $careerQueue = $careerQueue ?? [];
 $legacyPromotions = $legacyPromotions ?? ($promotions ?? []);
 $careerPerson = $careerPerson ?? null;
 $careerPersonData = $careerPersonData ?? null;
 $careerPersonQueue = $careerPersonQueue ?? [];
 $careerPersonLog = $careerPersonLog ?? [];
 $isDirector = function_exists('nm_career_can_approve_as_director')
 ? (nm_career_can_approve_as_director($viewerBadge) || !empty($GLOBALS['nm_admin_full_access']))
 : !empty($GLOBALS['nm_admin_full_access']);
 ?>

 <?php
 $promoNeed = [1=>5, 2=>30, 3=>90];
 $promoBoard = [];
 try {
 $st = $pdo->query("SELECT id, username, public_id, badge, role, created_at FROM users WHERE badge IS NOT NULL AND badge NOT IN ('','user') ORDER BY id DESC LIMIT 300");
 $rows = $st ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
 foreach ($rows as $ru) {
 $b = function_exists('nm_role_canonical') ? nm_role_canonical(mb_strtolower((string)($ru['badge']??$ru['role']??''),'UTF-8')) : mb_strtolower((string)($ru['badge']??''),'UTF-8');
 if ($b===''||$b==='user') continue;
 $lvl = function_exists('nm_admin_level') ? nm_admin_level($b) : 0;
 if ($lvl < 1 || $lvl >= 10) continue;
 $days = !empty($ru['created_at']) ? max(0,(int)floor((time()-strtotime((string)$ru['created_at']))/86400)) : 0;
 $need = $promoNeed[$lvl] ?? 0;
 $left = $need > 0 ? max(0, $need - $days) : null;
 $pct = ($need > 0) ? min(100, (int)round($days / $need * 100)) : 100;
 [$c1,$c2] = function_exists('nm_role_gradient') ? nm_role_gradient($b) : ['#64748b','#334155'];
 $promoBoard[] = [
 'u'=>$ru,'badge'=>$b,'lvl'=>$lvl,'days'=>$days,'need'=>$need,'left'=>$left,'pct'=>$pct,'c1'=>$c1,'c2'=>$c2,
 'label'=>function_exists('nm_role_label')?nm_role_label($b):$b,
 ];
 }
 usort($promoBoard, function($a,$b){
 $la = $a['left']===null ? 99999 : $a['left'];
 $lb = $b['left']===null ? 99999 : $b['left'];
 return $la <=> $lb;
 });
 } catch (Throwable $e) { $promoBoard = []; }
 ?>
 <div class="ad-header"><h1 class="ad-title">Повышения</h1><div class="ad-sub">Автоматический прогресс: 1→2 = 5 дн · 2→3 = 30 дн · 3→4 = 90 дн · с 4+ - по решению</div></div>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px;margin-bottom:22px">
 <?php foreach ($promoBoard as $pb): $u=$pb['u']; ?>
 <div class="nm-card-panel" style="padding:16px">
 <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:10px">
 <div>
 <div style="font-weight:800"><?= e((string)$u['username']) ?></div>
 <div style="font-size:12px;opacity:.5">ID <?= e((string)$u['public_id']) ?></div>
 </div>
 <span class="nm-adm-pill" style="background:linear-gradient(135deg,<?= e($pb['c1']) ?>,<?= e($pb['c2']) ?>)"><?= (int)$pb['lvl'] ?> LVL</span>
 </div>
 <div style="font-size:13px;margin-bottom:8px"><?= e((string)$pb['label']) ?></div>
 <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:6px">
 <span style="opacity:.55">На уровне <?= (int)$pb['days'] ?> дн.</span>
 <span style="color:#fbbf24;font-weight:700">
 <?php if ($pb['left'] === null): ?>По решению
 <?php elseif ($pb['left'] === 0): ?>Готов
 <?php else: ?>ещё <?= (int)$pb['left'] ?> дн.<?php endif; ?>
 </span>
 </div>
 <div class="nm-progress"><i style="width:<?= (int)$pb['pct'] ?>%"></i></div>
 <div style="margin-top:8px;font-size:11px;opacity:.45">
 <?php if ($pb['need'] > 0): ?>Норма <?= (int)$pb['need'] ?> дн. до следующего уровня
 <?php else: ?>Повышение с 4+ LVL - решение руководства
 <?php endif; ?>
 </div>
 </div>
 <?php endforeach; ?>
 <?php if (!$promoBoard): ?><div class="ad-empty">Нет сотрудников для расчёта</div><?php endif; ?>
 </div>
 <style>
 .crp-hero {
 position: relative;
 border-radius: 20px;
 padding: 28px 26px 24px;
 margin-bottom: 20px;
 overflow: hidden;
 border: 1px solid rgba(255,255,255,.08);
 background:
 radial-gradient(1200px 400px at 10% -20%, rgba(37,99,235,.35), transparent 55%),
 radial-gradient(800px 300px at 90% 0%, rgba(56,189,248,.18), transparent 50%),
 linear-gradient(160deg, #12121a 0%, #0c0c12 100%);
 box-shadow: 0 24px 60px -28px rgba(0,0,0,.7);
 }
 .crp-hero-row { display:flex; gap:20px; align-items:center; flex-wrap:wrap; }
 .crp-av {
 width: 72px; height: 72px; border-radius: 18px;
 object-fit: cover; border: 2px solid rgba(255,255,255,.12);
 background: #0a0a0e; flex-shrink: 0;
 display:flex; align-items:center; justify-content:center;
 font-size: 1.6rem; font-weight: 900; color: #7eb6ff;
 }
 .crp-title { margin:0; font-size:1.55rem; font-weight:900; letter-spacing:-.03em; color:#fff; }
 .crp-sub { margin:6px 0 0; font-size:.88rem; color:#9a9aa8; line-height:1.45; }
 .crp-stats {
 display:grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
 gap:12px; margin-top:22px;
 }
 .crp-stat {
 background: rgba(0,0,0,.28);
 border: 1px solid rgba(255,255,255,.07);
 border-radius: 14px; padding: 14px 14px 12px;
 }
 .crp-stat-l { font-size:.68rem; font-weight:800; text-transform:uppercase; letter-spacing:.06em; color:#6b6b76; }
 .crp-stat-v { margin-top:6px; font-size:1.35rem; font-weight:900; color:#fff; font-variant-numeric:tabular-nums; }
 .crp-stat-v.blue { color:#7eb6ff; }
 .crp-stat-v.green { color:#4ade80; }
 .crp-stat-v.gold { color:#fbbf24; }
 .crp-panel {
 background:#121216; border:1px solid #1e1e24; border-radius:16px;
 padding:20px 18px; margin-bottom:16px;
 box-shadow: 0 12px 36px -22px rgba(0,0,0,.55);
 }
 .crp-panel-h {
 display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;
 margin-bottom:14px;
 }
 .crp-panel-title { margin:0; font-size:1rem; font-weight:800; color:#e8e8ea; }
 .crp-ladder {
 display:flex; flex-wrap:wrap; gap:8px; align-items:center;
 }
 .crp-step {
 position:relative;
 padding:8px 14px; border-radius:12px;
 font-size:.78rem; font-weight:800;
 background:#0a0a0e; border:1px solid #2a2a32; color:#6b6b76;
 }
 .crp-step.done { border-color:rgba(34,197,94,.4); color:#4ade80; background:rgba(34,197,94,.08); }
 .crp-step.cur {
 border-color:rgba(0,119,255,.55); color:#7eb6ff;
 background:linear-gradient(135deg, rgba(0,119,255,.22), rgba(0,76,255,.08));
 box-shadow:0 0 0 3px rgba(0,119,255,.12);
 }
 .crp-step.next { border-color:rgba(251,191,36,.45); color:#fbbf24; background:rgba(251,191,36,.08); }
 .crp-bars { display:grid; gap:16px; margin-top:6px; }
 .crp-bar-head { display:flex; justify-content:space-between; align-items:baseline; margin-bottom:8px; }
 .crp-bar-label { font-size:.8rem; font-weight:800; color:#c8c8ce; }
 .crp-bar-nums { font-size:.82rem; font-weight:800; color:#8a8a96; font-variant-numeric:tabular-nums; }
 .crp-track {
 height:14px; border-radius:999px; background:#0a0a0e;
 border:1px solid #1e1e24; overflow:hidden; position:relative;
 }
 .crp-fill {
 height:100%; border-radius:999px;
 background:linear-gradient(90deg,#1d4ed8,#38bdf8);
 box-shadow:0 0 16px rgba(56,189,248,.4);
 transition:width .5s cubic-bezier(.2,.8,.2,1);
 }
 .crp-fill.warn { background:linear-gradient(90deg,#b45309,#fbbf24); box-shadow:0 0 16px rgba(251,191,36,.35); }
 .crp-fill.ok { background:linear-gradient(90deg,#047857,#34d399); box-shadow:0 0 16px rgba(52,211,153,.4); }
 .crp-req {
 display:flex; flex-wrap:wrap; gap:8px; margin-top:16px;
 padding:12px 14px; border-radius:12px; background:#0a0a0e; border:1px solid #1e1e24;
 }
 .crp-chip {
 display:inline-flex; align-items:center; gap:5px;
 padding:4px 11px; border-radius:999px;
 font-size:.72rem; font-weight:800;
 background:rgba(0,119,255,.12); color:#7eb6ff; border:1px solid rgba(0,119,255,.28);
 }
 .crp-chip.ok { background:rgba(34,197,94,.12); color:#4ade80; border-color:rgba(34,197,94,.32); }
 .crp-chip.wait { background:rgba(251,191,36,.1); color:#fbbf24; border-color:rgba(251,191,36,.3); }
 .crp-chip.no { background:rgba(239,68,68,.1); color:#f87171; border-color:rgba(239,68,68,.28); }
 .crp-actions { display:flex; flex-wrap:wrap; gap:10px; margin-top:16px; }
 .crp-pipe { display:flex; flex-wrap:wrap; gap:6px; align-items:center; margin:10px 0; }
 .crp-pipe-step {
 padding:5px 12px; border-radius:9px; font-size:.72rem; font-weight:800;
 background:#0a0a0e; border:1px solid #2a2a32; color:#6b6b76;
 }
 .crp-pipe-step.on { background:rgba(34,197,94,.12); border-color:rgba(34,197,94,.35); color:#4ade80; }
 .crp-pipe-step.active { background:rgba(0,119,255,.14); border-color:rgba(0,119,255,.45); color:#7eb6ff; }
 .crp-pipe-step.fail { background:rgba(239,68,68,.1); border-color:rgba(239,68,68,.3); color:#f87171; }
 .crp-list-grid {
 display:grid; grid-template-columns:repeat(auto-fill,minmax(280px,1fr)); gap:14px;
 }
 .crp-card-link {
 display:block; text-decoration:none; color:inherit;
 background:#121216; border:1px solid #1e1e24; border-radius:16px;
 padding:18px 16px; transition:border-color .15s, transform .15s, box-shadow .15s;
 }
 .crp-card-link:hover {
 border-color:rgba(0,119,255,.45); transform:translateY(-2px);
 box-shadow:0 16px 40px -20px rgba(0,119,255,.35);
 }
 .crp-card-top { display:flex; gap:12px; align-items:center; margin-bottom:12px; }
 .crp-mini-av {
 width:44px; height:44px; border-radius:12px; object-fit:cover;
 background:#0a0a0e; border:1px solid #2a2a32;
 display:flex; align-items:center; justify-content:center;
 font-weight:900; color:#7eb6ff; flex-shrink:0;
 }
 .crp-card-name { font-weight:800; color:#fff; font-size:.98rem; }
 .crp-card-meta { font-size:.75rem; color:#6b6b76; margin-top:2px; }
 .crp-mini-bar {
 height:8px; border-radius:999px; background:#0a0a0e; border:1px solid #1e1e24; overflow:hidden; margin-top:8px;
 }
 .crp-mini-fill {
 height:100%; border-radius:999px;
 background:linear-gradient(90deg,#1d4ed8,#38bdf8);
 }
 .crp-form-row { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-end; }
 .crp-form-row .tk-input { max-width:180px; }
 .crp-hint { font-size:.82rem; color:#7a7a84; line-height:1.5; margin:0 0 16px; }
 .crp-back { display:inline-flex; align-items:center; gap:6px; font-size:.85rem; color:#8bb4ff; text-decoration:none; font-weight:600; margin-bottom:12px; }
 .crp-back:hover { text-decoration:underline; }
 .crp-timeline { display:flex; flex-direction:column; gap:10px; }
 .crp-tl-item {
 display:grid; grid-template-columns:72px 1fr; gap:12px;
 padding:10px 12px; border-radius:12px; background:#0a0a0e; border:1px solid #1a1a20;
 }
 .crp-tl-delta { font-weight:900; font-variant-numeric:tabular-nums; }
 .crp-tl-delta.plus { color:#4ade80; }
 .crp-tl-delta.minus { color:#f87171; }
 .crp-tl-body { font-size:.84rem; color:#c8c8ce; }
 .crp-tl-meta { font-size:.72rem; color:#6b6b76; margin-top:3px; }
 .crp-search {
 display:flex; gap:10px; flex-wrap:wrap; margin-bottom:18px;
 }
 .crp-search input { flex:1; min-width:200px; }
 </style>

 <?php if ($entityId && !$careerPerson): ?>
 <a class="crp-back" href="/root/admin/promotions">← Все карьеры</a>
 <div class="ad-empty">Пользователь #<?= (int)$entityId ?> не найден.</div>

 <?php elseif ($careerPerson): ?>
 <?php
 $uid = (int)$careerPerson['id'];
 $badge = mb_strtolower((string)$careerPerson['badge'], 'UTF-8');
 $info = function_exists('nm_career_find_step') ? nm_career_find_step($badge) : null;
 $career = $careerPersonData ?: ['points'=>0,'days'=>0,'staff_since'=>date('Y-m-d')];
 $next = $info['next'] ?? null;
 $ladder = $info['ladder'] ?? [];
 $idx = (int)($info['index'] ?? 0);
 $ptsPct = 100; $daysPct = 100; $eligible = false;
 if ($next) {
 $needP = max(1, (int)$next['points']);
 $needD = max(1, (int)$next['days']);
 $ptsPct = min(100, (int)round(((int)$career['points']) / $needP * 100));
 $daysPct = min(100, (int)round(((int)$career['days']) / $needD * 100));
 $eligible = ((int)$career['points'] >= (int)$next['points']) && ((int)$career['days'] >= (int)$next['days']);
 }
 $isMax = !$next && $info;
 $notOnLadder = !$info;
 $av = '';
 if (!empty($careerPerson['avatar'])) {
 $av = '/uploads/avatars/' . rawurlencode(basename((string)$careerPerson['avatar']));
 }
 $initial = mb_strtoupper(mb_substr((string)$careerPerson['username'], 0, 1, 'UTF-8'), 'UTF-8');
 $roleLabel = function_exists('nm_role_label') ? nm_role_label($badge) : $badge;
 $activePromo = null;
 foreach ($careerPersonQueue as $q) {
 if (!in_array((string)$q['status'], ['approved','rejected','blocked'], true)) {
 $activePromo = $q; break;
 }
 }
 $dept = $info['dept'] ?? '';
 $canHead = function_exists('nm_career_can_approve_as_head')
 ? (nm_career_can_approve_as_head($viewerBadge, $dept) || !empty($GLOBALS['nm_admin_full_access']))
 : false;
 ?>
 <a class="crp-back" href="/root/admin/promotions">← Все карьеры</a>

 <div class="crp-hero">
 <div class="crp-hero-row">
 <?php if ($av): ?>
 <img class="crp-av" src="<?= e($av) ?>" alt="" />
 <?php else: ?>
 <div class="crp-av"><?= e($initial) ?></div>
 <?php endif; ?>
 <div style="min-width:0;flex:1;">
 <h1 class="crp-title"><?= e((string)$careerPerson['username']) ?></h1>
 <p class="crp-sub">
 <span class="fp-badge fp-badge-<?= e($badge) ?>"><?= e($roleLabel) ?></span>
 · ID <?= e((string)$careerPerson['public_id']) ?>
 · <a href="/root/admin/user/<?= $uid ?>" class="ad-user-link">профиль в админке</a>
 <?php if (!empty($careerPerson['email'])): ?>
 · <?= e((string)$careerPerson['email']) ?>
 <?php endif; ?>
 </p>
 </div>
 </div>
 <div class="crp-stats">
 <div class="crp-stat">
 <div class="crp-stat-l">Баллы</div>
 <div class="crp-stat-v blue"><?= (int)$career['points'] ?></div>
 </div>
 <div class="crp-stat">
 <div class="crp-stat-l">Выслуга</div>
 <div class="crp-stat-v"><?= (int)$career['days'] ?> <span style="font-size:.85rem;font-weight:700;color:#8a8a96;">дн.</span></div>
 </div>
 <div class="crp-stat">
 <div class="crp-stat-l">В штате с</div>
 <div class="crp-stat-v" style="font-size:1.05rem;"><?= e((string)$career['staff_since']) ?></div>
 </div>
 <div class="crp-stat">
 <div class="crp-stat-l">Статус</div>
 <div class="crp-stat-v <?= $eligible ? 'green' : ($isMax ? 'gold' : '') ?>" style="font-size:1rem;">
 <?php if ($activePromo): ?>На одобрении
 <?php elseif ($isMax): ?>Максимум
 <?php elseif ($eligible): ?>Готов
 <?php elseif ($notOnLadder): ?>Вне лестницы
 <?php else: ?>В процессе
 <?php endif; ?>
 </div>
 </div>
 </div>
 </div>

 <?php if ($notOnLadder): ?>
 <div class="crp-panel">
 <p class="crp-hint" style="margin:0;">
 Роль «<?= e($roleLabel) ?>» не входит в автоматические карьерные лестницы
 (или уже выше руководителя отдела). Назначьте роль из лестницы вручную в профиле,
 либо управляйте повышением только топ-ролями.
 </p>
 <div class="crp-actions">
 <a class="ad-btn ad-btn-primary" href="/root/admin/user/<?= $uid ?>">Редактировать роль</a>
 </div>
 </div>
 <?php else: ?>
 <div class="crp-panel">
 <div class="crp-panel-h">
 <h2 class="crp-panel-title">Карьерная лестница</h2>
 <?php if ($isMax): ?>
 <span class="crp-chip wait">потолок: руководитель отдела</span>
 <?php elseif ($next): ?>
 <span class="crp-chip">след.: <?= e($next['label']) ?></span>
 <?php endif; ?>
 </div>
 <div class="crp-ladder">
 <?php foreach ($ladder as $si => $step):
 $cls = 'crp-step';
 if ($si < $idx) $cls .= ' done';
 elseif ($si === $idx) $cls .= ' cur';
 elseif ($si === $idx + 1) $cls .= ' next';
 ?>
 <span class="<?= $cls ?>"><?= e($step['label']) ?></span>
 <?php if ($si < count($ladder) - 1): ?>
 <span style="color:#3a3a44;font-weight:700;">→</span>
 <?php endif; ?>
 <?php endforeach; ?>
 </div>
 </div>

 <?php if ($next): ?>
 <div class="crp-panel">
 <div class="crp-panel-h">
 <h2 class="crp-panel-title">Прогресс до «<?= e($next['label']) ?>»</h2>
 <?php if ($eligible): ?>
 <span class="crp-chip ok">условия выполнены</span>
 <?php else: ?>
 <span class="crp-chip wait">ещё не готов</span>
 <?php endif; ?>
 </div>
 <div class="crp-bars">
 <div>
 <div class="crp-bar-head">
 <span class="crp-bar-label">Баллы</span>
 <span class="crp-bar-nums"><?= (int)$career['points'] ?> / <?= (int)$next['points'] ?></span>
 </div>
 <div class="crp-track">
 <div class="crp-fill <?= $ptsPct >= 100 ? 'ok' : ($ptsPct >= 55 ? '' : 'warn') ?>" style="width:<?= $ptsPct ?>%"></div>
 </div>
 </div>
 <div>
 <div class="crp-bar-head">
 <span class="crp-bar-label">Выслуга (дни)</span>
 <span class="crp-bar-nums"><?= (int)$career['days'] ?> / <?= (int)$next['days'] ?></span>
 </div>
 <div class="crp-track">
 <div class="crp-fill <?= $daysPct >= 100 ? 'ok' : ($daysPct >= 55 ? '' : 'warn') ?>" style="width:<?= $daysPct ?>%"></div>
 </div>
 </div>
 </div>
 <div class="crp-req">
 <?php
 $needHead = !empty($next['need_head']) || (function_exists('nm_career_is_deputy_badge') && nm_career_is_deputy_badge($next['badge']));
 $needDir = !empty($next['need_dir']) || (function_exists('nm_career_is_head_badge') && nm_career_is_head_badge($next['badge'])) || $needHead;
 ?>
 <?php if ($needHead): ?><span class="crp-chip wait">нужен рук. отдела</span><?php endif; ?>
 <?php if ($needDir): ?><span class="crp-chip wait">нужен директор</span><?php endif; ?>
 <?php if (function_exists('nm_career_is_head_badge') && nm_career_is_head_badge($next['badge'])): ?>
 <span class="crp-chip">максимум системы</span>
 <?php endif; ?>
 <?php if (!$needHead && !$needDir): ?>
 <span class="crp-chip ok">без доп. одобрений</span>
 <?php endif; ?>
 </div>
 <div class="crp-actions">
 <?php if ($activePromo): ?>
 <span class="crp-chip wait">Уже есть активная заявка #<?= (int)$activePromo['id'] ?></span>
 <?php elseif ($eligible): ?>
 <form method="post" onsubmit="return confirm('Запустить повышение до «<?= e($next['label']) ?>»?');">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="career_user_id" value="<?= $uid ?>" />
 <button class="ad-btn ad-btn-primary" name="career_start_promo" value="1">Запустить повышение</button>
 </form>
 <?php else: ?>
 <span class="crp-hint" style="margin:0;">
 Нужно ещё
 <strong style="color:#e8e8ea"><?= max(0, (int)$next['points'] - (int)$career['points']) ?></strong> б.
 и
 <strong style="color:#e8e8ea"><?= max(0, (int)$next['days'] - (int)$career['days']) ?></strong> дн. выслуги
 </span>
 <?php endif; ?>
 </div>
 </div>
 <?php endif; ?>
 <?php endif; ?>

 <?php if ($activePromo): ?>
 <?php
 $q = $activePromo;
 $st = (string)$q['status'];
 $toLabel = function_exists('nm_role_label') ? nm_role_label((string)$q['to_badge']) : $q['to_badge'];
 ?>
 <div class="crp-panel">
 <div class="crp-panel-h">
 <h2 class="crp-panel-title">Активное повышение → <?= e($toLabel) ?></h2>
 <span class="crp-chip wait"><?= e($st) ?></span>
 </div>
 <div class="crp-pipe">
 <span class="crp-pipe-step on">Условия</span>
 <span style="color:#3a3a44">→</span>
 <?php if (!empty($q['requires_head'])): ?>
 <span class="crp-pipe-step <?= !empty($q['head_approved_by']) ? 'on' : ($st === 'awaiting_head' ? 'active' : '') ?>">
 Рук. отдела<?= !empty($q['head_name']) ? ': ' . e((string)$q['head_name']) : '' ?>
 </span>
 <span style="color:#3a3a44">→</span>
 <?php endif; ?>
 <?php if (!empty($q['requires_director'])): ?>
 <span class="crp-pipe-step <?= !empty($q['director_approved_by']) ? 'on' : ($st === 'awaiting_director' ? 'active' : '') ?>">
 Директор<?= !empty($q['dir_name']) ? ': ' . e((string)$q['dir_name']) : '' ?>
 </span>
 <span style="color:#3a3a44">→</span>
 <?php endif; ?>
 <span class="crp-pipe-step">Роль</span>
 </div>
 <div class="crp-actions">
 <?php if (!empty($q['requires_head']) && empty($q['head_approved_by']) && $canHead): ?>
 <form method="post">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <button class="ad-btn ad-btn-primary" name="career_approve_head" value="<?= (int)$q['id'] ?>">Одобрить как рук. отдела</button>
 </form>
 <?php endif; ?>
 <?php if ($st === 'awaiting_director' && $isDirector): ?>
 <form method="post">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <button class="ad-btn ad-btn-primary" name="career_approve_director" value="<?= (int)$q['id'] ?>">Одобрить как директор</button>
 </form>
 <?php endif; ?>
 <form method="post" onsubmit="return confirm('Отклонить?');" style="display:flex;gap:8px;flex-wrap:wrap;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="career_reject_id" value="<?= (int)$q['id'] ?>" />
 <input type="text" name="admin_note" class="tk-input" placeholder="Причина" style="max-width:180px;" />
 <button class="ad-btn" style="color:#f87171;">Отклонить</button>
 </form>
 </div>
 </div>
 <?php endif; ?>

 <div class="crp-panel">
 <div class="crp-panel-h"><h2 class="crp-panel-title">Управление баллами и выслугой</h2></div>
 <form method="post" class="crp-form-row" style="margin-bottom:14px;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="career_points_action" value="1" />
 <input type="hidden" name="career_user_id" value="<?= $uid ?>" />
 <div>
 <label class="ad-label">Δ баллов</label>
 <input type="number" name="career_points_delta" class="tk-input" required placeholder="+50" />
 </div>
 <div style="flex:1;min-width:160px;">
 <label class="ad-label">Причина</label>
 <input type="text" name="career_points_reason" class="tk-input" placeholder="Закрыл тикеты / KPI" style="max-width:100%;" />
 </div>
 <button type="submit" class="ad-btn ad-btn-primary">Начислить</button>
 </form>
 <form method="post" class="crp-form-row">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="career_set_since" value="1" />
 <input type="hidden" name="career_user_id" value="<?= $uid ?>" />
 <div>
 <label class="ad-label">Дата начала выслуги</label>
 <input type="date" name="career_staff_since" class="tk-input" required value="<?= e((string)$career['staff_since']) ?>" />
 </div>
 <button type="submit" class="ad-btn">Сохранить дату</button>
 </form>
 </div>

 <div class="crp-panel">
 <div class="crp-panel-h"><h2 class="crp-panel-title">История баллов</h2></div>
 <?php if (empty($careerPersonLog)): ?>
 <p class="crp-hint" style="margin:0;">Пока нет начислений.</p>
 <?php else: ?>
 <div class="crp-timeline">
 <?php foreach ($careerPersonLog as $lg): $d = (int)$lg['delta']; ?>
 <div class="crp-tl-item">
 <div class="crp-tl-delta <?= $d >= 0 ? 'plus' : 'minus' ?>"><?= $d >= 0 ? '+' : '' ?><?= $d ?></div>
 <div>
 <div class="crp-tl-body"><?= e((string)($lg['reason'] ?? ' - ')) ?></div>
 <div class="crp-tl-meta">
 <?= e(date('d.m.Y H:i', strtotime((string)$lg['created_at']))) ?>
 · <?= e((string)($lg['admin_name'] ?? 'система')) ?>
 </div>
 </div>
 </div>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 </div>

 <?php if (!empty($careerPersonQueue)): ?>
 <div class="crp-panel">
 <div class="crp-panel-h"><h2 class="crp-panel-title">История повышений</h2></div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>#</th><th>Из</th><th>В</th><th>Статус</th><th>Баллы/дни</th><th>Дата</th></tr></thead>
 <tbody>
 <?php foreach ($careerPersonQueue as $q): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$q['id'] ?></span></td>
 <td><?= e(function_exists('nm_role_label') ? nm_role_label((string)$q['from_badge']) : (string)$q['from_badge']) ?></td>
 <td><?= e(function_exists('nm_role_label') ? nm_role_label((string)$q['to_badge']) : (string)$q['to_badge']) ?></td>
 <td><span class="crp-chip <?= in_array($q['status'], ['approved'], true) ? 'ok' : (in_array($q['status'], ['rejected','blocked'], true) ? 'no' : 'wait') ?>"><?= e((string)$q['status']) ?></span></td>
 <td><?= (int)$q['points_at'] ?> / <?= (int)$q['days_at'] ?></td>
 <td><?= e(date('d.m.Y', strtotime((string)$q['created_at']))) ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 </div>
 <?php endif; ?>

 <?php else: ?>
 <div class="ad-header">
 <h1 class="ad-title">Карьера и повышения</h1>
 <div class="ad-sub">Откройте страницу сотрудника - у каждого своя карьера, баллы и прогресс</div>
 </div>
 <p class="crp-hint">
 Максимум автоматической системы - <strong style="color:#e8e8ea">руководитель отдела</strong>.
 Заместитель: одобрение рук. отдела + директора. Руководитель: директор + условия по баллам и выслуге.
 </p>

 <form method="get" action="/root/admin/promotions" class="crp-search" onsubmit="
 const q=this.q.value.trim();
 if(/^\d+$/.test(q)){ location.href='/root/admin/promotions/'+q; return false; }
 return true;
 ">
 <input type="text" name="q" class="tk-input" placeholder="ID пользователя или ник…" value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <button type="submit" class="ad-btn ad-btn-primary">Открыть / найти</button>
 </form>

 <?php
 $qSearch = trim((string)($_GET['q'] ?? ''));
 $list = $careerStaff;
 if ($qSearch !== '' && !preg_match('/^\d+$/', $qSearch)) {
 $list = array_values(array_filter($list, function ($u) use ($qSearch) {
 return mb_stripos((string)$u['username'], $qSearch, 0, 'UTF-8') !== false
 || mb_stripos((string)($u['public_id'] ?? ''), $qSearch, 0, 'UTF-8') !== false;
 }));
 }
 ?>

 <?php if (!empty($careerQueue)): ?>
 <div class="crp-panel">
 <div class="crp-panel-h"><h2 class="crp-panel-title">Ожидают одобрения (<?= count($careerQueue) ?>)</h2></div>
 <div class="crp-list-grid">
 <?php foreach ($careerQueue as $q): ?>
 <a class="crp-card-link" href="/root/admin/promotions/<?= (int)$q['user_id'] ?>">
 <div class="crp-card-top">
 <div class="crp-mini-av"><?= e(mb_strtoupper(mb_substr((string)($q['username'] ?? '?'), 0, 1, 'UTF-8'), 'UTF-8')) ?></div>
 <div>
 <div class="crp-card-name"><?= e((string)($q['username'] ?? '#' . $q['user_id'])) ?></div>
 <div class="crp-card-meta"><?= e((string)$q['from_badge']) ?> → <?= e((string)$q['to_badge']) ?> · <?= e((string)$q['status']) ?></div>
 </div>
 </div>
 </a>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endif; ?>

 <div class="ad-section-title" style="margin-top:8px;">Сотрудники на лестницах · <?= count($list) ?></div>
 <?php if (empty($list)): ?>
 <div class="ad-empty">Никого не найдено. Введите ID в поиск или выдайте роль из карьерной лестницы.</div>
 <?php else: ?>
 <div class="crp-list-grid">
 <?php foreach ($list as $su):
 $b = mb_strtolower((string)$su['badge'], 'UTF-8');
 $inf = function_exists('nm_career_find_step') ? nm_career_find_step($b) : null;
 $pts = (int)($su['points'] ?? 0);
 $next = $inf['next'] ?? null;
 $pct = 0;
 if ($next && (int)$next['points'] > 0) {
 $pct = min(100, (int)round($pts / (int)$next['points'] * 100));
 } elseif (!$next) {
 $pct = 100;
 }
 $av = '';
 if (!empty($su['avatar'])) {
 $av = '/uploads/avatars/' . rawurlencode(basename((string)$su['avatar']));
 }
 $ini = mb_strtoupper(mb_substr((string)$su['username'], 0, 1, 'UTF-8'), 'UTF-8');
 ?>
 <a class="crp-card-link" href="/root/admin/promotions/<?= (int)$su['id'] ?>">
 <div class="crp-card-top">
 <?php if ($av): ?>
 <img class="crp-mini-av" src="<?= e($av) ?>" alt="" />
 <?php else: ?>
 <div class="crp-mini-av"><?= e($ini) ?></div>
 <?php endif; ?>
 <div style="min-width:0;">
 <div class="crp-card-name"><?= e((string)$su['username']) ?></div>
 <div class="crp-card-meta">
 <?= e(function_exists('nm_role_label') ? nm_role_label($b) : $b) ?>
 · <?= $pts ?> б.
 <?php if ($next): ?> → <?= e($next['label']) ?><?php else: ?> · макс.<?php endif; ?>
 </div>
 </div>
 </div>
 <div class="crp-mini-bar"><div class="crp-mini-fill" style="width:<?= $pct ?>%"></div></div>
 </a>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>

 <?php if (!empty($legacyPromotions)): ?>
 <div class="crp-panel" style="margin-top:20px;">
 <div class="crp-panel-h"><h2 class="crp-panel-title">Старые заявки (legacy)</h2></div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Пользователь</th><th>Желаемая</th><th>Статус</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($legacyPromotions as $p): ?>
 <tr>
 <td><?= (int)$p['id'] ?></td>
 <td>
 <?php if (!empty($p['user_id'])): ?>
 <a class="ad-user-link" href="/root/admin/promotions/<?= (int)$p['user_id'] ?>"><?= e((string)$p['username']) ?></a>
 <?php else: ?>
 <?= e((string)($p['username'] ?? ' - ')) ?>
 <?php endif; ?>
 </td>
 <td><?= e((string)($p['desired_role'] ?? '')) ?></td>
 <td><?= e((string)$p['status']) ?></td>
 <td>
 <?php if ((string)$p['status'] === 'pending'): ?>
 <form method="post" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="promotion_id" value="<?= (int)$p['id'] ?>" />
 <button class="ad-btn ad-btn-sm" name="promotion_status" value="approved">OK</button>
 <button class="ad-btn ad-btn-sm" name="promotion_status" value="rejected" style="color:#f87171;">×</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 </div>
 <?php endif; ?>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'collaborations'): ?>
 <?php
 if (!isset($partnerApps) || !is_array($partnerApps)) {
 $partnerApps = [];
 }
 if (!isset($partnerCounts) || !is_array($partnerCounts)) {
 $partnerCounts = ['new' => 0, 'in_review' => 0, 'approved' => 0, 'rejected' => 0, 'all' => 0];
 }
 $partnerPacks = [
 'STARTER' => 'Starter', 'MEDIA' => 'Media', 'PRO' => 'Pro',
 'INTEGRATION' => 'Integration', 'ENTERPRISE' => 'Enterprise',
 'AFFILIATE' => 'Affiliate', 'CONTENT' => 'Content', 'PARTNER' => 'Partner',
 'TECH' => 'Tech', 'AGENCY' => 'Agency',
 ];
 $partnerStatuses = [
 'new' => 'Новая',
 'in_review' => 'В работе',
 'approved' => 'Одобрена',
 'rejected' => 'Отклонена',
 ];
 $partnerFilter = strtolower(trim((string)($_GET['pstatus'] ?? '')));
 $partnerAppsView = $partnerApps;
 if ($partnerFilter !== '' && isset($partnerStatuses[$partnerFilter])) {
 $partnerAppsView = array_values(array_filter(
 $partnerApps,
 static fn($r) => strtolower((string)($r['status'] ?? '')) === $partnerFilter
 ));
 }
 ?>
 <div class="ad-header">
 <h1 class="ad-title">Сотрудничество и партнёрка</h1>
 <div class="ad-sub">
 Заявки с /partnership: <strong><?= (int)($partnerCounts['all'] ?? count($partnerApps)) ?></strong>
 · классические: <strong><?= count($collaborations) ?></strong>
 </div>
 </div>

 <div class="ad-box" style="margin-bottom:20px;">
 <div class="ad-box-title">Партнёрская программа</div>
 <p style="font-size:.84rem;color:var(--white3);margin:8px 0 12px;line-height:1.45;">
 Заявки, отправленные со страницы <code>/partnership</code> (таблица partnership_applications).
 </p>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
 <a class="ad-btn <?= $partnerFilter === '' ? 'ad-btn-primary' : '' ?>" href="/root/admin/collaborations">Все (<?= (int)($partnerCounts['all'] ?? 0) ?>)</a>
 <a class="ad-btn <?= $partnerFilter === 'new' ? 'ad-btn-primary' : '' ?>" href="/root/admin/collaborations?pstatus=new">Новые (<?= (int)($partnerCounts['new'] ?? 0) ?>)</a>
 <a class="ad-btn <?= $partnerFilter === 'in_review' ? 'ad-btn-primary' : '' ?>" href="/root/admin/collaborations?pstatus=in_review">В работе (<?= (int)($partnerCounts['in_review'] ?? 0) ?>)</a>
 <a class="ad-btn <?= $partnerFilter === 'approved' ? 'ad-btn-primary' : '' ?>" href="/root/admin/collaborations?pstatus=approved">Одобрены (<?= (int)($partnerCounts['approved'] ?? 0) ?>)</a>
 <a class="ad-btn <?= $partnerFilter === 'rejected' ? 'ad-btn-primary' : '' ?>" href="/root/admin/collaborations?pstatus=rejected">Отклонены (<?= (int)($partnerCounts['rejected'] ?? 0) ?>)</a>
 </div>

 <?php if (empty($partnerAppsView)): ?>
 <div class="ad-empty" style="margin:0;">
 Партнёрских заявок пока нет<?= $partnerFilter !== '' ? ' с этим статусом' : '' ?>.
 Если заявка только что отправлена - обновите страницу. Проверьте, что на сайте залит актуальный partnership.php.
 </div>
 <?php else: ?>
 <?php foreach ($partnerAppsView as $pa): ?>
 <?php
 $paId = (int)$pa['id'];
 $paStatus = (string)($pa['status'] ?? 'new');
 $paPack = strtoupper((string)($pa['pack'] ?? ''));
 $paPackLabel = $partnerPacks[$paPack] ?? $paPack;
 ?>
 <div style="border:1px solid rgba(255,255,255,.08);border-radius:12px;padding:14px 16px;margin-bottom:12px;background:rgba(0,0,0,.22);">
 <div style="display:flex;flex-wrap:wrap;gap:8px 14px;justify-content:space-between;margin-bottom:10px;">
 <div>
 <strong style="color:#fff;">#<?= $paId ?> · <?= e($paPackLabel) ?></strong>
 <span style="color:#8a8a92;font-size:.85rem;"> · <?= e($partnerStatuses[$paStatus] ?? $paStatus) ?></span>
 <div style="font-size:.78rem;color:#6b6b73;margin-top:4px;">
 <?= e((string)($pa['created_at'] ?? '')) ?>
 <?php if (!empty($pa['user_id'])): ?>
 · <a href="/root/admin/user/<?= (int)$pa['user_id'] ?>" style="color:#8bb4ff;"><?= e((string)($pa['user_username'] ?? ('#' . $pa['user_id']))) ?></a>
 <?php else: ?>
 · без аккаунта
 <?php endif; ?>
 </div>
 </div>
 <span class="ad-code"><?= e($paPack !== '' ? $paPack : ' - ') ?></span>
 </div>
 <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:10px;font-size:.88rem;">
 <div>
 <div style="font-size:.7rem;color:#6b6b73;text-transform:uppercase;">Имя</div>
 <div style="color:#e8e8ea;"><?= e((string)($pa['name'] ?? '')) ?></div>
 </div>
 <div>
 <div style="font-size:.7rem;color:#6b6b73;text-transform:uppercase;">Контакт</div>
 <div style="color:#e8e8ea;word-break:break-all;"><?= e((string)($pa['contact'] ?? '')) ?></div>
 </div>
 <div>
 <div style="font-size:.7rem;color:#6b6b73;text-transform:uppercase;">Канал</div>
 <div style="color:#e8e8ea;word-break:break-all;"><?= e((string)($pa['channel'] ?? ' - ')) ?></div>
 </div>
 </div>
 <?php if (!empty($pa['about'])): ?>
 <div style="background:#0a0a0c;border-radius:8px;padding:10px 12px;margin-bottom:10px;font-size:.84rem;color:#b0b0b6;white-space:pre-wrap;"><?= e((string)$pa['about']) ?></div>
 <?php endif; ?>
 <?php if (!empty($pa['admin_note'])): ?>
 <div style="font-size:.82rem;color:#8bb4ff;margin-bottom:8px;"><strong>Заметка:</strong> <?= e((string)$pa['admin_note']) ?></div>
 <?php endif; ?>
 <form method="post" action="/root/admin/collaborations<?= $partnerFilter !== '' ? ('?pstatus=' . rawurlencode($partnerFilter)) : '' ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;">
 <input type="hidden" name="csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>" />
 <input type="hidden" name="partner_app_id" value="<?= $paId ?>" />
 <div style="min-width:140px;">
 <label style="display:block;font-size:.7rem;color:#6b6b73;margin-bottom:4px;">Статус</label>
 <select name="partner_status" class="tk-input" style="width:100%;">
 <?php foreach ($partnerStatuses as $sk => $sl): ?>
 <option value="<?= e($sk) ?>" <?= $paStatus === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
 <?php endforeach; ?>
 </select>
 </div>
 <div style="flex:1;min-width:180px;">
 <label style="display:block;font-size:.7rem;color:#6b6b73;margin-bottom:4px;">Заметка</label>
 <input type="text" name="admin_note" class="tk-input" style="width:100%;" value="<?= e((string)($pa['admin_note'] ?? '')) ?>" placeholder="Комментарий" />
 </div>
 <button type="submit" class="ad-btn ad-btn-primary">Сохранить</button>
 </form>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>
 </div>

 <div class="ad-box-title" style="margin-bottom:12px;">Классические заявки (таблица collaborations)</div>
 <?php if (empty($collaborations)): ?>
 <div class="ad-empty">Классических заявок нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Компания</th><th>Контакт</th><th>Email</th><th>Тип</th><th>Сообщение</th><th>Статус</th><th>Дата</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($collaborations as $c): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$c['id'] ?></span></td>
 <td><strong><?= e((string)($c['company_name'] ?? '')) ?></strong></td>
 <td><?= e((string)($c['contact_name'] ?? '')) ?></td>
 <td><?= e((string)($c['email'] ?? '')) ?></td>
 <td><span class="ad-chip"><?= e((string)($c['type'] ?? '')) ?></span></td>
 <td style="max-width:240px;"><?= e(mb_substr((string)($c['message'] ?? ''), 0, 60, 'UTF-8')) ?></td>
 <td><span class="tk-status tk-status-<?= (string)($c['status'] ?? '') === 'pending' ? 'wait-support' : ((string)($c['status'] ?? '') === 'approved' ? 'wait-client' : 'closed') ?>"><span class="tk-status-dot"></span><?= (string)($c['status'] ?? '') === 'pending' ? 'На рассмотрении' : ((string)($c['status'] ?? '') === 'approved' ? 'Одобрено' : 'Отклонено') ?></span></td>
 <td><?= !empty($c['created_at']) ? e(date('d.m.Y', strtotime((string)$c['created_at']))) : ' - ' ?></td>
 <td>
 <?php if ((string)($c['status'] ?? '') === 'pending'): ?>
 <form method="post" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="collab_id" value="<?= (int)$c['id'] ?>" />
 <input type="hidden" name="admin_note" value="Обработано" />
 <button class="ad-btn ad-btn-sm" name="collab_status" value="approved">Одобрить</button>
 <button class="ad-btn ad-btn-sm" name="collab_status" value="rejected" style="color:#ff8080;">Отклонить</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'users'): ?>
 <style>
 .usr-toolbar{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 16px}
 .usr-toolbar .tk-input,.usr-toolbar .tk-select{min-height:40px}
 .usr-toolbar input[name=q]{flex:1;min-width:200px}
 .usr-stat-chip{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:.72rem;font-weight:700;border:1px solid #2a2a2e;background:#121216;color:#9a9aa3}
 .usr-stat-chip.on{border-color:rgba(34,197,94,.35);color:#4ade80;background:rgba(34,197,94,.08)}
 .usr-stat-chip.off{border-color:rgba(239,68,68,.35);color:#f87171;background:rgba(239,68,68,.08)}
 .usr-stat-chip.ice{border-color:rgba(96,165,250,.4);color:#60a5fa;background:rgba(96,165,250,.1)}
 .usr-stat-chip.warn{border-color:rgba(251,191,36,.4);color:#fbbf24;background:rgba(251,191,36,.1)}
 .usr-stat-chip.rev{border-color:rgba(167,139,250,.4);color:#a78bfa;background:rgba(167,139,250,.1)}
 .usr-row-banned td{background:rgba(239,68,68,.04)}
 .usr-row-frozen td{background:rgba(59,130,246,.05)}
 .usr-ban-hint{display:block;font-size:.7rem;color:#f87171;margin-top:2px;max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 .usr-freeze-hint{display:block;font-size:.7rem;color:#60a5fa;margin-top:2px;max-width:220px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 .nm-user-frozen,.ad-title.nm-user-frozen{color:#60a5fa!important;text-decoration:line-through!important;text-decoration-color:rgba(96,165,250,.55)!important}
 .fp-badge-frozen{display:inline-flex!important;align-items:center;padding:3px 10px;border-radius:999px;font-size:.7rem;font-weight:800;background:linear-gradient(135deg,#3b82f6,#1e3a8a)!important;color:#fff!important;border:1px solid rgba(147,197,253,.35)!important}
 </style>
 <div class="ad-header">
 <h1 class="ad-title">Пользователи</h1>
 <div class="ad-sub"><?= count($users) ?> записей<?= !empty($_GET['q']) || !empty($_GET['role']) || !empty($_GET['status']) ? ' · фильтр' : '' ?></div>
 </div>
 <form method="get" action="/root/admin/users" class="usr-toolbar">
 <input type="text" name="q" class="tk-input" placeholder="Ник, email, public ID или #id" value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="role" class="tk-select" style="max-width:200px;">
 <option value="">Все роли</option>
 <?php foreach (nm_roles() as $code => $info): ?>
 <option value="<?= e($code) ?>" <?= ($_GET['role'] ?? '') === $code ? 'selected' : '' ?>><?= e($info['label']) ?></option>
 <?php endforeach; ?>
 </select>
 <select name="status" class="tk-select" style="max-width:160px;">
 <option value="" <?= ($_GET['status'] ?? '') === '' ? 'selected' : '' ?>>Все статусы</option>
 <option value="active" <?= ($_GET['status'] ?? '') === 'active' ? 'selected' : '' ?>>Активные</option>
 <option value="banned" <?= ($_GET['status'] ?? '') === 'banned' ? 'selected' : '' ?>>Заблокированные</option>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || !empty($_GET['role']) || !empty($_GET['status'])): ?>
 <a href="/root/admin/users" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($users)): ?>
 <div class="ad-empty">Пользователей не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead>
 <tr>
 <th>ID</th>
 <th>Пользователь</th>
 <th>Роль</th>
 <th>Premium</th>
 <th>Баланс</th>
 <th>Статус</th>
 <th>Регистрация</th>
 <th></th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($users as $u):
 $uBanned = function_exists('nm_user_row_is_banned')
 ? nm_user_row_is_banned($u)
 : ((int)($u['is_banned'] ?? 0) === 1);
 $uSt = mb_strtolower(trim((string)($u['account_status'] ?? '')), 'UTF-8');
 $uFrozen = !$uBanned && $uSt === 'frozen';
 if ($uFrozen && !empty($u['ban_until'])) {
 $__uts = strtotime((string)$u['ban_until']);
 if ($__uts && $__uts <= time()) $uFrozen = false;
 }
 $banUntilTxt = '';
 if (($uBanned || $uFrozen) && !empty($u['ban_until'])) {
 $banUntilTxt = 'до ' . date('d.m.Y', strtotime((string)$u['ban_until']));
 } elseif ($uBanned || $uFrozen) {
 $banUntilTxt = 'бессрочно';
 }
 ?>
 <tr class="<?= $uBanned ? 'usr-row-banned' : ($uFrozen ? 'usr-row-frozen' : '') ?>">
 <td><span class="ad-code"><?= e($u['public_id']) ?></span></td>
 <td>
 <?php if ($uFrozen): ?>
 <a href="/users/<?= e($u['public_id']) ?>/" class="nm-user-frozen"><?= e((string)$u['username']) ?></a>
 <?php elseif (function_exists('nm_render_username')): ?>
 <?= nm_render_username((string)$u['username'], (string)$u['public_id'], $uBanned, true) ?>
 <?php else: ?>
 <a href="/users/<?= e($u['public_id']) ?>/" class="<?= $uBanned ? 'nm-user-banned' : 'ad-user-link' ?>"><?= e((string)$u['username']) ?></a>
 <?php endif; ?>
 <div style="font-size:.75rem;color:#6b6b73;margin-top:2px;"><?= e($u['email']) ?></div>
 </td>
 <td>
 <?php if ($uBanned): ?>
 <span class="fp-badge fp-badge-banned">Заблокирован</span>
 <?php elseif ($uFrozen): ?>
 <span class="fp-badge fp-badge-frozen">Заморожен</span>
 <?php elseif (function_exists('nm_render_role_badge')): ?>
 <?= nm_render_role_badge((string)$u['badge'], false) ?>
 <?php else: ?>
 <span class="fp-badge <?= e(nm_admin_role_class((string)$u['badge'])) ?>"><?= e(nm_role_label((string)$u['badge'])) ?></span>
 <?php endif; ?>
 </td>
 <td><?= $u['premium_role'] !== '' ? '<span class="fp-badge fp-badge-' . e(mb_strtolower((string)$u['premium_role'], 'UTF-8')) . '">' . e($u['premium_role']) . '</span>' : ' - ' ?></td>
 <td style="white-space:nowrap;font-variant-numeric:tabular-nums;"><?= number_format((float)$u['balance'], 2, '.', ' ') ?> ₽</td>
 <td>
 <?php if ($uBanned): ?>
 <span class="usr-stat-chip off">Заблокирован</span>
 <?php if ($banUntilTxt !== ''): ?><span class="usr-ban-hint"><?= e($banUntilTxt) ?></span><?php endif; ?>
 <?php elseif ($uFrozen): ?>
 <span class="usr-stat-chip ice">Заморожен</span>
 <?php if ($banUntilTxt !== ''): ?><span class="usr-freeze-hint"><?= e($banUntilTxt) ?></span><?php endif; ?>
 <?php else: ?>
 <span class="usr-stat-chip on">Активен</span>
 <?php endif; ?>
 </td>
 <td><?= e(date('d.m.Y', strtotime((string)$u['created_at']))) ?></td>
 <td><a href="/root/admin/user/<?= (int)$u['id'] ?>" class="ad-btn ad-btn-sm">Управление</a></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'user' && $currentUser): ?>
 <?php
 $cuBanned = function_exists('nm_user_row_is_banned')
 ? nm_user_row_is_banned($currentUser)
 : ((int)($currentUser['is_banned'] ?? 0) === 1);
 $cuAcctStHead = mb_strtolower(trim((string)($currentUser['account_status'] ?? '')), 'UTF-8');
 $cuFrozenHead = !$cuBanned && $cuAcctStHead === 'frozen';
 if ($cuFrozenHead && !empty($currentUser['ban_until'])) {
 $__hts = strtotime((string)$currentUser['ban_until']);
 if ($__hts && $__hts <= time()) $cuFrozenHead = false;
 }
 ?>
 <div class="ad-header">
 <a href="/root/admin/users" class="tk-back">← Все пользователи</a>
 <h1 class="ad-title <?= $cuBanned ? 'nm-user-banned' : ($cuFrozenHead ? 'nm-user-frozen' : '') ?>" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
 <?= e($currentUser['username']) ?>
 <?php if ($cuBanned): ?>
 <span class="fp-badge fp-badge-banned" style="font-size:.7rem;">Заблокирован</span>
 <?php elseif ($cuFrozenHead): ?>
 <span class="fp-badge fp-badge-frozen" style="font-size:.7rem;">Заморожен</span>
 <?php endif; ?>
 </h1>
 <div class="ad-sub">
 ID <?= e($currentUser['public_id']) ?> · <?= e($currentUser['email']) ?>
 · <?= function_exists('nm_render_role_badge')
 ? nm_render_role_badge((string)($currentUser['badge'] ?? 'user'), $cuBanned)
 : '' ?>
 <?php if (!empty($perm['promotions_manage'])): ?>
 · <a href="/root/admin/promotions/<?= (int)$currentUser['id'] ?>" class="ad-user-link">Карьера и повышение</a>
 <?php endif; ?>
 · <a href="/users/<?= e($currentUser['public_id']) ?>/" class="ad-user-link" target="_blank" rel="noopener">Профиль</a>
 </div>
 </div>
 <div class="ad-user-grid">
 <div class="ad-box">
 <div class="ad-box-title">Управление</div>
 <form method="post" action="/root/admin/user/<?= (int)$currentUser['id'] ?>" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <label class="ad-label">Роль</label>
 <?php
 $allRolesList = nm_roles_extended();
 $assignable = nm_assignable_roles($viewerBadge, $allRolesList);
 $curBadgeKey = mb_strtolower((string)$currentUser['badge'], 'UTF-8');
 $superAssignUi = in_array($viewerBadge, [
 'owner','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','board_vice_chair','deputy_board_chair',
 ], true);
 $canEditThisRole = ($viewerId !== (int)$currentUser['id']) && (
 $superAssignUi
 ? !($curBadgeKey === 'owner' && $viewerBadge !== 'spec_admin')
 : (nm_role_rank($curBadgeKey) < nm_role_rank($viewerBadge))
 );
 
 if ($canEditThisRole && !isset($assignable[$curBadgeKey]) && isset($allRolesList[$curBadgeKey])) {
 
 }
 ?>
 <?php if ($viewerId === (int)$currentUser['id']): ?>
 <input type="hidden" name="badge" value="<?= e((string)$currentUser['badge']) ?>" />
 <div class="tk-input" style="opacity:.7;"><?= e(nm_role_label((string)$currentUser['badge'])) ?></div>
 <div style="font-size:.75rem;color:var(--white3);margin-top:4px;">Нельзя менять роль самому себе.</div>
 <?php elseif (!$canEditThisRole): ?>
 <input type="hidden" name="badge" value="<?= e((string)$currentUser['badge']) ?>" />
 <div class="tk-input" style="opacity:.7;"><?= e(nm_role_label((string)$currentUser['badge'])) ?></div>
 <div style="font-size:.75rem;color:#f87171;margin-top:4px;">Нельзя менять роль равного или вышестоящего.</div>
 <?php else: ?>
 <?php
 $__csId = 'cselect_badge_' . (int)$currentUser['id'];
 $__curLab = nm_role_label($curBadgeKey);
 $__groups = [];
 foreach ($assignable as $code => $info) {
 if ($code === 'founder' && !in_array($viewerBadge, ['system','founder','spec_admin'], true)
 && !(function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsername ?? ''))) {
 continue; // founder only for top
 }
 $gl = $info['group_label'] ?? ('LVL ' . (int)($info['level'] ?? 0));
 $__groups[$gl][$code] = $info;
 }
 ?>
 <div class="nm-cselect" id="<?= e($__csId) ?>">
 <input type="hidden" name="badge" value="<?= e($curBadgeKey) ?>" />
 <button type="button" class="nm-cselect-btn" onclick="nmCSelectToggle('<?= e($__csId) ?>')">
 <span class="nm-cselect-val"><?= e($__curLab) ?></span>
 <span style="opacity:.5">▾</span>
 </button>
 <div class="nm-cselect-menu">
 <?php foreach ($__groups as $gl => $items): ?>
 <div class="nm-cselect-group"><?= e($gl) ?></div>
 <?php foreach ($items as $code => $info):
 $lab = $info['label'] ?? nm_role_label($code);
 $c1 = $info['c1'] ?? '#64748b'; $c2 = $info['c2'] ?? '#334155';
 ?>
 <div class="nm-cselect-item <?= $curBadgeKey===$code?'active':'' ?>" data-value="<?= e($code) ?>" onclick="nmCSelectPick('<?= e($__csId) ?>','<?= e($code) ?>','<?= e($lab) ?>')">
 <span class="nm-cselect-pill" style="background:linear-gradient(135deg,<?= e($c1) ?>,<?= e($c2) ?>)"><?= (int)($info['level']??0) ?> LVL</span>
 <span><?= e($lab) ?></span>
 </div>
 <?php endforeach; ?>
 <?php endforeach; ?>
 </div>
 </div>
 <div style="font-size:.75rem;color:var(--white3);margin-top:4px;">
 <?php
 $superAssignUi = in_array($viewerBadge, [
 'owner','founder','director','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','board_vice_chair','deputy_board_chair','system',
 ], true) || (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 9);
 if ($superAssignUi) {
 if ($viewerBadge === 'spec_admin') {
 echo 'Вам доступна <strong style="color:#4ade80">выдача любой роли</strong>, включая owner.';
 } else {
 echo 'Вам доступна <strong style="color:#4ade80">выдача любой роли</strong> (кроме owner - только Спец. Администратор).';
 }
 } else {
 echo 'Можно выдавать только роли ниже вашей';
 $vd = nm_role_department($viewerBadge);
 if ($vd && (str_starts_with($viewerBadge, 'head_') || str_starts_with($viewerBadge, 'deputy_head_'))) {
 echo ' · отдел: <strong style="color:#fff">' . e($vd) . '</strong>';
 }
 echo '.';
 }
 ?>
 </div>
 <?php endif; ?>
 <label class="ad-label">Premium подписка</label>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px;margin-bottom:10px;">
 <?php
 $premOpts = [
 '' => ['Отсутствует', '#2a2a2e'],
 'STANDARD' => ['Standard', '#64748b'],
 'PREMIUM' => ['Premium', '#3b9eff'],
 'CORPORATE' => ['Corporate', '#a78bfa'],
 'ENTERPRISE' => ['Enterprise', '#fbbf24'],
 'SOVEREIGN' => ['Sovereign', '#f472b6'],
 'NULL' => ['NULL', '#94a3b8'],
 'VOID' => ['VOID', '#ef4444'],
 ];
 $curPrem = (string)($currentUser['premium_role'] ?? '');
 foreach ($premOpts as $k => $meta):
 $on = $curPrem === $k;
 ?>
 <label style="cursor:pointer;margin:0;">
 <input type="radio" name="premium_role" value="<?= e($k) ?>" <?= $on ? 'checked' : '' ?> style="display:none;" />
 <span style="display:block;text-align:center;padding:10px 6px;border-radius:12px;font-size:.72rem;font-weight:800;
 border:2px solid <?= $on ? e($meta[1]) : '#2a2a2e' ?>;
 background: <?= $on ? e($meta[1]).'22' : '#0c0c10' ?>;
 color: <?= $on ? e($meta[1]) : '#9a9aa2' ?>;">
 <?= e($meta[0]) ?>
 </span>
 </label>
 <?php endforeach; ?>
 </div>
 <script>
 (function(){
 document.querySelectorAll('input[name="premium_role"]').forEach(function(r){
 r.addEventListener('change', function(){
 document.querySelectorAll('input[name="premium_role"]').forEach(function(x){
 var s = x.nextElementSibling;
 if(!s) return;
 var on = x.checked;
 var c = s.style.borderColor;
 });
 var map = {'':'#2a2a2e','STANDARD':'#64748b','PREMIUM':'#3b9eff','CORPORATE':'#a78bfa','ENTERPRISE':'#fbbf24','SOVEREIGN':'#f472b6','NULL':'#94a3b8','VOID':'#ef4444'};
 document.querySelectorAll('input[name="premium_role"]').forEach(function(x){
 var s = x.nextElementSibling; if(!s) return;
 var col = map[x.value] || '#2a2a2e';
 if(x.checked){ s.style.borderColor=col; s.style.background=col+'22'; s.style.color=col; }
 else { s.style.borderColor='#2a2a2e'; s.style.background='#0c0c10'; s.style.color='#9a9aa2'; }
 });
 });
 });
 })();
 </script>
 <label class="ad-label">Баланс (₽)</label>
 <input type="number" step="0.01" name="balance" class="tk-input" value="<?= e((string)$currentUser['balance']) ?>" <?= !$perm['users_balance'] ? 'disabled' : '' ?> />

 <?php
 $canChangePublicIdUi = in_array($viewerBadge, ['owner', 'spec_admin'], true)
 || (function_exists('nm_role_rank') && nm_role_rank($viewerBadge) >= nm_role_rank('spec_admin'));
 $curPublicId = (string)($currentUser['public_id'] ?? '');
 $isSystemTarget = ($curPublicId === '00000001')
 || ((int)$currentUser['id'] === 1)
 || (mb_strtolower(trim((string)($currentUser['username'] ?? '')), 'UTF-8') === 'system');
 ?>
 <label class="ad-label">Public ID</label>
 <?php if ($canChangePublicIdUi && !$isSystemTarget): ?>
 <input type="text" name="public_id" class="tk-input" value="<?= e($curPublicId) ?>"
 pattern="[0-9]{1,12}" inputmode="numeric" maxlength="12"
 placeholder="00000002" autocomplete="off" />
 <div style="font-size:.75rem;color:var(--white3);margin-top:4px;">
 Цифровой ID профиля (например <code>00000002</code>). Должен быть уникален. NullMarket (служебный) менять нельзя.
 </div>
 <?php else: ?>
 <div class="tk-input" style="opacity:.75;"><?= e($curPublicId !== '' ? $curPublicId : ' - ') ?></div>
 <div style="font-size:.75rem;color:var(--white3);margin-top:4px;">
 <?php if ($isSystemTarget): ?>
 Public ID NullMarket заблокирован.
 <?php else: ?>
 Смена Public ID доступна Спец. Администратору и выше.
 <?php endif; ?>
 </div>
 <?php endif; ?>

 <label class="ad-label">Алиас поддержки</label>
 <?php
 $curAlias = '';
 try {
 $stA = $pdo->prepare('SELECT support_alias FROM users WHERE id = ? LIMIT 1');
 $stA->execute([(int)$currentUser['id']]);
 $curAlias = (string)($stA->fetchColumn() ?: '');
 } catch (Throwable $e) {}
 ?>
 <input type="text" name="support_alias" class="tk-input" value="<?= e($curAlias) ?>" placeholder="agent_00001" maxlength="64" />
 <div style="font-size:.75rem;color:var(--white3);margin-top:4px;">Отображается клиенту в тикетах вместо ника.</div>

 <?php
 $canSpecialUi = !empty($perm['roles_manage']) || in_array($viewerBadge, [
 'owner','spec_admin','deputy_spec_admin','gen_dir','board_chair',
 'acting_gen_dir','board_vice_chair','deputy_board_chair',
 ], true);
 $spCurrent = function_exists('nm_user_special_perms_get')
 ? nm_user_special_perms_get($pdo, (int)$currentUser['id']) : [];
 $spNote = function_exists('nm_user_special_note_get')
 ? nm_user_special_note_get($pdo, (int)$currentUser['id']) : '';
 $spLabels = [
 'tickets_reply' => 'Ответы в тикетах',
 'tickets_status' => 'Статусы тикетов',
 'users_edit' => 'Редактирование пользователей',
 'users_balance' => 'Управление балансом',
 'users_block' => 'Блокировка',
 'items_edit' => 'Редактирование товаров',
 'items_moderate' => 'Модерация товаров',
 'withdrawals_process' => 'Обработка выводов',
 'promocodes_manage' => 'Промокоды',
 'recruiting_take' => 'Рекрутинг: брать',
 'recruiting_decide' => 'Рекрутинг: решения',
 'reports_manage' => 'Жалобы',
 'promotions_manage' => 'Повышения',
 'collaborations_manage' => 'Сотрудничество',
 'notifications_send' => 'Уведомления',
 'roles_manage' => 'Управление ролями',
 'categories_manage' => 'Категории',
 'logs_view' => 'Просмотр логов',
 'settings_manage' => 'Настройки',
 'mass_actions' => 'Массовые действия',
 'view_finance' => 'Финансы',
 'sanctions_manage' => 'Санкции',
 'verification_manage' => 'Верификация',
 'analytics_view' => 'Аналитика',
 ];
 ?>
 <?php if ($canSpecialUi): ?>
 <input type="hidden" name="special_perms_save" value="1" />
 <div class="ad-box" style="margin:16px 0;padding:14px;">
 <div class="ad-box-title" style="margin-bottom:8px;">Спец. права (поверх роли)</div>
 <p style="font-size:.78rem;color:var(--white3);margin:0 0 12px;line-height:1.45;">
 Включают дополнительные права админки независимо от badge. Не снимают права, которые даёт роль.
 </p>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px;">
 <?php foreach ($spLabels as $spk => $spl):
 $on = !empty($spCurrent[$spk]);
 ?>
 <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:8px;border:1px solid <?= $on ? 'rgba(0,119,255,.45)' : '#2a2a2e' ?>;background:<?= $on ? 'rgba(0,119,255,.08)' : '#0c0c10' ?>;cursor:pointer;font-size:.8rem;color:#e8e8ea;">
 <input type="checkbox" name="special_perm[<?= e($spk) ?>]" value="1" <?= $on ? 'checked' : '' ?> style="accent-color:#2b6cff;" />
 <?= e($spl) ?>
 </label>
 <?php endforeach; ?>
 </div>
 <label class="ad-label" style="margin-top:14px;">Внутренняя заметка по сотруднику</label>
 <textarea name="admin_note" class="tk-input" rows="3" placeholder="Заметка видна только в админке…"><?= e($spNote) ?></textarea>
 </div>
 <?php endif; ?>

 <?php
 $canPanelGrantUi = !empty($perm['roles_manage']) || in_array($viewerBadge, [
 'owner', 'spec_admin', 'deputy_spec_admin', 'gen_dir', 'board_chair',
 'acting_gen_dir', 'board_vice_chair', 'deputy_board_chair', 'tech_admin',
 ], true);
 $panelCatalog = function_exists('nm_panels_catalog') ? nm_panels_catalog() : [];
 $panelCurrent = function_exists('nm_panel_access_list')
 ? nm_panel_access_list($pdo, (int)$currentUser['id']) : [];
 ?>
 <?php if ($canPanelGrantUi && $panelCatalog): ?>
 <input type="hidden" name="panel_access_save" value="1" />
 <div class="ad-box" style="margin:16px 0;padding:14px;">
 <div class="ad-box-title" style="margin-bottom:8px;">Доступ к панелям</div>
 <p style="font-size:.78rem;color:var(--white3);margin:0 0 12px;line-height:1.45;">
 Вход в отдельные панели (QQDOLBOEB и др.) без смены основной роли badge.
 </p>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:10px;">
 <?php foreach ($panelCatalog as $pCode => $pInfo):
 $on = in_array($pCode, $panelCurrent, true);
 ?>
 <label style="display:flex;flex-direction:column;gap:4px;padding:12px 14px;border-radius:10px;border:1px solid <?= $on ? 'rgba(0,119,255,.5)' : '#2a2a2e' ?>;background:<?= $on ? 'rgba(0,119,255,.1)' : '#0c0c10' ?>;cursor:pointer;">
 <span style="display:flex;align-items:center;gap:8px;font-size:.88rem;color:#e8e8ea;font-weight:600;">
 <input type="checkbox" name="panel_access[]" value="<?= e($pCode) ?>" <?= $on ? 'checked' : '' ?> style="accent-color:#2b6cff;" />
 <?= e($pInfo['label'] ?? $pCode) ?>
 </span>
 <?php if (!empty($pInfo['desc'])): ?>
 <span style="font-size:.72rem;color:var(--white3);padding-left:24px;line-height:1.35;"><?= e($pInfo['desc']) ?></span>
 <?php endif; ?>
 <?php if (!empty($pInfo['path'])): ?>
 <span style="font-size:.68rem;color:#7eb6ff;padding-left:24px;"><?= e($pInfo['path']) ?></span>
 <?php endif; ?>
 </label>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endif; ?>

 <button class="ad-btn ad-btn-primary" type="submit" name="user_save" value="1">Сохранить изменения</button>
 </form>
 </div>
 <div class="ad-box">
 <div class="ad-box-title">Информация</div>
 <ul class="ad-info-list">
 <li><span>ID</span><strong><?= e($currentUser['public_id']) ?></strong></li>
 <li><span>Ник</span><strong><?= e($currentUser['username']) ?></strong></li>
 <li><span>Email</span><strong><?= e($currentUser['email']) ?></strong></li>
 <li><span>Роль</span><strong><?= e(nm_role_label((string)$currentUser['badge'])) ?></strong></li>
 <li><span>Premium</span><strong><?= e($currentUser['premium_role'] ?: ' - ') ?></strong></li>
 <li><span>Баланс</span><strong><?= number_format((float)$currentUser['balance'], 2, '.', ' ') ?> ₽</strong></li>
 <li><span>Регистрация</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$currentUser['created_at']))) ?></strong></li>
 <?php
 $__infoSt = mb_strtolower(trim((string)($currentUser['account_status'] ?? '')), 'UTF-8');
 $__infoFrozen = ($__infoSt === 'frozen') && !$cuBanned;
 if ($__infoFrozen && !empty($currentUser['ban_until'])) {
 $__its = strtotime((string)$currentUser['ban_until']);
 if ($__its && $__its <= time()) $__infoFrozen = false;
 }
 $__infoLbl = $cuBanned ? 'Заблокирован' : ($__infoFrozen ? 'Заморожен' : 'Нет');
 $__infoCol = $cuBanned ? '#f87171' : ($__infoFrozen ? '#60a5fa' : '#4ade80');
 ?>
 <li><span>Блокировка</span><strong style="color:<?= e($__infoCol) ?>"><?= e($__infoLbl) ?></strong></li>
 </ul>
 <a href="/users/<?= e($currentUser['public_id']) ?>/" class="ad-btn ad-btn-outline" style="margin-top:12px;">Открыть профиль</a>

 <?php if (($perm['users_block'] || $perm['users_edit']) && (int)$currentUser['id'] !== $viewerId): ?>
 <?php
 $cuBanUntil = $currentUser['ban_until'] ?? null;
 $cuBanReason = trim((string)($currentUser['ban_reason'] ?? ''));
 $cuBanUntilLabel = '';
 if ($cuBanned) {
 if (!empty($cuBanUntil) && strtotime((string)$cuBanUntil) > time()) {
 $cuBanUntilLabel = date('d.m.Y H:i', strtotime((string)$cuBanUntil));
 } elseif (!empty($cuBanUntil)) {
 $cuBanUntilLabel = 'истёк ' . date('d.m.Y H:i', strtotime((string)$cuBanUntil));
 } else {
 $cuBanUntilLabel = 'бессрочно';
 }
 }
 ?>
 <?php
 $cuAcctSt = mb_strtolower(trim((string)($currentUser['account_status'] ?? '')), 'UTF-8');
 $cuFrozen = ($cuAcctSt === 'frozen') && !$cuBanned;
 
 if ($cuFrozen && !empty($currentUser['ban_until'])) {
 $__fts = strtotime((string)$currentUser['ban_until']);
 if ($__fts && $__fts <= time()) {
 $cuFrozen = false;
 }
 }
 $cuRestrictActive = $cuBanned || $cuFrozen;
 $cuRestrictLabel = $cuBanned ? 'Заблокирован' : ($cuFrozen ? 'Заморожен' : 'Нет');
 $cuRestrictColor = $cuBanned ? '#f87171' : ($cuFrozen ? '#60a5fa' : '#4ade80');
 ?>
 <div class="ad-box-title" style="margin-top:20px;">Блокировка аккаунта</div>
 <?php if ($cuRestrictActive): ?>
 <div style="padding:12px 14px;border-radius:12px;border:1px solid <?= $cuBanned ? 'rgba(239,68,68,.35)' : 'rgba(96,165,250,.4)' ?>;background:<?= $cuBanned ? 'rgba(239,68,68,.08)' : 'rgba(96,165,250,.1)' ?>;margin-bottom:12px;">
 <div style="font-weight:800;color:<?= e($cuRestrictColor) ?>;margin-bottom:6px;">
 Сейчас: <?= e($cuRestrictLabel) ?>
 </div>
 <div style="font-size:.82rem;color:#c8c8ce;line-height:1.45;">
 <div><strong style="color:#9a9aa3;">Срок:</strong> <?= e($cuBanUntilLabel !== '' ? $cuBanUntilLabel : ($cuFrozen && empty($currentUser['ban_until']) ? 'бессрочно' : ' - ')) ?></div>
 <?php if ($cuBanReason !== ''): ?>
 <div style="margin-top:6px;white-space:pre-wrap;"><strong style="color:#9a9aa3;">Причина:</strong><br><?= e(mb_strimwidth($cuBanReason, 0, 400, '…', 'UTF-8')) ?></div>
 <?php endif; ?>
 </div>
 </div>
 <form method="post" action="/root/admin/user/<?= (int)$currentUser['id'] ?>" onsubmit="return confirm('Снять ограничение с аккаунта?');">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="unblock_user_id" value="<?= (int)$currentUser['id'] ?>" />
 <button type="submit" class="ad-btn ad-btn-outline" style="width:100%;border-color:rgba(34,197,94,.4);color:#4ade80;">Снять ограничение</button>
 </form>
 <?php else: ?>
 <form method="post" action="/root/admin/user/<?= (int)$currentUser['id'] ?>" class="ad-form" id="usrBanForm" style="display:flex;flex-direction:column;gap:10px;margin-top:8px;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="block_user_id" value="<?= (int)$currentUser['id'] ?>" />

 <label class="ad-label" for="block_action">Действие</label>
 <select name="block_action" id="block_action" class="ad-native tk-input" style="width:100%;">
 <option value="ban">Забанить</option>
 <option value="freeze">Заморозить</option>
 </select>

 <label class="ad-label" for="ban_preset">Срок</label>
 <select name="ban_preset" id="ban_preset" class="ad-native tk-input" style="width:100%;">
 <option value="1">1 день</option>
 <option value="3">3 дня</option>
 <option value="7" selected>7 дней</option>
 <option value="30">30 дней</option>
 <option value="90">90 дней</option>
 <option value="permanent">Навсегда</option>
 <option value="custom">Свой срок (дней ниже)</option>
 </select>

 <label class="ad-label" for="ban_days">Свой срок (дней)</label>
 <input type="number" name="ban_days" id="ban_days" class="tk-input" min="1" max="3650" placeholder="Только если выбран «Свой срок»" style="width:100%;" />

 <label class="ad-label" for="block_reason">Причина</label>
 <input type="text" name="block_reason" id="block_reason" class="tk-input" placeholder="Нарушение правил, проверка…" required maxlength="255" style="width:100%;" />

 <label class="ad-label" for="block_comment">Комментарий</label>
 <textarea name="block_comment" id="block_comment" class="tk-input" rows="3" placeholder="Подробности для логов и уведомления" style="width:100%;"></textarea>

 <button type="submit" class="ad-btn ad-btn-primary" style="width:100%;background:#b91c1c;border:1px solid #7f1d1d;color:#fff;" onclick="return confirm('Применить ограничение к аккаунту?');">Применить</button>
 </form>
 <?php endif; ?>
 <?php endif; ?>
 </div>
 </div>

 <?php if (!empty($userTickets)): ?>
 <div class="ad-section-title">Обращения пользователя (<?= count($userTickets) ?>)</div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Код</th><th>Тема</th><th>Статус</th><th>Обновлён</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($userTickets as $ut): $us = nm_ticket_status_meta_safe((string)$ut['status']); ?>
 <tr>
 <td><span class="ad-code">ID: <?= e($ut['ticket_code']) ?></span></td>
 <td><?= e($ut['subject']) ?></td>
 <td><span class="tk-status tk-status-<?= e($us['class']) ?>"><span class="tk-status-dot"></span><?= e($us['label']) ?></span></td>
 <td><?= e(nm_admin_relative_time((string)$ut['updated_at'])) ?></td>
 <td><a href="/root/admin/ticket/<?= (int)$ut['id'] ?>" class="ad-btn ad-btn-sm">Открыть</a></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php if (!empty($userItems)): ?>
 <div class="ad-section-title">Товары пользователя (<?= count($userItems) ?>)</div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Название</th><th>Цена</th><th>Категория</th><th>Статус</th></tr></thead>
 <tbody>
 <?php foreach ($userItems as $ui): $uis = nm_item_status_meta((string)($ui['status'] ?? 'active')); ?>
 <tr>
 <td><span class="ad-code"><?= (int)$ui['id'] ?></span></td>
 <td><?= e((string)$ui['title']) ?></td>
 <td><?= number_format((float)$ui['price'], 0, '.', ' ') ?> ₽</td>
 <td><span class="ad-chip"><?= e((string)($ui['category'] ?? ' - ')) ?></span></td>
 <td><span class="tk-status tk-status-<?= e($uis['class']) ?>"><span class="tk-status-dot"></span><?= e($uis['label']) ?></span></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'items'): ?>
 <div class="ad-header"><h1 class="ad-title">Товары</h1><div class="ad-sub"><?= count($items) ?> записей</div></div>
 <form method="get" action="/root/admin/items" class="ad-search-form">
 <input type="text" name="q" placeholder="Поиск по названию, продавцу, категории..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="status" class="tk-select" style="max-width:180px;">
 <option value="">Все статусы</option>
 <?php foreach (['active'=>'Активен','pending'=>'На модерации','hidden'=>'Скрыт','rejected'=>'Отклонён'] as $sk=>$sv): ?>
 <option value="<?= e($sk) ?>" <?= ($_GET['status'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sv) ?></option>
 <?php endforeach; ?>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || !empty($_GET['status'])): ?>
 <a href="/root/admin/items" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($items)): ?>
 <div class="ad-empty">Товаров не найдено.</div>
 <?php else: ?>
 <form method="post" id="massItemsForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="mass_item_action" id="massItemsAction" value="" />
 <?php if ($perm['mass_actions']): ?>
 <div style="display:flex;gap:8px;margin:12px 0;">
 <button type="button" class="ad-btn ad-btn-sm" onclick="massItems('activate')">Активировать выбранные</button>
 <button type="button" class="ad-btn ad-btn-sm" onclick="massItems('hide')">Скрыть выбранные</button>
 <button type="button" class="ad-btn ad-btn-sm" onclick="massItems('delete')" style="color:#ff8080;">Удалить выбранные</button>
 </div>
 <?php endif; ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead>
 <tr>
 <?php if ($perm['mass_actions']): ?><th><input type="checkbox" onclick="document.querySelectorAll('.item-cb').forEach(x=>x.checked=this.checked)" /></th><?php endif; ?>
 <th>ID</th><th>Название</th><th>Продавец</th><th>Цена</th><th>Категория</th><th>Статус</th><th>Действия</th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($items as $i): ?>
 <tr>
 <?php if ($perm['mass_actions']): ?>
 <td><input type="checkbox" name="item_ids[]" value="<?= (int)$i['id'] ?>" class="item-cb" /></td>
 <?php endif; ?>
 <td><span class="ad-code"><?= (int)$i['id'] ?></span></td>
 <td><?= e((string)($i['title'] ?? '')) ?></td>
 <td><?php if (!empty($i['public_id'])): ?><a href="/users/<?= e($i['public_id']) ?>/" class="ad-user-link"><?= e((string)$i['username']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><?= number_format((float)($i['price'] ?? 0), 0, '.', ' ') ?> ₽</td>
 <td><span class="ad-chip"><?= e((string)($i['category'] ?? 'other')) ?></span></td>
 <td><span class="tk-status tk-status-<?= ($i['status'] ?? 'active') === 'active' ? 'wait-client' : 'closed' ?>"><span class="tk-status-dot"></span><?= ($i['status'] ?? 'active') === 'active' ? 'Активен' : 'Скрыт' ?></span></td>
 <td>
 <?php if ($perm['items_edit']): ?>
 <form method="post" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="item_id" value="<?= (int)$i['id'] ?>" />
 <?php if (($i['status'] ?? 'active') === 'active'): ?>
 <button class="ad-btn ad-btn-sm" name="item_action" value="hide">Скрыть</button>
 <?php else: ?>
 <button class="ad-btn ad-btn-sm" name="item_action" value="activate">Вернуть</button>
 <?php endif; ?>
 <button class="ad-btn ad-btn-sm" name="item_action" value="delete" onclick="return confirm('Удалить товар?');" style="color:#ff8080;">Удалить</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 </form>
 <?php if ($perm['mass_actions']): ?>
 <script>
 function massItems(action) {
 const checked = document.querySelectorAll('.item-cb:checked');
 if (!checked.length) { alert('Выберите товары'); return; }
 const confirmText = {
 'activate':'Активировать выбранные товары?',
 'hide':'Скрыть выбранные товары?',
 'delete':'Удалить выбранные товары? Это действие необратимо!'
 }[action];
 if (!confirm(confirmText)) return;
 document.getElementById('massItemsAction').value = action;
 document.getElementById('massItemsForm').submit();
 }
 </script>
 <?php endif; ?>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'orders'): ?>
 <div class="ad-header"><h1 class="ad-title">Заказы</h1><div class="ad-sub"><?= count($orders) ?> записей</div></div>
 <form method="get" action="/root/admin/orders" class="ad-search-form">
 <input type="text" name="q" placeholder="Поиск по покупателю, товару..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="status" class="tk-select" style="max-width:180px;">
 <option value="">Все статусы</option>
 <?php foreach (['pending'=>'Ожидает','closed'=>'Закрыт','cancelled'=>'Отменён'] as $sk=>$sv): ?>
 <option value="<?= e($sk) ?>" <?= ($_GET['status'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sv) ?></option>
 <?php endforeach; ?>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || !empty($_GET['status'])): ?>
 <a href="/root/admin/orders" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($orders)): ?>
 <div class="ad-empty">Заказов не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Покупатель</th><th>Товар</th><th>Сумма</th><th>Статус</th><th>Дата</th></tr></thead>
 <tbody>
 <?php foreach ($orders as $o): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$o['id'] ?></span></td>
 <td><?php if (!empty($o['public_id'])): ?><a href="/users/<?= e($o['public_id']) ?>/" class="ad-user-link"><?= e((string)$o['username']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><?= e((string)($o['item_title'] ?? ' - ')) ?></td>
 <td><?= number_format((float)($o['total'] ?? 0), 0, '.', ' ') ?> ₽</td>
 <td><span class="tk-status tk-status-<?= (string)($o['status'] ?? 'pending') === 'closed' ? 'wait-client' : 'wait-support' ?>"><span class="tk-status-dot"></span><?= e((string)($o['status'] ?? 'pending')) ?></span></td>
 <td><?= e(date('d.m.Y', strtotime((string)($o['created_at'] ?? 'now')))) ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'withdrawals'): ?>
 <div class="ad-header"><h1 class="ad-title">Вывод средств</h1><div class="ad-sub"><?= count($withdrawals) ?> заявок</div></div>
 <form method="get" action="/root/admin/withdrawals" class="ad-search-form">
 <input type="text" name="q" placeholder="Поиск по пользователю, реквизитам..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <select name="status" class="tk-select" style="max-width:180px;">
 <option value="">Все статусы</option>
 <?php foreach (['pending'=>'Ожидает','completed'=>'Выполнен','rejected'=>'Отклонён'] as $sk=>$sv): ?>
 <option value="<?= e($sk) ?>" <?= ($_GET['status'] ?? '') === $sk ? 'selected' : '' ?>><?= e($sv) ?></option>
 <?php endforeach; ?>
 </select>
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q']) || !empty($_GET['status'])): ?>
 <a href="/root/admin/withdrawals" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($withdrawals)): ?>
 <div class="ad-empty">Заявок не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Пользователь</th><th>Сумма</th><th>Реквизиты</th><th>Статус</th><th>Дата</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($withdrawals as $w): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$w['id'] ?></span></td>
 <td><?php if (!empty($w['public_id'])): ?><a href="/users/<?= e($w['public_id']) ?>/" class="ad-user-link"><?= e((string)$w['username']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><?= number_format((float)($w['amount'] ?? 0), 2, '.', ' ') ?> ₽</td>
 <td><?= e((string)($w['details'] ?? ' - ')) ?></td>
 <td><span class="tk-status tk-status-<?= (string)$w['status'] === 'completed' ? 'wait-client' : ((string)$w['status'] === 'rejected' ? 'closed' : 'wait-support') ?>"><span class="tk-status-dot"></span><?= e((string)$w['status']) ?></span></td>
 <td><?= e(date('d.m.Y', strtotime((string)($w['created_at'] ?? 'now')))) ?></td>
 <td>
 <?php if ($perm['withdrawals_process'] && (string)$w['status'] === 'pending'): ?>
 <form method="post" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="withdrawal_id" value="<?= (int)$w['id'] ?>" />
 <button class="ad-btn ad-btn-sm" name="withdrawal_action" value="approve">Подтвердить</button>
 <button class="ad-btn ad-btn-sm" name="withdrawal_action" value="reject" style="color:#ff8080;">Отклонить</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'promocodes'): ?>
 <div class="ad-header"><h1 class="ad-title">Промокоды</h1><div class="ad-sub"><?= count($promocodes) ?> записей</div></div>
 <div class="ad-box" style="margin-bottom:20px;">
 <div class="ad-box-title">Создать промокод</div>
 <form method="post" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <div class="ad-user-grid">
 <div><label class="ad-label">Код</label><input type="text" name="promo_code" class="tk-input" placeholder="PROMO2026" required /></div>
 <div><label class="ad-label">Тип скидки</label><select name="promo_type" class="tk-select"><option value="percent">Процент (%)</option><option value="fixed">Фиксированная (₽)</option></select></div>
 </div>
 <div class="ad-user-grid">
 <div><label class="ad-label">Значение</label><input type="number" step="0.01" name="promo_value" class="tk-input" required /></div>
 <div><label class="ad-label">Макс. использований (пусто = ∞)</label><input type="number" name="promo_max_uses" class="tk-input" /></div>
 </div>
 <button class="ad-btn ad-btn-primary" type="submit" style="margin-top:10px;">Создать</button>
 </form>
 </div>
 <?php if (empty($promocodes)): ?>
 <div class="ad-empty">Промокодов нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Код</th><th>Тип</th><th>Скидка</th><th>Использовано</th><th>Статус</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($promocodes as $p): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$p['id'] ?></span></td>
 <td><strong><?= e((string)$p['code']) ?></strong></td>
 <td><?= e((string)$p['discount_type']) ?></td>
 <td><?= e((string)$p['discount_value']) ?><?= $p['discount_type'] === 'percent' ? '%' : '₽' ?></td>
 <td><?= (int)($p['used_count'] ?? 0) ?><?= !empty($p['max_uses']) ? '/' . (int)$p['max_uses'] : '' ?></td>
 <td><span class="tk-status tk-status-<?= !empty($p['is_active']) ? 'wait-client' : 'closed' ?>"><span class="tk-status-dot"></span><?= !empty($p['is_active']) ? 'Активен' : 'Отключён' ?></span></td>
 <td>
 <form method="post" style="display:inline;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <button class="ad-btn ad-btn-sm" name="promo_toggle" value="<?= (int)$p['id'] ?>"><?= !empty($p['is_active']) ? 'Отключить' : 'Включить' ?></button>
 <button class="ad-btn ad-btn-sm" name="promo_delete" value="<?= (int)$p['id'] ?>" onclick="return confirm('Удалить промокод?');" style="color:#ff8080;">Удалить</button>
 </form>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
<style id="nm-ui-legacy-bridge">
 /* Unify remaining classic sections with staff-profile language */
 .ad-header{margin-bottom:16px;padding:18px 20px;border-radius:22px;border:1px solid rgba(124,58,237,.25);background:radial-gradient(900px 260px at 90% 0%,rgba(124,58,237,.16),transparent 55%),linear-gradient(160deg,#12131a,#0c0d12);box-shadow:0 20px 50px -28px rgba(0,0,0,.7)}
 .ad-title{margin:0;font-size:1.35rem;font-weight:800;color:#fff;letter-spacing:-.02em}
 .ad-sub{margin-top:6px;font-size:13px;color:rgba(255,255,255,.55)}
 .ad-box{border-radius:16px!important;border:1px solid rgba(255,255,255,.08)!important;background:rgba(255,255,255,.03)!important;padding:16px!important}
 .ad-box-title{font-size:14px;font-weight:800;color:#fff;margin-bottom:10px}
 .ad-table-wrap{border-radius:16px;border:1px solid rgba(255,255,255,.08);overflow:hidden;background:rgba(255,255,255,.02)}
 .ad-table{width:100%;border-collapse:collapse}
 .ad-table th{background:rgba(0,0,0,.2);font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#71717a;padding:11px 12px;border-bottom:1px solid rgba(255,255,255,.06)}
 .ad-table td{padding:12px;border-top:1px solid rgba(255,255,255,.04);font-size:13px}
 .ad-table tr:hover td{background:rgba(255,255,255,.02)}
 .ad-btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:34px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#c8c8ce;font-weight:700;font-size:12.5px;cursor:pointer;text-decoration:none}
 .ad-btn:hover{border-color:rgba(255,255,255,.2);color:#fff;text-decoration:none}
 .ad-btn-sm{height:30px;padding:0 10px;font-size:12px}
 .ad-btn-primary,.nm-btn-purple{background:linear-gradient(180deg,#8b5cf6,#7c3aed)!important;border-color:transparent!important;color:#fff!important;box-shadow:0 8px 20px -8px rgba(124,58,237,.55)}
 .ad-label{display:block;font-size:11.5px;font-weight:700;color:rgba(255,255,255,.5);margin-bottom:5px}
 .tk-input,.tk-select,input.tk-input,select.tk-select,textarea.tk-input{height:38px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px}
 textarea.tk-input{height:auto;min-height:90px;padding:10px 12px}
 .tk-input:focus,.tk-select:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18)}
 .ad-empty,.nm-empty-box{padding:36px;text-align:center;color:rgba(255,255,255,.4);font-size:13px}
 .nm-app-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:16px;padding:18px 20px;border-radius:22px;border:1px solid rgba(124,58,237,.25);background:radial-gradient(900px 260px at 90% 0%,rgba(124,58,237,.16),transparent 55%),linear-gradient(160deg,#12131a,#0c0d12)}
 .nm-app-title{font-size:1.35rem;font-weight:800;color:#fff}
 .nm-app-sub{margin-top:4px;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-card-panel{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;margin-bottom:12px}
 .nm-chip{display:inline-flex;align-items:center;gap:6px;height:32px;padding:0 12px;border-radius:999px;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.75);font-size:12.5px;font-weight:700;text-decoration:none}
 .nm-chip.active,.nm-chip:hover{border-color:rgba(124,58,237,.4);background:rgba(124,58,237,.14);color:#fff;text-decoration:none}
 .nm-chip-row{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
 </style>
 <?php elseif ($section === 'notifications'): ?>
 <div class="ad-header">
 <h1 class="ad-title">Системные уведомления</h1>
 <div class="ad-sub"><?= count($notifications) ?> последних уведомлений</div>
 </div>

 <div class="ad-box" style="margin-bottom:20px;">
 <div class="ad-box-title">Создать уведомление</div>
 <form method="post" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="notif_action" value="create" />

 <div class="ad-user-grid">
 <div>
 <label class="ad-label">Тип</label>
 <select name="notif_type" class="tk-select">
 <option value="info">Информация</option>
 <option value="success">Успех</option>
 <option value="warning">Предупреждение</option>
 <option value="danger">Важно</option>
 <option value="system">Системное</option>
 </select>
 </div>
 <div>
 <label class="ad-label">Получатели</label>
 <select name="notif_target" class="tk-select" id="notifTarget" onchange="notifTargetChange()">
 <option value="all">Все пользователи</option>
 <option value="role">По роли</option>
 <option value="user">Конкретный пользователь</option>
 </select>
 </div>
 </div>

 <div id="notifRoleWrap" style="display:none;margin-top:10px;">
 <label class="ad-label">Роль</label>
 <select name="notif_role" class="tk-select">
 <?php foreach (nm_roles() as $code => $info): ?>
 <option value="<?= e($code) ?>"><?= e($info['label']) ?></option>
 <?php endforeach; ?>
 </select>
 </div>

 <div id="notifUserWrap" style="display:none;margin-top:10px;">
 <label class="ad-label">Пользователь (ник или ID)</label>
 <input type="text" name="notif_user" class="tk-input" placeholder="username или 123" />
 </div>

 <div style="margin-top:10px;">
 <label class="ad-label">Заголовок</label>
 <input type="text" name="notif_title" class="tk-input" placeholder="Заголовок уведомления" required maxlength="200" />
 </div>

 <div style="margin-top:10px;">
 <label class="ad-label">Текст</label>
 <textarea name="notif_body" class="tk-input" rows="4" placeholder="Текст уведомления..." required maxlength="2000"></textarea>
 </div>

 <div style="margin-top:10px;">
 <label class="ad-label">Ссылка (опционально)</label>
 <input type="text" name="notif_link" class="tk-input" placeholder="/support или /users/123" />
 </div>

 <button class="ad-btn ad-btn-primary" type="submit" style="margin-top:12px;">Отправить</button>
 </form>
 </div>

 <div class="ad-section-title">Последние уведомления</div>
 <?php if (empty($notifications)): ?>
 <div class="ad-empty">Уведомлений пока нет.</div>
 <?php else: ?>
 <?php foreach ($notifications as $n): $tm = nm_notif_type_meta((string)$n['type']); ?>
 <div class="ad-notif-item">
 <div class="ad-notif-icon <?= e((string)$n['type']) ?>"><?= e($tm['icon']) ?></div>
 <div class="ad-notif-body">
 <div class="ad-notif-title"><?= e((string)$n['title']) ?></div>
 <div class="ad-notif-text"><?= nl2br(e((string)$n['body'])) ?></div>
 <div class="ad-notif-meta">
 <span><?= e($tm['label']) ?></span>
 <span>Получатель: <a href="/users/<?= e((string)($n['public_id'] ?? '')) ?>/" class="ad-user-link"><?= e((string)($n['username'] ?? 'удалён')) ?></a></span>
 <span><?= e(date('d.m.Y H:i', strtotime((string)$n['created_at']))) ?></span>
 <span><?= !empty($n['is_read']) ? 'Прочитано' : 'Не прочитано' ?></span>
 </div>
 </div>
 <form method="post" style="align-self:flex-start;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="notif_delete_id" value="<?= (int)$n['id'] ?>" />
 <button class="ad-btn ad-btn-sm" onclick="return confirm('Удалить уведомление?');" style="color:#ff8080;">×</button>
 </form>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>

 <script>
 function notifTargetChange() {
 const v = document.getElementById('notifTarget').value;
 document.getElementById('notifRoleWrap').style.display = v === 'role' ? 'block' : 'none';
 document.getElementById('notifUserWrap').style.display = v === 'user' ? 'block' : 'none';
 }
 </script>

 <?php ?>
 
 <?php elseif ($section === 'info'): ?>
 <?php
 $__kbLvl = function_exists('nm_admin_level') ? (int)nm_admin_level($viewerBadge) : 0;
 if (!empty($viewerIsSystem) || !empty($GLOBALS['nm_admin_full_access'])) {
 $__kbLvl = max($__kbLvl, 10);
 }
 $__csrf = function_exists('csrf_token') ? csrf_token() : '';
 if (function_exists('nm_kb_render_section_page')) {
 nm_kb_render_section_page($pdo, $__kbLvl, $__csrf, $nm_kb_flash ?? null);
 } else {
 echo '<div class="ad-empty">Модуль информации не подключён.</div>';
 }
 ?>

 <?php elseif ($section === 'administration'): ?>
 <?php
 if (function_exists('nm_online_ensure_tables')) { nm_online_ensure_tables($pdo); }
 $rosterUsers = function_exists('nm_staff_users_for_roster') ? nm_staff_users_for_roster($pdo) : [];
 $staffList = [];
 foreach ($rosterUsers as $ru) {
 $b = function_exists('nm_role_canonical')
 ? nm_role_canonical(mb_strtolower((string)($ru['badge'] ?? $ru['role'] ?? 'user'), 'UTF-8'))
 : mb_strtolower((string)($ru['badge'] ?? 'user'), 'UTF-8');
 if ($b === 'user' || $b === '') continue;
 $lvl = function_exists('nm_admin_level') ? (int)nm_admin_level($b) : 0;
 if ($lvl < 1) continue;
 $label = function_exists('nm_role_label') ? nm_role_label($b) : $b;
 [$c1, $c2] = function_exists('nm_role_gradient') ? nm_role_gradient($b) : ['#64748b', '#334155'];
 $duty = function_exists('nm_staff_days_on_duty')
 ? nm_staff_days_on_duty($pdo, (int)$ru['id'], (string)($ru['created_at'] ?? null))
 : ['since' => null, 'days' => 0];
 $daysOn = (int)($duty['days'] ?? 0);
 $state = function_exists('nm_discipline_state')
 ? nm_discipline_state($pdo, (int)$ru['id'])
 : ['warn_streak' => 0, 'reprimand_count' => 0];
 $w = max(0, min(2, (int)($state['warn_streak'] ?? 0)));
 $r = max(0, min(3, (int)($state['reprimand_count'] ?? 0)));
 $j = 0;
 $av = trim((string)($ru['avatar'] ?? ''));
 if ($av !== '') {
 if (preg_match('#^https?://#i', $av)) {
 // absolute URL - as is
 } elseif (str_starts_with($av, '/uploads/')) {
 // already site path
 } elseif (str_starts_with($av, '/')) {
 // other absolute path on site
 } else {
 // filename or relative → uploads/avatars
 $av = '/uploads/avatars/' . rawurlencode(basename(str_replace('\\', '/', $av)));
 }
 }
 $vk = '';
 try {
 if (!empty($ru['vk'])) $vk = (string)$ru['vk'];
 elseif (!empty($ru['vk_url'])) $vk = (string)$ru['vk_url'];
 elseif (!empty($ru['social_vk'])) $vk = (string)$ru['social_vk'];
 } catch (Throwable $e) {}
 $unCheck = mb_strtolower((string)($ru['username'] ?? ''), 'UTF-8');
 if (function_exists('nm_is_hidden_staff_account') && nm_is_hidden_staff_account(
 (string)($ru['username'] ?? ''),
 (string)($ru['badge'] ?? $ru['role'] ?? ''),
 (int)($ru['id'] ?? 0),
 (string)($ru['public_id'] ?? '')
 )) {
 continue;
 }
 if ($unCheck === 'im.tapok' || $unCheck === 'im_tapok' || str_contains($unCheck, 'tapok')) {
 $vk = 'https://vk.ru/error_zxc';
 }
 $staffList[] = [
 'id' => (int)$ru['id'],
 'username' => (string)($ru['username'] ?? ''),
 'public_id' => (string)($ru['public_id'] ?? ''),
 'badge' => $b,
 'label' => $label,
 'lvl' => $lvl,
 'c1' => $c1,
 'c2' => $c2,
 'days' => $daysOn,
 'warns' => $w,
 'reps' => $r,
 'jabs' => $j,
 'avatar' => $av,
 'vk' => $vk,
 'created_at' => (string)($ru['created_at'] ?? ''),
 'lead' => $lvl >= 5,
 ];
 }
 usort($staffList, static function ($a, $b) {
 if ($a['lvl'] !== $b['lvl']) return $b['lvl'] <=> $a['lvl'];
 return strcasecmp($a['username'], $b['username']);
 });
 $totalStaff = count($staffList);
 $byLvl = [];
 foreach ($staffList as $s) {
 $byLvl[$s['lvl']][] = $s;
 }
 krsort($byLvl, SORT_NUMERIC);
 $lvlCounts = [];
 for ($i = 1; $i <= 11; $i++) $lvlCounts[$i] = isset($byLvl[$i]) ? count($byLvl[$i]) : 0;
 $withPunish = 0;
 foreach ($staffList as $s) {
 if ($s['warns'] > 0 || $s['reps'] > 0 || $s['jabs'] > 0) $withPunish++;
 }
 $leadCnt = 0;
 foreach ($staffList as $s) { if ($s['lead']) $leadCnt++; }
 $roleColors = [
 11 => '#ff2d55', 10 => '#a855f7', 9 => '#8b5cf6', 8 => '#facc15', 7 => '#ff2643',
 6 => '#fb72a4', 5 => '#d205ed', 4 => '#22c55e', 3 => '#f97316',
 2 => '#06b6d4', 1 => '#06b6d4',
 ];
 $nmPrefix = static function (string $name): string {
 $name = trim($name);
 if ($name === '') return ' - ';
 if (str_contains($name, '_')) {
 $p = explode('_', $name, 2);
 $a = mb_substr($p[0], 0, 1, 'UTF-8');
 $b = $p[1] ?? '';
 return mb_strtoupper($a, 'UTF-8') . '.' . $b;
 }
 return mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') . '.';
 };
 ?>
 <style>
 :root {
 --role-11:#ff2d55;--role-10:#a855f7;--role-9:#8b5cf6;--role-8:#facc15;--role-7:#ff2643;
 --role-6:#fb72a4;--role-5:#d205ed;--role-4:#22c55e;--role-3:#f97316;
 --role-2:#06b6d4;--role-1:#06b6d4;
 --surface-3:#1c1d23;--border:rgba(255,255,255,.06);--border-strong:rgba(255,255,255,.11);
 --text-muted:#a1a1aa;--text-faint:#71717a;--accent:#7c3aed;--accent-soft:color-mix(in srgb,var(--accent) 18%,transparent);
 }
 ::selection{background:var(--accent-soft)}
 ::-moz-selection{background:var(--accent-soft)}
 ._page_z7ah0_5{display:flex;flex-direction:column;gap:16px}
 ._head_z7ah0_15{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
 ._titleBlock_z7ah0_16{display:flex;align-items:flex-start;gap:12px}
 ._titleIcon_z7ah0_17{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:color-mix(in srgb,var(--accent) 18%,transparent);color:#c4b5fd;border:1px solid color-mix(in srgb,var(--accent) 28%,transparent);flex-shrink:0}
 ._title_z7ah0_16{margin:0;font-size:1.35rem;font-weight:800;letter-spacing:-.02em;color:#fff}
 ._summary_z7ah0_22{margin:4px 0 0;display:flex;flex-wrap:wrap;gap:10px 14px;font-size:13px;color:var(--text-muted)}
 ._summary_z7ah0_22 b{color:#fff;font-weight:800}
 ._sumOk_z7ah0_24{color:#86efac}
 ._headActions_z7ah0_30{display:flex;gap:8px;align-items:center}
 ._btn_wupwn_1{display:inline-flex;align-items:center;justify-content:center;gap:8px;border:1px solid var(--border-strong);border-radius:10px;background:#16171c;color:#f5f5f5;font-weight:600;cursor:pointer;text-decoration:none;white-space:nowrap}
 ._md_wupwn_22{height:38px;padding:0 14px;font-size:13px}
 ._levels_z7ah0_33{display:flex;flex-direction:column;gap:10px}
 ._levelChips_z7ah0_37{display:flex;flex-wrap:wrap;gap:8px}
 ._chip_z7ah0_39{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 12px;border-radius:999px;border:1px solid var(--border-strong);background:#ffffff08;color:var(--text-muted);font-size:12.5px;font-weight:700;cursor:pointer}
 ._chip_z7ah0_39 em{font-style:normal;opacity:.7;margin-left:2px}
 ._chipOn_z7ah0_49{background:color-mix(in srgb,var(--accent) 18%,transparent);border-color:color-mix(in srgb,var(--accent) 40%,transparent);color:#fff}
 ._chipLvl_z7ah0_48{border-color:color-mix(in srgb,var(--lvl,#fff) 35%,transparent)}
 ._chipLvl_z7ah0_48 i{width:8px;height:8px;border-radius:50%;background:var(--lvl,#fff);display:inline-block}
 ._toolbar_z7ah0_57{display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between}
 ._search_z7ah0_58{flex:1;min-width:220px;max-width:360px}
 ._wrap_1xj5g_22{position:relative;display:flex;align-items:center;width:100%}
 ._icon_1xj5g_23{position:absolute;left:12px;color:var(--text-faint);font-size:13px;pointer-events:none}
 ._control_1xj5g_1{width:100%;height:38px;padding:0 12px;border-radius:10px;border:1px solid var(--border-strong);background:#ffffff08;color:#f5f5f5;font-size:13px}
 ._withIcon_1xj5g_24{padding-left:34px}
 ._select_1xj5g_18{-webkit-appearance:none;appearance:none;padding-right:32px;cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23a1a1aa' stroke-width='2.5'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
 ._toolRight_z7ah0_71{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
 ._viewToggle_z7ah0_72{display:inline-flex;border:1px solid var(--border-strong);border-radius:10px;overflow:hidden}
 ._viewToggle_z7ah0_72 button{width:38px;height:38px;border:0;background:transparent;color:var(--text-muted);cursor:pointer}
 ._viewOn_z7ah0_75{background:#ffffff12;color:#fff}
 ._seg_z7ah0_59{display:flex;flex-wrap:wrap;gap:6px}
 ._segBtn_z7ah0_61{display:inline-flex;align-items:center;gap:6px;height:32px;padding:0 12px;border-radius:999px;border:1px solid transparent;background:#ffffff08;color:var(--text-muted);font-size:12.5px;font-weight:700;cursor:pointer}
 ._segBtn_z7ah0_61 em{font-style:normal;opacity:.65}
 ._segOn_z7ah0_69{background:color-mix(in srgb,var(--accent) 16%,transparent);border-color:color-mix(in srgb,var(--accent) 35%,transparent);color:#fff}
 ._list_z7ah0_84{border:1px solid var(--border);border-radius:16px;background:#111216;overflow:hidden}
 ._listHead_z7ah0_85{display:grid;grid-template-columns:minmax(200px,1.4fr) 90px minmax(140px,1.1fr) 150px 140px 72px;gap:10px;padding:10px 16px;font-size:11px;text-transform:uppercase;letter-spacing:.06em;color:var(--text-faint);border-bottom:1px solid var(--border)}
 ._groupHead_z7ah0_90{display:flex;align-items:center;gap:10px;padding:12px 16px;background:linear-gradient(90deg,color-mix(in srgb,var(--lvl,#fff) 12%,transparent),transparent 60%);border-top:1px solid var(--border);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:2}
 ._groupSticky_z7ah0_91{backdrop-filter:blur(8px)}
 ._groupDot_z7ah0_92{width:9px;height:9px;border-radius:50%;background:var(--lvl,#22c55e);box-shadow:0 0 0 4px color-mix(in srgb,var(--lvl,#22c55e) 20%,transparent)}
 ._groupHead_z7ah0_90 strong{font-size:13px;color:#fff}
 ._groupHead_z7ah0_90 em{font-style:normal;font-size:12px;color:var(--text-faint)}
 ._groupLine_z7ah0_95{flex:1;height:1px;background:linear-gradient(90deg,color-mix(in srgb,var(--lvl,#fff) 35%,transparent),transparent)}
 ._row_z7ah0_97{display:grid;grid-template-columns:minmax(200px,1.4fr) 90px minmax(140px,1.1fr) 150px 140px 72px;gap:10px;align-items:center;padding:12px 16px;border-top:1px solid rgba(255,255,255,.04);cursor:pointer;transition:background .15s;text-decoration:none;color:inherit}
 ._row_z7ah0_97:hover{background:rgba(255,255,255,.03)}
 ._who_z7ah0_112{display:flex;align-items:center;gap:12px;min-width:0}
 ._ava_z7ah0_116{width:40px;height:40px;border-radius:50%;flex-shrink:0;overflow:hidden;border:2px solid color-mix(in srgb,var(--lvl,#fff) 45%,transparent);background:var(--surface-3);display:grid;place-items:center}
 ._ava_z7ah0_116 img{width:40px;height:40px;border-radius:50%;object-fit:cover;display:block}
 ._ava_z7ah0_116._avaLetter_z7ah0{background:linear-gradient(135deg,#3b82f6,#1d4ed8)!important;color:#fff}
 ._whoText_z7ah0_119{min-width:0;display:flex;flex-direction:column;gap:2px}
 ._nick_z7ah0_121{font-weight:700;color:#fff}
 ._lead_z7ah0_122{margin-left:6px;color:color-mix(in srgb,var(--lvl,#fff) 90%,#fff);font-size:11px}
 ._prefix_z7ah0_125{display:inline-flex;align-items:center;gap:4px;color:var(--text-faint);font-size:11.5px}
 ._lvlBadge_z7ah0_139{display:inline-flex;align-items:center;justify-content:center;height:26px;padding:0 10px;border-radius:999px;font-size:11px;font-weight:800;color:#fff;background:color-mix(in srgb,var(--lvl,#64748b) 28%,transparent);border:1px solid color-mix(in srgb,var(--lvl,#64748b) 45%,transparent);width:fit-content}
 ._role_z7ah0_112{font-size:13px;font-weight:600;color:rgba(255,255,255,.82);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 ._punish_z7ah0_146{display:inline-flex;align-items:center;gap:8px;flex-wrap:nowrap}
 ._pips_z7ah0_147{display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:800;color:rgba(255,255,255,.55)}
 ._pips_z7ah0_147 b{min-width:11px;font-size:11px}
 ._pips_red_z7ah0_153{color:#fca5a5}
 ._pips_amber_z7ah0_154{color:#fcd34d}
 ._pipRow_z7ah0_149{display:inline-flex;gap:3px;align-items:center}
 ._pipRow_z7ah0_149 i{
 display:inline-block;width:9px;height:9px;border-radius:3px;
 background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.14);
 box-sizing:border-box;font-style:normal
 }
 ._pipRow_z7ah0_149 i._pipOn_z7ah0_151{background:currentColor;border-color:transparent;box-shadow:0 0 0 2px color-mix(in srgb,currentColor 22%,transparent)}
 ._pips_red_z7ah0_153 ._pipOn_z7ah0_151{background:#ef4444;color:#ef4444}
 ._pips_amber_z7ah0_154 ._pipOn_z7ah0_151{background:#f59e0b;color:#f59e0b}
 ._stage_z7ah0_158{display:flex;flex-direction:column;gap:6px;min-width:0}
 ._stageTop_z7ah0_159{display:flex;flex-direction:column;gap:1px}
 ._stageTop_z7ah0_159 strong{font-size:12.5px;color:#fff;font-weight:800}
 ._stageTop_z7ah0_159 small{font-size:11px;color:var(--text-faint)}
 ._track_z7ah0_162{height:4px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}
 ._track_z7ah0_162>span{display:block;height:100%;width:100%;transform-origin:left center;background:linear-gradient(90deg,color-mix(in srgb,var(--lvl,#7c3aed) 80%,#fff),var(--lvl,#7c3aed));border-radius:99px}
 ._actions_z7ah0_171{display:inline-flex;gap:6px;justify-content:flex-end}
 ._act_z7ah0_171{width:32px;height:32px;border-radius:9px;display:grid;place-items:center;border:1px solid var(--border-strong);background:#ffffff08;color:var(--text-muted);text-decoration:none}
 ._act_z7ah0_171:hover{color:#fff;border-color:rgba(255,255,255,.22);text-decoration:none}
 ._act_z7ah0_171 svg{display:block}
 ._titleIcon_z7ah0_17 svg,._titleIcon_x2xrm_20 svg,._topIcon_x2xrm_66 svg,._kpiIcon_x2xrm_95 svg{display:block}
 ._weekBtn_x2xrm_33 svg{display:block}
 ._search_x2xrm_103 svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);opacity:.55;pointer-events:none}
 ._search_z7ah0_58 svg._icon_1xj5g_23,._wrap_1xj5g_22 svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);opacity:.55;pointer-events:none}

 @media(max-width:980px){
 ._listHead_z7ah0_85{display:none}
 ._row_z7ah0_97{grid-template-columns:1fr 1fr;gap:8px}
 ._who_z7ah0_112{grid-column:1/-1}
 }
 .nm-adm-empty{padding:20px;text-align:center;color:var(--text-faint)}
 </style>

 <div class="_page_z7ah0_5" id="nmAdmPage">
 <header class="_head_z7ah0_15">
 <div class="_titleBlock_z7ah0_16">
 <span class="_titleIcon_z7ah0_17"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
 <div>
 <h2 class="_title_z7ah0_16">Администрация платформы</h2>
 <p class="_summary_z7ah0_22">
 <span><b><?= (int)$totalStaff ?></b> администраторов</span>
 <span class="_sumOk_z7ah0_24"><i aria-hidden="true"></i><?= (int)$totalStaff ?> на посту</span>
 </p>
 </div>
 </div>
 <div class="_headActions_z7ah0_30">
 <button type="button" class="_btn_wupwn_1 _md_wupwn_22" title="Скачать текущий список в CSV" onclick="nmAdmExportCsv()">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg><span>Экспорт</span>
 </button>
 </div>
 </header>

 <div class="_levels_z7ah0_33">
 <div class="_levelChips_z7ah0_37" role="tablist" aria-label="Уровень" id="nmAdmLvlChips">
 <button type="button" role="tab" aria-selected="true" class="_chip_z7ah0_39 _chipOn_z7ah0_49" data-lvl="">Все уровни <em><?= (int)$totalStaff ?></em></button>
 <?php for ($lv = 11; $lv >= 1; $lv--):
 if ($lvlCounts[$lv] < 1) continue;
 $col = $roleColors[$lv] ?? '#64748b';
 ?>
 <button type="button" role="tab" aria-selected="false" class="_chip_z7ah0_39 _chipLvl_z7ah0_48" style="--lvl: <?= e($col) ?>;" data-lvl="<?= (int)$lv ?>">
 <i aria-hidden="true"></i><?= (int)$lv ?> LVL <em><?= (int)$lvlCounts[$lv] ?></em>
 </button>
 <?php endfor; ?>
 </div>
 </div>

 <div class="_toolbar_z7ah0_57">
 <div class="_search_z7ah0_58">
 <div class="_wrap_1xj5g_22">
 <svg width="14" class="_icon_1xj5g_23" style="position:absolute;left:12px;pointer-events:none" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
 <input class="_control_1xj5g_1 _withIcon_1xj5g_24" type="search" id="nmAdmSearch" placeholder="Ник, ID или должность…" aria-label="Ник, ID или должность…" value="" />
 </div>
 </div>
 <div class="_toolRight_z7ah0_71">
 <select class="_control_1xj5g_1 _select_1xj5g_18" id="nmAdmRole" style="width:180px">
 <option value="">Все должности</option>
 <?php
 $roleOpts = [];
 foreach ($staffList as $s) $roleOpts[$s['label']] = true;
 ksort($roleOpts, SORT_STRING);
 foreach (array_keys($roleOpts) as $ro):
 ?>
 <option value="<?= e($ro) ?>"><?= e($ro) ?></option>
 <?php endforeach; ?>
 </select>
 <select class="_control_1xj5g_1 _select_1xj5g_18" id="nmAdmSort" style="width:150px">
 <option value="level_desc">Уровень ↓</option>
 <option value="level_asc">Уровень ↑</option>
 <option value="days_desc">Стаж ↓</option>
 <option value="days_asc">Стаж ↑</option>
 <option value="punish">Наказания ↓</option>
 <option value="name">Ник А-Я</option>
 </select>
 </div>
 </div>

 <div class="_seg_z7ah0_59" role="tablist" aria-label="Быстрый фильтр" id="nmAdmSeg">
 <button type="button" role="tab" aria-selected="true" class="_segBtn_z7ah0_61 _segOn_z7ah0_69" data-seg="all">Все<em><?= (int)$totalStaff ?></em></button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_z7ah0_61" data-seg="active">Активны<em><?= (int)$totalStaff ?></em></button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_z7ah0_61" data-seg="lead">Руководство<em><?= (int)$leadCnt ?></em></button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_z7ah0_61" data-seg="punish">С наказаниями<em><?= (int)$withPunish ?></em></button>
 </div>

 <div class="_list_z7ah0_84" id="nmAdmList">
 <div class="_listHead_z7ah0_85" aria-hidden="true">
 <span>Администратор</span><span>Уровень</span><span>Должность</span><span>Наказания</span><span>Стаж</span><span></span>
 </div>
 <?php if (!$staffList): ?>
 <div class="nm-adm-empty">Нет сотрудников в составе</div>
 <?php else:
 $rowI = 0;
 foreach ($byLvl as $lvl => $holders):
 $col = $roleColors[(int)$lvl] ?? '#64748b';
 ?>
 <section data-lvl-group="<?= (int)$lvl ?>">
 <div class="_groupHead_z7ah0_90 _groupSticky_z7ah0_91" style="--lvl: <?= e($col) ?>;">
 <span class="_groupDot_z7ah0_92"></span>
 <strong><?= (int)$lvl ?> уровень</strong>
 <em><?= count($holders) ?></em>
 <span class="_groupLine_z7ah0_95"></span>
 </div>
 <?php foreach ($holders as $u):
 $rowI++;
 $scale = max(0.02, min(1.0, $u['days'] / 2596));
 $pfx = $nmPrefix($u['username']);
 $punScore = $u['reps'] * 3 + $u['warns'] * 2 + $u['jabs'];
 ?>
 <div class="_row_z7ah0_97"
 role="link" tabindex="0"
 style="--i: <?= (int)$rowI ?>; --lvl: <?= e($col) ?>;"
 data-nick="<?= e(mb_strtolower($u['username'], 'UTF-8')) ?>"
 data-pid="<?= e($u['public_id']) ?>"
 data-role="<?= e(mb_strtolower($u['label'], 'UTF-8')) ?>"
 data-lvl="<?= (int)$u['lvl'] ?>"
 data-days="<?= (int)$u['days'] ?>"
 data-punish="<?= (int)$punScore ?>"
 data-lead="<?= $u['lead'] ? '1' : '0' ?>"
 onclick="location.href='/root/admin/staff_profile?uid=<?= (int)$u['id'] ?>'"
 onkeydown="if(event.key==='Enter')location.href='/root/admin/staff_profile?uid=<?= (int)$u['id'] ?>'">
 <span class="_who_z7ah0_112">
 <span class="_ava_z7ah0_116<?= $u['avatar'] === '' ? ' _avaLetter_z7ah0' : '' ?>" style="--lvl: <?= e($col) ?>;<?= $u['avatar'] === '' ? 'background:linear-gradient(135deg,#3b82f6,#1d4ed8);' : '' ?>">
 <?php if ($u['avatar'] !== ''): ?>
 <img src="<?= e($u['avatar']) ?>" alt="" width="40" height="40" loading="lazy" onerror="this.style.display='none';this.parentElement.classList.add('_avaLetter_z7ah0');this.parentElement.style.background='linear-gradient(135deg,#3b82f6,#1d4ed8)';this.parentElement.insertAdjacentHTML('beforeend','<span style=\'font-weight:800;color:#fff;font-size:15px\'>'+(this.parentElement.getAttribute('data-letter')||'?')+'</span>');" data-letter="<?= e(mb_strtoupper(mb_substr($u['username'], 0, 1, 'UTF-8'), 'UTF-8')) ?>" />
 <?php else: ?>
 <span style="font-weight:800;color:#fff;font-size:15px;line-height:1"><?= e(mb_strtoupper(mb_substr($u['username'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
 <?php endif; ?>
 </span>
 <span class="_whoText_z7ah0_119">
 <strong>
 <span class="_nick_z7ah0_121"><?= e($u['username']) ?></span>
 <?php if ($u['lead']): ?><span class="_lead_z7ah0_122" title="Руководство"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg></span><?php endif; ?>
 </strong>
 <small>
 <span class="_prefix_z7ah0_125" title="Префикс">
 <span aria-hidden="true" style="opacity:.7">#</span>
 <span><?= e($pfx) ?></span>
 </span>
 </small>
 </span>
 </span>
 <span class="_lvlBadge_z7ah0_139"><?= (int)$u['lvl'] ?> LVL</span>
 <span class="_role_z7ah0_112" title="<?= e($u['label']) ?>"><?= e($u['label']) ?></span>
 <span class="_punish_z7ah0_146">
 <span class="_pips_z7ah0_147<?= $u['reps'] > 0 ? ' _pips_red_z7ah0_153' : '' ?>" title="Выговоры: <?= (int)$u['reps'] ?>/3">
 <b>В</b>
 <span class="_pipRow_z7ah0_149" aria-hidden="true">
 <?php for ($i = 0; $i < 3; $i++): ?>
 <i<?= $i < $u['reps'] ? ' class="_pipOn_z7ah0_151"' : '' ?>></i>
 <?php endfor; ?>
 </span>
 </span>
 <span class="_pips_z7ah0_147<?= $u['warns'] > 0 ? ' _pips_amber_z7ah0_154' : '' ?>" title="Предупреждения: <?= (int)$u['warns'] ?>/2">
 <b>П</b>
 <span class="_pipRow_z7ah0_149" aria-hidden="true">
 <?php for ($i = 0; $i < 2; $i++): ?>
 <i<?= $i < $u['warns'] ? ' class="_pipOn_z7ah0_151"' : '' ?>></i>
 <?php endfor; ?>
 </span>
 </span>
 <span class="_pips_z7ah0_147" title="Жалобы: <?= (int)$u['jabs'] ?>/3">
 <b>Ж</b>
 <span class="_pipRow_z7ah0_149" aria-hidden="true">
 <?php for ($i = 0; $i < 3; $i++): ?>
 <i<?= $i < $u['jabs'] ? ' class="_pipOn_z7ah0_151"' : '' ?>></i>
 <?php endfor; ?>
 </span>
 </span>
 </span>
 <span class="_stage_z7ah0_158">
 <span class="_stageTop_z7ah0_159">
 <strong><?= (int)$u['days'] ?> дней</strong>
 <small title="<?= $u['created_at'] !== '' ? e(date('d.m.Y', strtotime($u['created_at']))) : '' ?>">на LVL <?= (int)$u['days'] ?> д</small>
 </span>
 <span class="_track_z7ah0_162" title="<?= $u['created_at'] !== '' ? ('Назначен ' . e(date('d.m.Y', strtotime($u['created_at'])))) : '' ?>">
 <span style="transform: scaleX(<?= e(number_format($scale, 6, '.', '')) ?>);"></span>
 </span>
 </span>
 <span class="_actions_z7ah0_171" onclick="event.stopPropagation()">
 <?php
 $vkUrl = (string)($u['vk'] ?? '');
 $unLow = mb_strtolower($u['username'], 'UTF-8');
 if ($unLow === 'im.tapok' || $unLow === 'im_tapok' || str_contains($unLow, 'tapok')) {
 $vkUrl = 'https://vk.ru/error_zxc';
 }
 if ($vkUrl !== '' && !preg_match('#^https?://#i', $vkUrl)) {
 $vkUrl = 'https://vk.com/' . ltrim($vkUrl, '/');
 }
 ?>
 <?php if ($vkUrl !== ''): ?>
 <a href="<?= e($vkUrl) ?>" target="_blank" rel="noopener noreferrer" class="_act_z7ah0_171" title="Открыть VK" aria-label="VK <?= e($u['username']) ?>">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M15.07 2H8.93C3.33 2 2 3.33 2 8.93v6.14C2 20.67 3.33 22 8.93 22h6.14c5.6 0 6.93-1.33 6.93-6.93V8.93C22 3.33 20.67 2 15.07 2zm3.18 14.82h-1.46c-.55 0-.72-.44-1.71-1.42-.86-.84-1.24-.95-1.45-.95-.3 0-.38.09-.38.5v1.3c0 .37-.12.59-1.1.59-1.62 0-3.42-.98-4.69-2.81C6.1 12.1 5.5 10.1 5.5 9.73c0-.21.09-.4.5-.4h1.46c.37 0 .51.17.65.56.71 2.05 1.9 3.85 2.39 3.85.18 0 .27-.09.27-.55V11.3c-.06-.98-.58-1.06-.58-1.41 0-.17.14-.34.37-.34h2.3c.31 0 .42.17.42.54v2.92c0 .31.14.42.23.42.18 0 .33-.11.66-.44 1.02-1.14 1.75-2.9 1.75-2.9.1-.21.26-.4.64-.4h1.46c.44 0 .53.23.44.54-.18.84-1.94 3.32-1.94 3.32-.15.25-.21.36 0 .64.15.21.66.64 1 .99.62.66 1.1 1.21 1.23 1.59.13.37-.07.56-.44.56z"/></svg>
 </a>
 <?php else: ?>
 <span class="_act_z7ah0_171" title="VK не указан" style="opacity:.35;cursor:default" aria-hidden="true">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M15.07 2H8.93C3.33 2 2 3.33 2 8.93v6.14C2 20.67 3.33 22 8.93 22h6.14c5.6 0 6.93-1.33 6.93-6.93V8.93C22 3.33 20.67 2 15.07 2zm3.18 14.82h-1.46c-.55 0-.72-.44-1.71-1.42-.86-.84-1.24-.95-1.45-.95-.3 0-.38.09-.38.5v1.3c0 .37-.12.59-1.1.59-1.62 0-3.42-.98-4.69-2.81C6.1 12.1 5.5 10.1 5.5 9.73c0-.21.09-.4.5-.4h1.46c.37 0 .51.17.65.56.71 2.05 1.9 3.85 2.39 3.85.18 0 .27-.09.27-.55V11.3c-.06-.98-.58-1.06-.58-1.41 0-.17.14-.34.37-.34h2.3c.31 0 .42.17.42.54v2.92c0 .31.14.42.23.42.18 0 .33-.11.66-.44 1.02-1.14 1.75-2.9 1.75-2.9.1-.21.26-.4.64-.4h1.46c.44 0 .53.23.44.54-.18.84-1.94 3.32-1.94 3.32-.15.25-.21.36 0 .64.15.21.66.64 1 .99.62.66 1.1 1.21 1.23 1.59.13.37-.07.56-.44.56z"/></svg>
 </span>
 <?php endif; ?>
 <a class="_act_z7ah0_171" title="Профиль" aria-label="Профиль <?= e($u['username']) ?>" href="/root/admin/staff_profile?uid=<?= (int)$u['id'] ?>">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
 </a>
 </span>
 </div>
 <?php endforeach; ?>
 </section>
 <?php endforeach; endif; ?>
 </div>
 </div>
 <script>
 (function(){
 var page=document.getElementById('nmAdmPage'); if(!page) return;
 var q='', lvl='', role='', seg='all', sort='level_desc';
 var chips=document.getElementById('nmAdmLvlChips');
 var segEl=document.getElementById('nmAdmSeg');
 var search=document.getElementById('nmAdmSearch');
 var roleSel=document.getElementById('nmAdmRole');
 var sortSel=document.getElementById('nmAdmSort');
 function apply(){
 var rows=[].slice.call(page.querySelectorAll('._row_z7ah0_97'));
 rows.forEach(function(r){
 var ok=true;
 if(lvl && String(r.dataset.lvl)!==String(lvl)) ok=false;
 if(role && (r.dataset.role||'')!==role.toLowerCase()) ok=false;
 if(seg==='lead' && r.dataset.lead!=='1') ok=false;
 if(seg==='punish' && Number(r.dataset.punish||0)<=0) ok=false;
 if(q){
 var hay=((r.dataset.nick||'')+' '+(r.dataset.pid||'')+' '+(r.dataset.role||'')).toLowerCase();
 if(hay.indexOf(q)===-1) ok=false;
 }
 r.style.display=ok?'':'none';
 });
 page.querySelectorAll('section[data-lvl-group]').forEach(function(sec){
 var any=[].some.call(sec.querySelectorAll('._row_z7ah0_97'), function(r){return r.style.display!=='none';});
 sec.style.display=any?'':'none';
 });
 }
 function sortRows(){
 var list=document.getElementById('nmAdmList'); if(!list) return;
 var sections=[].slice.call(list.querySelectorAll('section[data-lvl-group]'));
 sections.forEach(function(sec){
 var rows=[].slice.call(sec.querySelectorAll('._row_z7ah0_97'));
 rows.sort(function(a,b){
 var av,bv;
 if(sort==='name'){return (a.dataset.nick||'').localeCompare(b.dataset.nick||'');}
 if(sort==='days_desc'){return Number(b.dataset.days)-Number(a.dataset.days);}
 if(sort==='days_asc'){return Number(a.dataset.days)-Number(b.dataset.days);}
 if(sort==='punish'){return Number(b.dataset.punish)-Number(a.dataset.punish);}
 if(sort==='level_asc'){return Number(a.dataset.lvl)-Number(b.dataset.lvl);}
 return Number(b.dataset.lvl)-Number(a.dataset.lvl);
 });
 rows.forEach(function(r){sec.appendChild(r);});
 });
 if(sort==='level_asc'||sort==='level_desc'){
 sections.sort(function(a,b){
 var al=Number(a.getAttribute('data-lvl-group')), bl=Number(b.getAttribute('data-lvl-group'));
 return sort==='level_asc'?(al-bl):(bl-al);
 });
 sections.forEach(function(s){list.appendChild(s);});
 }
 apply();
 }
 if(chips) chips.addEventListener('click', function(e){
 var btn=e.target.closest('button[data-lvl]'); if(!btn) return;
 chips.querySelectorAll('button').forEach(function(b){b.classList.remove('_chipOn_z7ah0_49');b.setAttribute('aria-selected','false');});
 btn.classList.add('_chipOn_z7ah0_49'); btn.setAttribute('aria-selected','true');
 lvl=btn.getAttribute('data-lvl')||''; apply();
 });
 if(segEl) segEl.addEventListener('click', function(e){
 var btn=e.target.closest('button[data-seg]'); if(!btn) return;
 segEl.querySelectorAll('button').forEach(function(b){b.classList.remove('_segOn_z7ah0_69');b.setAttribute('aria-selected','false');});
 btn.classList.add('_segOn_z7ah0_69'); btn.setAttribute('aria-selected','true');
 seg=btn.getAttribute('data-seg')||'all'; apply();
 });
 if(search) search.addEventListener('input', function(){ q=(search.value||'').toLowerCase().trim(); apply(); });
 if(roleSel) roleSel.addEventListener('change', function(){ role=roleSel.value||''; apply(); });
 if(sortSel) sortSel.addEventListener('change', function(){ sort=sortSel.value||'level_desc'; sortRows(); });
 window.nmAdmExportCsv=function(){
 var rows=[].slice.call(page.querySelectorAll('._row_z7ah0_97')).filter(function(r){return r.style.display!=='none';});
 var lines=['nick,public_id,level,role,days,warns,reps'];
 rows.forEach(function(r){
 lines.push([r.dataset.nick,r.dataset.pid,r.dataset.lvl,JSON.stringify(r.querySelector('._role_z7ah0_112')&&r.querySelector('._role_z7ah0_112').textContent||''),r.dataset.days,''].join(','));
 });
 var blob=new Blob([lines.join('\\n')],{type:'text/csv;charset=utf-8'});
 var a=document.createElement('a'); a.href=URL.createObjectURL(blob); a.download='administration.csv'; a.click();
 };
 })();
 </script>

 <?php elseif ($section === 'online'): ?>
 <?php
 if (function_exists('nm_online_ensure_tables')) { nm_online_ensure_tables($pdo); }
 $weekRef = (string)($_GET['week'] ?? date('Y-m-d'));
 [$ws, $we, $wk] = nm_online_week_bounds($weekRef);
 $weekStats = nm_online_week_stats($pdo, $ws, $we);
 foreach ($weekStats as &$__wsRow) {
 $__uid = (int)($__wsRow['user_id'] ?? 0);
 if ($__uid > 0 && function_exists('nm_staff_closed_tickets_total')) {
 $__wsRow['reports'] = nm_staff_closed_tickets_total($pdo, $__uid, $ws, $we);
 $__wsRow['tickets'] = $__wsRow['reports'];
 }
 }
 unset($__wsRow);
 $normSec = 21 * 3600;
 $filled = 0; $okNorm = 0; $sumOnline = 0; $sumRep = 0;
 foreach ($weekStats as $wsRow) {
 $filled++; $sumOnline += (int)$wsRow['online_sec']; $sumRep += (int)$wsRow['reports'];
 if ((int)$wsRow['online_sec'] >= $normSec) $okNorm++;
 }
 $avg = $filled > 0 ? intdiv($sumOnline, $filled) : 0;
 $topOnline = array_slice($weekStats, 0, 3);
 $byRep = $weekStats; usort($byRep, fn($a,$b)=>((int)$b['reports'])<=>((int)$a['reports']));
 $topRep = array_slice($byRep, 0, 3);
 $canEditOnline = false;
 $days = []; for ($i=0;$i<7;$i++) $days[] = date('Y-m-d', strtotime($ws." +{$i} day"));
 $dayNames = ['Пн','Вт','Ср','Чт','Пт','Сб','Вс'];
 $today = date('Y-m-d');
 $prevWeek = date('Y-m-d', strtotime($ws . ' -7 days'));
 $nextWeek = date('Y-m-d', strtotime($ws . ' +7 days'));
 $nextDisabled = (strtotime($ws) >= strtotime(date('Y-m-d', strtotime('monday this week'))));
 $weekLabel = date('j', strtotime($ws)) . ' ' . [
 1=>'янв',2=>'фев',3=>'мар',4=>'апр',5=>'май',6=>'июн',
 7=>'июл',8=>'авг',9=>'сен',10=>'окт',11=>'ноя',12=>'дек'
 ][(int)date('n', strtotime($ws))] . ' - ' . date('j', strtotime($we)) . ' ' . [
 1=>'янв',2=>'фев',3=>'мар',4=>'апр',5=>'май',6=>'июн',
 7=>'июл',8=>'авг',9=>'сен',10=>'окт',11=>'ноя',12=>'дек'
 ][(int)date('n', strtotime($we))] . ' ' . date('Y', strtotime($we));
 $isCurrentWeek = ($ws === date('Y-m-d', strtotime('monday this week')));
 $avgH = intdiv($avg, 3600); $avgM = intdiv($avg % 3600, 60);
 $maxOnline = 1; foreach ($topOnline as $t) $maxOnline = max($maxOnline, (int)$t['online_sec']);
 $maxRep = 1; foreach ($topRep as $t) $maxRep = max($maxRep, (int)$t['reports']);
 $medal = ['#fbbf24','#cbd5e1','#d97706'];
 ?>
 <style>
 ._page_x2xrm_5{display:flex;flex-direction:column;gap:16px}
 ._head_x2xrm_18{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap}
 ._titleBlock_x2xrm_19{display:flex;gap:12px;align-items:flex-start}
 ._titleIcon_x2xrm_20{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:rgba(124,58,237,.16);color:#c4b5fd;border:1px solid rgba(124,58,237,.28);flex-shrink:0}
 ._title_x2xrm_19{margin:0;font-size:1.35rem;font-weight:800;color:#fff;letter-spacing:-.02em}
 ._subtitle_x2xrm_25{margin:4px 0 0;font-size:13px;color:#a1a1aa;max-width:560px;line-height:1.45}
 ._headActions_x2xrm_26{display:flex;gap:8px}
 ._btn_wupwn_1{display:inline-flex;align-items:center;gap:8px;border:1px solid rgba(255,255,255,.11);border-radius:10px;background:#16171c;color:#f5f5f5;font-weight:600;cursor:pointer;text-decoration:none}
 ._md_wupwn_22{height:38px;padding:0 14px;font-size:13px}
 ._ghost_wupwn_31{background:transparent;border-color:transparent;color:#a1a1aa}
 ._ghost_wupwn_31:hover{background:rgba(255,255,255,.05);color:#fff}
 ._weekBar_x2xrm_29{display:flex;align-items:center;justify-content:center;gap:14px;padding:8px 0}
 ._weekBtn_x2xrm_33{width:36px;height:36px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:#16171c;color:#e5e5e5;cursor:pointer;display:grid;place-items:center}
 ._weekBtn_x2xrm_33:disabled{opacity:.4;cursor:not-allowed}
 ._weekInfo_x2xrm_41{display:flex;flex-direction:column;align-items:center;gap:4px}
 ._weekInfo_x2xrm_41 strong{font-size:15px;color:#fff}
 ._nowPill_x2xrm_43{display:inline-flex;align-items:center;gap:6px;font-size:11px;color:#86efac;background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.25);padding:2px 8px;border-radius:999px}
 ._nowDot_x2xrm_47{width:6px;height:6px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.18)}
 ._tops_x2xrm_55{display:grid;grid-template-columns:1fr 1fr;gap:12px}
 @media(max-width:900px){._tops_x2xrm_55{grid-template-columns:1fr}}
 ._top_x2xrm_55{border:1px solid rgba(255,255,255,.08);border-radius:16px;background:linear-gradient(160deg,rgba(255,255,255,.04),rgba(255,255,255,.015));padding:14px 16px}
 ._top_online_x2xrm_62{border-color:rgba(74,222,128,.2)}
 ._top_reports_x2xrm_63{border-color:rgba(251,191,36,.2)}
 ._topHead_x2xrm_64{display:flex;align-items:center;gap:10px;margin-bottom:12px}
 ._topIcon_x2xrm_66{width:32px;height:32px;border-radius:10px;display:grid;place-items:center;background:rgba(255,255,255,.06);color:#c8c8ce}
 ._topHead_x2xrm_64 h2{margin:0;font-size:14px;color:#fff}
 ._topMeta_x2xrm_67{margin-left:auto;font-size:11px;color:#71717a}
 ._topList_x2xrm_69{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:10px}
 ._topRow_x2xrm_70{display:flex;align-items:center;gap:10px}
 ._place_x2xrm_72{width:22px;text-align:center;font-weight:800;color:var(--m,#94a3b8);font-size:13px}
 ._topWho_x2xrm_74{flex:1;display:flex;align-items:center;gap:10px;min-width:0;text-decoration:none;color:inherit}
 ._topWho_x2xrm_74 img{width:34px;height:34px;border-radius:50%;object-fit:cover;background:#1c1d23}
 ._topText_x2xrm_77{flex:1;min-width:0;display:flex;flex-direction:column;gap:4px}
 ._topText_x2xrm_77 strong{font-size:13px;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 ._topBar_x2xrm_79{height:4px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}
 ._topBar_x2xrm_79>span{display:block;height:100%;width:100%;transform-origin:left;background:var(--m,#94a3b8);border-radius:99px}
 ._topValue_x2xrm_82{font-size:13px;font-weight:800;color:#fff;white-space:nowrap}
 ._topValue_x2xrm_82 small{font-weight:600;color:#a1a1aa;margin-left:4px}
 ._kpis_x2xrm_52{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
 @media(max-width:800px){._kpis_x2xrm_52{grid-template-columns:1fr}}
 ._kpi_x2xrm_52{display:flex;gap:12px;align-items:center;border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:14px 16px;background:rgba(255,255,255,.03)}
 ._kpiIcon_x2xrm_95{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;background:rgba(255,255,255,.06);color:#c8c8ce}
 ._kpi_report_x2xrm_94 ._kpiIcon_x2xrm_95{color:#fbbf24;background:rgba(251,191,36,.12)}
 ._kpi_success_x2xrm_93 ._kpiIcon_x2xrm_95{color:#4ade80;background:rgba(34,197,94,.12)}
 ._kpi_warning_x2xrm_92 ._kpiIcon_x2xrm_95{color:#60a5fa;background:rgba(59,130,246,.12)}
 ._kpiLabel_x2xrm_97{display:block;font-size:12px;color:#a1a1aa;font-weight:600}
 ._kpiValue_x2xrm_98{display:block;font-size:1.25rem;font-weight:800;color:#fff}
 ._kpiHint_x2xrm_99{display:block;font-size:11px;color:#71717a;margin-top:2px}
 ._toolbar_x2xrm_102{display:flex;gap:12px;flex-wrap:wrap;align-items:center;justify-content:space-between}
 ._search_x2xrm_103{position:relative;flex:1;min-width:220px;max-width:320px}
 ._search_x2xrm_103>i{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#71717a;font-size:13px}
 ._search_x2xrm_103 input{width:100%;height:38px;padding:0 12px 0 34px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px}
 ._segment_x2xrm_110{display:flex;flex-wrap:wrap;gap:6px}
 ._segBtn_x2xrm_112{height:32px;padding:0 12px;border-radius:999px;border:1px solid transparent;background:rgba(255,255,255,.06);color:#a1a1aa;font-size:12.5px;font-weight:700;cursor:pointer}
 ._segOn_x2xrm_115{background:rgba(124,58,237,.16);border-color:rgba(124,58,237,.35);color:#fff}
 ._legend_x2xrm_201{display:flex;gap:16px;flex-wrap:wrap;font-size:12px;color:#a1a1aa}
 ._dotOnline_x2xrm_203,._dotReports_x2xrm_203{display:inline-block;width:8px;height:8px;border-radius:3px;margin-right:6px;vertical-align:middle}
 ._dotOnline_x2xrm_203{background:#4ade80}
 ._dotReports_x2xrm_203{background:#fbbf24}
 ._tableWrap_x2xrm_118{border:1px solid rgba(255,255,255,.08);border-radius:16px;background:#111216;overflow:hidden}
 ._scroller_x2xrm_121{overflow:auto}
 ._table_x2xrm_118{width:100%;border-collapse:collapse;min-width:980px}
 ._table_x2xrm_118 th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#71717a;padding:10px 10px;border-bottom:1px solid rgba(255,255,255,.08);font-weight:700;white-space:nowrap}
 ._thDay_x2xrm_128{text-align:center!important}
 ._thDay_x2xrm_128 small{display:block;font-size:10px;text-transform:none;letter-spacing:0;font-weight:600;color:#52525b}
 ._thToday_x2xrm_130 span{color:#c4b5fd}
 ._row_x2xrm_136 td{padding:10px;border-top:1px solid rgba(255,255,255,.04);vertical-align:middle}
 ._rowRemoved_x2xrm_140{opacity:.55}
 ._tdAdmin_x2xrm_141{min-width:200px}
 ._admin_x2xrm_143{display:flex;align-items:center;gap:10px;text-decoration:none;color:inherit}
 ._admin_x2xrm_143 img{width:30px;height:30px;border-radius:50%;object-fit:cover;background:#1c1d23}
 ._adminText_x2xrm_146{display:flex;flex-direction:column;gap:2px;min-width:0}
 ._adminText_x2xrm_146 strong{font-size:13px;color:#fff}
 ._adminText_x2xrm_146>span{font-size:11px;color:#a1a1aa;display:inline-flex;align-items:center;gap:6px}
 ._badge_1tzjc_1{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;padding:0 5px;border-radius:6px;font-size:10px;font-weight:800;border:1px solid}
 ._day_x2xrm_152{text-align:center}
 ._pair_x2xrm_153{display:flex;flex-direction:column;gap:4px;align-items:stretch}
 ._cell_x2xrm_154{border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);border-radius:8px;padding:4px 6px;font-size:11.5px;font-weight:700;color:#e5e5e5;min-width:64px}
 ._k_online_x2xrm_163{color:#86efac}
 ._k_reports_x2xrm_164{color:#fcd34d}
 ._cellFilled_x2xrm_165{background:rgba(255,255,255,.05)}
 ._cellZero_x2xrm_169{opacity:.55}
 ._dash_x2xrm_172{color:#52525b}
 ._dayFuture_x2xrm_174{opacity:.4}
 ._tdTotal_x2xrm_195{min-width:100px}
 ._total_x2xrm_206{display:block;font-weight:800;color:#4ade80;font-size:13px}
 ._bar_x2xrm_207{display:block;height:4px;margin-top:6px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}
 ._barFill_x2xrm_208{display:block;height:100%;width:100%;transform-origin:left;background:linear-gradient(90deg,#22c55e,#4ade80);border-radius:99px}
 ._tdReports_x2xrm_197{text-align:center}
 ._reportsTotal_x2xrm_198{display:block;font-weight:800;color:#fbbf24;font-size:13px}
 ._reportsNone_x2xrm_199{color:#71717a}
 ._reportsSub_x2xrm_200{font-size:10px;color:#71717a}
 ._tdStatus_x2xrm_210{white-space:nowrap}
 ._status_x2xrm_211{display:inline-flex;padding:4px 9px;border-radius:999px;font-size:11px;font-weight:700;border:1px solid rgba(255,255,255,.1);color:#a1a1aa}
 ._st_ok_x2xrm_212{color:#86efac;border-color:rgba(34,197,94,.35);background:rgba(34,197,94,.1)}
 ._st_warning_x2xrm_213{color:#fbbf24;border-color:rgba(251,191,36,.35);background:rgba(251,191,36,.1)}
 </style>

 <div class="_page_x2xrm_5" id="nmOnlinePage">
 <header class="_head_x2xrm_18">
 <div class="_titleBlock_x2xrm_19">
 <span class="_titleIcon_x2xrm_20"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
 <div>
 <h1 class="_title_x2xrm_19">Онлайн администрации</h1>
 <p class="_subtitle_x2xrm_25">Онлайн и отвеченный тикет вносятся вручную по дням. Суммы за неделю попадают в профиль и статистику.</p>
 </div>
 </div>
 <div class="_headActions_x2xrm_26">
 <button type="button" class="_btn_wupwn_1 _ghost_wupwn_31 _md_wupwn_22" title="Норма: <?= (int)($normSec/3600) ?> ч / неделя">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg><span>Нормы онлайна</span>
 </button>
 </div>
 </header>

 <div class="_weekBar_x2xrm_29">
 <a class="_weekBtn_x2xrm_33" href="/root/admin/online?week=<?= e($prevWeek) ?>" aria-label="Предыдущая неделя"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></a>
 <div class="_weekInfo_x2xrm_41">
 <strong><?= e($weekLabel) ?></strong>
 <?php if ($isCurrentWeek): ?>
 <span class="_nowPill_x2xrm_43"><span class="_nowDot_x2xrm_47"></span>Текущая неделя</span>
 <?php endif; ?>
 </div>
 <?php if ($nextDisabled): ?>
 <button type="button" class="_weekBtn_x2xrm_33" disabled aria-label="Следующая неделя"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
 <?php else: ?>
 <a class="_weekBtn_x2xrm_33" href="/root/admin/online?week=<?= e($nextWeek) ?>" aria-label="Следующая неделя"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a>
 <?php endif; ?>
 </div>

 <div class="_tops_x2xrm_55">
 <section class="_top_x2xrm_55 _top_online_x2xrm_62" aria-label="Топ по онлайну">
 <header class="_topHead_x2xrm_64">
 <span class="_topIcon_x2xrm_66"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
 <h2>Топ по онлайну</h2>
 <span class="_topMeta_x2xrm_67">за неделю</span>
 </header>
 <ol class="_topList_x2xrm_69">
 <?php foreach ($topOnline as $i => $t):
 $sc = max(0.02, min(1, (int)$t['online_sec'] / $maxOnline));
 $uid = (int)($t['user_id'] ?? 0);
 ?>
 <li class="_topRow_x2xrm_70" style="--m: <?= e($medal[$i] ?? '#94a3b8') ?>;">
 <span class="_place_x2xrm_72"><?php if ($i===0): ?><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 8l5 5 5-8 5 8 5-5v11H2z"/></svg><?php else: ?><?= $i+1 ?><?php endif; ?></span>
 <a class="_topWho_x2xrm_74" href="/root/admin/staff_profile?uid=<?= $uid ?>">
 <span style="width:34px;height:34px;border-radius:50%;background:#1c1d23;display:grid;place-items:center;font-weight:800;color:rgba(255,255,255,.35);flex-shrink:0"><?= e(mb_strtoupper(mb_substr((string)$t['username'],0,1,'UTF-8'),'UTF-8')) ?></span>
 <span class="_topText_x2xrm_77">
 <strong><?= e((string)$t['username']) ?></strong>
 <span class="_topBar_x2xrm_79" aria-hidden="true"><span style="transform: scaleX(<?= e(number_format($sc,6,'.','')) ?>);"></span></span>
 </span>
 </a>
 <span class="_topValue_x2xrm_82"><?= e(nm_online_fmt((int)$t['online_sec'])) ?></span>
 </li>
 <?php endforeach; if (!$topOnline): ?>
 <li style="color:#71717a;font-size:13px;padding:8px 0">Нет данных</li>
 <?php endif; ?>
 </ol>
 </section>
 <section class="_top_x2xrm_55 _top_reports_x2xrm_63" aria-label="Топ по тикетам">
 <header class="_topHead_x2xrm_64">
 <span class="_topIcon_x2xrm_66"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
 <h2>Топ по тикетам</h2>
 <span class="_topMeta_x2xrm_67">за неделю</span>
 </header>
 <ol class="_topList_x2xrm_69">
 <?php foreach ($topRep as $i => $t):
 $sc = max(0.02, min(1, (int)$t['reports'] / $maxRep));
 $uid = (int)($t['user_id'] ?? 0);
 $rc = (int)$t['reports'];
 $word = ($rc%10===1 && $rc%100!==11) ? 'тикет' : (($rc%10>=2 && $rc%10<=4 && ($rc%100<10||$rc%100>=20)) ? 'тикета' : 'тикетов');
 ?>
 <li class="_topRow_x2xrm_70" style="--m: <?= e($medal[$i] ?? '#94a3b8') ?>;">
 <span class="_place_x2xrm_72"><?php if ($i===0): ?><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 8l5 5 5-8 5 8 5-5v11H2z"/></svg><?php else: ?><?= $i+1 ?><?php endif; ?></span>
 <a class="_topWho_x2xrm_74" href="/root/admin/staff_profile?uid=<?= $uid ?>">
 <span style="width:34px;height:34px;border-radius:50%;background:#1c1d23;display:grid;place-items:center;font-weight:800;color:rgba(255,255,255,.35);flex-shrink:0"><?= e(mb_strtoupper(mb_substr((string)$t['username'],0,1,'UTF-8'),'UTF-8')) ?></span>
 <span class="_topText_x2xrm_77">
 <strong><?= e((string)$t['username']) ?></strong>
 <span class="_topBar_x2xrm_79" aria-hidden="true"><span style="transform: scaleX(<?= e(number_format($sc,6,'.','')) ?>);"></span></span>
 </span>
 </a>
 <span class="_topValue_x2xrm_82"><?= (int)$rc ?><small> <?= e($word) ?></small></span>
 </li>
 <?php endforeach; if (!$topRep): ?>
 <li style="color:#71717a;font-size:13px;padding:8px 0">Нет данных</li>
 <?php endif; ?>
 </ol>
 </section>
 </div>

 <div class="_kpis_x2xrm_52">
 <div class="_kpi_x2xrm_52 _kpi_report_x2xrm_94">
 <span class="_kpiIcon_x2xrm_95"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg></span>
 <div>
 <span class="_kpiLabel_x2xrm_97">Закрыто тикетов</span>
 <strong class="_kpiValue_x2xrm_98"><?= e(number_format((int)$sumRep, 0, '.', ' ')) ?></strong>
 <span class="_kpiHint_x2xrm_99">всего за неделю</span>
 </div>
 </div>
 <div class="_kpi_x2xrm_52 _kpi_success_x2xrm_93">
 <span class="_kpiIcon_x2xrm_95"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg></span>
 <div>
 <span class="_kpiLabel_x2xrm_97">Норму отыграли</span>
 <strong class="_kpiValue_x2xrm_98"><?= (int)$okNorm ?>/<?= (int)$filled ?></strong>
 <span class="_kpiHint_x2xrm_99">с заданной нормой</span>
 </div>
 </div>
 <div class="_kpi_x2xrm_52 _kpi_warning_x2xrm_92">
 <span class="_kpiIcon_x2xrm_95"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 14 4-4"/><path d="M3.34 19a10 10 0 1 1 17.32 0"/></svg></span>
 <div>
 <span class="_kpiLabel_x2xrm_97">Средний онлайн</span>
 <strong class="_kpiValue_x2xrm_98"><?= (int)$avgH ?> ч <?= (int)$avgM ?> м</strong>
 <span class="_kpiHint_x2xrm_99">у заполненных</span>
 </div>
 </div>
 </div>

 <div class="_toolbar_x2xrm_102">
 <div class="_search_x2xrm_103">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
 <input id="nmOnSearch" placeholder="Поиск по нику или должности" aria-label="Поиск" value="" />
 </div>
 <div class="_segment_x2xrm_110" role="tablist" id="nmOnSeg">
 <button type="button" role="tab" aria-selected="true" class="_segBtn_x2xrm_112 _segOn_x2xrm_115" data-seg="all">Все</button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_x2xrm_112" data-seg="ok">Норма выполнена</button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_x2xrm_112" data-seg="late">Отстают</button>
 <button type="button" role="tab" aria-selected="false" class="_segBtn_x2xrm_112" data-seg="empty">Не заполнены</button>
 </div>
 </div>

 <div class="_legend_x2xrm_201" aria-hidden="true">
 <span><i class="_dotOnline_x2xrm_203"></i>Онлайн - верхнее поле</span>
 <span><i class="_dotReports_x2xrm_203"></i>Тикеты - нижнее поле</span>
 </div>

 <div class="_tableWrap_x2xrm_118">
 <div class="_scroller_x2xrm_121">
 <table class="_table_x2xrm_118">
 <thead>
 <tr>
 <th class="_thAdmin_x2xrm_127">Администратор</th>
 <?php foreach ($days as $di => $d):
 $isToday = ($d === $today);
 ?>
 <th class="_thDay_x2xrm_128<?= $isToday ? ' _thToday_x2xrm_130' : '' ?>">
 <span><?= e($dayNames[$di] ?? '') ?></span>
 <small><?= e(date('d.m', strtotime($d))) ?></small>
 </th>
 <?php endforeach; ?>
 <th class="_thTotal_x2xrm_132">Всего</th>
 <th class="_thReports_x2xrm_196">Тикеты</th>
 <th class="_thStatus_x2xrm_133">Статус</th>
 </tr>
 </thead>
 <tbody>
 <?php foreach ($weekStats as $ri => $r):
 $uid = (int)$r['user_id'];
 $dayMap = nm_online_user_days($pdo, $uid, $ws, $we);
 $total = (int)$r['online_sec'];
 $left = max(0, $normSec - $total);
 $ok = $total >= $normSec;
 $empty = ($total <= 0 && (int)$r['reports'] <= 0);
 $badge = function_exists('nm_role_canonical') ? nm_role_canonical(mb_strtolower((string)($r['badge'] ?? $r['role'] ?? ''), 'UTF-8')) : '';
 $lvl = function_exists('nm_admin_level') ? nm_admin_level($badge) : 0;
 $roleLabel = function_exists('nm_role_label') ? nm_role_label($badge) : $badge;
 $roleColors = [7=>'#ff2643',6=>'#fb72a4',5=>'#d205ed',4=>'#22c55e',3=>'#f97316',2=>'#06b6d4',1=>'#06b6d4'];
 $rc = $roleColors[$lvl] ?? '#64748b';
 $barSc = max(0, min(1, $total / max(1, $normSec)));
 $statusClass = $ok ? '_st_ok_x2xrm_212' : ($empty ? '' : '_st_warning_x2xrm_213');
 $statusText = $ok ? '✓ Норма' : ($empty ? 'Не заполнен' : ('ещё ' . nm_online_fmt($left)));
 $seg = $ok ? 'ok' : ($empty ? 'empty' : 'late');
 ?>
 <tr class="_row_x2xrm_136" style="--i: <?= (int)$ri ?>;"
 data-nick="<?= e(mb_strtolower((string)$r['username'], 'UTF-8')) ?>"
 data-role="<?= e(mb_strtolower((string)$roleLabel, 'UTF-8')) ?>"
 data-seg="<?= e($seg) ?>">
 <td class="_tdAdmin_x2xrm_141">
 <a class="_admin_x2xrm_143" href="/root/admin/staff_profile?uid=<?= $uid ?>">
 <span style="width:30px;height:30px;border-radius:50%;background:#1c1d23;display:grid;place-items:center;font-weight:800;color:rgba(255,255,255,.35);flex-shrink:0"><?= e(mb_strtoupper(mb_substr((string)$r['username'],0,1,'UTF-8'),'UTF-8')) ?></span>
 <span class="_adminText_x2xrm_146">
 <strong><?= e((string)$r['username']) ?></strong>
 <span>
 <span class="_badge_1tzjc_1" style="color:<?= e($rc) ?>;border-color:color-mix(in srgb,<?= e($rc) ?> 30%,transparent);background:color-mix(in srgb,<?= e($rc) ?> 10%,transparent);"><?= (int)$lvl ?></span>
 <?= e((string)$roleLabel) ?>
 </span>
 </span>
 </a>
 </td>
 <?php foreach ($days as $d):
 $cell = $dayMap[$d] ?? null;
 $sec = (int)($cell['online_seconds'] ?? 0);
 static $__tixCache = [];
 $__ck = $uid . '|' . $ws . '|' . $we;
 if (!isset($__tixCache[$__ck]) && function_exists('nm_staff_closed_tickets_by_day')) {
 $__tixCache[$__ck] = nm_staff_closed_tickets_by_day($pdo, $uid, $ws, $we);
 }
 $tixMap = $__tixCache[$__ck] ?? [];
 $rcnt = (int)($tixMap[$d] ?? ($cell['reports_count'] ?? 0));
 $future = ($d > $today);
 $has = $cell !== null || isset($tixMap[$d]);
 ?>
 <td class="_day_x2xrm_152<?= $future ? ' _dayFuture_x2xrm_174' : '' ?>">
 <div class="_pair_x2xrm_153">
 <button type="button" class="_cell_x2xrm_154 _k_online_x2xrm_163<?= $has ? ' _cellFilled_x2xrm_165' : '' ?><?= ($has && $sec===0) ? ' _cellZero_x2xrm_169' : '' ?>" disabled title="<?= $future ? 'День ещё не наступил' : 'Онлайн' ?>">
 <?php if ($future || !$has): ?><span class="_dash_x2xrm_172"> - </span><?php else: ?><?= e(nm_online_fmt($sec)) ?><?php endif; ?>
 </button>
 <button type="button" class="_cell_x2xrm_154 _k_reports_x2xrm_164<?= $has ? ' _cellFilled_x2xrm_165' : '' ?><?= ($has && $rcnt===0) ? ' _cellZero_x2xrm_169' : '' ?>" disabled title="<?= $future ? 'День ещё не наступил' : 'Тикеты' ?>">
 <?php if ($future || !$has): ?><span class="_dash_x2xrm_172"> - </span><?php else: ?><?= (int)$rcnt ?><?php endif; ?>
 </button>
 </div>
 </td>
 <?php endforeach; ?>
 <td class="_tdTotal_x2xrm_195">
 <span class="_total_x2xrm_206"><?= e(nm_online_fmt($total)) ?></span>
 <span class="_bar_x2xrm_207" title="Норма <?= (int)($normSec/3600) ?> ч"><span class="_barFill_x2xrm_208" style="transform: scaleX(<?= e(number_format($barSc, 2, '.', '')) ?>);"></span></span>
 </td>
 <td class="_tdReports_x2xrm_197">
 <?php if ((int)$r['reports'] > 0): ?>
 <span class="_reportsTotal_x2xrm_198"><?= (int)$r['reports'] ?></span>
 <small class="_reportsSub_x2xrm_200">тикетов</small>
 <?php else: ?>
 <span class="_reportsTotal_x2xrm_198 _reportsNone_x2xrm_199"> - </span>
 <?php endif; ?>
 </td>
 <td class="_tdStatus_x2xrm_210">
 <span class="_status_x2xrm_211 <?= e($statusClass) ?>"><?= e($statusText) ?></span>
 </td>
 </tr>
 <?php endforeach; ?>
 <?php if (!$weekStats): ?>
 <tr><td colspan="11" style="padding:24px;text-align:center;color:#71717a">Нет данных за неделю</td></tr>
 <?php endif; ?>
 </tbody>
 </table>
 </div>
 </div>
 </div>
 <script>
 (function(){
 var page=document.getElementById('nmOnlinePage'); if(!page) return;
 var q='', seg='all';
 var search=document.getElementById('nmOnSearch');
 var segEl=document.getElementById('nmOnSeg');
 function apply(){
 page.querySelectorAll('tbody ._row_x2xrm_136').forEach(function(r){
 var ok=true;
 if(seg!=='all' && (r.dataset.seg||'')!==seg) ok=false;
 if(q){
 var hay=((r.dataset.nick||'')+' '+(r.dataset.role||'')).toLowerCase();
 if(hay.indexOf(q)===-1) ok=false;
 }
 r.style.display=ok?'':'none';
 });
 }
 if(search) search.addEventListener('input', function(){ q=(search.value||'').toLowerCase().trim(); apply(); });
 if(segEl) segEl.addEventListener('click', function(e){
 var btn=e.target.closest('button[data-seg]'); if(!btn) return;
 segEl.querySelectorAll('button').forEach(function(b){b.classList.remove('_segOn_x2xrm_115');b.setAttribute('aria-selected','false');});
 btn.classList.add('_segOn_x2xrm_115'); btn.setAttribute('aria-selected','true');
 seg=btn.getAttribute('data-seg')||'all'; apply();
 });
 })();
 </script>

 

 
<style id="nm-staff-polish">
.nm-issue-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px;margin-top:14px}
.nm-issue-card{background:linear-gradient(180deg,rgba(255,255,255,.04),rgba(255,255,255,.02));border:1px solid rgba(255,255,255,.08);border-radius:16px;padding:18px 18px 16px;box-shadow:0 12px 40px rgba(0,0,0,.18)}
.nm-issue-card h3{margin:0 0 6px;font-size:16px;font-weight:700}
.nm-issue-card p.lead{margin:0 0 14px;font-size:13px;opacity:.72;line-height:1.45}
.nm-issue-card label{display:block;font-size:11px;font-weight:600;letter-spacing:.04em;text-transform:uppercase;opacity:.65;margin:0 0 6px}
.nm-issue-card .field{margin-bottom:12px}
.nm-issue-card input,.nm-issue-card select,.nm-issue-card textarea{
 width:100%;box-sizing:border-box;border-radius:10px;border:1px solid rgba(255,255,255,.12);
 background:rgba(0,0,0,.28);color:inherit;padding:10px 12px;font:inherit
}
.nm-issue-card textarea{min-height:84px;resize:vertical}
.nm-issue-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:4px}
.nm-issue-btn{border:0;border-radius:10px;padding:10px 14px;font-weight:700;cursor:pointer;font:inherit}
.nm-issue-btn.primary{background:linear-gradient(135deg,#6366f1,#4f46e5);color:#fff}
.nm-issue-btn.warn{background:linear-gradient(135deg,#f59e0b,#d97706);color:#111}
.nm-issue-btn.danger{background:linear-gradient(135deg,#ef4444,#b91c1c);color:#fff}
.nm-issue-btn.ghost{background:rgba(255,255,255,.06);color:inherit;border:1px solid rgba(255,255,255,.12)}
.nm-issue-chip{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:4px 10px;font-size:12px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.04)}
.nm-issue-chip.y{border-color:rgba(245,158,11,.45);color:#fbbf24}
.nm-issue-chip.r{border-color:rgba(239,68,68,.45);color:#fca5a5}
.nm-issue-chip.g{border-color:rgba(34,197,94,.4);color:#86efac}
</style>

 <?php elseif ($section === 'discipline'): ?>
 <?php
 if (function_exists('nm_online_ensure_tables')) { nm_online_ensure_tables($pdo); }
 $canDisc = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 7)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem)
 || (function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsername ?? ''));
 $discList = function_exists('nm_discipline_list') ? nm_discipline_list($pdo, 250) : [];
 if (!$discList) {
 try {
 $discList = $pdo->query("SELECT d.*, u.username, u.public_id FROM nm_admin_discipline d LEFT JOIN users u ON u.id=d.user_id ORDER BY d.id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $discList = []; }
 }
 ?>
 <style>
 .ctrl-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:16px}
 .ctrl-card{border-radius:18px;padding:18px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03)}
 .ctrl-card.online{border-color:rgba(74,222,128,.3);background:linear-gradient(160deg,rgba(34,197,94,.1),rgba(255,255,255,.02))}
 .ctrl-card.warn{border-color:rgba(251,191,36,.35);background:linear-gradient(160deg,rgba(251,191,36,.12),rgba(255,255,255,.02))}
 .ctrl-card.rep{border-color:rgba(248,113,113,.35);background:linear-gradient(160deg,rgba(248,113,113,.12),rgba(255,255,255,.02))}
 .ctrl-title{font-weight:800;margin-bottom:6px;font-size:15px}
 .ctrl-hint{font-size:12px;opacity:.55;margin-bottom:12px;line-height:1.4}
 .ctrl-actions{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
 .ctrl-btn{border-radius:12px;padding:10px 14px;border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.05);color:#fff;cursor:pointer;font-size:13px;font-weight:600}
 .ctrl-btn-warn{background:rgba(251,191,36,.16);border-color:rgba(251,191,36,.4);color:#fbbf24}
 .ctrl-btn-rep{background:rgba(248,113,113,.16);border-color:rgba(248,113,113,.4);color:#f87171}
 .ctrl-btn-ok{background:rgba(74,222,128,.14);border-color:rgba(74,222,128,.35);color:#4ade80}
 .ctrl-btn-muted{opacity:.85}
 .ctrl-tag-w{color:#fbbf24;font-weight:800}
 .ctrl-tag-r{color:#f87171;font-weight:800}
 .ctrl-row-actions form{display:inline}
 @media(max-width:900px){.ctrl-grid{grid-template-columns:1fr}}
 </style>
 <div class="ad-header">
 <h1 class="ad-title">Контроль</h1>
 <div class="ad-sub">Онлайн, тикеты (авто), предупреждения и выговоры · доступ <strong>7+ LVL</strong></div>
 </div>
 <?php if ($canDisc): ?>
 <div class="ctrl-grid" style="grid-template-columns:1fr">
 <div class="ctrl-card online">
 <div class="ctrl-title" style="color:#4ade80">Онлайн</div>
 <div class="ctrl-hint">Укажите User ID или Public ID. Тикеты подтянутся автоматически по закрытым/обработанным обращениям за день.</div>
 <form method="post" action="/root/admin/discipline" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="set_day" />
 <div><label class="ad-label">ID / Public ID</label><input class="tk-input" name="target_user_id" required placeholder="id или 00001234" /></div>
 <div><label class="ad-label">Дата</label><input class="tk-input" type="date" name="day_date" value="<?= e(date('Y-m-d')) ?>" /></div>
 <div><label class="ad-label">Часы</label><input class="tk-input" type="number" name="hours" value="0" min="0" /></div>
 <div><label class="ad-label">Минуты</label><input class="tk-input" type="number" name="minutes" value="0" min="0" max="59" /></div>
 <button class="ctrl-btn ctrl-btn-ok" type="submit">Поставить онлайн</button>
 </form>
 <form method="post" action="/root/admin/discipline" class="ctrl-actions">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="week_ref" value="<?= e(date('Y-m-d')) ?>" />
 <input class="tk-input" name="target_user_id" placeholder="ID / Public ID" required style="max-width:180px" />
 <button class="ctrl-btn ctrl-btn-muted" type="submit" name="nm_online_action" value="reset_week">Снять онлайн (неделя)</button>
 <button class="ctrl-btn ctrl-btn-muted" type="submit" name="nm_online_action" value="sync_tickets">Синк тикетов</button>
 <button class="ctrl-btn ctrl-btn-muted" type="submit" name="nm_online_action" value="apply_norm">Проверить норму 21ч</button>
 </form>
 </div>
 </div>
 <div class="ctrl-grid">
 <div class="ctrl-card warn">
 <div class="ctrl-title" style="color:#fbbf24">Предупреждение</div>
 <div class="ctrl-hint">3 предупреждения → автоматически 1 выговор, стрик предупреждений обнуляется.</div>
 <form method="post" action="/root/admin/discipline" style="display:grid;gap:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input class="tk-input" name="target_user_id" placeholder="ID / Public ID" required />
 <input class="tk-input" name="reason" placeholder="Причина" />
 <div class="ctrl-actions">
 <button class="ctrl-btn ctrl-btn-warn" type="submit" name="nm_online_action" value="issue_warn">Выдать</button>
 <button class="ctrl-btn ctrl-btn-muted" type="submit" name="nm_online_action" value="remove_warn">Снять последнее</button>
 </div>
 </form>
 </div>
 <div class="ctrl-card rep">
 <div class="ctrl-title" style="color:#f87171">Выговор</div>
 <div class="ctrl-hint">Выговор красный. Снятие - только последнее активное или по записи в таблице.</div>
 <form method="post" action="/root/admin/discipline" style="display:grid;gap:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input class="tk-input" name="target_user_id" placeholder="ID / Public ID" required />
 <input class="tk-input" name="reason" placeholder="Причина" />
 <div class="ctrl-actions">
 <button class="ctrl-btn ctrl-btn-rep" type="submit" name="nm_online_action" value="issue_reprimand">Выдать</button>
 <button class="ctrl-btn ctrl-btn-muted" type="submit" name="nm_online_action" value="remove_reprimand">Снять последнее</button>
 </div>
 </form>
 </div>
 </div>
 <?php else: ?>
 <div class="ad-empty">Контроль доступен с 7+ уровня адм.</div>
 <?php endif; ?>

 <div style="margin:18px 0 10px;font-weight:700">Журнал дисциплины</div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>#</th><th>Кому</th><th>Тип</th><th>Причина</th><th>Кто выдал</th><th>Дата</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($discList as $d): ?>
 <tr>
 <td><?= (int)$d['id'] ?></td>
 <td>
 <a class="ad-user-link" href="/users/<?= e((string)($d['public_id'] ?? '')) ?>/"><?= e((string)($d['username'] ?? ('#'.$d['user_id']))) ?></a>
 <div style="font-size:11px;opacity:.45">uid <?= (int)$d['user_id'] ?></div>
 </td>
 <td><?php if (($d['type'] ?? '') === 'warn'): ?><span class="ctrl-tag-w">Предупреждение</span><?php else: ?><span class="ctrl-tag-r">Выговор</span><?php endif; ?></td>
 <td><?= e((string)($d['reason'] ?? '')) ?></td>
 <td><?= e((string)($d['issuer_name'] ?? ($d['issued_by'] ?? ' - '))) ?></td>
 <td><?= e((string)($d['created_at'] ?? '')) ?></td>
 <td class="ctrl-row-actions">
 <?php if ($canDisc): ?>
 <form method="post" action="/root/admin/discipline" onsubmit="return confirm('Снять запись #<?= (int)$d['id'] ?>?');">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="remove_row" />
 <input type="hidden" name="discipline_id" value="<?= (int)$d['id'] ?>" />
 <button class="ad-btn ad-btn-sm" type="submit">Снять</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 <?php if (!$discList): ?>
 <tr><td colspan="7"><div class="ad-empty">Записей пока нет. Выдайте предупреждение или выговор формой выше.</div></td></tr>
 <?php endif; ?>
 </tbody>
 </table></div>

 <?php elseif ($section === 'positions'): ?>
 <?php
 if (function_exists('nm_online_ensure_tables')) { nm_online_ensure_tables($pdo); }
 if (function_exists('nm_positions_seed_from_catalog')) { nm_positions_seed_from_catalog($pdo); }
 $canPos = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 8)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem);
 $posList = function_exists('nm_positions_list') ? nm_positions_list($pdo, false) : [];
 $posAssignable = function_exists('nm_roles_extended') ? nm_assignable_roles($viewerBadge, nm_roles_extended()) : [];
 $byLvl = [];
 foreach ($posList as $pos) {
 $lv = (int)($pos['level'] ?? 0);
 $byLvl[$lv][] = $pos;
 }
 krsort($byLvl);
 $lvlTitles = [
 11 => 'Администрация 11 уровня',
 10 => 'Администрация 10 уровня',
 9 => 'Администрация 9 уровня',
 8 => 'Администрация 8 уровня',
 7 => 'Администрация 7 уровня',
 6 => 'Администрация 6 уровня',
 5 => 'Администрация 5 уровня',
 4 => 'Администрация 4 уровня',
 3 => 'Администрация 3 уровня',
 2 => 'Администрация 2 уровня',
 1 => 'Администрация 1 уровня',
 0 => 'Прочее',
 ];
 ?>
 <style>
 .pos-shell{display:flex;flex-direction:column;gap:14px}
 .pos-lvl{border-radius:18px;border:1px solid rgba(255,255,255,.08);background:linear-gradient(180deg,rgba(255,255,255,.04),rgba(255,255,255,.015));overflow:hidden}
 .pos-lvl-h{display:flex;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid rgba(255,255,255,.06);cursor:pointer;user-select:none}
 .pos-lvl-h strong{font-size:13px}
 .pos-lvl-h .cnt{margin-left:auto;font-size:12px;opacity:.45}
 .pos-lvl-h .chev{opacity:.5;transition:transform .18s}
 .pos-lvl.collapsed .chev{transform:rotate(-90deg)}
 .pos-lvl.collapsed .pos-lvl-body{display:none}
 .pos-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;padding:14px}
 .pos-card{border-radius:14px;border:1px solid rgba(255,255,255,.08);background:rgba(0,0,0,.18);padding:14px;display:flex;flex-direction:column;gap:10px}
 .pos-pill{display:inline-flex;align-items:center;justify-content:center;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:800;color:#fff;border:1px solid rgba(255,255,255,.1);box-shadow:0 4px 14px rgba(0,0,0,.25);width:fit-content;max-width:100%;}
 .pos-meta{display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:12px;opacity:.7}
 .pos-actions{display:flex;gap:8px;margin-top:auto}
 </style>
 <div class="ad-header">
 <h1 class="ad-title">Должности</h1>
 <div class="ad-sub">Справочник по уровням. Создание и правка - с <strong>8+ LVL</strong>.</div>
 </div>
 <?php if ($canPos): ?>
 <div class="ad-card" style="padding:16px;margin-bottom:16px;border-radius:18px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03)">
 <strong>Создать должность</strong>
 <form method="post" action="/root/admin/positions" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-top:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_position_create" value="1" />
 <div><label class="ad-label">Название</label><input class="tk-input" name="pos_label" placeholder="ГС Мероприятий" required /></div>
 <div><label class="ad-label">Уровень</label><input class="tk-input" type="number" name="pos_level" min="1" max="11" value="5" /></div>
 <div><label class="ad-label">Цвет 1</label><input class="tk-input" name="pos_c1" type="color" value="#facc15" style="height:42px;padding:4px" /></div>
 <div><label class="ad-label">Цвет 2</label><input class="tk-input" name="pos_c2" type="color" value="#a16207" style="height:42px;padding:4px" /></div>
 <input type="hidden" name="pos_code" id="pos_code_auto" value="" />
 <button class="ad-btn ad-btn-primary" type="submit">Создать</button>
 </form>
 <script>
 document.querySelector('input[name=pos_label]')?.addEventListener('input', function(){
 var v = (this.value||'').toLowerCase().replace(/[^a-z0-9а-яё]+/gi,'_').replace(/^_|_$/g,'').slice(0,40);
 v = v.replace(/[^a-z0-9_]/g,'');
 if (!v) v = 'pos_' + Date.now().toString(36);
 var el = document.getElementById('pos_code_auto');
 if (el) el.value = v;
 });
 </script>
 </div>
 <?php endif; ?>

 <div class="pos-shell">
 <?php foreach ($byLvl as $lv => $items): ?>
 <div class="pos-lvl" data-poslvl="poslvl_<?= (int)$lv ?>">
 <div class="pos-lvl-h" onclick="this.parentElement.classList.toggle('collapsed')">
 <span class="chev">▾</span>
 <strong><?= e($lvlTitles[$lv] ?? ('Уровень ' . $lv)) ?></strong>
 <span class="cnt"><?= count($items) ?></span>
 </div>
 <div class="pos-lvl-body">
 <div class="pos-grid">
 <?php foreach ($items as $pos):
 $c1 = (string)($pos['c1'] ?? '#64748b');
 $c2 = (string)($pos['c2'] ?? '#334155');
 if ($c1 === '' || $c1[0] !== '#') $c1 = '#64748b';
 if ($c2 === '' || $c2[0] !== '#') $c2 = '#334155';
 $lab = (string)($pos['label'] ?? '');
 ?>
 <div class="pos-card">
 <span class="pos-pill" style="background:linear-gradient(135deg,<?= e($c1) ?>,<?= e($c2) ?>)"><?= e($lab) ?></span>
 <div class="pos-meta">
 <span class="pos-pill" style="font-size:11px;padding:4px 10px;background:linear-gradient(135deg,<?= e($c1) ?>,<?= e($c2) ?>)"><?= (int)$pos['level'] ?> LVL</span>
 <span><?= !empty($pos['is_active']) ? 'Активна' : 'Выкл' ?></span>
 </div>
 <?php if ($canPos): ?>
 <div class="pos-actions">
 <form method="post" action="/root/admin/positions">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_position_toggle" value="1" />
 <input type="hidden" name="pos_id" value="<?= (int)$pos['id'] ?>" />
 <input type="hidden" name="pos_active" value="<?= !empty($pos['is_active']) ? 0 : 1 ?>" />
 <button class="ad-btn ad-btn-sm" type="submit"><?= !empty($pos['is_active']) ? 'Выкл' : 'Вкл' ?></button>
 </form>
 </div>
 <?php endif; ?>
 </div>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 <?php endforeach; ?>
 <?php if (!$byLvl): ?><div class="ad-empty">Должностей пока нет</div><?php endif; ?>
 </div>

 <div class="ad-card" style="padding:16px;margin-top:16px;border-radius:18px;border:1px solid rgba(255,255,255,.08)">
 <strong>Выдать должность пользователю</strong>
 <?php
 $__psId = 'cselect_position_assign';
 $__pGroups = [];
 foreach ($posAssignable as $code => $info) {
 if ($code === 'founder') continue;
 $gl = $info['group_label'] ?? ('LVL ' . (int)($info['level'] ?? 0));
 $__pGroups[$gl][$code] = $info;
 }
 $__firstCode = ''; $__firstLab = 'Выберите должность';
 foreach ($__pGroups as $items) {
 foreach ($items as $code => $info) { $__firstCode = $code; $__firstLab = $info['label'] ?? $code; break 2; }
 }
 ?>
 <form method="post" action="/root/admin/positions" style="display:grid;grid-template-columns:1fr 1fr auto;gap:10px;margin-top:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <div><label class="ad-label">Public ID</label><input class="tk-input" name="position_public_id" required placeholder="00001234" /></div>
 <div>
 <label class="ad-label">Должность</label>
 <div class="nm-cselect" id="<?= e($__psId) ?>">
 <input type="hidden" name="position_badge" value="<?= e($__firstCode) ?>" required />
 <button type="button" class="nm-cselect-btn" onclick="nmCSelectToggle('<?= e($__psId) ?>')">
 <span class="nm-cselect-val"><?= e($__firstLab) ?></span>
 <span style="opacity:.5">▾</span>
 </button>
 <div class="nm-cselect-menu">
 <?php foreach ($__pGroups as $gl => $items): ?>
 <div class="nm-cselect-group"><?= e($gl) ?></div>
 <?php foreach ($items as $code => $info):
 $lab = $info['label'] ?? $code;
 $c1 = $info['c1'] ?? '#64748b'; $c2 = $info['c2'] ?? '#334155';
 ?>
 <div class="nm-cselect-item" data-value="<?= e($code) ?>" onclick="nmCSelectPick('<?= e($__psId) ?>','<?= e($code) ?>','<?= e($lab) ?>')">
 <span class="nm-cselect-pill" style="background:linear-gradient(135deg,<?= e($c1) ?>,<?= e($c2) ?>)"><?= (int)($info['level']??0) ?> LVL</span>
 <span><?= e($lab) ?></span>
 </div>
 <?php endforeach; ?>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 <button class="ad-btn ad-btn-primary" type="submit" name="position_assign" value="1">Выдать</button>
 </form>
 </div>

 
 <?php elseif ($section === 'inactive'): ?>
 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_inactive_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 date_from DATE NOT NULL,
 date_to DATE NOT NULL,
 reason VARCHAR(255) NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 reviewer_name VARCHAR(64) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}

 $fStatus = (string)($_GET['st'] ?? 'all');
 $q = trim((string)($_GET['q'] ?? ''));
 $dur = (string)($_GET['dur'] ?? '');
 $page = max(1, (int)($_GET['p'] ?? 1));
 $perPage = 20;

 $where = " WHERE 1=1";
 $params = [];
 if ($fStatus === 'pending') { $where .= " AND a.status='pending'"; }
 elseif ($fStatus === 'approved') { $where .= " AND a.status='approved'"; }
 elseif ($fStatus === 'rejected') { $where .= " AND a.status='rejected'"; }
 elseif ($fStatus === 'expired') { $where .= " AND a.status='expired'"; }
 if ($q !== '') { $where .= " AND u.username LIKE ?"; $params[] = '%'.$q.'%'; }
 if ($dur === '1-3') { $where .= " AND DATEDIFF(a.date_to, a.date_from)+1 BETWEEN 1 AND 3"; }
 elseif ($dur === '4-7') { $where .= " AND DATEDIFF(a.date_to, a.date_from)+1 BETWEEN 4 AND 7"; }
 elseif ($dur === '8-14') { $where .= " AND DATEDIFF(a.date_to, a.date_from)+1 BETWEEN 8 AND 14"; }
 elseif ($dur === '15-9999') { $where .= " AND DATEDIFF(a.date_to, a.date_from)+1 >= 15"; }

 $cntAll = (int)$pdo->query("SELECT COUNT(*) FROM nm_inactive_apps")->fetchColumn();
 $cntPend = (int)$pdo->query("SELECT COUNT(*) FROM nm_inactive_apps WHERE status='pending'")->fetchColumn();
 $cntExp = (int)$pdo->query("SELECT COUNT(*) FROM nm_inactive_apps WHERE status='expired'")->fetchColumn();
 $cntRej = (int)$pdo->query("SELECT COUNT(*) FROM nm_inactive_apps WHERE status='rejected'")->fetchColumn();

 $stc = $pdo->prepare("SELECT COUNT(*) FROM nm_inactive_apps a LEFT JOIN users u ON u.id=a.user_id".$where);
 $stc->execute($params);
 $cntFiltered = (int)$stc->fetchColumn();
 $pages = max(1, (int)ceil($cntFiltered / $perPage));
 if ($page > $pages) $page = $pages;
 $offset = ($page - 1) * $perPage;

 $st = $pdo->prepare("SELECT a.*, u.username, u.public_id, u.badge, u.avatar, u.role FROM nm_inactive_apps a LEFT JOIN users u ON u.id=a.user_id".$where." ORDER BY a.id DESC LIMIT {$perPage} OFFSET {$offset}");
 $st->execute($params);
 $apps = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

 $canReview = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 6) || !empty($GLOBALS['nm_admin_full_access']);
 $months = [1=>'янв',2=>'фев',3=>'мар',4=>'апр',5=>'май',6=>'июн',7=>'июл',8=>'авг',9=>'сен',10=>'окт',11=>'ноя',12=>'дек'];
 $roleColors = [7=>'#ff2643',6=>'#fb72a4',5=>'#d205ed',4=>'#22c55e',3=>'#f97316',2=>'#06b6d4',1=>'#06b6d4'];

 $buildQs = static function(array $extra = []) use ($fStatus, $q, $dur): string {
 $b = [];
 $stv = $extra['st'] ?? $fStatus;
 if ($stv && $stv !== 'all') $b['st'] = $stv;
 $qv = array_key_exists('q', $extra) ? $extra['q'] : $q;
 if ($qv !== '') $b['q'] = $qv;
 $dv = array_key_exists('dur', $extra) ? $extra['dur'] : $dur;
 if ($dv !== '') $b['dur'] = $dv;
 if (!empty($extra['p'])) $b['p'] = (int)$extra['p'];
 return $b ? ('?'.http_build_query($b)) : '';
 };
 ?>
 <style>
 /* Неактивы */
 ._page_tesv1_5{display:flex;flex-direction:column;gap:16px;width:100%}
 ._head_tesv1_15{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
 ._titleBlock_tesv1_16{display:flex;align-items:flex-start;gap:12px;min-width:0}
 ._titleIcon_tesv1_17{
 width:44px;height:44px;border-radius:14px;flex:0 0 auto;
 display:grid;place-items:center;
 background:linear-gradient(145deg,rgba(251,191,36,.18),rgba(245,158,11,.08));
 border:1px solid rgba(251,191,36,.28);color:#fbbf24;
 box-shadow:0 8px 24px -12px rgba(251,191,36,.45)
 }
 ._titleIcon_tesv1_17 svg{width:18px;height:18px;display:block}
 ._title_tesv1_16{margin:0;font-size:1.4rem;font-weight:800;letter-spacing:-.02em;color:#fff;line-height:1.2}
 ._summary_tesv1_22{margin:4px 0 0;font-size:13px;color:#a1a1aa}
 ._summary_tesv1_22 b{color:#fff;font-weight:800}

 ._btn_wupwn_1{display:inline-flex;align-items:center;justify-content:center;gap:8px;border-radius:10px;border:1px solid rgba(255,255,255,.12);background:#16171c;color:#f5f5f5;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none;transition:background .15s,border-color .15s,transform .1s}
 ._btn_wupwn_1:hover{background:#1c1d23;text-decoration:none;color:#fff}
 ._btn_wupwn_1:active{transform:translateY(1px)}
 ._btn_wupwn_1:disabled{opacity:.45;cursor:not-allowed}
 ._md_wupwn_22{height:38px;padding:0 14px}
 ._sm_wupwn_21{height:30px;padding:0 10px;font-size:12px;border-radius:8px}
 ._iconOnly_wupwn_25._sm_wupwn_21{width:30px;padding:0}
 ._primary_wupwn_29{background:#7c3aed;border-color:transparent;color:#fff;box-shadow:0 8px 22px -6px rgba(124,58,237,.55)}
 ._primary_wupwn_29:hover{background:#6d28d9;color:#fff}
 ._ghost_wupwn_31{background:transparent;border-color:transparent;color:#a1a1aa}
 ._ghost_wupwn_31:hover{background:rgba(255,255,255,.06);color:#fff}
 ._btn_wupwn_1 svg{width:14px;height:14px;flex:0 0 auto}

 ._toolbar_tesv1_59{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
 ._search_tesv1_60{flex:1 1 220px;max-width:340px}
 ._wrap_1xj5g_22{position:relative;display:flex;align-items:center;width:100%}
 ._icon_1xj5g_23{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#71717a;display:flex;pointer-events:none;z-index:1}
 ._icon_1xj5g_23 svg{width:14px;height:14px}
 ._control_1xj5g_1{width:100%;height:38px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px;transition:border-color .15s,box-shadow .15s}
 ._control_1xj5g_1::placeholder{color:#71717a}
 ._control_1xj5g_1:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18);background:rgba(255,255,255,.06)}
 ._withIcon_1xj5g_24{padding-left:36px}
 ._select_1xj5g_18{-webkit-appearance:none;appearance:none;padding-right:34px;cursor:pointer;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23a1a1aa' stroke-width='2.5'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 12px center}
 ._fSel_tesv1_61{width:auto;min-width:190px;flex:0 0 auto}

 ._chips_tesv1_64{display:flex;flex-wrap:wrap;gap:8px}
 a._chip_tesv1_64,button._chip_tesv1_64{
 display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 13px;
 border-radius:999px;border:1px solid transparent;
 background:rgba(255,255,255,.05);color:#a1a1aa;
 font-size:12.5px;font-weight:700;text-decoration:none;cursor:pointer;
 transition:background .15s,border-color .15s,color .15s
 }
 a._chip_tesv1_64:hover,button._chip_tesv1_64:hover{color:#fff;background:rgba(255,255,255,.08);text-decoration:none}
 a._chip_tesv1_64 em,button._chip_tesv1_64 em{font-style:normal;opacity:.65;font-weight:800}
 a._chipOn_tesv1_74,button._chipOn_tesv1_74{
 background:rgba(124,58,237,.18)!important;border-color:rgba(124,58,237,.4)!important;color:#fff!important
 }

 ._list_tesv1_78{
 border:1px solid rgba(255,255,255,.08);border-radius:18px;
 background:linear-gradient(180deg,rgba(255,255,255,.03),rgba(255,255,255,.015));
 overflow:hidden
 }
 ._listHead_tesv1_79{
 display:grid;
 grid-template-columns:minmax(220px,1.6fr) minmax(160px,1.1fr) minmax(150px,1fr) minmax(180px,1.2fr);
 gap:12px;padding:12px 16px;
 font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#71717a;
 border-bottom:1px solid rgba(255,255,255,.06);background:rgba(0,0,0,.18)
 }
 ._noActions_tesv1_10 ._listHead_tesv1_79,
 ._noActions_tesv1_10 ._row_tesv1_83{
 grid-template-columns:minmax(220px,1.6fr) minmax(160px,1.1fr) minmax(150px,1fr) minmax(180px,1.2fr)
 }
 ._withActions_tesv1 ._listHead_tesv1_79,
 ._withActions_tesv1 ._row_tesv1_83{
 grid-template-columns:minmax(220px,1.6fr) minmax(160px,1.1fr) minmax(150px,1fr) minmax(180px,1.2fr) 96px
 }

 ._row_tesv1_83{
 display:grid;
 grid-template-columns:minmax(220px,1.6fr) minmax(160px,1.1fr) minmax(150px,1fr) minmax(180px,1.2fr);
 gap:12px;padding:14px 16px;align-items:center;
 border-top:1px solid rgba(255,255,255,.04);
 border-left:3px solid var(--st,#52525b);
 transition:background .15s
 }
 ._row_tesv1_83:first-of-type{border-top:0}
 ._row_tesv1_83:hover{background:rgba(255,255,255,.03)}

 ._who_tesv1_95{display:flex;align-items:center;gap:12px;min-width:0;text-decoration:none;color:inherit}
 ._who_tesv1_95:hover{text-decoration:none}
 ._ava_tesv1_98{
 width:40px;height:40px;border-radius:50%;overflow:hidden;flex:0 0 auto;
 background:#1c1d23;border:1px solid rgba(255,255,255,.08);
 display:grid;place-items:center
 }
 ._ava_tesv1_98 img{width:40px;height:40px;object-fit:cover;display:block;border-radius:50%}
 ._ava_tesv1_98 .ph{font-size:14px;font-weight:800;color:rgba(255,255,255,.35)}
 ._whoText_tesv1_100{min-width:0;display:flex;flex-direction:column;gap:2px}
 ._whoText_tesv1_100 strong{font-size:13.5px;font-weight:800;color:#fff;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
 ._whoText_tesv1_100 small{font-size:11.5px;color:#a1a1aa;display:flex;align-items:center;gap:4px}
 ._whoText_tesv1_100 small b{color:var(--lvl,#94a3b8);font-weight:800}

 ._period_tesv1_106{display:flex;flex-direction:column;gap:5px;min-width:0}
 ._dates_tesv1_107{font-size:12.5px;font-weight:700;color:#e8e8ed;display:inline-flex;align-items:center;gap:7px;white-space:nowrap}
 ._dates_tesv1_107 svg{width:12px;height:12px;opacity:.45;flex:0 0 auto}
 ._daysTag_tesv1_109{
 display:inline-flex;width:fit-content;padding:3px 9px;border-radius:999px;
 font-size:11px;font-weight:800;background:rgba(255,255,255,.06);color:#a1a1aa;
 border:1px solid rgba(255,255,255,.06)
 }

 ._reason_tesv1_111{font-size:12.5px;color:#a1a1aa;min-width:0}
 ._hidden_tesv1_113{display:inline-flex;align-items:center;gap:6px;color:#71717a;font-weight:600}
 ._hidden_tesv1_113 svg{width:12px;height:12px;flex:0 0 auto}

 ._status_tesv1_116{
 display:inline-flex;align-items:center;gap:6px;max-width:100%;
 padding:6px 11px;border-radius:999px;font-size:11.5px;font-weight:800;
 border:1px solid color-mix(in srgb,var(--st,#71717a) 40%,transparent);
 background:color-mix(in srgb,var(--st,#71717a) 12%,transparent);
 color:var(--st,#a1a1aa);white-space:nowrap;overflow:hidden;text-overflow:ellipsis
 }
 ._status_tesv1_116 svg{width:12px;height:12px;flex:0 0 auto}

 ._rowActions_tesv1{display:flex;gap:6px;justify-content:flex-end}
 ._rowActions_tesv1 form{margin:0}

 ._create_tesv1{display:none;padding:16px;border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03)}
 ._create_tesv1.is-open{display:block}
 ._create_tesv1 form{display:grid;grid-template-columns:1fr 1fr 1.3fr auto;gap:10px;align-items:end}
 ._create_tesv1 label{display:block;font-size:11px;font-weight:700;color:#a1a1aa;margin-bottom:5px}

 ._pagination_1pfk7_1{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:2px 0}
 ._info_1pfk7_7{font-size:12px;color:#71717a}
 ._pages_1pfk7_2{display:flex;align-items:center;gap:4px}
 a._page_1pfk7_2,button._page_1pfk7_2{
 min-width:30px;height:30px;border-radius:8px;border:1px solid transparent;
 background:transparent;color:#a1a1aa;font-size:12px;font-weight:700;
 display:inline-flex;align-items:center;justify-content:center;text-decoration:none;cursor:pointer
 }
 a._page_1pfk7_2:hover{color:#fff;text-decoration:none}
 a._current_1pfk7_5,button._current_1pfk7_5{background:rgba(124,58,237,.18);border-color:rgba(124,58,237,.4);color:#fff}
 ._ellipsis_1pfk7_6{color:#71717a;padding:0 4px;font-size:12px}
 ._empty_tesv1{padding:40px 16px;text-align:center;color:#71717a;font-size:13px}

 @media (max-width: 960px){
 ._listHead_tesv1_79{display:none}
 ._row_tesv1_83,._noActions_tesv1_10 ._row_tesv1_83,._withActions_tesv1 ._row_tesv1_83{grid-template-columns:1fr;gap:10px}
 ._create_tesv1 form{grid-template-columns:1fr}
 ._rowActions_tesv1{justify-content:flex-start}
 }
 </style>

 <div class="_page_tesv1_5" id="nmInactivePage">
 <header class="_head_tesv1_15">
 <div class="_titleBlock_tesv1_16">
 <span class="_titleIcon_tesv1_17" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.8 19.2A9 9 0 1 0 5.2 6.8Z"/><path d="M9 10a6 6 0 0 0 6 6"/><path d="M2 20h20"/></svg>
 </span>
 <div>
 <h2 class="_title_tesv1_16">Неактивы</h2>
 <p class="_summary_tesv1_22"><span><b><?= (int)$cntAll ?></b> заявок</span></p>
 </div>
 </div>
 <button type="button" class="_btn_wupwn_1 _primary_wupwn_29 _md_wupwn_22" id="nmInactiveNewBtn">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
 <span>Новая заявка</span>
 </button>
 </header>

 <div class="_create_tesv1" id="inactiveCreate">
 <form method="post" action="/root/admin/inactive">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="inactive_create" />
 <div>
 <label for="ia_from">С</label>
 <input id="ia_from" class="_control_1xj5g_1" type="date" name="date_from" required />
 </div>
 <div>
 <label for="ia_to">По</label>
 <input id="ia_to" class="_control_1xj5g_1" type="date" name="date_to" required />
 </div>
 <div>
 <label for="ia_reason">Причина</label>
 <input id="ia_reason" class="_control_1xj5g_1" name="reason" placeholder="Причина неактива" />
 </div>
 <button class="_btn_wupwn_1 _primary_wupwn_29 _md_wupwn_22" type="submit">Создать</button>
 </form>
 </div>

 <form method="get" action="/root/admin/inactive" class="_toolbar_tesv1_59" id="nmInactiveToolbar">
 <?php if ($fStatus !== 'all' && $fStatus !== ''): ?><input type="hidden" name="st" value="<?= e($fStatus) ?>" /><?php endif; ?>
 <div class="_search_tesv1_60">
 <div class="_wrap_1xj5g_22">
 <span class="_icon_1xj5g_23" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
 </span>
 <input class="_control_1xj5g_1 _withIcon_1xj5g_24" type="search" name="q" placeholder="Поиск по нику…" aria-label="Поиск по нику…" value="<?= e($q) ?>" />
 </div>
 </div>
 <select class="_control_1xj5g_1 _select_1xj5g_18 _fSel_tesv1_61" name="dur" onchange="this.form.submit()">
 <option value=""<?= $dur===''?' selected':'' ?>>Любая длительность</option>
 <option value="1-3"<?= $dur==='1-3'?' selected':'' ?>>1-3 дня</option>
 <option value="4-7"<?= $dur==='4-7'?' selected':'' ?>>4-7 дней</option>
 <option value="8-14"<?= $dur==='8-14'?' selected':'' ?>>8-14 дней</option>
 <option value="15-9999"<?= $dur==='15-9999'?' selected':'' ?>>15+ дней</option>
 </select>
 </form>

 <div class="_chips_tesv1_64" role="tablist" aria-label="Статус">
 <a href="/root/admin/inactive<?= e($buildQs(['st'=>'all','p'=>1])) ?>" role="tab" aria-selected="<?= $fStatus==='all'?'true':'false' ?>" class="_chip_tesv1_64<?= $fStatus==='all'?' _chipOn_tesv1_74':'' ?>">Все<em><?= (int)$cntAll ?></em></a>
 <a href="/root/admin/inactive<?= e($buildQs(['st'=>'expired','p'=>1])) ?>" role="tab" aria-selected="<?= $fStatus==='expired'?'true':'false' ?>" class="_chip_tesv1_64<?= $fStatus==='expired'?' _chipOn_tesv1_74':'' ?>" style="--c:#71717a">Истёк<em><?= (int)$cntExp ?></em></a>
 <a href="/root/admin/inactive<?= e($buildQs(['st'=>'rejected','p'=>1])) ?>" role="tab" aria-selected="<?= $fStatus==='rejected'?'true':'false' ?>" class="_chip_tesv1_64<?= $fStatus==='rejected'?' _chipOn_tesv1_74':'' ?>" style="--c:#f87171">Отклонено<em><?= (int)$cntRej ?></em></a>
 <a href="/root/admin/inactive<?= e($buildQs(['st'=>'pending','p'=>1])) ?>" role="tab" aria-selected="<?= $fStatus==='pending'?'true':'false' ?>" class="_chip_tesv1_64<?= $fStatus==='pending'?' _chipOn_tesv1_74':'' ?>" style="--c:#fbbf24">Ожидают<em><?= (int)$cntPend ?></em></a>
 </div>

 <div class="_list_tesv1_78 <?= $canReview ? '_withActions_tesv1' : '_noActions_tesv1_10' ?>">
 <div class="_listHead_tesv1_79" aria-hidden="true">
 <span>Администратор</span>
 <span>Период</span>
 <span>Причина</span>
 <span>Статус</span>
 <?php if ($canReview): ?><span></span><?php endif; ?>
 </div>

 <?php if (!$apps): ?>
 <div class="_empty_tesv1">Заявок нет</div>
 <?php endif; ?>

 <?php foreach ($apps as $ri => $a):
 $uid = (int)($a['user_id'] ?? 0);
 $uname = (string)($a['username'] ?? ' - ');
 $badgeRaw = mb_strtolower((string)($a['badge'] ?? $a['role'] ?? ''), 'UTF-8');
 $badge = function_exists('nm_role_canonical') ? nm_role_canonical($badgeRaw) : $badgeRaw;
 $lvl = function_exists('nm_admin_level') ? nm_admin_level($badge) : 0;
 $roleLabel = function_exists('nm_role_label') ? nm_role_label($badge) : $badge;
 $rc = $roleColors[$lvl] ?? '#64748b';
 $av = trim((string)($a['avatar'] ?? ''));
 if ($av !== '' && !preg_match('#^https?://#i', $av) && !str_starts_with($av, '/')) {
 $av = '/'.ltrim($av, '/');
 }
 $fromTs = strtotime((string)($a['date_from'] ?? ''));
 $toTs = strtotime((string)($a['date_to'] ?? ''));
 $days = ($fromTs && $toTs) ? max(1, (int)floor(($toTs - $fromTs)/86400) + 1) : 1;
 $fromFmt = $fromTs ? ((int)date('j', $fromTs).' '.($months[(int)date('n', $fromTs)] ?? '')) : ' - ';
 $toFmt = $toTs ? ((int)date('j', $toTs).' '.($months[(int)date('n', $toTs)] ?? '')) : ' - ';
 $st = (string)($a['status'] ?? 'pending');
 $stColor = match ($st) {
 'rejected' => '#f87171',
 'approved' => '#4ade80',
 'pending' => '#fbbf24',
 'expired' => '#71717a',
 default => '#71717a',
 };
 $stLabel = match ($st) {
 'rejected' => 'Отклонено',
 'approved' => 'Одобрено',
 'pending' => 'Ожидает',
 'expired' => 'Истёк',
 default => $st,
 };
 $reviewer = trim((string)($a['reviewer_name'] ?? ''));
 $reason = trim((string)($a['reason'] ?? ''));
 $showReason = $canReview && $reason !== '';
 ?>
 <div class="_row_tesv1_83" style="--i:<?= (int)$ri ?>;--st:<?= e($stColor) ?>;--lvl:<?= e($rc) ?>">
 <a class="_who_tesv1_95" href="/root/admin/staff_profile?uid=<?= $uid ?>">
 <span class="_ava_tesv1_98">
 <?php if ($av !== ''): ?>
 <img src="<?= e($av) ?>" alt="" width="40" height="40" loading="lazy" onerror="this.style.display='none'" />
 <?php endif; ?>
 <span class="ph"><?= e(mb_strtoupper(mb_substr($uname, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
 </span>
 <span class="_whoText_tesv1_100">
 <strong><?= e($uname) ?></strong>
 <small><b><?= (int)$lvl ?> LVL</b> · <?= e((string)$roleLabel) ?></small>
 </span>
 </a>

 <div class="_period_tesv1_106">
 <span class="_dates_tesv1_107">
 <?= e($fromFmt) ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
 <?= e($toFmt) ?>
 </span>
 <span class="_daysTag_tesv1_109"><?= (int)$days ?> <?= $days === 1 ? 'день' : (($days >= 2 && $days <= 4) ? 'дня' : 'дней') ?></span>
 </div>

 <div class="_reason_tesv1_111">
 <?php if ($showReason): ?>
 <?= e($reason) ?>
 <?php else: ?>
 <span class="_hidden_tesv1_113">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
 Причина скрыта
 </span>
 <?php endif; ?>
 </div>

 <span class="_status_tesv1_116" title="<?= $reviewer !== '' ? e('Рассмотрел: '.$reviewer) : '' ?>">
 <?php if ($st === 'rejected'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
 <?php elseif ($st === 'expired'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.17A3 3 0 0 0 15.83 15H8.17A3 3 0 0 0 7 17.83V22"/><path d="M7 2v4.17A3 3 0 0 0 8.17 9h7.66A3 3 0 0 0 17 6.17V2"/></svg>
 <?php elseif ($st === 'approved'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
 <?php else: ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
 <?php endif; ?>
 <?= e($stLabel) ?><?= $reviewer !== '' ? ' / '.e($reviewer) : '' ?>
 </span>

 <?php if ($canReview): ?>
 <div class="_rowActions_tesv1">
 <?php if ($st === 'pending'): ?>
 <form method="post" action="/root/admin/inactive">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="inactive_review" />
 <input type="hidden" name="app_id" value="<?= (int)$a['id'] ?>" />
 <input type="hidden" name="decision" value="approved" />
 <button class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21" type="submit" title="Одобрить" style="color:#86efac">✓</button>
 </form>
 <form method="post" action="/root/admin/inactive">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="inactive_review" />
 <input type="hidden" name="app_id" value="<?= (int)$a['id'] ?>" />
 <input type="hidden" name="decision" value="rejected" />
 <button class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21" type="submit" title="Отклонить" style="color:#fca5a5">×</button>
 </form>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 </div>
 <?php endforeach; ?>
 </div>

 <nav class="_pagination_1pfk7_1" aria-label="Страницы">
 <span class="_info_1pfk7_7">Всего: <?= (int)$cntFiltered ?></span>
 <div class="_pages_1pfk7_2">
 <?php if ($page > 1): ?>
 <a class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21 _iconOnly_wupwn_25" href="/root/admin/inactive<?= e($buildQs(['p'=>$page-1])) ?>" aria-label="Назад">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
 </a>
 <?php else: ?>
 <button type="button" class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21 _iconOnly_wupwn_25" disabled aria-label="Назад">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
 </button>
 <?php endif; ?>

 <?php
 $nums = [];
 for ($i = 1; $i <= $pages; $i++) {
 if ($i === 1 || $i === $pages || abs($i - $page) <= 1) $nums[] = $i;
 }
 $prevN = 0;
 foreach ($nums as $n) {
 if ($prevN && $n - $prevN > 1) echo '<span class="_ellipsis_1pfk7_6">…</span>';
 $cls = '_page_1pfk7_2'.($n === $page ? ' _current_1pfk7_5' : '');
 echo '<a class="'.$cls.'" href="/root/admin/inactive'.e($buildQs(['p'=>$n])).'"'.($n===$page?' aria-current="page"':'').'>'.$n.'</a>';
 $prevN = $n;
 }
 ?>

 <?php if ($page < $pages): ?>
 <a class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21 _iconOnly_wupwn_25" href="/root/admin/inactive<?= e($buildQs(['p'=>$page+1])) ?>" aria-label="Вперёд">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
 </a>
 <?php else: ?>
 <button type="button" class="_btn_wupwn_1 _ghost_wupwn_31 _sm_wupwn_21 _iconOnly_wupwn_25" disabled aria-label="Вперёд">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
 </button>
 <?php endif; ?>
 </div>
 </nav>
 </div>
 <script>
 (function(){
 var btn = document.getElementById('nmInactiveNewBtn');
 var panel = document.getElementById('inactiveCreate');
 if (btn && panel) btn.addEventListener('click', function(){ panel.classList.toggle('is-open'); });
 var search = document.querySelector('#nmInactiveToolbar input[name="q"]');
 if (search) {
 var t = null;
 search.addEventListener('input', function(){
 clearTimeout(t);
 t = setTimeout(function(){ if (search.form) search.form.submit(); }, 450);
 });
 }
 })();
 </script>

 <?php elseif ($section === 'tasks'): ?>
 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_task_board (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 title VARCHAR(200) NOT NULL,
 body TEXT NULL,
 reward VARCHAR(120) NULL,
 reward_type VARCHAR(32) NOT NULL DEFAULT 'azp',
 slots INT NOT NULL DEFAULT 5,
 taken INT NOT NULL DEFAULT 0,
 status VARCHAR(32) NOT NULL DEFAULT 'active',
 author_id INT UNSIGNED NULL,
 author_name VARCHAR(64) NULL,
 expires_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_task_takes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 task_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_task_user (task_id, user_id)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}

 $tab = (string)($_GET['tab'] ?? 'active'); // active|archive|all
 $rewardF = (string)($_GET['reward'] ?? '');
 $statusF = (string)($_GET['st'] ?? '');
 $authorF = (string)($_GET['author'] ?? '');
 $deadlineF = (string)($_GET['dl'] ?? '');
 $viewerId = (int)($viewerId ?? ($_SESSION['user_id'] ?? 0));

 $where = " WHERE 1=1";
 $params = [];
 if ($tab === 'active') { $where .= " AND t.status='active'"; }
 elseif ($tab === 'archive') { $where .= " AND t.status IN ('completed','archived','closed')"; }
 if ($rewardF === 'azp') { $where .= " AND t.reward_type IN ('azp','coins','money','points','баллы')"; }
 elseif ($rewardF === 'days') { $where .= " AND t.reward_type IN ('days','lift','remove')"; }
 elseif ($rewardF === 'special') { $where .= " AND t.reward_type IN ('special','other','trophy')"; }
 if ($authorF !== '') { $where .= " AND t.author_name = ?"; $params[] = $authorF; }
 if ($deadlineF === 'with') { $where .= " AND t.expires_at IS NOT NULL"; }
 elseif ($deadlineF === 'without') { $where .= " AND t.expires_at IS NULL"; }
 elseif ($deadlineF === 'soon') { $where .= " AND t.expires_at IS NOT NULL AND t.expires_at <= DATE_ADD(NOW(), INTERVAL 24 HOUR) AND t.expires_at >= NOW()"; }

 $sql = "SELECT t.* FROM nm_task_board t".$where." ORDER BY t.id DESC LIMIT 100";
 $st = $pdo->prepare($sql);
 $st->execute($params);
 $tasks = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

 $myTaken = [];
 try {
 if ($viewerId > 0) {
 $st2 = $pdo->prepare("SELECT task_id FROM nm_task_takes WHERE user_id=?");
 $st2->execute([$viewerId]);
 foreach ($st2->fetchAll(PDO::FETCH_COLUMN) as $tid) $myTaken[(int)$tid] = true;
 }
 } catch (Throwable $e) {}

 if ($statusF === 'active') {
 $tasks = array_values(array_filter($tasks, fn($t) => (string)$t['status']==='active' && (int)$t['taken'] < (int)$t['slots']));
 } elseif ($statusF === 'done') {
 $tasks = array_values(array_filter($tasks, fn($t) => !empty($myTaken[(int)$t['id']])));
 } elseif ($statusF === 'full') {
 $tasks = array_values(array_filter($tasks, fn($t) => (int)$t['taken'] >= (int)$t['slots']));
 } elseif ($statusF === 'completed') {
 $tasks = array_values(array_filter($tasks, fn($t) => in_array((string)$t['status'], ['completed','archived','closed'], true)));
 }

 $cntActive = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board WHERE status='active'")->fetchColumn();
 $cntArch = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board WHERE status IN ('completed','archived','closed')")->fetchColumn();
 $cntAll = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board")->fetchColumn();
 $cntExec = 0;
 try { $cntExec = (int)$pdo->query("SELECT COUNT(DISTINCT user_id) FROM nm_task_takes")->fetchColumn(); } catch (Throwable $e) {}
 $cntAzp = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board WHERE status='active' AND reward_type IN ('azp','coins','money','points','баллы')")->fetchColumn();
 $cntDays = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board WHERE status='active' AND reward_type IN ('days','lift','remove')")->fetchColumn();
 $cntSpec = (int)$pdo->query("SELECT COUNT(*) FROM nm_task_board WHERE status='active' AND reward_type IN ('special','other','trophy')")->fetchColumn();

 $authors = $pdo->query("SELECT DISTINCT author_name FROM nm_task_board WHERE author_name IS NOT NULL AND author_name<>'' ORDER BY author_name")->fetchAll(PDO::FETCH_COLUMN) ?: [];
 $canCreate = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 6) || !empty($GLOBALS['nm_admin_full_access']);

 $rewardMeta = static function(string $type, string $reward): array {
 $type = mb_strtolower($type, 'UTF-8');
 $r = mb_strtolower($reward, 'UTF-8');
 if (str_contains($r, 'выговор') || str_contains($r, 'снят') || $type === 'days' || $type === 'lift' || $type === 'remove') {
 return ['#34d399', 'Дни / Снятие', 'days'];
 }
 if (str_contains($r, 'особ') || $type === 'special' || $type === 'trophy' || $type === 'other') {
 return ['#fbbf24', 'Особые', 'special'];
 }
 return ['#38bdf8', 'Баллы / Монеты', 'azp'];
 };
 $fmtLeft = static function(?string $expires): string {
 if (!$expires) return '';
 $ts = strtotime($expires);
 if (!$ts) return '';
 $diff = $ts - time();
 if ($diff <= 0) return 'истекло';
 $d = intdiv($diff, 86400);
 $h = intdiv($diff % 86400, 3600);
 if ($d > 0) return $d.' д '.$h.' ч';
 $m = intdiv($diff % 3600, 60);
 if ($h > 0) return $h.' ч '.$m.' м';
 return $m.' м';
 };
 ?>
 <style>
 ._page_1wyud_5{display:flex;flex-direction:column;gap:18px;width:100%;color:#f4f4f5}
 ._page_1wyud_5 *{box-sizing:border-box}

 ._head_1wyud_10{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap}
 ._titleBlock_1wyud_11{display:flex;gap:14px;align-items:flex-start;min-width:0}
 ._titleIcon_1wyud_12{
 width:48px;height:48px;border-radius:16px;flex:0 0 auto;display:grid;place-items:center;
 background:linear-gradient(145deg,rgba(124,58,237,.22),rgba(124,58,237,.08));
 border:1px solid rgba(167,139,250,.35);color:#c4b5fd;
 box-shadow:0 10px 28px -14px rgba(124,58,237,.55),inset 0 1px 0 rgba(255,255,255,.06)
 }
 ._titleIcon_1wyud_12 svg{width:20px;height:20px}
 ._titleMain_1wyud_16{margin:0;font-size:1.45rem;font-weight:800;letter-spacing:-.025em;color:#fff;line-height:1.15}
 ._summary_1wyud_17{margin:6px 0 0;font-size:13px;color:#a1a1aa;display:flex;flex-wrap:wrap;gap:12px;align-items:center}
 ._summary_1wyud_17 b{color:#fff;font-weight:800}
 ._sumInfo_1wyud_19{display:inline-flex;align-items:center;gap:7px;color:#71717a;font-weight:600}
 ._sumInfo_1wyud_19 i{width:7px;height:7px;border-radius:50%;background:#22c55e;display:inline-block;box-shadow:0 0 0 4px rgba(34,197,94,.16)}
 ._headActions_1wyud_23{display:flex;gap:8px;align-items:center}

 ._btn_wupwn_1{
 display:inline-flex;align-items:center;justify-content:center;gap:8px;
 border-radius:11px;border:1px solid rgba(255,255,255,.1);background:#191a20;
 color:#ececf1;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none;
 transition:background .15s,border-color .15s,transform .1s,box-shadow .15s
 }
 ._btn_wupwn_1:hover{background:#21222a;color:#fff;text-decoration:none}
 ._btn_wupwn_1:active{transform:translateY(1px)}
 ._btn_wupwn_1:disabled{opacity:.4;cursor:not-allowed;transform:none}
 ._sm_wupwn_21{height:34px;padding:0 13px;font-size:12.5px;border-radius:10px}
 ._md_wupwn_22{height:40px;padding:0 16px}
 ._primary_wupwn_29{
 background:linear-gradient(180deg,#8b5cf6,#7c3aed);border-color:transparent;color:#fff;
 box-shadow:0 10px 24px -8px rgba(124,58,237,.6),inset 0 1px 0 rgba(255,255,255,.18)
 }
 ._primary_wupwn_29:hover{background:linear-gradient(180deg,#7c3aed,#6d28d9);color:#fff}
 ._ghost_wupwn_31{background:transparent;border-color:rgba(255,255,255,.1);color:#a1a1aa}
 ._ghost_wupwn_31:hover{background:rgba(255,255,255,.06);color:#fff}
 ._btn_wupwn_1 svg{width:14px;height:14px;flex:0 0 auto}

 ._toolbar_1wyud_36{
 display:flex;flex-wrap:wrap;gap:12px;align-items:center;
 padding:10px;border-radius:16px;
 background:rgba(255,255,255,.025);border:1px solid rgba(255,255,255,.07)
 }
 ._seg_1wyud_37{
 display:inline-flex;flex-wrap:wrap;gap:4px;padding:4px;border-radius:12px;
 background:rgba(0,0,0,.28);border:1px solid rgba(255,255,255,.06)
 }
 a._segBtn_1wyud_38,button._segBtn_1wyud_38{
 height:34px;padding:0 14px;border-radius:9px;border:0;background:transparent;
 color:#a1a1aa;font-size:12.5px;font-weight:700;cursor:pointer;
 display:inline-flex;align-items:center;gap:6px;text-decoration:none;
 transition:background .15s,color .15s
 }
 a._segBtn_1wyud_38 em,button._segBtn_1wyud_38 em{font-style:normal;opacity:.55;font-weight:800}
 a._segBtn_1wyud_38:hover,button._segBtn_1wyud_38:hover{color:#fff;text-decoration:none}
 a._segOn_1wyud_45,button._segOn_1wyud_45{
 background:#7c3aed;color:#fff!important;
 box-shadow:0 6px 16px -6px rgba(124,58,237,.65)
 }
 a._segOn_1wyud_45 em,button._segOn_1wyud_45 em{opacity:.85}

 ._rewardChips_1wyud_47{display:flex;flex-wrap:wrap;gap:8px}
 a._rChip_1wyud_48,button._rChip_1wyud_48{
 display:inline-flex;align-items:center;gap:7px;height:34px;padding:0 12px;border-radius:999px;
 border:1px solid color-mix(in srgb,var(--c,#94a3b8) 38%,transparent);
 background:color-mix(in srgb,var(--c,#94a3b8) 10%,transparent);
 color:color-mix(in srgb,var(--c,#94a3b8) 85%,#fff);
 font-size:12px;font-weight:800;cursor:pointer;text-decoration:none;
 transition:transform .12s,background .15s,box-shadow .15s
 }
 a._rChip_1wyud_48:hover,button._rChip_1wyud_48:hover{
 background:color-mix(in srgb,var(--c,#94a3b8) 16%,transparent);
 box-shadow:0 0 0 1px color-mix(in srgb,var(--c,#94a3b8) 25%,transparent);
 text-decoration:none;transform:translateY(-1px)
 }
 a._rChip_1wyud_48 em,button._rChip_1wyud_48 em{font-style:normal;opacity:.7;font-weight:800}
 a._rChip_1wyud_48 svg,button._rChip_1wyud_48 svg{width:12px;height:12px;opacity:.95}
 a._rChipOn_1wyud,button._rChipOn_1wyud{
 background:color-mix(in srgb,var(--c,#94a3b8) 22%,transparent)!important;
 border-color:color-mix(in srgb,var(--c,#94a3b8) 55%,transparent)!important;
 color:#fff!important;box-shadow:0 8px 20px -10px color-mix(in srgb,var(--c,#94a3b8) 60%,transparent)
 }

 ._toolRight_1wyud_59{display:flex;flex-wrap:wrap;gap:8px;margin-left:auto}
 ._control_1xj5g_1{
 height:34px;padding:0 12px;border-radius:10px;
 border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);
 color:#fff;font-size:12.5px;font-weight:600
 }
 ._control_1xj5g_1:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18)}
 ._select_1xj5g_18{
 -webkit-appearance:none;appearance:none;padding-right:30px;cursor:pointer;
 background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%23a1a1aa' stroke-width='2.5'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
 background-repeat:no-repeat;background-position:right 10px center
 }
 ._fSel_1wyud_60{width:auto;min-width:148px}

 ._grid_1wyud_65{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:14px}
 ._card_1wyud_66{
 display:flex;flex-direction:column;gap:12px;padding:16px 16px 14px 18px;border-radius:18px;
 border:1px solid rgba(255,255,255,.08);
 background:
 linear-gradient(180deg,rgba(255,255,255,.045),rgba(255,255,255,.015)),
 #12131a;
 position:relative;overflow:hidden;
 box-shadow:0 12px 30px -18px rgba(0,0,0,.55);
 transition:border-color .15s,transform .15s,box-shadow .15s
 }
 ._card_1wyud_66:hover{border-color:rgba(255,255,255,.14);transform:translateY(-2px);box-shadow:0 18px 36px -16px rgba(0,0,0,.65)}
 ._card_1wyud_66:before{
 content:"";position:absolute;left:0;top:0;bottom:0;width:3px;
 background:linear-gradient(180deg,var(--reward,#38bdf8),color-mix(in srgb,var(--reward,#38bdf8) 40%,transparent));
 border-radius:3px 0 0 3px
 }

 ._cardHead_1wyud_78{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
 ._reward_1wyud_47{
 display:inline-flex;align-items:center;gap:6px;max-width:70%;
 font-size:12px;font-weight:800;color:var(--reward,#38bdf8)
 }
 ._reward_1wyud_47 span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
 ._reward_1wyud_47 svg{width:12px;height:12px;flex:0 0 auto}
 ._status_1wyud_84{
 display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;
 font-size:11px;font-weight:800;color:var(--st,#4ade80);
 background:color-mix(in srgb,var(--st,#4ade80) 12%,transparent);
 border:1px solid color-mix(in srgb,var(--st,#4ade80) 30%,transparent)
 }
 ._status_1wyud_84 svg{width:11px;height:11px}

 ._title_1wyud_11{margin:0;font-size:15px;font-weight:800;color:#fff;line-height:1.35;letter-spacing:-.01em}
 ._desc_1wyud_87{
 margin:0;font-size:12.5px;color:#a1a1aa;line-height:1.55;
 display:-webkit-box;-webkit-line-clamp:4;-webkit-box-orient:vertical;overflow:hidden;white-space:pre-wrap
 }

 ._progress_1wyud_91{display:flex;flex-direction:column;gap:7px;margin-top:2px}
 ._progressTop_1wyud_92{display:flex;justify-content:space-between;gap:8px;font-size:12px;color:#a1a1aa;font-weight:600}
 ._progressTop_1wyud_92 b{color:#fff}
 ._spots_1wyud_94{color:#71717a;font-weight:700}
 ._track_1wyud_96{display:block;height:7px;border-radius:99px;background:rgba(255,255,255,.07);overflow:hidden}
 ._track_1wyud_96>span{
 display:block;height:100%;width:100%;transform-origin:left center;
 background:linear-gradient(90deg,var(--reward,#38bdf8),color-mix(in srgb,var(--reward,#38bdf8) 55%,#fff));
 border-radius:99px;box-shadow:0 0 12px color-mix(in srgb,var(--reward,#38bdf8) 40%,transparent)
 }

 ._cardFoot_1wyud_103{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-top:2px}
 ._author_1wyud_104{display:inline-flex;align-items:center;gap:8px;font-size:12px;color:#a1a1aa;font-weight:700}
 ._author_1wyud_104 img,._author_1wyud_104>span:first-child{
 width:24px;height:24px;border-radius:50%;object-fit:cover;background:#1c1d23;flex:0 0 auto
 }
 ._deadline_1wyud_106{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;color:#fbbf24;font-weight:800}
 ._deadline_1wyud_106 svg{width:12px;height:12px}

 ._actions_1wyud_110{margin-top:auto;padding-top:2px}
 ._mainBtn_1wyud_112{width:100%}

 /* Modal */
 ._modal_1wyud{position:fixed;inset:0;z-index:1200;display:none;align-items:center;justify-content:center;padding:20px}
 ._modal_1wyud.open{display:flex}
 ._modalBackdrop_1wyud{position:absolute;inset:0;background:rgba(0,0,0,.65);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}
 ._modalCard_1wyud{
 position:relative;width:min(740px,100%);max-height:min(92vh,860px);overflow:auto;border-radius:22px;
 border:1px solid rgba(255,255,255,.12);
 background:linear-gradient(180deg,#1a1b24 0%,#12131a 100%);
 box-shadow:0 40px 100px rgba(0,0,0,.6),0 0 0 1px rgba(124,58,237,.15),0 0 80px -24px rgba(124,58,237,.4)
 }
 ._modalHead_1wyud{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;padding:22px 24px 16px;border-bottom:1px solid rgba(255,255,255,.07)}
 ._modalHead_1wyud h3{margin:0;font-size:1.25rem;font-weight:800;color:#fff;letter-spacing:-.02em}
 ._modalHead_1wyud p{margin:6px 0 0;font-size:13px;color:#a1a1aa;line-height:1.4}
 ._modalClose_1wyud{width:36px;height:36px;border-radius:11px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#a1a1aa;cursor:pointer;display:grid;place-items:center;flex:0 0 auto}
 ._modalClose_1wyud:hover{background:rgba(255,255,255,.08);color:#fff}
 ._modalClose_1wyud svg{width:16px;height:16px}
 ._modalBody_1wyud{padding:18px 24px 8px;display:grid;grid-template-columns:1fr 1fr;gap:14px}
 ._modalBody_1wyud .full{grid-column:1 / -1}
 ._modalBody_1wyud label{display:block;font-size:11px;font-weight:800;color:#a1a1aa;margin-bottom:6px;letter-spacing:.04em;text-transform:uppercase}
 ._modalBody_1wyud input,._modalBody_1wyud textarea,._modalBody_1wyud select{
 width:100%;border-radius:12px;border:1px solid rgba(255,255,255,.11);
 background:rgba(255,255,255,.04);color:#fff;font-size:13.5px;padding:0 14px;min-height:44px
 }
 ._modalBody_1wyud textarea{min-height:120px;padding:12px 14px;resize:vertical;line-height:1.5}
 ._modalBody_1wyud input:focus,._modalBody_1wyud textarea:focus{
 outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.2);background:rgba(255,255,255,.06)
 }
 ._modalFoot_1wyud{display:flex;justify-content:flex-end;gap:10px;padding:16px 24px 22px;border-top:1px solid rgba(255,255,255,.07)}
 ._empty_1wyud{padding:48px 16px;text-align:center;color:#71717a;font-size:13px;border:1px dashed rgba(255,255,255,.1);border-radius:18px;background:rgba(255,255,255,.02)}

 @media(max-width:900px){
 ._toolRight_1wyud_59{margin-left:0;width:100%}
 ._fSel_1wyud_60{flex:1;min-width:0}
 ._modalBody_1wyud{grid-template-columns:1fr}
 ._toolbar_1wyud_36{padding:10px}
 }
 </style>

 <div class="_page_1wyud_5" id="nmTasksPage">
 <header class="_head_1wyud_10">
 <div class="_titleBlock_1wyud_11">
 <span class="_titleIcon_1wyud_12" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
 </span>
 <div>
 <h2 class="_titleMain_1wyud_16">Доска заданий</h2>
 <p class="_summary_1wyud_17">
 <span><b><?= (int)$cntActive ?></b> активных</span>
 <span class="_sumInfo_1wyud_19"><i></i><?= (int)$cntExec ?> исполнителей</span>
 </p>
 </div>
 </div>
 <div class="_headActions_1wyud_23">
 <?php if ($canCreate): ?>
 <button type="button" class="_btn_wupwn_1 _primary_wupwn_29 _md_wupwn_22" id="nmTaskCreateBtn">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
 <span>Создать</span>
 </button>
 <?php endif; ?>
 </div>
 </header>

 <?php if ($canCreate): ?>
 <div class="_modal_1wyud" id="nmTaskCreate" aria-hidden="true">
 <div class="_modalBackdrop_1wyud" data-close="1"></div>
 <div class="_modalCard_1wyud" role="dialog" aria-modal="true" aria-labelledby="nmTaskModalTitle">
 <div class="_modalHead_1wyud">
 <div>
 <h3 id="nmTaskModalTitle">Новое задание</h3>
 <p>Создайте задание для администрации. Укажите награду в баллах и количество мест.</p>
 </div>
 <button type="button" class="_modalClose_1wyud" data-close="1" aria-label="Закрыть">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
 </button>
 </div>
 <form method="post" action="/root/admin/tasks" id="nmTaskCreateForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="task_create" />
 <div class="_modalBody_1wyud">
 <div class="full">
 <label for="task_title">Название</label>
 <input id="task_title" name="task_title" placeholder="Например: помощь на мероприятии" required />
 </div>
 <div class="full">
 <label for="task_body">Описание</label>
 <textarea id="task_body" name="task_body" placeholder="Условия, доказательства, ограничения…"></textarea>
 </div>
 <div>
 <label for="task_reward">Награда</label>
 <input id="task_reward" name="task_reward" placeholder="например: 50 баллов" />
 </div>
 <div>
 <label for="task_slots">Мест</label>
 <input id="task_slots" type="number" name="task_slots" value="5" min="1" />
 </div>
 </div>
 <div class="_modalFoot_1wyud">
 <button type="button" class="_btn_wupwn_1 _ghost_wupwn_31 _md_wupwn_22" data-close="1">Отмена</button>
 <button class="_btn_wupwn_1 _primary_wupwn_29 _md_wupwn_22" type="submit">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14"/><path d="M5 12h14"/></svg>
 <span>Создать задание</span>
 </button>
 </div>
 </form>
 </div>
 </div>
 <?php endif; ?>

 <div class="_toolbar_1wyud_36">
 <div class="_seg_1wyud_37" role="tablist" aria-label="Раздел">
 <a class="_segBtn_1wyud_38<?= $tab==='active'?' _segOn_1wyud_45':'' ?>" href="/root/admin/tasks?tab=active" role="tab" aria-selected="<?= $tab==='active'?'true':'false' ?>">Активные<em><?= (int)$cntActive ?></em></a>
 <a class="_segBtn_1wyud_38<?= $tab==='archive'?' _segOn_1wyud_45':'' ?>" href="/root/admin/tasks?tab=archive" role="tab" aria-selected="<?= $tab==='archive'?'true':'false' ?>">Архив<em><?= (int)$cntArch ?></em></a>
 <a class="_segBtn_1wyud_38<?= $tab==='all'?' _segOn_1wyud_45':'' ?>" href="/root/admin/tasks?tab=all" role="tab" aria-selected="<?= $tab==='all'?'true':'false' ?>">Все<em><?= (int)$cntAll ?></em></a>
 </div>
 <div class="_rewardChips_1wyud_47" role="group" aria-label="Награда">
 <a class="_rChip_1wyud_48<?= $rewardF==='azp'?' _rChipOn_1wyud':'' ?>" style="--c:#38bdf8" href="/root/admin/tasks?tab=<?= e(urlencode($tab)) ?>&reward=<?= $rewardF==='azp'?'': 'azp' ?>">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9z"/><path d="M2 9h20"/><path d="M12 22 8 9l4-6 4 6z"/></svg>
 Баллы / Монеты<em><?= (int)$cntAzp ?></em>
 </a>
 <a class="_rChip_1wyud_48<?= $rewardF==='days'?' _rChipOn_1wyud':'' ?>" style="--c:#34d399" href="/root/admin/tasks?tab=<?= e(urlencode($tab)) ?>&reward=<?= $rewardF==='days'?'': 'days' ?>">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/><path d="m9 16 2 2 4-4"/></svg>
 Дни / Снятие<em><?= (int)$cntDays ?></em>
 </a>
 <a class="_rChip_1wyud_48<?= $rewardF==='special'?' _rChipOn_1wyud':'' ?>" style="--c:#fbbf24" href="/root/admin/tasks?tab=<?= e(urlencode($tab)) ?>&reward=<?= $rewardF==='special'?'': 'special' ?>">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 4h2a2 2 0 0 1 0 4h-2M7 4H5a2 2 0 0 0 0 4h2"/></svg>
 Особые<em><?= (int)$cntSpec ?></em>
 </a>
 </div>
 <form method="get" action="/root/admin/tasks" class="_toolRight_1wyud_59" id="nmTaskFilters">
 <input type="hidden" name="tab" value="<?= e($tab) ?>" />
 <?php if ($rewardF !== ''): ?><input type="hidden" name="reward" value="<?= e($rewardF) ?>" /><?php endif; ?>
 <select class="_control_1xj5g_1 _select_1xj5g_18 _fSel_1wyud_60" name="st" onchange="this.form.submit()">
 <option value="">Все статусы</option>
 <option value="active"<?= $statusF==='active'?' selected':'' ?>>Доступно</option>
 <option value="done"<?= $statusF==='done'?' selected':'' ?>>Выполнено мной</option>
 <option value="full"<?= $statusF==='full'?' selected':'' ?>>Мест нет</option>
 <option value="completed"<?= $statusF==='completed'?' selected':'' ?>>Завершено</option>
 </select>
 <select class="_control_1xj5g_1 _select_1xj5g_18 _fSel_1wyud_60" name="author" onchange="this.form.submit()">
 <option value="">Все авторы</option>
 <?php foreach ($authors as $an): ?>
 <option value="<?= e((string)$an) ?>"<?= $authorF===(string)$an?' selected':'' ?>><?= e((string)$an) ?></option>
 <?php endforeach; ?>
 </select>
 <select class="_control_1xj5g_1 _select_1xj5g_18 _fSel_1wyud_60" name="dl" onchange="this.form.submit()">
 <option value="">Любой срок</option>
 <option value="with"<?= $deadlineF==='with'?' selected':'' ?>>С дедлайном</option>
 <option value="without"<?= $deadlineF==='without'?' selected':'' ?>>Без срока</option>
 <option value="soon"<?= $deadlineF==='soon'?' selected':'' ?>>&lt; 24 часов</option>
 </select>
 </form>
 </div>

 <?php if (!$tasks): ?>
 <div class="_empty_1wyud">Заданий нет</div>
 <?php else: ?>
 <div class="_grid_1wyud_65">
 <?php foreach ($tasks as $i => $tk):
 $slots = max(1, (int)$tk['slots']);
 $taken = max(0, (int)$tk['taken']);
 $free = max(0, $slots - $taken);
 $pct = max(0, min(1, $taken / $slots));
 $reward = (string)($tk['reward'] ?? '');
 $rtype = (string)($tk['reward_type'] ?? 'azp');
 [$rColor, $rTitle, $rKey] = $rewardMeta($rtype, $reward);
 $isMine = !empty($myTaken[(int)$tk['id']]);
 $isActive = (string)$tk['status'] === 'active';
 if ($isMine) { $stColor = '#60a5fa'; $stLabel = 'Выполнено мной'; }
 elseif (!$isActive) { $stColor = '#71717a'; $stLabel = 'Завершено'; }
 elseif ($free <= 0) { $stColor = '#f87171'; $stLabel = 'Мест нет'; }
 else { $stColor = '#4ade80'; $stLabel = 'Доступно'; }
 $author = (string)($tk['author_name'] ?? 'Админ');
 $created = !empty($tk['created_at']) ? date('d.m.Y', strtotime((string)$tk['created_at'])) : '';
 $left = $fmtLeft($tk['expires_at'] ?? null);
 $expTitle = !empty($tk['expires_at']) ? ('До '.date('d.m.Y H:i', strtotime((string)$tk['expires_at']))) : '';
 ?>
 <article class="_card_1wyud_66" style="--reward:<?= e($rColor) ?>;--st:<?= e($stColor) ?>;--i:<?= (int)$i ?>">
 <header class="_cardHead_1wyud_78">
 <span class="_reward_1wyud_47" title="<?= e($rTitle) ?>">
 <?php if ($rKey === 'days'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
 <?php elseif ($rKey === 'special'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4z"/></svg>
 <?php else: ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12l4 6-10 13L2 9z"/><path d="M2 9h20"/></svg>
 <?php endif; ?>
 <span><?= e($reward !== '' ? $reward : $rTitle) ?></span>
 </span>
 <span class="_status_1wyud_84">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
 <?= e($stLabel) ?>
 </span>
 </header>
 <h3 class="_title_1wyud_11"><?= e((string)$tk['title']) ?></h3>
 <p class="_desc_1wyud_87"><?= e((string)($tk['body'] ?? '')) ?></p>
 <div class="_progress_1wyud_91">
 <div class="_progressTop_1wyud_92">
 <span><b><?= (int)$taken ?></b> из <?= (int)$slots ?> выполнили</span>
 <span class="_spots_1wyud_94">свободно <?= (int)$free ?></span>
 </div>
 <span class="_track_1wyud_96" aria-hidden="true"><span style="transform: scaleX(<?= e(number_format($pct, 4, '.', '')) ?>);"></span></span>
 </div>
 <footer class="_cardFoot_1wyud_103">
 <span class="_author_1wyud_104" title="<?= $created !== '' ? e('Создано '.$created) : '' ?>">
 <span style="width:24px;height:24px;border-radius:50%;background:#1c1d23;display:grid;place-items:center;font-size:11px;font-weight:800;color:rgba(255,255,255,.35)"><?= e(mb_strtoupper(mb_substr($author,0,1,'UTF-8'),'UTF-8')) ?></span>
 <span><?= e($author) ?></span>
 </span>
 <?php if ($left !== ''): ?>
 <span class="_deadline_1wyud_106" title="<?= e($expTitle) ?>">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
 <?= e($left) ?>
 </span>
 <?php endif; ?>
 </footer>
 <div class="_actions_1wyud_110">
 <?php if ($isActive && $free > 0 && !$isMine): ?>
 <form method="post" action="/root/admin/tasks">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="task_take" />
 <input type="hidden" name="task_id" value="<?= (int)$tk['id'] ?>" />
 <button class="_btn_wupwn_1 _primary_wupwn_29 _sm_wupwn_21 _mainBtn_1wyud_112" type="submit">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/></svg>
 <span>Выполнить</span>
 </button>
 </form>
 <?php elseif ($isMine): ?>
 <button class="_btn_wupwn_1 _sm_wupwn_21 _mainBtn_1wyud_112" type="button" disabled>Уже выполнено</button>
 <?php else: ?>
 <button class="_btn_wupwn_1 _sm_wupwn_21 _mainBtn_1wyud_112" type="button" disabled><?= $free <= 0 ? 'Мест нет' : 'Недоступно' ?></button>
 <?php endif; ?>
 </div>
 </article>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 </div>
 <script>
 (function(){
 var btn = document.getElementById('nmTaskCreateBtn');
 var modal = document.getElementById('nmTaskCreate');
 if (!modal) return;
 function openM(){ modal.classList.add('open'); modal.setAttribute('aria-hidden','false'); document.body.style.overflow='hidden'; var f=modal.querySelector('#task_title'); if(f) setTimeout(function(){f.focus()},50); }
 function closeM(){ modal.classList.remove('open'); modal.setAttribute('aria-hidden','true'); document.body.style.overflow=''; }
 if (btn) btn.addEventListener('click', openM);
 modal.querySelectorAll('[data-close]').forEach(function(el){ el.addEventListener('click', closeM); });
 document.addEventListener('keydown', function(e){ if(e.key==='Escape' && modal.classList.contains('open')) closeM(); });
 })();
 </script>

 <?php elseif ($section === 'offline_issue'): ?>

 <style id="nm-ui-shared">
 .nm-ui{color:#f5f5f5}
 .nm-ui *{box-sizing:border-box}
 .nm-ui-hero{position:relative;border-radius:22px;padding:20px 22px;overflow:hidden;border:1px solid rgba(124,58,237,.28);background:radial-gradient(900px 280px at 85% 0%,rgba(124,58,237,.18),transparent 55%),radial-gradient(700px 240px at 10% 100%,rgba(99,102,241,.1),transparent 50%),linear-gradient(160deg,#12131a 0%,#0c0d12 100%);box-shadow:0 24px 60px -30px rgba(0,0,0,.75);display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:16px}
 .nm-ui-heroMain{flex:1;min-width:200px}
 .nm-ui-title{margin:0;font-size:1.4rem;font-weight:800;letter-spacing:-.02em;color:#fff}
 .nm-ui-sub{margin:6px 0 0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-ui-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}
 .nm-ui-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:38px;padding:0 14px;border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#c8c8ce;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none}
 .nm-ui-btn:hover:not(:disabled){border-color:rgba(255,255,255,.2);color:#fff;text-decoration:none}
 .nm-ui-btn:disabled{opacity:.45;cursor:not-allowed}
 .nm-ui-btn.primary{background:linear-gradient(180deg,#8b5cf6,#7c3aed);border-color:transparent;color:#fff;box-shadow:0 8px 20px -8px rgba(124,58,237,.55)}
 .nm-ui-btn.sm{height:32px;padding:0 12px;font-size:12.5px}
 .nm-ui-btn.danger{color:#fca5a5;border-color:rgba(239,68,68,.3);background:rgba(239,68,68,.1)}
 .nm-ui-btn.success{color:#86efac;border-color:rgba(34,197,94,.3);background:rgba(34,197,94,.1)}
 .nm-ui-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
 .nm-ui-chip{display:inline-flex;align-items:center;gap:6px;height:32px;padding:0 12px;border-radius:999px;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.7);font-size:12.5px;font-weight:700;text-decoration:none}
 .nm-ui-chip.on,.nm-ui-chip:hover{border-color:rgba(124,58,237,.4);background:rgba(124,58,237,.14);color:#fff;text-decoration:none}
 .nm-ui-chip em{font-style:normal;opacity:.65}
 .nm-ui-panel{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;margin-bottom:14px}
 .nm-ui-panel h3{margin:0 0 10px;font-size:14px;font-weight:800;color:#fff}
 .nm-ui-grid{display:grid;gap:12px}
 .nm-ui-grid-2{grid-template-columns:1fr 1fr}
 .nm-ui-grid-3{grid-template-columns:repeat(3,minmax(0,1fr))}
 .nm-ui-field label{display:block;font-size:11.5px;font-weight:700;color:rgba(255,255,255,.5);margin-bottom:5px}
 .nm-ui-input,.nm-ui-select,.nm-ui-textarea{width:100%;height:38px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px}
 .nm-ui-textarea{height:auto;min-height:90px;padding:10px 12px;resize:vertical;line-height:1.45}
 .nm-ui-input:focus,.nm-ui-select:focus,.nm-ui-textarea:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18)}
 .nm-ui-table{width:100%;border-collapse:collapse}
 .nm-ui-table th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#71717a;padding:10px 12px;border-bottom:1px solid rgba(255,255,255,.06)}
 .nm-ui-table td{padding:12px;border-top:1px solid rgba(255,255,255,.04);font-size:13px;vertical-align:middle}
 .nm-ui-table tr:hover td{background:rgba(255,255,255,.02)}
 .nm-ui-empty{padding:36px;text-align:center;color:rgba(255,255,255,.4);font-size:13px}
 .nm-ui-card{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;display:flex;flex-direction:column;gap:10px}
 .nm-ui-stat{font-size:22px;font-weight:800;color:#fff}
 .nm-ui-muted{color:rgba(255,255,255,.5);font-size:12.5px}
 @media(max-width:900px){.nm-ui-grid-2,.nm-ui-grid-3{grid-template-columns:1fr}}
 </style>

 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_offline_forms (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 title VARCHAR(200) NOT NULL,
 body TEXT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}
 $canList = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 4) || !empty($GLOBALS['nm_admin_full_access']);
 $forms = [];
 if ($canList) {
 $forms = $pdo->query("SELECT f.*, u.username FROM nm_offline_forms f LEFT JOIN users u ON u.id=f.user_id ORDER BY f.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: [];
 }
 $pend = 0; $done = 0;
 try {
 $pend = (int)$pdo->query("SELECT COUNT(*) FROM nm_offline_forms WHERE status='pending'")->fetchColumn();
 $done = (int)$pdo->query("SELECT COUNT(*) FROM nm_offline_forms WHERE status='approved'")->fetchColumn();
 } catch (Throwable $e) {}
 ?>
 <div class="nm-ui">
 <section class="nm-ui-hero">
 <div class="nm-ui-heroMain">
 <h2 class="nm-ui-title">Оффлайн выдача</h2>
 <p class="nm-ui-sub"><?= (int)$pend ?> ожидают · выдано: <?= (int)$done ?></p>
 </div>
 <div class="nm-ui-actions">
 <button class="nm-ui-btn primary" type="button" id="nmOffCreateBtn">+ Создать форму</button>
 </div>
 </section>
 <div class="nm-ui-chips">
 <span class="nm-ui-chip on">Ожидают <em><?= (int)$pend ?></em></span>
 <span class="nm-ui-chip">Выдано <em><?= (int)$done ?></em></span>
 </div>
 <div class="nm-ui-panel" id="offForm" style="display:none">
 <h3>Новая форма</h3>
 <form method="post" action="/root/admin/offline_issue" class="nm-ui-grid" style="gap:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="offline_form" />
 <div class="nm-ui-field"><label>Что выдать</label><input class="nm-ui-input" name="form_title" required /></div>
 <div class="nm-ui-field"><label>Детали</label><textarea class="nm-ui-textarea" name="form_body" placeholder="Кому / сколько / детали"></textarea></div>
 <button class="nm-ui-btn primary" type="submit">Отправить форму</button>
 </form>
 </div>
 <?php if (!$canList): ?>
 <div class="nm-ui-empty">Список доступен с 4 уровня. Вы можете создать форму - её выдаст старшая администрация.</div>
 <?php else: ?>
 <div class="nm-ui-panel" style="padding:0;overflow:hidden">
 <table class="nm-ui-table">
 <thead><tr><th>#</th><th>Автор</th><th>Форма</th><th>Статус</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($forms as $f):
 $st=(string)$f['status'];
 $stLab=match($st){'approved'=>'Выдано','rejected'=>'Отклонено',default=>'Ожидает'};
 $stCol=match($st){'approved'=>'#4ade80','rejected'=>'#f87171',default=>'#fbbf24'};
 ?>
 <tr>
 <td><?= (int)$f['id'] ?></td>
 <td><?= e((string)($f['username']??'')) ?></td>
 <td><strong style="color:#fff"><?= e((string)$f['title']) ?></strong><div class="nm-ui-muted"><?= e((string)($f['body']??'')) ?></div></td>
 <td><span style="color:<?= e($stCol) ?>;font-weight:800;font-size:12px"><?= e($stLab) ?></span></td>
 <td>
 <?php if ($st==='pending'): ?>
 <form method="post" style="display:flex;gap:6px;margin:0">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="offline_review" />
 <input type="hidden" name="form_id" value="<?= (int)$f['id'] ?>" />
 <button class="nm-ui-btn success sm" name="form_status" value="approved" type="submit">Выдать</button>
 <button class="nm-ui-btn danger sm" name="form_status" value="rejected" type="submit">Отклон.</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 <?php if(!$forms): ?><tr><td colspan="5"><div class="nm-ui-empty">Форм нет</div></td></tr><?php endif; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>
 </div>
 <script>(function(){var b=document.getElementById('nmOffCreateBtn'),p=document.getElementById('offForm');if(b&&p)b.onclick=function(){p.style.display=p.style.display==='none'?'block':'none'};})();</script>

 <?php elseif ($section === 'rep_exchange'): ?>

 <style>
 .nm-ui{color:#f5f5f5}.nm-ui *{box-sizing:border-box}
 .nm-ui-hero{position:relative;border-radius:22px;padding:20px 22px;overflow:hidden;border:1px solid rgba(124,58,237,.28);background:radial-gradient(900px 280px at 85% 0%,rgba(124,58,237,.18),transparent 55%),linear-gradient(160deg,#12131a 0%,#0c0d12 100%);box-shadow:0 24px 60px -30px rgba(0,0,0,.75);display:flex;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:16px}
 .nm-ui-heroMain{flex:1;min-width:200px}
 .nm-ui-title{margin:0;font-size:1.4rem;font-weight:800;letter-spacing:-.02em;color:#fff}
 .nm-ui-sub{margin:6px 0 0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-ui-actions{display:flex;gap:8px;flex-wrap:wrap}
 .nm-ui-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:38px;padding:0 14px;border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#c8c8ce;font-weight:700;font-size:13px;cursor:pointer;text-decoration:none}
 .nm-ui-btn:hover:not(:disabled){border-color:rgba(255,255,255,.2);color:#fff;text-decoration:none}
 .nm-ui-btn:disabled{opacity:.45;cursor:not-allowed}
 .nm-ui-btn.primary{background:linear-gradient(180deg,#8b5cf6,#7c3aed);border-color:transparent;color:#fff;box-shadow:0 8px 20px -8px rgba(124,58,237,.55)}
 .nm-ui-btn.sm{height:32px;padding:0 12px;font-size:12.5px}
 .nm-ui-btn.success{color:#86efac;border-color:rgba(34,197,94,.3);background:rgba(34,197,94,.1)}
 .nm-ui-btn.danger{color:#fca5a5;border-color:rgba(239,68,68,.3);background:rgba(239,68,68,.1)}
 .nm-ui-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
 .nm-ui-chip{display:inline-flex;align-items:center;gap:6px;height:32px;padding:0 12px;border-radius:999px;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.75);font-size:12.5px;font-weight:700}
 .nm-ui-panel{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;margin-bottom:14px}
 .nm-ui-panel h3{margin:0 0 12px;font-size:14px;font-weight:800;color:#fff}
 .nm-ui-grid{display:grid;gap:12px}
 .nm-ui-grid-2{grid-template-columns:1.2fr .8fr}
 .nm-ui-field label{display:block;font-size:11.5px;font-weight:700;color:rgba(255,255,255,.5);margin-bottom:5px}
 .nm-ui-input,.nm-ui-select{width:100%;height:38px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px}
 .nm-ui-input:focus,.nm-ui-select:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18)}
 .nm-ui-table{width:100%;border-collapse:collapse}
 .nm-ui-table th{text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#71717a;padding:10px 12px;border-bottom:1px solid rgba(255,255,255,.06)}
 .nm-ui-table td{padding:12px;border-top:1px solid rgba(255,255,255,.04);font-size:13px;vertical-align:middle}
 .nm-ui-empty{padding:28px;text-align:center;color:rgba(255,255,255,.4);font-size:13px}
 .nm-ui-muted{color:rgba(255,255,255,.5);font-size:12.5px}
 .nm-ui-list{display:flex;flex-direction:column;gap:8px}
 .nm-ui-row{padding:12px 14px;border-radius:12px;border:1px solid rgba(255,255,255,.06);background:rgba(255,255,255,.02)}
 @media(max-width:900px){.nm-ui-grid-2{grid-template-columns:1fr}}
 </style>

 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_rep_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 amount INT NOT NULL,
 target_type VARCHAR(16) NOT NULL,
 target_qty INT NOT NULL DEFAULT 0,
 proof_url VARCHAR(512) NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 note VARCHAR(255) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}
 $myApps = $pdo->prepare("SELECT * FROM nm_rep_apps WHERE user_id=? ORDER BY id DESC LIMIT 50");
 $myApps->execute([(int)$viewerId]);
 $myApps = $myApps->fetchAll(PDO::FETCH_ASSOC) ?: [];
 $cnt = count($myApps);
 $canReview = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 6) || !empty($GLOBALS['nm_admin_full_access']);
 $allApps = $canReview ? ($pdo->query("SELECT a.*, u.username FROM nm_rep_apps a LEFT JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
 ?>
 <div class="nm-ui">
 <section class="nm-ui-hero">
 <div class="nm-ui-heroMain">
 <h2 class="nm-ui-title">Обмен репутации</h2>
 <p class="nm-ui-sub"><?= (int)$cnt ?> ваших заявок</p>
 </div>
 </section>
 <div class="nm-ui-chips">
 <span class="nm-ui-chip" style="color:#93c5fd;border-color:rgba(96,165,250,.35)">10 REP → 1 AZ</span>
 <span class="nm-ui-chip" style="color:#fbbf24;border-color:rgba(251,191,36,.35)">30 REP → 1 балл</span>
 <span class="nm-ui-chip" style="color:#f9a8d4;border-color:rgba(244,114,182,.35)">4000 REP → Скин</span>
 </div>
 <div class="nm-ui-grid nm-ui-grid-2">
 <div class="nm-ui-panel">
 <h3>Новая заявка</h3>
 <form method="post" action="/root/admin/rep_exchange" class="nm-ui-grid" style="gap:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="rep_create" />
 <div class="nm-ui-field"><label>Сумма REP</label><input class="nm-ui-input" type="number" name="amount" min="1" required /></div>
 <div class="nm-ui-field"><label>На что</label>
 <select class="nm-ui-select" name="target_type">
 <option value="az">AZ</option>
 <option value="points">Баллы</option>
 <option value="skin">Скин</option>
 </select>
 </div>
 <div class="nm-ui-field"><label>Количество</label><input class="nm-ui-input" type="number" name="target_qty" min="1" value="1" required /></div>
 <div class="nm-ui-field"><label>Доказательство (URL)</label><input class="nm-ui-input" name="proof_url" placeholder="https://" /></div>
 <button class="nm-ui-btn primary" type="submit">Отправить</button>
 </form>
 </div>
 <div class="nm-ui-panel">
 <h3>Мои заявки</h3>
 <div class="nm-ui-list">
 <?php if(!$myApps): ?><div class="nm-ui-empty">Заявок нет</div><?php endif; ?>
 <?php foreach ($myApps as $a): ?>
 <div class="nm-ui-row">
 <strong style="color:#fff"><?= (int)$a['amount'] ?> REP → <?= (int)$a['target_qty'] ?> <?= e(strtoupper((string)$a['target_type'])) ?></strong>
 <div class="nm-ui-muted"><?= e((string)$a['status']) ?> · <?= e((string)$a['created_at']) ?></div>
 </div>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 <?php if ($canReview && $allApps): ?>
 <div class="nm-ui-panel" style="padding:0;overflow:hidden">
 <div style="padding:16px 16px 0"><h3 style="margin:0">Модерация заявок (6+)</h3></div>
 <table class="nm-ui-table">
 <thead><tr><th>#</th><th>Кто</th><th>Обмен</th><th>Док.</th><th>Статус</th><th></th></tr></thead>
 <tbody>
 <?php foreach ($allApps as $a): ?>
 <tr>
 <td><?= (int)$a['id'] ?></td>
 <td><?= e((string)($a['username']??'')) ?></td>
 <td><?= (int)$a['amount'] ?> → <?= (int)$a['target_qty'] ?> <?= e((string)$a['target_type']) ?></td>
 <td><?php if(!empty($a['proof_url'])): ?><a href="<?= e((string)$a['proof_url']) ?>" target="_blank" style="color:#93c5fd">ссылка</a><?php endif; ?></td>
 <td><?= e((string)$a['status']) ?></td>
 <td>
 <?php if ($a['status']==='pending'): ?>
 <form method="post" style="display:flex;gap:6px;margin:0">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="rep_review" />
 <input type="hidden" name="app_id" value="<?= (int)$a['id'] ?>" />
 <button class="nm-ui-btn success sm" name="app_status" value="approved" type="submit">OK</button>
 <button class="nm-ui-btn danger sm" name="app_status" value="rejected" type="submit">×</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table>
 </div>
 <?php endif; ?>
 </div>

 <?php elseif ($section === 'points_exchange'): ?>
 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_points_apps (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 kind VARCHAR(32) NOT NULL,
 cost INT NOT NULL DEFAULT 0,
 meta JSON NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'pending',
 reviewer_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 try { $pdo->exec("ALTER TABLE users ADD COLUMN points INT NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
 } catch (Throwable $e) {}

 $uidSelf = (int)$viewerId;
 $st = $pdo->prepare("SELECT points FROM users WHERE id=?");
 $st->execute([$uidSelf]);
 $myPoints = (int)$st->fetchColumn();

 $warns = 0; $reps = 0; $complaints = 0;
 if (function_exists('nm_discipline_state')) {
 $ds = nm_discipline_state($pdo, $uidSelf);
 $warns = (int)($ds['warn_streak'] ?? $ds['warnings'] ?? 0);
 $reps = (int)($ds['reprimand_count'] ?? $ds['reprimands'] ?? 0);
 $complaints = (int)($ds['complaint_count'] ?? $ds['complaints'] ?? 0);
 }

 $tab = (string)($_GET['tab'] ?? 'shop');
 $myApps = [];
 try {
 $stA = $pdo->prepare("SELECT * FROM nm_points_apps WHERE user_id=? ORDER BY id DESC LIMIT 50");
 $stA->execute([$uidSelf]);
 $myApps = $stA->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) {}
 $appsCnt = count($myApps);

 $priceRep = 1500; $priceWarn = 1000; $priceComp = 500; $priceDay = 500;
 $daysAfford = $priceDay > 0 ? intdiv(max(0, $myPoints), $priceDay) : 0;
 $today = date('Y-m-d');
 $ringPct = min(100, (int)round(($myPoints / max(1, $priceRep)) * 100));
 ?>
 <style>
 .nm-pe{--pe-accent:#fbbf24;color:#f5f5f5}
 .nm-pe *{box-sizing:border-box}
 .nm-pe-hero{position:relative;border-radius:22px;padding:22px;overflow:hidden;border:1px solid rgba(251,191,36,.28);background:radial-gradient(900px 280px at 85% 0%,rgba(251,191,36,.18),transparent 55%),radial-gradient(700px 240px at 10% 100%,rgba(124,58,237,.12),transparent 50%),linear-gradient(160deg,#12131a 0%,#0c0d12 100%);box-shadow:0 24px 60px -30px rgba(0,0,0,.75);display:flex;gap:18px;align-items:center;flex-wrap:wrap;margin-bottom:16px}
 .nm-pe-heroMain{flex:1;min-width:200px}
 .nm-pe-title{margin:0;font-size:1.45rem;font-weight:800;letter-spacing:-.02em;color:#fff}
 .nm-pe-sub{margin:6px 0 0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-pe-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:12px}
 .nm-pe-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;font-size:11px;font-weight:700;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.78);text-decoration:none}
 .nm-pe-chip:hover{color:#fff;text-decoration:none;border-color:rgba(255,255,255,.2)}
 .nm-pe-chip.on{color:#fde68a;border-color:rgba(251,191,36,.4);background:rgba(251,191,36,.12)}
 .nm-pe-chip em{font-style:normal;opacity:.7}
 .nm-pe-wallet{margin-left:auto;display:flex;align-items:center;gap:14px}
 .nm-pe-walletBox{text-align:right}
 .nm-pe-walletBox b{display:block;font-size:28px;font-weight:800;color:#fbbf24;line-height:1}
 .nm-pe-walletBox small{font-size:12px;color:rgba(255,255,255,.5)}
 .nm-pe-ring{width:92px;height:92px;position:relative;flex:0 0 auto}
 .nm-pe-ring svg{width:92px;height:92px;transform:rotate(-90deg);display:block}
 .nm-pe-ring .track{fill:none;stroke:rgba(255,255,255,.08);stroke-width:8}
 .nm-pe-ring .bar{fill:none;stroke:#fbbf24;stroke-width:8;stroke-linecap:round}
 .nm-pe-ringTxt{position:absolute;inset:0;display:grid;place-items:center;font-size:13px;font-weight:800;color:#fff;pointer-events:none}
 .nm-pe-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:14px}
 .nm-pe-panel{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;display:flex;flex-direction:column;gap:12px;position:relative;overflow:hidden}
 .nm-pe-panel:before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--c,#94a3b8)}
 .nm-pe-panel.off{opacity:.7}
 .nm-pe-panelHead{display:flex;align-items:center;justify-content:space-between;gap:8px}
 .nm-pe-ico{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:color-mix(in srgb,var(--c,#94a3b8) 14%,transparent);border:1px solid color-mix(in srgb,var(--c,#94a3b8) 28%,transparent);color:var(--c,#94a3b8)}
 .nm-pe-ico svg{width:16px;height:16px}
 .nm-pe-have{font-size:11.5px;font-weight:800;padding:4px 9px;border-radius:999px;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.75)}
 .nm-pe-panel h4{margin:0;font-size:15px;font-weight:800;color:#fff}
 .nm-pe-price{margin:0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-pe-price b{font-size:22px;font-weight:800;color:#fff;margin-right:4px}
 .nm-pe-meter{height:6px;border-radius:99px;background:rgba(255,255,255,.07);overflow:hidden}
 .nm-pe-meter>i{display:block;height:100%;width:100%;transform-origin:left;background:linear-gradient(90deg,var(--c,#94a3b8),color-mix(in srgb,var(--c,#94a3b8) 45%,#fff));border-radius:99px}
 .nm-pe-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;width:100%;height:38px;border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#c8c8ce;font-weight:700;font-size:13px;cursor:pointer}
 .nm-pe-btn:hover:not(:disabled){border-color:rgba(255,255,255,.2);color:#fff}
 .nm-pe-btn:disabled{opacity:.45;cursor:not-allowed}
 .nm-pe-btn.primary{background:linear-gradient(180deg,#8b5cf6,#7c3aed);border-color:transparent;color:#fff;box-shadow:0 8px 20px -8px rgba(124,58,237,.55)}
 .nm-pe-btn.primary:hover:not(:disabled){filter:brightness(1.05)}
 .nm-pe-section{margin:6px 0 10px}
 .nm-pe-section h3{margin:0 0 4px;font-size:15px;font-weight:800;color:#fff}
 .nm-pe-section p{margin:0;font-size:12.5px;color:rgba(255,255,255,.45)}
 .nm-pe-inact{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;position:relative;overflow:hidden}
 .nm-pe-inact:before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:#a78bfa}
 .nm-pe-inactTop{display:flex;align-items:center;gap:12px;margin-bottom:14px}
 .nm-pe-inactTop h4{margin:0 0 3px;font-size:15px;font-weight:800;color:#fff}
 .nm-pe-inactTop p{margin:0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-pe-inactTop p b{color:#fff}
 .nm-pe-presets{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:12px}
 .nm-pe-preset{height:32px;padding:0 12px;border-radius:999px;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.7);font-size:12px;font-weight:700;cursor:pointer}
 .nm-pe-preset:hover,.nm-pe-preset.on{border-color:rgba(167,139,250,.45);background:rgba(167,139,250,.14);color:#fff}
 .nm-pe-dates{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px}
 .nm-pe-field label{display:block;font-size:11.5px;font-weight:700;color:rgba(255,255,255,.5);margin-bottom:5px}
 .nm-pe-field input{width:100%;height:38px;padding:0 12px;border-radius:10px;border:1px solid rgba(255,255,255,.11);background:rgba(255,255,255,.04);color:#fff;font-size:13px}
 .nm-pe-field input:focus{outline:none;border-color:#7c3aed;box-shadow:0 0 0 3px rgba(124,58,237,.18)}
 .nm-pe-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
 .nm-pe-calc{margin:0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-pe-calc b{color:#fff}
 .nm-pe-cases{display:flex;align-items:center;gap:12px;padding:14px 16px;border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);text-decoration:none;color:inherit;margin-top:14px}
 .nm-pe-cases:hover{border-color:rgba(255,255,255,.14);text-decoration:none}
 .nm-pe-casesIco{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;background:rgba(124,58,237,.14);border:1px solid rgba(124,58,237,.28);color:#c4b5fd;flex:0 0 auto}
 .nm-pe-casesIco svg{width:16px;height:16px}
 .nm-pe-casesTxt{flex:1;min-width:0}
 .nm-pe-casesTxt strong{display:block;font-size:14px;color:#fff}
 .nm-pe-casesTxt small{font-size:12px;color:rgba(255,255,255,.45)}
 .nm-pe-apps{display:flex;flex-direction:column;gap:8px}
 .nm-pe-app{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03)}
 .nm-pe-app strong{color:#fff;font-size:13.5px}
 .nm-pe-app small{color:rgba(255,255,255,.45);font-size:12px}
 .nm-pe-st{font-size:11.5px;font-weight:800;padding:4px 10px;border-radius:999px}
 .nm-pe-empty{padding:40px;text-align:center;color:rgba(255,255,255,.4);border:1px dashed rgba(255,255,255,.1);border-radius:16px;font-size:13px}
 @media(max-width:900px){.nm-pe-grid{grid-template-columns:1fr}.nm-pe-dates{grid-template-columns:1fr}.nm-pe-wallet{margin-left:0;width:100%;justify-content:space-between}}
 </style>

 <div class="nm-pe">
 <section class="nm-pe-hero">
 <div class="nm-pe-heroMain">
 <h2 class="nm-pe-title">Обмен баллов</h2>
 <p class="nm-pe-sub">Баллы → снятие наказаний и неактив</p>
 <div class="nm-pe-chips">
 <a class="nm-pe-chip<?= $tab==='shop'?' on':'' ?>" href="/root/admin/points_exchange?tab=shop">Обмен</a>
 <a class="nm-pe-chip<?= $tab==='apps'?' on':'' ?>" href="/root/admin/points_exchange?tab=apps">Мои заявки<em><?= (int)$appsCnt ?></em></a>
 </div>
 </div>
 <div class="nm-pe-wallet">
 <div class="nm-pe-walletBox">
 <b><?= (int)$myPoints ?></b>
 <small>баллов доступно</small>
 </div>
 <div class="nm-pe-ring" aria-hidden="true">
 <?php
 $R=42; $C=2*M_PI*$R; $off=$C*(1-min(1,max(0,$ringPct/100)));
 ?>
 <svg viewBox="0 0 100 100">
 <circle class="track" cx="50" cy="50" r="<?= $R ?>"></circle>
 <circle class="bar" cx="50" cy="50" r="<?= $R ?>" stroke-dasharray="<?= e(number_format($C,2,'.','')) ?>" stroke-dashoffset="<?= e(number_format($off,2,'.','')) ?>"></circle>
 </svg>
 <div class="nm-pe-ringTxt"><?= (int)$ringPct ?>%</div>
 </div>
 </div>
 </section>

 <?php if ($tab === 'apps'): ?>
 <?php if (!$myApps): ?>
 <div class="nm-pe-empty">Заявок пока нет</div>
 <?php else: ?>
 <div class="nm-pe-apps">
 <?php foreach ($myApps as $ap):
 $k=(string)($ap['kind']??'');
 $lab=match($k){'reprimand'=>'Снятие выговора','warn'=>'Снятие предупреждения','complaint'=>'Снятие жалобы','inactive'=>'Неактив',default=>$k};
 $stt=(string)($ap['status']??'pending');
 $stColor=match($stt){'approved'=>'#4ade80','rejected'=>'#f87171',default=>'#fbbf24'};
 $stLab=match($stt){'approved'=>'Одобрено','rejected'=>'Отклонено',default=>'Ожидает'};
 ?>
 <div class="nm-pe-app">
 <div>
 <strong><?= e($lab) ?></strong>
 <div><small><?= (int)($ap['cost']??0) ?> баллов · <?= e(date('d.m.Y H:i', strtotime((string)$ap['created_at']))) ?></small></div>
 </div>
 <span class="nm-pe-st" style="color:<?= e($stColor) ?>;border:1px solid color-mix(in srgb,<?= e($stColor) ?> 35%,transparent);background:color-mix(in srgb,<?= e($stColor) ?> 12%,transparent)"><?= e($stLab) ?></span>
 </div>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 <?php else: ?>
 <div class="nm-pe-section">
 <h3>Снятие наказаний</h3>
 <p>Одно наказание за заявку · решение принимает руководство</p>
 </div>
 <div class="nm-pe-grid">
 <?php
 $offers=[
 ['reprimand','Выговор',$priceRep,$reps,'#f87171','gavel'],
 ['warn','Предупреждение',$priceWarn,$warns,'#fbbf24','warn'],
 ['complaint','Жалоба',$priceComp,$complaints,'#60a5fa','flag'],
 ];
 foreach ($offers as $i=>[$kind,$lab,$cost,$have,$color,$icon]):
 $can=$have>0 && $myPoints>=$cost;
 $ratio=$cost>0?min(1,$myPoints/$cost):0;
 ?>
 <article class="nm-pe-panel<?= $can?'':' off' ?>" style="--c:<?= e($color) ?>">
 <div class="nm-pe-panelHead">
 <span class="nm-pe-ico" style="--c:<?= e($color) ?>">
 <?php if ($icon==='gavel'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m14 13-7.5 7.5c-.83.83-2.17.83-3 0a2.12 2.12 0 0 1 0-3L11 10"/><path d="m16 16 6-6"/><path d="m8 8 6-6"/><path d="m9 7 8 8"/><path d="m21 11-8-8"/></svg>
 <?php elseif ($icon==='warn'): ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>
 <?php else: ?>
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" x2="4" y1="22" y2="15"/></svg>
 <?php endif; ?>
 </span>
 <span class="nm-pe-have"><?= $have>0?(int)$have:'Нет' ?></span>
 </div>
 <div>
 <h4><?= e($lab) ?></h4>
 <p class="nm-pe-price"><b><?= e(number_format($cost,0,'',' ')) ?></b> баллов</p>
 </div>
 <div class="nm-pe-meter" aria-hidden="true"><i style="transform:scaleX(<?= e(number_format($ratio,6,'.','')) ?>)"></i></div>
 <?php if ($can): ?>
 <form method="post" action="/root/admin/points_exchange">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="points_sanction" />
 <input type="hidden" name="points_kind" value="<?= e($kind) ?>" />
 <button class="nm-pe-btn primary" type="submit">Снять</button>
 </form>
 <?php else: ?>
 <button class="nm-pe-btn" type="button" disabled><?= $have>0?'Не хватает баллов':'Нечего снимать' ?></button>
 <?php endif; ?>
 </article>
 <?php endforeach; ?>
 </div>

 <div class="nm-pe-section">
 <h3>Неактив</h3>
 <p>Выдаётся автоматически после одобрения</p>
 </div>
 <section class="nm-pe-inact">
 <div class="nm-pe-inactTop">
 <span class="nm-pe-ico" style="--c:#a78bfa">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>
 </span>
 <div>
 <h4>Неактив за баллы</h4>
 <p><b><?= (int)$priceDay ?></b> баллов за день · хватит на <?= (int)$daysAfford ?> <?= $daysAfford===1?'день':(($daysAfford>=2&&$daysAfford<=4)?'дня':'дней') ?></p>
 </div>
 </div>
 <form method="post" action="/root/admin/points_exchange" id="nmPointsInactForm">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_app_action" value="points_inactive" />
 <div class="nm-pe-presets">
 <button type="button" class="nm-pe-preset" data-days="1">1 день</button>
 <button type="button" class="nm-pe-preset" data-days="3">3 дня</button>
 <button type="button" class="nm-pe-preset" data-days="7">7 дней</button>
 <button type="button" class="nm-pe-preset" data-days="14">14 дней</button>
 </div>
 <div class="nm-pe-dates">
 <div class="nm-pe-field">
 <label for="nm_pe_from">С</label>
 <input type="date" id="nm_pe_from" name="date_from" min="<?= e($today) ?>" value="<?= e($today) ?>" required />
 </div>
 <div class="nm-pe-field">
 <label for="nm_pe_to">По</label>
 <input type="date" id="nm_pe_to" name="date_to" min="<?= e($today) ?>" value="" required />
 </div>
 </div>
 <div class="nm-pe-foot">
 <p class="nm-pe-calc" id="nmPeCalc">Выберите период - стоимость посчитается сразу</p>
 <button type="submit" id="nmPeSubmit" class="nm-pe-btn primary" disabled style="width:auto;padding:0 16px">Отправить</button>
 </div>
 </form>
 </section>

 <a class="nm-pe-cases" href="/cases">
 <span class="nm-pe-casesIco" aria-hidden="true">
 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg>
 </span>
 <span class="nm-pe-casesTxt">
 <strong>Кейсы</strong>
 <small>Баллы также можно потратить на открытие кейсов</small>
 </span>
 </a>
 <?php endif; ?>
 </div>
 <script>
 (function(){
 var priceDay=<?= (int)$priceDay ?>, myPoints=<?= (int)$myPoints ?>;
 var from=document.getElementById('nm_pe_from'), to=document.getElementById('nm_pe_to');
 var calc=document.getElementById('nmPeCalc'), submit=document.getElementById('nmPeSubmit');
 if(!from||!to) return;
 function daysBetween(a,b){if(!a||!b)return 0;var d1=new Date(a+'T00:00:00'),d2=new Date(b+'T00:00:00');var d=Math.round((d2-d1)/86400000)+1;return d>0?d:0}
 function refresh(){
 var d=daysBetween(from.value,to.value);
 if(!to.value||d<=0){calc.textContent='Выберите период - стоимость посчитается сразу';submit.disabled=true;return}
 var cost=d*priceDay;
 calc.innerHTML='Период: <b>'+d+'</b> дн. · стоимость <b>'+cost.toLocaleString('ru-RU')+'</b> баллов';
 submit.disabled=cost>myPoints||cost<=0;
 if(cost>myPoints) calc.innerHTML+=' · <span style="color:#f87171">не хватает</span>';
 }
 from.addEventListener('change',refresh); to.addEventListener('change',refresh);
 document.querySelectorAll('.nm-pe-preset').forEach(function(btn){
 btn.addEventListener('click',function(){
 var days=parseInt(btn.getAttribute('data-days')||'1',10);
 var start=from.value||'<?= e($today) ?>'; from.value=start;
 var dt=new Date(start+'T00:00:00'); dt.setDate(dt.getDate()+days-1);
 var m=('0'+(dt.getMonth()+1)).slice(-2), day=('0'+dt.getDate()).slice(-2);
 to.value=dt.getFullYear()+'-'+m+'-'+day;
 document.querySelectorAll('.nm-pe-preset').forEach(function(b){b.classList.remove('on')});
 btn.classList.add('on'); refresh();
 });
 });
 refresh();
 })();
 </script>

 <?php elseif ($section === 'seniority'): ?>

 <style>
 .nm-ui{color:#f5f5f5}.nm-ui *{box-sizing:border-box}
 .nm-ui-hero{border-radius:22px;padding:20px 22px;overflow:hidden;border:1px solid rgba(124,58,237,.28);background:radial-gradient(900px 280px at 85% 0%,rgba(124,58,237,.18),transparent 55%),linear-gradient(160deg,#12131a 0%,#0c0d12 100%);box-shadow:0 24px 60px -30px rgba(0,0,0,.75);margin-bottom:16px}
 .nm-ui-title{margin:0;font-size:1.4rem;font-weight:800;color:#fff;letter-spacing:-.02em}
 .nm-ui-sub{margin:6px 0 0;font-size:13px;color:rgba(255,255,255,.55)}
 .nm-ui-panel{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px;margin-bottom:12px}
 .nm-ui-progress{height:8px;border-radius:99px;background:rgba(255,255,255,.07);overflow:hidden}
 .nm-ui-progress>i{display:block;height:100%;background:linear-gradient(90deg,#7c3aed,#a78bfa);border-radius:99px}
 .nm-ui-muted{color:rgba(255,255,255,.45);font-size:12.5px}
 </style>

 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS nm_seniority_rewards (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 days_required INT NOT NULL,
 reward_label VARCHAR(120) NOT NULL,
 reward_qty INT NOT NULL DEFAULT 1
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 if ((int)$pdo->query("SELECT COUNT(*) FROM nm_seniority_rewards")->fetchColumn() === 0) {
 $pdo->exec("INSERT INTO nm_seniority_rewards (days_required, reward_label, reward_qty) VALUES (365,'Маркер BAD',1),(730,'Маркер PRO',1),(1095,'Маркер LEGEND',1)");
 }
 } catch (Throwable $e) {}
 $st = $pdo->prepare("SELECT created_at FROM users WHERE id=?");
 $st->execute([(int)$viewerId]);
 $created = (string)($st->fetchColumn() ?: '');
 $days = $created !== '' ? max(0, (int)floor((time()-strtotime($created))/86400)) : 0;
 $rewards = $pdo->query("SELECT * FROM nm_seniority_rewards ORDER BY days_required ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
 $next = null; $got = 0;
 foreach ($rewards as $rw) {
 if ($days >= (int)$rw['days_required']) $got++;
 elseif ($next === null) $next = $rw;
 }
 if ($next === null && $rewards) $next = end($rewards);
 $need = $next ? (int)$next['days_required'] : 365;
 $left = max(0, $need - $days);
 $pct = $need > 0 ? min(100, (int)round($days / $need * 100)) : 100;
 ?>
 <div class="nm-ui">
 <section class="nm-ui-hero">
 <h2 class="nm-ui-title">Выслуга лет</h2>
 <p class="nm-ui-sub">Ваш стаж <?= (int)$days ?> дн. · получено <?= (int)$got ?> из <?= count($rewards) ?></p>
 </section>
 <div class="nm-ui-panel" style="display:grid;grid-template-columns:88px 1fr;gap:16px;align-items:center">
 <div style="font-size:42px;font-weight:900;text-align:center;color:#fff"><?= (int)$days ?></div>
 <div>
 <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:8px;color:rgba(255,255,255,.7)">
 <span>До награды за <?= (int)$need ?> дней</span>
 <span style="color:#fbbf24;font-weight:800"><?= (int)$left ?> дн.</span>
 </div>
 <div class="nm-ui-progress"><i style="width:<?= (int)$pct ?>%"></i></div>
 <?php if ($next): ?>
 <div style="margin-top:10px;font-size:13px;color:rgba(255,255,255,.8)"><?= e((string)$next['reward_label']) ?> ×<?= (int)$next['reward_qty'] ?></div>
 <?php endif; ?>
 </div>
 </div>
 <?php foreach ($rewards as $rw):
 $unlocked = $days >= (int)$rw['days_required'];
 $remain = max(0, (int)$rw['days_required'] - $days);
 ?>
 <div class="nm-ui-panel" style="opacity:<?= $unlocked?'1':'.55' ?>">
 <div style="display:flex;justify-content:space-between;align-items:center">
 <strong style="color:#fff"><?= (int)$rw['days_required'] ?> дней</strong>
 <span style="font-size:12.5px;font-weight:700;color:<?= $unlocked?'#86efac':'rgba(255,255,255,.45)' ?>"><?= $unlocked ? '✓ Получено' : ('через '.$remain.' дн.') ?></span>
 </div>
 <div style="margin-top:6px;font-size:13px;color:rgba(255,255,255,.7)"><?= e((string)$rw['reward_label']) ?> ×<?= (int)$rw['reward_qty'] ?></div>
 </div>
 <?php endforeach; ?>
 <p class="nm-ui-muted" style="margin-top:8px">Заявки на выдачу создаются автоматически. Не напоминайте руководству - награды будут выданы.</p>
 </div>

 <?php elseif ($section === 'marketplace_admin'): ?>
 <?php
 $stats = ['items'=>0,'orders'=>0,'sum'=>0];
 try { $stats['items'] = (int)$pdo->query("SELECT COUNT(*) FROM items")->fetchColumn(); } catch (Throwable $e) {}
 try { $stats['orders'] = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn(); } catch (Throwable $e) {}
 try { $stats['sum'] = (float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM orders")->fetchColumn(); } catch (Throwable $e) {}
 $latest = [];
 try { $latest = $pdo->query("SELECT id, title, price, stock, created_at FROM items ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) {}
 ?>
 <div class="ad-header"><h1 class="ad-title">Маркетплейс</h1><div class="ad-sub">Сводка по товарам и заказам</div></div>
 <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px">
 <div class="nm-card-panel"><div style="opacity:.55;font-size:12px">Товары</div><div style="font-size:24px;font-weight:800"><?= (int)$stats['items'] ?></div></div>
 <div class="nm-card-panel"><div style="opacity:.55;font-size:12px">Заказы</div><div style="font-size:24px;font-weight:800"><?= (int)$stats['orders'] ?></div></div>
 <div class="nm-card-panel"><div style="opacity:.55;font-size:12px">Оборот</div><div style="font-size:24px;font-weight:800"><?= e(number_format((float)$stats['sum'], 2, '.', ' ')) ?></div></div>
 </div>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Товар</th><th>Цена</th><th>Сток</th><th>Создан</th></tr></thead>
 <tbody>
 <?php foreach ($latest as $it): ?>
 <tr>
 <td><?= (int)$it['id'] ?></td>
 <td><?= e((string)($it['title']??'')) ?></td>
 <td><?= e(number_format((float)($it['price']??0), 2, '.', ' ')) ?></td>
 <td><?= (int)($it['stock']??0) ?></td>
 <td><?= e((string)($it['created_at']??'')) ?></td>
 </tr>
 <?php endforeach; ?>
 <?php if(!$latest): ?><tr><td colspan="5"><div class="ad-empty">Нет товаров</div></td></tr><?php endif; ?>
 </tbody>
 </table></div>

 
 <?php elseif ($section === 'staff_profile'): ?>
 <?php
 $uid = (int)($_GET['uid'] ?? $_GET['id'] ?? 0);
 if ($uid < 1 && !empty($_GET['pid'])) {
 $pid = preg_replace('/\D+/', '', (string)$_GET['pid']);
 if (strlen($pid) === 8) {
 try {
 $st = $pdo->prepare('SELECT id FROM users WHERE public_id = ? LIMIT 1');
 $st->execute([$pid]);
 $uid = (int)$st->fetchColumn();
 } catch (Throwable $e) {}
 }
 }
 $su = null;
 if ($uid > 0) {
 try {
 $st = $pdo->prepare('SELECT id, public_id, username, email, badge, role, avatar, balance, created_at, points, reputation FROM users WHERE id = ? LIMIT 1');
 $st->execute([$uid]);
 $su = $st->fetch(PDO::FETCH_ASSOC) ?: null;
 } catch (Throwable $e) {
 try {
 $st = $pdo->prepare('SELECT id, public_id, username, email, badge, role, avatar, balance, created_at FROM users WHERE id = ? LIMIT 1');
 $st->execute([$uid]);
 $su = $st->fetch(PDO::FETCH_ASSOC) ?: null;
 } catch (Throwable $e2) {}
 }
 }
 if (!$su) {
 echo '<div class="ad-empty">Сотрудник не найден. <a class="ad-user-link" href="/root/admin/administration">Назад к составу</a></div>';
 } else {
 $sb = function_exists('nm_role_canonical') ? nm_role_canonical(mb_strtolower((string)($su['badge'] ?? $su['role'] ?? 'user'), 'UTF-8')) : mb_strtolower((string)($su['badge'] ?? 'user'), 'UTF-8');
 $slvl = function_exists('nm_admin_level') ? nm_admin_level($sb) : 0;
 $slabel = function_exists('nm_role_label') ? nm_role_label($sb) : $sb;
 if ($slabel === $sb || $slabel === '' ) {
 // fallback если label не из каталога
 $slabel = match ($sb) {
 'partner_admin_ops' => 'П. Мл. Администратор',
 'partner_admin_media' => 'П. Администратор',
 'partner_admin_biz' => 'П. Ст. Администратор',
 'partner_admin' => 'П. Гл. Администратор',
 default => $sb,
 };
 }
 [$sc1,$sc2] = function_exists('nm_role_gradient') ? nm_role_gradient($sb) : ['#64748b','#334155'];
 $dutySp = function_exists('nm_staff_days_on_duty') ? nm_staff_days_on_duty($pdo, (int)$su['id'], (string)($su['created_at'] ?? null)) : ['since'=>null,'days'=>0];
 $daysOn = (int)($dutySp['days'] ?? 0);
 $staffSinceEarly = (string)($dutySp['since'] ?? '');
 $state = function_exists('nm_discipline_state') ? nm_discipline_state($pdo, (int)$su['id']) : ['warn_streak'=>0,'reprimand_count'=>0];
 $warns = (int)($state['warn_streak'] ?? 0);
 $reps = (int)($state['reprimand_count'] ?? 0);
 $points = (int)($su['points'] ?? 0);
 $promoNeed = [1=>5,2=>30,3=>90];
 $need = $promoNeed[$slvl] ?? 0;
 $left = $need > 0 ? max(0, $need - $daysOn) : null;
 $onlineWeek = 0;
 if (function_exists('nm_online_week_bounds') && function_exists('nm_online_user_days')) {
 [$ws,$we,$wk] = nm_online_week_bounds(date('Y-m-d'));
 foreach (nm_online_user_days($pdo, (int)$su['id'], $ws, $we) as $d) {
 $onlineWeek += (int)$d['online_seconds'];
 }
 }
 $onlineFmt = function_exists('nm_online_fmt') ? nm_online_fmt($onlineWeek) : (intdiv($onlineWeek,3600).':'.str_pad((string)intdiv($onlineWeek%3600,60),2,'0',STR_PAD_LEFT).':'.str_pad((string)($onlineWeek%60),2,'0',STR_PAD_LEFT));
 $av = trim((string)($su['avatar'] ?? ''));
 if ($av !== '') {
 if (preg_match('#^https?://#i', $av)) {
 // absolute
 } elseif (str_starts_with($av, '/uploads/')) {
 // ok
 } elseif (str_starts_with($av, '/')) {
 // ok
 } else {
 $av = '/uploads/avatars/' . rawurlencode(basename(str_replace('\\', '/', $av)));
 }
 }
 $staffSince = !empty($staffSinceEarly) ? $staffSinceEarly : '';
 try {
 $st = $pdo->prepare('SELECT staff_since, points FROM staff_career WHERE user_id=? LIMIT 1');
 $st->execute([(int)$su['id']]);
 if ($sc = $st->fetch(PDO::FETCH_ASSOC)) {
 if (!empty($sc['staff_since']) && (string)$sc['staff_since'] !== '0000-00-00') { $staffSince = date('Y-m-d', strtotime((string)$sc['staff_since'])); }
 if (isset($sc['points'])) $points = (int)$sc['points'];
 }
 } catch (Throwable $e) {}

 $spMeta = function_exists('nm_staff_profile_meta_get') ? nm_staff_profile_meta_get($pdo, (int)$su['id']) : [];
 $spPosition = trim((string)($spMeta['position_title'] ?? ''));
 if ($spPosition === '') $spPosition = $slabel;
 $spReason = trim((string)($spMeta['assign_reason'] ?? ''));
 if ($spReason === '') $spReason = ' - ';
 $spBirthdayRaw = trim((string)($spMeta['birthday'] ?? ''));
 if ($spBirthdayRaw === '0000-00-00') $spBirthdayRaw = '';
 $spBirthday = '';
 if ($spBirthdayRaw !== '') {
 $__bts = strtotime($spBirthdayRaw);
 $spBirthday = $__bts ? date('d.m.Y', $__bts) : $spBirthdayRaw;
 }
 if ($spBirthday === '') $spBirthday = ' - ';
 $spDept = trim((string)($spMeta['server_name'] ?? ''));
 if ($spDept === '') {
 $spDept = function_exists('nm_role_department') ? (string)(nm_role_department($sb) ?? '') : '';
 }
 if ($spDept === '') $spDept = ' - ';
 $spTelegram = trim((string)($spMeta['telegram'] ?? ''));
 $spNotes = trim((string)($spMeta['notes'] ?? ''));
 $spBadgesRaw = trim((string)($spMeta['badges'] ?? ''));
 $spBadges = [];
 if ($spBadgesRaw !== '') {
 foreach (explode(',', $spBadgesRaw) as $__bk) {
 $__bk = function_exists('nm_staff_badge_normalize_key')
 ? nm_staff_badge_normalize_key((string)$__bk)
 : mb_strtolower(trim((string)$__bk), 'UTF-8');
 if ($__bk !== '') {
 $spBadges[] = $__bk;
 }
 }
 $spBadges = array_values(array_unique($spBadges));
 }
 $spFlameCount = 0;
 try {
 if (function_exists('nm_staff_flame_get')) {
 $__fl = nm_staff_flame_get($pdo, (int)$su['id']);
 $spFlameCount = (int)($__fl['count'] ?? 0);
 } else {
 $spFlameCount = max(0, (int)($spMeta['flame_count'] ?? 0));
 }
 } catch (Throwable $e) {
 $spFlameCount = max(0, (int)($spMeta['flame_count'] ?? 0));
 }
 $spAccess = function_exists('nm_staff_access_label') ? nm_staff_access_label((int)$slvl, $sb) : $slabel;
 $spCanEdit = (function_exists('nm_admin_level') && nm_admin_level($viewerBadge) >= 7)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem);
 $spServer = $spDept; // alias for any leftover refs

 // История: наказания + роли + баллы. Свой профиль ИЛИ зритель 3+ LVL
 $spHistCanView = ((int)$viewerId === (int)$su['id'])
 || (function_exists('nm_admin_level') && (int)nm_admin_level($viewerBadge) >= 3)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem);
 $spHistPage = max(1, (int)($_GET['hist_page'] ?? 1));
 $spHistPerPage = 8;
 $spHistTotal = 0;
 $spHistRows = [];
 $spAdminPoints = 0;
 if (function_exists('nm_admin_points_get')) {
 try { $spAdminPoints = nm_admin_points_get($pdo, (int)$su['id']); } catch (Throwable $e) {}
 }
 if ($spHistCanView) {
 if (function_exists('nm_staff_change_log_ensure')) nm_staff_change_log_ensure($pdo);
 $__uidHist = (int)$su['id'];
 $merged = [];
 // discipline
 foreach ([
 "SELECT id, type, reason, created_at, issued_by, admin_id, issuer_id, created_by, issuer_name, admin_name FROM nm_admin_discipline WHERE user_id = ? ORDER BY id DESC LIMIT 100",
 "SELECT id, type, reason, created_at, issued_by, admin_id FROM discipline_log WHERE user_id = ? ORDER BY id DESC LIMIT 100",
 ] as $sql) {
 try {
 $st = $pdo->prepare($sql);
 $st->execute([$__uidHist]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
 $tp = mb_strtolower((string)($r['type'] ?? ''), 'UTF-8');
 $isRep = str_contains($tp, 'rep') || str_contains($tp, 'reprimand');
 $merged[] = [
 'kind' => 'discipline',
 'sort' => strtotime((string)($r['created_at'] ?? '')) ?: 0,
 'created_at' => $r['created_at'] ?? '',
 'title' => ($isRep ? 'Выговор +1' : 'Предупреждение +1'),
 'reason' => (string)($r['reason'] ?? ''),
 'issuer_id' => (int)($r['issued_by'] ?? $r['admin_id'] ?? $r['issuer_id'] ?? $r['created_by'] ?? 0),
 'issuer_username' => (string)($r['issuer_name'] ?? $r['admin_name'] ?? ''),
 'dot' => $isRep ? 'rep' : 'warn',
 ];
 }
 break;
 } catch (Throwable $e) {}
 }
 // role / points / other staff changes
 try {
 $st = $pdo->prepare('SELECT * FROM nm_staff_change_log WHERE user_id = ? ORDER BY id DESC LIMIT 100');
 $st->execute([$__uidHist]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
 $ct = (string)($r['change_type'] ?? 'role');
 $dot = 'role';
 if ($ct === 'points') $dot = 'points';
 if ($ct === 'discipline') $dot = str_contains((string)($r['to_value'] ?? ''), 'rep') ? 'rep' : 'warn';
 $merged[] = [
 'kind' => $ct,
 'sort' => strtotime((string)($r['created_at'] ?? '')) ?: 0,
 'created_at' => $r['created_at'] ?? '',
 'title' => (string)($r['title'] ?? 'Изменение'),
 'reason' => (string)($r['details'] ?? ''),
 'issuer_id' => (int)($r['admin_id'] ?? 0),
 'issuer_username' => (string)($r['admin_name'] ?? ''),
 'dot' => $dot,
 ];
 }
 } catch (Throwable $e) {}
 // admin_logs role
 try {
 $st = $pdo->prepare(
 "SELECT id, action, details, admin_name, created_at FROM admin_logs
 WHERE target_id = ? AND (action IN ('user_role','admin_points','discipline_warn','discipline_rep','clearance_done') OR action LIKE 'discipline%')
 ORDER BY id DESC LIMIT 50"
 );
 $st->execute([$__uidHist]);
 foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
 $act = (string)($r['action'] ?? '');
 $title = match (true) {
 $act === 'user_role' => 'Смена должности / уровня',
 $act === 'admin_points' => 'Админ-баллы',
 str_contains($act, 'warn') => 'Предупреждение',
 str_contains($act, 'rep') => 'Выговор',
 default => $act,
 };
 $merged[] = [
 'kind' => 'log',
 'sort' => strtotime((string)($r['created_at'] ?? '')) ?: 0,
 'created_at' => $r['created_at'] ?? '',
 'title' => $title,
 'reason' => (string)($r['details'] ?? ''),
 'issuer_id' => 0,
 'issuer_username' => (string)($r['admin_name'] ?? ''),
 'dot' => str_contains($act, 'rep') ? 'rep' : (str_contains($act, 'warn') ? 'warn' : (str_contains($act, 'point') ? 'points' : 'role')),
 ];
 }
 } catch (Throwable $e) {}

 // de-dupe by title+time+reason roughly
 $seen = [];
 $uniq = [];
 foreach ($merged as $m) {
 $k = md5(($m['title'] ?? '') . '|' . ($m['created_at'] ?? '') . '|' . mb_substr((string)($m['reason'] ?? ''), 0, 40));
 if (isset($seen[$k])) continue;
 $seen[$k] = true;
 $uniq[] = $m;
 }
 usort($uniq, static fn($a, $b) => ($b['sort'] <=> $a['sort']));
 $spHistTotal = count($uniq);
 $spHistPages = max(1, (int)ceil(max($spHistTotal, 1) / $spHistPerPage));
 if ($spHistTotal === 0) $spHistPages = 1;
 if ($spHistPage > $spHistPages) $spHistPage = $spHistPages;
 $spHistOffset = ($spHistPage - 1) * $spHistPerPage;
 $spHistRows = array_slice($uniq, $spHistOffset, $spHistPerPage);
 // resolve missing issuer names
 $needIds = [];
 foreach ($spHistRows as $hr) {
 if (($hr['issuer_username'] ?? '') === '' && !empty($hr['issuer_id'])) {
 $needIds[(int)$hr['issuer_id']] = true;
 }
 }
 if ($needIds) {
 try {
 $in = implode(',', array_map('intval', array_keys($needIds)));
 $map = [];
 foreach ($pdo->query("SELECT id, username FROM users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC) as $u) {
 $map[(int)$u['id']] = (string)$u['username'];
 }
 foreach ($spHistRows as &$hr) {
 if (($hr['issuer_username'] ?? '') === '' && !empty($hr['issuer_id']) && isset($map[(int)$hr['issuer_id']])) {
 $hr['issuer_username'] = $map[(int)$hr['issuer_id']];
 }
 }
 unset($hr);
 } catch (Throwable $e) {}
 }
 } else {
 $spHistPages = 1;
 }

 $daysInTeam = $staffSince !== '' ? max(0, (int)floor((time()-strtotime($staffSince))/86400)) : $daysOn;
 $avUrl = $av !== '' ? $av : '';
 $circ = 2 * M_PI * 52;
 $lvlMax = 11;
 $lvlPct = $slvl >= $lvlMax ? 1.0 : max(0.0, min(1.0, ((float)$slvl) / $lvlMax));
 $dashOff = $circ * (1.0 - $lvlPct);
 $jCnt = 0;
 $wShow = max(0, min(2, (int)$warns));
 $rShow = max(0, min(3, (int)$reps));
 $uname = (string)($su['username'] ?? '');
 $pid = (string)($su['public_id'] ?? '');
 $copyJs = "navigator.clipboard&&navigator.clipboard.writeText(" . json_encode($uname, JSON_UNESCAPED_UNICODE) . ")";
 $ticketsWeek = function_exists('nm_staff_closed_tickets_total')
 ? nm_staff_closed_tickets_total($pdo, (int)$su['id'], $ws ?? date('Y-m-d', strtotime('monday this week')), $we ?? date('Y-m-d'))
 : 0;
 if (!isset($ws)) {
 if (function_exists('nm_online_week_bounds')) {
 [$ws,$we,$wk] = nm_online_week_bounds(date('Y-m-d'));
 } else {
 $ws = date('Y-m-d', strtotime('monday this week'));
 $we = date('Y-m-d', strtotime('sunday this week'));
 }
 $ticketsWeek = function_exists('nm_staff_closed_tickets_total')
 ? nm_staff_closed_tickets_total($pdo, (int)$su['id'], $ws, $we) : 0;
 }
 $nextLvl = $slvl >= 11 ? null : ($slvl + 1);
 $needDays = $need > 0 ? $need : 0;
 $promoDate = null;
 if ($left !== null && $left > 0 && $staffSince !== '') {
 $promoDate = date('d.m.Y', strtotime('+' . (int)$left . ' days'));
 } elseif ($left === 0 && $need > 0) {
 $promoDate = date('d.m.Y');
 }
 $roleColors = [11=>'#ff2d55',10=>'#a855f7',9=>'#3c4791',8=>'#facc15',7=>'#ff2643',6=>'#fb72a4',5=>'#d205ed',4=>'#22c55e',3=>'#f97316',2=>'#298d9e',1=>'#06b6d4'];
 $ringColor = $roleColors[$slvl] ?? $sc1;
 ?>
 <style>
 .sp-wrap{display:flex;flex-direction:column;gap:14px}
 ._hero_8i957_18{position:relative;border-radius:22px;padding:22px;overflow:hidden;border:1px solid color-mix(in srgb,<?= e($ringColor) ?> 28%,transparent);background:radial-gradient(900px 280px at 85% 0%,color-mix(in srgb,<?= e($ringColor) ?> 22%,transparent),transparent 55%),radial-gradient(700px 240px at 10% 100%,rgba(124,58,237,.12),transparent 50%),linear-gradient(160deg,#12131a 0%,#0c0d12 100%);box-shadow:0 24px 60px -30px rgba(0,0,0,.75)}
 ._heroGlow_8i957_25{position:absolute;inset:-20% -10% auto auto;width:420px;height:220px;background:radial-gradient(circle,color-mix(in srgb,<?= e($ringColor) ?> 25%,transparent),transparent 70%);pointer-events:none;filter:blur(12px)}
 ._heroMain_8i957_35{position:relative;display:flex;gap:18px;align-items:center;flex-wrap:wrap}
 ._avatarWrap_8i957_36{position:relative;flex:0 0 auto}
 ._avatar_8i957_36{width:104px;height:104px;border-radius:50%;object-fit:cover;background:#1c1d23;border:3px solid color-mix(in srgb,<?= e($ringColor) ?> 45%,transparent);display:block}
 ._avatarFallback_8i957{width:104px;height:104px;border-radius:50%;display:grid;place-items:center;font-size:36px;font-weight:800;color:rgba(255,255,255,.35);background:#1c1d23;border:3px solid color-mix(in srgb,<?= e($ringColor) ?> 45%,transparent)}
 ._stateDot_8i957{position:absolute;right:6px;bottom:6px;width:16px;height:16px;border-radius:50%;background:#22c55e;border:3px solid #12131a;box-shadow:0 0 0 3px rgba(34,197,94,.2)}
 ._identity_8i957_45{flex:1;min-width:200px}
 ._nameRow_8i957{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
 ._name_8i957{margin:0;font-size:1.45rem;font-weight:800;color:#fff;letter-spacing:-.02em}
 /* Огонёк (серия заходов) */
 ._spFlame_8i957{
 position:relative;
 display:inline-flex;align-items:center;gap:4px;
 height:24px;padding:0 8px 0 6px;border-radius:8px;
 border:1px solid transparent;
 box-shadow:0 1px 3px rgba(0,0,0,.28);
 cursor:default;user-select:none;
 transition:transform .14s ease, box-shadow .14s ease;
 vertical-align:middle;
 }
 ._spFlame_8i957:hover,._spFlame_8i957:focus-visible{
 transform:translateY(-1px) scale(1.05);
 box-shadow:0 4px 14px rgba(0,0,0,.4);
 z-index:30;outline:none;
 }
 ._spFlameIcon_8i957{display:flex;align-items:center;justify-content:center;line-height:0}
 ._spFlameIcon_8i957 svg{width:15px;height:15px;display:block;filter:drop-shadow(0 0 4px currentColor)}
 ._spFlameNum_8i957{font-size:11px;font-weight:800;letter-spacing:.02em;line-height:1;min-width:.9em}
 ._spFlame_8i957{z-index:5}
 ._nameRow_8i957,._identity_8i957_45,._heroMain_8i957_35,._hero_8i957_18,.sp-wrap{overflow:visible!important}
 /* Floating tooltip (position:fixed через JS - не клипается родителем) */
 #nmFlameFloatTip{
 pointer-events:none;
 position:fixed;left:0;top:0;
 min-width:190px;max-width:280px;
 padding:10px 12px;border-radius:10px;
 background:#0c0e14;border:1px solid rgba(255,255,255,.14);
 box-shadow:0 12px 32px rgba(0,0,0,.6);
 opacity:0;visibility:hidden;
 transition:opacity .14s ease, visibility .14s;
 z-index:99999;text-align:left;white-space:normal;
 }
 #nmFlameFloatTip strong{display:block;font-size:12px;font-weight:800;color:#fff;margin-bottom:3px}
 #nmFlameFloatTip em{display:block;font-style:normal;font-size:11px;line-height:1.4;color:rgba(255,255,255,.62);font-weight:500}
 #nmFlameFloatTip.is-on{opacity:1;visibility:visible}
 ._lvlBadge_8i957{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:800;color:<?= e($ringColor) ?>;border:1px solid color-mix(in srgb,<?= e($ringColor) ?> 35%,transparent);background:color-mix(in srgb,<?= e($ringColor) ?> 12%,transparent)}
 /* Discord-style staff badges near nickname */
 ._spBadges_8i957{display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap;margin:0 2px;position:relative;z-index:5}
 ._spBadge_8i957{
 position:relative;
 display:inline-flex;align-items:center;justify-content:center;
 width:24px;height:24px;border-radius:7px;
 border:1px solid transparent;
 box-shadow:0 1px 3px rgba(0,0,0,.28);
 cursor:default;user-select:none;
 transition:transform .14s ease, box-shadow .14s ease;
 vertical-align:middle;
 }
 ._spBadge_8i957:hover,._spBadge_8i957:focus-visible{
 transform:translateY(-1px) scale(1.06);
 box-shadow:0 4px 12px rgba(0,0,0,.4);
 z-index:20;
 outline:none;
 }
 ._spBadgeIcon_8i957{display:flex;align-items:center;justify-content:center;line-height:0}
 ._spBadgeIcon_8i957 svg{width:14px;height:14px;display:block}
 ._spBadgeTip_8i957{
 pointer-events:none;
 position:absolute;left:50%;bottom:calc(100% + 10px);
 transform:translateX(-50%) translateY(4px);
 min-width:160px;max-width:240px;
 padding:10px 12px;border-radius:10px;
 background:#0c0e14;border:1px solid rgba(255,255,255,.12);
 box-shadow:0 10px 28px rgba(0,0,0,.55);
 opacity:0;visibility:hidden;
 transition:opacity .15s ease, transform .15s ease, visibility .15s;
 z-index:50;text-align:left;white-space:normal;
 }
 ._spBadgeTip_8i957::after{
 content:"";position:absolute;left:50%;top:100%;transform:translateX(-50%);
 border:6px solid transparent;border-top-color:#0c0e14;
 }
 ._spBadgeTip_8i957 strong{display:block;font-size:12px;font-weight:800;color:#fff;margin-bottom:3px;letter-spacing:.01em}
 ._spBadgeTip_8i957 em{display:block;font-style:normal;font-size:11px;line-height:1.4;color:rgba(255,255,255,.62);font-weight:500}
 ._spBadge_8i957:hover ._spBadgeTip_8i957,
 ._spBadge_8i957:focus-visible ._spBadgeTip_8i957{
 opacity:1;visibility:visible;transform:translateX(-50%) translateY(0);
 }
 ._spBadgePill_8i957{
 display:inline-flex;align-items:center;gap:6px;
 padding:4px 10px;border-radius:999px;font-size:.78rem;font-weight:700;
 border:1px solid transparent;
 }
 ._spBadgePill_8i957 ._spBadgeIcon_8i957 svg{width:13px;height:13px}
 .sp-badges-group{margin-top:10px}
 .sp-badges-group__title{font-size:11px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:rgba(255,255,255,.4);margin:0 0 8px}
 .sp-badges-group + .sp-badges-group{margin-top:14px}
 ._roleLine_8i957{margin-top:4px;font-size:13px;color:rgba(255,255,255,.55)}
 ._chips_8i957_50{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}
 ._chip_8i957_50{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;font-size:11px;font-weight:700;border:1px solid rgba(255,255,255,.1);background:rgba(0,0,0,.25);color:rgba(255,255,255,.78)}
 ._chip_8i957_50 svg{width:12px;height:12px;flex-shrink:0}
 ._chip_active_8i957_57{color:#86efac;border-color:rgba(74,222,128,.35);background:rgba(22,163,74,.12)}
 ._links_8i957_65{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
 ._links_8i957_65 a,._links_8i957_65 button{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.04);color:#c8c8ce;text-decoration:none;font-size:12px;font-weight:700;cursor:pointer}
 ._links_8i957_65 a:hover,._links_8i957_65 button:hover{border-color:rgba(255,255,255,.2);color:#fff}
 ._links_8i957_65 svg{width:13px;height:13px;flex-shrink:0}
 ._ring_8i957_74{margin-left:auto;width:110px;height:110px;position:relative;flex:0 0 auto}
 ._ring_8i957_74>svg{width:110px;height:110px;display:block;transform:rotate(-90deg)}
 ._ringTrack_8i957_76{fill:none;stroke:rgba(255,255,255,.08);stroke-width:8}
 ._ringBar_8i957_77{fill:none;stroke-width:8;stroke-linecap:round;transition:stroke-dashoffset .4s}
 ._ringText_8i957_79{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:2px;pointer-events:none}
 ._ringText_8i957_79 .lvl-num{font-size:22px;font-weight:800;line-height:1;color:#fff}
 ._ringText_8i957_79 .lvl-label{font-size:11px;font-weight:700;color:rgba(255,255,255,.55);text-transform:uppercase;letter-spacing:.04em}
 ._summary_8i957_91{display:grid;grid-template-columns:1.1fr 1fr;gap:12px}
 @media(max-width:900px){._summary_8i957_91{grid-template-columns:1fr}._ring_8i957_74{margin-left:0}}
 ._discipline_8i957_92{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}
 @media(max-width:700px){._discipline_8i957_92{grid-template-columns:1fr}}
 ._penalty_8i957_96{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:12px 14px}
 ._penaltyHead_8i957_97{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:10px}
 ._penaltyLabel_8i957_98{font-size:12px;font-weight:700;color:rgba(255,255,255,.75);display:inline-flex;align-items:center;gap:6px}
 ._penaltyLabel_8i957_98 svg{width:12px;height:12px}
 ._penaltyValue_8i957_100{font-size:15px;font-weight:800;color:#fff}
 ._penaltyValue_8i957_100 small{font-size:11px;font-weight:700;color:rgba(255,255,255,.45);margin-left:2px}
 ._segments_8i957_105{display:flex;gap:5px}
 ._segment_8i957_105{flex:1;height:8px;border-radius:999px;background:rgba(255,255,255,.08)}
 ._segment_8i957_105.on{background:linear-gradient(90deg,#f87171,#ef4444)}
 ._segment_8i957_105.on-p{background:linear-gradient(90deg,#fbbf24,#f59e0b)}
 ._segment_8i957_105.on-j{background:linear-gradient(90deg,#94a3b8,#64748b)}
 ._kpis_8i957_114{display:grid;grid-template-columns:1fr 1fr;gap:10px}
 ._kpi_8i957_114{display:flex;gap:10px;align-items:center;border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:12px 14px}
 ._kpiIcon_8i957_127{width:34px;height:34px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.06);color:#c8c8ce;flex-shrink:0}
 ._kpiIcon_8i957_127 svg{width:16px;height:16px;display:block}
 ._kpi_warning_8i957_124 ._kpiIcon_8i957_127{color:#fbbf24;background:rgba(251,191,36,.12)}
 ._kpi_info_8i957_123 ._kpiIcon_8i957_127{color:#60a5fa;background:rgba(59,130,246,.12)}
 ._kpi_success_8i957_125 ._kpiIcon_8i957_127{color:#4ade80;background:rgba(34,197,94,.12)}
 ._kpiLabel_8i957_132{display:block;font-size:11px;color:rgba(255,255,255,.45);font-weight:700}
 ._kpiValue_8i957_133{display:block;font-size:1.05rem;font-weight:800;color:#fff}
 ._kpiHint_8i957_134{display:block;font-size:10px;color:rgba(255,255,255,.4);margin-top:2px}
 ._tabs_8i957_137{position:relative;display:flex;gap:4px;padding:4px;border-radius:14px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.08);margin-bottom:12px;width:fit-content;max-width:100%}
 ._tab_8i957_137{border:0;background:transparent;color:rgba(255,255,255,.55);padding:10px 14px;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:8px}
 ._tab_8i957_137 svg{width:14px;height:14px;flex-shrink:0}
 ._tabActive_8i957_154{background:rgba(255,255,255,.08);color:#fff}
 ._tabBody_8i957_156{display:block}
 ._tabPane_8i957{display:none}
 ._tabPane_8i957.is-on{display:block}
 ._overview_8i957_159{display:grid;grid-template-columns:1fr 1fr;gap:12px}
 @media(max-width:900px){._overview_8i957_159{grid-template-columns:1fr}}
 ._panelHead_8i957_165{margin-bottom:14px}
 ._panelHead_8i957_165 h3{margin:0;font-size:14px;font-weight:800;color:#fff;display:flex;align-items:center;gap:8px}
 ._panelHead_8i957_165 h3 svg{width:14px;height:14px;flex-shrink:0;opacity:.85}
 ._facts_8i957_176{display:flex;flex-direction:column;gap:10px}
 ._fact_8i957_176{display:flex;gap:10px;align-items:center}
 ._factIcon_8i957_179{width:32px;height:32px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;background:rgba(255,255,255,.06);color:#c8c8ce;flex-shrink:0}
 ._factIcon_8i957_179 svg{width:14px;height:14px;display:block}
 ._factBody_8i957_183{min-width:0}
 ._factLabel_8i957_184{display:block;font-size:11px;color:rgba(255,255,255,.45);font-weight:700}
 ._factValue_8i957_185{display:block;font-size:13px;font-weight:700;color:#fff;word-break:break-word}
 /* Career timeline - vertical route, icons centered in dots */
 ._panel_8i957_161{min-width:0;padding:18px 20px 20px;border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);animation-delay:calc(var(--i, 0) * .06s)}
 ._career_8i957_189{list-style:none;margin:0;padding:0 0 0 2px;display:flex;flex-direction:column;gap:0;position:relative}
 ._career_8i957_189:before{
 content:"";position:absolute;left:17px;top:18px;bottom:18px;width:2px;
 background:linear-gradient(180deg,rgba(34,197,94,.55),rgba(167,139,250,.35) 55%,rgba(167,139,250,.12));
 border-radius:2px;z-index:0;
 }
 ._careerDone_8i957_193,._careerNext_8i957_199{
 display:flex;gap:14px;align-items:flex-start;position:relative;z-index:1;
 padding:10px 0 14px;margin:0;
 border:0;background:transparent;box-shadow:none;border-radius:0;
 }
 ._careerDone_8i957_193:last-child,._careerNext_8i957_199:last-child{padding-bottom:2px}
 ._careerDot_8i957_194{
 width:36px;height:36px;border-radius:50%;
 display:inline-flex!important;align-items:center!important;justify-content:center!important;
 flex:0 0 auto;z-index:2;border:2px solid transparent;position:relative;
 line-height:0;text-align:center;box-sizing:border-box;
 }
 ._careerDone_8i957_193 ._careerDot_8i957_194{
 background:linear-gradient(145deg,#166534,#0f766e);
 color:#bbf7d0;border-color:rgba(74,222,128,.45);
 box-shadow:0 0 0 4px rgba(15,23,42,.9), 0 0 0 6px rgba(34,197,94,.2), 0 4px 14px rgba(34,197,94,.25);
 }
 ._careerNext_8i957_199 ._careerDot_8i957_194{
 background:linear-gradient(145deg,#5b21b6,#6d28d9);
 color:#e9d5ff;border-color:rgba(196,181,253,.5);
 box-shadow:0 0 0 4px rgba(15,23,42,.9), 0 0 0 6px rgba(167,139,250,.22), 0 4px 14px rgba(124,58,237,.28);
 }
 ._careerDot_8i957_194 svg{
 width:15px!important;height:15px!important;display:block!important;
 margin:0 auto;flex-shrink:0;
 }
 ._careerDone_8i957_193 > div,._careerNext_8i957_199 > div{flex:1;min-width:0;padding:4px 12px 6px 0}
 ._careerDone_8i957_193 strong,._careerNext_8i957_199 strong{display:block;font-size:13.5px;font-weight:800;color:#fff;letter-spacing:-.015em;line-height:1.25}
 ._careerDone_8i957_193 span,._careerNext_8i957_199 span{display:block;font-size:12px;color:rgba(255,255,255,.62);margin-top:3px;line-height:1.35}
 ._careerDone_8i957_193 small,._careerNext_8i957_199 small{display:block;font-size:11px;color:rgba(255,255,255,.38);margin-top:4px;font-weight:600}
 ._careerNext_8i957_199{opacity:.92}
 ._careerNext_8i957_199 strong{color:#e9d5ff}
 /* Staff profile edit button + modal */
 /* History timeline */
 ._timeline_8i957{list-style:none;margin:0;padding:0 0 0 4px;display:flex;flex-direction:column;gap:0;position:relative}
 ._timeline_8i957:before{
 content:"";position:absolute;left:7px;top:10px;bottom:10px;width:2px;
 background:linear-gradient(180deg,rgba(248,113,113,.5),rgba(251,191,36,.35),rgba(255,255,255,.08));
 border-radius:2px;
 }
 ._timeline_8i957 > li{display:flex;gap:14px;align-items:flex-start;position:relative;padding:0 0 14px;animation-delay:calc(var(--i,0)*.05s)}
 ._timeline_8i957 > li:last-child{padding-bottom:2px}
 ._tlDot_8i957{
 width:16px;height:16px;border-radius:50%;flex:0 0 auto;margin-top:10px;z-index:1;
 background:linear-gradient(145deg,#b91c1c,#f59e0b);
 box-shadow:0 0 0 4px rgba(15,23,42,.95),0 0 0 6px rgba(248,113,113,.25);
 }
 ._tlDot_8i957.warn{background:linear-gradient(145deg,#d97706,#fbbf24);box-shadow:0 0 0 4px rgba(15,23,42,.95),0 0 0 6px rgba(251,191,36,.25)}
 ._tlDot_8i957.rep{background:linear-gradient(145deg,#b91c1c,#ef4444);box-shadow:0 0 0 4px rgba(15,23,42,.95),0 0 0 6px rgba(248,113,113,.25)}
 ._tlDot_8i957.role{background:linear-gradient(145deg,#1d4ed8,#3b82f6);box-shadow:0 0 0 4px rgba(15,23,42,.95),0 0 0 6px rgba(59,130,246,.25)}
 ._tlDot_8i957.points{background:linear-gradient(145deg,#047857,#34d399);box-shadow:0 0 0 4px rgba(15,23,42,.95),0 0 0 6px rgba(52,211,153,.25)}
 ._tlCard_8i957{
 flex:1;min-width:0;padding:12px 14px;border-radius:14px;
 border:1px solid rgba(255,255,255,.08);
 background:linear-gradient(135deg,rgba(255,255,255,.04),rgba(255,255,255,.015));
 }
 ._tlTop_8i957{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:baseline;justify-content:space-between}
 ._tlTop_8i957 strong{font-size:13px;font-weight:800;color:#fff;letter-spacing:-.01em;line-height:1.35}
 ._tlTop_8i957 time,.text-faint{font-size:11px;color:rgba(255,255,255,.4);font-weight:600;white-space:nowrap}
 ._tlCard_8i957 p{margin:6px 0 0;font-size:12.5px;color:rgba(255,255,255,.7);line-height:1.45}
 ._tlBy_8i957{display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-size:11px;color:rgba(255,255,255,.45);font-weight:600}
 ._tlBy_8i957 svg{width:12px;height:12px;opacity:.7}
 ._histEmpty_8i957{padding:18px;text-align:center;color:rgba(255,255,255,.45);font-size:13px}
 ._pagination_8i957{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.06)}
 ._pagination_8i957 ._info{font-size:12px;color:rgba(255,255,255,.45);font-weight:600}
 ._pagination_8i957 ._pages{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
 ._pagination_8i957 a,._pagination_8i957 span._page{
 display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 10px;
 border-radius:10px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.03);
 color:rgba(255,255,255,.7);font-size:12px;font-weight:700;text-decoration:none;
 }
 ._pagination_8i957 a:hover{border-color:rgba(59,130,246,.4);color:#fff}
 ._pagination_8i957 span._page._current{background:rgba(59,130,246,.2);border-color:rgba(59,130,246,.45);color:#93c5fd}
 ._pagination_8i957 a._disabled,._pagination_8i957 span._disabled{opacity:.35;pointer-events:none}

 ._spEditBtn{
 display:inline-flex;align-items:center;gap:6px;border:1px solid rgba(255,255,255,.12);
 background:rgba(255,255,255,.04);color:#e8e8ea;border-radius:10px;padding:8px 12px;
 font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;
 }
 ._spEditBtn:hover{border-color:rgba(59,130,246,.45);background:rgba(59,130,246,.12);color:#fff}
 ._spEditBtn svg{width:13px;height:13px;flex-shrink:0}
 .sp-modal-bg{position:fixed;inset:0;z-index:10050;display:none;align-items:center;justify-content:center;padding:16px;background:rgba(0,0,0,.72);backdrop-filter:blur(8px)}
 .sp-modal-bg.open{display:flex}
 .sp-modal-card{width:100%;max-width:640px;max-height:min(92vh,820px);overflow:auto;border-radius:18px;border:1px solid rgba(255,255,255,.12);background:#121216;padding:22px 22px 18px;box-shadow:0 28px 80px rgba(0,0,0,.6)}
 .sp-modal-card h3{margin:0 0 6px;font-size:1.2rem;font-weight:800;color:#f0f0f2}
 .sp-modal-card .sp-sub{margin:0 0 16px;font-size:.86rem;color:#8b8b96;line-height:1.45}
 .sp-modal-card label{display:block;font-size:.72rem;font-weight:700;color:#8b8b96;text-transform:uppercase;letter-spacing:.04em;margin:0 0 6px}
 .sp-modal-card .sp-field{margin-bottom:12px}
 .sp-modal-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px 14px}
 @media(max-width:640px){.sp-modal-grid{grid-template-columns:1fr}}
 .sp-modal-card input[type="text"],.sp-modal-card input[type="date"],.sp-modal-card textarea{
 width:100%;box-sizing:border-box;padding:11px 12px;border-radius:10px;border:1px solid #2a2a2e;
 background:#0c0c10;color:#e8e8ea;font-size:.95rem;font-family:inherit
 }
 .sp-modal-card textarea{min-height:88px;resize:vertical;line-height:1.45}
 .sp-modal-card input:focus,.sp-modal-card textarea:focus{outline:none;border-color:rgba(0,119,255,.55);box-shadow:0 0 0 3px rgba(0,119,255,.15)}
 .sp-modal-card .sp-readonly{padding:11px 12px;border-radius:10px;border:1px dashed #2a2a2e;background:rgba(255,255,255,.03);color:#c8c8ce;font-size:.92rem;font-weight:600}
 .sp-modal-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:14px;flex-wrap:wrap;position:sticky;bottom:0;padding-top:10px;background:linear-gradient(180deg,transparent,#121216 30%)}
 .sp-modal-hint{font-size:.75rem;color:#6b6b73;margin-top:4px}
 ._statsGrid_8i957{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
 @media(max-width:800px){._statsGrid_8i957{grid-template-columns:1fr}}
 ._statCard_8i957{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px}
 ._statCard_8i957 h4{margin:0 0 10px;font-size:12px;font-weight:700;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.04em;display:flex;align-items:center;gap:8px}
 ._statCard_8i957 h4 svg{width:14px;height:14px}
 ._statBig_8i957{font-size:1.5rem;font-weight:800;color:#fff;line-height:1.1}
 ._statSub_8i957{font-size:12px;color:rgba(255,255,255,.45);margin-top:4px}
 ._back_8i957{display:inline-flex;align-items:center;gap:8px;color:rgba(255,255,255,.55);text-decoration:none;font-size:13px;font-weight:700;margin-bottom:4px}
 ._back_8i957:hover{color:#fff}
 ._back_8i957 svg{width:14px;height:14px}
 </style>

 <div class="sp-wrap" id="nmStaffProfile">
 <?php if (!empty($_GET['ok']) && (string)$_GET['ok'] === 'profile_meta'): ?>
 <div class="ad-flash ad-flash-success" style="margin-bottom:12px">Данные staff-профиля сохранены</div>
 <?php elseif (!empty($_GET['err']) && in_array((string)$_GET['err'], ['profile_meta','csrf','perm'], true)): ?>
 <div class="ad-flash ad-flash-error" style="margin-bottom:12px">Не удалось сохранить профиль<?= (string)$_GET['err']==='perm' ? ' (нет прав)' : ((string)$_GET['err']==='csrf' ? ' (обновите страницу)' : '') ?></div>
 <?php endif; ?>

 <a class="_back_8i957" href="/root/admin/administration">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m12 19-7-7 7-7"/></svg>
 К составу
 </a>

 <section class="_hero_8i957_18">
 <div class="_heroGlow_8i957_25" aria-hidden="true"></div>
 <div class="_heroMain_8i957_35">
 <div class="_avatarWrap_8i957_36">
 <?php if ($avUrl !== ''): ?>
 <img src="<?= e($avUrl) ?>" alt="<?= e($uname) ?>" width="104" height="104" loading="lazy" class="_avatar_8i957_36" onerror="this.style.display='none';this.nextElementSibling.style.display='grid';" />
 <div class="_avatarFallback_8i957" style="display:none"><?= e(mb_strtoupper(mb_substr($uname,0,1,'UTF-8'),'UTF-8')) ?></div>
 <?php else: ?>
 <div class="_avatarFallback_8i957"><?= e(mb_strtoupper(mb_substr($uname,0,1,'UTF-8'),'UTF-8')) ?></div>
 <?php endif; ?>
 <span class="_stateDot_8i957" title="Активен"></span>
 </div>
 <div class="_identity_8i957_45">
 <div class="_nameRow_8i957">
 <h1 class="_name_8i957"><?= e($uname) ?></h1>
 <?php
 // Огонёк сразу после ника
 if (!empty($spFlameCount) && (int)$spFlameCount > 0 && function_exists('nm_staff_flame_render')) {
 echo nm_staff_flame_render((int)$spFlameCount);
 }
 $__badgeCatHero = function_exists('nm_staff_badge_catalog') ? nm_staff_badge_catalog() : [];
 $__heroBadgeHtml = '';
 if (!empty($spBadges) && $__badgeCatHero !== [] && function_exists('nm_staff_badge_render')) {
 foreach ($spBadges as $bk) {
 if (empty($__badgeCatHero[$bk])) {
 continue;
 }
 $__heroBadgeHtml .= nm_staff_badge_render($bk, $__badgeCatHero[$bk], 'icon');
 }
 }
 if ($__heroBadgeHtml !== ''):
 ?>
 <span class="_spBadges_8i957" aria-label="Значки"><?= $__heroBadgeHtml ?></span>
 <?php endif; ?>
 <span class="_lvlBadge_8i957"><?= (int)$slvl ?> LVL</span>
 </div>
 <div class="_roleLine_8i957"><?= e($slabel) ?><?= $pid !== '' ? ' · #'.$pid : '' ?></div>
 <div class="_chips_8i957_50">
 <span class="_chip_8i957_50 _chip_active_8i957_57">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="8"/></svg>
 Активен
 </span>
 <span class="_chip_8i957_50">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg>
 <?= e($slabel) ?>
 </span>
 <span class="_chip_8i957_50">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
 <?= (int)$daysInTeam ?> дней в команде
 </span>
 </div>
 <div class="_links_8i957_65">
 <?php if (!empty($spCanEdit)): ?>
 <button type="button" id="spEditBtn" class="_spEditBtn">
 <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
 Редактировать
 </button>
 <?php endif; ?> <?php if ($pid !== ''): ?>
 <a href="/users/<?= e($pid) ?>/" target="_blank" rel="noopener noreferrer">
 <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
 Профиль
 </a>
 <?php endif; ?>
 <button type="button" onclick="<?= e($copyJs) ?>;if(window.adToast)adToast('Ник скопирован','ok');">
 <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
 Скопировать ник
 </button>
 </div>
 </div>
 <div class="_ring_8i957_74" role="img" aria-label="<?= (int)$slvl ?> уровень">
 <svg viewBox="0 0 120 120" aria-hidden="true">
 <circle class="_ringTrack_8i957_76" cx="60" cy="60" r="52"></circle>
 <circle class="_ringBar_8i957_77" cx="60" cy="60" r="52"
 stroke="<?= e($ringColor) ?>"
 stroke-dasharray="<?= e(number_format($circ, 3, '.', '')) ?>"
 stroke-dashoffset="<?= e(number_format($dashOff, 3, '.', '')) ?>"></circle>
 </svg>
 <div class="_ringText_8i957_79">
 <?php if ($slvl >= 11): ?>
 <span class="lvl-num" style="font-size:14px;color:<?= e($ringColor) ?>">MAX</span>
 <span class="lvl-label">уровень</span>
 <?php else: ?>
 <span class="lvl-num"><?= (int)$slvl ?></span>
 <span class="lvl-label">уровень</span>
 <?php endif; ?>
 </div>
 </div>
 </div>
 </section>

 <div class="_summary_8i957_91">
 <div class="_discipline_8i957_92">
 <div class="_penalty_8i957_96">
 <div class="_penaltyHead_8i957_97">
 <span class="_penaltyLabel_8i957_98">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
 Выговоры
 </span>
 <span class="_penaltyValue_8i957_100"><?= (int)$rShow ?><small>/3</small></span>
 </div>
 <div class="_segments_8i957_105" aria-hidden="true">
 <?php for ($i=0;$i<3;$i++): ?><span class="_segment_8i957_105<?= $i < $rShow ? ' on' : '' ?>"></span><?php endfor; ?>
 </div>
 </div>
 <div class="_penalty_8i957_96">
 <div class="_penaltyHead_8i957_97">
 <span class="_penaltyLabel_8i957_98">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
 Предупреждения
 </span>
 <span class="_penaltyValue_8i957_100"><?= (int)$wShow ?><small>/2</small></span>
 </div>
 <div class="_segments_8i957_105" aria-hidden="true">
 <?php for ($i=0;$i<2;$i++): ?><span class="_segment_8i957_105<?= $i < $wShow ? ' on-p' : '' ?>"></span><?php endfor; ?>
 </div>
 </div>
 <div class="_penalty_8i957_96">
 <div class="_penaltyHead_8i957_97">
 <span class="_penaltyLabel_8i957_98">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
 Жалобы
 </span>
 <span class="_penaltyValue_8i957_100"><?= (int)$jCnt ?><small>/3</small></span>
 </div>
 <div class="_segments_8i957_105" aria-hidden="true">
 <?php for ($i=0;$i<3;$i++): ?><span class="_segment_8i957_105<?= $i < $jCnt ? ' on-j' : '' ?>"></span><?php endfor; ?>
 </div>
 </div>
 </div>
 <div class="_kpis_8i957_114">
 <div class="_kpi_8i957_114 _kpi_success_8i957_125">
 <span class="_kpiIcon_8i957_127">
 <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
 </span>
 <div>
 <span class="_kpiLabel_8i957_132">Онлайн / неделя</span>
 <span class="_kpiValue_8i957_133"><?= e($onlineFmt) ?></span>
 <span class="_kpiHint_8i957_134">текущая неделя</span>
 </div>
 </div>
 <div class="_kpi_8i957_114 _kpi_info_8i957_123">
 <span class="_kpiIcon_8i957_127">
 <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
 </span>
 <div>
 <span class="_kpiLabel_8i957_132">Тикеты / неделя</span>
 <span class="_kpiValue_8i957_133"><?= (int)$ticketsWeek ?></span>
 <span class="_kpiHint_8i957_134">закрыто из БД</span>
 </div>
 </div>
 <div class="_kpi_8i957_114 _kpi_warning_8i957_124">
 <span class="_kpiIcon_8i957_127">
 <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/><path d="M7 6h1v4"/><path d="M16 16h1v4"/></svg>
 </span>
 <div>
 <span class="_kpiLabel_8i957_132">Баллы</span>
 <span class="_kpiValue_8i957_133"><?= (int)$points ?></span>
 <span class="_kpiHint_8i957_134">карьерные · админ <?= (int)($spAdminPoints ?? 0) ?></span>
 </div>
 </div>
 <div class="_kpi_8i957_114">
 <span class="_kpiIcon_8i957_127">
 <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h4v-4h4v-4h4V9h4V3"/></svg>
 </span>
 <div>
 <span class="_kpiLabel_8i957_132">Дней на уровне</span>
 <span class="_kpiValue_8i957_133"><?= (int)$daysOn ?></span>
 <span class="_kpiHint_8i957_134"><?= $need > 0 ? ('норма '.$need.' дн.') : 'без нормы' ?></span>
 </div>
 </div>
 </div>
 </div>

 <div class="_tabs_8i957_137" role="tablist" id="nmSpTabs">
 <button type="button" role="tab" data-tab="overview" aria-selected="true" class="_tab_8i957_137 _tabActive_8i957_154">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2.5"/><path d="M14 10h4M14 14h3"/></svg>
 <span>Обзор</span>
 </button>
 <button type="button" role="tab" data-tab="stats" aria-selected="false" class="_tab_8i957_137">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 20V10M12 20V4M6 20v-6"/></svg>
 <span>Статистика</span>
 </button>
 <?php if (!empty($spHistCanView)): ?>
 <button type="button" role="tab" data-tab="history" aria-selected="false" class="_tab_8i957_137">
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 3"/></svg>
 <span>История</span>
 </button>
 <?php endif; ?>
 </div>

 <div class="_tabBody_8i957_156">
 <div class="_tabPane_8i957 is-on" data-pane="overview">
 <div class="_overview_8i957_159">
 <div class="_col_8i957_160">
 <section class="_panel_8i957_161" style="--i:0">
 <header class="_panelHead_8i957_165"><h3>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><circle cx="8" cy="12" r="2.5"/><path d="M14 10h4M14 14h3"/></svg>
 Профиль
 </h3></header>
 <div class="_facts_8i957_176">
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Должность</span><span class="_factValue_8i957_185" id="spFactPosition"><?= e($spPosition) ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.78 7.78 5.5 5.5 0 0 1 7.78-7.78zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Доступ</span><span class="_factValue_8i957_185"><?= e($spAccess) ?></span></div>
 </div>
 <?php if (!empty($spBadges)): ?>
 <?php $__badgeCatFacts = function_exists('nm_staff_badge_catalog') ? nm_staff_badge_catalog() : []; ?>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg></span>
 <div class="_factBody_8i957_183">
 <span class="_factLabel_8i957_184">Значки</span>
 <span class="_factValue_8i957_185" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:4px">
 <?php foreach ($spBadges as $bk):
 if (empty($__badgeCatFacts[$bk])) continue;
 if (function_exists('nm_staff_badge_render')) {
 echo nm_staff_badge_render($bk, $__badgeCatFacts[$bk], 'pill');
 }
 endforeach; ?>
 </span>
 </div>
 </div>
 <?php endif; ?>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Причина назначения</span><span class="_factValue_8i957_185" id="spFactReason"><?= e($spReason) ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">День рождения</span><span class="_factValue_8i957_185" id="spFactBirthday"><?= e($spBirthday) ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Отдел</span><span class="_factValue_8i957_185" id="spFactDept"><?= e($spDept) ?></span></div>
 </div>
 <?php if ($spTelegram !== ''): ?>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22 11 13 2 9l20-7z"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Telegram</span><span class="_factValue_8i957_185" id="spFactTg">@<?= e($spTelegram) ?></span></div>
 </div>
 <?php endif; ?>
 <?php if ($spNotes !== ''): ?>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M16 13H8"/><path d="M16 17H8"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Заметка</span><span class="_factValue_8i957_185" id="spFactNotes"><?= e($spNotes) ?></span></div>
 </div>
 <?php endif; ?>
 </div>
 </section>
 </div>
 <div class="_col_8i957_160">
 <section class="_panel_8i957_161" style="--i:1">
 <header class="_panelHead_8i957_165"><h3>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/></svg>
 Карьера
 </h3></header>
 <ol class="_career_8i957_189">
 <li class="_careerDone_8i957_193">
 <span class="_careerDot_8i957_194">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
 </span>
 <div>
 <strong>Назначен</strong>
 <span><?= e($staffSince !== '' ? date('d.m.Y', strtotime($staffSince)) : ' - ') ?> · вступление</span>
 <small><?= (int)$daysInTeam ?> <?= (int)$daysInTeam === 1 ? 'день' : (((int)$daysInTeam >= 2 && (int)$daysInTeam <= 4) ? 'дня' : 'дней') ?> в команде</small>
 </div>
 </li>
 <li class="_careerDone_8i957_193">
 <span class="_careerDot_8i957_194">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5"/><path d="m5 12 7-7 7 7"/></svg>
 </span>
 <div>
 <strong>Текущий уровень - <?= (int)$slvl ?></strong>
 <span>с <?= e($staffSince !== '' ? date('d.m.Y', strtotime($staffSince)) : ' - ') ?></span>
 <small><?= (int)$daysOn ?> <?= (int)$daysOn === 1 ? 'день' : (((int)$daysOn >= 2 && (int)$daysOn <= 4) ? 'дня' : 'дней') ?> на уровне</small>
 </div>
 </li>
 <?php if ($nextLvl !== null): ?>
 <li class="_careerNext_8i957_199">
 <span class="_careerDot_8i957_194">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
 </span>
 <div>
 <strong>Повышение до <?= (int)$nextLvl ?></strong>
 <span><?php
 if ($promoDate) {
 echo '≈ ' . e($promoDate);
 if ($left !== null && $left > 0) echo ' · через ' . (int)$left . ' ' . ((int)$left === 1 ? 'день' : (((int)$left >= 2 && (int)$left <= 4) ? 'дня' : 'дней'));
 elseif ($left === 0) echo ' · доступно';
 } else {
 echo 'по решению руководства';
 }
 ?></span>
 <small><?= $needDays > 0 ? ('Нужно ' . (int)$needDays . ' дн. на уровне') : 'Норма не задана' ?></small>
 </div>
 </li>
 <?php else: ?>
 <li class="_careerNext_8i957_199">
 <span class="_careerDot_8i957_194">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 8l5 5 5-8 5 8 5-5v11H2z"/></svg>
 </span>
 <div>
 <strong><?= $slvl >= 11 ? 'Максимальный уровень' : ('Уровень ' . (int)$slvl) ?></strong>
 <span>Дальнейший рост - по решению платформы</span>
 <small><?= (int)$slvl ?> LVL</small>
 </div>
 </li>
 <?php endif; ?>
 </ol>
 </section>

 <section class="_panel_8i957_161" style="--i:2;margin-top:12px">
 <header class="_panelHead_8i957_165"><h3>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12h4l2-8 4 16 2-8h6"/></svg>
 Активность
 </h3></header>
 <div class="_facts_8i957_176">
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Онлайн за неделю</span><span class="_factValue_8i957_185"><?= e($onlineFmt) ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Тикеты за неделю</span><span class="_factValue_8i957_185"><?= (int)$ticketsWeek ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Обновлено</span><span class="_factValue_8i957_185"><?= e(date('d.m.Y H:i')) ?></span></div>
 </div>
 <div class="_fact_8i957_176">
 <span class="_factIcon_8i957_179"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></span>
 <div class="_factBody_8i957_183"><span class="_factLabel_8i957_184">Выговоры / предупреждения</span><span class="_factValue_8i957_185"><?= (int)$rShow ?> / <?= (int)$wShow ?></span></div>
 </div>
 </div>
 </section>
 </div>
 </div>
 </div>

 <div class="_tabPane_8i957" data-pane="stats">
 <div class="_statsGrid_8i957">
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
 Онлайн
 </h4>
 <div class="_statBig_8i957"><?= e($onlineFmt) ?></div>
 <div class="_statSub_8i957">за текущую неделю · норма 21 ч</div>
 </div>
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
 Тикеты
 </h4>
 <div class="_statBig_8i957"><?= (int)$ticketsWeek ?></div>
 <div class="_statSub_8i957">закрыто / обработано за неделю (БД)</div>
 </div>
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="8" r="6"/><path d="M18.09 10.37A6 6 0 1 1 10.34 18"/></svg>
 Баллы
 </h4>
 <div class="_statBig_8i957"><?= (int)$points ?></div>
 <div class="_statSub_8i957">карьерные очки</div>
 </div>
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 21h4v-4h4v-4h4V9h4V3"/></svg>
 Уровень
 </h4>
 <div class="_statBig_8i957"><?= (int)$slvl ?> <small style="font-size:14px;color:rgba(255,255,255,.45)">/ 11</small></div>
 <div class="_statSub_8i957"><?= (int)$daysOn ?> дн. на уровне<?= $need > 0 ? ' · норма '.$need : '' ?></div>
 </div>
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
 В команде
 </h4>
 <div class="_statBig_8i957"><?= (int)$daysInTeam ?></div>
 <div class="_statSub_8i957">дней с <?= e($staffSince !== '' ? date('d.m.Y', strtotime($staffSince)) : ' - ') ?></div>
 </div>
 <div class="_statCard_8i957">
 <h4>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
 Дисциплина
 </h4>
 <div class="_statBig_8i957"><?= (int)$rShow ?> / <?= (int)$wShow ?></div>
 <div class="_statSub_8i957">выговоры / предупреждения</div>
 </div>
 </div>
 </div>

 <?php if (!empty($spHistCanView)): ?>
 <div class="_tabPane_8i957" data-pane="history">
 <section class="_panel_8i957_161" style="--i:0">
 <header class="_panelHead_8i957_165"><h3>
 <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 3"/></svg>
 История изменений
 </h3></header>
 <?php if (empty($spHistRows)): ?>
 <div class="_histEmpty_8i957">Записей в истории пока нет (наказания, должности, баллы).</div>
 <?php else: ?>
 <ol class="_timeline_8i957">
 <?php foreach ($spHistRows as $__hi => $__h):
 $__title = trim((string)($__h['title'] ?? 'Событие'));
 $__reason = trim((string)($__h['reason'] ?? $__h['details'] ?? ''));
 $__by = trim((string)($__h['issuer_username'] ?? $__h['admin_name'] ?? ''));
 if ($__by === '' && !empty($__h['issuer_id'])) $__by = '#' . (int)$__h['issuer_id'];
 if ($__by === '') $__by = ' - ';
 $__dtRaw = (string)($__h['created_at'] ?? '');
 $__dt = $__dtRaw !== '' ? date('d.m.Y H:i', strtotime($__dtRaw)) : ' - ';
 $__dotCls = (string)($__h['dot'] ?? 'role');
 if (!in_array($__dotCls, ['warn','rep','points','role'], true)) $__dotCls = 'role';
 ?>
 <li style="--i: <?= (int)$__hi ?>">
 <span class="_tlDot_8i957 <?= e($__dotCls) ?>" aria-hidden="true"></span>
 <div class="_tlCard_8i957">
 <div class="_tlTop_8i957">
 <strong><?= e($__title) ?></strong>
 <time class="text-faint"><?= e($__dt) ?></time>
 </div>
 <?php if ($__reason !== ''): ?>
 <p><?= e($__reason) ?></p>
 <?php endif; ?>
 <span class="_tlBy_8i957">
 <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
 <?= e($__by) ?>
 </span>
 </div>
 </li>
 <?php endforeach; ?>
 </ol>
 <nav class="_pagination_8i957" aria-label="Страницы">
 <span class="_info">Всего: <?= (int)$spHistTotal ?></span>
 <div class="_pages">
 <?php
 $__base = '/root/admin/staff_profile?uid=' . (int)$su['id'] . '&hist_page=';
 $__prev = max(1, $spHistPage - 1);
 $__next = min($spHistPages, $spHistPage + 1);
 ?>
 <?php if ($spHistPage <= 1): ?>
 <span class="_page _disabled" aria-label="Назад">‹</span>
 <?php else: ?>
 <a href="<?= e($__base . $__prev) ?>#nmSpTabs" class="_page" aria-label="Назад">‹</a>
 <?php endif; ?>
 <?php
 $__from = max(1, $spHistPage - 2);
 $__to = min($spHistPages, $spHistPage + 2);
 for ($__p = $__from; $__p <= $__to; $__p++):
 ?>
 <?php if ($__p === $spHistPage): ?>
 <span class="_page _current" aria-current="page"><?= (int)$__p ?></span>
 <?php else: ?>
 <a href="<?= e($__base . $__p) ?>#nmSpTabs" class="_page"><?= (int)$__p ?></a>
 <?php endif; ?>
 <?php endfor; ?>
 <?php if ($spHistPage >= $spHistPages): ?>
 <span class="_page _disabled" aria-label="Вперёд">›</span>
 <?php else: ?>
 <a href="<?= e($__base . $__next) ?>#nmSpTabs" class="_page" aria-label="Вперёд">›</a>
 <?php endif; ?>
 </div>
 </nav>
 <?php endif; ?>
 </section>
 </div>
 <?php endif; ?>
 </div>
 </div>
 <script>
 (function(){
 var root=document.getElementById('nmStaffProfile'); if(!root) return;
 var tabs=root.querySelector('#nmSpTabs');
 if(!tabs) return;
 function activate(id){
 if(!id) return;
 tabs.querySelectorAll('button').forEach(function(b){
 var on = b.getAttribute('data-tab')===id;
 b.classList.toggle('_tabActive_8i957_154', on);
 b.setAttribute('aria-selected', on ? 'true':'false');
 });
 root.querySelectorAll('._tabPane_8i957').forEach(function(p){
 p.classList.toggle('is-on', p.getAttribute('data-pane')===id);
 });
 }
 tabs.addEventListener('click', function(e){
 var btn=e.target.closest('button[data-tab]'); if(!btn) return;
 activate(btn.getAttribute('data-tab'));
 });
 try {
 var q = new URLSearchParams(window.location.search);
 if (q.get('hist_page') || window.location.hash === '#nmSpTabs') {
 if (tabs.querySelector('button[data-tab="history"]')) activate('history');
 }
 } catch (err) {}
 })();
 </script>

 <?php if (!empty($spCanEdit)): ?>
 <div class="sp-modal-bg" id="spEditModal" role="dialog" aria-modal="true" aria-labelledby="spEditTitle">
 <div class="sp-modal-card">
 <h3 id="spEditTitle">Редактировать staff-профиль</h3>
 <p class="sp-sub">Должность, причина назначения, день рождения, отдел, Telegram и внутренняя заметка. Доступ (уровень) меняется через роли.</p>
 <form method="post" action="/root/admin/staff_profile?uid=<?= (int)$su['id'] ?>" autocomplete="off">
 <input type="hidden" name="csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>" />
 <input type="hidden" name="staff_profile_meta_save" value="1" />
 <input type="hidden" name="staff_profile_uid" value="<?= (int)$su['id'] ?>" />

 <div class="sp-field">
 <label>Доступ (только просмотр)</label>
 <div class="sp-readonly"><?= e($spAccess) ?> · <?= (int)$slvl ?> LVL · <code><?= e($sb) ?></code></div>
 </div>

 <div class="sp-modal-grid">
 <div class="sp-field">
 <label for="sp_position_title">Должность</label>
 <input type="text" id="sp_position_title" name="sp_position_title" value="<?= e($spPosition) ?>" maxlength="255" placeholder="Например: ГС Мафий | Помощник СХ" />
 </div>
 <div class="sp-field">
 <label for="sp_assign_reason">Причина назначения</label>
 <input type="text" id="sp_assign_reason" name="sp_assign_reason" value="<?= e($spReason !== ' - ' ? $spReason : '') ?>" maxlength="255" placeholder="Восстановление / перевод / найм" />
 </div>
 <div class="sp-field">
 <label for="sp_birthday">День рождения</label>
 <input type="date" id="sp_birthday" name="sp_birthday" value="<?= e(($spBirthdayRaw !== '' && $spBirthdayRaw !== '0000-00-00') ? substr($spBirthdayRaw, 0, 10) : '') ?>" />
 <div class="sp-modal-hint">Отображается в блоке «Профиль»</div>
 </div>
 <div class="sp-field">
 <label for="sp_department">Отдел</label>
 <input type="text" id="sp_department" name="sp_department" value="<?= e($spDept !== ' - ' ? $spDept : '') ?>" maxlength="64" placeholder="support / moderation / hr …" />
 </div>
 <div class="sp-field">
 <label for="sp_telegram">Telegram</label>
 <input type="text" id="sp_telegram" name="sp_telegram" value="<?= e($spTelegram) ?>" maxlength="64" placeholder="@username" />
 </div>
 <div class="sp-field">
 <label>Public ID</label>
 <div class="sp-readonly"><?= e($pid !== '' ? $pid : ' - ') ?></div>
 </div>
 </div>

 <div class="sp-field">
 <label for="sp_notes">Внутренняя заметка</label>
 <textarea id="sp_notes" name="sp_notes" maxlength="2000" placeholder="Комментарий для администрации (виден в staff-профиле)"><?= e($spNotes) ?></textarea>
 </div>

 <?php
 $__canFlameEdit = (function_exists('nm_admin_level') && (int)nm_admin_level($viewerBadge) >= 9)
 || !empty($GLOBALS['nm_admin_full_access'])
 || !empty($viewerIsSystem);
 ?>
 <?php if ($__canFlameEdit): ?>
 <div class="sp-field" style="margin-top:14px">
 <label for="sp_flame_count">Огонёк (серия дней)</label>
 <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
 <input type="number" id="sp_flame_count" name="sp_flame_count" min="0" max="999999" step="1"
 value="<?= (int)($spFlameCount ?? 0) ?>"
 style="width:140px;box-sizing:border-box;padding:11px 12px;border-radius:10px;border:1px solid #2a2a2e;background:#0c0c10;color:#e8e8ea;font-size:.95rem;font-family:inherit" />
 <span id="spFlamePreview" style="display:inline-flex;align-items:center">
 <?php
 if (function_exists('nm_staff_flame_render') && (int)($spFlameCount ?? 0) > 0) {
 echo nm_staff_flame_render((int)$spFlameCount);
 } else {
 echo '<span style="color:#6b6b73;font-size:.85rem">нет серии</span>';
 }
 ?>
 </span>
 </div>
 <div class="sp-modal-hint" style="margin-top:6px">
 1-99: белый→жёлтый→оранжевый. С 100 свой цвет: 100 жёлтый · 200 зелёный · 300 голубой · 400 синий · 500 фиолетовый · 600 розовый · 700 красный · 800 алый · 900 пурпур · 1000+ ∞.
 Можно выдать или сбросить (0).
 </div>
 </div>
 <script>
 (function(){
 var inp = document.getElementById('sp_flame_count');
 var prev = document.getElementById('spFlamePreview');
 if(!inp || !prev) return;
 function tier(c){
 c = Math.max(0, parseInt(c,10)||0);
 if(c<=0) return {color:'rgba(255,255,255,.35)', text:'нет серии', inf:false, ms:0};
 if(c>=1000) return {color:'#c084fc', text:String(c), inf:true, ms:1000};
 var ms = Math.floor(c/100)*100;
 if(ms>=100){
 var map = {
 100:'#fde047', 200:'#4ade80', 300:'#22d3ee',
 400:'#3b82f6', 500:'#8b5cf6', 600:'#ec4899',
 700:'#ef4444', 800:'#ff1a1a', 900:'#f0abfc'
 };
 return {color: map[ms]||'#ff1a1a', text:String(c), inf:false, ms:ms};
 }
 if(c>=61) return {color:'#f97316', text:String(c), inf:false, ms:0};
 if(c>=31) return {color:'#fb923c', text:String(c), inf:false, ms:0};
 if(c>=11) return {color:'#fbbf24', text:String(c), inf:false, ms:0};
 if(c>=3) return {color:'#facc15', text:String(c), inf:false, ms:0};
 return {color:'#ffffff', text:String(c), inf:false, ms:0};
 }
 function fireSvg(inf){
 if(inf){
 return '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 12c0-2.5 1.8-4.5 4-4.5 3.5 0 5 4.5 8 4.5 2.2 0 4-2 4-4.5S20.2 3 18 3c-3 0-4.5 4.5-8 4.5C7.8 7.5 6 5.5 6 3"/><path d="M6 12c0 2.5 1.8 4.5 4 4.5 3.5 0 5-4.5 8-4.5 2.2 0 4 2 4 4.5S20.2 21 18 21c-3 0-4.5-4.5-8-4.5C7.8 16.5 6 18.5 6 21"/></svg>';
 }
 return '<svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor"><path d="M12 22c4-2.2 6.5-6 6.5-10.2 0-3.8-2.2-6.6-4.4-8.6-1.1 3.2-2.7 4.3-2.7 4.3S10.3 5.4 9.6 2.5C7 5.2 5.5 8.4 5.5 11.8 5.5 16 8 19.8 12 22z"/></svg>';
 }
 function refresh(){
 var t = tier(inp.value);
 if(t.text==='нет серии'){
 prev.innerHTML = '<span style="color:#6b6b73;font-size:.85rem">нет серии</span>';
 return;
 }
 prev.innerHTML = '<span class="_spFlame_8i957" style="color:'+t.color+';background:color-mix(in srgb,'+t.color+' 18%,transparent);border:1px solid color-mix(in srgb,'+t.color+' 45%,transparent)"><span class="_spFlameIcon_8i957">'+fireSvg(t.inf)+'</span><span class="_spFlameNum_8i957">'+t.text+'</span></span>';
 }
 inp.addEventListener('input', refresh);
 inp.addEventListener('change', refresh);
 })();
 </script>
 <?php endif; ?>

 <div class="sp-modal-actions">
 <button type="button" class="ad-btn" id="spEditCancel">Отмена</button>
 <button type="submit" class="ad-btn ad-btn-primary">Сохранить изменения</button>
 </div>
 </form>
 </div>
 </div>
 <script>
 (function(){
 var btn = document.getElementById('spEditBtn');
 var modal = document.getElementById('spEditModal');
 var cancel = document.getElementById('spEditCancel');
 if (btn && modal) {
 function openModal(){ modal.classList.add('open'); document.body.style.overflow = 'hidden'; }
 function closeModal(){ modal.classList.remove('open'); document.body.style.overflow = ''; }
 btn.addEventListener('click', openModal);
 if (cancel) cancel.addEventListener('click', closeModal);
 modal.addEventListener('click', function(e){ if (e.target === modal) closeModal(); });
 document.addEventListener('keydown', function(e){
 if (e.key === 'Escape' && modal.classList.contains('open')) closeModal();
 });
 }
 })();
 </script>
 <?php endif; ?>

 <div id="nmFlameFloatTip" aria-hidden="true"></div>
 <script>
 (function(){
 var tip = document.getElementById('nmFlameFloatTip');
 if (!tip) return;
 function hide(){ tip.classList.remove('is-on'); }
 function show(el){
 var t = el.getAttribute('data-tip') || '';
 var s = el.getAttribute('data-tip-sub') || '';
 tip.innerHTML = '<strong></strong><em></em>';
 var st = tip.querySelector('strong');
 var em = tip.querySelector('em');
 if (st) st.textContent = t;
 if (em) em.textContent = s;
 tip.classList.add('is-on');
 var r = el.getBoundingClientRect();
 var tw = tip.offsetWidth || 220;
 var th = tip.offsetHeight || 64;
 var left = r.left + r.width/2 - tw/2;
 var top = r.top - th - 12;
 if (left < 8) left = 8;
 if (left + tw > window.innerWidth - 8) left = window.innerWidth - tw - 8;
 if (top < 8) top = r.bottom + 12;
 tip.style.left = left + 'px';
 tip.style.top = top + 'px';
 }
 document.querySelectorAll('._spFlame_8i957').forEach(function(el){
 el.addEventListener('mouseenter', function(){ show(el); });
 el.addEventListener('mouseleave', hide);
 el.addEventListener('focus', function(){ show(el); });
 el.addEventListener('blur', hide);
 });
 window.addEventListener('scroll', hide, true);
 window.addEventListener('resize', hide);
 })();
 </script>

 <?php } ?>


 <?php elseif ($section === 'staff_issue'): ?>
 <?php
 $siSub = preg_replace('/[^a-z_]/', '', (string)($_GET['sub'] ?? 'roles'));
 if (!in_array($siSub, ['roles', 'discipline', 'points'], true)) $siSub = 'roles';
 $siLvl = function_exists('nm_admin_level') ? (int)nm_admin_level($viewerBadge) : 0;
 $siCanRoles = $siLvl >= 6 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 $siCanDisc = $siLvl >= 7 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem)
 || (function_exists('nm_is_red_admin_username') && nm_is_red_admin_username($viewerUsername ?? ''));
 $siCanPoints = $siLvl >= 5 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 $posAssignable = function_exists('nm_roles_extended') ? nm_assignable_roles($viewerBadge, nm_roles_extended()) : [];
 $__psId = 'cselect_staff_issue';
 $__pGroups = [];
 foreach ($posAssignable as $code => $info) {
 if ($code === 'founder') continue;
 $gl = $info['group_label'] ?? ('LVL ' . (int)($info['level'] ?? 0));
 $__pGroups[$gl][$code] = $info;
 }
 $__firstCode = ''; $__firstLab = 'Выберите должность';
 foreach ($__pGroups as $items) {
 foreach ($items as $code => $info) {
 $__firstCode = $code;
 $__firstLab = (string)($info['label'] ?? $code);
 break 2;
 }
 }
 $pointsLog = [];
 if ($siCanPoints && function_exists('nm_admin_points_ensure')) {
 nm_admin_points_ensure($pdo);
 try {
 $pointsLog = $pdo->query(
 "SELECT l.*, u.username, u.public_id FROM nm_admin_points_log l
 LEFT JOIN users u ON u.id = l.user_id
 ORDER BY l.id DESC LIMIT 40"
 )->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $pointsLog = []; }
 }
 ?>
 <style>
 .si-tabs{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px}
 .si-tab{display:inline-flex;align-items:center;gap:8px;padding:10px 14px;border-radius:12px;border:1px solid rgba(255,255,255,.1);background:rgba(255,255,255,.03);color:rgba(255,255,255,.65);text-decoration:none;font-weight:700;font-size:13px}
 .si-tab:hover{color:#fff;border-color:rgba(255,255,255,.2)}
 .si-tab.active{background:rgba(59,130,246,.18);border-color:rgba(59,130,246,.4);color:#93c5fd}
 .si-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
 @media(max-width:900px){.si-grid{grid-template-columns:1fr}}
 .si-card{border-radius:16px;border:1px solid rgba(255,255,255,.08);background:rgba(255,255,255,.03);padding:16px 18px}
 .si-card h3{margin:0 0 6px;font-size:15px;font-weight:800}
 .si-card .hint{font-size:12px;color:rgba(255,255,255,.45);margin:0 0 12px;line-height:1.4}
 </style>
 <div class="ad-header">
 <h1 class="ad-title">Выдача staff</h1>
 <div class="ad-sub">Роли · наказания · админ-баллы - в одном разделе</div>
 </div>
 <?php if (!empty($_GET['ok'])): ?>
 <div class="ad-flash ad-flash-success" style="margin-bottom:12px">Сохранено<?= isset($_GET['bal']) ? ' · баланс: ' . (int)$_GET['bal'] : '' ?></div>
 <?php endif; ?>
 <?php if (!empty($_GET['err'])): ?>
 <div class="ad-flash ad-flash-error" style="margin-bottom:12px"><?= e((string)$_GET['err']) ?></div>
 <?php endif; ?>
 <div class="si-tabs">
 <a class="si-tab <?= $siSub==='roles'?'active':'' ?>" href="/root/admin/staff_issue?sub=roles">Роли</a>
 <a class="si-tab <?= $siSub==='discipline'?'active':'' ?>" href="/root/admin/staff_issue?sub=discipline">Наказания</a>
 <a class="si-tab <?= $siSub==='points'?'active':'' ?>" href="/root/admin/staff_issue?sub=points">Админ-баллы</a>
 <a class="si-tab" href="/root/admin/clearance_tasks">Задания на снятие</a>
 </div>

 <?php if ($siSub === 'roles'): ?>
 <?php if (!$siCanRoles): ?>
 <div class="ad-empty">Нужен 6+ уровень для выдачи ролей.</div>
 <?php else: ?>
 <div class="si-card">
 <h3>Выдача должности</h3>
 <p class="hint">Публичный ID (8 цифр) и роль из доступных вам по иерархии.</p>
 <form method="post" action="/root/admin/staff_issue?sub=roles" style="display:grid;grid-template-columns:1fr 1.4fr auto;gap:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="position_assign" value="1" />
 <input type="hidden" name="return_to" value="/root/admin/staff_issue?sub=roles" />
 <div>
 <label class="ad-label">Public ID</label>
 <input class="tk-input" name="position_public_id" required placeholder="00001234" />
 </div>
 <div>
 <label class="ad-label">Должность</label>
 <div class="nm-cselect" id="<?= e($__psId) ?>">
 <input type="hidden" name="position_badge" value="<?= e($__firstCode) ?>" required />
 <button type="button" class="nm-cselect-btn" onclick="nmCSelectToggle('<?= e($__psId) ?>')">
 <span class="nm-cselect-val"><?= e($__firstLab) ?></span>
 <span style="opacity:.5">▾</span>
 </button>
 <div class="nm-cselect-menu">
 <?php if (!$__pGroups): ?>
 <div class="nm-cselect-item" style="opacity:.5">Нет доступных должностей</div>
 <?php endif; ?>
 <?php foreach ($__pGroups as $gl => $items): ?>
 <div class="nm-cselect-group"><?= e($gl) ?></div>
 <?php foreach ($items as $code => $info):
 $lab = (string)($info['label'] ?? $code);
 ?>
 <div class="nm-cselect-item <?= $code===$__firstCode?'active':'' ?>" data-value="<?= e($code) ?>" onclick="nmCSelectPick('<?= e($__psId) ?>','<?= e($code) ?>','<?= e($lab) ?>')">
 <?= e($lab) ?>
 </div>
 <?php endforeach; ?>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 <button class="ad-btn ad-btn-primary" type="submit">Выдать</button>
 </form>
 <p class="hint" style="margin-top:12px">Полный список ролей: <a class="ad-user-link" href="/root/admin/manage_roles">manage_roles</a></p>
 </div>
 <?php endif; ?>

 <?php elseif ($siSub === 'discipline'): ?>
 <?php if (!$siCanDisc): ?>
 <div class="ad-empty">Нужен 7+ уровень для выдачи наказаний.</div>
 <?php else: ?>
 <div class="nm-issue-grid">
 <div class="nm-issue-card">
 <h3><span class="nm-issue-chip y">Предупреждение</span></h3>
 <p class="lead">Жёлтая санкция. Третье предупреждение обычно переходит в выговор по регламенту.</p>
 <form method="post" action="/root/admin/discipline">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="issue_warn" />
 <input type="hidden" name="return_to" value="/root/admin/staff_issue?sub=discipline" />
 <div class="field"><label>User ID / Public ID</label>
 <input class="tk-input" name="target_user_id" required placeholder="id или 8 цифр" /></div>
 <div class="field"><label>Причина</label>
 <input class="tk-input" name="reason" required placeholder="Кратко и по факту" /></div>
 <div class="nm-issue-actions">
 <button class="nm-issue-btn warn" type="submit">Выдать предупреждение</button>
 </div>
 </form>
 </div>
 <div class="nm-issue-card">
 <h3><span class="nm-issue-chip r">Выговор</span></h3>
 <p class="lead">Красная санкция. Фиксируется в журнале и влияет на повышение.</p>
 <form method="post" action="/root/admin/discipline">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="issue_reprimand" />
 <input type="hidden" name="return_to" value="/root/admin/staff_issue?sub=discipline" />
 <div class="field"><label>User ID / Public ID</label>
 <input class="tk-input" name="target_user_id" required placeholder="id или 8 цифр" /></div>
 <div class="field"><label>Причина</label>
 <input class="tk-input" name="reason" required placeholder="Кратко и по факту" /></div>
 <div class="nm-issue-actions">
 <button class="nm-issue-btn danger" type="submit">Выдать выговор</button>
 </div>
 </form>
 </div>
 </div>
 <p class="hint" style="margin-top:12px"><a class="ad-user-link" href="/root/admin/discipline">Журнал наказаний</a> · <a class="ad-user-link" href="/root/admin/clearance_tasks">Задания на снятие</a></p>
 <?php endif; ?>

 <?php else: /* points */ ?>
 <?php if (!$siCanPoints): ?>
 <div class="ad-empty">Нужен 5+ уровень для выдачи админ-баллов.</div>
 <?php else: ?>
 <div class="nm-issue-card" style="max-width:920px">
 <h3><span class="nm-issue-chip g">Админ-баллы</span></h3>
 <p class="lead">Положительное число - начислить, отрицательное - списать. Баллы пишутся в users.admin_points и в журнал nm_admin_points_log.</p>
 <form method="post" action="/root/admin/staff_issue?sub=points" style="display:grid;grid-template-columns:1.2fr .7fr 1.4fr auto;gap:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_admin_points_issue" value="1" />
 <input type="hidden" name="return_to" value="/root/admin/staff_issue?sub=points" />
 <div class="field" style="margin:0"><label>Public ID</label>
 <input class="tk-input" name="points_public_id" required placeholder="00001234" /></div>
 <div class="field" style="margin:0"><label>Баллы (±)</label>
 <input class="tk-input" name="points_delta" type="number" required placeholder="10 или -5" /></div>
 <div class="field" style="margin:0"><label>Причина</label>
 <input class="tk-input" name="points_reason" placeholder="За что начисление" /></div>
 <button class="nm-issue-btn primary" type="submit">Применить</button>
 </form>
 </div>
 <div class="si-card">
 <h3>Последние операции</h3>
 <?php if (!$pointsLog): ?>
 <div class="ad-empty" style="margin:0">Пока нет записей.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Дата</th><th>Кому</th><th>Δ</th><th>Баланс</th><th>Причина</th><th>Кто</th></tr></thead>
 <tbody>
 <?php foreach ($pointsLog as $pl): ?>
 <tr>
 <td><?= e(date('d.m.Y H:i', strtotime((string)($pl['created_at'] ?? 'now')))) ?></td>
 <td>
 <?php if (!empty($pl['public_id'])): ?>
 <a class="ad-user-link" href="/root/admin/staff_profile?uid=<?= (int)$pl['user_id'] ?>"><?= e((string)($pl['username'] ?? ('#'.$pl['user_id']))) ?></a>
 <?php else: ?>
 #<?= (int)$pl['user_id'] ?>
 <?php endif; ?>
 </td>
 <td style="font-weight:800;color:<?= ((int)$pl['delta']>=0)?'#4ade80':'#f87171' ?>"><?= ((int)$pl['delta']>0?'+':'').(int)$pl['delta'] ?></td>
 <td><?= (int)($pl['balance_after'] ?? 0) ?></td>
 <td><?= e((string)($pl['reason'] ?? ' - ')) ?></td>
 <td><?= e((string)($pl['admin_name'] ?? ' - ')) ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 <?php endif; ?>

 <?php elseif ($section === 'clearance_tasks'): ?>
 <?php
 if (function_exists('nm_clearance_tasks_ensure')) nm_clearance_tasks_ensure($pdo);
 $clLvl = function_exists('nm_admin_level') ? (int)nm_admin_level($viewerBadge) : 0;
 $clCanCreate = $clLvl >= 5 || !empty($GLOBALS['nm_admin_full_access']) || !empty($viewerIsSystem);
 $clTasks = [];
 try {
 $clTasks = $pdo->query(
 "SELECT t.*, u.username AS target_name, u.public_id AS target_pid
 FROM nm_clearance_tasks t
 LEFT JOIN users u ON u.id = t.target_user_id
 ORDER BY FIELD(t.status,'submitted','pending','completed'), t.id DESC
 LIMIT 80"
 )->fetchAll(PDO::FETCH_ASSOC) ?: [];
 } catch (Throwable $e) { $clTasks = []; }
 ?>
 <div class="ad-header">
 <h1 class="ad-title">Задания на снятие наказаний</h1>
 <div class="ad-sub">Отдельный контур: задание → отчёт со скрином → снятие предупреждения/выговора</div>
 </div>
 <?php if (!empty($_GET['ok'])): ?><div class="ad-flash ad-flash-success" style="margin-bottom:12px">Готово</div><?php endif; ?>
 <?php if (!empty($_GET['err'])): ?><div class="ad-flash ad-flash-error" style="margin-bottom:12px"><?= e((string)$_GET['err']) ?></div><?php endif; ?>

 <?php if ($clCanCreate): ?>
 <div class="ad-box" style="margin-bottom:16px">
 <div class="ad-box-title">Создать задание</div>
 <form method="post" action="/root/admin/clearance_tasks" style="display:grid;grid-template-columns:1fr 1fr 1.4fr;gap:12px;align-items:end;margin-top:12px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_clearance_action" value="create" />
 <div>
 <label class="ad-label">Public ID исполнителя</label>
 <input class="tk-input" name="cl_public_id" required placeholder="00001234" />
 </div>
 <div>
 <label class="ad-label">Тип снятия</label>
 <select class="tk-input ad-native" name="cl_type">
 <option value="warn">Предупреждение</option>
 <option value="reprimand">Выговор</option>
 </select>
 </div>
 <div>
 <label class="ad-label">Название задания</label>
 <input class="tk-input" name="cl_title" required placeholder="Разобрать 20 тикетов / смена в поддержке" />
 </div>
 <div style="grid-column:1/-1">
 <label class="ad-label">Описание</label>
 <textarea class="tk-input" name="cl_description" rows="2" placeholder="Что нужно сделать и как подтвердить скрином"></textarea>
 </div>
 <div style="grid-column:1/-1">
 <button class="ad-btn ad-btn-primary" type="submit">Создать задание</button>
 <a class="ad-btn" href="/root/admin/staff_issue?sub=discipline">К наказаниям</a>
 </div>
 </form>
 </div>
 <?php endif; ?>

 <?php if (!$clTasks): ?>
 <div class="ad-empty">Заданий пока нет.</div>
 <?php else: ?>
 <?php foreach ($clTasks as $ct):
 $st = (string)($ct['status'] ?? 'pending');
 $isMine = (int)($ct['target_user_id'] ?? 0) === (int)$viewerId;
 $typeLab = ((string)($ct['task_type'] ?? '') === 'reprimand') ? 'Выговор' : 'Предупреждение';
 ?>
 <div class="ad-box" style="margin-bottom:12px;<?= $st==='completed'?'opacity:.7':'' ?>">
 <div style="display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between">
 <div>
 <strong style="color:#fff">#<?= (int)$ct['id'] ?> · <?= e((string)$ct['title']) ?></strong>
 <div style="font-size:.8rem;color:var(--white3);margin-top:4px">
 Снятие: <b><?= e($typeLab) ?></b> ·
 Исполнитель:
 <?php if (!empty($ct['target_pid'])): ?>
 <a class="ad-user-link" href="/root/admin/staff_profile?uid=<?= (int)$ct['target_user_id'] ?>"><?= e((string)($ct['target_name'] ?? '')) ?></a>
 <?php else: ?>
 #<?= (int)$ct['target_user_id'] ?>
 <?php endif; ?>
 · статус <b><?= e($st) ?></b>
 · создал <?= e((string)($ct['created_by_name'] ?? ' - ')) ?>
 </div>
 <?php if (!empty($ct['description'])): ?>
 <div style="font-size:.85rem;margin-top:6px;color:rgba(255,255,255,.65)"><?= e((string)$ct['description']) ?></div>
 <?php endif; ?>
 </div>
 </div>
 <?php if (!empty($ct['report_text']) || !empty($ct['report_screenshot'])): ?>
 <div style="margin-top:10px;padding:10px 12px;border-radius:12px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06);font-size:.85rem">
 <div style="color:rgba(255,255,255,.45);font-size:.72rem;font-weight:700;text-transform:uppercase;margin-bottom:4px">Отчёт</div>
 <?php if (!empty($ct['report_text'])): ?><div><?= e((string)$ct['report_text']) ?></div><?php endif; ?>
 <?php if (!empty($ct['report_screenshot'])): ?>
 <div style="margin-top:6px"><a class="ad-user-link" href="<?= e((string)$ct['report_screenshot']) ?>" target="_blank" rel="noopener">Скрин / ссылка</a></div>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 <?php if ($st !== 'completed'): ?>
 <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;align-items:flex-end">
 <?php if ($isMine || $clCanCreate): ?>
 <form method="post" action="/root/admin/clearance_tasks" style="display:flex;flex-wrap:wrap;gap:8px;align-items:end;flex:1">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_clearance_action" value="submit_report" />
 <input type="hidden" name="cl_task_id" value="<?= (int)$ct['id'] ?>" />
 <div style="flex:1;min-width:160px">
 <label class="ad-label">Текст отчёта</label>
 <input class="tk-input" name="cl_report_text" placeholder="Что сделано" value="<?= e((string)($ct['report_text'] ?? '')) ?>" />
 </div>
 <div style="flex:1;min-width:160px">
 <label class="ad-label">URL скрина</label>
 <input class="tk-input" name="cl_report_screenshot" placeholder="https://..." value="<?= e((string)($ct['report_screenshot'] ?? '')) ?>" />
 </div>
 <button class="ad-btn" type="submit">Отправить отчёт</button>
 </form>
 <?php endif; ?>
 <?php if ($isMine || $clCanCreate || (int)($ct['created_by'] ?? 0) === (int)$viewerId): ?>
 <form method="post" action="/root/admin/clearance_tasks" onsubmit="return confirm('Снять наказание по этому заданию?');">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_clearance_action" value="complete_remove" />
 <input type="hidden" name="cl_task_id" value="<?= (int)$ct['id'] ?>" />
 <button class="ad-btn ad-btn-primary" type="submit">Снять наказание</button>
 </form>
 <?php endif; ?>
 </div>
 <?php endif; ?>
 </div>
 <?php endforeach; ?>
 <?php endif; ?>


 <?php elseif ($section === 'manage_roles'): ?>
 <?php
 $posAssignable = function_exists('nm_roles_extended') ? nm_assignable_roles($viewerBadge, nm_roles_extended()) : [];
 $__psId = 'cselect_manage_roles';
 $__pGroups = [];
 foreach ($posAssignable as $code => $info) {
 if ($code === 'founder') continue;
 $gl = $info['group_label'] ?? ('LVL ' . (int)($info['level'] ?? 0));
 $__pGroups[$gl][$code] = $info;
 }
 $__firstCode = ''; $__firstLab = 'Выберите должность';
 foreach ($__pGroups as $items) {
 foreach ($items as $code => $info) {
 $__firstCode = $code;
 $__firstLab = (string)($info['label'] ?? $code);
 break 2;
 }
 }
 ?>
 <div class="nm-app-head">
 <div>
 <div class="nm-app-title">Выдача ролей</div>
 <div class="nm-app-sub">Управление · выдача должностей по уровню</div>
 </div>
 </div>
 <?php if (!empty($_GET['ok'])): ?><div class="ad-flash ad-flash-success">Должность выдана</div><?php endif; ?>
 <?php if (!empty($_GET['err'])): ?><div class="ad-flash ad-flash-error"><?= e((string)$_GET['err']) ?></div><?php endif; ?>
 <div class="nm-card-panel">
 <form method="post" action="/root/admin/manage_roles" style="display:grid;grid-template-columns:1fr 1.4fr auto;gap:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="return_to" value="/root/admin/manage_roles" />
 <div>
 <label class="ad-label">Public ID пользователя</label>
 <input class="tk-input" name="position_public_id" required placeholder="00001234" />
 </div>
 <div>
 <label class="ad-label">Должность</label>
 <div class="nm-cselect" id="<?= e($__psId) ?>">
 <input type="hidden" name="position_badge" value="<?= e($__firstCode) ?>" required />
 <button type="button" class="nm-cselect-btn" onclick="nmCSelectToggle('<?= e($__psId) ?>')">
 <span class="nm-cselect-val"><?= e($__firstLab) ?></span>
 <span style="opacity:.5">▾</span>
 </button>
 <div class="nm-cselect-menu">
 <?php if (!$__pGroups): ?>
 <div class="nm-cselect-item" style="opacity:.5">Нет доступных должностей для выдачи</div>
 <?php endif; ?>
 <?php foreach ($__pGroups as $gl => $items): ?>
 <div class="nm-cselect-group"><?= e($gl) ?></div>
 <?php foreach ($items as $code => $info):
 $lab = (string)($info['label'] ?? $code);
 $c1 = $info['c1'] ?? '#64748b'; $c2 = $info['c2'] ?? '#334155';
 $lvl = (int)($info['level'] ?? 0);
 ?>
 <div class="nm-cselect-item <?= $code===$__firstCode?'active':'' ?>" data-value="<?= e($code) ?>" onclick="nmCSelectPick('<?= e($__psId) ?>','<?= e($code) ?>','<?= e($lab) ?>')">
 <span class="nm-cselect-pill" style="background:linear-gradient(135deg,<?= e($c1) ?>,<?= e($c2) ?>)"><?= $lvl ?> LVL</span>
 <span><?= e($lab) ?></span>
 </div>
 <?php endforeach; ?>
 <?php endforeach; ?>
 </div>
 </div>
 </div>
 <button class="nm-btn-purple" type="submit" name="position_assign" value="1">Выдать</button>
 </form>
 <div style="margin-top:12px;font-size:12px;color:rgba(255,255,255,.45)">Выдаётся только ниже вашего уровня. Кураторов максимум 5.</div>
 </div>

 <?php elseif ($section === 'manage_balance'): ?>
 <div class="ad-header"><h1 class="ad-title">Выдача баланса</h1><div class="ad-sub">Управление · начисление средств</div></div>
 <div class="nm-card-panel">
 <form method="post" action="/root/admin/offline_issue" style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:10px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_admin_tool" value="offline_issue" />
 <div><label class="ad-label">ID / Public ID</label><input class="tk-input" name="target_user_id" required /></div>
 <div><label class="ad-label">Сумма</label><input class="tk-input" type="number" step="0.01" name="amount" required /></div>
 <div><label class="ad-label">Примечание</label><input class="tk-input" name="note" /></div>
 <button class="nm-btn-purple" type="submit">Начислить</button>
 </form>
 </div>

 <?php elseif ($section === 'manage_sanctions'): ?>
 <div class="ad-header"><h1 class="ad-title">Выдача наказаний</h1><div class="ad-sub">Управление · предупреждения и выговоры (7+)</div></div>
 <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
 <div class="nm-card-panel">
 <strong style="color:#fbbf24">Предупреждение</strong>
 <form method="post" action="/root/admin/discipline" style="display:grid;gap:10px;margin-top:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="issue_warn" />
 <input class="tk-input" name="target_user_id" placeholder="ID / Public ID" required />
 <input class="tk-input" name="reason" placeholder="Причина" />
 <button class="nm-btn-purple" type="submit">Выдать</button>
 </form>
 </div>
 <div class="nm-card-panel">
 <strong style="color:#f87171">Выговор</strong>
 <form method="post" action="/root/admin/discipline" style="display:grid;gap:10px;margin-top:10px">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="issue_reprimand" />
 <input class="tk-input" name="target_user_id" placeholder="ID / Public ID" required />
 <input class="tk-input" name="reason" placeholder="Причина" />
 <button class="nm-btn-purple" type="submit">Выдать</button>
 </form>
 </div>
 </div>

 <?php elseif ($section === 'manage_online'): ?>
 <div class="ad-header"><h1 class="ad-title">Выдача онлайна</h1><div class="ad-sub">Управление · поставить / снять онлайн (7+)</div></div>
 <div class="nm-card-panel">
 <form method="post" action="/root/admin/discipline" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:10px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="nm_online_action" value="set_day" />
 <div><label class="ad-label">ID</label><input class="tk-input" name="target_user_id" required /></div>
 <div><label class="ad-label">Дата</label><input class="tk-input" type="date" name="day_date" value="<?= e(date('Y-m-d')) ?>" /></div>
 <div><label class="ad-label">Часы</label><input class="tk-input" type="number" name="hours" value="0" /></div>
 <div><label class="ad-label">Минуты</label><input class="tk-input" type="number" name="minutes" value="0" /></div>
 <button class="nm-btn-purple" type="submit">Поставить</button>
 </form>
 <form method="post" action="/root/admin/discipline" style="display:flex;gap:10px;margin-top:12px;align-items:end">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="week_ref" value="<?= e(date('Y-m-d')) ?>" />
 <input class="tk-input" name="target_user_id" placeholder="ID" required style="max-width:160px" />
 <button class="ad-btn" type="submit" name="nm_online_action" value="reset_week">Снять неделю</button>
 </form>
 </div>

 <?php elseif ($section === 'subscriptions'): ?>
 <div class="ad-header">
 <h1 class="ad-title">Premium-подписки</h1>
 <div class="ad-sub">Планы, активные держатели и история оплат</div>
 </div>

 <style>
 .prem-grid {
 display: grid;
 grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
 gap: 14px;
 margin-bottom: 28px;
 }
 .prem-card {
 position: relative;
 border-radius: 18px;
 padding: 20px 18px 16px;
 border: 1px solid rgba(255,255,255,.08);
 overflow: hidden;
 min-height: 200px;
 display: flex;
 flex-direction: column;
 box-shadow: 0 12px 40px -20px rgba(0,0,0,.6);
 transition: transform .15s, box-shadow .15s;
 }
 .prem-card:hover { transform: translateY(-3px); box-shadow: 0 16px 48px -16px rgba(0,0,0,.7); }
 .prem-card::before {
 content: '';
 position: absolute; inset: 0;
 background: inherit;
 opacity: .95;
 z-index: 0;
 }
 .prem-card > * { position: relative; z-index: 1; }
 .prem-card-name {
 font-size: 1.15rem;
 font-weight: 900;
 color: #fff;
 letter-spacing: -.3px;
 margin: 0 0 4px;
 }
 .prem-card-price {
 font-size: .9rem;
 font-weight: 700;
 opacity: .9;
 margin-bottom: 12px;
 }
 .prem-card-price span { font-size: 1.35rem; font-weight: 900; color: #fff; }
 .prem-perks { list-style: none; margin: 0; padding: 0; flex: 1; }
 .prem-perks li {
 font-size: .78rem;
 color: rgba(255,255,255,.82);
 padding: 3px 0 3px 14px;
 position: relative;
 }
 .prem-perks li::before {
 content: '';
 position: absolute; left: 0; top: 9px;
 width: 6px; height: 6px; border-radius: 50%;
 background: rgba(255,255,255,.55);
 }
 .prem-card-foot {
 display: flex;
 justify-content: space-between;
 align-items: center;
 margin-top: 14px;
 padding-top: 12px;
 border-top: 1px solid rgba(255,255,255,.12);
 font-size: .75rem;
 font-weight: 700;
 color: rgba(255,255,255,.75);
 }
 .prem-card-foot strong { color: #fff; font-size: .95rem; }
 .prem-tabs { display: flex; gap: 8px; margin-bottom: 16px; flex-wrap: wrap; }
 .prem-tabs a {
 padding: 8px 14px; border-radius: 999px; font-size: .8rem; font-weight: 700;
 text-decoration: none; color: #9a9aa2; background: #121216; border: 1px solid #1e1e24;
 }
 .prem-tabs a.active { color: #3b9eff; border-color: rgba(0,119,255,.4); background: rgba(0,119,255,.1); }
 </style>

 <?php
 $premiumPlans = $premiumPlans ?? [];
 $planStats = $planStats ?? [];
 $premiumUsers = $premiumUsers ?? [];
 $subTab = (string)($_GET['stab'] ?? 'plans');
 ?>

 <div class="prem-tabs">
 <a href="/root/admin/subscriptions?stab=plans" class="<?= $subTab === 'plans' ? 'active' : '' ?>">Планы</a>
 <a href="/root/admin/subscriptions?stab=holders" class="<?= $subTab === 'holders' ? 'active' : '' ?>">Держатели</a>
 <a href="/root/admin/subscriptions?stab=history" class="<?= $subTab === 'history' ? 'active' : '' ?>">История оплат</a>
 </div>

 <?php if ($subTab === 'plans' || $subTab === ''): ?>
 <div class="prem-grid">
 <?php foreach ($premiumPlans as $code => $plan):
 $st = $planStats[$code] ?? ['active'=>0,'total'=>0,'revenue'=>0,'holders'=>0];
 $holders = (int)($st['holders'] ?? $st['active'] ?? 0);
 ?>
 <div class="prem-card" style="background: <?= e($plan['grad']) ?>;">
 <h3 class="prem-card-name"><?= e($plan['label']) ?></h3>
 <div class="prem-card-price">
 <?php if ($plan['price'] !== ' - '): ?>
 от <span><?= e($plan['price']) ?> ₽</span> / мес
 <?php else: ?>
 <span>служебный</span>
 <?php endif; ?>
 </div>
 <ul class="prem-perks">
 <?php foreach ($plan['perks'] as $perk): ?>
 <li><?= e($perk) ?></li>
 <?php endforeach; ?>
 </ul>
 <div class="prem-card-foot">
 <span>Держатели</span>
 <strong><?= $holders ?></strong>
 </div>
 <div class="prem-card-foot" style="border:0;margin-top:6px;padding-top:0;">
 <span>Оплат · сумма</span>
 <strong><?= (int)($st['total'] ?? 0) ?> · <?= number_format((float)($st['revenue'] ?? 0), 0, '.', ' ') ?> ₽</strong>
 </div>
 </div>
 <?php endforeach; ?>
 </div>

 <div class="ad-stats">
 <div class="ad-stat">
 <div class="ad-stat-label">Всего записей оплат</div>
 <div class="ad-stat-value"><?= count($subs) ?></div>
 </div>
 <div class="ad-stat">
 <div class="ad-stat-label">С premium_role</div>
 <div class="ad-stat-value" style="color:#3b9eff"><?= count($premiumUsers) ?></div>
 </div>
 <div class="ad-stat">
 <div class="ad-stat-label">Активных оплат</div>
 <div class="ad-stat-value ad-stat-green"><?= count(array_filter($subs, fn($s) => ($s['status'] ?? '') === 'active')) ?></div>
 </div>
 </div>

 <?php elseif ($subTab === 'holders'): ?>
 <div class="ad-box" style="margin-bottom:16px;">
 <div class="ad-box-title">Пользователи с Premium</div>
 <?php if (empty($premiumUsers)): ?>
 <div class="ad-empty">Нет пользователей с premium_role.</div>
 <?php else: ?>
 <div class="prem-grid" style="margin-top:14px;">
 <?php foreach ($premiumUsers as $pu):
 $pc = strtoupper((string)$pu['premium_role']);
 $plan = $premiumPlans[$pc] ?? ['label'=>$pc,'grad'=>'linear-gradient(145deg,#334155,#1e293b)','color'=>'#94a3b8'];
 ?>
 <a href="/root/admin/user/<?= (int)$pu['id'] ?>" class="prem-card" style="background:<?= e($plan['grad']) ?>;text-decoration:none;min-height:120px;">
 <h3 class="prem-card-name" style="font-size:1rem;"><?= e((string)$pu['username']) ?></h3>
 <div class="prem-card-price"><?= e($plan['label'] ?? $pc) ?></div>
 <div class="prem-card-foot">
 <span>Баланс</span>
 <strong><?= number_format((float)($pu['balance'] ?? 0), 2, '.', ' ') ?> ₽</strong>
 </div>
 </a>
 <?php endforeach; ?>
 </div>
 <?php endif; ?>
 </div>

 <?php else: ?>
 <?php if (empty($subs)): ?>
 <div class="ad-empty">История оплат пуста (таблица subscriptions).</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Пользователь</th><th>План</th><th>Период</th><th>Сумма</th><th>Статус</th><th>Истекает</th></tr></thead>
 <tbody>
 <?php foreach ($subs as $s):
 $pc = strtoupper((string)($s['plan_code'] ?? ''));
 $plan = $premiumPlans[$pc] ?? null;
 ?>
 <tr>
 <td><span class="ad-code"><?= (int)$s['id'] ?></span></td>
 <td>
 <?php if (!empty($s['public_id'])): ?>
 <a href="/users/<?= e($s['public_id']) ?>/" class="ad-user-link"><?= e((string)$s['username']) ?></a>
 <?php else: ?>
 <?= e((string)($s['username'] ?? ' - ')) ?>
 <?php endif; ?>
 </td>
 <td>
 <span class="ad-chip" style="background:<?= e($plan['color'] ?? '#333') ?>22;color:<?= e($plan['color'] ?? '#ccc') ?>;border:1px solid <?= e($plan['color'] ?? '#333') ?>55;">
 <?= e($pc !== '' ? $pc : ' - ') ?>
 </span>
 </td>
 <td><?= (int)($s['months'] ?? 0) ?> мес.</td>
 <td><?= number_format((float)($s['total_price'] ?? 0), 2, '.', ' ') ?> ₽</td>
 <td><?= e((string)($s['status'] ?? ' - ')) ?></td>
 <td><?= !empty($s['expires_at']) ? e(date('d.m.Y', strtotime((string)$s['expires_at']))) : ' - ' ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'logs'): ?>
 <div class="ad-header"><h1 class="ad-title">Логи действий</h1><div class="ad-sub"><?= count($logs) ?> последних записей</div></div>
 <form method="get" action="/root/admin/logs" class="ad-search-form">
 <input type="text" name="q" placeholder="Поиск по действию, описанию, админу..." value="<?= e((string)($_GET['q'] ?? '')) ?>" />
 <button type="submit" class="ad-btn ad-btn-primary">Найти</button>
 <?php if (!empty($_GET['q'])): ?>
 <a href="/root/admin/logs" class="ad-btn">Сбросить</a>
 <?php endif; ?>
 </form>
 <?php if (empty($logs)): ?>
 <div class="ad-empty">Логов не найдено.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Дата</th><th>Админ</th><th>Действие</th><th>Описание</th><th>Цель</th></tr></thead>
 <tbody>
 <?php foreach ($logs as $l): ?>
 <tr>
 <td><?= e(date('d.m.Y H:i', strtotime((string)$l['created_at']))) ?></td>
 <td><?= e((string)($l['admin_name'] ?? ' - ')) ?></td>
 <td><span class="ad-chip"><?= e((string)$l['action']) ?></span></td>
 <td><?= e((string)$l['details']) ?></td>
 <td><?= $l['target_id'] ? 'ID: ' . (int)$l['target_id'] : ' - ' ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>

 <?php ?>
 <?php elseif ($section === 'roles'): ?>
 <div class="ad-header"><h1 class="ad-title">Иерархия ролей</h1><div class="ad-sub"><?= count($roles) ?> ролей · каталог в БД: nm_roles_catalog</div></div>
 <?php
 try {
 if (isset($pdo) && function_exists('nm_roles_catalog_sync')) {
 nm_roles_catalog_sync($pdo);
 }
 $dbCnt = 0;
 if (isset($pdo)) {
 $dbCnt = (int)$pdo->query('SELECT COUNT(*) FROM nm_roles_catalog')->fetchColumn();
 }
 } catch (Throwable $e) { $dbCnt = 0; }
 ?>
 <div class="ad-box" style="margin-bottom:14px;">
 <div class="ad-box-title">Синхронизация с БД</div>
 <p style="margin:8px 0 0;color:var(--white3);font-size:.88rem;line-height:1.5;">
 Роли, ранги и права пишутся в таблицу <code>nm_roles_catalog</code>
 (версия <code><?= e(function_exists('nm_roles_catalog_version') ? nm_roles_catalog_version() : ' - ') ?></code>).
 Сейчас в БД: <strong style="color:#fff"><?= (int)$dbCnt ?></strong> записей.
 Права админки и проверка рангов читаются из этого каталога.
 </p>
 </div>
 <div class="ad-box" style="margin-bottom:20px;">
 <div class="ad-box-title">Ваши права</div>
 <div class="ad-perm-grid">
 <?php
 $permLabels = [
 'tickets_reply'=>'Ответы в тикетах','tickets_status'=>'Статусы тикетов',
 'users_edit'=>'Редактирование пользователей','users_balance'=>'Управление балансом',
 'users_block'=>'Блокировка','items_edit'=>'Редактирование товаров',
 'items_moderate'=>'Модерация товаров','withdrawals_process'=>'Обработка выводов',
 'promocodes_manage'=>'Промокоды','recruiting_take'=>'Рекрутинг: брать',
 'recruiting_decide'=>'Рекрутинг: решения','reports_manage'=>'Жалобы',
 'promotions_manage'=>'Повышения','collaborations_manage'=>'Сотрудничество',
 'notifications_send'=>'Уведомления','roles_manage'=>'Управление ролями',
 'categories_manage'=>'Категории','logs_view'=>'Просмотр логов',
 'settings_manage'=>'Настройки','mass_actions'=>'Массовые действия',
 'view_finance'=>'Финансы','sanctions_manage'=>'Санкции (частичные баны)',
 'verification_manage'=>'Верификация','analytics_view'=>'Аналитика',
 ];
 foreach ($permLabels as $pk => $pl):
 $on = !empty($perm[$pk]);
 ?>
 <div class="ad-perm-item <?= $on ? 'on' : 'off' ?>">
 <span class="ad-perm-dot"></span>
 <span><?= e($pl) ?></span>
 </div>
 <?php endforeach; ?>
 </div>
 </div>
 <?php
 
 $deptLabels = [
 'top' => 'Красная Администрация',
 'tech' => 'Тех. Администрация',
 'dev' => 'Разработка',
 'support' => 'Тех. Поддержка',
 'moderation' => 'Модерация',
 'hr' => 'Кадры',
 'community' => 'Комьюнити',
 'testers' => 'Тестировщики',
 'media' => 'Медиа',
 'events' => 'Мероприятия',
 'system' => 'Система',
 'user' => 'Пользователи',
 ];
 $byDept = [];
 $seenCanonical = [];
 foreach ($roles as $code => $info) {
 if ($code === 'system') continue;
 $codeKey = mb_strtolower((string)$code, 'UTF-8');
 
 if (function_exists('nm_role_is_alias') && nm_role_is_alias($codeKey)) {
 continue;
 }
 
 if (function_exists('nm_role_hidden_in_ui') && nm_role_hidden_in_ui($codeKey)) {
 continue;
 }
 $canon = function_exists('nm_role_canonical') ? nm_role_canonical($codeKey) : $codeKey;
 if (isset($seenCanonical[$canon])) {
 continue;
 }
 $seenCanonical[$canon] = true;
 $dept = (string)($info['dept'] ?? $info['group'] ?? 'base');
 
 if (($info['group'] ?? '') === 'board' && $dept === 'board' && str_starts_with($code, 'dir_')) {
 
 }
 $rank = (int)($info['rank'] ?? (function_exists('nm_role_rank') ? nm_role_rank($code) : 0));
 $byDept[$dept][] = [
 'code' => $code,
 'label' => (string)($info['label'] ?? $code),
 'rank' => $rank,
 'group' => (string)($info['group'] ?? ''),
 ];
 }
 foreach ($byDept as &$list) {
 usort($list, static function ($a, $b) {
 if ($a['rank'] === $b['rank']) return strcmp($a['label'], $b['label']);
 return $b['rank'] <=> $a['rank'];
 });
 }
 unset($list);
 $deptOrder = array_keys($deptLabels);
 ?>
 <?php foreach ($deptOrder as $dCode): ?>
 <?php if (empty($byDept[$dCode])) continue; ?>
 <div class="ad-section-title" style="display:flex;align-items:center;gap:10px;margin-top:22px;">
 <span><?= e($deptLabels[$dCode] ?? $dCode) ?></span>
 <span style="font-size:.72rem;color:#5a5a62;font-weight:600;"><?= count($byDept[$dCode]) ?> ролей</span>
 </div>
 <div class="ad-roles-grid">
 <?php foreach ($byDept[$dCode] as $r): ?>
 <div class="ad-role-item" title="rank <?= (int)$r['rank'] ?>">
 <span class="fp-badge fp-badge-<?= e($r['code']) ?>"><?= e($r['label']) ?></span>
 <div style="display:flex;flex-direction:column;gap:2px;min-width:0;">
 <code class="ad-role-code"><?= e($r['code']) ?></code>
 <span style="font-size:.65rem;color:#5a5a62;">ур. <?= (int)$r['rank'] ?></span>
 </div>
 </div>
 <?php endforeach; ?>
 </div>
 <?php endforeach; ?>
 <?php
 
 foreach ($byDept as $dCode => $list) {
 if (isset($deptLabels[$dCode])) continue;
 echo '<div class="ad-section-title">' . e($dCode) . '</div><div class="ad-roles-grid">';
 foreach ($list as $r) {
 echo '<div class="ad-role-item"><span class="fp-badge fp-badge-' . e($r['code']) . '">' . e($r['label']) . '</span>'
 . '<code class="ad-role-code">' . e($r['code']) . '</code></div>';
 }
 echo '</div>';
 }
 ?>

 <?php ?>
 <?php elseif ($section === 'settings' && !empty($GLOBALS['nm_admin_settings_ok'])): ?>
 <div class="ad-header"><h1 class="ad-title">Настройки сайта</h1><div class="ad-sub">Глобальные параметры NULLMARKET</div></div>
 <div class="ad-box">
 <form method="post" class="ad-form">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="settings_save" value="1" />

 <label class="ad-label">Название сайта</label>
 <input type="text" name="site_name" class="tk-input" value="<?= e((string)($settings['site_name'] ?? 'NULLMARKET')) ?>" />

 <label class="ad-label">Описание</label>
 <textarea name="site_description" class="tk-input" rows="2"><?= e((string)($settings['site_description'] ?? '')) ?></textarea>

 <label class="ad-label">Email поддержки</label>
 <input type="email" name="support_email" class="tk-input" value="<?= e((string)($settings['support_email'] ?? 'support@nullmarket.ru')) ?>" />

 <label class="ad-label">Минимальная сумма вывода (₽)</label>
 <input type="number" step="0.01" name="min_withdrawal" class="tk-input" value="<?= e((string)($settings['min_withdrawal'] ?? '500')) ?>" />

 <label class="ad-label">Реферальный процент (%)</label>
 <input type="number" step="0.1" name="referral_percent" class="tk-input" value="<?= e((string)($settings['referral_percent'] ?? '5')) ?>" />

 <button class="ad-btn ad-btn-primary" type="submit" style="margin-top:12px;">Сохранить настройки</button>
 </form>
 </div>

<?php elseif (isset($deptCatalog[$section])):
 $hub = $deptCatalog[$section];
 $sub = preg_replace('/[^a-z0-9_]/', '', (string)($_GET['sub'] ?? ''));
 $subs = $hub['subs'];
 if ($sub === '' || !isset($subs[$sub])) {
 $sub = (string)(array_key_first($subs) ?: '');
 }

 $nm_tbl = function(string $table) use ($pdo): bool {
 static $c = [];
 if (isset($c[$table])) return $c[$table];
 try {
 $st = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? LIMIT 1');
 $st->execute([$table]);
 $c[$table] = (bool)$st->fetchColumn();
 } catch (Throwable $e) {
 try { $pdo->query('SELECT 1 FROM `'.str_replace('`','``',$table).'` LIMIT 1'); $c[$table]=true; }
 catch (Throwable $e2) { $c[$table]=false; }
 }
 return $c[$table];
 };
 $nm_q = function(string $sql, array $params = []) use ($pdo): array {
 try {
 if ($params) { $st=$pdo->prepare($sql); $st->execute($params); return $st->fetchAll(PDO::FETCH_ASSOC)?:[]; }
 return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)?:[];
 } catch (Throwable $e) { return []; }
 };

 
 if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 $csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 if ($csrfOk) {
 
 if ($section === 'support' && isset($_POST['ticket_id'], $_POST['set_status']) && !empty($perm['tickets_status'])) {
 $allowed = array_keys(nm_ticket_statuses_catalog());
 $ns = (string)$_POST['set_status'];
 $tid = (int)$_POST['ticket_id'];
 if ($tid > 0 && in_array($ns, $allowed, true)) {
 try { $pdo->prepare('UPDATE tickets SET status=?, updated_at=NOW() WHERE id=?')->execute([$ns, $tid]); } catch (Throwable $e) {}
 }
 header('Location: /root/admin/support?sub=' . rawurlencode($sub) . '&ok=1'); exit;
 }
 
 if ($section === 'finance' && isset($_POST['wd_id'], $_POST['wd_action']) && !empty($perm['withdrawals_process'])) {
 $wid = (int)$_POST['wd_id'];
 $act = (string)$_POST['wd_action'];
 if ($wid > 0 && in_array($act, ['approve','reject'], true) && $nm_tbl('withdrawals')) {
 $st = $act === 'approve' ? 'completed' : 'rejected';
 try { $pdo->prepare('UPDATE withdrawals SET status=? WHERE id=? AND status="pending"')->execute([$st, $wid]); } catch (Throwable $e) {}
 }
 header('Location: /root/admin/finance?sub=withdrawals&ok=1'); exit;
 }
 
 if ($section === 'hr' && isset($_POST['rec_id'], $_POST['rec_action'])) {
 $rid = (int)$_POST['rec_id'];
 $act = (string)$_POST['rec_action'];
 if ($rid > 0 && $nm_tbl('recruiting_applications')) {
 try {
 if ($act === 'take' && !empty($perm['recruiting_take'])) {
 $pdo->prepare('UPDATE recruiting_applications SET status="review", taken_by=? WHERE id=? AND status="pending"')->execute([$viewerId, $rid]);
 } elseif ($act === 'approve' && !empty($perm['recruiting_decide'])) {
 $pdo->prepare('UPDATE recruiting_applications SET status="approved" WHERE id=?')->execute([$rid]);
 } elseif ($act === 'reject' && !empty($perm['recruiting_decide'])) {
 $pdo->prepare('UPDATE recruiting_applications SET status="rejected" WHERE id=?')->execute([$rid]);
 }
 } catch (Throwable $e) {}
 }
 header('Location: /root/admin/hr?sub=recruiting&ok=1'); exit;
 }
 
 if (in_array($section, ['legal','osb'], true) && isset($_POST['sanction_id'], $_POST['sanc_action']) && !empty($perm['sanctions_manage'])) {
 $sid = (int)$_POST['sanction_id'];
 if ($sid > 0 && $_POST['sanc_action'] === 'revoke') {
 try {
 if ($nm_tbl('user_sanctions')) $pdo->prepare('UPDATE user_sanctions SET is_active=0, revoked_at=NOW() WHERE id=?')->execute([$sid]);
 elseif ($nm_tbl('sanctions')) $pdo->prepare('UPDATE sanctions SET is_active=0 WHERE id=?')->execute([$sid]);
 } catch (Throwable $e) {}
 }
 header('Location: /root/admin/' . $section . '?sub=sanctions&ok=1'); exit;
 }
 
 if ($section === 'dev' && isset($_POST['maint_key'], $_POST['maint_enable']) && !empty($perm['settings_manage'])) {
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS site_maintenance (
 section_key VARCHAR(64) PRIMARY KEY, is_enabled TINYINT(1) NOT NULL DEFAULT 0,
 title VARCHAR(255) NULL, message TEXT NULL, updated_by INT NULL, updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $key = preg_replace('/[^a-z0-9_]/', '', (string)$_POST['maint_key']);
 $en = ((string)$_POST['maint_enable']) === '1' ? 1 : 0;
 if ($key !== '') {
 $pdo->prepare('INSERT INTO site_maintenance (section_key,is_enabled,updated_by,updated_at) VALUES (?,?,?,NOW())
 ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled), updated_by=VALUES(updated_by), updated_at=NOW()')
 ->execute([$key, $en, $viewerId]);
 }
 } catch (Throwable $e) {}
 header('Location: /root/admin/dev?sub=maintenance&ok=1'); exit;
 }
 }
 }
 ?>
 <div class="ad-header">
 <h1 class="ad-title"><?= e($hub['title']) ?></h1>
 <div class="ad-sub"><?= e($hub['desc']) ?></div>
 </div>
 <div class="ad-dept-tabs">
 <?php foreach ($subs as $sk => $sl): ?>
 <a href="/root/admin/<?= e($section) ?>?sub=<?= e($sk) ?>" class="ad-dept-tab <?= $sub === $sk ? 'active' : '' ?>"><?= e($sl) ?></a>
 <?php endforeach; ?>
 </div>

 <?php
 

 ?>

 <?php if ($section === 'support'): ?>
 <?php
 $tickets = [];
 if ($nm_tbl('tickets')) {
 if ($sub === 'escalations') {
 $tickets = $nm_q('SELECT t.*, u.username, u.public_id FROM tickets t LEFT JOIN users u ON u.id=t.user_id
 WHERE t.status IN ("wait_head","wait_tech_admin","wait_spec_admin","escalated","in_progress","pending_info") ORDER BY t.updated_at DESC LIMIT 100');
 } elseif ($sub === 'shift') {
 $byStatus = $nm_q('SELECT status, COUNT(*) c FROM tickets WHERE status<>"closed" GROUP BY status');
 $tickets = $nm_q('SELECT t.*, u.username, u.public_id FROM tickets t LEFT JOIN users u ON u.id=t.user_id WHERE t.status="wait_support" ORDER BY FIELD(t.priority,"urgent","high","normal","low"), t.updated_at ASC LIMIT 60');
 } elseif ($sub === 'kb') {
 $byStatus = [];
 $tickets = [];
 } else {
 $tickets = $nm_q('SELECT t.*, u.username, u.public_id FROM tickets t LEFT JOIN users u ON u.id=t.user_id WHERE t.status<>"closed" ORDER BY FIELD(t.priority,"urgent","high","normal","low"), t.updated_at DESC LIMIT 100');
 }
 }
 $openN = $nm_tbl('tickets') ? (int)($nm_q('SELECT COUNT(*) c FROM tickets WHERE status<>"closed"')[0]['c'] ?? 0) : 0;
 $urgN = $nm_tbl('tickets') ? (int)($nm_q('SELECT COUNT(*) c FROM tickets WHERE status<>"closed" AND priority="urgent"')[0]['c'] ?? 0) : 0;
 ?>
 <div class="ad-stats">
 <div class="ad-stat"><div class="ad-stat-label">Открыто</div><div class="ad-stat-value ad-stat-warn"><?= $openN ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Срочные</div><div class="ad-stat-value" style="color:#f87171"><?= $urgN ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">На экране</div><div class="ad-stat-value"><?= count($tickets) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Режим</div><div class="ad-stat-value" style="font-size:.95rem"><?= e($subs[$sub] ?? '') ?></div></div>
 </div>
 <?php if ($sub === 'kb'): ?>
 <div class="ad-box">
 <div class="ad-box-title">База знаний поддержки</div>
 <p style="color:var(--white3);font-size:.9rem;line-height:1.55;margin:10px 0 0;">
 Шаблоны ответов и регламенты. Свяжите с внутренним wiki или добавьте статьи в отдельную таблицу.
 </p>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px;margin-top:14px;">
 <?php foreach (['Сброс пароля','Блокировка аккаунта','Возврат средств','Жалоба на товар','Премиум-статус'] as $kb): ?>
 <div class="ad-stat" style="margin:0;"><div class="ad-stat-label">Статья</div><div class="ad-stat-value" style="font-size:.95rem"><?= e($kb) ?></div></div>
 <?php endforeach; ?>
 </div>
 </div>
 <?php elseif ($sub === 'shift' && !empty($byStatus)): ?>
 <div class="ad-box" style="margin-bottom:14px;">
 <div class="ad-box-title">Нагрузка по статусам</div>
 <div class="ad-stats" style="margin-top:12px;">
 <?php foreach ($byStatus as $bs): ?>
 <div class="ad-stat"><div class="ad-stat-label"><?= e((string)$bs['status']) ?></div><div class="ad-stat-value"><?= (int)$bs['c'] ?></div></div>
 <?php endforeach; ?>
 </div>
 </div>
 <?php endif; ?>
 <?php if ($sub !== 'kb'): ?>
 <?php if (!$tickets): ?><div class="ad-empty">Очередь пуста.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Код</th><th>Тема</th><th>Клиент</th><th>Приоритет</th><th>Статус</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($tickets as $tr):
 $stM = function_exists('nm_admin_status_meta') ? nm_ticket_status_meta_safe((string)$tr['status']) : ['label'=>$tr['status'],'class'=>'default'];
 $prM = function_exists('nm_admin_priority_meta') ? nm_admin_priority_meta((string)($tr['priority']??'normal')) : ['label'=>$tr['priority']??'','class'=>''];
 ?>
 <tr>
 <td><span class="ad-code"><?= e((string)($tr['ticket_code']??$tr['id'])) ?></span></td>
 <td><strong><?= e((string)$tr['subject']) ?></strong></td>
 <td><?php if (!empty($tr['public_id'])): ?><a class="ad-user-link" href="/users/<?= e($tr['public_id']) ?>/"><?= e((string)$tr['username']) ?></a><?php else: ?><?= e((string)($tr['username']??'')) ?><?php endif; ?></td>
 <td><?= e($prM['label']) ?></td>
 <td><span class="tk-status tk-status-<?= e($stM['class']) ?>"><span class="tk-status-dot"></span><?= e($stM['label']) ?></span></td>
 <td style="white-space:nowrap">
 <a class="ad-btn ad-btn-sm" href="/root/admin/ticket/<?= (int)$tr['id'] ?>">Открыть</a>
 <?php if (!empty($perm['tickets_status'])): ?>
 <form method="post" style="display:inline">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="ticket_id" value="<?= (int)$tr['id'] ?>" />
 <button class="ad-btn ad-btn-sm" name="set_status" value="wait_client">→ Клиент</button>
 <button class="ad-btn ad-btn-sm" name="set_status" value="closed">Закрыть</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php endif; ?>

 <?php elseif ($section === 'finance'): ?>
 <?php
 $rows = [];
 if ($sub === 'withdrawals' && $nm_tbl('withdrawals')) {
 $rows = $nm_q('SELECT w.*, u.username, u.public_id FROM withdrawals w LEFT JOIN users u ON u.id=w.user_id ORDER BY FIELD(w.status,"pending","completed","rejected"), w.id DESC LIMIT 100');
 $pending = (int)($nm_q('SELECT COUNT(*) c FROM withdrawals WHERE status="pending"')[0]['c'] ?? 0);
 } elseif ($sub === 'orders') {
 if ($nm_tbl('orders')) $rows = $nm_q('SELECT o.*, u.username, u.public_id FROM orders o LEFT JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 100');
 elseif ($nm_tbl('leaves_shop_purchases')) $rows = $nm_q('SELECT * FROM leaves_shop_purchases ORDER BY id DESC LIMIT 100');
 $pending = 0;
 } elseif ($sub === 'subs' && $nm_tbl('subscriptions')) {
 $rows = $nm_q('SELECT s.*, u.username, u.public_id FROM subscriptions s LEFT JOIN users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 100');
 $pending = 0;
 } else {
 $pending = $nm_tbl('withdrawals') ? (int)($nm_q('SELECT COUNT(*) c FROM withdrawals WHERE status="pending"')[0]['c'] ?? 0) : 0;
 $rows = [];
 }
 ?>
 <div class="ad-stats">
 <div class="ad-stat"><div class="ad-stat-label">Записей</div><div class="ad-stat-value"><?= count($rows) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Выводы pending</div><div class="ad-stat-value ad-stat-warn"><?= (int)($pending ?? 0) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Раздел</div><div class="ad-stat-value" style="font-size:.95rem"><?= e($subs[$sub] ?? '') ?></div></div>
 </div>
 <?php if ($sub === 'withdrawals'): ?>
 <?php if (!$rows): ?><div class="ad-empty">Заявок на вывод нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Пользователь</th><th>Сумма</th><th>Реквизиты</th><th>Статус</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($rows as $w): ?>
 <tr>
 <td><span class="ad-code"><?= (int)$w['id'] ?></span></td>
 <td><?php if (!empty($w['public_id'])): ?><a class="ad-user-link" href="/users/<?= e($w['public_id']) ?>/"><?= e((string)$w['username']) ?></a><?php else: ?> - <?php endif; ?></td>
 <td><strong><?= number_format((float)($w['amount']??0), 2, '.', ' ') ?> ₽</strong></td>
 <td style="max-width:220px;overflow:hidden;text-overflow:ellipsis"><?= e((string)($w['details']??$w['requisites']??' - ')) ?></td>
 <td><?= e((string)($w['status']??'')) ?></td>
 <td>
 <?php if (($w['status']??'') === 'pending' && !empty($perm['withdrawals_process'])): ?>
 <form method="post" style="display:inline">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="wd_id" value="<?= (int)$w['id'] ?>" />
 <button class="ad-btn ad-btn-sm ad-btn-primary" name="wd_action" value="approve">Ок</button>
 <button class="ad-btn ad-btn-sm" name="wd_action" value="reject" style="color:#f87171">Отклонить</button>
 </form>
 <?php endif; ?>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php elseif ($sub === 'reconcile'): ?>
 <div class="ad-box">
 <div class="ad-box-title">Сверки</div>
 <p style="color:var(--white3);font-size:.88rem;margin:8px 0 0;line-height:1.5;">Сверьте pending-выводы с платёжным шлюзом. Откройте <a href="/root/admin/withdrawals" class="ad-user-link">раздел выводов</a> для массовой обработки.</p>
 </div>
 <?php else: ?>
 <?php if (!$rows): ?><div class="ad-empty">Нет данных.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody>
 <?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): $v=$row[$c]??''; if(is_array($v))$v=json_encode($v,JSON_UNESCAPED_UNICODE); $vs=(string)$v; if(mb_strlen($vs)>70)$vs=mb_substr($vs,0,70).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php endif; ?>

 <?php elseif ($section === 'hr'): ?>
 <?php
 $rows = [];
 if ($sub === 'recruiting' && $nm_tbl('job_applications')) {
 $rows = $nm_q(
 'SELECT a.*, u.username FROM job_applications a
 LEFT JOIN users u ON u.id = a.user_id
 ORDER BY FIELD(a.status,"pending","review","approved","rejected"), a.id DESC LIMIT 80'
 );
 } elseif ($sub === 'recruiting' && $nm_tbl('recruiting_applications')) {
 $rows = $nm_q('SELECT * FROM recruiting_applications ORDER BY FIELD(status,"pending","review","approved","rejected"), id DESC LIMIT 80');
 } elseif (in_array($sub, ['staff','onboarding'], true) && $nm_tbl('users')) {
 $rows = $nm_q('SELECT id, username, public_id, email, badge, created_at, is_blocked FROM users WHERE badge NOT IN ("user","") ORDER BY id DESC LIMIT 100');
 } elseif ($sub === 'promotions') {
 if ($nm_tbl('promotions')) $rows = $nm_q('SELECT * FROM promotions ORDER BY id DESC LIMIT 80');
 }
 ?>
 <?php if ($sub === 'recruiting'): ?>
 <div class="ad-box" style="margin-bottom:14px;"><div class="ad-box-title">Рекрутинг</div>
 <p style="margin:6px 0 0;color:var(--white3);font-size:.88rem;">Заявки с /jobs · job_applications</p>
 </div>
 <?php if (!$rows): ?><div class="ad-empty">Заявок нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Кандидат</th><th>Вакансия</th><th>Статус</th><th>Действия</th></tr></thead>
 <tbody>
 <?php foreach ($rows as $a): ?>
 <tr>
 <td><span class="ad-code">#<?= (int)$a['id'] ?></span></td>
 <td><strong><?= e(trim(($a['first_name']??'').' '.($a['last_name']??'')) ?: (string)($a['username']??' - ')) ?></strong>
 <div style="font-size:.75rem;color:var(--white3)"><?= e((string)($a['email']??'')) ?></div></td>
 <td><?= e((string)($a['job_title']??$a['position']??' - ')) ?></td>
 <td><?= e((string)($a['status']??'')) ?></td>
 <td>
 <a class="ad-btn ad-btn-sm" href="/root/admin/recruiting/<?= (int)$a['id'] ?>">Открыть</a>
 </td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php else: ?>
 <?php if (!$rows): ?><div class="ad-empty">Нет данных.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?><th></th></tr></thead>
 <tbody>
 <?php foreach ($rows as $row): ?>
 <tr>
 <?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): $v=$row[$c]??''; $vs=(string)$v; if(mb_strlen($vs)>60)$vs=mb_substr($vs,0,60).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?>
 <td><?php if (isset($row['id'])): ?><a class="ad-btn ad-btn-sm" href="/root/admin/user/<?= (int)$row['id'] ?>">Профиль</a><?php endif; ?></td>
 </tr>
 <?php endforeach; ?>
 </tbody>
 </table></div>
 <?php endif; ?>
 <?php endif; ?>

 <?php elseif ($section === 'moderation'): ?>
 <?php
 if ($sub === 'reports' && $nm_tbl('reports')) {
 $rows = $nm_q('SELECT * FROM reports ORDER BY id DESC LIMIT 100');
 } else {
 $rows = [];
 if ($nm_tbl('items')) $rows = $nm_q('SELECT i.*, u.username FROM items i LEFT JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT 80');
 elseif ($nm_tbl('leaves_shop_items')) $rows = $nm_q('SELECT * FROM leaves_shop_items ORDER BY id DESC LIMIT 80');
 }
 ?>
 <div class="ad-box" style="margin-bottom:14px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
 <div class="ad-box-title" style="margin:0;flex:1;">Модерация · <?= e($subs[$sub] ?? '') ?></div>
 <a href="/root/admin/moderation" class="ad-btn ad-btn-primary">Полный раздел модерации</a>
 </div>
 <?php if (!$rows): ?><div class="ad-empty">Очередь пуста.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>60)$vs=mb_substr($vs,0,60).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>

 <?php elseif ($section === 'sales' || $section === 'partner_sales'): ?>
 <?php
 $rows = [];
 if (in_array($sub, ['orders','deals','pipeline'], true)) {
 if ($nm_tbl('orders')) $rows = $nm_q('SELECT o.*, u.username, u.public_id FROM orders o LEFT JOIN users u ON u.id=o.user_id ORDER BY o.id DESC LIMIT 100');
 elseif ($nm_tbl('leaves_shop_purchases')) $rows = $nm_q('SELECT * FROM leaves_shop_purchases ORDER BY id DESC LIMIT 100');
 } elseif (in_array($sub, ['items','catalog'], true)) {
 if ($nm_tbl('items')) $rows = $nm_q('SELECT * FROM items ORDER BY id DESC LIMIT 80');
 elseif ($nm_tbl('leaves_shop_items')) $rows = $nm_q('SELECT * FROM leaves_shop_items ORDER BY id DESC LIMIT 80');
 } elseif ($sub === 'clients' && $nm_tbl('users')) {
 $rows = $nm_q('SELECT id, username, public_id, balance, created_at FROM users ORDER BY balance DESC LIMIT 80');
 } elseif (in_array($sub, ['partners','collab'], true) && $nm_tbl('collaborations')) {
 $rows = $nm_q('SELECT * FROM collaborations ORDER BY id DESC LIMIT 80');
 }
 ?>
 <div class="ad-stats">
 <div class="ad-stat"><div class="ad-stat-label">Записей</div><div class="ad-stat-value"><?= count($rows) ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Модуль</div><div class="ad-stat-value" style="font-size:.9rem"><?= e($subs[$sub] ?? '') ?></div></div>
 </div>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/orders">Заказы</a>
 <a class="ad-btn" href="/root/admin/items">Товары</a>
 <?php if ($section === 'partner_sales'): ?><a class="ad-btn" href="/root/admin/collaborations">Сотрудничество</a><?php endif; ?>
 </div>
 <?php if (!$rows): ?><div class="ad-empty">Нет данных по этому подразделу.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>60)$vs=mb_substr($vs,0,60).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>

 <?php elseif ($section === 'marketing'): ?>
 <div class="ad-box" style="margin-bottom:14px;">
 <div class="ad-box-title">Маркетинг · <?= e($subs[$sub] ?? '') ?></div>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/promocodes">Промокоды</a>
 <a class="ad-btn" href="/root/admin/notifications">Уведомления</a>
 <a class="ad-btn" href="/root/admin/promotions">Акции</a>
 <a class="ad-btn" href="/root/admin/subscriptions">Premium-планы</a>
 </div>
 </div>
 <?php
 $rows = [];
 if ($sub === 'promo' && $nm_tbl('promocodes')) $rows = $nm_q('SELECT * FROM promocodes ORDER BY id DESC LIMIT 50');
 if ($sub === 'notify' && $nm_tbl('notifications')) $rows = $nm_q('SELECT * FROM notifications ORDER BY id DESC LIMIT 50');
 if ($sub === 'campaigns' && $nm_tbl('promotions')) $rows = $nm_q('SELECT * FROM promotions ORDER BY id DESC LIMIT 50');
 ?>
 <?php if ($sub === 'smm'): ?>
 <div class="ad-empty">SMM-календарь: подключите внешний планировщик или таблицу постов.</div>
 <?php elseif (!$rows): ?>
 <div class="ad-empty">Данных нет - создайте в связанных разделах (промокоды / уведомления).</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,6) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,6) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>55)$vs=mb_substr($vs,0,55).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>

 <?php elseif ($section === 'dev'): ?>
 <?php if ($sub === 'maintenance'): ?>
 <?php
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS site_maintenance (
 section_key VARCHAR(64) PRIMARY KEY, is_enabled TINYINT(1) NOT NULL DEFAULT 0,
 title VARCHAR(255) NULL, message TEXT NULL, updated_by INT NULL, updated_at DATETIME NULL
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 } catch (Throwable $e) {}
 $keys = ['leaves_shop'=>'Магазин листиков','leaves'=>'Листики','marketplace'=>'Маркетплейс','trades'=>'Обмены','topup'=>'Пополнение'];
 $mrows = $nm_q('SELECT * FROM site_maintenance');
 $mmap = [];
 foreach ($mrows as $mr) $mmap[$mr['section_key']] = $mr;
 ?>
 <div class="ad-box" style="margin-bottom:12px;"><div class="ad-box-title">Техработы по разделам сайта</div></div>
 <?php foreach ($keys as $k => $label): $on = !empty($mmap[$k]['is_enabled']); ?>
 <div class="ad-box" style="margin-bottom:10px;<?= $on ? 'border-color:rgba(0,119,255,.4)' : '' ?>">
 <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
 <div>
 <strong style="color:#fff"><?= e($label) ?></strong>
 <div style="font-size:.75rem;color:var(--white3)"><code><?= e($k) ?></code></div>
 </div>
 <form method="post" style="display:flex;gap:8px;align-items:center;">
 <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
 <input type="hidden" name="maint_key" value="<?= e($k) ?>" />
 <span class="tk-status tk-status-<?= $on ? 'wait-support' : 'wait-client' ?>"><span class="tk-status-dot"></span><?= $on ? 'Закрыт' : 'Открыт' ?></span>
 <button class="ad-btn ad-btn-sm <?= $on ? '' : 'ad-btn-primary' ?>" name="maint_enable" value="<?= $on ? '0' : '1' ?>"><?= $on ? 'Открыть' : 'Закрыть' ?></button>
 </form>
 </div>
 </div>
 <?php endforeach; ?>
 <a href="/root/admin/maintenance" class="ad-btn">Расширенная панель техработ</a>
 <?php elseif ($sub === 'logs'): ?>
 <?php $logs = $nm_tbl('admin_logs') ? $nm_q('SELECT * FROM admin_logs ORDER BY id DESC LIMIT 80') : []; ?>
 <?php if (!$logs): ?><div class="ad-empty">Логов нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($logs[0]),0,6) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($logs as $row): ?><tr><?php foreach (array_slice(array_keys($logs[0]),0,6) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>70)$vs=mb_substr($vs,0,70).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>
 <?php else: ?>
 <div class="ad-box">
 <div class="ad-box-title"><?= e($subs[$sub] ?? 'Разработка') ?></div>
 <p style="color:var(--white3);font-size:.88rem;margin:8px 0 12px;line-height:1.5;">Инструменты инженеров: техработы, логи, инциденты.</p>
 <div style="display:flex;gap:8px;flex-wrap:wrap;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/dev?sub=maintenance">Техработы</a>
 <a class="ad-btn" href="/root/admin/logs">Логи</a>
 <a class="ad-btn" href="/root/admin/settings">Настройки</a>
 </div>
 </div>
 <?php endif; ?>

 <?php elseif (in_array($section, ['legal','osb','usb'], true)): ?>
 <?php
 $rows = [];
 if (in_array($sub, ['sanctions','blocks','claims'], true)) {
 if ($nm_tbl('user_sanctions')) $rows = $nm_q('SELECT * FROM user_sanctions ORDER BY id DESC LIMIT 100');
 elseif ($nm_tbl('sanctions')) $rows = $nm_q('SELECT * FROM sanctions ORDER BY id DESC LIMIT 100');
 } elseif (in_array($sub, ['logs','audit'], true) && $nm_tbl('admin_logs')) {
 $rows = $nm_q('SELECT * FROM admin_logs ORDER BY id DESC LIMIT 100');
 } elseif (in_array($sub, ['access','monitor'], true) && $nm_tbl('users')) {
 $rows = $nm_q('SELECT id, username, public_id, badge, is_blocked, created_at FROM users ORDER BY id DESC LIMIT 100');
 }
 ?>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/sanctions">Санкции</a>
 <a class="ad-btn" href="/root/admin/logs">Логи</a>
 <a class="ad-btn" href="/root/admin/users">Пользователи</a>
 </div>
 <?php if (!$rows): ?><div class="ad-empty">Нет записей для «<?= e($subs[$sub] ?? '') ?>».</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,7) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>55)$vs=mb_substr($vs,0,55).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>

 <?php elseif ($section === 'analytics'): ?>
 <?php
 $su = $nm_tbl('users') ? (int)($nm_q('SELECT COUNT(*) c FROM users')[0]['c'] ?? 0) : 0;
 $st = $nm_tbl('tickets') ? (int)($nm_q('SELECT COUNT(*) c FROM tickets WHERE status<>"closed"')[0]['c'] ?? 0) : 0;
 $so = $nm_tbl('orders') ? (int)($nm_q('SELECT COUNT(*) c FROM orders')[0]['c'] ?? 0) : ($nm_tbl('leaves_shop_purchases') ? (int)($nm_q('SELECT COUNT(*) c FROM leaves_shop_purchases')[0]['c'] ?? 0) : 0);
 $sw = $nm_tbl('withdrawals') ? (int)($nm_q('SELECT COUNT(*) c FROM withdrawals WHERE status="pending"')[0]['c'] ?? 0) : 0;
 ?>
 <div class="ad-stats">
 <div class="ad-stat"><div class="ad-stat-label">Пользователи</div><div class="ad-stat-value" style="color:#3b9eff"><?= $su ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Открытые тикеты</div><div class="ad-stat-value ad-stat-warn"><?= $st ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Заказы / покупки</div><div class="ad-stat-value"><?= $so ?></div></div>
 <div class="ad-stat"><div class="ad-stat-label">Выводы pending</div><div class="ad-stat-value" style="color:#f87171"><?= $sw ?></div></div>
 </div>
 <div class="ad-box">
 <div class="ad-box-title">Быстрые отчёты</div>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin">Дашборд</a>
 <a class="ad-btn" href="/root/admin/orders">Заказы</a>
 <a class="ad-btn" href="/root/admin/subscriptions">Premium</a>
 <a class="ad-btn" href="/root/admin/logs">Логи</a>
 </div>
 </div>

 <?php elseif ($section === 'management'): ?>
 <?php if ($sub === 'structure'): ?>
 <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;">
 <?php foreach ($deptCatalog as $k => $info): ?>
 <a href="/root/admin/<?= e($k) ?>" class="ad-box" style="text-decoration:none;margin:0;transition:border-color .15s;">
 <div class="ad-box-title" style="color:#fff"><?= e($info['title']) ?></div>
 <div style="font-size:.78rem;color:var(--white3);margin-top:6px;line-height:1.4"><?= e($info['desc']) ?></div>
 <div style="font-size:.72rem;color:#5a5a62;margin-top:10px"><?= count($info['subs']) ?> подразделов</div>
 </a>
 <?php endforeach; ?>
 </div>
 <?php elseif ($sub === 'roles'): ?>
 <?php $roleCnt = $nm_tbl('users') ? $nm_q('SELECT badge, COUNT(*) c FROM users GROUP BY badge ORDER BY c DESC') : []; ?>
 <a href="/root/admin/roles" class="ad-btn ad-btn-primary" style="margin-bottom:14px;">Иерархия ролей</a>
 <?php if ($roleCnt): ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Роль</th><th>Людей</th></tr></thead>
 <tbody><?php foreach ($roleCnt as $r): ?><tr><td><span class="fp-badge fp-badge-<?= e((string)$r['badge']) ?>"><?= e((string)$r['badge']) ?></span></td><td><strong><?= (int)$r['c'] ?></strong></td></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>
 <?php else: ?>
 <div class="ad-box">
 <div class="ad-box-title"><?= e($subs[$sub] ?? 'Менеджмент') ?></div>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/roles">Роли</a>
 <a class="ad-btn" href="/root/admin/settings">Настройки</a>
 <a class="ad-btn" href="/root/admin">Дашборд</a>
 <a class="ad-btn" href="/root/admin/management?sub=structure">Структура отделов</a>
 </div>
 </div>
 <?php endif; ?>

 <?php elseif ($section === 'testers'): ?>
 <div class="ad-box" style="margin-bottom:14px;">
 <div class="ad-box-title">Тестирование · <?= e($subs[$sub] ?? '') ?></div>
 <p style="color:var(--white3);font-size:.88rem;margin:8px 0 0;line-height:1.5;">Отчёты и баги можно вести через тикеты; состав - через роли тестировщиков.</p>
 </div>
 <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/tickets">Тикеты / баги</a>
 <a class="ad-btn" href="/root/admin/roles">Роли тестировщиков</a>
 </div>
 <?php
 $testers = $nm_tbl('users') ? $nm_q('SELECT id, username, public_id, badge FROM users WHERE badge LIKE "%tester%" OR badge LIKE "%Tester%" ORDER BY id DESC LIMIT 50') : [];
 ?>
 <?php if ($sub === 'roster' || $sub === 'tasks'): ?>
 <?php if (!$testers): ?><div class="ad-empty">Тестировщики не найдены по badge.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>ID</th><th>Ник</th><th>Роль</th><th></th></tr></thead>
 <tbody><?php foreach ($testers as $u): ?><tr>
 <td><span class="ad-code"><?= (int)$u['id'] ?></span></td>
 <td><?= e($u['username']) ?></td>
 <td><span class="fp-badge fp-badge-<?= e($u['badge']) ?>"><?= e($u['badge']) ?></span></td>
 <td><a class="ad-btn ad-btn-sm" href="/root/admin/user/<?= (int)$u['id'] ?>">Профиль</a></td>
 </tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>
 <?php else: ?>
 <div class="ad-empty">Выберите «Состав» или работайте с тикетами для баг-тикетов.</div>
 <?php endif; ?>

 <?php elseif ($section === 'community'): ?>
 <div class="ad-box" style="margin-bottom:14px;">
 <div class="ad-box-title">Комьюнити · <?= e($subs[$sub] ?? '') ?></div>
 </div>
 <?php if ($sub === 'tickets'): ?>
 <?php $tickets = $nm_tbl('tickets') ? $nm_q('SELECT t.*, u.username, u.public_id FROM tickets t LEFT JOIN users u ON u.id=t.user_id ORDER BY t.updated_at DESC LIMIT 40') : []; ?>
 <?php if (!$tickets): ?><div class="ad-empty">Обращений нет.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><th>Код</th><th>Тема</th><th>Клиент</th><th>Статус</th><th></th></tr></thead>
 <tbody><?php foreach ($tickets as $tr): ?><tr>
 <td><span class="ad-code"><?= e((string)($tr['ticket_code']??$tr['id'])) ?></span></td>
 <td><?= e((string)$tr['subject']) ?></td>
 <td><?= e((string)($tr['username']??'')) ?></td>
 <td><?= e((string)$tr['status']) ?></td>
 <td><a class="ad-btn ad-btn-sm" href="/root/admin/ticket/<?= (int)$tr['id'] ?>">Открыть</a></td>
 </tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>
 <?php elseif ($sub === 'roles'): ?>
 <a href="/root/admin/roles" class="ad-btn ad-btn-primary">Все роли</a>
 <?php else: ?>
 <div class="ad-empty">События и лента - подключите модуль комьюнити или внешний канал.</div>
 <?php endif; ?>

 <?php elseif ($section === 'content'): ?>
 <?php
 $rows = [];
 if ($nm_tbl('items')) $rows = $nm_q('SELECT * FROM items ORDER BY id DESC LIMIT 80');
 elseif ($nm_tbl('leaves_shop_items')) $rows = $nm_q('SELECT * FROM leaves_shop_items ORDER BY id DESC LIMIT 80');
 ?>
 <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
 <a class="ad-btn ad-btn-primary" href="/root/admin/items">Товары</a>
 <a class="ad-btn" href="/root/admin/moderation">Модерация</a>
 </div>
 <?php if (!$rows): ?><div class="ad-empty">Контент / товары не найдены.</div>
 <?php else: ?>
 <div class="ad-table-wrap"><table class="ad-table">
 <thead><tr><?php foreach (array_slice(array_keys($rows[0]),0,6) as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
 <tbody><?php foreach ($rows as $row): ?><tr><?php foreach (array_slice(array_keys($rows[0]),0,6) as $c): $vs=(string)($row[$c]??''); if(mb_strlen($vs)>55)$vs=mb_substr($vs,0,55).'…'; ?><td><?= e($vs) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
 </table></div>
 <?php endif; ?>

 <?php else: ?>
 <div class="ad-empty">Раздел «<?= e($hub['title']) ?>» · <?= e($subs[$sub] ?? '') ?></div>
 <?php endif; ?>

 <?php elseif ($section === 'maintenance'): ?>
 <?php
 $NM_SECTIONS = [
 'global' => ['title' => 'Вся платформа', 'description' => 'Глобальные техработы', 'path' => '/'],
 'site' => ['title' => 'Сайт (global)', 'description' => 'Дублирует global', 'path' => '/'],
 'marketplace' => ['title' => 'Группа: Маркет', 'description' => 'Маркетплейс и лоты', 'path' => '/marketplace'],
 'messages' => ['title' => 'Группа: Сообщения', 'description' => 'Чаты', 'path' => '/messages'],
 'leaves' => ['title' => 'Группа: Leaves', 'description' => 'Все leaves', 'path' => '/user/leaves'],
 'premium' => ['title' => 'Группа: Premium', 'description' => 'Подписки', 'path' => '/premium'],
 'promo' => ['title' => 'Группа: Промо', 'description' => 'Промокоды', 'path' => '/promo'],
 'profile' => ['title' => 'Группа: Профиль', 'description' => 'Профиль и настройки', 'path' => '/settings'],
 'support' => ['title' => 'Группа: Поддержка', 'description' => 'Help', 'path' => '/help'],
 'payments' => ['title' => 'Группа: Платежи', 'description' => 'Баланс', 'path' => '/account/balance'],
 'staff' => ['title' => 'Администрация', 'description' => 'Иерархия 1-10 LVL, должности и отделы', 'path' => '/root/hierarchy'],
 'media' => ['title' => 'Медиа', 'description' => 'Панель медиа-администрации', 'path' => '/root/media'],
 'admin' => ['title' => 'Группа: Админ', 'description' => 'Admin/moderation', 'path' => '/root/admin'],
 'home' => ['title' => 'Главная', 'description' => 'Домашняя', 'path' => '/'],
 'leaves_shop' => ['title' => 'Leaves Shop', 'description' => 'Магазин листиков', 'path' => '/user/leaves/shop'],
 'hierarchy' => ['title' => 'Иерархия', 'description' => 'Структура', 'path' => '/root/hierarchy'],
 'contracts' => ['title' => 'Договоры', 'description' => 'Договоры', 'path' => '/root/contracts'],
 'moderation' => ['title' => 'Модерация', 'description' => 'Модерация', 'path' => '/root/moderation'],
 'console' => ['title' => 'Консоль', 'description' => 'Консоль', 'path' => '/console'],
 'ai_security' => ['title' => 'ИИ Безопасность', 'description' => 'AI', 'path' => '/root/ai-security'],
 'staff_rules' => ['title' => 'Правила состава', 'description' => 'Rules', 'path' => '/root/rules'],
 'settings' => ['title' => 'Настройки', 'description' => 'Settings', 'path' => '/settings'],
 'shop' => ['title' => 'Shop', 'description' => 'Магазин', 'path' => '/shop'],
 'lots' => ['title' => 'Лоты', 'description' => 'Лоты', 'path' => '/lots'],
 'lot' => ['title' => 'Лот', 'description' => 'Лот', 'path' => '/lot'],
 'finance' => ['title' => 'Баланс', 'description' => 'Баланс', 'path' => '/account/balance'],
 'referral' => ['title' => 'Рефералка', 'description' => 'Реф', 'path' => '/referral'],
 'partnership' => ['title' => 'Партнёрка', 'description' => 'Partnership', 'path' => '/partnership'],
 'jobs' => ['title' => 'Вакансии', 'description' => 'Jobs', 'path' => '/jobs'],
 'help' => ['title' => 'Помощь', 'description' => 'Help', 'path' => '/help'],
 'terms' => ['title' => 'Правила', 'description' => 'Terms', 'path' => '/terms'],
 'privacy' => ['title' => 'Конфиденциальность', 'description' => 'Privacy', 'path' => '/privacy'],
 'banlist' => ['title' => 'Банлист', 'description' => 'Banlist', 'path' => '/banlist'],
 'weekly' => ['title' => 'Неделя', 'description' => 'Weekly', 'path' => '/weekly'],
 'update' => ['title' => 'Обновления', 'description' => 'Updates', 'path' => '/update'],
 'battlepass' => ['title' => 'Battle Pass', 'description' => 'BP', 'path' => '/battlepass'],
 'notifications' => ['title' => 'Уведомления', 'description' => 'Notifications', 'path' => '/notifications'],
 'message' => ['title' => 'Сообщения', 'description' => 'Чаты', 'path' => '/messages'],
 'official_chat' => ['title' => 'Официальный чат', 'description' => 'Чат', 'path' => '/messages/official'],
 'pokupki' => ['title' => 'Покупки', 'description' => 'Покупки', 'path' => '/pokupki'],
 'sales' => ['title' => 'Продажи', 'description' => 'Продажи', 'path' => '/sales'],
 'inventory' => ['title' => 'Инвентарь', 'description' => 'Inventory', 'path' => '/inventory'],
 'leaders' => ['title' => 'Лидеры', 'description' => 'Leaders', 'path' => '/leaders'],
 'community_panel' => ['title' => 'Community panel', 'description' => 'Community', 'path' => '/community/panel'],
 'admin_verif' => ['title' => 'Верификация', 'description' => 'Verif', 'path' => '/root/verif'],
 'logs' => ['title' => 'Логи', 'description' => 'Logs', 'path' => '/logs'],
 'qq' => ['title' => 'QQ', 'description' => 'QQ', 'path' => '/root/qq'],
 'leaves_games' => ['title' => 'Leaves Games', 'description' => 'Games', 'path' => '/user/leaves/games'],
 'leaves_history' => ['title' => 'Leaves History', 'description' => 'History', 'path' => '/user/leaves/history'],
 'leaves_wheel' => ['title' => 'Колесо', 'description' => 'Wheel', 'path' => '/user/leaves/wheel'],
 'leaves_lottery' => ['title' => 'Лотерея', 'description' => 'Lottery', 'path' => '/user/leaves/lottery'],
 'payments_withdraw' => ['title' => 'Вывод', 'description' => 'Withdraw', 'path' => '/payments/withdraw'],
 'store' => ['title' => 'Store', 'description' => 'Store', 'path' => '/store'],
 'premiumshop' => ['title' => 'Premium shop', 'description' => 'Premium shop', 'path' => '/premium'],
 ];
 $DEFAULT_TITLE = 'Раздел временно закрыт';
 $DEFAULT_MSG = "Сейчас проводятся технические работы. Попробуйте позже.\nВаши данные сохранены.";
 try {
 $pdo->exec("CREATE TABLE IF NOT EXISTS site_maintenance (
 section_key VARCHAR(64) NOT NULL PRIMARY KEY,
 is_enabled TINYINT(1) NOT NULL DEFAULT 0,
 title VARCHAR(255) NULL,
 message TEXT NULL,
 updated_by INT NULL,
 updated_at DATETIME NULL,
 INDEX (is_enabled)
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 } catch (Throwable $e) {}

 if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['maint_action'])) {
 $csrfOk = function_exists('verify_csrf') ? verify_csrf($_POST['csrf'] ?? null) : true;
 if ($csrfOk) {
 $sk = (string)($_POST['section_key'] ?? '');
 if (isset($NM_SECTIONS[$sk])) {
 $act = (string)$_POST['maint_action'];
 if ($act === 'toggle') {
 $en = ((string)($_POST['enable'] ?? '0')) === '1' ? 1 : 0;
 $pdo->prepare('INSERT INTO site_maintenance (section_key, is_enabled, updated_by, updated_at) VALUES (?,?,?,NOW())
 ON DUPLICATE KEY UPDATE is_enabled=VALUES(is_enabled), updated_by=VALUES(updated_by), updated_at=NOW()')
 ->execute([$sk, $en, $viewerId]);
 if (function_exists('nm_admin_log')) {
 nm_admin_log($pdo, $viewerId, 'maintenance_toggle', ($en ? 'Вкл' : 'Выкл') . ' техработ: ' . $sk);
 }
 } elseif ($act === 'save_texts') {
 $tt = trim((string)($_POST['maint_title'] ?? ''));
 $mm = trim((string)($_POST['maint_message'] ?? ''));
 $pdo->prepare('INSERT INTO site_maintenance (section_key, title, message, updated_by, updated_at) VALUES (?,?,?,?,NOW())
 ON DUPLICATE KEY UPDATE title=VALUES(title), message=VALUES(message), updated_by=VALUES(updated_by), updated_at=NOW()')
 ->execute([$sk, $tt !== '' ? $tt : null, $mm !== '' ? $mm : null, $viewerId]);
 }
 }
 }
 /* handled at top */
 }

 $maintList = [];
 foreach ($NM_SECTIONS as $k => $meta) {
 $st = $pdo->prepare('SELECT * FROM site_maintenance WHERE section_key = ? LIMIT 1');
 $st->execute([$k]);
 $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
 $maintList[$k] = array_merge($meta, [
 'is_enabled' => (int)($row['is_enabled'] ?? 0),
 'title' => ($row['title'] ?? '') !== '' ? (string)$row['title'] : $DEFAULT_TITLE,
 'message' => ($row['message'] ?? '') !== '' ? (string)$row['message'] : $DEFAULT_MSG,
 'updated_at' => $row['updated_at'] ?? null,
 ]);
 }
 $activeMaint = count(array_filter($maintList, fn($r) => !empty($r['is_enabled'])));
 ?>
 <div class="ad-header">
 <h1 class="ad-title">Технические работы</h1>
 <div class="ad-sub"><?= $activeMaint > 0 ? ('Активно закрыто: ' . $activeMaint) : 'Все разделы открыты' ?></div>
 </div>
 <?php if (!empty($_GET['ok'])): ?><div class="ad-box" style="margin-bottom:12px;border-color:rgba(34,197,94,.35);">Сохранено.</div><?php endif; ?>
 <style>
 .nm-mt-panel{border:1px solid rgba(255,255,255,.1);border-radius:18px;background:rgba(12,13,18,.92);padding:20px;margin-bottom:16px}
 .nm-mt-grid{display:grid;grid-template-columns:1.2fr 1fr;gap:14px}
 @media(max-width:900px){.nm-mt-grid{grid-template-columns:1fr}}
 .nm-mt-label{font-size:.72rem;font-weight:750;letter-spacing:.06em;text-transform:uppercase;color:#8b8b96;margin-bottom:8px}
 .nm-mt-select-wrap{position:relative}
 .nm-mt-select-btn{width:100%;text-align:left;padding:12px 14px;border-radius:12px;border:1px solid rgba(255,255,255,.12);background:#12141a;color:#e8e8ec;font:650 .92rem/1.3 inherit;cursor:pointer;display:flex;justify-content:space-between;align-items:center}
 .nm-mt-select-dd{position:absolute;left:0;right:0;top:calc(100% + 6px);max-height:320px;overflow:auto;z-index:40;border-radius:14px;border:1px solid rgba(255,255,255,.12);background:#0e1016;box-shadow:0 20px 60px rgba(0,0,0,.5);display:none}
 .nm-mt-select-dd.on{display:block}
 .nm-mt-select-dd input{width:100%;box-sizing:border-box;border:0;border-bottom:1px solid rgba(255,255,255,.08);background:#12141a;color:#eee;padding:11px 12px;font:inherit;position:sticky;top:0}
 .nm-mt-opt{padding:10px 12px;cursor:pointer;border-bottom:1px solid rgba(255,255,255,.04);font-size:.9rem}
 .nm-mt-opt:hover{background:rgba(59,130,246,.15)}
 .nm-mt-opt small{display:block;color:#8b8b96;font-size:.75rem;margin-top:2px}
 .nm-mt-status{display:inline-flex;padding:6px 10px;border-radius:999px;font-size:.78rem;font-weight:700}
 .nm-mt-status.on{background:rgba(239,68,68,.15);color:#fca5a5;border:1px dashed rgba(239,68,68,.4)}
 .nm-mt-status.off{background:rgba(34,197,94,.12);color:#86efac;border:1px dashed rgba(34,197,94,.35)}
 .nm-mt-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:14px}
 .nm-mt-table{width:100%;border-collapse:collapse}
 .nm-mt-table th{text-align:left;font-size:.68rem;text-transform:uppercase;letter-spacing:.06em;color:#8b8b96;padding:8px 10px;border-bottom:1px solid rgba(255,255,255,.08)}
 .nm-mt-table td{padding:10px;border-bottom:1px solid rgba(255,255,255,.04);font-size:.88rem}
 .nm-mt-modal{position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:16px}
 .nm-mt-modal.on{display:flex}
 .nm-mt-modal-bg{position:absolute;inset:0;background:rgba(0,0,0,.72);backdrop-filter:blur(8px)}
 .nm-mt-modal-box{position:relative;z-index:1;width:min(420px,100%);border-radius:18px;border:1px solid rgba(255,255,255,.12);background:#0e1016;padding:20px;box-shadow:0 24px 80px rgba(0,0,0,.55)}
 .nm-mt-modal-box h3{margin:0 0 8px}.nm-mt-modal-box p{margin:0 0 16px;color:#9a9aa3;line-height:1.45}
 .nm-mt-modal-f{display:flex;gap:8px;justify-content:flex-end}
 </style>
 <div class="nm-mt-panel">
 <div class="nm-mt-grid">
 <div>
 <div class="nm-mt-label">Раздел / страница</div>
 <div class="nm-mt-select-wrap">
 <button type="button" class="nm-mt-select-btn" id="mtSelectBtn"><span id="mtSelectLabel">Выберите раздел…</span><span>▾</span></button>
 <div class="nm-mt-select-dd" id="mtSelectDd"><input type="search" id="mtSelectSearch" placeholder="Поиск…"><div id="mtSelectOpts"></div></div>
 </div>
 <div style="margin-top:12px"><span class="nm-mt-status off" id="mtStatusPill">Статус: выберите раздел</span></div>
 </div>
 <div>
 <div class="nm-mt-label">Текст на экране</div>
 <input type="text" class="ad-input" id="mtTitle" placeholder="Заголовок" style="width:100%;margin-bottom:8px">
 <textarea class="ad-input" id="mtMessage" rows="4" placeholder="Сообщение" style="width:100%"></textarea>
 </div>
 </div>
 <div class="nm-mt-actions">
 <button type="button" class="ad-btn ad-btn-primary" id="mtEnable">Включить техработы</button>
 <button type="button" class="ad-btn" id="mtDisable">Открыть раздел</button>
 <button type="button" class="ad-btn" id="mtSaveText">Сохранить текст</button>
 </div>
 <form id="mtForm" method="post" action="/root/admin/maintenance" style="display:none">
 <input type="hidden" name="csrf" value="<?= e(function_exists('csrf_token') ? csrf_token() : '') ?>">
 <input type="hidden" name="maint_action" id="mtAction" value="">
 <input type="hidden" name="section_key" id="mtKey" value="">
 <input type="hidden" name="enable" id="mtEnableVal" value="0">
 <input type="hidden" name="maint_title" id="mtTitleH" value="">
 <input type="hidden" name="maint_message" id="mtMsgH" value="">
 </form>
 </div>
 <div class="nm-mt-panel">
 <div class="ad-box-title" style="margin:0 0 10px">Сейчас закрыто</div>
 <table class="nm-mt-table"><thead><tr><th>Ключ</th><th>Раздел</th><th>Статус</th><th>Обновлено</th><th></th></tr></thead><tbody>
 <?php $anyOn=false; foreach ($maintList as $k=>$row): if (empty($row['is_enabled'])) continue; $anyOn=true; ?>
 <tr><td><code><?= e($k) ?></code></td><td><?= e($NM_SECTIONS[$k]['title'] ?? $k) ?></td><td><span class="nm-mt-status on">Закрыт</span></td><td><?= e((string)($row['updated_at'] ?? ' - ')) ?></td><td><button type="button" class="ad-btn ad-btn-sm mt-open-btn" data-key="<?= e($k) ?>">Открыть</button></td></tr>
 <?php endforeach; if (!$anyOn): ?><tr><td colspan="5" style="color:#8b8b96;text-align:center;padding:18px">Нет активных техработ</td></tr><?php endif; ?>
 </tbody></table>
 </div>
 <div class="nm-mt-modal" id="mtModal"><div class="nm-mt-modal-bg" data-mt-close></div><div class="nm-mt-modal-box"><h3 id="mtModalTitle">Подтверждение</h3><p id="mtModalBody">…</p><div class="nm-mt-modal-f"><button type="button" class="ad-btn" data-mt-close>Отмена</button><button type="button" class="ad-btn ad-btn-primary" id="mtModalOk">Подтвердить</button></div></div></div>
 <script>
 (function(){
 var DATA=<?= json_encode($maintList, JSON_UNESCAPED_UNICODE) ?>, SECTIONS=<?= json_encode($NM_SECTIONS, JSON_UNESCAPED_UNICODE) ?>, cur=null;
 var dd=document.getElementById('mtSelectDd'), opts=document.getElementById('mtSelectOpts'), search=document.getElementById('mtSelectSearch');
 var label=document.getElementById('mtSelectLabel'), pill=document.getElementById('mtStatusPill'), modal=document.getElementById('mtModal'), pending=null;
 function openModal(t,b,fn){document.getElementById('mtModalTitle').textContent=t;document.getElementById('mtModalBody').textContent=b;pending=fn;modal.classList.add('on');}
 function closeModal(){modal.classList.remove('on');pending=null;}
 modal.querySelectorAll('[data-mt-close]').forEach(function(el){el.addEventListener('click',closeModal);});
 document.getElementById('mtModalOk').addEventListener('click',function(){var f=pending;closeModal();if(f)f();});
 function renderOpts(q){q=(q||'').toLowerCase();var h='';Object.keys(SECTIONS).forEach(function(k){var s=SECTIONS[k],hay=(k+' '+(s.title||'')+' '+(s.description||'')).toLowerCase();if(q&&hay.indexOf(q)===-1)return;h+='<div class="nm-mt-opt" data-key="'+k+'"><b>'+(s.title||k)+'</b><small>'+k+(s.path?(' · '+s.path):'')+(DATA[k]&&DATA[k].is_enabled?' · закрыт':'')+'</small></div>';});opts.innerHTML=h||'<div class="nm-mt-opt">Ничего не найдено</div>';opts.querySelectorAll('.nm-mt-opt[data-key]').forEach(function(el){el.addEventListener('click',function(){selectKey(el.getAttribute('data-key'));dd.classList.remove('on');});});}
 function selectKey(k){cur=k;var s=SECTIONS[k]||{},d=DATA[k]||{};label.textContent=(s.title||k)+' ('+k+')';document.getElementById('mtTitle').value=d.title||'';document.getElementById('mtMessage').value=d.message||'';var on=!!d.is_enabled;pill.className='nm-mt-status '+(on?'on':'off');pill.textContent=on?'Статус: закрыт':'Статус: открыт';document.getElementById('mtKey').value=k;}
 document.getElementById('mtSelectBtn').addEventListener('click',function(e){e.stopPropagation();dd.classList.toggle('on');if(dd.classList.contains('on')){renderOpts(search.value);search.focus();}});
 search.addEventListener('input',function(){renderOpts(search.value);});
 document.addEventListener('click',function(){dd.classList.remove('on');});dd.addEventListener('click',function(e){e.stopPropagation();});
 function submit(a,en){if(!cur){openModal('Раздел не выбран','Сначала выберите страницу.',null);return;}document.getElementById('mtAction').value=a;document.getElementById('mtEnableVal').value=en?'1':'0';document.getElementById('mtTitleH').value=document.getElementById('mtTitle').value;document.getElementById('mtMsgH').value=document.getElementById('mtMessage').value;document.getElementById('mtForm').submit();}
 document.getElementById('mtEnable').addEventListener('click',function(){openModal('Включить техработы','Закрыть раздел «'+(SECTIONS[cur]&&SECTIONS[cur].title||cur)+'» для пользователей?',function(){submit('toggle',true);});});
 document.getElementById('mtDisable').addEventListener('click',function(){openModal('Открыть раздел','Снять техработы?',function(){submit('toggle',false);});});
 document.getElementById('mtSaveText').addEventListener('click',function(){if(!cur){openModal('Раздел не выбран','Выберите страницу.',null);return;}submit('save_texts',false);});
 document.querySelectorAll('.mt-open-btn').forEach(function(b){b.addEventListener('click',function(){var k=b.getAttribute('data-key');selectKey(k);openModal('Открыть раздел','Снять техработы?',function(){submit('toggle',false);});});});
 renderOpts('');
 })();
 </script>
 <p style="font-size:.8rem;color:#6b6b73;">На страницах разделов добавьте проверку флага <code>site_maintenance.is_enabled</code> по ключу (например <code>leaves_shop</code>).</p>

 <?php else: ?>
 <div class="ad-empty">Раздел не найден или недостаточно прав.</div>
 <?php endif; ?>

 </main>
</section>

<?php

if (!function_exists('nm_role_gradients_css')) {
 function nm_role_gradients_css(): string {
 return nm_admin_role_badge_gradients_css();
 }
}
if (!function_exists('nm_admin_role_badge_gradients_css')) {
 function nm_admin_role_badge_gradients_css(): string {
 
 if (function_exists('nm_role_badge_gradients_css')) {
 return nm_role_badge_gradients_css();
 }
 if (function_exists('nm_role_gradients_css')) {
 return nm_role_gradients_css();
 }
 
 return <<<'CSS'
.fp-badge{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;font-size:.72rem;font-weight:800;border:1px solid rgba(255,255,255,.12);color:#e4e4e7;text-shadow:0 1px 1px rgba(0,0,0,.35);}
.fp-badge-user{background:linear-gradient(135deg,#71717a,#3f3f46)!important;color:#fff!important;}
.fp-badge-owner{background:linear-gradient(135deg,#e8c36a,#8a5a12)!important;color:#fff!important;}
.fp-badge-spec_admin{background:linear-gradient(135deg,#b91c3c,#4a0c18)!important;color:#fff!important;}
.fp-badge-deputy_spec_admin{background:linear-gradient(135deg,#f07184,#9f1239)!important;color:#fff!important;}
.fp-badge-gen_dir,.fp-badge-board_chair{background:linear-gradient(145deg,#8b1520 0%,#5a0e16 48%,#1f0508 100%)!important;color:#fff!important;border-color:rgba(139,21,32,.45)!important;box-shadow:0 2px 12px rgba(60,8,12,.55),inset 0 1px 0 rgba(255,255,255,.12)!important;}
.fp-badge-acting_gen_dir,.fp-badge-board_vice_chair,.fp-badge-deputy_board_chair{background:linear-gradient(135deg,#e8b84b,#7a4e0e)!important;color:#fff!important;}
.fp-badge-board_of_directors{background:linear-gradient(135deg,#7eb6e8,#1e4a7a)!important;color:#fff!important;}
.fp-badge-tech_admin{background:linear-gradient(135deg,#3dd6c6,#0d5c56)!important;color:#fff!important;}
CSS;
 }
}
?>
<style>
<?= function_exists('nm_role_gradients_css') ? nm_role_gradients_css() : '' ?>
<?= function_exists('nm_admin_role_badge_gradients_css') ? nm_admin_role_badge_gradients_css() : '' ?>
</style>

<style>
.ad-main select.tk-select,
.ad-main select.tk-input,
.ad-main select.ad-select,
.ad-main select:not([multiple]):not(.ad-native) {
 position: absolute !important;
 opacity: 0 !important;
 pointer-events: none !important;
 width: 1px !important;
 height: 1px !important;
 margin: 0 !important;
 padding: 0 !important;
 border: 0 !important;
 clip: rect(0,0,0,0) !important;
}
.ad-dd {
 position: relative;
 display: inline-flex;
 flex-direction: column;
 min-width: 160px;
 max-width: 100%;
 vertical-align: middle;
 font-size: .88rem;
}
.ad-dd.ad-dd-block { display: flex; width: 100%; }
.ad-dd-trigger {
 display: flex;
 align-items: center;
 justify-content: space-between;
 gap: 10px;
 width: 100%;
 padding: 10px 14px;
 border-radius: 10px;
 border: 1px solid #2a2a2e;
 background: #0c0c10;
 color: #e8e8ea;
 cursor: pointer;
 font-weight: 600;
 text-align: left;
 transition: border-color .15s, box-shadow .15s, background .15s;
 user-select: none;
}
.ad-dd-trigger:hover { border-color: #3a3a44; }
.ad-dd.open .ad-dd-trigger,
.ad-dd-trigger:focus {
 border-color: rgba(0,119,255,.55);
 box-shadow: 0 0 0 3px rgba(0,119,255,.15);
 outline: none;
}
.ad-dd-value {
 flex: 1;
 min-width: 0;
 white-space: nowrap;
 overflow: hidden;
 text-overflow: ellipsis;
}
.ad-dd-value.is-placeholder { color: #6b6b73; font-weight: 500; }
.ad-dd-chevron {
 flex-shrink: 0;
 width: 16px; height: 16px;
 opacity: .55;
 transition: transform .18s;
}
.ad-dd.open .ad-dd-chevron { transform: rotate(180deg); opacity: .9; }
.ad-dd-menu {
 position: absolute;
 left: 0; right: 0;
 top: calc(100% + 6px);
 z-index: 80;
 max-height: 280px;
 overflow-y: auto;
 overflow-x: hidden;
 padding: 6px;
 border-radius: 12px;
 border: 1px solid #2a2a2e;
 background: #121216;
 box-shadow: 0 16px 40px -12px rgba(0,0,0,.65);
 display: none;
 scrollbar-width: thin;
 scrollbar-color: #3a3a44 transparent;
}
.ad-dd.open .ad-dd-menu { display: block; }
.ad-dd-opt {
 display: block;
 width: 100%;
 padding: 9px 12px;
 border: none;
 border-radius: 8px;
 background: transparent;
 color: #c8c8ce;
 text-align: left;
 font-size: .86rem;
 font-weight: 600;
 cursor: pointer;
 transition: background .12s, color .12s;
}
.ad-dd-opt:hover { background: rgba(0,119,255,.1); color: #fff; }
.ad-dd-opt.selected {
 background: linear-gradient(135deg, rgba(0,119,255,.22), rgba(0,76,255,.12));
 color: #7eb6ff;
}
.ad-dd-opt:disabled { opacity: .35; cursor: not-allowed; }
.ad-dd-group {
 padding: 8px 12px 4px;
 font-size: .65rem;
 font-weight: 800;
 letter-spacing: .08em;
 text-transform: uppercase;
 color: #5a5a62;
}
.ad-dd-search {
 width: 100%;
 margin-bottom: 6px;
 padding: 8px 10px;
 border-radius: 8px;
 border: 1px solid #2a2a2e;
 background: #0c0c10;
 color: #e8e8ea;
 font-size: .82rem;
}
.ad-dd-search:focus { border-color: rgba(0,119,255,.5); outline: none; }
</style>
<script>
(function () {
 function enhanceSelect(sel) {
 if (!sel || sel.dataset.adDd === '1' || sel.multiple || sel.size > 1) return;
 if (sel.closest('.ad-dd') || sel.closest('.rc-dd')) return;
 if (sel.id === 'rcStatusSelect' || sel.classList.contains('ad-skip-dd')) return;
 sel.dataset.adDd = '1';

 var wrap = document.createElement('div');
 wrap.className = 'ad-dd' + (sel.classList.contains('tk-input') || sel.offsetWidth > 260 || sel.style.width === '100%' ? ' ad-dd-block' : '');
 sel.parentNode.insertBefore(wrap, sel);
 wrap.appendChild(sel);

 var trigger = document.createElement('button');
 trigger.type = 'button';
 trigger.className = 'ad-dd-trigger';
 trigger.innerHTML = '<span class="ad-dd-value"></span><svg class="ad-dd-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>';
 wrap.appendChild(trigger);

 var menu = document.createElement('div');
 menu.className = 'ad-dd-menu';
 wrap.appendChild(menu);

 var valueEl = trigger.querySelector('.ad-dd-value');
 var many = sel.options.length > 12;
 var search = null;
 if (many) {
 search = document.createElement('input');
 search.type = 'search';
 search.className = 'ad-dd-search';
 search.placeholder = 'Поиск…';
 menu.appendChild(search);
 }

 function labelOf(opt) {
 return (opt && (opt.textContent || opt.label || opt.value) || '').trim();
 }
 function sync() {
 var opt = sel.options[sel.selectedIndex];
 var lab = labelOf(opt);
 valueEl.textContent = lab || 'Выберите';
 valueEl.classList.toggle('is-placeholder', !lab || (opt && opt.value === '' && !opt.disabled));
 menu.querySelectorAll('.ad-dd-opt').forEach(function (b) {
 b.classList.toggle('selected', b.dataset.value === sel.value);
 });
 }
 function build() {
 menu.querySelectorAll('.ad-dd-opt, .ad-dd-group').forEach(function (n) { n.remove(); });
 var children = Array.prototype.slice.call(sel.children);
 children.forEach(function (node) {
 if (node.tagName === 'OPTGROUP') {
 var g = document.createElement('div');
 g.className = 'ad-dd-group';
 g.textContent = node.label || '';
 menu.appendChild(g);
 Array.prototype.forEach.call(node.children, function (opt) {
 addOpt(opt);
 });
 } else if (node.tagName === 'OPTION') {
 addOpt(node);
 }
 });
 sync();
 }
 function addOpt(opt) {
 var b = document.createElement('button');
 b.type = 'button';
 b.className = 'ad-dd-opt' + (opt.selected ? ' selected' : '');
 b.dataset.value = opt.value;
 b.textContent = labelOf(opt);
 b.disabled = !!opt.disabled;
 b.addEventListener('click', function (e) {
 e.preventDefault();
 if (b.disabled) return;
 sel.value = opt.value;
 sel.dispatchEvent(new Event('change', { bubbles: true }));
 sync();
 wrap.classList.remove('open');
 });
 menu.appendChild(b);
 }

 build();

 trigger.addEventListener('click', function (e) {
 e.preventDefault();
 var open = wrap.classList.contains('open');
 document.querySelectorAll('.ad-dd.open').forEach(function (d) { d.classList.remove('open'); });
 if (!open) {
 wrap.classList.add('open');
 if (search) { search.value = ''; filter(''); search.focus(); }
 }
 });

 function filter(q) {
 q = (q || '').toLowerCase();
 menu.querySelectorAll('.ad-dd-opt').forEach(function (b) {
 var show = !q || (b.textContent || '').toLowerCase().indexOf(q) !== -1;
 b.style.display = show ? '' : 'none';
 });
 }
 if (search) {
 search.addEventListener('input', function () { filter(search.value); });
 search.addEventListener('click', function (e) { e.stopPropagation(); });
 }

 sel.addEventListener('change', sync);
 var mo = new MutationObserver(function () { build(); });
 mo.observe(sel, { childList: true, subtree: true, attributes: true });
 }

 function enhanceAll(root) {
 (root || document).querySelectorAll('.ad-main select, select.tk-select, select.ad-select').forEach(enhanceSelect);
 }

 document.addEventListener('click', function (e) {
 if (!e.target.closest('.ad-dd')) {
 document.querySelectorAll('.ad-dd.open').forEach(function (d) { d.classList.remove('open'); });
 }
 });
 document.addEventListener('keydown', function (e) {
 if (e.key === 'Escape') {
 document.querySelectorAll('.ad-dd.open').forEach(function (d) { d.classList.remove('open'); });
 }
 });

 if (document.readyState === 'loading') {
 document.addEventListener('DOMContentLoaded', function () { enhanceAll(); });
 } else {
 enhanceAll();
 }
 window.adEnhanceSelects = enhanceAll;
})();
</script>

<style>
/* Confirm / toast - маленькая карточка строго по центру */
.ad-modal-bg{
 position:fixed;
 inset:0;
 z-index:10000;
 background:rgba(0,0,0,.62);
 backdrop-filter:blur(6px);
 display:none;
 align-items:center;
 justify-content:center;
 padding:20px;
 box-sizing:border-box;
}
.ad-modal-bg.open{display:flex}
.ad-modal-bg .ad-modal-card{
 position:relative;
 width:100%;
 max-width:380px;
 margin:0 auto;
 background:#121216;
 border:1px solid #2a2a2e;
 border-radius:16px;
 padding:22px 22px 18px;
 box-shadow:0 24px 60px rgba(0,0,0,.55);
 box-sizing:border-box;
}
.ad-modal-bg .ad-modal-card h3{margin:0 0 8px;font-size:1.1rem;font-weight:750;color:#f0f0f2}
.ad-modal-bg .ad-modal-card p{margin:0 0 18px;color:#9a9aa3;line-height:1.55;font-size:.92rem;white-space:pre-wrap}
.ad-modal-actions{display:flex;gap:10px;justify-content:flex-end;flex-wrap:wrap}
.ad-modal-actions .ad-btn{min-width:96px}
.ad-toast-wrap{position:fixed;right:18px;bottom:18px;z-index:10001;display:flex;flex-direction:column;gap:8px;pointer-events:none}
.ad-toast{pointer-events:auto;min-width:220px;max-width:360px;padding:12px 14px;border-radius:12px;border:1px solid #2a2a2e;background:#16161a;color:#e8e8ea;font-size:.88rem;font-weight:600;box-shadow:0 12px 32px rgba(0,0,0,.45);opacity:0;transform:translateY(8px);transition:opacity .2s,transform .2s}
.ad-toast.show{opacity:1;transform:none}
.ad-toast.ok{border-color:rgba(34,197,94,.35);background:rgba(20,40,28,.95)}
.ad-toast.err{border-color:rgba(239,68,68,.4);background:rgba(40,18,18,.95)}
</style>
<div class="ad-modal-bg" id="adConfirmModal" role="dialog" aria-modal="true">
 <div class="ad-modal-card">
 <h3 id="adConfirmTitle">Подтверждение</h3>
 <p id="adConfirmText"></p>
 <div class="ad-modal-actions">
 <button type="button" class="ad-btn" id="adConfirmCancel">Отмена</button>
 <button type="button" class="ad-btn ad-btn-primary" id="adConfirmOk">Подтвердить</button>
 </div>
 </div>
</div>
<div class="ad-toast-wrap" id="adToastWrap"></div>
<script>
(function(){
 var bg = document.getElementById('adConfirmModal');
 var titleEl = document.getElementById('adConfirmTitle');
 var textEl = document.getElementById('adConfirmText');
 var okBtn = document.getElementById('adConfirmOk');
 var cancelBtn = document.getElementById('adConfirmCancel');
 var pending = null;

 function close(){ if(bg) bg.classList.remove('open'); pending=null; }
 window.adConfirm = function(message, title, onYes){
 if(!bg){ if(window.confirm(message)) onYes && onYes(); return; }
 titleEl.textContent = title || 'Подтверждение';
 textEl.textContent = message || '';
 pending = typeof onYes === 'function' ? onYes : null;
 bg.classList.add('open');
 };
 if(okBtn) okBtn.addEventListener('click', function(){ var fn=pending; close(); if(fn) fn(); });
 if(cancelBtn) cancelBtn.addEventListener('click', close);
 if(bg) bg.addEventListener('click', function(e){ if(e.target===bg) close(); });
 document.addEventListener('keydown', function(e){ if(e.key==='Escape' && bg && bg.classList.contains('open')) close(); });

 window.adToast = function(msg, kind){
 var wrap = document.getElementById('adToastWrap');
 if(!wrap) return;
 var el = document.createElement('div');
 el.className = 'ad-toast ' + (kind==='err'?'err':'ok');
 el.textContent = msg;
 wrap.appendChild(el);
 requestAnimationFrame(function(){ el.classList.add('show'); });
 setTimeout(function(){ el.classList.remove('show'); setTimeout(function(){ el.remove(); }, 220); }, 3200);
 };

 document.querySelectorAll('[data-ad-toast]').forEach(function(n){
 var isErr = n.classList.contains('ad-flash-err');
 adToast((n.textContent||'').trim(), isErr?'err':'ok');
 });

 document.addEventListener('submit', function(e){
 var form = e.target;
 if(!form || form.tagName!=='FORM') return;
 var attr = form.getAttribute('onsubmit') || '';
 var m = attr.match(/confirm\s*\(\s*['"]([^'"]+)['"]\s*\)/);
 if(!m) return;
 e.preventDefault();
 e.stopPropagation();
 form.removeAttribute('onsubmit');
 adConfirm(m[1], 'Подтверждение', function(){ form.submit(); });
 }, true);

 document.addEventListener('click', function(e){
 var btn = e.target.closest('button, input[type=submit]');
 if(!btn) return;
 var attr = btn.getAttribute('onclick') || '';
 var m = attr.match(/return\s+confirm\s*\(\s*['"]([^'"]+)['"]\s*\)/);
 if(!m) return;
 e.preventDefault();
 e.stopPropagation();
 btn.removeAttribute('onclick');
 var form = btn.form || btn.closest('form');
 adConfirm(m[1], 'Подтверждение', function(){
 if(btn.name){
 var h = document.createElement('input');
 h.type='hidden'; h.name=btn.name; h.value=btn.value||'1';
 if(form) form.appendChild(h);
 }
 if(form) form.submit();
 else btn.click();
 });
 }, true);

 window.alert = function(msg){ adToast(String(msg||''), 'err'); };
})();
</script>

<?php require __DIR__ . '/../footer.php'; ?>