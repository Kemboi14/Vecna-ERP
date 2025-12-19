# Vecna ERP

Multi-tenant SaaS ERP platform for Kenya-first businesses. Built on Laravel 11 with PostgreSQL schema-isolated tenancy, Filament admin panels, and modular domain design.

---

## Quick Start

### 1) Install & configure

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:
- Set database (PostgreSQL recommended)
- Set `CENTRAL_DB_*` if you use a separate central DB

### 2) Migrate & seed

```bash
php artisan migrate:fresh --seed
```

This seeds:
- Central super admin: `superadmin@vecna.test` / `password`
- Subscription plans (Starter, Pro, Enterprise)
- Central roles and permissions

### 3) Add a local tenant domain (required for domain-based tenancy)

Add to `/etc/hosts`:
```text
127.0.0.1 acme.vecna.test
```

### 4) Start the server

```bash
php artisan serve
```

### 5) Create your first tenant

- Visit `http://127.0.0.1:8000/admin`
- Login: `superadmin@vecna.test` / `password`
- Go to **SaaS Management → Tenants → Create**
- Fill in tenant details (example):
  - Tenant id: `acme`
  - Name: `Acme Ltd`
  - Plan: `Starter`
  - Domain: `acme.vecna.test`
  - Owner email: `owner@acme.test`
  - Owner password: `password1234`

### 6) Log into the tenant app

- Open `http://acme.vecna.test:8000/app`
- Login with the owner credentials you set

---

## Tenancy & Billing

### Architecture

- **Multi-tenant**: PostgreSQL schema isolation via `stancl/tenancy`
- **Modular**: Domain modules under `/modules`
- **Admin panels**: Central (`/admin`) and tenant (`/app`) via Filament
- **Subscription lifecycle**: Soft-lock read-only mode for non-active tenants

### Subscription states

- `trialing`, `active`, `past_due`, `suspended`, `canceled`
- Soft-lock middleware blocks write requests when not `active`
- Grace period configurable via `grace_ends_at`

### Billing providers

- **Stripe**: Webhook verification + event mapping (`invoice.payment_succeeded` → active, etc.)
- **M-Pesa**: Basic payload validation + status mapping
- Providers registered via `BillingManager` in Core module

### Webhook endpoints

- `POST /webhooks/stripe` (CSRF-exempt)
- `POST /webhooks/mpesa` (CSRF-exempt)

Configure in `.env`:
```env
STRIPE_SECRET=sk_...
STRIPE_WEBHOOK_SECRET=whsec_...

MPESA_CONSUMER_KEY=...
MPESA_CONSUMER_SECRET=...
MPESA_SHORTCODE=...
```

---

## Development

### Modules

- `modules/Core`: Tenancy, users, permissions, billing scaffolding
- Add new modules under `/modules/YourDomain`

### Testing soft-lock

In `/admin → Tenants`, use the **Subscription** action group:
- **Mark Suspended** → tenant becomes read-only
- **Mark Active** → writes work again

### Adding a new billing provider

1. Implement `Modules\Core\Payments\BillingProvider`
2. Register in `CoreServiceProvider`
3. Add webhook controller and routes (see Stripe/M-Pesa examples)

---

## About Laravel

Vecna ERP is built on Laravel 11. For framework details, see the [Laravel documentation](https://laravel.com/docs).

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
