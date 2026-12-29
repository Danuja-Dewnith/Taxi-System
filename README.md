# AASL Taxi Go (Taxi Management System)

A PHP MVC + Tailwind CSS web application for managing airport taxi fleet operations, unified owner/driver/vehicle onboarding, PAX billing & turn-cycle dispatch, RFID turn activation, shift sales approvals, and monthly vehicle revenue licence payments. Built with **zero Composer dependencies**, a parameterized **Query Builder / Active-Record model layer**, **same-URL adaptive mobile views** for drivers, owners, and payments, and hardened authentication security.

---

## Features

- **Staff Sign-In Landing Page (`/`)** — `/` renders the staff sign-in portal (`/admin/login`), routing `ASA_USER` accounts to `/operator/dashboard`, `DUTY_MANAGER` accounts to `/duty/approvals`, and other admin roles (`ADMIN`, `ASA_SUP`, `SYNC`) to `/admin/dashboard`.
- **Public Licence Payment (`/pay`)** — 3-step rolling 1-month revenue licence payment powered by PayHere, with dedicated mobile views served automatically at the same URL. Anonymous visitors verify with **NIC + Vehicle Registration Number** (rate-limited, with masked name/NIC and no exposed phone numbers); signed-in drivers and owners can verify their own account directly. Requires each owner's `monthly_fee` to be configured first via `/admin/monthly-fee`.
- **Same-URL Mobile Experience** — Detects mobile devices (`Sec-CH-UA-Mobile` / `User-Agent`, plus `?view=mobile|desktop|auto` override) to serve mobile layouts for `/driver/*`, `/owner/*`, and `/pay`.
- **Automatic Portal Accounts & First-Login Setup** — Completing the 3-step registration creates `user_account` logins for both the Owner and Driver with non-sensitive initial usernames (`OWN-00001` / `DRV-00001`) and initial password equal to their **NIC** (`must_change_credentials = 1`). Users can sign in with their NIC or account ID and are directed to `/driver/first-login` or `/owner/first-login` to set a new password and optional custom username.
- **Operator Workspace (`/operator/*`)** — Sign in via `/admin/login` using an `ASA_USER` account (legacy `OPERATOR` role was consolidated into `ASA_USER` in migration `011`; accounts provisioned with a Service Number complete `/operator/first-login` on first sign-in):
  - **Operations Dashboard (`/operator/dashboard`)** — Revenue analytics, recent billing table, quick actions, and live activity feed.
  - **Issue Bill to PAX (`/operator/pax-bill`)** — Turn-cycle queue dispatch (`CycleService`, enforcing the per-vehicle `monthlyincome` benchmark cap against `month_income`), server-calculated fares (`BillPricing`, base destination fare + extra drops + extra KM from the `settings` table, with no vehicle-type surcharge), RFID / manual return check-in, and printable bills.
  - **Bill History & Cancellation (`/operator/bills`, `/operator/bills/{id}`)** — Search/filter bills, view/print receipts, and cancel bills with a reason (recording `cancelbill` and automatically returning the vehicle's turn and cycle slot if it is still inactive on that trip).
  - **Manual Payment (`/operator/manual-payment`)** — Counter-side licence fee lookup, settlement, and receipt printing.
  - **Sale End & Shift Sales (`/operator/sale-end`)** — Start the first shift, monitor live shift totals/operators, close shifts with separate `system_*` and `manual_*` totals (`SYSTEM`, `MANUAL`, or `COMBINED`, auto-opening the next shift), and record manual downtime book sales.
  - **Vehicle Registration (`/operator/vehicle-reg`)** — Unified 3-step registration wizard (**Owner → Driver → Vehicle & Auto Turn**), full details View modal, atomic Edit modal (Owner, Driver, Vehicle, and Turn), Activate/Deactivate, and Suspend/Unsuspend. New vehicles are automatically placed at the back of the active turn queue.
- **Driver Portal (`/driver/*`)** — Dashboard, payments, trip history, and profile.
- **Owner Portal (`/owner/*`)** — Dashboard, vehicles, drivers, payments, trip history, and profile.
- **Admin Dashboard & Settings (`/admin/*`)** —
  - Fleet operations overview (`/admin/dashboard`).
  - Per-vehicle monthly income benchmark management (`/admin/monthly-benchmark`, `ADMIN` only).
  - Owner monthly licence fee management (`/admin/monthly-fee`, `ADMIN` and `ASA_SUP`).
  - PAX billing rates & limits settings (`/admin/settings`, `ADMIN` and `ASA_SUP`, backed by the `settings` table).
  - Staff/operator account provisioning & management (`/admin/operators`, `ADMIN` and `ASA_SUP`).
  - Operator password resets & Service Number assignment (`/admin/password-resets`, `ADMIN` and `ASA_SUP`).
  - Shift sales approval workflow (`/admin/sale-approvals`, `/admin/sales`): `closed → ASA_SUP → DUTY_MANAGER → SYNC → synced`.
- **Duty Manager Portal (`/duty/*`)** — Dedicated Step 2 shift-sale approval queue (`/duty/approvals`), detail review with approve / send-back to `ASA_SUP` (`/duty/approvals/show`), and executive sales reports (`/duty/reports`).
- **Live DB Turn Cycle Simulator (`/simulator`)** — Admin/Operator-protected live turn-cycle simulator executing real `CycleService` cycle-only operations against `taxi_f` (`vehicle_run_cycle`, `turn.is_active`, `month_income`, `activation_log`, `monthlyincome`) without inserting `billdetail` or shift rows.
- **Bookings (`billdetail`)** — Passenger taxi bookings/trips are stored in the `billdetail` table alongside `passenger` and `cancelbill` (the starter `/bookings` view still exists separately with session fallback if no `bookings` table is present).

### Security & Integrity Highlights
- **Separate auth tables**: `admin_user_account` for staff (`ADMIN`, `ASA_USER`, `ASA_SUP`, `DUTY_MANAGER`, `SYNC`) and `user_account` for `DRIVER` / `OWNER` accounts.
- **Database-enforced 1:1 relationships**: unique constraints on `driver.owner_id`, `vehicle.owner_id`, `vehicle.driver_id`, `vehicle.turn_id`, `vehicle.registration_no`, and `vehicle.rfid_uid`.
- **Strong password hashing**: salted SHA-512 (`$6$`, 100,000 rounds) with automatic upgrade on login (e.g. `sync01` PBKDF2 hash upgrades automatically).
- **Keyed HMAC-SHA-512 NIC hashing**: `owner.nic_number`, `driver.nic_number`, `payments.payer_nic`, and `passenger.nic_number` store `<masked>$<128-char-hmac-sha512>` in existing `VARCHAR(160)` columns using `NIC_HASH_KEY` from `.env`, with non-sensitive `OWN-xxxxx` / `DRV-xxxxx` initial usernames in `user_account`.
- **CSRF protection** (`_token` / `X-CSRF-Token`) on state-changing forms and JSON endpoints.
- **Sliding-window rate limiter** (`Core\RateLimiter`) protecting login attempts and `/pay/verify` lookups.
- **Hardened sessions & HTTP headers**: `HttpOnly`, `SameSite=Lax`, `use_strict_mode`, session ID regeneration, idle/absolute timeouts, live session account revocation check, User-Agent fingerprint, CSP, `X-Frame-Options: DENY`, and `X-Content-Type-Options: nosniff`.
- **Audit & activity logs**: structured auth audit log in `storage/logs/auth.log` plus database `user_activity_log`.

---

## Requirements

- **PHP 8.0+** with the `pdo_mysql` extension enabled
- **MySQL 8.0+ / 9.x** (e.g., MySQL Server, MySQL Workbench, or XAMPP)
- **Standalone Tailwind CSS CLI** (`tailwindcss.exe` in project root, only needed when editing CSS utility classes)

---

## Quick Start

### 1. Configure Environment Variables
Copy `.env.example` to `.env` (ignored by Git) and fill in your local settings:

```powershell
Copy-Item .env.example .env
```

Generate a 64-character hex secret for `NIC_HASH_KEY`:

```powershell
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Update `.env`:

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

# Required secret pepper key for HMAC-SHA-512 NIC hashing (64 hex chars; never change after migrating data)
NIC_HASH_KEY=replace_with_generated_64_hex_chars
```

> **Optional:** If deployed behind a reverse proxy, you can also set `TRUSTED_PROXIES=127.0.0.1,...` so `X-Forwarded-Proto` is trusted.
> **Important:** Always keep `DB_NAME=taxi_f` in `.env` (if unset, `config/database.php` falls back to `taxi_system`). Never rotate or delete `NIC_HASH_KEY` after hashing NIC rows, or existing NIC lookups/logins will no longer match.

### 2. Set Up the Database (`taxi_f`)

#### Option A: Fresh setup (recommended — creates/resets `taxi_f` with all 22 tables + seed data)
`database/taxi_f_setup.sql` already includes every schema change through migration `018` (`settings`, `shift_sale` combined/system/manual columns without `voucher_total`, `owner.monthly_fee`, `admin_user_account.service_no`, `ASA_USER` unification, `Admin`/`Admin123`, and `VARCHAR(160)` NIC columns).

Import via MySQL Workbench (`File → Open SQL Script...` → **Execute**) or CLI:

```powershell
mysql -u root -p < database/taxi_f_setup.sql
```

*(Optional)* Re-run the sample destination rate list if needed (safe to run multiple times):

```powershell
mysql -u root -p taxi_f < database/destinations_seed.sql
```

**Required after importing `taxi_f_setup.sql`:** Hash all seeded plaintext NIC/passport values with your `.env` `NIC_HASH_KEY`:

```powershell
php scripts/migrate-nics.php
```

**Before testing `/pay` or `/operator/manual-payment`:** Seeded owners start with `owner.monthly_fee = NULL`. Sign in as `Admin` (or `asa_sup01`) and configure fees at `/admin/monthly-fee`.

#### Option B: Upgrading an existing `taxi_f` database
Back up your database first, then run any pending scripts in `database/migrations/` in filename order:

| Migration | Target DB | Notes |
|---|---|---|
| `001`–`006` | `taxi` *(legacy)* | Older `taxi` schema migrations — **skip** on `taxi_f` databases created from `taxi_f_setup.sql`. |
| `007_add_vehicle_rfid_uid.sql` | `taxi_f` | Adds `vehicle.rfid_uid` (idempotent). |
| `008_enforce_one_to_one_unique_keys.sql` | `taxi_f` | Adds 1:1 unique keys on `driver` and `vehicle` (idempotent). |
| `009_shift_sales.sql` | `taxi_f` | Creates `shift_type`, `shift_sale`, `shift_operator`, shift types `A`–`D`, and `sync01` (`SYNC`) (idempotent). |
| `010_add_admin_service_no.sql` | `taxi_f` | Adds `admin_user_account.service_no` + unique index *(shares `010_` prefix; idempotent)*. |
| `010_update_admin_login_credentials.sql` | `taxi_f` | Inserts/updates primary admin `Admin` / `Admin123` *(shares `010_` prefix; idempotent)*. |
| `011_unify_operator_to_asa_user.sql` | `taxi_f` | Consolidates legacy `OPERATOR` role into `ASA_USER` (idempotent). |
| `012_add_owner_monthly_fee.sql` | `taxi_f` | Adds `owner.monthly_fee` (idempotent). |
| `013_hash_nic_columns.sql` | `taxi_f` | Widens `owner.nic_number`, `driver.nic_number`, `payments.payer_nic`, and `passenger.nic_number` to `VARCHAR(160)` (idempotent). **Run `php scripts/migrate-nics.php` right after.** |
| `014_create_settings_table.sql` | `taxi_f` | Creates `settings` table and inserts default PAX billing parameters (idempotent). |
| `015_remove_f3_surcharge_setting.sql` | `taxi_f` | Removes legacy `f3_surcharge` from `settings` (idempotent). |
| `016_combined_shift_sales.sql` | `taxi_f` | Adds `COMBINED` sale type, `manual_*` totals columns, and updates `chk_sale_type_cols` (**run once**, after `009`). |
| `017_remove_shift_sale_voucher_total.sql` | `taxi_f` | Drops `shift_sale.voucher_total` (**run once**, after `009`). |
| `018_add_system_columns_to_shift_sale.sql` | `taxi_f` | Adds `system_*` breakdown columns to `shift_sale` (**run once**, after `016`). |

Example CLI execution for pending upgrades (adjust starting number as needed):

```powershell
foreach ($f in @('007','008','009','010','011','012','013','014','015','016','017','018')) {
    Get-ChildItem "database/migrations/${f}_*.sql" | Sort-Object Name | ForEach-Object {
        Write-Host "Running $($_.Name)..."
        cmd /c "mysql -u root -p taxi_f < `"$($_.FullName)`""
    }
}
php scripts/migrate-nics.php
```

> **Note:** `016`, `017`, and `018` are non-idempotent `ALTER TABLE` scripts. Run each of them **once** in order on existing databases that already ran `009_shift_sales.sql`.

### 3. Verify Database Setup

```powershell
php scripts/test-db.php
```

This checks:
- MySQL connection from `.env`
- Presence of all **22** required tables
- `VARCHAR(160)` width on all 4 NIC columns (`owner.nic_number`, `driver.nic_number`, `payments.payer_nic`, `passenger.nic_number`)
- `NIC_HASH_KEY` configuration and whether any NIC rows still need `php scripts/migrate-nics.php`

When `APP_DEBUG=true`, you can also hit `GET http://localhost:8000/health/db` for a JSON health check.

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
| `/` | Public | Staff sign-in landing page (renders `/admin/login`) |
| `/pay` | Public | 3-step licence payment (NIC + vehicle plate for anonymous visitors; desktop & mobile) |
| `/driver/login` | Public | Driver Portal sign-in (desktop & mobile) |
| `/driver/first-login` | `DRIVER` | First-login username & password setup |
| `/driver/dashboard`, `/payments`, `/trips`, `/profile` | `DRIVER` | Driver portal views |
| `/owner/login` | Public | Owner Portal sign-in (desktop & mobile) |
| `/owner/first-login` | `OWNER` | First-login username & password setup |
| `/owner/dashboard`, `/vehicles`, `/drivers`, `/payments`, `/trips`, `/profile` | `OWNER` | Owner portal views |
| `/admin/login` | Public | Staff sign-in (`ASA_USER` → `/operator/dashboard`; `DUTY_MANAGER` → `/duty/approvals`; `ADMIN`/`ASA_SUP`/`SYNC` → `/admin/dashboard`) |
| `/admin/first-login`, `/operator/first-login` | Staff | Mandatory first-login credential update |
| `/admin/dashboard` | Admin roles | Fleet operations overview |
| `/admin/monthly-benchmark` | `ADMIN` | Per-vehicle monthly income cap (`monthlyincome`) |
| `/admin/monthly-fee` | `ADMIN`, `ASA_SUP` | Owner monthly licence fee (`owner.monthly_fee`) |
| `/admin/settings` | `ADMIN`, `ASA_SUP` | PAX billing rates & limits (`settings`) |
| `/admin/operators` | `ADMIN`, `ASA_SUP` | Staff/operator account management |
| `/admin/password-resets` | `ADMIN`, `ASA_SUP` | Operator password resets & Service No. management |
| `/admin/sale-approvals`, `/admin/sales` | Admin roles | Multi-step shift sales approvals (`ASA_SUP` → `DUTY_MANAGER` → `SYNC`) |
| `/duty/approvals`, `/duty/reports` | `DUTY_MANAGER` | Duty Manager approval queue, send-back & executive sales reports |
| `/operator/dashboard` | `ASA_USER` | Dashboard, recent bills & analytics |
| `/operator/pax-bill` | `ASA_USER` | Issue PAX bills (requires an open shift), turn queue & RFID check-in |
| `/operator/bills`, `/operator/bills/{id}` | `ASA_USER` | Bill history, printable bill & cancel action (`POST /operator/bills/{id}/cancel`, open shift only) |
| `/operator/manual-payment` | `ASA_USER` | Counter licence payment & receipt |
| `/operator/sale-end` | `ASA_USER` | Live shift summary, Close Shift (`SYSTEM`/`COMBINED`, auto-opens next), & manual downtime sales |
| `/operator/vehicle-reg` | `ASA_USER` | Unified Owner/Driver/Vehicle registration, view, edit & status controls |
| `/simulator` | Admin / Operator | Live DB Turn Cycle Simulator (`CycleService` cycle-only testing) |
| `/bookings` | Operator / Admin | Legacy starter bookings list, create & detail |
| `/api/rfid/activate` | RFID API Key | Hardware gate RFID activation endpoint |
| `/health/db` | Dev (`APP_DEBUG=true`) | JSON database health check |

