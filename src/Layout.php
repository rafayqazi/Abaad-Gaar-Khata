<?php
declare(strict_types=1);

final class Layout
{
    public static function icon(string $name, int $size = 16): string
    {
        $paths = [
            'layout-dashboard' => '<rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/>',
            'users' => '<circle cx="9" cy="7.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3 3 0 0 1 0 6"/><path d="M18.5 14a5.5 5.5 0 0 1 3 5.5"/>',
            'shopping-cart' => '<path d="M2.5 3.5h2.4l2.2 10.6a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 1.9-1.5l1.8-6.7H6.2"/><circle cx="9.5" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/>',
            'wheat' => '<path d="M3 21 15.5 8.5"/><path d="M7 11c0-3 2-5 5-5 0 3-2 5-5 5Z"/><path d="M11 7c0-3 2-5 5-5 0 3-2 5-5 5Z"/><path d="M13 17c3 0 5-2 5-5-3 0-5 2-5 5Z"/><path d="M9 21c3 0 5-2 5-5-3 0-5 2-5 5Z"/>',
            'package' => '<path d="M12 2.5 20.5 7v10L12 21.5 3.5 17V7L12 2.5Z"/><path d="M3.5 7 12 11.5 20.5 7"/><path d="M12 11.5v10"/><path d="m7.7 4.8 8.6 4.6"/>',
            'sprout' => '<path d="M12 21V9"/><path d="M12 13c-4 0-7-2.8-7-6.5 4 0 7 2.8 7 6.5Z"/><path d="M12 10c0-3.7 3-6.5 7-6.5 0 3.7-3 6.5-7 6.5Z"/><path d="M7 21h10"/>',
            'truck' => '<rect x="2" y="5.5" width="12.5" height="10.5" rx="2"/><path d="M14.5 9h3.6l3.4 3.6V16h-7"/><circle cx="6.5" cy="17.5" r="2"/><circle cx="17.5" cy="17.5" r="2"/>',
            'contact' => '<rect x="3.5" y="3.5" width="17" height="17" rx="3"/><circle cx="12" cy="10" r="3"/><path d="M7 18.2a5 5 0 0 1 10 0"/>',
            'shopping-bag' => '<path d="M5 7.5h14l-1.2 12a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8L5 7.5Z"/><path d="M8.5 7.5a3.5 3.5 0 1 1 7 0"/>',
            'leaf' => '<path d="M5 19c0-7.5 5.5-14 14-14 0 8.5-6.5 14-14 14Z"/><path d="M5 19c2.5-3.5 6-7 10.5-9.5"/>',
            'briefcase' => '<rect x="3" y="7" width="18" height="13" rx="2.5"/><path d="M8.5 7V5.2A1.7 1.7 0 0 1 10.2 3.5h3.6a1.7 1.7 0 0 1 1.7 1.7V7"/><path d="M3 12.5h18"/>',
            'arrow-left-right' => '<path d="M4 8h15l-3.5-3.5"/><path d="M20 16H5l3.5 3.5"/>',
            'building2' => '<path d="M4 21h16"/><rect x="6" y="4" width="12" height="17" rx="1.5"/><path d="M10 8h.01M14 8h.01M10 12h.01M14 12h.01M10 16h4v5h-4z"/>',
            'wallet' => '<rect x="2.5" y="6" width="19" height="13.5" rx="2.5"/><path d="M2.5 10h19"/><path d="M16.5 14.5h2"/>',
            'receipt' => '<path d="M5 3.5h14v17l-2.3-1.5-2.3 1.5L12 19l-2.4 1.5-2.3-1.5L5 20.5v-17Z"/><path d="M8.5 8.5h7M8.5 12h7M8.5 15.5h4"/>',
            'file-text' => '<path d="M6 2.5h8l5 5v14a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1v-18a1 1 0 0 1 1-1Z"/><path d="M14 2.5v5h5"/><path d="M8.5 12.5h7M8.5 16h5"/>',
            'trash2' => '<path d="M3.5 6.5h17"/><path d="M8.5 6.5V4.8A1.3 1.3 0 0 1 9.8 3.5h4.4a1.3 1.3 0 0 1 1.3 1.3v1.7"/><path d="M6.5 6.5 7.4 19a2 2 0 0 0 2 1.8h5.2a2 2 0 0 0 2-1.8l.9-12.5"/><path d="M10 11v5.5M14 11v5.5"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.6 1.6 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.6 1.6 0 0 0-1.8-.3 1.6 1.6 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.6 1.6 0 0 0-1-1.5 1.6 1.6 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.6 1.6 0 0 0 .3-1.8 1.6 1.6 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.6 1.6 0 0 0 1.5-1 1.6 1.6 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.6 1.6 0 0 0 1.8.3H9a1.6 1.6 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.6 1.6 0 0 0 1 1.5 1.6 1.6 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.6 1.6 0 0 0-.3 1.8V9a1.6 1.6 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.6 1.6 0 0 0-1.5 1Z"/>',
            'log-out' => '<path d="M9.5 20.5h-4a2 2 0 0 1-2-2v-13a2 2 0 0 1 2-2h4"/><path d="m16 17 4.5-5L16 7"/><path d="M20.5 12H9.5"/>',
            'menu' => '<path d="M4 7h16"/><path d="M4 12h11"/><path d="M4 17h16"/>',
            'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.8-3.8"/>',
            'bell' => '<path d="M6.5 9.5a5.5 5.5 0 1 1 11 0c0 5.5 2.5 7 2.5 7h-16s2.5-1.5 2.5-7Z"/><path d="M10 19.5a2.2 2.2 0 0 0 4 0"/>',
            'plus' => '<path d="M12 5v14"/><path d="M5 12h14"/>',
            'x' => '<path d="M6.5 6.5 17.5 17.5"/><path d="M17.5 6.5 6.5 17.5"/>',
            'trending-up' => '<path d="M3 16.5 9.2 10.3l4.2 4.2L21 7"/><path d="M15.5 7H21v5.5"/>',
            'trending-down' => '<path d="M3 7.5 9.2 13.7l4.2-4.2L21 17"/><path d="M15.5 17H21v-5.5"/>',
            'arrow-down-left' => '<path d="M17.5 6.5 6.5 17.5"/><path d="M15.5 17.5h-9v-9"/>',
            'arrow-up-right' => '<path d="M6.5 17.5 17.5 6.5"/><path d="M8.5 6.5h9v9"/>',
            'dollar-sign' => '<path d="M12 3v18"/><path d="M16.5 7.5c0-1.9-2-3.2-4.5-3.2s-4.5 1.3-4.5 3.2 1.8 2.8 4.5 3.4 4.5 1.5 4.5 3.6-2 3.2-4.5 3.2-4.5-1.3-4.5-3.2"/>',
            'edit' => '<path d="M12 20h8"/><path d="M16.5 4.2a2.1 2.1 0 0 1 3 3L8.3 18.4 4 19.5l1.1-4.3L16.5 4.2Z"/>',
            'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/>',
            'printer' => '<path d="M7 9V3.5h10V9"/><rect x="3.5" y="9" width="17" height="8" rx="2"/><rect x="7" y="14" width="10" height="6.5" rx="1"/>',
            'rotate-ccw' => '<path d="M3.5 12a8.5 8.5 0 1 0 2.7-6.2L3.5 8.5"/><path d="M3.5 3.5v5h5"/>',
            'panel-left-close' => '<rect x="3" y="3.5" width="18" height="17" rx="2.5"/><path d="M9 3.5v17"/><path d="m16 14.5-2.5-2.5L16 9.5"/>',
            'chevron-down' => '<path d="m6.5 9.5 5.5 5.5 5.5-5.5"/>',
            'database' => '<ellipse cx="12" cy="5.5" rx="8.5" ry="3"/><path d="M3.5 5.5v13c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3v-13"/><path d="M3.5 12c0 1.7 3.8 3 8.5 3s8.5-1.3 8.5-3"/>',
            'cotton' => '<circle cx="12" cy="9.5" r="3.8"/><circle cx="8" cy="13.5" r="3.5"/><circle cx="16" cy="13.5" r="3.5"/><path d="M12 17v4"/><path d="M9 19.5c1.5 0 2.5-.8 3-2.5.5 1.7 1.5 2.5 3 2.5"/>',
        ];
        $d = $paths[$name] ?? '<circle cx="12" cy="12" r="4"/>';
        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="app-icon">' . $d . '</svg>';
    }

