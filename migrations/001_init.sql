-- Birth declaration service: initial schema. Importable in phpMyAdmin, or run with `php bin/migrate.php`.
-- Personal data is stored only as application-encrypted text (*_enc) and keyed hashes (*_hmac).

CREATE TABLE customers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  mobile_enc TEXT NULL,
  mobile_hmac CHAR(64) NULL,
  email_enc TEXT NULL,
  email_hmac CHAR(64) NULL,
  email_verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  purge_after DATETIME NOT NULL,
  KEY idx_customers_mobile (mobile_hmac),
  KEY idx_customers_email (email_hmac)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE birth_form_records (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  public_ref CHAR(26) NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  template_version VARCHAR(20) NOT NULL,
  status ENUM('draft','confirmed','paid','fulfilled','cancelled') NOT NULL DEFAULT 'draft',
  data_enc MEDIUMTEXT NULL,
  data_version INT UNSIGNED NOT NULL DEFAULT 1,
  confirmed_hash CHAR(64) NULL,
  confirmed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  purge_after DATETIME NOT NULL,
  UNIQUE KEY uq_records_ref (public_ref),
  KEY idx_records_customer (customer_id),
  KEY idx_records_purge (purge_after),
  CONSTRAINT fk_records_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE birth_form_record_versions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  data_version INT UNSIGNED NOT NULL,
  data_enc MEDIUMTEXT NULL,
  changed_by_type VARCHAR(20) NOT NULL,
  changed_by_id BIGINT UNSIGNED NULL,
  reason VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_versions_record (record_id),
  CONSTRAINT fk_versions_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  rzp_order_id VARCHAR(40) NOT NULL,
  rzp_payment_id VARCHAR(40) NULL,
  amount_paise INT UNSIGNED NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'INR',
  status ENUM('created','failed','authorized','captured','refunded','disputed') NOT NULL DEFAULT 'created',
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_payments_order (rzp_order_id),
  UNIQUE KEY uq_payments_payment (rzp_payment_id),
  KEY idx_payments_record (record_id),
  KEY idx_payments_status (status, created_at),
  CONSTRAINT fk_payments_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per Razorpay webhook event id: duplicate deliveries are skipped.
CREATE TABLE payment_webhook_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rzp_event_id VARCHAR(64) NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  processed_at DATETIME NULL,
  UNIQUE KEY uq_webhook_event (rzp_event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- UNIQUE(record_id): one paid fulfilment per form, however many callbacks arrive.
CREATE TABLE payment_entitlements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  payment_id BIGINT UNSIGNED NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  status ENUM('active','restricted','revoked') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_entitlement_payment (payment_id),
  UNIQUE KEY uq_entitlement_record (record_id),
  CONSTRAINT fk_entitlement_payment FOREIGN KEY (payment_id) REFERENCES payments (id),
  CONSTRAINT fk_entitlement_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per generation attempt. PDFs themselves are never stored.
CREATE TABLE document_jobs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  entitlement_id BIGINT UNSIGNED NOT NULL,
  template_version VARCHAR(20) NOT NULL,
  requested_by VARCHAR(20) NOT NULL,
  status ENUM('pending','done','failed') NOT NULL DEFAULT 'pending',
  last_error_code VARCHAR(64) NULL,
  generated_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_jobs_record (record_id),
  CONSTRAINT fk_jobs_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id),
  CONSTRAINT fk_jobs_entitlement FOREIGN KEY (entitlement_id) REFERENCES payment_entitlements (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE email_delivery_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT UNSIGNED NOT NULL,
  destination_masked VARCHAR(120) NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  error_code VARCHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_email_status (status, created_at),
  CONSTRAINT fk_email_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE consent_records (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  record_id BIGINT UNSIGNED NULL,
  purpose ENUM('processing','ai_upload','email_copy','mcp') NOT NULL,
  consent_version VARCHAR(20) NOT NULL,
  granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  withdrawn_at DATETIME NULL,
  KEY idx_consent_record (record_id, purpose),
  KEY idx_consent_customer (customer_id, purpose),
  CONSTRAINT fk_consent_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_consent_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE otp_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email_hmac CHAR(64) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  purpose VARCHAR(20) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_otp_email (email_hmac, purpose)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bearer tokens for MCP clients. Only the SHA-256 of the token is stored.
CREATE TABLE mcp_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  record_id BIGINT UNSIGNED NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  last_used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mcp_token (token_hash),
  CONSTRAINT fk_mcp_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_mcp_record FOREIGN KEY (record_id) REFERENCES birth_form_records (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('operator','admin','super_admin') NOT NULL DEFAULT 'operator',
  status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  totp_secret_enc TEXT NOT NULL,
  failed_logins TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_admin_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Append-only. meta never holds names, contact details or form values.
CREATE TABLE audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_type VARCHAR(20) NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  action VARCHAR(64) NOT NULL,
  target_type VARCHAR(32) NULL,
  target_id VARCHAR(64) NULL,
  result VARCHAR(20) NOT NULL,
  meta TEXT NULL,
  ip_hmac CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_created (created_at),
  KEY idx_audit_target (target_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rate_limits (
  bucket_key CHAR(40) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket_key, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
