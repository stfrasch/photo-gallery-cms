CREATE DATABASE IF NOT EXISTS atelier_gallery
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE atelier_gallery;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS galleries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  gallery_id INT UNSIGNED NOT NULL,
  filename VARCHAR(255) NOT NULL,
  caption VARCHAR(200) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photos_gallery FOREIGN KEY (gallery_id)
    REFERENCES galleries (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pages (
  slug VARCHAR(40) NOT NULL PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  body MEDIUMTEXT NOT NULL
) ENGINE=InnoDB;

INSERT IGNORE INTO pages (slug, title, body) VALUES
  ('impressum', 'Impressum', 'Please add your legally required provider details here before publishing.'),
  ('datenschutz', 'Datenschutzerklärung', 'Please add your privacy information here before publishing.');
