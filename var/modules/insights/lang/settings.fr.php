<?php
// Textes des réglages du module insights (fr) : libellé, question de l'assistant, aide, texte didactique.
return [
    'setting_panel_insights_audience_title' => "Statistiques et journaux",
    'setting_panel_insights_audience_intro' => "P3 peut compter les visites de votre site, sans cookie ni donnée personnelle, et garder un journal de ce qui se passe. Ces réglages disent ce qui est compté et pendant combien de temps on le garde.",
    'setting_insights_mode_label' => "Mesure d’audience",
    'setting_insights_mode_question' => "Voulez-vous compter les visites de votre site ?",
    'setting_insights_mode_help' => "Sans cookie et sans enregistrer l’adresse des visiteurs.",
    'setting_insights_mode_option_daily' => "Oui, compter les visites jour par jour",
    'setting_insights_mode_option_off' => "Non, ne rien compter",
    'setting_insights_mode_teaching' => "Quand la mesure est active, P3 compte combien de personnes visitent chaque page, d’où elles viennent et quels contenus plaisent le plus. Rien n’est enregistré qui permette de reconnaître quelqu’un : pas de cookie, pas d’adresse complète.\n\nCes chiffres servent à comprendre ce que vos lecteurs cherchent : « mes recettes d’été sont lues dix fois plus que mes actualités », par exemple.\n\nSi vous hésitez, activez-la : elle est discrète, et vous pourrez l’arrêter à tout moment.",
    'setting_insights_robots_label' => "Compter aussi les robots",
    'setting_insights_robots_question' => "Voulez-vous aussi savoir quels robots passent sur votre site ?",
    'setting_insights_robots_help' => "Les robots des moteurs de recherche et des assistants d’IA sont comptés à part, jamais mêlés aux visiteurs.",
    'setting_insights_robots_teaching' => "Beaucoup de passages sur un site ne sont pas des personnes mais des robots : moteurs de recherche, assistants d’intelligence artificielle, outils de veille. Cocher cette case les compte à part, pour savoir qui s’intéresse à vos pages sans fausser le nombre de lecteurs.\n\nCe comptage ajoute un peu de travail à votre hébergement. Sur un petit hébergement mutualisé très sollicité, décochez-la.\n\nSi vous hésitez, laissez coché.",
    'setting_insights_automated_pages_label' => "Pages par jour avant de juger un visiteur automatisé",
    'setting_insights_automated_pages_question' => "Combien de pages par jour pour un seul visiteur ?",
    'setting_insights_automated_pages_help' => "Au-delà, le visiteur est écarté des totaux et compté à part (de 10 à 5000). Une rafale de dix pages ou plus à moins de cinq secondes d’intervalle est aussi écartée.",
    'setting_insights_automated_pages_teaching' => "Un lecteur ordinaire lit quelques pages. Un visiteur qui en ouvre des dizaines dans la journée, ou une dizaine en quelques secondes, est presque toujours un robot qui se fait passer pour un navigateur. P3 l’écarte alors des visiteurs et des pages vues, et le compte à part dans « Trafic automatisé probable ».

Le seuil de 50 pages par jour convient à la plupart des sites. Montez-le si votre site propose de longues séries d’articles que des lecteurs parcourent d’une traite ; baissez-le si vous voyez encore des pics de pages vues sans nouveaux visiteurs.

Si vous hésitez, gardez 50.",
    'setting_insights_analytics_days_label' => "Conservation des statistiques (jours)",
    'setting_insights_analytics_days_question' => "Combien de temps garder vos statistiques de visites ?",
    'setting_insights_analytics_days_help' => "De 30 à 3650 jours.",
    'setting_insights_analytics_days_teaching' => "Les statistiques plus anciennes que ce délai sont supprimées. Deux ans permettent de comparer une saison avec la même saison de l’année d’avant.\n\nPlus vous gardez longtemps, plus les comparaisons sont riches ; plus vous gardez court, moins vous conservez de données.\n\nSi vous hésitez, gardez 730 jours (deux ans).",
    'setting_insights_application_days_label' => "Conservation du journal technique (jours)",
    'setting_insights_application_days_question' => "Combien de temps garder le journal des incidents techniques ?",
    'setting_insights_application_days_help' => "De 7 à 365 jours.",
    'setting_insights_application_days_teaching' => "Ce journal enregistre les erreurs et les avertissements de P3. Il sert surtout à la personne qui dépanne le site, quand quelque chose ne marche pas.\n\nUn mois suffit presque toujours : un problème se remarque vite.\n\nSi vous hésitez, gardez 30 jours.",
    'setting_insights_audit_days_label' => "Conservation du journal d’audit (jours)",
    'setting_insights_audit_days_question' => "Combien de temps garder la trace de qui a fait quoi dans l’administration ?",
    'setting_insights_audit_days_help' => "De 30 à 3650 jours.",
    'setting_insights_audit_days_teaching' => "Le journal d’audit note les actions sensibles : connexion, invitation, changement de réglage, suppression. Il permet de retrouver qui a fait quoi et quand, par exemple après une erreur.\n\nUne année entière est un bon compromis pour un site tenu par plusieurs personnes.\n\nSi vous hésitez, gardez 365 jours.",
];
