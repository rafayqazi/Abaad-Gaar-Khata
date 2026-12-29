---
name: abadgaar-khata-architecture
description: Complete architecture, multi-store database layout, business formulas, UI/UX conventions, and maintenance rules for Abadgaar Khata (PHP + CSV Agriculture ERP). Read before making any changes.
---

# Abadgaar Khata — Project Architecture & Rules (`SKILL.md`)

> **MANDATORY MAINTENANCE RULE FOR ALL AI AGENTS & DEVELOPERS:**
> Whenever you add, modify, or remove any route, CSV schema/column, store, calculation formula, or UI/UX rule in this repository, **you MUST update this `SKILL.md` file in the same change** so it always remains the accurate single source of truth for future agents.

---

## 1. Overview & Multi-Store Architecture

**Abadgaar Khata** (developed by Abdul Rafay Qazi) is a PHP 8+ & CSV-backed Agriculture Trading ERP supporting **two isolated stores** under a **single shared user authentication table**:

| Store Key | Store Name | Data Directory | Theme Class | Brand Color Palette |
|---|---|---|---|---|
| `gana` (default) | **Ganna Store** (Sugarcane / Wheat) | `storage/csv/` | `store-gana` | Deep Green `#0A4D2E` / `#063019`, Gold `#E6C760`, Emerald `#059669`, Canvas `#FDFBF7` |
| `cotton` | **Cotton Store** (Phutti / Lint / Seed) | `storage/csv_cotton/` | `store-cotton` | Textile Charcoal `#232B3A` / `#151A24`, Harvest Gold `#F0C665`, Amber `#C27803`, Cream `#FAF8F4` |

### Key Multi-Store Rules
1. **Shared Authentication (`users.csv`)**:
   - `CsvStore::path('users')` **always** resolves to `storage/csv/users.csv` regardless of the active store (`$_SESSION['store']`).
   - Any user created, updated, or toggled in `/settings` automatically has access to **both** Ganna Store and Cotton Store.
   - `format_database` in `/backup` formats all store tables **except** `users` so shared logins are never wiped.
2. **Store Selection & Switching**:
   - `/login` provides **Ganna Store** and **Cotton Store** tabs (`<input type="hidden" name="store">`), dynamically switching the login UI theme and setting `$_SESSION['store']` on login.
   - Logged-in users can switch stores anytime via `/switch-store?to=gana` or `/switch-store?to=cotton` in the topbar.
   - Store-aware UI labels use `storeLabel($ganaText, $cottonText)` in `src/bootstrap.php`.

---

## 2. Directory & File Structure

```text
AbadgarPortal/
├── .htaccess                  # Clean URL rewrite to index.php
├── index.php                  # Front controller, global exception handler, route dispatch
├── SKILL.md                   # This architecture & rules specification (keep updated!)
├── assets/
│   ├── favicon.svg            # App favicon
│   ├── sugarcane-logo.png     # Ganna Store logo
│   └── style.php              # Dynamic CSS serving both Ganna & Cotton themes
├── src/
│   ├── bootstrap.php          # Session, constants (KG_PER_MANN=40), store helpers, date filters, CSRF
│   ├── CsvStore.php           # Atomic flock CSV read/write, softDelete, restore, settings, seeding
│   ├── Layout.php             # Sidebar, collapsible desktop rail, mobile drawer/bottom-nav, SVG icons, modals, toasts
│   ├── Services.php           # Stock, supplier/customer/vehicle/bank ledgers, cash flow, dashboard, createPurchase, createSale
│   └── Pages/
│       ├── auth.php           # /login (with store tabs), /logout, /switch-store
│       ├── dashboard.php      # / (period filters, collapsible Quick Actions, KPIs, SVG charts)
│       ├── entities.php       # /farmers, /suppliers, /customers, /vehicles, /employees + full-page ledgers (?view=ID)
│       ├── purchases.php      # /purchases (wheat/grain purchase invoices + print view)
│       ├── pos_sales.php      # /pos-flour, /sales (POS sales + stock check + print view)
│       ├── inventory.php      # /flour-inventory, /inventory (products + movement history)
│       ├── gana.php           # /gana-purchase, /gana-sale (also serves Cotton Store with storeLabel)
│       ├── finance.php        # /receivable-payable, /bank-accounts (+ full-page ?ledger=ID), /cash-flow, /expenses
│       ├── reports.php        # /reports (8 report tabs + Print/PDF + WhatsApp share)
│       └── system.php         # /recycle-bin, /backup (ZIP backup/restore + format), /settings (company + user management)
└── storage/
    ├── csv/                   # Ganna Store CSVs + shared users.csv
    └── csv_cotton/            # Cotton Store CSVs (auto-seeded on first Cotton Store access)
```

