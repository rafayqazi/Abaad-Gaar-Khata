<?php
declare(strict_types=1);

function handleInventoryRoute(string $route): bool
{
    if (!in_array($route, ['/flour-inventory', '/inventory'], true)) {
        return false;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $action = $_POST['action'] ?? 'create';
        if ($action === 'delete_product') {
            $id = (string)($_POST['id'] ?? '');
            $blockReason = Services::canDelete('products', $id);
            if ($blockReason !== null) {
                setFlash($blockReason, 'error');
                redirect('flour-inventory');
            }
            CsvStore::softDelete('products', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted product');
            setFlash('Product moved to Recycle Bin.');
        } elseif ($action === 'update_product') {
            CsvStore::update('products', (string)($_POST['id'] ?? ''), [
                'name' => trim((string)($_POST['name'] ?? '')),
                'opening_stock_kg' => (string)(float)($_POST['opening_stock_kg'] ?? 0),
                'purchase_rate' => (string)(float)($_POST['purchase_rate'] ?? 0),
                'sale_rate' => (string)(float)($_POST['sale_rate'] ?? 0),
                'active' => isset($_POST['active']) ? '1' : '0',
            ]);
            setFlash('Product updated.');
        } else {
            CsvStore::insert('products', [
                'name' => trim((string)($_POST['name'] ?? '')),
                'category' => 'flour',
                'opening_stock_kg' => (string)(float)($_POST['opening_stock_kg'] ?? 0),
                'purchase_rate' => (string)(float)($_POST['purchase_rate'] ?? 0),
                'sale_rate' => (string)(float)($_POST['sale_rate'] ?? 0),
                'active' => isset($_POST['active']) ? '1' : '0',
            ]);
            setFlash('Product added to Final Inventory.');
        }
        redirect('flour-inventory');
    }

    $range = periodRange();
    $moveFilter = $_GET['type'] ?? 'all';
    $summary = Services::getInventorySummary('flour', $range);
    $productsMap = Services::indexBy($summary['products']);
    $movements = array_values(array_filter($summary['movements'], function ($m) use ($moveFilter) {
        if ($moveFilter === 'in') return ($m['movement_type'] ?? '') === 'in';
        if ($moveFilter === 'out') return ($m['movement_type'] ?? '') === 'out';
        return true;
    }));

    Layout::start('Final Inventory', '/flour-inventory');
    echo Layout::pageHeader(
        'Final Inventory',
        'Stock in maund & kg — purchases add, sales deduct',
        '<button type="button" class="btn-primary" onclick="openProdCreate()">' . Layout::icon('plus', 16) . ' Add Product</button>'
    );
    echo Layout::periodBar('/flour-inventory', $range);

    echo '<div class="kpi-grid">';
    echo '<div class="kpi-card"><div><span>Total Stock</span><strong>' . h(formatMannKg($summary['total_stock_kg'])) . '</strong><small>' . number_format($summary['total_stock_kg'], 0) . ' KG</small></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Total In</span><strong>' . h(formatMannKg($summary['total_in_kg'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Total Sold</span><strong>' . h(formatMannKg($summary['total_out_kg'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
    echo '<div class="kpi-card"><div><span>Stock Value</span><strong>' . h(money($summary['stock_value'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
    echo '</div>';

    echo '<h3 style="margin:0 0 12px">Products</h3>';
    echo '<div class="data-grid" style="margin-bottom:20px">';
    foreach ($summary['products'] as $p) {
        $stk = (float)$p['current_stock_kg'];
        echo '<article class="entity-card" data-search-item>';
        echo '<div class="entity-head"><div class="avatar">' . h(strtoupper(substr($p['name'], 0, 1))) . '</div><div class="entity-title"><strong>' . h($p['name']) . '</strong><span>Purchase: ' . h(money($p['purchase_rate'])) . '/M • Sale: ' . h(money($p['sale_rate'])) . '/M</span></div></div>';
        echo '<div class="entity-stats" style="grid-template-columns:1fr 1fr"><div><span>Current Stock</span><strong>' . h(formatMannKg($stk)) . '</strong></div><div><span>Weight (KG)</span><strong>' . number_format($stk, 0) . ' KG</strong></div></div>';
        $pJson = h(json_encode($p, JSON_UNESCAPED_UNICODE));
        echo '<div class="entity-actions"><button type="button" class="btn-icon" title="Edit" onclick=\'openProdEdit(' . $pJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this product?"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_product"><input type="hidden" name="id" value="' . h($p['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></div>';
        echo '</article>';
    }
    echo '</div>';

    echo '<div class="toolbar"><h3 style="margin:0;margin-right:auto">Stock Movement History</h3>';
    foreach (['all' => 'All', 'in' => 'Stock In', 'out' => 'Stock Out'] as $k => $lbl) {
        $cls = $moveFilter === $k ? 'pill active' : 'pill';
        echo '<a class="' . $cls . '" href="flour-inventory?type=' . h($k) . '">' . h($lbl) . '</a>';
    }
    echo '</div>';

    if (empty($movements)) {
        echo '<div class="empty-state">No inventory movements recorded yet.</div>';
    } else {
        echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Product</th><th>Type</th><th>Quantity</th><th>Note</th></tr></thead><tbody>';
        foreach ($movements as $m) {
            $pname = $productsMap[(string)($m['product_id'] ?? '')]['name'] ?? ('Product #' . ($m['product_id'] ?? ''));
            $isIn = ($m['movement_type'] ?? '') === 'in';
            echo '<tr data-search-item><td>' . h($m['movement_at']) . '</td><td>' . h($pname) . '</td><td><span class="badge ' . ($isIn ? 'green' : 'amber') . '">' . ($isIn ? 'Stock In' : 'Stock Out') . '</span></td><td>' . h(formatMannKg((float)$m['kg'])) . '</td><td>' . h($m['note']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    echo '<dialog class="modal" id="prodModal"><div class="modal-head"><h2 id="prodModalTitle">Add Product</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
    echo '<form method="post" id="prodForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="prodAction" value="create"><input type="hidden" name="id" id="prodId" value="">';
    echo '<label>Product Name<input type="text" name="name" id="pr_name" required></label>';
    echo '<div class="form-grid"><label>Opening Stock (KG)<input type="number" step="0.01" name="opening_stock_kg" id="pr_opening_stock_kg" value="0"></label><label>Purchase Rate per Mann<input type="number" step="0.01" name="purchase_rate" id="pr_purchase_rate" value="0"></label><label>Sale Rate per Mann<input type="number" step="0.01" name="sale_rate" id="pr_sale_rate" value="0"></label><label style="display:flex;align-items:center;gap:8px;padding-top:22px"><input type="checkbox" name="active" id="pr_active" value="1" checked style="width:auto"> Active</label></div>';
    echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Product</button></div></form></dialog>';
    echo '<script>
function openProdCreate(){document.getElementById("prodModalTitle").textContent="Add Product";document.getElementById("prodAction").value="create";document.getElementById("prodId").value="";document.getElementById("prodForm").reset();document.getElementById("pr_active").checked=true;openModal("prodModal");}
function openProdEdit(r){document.getElementById("prodModalTitle").textContent="Edit Product";document.getElementById("prodAction").value="update_product";document.getElementById("prodId").value=r.id||"";["name","opening_stock_kg","purchase_rate","sale_rate"].forEach(function(k){var el=document.getElementById("pr_"+k);if(el)el.value=r[k]||"0";});document.getElementById("pr_active").checked=(r.active!=="0");openModal("prodModal");}
</script>';

    Layout::end();
    return true;
}
