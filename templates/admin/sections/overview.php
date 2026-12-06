<?php
/** @var PDO $pdo */
/** @var array $data */
$stats = [
  'users' => 0,
  'lots' => 0,
  'orders' => 0,
  'tickets' => 0,
];
try { $stats['users'] = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(); } catch (Throwable $e) {}
try { $stats['lots'] = (int)$pdo->query("SELECT COUNT(*) FROM nm_lots WHERE status = 'active'")->fetchColumn(); } catch (Throwable $e) {}
try { $stats['orders'] = (int)$pdo->query('SELECT COUNT(*) FROM nm_orders')->fetchColumn(); } catch (Throwable $e) {}
try { $stats['tickets'] = (int)$pdo->query("SELECT COUNT(*) FROM nm_tickets WHERE status IN ('open','pending_staff','pending_user')")->fetchColumn(); } catch (Throwable $e) {}
?>
<header class="as-head">
  <div>
    <div class="as-kicker">Dashboard</div>
    <h1 class="as-title">Обзор</h1>
    <p class="as-sub">Сводка по площадке. Панель доступна только по адресу /root/admin.</p>
  </div>
</header>

<div class="as-stats">
  <div class="as-stat">
    <div class="as-stat__label">Пользователи</div>
    <div class="as-stat__val"><?= (int)$stats['users'] ?></div>
  </div>
  <div class="as-stat">
    <div class="as-stat__label">Активные лоты</div>
    <div class="as-stat__val"><?= (int)$stats['lots'] ?></div>
  </div>
  <div class="as-stat">
    <div class="as-stat__label">Сделки</div>
    <div class="as-stat__val"><?= (int)$stats['orders'] ?></div>
  </div>
  <div class="as-stat">
    <div class="as-stat__label">Открытые тикеты</div>
    <div class="as-stat__val"><?= (int)$stats['tickets'] ?></div>
  </div>
</div>

<div class="as-grid-2">
  <section class="as-card">
    <h2 style="margin:0 0 10px;font-size:16px;font-weight:800;color:var(--as-text)">Быстрые ссылки</h2>
    <div style="display:flex;flex-wrap:wrap;gap:8px">
      <a class="pr-mini" href="/root/admin/users">Пользователи</a>
      <a class="pr-mini" href="/root/admin/tickets">Обращения</a>
      <a class="pr-mini" href="/root/admin/orders">Сделки</a>
      <a class="pr-mini" href="/root/admin/staff">Администрация</a>
    </div>
  </section>
  <section class="as-card">
    <h2 style="margin:0 0 10px;font-size:16px;font-weight:800;color:var(--as-text)">Доступ</h2>
    <p class="pr-hint">Редактирование пользователей — с 4 lvl. Роли и система — с 8–9 lvl. Левый список разделов прокручивается при переполнении, скроллбар скрыт.</p>
  </section>
</div>
