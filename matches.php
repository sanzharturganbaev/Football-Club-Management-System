<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireCoach();
$coachId = (int)$user['id'];
$pdo = getPDO();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create_match') {
        $stmt = $pdo->prepare('INSERT INTO matches (coach_id, match_date, start_time, opponent, venue_type, location, status, notes) VALUES (?, ?, ?, ?, ?, ?, "scheduled", ?)');
        $stmt->execute([
            $coachId,
            $_POST['match_date'],
            $_POST['start_time'],
            trim($_POST['opponent']),
            $_POST['venue_type'],
            trim($_POST['location']),
            trim($_POST['notes'] ?? ''),
        ]);
        header('Location: matches.php?id=' . (int)$pdo->lastInsertId());
        exit;
    } elseif ($action === 'save_protocol') {
        $matchId = (int)$_POST['match_id'];
        $ownMatch = $pdo->prepare('SELECT id FROM matches WHERE id = ? AND coach_id = ? LIMIT 1');
        $ownMatch->execute([$matchId, $coachId]);
        if ($ownMatch->fetch()) {
            $status = $_POST['match_status'] === 'completed' ? 'completed' : 'scheduled';
            $goalsAgainst = max(0, (int)($_POST['goals_against'] ?? 0));
            $goalsForInput = max(0, (int)($_POST['goals_for'] ?? 0));
            $notes = trim($_POST['notes'] ?? '');

            $ownPlayersStmt = $pdo->prepare('SELECT id FROM players WHERE coach_id = ?');
            $ownPlayersStmt->execute([$coachId]);
            $validPlayerIds = array_flip(array_map('intval', $ownPlayersStmt->fetchAll(PDO::FETCH_COLUMN)));

            $called = $_POST['called_up'] ?? [];
            $minutes = $_POST['minutes'] ?? [];
            $goals = $_POST['goals'] ?? [];
            $assists = $_POST['assists'] ?? [];
            $yellow = $_POST['yellow'] ?? [];
            $red = $_POST['red'] ?? [];

            $sumGoals = 0;
            $pdo->prepare('DELETE FROM match_protocols WHERE match_id = ?')->execute([$matchId]);
            $ins = $pdo->prepare('
                INSERT INTO match_protocols (match_id, player_id, called_up, minutes_played, goals, assists, yellow_cards, red_cards)
                VALUES (?, ?, 1, ?, ?, ?, ?, ?)
            ');

            foreach ($called as $playerId => $val) {
                $pid = (int)$playerId;
                if (!isset($validPlayerIds[$pid])) {
                    continue;
                }
                $g = max(0, (int)($goals[$pid] ?? 0));
                $sumGoals += $g;
                $ins->execute([
                    $matchId,
                    $pid,
                    $status === 'completed' ? max(0, (int)($minutes[$pid] ?? 0)) : 0,
                    $status === 'completed' ? $g : 0,
                    $status === 'completed' ? max(0, (int)($assists[$pid] ?? 0)) : 0,
                    $status === 'completed' ? max(0, (int)($yellow[$pid] ?? 0)) : 0,
                    $status === 'completed' ? max(0, (int)($red[$pid] ?? 0)) : 0,
                ]);
            }

            $finalGoalsFor = $status === 'completed' ? max($goalsForInput, $sumGoals) : 0;
            $pdo->prepare('UPDATE matches SET status = ?, goals_for = ?, goals_against = ?, notes = ? WHERE id = ? AND coach_id = ?')
                ->execute([$status, $finalGoalsFor, $status === 'completed' ? $goalsAgainst : 0, $notes, $matchId, $coachId]);

            $message = 'Протокол матча сохранён, статистика игроков пересчитана автоматически.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM matches WHERE coach_id = ? ORDER BY match_date DESC, id DESC');
$stmt->execute([$coachId]);
$matches = $stmt->fetchAll();
$selectedId = isset($_GET['id']) ? (int)$_GET['id'] : (int)($matches[0]['id'] ?? 0);
$selectedMatch = null;
foreach ($matches as $m) {
    if ((int)$m['id'] === $selectedId) {
        $selectedMatch = $m;
        break;
    }
}
if (!$selectedMatch && $matches) {
    $selectedMatch = $matches[0];
    $selectedId = (int)$selectedMatch['id'];
}

$stmt = $pdo->prepare('
    SELECT p.*, mr.status AS med_status, mr.injury_type
    FROM players p
    LEFT JOIN medical_records mr ON mr.player_id = p.id
    WHERE p.coach_id = ?
    ORDER BY p.jersey_number ASC
');
$stmt->execute([$coachId]);
$players = $stmt->fetchAll();

$protoMap = [];
if ($selectedId) {
    $stmt = $pdo->prepare('SELECT * FROM match_protocols WHERE match_id = ?');
    $stmt->execute([$selectedId]);
    foreach ($stmt->fetchAll() as $row) {
        $protoMap[(int)$row['player_id']] = $row;
    }
}

$pageTitle = 'Матчи и протоколы';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
  <h2 class="card-title">Добавить матч в календарь</h2>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
    <input type="hidden" name="action" value="create_match" />
    <div class="form-row">
      <div>
        <label>Дата</label>
        <input type="date" name="match_date" value="<?= date('Y-m-d') ?>" required />
      </div>
      <div>
        <label>Время</label>
        <input type="time" name="start_time" value="14:00" required />
      </div>
      <div>
        <label>Соперник</label>
        <input name="opponent" placeholder="Название команды соперника" required />
      </div>
      <div>
        <label>Поле</label>
        <select name="venue_type">
          <option value="home">Домашний</option>
          <option value="away">Выездной</option>
        </select>
      </div>
      <div>
        <label>Стадион</label>
        <input name="location" placeholder="Укажите стадион" required />
      </div>
    </div>
    <button type="submit" class="btn btn-primary">Добавить матч</button>
  </form>
</div>

<div class="grid-split">
  <div class="card">
    <h2 class="card-title">Календарь игр</h2>
    <p class="card-sub">Выберите матч для заявки или протокола</p>
    <?php if (!$matches): ?>
      <p style="font-size:13px;color:#516359;">Матчей пока нет.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:8px;">
        <?php foreach ($matches as $m): ?>
          <a href="matches.php?id=<?= (int)$m['id'] ?>"
             class="btn"
             style="justify-content:space-between;<?= (int)$m['id'] === $selectedId ? 'border-color:#15803D;background:#ECFDF5;' : '' ?>">
            <span>
              <strong><?= e($m['opponent']) ?></strong><br/>
              <span style="font-size:11px;color:#516359;"><?= e(formatRuDate($m['match_date'])) ?> · <?= $m['venue_type'] === 'home' ? 'Дома' : 'Выезд' ?></span>
            </span>
            <strong class="num">
              <?= $m['status'] === 'completed' ? ((int)$m['goals_for'] . ' : ' . (int)$m['goals_against']) : 'План' ?>
            </strong>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <?php if ($selectedMatch): ?>
      <h2 class="card-title">Протокол: <?= e($selectedMatch['opponent']) ?></h2>
      <p class="card-sub"><?= e(formatRuDate($selectedMatch['match_date'])) ?> · <?= e($selectedMatch['location']) ?></p>

      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
        <input type="hidden" name="action" value="save_protocol" />
        <input type="hidden" name="match_id" value="<?= (int)$selectedMatch['id'] ?>" />

        <div class="form-row">
          <div>
            <label>Статус матча</label>
            <select name="match_status">
              <option value="scheduled" <?= $selectedMatch['status'] === 'scheduled' ? 'selected' : '' ?>>Запланирован</option>
              <option value="completed" <?= $selectedMatch['status'] === 'completed' ? 'selected' : '' ?>>Сыгран</option>
            </select>
          </div>
          <div>
            <label>Наши голы</label>
            <input type="number" min="0" name="goals_for" value="<?= (int)$selectedMatch['goals_for'] ?>" />
          </div>
          <div>
            <label>Голы соперника</label>
            <input type="number" min="0" name="goals_against" value="<?= (int)$selectedMatch['goals_against'] ?>" />
          </div>
        </div>
        <div style="margin-bottom:14px;">
          <label>Комментарий к матчу</label>
          <input name="notes" value="<?= e($selectedMatch['notes']) ?>" />
        </div>

        <table>
          <thead>
            <tr>
              <th>Заявка</th>
              <th>Игрок и допуск</th>
              <th class="num">Мин.</th>
              <th class="num">Голы</th>
              <th class="num">Пасы</th>
              <th class="num">ЖК</th>
              <th class="num">КК</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$players): ?>
              <tr>
                <td colspan="7" style="text-align:center;color:#516359;padding:18px;">Добавьте игроков во вкладке «Состав команды».</td>
              </tr>
            <?php endif; ?>
            <?php foreach ($players as $p):
              $pid = (int)$p['id'];
              $pr = $protoMap[$pid] ?? null;
              $checked = $pr && (int)$pr['called_up'] === 1;
            ?>
              <tr>
                <td>
                  <input type="checkbox" name="called_up[<?= $pid ?>]" value="1" <?= $checked ? 'checked' : '' ?> style="width:16px;height:16px;" />
                </td>
                <td>
                  <strong>#<?= (int)$p['jersey_number'] ?> <?= e($p['full_name']) ?></strong>
                  <?php if ($p['med_status'] === 'injured'): ?>
                    <div class="status-injured" style="font-size:11px;">Травма: <?= e($p['injury_type']) ?></div>
                  <?php elseif ($p['med_status'] === 'limited'): ?>
                    <div class="status-limited" style="font-size:11px;">Ограничения: <?= e($p['injury_type']) ?></div>
                  <?php endif; ?>
                </td>
                <td><input type="number" min="0" max="120" name="minutes[<?= $pid ?>]" value="<?= (int)($pr['minutes_played'] ?? 0) ?>" class="num" style="width:62px;" /></td>
                <td><input type="number" min="0" name="goals[<?= $pid ?>]" value="<?= (int)($pr['goals'] ?? 0) ?>" class="num" style="width:52px;" /></td>
                <td><input type="number" min="0" name="assists[<?= $pid ?>]" value="<?= (int)($pr['assists'] ?? 0) ?>" class="num" style="width:52px;" /></td>
                <td><input type="number" min="0" max="2" name="yellow[<?= $pid ?>]" value="<?= (int)($pr['yellow_cards'] ?? 0) ?>" class="num" style="width:48px;" /></td>
                <td><input type="number" min="0" max="1" name="red[<?= $pid ?>]" value="<?= (int)($pr['red_cards'] ?? 0) ?>" class="num" style="width:48px;" /></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <div style="margin-top:16px;text-align:right;">
          <button type="submit" class="btn btn-primary">Сохранить протокол матча</button>
        </div>
      </form>
    <?php else: ?>
      <h2 class="card-title">Протокол матча</h2>
      <p class="card-sub" style="margin-bottom:0;">Добавьте первый матч в календарь.</p>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>