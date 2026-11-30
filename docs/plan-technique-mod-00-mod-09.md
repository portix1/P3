# Plan technique — MOD-00 et MOD-09 (P3 1.1.0)

Plan du 30 novembre 2026, établi d'après le code de `main` (P3 1.0.3, commit 96a6e1c) et la spécification [contrat-extension-1-1.md](contrat-extension-1-1.md). MOD-01 et Partage social 1.0.0 sont livrés en 1.0.3 ; restent MOD-00 et MOD-09.

Arbitrages de Marc du 30 novembre 2026 (« 1 ok, 2 ok, 3 ok ») :

1. Les modules livrés avec le moteur (Articles, Accueil, Recherche, Menu) se désactivent mais ne se désinstallent pas.
2. Les journaux `audit_logs` et `application_logs` sont rattachés au moteur et échappent à toute suppression de données de module.
3. Contrôle de conformité : refus pour les fautes graves, avertissement pour le reste ; même règle pour les ZIP du catalogue et les ZIP manuels.

Décision associée : Articles est retiré du catalogue autonome dans la même version, puisque toute modification du catalogue exige une nouvelle version du moteur (empreinte inscrite dans `src/Maintenance/ExtensionUpdates.php`, voir `distribution/TRUST.md`).

## 1. État constaté dans le code

| Sujet | Aujourd'hui |
|---|---|
| Vérification avant installation | `ModuleManifest::fromXml()` valide `desc.xml` ; `assertCompatible()` et `assertUpgrade()` contrôlent version et identité. Rien d'autre. |
| Installation et mise à jour par ZIP | `includes/modmgr.php` : extraction dans `tmp/`, copie de secours, bascule, retour en arrière en cas d'échec. Fonctionne. |
| Propriété des tables | Registre `module_schema_tables` rempli par `ModuleSchemaInstaller` pour les tables décrites en `desc.csv`. Refus si une table appartient à un autre module. |
| Tables hors registre | `article_autosaves` (créée par `ArticleAutosaveStore`), `search_meta` et `search_fts` (créées par `SearchRepository`) n'apparaissent pas dans le registre. |
| Journaux du site | `audit_logs` et `application_logs` sont décrits dans `var/modules/insights/database/` et donc enregistrés comme propriété de Statistiques. |
| Réglages des modules | Fichiers `var/sys/<nom>.json` (`PortixSettings`). Le nom ne correspond pas toujours au préfixe (`content_safety` pour `safety`). Partage social utilise une table (`share_settings`). |
| Désinstallation | Réservée au type `plugin` sans fichier `AUTH`. Supprime les fichiers et la ligne `modules`, conserve les tables. Aucune suppression de données possible. |
| Module désactivé | Filtré par `Application` (plugins et PublicPageHook), `PublicRouteResolver`, `engine.php`, `AdminNavigation`, `Sitemap`, `SitemapGenerator`, `DiscoveryFiles`, `MediaBridge`. Recherche, exports et tableau de bord à vérifier. |
| Module d'exemple | Aucun. |

## 2. MOD-00 — Règle écrite et vérifiée

### 2.1 Guide du contrat

Nouveau `docs/contrat-modules.md`, lié depuis le guide de développement des modules :

- ce qu'un module déclare : `desc.xml` (champs obligatoires et facultatifs), schéma `desc-csv`, routes publiques, PublicPageHook, navigation d'administration, langues, fichiers de réglages, tables créées hors `desc.csv` ;
- ce qu'il peut faire : lire les API du moteur, écrire dans ses propres tables et réglages, contribuer aux emplacements partagés ;
- ce qu'il ne doit pas faire : écrire hors de son dossier et de ses données, toucher aux tables d'un autre module ou du moteur, imprimer du HTML hors des emplacements, exposer un contenu non publié ;
- version du contrat (`EXTENSION_CONTRACT`) et règle d'évolution.

### 2.2 Nouvelles déclarations facultatives dans `desc.xml`

Ajouts compatibles (le contrat reste en version 1) :

