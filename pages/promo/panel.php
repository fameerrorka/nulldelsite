<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__, 2) . '/includes/promocodes.php';

if (!is_logged_in()) {
    header('Location: /auth/login?redirect=' . rawurlencode('/promo/panel'));
    exit;
}

$user = current_user($pdo);
if (!nm_user_can_manage_promos($user)) {
    require dirname(__DIR__) . '/403.php';
    exit;
}

nm_promo_ensure_tables($pdo);
$categories = nm_promo_categories();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу.';
    } else {
        $action = (string)($_POST['action'] ?? 'create');
        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE promo_codes SET is_active = IF(is_active=1,0,1), updated_at = NOW() WHERE id = ?')->execute([$id]);
            $success = 'Статус промокода обновлён.';
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM promo_activations WHERE promo_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM promo_codes WHERE id = ?')->execute([$id]);
            $success = 'Промокод удалён.';
        } else {
            $code = nm_promo_normalize_code((string)($_POST['code'] ?? ''));
            $category = (string)($_POST['category'] ?? '');
            $title = trim((string)($_POST['title'] ?? ''));
            $maxUses = max(0, (int)($_POST['max_uses'] ?? 0));
            $starts = trim((string)($_POST['starts_at'] ?? ''));
            $ends = trim((string)($_POST['ends_at'] ?? ''));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($code === '' || !isset($categories[$category])) {
                $error = 'Укажите код и категорию.';
            } else {
                $fields = $categories[$category]['fields'];
                $params = [];
                foreach ($fields as $key => $meta) {
                    if (($meta['type'] ?? '') === 'checkbox') {
                        $params[$key] = isset($_POST['param_' . $key]) ? 1 : 0;
                        continue;
                    }
                    $val = trim((string)($_POST['param_' . $key] ?? ''));
                    if (!empty($meta['required']) && $val === '') {
                        $error = 'Заполните параметр: ' . $meta['label'];
                        break;
                    }
                    if ($val !== '' && ($meta['type'] ?? '') === 'number') {
                        $params[$key] = (float)$val;
                    } elseif ($val !== '') {
                        $params[$key] = $val;
                    }
                }
            }

            if ($error === '') {
                try {
                    $st = $pdo->prepare(
                        'INSERT INTO promo_codes
                        (code, category, title, params_json, max_uses, per_user_limit, starts_at, ends_at, is_active, created_by, created_at)
                        VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, NOW())'
                    );
                    $st->execute([
                        $code,
                        $category,
                        $title !== '' ? $title : null,
                        json_encode($params, JSON_UNESCAPED_UNICODE),
                        $maxUses,
                        $starts !== '' ? date('Y-m-d H:i:s', strtotime($starts)) : null,
                        $ends !== '' ? date('Y-m-d H:i:s', strtotime($ends)) : null,
                        $isActive,
                        (int)$user['id'],
                    ]);
                    $success = 'Промокод ' . $code . ' создан.';
                } catch (Throwable $e) {
                    $error = 'Не удалось создать код (возможно, такой уже есть).';
                }
            }
        }
    }
}

$promos = $pdo->query(
    'SELECT p.*,
            (SELECT COUNT(*) FROM promo_activations a WHERE a.promo_id = p.id) AS act_count
     FROM promo_codes p
     ORDER BY p.id DESC
     LIMIT 200'
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$recent = $pdo->query(
    'SELECT a.*, u.username, u.public_id
     FROM promo_activations a
     LEFT JOIN users u ON u.id = a.user_id
     ORDER BY a.id DESC
     LIMIT 40'
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pageTitle = 'Промокоды - панель';
$activeNav = '';
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/promo/panel.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
