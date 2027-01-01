---
name: abadgaar-khata-project
description: Project-specific architecture and implementation guide for Abadgaar Khata. Use when analyzing or changing this PHP/CSV ERP repository so that the existing routing, CSV storage, layout, business rules, and deployment patterns are followed without scanning the entire project.
---

# Abadgaar Khata - Project Guide

## 1. Project purpose

Abadgaar Khata is a single-server PHP agriculture ERP for purchasing, inventory, sales, finance, entities, reporting, and system operations. It is a small modular monolith: `index.php` loads modules and routes requests; page modules render complete HTML; CSV files are the persistence layer.

Default use assumptions:

- Currency: Pakistani rupee, normally shown through `money()`.
- Weight unit: 1 mann = 40 kg (`KG_PER_MANN`).
- Runtime: PHP with Apache/XAMPP-style routing.
- Persistence: `storage/csv/*.csv`, not a SQL database.
- Deployment: GitHub Actions FTP workflow.
- Do not assume or add frameworks unless explicitly requested.

## 2. Start here

For most changes, read only the files listed below; do not scan unrelated modules.

| Task | Primary files |
|---|---|
| Application bootstrap/routes | `index.php`, `src/bootstrap.php`, `.htaccess` |
| Shared layout/navigation/assets | `src/Layout.php`, `assets/style.php` |
| Authentication/CSRF/session | `src/Pages/auth.php`, `src/bootstrap.php` |
| CSV schema/read/write/locking/deletion | `src/CsvStore.php` |
| Shared calculations/stock/report helpers | `src/Services.php` |
| Dashboard | `src/Pages/dashboard.php` |
| Farmers/suppliers/customers/vehicles/employees/products | `src/Pages/entities.php` |
| Wheat/POS purchases and sales | `src/Services.php` |
| Flour and inventory | `src/Pages/inventory.php` |
| Gana purchase/sale/inventory | `src/Pages/gana.php` |
| Finance | `src/Pages/finance.php` |
| Reports | `src/Pages/reports.php` |
| Recycle bin/backup/settings | `src/Pages/system.php` |

### Backup page format/reset behavior

The `/backup` page may offer a destructive **Format Software Database** action. It must:

- be restricted to the signed-in Administrator;
- require the login password to be verified with `password_verify()` against the stored user hash;
- require an explicit `FORMAT` confirmation;
- call `verifyCsrf()` through the shared POST flow;
- wipe all CSV tables and preserve the currently signed-in account as the login account;
- show a strong confirmation warning because the action permanently removes application records.

Do not change this flow to a password-only or browser-confirmation-only check. The server must independently validate CSRF, administrator role, typed confirmation, and password.

## 3. Request lifecycle

1. Apache rewrite sends non-file/non-directory requests to `index.php` (`.htaccess`).
2. `index.php` bootstraps the application and includes shared layout and all route modules.
3. `handleAuthRoutes(currentRoute())` runs before the login gate.
4. Unauthenticated requests are redirected to `/login`.
5. Dashboard and module handlers receive the normalized route and return `true` when handled.
6. Unknown routes render a 404 page.

`src/bootstrap.php`:

- starts the PHP session;
- defines `BASE_DIR`, `STORAGE_DIR`, `KG_PER_MANN`, and shared constants;
- loads `CsvStore` and `Services`;
- seeds default CSV data;
- provides `appBase()`, `currentRoute()`, `redirect()`, `h()`, `money()`, `csrfToken()`, `verifyCsrf()`, and login/user helpers.

Important: route matching is based on `REQUEST_URI` after removing `SCRIPT_NAME`'s directory. Preserve subdirectory deployment behavior; do not hard-code absolute production domain paths.

## 4. Page and route map

| Route(s) | Handler/file | Purpose |
|---|---|---|
| `/login`, `/logout` | `auth.php` | login, logout, forgot/reset placeholder |
| `/` | `dashboard.php` | dashboard KPIs and charts |
| `/farmers`, `/suppliers` | `entities.php` | party records; suppliers table with `party_type` |
| `/customers` | `entities.php` | customer records |
| `/vehicles` | `entities.php` | vehicle records |
| `/employees` | `entities.php` | employee records |
| `/products` | `entities.php` | product records |
| `/purchases` | `purchases.php` | wheat purchase invoices |
| `/pos-flour`, `/sales` | `pos_sales.php` | flour POS sales |
| `/flour-inventory`, `/inventory` | `inventory.php` | flour inventory |
| `/gana-purchase` | `gana.php` | gana purchases |
| `/gana-sale` | `gana.php` | gana sales |
| `/receivable-payable` | `finance.php` | receivable/payable |
| `/bank-accounts` | `finance.php` | legacy route; redirects to `/cash-flow` |
| `/cash-flow` | `finance.php` | cash-only transactions; bank account UI is removed |
| `/expenses` | `finance.php` | expenses |
| `/reports` | `reports.php` | reports |
| `/recycle-bin` | `system.php` | soft-deleted record recovery |
| `/backup` | `system.php` | CSV backup/restore |
| `/settings` | `system.php` | application settings |

