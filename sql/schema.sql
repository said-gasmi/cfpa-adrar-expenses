-- Reconstructed from the PHP queries (no original schema was provided).
CREATE DATABASE IF NOT EXISTS cfpa_adrar_expenses CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cfpa_adrar_expenses;

CREATE TABLE IF NOT EXISTS trainees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(255) NOT NULL,
  full_name_fr VARCHAR(255) NULL,
  mode_type VARCHAR(50) NOT NULL DEFAULT 'تمهين',
  category VARCHAR(50) NULL,
  session_name VARCHAR(100) NULL,
  specialty VARCHAR(255) NULL,
  training_start DATE NULL,
  training_end DATE NULL,
  ccp_account VARCHAR(50) NULL,
  grant_start DATE NULL,
  grant_end DATE NULL,
  semester_no TINYINT(1) NOT NULL DEFAULT 1,
  institution_employer TINYINT(1) NOT NULL DEFAULT 0,
  host_org_type VARCHAR(20) NOT NULL DEFAULT 'external',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saved_lists (
  id INT AUTO_INCREMENT PRIMARY KEY,
  list_code VARCHAR(100) NOT NULL,
  list_title VARCHAR(255) NULL,
  list_type VARCHAR(50) NOT NULL,
  list_date DATE NULL,
  session_filter VARCHAR(100) NULL,
  mode_filter VARCHAR(50) NULL,
  section_code VARCHAR(50) NULL,
  chapter_code VARCHAR(50) NULL,
  article_code VARCHAR(50) NULL,
  reference_text TEXT NULL,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status VARCHAR(20) NOT NULL DEFAULT 'saved',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS saved_list_details (
  id INT AUTO_INCREMENT PRIMARY KEY,
  saved_list_id INT NOT NULL,
  trainee_id INT NOT NULL,
  period_from DATE NULL,
  period_to DATE NULL,
  months_count INT NOT NULL DEFAULT 0,
  smig_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  rate_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  monthly_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  equipment_monthly DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  row_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  KEY (saved_list_id), KEY (trainee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Legacy tables used only by print_list.php
CREATE TABLE IF NOT EXISTS payment_lists (
  id INT AUTO_INCREMENT PRIMARY KEY,
  list_type VARCHAR(50) NOT NULL,
  list_date DATE NULL,
  section_code VARCHAR(50) NULL,
  chapter_code VARCHAR(50) NULL,
  article_code VARCHAR(50) NULL,
  reference_text TEXT NULL,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payment_list_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  list_id INT NOT NULL,
  trainee_id INT NOT NULL,
  training_from DATE NULL,
  training_to DATE NULL,
  benefit_from DATE NULL,
  benefit_to DATE NULL,
  months_count INT NOT NULL DEFAULT 0,
  smig_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  rate_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  monthly_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  equipment_monthly DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_row_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  KEY (list_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
