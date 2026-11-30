<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }
require dirname(__DIR__) . '/bootstrap/autoload.php';

use Portix\Module\ModuleConformity;
use Portix\Support\Translator;

function conformityCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

function conformityCopy(string $source, string $destination): void
{
    mkdir($destination, 0770, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $entry) {
        $target = $destination . '/' . substr($entry->getPathname(), strlen($source) + 1);
        $entry->isDir() ? mkdir($target, 0770, true) : copy($entry->getPathname(), $target);
    }
}

function conformityRemove(string $directory): void
{
    if (!is_dir($directory)) { return; }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($directory);
}

/** @return list<string> "niveau:code" of every finding. */
function conformityCodes(array $findings): array
{
    return array_map(static fn (array $f): string => $f['level'] . ':' . $f['code'], $findings);
}

$root = dirname(__DIR__);
$example = $root . '/tools/fixtures/modules/exemple';
$work = sys_get_temp_dir() . '/p3-conformity-' . bin2hex(random_bytes(6));
mkdir($work, 0770, true);
$_LANG = [];
require $root . '/var/lang/fr.php';
$translator = new Translator($_LANG);

$run = static function (string $name, callable $mutation, array $owners = []) use ($example, $work): array {
    $directory = $work . '/' . $name . '/exemple';
    conformityCopy($example, $directory);
    $mutation($directory);
    return (new ModuleConformity($owners))->check($directory);
};
$append = static fn (string $file, string $text): callable => static function (string $dir) use ($file, $text): void {
    file_put_contents($dir . '/' . $file, $text, FILE_APPEND);
};
$replace = static fn (string $file, string $from, string $to): callable => static function (string $dir) use ($file, $from, $to): void {
    $text = (string) file_get_contents($dir . '/' . $file);
    conformityCheck(str_contains($text, $from), 'Mutation sans effet : ' . $from);
    file_put_contents($dir . '/' . $file, str_replace($from, $to, $text));
};

