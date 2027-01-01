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
            setFlash('Vehicles can only be added while creating or editing a Gana purchase.', 'error');
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'update_vehicle' && $table === 'transporters') {
            $tid = trim((string)($_POST['transporter_id'] ?? ''));
            $vid = trim((string)($_POST['vehicle_id'] ?? ''));
            if ($vid !== '') {
                CsvStore::update('vehicles', $vid, [
                    'registration_number' => trim((string)($_POST['registration_number'] ?? '')),
                    'description' => trim((string)($_POST['description'] ?? '')),
                ]);
                setFlash('Vehicle updated.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'delete_ledger_trip') {
            $tripType = trim((string)($_POST['trip_type'] ?? ''));
            $tripId = trim((string)($_POST['trip_id'] ?? ''));
            $ledgerId = trim((string)($_POST['ledger_id'] ?? ''));
            if ($tripType === 'gana') {
                if (Services::deleteGanaPurchaseCascade($tripId)) {
                    setFlash('Gana purchase and linked records deleted.');
                } else {
                    setFlash('Gana purchase not found.', 'error');
                }
                redirect($slug . '?view=' . $ledgerId);
            }
            if ($tripId !== '') {
                CsvStore::softDelete('purchase_invoices', $tripId, '', currentUser()['name'] ?? 'Admin', 'Deleted from transporter ledger');
                CsvStore::deleteWhere('purchase_items', fn($r) => (string)($r['purchase_id'] ?? '') === $tripId);
                CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'purchase' && (string)($r['reference_id'] ?? '') === $tripId);
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'purchase' && (string)($r['reference_id'] ?? '') === $tripId);
                Services::reconcileLinkedFinancialRecords();
                setFlash('Transport trip entry deleted.');
            }
            redirect($slug . '?view=' . $ledgerId);
        } elseif ($action === 'delete_vehicle' && $table === 'transporters') {
            $tid = trim((string)($_POST['transporter_id'] ?? ''));
            $vid = trim((string)($_POST['vehicle_id'] ?? ''));
            $blockReason = Services::canDelete('vehicles', $vid);
            if ($blockReason !== null) {
                setFlash($blockReason, 'error');
                redirect('vehicles?view=' . $tid);
            }
            if (CsvStore::update('vehicles', $vid, ['active' => '0'])) {
                setFlash('Vehicle archived. Trips and payment history were preserved.');
            }
            redirect('vehicles?view=' . $tid);
        } elseif ($action === 'edit_ledger_payment') {
            $id = trim((string)($_POST['payment_id'] ?? ''));
            $ledgerId = trim((string)($_POST['ledger_id'] ?? ''));
            $payment = CsvStore::find('payments', $id);
            if ($payment !== null) {
                $amount = max(0.0, (float)($_POST['amount'] ?? 0));
                $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
                $note = trim((string)($_POST['note'] ?? 'Ledger settlement'));
                CsvStore::update('payments', $id, [
                    'amount' => (string)$amount,
                    'payment_date' => $date,
                    'note' => $note,
                ]);
                CsvStore::deleteWhere('cash_transactions', fn($r) =>
                    (($r['reference_type'] ?? '') === 'settlement' && (string)($r['reference_id'] ?? '') === $id)
                    || (($r['reference_type'] ?? '') === 'settlement' && (string)($r['date'] ?? '') === (string)($payment['payment_date'] ?? '') && (float)($r['amount'] ?? 0) === (float)($payment['amount'] ?? 0))
                );
                CsvStore::deleteWhere('cash_transactions', fn($r) =>
                    ($r['reference_type'] ?? '') === 'transporter_payment'
                    && (string)($r['date'] ?? '') === (string)($payment['payment_date'] ?? '')
                    && abs((float)($r['amount'] ?? 0) - (float)($payment['amount'] ?? 0)) < 0.009
                );
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => ($payment['direction'] ?? '') === 'in' ? 'in' : 'out',
                    'amount' => (string)$amount,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => (($payment['party_type'] ?? '') === 'customer') ? 'Customer Receipt' : 'Ledger Payment',
                    'party_name' => '',
                    'reference_type' => 'settlement',
                    'reference_id' => $id,
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                if (($payment['party_type'] ?? '') === 'employee') {
                    CsvStore::deleteWhere('expenses', fn($r) => ($r['category'] ?? '') === 'Salary' && (string)($r['date'] ?? '') === (string)($payment['payment_date'] ?? '') && (float)($r['amount'] ?? 0) === (float)($payment['amount'] ?? 0));
                    CsvStore::insert('expenses', [
                        'date' => $date,
                        'category' => 'Salary',
                        'amount' => (string)$amount,
                        'payment_method' => 'cash',
                        'bank_account_id' => '',
                        'description' => $note,
                        'created_by' => currentUser()['name'] ?? 'Admin',
                    ]);
                }
                setFlash('Ledger payment updated.');
            }
            redirect($slug . '?view=' . $ledgerId);
        } elseif ($action === 'delete_ledger_sale') {
            $saleType = trim((string)($_POST['sale_type'] ?? ''));
            $saleId = trim((string)($_POST['sale_id'] ?? ''));
            $ledgerId = trim((string)($_POST['ledger_id'] ?? ''));
            if ($saleId !== '') {
                if ($saleType === 'gana') {
                    CsvStore::softDelete('gana_sales', $saleId, '', currentUser()['name'] ?? 'Admin', 'Deleted from customer ledger');
                    CsvStore::deleteWhere('gana_sale_allocations', fn($r) => (string)($r['gana_sale_id'] ?? '') === $saleId);
                } else {
                    CsvStore::softDelete('sales_invoices', $saleId, '', currentUser()['name'] ?? 'Admin', 'Deleted from customer ledger');
                    CsvStore::deleteWhere('sale_items', fn($r) => (string)($r['sale_id'] ?? '') === $saleId);
                    CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'sale' && (string)($r['reference_id'] ?? '') === $saleId);
                    CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'sale' && (string)($r['reference_id'] ?? '') === $saleId);
                }
                setFlash('Ledger sale entry deleted.');
            }
            redirect($slug . '?view=' . $ledgerId);
        } elseif ($action === 'delete_ledger_payment') {
            $id = trim((string)($_POST['payment_id'] ?? ''));
            $ledgerId = trim((string)($_POST['ledger_id'] ?? ''));
            $payment = CsvStore::find('payments', $id);
            if ($payment !== null) {
                CsvStore::deleteWhere('payments', fn($r) => (string)($r['id'] ?? '') === $id);
                CsvStore::deleteWhere('cash_transactions', fn($r) =>
                    (($r['reference_type'] ?? '') === 'settlement' && (string)($r['reference_id'] ?? '') === $id)
                    || (($r['reference_type'] ?? '') === 'settlement' && (string)($r['date'] ?? '') === (string)($payment['payment_date'] ?? '') && (float)($r['amount'] ?? 0) === (float)($payment['amount'] ?? 0))
                );
                if (($payment['reference_type'] ?? '') === 'gana_purchase') {
                    CsvStore::deleteWhere('cash_transactions', fn($r) =>
                        ($r['reference_type'] ?? '') === 'gana_purchase'
                        && (string)($r['reference_id'] ?? '') === (string)($payment['reference_id'] ?? '')
                        && ($r['category'] ?? '') === 'Vehicle / Transport Advance'
                    );
                }
                if (($payment['party_type'] ?? '') === 'employee') {
                    CsvStore::deleteWhere('expenses', fn($r) => ($r['category'] ?? '') === 'Salary' && (string)($r['date'] ?? '') === (string)($payment['payment_date'] ?? '') && (float)($r['amount'] ?? 0) === (float)($payment['amount'] ?? 0));
                }
                Services::syncGanaTransportPaymentLinks();
                setFlash('Ledger payment deleted.');
            }
            redirect($slug . '?view=' . $ledgerId);
        } elseif ($action === 'pay_supplier') {
            $supplierId = trim((string)($_POST['supplier_id'] ?? ''));
            $amount = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Supplier payment'));
            if ($supplierId !== '' && $amount > 0) {
                $supplier = CsvStore::find('suppliers', $supplierId);
                $stats = Services::getAllSupplierStats();
                $balance = max(0.0, (float)($stats[$supplierId]['balance'] ?? 0));
                if ($amount > $balance + 0.009) {
                    setFlash('Payment cannot exceed supplier payable balance of Rs. ' . number_format($balance, 2) . '.', 'error');
                    redirect($slug . '?view=' . $supplierId);
                }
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
            redirect($slug . '?view=' . $supplierId);
        } elseif ($action === 'pay_transporter' || $action === 'pay_vehicle') {
            $tid = trim((string)($_POST['id'] ?? ''));
            $vid = trim((string)($_POST['vehicle_id'] ?? ''));
            $amt = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Transport rent payment'));
            if ($tid !== '' && $amt > 0) {
                $tr = CsvStore::find('transporters', $tid);
                $vehicle = $vid !== '' ? CsvStore::find('vehicles', $vid) : null;
                $partyType = $vehicle !== null ? 'vehicle' : 'transporter';
                $partyId = $vehicle !== null ? $vid : $tid;
                $partyName = $vehicle !== null
                    ? (($tr['name'] ?? 'Transporter') . ' - ' . (($vehicle['registration_number'] ?? '') ?: 'Vehicle'))
                    : ($tr['name'] ?? 'Transporter');
                $stats = Services::getAllTransporterStats();
                $balance = max(0.0, (float)($stats[$tid]['balance'] ?? 0));
                if ($partyType === 'vehicle') {
                    $vehicleStats = Services::getAllVehicleStats();
                    $balance = max(0.0, (float)($vehicleStats[$vid]['balance'] ?? 0));
                }
                if ($amt > $balance + 0.009) {
                    setFlash('Payment cannot exceed ' . ($partyType === 'vehicle' ? 'vehicle' : 'transporter') . ' balance of Rs. ' . number_format($balance, 2) . '.', 'error');
                    redirect('vehicles?view=' . $tid);
                }
                CsvStore::insert('payments', [
                    'party_type' => $partyType,
                    'party_id' => $partyId,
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
                    'party_name' => $partyName,
                    'reference_type' => 'transporter_payment',
                    'reference_id' => $tid,
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                Services::syncGanaTransportPaymentLinks();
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
            if ($table === 'suppliers') {
                echo '<style>
.supplier-ledger-table-wrap{width:100%;max-width:none;margin:0}
.supplier-ledger-table{width:100%!important;min-width:1200px;table-layout:fixed}
.supplier-ledger-table th,.supplier-ledger-table td{padding:9px 10px;white-space:nowrap}
.supplier-ledger-table th:nth-child(1){width:9%}
.supplier-ledger-table th:nth-child(2){width:11%}
.supplier-ledger-table th:nth-child(3){width:13%}
.supplier-ledger-table th:nth-child(4){width:10%}
.supplier-ledger-table th:nth-child(5){width:22%}
.supplier-ledger-table th:nth-child(6){width:19%}
.supplier-ledger-table th:nth-child(7){width:8%}
.supplier-ledger-table th:nth-child(8){width:8%}
@media print{
  .supplier-ledger-table-wrap{width:100%;max-width:none}
  .supplier-ledger-table{width:100%!important;min-width:0}
  .supplier-ledger-table .no-print{display:none!important}
}
</style>';
            }
            $ledgerActions = '<a href="' . h($slug) . '" class="btn-muted">← Back to ' . h($cfg['title']) . '</a><button type="button" class="btn-primary" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Ledger</button>';
            if ($table === 'transporters') {
                $ledgerTransportStats = Services::getAllTransporterStats()[$viewId] ?? ['balance' => 0, 'vehicles' => []];
                $ledgerPayJson = h(json_encode([
                    'id' => $viewId,
                    'name' => $viewRec['name'] ?? 'Transporter',
                    'balance' => (float)($ledgerTransportStats['balance'] ?? 0),
                    'vehicles' => $ledgerTransportStats['vehicles'] ?? [],
                ], JSON_UNESCAPED_UNICODE));
                $ledgerActions = '<a href="' . h($slug) . '" class="btn-muted">← Back</a><button type="button" class="btn-primary" onclick=\'openTransportPay(' . $ledgerPayJson . ')\'>' . Layout::icon('wallet', 16) . ' Make Payment</button><button type="button" class="btn-muted" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Ledger</button>';
            }
            if ($table === 'suppliers') {
                $ledgerSupplierStats = Services::getAllSupplierStats()[$viewId] ?? ['balance' => 0];
                $ledgerSupplierPayJson = h(json_encode([
                    'id' => $viewId,
                    'name' => $viewRec['name'] ?? 'Supplier',
                    'balance' => (float)($ledgerSupplierStats['balance'] ?? 0),
                ], JSON_UNESCAPED_UNICODE));
                $ledgerActions = '<a href="' . h($slug) . '" class="btn-muted">← Back</a>';
                if ((float)($ledgerSupplierStats['balance'] ?? 0) > 0.009) {
                    $ledgerActions .= '<button type="button" class="btn-primary" onclick=\'openSupplierPay(' . $ledgerSupplierPayJson . ')\'>' . Layout::icon('wallet', 16) . ' Make Payment</button>';
                }
                $ledgerActions .= '<button type="button" class="btn-muted" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Ledger</button>';
            }
            echo Layout::pageHeader(
                $viewRec['name'] . ' — Ledger',
                $subInfo !== '' ? $subInfo : ($cfg['singular'] . ' account statement'),
                $ledgerActions
            );
            echo '<dialog class="modal" id="ledgerPaymentEditModal"><div class="modal-head"><h2>Edit Ledger Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
            echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="edit_ledger_payment"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="payment_id" id="ledgerPaymentId">';
            echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" id="ledgerPaymentDate" required></label><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="ledgerPaymentAmount" required></label></div>';
            echo '<label>Note<input type="text" name="note" id="ledgerPaymentNote"></label>';
            echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Payment</button></div></form></dialog>';
            echo '<script>function openLedgerPaymentEdit(payment, ledgerId){document.getElementById("ledgerPaymentId").value=payment.id||"";document.getElementById("ledgerPaymentDate").value=payment.payment_date||"";document.getElementById("ledgerPaymentAmount").value=payment.amount||"0";document.getElementById("ledgerPaymentNote").value=payment.note||"";openModal("ledgerPaymentEditModal");}</script>';

            if ($table === 'suppliers') {
                echo '<dialog class="modal" id="supplierPayModal"><div class="modal-head"><h2 id="supplierPayTitle">Make ' . h($cfg['singular']) . ' Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_supplier"><input type="hidden" name="supplier_id" id="supplierPayId">';
                echo '<div class="form-grid"><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="supplierPayAmount" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label></div>';
                echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="supplierPayFull" style="width:auto;margin:0"> Pay in Full</label>';
                echo '<div id="supplierPayWarning" style="display:none;color:#b91c1c;font-size:13px"></div>';
                echo '<label>Note<input type="text" name="note" value="' . h($cfg['singular']) . ' payment"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
                echo '<script>
function openSupplierPay(data) {
  var balance = parseFloat(data.balance || 0) || 0;
  document.getElementById("supplierPayId").value = data.id || "";
  document.getElementById("supplierPayTitle").textContent = "Make Payment to " + (data.name || "' . h($cfg['singular']) . '") + " — Balance Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var amount = document.getElementById("supplierPayAmount");
  var payFull = document.getElementById("supplierPayFull");
  var warning = document.getElementById("supplierPayWarning");
  amount.value = "";
  amount.max = balance.toFixed(2);
  amount.setCustomValidity("");
  payFull.checked = false;
  warning.style.display = "none";
  payFull.onchange = function() {
    amount.value = payFull.checked && balance > 0 ? balance.toFixed(2) : "";
    amount.dispatchEvent(new Event("input"));
  };
  amount.oninput = function() {
    var value = parseFloat(amount.value || 0) || 0;
    if (value > balance) {
      amount.setCustomValidity("Payment cannot exceed payable balance of Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2}));
      warning.textContent = "Warning: amount exceeds payable balance by Rs. " + (value - balance).toLocaleString(undefined,{maximumFractionDigits:2});
      warning.style.display = "block";
    } else {
      amount.setCustomValidity("");
      warning.style.display = "none";
    }
  };
  openModal("supplierPayModal");
}
</script>';
                $st = $supplierStats[$viewId] ?? ['opening' => 0, 'purchase_total' => 0, 'paid_total' => 0, 'balance' => 0];
                $pRows = array_filter(CsvStore::read('purchase_invoices'), fn($p) => (string)($p['supplier_id'] ?? '') === $viewId);
                $gRows = array_filter(CsvStore::read('gana_purchase_suppliers'), fn($g) => (string)($g['supplier_id'] ?? '') === $viewId);
                $supplierPurchaseIds = array_fill_keys(array_map(fn($p) => (string)$p['id'], $pRows), true);
                $purchaseItemsByInvoice = [];
                $ledgerVehicles = Services::indexBy(CsvStore::read('vehicles'));
                foreach (CsvStore::read('purchase_items') as $purchaseItem) {
                    $purchaseId = (string)($purchaseItem['purchase_id'] ?? '');
                    if (isset($supplierPurchaseIds[$purchaseId])) {
                        $purchaseItemsByInvoice[$purchaseId][] = $purchaseItem;
                    }
                }
                $gpMap = Services::indexBy(CsvStore::read('gana_purchases'));
                $focusGanaSupplierRowId = trim((string)($_GET['focus_gana_supplier_row'] ?? ''));
                $payRows = array_filter(CsvStore::read('payments'), fn($pay) => ($pay['party_type'] ?? '') === 'supplier' && (string)($pay['party_id'] ?? '') === $viewId);
                $ledgerTimestamp = static function (array $record, string $fallback): int {
                    $value = trim((string)($record['created_at'] ?? ''));
                    $timestamp = strtotime($value !== '' ? $value : $fallback);
                    return $timestamp === false ? 0 : $timestamp;
                };
                $ledgerEntries = [];
                $ledgerSequence = 0;
                foreach ($pRows as $p) {
                    $ledgerEntries[] = [
                        'kind' => 'wheat',
                        'sort_at' => $ledgerTimestamp($p, (string)($p['purchase_date'] ?? '')),
                        'sequence' => $ledgerSequence++,
                        'record' => $p,
                    ];
                }
                foreach ($gRows as $g) {
                    $gp = $gpMap[(string)($g['gana_purchase_id'] ?? '')] ?? [];
                    $fallback = (string)($gp['created_at'] ?? $gp['purchase_date'] ?? '');
                    $ledgerEntries[] = [
                        'kind' => 'gana',
                        'sort_at' => $ledgerTimestamp($g, $fallback),
                        'sequence' => $ledgerSequence++,
                        'record' => $g,
                    ];
                }
                foreach ($payRows as $pay) {
                    $ledgerEntries[] = [
                        'kind' => 'payment',
                        'sort_at' => $ledgerTimestamp($pay, (string)($pay['payment_date'] ?? '')),
                        'sequence' => $ledgerSequence++,
                        'record' => $pay,
                    ];
                }
                usort($ledgerEntries, fn($a, $b) => ($a['sort_at'] <=> $b['sort_at']) ?: ($a['sequence'] <=> $b['sequence']));

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Opening Balance</span><strong>' . h(money($st['opening'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Purchased</span><strong>' . h(money($st['purchase_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-cart', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Paid</span><strong>' . h(money($st['paid_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Net Payable Balance</span><strong>' . h(money($st['balance'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('dollar-sign', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel"><h3>Ledger Entries</h3><div class="table-wrap supplier-ledger-table-wrap"><table class="supplier-ledger-table"><thead><tr><th>Date</th><th>Vehicle Number</th><th>Mann</th><th>Rate/Mann</th><th>Transporter Rent</th><th>Payable</th><th>Paid</th><th class="no-print">Actions</th></tr></thead><tbody>';
                foreach ($ledgerEntries as $ledgerEntry) {
                    if ($ledgerEntry['kind'] === 'wheat') {
                        $p = $ledgerEntry['record'];
                        $grossMann = 0.0;
                        $weightedRate = 0.0;
                        foreach ($purchaseItemsByInvoice[(string)$p['id']] ?? [] as $purchaseItem) {
                            $itemMann = (float)($purchaseItem['gross_kg'] ?? 0) / KG_PER_MANN;
                            $grossMann += $itemMann;
                            $weightedRate += $itemMann * (float)($purchaseItem['rate_per_mann'] ?? 0);
                        }
                        $ratePerMann = $grossMann > 0 ? $weightedRate / $grossMann : null;
                        $vehicle = $ledgerVehicles[(string)($p['vehicle_id'] ?? '')] ?? [];
                        $vehicleNumber = trim((string)($vehicle['registration_number'] ?? ''));
                        $transportRent = (float)($p['transport_rent'] ?? 0);
                        $transportRentPaid = (float)($p['transport_rent_paid'] ?? 0);
                        $transportRentCell = $transportRent > 0.009
                            ? '<strong style="display:block;white-space:normal">Rent: ' . h(money($transportRent)) . '</strong>'
                                . ($transportRentPaid + 0.009 >= $transportRent
                                    ? '<span style="display:block;white-space:normal;color:#047857;font-size:12px">&#10003; Paid</span>'
                                    : '<span style="display:block;white-space:normal;font-size:12px">Paid: ' . h(money($transportRentPaid)) . ' · Due: ' . h(money(max(0.0, $transportRent - $transportRentPaid))) . '</span>')
                            : '—';
                        echo '<tr><td>' . h($p['purchase_date']) . '</td><td>' . h($vehicleNumber !== '' ? $vehicleNumber : '—') . '</td><td>' . h(formatMannKg((float)$p['net_kg'])) . '</td><td>' . ($ratePerMann !== null ? h(money($ratePerMann)) : '—') . '</td><td>' . $transportRentCell . '</td><td>' . h(money($p['net_payable'])) . '</td><td>' . h(money($p['paid_amount'])) . '</td>';
                        echo '<td class="no-print"><form method="post" data-confirm="Delete this ledger purchase entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_trip"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="trip_type" value="wheat"><input type="hidden" name="trip_id" value="' . h($p['id']) . '"><button class="btn-icon danger" title="Delete Purchase">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                    } elseif ($ledgerEntry['kind'] === 'gana') {
                        $g = $ledgerEntry['record'];
                        $gp = $gpMap[(string)($g['gana_purchase_id'] ?? '')] ?? [];
                        $focusVehicleId = trim((string)($g['vehicle_id'] ?? ''));
                        if ($focusVehicleId === '') {
                            $focusVehicleId = (string)($gp['vehicle_id'] ?? '');
                        }
                        $vehicle = $ledgerVehicles[$focusVehicleId] ?? [];
                        $vehicleNumber = trim((string)($vehicle['registration_number'] ?? ''));
                        $ganaPurchaseHref = 'gana-purchase?' . http_build_query([
                            'focus_purchase' => (string)($g['gana_purchase_id'] ?? ''),
                            'focus_vehicle' => $focusVehicleId,
                            'focus_supplier_row' => (string)($g['id'] ?? ''),
                        ]);
                        $transportPaidByMill = (string)($g['transport_paid_by_mill'] ?? $gp['transport_paid_by_mill'] ?? '0') === '1';
                        $transportAmounts = Services::calculateGanaTransportAmounts(
                            (float)($g['net_kg'] ?? 0),
                            (float)($g['transport_rent_per_mann'] ?? 0),
                            (float)($g['transport_min_weight_mann'] ?? 0),
                            $transportPaidByMill
                        );
                        $payableAmount = (float)($g['amount'] ?? 0);
                        $originalAmount = round(((float)($g['net_kg'] ?? 0) / KG_PER_MANN) * (float)($g['rate_per_mann'] ?? 0), 2);
                        $shortfallDeduction = min(
                            (float)$transportAmounts['supplier_penalty'],
                            max(0.0, round($originalAmount - $payableAmount, 2))
                        );
                        $shortfallMann = (float)$transportAmounts['shortfall_mann'];
                        $transportRent = (float)$transportAmounts['rent'];
                        $transportRentCell = '<strong style="display:block;white-space:normal">Rent: ' . h(money($transportRent)) . '</strong>';
                        if ($transportPaidByMill) {
                            $transportRentCell .= '<span style="display:block;white-space:normal;color:#047857;font-size:12px">&#10003; Paid by Mill: ' . h(money($transportAmounts['mill_rent'])) . '</span>';
                        } elseif ((float)($g['transport_rent_paid'] ?? 0) > 0.009) {
                            $transportRentPaid = (float)$g['transport_rent_paid'];
                            $transportRentCell .= '<span style="display:block;white-space:normal;font-size:12px">Paid: ' . h(money($transportRentPaid)) . ' · Due: ' . h(money(max(0.0, $transportRent - $transportRentPaid))) . '</span>';
                        }
                        if ($shortfallDeduction > 0.009) {
                            $transportRentCell .= '<span style="display:block;white-space:normal;color:#b91c1c;font-size:12px">Shortfall: ' . h(money($shortfallDeduction)) . ' (' . h(number_format($shortfallMann, 3)) . ' Mann)</span>';
                        }
                        $payableCell = h(money($payableAmount));
                        if ($shortfallDeduction > 0.009) {
                            $payableCell = '<span style="display:block;white-space:normal;font-size:12px">Original: ' . h(money($originalAmount)) . '</span>'
                                . '<span style="display:block;white-space:normal;color:#b91c1c;font-size:12px">− ' . h(money($shortfallDeduction)) . ' shortfall (' . h(number_format($shortfallMann, 3)) . ' Mann)</span>'
                                . '<strong style="display:block;white-space:normal">Payable: ' . h(money($payableAmount)) . '</strong>';
                        }
                        $focusRowAttr = (string)($g['id'] ?? '') === $focusGanaSupplierRowId
                            ? ' id="supplier-gana-row-' . h($focusGanaSupplierRowId) . '" style="background:#fefce8"'
                            : '';
                        echo '<tr' . $focusRowAttr . '><td>' . h($gp['purchase_date'] ?? '') . '</td><td>' . h($vehicleNumber !== '' ? $vehicleNumber : '—') . '</td><td>' . h(formatMannKg((float)$g['net_kg'])) . '</td><td>' . h(money($g['rate_per_mann'] ?? 0)) . '</td><td>' . $transportRentCell . '</td><td>' . $payableCell . '</td><td>' . h(money($g['paid_amount'])) . '</td>';
                        echo '<td class="no-print"><a href="' . h($ganaPurchaseHref) . '" class="btn-icon" title="Open this entry in Gana Purchase">' . Layout::icon('edit', 14) . '</a></td></tr>';
                    } else {
                        $pay = $ledgerEntry['record'];
                        $payJson = h(json_encode($pay, JSON_UNESCAPED_UNICODE));
                        echo '<tr><td>' . h($pay['payment_date']) . '</td><td>—</td><td>—</td><td>—</td><td>—</td><td>—</td><td><strong>' . h(money($pay['amount'])) . '</strong></td>';
                        echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit Payment" onclick=\'openLedgerPaymentEdit(' . $payJson . ', ' . h(json_encode($viewId)) . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this payment entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_payment"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="payment_id" value="' . h($pay['id']) . '"><button class="btn-icon danger" title="Delete Payment">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                    }
                }
                if (empty($pRows) && empty($gRows) && empty($payRows)) echo '<tr><td colspan="8" style="text-align:center;color:var(--muted)">No ledger entries yet.</td></tr>';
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

                echo '<section class="panel"><h3>Ledger Entries</h3><div class="table-wrap"><table><thead><tr><th>Ref / Invoice</th><th>Type</th><th>Date</th><th>Qty KG</th><th>Bill</th><th>Paid</th><th>Actions</th></tr></thead><tbody>';
                foreach ($sRows as $s) {
                    echo '<tr><td><strong>' . h($s['invoice_number']) . '</strong></td><td>POS Sale</td><td>' . h($s['sale_date']) . '</td><td>' . number_format((float)$s['quantity_kg'], 0) . ' kg</td><td>' . h(money($s['net_amount'])) . '</td><td>' . h(money($s['paid_amount'])) . '</td>';
                    echo '<td class="no-print" style="display:flex;gap:6px"><a href="reports?tab=sales" class="btn-icon" title="View Sales Report">' . Layout::icon('file-text', 14) . '</a><form method="post" data-confirm="Delete this sales ledger entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_sale"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="sale_type" value="pos"><input type="hidden" name="sale_id" value="' . h($s['id']) . '"><button class="btn-icon danger" title="Delete Sale">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                foreach ($gaRows as $ga) {
                    $gs = $gsMap[(string)($ga['gana_sale_id'] ?? '')] ?? [];
                    echo '<tr><td><strong>' . h($gs['invoice_number'] ?? 'GAN-SAL') . '</strong></td><td>Gana Mill Sale</td><td>' . h($gs['sale_date'] ?? '') . '</td><td>' . number_format((float)$ga['kg'], 0) . ' kg</td><td>' . h(money($ga['amount'])) . '</td><td>—</td>';
                    echo '<td class="no-print" style="display:flex;gap:6px"><a href="gana-sale" class="btn-icon" title="Edit Gana Sale">' . Layout::icon('edit', 14) . '</a><form method="post" data-confirm="Delete this Gana sale ledger entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_sale"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="sale_type" value="gana"><input type="hidden" name="sale_id" value="' . h($ga['gana_sale_id'] ?? '') . '"><button class="btn-icon danger" title="Delete Gana Sale">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                foreach ($payRows as $pay) {
                    $payJson = h(json_encode($pay, JSON_UNESCAPED_UNICODE));
                    echo '<tr><td>Receipt</td><td>Payment</td><td>' . h($pay['payment_date']) . '</td><td>—</td><td>—</td><td><strong>' . h(money($pay['amount'])) . '</strong></td>';
                    echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit Payment" onclick=\'openLedgerPaymentEdit(' . $payJson . ', ' . h(json_encode($viewId)) . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this payment entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_payment"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="payment_id" value="' . h($pay['id']) . '"><button class="btn-icon danger" title="Delete Payment">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                if (empty($sRows) && empty($gaRows) && empty($payRows)) echo '<tr><td colspan="7" style="text-align:center;color:var(--muted)">No ledger entries yet.</td></tr>';
                echo '</tbody></table></div></section>';
            } elseif ($table === 'transporters') {
                $ts = $transporterStats[$viewId] ?? ['vehicles' => [], 'all_vehicles' => [], 'vehicle_count' => 0, 'trips' => 0, 'total_kg' => 0, 'rent_total' => 0, 'paid_total' => 0, 'balance' => 0];
                $tVehs = $ts['all_vehicles'] ?? $ts['vehicles'];
                $vIds = array_map(fn($v) => (string)$v['id'], $tVehs);
                $vMap = Services::indexBy($tVehs);
                $vPur = array_filter($purchases, fn($p) => (string)($p['transporter_id'] ?? '') === $viewId || ((string)($p['transporter_id'] ?? '') === '' && in_array((string)($p['vehicle_id'] ?? ''), $vIds, true)));
                $ganaVehicleBreakdowns = Services::getGanaPurchaseVehicleBreakdowns();
                $vGana = array_filter(
                    CsvStore::read('gana_purchases'),
                    function ($gp) use ($viewId, $vIds, $ganaVehicleBreakdowns): bool {
                        $purchaseTransporterId = (string)($gp['transporter_id'] ?? '');
                        if ($purchaseTransporterId !== '') {
                            return $purchaseTransporterId === $viewId;
                        }
                        foreach ($ganaVehicleBreakdowns[(string)($gp['id'] ?? '')] ?? [] as $breakdown) {
                            if (in_array((string)($breakdown['vehicle_id'] ?? ''), $vIds, true)) {
                                return true;
                            }
                        }
                        return false;
                    }
                );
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

                echo '<style>
.transporter-ledger-print{display:none}
@media print{
  .transporter-ledger-screen{display:none!important}
  .transporter-ledger-print{display:block!important}
  .transporter-ledger-print table{width:100%;border-collapse:collapse;table-layout:fixed}
  .transporter-ledger-print th,.transporter-ledger-print td{padding:7px 8px;border:1px solid #cbd5e1;text-align:left;vertical-align:top}
  .transporter-payment-print{break-before:page;page-break-before:always}
}
</style>';

                // Unified Trip & Payment History across all vehicles of this Transporter
                $transporterLedgerSerial = 1;
                $getAppliedSupplierTransportShortfall = static function (array $breakdown): float {
                    if (!empty($breakdown['transport_paid_by_mill']) || (float)($breakdown['transport_rent'] ?? 0) <= 0.009) {
                        return 0.0;
                    }
                    $supplierRow = $breakdown['supplier_rows'][0] ?? [];
                    if (empty($supplierRow)) {
                        return 0.0;
                    }
                    $netKg = (float)($supplierRow['net_kg'] ?? 0);
                    $supplierAmount = (float)($supplierRow['amount'] ?? 0);
                    $grossBill = round(($netKg / KG_PER_MANN) * (float)($supplierRow['rate_per_mann'] ?? 0), 2);
                    $transportAmounts = Services::calculateGanaTransportAmounts(
                        $netKg,
                        (float)($supplierRow['transport_rent_per_mann'] ?? 0),
                        (float)($supplierRow['transport_min_weight_mann'] ?? 0),
                        false
                    );
                    return min(
                        (float)$transportAmounts['supplier_penalty'],
                        max(0.0, round($grossBill - $supplierAmount, 2))
                    );
                };
                $getSupplierShortfallLink = static function (array $breakdown, float $shortfall) use ($sups): string {
                    $supplierRow = $breakdown['supplier_rows'][0] ?? [];
                    $supplierId = (string)($supplierRow['supplier_id'] ?? '');
                    $supplierRowId = (string)($supplierRow['id'] ?? '');
                    $supplier = $sups[$supplierId] ?? null;
                    $amount = h(money($shortfall));
                    if ($shortfall <= 0.009 || $supplierId === '' || $supplierRowId === '' || !$supplier) {
                        return '<span title="Paid by supplier" style="color:#b91c1c;cursor:help">' . $amount . '</span>';
                    }
                    $supplierSlug = (string)($supplier['party_type'] ?? 'supplier') === 'farmer' ? 'farmers' : 'suppliers';
                    $supplierLedgerHref = $supplierSlug . '?' . http_build_query([
                        'view' => $supplierId,
                        'focus_gana_supplier_row' => $supplierRowId,
                    ]);
                    return '<a href="' . h($supplierLedgerHref) . '" title="Paid by supplier — open this ledger entry" style="color:#b91c1c;text-decoration:underline;cursor:pointer">' . $amount . '</a>';
                };
                echo '<section class="panel transporter-ledger-screen" style="margin-bottom:18px"><h3>Transporter Khata (All Vehicles Trips &amp; Payments)</h3><div class="table-wrap"><table><thead><tr><th>#</th><th>Date</th><th>Invoice</th><th>Vehicle</th><th>Party / Note</th><th>Weight</th><th>Rent / Paid</th><th>Actions</th></tr></thead><tbody>';
                foreach ($vPur as $p) {
                    $vehicle = $vMap[(string)($p['vehicle_id'] ?? '')] ?? [];
                    $vn = trim((string)($vehicle['registration_number'] ?? ''));
                    $vn = $vn !== '' ? $vn : '—';
                    echo '<tr><td>' . $transporterLedgerSerial++ . '</td><td>' . h($p['purchase_date']) . '</td><td><strong>' . h($p['invoice_number']) . '</strong></td><td>' . h($vn) . '</td><td>' . h($sups[(string)$p['supplier_id']]['name'] ?? '—') . '</td><td>' . number_format((float)$p['gross_kg'], 0) . ' kg</td><td>' . h(money($p['transport_rent'])) . ' / <strong>' . h(money($p['transport_rent_paid'] ?? 0)) . '</strong></td>';
                    echo '<td class="no-print"><form method="post" data-confirm="Delete this transport trip entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_trip"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="trip_type" value="wheat"><input type="hidden" name="trip_id" value="' . h($p['id']) . '"><button class="btn-icon danger" title="Delete Trip">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                foreach ($vGana as $gp) {
                    $purchaseVehicleRows = $ganaVehicleBreakdowns[(string)($gp['id'] ?? '')] ?? [];
                    foreach ($purchaseVehicleRows as $breakdown) {
                        $vehicle = $vMap[(string)($breakdown['vehicle_id'] ?? '')] ?? [];
                        $vn = trim((string)($vehicle['registration_number'] ?? ''));
                        $vn = $vn !== '' ? $vn : '—';
                        $gpPaid = (float)($breakdown['transport_rent_paid'] ?? 0);
                        $paidByMillNote = !empty($breakdown['transport_paid_by_mill'])
                            ? '<small style="display:block;color:#DC2626;font-weight:700">Paid by mill</small>'
                            : '';
                        $supplierShortfall = $getAppliedSupplierTransportShortfall($breakdown);
                        $rentPaidDisplay = '<strong>' . h(money($gpPaid)) . '</strong>';
                        if ($supplierShortfall > 0.009) {
                            $rentPaidDisplay .= ' + ' . $getSupplierShortfallLink($breakdown, $supplierShortfall);
                        }
                        $ganaPurchaseHref = 'gana-purchase?' . http_build_query([
                            'focus_purchase' => (string)($gp['id'] ?? ''),
                            'focus_vehicle' => (string)($breakdown['vehicle_id'] ?? ''),
                            'focus_supplier_row' => (string)($breakdown['supplier_row_id'] ?? ''),
                        ]);
                        $purchaseNote = trim((string)($gp['notes'] ?? ''));
                        echo '<tr><td>' . $transporterLedgerSerial++ . '</td><td>' . h($gp['purchase_date']) . '</td><td><strong>' . h($gp['invoice_number']) . '</strong></td><td>' . h($vn) . '</td><td>' . h($purchaseNote !== '' ? $purchaseNote : '—') . '</td><td>' . number_format((float)$breakdown['gross_kg'], 0) . ' kg</td><td>' . h(money($breakdown['transport_rent'] ?? 0)) . ' / ' . $rentPaidDisplay . $paidByMillNote . '</td>';
                        echo '<td class="no-print"><a href="' . h($ganaPurchaseHref) . '" class="btn-icon" title="Open this vehicle entry in Gana Purchase">' . Layout::icon('edit', 14) . '</a></td></tr>';
                    }
                }
                foreach ($vPays as $pay) {
                    $payJson = h(json_encode($pay, JSON_UNESCAPED_UNICODE));
                    $payVehicle = (($pay['party_type'] ?? '') === 'vehicle') ? (CsvStore::find('vehicles', (string)($pay['party_id'] ?? '')) ?? []) : [];
                    $payVehicleText = trim((string)($payVehicle['registration_number'] ?? ''));
                    $paymentNote = trim((string)($pay['note'] ?? ''));
                    echo '<tr><td>' . $transporterLedgerSerial++ . '</td><td>' . h($pay['payment_date']) . '</td><td>Payment</td><td>' . h($payVehicleText !== '' ? $payVehicleText : '—') . '</td><td>' . h($paymentNote !== '' ? $paymentNote : '—') . '</td><td>—</td><td><strong style="color:var(--emerald)">-' . h(money($pay['amount'])) . '</strong></td>';
                    echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit Payment" onclick=\'openLedgerPaymentEdit(' . $payJson . ', ' . h(json_encode($viewId)) . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this transport payment entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_payment"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="payment_id" value="' . h($pay['id']) . '"><button class="btn-icon danger" title="Delete Payment">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                if (empty($vPur) && empty($vGana) && empty($vPays)) echo '<tr><td colspan="8" style="text-align:center;color:var(--muted)">No trips or payments recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';

                $transporterTripSerial = 1;
                echo '<section class="panel transporter-ledger-print"><h3>Transport Trips &amp; Invoices</h3><div class="table-wrap"><table><thead><tr><th>#</th><th>Date</th><th>Invoice</th><th>Vehicle</th><th>Party / Note</th><th>Weight</th><th>Rent / Paid</th></tr></thead><tbody>';
                foreach ($vPur as $p) {
                    $vehicle = $vMap[(string)($p['vehicle_id'] ?? '')] ?? [];
                    $vn = trim((string)($vehicle['registration_number'] ?? ''));
                    $vn = $vn !== '' ? $vn : '—';
                    echo '<tr><td>' . $transporterTripSerial++ . '</td><td>' . h($p['purchase_date']) . '</td><td><strong>' . h($p['invoice_number']) . '</strong></td><td>' . h($vn) . '</td><td>' . h($sups[(string)$p['supplier_id']]['name'] ?? '—') . '</td><td>' . number_format((float)$p['gross_kg'], 0) . ' kg</td><td>' . h(money($p['transport_rent'])) . ' / ' . h(money($p['transport_rent_paid'] ?? 0)) . '</td></tr>';
                }
                foreach ($vGana as $gp) {
                    $purchaseVehicleRows = $ganaVehicleBreakdowns[(string)($gp['id'] ?? '')] ?? [];
                    foreach ($purchaseVehicleRows as $breakdown) {
                        $vehicle = $vMap[(string)($breakdown['vehicle_id'] ?? '')] ?? [];
                        $vn = trim((string)($vehicle['registration_number'] ?? ''));
                        $vn = $vn !== '' ? $vn : '—';
                        $purchaseNote = trim((string)($gp['notes'] ?? ''));
                        $paidByMillNote = !empty($breakdown['transport_paid_by_mill'])
                            ? '<small style="display:block;font-weight:700">Paid by mill</small>'
                            : '';
                        $supplierShortfall = $getAppliedSupplierTransportShortfall($breakdown);
                        $rentPaidDisplay = '<strong>' . h(money($breakdown['transport_rent_paid'] ?? 0)) . '</strong>';
                        if ($supplierShortfall > 0.009) {
                            $rentPaidDisplay .= ' + ' . $getSupplierShortfallLink($breakdown, $supplierShortfall);
                        }
                        echo '<tr><td>' . $transporterTripSerial++ . '</td><td>' . h($gp['purchase_date']) . '</td><td><strong>' . h($gp['invoice_number']) . '</strong></td><td>' . h($vn) . '</td><td>' . h($purchaseNote !== '' ? $purchaseNote : '—') . '</td><td>' . number_format((float)$breakdown['gross_kg'], 0) . ' kg</td><td>' . h(money($breakdown['transport_rent'] ?? 0)) . ' / ' . $rentPaidDisplay . $paidByMillNote . '</td></tr>';
                    }
                }
                if (empty($vPur) && empty($vGana)) echo '<tr><td colspan="7" style="text-align:center;color:var(--muted)">No transport trips recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';

                $transporterPaymentSerial = 1;
                echo '<section class="panel transporter-ledger-print transporter-payment-print"><h3>Transport Payments</h3><div class="table-wrap"><table><thead><tr><th>#</th><th>Date</th><th>Vehicle</th><th>Note</th><th>Paid</th></tr></thead><tbody>';
                foreach ($vPays as $pay) {
                    $payVehicle = (($pay['party_type'] ?? '') === 'vehicle') ? (CsvStore::find('vehicles', (string)($pay['party_id'] ?? '')) ?? []) : [];
                    $payVehicleText = trim((string)($payVehicle['registration_number'] ?? ''));
                    $paymentNote = trim((string)($pay['note'] ?? ''));
                    echo '<tr><td>' . $transporterPaymentSerial++ . '</td><td>' . h($pay['payment_date']) . '</td><td>' . h($payVehicleText !== '' ? $payVehicleText : '—') . '</td><td>' . h($paymentNote !== '' ? $paymentNote : '—') . '</td><td><strong>-' . h(money($pay['amount'])) . '</strong></td></tr>';
                }
                if (empty($vPays)) echo '<tr><td colspan="5" style="text-align:center;color:var(--muted)">No transport payments recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';

                $activeTVehicles = array_values(array_filter($tVehs, fn($tv) => (string)($tv['active'] ?? '1') !== '0'));
                echo '<section class="panel" style="margin-bottom:18px"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px"><h3 style="margin:0">' . h($viewRec['name']) . ' — Vehicles (' . count($activeTVehicles) . ')</h3></div>';
                if (empty($activeTVehicles)) {
                    echo '<div class="empty-state">No vehicles are recorded under this transporter yet. Add the vehicle from the Gana Purchase screen.</div>';
                } else {
                    $transporterVehicleSerial = 1;
                    echo '<div class="table-wrap"><table><thead><tr><th>#</th><th>Vehicle Number</th><th>Notes</th><th class="no-print">Actions</th></tr></thead><tbody>';
                    foreach ($activeTVehicles as $tv) {
                        echo '<tr><td>' . $transporterVehicleSerial++ . '</td><td><span class="badge gray">' . h($tv['registration_number'] ?: 'No Number') . '</span></td><td>' . h($tv['description'] ?: '—') . '</td>';
                        echo '<td class="no-print" style="display:flex;gap:6px">';
                        $tvStats = Services::getAllVehicleStats()[(string)$tv['id']] ?? null;
                        $tvBalance = $tvStats ? (float)$tvStats['balance'] : 0.0;
                        $tvDeleteBlocked = $tvBalance > 0.009;
                        echo '<form method="post" data-confirm="' . ($tvDeleteBlocked ? 'Cannot delete: clear this vehicle transport payable first.' : 'Archive this vehicle and preserve trip/payment history?') . '" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_vehicle"><input type="hidden" name="transporter_id" value="' . h($viewId) . '"><input type="hidden" name="vehicle_id" value="' . h($tv['id']) . '"><button type="submit" class="btn-icon danger" title="' . ($tvDeleteBlocked ? h('Payable: ' . money($tvBalance) . ' - clear it first') : 'Archive Vehicle') . '"' . ($tvDeleteBlocked ? ' disabled style="opacity:.45;cursor:not-allowed"' : '') . '>' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                    }
                    echo '</tbody></table></div>';
                }
                echo '</section>';

                echo '<dialog class="modal" id="transportPayModal"><div class="modal-head"><h2 id="transportPayTitle">Record Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_transporter"><input type="hidden" name="id" id="transportPayId">';
                echo '<div class="form-grid"><label>Vehicle<select name="vehicle_id" id="transportPayVehicle" required><option value="">Select Vehicle</option>';
                foreach ($activeTVehicles as $tv) {
                    $vBal = (float)($tv['balance'] ?? 0);
                    $vLbl = ($tv['registration_number'] ?: 'No Number') . ($vBal > 0.01 ? ' — Due: ' . money($vBal) : ' — Settled (Rs. 0)');
                    echo '<option value="' . h($tv['id']) . '" data-balance="' . h((string)$vBal) . '"' . ($vBal <= 0.01 ? ' disabled' : '') . '>' . h($vLbl) . '</option>';
                }
                echo '</select></label><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="transportPayAmount" disabled required></label></div>';
                echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="transportPayFull" style="width:auto;margin:0"> Pay in Full</label>';
                echo '<div id="transportPayWarning" style="display:none;color:#b91c1c;font-size:13px"></div>';
                echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><label>Note<input type="text" name="note" value="Transport rent payment"></label></div>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
                echo '<script>
function openTransportPay(data){
  var balance=parseFloat(data.balance||0)||0;
  document.getElementById("transportPayId").value=data.id||"";
  document.getElementById("transportPayTitle").textContent="Pay "+(data.name||"Transporter")+" — Balance Due: Rs. "+balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var sel=document.getElementById("transportPayVehicle");
  if(sel && Array.isArray(data.vehicles)){
    sel.innerHTML=\'<option value="">Select Vehicle</option>\';
    data.vehicles.forEach(function(v){
      var vBal=parseFloat(v.balance||0)||0;
      var opt=document.createElement("option");
      opt.value=v.id||"";
      opt.setAttribute("data-balance", String(vBal));
      var label=(v.registration_number||"No Number")+(vBal>0.01?" — Due: Rs. "+vBal.toLocaleString(undefined,{maximumFractionDigits:0}):" — Settled (Rs. 0)");
      opt.textContent=label;
      if(vBal<=0.01) opt.disabled=true;
      sel.appendChild(opt);
    });
  }
  var amount=document.getElementById("transportPayAmount");
  var payFull=document.getElementById("transportPayFull");
  var warning=document.getElementById("transportPayWarning");
  amount.value="";
  amount.disabled=true;
  amount.removeAttribute("max");
  amount.setCustomValidity("");
  if(payFull) payFull.checked=false;
  if(warning) warning.style.display="none";
  function updateVehicleSelection(){
    var opt=sel && sel.options[sel.selectedIndex];
    var targetBal=opt && opt.value ? (parseFloat(opt.getAttribute("data-balance")||0)||0) : 0;
    if(!opt || !opt.value || targetBal<=0){
      amount.disabled=true;
      amount.value="";
      amount.removeAttribute("max");
      amount.setCustomValidity("");
      if(warning) warning.style.display="none";
      return;
    }
    amount.disabled=false;
    amount.max=targetBal.toFixed(2);
    amount.value=payFull && payFull.checked ? targetBal.toFixed(2) : "";
    amount.dispatchEvent(new Event("input"));
  }
  if(payFull) payFull.onchange=updateVehicleSelection;
  if(sel) sel.onchange=updateVehicleSelection;
  amount.oninput=function(){
    var value=parseFloat(amount.value||0)||0;
    var opt=sel && sel.options[sel.selectedIndex];
    var vehicleBalance=opt && opt.value ? (parseFloat(opt.getAttribute("data-balance")||0)||0) : 0;
    if(value>vehicleBalance){
      amount.setCustomValidity("Payment cannot exceed vehicle Balance Due of Rs. "+vehicleBalance.toLocaleString(undefined,{maximumFractionDigits:2}));
      warning.textContent="Warning: amount exceeds vehicle Balance Due by Rs. "+(value-vehicleBalance).toLocaleString(undefined,{maximumFractionDigits:2});
      warning.style.display="block";
    }else{
      amount.setCustomValidity("");
      warning.style.display="none";
    }
  };
  openModal("transportPayModal");
}
</script>';
            } elseif ($table === 'employees') {
                $ePays = array_filter(CsvStore::read('payments'), fn($pay) => ($pay['party_type'] ?? '') === 'employee' && (string)($pay['party_id'] ?? '') === $viewId);
                $totPaid = array_sum(array_map(fn($p) => (float)($p['amount'] ?? 0), $ePays));

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Monthly Salary</span><strong>' . h(money((float)($viewRec['salary'] ?? 0))) . '</strong></div><div class="kpi-icon">' . Layout::icon('briefcase', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Salary Paid</span><strong>' . h(money($totPaid)) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Status</span><strong>' . h($viewRec['status'] ?: 'Active') . '</strong></div><div class="kpi-icon">' . Layout::icon('users', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel" style="margin-bottom:18px"><h3>Salary Payment History</h3><div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Note</th><th>Actions</th></tr></thead><tbody>';
                foreach ($ePays as $pay) {
                    $payJson = h(json_encode($pay, JSON_UNESCAPED_UNICODE));
                    echo '<tr><td>' . h($pay['payment_date']) . '</td><td>Salary Paid</td><td><strong>' . h(money($pay['amount'])) . '</strong></td><td>' . h($pay['note']) . '</td>';
                    echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit Salary" onclick=\'openLedgerPaymentEdit(' . $payJson . ', ' . h(json_encode($viewId)) . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this salary payment?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_ledger_payment"><input type="hidden" name="ledger_id" value="' . h($viewId) . '"><input type="hidden" name="payment_id" value="' . h($pay['id']) . '"><button class="btn-icon danger" title="Delete Salary">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                }
                if (empty($ePays)) echo '<tr><td colspan="5" style="text-align:center;color:var(--muted)">No salary payments recorded yet.</td></tr>';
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
                $ts = $transporterStats[$id] ?? ['vehicle_count' => 0, 'trips' => 0, 'rent_total' => 0, 'paid_total' => 0, 'balance' => 0, 'vehicles' => []];
                echo '<div class="entity-stats" style="grid-template-columns:repeat(4,1fr)"><div><span>Vehicles / Trips</span><strong>' . $ts['vehicle_count'] . ' / ' . $ts['trips'] . '</strong></div><div><span>Rent Earned</span><strong>' . h(money($ts['rent_total'])) . '</strong></div><div><span>Paid</span><strong>' . h(money($ts['paid_total'])) . '</strong></div><div><span>Balance Due</span><strong>' . h(money($ts['balance'])) . '</strong></div></div>';
            } elseif ($table === 'employees') {
                echo '<div class="entity-stats" style="grid-template-columns:1fr 1fr"><div><span>Salary</span><strong>' . h(money((float)($r['salary'] ?? 0))) . '</strong></div><div><span>Status</span><strong>' . h($r['status'] ?: 'Active') . '</strong></div></div>';
            }

            $jsonRow = h(json_encode($r, JSON_UNESCAPED_UNICODE));
            echo '<div class="entity-actions">';
            echo '<a href="' . h($slug) . '?view=' . h($id) . '" class="btn-icon" title="View Ledger">' . Layout::icon('eye', 15) . '</a>';
            if ($table === 'suppliers') {
                $supplierBalance = max(0.0, (float)($supplierStats[$id]['balance'] ?? 0));
                $supplierPayJson = h(json_encode([
                    'id' => $id,
                    'name' => $name,
                    'balance' => $supplierBalance,
                ], JSON_UNESCAPED_UNICODE));
                if ($supplierBalance > 0.009) {
                    echo '<button type="button" class="btn-muted" style="padding:5px 10px;font-size:12px" onclick=\'openSupplierPay(' . $supplierPayJson . ')\'>' . Layout::icon('wallet', 14) . ' Make Payment</button>';
                }
            }
            if ($table === 'transporters') {
                $payJson = h(json_encode([
                    'id' => $id,
                    'name' => $name,
                    'balance' => (float)($ts['balance'] ?? 0),
                    'vehicles' => $ts['vehicles'] ?? [],
                ], JSON_UNESCAPED_UNICODE));
                echo '<button type="button" class="btn-muted" style="padding:5px 10px;font-size:12px" onclick=\'openTransportPay(' . $payJson . ')\'>' . Layout::icon('wallet', 14) . ' Pay</button>';
            }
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

    if ($table === 'suppliers') {
        echo '<dialog class="modal" id="supplierPayModal"><div class="modal-head"><h2 id="supplierPayTitle">Make Supplier Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_supplier"><input type="hidden" name="supplier_id" id="supplierPayId">';
        echo '<div class="form-grid"><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="supplierPayAmount" required></label><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label></div>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="supplierPayFull" style="width:auto;margin:0"> Pay in Full</label>';
        echo '<div id="supplierPayWarning" style="display:none;color:#b91c1c;font-size:13px"></div>';
        echo '<label>Note<input type="text" name="note" value="Supplier payment"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
    }

    if ($table === 'transporters') {
        echo '<dialog class="modal" id="transportPayModal"><div class="modal-head"><h2 id="transportPayTitle">Pay Transporter</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="pay_transporter"><input type="hidden" name="id" id="transportPayId">';
        echo '<div class="form-grid"><label>Vehicle<select name="vehicle_id" id="transportPayVehicle" required><option value="">Select Vehicle</option></select></label><label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="transportPayAmount" disabled required></label></div>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="transportPayFull" style="width:auto;margin:0"> Pay in Full</label>';
        echo '<div id="transportPayWarning" style="display:none;color:#b91c1c;font-size:13px"></div>';
        echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><label>Note<input type="text" name="note" value="Transport rent payment"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Payment</button></div></form></dialog>';
    }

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
function openSupplierPay(data) {
  var balance = parseFloat(data.balance || 0) || 0;
  document.getElementById("supplierPayId").value = data.id || "";
  document.getElementById("supplierPayTitle").textContent = "Make Payment to " + (data.name || "Supplier") + " — Balance Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var amount = document.getElementById("supplierPayAmount");
  var payFull = document.getElementById("supplierPayFull");
  var warning = document.getElementById("supplierPayWarning");
  amount.value = "";
  amount.max = balance.toFixed(2);
  amount.setCustomValidity("");
  payFull.checked = false;
  warning.style.display = "none";
  payFull.onchange = function() {
    amount.value = payFull.checked && balance > 0 ? balance.toFixed(2) : "";
    amount.dispatchEvent(new Event("input"));
  };
  amount.oninput = function() {
    var value = parseFloat(amount.value || 0) || 0;
    if (value > balance) {
      amount.setCustomValidity("Payment cannot exceed payable balance of Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2}));
      warning.textContent = "Warning: amount exceeds payable balance by Rs. " + (value - balance).toLocaleString(undefined,{maximumFractionDigits:2});
      warning.style.display = "block";
    } else {
      amount.setCustomValidity("");
      warning.style.display = "none";
    }
  };
  openModal("supplierPayModal");
}
function openTransportPay(data) {
  var balance = parseFloat(data.balance || 0) || 0;
  document.getElementById("transportPayId").value = data.id || "";
  document.getElementById("transportPayTitle").textContent = "Pay " + (data.name || "Transporter") + " — Balance Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2});
  var vehicleSelect = document.getElementById("transportPayVehicle");
  vehicleSelect.innerHTML = "<option value=\"\">Select Vehicle</option>";
  (data.vehicles || []).forEach(function(vehicle) {
    var vBal = parseFloat(vehicle.balance || 0) || 0;
    var option = document.createElement("option");
    option.value = vehicle.id || "";
    option.setAttribute("data-balance", String(vBal));
    option.textContent = (vehicle.registration_number || "No Number") + (vBal > 0.01 ? " — Due: Rs. " + vBal.toLocaleString(undefined, {maximumFractionDigits: 0}) : " — Settled (Rs. 0)");
    if (vBal <= 0.01) option.disabled = true;
    vehicleSelect.appendChild(option);
  });
  var amount = document.getElementById("transportPayAmount");
  var payFull = document.getElementById("transportPayFull");
  amount.value = "";
  amount.disabled = true;
  amount.removeAttribute("max");
  amount.setCustomValidity("");
  if (payFull) payFull.checked = false;
  document.getElementById("transportPayWarning").style.display = "none";
  function updateVehicleSelection() {
    var opt = vehicleSelect.options[vehicleSelect.selectedIndex];
    var targetBal = opt && opt.value ? (parseFloat(opt.getAttribute("data-balance") || 0) || 0) : 0;
    if (!opt || !opt.value || targetBal <= 0) {
      amount.disabled = true;
      amount.value = "";
      amount.removeAttribute("max");
      amount.setCustomValidity("");
      document.getElementById("transportPayWarning").style.display = "none";
      return;
    }
    amount.disabled = false;
    amount.max = targetBal.toFixed(2);
    amount.value = payFull && payFull.checked ? targetBal.toFixed(2) : "";
    amount.dispatchEvent(new Event("input"));
  }
  if (payFull) payFull.onchange = updateVehicleSelection;
  vehicleSelect.onchange = updateVehicleSelection;
  amount.oninput = function() {
    var warning = document.getElementById("transportPayWarning");
    var value = parseFloat(amount.value || 0) || 0;
    var opt = vehicleSelect.options[vehicleSelect.selectedIndex];
    var vehicleBalance = opt && opt.value ? (parseFloat(opt.getAttribute("data-balance") || 0) || 0) : 0;
    if (value > vehicleBalance) {
      amount.setCustomValidity("Payment cannot exceed vehicle Balance Due of Rs. " + vehicleBalance.toLocaleString(undefined,{maximumFractionDigits:2}));
      warning.textContent = "Warning: amount exceeds vehicle Balance Due by Rs. " + (value - vehicleBalance).toLocaleString(undefined,{maximumFractionDigits:2});
      warning.style.display = "block";
    } else {
      amount.setCustomValidity("");
      warning.style.display = "none";
    }
  };
  openModal("transportPayModal");
}
</script>';

    Layout::end();
    return true;
}
