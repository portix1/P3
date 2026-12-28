# Réorganisation du back-office

Référence fonctionnelle, alignée sur le code 1.0.0 le 27 novembre 2026. État de revue au 20 novembre 2026 dans [les consignes consolidées](docs/consignes-p3.md).

Le menu et le tableau de bord utilisent un inventaire commun. Les fonctions sont classées dans Rédaction, Administration et Configuration. Chaque entrée possède une icône et un libellé. Rédaction est réservée aux opérations sur le contenu ; Administration regroupe la gestion courante et Configuration les choix durables qui définissent le site. Les deux derniers espaces sont réservés aux administrateurs.

| Composant | Rédaction | Administration | Configuration |
| --- | --- | --- | --- |
| Moteur | — | Les personnes (invitations, rôles, mot de passe pour les gestes sensibles) | Identité, gestion des modules, diagnostics, référencement, messagerie, apparence |
| Articles | Brouillons, demande de publication et édition autorisée | Validation et retour pour correction, catégories, séries et ordre (administrateurs) | Menu et affichage des articles |
| Actualités | Brouillons autorisés selon les droits ; publication directe uniquement si autorisée | Publication des brouillons par un administrateur, suppression et épinglage | — |
| Médiathèque | Fichiers, images, insertion et gestion des médias | — | — |
| Menu principal | — | — | Organisation des liens |
| Pied de page | — | — | Organisation des liens |
| Accueil | — | Composition et résultats, administrateurs seulement | Réglages du tirage, de la mesure et des images sur téléphone |
| Téléchargements | — | Fichiers et catégories | — |
| Contact | — | Messagerie pour les administrateurs | Destinataire, notifications, conservation de la corbeille |
| Affiliation | — | Produits, offres et partenaires, accès administrateur uniquement | Paramètres de présentation |
| Statistiques | — | Audience, provenance, passages des robots, journaux applicatifs, journal d’audit | Mode de mesure, comptage des robots et rétention |
| Partage social (plugin, depuis 1.0.3) | — | — | Réseaux, ordre, emplacements, présentation, couleurs et taille (administrateurs) |
| Protection des contenus | Corbeille (Récupérer un contenu supprimé) et versions dans les formulaires | — | Remise du site à une date antérieure et durées de conservation |
| Recherche | — | État et reconstruction de l’index | — |
| Authentification interne | — | Service interne sans entrée de menu | — |
| Thèmes | — | Alerte de mise à jour dans les cartes du tableau de bord | Choix du thème public, import, validation, installation et restauration |

Les fonctions d’un module désactivé ne sont pas ajoutées au menu. Les composants installés restent consultables dans Gestion des modules. Pour une extension tierce inconnue de l’inventaire, le classement utilise son accès déclaré. Les actions éditoriales autorisées aux rédacteurs figurent dans Rédaction ; les opérations courantes dans Administration et les interventions durables dans Configuration. Le rôle Rédacteur ne confère aucun droit de modifier la structure du site.

## Pages, Aide et site de départ (1.7.2)

- **Rédaction → Pages** : second type de contenu d’Articles, avec modèles. Ni auteur, ni date, ni catégorie. Publier avec des passages à compléter demande un bouton de confirmation. « Ajouter au menu » sur une page publiée.
- **Aide** (Rédaction) : les guides de P3 ; retirer ceux restés intacts demande le mot de passe.
- **Site de départ** (`Admin-starter.html`, administrateur, site neuf seulement) : choix de l’activité, aperçu, création avec mot de passe ; « Plus tard » laisse une ligne dans « À faire ».

## Formulaires et parcours

Ce qui s’allume ou s’éteint (un réglage, une fonction, une option) est un interrupteur ; choisir dans une liste et confirmer une suppression restent des cases à cocher. `var/admin/style.css` fait la différence d’après le nom du champ (`nom[]`, `confirm…`, `required` : case), sans rien à déclarer dans un module ; `class="keep-checkbox"` garde la case. Un interrupteur modifié affiche « Pas encore enregistré » (`var/admin/switches.js`). Interrupteurs et cases sont placés à gauche de leur libellé. Les libellés longs restent lisibles sur plusieurs lignes.

