# Local setup

## 1. Install

```bash
composer install
cp .env.example .env
php artisan key:generate
```

PHP needs the `intl`, `bcmath`, `mbstring`, `gd` (PDF images) and `pdo_sqlite` or `pdo_pgsql` extensions.

## 2. Database

### SQLite (simplest)

```bash
touch database/database.sqlite
php artisan migrate --seed
```

Each workspace gets its own file, `database/tenant_{slug}.sqlite`, created on sign-up.

### PostgreSQL (recommended for production)

```dotenv
CENTRAL_DB_DRIVER=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=vecna
DB_USERNAME=vecna
DB_PASSWORD=secret
TENANCY_DB_SUFFIX=
```

Each workspace becomes a PostgreSQL schema (`tenant_{slug}`) inside the same database.

`php artisan migrate --seed` creates the central tables, the three default plans and the first super admin. Set `SUPER_ADMIN_EMAIL` / `SUPER_ADMIN_PASSWORD` first, or copy the generated password from the console output.

## 3. Run

```bash
php artisan serve                  # http://localhost:8000
php artisan queue:work             # e-mails and queued jobs
php artisan schedule:work          # daily subscription checks (cron in production)
```

| URL | What |
|---|---|
| `http://localhost:8000` | Public site and pricing |
| `http://localhost:8000/register` | Create a workspace (14-day trial) |
| `http://localhost:8000/login` | Find your workspace |
| `http://localhost:8000/admin` | Platform admin (super admin) |
| `http://{slug}.localhost:8000/app` | A workspace |

Modern browsers resolve `*.localhost` to 127.0.0.1, so no hosts-file edits are needed. On a shared dev server set `TENANCY_CENTRAL_DOMAINS` and `TENANT_DOMAIN_SUFFIX` to your domain and add a wildcard DNS record.

## 4. Demo workspace

```bash
php artisan db:seed --class=DemoTenantSeeder
```

Creates the `demo` workspace (`owner@demo.test` / `password`) with products, opening stock, customers, suppliers, sales, invoices, a bill and a payroll run, so every report has data.

## 5. Panel theme (optional)

Module screens work with Filament's stock stylesheet. To compile the extra Tailwind classes used in custom views (POS terminal, reports), build the theme once:

```bash
npm install
npm run build
```

The panel switches to the compiled theme automatically when `public/build/manifest.json` contains it.

## 6. M-Pesa (Daraja sandbox)

- **Vecna subscriptions (central):** set `MPESA_CONSUMER_KEY`, `MPESA_CONSUMER_SECRET`, `MPESA_SHORTCODE`, `MPESA_PASSKEY` and a random `MPESA_CALLBACK_SECRET` in `.env`. Callbacks must reach your machine over HTTPS (use a tunnel such as ngrok and set `APP_URL` to it).
- **A workspace's own collections:** each business enters its Daraja credentials under *Settings → Accounting* in its workspace. POS uses STK Push; customer payments to the paybill arrive through the C2B confirmation URL, which the same page registers with Safaricom.

## 7. Tests

```bash
php artisan test
```

Tests use SQLite files with synchronous writes disabled (see `phpunit.xml`), one central database per test process, and a fresh workspace database per test.

## 8. Upgrading existing workspaces

```bash
php artisan migrate                 # central
php artisan vecna:tenants-migrate   # every workspace, module by module
```
