-- Thane Municipal Corporation: birth/death certificate application (जन्म / मृत्यु दाखले मिळण्यासाठी अर्ज).
CREATE TABLE IF NOT EXISTS certificate_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    serial_no VARCHAR(30) NULL,
    r_no VARCHAR(4) NULL,
    applicant_name VARCHAR(100) NOT NULL,
    applicant_address VARCHAR(200) NULL,
    application_date DATE NOT NULL,
    birth_date DATE NULL,
    birth_place VARCHAR(100) NULL,
    child_gender VARCHAR(10) NULL,
    child_name VARCHAR(100) NULL,
    parents_name VARCHAR(150) NULL,
    birth_address VARCHAR(150) NULL,
    birth_permanent_address VARCHAR(200) NULL,
    birth_reason VARCHAR(100) NULL,
    death_date DATE NULL,
    death_place VARCHAR(100) NULL,
    deceased_name VARCHAR(100) NULL,
    deceased_gender VARCHAR(10) NULL,
    relative_name VARCHAR(150) NULL,
    death_address VARCHAR(150) NULL,
    death_permanent_address VARCHAR(200) NULL,
    death_reason VARCHAR(100) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_migrations (name) VALUES ('004_certificate_applications.sql');
