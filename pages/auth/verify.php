<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
$token = trim((string)($_GET['token'] ?? ''));
$ok = false;
$msg = 'Ссылка недействительна или устарела.';

if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
 try {
 $st = $pdo->prepare(
 'SELECT id, public_id FROM users
 WHERE verify_token = ? AND (verify_token_expires IS NULL OR verify_token_expires > NOW())
 LIMIT 1'
 );
 $st->execute([$token]);
 $row = $st->fetch();
 if ($row) {
 $pdo->prepare(
 'UPDATE users SET email_verified_at = NOW(), verify_token = NULL, verify_token_expires = NULL WHERE id = ?'
 )->execute([(int)$row['id']]);
 session_regenerate_id(true);
 $_SESSION['user_id'] = (int)$row['id'];
 unset($_SESSION['pending_verify_email'], $_SESSION['pending_verify_user'], $_SESSION['last_verify_token']);
 $ok = true;
 $msg = 'Email подтверждён. Добро пожаловать!';
 redirect('/users/' . (string)$row['public_id'] . '/');
 }
 } catch (Throwable $e) {
 $msg = 'Ошибка подтверждения. Проверьте миграцию verify_token.';
 }
}

$pageTitle = 'Подтверждение - NULLMARKET';
$user = null;
require dirname(__DIR__, 2) . '/includes/header.php';
?>
<main id="main-content" class="auth">
 <div class="auth__panel">
 <h1 class="auth__title"><?= $ok ? 'Готово' : 'Ошибка' ?></h1>
 <p class="auth__sub"><?= e($msg) ?></p>
 <p class="auth__foot"><a href="/auth/login">Войти</a></p>
 </div>
</main>
<?php
require dirname(__DIR__, 2) . '/includes/footer.php';
