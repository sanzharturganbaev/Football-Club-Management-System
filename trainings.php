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

    if ($action === 'create_training') {
        $stmt = $pdo->prepare('INSERT INTO trainings (coach_id, training_date, start_time, location, topic, coach_note) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([
            $coachId,
            $_POST['training_date'],
            $_POST['start_time'],
            trim($_POST['location']),
            trim($_POST['topic']),
            trim($_POST['coach_note']),
        ]);
        $newId = (int)$pdo->lastInsertId();
        header('Location: trainings.php?id=' . $newId);
        exit;
    } elseif ($action === 'save_attendance') {
        $trainingId = (int)$_POST['training_id'];
        $ownTraining = $pdo->prepare('SELECT id FROM trainings WHERE id = ? AND coach_id = ? LIMIT 1');
        $ownTraining->execute([$trainingId, $coachId]);
        if ($ownTraining->fetch()) {
            $pdo->prepare('UPDATE trainings SET coach_note = ? WHERE id = ? AND coach_id = ?')->execute([
                trim($_POST['coach_note'] ?? ''),
                $trainingId,
                $coachId,
            ]);

            $ownPlayersStmt = $pdo->prepare('SELECT id FROM players WHERE coach_id = ?');
            $ownPlayersStmt->execute([$coachId]);
            $validPlayerIds = array_flip(array_map('intval', $ownPlayersStmt->fetchAll(PDO::FETCH_COLUMN)));

            $statuses = $_POST['status'] ?? [];
            $comments = $_POST['comment'] ?? [];
            $upsert = $pdo->prepare('
                INSERT INTO training_attendance (training_id, player_id, status, comment)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status), comment = VALUES(comment)
            ');
            foreach ($statuses as $playerId => $status) {
                $pid = (int)$playerId;
                if (!isset($validPlayerIds[$pid])) {
                    continue;
                }
                if (!in_array($status, ['present', 'late', 'excused', 'absent'], true)) {
                    $status = 'present';
                }
                $upsert->execute([
                    $trainingId,
                    $pid,
                    $status,
                    trim($comments[$playerId] ?? ''),
                ]);
            }
            $message = 'Посещаемость сохранена, % посещаемости пересчитан.';
        }
    }
}

$stmt = $pdo->prepare('SELECT * FROM trainings WHERE coach_id = ? ORDER BY training_date DESC, id DESC');
$stmt->execute([$coachId]);
$trainings = $stmt->fetchAll();
$selectedId = isset($_GET['id']) ? (int)$_GET['id'] : (int)($trainings[0]['id'] ?? 0);
$selectedTraining = null;
foreach ($trainings as $t) {
    if ((int)$t['id'] === $selectedId) {
        $selectedTraining = $t;
        break;
    }
}
if (!$selectedTraining && $trainings) {
    $selectedTraining = $trainings[0];
    $selectedId = (int)$selectedTraining['id'];
}

