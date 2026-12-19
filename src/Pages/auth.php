<?php
declare(strict_types=1);

function handleAuthRoutes(string $route): bool
{
    if ($route === '/logout') {
        $_SESSION = [];
        session_destroy();
        redirect('login');
    }

    if ($route === '/login') {
        if (isLoggedIn()) {
            redirect('/');
        }
        $error = '';
        $success = '';
        $mode = $_GET['mode'] ?? 'login';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'login';
            if ($action === 'register') {
                $name = trim((string)($_POST['name'] ?? ''));
                $username = strtolower(trim((string)($_POST['username'] ?? '')));
                $pass = (string)($_POST['password'] ?? '');
                if ($name === '' || $username === '' || strlen($pass) < 4) {
                    $error = 'Please enter full name, username/email, and password (min 4 characters).';
                    $mode = 'register';
                } else {
                    $users = CsvStore::read('users');
                    foreach ($users as $u) {
                        if (strtolower((string)$u['email']) === $username) {
                            $error = 'An account with this username already exists.';
                            $mode = 'register';
                            break;
                        }
                    }
                    if ($error === '') {
                        $user = CsvStore::insert('users', [
                            'email' => $username,
                            'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                            'name' => $name,
                            'role' => 'Staff',
                            'status' => 'active',
                        ]);
                        $_SESSION['user'] = [
                            'id' => $user['id'],
                            'name' => $user['name'],
                            'email' => $user['email'],
                            'role' => $user['role'],
                        ];
                        redirect('/');
                    }
                }
            } elseif ($action === 'forgot') {
                $success = 'Please contact your system administrator to reset your account password.';
                $mode = 'forgot';
            } else {
                $username = strtolower(trim((string)($_POST['username'] ?? '')));
                $pass = (string)($_POST['password'] ?? '');
                foreach (CsvStore::read('users') as $u) {
                    if (strtolower((string)$u['email']) === $username && ($u['status'] ?? 'active') === 'active') {
                        if (password_verify($pass, (string)$u['password_hash'])) {
                            session_regenerate_id(true);
                            $_SESSION['user'] = [
                                'id' => $u['id'],
                                'name' => $u['name'],
                                'email' => $u['email'],
                                'role' => $u['role'] ?: 'Administrator',
                            ];
                            redirect('/');
                        }
                    }
                }
                $error = 'Invalid username or password.';
            }
        }

        $base = appBase();
        $settings = appSettings();
        $company = APP_TITLE;

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<base href="' . h($base) . '"><title>Login - ' . h($company) . '</title>';
        echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
        echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">';
        echo '<link rel="stylesheet" href="assets/style.css?v=7"></head>';
        echo '<body class="login-body">';
        echo '<div class="login-shell">';

        // Left minimal branding panel
        echo '<div class="login-brand-panel login-brand-minimal">';
        echo '<div class="login-brand-center">';
        if (!empty($settings['company_logo'])) {
            echo '<img class="brand-logo login-leaf-mark" src="' . h($settings['company_logo']) . '" alt="Logo">';
        } else {
            echo '<div class="brand-mark login-leaf-mark">' . Layout::icon('leaf', 34) . '</div>';
        }
        echo '<h2>' . h($company) . '</h2>';
        echo '<span>Agriculture ERP</span>';
        echo '</div>';
        echo '<div class="login-brand-foot login-credit">';
        echo '<span>Developed by <strong>Abdul Rafay Qazi</strong></span>';
        echo '</div>';
        echo '</div>';

        // Right form panel
        echo '<div class="login-form-panel">';
        if ($mode === 'register') {
            echo '<div class="login-header"><h1>Create account</h1><p>Register a new staff account</p></div>';
            if ($error !== '') echo '<div class="toast error">' . h($error) . '</div>';
            echo '<form method="post" class="login-form" autocomplete="off">';
            echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="register">';
            echo '<label>Full Name<div class="input-icon-wrap">' . Layout::icon('users', 16) . '<input type="text" name="name" placeholder="Enter full name" required></div></label>';
            echo '<label>Username or Email<div class="input-icon-wrap">' . Layout::icon('contact', 16) . '<input type="text" name="username" placeholder="Choose a username" required></div></label>';
            echo '<label>Password<div class="input-icon-wrap">' . Layout::icon('settings', 16) . '<input type="password" name="password" id="loginPass" placeholder="Create password" minlength="4" required><button type="button" class="pass-toggle" onclick="togglePass()" aria-label="Show password">' . Layout::icon('eye', 16) . '</button></div></label>';
            echo '<button class="btn-primary login-submit" type="submit">Create Account</button>';
            echo '</form>';
            echo '<div class="login-links" style="justify-content:center"><a href="login">Back to Sign in</a></div>';
        } elseif ($mode === 'forgot') {
            echo '<div class="login-header"><h1>Reset password</h1><p>Enter your username or email to request a reset</p></div>';
            if ($success !== '') echo '<div class="toast">' . h($success) . '</div>';
            echo '<form method="post" class="login-form">';
            echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="forgot">';
            echo '<label>Username or Email<div class="input-icon-wrap">' . Layout::icon('contact', 16) . '<input type="text" name="username" placeholder="Enter your username" required></div></label>';
            echo '<button class="btn-primary login-submit" type="submit">Request Reset</button>';
            echo '</form>';
            echo '<div class="login-links" style="justify-content:center"><a href="login">Back to Sign in</a></div>';
        } else {
            echo '<div class="login-header"><h1>Welcome back</h1><p>Sign in to your account to continue</p></div>';
            if ($error !== '') echo '<div class="toast error">' . h($error) . '</div>';
            echo '<form method="post" class="login-form" autocomplete="off">';
            echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="login">';
            echo '<label>Username<div class="input-icon-wrap">' . Layout::icon('contact', 16) . '<input type="text" name="username" placeholder="Enter username" required autofocus></div></label>';
            echo '<label>Password<div class="input-icon-wrap">' . Layout::icon('settings', 16) . '<input type="password" name="password" id="loginPass" placeholder="Enter password" required><button type="button" class="pass-toggle" onclick="togglePass()" aria-label="Show password">' . Layout::icon('eye', 16) . '</button></div></label>';
            echo '<button class="btn-primary login-submit" type="submit">Log in</button>';
            echo '</form>';
            echo '<div class="login-divider"><span>or</span></div>';
            echo '<div class="login-links"><a href="login?mode=forgot">Forgot password?</a><a href="login?mode=register">Create account</a></div>';
        }
        echo '</div></div>';
        echo '<script>
function togglePass() {
  var inp = document.getElementById("loginPass");
  if (inp) inp.type = inp.type === "password" ? "text" : "password";
}
</script>';
        echo '</body></html>';
        return true;
    }

    return false;
}
