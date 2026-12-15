<?php
// 1.5.4 : les textes de langue ne remplacent plus une valeur déjà posée par un module ou un contrôleur
// (le texte de la fenêtre de suppression d'un article, par exemple, était écrasé ici après coup).
foreach ($_LANG as $key => $value) {
    if ($template->get($key) !== null) {
        continue;
    }
    $template->set(
        $key,
        html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8')
    );
}
?>
