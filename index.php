<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

$user = requireCoach();
$coachId = (int)$user['id'];
$pdo = getPDO();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM players WHERE coach_id = ?');
$stmt->execute([$coachId]);
$totalPlayers = (int)$stmt->fetchColumn();

$medCounts = ['ready' => 0, 'limited' => 0, 'injured' => 0];
$stmt = $pdo->prepare('SELECT m.status, COUNT(*) AS cnt FROM medical_records m JOIN players p ON p.id = m.player_id WHERE p.coach_id = ? GROUP BY m.status');
$stmt->execute([$coachId]);
foreach ($stmt->fetchAll() as $row) {
    $medCounts[$row['status']] = (int)$row['cnt'];
}
$readyPct = $totalPlayers > 0 ? round(($medCounts['ready'] / $totalPlayers) * 100) : 0;

$stmt = $pdo->prepare("
    SELECT COUNT(*) AS total,
           SUM(CASE WHEN ta.status IN ('present','late') THEN 1 ELSE 0 END) AS attended
    FROM training_attendance ta
    JOIN trainings t ON t.id = ta.training_id
    WHERE t.coach_id = ?
");
$stmt->execute([$coachId]);
$attRow = $stmt->fetch();
$avgAttendance = ($attRow && (int)$attRow['total'] > 0)
    ? round(((int)$attRow['attended'] / (int)$attRow['total']) * 100)
    : 0;

$stmt = $pdo->prepare("
    SELECT COUNT(*) AS played,
           SUM(CASE WHEN goals_for > goals_against THEN 1 ELSE 0 END) AS wins,
           SUM(CASE WHEN goals_for = goals_against THEN 1 ELSE 0 END) AS draws,
           SUM(CASE WHEN goals_for < goals_against THEN 1 ELSE 0 END) AS losses,
           COALESCE(SUM(goals_for),0) AS gf,
           COALESCE(SUM(goals_against),0) AS ga
    FROM matches WHERE coach_id = ? AND status = 'completed'
");
$stmt->execute([$coachId]);
$matchSummary = $stmt->fetch();

$stmt = $pdo->prepare("SELECT * FROM matches WHERE coach_id = ? AND status = 'scheduled' ORDER BY match_date ASC LIMIT 1");
$stmt->execute([$coachId]);
$nextMatch = $stmt->fetch();

$stmt = $pdo->prepare("
    SELECT p.full_name,
           COALESCE(SUM(mp.goals), 0) AS goals,
           COALESCE(SUM(mp.assists), 0) AS assists,
           COALESCE(SUM(mp.goals + mp.assists), 0) AS pts
    FROM players p
    JOIN match_protocols mp ON mp.player_id = p.id AND mp.called_up = 1
    JOIN matches m ON m.id = mp.match_id AND m.status = 'completed' AND m.coach_id = ?
    WHERE p.coach_id = ?
    GROUP BY p.id, p.full_name
    HAVING pts > 0
    ORDER BY pts DESC, goals DESC
    LIMIT 6
");
$stmt->execute([$coachId, $coachId]);
$topScorers = $stmt->fetchAll();

$maxPts = 1;
foreach ($topScorers as $sc) {
    if ((int)$sc['pts'] > $maxPts) $maxPts = (int)$sc['pts'];
}

$stmt = $pdo->prepare("
    SELECT p.jersey_number, p.full_name, m.status, m.injury_type, m.expected_return_date
    FROM medical_records m
    JOIN players p ON p.id = m.player_id
    WHERE p.coach_id = ? AND m.status <> 'ready'
    ORDER BY FIELD(m.status, 'injured', 'limited'), p.jersey_number
");
$stmt->execute([$coachId]);
$watchlist = $stmt->fetchAll();

$pageTitle = 'Главное';
require __DIR__ . '/includes/header.php';
?>

<div class="grid-4">
  <div class="card">
    <div class="kpi-label">Готовность состава</div>
    <div class="kpi-value"><?= $readyPct ?>%</div>
    <div class="kpi-note"><?= $medCounts['ready'] ?> из <?= $totalPlayers ?> игроков готовы</div>
  </div>
  <div class="card">
    <div class="kpi-label">Средняя посещаемость</div>
    <div class="kpi-value"><?= $avgAttendance ?>%</div>
    <div class="kpi-note">Авторасчёт по журналу</div>
  </div>
  <div class="card">
    <div class="kpi-label">Результаты команды</div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;text-align:center;margin-top:4px;">
      <div>
        <div style="font-size:12px;font-weight:700;color:#15803D;">В</div>
        <div class="kpi-value"><?= (int)$matchSummary['wins'] ?></div>
      </div>
      <div>
        <div style="font-size:12px;font-weight:700;color:#516359;">Н</div>
        <div class="kpi-value"><?= (int)$matchSummary['draws'] ?></div>
      </div>
      <div>
        <div style="font-size:12px;font-weight:700;color:#DC2626;">П</div>
        <div class="kpi-value"><?= (int)$matchSummary['losses'] ?></div>
      </div>
    </div>
    <div class="kpi-note" style="text-align:center;margin-top:6px;">Мячи: <?= (int)$matchSummary['gf'] ?> : <?= (int)$matchSummary['ga'] ?></div>
  </div>
  <div class="card">
    <div class="kpi-label">Ближайший матч</div>
    <?php if ($nextMatch): ?>
      <div class="kpi-value" style="font-size:17px;"><?= e($nextMatch['opponent']) ?></div>
      <div class="kpi-note"><?= e(formatRuDate($nextMatch['match_date'])) ?> · <?= e(substr($nextMatch['start_time'], 0, 5)) ?></div>
    <?php else: ?>
      <div class="kpi-note">Матчи не запланированы</div>
    <?php endif; ?>
  </div>
</div>

<div class="grid-split">
  <div class="card">
    <h2 class="card-title">Медицинский статус состава</h2>
    <p class="card-sub">Распределение игроков по допуску к нагрузкам</p>
    <table>
      <tbody>
        <tr>
          <td><span class="status-ready">Готовы к игре</span></td>
          <td class="num"><?= $medCounts['ready'] ?> чел.</td>
        </tr>
        <tr>
          <td><span class="status-limited">Ограничения</span></td>
          <td class="num"><?= $medCounts['limited'] ?> чел.</td>
        </tr>
        <tr>
          <td><span class="status-injured">Травма</span></td>
          <td class="num"><?= $medCounts['injured'] ?> чел.</td>
        </tr>
      </tbody>
    </table>
    <div style="margin-top:16px;">
      <a href="medical.php" class="btn">Открыть медблок</a>
    </div>
  </div>

  <div class="card">
    <h2 class="card-title">Лидеры команды по системе «Гол + Пас»</h2>
    <p class="card-sub">Автоматический пересчёт из протоколов сыгранных матчей</p>
    <?php if (!$topScorers): ?>
      <p style="font-size:13px;color:#516359;">Заполните протокол первого матча, чтобы увидеть лидеров.</p>
    <?php else: ?>
      <?php foreach ($topScorers as $sc):
        $gPct = round(((int)$sc['goals'] / $maxPts) * 100);
        $aPct = round(((int)$sc['assists'] / $maxPts) * 100);
      ?>
        <div class="bar-row">
          <div><?= e(shortPlayerName($sc['full_name'])) ?></div>
          <div class="bar-track">
            <?php if ((int)$sc['goals'] > 0): ?>
              <div class="bar-goals" style="width:<?= $gPct ?>%"><?= (int)$sc['goals'] ?></div>
            <?php endif; ?>
            <?php if ((int)$sc['assists'] > 0): ?>
              <div class="bar-assists" style="width:<?= $aPct ?>%"><?= (int)$sc['assists'] ?></div>
            <?php endif; ?>
          </div>
          <div class="num"><strong><?= (int)$sc['pts'] ?> очк.</strong></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div class="card">
  <h2 class="card-title">Игроки на контроле медблока</h2>
  <p class="card-sub">Подсветка травмированных и игроков с ограничениями</p>
  <?php if (!$watchlist): ?>
    <p style="font-size:13px;color:#516359;">Все игроки готовы к тренировкам и матчам.</p>
  <?php else: ?>
    <table>
      <thead>
        <tr>
          <th>№</th>
          <th>Игрок</th>
          <th>Статус</th>
          <th>Повреждение</th>
          <th class="num">Ориент. возврат</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($watchlist as $w): ?>
          <tr>
            <td class="num" style="text-align:left;">#<?= (int)$w['jersey_number'] ?></td>
            <td><strong><?= e($w['full_name']) ?></strong></td>
            <td>
              <?php if ($w['status'] === 'injured'): ?>
                <span class="status-injured">Травма</span>
              <?php else: ?>
                <span class="status-limited">Ограничения</span>
              <?php endif; ?>
            </td>
            <td><?= e($w['injury_type'] ?: '—') ?></td>
            <td class="num"><?= e(formatRuDate($w['expected_return_date'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>