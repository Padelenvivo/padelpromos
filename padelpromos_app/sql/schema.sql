-- PadelPromos · esquema MySQL / MariaDB (utf8mb4)
-- Lo ejecuta install.php la primera vez. Se puede volver a ejecutar: solo crea lo que falta.

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL DEFAULT '',
  pass_hash VARCHAR(255) NOT NULL,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clubs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  city VARCHAR(120) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  color_accent CHAR(7) NOT NULL DEFAULT '#E4F53B',
  color_bg CHAR(7) NOT NULL DEFAULT '#1652F0',
  logo VARCHAR(255) NOT NULL DEFAULT '',
  plan VARCHAR(20) NOT NULL DEFAULT 'prueba',
  status VARCHAR(20) NOT NULL DEFAULT 'prueba',
  trial_until DATE NULL,
  -- Playtomic (API oficial para clubs, solo lectura)
  pt_tenant_id VARCHAR(80) NOT NULL DEFAULT '',
  pt_client_id VARCHAR(190) NOT NULL DEFAULT '',
  pt_secret_enc TEXT NULL,
  open_time CHAR(5) NOT NULL DEFAULT '08:00',
  close_time CHAR(5) NOT NULL DEFAULT '23:00',
  slot_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 90,
  last_sync_at DATETIME NULL,
  last_sync_error VARCHAR(255) NOT NULL DEFAULT '',
  -- Página pública del club
  url_booking VARCHAR(255) NOT NULL DEFAULT '',
  url_whatsapp VARCHAR(255) NOT NULL DEFAULT '',
  url_instagram VARCHAR(255) NOT NULL DEFAULT '',
  url_maps VARCHAR(255) NOT NULL DEFAULT '',
  url_web VARCHAR(255) NOT NULL DEFAULT '',
  url_tournaments VARCHAR(255) NOT NULL DEFAULT '',
  public_page TINYINT(1) NOT NULL DEFAULT 1,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  pt_resource_id VARCHAR(80) NOT NULL DEFAULT '',
  name VARCHAR(80) NOT NULL,
  kind VARCHAR(30) NOT NULL DEFAULT 'cubierta',
  active TINYINT(1) NOT NULL DEFAULT 1,
  sort SMALLINT NOT NULL DEFAULT 0,
  KEY (club_id),
  CONSTRAINT fk_courts_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS club_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL DEFAULT '',
  pass_hash VARCHAR(255) NOT NULL,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (club_id),
  CONSTRAINT fk_users_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Reservas leídas de Playtomic (se reemplazan en cada lectura). Fechas en UTC.
CREATE TABLE IF NOT EXISTS bookings (
  club_id INT UNSIGNED NOT NULL,
  resource_id VARCHAR(80) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  KEY (club_id, starts_at),
  CONSTRAINT fk_bookings_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  club_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL DEFAULT '',
  input_json MEDIUMTEXT NOT NULL,
  output_json MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (club_id, created_at),
  CONSTRAINT fk_packs_club FOREIGN KEY (club_id) REFERENCES clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  club VARCHAR(160) NOT NULL DEFAULT '',
  city VARCHAR(120) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  platform VARCHAR(40) NOT NULL DEFAULT '',
  message TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'nuevo',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las tablas manual_slots, slot_templates y ai_reads (huecos a mano y lectura de capturas)
-- las crea solas lib/Manual.php la primera vez que se usan.

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  k VARCHAR(190) NOT NULL,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (k, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
