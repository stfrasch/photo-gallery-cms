<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
require __DIR__ . '/site_settings.php';

// Separate status state from validation errors so both POST and GET renders can reuse it.
$error = '';
$notice = '';
$openGalleryId = null;
if (!empty($_SESSION['session_expired']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    redirect('admin.php');
}
if (!empty($_SESSION['session_expired'])) {
    $notice = 'You have been signed out after five minutes of inactivity.';
    unset($_SESSION['session_expired']);
}
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$settings = get_site_settings($pdo);

// All dashboard mutations use the same POST dispatcher. CSRF verification happens
// before any action is processed, and is_admin() gates administrator-only actions.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // First-run setup and normal sign-in share the login form, but use separate actions.
    if ($action === 'setup' && $adminCount === 0) {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (mb_strlen($username) < 3 || strlen($password) < 12) {
            $error = 'Choose a username of at least 3 characters and a password of at least 12 characters.';
        } else {
            $statement = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
            $statement->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $pdo->lastInsertId();
            $_SESSION['admin_name'] = $username;
            $_SESSION['last_activity'] = time();
            unset($_SESSION['session_expired']);
            redirect('admin.php');
        }
    } elseif ($action === 'login' && $adminCount > 0) {
        $statement = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = ?');
        $statement->execute([trim((string) ($_POST['username'] ?? ''))]);
        $user = $statement->fetch();
        if ($user && password_verify((string) ($_POST['password'] ?? ''), $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $user['id'];
            $_SESSION['admin_name'] = $user['username'];
            $_SESSION['last_activity'] = time();
            unset($_SESSION['session_expired']);
            redirect('admin.php');
        }
        $error = 'That username and password combination was not recognized.';
    } elseif ($action === 'logout' && is_admin()) {
        $_SESSION = [];
        session_regenerate_id(true);
        redirect('admin.php');

    // Gallery CRUD: create, update, and delete collections owned by the administrator.
    } elseif (is_admin() && $action === 'create_gallery') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        if ($title === '' || mb_strlen($title) > 160) {
            $error = 'A gallery title is required (maximum 160 characters).';
        } else {
            $statement = $pdo->prepare('INSERT INTO galleries (title, description) VALUES (?, ?)');
            $statement->execute([$title, $description]);
            $notice = 'Gallery created. You can upload its first photographs now.';
        }
    } elseif (is_admin() && $action === 'save_gallery') {
        $galleryId = filter_var($_POST['gallery_id'] ?? null, FILTER_VALIDATE_INT);
        $titleValue = $_POST['title'] ?? '';
        $descriptionValue = $_POST['description'] ?? '';
        if ($galleryId !== false && $galleryId !== null && $galleryId > 0) {
            $openGalleryId = $galleryId;
        }
        if ($galleryId === false || $galleryId === null || $galleryId < 1) {
            $error = 'Choose a valid gallery to update.';
        } elseif (!is_string($titleValue) || !is_string($descriptionValue)) {
            $error = 'Enter a valid gallery title and description.';
        } else {
            $title = trim($titleValue);
            $description = trim($descriptionValue);
            if ($title === '' || mb_strlen($title) > 160) {
                $error = 'A gallery title is required (maximum 160 characters).';
            } else {
                $statement = $pdo->prepare('UPDATE galleries SET title = ?, description = ? WHERE id = ?');
                $statement->execute([$title, $description, $galleryId]);
                if ($statement->rowCount() === 0) {
                    $statement = $pdo->prepare('SELECT id FROM galleries WHERE id = ?');
                    $statement->execute([$galleryId]);
                    if ($statement->fetchColumn() === false) {
                        $error = 'That gallery could not be found.';
                    }
                }
                if ($error === '') {
                    $notice = 'Gallery saved.';
                }
            }
        }
    } elseif (is_admin() && $action === 'delete_gallery') {
        $galleryId = filter_var($_POST['gallery_id'] ?? null, FILTER_VALIDATE_INT);
        if ($galleryId === false || $galleryId === null || $galleryId < 1) {
            $error = 'Choose a valid gallery to delete.';
        } else {
            // Delete the database row and then remove orphaned files. The transaction
            // prevents a gallery or photo record from disappearing halfway through.
            $pdo->beginTransaction();
            try {
                $statement = $pdo->prepare('SELECT id FROM galleries WHERE id = ? FOR UPDATE');
                $statement->execute([$galleryId]);
                $galleryExists = $statement->fetchColumn();

                if ($galleryExists === false) {
                    $pdo->rollBack();
                    $error = 'That gallery could not be found.';
                } else {
                    $statement = $pdo->prepare('SELECT filename FROM photos WHERE gallery_id = ?');
                    $statement->execute([$galleryId]);
                    $filenames = $statement->fetchAll(PDO::FETCH_COLUMN);

                    $invalidFilename = false;
                    foreach ($filenames as $filename) {
                        if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $filename)) {
                            $invalidFilename = true;
                            break;
                        }
                    }

                    if ($invalidFilename) {
                        $pdo->rollBack();
                        $error = 'The gallery contains an invalid image filename and could not be deleted.';
                    } else {
                        $statement = $pdo->prepare('DELETE FROM galleries WHERE id = ?');
                        $statement->execute([$galleryId]);
                        $pdo->commit();

                        // A filename can be shared only while cleaning up the same gallery;
                        // each unique file is deleted only if no photo row references it.
                        $deleteFile = $pdo->prepare('SELECT COUNT(*) FROM photos WHERE filename = ?');
                        $failedFiles = [];
                        foreach (array_unique($filenames) as $filename) {
                            $deleteFile->execute([$filename]);
                            $filePath = __DIR__ . '/uploads/' . $filename;
                            if ((int) $deleteFile->fetchColumn() === 0 && is_file($filePath) && !unlink($filePath)) {
                                $failedFiles[] = $filename;
                            }
                        }

                        if ($failedFiles) {
                            $error = 'The gallery and its photos were deleted, but ' . count($failedFiles) . ' image file(s) could not be removed from uploads/.';
                        } else {
                            $notice = 'Gallery and all its photos deleted.';
                        }
                    }
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
        }
    } elseif (is_admin() && $action === 'upload_photos') {
        // Validate the target gallery and the PHP upload metadata before touching disk.
        $galleryId = filter_input(INPUT_POST, 'gallery_id', FILTER_VALIDATE_INT);
        $statement = $pdo->prepare('SELECT id FROM galleries WHERE id = ?');
        $statement->execute([$galleryId]);
        $galleryExists = $statement->fetchColumn();
        $files = $_FILES['photos'] ?? null;

        if (!$galleryExists || !$files || !is_array($files['name'] ?? null)) {
            $error = 'Choose a gallery and at least one image.';
        } else {
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            $uploadDirectory = __DIR__ . '/uploads';
            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                throw new RuntimeException('The uploads directory could not be created.');
            }

            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $savedFiles = [];
            // Keep database inserts and uploaded files in sync: on any failure,
            // roll back photo rows and remove files already moved into uploads/.
            $pdo->beginTransaction();
            try {
                $insertPhoto = $pdo->prepare('INSERT INTO photos (gallery_id, filename, caption) VALUES (?, ?, ?)');
                $total = count($files['name']);
                if ($total > 20) {
                    throw new RuntimeException('Upload no more than 20 images at a time.');
                }

                for ($i = 0; $i < $total; $i++) {
                    if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($files['error'][$i] !== UPLOAD_ERR_OK || $files['size'][$i] > 12 * 1024 * 1024) {
                        throw new RuntimeException('Each image must be smaller than 12 MB and upload successfully.');
                    }

                    $mimeType = $fileInfo->file($files['tmp_name'][$i]);
                    if (!isset($allowedTypes[$mimeType])) {
                        throw new RuntimeException('Only JPEG, PNG, WebP, and GIF images are supported.');
                    }

                    $filename = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
                    if (!move_uploaded_file($files['tmp_name'][$i], $uploadDirectory . '/' . $filename)) {
                        throw new RuntimeException('An image could not be saved. Check write permissions on uploads/.');
                    }
                    $savedFiles[] = $uploadDirectory . '/' . $filename;
                    $insertPhoto->execute([(int) $galleryId, $filename, '']);
                }
                if (!$savedFiles) {
                    throw new RuntimeException('Choose at least one image to upload.');
                }
                $pdo->commit();
                $notice = count($savedFiles) . ' photograph' . (count($savedFiles) === 1 ? '' : 's') . ' uploaded.';
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                foreach ($savedFiles as $savedFile) {
                    if (is_file($savedFile)) {
                        unlink($savedFile);
                    }
                }
                $error = $exception->getMessage();
            }
        }
    } elseif (is_admin() && $action === 'delete_photo') {
        // Remove one photo record and its file, while keeping the gallery open after saving.
        $galleryId = filter_var($_POST['gallery_id'] ?? null, FILTER_VALIDATE_INT);
        if ($galleryId !== false && $galleryId !== null && $galleryId > 0) {
            $openGalleryId = $galleryId;
        }
        $photoId = filter_var($_POST['photo_id'] ?? null, FILTER_VALIDATE_INT);
        if ($photoId === false || $photoId === null || $photoId < 1) {
            $error = 'Choose a valid photo to delete.';
        } else {
            $statement = $pdo->prepare('SELECT filename FROM photos WHERE id = ?');
            $statement->execute([$photoId]);
            $filename = $statement->fetchColumn();

            if ($filename === false) {
                $error = 'That photo could not be found.';
            } elseif (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $filename)) {
                $error = 'The photo has an invalid filename and could not be deleted.';
            } else {
                $statement = $pdo->prepare('DELETE FROM photos WHERE id = ?');
                $statement->execute([$photoId]);
                $filePath = __DIR__ . '/uploads/' . $filename;
                if (is_file($filePath) && !unlink($filePath)) {
                    $error = 'The photo was removed from the gallery, but its image file could not be deleted from uploads/.';
                } else {
                    $notice = 'Photo deleted.';
                }
            }
        }
    } elseif (is_admin() && $action === 'change_password') {
        // Password changes require the current password and a matching confirmation.
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        if (!is_string($currentPassword) || !is_string($newPassword) || !is_string($confirmPassword)) {
            $error = 'Enter your current password and a valid new password.';
        } elseif (strlen($newPassword) < 12) {
            $error = 'Your new password must be at least 12 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'The new password and confirmation do not match.';
        } else {
            $statement = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
            $statement->execute([(int) $_SESSION['admin_id']]);
            $passwordHash = $statement->fetchColumn();

            if ($passwordHash === false || !password_verify($currentPassword, $passwordHash)) {
                $error = 'Your current password was not recognized.';
            } else {
                $statement = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $statement->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int) $_SESSION['admin_id']]);
                session_regenerate_id(true);
                $_SESSION['last_activity'] = time();
                $notice = 'Your password has been changed.';
            }
        }
    } elseif (is_admin() && $action === 'save_page') {
        // Only the public legal page slugs are accepted by this editor.
        $slug = (string) ($_POST['slug'] ?? '');
        $title = trim((string) ($_POST['title'] ?? ''));
        $body = trim((string) ($_POST['body'] ?? ''));
        if (!in_array($slug, ['impressum', 'datenschutz'], true) || $title === '' || mb_strlen($title) > 100) {
            $error = 'Please provide a valid page title.';
        } else {
            $statement = $pdo->prepare('UPDATE pages SET title = ?, body = ? WHERE slug = ?');
            $statement->execute([$title, $body, $slug]);
            $notice = 'Page saved.';
        }
    } elseif (is_admin() && $action === 'save_vita_page') {
        // Vita page content and visibility live in two different tables, so save both together.
        $titleValue = $_POST['title'] ?? '';
        $bodyValue = $_POST['body'] ?? '';
        $imageAltValue = $_POST['vita_image_alt'] ?? '';
        $enabledValue = $_POST['vita_enabled'] ?? '0';
        if (
            !is_string($titleValue)
            || !is_string($bodyValue)
            || !is_string($imageAltValue)
            || !is_string($enabledValue)
        ) {
            $error = 'Enter valid Vita page content and settings.';
        } else {
            $title = trim($titleValue);
            $body = trim($bodyValue);
            $imageAlt = trim($imageAltValue);
            if ($title === '' || mb_strlen($title) > 100 || mb_strlen($imageAlt) > 200 || !in_array($enabledValue, ['0', '1'], true)) {
                $error = 'Please provide a valid Vita page title, image description, and visibility setting.';
            } else {
                $pdo->beginTransaction();
                try {
                    $statement = $pdo->prepare(
                        'INSERT INTO pages (slug, title, body) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body)'
                    );
                    $statement->execute(['vita', $title, $body]);

                    $statement = $pdo->prepare(
                        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
                         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                    );
                    $statement->execute(['vita_enabled', $enabledValue]);
                    $statement->execute(['vita_image_alt', $imageAlt]);
                    $pdo->commit();
                    $notice = 'Vita page saved.';
                } catch (Throwable $exception) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $exception;
                }
            }
        }
    } elseif (is_admin() && $action === 'save_landing_settings') {
        // Read text fields as strings and normalize checkbox fields to explicit 0/1 values.
        $readText = static function (string $key): string {
            $value = $_POST[$key] ?? '';

            return is_string($value) ? trim($value) : '';
        };
        $values = [
            'brand_mark' => $readText('brand_mark'),
            'brand_name' => $readText('brand_name'),
            'brand_subtitle' => $readText('brand_subtitle'),
            'show_sign_in_link' => ($_POST['show_sign_in_link'] ?? '') === '1' ? '1' : '0',
            'hero_eyebrow' => $readText('hero_eyebrow'),
            'hero_title' => $readText('hero_title'),
            'hero_intro' => $readText('hero_intro'),
            'hero_cta' => $readText('hero_cta'),
            'hero_caption' => $readText('hero_caption'),
            'hero_image_alt' => $readText('hero_image_alt'),
            'hero_image_enabled' => ($_POST['hero_image_enabled'] ?? '') === '1' ? '1' : '0',
            'footer_text' => $readText('footer_text'),
            'dark_mode' => ($_POST['dark_mode'] ?? '') === '1' ? '1' : '0',
        ];
        if (
            mb_strlen($values['brand_mark']) < 1 || mb_strlen($values['brand_mark']) > 4
            || mb_strlen($values['brand_name']) < 2 || mb_strlen($values['brand_name']) > 50
            || mb_strlen($values['brand_subtitle']) > 60
            || mb_strlen($values['hero_eyebrow']) > 80
            || $values['hero_title'] === '' || mb_strlen($values['hero_title']) > 160
            || mb_strlen($values['hero_intro']) > 500
            || $values['hero_cta'] === '' || mb_strlen($values['hero_cta']) > 60
            || mb_strlen($values['hero_caption']) > 120
            || mb_strlen($values['hero_image_alt']) > 200
            || mb_strlen($values['footer_text']) > 160
        ) {
            $error = 'Please check the branding and landing page text lengths.';
        } else {
            save_site_settings($pdo, $values);
            $notice = 'Landing page and appearance settings saved.';
        }
    } elseif (is_admin() && $action === 'upload_site_image') {
        // Map the submitted target name to a validated setting key and filename prefix.
        $targets = [
            'logo' => ['key' => 'logo_image', 'prefix' => 'logo', 'label' => 'Logo'],
            'hero' => ['key' => 'hero_image', 'prefix' => 'hero', 'label' => 'Landing image'],
            'vita' => ['key' => 'vita_image', 'prefix' => 'vita', 'label' => 'Vita picture'],
        ];
        $targetName = $_POST['image_target'] ?? '';
        $target = is_string($targetName) ? ($targets[$targetName] ?? null) : null;
        $file = $_FILES['site_image'] ?? null;

        if (!$target) {
            $error = 'Choose a valid image type to upload.';
        } elseif (
            !is_array($file)
            || !is_string($file['tmp_name'] ?? null)
            || !is_int($file['error'] ?? null)
            || $file['error'] !== UPLOAD_ERR_OK
        ) {
            $error = 'Choose an image and make sure it uploads successfully.';
        } elseif (!is_int($file['size'] ?? null) || $file['size'] < 0 || $file['size'] > 12 * 1024 * 1024) {
            $error = 'The image must be smaller than 12 MB.';
        } else {
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'image/gif' => 'gif',
            ];
            $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            if (!isset($allowedTypes[$mimeType])) {
                $error = 'Only JPEG, PNG, WebP, and GIF images are supported.';
            } else {
                $uploadDirectory = __DIR__ . '/uploads';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('The uploads directory could not be created.');
                }

                $filename = $target['prefix'] . '-' . bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
                $filePath = $uploadDirectory . '/' . $filename;
                if (!move_uploaded_file($file['tmp_name'], $filePath)) {
                    $error = 'The image could not be saved. Check write permissions on uploads/.';
                } else {
                    $previousFilename = $settings[$target['key']];
                    try {
                        save_site_settings($pdo, [$target['key'] => $filename]);
                    } catch (Throwable $exception) {
                        if (is_file($filePath) && !unlink($filePath)) {
                            error_log('Could not remove an unreferenced landing page image after a settings save failed.');
                        }
                        throw $exception;
                    }

                    $pattern = '/\A' . preg_quote($target['prefix'], '/') . '-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/';
                    $previousPath = $uploadDirectory . '/' . $previousFilename;
                    if (
                        preg_match($pattern, $previousFilename)
                        && is_file($previousPath)
                        && !unlink($previousPath)
                    ) {
                        $error = $target['label'] . ' updated, but the previous image could not be removed from uploads/.';
                    } else {
                        $notice = $target['label'] . ' updated.';
                    }
                }
            }
        }
    } elseif (is_admin() && $action === 'remove_site_image') {
        // Remove a configured image from settings and then safely clean up its file.
        $targets = [
            'logo' => ['key' => 'logo_image', 'prefix' => 'logo', 'label' => 'Logo'],
            'hero' => ['key' => 'hero_image', 'prefix' => 'hero', 'label' => 'Landing image'],
            'vita' => ['key' => 'vita_image', 'prefix' => 'vita', 'label' => 'Vita picture'],
        ];
        $targetName = $_POST['image_target'] ?? '';
        $target = is_string($targetName) ? ($targets[$targetName] ?? null) : null;

        if (!$target) {
            $error = 'Choose a valid image to remove.';
        } elseif ($settings[$target['key']] === '') {
            $error = 'There is no custom ' . strtolower($target['label']) . ' to remove.';
        } else {
            $filename = $settings[$target['key']];
            save_site_settings($pdo, [$target['key'] => '']);
            $pattern = '/\A' . preg_quote($target['prefix'], '/') . '-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/';
            $filePath = __DIR__ . '/uploads/' . $filename;
            if (preg_match($pattern, $filename) && is_file($filePath) && !unlink($filePath)) {
                $error = $target['label'] . ' removed from the website, but its file could not be deleted from uploads/.';
            } else {
                $notice = $target['label'] . ' removed.';
            }
        }
    }
}

