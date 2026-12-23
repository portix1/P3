<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap/autoload.php';
require_once __DIR__ . '/includes/class/security.class.php';

PortixSecurity::sendHeaders();

$texts = [
    'fr' => [
        'title' => 'Installation de P3', 'environment' => 'Vérification de l’environnement',
        'environment_help' => 'P3 prépare automatiquement ses dossiers de travail et vérifie que PHP peut y créer puis supprimer un fichier.',
        'directories' => 'Dossiers et permissions', 'ok' => 'OK', 'fail' => 'Échec',
        'done' => 'Installation terminée.', 'done_help' => 'La base SQLite, la configuration et les dossiers d’écriture ont été contrôlés.',
        'open' => 'Ouvrir P3', 'blocked' => 'L’installation est bloquée tant que tous les prérequis indispensables ne sont pas validés.',
        'blocked_help' => 'Si P3 ne peut pas corriger automatiquement un dossier, donnez à l’utilisateur du serveur Web les droits d’écriture sur ce dossier puis relancez le contrôle.',
        'retry' => 'Réessayer les vérifications', 'intro' => 'Cette procédure crée une installation neuve avec une base SQLite et un premier compte administrateur.',
        'site' => 'Site', 'site_title' => 'Titre', 'language' => 'Langue', 'theme' => 'Thème', 'database' => 'Base SQLite',
        'database_name' => 'Nom de la base (facultatif)',
        'database_help' => 'Laissez vide pour générer un nom. Utilisez des lettres, des chiffres, des tirets ou des soulignements. L’extension .sqlite est ajoutée automatiquement.',
        'admin' => 'Administrateur', 'pseudo' => 'Pseudonyme', 'email' => 'E-mail', 'password' => 'Mot de passe (12 caractères minimum)',
        'submit' => 'Installer P3', 'already' => 'P3 est déjà configuré.', 'open_site' => 'Ouvrir le site',
        'existing_title' => 'L’installation est bloquée : un site P3 existe déjà sur ce serveur.',
        'existing_help' => 'Son fichier de configuration (<code>var/sys/config.json</code>) est introuvable. Restaurez-le depuis votre sauvegarde. Pour une installation neuve, déplacez d’abord l’ancienne base hors du dossier <code>database</code>.',
        'token' => 'Jeton d’installation invalide. Rechargez la page.',
        'environment_changed' => 'L’environnement du serveur ne permet plus l’installation. Corrigez les éléments signalés puis réessayez.',
        'install_identity_invalid' => 'Titre ou pseudonyme administrateur invalide.',
        'install_account_invalid' => 'Une adresse e-mail valide et un mot de passe de 12 caractères minimum sont requis.',
        'install_database_name_invalid' => 'Nom de fichier SQLite invalide.',
        'install_database_failed' => 'Impossible de créer cette base. Choisissez un autre nom ou vérifiez les permissions.',
        'install_database_link' => 'Lien symbolique inattendu pour la base existante.',
        'install_database_exists' => 'Une base SQLite existe déjà. Restaurez sa configuration ou déplacez cette base avant une installation neuve.',
        'install_existing_site' => 'Un site P3 existe déjà sur ce serveur : restaurez sa configuration au lieu de le réinstaller.',
        'install_already_configured' => 'P3 est déjà configuré.', 'install_lock_failed' => 'Impossible de verrouiller l’installation.',
        'install_theme_invalid' => 'Ce thème ne peut pas être utilisé.',
        'failed' => 'L’installation a échoué. Consultez le journal PHP, puis réessayez.',
    ],
    'en' => [
        'title' => 'Install P3', 'environment' => 'Server check',
        'environment_help' => 'P3 prepares its working folders and checks that PHP can create and delete a file in them.',
        'directories' => 'Folders and permissions', 'ok' => 'OK', 'fail' => 'Failed',
        'done' => 'Installation complete.', 'done_help' => 'The SQLite database, the configuration and the writable folders have been checked.',
        'open' => 'Open P3', 'blocked' => 'Installation is blocked until every required item passes.',
        'blocked_help' => 'If P3 cannot fix a folder itself, give the web server user write access to it, then run the check again.',
        'retry' => 'Run the checks again', 'intro' => 'This creates a new site with a SQLite database and a first administrator account.',
        'site' => 'Site', 'site_title' => 'Title', 'language' => 'Language', 'theme' => 'Theme', 'database' => 'SQLite database',
        'database_name' => 'Database name (optional)',
        'database_help' => 'Leave empty to generate a name. Use letters, digits, hyphens or underscores. The .sqlite extension is added for you.',
        'admin' => 'Administrator', 'pseudo' => 'User name', 'email' => 'E-mail', 'password' => 'Password (at least 12 characters)',
        'submit' => 'Install P3', 'already' => 'P3 is already set up.', 'open_site' => 'Open the site',
        'existing_title' => 'Installation is blocked: a P3 site already exists on this server.',
        'existing_help' => 'Its configuration file (<code>var/sys/config.json</code>) cannot be found. Restore it from your backup. For a new installation, first move the old database out of the <code>database</code> folder.',
        'token' => 'Invalid installation token. Reload the page.',
        'environment_changed' => 'The server no longer allows installation. Fix the items shown, then try again.',
        'install_identity_invalid' => 'Invalid site title or administrator user name.',
        'install_account_invalid' => 'A valid e-mail address and a password of at least 12 characters are required.',
        'install_database_name_invalid' => 'Invalid SQLite file name.',
        'install_database_failed' => 'This database could not be created. Choose another name or check permissions.',
        'install_database_link' => 'Unexpected symbolic link for the existing database.',
        'install_database_exists' => 'A SQLite database already exists. Restore its configuration or move it away first.',
        'install_existing_site' => 'A P3 site already exists on this server: restore its configuration instead of installing again.',
        'install_already_configured' => 'P3 is already set up.', 'install_lock_failed' => 'The installation could not be locked.',
        'install_theme_invalid' => 'This theme cannot be used.',
        'failed' => 'Installation failed. Check the PHP log, then try again.',
    ],
];
$requested = $_POST['language'] ?? $_GET['lang'] ?? 'fr';
$language = is_string($requested) && isset($texts[$requested]) ? $requested : 'fr';
$t = $texts[$language];

