<?php
declare(strict_types=1);

function handleSystemRoutes(string $route): bool
{
    if ($route === '/recycle-bin') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? '';
            $id = (string)($_POST['id'] ?? '');
            if ($action === 'restore' && CsvStore::restoreDeleted($id)) {
                setFlash('Record restored successfully.');
            } elseif ($action === 'purge') {
                CsvStore::deleteWhere('deleted_records', fn($r) => (string)$r['id'] === $id);
                setFlash('Record permanently deleted.');
            } elseif ($action === 'clear_all') {
                CsvStore::write('deleted_records', []);
                setFlash('Recycle Bin cleared.');
            }
            redirect('recycle-bin');
        }

        $filter = $_GET['entity'] ?? 'all';
        $all = CsvStore::read('deleted_records');
        $items = array_values(array_filter($all, fn($r) => $filter === 'all' || ($r['entity_type'] ?? '') === $filter));

        Layout::start('Recycle Bin', '/recycle-bin');
        echo Layout::pageHeader(
            'Recycle Bin',
            'Restore or permanently remove deleted records',
            !empty($all) ? '<form method="post" data-confirm="Permanently clear all items from Recycle Bin?"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="clear_all"><button class="btn-danger">Clear All</button></form>' : ''
        );

        $types = array_unique(array_map(fn($r) => (string)($r['entity_type'] ?? ''), $all));
        echo '<div class="toolbar"><a class="pill ' . ($filter === 'all' ? 'active' : '') . '" href="recycle-bin">All (' . count($all) . ')</a>';
        foreach ($types as $t) {
            if ($t === '') continue;
            echo '<a class="pill ' . ($filter === $t ? 'active' : '') . '" href="recycle-bin?entity=' . h($t) . '">' . h(ucfirst(str_replace('_', ' ', $t))) . '</a>';
        }
        echo '</div>';

        if (empty($items)) {
            echo '<div class="empty-state">Recycle Bin is empty (0 items).</div>';
        } else {
            echo '<div class="table-wrap"><table><thead><tr><th>Type</th><th>Record</th><th>Deleted By</th><th>Deleted At</th><th>Reason</th><th>Actions</th></tr></thead><tbody>';
            foreach (array_reverse($items) as $r) {
                echo '<tr><td><span class="badge gray">' . h($r['entity_type']) . '</span></td><td><strong>' . h($r['label']) . '</strong></td><td>' . h($r['deleted_by']) . '</td><td>' . h(substr((string)$r['deleted_at'], 0, 19)) . '</td><td>' . h($r['reason']) . '</td>';
                echo '<td style="display:flex;gap:6px">';
                echo '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="btn-muted" title="Restore">' . Layout::icon('rotate-ccw', 14) . ' Restore</button></form>';
                echo '<form method="post" data-confirm="Permanently delete this record?" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="purge"><input type="hidden" name="id" value="' . h($r['id']) . '"><button class="btn-danger">Delete</button></form>';
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }

        Layout::end();
        return true;
    }

    if ($route === '/backup') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? '';
            if ($action === 'backup_zip') {
                $zipPath = tempnam(sys_get_temp_dir(), 'st_bak_');
                $zip = new ZipArchive();
                if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    setFlash('Unable to create ZIP archive.', 'error');
                    redirect('backup');
                }
                foreach (glob(CsvStore::dir() . DIRECTORY_SEPARATOR . '*.csv') ?: [] as $csvFile) {
                    $zip->addFile($csvFile, basename($csvFile));
                }
                $zip->close();
                $filename = 'abadgaar-khata-' . currentStore() . '-backup-' . date('Y-m-d-His') . '.zip';
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Content-Length: ' . filesize($zipPath));
                readfile($zipPath);
                @unlink($zipPath);
                exit;
            }
            if ($action === 'format_database') {
                $isAdmin = strcasecmp((string)(currentUser()['role'] ?? ''), 'Administrator') === 0;
                if (!$isAdmin) {
                    setFlash('Only administrators can format the software database.', 'error');
                    redirect('backup');
                }

                $password = (string)($_POST['login_password'] ?? '');
                $confirmation = trim((string)($_POST['format_confirmation'] ?? ''));
                $sessionUser = currentUser();
                $account = CsvStore::find('users', (string)($sessionUser['id'] ?? ''));
                if ($confirmation !== 'FORMAT' || $password === '' || $account === null
                    || !password_verify($password, (string)($account['password_hash'] ?? ''))) {
                    setFlash('Format cancelled. Enter your login password correctly and type FORMAT to confirm.', 'error');
                    redirect('backup');
                }

                foreach (CsvStore::SCHEMAS as $table => $headers) {
                    if ($table === 'users') {
                        continue;
                    }
                    CsvStore::write($table, [], $headers);
                }

                setFlash('Software database formatted successfully. Application records were removed.');
                redirect('backup');
            }
            if ($action === 'restore_zip') {
                $file = $_FILES['backup_zip'] ?? null;
                if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    setFlash('Please select a valid ZIP backup file.', 'error');
                    redirect('backup');
                }
                $zip = new ZipArchive();
                if ($zip->open($file['tmp_name']) !== true) {
                    setFlash('Invalid or corrupted ZIP file.', 'error');
                    redirect('backup');
                }
                CsvStore::ensureDir();
                $restored = 0;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = $zip->getNameIndex($i);
                    $base = basename((string)$name);
                    if ($base === '' || str_contains((string)$name, '..') || !str_ends_with(strtolower($base), '.csv')) {
                        continue;
                    }
                    $content = $zip->getFromIndex($i);
                    if ($content !== false) {
                        $dest = CsvStore::dir() . DIRECTORY_SEPARATOR . $base;
                        $tmp = $dest . '.tmp.' . bin2hex(random_bytes(4));
                        file_put_contents($tmp, $content);
                        @rename($tmp, $dest);
                        $restored++;
                    }
                }
                $zip->close();
                if ($restored > 0) {
                    setFlash("Database restored successfully ({$restored} CSV files).");
                } else {
                    setFlash('No valid CSV files found in the uploaded ZIP.', 'error');
                }
                redirect('backup');
            }
        }

        $csvFiles = glob(CsvStore::dir() . DIRECTORY_SEPARATOR . '*.csv') ?: [];
        Layout::start('Backup & Restore', '/backup');
        echo Layout::pageHeader('Backup & Restore', '1-click ZIP backup and restore for your CSV database (' . count($csvFiles) . ' tables)');
        echo '<section class="panel"><div class="card-grid" style="margin-bottom:0">';
        echo '<form method="post" style="background:var(--muted-surface);padding:20px;border-radius:12px;display:grid;gap:12px">';
        echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="backup_zip">';
        echo '<h3 style="margin:0">1-Click Database Backup</h3><p style="margin:0;font-size:13.5px;color:var(--muted)">Download all ' . count($csvFiles) . ' CSV database files in a single ZIP archive.</p>';
        echo '<div><button type="submit" class="btn-primary">' . Layout::icon('database', 16) . ' Download Backup (.zip)</button></div>';
        echo '</form>';
        echo '<form method="post" enctype="multipart/form-data" data-confirm="Restoring a ZIP backup will overwrite matching CSV tables. Continue?" style="background:var(--muted-surface);padding:20px;border-radius:12px;display:grid;gap:12px">';
        echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="restore_zip">';
        echo '<h3 style="margin:0">Restore from ZIP Backup</h3><input type="file" name="backup_zip" accept=".zip" required style="background:#fff;padding:8px;border-radius:8px;border:1px solid var(--border)">';
        echo '<div><button type="submit" class="btn-muted">' . Layout::icon('rotate-ccw', 16) . ' Restore Database</button></div>';
        echo '</form>';
        if (strcasecmp((string)(currentUser()['role'] ?? ''), 'Administrator') === 0) {
            echo '<div style="background:rgba(239,68,68,0.08);padding:20px;border-radius:12px;display:grid;gap:12px">';
            echo '<h3 style="margin:0;color:#991B1B">Format Software Database</h3>';
            echo '<p style="margin:0;font-size:13.5px;color:var(--muted)">Permanently remove all application records. Your currently logged-in administrator account will be kept so you can log in again.</p>';
            echo '<div><button type="button" class="btn-danger" onclick="document.getElementById(\'formatDatabaseModal\').showModal()">' . Layout::icon('trash2', 16) . ' Format Database</button></div>';
            echo '</div>';
        }
        echo '</div>';
        echo '<form id="formatDatabaseForm" method="post" style="display:none">';
        echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '">';
        echo '<input type="hidden" name="action" value="format_database">';
        echo '<input type="hidden" name="login_password" id="formatLoginPassword">';
        echo '<input type="hidden" name="format_confirmation" id="formatConfirmation">';
        echo '</form>';
        echo '<dialog class="modal" id="formatDatabaseModal">';
        echo '<div class="modal-head"><h2>Format Software Database</h2></div>';
        echo '<form onsubmit="submitDatabaseFormat(event)" style="display:grid">';
        echo '<p style="margin:0;color:var(--muted);line-height:1.5">This permanently removes all application data except your current administrator account.</p>';
        echo '<label>Login Password<input type="password" id="formatPasswordInput" required autocomplete="current-password" placeholder="Enter login password"></label>';
        echo '<label>Type FORMAT to confirm<input type="text" id="formatConfirmInput" required autocomplete="off" placeholder="FORMAT"></label>';
        echo '<div class="confirm-actions"><button type="button" class="btn-muted" onclick="closeDatabaseFormat()">Cancel</button><button type="submit" class="btn-danger-solid">Format Database</button></div>';
        echo '</form></dialog>';
        echo '<script>
