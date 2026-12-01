<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireCoach();
$coachId = (int)$user['id'];
$pdo = getPDO();
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_player') {
        $fullName = trim($_POST['full_name'] ?? '');
        $birthYear = (int)($_POST['birth_year'] ?? 2011);
        $jerseyNumber = (int)($_POST['jersey_number'] ?? 1);
        $position = in_array($_POST['position'] ?? '', ['ВР', 'ЗЩ', 'ПЗ', 'НП'], true) ? $_POST['position'] : 'ПЗ';
        $contactName = trim($_POST['parent_name'] ?? '');
        $contactPhone = trim($_POST['parent_phone'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (mb_strlen($fullName) < 2) {
            $error = 'Укажите ФИО игрока.';
        } elseif (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
            $error = 'Логин игрока должен содержать от 3 до 32 символов (латиница, цифры, _ . -).';
        } elseif (strlen($password) < 6) {
            $error = 'Пароль игрока должен содержать минимум 6 символов.';
        } else {
            $check = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
            $check->execute([$username]);
            if ($check->fetch()) {
                $error = 'Логин «' . $username . '» уже занят. Выберите другой логин для игрока.';
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('INSERT INTO players (coach_id, full_name, birth_year, jersey_number, position, parent_name, parent_phone) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $stmt->execute([
                        $coachId,
                        $fullName,
                        $birthYear,
                        $jerseyNumber,
                        $position,
                        $contactName,
                        $contactPhone,
                    ]);
                    $newId = (int)$pdo->lastInsertId();

                    $pdo->prepare("INSERT INTO medical_records (player_id, status, notes) VALUES (?, 'ready', 'Допущен к играм')")
                        ->execute([$newId]);

                    $pdo->prepare("INSERT INTO users (username, password_hash, role, status, full_name, player_id) VALUES (?, ?, 'player', 'active', ?, ?)")
                        ->execute([$username, password_hash($password, PASSWORD_DEFAULT), $fullName, $newId]);

                    $pdo->commit();
                    $message = 'Игрок добавлен в состав, аккаунт @' . $username . ' создан.';
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    $error = 'Не удалось добавить игрока: ' . $e->getMessage();
                }
            }
        }
    } elseif ($action === 'delete_player') {
        $pid = (int)$_POST['player_id'];
        $own = $pdo->prepare('SELECT id FROM players WHERE id = ? AND coach_id = ? LIMIT 1');
        $own->execute([$pid, $coachId]);
        if ($own->fetch()) {
            $pdo->prepare('DELETE FROM users WHERE player_id = ?')->execute([$pid]);
            $pdo->prepare('DELETE FROM players WHERE id = ? AND coach_id = ?')->execute([$pid, $coachId]);
            $message = 'Игрок и его аккаунт удалены из заявки.';
        }
    }
}

$posFilter = $_GET['pos'] ?? '';
$sql = "
    SELECT p.*,
           u.username AS account_username,
           mr.status AS med_status,
           mr.expected_return_date,
           COALESCE(att.att_pct, 100) AS att_pct,
           COALESCE(st.goals, 0) AS goals,
           COALESCE(st.assists, 0) AS assists,
           COALESCE(st.minutes_played, 0) AS minutes_played
    FROM players p
    LEFT JOIN (
        SELECT player_id, MIN(username) AS username
        FROM users
        WHERE role = 'player' AND player_id IS NOT NULL
        GROUP BY player_id
    ) u ON u.player_id = p.id
    LEFT JOIN medical_records mr ON mr.player_id = p.id
    LEFT JOIN (
        SELECT player_id,
               ROUND(SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) * 100.0 / COUNT(*)) AS att_pct
        FROM training_attendance
        GROUP BY player_id
    ) att ON att.player_id = p.id
    LEFT JOIN (
        SELECT mp.player_id,
               SUM(mp.goals) AS goals,
               SUM(mp.assists) AS assists,
               SUM(mp.minutes_played) AS minutes_played
        FROM match_protocols mp
        JOIN matches m ON m.id = mp.match_id AND m.status = 'completed'
        WHERE mp.called_up = 1
        GROUP BY mp.player_id
    ) st ON st.player_id = p.id
    WHERE p.coach_id = ?
";
$params = [$coachId];
if ($posFilter && in_array($posFilter, ['ВР', 'ЗЩ', 'ПЗ', 'НП'], true)) {
    $sql .= " AND p.position = ?";
    $params[] = $posFilter;
}
$sql .= " ORDER BY p.jersey_number ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$players = $stmt->fetchAll();

