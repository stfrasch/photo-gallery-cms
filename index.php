<?php
declare(strict_types=1);
require __DIR__ . '/config.php';
require __DIR__ . '/site_settings.php';
require __DIR__ . '/legal_text.php';

// Load appearance settings first because branding, theme, and images are shared by every view.
$settings = get_site_settings($pdo);
$logoImage = preg_match('/\Alogo-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['logo_image']) ? $settings['logo_image'] : '';
$heroImage = preg_match('/\Ahero-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['hero_image']) ? $settings['hero_image'] : '';
$vitaImage = preg_match('/\Avita-[a-f0-9]{32}\.(?:jpg|png|webp|gif)\z/', $settings['vita_image']) ? $settings['vita_image'] : '';
$showHeroImage = $settings['hero_image_enabled'] === '1';

$pageSlug = $_GET['page'] ?? '';
$galleryId = filter_input(INPUT_GET, 'gallery', FILTER_VALIDATE_INT);
$photos = [];
$gallery = null;
$legalPage = null;
$vitaPage = null;
$galleryNotFound = false;

// Public routes are selected by query parameters: legal page, Vita page, gallery, or story archive.
if (in_array($pageSlug, ['impressum', 'datenschutz'], true)) {
    $statement = $pdo->prepare('SELECT title, body FROM pages WHERE slug = ?');
    $statement->execute([$pageSlug]);
    $legalPage = $statement->fetch();
} elseif ($pageSlug === 'vita' && $settings['vita_enabled'] === '1') {
    $statement = $pdo->query("SELECT title, body FROM pages WHERE slug = 'vita'");
    $vitaPage = $statement->fetch();
} elseif ($galleryId !== false && $galleryId !== null) {
    $statement = $pdo->prepare('SELECT id, title, description FROM galleries WHERE id = ?');
    $statement->execute([$galleryId]);
    $gallery = $statement->fetch();
    $galleryNotFound = !$gallery;

    if ($gallery) {
        $statement = $pdo->prepare('SELECT filename, caption FROM photos WHERE gallery_id = ? ORDER BY id DESC');
        $statement->execute([$galleryId]);
        $photos = $statement->fetchAll();
    }
} else {
    // The archive view includes the newest cover photo and photo count for each gallery.
    $statement = $pdo->query(
        'SELECT g.id, g.title, g.description, g.created_at,
                (SELECT p.filename FROM photos p WHERE p.gallery_id = g.id ORDER BY p.id DESC LIMIT 1) AS cover,
                (SELECT COUNT(*) FROM photos p WHERE p.gallery_id = g.id) AS photo_count
         FROM galleries g ORDER BY g.created_at DESC'
    );
    $galleries = $statement->fetchAll();
}

$pageTitle = $legalPage['title'] ?? ($vitaPage['title'] ?? ($gallery['title'] ?? 'Selected stories'));
if ($galleryNotFound) {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f6f5f1">
  <title><?= h($pageTitle) ?> — <?= h($settings['brand_name']) ?></title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?= $settings['dark_mode'] === '1' ? 'theme-dark' : '' ?>">
  <!-- Shared site header and primary navigation. -->
  <header class="site-header">
    <a class="brand" href="index.php">
      <?php if ($logoImage !== ''): ?>
        <img class="brand-image" src="<?= h('uploads/' . $logoImage) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark"><?= h($settings['brand_mark']) ?></span>
      <?php endif; ?>
      <span><?= h($settings['brand_name']) ?> <small><?= h($settings['brand_subtitle']) ?></small></span>
    </a>
    <nav aria-label="Main navigation">
      <a href="index.php">Stories</a>
      <?php if ($settings['vita_enabled'] === '1'): ?>
        <a href="index.php?page=vita">Vita</a>
      <?php endif; ?>
      <a href="index.php?page=impressum">Impressum</a>
      <a href="index.php?page=datenschutz">Datenschutz</a>
      <?php if ($settings['show_sign_in_link'] === '1'): ?>
        <a class="nav-admin" href="admin.php">Sign in <span aria-hidden="true">↗</span></a>
      <?php endif; ?>
    </nav>
  </header>

  <main>
    <!-- Render exactly one public view based on the route and validated database result. -->
    <?php if ($legalPage): ?>
      <section class="legal-page">
        <p class="eyebrow">INFORMATION</p>
        <h1><?= h($legalPage['title']) ?></h1>
        <div class="legal-copy"><?= render_legal_text($legalPage['body']) ?></div>
      </section>
    <?php elseif (is_array($vitaPage)): ?>
      <section class="legal-page vita-page">
        <p class="eyebrow">ABOUT</p>
        <h1><?= h($vitaPage['title']) ?></h1>
        <div class="vita-layout<?= $vitaImage !== '' ? ' vita-layout-with-image' : '' ?>">
          <?php if ($vitaImage !== ''): ?>
            <img class="vita-image" src="<?= h('uploads/' . $vitaImage) ?>" alt="<?= h($settings['vita_image_alt']) ?>">
          <?php endif; ?>
          <div class="legal-copy"><?= render_legal_text($vitaPage['body']) ?></div>
        </div>
      </section>
    <?php elseif ($galleryNotFound): ?>
      <section class="legal-page"><p class="eyebrow">NOT FOUND</p><h1>Story not found</h1><p class="intro">This gallery is not available.</p><a class="text-link" href="index.php">← Back to all stories</a></section>
    <?php elseif (is_array($gallery)): ?>
      <section class="gallery-heading">
        <a class="back-link" href="index.php">← All stories</a>
        <p class="eyebrow">A PHOTO STORY</p>
        <h1><?= h($gallery['title']) ?></h1>
        <?php if ($gallery['description'] !== ''): ?>
          <p class="intro"><?= nl2br(h($gallery['description'])) ?></p>
        <?php endif; ?>
      </section>
      <?php if ($photos): ?>
        <section class="photo-grid detail-grid" aria-label="Photos">
          <?php foreach ($photos as $photo): ?>
            <figure class="photo">
              <a class="photo-viewer-trigger" href="<?= h('uploads/' . $photo['filename']) ?>" data-caption="<?= h($photo['caption'] ?: $gallery['title']) ?>" aria-label="Enlarge photo: <?= h($photo['caption'] ?: $gallery['title']) ?>">
                <img src="<?= h('uploads/' . $photo['filename']) ?>" alt="<?= h($photo['caption'] ?: $gallery['title']) ?>" loading="lazy">
              </a>
              <?php if ($photo['caption'] !== ''): ?><figcaption><?= h($photo['caption']) ?></figcaption><?php endif; ?>
            </figure>
          <?php endforeach; ?>
        </section>
        <dialog class="photo-viewer" aria-label="Enlarged photo">
          <button class="photo-viewer-close" type="button" aria-label="Close enlarged photo">×</button>
          <img class="photo-viewer-image" alt="">
          <p class="photo-viewer-caption"></p>
        </dialog>
        <script src="assets/gallery.js" defer></script>
      <?php else: ?>
        <p class="empty-state">This story is waiting for its first photographs.</p>
      <?php endif; ?>
    <?php elseif ($pageSlug !== ''): ?>
      <section class="legal-page"><p class="eyebrow">INFORMATION</p><h1>Page not found</h1><p class="intro">This page is not available.</p></section>
    <?php else: ?>
      <section class="hero<?= $showHeroImage ? '' : ' hero-no-image' ?>">
        <div class="hero-copy">
          <p class="eyebrow"><?= h($settings['hero_eyebrow']) ?></p>
          <h1><?= nl2br(h($settings['hero_title'])) ?></h1>
          <p class="intro"><?= nl2br(h($settings['hero_intro'])) ?></p>
          <a class="text-link" href="#stories"><?= h($settings['hero_cta']) ?> <span aria-hidden="true">↓</span></a>
        </div>
        <?php if ($showHeroImage): ?>
          <div class="hero-image<?= $heroImage !== '' ? ' hero-image-custom' : '' ?>"<?= $heroImage === '' ? ' role="img" aria-label="' . h($settings['hero_image_alt']) . '"' : '' ?>>
            <?php if ($heroImage !== ''): ?>
              <img class="hero-image-photo" src="<?= h('uploads/' . $heroImage) ?>" alt="<?= h($settings['hero_image_alt']) ?>">
            <?php else: ?>
              <span class="hero-caption"><?= h($settings['hero_caption']) ?></span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
        <span class="hero-index">01 / COLLECTION</span>
      </section>

      <section class="stories-section" id="stories">
        <div class="section-heading">
          <div><p class="eyebrow">BROWSE THE ARCHIVE</p><h2>Recent stories</h2></div>
          <span class="section-note"><?= count($galleries) ?> <?= count($galleries) === 1 ? 'collection' : 'collections' ?></span>
        </div>
        <?php if ($galleries): ?>
          <div class="story-grid">
            <?php foreach ($galleries as $item): ?>
              <a class="story-card" href="index.php?gallery=<?= (int) $item['id'] ?>">
                <div class="story-image">
                  <?php if ($item['cover']): ?>
                    <img src="<?= h('uploads/' . $item['cover']) ?>" alt="" loading="lazy">
                  <?php else: ?>
                    <span class="no-cover">A new story<br>begins here</span>
                  <?php endif; ?>
                  <span class="photo-count"><?= (int) $item['photo_count'] ?> PHOTOS</span>
                </div>
                <div class="story-meta"><h3><?= h($item['title']) ?></h3><span aria-hidden="true">↗</span></div>
                <?php if ($item['description'] !== ''): ?><p><?= h($item['description']) ?></p><?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div class="empty-state">The collection is taking shape. Please come back soon.</div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
  </main>

  <footer class="site-footer">
    <a class="brand" href="index.php">
      <?php if ($logoImage !== ''): ?>
        <img class="brand-image" src="<?= h('uploads/' . $logoImage) ?>" alt="">
      <?php else: ?>
        <span class="brand-mark"><?= h($settings['brand_mark']) ?></span>
      <?php endif; ?>
      <span><?= h($settings['brand_name']) ?> <small><?= h($settings['brand_subtitle']) ?></small></span>
    </a>
    <p><?= h($settings['footer_text']) ?></p>
    <div>
      <?php if ($settings['vita_enabled'] === '1'): ?><a href="index.php?page=vita">Vita</a><?php endif; ?>
      <a href="index.php?page=impressum">Impressum</a><a href="index.php?page=datenschutz">Datenschutz</a>
    </div>
  </footer>
</body>
</html>
