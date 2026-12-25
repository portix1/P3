<?php
// Textes des réglages du module contact (fr) : libellé, question de l'assistant, aide, texte didactique.
return [
    'setting_panel_contact_messages_title' => "Messages reçus",
    'setting_panel_contact_messages_intro' => "Quand un visiteur vous écrit par le formulaire de contact, ces réglages décident qui reçoit l’alerte, sous quel nom vous lui répondez, et combien de temps les messages supprimés restent récupérables.",
    'setting_contact_recipient_name_default' => "L’équipe du site",
    'setting_contact_recipient_name_label' => "Nom du destinataire",
    'setting_contact_recipient_name_question' => "Sous quel nom les visiteurs vous écrivent-ils ?",
    'setting_contact_recipient_name_help' => "Nom affiché dans le formulaire de contact (120 caractères au plus).",
    'setting_contact_recipient_name_teaching' => "Ce nom est celui que le visiteur voit sur la page de contact, par exemple « Écrire à Léa » ou « Contacter l’équipe du club ». Il aide la personne qui écrit à savoir à qui elle s’adresse.\n\nChoisissez un nom simple, qui correspond à la personne ou au service qui lit vraiment les messages.\n\nSi vous hésitez, gardez « L’équipe du site ».",
    'setting_contact_notification_email_label' => "Adresse qui reçoit les alertes",
    'setting_contact_notification_email_question' => "À quelle adresse e-mail voulez-vous être prévenu d’un nouveau message ?",
    'setting_contact_notification_email_help' => "Obligatoire. Une alerte part vers cette adresse à chaque nouveau message.",
    'setting_contact_notification_email_teaching' => "Chaque fois qu’un visiteur envoie un message, P3 vous envoie un e-mail à cette adresse pour vous prévenir. Vous répondez ensuite depuis P3, dans « Messages ».\n\nUtilisez une adresse que vous consultez vraiment, par exemple « contact@monsite.fr » ou votre adresse personnelle.\n\nSi vous hésitez, mettez votre adresse personnelle : vous pourrez la changer plus tard, par exemple quand quelqu’un d’autre reprendra les messages.",
    'setting_contact_retention_days_label' => "Effacer les conversations sans activité depuis (jours)",
    'setting_contact_retention_days_question' => "Au bout de combien de temps effacer une conversation restée sans suite ?",
    'setting_contact_retention_days_help' => "0 à 3650 jours. 0 garde tout. La conversation passe d’abord par la corbeille.",
    'setting_contact_retention_days_teaching' => "Les messages de vos visiteurs contiennent leur nom et leur adresse. Les garder sans limite n’est utile à personne.\n\nPassé ce délai sans nouveau message, une conversation déjà lue va dans la corbeille, puis elle est effacée. Une conversation non lue reste.\n\nSi vous hésitez, gardez 365 jours. Mettez 0 pour ne jamais rien effacer.",
    'setting_contact_trash_retention_days_label' => "Conservation des messages supprimés (jours)",
    'setting_contact_trash_retention_days_question' => "Combien de temps garder un message supprimé avant de l’effacer pour de bon ?",
    'setting_contact_trash_retention_days_help' => "De 1 à 3650 jours. Passé ce délai, le message est effacé définitivement.",
    'setting_contact_trash_retention_days_teaching' => "Un message supprimé n’est pas perdu tout de suite : il va dans la corbeille, où vous pouvez le récupérer si vous vous êtes trompé. Ce réglage dit pendant combien de jours il y reste avant d’être effacé définitivement.\n\nPlus le délai est long, plus vous avez le temps de vous rattraper ; plus il est court, moins vous conservez de données personnelles de vos visiteurs.\n\nSi vous hésitez, gardez 30 jours.",
];
