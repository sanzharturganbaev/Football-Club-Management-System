<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/auth.php';

$user = currentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
$roleLabels = [
    'superadmin' => 'Роль: Суперадмин',
    'coach' => 'Роль: Тренер',
    'player' => 'Роль: Игрок',
];
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle ?? 'Управление командой') ?></title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div>
      <div class="sidebar-brand">
        <div class="brand-title">
          <?php if (isSuperAdmin($user)): ?>
            Панель суперадмина
          <?php elseif (isCoach($user)): ?>
            <?= e(!empty($user['team_name']) ? $user['team_name'] : 'Моя команда') ?>
          <?php else: ?>
            Кабинет игрока
          <?php endif; ?>
        </div>
      </div>

      <nav class="sidebar-nav" style="margin-top:14px;">
        <?php if (isSuperAdmin($user)): ?>
          <a href="users.php" class="<?= $currentPage === 'users.php' ? 'active' : '' ?>">Аккаунты и роли</a>
        <?php elseif (isCoach($user)): ?>
          <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Главное</a>
          <a href="players.php" class="<?= $currentPage === 'players.php' ? 'active' : '' ?>">Состав команды</a>
          <a href="trainings.php" class="<?= $currentPage === 'trainings.php' ? 'active' : '' ?>">Тренировки и посещаемость</a>
          <a href="matches.php" class="<?= $currentPage === 'matches.php' ? 'active' : '' ?>">Матчи и протоколы</a>
          <a href="medical.php" class="<?= $currentPage === 'medical.php' ? 'active' : '' ?>">Медицинский блок</a>
          <a href="parent_cabinet.php" class="<?= $currentPage === 'parent_cabinet.php' ? 'active' : '' ?>">Кабинет игрока (просмотр)</a>
        <?php else: ?>
          <a href="parent_cabinet.php" class="<?= $currentPage === 'parent_cabinet.php' ? 'active' : '' ?>">Личный кабинет</a>
        <?php endif; ?>
      </nav>
    </div>

    <div class="sidebar-footer">
      <div class="user-meta">
        <div><?= e($user['full_name'] ?? '') ?></div>
        <div class="muted"><?= e($roleLabels[$user['role'] ?? ''] ?? '') ?></div>
      </div>
      <a href="logout.php" class="logout-link">Выйти из системы</a>
    </div>
  </aside>

  <div class="main-wrap">
    <header class="topbar">
      <h1><?= e($pageTitle ?? 'Главное') ?></h1>
    </header>
    <main class="content">