<?php
declare(strict_types=1);

function handleReportsRoute(string $route): bool
{
    if ($route !== '/reports') {
        return false;
    }

    $range = periodRange();
    $tab = $_GET['tab'] ?? 'daily';
    $settings = appSettings();
    $dash = Services::getDashboardData($range);
    $cash = Services::getCashFlowSummary($range);
    $inv = Services::getInventorySummary('flour', $range);
    $custStats = Services::getAllCustomerStats();
    $supStats = Services::getAllSupplierStats();
    $suppliers = Services::indexBy(CsvStore::read('suppliers'));
    $customers = Services::indexBy(CsvStore::read('customers'));

    $purchases = array_values(array_filter(CsvStore::read('purchase_invoices'), fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range)));
    $sales = array_values(array_filter(CsvStore::read('sales_invoices'), fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range)));
    $expenses = array_values(array_filter(CsvStore::read('expenses'), fn($r) => inDateRange((string)($r['date'] ?? ''), $range)));
    $ganaPurchases = array_values(array_filter(CsvStore::read('gana_purchases'), fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range)));
    $millEntries = array_values(array_filter(CsvStore::read('gana_mill_entries'), fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range)));

    $tabs = [
        'daily' => 'Daily Summary',
        'purchases' => 'Purchases',
        'sales' => 'Sales',
        'inventory' => 'Final Inventory',
        'recpay' => 'Receivable/Payable',
        'cashflow' => 'Cash Flow',
        'expenses' => 'Expenses',
        'customers' => 'Customers',
    ];

    $waText = ($settings['company_name'] ?: APP_TITLE) . " - Report (" . ($tabs[$tab] ?? 'Summary') . ")\n"
        . "Sales: " . money($dash['sales_total']) . "\n"
        . "Purchases: " . money($dash['purchase_total']) . "\n"
        . "Expenses: " . money($dash['expenses']) . "\n"
        . "Net Profit: " . money($dash['net_profit']) . "\n"
        . "Cash In: " . money($cash['total_cash_in']) . "\n"
        . "Generated: " . date('d M Y h:i A');
    $waUrl = 'https://wa.me/?text=' . rawurlencode($waText);

    Layout::start('Reports', '/reports');
    echo Layout::pageHeader(
        'Reports',
        'VIP business reports with detailed previews',
        '<button type="button" class="btn-muted" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print / PDF</button>'
        . '<a href="' . h($waUrl) . '" target="_blank" rel="noopener" class="btn-primary">Share on WhatsApp</a>'
    );
    echo Layout::periodBar('/reports', $range);

    echo '<div class="toolbar no-print">';
    foreach ($tabs as $k => $lbl) {
        $cls = $tab === $k ? 'pill active' : 'pill';
        echo '<a class="' . $cls . '" href="reports?tab=' . h($k) . '&period=' . h($range['period']) . '">' . h($lbl) . '</a>';
    }
    echo '</div>';

    $periodLabel = match ($range['period']) {
        'today' => 'Today (' . date('d M Y') . ')',
        'yesterday' => 'Yesterday (' . date('d M Y', strtotime('-1 day')) . ')',
        'week' => 'This Week',
        'month' => 'This Month (' . date('M Y') . ')',
        'custom' => ($range['from'] ?: 'Start') . ' to ' . ($range['to'] ?: 'End'),
        default => 'All Time',
    };

    echo '<section class="panel report-sheet" id="reportPreview">';
    echo '<div class="report-banner">';
    echo '<div class="report-brand">';
    echo '<div class="report-logo">' . Layout::icon(storeLabel('leaf', 'cotton'), 24) . '</div>';
    echo '<div><h2>' . h($settings['company_name']) . '</h2><p>' . h($settings['address']) . ($settings['phone'] ? ' &nbsp;•&nbsp; ' . h($settings['phone']) : '') . '</p></div>';
    echo '</div>';
    echo '<div class="report-meta">';
    echo '<span class="report-tag">' . h($tabs[$tab] ?? 'Report') . '</span>';
    echo '<small>Period: <strong>' . h($periodLabel) . '</strong></small>';
    echo '<small>Generated: ' . h(date('d M Y, h:i A')) . '</small>';
    echo '</div></div>';

    if ($tab === 'daily') {
        echo '<div class="report-kpi-grid">';
        echo '<div class="report-kpi"><div class="rk-head"><span>Revenue / Sales</span>' . Layout::icon('trending-up', 16) . '</div><strong>' . h(money($dash['sales_total'])) . '</strong></div>';
        echo '<div class="report-kpi"><div class="rk-head"><span>Purchases</span>' . Layout::icon('shopping-cart', 16) . '</div><strong>' . h(money($dash['purchase_total'])) . '</strong></div>';
        echo '<div class="report-kpi"><div class="rk-head"><span>Expenses</span>' . Layout::icon('receipt', 16) . '</div><strong>' . h(money($dash['expenses'])) . '</strong></div>';
        echo '<div class="report-kpi accent-green"><div class="rk-head"><span>Net Profit</span>' . Layout::icon('dollar-sign', 16) . '</div><strong>' . h(money($dash['net_profit'])) . '</strong></div>';
        echo '<div class="report-kpi accent-green"><div class="rk-head"><span>Cash In</span>' . Layout::icon('arrow-down-left', 16) . '</div><strong>' . h(money($cash['total_cash_in'])) . '</strong></div>';
        echo '<div class="report-kpi accent-red"><div class="rk-head"><span>Cash Out</span>' . Layout::icon('arrow-up-right', 16) . '</div><strong>' . h(money($cash['total_cash_out'])) . '</strong></div>';
        echo '<div class="report-kpi"><div class="rk-head"><span>Receivable</span>' . Layout::icon('users', 16) . '</div><strong>' . h(money($dash['receivable'])) . '</strong></div>';
        echo '<div class="report-kpi accent-gold"><div class="rk-head"><span>Payable</span>' . Layout::icon('wallet', 16) . '</div><strong>' . h(money($dash['payable'])) . '</strong></div>';
        echo '</div>';
    } elseif ($tab === 'purchases') {
        echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Farmer</th><th>Date</th><th>Net KG</th><th>Payable</th><th>Paid</th></tr></thead><tbody>';
        foreach ($purchases as $p) {
            echo '<tr><td>' . h($p['invoice_number']) . '</td><td>' . h($suppliers[(string)$p['supplier_id']]['name'] ?? '—') . '</td><td>' . h($p['purchase_date']) . '</td><td>' . number_format((float)$p['net_kg'], 0) . ' kg</td><td>' . h(money($p['net_payable'])) . '</td><td>' . h(money($p['paid_amount'])) . '</td></tr>';
        }
        foreach ($ganaPurchases as $p) {
            echo '<tr><td><strong>' . h($p['invoice_number']) . '</strong></td><td>Gana Suppliers</td><td>' . h($p['purchase_date']) . '</td><td>' . number_format((float)$p['total_net_kg'], 0) . ' kg</td><td>' . h(money($p['total_amount'])) . '</td><td>' . h(money($p['paid_amount'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'sales') {
        echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Quantity KG</th><th>Total</th><th>Paid</th></tr></thead><tbody>';
        foreach ($sales as $s) {
            echo '<tr><td>' . h($s['invoice_number']) . '</td><td>' . h($customers[(string)$s['customer_id']]['name'] ?? '—') . '</td><td>' . h($s['sale_date']) . '</td><td>' . number_format((float)$s['quantity_kg'], 0) . ' kg</td><td>' . h(money($s['net_amount'])) . '</td><td>' . h(money($s['paid_amount'])) . '</td></tr>';
        }
        foreach ($millEntries as $entry) {
            echo '<tr><td><strong>Mill Sale</strong></td><td>Mill</td><td>' . h($entry['sale_date']) . '</td><td>' . number_format((float)$entry['net_kg'], 0) . ' kg</td><td>' . h(money($entry['mill_amount'])) . '</td><td>' . h(money($entry['received_amount'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'inventory') {
        echo '<div class="table-wrap"><table><thead><tr><th>Product</th><th>Stock (Mann/KG)</th><th>Weight (KG)</th><th>Stock Value</th></tr></thead><tbody>';
        foreach ($inv['products'] as $p) {
            $stk = (float)$p['current_stock_kg'];
            echo '<tr><td><strong>' . h($p['name']) . '</strong></td><td>' . h(formatMannKg($stk)) . '</td><td>' . number_format($stk, 0) . ' kg</td><td>' . h(money(($stk / KG_PER_MANN) * (float)$p['purchase_rate'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'recpay') {
        echo '<h4>Receivables (Customers)</h4><div class="table-wrap" style="margin-bottom:16px"><table><thead><tr><th>Customer</th><th>Total Sales</th><th>Paid</th><th>Balance</th></tr></thead><tbody>';
        foreach ($custStats as $s) echo '<tr><td>' . h($s['customer']['name']) . '</td><td>' . h(money($s['sales_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td></tr>';
        echo '</tbody></table></div>';
        echo '<h4>Payables (Farmers/Suppliers)</h4><div class="table-wrap"><table><thead><tr><th>Farmer</th><th>Total Purchased</th><th>Paid</th><th>Balance</th></tr></thead><tbody>';
        foreach ($supStats as $s) echo '<tr><td>' . h($s['supplier']['name']) . '</td><td>' . h(money($s['purchase_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td></tr>';
        echo '</tbody></table></div>';
    } elseif ($tab === 'cashflow') {
        echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Account</th><th>Party</th><th>Amount</th><th>Notes</th></tr></thead><tbody>';
        foreach ($cash['transactions'] as $tx) {
            echo '<tr><td>' . h($tx['date']) . '</td><td>' . h(strtoupper($tx['type'])) . '</td><td>' . h($tx['account_type']) . '</td><td>' . h($tx['party_name']) . '</td><td>' . h(money($tx['amount'])) . '</td><td>' . h($tx['description']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'expenses') {
        echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Category</th><th>Method</th><th>Description</th><th>Amount</th></tr></thead><tbody>';
        foreach ($expenses as $e) {
            echo '<tr><td>' . h($e['date']) . '</td><td>' . h($e['category']) . '</td><td>' . h($e['payment_method']) . '</td><td>' . h($e['description']) . '</td><td>' . h(money($e['amount'])) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } elseif ($tab === 'customers') {
        echo '<div class="table-wrap"><table><thead><tr><th>Customer</th><th>Phone</th><th>Address</th><th>Total Purchases</th><th>Balance</th></tr></thead><tbody>';
        foreach ($custStats as $s) {
            echo '<tr><td><strong>' . h($s['customer']['name']) . '</strong></td><td>' . h($s['customer']['phone']) . '</td><td>' . h($s['customer']['address']) . '</td><td>' . h(money($s['sales_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    echo '</section>';
    echo Layout::printFooter();
    Layout::end();
    return true;
}
