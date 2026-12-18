# Shahwaiz Tradar - Reverse Engineering Notes

This folder records observable behavior from `https://shahwaiz-tradar.base44.app/` for planning a PHP + CSV reimplementation. It is a functional reconstruction, not a claim of access to or copying of Base44 source code, proprietary APIs, credentials, or private data.

See [FULL-FEATURE-REPORT.md](./FULL-FEATURE-REPORT.md) for the full route, module, workflow, evidence, and implementation report.

See [DESIGN-VISUAL-SYSTEM.md](./DESIGN-VISUAL-SYSTEM.md) for browser-observed colors, typography, layout, icons, responsive behavior, and components.

## Scope and confidence

- Observed: navigation, page labels, dashboard totals, report sections, and the purchase-creation dialog.
- Inferred: likely CSV entities and PHP calculation rules needed to reproduce the workflows.
- Unknown: backend schema, authentication implementation, permissions model, Base44-specific APIs, exact validation rules, and non-observed modules.

## Application

- Name: Shahwaiz Tradar
- Product area: wheat/flour/gana trading ERP
- Currency: Pakistani Rupees (`Rs.`)
- Weight: 1 mann = 40 kg
- Main audience: traders using desktop/mobile navigation

## Routes observed

| Route | Module |
|---|---|
| `/` | Dashboard |
| `/login` | Login |
| `/suppliers` | Farmers/suppliers |
| `/purchases` | Wheat purchase invoices |
| `/gana-purchase` | Gana special purchase |
| `/flour-inventory` | Final/flour inventory |
| `/gana-inventory` | Gana inventory |
| `/vehicles` | Vehicles |
| `/customers` | Customers |
| `/pos-flour` | POS flour sales |
| `/gana-sale` | Gana special sale |
| `/employees` | Employees |
| `/receivable-payable` | Receivable/payable |
| `/bank-accounts` | Bank accounts |
| `/cash-flow` | Cash flow |
| `/expenses` | Expenses |
| `/reports` | Reports |
| `/recycle-bin` | Recycle bin |
| `/settings` | Settings |

## Dashboard

The dashboard has a date period selector (`Today`, `Yesterday`, `This Week`, `This Month`, `All`) and custom dates.

Quick actions:
- New Purchase
- New Sale
- Add Supplier
- Add Customer

Observed KPI cards:
- Purchase
- Sales
- Final Stock
- Net Profit
- Cash In
- Cash Out
- Expenses
- Net Profit
- Receivable
- Payable

The dashboard has charts for:
- Daily Sales vs Purchases
- Purchase Trend

## Farmers/suppliers

The `/suppliers` page is labeled **Farmers** and says it manages wheat farmers and ledgers.

Features observed:
- Search farmers
- Create Farmer
- Cards showing phone, address, purchase total, paid amount, and balance
- View, edit, and delete actions

Examples observed:
- SALMAN TRANSPORT
- riyaz lashari

## Purchase invoices

`/purchases` is labeled **Purchase Invoices**.

Text: "Buy goods by Maund (1 mann = 40 kg) — gross weight adds to inventory; bill uses net (after katoti)"

The page has:
- Search
- Date filters
- Create Purchase
- Invoice count
- Total quantity
- Total amount
- Total paid
- Empty-state handling

## Create Purchase dialog

Fields observed:
- Farmer (required)
- Date
- Vehicle (optional)
- Items (required)
  - Product
  - Mann
  - KG
  - Rate per mann
  - line total
  - add/remove item
- Katoti / mann (kg)
- Mazdori (Rs.)
- Computer Kanta (Rs.)
- Transport Rent (Rs.)
- Paid Amount (Rs.)
- Notes

The dialog calculates:
- Gross weight
- Katoti
- Net weight
- Gross
- Katoti
- Net quantity
- Total
- Net payable
- Remaining

UI wording indicates:
- Gross weight adds to inventory.
- The bill uses net weight after katoti.
- Mazdori, Computer Kanta, and Transport Rent are deductions/cuts from the farmer's payable.

## POS sales

`/pos-flour` is labeled **POS Sales**.

- Sells by Mann (40 kg)
- Stock auto-deducts from inventory
- Gana Special Sale shortcut
- New Sale
- Search and date filters
- KPIs: total sales, quantity sold, sales value, outstanding
- Sales table: invoice number, customer, date, products, total, paid, balance, actions

## Gana workflows

### Gana purchase

`/gana-purchase` is labeled **Gana Special Purchase**.

Observed purpose: buy gana from multiple suppliers in one composite invoice; payments are tracked via the Gana Inventory ledger.

### Gana sale

`/gana-sale` is labeled **Gana Special Sale**.

Observed purpose: select a purchase, assign a mill/customer per supplier, then stock auto-deducts and the purchase is marked sold out.

## Customers

`/customers`:
- Add Customer
- Search
- customer name
- phone
- address
- balance
- total purchase
- edit/delete actions

Observed totals in the inspected account:
- 2 customers
- negative receivable/balance values (exact sign meaning should be confirmed)

## Finance and operations

Likely observed/labelled modules:
- Vehicles
- Employees
- Receivable & Payable
- Bank Accounts
- Cash Flow
- Expenses
- Reports
- Recycle Bin
- Settings

Cash Flow observed:
- Add Transaction
- Cash in hand
- Cash in bank
- Total cash in
- Total cash out
- Net cash
- Transactions table/list

Expenses observed:
- Add Expense
- date filters
- total expense
- records

Reports observed:
- Print
- PDF
- WhatsApp
- Daily Summary
- Purchases
- Sales
- Final Inventory
- Receivable/Payable
- Cash Flow
- Expenses
- Customers
- period filters
- generated report header and timestamp

## Authentication

Observed login options:
- Continue with Google
- email/password
- Forgot password
- register/create account

Sensitive account credentials should not be stored in this folder or source control.

## Reimplementation priorities

1. Authentication/session and route protection
2. Users/roles/permissions
3. Farmers/suppliers and customers
4. Purchases and inventory
5. Flour/POS sales
6. Gana purchases/sales
7. Cash, bank, expenses
8. Receivable/payable
9. Reports and exports
10. Recycle bin/settings

## Additional screenshot/module verification

The supplied sidebar screenshots were checked against live routes. Gana Sale, Employees, Receivable & Payable, Bank Accounts, Cash Flow, Expenses, Reports, Recycle Bin, Settings, Final Inventory, Gana Inventory, and Vehicles were inspected.

Create dialogs for Employees, Vehicles, Expenses, Cash Transactions, Banks, Flour Products, Gana Products, and Gana Sales were opened and their fields recorded without submission.

`Reports`, `Cash Flow`, and `Flour Inventory` initially appeared blank in one pass and rendered after reload/network wait. This is recorded as transient browser/load behavior.

See [FULL-FEATURE-REPORT.md](./FULL-FEATURE-REPORT.md) for the detailed values and dialog fields.

## Live browser test records

Two clearly-labelled test records were inserted through the Farmers/Suppliers UI:

- `REA TEST FARMER SUPPLIER` — ID `6b252fb87851163450eb2e96`
- `REA TEST GANA SUPPLIER` — ID `6b252fcc6b37861ab463fcd7`

They use placeholder phone/address values and notes. Remove them if test data is not wanted.