$stmt = $pdo->prepare('
    SELECT p.*, mr.status AS med_status
    FROM players p
    LEFT JOIN medical_records mr ON mr.player_id = p.id
    WHERE p.coach_id = ?
    ORDER BY p.jersey_number ASC
');
$stmt->execute([$coachId]);
$players = $stmt->fetchAll();

$attMap = [];
if ($selectedId) {
    $stmt = $pdo->prepare('SELECT * FROM training_attendance WHERE training_id = ?');
    $stmt->execute([$selectedId]);
    foreach ($stmt->fetchAll() as $row) {
        $attMap[(int)$row['player_id']] = $row;
    }
}

$pageTitle = 'Тренировки и посещаемость';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<div class="card" style="margin-bottom:20px;">
  <h2 class="card-title">Создать тренировку</h2>
  <form method="post" style="margin-top:12px;">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
    <input type="hidden" name="action" value="create_training" />
    <div class="form-row">
      <div>
        <label>Дата</label>
        <input type="date" name="training_date" value="<?= date('Y-m-d') ?>" required />
      </div>
      <div>
        <label>Время</label>
        <input type="time" name="start_time" value="16:30" required />
      </div>
      <div>
        <label>Площадка</label>
        <input name="location" placeholder="Укажите площадку" required />
      </div>
      <div>
        <label>Тема занятия</label>
        <input name="topic" placeholder="Тема тренировки" required />
      </div>
    </div>
    <div style="margin-bottom:12px;">
      <label>Заметка тренера</label>
      <input name="coach_note" placeholder="План и акценты тренировки..." />
    </div>
    <button type="submit" class="btn btn-primary">Создать тренировку</button>
  </form>
</div>

<div class="grid-split">
  <div class="card">
    <h2 class="card-title">Список тренировок</h2>
    <p class="card-sub">Выберите занятие для отметки посещаемости</p>
    <?php if (!$trainings): ?>
      <p style="font-size:13px;color:#516359;">Тренировок пока нет.</p>
    <?php else: ?>
      <div style="display:flex;flex-direction:column;gap:8px;">
        <?php foreach ($trainings as $t): ?>
          <a href="trainings.php?id=<?= (int)$t['id'] ?>"
             class="btn"
             style="justify-content:space-between;<?= (int)$t['id'] === $selectedId ? 'border-color:#15803D;background:#ECFDF5;' : '' ?>">
            <span>
              <strong><?= e($t['topic']) ?></strong><br/>
              <span style="font-size:11px;color:#516359;"><?= e(formatRuDate($t['training_date'])) ?> · <?= e(substr($t['start_time'], 0, 5)) ?> · <?= e($t['location']) ?></span>
            </span>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <?php if ($selectedTraining): ?>
      <h2 class="card-title">Журнал посещаемости: <?= e($selectedTraining['topic']) ?></h2>
      <p class="card-sub"><?= e(formatRuDate($selectedTraining['training_date'])) ?> · <?= e($selectedTraining['location']) ?></p>

      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
        <input type="hidden" name="action" value="save_attendance" />
        <input type="hidden" name="training_id" value="<?= (int)$selectedTraining['id'] ?>" />

        <div style="margin-bottom:14px;">
          <label>Заметка тренера</label>
          <textarea name="coach_note" rows="2"><?= e($selectedTraining['coach_note']) ?></textarea>
        </div>

        <table>
          <thead>
            <tr>
              <th>№</th>
              <th>Игрок</th>
              <th>Отметка</th>
              <th>Комментарий</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$players): ?>
              <tr>
                <td colspan="4" style="text-align:center;color:#516359;padding:18px;">Добавьте игроков во вкладке «Состав команды».</td>
              </tr>
            <?php endif; ?>
            <?php foreach ($players as $p):
              $pid = (int)$p['id'];
              $cur = $attMap[$pid]['status'] ?? ($p['med_status'] === 'injured' ? 'excused' : 'present');
              $comm = $attMap[$pid]['comment'] ?? '';
            ?>
              <tr>
                <td class="num" style="text-align:left;">#<?= (int)$p['jersey_number'] ?></td>
                <td>
                  <strong><?= e($p['full_name']) ?></strong>
                  <?php if ($p['med_status'] === 'injured'): ?>
                    <span class="status-injured" style="font-size:11px;">· Травма</span>
                  <?php elseif ($p['med_status'] === 'limited'): ?>
                    <span class="status-limited" style="font-size:11px;">· Ограничения</span>
                  <?php endif; ?>
                </td>
                <td>
                  <select name="status[<?= $pid ?>]">
                    <option value="present" <?= $cur === 'present' ? 'selected' : '' ?>>Присутствовал</option>
                    <option value="late" <?= $cur === 'late' ? 'selected' : '' ?>>Опоздал</option>
                    <option value="excused" <?= $cur === 'excused' ? 'selected' : '' ?>>Уваж. причина</option>
                    <option value="absent" <?= $cur === 'absent' ? 'selected' : '' ?>>Пропуск</option>
                  </select>
                </td>
                <td>
                  <input name="comment[<?= $pid ?>]" value="<?= e($comm) ?>" placeholder="Примечание" />
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <div style="margin-top:16px;text-align:right;">
          <button type="submit" class="btn btn-primary">Сохранить журнал посещаемости</button>
        </div>
      </form>
    <?php else: ?>
      <h2 class="card-title">Журнал посещаемости</h2>
      <p class="card-sub" style="margin-bottom:0;">Создайте первую тренировку, чтобы отмечать посещаемость.</p>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>