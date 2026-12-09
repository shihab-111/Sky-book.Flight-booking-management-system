<?php
// index.php — Home Banner, LIKE Keyword Search, Stored Function Fare, JOINs & LIMIT Pagination
require_once __DIR__ . '/config/db.php';

$pageTitle  = 'SkyBook — Search Flights';
$activePage = 'flights';

$airports = $pdo->query("SELECT airport_id, iata_code, city FROM Airport ORDER BY city ASC")->fetchAll();

$keyword  = trim($_GET['q'] ?? '');
$originId = isset($_GET['origin_id']) && $_GET['origin_id'] !== '' ? (int)$_GET['origin_id'] : null;
$destId   = isset($_GET['dest_id']) && $_GET['dest_id'] !== '' ? (int)$_GET['dest_id'] : null;
$date     = trim($_GET['date'] ?? '');
$rawClass = trim($_GET['class'] ?? '');
$class    = in_array($rawClass, ['Economy', 'Business', 'First'], true) ? $rawClass : '';
$fareClass = $class !== '' ? $class : 'Economy';

$whereSql = " WHERE 1 = 1";
$params = [];

if ($keyword !== '') {
    $whereSql .= " AND (
      f.flight_no LIKE :kw1
      OR al.name LIKE :kw2
      OR o.city LIKE :kw3
      OR o.iata_code LIKE :kw4
      OR d.city LIKE :kw5
      OR d.iata_code LIKE :kw6
    )";
    $likeVal = '%' . $keyword . '%';
    $params[':kw1'] = $likeVal;
    $params[':kw2'] = $likeVal;
    $params[':kw3'] = $likeVal;
    $params[':kw4'] = $likeVal;
    $params[':kw5'] = $likeVal;
    $params[':kw6'] = $likeVal;
}
if ($originId) {
    $whereSql .= " AND f.origin_id = :origin_id";
    $params[':origin_id'] = $originId;
}
if ($destId) {
    $whereSql .= " AND f.dest_id = :dest_id";
    $params[':dest_id'] = $destId;
}
if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $whereSql .= " AND DATE(f.departure_time) = :dep_date";
    $params[':dep_date'] = $date;
}

// Count total matching flights for pagination
$countSql = "
  SELECT COUNT(DISTINCT f.flight_id)
  FROM Flight f
  JOIN Airline al ON f.airline_id = al.airline_id
  JOIN Airport o  ON f.origin_id = o.airport_id
  JOIN Airport d  ON f.dest_id = d.airport_id
  {$whereSql}
";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalFlights = (int)$countStmt->fetchColumn();

$perPage    = 4;
$totalPages = max(1, (int)ceil($totalFlights / $perPage));
$page       = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$offset     = ($page - 1) * $perPage;

