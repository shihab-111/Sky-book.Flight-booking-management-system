<?php
// admin.php — Admin Dashboard (Complex SQL Stats, Complete CRUD, LIKE Search, LIMIT Pagination & Audit Log)
require_once __DIR__ . '/config/db.php';

require_admin();

$notice = '';
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'add_flight') {
            $originId = (int)$_POST['origin_id'];
            $destId   = (int)$_POST['dest_id'];
            $depTs    = strtotime($_POST['departure_time'] ?? '');
            $arrTs    = strtotime($_POST['arrival_time'] ?? '');
            if ($originId === $destId) {
                throw new RuntimeException('Origin and destination airports cannot be the same.');
            }
            if (!$depTs || !$arrTs || $arrTs <= $depTs) {
                throw new RuntimeException('Arrival time must be after departure time.');
            }
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
              INSERT INTO Flight (flight_no, airline_id, aircraft_id, origin_id, dest_id, departure_time, arrival_time, base_price)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                strtoupper(trim($_POST['flight_no'])),
                (int)$_POST['airline_id'],
                (int)$_POST['aircraft_id'],
                $originId,
                $destId,
                date('Y-m-d H:i:s', $depTs),
                date('Y-m-d H:i:s', $arrTs),
                max(10, (float)$_POST['base_price']),
            ]);
            $newFlightId = (int)$pdo->lastInsertId();
            $gen = $pdo->prepare("CALL sp_generate_seats_for_flight(?)");
            $gen->execute([$newFlightId]);
            $gen->closeCursor();
            $pdo->commit();
            $notice = 'Flight created and cabin seats generated automatically.';
        } elseif ($action === 'update_flight') {
            $flightId = (int)$_POST['flight_id'];
            $originId = (int)$_POST['origin_id'];
            $destId   = (int)$_POST['dest_id'];
            $depTs    = strtotime($_POST['departure_time'] ?? '');
            $arrTs    = strtotime($_POST['arrival_time'] ?? '');
            if ($originId === $destId) {
                throw new RuntimeException('Origin and destination airports cannot be the same.');
            }
            if (!$depTs || !$arrTs || $arrTs <= $depTs) {
                throw new RuntimeException('Arrival time must be after departure time.');
            }
            $stmt = $pdo->prepare("
              UPDATE Flight
              SET flight_no = ?, airline_id = ?, aircraft_id = ?, origin_id = ?, dest_id = ?,
                  departure_time = ?, arrival_time = ?, base_price = ?
              WHERE flight_id = ?
            ");
            $stmt->execute([
                strtoupper(trim($_POST['flight_no'])),
                (int)$_POST['airline_id'],
                (int)$_POST['aircraft_id'],
                $originId,
                $destId,
                date('Y-m-d H:i:s', $depTs),
                date('Y-m-d H:i:s', $arrTs),
                max(10, (float)$_POST['base_price']),
                $flightId,
            ]);
            $notice = 'Flight #' . $flightId . ' updated.';
        } elseif ($action === 'delete_flight') {
            $pdo->prepare("DELETE FROM Flight WHERE flight_id = ?")->execute([(int)$_POST['flight_id']]);
            $notice = 'Flight deleted.';
        } elseif ($action === 'add_airline') {
            $pdo->prepare("INSERT INTO Airline (name, iata_code, country) VALUES (?, ?, ?)")
                ->execute([trim($_POST['name']), strtoupper(substr(trim($_POST['iata_code']), 0, 2)), trim($_POST['country'])]);
            $notice = 'Airline added.';
        } elseif ($action === 'update_airline') {
            $pdo->prepare("UPDATE Airline SET name = ?, iata_code = ?, country = ? WHERE airline_id = ?")
                ->execute([trim($_POST['name']), strtoupper(substr(trim($_POST['iata_code']), 0, 2)), trim($_POST['country']), (int)$_POST['airline_id']]);
            $notice = 'Airline updated.';
        } elseif ($action === 'delete_airline') {
            $pdo->prepare("DELETE FROM Airline WHERE airline_id = ?")->execute([(int)$_POST['airline_id']]);
            $notice = 'Airline deleted.';
        } elseif ($action === 'add_airport') {
            $pdo->prepare("INSERT INTO Airport (name, iata_code, city, country) VALUES (?, ?, ?, ?)")
                ->execute([trim($_POST['name']), strtoupper(substr(trim($_POST['iata_code']), 0, 3)), trim($_POST['city']), trim($_POST['country'])]);
            $notice = 'Airport added.';
        } elseif ($action === 'update_airport') {
            $pdo->prepare("UPDATE Airport SET name = ?, iata_code = ?, city = ?, country = ? WHERE airport_id = ?")
                ->execute([trim($_POST['name']), strtoupper(substr(trim($_POST['iata_code']), 0, 3)), trim($_POST['city']), trim($_POST['country']), (int)$_POST['airport_id']]);
            $notice = 'Airport updated.';
        } elseif ($action === 'delete_airport') {
            $pdo->prepare("DELETE FROM Airport WHERE airport_id = ?")->execute([(int)$_POST['airport_id']]);
            $notice = 'Airport deleted.';
        } elseif ($action === 'add_aircraft') {
            $pdo->prepare("INSERT INTO Aircraft (model, total_seats, airline_id) VALUES (?, ?, ?)")
                ->execute([trim($_POST['model']), max(12, (int)$_POST['total_seats']), (int)$_POST['airline_id']]);
            $notice = 'Aircraft added.';
        } elseif ($action === 'update_aircraft') {
            $pdo->prepare("UPDATE Aircraft SET model = ?, total_seats = ?, airline_id = ? WHERE aircraft_id = ?")
                ->execute([trim($_POST['model']), max(12, (int)$_POST['total_seats']), (int)$_POST['airline_id'], (int)$_POST['aircraft_id']]);
            $notice = 'Aircraft updated.';
        } elseif ($action === 'delete_aircraft') {
            $pdo->prepare("DELETE FROM Aircraft WHERE aircraft_id = ?")->execute([(int)$_POST['aircraft_id']]);
            $notice = 'Aircraft deleted.';
        } elseif ($action === 'admin_cancel_booking') {
            $bookingId = (int)$_POST['booking_id'];
            $proc = $pdo->prepare("CALL sp_cancel_booking_with_refund(?)");
            $proc->execute([$bookingId]);
            $proc->closeCursor();
            $notice = "Booking #{$bookingId} cancelled, seats released, and Refund_Policy applied.";
        } elseif ($action === 'admin_delete_booking') {
            $bookingId = (int)$_POST['booking_id'];
            $del = $pdo->prepare("DELETE FROM Booking WHERE booking_id = ? AND status = 'CANCELLED'");
            $del->execute([$bookingId]);
            if ($del->rowCount() > 0) {
                $notice = "Cancelled booking #{$bookingId} removed.";
            } else {
                $error = 'Only CANCELLED bookings can be deleted.';
            }
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = $ex instanceof RuntimeException
            ? $ex->getMessage()
            : 'Operation blocked by database constraint (duplicate code or record referenced by existing flights/bookings).';
    }
}

