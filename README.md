# Atelier — photo gallery CMS

A small, self-hosted PHP and MySQL photo gallery with a Koken-inspired, image-first layout. The public site includes gallery collections, an optional Vita page, and Impressum/Datenschutz pages; the private studio lets you create, edit, and delete galleries, upload and delete photos, change the administrator password, edit page content, and configure the landing page and site appearance. Gallery management stays open after saving its details or deleting a photo. Click a gallery photo to view it enlarged.

## Requirements

- PHP 8.1+ with PDO MySQL, Fileinfo, and mbstring extensions
- MySQL 5.7+ or MariaDB 10.3+
- A web server configured to serve this folder, with write access to `uploads/`

## Setup

1. Create a database and tables by importing `schema.sql`:

   ```sh
   mysql -u root -p < schema.sql
   ```

   After updating an existing installation, run this script again to add new tables and default settings. Its `IF NOT EXISTS` and `INSERT IGNORE` statements preserve existing data and custom settings.

2. Set database connection environment variables for PHP:

   ```text
   DB_HOST=127.0.0.1
   DB_NAME=atelier_gallery
   DB_USER=your_database_user
   DB_PASSWORD=your_database_password
   ```

   The defaults are `127.0.0.1`, `atelier_gallery`, `root`, and an empty password. Change these for any public installation.

3. Ensure `uploads/` is writable by the PHP/web-server user. The included `.htaccess` prevents uploaded scripts from being served as executable PHP when using Apache.

   Configure PHP to allow the app's upload limits (for example `upload_max_filesize=12M`, `post_max_size=250M`, and `max_file_uploads=20`). PHP's defaults are often lower than the app-level limits.

4. Open `admin.php`. On first visit, create the initial administrator account with a password of at least 12 characters. The account-creation form is only available while the users table is empty. Sign in afterward to manage galleries and photos, change the administrator password, update landing page content and images, branding, dark mode, and page content. The **Vita page** panel lets you write a biography, upload an optional picture, and show or hide the Vita link between Stories and Impressum. Deleting a gallery permanently removes its photos and uploaded image files. Administrator sessions expire after five minutes without a request. The **Landing page & appearance** panel controls the hero copy and picture, logo and brand text, footer message, public Sign in link, and site-wide dark mode. It can hide the hero picture completely; uploaded pictures display without the illustrated overlay.

5. Add your actual Impressum and Datenschutzerklärung content in the dashboard before publishing. Add links with Markdown syntax, for example `[Privacy policy](https://example.com/privacy)`; only `http`, `https`, and `mailto` links are made clickable, and HTML is escaped. The starter text is a reminder, not legal advice.

For local development, PHP's built-in server can be used from this directory:

```sh
php -S 127.0.0.1:8000
```

The database must be available and configured before opening the site. Uploads are limited to 20 images per request and 12 MB per image; supported formats are JPEG, PNG, WebP, and GIF.
