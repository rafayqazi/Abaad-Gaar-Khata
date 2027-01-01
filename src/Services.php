<?php
declare(strict_types=1);

final class Services
{
    public static function indexBy(array $rows, string $key = 'id'): array
    {
        $map = [];
        foreach ($rows as $row) {
            $map[(string)($row[$key] ?? '')] = $row;
        }
        return $map;
    }

    public static function adjustSourceFromLinkedCash(array $tx, float $newAmount, ?string $newDate = null): void
    {
        $referenceType = (string)($tx['reference_type'] ?? '');
        $referenceId = (string)($tx['reference_id'] ?? '');
        $oldAmount = (float)($tx['amount'] ?? 0);
        $date = $newDate ?: (string)($tx['date'] ?? date('Y-m-d'));

        if ($referenceType === 'purchase') {
            $purchase = CsvStore::find('purchase_invoices', $referenceId);
            if ($purchase) {
                $paid = max(0.0, (float)$purchase['paid_amount'] - $oldAmount + $newAmount);
                $net = (float)$purchase['net_payable'];
                $remaining = max(0.0, round($net - $paid, 2));
                CsvStore::update('purchase_invoices', $referenceId, [
                    'purchase_date' => $date,
                    'paid_amount' => (string)$paid,
                    'remaining_amount' => (string)$remaining,
                    'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                ]);
            }
        } elseif ($referenceType === 'sale') {
            $sale = CsvStore::find('sales_invoices', $referenceId);
            if ($sale) {
                $paid = max(0.0, (float)$sale['paid_amount'] - $oldAmount + $newAmount);
                $net = (float)$sale['net_amount'];
                $remaining = max(0.0, round($net - $paid, 2));
                CsvStore::update('sales_invoices', $referenceId, [
                    'sale_date' => $date,
                    'paid_amount' => (string)$paid,
                    'remaining_amount' => (string)$remaining,
                    'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                ]);
            }
        } elseif ($referenceType === 'gana_mill_entry') {
            $entry = CsvStore::find('gana_mill_entries', $referenceId);
            if ($entry) {
                $received = max(0.0, (float)$entry['received_amount'] - $oldAmount + $newAmount);
                CsvStore::update('gana_mill_entries', $referenceId, [
                    'sale_date' => $date,
                    'received_amount' => (string)$received,
                    'status' => self::getMillReceiptStatus($received, (float)($entry['mill_amount'] ?? 0)),
                ]);
            }
        } elseif ($referenceType === 'gana_sale') {
            $sale = CsvStore::find('gana_sales', $referenceId);
            if ($sale) {
                $paid = max(0.0, (float)$sale['paid_amount'] - $oldAmount + $newAmount);
                $net = (float)$sale['total_amount'];
                $remaining = max(0.0, round($net - $paid, 2));
                CsvStore::update('gana_sales', $referenceId, [
                    'sale_date' => $date,
                    'paid_amount' => (string)$paid,
                    'remaining_amount' => (string)$remaining,
                    'status' => $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                ]);
            }
        } elseif ($referenceType === 'settlement') {
            $payment = CsvStore::find('payments', $referenceId);
            if ($payment) {
                CsvStore::update('payments', $referenceId, [
                    'amount' => (string)$newAmount,
                    'payment_date' => $date,
                ]);
            }
        } elseif ($referenceType === 'gana_purchase') {
            $purchase = CsvStore::find('gana_purchases', $referenceId);
            if (!$purchase) {
                return;
            }
            if (($tx['category'] ?? '') === 'Vehicle / Transport Advance') {
                CsvStore::deleteWhere('payments', fn($p) =>
                    ($p['reference_type'] ?? '') === 'gana_purchase'
                    && (string)$p['reference_id'] === $referenceId
                );
                if ($newAmount > 0) {
                    CsvStore::insert('payments', [
                        'party_type' => (string)$purchase['transporter_id'] !== '' ? 'transporter' : 'vehicle',
                        'party_id' => (string)$purchase['transporter_id'] !== '' ? (string)$purchase['transporter_id'] : (string)$purchase['vehicle_id'],
                        'direction' => 'out',
                        'amount' => (string)$newAmount,
                        'payment_date' => $date,
                        'reference_type' => 'gana_purchase',
                        'reference_id' => $referenceId,
                        'account_type' => 'cash',
                        'bank_account_id' => '',
                        'note' => 'Advance transport rent for ' . ($purchase['invoice_number'] ?? ''),
                    ]);
                }
            } else {
                $paid = max(0.0, (float)$purchase['paid_amount'] - $oldAmount + $newAmount);
                $rows = array_values(array_filter(CsvStore::read('gana_purchase_suppliers'), fn($r) => (string)$r['gana_purchase_id'] === $referenceId));
                $delta = round($newAmount - $oldAmount, 2);
                if ($delta !== 0.0 && !empty($rows)) {
                    $row = $rows[0];
                    $rowPaid = (float)$row['paid_amount'];
                    $rowPaid = max(0.0, $rowPaid + $delta);
                    $rowAmount = (float)$row['amount'];
                    $rowPaid = min($rowPaid, $rowAmount);
                    CsvStore::update('gana_purchase_suppliers', (string)$row['id'], [
                        'paid_amount' => (string)$rowPaid,
                        'remaining_amount' => (string)max(0.0, round($rowAmount - $rowPaid, 2)),
                    ]);
                }
                CsvStore::update('gana_purchases', $referenceId, [
                    'purchase_date' => $date,
                    'paid_amount' => (string)$paid,
                ]);
            }
        }

        self::syncGanaTransportPaymentLinks();
    }

    public static function getProductStockKg(string|int $productId): float
    {
        $pid = (string)$productId;
        $product = CsvStore::find('products', $pid);
        $stock = $product ? (float)($product['opening_stock_kg'] ?? 0) : 0.0;
        foreach (CsvStore::read('inventory_movements') as $m) {
            if ((string)($m['product_id'] ?? '') !== $pid) {
                continue;
            }
            $kg = (float)($m['kg'] ?? 0);
            if (($m['movement_type'] ?? '') === 'in') {
                $stock += $kg;
            } elseif (($m['movement_type'] ?? '') === 'out') {
                $stock -= $kg;
            }
        }
        return round($stock, 2);
    }

    public static function getInventorySummary(string $category = 'flour', ?array $range = null): array
    {
        $products = array_values(array_filter(
            CsvStore::read('products'),
            fn($p) => ($p['category'] ?? 'flour') === $category
        ));
        $movements = array_values(array_filter(
            CsvStore::read('inventory_movements'),
            fn($m) => ($m['inventory_type'] ?? 'flour') === $category
        ));

        $totalIn = 0.0;
        $totalOut = 0.0;
        $filteredMovements = [];
        foreach ($movements as $m) {
            $inRange = $range === null || inDateRange((string)($m['movement_at'] ?? ''), $range);
            if ($inRange) {
                $filteredMovements[] = $m;
                $kg = (float)($m['kg'] ?? 0);
                if (($m['movement_type'] ?? '') === 'in') {
                    $totalIn += $kg;
                } elseif (($m['movement_type'] ?? '') === 'out') {
                    $totalOut += $kg;
                }
            }
        }

        $totalStock = 0.0;
        $stockValue = 0.0;
        foreach ($products as &$p) {
            $stock = self::getProductStockKg($p['id']);
            $p['current_stock_kg'] = $stock;
            $totalStock += $stock;
            $rate = (float)($p['purchase_rate'] ?? 0);
            $stockValue += ($stock / KG_PER_MANN) * $rate;
        }
        unset($p);

        return [
            'products' => $products,
            'movements' => array_reverse($filteredMovements),
            'total_stock_kg' => round($totalStock, 2),
            'total_in_kg' => round($totalIn, 2),
            'total_out_kg' => round($totalOut, 2),
            'stock_value' => round($stockValue, 2),
        ];
    }

    public static function getAllSupplierStats(): array
    {
        $suppliers = CsvStore::read('suppliers');
        $purchases = CsvStore::read('purchase_invoices');
        $ganaSuppliers = CsvStore::read('gana_purchase_suppliers');
        $payments = CsvStore::read('payments');

        $stats = [];
        foreach ($suppliers as $s) {
            $id = (string)$s['id'];
            $opening = (float)($s['opening_balance'] ?? 0);
            $purchaseTotal = 0.0;
            $paidTotal = 0.0;

            foreach ($purchases as $p) {
                if ((string)($p['supplier_id'] ?? '') === $id) {
                    $purchaseTotal += (float)($p['net_payable'] ?? 0);
                    $paidTotal += (float)($p['paid_amount'] ?? 0);
                }
            }
            foreach ($ganaSuppliers as $gs) {
                if ((string)($gs['supplier_id'] ?? '') === $id) {
                    $purchaseTotal += (float)($gs['amount'] ?? 0);
                    $paidTotal += (float)($gs['paid_amount'] ?? 0);
                }
            }
            foreach ($payments as $pay) {
                if (($pay['party_type'] ?? '') === 'supplier' && (string)($pay['party_id'] ?? '') === $id && ($pay['reference_type'] ?? '') === 'settlement') {
                    $paidTotal += (float)($pay['amount'] ?? 0);
                }
            }

            $balance = $opening + $purchaseTotal - $paidTotal;
            $stats[$id] = [
                'supplier' => $s,
                'opening' => $opening,
                'purchase_total' => round($purchaseTotal, 2),
                'paid_total' => round($paidTotal, 2),
                'balance' => round($balance, 2),
            ];
        }
        return $stats;
    }

    public static function migrateLegacyVehicles(): void
    {
        $vehicles = CsvStore::read('vehicles');
        if (empty($vehicles)) {
            return;
        }
        $needsMigration = false;
        foreach ($vehicles as $v) {
            if (trim((string)($v['transporter_id'] ?? '')) === '') {
                $needsMigration = true;
                break;
            }
        }
        if (!$needsMigration) {
            return;
        }
        $transporters = CsvStore::read('transporters');
        if (empty($transporters)) {
            $default = CsvStore::insert('transporters', [
                'name' => 'General Transporter',
                'phone' => '',
                'address' => '',
                'notes' => 'Auto-created for existing vehicles',
                'color' => '#059669',
            ]);
            $tid = (string)$default['id'];
        } else {
            $tid = (string)$transporters[0]['id'];
        }
        foreach ($vehicles as &$v) {
            if (trim((string)($v['transporter_id'] ?? '')) === '') {
                $v['transporter_id'] = $tid;
            }
        }
        unset($v);
        CsvStore::write('vehicles', $vehicles);
    }

    public static function reconcileLinkedFinancialRecords(): void
    {
        self::syncGanaTransportPaymentLinks();

        CsvStore::deleteWhere('cash_transactions', function (array $tx): bool {
            $referenceType = (string)($tx['reference_type'] ?? '');
            return in_array($referenceType, [
                'purchase',
                'sale',
                'gana_purchase',
                'gana_mill_entry',
                'gana_sale',
                'settlement',
                'transporter_payment',
            ], true);
        });

        $suppliers = self::indexBy(CsvStore::read('suppliers'));
        $customers = self::indexBy(CsvStore::read('customers'));
        $mills = self::indexBy(CsvStore::read('mills'));
        $transporters = self::indexBy(CsvStore::read('transporters'));
        $vehicles = self::indexBy(CsvStore::read('vehicles'));

        foreach (CsvStore::read('purchase_invoices') as $purchase) {
            $paid = (float)($purchase['paid_amount'] ?? 0);
            if ($paid <= 0) {
                continue;
            }
            $supplierId = (string)($purchase['supplier_id'] ?? '');
            CsvStore::insert('cash_transactions', [
                'date' => (string)($purchase['purchase_date'] ?? date('Y-m-d')),
                'type' => 'out',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Purchase Payment',
                'party_name' => $suppliers[$supplierId]['name'] ?? '',
                'reference_type' => 'purchase',
                'reference_id' => (string)$purchase['id'],
                'description' => 'Payment for ' . ($purchase['invoice_number'] ?? ''),
                'created_by' => 'System',
            ]);
        }

        foreach (CsvStore::read('sales_invoices') as $sale) {
            $paid = (float)($sale['paid_amount'] ?? 0);
            if ($paid <= 0) {
                continue;
            }
            $customerId = (string)($sale['customer_id'] ?? '');
            CsvStore::insert('cash_transactions', [
                'date' => (string)($sale['sale_date'] ?? date('Y-m-d')),
                'type' => 'in',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'POS Sale',
                'party_name' => $customers[$customerId]['name'] ?? '',
                'reference_type' => 'sale',
                'reference_id' => (string)$sale['id'],
                'description' => 'Payment for ' . ($sale['invoice_number'] ?? ''),
                'created_by' => 'System',
            ]);
        }

        foreach (CsvStore::read('gana_purchase_suppliers') as $row) {
            $paid = (float)($row['paid_amount'] ?? 0);
            if ($paid <= 0) {
                continue;
            }
            $purchase = CsvStore::find('gana_purchases', (string)$row['gana_purchase_id']);
            if (!$purchase) {
                continue;
            }
            $supplierId = (string)($row['supplier_id'] ?? '');
            CsvStore::insert('cash_transactions', [
                'date' => (string)($purchase['purchase_date'] ?? date('Y-m-d')),
                'type' => 'out',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Gana Purchase Payment',
                'party_name' => $suppliers[$supplierId]['name'] ?? 'Supplier',
                'reference_type' => 'gana_purchase',
                'reference_id' => (string)$purchase['id'],
                'description' => 'Payment for ' . ($purchase['invoice_number'] ?? ''),
                'created_by' => 'System',
            ]);
        }

        $millEntries = CsvStore::read('gana_mill_entries');
        foreach ($millEntries as $entry) {
            $received = (float)($entry['received_amount'] ?? 0);
            if ($received <= 0) {
                continue;
            }
            CsvStore::insert('cash_transactions', [
                'date' => (string)($entry['sale_date'] ?? date('Y-m-d')),
                'type' => 'in',
                'amount' => (string)$received,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Gana Mill Receipt',
                'party_name' => 'Mill',
                'reference_type' => 'gana_mill_entry',
                'reference_id' => (string)$entry['id'],
                'description' => 'Mill receipt for Gana purchase',
                'created_by' => 'System',
            ]);
        }

        foreach (CsvStore::read('gana_sales') as $sale) {
            $paid = (float)($sale['paid_amount'] ?? 0);
            if ($paid <= 0) {
                continue;
            }
            CsvStore::insert('cash_transactions', [
                'date' => (string)($sale['sale_date'] ?? date('Y-m-d')),
                'type' => 'in',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Gana Sale',
                'party_name' => 'Customer',
                'reference_type' => 'gana_sale',
                'reference_id' => (string)$sale['id'],
                'description' => 'Payment for ' . ($sale['invoice_number'] ?? ''),
                'created_by' => 'System',
            ]);
        }

        foreach (CsvStore::read('payments') as $payment) {
            $amount = (float)($payment['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }
            $partyType = (string)($payment['party_type'] ?? '');
            $partyId = (string)($payment['party_id'] ?? '');
            $partyName = '';
            if ($partyType === 'customer') {
                $partyName = $customers[$partyId]['name'] ?? '';
            } elseif ($partyType === 'supplier') {
                $partyName = $suppliers[$partyId]['name'] ?? '';
            } elseif ($partyType === 'mill') {
                $partyName = $mills[$partyId]['name'] ?? 'Mill';
            } elseif ($partyType === 'transporter') {
                $partyName = $transporters[$partyId]['name'] ?? '';
            } elseif ($partyType === 'vehicle') {
                $vehicle = $vehicles[$partyId] ?? null;
                $transporterId = (string)($vehicle['transporter_id'] ?? '');
                $partyName = ($transporters[$transporterId]['name'] ?? 'Transporter') . ' - ' . (($vehicle['registration_number'] ?? '') ?: 'Vehicle');
            }

            $referenceType = (string)($payment['reference_type'] ?? '');
            if ($referenceType === 'gana_purchase') {
                $purchase = CsvStore::find('gana_purchases', (string)$payment['reference_id']);
                CsvStore::insert('cash_transactions', [
                    'date' => (string)($payment['payment_date'] ?? date('Y-m-d')),
                    'type' => 'out',
                    'amount' => (string)$amount,
                    'account_type' => (string)($payment['account_type'] ?? 'cash'),
                    'bank_account_id' => (string)($payment['bank_account_id'] ?? ''),
                    'category' => 'Vehicle / Transport Advance',
                    'party_name' => $partyName,
                    'reference_type' => 'gana_purchase',
                    'reference_id' => (string)$payment['reference_id'],
                    'description' => 'Advance transport rent for ' . ($purchase['invoice_number'] ?? ''),
                    'created_by' => 'System',
                ]);
            } else {
                $direction = (string)($payment['direction'] ?? 'out');
                CsvStore::insert('cash_transactions', [
                    'date' => (string)($payment['payment_date'] ?? date('Y-m-d')),
                    'type' => $direction === 'in' ? 'in' : 'out',
                    'amount' => (string)$amount,
                    'account_type' => (string)($payment['account_type'] ?? 'cash'),
                    'bank_account_id' => (string)($payment['bank_account_id'] ?? ''),
                    'category' => $partyType === 'customer'
                        ? 'Customer Receipt'
                        : ($partyType === 'mill'
                            ? 'Gana Mill Receipt'
                            : ($partyType === 'supplier' ? 'Supplier Payment' : 'Ledger Payment')),
                    'party_name' => $partyName,
                    'reference_type' => 'settlement',
                    'reference_id' => (string)$payment['id'],
                    'description' => (string)($payment['note'] ?? ''),
                    'created_by' => 'System',
                ]);
            }
        }
    }

    public static function syncGanaTransportPaymentLinks(): void
    {
        $purchases = CsvStore::read('gana_purchases');
        $payments = CsvStore::read('payments');
        $vehicles = self::indexBy(CsvStore::read('vehicles'));

        $purchaseById = self::indexBy($purchases);
        $deduplicatedPayments = [];
        $advanceKeptByPurchase = [];
        foreach ($payments as $pay) {
            $referenceType = (string)($pay['reference_type'] ?? '');
            $purchaseId = (string)($pay['reference_id'] ?? '');
            if ($referenceType === 'gana_purchase') {
                $purchase = $purchaseById[$purchaseId] ?? null;
                $paidOnPurchase = $purchase ? (float)($purchase['transport_rent_paid'] ?? 0) : 0.0;
                if (!$purchase || $paidOnPurchase <= 0.009) {
                    continue;
                }
                if (isset($advanceKeptByPurchase[$purchaseId])) {
                    continue;
                }
                $advanceKeptByPurchase[$purchaseId] = true;
            }
            $deduplicatedPayments[] = $pay;
        }
        if (count($deduplicatedPayments) !== count($payments)) {
            CsvStore::write('payments', $deduplicatedPayments);
            $payments = $deduplicatedPayments;
        }

        $validTransportPayments = [];
        $validGanaAdvancePayments = [];
        foreach ($payments as $pay) {
            $amount = (float)($pay['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }
            $referenceType = (string)($pay['reference_type'] ?? '');
            $date = (string)($pay['payment_date'] ?? '');
            if ($referenceType === 'settlement') {
                $validTransportPayments[] = [
                    'date' => $date,
                    'amount' => $amount,
                ];
            } elseif ($referenceType === 'gana_purchase') {
                $validGanaAdvancePayments[] = [
                    'purchase_id' => (string)($pay['reference_id'] ?? ''),
                    'amount' => $amount,
                ];
            }
        }

        CsvStore::deleteWhere('cash_transactions', function (array $tx) use ($validTransportPayments, $validGanaAdvancePayments): bool {
            $category = (string)($tx['category'] ?? '');
            $type = (string)($tx['type'] ?? '');
            if ($type !== 'out') {
                return false;
            }
            $amount = (float)($tx['amount'] ?? 0);
            $date = (string)($tx['date'] ?? '');
            if ($category === 'Transporter Payment') {
                foreach ($validTransportPayments as $pay) {
                    if ($pay['date'] === $date && abs($pay['amount'] - $amount) < 0.009) {
                        return false;
                    }
                }
                return true;
            }
            if ($category === 'Vehicle / Transport Advance') {
                $purchaseId = (string)($tx['reference_id'] ?? '');
                foreach ($validGanaAdvancePayments as $pay) {
                    if ($pay['purchase_id'] === $purchaseId && abs($pay['amount'] - $amount) < 0.009) {
                        return false;
                    }
                }
                return true;
            }
            return false;
        });

        $advanceByPurchase = [];
        $settlementByTransporter = [];
        $settlementByVehicle = [];
        $supplierRowsByPurchase = [];
        foreach (CsvStore::read('gana_purchase_suppliers') as $row) {
            $supplierRowsByPurchase[(string)($row['gana_purchase_id'] ?? '')][] = $row;
        }
        foreach ($payments as $pay) {
            $amount = (float)($pay['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }
            $partyType = (string)($pay['party_type'] ?? '');
            $partyId = (string)($pay['party_id'] ?? '');
            $referenceType = (string)($pay['reference_type'] ?? '');
            if ($referenceType === 'gana_purchase') {
                $purchaseId = (string)($pay['reference_id'] ?? '');
                $advanceByPurchase[$purchaseId] = ($advanceByPurchase[$purchaseId] ?? 0.0) + $amount;
            } elseif ($referenceType === 'settlement') {
                if ($partyType === 'transporter') {
                    $settlementByTransporter[$partyId] = ($settlementByTransporter[$partyId] ?? 0.0) + $amount;
                } elseif ($partyType === 'vehicle') {
                    $settlementByVehicle[$partyId] = ($settlementByVehicle[$partyId] ?? 0.0) + $amount;
                }
            }
        }

        foreach ($purchases as $purchase) {
            $purchaseId = (string)($purchase['id'] ?? '');
            $vehicleId = (string)($purchase['vehicle_id'] ?? '');
            $transporterId = (string)($purchase['transporter_id'] ?? '');
            $vehicle = $vehicles[$vehicleId] ?? null;
            if ($transporterId === '' && $vehicle) {
                $transporterId = (string)($vehicle['transporter_id'] ?? '');
            }

            $supplierRows = $supplierRowsByPurchase[$purchaseId] ?? [];
            $transportableNetKg = 0.0;
            foreach ($supplierRows as $row) {
                $rowByMill = array_key_exists('transport_paid_by_mill', $row)
                    ? (string)$row['transport_paid_by_mill'] === '1'
                    : (string)($purchase['transport_paid_by_mill'] ?? '0') === '1';
                if (!$rowByMill) {
                    $transportableNetKg += (float)($row['net_kg'] ?? $row['gross_kg'] ?? 0);
                }
            }
            $rentRows = [];
            foreach ($supplierRows as $row) {
                $rowVehicleId = trim((string)($row['vehicle_id'] ?? ''));
                if ($rowVehicleId === '') {
                    $rowVehicleId = $vehicleId;
                }
                $rowByMill = array_key_exists('transport_paid_by_mill', $row)
                    ? (string)$row['transport_paid_by_mill'] === '1'
                    : (string)($purchase['transport_paid_by_mill'] ?? '0') === '1';
                $netKg = (float)($row['net_kg'] ?? $row['gross_kg'] ?? 0);
                $weightShare = $transportableNetKg > 0 ? $netKg / $transportableNetKg : 0.0;
                $rent = $rowByMill
                    ? 0.0
                    : (isset($row['transport_rent']) && $row['transport_rent'] !== ''
                        ? (float)$row['transport_rent']
                        : (float)($purchase['transport_rent'] ?? 0) * $weightShare);
                $paid = $rowByMill ? 0.0 : max(0.0, (float)($row['transport_rent_paid'] ?? 0));
                $rentRows[] = [
                    'id' => (string)($row['id'] ?? ''),
                    'vehicle_id' => $rowVehicleId,
                    'rent' => $rent,
                    'paid' => min($rent, $paid),
                ];
            }
            if (empty($rentRows) && (string)($purchase['transport_paid_by_mill'] ?? '0') !== '1') {
                $rentRows[] = [
                    'id' => '',
                    'vehicle_id' => $vehicleId,
                    'rent' => max(0.0, (float)($purchase['transport_rent'] ?? 0)),
                    'paid' => 0.0,
                ];
            }

            $addPaymentToRows = static function (array &$rows, float $amount, ?string $targetVehicleId = null): float {
                $eligibleOutstanding = 0.0;
                foreach ($rows as $row) {
                    if ($targetVehicleId !== null && $row['vehicle_id'] !== $targetVehicleId) {
                        continue;
                    }
                    $eligibleOutstanding += max(0.0, $row['rent'] - $row['paid']);
                }
                $remainingToAllocate = min(max(0.0, $amount), $eligibleOutstanding);
                $allocated = $remainingToAllocate;
                foreach ($rows as &$row) {
                    if ($targetVehicleId !== null && $row['vehicle_id'] !== $targetVehicleId) {
                        continue;
                    }
                    $outstanding = max(0.0, $row['rent'] - $row['paid']);
                    if ($outstanding <= 0 || $eligibleOutstanding <= 0 || $remainingToAllocate <= 0) {
                        continue;
                    }
                    $addition = min($outstanding, round($remainingToAllocate * ($outstanding / $eligibleOutstanding), 2));
                    $row['paid'] = round($row['paid'] + $addition, 2);
                    $remainingToAllocate = round($remainingToAllocate - $addition, 2);
                    $eligibleOutstanding = round($eligibleOutstanding - $outstanding, 2);
                }
                unset($row);
                return round($allocated - $remainingToAllocate, 2);
            };

            $advanceTarget = min(
                max(0.0, (float)($advanceByPurchase[$purchaseId] ?? 0)),
                array_sum(array_map(fn($row) => (float)$row['rent'], $rentRows))
            );
            $rowPaidTotal = array_sum(array_map(fn($row) => (float)$row['paid'], $rentRows));
            if ($advanceTarget > $rowPaidTotal + 0.009) {
                $addPaymentToRows($rentRows, $advanceTarget - $rowPaidTotal);
            } elseif ($rowPaidTotal > $advanceTarget + 0.009) {
                $removeAmount = $rowPaidTotal - $advanceTarget;
                $remainingPaid = $rowPaidTotal;
                foreach ($rentRows as &$row) {
                    if ($row['paid'] <= 0 || $remainingPaid <= 0) {
                        continue;
                    }
                    $removal = min($row['paid'], round($removeAmount * ($row['paid'] / $remainingPaid), 2));
                    $row['paid'] = round($row['paid'] - $removal, 2);
                    $removeAmount = round($removeAmount - $removal, 2);
                    $remainingPaid = round($remainingPaid - $row['paid'] - $removal, 2);
                }
                unset($row);
            }

            $rowVehicleIds = array_unique(array_column($rentRows, 'vehicle_id'));
            foreach ($rowVehicleIds as $rowVehicleId) {
                $vehicleSettlement = (float)($settlementByVehicle[$rowVehicleId] ?? 0.0);
                if ($vehicleSettlement <= 0.009) {
                    continue;
                }
                $applied = $addPaymentToRows($rentRows, $vehicleSettlement, (string)$rowVehicleId);
                $settlementByVehicle[$rowVehicleId] = round(max(0.0, $vehicleSettlement - $applied), 2);
            }

            $paidBeforeTransporterSettlement = array_sum(array_map(fn($row) => (float)$row['paid'], $rentRows));
            $transportSettlement = $transporterId !== '' ? (float)($settlementByTransporter[$transporterId] ?? 0.0) : 0.0;
            $appliedTransportSettlement = $addPaymentToRows($rentRows, $transportSettlement);
            $paid = min(
                array_sum(array_map(fn($row) => (float)$row['rent'], $rentRows)),
                round($paidBeforeTransporterSettlement + $appliedTransportSettlement, 2)
            );
            if ($transporterId !== '' && isset($settlementByTransporter[$transporterId])) {
                $settlementByTransporter[$transporterId] = round(max(0.0, $transportSettlement - $appliedTransportSettlement), 2);
            }
            CsvStore::update('gana_purchases', $purchaseId, ['transport_rent_paid' => (string)$paid]);

            $entries = array_values(array_filter(
                CsvStore::read('gana_mill_entries'),
                fn($entry) => (string)($entry['gana_purchase_id'] ?? '') === $purchaseId
            ));
            $entriesBySupplierRow = [];
            foreach ($entries as $entry) {
                $entriesBySupplierRow[(string)($entry['gana_purchase_supplier_id'] ?? '')] = $entry;
            }
            $updatedEntryIds = [];
            $matchedRent = 0.0;
            $matchedPaid = 0.0;
            foreach ($rentRows as $row) {
                if ($row['id'] === '' || !isset($entriesBySupplierRow[$row['id']])) {
                    continue;
                }
                $entry = $entriesBySupplierRow[$row['id']];
                $remainingShare = max(0.0, round($row['rent'] - $row['paid'], 2));
                $matchedRent += $row['rent'];
                $matchedPaid += $row['paid'];
                CsvStore::update('gana_mill_entries', (string)$entry['id'], [
                    'transport_rent_share' => (string)$row['rent'],
                    'transport_rent_paid_share' => (string)$row['paid'],
                    'transport_rent_remaining_share' => (string)$remainingShare,
                ]);
                $updatedEntryIds[(string)$entry['id']] = true;
            }
            $unmatchedEntries = array_values(array_filter($entries, fn($entry) => !isset($updatedEntryIds[(string)($entry['id'] ?? '')])));
            if (empty($rentRows) || !empty($unmatchedEntries)) {
                $netTotal = array_sum(array_map(fn($entry) => (float)($entry['net_kg'] ?? 0), $unmatchedEntries));
                $unmatchedRent = max(0.0, array_sum(array_map(fn($row) => (float)$row['rent'], $rentRows)) - $matchedRent);
                $unmatchedPaid = max(0.0, array_sum(array_map(fn($row) => (float)$row['paid'], $rentRows)) - $matchedPaid);
                $rentAllocated = 0.0;
                $paidAllocated = 0.0;
                foreach ($unmatchedEntries as $index => $entry) {
                    $isLast = $index === array_key_last($unmatchedEntries);
                    $share = $isLast
                        ? round($unmatchedRent - $rentAllocated, 2)
                        : round($unmatchedRent * ((float)($entry['net_kg'] ?? 0) / ($netTotal > 0 ? $netTotal : 1)), 2);
                    $paidShare = $isLast
                        ? round($unmatchedPaid - $paidAllocated, 2)
                        : round($unmatchedPaid * ((float)($entry['net_kg'] ?? 0) / ($netTotal > 0 ? $netTotal : 1)), 2);
                    $rentAllocated = round($rentAllocated + $share, 2);
                    $paidAllocated = round($paidAllocated + $paidShare, 2);
                    CsvStore::update('gana_mill_entries', (string)$entry['id'], [
                        'transport_rent_share' => (string)$share,
                        'transport_rent_paid_share' => (string)$paidShare,
                        'transport_rent_remaining_share' => (string)max(0.0, round($share - $paidShare, 2)),
                    ]);
                }
            }
        }
    }

    public static function getAllMillStats(): array
    {
        $mills = CsvStore::read('mills');
        $entries = CsvStore::read('gana_mill_entries');
        $payments = CsvStore::read('payments');

        $stats = [];
        foreach ($mills as $m) {
            $mid = (string)$m['id'];
            $count = 0;
            $netKg = 0.0;
            $millTotal = 0.0;
            $receivedTotal = 0.0;

            foreach ($entries as $e) {
                if ((string)($e['mill_id'] ?? '') === $mid) {
                    $count++;
                    $netKg += (float)($e['net_kg'] ?? 0);
                    $millTotal += (float)($e['mill_amount'] ?? 0);
                    $receivedTotal += (float)($e['received_amount'] ?? 0);
                }
            }
            foreach ($payments as $pay) {
                if (($pay['party_type'] ?? '') === 'mill' && (string)($pay['party_id'] ?? '') === $mid) {
                    $receivedTotal += (float)($pay['amount'] ?? 0);
                }
            }

            $stats[$mid] = [
                'mill' => $m,
                'entries_count' => $count,
                'net_kg' => round($netKg, 2),
                'mill_total' => round($millTotal, 2),
                'received_total' => round($receivedTotal, 2),
                'balance' => round($millTotal - $receivedTotal, 2),
            ];
        }
        return $stats;
    }

    public static function recordMillReceipt(string $millId, float $amount, string $date, string $note, string $createdBy = 'Admin'): array
    {
        $mill = CsvStore::find('mills', $millId);
        if ($mill === null) {
            throw new InvalidArgumentException('Mill not found.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Receipt amount must be greater than zero.');
        }
        if (trim($date) === '') {
            throw new InvalidArgumentException('Receipt date is required.');
        }

        $balance = max(0.0, (float)(self::getAllMillStats()[$millId]['balance'] ?? 0));
        if ($amount > $balance + 0.009) {
            throw new InvalidArgumentException('Receipt cannot exceed the outstanding mill balance of ' . number_format($balance, 2) . '.');
        }

        $payment = CsvStore::insert('payments', [
            'party_type' => 'mill',
            'party_id' => $millId,
            'direction' => 'in',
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
            'type' => 'in',
            'amount' => (string)$amount,
            'account_type' => 'cash',
            'bank_account_id' => '',
            'category' => 'Gana Mill Receipt',
            'party_name' => $mill['name'] ?? 'Mill',
            'reference_type' => 'settlement',
            'reference_id' => (string)$payment['id'],
            'description' => $note,
            'created_by' => $createdBy,
        ]);

        return $payment;
    }

    public static function getMillReceiptStatus(float $received, float $bill): string
    {
        if ($received <= 0.009) {
            return 'Pending';
        }
        return $received + 0.009 >= $bill ? 'Received' : 'Partial';
    }

    public static function calculateGanaTransportAmounts(
        float $netKg,
        float $ratePerMann,
        float $minimumWeightMann,
        bool $paidByMill
    ): array {
        $actualMann = max(0.0, $netKg) / KG_PER_MANN;
        $minimumWeightMann = max(0.0, $minimumWeightMann);
        $ratePerMann = max(0.0, $ratePerMann);
        $shortfallMann = max(0.0, $minimumWeightMann - $actualMann);
        $shortfallPenalty = round($shortfallMann * $ratePerMann, 2);

        return [
            'rent' => round(max($actualMann, $minimumWeightMann) * $ratePerMann, 2),
            'actual_mann' => $actualMann,
            'shortfall_mann' => $shortfallMann,
            'mill_rent' => $paidByMill ? round($actualMann * $ratePerMann, 2) : 0.0,
            'shortfall_penalty' => $shortfallPenalty,
            'supplier_penalty' => $shortfallPenalty,
        ];
    }

    public static function getGanaPurchaseVehicleBreakdowns(): array
    {
        $purchases = self::indexBy(CsvStore::read('gana_purchases'));
        $supplierRowsByPurchase = [];
        $millPaidBySupplierRow = [];
        foreach (CsvStore::read('gana_purchase_suppliers') as $row) {
            $purchaseId = (string)($row['gana_purchase_id'] ?? '');
            if ($purchaseId !== '') {
                $supplierRowsByPurchase[$purchaseId][] = $row;
            }
        }
        foreach (CsvStore::read('gana_mill_entries') as $entry) {
            $purchaseId = (string)($entry['gana_purchase_id'] ?? '');
            $supplierRowId = (string)($entry['gana_purchase_supplier_id'] ?? '');
            $paidShare = (string)($entry['transport_rent_paid_share'] ?? '');
            if ($purchaseId !== '' && $supplierRowId !== '' && $paidShare !== '') {
                $millPaidBySupplierRow[$purchaseId][$supplierRowId] = (float)$paidShare;
            }
        }

        $breakdowns = [];
        foreach ($purchases as $purchaseId => $purchase) {
            $supplierRows = $supplierRowsByPurchase[(string)$purchaseId] ?? [];
            if (empty($supplierRows)) {
                $vehicleId = (string)($purchase['vehicle_id'] ?? '');
                $paidByMill = (string)($purchase['transport_paid_by_mill'] ?? '0') === '1';
                $breakdowns[(string)$purchaseId][$vehicleId] = [
                    'vehicle_id' => $vehicleId,
                    'gross_kg' => (float)($purchase['total_gross_kg'] ?? 0),
                    'net_kg' => (float)($purchase['total_net_kg'] ?? 0),
                    'transport_rent' => $paidByMill ? 0.0 : (float)($purchase['transport_rent'] ?? 0),
                    'transport_rent_paid' => $paidByMill ? 0.0 : (float)($purchase['transport_rent_paid'] ?? 0),
                    'transport_paid_by_mill' => $paidByMill,
                    'supplier_rows' => [],
                ];
                continue;
            }

            $transportableNetKg = 0.0;
            foreach ($supplierRows as $row) {
                $rowByMill = array_key_exists('transport_paid_by_mill', $row)
                    ? (string)$row['transport_paid_by_mill'] === '1'
                    : (string)($purchase['transport_paid_by_mill'] ?? '0') === '1';
                if (!$rowByMill) {
                    $transportableNetKg += (float)($row['net_kg'] ?? $row['gross_kg'] ?? 0);
                }
            }

            foreach ($supplierRows as $index => $row) {
                $vehicleId = trim((string)($row['vehicle_id'] ?? ''));
                if ($vehicleId === '') {
                    $vehicleId = (string)($purchase['vehicle_id'] ?? '');
                }
                $rowByMill = array_key_exists('transport_paid_by_mill', $row)
                    ? (string)$row['transport_paid_by_mill'] === '1'
                    : (string)($purchase['transport_paid_by_mill'] ?? '0') === '1';
                $netKg = (float)($row['net_kg'] ?? $row['gross_kg'] ?? 0);
                $supplierRowId = trim((string)($row['id'] ?? ''));
                $rent = 0.0;
                $paid = 0.0;
                if (!$rowByMill) {
                    $weightShare = $transportableNetKg > 0 ? $netKg / $transportableNetKg : 0.0;
                    $rent = isset($row['transport_rent']) && $row['transport_rent'] !== ''
                        ? (float)$row['transport_rent']
                        : (float)($purchase['transport_rent'] ?? 0) * $weightShare;
                    $paid = array_key_exists($supplierRowId, $millPaidBySupplierRow[$purchaseId] ?? [])
                        ? (float)$millPaidBySupplierRow[$purchaseId][$supplierRowId]
                        : (isset($row['transport_rent_paid']) && $row['transport_rent_paid'] !== ''
                            ? (float)$row['transport_rent_paid']
                            : (float)($purchase['transport_rent_paid'] ?? 0) * $weightShare);
                }

                $breakdownKey = $supplierRowId !== '' ? $supplierRowId : 'row-' . $index;
                $breakdowns[(string)$purchaseId][$breakdownKey] = [
                    'supplier_row_id' => $supplierRowId,
                    'vehicle_id' => $vehicleId,
                    'gross_kg' => (float)($row['gross_kg'] ?? $row['net_kg'] ?? 0),
                    'net_kg' => $netKg,
                    'transport_rent' => $rent,
                    'transport_rent_paid' => $paid,
                    'transport_paid_by_mill' => $rowByMill,
                    'supplier_rows' => [$row],
                ];
            }

            $purchaseBreakdowns = &$breakdowns[(string)$purchaseId];
            $breakdownPaid = array_sum(array_map(fn($row) => (float)$row['transport_rent_paid'], $purchaseBreakdowns));
            $targetPaid = max(0.0, min(
                (float)($purchase['transport_rent_paid'] ?? 0),
                array_sum(array_map(fn($row) => (float)$row['transport_rent'], $purchaseBreakdowns))
            ));
            $hasCompleteMillPaidShares = !empty($purchaseBreakdowns);
            foreach ($purchaseBreakdowns as $row) {
                $supplierRowId = (string)($row['supplier_row_id'] ?? '');
                if ($supplierRowId === '' || !array_key_exists($supplierRowId, $millPaidBySupplierRow[(string)$purchaseId] ?? [])) {
                    $hasCompleteMillPaidShares = false;
                    break;
                }
            }
            if (!$hasCompleteMillPaidShares && abs($targetPaid - $breakdownPaid) > 0.009) {
                if ($targetPaid > $breakdownPaid) {
                    $remainingToAllocate = $targetPaid - $breakdownPaid;
                    $remainingOutstanding = array_sum(array_map(
                        fn($row) => max(0.0, (float)$row['transport_rent'] - (float)$row['transport_rent_paid']),
                        $purchaseBreakdowns
                    ));
                    foreach ($purchaseBreakdowns as &$row) {
                        $outstanding = max(0.0, (float)$row['transport_rent'] - (float)$row['transport_rent_paid']);
                        if ($outstanding <= 0 || $remainingOutstanding <= 0) {
                            continue;
                        }
                        $addition = min($outstanding, round($remainingToAllocate * ($outstanding / $remainingOutstanding), 2));
                        $row['transport_rent_paid'] += $addition;
                        $remainingToAllocate -= $addition;
                        $remainingOutstanding -= $outstanding;
                    }
                    unset($row);
                } else {
                    $remainingToRemove = $breakdownPaid - $targetPaid;
                    $remainingPaid = $breakdownPaid;
                    foreach ($purchaseBreakdowns as &$row) {
                        $rowPaid = (float)$row['transport_rent_paid'];
                        if ($rowPaid <= 0 || $remainingPaid <= 0) {
                            continue;
                        }
                        $removal = min($rowPaid, round($remainingToRemove * ($rowPaid / $remainingPaid), 2));
                        $row['transport_rent_paid'] -= $removal;
                        $remainingToRemove -= $removal;
                        $remainingPaid -= $rowPaid;
                    }
                    unset($row);
                }
            }
            unset($purchaseBreakdowns);
        }

        foreach ($breakdowns as &$purchaseRows) {
            foreach ($purchaseRows as &$row) {
                $row['transport_rent'] = round((float)$row['transport_rent'], 2);
                $row['transport_rent_paid'] = round((float)$row['transport_rent_paid'], 2);
            }
            unset($row);
        }
        unset($purchaseRows);

        return $breakdowns;
    }

    public static function getAllTransporterStats(): array
    {
        self::migrateLegacyVehicles();
        $transporters = CsvStore::read('transporters');
        $vehicles = CsvStore::read('vehicles');
        $purchases = CsvStore::read('purchase_invoices');
        $ganaPurchases = CsvStore::read('gana_purchases');
        $ganaVehicleBreakdowns = self::getGanaPurchaseVehicleBreakdowns();
        $payments = CsvStore::read('payments');

        $vehToTransporter = [];
        $transporterVehicles = [];
        foreach ($vehicles as $v) {
            $vid = (string)$v['id'];
            $tid = (string)($v['transporter_id'] ?? '');
            $vehToTransporter[$vid] = $tid;
            $transporterVehicles[$tid][] = $v;
        }

        $stats = [];
        foreach ($transporters as $t) {
            $tid = (string)$t['id'];
            $vList = $transporterVehicles[$tid] ?? [];
            $vIds = array_map(fn($v) => (string)$v['id'], $vList);
            $vRent = [];
            $vPaid = [];
            $vHasGanaTrip = [];
            foreach ($vIds as $vid) {
                $vRent[$vid] = 0.0;
                $vPaid[$vid] = 0.0;
                $vHasGanaTrip[$vid] = false;
            }
            $trips = 0;
            $totalKg = 0.0;
            $rentTotal = 0.0;
            $paidTotal = 0.0;
            $hasGanaTrip = false;

            foreach ($purchases as $p) {
                $pTid = (string)($p['transporter_id'] ?? '');
                $pVid = (string)($p['vehicle_id'] ?? '');
                if ($pTid === $tid || ($pTid === '' && $pVid !== '' && in_array($pVid, $vIds, true))) {
                    $trips++;
                    $totalKg += (float)($p['gross_kg'] ?? 0);
                    $rAmt = (float)($p['transport_rent'] ?? 0);
                    $rentTotal += $rAmt;
                    if ($pVid !== '' && isset($vRent[$pVid])) {
                        $vRent[$pVid] += $rAmt;
                    }
                }
            }
            foreach ($ganaPurchases as $gp) {
                $gpTid = (string)($gp['transporter_id'] ?? '');
                $purchaseBreakdowns = $ganaVehicleBreakdowns[(string)($gp['id'] ?? '')] ?? [];
                foreach ($purchaseBreakdowns as $breakdown) {
                    $gpVid = (string)($breakdown['vehicle_id'] ?? '');
                    if ($gpTid === $tid || ($gpTid === '' && $gpVid !== '' && in_array($gpVid, $vIds, true))) {
                        $hasGanaTrip = true;
                        $trips++;
                        $totalKg += (float)($breakdown['gross_kg'] ?? 0);
                        $rAmt = (float)($breakdown['transport_rent'] ?? 0);
                        $paidAmt = (float)($breakdown['transport_rent_paid'] ?? 0);
                        $rentTotal += $rAmt;
                        $paidTotal += $paidAmt;
                        if ($gpVid !== '' && isset($vRent[$gpVid])) {
                            $vRent[$gpVid] += $rAmt;
                        }
                        if ($gpVid !== '' && isset($vPaid[$gpVid])) {
                            $vPaid[$gpVid] += $paidAmt;
                            if ($rAmt > 0.009) {
                                $vHasGanaTrip[$gpVid] = true;
                            }
                        }
                    }
                }
            }
            foreach ($payments as $pay) {
                $pt = $pay['party_type'] ?? '';
                $pid = (string)($pay['party_id'] ?? '');
                $amt = (float)($pay['amount'] ?? 0);
                $referenceType = (string)($pay['reference_type'] ?? '');
                if ($referenceType === 'settlement' && $pt === 'vehicle' && in_array($pid, $vIds, true) && empty($vHasGanaTrip[$pid])) {
                    $paidTotal += $amt;
                    if (isset($vPaid[$pid])) {
                        $vPaid[$pid] += $amt;
                    }
                } elseif (!$hasGanaTrip && $referenceType === 'settlement' && $pt === 'transporter' && $pid === $tid) {
                    $paidTotal += $amt;
                } elseif ($referenceType !== 'gana_purchase' && $referenceType !== 'settlement' && $pt === 'transporter' && $pid === $tid) {
                    $paidTotal += $amt;
                } elseif ($referenceType !== 'gana_purchase' && $referenceType !== 'settlement' && $pt === 'vehicle' && in_array($pid, $vIds, true)) {
                    $paidTotal += $amt;
                    if (isset($vPaid[$pid])) {
                        $vPaid[$pid] += $amt;
                    }
                }
            }

            foreach ($vList as &$vItem) {
                $vid = (string)$vItem['id'];
                $vr = round($vRent[$vid] ?? 0.0, 2);
                $vp = round($vPaid[$vid] ?? 0.0, 2);
                $vItem['rent_total'] = $vr;
                $vItem['paid_total'] = $vp;
                $vItem['balance'] = max(0.0, round($vr - $vp, 2));
            }
            unset($vItem);
            $activeVList = array_values(array_filter(
                $vList,
                fn($vehicle) => (string)($vehicle['active'] ?? '1') !== '0'
            ));

            $stats[$tid] = [
                'transporter' => $t,
                'vehicles' => $activeVList,
                'all_vehicles' => $vList,
                'vehicle_count' => count($activeVList),
                'trips' => $trips,
                'total_kg' => round($totalKg, 2),
                'rent_total' => round($rentTotal, 2),
                'paid_total' => round($paidTotal, 2),
                'balance' => round($rentTotal - $paidTotal, 2),
            ];
        }
        return $stats;
    }

    public static function getAllVehicleStats(): array
    {
        $vehicles = CsvStore::read('vehicles');
        $purchases = CsvStore::read('purchase_invoices');
        $ganaPurchases = CsvStore::read('gana_purchases');
        $ganaVehicleBreakdowns = self::getGanaPurchaseVehicleBreakdowns();
        $payments = CsvStore::read('payments');

        $stats = [];
        foreach ($vehicles as $v) {
            $id = (string)$v['id'];
            $trips = 0;
            $totalKg = 0.0;
            $rentTotal = 0.0;
            $paidTotal = 0.0;
            $hasGanaTrip = false;

            foreach ($purchases as $p) {
                if ((string)($p['vehicle_id'] ?? '') === $id) {
                    $trips++;
                    $totalKg += (float)($p['gross_kg'] ?? 0);
                    $rentTotal += (float)($p['transport_rent'] ?? 0);
                }
            }
            foreach ($ganaPurchases as $gp) {
                $purchaseBreakdowns = $ganaVehicleBreakdowns[(string)($gp['id'] ?? '')] ?? [];
                foreach ($purchaseBreakdowns as $breakdown) {
                    if ((string)($breakdown['vehicle_id'] ?? '') === $id) {
                        $trips++;
                        $totalKg += (float)($breakdown['gross_kg'] ?? 0);
                        $breakdownRent = (float)($breakdown['transport_rent'] ?? 0);
                        $rentTotal += $breakdownRent;
                        $paidTotal += (float)($breakdown['transport_rent_paid'] ?? 0);
                        if ($breakdownRent > 0.009) {
                            $hasGanaTrip = true;
                        }
                    }
                }
            }
            foreach ($payments as $pay) {
                $referenceType = (string)($pay['reference_type'] ?? '');
                if ($referenceType === 'gana_purchase') {
                    continue;
                }
                if (!$hasGanaTrip && $referenceType === 'settlement' && ($pay['party_type'] ?? '') === 'vehicle' && (string)($pay['party_id'] ?? '') === $id) {
                    $paidTotal += (float)($pay['amount'] ?? 0);
                }
                if ($referenceType !== 'settlement' && ($pay['party_type'] ?? '') === 'vehicle' && (string)($pay['party_id'] ?? '') === $id) {
                    $paidTotal += (float)($pay['amount'] ?? 0);
                }
            }

            $stats[$id] = [
                'vehicle' => $v,
                'trips' => $trips,
                'total_kg' => round($totalKg, 2),
                'rent_total' => round($rentTotal, 2),
                'paid_total' => round($paidTotal, 2),
                'balance' => round($rentTotal - $paidTotal, 2),
            ];
        }
        return $stats;
    }

    public static function getAllCustomerStats(): array
    {
        $customers = CsvStore::read('customers');
        $sales = CsvStore::read('sales_invoices');
        $ganaAllocs = CsvStore::read('gana_sale_allocations');
        $ganaSales = self::indexBy(CsvStore::read('gana_sales'));
        $payments = CsvStore::read('payments');

        $stats = [];
        foreach ($customers as $c) {
            $id = (string)$c['id'];
            $opening = (float)($c['opening_balance'] ?? 0);
            $salesTotal = 0.0;
            $paidTotal = 0.0;

            foreach ($sales as $s) {
                if ((string)($s['customer_id'] ?? '') === $id) {
                    $salesTotal += (float)($s['net_amount'] ?? 0);
                    $paidTotal += (float)($s['paid_amount'] ?? 0);
                }
            }
            foreach ($ganaAllocs as $ga) {
                if ((string)($ga['mill_customer_id'] ?? '') === $id) {
                    $amt = (float)($ga['amount'] ?? 0);
                    $salesTotal += $amt;
                    $gs = $ganaSales[(string)($ga['gana_sale_id'] ?? '')] ?? null;
                    if ($gs && (float)($gs['total_amount'] ?? 0) > 0) {
                        $ratio = (float)($gs['paid_amount'] ?? 0) / (float)$gs['total_amount'];
                        $paidTotal += round($amt * $ratio, 2);
                    }
                }
            }
            foreach ($payments as $pay) {
                if (($pay['party_type'] ?? '') === 'customer' && (string)($pay['party_id'] ?? '') === $id && ($pay['reference_type'] ?? '') === 'settlement') {
                    $paidTotal += (float)($pay['amount'] ?? 0);
                }
            }

            $balance = $opening + $salesTotal - $paidTotal;
            $stats[$id] = [
                'customer' => $c,
                'opening' => $opening,
                'sales_total' => round($salesTotal, 2),
                'paid_total' => round($paidTotal, 2),
                'balance' => round($balance, 2),
            ];
        }
        return $stats;
    }

    public static function getBankBalances(): array
    {
        $banks = CsvStore::read('bank_accounts');
        $cashTx = CsvStore::read('cash_transactions');
        $expenses = CsvStore::read('expenses');

        $balances = [];
        foreach ($banks as $b) {
            $id = (string)$b['id'];
            $bal = (float)($b['opening_balance'] ?? 0);
            foreach ($cashTx as $tx) {
                if (($tx['account_type'] ?? '') === 'bank' && (string)($tx['bank_account_id'] ?? '') === $id) {
                    if (($tx['type'] ?? '') === 'in') {
                        $bal += (float)($tx['amount'] ?? 0);
                    } else {
                        $bal -= (float)($tx['amount'] ?? 0);
                    }
                }
            }
            foreach ($expenses as $exp) {
                if (($exp['payment_method'] ?? '') === 'bank' && (string)($exp['bank_account_id'] ?? '') === $id) {
                    $bal -= (float)($exp['amount'] ?? 0);
                }
            }
            $balances[$id] = round($bal, 2);
        }
        return $balances;
    }

    public static function getCashFlowSummary(?array $range = null): array
    {
        self::reconcileLinkedFinancialRecords();
        $settings = appSettings();
        $openingCash = (float)($settings['cash_opening_balance'] ?? 0);
        $cashTx = CsvStore::read('cash_transactions');
        $expenses = CsvStore::read('expenses');
        $bankBalances = self::getBankBalances();

        $cashInHand = $openingCash;
        $filteredIn = 0.0;
        $filteredOut = 0.0;
        $filteredTx = [];

        foreach ($cashTx as $tx) {
            $amt = (float)($tx['amount'] ?? 0);
            $isIn = ($tx['type'] ?? '') === 'in';
            if (($tx['account_type'] ?? 'cash') === 'cash') {
                $cashInHand += $isIn ? $amt : -$amt;
            }
            if ($range === null || inDateRange((string)($tx['date'] ?? ''), $range)) {
                $filteredTx[] = $tx;
                if ($isIn) {
                    $filteredIn += $amt;
                } else {
                    $filteredOut += $amt;
                }
            }
        }

        foreach ($expenses as $exp) {
            $amt = (float)($exp['amount'] ?? 0);
            if (($exp['payment_method'] ?? 'cash') === 'cash') {
                $cashInHand -= $amt;
            }
            if ($range === null || inDateRange((string)($exp['date'] ?? ''), $range)) {
                $filteredOut += $amt;
            }
        }

        $cashInBank = array_sum($bankBalances);

        return [
            'cash_in_hand' => round($cashInHand, 2),
            'cash_in_bank' => round($cashInBank, 2),
            'total_cash_in' => round($filteredIn, 2),
            'total_cash_out' => round($filteredOut, 2),
            'net_cash' => round($filteredIn - $filteredOut, 2),
            'transactions' => array_reverse($filteredTx),
        ];
    }

    public static function getDashboardData(array $range): array
    {
        $purchases = array_filter(CsvStore::read('purchase_invoices'), fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range));
        $ganaPurchases = array_filter(CsvStore::read('gana_purchases'), fn($r) => inDateRange((string)($r['purchase_date'] ?? ''), $range));
        $sales = array_filter(CsvStore::read('sales_invoices'), fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range));
        $ganaSales = array_filter(CsvStore::read('gana_sales'), fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range));
        $millEntries = array_filter(CsvStore::read('gana_mill_entries'), fn($r) => inDateRange((string)($r['sale_date'] ?? ''), $range));
        $expenses = array_filter(CsvStore::read('expenses'), fn($r) => inDateRange((string)($r['date'] ?? ''), $range));

        $purchaseTotal = array_sum(array_map(fn($r) => (float)($r['net_payable'] ?? 0), $purchases))
            + array_sum(array_map(fn($r) => (float)($r['total_amount'] ?? 0), $ganaPurchases));
        $salesTotal = array_sum(array_map(fn($r) => (float)($r['net_amount'] ?? 0), $sales))
            + array_sum(array_map(fn($r) => (float)($r['mill_amount'] ?? 0), $millEntries))
            + array_sum(array_map(fn($r) => (float)($r['total_amount'] ?? 0), $ganaSales));
        $ganaTransportTotal = array_sum(array_map(fn($r) => (float)($r['transport_rent'] ?? 0), $ganaPurchases));
        $purchaseTotal += $ganaTransportTotal;
        $expenseTotal = array_sum(array_map(fn($r) => (float)($r['amount'] ?? 0), $expenses));

        $inv = self::getInventorySummary('flour');
        $cash = self::getCashFlowSummary($range);

        $supplierStats = self::getAllSupplierStats();
        $customerStats = self::getAllCustomerStats();
        $transporterStats = self::getAllTransporterStats();
        $receivable = array_sum(array_map(fn($s) => max(0.0, (float)$s['balance']), $customerStats));
        $payable = array_sum(array_map(fn($s) => max(0.0, (float)$s['balance']), $supplierStats))
            + array_sum(array_map(fn($t) => max(0.0, (float)$t['balance']), $transporterStats));

        // Build last 7 days chart series
        $chartDays = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $chartDays[$d] = ['label' => date('d M', strtotime($d)), 'purchase' => 0.0, 'sale' => 0.0];
        }
        foreach (CsvStore::read('purchase_invoices') as $p) {
            $d = substr((string)($p['purchase_date'] ?? ''), 0, 10);
            if (isset($chartDays[$d])) {
                $chartDays[$d]['purchase'] += (float)($p['net_payable'] ?? 0);
            }
        }
        foreach (CsvStore::read('gana_purchases') as $gp) {
            $d = substr((string)($gp['purchase_date'] ?? ''), 0, 10);
            if (isset($chartDays[$d])) {
                $chartDays[$d]['purchase'] += (float)($gp['total_amount'] ?? 0)
                    + (float)($gp['transport_rent'] ?? 0);
            }
        }
        foreach (CsvStore::read('sales_invoices') as $s) {
            $d = substr((string)($s['sale_date'] ?? ''), 0, 10);
            if (isset($chartDays[$d])) {
                $chartDays[$d]['sale'] += (float)($s['net_amount'] ?? 0);
            }
        }
        $millEntries = CsvStore::read('gana_mill_entries');
        foreach ($millEntries as $entry) {
            $d = substr((string)($entry['sale_date'] ?? ''), 0, 10);
            if (isset($chartDays[$d])) {
                $chartDays[$d]['sale'] += (float)($entry['mill_amount'] ?? 0);
            }
        }

        return [
            'purchase_total' => round($purchaseTotal, 2),
            'sales_total' => round($salesTotal, 2),
            'final_stock_kg' => $inv['total_stock_kg'],
            'net_profit' => round($salesTotal - $purchaseTotal - $expenseTotal, 2),
            'cash_in' => $cash['total_cash_in'],
            'cash_out' => $cash['total_cash_out'],
            'expenses' => round($expenseTotal, 2),
            'receivable' => round($receivable, 2),
            'payable' => round($payable, 2),
            'chart_days' => array_values($chartDays),
        ];
    }

    public static function createPurchase(array $post): array
    {
        $supplierId = trim((string)($post['supplier_id'] ?? ''));
        if ($supplierId === '') {
            throw new InvalidArgumentException('Farmer / Supplier is required.');
        }
        $date = trim((string)($post['purchase_date'] ?? date('Y-m-d')));
        $vehicleId = trim((string)($post['vehicle_id'] ?? ''));
        $transporterId = trim((string)($post['transporter_id'] ?? ''));
        if ($transporterId === '' && $vehicleId !== '') {
            $vRec = CsvStore::find('vehicles', $vehicleId);
            $transporterId = (string)($vRec['transporter_id'] ?? '');
        }
        $katotiPerMann = max(0.0, (float)($post['katoti_per_mann'] ?? 0));
        $mazdori = max(0.0, (float)($post['mazdori'] ?? 0));
        $computerKanta = max(0.0, (float)($post['computer_kanta'] ?? 0));
        $transportRent = max(0.0, (float)($post['transport_rent'] ?? 0));
        $paid = max(0.0, (float)($post['paid_amount'] ?? 0));
        $notes = trim((string)($post['notes'] ?? ''));

        $productIds = $post['item_product_id'] ?? [];
        $manns = $post['item_mann'] ?? [];
        $extraKgs = $post['item_extra_kg'] ?? [];
        $totalKgs = $post['item_kg'] ?? [];
        $rates = $post['item_rate'] ?? [];

        if (!is_array($productIds) || count($productIds) === 0) {
            throw new InvalidArgumentException('At least one purchase item is required.');
        }

        $items = [];
        $grossKgTotal = 0.0;
        $grossBillTotal = 0.0;
        $weightedRateSum = 0.0;

        foreach ($productIds as $idx => $pid) {
            $pid = trim((string)$pid);
            $m = max(0.0, (float)($manns[$idx] ?? 0));
            $ekg = max(0.0, (float)($extraKgs[$idx] ?? 0));
            $kg = isset($totalKgs[$idx]) ? max(0.0, (float)$totalKgs[$idx]) : toKg($m, $ekg);
            $rate = max(0.0, (float)($rates[$idx] ?? 0));
            if ($pid === '' || $kg <= 0) {
                continue;
            }
            $mDisplay = isset($totalKgs[$idx]) ? round($kg / KG_PER_MANN, 2) : $m;
            $lineTotal = round(($kg / KG_PER_MANN) * $rate, 2);
            $items[] = [
                'product_id' => $pid,
                'gross_mann' => (string)$mDisplay,
                'gross_extra_kg' => (string)$ekg,
                'gross_kg' => (string)$kg,
                'rate_per_mann' => (string)$rate,
                'line_total' => (string)$lineTotal,
            ];
            $grossKgTotal += $kg;
            $grossBillTotal += $lineTotal;
            $weightedRateSum += ($kg / KG_PER_MANN) * $rate;
        }

        if (empty($items)) {
            throw new InvalidArgumentException('Enter valid item quantities greater than 0.');
        }

        $katotiKg = round(($grossKgTotal / KG_PER_MANN) * $katotiPerMann, 2);
        $netKg = max(0.0, round($grossKgTotal - $katotiKg, 2));
        $netRatio = $grossKgTotal > 0 ? ($netKg / $grossKgTotal) : 1.0;
        $netSubtotal = round($grossBillTotal * $netRatio, 2);
        $netPayable = max(0.0, round($netSubtotal - $mazdori - $computerKanta - $transportRent, 2));
        $remaining = max(0.0, round($netPayable - $paid, 2));
        $status = $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');

        $existing = CsvStore::read('purchase_invoices');
        $invNum = 'PUR-' . str_pad((string)CsvStore::nextId($existing), 6, '0', STR_PAD_LEFT);

        $invoice = CsvStore::insert('purchase_invoices', [
            'invoice_number' => $invNum,
            'supplier_id' => $supplierId,
            'transporter_id' => $transporterId,
            'vehicle_id' => $vehicleId,
            'purchase_date' => $date,
            'gross_kg' => (string)$grossKgTotal,
            'katoti_per_mann' => (string)$katotiPerMann,
            'katoti_kg' => (string)$katotiKg,
            'net_kg' => (string)$netKg,
            'subtotal' => (string)$netSubtotal,
            'mazdori' => (string)$mazdori,
            'computer_kanta' => (string)$computerKanta,
            'transport_rent' => (string)$transportRent,
            'net_payable' => (string)$netPayable,
            'paid_amount' => (string)$paid,
            'remaining_amount' => (string)$remaining,
            'status' => $status,
            'notes' => $notes,
        ]);

        foreach ($items as $item) {
            $item['purchase_id'] = $invoice['id'];
            CsvStore::insert('purchase_items', $item);
            // Gross weight adds to inventory per business rule
            CsvStore::insert('inventory_movements', [
                'inventory_type' => 'flour',
                'product_id' => $item['product_id'],
                'movement_type' => 'in',
                'reference_type' => 'purchase',
                'reference_id' => $invoice['id'],
                'kg' => $item['gross_kg'],
                'note' => 'Purchase ' . $invNum,
                'movement_at' => $date,
            ]);
        }

        if ($paid > 0) {
            $supplier = CsvStore::find('suppliers', $supplierId);
            CsvStore::insert('cash_transactions', [
                'date' => $date,
                'type' => 'out',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'Purchase Payment',
                'party_name' => $supplier['name'] ?? '',
                'reference_type' => 'purchase',
                'reference_id' => $invoice['id'],
                'description' => 'Payment for ' . $invNum,
                'created_by' => currentUser()['name'] ?? 'Admin',
            ]);
        }

        return $invoice;
    }

    public static function createSale(array $post): array
    {
        $customerId = trim((string)($post['customer_id'] ?? ''));
        if ($customerId === '') {
            throw new InvalidArgumentException('Customer is required.');
        }
        $date = trim((string)($post['sale_date'] ?? date('Y-m-d')));
        $discount = max(0.0, (float)($post['discount'] ?? 0));
        $paid = max(0.0, (float)($post['paid_amount'] ?? 0));
        $notes = trim((string)($post['notes'] ?? ''));

        $productIds = $post['item_product_id'] ?? [];
        $manns = $post['item_mann'] ?? [];
        $extraKgs = $post['item_extra_kg'] ?? [];
        $totalKgs = $post['item_kg'] ?? [];
        $rates = $post['item_rate'] ?? [];

        if (!is_array($productIds) || count($productIds) === 0) {
            throw new InvalidArgumentException('At least one sale item is required.');
        }

        $items = [];
        $totalKg = 0.0;
        $totalAmount = 0.0;
        $requestedPerProduct = [];

        foreach ($productIds as $idx => $pid) {
            $pid = trim((string)$pid);
            $m = max(0.0, (float)($manns[$idx] ?? 0));
            $ekg = max(0.0, (float)($extraKgs[$idx] ?? 0));
            $kg = isset($totalKgs[$idx]) ? max(0.0, (float)$totalKgs[$idx]) : toKg($m, $ekg);
            $rate = max(0.0, (float)($rates[$idx] ?? 0));
            if ($pid === '' || $kg <= 0) {
                continue;
            }
            $mDisplay = isset($totalKgs[$idx]) ? round($kg / KG_PER_MANN, 2) : $m;
            $requestedPerProduct[$pid] = ($requestedPerProduct[$pid] ?? 0.0) + $kg;
            $lineTotal = round(($kg / KG_PER_MANN) * $rate, 2);
            $items[] = [
                'product_id' => $pid,
                'mann' => (string)$mDisplay,
                'extra_kg' => (string)$ekg,
                'kg' => (string)$kg,
                'rate_per_mann' => (string)$rate,
                'line_total' => (string)$lineTotal,
            ];
            $totalKg += $kg;
            $totalAmount += $lineTotal;
        }

        if (empty($items)) {
            throw new InvalidArgumentException('Enter valid item quantities greater than 0.');
        }

        // Validate stock availability before writing anything
        foreach ($requestedPerProduct as $pid => $reqKg) {
            $avail = self::getProductStockKg($pid);
            if ($reqKg > $avail + 0.001) {
                $prod = CsvStore::find('products', $pid);
                $pname = $prod ? $prod['name'] : ('Product #' . $pid);
                throw new InvalidArgumentException("Insufficient stock for {$pname}. Available: " . formatMannKg($avail) . " ({$avail} kg), Requested: {$reqKg} kg.");
            }
        }

        $netAmount = max(0.0, round($totalAmount - $discount, 2));
        $remaining = max(0.0, round($netAmount - $paid, 2));
        $status = $remaining <= 0.01 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid');

        $existing = CsvStore::read('sales_invoices');
        $invNum = 'POS-' . str_pad((string)CsvStore::nextId($existing), 6, '0', STR_PAD_LEFT);

        $invoice = CsvStore::insert('sales_invoices', [
            'invoice_number' => $invNum,
            'customer_id' => $customerId,
            'sale_date' => $date,
            'quantity_kg' => (string)$totalKg,
            'total_amount' => (string)$totalAmount,
            'discount' => (string)$discount,
            'net_amount' => (string)$netAmount,
            'paid_amount' => (string)$paid,
            'remaining_amount' => (string)$remaining,
            'status' => $status,
            'notes' => $notes,
        ]);

        foreach ($items as $item) {
            $item['sale_id'] = $invoice['id'];
            CsvStore::insert('sale_items', $item);
            CsvStore::insert('inventory_movements', [
                'inventory_type' => 'flour',
                'product_id' => $item['product_id'],
                'movement_type' => 'out',
                'reference_type' => 'sale',
                'reference_id' => $invoice['id'],
                'kg' => $item['kg'],
                'note' => 'POS Sale ' . $invNum,
                'movement_at' => $date,
            ]);
        }

        if ($paid > 0) {
            $customer = CsvStore::find('customers', $customerId);
            CsvStore::insert('cash_transactions', [
                'date' => $date,
                'type' => 'in',
                'amount' => (string)$paid,
                'account_type' => 'cash',
                'bank_account_id' => '',
                'category' => 'POS Sale',
                'party_name' => $customer['name'] ?? '',
                'reference_type' => 'sale',
                'reference_id' => $invoice['id'],
                'description' => 'Payment for ' . $invNum,
                'created_by' => currentUser()['name'] ?? 'Admin',
            ]);
        }

        return $invoice;
    }

    public static function deleteGanaPurchaseCascade(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }

        $purchase = CsvStore::find('gana_purchases', $id);
        if ($purchase === null) {
            return false;
        }

        $supplierRowIds = [];
        foreach (CsvStore::read('gana_purchase_suppliers') as $row) {
            if ((string)($row['gana_purchase_id'] ?? '') === $id) {
                $supplierRowIds[(string)($row['id'] ?? '')] = true;
            }
        }

        $affectedSaleIds = [];
        foreach (CsvStore::read('gana_sale_allocations') as $allocation) {
            if (isset($supplierRowIds[(string)($allocation['gana_purchase_supplier_id'] ?? '')])) {
                $affectedSaleIds[(string)($allocation['gana_sale_id'] ?? '')] = true;
            }
        }

        CsvStore::deleteWhere(
            'gana_sale_allocations',
            fn($allocation) => isset($supplierRowIds[(string)($allocation['gana_purchase_supplier_id'] ?? '')])
        );

        CsvStore::deleteWhere(
            'gana_purchase_suppliers',
            fn($row) => (string)($row['gana_purchase_id'] ?? '') === $id
        );

        $millEntryIds = [];
        foreach (CsvStore::read('gana_mill_entries') as $entry) {
            if ((string)($entry['gana_purchase_id'] ?? '') === $id) {
                $millEntryIds[(string)($entry['id'] ?? '')] = true;
            }
        }
        foreach (array_keys($millEntryIds) as $entryId) {
            CsvStore::deleteWhere(
                'cash_transactions',
                fn($row) =>
                    (($row['reference_type'] ?? '') === 'gana_mill_entry'
                    && (string)($row['reference_id'] ?? '') === $entryId)
            );
        }
        CsvStore::deleteWhere(
            'gana_mill_entries',
            fn($entry) => (string)($entry['gana_purchase_id'] ?? '') === $id
        );

        CsvStore::deleteWhere(
            'inventory_movements',
            fn($row) =>
                ($row['reference_type'] ?? '') === 'gana_purchase'
                && (string)($row['reference_id'] ?? '') === $id
        );
        CsvStore::deleteWhere(
            'cash_transactions',
            fn($row) =>
                ($row['reference_type'] ?? '') === 'gana_purchase'
                && (string)($row['reference_id'] ?? '') === $id
        );
        CsvStore::deleteWhere(
            'payments',
            fn($row) =>
                ($row['reference_type'] ?? '') === 'gana_purchase'
                && (string)($row['reference_id'] ?? '') === $id
        );

        self::reconcileGanaSalesAfterAllocationDeletion(array_keys($affectedSaleIds));

        $deleted = CsvStore::softDelete(
            'gana_purchases',
            $id,
            (string)($purchase['invoice_number'] ?? ''),
            currentUser()['name'] ?? 'Admin',
            'Deleted Gana purchase with linked records'
        );
        self::syncGanaTransportPaymentLinks();
        return $deleted;
    }

    private static function reconcileGanaSalesAfterAllocationDeletion(array $saleIds): void
    {
        foreach ($saleIds as $saleId) {
            $saleId = (string)$saleId;
            $sale = CsvStore::find('gana_sales', $saleId);
            if ($sale === null) {
                continue;
            }
            $remainingAllocations = array_values(array_filter(
                CsvStore::read('gana_sale_allocations'),
                fn($allocation) => (string)($allocation['gana_sale_id'] ?? '') === $saleId
            ));

            if (empty($remainingAllocations)) {
                CsvStore::softDelete(
                    'gana_sales',
                    $saleId,
                    (string)($sale['invoice_number'] ?? ''),
                    currentUser()['name'] ?? 'Admin',
                    'Linked Gana purchase was deleted'
                );
                CsvStore::deleteWhere(
                    'cash_transactions',
                    fn($row) =>
                        ($row['reference_type'] ?? '') === 'gana_sale'
                        && (string)($row['reference_id'] ?? '') === $saleId
                );
                CsvStore::deleteWhere(
                    'payments',
                    fn($row) =>
                        ($row['reference_type'] ?? '') === 'gana_sale'
                        && (string)($row['reference_id'] ?? '') === $saleId
                );
                CsvStore::deleteWhere(
                    'inventory_movements',
                    fn($row) =>
                        ($row['reference_type'] ?? '') === 'gana_sale'
                        && (string)($row['reference_id'] ?? '') === $saleId
                );
                continue;
            }

            $totalKg = array_sum(array_map(fn($allocation) => (float)($allocation['kg'] ?? 0), $remainingAllocations));
            $totalAmount = array_sum(array_map(fn($allocation) => (float)($allocation['amount'] ?? 0), $remainingAllocations));
            $paid = (float)($sale['paid_amount'] ?? 0);
            $remaining = max(0.0, round($totalAmount - $paid, 2));
            CsvStore::update('gana_sales', $saleId, [
                'total_kg' => (string)round($totalKg, 2),
                'total_amount' => (string)round($totalAmount, 2),
                'remaining_amount' => (string)$remaining,
                'status' => $remaining <= 0.009 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Active'),
            ]);
        }
    }

    public static function canDelete(string $table, string $id): ?string
    {
        $id = trim($id);
        if ($id === '') {
            return 'Invalid record ID.';
        }

        if ($table === 'transporters') {
            $ts = self::getAllTransporterStats()[$id] ?? null;
            if ($ts && abs((float)$ts['balance']) > 0.01) {
                return 'Cannot delete transporter: remaining balance of ' . money($ts['balance']) . ' exists. Settle balance first.';
            }
            return null;
        }

        if ($table === 'vehicles') {
            $vs = self::getAllVehicleStats()[$id] ?? null;
            if ($vs && abs((float)$vs['balance']) > 0.01) {
                return 'Cannot delete vehicle: remaining transport balance of ' . money($vs['balance']) . ' exists. Settle balance first.';
            }
            return null;
        }

        if ($table === 'suppliers') {
            $st = self::getAllSupplierStats()[$id] ?? null;
            if ($st && abs((float)$st['balance']) > 0.01) {
                return 'Cannot delete party: remaining balance of ' . money($st['balance']) . ' exists. Settle balance first.';
            }
            return null;
        }

        if ($table === 'customers') {
            $st = self::getAllCustomerStats()[$id] ?? null;
            if ($st && abs((float)$st['balance']) > 0.01) {
                return 'Cannot delete customer: remaining balance of ' . money($st['balance']) . ' exists. Settle balance first.';
            }
            return null;
        }

        if ($table === 'mills') {
            $ms = self::getAllMillStats()[$id] ?? null;
            if ($ms && abs((float)$ms['balance']) > 0.01) {
                return 'Cannot delete mill: remaining balance of ' . money($ms['balance']) . ' exists. Settle balance first.';
            }
            return null;
        }

        if ($table === 'employees') {
            return null;
        }

        if ($table === 'products') {
            $stk = self::getProductStockKg($id);
            if (abs($stk) > 0.01) {
                return 'Cannot delete product: remaining stock of ' . formatMannKg($stk) . ' exists.';
            }
            return null;
        }

        if ($table === 'bank_accounts') {
            $bal = self::getBankBalances()[$id] ?? 0.0;
            if (abs($bal) > 0.01) {
                return 'Cannot delete bank account: remaining balance of ' . money($bal) . ' exists.';
            }
            return null;
        }

        if ($table === 'purchase_invoices') {
            $inv = CsvStore::find('purchase_invoices', $id);
            if ($inv && abs((float)($inv['remaining_amount'] ?? 0)) > 0.01) {
                return 'Cannot delete purchase ' . ($inv['invoice_number'] ?? '') . ': remaining payable balance of ' . money($inv['remaining_amount']) . ' exists.';
            }
            $items = array_filter(CsvStore::read('purchase_items'), fn($it) => (string)($it['purchase_id'] ?? '') === $id);
            foreach ($items as $it) {
                $pid = (string)($it['product_id'] ?? '');
                if ($pid !== '' && (self::getProductStockKg($pid) - (float)($it['gross_kg'] ?? 0)) < -0.01) {
                    return 'Cannot delete purchase: its stock has already been sold.';
                }
            }
            return null;
        }

        if ($table === 'sales_invoices') {
            $inv = CsvStore::find('sales_invoices', $id);
            if ($inv && abs((float)($inv['remaining_amount'] ?? 0)) > 0.01) {
                return 'Cannot delete sale ' . ($inv['invoice_number'] ?? '') . ': remaining receivable balance of ' . money($inv['remaining_amount']) . ' exists.';
            }
            return null;
        }

        if ($table === 'gana_purchases') {
            return null;
        }

        return null;
    }
}
