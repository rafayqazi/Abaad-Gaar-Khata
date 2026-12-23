<?php
declare(strict_types=1);

function handleAuthRoutes(string $route): bool
{
    if ($route === '/logout') {
        $store = currentStore();
        $_SESSION = [];
        session_destroy();
        redirect('login?store=' . $store);
    }

    if ($route === '/switch-store') {
        if (!isLoggedIn()) {
            redirect('login');
        }
        $to = ($_GET['to'] ?? '') === 'cotton' ? 'cotton' : 'gana';
        $_SESSION['store'] = $to;
        CsvStore::seedDefaults();
        setFlash('Switched to ' . ($to === 'cotton' ? 'Cotton Store' : 'Ganna Store') . '.');
        redirect('/');
    }

    if ($route === '/login') {
        if (isLoggedIn()) {
            redirect('/');
        }
        $error = '';
        $success = '';
        $mode = $_GET['mode'] ?? 'login';
        if ($mode === 'register') {
            $mode = 'login';
        }
        $selectedStore = (($_POST['store'] ?? $_GET['store'] ?? 'gana') === 'cotton') ? 'cotton' : 'gana';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            verifyCsrf();
            $action = $_POST['action'] ?? 'login';
            if ($action === 'forgot') {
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
                            $_SESSION['store'] = $selectedStore;
                            CsvStore::seedDefaults();
                            redirect('/');
                        }
                    }
                }
                $error = 'Invalid username or password.';
            }
        }

        $base = appBase();
        $isCotton = $selectedStore === 'cotton';
        $company = APP_TITLE;

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<base href="' . h($base) . '"><title>Login - ' . h($company) . '</title>';
        echo '<link rel="icon" href="assets/favicon.svg">';
        echo '<link rel="stylesheet" href="assets/style.php?v=10"></head>';
        echo '<body class="login-body' . ($isCotton ? ' store-cotton' : '') . '" id="loginBody">';
        echo '<div class="login-shell">';

        // Left minimal branding panel
        echo '<div class="login-brand-panel login-brand-minimal">';
        echo '<div class="login-brand-center">';
        echo '<div class="brand-mark login-leaf-mark" id="brandIconGana" style="' . ($isCotton ? 'display:none' : '') . '">' . Layout::icon('leaf', 34) . '</div>';
        echo '<div class="brand-mark login-leaf-mark" id="brandIconCotton" style="' . ($isCotton ? '' : 'display:none') . '">' . Layout::icon('cotton', 34) . '</div>';
        echo '<h2>' . h($company) . '</h2>';
        echo '<span id="brandStoreSub">' . ($isCotton ? 'Cotton Store ERP' : 'Ganna Store ERP') . '</span>';
        echo '</div>';
        echo '<div class="login-brand-foot login-credit">';
        echo '<span>Developed by <strong>Abdul Rafay Qazi</strong></span>';
        echo '<span>WP: 03710273699 &nbsp;|&nbsp; 03000358189</span>';
        echo '</div>';
        echo '</div>';

        // Right form panel
        echo '<div class="login-form-panel">';
        echo '<div class="store-tabs" role="tablist" aria-label="Select Store">';
        echo '<button type="button" class="store-tab' . (!$isCotton ? ' active' : '') . '" id="tabGana" onclick="selectLoginStore(\'gana\')">' . Layout::icon('leaf', 16) . '<span>Ganna Store</span></button>';
        echo '<button type="button" class="store-tab' . ($isCotton ? ' active' : '') . '" id="tabCotton" onclick="selectLoginStore(\'cotton\')">' . Layout::icon('cotton', 16) . '<span>Cotton Store</span></button>';
        echo '</div>';

        if ($mode === 'forgot') {
            echo '<div class="login-header"><h1>Reset password</h1><p>Enter your username or email to request a reset</p></div>';
            if ($success !== '') echo '<div class="toast">' . h($success) . '</div>';
            echo '<form method="post" class="login-form">';
            echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="forgot"><input type="hidden" name="store" id="loginStoreInput" value="' . h($selectedStore) . '">';
            echo '<label>Username or Email<div class="input-icon-wrap">' . Layout::icon('contact', 16) . '<input type="text" name="username" placeholder="Enter your username" required></div></label>';
            echo '<button class="btn-primary login-submit" type="submit">Request Reset</button>';
            echo '</form>';
            echo '<div class="login-links" style="justify-content:center"><a href="login?store=' . h($selectedStore) . '">Back to Sign in</a></div>';
        } else {
            echo '<div class="login-header"><h1 id="loginHeading">' . ($isCotton ? 'Cotton Store Login' : 'Ganna Store Login') . '</h1><p id="loginSub">Sign in to access ' . ($isCotton ? 'Cotton (Phutti) operations' : 'Ganna (Sugarcane) operations') . '</p></div>';
            if ($error !== '') echo '<div class="toast error">' . h($error) . '</div>';
            echo '<form method="post" class="login-form" autocomplete="off">';
            echo '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '"><input type="hidden" name="action" value="login"><input type="hidden" name="store" id="loginStoreInput" value="' . h($selectedStore) . '">';
            echo '<label>Username<div class="input-icon-wrap">' . Layout::icon('contact', 16) . '<input type="text" name="username" placeholder="Enter username" required autofocus></div></label>';
            echo '<label>Password<div class="input-icon-wrap">' . Layout::icon('settings', 16) . '<input type="password" name="password" id="loginPass" placeholder="Enter password" required><button type="button" class="pass-toggle" onclick="togglePass()" aria-label="Show password">' . Layout::icon('eye', 16) . '</button></div></label>';
            echo '<button class="btn-primary login-submit" id="loginSubmitBtn" type="submit">' . ($isCotton ? 'Log in to Cotton Store' : 'Log in to Ganna Store') . '</button>';
            echo '</form>';
            echo '<div class="login-links" style="justify-content:center"><a href="login?mode=forgot&amp;store=' . h($selectedStore) . '" id="forgotLink">Forgot password?</a></div>';
        }
        echo '</div></div>';
        echo '<script>
