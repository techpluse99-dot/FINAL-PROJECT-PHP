<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


// ---- Database settings (XAMPP defaults) ----
const DB_HOST = 'localhost';
const DB_NAME = 'cinebook';
const DB_USER = 'root';
const DB_PASS = '';

function fatal(string $msg): never
{
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><body style="font-family:system-ui;background:#050914;color:#e8f0fb;padding:48px;line-height:1.6">'
        . '<h1>CineBook can’t start</h1><p>' . htmlspecialchars($msg) . '</p>'
        . '<p>Make sure <b>MySQL</b> is running in XAMPP. DB settings are at the top of <code>inc/core.php</code>.</p></body>';
    exit;
}

function pdo_connect(bool $withDb): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';charset=utf8mb4' . ($withDb ? ';dbname=' . DB_NAME : '');
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/** Connects, and automatically creates the database, tables and demo data on first run. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    try {
        $pdo = pdo_connect(true);
    } catch (PDOException $e) {
        if ((int) $e->getCode() !== 1049) {
            fatal('Database connection failed: ' . $e->getMessage());
        }
        try {
            pdo_connect(false)->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = pdo_connect(true);
        } catch (PDOException $e2) {
            fatal('Could not create the database: ' . $e2->getMessage());
        }
    }
    if (empty($_SESSION['_ready'])) {
        try {
            install_schema($pdo);
            seed_demo($pdo);
            $_SESSION['_ready'] = true;
        } catch (PDOException $e) {
            fatal('Install failed: ' . $e->getMessage());
        }
    }
    return $pdo;
}

function install_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(100) NOT NULL,
      email VARCHAR(150) NOT NULL UNIQUE,
      password_hash VARCHAR(255) NOT NULL,
      role ENUM('user','staff','admin','super_admin') NOT NULL DEFAULT 'user',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS movies (
      id INT AUTO_INCREMENT PRIMARY KEY,
      title VARCHAR(150) NOT NULL,
      description TEXT,
      genre VARCHAR(100) NOT NULL DEFAULT '',
      duration SMALLINT NOT NULL DEFAULT 110,
      rating DECIMAL(3,1) NOT NULL DEFAULT 7.0,
      release_date DATE NOT NULL,
      poster_color1 CHAR(7) NOT NULL DEFAULT '#4c1d95',
      poster_color2 CHAR(7) NOT NULL DEFAULT '#0f172a',
      poster_url VARCHAR(500) NULL,
      featured TINYINT(1) NOT NULL DEFAULT 0,
      popular TINYINT(1) NOT NULL DEFAULT 0,
      status ENUM('now_showing','coming_soon') NOT NULL DEFAULT 'now_showing',
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS halls (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(60) NOT NULL,
      rows_count TINYINT NOT NULL,
      seats_per_row TINYINT NOT NULL
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS showtimes (
      id INT AUTO_INCREMENT PRIMARY KEY,
      movie_id INT NOT NULL,
      hall_id INT NOT NULL,
      show_date DATE NOT NULL,
      show_time TIME NOT NULL,
      price DECIMAL(6,2) NOT NULL DEFAULT 8.00,
      FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
      FOREIGN KEY (hall_id) REFERENCES halls(id) ON DELETE CASCADE,
      INDEX idx_when (show_date, show_time)
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS bookings (
      id INT AUTO_INCREMENT PRIMARY KEY,
      user_id INT NOT NULL,
      showtime_id INT NOT NULL,
      total DECIMAL(8,2) NOT NULL,
      status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
      booking_code VARCHAR(20) NOT NULL UNIQUE,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
      FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS booking_seats (
      id INT AUTO_INCREMENT PRIMARY KEY,
      booking_id INT NOT NULL,
      showtime_id INT NOT NULL,
      seat_label VARCHAR(4) NOT NULL,
      UNIQUE KEY uniq_seat (showtime_id, seat_label),
      FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
      FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE IF NOT EXISTS messages (
      id INT AUTO_INCREMENT PRIMARY KEY,
      name VARCHAR(100) NOT NULL,
      email VARCHAR(150) NOT NULL,
      subject VARCHAR(150) NOT NULL,
      message TEXT NOT NULL,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
}

function seed_demo(PDO $pdo): void
{
    // Demo accounts (created automatically, no setup.php needed)
    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)');
        foreach ([
            ['Super Administrator', 'superadmin@cinebook.com', 'SuperAdmin123!', 'super_admin'],
            ['Cinema Administrator', 'admin@cinebook.com', 'Admin123!', 'admin'],
            ['Front Desk Staff', 'staff@cinebook.com', 'Staff123!', 'staff'],
            ['Demo Customer', 'user@cinebook.com', 'User123!', 'user'],
        ] as [$n, $em, $p, $r]) {
            $ins->execute([$n, $em, password_hash($p, PASSWORD_DEFAULT), $r]);
        }
    }

    // Small test halls (24 / 24 / 18 seats)
    if ((int) $pdo->query('SELECT COUNT(*) FROM halls')->fetchColumn() === 0) {
        $pdo->exec("INSERT INTO halls (name, rows_count, seats_per_row) VALUES
            ('Hall 1 - Premiere', 4, 6), ('Hall 2 - Dolby', 4, 6), ('Hall 3 - Studio', 3, 6)");
    }

    // Real popular films (6 now showing + 2 coming soon). Upload real posters in Admin → Movies.
    if ((int) $pdo->query('SELECT COUNT(*) FROM movies')->fetchColumn() === 0) {
        $u = fn(string $id) => "https://images.unsplash.com/$id?auto=format&fit=crop&w=700&q=80";
        $rows = [
            // title, description, genre, duration, rating, days_offset, color1, color2, poster_url, featured, popular, status
            ['Dune: Part Two', 'Paul Atreides unites with the Fremen and begins a personal journey toward becoming Muad\'Dib, while seeking revenge against the conspirators who destroyed his family.', 'Sci-Fi, Adventure', 166, 8.5, -40, '#0f766e', '#0b1026', $u('photo-1446776877081-d282a0f896e2'), 1, 1, 'now_showing'],
            ['Oppenheimer', 'The story of American scientist J. Robert Oppenheimer and his role in the development of the atomic bomb during World War II.', 'Biography, Drama', 180, 8.3, -50, '#1e3a8a', '#020617', $u('photo-1478720568477-152d9b164e26'), 1, 1, 'now_showing'],
            ['Deadpool & Wolverine', 'Deadpool is offered a place in the Marvel Cinematic Universe by the Time Variance Authority, but instead recruits a variant of Wolverine.', 'Action, Comedy', 128, 7.8, -25, '#be123c', '#1e1b4b', $u('photo-1503376780353-7e6692767b70'), 1, 1, 'now_showing'],
            ['Wicked', 'Elphaba, a young woman with green skin, and Glinda, a popular young woman, become unlikely friends at university in the Land of Oz.', 'Musical, Fantasy', 160, 7.9, -15, '#a21caf', '#0f172a', $u('photo-1517604931442-7e0c8ed2963c'), 1, 1, 'now_showing'],
            ['Gladiator II', 'Lucius, the son of Lucilla and Maximus, is forced into the Colosseum after his home is conquered by the emperors who now lead Rome.', 'Action, Drama', 148, 6.9, -10, '#7c3aed', '#0b1026', $u('photo-1485846234645-a62644f84728'), 0, 1, 'now_showing'],
            ['The Substance', 'A fading celebrity decides to use a black-market drug that creates a younger, better version of herself — with unexpected side effects.', 'Horror, Drama', 141, 7.3, -5, '#111827', '#7c3aed', $u('photo-1536440136628-849c177e76a1'), 0, 1, 'now_showing'],
            ['Superman', 'Clark Kent / Superman navigates a world that has changed while balancing his dual identity and facing new threats to Earth.', 'Action, Sci-Fi', 130, 0.0, 45, '#1e40af', '#0f172a', $u('photo-1534447677768-be436bb09401'), 0, 0, 'coming_soon'],
            ['Avatar: Fire and Ash', 'Jake Sully and Neytiri face new challenges on Pandora as the conflict between humans and Na\'vi continues in James Cameron\'s next chapter.', 'Sci-Fi, Adventure', 190, 0.0, 60, '#0d9488', '#312e81', $u('photo-1550684848-fac1c5b4e853'), 0, 0, 'coming_soon'],
        ];
        $ins = $pdo->prepare('INSERT INTO movies (title, description, genre, duration, rating, release_date, poster_color1, poster_color2, poster_url, featured, popular, status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($rows as $r) {
            $off  = (int) $r[5];
            $r[5] = date('Y-m-d', strtotime(($off >= 0 ? '+' : '') . $off . ' day'));
            $ins->execute($r);
        }
        generate_showtimes($pdo, 4);
    }
}

/** Adds 2 showtimes per day for every "now showing" movie. Skips ones that already exist. */
function generate_showtimes(PDO $pdo, int $days = 4): int
{
    $movies = $pdo->query("SELECT id FROM movies WHERE status = 'now_showing' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    $halls  = $pdo->query('SELECT id FROM halls ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    if (!$movies || !$halls) {
        return 0;
    }
    $slots  = [['17:00:00', 8.00], ['20:30:00', 10.00]];
    $exists = $pdo->prepare('SELECT 1 FROM showtimes WHERE movie_id = ? AND show_date = ? AND show_time = ?');
    $ins    = $pdo->prepare('INSERT INTO showtimes (movie_id, hall_id, show_date, show_time, price) VALUES (?,?,?,?,?)');
    $n = 0;
    foreach ($movies as $i => $mid) {
        for ($d = 0; $d < $days; $d++) {
            $date = date('Y-m-d', strtotime("+$d day"));
            foreach ($slots as $k => $slot) {
                $exists->execute([$mid, $date, $slot[0]]);
                if ($exists->fetchColumn()) {
                    continue;
                }
                $ins->execute([$mid, $halls[($i + $k) % count($halls)], $date, $slot[0], $slot[1]]);
                $n++;
            }
        }
    }
    return $n;
}

