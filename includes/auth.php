<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function currentUser(): ?array
{
    return $_SESSION['fcms_user'] ?? null;
}

function isCoach(?array $user = null): bool
{
    $u = $user ?? currentUser();
    return $u !== null && $u['role'] === 'coach';
}

function isSuperAdmin(?array $user = null): bool
{
    $u = $user ?? currentUser();
    return $u !== null && $u['role'] === 'superadmin';
}

function homeByRole(?array $user = null): string
{
    $u = $user ?? currentUser();
    if (!$u) return 'login.php';
    if ($u['role'] === 'superadmin') return 'users.php';
    if ($u['role'] === 'coach') return 'index.php';
    return 'parent_cabinet.php';
}

function requireLogin(): array
{
    $user = currentUser();
    if (!$user) {
        header('Location: login.php');
        exit;
    }
    return $user;
}

function requireCoach(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'coach') {
        header('Location: ' . homeByRole($user));
        exit;
    }
    return $user;
}

function requireSuperAdmin(): array
{
    $user = requireLogin();
    if ($user['role'] !== 'superadmin') {
        header('Location: ' . homeByRole($user));
        exit;
    }
    return $user;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!$token || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Ошибка безопасности (CSRF). Обновите страницу.');
    }
}