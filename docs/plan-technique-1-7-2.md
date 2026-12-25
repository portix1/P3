# P3 1.7.2 : pages et site de départ

Cadrage fait avec Opus le 25 décembre 2026 ([document](https://claude.ai/artifact/JsHcba3ypVG7meN5bir3cK)). Marc a choisi **A pour les cinq questions**. Ce plan sert de consigne pour le code (Sonnet), sur la branche `feature/1.7.2`. Une seule validation à la fin. Aucun code n'est écrit à ce stade.

## 1. Ce qui est décidé

| Choix de Marc | Règle |
| --- | --- |
| 1A | Une page est un second type de contenu du module Articles, pas un nouveau module |
| 2A | L'activité est demandée à la première connexion, pas dans l'installeur |
| 3A | Les pages de départ naissent en brouillon |
| 4A | Sur un site neuf, les guides de P3 sont lus dans « Aide », hors du site public |
| 5A | Les pages suivent les règles de rédaction des articles ; le menu reste à l'administrateur |

**Hors de la 1.7.2** : pages imbriquées, formulaire d'inscription, copie du site à télécharger, effacement des vieux messages, événements répétés, newsletter, galerie, FAQ.

## 2. Constats de départ (lus dans le code de la 1.7.1, `2b5f448`)

- `SiteInstaller` publie dix guides et deux actualités, avec `defaultpage` = `news`. Un site anglais reçoit une seule actualité.
- **Accueil est livré désactivé** (`desc.xml`, `Enabled` 0). Le site de départ doit l'activer avant de le choisir comme page d'accueil.
- Une colonne ajoutée par `desc.csv` est `NULL` sur les lignes existantes. Lire le type avec `COALESCE(kind, 'article')`.
- `published_at`, l'auteur et les mises à jour s'affichent selon un réglage commun à tout le site (`ArticleByline`).
- « Derniers articles » et les autres zones de l'accueil filtrent par catégorie : un contenu sans catégorie en est déjà absent. La page `articles.html`, elle, montre les articles sans catégorie.
- Les flux RSS, Atom et JSON (`DiscoveryFiles::collect()`) prennent tous les articles publiés.
- Le menu public affiche chaque lien sans vérifier sa cible ; `PageCatalog::isMissing()` ne sert qu'aux écrans d'administration. Le pied de page fait de même.
- `menu/index.php` marque l'entrée courante d'après le premier mot de l'adresse. Un contenu ouvert par son adresse courte a la route `articles` : son propre lien ne serait pas marqué, et « Articles » le serait à tort.
- La corbeille et les versions enregistrent la ligne entière (`SELECT *`), donc le type aussi. `restoreRevision()` ne rend que le texte et les images : le type actuel reste.
- `ArticlePermissions::category()` refuse déjà un contenu sans catégorie à un rédacteur limité à certaines catégories. Il n'écrira donc pas de pages.
- `install-protocol.json` ne cite pas l'agenda : l'installeur ne le propose pas.

## 3. Ce que cela touche

| Composant | Version | Changement |
| --- | --- | --- |
| Moteur | 1.7.2 | Site de départ, « Aide », « À faire », sélecteur de pages, flux, migration 28 |
| Articles (socle) | 1.6.11 | Type de contenu, écran des pages, modèles, conversion |
| Menu, pied de page (socle) | patch suivant | Lien d'une page non publiée caché, entrée courante |

Accueil, Recherche et l'installeur ne changent pas. Numéros à revoir si une autre version sort avant.

## 4. Données

- `articles.kind` : `text`, facultatif, `article` ou `page`, ajouté à `desc.csv` et par la **migration 28** pour les sites existants. Toute autre valeur est lue comme `article`.
- Une page a toujours `category_id` vide, sans série ni article lié. Contrôle dans `ArticleRepository`, pas seulement dans le formulaire.
- Réglage `starter` dans la configuration du site : `pending`, `done` ou `skipped`. Seul `SiteInstaller` écrit `pending`. **Absent = site existant** : la question n'est jamais posée.
- Aucune table nouvelle.

## 5. Les pages

**Public**
- Adresse `<nom>.html`, comme un article. Fil d'Ariane sans « Articles ».
- Jamais d'auteur, de date, de série, d'articles liés ni de « précédent / suivant », quels que soient les réglages.
- Absente de `articles.html`, des catégories, des sous-menus et des trois flux. Présente dans la recherche, le plan du site et `llms.txt`.
- Métadonnées de type `website`, sans données `TechArticle`.
- Aucun gabarit de thème à modifier : la page utilise celui du module Articles.

**Administration**
- « Écrire une page » dans Rédaction et dans « Que voulez-vous faire ? », pour l'administrateur et le rédacteur autorisé. Liste « Pages » séparée de celle des articles (`Admin-articles-pages.html`).
- Même formulaire que l'article, sans catégorie, série, articles liés ni auteur. Brouillon, relecture, programmation, enregistrement automatique, aperçu, versions et corbeille fonctionnent comme pour un article. L'aperçu et l'enregistrement automatique doivent conserver le type.
- La corbeille et les e-mails de relecture disent « page ».
- **« En faire une page »** et **« En faire un article »** dans les options. L'adresse ne change pas. La catégorie, la série et les liens sont retirés, après un message qui le dit ; un article reconverti revient sans catégorie. Une version est enregistrée avant.
- **« Ajouter au menu »** après la publication, pour l'administrateur : ouvre `Admin-menu.html` avec le nom et la page préremplis. L'envoi passe par la file de validation.
- Sélecteur de pages : groupe « Pages » avant « Articles », par ordre alphabétique.

**Modèles**
- Page vide, Équipe, Horaires et accès, Tarifs, Questions fréquentes, Mentions légales, Vie privée. Textes dans `var/modules/articles/page-templates/fr.json` et `en.json`, nettoyés par `PortixHtmlSanitizer` comme toute saisie.
- Un passage à remplacer s'écrit `[À compléter : vos horaires]` (`[To complete: …]` en anglais). À la publication, s'il en reste, P3 les nomme et propose « Continuer à écrire » ou « Publier quand même ». Même contrôle à la programmation, et pour l'administrateur qui accepte une relecture.
- Les deux modèles juridiques disent dans l'éditeur que le plan est à adapter et n'est pas un avis juridique. Cette phrase n'entre pas dans le texte de la page.
- « Vie privée » décrit ce que P3 fait réellement : messages de contact, statistiques, session de connexion. Vérifier chaque phrase dans le code au moment de l'écrire.

## 6. Le site de départ

**À l'installation.** `SiteInstaller` ne crée plus de guides ni d'actualités, dans les deux langues, et écrit `starter` = `pending`. Tant que la question est ouverte, l'accueil public affiche le nom du site et « Ce site est en préparation », jamais une erreur 404.

**À la première connexion d'un administrateur.** L'accueil de l'administration ouvre sur « Que voulez-vous présenter ? » (`Admin-starter.html`).

| Réponse | Pages, en brouillon | Fonctions conseillées |
| --- | --- | --- |
| Un club sportif | Le club, Équipes, Entraînements et accès, Tarifs | Agenda, Contact, Partage |
| Une association | Qui sommes-nous, Nos activités, Nous rejoindre | Agenda, Téléchargements, Contact |
| Un cabinet | L'équipe, Horaires et accès, Tarifs, Urgences | Contact |
| Un commerce ou un artisan | Ce que nous faisons, Horaires et accès, Questions fréquentes | Contact, Statistiques |
| Un blog | À propos | Partage, Contact |
| Autre, ou site vide | Aucune | Contact |

- « Mentions légales » et « Vie privée » s'ajoutent à chaque réponse sauf « site vide », avec leurs liens dans le pied de page.
- Avant de valider, l'écran montre ce qui sera créé. L'envoi passe par `PortixSecurity::requireConfirmation()`, comme toute action qui touche au menu et à l'accueil : une seule validation, un seul mot de passe.
- `StarterSite::apply()` agit dans une transaction : pages, menu, pied de page, zones de l'accueil, activation d'Accueil, puis `defaultpage` = `home` et `starter` = `done`. La configuration est un fichier : elle est écrite en dernier, et un nouvel essai après une panne ne crée rien en double.
- **Accueil** : grand titre avec le nom du site et un bouton vers la première page, actualités, prochains événements si l'agenda est actif. Le bouton n'apparaît qu'une fois sa page publiée. L'accueil doit être beau sans photo, sur tous les thèmes.
- **Menu** : Accueil, pages créées, Agenda s'il est actif, Contact s'il est installé.
- Une fonction conseillée et absente est présentée avec un lien vers son installation. Rien n'est téléchargé seul.
- « Plus tard » garde la question dans « À faire ». « Je construis mon site moi-même » écrit `skipped`, active l'accueil actuel par actualités et ne repose plus la question.
- L'agenda est ajouté à `install-protocol.json`, si l'essai avec l'installeur 1.0.0 publié confirme qu'il l'accepte.

**Vocabulaire.** Ces réponses sont les seules à nommer une activité. Le reste de l'interface ne suppose aucun public.

**« À faire ».** « 4 pages à compléter » mène à la liste des pages, filtrée sur les brouillons qui contiennent un passage à remplacer. Disparaît quand il n'en reste aucune.

**Lien d'une page non publiée.** Menu et pied de page publics cachent un lien interne quand sa cible est une **page** en brouillon, programmée ou en attente. Les autres liens gardent leur comportement, pour ne rien changer sur les sites existants. Une seule requête pour tout le menu. Les écrans d'administration affichent « caché jusqu'à la publication ».

## 7. « Aide »

- `Admin-help.html`, ouverte à l'administrateur et au rédacteur, lit les guides dans `default-content.json` : administration, rédaction, installation, diagnostics. Le rédacteur ne voit que le sien.
- Les guides pour développeurs sont remplacés par un lien vers p3.universguitare.be.
- Les guides existent en français seulement : un site anglais l'indique et propose le lien.
- L'aide suit la version du moteur : plus de migration de guides pour les sites neufs. `DefaultContentRefresher` reste pour les sites existants, et `default-content.json` garde son format et son historique.

## 8. Sites existants

- Migration 28 : colonne `kind`, puis `DefaultContentRefresher` pour les guides mis à jour. Aucun contenu, menu ni accueil modifié.
- « Retirer les guides de P3 du site » dans « Aide », pour l'administrateur : déplace dans la corbeille ceux restés tels que livrés (empreintes de `default-content-history.json`). Les guides modifiés et leurs catégories encore utilisées restent. Passe par la file de validation.
- **Retour à la 1.7.1** par point de retour : base et code reviennent ensemble. Si seul le code revient, les pages réapparaissent comme des articles sans catégorie. À prouver par un test.

## 9. Sécurité

- Type, droits et passage d'un type à l'autre sont contrôlés côté serveur, en GET comme en POST, y compris par adresse directe.
- Un rédacteur ne peut ni ouvrir `Admin-starter.html`, ni ajouter au menu, ni retirer les guides.
- `StarterSite::apply()` refuse un site dont `starter` n'est pas `pending`, même si la tâche était déjà en file.
- Une page non publiée répond 404 et n'apparaît ni dans la recherche, ni dans le plan du site, ni dans `llms.txt`.

## 10. Tests

- **Base** : vraie base 1.7.1 vers 1.7.2, écriture réelle dans `kind`, anciennes lignes lues comme articles, rendu public identique avant et après.
- **Pages** : créer, publier, relire, programmer, convertir dans les deux sens, corbeille, versions, enregistrement automatique, aperçu, deux modifications simultanées.
- **Présence et absence** : liste, catégories, zones de l'accueil, flux, recherche, plan du site, `llms.txt`, sous-menus, entrée courante du menu.
- **Départ** : les six réponses, en français et en anglais, avec et sans Agenda et Contact, « Plus tard », « Je construis mon site moi-même », panne au milieu puis second essai, double envoi, Actualités désactivées.
- **Droits** : administrateur, rédacteur avec relecture, rédacteur direct, rédacteur limité à des catégories, visiteur (`smoke_test_admin_navigation.php` étendu).
- **Passages à compléter** : publication, programmation, acceptation d'une relecture, texte légitime entre crochets.
- **Installation** : archive complète et installeur 1.0.0 publié. Adapter les tests qui comptent les guides (`smoke_test_installer.php`, `smoke_test_documentation.php`, `smoke_test_home_http.php`).
- **Rendu** : accueil de départ et page sur tous les thèmes, ordinateur et téléphone, clavier et contraste.

Aucun test de charge chez l'hébergeur, ni essai sur le PC de Marc.

## 11. Ordre de réalisation

1. Type de contenu, migration, exclusions et affichage public, avec leurs tests.
2. Écrans des pages, modèles, passages à compléter, conversion.
3. Menu et pied de page : lien caché, entrée courante, « Ajouter au menu ».
4. « Aide », puis retrait des guides sur un site existant.
5. Site de départ, « À faire », installation.
6. Thèmes, documentation (UX-BACK-OFFICE, guides, notes de version), captures pour Marc.

Rien n'est fusionné ni publié avant l'accord de Marc. **À la publication** : release 1.7.2 signée par Marc, puis mode d'emploi et page « Choisir P3 pour votre organisation » de p3.universguitare.be mis à jour.
