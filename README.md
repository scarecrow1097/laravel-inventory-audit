# Inventory Management System (Audited Laravel Version)

An audited local version of the Laravel inventory and sales management application.

This work is based on the upstream project by [alsakib748](https://github.com/alsakib748/Inventory-Management-System-Laravel). The upstream link is attribution and source context only: it does not contain the fixes and audit documentation in this checkout. Use this checkout and its Git history to access the audited changes.

[![Laravel](https://img.shields.io/badge/Laravel-11.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-MIT-blue.svg)](https://opensource.org/licenses/MIT)

## Overview

This project helps manage day-to-day inventory operations in one place, including products, purchases, sales invoices, stock reports, and role-based access control.

## Key Features

- Dashboard with at-a-glance business metrics
- Product, category, and unit management
- Supplier and customer management
- Purchase and invoice workflows
- Stock reporting and inventory tracking
- User authentication and authorization
- Role and permission management using Spatie Permission

## Tech Stack

- Backend: Laravel 11, PHP 8.2+
- Frontend: Blade, Vite, Tailwind CSS, Alpine.js
- Database: MySQL or SQLite
- Image handling: Intervention Image
- Authorization: `spatie/laravel-permission`

## Windows Setup (PowerShell)

Requirements: PHP 8.2+, Composer, and Node.js/npm. PHP's PDO SQLite extension must be enabled. This setup uses SQLite and does not require MySQL.

From the root of this checkout:

```powershell
if (-not (Test-Path .\.env)) {
    Copy-Item .env.example .env
}
composer install --no-interaction
php artisan key:generate
if (-not (Test-Path .\database\database.sqlite)) {
    New-Item -ItemType File -Path .\database\database.sqlite | Out-Null
}
npm.cmd ci
npm.cmd run build
```

In `.env`, keep `APP_ENV=local` and `DB_CONNECTION=sqlite`. Leave `DB_DATABASE` unset (or remove its setting) so Laravel uses this checkout's `database\database.sqlite`. Do not point it at a shared or production database. Then initialize the local schema and create the first administrator:

```powershell
php artisan migrate
php artisan app:provision-super-admin
```

The provisioning command is interactive, prompts for the account fields, and hides both password entries. It is an Artisan CLI command restricted to `APP_ENV=local`; no HTTP setup endpoint or default credentials are provided. It refuses to create another Super Admin if one already exists. Do not run `db:seed` for first-admin setup.

Start the local server and open the login page:

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Browse to `http://127.0.0.1:8000/login` and sign in with the account provisioned above. For frontend development, run `npm.cmd run dev` in a separate PowerShell window.

The application has also been tested with SQLite. MySQL migration and runtime behavior have not been tested for this audited version.

## Audit Documentation

- [Audit summary](docs/AUDIT_SUMMARY.md)
- [Security report](docs/SECURITY_REPORT.md)
- [Performance report](docs/PERFORMANCE_REPORT.md)
- [Database report](docs/DATABASE_REPORT.md)
- [Code review and architecture report](docs/CODE_REVIEW_REPORT.md)
- [Testing report](docs/TESTING_REPORT.md)
- [Post-fix verification and limitations](docs/IMPROVEMENTS.md)
- [Audit skill sources and licenses](docs/SKILLS_SOURCES.md)

## Project Screenshots

### Login
![Login](screenshots/login.png)

### Dashboard
![Dashboard](screenshots/dashboard.png)

### Product Management
![Product](screenshots/product.png)

### Category Management
![Category](screenshots/category.png)

### Supplier Management
![Supplier](screenshots/supplier.png)

### Customer Management
![Customer](screenshots/customer.png)

### Purchase Management
![Purchase](screenshots/purchase.png)

### Invoice Management
![Invoice](screenshots/invoice.png)

### Stock Report
![Stock Report](screenshots/stock_report.png)

### Roles and Permissions
![Role and Permission](screenshots/role_and_permission.png)

## Testing

The PHPUnit configuration forces the test suite onto in-memory SQLite, regardless of inherited `DB_*` environment variables. A test bootstrap guard fails before tests run if the configured connection is not in-memory SQLite. Do not override this isolation.

```powershell
php artisan test
```

## Contributing

Contributions are welcome. Please open an issue first to discuss major changes.

## License

This project is open-sourced under the [MIT license](https://opensource.org/licenses/MIT).