---

## 3. Core Business Rules & Formulas

### Weight Conversion
- **Canonical unit**: Kilograms (`kg`) stored in CSVs; **1 Mann = 40 KG** (`KG_PER_MANN = 40.0`).
- All Mann ↔ KG inputs sync two-way in real time (`Mann * 40 = KG`, `KG / 40 = Mann`).

### Wheat / Flour Purchase (`/purchases` → `Services::createPurchase`)
- **Inventory**: **Gross KG** adds to `inventory_movements` (`movement_type = 'in'`).
- **Billing**: `Net KG = max(0, Gross KG - Katoti KG)`, where `Katoti KG = (Gross Mann) * katoti_per_mann`.
- `Net Payable = max(0, Net Subtotal - Mazdori - Computer Kanta - Transport Rent)`.
- `Paid Amount > 0` records a `cash_transactions` (`type = 'out'`) row.

### Gana / Cotton Composite Purchase (`/gana-purchase`)
- Supports multiple supplier rows in one composite invoice; each row can have its own `vehicle_id` (`+ Add Vehicle`), `transport_paid_by_mill` (`1`/`0`), `transport_rent_per_mann`, `transport_rent`, and `transport_rent_paid` under the invoice's `transporter_id`.
- **Per-Row Transport Rent & Transport Paid By Mill**:
  - Each row has a **Transport Paid By Mill** toggle button. When active on a row, that row's `transport_rent_per_mann`, `transport_rent`, and `transport_rent_paid` are forced to `0` and its transport inputs are disabled/greyed out; its saved transport cost stays in profit.
  - Rows where **Transport Paid By Mill** is off calculate `row_transport_rent = round((row Net KG / 40) * row_transport_rent_per_mann, 2)` and allow entering `row_transport_rent_paid` (or **Pay Transport in Full**).
  - The parent `gana_purchases` record stores the summed `transport_rent` and `transport_rent_paid` across all rows so Transporter Khata, `gana_mill_entries`, Receivable/Payable, and Cash Flow stay synchronized.
- **Transport Rent Paid (Advance)**:
  - `transport_rent_paid` records advance freight paid to the vehicle at purchase time (when not paid by Mill).
  - Inserts a `payments` row (`party_type = 'vehicle'`, `reference_type = 'gana_purchase'`, `reference_id = gp_id`) AND a `cash_transactions` (`type = 'out'`, `category = 'Vehicle / Transport Advance'`) row.
  - Editing re-syncs `gana_purchase_suppliers`, `gana_mill_entries`, `inventory_movements`, `cash_transactions`, and `payments`.
  - Deleting from `/gana-purchase` calls `Services::deleteGanaPurchaseCascade($id)`, which cascade-deletes all linked `gana_sale_allocations`, `gana_purchase_suppliers`, `gana_mill_entries` (and their `gana_mill_entry` `cash_transactions`), `inventory_movements`, `cash_transactions`, and `payments` across Supplier, Transporter, Mill, and Cash Flow accounts.

### POS Sales & Gana/Cotton Special Sale
- **POS Sale (`/pos-flour`)**: Validates available stock per product (`Services::getProductStockKg`) before creating invoice; deducts stock (`movement_type = 'out'`).
- **Gana/Cotton Sale (`/gana-sale`)**: Selects an active composite purchase, assigns a Mill/Customer per supplier row, deducts stock, and marks the purchase `Sold Out` (locking it from edit/delete).

### Cross-Module Ledgers (Full-Page Views)
- **Farmers / Suppliers** (`/suppliers?view=ID`, `/farmers?view=ID`): Opening + Wheat Purchases + Gana/Cotton Purchases + Settlements.
- **Customers / Mills** (`/customers?view=ID`): Opening + POS Sales + Gana/Cotton Mill Allocations (with proportional paid credit) + Receipts.
- **Gana/Cotton Mill & Per-Mill Ledgers (`/gana-sale`, `/gana-sale?view=MILL_ID`)**:
  - `mills.csv` stores individual Mills (e.g. Chambar Sugar Mill, Al-Noor Sugar Mill).
  - `/gana-sale` displays Mill cards (Add/Edit/Delete Mill, View Ledger) just like Transporters (`/vehicles`).
  - `/gana-purchase` has a **Mill (Destination)** (`mill_id`) selector; `syncGanaMillEntries()` links every Gana/Cotton purchase entry to that Mill's `mill_id`.
  - `/gana-sale?view=MILL_ID` opens that Mill's dedicated full-page inward/outward ledger with KPIs, deliveries table, payment receipts (`party_type = 'mill'`), and `Receive in Full` modal.
