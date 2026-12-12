# AASL Taxi System (MeterGo)

A PHP MVC + Tailwind CSS web application for managing airport taxi fleet operations, driver & vehicle onboarding, and vehicle revenue licence payments. Built with **zero Composer dependencies**, a parameterized **Query Builder / Active-Record Model layer (no raw SQL in application code)**, and hardened authentication security.

---

## Features

- **Front Landing Page (`/`)** — Quick access to direct NIC licence payments, Driver Portal, Admin/Operator Portal, and Taxi Bookings.
- **Public Driver Licence Payment (`/pay`)** — 4-step NIC verification, multi-month period selection, fee & late-fee breakdown, and printable PDF receipt (**no login required**).
- **Operator Workspace (`/operator/*`)** — Sign in via `/admin/login` using an `OPERATOR` account:
  - Live operations dashboard (`/operator/dashboard`) with revenue analytics, recent billing table (search, filters, pagination), and activity feed.
  - **Drivers & Owners Directory (`/operator/drivers`)** with `All / Drivers / Owners` tabs, pop-up **Register** & **Edit** modals, and **Activate / Deactivate** actions.
  - **Vehicles Directory (`/operator/vehicles`)** with type/status filters, pop-up **Register** & **Edit** modals, and **Activate / Deactivate** actions.
- **Admin Dashboard (`/admin/dashboard`)** — Protected fleet overview for `ADMIN` accounts.
- **Driver Portal (`/driver/dashboard`)** — Verified driver profile, assigned vehicle details, and direct link to fee payments.
- **Taxi Bookings (`/bookings`)** — Starter dispatch listing, booking creation form with fare preview, and booking detail page (automatically falls back to sample mode if MySQL is offline).

### Security Highlights
- **Zero raw SQL** in controllers, services, and models (`Core\QueryBuilder` + `Core\Model` with strict identifier validation, `$fillable` mass-assignment whitelists, and native PDO prepared statements).
- **Strong password hashing** using Argon2id (or bcrypt cost 12) with automatic upgrade of legacy/seeded hashes.
- **CSRF protection** (`_token`) on every login, registration, update, toggle, and `POST /logout` form.
- **Brute-force protection** via file-locked sliding-window rate limiter (`Core\RateLimiter`: 5 failed attempts per 15 min per account/IP).
- **Hardened sessions & HTTP headers** (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`, session ID regeneration, 30-min idle / 8-hr absolute timeout, User-Agent fingerprint, CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`).
- **Structured auth audit logging** in `storage/logs/auth.log` (gitignored; never logs passwords or tokens).

---

## Requirements

- **PHP 8.0+** with `pdo_mysql` extension enabled
- **MySQL 8.0+ / MariaDB** (e.g., MySQL Workbench or XAMPP)
- **Node.js 18+** *(optional — only needed when editing Tailwind CSS classes)*

---

## Quick Start

### 1. Configure Environment Variables
Copy `.env.example` to `.env` (already ignored by Git) and enter your MySQL Workbench credentials:

```powershell
Copy-Item .env.example .env
```

Edit `.env`:

```env
APP_NAME="AASL Taxi System"
APP_ENV=development
APP_DEBUG=true
APP_TIMEZONE=Asia/Colombo

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=taxi
DB_USER=root
DB_PASS=your_mysql_password
```

### 2. Import the Database in MySQL Workbench
1. Open **MySQL Workbench** and connect to your MySQL server.
2. Execute `database/taxi_clean_mysql_schema.sql` (`File → Open SQL Script... → Execute ⚡`) to create the `taxi` database and tables.
3. Execute `database/taxi_sample_data.sql` to populate sample records (including hashed `user_account` entries for staff and drivers).
4. *(Optional)* Execute `database/migrations/001_add_driver_owner_activestate.sql` to add an `activestate` column to `Driver` and `Owner` for direct activate/deactivate persistence.

### 3. Verify Database Connection

```powershell
php scripts/test-db.php
```

*(If you have any legacy plaintext passwords in `user_account`, hash them immediately with:)*

```powershell
php scripts/migrate-passwords.php
```

### 4. Run the Application

From the project root:

```powershell
php -S localhost:8000 -t public public/index.php
```

Open `http://localhost:8000/` in your browser.

> **XAMPP / Apache:** Point your DocumentRoot / VirtualHost to `public/` (or access via `http://localhost/<folder>/public/` — `public/.htaccess` handles clean URLs).

### Testing on a Mobile Device (Same Wi-Fi)
1. Start the server bound to all interfaces:
   ```powershell
   php -S 0.0.0.0:8000 -t public public/index.php
   ```
2. Find your PC's Wi-Fi IPv4 address using `ipconfig`.
3. Open `http://<YOUR_PC_IP>:8000/` on your phone (allow TCP port `8000` in Windows Firewall if prompted).

---

## Routes & Seeded Accounts

### Key URLs

