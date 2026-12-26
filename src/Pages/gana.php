<?php
declare(strict_types=1);

// Gana/Cotton route module - loaded by index.php.

function syncGanaMillEntries(array $purchase, array $supplierRows): void
{
    $purchaseId = (string)($purchase['id'] ?? '');
    $oldEntries = array_values(array_filter(
        CsvStore::read('gana_mill_entries'),
        fn($entry) => (string)($entry['gana_purchase_id'] ?? '') === $purchaseId
    ));
    $receivedBySupplier = [];
    foreach ($oldEntries as $entry) {
        $supplierId = (string)($entry['supplier_id'] ?? '');
        $receivedBySupplier[$supplierId] = (float)($entry['received_amount'] ?? 0);
    }

    foreach ($oldEntries as $entry) {
        $entryId = (string)($entry['id'] ?? '');
        if ($entryId !== '') {
            CsvStore::deleteWhere('cash_transactions', fn($row) => ($row['reference_type'] ?? '') === 'gana_mill_entry' && (string)($row['reference_id'] ?? '') === $entryId);
        }
    }
    CsvStore::deleteWhere('gana_mill_entries', fn($entry) => (string)($entry['gana_purchase_id'] ?? '') === $purchaseId);

    $totalNet = (float)($purchase['total_net_kg'] ?? 0);
    $transportRent = (float)($purchase['transport_rent'] ?? 0);
    $transportRentPaid = (float)($purchase['transport_rent_paid'] ?? 0);
    $transportAllocated = 0.0;
    $transportPaidAllocated = 0.0;
    $transporters = Services::indexBy(CsvStore::read('transporters'));
    $transporterId = (string)($purchase['transporter_id'] ?? '');
    $allocatedRows = array_values($supplierRows);
    foreach ($allocatedRows as $index => $row) {
        $millRate = (float)($row['mill_rate_per_mann'] ?? 0);
        $netKg = (float)($row['net_kg'] ?? 0);
        $supplierRate = (float)($row['rate_per_mann'] ?? 0);
        $transportShare = $index === array_key_last($allocatedRows)
            ? round($transportRent - $transportAllocated, 2)
            : round($totalNet > 0 ? $transportRent * ($netKg / $totalNet) : 0.0, 2);
        $transportAllocated += $transportShare;
        $transportPaidShare = $index === array_key_last($allocatedRows)
            ? round($transportRentPaid - $transportPaidAllocated, 2)
            : round($totalNet > 0 ? $transportRentPaid * ($netKg / $totalNet) : 0.0, 2);
        $transportPaidAllocated += $transportPaidShare;
        $transportRemainingShare = max(0.0, round($transportShare - $transportPaidShare, 2));
        $purchaseAmount = round(($netKg / KG_PER_MANN) * $supplierRate, 2);
        $millAmount = round(($netKg / KG_PER_MANN) * $millRate, 2);
        $supplierId = (string)($row['supplier_id'] ?? '');
        $received = $receivedBySupplier[$supplierId] ?? 0.0;
        $entry = CsvStore::insert('gana_mill_entries', [
            'gana_purchase_id' => $purchaseId,
            'gana_purchase_supplier_id' => (string)($row['id'] ?? ''),
            'supplier_id' => $supplierId,
            'transporter_id' => $transporterId,
            'vehicle_id' => (string)($row['vehicle_id'] ?? ($purchase['vehicle_id'] ?? '')),
            'sale_date' => (string)($purchase['purchase_date'] ?? date('Y-m-d')),
            'gross_kg' => (string)($row['gross_kg'] ?? 0),
            'katoti_kg' => (string)($row['katoti_kg'] ?? 0),
            'net_kg' => (string)$netKg,
            'purchase_rate_per_mann' => (string)$supplierRate,
            'mill_rate_per_mann' => (string)$millRate,
            'purchase_amount' => (string)$purchaseAmount,
            'mill_amount' => (string)$millAmount,
            'transport_rent_share' => (string)$transportShare,
            'transport_rent_paid_share' => (string)$transportPaidShare,
            'transport_rent_remaining_share' => (string)$transportRemainingShare,
            'profit_amount' => (string)round($millAmount - $purchaseAmount - $transportShare, 2),
            'received_amount' => (string)$received,
            'status' => $received > 0 ? 'Received' : 'Pending',
            'notes' => '',
        ]);
        if ($received > 0) {
            CsvStore::insert('cash_transactions', [
                'date' => (string)($purchase['purchase_date'] ?? date('Y-m-d')),
                'type' => 'in',
                'amount' => (string)$received,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Gana Mill Receipt',
                'party_name' => 'Mill',
                'reference_type' => 'gana_mill_entry',
                'reference_id' => (string)$entry['id'],
                'description' => 'Mill receipt for Gana purchase',
                'created_by' => currentUser()['name'] ?? 'Admin',
            ]);
        }
    }
}