- **Vehicles / Transporters** (`/vehicles?view=ID`):
  - Two-level hierarchy: **Transporters** (`transporters.csv`, e.g. Arbaz Khan, Hassan) → multiple **Vehicles** (`vehicles.csv` with `transporter_id`, e.g. Truck, Tractor + Registration Number).
  - `/vehicles` lists Transporter parties; clicking a Transporter opens their full-page Khata where you can add/edit/delete their vehicles, view all trips across all their vehicles, and record payments (`pay_transporter`).
  - Both `/purchases` and `/gana-purchase` use a **Transporter → Vehicle** cascading dropdown so selecting a Transporter filters the Vehicle list to only that Transporter's vehicles, and all trips/rents/advances roll up into that Transporter's unified Khata.
  - Included in `/receivable-payable` (`Transporter / Transport Payables`) and Dashboard `Payable`.
- **Employees** (`/employees?view=ID`): Salary payment history + `Pay Salary` (records into `expenses` + `payments`).
- **Bank Accounts** (`/bank-accounts?ledger=ID`): Opening + Bank Deposits - Withdrawals - Bank Expenses.

---

## 4. CSV Integrity, Security & UI/UX Conventions

1. **Atomic CSV Writes**: `CsvStore::write()` writes to a `.tmp` file with `flock(LOCK_EX)` and atomically `rename()`s over the target. Never concatenate CSV strings manually; always use `fgetcsv`/`fputcsv`.
2. **Soft Delete, Recycle Bin & Delete Protection (`Services::canDelete`)**:
   - Deleting records calls `CsvStore::softDelete()`, storing the original JSON in `deleted_records.csv` for restore or purge.
   - **Gana Purchase Single-Source-of-Truth Protection**: Entries created by `/gana-purchase` (which flow into Supplier, Transporter, and Mill ledgers) **cannot be edited or deleted** from Supplier, Transporter, or Mill ledgers — they can only be edited/deleted from `/gana-purchase` itself. Standalone ledger payments/settlements remain editable and deletable in their respective ledgers.
   - **Balance-Based Delete Protection (`Services::canDelete`)**: Deletion is blocked with an error toast **only when pending baqaya jaat / non-zero balance or active obligation exists**; if everything is settled (`Balance = Rs. 0` / `Stock = 0`), deletion is allowed:
     - **Transporters / Vehicles / Farmers / Suppliers / Customers / Bank Accounts**: Blocked if `abs(balance) > 0.01`. Allowed when `balance === 0`.
     - **Products**: Blocked if `abs(stock) > 0.01`. Allowed when `stock === 0`.
     - **Purchase / Sale Invoices**: Blocked if `remaining_amount > 0.01` or (for purchases) stock is already sold.
     - **Gana / Cotton Purchases**: Deleting from `/gana-purchase` uses `Services::deleteGanaPurchaseCascade($id)` to cascade-delete all linked entries across Supplier, Mill, Transporter, Inventory, Cash Flow, and Payments.
3. **Security**: All `POST` forms require `verifyCsrf()`, all outputs use `h()`, passwords use `password_hash()`/`password_verify()`, and unauthorized routes redirect to `/login`.
4. **UI/UX Rules**:
   - **No native browser `confirm()` or `alert()`**: Use `data-confirm="..."` on forms (handled by `#appConfirmModal`) and `showToast(msg, type)` for notifications.
   - **Global `ESC` key**: Closes any open `<dialog>` modal and mobile drawer.
   - **Dedicated full-page ledgers**: Party, vehicle, employee, and bank ledgers render as full pages (never popups).
   - **PHP 8.0+ compatibility**: Avoid `never` return type; keep `redirect(string $path): void`.

---

## 5. Verification Checklist After Any Change
1. Run `php -l` on all `*.php` files (`index.php`, `assets/style.php`, `src/**/*.php`).
2. Verify multi-store isolation (`storage/csv/` vs `storage/csv_cotton/`) and shared `users.csv`.
3. Update this `SKILL.md` with any new routes, schemas, formulas, or rules.
