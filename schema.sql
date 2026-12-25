-- Database and character set defaults for international names and page content.
CREATE DATABASE IF NOT EXISTS atelier_gallery
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE atelier_gallery;

-- Administrator accounts and hashed passwords.
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Collections store their public title and introductory text.
CREATE TABLE IF NOT EXISTS galleries (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  description TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Photos belong to one gallery; deleting a gallery cascades to all of its photos.
CREATE TABLE IF NOT EXISTS photos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  gallery_id INT UNSIGNED NOT NULL,
  filename VARCHAR(255) NOT NULL,
  caption VARCHAR(200) NOT NULL DEFAULT '',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photos_gallery FOREIGN KEY (gallery_id)
    REFERENCES galleries (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Editable public text pages are identified by a short slug.
CREATE TABLE IF NOT EXISTS pages (
  slug VARCHAR(40) NOT NULL PRIMARY KEY,
  title VARCHAR(100) NOT NULL,
  body MEDIUMTEXT NOT NULL
) ENGINE=InnoDB;

-- Key/value appearance and navigation settings are stored independently of page content.
CREATE TABLE IF NOT EXISTS site_settings (
  setting_key VARCHAR(60) NOT NULL PRIMARY KEY,
  setting_value MEDIUMTEXT NOT NULL
) ENGINE=InnoDB;

-- Seed public pages only once; existing administrator edits are preserved.
INSERT IGNORE INTO pages (slug, title, body) VALUES
  ('impressum', 'Impressum', 'Please add your legally required provider details here before publishing.'),
  ('datenschutz', 'Datenschutzerklärung', 'Please add your privacy information here before publishing.'),
  ('vita', 'Vita', '');

-- Default branding and landing-page settings keep a fresh installation immediately usable.
INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('brand_mark', 'A'),
  ('brand_name', 'ATELIER'),
  ('brand_subtitle', 'PHOTOGRAPHY'),
  ('show_sign_in_link', '1'),
  ('logo_image', ''),
  ('hero_eyebrow', 'A COLLECTION OF MOMENTS'),
  ('hero_title', 'Stories told
in light.'),
  ('hero_intro', 'Photographs, places and the little details worth remembering.'),
  ('hero_cta', 'Explore the collection'),
  ('hero_caption', 'COLLECTED IN THE MOMENT — EST. 2024'),
  ('hero_image', ''),
  ('hero_image_alt', 'Abstract warm-toned photographic landscape'),
  ('hero_image_enabled', '1'),
  ('vita_enabled', '0'),
  ('vita_image', ''),
  ('vita_image_alt', ''),
  ('footer_text', 'Made of moments, kept in light.'),
  ('dark_mode', '0');