    public static function navGroups(): array
    {
        return [
            'Overview' => [
                ['/', 'Dashboard', 'layout-dashboard'],
            ],
            'Procurement & Sales' => [
                ['/gana-purchase', storeLabel('Gana Purchase', 'Cotton Purchase'), storeLabel('wheat', 'cotton')],
                ['/gana-sale', storeLabel('Gana Mill', 'Cotton Mill'), 'shopping-bag'],
            ],
            'Master Records' => [
                // ['/farmers', 'Farmers', 'users'],
                ['/suppliers', 'Suppliers', 'contact'],
                ['/vehicles', 'Transporter', 'truck'],
            ],
            'Finance' => [
                // ['/receivable-payable', 'Receivable & Payable', 'arrow-left-right'],
                ['/expenses', 'Expenses', 'receipt'],
                ['/reports', 'Reports', 'file-text'],
            ],
            'System' => [
                ['/recycle-bin', 'Recycle Bin', 'trash2'],
                ['/backup', 'Backup & Restore', 'database'],
                ['/settings', 'Settings', 'settings'],
            ],
        ];
    }

    public static function start(string $title, string $active = ''): void
    {
        $base = appBase();
        $settings = appSettings();
        $user = currentUser();
        $companyName = $settings['company_name'] ?: APP_TITLE;
        $phone = $settings['phone'] ?: '';
        $initial = strtoupper(substr((string)($user['name'] ?? 'A'), 0, 1));
        $flash = popFlash();

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<base href="' . h($base) . '">';
        echo '<title>' . h($title) . ' - ' . h($companyName) . '</title>';
        $favicon = !empty($settings['company_logo']) ? $settings['company_logo'] : 'assets/favicon.svg';
        echo '<link rel="icon" href="' . h($favicon) . '">';
        echo '<link rel="stylesheet" href="assets/style.php?v=12">';
        echo '</head><body class="' . (isCottonStore() ? 'store-cotton' : 'store-gana') . '">';
        echo '<script>if(localStorage.getItem("sidebarCollapsed")==="1"&&window.innerWidth>900)document.body.classList.add("sidebar-collapsed");</script>';

        echo '<div class="drawer-backdrop" id="drawerBackdrop" onclick="toggleDrawer(false)"></div>';
        echo '<aside class="sidebar" id="sidebar">';
        echo '<div class="brand-wrap">';
        echo '<div class="brand">';
        if (!empty($settings['company_logo'])) {
            echo '<img class="brand-logo" src="' . h($settings['company_logo']) . '" alt="Logo">';
        } else {
            echo '<div class="brand-mark">' . self::icon(storeLabel('leaf', 'cotton'), 21) . '</div>';
        }
        echo '<div class="brand-text"><strong>' . h($companyName) . '</strong><span>' . storeLabel('Ganna Store ERP', 'Cotton Store ERP') . '</span></div>';
        echo '</div>';
        echo '<button type="button" class="sidebar-collapse-btn" onclick="toggleSidebarCollapse()" title="Toggle Sidebar">' . self::icon('menu', 18) . '</button>';
        echo '<button type="button" class="drawer-close" onclick="toggleDrawer(false)" aria-label="Close menu">' . self::icon('x', 18) . '</button>';
        echo '</div>';

        echo '<div class="sidebar-store-bar">';
        echo '<a href="switch-store?to=gana" class="sidebar-store-btn' . (!isCottonStore() ? ' active' : '') . '">' . self::icon('leaf', 14) . '<span>Ganna</span></a>';
        echo '<a href="switch-store?to=cotton" class="sidebar-store-btn' . (isCottonStore() ? ' active' : '') . '">' . self::icon('cotton', 14) . '<span>Cotton</span></a>';
        echo '</div>';

        echo '<nav class="sidebar-nav">';
        foreach (self::navGroups() as $groupLabel => $items) {
            echo '<div class="nav-group-label">' . h($groupLabel) . '</div>';
            foreach ($items as [$path, $label, $icon]) {
                $basePath = explode('?', $path, 2)[0];
                $isActive = ($active === $basePath)
                    || ($path === '/flour-inventory' && $active === '/inventory');
                $cls = $isActive ? 'nav-item active' : 'nav-item';
                $href = $path === '/' ? './' : ltrim($path, '/');
                echo '<a class="' . $cls . '" href="' . h($href) . '" title="' . h($label) . '">' . self::icon($icon, 17) . '<span>' . h($label) . '</span></a>';
            }
        }
        echo '</nav>';
        echo '<div class="sidebar-footer">';
        echo '<a class="nav-item logout-link" href="logout" title="Logout">' . self::icon('log-out', 17) . '<span>Logout</span></a>';
        echo '</div>';
        echo '</aside>';

        echo '<div class="app">';
        echo '<header class="topbar">';
        echo '<button type="button" class="menu-btn" onclick="toggleDrawer(true)" aria-label="Open menu">' . self::icon('menu', 20) . '</button>';
        echo '<div class="top-search">' . self::icon('search', 16) . '<input type="search" id="globalSearchInput" placeholder="Search current page..." oninput="filterCurrentPage(this.value)"><kbd class="search-kbd">/</kbd></div>';
        echo '<div class="top-actions">';
        echo '<div class="store-switcher" title="Switch Store">';
        echo '<a href="switch-store?to=gana" class="store-switch-pill' . (!isCottonStore() ? ' active' : '') . '">' . self::icon('leaf', 13) . '<span>Ganna</span></a>';
        echo '<a href="switch-store?to=cotton" class="store-switch-pill' . (isCottonStore() ? ' active' : '') . '">' . self::icon('cotton', 13) . '<span>Cotton</span></a>';
        echo '</div>';
        echo '<span class="top-meta hide-sm">' . h(date('D, d M Y')) . '</span>';
        if ($phone !== '') {
            echo '<span class="top-meta hide-md">' . h($phone) . '</span>';
        }
        echo '<a href="receivable-payable" class="icon-btn" title="Receivable & Payable">' . self::icon('bell', 18) . '</a>';
        echo '<div class="user-pill"><div class="user-avatar">' . h($initial) . '</div><div class="user-info hide-sm"><strong>' . h($user['name'] ?? 'Admin') . '</strong><span>' . h($user['role'] ?? 'Administrator') . '</span></div></div>';
        echo '</div></header>';

        echo '<main class="main-content">';
        if ($active !== '/reports') {
            $companyAddress = trim((string)($settings['address'] ?? ''));
            $companyLogo = trim((string)($settings['company_logo'] ?? ''));
            echo '<div class="app-print-header">';
            if ($companyLogo !== '') {
                echo '<img class="app-print-logo" src="' . h($companyLogo) . '" alt="">';
            }
            echo '<div class="app-print-brand-text"><strong>' . h($companyName) . '</strong><span>' . h(storeLabel('Ganna Store ERP', 'Cotton Store ERP')) . '</span>';
            $printContact = array_filter([$companyAddress, $phone], fn($value) => $value !== '');
            if (!empty($printContact)) {
                echo '<small>' . h(implode(' · ', $printContact)) . '</small>';
            }
            echo '</div></div>';
        }
        echo '<div class="toast-stack" id="toastStack"></div>';
        if ($flash) {
            $type = $flash['type'] === 'error' ? 'error' : 'success';
            echo '<script>document.addEventListener("DOMContentLoaded",function(){showToast(' . json_encode($flash['msg'], JSON_UNESCAPED_UNICODE) . ',' . json_encode($type) . ');});</script>';
        }
    }