Les pages Identité, Référencement, Messagerie et Apparence enregistrent leurs propres champs. Les anciens liens Admin-config.html et Admin-config-themes.html restent valides. Les paramètres des modules possèdent leur entrée dans Configuration. La gestion des modules se trouve dans Configuration. Les alertes de mise à jour restent accessibles depuis le tableau de bord.

L’import d’un thème contrôlé et sans conflit déclenche son installation directement. Un conflit avec une personnalisation bloque l’installation et liste les fichiers. Le thème public est choisi séparément depuis Apparence du site. Les protections de sauvegarde, de restauration, de rôle et de formulaire sont conservées.

Depuis 0.9.3, le moteur peut installer une mise à jour signée depuis le back-office. La 0.9.4 fournit la clé publique officielle. Les actualités ne disposent pas encore d’un état intermédiaire « en attente » : le rédacteur sans droit de publication enregistre un brouillon, que l’administrateur publie après vérification.

## Vérification sur le serveur de test

Préparer une copie de test sauvegardée et utiliser le paquet exact de la version à valider. Vérifier son origine, son empreinte et sa signature selon son canal. Suivre le guide d’installation ou de mise à jour correspondant au scénario. Consigner l’environnement et distinguer installation neuve, mise à jour et restauration.

Ouvrir Admin.html après connexion puis examiner les trois espaces. Tester l’enregistrement d’une page de configuration et contrôler que les réglages des autres pages sont conservés. Vérifier avec un compte rédacteur que seuls ses accès autorisés apparaissent.

La documentation initiale de l’installateur est actualisée. Les articles documentaires déjà enregistrés dans une installation existante conservent leur contenu.

Sur le site public, le personnel connecté dispose d’un lien unique « Tableau de bord » vers `Admin.html` (depuis 1.0.1). Les trois boutons de l’en-tête ouvrent trois pages distinctes. Rédaction utilise le bleu, Administration l’orange et Configuration le violet. Le bloc de comptage éditorial est retiré du haut du tableau de bord.

## Règle permanente

Cette organisation est obligatoire pour toute création ou modification de module, de plugin ou du moteur. Elle est inscrite dans AGENTS.md et dans le guide de développement des modules. Le menu latéral est limité à l’espace courant. Depuis 1.4.3, l’accueil propose des tâches (« Que voulez-vous faire ? ») et l’état technique est dans « Santé du site ».

Le thème actif figure dans une carte d’état avec son nom en bleu. Les liens de mise à jour sont affichés uniquement si une version supérieure a été détectée. Une vérification indisponible doit être distinguée d’une absence de mise à jour.

Actualités est administré par le contrôleur du moteur et ne possède pas de config.php. Ce cas est pris en charge et testé pour les administrateurs, les rédacteurs et les modules désactivés. Tous les modules administrables livrés sont contrôlés par tools/smoke_test_admin_navigation.php.


## Corbeille, « Annuler » et versions — 1.5.9

Administration → Récupérer un contenu supprimé (`Admin-trash.html`, sous Rédaction pour le rédacteur qui peut supprimer ; décision de Marc du 22 décembre 2026) suit le module « Protection des contenus » : absente et en 404 s’il est désactivé. L’administrateur y voit les articles, actualités, catégories et séries, les filtre, les récupère sans mot de passe ; effacer et vider demandent le mot de passe (tâche en file) et le vidage n’emporte que les entrées présentes au moment du geste. Le rédacteur n’a l’entrée que s’il a le droit de supprimer ses articles, et n’y voit que ceux qu’il a lui-même créés et supprimés, dans ses catégories ; le serveur le vérifie à chaque envoi. Un contenu revient dans son état d’avant, en brouillon si la personne ne peut pas publier (un article en attente revient toujours en brouillon). Après une suppression, le bandeau vert porte « Annuler » (formulaire POST avec jeton, jamais de HTML libre).

« Versions précédentes » s’ouvre depuis le formulaire d’un article ou d’une actualité (`Admin-articles-versions-<id>.html`, `Admin-news-versions-<id>.html`), avec les droits de la modification. Seul le contenu est restauré.

## Écran d’article, programmation, e-mails et accueil — 1.5.9

