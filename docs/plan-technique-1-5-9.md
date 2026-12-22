# P3 1.5.8 et 1.5.9 : récupération des articles, puis lot 5 « annuler et corbeille »

Cadrage fait avec Opus le 22 décembre 2026 ([document](https://claude.ai/artifact/JCrChN5mjhNkwrF2ZA2r32)). Marc a choisi **A pour les cinq questions**. Ce plan sert de consigne pour le code (Sonnet). Il y a deux versions et deux branches : `fix/1.5.8-restaurer-article`, puis `feature/1.5.9-lot5`.

## 1. P3 1.5.8 : récupérer un article (correctif seul)

Fait et fusionné dans main le 22 décembre 2026 (PR #102, `b843a00`). Cette section est gardée pour mémoire.

**Défaut.** `ContentSafetyRepository::restoreArticle()` donne `review_note` à `execute()` alors que l'`INSERT` n'a pas ce paramètre. PDO lève « column index out of range », la transaction est annulée et l'article reste dans la corbeille. Présent depuis `803848a` (13 novembre 2026). Reproduit le 22 décembre avec le vrai code sur une base neuve.

**À faire**
- Ajouter à l'`INSERT` `review_note` et `content_updated_at` (cette colonne est aujourd'hui perdue au retour).
- `restoreNews()` : rétablir l’épingle, perdue elle aussi. Elle vit dans la table `news_pins` (et non dans une colonne de `news`), effacée à la suppression. Une ancienne entrée sans la clé `is_pinned` reste non épinglée.
- Test dans `tools/smoke_test_content_safety.php` : article publié avec note de relecture, `content_updated_at` et média de partage ; suppression réelle, récupération, puis comparaison de **toutes** les colonnes de la ligne. Même test pour une actualité épinglée. Comparer aux colonnes de `PRAGMA table_info`, pour qu'une future colonne oubliée fasse échouer le test.
- Entrée de corbeille ancienne, sans les clés récentes : récupérable.

Pas de migration, pas de changement d'écran. Versions : moteur 1.5.8.

## 2. P3 1.5.9 : ce qui est décidé

| Choix de Marc | Règle |
| --- | --- |
| 15 décembre | Corbeille dans Rédaction, récupérer sans mot de passe, vider protégé |
| 2A | Le rédacteur ne voit que les articles qu'il a lui-même supprimés |
| 3A | Un contenu revient dans son état d'avant ; en brouillon si la personne ne peut pas publier |
| 4A | Versions précédentes dans l'article ou l'actualité, pour qui peut le modifier ; seul le contenu revient |
| 5A | « Annuler » et corbeille pour articles, actualités, catégories et séries |

## 3. Données : une copie complète, sans migration

Le contenu de `snapshot_json` est enrichi ; les tables ne changent pas. Les anciennes entrées restent lisibles (clé absente = rien à rétablir).

- **Article** : ajouter `_series` (série et position), `_related` (articles liés, dans l'ordre), `_related_from` (articles qui pointaient vers lui), `_reading` (sommaire), et `_affiliate_products` si la table existe. Lire **avant** le `DELETE`, car les clés étrangères effacent ces lignes en cascade.
- **Produits affiliés** : `affiliate_article_products.article_id` n'a pas de clé étrangère, donc les liens restent orphelins après la suppression. Les copier, puis les supprimer avec l'article. Le moteur ne doit pas dépendre du module : passer par une interface facultative à côté de `ArticleEditorSection` (par exemple `ArticleTrashParticipant` : `snapshot(int $id): array`, `restore(int $id, array $data): void`, `forget(int $id): void`). `ArticleEditorSection` ne change pas, pour rester compatible avec les modules tiers.
- **Série** : nouveau type `article_series` (titre, description, `show_title`, parties ordonnées). Au retour, ignorer les articles disparus et ceux qui appartiennent désormais à une autre série (`article_id` est unique).
- **Transaction** : copie et suppression dans une seule transaction, pour les quatre types. Aujourd'hui, `moveToTrash()` et `deleteArticle()` sont séparés : une coupure entre les deux laisse un doublon.

**Numéro interne réutilisé.** `articles.id` n'est pas `AUTOINCREMENT` : si le dernier article est supprimé, le suivant prend son numéro. Conséquences vérifiées : récupération refusée (`safety_restore_conflict`) et anciennes versions mélangées. À faire :
- À la mise à la corbeille, mettre les versions de côté : `content_type` devient `article@<id de corbeille>`. Elles reprennent leur type et le bon numéro à la récupération, et sont supprimées avec l'entrée (effacement, vidage, purge).
- À la récupération, si le numéro est pris, insérer sans `id` et rattacher versions, série, liens et produits au nouveau numéro. Même règle pour les catégories et les séries.
- Si l'adresse est prise, utiliser l'adresse libre suivante (`uniqueSlug`) et l'annoncer dans le message.
- `revisions()` et les écrans ignorent les types contenant `@`. `captureRevision()` garde sa liste blanche.

## 4. Corbeille dans Rédaction

- Route du moteur `Admin-trash.html`, contrôleur `src/Controller/Admin/TrashAdminController.php`, gabarit `var/admin/templates/trash.tpl`. Entrée « Récupérer un contenu supprimé » dans l'espace `writing` de `AdminNavigation` (ajout direct et `taskCatalog()`, ordre 40), et tâche dans « Autres tâches » de l'accueil.
- L'entrée suit le module `safety` : s'il est désactivé, elle disparaît et la route répond 404. `Admin-safety.html` redirige vers `Admin-trash.html` (GET seulement).
- **Rédacteur** : l'entrée n'apparaît que s'il a `delete_own`. Il voit les entrées de type `article` dont `deleted_by` et `created_by` sont lui, dans ses catégories autorisées. Contrôle côté serveur sur chaque envoi, y compris par adresse directe avec le numéro d'une autre entrée. Il ne peut ni vider ni effacer.
- **Administrateur** : tout, avec un filtre par type.
- Colonnes : contenu, type, « Supprimé le … par … », « Effacé le … » (ou « Conservé sans limite »), et une phrase d'effet : « Reviendra en ligne » ou « Reviendra en brouillon ». Lien vers le réglage de conservation pour l'administrateur.
- **Récupérer** : POST avec jeton, immédiat, sans file. Statut : si `published` et que la personne n'a pas `publish`, écrire `draft` ; `pending` devient `draft` (règle « modifier un article en attente le replace en brouillon »). IndexNow n'est annoncé que pour un contenu effectivement en ligne.
- **Effacer définitivement** et **Vider la corbeille** : administrateur, `PortixSecurity::requireConfirmation($user, 'trash.delete' | 'trash.empty')`. La page est hors de Configuration : le contrôleur doit donc appeler lui-même la confirmation. Vider efface les entrées présentes **au moment du geste** (`max_id` dans le formulaire), pas celles ajoutées avant la validation. Compléter `TaskDescriber` ; la recherche du libellé de page (`includes/engine.php`) ne parcourt que `configuration` et `management`, ajouter `writing`.
- Les tâches `restore_trash` et `delete_trash` déjà en attente sur `Admin-safety` lors de la mise à jour doivent rester rejouables : garder ces deux actions dans `var/modules/safety/config.php` pour cette version.
- Journal : `trash.restore`, `trash.delete`, `trash.empty`, avec type, titre et numéro.

## 5. « Annuler » dans le message vert

- `Flash::set()` accepte une action facultative : adresse, champs cachés, libellé. Elle est gardée en session et affichée par `var/admin/index.tpl` comme un petit formulaire POST avec jeton CSRF. Jamais de HTML libre. Le rejeu des tâches (`Flash::pull()`) ne lit que le texte : garder cette signature et ajouter une méthode pour l'action.
- Après la suppression d'un article, d'une actualité, d'une catégorie ou d'une série : « … mis à la corbeille. **Annuler** ». L'action appelle la même récupération que la corbeille, puis revient à la liste d'origine avec « Suppression annulée ».
- Droit d'annuler : la personne qui vient de supprimer. Pas de délai propre : l'entrée est dans la corbeille.
- Les messages de suppression des catégories et des séries, aujourd'hui absents, sont ajoutés, et leur fenêtre dit « Mettre à la corbeille ». Si `safety` est désactivé, garder les textes « définitivement » et ne pas proposer « Annuler ».

## 6. Versions précédentes

- Lien « Versions précédentes » dans le formulaire de l'article et de l'actualité. Pages `Admin-articles-versions-<id>.html` et `Admin-news-versions-<id>.html` : date, personne, titre, « Lire », « Restaurer cette version ». Mêmes droits que la modification (`allowed($user, 'edit', …)`, `NewsPermissions::allows($user, 'edit', $news)`).
- « Lire » réutilise l'aperçu existant (`SessionPreviewStore`), sans rien enregistrer.
- `restoreRevision()` ne reprend que le contenu. Article : `title`, `summary`, `body`, `featured_image`, `share_media`. Actualité : `title`, `intro`, `body`. Restent inchangés : état, adresse, catégorie, position, auteur, dates de création et de publication, note. `updated_at` prend l'heure courante. La version remplacée est capturée avant.
- Article en attente de relecture : la restauration le replace en brouillon, comme une modification. Un article publié n'est modifiable que par qui a `edit_published` ; la restauration suit la même règle.
- Contrôle de version (`ArticleReviewPolicy::assertVersion`) pour ne pas écraser une modification faite entre-temps ; copie de récupération automatique (`autosaves`) supprimée après restauration.
- Vérifier que le numéro de version appartient bien au contenu de l'adresse. IndexNow : annoncer seulement si l'article est en ligne.
- L'écran `Admin-safety-revisions.html` disparaît du module et redirige vers la liste des articles. L'action `restore_revision` déjà en file reste rejouable, avec la nouvelle règle.

## 7. Restaurer le site entier

- Reste dans Configuration › Protéger les contenus, avec la file de validation. L'entrée `nav_safety` devient « Remettre le site à une date antérieure » et ouvre `Admin-safety-rollback.html`.
- Une ligne : « Le site du 15 décembre 2026 à 18 h 00 (P3 1.5.3) ». Le nom technique reste dans le formulaire, pas à l'écran.
- Avertissement avant le geste : « Tout ce qui a été écrit ou reçu depuis cette date disparaîtra du site : articles, messages, comptes. L'état actuel est d'abord gardé comme point de retour. »
- Retirer les mots « fichiers applicatifs », « mise à jour manuelle » et « point de restauration complet ». Retirer aussi la case de confirmation en double de la suppression d'un point (champ caché, comme en 1.5.3).

## 8. Hors du lot

Produits affiliés, téléchargements, médias et commentaires supprimés ; « Annuler » général ; comparaison côte à côte de deux versions ; e-mails (lot 6).

## 9. Ordre de travail et tests

1. Branche 1.5.8 : section 1, validation complète, PR. Fusion et publication sur accord de Marc.
2. Section 3, avec tests de dépôt : aller-retour complet des quatre types, numéro repris, adresse prise, versions suivies, purge, ancienne entrée, module Affiliation absent.
3. Section 4, avec tests de droits : administrateur, rédacteur avec et sans `delete_own`, visiteur, entrée d'autrui, module désactivé, vidage mis en file puis rejoué.
4. Section 5, puis section 6 (dont : une ancienne version en brouillon ne retire plus un article du site).
5. Section 7, textes français et anglais.
6. Versions (moteur 1.5.9, Articles, Protection des contenus, Affiliation), `UX-BACK-OFFICE.md`, guides administrateur et rédacteur, notes de version, ROADMAP. Si les guides intégrés changent : `default-content.json`, `build_default_content_history.py` et une étape de migration `DefaultContentRefresher` (seule migration possible du lot).
7. `validate_release.php`, `smoke_test_admin_navigation.php`, `smoke_test_home_http.php`, `smoke_test_install_routes.php`, test navigateur et `recette_back_office.php`.

Le PC XAMPP de Marc est en panne : essais dans l'environnement de Claude, captures (ordinateur et téléphone) envoyées à Marc avant toute demande de fusion.
