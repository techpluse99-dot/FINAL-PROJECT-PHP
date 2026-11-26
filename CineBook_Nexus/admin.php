<?php
declare(strict_types=1);
require __DIR__ . '/inc/core.php';
require __DIR__ . '/inc/actions.php';

if (!is_staff()) {
    flash_set('Please sign in with a staff or admin account.', 'err');
    go('index.php?page=login');
}

// Which tabs the current role may open
$tabs = ['dashboard' => ['📊', 'Dashboard']];
if (is_admin()) {
    $tabs += ['movies' => ['🎬', 'Movies'], 'showtimes' => ['🕘', 'Showtimes'], 'halls' => ['🏛️', 'Halls']];
}
$tabs += ['bookings' => ['🎟️', 'Bookings'], 'messages' => ['✉️', 'Messages']];
if (is_super()) {
    $tabs += ['users' => ['👥', 'Users']];
}
$tab = (string) ($_GET['tab'] ?? 'dashboard');
if (!isset($tabs[$tab])) {
    $tab = 'dashboard';
}
$pdo = db();

function confirm_form(string $action, int $id, string $label, string $question, string $cls = 'btn-danger'): string
{
    return form_open($action, 'onsubmit="return confirm(' . e(json_encode($question)) . ')" style="display:inline"')
        . '<input type="hidden" name="id" value="' . $id . '"><button class="btn ' . $cls . ' btn-sm" type="submit">' . e($label) . '</button></form>';
}
function thumb(array $m): string { return '<div class="thumb">' . poster($m) . '</div>'; }
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin · CineBook Nexus</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="adm">
  <aside class="adm-side">
    <a class="logo" href="admin.php"><span class="logo-mark">CB</span><span class="logo-text">CINE<span>BOOK</span></span></a>
    <div class="adm-label">Control center</div>
    <nav class="adm-nav">
      <?php foreach ($tabs as $key => [$icon, $label]): ?>
        <a href="admin.php?tab=<?= e($key) ?>" class="<?= $tab === $key ? 'active' : '' ?>"><span class="ic"><?= $icon ?></span><?= e($label) ?></a>
      <?php endforeach; ?>
      <a href="index.php"><span class="ic">↗</span>View website</a>
    </nav>
    <div class="adm-user">
      <b><?= e(user()['name']) ?></b><br>
      <span class="status st-violet" style="margin:6px 0 10px"><?= e(str_replace('_', ' ', user()['role'])) ?></span>
      <?= form_open('logout') ?><button class="btn btn-ghost btn-sm btn-block" type="submit">Sign out</button></form>
    </div>
  </aside>

  <main class="adm-main">
    <?php flash_show(); ?>
    <style>.adm-main > .container { width: 100%; }</style>