Navigation entries must be kept consistent with `Layout::navGroups()` and the corresponding route handler. The active route may have aliases (for example POS Flour/Sales).

Supplier-paid Gana transport shortfalls in the transporter ledger link to the relevant supplier/farmer ledger and highlight the matching Gana row; do not open a popup. Preserve this focused-ledger navigation when changing either ledger.
In the mill's Deliveries & Entries table, omit the transporter column; when transport is paid by the mill, show the mill-paid amount beneath the Yes badge.

## 5. Layout and frontend conventions

- `Layout::start()` and `Layout::end()` wrap authenticated application pages.
- Login uses its own standalone HTML head/body in `auth.php`.
- Shared navigation is defined in `src/Layout.php`.
- Icons are inline SVGs rendered by `Layout::icon()`.
- Styles are in `assets/style.php`, served as PHP/CSS to support reliable hosting. Preserve its PHP header and CSS MIME type.
- Use existing CSS classes and the project palette before introducing new design systems.
- For subdirectory deployments, use `appBase()`/relative application links rather than domain-root absolute links.
- Page JavaScript is generally inline or emitted by page modules; do not introduce a build step unless the project architecture is intentionally changed.

## 6. CSV storage architecture

`src/CsvStore.php` is the source of truth for table names and schemas (`CsvStore::SCHEMAS`). CSV files live in `storage/csv/`.

Core schema groups:

- Parties/entities: `users`, `suppliers`, `customers`, `vehicles`, `employees`, `products`.
- Purchases: `purchase_invoices`, `purchase_items`.
- Sales: `sales_invoices`, `sale_items`.
- Gana: `gana_purchases`, `gana_purchase_suppliers`, `gana_sales`, `gana_sale_allocations`.
- Finance: `cash_transactions`, `expenses`, `payments` (bank account storage may exist for legacy compatibility but has no active UI).
- Inventory: `inventory_movements`.
- System: `settings`, `deleted_records`.

Key storage behavior:

- `CsvStore::read()` reads headers and returns associative rows.
- `CsvStore::write()` persists rows.
- `CsvStore::find()`, `CsvStore::insert()`, `CsvStore::update()`, and `CsvStore::softDelete()` are existing helper patterns; inspect `CsvStore.php` before duplicating logic.
- CSV writes use locking; preserve concurrent-write safety.
- `SCHEMAS` changes require corresponding CSV/header handling and default/seeding updates when needed.
- `storage/csv/*.csv` may be runtime/application data and is ignored by Git in `.gitignore`; do not casually add generated runtime data or secrets.
- Before deleting or restoring a record, use existing soft-delete/recycle-bin patterns.

When a new table is needed:

1. Add the schema to `CsvStore::SCHEMAS`.
2. Add an ensure/default seeding path if required.
3. Use `CsvStore::ensureTable()`/existing helpers rather than ad hoc file creation.
4. Update backup/restore expectations if the table is application data.
5. Add only minimal migration/bootstrap behavior needed for existing installations.

## 7. Business calculations

- Mann/KG conversion: `1 mann = 40 kg`.
- Use `toKg()`, `formatMann()`, `formatMannKg()`, `money()`, and existing page calculations instead of introducing inconsistent conversions.
- Flour purchases: gross weight feeds inventory and net payable/bill calculations use katoti/other deductions as implemented in `purchases.php`.
- POS sales: quantity deductions and inventory movements must remain aligned.
- Gana workflows: purchase, supplier allocation, paid/remaining balances, sale allocation, and inventory deductions must stay synchronized.
- Gana transport rent must be linked to the exact Gana purchase: `gana_purchases.transport_rent_paid`, `gana_mill_entries.transport_rent_paid_share`, and transporter/vehicle payments must agree.
- Every Gana purchase supplier row requires a positive Transport Rate (Per Mann), whether the supplier or mill pays; enforce it in both the form and server-side create/edit validation.
- Every Gana purchase supplier row also requires Minimum Vehicle Weight (Mann); zero is allowed, negative or missing values are rejected in both form and server-side create/edit validation.
- Editing or deleting a Gana purchase must not create duplicate transport payments. Reuse existing payments for the same purchase and reconcile all linked mill/transport rows.
- Supplier and transporter payments must update `payments`, `cash_transactions`, and the corresponding payable balances together.
- Supplier pages and ledgers support payable settlement with `pay_supplier`; vehicles/transporter payments support payable settlement with `pay_transporter` or `pay_vehicle`.
- A vehicle or transporter with an outstanding transport balance must not be deleted. Deletion is allowed only after the payable is settled.
- Financial records: party/payment/cash references should use existing `party_type`, `reference_type`, `reference_id`, and `account_type` conventions.
- Stock: use `Services::getProductStockKg()` and inventory movement helpers rather than independently summing unfiltered CSV rows.

