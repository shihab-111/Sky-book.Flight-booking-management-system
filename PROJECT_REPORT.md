# North South University
## Department of Electrical & Computer Engineering
### CSE 311L — Database Management System Lab (Section 05)
### Project Report

---

**Project Title:** SkyBook — Flight Ticket Booking System  
**Date of Submission:** [Insert Date, e.g., December 9, 2026]  
**Group No:** 06  

| ID | Name |
| :--- | :--- |
| [Insert ID] | MD Shihab Ahmmed |
| [Insert ID] | Md. Shahnur Rahman Chowdhury |
| [Insert ID] | [Insert Member 3 Name, if applicable] |
| [Insert ID] | [Insert Member 4 Name, if applicable] |

**Course Instructor:** Mr. Farhan Tanvir Khan (FTH)  
**Submitted To:** Joy Kumar Ghosh  

---

## 1. Project Title
**SkyBook — Flight Ticket Booking System**

---

## 2. Introduction
**SkyBook** is a database-driven web application designed to streamline domestic and international flight reservations, real-time cabin seat selection, passenger manifest management, and automated refund processing. Traditional manual or disconnected booking workflows often suffer from double-booked seats, inconsistent fare calculation across cabin classes, lack of transparent cancellation policies, and poor visibility into route performance.

SkyBook addresses these challenges using a normalized **Third Normal Form (3NF)** MySQL relational database consisting of **11 interconnected tables**, backed by server-side **PHP (PDO)** and a responsive web interface. All ticket pricing and transactions are handled in **Tk**, supported by row-level transaction locking (`SELECT ... FOR UPDATE`), database triggers, stored functions, stored procedures, and role-based access control separating registered customers from the system administrator.

---

## 3. Objectives of the Project
1. **Design a Normalized 3NF Relational Database:** Model all core entities (users, airlines, airports, aircraft, flights, seats, bookings, passengers, payments, refund policies, and audit logs) across 11 tables with foreign keys, unique indexes, and check constraints.
2. **Prevent Double-Booking:** Ensure transactional integrity during seat selection using MySQL row-level locking (`FOR UPDATE`) so two customers cannot reserve the same seat simultaneously.
3. **Enforce Role-Based Access Control (RBAC):** Require customers to register and sign in before booking seats, while restricting system management to a single fixed administrator account.
4. **Automate Business Logic Inside the Database:** Implement database triggers (`Booking_Audit`), stored functions (cabin fare & flight occupancy calculation), and stored procedures (cabin seat generation & refund cancellation).
5. **Provide Complete Analytics and CRUD Operations:** Equip administrators with complex multi-table SQL analytics, searchable and paginated tables (`LIKE` + `LIMIT`/`OFFSET`), customer booking oversight, and full Create, Read, Update, and Delete capabilities.

---

## 4. Features of the Project
- **Customer Registration & Role-Based Sign-In:** Customers must register with their full name, email, phone number, and password (`password_hash` / `password_verify`) before signing in to book seats. Users cannot register as administrators; only the fixed admin account (`admin@skybook.com`) can sign in via **Admin Login** in the footer.
- **Flight Search with `LIKE` Operator & `LIMIT` Pagination:** Search flights by keyword (flight number, airline, city, or IATA code using SQL `LIKE`), origin, destination, departure date, and cabin class (`Economy`, `Business`, `First`) with `LIMIT` / `OFFSET` pagination.
- **Live Cabin Seat Map & Dynamic Fare Calculation:** Displays open and booked seats per flight, calculates cabin fares automatically via `fn_calculate_seat_fare()` (Economy `1.0x`, Business `1.85x`, First `3.10x`), and computes live seat occupancy via `fn_flight_occupancy_pct()`.
- **My Bookings & Passenger CRUD:** Logged-in customers can search their reservations (`LIKE`), review seat assignments and payment status, edit passenger details (name, passport number, date of birth), cancel confirmed bookings, and delete cancelled bookings from history.
- **Automated Cancellation & Refund Rules (`Refund_Policy`):** Executing `sp_cancel_booking_with_refund` evaluates hours remaining before departure (`72+h → 90%`, `24–71h → 60%`, `6–23h → 25%`, `<6h → 0%`), updates payment status to `REFUNDED`, releases seats back to `AVAILABLE`, and logs the status transition.
- **Automatic Audit Trail (`Booking_Audit`):** Database triggers (`trg_booking_created_audit` and `trg_booking_status_audit`) automatically record every booking creation and status transition.
- **Admin Dashboard (`admin.php`):**
  - **Complex Dashboard SQL Queries:** Executive KPI aggregations and a 7-table Route Performance & Revenue breakdown (`JOIN`, `GROUP BY`, `HAVING`, `COUNT(DISTINCT CASE WHEN ...)`, `AVG(fn_flight_occupancy_pct(...))`).
  - **Customer Flight Bookings:** Searchable, paginated view joining customer account, flight, route, passenger, seat, and payment records with admin Cancel & Refund and Delete controls.
  - **Entity CRUD:** Full Create, Read, Update, and Delete for Flights (automatically generating cabin seats via `sp_generate_seats_for_flight`), Airlines, Airports, and Aircraft.

