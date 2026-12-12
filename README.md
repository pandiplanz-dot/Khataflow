# KhataFlow

KhataFlow is a GST-ready accounting and invoicing web app for small Indian businesses.
*Khata* is the traditional ledger book; KhataFlow is a modern cloud version of it.

Built with **Laravel 12**, **React 19 + TypeScript (Inertia)**, **Tailwind CSS** and **MySQL**.

---

## Features

| Area | Modules |
|---|---|
| **Setup** | Company setup (GSTIN, state, PAN, logo, financial year), multiple companies per login, users, roles & permissions |
| **Sales** | Customers, items (HSN/SAC), estimates, invoices (PDF + email), payments received, credit notes, recurring invoices, payment reminders, customer portal |
| **Purchases** | Vendors, bills (with attachments), payments made, expenses |
| **Accountant** | Chart of accounts, automatic double-entry ledger, manual journals, bank accounts, CSV statement import and reconciliation |
| **Reports** | Dashboard, Profit & Loss, Balance Sheet, Trial Balance, GST summary (GSTR-1 / 3B data), receivable & payable ageing |
| **Admin** | Tax rates, units, payment terms, payment modes, expense categories, invoice settings, audit log |

Everything is dynamic: roles, tax rates, units, numbering and settings are stored per company and editable from the UI.

---

## Tech stack

| Layer | Tools |
|---|---|
| Backend | PHP 8.3, Laravel 12, spatie/laravel-permission (teams = companies), barryvdh/laravel-dompdf |
| Frontend | React 19, TypeScript, Inertia 2, Tailwind CSS 4, shadcn/ui, Vite |
| Database | MySQL / MariaDB 10.4 (Docker container `mysql-dev`) |
| Tests | PHPUnit (193 feature + unit tests) |

---

## Requirements

- PHP 8.3 with `pdo_mysql` (XAMPP is fine)
- Composer
- Node.js 22 + npm
- Docker Desktop (for MySQL)

---

## First-time setup

```powershell
# 1. Get the code
cd C:\projects\khataflow

# 2. Install packages
composer install
npm install

# 3. Environment file
copy .env.example .env
php artisan key:generate
```

Edit `.env` and set the database password:

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=khataflow
DB_USERNAME=khataflow
DB_PASSWORD=your-password
```

Create the databases (once), in phpMyAdmin (http://localhost:8080) or the MySQL shell:

```sql
CREATE DATABASE khataflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE khataflow_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'khataflow'@'%' IDENTIFIED BY 'your-password';
GRANT ALL PRIVILEGES ON khataflow.* TO 'khataflow'@'%';
GRANT ALL PRIVILEGES ON khataflow_test.* TO 'khataflow'@'%';
FLUSH PRIVILEGES;
```

Then create the tables and build the frontend:

```powershell
php artisan migrate --seed
php artisan storage:link
npm run build
```

---

## Running the app (every day)

1. **Start Docker Desktop**, then the database containers:
   ```powershell
   docker start mysql-dev phpmyadmin-dev
   ```
2. **Start Laravel:**
   ```powershell
   php artisan serve --port=8010
   ```
3. Open **http://127.0.0.1:8010**, register, and set up your company.

Optional, in extra terminals:

| Command | Why |
|---|---|
| `npm run dev` | Live reload while editing React code |
| `php artisan schedule:work` | Runs recurring invoices (06:00) and payment reminders (09:00) |
| `php artisan queue:work` | Processes queued jobs, if any |

> `composer run dev` does not work on Windows as-is; use the commands above.

---

## Useful commands

| Command | What it does |
|---|---|
| `php artisan test` | Run all tests (uses the `khataflow_test` database) |
| `php artisan khataflow:sync-permissions` | Sync permissions from `config/khataflow.php`; Admin roles get all of them |
| `php artisan khataflow:rebuild-ledger {company?}` | Rebuild journal entries from invoices, bills, payments and expenses |
| `php artisan khataflow:run-recurring --date=YYYY-MM-DD` | Create due recurring invoices now |
| `php artisan khataflow:send-reminders --date=YYYY-MM-DD` | Send due payment reminders now |
| `npm run build` | Build frontend for production |
| `npm run lint` / `npm run format` | ESLint / Prettier |
| `vendor/bin/pint` | Format PHP code |

---

## Email

By default `MAIL_MAILER=log`, so emails are written to `storage/logs/laravel.log` instead of being sent.
To send real emails, set SMTP details in `.env`:

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=you@example.com
MAIL_PASSWORD=app-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=you@example.com
```

---

## Project structure

```
app/
  Http/Controllers/   Sales, Purchases, Contacts, Accounting, Organization, Portal
  Http/Requests/      Form validation (shared line-item rules in Concerns/)
  Models/             Eloquent models; Concerns/BelongsToCompany.php scopes data per company
  Observers/          LedgerObserver posts journal entries automatically
  Services/           InvoiceCalculator (GST maths), Ledger, NumberSeries, AuditLog,
                      CustomerPortal, PaymentReminders, RecurringInvoiceService, ...
config/khataflow.php  Permissions, default roles, tax rates, units, accounts, numbering
database/
  migrations/         All tables
  seeders/            States, permissions
resources/
  js/pages/           React screens (invoices, bills, reports, organization, portal ...)
  js/components/      Shared UI (line-items editor, sidebar, form fields ...)
  js/lib/             invoice-math.ts (same GST maths as PHP), money.ts (Indian format)
  views/pdf/          Invoice / estimate / credit note PDF templates
  views/mail/         Email templates
routes/web.php        All URLs
routes/console.php    Artisan commands and schedule
tests/                Feature and unit tests
```

---

## Key design decisions

- **Multi-company isolation:** every business model uses the `BelongsToCompany` trait, a global scope that filters all queries by the current company.
- **Money in paise:** totals are calculated as integers to avoid floating-point rounding errors.
- **GST:** CGST + SGST for same-state supply, IGST for inter-state, SEZ and export.
- **Document numbering:** per financial year (e.g. `INV-2026-27/0001`), using a locked row so two users never get the same number.
- **Double-entry ledger:** invoices, bills, payments, expenses and credit notes post journal entries automatically through an observer.
- **Audit log:** records who created, changed or deleted what, with old and new values.
- **Customer portal:** private link per customer; only a SHA-256 hash of the token is used for lookup.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| `SQLSTATE[HY000] [2002] Connection refused` | Docker Desktop is not running; start it, then `docker start mysql-dev` |
| Page shows old design | Run `npm run build` (or `npm run dev`) and press Ctrl+F5 |
| `Vite manifest not found` | Run `npm run build` |
| Uploaded files / logo not visible | Run `php artisan storage:link` |
| Recurring invoices / reminders not created | `php artisan schedule:work` must be running |
| Emails not received | `MAIL_MAILER=log` — check `storage/logs/laravel.log` or set SMTP |
| New permission not showing | `php artisan khataflow:sync-permissions` |

---

## Not built yet

Multi-currency, multiple branches, GST e-invoicing (IRN/QR) and e-way bills, refunds and customer credit balances, reverse charge, opening balances posted to the ledger, AI features (bill scanning, "ask your books").
