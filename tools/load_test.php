<?php
declare(strict_types=1);

/**
 * Mesure de charge d'un site P3 (chantier #61).
 *
 * Usage :
 *   php tools/load_test.php http://localhost/test [--duree=10] [--niveaux=1,5,10,20,50]
 *       [--article=/chemin-article.html] [--mot=telecaster]
 *
 * Envoie des requêtes simultanées sur quelques parcours publics et affiche,
 * pour chaque niveau de concurrence : débit, temps médian, p95, maximum et erreurs.
 * Uniquement des lectures (GET) : rien n'est créé ni modifié, hormis les compteurs
 * de robots du module Statistiques (le client se présente comme un robot pour ne pas
 * fausser les chiffres des lecteurs).
 *
 * À réserver à une installation de test : ne jamais lancer sur un site en production.
 */

const P3_LOAD_USER_AGENT = 'P3-LoadTest-bot/1.0 (+chantier 61)';

if (PHP_SAPI !== 'cli') {
    exit("A lancer en ligne de commande.\n");
}
if (!function_exists('curl_multi_init')) {
    fwrite(STDERR, "L'extension PHP curl est nécessaire (XAMPP : activer extension=curl dans php.ini).\n");
    exit(1);
}

$options = ['duree' => '10', 'niveaux' => '1,5,10,20,50', 'article' => '', 'mot' => ''];
$base = '';
foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $argument, $match) && array_key_exists($match[1], $options)) {
        $options[$match[1]] = $match[2];
    } elseif ($base === '' && preg_match('#^https?://#i', $argument)) {
        $base = rtrim($argument, '/');
    } else {
        fwrite(STDERR, "Argument non reconnu : {$argument}\n");
        exit(1);
    }
}
if ($base === '') {
    fwrite(STDERR, "Usage : php tools/load_test.php http://localhost/test [--duree=10] [--niveaux=1,5,10,20,50]\n");
    exit(1);
}
$host = strtolower((string) parse_url($base, PHP_URL_HOST));
if (!in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true) && !str_ends_with($host, '.test')
    && !str_ends_with($host, '.localhost')) {
    fwrite(STDERR, "Refusé : {$host} n'est pas une installation locale. Ce test ne doit pas viser un site en ligne.\n");
    exit(1);
}
$duration = max(3, min(60, (int) $options['duree']));
$levels = array_values(array_filter(array_map('intval', explode(',', $options['niveaux'])), static fn (int $n): bool => $n > 0 && $n <= 200));
if ($levels === []) {
    fwrite(STDERR, "Niveaux de concurrence invalides.\n");
    exit(1);
}

/** Une requête simple, pour la découverte des pages. */
function loadTestFetch(string $url): array
{
    $handle = curl_init($url);
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => P3_LOAD_USER_AGENT,
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $time = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
    curl_close($handle);
    return [$status, is_string($body) ? $body : '', $time];
}

/** Envoie des requêtes en continu avec $concurrency clients pendant $seconds secondes. */
function loadTestRun(string $url, int $concurrency, int $seconds): array
{
    $multi = curl_multi_init();
    $times = [];
    $codes = [];
    $bytes = 0;
    $makeHandle = static function () use ($url, &$bytes) {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => P3_LOAD_USER_AGENT,
            CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Language: fr'],
            CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$bytes): int {
                $bytes += strlen($data);
                return strlen($data);
            },
        ]);
        return $handle;
    };
    for ($i = 0; $i < $concurrency; $i++) {
        curl_multi_add_handle($multi, $makeHandle());
    }
    $inFlight = $concurrency;
    $start = microtime(true);
    $end = $start + $seconds;
    do {
        $status = curl_multi_exec($multi, $running);
        if ($status !== CURLM_OK) {
            break;
        }
        while (($info = curl_multi_info_read($multi)) !== false) {
            $handle = $info['handle'];
            $code = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $key = $info['result'] === CURLE_OK ? (string) $code : 'curl:' . $info['result'];
            $codes[$key] = ($codes[$key] ?? 0) + 1;
            $times[] = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
            curl_multi_remove_handle($multi, $handle);
            if (microtime(true) < $end) {
                curl_multi_add_handle($multi, $handle);
            } else {
                curl_close($handle);
                $inFlight--;
            }
        }
        if ($running > 0) {
            curl_multi_select($multi, 0.05);
        }
    } while ($inFlight > 0);
    $elapsed = max(0.001, microtime(true) - $start);
    curl_multi_close($multi);
    sort($times);
    $count = count($times);
    $percentile = static function (float $p) use ($times, $count): float {
        return $count === 0 ? 0.0 : $times[min($count - 1, (int) ceil($p * $count) - 1)];
    };
    $errors = 0;
    foreach ($codes as $code => $number) {
        if ((string) $code !== '200') {
            $errors += $number;
        }
    }
    return [
        'requetes' => $count,
        'debit' => $count / $elapsed,
        'mediane' => $percentile(0.5) * 1000,
        'p95' => $percentile(0.95) * 1000,
        'max' => ($count === 0 ? 0.0 : $times[$count - 1]) * 1000,
        'erreurs' => $errors,
        'codes' => $codes,
        'ko' => $count === 0 ? 0.0 : $bytes / $count / 1024,
    ];
}

echo "P3 — mesure de charge sur {$base}\n";
[$homeStatus, $homeHtml, $homeTime] = loadTestFetch($base . '/');
if ($homeStatus !== 200) {
    fwrite(STDERR, "Accueil inaccessible ({$homeStatus}). Vérifier l'adresse et qu'Apache tourne.\n");
    exit(1);
}
printf("Accueil joignable (%.0f ms à froid).\n", $homeTime * 1000);