// ───────────── helpers ─────────────
function e($v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return '€' . number_format((float) $v, 2); }
function go(string $url): never { header('Location: ' . $url); exit; }

function user(): ?array { return $_SESSION['user'] ?? null; }
function is_staff(): bool { return user() !== null && in_array(user()['role'], ['staff', 'admin', 'super_admin'], true); }
function is_admin(): bool { return user() !== null && in_array(user()['role'], ['admin', 'super_admin'], true); }
function is_super(): bool { return user() !== null && user()['role'] === 'super_admin'; }

function need_login(): void
{
    if (!user()) {
        flash_set('Please sign in to continue.', 'err');
        go('index.php?page=login');
    }
}

function flash_set(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

function flash_show(): void
{
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        echo '<div class="container"><div class="alert alert-' . e($f['type']) . '">' . e($f['msg']) . '</div></div>';
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function self_url(): string
{
    $q = $_SERVER['QUERY_STRING'] ?? '';
    return basename($_SERVER['SCRIPT_NAME']) . ($q !== '' ? '?' . $q : '');
}

/** Opens a POST form with CSRF + action + return-url hidden fields. Close it with </form>. */
function form_open(string $action, string $attrs = ''): string
{
    return '<form method="post" ' . $attrs . '>'
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="csrf" value="' . csrf_token() . '">'
        . '<input type="hidden" name="back" value="' . e(self_url()) . '">';
}

function movie(int $id): ?array
{
    $s = db()->prepare('SELECT * FROM movies WHERE id = ?');
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

/** Poster = gradient artwork underneath + real photo on top (the photo removes itself if it fails to load). */
function poster(array $m): string
{
    $art = '<div class="poster-art" style="--c1:' . e($m['poster_color1']) . ';--c2:' . e($m['poster_color2']) . '">'
        . '<span>CINEBOOK</span><b>' . e($m['title']) . '</b><small>' . e($m['genre']) . '</small></div>';
    $img = '';
    if (!empty($m['poster_url'])) {
        $img = '<img class="poster-img" src="' . e($m['poster_url']) . '" alt="' . e($m['title']) . '" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">';
    }
    return '<div class="poster">' . $art . $img . '</div>';
}

function movie_card(array $m): void
{
    $id   = (int) $m['id'];
    $soon = $m['status'] === 'coming_soon';
    echo '<article class="movie-card">'
        . '<a class="poster-link" href="index.php?page=movie&amp;id=' . $id . '">' . poster($m)
        . ($soon ? '<span class="badge badge-soon">Coming soon</span>' : '<span class="badge badge-rate">★ ' . e(number_format((float) $m['rating'], 1)) . '</span>')
        . '<span class="poster-cta">' . ($soon ? 'Details' : 'Book now') . '</span></a>'
        . '<div class="movie-info"><h3><a href="index.php?page=movie&amp;id=' . $id . '">' . e($m['title']) . '</a></h3>'
        . '<p class="muted small">' . e($m['genre']) . ' · ' . (int) $m['duration'] . ' min</p></div></article>';
}

function showtimes(int $movieId = 0): array
{
    $sql = "SELECT s.*, h.name hall, m.title FROM showtimes s
            JOIN halls h ON h.id = s.hall_id JOIN movies m ON m.id = s.movie_id
            WHERE TIMESTAMP(s.show_date, s.show_time) >= NOW()";
    $p = [];
    if ($movieId) {
        $sql .= ' AND s.movie_id = ?';
        $p[] = $movieId;
    }
    $st = db()->prepare($sql . ' ORDER BY s.show_date, s.show_time');
    $st->execute($p);
    return $st->fetchAll();
}

function save_poster_upload(): ?string
{
    $f = $_FILES['poster_file'] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Poster upload failed (error ' . (int) $f['error'] . ').');
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('Poster must be under 5 MB.');
    }
    $info = @getimagesize($f['tmp_name']);
    $map  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    $ext  = $map[$info[2] ?? 0] ?? null;
    if (!$ext) {
        throw new RuntimeException('Poster must be a JPG, PNG or WEBP image.');
    }
    $dir = dirname(__DIR__) . '/assets/posters';
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $name = 'poster_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Could not save the uploaded poster (check folder permissions).');
    }
    return 'assets/posters/' . $name;
}
