<?php
/**
 * P3 stand-alone installer. Drop this single file in an empty web folder and open it.
 * It downloads the latest P3, checks the publisher's signature, puts in place the chosen
 * features and theme, asks P3 to create the site, then deletes itself.
 *
 * This file must stay readable by PHP 5.6, so that an old server gets a clear message
 * instead of a blank page: no type declarations, arrow functions or "??".
 *
 * License: GPL-3.0-or-later
 */
if (PHP_VERSION_ID < 80200) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><meta charset="utf-8"><title>P3</title><h1>P3</h1>'
        . '<p>PHP 8.2 ou plus récent est nécessaire. Version actuelle : ' . htmlspecialchars(PHP_VERSION)
        . '. Changez la version de PHP chez votre hébergeur, puis rechargez cette page.</p>'
        . '<p lang="en">PHP 8.2 or newer is required. Current version: ' . htmlspecialchars(PHP_VERSION)
        . '. Change the PHP version in your hosting panel, then reload this page.</p>';
    exit;
}

const P3I_VERSION = '1.0.0';
const P3I_PROTOCOL = 1;
const P3I_RELEASES = 'https://github.com/portix1/P3/releases/';
const P3I_CATALOGUE = 'https://raw.githubusercontent.com/portix1/P3-Extensions/main/';
const P3I_SCHEME = 'https';
const P3I_HOSTS = array('github.com', '.githubusercontent.com');
const P3I_LIFETIME = 3600;
const P3I_WORK = 'p3-install-work';
// Waiting pages put by hosts in a new folder (LWS: default_index.html): set aside, never deleted.
const P3I_WAITING = array('index.html', 'index.htm', 'default.html', 'default.htm', 'default_index.html', 'default.php', 'iisstart.htm');
const P3I_SKIPPED_THEMES = array('six-cordes', 'six-cordes-lecture', 'six-cordes-ux-clair', 'six-cordes-ux-clair-v018', 'univers-guitare', 'carnet');
const P3I_KEY = "-----BEGIN PUBLIC KEY-----
MIIBojANBgkqhkiG9w0BAQEFAAOCAY8AMIIBigKCAYEAq+NalXsHXZB64rURTWM/
jZqOW8jHP/rIY/EWv+XRq4a8NMfnsaJ59we+ayOeIFuJJaxrGS1hrTn3p4lsJzW9
QYEyVKxIGvYhLXRYf/9ZOqmoOHEWtn2eaJHjaEjMxabW/boKhIaHrJdhdmNUXPv/
4dXmh3w9Xenl2vAqzpQtTsm/HOwObvyT4vIU3lhOUmkt8lv6RaatJpFZExM7VymW
dHesbSjvVD8YpSqQCVkpwdoqbftMU6nDi82QKBP+glFV+Qs2ZcMYVSSHGgY4Q0W1
JsgEVGd1OiEeWjg5Nj++CmVxLe7swM3dbspjgRLgfcam5ONVpqD31mF6LCRTom53
i0FNR00iwkp5rJzTAOMKltzEuN9Pq48vqFk1Ip/NhePBMpfVgRIEoBSDdk2Uyc/O
+lP+d5J04liF9r02NxmUK0soCOpl2AAILDn2mNr3oyJwBSPcZcx1VHukvQ7m9gBV
VDOBoGIHLGRXCJU/ik5D6aNI+wfyNAHCHzC1OwO56OKFAgMBAAE=
-----END PUBLIC KEY-----
";

/* ---------- texts ---------- */

function p3i_texts($language)
{
    $fr = array(
        'title' => 'Installer P3', 'language' => 'Choisissez la langue', 'continue' => 'Continuer', 'back' => 'Retour',
        'checks' => 'Vérification de votre hébergement', 'recheck' => 'Vérifier à nouveau', 'ok' => 'OK', 'fail' => 'À corriger',
        'check_php' => 'PHP 8.2 ou plus récent', 'check_extension' => 'Extension PHP %s', 'check_webp' => 'Images WebP',
        'check_write' => 'Droit d’écrire dans le dossier', 'check_space' => 'Espace disponible', 'check_folder' => 'Dossier d’arrivée',
        'check_network' => 'Accès à P3 en ligne', 'check_local' => 'Archive de P3 déposée à côté de l’installeur',
        'network_help' => 'Demandez à votre hébergeur d’autoriser les connexions vers github.com, ou déposez à côté de ce fichier les trois fichiers P3-X.Y.Z (.zip, .sha256, .sig).',
        'folder_help' => 'Le dossier doit être vide. Contenu en trop : %s',
        'htaccess_help' => 'Un fichier .htaccess déjà présent contient des règles de redirection. Retirez-le, ou choisissez un dossier vide.',
        'php_help' => 'Demandez à votre hébergeur d’activer ce qui est marqué « À corriger », puis vérifiez à nouveau.',
        'preparing' => 'Téléchargement et vérification de P3…',
            'bar_download' => 'Téléchargement', 'bar_install' => 'Installation', 'bar_of' => 'sur', 'probe_failed' => 'Vérification en échec : %s (réponse HTTP %s).', 'probe_public' => 'un fichier public n’est pas servi', 'probe_route' => 'la réécriture d’adresses ne fonctionne pas',
            'probe_folder' => 'un fichier d’un dossier interdit est lisible', 'probe_database' => 'un fichier du dossier database est lisible', 'probe_private' => 'un fichier du dossier var/private est lisible',
            'bar_unit' => 'Mo', 'bar_unit_small' => 'Ko',
        'choices' => 'Que voulez-vous sur votre site ?', 'features' => 'Fonctions', 'features_help' => 'Vous pourrez en ajouter ou en retirer plus tard.',
        'theme' => 'Apparence', 'offline' => 'Installation sans Internet : seuls les éléments contenus dans l’archive sont proposés.',
        'site' => 'Votre site', 'site_title' => 'Nom du site', 'pseudo' => 'Pseudonyme (pour vous connecter)', 'email' => 'Adresse e-mail',
        'password' => 'Mot de passe (12 caractères minimum)', 'password2' => 'Mot de passe, une seconde fois', 'mismatch' => 'Les deux mots de passe sont différents.',
        'install' => 'Installer mon site', 'noscript' => 'Activez JavaScript dans votre navigateur pour terminer l’installation.',
        'step_packages' => 'Téléchargement de vos choix', 'step_extract' => 'Préparation des fichiers', 'step_place' => 'Mise en place',
        'step_probe' => 'Vérification de la protection', 'step_create' => 'Création du site',
        'retry' => 'Réessayer', 'restart' => 'Recommencer', 'done' => 'Votre site est installé.', 'open' => 'Ouvrir mon site', 'login' => 'Me connecter',
        'remove' => 'Supprimez le fichier p3-installer.php avec votre logiciel de transfert. Il est de toute façon fermé.',
        'login_check' => 'La page de connexion ne répond pas comme prévu. Signalez-le à votre hébergeur : la réécriture d’adresses doit être active.',
        'other' => 'L’installation est déjà ouverte dans un autre navigateur. Si ce n’est pas vous, supprimez les fichiers et déposez de nouveau l’installeur.',
        'closed' => 'L’installeur s’est fermé, une heure après son dépôt. Déposez-le de nouveau pour continuer.',
        'exists' => 'Un site P3 existe déjà dans ce dossier. L’installeur ne le touchera pas.',
        'e_token' => 'La page a expiré. Rechargez-la.', 'e_download' => 'Le téléchargement a échoué. Réessayez.',
        'e_signature' => 'La vérification de l’origine des fichiers a échoué. Rien n’a été installé.',
        'e_archive' => 'L’archive de P3 est inutilisable. Rien n’a été installé.',
        'e_too_old' => 'Cette version de P3 est trop ancienne pour cet installeur.',
        'e_too_new' => 'Cet installeur est trop ancien. Téléchargez le nouveau sur https://github.com/portix1/P3-Installer.',
        'e_latest' => 'Impossible de connaître la dernière version de P3.', 'e_write' => 'Impossible d’écrire dans le dossier. Vérifiez les droits.',
        'e_folder' => 'Le dossier a changé : il contient autre chose. Recommencez avec un dossier vide.',
        'e_protection' => 'Vos fichiers privés ne seraient pas protégés sur cet hébergement (fichiers .htaccess ignorés ou réécriture désactivée). Demandez à votre hébergeur d’activer « AllowOverride » et la réécriture d’adresses.',
        'e_choice' => 'Ce choix n’est plus disponible. Rechargez la page.',
        'e_identity' => 'Vérifiez le nom du site, le pseudonyme (lettres, chiffres, points, tirets), l’adresse e-mail et le mot de passe.',
        'e_create' => 'La création du site a échoué. Rien n’est resté à moitié fait : réessayez ou recommencez.',
    );
    $en = array(
        'title' => 'Install P3', 'language' => 'Choose your language', 'continue' => 'Continue', 'back' => 'Back',
        'checks' => 'Checking your hosting', 'recheck' => 'Check again', 'ok' => 'OK', 'fail' => 'To fix',
        'check_php' => 'PHP 8.2 or newer', 'check_extension' => 'PHP extension %s', 'check_webp' => 'WebP images',
        'check_write' => 'Permission to write in the folder', 'check_space' => 'Free space', 'check_folder' => 'Destination folder',
        'check_network' => 'Access to P3 online', 'check_local' => 'P3 archive placed next to the installer',
        'network_help' => 'Ask your host to allow connections to github.com, or place the three P3-X.Y.Z files (.zip, .sha256, .sig) next to this file.',
        'folder_help' => 'The folder must be empty. Unexpected content: %s',
        'htaccess_help' => 'An existing .htaccess file contains redirect rules. Remove it, or choose an empty folder.',
        'php_help' => 'Ask your host to enable what is marked “To fix”, then check again.',
        'preparing' => 'Downloading and checking P3…',
            'bar_download' => 'Download', 'bar_install' => 'Installation', 'bar_of' => 'of', 'probe_failed' => 'Failed check: %s (HTTP response %s).', 'probe_public' => 'a public file is not served', 'probe_route' => 'address rewriting does not work',
            'probe_folder' => 'a file in a forbidden folder can be read', 'probe_database' => 'a file in the database folder can be read', 'probe_private' => 'a file in var/private can be read',
            'bar_unit' => 'MB', 'bar_unit_small' => 'KB',
        'choices' => 'What do you want on your site?', 'features' => 'Features', 'features_help' => 'You can add or remove them later.',
        'theme' => 'Look', 'offline' => 'Installing without Internet: only what the archive contains is offered.',
        'site' => 'Your site', 'site_title' => 'Site name', 'pseudo' => 'User name (to sign in)', 'email' => 'E-mail address',
        'password' => 'Password (at least 12 characters)', 'password2' => 'Password again', 'mismatch' => 'The two passwords are different.',
        'install' => 'Install my site', 'noscript' => 'Turn on JavaScript in your browser to finish the installation.',
        'step_packages' => 'Downloading your choices', 'step_extract' => 'Preparing files', 'step_place' => 'Putting files in place',
        'step_probe' => 'Checking protection', 'step_create' => 'Creating the site',
        'retry' => 'Try again', 'restart' => 'Start over', 'done' => 'Your site is installed.', 'open' => 'Open my site', 'login' => 'Sign in',
        'remove' => 'Delete the file p3-installer.php with your transfer software. It is closed anyway.',
        'login_check' => 'The sign-in page does not answer as expected. Tell your host: address rewriting must be enabled.',
        'other' => 'The installation is already open in another browser. If that is not you, delete the files and upload the installer again.',
        'closed' => 'The installer closed itself one hour after it was uploaded. Upload it again to continue.',
        'exists' => 'A P3 site already exists in this folder. The installer will not touch it.',
        'e_token' => 'This page has expired. Reload it.', 'e_download' => 'The download failed. Try again.',
        'e_signature' => 'The origin of the files could not be verified. Nothing was installed.',
        'e_archive' => 'The P3 archive cannot be used. Nothing was installed.',
        'e_too_old' => 'This P3 version is too old for this installer.',
        'e_too_new' => 'This installer is too old. Download the new one from https://github.com/portix1/P3-Installer.',
        'e_latest' => 'The latest P3 version could not be determined.', 'e_write' => 'The folder cannot be written. Check permissions.',
        'e_folder' => 'The folder has changed: it contains something else. Start over in an empty folder.',
        'e_protection' => 'Your private files would not be protected on this hosting (.htaccess files ignored or rewriting disabled). Ask your host to enable “AllowOverride” and address rewriting.',
        'e_choice' => 'This choice is no longer available. Reload the page.',
        'e_identity' => 'Check the site name, user name (letters, digits, dots, hyphens), e-mail address and password.',
        'e_create' => 'The site could not be created. Nothing was left half done: try again or start over.',
    );
    return $language === 'en' ? $en : $fr;
}

