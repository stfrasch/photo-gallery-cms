<?php
declare(strict_types=1);

function get_site_settings(PDO $pdo): array
{
    // Stored values override these defaults for branding and public-page appearance.
    $settings = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_KEY_PAIR);

    return $settings + [
        'brand_mark' => 'A',
        'brand_name' => 'ATELIER',
        'brand_subtitle' => 'PHOTOGRAPHY',
        'show_sign_in_link' => '1',
        'logo_image' => '',
        'hero_eyebrow' => 'A COLLECTION OF MOMENTS',
        'hero_title' => "Stories told\nin light.",
        'hero_intro' => 'Photographs, places and the little details worth remembering.',
        'hero_cta' => 'Explore the collection',
        'hero_caption' => 'COLLECTED IN THE MOMENT — EST. 2024',
        'hero_image' => '',
        'hero_image_alt' => 'Abstract warm-toned photographic landscape',
        'hero_image_enabled' => '1',
        'vita_enabled' => '0',
        'vita_image' => '',
        'vita_image_alt' => '',
        'footer_text' => 'Made of moments, kept in light.',
        'dark_mode' => '0',
    ];
}

function save_site_settings(PDO $pdo, array $settings): void
{
    // Use upserts so one or many setting keys can be saved by the same helper.
    $statement = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );

    $pdo->beginTransaction();
    try {
        foreach ($settings as $key => $value) {
            $statement->execute([$key, $value]);
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
