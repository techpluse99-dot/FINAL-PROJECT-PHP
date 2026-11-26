<?php
declare(strict_types=1);
/** Handles every POST form. Included at the top of index.php and admin.php. */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    return;
}

function require_admin(): void
{
    if (!is_admin()) {
        throw new RuntimeException('You do not have permission to do that.');
    }
}

function valid_date(string $d): bool
{
    $x = DateTime::createFromFormat('Y-m-d', $d);
    return $x && $x->format('Y-m-d') === $d;
}

function valid_time(string $t): bool
{
    return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $t);
}

function cancel_booking_row(int $id, ?int $onlyUser): bool
{
    $sql = "SELECT b.id FROM bookings b JOIN showtimes s ON s.id = b.showtime_id
            WHERE b.id = ? AND b.status = 'confirmed'";
    $p = [$id];
    if ($onlyUser !== null) {
        $sql .= ' AND b.user_id = ? AND TIMESTAMP(s.show_date, s.show_time) > NOW()';
        $p[] = $onlyUser;
    }
    $st = db()->prepare($sql);
    $st->execute($p);
    if (!$st->fetch()) {
        return false;
    }
    db()->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$id]);
    db()->prepare("UPDATE bookings SET status = 'cancelled' WHERE id = ?")->execute([$id]);
    return true;
}

$back = (string) ($_POST['back'] ?? '');
if (!preg_match('/^(index|admin)\.php(\?[A-Za-z0-9_=&%.\-]*)?$/', $back)) {
    $back = 'index.php';
}