function handleGanaRoutes(string $route): bool
{
    if ($route === '/gana-sale') {
        Services::syncGanaTransportPaymentLinks();
        $backfillPurchases = CsvStore::read('gana_purchases');
        $backfillSupplierRows = CsvStore::read('gana_purchase_suppliers');
        foreach ($backfillPurchases as $backfillPurchase) {
            $purchaseId = (string)($backfillPurchase['id'] ?? '');
            $rows = array_values(array_filter(
                $backfillSupplierRows,
                fn($row) => (string)($row['gana_purchase_id'] ?? '') === $purchaseId
            ));
            if (!empty($rows)) {
                syncGanaMillEntries($backfillPurchase, $rows);
            }
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'update_entry';
            $id = trim((string)($_POST['id'] ?? ''));
            $entry = CsvStore::find('gana_mill_entries', $id);
            if (!$entry) {
                setFlash('Mill entry not found.', 'error');
                redirect('gana-sale');
            }
            if ($action === 'delete') {
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_mill_entry' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::softDelete('gana_mill_entries', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted mill entry');
                setFlash('Mill entry moved to Recycle Bin.');
                redirect('gana-sale');
            }
            $millRate = max(0.0, (float)($_POST['mill_rate_per_mann'] ?? 0));
            $received = max(0.0, (float)($_POST['received_amount'] ?? 0));
            $netKg = (float)($entry['net_kg'] ?? 0);
            $purchaseAmount = (float)($entry['purchase_amount'] ?? 0);
            $transportShare = (float)($entry['transport_rent_share'] ?? 0);
            $millAmount = round(($netKg / KG_PER_MANN) * $millRate, 2);
            $profit = round($millAmount - $purchaseAmount - $transportShare, 2);
            CsvStore::update('gana_mill_entries', $id, [
                'sale_date' => trim((string)($_POST['sale_date'] ?? ($entry['sale_date'] ?? date('Y-m-d')))),
                'mill_rate_per_mann' => (string)$millRate,
                'mill_amount' => (string)$millAmount,
                'received_amount' => (string)$received,
                'profit_amount' => (string)$profit,
                'status' => $received > 0 ? 'Received' : 'Pending',
                'notes' => trim((string)($_POST['notes'] ?? ($entry['notes'] ?? ''))),
            ]);
            CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_mill_entry' && (string)($r['reference_id'] ?? '') === $id);
            if ($received > 0) {
                CsvStore::insert('cash_transactions', [
                    'date' => trim((string)($_POST['sale_date'] ?? ($entry['sale_date'] ?? date('Y-m-d')))),
                    'type' => 'in',
                    'amount' => (string)$received,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Gana Mill Receipt',
                    'party_name' => 'Mill',
                    'reference_type' => 'gana_mill_entry',
                    'reference_id' => $id,
                    'description' => 'Mill receipt for Gana purchase',
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
            }
            setFlash('Mill entry updated.');
            redirect('gana-sale');
        }

        $range = periodRange();
        $allEntries = CsvStore::read('gana_mill_entries');
        $transporters = Services::indexBy(CsvStore::read('transporters'));
        $vehicles = Services::indexBy(CsvStore::read('vehicles'));

        $entries = array_values(array_filter($allEntries, fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range)));
        $totalKg = array_sum(array_map(fn($r) => (float)($r['net_kg'] ?? 0), $entries));
        $totalPurchase = array_sum(array_map(fn($r) => (float)($r['purchase_amount'] ?? 0), $entries));
        $totalMill = array_sum(array_map(fn($r) => (float)($r['mill_amount'] ?? 0), $entries));
        $totalTransport = array_sum(array_map(fn($r) => (float)($r['transport_rent_share'] ?? 0), $entries));
        $totalReceived = array_sum(array_map(fn($r) => (float)($r['received_amount'] ?? 0), $entries));
        $totalProfit = array_sum(array_map(fn($r) => (float)($r['profit_amount'] ?? 0), $entries));

        Layout::start(storeLabel('Gana Mill', 'Cotton Mill'), '/gana-sale');
        echo Layout::pageHeader(
            storeLabel('Gana Mill', 'Cotton Mill'),
            storeLabel('Transporter and vehicle transport account', 'Transporter and vehicle transport account'),
            '<button type="button" class="btn-muted no-print" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print / PDF</button>'
        );
        echo Layout::periodBar('/gana-sale', $range);
        echo '<div class="kpi-grid">';
        echo '<a class="kpi-card clickable" href="gana-inventory"><div><span>Net Weight</span><strong>' . h(formatMannKg($totalKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="vehicles"><div><span>Transport Rent</span><strong>' . h(money(array_sum(array_map(fn($r) => (float)($r['transport_rent_share'] ?? 0), $entries)))) . '</strong></div><div class="kpi-icon">' . Layout::icon('truck', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="cash-flow"><div><span>Transport Paid</span><strong>' . h(money(array_sum(array_map(fn($r) => (float)($r['transport_rent_paid_share'] ?? 0), $entries)))) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-up-right', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="vehicles"><div><span>Transport Remaining</span><strong>' . h(money(array_sum(array_map(fn($r) => (float)($r['transport_rent_remaining_share'] ?? 0), $entries)))) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></a>';
        echo '</div>';
        if (empty($entries)) {
            echo '<div class="empty-state">No transport entries yet. Transport entries are added from Gana purchases.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Transporter Name</th><th>Vehicle Number</th><th>Weight (KG)</th><th>Katoti (KG)</th><th>Total Bill</th><th>Transport Paid</th><th>Transport Remaining</th><th>Status</th></tr></thead><tbody>';
            foreach (array_reverse($entries) as $entry) {
                $transporterId = (string)($entry['transporter_id'] ?? '');
                $vehicleId = (string)($entry['vehicle_id'] ?? '');
                $transportName = $transporters[$transporterId]['name'] ?? '';
                $vehicleName = $vehicles[$vehicleId]['name'] ?? '';
                $vehicleNumber = trim((string)($vehicles[$vehicleId]['registration_number'] ?? $vehicleName));
                $paidShare = (float)($entry['transport_rent_paid_share'] ?? 0);
                $remainingShare = (float)($entry['transport_rent_remaining_share'] ?? 0);
                echo '<tr><td><strong>' . h($transportName !== '' ? $transportName : '—') . '</strong></td><td>' . h($vehicleNumber !== '' ? $vehicleNumber : '—') . '</td><td>' . h(number_format((float)$entry['net_kg'], 2) . ' KG') . '</td><td>' . h(number_format((float)$entry['katoti_kg'], 2) . ' KG') . '</td><td>' . h(money((float)$entry['mill_amount'])) . '</td><td>' . h(money($paidShare)) . '</td><td><strong>' . h(money($remainingShare)) . '</strong></td>';
                echo '<td><span class="badge ' . ($remainingShare > 0 ? 'amber' : 'green') . '">' . ($remainingShare > 0 ? 'Balance Due' : 'Settled') . '</span></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '<dialog class="modal" id="millEntryModal"><div class="modal-head"><h2>Edit Mill Entry</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update_entry"><input type="hidden" name="id" id="millEntryId">';
        echo '<div class="form-grid"><label>Date<input type="date" name="sale_date" id="millEntryDate" required></label><label>Rate/Mann (Mill)<input type="number" step="0.01" name="mill_rate_per_mann" id="millEntryRate" required></label></div>';
        echo '<label>Received Amount (Rs.)<input type="number" step="0.01" name="received_amount" id="millEntryReceived" value="0"></label>';
        echo '<label>Notes<input type="text" name="notes" id="millEntryNotes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Mill Entry</button></div></form></dialog>';
        echo '<script>function openMillEntryEdit(entry){document.getElementById("millEntryId").value=entry.id||"";document.getElementById("millEntryDate").value=entry.sale_date||"";document.getElementById("millEntryRate").value=entry.mill_rate_per_mann||"0";document.getElementById("millEntryReceived").value=entry.received_amount||"0";document.getElementById("millEntryNotes").value=entry.notes||"";openModal("millEntryModal");}</script>';
        echo Layout::printFooter();
        Layout::end();
        return true;
    }

    if ($route === '/gana-purchase') {
        Services::syncGanaTransportPaymentLinks();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'create';
            if ($action === 'add_supplier_inline') {
                header('Content-Type: application/json; charset=utf-8');
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'message' => 'Supplier name is required.']);
                    exit;
                }
                foreach (CsvStore::read('suppliers') as $supplier) {
                    if (strcasecmp(trim((string)($supplier['name'] ?? '')), $name) === 0) {
                        http_response_code(422);
                        echo json_encode(['ok' => false, 'message' => 'A supplier with this name already exists.']);
                        exit;
                    }
                }
                $supplier = CsvStore::insert('suppliers', [
                    'party_type' => 'supplier',
                    'name' => $name,
                    'phone' => trim((string)($_POST['phone'] ?? '')),
                    'address' => trim((string)($_POST['address'] ?? '')),
                    'opening_balance' => trim((string)($_POST['opening_balance'] ?? '0')),
                    'notes' => '',
                ]);
                echo json_encode([
                    'ok' => true,
                    'supplier' => [
                        'id' => (string)$supplier['id'],
                        'name' => $name,
                    ],
                ]);
                exit;
            }
            if ($action === 'add_vehicle_inline') {
                header('Content-Type: application/json; charset=utf-8');
                $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
                $name = trim((string)($_POST['name'] ?? ''));
                $registrationNumber = trim((string)($_POST['registration_number'] ?? ''));
                if ($transporterId === '' || CsvStore::find('transporters', $transporterId) === null) {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'message' => 'Select a valid transporter first.']);
                    exit;
                }
                if ($name === '' || $registrationNumber === '') {
                    http_response_code(422);
                    echo json_encode(['ok' => false, 'message' => 'Vehicle name and number are required.']);
                    exit;
                }
                $vehicle = CsvStore::insert('vehicles', [
                    'transporter_id' => $transporterId,
                    'name' => $name,
                    'registration_number' => $registrationNumber,
                    'description' => trim((string)($_POST['description'] ?? '')),
                    'color' => '#059669',
                ]);
                echo json_encode([
                    'ok' => true,
                    'vehicle' => [
                        'id' => (string)$vehicle['id'],
                        'name' => $name,
                        'registration_number' => $registrationNumber,
                        'transporter_id' => $transporterId,
                    ],
                ]);
                exit;
            }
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
                if ($vehicleId === '__add_vehicle__') $vehicleId = '';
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
                $millRates = $_POST['row_mill_rate'] ?? [];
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
                    $millRate = max(0.0, (float)($millRates[$i] ?? 0));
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
                        'mill_rate_per_mann' => (string)$millRate,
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
                foreach ($rows as &$row) {
                    $payable = (float)$row['amount'];
                    $row['remaining_amount'] = (string)max(0.0, round($payable - (float)$row['paid_amount'], 2));
                }
                unset($row);
                if ($transportRentPaid > $transportRent + 0.009) {
                    setFlash('Transport Rent Paid cannot exceed the calculated transport rent of Rs. ' . number_format($transportRent, 2) . '.', 'error');
                    redirect('gana-purchase');
                }
                foreach ($rows as $row) {
                    $payable = (float)$row['amount'];
                    $paidToSupplier = (float)$row['paid_amount'];
                    if ($paidToSupplier > $payable + 0.009) {
                        setFlash('Paid to Suppliers cannot exceed the supplier payable of Rs. ' . number_format($payable, 2) . '.', 'error');
                        redirect('gana-purchase');
                    }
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
                $savedRows = [];
                foreach ($rows as $r) {
                    $savedRows[] = CsvStore::insert('gana_purchase_suppliers', $r);
                }
                syncGanaMillEntries(array_merge($rec, [
                    'id' => $id,
                    'purchase_date' => $date,
                    'total_net_kg' => (string)$totNet,
                    'transport_rent' => (string)$transportRent,
                    'transport_rent_paid' => (string)$transportRentPaid,
                    'vehicle_id' => $vehicleId,
                    'transporter_id' => $transporterId,
                ]), $savedRows);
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
                Services::syncGanaTransportPaymentLinks();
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
                    $millEntries = array_values(array_filter(CsvStore::read('gana_mill_entries'), fn($r) => (string)($r['gana_purchase_id'] ?? '') === $id));
                    foreach ($millEntries as $millEntry) {
                        CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_mill_entry' && (string)($r['reference_id'] ?? '') === (string)$millEntry['id']);
                    }
                    CsvStore::deleteWhere('gana_mill_entries', fn($r) => (string)($r['gana_purchase_id'] ?? '') === $id);
                    CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    CsvStore::deleteWhere('payments', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    setFlash('Gana purchase moved to Recycle Bin.');
                }
                redirect('gana-purchase');
            }

            $date = trim((string)($_POST['purchase_date'] ?? date('Y-m-d')));
            $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
            if ($vehicleId === '__add_vehicle__') $vehicleId = '';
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
            $millRates = $_POST['row_mill_rate'] ?? [];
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
                $millRate = max(0.0, (float)($millRates[$i] ?? 0));
                $pd = max(0.0, (float)($paids[$i] ?? 0));
                $rows[] = [
                    'supplier_id' => $sid,
                    'vehicle_id' => $vehicleId,
                    'product_id' => (string)$ganaProdId,
                    'gross_kg' => (string)$gkg,
                    'katoti_kg' => (string)$kkg,
                    'net_kg' => (string)$nkg,
                    'rate_per_mann' => (string)$rate,
                    'mill_rate_per_mann' => (string)$millRate,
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
            if ($transportRentPaid > $transportRent + 0.009) {
                setFlash('Transport Rent Paid cannot exceed the calculated transport rent of Rs. ' . number_format($transportRent, 2) . '.', 'error');
                redirect('gana-purchase');
            }
            foreach ($rows as $row) {
                $payable = (float)$row['amount'];
                $paidToSupplier = (float)$row['paid_amount'];
                if ($paidToSupplier > $payable + 0.009) {
                    setFlash('Paid to Suppliers cannot exceed the supplier payable of Rs. ' . number_format($payable, 2) . '.', 'error');
                    redirect('gana-purchase');
                }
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
            $savedRows = [];
            foreach ($rows as $r) {
                $r['gana_purchase_id'] = $gp['id'];
                $savedRows[] = CsvStore::insert('gana_purchase_suppliers', $r);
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
            syncGanaMillEntries($gp, $savedRows);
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
            Services::syncGanaTransportPaymentLinks();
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
        $millEntries = CsvStore::read('gana_mill_entries');
        $purchaseIds = array_map(fn($r) => (string)$r['id'], $list);
        $totMillSale = array_sum(array_map(
            fn($e) => in_array((string)($e['gana_purchase_id'] ?? ''), $purchaseIds, true) ? (float)($e['mill_amount'] ?? 0) : 0.0,
            $millEntries
        ));
        $trStats = Services::getAllTransporterStats();
        $dueTransporters = array_values(array_filter($trStats, fn($t) => (float)($t['balance'] ?? 0) > 0.01));
        if ($range['period'] === 'all') {
            $totTransportRent = array_sum(array_map(fn($t) => (float)($t['rent_total'] ?? 0), $trStats));
            $totTransportPaid = array_sum(array_map(fn($t) => (float)($t['paid_total'] ?? 0), $trStats));
            $totTransportPayable = array_sum(array_map(fn($t) => max(0.0, (float)($t['balance'] ?? 0)), $trStats));
        } else {
            $totTransportRent = array_sum(array_map(fn($r) => (float)($r['transport_rent'] ?? 0), $list));
            $totTransportPaid = array_sum(array_map(fn($r) => (float)($r['transport_rent_paid'] ?? 0), $list));
            $totTransportPayable = max(0.0, $totTransportRent - $totTransportPaid);
        }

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
        echo '<a class="kpi-card clickable" href="gana-purchase"><div><span>Invoices</span><strong>' . count($list) . '</strong></div><div class="kpi-icon">' . Layout::icon('wheat', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="gana-inventory"><div><span>Total Quantity</span><strong>' . h(formatMannKg($totKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="gana-sale"><div><span>Mill Sales / Total Bill</span><strong>' . h(money($totMillSale)) . '</strong><small>Supplier Bills: ' . h(money($totAmt)) . '</small></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="cash-flow"><div><span>Payments</span><strong>' . h(money($totPaid)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></a>';
        echo '<div class="kpi-card clickable" role="button" tabindex="0" onclick="openModal(\'transporterDueModal\')" title="Click to view due transporters"><div><span>Transporter Payable</span><strong>' . h(money($totTransportPayable)) . '</strong><small>Rent: ' . h(money($totTransportRent)) . ' • Paid: ' . h(money($totTransportPaid)) . '</small></div><div class="kpi-icon gold">' . Layout::icon('truck', 20) . '</div></div>';
        echo '</div>';

        // Transporter Due Popup Modal
        echo '<dialog class="modal wide" id="transporterDueModal"><div class="modal-head"><h2>Transporters Payable (' . count($dueTransporters) . ')</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        if (empty($dueTransporters)) {
            echo '<div class="empty-state">All transporter balances are settled (Rs. 0 due).</div>';
        } else {
            echo '<p style="margin:0 0 10px;font-size:13px;color:var(--muted)">Click any transporter row to open their ledger &amp; record payment.</p>';
            echo '<div class="table-wrap"><table><thead><tr><th>Transporter</th><th>Vehicles / Trips</th><th>Total Rent</th><th>Paid</th><th>Balance Due</th></tr></thead><tbody>';
            foreach ($dueTransporters as $dt) {
                $tRow = $dt['transporter'];
                $tid = (string)($tRow['id'] ?? '');
                echo '<tr style="cursor:pointer" onclick="window.location.href=\'vehicles?view=' . h($tid) . '\'">';
                echo '<td><a href="vehicles?view=' . h($tid) . '" style="font-weight:700;color:var(--primary)">' . h($tRow['name'] ?? '') . '</a></td>';
                echo '<td>' . $dt['vehicle_count'] . ' / ' . $dt['trips'] . '</td>';
                echo '<td>' . h(money($dt['rent_total'])) . '</td>';
                echo '<td>' . h(money($dt['paid_total'])) . '</td>';
                echo '<td><strong style="color:#B45309">' . h(money($dt['balance'])) . '</strong></td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '<div class="form-actions" style="margin-top:12px"><a href="vehicles" class="btn-muted">All Transporters</a><button type="button" class="btn-primary" onclick="closeModal(this)">Close</button></div></dialog>';

        echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search invoice..." oninput="filterCurrentPage(this.value)"></div>';
        if (empty($list)) {
            echo '<div class="empty-state">No Gana purchases recorded yet.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Transporter</th><th>Vehicle</th><th>Vehicle No.</th><th>Net Quantity</th><th>Total Bill</th><th>Paid to Suppliers</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            foreach (array_reverse($list) as $r) {
                $vehRow = $vehicles[(string)($r['vehicle_id'] ?? '')] ?? null;
                $trId = (string)($r['transporter_id'] ?? ($vehRow['transporter_id'] ?? ''));
                $trName = $transporters[$trId]['name'] ?? '';
                $vehName = $vehRow['name'] ?? '—';
                $vehNo = $vehRow['registration_number'] ?? '';
                $soldOut = ($r['status'] ?? '') === 'Sold Out';
                $purchaseMillTotal = array_sum(array_map(
                    fn($e) => (string)($e['gana_purchase_id'] ?? '') === (string)$r['id'] ? (float)($e['mill_amount'] ?? 0) : 0.0,
                    $millEntries
                ));
                echo '<tr data-search-item><td><strong>' . h($r['invoice_number']) . '</strong></td><td>' . h($r['purchase_date']) . '</td><td>' . h($trName ?: '—') . '</td><td>' . h($vehName) . '</td><td>' . h($vehNo ?: '—') . '</td><td>' . h(formatMannKg((float)$r['total_net_kg'])) . '</td><td>' . h(money($purchaseMillTotal > 0 ? $purchaseMillTotal : $r['total_amount'])) . '</td><td>' . h(money($r['paid_amount'])) . '</td><td><span class="badge ' . ($soldOut ? 'gray' : 'green') . '">' . h($r['status'] ?: 'Active') . '</span></td>';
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
        echo '</select></label><label>Vehicle<select name="vehicle_id" id="gpCreateVehicle" onchange="handleGanaVehicleSelection(this, \'gpCreateTransporter\')" disabled><option value="">Select Vehicle</option><option value="__add_vehicle__" data-add-vehicle="true">+ Add Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '" data-transporter="' . h($v['transporter_id'] ?? '') . '">' . h($v['name']) . ($v['registration_number'] ? ' (' . h($v['registration_number']) . ')' : '') . '</option>';
        echo '</select></label></div><div class="form-grid"><label>Transport Rent (Per Mann)<input type="number" step="0.01" min="0" name="transport_rent_per_mann" id="ganaCreateTransport" value="0" oninput="updateGanaSummaries(\'ganaSupRows\')"></label><label><span id="ganaCreateTransportPaidLabel">Transport Rent Paid (Rs.) — Total: Rs. 0</span><input type="number" step="0.01" min="0" name="transport_rent_paid" id="ganaCreateTransportPaid" value="0" disabled oninput="updateGanaSummaries(\'ganaSupRows\')"><small style="display:flex;align-items:center;gap:6px;margin-top:4px;font-weight:600;cursor:pointer"><input type="checkbox" id="ganaCreateTransportFull" onchange="updateGanaSummaries(\'ganaSupRows\')" style="width:auto;margin:0"> Pay Transport in Full</small><small id="ganaCreateTransportWarning" style="display:block;color:#b91c1c;margin-top:2px"></small></label></div>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Supplier Rows</strong><div style="display:flex;gap:8px"><button type="button" class="btn-muted" onclick="openQuickSupplierModal(\'ganaSupRows\')">+ New Supplier</button><button type="button" class="btn-muted" onclick="addGanaSupRow()">+ Add Row</button></div></div>';
        echo '<div id="ganaSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaCreateGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Gana Purchase</button></div></form></dialog>';
        echo '<dialog class="modal wide" id="ganaPurEditModal"><div class="modal-head"><h2 id="ganaPurEditTitle">Edit Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="gpe_id">';
        echo '<div class="form-grid-3"><label>Date<input type="date" name="purchase_date" id="gpe_purchase_date" required></label><label>Transporter<select name="transporter_id" id="gpe_transporter_id" onchange="filterGanaVehicles(this.value, \'gpe_vehicle_id\')"><option value="">Select Transporter</option>';
        foreach ($transporters as $t) echo '<option value="' . h($t['id']) . '">' . h($t['name']) . '</option>';
        echo '</select></label><label>Vehicle<select name="vehicle_id" id="gpe_vehicle_id" onchange="handleGanaVehicleSelection(this, \'gpe_transporter_id\')" disabled><option value="">Select Vehicle</option><option value="__add_vehicle__" data-add-vehicle="true">+ Add Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '" data-transporter="' . h($v['transporter_id'] ?? '') . '">' . h($v['name']) . ($v['registration_number'] ? ' (' . h($v['registration_number']) . ')' : '') . '</option>';
        echo '</select></label></div><div class="form-grid"><label>Transport Rent (Per Mann)<input type="number" step="0.01" min="0" name="transport_rent_per_mann" id="gpe_transport_rent" value="0" oninput="updateGanaSummaries(\'ganaEditSupRows\')"></label><label><span id="ganaEditTransportPaidLabel">Transport Rent Paid (Rs.) — Total: Rs. 0</span><input type="number" step="0.01" min="0" name="transport_rent_paid" id="gpe_transport_rent_paid" value="0" disabled oninput="updateGanaSummaries(\'ganaEditSupRows\')"><small style="display:flex;align-items:center;gap:6px;margin-top:4px;font-weight:600;cursor:pointer"><input type="checkbox" id="ganaEditTransportFull" onchange="updateGanaSummaries(\'ganaEditSupRows\')" style="width:auto;margin:0"> Pay Transport in Full</small><small id="ganaEditTransportWarning" style="display:block;color:#b91c1c;margin-top:2px"></small></label></div>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Supplier Rows</strong><div style="display:flex;gap:8px"><button type="button" class="btn-muted" onclick="openQuickSupplierModal(\'ganaEditSupRows\')">+ New Supplier</button><button type="button" class="btn-muted" onclick="addGanaEditSupRow()">+ Add Row</button></div></div>';
        echo '<div id="ganaEditSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaEditGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes" id="gpe_notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Update Gana Purchase</button></div></form></dialog>';
        echo '<dialog class="modal" id="quickSupplierModal"><div class="modal-head"><h2>Add New Supplier</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="quickSupplierForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="add_supplier_inline">';
        echo '<div class="form-grid"><label>Supplier Name<input type="text" name="name" id="quickSupplierName" required></label><label>Phone<input type="text" name="phone"></label></div>';
        echo '<label>Address<input type="text" name="address"></label>';
        echo '<label>Opening Balance (Rs.)<input type="number" step="0.01" name="opening_balance" value="0"></label>';
        echo '<div id="quickSupplierError" style="display:none;color:#b91c1c;font-size:13px"></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save &amp; Select Supplier</button></div></form></dialog>';
        echo '<dialog class="modal" id="quickVehicleModal"><div class="modal-head"><h2>Add Vehicle</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="quickVehicleForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="add_vehicle_inline"><input type="hidden" name="transporter_id" id="quickVehicleTransporter">';
        echo '<label>Vehicle Name<input type="text" name="name" id="quickVehicleName" required></label><label>Vehicle Number<input type="text" name="registration_number" required></label><label>Notes<input type="text" name="description"></label>';
        echo '<div id="quickVehicleError" style="display:none;color:#b91c1c;font-size:13px"></div><div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save &amp; Select Vehicle</button></div></form></dialog>';
        echo '<script>
var ganaSupOpts = ' . json_encode($supOpts) . ';
var quickSupplierOwner = "";
function openQuickSupplierModal(ownerId) {
  quickSupplierOwner = ownerId;
  document.getElementById("quickSupplierForm").reset();
  document.querySelector("#quickSupplierForm input[name=csrf]").value = ' . json_encode(csrfToken()) . ';
  document.getElementById("quickSupplierError").style.display = "none";
  openModal("quickSupplierModal");
  setTimeout(function(){ document.getElementById("quickSupplierName").focus(); }, 50);
}
var quickVehicleSelectId = "";
function openAddGanaVehicle(transporterSelectId, vehicleSelectId) {
  var transporterId = document.getElementById(transporterSelectId).value;
  if (!transporterId) return;
  quickVehicleSelectId = vehicleSelectId;
  document.getElementById("quickVehicleForm").reset();
  document.querySelector("#quickVehicleForm input[name=csrf]").value = ' . json_encode(csrfToken()) . ';
  document.getElementById("quickVehicleTransporter").value = transporterId;
  document.getElementById("quickVehicleError").style.display = "none";
  openModal("quickVehicleModal");
  setTimeout(function(){ document.getElementById("quickVehicleName").focus(); }, 50);
}
document.getElementById("quickVehicleForm").addEventListener("submit", function(e) {
  e.preventDefault();
  var form = e.currentTarget;
  var error = document.getElementById("quickVehicleError");
  fetch("gana-purchase", {method:"POST", body:new FormData(form), headers:{Accept:"application/json"}})
    .then(function(r){ return r.json().then(function(data){ if(!r.ok) throw data; return data; }); })
    .then(function(data) {
      if (!data.ok) throw data;
      var vehicle = data.vehicle;
      var option = document.createElement("option");
      option.value = vehicle.id;
      option.setAttribute("data-transporter", vehicle.transporter_id);
      option.textContent = vehicle.name + (vehicle.registration_number ? " (" + vehicle.registration_number + ")" : "");
      var select = document.getElementById(quickVehicleSelectId);
      select.appendChild(option);
      select.value = vehicle.id;
      select.setAttribute("data-last-value", vehicle.id);
      closeModal(document.querySelector("#quickVehicleModal .modal-head button"));
      showToast("Vehicle added and selected.", "success");
    })
    .catch(function(data) {
      error.textContent = data.message || "Could not add vehicle.";
      error.style.display = "block";
    });
});
document.getElementById("quickSupplierForm").addEventListener("submit", function(e) {
  e.preventDefault();
  var form = e.currentTarget;
  var error = document.getElementById("quickSupplierError");
  fetch("gana-purchase", {method:"POST", body:new FormData(form), headers:{Accept:"application/json"}})
    .then(function(r){ return r.json().catch(function(){ return {ok:false,message:"Could not add supplier."}; }).then(function(data){ if(!r.ok) throw data; return data; }); })
    .then(function(data) {
      if (!data.ok) throw data;
      var optionEl = document.createElement("option");
      optionEl.value = data.supplier.id;
      optionEl.textContent = data.supplier.name;
      var option = optionEl.outerHTML;
      ganaSupOpts += option;
      var container = document.getElementById(quickSupplierOwner);
      if (container) {
        Array.prototype.slice.call(container.querySelectorAll(\'select[name="row_supplier_id[]"]\')).forEach(function(select) {
          select.insertAdjacentHTML("beforeend", option);
        });
        var emptySelect = container.querySelector(\'select[name="row_supplier_id[]"]:not([data-selected-existing])\');
        if (emptySelect) emptySelect.value = data.supplier.id;
      }
      closeModal(document.querySelector("#quickSupplierModal .modal-head button"));
      showToast("Supplier added and selected.", "success");
      if (quickSupplierOwner === "ganaSupRows") updateGanaSummaries("ganaSupRows");
      if (quickSupplierOwner === "ganaEditSupRows") updateGanaSummaries("ganaEditSupRows");
    })
    .catch(function(data) {
      error.textContent = data.message || "Could not add supplier.";
      error.style.display = "block";
    });
});
function addGanaSupRow() {
  var d = document.createElement("div");
  d.style.cssText = "display:grid;grid-template-columns:1.6fr 0.8fr 0.8fr 0.8fr 1fr 1fr 1fr auto;gap:8px;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  d.innerHTML = `<label>Supplier<select name="row_supplier_id[]">` + ganaSupOpts + `</select></label>` +
    `<label>Mann<input type="number" step="0.01" name="row_mann[]" value="0" oninput=\'syncGanaMann(this);updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>KG<input type="number" step="0.01" name="row_kg[]" value="0" oninput=\'syncGanaKg(this);updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Katoti(kg)<input type="number" step="0.01" name="row_katoti[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Rate/Mann<input type="number" step="0.01" name="row_rate[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Rate/Mann (Mill)<input type="number" step="0.01" name="row_mill_rate[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
    `<label>Paid to Suppliers<input type="number" step="0.01" min="0" name="row_paid[]" value="0" oninput=\'updateGanaSummaries("ganaSupRows")\'></label>` +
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
  var transportFullChk = document.getElementById(isEdit ? "ganaEditTransportFull" : "ganaCreateTransportFull");
  if (transportFullChk && transportFullChk.checked && transportPaidInput) {
    transportPaidInput.value = transport > 0 ? transport.toFixed(2) : "0";
  }
  if (transportPaidInput) {
    transportPaidInput.disabled = !(rentPerMann > 0);
    if (rentPerMann <= 0) transportPaidInput.value = "0";
    transportPaidInput.max = transport.toFixed(2);
    var transportPaidLabel = document.getElementById(isEdit ? "ganaEditTransportPaidLabel" : "ganaCreateTransportPaidLabel");
    var transportWarning = document.getElementById(isEdit ? "ganaEditTransportWarning" : "ganaCreateTransportWarning");
    if (transportPaidLabel) {
      transportPaidLabel.textContent = "Transport Rent Paid (Rs.) — Total: Rs. " + transport.toLocaleString(undefined,{maximumFractionDigits:2});
    }
    if (transportPaid > transport) {
      transportPaidInput.setCustomValidity("Transport Rent Paid cannot exceed calculated rent of Rs. " + transport.toLocaleString(undefined,{maximumFractionDigits:2}));
      if (transportWarning) transportWarning.textContent = "Warning: amount exceeds calculated rent by Rs. " + (transportPaid - transport).toLocaleString(undefined,{maximumFractionDigits:2});
    } else {
      transportPaidInput.setCustomValidity("");
      if (transportWarning) transportWarning.textContent = "";
    }
  }

  var totalBill = 0, totalPayable = 0, totalPaid = 0, totalMillSale = 0, totalEstimatedProfit = 0;
  rows.forEach(function(row) {
    var kgEl = row.querySelector("[name=\"row_kg[]\"]");
    var katotiEl = row.querySelector("[name=\"row_katoti[]\"]");
    var rateEl = row.querySelector("[name=\"row_rate[]\"]");
    var millRateEl = row.querySelector("[name=\"row_mill_rate[]\"]");
    var paidEl = row.querySelector("[name=\"row_paid[]\"]");
    var gross = parseFloat(kgEl ? kgEl.value : 0) || 0;
    var katoti = parseFloat(katotiEl ? katotiEl.value : 0) || 0;
    var rate = parseFloat(rateEl ? rateEl.value : 0) || 0;
    var millRate = parseFloat(millRateEl ? millRateEl.value : 0) || 0;
    var paid = parseFloat(paidEl ? paidEl.value : 0) || 0;
    var net = Math.max(0, gross - katoti);
    var bill = net / 40 * rate;
    var rentShare = (net / 40) * rentPerMann;
    var payable = Math.max(0, bill);
    var balance = Math.max(0, payable - paid);
    if (paidEl) {
      paidEl.max = payable.toFixed(2);
      if (paid > payable) {
        paidEl.setCustomValidity("Paid to Suppliers cannot exceed Rs. " + payable.toLocaleString(undefined,{maximumFractionDigits:2}));
      } else {
        paidEl.setCustomValidity("");
      }
    }
    var millSale = net / 40 * millRate;
    var estimatedProfit = millSale - bill - rentShare;
    totalBill += bill;
    totalPayable += payable;
    totalPaid += paid;
    totalMillSale += millSale;
    totalEstimatedProfit += estimatedProfit;
    var summary = row.querySelector(".gana-row-summary");
    if (summary) {
      var paidWarning = paid > payable ? " &nbsp; | &nbsp; <strong style=\"color:#b91c1c\">Warning: Paid to Suppliers exceeds payable by Rs. " + (paid - payable).toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong>" : "";
      summary.innerHTML = "Gross: " + gross.toFixed(2) + " KG &nbsp; | &nbsp; Katoti: " + katoti.toFixed(2) + " KG &nbsp; | &nbsp; Net: " + net.toFixed(2) + " KG &nbsp; | &nbsp; Bill: Rs. " + bill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Mill: Rs. " + millSale.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport: Rs. " + rentShare.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; <strong>Payable: Rs. " + payable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Profit: Rs. " + estimatedProfit.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Balance: Rs. " + balance.toLocaleString(undefined,{maximumFractionDigits:2}) + paidWarning;
    }
  });
  var grand = document.getElementById(isEdit ? "ganaEditGrandSummary" : "ganaCreateGrandSummary");
  if (grand) {
    var transportBal = Math.max(0, transport - transportPaid);
    grand.innerHTML = "<strong>Overall Net: " + totalNet.toFixed(2) + " KG (" + (totalNet/40).toFixed(2) + " Mann)</strong> &nbsp; | &nbsp; Supplier Bills: Rs. " + totalBill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Mill Sale: Rs. " + totalMillSale.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport Rent: Rs. " + transport.toLocaleString(undefined,{maximumFractionDigits:2}) + " (Paid: Rs. " + transportPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + ", Bal: Rs. " + transportBal.toLocaleString(undefined,{maximumFractionDigits:2}) + ") &nbsp; | &nbsp; <strong>Estimated Profit: Rs. " + totalEstimatedProfit.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; <strong>Total Payable: Rs. " + totalPayable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Paid: Rs. " + totalPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Balance: Rs. " + Math.max(0,totalPayable-totalPaid).toLocaleString(undefined,{maximumFractionDigits:2});
  }
}
function addGanaEditSupRow(data) {
  data = data || {};
  var d = document.createElement("div");
  d.style.cssText = "display:grid;grid-template-columns:1.6fr 0.8fr 0.8fr 0.8fr 1fr 1fr 1fr auto;gap:8px;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  d.innerHTML = `<label>Supplier<select name="row_supplier_id[]">` + ganaSupOpts + `</select></label>` +
    `<label>Mann<input type="number" step="0.01" name="row_mann[]" value="0" oninput=\'syncGanaEditMann(this);updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>KG<input type="number" step="0.01" name="row_kg[]" value="0" oninput=\'syncGanaEditKg(this);updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Katoti(kg)<input type="number" step="0.01" name="row_katoti[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Rate/Mann<input type="number" step="0.01" name="row_rate[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Rate/Mann (Mill)<input type="number" step="0.01" name="row_mill_rate[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<label>Paid to Suppliers<input type="number" step="0.01" min="0" name="row_paid[]" value="0" oninput=\'updateGanaSummaries("ganaEditSupRows")\'></label>` +
    `<button type="button" class="btn-icon danger" onclick=\'this.parentElement.remove();updateGanaSummaries("ganaEditSupRows")\'>×</button>` +
    `<div class="gana-row-summary" style="grid-column:1/-1;color:var(--muted);font-size:12px"></div>`;
  document.getElementById("ganaEditSupRows").appendChild(d);
  d.querySelector(\'select[name="row_supplier_id[]"]\').value = data.supplier_id || "";
  d.querySelector(\'input[name="row_kg[]"]\').value = data.gross_kg || "0";
  d.querySelector(\'input[name="row_mann[]"]\').value = +((parseFloat(d.querySelector(\'input[name="row_kg[]"]\').value) || 0) / 40).toFixed(2);
  d.querySelector(\'input[name="row_katoti[]"]\').value = data.katoti_kg || "0";
  d.querySelector(\'input[name="row_rate[]"]\').value = data.rate_per_mann || "0";
  d.querySelector(\'input[name="row_mill_rate[]"]\').value = data.mill_rate_per_mann || "0";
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
  sel.disabled = tid === "";
  Array.prototype.slice.call(sel.options).forEach(function(opt) {
    if (!opt.value) { opt.hidden = false; return; }
    if (opt.getAttribute("data-add-vehicle") === "true") {
      opt.hidden = tid === "";
      return;
    }
    var ot = opt.getAttribute("data-transporter") || "";
    opt.hidden = tid === "" || ot !== tid;
  });
  if (sel.selectedOptions.length && sel.selectedOptions[0].hidden) sel.value = "";
  sel.setAttribute("data-last-value", sel.value);
}
function handleGanaVehicleSelection(sel, transporterSelectId) {
  if (sel.value === "__add_vehicle__") {
    sel.value = sel.getAttribute("data-last-value") || "";
    openAddGanaVehicle(transporterSelectId, sel.id);
    return;
  }
  sel.setAttribute("data-last-value", sel.value);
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
  document.getElementById("gpe_vehicle_id").setAttribute("data-last-value", document.getElementById("gpe_vehicle_id").value);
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
filterGanaVehicles("", "gpCreateVehicle");
filterGanaVehicles("", "gpe_vehicle_id");
addGanaSupRow();
</script>';
        Layout::end();
        return true;
    }

    return false;
}
