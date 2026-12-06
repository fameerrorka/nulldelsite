<?php
declare(strict_types=1);
/** @var PDO $pdo */
require_once dirname(__DIR__, 2) . '/includes/marketplace.php';
nm_v2_ensure_tables($pdo);

$cats = nm_lot_categories();
$q = trim((string)($_GET['q'] ?? ''));
$cat = (string)($_GET['cat'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per = 20;
$offset = ($page - 1) * $per;

$where = ["status = 'active'", 'stock > 0'];
$args = [];
if ($q !== '') {
    $where[] = '(title LIKE ? OR description LIKE ?)';
    $args[] = '%' . $q . '%';
    $args[] = '%' . $q . '%';
}
if ($cat !== '' && isset($cats[$cat])) {
    $where[] = 'category = ?';
    $args[] = $cat;
}
$sqlWhere = implode(' AND ', $where);

$stc = $pdo->prepare("SELECT COUNT(*) FROM nm_lots WHERE $sqlWhere");
$stc->execute($args);
$total = (int)$stc->fetchColumn();

$st = $pdo->prepare(
    "SELECT l.*, u.username, u.public_id
     FROM nm_lots l
     LEFT JOIN users u ON u.id = l.seller_id
     WHERE $sqlWhere
     ORDER BY l.id DESC
     LIMIT $per OFFSET $offset"
);
$st->execute($args);
$lots = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Маркетплейс';
$activeNav = 'market';
$user = current_user($pdo);
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/market/index.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
