<?php
declare(strict_types=1);

set_exception_handler(function (Throwable $e): void {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    $msg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    $file = htmlspecialchars(basename($e->getFile()) . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Application Error</title></head>';
    echo '<body style="font-family:system-ui,sans-serif;background:#FDFBF7;color:#14291F;padding:32px">';
    echo '<div style="max-width:640px;margin:40px auto;background:#fff;border:1px solid #FECACA;border-left:4px solid #EF4444;border-radius:12px;padding:24px">';
    echo '<h2 style="margin:0 0 8px;color:#991B1B">Application Error</h2>';
    echo '<p style="margin:0 0 12px">' . $msg . '</p>';
    echo '<small style="color:#5A7267">Location: ' . $file . '</small>';
    echo '</div></body></html>';
});

require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Layout.php';

$srcDir = __DIR__ . DIRECTORY_SEPARATOR . 'src';
$pagesDirs = [];
$pagesDir = $srcDir . DIRECTORY_SEPARATOR . 'Pages';

foreach (scandir($srcDir) ?: [] as $entry) {
    if ($entry !== '.' && $entry !== '..'
        && strcasecmp($entry, 'Pages') === 0
        && is_dir($srcDir . DIRECTORY_SEPARATOR . $entry)) {
        $candidate = $srcDir . DIRECTORY_SEPARATOR . $entry;
        $pagesDirs[] = $candidate;
        if ($candidate === $pagesDir) {
            array_unshift($pagesDirs, $candidate);
            $pagesDirs = array_values(array_unique($pagesDirs));
        }
    }
}
if ($pagesDirs === []) {
    throw new RuntimeException('Required application directory is missing: src/Pages');
}
$pagesDir = $pagesDirs[0];

$authCandidates = [];
foreach ($pagesDirs as $candidateDir) {
    foreach (scandir($candidateDir) ?: [] as $entry) {
        if (strcasecmp($entry, 'auth.php') === 0
            && is_file($candidateDir . DIRECTORY_SEPARATOR . $entry)) {
            $authCandidates[] = $candidateDir . DIRECTORY_SEPARATOR . $entry;
        }
    }
}
foreach ($authCandidates as $authPath) {
    require_once $authPath;
    if (function_exists('handleAuthRoutes')) {
        break;
    }
}
if (!function_exists('handleAuthRoutes')) {
    throw new RuntimeException(
        'Authentication routes could not be loaded. Expected a src/Pages/auth.php file defining handleAuthRoutes().'
    );
}

$pageFiles = [
    'dashboard.php',
    'entities.php',
    'inventory.php',
    'gana.php',
    'finance.php',
    'reports.php',
    'system.php',
];

foreach ($pageFiles as $pageFile) {
    $pagePath = $pagesDir . DIRECTORY_SEPARATOR . $pageFile;
    if (!is_file($pagePath)) {
        foreach (scandir($pagesDir) ?: [] as $entry) {
            if (strcasecmp($entry, $pageFile) === 0
                && is_file($pagesDir . DIRECTORY_SEPARATOR . $entry)) {
                $pagePath = $pagesDir . DIRECTORY_SEPARATOR . $entry;
                break;
            }
        }
    }
    if (!is_file($pagePath)) {
        throw new RuntimeException('Required application file is missing: src/Pages/' . $pageFile);
    }
    require_once $pagePath;
}

$ganaPage = $pagesDir . DIRECTORY_SEPARATOR . 'gana.php';
if (!is_file($ganaPage)) {
    foreach (scandir($pagesDir) ?: [] as $entry) {
        if (strcasecmp($entry, 'gana.php') === 0 && is_file($pagesDir . DIRECTORY_SEPARATOR . $entry)) {
            $ganaPage = $pagesDir . DIRECTORY_SEPARATOR . $entry;
            break;
        }
    }
}
if (!is_file($ganaPage)) {
    throw new RuntimeException('Required application file is missing: src/Pages/gana.php');
}
require_once $ganaPage;

$route = currentRoute();

if (handleAuthRoutes($route)) {
    exit;
}

if (!isLoggedIn()) {
    redirect('login');
}

if ($route === '/') {
    handleDashboardRoute();
    exit;
}

$handlers = [
    'handleEntityRoute' => 'src/Pages/entities.php',
    'handleInventoryRoute' => 'src/Pages/inventory.php',
    'handleGanaRoutes' => 'src/Pages/gana.php',
    'handleFinanceRoutes' => 'src/Pages/finance.php',
    'handleReportsRoute' => 'src/Pages/reports.php',
    'handleSystemRoutes' => 'src/Pages/system.php',
];

foreach ($handlers as $fn => $module) {
    if (!function_exists($fn)) {
        throw new RuntimeException('Application route handler could not be loaded: ' . $fn . ' (expected ' . $module . ').');
    }
    if ($fn($route)) {
        exit;
    }
}

http_response_code(404);
Layout::start('Not Found', '');
echo Layout::pageHeader('Page not found', 'The requested route does not exist.');
echo '<div class="empty-state"><a href="./" class="btn-primary">Back to Dashboard</a></div>';
Layout::end();
