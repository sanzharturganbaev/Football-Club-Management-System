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
    $playerId = (int)$_POST['player_id'];
    $own = $pdo->prepare('SELECT id FROM players WHERE id = ? AND coach_id = ? LIMIT 1');
    $own->execute([$playerId, $coachId]);
    if ($own->fetch()) {
        $status = $_POST['status'] ?? 'ready';
        if (!in_array($status, ['ready', 'limited', 'injured'], true)) {
            $status = 'ready';
        }
        $injuryType = $status === 'ready' ? '' : trim($_POST['injury_type'] ?? '');
        $returnDate = ($status === 'ready' || empty($_POST['expected_return_date'])) ? null : $_POST['expected_return_date'];
        $notes = trim($_POST['notes'] ?? '');

        $stmt = $pdo->prepare('
            INSERT INTO medical_records (player_id, status, injury_type, expected_return_date, notes, updated_at)
            VALUES (?, ?, ?, ?, ?, CURRENT_DATE)
            ON DUPLICATE KEY UPDATE
              status = VALUES(status),
              injury_type = VALUES(injury_type),
              expected_return_date = VALUES(expected_return_date),
              notes = VALUES(notes),
              updated_at = CURRENT_DATE
        ');
        $stmt->execute([$playerId, $status, $injuryType, $returnDate, $notes]);
        $message = 'Медицинский статус игрока обновлён.';
    }
}

$stmt = $pdo->prepare('
    SELECT p.id, p.jersey_number, p.full_name, p.position,
           mr.status, mr.injury_type, mr.expected_return_date, mr.notes
    FROM players p
    LEFT JOIN medical_records mr ON mr.player_id = p.id
    WHERE p.coach_id = ?
    ORDER BY FIELD(COALESCE(mr.status, "ready"), "injured", "limited", "ready"), p.jersey_number ASC
');
$stmt->execute([$coachId]);
$rows = $stmt->fetchAll();

$pageTitle = 'Медицинский и физический блок';
require __DIR__ . '/includes/header.php';
?>

<?php if ($message): ?>
  <div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>

<div class="card">
  <h2 class="card-title">Контроль здоровья и допусков</h2>
  <p class="card-sub">Статусы автоматически отображаются в составе и при выборе заявки на матч</p>

  <table>
    <thead>
      <tr>
        <th>Игрок</th>
        <th>Статус</th>
        <th>Повреждение</th>
        <th>Дата возврата</th>
        <th>Рекомендации</th>
        <th>Сохранить</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$rows): ?>
        <tr>
          <td colspan="6" style="text-align:center;color:#516359;padding:24px;">В составе команды пока нет игроков.</td>
        </tr>
      <?php endif; ?>
      <?php foreach ($rows as $r):
        $pid = (int)$r['id'];
        $st = $r['status'] ?? 'ready';
      ?>
        <tr>
          <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>" />
            <input type="hidden" name="player_id" value="<?= $pid ?>" />
            <td><strong>#<?= (int)$r['jersey_number'] ?> <?= e($r['full_name']) ?></strong></td>
            <td>
              <select name="status">
                <option value="ready" <?= $st === 'ready' ? 'selected' : '' ?>>Готов к игре</option>
                <option value="limited" <?= $st === 'limited' ? 'selected' : '' ?>>Ограничения</option>
                <option value="injured" <?= $st === 'injured' ? 'selected' : '' ?>>Травма</option>
              </select>
            </td>
            <td><input name="injury_type" value="<?= e($r['injury_type']) ?>" placeholder="Тип повреждения" /></td>
            <td><input type="date" name="expected_return_date" value="<?= e($r['expected_return_date']) ?>" /></td>
            <td><input name="notes" value="<?= e($r['notes']) ?>" placeholder="Примечание" /></td>
            <td><button type="submit" class="btn btn-primary">Обновить</button></td>
          </form>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>