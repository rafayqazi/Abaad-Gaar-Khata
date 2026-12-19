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
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'dashboard.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'entities.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'purchases.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'pos_sales.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'inventory.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'gana.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'finance.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'reports.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Pages' . DIRECTORY_SEPARATOR . 'system.php';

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
    'handleEntityRoute',
    'handlePurchasesRoute',
    'handlePosSalesRoute',
    'handleInventoryRoute',
    'handleGanaRoutes',
    'handleFinanceRoutes',
    'handleReportsRoute',
    'handleSystemRoutes',
];

foreach ($handlers as $fn) {
    if ($fn($route)) {
        exit;
    }
}

http_response_code(404);
Layout::start('Not Found', '');
echo Layout::pageHeader('Page not found', 'The requested route does not exist.');
echo '<div class="empty-state"><a href="./" class="btn-primary">Back to Dashboard</a></div>';
Layout::end();
