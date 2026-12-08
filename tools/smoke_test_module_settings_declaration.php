<?php
declare(strict_types=1);

use Portix\Configuration\SettingsCatalog;
use Portix\Configuration\SettingsForm;
use Portix\Configuration\SettingsStore;
use Portix\Configuration\SiteConfiguration;
use Portix\Module\ModuleConformity;
use Portix\Module\ModuleManifest;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);
chdir($root);
require $root . '/bootstrap/autoload.php';
require $root . '/includes/class/settings.class.php';

function declCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function declCopy(string $source, string $destination): void
{
    mkdir($destination, 0770, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $target = $destination . '/' . substr($entry->getPathname(), strlen($source) + 1);
        $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
    }
}

function declRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

try {
    // 1. Les sept modules livrés qui déclarent des panneaux : déclaration valide, conforme, textes fr/en complets.
    $declared = ['contact' => 'settings', 'insights' => 'settings', 'safety' => 'settings', 'affiliation' => 'settings',
        'home' => 'settings', 'share' => 'settings', 'articles' => 'settings'];
    $modules = [];
    foreach ($declared as $path => $kind) {
        $manifest = ModuleManifest::fromXml($root . '/var/modules/' . $path . '/desc.xml', $path);
        declCheck(count($manifest['settings_panels']) === 1, $path . ' : un panneau déclaré');
        $panel = SettingsCatalog::modulePanel((string) $manifest['prefix'], $manifest['settings_panels'][0]);
        declCheck($panel->kind === $kind && $panel->owner === strtolower((string) $manifest['prefix']), $path . ' : genre et propriétaire du panneau');
        declCheck($panel->action !== '' && preg_match('/^Admin-/', $panel->action) === 1, $path . ' : page de réglages complète indiquée');
        $findings = (new ModuleConformity([], false, $root))->check($root . '/var/modules/' . $path);
        $codes = array_map(static fn (array $f): string => $f['level'] . ':' . $f['code'], array_filter($findings, static fn (array $f): bool => str_starts_with($f['code'], 'settings_')));
        declCheck($codes === [], $path . ' : conformité des réglages : ' . implode(', ', $codes));
        $french = require $root . '/var/modules/' . $path . '/lang/settings.fr.php';
        $english = require $root . '/var/modules/' . $path . '/lang/settings.en.php';
        declCheck(array_keys($french) === array_keys($english), $path . ' : mêmes clés de texte en français et en anglais');
        $modules[] = ['prefix' => $manifest['prefix'], 'path' => $path, 'enabled' => 1];
    }

    // 2. La déclaration correspond à la page que le module garde : mêmes noms de champ, mêmes clés de stockage.
    $pages = ['contact' => 'templates/settings.tpl', 'insights' => 'templates/settings.tpl', 'safety' => 'templates/settings.tpl', 'affiliation' => 'templates/settings.tpl'];
    $sources = ['contact' => 'config.php', 'insights' => 'config.php', 'safety' => '../../../src/Repository/ContentSafetyRepository.php', 'affiliation' => 'config.php'];
    $aliases = ['analytics_days' => 'analytics_retention_days', 'application_days' => 'application_retention_days', 'audit_days' => 'audit_retention_days',
        'trash_days' => 'trash_retention_days', 'trash_never' => 'trash_never_auto'];
    foreach ($pages as $path => $page) {
        $panel = SettingsCatalog::find(SettingsCatalog::modulePanels($root, [['prefix' => $path, 'path' => $path, 'enabled' => 1]]), $path . '_' . ($path === 'contact' ? 'messages' : ($path === 'insights' ? 'audience' : ($path === 'safety' ? 'trash' : 'display'))));
        declCheck($panel !== null, $path . ' : panneau trouvé dans le catalogue');
        $template = (string) file_get_contents($root . '/var/modules/' . $path . '/' . $page);
        $code = (string) file_get_contents($root . '/var/modules/' . $path . '/' . $sources[$path]);
        foreach ($panel->settings as $setting) {
            declCheck(str_contains($template, 'name="' . $setting->name . '"'), $path . ' : le champ « ' . $setting->name . ' » existe dans la page du module');
            declCheck(str_contains($code, "'" . $setting->key . "'"), $path . ' : la clé « ' . $setting->key . ' » est celle que le module lit et écrit');
            if (isset($aliases[$setting->name])) {
                declCheck($aliases[$setting->name] === $setting->key, $path . ' : clé de stockage de ' . $setting->name);
            }
        }
    }

    // 3. Catalogue : moteur d'abord, puis les modules actifs ; un module désactivé disparaît.
    $all = SettingsCatalog::all($root, $modules);
    $ids = array_map(static fn ($p): string => $p->id, $all);
    declCheck(array_slice($ids, 0, 4) === ['identity', 'appearance', 'modules', 'mail'] && array_slice($ids, -4) === ['seo', 'users', 'diagnostics', 'updates'], 'ordre de mise en route : identité, apparence, modules, messagerie, réglages des modules, référencement, personnes, santé, mises à jour : ' . implode(',', $ids));
    declCheck(count($ids) === 15 && in_array('contact_messages', $ids, true) && array_search('affiliation_display', $ids, true) > array_search('modules', $ids, true) && array_search('mail', $ids, true) < array_search('contact_messages', $ids, true), 'quinze panneaux : quatre de réglages et quatre à page dédiée du moteur, sept de modules : ' . implode(',', $ids));
    $off = $modules; $off[0]['enabled'] = 0;
    declCheck(!in_array('contact_messages', array_map(static fn ($p): string => $p->id, SettingsCatalog::all($root, $off)), true), 'module désactivé : plus de panneau');
    $texts = SettingsCatalog::moduleTexts($root, $modules, 'en');
    foreach ($all as $panel) {
        declCheck(isset($texts[$panel->titleKey]) || $panel->owner === '', 'titre du panneau ' . $panel->id);
    }

    // 4. Contrat : refus précis d'un paquet fautif, et un module sans panneau reste accepté.
    $example = $root . '/tools/fixtures/modules/exemple';
    $work = sys_get_temp_dir() . '/p3-settings-decl-' . bin2hex(random_bytes(6));
    mkdir($work, 0770, true);
    $run = static function (string $name, string $panels) use ($example, $work, $root): array {
        $directory = $work . '/' . $name . '/exemple';
        declCopy($example, $directory);
        $xml = (string) file_get_contents($directory . '/desc.xml');
        file_put_contents($directory . '/desc.xml', str_replace('</modules>', $panels . "\n</modules>", $xml));
        return array_map(static fn (array $f): string => $f['level'] . ':' . $f['code'], (new ModuleConformity([], false, $root))->check($directory));
    };
    $many = ''; for ($i = 0; $i < 41; $i++) { $many .= '<Setting name="reglage_' . $i . '" type="text" />'; }
    $cases = [
        'refuse:settings_panels_too_many' => '<SettingsPanels><Panel id="a">' . $many . '</Panel></SettingsPanels>',
        'refuse:settings_name_engine' => '<SettingsPanels><Panel id="a"><Setting name="conftitle" type="text" /></Panel></SettingsPanels>',
        'refuse:settings_file_foreign' => '<SettingsPanels><Panel id="a" file="insights"><Setting name="x" type="text" /></Panel></SettingsPanels>',
        'refuse:settings_panels_invalid' => '<SettingsPanels><Panel id="a" kind="theme" /></SettingsPanels>',
        'refuse:settings_panels_invalid ' => '<SettingsPanels><Panel id="A b"><Setting name="x" type="text" /></Panel></SettingsPanels>',
        'refuse:settings_panels_invalid  ' => '<SettingsPanels><Panel id="a" kind="editor" page="Admin-example.html"><Setting name="x" type="text" /></Panel></SettingsPanels>',
        'refuse:settings_panels_invalid   ' => '<SettingsPanels><Panel id="a" kind="editor" page="https://exemple.test/" /></SettingsPanels>',
        'refuse:settings_panels_invalid    ' => '<SettingsPanels><Panel id="a"><Setting name="x" type="inconnu" /></Panel></SettingsPanels>',
        'refuse:settings_panels_invalid     ' => '<SettingsPanels><Panel id="a"><Setting name="x" type="text" /><Setting name="x" type="text" /></Panel></SettingsPanels>',
    ];
    $n = 0;
    foreach ($cases as $expected => $panels) {
        $codes = $run('cas' . $n++, $panels);
        declCheck(in_array(trim($expected), $codes, true), 'refus attendu ' . trim($expected) . ' : ' . implode(', ', $codes));
    }
    $valid = $run('valide', '<SettingsPanels><Panel id="a"><Setting name="x" type="text" /></Panel></SettingsPanels>');
    declCheck(in_array('warn:settings_texts_missing', $valid, true) && !in_array('refuse:settings_panels_invalid', $valid, true), 'déclaration valide sans textes : avertissement, pas de refus : ' . implode(', ', $valid));
    declCheck($run('sans-panneau', '') === [], 'un module sans panneau (contrat 1.1) reste accepté sans constat');
    declRemove($work);

    // 5. Écriture dans le fichier du module : les clés que le module garde pour lui sont conservées, la forme stockée est celle du module.
    $site = sys_get_temp_dir() . '/p3-settings-store-' . bin2hex(random_bytes(6));
    mkdir($site . '/var/sys', 0770, true);
    $store = new SettingsStore(SiteConfiguration::load($site), $site);
    $panels = SettingsCatalog::modulePanels($root, $modules);
    $byId = static fn (string $id) => SettingsCatalog::find($panels, $id);

    PortixSettings::write('contact', ['recipient_name' => 'Ancien', 'notification_email' => 'a@b.test', 'retention_days' => 365, 'trash_retention_days' => 30], $site);
    $contact = $byId('contact_messages');
    $store->write($contact, ['recipient_name' => 'Nouveau', 'trash_retention_days' => 60]);
    $saved = PortixSettings::read('contact', [], $site);
    declCheck($saved['recipient_name'] === 'Nouveau' && $saved['trash_retention_days'] === 60 && $saved['retention_days'] === 365 && $saved['notification_email'] === 'a@b.test', 'contact : valeurs modifiées, autres clés conservées');

    $insights = $byId('insights_audience');
    $store->write($insights, ['robots' => false, 'mode' => 'daily', 'analytics_retention_days' => 400]);
    $saved = PortixSettings::read('insights', [], $site);
    declCheck($saved['robots'] === 0 && $saved['mode'] === 'daily' && $saved['analytics_retention_days'] === 400, 'insights : case décochée stockée en 0, clé de stockage respectée');

    PortixSettings::write('content_safety', ['trash_retention_days' => 30, 'trash_never_auto' => false, 'revision_limit' => 20, 'last_trash_purge_day' => '2026-12-01'], $site);
    $store->write($byId('safety_trash'), ['revision_limit' => 50, 'trash_never_auto' => true]);
    $saved = PortixSettings::read('content_safety', [], $site);
    declCheck($saved['revision_limit'] === 50 && $saved['trash_never_auto'] === true && $saved['last_trash_purge_day'] === '2026-12-01', 'safety : jour de dernière purge conservé');

    // Valeurs par défaut : texte traduit (defaultlabel) et valeurs déclarées, quand le fichier n'existe pas encore.
    $values = $store->read($byId('affiliation_display'), $texts);
    declCheck($values['title'] === 'Our selection' && $values['max_products'] === 4, 'affiliation : défauts, dont le titre traduit');
    $form = new SettingsForm(SettingsForm::texts($root, 'fr') + $texts, ['languages' => []]);
    $rows = $form->rows($byId('insights_audience')->settings, $store->read($byId('insights_audience'), $texts));
    declCheck($rows[0]['name'] === 'mode' && $rows[0]['options'][0]['label'] === 'Yes, count visits day by day' && $rows[1]['checked'] === '', 'insights : ligne de choix et case décochée affichées depuis le fichier');
    $validated = $form->validate($byId('insights_audience')->settings, ['mode' => 'off', 'analytics_days' => '5'], $store->read($byId('insights_audience')));
    declCheck(isset($validated['errors']['analytics_days']) && !isset($validated['errors']['mode']), 'insights : borne basse refusée avec message');

    unlink($site . '/var/sys/contact.json'); unlink($site . '/var/sys/insights.json'); unlink($site . '/var/sys/content_safety.json');
    rmdir($site . '/var/sys'); rmdir($site . '/var'); rmdir($site);

    echo "Panneaux de réglages des modules : déclaration, conformité, textes fr/en, page du module, catalogue et écriture OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test panneaux de réglages des modules : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}
