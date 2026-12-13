<?php
declare(strict_types=1);

use Portix\Configuration\SettingDefinition;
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

function formCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

try {
    $texts = SettingsForm::texts($root, 'fr');
    $form = new SettingsForm($texts, ['languages' => [['value' => 'fr', 'label' => 'fr'], ['value' => 'en', 'label' => 'en']]], ['bloque']);
    $d = static fn (array $data): SettingDefinition => SettingDefinition::fromArray($data);

    $text = $d(['name' => 'nom', 'type' => 'text', 'required' => true, 'maxlength' => 5]);
    $mail = $d(['name' => 'adresse', 'type' => 'email']);
    $url = $d(['name' => 'lien', 'type' => 'url', 'filters' => ['rtrim_slash']]);
    $image = $d(['name' => 'logo', 'type' => 'image']);
    $number = $d(['name' => 'jours', 'type' => 'number', 'min' => 30, 'max' => 365, 'default' => 365]);
    $toggle = $d(['name' => 'actif', 'type' => 'toggle']);
    $choice = $d(['name' => 'langue', 'type' => 'choice', 'options' => 'languages']);
    $inline = $d(['name' => 'mode', 'type' => 'choice', 'options' => ['daily', 'off']]);
    $pattern = $d(['name' => 'compte', 'type' => 'text', 'filters' => ['ltrim_at'], 'pattern' => '/^[a-z]{1,4}$/']);
    $theme = $d(['name' => 'theme', 'type' => 'theme']);
    $all = [$text, $mail, $url, $image, $number, $toggle, $choice, $inline, $pattern];

    $run = static fn (array $post, array $config = []): array => $form->validate($all, $post, $config);

    $good = $run(['nom' => ' abc ', 'adresse' => 'a@b.test', 'lien' => 'https://x.test/', 'logo' => 'var/a.png', 'jours' => '90',
        'actif' => '1', 'langue' => 'en', 'mode' => 'off', 'compte' => '@ab']);
    formCheck($good['errors'] === [], 'valeurs valides acceptées : ' . json_encode($good['errors']));
    formCheck($good['values'] === ['nom' => 'abc', 'adresse' => 'a@b.test', 'lien' => 'https://x.test', 'logo' => 'var/a.png',
        'jours' => 90, 'actif' => true, 'langue' => 'en', 'mode' => 'off', 'compte' => 'ab'], 'valeurs nettoyées : ' . json_encode($good['values']));

    // Un champ absent de la requête n'est ni renvoyé ni écrasé.
    $partial = $run(['nom' => 'ok']);
    formCheck(array_keys($partial['values']) === ['nom'] && $partial['errors'] === [], 'champ absent : conservé');

    // Une case décochée envoie 0 (champ caché) : elle repasse à faux.
    formCheck($run(['actif' => '0'])['values']['actif'] === false, 'case décochée');

    $cases = [
        'nom' => ['', 'obligatoire'], 'adresse' => ['pas-un-mail', 'e-mail'], 'lien' => ['ftp://x.test', 'adresse'],
        'logo' => ['http://', 'adresse'], 'jours' => ['10', 'nombre'], 'langue' => ['xx', 'choix'], 'mode' => ['maybe', 'choix'],
        'compte' => ['TROP', 'valide'],
    ];
    foreach ($cases as $name => [$value, $why]) {
        $bad = $run([$name => $value]);
        formCheck(isset($bad['errors'][$name]) && $bad['values'] === [] && $bad['errors'][$name] !== '', 'refus (' . $why . ') pour ' . $name);
    }
    formCheck(isset($run(['nom' => 'trop long'])['errors']['nom']) && str_contains($run(['nom' => 'trop long'])['errors']['nom'], '5'), 'longueur maximale annoncée');
    formCheck(isset($run(['jours' => '366'])['errors']['jours']) && isset($run(['jours' => 'abc'])['errors']['jours']), 'bornes et nombre');
    formCheck($run(['jours' => ''])['values']['jours'] === 365, 'nombre vide : valeur par défaut');

    // Thème incompatible : refusé seulement s'il change.
    $themeForm = new SettingsForm($texts, ['theme' => [['value' => 'modern', 'label' => 'M'], ['value' => 'bloque', 'label' => 'B']]], ['bloque']);
    formCheck(isset($themeForm->validate([$theme], ['theme' => 'bloque'], ['theme' => 'modern'])['errors']['theme']), 'thème incompatible refusé');
    formCheck($themeForm->validate([$theme], ['theme' => 'bloque'], ['theme' => 'bloque'])['errors'] === [], 'thème incompatible déjà actif toléré');
    formCheck(isset($themeForm->validate([$theme], ['theme' => 'inconnu'], [])['errors']['theme']), 'thème inconnu refusé');

    // Lignes : la valeur saisie prime sur la configuration, l'erreur et la liste de choix sont portées.
    $rows = $form->rows([$choice, $toggle], ['langue' => 'fr', 'actif' => true], 'page', ['langue' => 'en'], ['langue' => 'Erreur']);
    formCheck($rows[0]['value'] === 'en' && $rows[0]['options'][1]['selected'] === 'selected' && $rows[0]['has_error'] === '1', 'ligne : brouillon, choix, erreur');
    formCheck($rows[1]['checked'] === 'checked' && $rows[1]['is_toggle'] === '1', 'ligne : case cochée');
    $wizard = $form->rows([$d(['name' => 'conftitle', 'key' => 'title', 'type' => 'text'])], ['title' => 'X'], 'wizard');
    formCheck($wizard[0]['label'] === $texts['setting_conftitle_question'], 'assistant : la question remplace le libellé');
    formCheck($form->rows([$d(['name' => 'conftitle', 'key' => 'title', 'type' => 'text'])], ['title' => 'X'])[0]['label'] === $texts['setting_conftitle_label'], 'page : le libellé');

    // Définitions invalides refusées dès la déclaration.
    foreach ([['name' => 'Mauvais Nom'], ['name' => 'ok', 'type' => 'inconnu'], ['name' => 'ok', 'filters' => ['magie']],
        ['name' => 'ok', 'pattern' => '/(/'], ['name' => 'ok', 'type' => 'choice']] as $invalid) {
        $refused = false;
        try { SettingDefinition::fromArray($invalid); } catch (InvalidArgumentException) { $refused = true; }
        formCheck($refused, 'déclaration invalide refusée : ' . json_encode($invalid));
    }

    // Par la page : une erreur sur un champ n'enregistre rien du panneau.
    $tmp = sys_get_temp_dir() . '/p3-form-' . bin2hex(random_bytes(6));
    mkdir($tmp . '/var/sys', 0770, true);
    $configuration = SiteConfiguration::load($tmp);
    $configuration->update(['title' => 'Test', 'defaultpage' => 'news', 'seo_default_author' => 'Avant']);
    $_LANG = [];
    require $root . '/var/lang/fr.php';
    $translator = new Translator($_LANG);
    require_once $root . '/tools/fixtures/pending_harness.php';
    [$database, $user] = p3PendingHarness('');
    $_SESSION['csrf_token'] = 'form-token';
    $CONFIG = $configuration->all();
    $argument = ['Admin', 'config', 'seo'];
    $template = new Template($root . '/var/admin/templates/config-seo.tpl');
    foreach ($_LANG as $key => $value) { $template->set($key, $value); }
    $template->set('csrf_token', 'form-token');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = ['csrf_token' => 'form-token', 'ux_section' => 'seo', 'seo_default_author' => 'Après', 'seo_x_account' => 'mon site!'];
    $before = file_get_contents($tmp . '/var/sys/config.json');
    require $root . '/includes/config.php';
    formCheck(file_get_contents($tmp . '/var/sys/config.json') === $before, 'erreur sur un champ : aucune écriture du panneau');
    $html = $template->render();
    formCheck(str_contains($html, 'Après') && str_contains($html, 'field-error') && str_contains($html, 'En savoir plus'), 'brouillon, message sous le champ et « En savoir plus »');
    unlink($tmp . '/var/sys/config.json'); rmdir($tmp . '/var/sys'); rmdir($tmp . '/var'); rmdir($tmp);

    echo "Formulaire des réglages : validation par type, bornes, motifs, champs absents, thème, lignes et refus de déclaration OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test formulaire des réglages : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}