<?php /* ════════════════ DASHBOARD ════════════════ */ if ($tab === 'dashboard'):
    $stats = [
        ['🎬', 'Movies', (int) $pdo->query('SELECT COUNT(*) FROM movies')->fetchColumn()],
        ['🕘', 'Upcoming shows', (int) $pdo->query('SELECT COUNT(*) FROM showtimes WHERE TIMESTAMP(show_date, show_time) >= NOW()')->fetchColumn()],
        ['🎟️', 'Bookings', (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status='confirmed'")->fetchColumn()],
        ['💶', 'Revenue', money($pdo->query("SELECT COALESCE(SUM(total),0) FROM bookings WHERE status='confirmed'")->fetchColumn())],
    ];
    $perDay = [];
    for ($i = 6; $i >= 0; $i--) { $perDay[date('Y-m-d', strtotime("-$i day"))] = 0; }
    foreach ($pdo->query("SELECT DATE(created_at) d, COUNT(*) c FROM bookings WHERE status='confirmed' AND created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(created_at)") as $r) {
        if (isset($perDay[$r['d']])) { $perDay[$r['d']] = (int) $r['c']; }
    }
    $maxDay = max(1, max($perDay));
    $top = $pdo->query("SELECT m.title, COUNT(bs.id) seats FROM movies m
        LEFT JOIN showtimes s ON s.movie_id = m.id LEFT JOIN booking_seats bs ON bs.showtime_id = s.id
        GROUP BY m.id, m.title ORDER BY seats DESC, m.title LIMIT 5")->fetchAll();
    $maxSeats = max(1, (int) ($top[0]['seats'] ?? 1));
    $recent = $pdo->query('SELECT b.booking_code, u.name, m.title, b.total, b.status FROM bookings b
        JOIN users u ON u.id = b.user_id JOIN showtimes s ON s.id = b.showtime_id JOIN movies m ON m.id = s.movie_id
        ORDER BY b.id DESC LIMIT 8')->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Overview</span><h1>Welcome back, <?= e(explode(' ', user()['name'])[0]) ?></h1></div></div>
    <div class="stat-grid">
      <?php foreach ($stats as [$ic, $label, $val]): ?>
        <div class="card stat"><div class="ic"><?= $ic ?></div><div><b><?= e((string) $val) ?></b><span><?= e($label) ?></span></div></div>
      <?php endforeach; ?>
    </div>
    <div class="dash-grid">
      <div class="card panel">
        <h3>Bookings · last 7 days</h3>
        <div class="bars">
          <?php foreach ($perDay as $d => $c): ?>
            <div class="bar"><em><?= $c ?></em><i style="height:<?= max(3, (int) round($c / $maxDay * 100)) ?>%"></i><span><?= e(date('D', strtotime($d))) ?></span></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card panel">
        <h3>Top movies · seats sold</h3>
        <?php foreach ($top as $t): ?>
          <div class="top-row"><span style="width:42%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($t['title']) ?></span>
            <div class="meter"><i style="width:<?= (int) round((int) $t['seats'] / $maxSeats * 100) ?>%"></i></div><b><?= (int) $t['seats'] ?></b></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card panel">
      <h3>Recent bookings</h3>
      <?php if (!$recent): ?><div class="empty">No bookings yet — book a seat on the website to test.</div><?php else: ?>
      <div class="table-wrap"><table class="data-table"><thead><tr><th>Code</th><th>Customer</th><th>Movie</th><th>Total</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($recent as $r): ?>
          <tr><td><b><?= e($r['booking_code']) ?></b></td><td><?= e($r['name']) ?></td><td><?= e($r['title']) ?></td><td><?= e(money($r['total'])) ?></td>
          <td><span class="status <?= $r['status'] === 'confirmed' ? 'st-green' : 'st-red' ?>"><?= e($r['status']) ?></span></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>

<?php /* ════════════════ MOVIES ════════════════ */ elseif ($tab === 'movies'):
    $editing = null;
    $showForm = isset($_GET['new']);
    if (isset($_GET['edit'])) {
        $editing = movie((int) $_GET['edit']);
        $showForm = $editing !== null;
    }
    $q = trim((string) ($_GET['q'] ?? ''));
    $st = $pdo->prepare('SELECT * FROM movies WHERE title LIKE ? OR genre LIKE ? ORDER BY id DESC');
    $st->execute(["%$q%", "%$q%"]);
    $list = $st->fetchAll();
    $v = fn(string $k, $d = '') => $editing[$k] ?? $d;
?>
    <div class="adm-top"><div><span class="eyebrow">Catalogue</span><h1>Movies</h1></div>
      <a class="btn btn-primary" href="admin.php?tab=movies&new=1">＋ New movie</a></div>

    <?php if ($showForm): ?>
    <div class="card editor">
      <h3><?= $editing ? 'Edit “' . e($editing['title']) . '”' : 'Add a new movie' ?></h3>
      <?= form_open('movie_save', 'enctype="multipart/form-data" class="form-stack"') ?>
        <input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
        <div class="grid-2">
          <div><label>Title *</label><input name="title" required value="<?= e($v('title')) ?>"></div>
          <div><label>Genre</label><input name="genre" value="<?= e($v('genre')) ?>" placeholder="Sci-Fi, Thriller"></div>
        </div>
        <div><label>Description</label><textarea name="description"><?= e($v('description')) ?></textarea></div>
        <div class="grid-3">
          <div><label>Duration (min)</label><input type="number" name="duration" min="1" max="600" value="<?= (int) $v('duration', 110) ?>"></div>
          <div><label>Rating (0–10)</label><input type="number" name="rating" step="0.1" min="0" max="10" value="<?= e((string) $v('rating', 7.0)) ?>"></div>
          <div><label>Release date</label><input type="date" name="release_date" value="<?= e($v('release_date', date('Y-m-d'))) ?>"></div>
        </div>
        <div class="grid-2">
          <div><label>Status</label><select name="status">
            <option value="now_showing" <?= $v('status', 'now_showing') === 'now_showing' ? 'selected' : '' ?>>Now showing</option>
            <option value="coming_soon" <?= $v('status') === 'coming_soon' ? 'selected' : '' ?>>Coming soon</option></select></div>
          <div class="check-row" style="padding-top:22px">
            <label><input type="checkbox" name="featured" value="1" <?= $v('featured', 0) ? 'checked' : '' ?>> Featured</label>
            <label><input type="checkbox" name="popular" value="1" <?= $v('popular', 0) ? 'checked' : '' ?>> Popular</label>
          </div>
        </div>
        <div class="cell-flex" style="align-items:flex-start;gap:20px">
          <?php if ($editing): ?><div class="preview-box"><?= poster($editing) ?></div><?php endif; ?>
          <div style="flex:1" class="form-stack">
            <div><label>Poster photo — upload (JPG / PNG / WEBP, max 5 MB)</label><input type="file" name="poster_file" accept="image/jpeg,image/png,image/webp"></div>
            <div><label>…or poster image URL</label><input name="poster_url" placeholder="https://…" value="<?= e($v('poster_url')) ?>"></div>
          </div>
        </div>
        <div class="grid-2">
          <div><label>Fallback colour 1</label><input type="color" name="poster_color1" value="<?= e($v('poster_color1', '#4c1d95')) ?>"></div>
          <div><label>Fallback colour 2</label><input type="color" name="poster_color2" value="<?= e($v('poster_color2', '#0f172a')) ?>"></div>
        </div>
        <div class="actions">
          <button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Create movie' ?></button>
          <a class="btn btn-ghost" href="admin.php?tab=movies">Cancel</a>
        </div>
      </form>
    </div>
    <?php endif; ?>

    <form method="get" class="toolbar"><input type="hidden" name="tab" value="movies">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search movies…"><button class="btn btn-ghost btn-sm" type="submit">Search</button></form>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Movie</th><th>Genre</th><th>Rating</th><th>Status</th><th>Flags</th><th></th></tr></thead><tbody>
      <?php foreach ($list as $m): ?>
        <tr>
          <td><div class="cell-flex"><?= thumb($m) ?><div><b><?= e($m['title']) ?></b><div class="muted small"><?= (int) $m['duration'] ?> min · <?= e($m['release_date']) ?></div></div></div></td>
          <td><?= e($m['genre']) ?></td>
          <td>★ <?= e(number_format((float) $m['rating'], 1)) ?></td>
          <td><span class="status <?= $m['status'] === 'now_showing' ? 'st-green' : 'st-violet' ?>"><?= $m['status'] === 'now_showing' ? 'Now showing' : 'Coming soon' ?></span></td>
          <td><?= $m['featured'] ? '<span class="status st-gold">Featured</span> ' : '' ?><?= $m['popular'] ? '<span class="status st-cyan">Popular</span>' : '' ?></td>
          <td><div class="actions"><a class="btn btn-ghost btn-sm" href="admin.php?tab=movies&edit=<?= (int) $m['id'] ?>">Edit</a>
            <?= confirm_form('movie_delete', (int) $m['id'], 'Delete', 'Delete “' . $m['title'] . '” with all its showtimes and bookings?') ?></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="6" class="empty">No movies found.</td></tr><?php endif; ?>
      </tbody></table></div>

<?php /* ════════════════ SHOWTIMES ════════════════ */ elseif ($tab === 'showtimes'):
    $halls = $pdo->query('SELECT * FROM halls ORDER BY id')->fetchAll();
    $moviesList = $pdo->query('SELECT id, title FROM movies ORDER BY title')->fetchAll();
    $editing = null;
    $showForm = isset($_GET['new']);
    if (isset($_GET['edit'])) {
        $s = $pdo->prepare('SELECT * FROM showtimes WHERE id = ?');
        $s->execute([(int) $_GET['edit']]);
        $editing = $s->fetch() ?: null;
        $showForm = $editing !== null;
    }
    $v = fn(string $k, $d = '') => $editing[$k] ?? $d;
    $scope = ($_GET['scope'] ?? 'upcoming') === 'all' ? 'all' : 'upcoming';
    $rows = $pdo->query('SELECT s.*, m.title, h.name hall, h.rows_count * h.seats_per_row cap,
        (SELECT COUNT(*) FROM booking_seats bs WHERE bs.showtime_id = s.id) sold
        FROM showtimes s JOIN movies m ON m.id = s.movie_id JOIN halls h ON h.id = s.hall_id '
        . ($scope === 'upcoming' ? 'WHERE TIMESTAMP(s.show_date, s.show_time) >= NOW() ' : '')
        . 'ORDER BY s.show_date, s.show_time LIMIT 200')->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Schedule</span><h1>Showtimes</h1></div>
      <div class="actions">
        <?= form_open('showtimes_generate', 'style="display:inline"') ?><button class="btn btn-ghost" type="submit">⚡ Auto-generate next 4 days</button></form>
        <a class="btn btn-primary" href="admin.php?tab=showtimes&new=1">＋ New showtime</a>
      </div></div>

    <?php if ($showForm): ?>
    <div class="card editor">
      <h3><?= $editing ? 'Edit showtime' : 'Add a showtime' ?></h3>
      <?= form_open('showtime_save', 'class="form-stack"') ?>
        <input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
        <div class="grid-2">
          <div><label>Movie</label><select name="movie_id" required>
            <?php foreach ($moviesList as $mv): ?><option value="<?= (int) $mv['id'] ?>" <?= (int) $v('movie_id', 0) === (int) $mv['id'] ? 'selected' : '' ?>><?= e($mv['title']) ?></option><?php endforeach; ?></select></div>
          <div><label>Hall</label><select name="hall_id" required>
            <?php foreach ($halls as $h): ?><option value="<?= (int) $h['id'] ?>" <?= (int) $v('hall_id', 0) === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['name']) ?> (<?= (int) $h['rows_count'] * (int) $h['seats_per_row'] ?> seats)</option><?php endforeach; ?></select></div>
        </div>
        <div class="grid-3">
          <div><label>Date</label><input type="date" name="show_date" required value="<?= e($v('show_date', date('Y-m-d'))) ?>"></div>
          <div><label>Time</label><input type="time" name="show_time" required value="<?= e(substr((string) $v('show_time', '18:00:00'), 0, 5)) ?>"></div>
          <div><label>Price (€)</label><input type="number" name="price" step="0.50" min="0" required value="<?= e((string) $v('price', '8.00')) ?>"></div>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit"><?= $editing ? 'Save changes' : 'Add showtime' ?></button>
          <a class="btn btn-ghost" href="admin.php?tab=showtimes">Cancel</a></div>
      </form>
    </div>
    <?php endif; ?>

    <div class="toolbar">
      <a class="btn btn-sm <?= $scope === 'upcoming' ? 'btn-primary' : 'btn-ghost' ?>" href="admin.php?tab=showtimes">Upcoming</a>
      <a class="btn btn-sm <?= $scope === 'all' ? 'btn-primary' : 'btn-ghost' ?>" href="admin.php?tab=showtimes&scope=all">All (incl. past)</a>
    </div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Movie</th><th>Hall</th><th>Date</th><th>Time</th><th>Price</th><th>Seats sold</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><b><?= e($r['title']) ?></b></td><td><?= e($r['hall']) ?></td>
          <td><?= e(date('D, d M', strtotime($r['show_date']))) ?></td><td><?= e(substr($r['show_time'], 0, 5)) ?></td>
          <td><?= e(money($r['price'])) ?></td>
          <td><span class="status <?= (int) $r['sold'] >= (int) $r['cap'] ? 'st-red' : 'st-cyan' ?>"><?= (int) $r['sold'] ?> / <?= (int) $r['cap'] ?></span></td>
          <td><div class="actions"><a class="btn btn-ghost btn-sm" href="admin.php?tab=showtimes&edit=<?= (int) $r['id'] ?>">Edit</a>
            <?= confirm_form('showtime_delete', (int) $r['id'], 'Delete', 'Delete this showtime and its bookings?') ?></div></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="empty">No showtimes. Use “Auto-generate” to create some.</td></tr><?php endif; ?>
      </tbody></table></div>

<?php /* ════════════════ HALLS ════════════════ */ elseif ($tab === 'halls'):
    $editing = null;
    $showForm = isset($_GET['new']);
    if (isset($_GET['edit'])) {
        $s = $pdo->prepare('SELECT * FROM halls WHERE id = ?');
        $s->execute([(int) $_GET['edit']]);
        $editing = $s->fetch() ?: null;
        $showForm = $editing !== null;
    }
    $v = fn(string $k, $d = '') => $editing[$k] ?? $d;
    $halls = $pdo->query('SELECT h.*, (SELECT COUNT(*) FROM showtimes s WHERE s.hall_id = h.id) shows FROM halls h ORDER BY id')->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Venues</span><h1>Halls</h1></div>
      <a class="btn btn-primary" href="admin.php?tab=halls&new=1">＋ New hall</a></div>
    <?php if ($showForm): ?>
    <div class="card editor">
      <h3><?= $editing ? 'Edit hall' : 'Add a hall' ?></h3>
      <?= form_open('hall_save', 'class="form-stack"') ?>
        <input type="hidden" name="id" value="<?= (int) $v('id', 0) ?>">
        <div class="grid-3">
          <div><label>Name</label><input name="name" required value="<?= e($v('name')) ?>"></div>
          <div><label>Rows (1–12)</label><input type="number" name="rows_count" min="1" max="12" required value="<?= (int) $v('rows_count', 4) ?>"></div>
          <div><label>Seats per row (1–16)</label><input type="number" name="seats_per_row" min="1" max="16" required value="<?= (int) $v('seats_per_row', 6) ?>"></div>
        </div>
        <div class="actions"><button class="btn btn-primary" type="submit">Save hall</button><a class="btn btn-ghost" href="admin.php?tab=halls">Cancel</a></div>
      </form>
    </div>
    <?php endif; ?>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Name</th><th>Layout</th><th>Capacity</th><th>Showtimes</th><th></th></tr></thead><tbody>
      <?php foreach ($halls as $h): ?>
        <tr><td><b><?= e($h['name']) ?></b></td><td><?= (int) $h['rows_count'] ?> rows × <?= (int) $h['seats_per_row'] ?> seats</td>
        <td><?= (int) $h['rows_count'] * (int) $h['seats_per_row'] ?></td><td><?= (int) $h['shows'] ?></td>
        <td><div class="actions"><a class="btn btn-ghost btn-sm" href="admin.php?tab=halls&edit=<?= (int) $h['id'] ?>">Edit</a>
          <?= confirm_form('hall_delete', (int) $h['id'], 'Delete', 'Delete this hall and all of its showtimes?') ?></div></td></tr>
      <?php endforeach; ?></tbody></table></div>

<?php /* ════════════════ BOOKINGS ════════════════ */ elseif ($tab === 'bookings'):
    $q = trim((string) ($_GET['q'] ?? ''));
    $st = $pdo->prepare("SELECT b.id, b.booking_code, b.total, b.status, u.name, m.title, s.show_date, s.show_time,
        (SELECT GROUP_CONCAT(seat_label ORDER BY seat_label SEPARATOR ', ') FROM booking_seats WHERE booking_id = b.id) seats
        FROM bookings b JOIN users u ON u.id = b.user_id JOIN showtimes s ON s.id = b.showtime_id JOIN movies m ON m.id = s.movie_id
        WHERE b.booking_code LIKE ? OR u.name LIKE ? OR m.title LIKE ? ORDER BY b.id DESC LIMIT 100");
    $st->execute(["%$q%", "%$q%", "%$q%"]);
    $rows = $st->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Sales</span><h1>Bookings</h1></div></div>
    <form method="get" class="toolbar"><input type="hidden" name="tab" value="bookings">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search code, customer or movie…"><button class="btn btn-ghost btn-sm" type="submit">Search</button></form>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Code</th><th>Customer</th><th>Movie</th><th>When</th><th>Seats</th><th>Total</th><th>Status</th><?php if (is_admin()): ?><th></th><?php endif; ?></tr></thead><tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td><b><?= e($r['booking_code']) ?></b></td><td><?= e($r['name']) ?></td><td><?= e($r['title']) ?></td>
        <td><?= e(date('d M · H:i', strtotime($r['show_date'] . ' ' . $r['show_time']))) ?></td><td><?= e($r['seats'] ?? '—') ?></td>
        <td><?= e(money($r['total'])) ?></td>
        <td><span class="status <?= $r['status'] === 'confirmed' ? 'st-green' : 'st-red' ?>"><?= e($r['status']) ?></span></td>
        <?php if (is_admin()): ?><td><div class="actions">
          <?php if ($r['status'] === 'confirmed'): ?><?= confirm_form('booking_cancel', (int) $r['id'], 'Cancel', 'Cancel this booking and free its seats?', 'btn-ghost') ?><?php endif; ?>
          <?= confirm_form('booking_delete', (int) $r['id'], 'Delete', 'Permanently delete this booking?') ?></div></td><?php endif; ?></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">No bookings found.</td></tr><?php endif; ?>
      </tbody></table></div>

<?php /* ════════════════ MESSAGES ════════════════ */ elseif ($tab === 'messages'):
    $rows = $pdo->query('SELECT * FROM messages ORDER BY id DESC LIMIT 100')->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Inbox</span><h1>Messages</h1></div></div>
    <?php if (!$rows): ?><div class="card empty">No messages yet.</div><?php else: ?>
    <div class="row-list">
      <?php foreach ($rows as $r): ?>
        <div class="card pad">
          <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap">
            <div><b><?= e($r['subject']) ?></b><div class="muted small"><?= e($r['name']) ?> · <a style="color:var(--cyan)" href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a> · <?= e(date('d M Y H:i', strtotime($r['created_at']))) ?></div></div>
            <?php if (is_admin()): ?><?= confirm_form('message_delete', (int) $r['id'], 'Delete', 'Delete this message?') ?><?php endif; ?>
          </div>
          <p style="margin-top:12px;color:#c3d0ea;white-space:pre-wrap"><?= e($r['message']) ?></p>
        </div>
      <?php endforeach; ?>
    </div><?php endif; ?>

<?php /* ════════════════ USERS (super admin) ════════════════ */ elseif ($tab === 'users'):
    $rows = $pdo->query('SELECT id, name, email, role, created_at FROM users ORDER BY id')->fetchAll();
?>
    <div class="adm-top"><div><span class="eyebrow">Access</span><h1>Users</h1></div></div>
    <div class="table-wrap"><table class="data-table">
      <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th><th></th></tr></thead><tbody>
      <?php foreach ($rows as $r): $me = (int) $r['id'] === (int) user()['id']; ?>
        <tr><td><b><?= e($r['name']) ?></b><?= $me ? ' <span class="status st-violet">you</span>' : '' ?></td><td><?= e($r['email']) ?></td>
        <td><?php if ($me): ?><span class="status st-violet"><?= e($r['role']) ?></span><?php else: ?>
          <?= form_open('user_role', 'style="display:flex;gap:8px"') ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <select name="role" style="min-width:140px;padding:7px 10px"><?php foreach (['user', 'staff', 'admin', 'super_admin'] as $ro): ?>
              <option value="<?= $ro ?>" <?= $r['role'] === $ro ? 'selected' : '' ?>><?= $ro ?></option><?php endforeach; ?></select>
            <button class="btn btn-ghost btn-sm" type="submit">Save</button></form><?php endif; ?></td>
        <td><?= e(date('d M Y', strtotime($r['created_at']))) ?></td>
        <td><?php if (!$me): ?><?= confirm_form('user_delete', (int) $r['id'], 'Delete', 'Delete this user and their bookings?') ?><?php endif; ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
<?php endif; ?>
  </main>
</div>
</body>
</html>
