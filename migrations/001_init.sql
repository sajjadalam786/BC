-- Initial schema. Safe to import in phpMyAdmin or run via Admin > Sync database.
-- Rule: never edit a migration after it is deployed; add a new numbered file instead.

CREATE TABLE IF NOT EXISTS app_migrations (
    name VARCHAR(190) NOT NULL PRIMARY KEY,
    applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS declarations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    applicant_name VARCHAR(150) NOT NULL,
    applicant_address VARCHAR(255) NOT NULL,
    application_date DATE NOT NULL,
    title VARCHAR(20) NOT NULL,
    relation VARCHAR(50) NOT NULL,
    birth_place VARCHAR(255) NOT NULL,
    child_name_mr VARCHAR(150) NOT NULL,
    child_name_en VARCHAR(150) NOT NULL,
    birth_date DATE NOT NULL,
    birth_date_words VARCHAR(255) NOT NULL,
    mother_name_mr VARCHAR(150) NOT NULL,
    mother_name_en VARCHAR(150) NOT NULL,
    mother_aadhaar CHAR(12) NULL,
    father_name_mr VARCHAR(150) NOT NULL,
    father_name_en VARCHAR(150) NOT NULL,
    father_aadhaar CHAR(12) NULL,
    address_at_birth TEXT NOT NULL,
    permanent_address TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mcp_connections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    token_prefix VARCHAR(12) NOT NULL,
    scope ENUM('read','write') NOT NULL DEFAULT 'write',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_migrations (name) VALUES ('001_init.sql');
