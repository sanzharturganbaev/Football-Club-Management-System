<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$admin = requireSuperAdmin();
$pdo = getPDO();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_user') {
        $username = trim($_POST['username'] ?? '');
        $fullName = trim($_POST['full_name'] ?? '');
        $teamName = trim($_POST['team_name'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = in_array($_POST['role'] ?? '', ['superadmin', 'coach'], true) ? $_POST['role'] : 'coach';

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username) || strlen($password) < 6) {
            $error = 'Логин (от 3 симв.) и пароль (от 6 симв.) обязательны.';
        } else {
            $exists = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $exists->execute([$username]);
            if ($exists->fetch()) {
                $error = 'Пользователь с таким логином уже существует.';
            } else {
                $pdo->prepare('INSERT INTO users (username, password_hash, role, status, full_name, team_name, player_id) VALUES (?, ?, ?, "active", ?, ?, NULL)')
                    ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $role, $fullName ?: $username, $role === 'coach' ? $teamName : '']);
                $message = 'Аккаунт успешно создан.';
            }
        }
    } elseif ($action === 'update_user') {
        $uid = (int)$_POST['user_id'];
        $role = in_array($_POST['role'] ?? '', ['superadmin', 'coach', 'player'], true) ? $_POST['role'] : 'coach';
        $status = in_array($_POST['status'] ?? '', ['active', 'pending', 'blocked'], true) ? $_POST['status'] : 'active';

        if ($uid === (int)$admin['id'] && ($role !== 'superadmin' || $status !== 'active')) {
            $error = 'Нельзя понизить или заблокировать свой собственный аккаунт суперадмина.';
        } else {
            if ($role === 'player') {
                $pdo->prepare('UPDATE users SET role = ?, status = ? WHERE id = ?')
                    ->execute([$role, $status, $uid]);
            } else {
                $pdo->prepare('UPDATE users SET role = ?, status = ?, player_id = NULL WHERE id = ?')
                    ->execute([$role, $status, $uid]);
            }
            if (!empty($_POST['new_password']) && strlen($_POST['new_password']) >= 6) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($_POST['new_password'], PASSWORD_DEFAULT), $uid]);
            }
            $message = 'Права и статус аккаунта обновлены.';
        }
    } elseif ($action === 'delete_user') {
        $uid = (int)$_POST['user_id'];
        if ($uid === (int)$admin['id']) {
            $error = 'Нельзя удалить свой собственный аккаунт.';
        } else {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE u FROM users u JOIN players p ON p.id = u.player_id WHERE p.coach_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM players WHERE coach_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM trainings WHERE coach_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM matches WHERE coach_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                $pdo->commit();
                $message = 'Аккаунт удалён.';
            } catch (Throwable $e) {
                $pdo->rollBack();
                $error = 'Не удалось удалить аккаунт: ' . $e->getMessage();
            }
        }
    }
}