- Écran d’article : titre, catégorie, texte et image d’emblée ; le reste sous « Plus d’options », rouvert en cas d’erreur. Les boutons disent le geste (brouillon, demander, publier, programmer) selon l’état et les droits.
- Une actualité se relit comme un article ; les dates se saisissent à l’heure du site, rappelée sous le champ.
- Actualité (1.6.3) : l’image principale est visible d’emblée sous le texte, avec le champ image commun ; elle sert à Google, aux partages et à l’accueil composé.
- E-mails : seulement les trois événements utiles, envoyés après l’action et sans jamais la bloquer ; la case « E-mails » de Mon compte est cochée par défaut. L’essai est immédiat, sans mot de passe, vers l’adresse du compte connecté.
- Accueil : « En relecture » et « Programmés » (rédacteur), audience de la semaine seulement si elle est mesurée, envoi refusé dans « À faire ».
- Thèmes en galerie avec essai privé ; chaque fonction est décrite, avec ce que change sa désactivation.

## Remettre le site à une date antérieure

Configuration → Protéger les contenus → Remettre le site à une date antérieure (`Admin-safety-rollback.html`). Chaque point est annoncé par sa date et la version de P3. Créer, revenir à un point et supprimer un point restent protégés par le mot de passe ; il n’y a aucune purge automatique.

## Module Accueil

Administration → Composer l’accueil (`Admin-home.html`, administrateurs seulement) présente une vue d’ensemble des zones (miniature, type, résumé, état, statut) réordonnable par boutons ou glisser-déposer, avec activation/désactivation directe. « Modifier » sur une zone (`Admin-home-edit-<id>.html`) ou « Ajouter une zone » (`Admin-home-new.html`) ouvrent un formulaire dédié au contenu, à la présentation et à la visibilité d’une seule zone. Configuration → Réglages de l’accueil (`Admin-home-settings.html`, administrateurs) règle le tirage, la mesure facultative et, depuis Accueil 1.2.8, « Masquer les images de l’accueil sur téléphone » (écrans de 640 px ou moins ; les vignettes ne sont alors ni affichées ni téléchargées, ordinateurs et tablettes les gardent). Administration → Résultats de l’accueil (`Admin-home-report.html`, administrateurs) consulte les compteurs. Composer et Résultats relèvent de la gestion courante ; seuls les réglages, rarement modifiés, restent en Configuration. Les entrées sont centralisées dans AdminNavigation ; elles disparaissent quand le module est désactivé. Le raccordement à la racine utilise le choix existant de page d’accueil dans Configuration → Identité. Les écrans de composition (vue d’ensemble, édition, réglages, résultats) sont interdits aux rédacteurs, y compris par accès direct.

## Déclarations des modules — socle 0.8.4

Les nouveaux modules déclarent leurs contributions dans `desc.xml`, bloc `AdminNavigation`. `AdminNavigation.php` les lit et réutilise le même inventaire dans les pages d’espace et le menu. Le module peut fournir plusieurs actions, chacune avec espace, rôle, icône et clé de traduction ; ses contrôleurs doivent vérifier les permissions côté serveur, sans se fier au masquage des menus. Une action accessible aux rédacteurs doit appartenir à Rédaction ; les déclarations donnant le rôle editor à une action Administration ou Configuration sont refusées. Les fonctions structurelles nécessitent toujours le rôle administrateur. Les fonctions réservées aux administrateurs peuvent être en Administration ou Configuration. Les modules sans déclaration conservent leur classement historique. Aucun classement particulier à Accueil n’est requis dans le moteur.

## Composition de l’accueil — 1.1.0

Administration → Composer l’accueil conserve son accès administrateur uniquement. La composition propose les derniers articles, un choix visuel de médias, un ordre par glisser-déposer ou boutons clavier, un aperçu sans publication et un enregistrement global atomique. Les raisons de masquage des zones sont visibles uniquement dans cet écran. L’aperçu montre les contenus et styles du module, sans le thème public. Les fichiers à téléverser doivent être enregistrés dans la zone avant l’aperçu. La pondération statistique reste inchangée.

## Composition de l’accueil : vue d’ensemble et édition par zone — 1.2.0

