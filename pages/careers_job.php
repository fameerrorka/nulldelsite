<?php
declare(strict_types=1);
/** @var PDO $pdo */

nm_session_start();
require_once dirname(__DIR__) . '/includes/careers_jobs.php';

$user = current_user($pdo);
$params = $GLOBALS['route_params'] ?? [];
$jobId = preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)($params['id'] ?? ''))) ?? '';
$job = $jobId !== '' ? nm_careers_job($jobId) : null;

if (!$job) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf'] ?? null)) {
        $error = 'Сессия устарела. Обновите страницу.';
    } elseif (!auth_rate_limit('career:' . ($_SERVER['REMOTE_ADDR'] ?? 'x'), 5, 900)) {
        $error = 'Слишком много заявок. Подождите немного.';
    } else {
        $name = trim((string)($_POST['name'] ?? ''));
        $contact = trim((string)($_POST['contact'] ?? ''));
        $age = trim((string)($_POST['age'] ?? ''));
        $city = trim((string)($_POST['city'] ?? ''));
        $hours = trim((string)($_POST['hours'] ?? ''));
        $experience = trim((string)($_POST['experience'] ?? ''));
        $motivation = trim((string)($_POST['motivation'] ?? ''));
        $about = trim((string)($_POST['about'] ?? ''));
        $portfolio = trim((string)($_POST['portfolio'] ?? ''));

        if ($name === '' || $contact === '' || mb_strlen($about) < 40 || mb_strlen($motivation) < 20) {
            $error = 'Заполните обязательные поля. «О себе» от 40 символов, мотивация от 20.';
        } else {
            $payload = json_encode([
                'job_id' => $job['id'],
                'job_title' => $job['title'],
                'dept' => $job['dept'],
                'age' => $age,
                'city' => $city,
                'hours' => $hours,
                'experience' => $experience,
                'motivation' => $motivation,
                'portfolio' => $portfolio,
            ], JSON_UNESCAPED_UNICODE);

            try {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS career_applications (
                        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        user_id INT UNSIGNED NULL,
                        full_name VARCHAR(120) NOT NULL,
                        contact VARCHAR(190) NOT NULL,
                        desired_role VARCHAR(120) NOT NULL,
                        age VARCHAR(16) NULL,
                        about TEXT NOT NULL,
                        meta_json TEXT NULL,
                        status VARCHAR(32) NOT NULL DEFAULT 'new',
                        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                try { $pdo->exec("ALTER TABLE career_applications ADD COLUMN meta_json TEXT NULL"); } catch (Throwable $e) {}

                $st = $pdo->prepare(
                    'INSERT INTO career_applications (user_id, full_name, contact, desired_role, age, about, meta_json)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $st->execute([
                    $user['id'] ?? null,
                    $name,
                    $contact,
                    $job['title'] . ' / ' . $job['dept'],
                    $age !== '' ? $age : null,
                    $about,
                    $payload,
                ]);
                $success = 'Заявка отправлена. Если отклик подойдёт, мы напишем на указанный контакт.';
            } catch (Throwable $e) {
                $error = 'Не удалось сохранить заявку. Попробуйте позже.';
            }
        }
    }
}

$pageTitle = $job['title'] . ' - Карьера NULLMARKET';
$activeNav = 'careers';
require dirname(__DIR__) . '/includes/header.php';
require dirname(__DIR__) . '/templates/careers_job.php';
require dirname(__DIR__) . '/includes/footer.php';
