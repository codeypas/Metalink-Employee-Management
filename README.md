# MetaLink People

Workforce management for MetaLink Vision: attendance and breaks, shift scheduling, time off, tasks and projects, daily reports, performance, and HR records. Built with Laravel 13, Blade, Tailwind CSS v4 and Alpine.js.

## Requirements

- PHP 8.4 with the `intl` and `pdo_mysql` (or `pdo_sqlite`) extensions
- Composer 2 and Node.js 20+
- MySQL 8 (production) or SQLite (local)

## Local setup

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed        # departments, leave types, UK bank holidays only
php artisan hr:create-admin       # creates the first super admin (you choose the password)
composer run dev                  # http://localhost:8000
```

No demo accounts or default passwords are seeded.

## Tests

```bash
php artisan test
```

## Production

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
```

Set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_ENCRYPT=true` and `SESSION_SECURE_COOKIE=true`, and serve the app over HTTPS only. Then add a cron entry that runs `php artisan schedule:run` every minute. The scheduler clocks out anyone who forgot to, every hour.
