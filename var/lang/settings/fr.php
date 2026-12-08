<?php
// Textes des réglages du moteur (libellé, question de l'assistant, aide, texte didactique).
// Chargés par l'administration seulement : jamais par les pages publiques.
// Convention : setting_<nom du champ>_label | _question | _help | _teaching | _invalid
// Les paragraphes du texte didactique sont séparés par une ligne vide.
return [
    'setting_error_required' => 'Ce champ est obligatoire.',
    'setting_error_too_long' => 'Ce texte est trop long : %d caractères au plus.',
    'setting_error_invalid' => 'Cette valeur n’est pas valide.',
    'setting_error_email' => 'Cette adresse e-mail n’est pas valide.',
    'setting_error_url' => 'Cette adresse n’est pas valide. Elle doit commencer par http:// ou https://.',
    'setting_error_choice' => 'Ce choix n’est pas proposé.',
    'setting_error_number' => 'Ce nombre n’est pas valide ou sort des limites autorisées.',
    'setting_more' => 'En savoir plus',

    'setting_panel_identity_intro' => 'Le nom de votre site, son adresse, sa langue et la page que voit un visiteur qui arrive : ce sont les quelques réglages qui font que le site est le vôtre.',
    'setting_panel_seo_intro' => 'Ces réglages décident de ce qui s’affiche quand votre site apparaît dans un moteur de recherche, ou quand quelqu’un partage un lien sur un réseau social. Rien n’est obligatoire : P3 se débrouille avec le nom et la description du site.',
    'setting_panel_mail_intro' => 'Quand P3 envoie un message (une invitation, la réinitialisation d’un mot de passe, la réponse à un formulaire de contact), il l’envoie sous ce nom et depuis cette adresse.',
    'setting_panel_appearance_intro' => 'Le thème décide de l’allure de votre site : couleurs, polices, disposition. Changer de thème ne supprime rien : vos pages et vos articles restent exactement les mêmes.',

    'setting_conftitle_label' => 'Nom du site',
    'setting_conftitle_question' => 'Comment s’appelle votre site ?',
    'setting_conftitle_help' => 'Nom affiché dans l’en-tête et dans le titre des pages.',
    'setting_conftitle_teaching' => "C’est le nom que vos visiteurs voient en haut de chaque page et dans l’onglet de leur navigateur. Il apparaît aussi quand quelqu’un partage un lien vers votre site.\n\nExemples : « Boulangerie Martin », « Le blog de Léa », « Club de tennis de Lormont », « Cabinet du Dr Durand ».\n\nSi vous hésitez, choisissez le nom que vous donneriez au téléphone. Vous pourrez le changer à tout moment.",

    'setting_site_url_label' => 'Adresse publique du site',
    'setting_site_url_question' => 'À quelle adresse vos visiteurs trouvent-ils votre site ?',
    'setting_site_url_help' => 'Adresse complète, sans barre finale. Exemple : https://www.monsite.fr',
    'setting_site_url_teaching' => "C’est l’adresse que l’on tape dans un navigateur pour arriver sur votre site, avec le « https:// » au début. P3 s’en sert pour écrire des liens complets dans les e-mails, dans le plan du site et dans les aperçus de partage.\n\nSi votre site répond à plusieurs adresses (avec et sans « www »), indiquez celle que vous voulez voir apparaître dans les moteurs de recherche.\n\nSi vous hésitez, ou si le site n’est pas encore en ligne, laissez vide : vous reviendrez remplir cette case une fois le site publié.",

    'setting_site_description_label' => 'Description générale',
    'setting_site_description_question' => 'Comment présenteriez-vous votre site en une ou deux phrases ?',
    'setting_site_description_help' => 'Description de secours pour les pages qui n’ont pas leur propre résumé (320 caractères au plus).',
    'setting_site_description_teaching' => "Les moteurs de recherche affichent souvent une courte description sous le titre d’un site. Cette phrase est utilisée quand une page n’a pas écrit la sienne.\n\nDites ce que fait votre site et pour qui, comme si vous l’expliquiez à un voisin. Exemples : « Pain, viennoiseries et pâtisseries faits chaque matin à Namur. » ou « Carnets de voyage et conseils pour partir léger. »\n\nSi vous hésitez, une seule phrase claire vaut mieux que trois phrases pleines de grands mots.",

    'setting_langage_label' => 'Langue',
    'setting_langage_question' => 'Dans quelle langue s’affiche le site ?',
    'setting_langage_help' => 'Langue des textes fixes : boutons, messages, menus.',
    'setting_langage_teaching' => "Cette langue règle les textes que P3 écrit lui-même : les boutons, les messages, les menus. Elle ne traduit pas vos articles, que vous écrivez dans la langue de votre choix.\n\nLes langues proposées sont celles qui sont installées sur votre site. Si vous hésitez, gardez la langue de vos lecteurs.",

    'setting_defpage_label' => 'Page par défaut',
    'setting_defpage_question' => 'Que voit un visiteur qui arrive sur votre site ?',
    'setting_defpage_help' => 'Adresse de la page affichée à l’accueil. Vous pouvez coller une adresse relative ou complète ; seule la page locale sera conservée.',
    'setting_defpage_teaching' => "C’est la première page que voit une personne qui tape simplement l’adresse de votre site : la liste de vos publications, une page de présentation, la page de contact.\n\nPour la choisir, ouvrez la page voulue sur votre site, copiez son adresse et collez-la ici. Seul le nom de la page est conservé, par exemple « presentation.html ».\n\nSi vous hésitez, gardez « news.html » : la liste de vos dernières publications. Vous pourrez ensuite composer un accueil plus travaillé avec « Composer l’accueil ».",

    'setting_seo_home_title_label' => 'Titre de l’accueil dans les moteurs de recherche',
    'setting_seo_home_title_question' => 'Quel titre voulez-vous voir sur Google pour votre page d’accueil ?',
    'setting_seo_home_title_help' => 'Facultatif. Laissez vide pour reprendre le nom du site.',
    'setting_seo_home_title_teaching' => "C’est la ligne bleue cliquable qui apparaît dans les résultats d’une recherche, au-dessus de la description. Elle ne concerne que votre page d’accueil ; les autres pages ont leur propre titre.\n\nUn bon titre dit en quelques mots ce que l’on trouve : « Boulangerie Martin — pain au levain à Namur ». Évitez de dépasser 60 caractères, au-delà le moteur coupe la fin.\n\nSi vous hésitez, laissez vide : P3 utilisera le nom du site.",

    'setting_seo_home_description_label' => 'Description de l’accueil dans les moteurs de recherche',
    'setting_seo_home_description_question' => 'Que voulez-vous dire sous ce titre, pour donner envie de cliquer ?',
    'setting_seo_home_description_help' => 'Facultatif. Laissez vide pour reprendre la description générale (170 caractères au plus).',
    'setting_seo_home_description_teaching' => "C’est le petit texte gris sous le titre, dans les résultats de recherche. Il ne change pas votre position dans la liste, mais il décide beaucoup de savoir si l’on clique ou non.\n\nParlez de ce que le visiteur va trouver, pas de vous. Exemple : « Les horaires, la carte de la semaine et comment passer commande avant 10 h. »\n\nSi vous hésitez, laissez vide : la description générale du site sera utilisée.",

    'setting_seo_default_author_label' => 'Auteur par défaut',
    'setting_seo_default_author_question' => 'Qui signe les contenus quand aucun auteur n’est indiqué ?',
    'setting_seo_default_author_help' => 'Facultatif. Nom utilisé quand un contenu ne précise pas son propre auteur.',
    'setting_seo_default_author_teaching' => "Les moteurs de recherche aiment savoir qui est derrière un contenu. Quand un article ne précise pas son auteur, ce nom est utilisé à la place.\n\nCe peut être une personne (« Léa Dupont ») ou le nom de votre organisation (« L’équipe du club »).\n\nSi vous hésitez, laissez vide.",

    'setting_seo_publisher_name_label' => 'Éditeur du site',
    'setting_seo_publisher_name_question' => 'Quel est le nom de la personne ou de l’organisation qui publie le site ?',
    'setting_seo_publisher_name_help' => 'Facultatif. Laissez vide pour reprendre le nom du site.',
    'setting_seo_publisher_name_teaching' => "C’est le nom de celui qui publie le site, tel qu’il est communiqué aux moteurs de recherche. Il peut différer du nom du site : le site « Le blog de Léa » est publié par « Léa Dupont », le site « Les Écuries du Parc » par « SRL Écuries du Parc ».\n\nSi vous hésitez, laissez vide : le nom du site sera repris.",

    'setting_seo_publisher_logo_label' => 'Logo de l’éditeur',
    'setting_seo_publisher_logo_question' => 'Quel est votre logo ?',
    'setting_seo_publisher_logo_help' => 'Facultatif. Adresse complète ou chemin local de l’image du logo.',
    'setting_seo_publisher_logo_teaching' => "Ce logo est communiqué aux moteurs de recherche, qui peuvent l’afficher à côté de votre site. Choisissez une image carrée ou presque, lisible en petit.\n\nPour la placer, importez l’image dans la médiathèque, puis copiez son chemin ici (il commence par « var/uploads/images/ »).\n\nSi vous n’avez pas de logo, laissez vide : cela ne gêne en rien le fonctionnement du site.",

    'setting_seo_default_image_label' => 'Image de partage par défaut',
    'setting_seo_default_image_question' => 'Quelle image voulez-vous montrer quand on partage un lien vers votre site ?',
    'setting_seo_default_image_help' => 'Facultatif. Utilisée quand un contenu ne fournit pas sa propre image.',
    'setting_seo_default_image_teaching' => "Quand quelqu’un colle un lien de votre site dans un message ou sur un réseau social, une vignette apparaît. Cette image est utilisée quand la page partagée n’a pas la sienne.\n\nChoisissez une image large (environ 1200 × 630 pixels), avec peu de texte. Importez-la dans la médiathèque puis copiez son chemin ici, par exemple « var/uploads/images/partage.webp ».\n\nSi vous hésitez, laissez vide : les liens s’afficheront sans vignette.",

    'setting_seo_x_account_label' => 'Compte X du site',
    'setting_seo_x_account_question' => 'Votre site a-t-il un compte X (ex-Twitter) ?',
    'setting_seo_x_account_help' => 'Facultatif. Nom du compte, sans l’arobase. Laissez vide si vous n’en avez pas.',
    'setting_seo_x_account_invalid' => 'Le compte X doit contenir 1 à 15 lettres, chiffres ou tirets bas, sans espace.',
    'setting_seo_x_account_teaching' => "Si votre site a un compte sur X, indiquez son nom ici : il sera mentionné dans les aperçus de partage, ce qui rattache les messages à votre compte.\n\nÉcrivez le nom sans l’arobase : « monsite » et non « @monsite ». Il peut contenir des lettres, des chiffres et le tiret bas, 15 caractères au plus.\n\nSi vous n’avez pas de compte, laissez vide.",

    'setting_mail_sender_name_label' => 'Nom d’expédition des e-mails du site',
    'setting_mail_sender_name_question' => 'Sous quel nom les e-mails du site doivent-ils partir ?',
    'setting_mail_sender_name_help' => 'Nom affiché comme expéditeur dans tous les e-mails envoyés par P3.',
    'setting_mail_sender_name_teaching' => "C’est le nom que le destinataire voit dans sa boîte de réception : « Boulangerie Martin » plutôt qu’une adresse technique. Il sert pour les invitations, les mots de passe oubliés et les réponses du formulaire de contact.\n\nChoisissez un nom que vos correspondants reconnaîtront tout de suite.\n\nSi vous hésitez, mettez le nom du site.",

    'setting_mail_sender_email_label' => 'Adresse d’expédition des e-mails du site',
    'setting_mail_sender_email_question' => 'Depuis quelle adresse e-mail les messages du site partent-ils ?',
    'setting_mail_sender_email_help' => 'Adresse valide, autorisée par votre serveur de messagerie.',
    'setting_mail_sender_email_teaching' => "C’est l’adresse qui apparaît comme expéditeur. Elle doit exister et être autorisée par le service qui héberge votre site, sinon les messages risquent d’atterrir dans les courriers indésirables, ou de ne pas partir du tout.\n\nLe plus sûr : une adresse de votre propre nom de domaine, par exemple « contact@monsite.fr ». Une adresse d’un autre fournisseur (gmail, outlook…) est plus souvent rejetée.\n\nSi vous hésitez, demandez à la personne qui héberge votre site quelle adresse utiliser.",

    'setting_templ_label' => 'Thème',
    'setting_templ_question' => 'Quelle allure voulez-vous donner à votre site ?',
    'setting_templ_help' => 'Le thème ne modifie pas l’interface d’administration.',
    'setting_templ_teaching' => "Un thème est un habillage complet : couleurs, polices, disposition des pages. Vous pouvez en changer quand vous voulez, sans rien perdre : vos textes et vos images restent les mêmes.\n\nL’inventaire des thèmes, plus bas sur la page Apparence, dit pour chacun s’il est compatible avec votre version de P3.\n\nSi vous hésitez, gardez « Modern », le thème par défaut, sobre et lisible sur téléphone.",
];