| Route | Access | Description |
|---|---|---|
| `/` | Public | Front landing page |
| `/pay` | Public | 4-step Driver Revenue Licence Payment (NIC lookup) |
| `/driver/login` | Public | Driver Portal sign-in |
| `/driver/dashboard` | `DRIVER` | Driver profile & assigned vehicle |
| `/admin/login` | Public | Staff sign-in (`ADMIN` → `/admin/dashboard`, `OPERATOR` → `/operator/dashboard`) |
| `/admin/dashboard` | `ADMIN` | Fleet operations summary |
| `/operator/dashboard` | `OPERATOR` | Operator dashboard, recent bills & analytics |
| `/operator/drivers` | `OPERATOR` | Drivers & Owners directory + pop-up register/edit modals |
| `/operator/vehicles` | `OPERATOR` | Vehicles directory + pop-up register/edit modals |
| `/bookings` | Public | Taxi bookings list & creation |
| `/health/db` | Dev (`APP_DEBUG=true`) | JSON database connection diagnostic |

### Seeded Test Credentials (`database/taxi_sample_data.sql`)

| Portal | Login URL | Username / Identifier | Password |
|---|---|---|---|
| Admin | `/admin/login` | `admin` | `admin123` |
| Operator | `/admin/login` | `operator1` or `operator2` | `oper123` |
| Driver | `/driver/login` | `DRV001` (or `0774128890` / `199421801452`) | `driver123` |
| Public Payment | `/pay` | NIC: `199421801452`, `881234567V`, `199012345678` | *(none)* |

> **Note:** `DRV005` is seeded with `suspendState = 1` so you can test suspended-driver login blocking.

---

## Tailwind CSS & CLI Scripts

```powershell
# One-time minified Tailwind build
npm run css:build

# Watch Tailwind classes while editing views
npm run css:watch

# Test .env -> MySQL connection
php scripts/test-db.php

# Hash any plaintext passwords in user_account
php scripts/migrate-passwords.php

# Generate a password_hash() value for manual SQL inserts
php scripts/hash-password.php "YourPasswordHere"
```

---

## Project Structure

```text
Taxi System/
├── app/
│   ├── Controllers/
│   │   ├── AdminController.php          # Admin dashboard
│   │   ├── AuthController.php           # Admin/Operator & Driver login, POST /logout
│   │   ├── BookingController.php        # Bookings CRUD
│   │   ├── DriverController.php         # Driver dashboard
│   │   ├── HomeController.php           # Front page & /health/db
│   │   ├── OperatorController.php       # Operator dashboard, Drivers/Owners & Vehicles CRUD
│   │   └── PaymentController.php        # Public NIC payment & receipt endpoints
│   ├── Models/
│   │   ├── ActivationLog.php            # QueryBuilder model (`Activation_log`)
│   │   ├── BillDetail.php               # QueryBuilder model (`BillDetail`)
│   │   ├── Booking.php                  # Bookings model (MySQL + sample fallback)
│   │   ├── Driver.php                   # QueryBuilder model (`Driver`)
│   │   ├── DriverPayment.php            # Payment calculation, month grid & receipts
│   │   ├── Owner.php                    # QueryBuilder model (`Owner`)
│   │   ├── Pasenger.php                 # QueryBuilder model (`Pasenger`)
│   │   ├── UserAccount.php              # QueryBuilder model (`user_account`)
│   │   └── Vehicle.php                  # QueryBuilder model (`Vehicle`)
│   ├── Services/
│   │   └── AuthService.php              # Hardened role-based auth & rate limiting
│   └── Views/
│       ├── admin/dashboard.php
│       ├── bookings/                    # index.php, create.php, show.php
│       ├── driver/dashboard.php
│       ├── layouts/main.php
│       ├── operator/
│       │   ├── partials/                # sidebar.php, form_helpers.php
│       │   ├── dashboard.php
│       │   ├── drivers.php              # Drivers & Owners directory + modals
│       │   ├── vehicles.php             # Vehicles directory + modals
│       │   ├── driver_owner_register.php
│       │   └── vehicle_register.php
│       ├── payment/                     # index.php, receipt.php
│       ├── admin_login.php
│       ├── driver_login.php
│       └── home.php
├── config/
│   ├── app.php
│   ├── database.php
│   └── database.local.php.example
├── core/
│   ├── Controller.php                   # View rendering, CSRF, JSON, requireRole()
│   ├── Database.php                     # PDO MySQL connection manager
│   ├── Env.php                          # Zero-dependency .env parser
│   ├── Model.php                        # Base Active-Record model
│   ├── QueryBuilder.php                 # Parameterized fluent query builder
│   ├── RateLimiter.php                  # File-locked login rate limiter
│   ├── Router.php                       # Route dispatcher
│   └── Security.php                     # Sessions, headers, hashing, audit log
├── database/
│   ├── migrations/
│   │   └── 001_add_driver_owner_activestate.sql
│   ├── taxi_clean_mysql_schema.sql
│   └── taxi_sample_data.sql
├── public/
│   ├── assets/
│   │   ├── css/                         # home.css, login.css, operator.css, operator-forms.css, payment.css
│   │   ├── img/                         # login-bg.jpg
│   │   ├── js/                          # login.js, operator.js, operator-forms.js, payment.js
│   │   ├── vendor/tailwind/tailwind.css
│   │   └── app.js
│   ├── .htaccess
│   └── index.php                        # Front controller & PSR-4 autoloader
├── routes/
│   └── web.php
├── scripts/
│   ├── hash-password.php
│   ├── migrate-passwords.php
│   └── test-db.php
├── src/input.css
├── storage/                             # Runtime logs & rate limits (gitignored)
├── .env.example
├── package.json
└── tailwind.config.js
```
