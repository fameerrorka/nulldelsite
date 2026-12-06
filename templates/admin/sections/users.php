<?php
/** @var PDO $pdo */
/** @var int $adminLevel */
/** @var array $user */
$lvl = (int)$adminLevel;
$canEdit = $lvl >= 4;
$q = trim((string)($_GET['q'] ?? ''));
$rows = [];
try {
  if ($q !== '') {
    $st = $pdo->prepare(
      'SELECT id, public_id, username, email, role, admin_level, admin_role, balance, created_at, premium_plan, premium_until
       FROM users
       WHERE username LIKE ? OR email LIKE ? OR public_id LIKE ? OR CAST(id AS CHAR) = ?
       ORDER BY id DESC LIMIT 80'
    );
    $like = '%' . $q . '%';
    $st->execute([$like, $like, $like, $q]);
  } else {
    $st = $pdo->query(
      'SELECT id, public_id, username, email, role, admin_level, admin_role, balance, created_at, premium_plan, premium_until
       FROM users ORDER BY id DESC LIMIT 80'
    );
  }
  $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
  try {
    $st = $pdo->query('SELECT id, public_id, username, email, role, balance, created_at FROM users ORDER BY id DESC LIMIT 80');
    $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
  } catch (Throwable $e2) {}
}

$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editUser = null;
if ($canEdit && $editId > 0) {
  foreach ($rows as $r) {
    if ((int)$r['id'] === $editId) { $editUser = $r; break; }
  }
  if (!$editUser) {
    try {
      $st = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
      $st->execute([$editId]);
      $editUser = $st->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {}
  }
}
?>
<div class="as-head">
  <div>
    <div class="as-kicker">People</div>
    <h1 class="as-title">Пользователи</h1>
    <p class="as-sub">Поиск и <?= $canEdit ? 'ограниченное редактирование (4+ lvl)' : 'просмотр' ?>.</p>
  </div>
</div>

<form method="get" class="mk-filters" action="/root/admin/users">
  <input type="hidden" name="" value="" />
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Ник, email, public id…" />
  <button class="cr-btn cr-btn--primary" type="submit">Найти</button>
</form>

<?php if ($canEdit && $editUser): ?>
<section class="pr-card" style="margin-bottom:16px">
  <h2>Редактирование #<?= (int)$editUser['id'] ?> · <?= e($editUser['username'] ?? '') ?></h2>
  <form method="post" class="pr-form">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>" />
    <input type="hidden" name="action" value="user_update" />
    <input type="hidden" name="user_id" value="<?= (int)$editUser['id'] ?>" />
    <div class="pr-row">
      <label class="pr-field"><span>Ник</span>
        <input name="username" value="<?= e((string)($editUser['username'] ?? '')) ?>" maxlength="32" required />
      </label>
      <label class="pr-field"><span>Email</span>
        <input name="email" type="email" value="<?= e((string)($editUser['email'] ?? '')) ?>" required />
      </label>
    </div>
    <div class="pr-row">
      <label class="pr-field"><span>Баланс</span>
        <input name="balance" type="number" step="0.01" value="<?= e((string)($editUser['balance'] ?? '0')) ?>" />
      </label>
      <label class="pr-field"><span>Premium plan</span>
        <div class="nm-select">
          <select name="premium_plan" data-nm-select>
            <option value="">Нет</option>
            <?php foreach (['vip'=>'VIP','ruby'=>'Ruby','titan'=>'Titan'] as $k=>$lab): ?>
              <option value="<?= $k ?>" <?= (($editUser['premium_plan'] ?? '') === $k) ? 'selected' : '' ?>><?= $lab ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </label>
    </div>
    <label class="pr-field"><span>Premium до (YYYY-mm-dd HH:ii:ss)</span>
      <input name="premium_until" value="<?= e((string)($editUser['premium_until'] ?? '')) ?>" placeholder="2027-01-01 00:00:00" />
    </label>
    <?php if ($lvl < 8): ?>
      <p class="pr-hint">Роли администрации (8+) в этом режиме недоступны. Только профиль, баланс и premium.</p>
    <?php endif; ?>
    <button class="cr-btn cr-btn--primary" type="submit">Сохранить</button>
  </form>
</section>
<?php endif; ?>

<section class="pr-card">
  <div class="pr-table-wrap">
    <table class="pr-table">
      <thead>
        <tr>
          <th>ID</th><th>Ник</th><th>Email</th><th>Баланс</th><th>Premium</th><th>Адм</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= (int)$r['id'] ?><?php if (!empty($r['public_id'])): ?><div class="pr-sub">#<?= e($r['public_id']) ?></div><?php endif; ?></td>
          <td><strong><?= e($r['username'] ?? '') ?></strong></td>
          <td><?= e($r['email'] ?? '') ?></td>
          <td><?= e(number_format((float)($r['balance'] ?? 0), 2, '.', ' ')) ?> ₽</td>
          <td>
            <?php if (!empty($r['premium_plan'])): ?>
              <?= e(strtoupper((string)$r['premium_plan'])) ?>
              <?php if (!empty($r['premium_until'])): ?><div class="pr-sub">до <?= e(date('d.m.Y', strtotime((string)$r['premium_until']))) ?></div><?php endif; ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td><?= (int)($r['admin_level'] ?? 0) ?></td>
          <td>
            <?php if ($canEdit): ?>
              <a class="pr-mini" href="/root/admin/users?edit=<?= (int)$r['id'] ?><?= $q !== '' ? '&q=' . e(urlencode($q)) : '' ?>">Изменить</a>
            <?php endif; ?>
            <?php if (!empty($r['public_id'])): ?>
              <a class="pr-mini" href="/users/<?= e($r['public_id']) ?>/">Профиль</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="pr-empty">Никого не найдено</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
