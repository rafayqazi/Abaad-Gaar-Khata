<?php
declare(strict_types=1);

function handlePurchasesRoute(string $route): bool
{
    if ($route !== '/purchases') {
        return false;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $action = $_POST['action'] ?? 'create';
        if ($action === 'delete') {
            $id = (string)($_POST['id'] ?? '');
            if (CsvStore::softDelete('purchase_invoices', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted purchase invoice')) {
                CsvStore::deleteWhere('purchase_items', fn($r) => (string)($r['purchase_id'] ?? '') === $id);
                CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'purchase' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'purchase' && (string)($r['reference_id'] ?? '') === $id);
                setFlash('Purchase invoice moved to Recycle Bin.');
            }
            redirect('purchases');
        } elseif ($action === 'update') {
            $id = (string)($_POST['id'] ?? '');
            $inv = CsvStore::find('purchase_invoices', $id);
            if ($inv) {
                $grossKg = (float)($inv['gross_kg'] ?? 0);
                $katotiPerMann = max(0.0, (float)($_POST['katoti_per_mann'] ?? 0));
                $katotiKg = round(($grossKg / KG_PER_MANN) * $katotiPerMann, 2);
                $netKg = max(0.0, round($grossKg - $katotiKg, 2));
                $items = array_filter(CsvStore::read('purchase_items'), fn($it) => (string)($it['purchase_id'] ?? '') === $id);
                $grossBill = array_sum(array_map(fn($it) => (float)($it['line_total'] ?? 0), $items));
                $netSub = $grossKg > 0 ? round($grossBill * ($netKg / $grossKg), 2) : (float)$inv['subtotal'];
                $maz = max(0.0, (float)($_POST['mazdori'] ?? 0));
                $kanta = max(0.0, (float)($_POST['computer_kanta'] ?? 0));
                $rent = max(0.0, (float)($_POST['transport_rent'] ?? 0));
                $paid = max(0.0, (float)($_POST['paid_amount'] ?? 0));
                $netPayable = max(0.0, round($netSub - $maz - $kanta - $rent, 2));
                $rem = max(0.0, round($netPayable - $paid, 2));
                $status = $rem <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');
                CsvStore::update('purchase_invoices', $id, [
                    'supplier_id' => trim((string)($_POST['supplier_id'] ?? $inv['supplier_id'])),
                    'vehicle_id' => trim((string)($_POST['vehicle_id'] ?? '')),
                    'purchase_date' => trim((string)($_POST['purchase_date'] ?? $inv['purchase_date'])),
                    'katoti_per_mann' => (string)$katotiPerMann,
                    'katoti_kg' => (string)$katotiKg,
                    'net_kg' => (string)$netKg,
                    'subtotal' => (string)$netSub,
                    'mazdori' => (string)$maz,
                    'computer_kanta' => (string)$kanta,
                    'transport_rent' => (string)$rent,
                    'net_payable' => (string)$netPayable,
                    'paid_amount' => (string)$paid,
                    'remaining_amount' => (string)$rem,
                    'status' => $status,
                    'notes' => trim((string)($_POST['notes'] ?? '')),
                ]);
                setFlash('Purchase ' . $inv['invoice_number'] . ' updated.');
            }
            redirect('purchases');
        } else {
            try {
                $inv = Services::createPurchase($_POST);
                setFlash('Purchase ' . $inv['invoice_number'] . ' created.');
            } catch (Throwable $e) {
                setFlash($e->getMessage(), 'error');
            }
            redirect('purchases');
        }
    }

    $range = periodRange();
    $suppliers = Services::indexBy(CsvStore::read('suppliers'));
    $vehicles = Services::indexBy(CsvStore::read('vehicles'));
    $products = array_values(array_filter(CsvStore::read('products'), fn($p) => ($p['category'] ?? 'flour') === 'flour'));
    $allInvoices = CsvStore::read('purchase_invoices');
    $invoices = array_values(array_filter($allInvoices, fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range)));

    $totalQtyKg = array_sum(array_map(fn($r) => (float)($r['net_kg'] ?? 0), $invoices));
    $totalAmount = array_sum(array_map(fn($r) => (float)($r['net_payable'] ?? 0), $invoices));
    $totalPaid = array_sum(array_map(fn($r) => (float)($r['paid_amount'] ?? 0), $invoices));

    Layout::start('Purchase Invoices', '/purchases');
    echo Layout::pageHeader(
        'Purchase Invoices',
        'Buy goods by Maund (1 mann = 40 kg) — gross weight adds to inventory; bill uses net (after katoti)',
        '<button type="button" class="btn-primary" onclick="openModal(\'purchaseModal\')">' . Layout::icon('plus', 16) . ' Create Purchase</button>'
    );
    echo Layout::periodBar('/purchases', $range);

    echo '<div class="kpi-grid">';
    echo '<div class="kpi-card"><div><span>Invoices</span><strong>' . count($invoices) . '</strong></div><div class="kpi-icon">' . Layout::icon('file-text', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Total Net Quantity</span><strong>' . h(formatMannKg($totalQtyKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('wheat', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Total Amount</span><strong>' . h(money($totalAmount)) . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-cart', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Total Paid</span><strong>' . h(money($totalPaid)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
    echo '</div>';

    echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search invoice or farmer..." oninput="filterCurrentPage(this.value)"></div>';

    if (empty($invoices)) {
        echo '<div class="empty-state">No purchase invoices found for this period.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Farmer</th><th>Date</th><th>Vehicle</th><th>Gross</th><th>Net</th><th>Net Payable</th><th>Paid</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        foreach (array_reverse($invoices) as $r) {
            $supName = $suppliers[(string)($r['supplier_id'] ?? '')]['name'] ?? 'Unknown';
            $vehName = $vehicles[(string)($r['vehicle_id'] ?? '')]['name'] ?? '—';
            $status = $r['status'] ?: (((float)$r['remaining_amount'] <= 0.01) ? 'Paid' : 'Unpaid');
            $badgeCls = $status === 'Paid' ? 'green' : ($status === 'Partial' ? 'amber' : 'red');
            $searchTxt = strtolower(($r['invoice_number'] ?? '') . ' ' . $supName . ' ' . $vehName);
            echo '<tr data-search-item data-search-text="' . h($searchTxt) . '">';
            echo '<td><strong>' . h($r['invoice_number']) . '</strong></td>';
            echo '<td>' . h($supName) . '</td>';
            echo '<td>' . h($r['purchase_date']) . '</td>';
            echo '<td>' . h($vehName) . '</td>';
            echo '<td>' . number_format((float)$r['gross_kg'], 0) . ' kg</td>';
            echo '<td>' . number_format((float)$r['net_kg'], 0) . ' kg</td>';
            echo '<td><strong>' . h(money($r['net_payable'])) . '</strong></td>';
            echo '<td>' . h(money($r['paid_amount'])) . '</td>';
            echo '<td><span class="badge ' . $badgeCls . '">' . h($status) . '</span></td>';
            $pJson = h(json_encode($r, JSON_UNESCAPED_UNICODE));
            echo '<td style="display:flex;gap:6px"><a href="purchases?print=' . h($r['id']) . '" class="btn-icon" title="View / Print">' . Layout::icon('printer', 14) . '</a><button type="button" class="btn-icon" title="Edit" onclick=\'openPurEdit(' . $pJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this purchase invoice?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button type="submit" class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    $printId = trim((string)($_GET['print'] ?? ''));
    if ($printId !== '') {
        $inv = CsvStore::find('purchase_invoices', $printId);
        if ($inv) {
            $settings = appSettings();
            $sup = $suppliers[(string)($inv['supplier_id'] ?? '')] ?? [];
            $items = array_filter(CsvStore::read('purchase_items'), fn($it) => (string)($it['purchase_id'] ?? '') === $printId);
            $prodMap = Services::indexBy(CsvStore::read('products'));
            echo '<dialog class="modal wide" open><div class="modal-head no-print"><h2>Invoice ' . h($inv['invoice_number']) . '</h2><div style="display:flex;gap:8px"><button type="button" class="btn-primary" onclick="window.print()">' . Layout::icon('printer', 15) . ' Print</button><a href="purchases" class="btn-icon">' . Layout::icon('x', 16) . '</a></div></div>';
            echo '<div style="border:1px solid var(--border);border-radius:10px;padding:18px">';
            echo '<div style="display:flex;justify-content:space-between;border-bottom:2px solid var(--border);padding-bottom:10px;margin-bottom:12px"><div><h3 style="margin:0;color:var(--primary)">' . h($settings['company_name']) . '</h3><small style="color:var(--muted)">' . h($settings['invoice_header']) . ' • ' . h($settings['phone']) . '</small></div><div style="text-align:right"><strong>' . h($inv['invoice_number']) . '</strong><br><small>' . h($inv['purchase_date']) . '</small></div></div>';
            echo '<p style="margin:0 0 12px"><strong>Farmer:</strong> ' . h($sup['name'] ?? 'Unknown') . ' &nbsp; | &nbsp; <strong>Phone:</strong> ' . h($sup['phone'] ?? '—') . '</p>';
            echo '<div class="table-wrap" style="box-shadow:none"><table><thead><tr><th>Product</th><th>Mann</th><th>KG</th><th>Total KG</th><th>Rate/Mann</th><th>Line Total</th></tr></thead><tbody>';
            foreach ($items as $it) {
                echo '<tr><td>' . h($prodMap[(string)$it['product_id']]['name'] ?? 'Item') . '</td><td>' . h($it['gross_mann']) . '</td><td>' . h($it['gross_extra_kg']) . '</td><td>' . h($it['gross_kg']) . ' kg</td><td>' . h(money($it['rate_per_mann'])) . '</td><td>' . h(money($it['line_total'])) . '</td></tr>';
            }
            echo '</tbody></table></div>';
            echo '<div class="calc-summary" style="margin-top:12px"><div><span>Gross</span><strong>' . h($inv['gross_kg']) . ' kg</strong></div><div><span>Katoti</span><strong>' . h($inv['katoti_kg']) . ' kg</strong></div><div><span>Net</span><strong>' . h($inv['net_kg']) . ' kg</strong></div><div><span>Net Payable</span><strong>' . h(money($inv['net_payable'])) . '</strong></div><div><span>Paid</span><strong>' . h(money($inv['paid_amount'])) . '</strong></div><div><span>Remaining</span><strong>' . h(money($inv['remaining_amount'])) . '</strong></div></div>';
            echo '<p style="margin:12px 0 0;font-size:12px;color:var(--muted);text-align:center">' . h($settings['invoice_footer']) . '</p>';
            echo '</div></dialog>';
        }
    }

    // Create Purchase Modal
    echo '<dialog class="modal wide" id="purchaseModal"><div class="modal-head"><h2>Create Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post" id="purchaseForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="create">';
    echo '<div class="form-grid-3">';
    echo '<label>Farmer (Required)<select name="supplier_id" required><option value="">Select Farmer</option>';
    foreach ($suppliers as $s) {
        echo '<option value="' . h($s['id']) . '">' . h($s['name']) . '</option>';
    }
    echo '</select></label>';
    echo '<label>Date<input type="date" name="purchase_date" value="' . h(date('Y-m-d')) . '" required></label>';
    echo '<label>Vehicle (Optional)<select name="vehicle_id"><option value="">No Vehicle</option>';
    foreach ($vehicles as $v) {
        echo '<option value="' . h($v['id']) . '">' . h($v['name']) . '</option>';
    }
    echo '</select></label></div>';

    echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Items</strong><button type="button" class="btn-muted" onclick="addPurchaseItem()">+ Add Item</button></div>';
    echo '<div id="purchaseItemsContainer" style="display:grid;gap:8px"></div>';

    echo '<div class="form-grid-3">';
    echo '<label>Katoti / Mann (kg)<input type="number" step="0.01" name="katoti_per_mann" id="pKatoti" value="0" oninput="recalcPurchase()"></label>';
    echo '<label>Mazdori (Rs.)<input type="number" step="0.01" name="mazdori" id="pMazdori" value="0" oninput="recalcPurchase()"></label>';
    echo '<label>Computer Kanta (Rs.)<input type="number" step="0.01" name="computer_kanta" id="pKanta" value="0" oninput="recalcPurchase()"></label>';
    echo '<label>Transport Rent (Rs.)<input type="number" step="0.01" name="transport_rent" id="pRent" value="0" oninput="recalcPurchase()"></label>';
    echo '<label>Paid Amount (Rs.)<input type="number" step="0.01" name="paid_amount" id="pPaid" value="0" oninput="recalcPurchase()"></label>';
    echo '<label>Notes<input type="text" name="notes" placeholder="Optional notes"></label>';
    echo '</div>';

    echo '<div class="calc-summary">';
    echo '<div><span>Gross Weight</span><strong id="sumGross">0 kg</strong></div>';
    echo '<div><span>Katoti</span><strong id="sumKatoti">0 kg</strong></div>';
    echo '<div><span>Net Weight</span><strong id="sumNet">0 kg</strong></div>';
    echo '<div><span>Total Bill</span><strong id="sumBill">Rs. 0</strong></div>';
    echo '<div><span>Net Payable</span><strong id="sumPayable">Rs. 0</strong></div>';
    echo '<div><span>Remaining</span><strong id="sumRem">Rs. 0</strong></div>';
    echo '</div>';

    echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Create Purchase</button></div>';
    echo '</form></dialog>';

    $prodOptions = '';
    foreach ($products as $p) {
        $prodOptions .= '<option value="' . h($p['id']) . '" data-rate="' . h($p['purchase_rate']) . '">' . h($p['name']) . '</option>';
    }

    echo '<script>
var purchaseProductOptions = ' . json_encode($prodOptions) . ';
function addPurchaseItem() {
  var c = document.getElementById("purchaseItemsContainer");
  var row = document.createElement("div");
  row.className = "form-grid-3";
  row.style.cssText = "grid-template-columns:2fr 1fr 1fr 1.2fr auto;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  row.innerHTML = \'<label>Product<select name="item_product_id[]" onchange="fillPurchaseRate(this)">\' + purchaseProductOptions + \'</select></label>\' +
    \'<label>Mann<input type="number" step="0.01" name="item_mann[]" value="0" oninput="syncPurchaseMann(this)"></label>\' +
    \'<label>KG<input type="number" step="0.01" name="item_kg[]" value="0" oninput="syncPurchaseKg(this)"></label>\' +
    \'<label>Rate/Mann<input type="number" step="0.01" name="item_rate[]" value="0" oninput="recalcPurchase()"></label>\' +
    \'<button type="button" class="btn-icon danger" onclick="this.parentElement.remove();recalcPurchase()">×</button>\';
  c.appendChild(row);
  fillPurchaseRate(row.querySelector("select"));
}
function syncPurchaseMann(inp) {
  var row = inp.closest("div");
  var m = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="item_kg[]"]\').value = +(m * 40).toFixed(2);
  recalcPurchase();
}
function syncPurchaseKg(inp) {
  var row = inp.closest("div");
  var kg = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="item_mann[]"]\').value = +(kg / 40).toFixed(2);
  recalcPurchase();
}
function fillPurchaseRate(sel) {
  var opt = sel.options[sel.selectedIndex];
  var rateInput = sel.closest("div").querySelector(\'input[name="item_rate[]"]\');
  if (opt && rateInput && (!rateInput.value || rateInput.value === "0")) {
    rateInput.value = opt.getAttribute("data-rate") || "0";
  }
  recalcPurchase();
}
function recalcPurchase() {
  var grossKg = 0, grossBill = 0;
  document.querySelectorAll("#purchaseItemsContainer > div").forEach(function(row) {
    var totalKg = parseFloat(row.querySelector(\'input[name="item_kg[]"]\').value) || 0;
    var rate = parseFloat(row.querySelector(\'input[name="item_rate[]"]\').value) || 0;
    grossKg += totalKg;
    grossBill += (totalKg / 40) * rate;
  });
  var katotiPerMann = parseFloat(document.getElementById("pKatoti").value) || 0;
  var katotiKg = (grossKg / 40) * katotiPerMann;
  var netKg = Math.max(0, grossKg - katotiKg);
  var netRatio = grossKg > 0 ? (netKg / grossKg) : 1;
  var netBill = grossBill * netRatio;
  var maz = parseFloat(document.getElementById("pMazdori").value) || 0;
  var kanta = parseFloat(document.getElementById("pKanta").value) || 0;
  var rent = parseFloat(document.getElementById("pRent").value) || 0;
  var paid = parseFloat(document.getElementById("pPaid").value) || 0;
  var payable = Math.max(0, netBill - maz - kanta - rent);
  var rem = Math.max(0, payable - paid);
  document.getElementById("sumGross").textContent = grossKg.toFixed(0) + " kg (" + (grossKg/40).toFixed(2) + " Mann)";
  document.getElementById("sumKatoti").textContent = katotiKg.toFixed(1) + " kg";
  document.getElementById("sumNet").textContent = netKg.toFixed(0) + " kg (" + (netKg/40).toFixed(2) + " Mann)";
  document.getElementById("sumBill").textContent = "Rs. " + Math.round(netBill).toLocaleString();
  document.getElementById("sumPayable").textContent = "Rs. " + Math.round(payable).toLocaleString();
  document.getElementById("sumRem").textContent = "Rs. " + Math.round(rem).toLocaleString();
}
addPurchaseItem();
</script>';

    echo '<dialog class="modal" id="purEditModal"><div class="modal-head"><h2 id="purEditTitle">Edit Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="pe_id">';
    echo '<div class="form-grid"><label>Farmer<select name="supplier_id" id="pe_supplier_id" required>';
    foreach ($suppliers as $s) echo '<option value="' . h($s['id']) . '">' . h($s['name']) . '</option>';
    echo '</select></label><label>Date<input type="date" name="purchase_date" id="pe_purchase_date" required></label><label>Vehicle<select name="vehicle_id" id="pe_vehicle_id"><option value="">No Vehicle</option>';
    foreach ($vehicles as $v) echo '<option value="' . h($v['id']) . '">' . h($v['name']) . '</option>';
    echo '</select></label><label>Katoti / Mann (kg)<input type="number" step="0.01" name="katoti_per_mann" id="pe_katoti_per_mann"></label><label>Mazdori (Rs.)<input type="number" step="0.01" name="mazdori" id="pe_mazdori"></label><label>Computer Kanta (Rs.)<input type="number" step="0.01" name="computer_kanta" id="pe_computer_kanta"></label><label>Transport Rent (Rs.)<input type="number" step="0.01" name="transport_rent" id="pe_transport_rent"></label><label>Paid Amount (Rs.)<input type="number" step="0.01" name="paid_amount" id="pe_paid_amount"></label></div>';
    echo '<label>Notes<input type="text" name="notes" id="pe_notes"></label>';
    echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Update Purchase</button></div></form></dialog>';
    echo '<script>
function openPurEdit(r){
  document.getElementById("purEditTitle").textContent="Edit " + (r.invoice_number||"Purchase");
  ["id","supplier_id","vehicle_id","purchase_date","katoti_per_mann","mazdori","computer_kanta","transport_rent","paid_amount","notes"].forEach(function(k){
    var el=document.getElementById("pe_"+k); if(el) el.value=r[k]||"";
  });
  openModal("purEditModal");
}
</script>';

    Layout::end();
    return true;
}