$pageTitle = 'Состав команды';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
  <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
  <h2 class="card-title">Добавить игрока в заявку и выдать доступ</h2>
  <p class="card-sub">Игрок сразу попадёт в состав команды и сможет входить по выданному логину и паролю</p>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
    <input type="hidden" name="action" value="add_player" />
    <div class="form-row">
      <div>
        <label>ФИО игрока</label>
        <input name="full_name" required placeholder="Введите ФИО игрока" value="<?= $error ? e($_POST['full_name'] ?? '') : '' ?>" />
      </div>
      <div>
        <label>Номер</label>
        <input name="jersey_number" type="number" min="1" max="99" value="<?= $error ? (int)($_POST['jersey_number'] ?? 1) : 1 ?>" required />
      </div>
      <div>
        <label>Год рождения</label>
        <input name="birth_year" type="number" min="2006" max="2020" value="<?= $error ? (int)($_POST['birth_year'] ?? 2011) : 2011 ?>" required />
      </div>
      <div>
        <label>Амплуа</label>
        <select name="position">
          <option value="ВР">ВР</option>
          <option value="ЗЩ">ЗЩ</option>
          <option value="ПЗ" selected>ПЗ</option>
          <option value="НП">НП</option>
        </select>
      </div>
      <div>
        <label>Логин игрока</label>
        <input name="username" required placeholder="Введите логин" value="<?= $error ? e($_POST['username'] ?? '') : '' ?>" />
      </div>
      <div>
        <label>Пароль (от 6 симв.)</label>
        <input name="password" type="password" required placeholder="Минимум 6 символов" />
      </div>
      <div>
        <label>Контактное лицо</label>
        <input name="parent_name" placeholder="Необязательно" value="<?= $error ? e($_POST['parent_name'] ?? '') : '' ?>" />
      </div>
      <div>
        <label>Телефон</label>
        <input name="parent_phone" placeholder="Номер телефона" value="<?= $error ? e($_POST['parent_phone'] ?? '') : '' ?>" />
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Добавить игрока и создать логин</button>
  </form>
</div>

<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;flex-wrap:wrap;gap:10px;">
    <h2 class="card-title" style="margin:0;">Список игроков (<?= count($players) ?>)</h2>
    <div style="display:flex;gap:6px;">
      <?php foreach (['' => 'Все', 'ВР' => 'ВР', 'ЗЩ' => 'ЗЩ', 'ПЗ' => 'ПЗ', 'НП' => 'НП'] as $k => $lbl): ?>
        <a href="players.php<?= $k ? '?pos=' . urlencode($k) : '' ?>" class="btn <?= $posFilter === $k ? 'btn-primary' : '' ?>"><?= e($lbl) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>№</th>
        <th>Игрок</th>
        <th>Логин</th>
        <th>Амплуа</th>
        <th class="num">Г.р.</th>
        <th class="num">Посещаемость %</th>
        <th class="num">Г + П</th>
        <th class="num">Мин.</th>
        <th>Медстатус</th>
        <th class="num">Действие</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$players): ?>
        <tr>
          <td colspan="10" style="text-align:center;color:#516359;padding:24px;">В составе команды пока нет игроков.</td>
        </tr>
      <?php endif; ?>
      <?php foreach ($players as $p): ?>
        <tr>
          <td class="num" style="text-align:left;">#<?= (int)$p['jersey_number'] ?></td>
          <td>
            <strong><?= e($p['full_name']) ?></strong>
            <?php if ($p['parent_name'] || $p['parent_phone']): ?>
              <div style="font-size:11px;color:#516359;"><?= e(trim($p['parent_name'] . ' ' . $p['parent_phone'])) ?></div>
            <?php endif; ?>
          </td>
          <td style="font-size:12px;color:#15803D;font-weight:600;">
            <?= $p['account_username'] ? '@' . e($p['account_username']) : '<span style="color:#516359;font-weight:400;">—</span>' ?>
          </td>
          <td><?= e($p['position']) ?></td>
          <td class="num"><?= (int)$p['birth_year'] ?></td>
          <td class="num"><strong><?= (int)$p['att_pct'] ?>%</strong></td>
          <td class="num"><?= (int)$p['goals'] ?> + <?= (int)$p['assists'] ?></td>
          <td class="num"><?= (int)$p['minutes_played'] ?>′</td>
          <td>
            <?php if ($p['med_status'] === 'injured'): ?>
              <span class="status-injured">Травма</span>
            <?php elseif ($p['med_status'] === 'limited'): ?>
              <span class="status-limited">Ограничения</span>
            <?php else: ?>
              <span class="status-ready">Готов к игре</span>
            <?php endif; ?>
          </td>
          <td class="num">
            <form method="post" style="display:inline;" onsubmit="return confirm('Удалить игрока и его аккаунт?');">
              <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
              <input type="hidden" name="action" value="delete_player" />
              <input type="hidden" name="player_id" value="<?= (int)$p['id'] ?>" />
              <button type="submit" class="btn btn-danger">Удалить</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>