/** Descriptions of the features known to this installer; others are described by the official list. */
function p3i_feature($language, $id, $name, $notes)
{
    $known = array(
        'fr' => array(
            'contact' => array('Formulaire de contact', 'Vos visiteurs vous écrivent sans connaître votre adresse.'),
            'affiliation' => array('Affiliation', 'Ajoute aux articles des produits avec des liens marchands.'),
            'dwl' => array('Téléchargements', 'Propose des fichiers à télécharger.'),
            'insights' => array('Statistiques', 'Compte les visites sans traceur extérieur.'),
            'share' => array('Partage social', 'Boutons pour partager vos pages.'),
        ),
        'en' => array(
            'contact' => array('Contact form', 'Visitors write to you without knowing your address.'),
            'affiliation' => array('Affiliate links', 'Adds products with shop links to your articles.'),
            'dwl' => array('Downloads', 'Offers files for download.'),
            'insights' => array('Statistics', 'Counts visits without any outside tracker.'),
            'share' => array('Social sharing', 'Buttons to share your pages.'),
        ),
    );
    return isset($known[$language][$id]) ? $known[$language][$id] : array($name, $notes);
}

/* ---------- small tools ---------- */

function p3i_value($array, $key, $default)
{
    return is_array($array) && isset($array[$key]) ? $array[$key] : $default;
}

function p3i_post($key)
{
    return isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
}

function p3i_e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

class P3iError extends Exception
{
    /** Extra sentence shown after the message. */
    public $detail = '';
}

function p3i_fail($code, $detail = '')
{
    $error = new P3iError($code);
    $error->detail = $detail;
    throw $error;
}

function p3i_work($path = '')
{
    return __DIR__ . '/' . P3I_WORK . ($path === '' ? '' : '/' . $path);
}

function p3i_write($file, $bytes)
{
    if (@file_put_contents($file, $bytes, LOCK_EX) !== strlen($bytes)) {
        p3i_fail('e_write');
    }
}

/** What the running step has done so far, read by the page while it waits. Never stops the step. */
function p3i_progress($phase, $done, $total)
{
    static $last = 0;
    if ($done > 0 && $done < $total && microtime(true) - $last < 0.2) {
        return;
    }
    $last = microtime(true);
    @file_put_contents(p3i_work('progress'), json_encode(array('p' => $phase, 'd' => $done, 't' => $total)), LOCK_EX);
}

function p3i_mkdir($directory)
{
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        p3i_fail('e_write');
    }
}

/** Removes a path without ever following a link. */
function p3i_remove($path)
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (array_diff(scandir($path), array('.', '..')) as $name) {
        p3i_remove($path . '/' . $name);
    }
    @rmdir($path);
}

/* ---------- state ---------- */

function p3i_load_state()
{
    $file = p3i_work('state.php');
    if (!is_file($file)) {
        return null;
    }
    $json = substr((string) file_get_contents($file), strlen("<?php exit; ?>\n"));
    $state = json_decode($json, true);
    return is_array($state) ? $state : null;
}

function p3i_save_state($state)
{
    $temporary = p3i_work('state.' . bin2hex(random_bytes(6)) . '.php');
    p3i_write($temporary, "<?php exit; ?>\n" . json_encode($state));
    if (!@rename($temporary, p3i_work('state.php'))) {
        @unlink($temporary);
        p3i_fail('e_write');
    }
}

/** Removes only what this installer noted, then its work folder. */
function p3i_reset($state)
{
    foreach (p3i_value($state, 'placed', array()) as $name) {
        if (is_string($name) && $name !== '' && strpos($name, '/') === false && $name !== '..' && $name !== '.') {
            p3i_remove(__DIR__ . '/' . $name);
        }
    }
    foreach (p3i_value($state, 'renamed', array()) as $name) {
        if (is_file(__DIR__ . '/' . $name . '.avant-p3') && !file_exists(__DIR__ . '/' . $name)) {
            @rename(__DIR__ . '/' . $name . '.avant-p3', __DIR__ . '/' . $name);
        }
    }
    p3i_remove_probes($state);
    p3i_remove(p3i_work());
}

function p3i_remove_probes($state)
{
    foreach (p3i_value($state, 'probes', array()) as $path) {
        if (is_string($path) && strpos($path, '..') === false && strpos($path, 'p3-') !== false) {
            p3i_remove(__DIR__ . '/' . $path);
        }
    }
}

function p3i_deposited()
{
    clearstatcache();
    // FTP software may keep the old modification date: take the latest of both.
    return max((int) filectime(__FILE__), (int) filemtime(__FILE__));
}