// ============================================================================
// Complex Dashboard Query 1: Executive KPIs across Booking, Payment, Refund_Policy, Seat
// ============================================================================
$kpis = $pdo->query("
  SELECT
    COALESCE((SELECT SUM(b.total_amount) FROM Booking b WHERE b.status = 'CONFIRMED'), 0) AS confirmed_revenue,
    COALESCE((SELECT COUNT(*) FROM Booking b WHERE b.status = 'CONFIRMED'), 0) AS confirmed_bookings,
    COALESCE((SELECT COUNT(*) FROM Booking b WHERE b.status = 'CANCELLED'), 0) AS cancelled_bookings,
    COALESCE((
      SELECT SUM(ROUND(p.amount * (COALESCE(rp.refund_percent, 0) / 100), 0))
      FROM Payment p
      LEFT JOIN Refund_Policy rp ON p.policy_id = rp.policy_id
      WHERE p.payment_status = 'REFUNDED'
    ), 0) AS total_refunded,
    COALESCE((SELECT COUNT(*) FROM Passenger), 0) AS total_passengers,
    COALESCE((
      SELECT ROUND((SUM(CASE WHEN s.status = 'BOOKED' THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0)) * 100, 1)
      FROM Seat s
    ), 0) AS fleet_occupancy_pct
")->fetch();

// ============================================================================
// Complex Dashboard Query 2: Multi-table Route & Revenue Analytics (7-table JOIN + GROUP BY + HAVING + Stored Function)
// ============================================================================
$routeAnalytics = $pdo->query("
  SELECT
    CONCAT(o.iata_code, ' → ', d.iata_code) AS route_code,
    CONCAT(o.city, ' to ', d.city) AS route_cities,
    COUNT(DISTINCT f.flight_id) AS flight_count,
    ROUND(AVG(fn_flight_occupancy_pct(f.flight_id)), 1) AS avg_occupancy_pct,
    COUNT(DISTINCT CASE WHEN b.status = 'CONFIRMED' THEN b.booking_id END) AS confirmed_count,
    COUNT(DISTINCT CASE WHEN b.status = 'CONFIRMED' THEN ps.passenger_id END) AS passenger_count,
    COALESCE(SUM(CASE WHEN b.status = 'CONFIRMED' THEN b.total_amount ELSE 0 END), 0) AS gross_revenue,
    COALESCE(SUM(
      CASE
        WHEN p.payment_status = 'REFUNDED'
        THEN ROUND(p.amount * (COALESCE(rp.refund_percent, 0) / 100), 0)
        ELSE 0
      END
    ), 0) AS refunded_amount
  FROM Flight f
  JOIN Airport o ON f.origin_id = o.airport_id
  JOIN Airport d ON f.dest_id = d.airport_id
  LEFT JOIN Booking b        ON b.flight_id = f.flight_id
  LEFT JOIN Passenger ps     ON ps.booking_id = b.booking_id
  LEFT JOIN Payment p        ON p.booking_id = b.booking_id
  LEFT JOIN Refund_Policy rp ON p.policy_id = rp.policy_id
  GROUP BY o.iata_code, d.iata_code, o.city, d.city
  HAVING flight_count >= 1
  ORDER BY gross_revenue DESC, avg_occupancy_pct DESC, flight_count DESC
")->fetchAll();

// Lookup tables for dropdowns & CRUD
$airlines = $pdo->query("SELECT * FROM Airline ORDER BY name ASC")->fetchAll();
$airports = $pdo->query("SELECT * FROM Airport ORDER BY city ASC")->fetchAll();
$aircraft = $pdo->query("
  SELECT ac.*, al.name AS airline_name
  FROM Aircraft ac
  JOIN Airline al ON ac.airline_id = al.airline_id
  ORDER BY ac.model ASC
")->fetchAll();

// Edit targets
$editFlight = null;
if (isset($_GET['edit_flight_id'])) {
    $ef = $pdo->prepare("SELECT * FROM Flight WHERE flight_id = ?");
    $ef->execute([(int)$_GET['edit_flight_id']]);
    $editFlight = $ef->fetch() ?: null;
}

$editAirline = null;
if (isset($_GET['edit_airline_id'])) {
    $ea = $pdo->prepare("SELECT * FROM Airline WHERE airline_id = ?");
    $ea->execute([(int)$_GET['edit_airline_id']]);
    $editAirline = $ea->fetch() ?: null;
}

$editAirport = null;
if (isset($_GET['edit_airport_id'])) {
    $eap = $pdo->prepare("SELECT * FROM Airport WHERE airport_id = ?");
    $eap->execute([(int)$_GET['edit_airport_id']]);
    $editAirport = $eap->fetch() ?: null;
}

$editAircraft = null;
if (isset($_GET['edit_aircraft_id'])) {
    $eac = $pdo->prepare("SELECT * FROM Aircraft WHERE aircraft_id = ?");
    $eac->execute([(int)$_GET['edit_aircraft_id']]);
    $editAircraft = $eac->fetch() ?: null;
}

// Scheduled Flights with LIKE search + LIMIT/OFFSET pagination
$flightSearch = trim($_GET['q'] ?? '');
$flightWhere  = '';
$flightParams = [];
if ($flightSearch !== '') {
    $flightWhere = "WHERE (f.flight_no LIKE :kw1 OR al.name LIKE :kw2 OR o.iata_code LIKE :kw3 OR d.iata_code LIKE :kw4 OR o.city LIKE :kw5 OR d.city LIKE :kw6)";
    $likeVal = '%' . $flightSearch . '%';
    $flightParams = [
        ':kw1' => $likeVal, ':kw2' => $likeVal, ':kw3' => $likeVal,
        ':kw4' => $likeVal, ':kw5' => $likeVal, ':kw6' => $likeVal,
    ];
}

$flightCountStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM Flight f
  JOIN Airline al ON f.airline_id = al.airline_id
  JOIN Airport o  ON f.origin_id = o.airport_id
  JOIN Airport d  ON f.dest_id = d.airport_id
  {$flightWhere}
");
$flightCountStmt->execute($flightParams);
$totalFlights = (int)$flightCountStmt->fetchColumn();

$flightsPerPage    = 5;
$totalFlightPages  = max(1, (int)ceil($totalFlights / $flightsPerPage));
$flightPage        = max(1, min($totalFlightPages, (int)($_GET['flight_page'] ?? 1)));
$flightOffset      = ($flightPage - 1) * $flightsPerPage;

$flightsStmt = $pdo->prepare("
  SELECT f.flight_id, f.flight_no, al.name AS airline, o.iata_code AS orig, d.iata_code AS dest,
         f.departure_time, f.base_price,
         fn_flight_occupancy_pct(f.flight_id) AS occupancy_pct
  FROM Flight f
  JOIN Airline al ON f.airline_id = al.airline_id
  JOIN Airport o  ON f.origin_id = o.airport_id
  JOIN Airport d  ON f.dest_id = d.airport_id
  {$flightWhere}
  ORDER BY f.departure_time DESC
  LIMIT :limit_rows OFFSET :offset_rows
");
foreach ($flightParams as $k => $v) {
    $flightsStmt->bindValue($k, $v, PDO::PARAM_STR);
}
$flightsStmt->bindValue(':limit_rows', $flightsPerPage, PDO::PARAM_INT);
$flightsStmt->bindValue(':offset_rows', $flightOffset, PDO::PARAM_INT);
$flightsStmt->execute();
$flights = $flightsStmt->fetchAll();

// Customer Flight Bookings with Multi-Table JOIN, LIKE search & LIMIT/OFFSET pagination
$bookingSearch = trim($_GET['bq'] ?? '');
$bookingWhere  = '';
$bookingParams = [];
if ($bookingSearch !== '') {
    $bookingWhere = "WHERE (
      CAST(b.booking_id AS CHAR) LIKE :bkw1
      OR u.full_name LIKE :bkw2
      OR u.email LIKE :bkw3
      OR f.flight_no LIKE :bkw4
      OR o.iata_code LIKE :bkw5
      OR d.iata_code LIKE :bkw6
      OR b.status LIKE :bkw7
      OR EXISTS (
        SELECT 1 FROM Passenger px
        WHERE px.booking_id = b.booking_id
          AND (px.full_name LIKE :bkw8 OR px.passport_no LIKE :bkw9)
      )
    )";
    $likeBooking = '%' . $bookingSearch . '%';
    $bookingParams = [
        ':bkw1' => $likeBooking, ':bkw2' => $likeBooking, ':bkw3' => $likeBooking,
        ':bkw4' => $likeBooking, ':bkw5' => $likeBooking, ':bkw6' => $likeBooking,
        ':bkw7' => $likeBooking, ':bkw8' => $likeBooking, ':bkw9' => $likeBooking,
    ];
}

$bookingCountStmt = $pdo->prepare("
  SELECT COUNT(*)
  FROM Booking b
  JOIN User u    ON b.user_id = u.user_id
  JOIN Flight f  ON b.flight_id = f.flight_id
  JOIN Airport o ON f.origin_id = o.airport_id
  JOIN Airport d ON f.dest_id = d.airport_id
  {$bookingWhere}
");
$bookingCountStmt->execute($bookingParams);
$totalCustomerBookings = (int)$bookingCountStmt->fetchColumn();

$bookingsPerPage   = 5;
$totalBookingPages = max(1, (int)ceil($totalCustomerBookings / $bookingsPerPage));
$bookingPage       = max(1, min($totalBookingPages, (int)($_GET['booking_page'] ?? 1)));
$bookingOffset     = ($bookingPage - 1) * $bookingsPerPage;

$customerBookingsStmt = $pdo->prepare("
  SELECT
    b.booking_id, b.booking_date, b.status, b.total_amount,
    u.full_name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
    f.flight_no, f.departure_time, al.name AS airline_name,
    o.iata_code AS orig_code, d.iata_code AS dest_code,
    MAX(p.method) AS pay_method,
    MAX(p.payment_status) AS payment_status,
    MAX(rp.refund_percent) AS refund_percent,
    GROUP_CONCAT(CONCAT(ps.full_name, ' (', s.seat_no, ' · ', s.class, ')') ORDER BY s.seat_no SEPARATOR ', ') AS passenger_seats
  FROM Booking b
  JOIN User u       ON b.user_id = u.user_id
  JOIN Flight f     ON b.flight_id = f.flight_id
  JOIN Airline al   ON f.airline_id = al.airline_id
  JOIN Airport o    ON f.origin_id = o.airport_id
  JOIN Airport d    ON f.dest_id = d.airport_id
  LEFT JOIN Payment p        ON p.booking_id = b.booking_id
  LEFT JOIN Refund_Policy rp ON p.policy_id = rp.policy_id
  LEFT JOIN Passenger ps     ON ps.booking_id = b.booking_id
  LEFT JOIN Seat s           ON ps.seat_id = s.seat_id
  {$bookingWhere}
  GROUP BY b.booking_id, b.booking_date, b.status, b.total_amount,
           u.full_name, u.email, u.phone,
           f.flight_no, f.departure_time, al.name, o.iata_code, d.iata_code
  ORDER BY b.booking_date DESC, b.booking_id DESC
  LIMIT :limit_rows OFFSET :offset_rows
");
foreach ($bookingParams as $k => $v) {
    $customerBookingsStmt->bindValue($k, $v, PDO::PARAM_STR);
}
$customerBookingsStmt->bindValue(':limit_rows', $bookingsPerPage, PDO::PARAM_INT);
$customerBookingsStmt->bindValue(':offset_rows', $bookingOffset, PDO::PARAM_INT);
$customerBookingsStmt->execute();
$customerBookings = $customerBookingsStmt->fetchAll();

// Cancellation & Refund Rules reference
$refundPolicies = $pdo->query("SELECT * FROM Refund_Policy ORDER BY min_hours_before DESC")->fetchAll();

// Audit Log with LIMIT/OFFSET pagination
$totalAudits    = (int)$pdo->query("SELECT COUNT(*) FROM Booking_Audit")->fetchColumn();
$auditsPerPage  = 6;
$totalAuditPages = max(1, (int)ceil($totalAudits / $auditsPerPage));
$auditPage      = max(1, min($totalAuditPages, (int)($_GET['audit_page'] ?? 1)));
$auditOffset    = ($auditPage - 1) * $auditsPerPage;

$auditStmt = $pdo->prepare("
  SELECT ba.audit_id, ba.booking_id, ba.old_status, ba.new_status, ba.changed_at,
         f.flight_no, u.full_name AS customer_name
  FROM Booking_Audit ba
  JOIN Booking b ON ba.booking_id = b.booking_id
  JOIN Flight f  ON b.flight_id = f.flight_id
  JOIN User u    ON b.user_id = u.user_id
  ORDER BY ba.changed_at DESC, ba.audit_id DESC
  LIMIT :limit_rows OFFSET :offset_rows
");
$auditStmt->bindValue(':limit_rows', $auditsPerPage, PDO::PARAM_INT);
$auditStmt->bindValue(':offset_rows', $auditOffset, PDO::PARAM_INT);
$auditStmt->execute();
$audits = $auditStmt->fetchAll();

$pageTitle  = 'Admin Dashboard — SkyBook';
$activePage = 'admin';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <h1>Admin Dashboard</h1>
    <p class="muted">Complex route analytics, full CRUD management, LIKE search, paginated tables, and Booking_Audit trigger logs.</p>

    <?php if ($notice): ?>
      <div class="card" style="margin: 16px 0; border-color: #BBF7D0; background: #F0FDF4; color: #166534;">
        <?= e($notice) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <!-- Dashboard KPIs (Complex Aggregate Query) -->
    <div class="kpi-grid">
      <div class="card kpi-card">
        <div class="muted">Confirmed Revenue</div>
        <div class="kpi-value mono">Tk <?= number_format((float)$kpis['confirmed_revenue'], 0) ?></div>
        <div class="muted mono"><?= (int)$kpis['confirmed_bookings'] ?> active bookings</div>
      </div>
      <div class="card kpi-card">
        <div class="muted">Fleet Seat Occupancy</div>
        <div class="kpi-value mono"><?= number_format((float)$kpis['fleet_occupancy_pct'], 1) ?>%</div>
        <div class="muted">Across all scheduled seats</div>
      </div>
      <div class="card kpi-card">
        <div class="muted">Passengers Carried</div>
        <div class="kpi-value mono"><?= (int)$kpis['total_passengers'] ?></div>
        <div class="muted"><?= (int)$kpis['cancelled_bookings'] ?> cancelled bookings</div>
      </div>
      <div class="card kpi-card">
        <div class="muted">Total Refunds Issued</div>
        <div class="kpi-value mono">Tk <?= number_format((float)$kpis['total_refunded'], 0) ?></div>
        <div class="muted">Computed via Refund_Policy</div>
      </div>
    </div>

    <!-- Complex Query Table: Route Revenue & Occupancy Breakdown -->
    <h2 style="margin-top: 28px;">Route Performance & Revenue Statistics (Complex SQL Query)</h2>
    <div class="table-wrap" style="margin-bottom: 28px;">
      <table class="data-table">
        <thead>
          <tr>
            <th>Route</th>
            <th>Cities</th>
            <th class="text-right">Flights</th>
            <th class="text-right">Avg Occupancy</th>
            <th class="text-right">Confirmed</th>
            <th class="text-right">Passengers</th>
            <th class="text-right">Gross Revenue</th>
            <th class="text-right">Refunded</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($routeAnalytics as $ra): ?>
            <tr>
              <td class="mono"><strong><?= e($ra['route_code']) ?></strong></td>
              <td><?= e($ra['route_cities']) ?></td>
              <td class="text-right mono"><?= (int)$ra['flight_count'] ?></td>
              <td class="text-right mono"><?= number_format((float)$ra['avg_occupancy_pct'], 1) ?>%</td>
              <td class="text-right mono"><?= (int)$ra['confirmed_count'] ?></td>
              <td class="text-right mono"><?= (int)$ra['passenger_count'] ?></td>
              <td class="text-right mono">Tk <?= number_format((float)$ra['gross_revenue'], 0) ?></td>
              <td class="text-right mono">Tk <?= number_format((float)$ra['refunded_amount'], 0) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- Create or Update Flight Form -->
    <div class="card" style="margin-bottom: 28px;">
      <h2><?= $editFlight ? 'Edit Flight #' . (int)$editFlight['flight_id'] : 'Add New Flight' ?></h2>
      <form method="POST" class="admin-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $editFlight ? 'update_flight' : 'add_flight' ?>">
        <?php if ($editFlight): ?>
          <input type="hidden" name="flight_id" value="<?= (int)$editFlight['flight_id'] ?>">
        <?php endif; ?>

        <div class="field">
          <label>Flight No</label>
          <input type="text" name="flight_no" required placeholder="BG 391" value="<?= e($editFlight['flight_no'] ?? '') ?>">
        </div>
        <div class="field">
          <label>Airline</label>
          <select name="airline_id">
            <?php foreach ($airlines as $a): ?>
              <option value="<?= (int)$a['airline_id'] ?>" <?= ($editFlight && (int)$editFlight['airline_id'] === (int)$a['airline_id']) ? 'selected' : '' ?>>
                <?= e($a['iata_code'] . ' — ' . $a['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Aircraft</label>
          <select name="aircraft_id">
            <?php foreach ($aircraft as $ac): ?>
              <option value="<?= (int)$ac['aircraft_id'] ?>" <?= ($editFlight && (int)$editFlight['aircraft_id'] === (int)$ac['aircraft_id']) ? 'selected' : '' ?>>
                <?= e($ac['model']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Origin</label>
          <select name="origin_id">
            <?php foreach ($airports as $ap): ?>
              <option value="<?= (int)$ap['airport_id'] ?>" <?= ($editFlight && (int)$editFlight['origin_id'] === (int)$ap['airport_id']) ? 'selected' : '' ?>>
                <?= e($ap['iata_code'] . ' — ' . $ap['city']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Destination</label>
          <select name="dest_id">
            <?php foreach ($airports as $ap): ?>
              <option value="<?= (int)$ap['airport_id'] ?>" <?= ($editFlight && (int)$editFlight['dest_id'] === (int)$ap['airport_id']) ? 'selected' : '' ?>>
                <?= e($ap['iata_code'] . ' — ' . $ap['city']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label>Departure</label>
          <input type="datetime-local" name="departure_time" required value="<?= $editFlight ? e(substr(str_replace(' ', 'T', $editFlight['departure_time']), 0, 16)) : '' ?>">
        </div>
        <div class="field">
          <label>Arrival</label>
          <input type="datetime-local" name="arrival_time" required value="<?= $editFlight ? e(substr(str_replace(' ', 'T', $editFlight['arrival_time']), 0, 16)) : '' ?>">
        </div>
        <div class="field">
          <label>Base Price (Tk)</label>
          <input type="number" name="base_price" required min="10" value="<?= e($editFlight ? (string)(int)$editFlight['base_price'] : '15000') ?>">
        </div>
        <div style="display:flex;gap:8px;align-items:end;">
          <button type="submit" class="btn btn-primary"><?= $editFlight ? 'Update Flight' : 'Save Flight' ?></button>
          <?php if ($editFlight): ?>
            <a href="admin.php" class="btn btn-outline">Cancel</a>
          <?php endif; ?>
        </div>
      </form>
    </div>

    <!-- Scheduled Flights Table (LIKE Search + LIMIT Pagination + Edit/Delete) -->
    <div class="section-head">
      <div>
        <h2>Scheduled Flights</h2>
        <span class="muted mono"><?= $totalFlights ?> flights · Page <?= $flightPage ?> of <?= $totalFlightPages ?></span>
      </div>

      <form method="GET" action="admin.php" class="inline-search">
        <input type="text" name="q" value="<?= e($flightSearch) ?>" placeholder="Search flight, airline, route...">
        <button type="submit" class="btn btn-outline">Search</button>
        <?php if ($flightSearch !== ''): ?>
          <a href="admin.php" class="btn btn-outline">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="table-wrap" style="margin-bottom: 16px;">
      <table class="data-table">
        <thead>
          <tr><th>Flight</th><th>Airline</th><th>Route</th><th>Departure</th><th class="text-right">Occupancy</th><th class="text-right">Base Fare</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($flights as $f): ?>
            <tr>
              <td class="mono"><?= e($f['flight_no']) ?></td>
              <td><?= e($f['airline']) ?></td>
              <td class="mono"><?= e($f['orig'] . ' → ' . $f['dest']) ?></td>
              <td class="mono"><?= e($f['departure_time']) ?></td>
              <td class="text-right mono"><?= number_format((float)$f['occupancy_pct'], 0) ?>%</td>
              <td class="text-right mono">Tk <?= number_format((float)$f['base_price'], 0) ?></td>
              <td>
                <div class="action-row">
                  <a href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'flight_page' => $flightPage, 'edit_flight_id' => (int)$f['flight_id']]))) ?>" class="btn btn-outline">Edit</a>
                  <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_flight">
                    <input type="hidden" name="flight_id" value="<?= (int)$f['flight_id'] ?>">
                    <button type="submit" class="btn btn-danger">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalFlightPages > 1): ?>
      <nav class="pagination" style="margin-bottom: 28px;" aria-label="Flights pagination">
        <?php if ($flightPage > 1): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $flightPage - 1, 'audit_page' => $auditPage]))) ?>">Previous</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalFlightPages; $p++): ?>
          <a class="page-link <?= $p === $flightPage ? 'active' : '' ?>" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $p, 'audit_page' => $auditPage]))) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($flightPage < $totalFlightPages): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $flightPage + 1, 'audit_page' => $auditPage]))) ?>">Next</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>

    <!-- Airlines, Airports, Aircraft Full CRUD -->
    <div class="admin-grid" style="margin-bottom: 28px;">
      <!-- Airline CRUD -->
      <div class="card form-stack">
        <form method="POST" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $editAirline ? 'update_airline' : 'add_airline' ?>">
          <?php if ($editAirline): ?><input type="hidden" name="airline_id" value="<?= (int)$editAirline['airline_id'] ?>"><?php endif; ?>
          <h3><?= $editAirline ? 'Edit Airline' : 'Airlines' ?></h3>
          <div class="field"><label>Name</label><input type="text" name="name" required placeholder="Novoair" value="<?= e($editAirline['name'] ?? '') ?>"></div>
          <div class="field"><label>IATA (2 chars)</label><input type="text" name="iata_code" required maxlength="2" placeholder="VQ" value="<?= e($editAirline['iata_code'] ?? '') ?>"></div>
          <div class="field"><label>Country</label><input type="text" name="country" required placeholder="Bangladesh" value="<?= e($editAirline['country'] ?? '') ?>"></div>
          <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary"><?= $editAirline ? 'Update' : 'Add Airline' ?></button>
            <?php if ($editAirline): ?><a href="admin.php" class="btn btn-outline">Cancel</a><?php endif; ?>
          </div>
        </form>
        <div class="mini-list">
          <?php foreach ($airlines as $a): ?>
            <div class="mini-item">
              <span><strong class="mono"><?= e($a['iata_code']) ?></strong> · <?= e($a['name']) ?></span>
              <span class="action-row">
                <a href="admin.php?edit_airline_id=<?= (int)$a['airline_id'] ?>" class="text-link">Edit</a>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_airline">
                  <input type="hidden" name="airline_id" value="<?= (int)$a['airline_id'] ?>">
                  <button type="submit" class="text-link text-danger">Del</button>
                </form>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Airport CRUD -->
      <div class="card form-stack">
        <form method="POST" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $editAirport ? 'update_airport' : 'add_airport' ?>">
          <?php if ($editAirport): ?><input type="hidden" name="airport_id" value="<?= (int)$editAirport['airport_id'] ?>"><?php endif; ?>
          <h3><?= $editAirport ? 'Edit Airport' : 'Airports' ?></h3>
          <div class="field"><label>Airport Name</label><input type="text" name="name" required placeholder="Osmani Intl" value="<?= e($editAirport['name'] ?? '') ?>"></div>
          <div class="field"><label>IATA (3 chars)</label><input type="text" name="iata_code" required maxlength="3" placeholder="ZYL" value="<?= e($editAirport['iata_code'] ?? '') ?>"></div>
          <div class="field"><label>City</label><input type="text" name="city" required placeholder="Sylhet" value="<?= e($editAirport['city'] ?? '') ?>"></div>
          <div class="field"><label>Country</label><input type="text" name="country" required placeholder="Bangladesh" value="<?= e($editAirport['country'] ?? '') ?>"></div>
          <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary"><?= $editAirport ? 'Update' : 'Add Airport' ?></button>
            <?php if ($editAirport): ?><a href="admin.php" class="btn btn-outline">Cancel</a><?php endif; ?>
          </div>
        </form>
        <div class="mini-list">
          <?php foreach ($airports as $ap): ?>
            <div class="mini-item">
              <span><strong class="mono"><?= e($ap['iata_code']) ?></strong> · <?= e($ap['city']) ?></span>
              <span class="action-row">
                <a href="admin.php?edit_airport_id=<?= (int)$ap['airport_id'] ?>" class="text-link">Edit</a>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_airport">
                  <input type="hidden" name="airport_id" value="<?= (int)$ap['airport_id'] ?>">
                  <button type="submit" class="text-link text-danger">Del</button>
                </form>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Aircraft CRUD -->
      <div class="card form-stack">
        <form method="POST" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $editAircraft ? 'update_aircraft' : 'add_aircraft' ?>">
          <?php if ($editAircraft): ?><input type="hidden" name="aircraft_id" value="<?= (int)$editAircraft['aircraft_id'] ?>"><?php endif; ?>
          <h3><?= $editAircraft ? 'Edit Aircraft' : 'Aircraft' ?></h3>
          <div class="field"><label>Model</label><input type="text" name="model" required placeholder="Airbus A321neo" value="<?= e($editAircraft['model'] ?? '') ?>"></div>
          <div class="field"><label>Total Seats</label><input type="number" name="total_seats" required min="12" value="<?= e($editAircraft ? (string)$editAircraft['total_seats'] : '46') ?>"></div>
          <div class="field">
            <label>Airline</label>
            <select name="airline_id">
              <?php foreach ($airlines as $a): ?>
                <option value="<?= (int)$a['airline_id'] ?>" <?= ($editAircraft && (int)$editAircraft['airline_id'] === (int)$a['airline_id']) ? 'selected' : '' ?>>
                  <?= e($a['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary"><?= $editAircraft ? 'Update' : 'Add Aircraft' ?></button>
            <?php if ($editAircraft): ?><a href="admin.php" class="btn btn-outline">Cancel</a><?php endif; ?>
          </div>
        </form>
        <div class="mini-list">
          <?php foreach ($aircraft as $ac): ?>
            <div class="mini-item">
              <span><?= e($ac['model']) ?></span>
              <span class="action-row">
                <a href="admin.php?edit_aircraft_id=<?= (int)$ac['aircraft_id'] ?>" class="text-link">Edit</a>
                <form method="POST" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_aircraft">
                  <input type="hidden" name="aircraft_id" value="<?= (int)$ac['aircraft_id'] ?>">
                  <button type="submit" class="text-link text-danger">Del</button>
                </form>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Customer Flight Bookings (Multi-table JOIN, LIKE Search, LIMIT Pagination) -->
    <div class="section-head">
      <div>
        <h2>Customer Flight Bookings</h2>
        <span class="muted mono"><?= $totalCustomerBookings ?> reservations · Page <?= $bookingPage ?> of <?= $totalBookingPages ?></span>
      </div>

      <form method="GET" action="admin.php" class="inline-search">
        <input type="hidden" name="q" value="<?= e($flightSearch) ?>">
        <input type="text" name="bq" value="<?= e($bookingSearch) ?>" placeholder="Search customer, flight, passenger...">
        <button type="submit" class="btn btn-outline">Search</button>
        <?php if ($bookingSearch !== ''): ?>
          <a href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null]))) ?>" class="btn btn-outline">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <div class="table-wrap" style="margin-bottom: 16px;">
      <table class="data-table">
        <thead>
          <tr>
            <th>Booking</th>
            <th>Customer</th>
            <th>Flight &amp; Route</th>
            <th>Passengers &amp; Seats</th>
            <th class="text-right">Fare &amp; Payment</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($customerBookings)): ?>
            <tr><td colspan="7" class="muted">No customer flight bookings found yet.</td></tr>
          <?php else: ?>
            <?php foreach ($customerBookings as $cb): ?>
              <tr>
                <td class="mono">
                  <strong>#<?= (int)$cb['booking_id'] ?></strong><br>
                  <span class="muted"><?= e($cb['booking_date']) ?></span>
                </td>
                <td>
                  <strong><?= e($cb['customer_name']) ?></strong><br>
                  <span class="muted"><?= e($cb['customer_email']) ?></span>
                </td>
                <td>
                  <span class="mono"><strong><?= e($cb['flight_no']) ?></strong> · <?= e($cb['orig_code'] . ' → ' . $cb['dest_code']) ?></span><br>
                  <span class="muted"><?= e($cb['airline_name']) ?> · <?= e($cb['departure_time']) ?></span>
                </td>
                <td><?= e($cb['passenger_seats'] ?: '—') ?></td>
                <td class="text-right mono">
                  <strong>Tk <?= number_format((float)$cb['total_amount'], 0) ?></strong><br>
                  <span class="muted">
                    <?= e($cb['pay_method'] ?: '—') ?> · <?= e($cb['payment_status'] ?: '—') ?>
                    <?php if ($cb['payment_status'] === 'REFUNDED' && $cb['refund_percent'] !== null): ?>
                      (<?= number_format((float)$cb['refund_percent'], 0) ?>% refund)
                    <?php endif; ?>
                  </span>
                </td>
                <td class="mono"><strong><?= e($cb['status']) ?></strong></td>
                <td>
                  <div class="action-row">
                    <?php if ($cb['status'] === 'CONFIRMED'): ?>
                      <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="admin_cancel_booking">
                        <input type="hidden" name="booking_id" value="<?= (int)$cb['booking_id'] ?>">
                        <button type="submit" class="btn btn-danger">Cancel &amp; Refund</button>
                      </form>
                    <?php elseif ($cb['status'] === 'CANCELLED'): ?>
                      <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="admin_delete_booking">
                        <input type="hidden" name="booking_id" value="<?= (int)$cb['booking_id'] ?>">
                        <button type="submit" class="btn btn-outline">Delete</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalBookingPages > 1): ?>
      <nav class="pagination" style="margin-bottom: 28px;" aria-label="Customer bookings pagination">
        <?php if ($bookingPage > 1): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage - 1, 'flight_page' => $flightPage, 'audit_page' => $auditPage]))) ?>">Previous</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalBookingPages; $p++): ?>
          <a class="page-link <?= $p === $bookingPage ? 'active' : '' ?>" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $p, 'flight_page' => $flightPage, 'audit_page' => $auditPage]))) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($bookingPage < $totalBookingPages): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage + 1, 'flight_page' => $flightPage, 'audit_page' => $auditPage]))) ?>">Next</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>

    <!-- Booking Audit Trail (Paginated Trigger Log) -->
    <div class="section-head">
      <h2>Booking Audit Trail (Automatic Trigger Log)</h2>
      <span class="muted mono"><?= $totalAudits ?> entries · Page <?= $auditPage ?> of <?= $totalAuditPages ?></span>
    </div>
    <div class="table-wrap" style="margin-bottom: 16px;">
      <table class="data-table">
        <thead><tr><th>Audit ID</th><th>Booking</th><th>Flight</th><th>Customer</th><th>Old Status</th><th>New Status</th><th>Changed At</th></tr></thead>
        <tbody>
          <?php if (empty($audits)): ?>
            <tr><td colspan="7" class="muted">No audit events recorded yet. Book or cancel a flight to trigger entries.</td></tr>
          <?php else: ?>
            <?php foreach ($audits as $a): ?>
              <tr>
                <td class="mono">#<?= (int)$a['audit_id'] ?></td>
                <td class="mono">#<?= (int)$a['booking_id'] ?></td>
                <td class="mono"><?= e($a['flight_no']) ?></td>
                <td><?= e($a['customer_name']) ?></td>
                <td class="mono"><?= e($a['old_status']) ?></td>
                <td class="mono"><?= e($a['new_status']) ?></td>
                <td class="mono"><?= e($a['changed_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalAuditPages > 1): ?>
      <nav class="pagination" style="margin-bottom: 28px;" aria-label="Audit log pagination">
        <?php if ($auditPage > 1): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $flightPage, 'audit_page' => $auditPage - 1]))) ?>">Previous</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $totalAuditPages; $p++): ?>
          <a class="page-link <?= $p === $auditPage ? 'active' : '' ?>" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $flightPage, 'audit_page' => $p]))) ?>"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($auditPage < $totalAuditPages): ?>
          <a class="page-link" href="admin.php?<?= e(http_build_query(array_filter(['q' => $flightSearch ?: null, 'bq' => $bookingSearch ?: null, 'booking_page' => $bookingPage, 'flight_page' => $flightPage, 'audit_page' => $auditPage + 1]))) ?>">Next</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>

    <!-- Cancellation & Refund Rules Reference -->
    <div class="section-head">
      <div>
        <h2>Cancellation &amp; Refund Rules (Refund_Policy)</h2>
        <span class="muted">Applied automatically by <code>sp_cancel_booking_with_refund</code> when cancelling a confirmed booking.</span>
      </div>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Policy ID</th><th class="text-right">Min Hours Before Departure</th><th class="text-right">Refund Percent</th></tr></thead>
        <tbody>
          <?php foreach ($refundPolicies as $rp): ?>
            <tr>
              <td class="mono">#<?= (int)$rp['policy_id'] ?></td>
              <td class="text-right mono"><?= (int)$rp['min_hours_before'] ?>h</td>
              <td class="text-right mono"><strong><?= number_format((float)$rp['refund_percent'], 0) ?>%</strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
