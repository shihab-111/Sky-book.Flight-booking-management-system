<?php
// my_bookings.php — Reservations, Passenger Update (CRUD), LIKE Search, LIMIT Pagination & Refund Procedure
require_once __DIR__ . '/config/db.php';

$user   = require_login();
$notice = '';
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'cancel' || isset($_POST['cancel_booking_id'])) {
        $bid = (int)($_POST['cancel_booking_id'] ?? 0);
        $ownStmt = $pdo->prepare("SELECT booking_id, user_id, status FROM Booking WHERE booking_id = ?");
        $ownStmt->execute([$bid]);
        $row = $ownStmt->fetch();

        if (!$row || ($user['role'] !== 'admin' && (int)$row['user_id'] !== (int)$user['user_id'])) {
            $error = 'You do not have permission to cancel this booking.';
        } elseif ($row['status'] !== 'CONFIRMED') {
            $error = 'Only confirmed bookings can be cancelled.';
        } else {
            $proc = $pdo->prepare("CALL sp_cancel_booking_with_refund(?)");
            $proc->execute([$bid]);
            $proc->closeCursor();
            header('Location: my_bookings.php?cancelled=' . $bid);
            exit;
        }
    } elseif ($action === 'update_passenger') {
        $bid      = (int)($_POST['booking_id'] ?? 0);
        $fullName = trim($_POST['full_name'] ?? '');
        $passport = strtoupper(trim($_POST['passport_no'] ?? ''));
        $dob      = trim($_POST['date_of_birth'] ?? '');

        $ownStmt = $pdo->prepare("SELECT booking_id, user_id, status FROM Booking WHERE booking_id = ?");
        $ownStmt->execute([$bid]);
        $row = $ownStmt->fetch();

        if (!$row || ($user['role'] !== 'admin' && (int)$row['user_id'] !== (int)$user['user_id'])) {
            $error = 'You do not have permission to edit this booking.';
        } elseif ($row['status'] !== 'CONFIRMED') {
            $error = 'Only confirmed bookings can be updated.';
        } elseif ($fullName === '' || $passport === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob)) {
            $error = 'Please provide valid passenger name, passport number, and date of birth.';
        } else {
            $upd = $pdo->prepare("
              UPDATE Passenger
              SET full_name = ?, passport_no = ?, date_of_birth = ?
              WHERE booking_id = ?
            ");
            $upd->execute([$fullName, $passport, $dob, $bid]);
            header('Location: my_bookings.php?updated=' . $bid);
            exit;
        }
    } elseif ($action === 'delete_cancelled') {
        $bid = (int)($_POST['booking_id'] ?? 0);
        $ownStmt = $pdo->prepare("SELECT booking_id, user_id, status FROM Booking WHERE booking_id = ?");
        $ownStmt->execute([$bid]);
        $row = $ownStmt->fetch();

        if (!$row || ($user['role'] !== 'admin' && (int)$row['user_id'] !== (int)$user['user_id'])) {
            $error = 'You do not have permission to remove this record.';
        } elseif ($row['status'] !== 'CANCELLED') {
            $error = 'Cancel an active booking first before removing it from history.';
        } else {
            $pdo->prepare("DELETE FROM Booking WHERE booking_id = ?")->execute([$bid]);
            header('Location: my_bookings.php?deleted=' . $bid);
            exit;
        }
    }
}

if (isset($_GET['booked'])) {
    $notice = 'Booking #' . (int)$_GET['booked'] . ' confirmed and seat locked in MySQL.';
} elseif (isset($_GET['cancelled'])) {
    $notice = 'Booking #' . (int)$_GET['cancelled'] . ' cancelled. Seat released, refund recorded, and audit log written.';
} elseif (isset($_GET['updated'])) {
    $notice = 'Passenger details for Booking #' . (int)$_GET['updated'] . ' updated.';
} elseif (isset($_GET['deleted'])) {
    $notice = 'Cancelled Booking #' . (int)$_GET['deleted'] . ' deleted from history.';
}

// Search using LIKE + Role filter
$keyword = trim($_GET['q'] ?? '');
$whereParts = [];
$params = [];

