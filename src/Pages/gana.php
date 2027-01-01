<?php
declare(strict_types=1);

// Gana/Cotton route module - loaded by index.php.

function resolvePendingGanaVehicle(array $post, string $transporterId): string
{
    $vehicleId = trim((string)($post['vehicle_id'] ?? ''));
    if ($vehicleId !== '__new_vehicle__') {
        return $vehicleId;
    }
    $registrationNumber = trim((string)($post['pending_vehicle_number'] ?? ''));
    $description = trim((string)($post['pending_vehicle_description'] ?? ''));
    if ($transporterId === '' || $registrationNumber === '') {
        return '';
    }
    foreach (CsvStore::read('vehicles') as $vehicle) {
        if ((string)($vehicle['transporter_id'] ?? '') === $transporterId
            && strcasecmp(trim((string)($vehicle['registration_number'] ?? '')), $registrationNumber) === 0) {
            CsvStore::update('vehicles', (string)$vehicle['id'], [
                'registration_number' => $registrationNumber,
                'description' => $description,
                'active' => '1',
            ]);
            return (string)$vehicle['id'];
        }
    }
    $vehicle = CsvStore::insert('vehicles', [
        'transporter_id' => $transporterId,
        'registration_number' => $registrationNumber,
        'description' => $description,
        'color' => '#059669',
    ]);
    return (string)$vehicle['id'];
}

