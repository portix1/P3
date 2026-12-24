# Contrat des modules P3 (version 1 du contrat d'extension)

Guide de référence pour écrire un module, un plugin ou un thème d'extension. Il complète [contrat-extension-1-1.md](contrat-extension-1-1.md) (la spécification) et [plan-technique-mod-00-mod-09.md](plan-technique-mod-00-mod-09.md).

Panneaux de réglages que le module déclare pour l’assistant de configuration : [contrat-extension-1-2.md](contrat-extension-1-2.md).

## Le contrat en une phrase

Un module s'installe, se met à jour, se désactive et se retire **sans modifier le moteur**, et cohabite avec les autres modules sans les écraser.

La version du contrat est `ModuleManifest::EXTENSION_CONTRACT` (aujourd'hui **1**). Un ajout qui ne casse rien complète la version en cours ; un changement incompatible passe à la version suivante, avec une période de transition et un message clair.

## Ce qu'un module déclare

Tout se déclare dans `desc.xml`, à la racine du dossier du module.

| Balise | Obligatoire | Rôle |
|---|---|---|
| `Name`, `Prefix`, `Type`, `Path` | oui | Identité. `Type` vaut `module` (page publique) ou `plugin`. `Path` est le nom du dossier. |
| `Version` | recommandé | Numérotation simple et successive. Une version plus ancienne que l'installée est refusée. |
| `MinimumP3` | non | Version minimale du moteur. |
| `ExtensionContract` | non | Version du contrat visée. Absente = 1. Un module qui vise un contrat plus récent que le moteur est refusé. |
| `Enabled`, `Priority`, `DefLang` | non | État initial, ordre de chargement, langue par défaut. |
| `AdminAccess` | non | `none`, `editor` ou `admin` (défaut). |
| `SchemaFormat` | si `database/` | `desc-csv` : les tables sont décrites dans `database/<table>/desc.csv`. |
| `OwnedTables` | non | Tables créées par le code à l'exécution, hors `desc.csv`, séparées par des virgules. Elles sont inscrites au registre de propriété. Refus si la table appartient au moteur (dont `news`) ou à un autre module, y compris les tables d'exécution des modules livrés (`article_autosaves`, `search_meta`, `search_fts`). |
| `Settings` | non | Fichiers de réglages `var/sys/<nom>.json` appartenant au module, séparés par des virgules. Le fichier portant le préfixe du module lui appartient d'office. Refus si un nom (déclaré ou préfixe) est réservé au moteur (`config`, `release`, `diagnostics`, `retired_modules`, `install`, `maintenance`, `core-update`, `core-release-public`) ou appartient déjà à un autre module. |
| `AdminNavigation` | non | Entrées du back-office : `area` (`writing`, `management`, `configuration`), `action`, `role`, `icon`, `label`. |
| `PublicNavigation`, `PublicRouteResolver`, `PublicSitemap`, `PublicPageHook` | non | Fichiers PHP du module qui contribuent aux pages publiques. |
| `ArticleEditorSection` | non | Fichier PHP qui renvoie une section du formulaire d'article (`Portix\Module\ArticleEditorSection`), depuis P3 1.5.1. |
| `SearchSource` | non | Fichier PHP qui ajoute les contenus du module à la recherche (`Portix\\Module\\SearchSource`), depuis P3 1.6.5 ([contrat 1.4](contrat-extension-1-4.md)). |
| `HomeSection` | non | Fichier PHP qui renvoie une zone d'accueil (`Portix\Module\HomeSection`), depuis P3 1.6.4 ([contrat 1.4](contrat-extension-1-4.md)). |
| `SessionlessPostActions` | non | Actions publiques en POST qui n'ouvrent pas de session. |
| `Bundled` | réservé | Réservé aux modules livrés avec le moteur (Articles, Accueil, Recherche, Menu). Le moteur fait foi : il tient sa propre liste (`ModuleManifest::BUNDLED_PREFIXES`). |

Un module a aussi : `MODULE-VERSION`, `README.md`, des fichiers `lang/fr.php` et `lang/en.php` pour tous ses libellés.

## Ce qu'un module peut faire

- Lire et utiliser les API du moteur (dépôts, `Translator`, `Template`, navigation).
- Écrire dans **ses propres** tables et **ses propres** réglages.
- Contribuer aux emplacements partagés des pages publiques (`before_main`, `after_main`, `sidebar`, `head`, `footer`) par son `PublicPageHook`. Plusieurs modules coexistent ; l'ordre est réglable.
- Déclarer ses fonctions d'administration dans l'espace qui convient (Rédaction, Administration ou Configuration), un classement par fonction.

## Ce qu'un module ne doit pas faire

- Modifier un fichier du moteur ou d'un autre module, ou écrire hors de son dossier et de ses données.
- Lire ou écrire dans la table d'un autre module ou du moteur (dont `audit_logs` et `application_logs`).
- Imprimer du HTML hors des emplacements prévus.
- Faire apparaître un brouillon, un aperçu ou un contenu privé sur une page publique.
- Appeler un service extérieur avant une action du visiteur, déposer un cookie ou charger un script ou une police externe sans l'annoncer.
- Contenir un lien symbolique, un fichier `AUTH`, une archive PHAR ou un fichier exécutable.

## Cycle de vie

| Action | Effet sur les fichiers | Effet sur les données et réglages |
|---|---|---|
| Installer, mettre à jour | Remplacés, avec copie de secours et retour en arrière | Conservés ; les tables manquantes sont créées |
| Désactiver / réactiver | Aucun | Conservés ; un module désactivé ne contribue plus à aucune page, à la recherche, au plan du site ni aux exports |
| Désinstaller | Supprimés | Conservés par défaut |
| Supprimer les données | Aucun | Tables et réglages **du module seulement**, après confirmation explicite. Le moteur vérifie lui-même la propriété : une déclaration de `desc.xml` ne suffit jamais à faire supprimer un fichier du moteur ou d'un autre module. La copie de sécurité contient la base et les réglages supprimés. |

Les modules livrés avec le moteur se désactivent mais ne se désinstallent pas ; les modules protégés par un fichier `AUTH` non plus.

## Vérification

Un contrôle de conformité (`tools/check_module.php`) vérifie un module avant installation : les fautes graves le refusent, le reste produit des avertissements. C'est un **garde-fou, pas une garantie** : un module PHP s'exécute avec tous les droits du site. La confiance repose sur la liste officielle signée ([distribution/TRUST.md](../distribution/TRUST.md)), et les ZIP importés à la main restent signalés comme non vérifiés. Une mise à jour garde les trois versions précédentes des fichiers ; revenir en arrière ne revient pas sur la base : un module doit supporter qu'une version plus ancienne trouve des colonnes ou des tables ajoutées depuis.
