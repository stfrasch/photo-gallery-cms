<?php
declare(strict_types=1);
require __DIR__ . '/config.php';

$pageSlug = $_GET['page'] ?? '';
$galleryId = filter_input(INPUT_GET, 'gallery', FILTER_VALIDATE_INT);
$photos = [];
$gallery = null;
$legalPage = null;
$galleryNotFound = false;

if (in_array($pageSlug, ['impressum', 'datenschutz'], true)) {
    $statement = $pdo->prepare('SELECT title, body FROM pages WHERE slug = ?');
    $statement->execute([$pageSlug]);
    $legalPage = $statement->fetch();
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
    $statement = $pdo->query(
        'SELECT g.id, g.title, g.description, g.created_at,
                (SELECT p.filename FROM photos p WHERE p.gallery_id = g.id ORDER BY p.id DESC LIMIT 1) AS cover,
                (SELECT COUNT(*) FROM photos p WHERE p.gallery_id = g.id) AS photo_count
         FROM galleries g ORDER BY g.created_at DESC'
    );
    $galleries = $statement->fetchAll();
}

$pageTitle = $legalPage['title'] ?? ($gallery['title'] ?? 'Selected stories');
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
  <title><?= h($pageTitle) ?> — Atelier</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
  <header class="site-header">
    <a class="brand" href="index.php"><span class="brand-mark">A</span><span>ATELIER <small>PHOTOGRAPHY</small></span></a>
    <nav aria-label="Main navigation">
      <a href="index.php">Stories</a>
      <a href="index.php?page=impressum">Impressum</a>
      <a href="index.php?page=datenschutz">Datenschutz</a>
      <a class="nav-admin" href="admin.php">Sign in <span aria-hidden="true">↗</span></a>
    </nav>
  </header>

  <main>
    <?php if ($legalPage): ?>
      <section class="legal-page">
        <p class="eyebrow">INFORMATION</p>
        <h1><?= h($legalPage['title']) ?></h1>
        <div class="legal-copy"><?= nl2br(h($legalPage['body'])) ?></div>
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
      <section class="hero">
        <div class="hero-copy">
          <p class="eyebrow">A COLLECTION OF MOMENTS</p>
          <h1>Stories told<br>in <em>light.</em></h1>
          <p class="intro">Photographs, places and the little details worth remembering.</p>
          <a class="text-link" href="#stories">Explore the collection <span aria-hidden="true">↓</span></a>
        </div>
        <div class="hero-image" role="img" aria-label="Abstract warm-toned photographic landscape">
          <span class="hero-caption">COLLECTED IN THE MOMENT — EST. 2024</span>
        </div>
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
    <a class="brand" href="index.php"><span class="brand-mark">A</span><span>ATELIER <small>PHOTOGRAPHY</small></span></a>
    <p>Made of moments, kept in light.</p>
    <div><a href="index.php?page=impressum">Impressum</a><a href="index.php?page=datenschutz">Datenschutz</a></div>
  </footer>
</body>
</html>
