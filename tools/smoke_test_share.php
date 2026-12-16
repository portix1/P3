<?php
declare(strict_types=1);

use Portix\Seo\PageMetadata;
use Portix\Support\Translator;
use Portix\View\Template;
use PortixModule\Share\ShareLinks;
use PortixModule\Share\ShareSettings;
use PortixModule\Share\SharePage;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';
$moduleDirectory = $root . '/var/modules/share';
foreach (['ShareSettings', 'ShareLinks', 'ShareIcons', 'SharePage'] as $class) {
    require_once $moduleDirectory . '/src/' . $class . '.php';
}

$temporary = [];
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    // 1. Manifeste et crochet déclaré.
    $manifest = Portix\Module\ModuleManifest::fromXml($moduleDirectory . '/desc.xml', 'share');
    $assert(($manifest['public_page_hook'] ?? '') === 'hook.php', 'PublicPageHook non lu dans le manifeste.');
    $assert(is_file($moduleDirectory . '/' . $manifest['public_page_hook']), 'Fichier du crochet absent.');

    // 2. Liens de partage : encodage, Unicode, adresses refusées.
    $url = 'https://exemple.test/articles/guitare-é.html?a=1&b=2';
    $title = 'Titre « é » & <test>';
    foreach (['facebook', 'linkedin', 'x', 'bluesky', 'whatsapp', 'telegram', 'email'] as $network) {
        $href = ShareLinks::href($network, $url, $title);
        $assert(is_string($href) && str_starts_with($href, $network === 'email' ? 'mailto:' : 'https://'), "Lien $network invalide.");
        $assert(!str_contains($href, ' ') && !str_contains($href, '<') && !str_contains($href, '"'), "Lien $network mal encodé.");
        $assert(str_contains($href, rawurlencode($url)) || str_contains($href, rawurlencode('guitare-é')) || $network === 'email'
            || str_contains($href, urlencode($url)), "Adresse absente du lien $network.");
    }
    // 1.1.0 : chaque moyen marque l'adresse partagée (utm_source=<moyen>&utm_medium=social&utm_campaign=partage).
    $canonicalUrl = 'https://www.exemple.test/glossaire-guitare.html';
    $facebook = ShareLinks::href('facebook', $canonicalUrl, 'Glossaire');
    $assert($facebook === 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($canonicalUrl . '?utm_source=facebook&utm_medium=social&utm_campaign=partage'),
        'Lien Facebook : adresse marquée attendue, obtenu ' . $facebook);
    foreach (['facebook', 'linkedin', 'x', 'bluesky', 'whatsapp', 'telegram'] as $network) {
        $marked = ShareLinks::href($network, $canonicalUrl, 'T');
        $assert(str_contains($marked, rawurlencode('utm_source=' . $network . '&utm_medium=social&utm_campaign=partage')), "Marquage utm absent du lien $network.");
    }
    $assert(str_contains(ShareLinks::href('email', $canonicalUrl, 'T'), rawurlencode('utm_source=email&utm_medium=email&utm_campaign=partage')), 'Marquage du courriel.');
    $assert(ShareLinks::taggedUrl('copy', $canonicalUrl . '?a=1#ancre') === $canonicalUrl . '?a=1&utm_source=lien-copie&utm_medium=social&utm_campaign=partage#ancre',
        'Marquage d\'une adresse déjà paramétrée et suivie d\'un fragment.');
    foreach (['', 'javascript:alert(1)', 'ftp://x.test/', 'https://a.test/"x', '/relatif'] as $bad) {
        $assert(!ShareLinks::isShareableUrl($bad), 'Adresse non partageable acceptée : ' . $bad);
    }
    $assert(ShareLinks::isShareableUrl($url), 'Adresse https valide refusée.');

    // 3. Validation des réglages.
    $valid = [
        'types' => ['articles', 'news', 'inconnu'],
        'places' => ['after'],
        'style' => 'menu', 'colors' => 'theme', 'size' => 'medium',
        'network' => ['x' => ['enabled' => '1', 'position' => '1'], 'facebook' => ['enabled' => '1', 'position' => '2'], 'copy' => ['enabled' => '0']],
    ];
    $settings = ShareSettings::fromForm($valid);
    $assert($settings['types'] === ['articles', 'news'], 'Type inconnu non filtré.');
    $assert($settings['networks'] === ['x', 'facebook'], 'Ordre des réseaux incorrect.');
    $assert($settings['place_after'] === true && $settings['place_before'] === false, 'Emplacements incorrects.');
    foreach ([['style', 'zzz'], ['colors', 'zzz'], ['size', 'zzz']] as [$field, $value]) {
        try {
            ShareSettings::fromForm([$field => $value] + $valid);
            $assert(false, "Valeur invalide acceptée pour $field.");
        } catch (InvalidArgumentException $exception) {
            $assert($exception->getMessage() === 'share_error_invalid_choice', 'Mauvais message pour ' . $field);
        }
    }
    try {
        ShareSettings::fromForm(['network' => []] + $valid);
        $assert(false, 'Aucun réseau accepté alors que le module est actif.');
    } catch (InvalidArgumentException $exception) {
        $assert($exception->getMessage() === 'share_error_no_network', 'Mauvais message sans réseau.');
    }

    // 4. Base de test, enregistrement et relecture.
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE share_settings (setting_key TEXT NOT NULL UNIQUE, setting_value TEXT NOT NULL)');
    $store = new ShareSettings($pdo);
    $assert($store->all() === ShareSettings::defaults(), 'Valeurs par défaut non renvoyées sur une base vide.');
    $store->save($settings);
    $store->save($settings);
    $assert($store->all()['networks'] === ['x', 'facebook'], 'Relecture des réglages incorrecte.');
    $assert((int) $pdo->query('SELECT COUNT(*) FROM share_settings')->fetchColumn() === 8, 'UPSERT : lignes dupliquées.');

    // 5. Préparation de la page et rendu.
    $loadLanguage = static function (string $file): array {
        $_LANG = [];
        include $file;
        return $_LANG;
    };
    $fr = $loadLanguage($moduleDirectory . '/lang/fr.php');
    $en = $loadLanguage($moduleDirectory . '/lang/en.php');
    $translator = new Translator($fr);
    $makeMetadata = static function (string $path = 'articles/guitare.html'): PageMetadata {
        $metadata = new PageMetadata('Site test', 'Description', 'https://exemple.test');
        $metadata->define('Guitare', 'Texte', $path, 'article');
        return $metadata;
    };
    $page = sys_get_temp_dir() . '/p3share-' . getmypid() . '-page.tpl';
    $temporary[] = $page;
    file_put_contents($page, "<{% slot heading_actions %}>\n[{% slot content_before %}]\n[{% slot content_after %}]\n");
    $run = static function (array $store, string $route, array $argument, int $status, PageMetadata $metadata, array $vars = []) use ($page, $pdo, $translator, $moduleDirectory): string {
        $template = new Template($page);
        foreach ($vars as $name => $value) {
            $template->set($name, $value);
        }
        SharePage::prepare($template, $metadata, $translator, $pdo, $route, $argument, $moduleDirectory, $status);
        return $template->render();
    };

    $store->save(ShareSettings::fromForm(['places' => ['title']] + $valid));
    $html = $run([], 'articles', ['x', 'page', 'guitare'], 200, $makeMetadata());
    $assert(str_contains($html, 'data-p3-share'), 'Boutons absents sur un article publié.');
    $assert(str_contains($html, 'https://x.com/intent/tweet') && str_contains($html, 'sharer.php'), 'Réseaux attendus absents.');
    $assert(!str_contains($html, 'wa.me') && !str_contains($html, 't.me'), 'Réseau désactivé affiché.');
    $assert(str_contains($html, 'rel="noopener noreferrer"'), 'rel noopener manquant.');
    $assert(substr_count($html, 'share.js') === 1, 'Script chargé plusieurs fois ou jamais.');
    $assert(preg_match('/<.*p3-share-inline.*>/s', $html) === 1 && preg_match('/\[\s*\]\n\[\s*\]/', $html) === 1, 'Par défaut : bouton à côté du titre, avant/après vides.');
    $assert(substr_count($html, 'data-p3-share ') === 1, 'Un seul bloc attendu par défaut.');

    $none = [
        'liste articles' => ['articles', ['x', 'list'], 200, $makeMetadata(), []],
        'erreur 404' => ['articles', ['x', 'page', 'a'], 404, $makeMetadata(), []],
        'aperçu' => ['articles', ['x', 'page', 'a'], 200, $makeMetadata(), ['content_preview' => '1']],
        'noindex' => ['articles', ['x', 'page', 'a'], 200, (static function () use ($makeMetadata) { $m = $makeMetadata(); $m->noIndex(); return $m; })(), []],
        'sans canonique' => ['articles', ['x', 'page', 'a'], 200, $makeMetadata(''), []],
        'autre module' => ['contact', ['x', 'page', 'a'], 200, $makeMetadata(), []],
    ];
    foreach ($none as $label => [$route, $argument, $status, $metadata, $vars]) {
        $assert(!str_contains($run([], $route, $argument, $status, $metadata, $vars), 'data-p3-share'), "Boutons affichés à tort : $label.");
    }

    // 6. Type désactivé, deux emplacements et deux modules sur le même emplacement.
    $store->save(ShareSettings::fromForm(['types' => ['news'], 'places' => ['title', 'before', 'after']] + $valid));
    $assert(!str_contains($run([], 'articles', ['x', 'page', 'a'], 200, $makeMetadata()), 'data-p3-share'), 'Type désactivé affiché.');
    $both = $run([], 'news', ['x', 'slug', 'a'], 200, $makeMetadata('news/a.html'));
    $assert(substr_count($both, 'data-p3-share ') === 3, 'Trois emplacements attendus (titre, avant, après).');
    $assert(substr_count($both, 'share.js') === 1, 'Script chargé plusieurs fois avec trois emplacements.');

    $other = sys_get_temp_dir() . '/p3share-' . getmypid() . '-other.tpl';
    $temporary[] = $other;
    file_put_contents($other, 'AUTRE-MODULE');
    $template = new Template($page);
    $template->addSlot('content_after', $other);
    SharePage::prepare($template, $makeMetadata('news/a.html'), $translator, $pdo, 'news', ['x', 'slug', 'a'], $moduleDirectory, 200);
    $output = $template->render();
    $assert(str_contains($output, 'AUTRE-MODULE') && str_contains($output, 'data-p3-share'), 'Deux modules sur un même emplacement : un a disparu.');

    // 7. Échappement du titre dans le rendu.
    $metadata = new PageMetadata('Site', 'D', 'https://exemple.test');
    $metadata->define('Titre "><script>alert(1)</script>', 'Texte', 'news/b.html', 'article');
    $output = $run([], 'news', ['x', 'slug', 'b'], 200, $metadata);
    $assert(!str_contains($output, '<script>alert(1)'), 'Titre non échappé dans le rendu.');
    $store->save(ShareSettings::fromForm(['places' => ['after']] + $valid));
    $assert(!str_contains($run([], 'news', ['x', 'slug', 'b'], 200, $metadata), 'p3-share-inline'), 'Bloc compact affiché alors que l\'emplacement titre est décoché.');
    try {
        ShareSettings::fromForm(['places' => ['title'], 'network' => []] + $valid);
        $assert(false, 'Emplacement titre sans réseau accepté.');
    } catch (InvalidArgumentException) {
    }

    // 8. Fichiers français et anglais cohérents.
    $assert(array_diff(array_keys($fr), array_keys($en)) === [] && array_diff(array_keys($en), array_keys($fr)) === [], 'Clés de langue différentes entre fr et en : ' . implode(', ', array_merge(array_diff(array_keys($fr), array_keys($en)), array_diff(array_keys($en), array_keys($fr)))));

    echo "Partage social : test réussi.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, 'Échec : ' . $exception->getMessage() . "\n");
    exit(1);
} finally {
    foreach ($temporary as $file) {
        @unlink($file);
    }
}
