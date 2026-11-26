# CineBook Nexus (PHP + MySQL, XAMPP)

Cool cinema booking system with real popular movies, full CRUD, seat selection, and real photo upload for posters.

## Install (2 minutes)
1. Copy the `CineBook_Nexus` folder to `C:\xampp\htdocs\`
2. Start **Apache** and **MySQL** in XAMPP
3. Open **http://localhost/CineBook_Nexus/** — the database, tables, demo users, halls, **real movies** and showtimes are created automatically.
   (No SQL import and no `setup.php` needed. `database.sql` is optional, only for a manual reset.)

## Logins
| Role        | Email                   | Password       |
|-------------|-------------------------|----------------|
| Super admin | superadmin@cinebook.com | SuperAdmin123! |
| Admin       | admin@cinebook.com      | Admin123!      |
| Staff       | staff@cinebook.com      | Staff123!      |
| Customer    | user@cinebook.com       | User123!       |

Admin panel: http://localhost/CineBook_Nexus/admin.php

- **Staff** – dashboard, view bookings & messages
- **Admin** – + full cool CRUD for movies (with **real photo upload**), showtimes, halls; cancel/delete bookings; delete messages
- **Super admin** – + users (change roles, delete)

## Real movies included
Now showing: Dune: Part Two, Oppenheimer, Deadpool & Wolverine, Wicked, Gladiator II, The Substance  
Coming soon: Superman, Avatar: Fire and Ash

## Change / add real poster photos
1. Log in as admin
2. Go to **Movies** → Edit any film (or create new)
3. Upload a real JPG / PNG / WEBP (max 5 MB) **or** paste an image URL
4. Save — the public site updates immediately

Posters are stored in `assets/posters/`.

## Test the seat selection
Log in as `user@cinebook.com` → open a movie → pick a showtime → click seats.  
Halls are small on purpose (4×6 and 3×6) so testing is fast. Change sizes in Admin → Halls.

## Full logic documentation
See **LOGIC.md** — it explains every file, every function, every table, and every flow (CRUD, booking, upload, roles, security).

## Start over
If you already have an old `cinebook` database: phpMyAdmin → Drop it (or import `database.sql`), then reload the site.

MySQL password set? Edit the top of `inc/core.php`.