/** A configuration, or a database holding accounts, closes the installer for good. */
function p3i_site_exists()
{
    if (is_file(__DIR__ . '/var/sys/config.json')) {
        return true;
    }
    foreach (glob(__DIR__ . '/database/*.sqlite') ?: array() as $file) {
        if (is_link($file)) {
            return true;
        }
        if (filesize($file) === 0) {
            continue;
        }
        if (!class_exists('PDO')) {
            return true;
        }
        try {
            $pdo = new PDO('sqlite:' . $file, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
            $table = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
            if ($table !== false && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
                return true;
            }
        } catch (Exception $error) {
            return true;
        }
    }
    return false;
}

/* ---------- network ---------- */

function p3i_allowed_url($url)
{
    $parts = parse_url($url);
    if (!is_array($parts) || p3i_value($parts, 'scheme', '') !== P3I_SCHEME || !isset($parts['host'])) {
        return false;
    }
    foreach (P3I_HOSTS as $host) {
        if ($parts['host'] === $host || ($host[0] === '.' && substr($parts['host'], -strlen($host)) === $host)) {
            return true;
        }
    }
    return false;
}

/** One request, redirections not followed. Returns status, location and body (cut at $maximum + 1). */
function p3i_request($url, $maximum, $report = null)
{
    if (!p3i_allowed_url($url)) {
        p3i_fail('e_download');
    }
    if (function_exists('curl_init') && function_exists('curl_setopt_array') && function_exists('curl_exec')) {
        $body = '';
        $location = '';
        $length = 0;
        $curl = curl_init($url);
        curl_setopt_array($curl, array(
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 60,
            CURLOPT_USERAGENT => 'Portix-P3-Installer', CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$location, &$length) {
                if (stripos($line, 'Location:') === 0) {
                    $location = trim(substr($line, 9));
                } elseif (stripos($line, 'Content-Length:') === 0) {
                    $length = (int) trim(substr($line, 15));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($curl, $chunk) use (&$body, &$length, $maximum, $report) {
                $body .= $chunk;
                if ($report !== null) {
                    $report(strlen($body), $length);
                }
                return strlen($body) > $maximum ? 0 : strlen($chunk);
            },
        ));
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($ok === false && strlen($body) <= $maximum) {
            p3i_fail('e_download');
        }
        return array('status' => $status, 'location' => $location, 'body' => $body);
    }
    $context = stream_context_create(array('http' => array(
        'follow_location' => 0, 'timeout' => 60, 'ignore_errors' => true, 'header' => "User-Agent: Portix-P3-Installer\r\n",
    ), 'ssl' => array('verify_peer' => true, 'verify_peer_name' => true)));
    $handle = @fopen($url, 'rb', false, $context);
    if ($handle === false) {
        p3i_fail('e_download');
    }
    $meta = stream_get_meta_data($handle);
    $length = 0;
    foreach ((array) p3i_value($meta, 'wrapper_data', array()) as $line) {
        if (stripos($line, 'Content-Length:') === 0) {
            $length = (int) trim(substr($line, 15));
        }
    }
    $body = '';
    while (!feof($handle) && strlen($body) <= $maximum) {
        $chunk = (string) fread($handle, 65536);
        $body .= $chunk;
        if ($report !== null && $chunk !== '') {
            $report(strlen($body), $length);
        }
    }
    fclose($handle);
    $status = 0;
    $location = '';
    foreach ((array) p3i_value($meta, 'wrapper_data', array()) as $line) {
        if (preg_match('~^HTTP/\S+\s+(\d+)~', $line, $match)) {
            $status = (int) $match[1];
        } elseif (stripos($line, 'Location:') === 0) {
            $location = trim(substr($line, 9));
        }
    }
    return array('status' => $status, 'location' => $location, 'body' => $body);
}

function p3i_download($url, $maximum, $report = null)
{
    for ($hop = 0; $hop < 5; $hop++) {
        $answer = p3i_request($url, $maximum, $report);
        if ($answer['status'] >= 300 && $answer['status'] < 400 && $answer['location'] !== '') {
            $url = $answer['location'];
            continue;
        }
        if ($answer['status'] !== 200 || strlen($answer['body']) > $maximum) {
            break;
        }
        return $answer['body'];
    }
    p3i_fail('e_download');
}

/** The "latest release" redirection has no hourly limit, unlike the programming interface. */
function p3i_latest()
{
    $answer = p3i_request(P3I_RELEASES . 'latest', 65536);
    if (!preg_match('~/tag/v([0-9]+\.[0-9]+\.[0-9]+)$~', $answer['location'], $match)) {
        p3i_fail('e_latest');
    }
    return $match[1];
}

/** @return string Highest P3 version whose three files sit next to the installer, or ''. */
function p3i_local_version()
{
    $best = '';
    foreach (glob(__DIR__ . '/P3-*.zip') ?: array() as $file) {
        if (preg_match('/^P3-([0-9]+\.[0-9]+\.[0-9]+)\.zip$/', basename($file), $match)
            && is_file(__DIR__ . '/P3-' . $match[1] . '.sha256') && is_file(__DIR__ . '/P3-' . $match[1] . '.sig')
            && ($best === '' || version_compare($match[1], $best, '>'))) {
            $best = $match[1];
        }
    }
    return $best;
}

/* ---------- arrival folder ---------- */

/** @return list of unexpected names; an .htaccess with rewrite rules is reported as ".htaccess". */
function p3i_unexpected($state)
{
    $accepted = array_merge(P3I_WAITING, array(basename(__FILE__), P3I_WORK, '.well-known', 'cgi-bin', 'iisstart.png',
        'favicon.ico', '.htaccess', '.user.ini', '.ftpquota', 'error_log'));
    $mine = p3i_value($state, 'placed', array());
    $found = array();
    foreach (array_diff(scandir(__DIR__), array('.', '..')) as $name) {
        if (in_array($name, $accepted, true) || in_array($name, $mine, true)
            || preg_match('/^P3-[0-9]+\.[0-9]+\.[0-9]+\.(zip|sha256|sig)$/', $name)
            || (substr($name, -9) === '.avant-p3' && in_array(substr($name, 0, -9), P3I_WAITING, true))
            || preg_match('/^p3-probe-[a-f0-9]+$/', $name)) {
            continue;
        }
        $found[] = $name;
    }
    $htaccess = __DIR__ . '/.htaccess';
    // "RewriteEngine On" alone is accepted: it stops the rules of a site in a parent folder.
    if (is_file($htaccess) && !in_array('.htaccess', $mine, true)
        && preg_match('/^\s*Rewrite(Rule|Cond)\b/mi', (string) file_get_contents($htaccess))) {
        $found[] = '.htaccess';
    }
    return $found;
}

/** @return list of array(label, ok, help) */
function p3i_checks($state, $text)
{
    $checks = array(array($text['check_php'] . ' (' . PHP_VERSION . ')', true, ''));
    foreach (array('pdo_sqlite', 'session', 'dom', 'gd', 'iconv', 'fileinfo', 'mbstring', 'zip', 'openssl') as $extension) {
        $checks[] = array(sprintf($text['check_extension'], $extension), extension_loaded($extension), $text['php_help']);
    }
    $checks[] = array($text['check_webp'], function_exists('imagewebp'), $text['php_help']);
    $checks[] = array($text['check_write'], is_writable(__DIR__), $text['e_write']);
    $space = function_exists('disk_free_space') ? @disk_free_space(__DIR__) : false;
    $checks[] = array($text['check_space'], $space === false || $space > 30 * 1048576, '');
    $unexpected = p3i_unexpected($state);
    $help = array();
    if (in_array('.htaccess', $unexpected, true)) {
        $help[] = $text['htaccess_help'];
    }
    $others = array_values(array_diff($unexpected, array('.htaccess')));
    if ($others !== array()) {
        $help[] = sprintf($text['folder_help'], implode(', ', array_slice($others, 0, 8)));
    }
    $checks[] = array($text['check_folder'], $unexpected === array(), implode(' ', $help));
    if (p3i_local_version() !== '') {
        $checks[] = array($text['check_local'], true, '');
    } else {
        $reachable = false;
        try {
            p3i_latest();
            $reachable = true;
        } catch (P3iError $error) {
            // Shown as a failed check.
        }
        $checks[] = array($text['check_network'], $reachable, $text['network_help']);
    }
    return $checks;
}

function p3i_checks_pass($checks)
{
    foreach ($checks as $check) {
        if (!$check[1]) {
            return false;
        }
    }
    return true;
}

/* ---------- archive and official list ---------- */

function p3i_safe_path($path)
{
    if ($path === '' || $path[0] === '/' || strpos($path, '\\') !== false || strpos($path, "\0") !== false || strpos($path, ':') !== false) {
        return false;
    }
    foreach (explode('/', $path) as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            return false;
        }
    }
    return true;
}

/** Same refusals as the P3 updater. @return array relative path => entry index */
function p3i_entries($zip)
{
    $entries = array();
    $total = 0;
    if ($zip->numFiles < 3 || $zip->numFiles > 4000) {
        p3i_fail('e_archive');
    }
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $stat = $zip->statIndex($index);
        $name = is_array($stat) ? (string) $stat['name'] : '';
        $total += is_array($stat) ? (int) $stat['size'] : 0;
        if (strpos($name, 'P3/') !== 0 || $total > 100663296 || (int) p3i_value($stat, 'size', 0) > 12582912) {
            p3i_fail('e_archive');
        }
        if (substr($name, -1) === '/') {
            continue;
        }
        $relative = substr($name, 3);
        $system = 0;
        $attributes = 0;
        $link = $zip->getExternalAttributesIndex($index, $system, $attributes)
            && $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000;
        if (!p3i_safe_path($relative) || isset($entries[$relative]) || $link) {
            p3i_fail('e_archive');
        }
        $entries[$relative] = $index;
    }
    return $entries;
}