    public static function printFooter(): string
    {
        $settings = appSettings();
        $companyName = trim((string)($settings['company_name'] ?? '')) ?: APP_TITLE;
        $businessDetails = array_filter([
            trim((string)($settings['address'] ?? '')),
            trim((string)($settings['phone'] ?? '')),
        ]);

        return '<footer class="print-footer">'
            . '<div class="print-footer-line"></div>'
            . '<div><strong>' . h($companyName) . '</strong> · ' . h(storeLabel('Ganna Store ERP', 'Cotton Store ERP')) . '</div>'
            . (!empty($businessDetails) ? '<div>' . h(implode(' · ', $businessDetails)) . '</div>' : '')
            . '</footer>';
    }

    public static function end(): void
    {
        $route = currentRoute();
        $mobileNav = [
            ['/', 'Dashboard', 'layout-dashboard'],
            ['/suppliers', 'Farmers', 'users'],
            ['/gana-purchase', 'Purchase', 'wheat'],
            ['/gana-sale', storeLabel('Mill', 'Mill'), 'shopping-bag'],
            ['/reports', 'Reports', 'file-text'],
        ];
        echo '</main>';
        echo '<footer class="software-footer"><span>Developed by <strong>Abdul Rafay Qazi</strong></span><span>WP: 03710273699 &nbsp;|&nbsp; 03000358189</span></footer>';
        echo '</div>';
        echo '<nav class="mobile-bottom-nav">';
        foreach ($mobileNav as [$path, $label, $icon]) {
            $href = $path === '/' ? './' : ltrim($path, '/');
            $cls = $route === $path ? 'mob-nav-item active' : 'mob-nav-item';
            echo '<a class="' . $cls . '" href="' . h($href) . '">' . self::icon($icon, 18) . '<span>' . h($label) . '</span></a>';
        }
        echo '</nav>';
        echo '<dialog class="modal confirm-modal" id="appConfirmModal">';
        echo '<div class="confirm-body">';
        echo '<div class="confirm-icon">' . self::icon('trash2', 22) . '</div>';
        echo '<h3 id="confirmModalTitle">Confirm Action</h3>';
        echo '<p id="confirmModalMsg">Are you sure you want to proceed?</p>';
        echo '<div class="confirm-actions">';
        echo '<button type="button" class="btn-muted" onclick="closeConfirmModal()">Cancel</button>';
        echo '<button type="button" class="btn-danger-solid" id="confirmModalOkBtn">Yes, Delete</button>';
        echo '</div></div></dialog>';
        echo '<script>
var _pendingConfirmForm = null;
document.addEventListener("submit", function(e) {
  var form = e.target;
  if (form && form.hasAttribute("data-confirm") && !form.dataset.confirmed) {
    e.preventDefault();
    _pendingConfirmForm = form;
    document.getElementById("confirmModalMsg").textContent = form.getAttribute("data-confirm");
    document.getElementById("appConfirmModal").showModal();
  }
});
document.getElementById("confirmModalOkBtn").addEventListener("click", function() {
  if (_pendingConfirmForm) {
    _pendingConfirmForm.dataset.confirmed = "1";
    var f = _pendingConfirmForm;
    _pendingConfirmForm = null;
    document.getElementById("appConfirmModal").close();
    f.submit();
  }
});
function closeConfirmModal() {
  _pendingConfirmForm = null;
  document.getElementById("appConfirmModal").close();
}
function showToast(msg, type) {
  var stack = document.getElementById("toastStack");
  if (!stack) return;
  var isErr = type === "error";
  var t = document.createElement("div");
  t.className = "toast-pop " + (isErr ? "error" : "success");
  t.innerHTML = \'<div class="toast-badge">\' + (isErr ? "!" : "✓") + \'</div>\' +
    \'<div class="toast-text"><strong>\' + (isErr ? "Failed" : "Success") + \'</strong><span></span></div>\' +
    \'<button type="button" class="toast-close" onclick="this.parentElement.remove()" aria-label="Close">×</button>\';
  t.querySelector("span").textContent = msg;
  stack.appendChild(t);
  setTimeout(function() {
    t.classList.add("hiding");
    setTimeout(function() { if (t.parentElement) t.remove(); }, 250);
  }, 4000);
}
document.addEventListener("keydown", function(e) {
  if (e.key === "/" && document.activeElement && !["INPUT","TEXTAREA","SELECT"].includes(document.activeElement.tagName)) {
    var gs = document.getElementById("globalSearchInput");
    if (gs) { e.preventDefault(); gs.focus(); }
    return;
  }
  if (e.key === "Escape") {
    var openDialogs = document.querySelectorAll("dialog[open]");
    openDialogs.forEach(function(d) {
      if (typeof d.close === "function") d.close();
      d.removeAttribute("open");
    });
    _pendingConfirmForm = null;
    toggleDrawer(false);
  }
});
function toggleDrawer(open) {
  document.getElementById("sidebar").classList.toggle("open", open);
  document.getElementById("drawerBackdrop").classList.toggle("open", open);
}
function toggleSidebarCollapse() {
  var collapsed = document.body.classList.toggle("sidebar-collapsed");
  localStorage.setItem("sidebarCollapsed", collapsed ? "1" : "0");
}
function toggleDashSection(key) {
  var sec = document.getElementById("dashSec_" + key);
  if (!sec) return;
  var closed = sec.classList.toggle("collapsed");
  localStorage.setItem("dash_" + key, closed ? "1" : "0");
}
function filterCurrentPage(q) {
  q = (q || "").toLowerCase().trim();
  document.querySelectorAll("[data-search-item]").forEach(function(el) {
    var txt = (el.getAttribute("data-search-text") || el.textContent || "").toLowerCase();
    el.style.display = txt.indexOf(q) !== -1 ? "" : "none";
  });
}
function openModal(id) {
  var d = document.getElementById(id);
  if (d && typeof d.showModal === "function") d.showModal();
}
function closeModal(btn) {
  var d = btn.closest("dialog");
  if (d) d.close();
}
</script>';
        echo '</body></html>';
    }

