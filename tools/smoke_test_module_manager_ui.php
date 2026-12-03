<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Ce test doit être exécuté en ligne de commande.\n");
    exit(1);
}

$root = dirname(__DIR__);

try {
    $overview = (string) file_get_contents($root . '/var/admin/templates/modmgr.tpl');
    $module = (string) file_get_contents($root . '/var/admin/templates/modmgr-module.tpl');
    $retained = (string) file_get_contents($root . '/var/admin/templates/modmgr-retained.tpl');
    $retainedModule = (string) file_get_contents($root . '/var/admin/templates/modmgr-retained-module.tpl');
    $css = (string) file_get_contents($root . '/var/admin/style.css');
    $all = $overview . $module . $retained . $retainedModule . $css;

    // Depuis la refonte (décembre 2026) : aperçu scindé moteur/autres modules, avec fiche par module.
    foreach ([
        'modules_group_engine',
        'modules_group_other',
        'module-row-link',
        'module-open',
        'data-removal',
        'button-danger',
        'modules_detail_uninstall_heading',
        'modules_retained_title',
        'modules_data_confirm_button',
    ] as $marker) {
        if (!str_contains($all, $marker)) {
            throw new RuntimeException('Interface modules incomplète : ' . $marker);
        }
    }

    // Désinstaller et supprimer des données conservées restent des actions destructrices (couleur danger),
    // jamais confondues avec la couleur de désactivation d'un module.
    foreach ([$module, $retainedModule] as $template) {
        if (str_contains($template, 'class="button-disable">{{ modules_uninstall }}')) {
            throw new RuntimeException('Désinstaller utilise encore la couleur de désactivation.');
        }
    }
    if (!preg_match('/name="module_action" value="uninstall"[\s\S]{0,200}?class="button-danger"/', $module)) {
        throw new RuntimeException('Le bouton « Désinstaller » n’utilise pas la couleur danger.');
    }
    if (!preg_match('/name="module_action" value="purge"[\s\S]{0,400}?class="button-danger"/', $retainedModule)) {
        throw new RuntimeException('Le bouton de suppression des données conservées n’utilise pas la couleur danger.');
    }

    // Un module du moteur ne propose plus d'activer/désactiver depuis l'aperçu.
    if (str_contains($overview, 'module_action') && str_contains($overview, 'engine_module')) {
        // Le bloc « engine_module » ne doit contenir aucun formulaire d'action.
        if (preg_match('/\{% for engine_module in engine_module %\}([\s\S]*?)\{% endfor %\}/', $overview, $match)
            && str_contains($match[1], 'module_action')) {
            throw new RuntimeException('Un module du moteur propose encore d’être activé ou désactivé depuis l’aperçu.');
        }
    }

    echo "Gestionnaire de modules : fiches par module, couleurs et actions destructrices OK\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Test interface modules : ÉCHEC - ' . $error->getMessage() . "\n");
    exit(1);
}