try {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        throw new RuntimeException('Your session expired. Please try again.');
    }
    $action = (string) ($_POST['action'] ?? '');

    switch ($action) {
        // ───────── public ─────────
        case 'login':
            $st = db()->prepare('SELECT id, name, email, role, password_hash FROM users WHERE email = ?');
            $st->execute([strtolower(trim((string) ($_POST['email'] ?? '')))]);
            $u = $st->fetch();
            if (!$u || !password_verify((string) ($_POST['password'] ?? ''), $u['password_hash'])) {
                throw new RuntimeException('Invalid email or password.');
            }
            unset($u['password_hash']);
            session_regenerate_id(true);
            $_SESSION['user'] = $u;
            flash_set('Welcome back, ' . $u['name'] . '!');
            go(in_array($u['role'], ['staff', 'admin', 'super_admin'], true) ? 'admin.php' : 'index.php');

        case 'register':
            $name  = trim((string) ($_POST['name'] ?? ''));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $pass  = (string) ($_POST['password'] ?? '');
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
                throw new RuntimeException('Enter a valid name, email and a password of at least 6 characters.');
            }
            $chk = db()->prepare('SELECT id FROM users WHERE email = ?');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                throw new RuntimeException('This email is already registered.');
            }
            db()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)')
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), 'user']);
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int) db()->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => 'user'];
            flash_set('Your account has been created.');
            go('index.php');

        case 'logout':
            $_SESSION = [];
            session_regenerate_id(true);
            flash_set('You have been signed out.');
            go('index.php');

        case 'contact':
            $n = trim((string) ($_POST['name'] ?? ''));
            $em = trim((string) ($_POST['email'] ?? ''));
            $s = trim((string) ($_POST['subject'] ?? ''));
            $m = trim((string) ($_POST['message'] ?? ''));
            if ($n === '' || !filter_var($em, FILTER_VALIDATE_EMAIL) || $s === '' || $m === '') {
                throw new RuntimeException('Please fill in all fields with a valid email.');
            }
            db()->prepare('INSERT INTO messages (name, email, subject, message) VALUES (?,?,?,?)')
                ->execute([mb_substr($n, 0, 100), $em, mb_substr($s, 0, 150), $m]);
            flash_set('Your message has been sent. Thank you!');
            go('index.php?page=contact');

        case 'book':
            need_login();
            $sid   = (int) ($_POST['showtime_id'] ?? 0);
            $seats = array_values(array_unique(array_filter((array) ($_POST['seats'] ?? []), 'is_string')));
            if (!$seats || count($seats) > 10) {
                throw new RuntimeException('Choose between 1 and 10 seats.');
            }
            $st = db()->prepare('SELECT s.price, s.show_date, s.show_time, h.rows_count, h.seats_per_row
                                 FROM showtimes s JOIN halls h ON h.id = s.hall_id WHERE s.id = ?');
            $st->execute([$sid]);
            $sh = $st->fetch();
            if (!$sh || strtotime($sh['show_date'] . ' ' . $sh['show_time']) < time()) {
                throw new RuntimeException('This showtime is no longer available.');
            }
            foreach ($seats as $seat) {
                if (!preg_match('/^([A-Z])(\d{1,2})$/', $seat, $mm)
                    || ord($mm[1]) - 64 > (int) $sh['rows_count']
                    || (int) $mm[2] < 1 || (int) $mm[2] > (int) $sh['seats_per_row']) {
                    throw new RuntimeException('Invalid seat selected.');
                }
            }
            $pdo = db();
            $pdo->beginTransaction();
            try {
                $code  = 'CB-' . strtoupper(bin2hex(random_bytes(4)));
                $total = (float) $sh['price'] * count($seats);
                $pdo->prepare("INSERT INTO bookings (user_id, showtime_id, total, status, booking_code) VALUES (?,?,?,'confirmed',?)")
                    ->execute([user()['id'], $sid, $total, $code]);
                $bid = (int) $pdo->lastInsertId();
                $ins = $pdo->prepare('INSERT INTO booking_seats (booking_id, showtime_id, seat_label) VALUES (?,?,?)');
                foreach ($seats as $seat) {
                    $ins->execute([$bid, $sid, $seat]);
                }
                $pdo->commit();
            } catch (Throwable $x) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($x instanceof PDOException && $x->getCode() === '23000') {
                    throw new RuntimeException('One of those seats was just booked by someone else. Please pick again.');
                }
                throw $x;
            }
            $_SESSION['last_booking'] = ['code' => $code, 'seats' => $seats, 'total' => $total];
            go('index.php?page=confirmation');

        case 'cancel_booking':
            need_login();
            flash_set(cancel_booking_row((int) ($_POST['id'] ?? 0), (int) user()['id'])
                ? 'Booking cancelled.' : 'This booking cannot be cancelled.', 'ok');
            go('index.php?page=bookings');

        // ───────── admin: movies ─────────
        case 'movie_save':
            require_admin();
            $id    = (int) ($_POST['id'] ?? 0);
            $title = trim((string) ($_POST['title'] ?? ''));
            if ($title === '') {
                throw new RuntimeException('Movie title is required.');
            }
            $release = (string) ($_POST['release_date'] ?? '');
            $col = fn(string $k, string $d) => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($_POST[$k] ?? '')) ? $_POST[$k] : $d;
            $data = [
                $title,
                trim((string) ($_POST['description'] ?? '')),
                trim((string) ($_POST['genre'] ?? '')),
                max(1, min(600, (int) ($_POST['duration'] ?? 110))),
                min(10, max(0, (float) ($_POST['rating'] ?? 7))),
                valid_date($release) ? $release : date('Y-m-d'),
                $col('poster_color1', '#4c1d95'),
                $col('poster_color2', '#0f172a'),
            ];
            $flags = [
                !empty($_POST['featured']) ? 1 : 0,
                !empty($_POST['popular']) ? 1 : 0,
                ($_POST['status'] ?? '') === 'coming_soon' ? 'coming_soon' : 'now_showing',
            ];
            $url = trim((string) ($_POST['poster_url'] ?? ''));
            if ($url !== '' && !preg_match('#^(https?://|assets/posters/)#i', $url)) {
                throw new RuntimeException('Poster URL must start with http(s):// or assets/posters/.');
            }
            $uploaded = save_poster_upload();
            $poster   = $uploaded ?? ($url !== '' ? $url : null);

            if ($id > 0) {
                db()->prepare('UPDATE movies SET title=?, description=?, genre=?, duration=?, rating=?, release_date=?, poster_color1=?, poster_color2=?, poster_url=?, featured=?, popular=?, status=? WHERE id=?')
                    ->execute(array_merge($data, [$poster], $flags, [$id]));
                flash_set('Movie updated.');
            } else {
                db()->prepare('INSERT INTO movies (title, description, genre, duration, rating, release_date, poster_color1, poster_color2, poster_url, featured, popular, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute(array_merge($data, [$poster], $flags));
                flash_set('Movie created.');
            }
            go('admin.php?tab=movies');

        case 'movie_delete':
            require_admin();
            db()->prepare('DELETE FROM movies WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash_set('Movie deleted (with its showtimes and bookings).');
            go('admin.php?tab=movies');

        // ───────── admin: showtimes ─────────
        case 'showtime_save':
            require_admin();
            $id    = (int) ($_POST['id'] ?? 0);
            $mid   = (int) ($_POST['movie_id'] ?? 0);
            $hid   = (int) ($_POST['hall_id'] ?? 0);
            $date  = (string) ($_POST['show_date'] ?? '');
            $time  = (string) ($_POST['show_time'] ?? '');
            $price = max(0, (float) ($_POST['price'] ?? 8));
            if (!$mid || !$hid || !valid_date($date) || !valid_time($time)) {
                throw new RuntimeException('Pick a movie, hall, a valid date and time.');
            }
            if (strlen($time) === 5) {
                $time .= ':00';
            }
            if ($id > 0) {
                $old = db()->prepare('SELECT hall_id FROM showtimes WHERE id = ?');
                $old->execute([$id]);
                $o = $old->fetch();
                if ($o && (int) $o['hall_id'] !== $hid) {
                    $c = db()->prepare('SELECT COUNT(*) FROM booking_seats WHERE showtime_id = ?');
                    $c->execute([$id]);
                    if ((int) $c->fetchColumn() > 0) {
                        throw new RuntimeException('Seats are already booked for this showtime, so its hall can’t be changed.');
                    }
                }
                db()->prepare('UPDATE showtimes SET movie_id=?, hall_id=?, show_date=?, show_time=?, price=? WHERE id=?')
                    ->execute([$mid, $hid, $date, $time, $price, $id]);
                flash_set('Showtime updated.');
            } else {
                db()->prepare('INSERT INTO showtimes (movie_id, hall_id, show_date, show_time, price) VALUES (?,?,?,?,?)')
                    ->execute([$mid, $hid, $date, $time, $price]);
                flash_set('Showtime added.');
            }
            go('admin.php?tab=showtimes');

        case 'showtime_delete':
            require_admin();
            db()->prepare('DELETE FROM showtimes WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash_set('Showtime deleted.');
            go('admin.php?tab=showtimes');

        case 'showtimes_generate':
            require_admin();
            $n = generate_showtimes(db(), 4);
            flash_set($n > 0 ? "Generated $n new showtimes for the next 4 days." : 'Nothing to add — showtimes already exist for the next 4 days.');
            go('admin.php?tab=showtimes');

        // ───────── admin: halls ─────────
        case 'hall_save':
            require_admin();
            $id   = (int) ($_POST['id'] ?? 0);
            $name = trim((string) ($_POST['name'] ?? ''));
            $rows = (int) ($_POST['rows_count'] ?? 0);
            $per  = (int) ($_POST['seats_per_row'] ?? 0);
            if ($name === '' || $rows < 1 || $rows > 12 || $per < 1 || $per > 16) {
                throw new RuntimeException('Hall needs a name, 1–12 rows and 1–16 seats per row.');
            }
            if ($id > 0) {
                db()->prepare('UPDATE halls SET name=?, rows_count=?, seats_per_row=? WHERE id=?')->execute([$name, $rows, $per, $id]);
                flash_set('Hall updated.');
            } else {
                db()->prepare('INSERT INTO halls (name, rows_count, seats_per_row) VALUES (?,?,?)')->execute([$name, $rows, $per]);
                flash_set('Hall created.');
            }
            go('admin.php?tab=halls');

        case 'hall_delete':
            require_admin();
            db()->prepare('DELETE FROM halls WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash_set('Hall deleted (with its showtimes).');
            go('admin.php?tab=halls');

        // ───────── admin: bookings / messages / users ─────────
        case 'booking_cancel':
            require_admin();
            flash_set(cancel_booking_row((int) ($_POST['id'] ?? 0), null) ? 'Booking cancelled.' : 'Nothing to cancel.');
            go($back);

        case 'booking_delete':
            require_admin();
            db()->prepare('DELETE FROM bookings WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash_set('Booking deleted.');
            go($back);

        case 'message_delete':
            require_admin();
            db()->prepare('DELETE FROM messages WHERE id = ?')->execute([(int) ($_POST['id'] ?? 0)]);
            flash_set('Message deleted.');
            go('admin.php?tab=messages');

        case 'user_role':
            if (!is_super()) {
                throw new RuntimeException('Only the super admin can change roles.');
            }
            $id   = (int) ($_POST['id'] ?? 0);
            $role = (string) ($_POST['role'] ?? '');
            if ($id === (int) user()['id']) {
                throw new RuntimeException('You can’t change your own role.');
            }
            if (!in_array($role, ['user', 'staff', 'admin', 'super_admin'], true)) {
                throw new RuntimeException('Invalid role.');
            }
            db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $id]);
            flash_set('Role updated.');
            go('admin.php?tab=users');

        case 'user_delete':
            if (!is_super()) {
                throw new RuntimeException('Only the super admin can delete users.');
            }
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === (int) user()['id']) {
                throw new RuntimeException('You can’t delete your own account.');
            }
            db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            flash_set('User deleted.');
            go('admin.php?tab=users');

        default:
            throw new RuntimeException('Unknown action.');
    }
} catch (Throwable $x) {
    if ($x instanceof PDOException) {
        flash_set('Database error: ' . $x->getMessage(), 'err');
    } else {
        flash_set($x->getMessage(), 'err');
    }
    go($back);
}