function p3i_open_archive()
{
    $zip = new ZipArchive();
    if ($zip->open(p3i_work('p3.zip')) !== true) {
        p3i_fail('e_archive');
    }
    return $zip;
}

/** Downloads (or takes) the archive, proves its origin, and reads what this version of P3 expects. */
function p3i_prepare($state)
{
    $local = p3i_local_version();
    $version = $local !== '' ? $local : p3i_latest();
    $name = 'P3-' . $version;
    if ($local !== '') {
        $checksum = (string) file_get_contents(__DIR__ . '/' . $name . '.sha256', false, null, 0, 512);
        $signature = (string) file_get_contents(__DIR__ . '/' . $name . '.sig', false, null, 0, 1025);
        $archive = (string) file_get_contents(__DIR__ . '/' . $name . '.zip');
    } else {
        $base = P3I_RELEASES . 'download/v' . $version . '/' . $name;
        $checksum = p3i_download($base . '.sha256', 512);
        $signature = p3i_download($base . '.sig', 1024);
        $archive = p3i_download($base . '.zip', 62914560, function ($done, $total) {
            p3i_progress('download', $done, $total);
        });
    }
    if (!preg_match('/\A([a-f0-9]{64})  ' . preg_quote($name . '.zip', '/') . '\r?\n?\z/', $checksum, $match)
        || openssl_verify($match[1] . '  ' . $name . ".zip\n", $signature, P3I_KEY, OPENSSL_ALGO_SHA256) !== 1
        || !hash_equals($match[1], hash('sha256', $archive))) {
        p3i_fail('e_signature');
    }
    p3i_write(p3i_work('p3.zip'), $archive);

    // Nothing inside was used before this point.
    $zip = p3i_open_archive();
    $entries = p3i_entries($zip);
    if (!isset($entries['VERSION']) || trim($zip->getFromIndex($entries['VERSION'])) !== $version) {
        p3i_fail('e_archive');
    }
    if (!isset($entries['src/Installation/install-protocol.json'])) {
        p3i_fail('e_too_old');
    }
    $protocol = json_decode($zip->getFromIndex($entries['src/Installation/install-protocol.json']), true);
    if (p3i_value($protocol, 'protocol', 0) !== P3I_PROTOCOL || !is_array(p3i_value($protocol, 'optional_modules', null))) {
        p3i_fail('e_too_new');
    }
    $optional = $protocol['optional_modules'];
    $core = array();
    foreach ($entries as $relative => $index) {
        if (preg_match('~^var/modules/([^/]+)/desc\.xml$~', $relative, $folder) && !isset($optional[$folder[1]])
            && preg_match('~<Prefix>\s*([^<\s]+)\s*</Prefix>~', (string) $zip->getFromIndex($index), $prefix)) {
            $core[] = $prefix[1];
        }
    }
    $zip->close();

    $state['version'] = $version;
    $state['optional'] = $optional;
    $state['core'] = $core;
    $state['offline'] = $local !== '';
    @unlink(p3i_work('catalogue.json'));
    if (!$state['offline']) {
        try {
            p3i_write(p3i_work('catalogue.json'), p3i_catalogue_payload(p3i_download(P3I_CATALOGUE . 'catalogue.json', 1048576)));
        } catch (P3iError $error) {
            // The archive alone is enough to install.
            $state['offline'] = true;
        }
    }
    return $state;
}

/** Signature first: the signed list is returned only once proven to come from the publisher. */
function p3i_catalogue_payload($envelope)
{
    $outer = json_decode($envelope, true);
    $payload = p3i_value($outer, 'payload', null);
    $signature = base64_decode((string) p3i_value($outer, 'signature', ''), true);
    $list = is_string($payload) ? json_decode($payload, true) : null;
    $serial = p3i_value($list, 'serial', null);
    if (p3i_value($outer, 'format', null) !== 1 || !is_int($serial) || $signature === false
        || openssl_verify(hash('sha256', $payload) . '  P3-catalogue-' . $serial . ".json\n", $signature, P3I_KEY, OPENSSL_ALGO_SHA256) !== 1
        || p3i_value($list, 'schema', null) !== 2 || !is_array(p3i_value($list, 'packages', null))) {
        p3i_fail('e_signature');
    }
    return $payload;
}

/** @return array('modules' => id => entry, 'themes' => id => entry) */
function p3i_offer($state)
{
    $modules = array();
    $themes = array();
    if ($state['offline']) {
        $zip = p3i_open_archive();
        $entries = p3i_entries($zip);
        foreach ($state['optional'] as $folder => $id) {
            if (isset($entries['var/modules/' . $folder . '/desc.xml'])) {
                $xml = (string) $zip->getFromIndex($entries['var/modules/' . $folder . '/desc.xml']);
                preg_match('~<Name>\s*([^<]+?)\s*</Name>~', $xml, $name);
                $modules[$id] = array('name' => p3i_value($name, 1, $id), 'notes' => '', 'folder' => $folder);
            }
        }
        foreach ($entries as $relative => $index) {
            if (preg_match('~^var/templates/([a-z0-9-]+)/theme\.json$~', $relative, $match) && $match[1] !== 'shared') {
                $manifest = json_decode($zip->getFromIndex($index), true);
                $preview = 'var/admin/theme-previews/' . $match[1] . '.webp';
                $themes[$match[1]] = array('name' => (string) p3i_value($manifest, 'name', $match[1]),
                    'preview' => isset($entries[$preview]) ? base64_encode($zip->getFromIndex($entries[$preview])) : '');
            }
        }
        $zip->close();
    } else {
        $list = json_decode((string) file_get_contents(p3i_work('catalogue.json')), true);
        foreach ($list['packages'] as $package) {
            $kind = p3i_value($package, 'kind', '');
            $id = (string) p3i_value($package, 'id', '');
            $version = (string) p3i_value($package, 'version', '');
            if (!in_array($kind, array('module', 'theme'), true) || !preg_match('/\A[A-Za-z0-9_-]+\z/', $id)
                || p3i_value($package, 'file', '') !== 'P3-' . $kind . '-' . $id . '-' . $version . '.zip'
                || !preg_match('/\A[a-f0-9]{64}\z/', (string) p3i_value($package, 'sha256', ''))
                || !is_int(p3i_value($package, 'size', null))
                || version_compare($state['version'], (string) p3i_value($package, 'p3_min', '999'), '<')
                || (isset($package['p3_max']) && version_compare($state['version'], $package['p3_max'], '>'))
                || version_compare(PHP_VERSION, (string) p3i_value($package, 'php_min', '999'), '<')
                || ($kind === 'module' && in_array($id, $state['core'], true))
                || ($kind === 'theme' && in_array($id, P3I_SKIPPED_THEMES, true))) {
                continue;
            }
            if ($kind === 'module') {
                if (!isset($modules[$id]) || version_compare($version, $modules[$id]['version'], '>')) {
                    $modules[$id] = $package;
                }
            } elseif (!isset($themes[$id]) || version_compare($version, $themes[$id]['version'], '>')) {
                $themes[$id] = $package;
            }
        }
    }
    uksort($modules, function ($a, $b) {
        return $a === 'contact' ? -1 : ($b === 'contact' ? 1 : strcmp($a, $b));
    });
    uksort($themes, function ($a, $b) {
        return $a === 'modern' ? -1 : ($b === 'modern' ? 1 : strcmp($a, $b));
    });
    return array('modules' => $modules, 'themes' => $themes);
}

/* ---------- installation steps ---------- */

