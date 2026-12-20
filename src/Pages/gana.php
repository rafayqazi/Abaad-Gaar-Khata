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
                $transportRent = max(0.0, (float)($_POST['transport_rent'] ?? 0));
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
                    'vehicle_id' => $vehicleId,
                    'purchase_date' => $date,
                    'total_gross_kg' => (string)$totGross,
                    'total_katoti_kg' => (string)$totKatoti,
                    'total_net_kg' => (string)$totNet,
                    'total_amount' => (string)$totAmt,
                    'transport_rent' => (string)$transportRent,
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
                setFlash('Gana purchase updated.');
                redirect('gana-purchase');
            }
            if ($action === 'delete') {
                $id = (string)($_POST['id'] ?? '');
                $rec = CsvStore::find('gana_purchases', $id);
                if ($rec && ($rec['status'] ?? '') === 'Sold Out') {
                    setFlash('Sold Out Gana purchases cannot be deleted.', 'error');
                } elseif (CsvStore::softDelete('gana_purchases', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted Gana purchase')) {
                    CsvStore::deleteWhere('gana_purchase_suppliers', fn($r) => (string)($r['gana_purchase_id'] ?? '') === $id);
                    CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_purchase' && (string)($r['reference_id'] ?? '') === $id);
                    setFlash('Gana purchase moved to Recycle Bin.');
                }
                redirect('gana-purchase');
            }

            $date = trim((string)($_POST['purchase_date'] ?? date('Y-m-d')));
            $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
            $transportRent = max(0.0, (float)($_POST['transport_rent'] ?? 0));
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
                'vehicle_id' => $vehicleId,
                'purchase_date' => $date,
                'total_gross_kg' => (string)$totGross,
                'total_katoti_kg' => (string)$totKatoti,
                'total_net_kg' => (string)$totNet,
                'total_amount' => (string)$totAmt,
                'transport_rent' => (string)$transportRent,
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

        $range = periodRange();
        $suppliers = Services::indexBy(array_values(array_filter(
            CsvStore::read('suppliers'),
            fn($row) => (($row['party_type'] ?? '') === '' || ($row['party_type'] ?? '') === 'supplier')
        )));
        $vehicles = Services::indexBy(CsvStore::read('vehicles'));
        $all = CsvStore::read('gana_purchases');
        $allGanaSupplierRows = CsvStore::read('gana_purchase_suppliers');
        $list = array_values(array_filter($all, fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range)));
        $totKg = array_sum(array_map(fn($r) => (float)($r['total_net_kg'] ?? 0), $list));
        $totAmt = array_sum(array_map(fn($r) => (float)($r['total_amount'] ?? 0), $list));
        $totPaid = array_sum(array_map(fn($r) => (float)($r['paid_amount'] ?? 0), $list));

        Layout::start('Gana Special Purchase', '/gana-purchase');
        echo Layout::pageHeader(
            'Gana Special Purchase',
            'Buy gana from multiple suppliers in one composite invoice — payments tracked via the Gana Inventory ledger',
            '<button type="button" class="btn-primary" onclick="openModal(\'ganaPurModal\')">' . Layout::icon('plus', 16) . ' New Gana Purchase</button>'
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
                $veh = $vehicles[(string)($r['vehicle_id'] ?? '')]['name'] ?? '—';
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
        echo '<div class="form-grid-3"><label>Date<input type="date" name="purchase_date" value="' . h(date('Y-m-d')) . '" required></label><label>Vehicle<select name="vehicle_id"><option value="">Select Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '">' . h($v['name']) . '</option>';
        echo '</select></label><label>Transport Rent (Rs.)<input type="number" step="0.01" name="transport_rent" id="ganaCreateTransport" value="0" oninput="updateGanaSummaries(\'ganaSupRows\')"></label></div>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Supplier Rows</strong><button type="button" class="btn-muted" onclick="addGanaSupRow()">+ Add Supplier</button></div>';
        echo '<div id="ganaSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaCreateGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Gana Purchase</button></div></form></dialog>';
        echo '<dialog class="modal wide" id="ganaPurEditModal"><div class="modal-head"><h2 id="ganaPurEditTitle">Edit Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="gpe_id">';
        echo '<div class="form-grid-3"><label>Date<input type="date" name="purchase_date" id="gpe_purchase_date" required></label><label>Vehicle<select name="vehicle_id" id="gpe_vehicle_id"><option value="">Select Vehicle</option>';
        foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '">' . h($v['name']) . '</option>';
        echo '</select></label><label>Transport Rent (Rs.)<input type="number" step="0.01" name="transport_rent" id="gpe_transport_rent" value="0" oninput="updateGanaSummaries(\'ganaEditSupRows\')"></label></div>';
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
  var transport = parseFloat(transportInput ? transportInput.value : 0) || 0;
  var totalNet = 0;
  rows.forEach(function(row) {
    var kgInput = row.querySelector(\'input[name="row_kg[]"]\');
    var katotiInput = row.querySelector(\'input[name="row_katoti[]"]\');
    var gross = parseFloat(kgInput ? kgInput.value : 0) || 0;
    var katoti = parseFloat(katotiInput ? katotiInput.value : 0) || 0;
    totalNet += Math.max(0, gross - katoti);
  });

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
    var rentShare = totalNet > 0 ? transport * net / totalNet : 0;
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
    grand.innerHTML = "<strong>Overall Net: " + totalNet.toFixed(2) + " KG</strong> &nbsp; | &nbsp; Supplier Bills: Rs. " + totalBill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport Rent: Rs. " + transport.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; <strong>Total Payable: Rs. " + totalPayable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Paid: Rs. " + totalPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Balance: Rs. " + Math.max(0,totalPayable-totalPaid).toLocaleString(undefined,{maximumFractionDigits:2});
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
function openGanaPurEdit(data) {
  var p = data.purchase || {};
  document.getElementById("ganaPurEditTitle").textContent = "Edit " + (p.invoice_number || "Gana Purchase");
  document.getElementById("gpe_id").value = p.id || "";
  document.getElementById("gpe_purchase_date").value = p.purchase_date || "";
  document.getElementById("gpe_vehicle_id").value = p.vehicle_id || "";
  document.getElementById("gpe_transport_rent").value = p.transport_rent || "0";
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

    if ($route === '/gana-sale') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $gpId = trim((string)($_POST['gana_purchase_id'] ?? ''));
            $date = trim((string)($_POST['sale_date'] ?? date('Y-m-d')));
            $paid = max(0.0, (float)($_POST['paid_amount'] ?? 0));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $gp = CsvStore::find('gana_purchases', $gpId);
            if (!$gp || ($gp['status'] ?? '') === 'Sold Out') {
                setFlash('Select an active Gana purchase.', 'error');
                redirect('gana-sale');
            }

            $gpsIds = $_POST['alloc_gps_id'] ?? [];
            $millIds = $_POST['alloc_mill_id'] ?? [];
            $rates = $_POST['alloc_rate'] ?? [];

            $allocs = [];
            $totKg = 0.0;
            $totAmt = 0.0;
            foreach ($gpsIds as $i => $gpsId) {
                $gps = CsvStore::find('gana_purchase_suppliers', (string)$gpsId);
                $millId = trim((string)($millIds[$i] ?? ''));
                $rate = max(0.0, (float)($rates[$i] ?? 0));
                if (!$gps || $millId === '') continue;
                $kg = (float)($gps['net_kg'] ?? 0);
                $amt = round(($kg / KG_PER_MANN) * $rate, 2);
                $allocs[] = ['gps_id' => (string)$gpsId, 'mill_id' => $millId, 'kg' => $kg, 'rate' => $rate, 'amt' => $amt, 'product_id' => $gps['product_id'] ?: '3'];
                $totKg += $kg;
                $totAmt += $amt;
            }

            if (empty($allocs)) {
                setFlash('Assign a mill/customer to at least one supplier row.', 'error');
                redirect('gana-sale');
            }

            $existing = CsvStore::read('gana_sales');
            $invNum = 'GAN-SAL-' . str_pad((string)CsvStore::nextId($existing), 6, '0', STR_PAD_LEFT);
            $rem = max(0.0, $totAmt - $paid);
            $gs = CsvStore::insert('gana_sales', [
                'invoice_number' => $invNum,
                'gana_purchase_id' => $gpId,
                'sale_date' => $date,
                'total_kg' => (string)$totKg,
                'total_amount' => (string)$totAmt,
                'paid_amount' => (string)$paid,
                'remaining_amount' => (string)$rem,
                'status' => $rem <= 0.01 ? 'Paid' : 'Unpaid',
                'notes' => $notes,
            ]);

            foreach ($allocs as $a) {
                CsvStore::insert('gana_sale_allocations', [
                    'gana_sale_id' => $gs['id'],
                    'gana_purchase_supplier_id' => $a['gps_id'],
                    'mill_customer_id' => $a['mill_id'],
                    'kg' => (string)$a['kg'],
                    'rate_per_mann' => (string)$a['rate'],
                    'amount' => (string)$a['amt'],
                ]);
            }

            CsvStore::update('gana_purchases', $gpId, ['status' => 'Sold Out']);
            CsvStore::insert('inventory_movements', [
                'inventory_type' => 'gana',
                'product_id' => $allocs[0]['product_id'],
                'movement_type' => 'out',
                'reference_type' => 'gana_sale',
                'reference_id' => $gs['id'],
                'kg' => (string)$totKg,
                'note' => 'Gana Sale ' . $invNum,
                'movement_at' => $date,
            ]);

            if ($paid > 0) {
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => 'in',
                    'amount' => (string)$paid,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => 'Gana Sale',
                    'party_name' => 'Mill Allocation',
                    'reference_type' => 'gana_sale',
                    'reference_id' => $gs['id'],
                    'description' => 'Payment for ' . $invNum,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
            }

            setFlash('Gana Sale ' . $invNum . ' created and purchase marked Sold Out.');
            redirect('gana-sale');
        }

        $range = periodRange();
        $activePurchases = array_values(array_filter(CsvStore::read('gana_purchases'), fn($p) => ($p['status'] ?? '') !== 'Sold Out'));
        $gpsAll = CsvStore::read('gana_purchase_suppliers');
        $suppliers = Services::indexBy(array_values(array_filter(
            CsvStore::read('suppliers'),
            fn($row) => (($row['party_type'] ?? '') === '' || ($row['party_type'] ?? '') === 'supplier')
        )));
        $customers = Services::indexBy(CsvStore::read('customers'));
        $sales = array_values(array_filter(CsvStore::read('gana_sales'), fn($s) => inDateRange((string)($s['sale_date'] ?? ''), $range)));

        $totKg = array_sum(array_map(fn($r) => (float)($r['total_kg'] ?? 0), $sales));
        $totAmt = array_sum(array_map(fn($r) => (float)($r['total_amount'] ?? 0), $sales));
        $totOut = array_sum(array_map(fn($r) => (float)($r['remaining_amount'] ?? 0), $sales));

        Layout::start('Gana Special Sale', '/gana-sale');
        echo Layout::pageHeader(
            'Gana Special Sale',
            'Select a purchase → assign a mill (customer) per supplier → stock auto-deducts & purchase marked sold out',
            '<button type="button" class="btn-primary" onclick="openModal(\'ganaSaleModal\')">' . Layout::icon('plus', 16) . ' New Gana Sale</button>'
        );
        echo Layout::periodBar('/gana-sale', $range);

        echo '<div class="kpi-grid">';
        echo '<div class="kpi-card"><div><span>Sale Invoices</span><strong>' . count($sales) . '</strong></div><div class="kpi-icon">' . Layout::icon('leaf', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Quantity Sold</span><strong>' . h(formatMannKg($totKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Sales Value</span><strong>' . h(money($totAmt)) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Outstanding</span><strong>' . h(money($totOut)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
        echo '</div>';

        if (empty($sales)) {
            echo '<div class="empty-state">No Gana sales recorded yet.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Quantity</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th></tr></thead><tbody>';
            foreach (array_reverse($sales) as $r) {
                echo '<tr data-search-item><td><strong>' . h($r['invoice_number']) . '</strong></td><td>' . h($r['sale_date']) . '</td><td>' . h(formatMannKg((float)$r['total_kg'])) . '</td><td>' . h(money($r['total_amount'])) . '</td><td>' . h(money($r['paid_amount'])) . '</td><td>' . h(money($r['remaining_amount'])) . '</td><td><span class="badge ' . (($r['status'] ?? '') === 'Paid' ? 'green' : 'amber') . '">' . h($r['status']) . '</span></td></tr>';
            }
            echo '</tbody></table></div>';
        }

        // Build JS map of purchase -> supplier rows
        $purRowsMap = [];
        foreach ($gpsAll as $row) {
            $pid = (string)$row['gana_purchase_id'];
            $row['supplier_name'] = $suppliers[(string)$row['supplier_id']]['name'] ?? 'Supplier';
            $purRowsMap[$pid][] = $row;
        }
        $custOpts = '';
        foreach ($customers as $c) $custOpts .= '<option value="' . h($c['id']) . '">' . h($c['name']) . '</option>';

        echo '<dialog class="modal wide" id="ganaSaleModal"><div class="modal-head"><h2>New Gana Special Sale</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '">';
        echo '<div class="form-grid"><label>Date<input type="date" name="sale_date" value="' . h(date('Y-m-d')) . '" required></label><label>Choose Purchase<select name="gana_purchase_id" id="gsPurSelect" onchange="loadGanaRows(this.value)" required><option value="">Select Active Gana Purchase</option>';
        foreach ($activePurchases as $ap) {
            echo '<option value="' . h($ap['id']) . '">' . h($ap['invoice_number']) . ' (' . h(formatMannKg((float)$ap['total_net_kg'])) . ')</option>';
        }
        echo '</select></label></div>';
        echo '<div id="gsAllocRows" style="display:grid;gap:8px"></div>';
        echo '<div class="form-grid"><label>Paid Amount (Rs.)<input type="number" step="0.01" name="paid_amount" value="0"></label><label>Notes<input type="text" name="notes"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Complete Gana Sale</button></div></form></dialog>';

        echo '<script>
var ganaPurRows = ' . json_encode($purRowsMap) . ';
var ganaCustOpts = ' . json_encode($custOpts) . ';
function loadGanaRows(pid) {
  var c = document.getElementById("gsAllocRows");
  c.innerHTML = "";
  var list = ganaPurRows[pid] || [];
  list.forEach(function(r) {
    var d = document.createElement("div");
    d.style.cssText = "display:grid;grid-template-columns:1.2fr 0.8fr 1.4fr 1fr;gap:8px;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
    d.innerHTML = \'<input type="hidden" name="alloc_gps_id[]" value="\' + r.id + \'">\' +
      \'<div><small style="color:var(--muted)">Supplier</small><strong>\' + r.supplier_name + \'</strong></div>\' +
      \'<div><small style="color:var(--muted)">Net Weight</small><strong>\' + parseFloat(r.net_kg).toFixed(0) + \' kg</strong></div>\' +
      \'<label>Mill / Customer<select name="alloc_mill_id[]" required><option value="">Select Mill</option>\' + ganaCustOpts + \'</select></label>\' +
      \'<label>Sale Rate/Mann<input type="number" step="0.01" name="alloc_rate[]" value="\' + (r.rate_per_mann || 0) + \'" required></label>\';
    c.appendChild(d);
  });
}
</script>';
        Layout::end();
        return true;
    }

    if ($route === '/gana-inventory') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            CsvStore::insert('products', [
                'name' => trim((string)($_POST['name'] ?? '')),
                'category' => 'gana',
                'opening_stock_kg' => (string)(float)($_POST['opening_stock_kg'] ?? 0),
                'purchase_rate' => (string)(float)($_POST['purchase_rate'] ?? 0),
                'sale_rate' => (string)(float)($_POST['sale_rate'] ?? 0),
                'active' => isset($_POST['active']) ? '1' : '0',
            ]);
            setFlash('Gana item added to inventory.');
            redirect('gana-inventory');
        }

        $range = periodRange();
        $summary = Services::getInventorySummary('gana', $range);
        $purchases = CsvStore::read('gana_purchases');

        Layout::start('Gana Inventory & Ledger', '/gana-inventory');
        echo Layout::pageHeader(
            'Gana Inventory & Ledger',
            'Gana stock movements and VIP Gana purchase ledger',
            '<button type="button" class="btn-primary" onclick="openModal(\'ganaProdModal\')">' . Layout::icon('plus', 16) . ' Add Gana Item</button>'
        );
        echo Layout::periodBar('/gana-inventory', $range);

        echo '<div class="kpi-grid">';
        echo '<div class="kpi-card"><div><span>Current Stock</span><strong>' . h(formatMannKg($summary['total_stock_kg'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('sprout', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Filtered Stock In</span><strong>' . h(formatMannKg($summary['total_in_kg'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Filtered Stock Out</span><strong>' . h(formatMannKg($summary['total_out_kg'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
        echo '</div>';

        echo '<div class="card-grid">';
        echo '<section class="panel"><h3>Stock Movement History</h3>';
        if (empty($summary['movements'])) {
            echo '<div class="empty-state">No Gana stock movements yet.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Weight</th><th>Note</th></tr></thead><tbody>';
            foreach ($summary['movements'] as $m) {
                $isIn = ($m['movement_type'] ?? '') === 'in';
                echo '<tr><td>' . h($m['movement_at']) . '</td><td><span class="badge ' . ($isIn ? 'green' : 'amber') . '">' . ($isIn ? 'In' : 'Out') . '</span></td><td>' . h(formatMannKg((float)$m['kg'])) . '</td><td>' . h($m['note']) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<section class="panel"><h3>VIP Gana Purchase Ledger</h3>';
        if (empty($purchases)) {
            echo '<div class="empty-state">No Gana purchases yet.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Date</th><th>Net</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
            foreach (array_reverse($purchases) as $p) {
                echo '<tr><td><strong>' . h($p['invoice_number']) . '</strong></td><td>' . h($p['purchase_date']) . '</td><td>' . h(formatMannKg((float)$p['total_net_kg'])) . '</td><td>' . h(money($p['total_amount'])) . '</td><td><span class="badge ' . (($p['status'] ?? '') === 'Sold Out' ? 'gray' : 'green') . '">' . h($p['status']) . '</span></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section></div>';

        echo '<dialog class="modal" id="ganaProdModal"><div class="modal-head"><h2>Add Gana Item</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '">';
        echo '<label>Product Name<input type="text" name="name" required></label>';
        echo '<div class="form-grid"><label>Opening Stock (KG)<input type="number" step="0.01" name="opening_stock_kg" value="0"></label><label>Purchase Rate per Mann<input type="number" step="0.01" name="purchase_rate" value="0"></label><label>Sale Rate per Mann<input type="number" step="0.01" name="sale_rate" value="0"></label><label style="display:flex;align-items:center;gap:8px;padding-top:22px"><input type="checkbox" name="active" value="1" checked style="width:auto"> Active</label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Gana Item</button></div></form></dialog>';

        Layout::end();
        return true;
    }

    return false;
}
