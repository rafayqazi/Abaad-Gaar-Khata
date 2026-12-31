<?php
header('Content-Type: text/css; charset=utf-8');
header('X-Content-Type-Options: nosniff');
?>
/* ===== Original Brand Palette (Preserved) ===== */
:root {
  --canvas: #FDFBF7;
  --text: #14291F;
  --muted: #5A7267;
  --primary: #0A4D2E;
  --primary-dark: #063019;
  --gold: #E6C760;
  --gold-dim: rgba(230, 199, 96, 0.68);
  --gold-wash: rgba(212, 175, 55, 0.18);
  --emerald: #059669;
  --emerald-dark: #047857;
  --surface: #FFFFFF;
  --muted-surface: #F6F3EE;
  --border: #D9E8E1;
  --danger: #EF4444;
  --shadow-sm: 0 1px 2px rgba(10, 77, 46, 0.04), 0 1px 3px rgba(10, 77, 46, 0.05);
  --shadow: 0 1px 3px rgba(10, 77, 46, 0.04), 0 10px 28px rgba(10, 77, 46, 0.06);
  --shadow-lg: 0 22px 54px rgba(6, 48, 25, 0.16);
  --radius: 14px;
  --radius-sm: 10px;
  --font-display: 'Plus Jakarta Sans', Inter, ui-sans-serif, system-ui, sans-serif;
  --font-body: Inter, ui-sans-serif, system-ui, -apple-system, sans-serif;
}

/* ===== Cotton Store Theme (Cotton Cream + Textile Charcoal + Harvest Amber) ===== */
body.store-cotton {
  --canvas: #FAF8F4;
  --text: #1F242D;
  --muted: #5F6877;
  --primary: #232B3A;
  --primary-dark: #151A24;
  --gold: #F0C665;
  --gold-dim: rgba(240, 198, 101, 0.72);
  --gold-wash: rgba(240, 198, 101, 0.16);
  --emerald: #C27803;
  --emerald-dark: #9A5B02;
  --surface: #FFFFFF;
  --muted-surface: #F3EFE7;
  --border: #E4DDD0;
  --shadow-sm: 0 1px 2px rgba(31, 36, 45, 0.04), 0 1px 3px rgba(31, 36, 45, 0.05);
  --shadow: 0 1px 3px rgba(31, 36, 45, 0.04), 0 10px 28px rgba(31, 36, 45, 0.07);
  --shadow-lg: 0 22px 54px rgba(21, 26, 36, 0.2);
  background-image: radial-gradient(rgba(35, 43, 58, 0.05) 1px, transparent 1px);
}
body.store-cotton.login-body {
  background: radial-gradient(circle at 12% 18%, #F4EDE0 0%, #FAF8F4 52%, #ECEFF4 100%);
}
body.store-cotton .quick-icon,
body.store-cotton .kpi-icon {
  background: #FEF3C7;
  color: #B45309;
  border-color: rgba(194, 120, 3, 0.22);
}
body.store-cotton .quick-card:hover .quick-icon {
  background: var(--primary);
  color: var(--gold);
}
body.store-cotton .mob-nav-item.active {
  color: var(--primary);
  background: #FEF3C7;
}
body.store-cotton .btn-icon:hover {
  background: #FEF3C7;
}
body.store-cotton .table-wrap tbody tr:hover {
  background: #FCF9F2;
}

/* Store Tabs (Login) & Store Switcher (Topbar) */
.store-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  padding: 5px;
  background: var(--muted-surface);
  border: 1px solid var(--border);
  border-radius: 13px;
}
.store-tab {
  display: flex; align-items: center; justify-content: center; gap: 7px;
  border: 0; border-radius: 9px; padding: 9px 10px;
  background: transparent; color: var(--muted);
  font-family: var(--font-display); font-size: 13px; font-weight: 700;
  cursor: pointer; transition: all 0.16s ease;
}
.store-tab:hover { color: var(--text); }
.store-tab.active {
  background: var(--primary); color: #fff;
  box-shadow: 0 4px 12px rgba(10, 77, 46, 0.2);
}
body.store-cotton .store-tab.active {
  box-shadow: 0 4px 12px rgba(30, 58, 95, 0.22);
}
.store-tab.active svg { color: var(--gold); }

.store-switcher {
  display: inline-flex; align-items: center; gap: 4px;
  background: var(--muted-surface);
  border: 1px solid var(--border);
  border-radius: 999px;
  padding: 3px;
}
.store-switch-pill {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 4px 10px; border-radius: 999px;
  font-size: 11.5px; font-weight: 700; color: var(--muted);
  transition: all 0.15s ease;
}
.store-switch-pill:hover { color: var(--text); }
.store-switch-pill.active {
  background: var(--primary); color: #fff;
}
.store-switch-pill.active svg { color: var(--gold); }

