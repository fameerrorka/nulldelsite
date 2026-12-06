<?php
/** @var array $user */
/** @var string $adminSection */
/** @var int $adminLevel */
/** @var string $error */
/** @var string $success */
/** @var array $data */
$section = $adminSection ?: 'overview';
$lvl = (int)($adminLevel ?? 0);

$groups = [
  'Основное' => [
    ['id' => 'overview', 'label' => 'Обзор', 'min' => 1],
    ['id' => 'online', 'label' => 'Онлайн', 'min' => 1],
  ],
  'Люди' => [
    ['id' => 'users', 'label' => 'Пользователи', 'min' => 1],
    ['id' => 'staff', 'label' => 'Администрация', 'min' => 1],
    ['id' => 'staff_profile', 'label' => 'Стафф-профиль', 'min' => 1],
    ['id' => 'hierarchy', 'label' => 'Иерархия', 'min' => 1],
  ],
  'Сервис' => [
    ['id' => 'tickets', 'label' => 'Обращения', 'min' => 1],
    ['id' => 'orders', 'label' => 'Сделки', 'min' => 4],
    ['id' => 'lots', 'label' => 'Лоты', 'min' => 4],
    ['id' => 'premium', 'label' => 'Подписки', 'min' => 4],
    ['id' => 'finance', 'label' => 'Финансы', 'min' => 6],
  ],
  'Система' => [
    ['id' => 'roles', 'label' => 'Роли', 'min' => 8],
    ['id' => 'maintenance', 'label' => 'Техработы', 'min' => 9],
    ['id' => 'settings', 'label' => 'Настройки', 'min' => 9],
  ],
];
?>
<div class="as-shell">
  <aside class="as-side">
    <div class="as-side__brand">
      <div class="as-side__logo">NM</div>
      <div>
        <div class="as-side__name">Админ-панель</div>
        <div class="as-side__you"><?= e((string)($user['username'] ?? '')) ?> · <?= (int)$lvl ?> lvl</div>
      </div>
    </div>
    <nav class="as-nav" aria-label="Разделы">
      <?php foreach ($groups as $gName => $items): ?>
        <?php
          $visible = array_filter($items, fn($it) => $lvl >= (int)$it['min']);
          if (!$visible) continue;
        ?>
        <div class="as-nav__group">
          <div class="as-nav__label"><?= e($gName) ?></div>
          <?php foreach ($visible as $it): ?>
            <a class="as-nav__link <?= $section === $it['id'] ? 'is-active' : '' ?>"
               href="/root/admin/<?= e($it['id']) ?>">
              <span class="as-nav__ico">●</span>
              <?= e($it['label']) ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="as-side__foot">
      <a href="/">На сайт</a>
      <a href="/market">Биржа</a>
      <a href="/me/tickets">Тикеты</a>
    </div>
  </aside>
  <main class="as-main">
    <?php if (!empty($error)): ?><div class="cr-alert cr-alert--err"><?= e($error) ?></div><?php endif; ?>
    <?php if (!empty($success)): ?><div class="cr-alert cr-alert--ok"><?= e($success) ?></div><?php endif; ?>
    <?php
      $file = dirname(__DIR__) . '/admin/sections/' . preg_replace('/[^a-z0-9_\-]/i', '', $section) . '.php';
      if (!is_file($file)) {
          $file = dirname(__DIR__) . '/admin/sections/overview.php';
      }
      require $file;
    ?>
  </main>
</div>