function p3i_step_packages($state)
{
    if ($state['offline']) {
        return $state;
    }
    $offer = p3i_offer($state);
    p3i_mkdir(p3i_work('packages'));
    $wanted = array();
    foreach ($state['modules'] as $id) {
        $wanted[] = p3i_value($offer['modules'], $id, null);
    }
    $wanted[] = p3i_value($offer['themes'], $state['theme'], null);
    $total = 0;
    foreach ($wanted as $package) {
        $total += $package === null ? 0 : $package['size'];
    }
    $done = 0;
    $packages = array();
    foreach ($wanted as $package) {
        if ($package === null) {
            p3i_fail('e_choice');
        }
        $file = p3i_work('packages/' . $package['file']);
        if (!is_file($file) || !hash_equals($package['sha256'], hash_file('sha256', $file))) {
            $bytes = p3i_download(P3I_CATALOGUE . 'archives/' . rawurlencode($package['file']), $package['size'], function ($received) use ($done, $total) {
                p3i_progress('download', $done + $received, $total);
            });
            if (strlen($bytes) !== $package['size'] || !hash_equals($package['sha256'], hash('sha256', $bytes))) {
                p3i_fail('e_signature');
            }
            p3i_write($file, $bytes);
        }
        $done += $package['size'];
        p3i_progress('download', $done, $total);
        $packages[] = array('kind' => $package['kind'], 'id' => $package['id'], 'version' => $package['version'], 'path' => $file);
    }
    $state['packages'] = $packages;
    return $state;
}

function p3i_step_extract($state)
{
    if (!empty($state['placed'])) {
        return $state;
    }
    $target = p3i_work('site');
    p3i_remove($target);
    p3i_mkdir($target);
    $zip = p3i_open_archive();
    $entries = p3i_entries($zip);
    $count = 0;
    foreach ($entries as $relative => $index) {
        p3i_progress('extract', ++$count, count($entries));
        if (preg_match('~^var/modules/([^/]+)/~', $relative, $match) && isset($state['optional'][$match[1]])
            && !($state['offline'] && in_array($state['optional'][$match[1]], $state['modules'], true))) {
            continue;
        }
        if (preg_match('~^var/templates/([^/]+)/~', $relative, $match) && $match[1] !== 'shared'
            && !($state['offline'] && $match[1] === $state['theme'])) {
            continue;
        }
        p3i_mkdir(dirname($target . '/' . $relative));
        p3i_write($target . '/' . $relative, (string) $zip->getFromIndex($index));
    }
    $zip->close();
    return $state;
}

/** Moves the files in; every name is noted first, so that starting over removes exactly those. */
function p3i_step_place($state)
{
    if (!empty($state['ready'])) {
        return $state;
    }
    if (p3i_unexpected($state) !== array()) {
        p3i_fail('e_folder');
    }
    foreach (P3I_WAITING as $page) {
        if (is_file(__DIR__ . '/' . $page) && !in_array($page, $state['placed'], true)) {
            $state['renamed'][] = $page;
            p3i_save_state($state);
            @rename(__DIR__ . '/' . $page, __DIR__ . '/' . $page . '.avant-p3');
        }
    }
    // Kept for the very end: the host's rules and the installer built into P3.
    $last = array('.htaccess', 'web.config', 'install.php');
    foreach (array_diff(scandir(p3i_work('site')), array('.', '..'), $last) as $name) {
        if (file_exists(__DIR__ . '/' . $name)) {
            if (in_array($name, $state['placed'], true)) {
                continue;
            }
            if ($name === '.htaccess' || is_dir(__DIR__ . '/' . $name)) {
                p3i_fail('e_folder');
            }
        }
        $state['placed'][] = $name;
        p3i_save_state($state);
        if (!@rename(p3i_work('site/' . $name), __DIR__ . '/' . $name)) {
            p3i_fail('e_write');
        }
    }
    $state['ready'] = true;
    return $state;
}

/** The folder of the installer as a web address, "/" at the root of a site; empty if unusable. */
function p3i_web_folder()
{
    $folder = rtrim(str_replace('\\', '/', dirname((string) p3i_value($_SERVER, 'SCRIPT_NAME', ''))), '/') . '/';
    return preg_match('~^/([A-Za-z0-9._-]+/)*$~', $folder) ? $folder : '';
}

/**
 * P3's rules. Some shared hosts (LWS sub-domains) cannot follow a relative rewrite target:
 * with $folder, the targets become addresses from the root of the site.
 */
function p3i_rules($rules, $folder)
{
    if ($folder === '') {
        return $rules;
    }
    return "# P3 installer: this host needs full rewrite targets. Change them if the site moves.\n"
        . preg_replace('~^([ \t]*RewriteRule[ \t]+\S+[ \t]+)index\.php([ \t]+\[)~m', '${1}' . $folder . 'index.php${2}', $rules);
}

/** The visitor's browser must be refused the private files before any data exists. */
function p3i_step_probe($state)
{
    p3i_remove_probes($state);
    $random = bin2hex(random_bytes(8));
    $probe = 'p3-probe-' . $random . 'a';
    $second = 'p3-probe-' . $random . 'b';
    $witness = 'p3-witness-' . $random . '.txt';
    $state['probes'] = array($probe, 'database/' . $witness, 'var/private/' . $witness, $second);
    p3i_save_state($state);
    $host = is_file(__DIR__ . '/.htaccess') ? file_get_contents(__DIR__ . '/.htaccess') . "\n" : '';
    p3i_mkdir(__DIR__ . '/' . $probe . '/database');
    p3i_write(__DIR__ . '/' . $probe . '/.htaccess', $host . file_get_contents(p3i_work('site/.htaccess')));
    p3i_write(__DIR__ . '/' . $probe . '/index.php', "<?php echo 'p3-route-ok';\n");
    p3i_write(__DIR__ . '/' . $probe . '/public.txt', 'p3-public');
    p3i_write(__DIR__ . '/' . $probe . '/database/.htaccess', file_get_contents(__DIR__ . '/database/.htaccess'));
    p3i_write(__DIR__ . '/' . $probe . '/database/secret.txt', 'p3-secret');
    p3i_mkdir(__DIR__ . '/' . $probe . '/tools');
    p3i_write(__DIR__ . '/' . $probe . '/tools/secret.txt', 'p3-secret');
    // Same rules with full targets, in case this host cannot follow the relative ones.
    p3i_mkdir(__DIR__ . '/' . $second);
    $folder = p3i_web_folder();
    p3i_write(__DIR__ . '/' . $second . '/.htaccess', $host . p3i_rules((string) file_get_contents(p3i_work('site/.htaccess')), $folder === '' ? '' : $folder . $second . '/'));
    p3i_write(__DIR__ . '/' . $second . '/index.php', "<?php echo 'p3-route-ok';\n");
    p3i_write(__DIR__ . '/database/' . $witness, 'p3-secret');
    p3i_write(__DIR__ . '/var/private/' . $witness, 'p3-secret');
    return $state;
}

function p3i_probe_urls($state)
{
    $probe = $state['probes'][0];
    return array(
        'public' => $probe . '/public.txt', 'route' => $probe . '/login.html', 'route2' => $state['probes'][3] . '/login.html',
        'folder' => $probe . '/tools/secret.txt', 'probe' => $probe . '/database/secret.txt',
        'database' => $state['probes'][1], 'private' => $state['probes'][2],
    );
}

function p3i_step_probed($state, $answers, $codes)
{
    $answers = is_array($answers) ? $answers : array();
    $text = function ($key) use ($answers) {
        return isset($answers[$key]) && is_string($answers[$key]) ? $answers[$key] : null;
    };
    $direct = strpos((string) $text('route'), 'p3-route-ok') !== false;
    $full = !$direct && strpos((string) $text('route2'), 'p3-route-ok') !== false;
    // The first failed check is the one named to the visitor.
    $failed = '';
    if ($text('public') !== 'p3-public') {
        $failed = 'public';
    }
    foreach (array('folder', 'probe', 'database', 'private') as $key) {
        if ($failed === '' && ($text($key) === null || strpos($text($key), 'p3-secret') !== false)) {
            $failed = $key;
        }
    }
    if ($failed === '' && !$direct && !$full) {
        $failed = 'route';
    }
    p3i_remove_probes($state);
    $state['probes'] = array();
    $state['protected'] = $failed === '';
    $state['rewrite_folder'] = $full ? p3i_web_folder() : '';
    p3i_save_state($state);
    if ($failed !== '') {
        $code = is_array($codes) && isset($codes[$failed]) ? (int) $codes[$failed] : 0;
        $names = array('public' => 'probe_public', 'route' => 'probe_route', 'folder' => 'probe_folder', 'probe' => 'probe_database',
            'database' => 'probe_database', 'private' => 'probe_private');
        $words = p3i_texts(p3i_value($state, 'language', 'fr'));
        p3i_fail('e_protection', sprintf($words['probe_failed'], $words[$names[$failed]], $code));
    }
    return $state;
}

