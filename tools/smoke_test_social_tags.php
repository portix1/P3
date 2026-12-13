<?php
declare(strict_types=1);

use Portix\Configuration\SiteConfiguration;
use Portix\Seo\PageMetadata;
use Portix\Support\Translator;
use Portix\View\Template;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';
require $root . '/includes/class/security.class.php';

function socialCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @return list<string> */
function socialTagNames(string $tags): array
{
    preg_match_all('/<meta (?:property|name)="([^"]+)"/', $tags, $matches);
    return $matches[1];
}

try {
    // Image locale réelle pour la lecture des dimensions.
    $site = sys_get_temp_dir() . '/p3-social-' . bin2hex(random_bytes(6));
    mkdir($site . '/var/uploads/images', 0770, true);
    $png = imagecreatetruecolor(1200, 630);
    imagepng($png, $site . '/var/uploads/images/partage.png');
    file_put_contents($site . '/secret.png', file_get_contents($site . '/var/uploads/images/partage.png'));

    // 1. Page article complète : toutes les balises prévues, sans répéter celles des thèmes.
    $article = new PageMetadata('Univers <Guitare>', 'Description.', 'https://www.example.test', 'Marc', 'Univers', '', 'var/uploads/images/partage.png', '@monsite', 'fr', $site);
    $article->define('Un "article" & plus', 'Résumé.', 'un-article.html', 'article', '2026-12-01 10:00:00', '2026-12-02 11:30:00', 'Marc Dupont', 'var/uploads/images/partage.png', 'Article', 'Le manche en érable', 'https://www.example.test/var/uploads/media/demo.mp4');
    $tags = $article->socialTags();
    $names = socialTagNames($tags);
    foreach (['og:locale', 'og:image:secure_url', 'og:image:alt', 'twitter:image:alt', 'og:image:width', 'og:image:height',
        'article:published_time', 'article:modified_time', 'author', 'twitter:site', 'og:video', 'og:video:secure_url', 'og:video:type'] as $expected) {
        socialCheck(in_array($expected, $names, true), "balise manquante : {$expected}");
    }
    foreach (['og:title', 'og:description', 'og:url', 'og:type', 'og:site_name', 'og:image', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image'] as $themeTag) {
        socialCheck(!in_array($themeTag, $names, true), "balise déjà émise par les thèmes, ne doit pas être répétée : {$themeTag}");
    }
    socialCheck(str_contains($tags, '<meta property="og:locale" content="fr_FR" />'), 'og:locale fr_FR');
    socialCheck(str_contains($tags, 'content="1200" />') && str_contains($tags, 'content="630" />'), 'dimensions lues dans le fichier');
    socialCheck(str_contains($tags, '<meta property="og:image:alt" content="Le manche en érable" />'), 'texte alternatif fourni');
    socialCheck(str_contains($tags, 'content="2026-12-01T10:00:00Z"') && str_contains($tags, 'content="2026-12-02T11:30:00Z"'), 'dates ISO 8601 UTC');
    socialCheck(str_contains($tags, '<meta name="twitter:site" content="@monsite" />'), 'compte X');
    socialCheck(str_contains($tags, '<meta property="og:video:type" content="video/mp4" />'), 'type de la vidéo');
    socialCheck(!str_contains($tags, 'og:audio'), 'pas d’audio sans média audio');

    // 2. Échappement : aucun guillemet ni chevron brut dans un attribut.
    $article->define('Titre "piégé" <script>', '', 'x.html', 'article', null, null, 'A"B', 'var/uploads/images/partage.png', 'Article', 'Alt " onerror="x');
    $tags = $article->socialTags();
    socialCheck(!str_contains($tags, 'onerror="x') && str_contains($tags, 'Alt &quot; onerror=&quot;x'), 'texte alternatif échappé');
    socialCheck(!str_contains($tags, '<script>') && str_contains($tags, 'content="A&quot;B"'), 'auteur échappé');

    // 3. Page sans image, sans date, sans compte X, langue inconnue : seulement ce qui est connu.
    $plain = new PageMetadata('Site', 'Description.', 'https://www.example.test', '', '', '', '', '', 'de', $site);
    $plain->define('Accueil', '', '/', 'website');
    socialCheck($plain->socialTags() === '', 'rien à publier sans image, compte, média ni langue connue');
    $plain = new PageMetadata('Site', '', 'https://www.example.test', '', '', '', '', '', 'en', $site);
    $plain->define('Accueil', '', '/', 'website');
    socialCheck($plain->socialTags() === '<meta property="og:locale" content="en_US" />', 'langue anglaise seule');

    // 4. Image non lisible ou hors du dossier var/ : pas de dimensions, jamais d'erreur.
    foreach (['secret.png', 'var/uploads/images/../../secret.png', 'var/uploads/images/absent.png', 'https://autre.example/image.png', 'var/uploads/images/partage.png.php'] as $unsafe) {
        $meta = new PageMetadata('Site', '', 'https://www.example.test', '', '', '', '', '', 'fr', $site);
        $meta->define('Page', '', 'page.html', 'website', null, null, '', $unsafe);
        socialCheck(!str_contains($meta->socialTags(), 'og:image:width'), "dimensions refusées pour : {$unsafe}");
    }
    $absolute = new PageMetadata('Site', '', 'https://www.example.test', '', '', '', '', '', 'fr', $site);
    $absolute->define('Page', '', 'page.html', 'website', null, null, '', 'https://www.example.test/var/uploads/images/partage.png?v=3');
    socialCheck(str_contains($absolute->socialTags(), 'og:image:width'), 'adresse absolue du site : dimensions lues');

    // 5. Média de partage : audio accepté, extensions et schémas dangereux refusés.
    $mediaCases = [
        'var/uploads/media/son.mp3' => ['og:audio', 'audio/mpeg'],
        'https://cdn.example.test/clip.webm' => ['og:video', 'video/webm'],
        'https://cdn.example.test/podcast.m4a' => ['og:audio', 'audio/mp4'],
    ];
    foreach ($mediaCases as $media => [$property, $mime]) {
        $meta = new PageMetadata('Site', '', 'https://www.example.test');
        $meta->define('Page', '', 'page.html', 'article', null, null, '', '', 'Article', '', $media);
        $out = $meta->socialTags();
        socialCheck(str_contains($out, '<meta property="' . $property . '" content="'), "média accepté : {$media}");
        socialCheck(str_contains($out, 'content="' . $mime . '"'), "type MIME : {$media}");
    }
    foreach (['javascript:alert(1).mp4', 'data:video/mp4;base64,AAAA', '//cdn.example.test/clip.mp4', 'https://cdn.example.test/page.html',
        'https://cdn.example.test/clip.mp4 onload=1', 'ftp://cdn.example.test/clip.mp4', 'clip.exe'] as $badMedia) {
        $meta = new PageMetadata('Site', '', 'https://www.example.test');
        $meta->define('Page', '', 'page.html', 'article', null, null, '', '', 'Article', '', $badMedia);
        socialCheck(!str_contains($meta->socialTags(), 'og:video') && !str_contains($meta->socialTags(), 'og:audio'), "média refusé : {$badMedia}");
    }
    $httpSite = new PageMetadata('Site', '', 'http://localhost/P3');
    $httpSite->define('Page', '', 'page.html', 'article', null, null, '', '', 'Article', '', 'var/uploads/media/clip.mp4');
    socialCheck(str_contains($httpSite->socialTags(), 'og:video" content="http://localhost/P3/var/uploads/media/clip.mp4"')
        && !str_contains($httpSite->socialTags(), 'secure_url'), 'site en HTTP : pas de secure_url');

    // 6. Compte X invalide ignoré par le moteur.
    foreach (['mon site', 'trop_long_pour_un_compte_x', '<b>'] as $badAccount) {
        $meta = new PageMetadata('Site', '', 'https://www.example.test', '', '', '', '', $badAccount);
        $meta->define('Page', '', 'page.html');
        socialCheck(!str_contains($meta->socialTags(), 'twitter:site'), "compte X refusé : {$badAccount}");
    }

    // 7. Tous les thèmes livrés ajoutent la ligne, une seule fois, après les balises X.
    $themes = glob($root . '/var/templates/*/index.tpl') ?: [];
    socialCheck(count($themes) >= 15, 'thèmes livrés trouvés');
    foreach ($themes as $theme) {
        $html = (string) file_get_contents($theme);
        socialCheck(substr_count($html, '{{ meta_social_extra }}') === 1, 'ligne meta_social_extra dans ' . basename(dirname($theme)));
        socialCheck(strpos($html, 'twitter:image') < strpos($html, 'meta_social_extra'), 'ordre des balises dans ' . basename(dirname($theme)));
    }

    // 8. Réglage « Compte X du site » dans Configuration : enregistrement, arobase retirée, refus d'une valeur invalide.
    $tmp = sys_get_temp_dir() . '/p3-social-config-' . bin2hex(random_bytes(6));
    mkdir($tmp . '/var/sys', 0770, true);
    $configuration = SiteConfiguration::load($tmp);
    $configuration->update(['title' => 'Test', 'site_url' => 'https://example.test', 'defaultpage' => 'news']);
    $_LANG = [];
    require $root . '/var/lang/fr.php';
    $translator = new Translator($_LANG);
    require_once $root . '/tools/fixtures/pending_harness.php';
    [$database, $user] = p3PendingHarness('');
    $_SESSION['csrf_token'] = 'social-test-token';
    $basePost = ['langage' => 'fr', 'templ' => 'modern', 'defpage' => 'news.html', 'conftitle' => 'Test', 'site_url' => 'https://example.test',
        'site_description' => 'Description.', 'csrf_token' => 'social-test-token', 'ux_section' => 'seo'];
    foreach (['valid' => '@monsite', 'invalid' => 'mon site!', 'clear' => ''] as $case => $account) {
        $CONFIG = $configuration->all();
        $argument = ['Admin', 'config', 'seo'];
        $template = new Template($root . '/var/admin/templates/config-seo.tpl');
        foreach ($_LANG as $key => $value) { $template->set($key, $value); }
        $template->set('csrf_token', 'social-test-token');
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = $basePost + ['seo_x_account' => $account];
        $before = file_get_contents($tmp . '/var/sys/config.json');
        require $root . '/includes/config.php';
        p3FlushPending($database, $configuration, $root);
        $saved = SiteConfiguration::load($tmp);
        $html = $template->render();
        socialCheck(str_contains($html, 'name="seo_x_account"'), 'champ « Compte X du site » dans le formulaire');
        if ($case === 'valid') {
            socialCheck($saved->get('seo_x_account') === 'monsite', 'compte enregistré sans arobase');
        } elseif ($case === 'invalid') {
            socialCheck(file_get_contents($tmp . '/var/sys/config.json') === $before, 'valeur invalide : aucune écriture');
            socialCheck(str_contains($html, 'Le compte X doit contenir'), 'message d’erreur explicite');
        } else {
            socialCheck($saved->get('seo_x_account') === '', 'effacement explicite');
        }
    }
    unlink($tmp . '/var/sys/config.json'); rmdir($tmp . '/var/sys'); rmdir($tmp . '/var'); rmdir($tmp);
    unlink($site . '/var/uploads/images/partage.png'); unlink($site . '/secret.png');
    rmdir($site . '/var/uploads/images'); rmdir($site . '/var/uploads'); rmdir($site . '/var'); rmdir($site);

    // Thème ancien (jamais remplacé par une mise à jour) : le bloc est inséré avant </head>.
    $legacy = '<html><head><title>t</title></head><body></body></html>';
    $injected = PageMetadata::withSocialTags($legacy, '{{ title }}', '<meta property="og:locale" content="fr_FR" />');
    socialCheck(substr_count($injected, 'og:locale') === 1 && strpos($injected, 'og:locale') < strpos($injected, '</head>'), 'thème ancien : bloc inséré avant </head>');
    socialCheck(PageMetadata::withSocialTags($legacy, '{{ meta_social_extra }}', '<meta x />') === $legacy, 'thème à jour : pas de doublon');
    socialCheck(PageMetadata::withSocialTags($legacy, 'x', '') === $legacy, 'bloc vide : page inchangée');
    socialCheck(PageMetadata::withSocialTags('<p>sans head</p>', 'x', '<meta x />') === '<p>sans head</p>', 'sans </head> : page inchangée');

    echo "Aperçus de partage : balises complémentaires, échappement, média, thèmes et réglage X : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test aperçus de partage : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}