if ($user['role'] !== 'admin') {
    $whereParts[] = 'b.user_id = :uid';
    $params[':uid'] = (int)$user['user_id'];
}
if ($keyword !== '') {
    $whereParts[] = '(f.flight_no LIKE :kw1 OR o.iata_code LIKE :kw2 OR d.iata_code LIKE :kw3 OR ps.full_name LIKE :kw4 OR b.status LIKE :kw5)';
    $likeVal = '%' . $keyword . '%';
    $params[':kw1'] = $likeVal;
    $params[':kw2'] = $likeVal;
    $params[':kw3'] = $likeVal;
    $params[':kw4'] = $likeVal;
    $params[':kw5'] = $likeVal;
}

$whereSql = $whereParts ? (' WHERE ' . implode(' AND ', $whereParts)) : '';

$countSql = "
  SELECT COUNT(DISTINCT b.booking_id)
  FROM Booking b
  JOIN Flight f  ON b.flight_id = f.flight_id
  JOIN Airport o ON f.origin_id = o.airport_id
  JOIN Airport d ON f.dest_id = d.airport_id
  LEFT JOIN Passenger ps ON ps.booking_id = b.booking_id
  {$whereSql}
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalBookings = (int)$countStmt->fetchColumn();

$perPage    = 5;
$totalPages = max(1, (int)ceil($totalBookings / $perPage));
$page       = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$offset     = ($page - 1) * $perPage;

$listSql = "
  SELECT b.booking_id, b.booking_date, b.status, b.total_amount,
         u.full_name AS customer_name,
         f.flight_no, f.departure_time, o.iata_code AS orig, d.iata_code AS dest,
         ps.full_name AS passenger_name, ps.passport_no, ps.date_of_birth,
         s.seat_no, s.class AS seat_class,
         p.method, p.payment_status, rp.refund_percent
  FROM Booking b
  JOIN User u    ON b.user_id = u.user_id
  JOIN Flight f  ON b.flight_id = f.flight_id
  JOIN Airport o ON f.origin_id = o.airport_id
  JOIN Airport d ON f.dest_id = d.airport_id
  LEFT JOIN Passenger ps     ON ps.booking_id = b.booking_id
  LEFT JOIN Seat s           ON ps.seat_id = s.seat_id
  LEFT JOIN Payment p        ON p.booking_id = b.booking_id
  LEFT JOIN Refund_Policy rp ON p.policy_id = rp.policy_id
  {$whereSql}
  ORDER BY b.booking_date DESC
  LIMIT :limit_rows OFFSET :offset_rows
";
$stmt = $pdo->prepare($listSql);
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':limit_rows', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset_rows', $offset, PDO::PARAM_INT);
$stmt->execute();
$bookings = $stmt->fetchAll();

// Optional Edit Passenger modal/card target
$editBooking = null;
if (isset($_GET['edit_id'])) {
    $editId = (int)$_GET['edit_id'];
    foreach ($bookings as $b) {
        if ((int)$b['booking_id'] === $editId && $b['status'] === 'CONFIRMED') {
            $editBooking = $b;
            break;
        }
    }
}

$pageTitle  = 'My Bookings — SkyBook';
$activePage = 'bookings';
include __DIR__ . '/includes/header.php';
?>