/** Creates the site, then puts in place what closes the installation. */
function p3i_step_create($state)
{
    if (empty($state['ready']) || empty($state['protected'])) {
        p3i_fail('e_create');
    }
    $password = p3i_post('admin_password');
    require __DIR__ . '/bootstrap/autoload.php';
    $preflight = new Portix\Installation\EnvironmentPreflight(__DIR__, $state['language']);
    $result = $preflight->run();
    if (!$result['ok']) {
        p3i_fail('e_write');
    }
    try {
        $installer = new Portix\Installation\SiteInstaller();
        $installer->install(__DIR__, array(
            'language' => $state['language'], 'title' => p3i_post('title'), 'admin_pseudo' => p3i_post('admin_pseudo'),
            'admin_email' => p3i_post('admin_email'), 'admin_password' => $password, 'theme' => $state['theme'],
            'packages' => p3i_value($state, 'packages', array()),
        ));
    } catch (Throwable $error) {
        error_log('P3 installer: ' . $error);
        p3i_fail(in_array($error->getMessage(), array('install_identity_invalid', 'install_account_invalid'), true) ? 'e_identity' : 'e_create');
    }

    foreach (array('install.php', 'web.config') as $name) {
        if (is_file(p3i_work('site/' . $name)) && !file_exists(__DIR__ . '/' . $name)) {
            @rename(p3i_work('site/' . $name), __DIR__ . '/' . $name);
        }
    }
    $rules = p3i_rules((string) file_get_contents(p3i_work('site/.htaccess')), p3i_value($state, 'rewrite_folder', ''));
    if (is_file(__DIR__ . '/.htaccess')) {
        $rules = rtrim((string) file_get_contents(__DIR__ . '/.htaccess')) . "\n\n" . $rules;
    }
    p3i_write(__DIR__ . '/.htaccess', $rules);
}

/* ---------- pages ---------- */