- `<ExtensionContract>1</ExtensionContract>` : version du contrat visée. Absente = 1.
- `<Bundled>1</Bundled>` : module livré avec le moteur, désactivable mais non désinstallable (arbitrage 1). Le moteur fait foi : sa liste (`ModuleManifest::BUNDLED_PREFIXES` : Articles, Accueil, Recherche, Menu) décide de la protection ; les `desc.xml` livrés ne changent pas, ce qui laisse les archives publiées intactes. Un ZIP ne peut donc ni ajouter ni retirer cette protection.
- `<OwnedTables>article_autosaves</OwnedTables>` : tables créées à l'exécution, hors `desc.csv`. Elles sont inscrites au registre à l'installation.
- `<Settings>content_safety</Settings>` : fichiers `var/sys/*.json` appartenant au module. Absent = fichier portant le nom du préfixe s'il existe.

### 2.3 Contrôleur de conformité

Nouvelle classe `src/Module/ModuleConformity.php`, sans effet de bord. Entrée : un dossier de module (extrait ou installé). Sortie : liste de constats `{niveau: refus|avertissement, code, fichier, message}`. Messages en français simple dans `lang`.

Refus (faute grave, installation bloquée) :

- `desc.xml` invalide (contrôles actuels de `ModuleManifest`) ;
- version du contrat demandée supérieure à celle du moteur ;
- fichier déclaré absent (PublicPageHook, PublicRouteResolver, PublicSitemap, PublicNavigation) ;
- lien symbolique, fichier `AUTH`, `.htaccess` qui ouvre l'accès, archive PHAR, fichier exécutable ;
- erreur de syntaxe PHP (analyse par `token_get_all` en mode `TOKEN_PARSE`, utilisable chez LWS sans `exec`) ;
- table déclarée appartenant déjà à un autre module ou au moteur ;
- préfixe ou dossier identique à un module livré avec le moteur, pour un module qui n'est pas celui-ci ;
- `Bundled` déclaré par un module absent de la liste du moteur.

Avertissements (installation possible, message affiché) :

