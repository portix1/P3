# P3 1.4.3 — Lot 2 : « Que voulez-vous faire ? » et menus par tâche

Plan court (méthode convenue), 11 décembre 2026. Décisions de Marc du même jour :

- un même écran d'accueil pour tous, en version courte pour le rédacteur ;
- six tâches dans un ordre fixe, le reste replié sous « Autres tâches » ;
- menus des espaces **regroupés par tâche et renommés en verbes** ;
- plan court puis code, validation sur XAMPP (pas de maquette).

Rappel de l'audit des parcours (7 décembre 2026) : lot 2 = accueil « Que voulez-vous faire ? », ce qui demande une action, menus regroupés par tâche et renommés, le rédacteur trouve d'abord ses articles. Les e-mails en panne relèvent du lot 6 (P3 ne garde aujourd'hui aucune trace d'un envoi échoué) ; les visites en trois chiffres, du lot 5.

## 1. Écran d'accueil (`Admin.html`)

1. **À faire** (n'apparaît que s'il y a quelque chose) :
   - administrateur : articles en attente de relecture ; mise à jour disponible du moteur, d'un module ou d'un thème (« Une amélioration de votre site est disponible ») ;
   - rédacteur : ses articles renvoyés pour correction (brouillon avec `review_note`), puis ses brouillons (5 au plus, lien « Voir tous mes articles »).
2. **Que voulez-vous faire ?** : six cartes en verbes (sept depuis la 1.4.4, « Régler le site pas à pas » en tête), puis « Autres tâches » replié (`<details>`). Une tâche n'apparaît que si sa page est accessible à la personne (module actif, rôle) : elle est tirée de l'inventaire `AdminNavigation`, jamais écrite en dur dans le gabarit.
   - Administrateur : Écrire un article · Écrire une actualité · Composer l'accueil · Modifier le menu · Inviter quelqu'un · Ajouter des images ou des fichiers. Autres : Voir les visites · Lire les messages reçus · Changer l'apparence · Régler le site (Me guider) · Voir la santé du site · Mettre à jour.
   - Rédacteur : Écrire un article · Écrire une actualité · Ajouter des images ou des fichiers · Voir mes articles.
3. Les trois espaces restent accessibles par le menu ; les cartes Rédaction / Administration / Configuration quittent l'accueil.
4. L'état technique (version, modules, thème) quitte l'accueil pour **« Santé du site »** (ancien libellé « Diagnostics », route `Admin-diagnostics.html` inchangée). Le lien de mise à jour n'apparaît que si une version plus récente existe ; une erreur de vérification n'est jamais présentée comme « à jour » (règle d'AGENTS.md).

## 2. Menus regroupés par tâche

Le regroupement **par module** (règle du 20 novembre 2026) devient un regroupement **par tâche**, pour Administration et Configuration. Une page-menu par groupe de plus d'une fonction (`Admin-<espace>-<groupe>.html`), une fonction seule reste directe ; fil d'Ariane et entrée sélectionnée comme aujourd'hui. Les adresses des fonctions ne changent pas. Correspondance centrale dans `AdminNavigation` (route → groupe + libellé) ; une fonction d'un module tiers inconnu tombe dans « Autres fonctions » de son espace.

| Espace | Groupe | Fonctions (libellés révisés le 11 décembre 2026) |
|---|---|---|
| Rédaction | (pas de groupe) | Écrire des articles · Écrire des actualités · Ranger les images et fichiers |
| Administration | Les personnes | Gestion des utilisateurs (choix de Marc : « Donner accès au site » laissait penser aux visiteurs) |
| | Organiser les articles | Classer en catégories · Regrouper en séries · Changer l'ordre des articles |
| | Préparer l'accueil | Composer l'accueil · Voir les résultats de l'accueil |
| | Suivre le site | Voir les visites · Voir les recherches · Lire les messages reçus |
| | Proposer des produits et des fichiers | Proposer des produits affiliés · Proposer des fichiers à télécharger |
| Configuration | Régler le site | Me guider · Changer l'identité du site · Régler le référencement et les partages · Régler l'envoi des e-mails |
| | Présenter le site | Changer de thème · Modifier le menu principal · Modifier le bas de page · Régler l'affichage des articles · Régler le tirage de l'accueil |
| | Régler les services | Régler le formulaire de contact · Régler l'affiliation · Régler les statistiques · Régler le partage social |
| | Protéger les contenus | Récupérer ou restaurer un contenu · Régler la conservation des contenus |
| | Entretenir le site | Voir la santé du site · Mettre à jour · Ajouter ou retirer des fonctions · Passer en mode intervention |

Le mode intervention reste exigé par toute page de Configuration (la règle s'appuie sur l'inventaire, pas sur les groupes) ; les pages-menus restent en lecture seule (GET/HEAD).

## 3. Fichiers touchés

`src/Navigation/AdminNavigation.php` (groupes, libellés, tâches) ; `includes/engine.php` (accueil, Santé du site) ; `var/admin/templates/dashboard.tpl`, `diagnostics.tpl` ; `var/admin/style.css` ; `var/lang/fr.php`, `en.php` ; guides (`src/Installation/default-content.json`, `docs/guide-administrateur.md`, `docs/guide-redacteur.md`), `UX-BACK-OFFICE.md`, `AGENTS.md` (règle « Configuration regroupée par module » remplacée), `docs/consignes-p3.md`. Aucun changement de base de données. Moteur 1.4.3.

## 4. Tests

`tools/smoke_test_admin_navigation.php` mis à jour (groupes par tâche, administrateur / rédacteur / visiteur, module actif et désactivé, refus GET/POST des opérations structurelles pour le rédacteur) ; nouveau `tools/smoke_test_admin_tasks.php` (tâches selon le rôle et les modules, encart « À faire ») ; test navigateur de l'accueil adapté. Validation complète, routes d'installation et test navigateur avant poussée ; essai de Marc sur XAMPP (test du canapé) avant fusion.

## 5. Révision du 11 décembre 2026 (après l'avis critique demandé par Marc)

Accord de Marc sur les points suivants :

- **Libellés** : « Gérer » remplacé par des verbes concrets ; aucun groupe ne porte le nom d'une de ses fonctions (« Préparer l'accueil ») ; « Régler les fonctions » scindé en « Régler les services » et « Protéger les contenus » ; « Changer l'apparence » devient « Présenter le site », qui accueille logiquement le tirage de l'accueil.
- **Finitions** : plus de code mort (avertissement de vérification préparé mais jamais affiché) ; plus d'alerte rouge pour une mise à jour.
- **Tableau de bord des mises à jour** (demande de Marc) : bande « État du site » sur l'accueil de l'administrateur, trois lignes (P3, fonctions, thème), chacune « À jour » (vert), « N mises à jour disponibles » ou « Version X disponible » (ambre, avec lien) ou « Vérification impossible pour le moment » (gris). Lien vers Santé du site. L'encart « À faire » ne répète plus les mises à jour.
- **Point 3** : Santé du site et Mettre à jour se consultent sans le mode intervention (GET/HEAD, `AdminNavigation::READ_ONLY_ROUTES`) ; lancer un contrôle ou installer une mise à jour (POST) le demande toujours. Par défaut, sans méthode connue, la règle reste la plus restrictive.

Reste en feuille de route : laisser un module tiers déclarer le groupe de tâche de ses fonctions (extension du contrat).