    public static function pageHeader(string $title, string $subtitle = '', string $rightHtml = ''): string
    {
        return '<div class="page-heading"><div><h1>' . h($title) . '</h1>'
            . ($subtitle !== '' ? '<p>' . h($subtitle) . '</p>' : '')
            . '</div>' . ($rightHtml !== '' ? '<div class="page-actions">' . $rightHtml . '</div>' : '') . '</div>';
    }

    public static function periodBar(string $basePath, array $range): string
    {
        $periods = [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'week' => 'This Week',
            'month' => 'This Month',
            'all' => 'All',
        ];
        $hrefBase = $basePath === '/' ? './' : ltrim($basePath, '/');
        $html = '<form method="get" action="' . h($hrefBase) . '" class="period-bar">';
        foreach ($_GET as $k => $v) {
            if (!in_array($k, ['period', 'from', 'to'], true) && is_string($v)) {
                $html .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
            }
        }
        $html .= '<div class="period-pills">';
        foreach ($periods as $key => $label) {
            $cls = ($range['period'] === $key) ? 'pill active' : 'pill';
            $html .= '<button type="submit" name="period" value="' . h($key) . '" class="' . $cls . '">' . h($label) . '</button>';
        }
        $html .= '</div>';
        $html .= '<div class="period-dates">';
        $html .= '<input type="date" name="from" value="' . h($range['period'] === 'custom' ? $range['from'] : '') . '" title="From date">';
        $html .= '<input type="date" name="to" value="' . h($range['period'] === 'custom' ? $range['to'] : '') . '" title="To date">';
        $html .= '<button type="submit" class="btn-muted">Filter</button>';
        $html .= '<a href="' . h($hrefBase) . '" class="btn-muted">Clear</a>';
        $html .= '</div></form>';
        return $html;
    }
}