L’écran unique et dense de 1.1.0 est remplacé par deux écrans administrateur uniquement. La vue d’ensemble (`Admin-home.html`) réordonne et active/désactive les zones puis publie directement, sans étape d’aperçu séparée — à l’image des listes réordonnables Menu et Ordre des articles. L’édition d’une zone (`Admin-home-edit-<id>.html`, `Admin-home-new.html`) regroupe son contenu, sa présentation et sa visibilité, avec une aide contextuelle selon le type choisi ; la position numérique n’y est plus un champ visible, l’ordre résultant uniquement de la vue d’ensemble. Un enregistrement de zone invalide réaffiche ce même formulaire avec le message d’erreur et les valeurs saisies. La suppression d’une zone est repliée sous confirmation obligatoire, comme dans le module Sécurité. Les mécanismes serveur (enregistrement, suppression, aperçu/publication JSON) ne changent pas ; seule la présentation évolue.

## Relecture des articles : choix individuel

Le profil de chaque rédacteur comporte deux choix : **Relecture obligatoire**, sélectionné par défaut, ou **Publication directe**. Ce dernier donne également le droit de corriger ses propres articles publiés. L’administrateur peut choisir un autre mode pour chaque rédacteur sans modifier les droits des collègues.

Le rédacteur prépare un brouillon. S’il est soumis à relecture, il choisit « Demander la publication ». L’article passe en attente de relecture et reste invisible pour le public. L’administrateur peut l’accepter ou le renvoyer avec une explication ; le rédacteur lit celle-ci dans sa liste et son formulaire d’article. Dès qu’un article en attente est modifié, il redevient brouillon, et une nouvelle demande sera nécessaire. La publication et le renvoi sont protégés par des contrôles d’autorisation côté serveur, indépendants de l’affichage des boutons.

La migration du socle SQLite ajoute `review_note` (texte facultatif) à la table des articles sans en supprimer les données. Le numéro du schéma passe de 8 à 9. Les archives officielles d’Articles et de P3 restent à reconstruire avant diffusion ; une branche GitHub n’est pas une mise à jour du serveur.

Critère pratique de vérification : un rédacteur peut créer un brouillon, demander sa publication et retrouver une éventuelle demande de correction sans devoir comprendre des termes techniques. La refonte générale de la fiche utilisateur, l’ordre des champs de l’éditeur, le tableau de bord et les liens des thèmes restent des travaux distincts à vérifier en navigateur.

Sur petit écran, ouvrez le menu avec Entrée ou Espace. Le focus passe au premier lien du menu. Échap referme le menu et replace le focus sur son bouton.

## Relecture et listes restées ouvertes

Les actions de changement d’état portent l’empreinte de la version affichée. P3 compare cette empreinte au contenu enregistré dans la transaction qui effectue la transition. Une modification, une nouvelle soumission ou une action déjà effectuée invalide l’ancien formulaire si la version enregistrée diffère. Un refus HTTP 409 invite à recharger la liste et à relire la version actuelle. Les formulaires ouverts avant cette mise à jour doivent être rechargés.

## Configuration regroupée par module — 20 novembre 2026

La page Configuration et son menu latéral affichent une seule entrée par module. Si plusieurs fonctions appartiennent au même module dans cet espace, elles sont accessibles depuis une page-menu dédiée. Une fonction unique reste accessible directement. Le regroupement utilise l’inventaire commun et s’applique aux modules tiers. Accueil présente ses Réglages dans Configuration ; Composer et Résultats sont en Administration. Les fonctions du moteur sont regroupées dans Configuration du site. Le fil d’Ariane relie chaque fonction à sa page-menu. Les accès administrateur restent contrôlés côté serveur.

Les adresses existantes des écrans restent valides. Les nouvelles pages-menu sont calculées à partir des fonctions accessibles et des modules actifs. Un module désactivé ne possède plus de page-menu accessible. Rédacteurs et visiteurs sont refusés. Les pages-menu sont en lecture seule et refusent POST.

AdminNavigation::sections conserve l’inventaire des fonctions. Chaque entrée porte le préfixe de son module et son libellé de configuration. AdminNavigation::configurationGroups produit la navigation regroupée et les enfants à partir de cet inventaire. Les langues des modules peuvent fournir prefix_configuration pour leur groupe et label_short pour le nom court d’une fonction. Ces clés sont facultatives et possèdent des libellés de repli.

## Administration : gestion des articles — 20 novembre 2026

