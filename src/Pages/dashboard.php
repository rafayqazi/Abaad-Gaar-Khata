<?php
declare(strict_types=1);

function handleDashboardRoute(): void
{
    $range = periodRange();
    $data = Services::getDashboardData($range);

    Layout::start('Dashboard', '/');
    echo Layout::pageHeader('Dashboard', 'Overview of your trading operations');
    echo Layout::periodBar('/', $range);

    echo '<section class="dash-section" id="dashSec_quick">';
    echo '<button type="button" class="dash-sec-head" onclick="toggleDashSection(\'quick\')"><span>Quick Actions</span>' . Layout::icon('chevron-down', 17) . '</button>';
    echo '<div class="dash-sec-body"><div class="quick-grid">';
    $quicks = [
        ['New Purchase', 'gana-purchase', 'shopping-cart'],
        [storeLabel('Gana Mill', 'Cotton Mill'), 'gana-sale', 'shopping-bag'],
        ['Add Supplier', 'suppliers', 'users'],
    ];
    foreach ($quicks as [$label, $href, $icon]) {
        echo '<a class="quick-card" href="' . h($href) . '"><span>' . h($label) . '</span><div class="quick-icon">' . Layout::icon($icon, 18) . '</div></a>';
    }
    echo '</div></div></section>';

    $kpis = [
        ['Purchase', money($data['purchase_total']), 'Selected period', 'shopping-cart', '', 'reports?tab=purchases'],
        ['Sales', money($data['sales_total']), 'Selected period', 'shopping-bag', '', 'gana-sale'],
        ['Final Stock', formatMannKg($data['final_stock_kg']), number_format($data['final_stock_kg'], 0) . ' KG in inventory', 'package', '', 'flour-inventory'],
        ['Net Profit', money($data['net_profit']), 'Sales - Purchases - Expenses', 'trending-up', $data['net_profit'] < 0 ? 'red' : '', 'reports?tab=daily'],
        ['Cash In', money($data['cash_in']), 'Inflow in period', 'arrow-down-left', '', 'cash-flow'],
        ['Cash Out', money($data['cash_out']), 'Outflow in period', 'arrow-up-right', 'gold', 'cash-flow'],
        ['Expenses', money($data['expenses']), 'Operating expenses', 'receipt', 'red', 'expenses'],
        ['Receivable', money($data['receivable']), 'From customers', 'dollar-sign', '', 'receivable-payable'],
        ['Payable', money($data['payable']), 'To farmers/suppliers/transporters', 'wallet', 'gold', 'receivable-payable'],
    ];
    echo '<section class="dash-section" id="dashSec_kpis">';
    echo '<button type="button" class="dash-sec-head" onclick="toggleDashSection(\'kpis\')"><span>Key Financial &amp; Stock Metrics</span>' . Layout::icon('chevron-down', 17) . '</button>';
    echo '<div class="dash-sec-body"><div class="kpi-grid">';
    foreach ($kpis as [$label, $val, $sub, $icon, $colorClass, $href]) {
        echo '<a class="kpi-card clickable" href="' . h($href) . '"><div><span>' . h($label) . '</span><strong>' . h($val) . '</strong><small>' . h($sub) . '</small></div>';
        echo '<div class="kpi-icon ' . h($colorClass) . '">' . Layout::icon($icon, 20) . '</div></a>';
    }
    echo '</div></div></section>';

    // Build SVG Bar Chart (Daily Sales vs Purchases) & Line Chart (Purchase Trend)
    $days = $data['chart_days'];
    $maxVal = 100.0;
    foreach ($days as $d) {
        $maxVal = max($maxVal, $d['purchase'], $d['sale']);
    }

    echo '<section class="dash-section" id="dashSec_charts">';
    echo '<button type="button" class="dash-sec-head" onclick="toggleDashSection(\'charts\')"><span>Charts &amp; Analytics</span>' . Layout::icon('chevron-down', 17) . '</button>';
    echo '<div class="dash-sec-body"><div class="card-grid">';
    echo '<section class="panel"><h3>Daily Sales vs Purchases (Last 7 Days)</h3>';
    echo '<svg class="chart-svg" viewBox="0 0 560 200" preserveAspectRatio="none">';
    $barW = 18;
    $step = 76;
    foreach ($days as $i => $d) {
        $x = 24 + ($i * $step);
        $pH = (int)round(($d['purchase'] / $maxVal) * 140);
        $sH = (int)round(($d['sale'] / $maxVal) * 140);
        echo '<rect x="' . $x . '" y="' . (165 - $pH) . '" width="' . $barW . '" height="' . max(2, $pH) . '" rx="4" fill="#0A4D2E"/>';
        echo '<rect x="' . ($x + $barW + 4) . '" y="' . (165 - $sH) . '" width="' . $barW . '" height="' . max(2, $sH) . '" rx="4" fill="#059669"/>';
        echo '<text x="' . ($x + 18) . '" y="186" text-anchor="middle" font-size="11" fill="#5A7267">' . h($d['label']) . '</text>';
    }
    echo '</svg>';
    echo '<div style="display:flex;gap:16px;font-size:12px;color:var(--muted);margin-top:6px"><span><b style="color:#0A4D2E">■</b> Purchases</span><span><b style="color:#059669">■</b> Sales</span></div>';
    echo '</section>';

    echo '<section class="panel"><h3>Purchase Trend (Last 7 Days)</h3>';
    $pts = [];
    foreach ($days as $i => $d) {
        $x = 30 + ($i * 80);
        $y = 165 - (int)round(($d['purchase'] / $maxVal) * 135);
        $pts[] = $x . ',' . $y;
    }
    echo '<svg class="chart-svg" viewBox="0 0 560 200" preserveAspectRatio="none">';
    echo '<polyline fill="none" stroke="#059669" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" points="' . implode(' ', $pts) . '"/>';
    foreach ($days as $i => $d) {
        $x = 30 + ($i * 80);
        $y = 165 - (int)round(($d['purchase'] / $maxVal) * 135);
        echo '<circle cx="' . $x . '" cy="' . $y . '" r="4.5" fill="#E6C760" stroke="#0A4D2E" stroke-width="2"/>';
        echo '<text x="' . $x . '" y="186" text-anchor="middle" font-size="11" fill="#5A7267">' . h($d['label']) . '</text>';
    }
    echo '</svg>';
    echo '<div style="font-size:12px;color:var(--muted);margin-top:6px">Daily purchase volume trend</div>';
    echo '</section>';
    echo '</div></div></section>';
    echo '<script>["quick","kpis","charts"].forEach(function(k){if(localStorage.getItem("dash_"+k)==="1"){var el=document.getElementById("dashSec_"+k);if(el)el.classList.add("collapsed");}});</script>';

    Layout::end();
}