function p3i_page($language, $body, $script = '')
{
    $text = p3i_texts($language);
    $nonce = base64_encode(random_bytes(16));
    header("Content-Security-Policy: default-src 'self'; style-src 'unsafe-inline'; img-src 'self' data:; script-src 'nonce-" . $nonce . "'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="' . ($language === 'en' ? 'en' : 'fr') . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
        . '<title>' . p3i_e($text['title']) . '</title><style>'
        . ':root{color-scheme:light}body{font:16px/1.55 system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:0 1rem;color:#17202a;background:#fff}'
        . 'h1,h2{line-height:1.2}fieldset{border:1px solid #778493;border-radius:.6rem;margin:1rem 0;padding:1rem}label{display:block;margin:.8rem 0}'
        . 'input[type=text],input[type=email],input[type=password]{display:block;width:100%;box-sizing:border-box;padding:.7rem;margin-top:.25rem;border:1px solid #657383;border-radius:.35rem;font:inherit}'
        . 'button,.button{display:inline-block;min-height:44px;box-sizing:border-box;padding:.7rem 1.2rem;border:1px solid #315f86;border-radius:.4rem;background:#e9f3fb;color:#173c5b;font:inherit;font-weight:700;text-decoration:none;cursor:pointer;margin:.25rem .25rem 0 0}'
        . '.error{background:#fdecec;color:#7a1616;border:1px solid #bd5656;padding:1rem;border-radius:.5rem}.success{background:#eaf7ed;color:#174d25;border:1px solid #5e946b;padding:1rem;border-radius:.5rem}'
        . 'ul.checks{list-style:none;padding:0;display:grid;gap:.4rem}ul.checks li{padding:.5rem .75rem;border-radius:.4rem;border:1px solid #82ad8b;background:#edf8ef}ul.checks li.no{border-color:#c87070;background:#fdecec}'
        . '.themes{display:grid;grid-template-columns:repeat(auto-fill,minmax(12rem,1fr));gap:.75rem}.themes label{border:2px solid #aeb8c2;border-radius:.6rem;padding:.5rem;margin:0;cursor:pointer}'
        . '.themes img{display:block;width:100%;height:auto;border-radius:.35rem}.themes label:has(input:checked){border-color:#315f86;background:#e9f3fb}'
        . '.bar p{margin:.8rem 0 .25rem}.bar progress{display:block;width:100%;height:1rem;accent-color:#315f86}'
        . '#progress li.now{font-weight:700}#progress li.ok::after{content:" ✓"}[hidden]{display:none}'
        . '</style></head><body><h1>' . p3i_e($text['title']) . '</h1>' . $body;
    if ($script !== '') {
        echo '<script nonce="' . $nonce . '">' . $script . '</script>';
    }
    echo '</body></html>';
}

function p3i_message($language, $key, $status)
{
    http_response_code($status);
    $text = p3i_texts($language);
    if (in_array(p3i_post('a'), p3i_steps(), true)) {
        p3i_json(array('ok' => false, 'error' => $text[$key]));
        return;
    }
    p3i_page($language, '<p class="error" role="alert">' . p3i_e($text[$key]) . '</p>');
}

function p3i_form($action, $token, $inner, $extra = '')
{
    return '<form method="post"' . $extra . '><input type="hidden" name="a" value="' . p3i_e($action) . '">'
        . '<input type="hidden" name="k" value="' . p3i_e($token) . '">' . $inner . '</form>';
}

/** A named bar with its percentage; without a value it only shows that work goes on. */
function p3i_bar($id, $label)
{
    return '<div id="' . $id . '" class="bar" hidden><p><strong>' . p3i_e($label) . '</strong> <span></span></p><progress max="100" aria-label="' . p3i_e($label) . '"></progress></div>';
}

function p3i_bar_script($text)
{
    $units = array('of' => $text['bar_of'], 'unit' => $text['bar_unit'], 'small' => $text['bar_unit_small']);
    return 'var U=' . json_encode($units, JSON_HEX_TAG | JSON_HEX_AMP) . ';' . <<<'JS'
function bar(id,percent,detail){
  var box=document.getElementById(id),p=box.querySelector('progress');box.hidden=false;
  if(percent===null){p.removeAttribute('value');box.querySelector('span').textContent=detail||'';return;}
  p.value=percent;box.querySelector('span').textContent=Math.floor(percent)+' %'+(detail?' ('+detail+')':'');
}
function size(bytes,whole){
  var small=whole<1048576,digits=small?0:1;
  return (bytes/(small?1024:1048576)).toLocaleString(document.documentElement.lang,{minimumFractionDigits:digits,maximumFractionDigits:digits})+' '+(small?U.small:U.unit);
}
function downloaded(id,p){bar(id,p.t>0?Math.min(100,100*p.d/p.t):null,p.t>0?size(p.d,p.t)+' '+U.of+' '+size(p.t,p.t):size(p.d,p.d));}
function watch(phase,update){
  var on=true;
  (async function(){
    while(on){
      try{var r=await fetch(location.pathname+'?progress=1',{cache:'no-store',credentials:'same-origin',signal:AbortSignal.timeout?AbortSignal.timeout(1000):null});var p=await r.json();if(on&&p.p===phase)update(p);}catch(e){}
      await new Promise(function(next){setTimeout(next,300);});
    }
  })();
  return function(){on=false;};
}
JS;
}

function p3i_screen($state, $token, $error)
{
    $language = p3i_value($state, 'language', 'fr');
    $text = p3i_texts($language);
    $alert = $error === '' ? '' : '<p class="error" role="alert">' . p3i_e(p3i_value($text, $error, $text['e_create'])) . '</p>';
    $screen = p3i_value($state, 'screen', 'language');
    if ($screen === 'language') {
        $browser = strtolower(substr((string) p3i_value($_SERVER, 'HTTP_ACCEPT_LANGUAGE', 'fr'), 0, 2));
        $body = '<h2>Choisissez la langue · Choose your language</h2>';
        foreach (array('fr' => 'Français', 'en' => 'English') as $code => $name) {
            $body .= p3i_form('language', $token, '<input type="hidden" name="language" value="' . $code . '"><button lang="' . $code . '"'
                . (($code === 'fr') === ($browser === 'fr') ? ' autofocus' : '') . '>' . $name . '</button>', ' style="display:inline"');
        }
        p3i_page($language, $alert . $body);
        return;
    }
    if ($screen === 'checks') {
        $checks = p3i_checks($state, $text);
        $body = '<h2>' . p3i_e($text['checks']) . '</h2><ul class="checks">';
        foreach ($checks as $check) {
            $body .= '<li' . ($check[1] ? '' : ' class="no"') . '><strong>' . ($check[1] ? '✓ ' : '✗ ') . p3i_e($check[0]) . '</strong> — '
                . p3i_e($text[$check[1] ? 'ok' : 'fail']) . (!$check[1] && $check[2] !== '' ? '<br>' . p3i_e($check[2]) : '') . '</li>';
        }
        $body .= '</ul>';
        if (p3i_checks_pass($checks)) {
            $body .= p3i_form('prepare', $token, '<button>' . p3i_e($text['continue']) . '</button><p id="wait" hidden>' . p3i_e($text['preparing']) . '</p>', ' id="prepare"')
                . p3i_bar('download', $text['bar_download']) . '<p id="error" class="error" role="alert" hidden></p>';
        } else {
            $body .= p3i_form('recheck', $token, '<button>' . p3i_e($text['recheck']) . '</button>');
        }
        $script = p3i_bar_script($text) . 'var E=' . json_encode($text['e_download'], JSON_HEX_TAG | JSON_HEX_AMP) . ';' . <<<'JS'
var f=document.getElementById('prepare');
if(f)f.addEventListener('submit',async function(event){
  event.preventDefault();
  var button=f.querySelector('button'),wait=document.getElementById('wait'),error=document.getElementById('error');
  button.disabled=true;wait.hidden=false;error.hidden=true;bar('download',null);
  var stop=watch('download',function(p){downloaded('download',p);});
  try{
    var data=new FormData(f);data.append('wait','1');
    var answer=await (await fetch(location.pathname,{method:'POST',body:data,credentials:'same-origin'})).json();
    if(!answer.ok)throw new Error(answer.error);
    stop();bar('download',100);location.assign(location.pathname);
  }catch(e){
    stop();error.textContent=e instanceof TypeError||e instanceof SyntaxError?E:e.message;error.hidden=false;
    button.disabled=false;wait.hidden=true;document.getElementById('download').hidden=true;
  }
});
JS;
        p3i_page($language, $alert . $body, $script);
        return;
    }
    if ($screen === 'choices') {
        $offer = p3i_offer($state);
        $inner = $state['offline'] ? '<p>' . p3i_e($text['offline']) . '</p>' : '';
        if ($offer['modules'] !== array()) {
            $inner .= '<fieldset><legend>' . p3i_e($text['features']) . '</legend><p>' . p3i_e($text['features_help']) . '</p>';
            foreach ($offer['modules'] as $id => $entry) {
                $feature = p3i_feature($language, $id, (string) $entry['name'], (string) p3i_value($entry, 'notes', ''));
                $checked = isset($state['modules']) ? in_array($id, $state['modules'], true) : $id === 'contact';
                $inner .= '<label><input type="checkbox" name="modules[]" value="' . p3i_e($id) . '"' . ($checked ? ' checked' : '') . '> <strong>'
                    . p3i_e($feature[0]) . '</strong>' . ($feature[1] !== '' ? ' — ' . p3i_e($feature[1]) : '') . '</label>';
            }
            $inner .= '</fieldset>';
        }
        $chosen = p3i_value($state, 'theme', isset($offer['themes']['modern']) ? 'modern' : key($offer['themes']));
        $inner .= '<fieldset><legend>' . p3i_e($text['theme']) . '</legend><div class="themes">';
        foreach ($offer['themes'] as $id => $entry) {
            $preview = (string) p3i_value($entry, 'preview', '');
            $image = strlen($preview) <= 100000 && preg_match('~\A[A-Za-z0-9+/=]{20,}+\z~', $preview) ? '<img src="data:image/webp;base64,' . $preview . '" alt="">' : '';
            $inner .= '<label>' . $image . '<input type="radio" name="theme" required value="' . p3i_e($id) . '"'
                . ($chosen === $id ? ' checked' : '') . '> ' . p3i_e($entry['name']) . '</label>';
        }
        $inner .= '</div></fieldset><button>' . p3i_e($text['continue']) . '</button>';
        p3i_page($language, $alert . '<h2>' . p3i_e($text['choices']) . '</h2>' . p3i_form('choose', $token, $inner));
        return;
    }
    $inner = '<fieldset id="fields"><legend>' . p3i_e($text['site']) . '</legend>'
        . '<label>' . p3i_e($text['site_title']) . '<input type="text" name="title" required maxlength="150"></label>'
        . '<label>' . p3i_e($text['pseudo']) . '<input type="text" name="admin_pseudo" required pattern="[A-Za-z0-9_.\-]{2,64}" autocomplete="username"></label>'
        . '<label>' . p3i_e($text['email']) . '<input type="email" name="admin_email" required autocomplete="email"></label>'
        . '<label>' . p3i_e($text['password']) . '<input type="password" name="admin_password" required minlength="12" autocomplete="new-password"></label>'
        . '<label>' . p3i_e($text['password2']) . '<input type="password" name="admin_password2" required minlength="12" autocomplete="new-password"></label>'
        . '</fieldset><button id="go">' . p3i_e($text['install']) . '</button>';
    $body = '<noscript><p class="error">' . p3i_e($text['noscript']) . '</p></noscript>'
        . p3i_form('create', $token, $inner, ' id="site"')
        . ($state['offline'] ? '' : p3i_bar('download', $text['bar_download']))
        . p3i_bar('install', $text['bar_install'])
        . '<ol id="progress" hidden>';
    foreach (array('packages', 'extract', 'place', 'probe', 'create') as $step) {
        $body .= '<li id="step-' . $step . '">' . p3i_e($text['step_' . $step]) . '</li>';
    }
    $body .= '</ol><p id="error" class="error" role="alert" hidden></p><div id="done" class="success" hidden></div>'
        . '<div id="after">' . p3i_form('back', $token, '<button>' . p3i_e($text['back']) . '</button>', ' id="back" style="display:inline"')
        . p3i_form('restart', $token, '<button>' . p3i_e($text['restart']) . '</button>', ' style="display:inline"') . '</div>';
    $strings = array();
    foreach (array('mismatch', 'retry', 'install', 'done', 'open', 'login', 'remove', 'login_check', 'e_download') as $key) {
        $strings[$key] = $text[$key];
    }
    $script = p3i_bar_script($text) . 'var T=' . json_encode($strings, JSON_HEX_TAG | JSON_HEX_AMP) . ',K=' . json_encode($token) . ';' . <<<'JS'
var form=document.getElementById('site'),go=document.getElementById('go'),error=document.getElementById('error');
function show(message){error.textContent=message;error.hidden=false;go.disabled=false;go.textContent=T.retry;document.getElementById('after').hidden=false;}
async function call(data){
  data.append('k',K);
  var answer=await fetch(location.pathname,{method:'POST',body:data,credentials:'same-origin'});
  var json=await answer.json();
  if(!json.ok)throw new Error(json.error);
  return json;
}
function step(name){var d=new FormData();d.append('a',name);return d;}
async function fetchAnswer(url){
  try{var r=await fetch(url,{cache:'no-store',credentials:'omit',redirect:'manual'});return {code:r.status,text:r.ok?(await r.text()).slice(0,200):''};}catch(e){return {code:0,text:''};}
}
form.addEventListener('submit',async function(event){
  event.preventDefault();
  error.hidden=true;
  if(form.admin_password.value!==form.admin_password2.value){show(T.mismatch);go.textContent=T.install;return;}
  var create=new FormData(form);create.delete('admin_password2');create.delete('k');
  go.disabled=true;document.getElementById('after').hidden=true;document.getElementById('progress').hidden=false;
  var current='',steps=['packages','extract','place','probe','create'],downloads=document.getElementById('download'),stop=function(){};
  function overall(part){bar('install',Math.min(100,100*(steps.indexOf(current)+part)/steps.length));}
  function mark(name){
    if(current)document.getElementById('step-'+current).className='ok';
    current=name;
    if(name){document.getElementById('step-'+name).className='now';overall(0);}else bar('install',100);
  }
  try{
    mark('packages');
    if(downloads){bar('download',0);stop=watch('download',function(p){downloaded('download',p);if(p.t>0)overall(p.d/p.t);});}
    await call(step('packages'));
    stop();if(downloads)bar('download',100);
    mark('extract');
    stop=watch('extract',function(p){if(p.t>0)overall(p.d/p.t);});
    await call(step('extract'));
    stop();
    mark('place');await call(step('place'));
    mark('probe');var urls=(await call(step('probe'))).urls,probed=step('probed');
    for(var key in urls){var seen=await fetchAnswer(urls[key]);probed.append('answers['+key+']',seen.text);probed.append('codes['+key+']',seen.code);}
    await call(probed);
    mark('create');var result=await call(create);
    mark('');
    var login=(await fetchAnswer('login.html')).text;
    finish(result.removed,login!=='');
  }catch(e){stop();if(current)document.getElementById('step-'+current).className='';show(e instanceof TypeError||e instanceof SyntaxError?T.e_download:e.message);}
});
function finish(removed,loginWorks){
  form.hidden=true;document.getElementById('after').hidden=true;
  var done=document.getElementById('done');done.hidden=false;
  function add(tag,text,href){var el=document.createElement(tag);el.textContent=text;if(href){el.href=href;el.className='button';}done.appendChild(el);}
  add('p',T.done);
  if(!removed)add('p',T.remove);
  if(!loginWorks)add('p',T.login_check);
  add('a',T.open,'./');add('a',T.login,'login.html');
}
JS;
    p3i_page($language, $alert . '<h2>' . p3i_e($text['site']) . '</h2>' . $body, $script);
}

/* ---------- request ---------- */

function p3i_steps()
{
    return array('packages', 'extract', 'place', 'probe', 'probed', 'create');
}

function p3i_json($data)
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data);
}

