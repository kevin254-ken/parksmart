# ParkSmart — Parking Management System

A complete, ticket-based parking management system built with **PHP (PDO/MySQL)**,
**MySQL**, **Bootstrap 5**, and **vanilla JavaScript**. Every parking ticket gets a
unique, **verifiable QR code** that can be scanned by anyone (staff or security) to
confirm a ticket is genuine and check its current status — no login required.

---

## ✨ Features

- **Staff login** with role-based access (Admin / Operator), session timeout
- **Issue Ticket** — register a vehicle, pick an available slot from a live grid,
  auto-fills the current rate for the vehicle type
- **QR-coded tickets** — each ticket gets a unique random token embedded in a QR
  code pointing to a public verification URL
- **Public QR Verification page** (`verify.php`) — scan with a phone camera or
  paste the code; works without logging in; shows ticket authenticity, status,
  vehicle details, and payment info
- **Active Tickets** — live "currently parked" list with running duration timers
  and search by plate number
- **Checkout & Payment** — live fee calculator (grace period, hourly rate, minimum
  charge), supports Cash / M-Pesa / Card, auto-frees the slot
- **Printable ticket/receipt** with QR code (`ticket_view.php`)
- **Parking Slots** management — grid view by floor/type, add/edit/delete slots,
  mark slots as available / occupied / maintenance (Admin)
- **Reports** — date-range revenue charts, vehicle-type & payment-method
  breakdowns, transaction history
- **Staff Management** — add operators/admins, reset passwords, change roles (Admin)
- **Parking Rates** — configure hourly rate, minimum charge, and free grace period
  per vehicle type (Admin)
- **Activity log** for logins, ticket issuance, checkouts, and admin actions

---

## 📁 Project Structure

```
parking-system/
├── database.sql              # Run this to create the DB + seed data
├── login.php
├── logout.php
├── index.php                  # Dashboard
├── tickets.php                # Issue Ticket
├── active_tickets.php         # Currently parked vehicles
├── checkout.php               # Checkout + payment
├── ticket_view.php            # Printable ticket / receipt with QR
├── verify.php                  # PUBLIC QR verification page (no login)
├── slots.php                  # Parking slot management
├── reports.php                # Revenue / traffic reports
├── users.php                  # Staff management (admin)
├── rates.php                  # Parking rate config (admin)
├── includes/
│   ├── config.php             # DB connection + helper functions — EDIT THIS
│   ├── header.php             # Sidebar layout header
│   └── footer.php
└── assets/
    ├── css/style.css
    └── js/app.js
```

---

## 🛠️ Setup Instructions

### 1. Requirements
- PHP 7.4+ (PHP 8.x recommended) with **PDO MySQL** extension
- MySQL 5.7+ / MariaDB 10.3+
- A web server (Apache/Nginx) — or just run with PHP's built-in server

### 2. Create the database
Import the schema and seed data:

```bash
mysql -u root -p < database.sql
```

This creates the `parking_system` database with:
- 2 default users (see credentials below)
- 24 sample parking slots (Ground Floor + Floor 1)
- Default rates for car / motorcycle / truck

### 3. Configure the app
Open `includes/config.php` and update:

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');                 // your MySQL password
define('DB_NAME', 'parking_system');

define('BASE_URL', 'http://localhost/parking-system'); // no trailing slash
```

> ⚠️ **`BASE_URL` is important** — it's embedded directly into each ticket's QR
> code as the verification link (`BASE_URL/verify.php?code=...`). Set it to the
> URL where your site is actually reachable (including by mobile phones scanning
> the QR code — e.g. your LAN IP or public domain, not `localhost`, if you want
> to scan with a phone on the same network).

### 4. Run it
Place the folder inside your web root (e.g. `htdocs/` for XAMPP, `www/` for WAMP)
matching the path in `BASE_URL`, then visit:

```
http://localhost/parking-system/login.php
```

Or, for quick local testing with PHP's built-in server:

```bash
php -S 0.0.0.0:8000
```
and set `BASE_URL` to `http://<your-lan-ip>:8000`.

---

## 🔑 Default Login Credentials

| Role     | Username    | Password   |
|----------|-------------|------------|
| Admin    | `admin`     | `password` |
| Operator | `operator1` | `password` |

**Change these passwords** (via *Manage Users → Reset Password*) before any
real-world use.

---

## 🎫 How the QR Verification Works

1. When a ticket is issued, the system generates a random 32-character token
   (`qr_code` column) — this is **not** derivable from the ticket number, so it
   can't be guessed or forged.
2. The printable ticket renders a QR code that encodes:
   `BASE_URL/verify.php?code=<token>`
3. Anyone — staff, security, or the driver — can scan this QR code (or open the
   link) to land on `verify.php`, which is **public** (no login required) and
   shows:
   - ✅ **Valid & Active** — vehicle is currently parked
   - ℹ️ **Valid & Completed** — ticket was already checked out (with payment info)
   - ❌ **Invalid** — code doesn't match any ticket in the system
4. `verify.php` also includes a built-in camera scanner (using `jsQR`) for staff
   doing manual gate checks.

---

## 💵 Billing Logic

For a given ticket:
1. `duration = checkout_time - checkin_time` (in minutes)
2. If `duration <= grace_period_minutes` → **fee = 0**
3. Otherwise: `billable_hours = ceil((duration - grace_period) / 60)`
4. `fee = max(billable_hours * rate_per_hour, minimum_charge)`

These parameters are configurable per vehicle type under **Parking Rates**.

---

## 🔒 Security Notes

- Passwords are hashed with `password_hash()` / verified with `password_verify()`.
- All SQL queries use PDO prepared statements.
- All output is escaped via `sanitize()` (htmlspecialchars).
- Sessions expire after `SESSION_TIMEOUT` minutes of inactivity (default 60).
- The QR token is a cryptographically random 16-byte value (`random_bytes`),
  making tickets effectively unforgeable.

---

## 🧩 Extending the System

- **M-Pesa STK Push integration**: hook into `checkout.php`'s payment confirmation
  step before marking `payment_status='paid'`.
- **Multiple parking sites**: add a `sites` table and a `site_id` foreign key to
  `parking_slots` / `tickets`.
- **Email/SMS receipts**: trigger after the ticket insert in `tickets.php` /
  checkout in `checkout.php`.
