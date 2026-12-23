<?php
declare(strict_types=1);

function handleEntityRoute(string $route): bool
{
    $configs = [
        '/farmers' => [
            'table' => 'suppliers',
            'title' => 'Add Farmers',
            'singular' => 'Farmer',
            'subtitle' => 'Add farmers and open their account ledgers',
            'fields' => [
                'name' => ['Name', 'text', true],
                'phone' => ['Phone', 'text', false],
                'address' => ['Address', 'text', false],
                'opening_balance' => ['Opening Balance (Rs.)', 'number', false],
                'notes' => ['Notes', 'text', false],
            ],
        ],
        '/suppliers' => [
            'table' => 'suppliers',
            'title' => 'Add Suppliers',
            'singular' => 'Supplier',
            'subtitle' => 'Add suppliers and open their account ledgers',
            'fields' => [
                'name' => ['Name', 'text', true],
                'phone' => ['Phone', 'text', false],
                'address' => ['Address', 'text', false],
                'opening_balance' => ['Opening Balance (Rs.)', 'number', false],
                'notes' => ['Notes', 'text', false],
            ],
        ],
        '/vehicles' => [
            'table' => 'transporters',
            'title' => 'Transporters & Vehicles',
            'singular' => 'Transporter',
            'subtitle' => 'Add transporter parties (e.g. Arbaz Khan) & manage their vehicles and unified khata',
            'fields' => [
                'name' => ['Transporter Name', 'text', true],
                'phone' => ['Phone', 'text', false],
                'address' => ['Address', 'text', false],
                'notes' => ['Notes', 'text', false],
            ],
        ],
    ];

    if (!isset($configs[$route])) {
        return false;
    }

    $cfg = $configs[$route];
    $table = $cfg['table'];
    $slug = ltrim($route, '/');

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $action = $_POST['action'] ?? 'create';
        if ($action === 'delete') {
            $id = (string)($_POST['id'] ?? '');
            $blockReason = Services::canDelete($table, $id);
            if ($blockReason !== null) {
                setFlash($blockReason, 'error');
                redirect($slug);
            }
            if (CsvStore::softDelete($table, $id, '', currentUser()['name'] ?? 'Admin', 'Deleted from ' . $cfg['title'])) {
                setFlash($cfg['singular'] . ' moved to Recycle Bin.');
            }
            redirect($slug);
        } elseif ($action === 'add_vehicle' && $table === 'transporters') {
            $tid = trim((string)($_POST['transporter_id'] ?? ''));
            $vName = trim((string)($_POST['name'] ?? ''));
            if ($tid !== '' && $vName !== '') {
                CsvStore::insert('vehicles', [
                    'transporter_id' => $tid,
                    'name' => $vName,
                    'registration_number' => trim((string)($_POST['registration_number'] ?? '')),
                    'description' => trim((string)($_POST['description'] ?? '')),
                    'color' => trim((string)($_POST['color'] ?? '#059669')),
                ]);
                setFlash('Vehicle added to transporter.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'update_vehicle' && $table === 'transporters') {
            $tid = trim((string)($_POST['transporter_id'] ?? ''));
            $vid = trim((string)($_POST['vehicle_id'] ?? ''));
            if ($vid !== '') {
                CsvStore::update('vehicles', $vid, [
                    'name' => trim((string)($_POST['name'] ?? '')),
                    'registration_number' => trim((string)($_POST['registration_number'] ?? '')),
                    'description' => trim((string)($_POST['description'] ?? '')),
                ]);
                setFlash('Vehicle updated.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'delete_vehicle' && $table === 'transporters') {
            $tid = trim((string)($_POST['transporter_id'] ?? ''));
            $vid = trim((string)($_POST['vehicle_id'] ?? ''));
            $blockReason = Services::canDelete('vehicles', $vid);
            if ($blockReason !== null) {
                setFlash($blockReason, 'error');
                redirect('vehicles?view=' . $tid);
            }
            if (CsvStore::softDelete('vehicles', $vid, '', currentUser()['name'] ?? 'Admin', 'Deleted vehicle from transporter')) {
                setFlash('Vehicle moved to Recycle Bin.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'pay_transporter' || $action === 'pay_vehicle') {
            $tid = trim((string)($_POST['id'] ?? ''));
            $amt = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Transport rent payment'));
            if ($tid !== '' && $amt > 0) {
                $tr = CsvStore::find('transporters', $tid);
                CsvStore::insert('payments', [
                    'party_type' => 'transporter',
                    'party_id' => $tid,
                    'direction' => 'out',
                    'amount' => (string)$amt,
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
                    'amount' => (string)$amt,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Transporter Payment',
                    'party_name' => $tr['name'] ?? 'Transporter',
                    'reference_type' => 'transporter_payment',
                    'reference_id' => $tid,
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                setFlash('Transporter payment recorded.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'pay_salary') {
            $eid = trim((string)($_POST['id'] ?? ''));
            $amt = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Monthly Salary'));
            if ($eid !== '' && $amt > 0) {
                $emp = CsvStore::find('employees', $eid);
                CsvStore::insert('expenses', [
                    'date' => $date,
                    'category' => 'Salary',
                    'amount' => (string)$amt,
                    'payment_method' => 'cash',
                    'bank_account_id' => '',
                    'description' => ($emp['name'] ?? 'Employee') . ' — ' . $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                CsvStore::insert('payments', [
                    'party_type' => 'employee',
                    'party_id' => $eid,
                    'direction' => 'out',
                    'amount' => (string)$amt,
                    'payment_date' => $date,
                    'reference_type' => 'salary',
                    'reference_id' => '',
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'note' => $note,
                ]);
                setFlash('Salary payment recorded in Expenses & Cash Flow.');
            }
            redirect('employees?view=' . $eid);
        } elseif ($action === 'update') {
            $id = (string)($_POST['id'] ?? '');
            $data = [];
            foreach (array_keys($cfg['fields']) as $f) {
                $data[$f] = trim((string)($_POST[$f] ?? ''));
            }
            CsvStore::update($table, $id, $data);
            setFlash($cfg['singular'] . ' updated.');
            redirect($slug);
        } else {
            $data = [];
            foreach (array_keys($cfg['fields']) as $f) {
                $data[$f] = trim((string)($_POST[$f] ?? ''));
            }
            if (($data['name'] ?? '') === '') {
                setFlash('Name is required.', 'error');
                redirect($slug);
            }
            if ($table === 'suppliers') {
                $data['party_type'] = $route === '/farmers' ? 'farmer' : 'supplier';
            }
            CsvStore::insert($table, $data);
            setFlash($cfg['singular'] . ' created.');
            redirect($slug);
        }
    }

    $transporterStats = $table === 'transporters' ? Services::getAllTransporterStats() : [];
    $rows = CsvStore::read($table);
    if ($table === 'suppliers' && in_array($route, ['/farmers', '/suppliers'], true)) {
        $partyType = $route === '/farmers' ? 'farmer' : 'supplier';
        $rows = array_values(array_filter($rows, function (array $row) use ($partyType): bool {
            $rowType = (string)($row['party_type'] ?? '');
            return $rowType === $partyType || ($rowType === '' && $partyType === 'supplier');
        }));
    }
    $supplierStats = $table === 'suppliers' ? Services::getAllSupplierStats() : [];
    $customerStats = $table === 'customers' ? Services::getAllCustomerStats() : [];
    $purchases = $table === 'transporters' ? CsvStore::read('purchase_invoices') : [];

    // Dedicated Full-Page Ledger if ?view=ID
    $viewId = trim((string)($_GET['view'] ?? ''));
    if ($viewId !== '') {
        $viewRec = CsvStore::find($table, $viewId);
        if ($viewRec) {
            $subInfo = trim(($viewRec['phone'] ?? '') . ($viewRec['registration_number'] ?? '' ? ' • ' . $viewRec['registration_number'] : '') . ($viewRec['designation'] ?? '' ? ' • ' . $viewRec['designation'] : '') . ($viewRec['address'] ?? '' ? ' • ' . $viewRec['address'] : ''), ' •');
            Layout::start($viewRec['name'] . ' Ledger', $route);
            echo Layout::pageHeader(
                $viewRec['name'] . ' — Ledger',
                $subInfo !== '' ? $subInfo : ($cfg['singular'] . ' account statement'),
                '<a href="' . h($slug) . '" class="btn-muted">← Back to ' . h($cfg['title']) . '</a><button type="button" class="btn-primary" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Ledger</button>'
            );

            if ($table === 'suppliers') {
                $st = $supplierStats[$viewId] ?? ['opening' => 0, 'purchase_total' => 0, 'paid_total' => 0, 'balance' => 0];
                $pRows = array_filter(CsvStore::read('purchase_invoices'), fn($p) => (string)($p['supplier_id'] ?? '') === $viewId);
                $gRows = array_filter(CsvStore::read('gana_purchase_suppliers'), fn($g) => (string)($g['supplier_id'] ?? '') === $viewId);
                $gpMap = Services::indexBy(CsvStore::read('gana_purchases'));
                $payRows = array_filter(CsvStore::read('payments'), fn($pay) => ($pay['party_type'] ?? '') === 'supplier' && (string)($pay['party_id'] ?? '') === $viewId);

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Opening Balance</span><strong>' . h(money($st['opening'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Purchased</span><strong>' . h(money($st['purchase_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-cart', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Paid</span><strong>' . h(money($st['paid_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Net Payable Balance</span><strong>' . h(money($st['balance'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('dollar-sign', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel"><h3>Ledger Entries</h3><div class="table-wrap"><table><thead><tr><th>Ref / Invoice</th><th>Type</th><th>Date</th><th>Net KG</th><th>Payable</th><th>Paid</th></tr></thead><tbody>';
                foreach ($pRows as $p) {
                    echo '<tr><td><strong>' . h($p['invoice_number']) . '</strong></td><td>Wheat Purchase</td><td>' . h($p['purchase_date']) . '</td><td>' . number_format((float)$p['net_kg'], 0) . ' kg</td><td>' . h(money($p['net_payable'])) . '</td><td>' . h(money($p['paid_amount'])) . '</td></tr>';
                }
                foreach ($gRows as $g) {
                    $gp = $gpMap[(string)($g['gana_purchase_id'] ?? '')] ?? [];
                    echo '<tr><td><strong>' . h($gp['invoice_number'] ?? 'GAN') . '</strong></td><td>Gana Purchase</td><td>' . h($gp['purchase_date'] ?? '') . '</td><td>' . number_format((float)$g['net_kg'], 0) . ' kg</td><td>' . h(money($g['amount'])) . '</td><td>' . h(money($g['paid_amount'])) . '</td></tr>';
                }
                foreach ($payRows as $pay) {
                    echo '<tr><td>Settlement</td><td>Payment</td><td>' . h($pay['payment_date']) . '</td><td>—</td><td>—</td><td><strong>' . h(money($pay['amount'])) . '</strong></td></tr>';
                }
                if (empty($pRows) && empty($gRows) && empty($payRows)) echo '<tr><td colspan="6" style="text-align:center;color:var(--muted)">No ledger entries yet.</td></tr>';
                echo '</tbody></table></div></section>';
            } elseif ($table === 'customers') {
                $st = $customerStats[$viewId] ?? ['opening' => 0, 'sales_total' => 0, 'paid_total' => 0, 'balance' => 0];
                $sRows = array_filter(CsvStore::read('sales_invoices'), fn($s) => (string)($s['customer_id'] ?? '') === $viewId);
                $gaRows = array_filter(CsvStore::read('gana_sale_allocations'), fn($ga) => (string)($ga['mill_customer_id'] ?? '') === $viewId);
                $gsMap = Services::indexBy(CsvStore::read('gana_sales'));
                $payRows = array_filter(CsvStore::read('payments'), fn($pay) => ($pay['party_type'] ?? '') === 'customer' && (string)($pay['party_id'] ?? '') === $viewId);

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Opening Balance</span><strong>' . h(money($st['opening'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Sales</span><strong>' . h(money($st['sales_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-bag', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Received</span><strong>' . h(money($st['paid_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Receivable Balance</span><strong>' . h(money($st['balance'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('dollar-sign', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel"><h3>Ledger Entries</h3><div class="table-wrap"><table><thead><tr><th>Ref / Invoice</th><th>Type</th><th>Date</th><th>Qty KG</th><th>Bill</th><th>Paid</th></tr></thead><tbody>';
                foreach ($sRows as $s) {
                    echo '<tr><td><strong>' . h($s['invoice_number']) . '</strong></td><td>POS Sale</td><td>' . h($s['sale_date']) . '</td><td>' . number_format((float)$s['quantity_kg'], 0) . ' kg</td><td>' . h(money($s['net_amount'])) . '</td><td>' . h(money($s['paid_amount'])) . '</td></tr>';
                }
                foreach ($gaRows as $ga) {
                    $gs = $gsMap[(string)($ga['gana_sale_id'] ?? '')] ?? [];
                    echo '<tr><td><strong>' . h($gs['invoice_number'] ?? 'GAN-SAL') . '</strong></td><td>Gana Mill Sale</td><td>' . h($gs['sale_date'] ?? '') . '</td><td>' . number_format((float)$ga['kg'], 0) . ' kg</td><td>' . h(money($ga['amount'])) . '</td><td>—</td></tr>';
                }
                foreach ($payRows as $pay) {
                    echo '<tr><td>Receipt</td><td>Payment</td><td>' . h($pay['payment_date']) . '</td><td>—</td><td>—</td><td><strong>' . h(money($pay['amount'])) . '</strong></td></tr>';
                }
                if (empty($sRows) && empty($gaRows) && empty($payRows)) echo '<tr><td colspan="6" style="text-align:center;color:var(--muted)">No ledger entries yet.</td></tr>';
                echo '</tbody></table></div></section>';
            } elseif ($table === 'transporters') {
                $ts = $transporterStats[$viewId] ?? ['vehicles' => [], 'vehicle_count' => 0, 'trips' => 0, 'total_kg' => 0, 'rent_total' => 0, 'paid_total' => 0, 'balance' => 0];
                $tVehs = $ts['vehicles'];
                $vIds = array_map(fn($v) => (string)$v['id'], $tVehs);
                $vMap = Services::indexBy($tVehs);
                $vPur = array_filter($purchases, fn($p) => (string)($p['transporter_id'] ?? '') === $viewId || ((string)($p['transporter_id'] ?? '') === '' && in_array((string)($p['vehicle_id'] ?? ''), $vIds, true)));
                $vGana = array_filter(CsvStore::read('gana_purchases'), fn($gp) => (string)($gp['transporter_id'] ?? '') === $viewId || ((string)($gp['transporter_id'] ?? '') === '' && in_array((string)($gp['vehicle_id'] ?? ''), $vIds, true)));
                $vPays = array_filter(CsvStore::read('payments'), fn($pay) => (($pay['party_type'] ?? '') === 'transporter' && (string)($pay['party_id'] ?? '') === $viewId) || (($pay['party_type'] ?? '') === 'vehicle' && in_array((string)($pay['party_id'] ?? ''), $vIds, true)));
                $sups = Services::indexBy(CsvStore::read('suppliers'));

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Vehicles</span><strong>' . $ts['vehicle_count'] . '</strong></div><div class="kpi-icon">' . Layout::icon('truck', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Trips</span><strong>' . $ts['trips'] . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-cart', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Weight</span><strong>' . h(formatMannKg($ts['total_kg'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Rent Earned</span><strong>' . h(money($ts['rent_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Paid</span><strong>' . h(money($ts['paid_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Balance Payable</span><strong>' . h(money($ts['balance'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
                echo '</div>';

                // Vehicles under this Transporter
                echo '<section class="panel" style="margin-bottom:18px"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px"><h3 style="margin:0">' . h($viewRec['name']) . ' — Vehicles (' . count($tVehs) . ')</h3><button type="button" class="btn-primary no-print" onclick="openModal(\'addTransVehModal\')">' . Layout::icon('plus', 15) . ' Add Vehicle</button></div>';
                if (empty($tVehs)) {
                    echo '<div class="empty-state">No vehicles added under this transporter yet. Click "Add Vehicle" to add trucks, tractors, etc.</div>';
                } else {
                    echo '<div class="table-wrap"><table><thead><tr><th>Vehicle Name</th><th>Vehicle Number</th><th>Notes</th><th class="no-print">Actions</th></tr></thead><tbody>';
                    foreach ($tVehs as $tv) {
                        $tvJson = h(json_encode($tv, JSON_UNESCAPED_UNICODE));
                        echo '<tr><td><strong>' . h($tv['name']) . '</strong></td><td><span class="badge gray">' . h($tv['registration_number'] ?: 'No Number') . '</span></td><td>' . h($tv['description'] ?: '—') . '</td>';
                        echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit Vehicle" onclick=\'openEditTransVeh(' . $tvJson . ')\'>' . Layout::icon('edit', 14) . '</button>';
                        echo '<form method="post" data-confirm="Delete this vehicle from transporter?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_vehicle"><input type="hidden" name="transporter_id" value="' . h($viewId) . '"><input type="hidden" name="vehicle_id" value="' . h($tv['id']) . '"><button type="submit" class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                    }
                    echo '</tbody></table></div>';
                }
                echo '</section>';

                // Unified Trip & Payment History across all vehicles of this Transporter
                echo '<section class="panel" style="margin-bottom:18px"><h3>Transporter Khata (All Vehicles Trips &amp; Payments)</h3><div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Type</th><th>Vehicle</th><th>Party / Note</th><th>Date</th><th>Weight</th><th>Rent / Paid</th></tr></thead><tbody>';
                foreach ($vPur as $p) {
                    $vn = $vMap[(string)($p['vehicle_id'] ?? '')]['name'] ?? '—';
                    echo '<tr><td><strong>' . h($p['invoice_number']) . '</strong></td><td>Wheat Purchase</td><td>' . h($vn) . '</td><td>' . h($sups[(string)$p['supplier_id']]['name'] ?? '—') . '</td><td>' . h($p['purchase_date']) . '</td><td>' . number_format((float)$p['gross_kg'], 0) . ' kg</td><td>' . h(money($p['transport_rent'])) . '</td></tr>';
                }
                foreach ($vGana as $gp) {
                    $vn = $vMap[(string)($gp['vehicle_id'] ?? '')]['name'] ?? '—';
                    echo '<tr><td><strong>' . h($gp['invoice_number']) . '</strong></td><td>' . storeLabel('Gana Purchase', 'Cotton Purchase') . '</td><td>' . h($vn) . '</td><td>Composite</td><td>' . h($gp['purchase_date']) . '</td><td>' . number_format((float)$gp['total_gross_kg'], 0) . ' kg</td><td>' . h(money($gp['transport_rent'] ?? 0)) . '</td></tr>';
                }
                foreach ($vPays as $pay) {
                    echo '<tr><td>Payment</td><td>Cash Out</td><td>—</td><td>' . h($pay['note']) . '</td><td>' . h($pay['payment_date']) . '</td><td>—</td><td><strong style="color:var(--emerald)">-' . h(money($pay['amount'])) . '</strong></td></tr>';
                }
                if (empty($vPur) && empty($vGana) && empty($vPays)) echo '<tr><td colspan="7" style="text-align:center;color:var(--muted)">No trips or payments recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';

                echo '<section class="panel no-print"><h3>Record Payment to ' . h($viewRec['name']) . '</h3><form method="post" class="form-grid-3" style="align-items:end"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_transporter"><input type="hidden" name="id" value="' . h($viewId) . '"><label>Pay Rent (Rs.)<input type="number" step="0.01" name="amount" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><label>Note<input type="text" name="note" value="Transport rent payment"></label><button type="submit" class="btn-primary">Pay Transporter</button></form></section>';

                // Add & Edit Vehicle Modals for this Transporter
                echo '<dialog class="modal" id="addTransVehModal"><div class="modal-head"><h2>Add Vehicle to ' . h($viewRec['name']) . '</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="add_vehicle"><input type="hidden" name="transporter_id" value="' . h($viewId) . '">';
                echo '<div class="form-grid"><label>Vehicle Name (e.g. Truck, Tractor)<input type="text" name="name" required></label><label>Vehicle Number (e.g. TLY-1122)<input type="text" name="registration_number" required></label></div>';
                echo '<label>Notes<input type="text" name="description"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Add Vehicle</button></div></form></dialog>';

                echo '<dialog class="modal" id="editTransVehModal"><div class="modal-head"><h2>Edit Vehicle</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update_vehicle"><input type="hidden" name="transporter_id" value="' . h($viewId) . '"><input type="hidden" name="vehicle_id" id="etv_id">';
                echo '<div class="form-grid"><label>Vehicle Name<input type="text" name="name" id="etv_name" required></label><label>Vehicle Number<input type="text" name="registration_number" id="etv_reg" required></label></div>';
                echo '<label>Notes<input type="text" name="description" id="etv_desc"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Vehicle</button></div></form></dialog>';
                echo '<script>function openEditTransVeh(v){document.getElementById("etv_id").value=v.id||"";document.getElementById("etv_name").value=v.name||"";document.getElementById("etv_reg").value=v.registration_number||"";document.getElementById("etv_desc").value=v.description||"";openModal("editTransVehModal");}</script>';
            } elseif ($table === 'employees') {
                $ePays = array_filter(CsvStore::read('payments'), fn($pay) => ($pay['party_type'] ?? '') === 'employee' && (string)($pay['party_id'] ?? '') === $viewId);
                $totPaid = array_sum(array_map(fn($p) => (float)($p['amount'] ?? 0), $ePays));

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Monthly Salary</span><strong>' . h(money((float)($viewRec['salary'] ?? 0))) . '</strong></div><div class="kpi-icon">' . Layout::icon('briefcase', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Salary Paid</span><strong>' . h(money($totPaid)) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Status</span><strong>' . h($viewRec['status'] ?: 'Active') . '</strong></div><div class="kpi-icon">' . Layout::icon('users', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel" style="margin-bottom:18px"><h3>Salary Payment History</h3><div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Note</th></tr></thead><tbody>';
                foreach ($ePays as $pay) {
                    echo '<tr><td>' . h($pay['payment_date']) . '</td><td>Salary Paid</td><td><strong>' . h(money($pay['amount'])) . '</strong></td><td>' . h($pay['note']) . '</td></tr>';
                }
                if (empty($ePays)) echo '<tr><td colspan="4" style="text-align:center;color:var(--muted)">No salary payments recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';

                echo '<section class="panel no-print"><h3>Pay Salary</h3><form method="post" class="form-grid-3" style="align-items:end"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_salary"><input type="hidden" name="id" value="' . h($viewId) . '"><label>Pay Salary (Rs.)<input type="number" step="0.01" name="amount" value="' . h($viewRec['salary'] ?? 0) . '" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><button type="submit" class="btn-primary">Pay Salary</button></form></section>';
            }

            echo Layout::printFooter();
            Layout::end();
            return true;
        }
    }

    Layout::start($cfg['title'], $route);
    echo Layout::pageHeader(
        $cfg['title'],
        $cfg['subtitle'],
        '<button type="button" class="btn-primary" onclick="openEntityCreate()">' . Layout::icon('plus', 16) . ' Add ' . h($cfg['singular']) . '</button>'
    );

    echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search ' . h(strtolower($cfg['title'])) . '..." oninput="filterCurrentPage(this.value)"></div>';

    if (empty($rows)) {
        echo '<div class="empty-state">No ' . h(strtolower($cfg['title'])) . ' found. Click "Add ' . h($cfg['singular']) . '" to create one.</div>';
    } else {
        echo '<div class="data-grid">';
        foreach ($rows as $r) {
            $id = (string)$r['id'];
            $name = (string)($r['name'] ?? '');
            $initial = strtoupper(substr($name !== '' ? $name : '?', 0, 1));
            $searchTxt = strtolower($name . ' ' . ($r['phone'] ?? '') . ' ' . ($r['registration_number'] ?? '') . ' ' . ($r['designation'] ?? ''));

            echo '<article class="entity-card" data-search-item data-search-text="' . h($searchTxt) . '" onclick="if(!event.target.closest(\'button,a,form\'))window.location.href=\'' . h($slug . '?view=' . $id) . '\'" style="cursor:pointer">';
            echo '<div class="entity-head"><div class="avatar"' . (!empty($r['color']) ? ' style="background:' . h($r['color']) . '"' : '') . '>' . h($initial) . '</div>';
            echo '<div class="entity-title"><strong>' . h($name) . '</strong>';
            if ($table === 'transporters') {
                echo '<span>' . h($r['phone'] ?: 'Transporter') . ($r['address'] ? ' • ' . h($r['address']) : '') . '</span>';
            } elseif ($table === 'employees') {
                echo '<span>' . h($r['designation'] ?: 'Staff') . ' • ' . h($r['phone'] ?? '') . '</span>';
            } else {
                echo '<span>' . h($r['phone'] ?: 'No phone') . ($r['address'] ? ' • ' . h($r['address']) : '') . '</span>';
            }
            echo '</div></div>';

            if ($table === 'suppliers') {
                $st = $supplierStats[$id] ?? ['purchase_total' => 0, 'paid_total' => 0, 'balance' => 0];
                echo '<div class="entity-stats"><div><span>Purchased</span><strong>' . h(money($st['purchase_total'])) . '</strong></div><div><span>Paid</span><strong>' . h(money($st['paid_total'])) . '</strong></div><div><span>Balance</span><strong>' . h(money($st['balance'])) . '</strong></div></div>';
            } elseif ($table === 'customers') {
                $st = $customerStats[$id] ?? ['sales_total' => 0, 'paid_total' => 0, 'balance' => 0];
                echo '<div class="entity-stats"><div><span>Purchases</span><strong>' . h(money($st['sales_total'])) . '</strong></div><div><span>Paid</span><strong>' . h(money($st['paid_total'])) . '</strong></div><div><span>Balance</span><strong>' . h(money($st['balance'])) . '</strong></div></div>';
            } elseif ($table === 'transporters') {
                $ts = $transporterStats[$id] ?? ['vehicle_count' => 0, 'trips' => 0, 'rent_total' => 0, 'balance' => 0];
                echo '<div class="entity-stats"><div><span>Vehicles / Trips</span><strong>' . $ts['vehicle_count'] . ' / ' . $ts['trips'] . '</strong></div><div><span>Rent Earned</span><strong>' . h(money($ts['rent_total'])) . '</strong></div><div><span>Balance</span><strong>' . h(money($ts['balance'])) . '</strong></div></div>';
            } elseif ($table === 'employees') {
                echo '<div class="entity-stats" style="grid-template-columns:1fr 1fr"><div><span>Salary</span><strong>' . h(money((float)($r['salary'] ?? 0))) . '</strong></div><div><span>Status</span><strong>' . h($r['status'] ?: 'Active') . '</strong></div></div>';
            }

            $jsonRow = h(json_encode($r, JSON_UNESCAPED_UNICODE));
            echo '<div class="entity-actions">';
            echo '<a href="' . h($slug) . '?view=' . h($id) . '" class="btn-icon" title="View Ledger">' . Layout::icon('eye', 15) . '</a>';
            echo '<button type="button" class="btn-icon" title="Edit" onclick=\'openEntityEdit(' . $jsonRow . ')\'>' . Layout::icon('edit', 15) . '</button>';
            echo '<form method="post" data-confirm="Move this record to Recycle Bin?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($id) . '"><button type="submit" class="btn-icon danger" title="Delete">' . Layout::icon('trash2', 15) . '</button></form>';
            echo '</div></article>';
        }
        echo '</div>';
    }

    // Create/Edit Modal
    echo '<dialog class="modal" id="entityModal"><div class="modal-head"><h2 id="entityModalTitle">Add ' . h($cfg['singular']) . '</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post" id="entityForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="entityAction" value="create"><input type="hidden" name="id" id="entityId" value="">';
    echo '<div class="form-grid">';
    foreach ($cfg['fields'] as $f => [$label, $type, $req]) {
        $reqAttr = $req ? ' required' : '';
        $stepAttr = $type === 'number' ? ' step="0.01"' : '';
        $defaultVal = $type === 'color' ? '#059669' : ($f === 'status' ? 'Active' : ($f === 'joined_date' ? date('Y-m-d') : ''));
        echo '<label>' . h($label) . '<input type="' . h($type) . '" name="' . h($f) . '" id="field_' . h($f) . '" value="' . h($defaultVal) . '"' . $stepAttr . $reqAttr . '></label>';
    }
    echo '</div><div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save</button></div></form></dialog>';

    echo '<script>
function openEntityCreate() {
  document.getElementById("entityModalTitle").textContent = "Add ' . h($cfg['singular']) . '";
  document.getElementById("entityAction").value = "create";
  document.getElementById("entityId").value = "";
  document.getElementById("entityForm").reset();
  openModal("entityModal");
}
function openEntityEdit(row) {
  document.getElementById("entityModalTitle").textContent = "Edit ' . h($cfg['singular']) . '";
  document.getElementById("entityAction").value = "update";
  document.getElementById("entityId").value = row.id || "";
  Object.keys(row).forEach(function(k) {
    var el = document.getElementById("field_" + k);
    if (el) el.value = row[k] || "";
  });
  openModal("entityModal");
}
</script>';

    Layout::end();
    return true;
}
