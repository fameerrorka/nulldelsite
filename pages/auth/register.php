<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__, 2) . '/includes/promocodes.php';
require_guest();

$pageTitle = 'Регистрация - NULLMARKET';
$activeNav = '';
$error = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 if (!csrf_verify($_POST['csrf'] ?? null)) {
 $error = 'Сессия устарела. Обновите страницу.';
 } elseif (!auth_rate_limit('register:' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 5, 600)) {
 $error = 'Слишком много попыток регистрации.';
 } else {
 $username = trim((string)($_POST['username'] ?? ''));
 $email = trim((string)($_POST['email'] ?? ''));
 $password = (string)($_POST['password'] ?? '');
 $password2 = (string)($_POST['password2'] ?? '');

 if (!preg_match('/^[a-zA-Z0-9_.]{3,32}$/', $username)) {
 $error = 'Ник: 3-32 символа, латиница, цифры, _ и .';
 } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
 $error = 'Укажите корректный email.';
 } elseif (strlen($password) < 8) {
 $error = 'Пароль не короче 8 символов.';
 } elseif ($password !== $password2) {
 $error = 'Пароли не совпадают.';
 } else {
 try {
 $st = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
 $st->execute([$username, $email]);
 if ($st->fetch()) {
 $error = 'Такой ник или email уже занят.';
 } else {
 $hash = password_hash($password, PASSWORD_DEFAULT);
 $theme = resolve_theme(null);
 $publicId = generate_public_id($pdo);

 $ins = $pdo->prepare(
 'INSERT INTO users (public_id, username, email, password, theme, role, created_at)
 VALUES (?, ?, ?, ?, ?, \'user\', NOW())'
 );
 $ins->execute([$publicId, $username, $email, $hash, $theme]);
 $id = (int)$pdo->lastInsertId();
 try { $pdo->prepare('UPDATE users SET email_verified_at = NOW() WHERE id = ?')->execute([$id]); } catch (Throwable $e) {}

 // подтверждение почты временно не блокирует
 try {
 $token = create_email_verify_token($pdo, $id);
 if ($token) {
 nm_send_verification_mail($email, $username, $token);
 }
 } catch (Throwable $e) {}
 session_regenerate_id(true);
 $_SESSION['user_id'] = $id;
                    $_SESSION['theme'] = $theme;
                    $promoCode = trim((string)($_POST['promo_code'] ?? ''));
                    if ($promoCode !== '') {
                        try {
                            $newUser = ['id' => $id, 'username' => $username, 'email' => $email, 'public_id' => $publicId];
                            nm_promo_ensure_tables($pdo);
                            nm_promo_activate_for_user($pdo, $newUser, $promoCode, true);
                        } catch (Throwable $e) {}
                    }
                    redirect('/users/' . $publicId . '/');
 }
 } catch (Throwable $e) {
 $error = 'Не удалось создать аккаунт. Проверьте структуру таблицы users (public_id, theme, verify_token).';
 }
 }
 }
}

$user = null;
require dirname(__DIR__, 2) . '/includes/header.php';
require dirname(__DIR__, 2) . '/templates/auth/register.php';
require dirname(__DIR__, 2) . '/includes/footer.php';
