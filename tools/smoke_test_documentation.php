<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);

try {
    $source = $root . '/src/Installation/default-content.json';
    if (!is_file($source)) {
        throw new RuntimeException('Contenu documentaire initial absent.');
    }

    $content = json_decode(
        (string) file_get_contents($source),
        true,
        512,
        JSON_THROW_ON_ERROR
    );

    $categories = $content['categories'] ?? [];
    $news = $content['news'] ?? [];
    $articles = [];

    foreach (($content['articles'] ?? []) as $article) {
        $slug = (string) ($article['slug'] ?? '');
        if ($slug === '') {
            throw new RuntimeException('Article documentaire sans slug.');
        }
        $articles[$slug] = (string) ($article['body'] ?? '');
    }

    documentationRequires($articles, 'installation', ['Mettre à jour un site existant', 'Configuration → Mises à jour', 'maintenance.lock']);
    documentationRequires($articles, 'administration-de-portix-3', ['Disposition de l’accueil', 'deux ou trois colonnes', 'une seule colonne sur mobile', 'trois lignes de texte']);

    if (count($categories) !== 3) {
        throw new RuntimeException('Le contenu initial doit distribuer 3 catégories.');
    }
    if (count($articles) !== 10) {
        throw new RuntimeException('Le contenu initial doit distribuer 10 articles.');
    }
    if (count($news) !== 2) {
        throw new RuntimeException('Le contenu initial doit distribuer 2 actualités.');
    }

    documentationRequires($articles, 'administration-de-portix-3', ['Composer la page d’accueil', 'home.html', 'Résultats de l’accueil', 'hasard pur']);
    documentationRequires($articles, 'guide-du-redacteur-portix-3', ['Demander la publication', 'sortir de l’éditeur']);

    documentationRequires($articles, 'reference-d-un-module', ['MinimumP3', 'AdminNavigation', 'SessionlessPostActions', 'SettingsPanels', 'PublicPageHook', 'HomeSection', 'SearchSource', 'desc.csv', 'structure du site']);
    documentationRequires($articles, 'presentation', [
        '<h2>P3</h2>',
        'PHP 8.2',
        'SQLite',
        'Actualités',
        'Articles',
        'Recherche',
        'Affiliation',
    ]);

    documentationRequires($articles, 'installation', [
        'Installation initiale et documentation',
        'src/Installation/default-content.json',
        'Versions des modules',
        '&lt;Version&gt;',
        'MODULE-VERSION',
        'Intégration continue',
        'PHP 8.2',
        '8.4',
    ]);

    documentationRequires($articles, 'administration-de-portix-3', [
        'Gestion des conversations depuis la liste',
        'Corbeille et conservation',
        '30 jours',
        'deux colonnes',
        'Actualités épinglées',
        'Le module Recherche',
        'L’administration du module Affiliation',
        'Confirmations de suppression en affiliation',
        'Métadonnées propres à l’accueil',
        'Version des modules',
        'Thèmes versionnés et installation ZIP',
        'conflits de personnalisation',
        'restauration refuse',
    ]);

    documentationRequires($articles, 'guide-du-redacteur-portix-3', [
        'palette image et collage en cellule',
        'sans scinder le tableau',
        'Éditeur visuel Snow', 'Images et légendes attachées', 'Déplacer par glisser-déposer',
        'Palette du tableau', 'Ligne horizontale',
        'Coller un tableau dans l’éditeur',
        'Aperçu',
    ]);

    documentationRequires($articles, 'guide-du-redacteur-portix-3', [
        'Insérer une vidéo',
        'YouTube Shorts',
        'Vimeo',
        'Dailymotion',
        'youtube-nocookie.com',
    ]);

    documentationRequires($articles, 'portix-3-structure-et-fonctionnement', [
        'src/', 'var/modules/', 'var/templates/', 'php -S', 'routeur.php', 'validate_release.php', 'mot de passe',
    ]);

    documentationRequires($articles, 'developper-un-module', [
        '&lt;Version&gt;1.0.0&lt;/Version&gt;',
        'MODULE-VERSION',
        'requirePostWithCsrf',
        'requireRole',
        'check_module.php',
    ]);

    documentationRequires($articles, 'creer-un-theme', ['theme.json', 'validate_theme.php', 'Essayer sur mon site', 'main-content']);

    documentationRequires($articles, 'diagnostics-de-portix-3', [
        'Configuration → Entretenir le site → Voir la santé du site',
        'Tests rapides',
        'Suite de tests complète',
        'Copier le rapport',
        'CI PHP 8.2–8.5',
    ]);

    documentationRequires($articles, 'developper-un-module-avec-l-aide-d-une-ia', [
        'docs/contrat-modules.md', 'requirePostWithCsrf', 'check_module.php', 'Relire',
    ]);

    // Un fichier du dépôt ou une page cités par un guide pour développeurs doivent exister.
    foreach (['portix-3-structure-et-fonctionnement', 'developper-un-module', 'reference-d-un-module', 'creer-un-theme', 'developper-un-module-avec-l-aide-d-une-ia'] as $slug) {
        preg_match_all('~href="([a-z0-9-]+)\\.html"~', $articles[$slug], $pages);
        foreach ($pages[1] as $page) {
            if (!isset($articles[$page])) {
                throw new RuntimeException('Guide ' . $slug . ' : page absente, ' . $page);
            }
        }
        preg_match_all('~<code>((?:docs|src|var/modules|var/admin|tools)/[a-zA-Z0-9_./-]+)</code>|/(?:blob|tree)/main/((?:docs|src|var|tools)/[a-zA-Z0-9_./-]+)~', $articles[$slug], $files);
        foreach (array_filter(array_merge($files[1], $files[2])) as $file) {
            if (!str_starts_with($file, 'var/modules/faq') && !file_exists($root . '/' . $file)) {
                throw new RuntimeException('Guide ' . $slug . ' : fichier absent, ' . $file);
            }
        }
        preg_match_all('~php (tools/[a-z_]+\\.php)~', $articles[$slug], $commands);
        foreach ($commands[1] as $command) {
            if (!is_file($root . '/' . $command)) {
                throw new RuntimeException('Guide ' . $slug . ' : commande absente, ' . $command);
            }
        }
    }

    echo "Documentation en BDD / contenu initial : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test documentation : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}

/**
 * @param array<string,string> $articles
 * @param list<string> $markers
 */
function documentationRequires(array $articles, string $slug, array $markers): void
{
    if (!isset($articles[$slug])) {
        throw new RuntimeException('Guide absent : ' . $slug);
    }
    foreach ($markers as $marker) {
        if (!str_contains($articles[$slug], $marker)) {
            throw new RuntimeException('Guide ' . $slug . ' incomplet : ' . $marker);
        }
    }
}