.sidebar-store-bar {
  display: grid; grid-template-columns: 1fr 1fr; gap: 6px;
  margin: 10px 12px 2px; padding: 4px;
  background: rgba(0, 0, 0, 0.22);
  border: 1px solid rgba(230, 199, 96, 0.16);
  border-radius: 11px;
}
.sidebar-store-btn {
  display: flex; align-items: center; justify-content: center; gap: 6px;
  padding: 7px 8px; border-radius: 8px;
  font-size: 12px; font-weight: 700; color: var(--gold-dim);
  transition: all 0.15s ease;
}
.sidebar-store-btn:hover { color: #fff; }
.sidebar-store-btn.active {
  background: var(--gold); color: var(--primary-dark);
}
body.sidebar-collapsed .sidebar-store-bar { display: none; }

/* ===== Base ===== */
*, *::before, *::after { box-sizing: border-box; }
html, body { margin: 0; padding: 0; }
body {
  background-color: var(--canvas);
  background-image: radial-gradient(rgba(10, 77, 46, 0.055) 1px, transparent 1px);
  background-size: 22px 22px;
  color: var(--text);
  font-family: var(--font-body);
  font-size: 14.5px;
  line-height: 1.55;
  -webkit-font-smoothing: antialiased;
}
h1, h2, h3, h4, .kpi-card strong, .brand strong {
  font-family: var(--font-display);
}
a { color: inherit; text-decoration: none; }
button, input, select, textarea { font-family: inherit; font-size: 14px; }
.app-icon { flex-shrink: 0; }

/* ===== Sidebar ===== */
.sidebar {
  position: fixed;
  inset: 0 auto 0 0;
  width: 262px;
  background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
  color: #fff;
  display: flex;
  flex-direction: column;
  z-index: 40;
  border-right: 1px solid rgba(230, 199, 96, 0.14);
  box-shadow: 6px 0 32px rgba(6, 48, 25, 0.12);
  transition: width 0.22s cubic-bezier(0.4, 0, 0.2, 1), transform 0.22s ease;
}
.brand-wrap {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 20px 16px 16px;
  border-bottom: 1px solid rgba(230, 199, 96, 0.12);
  background: linear-gradient(180deg, rgba(255, 255, 255, 0.04) 0%, transparent 100%);
}
.brand { display: flex; align-items: center; gap: 11px; min-width: 0; }
.brand-mark {
  width: 40px; height: 40px; border-radius: 12px;
  background: linear-gradient(135deg, var(--gold) 0%, #D9B64E 100%);
  color: var(--primary-dark);
  display: grid; place-items: center;
  font-family: var(--font-display);
  font-weight: 800; font-size: 15px; letter-spacing: -0.02em;
  flex-shrink: 0;
  box-shadow: 0 6px 16px rgba(0, 0, 0, 0.22), inset 0 1px 0 rgba(255, 255, 255, 0.4);
}
.brand-logo {
  width: 40px; height: 40px; border-radius: 12px; object-fit: cover;
  background: #fff; border: 2px solid rgba(230, 199, 96, 0.35);
}
.brand-text strong {
  display: block; font-size: 15px; font-weight: 800; line-height: 1.2;
  color: #fff; letter-spacing: -0.01em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.brand-text span {
  display: block; font-size: 11px; color: var(--gold); font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase;
}
.drawer-close {
  display: none; background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(230, 199, 96, 0.22);
  border-radius: 10px; color: var(--gold); cursor: pointer; padding: 6px;
}

.sidebar-nav {
  flex: 1;
  overflow-y: auto;
  padding: 12px 12px 16px;
  display: flex;
  flex-direction: column;
  gap: 2px;
  scrollbar-width: thin;
  scrollbar-color: rgba(230, 199, 96, 0.26) transparent;
}
.sidebar-nav::-webkit-scrollbar { width: 5px; }
.sidebar-nav::-webkit-scrollbar-button { display: none; height: 0; width: 0; }
.sidebar-nav::-webkit-scrollbar-track { background: transparent; }
.sidebar-nav::-webkit-scrollbar-thumb { background: rgba(230, 199, 96, 0.24); border-radius: 999px; }
.sidebar-nav::-webkit-scrollbar-thumb:hover { background: rgba(230, 199, 96, 0.48); }

.nav-group-label {
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.1em;
  color: rgba(230, 199, 96, 0.46);
  padding: 14px 12px 5px;
}
.nav-item {
  position: relative;
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 9px 12px;
  border-radius: 11px;
  font-size: 13.5px;
  font-weight: 500;
  color: var(--gold-dim);
  transition: background 0.16s ease, color 0.16s ease, transform 0.16s ease;
}
.nav-item:hover {
  color: #fff;
  background: rgba(255, 255, 255, 0.07);
  transform: translateX(2px);
}
.nav-item.active {
  background: linear-gradient(90deg, rgba(230, 199, 96, 0.22) 0%, rgba(212, 175, 55, 0.08) 100%);
  color: #fff;
  font-weight: 600;
  box-shadow: inset 0 0 0 1px rgba(230, 199, 96, 0.22);
}
.nav-item.active::before {
  content: "";
  position: absolute;
  left: 0; top: 8px; bottom: 8px;
  width: 3px; border-radius: 0 3px 3px 0;
  background: var(--gold);
}
.nav-item.active svg { color: var(--gold); }
.sidebar-footer {
  padding: 12px;
  border-top: 1px solid rgba(230, 199, 96, 0.12);
}
.logout-link:hover { color: #FCA5A5; background: rgba(239, 68, 68, 0.16); transform: none; }
.software-footer {
  display: flex;
  justify-content: center;
  align-items: center;
  flex-wrap: wrap;
  gap: 4px 16px;
  padding: 8px 16px;
  border-top: 1px solid var(--border);
  color: var(--muted);
  background: rgba(255, 255, 255, 0.72);
  text-align: center;
  font-size: 10px;
  line-height: 1.3;
}
.software-footer strong { color: var(--text); font-weight: 700; }
.drawer-backdrop {
  display: none; position: fixed; inset: 0; background: rgba(6, 48, 25, 0.5); backdrop-filter: blur(2px); z-index: 35;
}

/* Sidebar Collapse Button */
.sidebar-collapse-btn {
  border: 1px solid rgba(230, 199, 96, 0.26);
  background: rgba(255, 255, 255, 0.06);
  color: var(--gold);
  border-radius: 10px;
  width: 34px; height: 34px;
  display: grid; place-items: center;
  cursor: pointer; flex-shrink: 0;
  transition: background 0.15s, border-color 0.15s;
}
.sidebar-collapse-btn:hover { background: rgba(230, 199, 96, 0.18); border-color: var(--gold); }

/* Collapsed Sidebar (Desktop) */
body.sidebar-collapsed .sidebar { width: 78px; }
body.sidebar-collapsed .app { margin-left: 78px; }
body.sidebar-collapsed .brand,
body.sidebar-collapsed .brand-text,
body.sidebar-collapsed .nav-group-label,
body.sidebar-collapsed .nav-item span { display: none; }
body.sidebar-collapsed .brand-wrap { justify-content: center; padding: 18px 8px 14px; }
body.sidebar-collapsed .nav-item { justify-content: center; padding: 10px; }
body.sidebar-collapsed .nav-item:hover { transform: none; }

/* ===== Main Shell & Topbar ===== */
.app {
  margin-left: 262px;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  transition: margin-left 0.22s cubic-bezier(0.4, 0, 0.2, 1);
}
.topbar {
  position: sticky; top: 0; z-index: 20;
  background: rgba(255, 255, 255, 0.86);
  backdrop-filter: blur(16px);
  -webkit-backdrop-filter: blur(16px);
  border-bottom: 1px solid var(--border);
  padding: 11px 28px;
  display: flex; align-items: center; gap: 14px;
  box-shadow: 0 2px 14px rgba(10, 77, 46, 0.04);
}
.menu-btn {
  display: none; border: 1px solid var(--border); background: #fff; color: var(--primary);
  border-radius: 10px; padding: 7px 9px; cursor: pointer;
}
.top-search {
  display: flex; align-items: center; gap: 9px;
  background: var(--muted-surface);
  border: 1px solid transparent;
  border-radius: 11px;
  padding: 7px 10px 7px 12px;
  width: min(350px, 46vw);
  color: var(--muted);
  transition: background 0.15s, border-color 0.15s, box-shadow 0.15s;
}
.top-search:focus-within {
  background: #fff;
  border-color: var(--emerald);
  box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
}
.top-search input {
  border: 0; background: transparent; outline: none; width: 100%; color: var(--text); font-size: 13.5px;
}
.search-kbd {
  font-family: var(--font-body);
  font-size: 11px; font-weight: 700;
  color: var(--muted);
  background: #fff;
  border: 1px solid var(--border);
  border-radius: 6px;
  padding: 1px 6px;
  line-height: 1.4;
}
.top-actions { margin-left: auto; display: flex; align-items: center; gap: 12px; }
.top-meta {
  font-size: 12px; color: var(--muted); font-weight: 600;
  background: var(--muted-surface);
  padding: 5px 10px; border-radius: 999px;
  border: 1px solid rgba(10, 77, 46, 0.06);
}
.icon-btn {
  width: 38px; height: 38px; border-radius: 11px;
  background: var(--muted-surface); color: var(--primary);
  border: 1px solid rgba(10, 77, 46, 0.06);
  display: grid; place-items: center;
  transition: background 0.15s, border-color 0.15s, transform 0.15s;
}
.icon-btn:hover { background: #ECF7F1; border-color: var(--border); transform: translateY(-1px); }
.user-pill {
  display: flex; align-items: center; gap: 10px;
  padding: 4px 12px 4px 4px;
  border-radius: 999px;
  background: var(--muted-surface);
  border: 1px solid rgba(10, 77, 46, 0.07);
}
.user-avatar {
  width: 32px; height: 32px; border-radius: 999px;
  background: linear-gradient(135deg, var(--emerald), var(--primary));
  color: #fff; display: grid; place-items: center; font-weight: 800; font-size: 13px;
  box-shadow: 0 3px 8px rgba(10, 77, 46, 0.2);
}
.user-info strong { display: block; font-size: 12.5px; line-height: 1.15; font-weight: 700; }
.user-info span { display: block; font-size: 10.5px; color: var(--muted); font-weight: 500; }

.main-content { padding: 26px 28px 36px; flex: 1; max-width: 1480px; width: 100%; margin: 0 auto; }

/* ===== Page Header ===== */
.page-heading {
  display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end;
  gap: 14px; margin-bottom: 22px;
}
.page-heading h1 {
  font-size: 26px; font-weight: 800; margin: 0 0 4px;
  letter-spacing: -0.025em; color: var(--text);
}
.page-heading p { margin: 0; font-size: 13.5px; color: var(--muted); font-weight: 500; }
.page-actions { display: flex; flex-wrap: wrap; gap: 9px; align-items: center; }

/* ===== Period Bar & Toolbars ===== */
.period-bar {
  display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
  gap: 10px; margin-bottom: 22px;
  padding: 10px 12px;
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow-sm);
}
.period-pills { display: flex; flex-wrap: wrap; gap: 5px; }
.pill {
  border: 1px solid transparent; border-radius: 10px; padding: 6px 13px;
  font-size: 12.5px; font-weight: 600; cursor: pointer;
  background: var(--muted-surface); color: var(--muted);
  transition: all 0.15s ease;
}
.pill:hover { color: var(--primary); border-color: var(--border); background: #fff; }
.pill.active {
  background: var(--primary); color: #fff;
  box-shadow: 0 4px 10px rgba(10, 77, 46, 0.22);
}
.period-dates { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
.period-dates input[type="date"] {
  border: 1px solid var(--border); background: var(--canvas); border-radius: 9px;
  padding: 5px 10px; font-size: 12.5px; color: var(--text);
}

.toolbar {
  display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 16px;
}
.toolbar input[type="search"], .toolbar input[type="text"], .toolbar select {
  border: 1px solid var(--border); background: #fff; border-radius: 11px;
  padding: 9px 13px; box-shadow: var(--shadow-sm); outline: none;
  transition: border-color 0.15s, box-shadow 0.15s;
}
.toolbar input:focus, .toolbar select:focus {
  border-color: var(--emerald); box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
}
.toolbar .search-grow { flex: 1; min-width: 220px; max-width: 380px; }

/* ===== Buttons ===== */
.btn-primary, button.primary {
  display: inline-flex; align-items: center; gap: 7px;
  border: 0; border-radius: 11px; padding: 9px 16px;
  background: linear-gradient(135deg, var(--emerald) 0%, var(--primary) 100%);
  color: #fff; font-weight: 600; font-size: 13.5px; cursor: pointer;
  box-shadow: 0 6px 16px rgba(10, 77, 46, 0.2), inset 0 1px 0 rgba(255, 255, 255, 0.18);
  transition: transform 0.15s, box-shadow 0.15s, filter 0.15s;
}
.btn-primary:hover, button.primary:hover {
  transform: translateY(-1px);
  filter: brightness(1.05);
  box-shadow: 0 8px 20px rgba(10, 77, 46, 0.26);
}
.btn-muted {
  display: inline-flex; align-items: center; gap: 6px;
  border: 1px solid var(--border); border-radius: 10px; padding: 7px 13px;
  background: #fff; color: var(--text); font-weight: 600; font-size: 13px; cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
}
.btn-muted:hover { background: var(--muted-surface); border-color: var(--primary); }
.btn-danger {
  display: inline-flex; align-items: center; gap: 5px;
  border: 1px solid #FECACA; border-radius: 9px; padding: 6px 11px;
  background: #FEE2E2; color: #B91C1C; font-weight: 600; font-size: 12px; cursor: pointer;
  transition: background 0.15s;
}
.btn-danger:hover { background: #FECACA; }
.btn-danger-solid {
  display: inline-flex; align-items: center; gap: 6px;
  border: 0; border-radius: 10px; padding: 10px 15px;
  background: #DC2626; color: #fff; font-weight: 600; cursor: pointer;
}
.btn-danger-solid:hover { background: #B91C1C; }
.btn-icon {
  display: inline-flex; align-items: center; justify-content: center;
  border: 1px solid var(--border); border-radius: 9px; width: 34px; height: 34px;
  background: #fff; color: var(--muted); cursor: pointer;
  transition: all 0.15s ease;
}
.btn-icon:hover { color: var(--primary); border-color: var(--primary); background: #ECF7F1; }
.btn-icon.danger { color: var(--danger); border-color: #FECACA; }
.btn-icon.danger:hover { background: #FEF2F2; border-color: var(--danger); }

/* ===== Collapsible Dashboard Sections ===== */
.dash-section { margin-bottom: 22px; }
.dash-sec-head {
  width: 100%; display: flex; align-items: center; justify-content: space-between;
  background: transparent; border: 0; border-bottom: 1px solid var(--border);
  padding: 6px 2px 9px; margin-bottom: 14px; cursor: pointer;
  color: var(--primary); font-family: var(--font-display);
  font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em;
}
.dash-sec-head svg { color: var(--muted); transition: transform 0.2s ease; }
.dash-section.collapsed .dash-sec-head svg { transform: rotate(-90deg); }
.dash-section.collapsed .dash-sec-body { display: none; }

/* ===== Quick Action Cards ===== */
.quick-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; }
.quick-card {
  border-radius: var(--radius); padding: 16px 18px;
  background: var(--surface);
  border: 1px solid var(--border);
  box-shadow: var(--shadow-sm);
  display: flex; align-items: center; justify-content: space-between; gap: 12px;
  font-family: var(--font-display);
  font-weight: 700; font-size: 14.5px; color: var(--text);
  position: relative; overflow: hidden;
  transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}
.quick-card::after {
  content: ""; position: absolute; inset: auto 0 0 0; height: 3px;
  background: linear-gradient(90deg, var(--primary), var(--emerald), var(--gold));
  opacity: 0; transition: opacity 0.18s ease;
}
.quick-card:hover {
  transform: translateY(-3px);
  box-shadow: var(--shadow);
  border-color: var(--emerald);
}
.quick-card:hover::after { opacity: 1; }
.quick-icon {
  width: 40px; height: 40px; border-radius: 12px;
  background: #ECF7F1; color: var(--primary);
  border: 1px solid rgba(5, 150, 105, 0.16);
  display: grid; place-items: center;
  transition: background 0.18s, color 0.18s;
}
.quick-card:hover .quick-icon { background: var(--primary); color: var(--gold); }

/* ===== Bento KPI Cards ===== */
.kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 18px; }
.kpi-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 18px;
  box-shadow: var(--shadow-sm);
  display: flex; align-items: flex-start; justify-content: space-between; gap: 12px;
  position: relative; overflow: hidden;
  transition: transform 0.18s ease, box-shadow 0.18s ease;
}
.kpi-card::before {
  content: ""; position: absolute; top: 0; left: 0; right: 0; height: 3px;
  background: linear-gradient(90deg, var(--primary), var(--emerald));
  opacity: 0.7;
}
.kpi-card:hover { transform: translateY(-2px); box-shadow: var(--shadow); }
.kpi-card.clickable { cursor: pointer; }
.kpi-card.clickable:hover { border-color: var(--emerald); transform: translateY(-3px); box-shadow: var(--shadow); }
.kpi-card span {
  display: block; font-size: 11.5px; color: var(--muted);
  font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;
}
.kpi-card strong {
  display: block; font-size: 22px; font-weight: 800; margin-top: 6px;
  letter-spacing: -0.02em; font-variant-numeric: tabular-nums; color: var(--text);
}
.kpi-card small { display: block; font-size: 11.5px; color: var(--muted); margin-top: 3px; }
.kpi-icon {
  width: 42px; height: 42px; border-radius: 12px; flex-shrink: 0;
  background: #ECF7F1; color: var(--emerald);
  border: 1px solid rgba(5, 150, 105, 0.18);
  display: grid; place-items: center;
}
.kpi-icon.gold {
  background: #FEF9E7; color: #B45309; border-color: rgba(230, 199, 96, 0.55);
}
.kpi-icon.red {
  background: #FEF2F2; color: #DC2626; border-color: #FECACA;
}

/* ===== Panels & Entity Cards ===== */
.card-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-bottom: 18px; }
.data-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; }
.panel {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
  box-shadow: var(--shadow-sm);
}
.panel h3 {
  margin: 0 0 14px; font-size: 15.5px; font-weight: 800; color: var(--text);
  letter-spacing: -0.01em;
}

.entity-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 18px;
  box-shadow: var(--shadow-sm);
  display: flex; flex-direction: column; gap: 14px;
  transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
}
.entity-card:hover { transform: translateY(-2px); box-shadow: var(--shadow); border-color: rgba(5, 150, 105, 0.45); }
.entity-head { display: flex; align-items: center; gap: 12px; }
.avatar {
  width: 44px; height: 44px; border-radius: 13px; flex-shrink: 0;
  background: linear-gradient(135deg, var(--emerald) 0%, var(--primary) 100%);
  color: #fff; display: grid; place-items: center;
  font-family: var(--font-display); font-weight: 800; font-size: 17px;
  box-shadow: 0 5px 12px rgba(10, 77, 46, 0.18);
}
.entity-title { flex: 1; min-width: 0; }
.entity-title strong {
  display: block; font-size: 15px; font-weight: 700;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.entity-title span { display: block; font-size: 12px; color: var(--muted); }
.entity-stats {
  display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px;
  background: var(--canvas); border: 1px solid var(--border);
  border-radius: 11px; padding: 11px;
}
.entity-stats div span { display: block; font-size: 10.5px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; }
.entity-stats div strong { display: block; font-size: 13.5px; font-weight: 800; font-variant-numeric: tabular-nums; margin-top: 2px; }
.entity-actions {
  display: flex; justify-content: flex-end; gap: 7px;
  border-top: 1px dashed var(--border); padding-top: 11px;
}

/* ===== Modern Tables ===== */
.table-wrap {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  box-shadow: var(--shadow-sm);
  overflow-x: auto;
}
.table-wrap table { width: 100%; border-collapse: collapse; }
.table-wrap th, .table-wrap td {
  padding: 12px 15px; border-bottom: 1px solid rgba(217, 232, 225, 0.7);
  text-align: left; font-size: 13.5px;
  font-variant-numeric: tabular-nums;
}
.table-wrap th {
  background: var(--muted-surface);
  color: var(--muted); font-size: 11px; font-weight: 700;
  text-transform: uppercase; letter-spacing: 0.06em;
  white-space: nowrap;
}
.table-wrap .mill-ledger-table th, .table-wrap .mill-ledger-table td { padding: 9px 8px; }
.table-wrap .mill-ledger-table th { font-size: 10px; letter-spacing: 0.03em; }
.table-wrap .mill-ledger-table td { font-size: 12px; }
.table-wrap .gana-purchase-table .gana-purchase-parent-row td:first-child,
.table-wrap .gana-purchase-table .gana-purchase-child-row td:first-child { border-left: 3px solid #A7D5C2; }
.gana-row-relation {
  display: inline-flex; align-items: center; gap: 3px; margin-left: 7px;
  padding: 2px 6px; border-radius: 999px; font-size: 9px;
  font-weight: 800; letter-spacing: 0.04em; vertical-align: middle;
}
.gana-parent-relation { background: #E8F5EE; color: #0A4D2E; }
.gana-child-relation { background: #F1F5F9; color: #526579; }
.gana-purchase-focus-pop td { animation: gana-purchase-focus-pulse 2.8s ease-out forwards; }
@keyframes gana-purchase-focus-pulse {
  0%, 45%, 100% { background-color: #FFFFFF; }
  15%, 60% { background-color: #FDE68A; }
  30%, 75% { background-color: #FEF3C7; }
}
@media (prefers-reduced-motion: reduce) {
  .gana-purchase-focus-pop td { animation: none; background-color: #FEF3C7; }
}
.table-wrap tr:last-child td { border-bottom: 0; }
.table-wrap tbody tr { transition: background 0.12s ease; }
.table-wrap tbody tr:hover { background: #F5FAF7; }

/* ===== Status Badges with Dot ===== */
.badge {
  display: inline-flex; align-items: center; gap: 5px;
  padding: 3px 10px; border-radius: 999px;
  font-size: 11px; font-weight: 700; letter-spacing: 0.02em;
}
.badge::before { content: ""; width: 6px; height: 6px; border-radius: 999px; background: currentColor; }
.badge.green { background: #D1FAE5; color: #065F46; }
.badge.amber { background: #FEF3C7; color: #92400E; }
.badge.red { background: #FEE2E2; color: #991B1B; }
.badge.gray { background: #E5E7EB; color: #374151; }

/* ===== Modals & Forms ===== */
dialog.modal {
  border: 1px solid var(--border);
  border-radius: 18px; padding: 24px;
  width: min(560px, calc(100% - 28px));
  box-shadow: var(--shadow-lg);
  background: #fff; color: var(--text);
}
dialog.modal.wide { width: min(880px, calc(100% - 28px)); }
dialog.modal::backdrop { background: rgba(6, 48, 25, 0.5); backdrop-filter: blur(4px); }
.modal-head {
  display: flex; justify-content: space-between; align-items: center;
  margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid var(--border);
}
.modal-head h2 { margin: 0; font-size: 18px; font-weight: 800; }
.modal form { display: grid; gap: 13px; }
.modal label, .panel label {
  display: grid; gap: 5px; font-size: 12.5px; font-weight: 600; color: var(--text);
}
.modal input, .modal select, .modal textarea,
.panel input, .panel select, .panel textarea {
  border: 1.5px solid var(--border); background: #FAFDFB; border-radius: 10px;
  padding: 9px 12px; width: 100%; outline: none;
  transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
}
.modal input:focus, .modal select:focus, .modal textarea:focus,
.panel input:focus, .panel select:focus, .panel textarea:focus {
  border-color: var(--emerald); background: #fff;
  box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
}
.modal input:disabled, .modal select:disabled, .modal textarea:disabled,
.panel input:disabled, .panel select:disabled, .panel textarea:disabled,
input:disabled, select:disabled, textarea:disabled {
  background: #E5E7EB !important;
  color: #6B7280 !important;
  border-color: #D1D5DB !important;
  cursor: not-allowed !important;
  opacity: 0.85;
}
.mill-transport-btn {
  display: inline-flex; align-items: center; gap: 10px;
  padding: 7px 12px 7px 14px; border-radius: 10px;
  border: 1.5px solid var(--border); background: #FFFFFF; color: var(--text);
  font-size: 12.5px; font-weight: 700; cursor: pointer;
  transition: all 0.2s cubic-bezier(0.22, 1, 0.36, 1);
  user-select: none;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}
.mill-transport-btn:hover { border-color: #16A34A; background: #F0FDF4; }
.mill-transport-btn:active { transform: scale(0.97); }
.mill-transport-btn .mt-track {
  position: relative; width: 38px; height: 22px; border-radius: 999px;
  background: #D1D5DB; transition: background 0.22s ease; flex-shrink: 0;
}
.mill-transport-btn .mt-knob {
  position: absolute; top: 2px; left: 2px; width: 18px; height: 18px;
  border-radius: 50%; background: #FFFFFF;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.22);
  display: flex; align-items: center; justify-content: center;
  transition: transform 0.22s cubic-bezier(0.22, 1, 0.36, 1);
}
.mill-transport-btn .mt-knob svg {
  width: 11px; height: 11px; stroke: #16A34A; stroke-width: 3; fill: none;
  stroke-linecap: round; stroke-linejoin: round;
  opacity: 0; transform: scale(0.5);
  transition: opacity 0.18s ease, transform 0.2s ease;
}
.mill-transport-btn.is-active {
  background: #F0FDF4; border-color: #16A34A; color: #15803D;
  box-shadow: 0 2px 8px rgba(22, 163, 74, 0.16);
}
.mill-transport-btn.is-active .mt-track { background: #16A34A; }
.mill-transport-btn.is-active .mt-knob { transform: translateX(16px); }
.mill-transport-btn.is-active .mt-knob svg { opacity: 1; transform: scale(1); }
.form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
.form-grid-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 11px; }
.form-actions { display: flex; justify-content: flex-end; gap: 9px; margin-top: 8px; }
.calc-summary {
  background: var(--canvas); border: 1px solid var(--border);
  border-radius: 12px; padding: 14px;
  display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px;
}
.calc-summary div span { display: block; font-size: 10.5px; color: var(--muted); font-weight: 700; text-transform: uppercase; }
.calc-summary div strong { display: block; font-size: 14.5px; font-weight: 800; color: var(--primary); font-variant-numeric: tabular-nums; margin-top: 2px; }

/* Confirm Modal */
dialog.confirm-modal { width: min(410px, calc(100% - 28px)); padding: 26px; text-align: center; }
.confirm-body { display: grid; gap: 10px; justify-items: center; }
.confirm-icon {
  width: 52px; height: 52px; border-radius: 999px;
  background: #FEE2E2; color: #DC2626;
  display: grid; place-items: center; margin-bottom: 4px;
}
.confirm-body h3 { margin: 0; font-size: 19px; font-weight: 800; color: var(--text); }
.confirm-body p { margin: 0; font-size: 14px; color: var(--muted); line-height: 1.5; }
.confirm-actions { display: flex; gap: 10px; justify-content: center; margin-top: 12px; width: 100%; }
.confirm-actions button { flex: 1; justify-content: center; padding: 10px 14px; border-radius: 10px; font-size: 14px; }

/* ===== Floating Toast Notifications ===== */
.toast-stack {
  position: fixed; top: 76px; right: 22px; z-index: 90;
  display: grid; gap: 10px; width: min(370px, calc(100vw - 32px));
  pointer-events: none;
}
.toast-pop {
  pointer-events: auto;
  display: flex; align-items: center; gap: 12px;
  background: #fff; color: var(--text);
  border: 1px solid var(--border); border-left: 4px solid var(--emerald);
  border-radius: 13px; padding: 13px 15px;
  box-shadow: 0 16px 40px rgba(6, 48, 25, 0.16);
  animation: toastIn 0.24s cubic-bezier(0.2, 0.9, 0.3, 1.1) forwards;
}
.toast-pop.error { border-left-color: var(--danger); }
.toast-pop.hiding { opacity: 0; transform: translateX(18px); transition: opacity 0.22s, transform 0.22s; }
.toast-badge {
  width: 30px; height: 30px; border-radius: 999px; flex-shrink: 0;
  background: #D1FAE5; color: #065F46;
  display: grid; place-items: center; font-weight: 800; font-size: 14px;
}
.toast-pop.error .toast-badge { background: #FEE2E2; color: #B91C1C; }
.toast-text { flex: 1; min-width: 0; }
.toast-text strong { display: block; font-size: 13px; font-weight: 700; }
.toast-text span { display: block; font-size: 12.5px; color: var(--muted); word-break: break-word; }
.toast-close {
  border: 0; background: transparent; color: var(--muted);
  font-size: 18px; line-height: 1; cursor: pointer; padding: 2px 4px;
}
.toast-close:hover { color: var(--text); }
@keyframes toastIn {
  from { opacity: 0; transform: translateY(-10px) scale(0.97); }
  to { opacity: 1; transform: translateY(0) scale(1); }
}

.toast {
  background: #ECFDF5; border-left: 4px solid var(--emerald); color: #065F46;
  padding: 12px 14px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; font-size: 13.5px;
}
.toast.error { background: #FEF2F2; border-left-color: var(--danger); color: #991B1B; }
.empty-state {
  padding: 44px 20px; text-align: center; color: var(--muted); font-weight: 500;
  background: var(--surface); border-radius: var(--radius); border: 1.5px dashed var(--border);
}

/* Charts */
.chart-svg { width: 100%; height: 220px; display: block; }

/* ===== Login (Same Palette, Refined UI) ===== */
.login-body {
  min-height: 100vh; display: grid; place-items: center;
  background: radial-gradient(circle at 12% 18%, #E7F5ED 0%, #FDFBF7 52%, #F6EFE0 100%);
  padding: 20px;
}
.login-shell {
  width: min(900px, 100%);
  display: grid; grid-template-columns: 1.08fr 1fr;
  background: #fff; border-radius: 22px; overflow: hidden;
  box-shadow: var(--shadow-lg);
  border: 1px solid rgba(10, 77, 46, 0.12);
}
.login-brand-panel {
  background:
    radial-gradient(circle at 85% 15%, rgba(230, 199, 96, 0.14) 0%, transparent 45%),
    linear-gradient(155deg, var(--primary) 0%, var(--primary-dark) 100%);
  color: #fff; padding: 38px 34px;
  display: flex; flex-direction: column; justify-content: space-between; gap: 28px;
}
.login-brand-top { display: flex; align-items: center; gap: 13px; }
.login-brand-top h2 { margin: 0; font-size: 20px; font-weight: 800; color: #fff; }
.login-brand-top span { font-size: 11.5px; color: var(--gold); font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; }
.login-brand-copy h3 { margin: 0 0 10px; font-size: 24px; font-weight: 800; line-height: 1.25; color: #fff; letter-spacing: -0.02em; }
.login-brand-copy p { margin: 0 0 20px; font-size: 13.5px; color: rgba(255, 255, 255, 0.8); line-height: 1.65; }
.login-features { list-style: none; margin: 0; padding: 0; display: grid; gap: 11px; }
.login-features li {
  display: flex; align-items: center; gap: 11px; font-size: 13px; color: rgba(255, 255, 255, 0.94);
  background: rgba(255, 255, 255, 0.06); padding: 9px 12px; border-radius: 11px;
  border: 1px solid rgba(230, 199, 96, 0.14);
}
.login-features li svg { color: var(--gold); flex-shrink: 0; }
.login-brand-minimal {
  align-items: center;
  text-align: center;
  justify-content: space-between;
  padding: 52px 34px 28px;
}
.login-brand-center {
  margin: auto 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
}
.login-leaf-mark {
  width: 72px;
  height: 72px;
  border-radius: 20px;
  margin-bottom: 4px;
}
.login-brand-center h2 {
  margin: 0;
  font-size: 28px;
  font-weight: 800;
  letter-spacing: -0.025em;
  color: #fff;
}
.login-brand-center span {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: var(--gold);
}
.login-credit {
  width: 100%;
  text-align: center;
  font-size: 12px;
  color: var(--gold-dim);
}
.login-credit strong {
  color: var(--gold);
  font-weight: 700;
}
.login-brand-foot {
  border-top: 1px solid rgba(255, 255, 255, 0.12); padding-top: 14px;
  display: flex; flex-direction: column; gap: 3px;
  font-size: 12px; color: var(--gold-dim);
}
.login-form-panel {
  padding: 42px 36px; display: flex; flex-direction: column; justify-content: center; gap: 18px;
}
.login-header h1 { margin: 0 0 4px; font-size: 26px; font-weight: 800; color: var(--text); letter-spacing: -0.02em; }
.login-header p { margin: 0; font-size: 13.5px; color: var(--muted); }
.login-form { display: grid; gap: 15px; }
.login-form label { display: grid; gap: 6px; font-size: 13px; font-weight: 600; color: var(--text); }
.input-icon-wrap {
  display: flex; align-items: center; gap: 9px;
  border: 1.5px solid var(--border); border-radius: 12px; padding: 0 13px;
  background: #FAFDFB; transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
}
.input-icon-wrap:focus-within {
  border-color: var(--emerald); background: #fff;
  box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.12);
}
.input-icon-wrap svg { color: var(--muted); flex-shrink: 0; }
.input-icon-wrap input {
  border: 0; background: transparent; outline: none; padding: 11px 0; width: 100%; font-size: 14px; color: var(--text);
}
.pass-toggle {
  border: 0; background: transparent; color: var(--muted); cursor: pointer; padding: 4px; display: grid; place-items: center;
}
.pass-toggle:hover { color: var(--primary); }
.login-submit { width: 100%; justify-content: center; padding: 12.5px; font-size: 15px; border-radius: 12px; }
.login-divider { display: flex; align-items: center; gap: 10px; color: var(--muted); font-size: 12px; }
.login-divider::before, .login-divider::after { content: ""; flex: 1; height: 1px; background: var(--border); }
.login-links { display: flex; justify-content: space-between; font-size: 13px; color: var(--emerald); font-weight: 600; }
.login-links a:hover { text-decoration: underline; }

/* ===== Mobile Bottom Nav ===== */
.mobile-bottom-nav { display: none; }

@media (max-width: 900px) {
  .sidebar { transform: translateX(-100%); width: 262px !important; }
  .sidebar.open { transform: translateX(0); }
  .drawer-backdrop.open { display: block; }
  .drawer-close { display: grid; place-items: center; }
  .app { margin-left: 0 !important; }
  .sidebar-collapse-btn { display: none; }
  .menu-btn { display: inline-grid; place-items: center; }
  .topbar { padding: 10px 16px; }
  .search-kbd { display: none; }
  .main-content { padding: 18px 16px 96px; }
  .quick-grid { grid-template-columns: repeat(2, 1fr); }
  .card-grid { grid-template-columns: 1fr; }
  .data-grid { grid-template-columns: repeat(2, 1fr); }
  .form-grid, .form-grid-3 { grid-template-columns: 1fr; }
  .hide-md { display: none; }
  .mobile-bottom-nav {
    display: flex; justify-content: space-around; align-items: center;
    position: fixed; bottom: 0; left: 0; right: 0; height: 64px; z-index: 30;
    background: rgba(255, 255, 255, 0.96); backdrop-filter: blur(14px);
    border-top: 1px solid var(--border);
    box-shadow: 0 -4px 20px rgba(10, 77, 46, 0.06);
  }
  .mob-nav-item {
    display: flex; flex-direction: column; align-items: center; gap: 3px;
    font-size: 10.5px; font-weight: 700; color: var(--muted); padding: 6px 10px; border-radius: 10px;
  }
  .mob-nav-item.active { color: var(--primary); background: #ECF7F1; }
}

@media (max-width: 760px) {
  .login-shell { grid-template-columns: 1fr; }
  .login-brand-panel { padding: 26px 22px; gap: 16px; }
  .login-brand-copy p, .login-features { display: none; }
  .login-form-panel { padding: 28px 22px; }
}

@media (max-width: 560px) {
  .quick-grid, .data-grid { grid-template-columns: 1fr; }
  .hide-sm { display: none; }
  .top-search { width: auto; flex: 1; min-width: 90px; padding: 6px 8px; }
  .top-actions { gap: 6px; }
  .store-switch-pill { padding: 4px 7px; font-size: 11px; }
  .icon-btn { width: 32px; height: 32px; }
}

/* ===== Report & PDF Sheet Styling ===== */
.report-sheet { padding: 24px; }
.report-banner {
  display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;
  padding: 18px 20px; margin-bottom: 20px;
  border-radius: 14px;
  background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
  color: #fff;
}
.report-brand { display: flex; align-items: center; gap: 14px; }
.report-logo {
  width: 46px; height: 46px; border-radius: 12px;
  background: rgba(255, 255, 255, 0.14); border: 1px solid rgba(230, 199, 96, 0.4);
  color: var(--gold); display: grid; place-items: center; flex-shrink: 0;
}
.report-brand h2 { margin: 0 0 2px; font-size: 20px; font-weight: 800; color: #fff; }
.report-brand p { margin: 0; font-size: 12.5px; color: var(--gold-dim); }
.report-meta { text-align: right; display: flex; flex-direction: column; gap: 3px; align-items: flex-end; }
.report-tag {
  display: inline-block; padding: 4px 12px; border-radius: 999px;
  background: var(--gold); color: var(--primary-dark);
  font-size: 11.5px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.05em;
}
.report-meta small { font-size: 11.5px; color: rgba(255, 255, 255, 0.85); }
.report-kpi-grid {
  display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px;
}
.report-kpi {
  background: var(--canvas); border: 1px solid var(--border);
  border-top: 3px solid var(--primary);
  border-radius: 12px; padding: 15px 16px;
}
.report-kpi-link {
  display: block; text-decoration: none; color: inherit;
  cursor: pointer; transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease;
}
.report-kpi-link:hover {
  transform: translateY(-2px);
  box-shadow: 0 8px 18px rgba(15, 76, 62, .10);
  border-color: var(--emerald);
}
.report-kpi.accent-green { border-top-color: var(--emerald); }
.report-kpi.accent-gold { border-top-color: #D97706; }
.report-kpi.accent-red { border-top-color: var(--danger); }
.rk-head {
  display: flex; justify-content: space-between; align-items: center;
  color: var(--muted); font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;
}
.report-kpi strong {
  display: block; margin-top: 8px; font-size: 21px; font-weight: 800;
  color: var(--text); font-variant-numeric: tabular-nums;
}
@media (max-width: 900px) {
  .report-kpi-grid { grid-template-columns: repeat(2, 1fr); }
  .report-meta { align-items: flex-start; text-align: left; }
}
@media (max-width: 560px) {
  .report-kpi-grid { grid-template-columns: 1fr; }
}

.print-footer { display: none; }
.app-print-header { display: none; }

@media print {
  @page { size: A4 portrait; margin: 10mm 8mm 12mm; }
  html, body { background: #fff !important; background-image: none !important; color: #1f2937 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { font-size: 11pt; }
  .sidebar, .topbar, .mobile-bottom-nav, .software-footer, .no-print, .period-bar, .toolbar, .page-actions, .toast-stack { display: none !important; }
  .app { margin-left: 0 !important; width: 100% !important; }
  .main-content { padding: 0 !important; max-width: none !important; }
  .app-print-header { display: flex !important; align-items: center; gap: 12px; margin: 0 0 12px; padding: 12px 16px; border-radius: 9px; background: linear-gradient(120deg,#084b35,#0b7655) !important; color: #fff !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .app-print-logo { max-width: 52px; max-height: 42px; object-fit: contain; padding: 3px; border-radius: 5px; background: #fff; }
  .app-print-brand-text strong { display: block; font-size: 15pt; font-weight: 800; line-height: 1.2; }
  .app-print-brand-text span,.app-print-brand-text small { display: block; margin-top: 3px; color: #e0f2e9 !important; font-size: 8pt; }
  .page-heading { align-items: center; margin: 0 0 12px !important; padding: 11px 14px !important; border: 1px solid #cfe3d8 !important; border-left: 5px solid #0a4d2e !important; border-radius: 7px !important; background: #edf7f2 !important; break-after: avoid; page-break-after: avoid; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  .page-heading h1 { color: #0A4D2E !important; font-size: 17pt !important; font-weight: 800 !important; }
  .page-heading p { margin: 2px 0 0 !important; color: #4b6358 !important; font-size: 8.5pt !important; }
  .panel, .table-wrap, .kpi-card { box-shadow: none !important; break-inside: avoid; }
  .panel { border: 1px solid #d1d5db !important; border-radius: 6px !important; margin-bottom: 8px !important; padding: 10px !important; }
  .kpi-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 6px !important; margin-bottom: 8px !important; }
  .report-sheet { border: 0 !important; padding: 0 !important; }
  .report-banner { border-radius: 10px !important; padding: 14px 16px !important; margin-bottom: 14px !important; }
  .report-kpi-grid { grid-template-columns: repeat(4, 1fr) !important; gap: 8px !important; }
  .report-kpi { break-inside: avoid; padding: 10px 12px !important; }
  .report-kpi strong { font-size: 13pt !important; }
  .kpi-card { border: 1px solid #d1d5db !important; border-radius: 5px !important; padding: 8px !important; }
  .kpi-card strong { font-size: 12pt !important; }
  .kpi-card small, .kpi-card span { font-size: 8pt !important; }
  .kpi-icon { display: none !important; }
  .table-wrap { overflow: visible !important; border: 1px solid #d1d5db !important; border-radius: 5px !important; }
  table { width: 100% !important; border-collapse: collapse !important; font-size: 8.5pt !important; }
  thead { display: table-header-group; }
  tr { break-inside: avoid; }
  th { background: #0A4D2E !important; color: #fff !important; border: 1px solid #d1d5db !important; padding: 6px 5px !important; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
  td { border: 1px solid #d1d5db !important; padding: 5px !important; }
  .badge { border: 1px solid #d1d5db !important; background: #f8fafc !important; color: #1f2937 !important; }
  .print-footer { display: block !important; margin-top: 14px; padding-top: 7px; text-align: center; color: #475569; font-size: 8.5pt; line-height: 1.45; break-inside: avoid; }
  .print-footer-line { height: 1px; background: #cbd5e1; margin-bottom: 5px; }
  .print-footer strong { color: #0A4D2E; }
}
