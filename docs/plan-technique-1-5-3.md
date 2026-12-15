# P3 1.5.3 : lot 4 « menu par choix » et confirmations sans case en double

Cadrage fait avec Opus le 15 décembre 2026. Marc a choisi **A pour les quatre questions**. Ce plan sert de consigne pour le code (Sonnet), sur la branche `feature/1.5.3-lot4`, qui part de la PR #86.

## 1. Ce que contient la 1.5.3

1. **PR #86** (déjà codée) : la mise à jour de version n'a plus sa case « Je confirme… », et la file de validation reste la seule confirmation.
2. **Thèmes** (demande de Marc du 15 décembre 2026, **fait dans la PR #86** par son fil ; la branche du lot 4 reprendra la dernière version de #86) : on retire de la même façon les cases `themes_confirm` d'« Installer » et de « Revenir à la version précédente » (`var/admin/templates/themes.tpl`, lignes 27 et 32). On garde un champ caché `themes_confirm=yes` pour que `includes/themes.php` reste inchangé, et la phrase de confirmation devient un simple paragraphe. Une assertion s'ajoute dans `tools/smoke_test_confirmation.php`, sur le modèle de la PR #86.
3. **Correction de la file sur les écrans de structure** (choix 4A du cadrage G3) : voir section 2.
4. **Un sélecteur de pages commun** au menu, au pied de page et à la page d'accueil du site : voir sections 3 et 4.

Il n'y a pas de migration de base de données (choix 4A ci-dessous).

## 2. Version en attente et envoi qui remplace le précédent (choix 1A)

Aujourd'hui, `Admin-menu`, `Admin-footer…` et `Admin-home…` sont capturés en entier par `PendingTasks::capture()` (`includes/engine.php`, vers la ligne 258). Ensuite l'écran relit la base. Il affiche donc l'ancien menu, et un second envoi s'ajoute au premier dans la file.

À faire :
- `PendingTasks::latestForRoute(account, route)` renvoie la dernière tâche de cet écran, champs compris. `PendingTasks::replaceForRoute(...)` capture la nouvelle tâche et retire les anciennes de la même route, dans une transaction, en supprimant aussi leurs fichiers.
- Une liste blanche des routes « à version unique » : `Admin-menu`, la route du pied de page et la vue d'ensemble de Composer l'accueil. Pour l'édition d'une zone de l'accueil, la clé est la route complète (`Admin-home-edit-<id>`), ce qui donne une tâche par zone. Les autres routes gardent le comportement actuel, une tâche par envoi.
- Écrans du menu et du pied de page : si une tâche existe, l'écran se construit à partir de ses champs, pas de la base. Un bandeau dit « Version en attente de validation, pas encore visible sur le site », avec un bouton « Revenir à la version en ligne » qui retire la tâche.
- Composer l'accueil : même règle pour l'ordre et l'activation des zones (vue d'ensemble), et pour le contenu d'une zone (écran de la zone). Une image envoyée et encore en attente s'affiche comme « image en attente », sans aperçu, et c'est accepté.
- Le rejeu ne change pas, puisque la tâche contient l'état complet de l'écran.
- Tests : deux envois successifs donnent une seule tâche, l'écran montre le second envoi, et après validation le site montre le second envoi.

## 3. Sélecteur de pages (choix 2A)

Un composant commun : un service PHP `Portix\Navigation\PageCatalog` et un script `var/admin/page-picker.js`, marqué par `data-p3-page-picker`, sur le modèle de `image-field.js`.

Une liste déroulante groupée, dans cet ordre :
1. **Fonctions du site** : les pages publiques des modules actifs (Actualités, Articles, Contact, Recherche, Téléchargements…). Elles sont à recenser depuis les modules installés, avec un nom lisible. Si un module tiers n'en déclare pas, rien n'est affiché pour lui.
2. **Catégories d'articles**.
3. **Articles** publiés, filtrés par un champ de recherche. La recherche se fait côté serveur, sur une route d'administration en GET qui renvoie du JSON, avec un plafond d'environ 20 résultats.
4. **Autre adresse** : un champ libre, avec les règles actuelles de `normaliseMenuUrl` (http/https ou adresse relative).

Sans JavaScript, le champ d'adresse reste un champ texte, comme aujourd'hui.

## 4. Où le sélecteur s'utilise (choix 1A et 3A)

- **Menu principal** : « Ajouter un lien » ouvre le sélecteur. Le choix d'une page remplit le nom du lien avec son titre, et ce nom reste modifiable. Le champ « description » passe dans un « Plus d'options » replié. **On ne fabrique plus d'adresse à partir du nom** : `localUrlFromName` n'est plus appelé à l'ajout. On le garde pour les liens existants dont l'adresse est vide, afin de ne rien casser.
- **Pied de page** : même sélecteur pour chaque lien.
- **Page d'accueil du site** (réglage `defpage`, type `page` de `SettingsCatalog`) : le type `page` s'affiche avec le sélecteur, dans la page Identité et dans « Me guider ». La valeur stockée ne change pas : une adresse sans « .html ».

## 5. Page renommée ou supprimée (choix 4A)

Pas de suivi automatique et pas de migration. Les écrans du menu et du pied de page vérifient chaque lien interne (article, catégorie ou fonction connue). Si la page n'existe plus, un avis « page introuvable » s'affiche sur la ligne, avec le sélecteur ouvert pour la remplacer. Le site public ne change pas.

## 6. Ordre de travail proposé (Sonnet)

1. Reprendre la dernière version de la PR #86, qui contient aussi les cases des thèmes (`git merge origin/fix/maj-sans-double-confirmation`).
2. Section 2 pour le menu, puis le pied de page, puis Composer l'accueil.
3. `PageCatalog` et `page-picker.js`, branchés sur le menu.
4. Le sélecteur dans le pied de page et dans le réglage `defpage`.
5. Avis « page introuvable ».
6. Versions (moteur 1.5.3 et modules Menu, Pied de page, Accueil), notes de version, ROADMAP, validation complète, `smoke_test_home_http`, `smoke_test_install_routes` et le test navigateur.

Chaque étape est déposée sur XAMPP pour un essai de Marc, comme pour la 1.5.0.
