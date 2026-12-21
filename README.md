# AASL Taxi Go (Taxi Management System)

A PHP MVC + Tailwind CSS web application for managing airport taxi fleet operations, unified owner/driver/vehicle onboarding, PAX billing & turn-cycle dispatch, RFID turn activation, and monthly vehicle revenue licence payments. Built with **zero Composer dependencies**, a parameterized **Query Builder / Active-Record model layer**, **same-URL adaptive mobile views** for drivers, owners, and payments, and hardened authentication security.

---

## Features

- **Front Landing Page (`/`)** — Entry point for licence payments, Driver Portal, Owner Portal, and Admin/Operator Portal.
- **Public Licence Payment (`/pay`)** — 3-step rolling 1-month revenue licence payment powered by PayHere, with dedicated mobile views served automatically at the same URL. Anonymous visitors verify with **NIC + Vehicle Registration Number** (rate-limited, with masked name/NIC and no exposed phone numbers); signed-in drivers and owners can verify their own account directly.
- **Same-URL Mobile Experience** — Detects mobile devices (`Sec-CH-UA-Mobile` / `User-Agent`, plus `?view=mobile|desktop|auto` override) to serve mobile layouts for `/driver/*`, `/owner/*`, and `/pay`.
- **Automatic Portal Accounts & First-Login Setup** — Completing the 3-step registration creates `user_account` logins for both the Owner and Driver using their **NIC** as initial username and password (`must_change_credentials = 1`). On first login they are directed to `/driver/first-login` or `/owner/first-login` to set a new password and optional custom username.
- **Operator Workspace (`/operator/*`)** — Sign in via `/admin/login` using an `OPERATOR` or `ASA_USER` account:
  - **Operations Dashboard (`/operator/dashboard`)** — Revenue analytics, recent billing table, quick actions, and live activity feed.
  - **Issue Bill to PAX (`/operator/pax-bill`)** — Turn-cycle queue dispatch (`CycleService`, enforcing the per-vehicle `monthlyincome` benchmark cap against `month_income`), server-calculated fares (`BillPricing`, with the F3 surcharge applied only when **Special Request** is enabled), RFID / manual return check-in, and printable bills.
  - **Bill History & Cancellation (`/operator/bills`, `/operator/bills/{id}`)** — Search/filter bills, view/print receipts, and cancel bills with a reason (recording `cancelbill` and automatically returning the vehicle's turn and cycle slot if it is still inactive on that trip).
  - **Manual Payment (`/operator/manual-payment`)** — Counter-side licence fee lookup, settlement, and receipt printing.
  - **Sale End & Shift Sales (`/operator/sale-end`)** — Start the first shift, monitor live shift totals/operators, close shifts (auto-opening the next shift), and record manual downtime sales.
  - **Vehicle Registration (`/operator/vehicle-reg`)** — Unified 3-step registration wizard (**Owner → Driver → Vehicle & Auto Turn**), full details View modal, atomic Edit modal (Owner, Driver, Vehicle, and Turn), Activate/Deactivate, and Suspend/Unsuspend. New vehicles are automatically placed at the back of the active turn queue.
- **Driver Portal (`/driver/*`)** — Dashboard, payments, trip history, and profile.
- **Owner Portal (`/owner/*`)** — Dashboard, vehicles, drivers, payments, trip history, and profile.
- **Admin Dashboard & Shift Approvals (`/admin/dashboard`, `/admin/sales`)** — Fleet overview, per-vehicle monthly income benchmark management (`POST /admin/monthly-income` for `ADMIN`/`DUTY_MANAGER`), and multi-step shift sales approval chain (`closed → ASA_SUP → DUTY_MANAGER → SYNC → synced`).
- **Bookings (`billdetail`)** — Passenger taxi bookings/trips are stored in the `billdetail` table alongside `passenger` and `cancelbill` (the starter `/bookings` view still exists separately).

### Security & Integrity Highlights
- **Separate auth tables**: `admin_user_account` for staff (`ADMIN`, `OPERATOR`, `ASA_USER`, `ASA_SUP`, `DUTY_MANAGER`) and `user_account` for `DRIVER` / `OWNER` accounts.
- **Database-enforced 1:1 relationships**: unique constraints on `driver.owner_id`, `vehicle.owner_id`, `vehicle.driver_id`, `vehicle.turn_id`, `vehicle.registration_no`, and `vehicle.rfid_uid`.
- **Strong password hashing**: salted SHA-512 (`$6$`, 100,000 rounds) with automatic upgrade on login.
- **CSRF protection** (`_token` / `X-CSRF-Token`) on state-changing forms and JSON endpoints.
- **Sliding-window rate limiter** (`Core\RateLimiter`) protecting login attempts and `/pay/verify` lookups.
- **Hardened sessions & HTTP headers**: `HttpOnly`, `SameSite=Lax`, `use_strict_mode`, session ID regeneration, idle/absolute timeouts, User-Agent fingerprint, CSP, `X-Frame-Options: DENY`, and `X-Content-Type-Options: nosniff`.
- **Audit & activity logs**: structured auth audit log in `storage/logs/auth.log` plus database `user_activity_log`.

---

## Requirements

- **PHP 8.0+** with the `pdo_mysql` extension enabled
- **MySQL 8.0+ / 9.x** (e.g., MySQL Workbench or XAMPP)
- **Standalone Tailwind CSS CLI** (`tailwindcss.exe` in project root, only needed when editing CSS utility classes)

---

## Quick Start

### 1. Configure Environment Variables
Copy `.env.example` to `.env` (ignored by Git) and fill in your local settings:

```powershell
Copy-Item .env.example .env
```

```env
APP_NAME="AASL Taxi Go"
APP_ENV=development
APP_DEBUG=true
APP_TIMEZONE=Asia/Colombo
APP_HOST=127.0.0.1
APP_PORT=8000

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=taxi_f
DB_USER=root
DB_PASS=your_mysql_password

# PayHere Payment Gateway (Sandbox / Live)
APP_URL=http://localhost:8000
PAYHERE_SANDBOX=true
PAYHERE_MERCHANT_ID=
PAYHERE_MERCHANT_SECRET=

# Optional shared secret for hardware / IoT RFID gate scanner (POST /api/rfid/activate)
RFID_API_KEY=
```

### 2. Import the Database (`taxi_f`)

#### Fresh setup (creates/resets `taxi_f` with schema + seed data)
Import **`database/taxi_f_setup.sql`** via MySQL Workbench (`File → Open SQL Script...` → **Execute**) or CLI:

```powershell
mysql -u root -p < database/taxi_f_setup.sql
```

*(Optional)* Load the full destination rate list if needed:

```powershell
mysql -u root -p taxi_f < database/destinations_seed.sql
```

#### Upgrading an existing `taxi_f` database
Run any pending idempotent scripts in `database/migrations/` in numeric order (`001` through `009`), including:
- `007_add_vehicle_rfid_uid.sql` — adds `vehicle.rfid_uid`
- `008_enforce_one_to_one_unique_keys.sql` — adds 1:1 unique keys on `driver` and `vehicle`
- `009_shift_sales.sql` — adds `shift_type`, `shift_sale`, `shift_operator`, default shift types (`A`–`D`), and `sync01` (`SYNC`) login

### 3. Verify Database Connection

```powershell
php scripts/test-db.php
```

### 4. Run the Application

```powershell
php scripts/serve.php
```

Or run PHP's built-in server directly from the project root:

```powershell
php -S localhost:8000 -t public public/index.php
```

Open `http://localhost:8000/` in your browser.

> **XAMPP / Apache:** Point your `DocumentRoot` / VirtualHost to `public/` (`public/.htaccess` handles clean URLs).

### Testing Mobile Views
- **On a phone (same Wi-Fi):** run `php -S 0.0.0.0:8000 -t public public/index.php`, find your PC's IPv4 via `ipconfig`, and open `http://<YOUR_PC_IP>:8000/driver/login` (or `/owner/login`, `/pay`).
- **On a laptop:** append `?view=mobile`, `?view=desktop`, or `?view=auto` to the URL.

---

## Routes & Seeded Accounts

### Key URLs

| Route | Access | Description |
|---|---|---|
| `/` | Public | Front landing page |
| `/pay` | Public | 3-step licence payment (NIC + vehicle plate for anonymous visitors; desktop & mobile) |
| `/driver/login` | Public | Driver Portal sign-in (desktop & mobile) |
| `/driver/first-login` | `DRIVER` | First-login username & password setup |
| `/driver/dashboard`, `/payments`, `/trips`, `/profile` | `DRIVER` | Driver portal views |
| `/owner/login` | Public | Owner Portal sign-in (desktop & mobile) |
| `/owner/first-login` | `OWNER` | First-login username & password setup |
| `/owner/dashboard`, `/vehicles`, `/drivers`, `/payments`, `/trips`, `/profile` | `OWNER` | Owner portal views |
| `/admin/login` | Public | Staff sign-in (`OPERATOR`/`ASA_USER` → `/operator/dashboard`; `ADMIN`/`ASA_SUP`/`DUTY_MANAGER` → `/admin/dashboard`) |
| `/admin/dashboard` | Admin roles | Fleet operations overview |
| `/admin/sales` | Admin roles | Multi-step shift sales approvals (`ASA_SUP` → `DUTY_MANAGER` → `SYNC`) |
| `/operator/dashboard` | Operator roles | Dashboard, recent bills & analytics |
| `/operator/pax-bill` | Operator roles | Issue PAX bills (requires an open shift), turn queue & RFID check-in |
| `/operator/bills`, `/operator/bills/{id}` | Operator roles | Bill history, printable bill & cancel action (`POST /operator/bills/{id}/cancel`, open shift only) |
| `/operator/manual-payment` | Operator roles | Counter licence payment & receipt |
| `/operator/sale-end` | Operator roles | Live shift summary, Close Shift (auto-opens next), & manual downtime sales |
| `/operator/vehicle-reg` | Operator roles | Unified Owner/Driver/Vehicle registration, view, edit & status controls |
| `/bookings` | Operator / Admin | Taxi bookings list, create & detail |
| `/api/rfid/activate` | RFID API Key | Hardware gate RFID activation endpoint |
| `/health/db` | Dev (`APP_DEBUG=true`) | JSON database health check |

### Seeded Test Credentials (`database/taxi_f_setup.sql`)

| Portal | Login URL | Username / Identifier | Password | Notes |
|---|---|---|---|---|
| Operator | `/admin/login` | `operator` or `asa001` | `oper123` | `OPERATOR` / `ASA_USER` |
| Admin | `/admin/login` | `admin`, `asa_sup01`, or `manager01` | `admin123` | `ADMIN` / `ASA_SUP` / `DUTY_MANAGER` |
| ERP Sync | `/admin/login` | `sync01` | `sync123` | `SYNC` → `/admin/sales` |
| Driver (Active) | `/driver/login` | `kamal` *(or `199421801452`)* | `driver123` | Vehicle `WP CAB-4821` |
| Driver (Active) | `/driver/login` | `nimal` *(or `881234567V`)* | `driver123` | Vehicle `WP CAE-9034` |
| Driver (First Login) | `/driver/login` | `199012345678` | `199012345678` | Redirects to `/driver/first-login` |
| Driver (Suspended) | `/driver/login` | `dinesh` *(or `198734509876`)* | `driver123` | Blocked (suspended vehicle test) |
| Owner (Active) | `/owner/login` | `sunil` *(or `197512304512`)* | `owner123` | Vehicle `WP CAB-4821` |
| Owner (Active) | `/owner/login` | `rohan` *(or `782345671V`)* | `owner123` | Vehicle `WP CAE-9034` |
| Owner (First Login) | `/owner/login` | `198109803344` | `198109803344` | Redirects to `/owner/first-login` |
| Public Payment | `/pay` | e.g. NIC `199421801452` + Plate `WP CAB-4821` | *(none)* | Requires NIC + vehicle plate |

---

## CLI Scripts

```powershell
# Start local PHP dev server using .env host/port
php scripts/serve.php

# Test .env -> MySQL connection
php scripts/test-db.php

# Hash any legacy plaintext passwords
php scripts/migrate-passwords.php

# Generate a salted SHA-512 password hash for manual SQL inserts
php scripts/hash-password.php "YourPasswordHere"
```

---

## Project Structure

```text
Taxi System/
├── app/
│   ├── Controllers/          # Admin, Auth, Booking, Driver, Home, Operator, Owner, Payment
│   ├── Models/               # ActivationLog, AdminUserAccount, BillDetail, Booking, CancelBill,
│   │                         # Destination, Driver, DriverPayment, MonthIncome, MonthlyIncomeLimit,
│   │                         # Owner, Pasenger, ShiftOperator, ShiftSale, ShiftType, Turn,
│   │                         # UserAccount, UserActivityLog, Vehicle, VehiclePayments,
│   │                         # VehicleRunCycle, VehicleType
│   ├── Services/             # AuthService, BillPricing, CycleService, DriverPortalData,
│   │                         # MobileUi, OwnerPortalData, PaymentGateway, ShiftSaleService
│   └── Views/                # admin/, bookings/, driver/ (+mobile), layouts/, operator/,
│                             # owner/ (+mobile), payment/ (+mobile), login & home views
├── config/                   # app.php, database.php
├── core/                     # Controller, Database, Env, Model, QueryBuilder, RateLimiter, Router, Security
├── database/
│   ├── migrations/           # 001_*.sql .. 009_*.sql
│   ├── destinations_seed.sql # Optional destination rates seed
│   └── taxi_f_setup.sql      # Full `taxi_f` schema + seed data
├── public/
│   ├── assets/               # css/, img/, js/, vendor/tailwind/, app.js
│   ├── .htaccess
│   └── index.php             # Front controller
├── routes/web.php            # Application routes
├── scripts/                  # serve.php, test-db.php, hash-password.php, migrate-passwords.php
├── src/input.css             # Tailwind CSS entry
├── storage/                  # Runtime logs & rate limits (gitignored)
└── .env.example
```
