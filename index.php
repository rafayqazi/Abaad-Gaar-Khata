<?php
declare(strict_types=1);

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