Administration et son menu latéral présentent une entrée « Gestion des articles ». Elle ouvre une page-menu donnant accès aux catégories, aux séries et à l’ordre des articles. Les adresses et les fonctions existantes sont conservées. Le fil d’Ariane permet de revenir à cette page-menu et son entrée reste sélectionnée dans chaque fonction. Le regroupement partage le mécanisme de Configuration ; une fonction unique reste directe. Les permissions administrateur restent contrôlées côté serveur. Aucun changement de données ni de version propre au module Articles : ce parcours est fourni par le moteur candidat 0.9.10.

## Gestion des modules — contrat 1.1

L'écran liste chaque module avec son état. Le bouton d'installation contrôle d'abord le ZIP : les refus citent le fichier fautif, les avertissements s'affichent après l'installation. « Désinstaller » ouvre un seul écran avec deux boutons : garder les données ou tout supprimer (copie de sécurité automatique, rien à saisir). Les modules livrés avec le moteur n'offrent que l'activation et la désactivation.

## Gestion des modules — refonte ergonomique, décembre 2026

Deuxième écran traité par l'ergonomie du back-office, à la suite de Composer l'accueil. Demande de Marc : la page était dense, mélangeait modules du moteur et extensions dans une même liste chargée de deux actions par ligne, et proposait un écran technique de suppression des données jamais relié à l'interface.

- **Vue d'ensemble** (`Admin-config-modules.html`, administrateurs seulement) : installation d'un module repliée sous « Ajouter un module » (`<details>`), puis deux groupes distincts. « Modules du moteur » (Articles, Accueil, Recherche, Menu principal) liste leur état sans aucun bouton : ils restent toujours actifs et ne se désinstallent pas. « Autres modules » liste chaque extension avec son état et un lien vers sa propre fiche ; l'écran ne porte plus aucune action d'activation, de désactivation ou de désinstallation directement.
- **Fiche d'un module** (`Admin-config-modules-<prefixe>.html`) : un écran séparé par module, avec son activation/désactivation puis, s'il peut être désinstallé, une section dédiée. « Désinstaller » y ouvre le même choix qu'avant (garder les données ou tout supprimer, copie de sécurité automatique), mais sur sa propre page plutôt qu'en haut de la liste. Après désinstallation, la fiche affiche le résultat (données gardées ou supprimées) avec un lien vers l'aperçu et, si les données sont gardées, vers « Données conservées ».
- **Données conservées** (`Admin-config-modules-retained.html` et `Admin-config-modules-retained-<prefixe>.html`, nouveaux) : relie enfin `ModuleLifecycle::retainedData()` et `purgeData()`, en place depuis le contrat 1.1 mais jamais exposés dans une page. La liste des modules retirés qui possèdent encore des tables ou des réglages est désormais visible et accessible depuis l'aperçu ; la suppression définitive exige de saisir le nom exact du module et fait une copie de sécurité de la base avant de l'effectuer.
- Les formulaires continuent de poster vers `Admin-config-modules.html`, quelle que soit la fiche affichée (même principe que Composer l'accueil) : la page affichée après l'action dépend de ce qui vient de se passer, pas de l'adresse du formulaire.
- Nouveau refus serveur : activer ou désactiver un module du moteur par POST direct est désormais refusé, en cohérence avec le refus déjà en place pour sa désinstallation.
- Maquette (trois écrans cliquables) validée par Marc le 3 décembre 2026 avant tout développement. Mécanismes serveur inchangés hormis le nouveau refus ci-dessus.

## Champs image — 1.4.2

Tout champ qui attend une image porte `data-p3-image-field` et offre trois possibilités : taper ou coller l'adresse (le champ reste un champ texte), « Importer depuis mon ordinateur » (l'image entre dans la médiathèque) et « Choisir dans la médiathèque », plus « Retirer l'image » et un aperçu des images du site. Le composant est `var/admin/image-field.js` ; il réutilise l'API de la Médiathèque et n'ajoute aucun contrôle serveur propre. Un réglage déclaré avec le type `image` (moteur ou `<SettingsPanels>` d'un module) le reçoit automatiquement. `data-p3-image-local="1"` restreint l'aide aux images du site (zones de l'accueil). Tout nouveau champ image d'un module doit porter le marqueur : `tools/smoke_test_image_fields.php` le vérifie.

