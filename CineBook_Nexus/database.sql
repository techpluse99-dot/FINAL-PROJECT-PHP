-- CineBook Nexus — FULL working SQL (import this in phpMyAdmin)
-- This creates database + tables + users + halls + REAL movies + showtimes

CREATE DATABASE IF NOT EXISTS cinebook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cinebook;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS booking_seats, bookings, showtimes, halls, movies, users, messages;
SET FOREIGN_KEY_CHECKS = 1;

-- ===================== TABLES =====================

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','staff','admin','super_admin') NOT NULL DEFAULT 'user',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE movies (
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
) ENGINE=InnoDB;

CREATE TABLE halls (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  rows_count TINYINT NOT NULL,
  seats_per_row TINYINT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE showtimes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  movie_id INT NOT NULL,
  hall_id INT NOT NULL,
  show_date DATE NOT NULL,
  show_time TIME NOT NULL,
  price DECIMAL(6,2) NOT NULL DEFAULT 8.00,
  FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
  FOREIGN KEY (hall_id) REFERENCES halls(id) ON DELETE CASCADE,
  INDEX idx_when (show_date, show_time)
) ENGINE=InnoDB;

CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  showtime_id INT NOT NULL,
  total DECIMAL(8,2) NOT NULL,
  status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  booking_code VARCHAR(20) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE booking_seats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  showtime_id INT NOT NULL,
  seat_label VARCHAR(4) NOT NULL,
  UNIQUE KEY uniq_seat (showtime_id, seat_label),
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (showtime_id) REFERENCES showtimes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  subject VARCHAR(150) NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ===================== USERS =====================
-- Passwords: SuperAdmin123! / Admin123! / Staff123! / User123!

INSERT INTO users (name, email, password_hash, role) VALUES
('Super Administrator', 'superadmin@cinebook.com', '$2y$10$LgwQ.4URZzJCqC0r0iI3TeTiYi57RHZ.ATiIA2.e9v4clLS50lxD.', 'super_admin'),
('Cinema Administrator', 'admin@cinebook.com',       '$2y$10$30l3XCj.PZT8GyrkN9WKFO7./xrK82K5I5fmD7aKSJ1KTp1vbbSGm', 'admin'),
('Front Desk Staff',     'staff@cinebook.com',       '$2y$10$P5Si.i2Nj0b1VsvV3kAkvOEouWByToi/pC.UDG/9NnGUwtSduQYfa', 'staff'),
('Demo Customer',        'user@cinebook.com',        '$2y$10$FH/x25QiZF0x7XErRBZ/BeB5w590SVdRxY8XtSgrjnPBtqHplRILe', 'user');

-- ===================== HALLS =====================

INSERT INTO halls (name, rows_count, seats_per_row) VALUES
('Hall 1 - Premiere', 4, 6),
('Hall 2 - Dolby',    4, 6),
('Hall 3 - Studio',   3, 6);

-- ===================== REAL MOVIES =====================

INSERT INTO movies (title, description, genre, duration, rating, release_date, poster_color1, poster_color2, poster_url, featured, popular, status) VALUES
('Dune: Part Two',
 'Paul Atreides unites with the Fremen and begins a personal journey toward becoming Muad''Dib, while seeking revenge against the conspirators who destroyed his family.',
 'Sci-Fi, Adventure', 166, 8.5, DATE_SUB(CURDATE(), INTERVAL 40 DAY),
 '#0f766e', '#0b1026',
 'https://images.unsplash.com/photo-1446776877081-d282a0f896e2?auto=format&fit=crop&w=700&q=80',
 1, 1, 'now_showing'),

('Oppenheimer',
 'The story of American scientist J. Robert Oppenheimer and his role in the development of the atomic bomb during World War II.',
 'Biography, Drama', 180, 8.3, DATE_SUB(CURDATE(), INTERVAL 50 DAY),
 '#1e3a8a', '#020617',
 'https://images.unsplash.com/photo-1478720568477-152d9b164e26?auto=format&fit=crop&w=700&q=80',
 1, 1, 'now_showing'),

('Deadpool & Wolverine',
 'Deadpool is offered a place in the Marvel Cinematic Universe by the Time Variance Authority, but instead recruits a variant of Wolverine.',
 'Action, Comedy', 128, 7.8, DATE_SUB(CURDATE(), INTERVAL 25 DAY),
 '#be123c', '#1e1b4b',
 'https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=700&q=80',
 1, 1, 'now_showing'),

('Wicked',
 'Elphaba, a young woman with green skin, and Glinda, a popular young woman, become unlikely friends at university in the Land of Oz.',
 'Musical, Fantasy', 160, 7.9, DATE_SUB(CURDATE(), INTERVAL 15 DAY),
 '#a21caf', '#0f172a',
 'https://images.unsplash.com/photo-1517604931442-7e0c8ed2963c?auto=format&fit=crop&w=700&q=80',
 1, 1, 'now_showing'),

('Gladiator II',
 'Lucius, the son of Lucilla and Maximus, is forced into the Colosseum after his home is conquered by the emperors who now lead Rome.',
 'Action, Drama', 148, 6.9, DATE_SUB(CURDATE(), INTERVAL 10 DAY),
 '#7c3aed', '#0b1026',
 'https://images.unsplash.com/photo-1485846234645-a62644f84728?auto=format&fit=crop&w=700&q=80',
 0, 1, 'now_showing'),

('The Substance',
 'A fading celebrity decides to use a black-market drug that creates a younger, better version of herself — with unexpected side effects.',
 'Horror, Drama', 141, 7.3, DATE_SUB(CURDATE(), INTERVAL 5 DAY),
 '#111827', '#7c3aed',
 'https://images.unsplash.com/photo-1536440136628-849c177e76a1?auto=format&fit=crop&w=700&q=80',
 0, 1, 'now_showing'),

('Superman',
 'Clark Kent / Superman navigates a world that has changed while balancing his dual identity and facing new threats to Earth.',
 'Action, Sci-Fi', 130, 0.0, DATE_ADD(CURDATE(), INTERVAL 45 DAY),
 '#1e40af', '#0f172a',
 'https://images.unsplash.com/photo-1534447677768-be436bb09401?auto=format&fit=crop&w=700&q=80',
 0, 0, 'coming_soon'),

('Avatar: Fire and Ash',
 'Jake Sully and Neytiri face new challenges on Pandora as the conflict between humans and Na''vi continues in James Cameron''s next chapter.',
 'Sci-Fi, Adventure', 190, 0.0, DATE_ADD(CURDATE(), INTERVAL 60 DAY),
 '#0d9488', '#312e81',
 'https://images.unsplash.com/photo-1550684848-fac1c5b4e853?auto=format&fit=crop&w=700&q=80',
 0, 0, 'coming_soon');

-- ===================== SHOWTIMES (next 4 days) =====================

INSERT INTO showtimes (movie_id, hall_id, show_date, show_time, price)
SELECT m.id, h.id, DATE_ADD(CURDATE(), INTERVAL d.day DAY), t.t, t.p
FROM movies m
CROSS JOIN (SELECT 0 AS day UNION SELECT 1 UNION SELECT 2 UNION SELECT 3) d
CROSS JOIN (
  SELECT '17:00:00' AS t, 8.00 AS p UNION
  SELECT '20:30:00', 10.00
) t
JOIN halls h ON h.id = ((m.id + t.p) % 3) + 1
WHERE m.status = 'now_showing';

-- Done! Now open http://localhost/CineBook_Nexus/
