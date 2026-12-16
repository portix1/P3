# Partage social 1.0.0

Boutons de partage pour les articles et les actualités publiés. Module de type plugin, fourni désactivé ; il demande P3 1.0.3 ou plus.

## Ce qu'il fait

- Réseaux : Facebook, LinkedIn, X, Bluesky, Mastodon (instance choisie par le visiteur), WhatsApp, Telegram, courriel, copie du lien, partage natif du téléphone. Chacun s'active et s'ordonne dans Configuration › Partage social (administrateur seulement).
- Emplacements : à côté du titre (bouton « Partager » compact, à côté du lien d'édition ; réglage par défaut), avant et/ou après le contenu. Trois présentations (icônes, libellés, menu « Partager »), trois jeux de couleurs (thème, monochrome, officielles), trois tailles.
- Affichage uniquement sur la page d'un contenu publié, indexable et doté d'une adresse canonique : jamais sur une liste, un brouillon, un aperçu ou une page d'erreur.
- L'adresse partagée est l'adresse canonique publique, suivie (1.0.3) de `utm_source=<moyen>&utm_medium=social&utm_campaign=partage` (courriel : `utm_medium=email`) : les Statistiques reconnaissent ainsi les visites qui reviennent d'un partage. La balise canonique de la page reste sans paramètre, et les Statistiques comptent la page sous son adresse canonique : le marquage ne crée pas de page distincte.

## Confidentialité et accessibilité

- Aucun cookie, aucun script, police ni image externe, aucun appel à une plateforme avant le clic du visiteur.
- Les liens fonctionnent sans JavaScript (liens ordinaires, `target="_blank" rel="noopener noreferrer"`, mention « ouvre une nouvelle fenêtre » pour les lecteurs d'écran). JavaScript ajoute le partage natif, la copie du lien et la saisie de l'instance Mastodon. Sans JavaScript, ces trois moyens restent masqués.
- Le nom de l'instance Mastodon n'est mémorisé dans le navigateur (localStorage) qu'après envoi explicite du formulaire.

## Fichiers

- `desc.xml` : manifeste (`PublicPageHook hook.php`, entrée de Configuration).
- `hook.php`, `src/` : préparation de la page, réglages, liens, icônes.
- `config.php`, `templates/admin.tpl` : page de réglages.
- `templates/`, `assets/` : boutons, feuille de style, script.
- `lang/fr.php`, `lang/en.php`.
- Réglages : table `share_settings` (clé/valeur). Une valeur absente prend la valeur par défaut du code.

## Limites connues

- Les formats d'adresse de partage de Facebook et de Mastodon ne sont pas des interfaces officiellement garanties ; ils peuvent changer.
- Pas de logos officiels des réseaux (pastilles typographiques), pas de statistiques de partage, pas d'emplacement en colonne. Le bouton à côté du titre utilise toujours le menu déployable, quel que soit le style choisi pour les autres emplacements.