### Seeded Test Credentials (`database/taxi_f_setup.sql`)

| Portal | Login URL | Username / Identifier | Password | Notes |
|---|---|---|---|---|
| Operator | `/admin/login` | `operator` or `asa001` | `oper123` | `ASA_USER` → `/operator/dashboard` |
| System Admin | `/admin/login` | `Admin` | `Admin123` | `ADMIN` → `/admin/dashboard` |
| ASA Supervisor | `/admin/login` | `asa_sup01` | `admin123` | `ASA_SUP` → `/admin/dashboard` |
| Duty Manager | `/admin/login` | `manager01` | `admin123` | `DUTY_MANAGER` → `/duty/approvals` |
| ERP Sync | `/admin/login` | `sync01` | `sync123` | `SYNC` (PBKDF2 auto-upgrades on login) |
| Driver (Active) | `/driver/login` | `kamal` *(or `199421801452`)* | `driver123` | Vehicle `WP CAB-4821` |
| Driver (Active) | `/driver/login` | `nimal` *(or `881234567V`)* | `driver123` | Vehicle `WP CAE-9034` |
| Driver (First Login) | `/driver/login` | `DRV-00003` *(or `199012345678`)* | `199012345678` | Redirects to `/driver/first-login` |
| Driver (Suspended) | `/driver/login` | `dinesh` *(or `198734509876`)* | `driver123` | Blocked (suspended vehicle `WP PH-5540`) |
| Owner (Active) | `/owner/login` | `sunil` *(or `197512304512`)* | `owner123` | Vehicle `WP CAB-4821` |
| Owner (Active) | `/owner/login` | `rohan` *(or `782345671V`)* | `owner123` | Vehicle `WP CAE-9034` |
| Owner (First Login) | `/owner/login` | `OWN-00003` *(or `198109803344`)* | `198109803344` | Redirects to `/owner/first-login` |
| Owner (Suspended veh.) | `/owner/login` | `mahesh` *(or `801456789V`)* | `owner123` | Vehicle `WP PH-5540` |
| Public Payment | `/pay` | e.g. NIC `199421801452` + Plate `WP CAB-4821` | *(none)* | Set `owner.monthly_fee` via `/admin/monthly-fee` first |

