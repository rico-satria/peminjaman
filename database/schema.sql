CREATE TABLE users(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','petugas','waka','kepala_tu','peminjam','guru','pegawai') NOT NULL,
  unit VARCHAR(100),
  active TINYINT(1) DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE assets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  asset_code VARCHAR(40) UNIQUE NOT NULL,
  bmn_number VARCHAR(80),
  name VARCHAR(120) NOT NULL,
  category VARCHAR(50),
  brand VARCHAR(80),
  serial_number VARCHAR(80),
  location VARCHAR(100),
  condition_status ENUM('baik','rusak_ringan','rusak_berat','perawatan') DEFAULT 'baik',
  availability ENUM('tersedia','dipesan','dipinjam','perawatan','nonaktif') DEFAULT 'tersedia',
  loan_scope ENUM('sementara','jangka_panjang','keduanya','tidak_dipinjamkan') NOT NULL DEFAULT 'sementara',
  completeness TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE loans(
  id INT AUTO_INCREMENT PRIMARY KEY,
  loan_no VARCHAR(40) UNIQUE NOT NULL,
  user_id INT NOT NULL,
  asset_id INT NOT NULL,
  loan_type ENUM('sementara','jangka_panjang') NOT NULL,
  purpose TEXT NOT NULL,
  start_date DATE NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('menunggu','disetujui','ditolak','dipinjam','terlambat','dikembalikan') DEFAULT 'menunggu',
  approver_note TEXT,
  checkout_condition TEXT,
  return_condition TEXT,
  approved_by INT NULL,
  checkout_at DATETIME NULL,
  returned_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id),
  FOREIGN KEY(asset_id) REFERENCES assets(id),
  FOREIGN KEY(approved_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE loan_items(
  id INT AUTO_INCREMENT PRIMARY KEY,
  loan_id INT NOT NULL,
  asset_id INT NOT NULL,
  item_status ENUM('menunggu','disetujui','ditolak','dipinjam','terlambat','dikembalikan') NOT NULL DEFAULT 'menunggu',
  checkout_condition TEXT NULL,
  return_condition TEXT NULL,
  return_asset_condition ENUM('baik','rusak_ringan','rusak_berat','perawatan') NULL,
  checkout_at DATETIME NULL,
  returned_at DATETIME NULL,
  FOREIGN KEY(loan_id) REFERENCES loans(id) ON DELETE CASCADE,
  FOREIGN KEY(asset_id) REFERENCES assets(id),
  UNIQUE KEY uq_loan_asset (loan_id, asset_id)
) ENGINE=InnoDB;

CREATE TABLE maintenance_tickets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  asset_id INT NOT NULL,
  loan_id INT NULL,
  reported_by INT NULL,
  resolved_by INT NULL,
  severity ENUM('rusak_ringan','rusak_berat','perawatan') NOT NULL DEFAULT 'perawatan',
  issue_note TEXT NOT NULL,
  resolution_note TEXT NULL,
  status ENUM('terbuka','dalam_perbaikan','selesai') NOT NULL DEFAULT 'terbuka',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  FOREIGN KEY(asset_id) REFERENCES assets(id),
  FOREIGN KEY(loan_id) REFERENCES loans(id) ON DELETE SET NULL,
  FOREIGN KEY(reported_by) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY(resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE audit_logs(
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(100) NOT NULL,
  details TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
