<?php
declare(strict_types=1);

function handleReportsRoute(string $route): bool
{
    if ($route !== '/reports') {
        return false;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'receive_mill_report') {
            $millId = trim((string)($_POST['mill_id'] ?? ''));
            $amount = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Mill payment received'));
            try {
                Services::recordMillReceipt($millId, $amount, $date, $note, currentUser()['name'] ?? 'Admin');
                setFlash('Mill receipt recorded.');
            } catch (InvalidArgumentException $error) {
                setFlash($error->getMessage(), 'error');
            }
            $periodRedirect = 'reports?tab=recpay&period=' . rawurlencode((string)($_POST['period'] ?? 'all'));
            if (($_POST['period'] ?? '') === 'custom') {
                $periodRedirect .= '&from=' . rawurlencode((string)($_POST['from'] ?? '')) . '&to=' . rawurlencode((string)($_POST['to'] ?? ''));
            }
            redirect($periodRedirect);
        }
        if ($action === 'pay_supplier') {
            $supplierId = trim((string)($_POST['supplier_id'] ?? ''));
            $amount = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Supplier payment'));
            $supplier = CsvStore::find('suppliers', $supplierId);
            $supplierStats = Services::getAllSupplierStats();
            $balance = max(0.0, (float)($supplierStats[$supplierId]['balance'] ?? 0));

            if ($supplierId === '' || $supplier === null) {
                setFlash('Supplier not found.', 'error');
            } elseif ($amount <= 0) {
                setFlash('Enter a valid payment amount.', 'error');
            } elseif ($amount > $balance + 0.009) {
                setFlash('Payment cannot exceed supplier payable balance of Rs. ' . number_format($balance, 2) . '.', 'error');
            } else {
                $payment = CsvStore::insert('payments', [
                    'party_type' => 'supplier',
                    'party_id' => $supplierId,
                    'direction' => 'out',
                    'amount' => (string)$amount,
                    'payment_date' => $date,
                    'reference_type' => 'settlement',
                    'reference_id' => '',
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'note' => $note,
                ]);
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => 'out',
                    'amount' => (string)$amount,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Supplier Payment',
                    'party_name' => $supplier['name'] ?? '',
                    'reference_type' => 'settlement',
                    'reference_id' => (string)$payment['id'],
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                setFlash('Supplier payment recorded.');
            }
            $periodRedirect = 'reports?tab=recpay&period=' . rawurlencode((string)($_POST['period'] ?? 'all'));
            if (($_POST['period'] ?? '') === 'custom') {
                $periodRedirect .= '&from=' . rawurlencode((string)($_POST['from'] ?? '')) . '&to=' . rawurlencode((string)($_POST['to'] ?? ''));
            }
            redirect($periodRedirect);
        }
        if ($action === 'pay_transport_vehicle') {
            $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
            $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
            $amount = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Transport rent payment'));

            $vehicleStats = Services::getAllVehicleStats();
            $vehicle = CsvStore::find('vehicles', $vehicleId);
            $vehicleBalance = max(0.0, (float)($vehicleStats[$vehicleId]['balance'] ?? 0));
            if ($vehicleId === '' || $vehicle === null) {
                setFlash('Vehicle not found.', 'error');
            } elseif ($amount <= 0) {
                setFlash('Enter a valid payment amount.', 'error');
            } elseif ($amount > $vehicleBalance + 0.009) {
                setFlash('Payment cannot exceed vehicle balance of Rs. ' . number_format($vehicleBalance, 2) . '.', 'error');
            } else {
                $transporter = CsvStore::find('transporters', $transporterId);
                $partyName = (($transporter['name'] ?? 'Transporter') . ' - ' . (($vehicle['registration_number'] ?? '') ?: ($vehicle['name'] ?? 'Vehicle')));
                CsvStore::insert('payments', [
                    'party_type' => 'vehicle',
                    'party_id' => $vehicleId,
                    'direction' => 'out',
                    'amount' => (string)$amount,
                    'payment_date' => $date,
                    'reference_type' => 'settlement',
                    'reference_id' => '',
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'note' => $note,
                ]);
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => 'out',
                    'amount' => (string)$amount,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Transporter Payment',
                    'party_name' => $partyName,
                    'reference_type' => 'transporter_payment',
                    'reference_id' => $transporterId,
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                Services::syncGanaTransportPaymentLinks();
                setFlash('Vehicle payment recorded.');
            }
            $periodRedirect = 'reports?tab=recpay&period=' . rawurlencode((string)($_POST['period'] ?? 'all'));
            if (($_POST['period'] ?? '') === 'custom') {
                $periodRedirect .= '&from=' . rawurlencode((string)($_POST['from'] ?? '')) . '&to=' . rawurlencode((string)($_POST['to'] ?? ''));
            }
            redirect($periodRedirect);
        }
    }

    $range = periodRange();
    $tab = $_GET['tab'] ?? 'daily';
    $settings = appSettings();
    $dash = Services::getDashboardData($range);
    $cash = Services::getCashFlowSummary($range);
    $inv = Services::getInventorySummary('flour', $range);
    $custStats = Services::getAllCustomerStats();
    $supStats = Services::getAllSupplierStats();
    $transporterStats = Services::getAllTransporterStats();
    $millStats = Services::getAllMillStats();
    $millReceivable = array_sum(array_map(fn($mill) => max(0.0, (float)($mill['balance'] ?? 0)), $millStats));
    $reportReceivable = (float)$dash['receivable'] + $millReceivable;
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
        . "Net Cash Flow: " . money($cash['net_cash']) . "\n"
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
        $periodQuery = 'period=' . rawurlencode($range['period']);
        if ($range['period'] === 'custom') {
            $periodQuery .= '&from=' . rawurlencode($range['from']) . '&to=' . rawurlencode($range['to']);
        }
        echo '<div class="report-kpi-grid">';
        echo '<a class="report-kpi report-kpi-link" href="reports?tab=sales&amp;' . h($periodQuery) . '" title="View sales details"><div class="rk-head"><span>Revenue / Sales</span>' . Layout::icon('trending-up', 16) . '</div><strong>' . h(money($dash['sales_total'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link" href="reports?tab=purchases&amp;' . h($periodQuery) . '" title="View purchase details"><div class="rk-head"><span>Purchases</span>' . Layout::icon('shopping-cart', 16) . '</div><strong>' . h(money($dash['purchase_total'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link" href="reports?tab=expenses&amp;' . h($periodQuery) . '" title="View expense details"><div class="rk-head"><span>Expenses</span>' . Layout::icon('receipt', 16) . '</div><strong>' . h(money($dash['expenses'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link accent-green" href="reports?tab=daily&amp;' . h($periodQuery) . '" title="Sales - Purchases - Expenses"><div class="rk-head"><span>Net Profit</span>' . Layout::icon('dollar-sign', 16) . '</div><strong>' . h(money($dash['net_profit'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link accent-green" href="reports?tab=cashflow&amp;' . h($periodQuery) . '" title="View net cash movement"><div class="rk-head"><span>Net Cash Flow</span>' . Layout::icon('arrow-down-left', 16) . '</div><strong>' . h(money($cash['net_cash'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link accent-red" href="reports?tab=cashflow&amp;' . h($periodQuery) . '" title="View cash outflow details"><div class="rk-head"><span>Cash Out</span>' . Layout::icon('arrow-up-right', 16) . '</div><strong>' . h(money($cash['total_cash_out'])) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link" href="reports?tab=recpay&amp;' . h($periodQuery) . '" title="View customer and mill receivables"><div class="rk-head"><span>Receivable</span>' . Layout::icon('users', 16) . '</div><strong>' . h(money($reportReceivable)) . '</strong></a>';
        echo '<a class="report-kpi report-kpi-link accent-gold" href="reports?tab=recpay&amp;' . h($periodQuery) . '" title="View supplier and transporter payable details"><div class="rk-head"><span>Payable</span>' . Layout::icon('wallet', 16) . '</div><strong>' . h(money($dash['payable'])) . '</strong></a>';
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
        echo '<h4>Receivables (Mills)</h4><div class="table-wrap" style="margin-bottom:16px"><table><thead><tr><th>Mill</th><th>Total Mill Bill</th><th>Received</th><th>Balance Due</th><th>Action</th></tr></thead><tbody>';
        if (empty($millStats)) {
            echo '<tr><td colspan="5" style="text-align:center;color:var(--muted)">No mill receivables.</td></tr>';
        } else {
            foreach ($millStats as $s) {
                $millId = (string)($s['mill']['id'] ?? '');
                $millName = (string)($s['mill']['name'] ?? 'Mill');
                $balance = max(0.0, (float)($s['balance'] ?? 0));
                $millJson = h(json_encode([
                    'mill_id' => $millId,
                    'mill_name' => $millName,
                    'balance' => $balance,
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP));
                if ($balance > 0.009) {
                    echo '<tr tabindex="0" style="cursor:pointer" onclick=\'openReportMillReceive(' . $millJson . ')\' onkeydown=\'if(event.key==="Enter"||event.key===" "){event.preventDefault();openReportMillReceive(' . $millJson . ')}\'><td>' . h($millName) . '</td><td>' . h(money($s['mill_total'])) . '</td><td>' . h(money($s['received_total'])) . '</td><td><strong>' . h(money($balance)) . '</strong></td><td><button type="button" class="btn-muted" onclick=\'event.stopPropagation();openReportMillReceive(' . $millJson . ')\'>' . Layout::icon('wallet', 14) . ' Receive Payment</button></td></tr>';
                } else {
                    echo '<tr><td>' . h($millName) . '</td><td>' . h(money($s['mill_total'])) . '</td><td>' . h(money($s['received_total'])) . '</td><td><strong>' . h(money($balance)) . '</strong></td><td><span class="badge green">Settled</span></td></tr>';
                }
            }
        }
        echo '</tbody></table></div>';
        echo '<dialog class="modal" id="reportMillReceiveModal"><div class="modal-head"><h2 id="reportMillReceiveTitle">Receive Mill Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="receive_mill_report"><input type="hidden" name="period" value="' . h($range['period']) . '"><input type="hidden" name="from" value="' . h($range['from']) . '"><input type="hidden" name="to" value="' . h($range['to']) . '"><input type="hidden" name="mill_id" id="reportMillReceiveId">';
        echo '<label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="reportMillReceiveAmount" required></label>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="reportMillReceiveFull" style="width:auto;margin:0"> Receive in Full</label>';
        echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><label>Note<input type="text" name="note" value="Mill payment received"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Receipt</button></div></form></dialog>';
        echo '<h4>Receivables (Customers)</h4><div class="table-wrap" style="margin-bottom:16px"><table><thead><tr><th>Customer</th><th>Total Sales</th><th>Paid</th><th>Balance</th></tr></thead><tbody>';
        foreach ($custStats as $s) echo '<tr><td>' . h($s['customer']['name']) . '</td><td>' . h(money($s['sales_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td></tr>';
        echo '</tbody></table></div>';
        echo '<h4>Payables (Farmers/Suppliers)</h4><div class="table-wrap"><table><thead><tr><th>Farmer</th><th>Total Purchased</th><th>Paid</th><th>Balance</th><th>Action</th></tr></thead><tbody>';
        foreach ($supStats as $id => $s) {
            $balance = max(0.0, (float)$s['balance']);
            echo '<tr><td>' . h($s['supplier']['name']) . '</td><td>' . h(money($s['purchase_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($balance)) . '</strong></td>';
            if ($balance > 0.009) {
                $payJson = h(json_encode([
                    'supplier_id' => (string)$id,
                    'supplier_name' => (string)$s['supplier']['name'],
                    'balance' => $balance,
                ], JSON_UNESCAPED_UNICODE));
                echo '<td><button type="button" class="btn-muted" onclick=\'openReportSupplierPay(' . $payJson . ')\'>' . Layout::icon('wallet', 14) . ' Pay</button></td>';
            } else {
                echo '<td><span class="badge green">Settled</span></td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        echo '<h4 style="margin-top:16px">Payables (Transporters/Vehicles)</h4><div class="table-wrap"><table><thead><tr><th>Transporter</th><th>Vehicle</th><th>Rent Earned</th><th>Paid</th><th>Balance</th><th>Action</th></tr></thead><tbody>';
        foreach ($transporterStats as $s) {
            foreach (($s['vehicles'] ?? []) as $vehicle) {
                $vehicleId = (string)($vehicle['id'] ?? '');
                $rent = (float)($vehicle['rent_total'] ?? 0);
                $paid = (float)($vehicle['paid_total'] ?? 0);
                $balance = max(0.0, (float)($vehicle['balance'] ?? 0));
                $name = trim((string)($vehicle['name'] ?? ''));
                $number = trim((string)($vehicle['registration_number'] ?? ''));
                $vehicleLabel = trim($name . ($number !== '' ? ' - ' . $number : ''));
                echo '<tr><td>' . h($s['transporter']['name']) . '</td><td>' . h($vehicleLabel ?: '—') . '</td><td>' . h(money($rent)) . '</td><td>' . h(money($paid)) . '</td><td><strong>' . h(money($balance)) . '</strong></td>';
                if ($balance > 0.009) {
                    $payJson = h(json_encode([
                        'transporter_id' => (string)$s['transporter']['id'],
                        'vehicle_id' => $vehicleId,
                        'vehicle_name' => $vehicleLabel,
                        'balance' => $balance,
                    ], JSON_UNESCAPED_UNICODE));
                    echo '<td><button type="button" class="btn-muted" onclick=\'openReportTransportPay(' . $payJson . ')\'>' . Layout::icon('wallet', 14) . ' Pay</button></td>';
                } else {
                    echo '<td><span class="badge green">Settled</span></td>';
                }
                echo '</tr>';
            }
        }
        echo '</tbody></table></div>';
        echo '<dialog class="modal" id="reportSupplierPayModal"><div class="modal-head"><h2 id="reportSupplierPayTitle">Pay Supplier</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_supplier"><input type="hidden" name="period" value="' . h($range['period']) . '"><input type="hidden" name="from" value="' . h($range['from']) . '"><input type="hidden" name="to" value="' . h($range['to']) . '"><input type="hidden" name="supplier_id" id="reportSupplierPayId">';
        echo '<div class="form-grid"><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="reportSupplierPayAmount" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label></div>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="reportSupplierPayFull" style="width:auto;margin:0"> Pay in Full</label>';
        echo '<label>Note<input type="text" name="note" value="Supplier payment"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
        echo '<dialog class="modal" id="reportTransportPayModal"><div class="modal-head"><h2 id="reportTransportPayTitle">Pay Transporter</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_transport_vehicle"><input type="hidden" name="period" value="' . h($range['period']) . '"><input type="hidden" name="from" value="' . h($range['from']) . '"><input type="hidden" name="to" value="' . h($range['to']) . '"><input type="hidden" name="transporter_id" id="reportTransportPayTransporterId"><input type="hidden" name="vehicle_id" id="reportTransportPayVehicleId">';
        echo '<div class="form-grid"><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="reportTransportPayAmount" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label></div>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="reportTransportPayFull" style="width:auto;margin:0"> Pay in Full</label>';
        echo '<label>Note<input type="text" name="note" value="Transport rent payment"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
        echo '<script>
function openReportMillReceive(data){
  var balance=parseFloat(data.balance||0)||0;
  document.getElementById("reportMillReceiveId").value=data.mill_id||"";
  document.getElementById("reportMillReceiveTitle").textContent="Receive from "+(data.mill_name||"Mill")+" — Due Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var amount=document.getElementById("reportMillReceiveAmount");
  var receiveFull=document.getElementById("reportMillReceiveFull");
  amount.value="";
  amount.max=balance.toFixed(2);
  amount.setCustomValidity("");
  receiveFull.checked=false;
  receiveFull.onchange=function(){amount.value=receiveFull.checked&&balance>0?balance.toFixed(2):"";};
  amount.oninput=function(){var value=parseFloat(amount.value||0)||0;amount.setCustomValidity(value>balance?"Receipt cannot exceed mill balance of Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2}):"");};
  document.querySelector("#reportMillReceiveModal input[name=note]").value="Mill payment received";
  openModal("reportMillReceiveModal");
}
function openReportSupplierPay(data){
  var balance=parseFloat(data.balance||0)||0;
  document.getElementById("reportSupplierPayId").value=data.supplier_id||"";
  document.getElementById("reportSupplierPayTitle").textContent="Pay "+(data.supplier_name||"Supplier")+" — Balance Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var amount=document.getElementById("reportSupplierPayAmount");
  var payFull=document.getElementById("reportSupplierPayFull");
  amount.value="";
  amount.max=balance.toFixed(2);
  amount.setCustomValidity("");
  payFull.checked=false;
  payFull.onchange=function(){amount.value=payFull.checked&&balance>0?balance.toFixed(2):"";};
  amount.oninput=function(){var value=parseFloat(amount.value||0)||0;amount.setCustomValidity(value>balance?"Payment cannot exceed supplier payable balance of Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2}):"");};
  openModal("reportSupplierPayModal");
}
function openReportTransportPay(data){
  var balance=parseFloat(data.balance||0)||0;
  document.getElementById("reportTransportPayTransporterId").value=data.transporter_id||"";
  document.getElementById("reportTransportPayVehicleId").value=data.vehicle_id||"";
  document.getElementById("reportTransportPayTitle").textContent="Pay "+(data.vehicle_name||"Vehicle")+" — Balance Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var amount=document.getElementById("reportTransportPayAmount");
  var payFull=document.getElementById("reportTransportPayFull");
  amount.value="";
  amount.max=balance.toFixed(2);
  amount.setCustomValidity("");
  payFull.checked=false;
  payFull.onchange=function(){amount.value=payFull.checked&&balance>0?balance.toFixed(2):"";};
  amount.oninput=function(){var value=parseFloat(amount.value||0)||0;amount.setCustomValidity(value>balance?"Payment cannot exceed vehicle balance of Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2}):"");};
  openModal("reportTransportPayModal");
}
</script>';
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
