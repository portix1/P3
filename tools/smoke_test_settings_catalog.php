<?php
declare(strict_types=1);

use Portix\Configuration\SettingDefinition;
use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SiteConfiguration;
use Portix\Support\Translator;
use Portix\View\Template;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);
chdir($root);
require $root . '/bootstrap/autoload.php';
require $root . '/includes/class/security.class.php';

function catalogCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $definitions = SettingsCatalog::engineSettings();

    // 1. Noms de champ et clés de stockage : la correspondance historique de includes/config.php.
    $expectedKeys = [
        'conftitle' => 'title', 'langage' => 'lang', 'defpage' => 'defaultpage', 'templ' => 'template',
        'site_url' => 'site_url', 'site_description' => 'site_description',
        'seo_home_title' => 'seo_home_title', 'seo_home_description' => 'seo_home_description',
        'seo_default_author' => 'seo_default_author', 'seo_publisher_name' => 'seo_publisher_name',
        'seo_publisher_logo' => 'seo_publisher_logo', 'seo_default_image' => 'seo_default_image',
        'seo_x_account' => 'seo_x_account', 'seo_indexnow' => 'seo_indexnow', 'image_zoom' => 'image_zoom', 'site_icon' => 'site_icon', 'mail_sender_name' => 'mail_sender_name', 'mail_sender_email' => 'mail_sender_email',
        'timezone' => 'timezone',
    ];
    $actualKeys = [];
    foreach ($definitions as $definition) {
        $actualKeys[$definition->name] = $definition->key;
    }
    ksort($expectedKeys);
    ksort($actualKeys);
    catalogCheck($actualKeys === $expectedKeys, 'correspondance name ↔ key des réglages du moteur : ' . json_encode($actualKeys));
    catalogCheck(count(array_unique(array_keys($actualKeys))) === count($actualKeys)
        && count(array_unique(array_values($actualKeys))) === count($actualKeys), 'noms et clés uniques');

    // 2. Les valeurs par défaut de la déclaration sont celles de SiteConfiguration, dans les deux sens.
    $tmp = sys_get_temp_dir() . '/p3-catalog-' . bin2hex(random_bytes(6));
    mkdir($tmp . '/var/sys', 0770, true);
    $defaults = SiteConfiguration::load($tmp)->all();
    foreach ($definitions as $definition) {
        catalogCheck(array_key_exists($definition->key, $defaults), 'clé inconnue du moteur : ' . $definition->key);
        catalogCheck($defaults[$definition->key] === $definition->default, 'défaut différent pour ' . $definition->key);
    }
    $undeclared = array_diff(array_keys($defaults), array_values($actualKeys), ['database_file', 'debug', 'seo_indexnow_key']);
    catalogCheck($undeclared === [], 'réglages du moteur sans déclaration : ' . implode(', ', $undeclared));

    // 3. Chaque réglage et chaque panneau a ses textes, en français et en anglais.
    foreach (['fr', 'en'] as $language) {
        $texts = SettingsForm::texts($root, $language);
        foreach ($definitions as $definition) {
            foreach (['label', 'question', 'help', 'teaching'] as $part) {
                catalogCheck(trim((string) ($texts[$definition->textKey($part)] ?? '')) !== '', $language . ' : texte manquant ' . $definition->textKey($part));
            }
            catalogCheck(str_contains((string) $texts[$definition->textKey('teaching')], "\n\n"), $language . ' : texte didactique en paragraphes : ' . $definition->name);
        }
        foreach (SettingsCatalog::engine() as $panel) {
            catalogCheck(trim((string) ($texts[$panel->introKey()] ?? '')) !== '', $language . ' : introduction manquante du panneau ' . $panel->id);
        }
    }
    $frenchTexts = require $root . '/var/lang/settings/fr.php';
    $englishTexts = require $root . '/var/lang/settings/en.php';
    catalogCheck(array_keys($frenchTexts) === array_keys($englishTexts), 'mêmes clés en français et en anglais dans var/lang/settings');
    foreach (glob($root . '/var/lang/*.php') ?: [] as $languageFile) {
        catalogCheck(basename($languageFile, '.php') !== 'settings', 'les textes de réglages ne vont pas dans var/lang/*.php');
    }

    // 4. Un réglage sans traduction retombe sur son nom au lieu de casser la page.
    $bare = SettingDefinition::fromArray(['name' => 'sans_texte', 'type' => 'text']);
    $rows = (new SettingsForm([]))->rows([$bare], []);
    catalogCheck($rows[0]['label'] === 'sans_texte' && $rows[0]['help'] === '' && $rows[0]['has_teaching'] === '', 'repli sur le nom du réglage');

    // 5. Écriture par la page : un POST complet donne exactement ces valeurs dans var/sys/config.json.
    $configuration = SiteConfiguration::load($tmp);
    $configuration->update(['title' => 'Avant', 'site_url' => 'https://avant.test', 'defaultpage' => 'news']);
    $_LANG = [];
    require $root . '/var/lang/fr.php';
    $translator = new Translator($_LANG);
    require_once $root . '/tools/fixtures/pending_harness.php';
    [$database, $user] = p3PendingHarness('');
    $_SESSION['csrf_token'] = 'catalog-token';
    $post = [
        'csrf_token' => 'catalog-token', 'conftitle' => ' Boulangerie Martin ', 'site_url' => 'https://www.martin.test/',
        'site_description' => 'Du pain.', 'langage' => 'fr', 'defpage' => 'https://www.martin.test/presentation.html',
        'seo_home_title' => '<i>Pain</i> au levain', 'seo_home_description' => 'Les horaires.', 'seo_default_author' => 'Léa',
        'seo_publisher_name' => 'SRL Martin', 'seo_publisher_logo' => 'var/uploads/images/logo.webp',
        'seo_default_image' => 'var/uploads/images/p.png', 'seo_x_account' => '@martin_pain',
        'mail_sender_name' => 'Martin', 'mail_sender_email' => 'contact@martin.test', 'templ' => 'modern',
    ];
    $CONFIG = $configuration->all();
    $argument = ['Admin', 'config'];
    $template = new Template($root . '/var/admin/templates/config-identity.tpl');
    foreach ($_LANG as $key => $value) { $template->set($key, $value); }
    $template->set('csrf_token', 'catalog-token');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $post;
    require $root . '/includes/config.php';
    p3FlushPending($database, $configuration, $root);
    $saved = SiteConfiguration::load($tmp)->all();
    $expected = [
        'title' => 'Boulangerie Martin', 'site_url' => 'https://www.martin.test', 'site_description' => 'Du pain.', 'lang' => 'fr',
        'defaultpage' => 'presentation', 'seo_home_title' => 'Pain au levain', 'seo_home_description' => 'Les horaires.',
        'seo_default_author' => 'Léa', 'seo_publisher_name' => 'SRL Martin', 'seo_publisher_logo' => 'var/uploads/images/logo.webp',
        'seo_default_image' => 'var/uploads/images/p.png', 'seo_x_account' => 'martin_pain', 'mail_sender_name' => 'Martin',
        'mail_sender_email' => 'contact@martin.test', 'template' => 'modern',
    ];
    foreach ($expected as $key => $value) {
        catalogCheck(($saved[$key] ?? null) === $value, 'valeur enregistrée pour ' . $key . ' : ' . json_encode($saved[$key] ?? null));
    }

    unlink($tmp . '/var/sys/config.json'); rmdir($tmp . '/var/sys'); rmdir($tmp . '/var'); rmdir($tmp);
    echo "Catalogue des réglages : correspondance name/key, défauts, textes fr/en, repli et écriture OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test catalogue des réglages : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}
