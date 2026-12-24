<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
require $root . '/bootstrap/autoload.php';

$theme = trim((string) ($argv[1] ?? '--all'));
$results = $theme === '--all'
    ? \Portix\Theme\ThemeContract::validateAll($root)
    : [$theme => \Portix\Theme\ThemeContract::validate($root, $theme)];

/** 1.7.0 : un réglage publié ne change pas de type, sinon les versions des sites perdraient leur valeur. */
function p3ThemeTypeChanges(string $root, string $theme): array
{
    $file = $root . '/var/templates/' . $theme . '/theme.json';
    $now = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!isset($now['editor']['settings']) || !preg_match('/^[a-z0-9-]+$/D', $theme)) { return []; }
    $old = shell_exec('git -C ' . escapeshellarg($root) . ' show ' . escapeshellarg('origin/main:var/templates/' . $theme . '/theme.json') . ' 2>/dev/null');
    $errors = [];
    foreach (json_decode((string) $old, true)['editor']['settings'] ?? [] as $key => $setting) {
        $type = $now['editor']['settings'][$key]['type'] ?? null;
        if ($type !== null && $type !== $setting['type']) {
            $errors[] = 'Le réglage « ' . $key . ' » change de type (' . $setting['type'] . ' → ' . $type . ') : donnez-lui un autre nom.';
        }
    }
    return $errors;
}

$failed = false;
foreach ($results as $name => $errors) {
    $results[$name] = array_merge($errors, p3ThemeTypeChanges($root, (string) $name));
}
foreach ($results as $name => $errors) {
    if ($errors === []) {
        echo '[OK] ' . $name . ' — contrat de thème v' . \Portix\Theme\ThemeContract::VERSION . PHP_EOL;
        continue;
    }
    $failed = true;
    echo '[ECHEC] ' . $name . PHP_EOL;
    foreach ($errors as $error) {
        echo '  - ' . $error . PHP_EOL;
    }
}

exit($failed ? 1 : 0);