$users = $pdo->query('
    SELECT u.*, p.full_name AS player_name, p.jersey_number
    FROM users u
    LEFT JOIN players p ON p.id = u.player_id
    ORDER BY FIELD(u.status, "pending", "active", "blocked"), FIELD(u.role, "superadmin", "coach", "player"), u.id DESC
')->fetchAll();

$counts = ['total' => count($users), 'active' => 0, 'pending' => 0, 'blocked' => 0];
foreach ($users as $u) {
    $st = $u['status'] ?? 'active';
    if (isset($counts[$st])) $counts[$st]++;
}

$pageTitle = 'Управление аккаунтами (Суперадмин)';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="grid-4">
  <div class="card">
    <div class="kpi-label">Всего аккаунтов</div>
    <div class="kpi-value"><?= $counts['total'] ?></div>
  </div>
  <div class="card">
    <div class="kpi-label">Активные</div>
    <div class="kpi-value status-ready"><?= $counts['active'] ?></div>
  </div>
  <div class="card">
    <div class="kpi-label">Ожидают одобрения</div>
    <div class="kpi-value status-limited"><?= $counts['pending'] ?></div>
  </div>
  <div class="card">
    <div class="kpi-label">Заблокированы</div>
    <div class="kpi-value status-injured"><?= $counts['blocked'] ?></div>
  </div>
</div>

<div class="card" style="margin-bottom:20px;">
  <h2 class="card-title">Создать аккаунт тренера или суперадмина</h2>
  <p class="card-sub">Аккаунты игроков создаёт тренер при добавлении футболиста во вкладке «Состав команды»</p>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
    <input type="hidden" name="action" value="create_user" />
    <div class="form-row">
      <div>
        <label>ФИО</label>
        <input name="full_name" required placeholder="ФИО пользователя" />
      </div>
      <div>
        <label>Название команды (для тренера)</label>
        <input name="team_name" placeholder="Название команды" />
      </div>
      <div>
        <label>Логин</label>
        <input name="username" required placeholder="Введите логин" />
      </div>
      <div>
        <label>Пароль (от 6 симв.)</label>
        <input name="password" type="password" required />
      </div>
      <div>
        <label>Роль</label>
        <select name="role">
          <option value="coach">Тренер</option>
          <option value="superadmin">Суперадмин</option>
        </select>
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Создать аккаунт</button>
  </form>
</div>

<div class="card">
  <h2 class="card-title">Все зарегистрированные аккаунты</h2>
  <p class="card-sub">Подтверждайте заявки после регистрации, меняйте роли, сбрасывайте пароли или блокируйте доступ</p>

  <table>
    <thead>
      <tr>
        <th>Пользователь / Логин</th>
        <th>Роль</th>
        <th>Статус</th>
        <th>Команда / Игрок</th>
        <th>Новый пароль</th>
        <th>Последний вход</th>
        <th class="num">Действия</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u):
        $uid = (int)$u['id'];
      ?>
        <tr>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
            <input type="hidden" name="action" value="update_user" />
            <input type="hidden" name="user_id" value="<?= $uid ?>" />
            <td>
              <strong><?= e($u['full_name']) ?></strong>
              <div style="font-size:11px;color:#516359;">@<?= e($u['username']) ?></div>
            </td>
            <td>
              <select name="role">
                <option value="player" <?= $u['role'] === 'player' ? 'selected' : '' ?>>Игрок</option>
                <option value="coach" <?= $u['role'] === 'coach' ? 'selected' : '' ?>>Тренер</option>
                <option value="superadmin" <?= $u['role'] === 'superadmin' ? 'selected' : '' ?>>Суперадмин</option>
              </select>
            </td>
            <td>
              <select name="status">
                <option value="active" <?= ($u['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Активен</option>
                <option value="pending" <?= ($u['status'] ?? '') === 'pending' ? 'selected' : '' ?>>Ожидает</option>
                <option value="blocked" <?= ($u['status'] ?? '') === 'blocked' ? 'selected' : '' ?>>Заблокирован</option>
              </select>
            </td>
            <td style="font-size:12px;color:#516359;">
              <?php if ($u['player_name']): ?>
                <?= '#' . (int)$u['jersey_number'] . ' ' . e($u['player_name']) ?>
              <?php elseif (!empty($u['team_name'])): ?>
                <?= e($u['team_name']) ?>
              <?php else: ?>
                —
              <?php endif; ?>
            </td>
            <td>
              <input name="new_password" type="password" placeholder="Если нужно сменить" />
            </td>
            <td style="font-size:11.5px;color:#516359;white-space:nowrap;">
              <?= $u['last_login_at'] ? e($u['last_login_at']) : 'Ещё не входил' ?>
            </td>
            <td class="num" style="white-space:nowrap;">
              <button type="submit" class="btn btn-primary">Сохранить</button>
              <?php if ($uid !== (int)$admin['id']): ?>
                <button type="submit" name="action" value="delete_user" class="btn btn-danger" onclick="return confirm('Удалить аккаунт?');">Удалить</button>
              <?php endif; ?>
            </td>
          </form>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>