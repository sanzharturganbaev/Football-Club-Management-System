<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if ($cur = currentUser()) {
    header('Location: ' . homeByRole($cur));
    exit;
}

$pdo = getPDO();
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $teamName = trim($_POST['team_name'] ?? '');
    $password = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
        $error = 'Логин должен содержать от 3 до 32 символов (латиница, цифры, _ . -).';
    } elseif (mb_strlen($fullName) < 2) {
        $error = 'Укажите ваше ФИО.';
    } elseif (mb_strlen($teamName) < 2) {
        $error = 'Укажите название вашей команды.';
    } elseif (strlen($password) < 6) {
        $error = 'Пароль должен содержать минимум 6 символов.';
    } elseif ($password !== $passwordConfirm) {
        $error = 'Пароли не совпадают.';
    } else {
        $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetch()) {
            $error = 'Этот логин уже занят. Выберите другой.';
        } else {
            // Самостоятельная регистрация тренера с названием команды — ожидает одобрения суперадмином
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare('
                INSERT INTO users (username, password_hash, role, status, full_name, team_name, player_id)
                VALUES (?, ?, "coach", "pending", ?, ?, NULL)
            ');
            $stmt->execute([$username, $hash, $fullName, $teamName]);

            $success = 'Заявка на регистрацию отправлена! Ожидайте подтверждения суперадмином.';
        }
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Регистрация тренера</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body class="login-page">
  <div class="login-box" style="max-width:460px;">
    <div style="margin-bottom:20px;">
      <div style="font-weight:700;font-size:18px;">Регистрация тренера</div>
      <div style="font-size:12px;color:#516359;">Заявка на доступ (подтверждается суперадмином)</div>
    </div>

    <?php if ($error): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
      <div class="alert alert-warn"><?= e($success) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
      <div style="margin-bottom:12px;">
        <label for="full_name">ФИО</label>
        <input id="full_name" name="full_name" required placeholder="Введите ФИО" value="<?= e($_POST['full_name'] ?? '') ?>" />
      </div>
      <div style="margin-bottom:12px;">
        <label for="team_name">Название команды</label>
        <input id="team_name" name="team_name" required placeholder="Введите название команды" value="<?= e($_POST['team_name'] ?? '') ?>" />
      </div>
      <div style="margin-bottom:12px;">
        <label for="username">Логин (латиницей)</label>
        <input id="username" name="username" required placeholder="Введите логин" value="<?= e($_POST['username'] ?? '') ?>" />
      </div>
      <div class="form-row">
        <div>
          <label for="password">Пароль (от 6 симв.)</label>
          <input id="password" name="password" type="password" required />
        </div>
        <div>
          <label for="password_confirm">Повтор пароля</label>
          <input id="password_confirm" name="password_confirm" type="password" required />
        </div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:10px;">
        Отправить заявку на регистрацию
      </button>
    </form>

    <div style="margin-top:14px;font-size:12px;color:#516359;text-align:center;">
      Игрокам регистрироваться не нужно — логин и пароль выдаёт тренер.
    </div>

    <div style="margin-top:12px;text-align:center;font-size:13px;">
      Уже есть аккаунт? <a href="login.php" style="color:#15803D;font-weight:600;text-decoration:none;">Войти</a>
    </div>
  </div>
</body>
</html>