function togglePass() {
  var inp = document.getElementById("loginPass");
  if (inp) inp.type = inp.type === "password" ? "text" : "password";
}
function selectLoginStore(store) {
  var isCotton = store === "cotton";
  var body = document.getElementById("loginBody");
  if (body) body.classList.toggle("store-cotton", isCotton);
  var inp = document.getElementById("loginStoreInput");
  if (inp) inp.value = store;
  var tg = document.getElementById("tabGana");
  var tc = document.getElementById("tabCotton");
  if (tg) tg.classList.toggle("active", !isCotton);
  if (tc) tc.classList.toggle("active", isCotton);
  var ig = document.getElementById("brandIconGana");
  var ic = document.getElementById("brandIconCotton");
  if (ig) ig.style.display = isCotton ? "none" : "";
  if (ic) ic.style.display = isCotton ? "" : "none";
  var bs = document.getElementById("brandStoreSub");
  if (bs) bs.textContent = isCotton ? "Cotton Store ERP" : "Ganna Store ERP";
  var lh = document.getElementById("loginHeading");
  if (lh) lh.textContent = isCotton ? "Cotton Store Login" : "Ganna Store Login";
  var ls = document.getElementById("loginSub");
  if (ls) ls.textContent = isCotton ? "Sign in to access Cotton (Phutti) operations" : "Sign in to access Ganna (Sugarcane) operations";
  var btn = document.getElementById("loginSubmitBtn");
  if (btn) btn.textContent = isCotton ? "Log in to Cotton Store" : "Log in to Ganna Store";
  var fl = document.getElementById("forgotLink");
  if (fl) fl.href = "login?mode=forgot&store=" + store;
}
</script>';
        echo '</body></html>';
        return true;
    }

    return false;
}
