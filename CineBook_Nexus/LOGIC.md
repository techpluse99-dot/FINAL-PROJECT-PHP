# CineBook Nexus — Full Logic Map

This file describes **every piece of logic**, where it lives, and how the system works.
Read this once and you will know the whole project.

---

## 1. Project structure

```
CineBook_Nexus/
├── index.php              → Public site (home, movie page, booking, seats, login, contact…)
├── admin.php              → Admin panel (dashboard + full CRUD)
├── database.sql           → Optional manual reset (DROP + CREATE tables)
├── README.md              → Install & logins
├── LOGIC.md               → This file
├── .htaccess              → Basic security / rewrite notes
├── assets/
│   ├── style.css          → All UI styling (dark cinematic theme)
│   └── posters/           → Uploaded real movie posters (local files)
│       └── .htaccess      → Blocks PHP execution inside posters folder
└── inc/
    ├── core.php           → Database, session, helpers, seeding, poster rendering
    └── actions.php        → All POST handlers (login, book, CRUD, upload…)
```

---

## 2. Database (MySQL) — cool & clean schema

**Auto-created** on first visit (`inc/core.php` → `db()` → `install_schema()` + `seed_demo()`).

| Table            | Purpose                                      | Key logic |
|------------------|----------------------------------------------|-----------|
| `users`          | Customers + staff + admins                   | role ENUM: user / staff / admin / super_admin |
| `movies`         | Film catalogue                               | poster_url (URL or local path), featured, popular, status |
| `halls`          | Cinema rooms with seat grid                  | rows_count × seats_per_row |
| `showtimes`      | When a movie plays in a hall                 | FK to movies + halls, price, date + time |
| `bookings`       | Customer orders                              | booking_code unique, status confirmed/cancelled |
| `booking_seats`  | Individual seats belonging to a booking      | UNIQUE (showtime_id, seat_label) → no double booking |
| `messages`       | Contact form messages                        | Simple inbox for staff |

**Important constraints**
- Deleting a movie cascades to its showtimes and bookings.
- Seat uniqueness is enforced at database level → race-condition safe.
- All money values use DECIMAL, never FLOAT.

File that creates the schema: `inc/core.php` → function `install_schema()`
Optional reset SQL: `database.sql`

---

## 3. Core bootstrap (`inc/core.php`)

| Function                  | What it does |
|---------------------------|--------------|
| `db()`                    | Connects to MySQL. If DB missing → creates it. On first run → installs tables + seeds demo data. |
| `install_schema()`        | CREATE TABLE IF NOT EXISTS for every table. |
| `seed_demo()`             | Inserts 4 demo users, 3 small halls, 8 real movies, generates showtimes. |
| `generate_showtimes()`    | Creates 2 showtimes per day (17:00 & 20:30) for every “now_showing” movie for the next N days. |
| `e($v)`                   | Safe HTML escape (XSS protection). |
| `go($url)`                | Redirect + exit. |
| `user()`                  | Returns current logged-in user array or null. |
| `need_login()`            | Redirects to login if not authenticated. |
| `flash_set()` / `flash_show()` | One-time success/error messages. |
| `form_open($action)`      | Opens a POST form that targets `actions.php` with CSRF-ready structure. |
| `movie($id)`              | Fetches one movie by ID. |
| `poster($m)`              | Renders poster: real image if poster_url exists, otherwise beautiful CSS gradient. |
| `movie_card($m)`          | Renders one movie card for the homepage / lists. |
| `save_poster_upload()`    | Handles real photo upload (JPG/PNG/WEBP ≤ 5 MB). Saves to `assets/posters/` with random name. Returns local path. |

**Database constants** (edit if your MySQL has a password):
```php
const DB_HOST = 'localhost';
const DB_NAME = 'cinebook';
const DB_USER = 'root';
const DB_PASS = '';
```

---

## 4. All actions (`inc/actions.php`)

Every form posts here. The big `switch` on `$_POST['action']` handles:

### Public / Customer
| Action              | Logic |
|---------------------|-------|
| `login`             | Verify email + password_hash → set `$_SESSION['user']` |
| `register`          | Create new user (role = user) |
| `logout`            | Destroy session |
| `book`              | Create booking + insert seats (transaction). Generates unique booking_code. |
| `cancel_booking`    | Cancel own booking (status = cancelled) |

### Admin / Staff
| Action              | Who can | Logic |
|---------------------|---------|-------|
| `movie_save`        | admin+  | Create or update movie. Accepts **file upload** or URL for poster. |
| `movie_delete`      | admin+  | Delete movie (cascades showtimes + bookings). |
| `showtime_save`     | admin+  | Create / edit showtime. Blocks hall change if seats already sold. |
| `showtime_delete`   | admin+  | Delete showtime. |
| `hall_save`         | admin+  | Create / edit hall size. |
| `hall_delete`       | admin+  | Delete hall (only if no showtimes). |
| `booking_cancel`    | admin+  | Force-cancel any booking. |
| `booking_delete`    | admin+  | Permanently delete booking + seats. |
| `message_delete`    | admin+  | Delete contact message. |
| `user_role`         | super   | Change any user’s role. |
| `user_delete`       | super   | Delete user. |

**Helpers inside actions.php**
- `require_admin()` — staff can only view, admin+ can write.
- `valid_date()` / `valid_time()` — strict validation.
- `cancel_booking_row()` — shared cancel logic.

---

## 5. Public pages (`index.php`)

Routed by `?page=...`

| page          | What the user sees / does |
|---------------|---------------------------|
| (home)        | Featured + popular movies, now showing, coming soon |
| `movie`       | Single film detail + list of upcoming showtimes |
| `seats`       | Interactive seat map for one showtime (click to select) |
| `confirmation`| After successful booking — shows code + seats |
| `bookings`    | Customer’s own booking history + cancel |
| `login` / `register` | Auth forms |
| `contact`     | Contact form → saved to `messages` table |
| `about`       | Simple about text |

Seat selection is pure client-side JS + one form POST with selected seats.

---

## 6. Admin panel (`admin.php`)

Routed by `?tab=...`

| Tab         | Features |
|-------------|----------|
| `dashboard` | Stats cards, top movies by seats sold, recent bookings |
| `movies`    | **Full cool CRUD** — list, search, create, edit, upload real poster photo, delete |
| `showtimes` | CRUD for showtimes (movie + hall + date + time + price) |
| `halls`     | CRUD for halls (name + rows × seats) |
| `bookings`  | View all bookings, cancel or delete |
| `messages`  | Inbox of contact form messages |
| `users`     | (super_admin only) change roles / delete users |

**Poster change flow (exactly what you asked for)**
1. Go to Admin → Movies → Edit (or New).
2. Either:
   - Upload a real JPG / PNG / WEBP (max 5 MB) → saved in `assets/posters/`
   - Or paste any image URL (http/https)
3. Fallback gradient colours are always available.
4. The poster is shown immediately on the public site.

---

## 7. Security notes (already implemented)

- All output escaped with `e()`.
- Passwords hashed with `password_hash()` / `password_verify()`.
- Prepared statements everywhere (no SQL injection).
- Uploaded files validated by real image type + size.
- `assets/posters/.htaccess` prevents PHP execution.
- Role checks on every admin action.
- Seat uniqueness enforced by database UNIQUE key.

---

## 8. How to reset everything

1. phpMyAdmin → drop database `cinebook`
2. Or import `database.sql`
3. Reload the site → everything is recreated automatically with the real movies.

---

## 9. Demo logins (from seed)

| Role         | Email                     | Password       |
|--------------|---------------------------|----------------|
| Super admin  | superadmin@cinebook.com   | SuperAdmin123! |
| Admin        | admin@cinebook.com        | Admin123!      |
| Staff        | staff@cinebook.com        | Staff123!      |
| Customer     | user@cinebook.com         | User123!       |

---

Made to be simple, safe, and actually useful for learning full-stack PHP + MySQL.
Every major decision lives in the files listed above — no hidden magic.