- appels sensibles détectés : `eval`, `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, `curl_*`/`fsockopen` vers l'extérieur ;
- écriture probable hors du dossier du module (`file_put_contents`, `unlink`, `rename` avec `..` ou chemins du moteur) ;
- `CREATE TABLE` trouvé dans le code pour une table non déclarée ;
- libellé de navigation absent des fichiers de langue ;
- absence de `MODULE-VERSION`, de `README.md` ou d'une langue `fr`.

Limite assumée, écrite dans le guide : un module PHP s'exécute avec tous les droits ; le contrôle est un garde-fou, pas une garantie. La confiance repose sur le catalogue vérifié.

Points d'appel :

1. `includes/modmgr.php`, après l'extraction dans `tmp/` et avant la bascule : refus → arrêt ; avertissements → affichés avec le message de réussite.
2. `ModuleInstaller::installDirectory()` : refus uniquement (installation, mise à jour, synchronisation des modules livrés).
3. Outil `tools/check_module.php <dossier|zip>` pour les développeurs et la CI.
4. `tools/build_module.py` lance le contrôle avant de produire l'archive.

### 2.4 Module d'exemple et cas fautifs

- `tools/fixtures/modules/exemple/` : module minimal (manifeste complet, une table, un réglage, une entrée de Configuration, une contribution `after_main`, `fr`/`en`). Construit en ZIP par `build_module.py` et utilisé comme modèle dans le guide.
- `tools/fixtures/modules/fautifs/` : une série de modules volontairement incorrects, un défaut par module.
- `tools/smoke_test_module_conformity.php` : l'exemple passe, chaque fautif est refusé avec le bon code, les avertissements sont produits, et tous les modules fournis passent sans refus.

## 3. MOD-09 — Cycle de vie complet

### 3.1 Registre de propriété complété

Migration à la mise à jour vers 1.1.0 (`src/Installation`, procédure existante de mise à jour du moteur) :

- `audit_logs` et `application_logs` passent au propriétaire réservé `core` ; leur description quitte `var/modules/insights/database/` pour le schéma du moteur (arbitrage 2). Statistiques continue d'y écrire par l'API du moteur.
- `article_autosaves`, `search_meta`, `search_fts` sont inscrits au nom de leur module via `OwnedTables`.
- Le propriétaire `core` ne peut jamais être purgé ni réclamé par un module.

### 3.2 États et actions

| Action | Effet | Disponible pour |
|---|---|---|
| Installer / mettre à jour | Inchangé, plus le contrôle de conformité. Données conservées. | Tous |
| Désactiver / réactiver | Inchangé. | Tous sauf `AUTH` |
| Désinstaller | Fichiers retirés, ligne `modules` retirée, tables et réglages conservés, propriété conservée. | Tous sauf `AUTH` et `Bundled` (arbitrage 1) |
| Supprimer les données | Supprime les tables et réglages appartenant au module selon le registre, puis les lignes du registre. | Module désinstallé avec données restantes, ou module désactivé non livré avec le moteur |

La désinstallation est étendue de `plugin` à `module` (Contact, Téléchargements, Actualités, etc.) ; le code actuel de `modmgr.php` est déplacé dans une classe `src/Module/ModuleLifecycle.php` testable.

### 3.3 Supprimer les données

- Écran de confirmation dans Configuration › Modules : liste des tables (avec nombre de lignes) et des fichiers de réglages concernés, phrase claire « Cette action est définitive ».
- Confirmation : saisir le nom du module, puis bouton « Supprimer définitivement les données ». CSRF, administrateur uniquement, POST uniquement.
- Copie de la base SQLite avant suppression, en réutilisant si possible `src/Maintenance/UpdateSafety.php` (à vérifier à l'implémentation), nom de fichier affiché.
- Une transaction ; `DROP TABLE` uniquement pour les tables du registre au nom de ce préfixe ; refus si une clé étrangère d'une autre table y pointe encore.
- Les modules désinstallés avec données restantes figurent dans une section « Données conservées de modules retirés ».
- Une réinstallation sans suppression retrouve les données (comportement actuel de `installTable`, à couvrir par un test).

### 3.4 Module désactivé : vérification point par point

Un test passe chaque module fourni par l'état désactivé et vérifie : aucune route publique, aucune contribution aux emplacements, aucun PublicPageHook, absence du plan du site, de `llms.txt`/découverte, de la recherche, des menus d'administration, des exports et du tableau de bord ; accès direct à l'URL d'administration refusé. Les manques constatés sont corrigés dans le même lot.

## 4. Retrait d'Articles du catalogue

- `distribution/catalogue.json` sans Articles ; archive `P3-articles-1.4.9.zip` retirée de `distribution/` ; nouvelle empreinte et nouveau commit de référence dans `ExtensionUpdates.php`.
- Le tableau de bord ne propose plus de mise à jour séparée d'Articles ; il est mis à jour avec le moteur.
- `smoke_test_extension_integrity.php` adapté.

## 5. Ordre des étapes

1. Guide du contrat et déclarations facultatives dans `ModuleManifest` (avec tests de lecture).
2. `ModuleConformity`, outil en ligne de commande, fixtures et test.
3. Branchement dans `modmgr.php`, `ModuleInstaller` et `build_module.py`.
4. Migration du registre (`core`, `OwnedTables`) et test de mise à jour depuis 1.0.3.
5. `ModuleLifecycle` : désinstallation étendue, protection `Bundled`, suppression des données, écran de confirmation.
6. Vérification des modules désactivés et corrections.
7. Retrait d'Articles du catalogue.
8. Documentation : guide administrateur (Modules), guide de développement, `UX-BACK-OFFICE.md`, `default-content.json`, notes de version, ROADMAP.

Chaque étape fait l'objet d'un commit distinct sur une branche `feature/contrat-extension-1.1`, avec ses tests.

## 6. Validation

- Tests automatiques : PHP 8.2 à 8.5, Apache, `smoke_test_module_conformity`, `smoke_test_admin_navigation`, `smoke_test_extension_integrity`, `smoke_test_database`, tests HTTP et navigateur (320 px, clavier) de l'écran Modules.
- Installation vierge et mise à jour depuis 1.0.3 avec les données d'Univers Guitare (copie locale).
- Cycle complet du module d'exemple et de Partage social depuis un ZIP : installer, mettre à jour, désactiver, réactiver, désinstaller, réinstaller (données retrouvées), supprimer les données.
- Essai par Marc sur `http://localhost/test`, puis sur Univers Guitare avec son accord.

## 7. Hors périmètre

Migrations versionnées (MOD-06), dépendances déclarées entre modules, signature numérique des paquets, distribution découplée. Téléchargements 2.0 démarre après ce lot.
