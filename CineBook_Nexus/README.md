# CineBook Nexus (PHP + MySQL, XAMPP)

## Install (2 minutes)
1. Copy the `CineBook_Nexus` folder to `C:\xampp\htdocs\`
2. Start **Apache** and **MySQL** in XAMPP
3. Open **http://localhost/CineBook_Nexus/** — the database, tables, demo users, halls, movies and showtimes are created automatically.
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
- **Admin** – + full CRUD for movies (with photo upload), showtimes, halls; cancel/delete bookings; delete messages
- **Super admin** – + users (change roles, delete)

## Test the seat selection
Log in as `user@cinebook.com` → open a movie → pick a showtime → click seats.
Halls are tiny on purpose (4×6 and 3×6 seats) so it is quick to test, even to sell out.
Change hall sizes any time in Admin → Halls.

## Start over / old database
If you already imported the OLD `cinebook` database (with 12 movies / big halls), open phpMyAdmin → `cinebook` → **Drop**
(or import `database.sql`, which resets it), then reload the site.

## Movie photos
Posters load from Unsplash (needs internet). If one fails the gradient poster shows instead.
In Admin → Movies you can **upload your own photo** (saved in `assets/posters/`) or paste an image URL.

MySQL password set? Edit the top of `inc/core.php`.
