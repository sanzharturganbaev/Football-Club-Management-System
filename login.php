<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

if ($cur = currentUser()) {
    header('Location: ' . homeByRole($cur));
    exit;
}

$error = '';
$info = isset($_GET['registered']) ? 'Регистрация завершена! Вы можете войти в систему.' : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $pdo = getPDO();
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        $status = $user['status'] ?? 'active';
        if ($status === 'pending') {
            $error = 'Ваш аккаунт ожидает подтверждения суперадмином.';
        } elseif ($status === 'blocked') {
            $error = 'Ваш аккаунт заблокирован суперадмином.';
        } else {
            session_regenerate_id(true);
            $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);
            $_SESSION['fcms_user'] = [
                'id' => (int)$user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'full_name' => $user['full_name'],
                'team_name' => $user['team_name'] ?? '',
                'player_id' => $user['player_id'] ? (int)$user['player_id'] : null,
            ];
            header('Location: ' . homeByRole($_SESSION['fcms_user']));
            exit;
        }
    } else {
        $error = 'Неверный логин или пароль.';
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Вход в систему</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body class="login-page">
  <div class="login-box">
    <div style="margin-bottom:20px;">
      <div style="font-weight:700;font-size:18px;">Вход в систему</div>
      <div style="font-size:12px;color:#516359;">Система управления футбольной командой</div>
    </div>

    <?php if ($info): ?>
      <div class="alert alert-success"><?= e($info) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
      <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
      <div style="margin-bottom:14px;">
        <label for="username">Логин</label>
        <input id="username" name="username" type="text" required placeholder="Введите логин" />
      </div>
      <div style="margin-bottom:18px;">
        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" required placeholder="Введите пароль" />
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;padding:10px;">
        Войти в систему
      </button>
    </form>

    <div style="margin-top:14px;text-align:center;font-size:13px;">
      Нет аккаунта? <a href="register.php" style="color:#15803D;font-weight:600;text-decoration:none;">Зарегистрироваться</a>
    </div>
  </div>
</body>
</html>