$preflight = (new Portix\Installation\EnvironmentPreflight(__DIR__, $language))->run();
$error = '';
$installed = false;
$themes = [];
$application = null;

if ($preflight['ok']) {
    /** @var Portix\Core\Application $application */
    $application = require __DIR__ . '/bootstrap/app.php';

    if ($application->configuration()->isInstalled()) {
        exit('<p>' . $t['already'] . ' <a href="./">' . $t['open_site'] . '</a></p>');
    }
    // Configuration absente mais base existante : ne jamais rouvrir l’installation au public.
    if (Portix\Installation\ExistingSiteDetector::found(__DIR__)) {
        http_response_code(403);
        exit('<!doctype html><html lang="' . $language . '"><meta charset="utf-8"><title>' . $t['title'] . '</title>'
            . '<h1>' . $t['title'] . '</h1><p><strong>' . $t['existing_title'] . '</strong></p>'
            . '<p>' . $t['existing_help'] . '</p></html>');
    }

    if (empty($_SESSION['install_token'])) {
        $_SESSION['install_token'] = bin2hex(random_bytes(32));
    }
    $themes = Portix\Installation\SiteInstaller::availableThemes(__DIR__);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            $preflight = (new Portix\Installation\EnvironmentPreflight(__DIR__, $language))->run();
            if (!$preflight['ok']) {
                throw new RuntimeException('environment_changed');
            }
            if (!isset($_POST['token']) || !is_string($_POST['token'])
                || !hash_equals((string) $_SESSION['install_token'], $_POST['token'])) {
                throw new RuntimeException('token');
            }
            $application->database()->close();
            (new Portix\Installation\SiteInstaller())->install(__DIR__, [
                'language' => $language,
                'title' => $_POST['title'] ?? '',
                'admin_pseudo' => $_POST['admin_pseudo'] ?? '',
                'admin_email' => $_POST['admin_email'] ?? '',
                'admin_password' => $_POST['admin_password'] ?? '',
                'database_name' => $_POST['database_name'] ?? '',
                'theme' => $_POST['theme'] ?? ($themes[0] ?? 'modern'),
            ]);
            unset($_SESSION['install_token']);
            $installed = true;
        } catch (Throwable $exception) {
            error_log('P3 : installation : ' . $exception);
            $error = $t[$exception->getMessage()] ?? $t['failed'];
        }
    }
}

function installEscape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @param array{label:string, ok:bool, detail:string} $check */
function installCheckRow(array $check, array $t): string
{
    $class = $check['ok'] ? 'check-ok' : 'check-fail';
    $status = $check['ok'] ? $t['ok'] : $t['fail'];
    $symbol = $check['ok'] ? '✓' : '✗';

    return '<li class="' . $class . '"><strong>' . $symbol . ' ' . installEscape($check['label'])
        . '</strong><span>' . $status . ' — ' . installEscape($check['detail']) . '</span></li>';
}