// Main query using JOINs + MySQL stored function fn_calculate_seat_fare() + LIMIT / OFFSET
$sql = "
  SELECT f.flight_id, f.flight_no, f.departure_time, f.arrival_time, f.base_price,
         fn_calculate_seat_fare(f.base_price, :fare_class) AS display_price,
         al.name AS airline_name, ac.model AS aircraft_model,
         o.iata_code AS origin_code, o.city AS origin_city,
         d.iata_code AS dest_code, d.city AS dest_city,
         SUM(CASE WHEN s.status = 'AVAILABLE' THEN 1 ELSE 0 END) AS open_seats
  FROM Flight f
  JOIN Airline al  ON f.airline_id = al.airline_id
  JOIN Aircraft ac ON f.aircraft_id = ac.aircraft_id
  JOIN Airport o   ON f.origin_id = o.airport_id
  JOIN Airport d   ON f.dest_id = d.airport_id
  LEFT JOIN Seat s ON s.flight_id = f.flight_id
       " . ($class !== '' ? "AND s.class = :seat_class" : "") . "
  {$whereSql}
  GROUP BY f.flight_id, f.flight_no, f.departure_time, f.arrival_time, f.base_price,
           al.name, ac.model, o.iata_code, o.city, d.iata_code, d.city
  ORDER BY f.departure_time ASC
  LIMIT :limit_rows OFFSET :offset_rows
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':fare_class', $fareClass, PDO::PARAM_STR);
if ($class !== '') {
    $stmt->bindValue(':seat_class', $class, PDO::PARAM_STR);
}
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$stmt->bindValue(':limit_rows', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset_rows', $offset, PDO::PARAM_INT);
$stmt->execute();
$flights = $stmt->fetchAll();

function build_flight_page_url(int $targetPage, string $keyword, ?int $originId, ?int $destId, string $date, string $class): string {
    $qs = array_filter([
        'q'         => $keyword !== '' ? $keyword : null,
        'origin_id' => $originId,
        'dest_id'   => $destId,
        'date'      => $date !== '' ? $date : null,
        'class'     => $class !== '' ? $class : null,
        'page'      => $targetPage,
    ], fn($v) => $v !== null && $v !== '');
    return 'index.php?' . http_build_query($qs);
}

include __DIR__ . '/includes/header.php';
?>

<!-- Hero Banner Photo Section -->
<section class="hero-banner">
  <img src="images/skybook_banner.jpg" alt="Commercial passenger aircraft flying above clouds at sunrise" class="hero-bg">
  <div class="hero-scrim"></div>
  <div class="container hero-content">
    <h1>Simple flight booking with live seat availability.</h1>
    <p>Search routes, select your cabin seat, and confirm your ticket in minutes.</p>
  </div>
</section>

<!-- Keyword (LIKE) + From / To / Date / Class Search Section below banner -->
<div class="container search-wrapper">
  <form method="GET" action="index.php" class="search-box search-box-wide">
    <div class="field">
      <label for="q">Search (Flight / Airline / City)</label>
      <input type="text" name="q" id="q" value="<?= e($keyword) ?>" placeholder="e.g. BG 347, Emirates, Dubai">
    </div>

    <div class="field">
      <label for="origin_id">From</label>
      <select name="origin_id" id="origin_id">
        <option value="">All Origins</option>
        <?php foreach ($airports as $ap): ?>
          <option value="<?= (int)$ap['airport_id'] ?>" <?= $originId === (int)$ap['airport_id'] ? 'selected' : '' ?>>
            <?= e($ap['iata_code']) ?> — <?= e($ap['city']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="dest_id">To</label>
      <select name="dest_id" id="dest_id">
        <option value="">All Destinations</option>
        <?php foreach ($airports as $ap): ?>
          <option value="<?= (int)$ap['airport_id'] ?>" <?= $destId === (int)$ap['airport_id'] ? 'selected' : '' ?>>
            <?= e($ap['iata_code']) ?> — <?= e($ap['city']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="field">
      <label for="date">Date</label>
      <input type="date" name="date" id="date" value="<?= e($date) ?>">
    </div>

    <div class="field">
      <label for="class">Class</label>
      <select name="class" id="class">
        <option value="">All Classes</option>
        <option value="Economy"  <?= $class === 'Economy'  ? 'selected' : '' ?>>Economy</option>
        <option value="Business" <?= $class === 'Business' ? 'selected' : '' ?>>Business</option>
        <option value="First"    <?= $class === 'First'    ? 'selected' : '' ?>>First</option>
      </select>
    </div>

    <button type="submit" class="btn btn-primary search-btn">Search</button>
  </form>
</div>

<!-- Available Flights List -->
<section class="section">
  <div class="container">
    <div class="section-head">
      <h2>Available Flights</h2>
      <div style="display:flex;align-items:center;gap:12px;">
        <span class="muted mono">
          <?= $totalFlights ?> flights · Page <?= $page ?> of <?= $totalPages ?>
        </span>
        <?php if ($keyword !== '' || $originId || $destId || $date !== '' || $class !== ''): ?>
          <a href="index.php" class="btn btn-outline">Reset</a>
        <?php endif; ?>
      </div>
    </div>

    <?php if (empty($flights)): ?>
      <div class="card empty-box">
        <p>No flights match your search filters.</p>
        <a href="index.php" class="btn btn-outline">Reset Search</a>
      </div>
    <?php else: ?>
      <div class="flight-list">
        <?php foreach ($flights as $f): ?>
          <article class="card flight-row">
            <div>
              <strong class="mono"><?= e($f['flight_no']) ?></strong> · <?= e($f['airline_name']) ?>
              <div class="muted"><?= e($f['aircraft_model']) ?> · <?= date('M d, Y', strtotime($f['departure_time'])) ?></div>
            </div>

            <div class="route-times">
              <div>
                <div class="time mono"><?= date('H:i', strtotime($f['departure_time'])) ?></div>
                <div class="muted"><?= e($f['origin_code']) ?> · <?= e($f['origin_city']) ?></div>
              </div>
              <div class="route-line"></div>
              <div class="text-right">
                <div class="time mono"><?= date('H:i', strtotime($f['arrival_time'])) ?></div>
                <div class="muted"><?= e($f['dest_code']) ?> · <?= e($f['dest_city']) ?></div>
              </div>
            </div>

            <div class="flight-action">
              <div class="text-right">
                <div class="price mono">Tk <?= number_format((float)$f['display_price'], 0) ?></div>
                <div class="muted"><?= (int)$f['open_seats'] ?> seats open · <?= e($fareClass) ?></div>
              </div>
              <?php if ((int)$f['open_seats'] > 0): ?>
                <a href="seat_select.php?flight_id=<?= (int)$f['flight_id'] ?>" class="btn btn-primary">
                  Select Seat
                </a>
              <?php else: ?>
                <span class="muted">Sold Out</span>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <!-- Pagination Controls (SQL LIMIT / OFFSET) -->
      <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Flights pagination">
          <?php if ($page > 1): ?>
            <a class="page-link" href="<?= e(build_flight_page_url($page - 1, $keyword, $originId, $destId, $date, $class)) ?>">Previous</a>
          <?php endif; ?>

          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
            <a
              class="page-link <?= $p === $page ? 'active' : '' ?>"
              href="<?= e(build_flight_page_url($p, $keyword, $originId, $destId, $date, $class)) ?>"
            >
              <?= $p ?>
            </a>
          <?php endfor; ?>

          <?php if ($page < $totalPages): ?>
            <a class="page-link" href="<?= e(build_flight_page_url($page + 1, $keyword, $originId, $destId, $date, $class)) ?>">Next</a>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<?php include __DIR__ . '/includes/footer.php'; ?>
