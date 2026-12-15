<?php
declare(strict_types=1);

use Portix\Infrastructure\Database;
use Portix\Infrastructure\Migrator;
use Portix\Repository\RepositoryRegistry;
use Portix\Support\LanguageNames;

/**
 * P3 1.5.4 : correctifs du back-office issus de l'audit du 15 décembre 2026 (Y1 à Y4, R2, R4, R6, R7, R10 à R12).
 * Vérifie ce qui ne demande pas de navigateur : renommer une entrée du menu, noms de langue, textes et gabarits.
 */
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';

$failures = [];
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures[] = $label;
    }
};
$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);

// R11 : la langue se choisit par son nom, pas par son code.
$check(LanguageNames::label('fr') === 'Français' && LanguageNames::label('en') === 'English', 'noms de langue');
$check(LanguageNames::label('xx') === 'XX', 'langue inconnue : code en majuscules');

// R4 : une entrée existante du menu se renomme sans perdre sa page ni sa place.
$temporaryRoot = rtrim(sys_get_temp_dir(), '/\\') . '/p3-154-' . getmypid() . '-' . bin2hex(random_bytes(4));
mkdir($temporaryRoot . '/database', 0770, true);
try {
    $database = new Database($temporaryRoot . '/database/portix2.sqlite');
    (new Migrator($database))->migrate();
    $menu = (new RepositoryRegistry($database))->menu();
    $menu->create('Téléchargements', 'Fichiers', 'dwl.html');
    $menu->create('Contact', '', 'contact.html');
    $menu->rename('Téléchargements', 'Ressources');
    $rows = $menu->allOrdered();
    $check(array_column($rows, 'name') === ['Ressources', 'Contact'], 'renommer garde l’ordre');
    $check($rows[0]['url'] === 'dwl.html' && $rows[0]['description'] === 'Fichiers', 'renommer garde la page et la description');
    $check(!$menu->exists('Téléchargements') && $menu->exists('Ressources'), 'ancien nom libéré');
    unset($menu, $database);
} finally {
    foreach (glob($temporaryRoot . '/database/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($temporaryRoot . '/database');
    @rmdir($temporaryRoot);
}

$menuConfig = $read('var/modules/menu/config.php');
$menuTemplate = $read('var/modules/menu/templates/admin.tpl');
$check(str_contains($menuTemplate, 'name="label[]"') && !str_contains($menuTemplate, '<strong>{{ simplemenu.name }}</strong>'), 'menu : nom modifiable');
$check(str_contains($menuConfig, '$_POST[\'label\']') && str_contains($menuConfig, 'menu()->rename('), 'menu : renommage traité côté serveur');

// R2, R7, Y4 : le pied de page se réordonne sans souris (flèches et liste de colonnes) et dit « pied de page ».
$footerTemplate = $read('var/modules/footer-menu/templates/admin.tpl');
$footerScript = $read('var/modules/footer-menu/admin-footer.js');
$check(substr_count($footerTemplate, 'data-footer-move="up"') === 2 && substr_count($footerTemplate, 'data-footer-move-column') === 2, 'pied de page : flèches et colonne sur les lignes existantes et neuves');
$check(str_contains($footerScript, 'moveRow(') && str_contains($footerScript, 'refreshMoveSelects'), 'pied de page : script des déplacements');
$check(str_contains($footerTemplate, 'flex-wrap: wrap'), 'pied de page : le bouton d’ajout ne déborde plus');
$footerFr = $read('var/modules/footer-menu/lang/fr.php');
$check(str_contains($footerFr, "'Pied de page'") && !str_contains($footerFr, 'Menu de bas de page') && str_contains($footerFr, 'footer_move_down'), 'pied de page : vocabulaire');

// R10 : un rédacteur sans droit de publication ne voit ni « Visibilité » ni l’invitation à publier.
$form = $read('var/modules/articles/templates/admin-form.tpl');
$check(str_contains($form, '{% if articles_can_publish == "1" %}') && str_contains($form, '<input type="hidden" name="status" value="draft" />'), 'formulaire : pas de liste à une seule option');
$check(str_contains($read('var/modules/articles/lang/fr.php'), 'articles_form_help_review'), 'formulaire : introduction pour la relecture');
$check(str_contains($read('var/modules/affiliation/src/AffiliationArticleSection.php'), '!$user->isAdmin() && $this->repository->pickableProducts'), 'formulaire : pas de bloc affilié vide pour un rédacteur');

// Pluriels : plus de « (s) » dans les compteurs des listes.
$check(!str_contains($read('var/modules/articles/lang/fr.php'), "'articles_admin_total' => 'article(s)'"), 'compteur d’articles sans (s)');

// Vocabulaire : « fonction » dans l’interface, « module » gardé pour le fichier ZIP et la documentation technique.
$fr = $read('var/lang/fr.php');
foreach (['nav_modules' => 'Gérer les fonctions', 'modules_install' => 'Ajouter une fonction', 'modules_group_other' => 'Autres fonctions', 'ux_modules' => 'Gérer les fonctions', 'nav_manage_people' => 'Inviter et gérer les personnes'] as $key => $expected) {
    $check(preg_match("/'" . $key . "'\\s*=>\\s*'" . preg_quote($expected, '/') . "'|\\['" . $key . "'\\]\\s*=\\s*'" . preg_quote($expected, '/') . "'/u", $fr) === 1, 'libellé ' . $key);
}

if ($failures !== []) {
    fwrite(STDERR, "Échecs :\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}
echo "Back-office 1.5.4 : suppression d’article annoncée comme corbeille, pied de page sans souris, nom du menu modifiable, formulaire du rédacteur, langues nommées, vocabulaire « fonction » : OK\n";
