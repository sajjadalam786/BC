-- First admin. Change the password after first login on a live site.
INSERT IGNORE INTO admins (email, password_hash) VALUES
    ('shaikhsajjad786@gmail.com', '$2y$10$OlQ8jf8Rz9A0ygHvFOxudeApBQwT84ZMJPpHSpUM/MrIW.Fpm3MAe');

INSERT IGNORE INTO app_migrations (name) VALUES ('002_seed_admin.sql');