$posted = static fn (string $key, string $default = ''): string => is_string($_POST[$key] ?? null) ? $_POST[$key] : $default;
?>
<!doctype html>
<html lang="<?= $language ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $t['title'] ?></title>
<style>
:root{color-scheme:light}body{font:16px/1.55 system-ui,sans-serif;max-width:52rem;margin:3rem auto;padding:0 1rem;color:#17202a;background:#fff}h1,h2{line-height:1.2}fieldset{border:1px solid #778493;border-radius:.6rem;margin:1rem 0;padding:1rem}label{display:block;margin:.8rem 0}input,select{display:block;width:100%;box-sizing:border-box;padding:.7rem;margin-top:.25rem;border:1px solid #657383;border-radius:.35rem;font:inherit;background:#fff}button,.button{display:inline-block;min-height:44px;box-sizing:border-box;padding:.7rem 1rem;border:1px solid #315f86;border-radius:.4rem;background:#e9f3fb;color:#173c5b;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}.error{background:#fdecec;color:#7a1616;border:1px solid #bd5656;padding:1rem;border-radius:.5rem}.success{background:#eaf7ed;color:#174d25;border:1px solid #5e946b;padding:1rem;border-radius:.5rem}.preflight{margin:1.5rem 0;padding:1rem;border:1px solid #aeb8c2;border-radius:.6rem;background:#f7f9fb}.check-list{list-style:none;padding:0;margin:0;display:grid;gap:.55rem}.check-list li{padding:.65rem .75rem;border-radius:.4rem;border:1px solid transparent}.check-list strong,.check-list span{display:block}.check-list span{font-size:.92rem;margin-top:.15rem}.check-ok{background:#edf8ef;color:#174d25;border-color:#82ad8b!important}.check-fail{background:#fdecec;color:#7a1616;border-color:#c87070!important}.blocked{font-weight:700;color:#7a1616}.actions{display:flex;gap:.75rem;flex-wrap:wrap;margin-top:1rem}@media(max-width:36rem){body{margin:1.5rem auto}.actions>*{width:100%;text-align:center}}
</style>
</head>
<body>
<p><a href="./install.php?lang=fr" lang="fr">Français</a> · <a href="./install.php?lang=en" lang="en">English</a></p>
<h1><?= $t['title'] ?></h1>

<section class="preflight" aria-labelledby="environment-title">
<h2 id="environment-title"><?= $t['environment'] ?></h2>
<p><?= $t['environment_help'] ?></p>

<h3>PHP</h3>
<ul class="check-list">
<?php foreach ($preflight['checks'] as $check): ?>
<?= installCheckRow($check, $t) ?>
<?php endforeach; ?>
</ul>

<h3><?= $t['directories'] ?></h3>
<ul class="check-list">
<?php foreach ($preflight['directories'] as $check): ?>
<?= installCheckRow($check, $t) ?>
<?php endforeach; ?>
</ul>
</section>

<?php if ($error !== ''): ?>
<p class="error" role="alert"><?= installEscape($error) ?></p>
<?php endif; ?>

<?php if ($installed): ?>
<div class="success" role="status">
<p><strong><?= $t['done'] ?></strong></p>
<p><?= $t['done_help'] ?></p>
<p><a class="button" href="./"><?= $t['open'] ?></a></p>
</div>
<?php elseif (!$preflight['ok']): ?>
<p class="blocked"><?= $t['blocked'] ?></p>
<p><?= $t['blocked_help'] ?></p>
<div class="actions"><a class="button" href="./install.php?lang=<?= $language ?>"><?= $t['retry'] ?></a></div>
<?php else: ?>
<p><?= $t['intro'] ?></p>
<form method="post" action="./install.php">
<input type="hidden" name="token" value="<?= installEscape($_SESSION['install_token']) ?>">
<input type="hidden" name="language" value="<?= $language ?>">
<fieldset>
<legend><?= $t['site'] ?></legend>
<label><?= $t['site_title'] ?>
<input name="title" required maxlength="150" value="<?= installEscape($posted('title', 'P3')) ?>">
</label>
<label><?= $t['theme'] ?>
<select name="theme">
<?php foreach ($themes as $theme): ?>
<option value="<?= installEscape($theme) ?>"<?= $posted('theme') === $theme ? ' selected' : '' ?>><?= installEscape(ucwords(str_replace('-', ' ', $theme))) ?></option>
<?php endforeach; ?>
</select>
</label>
</fieldset>
<fieldset>
<legend><?= $t['database'] ?></legend>
<label><?= $t['database_name'] ?>
<input name="database_name" maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9_\-]{0,63}" aria-describedby="database-name-help" value="<?= installEscape($posted('database_name')) ?>">
</label>
<p id="database-name-help"><?= $t['database_help'] ?></p>
</fieldset>
<fieldset>
<legend><?= $t['admin'] ?></legend>
<label><?= $t['pseudo'] ?>
<input name="admin_pseudo" required pattern="[A-Za-z0-9_.-]{2,64}" autocomplete="username" value="<?= installEscape($posted('admin_pseudo')) ?>">
</label>
<label><?= $t['email'] ?>
<input name="admin_email" type="email" required autocomplete="email" value="<?= installEscape($posted('admin_email')) ?>">
</label>
<label><?= $t['password'] ?>
<input name="admin_password" type="password" minlength="12" required autocomplete="new-password">
</label>
</fieldset>
<button type="submit"><?= $t['submit'] ?></button>
</form>
<?php endif; ?>
</body>
</html>