function closeDatabaseFormat() { document.getElementById("formatDatabaseModal").close(); }
function submitDatabaseFormat(event) {
  event.preventDefault();
  var password = document.getElementById("formatPasswordInput").value;
  var confirmation = document.getElementById("formatConfirmInput").value.trim();
  if (!password) { alert("Login password is required."); return; }
  if (confirmation !== "FORMAT") { alert("Please type FORMAT exactly to confirm."); return; }
  document.getElementById("formatLoginPassword").value = password;
  document.getElementById("formatConfirmation").value = confirmation;
  document.getElementById("formatDatabaseModal").close();
  document.getElementById("formatDatabaseForm").submit();
}
</script>';
        echo '</section>';
        Layout::end();
        return true;
    }

    if ($route === '/settings') {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'save_settings';

            $isAdmin = strcasecmp((string)(currentUser()['role'] ?? ''), 'Administrator') === 0;

            if (in_array($action, ['create_user', 'update_user', 'reset_user_password', 'toggle_user_status'], true) && !$isAdmin) {
                setFlash('Only administrators can manage users.', 'error');
                redirect('settings?tab=users');
            }

            $verifyAdminPassword = function () use ($isAdmin): bool {
                if (!$isAdmin) return false;
                $currentUser = currentUser();
                $account = CsvStore::find('users', (string)($currentUser['id'] ?? ''));
                $password = (string)($_POST['current_password'] ?? '');
                return $account !== null
                    && $password !== ''
                    && password_verify($password, (string)($account['password_hash'] ?? ''));
            };

            if ($action === 'create_user') {
                if (!$verifyAdminPassword()) {
                    setFlash('Enter your current administrator password to create a user.', 'error');
                    redirect('settings?tab=users');
                }
                $name = trim((string)($_POST['name'] ?? ''));
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $password = (string)($_POST['password'] ?? '');
                $role = trim((string)($_POST['role'] ?? 'Staff'));
                $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
                if ($name === '' || $email === '' || strlen($password) < 4) {
                    setFlash('Name, username/email, and a password of at least 4 characters are required.', 'error');
                    redirect('settings?tab=users');
                }
                foreach (CsvStore::read('users') as $user) {
                    if (strcasecmp((string)($user['email'] ?? ''), $email) === 0) {
                        setFlash('A user with that username/email already exists.', 'error');
                        redirect('settings?tab=users');
                    }
                }
                if (!in_array($role, ['Administrator', 'Staff'], true)) {
                    $role = 'Staff';
                }
                CsvStore::insert('users', [
                    'email' => $email,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'name' => $name,
                    'role' => $role,
                    'status' => $status,
                ]);
                setFlash('User created successfully.');
                redirect('settings?tab=users');
            }

            if ($action === 'update_user') {
                if (!$verifyAdminPassword()) {
                    setFlash('Enter your current administrator password to update user settings.', 'error');
                    redirect('settings?tab=users');
                }
                $id = (string)($_POST['id'] ?? '');
                $name = trim((string)($_POST['name'] ?? ''));
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $role = (string)($_POST['role'] ?? 'Staff');
                $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
                $user = CsvStore::find('users', $id);
                if ($user === null) {
                    setFlash('User not found.', 'error');
                    redirect('settings?tab=users');
                }
                if ($name === '' || $email === '') {
                    setFlash('Name and username/email are required.', 'error');
                    redirect('settings?tab=users');
                }
                foreach (CsvStore::read('users') as $other) {
                    if ((string)$other['id'] !== $id && strcasecmp((string)($other['email'] ?? ''), $email) === 0) {
                        setFlash('A user with that username/email already exists.', 'error');
                        redirect('settings?tab=users');
                    }
                }
                if (!in_array($role, ['Administrator', 'Staff'], true)) {
                    $role = 'Staff';
                }
                CsvStore::update('users', $id, [
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'status' => $status,
                ]);
                setFlash('User settings updated.');
                redirect('settings?tab=users');
            }

            if ($action === 'reset_user_password') {
                $id = (string)($_POST['id'] ?? '');
                $password = (string)($_POST['password'] ?? '');
                if (!$verifyAdminPassword()) {
                    setFlash('Enter your current administrator password to change a user password.', 'error');
                    redirect('settings?tab=users');
                }
                if ($id === '' || strlen($password) < 4) {
                    setFlash('A password of at least 4 characters is required.', 'error');
                    redirect('settings?tab=users');
                }
                if (CsvStore::find('users', $id) === null) {
                    setFlash('User not found.', 'error');
                    redirect('settings?tab=users');
                }
                CsvStore::update('users', $id, ['password_hash' => password_hash($password, PASSWORD_DEFAULT)]);
                setFlash('User password reset successfully.');
                redirect('settings?tab=users');
            }

            if ($action === 'toggle_user_status') {
                $id = (string)($_POST['id'] ?? '');
                $user = CsvStore::find('users', $id);
                if ($user === null) {
                    setFlash('User not found.', 'error');
                    redirect('settings?tab=users');
                }
                $newStatus = (($user['status'] ?? 'active') === 'active') ? 'inactive' : 'active';
                CsvStore::update('users', $id, ['status' => $newStatus]);
                setFlash('User status updated.');
                redirect('settings?tab=users');
            }

            $keys = [
                'company_name', 'phone', 'currency_symbol', 'address',
                'grinding_rate', 'cleaning_rate', 'waste_percentage', 'cash_opening_balance',
                'company_logo', 'invoice_header', 'invoice_footer', 'terms_conditions',
            ];
            $pairs = [];
            foreach ($keys as $k) {
                $pairs[$k] = trim((string)($_POST[$k] ?? ''));
            }
            CsvStore::saveSettings($pairs);
            setFlash('Settings saved.');
            redirect('settings');
        }

        $s = appSettings();
        $tab = (string)($_GET['tab'] ?? 'general');
        if (!in_array($tab, ['general', 'users'], true)) {
            $tab = 'general';
        }
        Layout::start('Settings', '/settings');
        echo Layout::pageHeader('Settings', 'Company info & invoice branding — saved here, shown everywhere');
        echo '<div class="toolbar" style="margin-bottom:14px">';
        echo '<a class="pill ' . ($tab === 'general' ? 'active' : '') . '" href="settings?tab=general">General Settings</a>';
        echo '<a class="pill ' . ($tab === 'users' ? 'active' : '') . '" href="settings?tab=users">User Management</a>';
        echo '</div>';

        if ($tab === 'general') {
            echo '<section class="panel" style="margin-bottom:18px"><form method="post" style="display:grid;gap:16px"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="save_settings">';
        echo '<div class="form-grid">';
        echo '<label>Company Name<input type="text" name="company_name" value="' . h($s['company_name']) . '" required></label>';
        echo '<label>Phone<input type="text" name="phone" value="' . h($s['phone']) . '"></label>';
        echo '<label>Currency Symbol<input type="text" name="currency_symbol" value="' . h($s['currency_symbol']) . '"></label>';
        echo '<label>Address<input type="text" name="address" value="' . h($s['address']) . '"></label>';
        echo '<label>Grinding Rate (Rs./kg)<input type="number" step="0.01" name="grinding_rate" value="' . h($s['grinding_rate']) . '"></label>';
        echo '<label>Cleaning Rate (Rs./kg)<input type="number" step="0.01" name="cleaning_rate" value="' . h($s['cleaning_rate']) . '"></label>';
        echo '<label>Waste Percentage (%)<input type="number" step="0.01" name="waste_percentage" value="' . h($s['waste_percentage']) . '"></label>';
        echo '<label>Cash Opening Balance (Rs.)<input type="number" step="0.01" name="cash_opening_balance" value="' . h($s['cash_opening_balance']) . '"></label>';
        echo '<label>Company Logo URL (Optional)<input type="text" name="company_logo" value="' . h($s['company_logo']) . '" placeholder="assets/logo.png"></label>';
        echo '<label>Invoice Header<input type="text" name="invoice_header" value="' . h($s['invoice_header']) . '"></label>';
        echo '<label>Invoice Footer<input type="text" name="invoice_footer" value="' . h($s['invoice_footer']) . '"></label>';
        echo '<label>Terms & Conditions<input type="text" name="terms_conditions" value="' . h($s['terms_conditions']) . '"></label>';
        echo '</div>';
        echo '<div class="form-actions"><button type="submit" class="btn-primary">Save Settings</button></div>';
        echo '</form></section>';

        }

        if ($tab === 'users') {
            if (strcasecmp((string)(currentUser()['role'] ?? ''), 'Administrator') !== 0) {
                echo '<div class="empty-state">Only administrators can manage users.</div>';
            } else {
                $users = CsvStore::read('users');
                echo '<section class="panel" style="margin-bottom:18px">';
                echo '<h3 style="margin-top:0">Create User</h3>';
                echo '<form method="post" style="display:grid;gap:12px">';
                echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="create_user">';
                echo '<div class="form-grid">';
                echo '<label>Full Name<input type="text" name="name" required></label>';
                echo '<label>Username or Email<input type="text" name="email" required></label>';
                echo '<label>Password<input type="password" name="password" minlength="4" required></label>';
                echo '<label>Role<select name="role"><option value="Staff">Staff</option><option value="Administrator">Administrator</option></select></label>';
                echo '<label>Status<select name="status"><option value="active">Active</option><option value="inactive">Inactive</option></select></label>';
                echo '<label>Current Administrator Password<input type="password" name="current_password" required autocomplete="current-password"></label>';
                echo '</div>';
                echo '<div class="form-actions"><button type="submit" class="btn-primary">Create User</button></div>';
                echo '</form></section>';

                echo '<section class="panel"><h3 style="margin-top:0">All Users</h3>';
                echo '<div class="table-wrap"><table><thead><tr><th>Name</th><th>Username / Email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
                foreach ($users as $user) {
                    $userJson = h(json_encode($user, JSON_UNESCAPED_UNICODE));
                    echo '<tr><td><strong>' . h($user['name'] ?? '') . '</strong></td><td>' . h($user['email'] ?? '') . '</td><td>' . h($user['role'] ?? '') . '</td>';
                    echo '<td><span class="badge ' . (($user['status'] ?? 'active') === 'active' ? 'green' : 'gray') . '">' . h(ucfirst((string)($user['status'] ?? 'active'))) . '</span></td>';
                    echo '<td style="display:flex;gap:6px;align-items:center">';
                    echo '<button type="button" class="btn-muted" onclick=\'openUserEditModal(' . $userJson . ')\'>Edit</button>';
                    echo '<button type="button" class="btn-muted" onclick=\'openUserPasswordModal(' . $userJson . ')\'>Reset Password</button>';
                    echo '<form method="post" style="display:inline"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="toggle_user_status"><input type="hidden" name="id" value="' . h($user['id']) . '">';
                    echo '<button type="submit" class="btn-muted">' . (($user['status'] ?? 'active') === 'active' ? 'Deactivate' : 'Activate') . '</button></form>';
                    echo '</td></tr>';
                }
                echo '</tbody></table></div></section>';

                echo '<dialog class="modal" id="userPasswordModal"><div class="modal-head"><h2 id="userPasswordTitle">Reset User Password</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="reset_user_password"><input type="hidden" name="id" id="resetUserId">';
                echo '<label>New Password<input type="password" name="password" minlength="4" required></label>';
                echo '<label>Current Administrator Password<input type="password" name="current_password" required autocomplete="current-password"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Change Password</button></div></form></dialog>';
                echo '<dialog class="modal" id="userEditModal"><div class="modal-head"><h2>Edit User</h2><button type="button" class="btn-icon" onclick="closeModal(this)">' . Layout::icon('x', 16) . '</button></div>';
                echo '<form method="post"><input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="update_user"><input type="hidden" name="id" id="editUserId">';
                echo '<div class="form-grid"><label>Full Name<input type="text" name="name" id="editUserName" required></label><label>Username or Email<input type="text" name="email" id="editUserEmail" required></label></div>';
                echo '<div class="form-grid"><label>Role<select name="role" id="editUserRole"><option value="Staff">Staff</option><option value="Administrator">Administrator</option></select></label><label>Status<select name="status" id="editUserStatus"><option value="active">Active</option><option value="inactive">Inactive</option></select></label></div>';
                echo '<label>Current Administrator Password<input type="password" name="current_password" required autocomplete="current-password"></label>';
                echo '<div class="form-actions"><button type="button" class="btn-muted" onclick="closeModal(this)">Cancel</button><button type="submit" class="btn-primary">Save User</button></div></form></dialog>';
                echo '<script>
function openUserPasswordModal(user){document.getElementById("resetUserId").value=user.id||"";document.getElementById("userPasswordTitle").textContent="Reset Password: "+(user.name||"User");openModal("userPasswordModal");}
function openUserEditModal(user){document.getElementById("editUserId").value=user.id||"";document.getElementById("editUserName").value=user.name||"";document.getElementById("editUserEmail").value=user.email||"";document.getElementById("editUserRole").value=user.role||"Staff";document.getElementById("editUserStatus").value=user.status||"active";openModal("userEditModal");}
</script>';
            }
        }

        Layout::end();
        return true;
    }

    return false;
}