try {
    // 1. Le module d'exemple passe sans aucun constat.
    $clean = $run('valide', static function (string $dir): void {});
    conformityCheck($clean === [], 'Le module d\'exemple doit passer sans constat : ' . implode(', ', conformityCodes($clean)));

    // 2. Chaque module fautif est refusé avec le bon code.
    $refused = [
        'manifest_missing' => static function (string $dir): void { unlink($dir . '/desc.xml'); },
        'manifest_invalid' => $replace('desc.xml', '<Prefix>example</Prefix>', '<Prefix>ex ample</Prefix>'),
        'contract_newer' => $replace('desc.xml', '<ExtensionContract>1', '<ExtensionContract>2'),
        'bundled_identity' => $replace('desc.xml', '<Prefix>example</Prefix>', '<Prefix>home</Prefix>'),
        'bundled_claimed' => $replace('desc.xml', '<ExtensionContract>1</ExtensionContract>', '<ExtensionContract>1</ExtensionContract><Bundled>1</Bundled>'),
        'declared_file_missing' => static function (string $dir): void { unlink($dir . '/hook.php'); },
        'symlink' => static function (string $dir): void { symlink('/etc/passwd', $dir . '/lien.txt'); },
        'auth_file' => static function (string $dir): void { file_put_contents($dir . '/AUTH', ''); },
        'forbidden_file' => static function (string $dir): void { file_put_contents($dir . '/outil.phar', 'x'); },
        'executable_file' => static function (string $dir): void { chmod($dir . '/hook.php', 0755); },
        'htaccess_handler' => static function (string $dir): void { file_put_contents($dir . '/.htaccess', "AddHandler application/x-httpd-php .txt\n"); },
        'php_syntax' => $append('hook.php', "\nif (true) {\n"),
        'table_engine' => $replace('desc.xml', '<SchemaFormat>', '<OwnedTables>users</OwnedTables><SchemaFormat>'),
        'table_engine_code' => $append('hook.php', "\n\$sql = 'CREATE TABLE IF NOT EXISTS audit_logs (id INTEGER)';\n"),
    ];
    $expected = ['table_engine_code' => 'table_engine'];
    foreach ($refused as $name => $mutation) {
        $findings = $run($name, $mutation);
        $code = $expected[$name] ?? $name;
        conformityCheck(in_array('refuse:' . $code, conformityCodes($findings), true),
            'Refus attendu pour ' . $name . ', obtenu : ' . implode(', ', conformityCodes($findings)));
        conformityCheck(ModuleConformity::hasRefusal($findings), 'hasRefusal pour ' . $name);
    }
    $owned = $run('table_owned', static function (string $dir): void {}, ['example_notes' => 'autre']);
    conformityCheck(in_array('refuse:table_owned', conformityCodes($owned), true), 'Table déjà possédée par un autre module');
    $ownedBySelf = $run('table_self', static function (string $dir): void {}, ['example_notes' => 'example']);
    conformityCheck($ownedBySelf === [], 'Une table déjà possédée par le même module reste acceptée (mise à jour)');

    // 3. Les fautes légères produisent des avertissements, sans refus.
    $warned = [
        'dangerous_call' => $append('hook.php', "\n\$r = exec('ls');\n"),
        'external_call' => $append('hook.php', "\n\$h = curl_init('https://example.org');\n"),
        'external_call_url' => $append('hook.php', "\n\$c = file_get_contents('https://example.org/x');\n"),
        'write_outside' => $append('hook.php', "\nfile_put_contents(__DIR__ . '/../../x.txt', 'x');\n"),
        'table_undeclared' => $append('hook.php', "\n\$sql = 'CREATE TABLE autre_table (id INTEGER)';\n"),
        'foreign_table_write' => $append('hook.php', "\n\$sql = 'UPDATE users SET pseudo = 1';\n"),
        'file_missing' => static function (string $dir): void { unlink($dir . '/README.md'); },
        'label_untranslated' => $replace('desc.xml', 'label="example_configuration"', 'label="example_inconnu"'),
    ];
    foreach ($warned as $name => $mutation) {
        $findings = $run('warn_' . $name, $mutation);
        $code = preg_replace('/_url$/', '', $name);
        conformityCheck(in_array('warn:' . $code, conformityCodes($findings), true),
            'Avertissement attendu pour ' . $name . ', obtenu : ' . implode(', ', conformityCodes($findings)));
        conformityCheck(!ModuleConformity::hasRefusal($findings), 'Aucun refus pour ' . $name);
    }

    // 4. Les appels de méthode du même nom ne sont pas des appels système.
    $methods = $run('methodes', $append('hook.php', "\n\$database->connection()->exec('SELECT 1');\nclass T { public function system(): void {} }\n"));
    conformityCheck($methods === [], 'Une méthode exec() ou system() n\'est pas un appel système');

    // 5. Les tests du module ne sont pas analysés comme du code chargé par le moteur.
    $withTests = $run('tests', static function (string $dir): void {
        mkdir($dir . '/tests');
        file_put_contents($dir . '/tests/fixture.php', "<?php\n\$sql = 'CREATE TABLE temporaire (id INTEGER)';\n");
    });
    conformityCheck($withTests === [], 'Les fichiers de tests sont ignorés par l\'analyse du code');

    // 6. Les messages sont traduits et complets.
    $message = ModuleConformity::message(['level' => 'refuse', 'code' => 'php_syntax', 'file' => 'hook.php', 'detail' => '12'], $translator);
    conformityCheck(str_contains($message, 'hook.php') && str_contains($message, '12') && !str_contains($message, '{'), 'Message de refus rédigé');
    foreach ($warned + $refused as $name => $unused) {
        $code = ['table_engine_code' => 'table_engine', 'external_call_url' => 'external_call'][$name] ?? $name;
        conformityCheck($translator->text('conformity_' . $code, '') !== '', 'Message français pour ' . $code);
    }

    // 7. Les modules livrés avec le moteur ne sont jamais refusés.
    foreach (glob($root . '/var/modules/*/desc.xml') ?: [] as $file) {
        $directory = dirname($file);
        $findings = (new ModuleConformity([], true, $root))->check($directory);
        conformityCheck(!ModuleConformity::hasRefusal($findings),
            basename($directory) . ' refusé : ' . implode(', ', conformityCodes($findings)));
    }
    // 8. L'installation applique le même contrôle : l'exemple s'installe, un module fautif ne touche à rien.
    $database = new \Portix\Infrastructure\Database(':memory:');
    (new \Portix\Infrastructure\Migrator($database))->migrate();
    $modules = new \Portix\Repository\ModuleRepository($database->connection());
    $installer = new \Portix\Module\ModuleInstaller($database, $modules);
    $installed = $installer->installDirectory($example);
    conformityCheck($installed['tables'] === ['example_notes'] && $installed['warnings'] === [], 'Installation du module d\'exemple');
    conformityCheck($modules->findByPrefix('example') !== null && ($modules->findByPrefix('example')['enabled'] ?? 1) == 0, 'Module d\'exemple enregistré et désactivé');
    $broken = $work . '/installation/exemple';
    conformityCopy($example, $broken);
    file_put_contents($broken . '/hook.php', "\nif (true) {\n", FILE_APPEND);
    $database2 = new \Portix\Infrastructure\Database(':memory:');
    (new \Portix\Infrastructure\Migrator($database2))->migrate();
    $modules2 = new \Portix\Repository\ModuleRepository($database2->connection());
    try {
        (new \Portix\Module\ModuleInstaller($database2, $modules2))->installDirectory($broken);
        throw new RuntimeException('Un module à la syntaxe invalide a été installé.');
    } catch (\Portix\Module\ModuleConformityError $error) {
        conformityCheck(in_array('php_syntax', array_column($error->findings, 'code'), true), 'Refus à l\'installation');
    }
    conformityCheck($modules2->findByPrefix('example') === null, 'Aucune ligne enregistrée après un refus');
    $leftover = $database2->connection()->query("SELECT 1 FROM sqlite_master WHERE name = 'example_notes'")->fetchColumn();
    conformityCheck($leftover === false, 'Aucune table créée après un refus');
    // Une mise à jour du même module reste acceptée : la table appartient déjà à ce module.
    $again = $installer->installDirectory($example);
    conformityCheck($again['warnings'] === [], 'Réinstallation du module d\'exemple');

    echo "Conformité des modules : exemple valide, 14 refus, avertissements, faux positifs écartés et modules livrés acceptés : OK\n";
} finally {
    conformityRemove($work);
}
