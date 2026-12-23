<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\View\Template;

/**
 * Champ image commun du back-office (P3 1.4.2) : tout champ image se tape,
 * s'importe depuis l'ordinateur ou se choisit dans la médiathèque.
 * Contrôle statique des formulaires, rendu d'un réglage de type « image »,
 * chargement du script et textes dans les deux langues.
 */
function imgCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ÉCHEC - ' . $message);
    }
}

$root = dirname(__DIR__);
$status = 1;
try {
    // 1. Chaque champ image connu des formulaires d'administration porte le marqueur.
    $fields = [
        'var/modules/articles/templates/admin-form.tpl' => 'featured_image',
        'var/admin/templates/news-form.tpl' => 'featured_image',
        'var/modules/articles/templates/admin-category-form.tpl' => 'share_image',
        'var/modules/affiliation/templates/product-form.tpl' => 'image_url',
    ];
    foreach ($fields as $file => $name) {
        $source = (string) file_get_contents($root . '/' . $file);
        imgCheck(preg_match('/<input\b[^>]*name="' . preg_quote($name, '/') . '"[^>]*data-p3-image-field/', $source) === 1, "champ $name de $file");
    }
    $home = (string) file_get_contents($root . '/var/modules/home/config.php');
    imgCheck(str_contains($home, "'image_path'") && str_contains($home, 'data-p3-image-field data-p3-image-local="1"'), 'zone de l’accueil : champ image local');
    imgCheck(!str_contains($home, 'data-home-pick') && !str_contains($home, 'name="home_image"'), 'ancien sélecteur de l’accueil retiré');

    // 2. Garde-fou : aucun nouveau champ texte nommé comme une image sans le marqueur.
    $templates = array_merge(
        glob($root . '/var/admin/templates/*.tpl') ?: [],
        glob($root . '/var/modules/*/templates/*.tpl') ?: []
    );
    foreach ($templates as $file) {
        preg_match_all('/<input\b[^>]*>/', (string) file_get_contents($file), $inputs);
        foreach ($inputs[0] as $input) {
            if (preg_match('/type="(?:file|hidden|checkbox|search)"/', $input) === 1) {
                continue;
            }
            if (preg_match('/name="[a-z_]*(?:image|logo|favicon|photo|picture|cover)[a-z_]*"/i', $input) === 1) {
                imgCheck(str_contains($input, 'data-p3-image-field'), 'champ image sans marqueur dans ' . substr($file, strlen($root) + 1) . ' : ' . $input);
            }
        }
    }

    // 3. Réglages de type « image » (moteur et modules) : rendus avec le marqueur.
    $definitions = array_values(array_filter(SettingsCatalog::engineSettings(), static fn ($definition): bool => $definition->type === 'image'));
    imgCheck(count($definitions) >= 2, 'réglages image du moteur (logo, image de partage)');
    $form = new SettingsForm(SettingsForm::texts($root, 'fr'), ['languages' => []]);
    $template = new Template($root . '/var/admin/templates/config-fields.tpl');
    foreach ($form->rows($definitions, [], 'page') as $row) {
        imgCheck(($row['is_image'] ?? '') === '1', 'ligne de réglage image marquée ' . $row['name']);
        $template->addRow('settings_rows', $row);
    }
    $template->set('setting_more', 'En savoir plus');
    $html = $template->render();
    imgCheck(substr_count($html, 'data-p3-image-field') === count($definitions), 'marqueur rendu pour chaque réglage image');
    $plain = array_values(array_filter(SettingsCatalog::engineSettings(), static fn ($definition): bool => $definition->type === 'text'));
    imgCheck(($form->rows(array_slice($plain, 0, 1), [], 'page')[0]['is_image'] ?? 'x') === '', 'un champ texte ordinaire n’est pas un champ image');

    // 4. Décision de Marc (10 décembre 2026) : pas d'images externes ; une valeur déjà enregistrée reste acceptée.
    foreach (['', 'var/uploads/images/a1b2.webp', '/var/uploads/images/logo.png', 'var/templates/modern/assets/x.jpg?v=2'] as $ok) {
        imgCheck(\Portix\Media\LocalImage::isAllowed($ok), "image du site acceptée : $ok");
    }
    foreach (['https://exemple.org/a.webp', 'http://exemple.org/a.png', '//exemple.org/a.png', 'javascript:alert(1)', 'data:image/png;base64,AA', '../secret.png', 'var\\uploads\\a.png', 'var/uploads/doc.pdf'] as $bad) {
        imgCheck(!\Portix\Media\LocalImage::isAllowed($bad), "adresse refusée : $bad");
    }
    imgCheck(\Portix\Media\LocalImage::allowedChange('https://exemple.org/a.webp', 'https://exemple.org/a.webp'), 'valeur extérieure déjà enregistrée conservée');
    $result = $form->validate($definitions, [$definitions[0]->name => 'https://exemple.org/logo.png'], []);
    imgCheck(($result['errors'][$definitions[0]->name] ?? '') === SettingsForm::texts($root, 'fr')['setting_error_image_local'], 'réglage image : nouvelle adresse extérieure refusée');
    $result = $form->validate($definitions, [$definitions[0]->name => 'https://exemple.org/logo.png'], [$definitions[0]->key => 'https://exemple.org/logo.png']);
    imgCheck(!isset($result['errors'][$definitions[0]->name]), 'réglage image : valeur extérieure inchangée acceptée');
    $result = $form->validate($definitions, [$definitions[0]->name => 'var/uploads/images/logo.webp'], []);
    imgCheck(!isset($result['errors'][$definitions[0]->name]), 'réglage image : image du site acceptée');
    foreach (['setting_error_image_local'] as $key) {
        foreach (['fr', 'en'] as $language) {
            imgCheck(trim((string) (SettingsForm::texts($root, $language)[$key] ?? '')) !== '', "texte $key ($language)");
        }
    }
    foreach (['articles' => ['articles_invalid_featured_image'], 'affiliation' => ['affiliation_invalid_image_local']] as $module => $moduleKeys) {
        foreach (['fr', 'en'] as $language) {
            $source = (string) file_get_contents($root . "/var/modules/$module/lang/$language.php");
            foreach ($moduleKeys as $key) {
                imgCheck(str_contains($source, "'$key'"), "texte $key ($module, $language)");
            }
        }
    }
    foreach (['src/Controller/Admin/NewsAdminController.php' => 1, 'var/modules/articles/src/ArticleAdminController.php' => 2, 'var/modules/affiliation/src/AffiliationRepository.php' => 1] as $file => $count) {
        imgCheck(substr_count((string) file_get_contents($root . '/' . $file), 'LocalImage::allowedChange(') === $count, "contrôle serveur dans $file");
    }

    // 5. Script chargé par l'administration, icône et textes dans les deux langues.
    $index = (string) file_get_contents($root . '/var/admin/index.tpl');
    imgCheck(str_contains($index, 'var/admin/image-field.js?v={{ asset_version }}'), 'script chargé');
    imgCheck(strpos($index, 'image-field.js') < strpos($index, 'icons.js'), 'script chargé avant icons.js (icônes des boutons)');
    $script = (string) file_get_contents($root . '/var/admin/image-field.js');
    imgCheck(str_contains($script, "'Admin-media-api.html'") && str_contains($script, "api('upload'") && str_contains($script, "api('list'"), 'API de la médiathèque réutilisée');
    imgCheck(str_contains((string) file_get_contents($root . '/var/admin/icons.js'), "'upload': ["), 'icône « upload »');
    preg_match_all('/\{\{ (image_field_[a-z_]+) \}\}/', $index, $keys);
    imgCheck(count($keys[1]) >= 15, 'textes transmis au script');
    foreach (['fr', 'en'] as $language) {
        $messages = (static function (string $file): array { $_LANG = []; require $file; return $_LANG; })($root . '/var/lang/' . $language . '.php');
        foreach ($keys[1] as $key) {
            imgCheck(isset($messages[$key]) && trim((string) $messages[$key]) !== '', "texte $key ($language)");
        }
    }
    echo "OK - champs image du back-office : adresse, import et médiathèque (" . count($templates) . " gabarits contrôlés)\n";
    $status = 0;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
}
exit($status);
