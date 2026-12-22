# P3 1.5.9 : fin du back-office

Cadrage fait avec Opus le 22 décembre 2026 ([document](https://claude.ai/artifact/C8mFMSfYoeLUBaUtGxkL6x)). Marc a choisi **A pour les sept questions**. Ce plan sert de consigne pour le code (Sonnet).

**Une seule version (décision de Marc du 22 décembre 2026, après le cadrage)** : « je préfère valider quand tout sera terminé plutôt qu'en X fois. On reste dans la série 1.5.X ». Le [lot 5](plan-technique-1-5-9.md) et les trois parties ci-dessous sortent ensemble dans **P3 1.5.9**, avec un seul essai de Marc, une seule fusion et une seule publication. Les parties se codent dans l'ordre (lot 5, puis 1, 2, 3) sur la branche du lot 5, `feature/1.5.9-lot5`, chacune avec ses tests verts avant la suivante.

## 0. Ce qui est décidé

| Choix | Règle |
| --- | --- |
| 1A | « Essayer sur mon site » : l'administrateur voit son vrai site avec un autre thème, lui seul |
| 2A | Publication programmée, pas de date de retrait |
| 3A | « Demander la publication » pour les actualités comme pour les articles |
| 4A | Tous les administrateurs sont prévenus par e-mail ; chacun peut le couper dans « Mon compte » |
| 5A | Envoi par l'hébergeur (`mail()`), pas de SMTP |
| 6A | Le lot 7 est clos avec cette version, sans autre assistant |
| 7 | Tout dans une seule 1.5.9 (remplace le « A, trois versions » choisi d'abord) |

## 1. Thèmes en galerie, fonctions décrites

### 1.1 Galerie (`Admin-config-themes.html`)

- Une carte par thème : image, nom, « Actif », « Essayer sur mon site », « Utiliser ce thème ». Le thème actif en tête ; les variantes (`variant_of`) sous leur thème d'origine. `shared` n'a pas de carte.
- Images : **une mise à jour du moteur ne remplace jamais `var/templates/`**. Les images des 16 thèmes livrés vont donc dans `var/admin/theme-previews/<id>.webp` (environ 640 px de large), produites par un script dans `tools/` sur un site de démonstration. Vérifier que la construction de l'archive les inclut.
- Thèmes ajoutés ensuite : clé facultative `preview` de `theme.json` (chemin suivi dans `files`, webp, png ou jpg). Ordre : image du thème, sinon image du moteur, sinon carte neutre avec le nom.
- « Utiliser ce thème » envoie le même formulaire qu'aujourd'hui (`ux_section=appearance`, `templ`) : mise en file, puis validation avec le mot de passe. La liste déroulante disparaît de cette page ; l'assistant garde son champ.
- Tableau technique, envoi d'un ZIP et sauvegardes : dans un bloc replié « Pour le webmaster », ouvert quand une analyse de ZIP ou une erreur est en cours. Une mise à jour disponible reste visible sur la carte.

### 1.2 Essai d'un thème

- POST avec jeton CSRF, administrateur seulement, thème existant et compatible. Le choix est gardé en session (`p3_theme_preview`). Envoi sans effet sur le site : l'exempter de la file des tâches, comme les vérifications.
- Dans `Application::render()`, hors Administration seulement, remplacer `$CONFIG['template']` (copie locale) quand la session porte un essai **et** que la personne connectée est encore administrateur. Ne rien écrire dans la configuration. La réponse est privée (`Cache-Control: private, no-store`).
- Bandeau ajouté par le moteur (les gabarits des thèmes installés ne changent pas, modèle : `PageMetadata::withSocialTags()`) : « Vous essayez le thème X, vous seul le voyez », « Choisir ce thème » (retour à la galerie) et « Arrêter l'essai ».
- L'essai s'arrête à la déconnexion.
- Tests : visiteur et rédacteur voient toujours le thème actif, même avec la clé posée en session ; thème inconnu ou incompatible refusé ; configuration inchangée.

### 1.3 Fonctions décrites

- Sur la liste et la fiche : une phrase « ce qu'elle fait » et une phrase « ce qui disparaît du site si vous la désactivez », plus un lien « Régler cette fonction » vers sa page de réglages quand elle en a une.
- Clés `function_about_<prefix>` et `function_off_<prefix>`, dans `var/lang/fr.php` et `en.php` pour les modules livrés. Un module tiers peut définir les mêmes clés dans ses fichiers de langue ; rien n'est obligatoire (contrat inchangé, à documenter).
- Nom affiché : clé facultative `function_name_<prefix>`, pour écrire « Téléchargements » au lieu de « Download Manager » sans toucher à la base.
- Relire chaque phrase « désactiver » contre le code (routes, tâches, encarts qui suivent le module) avant de l'écrire.

## 2. Écrire et programmer

### 2.1 Écran d'article

- Visible : titre, catégorie, texte, image principale. Sous « Plus d'options » : adresse, description, options de lecture, articles liés, sections des modules, auteur, média de partage. Le bloc s'ouvre s'il contient une erreur.
- La liste « Visibilité » disparaît, remplacée par des boutons (`name="status"`) :
  - nouveau ou brouillon, avec droit de publier : « Enregistrer le brouillon », « Publier », « Programmer » ;
  - sans ce droit : « Enregistrer le brouillon », « Demander la publication » ;
  - **article déjà publié : « Enregistrer » (reste publié) en premier**, puis « Retirer du site ». La touche Entrée déclenche le premier bouton : elle ne doit jamais dépublier.
- Description vide : montrer les premières phrases du texte comme proposition, avec « Reprendre ces phrases ». Le repli public sur le texte ne change pas.

### 2.2 Publication programmée

- **Données** : `publish_at` (UTC) pour les articles (`desc.csv`, version du module Articles) et les actualités (migration). Un contenu programmé reste `draft` avec une date : toutes les pages publiques filtrent déjà les brouillons.
- **Droits** : programmer exige `publish`. Une personne sans ce droit qui enregistre un contenu programmé **efface la date** (sinon elle pourrait changer le texte après l'accord de l'administrateur). Date passée ou illisible refusée.
- **Parution** : un service (`src/Content/ScheduledPublication.php`) appelé à chaque requête après `migrate()`, avant les flux et le plan du site. Une seule requête indexée quand rien n'est dû. Sinon, dans une transaction : `status='published'`, `published_at=publish_at`, `publish_at=NULL`, avec la condition reprise dans l'`UPDATE` pour que deux requêtes simultanées ne publient pas deux fois. Module désactivé : rien ne paraît.
- **IndexNow** : `IndexNow::register()` est aujourd'hui appelé dans `render()`, après les flux. Le déplacer avant la parution, sinon l'annonce est perdue.
- **À vérifier** : l'index de recherche se met-il à jour sans passer par l'enregistrement d'un article ? Sur Univers Guitare, le cache placé devant le site peut retarder l'affichage.
- Listes, accueil et corbeille affichent « Programmé le … ». Au retour de la corbeille, une date passée est effacée (retour en brouillon, pas de parution surprise) ; une date future n'est gardée que si la personne peut publier. Restaurer une ancienne version ne touche pas à la date.

### 2.3 Heure du site

- Réglage `timezone` dans le panneau Identité : liste des fuseaux. Valeur par défaut : le fuseau de PHP, sauf s'il est absent ou UTC, auquel cas `Europe/Brussels`.
- `HumanDate` et le champ de programmation l'utilisent ; le fuseau est écrit sous le champ. Stockage toujours en UTC. Tester un passage à l'heure d'été.

### 2.4 Actualités

- Même modèle d'écran et mêmes boutons.
- Colonnes `review_requested_at`, `review_note` et `publish_at`, ajoutées par migration (la table n'accepte que `draft` et `published` : ne pas la reconstruire). « En relecture » = brouillon avec `review_requested_at`.
- Sans droit de publier : « Demander la publication ». Enregistrer une actualité en relecture annule la demande, comme pour un article. L'administrateur accepte, programme ou renvoie avec une note obligatoire (2 000 caractères au plus) ; contrôle de version comme `ArticleReviewPolicy`.
- « À faire » compte les actualités en relecture ; le rédacteur voit celles qui lui sont renvoyées.

Tests : migration depuis une base 1.5.8 puis écriture réelle ; droits (visiteur, rédacteur relu, autonome, administrateur) ; parution à l'heure, une seule fois ; flux, plan du site et recherche avant et après ; corbeille.

Versions de modules : Articles, Actualités, Protection des contenus.

## 3. E-mails et accueil

### 3.1 Trois e-mails

| Événement | Destinataires |
| --- | --- |
| Demande de publication (article ou actualité) | Administrateurs avec adresse, sauf l'auteur de l'action et ceux qui ont coupé ces e-mails |
| Publié ou programmé par une autre personne | L'auteur |
| Renvoyé pour correction | L'auteur, avec la note |

- Service `src/Mail/EditorialNotifier.php`, appelé **après** la transaction, depuis le formulaire et depuis les boutons de la liste. Un échec n'annule jamais l'action.
- Liens bâtis sur l'adresse réglée du site, **jamais sur l'en-tête `Host`** ; sans adresse réglée, pas de lien. Titre et note en texte simple, sans retour à la ligne dans le sujet.
- « Mon compte » (administrateurs) : case « M'écrire quand un contenu attend ma relecture », cochée par défaut (colonne `users.notify_review`, migration).

### 3.2 Essai et alerte

- Configuration › E-mail : « M'envoyer un e-mail d'essai », à l'adresse du compte connecté seulement, avec limite de fréquence. Immédiat (hors file), avec les réglages **validés** ; le dire si des réglages attendent.
- Tous les envois (invitation, mot de passe oublié, contact, relecture) passent par un transport qui note la dernière réussite et le dernier échec (réglage moteur `mail_status`, réservé dans `ModuleManifest`). Aucune adresse ni contenu enregistré.
- Un échec plus récent que la dernière réussite apparaît dans « À faire » (administrateur) et dans « Santé du site », avec quoi vérifier. Sans expéditeur réglé, « À faire » le dit dès qu'un e-mail aurait dû partir.
- Le texte précise que P3 sait si le serveur a accepté le message, pas s'il est arrivé.

### 3.3 Accueil

- Rédacteur : « En relecture » et « Programmés », en plus des brouillons et des renvois.
- Administrateur : visites des 7 derniers jours, évolution par rapport aux 7 précédents, article le plus lu. Seulement si les statistiques sont actives et mesurent ; sinon rien, pas de zéro trompeur. Vérifier le format de `analytics_pages.route` avant de le rapprocher des articles.

## 4. Pour la version (une fois, à la fin)

- Moteur 1.5.9 et notes de version uniques pour tout l'ensemble, lot 5 compris.
- Numéros de schéma : les suivants libres ; relever les tests qui les comptent. Tester la migration depuis la 1.5.7, dernière version publiée.
- `UX-BACK-OFFICE.md`, guides administrateur et rédacteur ; si les guides intégrés changent, `default-content.json`, `build_default_content_history.py` (après `git fetch --tags`) et une étape `DefaultContentRefresher`.
- Textes français et anglais, vocabulaire « fonction » et « votre site ».
- `validate_release.php`, `smoke_test_admin_navigation.php`, `smoke_test_home_http.php`, `smoke_test_install_routes.php`, test navigateur, `recette_back_office.php`.
- Le PC XAMPP de Marc est en panne : essais dans l'environnement de Claude, captures (ordinateur et téléphone) envoyées à Marc avant toute demande de fusion. Fusion et publication sur son accord.

Après la 1.5.9 : « test du canapé » (une personne débutante, cinq tâches, sans aide).

## 5. Hors du back-office

Distribution découplée, suite du contrat d'extension, Téléchargements 2.0, tests de charge, documentation avec captures.
