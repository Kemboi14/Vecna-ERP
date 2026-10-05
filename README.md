# Vecna ERP

Multi-tenant business management for Kenyan SMEs: point of sale with M-Pesa, stock control, KRA-ready invoicing and VAT returns, purchasing, double-entry accounting, and payroll with PAYE, SHIF, NSSF and the Housing Levy.

Built with Laravel 12, Filament 3, Livewire 3 and stancl/tenancy (one database per workspace).

## What is in the box

| Module | What it does |
|---|---|
| Point of Sale | Tills and shifts with cash-up, barcode terminal, split payments (cash, M-Pesa STK or code, card), voids and partial refunds, 80 mm receipts, Z-reports |
| Inventory | Products and services, branches and stores, moving-average costing, stock adjustments and transfers with ledger posting, stock card, reorder alerts |
| Sales | Quotations, sales orders, tax invoices, credit notes, customer payments with allocation, customer statements and aging, PDFs |
| Purchasing | Purchase orders, goods received notes, supplier bills with three-way matching and price variance, supplier payments, AP aging |
| Accounting | Chart of accounts for Kenyan SMEs, immutable journals with reversals, expenses with approval, VAT register and VAT3 return, trial balance, P&L, balance sheet, cash flow, bank and M-Pesa reconciliation, books lock date |
| CRM | Customers (KRA PIN, credit limits, terms), suppliers, leads with activities and conversion |
| HR & Payroll | Employees, leave under the Employment Act (Kenyan public holidays included), monthly payroll with statutory deductions read from dated rules, payslips, P10 and NSSF/SHIF/Housing Levy schedules |
| Reports | Sales summary, product profitability, top customers, stock valuation reconciled to the ledger, slow movers |

Each workspace has its own database, users, roles and settings. The central site handles sign-up, workspace discovery, subscription billing (M-Pesa STK Push and Stripe) and the platform admin panel.

## Quick start (local)

Requirements: PHP 8.2+ with `intl`, `pdo_sqlite` (or `pdo_pgsql`), `bcmath`, `mbstring`; Composer; Node 20+ (only to build the optional panel theme).

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed          # central database: plans, super admin
php artisan serve                   # http://localhost:8000
```

Then open `http://localhost:8000/register` and create a workspace. You will be signed in at `http://{workspace}.localhost:8000/app`. The platform admin panel is `http://localhost:8000/admin` (the seeder prints the admin password unless `SUPER_ADMIN_PASSWORD` is set).

See [LOCAL_SETUP.md](LOCAL_SETUP.md) for PostgreSQL, M-Pesa sandbox, queues, the scheduler and the demo workspace.

## How it is built

- **Accounting first.** Every document that moves money or stock posts a balanced journal entry through one service (`Modules\Finance\Services\PostingService`). Posted entries are immutable; corrections are reversals. Customer and supplier balances are read from the ledger, and the stock valuation reconciles to the Inventory account.
- **One way to change stock.** `Modules\Inventory\Services\InventoryService` keeps a moving-average cost and an immutable stock ledger.
- **Kenyan rules as data.** `config/kenya.php` holds PAYE bands, reliefs, NSSF tiers, SHIF, Housing Levy, NITA, VAT categories, leave entitlements and public holidays, each with an effective date. Review it every July (Finance Act) and February (NSSF).
- **Access control.** Each screen checks the workspace's plan and the user's permission (`{module}.view` / `{module}.manage`, plus `pos.void`, `finance.post`, `finance.approve`, `payroll.process`, `users.manage`, `settings.manage`). Branch staff only see their branch.
- **Soft lock.** Workspaces that stop paying become read-only, never deleted.

Details: [SYSTEM_ARCHITECTURE.md](SYSTEM_ARCHITECTURE.md).

## Tests

```bash
php artisan test
```

Each test provisions a real workspace database (SQLite), so tests exercise migrations, seeding, permissions and ledger postings end to end.

## Before going live

- Confirm statutory rates in `config/kenya.php` and the CSV layouts of the P10, NSSF and SHA schedules with your tax adviser.
- KRA eTIMS: invoice and receipt fields are stored and printed, but submission to KRA is not yet integrated.
- Replace the placeholder statistics and testimonials on the landing page with real ones.
- Set `MPESA_CALLBACK_SECRET`, use HTTPS, run the queue worker and the scheduler.