function syncGanaMillEntries(array $purchase, array $supplierRows): void
{
    $purchaseId = (string)($purchase['id'] ?? '');
    $oldEntries = array_values(array_filter(
        CsvStore::read('gana_mill_entries'),
        fn($entry) => (string)($entry['gana_purchase_id'] ?? '') === $purchaseId
    ));
    $receivedBySupplierRow = [];
    foreach ($oldEntries as $entry) {
        $supplierRowId = (string)($entry['gana_purchase_supplier_id'] ?? '');
        if ($supplierRowId !== '') {
            $receivedBySupplierRow[$supplierRowId] = (float)($entry['received_amount'] ?? 0);
        }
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
        $rowByMill = (($row['transport_paid_by_mill'] ?? '0') === '1');
        $transportAmounts = Services::calculateGanaTransportAmounts(
            $netKg,
            (float)($row['transport_rent_per_mann'] ?? 0),
            (float)($row['transport_min_weight_mann'] ?? 0),
            $rowByMill
        );
        $transportShare = $rowByMill
            ? (float)$transportAmounts['mill_rent']
            : ((isset($row['transport_rent']) && $row['transport_rent'] !== '')
                ? round((float)$row['transport_rent'], 2)
                : ($index === array_key_last($allocatedRows)
                    ? round($transportRent - $transportAllocated, 2)
                    : round($totalNet > 0 ? $transportRent * ($netKg / $totalNet) : 0.0, 2)));
        if (!$rowByMill) {
            $transportAllocated += $transportShare;
        }
        $transportPaidShare = $rowByMill
            ? $transportShare
            : ((isset($row['transport_rent_paid']) && $row['transport_rent_paid'] !== '')
                ? round((float)$row['transport_rent_paid'], 2)
                : ($index === array_key_last($allocatedRows)
                    ? round($transportRentPaid - $transportPaidAllocated, 2)
                    : round($totalNet > 0 ? $transportRentPaid * ($netKg / $totalNet) : 0.0, 2)));
        if (!$rowByMill) {
            $transportPaidAllocated += $transportPaidShare;
        }
        $transportRemainingShare = max(0.0, round($transportShare - $transportPaidShare, 2));
        $purchaseAmount = isset($row['amount']) && $row['amount'] !== ''
            ? max(0.0, (float)$row['amount'])
            : round(($netKg / KG_PER_MANN) * $supplierRate, 2);
        $millAmount = round(($netKg / KG_PER_MANN) * $millRate, 2);
        $supplierId = (string)($row['supplier_id'] ?? '');
        $supplierRowId = (string)($row['id'] ?? '');
        $received = array_key_exists('mill_received_amount', $row)
            ? max(0.0, (float)$row['mill_received_amount'])
            : ($receivedBySupplierRow[$supplierRowId] ?? 0.0);
        $entry = CsvStore::insert('gana_mill_entries', [
            'gana_purchase_id' => $purchaseId,
            'gana_purchase_supplier_id' => (string)($row['id'] ?? ''),
            'mill_id' => (string)($purchase['mill_id'] ?? ''),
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
            'status' => Services::getMillReceiptStatus($received, $millAmount),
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

function getMillReceiptCashTransactions(array $payment, string $millId): array
{
    $paymentId = (string)($payment['id'] ?? '');
    $cashTransactions = CsvStore::read('cash_transactions');
    $linked = array_values(array_filter(
        $cashTransactions,
        fn($tx) => (string)($tx['reference_type'] ?? '') === 'settlement'
            && (string)($tx['reference_id'] ?? '') === $paymentId
    ));
    if (count($linked) > 1) {
        $matchingDetails = array_values(array_filter(
            $linked,
            fn($tx) => (string)($tx['date'] ?? '') === (string)($payment['payment_date'] ?? '')
                && abs((float)($tx['amount'] ?? 0) - (float)($payment['amount'] ?? 0)) <= 0.009
                && (string)($tx['description'] ?? '') === (string)($payment['note'] ?? '')
        ));
        if (!empty($matchingDetails)) {
            return $matchingDetails;
        }
    }
    if (!empty($linked)) {
        return $linked;
    }

    return array_values(array_filter(
        $cashTransactions,
        fn($tx) => (string)($tx['reference_type'] ?? '') === 'settlement'
            && (string)($tx['reference_id'] ?? '') === $millId
            && (string)($tx['type'] ?? '') === 'in'
            && (string)($tx['date'] ?? '') === (string)($payment['payment_date'] ?? '')
            && abs((float)($tx['amount'] ?? 0) - (float)($payment['amount'] ?? 0)) <= 0.009
            && (
                (string)($tx['description'] ?? '') === (string)($payment['note'] ?? '')
                || in_array((string)($tx['category'] ?? ''), ['Gana Mill Receipt', 'Ledger Payment'], true)
            )
    ));
}

function renderGanaPurchaseInvoice(array $purchase): void
{
    $purchaseId = (string)($purchase['id'] ?? '');
    $supplierRows = array_values(array_filter(
        CsvStore::read('gana_purchase_suppliers'),
        fn($row) => (string)($row['gana_purchase_id'] ?? '') === $purchaseId
    ));
    $suppliers = Services::indexBy(CsvStore::read('suppliers'));
    $vehicles = Services::indexBy(CsvStore::read('vehicles'));
    $mills = Services::indexBy(CsvStore::read('mills'));
    $transporters = Services::indexBy(CsvStore::read('transporters'));
    $millEntriesBySupplierRow = [];
    $millTotal = 0.0;
    foreach (CsvStore::read('gana_mill_entries') as $entry) {
        if ((string)($entry['gana_purchase_id'] ?? '') !== $purchaseId) {
            continue;
        }
        $supplierRowId = (string)($entry['gana_purchase_supplier_id'] ?? '');
        if ($supplierRowId !== '') {
            $millEntriesBySupplierRow[$supplierRowId] = $entry;
        }
        $millTotal += (float)($entry['mill_amount'] ?? 0);
    }

    if (empty($supplierRows)) {
        $supplierRows[] = [
            'id' => '',
            'supplier_id' => '',
            'vehicle_id' => (string)($purchase['vehicle_id'] ?? ''),
            'gross_kg' => (string)($purchase['total_gross_kg'] ?? 0),
            'net_kg' => (string)($purchase['total_net_kg'] ?? 0),
            'rate_per_mann' => '0',
            'mill_rate_per_mann' => '0',
            'amount' => (string)($purchase['total_amount'] ?? 0),
            'paid_amount' => (string)($purchase['paid_amount'] ?? 0),
            'transport_paid_by_mill' => (string)($purchase['transport_paid_by_mill'] ?? '0'),
            'transport_rent' => (string)($purchase['transport_rent'] ?? 0),
            'transport_rent_paid' => (string)($purchase['transport_rent_paid'] ?? 0),
        ];
    }

    if ($millTotal <= 0) {
        foreach ($supplierRows as $row) {
            $millTotal += ((float)($row['net_kg'] ?? 0) / KG_PER_MANN) * (float)($row['mill_rate_per_mann'] ?? 0);
        }
    }

    $settings = appSettings();
    $companyName = trim((string)($settings['company_name'] ?? ''));
    if ($companyName === '') {
        $companyName = APP_TITLE;
    }
    $companyPhone = trim((string)($settings['phone'] ?? ''));
    $companyLogo = trim((string)($settings['company_logo'] ?? ''));
    $millName = $mills[(string)($purchase['mill_id'] ?? '')]['name'] ?? '—';
    $transporterName = $transporters[(string)($purchase['transporter_id'] ?? '')]['name'] ?? '—';
    $supplierGrossTotal = (float)($purchase['total_amount'] ?? 0);
    $supplierTotal = array_sum(array_map(fn($row) => (float)($row['amount'] ?? 0), $supplierRows));
    $supplierPaid = (float)($purchase['paid_amount'] ?? 0);
    $supplierBalance = max(0.0, $supplierTotal - $supplierPaid);
    $title = storeLabel('Gana Purchase Invoice', 'Cotton Purchase Invoice');

    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base href="' . h(appBase()) . '"><title>' . h($title . ' ' . ($purchase['invoice_number'] ?? '')) . '</title>';
    echo <<<'HTML'
<style>
*{box-sizing:border-box}
body{margin:0;background:#edf4f0;color:#17352c;font:14px/1.45 Arial,"Segoe UI",sans-serif}
.invoice{max-width:1180px;margin:26px auto;padding:26px;background:#fff;border:1px solid #d6e7de;border-radius:18px;box-shadow:0 12px 35px rgba(13,71,52,.10)}
.print-actions{display:flex;justify-content:flex-end;gap:8px;max-width:1180px;margin:18px auto 0}
.print-actions button{border:0;border-radius:9px;padding:10px 16px;font-weight:700;cursor:pointer;background:#08744d;color:#fff}
.print-actions .close{background:#e8f1ed;color:#174b38}
.invoice-header{display:flex;justify-content:space-between;align-items:center;gap:20px;padding:24px 28px;border-radius:15px;color:#fff;background:linear-gradient(120deg,#07543b,#087b61 68%,#159a75)}
.brand{display:flex;align-items:center;gap:14px}
.brand img{max-width:72px;max-height:58px;object-fit:contain;background:#fff;border-radius:10px;padding:5px}
.brand-name{font-size:21px;font-weight:800;letter-spacing:.02em}
.brand-meta{margin-top:4px;color:#d9f4e8;font-size:12px}
.invoice-title{text-align:right}
.invoice-title small{display:block;color:#b9ead5;font-weight:700;letter-spacing:.14em;text-transform:uppercase}
.invoice-title h1{margin:4px 0;font-size:26px;letter-spacing:.04em}
.invoice-title strong{display:inline-block;margin-top:3px;padding:6px 11px;border:1px solid rgba(255,255,255,.35);border-radius:8px;background:rgba(255,255,255,.12);font-size:13px}
.parent-summary{display:flex;justify-content:space-between;align-items:center;gap:15px;margin:18px 0 12px;padding:12px 16px;border:1px solid #cfe5da;border-left:5px solid #0b815b;border-radius:10px;background:#f4faf7}
.parent-summary strong{font-size:14px}
.parent-summary span{color:#567166;font-size:12px}
.meta-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:12px 0 16px}
.meta-card{padding:12px 14px;border:1px solid #e0ebe5;border-radius:10px;background:#fbfdfc}
.meta-card small{display:block;color:#6b8177;font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
.meta-card strong{display:block;margin-top:5px;color:#173f32;font-size:14px}
.totals-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:12px 0 22px}
.total-card{padding:13px 15px;border-radius:11px;border:1px solid #d9eae1;background:#eff8f3}
.total-card:nth-child(2){background:#eef6ff;border-color:#d6e6f5}
.total-card:nth-child(3){background:#fff7e8;border-color:#f0e2c5}
.total-card:nth-child(4){background:#f4f0ff;border-color:#e3daf5}
.total-card small{display:block;color:#63776e;font-size:10px;font-weight:800;letter-spacing:.06em;text-transform:uppercase}
.total-card strong{display:block;margin-top:5px;color:#174d3b;font-size:18px}
.section-heading{display:flex;justify-content:space-between;align-items:end;gap:10px;margin:8px 0 9px}
.section-heading h2{margin:0;color:#14543d;font-size:16px}
.section-heading span{color:#6e8178;font-size:11px}
.table-wrap{overflow:hidden;border:1px solid #dce8e2;border-radius:12px}
table{width:100%;border-collapse:collapse}
thead{background:#e5f2eb}
th{padding:10px 8px;color:#245841;text-align:left;font-size:9px;letter-spacing:.04em;text-transform:uppercase}
td{padding:11px 8px;border-top:1px solid #e7efeb;font-size:11px;vertical-align:middle}
tbody tr:nth-child(even){background:#fbfdfc}
tfoot{background:#f0f7f3;font-weight:800}
tfoot td{border-top:2px solid #bfd8ca}
.row-no{color:#07805b;font-weight:800}
.supplier-name{display:block;font-weight:700}
.muted{display:block;margin-top:3px;color:#71837b;font-size:10px}
.paid-by-mill{color:#bd3434;font-weight:800}
.urdu-note{margin:18px 0 12px;padding:11px 14px;border:1px solid #efd9a8;border-right:4px solid #d5a333;border-radius:9px;background:#fff9e9;color:#6a4b11;text-align:right;font-family:"Noto Nastaliq Urdu","Noto Naskh Arabic","Jameel Noori Nastaleeq",serif;font-size:14px}
.print-footer{margin-top:16px;padding-top:10px;color:#657970;text-align:center;font-size:10px}
.print-footer-line{height:2px;margin-bottom:8px;background:linear-gradient(90deg,#0b7b56,#d7b24a,#0b7b56)}
@media(max-width:800px){.invoice{margin:10px;padding:14px}.invoice-header{padding:17px;align-items:flex-start}.meta-grid,.totals-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.table-wrap{overflow-x:auto}table{min-width:880px}}
@page{size:A4 landscape;margin:0}
@media print{body{background:#fff;-webkit-print-color-adjust:exact;print-color-adjust:exact}.invoice{max-width:none;margin:0;padding:10mm;border:0;border-radius:0;box-shadow:none;-webkit-box-decoration-break:clone;box-decoration-break:clone}.print-actions{display:none}.table-wrap{overflow:visible}.invoice-summary{break-inside:avoid;page-break-inside:avoid}.invoice-details{break-before:page;page-break-before:always}.invoice-header,.meta-card,.total-card,.urdu-note,thead,tfoot{-webkit-print-color-adjust:exact;print-color-adjust:exact}thead{display:table-header-group}tr{break-inside:avoid;page-break-inside:avoid}}
</style></head><body>
<div class="print-actions"><button type="button" onclick="window.print()">Print / Save as PDF</button><button type="button" class="close" onclick="window.close()">Close</button></div>
<main class="invoice">
HTML;
    echo '<section class="invoice-summary">';
    echo '<header class="invoice-header"><div class="brand">';
    if ($companyLogo !== '') {
        echo '<img src="' . h($companyLogo) . '" alt="">';
    }
    echo '<div><div class="brand-name">' . h($companyName) . '</div><div class="brand-meta">' . h(storeLabel('Gana Purchase Record', 'Cotton Purchase Record'));
    if ($companyPhone !== '') {
        echo ' &nbsp;|&nbsp; ' . h($companyPhone);
    }
    echo '</div></div></div><div class="invoice-title"><small>Parent Invoice</small><h1>' . h($title) . '</h1><strong>' . h($purchase['invoice_number'] ?? '') . '</strong></div></header>';
    echo '<div class="parent-summary"><strong>Parent invoice: ' . h($purchase['invoice_number'] ?? '') . '</strong><span>Includes ' . count($supplierRows) . ' child vehicle ' . (count($supplierRows) === 1 ? 'entry' : 'entries') . '</span></div>';
    echo '<section class="meta-grid"><div class="meta-card"><small>Purchase Date</small><strong>' . h($purchase['purchase_date'] ?? '') . '</strong></div><div class="meta-card"><small>Mill / Destination</small><strong>' . h($millName) . '</strong></div><div class="meta-card"><small>Transporter</small><strong>' . h($transporterName) . '</strong></div><div class="meta-card"><small>Status</small><strong>' . h($purchase['status'] ?? 'Active') . '</strong></div></section>';
    echo '<section class="totals-grid"><div class="total-card"><small>Parent Net Quantity</small><strong>' . h(formatMannKg((float)($purchase['total_net_kg'] ?? 0))) . '</strong></div><div class="total-card"><small>Supplier Payable</small><strong>' . h(money($supplierTotal)) . '</strong><span class="muted">Gross Bill ' . h(money($supplierGrossTotal)) . ' · Paid ' . h(money($supplierPaid)) . ' · Balance ' . h(money($supplierBalance)) . '</span></div><div class="total-card"><small>Mill Bill</small><strong>' . h(money($millTotal)) . '</strong></div><div class="total-card"><small>Transport Rent / Paid</small><strong>' . h(money($purchase['transport_rent'] ?? 0)) . '</strong><span class="muted">Paid ' . h(money($purchase['transport_rent_paid'] ?? 0)) . '</span></div></section>';
    echo '</section><section class="invoice-details"><div class="section-heading"><h2>Child Vehicle Details</h2><span>All rows belong to parent invoice ' . h($purchase['invoice_number'] ?? '') . '</span></div><div class="table-wrap"><table><thead><tr><th>#</th><th>Supplier</th><th>Vehicle</th><th>Net Quantity</th><th>Supplier Rate</th><th>Supplier Payable</th><th>Mill Rate</th><th>Mill Bill</th><th>Transport</th></tr></thead><tbody>';
    $supplierAmountTotal = 0.0;
    $millAmountTotal = 0.0;
    foreach ($supplierRows as $index => $row) {
        $supplierId = (string)($row['supplier_id'] ?? '');
        $vehicleId = (string)($row['vehicle_id'] ?? ($purchase['vehicle_id'] ?? ''));
        $supplierName = $suppliers[$supplierId]['name'] ?? '—';
        $vehicle = $vehicles[$vehicleId] ?? [];
        $vehicleNumber = trim((string)($vehicle['registration_number'] ?? ''));
        $netKg = (float)($row['net_kg'] ?? $row['gross_kg'] ?? 0);
        $supplierAmount = (float)($row['amount'] ?? 0);
        $supplierGrossBill = round(($netKg / KG_PER_MANN) * (float)($row['rate_per_mann'] ?? 0), 2);
        $millRate = (float)($row['mill_rate_per_mann'] ?? 0);
        $supplierRowId = (string)($row['id'] ?? '');
        $millEntry = $millEntriesBySupplierRow[$supplierRowId] ?? null;
        $millAmount = $millEntry
            ? (float)($millEntry['mill_amount'] ?? 0)
            : round(($netKg / KG_PER_MANN) * $millRate, 2);
        $transportByMill = (string)($row['transport_paid_by_mill'] ?? $purchase['transport_paid_by_mill'] ?? '0') === '1';
        $transportAmounts = Services::calculateGanaTransportAmounts(
            $netKg,
            (float)($row['transport_rent_per_mann'] ?? 0),
            (float)($row['transport_min_weight_mann'] ?? 0),
            $transportByMill
        );
        $appliedShortfallPenalty = min(
            (float)$transportAmounts['supplier_penalty'],
            max(0.0, round($supplierGrossBill - $supplierAmount, 2))
        );
        $transportText = $transportByMill
            ? '<span class="paid-by-mill">Mill paid actual load: ' . h(money($transportAmounts['mill_rent'])) . '</span>'
                . ($appliedShortfallPenalty > 0.009
                    ? '<span class="muted">Supplier shortfall: ' . h(money($appliedShortfallPenalty)) . '</span>'
                    : '')
            : h(money($row['transport_rent'] ?? 0)) . '<span class="muted">Paid ' . h(money($row['transport_rent_paid'] ?? 0)) . '</span>';
        $supplierAmountTotal += $supplierAmount;
        $millAmountTotal += $millAmount;
        echo '<tr><td class="row-no">' . str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) . '</td><td><span class="supplier-name">' . h($supplierName) . '</span></td><td><span class="muted">' . h($vehicleNumber !== '' ? $vehicleNumber : 'Vehicle number not set') . '</span></td><td>' . h(formatMannKg($netKg)) . '</td><td>' . h(money($row['rate_per_mann'] ?? 0)) . '</td><td><strong>' . h(money($supplierAmount)) . '</strong><span class="muted">Gross ' . h(money($supplierGrossBill)) . ' · Shortfall deducted ' . h(money($appliedShortfallPenalty)) . '</span></td><td>' . h(money($millRate)) . '</td><td><strong>' . h(money($millAmount)) . '</strong></td><td>' . $transportText . '</td></tr>';
    }
    echo '</tbody><tfoot><tr><td colspan="3">Parent invoice totals</td><td>' . h(formatMannKg((float)($purchase['total_net_kg'] ?? 0))) . '</td><td></td><td>' . h(money($supplierTotal > 0 ? $supplierTotal : $supplierAmountTotal)) . '</td><td></td><td>' . h(money($millTotal > 0 ? $millTotal : $millAmountTotal)) . '</td><td>' . h(money($purchase['transport_rent'] ?? 0)) . '</td></tr></tfoot></table></div></section>';
    echo '<p class="urdu-note" dir="rtl" lang="ur">یہ انوائس سافٹ ویئر کے ذریعے تیار کی گئی ہے۔ اس میں غلطی ممکن ہے، براہِ کرم ادائیگی یا ریکارڈ سے پہلے تفصیلات کی تصدیق کر لیں۔</p>';
    echo Layout::printFooter();
    echo '</main><script>window.addEventListener("load",function(){window.setTimeout(function(){window.print();},250);});</script></body></html>';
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

            if ($action === 'create_mill') {
                $name = trim((string)($_POST['name'] ?? ''));
                if ($name === '') {
                    setFlash('Mill name is required.', 'error');
                } else {
                    CsvStore::insert('mills', [
                        'name' => $name,
                        'phone' => trim((string)($_POST['phone'] ?? '')),
                        'address' => trim((string)($_POST['address'] ?? '')),
                        'notes' => trim((string)($_POST['notes'] ?? '')),
                    ]);
                    setFlash('Mill created.');
                }
                redirect('gana-sale');
            }
            if ($action === 'update_mill') {
                $name = trim((string)($_POST['name'] ?? ''));
                if ($id !== '' && $name !== '') {
                    CsvStore::update('mills', $id, [
                        'name' => $name,
                        'phone' => trim((string)($_POST['phone'] ?? '')),
                        'address' => trim((string)($_POST['address'] ?? '')),
                        'notes' => trim((string)($_POST['notes'] ?? '')),
                    ]);
                    setFlash('Mill updated.');
                }
                redirect('gana-sale');
            }
            if ($action === 'delete_mill') {
                $block = Services::canDelete('mills', $id);
                if ($block !== null) {
                    setFlash($block, 'error');
                } elseif (CsvStore::softDelete('mills', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted mill')) {
                    setFlash('Mill moved to Recycle Bin.');
                }
                redirect('gana-sale');
            }
            if ($action === 'receive_mill') {
                $amt = max(0.0, (float)($_POST['amount'] ?? 0));
                $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
                $note = trim((string)($_POST['note'] ?? 'Mill payment received'));
                try {
                    Services::recordMillReceipt($id, $amt, $date, $note, currentUser()['name'] ?? 'Admin');
                    setFlash('Mill receipt recorded.');
                } catch (InvalidArgumentException $error) {
                    setFlash($error->getMessage(), 'error');
                }
                redirect('gana-sale?view=' . $id);
            }
            if ($action === 'update_mill_payment') {
                $paymentId = trim((string)($_POST['payment_id'] ?? ''));
                $payment = CsvStore::find('payments', $paymentId);
                $date = trim((string)($_POST['payment_date'] ?? ''));
                $amount = (float)($_POST['amount'] ?? 0);
                $note = trim((string)($_POST['note'] ?? ''));
                $millRec = CsvStore::find('mills', $id);
                if (!$millRec || !$payment || ($payment['party_type'] ?? '') !== 'mill' || (string)($payment['party_id'] ?? '') !== $id || ($payment['direction'] ?? '') !== 'in') {
                    setFlash('Mill receipt not found.', 'error');
                } elseif ($date === '' || $amount <= 0) {
                    setFlash('Enter a valid receipt date and an amount greater than zero.', 'error');
                } else {
                    $cashMatches = getMillReceiptCashTransactions($payment, $id);
                    if (count($cashMatches) > 1) {
                        setFlash('This receipt has multiple linked cash transactions. Resolve the duplicate cash links before editing it.', 'error');
                    } else {
                        $millBalance = (float)(Services::getAllMillStats()[$id]['balance'] ?? 0);
                        $maxAmount = max(0.0, $millBalance + (float)($payment['amount'] ?? 0));
                        if ($amount > $maxAmount + 0.009) {
                            setFlash('Receipt cannot exceed the mill bill balance available for this receipt of ' . money($maxAmount) . '.', 'error');
                        } else {
                            $paymentUpdated = CsvStore::update('payments', $paymentId, [
                                'amount' => (string)$amount,
                                'payment_date' => $date,
                                'note' => $note,
                            ]);
                            if (!$paymentUpdated) {
                                setFlash('Mill receipt could not be updated.', 'error');
                            } else {
                                $cashData = [
                                    'date' => $date,
                                    'type' => 'in',
                                    'amount' => (string)$amount,
                                    'account_type' => (string)($payment['account_type'] ?? 'cash'),
                                    'bank_account_id' => (string)($payment['bank_account_id'] ?? ''),
                                    'category' => 'Gana Mill Receipt',
                                    'party_name' => $millRec['name'] ?? 'Mill',
                                    'reference_type' => 'settlement',
                                    'reference_id' => $paymentId,
                                    'description' => $note,
                                ];
                                $cashUpdated = !empty($cashMatches)
                                    && CsvStore::update('cash_transactions', (string)$cashMatches[0]['id'], $cashData);
                                if (!$cashUpdated) {
                                    $cashData['created_by'] = currentUser()['name'] ?? 'Admin';
                                    CsvStore::insert('cash_transactions', $cashData);
                                }
                                setFlash('Mill receipt updated.');
                            }
                        }
                    }
                }
                redirect('gana-sale?view=' . $id);
            }
            if ($action === 'delete_mill_payment') {
                $paymentId = trim((string)($_POST['payment_id'] ?? ''));
                $payment = CsvStore::find('payments', $paymentId);
                if (!$payment || ($payment['party_type'] ?? '') !== 'mill' || (string)($payment['party_id'] ?? '') !== $id || ($payment['direction'] ?? '') !== 'in') {
                    setFlash('Mill receipt not found.', 'error');
                } else {
                    $cashMatches = getMillReceiptCashTransactions($payment, $id);
                    if (count($cashMatches) > 1) {
                        setFlash('This receipt has multiple linked cash transactions. Resolve the duplicate cash links before deleting it.', 'error');
                    } else {
                        if (!empty($cashMatches)) {
                            $cashId = (string)$cashMatches[0]['id'];
                            CsvStore::deleteWhere('cash_transactions', fn($tx) => (string)($tx['id'] ?? '') === $cashId);
                        }
                        CsvStore::deleteWhere('payments', fn($row) => (string)($row['id'] ?? '') === $paymentId);
                        setFlash('Mill receipt deleted.');
                    }
                }
                redirect('gana-sale?view=' . $id);
            }

            $entry = CsvStore::find('gana_mill_entries', $id);
            if (!$entry) {
                setFlash('Mill entry not found.', 'error');
                redirect('gana-sale');
            }
            if (!empty($entry['gana_purchase_id'])) {
                setFlash('Gana Purchase entries can only be edited or deleted from Gana Purchase.', 'error');
                redirect('gana-sale' . (!empty($entry['mill_id']) ? '?view=' . $entry['mill_id'] : ''));
            }
            if ($action === 'delete') {
                CsvStore::deleteWhere('cash_transactions', fn($r) => ($r['reference_type'] ?? '') === 'gana_mill_entry' && (string)($r['reference_id'] ?? '') === $id);
                CsvStore::softDelete('gana_mill_entries', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted mill entry');
                setFlash('Mill entry moved to Recycle Bin.');
                redirect('gana-sale' . (!empty($entry['mill_id']) ? '?view=' . $entry['mill_id'] : ''));
            }
            $millRate = max(0.0, (float)($_POST['mill_rate_per_mann'] ?? 0));
            $received = max(0.0, (float)($_POST['received_amount'] ?? 0));
            $netKg = (float)($entry['net_kg'] ?? 0);
            $purchaseAmount = (float)($entry['purchase_amount'] ?? 0);
            $transportShare = (float)($entry['transport_rent_share'] ?? 0);
            $millAmount = round(($netKg / KG_PER_MANN) * $millRate, 2);
            if ($received > $millAmount + 0.009) {
                setFlash('Received amount cannot exceed the mill bill of ' . money($millAmount) . '.', 'error');
                redirect('gana-sale' . (!empty($entry['mill_id']) ? '?view=' . $entry['mill_id'] : ''));
            }
            $profit = round($millAmount - $purchaseAmount - $transportShare, 2);
            CsvStore::update('gana_mill_entries', $id, [
                'sale_date' => trim((string)($_POST['sale_date'] ?? ($entry['sale_date'] ?? date('Y-m-d')))),
                'mill_rate_per_mann' => (string)$millRate,
                'mill_amount' => (string)$millAmount,
                'received_amount' => (string)$received,
                'profit_amount' => (string)$profit,
                'status' => Services::getMillReceiptStatus($received, $millAmount),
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
            redirect('gana-sale' . (!empty($entry['mill_id']) ? '?view=' . $entry['mill_id'] : ''));
        }

        $range = periodRange();
        $millStats = Services::getAllMillStats();
        $mills = CsvStore::read('mills');
        $allEntries = CsvStore::read('gana_mill_entries');
        $transporters = Services::indexBy(CsvStore::read('transporters'));
        $mills = Services::indexBy(CsvStore::read('mills'));
        $vehicles = Services::indexBy(CsvStore::read('vehicles'));
        $mills = Services::indexBy(CsvStore::read('mills'));
        $purchasesMap = Services::indexBy(CsvStore::read('gana_purchases'));
        $purchaseSuppliersMap = Services::indexBy(CsvStore::read('gana_purchase_suppliers'));

        // Dedicated Full-Page Mill Ledger (?view=MILL_ID)
        $viewMillId = trim((string)($_GET['view'] ?? ''));
        if ($viewMillId !== '') {
            $millRec = CsvStore::find('mills', $viewMillId);
            if ($millRec) {
                $ms = $millStats[$viewMillId] ?? ['entries_count' => 0, 'net_kg' => 0, 'mill_total' => 0, 'received_total' => 0, 'balance' => 0];
                $mEntries = array_values(array_filter($allEntries, fn($e) => (string)($e['mill_id'] ?? '') === $viewMillId && inDateRange((string)($e['sale_date'] ?? ''), $range)));
                $mPays = array_values(array_filter(CsvStore::read('payments'), fn($p) => ($p['party_type'] ?? '') === 'mill' && (string)($p['party_id'] ?? '') === $viewMillId && ($p['direction'] ?? '') === 'in'));
                $subInfo = trim(($millRec['phone'] ?? '') . ($millRec['address'] ? ' • ' . $millRec['address'] : ''), ' •');

                Layout::start($millRec['name'] . ' Ledger', '/gana-sale');
                echo Layout::pageHeader(
                    $millRec['name'] . ' — Mill Ledger',
                    $subInfo !== '' ? $subInfo : 'Inward / Outward Mill Account Statement',
                    '<a href="gana-sale" class="btn-muted">← Back to Mills</a><button type="button" class="btn-primary no-print" onclick="openMillReceiveModal(' . h((string)$ms['balance']) . ')">' . Layout::icon('wallet', 16) . ' Receive Payment</button><button type="button" class="btn-muted no-print" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Ledger</button>'
                );
                echo Layout::periodBar('/gana-sale', $range);

                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Net Weight</span><strong>' . h(formatMannKg((float)$ms['net_kg'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Mill Bill</span><strong>' . h(money($ms['mill_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Received</span><strong>' . h(money($ms['received_total'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Balance Due</span><strong>' . h(money($ms['balance'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '</div>';

                echo '<section class="panel" style="margin-bottom:18px"><h3>Mill Deliveries &amp; Entries</h3>';
                if (empty($mEntries)) {
                    echo '<div class="empty-state">No entries assigned to this mill yet. Select this mill when creating a Gana Purchase.</div>';
                } else {
                    echo '<div class="table-wrap"><table class="mill-ledger-table"><thead><tr><th>Date</th><th>Invoice</th><th>Vehicle Number</th><th>Paid by Mill</th><th>Net KG</th><th>Katoti</th><th>Rate/Mann</th><th>Mill Bill</th><th>Received</th><th>Status</th><th class="no-print">Actions</th></tr></thead><tbody>';
                    foreach (array_reverse($mEntries) as $entry) {
                        $purchase = $purchasesMap[(string)($entry['gana_purchase_id'] ?? '')] ?? [];
                        $invNo = $purchase['invoice_number'] ?? '—';
                        $vehRow = $vehicles[(string)($entry['vehicle_id'] ?? '')] ?? null;
                        $vehNo = trim((string)($vehRow['registration_number'] ?? ''));
                        $vehicleLabel = $vehNo;
                        $purchaseSupplier = $purchaseSuppliersMap[(string)($entry['gana_purchase_supplier_id'] ?? '')] ?? [];
                        $transportPaidByMill = (string)($purchaseSupplier['transport_paid_by_mill'] ?? $purchase['transport_paid_by_mill'] ?? '0') === '1';
                        $paidByMillCell = '<span class="badge ' . ($transportPaidByMill ? 'green' : 'amber') . '">' . ($transportPaidByMill ? 'Yes' : 'No') . '</span>';
                        if ($transportPaidByMill) {
                            $paidByMillCell .= '<small style="display:block;margin-top:4px;color:var(--emerald);font-weight:600">' . h(money($entry['transport_rent_paid_share'] ?? 0)) . '</small>';
                        }
                        $eJson = h(json_encode($entry, JSON_UNESCAPED_UNICODE));
                        $ganaPurchaseHref = 'gana-purchase?' . http_build_query([
                            'focus_purchase' => (string)($entry['gana_purchase_id'] ?? ''),
                            'focus_vehicle' => (string)($entry['vehicle_id'] ?? ''),
                            'focus_supplier_row' => (string)($entry['gana_purchase_supplier_id'] ?? ''),
                        ]);
                        echo '<tr><td>' . h($entry['sale_date']) . '</td><td><strong>' . h($invNo) . '</strong></td><td>' . h($vehicleLabel !== '' ? $vehicleLabel : '—') . '</td><td>' . $paidByMillCell . '</td><td>' . h(number_format((float)$entry['net_kg'], 2) . ' KG') . '</td><td>' . h(number_format((float)$entry['katoti_kg'], 2) . ' KG') . '</td><td>' . h(money($entry['mill_rate_per_mann'])) . '</td><td><strong>' . h(money($entry['mill_amount'])) . '</strong></td><td>' . h(money($entry['received_amount'])) . '</td><td><span class="badge ' . ((float)$entry['received_amount'] >= (float)$entry['mill_amount'] ? 'green' : 'amber') . '">' . h($entry['status']) . '</span></td>';
                        if (!empty($entry['gana_purchase_id'])) {
                            echo '<td class="no-print"><a href="' . h($ganaPurchaseHref) . '" class="btn-icon" title="Open this vehicle entry in Gana Purchase">' . Layout::icon('edit', 14) . '</a></td></tr>';
                        } else {
                            echo '<td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit" onclick=\'openMillEntryEdit(' . $eJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this mill entry?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($entry['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                        }
                    }
                    echo '</tbody></table></div>';
                }
                echo '</section>';

                if (!empty($mPays)) {
                    echo '<section class="panel" style="margin-bottom:18px"><h3>Mill Payment Receipts</h3><div class="table-wrap"><table><thead><tr><th>Date</th><th>Amount</th><th>Note</th><th class="no-print">Actions</th></tr></thead><tbody>';
                    foreach (array_reverse($mPays) as $pay) {
                        $payJson = h(json_encode($pay, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP));
                        echo '<tr><td>' . h($pay['payment_date']) . '</td><td><strong style="color:var(--emerald)">' . h(money($pay['amount'])) . '</strong></td><td>' . h($pay['note']) . '</td><td class="no-print" style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit receipt" onclick=\'openMillPaymentEdit(' . $payJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this mill receipt?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_mill_payment"><input type="hidden" name="id" value="' . h($viewMillId) . '"><input type="hidden" name="payment_id" value="' . h($pay['id']) . '"><button class="btn-icon danger" title="Delete receipt">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
                    }
                    echo '</tbody></table></div></section>';
                }

                echo '<dialog class="modal" id="millReceiveModal"><div class="modal-head"><h2>Receive Payment from ' . h($millRec['name']) . '</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="receive_mill"><input type="hidden" name="id" value="' . h($viewMillId) . '">';
                echo '<label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="millRecAmount" required></label>';
                echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="millRecFull" style="width:auto;margin:0"> Receive in Full</label>';
                echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label><label>Note<input type="text" name="note" value="Mill payment received"></label></div>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Record Receipt</button></div></form></dialog>';

                echo '<dialog class="modal" id="millPaymentEditModal"><div class="modal-head"><h2>Edit Mill Receipt</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update_mill_payment"><input type="hidden" name="id" value="' . h($viewMillId) . '"><input type="hidden" name="payment_id" id="millPaymentEditId">';
                echo '<label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="millPaymentEditAmount" required></label>';
                echo '<div class="form-grid"><label>Date<input type="date" name="payment_date" id="millPaymentEditDate" required></label><label>Note<input type="text" name="note" id="millPaymentEditNote"></label></div>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Receipt</button></div></form></dialog>';

                echo '<dialog class="modal" id="millEntryModal"><div class="modal-head"><h2>Edit Mill Entry</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update_entry"><input type="hidden" name="id" id="millEntryId">';
                echo '<div class="form-grid"><label>Date<input type="date" name="sale_date" id="millEntryDate" required></label><label>Rate/Mann (Mill)<input type="number" step="0.01" name="mill_rate_per_mann" id="millEntryRate" required></label></div>';
                echo '<label>Received Amount (Rs.)<input type="number" step="0.01" name="received_amount" id="millEntryReceived" value="0"></label>';
                echo '<label>Notes<input type="text" name="notes" id="millEntryNotes"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Mill Entry</button></div></form></dialog>';
                echo '<script>
function openMillEntryEdit(entry){document.getElementById("millEntryId").value=entry.id||"";document.getElementById("millEntryDate").value=entry.sale_date||"";document.getElementById("millEntryRate").value=entry.mill_rate_per_mann||"0";document.getElementById("millEntryReceived").value=entry.received_amount||"0";document.getElementById("millEntryNotes").value=entry.notes||"";openModal("millEntryModal");}
function openMillPaymentEdit(payment){document.getElementById("millPaymentEditId").value=payment.id||"";document.getElementById("millPaymentEditAmount").value=payment.amount||"";document.getElementById("millPaymentEditDate").value=payment.payment_date||"";document.getElementById("millPaymentEditNote").value=payment.note||"";openModal("millPaymentEditModal");}
function openMillReceiveModal(bal){
  var b=Math.max(0,parseFloat(bal||0)||0);
  var amt=document.getElementById("millRecAmount");
  var chk=document.getElementById("millRecFull");
  amt.value="";
  if(chk){chk.checked=false;chk.onchange=function(){amt.value=chk.checked&&b>0?b.toFixed(2):"";};}
  openModal("millReceiveModal");
}
</script>';
                echo Layout::printFooter();
                Layout::end();
                return true;
            }
        }

        // Master Mills List View
        $totNetAll = array_sum(array_map(fn($m) => (float)($m['net_kg'] ?? 0), $millStats));
        $totBillAll = array_sum(array_map(fn($m) => (float)($m['mill_total'] ?? 0), $millStats));
        $totRecAll = array_sum(array_map(fn($m) => (float)($m['received_total'] ?? 0), $millStats));
        $totBalAll = array_sum(array_map(fn($m) => max(0.0, (float)($m['balance'] ?? 0)), $millStats));

        Layout::start(storeLabel('Gana Mills', 'Cotton Mills'), '/gana-sale');
        echo Layout::pageHeader(
            storeLabel('Gana Mills', 'Cotton Mills'),
            storeLabel('Add mills & manage per-mill inward/outward ledgers', 'Add ginning mills & manage per-mill inward/outward ledgers'),
            '<button type="button" class="btn-primary" onclick="openMillCreate()">' . Layout::icon('plus', 16) . ' Add Mill</button>'
        );

        echo '<div class="kpi-grid">';
        echo '<div class="kpi-card"><div><span>Total Mills</span><strong>' . count($mills) . '</strong></div><div class="kpi-icon">' . Layout::icon('building2', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Total Weight</span><strong>' . h(formatMannKg($totNetAll)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Total Mill Bill</span><strong>' . h(money($totBillAll)) . '</strong></div><div class="kpi-icon">' . Layout::icon('dollar-sign', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Balance Due</span><strong>' . h(money($totBalAll)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
        echo '</div>';

        echo '<div class="toolbar"><input type="search" class="search-grow" placeholder="Search mills..." oninput="filterCurrentPage(this.value)"></div>';

        if (empty($mills)) {
            echo '<div class="empty-state">No mills added yet. Click "Add Mill" to create your first mill, then select it in Gana Purchase.</div>';
        } else {
            echo '<div class="data-grid">';
            foreach ($mills as $m) {
                $mid = (string)$m['id'];
                $ms = $millStats[$mid] ?? ['entries_count' => 0, 'net_kg' => 0, 'mill_total' => 0, 'received_total' => 0, 'balance' => 0];
                $mJson = h(json_encode($m, JSON_UNESCAPED_UNICODE));
                $searchTxt = strtolower(($m['name'] ?? '') . ' ' . ($m['phone'] ?? '') . ' ' . ($m['address'] ?? ''));
                echo '<article class="entity-card" data-search-item data-search-text="' . h($searchTxt) . '" role="link" tabindex="0" onclick="if(!event.target.closest(\'button,a,form\'))window.location.href=\'gana-sale?view=' . h($mid) . '\'" onkeydown="if((event.key===\'Enter\'||event.key===\' \')&&!event.target.closest(\'button,a,form\'))window.location.href=\'gana-sale?view=' . h($mid) . '\'" style="cursor:pointer">';
                echo '<div class="entity-head"><div class="avatar">' . h(strtoupper(substr((string)($m['name'] ?? 'M'), 0, 1))) . '</div>';
                echo '<div class="entity-title"><strong>' . h($m['name']) . '</strong><span>' . h(($m['phone'] ?: 'No phone') . ($m['address'] ? ' • ' . $m['address'] : '')) . '</span></div></div>';
                echo '<div class="entity-stats" style="grid-template-columns:repeat(3,1fr)"><div><span>Entries</span><strong>' . $ms['entries_count'] . '</strong></div><div><span>Total Bill</span><strong>' . h(money($ms['mill_total'])) . '</strong></div><div><span>Balance</span><strong>' . h(money($ms['balance'])) . '</strong></div></div>';
                echo '<div class="entity-actions">';
                echo '<a href="gana-sale?view=' . h($mid) . '" class="btn-muted" style="padding:5px 10px;font-size:12px">' . Layout::icon('eye', 14) . ' Ledger</a>';
                echo '<button type="button" class="btn-icon" title="Edit" onclick=\'openMillEdit(' . $mJson . ')\'>' . Layout::icon('edit', 14) . '</button>';
                echo '<form method="post" data-confirm="Move this mill to Recycle Bin?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete_mill"><input type="hidden" name="id" value="' . h($mid) . '"><button type="submit" class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form>';
                echo '</div></article>';
            }
            echo '</div>';
        }

        // Unassigned legacy entries if any
        $unassigned = array_values(array_filter($allEntries, fn($e) => trim((string)($e['mill_id'] ?? '')) === ''));
        if (!empty($unassigned)) {
            echo '<section class="panel" style="margin-top:20px"><h3>Unassigned Mill Entries (' . count($unassigned) . ')</h3><p style="margin:0 0 10px;font-size:13px;color:var(--muted)">Edit the purchase in Gana Purchase to assign these entries to a specific Mill.</p><div class="table-wrap"><table><thead><tr><th>Date</th><th>Transporter / Vehicle</th><th>Net KG</th><th>Mill Bill</th><th>Received</th></tr></thead><tbody>';
            foreach ($unassigned as $u) {
                $trName = $transporters[(string)($u['transporter_id'] ?? '')]['name'] ?? '—';
                $vehNo = $vehicles[(string)($u['vehicle_id'] ?? '')]['registration_number'] ?? '—';
                echo '<tr><td>' . h($u['sale_date']) . '</td><td>' . h($trName . ' (' . $vehNo . ')') . '</td><td>' . h(number_format((float)$u['net_kg'], 2) . ' KG') . '</td><td>' . h(money($u['mill_amount'])) . '</td><td>' . h(money($u['received_amount'])) . '</td></tr>';
            }
            echo '</tbody></table></div></section>';
        }

        echo '<dialog class="modal" id="millModal"><div class="modal-head"><h2 id="millModalTitle">Add Mill</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="millForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="millAction" value="create_mill"><input type="hidden" name="id" id="millId">';
        echo '<div class="form-grid"><label>Mill Name<input type="text" name="name" id="mill_name" required></label><label>Phone<input type="text" name="phone" id="mill_phone"></label></div>';
        echo '<label>Address<input type="text" name="address" id="mill_address"></label>';
        echo '<label>Notes<input type="text" name="notes" id="mill_notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Mill</button></div></form></dialog>';
        echo '<script>
function openMillCreate(){document.getElementById("millModalTitle").textContent="Add Mill";document.getElementById("millAction").value="create_mill";document.getElementById("millId").value="";document.getElementById("millForm").reset();openModal("millModal");}
function openMillEdit(m){document.getElementById("millModalTitle").textContent="Edit Mill";document.getElementById("millAction").value="update_mill";document.getElementById("millId").value=m.id||"";["name","phone","address","notes"].forEach(function(k){var el=document.getElementById("mill_"+k);if(el)el.value=m[k]||"";});openModal("millModal");}
</script>';
        Layout::end();
        return true;
    }

    if ($route === '/gana-purchase') {
        $printInvoiceId = trim((string)($_GET['print_invoice'] ?? ''));
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && $printInvoiceId !== '') {
            $printPurchase = CsvStore::find('gana_purchases', $printInvoiceId);
            if (!$printPurchase) {
                setFlash('Gana purchase not found.', 'error');
                redirect('gana-purchase');
            }
            renderGanaPurchaseInvoice($printPurchase);
            return true;
        }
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
                $millId = trim((string)($_POST['mill_id'] ?? ''));
                $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
                if ($vehicleId === '__add_vehicle__') $vehicleId = '';
                $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
                $vehicleId = resolvePendingGanaVehicle($_POST, $transporterId);
                if ($transporterId === '' && $vehicleId !== '') {
                    $vRec = CsvStore::find('vehicles', $vehicleId);
                    $transporterId = (string)($vRec['transporter_id'] ?? '');
                }
                $transportPaidByMill = !empty($_POST['transport_paid_by_mill']);
                $transportRentPerMann = $transportPaidByMill ? 0.0 : max(0.0, (float)($_POST['transport_rent_per_mann'] ?? 0));
                $transportRentPaid = $transportPaidByMill ? 0.0 : max(0.0, (float)($_POST['transport_rent_paid'] ?? 0));
                $notes = trim((string)($_POST['notes'] ?? ''));
                $supIds = $_POST['row_supplier_id'] ?? [];
                $manns = $_POST['row_mann'] ?? [];
                $rowKgs = $_POST['row_kg'] ?? [];
                $rates = $_POST['row_rate'] ?? [];
                $millRates = $_POST['row_mill_rate'] ?? [];
                $rowVehIds = $_POST['row_vehicle_id'] ?? [];
                $rowPendNums = $_POST['row_pending_vehicle_number'] ?? [];
                $rowPendDescs = $_POST['row_pending_vehicle_description'] ?? [];
                $rowPaidByMills = $_POST['row_transport_paid_by_mill'] ?? [];
                $rowRentPerManns = $_POST['row_transport_rent_per_mann'] ?? [];
                $rowMinWeightManns = $_POST['row_transport_min_weight_mann'] ?? [];
                $rowRentPaids = $_POST['row_transport_rent_paid'] ?? [];
                $rowRecordIds = $_POST['row_record_id'] ?? [];
                $rowMillReceiveds = $_POST['row_mill_received'] ?? [];
                $oldSupplierRows = array_values(array_filter(
                    CsvStore::read('gana_purchase_suppliers'),
                    fn($row) => (string)($row['gana_purchase_id'] ?? '') === $id
                ));
                $oldSupplierRowsById = Services::indexBy($oldSupplierRows);
                $oldMillEntriesBySupplierRow = [];
                foreach (CsvStore::read('gana_mill_entries') as $oldMillEntry) {
                    if ((string)($oldMillEntry['gana_purchase_id'] ?? '') === $id) {
                        $supplierRowId = (string)($oldMillEntry['gana_purchase_supplier_id'] ?? '');
                        if ($supplierRowId !== '') {
                            $oldMillEntriesBySupplierRow[$supplierRowId] = $oldMillEntry;
                        }
                    }
                }

                $ganaProducts = array_values(array_filter(CsvStore::read('products'), fn($p) => ($p['category'] ?? '') === 'gana'));
                $ganaProdId = (string)($ganaProducts[0]['id'] ?? '3');
                $rows = [];
                $totGross = $totKatoti = $totNet = $totAmt = $totPaid = 0.0;
                $totTransportRent = 0.0;
                $totTransportPaid = 0.0;
                $allPaidByMill = true;
                $submittedRowIds = [];
                foreach ($supIds as $i => $sid) {
                    $sid = trim((string)$sid);
                    $gkg = isset($rowKgs[$i]) ? max(0.0, (float)$rowKgs[$i]) : toKg((float)($manns[$i] ?? 0), 0.0);
                    if ($sid === '' || $gkg <= 0) continue;
                    $rowRecordId = trim((string)($rowRecordIds[$i] ?? ''));
                    $oldRow = $rowRecordId !== '' ? ($oldSupplierRowsById[$rowRecordId] ?? null) : null;
                    if ($rowRecordId !== '' && !$oldRow) {
                        setFlash('A supplier row changed while this form was open. Reload the purchase and try again.', 'error');
                        redirect('gana-purchase');
                    }
                    if ($rowRecordId !== '' && in_array($rowRecordId, $submittedRowIds, true)) {
                        setFlash('A supplier row was submitted more than once. Reload the purchase and try again.', 'error');
                        redirect('gana-purchase');
                    }
                    if ($rowRecordId !== '') $submittedRowIds[] = $rowRecordId;
                    $rawRowVeh = trim((string)($rowVehIds[$i] ?? ''));
                    $rowVehId = $rawRowVeh !== ''
                        ? resolvePendingGanaVehicle([
                            'vehicle_id' => $rawRowVeh,
                            'pending_vehicle_number' => $rowPendNums[$i] ?? '',
                            'pending_vehicle_description' => $rowPendDescs[$i] ?? '',
                        ], $transporterId)
                        : $vehicleId;
                    if ($rowVehId === '') $rowVehId = $vehicleId;
                    if ($vehicleId === '' && $rowVehId !== '') $vehicleId = $rowVehId;
                    $kkg = 0.0;
                    $nkg = max(0.0, $gkg - $kkg);
                    $rate = max(0.0, (float)($rates[$i] ?? 0));
                    $amt = round(($nkg / KG_PER_MANN) * $rate, 2);
                    $millRate = max(0.0, (float)($millRates[$i] ?? 0));
                    $rowByMill = (($rowPaidByMills[$i] ?? '0') === '1');
                    if (!$rowByMill) $allPaidByMill = false;
                    $rowRentPerMannInput = trim((string)($rowRentPerManns[$i] ?? ''));
                    if ($rowRentPerMannInput === '' || !is_numeric($rowRentPerMannInput) || (float)$rowRentPerMannInput <= 0) {
                        setFlash('Row ' . ($i + 1) . ': Transport Rate (Per Mann) is required and must be greater than zero.', 'error');
                        redirect('gana-purchase');
                    }
                    $rowRentPerMann = (float)$rowRentPerMannInput;
                    $rowMinWeightInput = trim((string)($rowMinWeightManns[$i] ?? ''));
                    if ($rowMinWeightInput === '' || !is_numeric($rowMinWeightInput) || (float)$rowMinWeightInput < 0) {
                        setFlash('Row ' . ($i + 1) . ': Minimum Vehicle Weight (Mann) is required and cannot be negative.', 'error');
                        redirect('gana-purchase');
                    }
                    $rowMinWeightMann = (float)$rowMinWeightInput;
                    $transportAmounts = Services::calculateGanaTransportAmounts(
                        $nkg,
                        $rowRentPerMann,
                        $rowMinWeightMann,
                        $rowByMill
                    );
                    $rowRent = $transportAmounts['rent'];
                    $rowPenalty = $transportAmounts['supplier_penalty'];
                    $rowPayable = max(0.0, round($amt - $rowPenalty, 2));
                    $rowRentPaid = $rowByMill ? 0.0 : max(0.0, (float)($rowRentPaids[$i] ?? 0));
                    if (!$rowByMill && $rowRentPaid > $rowRent + 0.009) {
                        setFlash('Row ' . ($i + 1) . ': Transport Rent Paid cannot exceed calculated rent of Rs. ' . number_format($rowRent, 2) . '.', 'error');
                        redirect('gana-purchase');
                    }
                    $millReceived = (float)($rowMillReceiveds[$i] ?? 0);
                    $millAmount = round(($nkg / KG_PER_MANN) * $millRate, 2);
                    if ($millReceived < 0 || $millReceived > $millAmount + 0.009) {
                        setFlash('Row ' . ($i + 1) . ': Mill received amount cannot exceed its bill of ' . money($millAmount) . '.', 'error');
                        redirect('gana-purchase');
                    }
                    if ($oldRow && (string)($oldRow['supplier_id'] ?? '') !== $sid && (float)($oldRow['paid_amount'] ?? 0) > 0.009) {
                        setFlash('A supplier with recorded payments cannot be changed on that row.', 'error');
                        redirect('gana-purchase');
                    }
                    $pd = $oldRow && (string)($oldRow['supplier_id'] ?? '') === $sid
                        ? max(0.0, (float)($oldRow['paid_amount'] ?? 0))
                        : 0.0;
                    if ($pd > $rowPayable + 0.009) {
                        setFlash('Row ' . ($i + 1) . ': the updated supplier payable after transport deduction cannot be less than the amount already paid.', 'error');
                        redirect('gana-purchase');
                    }
                    $rows[] = [
                        '_row_id' => $rowRecordId,
                        '_mill_received_amount' => (string)$millReceived,
                        'gana_purchase_id' => $id,
                        'supplier_id' => $sid,
                        'vehicle_id' => $rowVehId,
                        'product_id' => $ganaProdId,
                        'gross_kg' => (string)$gkg,
                        'katoti_kg' => (string)$kkg,
                        'net_kg' => (string)$nkg,
                        'rate_per_mann' => (string)$rate,
                        'mill_rate_per_mann' => (string)$millRate,
                        'amount' => (string)$rowPayable,
                        'paid_amount' => (string)$pd,
                        'remaining_amount' => (string)max(0.0, $rowPayable - $pd),
                        'transport_paid_by_mill' => $rowByMill ? '1' : '0',
                        'transport_rent_per_mann' => (string)$rowRentPerMann,
                        'transport_min_weight_mann' => (string)$rowMinWeightMann,
                        'transport_rent' => (string)$rowRent,
                        'transport_rent_paid' => (string)$rowRentPaid,
                        'status' => 'Active',
                    ];
                    $totGross += $gkg;
                    $totKatoti += $kkg;
                    $totNet += $nkg;
                    $totAmt += $amt;
                    $totPaid += $pd;
                    if (!$rowByMill) {
                        $totTransportRent += $rowRent;
                        $totTransportPaid += $rowRentPaid;
                    }
                }
                if (empty($rows)) {
                    setFlash('Add at least one valid supplier row.', 'error');
                    redirect('gana-purchase');
                }
                foreach ($oldSupplierRows as $oldRow) {
                    $oldRowId = (string)($oldRow['id'] ?? '');
                    if (in_array($oldRowId, $submittedRowIds, true)) continue;
                    $oldMillEntry = $oldMillEntriesBySupplierRow[$oldRowId] ?? null;
                    if ((float)($oldRow['paid_amount'] ?? 0) > 0.009
                        || (float)($oldMillEntry['received_amount'] ?? 0) > 0.009) {
                        setFlash('A supplier row with recorded payments or mill receipts cannot be removed. Settle or correct its recorded amount first.', 'error');
                        redirect('gana-purchase');
                    }
                }
                $transportPaidByMill = $allPaidByMill;
                $transportRent = round($totTransportRent, 2);
                $transportRentPaid = round($totTransportPaid, 2);
                $transportRentPerMann = $totNet > 0 ? round($transportRent / ($totNet / KG_PER_MANN), 2) : 0.0;
                foreach ($rows as &$row) {
                    $payable = (float)$row['amount'];
                    $row['remaining_amount'] = (string)max(0.0, round($payable - (float)$row['paid_amount'], 2));
                }
                unset($row);
                CsvStore::update('gana_purchases', $id, [
                    'mill_id' => $millId,
                    'transporter_id' => $transporterId,
                    'vehicle_id' => $vehicleId,
                    'purchase_date' => $date,
                    'total_gross_kg' => (string)$totGross,
                    'total_katoti_kg' => (string)$totKatoti,
                    'total_net_kg' => (string)$totNet,
                    'total_amount' => (string)$totAmt,
                    'transport_paid_by_mill' => $transportPaidByMill ? '1' : '0',
                    'transport_rent_per_mann' => (string)$transportRentPerMann,
                    'transport_rent' => (string)$transportRent,
                    'transport_rent_paid' => (string)$transportRentPaid,
                    'paid_amount' => (string)$totPaid,
                    'notes' => $notes,
                ]);
                $supMap = Services::indexBy(CsvStore::read('suppliers'));
                $savedRows = [];
                foreach ($rows as $r) {
                    $rowId = (string)$r['_row_id'];
                    $millReceived = (string)$r['_mill_received_amount'];
                    unset($r['_row_id'], $r['_mill_received_amount']);
                    $savedRow = $rowId !== ''
                        ? CsvStore::update('gana_purchase_suppliers', $rowId, $r)
                        : CsvStore::insert('gana_purchase_suppliers', $r);
                    if (!$savedRow) {
                        setFlash('Could not save a supplier row. Please reload the purchase and try again.', 'error');
                        redirect('gana-purchase');
                    }
                    $savedRow['mill_received_amount'] = $millReceived;
                    $savedRows[] = $savedRow;
                }
                $savedRowIds = array_map(fn($saved) => (string)$saved['id'], $savedRows);
                CsvStore::deleteWhere('gana_purchase_suppliers', fn($r) =>
                    (string)($r['gana_purchase_id'] ?? '') === $id
                    && !in_array((string)($r['id'] ?? ''), $savedRowIds, true)
                );
                syncGanaMillEntries(array_merge($rec, [
                    'id' => $id,
                    'mill_id' => $millId,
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
                        'party_name' => $trRec['name'] ?? ($vehRec['registration_number'] ?? 'Transporter'),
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
                if (Services::deleteGanaPurchaseCascade($id)) {
                    setFlash('Gana purchase moved to Recycle Bin.');
                } else {
                    setFlash('Gana purchase not found.', 'error');
                }
                redirect('gana-purchase');
            }

            $date = trim((string)($_POST['purchase_date'] ?? date('Y-m-d')));
            $millId = trim((string)($_POST['mill_id'] ?? ''));
            $vehicleId = trim((string)($_POST['vehicle_id'] ?? ''));
            if ($vehicleId === '__add_vehicle__') $vehicleId = '';
            $transporterId = trim((string)($_POST['transporter_id'] ?? ''));
            $vehicleId = resolvePendingGanaVehicle($_POST, $transporterId);
            if ($transporterId === '' && $vehicleId !== '') {
                $vRec = CsvStore::find('vehicles', $vehicleId);
                $transporterId = (string)($vRec['transporter_id'] ?? '');
            }
            $transportPaidByMill = !empty($_POST['transport_paid_by_mill']);
            $transportRentPerMann = $transportPaidByMill ? 0.0 : max(0.0, (float)($_POST['transport_rent_per_mann'] ?? 0));
            $transportRentPaid = $transportPaidByMill ? 0.0 : max(0.0, (float)($_POST['transport_rent_paid'] ?? 0));
            $notes = trim((string)($_POST['notes'] ?? ''));
            $supIds = $_POST['row_supplier_id'] ?? [];
            $manns = $_POST['row_mann'] ?? [];
            $rowKgs = $_POST['row_kg'] ?? [];
            $rates = $_POST['row_rate'] ?? [];
            $millRates = $_POST['row_mill_rate'] ?? [];
            $rowVehIds = $_POST['row_vehicle_id'] ?? [];
            $rowPendNums = $_POST['row_pending_vehicle_number'] ?? [];
            $rowPendDescs = $_POST['row_pending_vehicle_description'] ?? [];
            $rowPaidByMills = $_POST['row_transport_paid_by_mill'] ?? [];
            $rowRentPerManns = $_POST['row_transport_rent_per_mann'] ?? [];
            $rowMinWeightManns = $_POST['row_transport_min_weight_mann'] ?? [];
            $rowRentPaids = $_POST['row_transport_rent_paid'] ?? [];
            $ganaProducts = array_values(array_filter(CsvStore::read('products'), fn($p) => ($p['category'] ?? '') === 'gana'));
            $ganaProdId = $ganaProducts[0]['id'] ?? '3';

            $rows = [];
            $totGross = 0.0;
            $totKatoti = 0.0;
            $totNet = 0.0;
            $totAmt = 0.0;
            $totPaid = 0.0;
            $totTransportRent = 0.0;
            $totTransportPaid = 0.0;
            $allPaidByMill = true;

            foreach ($supIds as $i => $sid) {
                $sid = trim((string)$sid);
                $gkg = isset($rowKgs[$i]) ? max(0.0, (float)$rowKgs[$i]) : toKg((float)($manns[$i] ?? 0), 0.0);
                if ($sid === '' || $gkg <= 0) continue;
                $rawRowVeh = trim((string)($rowVehIds[$i] ?? ''));
                $rowVehId = $rawRowVeh !== ''
                    ? resolvePendingGanaVehicle([
                        'vehicle_id' => $rawRowVeh,
                        'pending_vehicle_number' => $rowPendNums[$i] ?? '',
                        'pending_vehicle_description' => $rowPendDescs[$i] ?? '',
                    ], $transporterId)
                    : $vehicleId;
                if ($rowVehId === '') $rowVehId = $vehicleId;
                if ($vehicleId === '' && $rowVehId !== '') $vehicleId = $rowVehId;
                $kkg = 0.0;
                $nkg = max(0.0, $gkg - $kkg);
                $rate = max(0.0, (float)($rates[$i] ?? 0));
                $amt = round(($nkg / KG_PER_MANN) * $rate, 2);
                $millRate = max(0.0, (float)($millRates[$i] ?? 0));
                $rowByMill = (($rowPaidByMills[$i] ?? '0') === '1');
                if (!$rowByMill) $allPaidByMill = false;
                $rowRentPerMannInput = trim((string)($rowRentPerManns[$i] ?? ''));
                if ($rowRentPerMannInput === '' || !is_numeric($rowRentPerMannInput) || (float)$rowRentPerMannInput <= 0) {
                    setFlash('Row ' . ($i + 1) . ': Transport Rate (Per Mann) is required and must be greater than zero.', 'error');
                    redirect('gana-purchase');
                }
                $rowRentPerMann = (float)$rowRentPerMannInput;
                $rowMinWeightInput = trim((string)($rowMinWeightManns[$i] ?? ''));
                if ($rowMinWeightInput === '' || !is_numeric($rowMinWeightInput) || (float)$rowMinWeightInput < 0) {
                    setFlash('Row ' . ($i + 1) . ': Minimum Vehicle Weight (Mann) is required and cannot be negative.', 'error');
                    redirect('gana-purchase');
                }
                $rowMinWeightMann = (float)$rowMinWeightInput;
                $transportAmounts = Services::calculateGanaTransportAmounts(
                    $nkg,
                    $rowRentPerMann,
                    $rowMinWeightMann,
                    $rowByMill
                );
                $rowRent = $transportAmounts['rent'];
                $rowPenalty = $transportAmounts['supplier_penalty'];
                $rowPayable = max(0.0, round($amt - $rowPenalty, 2));
                $rowRentPaid = $rowByMill ? 0.0 : max(0.0, (float)($rowRentPaids[$i] ?? 0));
                if (!$rowByMill && $rowRentPaid > $rowRent + 0.009) {
                    setFlash('Row ' . ($i + 1) . ': Transport Rent Paid cannot exceed calculated rent of Rs. ' . number_format($rowRent, 2) . '.', 'error');
                    redirect('gana-purchase');
                }
                $pd = 0.0;
                $rows[] = [
                    'supplier_id' => $sid,
                    'vehicle_id' => $rowVehId,
                    'product_id' => (string)$ganaProdId,
                    'gross_kg' => (string)$gkg,
                    'katoti_kg' => (string)$kkg,
                    'net_kg' => (string)$nkg,
                    'rate_per_mann' => (string)$rate,
                    'mill_rate_per_mann' => (string)$millRate,
                    'amount' => (string)$rowPayable,
                    'paid_amount' => (string)$pd,
                    'remaining_amount' => (string)max(0.0, $rowPayable - $pd),
                    'transport_paid_by_mill' => $rowByMill ? '1' : '0',
                    'transport_rent_per_mann' => (string)$rowRentPerMann,
                    'transport_min_weight_mann' => (string)$rowMinWeightMann,
                    'transport_rent' => (string)$rowRent,
                    'transport_rent_paid' => (string)$rowRentPaid,
                    'status' => 'Active',
                ];
                $totGross += $gkg;
                $totKatoti += $kkg;
                $totNet += $nkg;
                $totAmt += $amt;
                $totPaid += $pd;
                if (!$rowByMill) {
                    $totTransportRent += $rowRent;
                    $totTransportPaid += $rowRentPaid;
                }
            }

            if (empty($rows)) {
                setFlash('Add at least one valid supplier row.', 'error');
                redirect('gana-purchase');
            }
            $transportPaidByMill = $allPaidByMill;
            $transportRent = round($totTransportRent, 2);
            $transportRentPaid = round($totTransportPaid, 2);
            $transportRentPerMann = $totNet > 0 ? round($transportRent / ($totNet / KG_PER_MANN), 2) : 0.0;
            $existing = CsvStore::read('gana_purchases');
            $invNum = 'GAN-PUR-' . str_pad((string)CsvStore::nextId($existing), 6, '0', STR_PAD_LEFT);
            $gp = CsvStore::insert('gana_purchases', [
                'invoice_number' => $invNum,
                'mill_id' => $millId,
                'transporter_id' => $transporterId,
                'vehicle_id' => $vehicleId,
                'purchase_date' => $date,
                'total_gross_kg' => (string)$totGross,
                'total_katoti_kg' => (string)$totKatoti,
                'total_net_kg' => (string)$totNet,
                'total_amount' => (string)$totAmt,
                'transport_paid_by_mill' => $transportPaidByMill ? '1' : '0',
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
                    'party_name' => $trRec['name'] ?? ($vehRec['registration_number'] ?? 'Transporter'),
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
        $mills = Services::indexBy(CsvStore::read('mills'));
        $allVehicles = CsvStore::read('vehicles');
        $vehicles = Services::indexBy($allVehicles);
        $activeVehicles = array_values(array_filter(
            $allVehicles,
            fn($vehicle) => (string)($vehicle['active'] ?? '1') !== '0'
        ));
        $all = CsvStore::read('gana_purchases');
        $allGanaSupplierRows = CsvStore::read('gana_purchase_suppliers');
        $ganaPurchaseVehicleBreakdowns = Services::getGanaPurchaseVehicleBreakdowns();
        $focusPurchaseId = trim((string)($_GET['focus_purchase'] ?? ''));
        $focusVehicleId = trim((string)($_GET['focus_vehicle'] ?? ''));
        $focusSupplierRowId = trim((string)($_GET['focus_supplier_row'] ?? ''));
        $list = array_values(array_filter(
            $all,
            fn($r) => (string)($r['id'] ?? '') === $focusPurchaseId || inDateRange((string)($r['purchase_date'] ?? ''), $range)
        ));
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
            '<button type="button" class="btn-primary" onclick="openGanaPurCreate()">' . Layout::icon('plus', 16) . ' ' . storeLabel('New Gana Purchase', 'New Cotton Purchase') . '</button>'
        );
        echo Layout::periodBar('/gana-purchase', $range);

        echo '<div class="kpi-grid">';
        echo '<a class="kpi-card clickable" href="gana-purchase"><div><span>Invoices</span><strong>' . count($list) . '</strong></div><div class="kpi-icon">' . Layout::icon('wheat', 20) . '</div></a>';
        echo '<div class="kpi-card"><div><span>Total Quantity</span><strong>' . h(formatMannKg($totKg)) . '</strong></div><div class="kpi-icon">' . Layout::icon('package', 20) . '</div></div>';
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
            echo '<div class="table-wrap"><table class="gana-purchase-table"><thead><tr><th>Invoice</th><th>Date</th><th>Mill</th><th>Supplier</th><th>Transporter</th><th>Vehicle Number</th><th>Net Quantity</th><th>Total Bill</th><th>Status</th><th>Action</th></tr></thead><tbody>';
            $millBillBySupplierId = [];
            $millReceivedBySupplierId = [];
            foreach ($millEntries as $millEntry) {
                $supplierRowId = (string)($millEntry['gana_purchase_supplier_id'] ?? '');
                if ($supplierRowId !== '') {
                    $millBillBySupplierId[$supplierRowId] = ($millBillBySupplierId[$supplierRowId] ?? 0.0) + (float)($millEntry['mill_amount'] ?? 0);
                    $millReceivedBySupplierId[$supplierRowId] = ($millReceivedBySupplierId[$supplierRowId] ?? 0.0) + (float)($millEntry['received_amount'] ?? 0);
                }
            }
            $focusTargetSet = false;
            foreach (array_reverse($list) as $r) {
                $purchaseSupplierRows = array_values(array_filter(
                    $allGanaSupplierRows,
                    fn($row) => (string)($row['gana_purchase_id'] ?? '') === (string)$r['id']
                ));
                $purchaseEditRows = array_map(function ($row) use ($millReceivedBySupplierId) {
                    $row['mill_received_amount'] = (string)($millReceivedBySupplierId[(string)($row['id'] ?? '')] ?? 0);
                    return $row;
                }, $purchaseSupplierRows);
                $purchaseVehicleRows = $ganaPurchaseVehicleBreakdowns[(string)$r['id']] ?? [];
                $vehRow = $vehicles[(string)($r['vehicle_id'] ?? '')] ?? null;
                $trId = (string)($r['transporter_id'] ?? ($vehRow['transporter_id'] ?? ''));
                $trName = $transporters[$trId]['name'] ?? '';
                $millName = $mills[(string)($r['mill_id'] ?? '')]['name'] ?? '—';
                $soldOut = ($r['status'] ?? '') === 'Sold Out';
                $purchaseMillTotal = array_sum(array_map(
                    fn($e) => (string)($e['gana_purchase_id'] ?? '') === (string)$r['id'] ? (float)($e['mill_amount'] ?? 0) : 0.0,
                    $millEntries
                ));
                $firstVehicleRow = true;
                $hasChildVehicleRows = count($purchaseVehicleRows) > 1;
                foreach ($purchaseVehicleRows as $breakdown) {
                    $vehicle = $vehicles[(string)($breakdown['vehicle_id'] ?? '')] ?? [];
                    $vehicleNumber = trim((string)($vehicle['registration_number'] ?? ''));
                    $supplierNames = array_values(array_unique(array_filter(array_map(
                        fn($supplierRow) => trim((string)($suppliers[(string)($supplierRow['supplier_id'] ?? '')]['name'] ?? '')),
                        $breakdown['supplier_rows'] ?? []
                    ))));
                    $supplierName = empty($supplierNames) ? '—' : implode(', ', $supplierNames);
                    $vehicleBill = 0.0;
                    $supplierBill = 0.0;
                    foreach ($breakdown['supplier_rows'] as $supplierRow) {
                        $supplierBill += (float)($supplierRow['amount'] ?? 0);
                        $vehicleBill += (float)($millBillBySupplierId[(string)($supplierRow['id'] ?? '')] ?? 0);
                    }
                    if (empty($breakdown['supplier_rows'])) {
                        $vehicleBill = $purchaseMillTotal;
                        $supplierBill = (float)($r['total_amount'] ?? 0);
                    }
                    $displayBill = $vehicleBill > 0 ? $vehicleBill : $supplierBill;
                    $rowRelation = !$hasChildVehicleRows
                        ? ''
                        : ($firstVehicleRow
                            ? '<span class="gana-row-relation gana-parent-relation">Parent</span>'
                            : '<span class="gana-row-relation gana-child-relation"><span aria-hidden="true">↳</span> Child</span>');
                    $rowVehicleId = (string)($breakdown['vehicle_id'] ?? '');
                    $supplierRowId = (string)($breakdown['supplier_row_id'] ?? '');
                    $isFocusRow = !$focusTargetSet
                        && $focusPurchaseId === (string)$r['id']
                        && ($focusSupplierRowId !== ''
                            ? $focusSupplierRowId === $supplierRowId
                            : ($focusVehicleId !== '' ? $focusVehicleId === $rowVehicleId : $firstVehicleRow));
                    if ($isFocusRow) {
                        $focusTargetSet = true;
                    }
                    $rowClass = $hasChildVehicleRows ? ($firstVehicleRow ? 'gana-purchase-parent-row' : 'gana-purchase-child-row') : '';
                    if ($isFocusRow) {
                        $rowClass = trim($rowClass . ' gana-purchase-focus-target gana-purchase-focus-pop');
                    }
                    $childRowId = (string)($breakdown['supplier_row_id'] ?? $rowVehicleId);
                    $rowId = 'gana-purchase-row-' . (string)$r['id'] . '-child-' . $childRowId;
                    echo '<tr id="' . h($rowId) . '" class="' . h($rowClass) . '" data-search-item><td><strong>' . h($r['invoice_number']) . '</strong>' . $rowRelation . '</td><td>' . h($r['purchase_date']) . '</td><td>' . h($millName) . '</td><td>' . h($supplierName) . '</td><td>' . h($trName ?: '—') . '</td><td>' . h($vehicleNumber !== '' ? $vehicleNumber : '—') . '</td><td>' . h(formatMannKg((float)$breakdown['net_kg'])) . '</td><td>' . h(money($displayBill)) . '</td><td><span class="badge ' . ($soldOut ? 'gray' : 'green') . '">' . h($r['status'] ?: 'Active') . '</span></td>';
                    echo '<td>';
                    if ($firstVehicleRow) {
                        $printInvoiceHref = 'gana-purchase?' . http_build_query(['print_invoice' => (string)$r['id']]);
                        echo '<a href="' . h($printInvoiceHref) . '" target="_blank" rel="noopener" class="btn-icon" title="Print / Save Invoice as PDF">' . Layout::icon('printer', 14) . '</a>';
                    }
                    if ($firstVehicleRow && !$soldOut) {
                        $editJson = h(json_encode(['purchase' => $r, 'rows' => $purchaseEditRows], JSON_UNESCAPED_UNICODE));
                        echo '<button type="button" class="btn-icon" title="Edit" onclick=\'openGanaPurEdit(' . $editJson . ')\'>' . Layout::icon('edit', 14) . '</button>';
                    } elseif ($soldOut) {
                        echo '<span style="font-size:12px;color:var(--muted)">Sold Out</span>';
                    }
                    if ($firstVehicleRow) {
                        echo '<form method="post" data-confirm="Delete this Gana purchase and all linked supplier, mill, inventory, cash, and payment records?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="btn-icon danger" title="Delete Purchase">' . Layout::icon('trash2', 14) . '</button></form>';
                    }
                    echo '</td></tr>';
                    $firstVehicleRow = false;
                }
            }
            echo '</tbody></table></div>';
            if ($focusTargetSet) {
                echo '<script>(function(){var row=document.querySelector(".gana-purchase-focus-target");if(row){window.requestAnimationFrame(function(){row.scrollIntoView({behavior:"smooth",block:"center"});});}})();</script>';
            }
        }

        // Modal
        $supOpts = '';
        foreach ($suppliers as $s) {
            $supOpts .= '<option value="' . h($s['id']) . '">' . h($s['name']) . '</option>';
        }
        echo '<dialog class="modal wide" id="ganaPurModal"><div class="modal-head"><h2>New Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="create">';
        echo '<div class="form-grid"><label><span>Date <b style="color:#DC2626">*</b></span><input type="date" name="purchase_date" value="' . h(date('Y-m-d')) . '" required></label><label><span>Mill (Destination) <b style="color:#DC2626">*</b></span><select name="mill_id" required><option value="">Select Mill</option>';
        foreach ($mills as $ml) echo '<option value="' . h($ml['id']) . '">' . h($ml['name']) . '</option>';
        echo '</select></label></div><label><span>Transporter <b style="color:#DC2626">*</b></span><select name="transporter_id" id="gpCreateTransporter" required><option value="">Select Transporter</option>';
        foreach ($transporters as $t) echo '<option value="' . h($t['id']) . '">' . h($t['name']) . '</option>';
        echo '</select></label>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap"><strong>Supplier Rows</strong><button type="button" class="btn-muted" style="padding:6px 12px;font-size:12.5px" onclick="addGanaSupRow()">+ Add Row</button></div>';
        echo '<div id="ganaSupRows" style="display:grid;gap:8px"></div>';
        echo '<div id="ganaCreateGrandSummary" style="background:#F8FAFC;border:1px solid var(--border);border-radius:10px;padding:10px;font-size:12.5px"></div>';
        echo '<label>Notes<input type="text" name="notes"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Gana Purchase</button></div></form></dialog>';
        echo '<dialog class="modal wide" id="ganaPurEditModal"><div class="modal-head"><h2 id="ganaPurEditTitle">Edit Gana Special Purchase</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update"><input type="hidden" name="id" id="gpe_id">';
        echo '<div class="form-grid"><label><span>Date <b style="color:#DC2626">*</b></span><input type="date" name="purchase_date" id="gpe_purchase_date" required></label><label><span>Mill (Destination) <b style="color:#DC2626">*</b></span><select name="mill_id" id="gpe_mill_id" required><option value="">Select Mill</option>';
        foreach ($mills as $ml) echo '<option value="' . h($ml['id']) . '">' . h($ml['name']) . '</option>';
        echo '</select></label></div><label><span>Transporter <b style="color:#DC2626">*</b></span><select name="transporter_id" id="gpe_transporter_id" required><option value="">Select Transporter</option>';
        foreach ($transporters as $t) echo '<option value="' . h($t['id']) . '">' . h($t['name']) . '</option>';
        echo '</select></label>';
        echo '<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap"><strong>Supplier Rows</strong><button type="button" class="btn-muted" style="padding:6px 12px;font-size:12.5px" onclick="addGanaEditSupRow()">+ Add Row</button></div>';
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
        echo '<form method="post" id="quickVehicleForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="transporter_id" id="quickVehicleTransporter">';
        echo '<div id="quickVehicleExisting" style="display:none;margin-bottom:4px"></div>';
        echo '<label>Vehicle Number<input type="text" name="registration_number" id="quickVehicleNumber" required></label><label>Notes<input type="text" name="description"></label>';
        echo '<div id="quickVehicleError" style="display:none;color:#b91c1c;font-size:13px"></div><div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save &amp; Select Vehicle</button></div></form></dialog>';
        echo '<script>
var ganaSupOpts = ' . json_encode($supOpts) . ';
var quickSupplierOwner = "";
var ganaVehicles = ' . json_encode($vehicles) . ';
function openGanaPurCreate() {
  clearGanaVehicle("gpCreateVehicle", "gpCreateVehicleText");
  var button = document.getElementById("gpCreateVehicleButton");
  if (button) button.textContent = "+ Add Vehicle";
  openModal("ganaPurModal");
}
function openQuickSupplierModal(ownerId) {
  quickSupplierOwner = ownerId;
  document.getElementById("quickSupplierForm").reset();
  document.querySelector("#quickSupplierForm input[name=csrf]").value = ' . json_encode(csrfToken()) . ';
  document.getElementById("quickSupplierError").style.display = "none";
  openModal("quickSupplierModal");
  setTimeout(function(){ document.getElementById("quickSupplierName").focus(); }, 50);
}
var quickVehicleHiddenId = "";
var quickVehicleTextId = "";
var quickVehicleButtonId = "";
var quickVehicleTargetRow = null;
function clearGanaVehicle(hiddenId, textId) {
  var hidden = document.getElementById(hiddenId);
  var text = document.getElementById(textId);
  if (hidden) hidden.value = "";
  if (text) text.textContent = "No vehicle selected";
  var prefix = hiddenId === "gpCreateVehicle" ? "gpPendingVehicle" : "gpePendingVehicle";
  ["Number","Description"].forEach(function(suffix){
    var pending = document.getElementById(prefix + suffix);
    if (pending) pending.value = "";
  });
}
function renderQuickExistingVehicles(transporterId) {
  var box = document.getElementById("quickVehicleExisting");
  if (!box) return;
  var matches = Object.keys(ganaVehicles || {}).map(function(id){ return ganaVehicles[id]; }).filter(function(v){
    return String(v.transporter_id || "") === String(transporterId || "");
  });
  if (!matches.length) {
    box.style.display = "none";
    box.innerHTML = "";
    return;
  }
  box.style.display = "block";
  box.innerHTML = "<div style=\"font-size:12px;font-weight:700;color:var(--muted);margin-bottom:6px\">Select Existing Vehicle (or add new below):</div><div style=\"display:flex;flex-wrap:wrap;gap:6px\"></div>";
  var wrap = box.lastChild;
  matches.forEach(function(v) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "btn-muted";
    b.style.cssText = "padding:5px 10px;font-size:12px";
    b.textContent = v.registration_number || "No Number";
    b.onclick = function() {
      applySelectedVehicle(String(v.id), b.textContent, "", "");
      closeModal(document.querySelector("#quickVehicleModal .modal-head button"));
      showToast("Vehicle selected.", "success");
    };
    wrap.appendChild(b);
  });
}
function applySelectedVehicle(vehicleId, label, number, description) {
  if (quickVehicleTargetRow) {
    var row = quickVehicleTargetRow;
    row.querySelector(\'input[name="row_vehicle_id[]"]\').value = vehicleId;
    row.querySelector(\'input[name="row_pending_vehicle_number[]"]\').value = number;
    row.querySelector(\'input[name="row_pending_vehicle_description[]"]\').value = description;
    var rBtn = row.querySelector(".row-veh-btn");
    if (rBtn) {
      rBtn.textContent = label || "+ Add Vehicle";
      rBtn.title = label || "Add / Select Vehicle";
    }
    return;
  }
  var hidden = document.getElementById(quickVehicleHiddenId);
  var text = document.getElementById(quickVehicleTextId);
  var button = document.getElementById(quickVehicleButtonId);
  if (hidden) hidden.value = vehicleId;
  if (text) text.textContent = label || "No vehicle selected";
  if (button) button.textContent = vehicleId ? "Change Vehicle" : "+ Add Vehicle";
  var prefix = quickVehicleHiddenId === "gpCreateVehicle" ? "gpPendingVehicle" : "gpePendingVehicle";
  document.getElementById(prefix + "Number").value = number;
  document.getElementById(prefix + "Description").value = description;
}
function openAddGanaVehicle(transporterSelectId, vehicleHiddenId, vehicleTextId, vehicleButtonId) {
  var transporterSel = document.getElementById(transporterSelectId);
  var transporterId = transporterSel ? transporterSel.value : "";
  if (!transporterId) {
    showToast("Please select a Transporter first.", "error");
    if (transporterSel) transporterSel.focus();
    return;
  }
  quickVehicleTargetRow = null;
  quickVehicleHiddenId = vehicleHiddenId;
  quickVehicleTextId = vehicleTextId;
  quickVehicleButtonId = vehicleButtonId;
  document.getElementById("quickVehicleForm").reset();
  document.querySelector("#quickVehicleForm input[name=csrf]").value = ' . json_encode(csrfToken()) . ';
  document.getElementById("quickVehicleTransporter").value = transporterId;
  document.getElementById("quickVehicleError").style.display = "none";
  renderQuickExistingVehicles(transporterId);
  openModal("quickVehicleModal");
  setTimeout(function(){ document.getElementById("quickVehicleNumber").focus(); }, 50);
}
function openAddRowGanaVehicle(btn, transporterSelectId) {
  var transporterSel = document.getElementById(transporterSelectId);
  var transporterId = transporterSel ? transporterSel.value : "";
  if (!transporterId) {
    showToast("Please select a Transporter first.", "error");
    if (transporterSel) transporterSel.focus();
    return;
  }
  quickVehicleTargetRow = btn.closest(".gana-sup-row");
  quickVehicleHiddenId = "";
  quickVehicleTextId = "";
  quickVehicleButtonId = "";
  document.getElementById("quickVehicleForm").reset();
  document.querySelector("#quickVehicleForm input[name=csrf]").value = ' . json_encode(csrfToken()) . ';
  document.getElementById("quickVehicleTransporter").value = transporterId;
  document.getElementById("quickVehicleError").style.display = "none";
  renderQuickExistingVehicles(transporterId);
  openModal("quickVehicleModal");
  setTimeout(function(){ document.getElementById("quickVehicleNumber").focus(); }, 50);
}
document.getElementById("quickVehicleForm").addEventListener("submit", function(e) {
  e.preventDefault();
  var form = e.currentTarget;
  var error = document.getElementById("quickVehicleError");
  var number = form.querySelector(\'input[name="registration_number"]\').value.trim();
  var description = form.querySelector(\'input[name="description"]\').value.trim();
  if (!number) {
    error.textContent = "Vehicle number is required.";
    error.style.display = "block";
    return;
  }
  applySelectedVehicle("__new_vehicle__", number, number, description);
  error.style.display = "none";
  closeModal(document.querySelector("#quickVehicleModal .modal-head button"));
  showToast("Vehicle details set for this row.", "success");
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
function buildGanaSupRowHtml(containerId, transporterSelectId, rowVehLabel) {
  var isEdit = containerId === "ganaEditSupRows";
  var mannFn = isEdit ? "syncGanaEditMann" : "syncGanaMann";
  var kgFn = isEdit ? "syncGanaEditKg" : "syncGanaKg";
  var rowRecordInput = isEdit ? `<input type="hidden" name="row_record_id[]" value="">` : "";
  var millReceivedField = isEdit ? `<label style="width:145px;flex:0 0 auto"><span style="font-size:11.5px">Mill Received</span><input type="number" step="0.01" min="0" name="row_mill_received[]" class="row-mill-received" value="0" style="padding:6px 10px;font-size:13px" oninput=\'updateGanaSummaries("` + containerId + `")\'></label>` : "";
  return `<div style="display:grid;grid-template-columns:1.4fr 1.2fr 0.7fr 0.7fr 0.9fr 0.9fr auto;gap:8px;align-items:end">` +
    rowRecordInput +
    `<label><span>Supplier <b style="color:#DC2626">*</b></span><select name="row_supplier_id[]" required>` + ganaSupOpts + `</select></label>` +
    `<label><span>Vehicle</span><input type="hidden" name="row_vehicle_id[]" value=""><input type="hidden" name="row_pending_vehicle_number[]" value=""><input type="hidden" name="row_pending_vehicle_description[]" value=""><button type="button" class="btn-muted row-veh-btn" style="width:100%;justify-content:center;padding:8px 10px;font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" onclick=\'openAddRowGanaVehicle(this, "` + transporterSelectId + `")\'>` + rowVehLabel + `</button></label>` +
    `<label><span>Mann <b style="color:#DC2626">*</b></span><input type="number" step="0.01" min="0.01" name="row_mann[]" value="0" required oninput=\'` + mannFn + `(this);updateGanaSummaries("` + containerId + `")\'></label>` +
    `<label><span>KG <b style="color:#DC2626">*</b></span><input type="number" step="0.01" min="0.1" name="row_kg[]" value="0" required oninput=\'` + kgFn + `(this);updateGanaSummaries("` + containerId + `")\'></label>` +
    `<label><span>Rate/Mann <b style="color:#DC2626">*</b></span><input type="number" step="0.01" min="0.01" name="row_rate[]" value="0" required oninput=\'updateGanaSummaries("` + containerId + `")\'></label>` +
    `<label><span>Rate/Mann (Mill) <b style="color:#DC2626">*</b></span><input type="number" step="0.01" min="0.01" name="row_mill_rate[]" value="0" required oninput=\'updateGanaSummaries("` + containerId + `")\'></label>` +
    `<button type="button" class="btn-icon danger" onclick=\'this.closest(".gana-sup-row").remove();updateGanaSummaries("` + containerId + `")\'>×</button>` +
    `</div>` +
    `<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-top:8px;padding-top:8px;border-top:1px dashed var(--border)">` +
    `<label style="width:125px;flex:0 0 auto"><span style="font-size:11.5px">Transport Rate (Per Mann) <b style="color:#DC2626">*</b></span><input type="hidden" name="row_transport_rent_per_mann[]" value="0"><input type="number" step="0.01" min="0.01" class="row-rent-pm" value="" required style="padding:6px 10px;font-size:13px" oninput=\'updateGanaSummaries("` + containerId + `")\'></label>` +
    `<label style="width:165px;flex:0 0 auto"><span style="font-size:11.5px">Minimum Vehicle Weight (Mann) <b style="color:#DC2626">*</b></span><input type="number" step="0.01" min="0" name="row_transport_min_weight_mann[]" class="row-min-weight" value="0" required style="padding:6px 10px;font-size:13px" oninput=\'updateGanaSummaries("` + containerId + `")\'></label>` +
    `<label style="width:260px;flex:1 1 260px"><span class="row-paid-label" style="font-size:11.5px">Transport Rent Total: Rs. 0</span><input type="hidden" name="row_transport_rent_paid[]" value="0"><input type="number" step="0.01" min="0" class="row-rent-paid" value="0" disabled style="padding:6px 10px;font-size:13px" oninput=\'updateGanaSummaries("` + containerId + `")\'><small class="row-rent-breakdown" style="display:block;font-size:10.5px;line-height:1.35;margin-top:3px"></small></label>` +
    millReceivedField +
    `<small class="row-full-wrap" style="display:inline-flex;align-items:center;gap:6px;padding-top:16px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap"><input type="checkbox" class="row-rent-full" onchange=\'updateGanaSummaries("` + containerId + `")\' style="width:auto;margin:0"> Pay My Share in Full</small>` +
    `<small class="row-rent-warn" style="color:#b91c1c;font-size:11.5px;padding-top:16px"></small>` +
    `<div style="margin-left:auto;padding-top:10px"><input type="hidden" name="row_transport_paid_by_mill[]" value="0"><button type="button" class="mill-transport-btn row-by-mill-btn" aria-pressed="false" onclick=\'toggleRowTransportByMill(this, "` + containerId + `")\'><span>Transport Paid By Mill</span><span class="mt-track"><span class="mt-knob"><svg viewBox="0 0 16 16"><polyline points="3.5 8.5 6.5 11.5 12.5 4.5"></polyline></svg></span></span></button></div>` +
    `</div>` +
    `<div class="gana-row-summary" style="color:var(--muted);font-size:12px;margin-top:6px"></div>`;
}
function addGanaSupRow() {
  var d = document.createElement("div");
  d.className = "gana-sup-row";
  d.style.cssText = "background:var(--muted-surface);padding:10px;border-radius:10px;border:1px solid var(--border)";
  d.innerHTML = buildGanaSupRowHtml("ganaSupRows", "gpCreateTransporter", "+ Add Vehicle");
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
function toggleRowTransportByMill(btn, containerId) {
  var row = btn.closest(".gana-sup-row");
  if (!row) return;
  var hid = row.querySelector(\'input[name="row_transport_paid_by_mill[]"]\');
  if (!hid) return;
  hid.value = hid.value === "1" ? "0" : "1";
  updateGanaSummaries(containerId);
}
function updateGanaSummaries(containerId) {
  var container = document.getElementById(containerId);
  if (!container) return;
  var rows = Array.prototype.slice.call(container.children);
  var isEdit = containerId === "ganaEditSupRows";
  var totalNet = 0, totalBill = 0, totalPayable = 0, totalMillSale = 0, totalEstimatedProfit = 0;
  var totalTransport = 0, totalTransportPaid = 0, totalMillTransportPaid = 0;

  rows.forEach(function(row) {
    var kgEl = row.querySelector("[name=\"row_kg[]\"]");
    var rateEl = row.querySelector("[name=\"row_rate[]\"]");
    var millRateEl = row.querySelector("[name=\"row_mill_rate[]\"]");
    var byMillHid = row.querySelector(\'input[name="row_transport_paid_by_mill[]"]\');
    var byMillBtn = row.querySelector(".row-by-mill-btn");
    var rentPmEl = row.querySelector(".row-rent-pm");
    var rentPmHid = row.querySelector(\'input[name="row_transport_rent_per_mann[]"]\');
    var minWeightEl = row.querySelector(".row-min-weight");
    var rentPaidEl = row.querySelector(".row-rent-paid");
    var rentPaidHid = row.querySelector(\'input[name="row_transport_rent_paid[]"]\');
    var rentFullChk = row.querySelector(".row-rent-full");
    var rentFullWrap = row.querySelector(".row-full-wrap");
    var paidLabel = row.querySelector(".row-paid-label");
    var rentBreakdown = row.querySelector(".row-rent-breakdown");
    var warnEl = row.querySelector(".row-rent-warn");
    var millReceivedEl = row.querySelector(".row-mill-received");

    var paidByMill = !!(byMillHid && byMillHid.value === "1");
    if (byMillBtn) {
      byMillBtn.classList.toggle("is-active", paidByMill);
      byMillBtn.setAttribute("aria-pressed", paidByMill ? "true" : "false");
    }
    if (rentFullWrap) {
      rentFullWrap.style.opacity = paidByMill ? "0.5" : "1";
      rentFullWrap.style.color = paidByMill ? "#9CA3AF" : "";
      rentFullWrap.style.cursor = paidByMill ? "not-allowed" : "pointer";
    }
    if (rentPmEl) rentPmEl.disabled = false;
    if (paidByMill) {
      if (rentFullChk) { rentFullChk.checked = false; rentFullChk.disabled = true; }
      if (rentPaidEl) { rentPaidEl.value = "0"; rentPaidEl.disabled = true; }
    } else {
      if (rentFullChk) rentFullChk.disabled = false;
    }

    var gross = parseFloat(kgEl ? kgEl.value : 0) || 0;
    var net = Math.max(0, gross);
    var rate = parseFloat(rateEl ? rateEl.value : 0) || 0;
    var millRate = parseFloat(millRateEl ? millRateEl.value : 0) || 0;
    var rentPerMann = parseFloat(rentPmEl ? rentPmEl.value : 0) || 0;
    var minimumWeightMann = Math.max(0, parseFloat(minWeightEl ? minWeightEl.value : 0) || 0);
    var actualMann = net / 40;
    var rowTransport = Math.max(actualMann, minimumWeightMann) * rentPerMann;
    var myTransportShare = actualMann * rentPerMann;
    var shortfallPenalty = Math.max(0, minimumWeightMann - actualMann) * rentPerMann;
    var supplierPenalty = shortfallPenalty;
    if (!paidByMill && rentFullChk && rentFullChk.checked && rentPaidEl) {
      rentPaidEl.value = myTransportShare > 0 ? myTransportShare.toFixed(2) : "0";
    }
    if (rentPaidEl) {
      rentPaidEl.disabled = paidByMill || !(rentPerMann > 0);
      if (paidByMill || rentPerMann <= 0) rentPaidEl.value = "0";
      rentPaidEl.max = rowTransport.toFixed(2);
    }
    var rowPaid = paidByMill ? 0 : (parseFloat(rentPaidEl ? rentPaidEl.value : 0) || 0);
    if (rentPmHid) rentPmHid.value = rentPerMann.toString();
    if (rentPaidHid) rentPaidHid.value = rowPaid.toString();

    if (paidLabel) {
      paidLabel.innerHTML = "Transport Rent Total: <strong>Rs. " + rowTransport.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong>";
    }
    if (rentBreakdown) {
      if (paidByMill) {
        rentBreakdown.innerHTML = "Mill pays actual load: <strong>Rs. " + myTransportShare.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong>" +
          (shortfallPenalty > 0
            ? " <span style=\"color:#b91c1c;font-weight:600\">Supplier shortfall: Rs. " + shortfallPenalty.toLocaleString(undefined,{maximumFractionDigits:2}) + " (deducted from supplier payable)</span>"
            : "");
      } else {
        rentBreakdown.innerHTML = "Your share: <strong>Rs. " + myTransportShare.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong>" +
          " <span style=\"color:#b91c1c;font-weight:600\">Supplier shortfall: Rs. " + shortfallPenalty.toLocaleString(undefined,{maximumFractionDigits:2}) + " (deducted from supplier payable)</span>";
      }
    }
    if (rentPaidEl) {
      if (!paidByMill && rowPaid > rowTransport + 0.009) {
        rentPaidEl.setCustomValidity("Transport Rent Paid cannot exceed calculated rent of Rs. " + rowTransport.toLocaleString(undefined,{maximumFractionDigits:2}));
        if (warnEl) warnEl.textContent = "Warning: exceeds rent by Rs. " + (rowPaid - rowTransport).toLocaleString(undefined,{maximumFractionDigits:2});
      } else {
        rentPaidEl.setCustomValidity("");
        if (warnEl) warnEl.textContent = "";
      }
    }

    var bill = net / 40 * rate;
    var payable = Math.max(0, bill - supplierPenalty);
    var millSale = net / 40 * millRate;
    if (millReceivedEl) {
      var millReceived = parseFloat(millReceivedEl.value) || 0;
      millReceivedEl.max = millSale.toFixed(2);
      millReceivedEl.setCustomValidity(millReceived > millSale + 0.009 ? "Mill received amount cannot exceed the mill bill of Rs. " + millSale.toLocaleString(undefined,{maximumFractionDigits:2}) : "");
    }
    var effectiveTransport = paidByMill ? myTransportShare : rowTransport;
    var transportForBalance = paidByMill ? 0 : rowTransport;
    var estimatedProfit = millSale - payable - effectiveTransport;
    totalNet += net;
    totalBill += bill;
    totalPayable += payable;
    totalMillSale += millSale;
    totalTransport += transportForBalance;
    totalTransportPaid += rowPaid;
    totalMillTransportPaid += paidByMill ? myTransportShare : 0;
    totalEstimatedProfit += estimatedProfit;

    var summary = row.querySelector(".gana-row-summary");
    if (summary) {
      var tLabel = paidByMill
        ? ("Mill paid actual Rs. " + myTransportShare.toLocaleString(undefined,{maximumFractionDigits:2}) + "; supplier shortfall Rs. " + shortfallPenalty.toLocaleString(undefined,{maximumFractionDigits:2}))
        : ("Rs. " + rowTransport.toLocaleString(undefined,{maximumFractionDigits:2}) + " (Paid: Rs. " + rowPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + ")");
      var penaltyPayer = "Deducted from supplier";
      summary.innerHTML = "Gross: " + gross.toFixed(2) + " KG &nbsp; | &nbsp; Net: " + net.toFixed(2) + " KG &nbsp; | &nbsp; Bill: Rs. " + bill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Min-weight penalty: Rs. " + shortfallPenalty.toLocaleString(undefined,{maximumFractionDigits:2}) + " (" + penaltyPayer + ") &nbsp; | &nbsp; Mill: Rs. " + millSale.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport: " + tLabel + " &nbsp; | &nbsp; <strong>Payable: Rs. " + payable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; Profit: Rs. " + estimatedProfit.toLocaleString(undefined,{maximumFractionDigits:2});
    }
  });
  var grand = document.getElementById(isEdit ? "ganaEditGrandSummary" : "ganaCreateGrandSummary");
  if (grand) {
    var transportBal = Math.max(0, totalTransport - totalTransportPaid);
    grand.innerHTML = "<strong>Overall Net: " + totalNet.toFixed(2) + " KG (" + (totalNet/40).toFixed(2) + " Mann)</strong> &nbsp; | &nbsp; Supplier Bills: Rs. " + totalBill.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Mill Sale: Rs. " + totalMillSale.toLocaleString(undefined,{maximumFractionDigits:2}) + " &nbsp; | &nbsp; Transport Rent: Rs. " + totalTransport.toLocaleString(undefined,{maximumFractionDigits:2}) + " (Paid: Rs. " + totalTransportPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + ", Bal: Rs. " + transportBal.toLocaleString(undefined,{maximumFractionDigits:2}) + "; Mill-paid actual: Rs. " + totalMillTransportPaid.toLocaleString(undefined,{maximumFractionDigits:2}) + ") &nbsp; | &nbsp; <strong>Estimated Profit: Rs. " + totalEstimatedProfit.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong> &nbsp; | &nbsp; <strong>Total Payable: Rs. " + totalPayable.toLocaleString(undefined,{maximumFractionDigits:2}) + "</strong>";
  }
}
function addGanaEditSupRow(data, parentPurchase) {
  data = data || {};
  parentPurchase = parentPurchase || {};
  var d = document.createElement("div");
  d.className = "gana-sup-row";
  d.style.cssText = "background:var(--muted-surface);padding:10px;border-radius:10px;border:1px solid var(--border)";
  var rowVeh = data.vehicle_id ? (ganaVehicles[data.vehicle_id] || null) : null;
  var rowVehLabel = rowVeh ? (rowVeh.registration_number || "No Number") : "+ Add Vehicle";
  d.innerHTML = buildGanaSupRowHtml("ganaEditSupRows", "gpe_transporter_id", rowVehLabel);
  document.getElementById("ganaEditSupRows").appendChild(d);
  d.querySelector(\'input[name="row_record_id[]"]\').value = data.id || "";
  d.querySelector(\'input[name="row_mill_received[]"]\').value = data.mill_received_amount || "0";
  d.querySelector(\'select[name="row_supplier_id[]"]\').value = data.supplier_id || "";
  d.querySelector(\'input[name="row_vehicle_id[]"]\').value = data.vehicle_id || "";
  var byMill = (data.transport_paid_by_mill !== undefined && data.transport_paid_by_mill !== "") ? data.transport_paid_by_mill : (parentPurchase.transport_paid_by_mill || "0");
  var rentPm = (data.transport_rent_per_mann !== undefined && data.transport_rent_per_mann !== "") ? data.transport_rent_per_mann : (parentPurchase.transport_rent_per_mann || "");
  var minWeightMann = data.transport_min_weight_mann || "0";
  var rentPd = (data.transport_rent_paid !== undefined && data.transport_rent_paid !== "") ? data.transport_rent_paid : "0";
  d.querySelector(\'input[name="row_transport_paid_by_mill[]"]\').value = byMill === "1" ? "1" : "0";
  d.querySelector(".row-rent-pm").value = rentPm;
  d.querySelector(".row-min-weight").value = minWeightMann;
  d.querySelector(".row-rent-paid").value = rentPd || "0";
  d.querySelector(\'input[name="row_kg[]"]\').value = data.gross_kg || "0";
  d.querySelector(\'input[name="row_mann[]"]\').value = +((parseFloat(d.querySelector(\'input[name="row_kg[]"]\').value) || 0) / 40).toFixed(2);
  d.querySelector(\'input[name="row_rate[]"]\').value = data.rate_per_mann || "0";
  d.querySelector(\'input[name="row_mill_rate[]"]\').value = data.mill_rate_per_mann || "0";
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
  if (document.getElementById("gpe_mill_id")) document.getElementById("gpe_mill_id").value = p.mill_id || "";
  var tid = p.transporter_id || "";
  var vehicle = p.vehicle_id ? (ganaVehicles[p.vehicle_id] || null) : null;
  if (!tid && vehicle) tid = vehicle.transporter_id || "";
  document.getElementById("gpe_transporter_id").value = tid;
  document.getElementById("gpe_notes").value = p.notes || "";
  document.getElementById("ganaEditSupRows").innerHTML = "";
  (data.rows || []).forEach(function(row) { addGanaEditSupRow(row, p); });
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
