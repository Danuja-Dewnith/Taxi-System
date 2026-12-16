# AASL Taxi System (MeterGo)

A PHP MVC + Tailwind CSS web application for managing airport taxi fleet operations, owner/driver/vehicle onboarding, and vehicle revenue licence payments. Built with **zero Composer dependencies**, a parameterized **Query Builder / Active-Record Model layer (no raw SQL in application code)**, **same-URL adaptive mobile views** for drivers, and hardened authentication security.

---

## Features

- **Front Landing Page (`/`)** — Quick access to direct NIC licence payments, Driver Portal, Admin/Operator Portal, and Taxi Bookings.
- **Public Driver Licence Payment (`/pay`)** — 4-step NIC verification, multi-month period selection, fee & late-fee breakdown, and printable PDF receipt (**no login required**), with a dedicated mobile UI served automatically on phones at the same URL.
- **Same-URL Mobile Driver Experience** — Automatically detects mobile phones (`Sec-CH-UA-Mobile` / `User-Agent`, plus `?view=mobile|desktop|auto` preview override) to serve dedicated mobile views on `/driver/login`, `/driver/first-login`, `/driver/dashboard`, `/driver/payments`, `/driver/trips`, `/driver/profile`, and `/pay`.
- **Automatic Driver Accounts & First-Login Setup (`/driver/first-login`)** — Registering a driver automatically creates a `user_account` linked by `driver_id` using the driver's **NIC number** as both initial username and password. On first sign-in, drivers are guided to set a new password and optional custom username before accessing their dashboard.
- **Operator Workspace (`/operator/*`)** — Sign in via `/admin/login` using an `Operator` or `ASA_USER` account:
  - **Operations Dashboard (`/operator/dashboard`)** — Revenue analytics, recent billing table (search, filters, pagination), and live activity feed.
  - **Owners Directory (`/operator/owners`)** — Separate owners management with pop-up Register & Edit modals (2-part address: `address1` + `address2`, primary & secondary contact), and Activate / Deactivate actions.
  - **Drivers Directory (`/operator/drivers`)** — Separate drivers management linked to registered owners (`owner_id`), 2-part address, automatic NIC portal account provisioning, Edit modal, and Activate / Deactivate (syncs `user_account.is_active`).
  - **Vehicles Directory (`/operator/vehicles`)** — Linked to `owner`, `driver` (with Owner → Driver cascade filtering for composite FK safety), `turn` (select existing or create inline), and `taxigroups`, supporting `AC`/`NON-AC`, `capacity` (`F0`–`F3`), `area` (`R`/`D`), permit dates, status, and remarks.
- **Admin Dashboard (`/admin/dashboard`)** — Protected fleet overview for `ADMIN`, `ASA_SUP`, and `DUTY_MANAGER` accounts.
- **Driver Portal (`/driver/dashboard`, `/driver/payments`, `/driver/trips`, `/driver/profile`)** — Verified driver profile, assigned vehicle & turn details, payment/trip history, and quick licence fee payment.
- **Taxi Bookings (`/bookings`)** — Starter dispatch listing, booking creation form with fare preview, and booking detail page (automatically falls back to sample mode if MySQL is offline).