## Lot 2 — « Que voulez-vous faire ? » et menus par tâche (1.4.3)

Décisions de Marc du 11 décembre 2026. L’accueil (`Admin.html`, libellé « Accueil » dans l’administration ; le lien public des thèmes garde « Tableau de bord ») affiche, dans l’ordre : un encart **À faire** quand une action est attendue (administrateur : articles à relire, amélioration disponible ; rédacteur : articles renvoyés pour correction), les **brouillons** du rédacteur (5 au plus, renvoyés d’abord), puis **Que voulez-vous faire ?** : six cartes dans un ordre fixe et le reste replié sous « Autres tâches ». Chaque carte porte la couleur de l’espace de sa fonction. Les tâches viennent de `AdminNavigation::tasks()` ; une tâche n’apparaît que si sa fonction est dans l’inventaire de la personne (rôle, module actif). Les cartes Rédaction / Administration / Configuration quittent l’accueil : les espaces restent dans la barre du haut. La version, les modules et le thème passent dans « Santé du site » (ancien « Diagnostics », route inchangée).

Menus : voir la règle « Menus regroupés par tâche » d’AGENTS.md. Rédaction : Écrire des articles, Écrire des actualités, Ranger les images et fichiers. Administration : Les personnes, Organiser les articles, Suivre le site, Proposer des produits et des fichiers (et, directement, Lire les messages). Depuis la 1.5.0, composer l’accueil est dans Configuration › Présenter le site, les modules sont dans Régler les services, et les messages non lus sont annoncés par une pastille et dans « À faire ». Configuration : Régler le site, Présenter le site, Régler les services, Protéger les contenus, Entretenir le site. Tests : `tools/smoke_test_admin_navigation.php` (groupes, libellés, tâches par rôle, module désactivé), `tools/test_home_browser.cjs` (accueil administrateur et rédacteur, pages-menus à 1280, 375 et 320 px).

## 1.4.4 — première utilisation

Après connexion, les personnes qui gèrent le site arrivent sur le tableau de bord. « Régler le site pas à pas » est la première des sept cartes visibles. Chaque enregistrement, publication, renvoi en brouillon ou mise à la corbeille d'un article ou d'une actualité est confirmé par un bandeau vert (`Flash`) ; « Composer l'accueil » indique si la composition est réellement l'accueil du site. Les actions de suppression parlent de corbeille quand le contenu y est envoyé.

**Réglages en attente (P3 1.5.0, étape 2).** Enregistrer l'identité, le référencement, les e-mails ou le thème met la modification en attente (bandeau violet, mention « En attente de validation » sous le champ) ; la validation, groupée et avec le mot de passe, se fait depuis la page de récapitulatif. Retirer une ligne ou tout abandonner ne demande rien : rien ne devient moins protégé.

**File de validation (P3 1.5.1).** Les actions protégées ne demandent plus le mot de passe au moment du geste : elles sont mises en file avec une description (« Supprimer le compte « marie » »). Un bandeau rouge en haut de page annonce « N tâches en attente de validation (récapitulatif) » ; le récapitulatif liste « Tâche 1 : … (supprimer) » puis « Valider les tâches restantes », qui demande le mot de passe une fois et exécute tout dans l'ordre. Les vérifications sans effet (mises à jour, santé du site) restent immédiates.

**Pages d'espace (P3 1.5.2, G3).** Administration et Configuration listent toutes leurs fonctions sous le titre de leur groupe, avec une phrase sous chaque carte ; le menu latéral déplie le groupe courant ; l'accueil met « Lire les messages reçus » parmi ses sept tâches visibles. Une fonction du catalogue (`AdminNavigation::taskCatalog()`) doit avoir sa phrase (`<libellé>_help`) en français et en anglais.

## Patch 1.5.4 (audit des écrans restants, 15 décembre 2026)

