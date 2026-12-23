<?php
declare(strict_types=1);

function handleGanaRoutes(string $route): bool
{
    if ($route === '/gana-purchase') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'create';
            if ($action === 'update') {
                $id = (string)($_POST['id'] ?? '');
                $rec = CsvStore::find('gana_purchases', $id);
                if (!$rec) {
                    setFlash('Gana purchase not found.', 'error');
                    redirect('gana-purchase');
                }
                if (($rec['status'] ?? '') === 'Sold Out') {
                    setFlash('Sold Out Gana purchases cannot be edited.', 'error');
                    redirect('gana-purchase');
                }

                $date = trim((string)($_POST['purchase_date'] ?? $rec['purchase_date']));
                $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
                $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
                if ($transporterId === '' && $vehicleId !== '') {
                    $vRec = CsvStore::find('vehicles', $vehicleId);
                    $transporterId = (string)($vRec['transporter_id'] ?? '');
                }
                $transportRentPerMann = max(0.0, (float)($_POST['transport_rent_per_mann'] ?? 0));
                $transportRentPaid = max(0.0, (float)($_POST['transport_rent_paid'] ?? 0));
                $notes = trim((string)($_POST['notes'] ?? ''));
                $supIds = $_POST['row_supplier_id'] ?? [];
                $manns = $_POST['row_mann'] ?? [];
                $rowKgs = $_POST['row_kg'] ?? [];
                $katotis = $_POST['row_katoti'] ?? [];
                $rates = $_POST['row_rate'] ?? [];
                $paids = $_POST['row_paid'] ?? [];

                $ganaProducts = array_values(array_filter(CsvStore::read('products'), fn($p) => ($p['category'] ?? '') === 'gana'));
                $ganaProdId = (string)($ganaProducts[0]['id'] ?? '3');
                $rows = [];
                $totGross = $totKatoti = $totNet = $totAmt = $totPaid = 0.0;
                foreach ($supIds as $i => $sid) {
                    $sid = trim((string)$sid);
                    $gkg = isset($rowKgs[$i]) ? max(0.0, (float)$rowKgs[$i]) : toKg((float)($manns[$i] ?? 0), 0.0);
                    if ($sid === '' || $gkg <= 0) continue;
                    $kkg = max(0.0, (float)($katotis[$i] ?? 0));
                    $nkg = max(0.0, $gkg - $kkg);
                    $rate = max(0.0, (float)($rates[$i] ?? 0));
                    $amt = round(($nkg / KG_PER_MANN) * $rate, 2);
                    $pd = max(0.0, (float)($paids[$i] ?? 0));
                    $rows[] = [
                        'gana_purchase_id' => $id,
                        'supplier_id' => $sid,
                        'vehicle_id' => $vehicleId,
                        'product_id' => $ganaProdId,
                        'gross_kg' => (string)$gkg,
                        'katoti_kg' => (string)$kkg,
                        'net_kg' => (string)$nkg,
                        'rate_per_mann' => (string)$rate,
                        'amount' => (string)$amt,
                        'paid_amount' => (string)$pd,
                        'remaining_amount' => (string)max(0.0, $amt - $pd),
                        'status' => 'Active',
                    ];
                    $totGross += $gkg;
                    $totKatoti += $kkg;
                    $totNet += $nkg;
                    $totAmt += $amt;
                    $totPaid += $pd;
                }
                if (empty($rows)) {
                    setFlash('Add at least one valid supplier row.', 'error');
                    redirect('gana-purchase');
                }
                $transportRent = round(($totNet / KG_PER_MANN) * $transportRentPerMann, 2);
                if ($totNet > 0 && $transportRent > 0) {
                    $allocatedRent = 0.0;
                    $totAmt = 0.0;
                    foreach ($rows as $index => &$row) {
                        $rentShare = $index === array_key_last($rows)
                            ? round($transportRent - $allocatedRent, 2)
                            : round($transportRent * ((float)$row['net_kg'] / $totNet), 2);
                        $allocatedRent += $rentShare;
                        $payable = max(0.0, round((float)$row['amount'] - $rentShare, 2));
                        $row['amount'] = (string)$payable;
                        $row['remaining_amount'] = (string)max(0.0, round($payable - (float)$row['paid_amount'], 2));
                        $totAmt += $payable;
                    }
                    unset($row);
                }

                CsvStore::update('gana_purchases', $id, [
                    'transporter_id' => $transporterId,
                    'vehicle_id' => $vehicleId,
                    'purchase_date' => $date,
                    'total_gross_kg' => (string)$totGross,
                    'total_katoti_kg' => (string)$totKatoti,
                    'total_net_kg' => (string)$totNet,
                    'total_amount' => (string)$totAmt,
                    'transport_rent_per_mann' => (string)$transportRentPerMann,
                    'transport_rent' => (string)$transportRent,
                    'transport_rent_paid' => (string)$transportRentPaid,
                    'paid_amount' => (string)$totPaid,
                    'notes' => $notes,
                ]);
                CsvStore::deleteWhere('gana_purchase_suppliers', fn($r) => (string)($r['gana_purchase_id'] ?? '') === $id);
                $supMap = Services::indexBy(CsvStore::read('suppliers'));
                foreach ($rows as $r) {
                    CsvStore::insert('gana_purchase_suppliers', $r);
                }
                CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::insert('inventory_movements', [
                    'inventory_type' => 'gana',
                    'product_id' => $ganaProdId,
                    'movement_type' => 'in',
                    'reference_type' => 'gana_purchase',
                    'reference_id' => $id,
                    'kg' => (string)$totNet,
                    'note' => 'Gana Purchase ' . ($rec['invoice_number'] ?? ''),
                    'movement_at' => $date,
                ]);
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::deleteWhere('payments', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                foreach ($rows as $r) {
                    if ((float)$r['paid_amount'] > 0) {
                        CsvStore::insert('cash_transactions', [
                            'date' => $date,
                            'type' => 'out',
                            'amount' => $r['paid_amount'],
                            'account_type' => 'cash',
                            'bank_account_id' => '',
                            'category' => 'Gana Purchase Payment',
                            'party_name' => $supMap[(string)$r['supplier_id']]['name'] ?? 'Supplier',
                            'reference_type' => 'gana_purchase',
                            'reference_id' => $id,
                            'description' => 'Payment for ' . ($rec['invoice_number'] ?? ''),
                            'created_by' => currentUser()['name'] ?? 'Admin',
                        ]);
                    }
                }
                if ($transportRentPaid > 0) {
                    $trRec = $transporterId !== '' ? CsvStore::find('transporters', $transporterId) : null;
                    $vehRec = $vehicleId !== '' ? CsvStore::find('vehicles', $vehicleId) : null;
                    if ($transporterId !== '') {
                        CsvStore::insert('payments', [
                            'party_type' => 'transporter',
                            'party_id' => $transporterId,
                            'direction' => 'out',
                            'amount' => (string)$transportRentPaid,
                            'payment_date' => $date,
                            'reference_type' => 'gana_purchase',
                            'reference_id' => $id,
                            'account_type' => 'cash',
                            'bank_account_id' => '',
                            'note' => 'Advance transport rent for ' . ($rec['invoice_number'] ?? ''),
                        ]);
                    } elseif ($vehicleId !== '') {
                        CsvStore::insert('payments', [
                            'party_type' => 'vehicle',
                            'party_id' => $vehicleId,
                            'direction' => 'out',
                            'amount' => (string)$transportRentPaid,
                            'payment_date' => $date,
                            'reference_type' => 'gana_purchase',
                            'reference_id' => $id,
                            'account_type' => 'cash',
                            'bank_account_id' => '',
                            'note' => 'Advance transport rent for ' . ($rec['invoice_number'] ?? ''),
                        ]);
                    }
                    CsvStore::insert('cash_transactions', [
                        'date' => $date,
                        'type' => 'out',
                        'amount' => (string)$transportRentPaid,
                        'account_type' => 'cash',
                        'bank_account_id' => '',
                        'category' => 'Vehicle / Transport Advance',
                        'party_name' => $trRec['name'] ?? ($vehRec['name'] ?? 'Transporter'),
                        'reference_type' => 'gana_purchase',
                        'reference_id' => $id,
                        'description' => 'Advance transport rent for ' . ($rec['invoice_number'] ?? ''),
                        'created_by' => currentUser()['name'] ?? 'Admin',
                    ]);
                }
                setFlash('Gana purchase updated.');
                redirect('gana-purchase');
            }
            if ($action === 'delete') {
                $id = (string)($_POST['id'] ?? '');
                $blockReason = Services::canDelete('gana_purchases', $id);
                if ($blockReason !== null) {
                    setFlash($blockReason, 'error');
                } elseif (CsvStore::softDelete('gana_purchases', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted Gana purchase')) {
                    CsvStore::deleteWhere('gana_purchase_suppliers', fn($r) => (string)($r['gana_purchase_id'] ?? '') === $id);
                    CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    CsvStore::deleteWhere('payments', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    setFlash('Gana purchase moved to Recycle Bin.');
                }
                redirect('gana-purchase');
            }

            $date = trim((string)($_POST['purchase_date'] ?? date('Y-m-d')));
            $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
            $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
            if ($transporterId === '' && $vehicleId !== '') {
                $vRec = CsvStore::find('vehicles', $vehicleId);
                $transporterId = (string)($vRec['transporter_id'] ?? '');
            }
            $transportRentPerMann = max(0.0, (float)($_POST['transport_rent_per_mann'] ?? 0));
            $transportRentPaid = max(0.0, (float)($_POST['transport_rent_paid'] ?? 0));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $supIds = $_POST['row_supplier_id'] ?? [];
            $manns = $_POST['row_mann'] ?? [];
            $rowKgs = $_POST['row_kg'] ?? [];
            $katotis = $_POST['row_katoti'] ?? [];
            $rates = $_POST['row_rate'] ?? [];
            $paids = $_POST['row_paid'] ?? [];

            $ganaProducts = array_values(array_filter(CsvStore::read('products'), fn($p) => ($p['category'] ?? '') === 'gana'));
            $ganaProdId = $ganaProducts[0]['id'] ?? '3';

            $rows = [];
            $totGross = 0.0;
            $totKatoti = 0.0;
            $totNet = 0.0;
            $totAmt = 0.0;
            $totPaid = 0.0;

            foreach ($supIds as $i => $sid) {
                $sid = trim((string)$sid);
                $gkg = isset($rowKgs[$i]) ? max(0.0, (float)$rowKgs[$i]) : toKg((float)($manns[$i] ?? 0), 0.0);
                if ($sid === '' || $gkg <= 0) continue;
                $kkg = max(0.0, (float)($katotis[$i] ?? 0));
                $nkg = max(0.0, $gkg - $kkg);
                $rate = max(0.0, (float)($rates[$i] ?? 0));
                $amt = round(($nkg / KG_PER_MANN) * $rate, 2);
                $pd = max(0.0, (float)($paids[$i] ?? 0));
                $rows[] = [
                    'supplier_id' => $sid,
                    'vehicle_id' => $vehicleId,
                    'product_id' => (string)$ganaProdId,
                    'gross_kg' => (string)$gkg,
                    'katoti_kg' => (string)$kkg,
                    'net_kg' => (string)$nkg,
                    'rate_per_mann' => (string)$rate,
                    'amount' => (string)$amt,
                    'paid_amount' => (string)$pd,
                    'remaining_amount' => (string)max(0.0, $amt - $pd),
                    'status' => 'Active',
                ];
                $totGross += $gkg;
                $totKatoti += $kkg;
                $totNet += $nkg;
                $totAmt += $amt;
                $totPaid += $pd;
            }

            if (empty($rows)) {
                setFlash('Add at least one valid supplier row.', 'error');
                redirect('gana-purchase');
            }
            $transportRent = round(($totNet / KG_PER_MANN) * $transportRentPerMann, 2);
            if ($totNet > 0 && $transportRent > 0) {
                $allocatedRent = 0.0;
                $totAmt = 0.0;
                foreach ($rows as $index => &$row) {
                    $rentShare = $index === array_key_last($rows)
                        ? round($transportRent - $allocatedRent, 2)
                        : round($transportRent * ((float)$row['net_kg'] / $totNet), 2);
                    $allocatedRent += $rentShare;
                    $payable = max(0.0, round((float)$row['amount'] - $rentShare, 2));
                    $row['amount'] = (string)$payable;
                    $row['remaining_amount'] = (string)max(0.0, round($payable - (float)$row['paid_amount'], 2));
                    $totAmt += $payable;
                }
                unset($row);
            }

            $existing = CsvStore::read('gana_purchases');
            $invNum = 'GAN-PUR-' . str_pad((string)CsvStore::nextId($existing), 6, '0', STR_PAD_LEFT);
            $gp = CsvStore::insert('gana_purchases', [
                'invoice_number' => $invNum,
                'transporter_id' => $transporterId,
                'vehicle_id' => $vehicleId,
                'purchase_date' => $date,
                'total_gross_kg' => (string)$totGross,
                'total_katoti_kg' => (string)$totKatoti,
                'total_net_kg' => (string)$totNet,
                'total_amount' => (string)$totAmt,
                'transport_rent_per_mann' => (string)$transportRentPerMann,
                'transport_rent' => (string)$transportRent,
                'transport_rent_paid' => (string)$transportRentPaid,
                'paid_amount' => (string)$totPaid,
                'status' => 'Active',
                'notes' => $notes,
            ]);

            $supMap = Services::indexBy(CsvStore::read('suppliers'));
            foreach ($rows as $r) {
                $r['gana_purchase_id'] = $gp['id'];
                CsvStore::insert('gana_purchase_suppliers', $r);
                if ((float)$r['paid_amount'] > 0) {
                    CsvStore::insert('cash_transactions', [
                        'date' => $date,
                        'type' => 'out',
                        'amount' => $r['paid_amount'],
                        'account_type' => 'cash',
                        'bank_account_id' => '',
                        'category' => 'Gana Purchase Payment',
                        'party_name' => $supMap[(string)$r['supplier_id']]['name'] ?? 'Supplier',
                        'reference_type' => 'gana_purchase',
                        'reference_id' => $gp['id'],
                        'description' => 'Payment for ' . $invNum,
                        'created_by' => currentUser()['name'] ?? 'Admin',
                    ]);
                }
            }
            if ($transportRentPaid > 0) {
                $trRec = $transporterId !== '' ? CsvStore::find('transporters', $transporterId) : null;
                $vehRec = $vehicleId !== '' ? CsvStore::find('vehicles', $vehicleId) : null;
                if ($transporterId !== '') {
                    CsvStore::insert('payments', [
                        'party_type' => 'transporter',
                        'party_id' => $transporterId,
                        'direction' => 'out',
                        'amount' => (string)$transportRentPaid,
                        'payment_date' => $date,
                        'reference_type' => 'gana_purchase',
                        'reference_id' => $gp['id'],
                        'account_type' => 'cash',
                        'bank_account_id' => '',
                        'note' => 'Advance transport rent for ' . $invNum,
                    ]);
                } elseif ($vehicleId !== '') {
                    CsvStore::insert('payments', [
                        'party_type' => 'vehicle',
                        'party_id' => $vehicleId,
                        'direction' => 'out',
                        'amount' => (string)$transportRentPaid,
                        'payment_date' => $date,
                        'reference_type' => 'gana_purchase',
                        'reference_id' => $gp['id'],
                        'account_type' => 'cash',
                        'bank_account_id' => '',
                        'note' => 'Advance transport rent for ' . $invNum,
                    ]);
                }
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => 'out',
                    'amount' => (string)$transportRentPaid,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Vehicle / Transport Advance',
                    'party_name' => $trRec['name'] ?? ($vehRec['name'] ?? 'Transporter'),
                    'reference_type' => 'gana_purchase',
                    'reference_id' => $gp['id'],
                    'description' => 'Advance transport rent for ' . $invNum,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
            }
            CsvStore::insert('inventory_movements', [
                'inventory_type' => 'gana',
                'product_id' => (string)$ganaProdId,
                'movement_type' => 'in',
                'reference_type' => 'gana_purchase',
                'reference_id' => $gp['id'],
                'kg' => (string)$totNet,
                'note' => 'Gana Purchase ' . $invNum,
                'movement_at' => $date,
            ]);
            setFlash('Gana Purchase ' . $invNum . ' created.');
            redirect('gana-purchase');
        }

        Services::migrateLegacyVehicles();
        $range = periodRange();
        $suppliers = Services::indexBy(array_values(array_filter(
            CsvStore::read('suppliers'),
            fn($row) => (($row['party_type'] ?? '') === '' || ($row['party_type'] ?? '') === 'supplier')
        )));
        $transporters = Services::indexBy(CsvStore::read('transporters'));
        $vehicles = Services::indexBy(CsvStore::read('vehicles'));
        $all = CsvStore::read('gana_purchases');
        $allGanaSupplierRows = CsvStore::read('gana_purchase_suppliers');
        $list = array_values(array_filter($all, fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range)));
        $totKg = array_sum(array_map(fn($r) => (float)($r['total_net_kg'] ?? 0), $list));
        $totAmt = array_sum(array_map(fn($r) => (float)($r['total_amount'] ?? 0), $list));
        $totPaid = array_sum(array_map(fn($r) => (float)($r['paid_amount'] ?? 0), $list));

        Layout::start(storeLabel('Gana Special Purchase', 'Cotton Special Purchase'), '/gana-purchase');
        echo Layout::pageHeader(
            storeLabel('Gana Special Purchase', 'Cotton Special Purchase'),
            storeLabel(
                'Buy gana from multiple suppliers in one composite invoice',
                'Buy cotton (phutti) from multiple suppliers in one composite invoice'
            ),
            '<button type="button" class="btn-primary" onclick="openModal(\'ganaPurModal\')">' . Layout::icon('plus', 16) . ' ' . storeLabel('New Gana Purchase', 'New Cotton Purchase') . '</button>'
        );
        echo Layout::periodBar('/gana-purchase', $range);

        echo '<div class="kpi-grid">';
        echo '<div class="kpi-card"><div><span>Invoices</span><strong>' . count($list) . '</strong></div><div class="kpi-icon">' . Layout::icon('wheat', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Total Quantity</span><strong>' . h(formatMannKg($totKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Supplier Bills</span><strong>' . h(money($totAmt)) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Payments</span><strong>' . h(money($totPaid)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
        echo '</div>';

        echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search invoice..." oninput="filterCurrentPage(this.value)"></div>';
        if (empty($list)) {
            echo '<div class="empty-state">No Gana purchases recorded yet.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Vehicle</th><th>Net Quantity</th><th>Total Bill</th><th>Paid</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            foreach (array_reverse($list) as $r) {
                $vehRow = $vehicles[(string)($r['vehicle_id'] ?? '')] ?? null;
                $trId = (string)($r['transporter_id'] ?? ($vehRow['transporter_id'] ?? ''));
                $trName = $transporters[$trId]['name'] ?? '';
                $veh = ($trName !== '' ? $trName . ' — ' : '') . ($vehRow['name'] ?? '—');
                $soldOut = ($r['status'] ?? '') === 'Sold Out';
                echo '<tr data-search-item><td><strong>' . h($r['invoice_number']) . '</strong></td><td>' . h($r['purchase_date']) . '</td><td>' . h($veh) . '</td><td>' . h(formatMannKg((float)$r['total_net_kg'])) . '</td><td>' . h(money($r['total_amount'])) . '</td><td>' . h(money($r['paid_amount'])) . '</td><td><span class="badge ' . ($soldOut ? 'gray' : 'green') . '">' . h($r['status'] ?: 'Active') . '</span></td>';
                echo '<td>';
                if (!$soldOut) {
                    $purchaseSupplierRows = array_values(array_filter(
                        $allGanaSupplierRows,
                        fn($row) => (string)($row['gana_purchase_id'] ?? '') === (string)$r['id']
                    ));
                    $editJson = h(json_encode(['purchase' => $r, 'rows' => $purchaseSupplierRows], JSON_UNESCAPED_UNICODE));
                    echo '<button type="button" class="btn-icon" title="Edit" onclick=\'openGanaPurEdit(' . $editJson . ')\'>' . Layout::icon('edit', 14) . '</button>';
                    echo '<form method="post" data-confirm="Delete this Gana purchase?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form>';
                } else {
                    echo '<span style="font-size:12px;color:var(--muted)">Locked</span>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }

        // Modal
        $supOpts = '';
        foreach ($suppliers as $s) {
            $supOpts .= '<option value="' . h($s['id']) . '">' . h($s['name']) . '</option>';
        }
        echo '<dialog class="modal wide" id="ganaPurModal"><div class="modal-head"><h2>New Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="create">';
        echo '<div class="form-grid-3"><label>Date<input type="date" name="purchase_date" value="' . h(date('Y-m-d')) . '" required></label><label>Transporter<select name="transporter_id" id="gpCreateTransporter" onchange="filterGanaVehicles(this.value, \'gpCreateVehicle\')"><option value="">Select Transporter</option>';
        foreach ($transporters as $t) echo '<option value="' . h($t['id']) . '">' . h($t['name']) . '</option>';
        echo '</select></label><label>Vehicle<select name="vehicle_id" id="gpCreateVehicle"><option value="">Select Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '" data-transporter="' . h($v['transporter_id'] ?? '') . '">' . h($v['name']) . ($v['registration_number'] ? ' (' . h($v['registration_number']) . ')' : '') . '</option>';
        echo '</select></label></div><div class="form-grid"><label>Transport Rent (Per Mann)<input type="number" step="0.01" name="transport_rent_per_mann" id="ganaCreateTransport" value="0" oninput="updateGanaSummaries(\'ganaSupRows\')"></label><label>Transport Rent Paid (Rs.)<input type="number" step="0.01" name="transport_rent_paid" id="ganaCreateTransportPaid" value="0" oninput="updateGanaSummaries(\'ganaSupRows\')"></label></div>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Supplier Rows</strong><button type="button" class="btn-muted" onclick="addGanaSupRow()">+ Add Supplier</button></div>';
        echo '<div id="ganaSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaCreateGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Gana Purchase</button></div></form></dialog>';
        echo '<dialog class="modal wide" id="ganaPurEditModal"><div class="modal-head"><h2 id="ganaPurEditTitle">Edit Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="gpe_id">';
        echo '<div class="form-grid-3"><label>Date<input type="date" name="purchase_date" id="gpe_purchase_date" required></label><label>Transporter<select name="transporter_id" id="gpe_transporter_id" onchange="filterGanaVehicles(this.value, \'gpe_vehicle_id\')"><option value="">Select Transporter</option>';
        foreach ($transporters as $t) echo '<option value="' . h($t['id']) . '">' . h($t['name']) . '</option>';
        echo '</select></label><label>Vehicle<select name="vehicle_id" id="gpe_vehicle_id"><option value="">Select Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '" data-transporter="' . h($v['transporter_id'] ?? '') . '">' . h($v['name']) . ($v['registration_number'] ? ' (' . h($v['registration_number']) . ')' : '') . '</option>';
        echo '</select></label></div><div class="form-grid"><label>Transport Rent (Per Mann)<input type="number" step="0.01" name="transport_rent_per_mann" id="gpe_transport_rent" value="0" oninput="updateGanaSummaries(\'ganaEditSupRows\')"></label><label>Transport Rent Paid (Rs.)<input type="number" step="0.01" name="transport_rent_paid" id="gpe_transport_rent_paid" value="0" oninput="updateGanaSummaries(\'ganaEditSupRows\')"></label></div>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Supplier Rows</strong><button type="button" class="btn-muted" onclick="addGanaEditSupRow()">+ Add Supplier</button></div>';
        echo '<div id="ganaEditSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaEditGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes" id="gpe_notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Update Gana Purchase</button></div></form></dialog>';
        echo '<script>
var ganaSupOpts = ' . json_encode($supOpts) . ';
function addGanaSupRow() {
  var d = document.createElement("div");
  d.style.cssText = "display:grid;grid-template-columns:1.6fr 0.8fr 0.8fr 0.8fr 1fr 1fr auto;gap:8px;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  d.innerHTML = `<label>Supplier<select name="row_supplier_id[]">` + ganaSupOpts + `</select></label>` +
    `<label>Mann<input type="number" step="0.01" name="row_mann[]" value="0" oninput=\'syncGanaMann(this);updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>KG<input type="number" step="0.01" name="row_kg[]" value="0" oninput=\'syncGanaKg(this);updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Katoti(kg)<input type="number" step="0.01" name="row_katoti[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Rate/Mann<input type="number" step="0.01" name="row_rate[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Paid<input type="number" step="0.01" name="row_paid[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<button type="button" class="btn-icon danger" onclick=\'this.parentElement.remove();updateGanaSummaries("ganaSupRows")\'>×</button>` +
    `<div class="gana-row-summary" style="grid-column:1/-1;color:var(--muted);font-size:12px"></div>`;
  document.getElementById("ganaSupRows").appendChild(d);
  updateGanaSummaries("ganaSupRows");
}
function syncGanaMann(inp) {
  var row = inp.closest("div");
  var m = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="row_kg[]"]\').value = +(m * 40).toFixed(2);
}
function syncGanaKg(inp) {
  var row = inp.closest("div");
  var kg = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="row_mann[]"]\').value = +(kg / 40).toFixed(2);
}
function updateGanaSummaries(containerId) {
  var container = document.getElementById(containerId);
  if (!container) return;
  var rows = Array.prototype.slice.call(container.children);
  var isEdit = containerId === "ganaEditSupRows";
  var transportInput = document.getElementById(isEdit ? "gpe_transport_rent" : "ganaCreateTransport");
  var transportPaidInput = document.getElementById(isEdit ? "gpe_transport_rent_paid" : "ganaCreateTransportPaid");
  var rentPerMann = parseFloat(transportInput ? transportInput.value : 0) || 0;
  var transportPaid = parseFloat(transportPaidInput ? transportPaidInput.value : 0) || 0;
  var totalNet = 0;
  rows.forEach(function(row) {
    var kgInput = row.querySelector(\'input[name="row_kg[]"]\');
    var katotiInput = row.querySelector(\'input[name="row_katoti[]"]\');
    var gross = parseFloat(kgInput ? kgInput.value : 0) || 0;
    var katoti = parseFloat(katotiInput ? katotiInput.value : 0) || 0;
    totalNet += Math.max(0, gross - katoti);
  });
  var transport = (totalNet / 40) * rentPerMann;

  var totalBill = 0, totalPayable = 0, totalPaid = 0;
  rows.forEach(function(row) {
    var kgEl = row.querySelector("[name=\"row_kg[]\"]");
    var katotiEl = row.querySelector("[name=\"row_katoti[]\"]");
    var rateEl = row.querySelector("[name=\"row_rate[]\"]");
    var paidEl = row.querySelector("[name=\"row_paid[]\"]");
    var gross = parseFloat(kgEl ? kgEl.value : 0) || 0;
    var katoti = parseFloat(katotiEl ? katotiEl.value : 0) || 0;
    var rate = parseFloat(rateEl ? rateEl.value : 0) || 0;
    var paid = parseFloat(paidEl ? paidEl.value : 0) || 0;
    var net = Math.max(0, gross - katoti);
    var bill = net / 40 * rate;
    var rentShare = (net / 40) * rentPerMann;
    var payable = Math.max(0, bill - rentShare);
    var balance = Math.max(0, payable - paid);
    totalBill += bill;
    totalPayable += payable;
    totalPaid += paid;
    var summary = row.querySelector(".gana-row-summary");
    if (summary) {
      summary.innerHTML = "Gross: " + gross.toFixed(2) + " KG &nbsp; | &nbsp; Katoti: " + katoti.toFixed(2) + " KG &nbsp; | &nbsp; Net: " + net.toFixed(2) + " KG &nbsp; | &nbsp; Bill: Rs. " + bill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport: Rs. " + rentShare.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; <strong>Payable: Rs. " + payable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Balance: Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2});
    }
  });
  var grand = document.getElementById(isEdit ? "ganaEditGrandSummary" : "ganaCreateGrandSummary");
  if (grand) {
    var transportBal = Math.max(0, transport - transportPaid);
    grand.innerHTML = "<strong>Overall Net: " + totalNet.toFixed(2) + " KG (" + (totalNet/40).toFixed(2) + " Mann)</strong> &nbsp; | &nbsp; Supplier Bills: Rs. " + totalBill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport Rent: Rs. " + transport.toLocaleString(undefined,{maximumFractionDigits:2}) + " (Paid: Rs. " + transportPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + ", Bal: Rs. " + transportBal.toLocaleString(undefined,{maximumFractionDigits:2}) + ") &nbsp; | &nbsp; <strong>Total Payable: Rs. " + totalPayable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Paid: Rs. " + totalPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Balance: Rs. " + Math.max(0,totalPayable-totalPaid).toLocaleString(undefined,{maximumFractionDigits:2});
  }
}
function addGanaEditSupRow(data) {
  data = data || {};
  var d = document.createElement("div");
  d.style.cssText = "display:grid;grid-template-columns:1.6fr 0.8fr 0.8fr 0.8fr 1fr 1fr auto;gap:8px;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  d.innerHTML = `<label>Supplier<select name="row_supplier_id[]">` + ganaSupOpts + `</select></label>` +
    `<label>Mann<input type="number" step="0.01" name="row_mann[]" value="0" oninput=\'syncGanaEditMann(this);updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>KG<input type="number" step="0.01" name="row_kg[]" value="0" oninput=\'syncGanaEditKg(this);updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Katoti(kg)<input type="number" step="0.01" name="row_katoti[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Rate/Mann<input type="number" step="0.01" name="row_rate[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Paid<input type="number" step="0.01" name="row_paid[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<button type="button" class="btn-icon danger" onclick=\'this.parentElement.remove();updateGanaSummaries("ganaEditSupRows")\'>×</button>` +
    `<div class="gana-row-summary" style="grid-column:1/-1;color:var(--muted);font-size:12px"></div>`;
  document.getElementById("ganaEditSupRows").appendChild(d);
  d.querySelector(\'select[name="row_supplier_id[]"]\').value = data.supplier_id || "";
  d.querySelector(\'input[name="row_kg[]"]\').value = data.gross_kg || "0";
  d.querySelector(\'input[name="row_mann[]"]\').value = +((parseFloat(d.querySelector(\'input[name="row_kg[]"]\').value) || 0) / 40).toFixed(2);
  d.querySelector(\'input[name="row_katoti[]"]\').value = data.katoti_kg || "0";
  d.querySelector(\'input[name="row_rate[]"]\').value = data.rate_per_mann || "0";
  d.querySelector(\'input[name="row_paid[]"]\').value = data.paid_amount || "0";
  updateGanaSummaries("ganaEditSupRows");
}
function syncGanaEditMann(inp) {
  var row = inp.closest("div");
  row.querySelector(\'input[name="row_kg[]"]\').value = +( (parseFloat(inp.value) || 0) * 40).toFixed(2);
}
function syncGanaEditKg(inp) {
  var row = inp.closest("div");
  row.querySelector(\'input[name="row_mann[]"]\').value = +( (parseFloat(inp.value) || 0) / 40).toFixed(2);
}
function filterGanaVehicles(tid, selectId) {
  var sel = document.getElementById(selectId);
  if (!sel) return;
  Array.prototype.slice.call(sel.options).forEach(function(opt) {
    if (!opt.value) { opt.hidden = false; return; }
    var ot = opt.getAttribute("data-transporter") || "";
    opt.hidden = tid !== "" && ot !== tid;
  });
  if (sel.selectedOptions.length && sel.selectedOptions[0].hidden) sel.value = "";
}
function openGanaPurEdit(data) {
  var p = data.purchase || {};
  document.getElementById("ganaPurEditTitle").textContent = "Edit " + (p.invoice_number || "Gana Purchase");
  document.getElementById("gpe_id").value = p.id || "";
  document.getElementById("gpe_purchase_date").value = p.purchase_date || "";
  var tid = p.transporter_id || "";
  if (!tid && p.vehicle_id) {
    var vOpt = document.querySelector(\'#gpe_vehicle_id option[value="\' + p.vehicle_id + \'"]\');
    if (vOpt) tid = vOpt.getAttribute("data-transporter") || "";
  }
  document.getElementById("gpe_transporter_id").value = tid;
  filterGanaVehicles(tid, "gpe_vehicle_id");
  document.getElementById("gpe_vehicle_id").value = p.vehicle_id || "";
  var perMann = p.transport_rent_per_mann;
  if ((perMann === undefined || perMann === "") && parseFloat(p.total_net_kg || 0) > 0 && parseFloat(p.transport_rent || 0) > 0) {
    perMann = +((parseFloat(p.transport_rent) / (parseFloat(p.total_net_kg) / 40)).toFixed(2));
  }
  document.getElementById("gpe_transport_rent").value = perMann || "0";
  document.getElementById("gpe_transport_rent_paid").value = p.transport_rent_paid || "0";
  document.getElementById("gpe_notes").value = p.notes || "";
  document.getElementById("ganaEditSupRows").innerHTML = "";
  (data.rows || []).forEach(function(row) { addGanaEditSupRow(row); });
  updateGanaSummaries("ganaEditSupRows");
  openModal("ganaPurEditModal");
}
addGanaSupRow();
</script>';
        Layout::end();
        return true;
    }

    return false;
}
