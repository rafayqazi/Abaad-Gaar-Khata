<?php
declare(strict_types=1);

final class CsvStore
{
    public const SCHEMAS = [
        'users' => ['id', 'email', 'password_hash', 'name', 'role', 'status', 'created_at', 'updated_at'],
        'suppliers' => ['id', 'party_type', 'name', 'phone', 'address', 'opening_balance', 'notes', 'active', 'created_at', 'updated_at'],
        'customers' => ['id', 'name', 'phone', 'address', 'opening_balance', 'notes', 'active', 'created_at', 'updated_at'],
        'mills' => ['id', 'name', 'phone', 'address', 'notes', 'active', 'created_at', 'updated_at'],
        'transporters' => ['id', 'name', 'phone', 'address', 'notes', 'color', 'active', 'created_at', 'updated_at'],
        'vehicles' => ['id', 'transporter_id', 'name', 'registration_number', 'description', 'color', 'active', 'created_at', 'updated_at'],
        'employees' => ['id', 'name', 'phone', 'email', 'address', 'designation', 'salary', 'joined_date', 'status', 'notes', 'active', 'created_at', 'updated_at'],
        'products' => ['id', 'name', 'category', 'opening_stock_kg', 'purchase_rate', 'sale_rate', 'active', 'created_at', 'updated_at'],
        'purchase_invoices' => ['id', 'invoice_number', 'supplier_id', 'transporter_id', 'vehicle_id', 'purchase_date', 'gross_kg', 'katoti_per_mann', 'katoti_kg', 'net_kg', 'subtotal', 'mazdori', 'computer_kanta', 'transport_rent', 'net_payable', 'paid_amount', 'remaining_amount', 'status', 'notes', 'created_at', 'updated_at'],
        'purchase_items' => ['id', 'purchase_id', 'product_id', 'gross_mann', 'gross_extra_kg', 'gross_kg', 'rate_per_mann', 'line_total', 'created_at'],
        'sales_invoices' => ['id', 'invoice_number', 'customer_id', 'sale_date', 'quantity_kg', 'total_amount', 'discount', 'net_amount', 'paid_amount', 'remaining_amount', 'status', 'notes', 'created_at', 'updated_at'],
        'sale_items' => ['id', 'sale_id', 'product_id', 'mann', 'extra_kg', 'kg', 'rate_per_mann', 'line_total', 'created_at'],
        'gana_purchases' => ['id', 'invoice_number', 'mill_id', 'transporter_id', 'vehicle_id', 'purchase_date', 'total_gross_kg', 'total_katoti_kg', 'total_net_kg', 'total_amount', 'transport_paid_by_mill', 'transport_rent_per_mann', 'transport_rent', 'transport_rent_paid', 'paid_amount', 'status', 'notes', 'created_at', 'updated_at'],
        'gana_purchase_suppliers' => ['id', 'gana_purchase_id', 'supplier_id', 'vehicle_id', 'product_id', 'gross_kg', 'katoti_kg', 'net_kg', 'rate_per_mann', 'mill_rate_per_mann', 'amount', 'paid_amount', 'remaining_amount', 'transport_paid_by_mill', 'transport_rent_per_mann', 'transport_min_weight_mann', 'transport_rent', 'transport_rent_paid', 'status', 'created_at'],
        'gana_sales' => ['id', 'invoice_number', 'gana_purchase_id', 'sale_date', 'total_kg', 'total_amount', 'paid_amount', 'remaining_amount', 'status', 'notes', 'created_at', 'updated_at'],
        'gana_sale_allocations' => ['id', 'gana_sale_id', 'gana_purchase_supplier_id', 'mill_customer_id', 'kg', 'rate_per_mann', 'amount', 'created_at'],
        'gana_mill_entries' => ['id', 'gana_purchase_id', 'gana_purchase_supplier_id', 'mill_id', 'supplier_id', 'transporter_id', 'vehicle_id', 'sale_date', 'gross_kg', 'katoti_kg', 'net_kg', 'purchase_rate_per_mann', 'mill_rate_per_mann', 'purchase_amount', 'mill_amount', 'transport_rent_share', 'transport_rent_paid_share', 'transport_rent_remaining_share', 'profit_amount', 'received_amount', 'status', 'notes', 'created_at', 'updated_at'],
        'cash_transactions' => ['id', 'date', 'type', 'amount', 'account_type', 'bank_account_id', 'category', 'party_name', 'reference_type', 'reference_id', 'description', 'created_by', 'created_at'],
        'expenses' => ['id', 'date', 'category', 'amount', 'payment_method', 'bank_account_id', 'description', 'created_by', 'created_at', 'updated_at'],
        'bank_accounts' => ['id', 'name', 'account_title', 'account_number', 'opening_balance', 'color', 'active', 'created_at', 'updated_at'],
        'inventory_movements' => ['id', 'inventory_type', 'product_id', 'movement_type', 'reference_type', 'reference_id', 'kg', 'note', 'movement_at', 'created_at'],
        'payments' => ['id', 'party_type', 'party_id', 'direction', 'amount', 'payment_date', 'reference_type', 'reference_id', 'account_type', 'bank_account_id', 'note', 'created_at'],
        'settings' => ['key', 'value'],
        'deleted_records' => ['id', 'entity_type', 'entity_id', 'label', 'deleted_by', 'deleted_at', 'reason', 'original_json'],
    ];