---

## 5. Resources / Technologies / Libraries
- **Database Management System:** MySQL / MariaDB (`InnoDB`, 3NF schema, triggers, stored functions, stored procedures, transactions)
- **Local Server Stack:** XAMPP (Apache Web Server, MySQL, phpMyAdmin)
- **Backend & Security:** PHP 8+ (PDO prepared statements, `password_hash()` / `password_verify()`, CSRF token protection, `htmlspecialchars()` escaping)
- **Frontend & Live Preview:** HTML5, CSS3, React 19, TypeScript, Tailwind CSS, Vite, Lucide React
- **Development Tools:** Visual Studio Code (VS Code), Google Chrome / Microsoft Edge

---

## 6. Schema Diagram (Short Explanation of Each Table)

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

*(Tip: Export the visual schema image from `phpMyAdmin -> skybook_db -> Designer` and embed it above if required.)*

1. **`User`:** Stores registered customer accounts and the fixed administrator account (`user_id`, `full_name`, `email`, `password_hash`, `phone`, `role`).
2. **`Airline`:** Stores airline carriers (`airline_id`, `name`, `iata_code`, `country`).
3. **`Airport`:** Stores departure and arrival airports (`airport_id`, `name`, `iata_code`, `city`, `country`).
4. **`Aircraft`:** Stores aircraft models and capacity linked to an airline (`aircraft_id`, `model`, `total_seats`, `airline_id`).
5. **`Flight`:** Stores scheduled flights linking airline, aircraft, origin airport, destination airport, departure/arrival timestamps, and Economy base price in `Tk` (`CHECK (origin_id <> dest_id)`).
6. **`Seat`:** Stores cabin seats per flight (`seat_id`, `seat_no`, `class`, `status`, `flight_id`) with unique `(flight_id, seat_no)`.
7. **`Booking`:** Stores reservation headers (`booking_id`, `booking_date`, `status`, `total_amount`, `user_id`, `flight_id`).
8. **`Passenger`:** Stores traveler details (`passenger_id`, `full_name`, `passport_no`, `date_of_birth`) linked to a `Booking` and assigned `Seat`.
9. **`Refund_Policy`:** Defines tiered refund percentages by minimum hours before departure (`72h → 90%`, `24h → 60%`, `6h → 25%`, `0h → 0%`).
10. **`Payment`:** Stores payment method, amount in `Tk`, payment status (`PAID` / `REFUNDED`), timestamp, `booking_id`, and applied `policy_id`.
11. **`Booking_Audit`:** Automatically populated by database triggers (`trg_booking_created_audit`, `trg_booking_status_audit`) to track `old_status`, `new_status`, `changed_at`, and `booking_id`.

---

## 7. Sitemap

