SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','takmir','sekretaris','bendahara') NOT NULL DEFAULT 'takmir',
  avatar VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jamaah (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  full_name VARCHAR(150) NOT NULL,
  nik VARCHAR(30) DEFAULT NULL,
  gender ENUM('L','P') DEFAULT NULL,
  birth_date DATE DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  email VARCHAR(160) DEFAULT NULL,
  address TEXT DEFAULT NULL,
  rt VARCHAR(10) DEFAULT NULL,
  rw VARCHAR(10) DEFAULT NULL,
  kelurahan VARCHAR(100) DEFAULT NULL,
  kecamatan VARCHAR(100) DEFAULT NULL,
  city VARCHAR(100) DEFAULT NULL,
  province VARCHAR(100) DEFAULT NULL,
  occupation VARCHAR(100) DEFAULT NULL,
  marital_status ENUM('belum_menikah','menikah','janda','duda') DEFAULT NULL,
  family_count TINYINT UNSIGNED NOT NULL DEFAULT 1,
  member_status ENUM('jamaah','relawan','pengurus') NOT NULL DEFAULT 'jamaah',
  skills VARCHAR(255) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  photo VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  joined_at DATE DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_jamaah_user (user_id),
  KEY idx_jamaah_status (member_status),
  CONSTRAINT fk_jamaah_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT DEFAULT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  bank_name VARCHAR(100) NOT NULL,
  account_number VARCHAR(50) NOT NULL,
  account_holder VARCHAR(150) NOT NULL,
  branch VARCHAR(120) DEFAULT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS accounts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(150) NOT NULL,
  type ENUM('asset','liability','equity','income','expense') NOT NULL,
  is_cash TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  description VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_accounts_code (code),
  KEY idx_accounts_type (type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  journal_date DATE NOT NULL,
  reference VARCHAR(60) DEFAULT NULL,
  description VARCHAR(255) NOT NULL,
  source_type VARCHAR(40) NOT NULL DEFAULT 'manual',
  source_id INT UNSIGNED DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_journals_date (journal_date),
  KEY idx_journals_source (source_type, source_id),
  CONSTRAINT fk_journals_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal_lines (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  journal_id INT UNSIGNED NOT NULL,
  account_id INT UNSIGNED NOT NULL,
  debit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  credit DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  memo VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_lines_journal (journal_id),
  KEY idx_lines_account (account_id),
  CONSTRAINT fk_lines_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE CASCADE,
  CONSTRAINT fk_lines_account FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS donations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_no VARCHAR(40) NOT NULL,
  donor_name VARCHAR(150) NOT NULL,
  donor_phone VARCHAR(30) DEFAULT NULL,
  donor_email VARCHAR(160) DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  donation_type ENUM('infak','sedekah','zakat','wakaf','pembangunan','kurban','lainnya') NOT NULL DEFAULT 'infak',
  amount DECIMAL(15,2) NOT NULL,
  bank_account_id INT UNSIGNED DEFAULT NULL,
  transfer_date DATE DEFAULT NULL,
  proof VARCHAR(255) DEFAULT NULL,
  status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  notes TEXT DEFAULT NULL,
  is_anonymous TINYINT(1) NOT NULL DEFAULT 0,
  journal_id INT UNSIGNED DEFAULT NULL,
  verified_by INT UNSIGNED DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_donations_receipt (receipt_no),
  KEY idx_donations_status (status),
  KEY idx_donations_type (donation_type),
  KEY idx_donations_date (transfer_date),
  CONSTRAINT fk_donations_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_donations_bank FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id) ON DELETE SET NULL,
  CONSTRAINT fk_donations_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE SET NULL,
  CONSTRAINT fk_donations_verifier FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ziswaf_records (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  donation_id INT UNSIGNED DEFAULT NULL,
  receipt_no VARCHAR(40) NOT NULL,
  type ENUM('zakat','infak','sedekah','wakaf') NOT NULL,
  muzakki VARCHAR(150) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  amount DECIMAL(15,2) NOT NULL,
  received_date DATE NOT NULL,
  notes TEXT DEFAULT NULL,
  journal_id INT UNSIGNED DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_ziswaf_receipt (receipt_no),
  KEY idx_ziswaf_type (type),
  KEY idx_ziswaf_date (received_date),
  CONSTRAINT fk_ziswaf_donation FOREIGN KEY (donation_id) REFERENCES donations (id) ON DELETE SET NULL,
  CONSTRAINT fk_ziswaf_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE SET NULL,
  CONSTRAINT fk_ziswaf_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ziswaf_distributions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no VARCHAR(40) NOT NULL,
  type ENUM('zakat','infak','sedekah','wakaf') NOT NULL,
  recipient VARCHAR(180) NOT NULL,
  amount DECIMAL(15,2) NOT NULL,
  distribution_date DATE NOT NULL,
  description TEXT DEFAULT NULL,
  journal_id INT UNSIGNED DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dist_reference (reference_no),
  KEY idx_dist_type (type),
  KEY idx_dist_date (distribution_date),
  CONSTRAINT fk_dist_journal FOREIGN KEY (journal_id) REFERENCES journals (id) ON DELETE SET NULL,
  CONSTRAINT fk_dist_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qurban_seasons (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  year INT NOT NULL,
  title VARCHAR(160) NOT NULL,
  description TEXT DEFAULT NULL,
  registration_open TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_season_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qurban_animals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  season_id INT UNSIGNED NOT NULL,
  type ENUM('sapi','kambing') NOT NULL DEFAULT 'sapi',
  name VARCHAR(160) NOT NULL,
  price DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  share_capacity TINYINT UNSIGNED NOT NULL DEFAULT 7,
  purchased_price DECIMAL(15,2) DEFAULT NULL,
  status ENUM('tersedia','terbeli','disembelih') NOT NULL DEFAULT 'tersedia',
  notes TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_animal_season (season_id),
  CONSTRAINT fk_animal_season FOREIGN KEY (season_id) REFERENCES qurban_seasons (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS qurban_participants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  animal_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  share_number TINYINT UNSIGNED NOT NULL DEFAULT 1,
  amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  payment_status ENUM('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  proof VARCHAR(255) DEFAULT NULL,
  distribution_status ENUM('belum','sudah') NOT NULL DEFAULT 'belum',
  notes TEXT DEFAULT NULL,
  verified_by INT UNSIGNED DEFAULT NULL,
  verified_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_qurban_animal (animal_id),
  KEY idx_qurban_status (payment_status),
  CONSTRAINT fk_qurban_animal FOREIGN KEY (animal_id) REFERENCES qurban_animals (id) ON DELETE CASCADE,
  CONSTRAINT fk_qurban_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_qurban_verifier FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assets (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  category VARCHAR(80) NOT NULL DEFAULT 'Umum',
  code VARCHAR(40) NOT NULL,
  name VARCHAR(180) NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 1,
  unit VARCHAR(40) NOT NULL DEFAULT 'unit',
  item_condition ENUM('baik','rusak_ringan','rusak_berat') NOT NULL DEFAULT 'baik',
  location VARCHAR(160) DEFAULT NULL,
  acquired_date DATE DEFAULT NULL,
  value DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  photo VARCHAR(255) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_assets_code (code),
  KEY idx_assets_category (category),
  KEY idx_assets_condition (item_condition)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asset_maintenance (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_id INT UNSIGNED NOT NULL,
  maintenance_date DATE NOT NULL,
  description VARCHAR(255) NOT NULL,
  cost DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  performed_by VARCHAR(120) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_maintenance_asset (asset_id),
  CONSTRAINT fk_maintenance_asset FOREIGN KEY (asset_id) REFERENCES assets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS events (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL,
  category ENUM('kajian','ramadan','hari_besar','sosial','lainnya') NOT NULL DEFAULT 'kajian',
  speaker VARCHAR(160) DEFAULT NULL,
  event_date DATE NOT NULL,
  start_time TIME DEFAULT NULL,
  end_time TIME DEFAULT NULL,
  location VARCHAR(180) DEFAULT NULL,
  description TEXT DEFAULT NULL,
  poster VARCHAR(255) DEFAULT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_events_slug (slug),
  KEY idx_events_date (event_date),
  CONSTRAINT fk_events_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(220) NOT NULL,
  slug VARCHAR(240) NOT NULL,
  category ENUM('umum','duka','sosial','laporan_kas') NOT NULL DEFAULT 'umum',
  excerpt VARCHAR(300) DEFAULT NULL,
  content TEXT NOT NULL,
  image VARCHAR(255) DEFAULT NULL,
  is_pinned TINYINT(1) NOT NULL DEFAULT 0,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  published_at DATETIME DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_announcements_slug (slug),
  KEY idx_announcements_publish (is_published, published_at),
  CONSTRAINT fk_announcements_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  type ENUM('jenazah','konsultasi','kurban','lainnya') NOT NULL DEFAULT 'lainnya',
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  address VARCHAR(255) DEFAULT NULL,
  subject VARCHAR(200) DEFAULT NULL,
  details TEXT NOT NULL,
  status ENUM('baru','diproses','selesai','ditolak') NOT NULL DEFAULT 'baru',
  admin_note TEXT DEFAULT NULL,
  user_id INT UNSIGNED DEFAULT NULL,
  handled_by INT UNSIGNED DEFAULT NULL,
  handled_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_service_status (status),
  KEY idx_service_type (type),
  CONSTRAINT fk_service_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_service_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS letters (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  letter_number VARCHAR(80) NOT NULL,
  letter_type VARCHAR(40) NOT NULL DEFAULT 'keterangan',
  subject VARCHAR(255) NOT NULL,
  lampiran VARCHAR(255) DEFAULT NULL,
  recipient VARCHAR(255) DEFAULT NULL,
  recipient_address TEXT DEFAULT NULL,
  letter_date DATE NOT NULL,
  body LONGTEXT NOT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  signer_name VARCHAR(150) DEFAULT NULL,
  signer_position VARCHAR(150) DEFAULT NULL,
  created_by INT UNSIGNED DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_letters_number (letter_number),
  KEY idx_letters_type (letter_type),
  KEY idx_letters_date (letter_date),
  CONSTRAINT fk_letters_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS access_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_no VARCHAR(40) NOT NULL,
  request_type ENUM('password','account') NOT NULL DEFAULT 'password',
  name VARCHAR(150) DEFAULT NULL,
  email VARCHAR(160) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  message TEXT DEFAULT NULL,
  status ENUM('baru','diproses','selesai') NOT NULL DEFAULT 'baru',
  user_id INT UNSIGNED DEFAULT NULL,
  handled_by INT UNSIGNED DEFAULT NULL,
  handled_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_access_ticket (ticket_no),
  KEY idx_access_status (status),
  KEY idx_access_created (created_at),
  CONSTRAINT fk_access_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_access_handler FOREIGN KEY (handled_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS prayer_cache (
  cache_key VARCHAR(60) NOT NULL,
  payload LONGTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cache_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED DEFAULT NULL,
  action VARCHAR(60) NOT NULL,
  module VARCHAR(60) NOT NULL,
  description VARCHAR(255) DEFAULT NULL,
  ip_address VARCHAR(60) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_log_user (user_id),
  KEY idx_log_created (created_at),
  CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
