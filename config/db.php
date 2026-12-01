<?php
declare(strict_types=1);

define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'fcms_bishkek');
define('DB_USER', 'root');
define('DB_PASS', 'Same_7777'); 

function getPDO(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatRuDate(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $parts = explode('-', substr($date, 0, 10));
    if (count($parts) !== 3) {
        return $date;
    }
    $months = [
        1 => 'янв', 2 => 'фев', 3 => 'мар', 4 => 'апр',
        5 => 'мая', 6 => 'июн', 7 => 'июл', 8 => 'авг',
        9 => 'сен', 10 => 'окт', 11 => 'ноя', 12 => 'дек',
    ];
    $m = (int)$parts[1];
    return (int)$parts[2] . ' ' . ($months[$m] ?? $parts[1]) . ' ' . $parts[0];
}

function shortPlayerName(string $fullName): string
{
    $parts = preg_split('/\s+/', trim($fullName));
    if (!$parts || count($parts) < 2) {
        return $fullName;
    }
    $firstInitial = mb_substr($parts[0], 0, 1, 'UTF-8');
    return $firstInitial . '. ' . implode(' ', array_slice($parts, 1));
}
