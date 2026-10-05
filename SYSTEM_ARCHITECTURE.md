# System architecture

## Tenancy

- **Central database**: tenants and domains, subscription plans and payments, platform super admins, the workspace directory (`tenant_users`: e-mail → workspace, used only by "find my workspace"), sessions, cache, queued jobs.
- **Workspace database** (one per tenant): users, roles and permissions, settings, document numbering, and all business data. No business table has a `tenant_id`; isolation is physical.
- Tenants are identified by domain (`{slug}.{TENANT_DOMAIN_SUFFIX}`). `routes/web.php` only answers on central domains; `routes/tenant.php`, module routes and the `/app` panel only on workspace domains. Unknown workspace domains return 404.
- Provisioning (`Modules\Core\Services\TenantProvisioner`): create tenant + domain → create database → migrate each module path in dependency order (`config/tenancy.php` `migration_paths`) → seed (permissions, chart of accounts, units, main branch, leave types) → company profile → owner user → directory entry.

## Modules

`modules/{Core, Inventory, Finance, CRM, Purchasing, Sales, POS, HR, Reports}`, each with its own provider, migrations, models, services, Filament screens, views and routes. Migration order (a module may only reference earlier ones): tenant core → Inventory → Finance → CRM → Purchasing → Sales → POS → HR.

Business logic lives in services (e.g. `InvoiceService::issue()`, `CheckoutService::complete()`, `PayrollService::approve()`), never in model observers. Every workflow step runs in a database transaction and writes an audit record (`audit_logs`, append-only).

## Accounting model

- `PostingService::post()` is the only writer of journal entries. It enforces balance to the cent, postable and active accounts, and the books lock date (`finance.books_locked_until`). Posted entries cannot be edited or deleted; `reverse()` creates a mirror entry.
- Automatic postings use accounts by `system_key` (see `Modules\Finance\Support\ChartOfAccounts`), so accountants can rename accounts freely.
- Accounts receivable and payable lines carry the customer or supplier as `party`; party balances, statements and aging come from these lines.

| Event | Debit | Credit |
|---|---|---|
| POS sale | Cash / M-Pesa / card clearing; COGS | Sales or service revenue (net); VAT output; Inventory |
| Invoice issued | Accounts receivable (gross); COGS | Revenue (net); VAT output; Inventory |
| Customer payment | Cash / bank / M-Pesa | Accounts receivable |
| Credit note | Sales returns; VAT output; Inventory (restock) | Accounts receivable; COGS |
| Goods received | Inventory | Goods received not invoiced |
| Supplier bill | GRNI (+/- purchase price variance), expense accounts, VAT input | Accounts payable; withholding tax payable |
| Supplier payment | Accounts payable | Cash / bank / M-Pesa |
| Expense approved / paid | Expense; VAT input / Accounts payable | Accounts payable / Cash or bank |
| Stock adjustment | Inventory or adjustments expense (opening stock: equity) | The other side |
| Payroll approved | Salaries; employer NSSF, Housing Levy, NITA | PAYE, NSSF, SHIF, Housing Levy, NITA, HELB, other deductions, net salaries payable |
| Payroll paid | Net salaries payable | Bank / M-Pesa |
| Till variance | Cash on hand / general expense | Other income / cash on hand |

## VAT

`VatCalculationService` computes net and VAT per line by tax category (standard 16%, zero-rated, exempt), inclusive or exclusive of VAT, and writes the VAT register (`vat_transactions`) for every invoice, credit note, POS sale, bill and expense. Voids and returns add negative rows in the current period; filed periods are never changed. The VAT return page builds the VAT3 summary and the iTax sales and purchases schedules from the register.

## Inventory costing

Weighted moving average per product, excluding VAT, updated on every receipt. Issues are costed at the current average and the cost is stored on the document line, so margins and COGS never change after the fact. Reversals take stock back out at the original cost. Stock valuation equals the Inventory account balance.

## Access control

- Plan gating: `Modules\Core\Support\Plan::allows('finance')` (plan `features.modules`) and limits (`max_users`, `max_locations`, `max_employees`).
- Permissions: `Modules\Core\Support\Permissions` defines `{module}.view|manage` plus special permissions and the default roles (Owner, Administrator, Accountant, Branch Manager, Cashier, Storekeeper, Sales Officer, HR Officer, Viewer). Roles are editable per workspace.
- Branch scoping: models using `App\Traits\BranchAware` are filtered to the user's branch; owners, administrators and users without a branch see everything.
- Subscription soft lock: when a workspace is not in good standing, every model write in that workspace throws `WorkspaceReadOnlyException`; reading and exporting still work and the Subscription page stays available.

## Billing lifecycle

trialing → active (payment received) → past_due (period ended, grace period `VECNA_GRACE_DAYS`) → suspended (read-only). `php artisan vecna:subscriptions` runs daily. M-Pesa STK callbacks are authenticated with a secret in the URL and matched by CheckoutRequestID; Stripe webhooks are signature-verified. Both are idempotent.

## Kenya statutory configuration

`config/kenya.php` is the single source of statutory parameters, each dated with `effective_from`, so historical payroll and tax periods are recomputed with the rules in force at the time. Add a new dated entry when the law changes; never edit an old one.
