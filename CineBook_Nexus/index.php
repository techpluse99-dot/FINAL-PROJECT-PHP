<?php
declare(strict_types=1);
require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/actions.php';

$page = (string) ($_GET['page'] ?? 'home');
// Pages that need a login are checked BEFORE any HTML is sent (otherwise the redirect header fails)
if (in_array($page, ['seats', 'bookings', 'confirmation'], true)) {
    need_login();
}
$nav = ['home' => 'Home', 'movies' => 'Movies', 'schedule' => 'Schedule', 'offers' => 'Offers', 'contact' => 'Contact'];
if (user()) {
    $nav['bookings'] = 'My tickets';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>CineBook Nexus — Book the night</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="navbar">
  <div class="container nav-inner">
    <a class="logo" href="index.php"><span class="logo-mark">CB</span><span class="logo-text">CINE<span>BOOK</span></span></a>
    <nav class="nav-links">
      <?php foreach ($nav as $key => $label): ?>
        <a href="index.php?page=<?= e($key) ?>" class="<?= $page === $key ? 'active' : '' ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
      <?php if (is_staff()): ?><a href="admin.php">Admin</a><?php endif; ?>
    </nav>
    <div class="nav-auth">
      <?php if (user()): ?>
        <span class="muted small"><?= e(user()['name']) ?></span>
        <?= form_open('logout') ?><button class="btn btn-ghost btn-sm" type="submit">Sign out</button></form>
      <?php else: ?>
        <a class="btn btn-ghost btn-sm" href="index.php?page=login">Sign in</a>
        <a class="btn btn-primary btn-sm" href="index.php?page=register">Join</a>
      <?php endif; ?>
    </div>
  </div>
</header>
<main>
<?php flash_show(); ?>

<?php if ($page === 'home'):
    $now  = db()->query("SELECT * FROM movies WHERE status='now_showing' ORDER BY featured DESC, rating DESC LIMIT 6")->fetchAll();
    $soon = db()->query("SELECT * FROM movies WHERE status='coming_soon' ORDER BY release_date LIMIT 4")->fetchAll();
    $hero = $now[0] ?? null;
?>
<section class="hero">
  <?php if ($hero && $hero['poster_url']): ?><div class="hero-bg" style="background-image:url('<?= e($hero['poster_url']) ?>')"></div><?php endif; ?>
  <div class="container hero-inner">
    <div>
      <span class="eyebrow">Now showing</span>
      <?php if ($hero): ?>
        <h1><?= e($hero['title']) ?><br><em>on the big screen.</em></h1>
        <div class="chips" style="margin-top:18px">
          <span class="chip chip-gold">★ <?= e(number_format((float) $hero['rating'], 1)) ?></span>
          <span class="chip"><?= e($hero['genre']) ?></span>
          <span class="chip"><?= (int) $hero['duration'] ?> min</span>
        </div>
        <p class="lead"><?= e(mb_strimwidth((string) $hero['description'], 0, 170, '…')) ?></p>
        <div class="cta-row">
          <a class="btn btn-primary" href="index.php?page=movie&id=<?= (int) $hero['id'] ?>">Get tickets</a>
          <a class="btn btn-ghost" href="index.php?page=schedule">Full schedule</a>
        </div>
      <?php else: ?>
        <h1>Beyond the screen.<br><em>Book the night.</em></h1>
        <p class="lead">No movies yet — add some in the admin panel.</p>
      <?php endif; ?>
    </div>
    <div class="hero-stack">
      <?php foreach (array_slice($now, 0, 3) as $i => $m): ?>
        <a href="index.php?page=movie&id=<?= (int) $m['id'] ?>" style="display:contents">
          <?= str_replace('class="poster"', 'class="poster p' . [2, 1, 3][$i] . '"', poster($m)) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="container">
  <div class="section-head"><div><span class="eyebrow">In cinemas</span><h2>Now showing</h2></div><a class="link-arrow" href="index.php?page=movies">All movies →</a></div>
  <div class="movie-grid"><?php foreach ($now as $m) { movie_card($m); } ?></div>
</section>

<?php if ($soon): ?>
<section class="container">
  <div class="section-head"><div><span class="eyebrow">Mark your calendar</span><h2>Coming soon</h2></div></div>
  <div class="movie-grid"><?php foreach ($soon as $m) { movie_card($m); } ?></div>
</section>
<?php endif; ?>

<?php elseif ($page === 'movies'):
    $status = ($_GET['status'] ?? 'now_showing') === 'coming_soon' ? 'coming_soon' : 'now_showing';
    $q = trim((string) ($_GET['q'] ?? ''));
    $sql = 'SELECT * FROM movies WHERE status = ?';
    $p = [$status];
    if ($q !== '') {
        $sql .= ' AND (title LIKE ? OR genre LIKE ?)';
        $p[] = "%$q%";
        $p[] = "%$q%";
    }
    $st = db()->prepare($sql . ' ORDER BY rating DESC, title');
    $st->execute($p);
    $list = $st->fetchAll();
?>
<section class="container page">
  <span class="eyebrow">Catalogue</span>
  <h1 class="page-title">Movies</h1>
  <form method="get" class="toolbar" style="margin-top:18px">
    <input type="hidden" name="page" value="movies">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search title or genre…">
    <select name="status" style="max-width:180px">
      <option value="now_showing" <?= $status === 'now_showing' ? 'selected' : '' ?>>Now showing</option>
      <option value="coming_soon" <?= $status === 'coming_soon' ? 'selected' : '' ?>>Coming soon</option>
    </select>
    <button class="btn btn-primary btn-sm" type="submit">Filter</button>
  </form>
  <?php if (!$list): ?><p class="muted">No movies match your filters.</p>
  <?php else: ?><div class="movie-grid"><?php foreach ($list as $m) { movie_card($m); } ?></div><?php endif; ?>
</section>

<?php elseif ($page === 'movie'):
    $m = movie((int) ($_GET['id'] ?? 0));
    $times = $m ? showtimes((int) $m['id']) : [];
    $byDay = [];
    foreach ($times as $t) { $byDay[$t['show_date']][] = $t; }
?>
<section class="container page">
<?php if (!$m): ?>
  <h1 class="page-title">Movie not found</h1><a class="link-arrow" href="index.php?page=movies">← Back to movies</a>
<?php else: ?>
  <div class="detail">
    <?= poster($m) ?>
    <div>
      <span class="eyebrow"><?= e($m['genre']) ?></span>
      <h1 class="page-title"><?= e($m['title']) ?></h1>
      <div class="chips" style="margin:14px 0">
        <?php if ($m['status'] === 'now_showing'): ?><span class="chip chip-gold">★ <?= e(number_format((float) $m['rating'], 1)) ?></span><?php else: ?><span class="chip">Coming soon</span><?php endif; ?>
        <span class="chip"><?= (int) $m['duration'] ?> min</span>
        <span class="chip">Release <?= e(date('d M Y', strtotime($m['release_date']))) ?></span>
      </div>
      <p style="max-width:560px;color:#c3d0ea"><?= e($m['description']) ?></p>

      <h2 class="display" style="font-size:1.4rem;margin-top:36px">Showtimes</h2>
      <?php if (!$byDay): ?>
        <p class="muted" style="margin-top:10px"><?= $m['status'] === 'coming_soon' ? 'Tickets are not on sale yet.' : 'No upcoming showtimes for this title.' ?></p>
      <?php else: foreach ($byDay as $day => $items): ?>
        <div class="day-group">
          <div class="day-label"><?= e(date('l, d M', strtotime($day))) ?></div>
          <div class="time-pills">
            <?php foreach ($items as $t): ?>
              <a class="time-pill" href="index.php?page=seats&id=<?= (int) $t['id'] ?>">
                <b><?= e(date('H:i', strtotime($t['show_time']))) ?></b><span><?= e($t['hall']) ?> · <?= e(money($t['price'])) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
<?php endif; ?>
</section>

<?php elseif ($page === 'seats'):
    need_login();
    $sid = (int) ($_GET['id'] ?? 0);
    $st = db()->prepare('SELECT s.*, h.name hall, h.rows_count, h.seats_per_row, m.title, m.genre, m.poster_url, m.poster_color1, m.poster_color2
                         FROM showtimes s JOIN halls h ON h.id = s.hall_id JOIN movies m ON m.id = s.movie_id WHERE s.id = ?');
    $st->execute([$sid]);
    $sh = $st->fetch();
?>
<section class="container page">
<?php if (!$sh || strtotime($sh['show_date'] . ' ' . $sh['show_time']) < time()): ?>
  <h1 class="page-title">Showtime unavailable</h1>
  <p class="muted">This screening has already started or does not exist.</p>
  <p style="margin-top:16px"><a class="link-arrow" href="index.php?page=schedule">← Back to the schedule</a></p>
<?php else:
    $bk = db()->prepare('SELECT seat_label FROM booking_seats WHERE showtime_id = ?');
    $bk->execute([$sid]);
    $taken = array_column($bk->fetchAll(), 'seat_label');
    $rows = (int) $sh['rows_count'];
    $per  = (int) $sh['seats_per_row'];
    $mid  = intdiv($per, 2);
?>
  <span class="eyebrow">Choose your seats</span>
  <h1 class="page-title"><?= e($sh['title']) ?></h1>
  <p class="muted" style="margin-bottom:28px"><?= e(date('l, d M', strtotime($sh['show_date']))) ?> · <?= e(date('H:i', strtotime($sh['show_time']))) ?> · <?= e($sh['hall']) ?></p>

  <?= form_open('book', 'id="seatForm"') ?>
  <input type="hidden" name="showtime_id" value="<?= $sid ?>">
  <div id="seatInputs"></div>
  <div class="seat-layout">
    <div class="card pad">
      <div class="screen-wrap"><div class="screen">SCREEN</div></div>
      <div class="seat-grid" id="seatGrid" data-price="<?= e((string) (float) $sh['price']) ?>">
        <?php for ($r = 0; $r < $rows; $r++): $row = chr(65 + $r); ?>
          <div class="seat-row">
            <span class="rl"><?= $row ?></span>
            <?php for ($c = 1; $c <= $per; $c++): $label = $row . $c; ?>
              <?php if ($c === $mid + 1 && $mid > 0): ?><span class="seat-gap"></span><?php endif; ?>
              <button type="button" class="seat" data-seat="<?= e($label) ?>" <?= in_array($label, $taken, true) ? 'disabled' : '' ?> aria-label="Seat <?= e($label) ?>"><?= $c ?></button>
            <?php endfor; ?>
            <span class="rl"><?= $row ?></span>
          </div>
        <?php endfor; ?>
      </div>
      <div class="legend">
        <span><i style="background:#4b5a86"></i> Free</span>
        <span><i style="background:#8b5cf6"></i> Selected</span>
        <span><i style="background:#151a2e"></i> Taken</span>
      </div>
    </div>

    <aside class="card pad summary">
      <div class="summary-poster">
        <?= poster($sh) ?>
        <div><b><?= e($sh['title']) ?></b><div class="muted small"><?= e($sh['genre']) ?></div></div>
      </div>
      <div class="sum-line"><span class="muted">Price per seat</span><b><?= e(money($sh['price'])) ?></b></div>
      <div class="sum-line"><span class="muted">Seats</span><b id="sumSeats">—</b></div>
      <div class="sum-line" style="border:0"><span class="muted">Total</span><span class="sum-total" id="sumTotal">€0.00</span></div>
      <button class="btn btn-primary btn-block" type="submit" id="confirmBtn" disabled style="margin-top:12px">Select a seat</button>
      <p class="muted small" style="margin-top:14px">Up to 10 seats. You pay at the cinema box office.</p>
    </aside>
  </div>
  </form>
<script>
(function () {
  var grid = document.getElementById('seatGrid');
  var holder = document.getElementById('seatInputs');
  var btn = document.getElementById('confirmBtn');
  var sumSeats = document.getElementById('sumSeats');
  var sumTotal = document.getElementById('sumTotal');
  var price = parseFloat(grid.dataset.price);
  var MAX = 10;
  var selected = [];

  function render() {
    holder.innerHTML = '';
    selected.forEach(function (s) {
      var i = document.createElement('input');
      i.type = 'hidden'; i.name = 'seats[]'; i.value = s;
      holder.appendChild(i);
    });
    var n = selected.length;
    sumSeats.textContent = n ? selected.join(', ') : '—';
    sumTotal.textContent = '€' + (price * n).toFixed(2);
    btn.disabled = n === 0;
    btn.textContent = n ? 'Confirm ' + n + ' seat' + (n > 1 ? 's' : '') : 'Select a seat';
  }

  grid.addEventListener('click', function (ev) {
    var b = ev.target.closest('.seat');
    if (!b || b.disabled) return;
    var s = b.dataset.seat, idx = selected.indexOf(s);
    if (idx > -1) {
      selected.splice(idx, 1);
      b.classList.remove('selected');
    } else {
      if (selected.length >= MAX) { alert('You can book at most ' + MAX + ' seats at once.'); return; }
      selected.push(s);
      selected.sort(function (a, b2) { return a.charCodeAt(0) - b2.charCodeAt(0) || parseInt(a.slice(1)) - parseInt(b2.slice(1)); });
      b.classList.add('selected');
    }
    render();
  });
})();
</script>
<?php endif; ?>
</section>

<?php elseif ($page === 'confirmation'):
    need_login();
    $b = $_SESSION['last_booking'] ?? null;
?>
<section class="container page narrow">
  <div class="center" style="margin-bottom:26px">
    <div class="check">✓</div>
    <h1 class="page-title">You’re all set!</h1>
    <p class="muted">Show this code at the box office to collect your tickets.</p>
  </div>
  <?php if ($b): ?>
  <div class="card ticket">
    <span class="eyebrow">Booking code</span>
    <h2 class="display" style="font-size:2.2rem;letter-spacing:.08em;margin:6px 0 18px"><?= e($b['code']) ?></h2>
    <p>Seats: <b><?= e(implode(', ', $b['seats'])) ?></b></p>
    <p class="sum-total" style="margin:12px 0 4px"><?= e(money($b['total'])) ?></p>
    <p class="muted small">Pay at the cinema</p>
  </div>
  <?php endif; ?>
  <div class="cta-row" style="justify-content:center;margin-top:26px">
    <a class="btn btn-primary" href="index.php?page=bookings">My tickets</a>
    <a class="btn btn-ghost" href="index.php?page=movies">Browse movies</a>
  </div>
</section>

<?php elseif ($page === 'schedule'):
    $times = showtimes();
    $byDay = [];
    foreach ($times as $t) { $byDay[$t['show_date']][] = $t; }
?>
<section class="container page">
  <span class="eyebrow">Plan your visit</span>
  <h1 class="page-title">Cinema schedule</h1>
  <?php if (!$byDay): ?><p class="muted">No upcoming showtimes.</p>
  <?php else: foreach ($byDay as $day => $items): ?>
    <div class="day-group" style="margin-top:30px">
      <div class="day-label"><?= e(date('l, d M', strtotime($day))) ?></div>
      <div class="row-list">
        <?php foreach ($items as $t): ?>
          <div class="card row-item">
            <div><b><?= e(date('H:i', strtotime($t['show_time']))) ?></b> &nbsp; <?= e($t['title']) ?>
              <div class="muted small"><?= e($t['hall']) ?> · <?= e(money($t['price'])) ?></div></div>
            <a class="btn btn-primary btn-sm" href="index.php?page=seats&id=<?= (int) $t['id'] ?>">Book seats</a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; endif; ?>
</section>

<?php elseif ($page === 'bookings'):
    need_login();
    $st = db()->prepare("SELECT b.*, s.show_date, s.show_time, h.name hall, m.title,
        (SELECT GROUP_CONCAT(seat_label ORDER BY seat_label SEPARATOR ', ') FROM booking_seats WHERE booking_id = b.id) seats
        FROM bookings b JOIN showtimes s ON s.id = b.showtime_id JOIN halls h ON h.id = s.hall_id JOIN movies m ON m.id = s.movie_id
        WHERE b.user_id = ? ORDER BY b.created_at DESC");
    $st->execute([user()['id']]);
    $rows = $st->fetchAll();
?>
<section class="container page">
  <span class="eyebrow">Your account</span>
  <h1 class="page-title">My tickets</h1>
  <?php if (!$rows): ?><p class="muted">No bookings yet. <a class="link-arrow" href="index.php?page=movies">Browse movies</a></p>
  <?php else: ?>
  <div class="table-wrap" style="margin-top:22px"><table class="data-table">
    <thead><tr><th>Code</th><th>Movie</th><th>When</th><th>Seats</th><th>Total</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r):
        $can = $r['status'] === 'confirmed' && strtotime($r['show_date'] . ' ' . $r['show_time']) > time(); ?>
      <tr>
        <td><b><?= e($r['booking_code']) ?></b></td>
        <td><?= e($r['title']) ?></td>
        <td><?= e(date('d M · H:i', strtotime($r['show_date'] . ' ' . $r['show_time']))) ?><div class="muted small"><?= e($r['hall']) ?></div></td>
        <td><?= e($r['seats'] ?? '—') ?></td>
        <td><?= e(money($r['total'])) ?></td>
        <td><span class="status <?= $r['status'] === 'confirmed' ? 'st-green' : 'st-red' ?>"><?= e($r['status']) ?></span></td>
        <td><?php if ($can): ?><?= form_open('cancel_booking', 'onsubmit="return confirm(\'Cancel this booking?\')"') ?>
          <input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-danger btn-sm" type="submit">Cancel</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</section>

<?php elseif ($page === 'login' || $page === 'register'): $login = $page === 'login'; ?>
<section class="container page">
  <div class="card pad narrow">
    <span class="eyebrow"><?= $login ? 'Welcome back' : 'Join CineBook' ?></span>
    <h1 class="page-title" style="font-size:1.9rem"><?= $login ? 'Sign in' : 'Create account' ?></h1>
    <?= form_open($page, 'class="form-stack" style="margin-top:18px"') ?>
      <?php if (!$login): ?><div><label>Name</label><input name="name" required autocomplete="name"></div><?php endif; ?>
      <div><label>Email</label><input type="email" name="email" required autocomplete="email"></div>
      <div><label>Password</label><input type="password" name="password" required minlength="6" autocomplete="<?= $login ? 'current-password' : 'new-password' ?>"></div>
      <button class="btn btn-primary" type="submit"><?= $login ? 'Sign in' : 'Create account' ?></button>
    </form>
    <p class="muted small center" style="margin-top:18px">
      <?= $login ? 'No account? <a class="link-arrow" href="index.php?page=register">Register</a>' : 'Already registered? <a class="link-arrow" href="index.php?page=login">Sign in</a>' ?>
    </p>
    <?php if ($login): ?>
    <div class="small muted" style="margin-top:20px;padding-top:16px;border-top:1px solid var(--line)">
      <b>Demo logins</b><br>
      admin@cinebook.com / Admin123!<br>
      superadmin@cinebook.com / SuperAdmin123!<br>
      user@cinebook.com / User123!
    </div>
    <?php endif; ?>
  </div>
</section>

<?php elseif ($page === 'contact'): ?>
<section class="container page narrow" style="max-width:640px">
  <span class="eyebrow">Get in touch</span>
  <h1 class="page-title">Contact us</h1>
  <?= form_open('contact', 'class="card pad form-stack" style="margin-top:20px"') ?>
    <div class="grid-2"><div><label>Name</label><input name="name" required></div><div><label>Email</label><input type="email" name="email" required></div></div>
    <div><label>Subject</label><input name="subject" required></div>
    <div><label>Message</label><textarea name="message" required></textarea></div>
    <button class="btn btn-primary" type="submit">Send message</button>
  </form>
</section>

<?php elseif ($page === 'offers'): ?>
<section class="container page">
  <span class="eyebrow">Specials</span>
  <h1 class="page-title">Offers</h1>
  <div class="grid-3" style="margin-top:26px">
    <div class="card pad"><h3>🎓 Student night</h3><p class="muted" style="margin-top:8px">Every Tuesday · €6 tickets with a valid student ID.</p></div>
    <div class="card pad"><h3>👨‍👩‍👧 Family pack</h3><p class="muted" style="margin-top:8px">4 tickets + popcorn combo · save 20%.</p></div>
    <div class="card pad"><h3>🌅 Early bird</h3><p class="muted" style="margin-top:8px">Shows before 18:00 · €2 off every seat.</p></div>
  </div>
</section>

<?php else: ?>
<section class="container page"><h1 class="page-title">Page not found</h1><a class="link-arrow" href="index.php">← Home</a></section>
<?php endif; ?>
</main>

<footer class="site"><div class="container foot-grid">
  <div><b>CINEBOOK NEXUS</b><br>Book online · pay at the box office</div>
  <div>© <?= date('Y') ?> CineBook Nexus · Demo project</div>
</div></footer>
</body>
</html>
