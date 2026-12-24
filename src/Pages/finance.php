<?php
declare(strict_types=1);

function handleFinanceRoutes(string $route): bool
{
    if ($route === '/cash-flow') {
        return false;
    }
    if ($route === '/receivable-payable') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $partyType = in_array($_POST['party_type'] ?? '', ['supplier', 'vehicle', 'transporter'], true) ? $_POST['party_type'] : 'customer';
            $partyId = trim((string)($_POST['party_id'] ?? ''));
            $amount = max(0.0, (float)($_POST['amount'] ?? 0));
            $date = trim((string)($_POST['payment_date'] ?? date('Y-m-d')));
            $note = trim((string)($_POST['note'] ?? 'Settlement'));

            if ($partyId !== '' && $amount > 0) {
                CsvStore::insert('payments', [
                    'party_type' => $partyType,
                    'party_id' => $partyId,
                    'direction' => $partyType === 'customer' ? 'in' : 'out',
                    'amount' => (string)$amount,
                    'payment_date' => $date,
                    'reference_type' => 'settlement',
                    'reference_id' => '',
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'note' => $note,
                ]);
                $partyTable = $partyType === 'customer' ? 'customers' : ($partyType === 'transporter' ? 'transporters' : ($partyType === 'vehicle' ? 'vehicles' : 'suppliers'));
                $party = CsvStore::find($partyTable, $partyId);
                CsvStore::insert('cash_transactions', [
                    'date' => $date,
                    'type' => $partyType === 'customer' ? 'in' : 'out',
                    'amount' => (string)$amount,
                    'account_type' => 'cash',
                    'bank_account_id' => '',
                    'category' => $partyType === 'customer' ? 'Customer Receipt' : (($partyType === 'transporter' || $partyType === 'vehicle') ? 'Transporter Payment' : 'Supplier Payment'),
                    'party_name' => $party['name'] ?? '',
                    'reference_type' => 'settlement',
                    'reference_id' => $partyId,
                    'description' => $note,
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                setFlash('Payment recorded.');
            }
            redirect('receivable-payable');
        }

        $range = periodRange();
        $custStats = Services::getAllCustomerStats();
        $supStats = Services::getAllSupplierStats();
        $vehStats = Services::getAllTransporterStats();
        $receivables = array_filter($custStats, fn($s) => abs((float)$s['balance']) > 0.01);
        $payables = array_filter($supStats, fn($s) => abs((float)$s['balance']) > 0.01);
        $vehPayables = array_filter($vehStats, fn($v) => abs((float)$v['balance']) > 0.01);
        $totRec = array_sum(array_map(fn($s) => (float)$s['balance'], $custStats));
        $totPay = array_sum(array_map(fn($s) => (float)$s['balance'], $supStats))
            + array_sum(array_map(fn($v) => (float)$v['balance'], $vehStats));

        Layout::start('Receivable & Payable', '/receivable-payable');
        echo Layout::pageHeader('Receivable & Payable', 'Track outstanding balances and settlements');
        echo Layout::periodBar('/receivable-payable', $range);

        echo '<div class="kpi-grid">';
        echo '<a class="kpi-card clickable" href="customers"><div><span>Receivable</span><strong>' . h(money($totRec)) . '</strong><small>' . count($receivables) . ' customers</small></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="suppliers"><div><span>Payable</span><strong>' . h(money($totPay)) . '</strong><small>' . (count($payables) + count($vehPayables)) . ' suppliers &amp; vehicles</small></div><div class="kpi-icon gold">' . Layout::icon('arrow-up-right', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="reports?tab=recpay"><div><span>Net Position</span><strong>' . h(money($totRec - $totPay)) . '</strong><small>Receivable - Payable</small></div><div class="kpi-icon">' . Layout::icon('arrow-left-right', 20) . '</div></a>';
        echo '</div>';

        echo '<div class="card-grid">';
        echo '<section class="panel"><h3>Customer Receivables</h3>';
        if (empty($receivables)) {
            echo '<div class="empty-state">No outstanding customer balances.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Customer</th><th>Total Sales</th><th>Paid</th><th>Balance</th><th>Action</th></tr></thead><tbody>';
            foreach ($receivables as $id => $s) {
                echo '<tr><td><strong>' . h($s['customer']['name']) . '</strong></td><td>' . h(money($s['sales_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td>';
                echo '<td><button type="button" class="btn-muted" onclick="openSettle(\'customer\',\'' . h($id) . '\',\'' . h($s['customer']['name']) . '\',' . (float)$s['balance'] . ')">Receive</button></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<section class="panel"><h3>Supplier Payables</h3>';
        if (empty($payables)) {
            echo '<div class="empty-state">No outstanding supplier balances.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Farmer / Supplier</th><th>Purchased</th><th>Paid</th><th>Balance</th><th>Action</th></tr></thead><tbody>';
            foreach ($payables as $id => $s) {
                echo '<tr><td><strong>' . h($s['supplier']['name']) . '</strong></td><td>' . h(money($s['purchase_total'])) . '</td><td>' . h(money($s['paid_total'])) . '</td><td><strong>' . h(money($s['balance'])) . '</strong></td>';
                echo '<td><button type="button" class="btn-muted" onclick="openSettle(\'supplier\',\'' . h($id) . '\',\'' . h($s['supplier']['name']) . '\',' . (float)$s['balance'] . ')">Pay</button></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section></div>';

        echo '<section class="panel"><h3>Transporter / Transport Payables</h3>';
        if (empty($vehPayables)) {
            echo '<div class="empty-state">No outstanding transporter balances.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Transporter</th><th>Vehicles / Trips</th><th>Rent Earned</th><th>Paid</th><th>Balance</th><th>Action</th></tr></thead><tbody>';
            foreach ($vehPayables as $id => $v) {
                echo '<tr><td><strong>' . h($v['transporter']['name']) . '</strong></td><td>' . $v['vehicle_count'] . ' / ' . $v['trips'] . '</td><td>' . h(money($v['rent_total'])) . '</td><td>' . h(money($v['paid_total'])) . '</td><td><strong>' . h(money($v['balance'])) . '</strong></td>';
                echo '<td><button type="button" class="btn-muted" onclick="openSettle(\'transporter\',\'' . h($id) . '\',\'' . h($v['transporter']['name']) . '\',' . (float)$v['balance'] . ')">Pay</button></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';

        echo '<dialog class="modal" id="settleModal"><div class="modal-head"><h2 id="settleTitle">Record Payment</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="party_type" id="settleType"><input type="hidden" name="party_id" id="settleId">';
        echo '<label>Amount (Rs.)<input type="number" step="0.01" min="0.01" name="amount" id="settleAmount" required></label>';
        echo '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-weight:600;margin-top:-4px"><input type="checkbox" id="settlePayFull" style="width:auto;margin:0"> Pay / Receive in Full</label>';
        echo '<label>Date<input type="date" name="payment_date" value="' . h(date('Y-m-d')) . '" required></label>';
        echo '<label>Note<input type="text" name="note" value="Ledger settlement"></label>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Payment</button></div></form></dialog>';
        echo '<script>
var _settleBalance=0;
function openSettle(t,id,name,bal){
  _settleBalance=Math.abs(parseFloat(bal||0)||0);
  document.getElementById("settleType").value=t;
  document.getElementById("settleId").value=id;
  document.getElementById("settleTitle").textContent=(t==="customer"?"Receive from ":"Pay to ")+name+(_settleBalance>0?" — Due: Rs. "+_settleBalance.toLocaleString(undefined,{maximumFractionDigits:0}):"");
  var amt=document.getElementById("settleAmount");
  var chk=document.getElementById("settlePayFull");
  amt.value="";
  if(chk){
    chk.checked=false;
    chk.onchange=function(){ amt.value=chk.checked && _settleBalance>0 ? _settleBalance.toFixed(2) : ""; };
  }
  openModal("settleModal");
}
</script>';
        Layout::end();
        return true;
    }

    if ($route === '/bank-accounts') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'create';
            if ($action === 'delete') {
                $id = (string)($_POST['id'] ?? '');
                $blockReason = Services::canDelete('bank_accounts', $id);
                if ($blockReason !== null) {
                    setFlash($blockReason, 'error');
                    redirect('bank-accounts');
                }
                CsvStore::softDelete('bank_accounts', $id, '', currentUser()['name'] ?? 'Admin', 'Deleted bank account');
                setFlash('Bank account moved to Recycle Bin.');
            } elseif ($action === 'update') {
                CsvStore::update('bank_accounts', (string)($_POST['id'] ?? ''), [
                    'name' => trim((string)($_POST['name'] ?? '')),
                    'account_title' => trim((string)($_POST['account_title'] ?? '')),
                    'account_number' => trim((string)($_POST['account_number'] ?? '')),
                    'opening_balance' => (string)(float)($_POST['opening_balance'] ?? 0),
                    'color' => trim((string)($_POST['color'] ?? '#0A4D2E')),
                ]);
                setFlash('Bank account updated.');
            } else {
                CsvStore::insert('bank_accounts', [
                    'name' => trim((string)($_POST['name'] ?? '')),
                    'account_title' => trim((string)($_POST['account_title'] ?? '')),
                    'account_number' => trim((string)($_POST['account_number'] ?? '')),
                    'opening_balance' => (string)(float)($_POST['opening_balance'] ?? 0),
                    'color' => trim((string)($_POST['color'] ?? '#0A4D2E')),
                ]);
                setFlash('Bank account added.');
            }
            redirect('bank-accounts');
        }

        $banks = CsvStore::read('bank_accounts');
        $balances = Services::getBankBalances();

        $ledgerBankId = trim((string)($_GET['ledger'] ?? ''));
        if ($ledgerBankId !== '') {
            $bRec = CsvStore::find('bank_accounts', $ledgerBankId);
            if ($bRec) {
                $bTx = array_filter(CsvStore::read('cash_transactions'), fn($t) => ($t['account_type'] ?? '') === 'bank' && (string)($t['bank_account_id'] ?? '') === $ledgerBankId);
                $bExp = array_filter(CsvStore::read('expenses'), fn($e) => ($e['payment_method'] ?? '') === 'bank' && (string)($e['bank_account_id'] ?? '') === $ledgerBankId);
                $depTot = array_sum(array_map(fn($t) => ($t['type'] ?? '') === 'in' ? (float)$t['amount'] : 0.0, $bTx));
                $witTot = array_sum(array_map(fn($t) => ($t['type'] ?? '') === 'out' ? (float)$t['amount'] : 0.0, $bTx))
                    + array_sum(array_map(fn($e) => (float)$e['amount'], $bExp));

                Layout::start($bRec['name'] . ' Ledger', '/bank-accounts');
                echo Layout::pageHeader(
                    $bRec['name'] . ' — Bank Statement',
                    $bRec['account_title'] . ($bRec['account_number'] ? ' • ' . $bRec['account_number'] : ''),
                    '<a href="bank-accounts" class="btn-muted">← Back to Bank Accounts</a><button type="button" class="btn-primary" onclick="window.print()">' . Layout::icon('printer', 16) . ' Print Statement</button>'
                );
                echo '<div class="kpi-grid">';
                echo '<div class="kpi-card"><div><span>Opening Balance</span><strong>' . h(money($bRec['opening_balance'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('building2', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Total Deposits</span><strong>' . h(money($depTot)) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Withdrawals &amp; Expenses</span><strong>' . h(money($witTot)) . '</strong></div><div class="kpi-icon red">' . Layout::icon('arrow-up-right', 20) . '</div></div>';
                echo '<div class="kpi-card"><div><span>Current Balance</span><strong>' . h(money($balances[$ledgerBankId] ?? 0)) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('wallet', 20) . '</div></div>';
                echo '</div>';
                echo '<section class="panel"><h3>Statement Transactions</h3><div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Party / Category</th><th>Amount</th><th>Notes</th></tr></thead><tbody>';
                foreach ($bTx as $t) {
                    echo '<tr><td>' . h($t['date']) . '</td><td><span class="badge ' . (($t['type'] ?? '') === 'in' ? 'green' : 'red') . '">' . (($t['type'] ?? '') === 'in' ? 'Deposit' : 'Withdrawal') . '</span></td><td>' . h($t['party_name'] ?: $t['category']) . '</td><td><strong>' . h(money($t['amount'])) . '</strong></td><td>' . h($t['description']) . '</td></tr>';
                }
                foreach ($bExp as $e) {
                    echo '<tr><td>' . h($e['date']) . '</td><td><span class="badge red">Expense</span></td><td>' . h($e['category']) . '</td><td><strong>' . h(money($e['amount'])) . '</strong></td><td>' . h($e['description']) . '</td></tr>';
                }
                if (empty($bTx) && empty($bExp)) echo '<tr><td colspan="5" style="text-align:center;color:var(--muted)">No bank transactions recorded yet.</td></tr>';
                echo '</tbody></table></div></section>';
                echo Layout::printFooter();
                Layout::end();
                return true;
            }
        }

        Layout::start('Bank Accounts', '/bank-accounts');
        echo Layout::pageHeader(
            'Bank Accounts',
            'Bank ledger management',
            '<button type="button" class="btn-primary" onclick="openBankCreate()">' . Layout::icon('plus', 16) . ' Add Bank</button>'
        );

        if (empty($banks)) {
            echo '<div class="empty-state">No bank accounts added yet.</div>';
        } else {
            echo '<div class="data-grid">';
            foreach ($banks as $b) {
                $bal = $balances[(string)$b['id']] ?? 0.0;
                echo '<article class="entity-card" data-search-item>';
                echo '<div class="entity-head"><div class="avatar" style="background:' . h($b['color'] ?: '#0A4D2E') . '">' . h(strtoupper(substr($b['name'], 0, 1))) . '</div>';
                echo '<div class="entity-title"><strong>' . h($b['name']) . '</strong><span>' . h($b['account_title']) . ' • ' . h($b['account_number']) . '</span></div></div>';
                echo '<div class="entity-stats" style="grid-template-columns:1fr 1fr"><div><span>Current Balance</span><strong>' . h(money($bal)) . '</strong></div><div><span>Opening</span><strong>' . h(money($b['opening_balance'])) . '</strong></div></div>';
                $bJson = h(json_encode($b, JSON_UNESCAPED_UNICODE));
                echo '<div class="entity-actions"><a href="bank-accounts?ledger=' . h($b['id']) . '" class="btn-muted" style="padding:5px 10px;font-size:12px">' . Layout::icon('eye', 14) . ' Ledger</a><button type="button" class="btn-icon" title="Edit" onclick=\'openBankEdit(' . $bJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this bank account?"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($b['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></div>';
                echo '</article>';
            }
            echo '</div>';
        }

        echo '<dialog class="modal" id="bankModal"><div class="modal-head"><h2 id="bankModalTitle">Add Bank Account</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="bankForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="bankAction" value="create"><input type="hidden" name="id" id="bankId" value="">';
        echo '<div class="form-grid"><label>Bank Name<input type="text" name="name" id="bk_name" required></label><label>Account Title<input type="text" name="account_title" id="bk_account_title" required></label><label>Account Number<input type="text" name="account_number" id="bk_account_number"></label><label>Opening Balance<input type="number" step="0.01" name="opening_balance" id="bk_opening_balance" value="0"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Bank</button></div></form></dialog>';
        echo '<script>
function openBankCreate(){document.getElementById("bankModalTitle").textContent="Add Bank Account";document.getElementById("bankAction").value="create";document.getElementById("bankId").value="";document.getElementById("bankForm").reset();openModal("bankModal");}
function openBankEdit(r){document.getElementById("bankModalTitle").textContent="Edit Bank Account";document.getElementById("bankAction").value="update";document.getElementById("bankId").value=r.id||"";["name","account_title","account_number","opening_balance"].forEach(function(k){var el=document.getElementById("bk_"+k);if(el)el.value=r[k]||"";});openModal("bankModal");}
</script>';
        Layout::end();
        return true;
    }

    if ($route === '/cash-flow') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'create';
            if ($action === 'delete') {
                $cashId = (string)($_POST['id'] ?? '');
                $tx = CsvStore::find('cash_transactions', $cashId);
                if ($tx !== null) {
                    $referenceType = (string)($tx['reference_type'] ?? '');
                    $referenceId = (string)($tx['reference_id'] ?? '');
                    $amount = (float)($tx['amount'] ?? 0);
                    if ($referenceType === 'purchase') {
                        $purchase = CsvStore::find('purchase_invoices', $referenceId);
                        if ($purchase) {
                            $paid = max(0.0, (float)$purchase['paid_amount'] - $amount);
                            $net = (float)$purchase['net_payable'];
                            $remaining = max(0.0, round($net - $paid, 2));
                            CsvStore::update('purchase_invoices', $referenceId, [
                                'paid_amount' => (string)$paid,
                                'remaining_amount' => (string)$remaining,
                                'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                            ]);
                        }
                    } elseif ($referenceType === 'sale') {
                        $sale = CsvStore::find('sales_invoices', $referenceId);
                        if ($sale) {
                            $paid = max(0.0, (float)$sale['paid_amount'] - $amount);
                            $net = (float)$sale['net_amount'];
                            $remaining = max(0.0, round($net - $paid, 2));
                            CsvStore::update('sales_invoices', $referenceId, [
                                'paid_amount' => (string)$paid,
                                'remaining_amount' => (string)$remaining,
                                'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                            ]);
                        }
                    } elseif ($referenceType === 'gana_mill_entry') {
                        $entry = CsvStore::find('gana_mill_entries', $referenceId);
                        if ($entry) {
                            $received = max(0.0, (float)$entry['received_amount'] - $amount);
                            CsvStore::update('gana_mill_entries', $referenceId, [
                                'received_amount' => (string)$received,
                                'status' => $received > 0 ? 'Received' : 'Pending',
                            ]);
                        }
                    } elseif ($referenceType === 'gana_sale') {
                        $sale = CsvStore::find('gana_sales', $referenceId);
                        if ($sale) {
                            $paid = max(0.0, (float)$sale['paid_amount'] - $amount);
                            $net = (float)$sale['total_amount'];
                            $remaining = max(0.0, round($net - $paid, 2));
                            CsvStore::update('gana_sales', $referenceId, [
                                'paid_amount' => (string)$paid,
                                'remaining_amount' => (string)$remaining,
                                'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                            ]);
                        }
                    } elseif ($referenceType === 'settlement') {
                        CsvStore::deleteWhere('payments', fn($p) => (string)$p['id'] === $referenceId);
                    } elseif ($referenceType === 'gana_purchase') {
                        if (($tx['category'] ?? '') === 'Vehicle / Transport Advance') {
                            CsvStore::deleteWhere('payments', fn($p) =>
                                ($p['reference_type'] ?? '') === 'gana_purchase'
                                && (string)$p['reference_id'] === $referenceId
                                && (float)$p['amount'] === $amount
                            );
                        } else {
                            $purchase = CsvStore::find('gana_purchases', $referenceId);
                            if ($purchase) {
                                $paid = max(0.0, (float)$purchase['paid_amount'] - $amount);
                                $rows = array_values(array_filter(CsvStore::read('gana_purchase_suppliers'), fn($r) => (string)$r['gana_purchase_id'] === $referenceId));
                                $remainingToSubtract = $amount;
                                foreach ($rows as $row) {
                                    if ($remainingToSubtract <= 0.009) break;
                                    $rowPaid = (float)$row['paid_amount'];
                                    $subtract = min($rowPaid, $remainingToSubtract);
                                    $newPaid = max(0.0, $rowPaid - $subtract);
                                    $rowAmount = (float)$row['amount'];
                                    CsvStore::update('gana_purchase_suppliers', (string)$row['id'], [
                                        'paid_amount' => (string)$newPaid,
                                        'remaining_amount' => (string)max(0.0, round($rowAmount - $newPaid, 2)),
                                    ]);
                                    $remainingToSubtract = round($remainingToSubtract - $subtract, 2);
                                }
                                CsvStore::update('gana_purchases', $referenceId, ['paid_amount' => (string)$paid]);
                            }
                        }
                    }
                    CsvStore::softDelete('cash_transactions', $cashId, '', currentUser()['name'] ?? 'Admin', 'Deleted linked cash transaction');
                    Services::syncGanaTransportPaymentLinks();
                } else {
                    CsvStore::softDelete('cash_transactions', $cashId, '', currentUser()['name'] ?? 'Admin', 'Deleted cash transaction');
                }
                setFlash('Transaction moved to Recycle Bin.');
            } elseif ($action === 'update') {
                $cashId = (string)($_POST['id'] ?? '');
                $tx = CsvStore::find('cash_transactions', $cashId);
                $date = trim((string)($_POST['date'] ?? date('Y-m-d')));
                $amount = (float)($_POST['amount'] ?? 0);
                if ($tx !== null) {
                    Services::adjustSourceFromLinkedCash($tx, $amount, $date);
                }
                CsvStore::update('cash_transactions', $cashId, [
                    'date' => trim((string)($_POST['date'] ?? date('Y-m-d'))),
                    'type' => ($_POST['type'] ?? 'in') === 'out' ? 'out' : 'in',
                    'amount' => (string)(float)($_POST['amount'] ?? 0),
                    'account_type' => ($_POST['account_type'] ?? 'cash') === 'bank' ? 'bank' : 'cash',
                    'bank_account_id' => trim((string)($_POST['bank_account_id'] ?? '')),
                    'category' => trim((string)($_POST['source'] ?? 'Manual')),
                    'party_name' => trim((string)($_POST['party_name'] ?? '')),
                    'description' => trim((string)($_POST['notes'] ?? '')),
                ]);
                setFlash('Cash transaction updated.');
            } else {
                CsvStore::insert('cash_transactions', [
                    'date' => trim((string)($_POST['date'] ?? date('Y-m-d'))),
                    'type' => ($_POST['type'] ?? 'in') === 'out' ? 'out' : 'in',
                    'amount' => (string)(float)($_POST['amount'] ?? 0),
                    'account_type' => ($_POST['account_type'] ?? 'cash') === 'bank' ? 'bank' : 'cash',
                    'bank_account_id' => trim((string)($_POST['bank_account_id'] ?? '')),
                    'category' => trim((string)($_POST['source'] ?? 'Manual')),
                    'party_name' => trim((string)($_POST['party_name'] ?? '')),
                    'reference_type' => 'manual',
                    'reference_id' => '',
                    'description' => trim((string)($_POST['notes'] ?? '')),
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                setFlash('Cash transaction added.');
            }
            redirect('cash-flow');
        }

        $range = periodRange();
        $summary = Services::getCashFlowSummary($range);
        $banks = CsvStore::read('bank_accounts');

        Layout::start('Cash Flow', '/cash-flow');
        echo Layout::pageHeader(
            'Cash Flow',
            'All cash in and cash out transactions',
            '<button type="button" class="btn-primary" onclick="openCashCreate()">' . Layout::icon('plus', 16) . ' Add Transaction</button>'
        );
        echo Layout::periodBar('/cash-flow', $range);

        echo '<div class="kpi-grid">';
        echo '<a class="kpi-card clickable" href="cash-flow"><div><span>Cash in Hand</span><strong>' . h(money($summary['cash_in_hand'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('wallet', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="bank-accounts"><div><span>Cash in Bank</span><strong>' . h(money($summary['cash_in_bank'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('building2', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="reports?tab=cashflow"><div><span>Total Cash In</span><strong>' . h(money($summary['total_cash_in'])) . '</strong></div><div class="kpi-icon">' . Layout::icon('arrow-down-left', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="expenses"><div><span>Total Cash Out</span><strong>' . h(money($summary['total_cash_out'])) . '</strong></div><div class="kpi-icon red">' . Layout::icon('arrow-up-right', 20) . '</div></a>';
        echo '<a class="kpi-card clickable" href="reports?tab=cashflow"><div><span>Net Cash</span><strong>' . h(money($summary['net_cash'])) . '</strong></div><div class="kpi-icon gold">' . Layout::icon('trending-up', 20) . '</div></a>';
        echo '</div>';

        if (empty($summary['transactions'])) {
            echo '<div class="empty-state">No cash transactions found for this period.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Type</th><th>Account</th><th>Party</th><th>Source / Category</th><th>Amount</th><th>Notes</th><th>Action</th></tr></thead><tbody>';
            foreach ($summary['transactions'] as $tx) {
                $isIn = ($tx['type'] ?? '') === 'in';
                echo '<tr data-search-item><td>' . h($tx['date']) . '</td><td><span class="badge ' . ($isIn ? 'green' : 'red') . '">' . ($isIn ? 'Cash In' : 'Cash Out') . '</span></td><td>' . h(ucfirst($tx['account_type'] ?: 'cash')) . '</td><td>' . h($tx['party_name'] ?: '—') . '</td><td>' . h($tx['category']) . '</td><td><strong>' . h(money($tx['amount'])) . '</strong></td><td>' . h($tx['description']) . '</td>';
                $txJson = h(json_encode($tx, JSON_UNESCAPED_UNICODE));
                echo '<td style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit" onclick=\'openCashEdit(' . $txJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this cash transaction?"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($tx['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }

        echo '<dialog class="modal" id="cashModal"><div class="modal-head"><h2 id="cashModalTitle">Add Cash Transaction</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="cashForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="cashAction" value="create"><input type="hidden" name="id" id="cashId" value="">';
        echo '<div class="form-grid"><label>Type<select name="type" id="cf_type"><option value="in">Cash In</option><option value="out">Cash Out</option></select></label><label>Date<input type="date" name="date" id="cf_date" value="' . h(date('Y-m-d')) . '" required></label><label>Amount (Rs.)<input type="number" step="0.01" name="amount" id="cf_amount" required></label><label>Account<select name="account_type" id="cf_account_type"><option value="cash">Cash in Hand</option><option value="bank">Bank Account</option></select></label><label>Bank (if Bank)<select name="bank_account_id" id="cf_bank_account_id"><option value="">None</option>';
        foreach ($banks as $b) echo '<option value="' . h($b['id']) . '">' . h($b['name']) . '</option>';
        echo '</select></label><label>Party Name<input type="text" name="party_name" id="cf_party_name"></label><label>Source / Category<input type="text" name="source" id="cf_category" value="General"></label><label>Notes<input type="text" name="notes" id="cf_description"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Transaction</button></div></form></dialog>';
        echo '<script>
function openCashCreate(){document.getElementById("cashModalTitle").textContent="Add Cash Transaction";document.getElementById("cashAction").value="create";document.getElementById("cashId").value="";document.getElementById("cashForm").reset();openModal("cashModal");}
function openCashEdit(r){document.getElementById("cashModalTitle").textContent="Edit Cash Transaction";document.getElementById("cashAction").value="update";document.getElementById("cashId").value=r.id||"";["type","date","amount","account_type","bank_account_id","party_name","category","description"].forEach(function(k){var el=document.getElementById("cf_"+k);if(el)el.value=r[k]||"";});openModal("cashModal");}
</script>';
        Layout::end();
        return true;
    }

    if ($route === '/expenses') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'create';
            if ($action === 'delete') {
                CsvStore::softDelete('expenses', (string)($_POST['id'] ?? ''), '', currentUser()['name'] ?? 'Admin', 'Deleted expense');
                setFlash('Expense moved to Recycle Bin.');
            } elseif ($action === 'update') {
                CsvStore::update('expenses', (string)($_POST['id'] ?? ''), [
                    'date' => trim((string)($_POST['date'] ?? date('Y-m-d'))),
                    'category' => trim((string)($_POST['category'] ?? 'General')),
                    'amount' => (string)(float)($_POST['amount'] ?? 0),
                    'payment_method' => ($_POST['payment_method'] ?? 'cash') === 'bank' ? 'bank' : 'cash',
                    'bank_account_id' => trim((string)($_POST['bank_account_id'] ?? '')),
                    'description' => trim((string)($_POST['description'] ?? '')),
                ]);
                setFlash('Expense updated.');
            } else {
                CsvStore::insert('expenses', [
                    'date' => trim((string)($_POST['date'] ?? date('Y-m-d'))),
                    'category' => trim((string)($_POST['category'] ?? 'General')),
                    'amount' => (string)(float)($_POST['amount'] ?? 0),
                    'payment_method' => ($_POST['payment_method'] ?? 'cash') === 'bank' ? 'bank' : 'cash',
                    'bank_account_id' => trim((string)($_POST['bank_account_id'] ?? '')),
                    'description' => trim((string)($_POST['description'] ?? '')),
                    'created_by' => currentUser()['name'] ?? 'Admin',
                ]);
                setFlash('Expense recorded.');
            }
            redirect('expenses');
        }

        $range = periodRange();
        $all = CsvStore::read('expenses');
        $list = array_values(array_filter($all, fn($r) => inDateRange((string)($r['date'] ?? ''), $range)));
        $totExp = array_sum(array_map(fn($r) => (float)($r['amount'] ?? 0), $list));
        $banks = CsvStore::read('bank_accounts');

        Layout::start('Expenses', '/expenses');
        echo Layout::pageHeader(
            'Expenses',
            'Track all business expenses',
            '<button type="button" class="btn-primary" onclick="openExpCreate()">' . Layout::icon('plus', 16) . ' Add Expense</button>'
        );
        echo Layout::periodBar('/expenses', $range);

        echo '<div class="kpi-grid">';
        echo '<div class="kpi-card"><div><span>Total Expense</span><strong>' . h(money($totExp)) . '</strong></div><div class="kpi-icon red">' . Layout::icon('receipt', 20) . '</div></div>';
        echo '<div class="kpi-card"><div><span>Records</span><strong>' . count($list) . '</strong></div><div class="kpi-icon">' . Layout::icon('file-text', 20) . '</div></div>';
        echo '</div>';

        if (empty($list)) {
            echo '<div class="empty-state">No expenses recorded for this period.</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Date</th><th>Category</th><th>Payment Method</th><th>Description</th><th>Amount</th><th>Action</th></tr></thead><tbody>';
            foreach (array_reverse($list) as $r) {
                echo '<tr data-search-item><td>' . h($r['date']) . '</td><td><span class="badge amber">' . h($r['category']) . '</span></td><td>' . h(ucfirst($r['payment_method'] ?: 'cash')) . '</td><td>' . h($r['description']) . '</td><td><strong>' . h(money($r['amount'])) . '</strong></td>';
                $eJson = h(json_encode($r, JSON_UNESCAPED_UNICODE));
                echo '<td style="display:flex;gap:6px"><button type="button" class="btn-icon" title="Edit" onclick=\'openExpEdit(' . $eJson . ')\'>' . Layout::icon('edit', 14) . '</button><form method="post" data-confirm="Delete this expense record?"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="btn-icon danger">' . Layout::icon('trash2', 14) . '</button></form></td></tr>';
            }
            echo '</tbody></table></div>';
        }

        echo '<dialog class="modal" id="expModal"><div class="modal-head"><h2 id="expModalTitle">Add Expense</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
        echo '<form method="post" id="expForm"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" id="expAction" value="create"><input type="hidden" name="id" id="expId" value="">';
        echo '<div class="form-grid"><label>Date<input type="date" name="date" id="ex_date" value="' . h(date('Y-m-d')) . '" required></label><label>Category<input type="text" name="category" id="ex_category" placeholder="e.g. Electricity, Labor, Fuel" required></label><label>Amount (Rs.)<input type="number" step="0.01" name="amount" id="ex_amount" required></label><label>Payment Method<select name="payment_method" id="ex_payment_method"><option value="cash">Cash</option><option value="bank">Bank</option></select></label><label>Bank (if Bank)<select name="bank_account_id" id="ex_bank_account_id"><option value="">None</option>';
        foreach ($banks as $b) echo '<option value="' . h($b['id']) . '">' . h($b['name']) . '</option>';
        echo '</select></label><label>Description<input type="text" name="description" id="ex_description"></label></div>';
        echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save Expense</button></div></form></dialog>';
        echo '<script>
function openExpCreate(){document.getElementById("expModalTitle").textContent="Add Expense";document.getElementById("expAction").value="create";document.getElementById("expId").value="";document.getElementById("expForm").reset();openModal("expModal");}
function openExpEdit(r){document.getElementById("expModalTitle").textContent="Edit Expense";document.getElementById("expAction").value="update";document.getElementById("expId").value=r.id||"";["date","category","amount","payment_method","bank_account_id","description"].forEach(function(k){var el=document.getElementById("ex_"+k);if(el)el.value=r[k]||"";});openModal("expModal");}
</script>';
        Layout::end();
        return true;
    }

    return false;
}