// Découverte d'un article : premier lien .html interne qui n'est pas une page d'outil.
$basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
$article = $options['article'];
if ($article === '') {
    preg_match_all('/href="([^"#?]+\.html)"/i', $homeHtml, $links);
    foreach (array_unique($links[1] ?? []) as $link) {
        $path = (string) parse_url(html_entity_decode($link), PHP_URL_PATH);
        if (preg_match('#^https?://#i', $link) && strtolower((string) parse_url($link, PHP_URL_HOST)) !== $host) {
            continue;
        }
        $name = strtolower(basename($path));
        if (preg_match('/^(index|home|search|contact|login|admin|news|sitemap|plan|mentions|legal|privacy|confidentialite|user|download|downloads)[-.]/', $name)
            || str_starts_with($name, 'admin')) {
            continue;
        }
        if ($basePath !== '' && str_starts_with($path, $basePath . '/')) {
            $path = substr($path, strlen($basePath));
        }
        $article = str_starts_with($path, '/') ? $path : '/' . $path;
        [$status] = loadTestFetch($base . $article);
        if ($status === 200) {
            break;
        }
        $article = '';
    }
}

// Mot connu pour la recherche exacte : tiré du titre de l'article, sinon de l'accueil.
$word = $options['mot'];
if ($word === '') {
    $source = $homeHtml;
    if ($article !== '') {
        [, $source] = loadTestFetch($base . $article);
    }
    $title = preg_match('/<title>(.*?)<\/title>/is', $source, $m) ? html_entity_decode(strip_tags($m[1])) : '';
    preg_match_all('/\p{L}{6,}/u', $title, $words);
    $word = mb_strtolower($words[0][0] ?? 'guitare');
}
// Faute de frappe : deux lettres centrales inversées (passe par la recherche approchante).
$letters = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$middle = intdiv(count($letters), 2);
if (count($letters) >= 4) {
    [$letters[$middle - 1], $letters[$middle]] = [$letters[$middle], $letters[$middle - 1]];
}
$typo = implode('', $letters);
// Pire cas : 12 mots inexistants de 9 lettres (120 caractères), chacun comparé à tout le vocabulaire.
$worst = implode(' ', array_map(static fn (int $i): string => substr(str_repeat('zqxkwvjhb', 2), $i % 9, 9), range(0, 11)));

$scenarios = ['accueil' => '/'];
if ($article !== '') {
    $scenarios['article'] = $article;
} else {
    echo "Aucun article trouvé depuis l'accueil : parcours « article » omis (option --article=/chemin.html).\n";
}
$scenarios['recherche exacte'] = '/search.html?q=' . rawurlencode($word);
$scenarios['recherche approchante'] = '/search.html?q=' . rawurlencode($typo);
$scenarios['recherche pire cas'] = '/search.html?q=' . rawurlencode($worst);

$total = count($scenarios) * count($levels) * ($duration + 1);
printf("Parcours : %d, niveaux : %s, %d s par mesure (durée estimée : %d min %02d s).\n",
    count($scenarios), implode(', ', $levels), $duration, intdiv($total, 60), $total % 60);
foreach ($scenarios as $name => $path) {
    printf("  %-22s %s\n", $name, $path);
}
echo "\n";

$csvFile = getcwd() . DIRECTORY_SEPARATOR . 'p3-charge-' . date('Ymd-His') . '.csv';
$csv = fopen($csvFile, 'wb');
fputcsv($csv, ['parcours', 'clients', 'requetes', 'req_par_s', 'mediane_ms', 'p95_ms', 'max_ms', 'erreurs', 'codes', 'ko_par_page'], ';');

printf("%-22s %7s %8s %8s %9s %9s %9s %8s\n", 'Parcours', 'Clients', 'Requêtes', 'Req/s', 'Médiane', 'p95', 'Max', 'Erreurs');
echo str_repeat('-', 88) . "\n";
foreach ($scenarios as $name => $path) {
    loadTestFetch($base . $path); // échauffement
    foreach ($levels as $level) {
        $r = loadTestRun($base . $path, $level, $duration);
        ksort($r['codes']);
        $codes = implode(' ', array_map(static fn ($c, $n) => "{$c}×{$n}", array_keys($r['codes']), $r['codes']));
        printf("%-22s %7d %8d %8.1f %7.0f ms %6.0f ms %6.0f ms %8s\n",
            $name, $level, $r['requetes'], $r['debit'], $r['mediane'], $r['p95'], $r['max'],
            $r['erreurs'] === 0 ? '0' : $r['erreurs'] . ' (' . $codes . ')');
        fputcsv($csv, [$name, $level, $r['requetes'], round($r['debit'], 2), round($r['mediane']), round($r['p95']),
            round($r['max']), $r['erreurs'], $codes, round($r['ko'], 1)], ';');
        sleep(1);
        // Prudence : on n'insiste pas au-delà d'un niveau qui échoue déjà largement.
        if ($r['requetes'] > 0 && $r['erreurs'] / $r['requetes'] > 0.2) {
            echo "  -> plus de 20 % d'erreurs : niveaux supérieurs omis pour ce parcours.\n";
            break;
        }
    }
}
fclose($csv);
echo "\nRésultats enregistrés dans {$csvFile}\n";
echo "Note : les passages de ce test sont comptés comme robots (« autres robots ») dans les Statistiques du site de test.\n";
