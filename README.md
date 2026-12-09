# SkyBook — Flight Ticket Booking System

A database-driven flight reservation web application built with **PHP (PDO)**, **MySQL (3NF)**, and a **React + TypeScript** live preview, featuring real-time cabin seat selection, automated cancellation refunds, role-based access control, and an administrator analytics & CRUD console.

---

## Key Features

- **11-Table 3NF Relational Database (`skybook_db`):** `User`, `Airline`, `Airport`, `Aircraft`, `Flight`, `Seat`, `Booking`, `Passenger`, `Refund_Policy`, `Payment`, and `Booking_Audit`.
- **Role-Based Access Control (RBAC):**
  - **Customer (`customer`):** Must register and sign in before booking seats; can view, search, edit passenger details, cancel (with refund), or delete cancelled bookings under **My Bookings**.
  - **Admin (`admin`):** Fixed administrator account (`admin@skybook.com`) accessible only via **Admin Login** in the footer (registration as admin is blocked).
- **Triggers (`Booking_Audit`):** `trg_booking_created_audit` and `trg_booking_status_audit` automatically log booking insertions and status changes (`PENDING` → `CONFIRMED` → `CANCELLED`).
- **Stored Functions & Procedures:**
  - `fn_calculate_seat_fare(base_price, class)` — Computes cabin-adjusted ticket fares in `Tk` (`Economy 1.0x`, `Business 1.85x`, `First 3.10x`).
  - `fn_flight_occupancy_pct(flight_id)` — Computes live flight seat occupancy percentage.
  - `sp_generate_seats_for_flight(flight_id)` — Automatically generates cabin seats when a flight is created.
  - `sp_cancel_booking_with_refund(booking_id)` — Cancels a booking, calculates tiered refund (`72+h → 90%`, `24–71h → 60%`, `6–23h → 25%`, `<6h → 0%`), updates payment to `REFUNDED`, and releases seats back to `AVAILABLE`.
- **Concurrency Control:** Row-level locking (`SELECT ... FOR UPDATE`) prevents double-booking of seats.
- **Search (`LIKE`), `JOIN`s, `LIMIT` Pagination & Complex Analytics:** Multi-table `JOIN` queries, `LIKE` keyword search, `LIMIT ... OFFSET` pagination, executive KPIs, a 7-table Route Performance & Revenue report, and full CRUD for Flights, Airlines, Airports, Aircraft, and Customer Bookings.

---

## Tech Stack

- **Database:** MySQL / MariaDB (`InnoDB`, XAMPP + phpMyAdmin)
- **Backend:** PHP 8+ (PDO prepared statements, `password_hash` / `password_verify`, CSRF tokens, output escaping)
- **Frontend / Live Preview:** HTML5, CSS3, React 19, TypeScript, Tailwind CSS, Vite, Lucide React

---

## Database Schema Overview

```text
[User] ──1:N──> [Booking] <──N:1── [Flight] <──N:1── [Aircraft] <──N:1── [Airline]
                   │                  │                                      ▲
                   │ 1:N              │ 1:N                                  │
                   ▼                  ▼                                      │
             [Passenger] ──N:1──> [Seat]      [Airport] (origin_id / dest_id)┘
                   │
      ┌────────────┴────────────┐
      │ 1:1                     │ 1:N
      ▼                         ▼
  [Payment] ──N:1──> [Refund_Policy]     [Booking_Audit]
```

---

## Sitemap

```text
SkyBook
├── Header Navigation
│   ├── Flights (index.php)
│   │   ├── Search Flights (LIKE keyword, origin, destination, date, class + LIMIT pagination)
│   │   └── Select Seat (seat_select.php) [Customer Login Required]
│   ├── My Bookings (my_bookings.php) [Login Required]
│   │   ├── Search (LIKE) & Pagination (LIMIT)
│   │   ├── Edit Passenger Details (Update)
│   │   ├── Cancel & Refund (sp_cancel_booking_with_refund)
│   │   └── Delete Cancelled Booking
│   └── Account (login.php / register.php / logout.php)
│
└── Footer
    └── Admin Login (login.php?redirect=admin.php) [Fixed Admin Only]
        └── Admin Dashboard (admin.php)
            ├── Dashboard Analytics (KPIs & Complex 7-Table Route Revenue Query)
            ├── Customer Flight Bookings (Search, Pagination, Cancel & Refund, Delete)
            ├── Flights, Airlines, Airports & Aircraft (Full CRUD)
            ├── Booking Audit Trail (Trigger Log + Pagination)
            └── Cancellation & Refund Rules (Refund_Policy)
```

---

## Setup & Run (XAMPP + VS Code)

1. **Import Database in XAMPP:**
   - Start **MySQL** (and **Apache**) in **XAMPP Control Panel**.
   - Open `http://localhost/phpmyadmin`, go to **Import**, choose `php/sql/skybook.sql`, and click **Import**.
2. **Run from VS Code Terminal (inside the `php` folder):**
   ```powershell
   F:\xampp\php\php.exe -S localhost:8000
   ```
   *(If XAMPP paths were not refreshed after moving XAMPP, run `setup_xampp.bat` once or pass `-n -d extension_dir="F:\xampp\php\ext" -d extension=pdo_mysql -d extension=mysqli -d extension=mbstring`.)*
3. **Open in Browser:**
   - App URL: `http://localhost:8000`
   - Fixed Admin Login (Footer -> **Admin Login**): `admin@skybook.com` / `admin123`
