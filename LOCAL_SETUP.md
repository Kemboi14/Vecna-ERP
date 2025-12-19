# Vecna ERP - Local Development Setup

This guide will help you set up Vecna ERP for local development with full SaaS functionality using local domains.

## Prerequisites

- PHP 8.2+
- Composer
- Node.js & NPM
- PostgreSQL (recommended) or SQLite
- Local web server (Laravel Valet, Laravel Sail, or built-in PHP server)

## Quick Start

### 1. Install Dependencies

```bash
composer install
npm install
npm run build
```

### 2. Environment Configuration

Copy the environment file:
```bash
cp .env.example .env
```

Generate application key:
```bash
php artisan key:generate
```

### 3. Database Setup

#### Option A: SQLite (Easiest for local development)
```bash
touch database/database.sqlite
```

Update `.env`:
```env
DB_CONNECTION=sqlite
DB_DATABASE=/path/to/vecna/database/database.sqlite
```

#### Option B: PostgreSQL (Recommended)
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=vecna_central
DB_USERNAME=postgres
DB_PASSWORD=your_password
```

### 4. Run Migrations

```bash
php artisan migrate
```

### 5. Local Domain Configuration

#### Option A: Local Domains (Recommended)
Add these entries to your hosts file:

**Linux/macOS:** `/etc/hosts`
**Windows:** `C:\Windows\System32\drivers\etc\hosts`

```
127.0.0.1 vecna.test
127.0.0.1 admin.vecna.test
127.0.0.1 tenant1.vecna.test
127.0.0.1 tenant2.vecna.test
```

#### Option B: Use localhost (Fallback)
If you can't modify hosts file, the system will work on `localhost` but with limited functionality.

### 6. Start Development Server

#### Using Laravel Valet (Recommended for macOS/Linux)
```bash
valet link vecna
valet secure vecna
```

#### Using Built-in PHP Server
```bash
php artisan serve --host=127.0.0.1 --port=8000
```

#### Using Laravel Sail (Docker)
```bash
./vendor/bin/sail up
```

## Accessing the Application

### Landing Page
- **With local domains:** `http://vecna.test`
- **With localhost:** `http://localhost:8000`

### Admin Panel
- **With local domains:** `http://admin.vecna.test`
- **With localhost:** Not available (requires domain-based routing)

### Tenant Dashboards
- **With local domains:** `http://{tenant-name}.vecna.test`
- **With localhost:** Not available (requires domain-based routing)

## Testing the Full Flow

### 1. Create a New Account
1. Visit `http://vecna.test/register`
2. Fill in the registration form
3. Select a subscription plan
4. Submit the form

### 2. Automatic Tenant Provisioning
After registration:
- A new tenant will be created
- A unique subdomain will be assigned (e.g., `acme-corp.vecna.test`)
- You'll be redirected to your tenant dashboard

### 3. Multi-Tenant User Experience
1. Register another account with a different business
2. Log in with the first user
3. If the user has access to multiple tenants, you'll see a tenant selection page

### 4. Admin Access
1. Create a super admin user:
   ```bash
   php artisan tinker
   ```
   ```php
   $user = \App\Models\User::create([
       'name' => 'Super Admin',
       'email' => 'admin@example.com',
       'password' => bcrypt('password')
   ]);
   $user->assignRole('super-admin');
   ```
2. Visit `http://admin.vecna.test/admin`
3. Log in with the admin credentials

## Development Features

### Rate Limiting
- Login attempts: 5 attempts per minute
- Registration attempts: 3 attempts per 15 minutes

### Security
- CSRF protection enabled
- Password confirmation required
- Secure session handling

### Multi-Tenancy
- Complete data isolation between tenants
- Separate database schemas
- Tenant-specific configurations

## Common Issues & Solutions

### 1. Domain Resolution Issues
If local domains don't work:
- Verify hosts file entries
- Clear DNS cache: `sudo dscacheutil -flushcache` (macOS) or `ipconfig /flushdns` (Windows)
- Restart your web server

### 2. Permission Issues
```bash
chmod -R 775 storage
chmod -R 775 bootstrap/cache
```

### 3. Migration Issues
```bash
php artisan migrate:fresh --seed
php artisan tenants:migrate
```

### 4. Asset Issues
```bash
npm run build
php artisan optimize:clear
```

## Switching to Production Domains

When you're ready to deploy to production:

### 1. Update Environment
```env
APP_URL=https://your-domain.com
SESSION_DOMAIN=.your-domain.com
```

### 2. Update Tenancy Configuration
In `config/tenancy.php`:
```php
'central_domains' => [
    'your-domain.com',
],
```

### 3. Update Web Server
Configure your web server (Nginx/Apache) to handle wildcard subdomains:
```
ServerName your-domain.com
ServerAlias *.your-domain.com
```

### 4. Update Routes
The routing system is already production-ready. Just update the domain patterns in `routes/web.php`:
```php
Route::domain('{domain}')->where('domain', 'your-domain.com')->group(function () {
    // Routes
});
```

## Development Workflow

### 1. Making Changes
- Landing page changes: Edit files in `resources/views/landing/`
- Authentication: Update controllers in `app/Http/Controllers/Auth/`
- Tenant features: Edit `routes/tenant.php` and tenant views

### 2. Testing
```bash
php artisan test
```

### 3. Code Style
```bash
php artisan pint
```

### 4. Clear Caches
```bash
php artisan optimize:clear
```

## Architecture Overview

### Multi-Tenancy Strategy
- **Central App**: Landing page, registration, authentication
- **Tenant Apps**: Individual business dashboards and data
- **Admin Panel**: Super admin functionality

### Data Flow
1. User registers on central domain
2. System creates tenant with unique subdomain
3. User is redirected to tenant dashboard
4. All tenant data is isolated in separate schemas

### Security Model
- Tenant data isolation via database schemas
- Role-based access control
- Rate limiting on sensitive endpoints
- CSRF protection throughout

## Next Steps

Once you have the local setup working:

1. Explore the existing modules in `/modules/`
2. Customize the landing page design
3. Implement additional tenant features
4. Set up CI/CD for deployment
5. Configure monitoring and logging

## Support

For issues or questions:
1. Check the Laravel logs: `storage/logs/laravel.log`
2. Review the tenancy documentation: https://tenancyforlaravel.com/docs/v3
3. Check the existing issue tracker for this project

---

**Note**: This setup provides a complete local development environment that mirrors the production SaaS architecture. All features work identically to how they would in production, making it easy to test and develop new functionality.
