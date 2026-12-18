<?php
declare(strict_types=1);

function handlePosSalesRoute(string $route): bool
{
    if (!in_array($route, ['/pos-flour', '/sales'], true)) {
        return false;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $action = $_POST['action'] ?? 'create';
        if ($action === 'delete') {
            $id = (string)($_POST['id'] ?? '');
            if (CsvStore::softDelete('sales_invoices', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted POS sale')) {
                CsvStore::deleteWhere('sale_items', fn($r) => (string)($r['sale_id'] ?? '') === $id);
                CsvStore::deleteWhere('inventory_movements', fn($r) => ($r['reference_type'] ?? '') === 'sale' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'sale' && (string)($r['reference_id'] ?? '') === $id);
                setFlash('Sale invoice moved to Recycle Bin.');
            }
            redirect('pos-flour');
        } elseif ($action === 'update') {
            $id = (string)($_POST['id'] ?? '');
            $inv = CsvStore::find('sales_invoices', $id);
            if ($inv) {
                $total = (float)($inv['total_amount'] ?? $inv['net_amount'] ?? 0);
                $disc = max(0.0, (float)($_POST['discount'] ?? 0));
                $paid = max(0.0, (float)($_POST['paid_amount'] ?? 0));
                $net = max(0.0, round($total - $disc, 2));
                $rem = max(0.0, round($net - $paid, 2));
                $status = $rem <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');
                CsvStore::update('sales_invoices', $id, [
                    'customer_id' => trim((string)($_POST['customer_id'] ?? $inv['customer_id'])),
                    'sale_date' => trim((string)($_POST['sale_date'] ?? $inv['sale_date'])),
                    'discount' => (string)$disc,
                    'net_amount' => (string)$net,
                    'paid_amount' => (string)$paid,
                    'remaining_amount' => (string)$rem,
                    'status' => $status,
                    'notes' => trim((string)($_POST['notes'] ?? '')),
                ]);
                setFlash('POS Sale ' . $inv['invoice_number'] . ' updated.');
            }
            redirect('pos-flour');
        } else {
            try {
                $inv = Services::createSale($_POST);
                setFlash('POS Sale ' . $inv['invoice_number'] . ' created.');
            } catch (Throwable $e) {
                setFlash($e->getMessage(), 'error');
            }
            redirect('pos-flour');
        }
    }

    $range = periodRange();
    $customers = Services::indexBy(CsvStore::read('customers'));
    $invSummary = Services::getInventorySummary('flour');
    $products = $invSummary['products'];
    $allSales = CsvStore::read('sales_invoices');
    $sales = array_values(array_filter($allSales, fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range)));

    $qtySold = array_sum(array_map(fn($r) => (float)($r['quantity_kg'] ?? 0), $sales));
    $salesVal = array_sum(array_map(fn($r) => (float)($r['net_amount'] ?? 0), $sales));
    $outstanding = array_sum(array_map(fn($r) => (float)($r['remaining_amount'] ?? 0), $sales));

    Layout::start('POS Sales', '/pos-flour');
    echo Layout::pageHeader(
        'POS Sales',
        'Sell by Maund (1 mann = 40 kg) — stock auto-deducts from inventory',
        '<a href="gana-sale" class="btn-muted">Gana Special Sale</a><button type="button" class="btn-primary" onclick="openModal(\'saleModal\')">' . Layout::icon('plus', 16) . ' New Sale</button>'
    );
    echo Layout::periodBar('/pos-flour', $range);

    echo '<div class="kpi-grid">';
    echo '<div class="kpi-card"><div><span>Total Sales</span><strong>' . count($sales) . '</strong></div><div class="kpi-icon">' . Layout::icon('shopping-bag', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Quantity Sold</span><strong>' . h(formatMannKg($qtySold)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Sales Value</span><strong>' . h(money($salesVal)) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Outstanding</span><strong>' . h(money($outstanding)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
    echo '</div>';

    echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search invoice or customer..." oninput="filterCurrentPage(this.value)"></div>';

    if (empty($sales)) {
        echo '<div class="empty-state">No POS sales found for this period.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>Invoice</th><th>Customer</th><th>Date</th><th>Quantity</th><th>Total</th><th>Paid</th><th>Balance</th><th>Status</th><th>Action</th></tr></thead><tbody>';
        foreach (array_reverse($sales) as $r) {
            $custName = $customers[(string)($r['customer_id'] ?? '')]['name'] ?? 'Unknown';
            $status = $r['status'] ?: (((float)$r['remaining_amount'] <= 0.01) ? 'Paid' : 'Unpaid');
            $badgeCls = $status === 'Paid' ? 'green' : ($status === 'Partial' ? 'amber' : 'red');
            $searchTxt = strtolower(($r['invoice_number'] ?? '') . ' ' . $custName);
            echo '<tr data-search-item data-search-text="' . h($searchTxt) . '">';
            echo '<td><strong>' . h($r['invoice_number']) . '</strong></td>';
            echo '<td>' . h($custName) . '</td>';
            echo '<td>' . h($r['sale_date']) . '</td>';
            echo '<td>' . h(formatMannKg((float)$r['quantity_kg'])) . '</td>';
            echo '<td><strong>' . h(money($r['net_amount'])) . '</strong></td>';
            echo '<td>' . h(money($r['paid_amount'])) . '</td>';
            echo '<td>' . h(money($r['remaining_amount'])) . '</td>';
            echo '<td><span class="badge ' . $badgeCls . '">' . h($status) . '</span></td>';
            $sJson = h(json_encode($r, JSON_UNESCAPED_UNICODE));
            echo '<td style="display:flex;gap:6px"><a href="pos-flour?print=' . h($r['id']) . '" class="btn-icon" title="View / Print">' . Layout::icon('printer', 14) . '</a><button type="button" class="btn-icon" title="Edit" onclick=\'openSaleEdit(' . $sJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this sale invoice?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button type="submit" class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    $printId = trim((string)($_GET['print'] ?? ''));
    if ($printId !== '') {
        $inv = CsvStore::find('sales_invoices', $printId);
        if ($inv) {
            $settings = appSettings();
            $cust = $customers[(string)($inv['customer_id'] ?? '')] ?? [];
            $items = array_filter(CsvStore::read('sale_items'), fn($it) => (string)($it['sale_id'] ?? '') === $printId);
            $prodMap = Services::indexBy(CsvStore::read('products'));
            echo '<dialog class="modal wide" open><div class="modal-head no-print"><h2>Sale Invoice ' . h($inv['invoice_number']) . '</h2><div style="display:flex;gap:8px"><button type="button" class="btn-primary" onclick="window.print()">' . Layout::icon('printer', 15) . ' Print</button><a href="pos-flour" class="btn-icon">' . Layout::icon('x', 16) . '</a></div></div>';
            echo '<div style="border:1px solid var(--border);border-radius:10px;padding:18px">';
            echo '<div style="display:flex;justify-content:space-between;border-bottom:2px solid var(--border);padding-bottom:10px;margin-bottom:12px"><div><h3 style="margin:0;color:var(--primary)">' . h($settings['company_name']) . '</h3><small style="color:var(--muted)">' . h($settings['invoice_header']) . ' • ' . h($settings['phone']) . '</small></div><div style="text-align:right"><strong>' . h($inv['invoice_number']) . '</strong><br><small>' . h($inv['sale_date']) . '</small></div></div>';
            echo '<p style="margin:0 0 12px"><strong>Customer:</strong> ' . h($cust['name'] ?? 'Unknown') . ' &nbsp; | &nbsp; <strong>Phone:</strong> ' . h($cust['phone'] ?? '—') . '</p>';
            echo '<div class="table-wrap" style="box-shadow:none"><table><thead><tr><th>Product</th><th>Mann</th><th>KG</th><th>Total KG</th><th>Rate/Mann</th><th>Line Total</th></tr></thead><tbody>';
            foreach ($items as $it) {
                echo '<tr><td>' . h($prodMap[(string)$it['product_id']]['name'] ?? 'Item') . '</td><td>' . h($it['mann']) . '</td><td>' . h($it['extra_kg']) . '</td><td>' . h($it['kg']) . ' kg</td><td>' . h(money($it['rate_per_mann'])) . '</td><td>' . h(money($it['line_total'])) . '</td></tr>';
            }
            echo '</tbody></table></div>';
            echo '<div class="calc-summary" style="margin-top:12px"><div><span>Total Qty</span><strong>' . h($inv['quantity_kg']) . ' kg</strong></div><div><span>Discount</span><strong>' . h(money($inv['discount'])) . '</strong></div><div><span>Net Amount</span><strong>' . h(money($inv['net_amount'])) . '</strong></div><div><span>Paid</span><strong>' . h(money($inv['paid_amount'])) . '</strong></div><div><span>Balance</span><strong>' . h(money($inv['remaining_amount'])) . '</strong></div></div>';
            echo '<p style="margin:12px 0 0;font-size:12px;color:var(--muted);text-align:center">' . h($settings['invoice_footer']) . '</p>';
            echo '</div></dialog>';
        }
    }

    // New Sale Modal
    echo '<dialog class="modal wide" id="saleModal"><div class="modal-head"><h2>New POS Sale</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="create">';
    echo '<div class="form-grid">';
    echo '<label>Customer (Required)<select name="customer_id" required><option value="">Select Customer</option>';
    foreach ($customers as $c) {
        echo '<option value="' . h($c['id']) . '">' . h($c['name']) . '</option>';
    }
    echo '</select></label>';
    echo '<label>Date<input type="date" name="sale_date" value="' . h(date('Y-m-d')) . '" required></label>';
    echo '</div>';

    echo '<div style="display:flex;justify-content:space-between;align-items:center"><strong>Items</strong><button type="button" class="btn-muted" onclick="addSaleItem()">+ Add Item</button></div>';
    echo '<div id="saleItemsContainer" style="display:grid;gap:8px"></div>';

    echo '<div class="form-grid-3">';
    echo '<label>Discount (Rs.)<input type="number" step="0.01" name="discount" id="sDiscount" value="0" oninput="recalcSale()"></label>';
    echo '<label>Paid Amount (Rs.)<input type="number" step="0.01" name="paid_amount" id="sPaid" value="0" oninput="recalcSale()"></label>';
    echo '<label>Notes<input type="text" name="notes" placeholder="Optional notes"></label>';
    echo '</div>';

    echo '<div class="calc-summary">';
    echo '<div><span>Total Quantity</span><strong id="sSumQty">0 kg</strong></div>';
    echo '<div><span>Total Bill</span><strong id="sSumBill">Rs. 0</strong></div>';
    echo '<div><span>Net Amount</span><strong id="sSumNet">Rs. 0</strong></div>';
    echo '<div><span>Remaining</span><strong id="sSumRem">Rs. 0</strong></div>';
    echo '</div>';

    echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Create Sale</button></div>';
    echo '</form></dialog>';

    $prodOptions = '';
    foreach ($products as $p) {
        $stk = (float)($p['current_stock_kg'] ?? 0);
        $prodOptions .= '<option value="' . h($p['id']) . '" data-rate="' . h($p['sale_rate']) . '">' . h($p['name']) . ' (Avail: ' . number_format($stk, 0) . ' kg)</option>';
    }

    echo '<script>
var saleProductOptions = ' . json_encode($prodOptions) . ';
function addSaleItem() {
  var c = document.getElementById("saleItemsContainer");
  var row = document.createElement("div");
  row.className = "form-grid-3";
  row.style.cssText = "grid-template-columns:2fr 1fr 1fr 1.2fr auto;align-items:end;background:var(--muted-surface);padding:8px;border-radius:10px";
  row.innerHTML = \'<label>Product<select name="item_product_id[]" onchange="fillSaleRate(this)">\' + saleProductOptions + \'</select></label>\' +
    \'<label>Mann<input type="number" step="0.01" name="item_mann[]" value="0" oninput="syncSaleMann(this)"></label>\' +
    \'<label>KG<input type="number" step="0.01" name="item_kg[]" value="0" oninput="syncSaleKg(this)"></label>\' +
    \'<label>Rate/Mann<input type="number" step="0.01" name="item_rate[]" value="0" oninput="recalcSale()"></label>\' +
    \'<button type="button" class="btn-icon danger" onclick="this.parentElement.remove();recalcSale()">×</button>\';
  c.appendChild(row);
  fillSaleRate(row.querySelector("select"));
}
function syncSaleMann(inp) {
  var row = inp.closest("div");
  var m = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="item_kg[]"]\').value = +(m * 40).toFixed(2);
  recalcSale();
}
function syncSaleKg(inp) {
  var row = inp.closest("div");
  var kg = parseFloat(inp.value) || 0;
  row.querySelector(\'input[name="item_mann[]"]\').value = +(kg / 40).toFixed(2);
  recalcSale();
}
function fillSaleRate(sel) {
  var opt = sel.options[sel.selectedIndex];
  var rateInput = sel.closest("div").querySelector(\'input[name="item_rate[]"]\');
  if (opt && rateInput && (!rateInput.value || rateInput.value === "0")) {
    rateInput.value = opt.getAttribute("data-rate") || "0";
  }
  recalcSale();
}
function recalcSale() {
  var totalKg = 0, bill = 0;
  document.querySelectorAll("#saleItemsContainer > div").forEach(function(row) {
    var tkg = parseFloat(row.querySelector(\'input[name="item_kg[]"]\').value) || 0;
    var rate = parseFloat(row.querySelector(\'input[name="item_rate[]"]\').value) || 0;
    totalKg += tkg;
    bill += (tkg / 40) * rate;
  });
  var disc = parseFloat(document.getElementById("sDiscount").value) || 0;
  var paid = parseFloat(document.getElementById("sPaid").value) || 0;
  var net = Math.max(0, bill - disc);
  var rem = Math.max(0, net - paid);
  document.getElementById("sSumQty").textContent = totalKg.toFixed(0) + " kg (" + (totalKg/40).toFixed(2) + " Mann)";
  document.getElementById("sSumBill").textContent = "Rs. " + Math.round(bill).toLocaleString();
  document.getElementById("sSumNet").textContent = "Rs. " + Math.round(net).toLocaleString();
  document.getElementById("sSumRem").textContent = "Rs. " + Math.round(rem).toLocaleString();
}
addSaleItem();
</script>';

    echo '<dialog class="modal" id="saleEditModal"><div class="modal-head"><h2 id="saleEditTitle">Edit Sale</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="se_id">';
    echo '<div class="form-grid"><label>Customer<select name="customer_id" id="se_customer_id" required>';
    foreach ($customers as $c) echo '<option value="' . h($c['id']) . '">' . h($c['name']) . '</option>';
    echo '</select></label><label>Date<input type="date" name="sale_date" id="se_sale_date" required></label><label>Discount (Rs.)<input type="number" step="0.01" name="discount" id="se_discount"></label><label>Paid Amount (Rs.)<input type="number" step="0.01" name="paid_amount" id="se_paid_amount"></label></div>';
    echo '<label>Notes<input type="text" name="notes" id="se_notes"></label>';
    echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Update Sale</button></div></form></dialog>';
    echo '<script>
function openSaleEdit(r){
  document.getElementById("saleEditTitle").textContent="Edit " + (r.invoice_number||"Sale");
  ["id","customer_id","sale_date","discount","paid_amount","notes"].forEach(function(k){
    var el=document.getElementById("se_"+k); if(el) el.value=r[k]||"";
  });
  openModal("saleEditModal");
}
</script>';

    Layout::end();
    return true;
}
