<?php
// Textes des réglages du module safety (fr) : libellé, question de l'assistant, aide, texte didactique.
return [
    'setting_panel_safety_trash_title' => "Corbeille et historique",
    'setting_panel_safety_trash_intro' => "P3 garde un filet de sécurité : ce que vous supprimez va d’abord dans une corbeille, et chaque modification d’un contenu est mémorisée pour pouvoir revenir en arrière. Ces réglages disent combien de temps et combien de versions.",
    'setting_safety_trash_days_label' => "Durée de la corbeille (jours)",
    'setting_safety_trash_days_question' => "Combien de temps garder ce que vous supprimez ?",
    'setting_safety_trash_days_help' => "De 1 à 90 jours.",
    'setting_safety_trash_days_teaching' => "Quand vous supprimez un article, une page ou un fichier, il n’est pas effacé tout de suite : il attend dans la corbeille, d’où vous pouvez le restaurer. Passé ce délai, P3 le supprime définitivement.\n\nSi vous hésitez, gardez 30 jours : c’est assez pour se rendre compte d’une erreur, sans accumuler indéfiniment.",
    'setting_safety_trash_never_label' => "Ne jamais vider la corbeille automatiquement",
    'setting_safety_trash_never_question' => "Voulez-vous vider la corbeille vous-même, jamais automatiquement ?",
    'setting_safety_trash_never_help' => "Si coché, la durée ci-dessus est ignorée : seul un administrateur supprime définitivement.",
    'setting_safety_trash_never_teaching' => "Par défaut, la corbeille se vide seule après la durée choisie. Cocher cette case l’en empêche : rien n’est effacé tant qu’un administrateur ne le décide pas.\n\nC’est plus prudent, mais la corbeille grossit avec le temps.\n\nSi vous hésitez, laissez décoché.",
    'setting_safety_revision_limit_label' => "Versions conservées par contenu",
    'setting_safety_revision_limit_question' => "Combien d’anciennes versions garder pour chaque contenu ?",
    'setting_safety_revision_limit_help' => "De 1 à 100 versions.",
    'setting_safety_revision_limit_teaching' => "À chaque enregistrement important d’un article ou d’une page, P3 mémorise la version précédente. Ce réglage dit combien de versions il garde ; au-delà, les plus anciennes disparaissent.\n\nC’est ce qui permet de revenir à ce que vous aviez écrit hier, ou de retrouver un passage supprimé par erreur.\n\nSi vous hésitez, gardez 20 versions.",
];