// Reload settings after POST handling so the rendered page reflects saved changes.
$settings = get_site_settings($pdo);
$galleries = [];
$pages = [];
$vitaPage = ['title' => 'Vita', 'body' => ''];
if (is_admin()) {
    // Build the dashboard data once: gallery/photo counts, grouped photo rows,
    // public legal pages, and the optional Vita page.
    $galleries = $pdo->query(
        'SELECT g.id, g.title, g.description, COUNT(p.id) AS photo_count FROM galleries g
         LEFT JOIN photos p ON p.gallery_id = g.id GROUP BY g.id ORDER BY g.created_at DESC'
    )->fetchAll();
    $photosByGallery = [];
    $photoRows = $pdo->query('SELECT id, gallery_id, filename, caption FROM photos ORDER BY id DESC')->fetchAll();
    foreach ($photoRows as $photo) {
        $photosByGallery[(int) $photo['gallery_id']][] = $photo;
    }
    $pages = $pdo->query("SELECT slug, title, body FROM pages WHERE slug IN ('impressum', 'datenschutz') ORDER BY slug")->fetchAll();
    $statement = $pdo->query("SELECT title, body FROM pages WHERE slug = 'vita'");
    $vitaPage = $statement->fetch() ?: $vitaPage;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $adminCount === 0 ? 'Set up your gallery' : 'Studio dashboard' ?> — <?= h($settings['brand_name']) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="admin-body<?= $settings['dark_mode'] === '1' ? ' theme-dark' : '' ?>">
  <!-- Shared public header; signed-out and signed-in users see the same branding. -->
  <header class="site-header admin-header">
    <a class="brand" href="index.php">
      <?php if (preg_match('/\Alogo-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['logo_image'])): ?>
        <img class="brand-image" src="<?= h('uploads/' . $settings['logo_image']) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark"><?= h($settings['brand_mark']) ?></span>
      <?php endif; ?>
      <span><?= h($settings['brand_name']) ?> <small><?= h($settings['brand_subtitle']) ?></small></span>
    </a>
    <a class="back-link" href="index.php">← View website</a>
  </header>
  <main class="admin-main">
    <?php if ($error !== ''): ?><div class="form-alert" role="alert"><?= h($error) ?></div><?php endif; ?>
    <?php if ($notice !== ''): ?><div class="form-notice" role="status"><?= h($notice) ?></div><?php endif; ?>

    <!-- Non-administrators see only setup/sign-in. is_admin() controls dashboard access. -->
    <?php if (!is_admin()): ?>
      <section class="login-panel">
        <p class="eyebrow"><?= $adminCount === 0 ? 'FIRST TIME HERE?' : 'YOUR PRIVATE STUDIO' ?></p>
        <h1><?= $adminCount === 0 ? 'Create your account.' : 'Welcome back.' ?></h1>
        <p class="intro"><?= $adminCount === 0 ? 'Set a strong password to secure your gallery dashboard.' : 'Sign in to curate your collection.' ?></p>
        <form method="post" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $adminCount === 0 ? 'setup' : 'login' ?>">
          <label>Username<input name="username" required minlength="3" maxlength="80" autocomplete="username"></label>
          <label>Password<input type="password" name="password" required <?= $adminCount === 0 ? 'minlength="12"' : '' ?> autocomplete="<?= $adminCount === 0 ? 'new-password' : 'current-password' ?>"></label>
          <?php if ($adminCount === 0): ?><p class="field-help">Use at least 12 characters. This setup form is disabled after the first account is created.</p><?php endif; ?>
          <button class="button button-dark" type="submit"><?= $adminCount === 0 ? 'Create account' : 'Sign in' ?> <span aria-hidden="true">↗</span></button>
        </form>
      </section>
    <?php else: ?>
      <!-- Signed-in dashboard: collection tools, content editors, account, and appearance. -->
      <section class="dashboard-heading">
        <div><p class="eyebrow">SIGNED IN AS <?= h(strtoupper((string) $_SESSION['admin_name'])) ?></p><h1>Your studio.</h1></div>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="logout">
          <button class="button button-outline" type="submit">Sign out</button>
        </form>
      </section>

      <div class="dashboard-grid">
        <section class="admin-card">
          <p class="eyebrow">01 — COLLECTIONS</p><h2>Create a gallery</h2>
          <form method="post" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="create_gallery">
            <label>Gallery title<input name="title" maxlength="160" placeholder="A summer in Copenhagen" required></label>
            <label>Short description<textarea name="description" rows="3" placeholder="A few words about this collection"></textarea></label>
            <button class="button button-dark" type="submit">Add gallery <span aria-hidden="true">↗</span></button>
          </form>
        </section>

        <section class="admin-card">
          <p class="eyebrow">02 — PHOTOGRAPHS</p><h2>Upload images</h2>
          <?php if ($galleries): ?>
            <form method="post" enctype="multipart/form-data" class="form-stack">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="upload_photos">
              <label>Choose gallery<select name="gallery_id" required>
                <?php foreach ($galleries as $item): ?><option value="<?= (int) $item['id'] ?>"><?= h($item['title']) ?></option><?php endforeach; ?>
              </select></label>
              <label>Choose images<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple required></label>
              <p class="field-help">JPEG, PNG, WebP or GIF · up to 20 files · 12 MB each</p>
              <button class="button button-dark" type="submit">Upload photographs <span aria-hidden="true">↗</span></button>
            </form>
          <?php else: ?><p class="muted-copy">Create a gallery first, then add photographs here.</p><?php endif; ?>
        </section>
      </div>

      <section class="admin-card collection-list">
        <p class="eyebrow">YOUR ARCHIVE</p><h2>All galleries <span class="count-pill"><?= count($galleries) ?></span></h2>
        <?php if ($galleries): ?>
          <?php foreach ($galleries as $item): ?>
            <div class="collection-entry">
              <div class="collection-row">
                <div><strong><?= h($item['title']) ?></strong><span><?= (int) $item['photo_count'] ?> photographs</span></div>
                <div class="collection-actions">
                  <a href="index.php?gallery=<?= (int) $item['id'] ?>">View gallery ↗</a>
                  <form method="post" class="gallery-delete-form" onsubmit="return confirm('Permanently delete this gallery and all its photos? This cannot be undone.');">
                    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_gallery">
                    <input type="hidden" name="gallery_id" value="<?= (int) $item['id'] ?>">
                    <button class="button button-delete" type="submit">Delete gallery</button>
                  </form>
                </div>
              </div>
              <details class="gallery-photo-manager"<?= $openGalleryId === (int) $item['id'] ? ' open' : '' ?>>
                <summary>Manage gallery</summary>
                <form method="post" class="form-stack">
                  <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="save_gallery">
                  <input type="hidden" name="gallery_id" value="<?= (int) $item['id'] ?>">
                  <label>Gallery title<input name="title" value="<?= h($item['title']) ?>" maxlength="160" required></label>
                  <label>Gallery text<textarea name="description" rows="3"><?= h($item['description']) ?></textarea></label>
                  <button class="button button-outline" type="submit">Save gallery</button>
                </form>
                <?php if (!empty($photosByGallery[(int) $item['id']])): ?>
                  <div class="admin-photo-grid">
                    <?php foreach ($photosByGallery[(int) $item['id']] as $photo): ?>
                      <div class="admin-photo">
                        <img src="<?= h('uploads/' . $photo['filename']) ?>" alt="<?= h($photo['caption'] ?: $item['title']) ?>" loading="lazy">
                        <form method="post" onsubmit="return confirm('Delete this photo permanently?');">
                          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                          <input type="hidden" name="action" value="delete_photo">
                          <input type="hidden" name="gallery_id" value="<?= (int) $item['id'] ?>">
                          <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
                          <button class="button button-outline button-delete" type="submit">Delete photo</button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <p class="muted-copy">This gallery has no photos to manage.</p>
                <?php endif; ?>
              </details>
            </div>
          <?php endforeach; ?>
        <?php else: ?><p class="muted-copy">Your first collection is just a moment away.</p><?php endif; ?>
      </section>

      <section class="admin-card legal-editor">
        <p class="eyebrow">03 — YOUR WEBSITE</p><h2>Legal information</h2>
        <p class="muted-copy">Add your own legally required information. These pages are public.</p>
        <p class="field-help">Add links with Markdown syntax, for example [Privacy policy](https://example.com/privacy). Only http, https, and mailto links are clickable.</p>
        <?php foreach ($pages as $page): ?>
          <form method="post" class="form-stack legal-form">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_page">
            <input type="hidden" name="slug" value="<?= h($page['slug']) ?>">
            <label>Page title<input name="title" value="<?= h($page['title']) ?>" maxlength="100" required></label>
            <label>Page content<textarea name="body" rows="8"><?= h($page['body']) ?></textarea></label>
            <button class="button button-outline" type="submit">Save <?= h($page['title']) ?></button>
          </form>
        <?php endforeach; ?>
      </section>

      <section class="admin-card vita-editor">
        <p class="eyebrow">04 — YOUR WEBSITE</p><h2>Vita page</h2>
        <p class="muted-copy">Write your biography and choose whether the Vita link appears in the public navigation.</p>
        <form method="post" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="save_vita_page">
          <label>Page title<input name="title" value="<?= h($vitaPage['title']) ?>" maxlength="100" required></label>
          <label>Page text<textarea name="body" rows="10"><?= h($vitaPage['body']) ?></textarea></label>
          <label>Picture description for screen readers<input name="vita_image_alt" value="<?= h($settings['vita_image_alt']) ?>" maxlength="200"></label>
          <label class="checkbox-label"><input type="checkbox" name="vita_enabled" value="1" <?= $settings['vita_enabled'] === '1' ? 'checked' : '' ?>> Show the Vita link between Stories and Impressum</label>
          <button class="button button-dark" type="submit">Save Vita page</button>
        </form>
        <section class="appearance-image vita-image-editor">
          <h3>Vita picture</h3>
          <?php if (preg_match('/\Avita-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['vita_image'])): ?>
            <img class="appearance-image-preview vita-preview" src="<?= h('uploads/' . $settings['vita_image']) ?>" alt="Current Vita picture">
          <?php else: ?>
            <p class="muted-copy">No Vita picture uploaded.</p>
          <?php endif; ?>
          <form method="post" enctype="multipart/form-data" class="form-stack">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="upload_site_image">
            <input type="hidden" name="image_target" value="vita">
            <label>Upload Vita picture<input type="file" name="site_image" accept="image/jpeg,image/png,image/webp,image/gif" required></label>
            <p class="field-help">JPEG, PNG, WebP or GIF · up to 12 MB</p>
            <button class="button button-outline" type="submit">Upload Vita picture</button>
          </form>
          <?php if ($settings['vita_image'] !== ''): ?>
            <form method="post" class="remove-image-form" onsubmit="return confirm('Remove the Vita picture?');">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="remove_site_image">
              <input type="hidden" name="image_target" value="vita">
              <button class="button button-outline" type="submit">Remove Vita picture</button>
            </form>
          <?php endif; ?>
        </section>
      </section>

      <section class="admin-card account-security">
        <p class="eyebrow">05 — ACCOUNT</p><h2>Change password</h2>
        <p class="muted-copy">Choose a password with at least 12 characters.</p>
        <form method="post" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="change_password">
          <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
          <label>New password<input type="password" name="new_password" minlength="12" autocomplete="new-password" required></label>
          <label>Confirm new password<input type="password" name="confirm_password" minlength="12" autocomplete="new-password" required></label>
          <button class="button button-dark" type="submit">Change password</button>
        </form>
      </section>

      <section class="admin-card site-appearance">
        <p class="eyebrow">06 — YOUR WEBSITE</p><h2>Landing page &amp; appearance</h2>
        <p class="muted-copy">Customize your public branding, landing page copy, images, and color theme.</p>
        <form method="post" class="form-stack">
          <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="save_landing_settings">
          <div class="branding-fields">
            <label>Logo mark<input name="brand_mark" value="<?= h($settings['brand_mark']) ?>" maxlength="4" required></label>
            <label>Brand name<input name="brand_name" value="<?= h($settings['brand_name']) ?>" maxlength="50" required></label>
          </div>
          <label>Brand subtitle<input name="brand_subtitle" value="<?= h($settings['brand_subtitle']) ?>" maxlength="60"></label>
          <label class="checkbox-label"><input type="checkbox" name="show_sign_in_link" value="1" <?= $settings['show_sign_in_link'] === '1' ? 'checked' : '' ?>> Show the Sign in link in the public navigation</label>
          <label>Landing page eyebrow<input name="hero_eyebrow" value="<?= h($settings['hero_eyebrow']) ?>" maxlength="80"></label>
          <label>Landing page headline<textarea name="hero_title" rows="2" maxlength="160" required><?= h($settings['hero_title']) ?></textarea></label>
          <label>Landing page description<textarea name="hero_intro" rows="3" maxlength="500"><?= h($settings['hero_intro']) ?></textarea></label>
          <label>Collection link text<input name="hero_cta" value="<?= h($settings['hero_cta']) ?>" maxlength="60" required></label>
          <label>Image caption<input name="hero_caption" value="<?= h($settings['hero_caption']) ?>" maxlength="120"></label>
          <label>Hero image description for screen readers<input name="hero_image_alt" value="<?= h($settings['hero_image_alt']) ?>" maxlength="200"></label>
          <label class="checkbox-label"><input type="checkbox" name="hero_image_enabled" value="1" <?= $settings['hero_image_enabled'] === '1' ? 'checked' : '' ?>> Show the landing page picture on the right</label>
          <label>Footer message<input name="footer_text" value="<?= h($settings['footer_text']) ?>" maxlength="160"></label>
          <label class="checkbox-label"><input type="checkbox" name="dark_mode" value="1" <?= $settings['dark_mode'] === '1' ? 'checked' : '' ?>> Enable dark mode across the website and studio</label>
          <button class="button button-dark" type="submit">Save appearance settings</button>
        </form>

        <div class="appearance-images">
          <section class="appearance-image">
            <h3>Logo image</h3>
            <?php if (preg_match('/\Alogo-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['logo_image'])): ?>
              <img class="appearance-image-preview logo-preview" src="<?= h('uploads/' . $settings['logo_image']) ?>" alt="Current custom logo">
            <?php else: ?>
              <p class="muted-copy">No custom logo image uploaded. The logo mark and brand text are shown instead.</p>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="form-stack">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="upload_site_image">
              <input type="hidden" name="image_target" value="logo">
              <label>Upload logo<input type="file" name="site_image" accept="image/jpeg,image/png,image/webp,image/gif" required></label>
              <p class="field-help">JPEG, PNG, WebP or GIF · up to 12 MB</p>
              <button class="button button-outline" type="submit">Upload logo</button>
            </form>
            <?php if ($settings['logo_image'] !== ''): ?>
              <form method="post" class="remove-image-form" onsubmit="return confirm('Remove the custom logo image?');">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="remove_site_image">
                <input type="hidden" name="image_target" value="logo">
                <button class="button button-outline" type="submit">Remove logo image</button>
              </form>
            <?php endif; ?>
          </section>
          <section class="appearance-image">
            <h3>Landing page picture</h3>
            <?php if ($settings['hero_image_enabled'] !== '1'): ?><p class="muted-copy">The picture is currently hidden on the public landing page.</p><?php endif; ?>
            <?php if (preg_match('/\Ahero-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['hero_image'])): ?>
              <img class="appearance-image-preview hero-preview" src="<?= h('uploads/' . $settings['hero_image']) ?>" alt="Current landing page image">
            <?php else: ?>
              <p class="muted-copy">No custom landing picture uploaded. The illustrated background is shown instead.</p>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="form-stack">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
              <input type="hidden" name="action" value="upload_site_image">
              <input type="hidden" name="image_target" value="hero">
              <label>Upload landing picture<input type="file" name="site_image" accept="image/jpeg,image/png,image/webp,image/gif" required></label>
              <p class="field-help">JPEG, PNG, WebP or GIF · up to 12 MB</p>
              <button class="button button-outline" type="submit">Upload picture</button>
            </form>
            <?php if ($settings['hero_image'] !== ''): ?>
              <form method="post" class="remove-image-form" onsubmit="return confirm('Remove the landing page picture?');">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="remove_site_image">
                <input type="hidden" name="image_target" value="hero">
                <button class="button button-outline" type="submit">Remove landing picture</button>
              </form>
            <?php endif; ?>
          </section>
        </div>
      </section>
    <?php endif; ?>
  </main>
  <footer class="site-footer admin-footer"><a href="index.php">← Back to <?= h($settings['brand_name']) ?></a><span><?= h($settings['brand_name']) ?> STUDIO</span></footer>
</body>
</html>
