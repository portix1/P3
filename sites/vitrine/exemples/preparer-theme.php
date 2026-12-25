<?php
// Usage, depuis la racine de P3 : php preparer-theme.php mon-theme
// Refait style.min.css, puis l'inventaire des fichiers de theme.json.
declare(strict_types=1);

$theme = (string) ($argv[1] ?? '');
$folder = getcwd() . '/var/templates/' . $theme;
if (preg_match('/^[a-z0-9][a-z0-9-]{0,62}$/D', $theme) !== 1 || !is_file($folder . '/theme.json')) {
    exit("Thème introuvable.\n");
}
require getcwd() . '/tools/build_public_css.php';
file_put_contents($folder . '/style.min.css', portixExpectedPublicCss(getcwd(), $theme));

$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
    $name = str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1));
    if ($name !== 'theme.json') {
        $files[$name] = hash_file('sha256', $file->getPathname());
    }
}
ksort($files);
$manifest = json_decode((string) file_get_contents($folder . '/theme.json'), true, 32, JSON_THROW_ON_ERROR);
$manifest['id'] = $theme;
$manifest['files'] = $files;
file_put_contents($folder . '/theme.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
echo count($files) . " fichiers inventoriés.\n";