```text
SkyBook
├── Header Navigation
│   ├── Flights (index.php)
│   │   ├── Search Flights (LIKE keyword, origin, destination, date, class + LIMIT pagination)
│   │   └── Select Seat (seat_select.php)  [Requires Customer Sign-In]
│   │       ├── Choose Cabin Seat (First / Business / Economy)
│   │       ├── Passenger Details & Payment Method
│   │       └── Confirm Booking ──▶ My Bookings
│   │
│   ├── My Bookings (my_bookings.php)  [Login Required]
│   │   ├── Search Bookings (LIKE) & Pagination (LIMIT)
│   │   ├── Edit Passenger Details (Update)
│   │   ├── Cancel Booking & Apply Refund Policy (sp_cancel_booking_with_refund)
│   │   └── Delete Cancelled Booking
│   │
│   └── Account
│       ├── Sign In (login.php)
│       ├── Register Customer Account (register.php)
│       └── Sign Out (logout.php)
│
└── Footer
    └── Admin Login (login.php?redirect=admin.php)  [Fixed Admin Only · No Register]
        └── Admin Dashboard (admin.php)
            ├── Dashboard Analytics (KPIs & Complex 7-Table Route Revenue Query)
            ├── Customer Flight Bookings (Search, Pagination, Cancel & Refund, Delete)
            ├── Flights Management (Add / Edit / Delete + Auto Seat Generation)
            ├── Airlines Management (Add / Edit / Delete)
            ├── Airports Management (Add / Edit / Delete)
            ├── Aircraft Management (Add / Edit / Delete)
            ├── Booking Audit Trail (Trigger Log + Pagination)
            └── Cancellation & Refund Rules (Refund_Policy Table)
```

---

## 8. Snapshots with Label
*(Capture screenshots from your running application and phpMyAdmin, save them inside a `screenshots/` folder, and replace the placeholders below:)*

- **Figure 1:** *Home Page & Flight Search with `LIKE` Filter and Pagination (`index.php`)*  
  `[Paste Screenshot Here]`
- **Figure 2:** *Customer Registration & Sign-In (`register.php` & `login.php`)*  
  `[Paste Screenshot Here]`
- **Figure 3:** *Interactive Cabin Seat Selection, Fare Calculation & Checkout (`seat_select.php`)*  
  `[Paste Screenshot Here]`
- **Figure 4:** *My Bookings with Search, Passenger Edit & Refund Cancellation (`my_bookings.php`)*  
  `[Paste Screenshot Here]`
- **Figure 5:** *Admin Dashboard KPIs & Complex Route Revenue Statistics (`admin.php`)*  
  `[Paste Screenshot Here]`
- **Figure 6:** *Admin Customer Flight Bookings, Flight CRUD & Booking Audit Trail (`admin.php`)*  
  `[Paste Screenshot Here]`
- **Figure 7:** *phpMyAdmin 11-Table Schema (`skybook_db`), Triggers & Routines*  
  `[Paste Screenshot Here]`

---

## 9. Conclusion
**SkyBook** demonstrates how a well-structured 3NF relational database resolves real-world concurrency, integrity, and operational reporting requirements in an airline reservation system. By integrating 11 normalized tables with database triggers, stored functions, stored procedures, multi-table `JOIN` queries, `LIKE` search, `LIMIT` pagination, complete CRUD operations, and strict role-based access control, the system ensures reliable seat booking for customers and comprehensive oversight for administrators.

---

## 10. Acknowledgments
We express our sincere gratitude to our Course Instructor, **Mr. Farhan Tanvir Khan (FTH)**, and **Joy Kumar Ghosh**, Department of Electrical & Computer Engineering, North South University, for their guidance and support throughout the CSE 311L Database Management System Lab project. We also thank all group members for their collaboration across database design, backend development, and testing.

---

## 11. Contribution

| Member Name | ID | Contribution |
| :--- | :--- | :--- |
| **MD Shihab Ahmmed** | [Insert ID] | 3NF schema design (`skybook.sql`), triggers, stored procedures/functions, transactional seat booking (`seat_select.php`), and QA testing. |
| **Md. Shahnur Rahman Chowdhury** | [Insert ID] | Authentication & RBAC (`login.php`, `register.php`), Admin dashboard analytics & CRUD (`admin.php`), search (`LIKE`), pagination (`LIMIT`), UI styling, and documentation. |
| [Insert Member 3 Name] | [Insert ID] | [Describe contribution] |
| [Insert Member 4 Name] | [Insert ID] | [Describe contribution] |

---

## 12. Signature

| Name | Signature |
| :--- | :--- |
| MD Shihab Ahmmed | `[Paste signature photo here]` |
| Md. Shahnur Rahman Chowdhury | `[Paste signature photo here]` |
| [Insert Member 3 Name] | `[Paste signature photo here]` |
| [Insert Member 4 Name] | `[Paste signature photo here]` |
