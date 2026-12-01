<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireLogin();
if (isSuperAdmin($user)) {
    header('Location: users.php');
    exit;
}
$pdo = getPDO();

if (isCoach($user)) {
    $coachId = (int)$user['id'];
    $allStmt = $pdo->prepare('SELECT id, jersey_number, full_name, position FROM players WHERE coach_id = ? ORDER BY jersey_number ASC');
    $allStmt->execute([$coachId]);
    $allPlayers = $allStmt->fetchAll();

    $playerId = isset($_GET['player_id']) ? (int)$_GET['player_id'] : (int)($allPlayers[0]['id'] ?? 0);
    $stmt = $pdo->prepare('
        SELECT p.*, mr.status AS med_status, mr.injury_type, mr.expected_return_date, mr.notes AS med_notes
        FROM players p
        LEFT JOIN medical_records mr ON mr.player_id = p.id
        WHERE p.id = ? AND p.coach_id = ?
    ');
    $stmt->execute([$playerId, $coachId]);
    $player = $stmt->fetch();
} else {
    $allPlayers = [];
    $playerId = (int)($user['player_id'] ?? 0);
    $stmt = $pdo->prepare('
        SELECT p.*, mr.status AS med_status, mr.injury_type, mr.expected_return_date, mr.notes AS med_notes
        FROM players p
        LEFT JOIN medical_records mr ON mr.player_id = p.id
        WHERE p.id = ?
    ');
    $stmt->execute([$playerId]);
    $player = $stmt->fetch();
    $coachId = $player ? (int)$player['coach_id'] : 0;
}

$attStmt = $pdo->prepare('
    SELECT t.training_date, t.start_time, t.location, t.topic, ta.status, ta.comment
    FROM trainings t
    LEFT JOIN training_attendance ta ON ta.training_id = t.id AND ta.player_id = ?
    WHERE t.coach_id = ?
    ORDER BY t.training_date DESC
');
$attStmt->execute([$playerId, $coachId]);
$trainings = $attStmt->fetchAll();

$totalMarked = 0;
$attended = 0;
foreach ($trainings as $tr) {
    if ($tr['status']) {
        $totalMarked++;
        if (in_array($tr['status'], ['present', 'late'], true)) $attended++;
    }
}
$attPct = $totalMarked > 0 ? round(($attended / $totalMarked) * 100) : 0;

$statStmt = $pdo->prepare("
    SELECT COUNT(*) AS matches_played,
           COALESCE(SUM(mp.minutes_played),0) AS minutes_played,
           COALESCE(SUM(mp.goals),0) AS goals,
           COALESCE(SUM(mp.assists),0) AS assists,
           COALESCE(SUM(mp.yellow_cards),0) AS yellow_cards,
           COALESCE(SUM(mp.red_cards),0) AS red_cards
    FROM match_protocols mp
    JOIN matches m ON m.id = mp.match_id AND m.status = 'completed' AND m.coach_id = ?
    WHERE mp.player_id = ? AND mp.called_up = 1 AND mp.minutes_played > 0
");
$statStmt->execute([$coachId, $playerId]);
$stats = $statStmt->fetch();

$matchStmt = $pdo->prepare('
    SELECT m.*, mp.called_up, mp.minutes_played, mp.goals, mp.assists
    FROM matches m
    LEFT JOIN match_protocols mp ON mp.match_id = m.id AND mp.player_id = ?
    WHERE m.coach_id = ?
    ORDER BY m.match_date DESC
');
$matchStmt->execute([$playerId, $coachId]);
$matches = $matchStmt->fetchAll();

$pageTitle = 'Личный кабинет игрока';
require __DIR__ . '/includes/header.php';
?>

<?php if (isCoach($user)): ?>
  <div class="card" style="margin-bottom:20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
    <div><strong>Режим предпросмотра для тренера</strong> — только чтение</div>
    <form method="get" style="display:flex;gap:8px;align-items:center;">
      <select name="player_id" onchange="this.form.submit()" style="width:280px;">
        <?php foreach ($allPlayers as $ap): ?>
          <option value="<?= (int)$ap['id'] ?>" <?= (int)$ap['id'] === $playerId ? 'selected' : '' ?>>
            #<?= (int)$ap['jersey_number'] ?> <?= e($ap['full_name']) ?> (<?= e($ap['position']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>
<?php endif; ?>

<?php if ($player): ?>
<div class="grid-4">
  <div class="card">
    <div class="kpi-label">Футболист</div>
    <div class="kpi-value" style="font-size:18px;">#<?= (int)$player['jersey_number'] ?> <?= e($player['full_name']) ?></div>
    <div class="kpi-note">Амплуа: <?= e($player['position']) ?> · <?= (int)$player['birth_year'] ?> г.р.</div>
  </div>
  <div class="card">
    <div class="kpi-label">Посещаемость тренировок</div>
    <div class="kpi-value"><?= $attPct ?>%</div>
    <div class="kpi-note"><?= $attended ?> из <?= $totalMarked ?> отмеченных занятий</div>
  </div>
  <div class="card">
    <div class="kpi-label">Гол + Пас в сезоне</div>
    <div class="kpi-value"><?= (int)$stats['goals'] ?> + <?= (int)$stats['assists'] ?></div>
    <div class="kpi-note">Матчей: <?= (int)$stats['matches_played'] ?> · <?= (int)$stats['minutes_played'] ?>′</div>
  </div>
  <div class="card">
    <div class="kpi-label">Медицинский статус</div>
    <?php if ($player['med_status'] === 'injured'): ?>
      <div class="kpi-value status-injured" style="font-size:18px;">Травма</div>
      <div class="kpi-note"><?= e($player['injury_type']) ?> · до <?= e(formatRuDate($player['expected_return_date'])) ?></div>
    <?php elseif ($player['med_status'] === 'limited'): ?>
      <div class="kpi-value status-limited" style="font-size:18px;">Ограничения</div>
      <div class="kpi-note"><?= e($player['injury_type']) ?> · до <?= e(formatRuDate($player['expected_return_date'])) ?></div>
    <?php else: ?>
      <div class="kpi-value status-ready" style="font-size:18px;">Готов к игре</div>
      <div class="kpi-note">Допущен без ограничений</div>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <h2 class="card-title">Матчи и вызовы</h2>
    <p class="card-sub">Заявка на предстоящие игры и личная статистика</p>
    <table>
      <thead>
        <tr>
          <th>Дата</th>
          <th>Соперник</th>
          <th>Статус / Счёт</th>
          <th class="num">Показатели</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($matches as $m): ?>
          <tr>
            <td class="num" style="text-align:left;"><?= e(formatRuDate($m['match_date'])) ?></td>
            <td><strong><?= e($m['opponent']) ?></strong></td>
            <td>
              <?php if ($m['status'] === 'scheduled'): ?>
                <span class="<?= $m['called_up'] ? 'status-ready' : '' ?>">
                  <?= $m['called_up'] ? 'Вызван в заявку' : 'Заявка формируется' ?>
                </span>
              <?php else: ?>
                <span class="num"><?= (int)$m['goals_for'] ?> : <?= (int)$m['goals_against'] ?></span>
              <?php endif; ?>
            </td>
            <td class="num">
              <?= $m['status'] === 'completed' && $m['called_up']
                ? ((int)$m['minutes_played'] . '′ · ' . (int)$m['goals'] . 'г · ' . (int)$m['assists'] . 'п')
                : '—' ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2 class="card-title">Тренировки и личная посещаемость</h2>
    <p class="card-sub">Расписание и отметки тренера</p>
    <table>
      <thead>
        <tr>
          <th>Дата</th>
          <th>Тема</th>
          <th class="num">Отметка</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $attLabels = [
            'present' => '<span class="status-ready">Присутствовал</span>',
            'late' => '<span class="status-limited">Опоздал</span>',
            'excused' => '<span>Уваж. причина</span>',
            'absent' => '<span class="status-injured">Пропуск</span>',
        ];
        foreach ($trainings as $tr): ?>
          <tr>
            <td class="num" style="text-align:left;"><?= e(formatRuDate($tr['training_date'])) ?></td>
            <td>
              <strong><?= e($tr['topic']) ?></strong>
              <?php if ($tr['comment']): ?>
                <div style="font-size:11px;color:#516359;"><?= e($tr['comment']) ?></div>
              <?php endif; ?>
            </td>
            <td class="num"><?= $tr['status'] ? ($attLabels[$tr['status']] ?? e($tr['status'])) : 'Предстоит' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php else: ?>
  <div class="card">
    <h2 class="card-title">Карточка игрока не найдена</h2>
    <p class="card-sub" style="margin-bottom:0;">
      <?= $user['role'] === 'player'
        ? 'Профиль игрока не найден. Обратитесь к своему тренеру.'
        : 'В составе команды пока нет игроков. Добавьте первого игрока во вкладке «Состав команды».' ?>
    </p>
  </div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>