Do not change a financial or inventory formula merely to make a UI result look correct. Trace every dependent CSV and movement before changing the formula.

## 8. Shared helper conventions

- HTML output: escape dynamic text with `h()`.
- Numbers: use existing `money()`, `number_format()`, and page-specific validators.
- Requests: handle POST in the route module, call `verifyCsrf()`, and use redirects/flash messages where established.
- Authentication: use `isLoggedIn()`, `currentUser()`, and session state from `bootstrap.php`.
- Cross-module lookups/calculations: prefer existing `Services` methods or extract a clearly shared helper instead of copying loops.
- Route modules: handler returns `true` when its route(s) are handled and `false` otherwise.
- Soft deletion: use `CsvStore::softDelete()` and recycle-bin/system patterns.

## 9. Adding a new feature

For a new route/module:

1. Confirm which existing handler and CSV tables fit; avoid a new module only if responsibility clearly differs.
2. Add the route handler or add routes to the appropriate existing handler.
3. Register/load the page file in `index.php` if it is a new page module.
4. Add the handler to `index.php` when the page owns a top-level route.
5. Add/update `Layout::navGroups()` and active-route aliases.
6. Add required CSV schemas/defaults and helper methods.
7. Implement GET/POST behavior, validation, CSRF protection, and redirects.
8. Escape output and preserve mobile/responsive behavior.
9. Verify with PHP syntax checks and targeted local HTTP/page checks.
10. Update this skill file when the architecture or a reusable convention changes.

For a change inside an existing feature:

- Start only from the handler's file and its direct dependencies.
- Inspect `CsvStore::SCHEMAS`, `Services`, `Layout`, and the route module.
- Search for every route/label/form field reference before renaming.
- Check both desktop and mobile layout/navigation implications.
- Check CSV runtime compatibility and existing stored rows.

## 10. Testing and validation

Minimum checks:

- PHP lint changed PHP files.
- Verify routes and assets through a local PHP/Apache server.
- Verify POST/CSRF behavior when relevant.
- Verify CSV headers/row compatibility after schema changes.
- Verify relevant stock/balance calculations with a known test case.
- Verify `/assets/style.php` returns CSS and not a PHP/0-byte/error response.
- Test subdirectory deployment paths if routing/base URL changed.
- Never claim live hosting success until the deployed URL has been checked.

Useful local PHP syntax command pattern on Windows/XAMPP:

```powershell
& "C:\xampp\php\php.exe" -l "C:\xampp\htdocs\AbadgarPortal\path\file.php"
```

## 11. Deployment

- `.github/workflows/deploy-ftp.yml` deploys `master` by FTP.
- FTP secrets and server directory live in GitHub Actions secrets.
- Do not expose credentials in source or commit messages.
- Hosting can differ from local XAMPP (PHP execution, file permissions, MIME types, rewrite support); validate deployed behavior.
- If stylesheet hosting is sensitive, inspect `assets/style.php` response as deployed; external font/CDN dependence should not be assumed.

## 12. Git/agent operating rules

- Before editing, identify the smallest relevant file set.
- Make surgical changes and preserve existing behavior.
- Do not make GitHub pushes or remote commits unless the user explicitly requests a push in the current task.
- Do not overwrite unrelated dirty changes.
- Include the required Copilot co-author trailer only for commits explicitly requested.
- If requirements are ambiguous for a significant design or behavior decision, ask; otherwise make reasonable assumptions consistent with existing patterns.
- Update this `SKILL.md` in the same task for every software change, recording a concise note about the change. Always update the relevant guidance when project structure, routes, storage/schema, shared helpers, integrations, deployment, or reusable behavior changes.

## 13. Known repository cautions

- README describes an older reverse-engineering/reference state and may not exactly match current application labels/routes; use source code as implementation truth.
- `style.css` was replaced by `assets/style.php`; update references to the PHP/CSS endpoint.
- Master-record/party routes share entity storage and route-specific `party_type` filtering.
- Hosting mirrors may contain 0-byte or stale assets; verify deployed asset bytes and cache-busting.
- Runtime CSV files and IDs may be deployment-specific.
- New AI agents should use this file plus the listed primary files, and should read adjacent modules only when the requested change crosses boundaries.