> **Default `settings` rows:** `extra_drop_rate` (`300.00`), `extra_km_rate` (`130.00`), `max_passengers` (`8`), `max_extra_drops` (`20`), `max_extra_km` (`500`), `max_bags` (`20`).
> **Default `shift_type` rows:** `A` (Morning, 8h), `B` (Afternoon, 8h), `C` (Night, 8h), `D` (Full Day, 24h).

---

## CLI Scripts

```powershell
# Start local PHP dev server using .env host/port
php scripts/serve.php

# Test .env -> MySQL connection, verify all 22 tables, NIC column widths & hash status
php scripts/test-db.php

# Hash plaintext NIC/passport rows into HMAC-SHA-512 (requires NIC_HASH_KEY + migration 013)
php scripts/migrate-nics.php

# Hash any legacy plaintext passwords into salted SHA-512
php scripts/migrate-passwords.php

# Generate a salted SHA-512 password hash for manual SQL inserts
php scripts/hash-password.php "YourPasswordHere"
```

---

## Project Structure

```text
Taxi System/
├── app/
│   ├── Controllers/          # Admin, Auth, Booking, Driver, DutyManager, Home,
│   │                         # Operator, Owner, Payment, Simulator
│   ├── Models/               # ActivationLog, AdminUserAccount, BillDetail, Booking, CancelBill,
│   │                         # Destination, Driver, DriverPayment, MonthIncome, MonthlyIncomeLimit,
│   │                         # Owner, Pasenger, Setting, ShiftOperator, ShiftSale, ShiftType, Turn,
│   │                         # UserAccount, UserActivityLog, Vehicle, VehiclePayments,
│   │                         # VehicleRunCycle, VehicleType
│   ├── Services/             # AuthService, BillPricing, ChartSvg, CycleService,
│   │                         # CycleSimulatorService, DriverPortalData, MobileUi,
│   │                         # OwnerPortalData, PaymentGateway, SalesReportService, ShiftSaleService
│   └── Views/                # admin/, bookings/, driver/ (+mobile), duty/, layouts/, operator/,
│                             # owner/ (+mobile), payment/ (+mobile), simulator/, login & home views
├── config/                   # app.php, database.php, database.local.php.example
├── core/                     # Controller, Database, Env, Model, QueryBuilder, RateLimiter, Router, Security
├── database/
│   ├── migrations/           # 001_*.sql .. 018_*.sql (note: 001–006 legacy `taxi`; 007–018 `taxi_f`)
│   ├── destinations_seed.sql # Optional destination rates seed
│   └── taxi_f_setup.sql      # Full `taxi_f` schema (22 tables) + seed data (through migration 018)
├── public/
│   ├── assets/               # css/, img/, js/, vendor/tailwind/, app.js
│   ├── .htaccess
│   └── index.php             # Front controller
├── routes/web.php            # Application routes
├── scripts/                  # serve.php, test-db.php, migrate-nics.php, migrate-passwords.php, hash-password.php
├── src/input.css             # Tailwind CSS entry
├── storage/                  # Runtime logs & rate limits (gitignored)
├── cycle-simulator.html      # Standalone HTML cycle simulator reference
└── .env.example
```
