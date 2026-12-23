<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';
$root = dirname(__DIR__);
$check = static function (bool $ok, string $label): void { if (!$ok) { throw new RuntimeException($label); } };
$temp = sys_get_temp_dir() . '/p3-function-' . bin2hex(random_bytes(6));
$status = 0;
try {
    foreach (['fr', 'en'] as $language) {
        $_LANG = [];
        require $root . '/var/lang/' . $language . '.php';
        foreach (glob($root . '/var/modules/*/desc.xml') ?: [] as $file) {
            $manifest = Portix\Module\ModuleManifest::fromXml($file, basename(dirname($file)));
            $row = ['prefix' => $manifest['prefix'], 'name' => $manifest['name'], 'path' => basename(dirname($file)), 'enabled' => 1];
            $description = Portix\Module\FunctionDescription::of($root, $row, $language, $_LANG);
            if (strtoupper($manifest['prefix']) === 'USR') { continue; }
            $check($description['about'] !== '', "phrase « ce qu’elle fait » : {$manifest['prefix']} ($language)");
            $check(Portix\Module\ModuleManifest::isAlwaysEnabled($manifest['prefix']) ? $description['off'] === '' : $description['off'] !== '',
                "phrase « désactiver » seulement pour une fonction désactivable : {$manifest['prefix']} ($language)");
            $check($description['settings_url'] === '' || preg_match('/^Admin-[A-Za-z0-9_-]+\.html$/', $description['settings_url']) === 1, 'adresse de réglage');
        }
    }
    // Un module tiers définit les mêmes clés dans ses propres fichiers de langue ; rien n'est obligatoire.
    mkdir($temp . '/var/modules/demo/lang', 0700, true);
    file_put_contents($temp . '/var/modules/demo/lang/fr.php', "<?php\n\$_LANG = array_merge(\$_LANG, ['function_name_demo' => 'Démonstration', 'function_about_demo' => 'Fait une démonstration.']);\n");
    $row = ['prefix' => 'demo', 'name' => 'Demo', 'path' => 'demo', 'enabled' => 1];
    $described = Portix\Module\FunctionDescription::of($temp, $row, 'de', []);
    $check($described['name'] === 'Démonstration' && $described['about'] === 'Fait une démonstration.' && $described['off'] === '' && $described['settings_url'] === '', 'module tiers');
    $bare = Portix\Module\FunctionDescription::of($temp, ['prefix' => 'autre', 'name' => 'Autre', 'path' => 'absent', 'enabled' => 1], 'fr', []);
    $check($bare['name'] === 'Autre' && $bare['about'] === '', 'module sans description');
    echo "Fonctions décrites : modules livrés FR/EN, module tiers et absence de description : OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test fonctions décrites : ÉCHEC - ' . $error->getMessage() . "\n");
    $status = 1;
} finally {
    @unlink($temp . '/var/modules/demo/lang/fr.php');
    foreach (['/var/modules/demo/lang', '/var/modules/demo', '/var/modules', '/var', ''] as $directory) { @rmdir($temp . $directory); }
}
exit($status);