- Vocabulaire : « fonction » dans toute l'interface ; « module » reste réservé au fichier ZIP et à la documentation technique. « Menu de bas de page » devient « Pied de page ».
- Pied de page : chaque lien se déplace avec les flèches ↑ ↓ et la liste « Colonne » (clavier, téléphone), ou par glisser-déposer.
- Menu : le nom d'une entrée existante se modifie ; le sélecteur de pages propose « Page d'accueil » et « Accueil composé ».
- Rédacteur sans droit de publication : formulaire sans « Visibilité » ni bloc « Produits affiliés » vide.
- Le texte posé par un module n'est plus écrasé par les textes de langue du moteur (`includes/lang.php`).

## Mises à jour des fonctions et des thèmes — 1.6.0

Un bouton par élément et « Tout mettre à jour », sans téléchargement de ZIP ni mot technique (ni « catalogue signé » ni « empreinte »). Chaque élément devient une tâche à valider. Trois situations distinctes à l'écran : à jour, mise à jour disponible, vérification impossible ; une version qui demande un P3 plus récent s'affiche sans bouton avec la raison. Les fonctions et thèmes non installés sont listés à part (« Fonctions disponibles », « Autres thèmes disponibles »). L'envoi d'un ZIP reste replié et signalé comme non vérifié.

## Agenda des événements — 1.6.4

- « Annoncer des événements » se trouve dans Rédaction, « Régler l'agenda » dans Configuration. Les deux sont réservés à l'administrateur et disparaissent quand la fonction est désactivée.
- La liste a quatre onglets : à venir, passés, brouillons, supprimés. Supprimer est réversible ; effacer pour de bon demande le mot de passe.
- Publier un événement incomplet est refusé en nommant ce qui manque, sans perdre la saisie.
- Lieux, catégories et réglages passent par la file des actions à valider, comme les autres pages de Configuration.
- « Composer l'accueil » propose la zone « Prochains événements » quand la fonction est active.

## Recherche des événements — 1.6.5

- La recherche publique propose « Événements » dans son filtre quand l'agenda est actif ; les événements à venir passent avant les anciens.
- L'écran d'administration de la recherche compte les événements dans les contenus indexés.

## P3 1.6.6 — état du site à la connexion

La bande « État du site » redemande la liste officielle et la version de P3 à la première visite après une connexion, puis quand la réponse a plus d’un quart d’heure. « À jour » n’est affiché que sur une réponse réussie.

## Éditeur de thème — 1.7.0

Configuration › Présenter le site › Thèmes, bouton « Personnaliser » sur les thèmes réglables. Écran large sans menu latéral ; le fil d’Ariane reste le retour. Aperçu du vrai site à gauche des réglages : « Cette page », « Style général », « Textes ». Le brouillon s’enregistre seul et sans mot de passe, car il n’a aucun effet sur le site ; publier et revenir en arrière passent par la file des tâches. Administrateur seulement, contrôlé côté serveur.

## Actualités d'autres sites — fonction 1.0.0

- « Afficher les actualités d'autres sites » se trouve dans Administration depuis la 1.0.1 (remarque de Marc du 25 décembre 2026 : ce n'est pas de la rédaction), réservé à l'administrateur, et disparaît quand la fonction est désactivée. Il n'est pas dans Configuration : tout envoi y attend le mot de passe, donc l'aperçu avant l'ajout aussi.
- Deux étapes : donner l'adresse d'un site, puis vérifier l'aperçu et le nom avant d'afficher. Aucun réglage. Chaque refus dit quoi faire ; « RSS » n'est cité que pour aider à chercher le bon lien.
- Retirer un site est immédiat et peut être annulé. Une lecture en panne est signalée à côté du site, sans rien effacer.
- « Composer l'accueil » propose la zone ; elle porte le nom du site suivi quand il est seul.

## Galerie et réponses repliables — 1.7.4

- Rédaction : « Publier des images » (albums) et « Photothèque ». Ouverts à l’administrateur et au rédacteur en publication directe ; absents pour les autres.
- Configuration, « Régler les services » : « Régler la galerie » (nom public).
- L’éditeur d’album tient sur une page : texte, images (envoi, ordre à la poignée ou par les boutons, rotation, couverture), réglages avec aperçu, emplacement, personnes, puis « Publier l’album » ou « Enregistrer le brouillon ». « Ajouter au menu » apparaît après publication.
- Formulaire d’un article ou d’une page : section « Albums » ; sur une page, case « Réponses repliables ».
- Protection des contenus : rappel que les images de la galerie ne sont pas dans les points de retour.

