<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    @session_start();
}

const APP_TITLE = 'Abadgaar Khata';
define('BASE_DIR', dirname(__DIR__));
define('STORAGE_DIR', BASE_DIR . DIRECTORY_SEPARATOR . 'storage');
define('KG_PER_MANN', 40.0);

function currentStore(): string
{
    return (($_SESSION['store'] ?? 'gana') === 'cotton') ? 'cotton' : 'gana';
}

function isCottonStore(): bool
{
    return currentStore() === 'cotton';
}

function storeLabel(string $ganaText, string $cottonText): string
{
    return isCottonStore() ? $cottonText : $ganaText;
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'CsvStore.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'Services.php';

CsvStore::seedDefaults();

function h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function appSettings(): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = CsvStore::getSettings();
    }
    return $cache;
}

function money(float|int|string $value): string
{
    $sym = appSettings()['currency_symbol'] ?: 'Rs.';
    $num = (float)$value;
    $sign = $num < 0 ? '-' : '';
    return $sym . ' ' . $sign . number_format(abs($num), 0);
}

function toKg(float $mann, float $extraKg = 0.0): float
{
    return round(($mann * KG_PER_MANN) + $extraKg, 2);
}

function formatMann(float $kg): string
{
    return number_format($kg / KG_PER_MANN, 2) . ' Mann';
}

function formatMannKg(float $kg): string
{
    $sign = $kg < 0 ? '-' : '';
    $abs = abs($kg);
    $mann = floor($abs / KG_PER_MANN);
    $rem = round($abs - ($mann * KG_PER_MANN), 2);
    return $sign . number_format($mann, 0) . ' Mann ' . number_format($rem, $rem == floor($rem) ? 0 : 2) . ' KG';
}

function appBase(): string
{
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $scriptDir = rtrim($scriptDir, '/');
    return $scriptDir === '' ? '/' : $scriptDir . '/';
}

function currentRoute(): string
{
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if ($scriptDir !== '' && $scriptDir !== '/' && str_starts_with($uri, $scriptDir)) {
        $uri = substr($uri, strlen($scriptDir));
    }
    $route = '/' . trim($uri, '/');
    return $route === '//' ? '/' : $route;
}

function redirect(string $path): void
{
    $base = appBase();
    $target = $path === '/' ? $base : $base . ltrim($path, '/');
    header('Location: ' . $target);
    exit;
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) && !empty($_SESSION['user']);
}

function currentUser(): array
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        return ['name' => 'Admin', 'role' => 'Administrator', 'email' => 'admin@shahwaiz.local'];
    }
    return $user;
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function verifyCsrf(): void
{
    if (($_POST['csrf'] ?? '') !== csrfToken()) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}

function setFlash(string $msg, string $type = 'success'): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function popFlash(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

function periodRange(?string $period = null, ?string $from = null, ?string $to = null): array
{
    $period = $period ?? ($_GET['period'] ?? 'all');
    $from = $from ?? ($_GET['from'] ?? '');
    $to = $to ?? ($_GET['to'] ?? '');
    $today = date('Y-m-d');

    if ($from !== '' || $to !== '') {
        return [
            'period' => 'custom',
            'from' => $from !== '' ? $from : '1970-01-01',
            'to' => $to !== '' ? $to : '2099-12-31',
        ];
    }

    return match ($period) {
        'today' => ['period' => 'today', 'from' => $today, 'to' => $today],
        'yesterday' => ['period' => 'yesterday', 'from' => date('Y-m-d', strtotime('-1 day')), 'to' => date('Y-m-d', strtotime('-1 day'))],
        'week' => ['period' => 'week', 'from' => date('Y-m-d', strtotime('monday this week')), 'to' => $today],
        'month' => ['period' => 'month', 'from' => date('Y-m-01'), 'to' => $today],
        default => ['period' => 'all', 'from' => '', 'to' => ''],
    };
}

function inDateRange(string $dateStr, array $range): bool
{
    if ($range['from'] === '' && $range['to'] === '') {
        return true;
    }
    $d = substr(trim($dateStr), 0, 10);
    if ($d === '') {
        return false;
    }
    if ($range['from'] !== '' && $d < $range['from']) {
        return false;
    }
    if ($range['to'] !== '' && $d > $range['to']) {
        return false;
    }
    return true;
}

function csvSafeCell(string $val): string
{
    if ($val !== '' && in_array($val[0], ['=', '+', '-', '@'], true)) {
        return "'" . $val;
    }
    return $val;
}