    public static function dir(): string
    {
        return STORAGE_DIR . DIRECTORY_SEPARATOR . (isCottonStore() ? 'csv_cotton' : 'csv');
    }

    public static function sharedDir(): string
    {
        $dir = STORAGE_DIR . DIRECTORY_SEPARATOR . 'csv';
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot create shared storage directory: ' . $dir);
            }
        }
        return $dir;
    }

    public static function path(string $table): string
    {
        if ($table === 'users') {
            return self::sharedDir() . DIRECTORY_SEPARATOR . 'users.csv';
        }
        return self::dir() . DIRECTORY_SEPARATOR . $table . '.csv';
    }

    public static function ensureDir(): void
    {
        $dir = self::dir();
        if (!is_dir($dir)) {
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot create storage directory: ' . $dir . ' (check folder permissions).');
            }
        }
    }

    public static function ensureTable(string $table): void
    {
        self::ensureDir();
        $path = self::path($table);
        if (!is_file($path)) {
            $headers = self::SCHEMAS[$table] ?? ['id'];
            self::write($table, [], $headers);
        }
    }

    public static function read(string $table): array
    {
        self::ensureDir();
        $path = self::path($table);
        if (!is_file($path)) {
            return [];
        }
        $handle = fopen($path, 'rb');
        if (!$handle) {
            return [];
        }
        flock($handle, LOCK_SH);
        $header = fgetcsv($handle);
        if (!$header || !is_array($header)) {
            flock($handle, LOCK_UN);
            fclose($handle);
            return [];
        }
        $schema = self::SCHEMAS[$table] ?? $header;
        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if ($data === [null] || count($data) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $idx => $col) {
                $row[(string)$col] = $data[$idx] ?? '';
            }
            foreach ($schema as $col) {
                if (!array_key_exists($col, $row)) {
                    $row[$col] = '';
                }
            }
            $rows[] = $row;
        }
        flock($handle, LOCK_UN);
        fclose($handle);
        return $rows;
    }

    public static function write(string $table, array $rows, ?array $headers = null): void
    {
        self::ensureDir();
        $headers = $headers ?? (self::SCHEMAS[$table] ?? (empty($rows) ? ['id'] : array_keys($rows[0])));
        $path = self::path($table);
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        $handle = @fopen($tmp, 'wb');
        if (!$handle) {
            throw new RuntimeException('Unable to write CSV file in ' . self::dir() . ' for table "' . $table . '" (check folder permissions).');
        }
        flock($handle, LOCK_EX);
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            $line = [];
            foreach ($headers as $col) {
                $line[] = (string)($row[$col] ?? '');
            }
            fputcsv($handle, $line);
        }
        fflush($handle);
        flock($handle, LOCK_UN);
        fclose($handle);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Unable to atomically replace CSV file for ' . $table);
        }
    }

    public static function nextId(array $rows): int
    {
        $max = 0;
        foreach ($rows as $row) {
            $max = max($max, (int)($row['id'] ?? 0));
        }
        return $max + 1;
    }

    public static function find(string $table, string|int $id): ?array
    {
        $target = (string)$id;
        foreach (self::read($table) as $row) {
            if ((string)($row['id'] ?? '') === $target) {
                return $row;
            }
        }
        return null;
    }

    public static function insert(string $table, array $data): array
    {
        $rows = self::read($table);
        $id = (string)self::nextId($rows);
        $now = gmdate('c');
        $schema = self::SCHEMAS[$table] ?? array_keys($data);
        $row = [];
        foreach ($schema as $col) {
            if ($col === 'id') {
                $row['id'] = $id;
            } elseif ($col === 'created_at') {
                $row['created_at'] = $data['created_at'] ?? $now;
            } elseif ($col === 'updated_at') {
                $row['updated_at'] = $data['updated_at'] ?? $now;
            } elseif ($col === 'active' && !isset($data['active'])) {
                $row['active'] = '1';
            } else {
                $row[$col] = (string)($data[$col] ?? '');
            }
        }
        $rows[] = $row;
        self::write($table, $rows);
        return $row;
    }

    public static function update(string $table, string|int $id, array $data): ?array
    {
        $target = (string)$id;
        $rows = self::read($table);
        $updated = null;
        foreach ($rows as $idx => $row) {
            if ((string)($row['id'] ?? '') === $target) {
                foreach ($data as $k => $v) {
                    $row[$k] = (string)$v;
                }
                if (array_key_exists('updated_at', $row) || in_array('updated_at', self::SCHEMAS[$table] ?? [], true)) {
                    $row['updated_at'] = gmdate('c');
                }
                $rows[$idx] = $row;
                $updated = $row;
                break;
            }
        }
        if ($updated !== null) {
            self::write($table, $rows);
        }
        return $updated;
    }

    public static function deleteWhere(string $table, callable $predicate): int
    {
        $rows = self::read($table);
        $kept = [];
        $removed = 0;
        foreach ($rows as $row) {
            if ($predicate($row)) {
                $removed++;
            } else {
                $kept[] = $row;
            }
        }
        if ($removed > 0) {
            self::write($table, $kept);
        }
        return $removed;
    }

    public static function softDelete(string $table, string|int $id, string $label = '', string $deletedBy = 'Admin', string $reason = ''): bool
    {
        $target = (string)$id;
        $rows = self::read($table);
        $found = null;
        $kept = [];
        foreach ($rows as $row) {
            if ((string)($row['id'] ?? '') === $target && $found === null) {
                $found = $row;
            } else {
                $kept[] = $row;
            }
        }
        if ($found === null) {
            return false;
        }
        self::write($table, $kept);
        self::insert('deleted_records', [
            'entity_type' => $table,
            'entity_id' => $target,
            'label' => $label !== '' ? $label : ($found['name'] ?? $found['invoice_number'] ?? ($table . ' #' . $target)),
            'deleted_by' => $deletedBy,
            'deleted_at' => gmdate('c'),
            'reason' => $reason,
            'original_json' => json_encode($found, JSON_UNESCAPED_UNICODE),
        ]);
        return true;
    }

    public static function restoreDeleted(string|int $recycleId): bool
    {
        $rec = self::find('deleted_records', $recycleId);
        if (!$rec) {
            return false;
        }
        $table = $rec['entity_type'] ?? '';
        $data = json_decode($rec['original_json'] ?? '', true);
        if (!$table || !is_array($data)) {
            return false;
        }
        $rows = self::read($table);
        $rows[] = $data;
        self::write($table, $rows);
        self::deleteWhere('deleted_records', fn($r) => (string)$r['id'] === (string)$recycleId);
        return true;
    }

    public static function getSettings(): array
    {
        $isCotton = isCottonStore();
        $defaults = [
            'company_name' => $isCotton ? 'Abadgaar Khata — Cotton' : 'Abadgaar Khata',
            'phone' => '0311-0000990',
            'currency_symbol' => 'Rs.',
            'address' => 'Bukera Road, Tando Allahyar',
            'grinding_rate' => '13',
            'cleaning_rate' => '3',
            'waste_percentage' => '2.5',
            'cash_opening_balance' => '0',
            'company_logo' => '',
            'invoice_header' => $isCotton ? 'Abadgaar Khata — Cotton Trading ERP' : 'Abadgaar Khata — Agriculture Trading ERP',
            'invoice_footer' => 'Thank you for your business!',
            'terms_conditions' => 'Goods once sold will be settled as per agreed weight (1 Mann = 40 KG).',
        ];
        foreach (self::read('settings') as $row) {
            $k = $row['key'] ?? '';
            if ($k !== '') {
                $defaults[$k] = (string)($row['value'] ?? '');
            }
        }
        return $defaults;
    }

    public static function saveSettings(array $pairs): void
    {
        $current = self::getSettings();
        foreach ($pairs as $k => $v) {
            $current[(string)$k] = (string)$v;
        }
        $rows = [];
        foreach ($current as $k => $v) {
            $rows[] = ['key' => (string)$k, 'value' => (string)$v];
        }
        self::write('settings', $rows);
    }

    public static function seedDefaults(): void
    {
        $users = self::read('users');
        if (empty($users)) {
            self::insert('users', [
                'email' => 'admin',
                'password_hash' => password_hash('admin', PASSWORD_DEFAULT),
                'name' => 'Administrator',
                'role' => 'Administrator',
                'status' => 'active',
            ]);
        }

        if (!is_file(self::path('settings'))) {
            self::saveSettings([]);
        }

        $products = self::read('products');
        if (empty($products)) {
            if (isCottonStore()) {
                self::insert('products', [
                    'name' => 'Cotton (Phutti)',
                    'category' => 'gana',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '8500',
                    'sale_rate' => '9000',
                    'active' => '1',
                ]);
                self::insert('products', [
                    'name' => 'Lint Cotton (Rui)',
                    'category' => 'flour',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '18000',
                    'sale_rate' => '19500',
                    'active' => '1',
                ]);
                self::insert('products', [
                    'name' => 'Cotton Seed (Banola)',
                    'category' => 'flour',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '3200',
                    'sale_rate' => '3500',
                    'active' => '1',
                ]);
            } else {
                self::insert('products', [
                    'name' => 'Wheat (Gandum)',
                    'category' => 'flour',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '3200',
                    'sale_rate' => '3400',
                    'active' => '1',
                ]);
                self::insert('products', [
                    'name' => 'Fine Flour (Maida)',
                    'category' => 'flour',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '3800',
                    'sale_rate' => '4100',
                    'active' => '1',
                ]);
                self::insert('products', [
                    'name' => 'Gana (Sugarcane)',
                    'category' => 'gana',
                    'opening_stock_kg' => '0',
                    'purchase_rate' => '450',
                    'sale_rate' => '500',
                    'active' => '1',
                ]);
            }
        }
    }
}