<section class="section">
  <div class="container">
    <div class="section-head">
      <div>
        <h1><?= $user['role'] === 'admin' ? 'All Bookings' : 'My Bookings' ?></h1>
        <span class="muted mono"><?= $totalBookings ?> records · Page <?= $page ?> of <?= $totalPages ?></span>
      </div>

      <form method="GET" action="my_bookings.php" class="inline-search">
        <input type="text" name="q" value="<?= e($keyword) ?>" placeholder="Search flight, route, passenger...">
        <button type="submit" class="btn btn-outline">Search</button>
        <?php if ($keyword !== ''): ?>
          <a href="my_bookings.php" class="btn btn-outline">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <?php if ($notice): ?>
      <div class="card" style="margin-bottom: 16px; border-color: #BBF7D0; background: #F0FDF4; color: #166534;">
        <?= e($notice) ?>
      </div>
    <?php endif; ?>

    <?php if ($error): ?>
      <div class="alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($editBooking): ?>
      <div class="card" style="margin-bottom: 20px;">
        <h2>Edit Passenger Details · Booking #<?= (int)$editBooking['booking_id'] ?></h2>
        <form method="POST" class="admin-grid">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="update_passenger">
          <input type="hidden" name="booking_id" value="<?= (int)$editBooking['booking_id'] ?>">

          <div class="field">
            <label>Passenger Name</label>
            <input type="text" name="full_name" required value="<?= e($editBooking['passenger_name']) ?>">
          </div>
          <div class="field">
            <label>Passport No</label>
            <input type="text" name="passport_no" required value="<?= e($editBooking['passport_no']) ?>">
          </div>
          <div class="field">
            <label>Date of Birth</label>
            <input type="date" name="date_of_birth" required value="<?= e($editBooking['date_of_birth']) ?>">
          </div>
          <div style="display:flex;gap:8px;align-items:end;">
            <button type="submit" class="btn btn-primary">Save Update</button>
            <a href="my_bookings.php" class="btn btn-outline">Cancel</a>
          </div>
        </form>
      </div>
    <?php endif; ?>

    <?php if (empty($bookings)): ?>
      <div class="card empty-box">
        <p><?= $keyword !== '' ? 'No bookings match your search.' : 'You do not have any flight bookings yet.' ?></p>
        <a href="<?= $keyword !== '' ? 'my_bookings.php' : 'index.php' ?>" class="btn btn-primary">
          <?= $keyword !== '' ? 'Show All Bookings' : 'Search Flights' ?>
        </a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Booking</th>
              <?php if ($user['role'] === 'admin'): ?><th>Account</th><?php endif; ?>
              <th>Passenger</th>
              <th>Flight & Route</th>
              <th>Departure</th>
              <th>Seat</th>
              <th>Status</th>
              <th>Payment</th>
              <th class="text-right">Total</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b): ?>
              <tr>
                <td class="mono">#<?= (int)$b['booking_id'] ?></td>
                <?php if ($user['role'] === 'admin'): ?><td><?= e($b['customer_name']) ?></td><?php endif; ?>
                <td>
                  <div><?= e($b['passenger_name'] ?? '—') ?></div>
                  <div class="muted mono" style="font-size:0.75rem;"><?= e($b['passport_no'] ?? '') ?></div>
                </td>
                <td><strong class="mono"><?= e($b['flight_no']) ?></strong> · <?= e($b['orig']) ?> → <?= e($b['dest']) ?></td>
                <td class="mono"><?= date('Y-m-d H:i', strtotime($b['departure_time'])) ?></td>
                <td class="mono"><?= e(($b['seat_no'] ?? '—') . ($b['seat_class'] ? ' (' . $b['seat_class'] . ')' : '')) ?></td>
                <td><?= e($b['status']) ?></td>
                <td><?= e(($b['method'] ?? '—') . ' · ' . ($b['payment_status'] ?? '—')) ?></td>
                <td class="text-right mono">Tk <?= number_format((float)$b['total_amount'], 0) ?></td>
                <td>
                  <div class="action-row">
                    <?php if ($b['status'] === 'CONFIRMED'): ?>
                      <a href="my_bookings.php?<?= e(http_build_query(array_filter(['q' => $keyword ?: null, 'page' => $page, 'edit_id' => (int)$b['booking_id']]))) ?>" class="btn btn-outline">Edit</a>
                      <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="cancel">
                        <input type="hidden" name="cancel_booking_id" value="<?= (int)$b['booking_id'] ?>">
                        <button type="submit" class="btn btn-danger">Cancel</button>
                      </form>
                    <?php else: ?>
                      <span class="muted">
                        <?= $b['refund_percent'] !== null ? (int)$b['refund_percent'] . '% refunded' : 'Cancelled' ?>
                      </span>
                      <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_cancelled">
                        <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                        <button type="submit" class="btn btn-outline">Delete</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Bookings pagination">
          <?php if ($page > 1): ?>
            <a class="page-link" href="my_bookings.php?<?= e(http_build_query(array_filter(['q' => $keyword ?: null, 'page' => $page - 1]))) ?>">Previous</a>
          <?php endif; ?>
          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a class="page-link <?= $p === $page ? 'active' : '' ?>" href="my_bookings.php?<?= e(http_build_query(array_filter(['q' => $keyword ?: null, 'page' => $p]))) ?>"><?= $p ?></a>
          <?php endfor; ?>
          <?php if ($page < $totalPages): ?>
            <a class="page-link" href="my_bookings.php?<?= e(http_build_query(array_filter(['q' => $keyword ?: null, 'page' => $page + 1]))) ?>">Next</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