### Security Highlights
- **Zero raw SQL** in controllers, services, and models (`Core\QueryBuilder` + `Core\Model` with strict identifier validation, `$fillable` mass-assignment whitelists, and native PDO prepared statements).
- **Strong password hashing** using salted SHA-512 (`$6$`, 100,000 rounds) with automatic upgrade of older hashes (PBKDF2, bcrypt, Argon2id) on login.
- **CSRF protection** (`_token`) on every login, first-login setup, registration, update, toggle, and `POST /logout` form.
- **Brute-force protection** via file-locked sliding-window rate limiter (`Core\RateLimiter`: 5 failed attempts per 15 min per account/IP).
- **Hardened sessions & HTTP headers** (`HttpOnly`, `SameSite=Lax`, `use_strict_mode`, session ID regeneration, 30-min idle / 8-hr absolute timeout, User-Agent fingerprint, CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`).
- **Structured auth audit logging** in `storage/logs/auth.log` (gitignored; never logs passwords or tokens).

---

## Requirements

- **PHP 8.0+** with `pdo_mysql` extension enabled
- **MySQL 8.0+ / 9.x or MariaDB** (e.g., MySQL Workbench or XAMPP)
- **Node.js 18+** *(optional — only needed when editing Tailwind CSS classes)*

---

## Quick Start (For Team Members)

### 1. Configure Environment Variables
Copy `.env.example` to `.env` (already ignored by Git) and enter your local MySQL credentials:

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

### 2. Import the Full Database (Single Script)
Import **`database/taxi_full_team_setup.sql`** — this single script creates the `taxi` database, all 27 tables (including the normalized `owner`, `driver`, `turn`, `vehicle`, `taxigroups`, and `user_account` tables with all foreign keys), and ready-to-use seed data with working hashed login accounts:

- **MySQL Workbench:** `File → Open SQL Script...` → select `database/taxi_full_team_setup.sql` → click **Execute** (⚡).
- **Command Line:**
  ```powershell
  mysql -u root -p < database/taxi_full_team_setup.sql
  ```

### 3. Verify Database Connection

```powershell
php scripts/test-db.php
```

### 4. Run the Application

From the project root:

```powershell
php -S localhost:8000 -t public public/index.php
```

Open `http://localhost:8000/` in your browser.

> **XAMPP / Apache:** Point your DocumentRoot / VirtualHost to `public/` (or access via `http://localhost/<folder>/public/` — `public/.htaccess` handles clean URLs).

### Testing Mobile Views (Phone or Laptop)
- **On a phone (same Wi-Fi):**
  1. Start the server bound to all interfaces:
     ```powershell
     php -S 0.0.0.0:8000 -t public public/index.php
     ```
  2. Find your PC's Wi-Fi IPv4 address using `ipconfig`.
  3. Open `http://<YOUR_PC_IP>:8000/driver/login` or `http://<YOUR_PC_IP>:8000/pay` on your phone (allow TCP port `8000` in Windows Firewall if prompted).
- **Previewing mobile on a laptop:**
  - Append `?view=mobile` (e.g., `http://localhost:8000/driver/login?view=mobile` or `/pay?view=mobile`) to force the mobile layout via cookie.
  - Append `?view=desktop` for desktop layout, or `?view=auto` to return to automatic device detection.

---

## Routes & Seeded Accounts

### Key URLs

| Route | Access | Description |
|---|---|---|
| `/` | Public | Front landing page |
| `/pay` | Public | 4-step Driver Revenue Licence Payment (desktop & mobile views on same URL) |
| `/driver/login` | Public | Driver Portal sign-in (desktop & mobile views on same URL) |
| `/driver/first-login` | `DRIVER` | Mandatory first-login username & password setup (desktop & mobile) |
| `/driver/dashboard` | `DRIVER` | Driver profile & assigned vehicle/turn (desktop & mobile) |
| `/driver/payments` | `DRIVER` | Mobile driver payment history |
| `/driver/trips` | `DRIVER` | Mobile driver trip history |
| `/driver/profile` | `DRIVER` | Mobile driver profile & preferences |
| `/admin/login` | Public | Staff sign-in (`Operator`/`ASA_USER` → `/operator/dashboard`; `ADMIN`/`ASA_SUP`/`DUTY_MANAGER` → `/admin/dashboard`) |
| `/admin/dashboard` | Admin roles | Fleet operations summary |
| `/operator/dashboard` | Operator roles | Operator dashboard, recent bills & analytics |
| `/operator/owners` | Operator roles | Owners directory + Register / Edit / Activate-Deactivate modals |
| `/operator/drivers` | Operator roles | Drivers directory + Register (auto NIC login) / Edit / Activate-Deactivate |
| `/operator/vehicles` | Operator roles | Vehicles directory + Owner→Driver cascade, Turn & TaxiGroup assignment |
| `/bookings` | Public | Taxi bookings list & creation |
| `/health/db` | Dev (`APP_DEBUG=true`) | JSON database connection diagnostic |

### Seeded Test Credentials (`database/taxi_full_team_setup.sql`)

| Portal | Login URL | Username / Identifier | Password | Role / Notes |
|---|---|---|---|---|
| Operator | `/admin/login` | `operator` or `asa001` | `oper123` | `Operator` / `ASA_USER` → `/operator/dashboard` |
| Admin | `/admin/login` | `admin`, `asa_sup01`, or `manager01` | `admin123` | `ADMIN` / `ASA_SUP` / `DUTY_MANAGER` → `/admin/dashboard` |
| Driver (Active) | `/driver/login` | `kamal` *(or NIC `199421801452`)* | `driver123` | Active driver + Sedan (`WP CAB-4821`) |
| Driver (Active) | `/driver/login` | `nimal` *(or NIC `881234567V`)* | `driver123` | Active driver + Mini (`WP CAE-9034`) |
| Driver (First Login) | `/driver/login` | `199012345678` | `199012345678` | `must_change_credentials = 1` → redirects to `/driver/first-login` |
| Driver (Suspended) | `/driver/login` | `dinesh` *(or NIC `198734509876`)* | `driver123` | Blocked (suspended vehicle test) |
| Public Payment | `/pay` | NIC: `199421801452`, `881234567V`, `199012345678` | *(none)* | No login required |

> **Newly Registered Drivers:** Whenever an operator adds a driver on `/operator/drivers`, the driver's initial username and password are automatically set to their **NIC number** (`must_change_credentials = 1`).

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

# Generate a salted SHA-512 hash value for manual SQL inserts
php scripts/hash-password.php "YourPasswordHere"
```

---

## Project Structure

```text
Taxi System/
├── app/
│   ├── Controllers/
│   │   ├── AdminController.php          # Admin dashboard
│   │   ├── AuthController.php           # Staff & Driver login, /driver/first-login, POST /logout
│   │   ├── BookingController.php        # Bookings CRUD
│   │   ├── DriverController.php         # Driver dashboard, mobile payments/trips/profile
│   │   ├── HomeController.php           # Front page & /health/db
│   │   ├── OperatorController.php       # Operator dashboard, Owners, Drivers & Vehicles CRUD
│   │   └── PaymentController.php        # Public NIC payment & receipt endpoints
│   ├── Models/
│   │   ├── ActivationLog.php            # QueryBuilder model (`activation_log`)
│   │   ├── BillDetail.php               # QueryBuilder model (`billdetail`)
│   │   ├── Booking.php                  # Bookings model (MySQL + sample fallback)
│   │   ├── Driver.php                   # QueryBuilder model (`driver`)
│   │   ├── DriverPayment.php            # Payment calculation, month grid & receipts
│   │   ├── Owner.php                    # QueryBuilder model (`owner`)
│   │   ├── Pasenger.php                 # QueryBuilder model (`pasenger`)
│   │   ├── TaxiGroup.php                # QueryBuilder model (`taxigroups`)
│   │   ├── Turn.php                     # QueryBuilder model (`turn`)
│   │   ├── UserAccount.php              # QueryBuilder model (`user_account`)
│   │   └── Vehicle.php                  # QueryBuilder model (`vehicle`)
│   ├── Services/
│   │   ├── AuthService.php              # Hardened role-based auth, rate limiting & first-login setup
│   │   ├── DriverPortalData.php         # Driver portal history/summary data helper
│   │   └── MobileUi.php                 # Shared mobile UI SVG/tag/formatting helpers
│   └── Views/
│       ├── admin/dashboard.php
│       ├── bookings/                    # index.php, create.php, show.php
│       ├── driver/
│       │   ├── mobile/                  # login.php, first_login.php, Dashboard.php, PaymentHistory.php, TripHistory.php, Profile.php, partials/
│       │   ├── dashboard.php
│       │   └── first_login.php
│       ├── layouts/main.php
│       ├── operator/
│       │   ├── partials/                # sidebar.php, form_helpers.php
│       │   ├── dashboard.php
│       │   ├── owners.php               # Owners directory + Register/Edit modals
│       │   ├── drivers.php              # Drivers directory + Register/Edit modals
│       │   ├── vehicles.php             # Vehicles directory + Register/Edit modals
│       │   ├── driver_owner_register.php
│       │   └── vehicle_register.php
│       ├── payment/
│       │   ├── mobile/index.php         # Dedicated mobile 4-step payment UI
│       │   ├── index.php
│       │   └── receipt.php
│       ├── admin_login.php
│       ├── driver_login.php
│       └── home.php
├── config/
│   ├── app.php
│   ├── database.php
│   └── database.local.php.example
├── core/
│   ├── Controller.php                   # View rendering, device detection, CSRF, JSON, requireRole()
│   ├── Database.php                     # PDO MySQL connection manager
│   ├── Env.php                          # Zero-dependency .env parser
│   ├── Model.php                        # Base Active-Record model
│   ├── QueryBuilder.php                 # Parameterized fluent query builder
│   ├── RateLimiter.php                  # File-locked login rate limiter
│   ├── Router.php                       # Route dispatcher
│   └── Security.php                     # Sessions, headers, hashing, audit log
├── database/
│   ├── migrations/
│   │   ├── 001_add_driver_owner_activestate.sql
│   │   └── 002_update_user_account_driver_first_login.sql
│   ├── taxi_full_team_setup.sql         # Complete single-file schema + seed setup for teammates
│   ├── taxi_clean_mysql_schema.sql      # Legacy base schema
│   └── taxi_sample_data.sql             # Legacy sample data
├── public/
│   ├── assets/
│   │   ├── css/                         # home.css, login.css, mobile-login.css, mobile-driver.css, mobile-payment.css, operator.css, operator-forms.css, payment.css
│   │   ├── img/                         # login-bg.jpg, mobile-login-bg.png
│   │   ├── js/                          # login.js, mobile-driver.js, operator.js, operator-forms.js, payment.js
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