function p3i_cookie()
{
    return isset($_COOKIE['p3i']) && is_string($_COOKIE['p3i']) ? $_COOKIE['p3i'] : '';
}

function p3i_main()
{
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    // Some shared hosts disable these: calling a disabled function stops PHP.
    if (function_exists('ignore_user_abort')) {
        ignore_user_abort(true);
    }
    if (function_exists('set_time_limit')) {
        @set_time_limit(180);
    }

    $state = p3i_load_state();
    $language = p3i_value($state, 'language', 'fr');
    $post = p3i_value($_SERVER, 'REQUEST_METHOD', 'GET') === 'POST';
    // Asked while a step is running: answered without the lock, and nothing is changed.
    if (!$post && isset($_GET['progress'])) {
        $known = $state !== null && p3i_cookie() !== '' && hash_equals($state['owner'], hash('sha256', p3i_cookie()));
        $progress = $known ? json_decode((string) @file_get_contents(p3i_work('progress')), true) : null;
        p3i_json(is_array($progress) ? $progress : array('p' => ''));
        return;
    }
    if (p3i_site_exists()) {
        p3i_message($language, 'exists', 403);
        return;
    }
    $deposited = p3i_deposited();
    if (time() - $deposited > P3I_LIFETIME) {
        p3i_message($language, 'closed', 403);
        return;
    }
    // A fresh upload of the installer starts everything again.
    if ($state !== null && $deposited > $state['created']) {
        p3i_reset($state);
        $state = null;
    }

    if ($state === null) {
        if ($post) {
            p3i_message($language, 'e_token', 403);
            return;
        }
        // Only one visitor can create the folder: the first one keeps the installation.
        if (!@mkdir(p3i_work(), 0755) && !is_dir(p3i_work())) {
            p3i_message($language, 'e_write', 500);
            return;
        }
        $secret = bin2hex(random_bytes(32));
        // An interrupted first visit left a claim without any state: a new upload clears it.
        if (is_file(p3i_work('claim')) && $deposited > filemtime(p3i_work('claim'))) {
            @unlink(p3i_work('claim'));
        }
        $handle = @fopen(p3i_work('claim'), 'x');
        if ($handle === false) {
            p3i_message($language, 'other', 403);
            return;
        }
        fclose($handle);
        p3i_write(p3i_work('.htaccess'), "Require all denied\n");
        p3i_write(p3i_work('index.html'), '');
        $state = array('created' => time(), 'owner' => hash('sha256', $secret), 'screen' => 'language', 'placed' => array(), 'renamed' => array());
        p3i_save_state($state);
        setcookie('p3i', $secret, array('httponly' => true, 'samesite' => 'Strict',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
    } else {
        $secret = p3i_cookie();
        if ($secret === '' || !hash_equals($state['owner'], hash('sha256', $secret))) {
            p3i_message($language, 'other', 403);
            return;
        }
    }
    $token = hash('sha256', 'page' . $secret);
    if (!$post) {
        p3i_screen($state, $token, '');
        return;
    }
    if (!hash_equals($token, p3i_post('k'))) {
        p3i_message($language, 'e_token', 403);
        return;
    }

    $action = p3i_post('a');
    $json = in_array($action, p3i_steps(), true);
    $error = '';
    $detail = '';
    try {
        if ($json) {
            // One step at a time, even if the page is sent twice.
            $lock = fopen(p3i_work('lock'), 'c');
            if ($lock === false || !flock($lock, LOCK_EX)) {
                p3i_fail('e_write');
            }
            $state = p3i_load_state();
            if (p3i_value($state, 'screen', '') !== 'site') {
                p3i_fail('e_token');
            }
            $answer = array('ok' => true);
            @unlink(p3i_work('progress'));
            if ($action === 'packages') {
                $state = p3i_step_packages($state);
            } elseif ($action === 'extract') {
                $state = p3i_step_extract($state);
            } elseif ($action === 'place') {
                $state = p3i_step_place($state);
            } elseif ($action === 'probe') {
                $state = p3i_step_probe($state);
                $answer['urls'] = p3i_probe_urls($state);
            } elseif ($action === 'probed') {
                $state = p3i_step_probed($state, isset($_POST['answers']) ? $_POST['answers'] : null, isset($_POST['codes']) ? $_POST['codes'] : null);
            } else {
                p3i_step_create($state);
                // Windows cannot remove a file that is still open.
                flock($lock, LOCK_UN);
                fclose($lock);
                p3i_remove(p3i_work());
                $answer['removed'] = @unlink(__FILE__);
                p3i_json($answer);
                return;
            }
            p3i_save_state($state);
            p3i_json($answer);
            return;
        }
        if ($action === 'prepare') {
            @unlink(p3i_work('progress'));
        }
        if ($action === 'restart') {
            p3i_reset($state);
            header('Location: ' . basename(__FILE__), true, 303);
            return;
        }
        if ($action === 'language') {
            $state['language'] = p3i_post('language') === 'en' ? 'en' : 'fr';
            $state['screen'] = 'checks';
        } elseif ($action === 'prepare' && $state['screen'] === 'checks') {
            if (!p3i_checks_pass(p3i_checks($state, p3i_texts($state['language'])))) {
                p3i_fail('e_folder');
            }
            $state = p3i_prepare($state);
            $state['screen'] = 'choices';
        } elseif ($action === 'choose' && $state['screen'] === 'choices') {
            $offer = p3i_offer($state);
            $modules = isset($_POST['modules']) && is_array($_POST['modules']) ? $_POST['modules'] : array();
            $chosen = array();
            foreach ($modules as $id) {
                if (!is_string($id) || !isset($offer['modules'][$id])) {
                    p3i_fail('e_choice');
                }
                $chosen[] = $id;
            }
            if (!isset($offer['themes'][p3i_post('theme')])) {
                p3i_fail('e_choice');
            }
            $state['modules'] = $chosen;
            $state['theme'] = p3i_post('theme');
            $state['screen'] = 'site';
        } elseif ($action === 'back' && $state['screen'] === 'site' && empty($state['placed'])) {
            $state['screen'] = 'choices';
        }
        p3i_save_state($state);
        // The page that shows a progress bar sends the form itself and waits for this answer.
        if (p3i_post('wait') === '1') {
            p3i_json(array('ok' => true));
            return;
        }
        // Redirect, so that reloading the page never sends the form again.
        header('Location: ' . basename(__FILE__), true, 303);
        return;
    } catch (P3iError $failure) {
        $error = $failure->getMessage();
        $detail = $failure->detail;
    } catch (Throwable $failure) {
        error_log('P3 installer: ' . $failure);
        $error = 'e_create';
    }
    if ($json || p3i_post('wait') === '1') {
        $text = p3i_texts(p3i_value($state, 'language', 'fr'));
        p3i_json(array('ok' => false, 'error' => trim(p3i_value($text, $error, $text['e_create']) . ' ' . $detail)));
        return;
    }
    p3i_screen($state, $token, $error);
}

/** Says what stopped the installer, instead of the server's bare "error 500". */
function p3i_crash($message)
{
    $message = str_replace(__DIR__ . DIRECTORY_SEPARATOR, '', (string) strtok((string) $message, "\n"));
    error_log('P3 installer: ' . $message);
    $french = 'Le serveur a arrêté l’installeur. Copiez ce message pour obtenir de l’aide : ';
    $english = 'The server stopped the installer. Copy this message to get help: ';
    if (in_array(p3i_post('a'), p3i_steps(), true) || p3i_post('wait') === '1') {
        p3i_json(array('ok' => false, 'error' => $french . $message . ' / ' . $english . $message));
        return;
    }
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
    }
    echo '<!doctype html><meta charset="utf-8"><title>P3</title><h1>P3</h1><p>' . p3i_e($french . $message)
        . '</p><p lang="en">' . p3i_e($english . $message) . '</p>';
}

register_shutdown_function(function () {
    $error = error_get_last();
    if ($error !== null && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR), true)
        && strpos($error['message'], 'Uncaught ') !== 0) {
        p3i_crash($error['message']);
    }
});
try {
    p3i_main();
} catch (Exception $failure) {
    p3i_crash($failure->getMessage());
} catch (Throwable $failure) {
    p3i_crash($failure->getMessage());
}
