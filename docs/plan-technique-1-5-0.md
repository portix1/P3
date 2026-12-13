# P3 1.5.0 — Configuration pré-enregistrée et rangement des espaces

Plan technique, 13 décembre 2026 (cadrage Opus). Il met en œuvre deux décisions de Marc :

- **B1** (11 décembre 2026, rapport d'audit UI/UX) : consulter la Configuration devient libre ; les réglages sont pré-enregistrés puis validés ensemble (récapitulatif et mot de passe) ; les actions sensibles demandent le mot de passe à chaque fois ; le mode intervention disparaît. **Rien ne devient moins protégé.**
- **G4** (11, 12 et 13 décembre 2026, même rapport) : gestion des modules dans « Régler les services » ; « Composer l'accueil » dans la Configuration ; résultats de l'accueil dans « Suivre le site » ; messages en entrée directe avec compteur de non-lus, repris dans « À faire ».

Les points que le cadrage laissait ouverts sont tranchés ci-dessous (section 9 : récapitulatif). La seule question posée à Marc a reçu sa réponse le 13 décembre 2026 (section 10).

## 1. Ce qui change pour l'administrateur

1. Toutes les pages de la Configuration s'ouvrent sans mot de passe.
2. Sur une page de réglages, « Enregistrer » met les changements **en attente** : le site ne change pas. Un bandeau, sur toutes les pages de l'administration, annonce « 3 modifications en attente » avec deux boutons : « Voir et valider » et « Abandonner ».
3. « Voir et valider » ouvre le récapitulatif (ancienne valeur → nouvelle valeur, par panneau). « Valider les modifications » ouvre une fenêtre intégrée (pas une boîte du navigateur) qui demande le mot de passe, puis tout s'applique d'un coup. Chaque ligne peut être retirée seule.
4. Les actions sensibles (liste en section 4) ouvrent la même fenêtre **à chaque fois**. Après le bon mot de passe, le formulaire part tel quel, fichiers compris : plus de double saisie (défaut constaté par Marc). Un mot de passe faux laisse la fenêtre ouverte et le formulaire intact.
5. Le bandeau rouge et la fenêtre de 15 minutes disparaissent. Le journal enregistre chaque validation, chaque abandon et chaque action confirmée.
6. Rangement G4 (section 6) : nouvelles places pour les modules, l'accueil et les messages.

Le rédacteur ne voit aucun changement, sauf l'absence de bandeau rouge qu'il ne voyait déjà pas.

## 2. Confirmation par mot de passe : un seul mécanisme

Les deux usages (valider les modifications en attente, confirmer une action sensible) passent par le même composant.

**Côté serveur.**

- Nouvelle route `Admin-confirm.html` (POST seulement, administrateur, jeton CSRF). Elle reçoit le mot de passe et le nom de l'action (`settings.apply`, `module.uninstall`, `theme.upload`…). Elle vérifie le mot de passe avec le limiteur existant (`PortixSecurity::reserveLoginAttempt`, portée `confirm:<identifiant>`), journalise `confirm.failed` en cas d'échec et répond en JSON.
- En cas de succès, elle crée une **autorisation à usage unique** dans la session : `$_SESSION['confirmations'][<jeton aléatoire>] = [identifiant, auth_version, action, expiration = maintenant + 120 s]`, et renvoie le jeton.
- `PortixSecurity::requireConfirmation($user, string $action): void` remplace `requireIntervention()`. Elle accepte soit un champ `p3_confirm` portant un jeton valide (même compte, même `auth_version`, même action, non expiré, puis effacé), soit un champ `p3_confirm_password` correct envoyé avec le formulaire (repli sans JavaScript, et chemin des tests en ligne de commande). Sinon : exception `confirmation_required`, message clair, aucune action.
- **Ne pas régénérer le jeton CSRF ni l'identifiant de session** à la confirmation, contrairement à `openIntervention()` : le formulaire déjà affiché porte l'ancien jeton CSRF et serait refusé.
- Parcours en deux temps (réalisé à l'étape 1) : pour un module, l'écran qui ne fait qu'afficher la confirmation du retrait (`module_action=uninstall`) est libre (`CONFIRM_EXEMPT`), le retrait lui-même demande le mot de passe. Pour un thème, l'analyse demande le mot de passe et accorde (`PortixSecurity::grantFollowUp()`) l'installation de ce thème : une autorisation unique, valable dix minutes, liée à la page et au couple champ/valeur `themes_action=install`, que le moteur consomme. Un seul mot de passe par geste.

**Côté navigateur.**

- `var/admin/confirm.js` et un gabarit commun de fenêtre (`<dialog>` HTML, accessible au clavier, libellés traduits) chargés par `var/admin/index.tpl`.
- Tout formulaire marqué `data-p3-confirm="<action>"` est intercepté : la fenêtre s'ouvre, le mot de passe part en arrière-plan vers `Admin-confirm.html`, puis le jeton est ajouté au formulaire et le formulaire est envoyé normalement (`form.requestSubmit()`, fichiers compris). Mot de passe faux ou attente imposée : message dans la fenêtre, rien d'autre ne bouge.
- **Règle par défaut** : dans une page de la Configuration, tout formulaire POST qui n'est marqué ni `data-p3-draft` (pré-enregistrement) ni `data-p3-confirm` est traité comme une action sensible (action `config.post`). Les pages pas encore converties, et celles des modules tiers, restent donc protégées sans rien changer à leur code.
- Sans JavaScript : le geste sensible est refusé avec un message clair et rien n'est modifié (réalisé à l'étape 1 ; le champ `p3_confirm_password` reste accepté pour les scripts et les tests). Un repli `<noscript>` n'a pas été jugé utile : l'éditeur de l'administration demande déjà JavaScript.

**Contrôle du moteur (`includes/engine.php`).** Le bloc qui appelle `AdminNavigation::requiresIntervention()` devient `AdminNavigation::requiresConfirmation()` :

- GET et HEAD : jamais (consultation libre, B1).
- POST sur une route de la Configuration : confirmation exigée, sauf si la requête est un pré-enregistrement traité par le moteur (section 3) ou une action déclarée sans effet (`CONFIRM_EXEMPT` : aujourd'hui seulement l'aperçu de Composer l'accueil, `home_action=preview`, qui annule sa transaction). Liste courte, tenue dans `AdminNavigation`, chaque entrée justifiée en commentaire.
- POST hors Configuration : inchangé ; les actions sensibles de l'Administration (personnes) appellent elles-mêmes `requireConfirmation()`.
- Une requête en arrière-plan (fetch) d'un module tiers sans jeton reçoit un refus JSON `confirmation_required` (code 403) : documenté dans le contrat (section 5).

## 3. Réglages pré-enregistrés

### 3.1 Stockage (tranché : table dédiée, par personne)

Migration 18 du `Migrator` :

```sql
CREATE TABLE config_pending (
  id INTEGER PRIMARY KEY,
  account TEXT NOT NULL,          -- identifiant de l'administrateur
  panel TEXT NOT NULL,            -- 'identity', 'seo', 'contact:messages', 'modules'…
  setting_key TEXT NOT NULL,      -- clé de stockage (title, lang…)
  setting_name TEXT NOT NULL,     -- nom du champ (conftitle, langage…)
  value TEXT NOT NULL,            -- valeur propre, forme stockée
  base_value TEXT NOT NULL,       -- valeur en vigueur au moment de la saisie
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (account, panel, setting_key)
);
CREATE INDEX config_pending_account ON config_pending (account);
```

Pourquoi une table plutôt que la session (comme l'assistant aujourd'hui) :

- une session expire ou se ferme : un débutant qui prépare ses réglages en plusieurs fois ne doit pas perdre son travail ;
- le bandeau doit compter les modifications sur chaque page : une requête `COUNT` indexée suffit ;
- la `base_value` permet de détecter un conflit au moment de valider (3.4) ;
- les tests peuvent vérifier l'état réel en base.

Pourquoi **par personne** et non partagé entre administrateurs : avec une liste commune, un administrateur validerait le travail inachevé d'un autre sans le savoir, et le journal ne saurait plus qui a décidé quoi. Chacun prépare et valide ses propres modifications ; le conflit est traité à la validation.

Les modifications en attente restent jusqu'à validation ou abandon, même après déconnexion. Elles sont rappelées par le bandeau à la connexion suivante. Pas d'expiration automatique : le contrôle de conflit protège contre une valeur périmée. Si un compte est supprimé, ses modifications en attente sont supprimées avec lui (`UserRepository`).

### 3.2 Service `Portix\Configuration\PendingSettings`

Classe neuve, à côté de `SettingsStore`, sans accès direct aux fichiers (elle passe par `SettingsForm` et `SettingsStore`, comme `ConfigurationAssistant`) :

- `record(account, panel, array $post)` : valide les champs du panneau avec `SettingsForm::validate()` (erreurs affichées tout de suite, sur la page) ; pour chaque réglage, si la nouvelle valeur égale la valeur en vigueur, supprime la ligne en attente, sinon l'insère ou la met à jour (`base_value` = valeur en vigueur lors de la **première** saisie) ;
- `count(account)`, `forPanel(account, panel)` (pour préremplir la page et l'assistant), `all(account)` ;
- `discard(account, ?panel, ?key)` : abandon total, d'un panneau ou d'une ligne ;
- `plan(account)` : recalcule tout (validation à nouveau, la situation a pu changer : page supprimée, thème retiré) et renvoie modifications, erreurs et conflits ;
- `apply(account)` : écrit panneau par panneau avec `SettingsStore::write()`, supprime au fur et à mesure les lignes écrites, journalise `config.pending.applied` (panneaux et noms des réglages, sans les valeurs). Si l'écriture d'un panneau échoue, les panneaux déjà écrits restent écrits, les autres restent en attente, et le message le dit. Une vraie transaction est impossible : les réglages vivent dans des fichiers JSON et en base.

### 3.3 Pages de réglages

- `includes/config.php` (identité, référencement, e-mail) : le POST passe par `PendingSettings::record()` au lieu de `$configuration->update()`. Le formulaire porte `data-p3-draft`. Message : « Modification mise en attente. Elle s'appliquera quand vous validerez. »
- Chaque champ en attente est prérempli avec la valeur en attente, marqué « En attente » avec « Valeur actuelle : … » et un lien « Annuler ce changement ». `SettingsForm::rows()` reçoit la liste en attente (paramètre ajouté).
- Choix du thème (panneau `appearance`) : pré-enregistré comme les autres réglages. L'envoi d'un thème (ZIP) reste une action sensible.
- Modules du moteur avec panneau déclaré (Contact, Affiliation, Statistiques, Protection des contenus, Accueil, Articles, Partage social) : leur page de réglages passe par un assistant de page commun, `Portix\Configuration\SettingsPage::handle($panel, $template)`, qui affiche les lignes tirées de la déclaration et enregistre en attente. Partage social le fait presque déjà (`var/modules/share/config.php` utilise `SettingsForm`) ; les six autres écrivent encore eux-mêmes avec `PortixSettings::write()` et sont à convertir. Tous les champs de ces pages figurent déjà dans leur `<SettingsPanels>` (vérifié le 13 décembre 2026 : Contact 3, Affiliation 3, Statistiques 6, Protection 3, Accueil 4, Articles 6).
- **Activer ou désactiver un module** : pré-enregistré (panneau `modules`, adaptateur déjà utilisé par l'assistant). Le geste n'efface rien et se défait ; il figure déjà au récapitulatif de l'assistant. Installer, retirer un module ou effacer ses données restent des actions sensibles.

### 3.4 Bandeau, récapitulatif et conflits

- Bandeau : `includes/engine.php` calcule `PendingSettings::count()` pour un administrateur et le passe à `var/admin/index.tpl` à la place de `intervention_banner_*`. Couleur de la Configuration (violet), jamais rouge : ce n'est pas une alerte.
- Récapitulatif : `Admin-config-pending.html`, page de la Configuration consultable librement. Tableau par panneau : réglage, valeur actuelle, nouvelle valeur, bouton « Retirer ». Erreurs de validation : lien vers la page à corriger, validation impossible tant qu'il en reste. Bouton « Valider les modifications » (`data-p3-confirm="settings.apply"`) et « Tout abandonner » (sans mot de passe : abandonner ne rend rien moins protégé).
- **Conflit** : si la valeur en vigueur diffère de la `base_value` (un autre administrateur a validé entre-temps), la ligne affiche les trois valeurs (« quand vous avez modifié », « maintenant », « votre choix ») avec un avertissement. Valider applique votre choix ; « Retirer » garde la valeur actuelle. Pas de fusion automatique.
- Aperçu du site avec les modifications : reporté (décision du cadrage), le récapitulatif suffit pour la 1.5.0.

### 3.5 Assistant « Me guider »

L'assistant abandonne son brouillon en session (`ConfigurationAssistant::SESSION_KEY`) pour la même table : un seul système de brouillon, un seul bandeau, un seul récapitulatif. Ses écrans se préremplissent avec les valeurs en attente ; quitter l'assistant en cours de route laisse les réponses en attente (le bandeau le montre) au lieu de les perdre. Son écran final renvoie au récapitulatif commun. L'invitation proposée par l'assistant (panneau `users`) n'est pas un réglage : elle reste une action immédiate, confirmée par mot de passe si le rôle est Administrateur, comme aujourd'hui.

## 4. Actions sensibles (mot de passe à chaque fois)

| Geste | Où | Action | Aujourd'hui |
|---|---|---|---|
| Installer un module (ZIP), le retirer, effacer ses données conservées | `includes/modmgr.php` | `module.upload`, `module.uninstall`, `module.purge` | mode intervention |
| Lancer une vérification ou installer une mise à jour, revenir à la version précédente | `Admin-config-updates.html`, rollback | `core.update`, `core.rollback` | mode intervention |
| Envoyer un thème (ZIP), l'installer, restaurer une copie | `includes/themes.php` | `theme.upload`, `theme.restore` | mode intervention |
| Vider la corbeille, restaurer ou supprimer un point de restauration, récupérer un contenu | `var/modules/safety/config.php` | `safety.*` | mode intervention |
| Supprimer un compte | `UserAdminController::delete()` | `user.delete` | mode intervention |
| Donner ou retirer le rôle Administrateur, inviter un administrateur | `UserAdminController`, `InvitationAdminController` | `user.role`, `user.invite_admin` | mode intervention |
| Lancer un contrôle de santé | `Admin-diagnostics.html` (POST) | `config.post` | mode intervention |
| Menu, pied de page, Composer l'accueil (en attendant le lot 4) | modules `menu`, `footer-menu`, `home` | `config.post` (règle par défaut) | menu et pied de page : mode intervention ; Composer l'accueil : libre (section 10) |

« Changer un rôle » garde sa portée actuelle : seuls l'accès administrateur donné ou retiré demande le mot de passe, pas le passage de Rédacteur à Rédacteur autonome (comme aujourd'hui ; rien ne devient moins protégé, rien ne devient plus lourd). L'envoi des e-mails de test et le contrôle de santé restent protégés parce qu'ils l'étaient ; les libérer plus tard serait une décision de Marc.

## 5. Contrat des modules : contrat d'extension 1.3

Document à écrire pendant le code : `docs/contrat-extension-1-3.md`, compatible avec la 1.2 (un module 1.2 continue de fonctionner, simplement avec le mot de passe à chaque enregistrement).

1. Un module qui a des réglages les déclare dans `<SettingsPanels>` (inchangé) et **n'écrit plus ses réglages lui-même** : sa page de réglages appelle `SettingsPage::handle()`. Le moteur se charge de l'attente, du récapitulatif et de l'écriture (fichier `var/sys/<file>.json` ou `store` déclaré).
2. Un formulaire qui fait autre chose qu'un réglage, dans une page de la Configuration, est une action sensible : il est confirmé automatiquement (règle par défaut). Le module peut nommer l'action (`data-p3-confirm="monmodule.action"`) et vérifier côté serveur avec `PortixSecurity::requireConfirmation($user, 'monmodule.action')`.
3. Une requête en arrière-plan qui modifie la Configuration doit d'abord obtenir un jeton par `P3Confirm.request(action)` (fonction exposée par `confirm.js`) et l'envoyer dans `p3_confirm`.
4. `requireIntervention()` et `interventionIsOpen()` restent une version (1.5.x) comme alias dépréciés : `requireIntervention()` appelle `requireConfirmation($user, 'config.post')`, `interventionIsOpen()` renvoie toujours `false`. Retrait annoncé pour la 1.6.
5. `Portix\Module\ModuleConformity` (conformité automatique du contrat 1.1, `tools/check_module.php`) signale un module qui déclare un panneau mais appelle `PortixSettings::write()` sur les mêmes clés dans sa page de réglages : avertissement, pas refus.
6. Rangement : `taskCatalog()` reste la source des groupes. Laisser un module tiers déclarer le groupe de tâche de ses fonctions reste un point ouvert, hors 1.5.0.

## 6. Rangement des espaces (décisions G4)

Tout se fait dans `AdminNavigation` (`GROUPS`, `taskCatalog()`) et dans le `desc.xml` du module Accueil. Les adresses des fonctions ne changent pas.

| Fonction | Avant | Après |
|---|---|---|
| Ajouter ou retirer des fonctions (`Admin-config-modules.html`) | Configuration › Entretenir le site | Configuration › **Régler les services** (en tête du groupe, à côté des réglages des fonctions) |
| Composer l'accueil (`Admin-home.html`) | Administration › Préparer l'accueil | Configuration › **Présenter le site**, juste avant « Régler le tirage de l'accueil » |
| Voir les résultats de l'accueil (`Admin-home-report.html`) | Administration › Préparer l'accueil | Administration › **Suivre le site** |
| Lire les messages reçus (`Admin-contact.html`) | Administration › Suivre le site | Administration, **entrée directe en tête**, avec pastille du nombre de non-lus |
| Passer en mode intervention (`Admin-intervention.html`) | Configuration › Entretenir le site | supprimé |

Détails :

- `GROUPS['management']` devient `messages`, `people`, `articles`, `follow`, `offer` ; le groupe `home` disparaît, avec ses textes `navgroup_management_home` et `_help`. Le groupe `messages` n'a qu'une fonction : elle reste directe, sans page-menu.
- `var/modules/home/desc.xml` : l'entrée `action=""` passe en `area="configuration"`. Nouvelle version du module Accueil.
- Liens réciproques : « Voir les résultats de l'accueil » en haut de Composer l'accueil, « Composer l'accueil » en haut des résultats.
- Pastille : `AdminNavigation::sections()` accepte un tableau de compteurs (`['Admin-contact.html' => n]`), rendu dans le menu latéral, la page d'espace et la carte « Lire les messages » de l'accueil. Compteur : `ContactRepository::countUnread()` (conversations `unread = 1`, non archivées, hors corbeille ; la colonne et son index existent déjà, aucune migration). Calculé seulement pour un administrateur et un module Contact actif. Texte accessible (« 3 messages non lus »), pas seulement un chiffre.
- Encart « À faire » de l'accueil : une ligne « Vous avez 3 messages non lus » avec lien, à côté des articles à valider ; elle compte dans `$todo`.
- Anciennes adresses : `Admin-management-home.html` et `Admin-intervention.html` redirigent (303) vers `Admin-configuration-presentation.html` et `Admin.html`.
- La carte « Changer l'accueil » de l'accueil prend la couleur de la Configuration (automatique, tirée de l'espace).
- Le rédacteur n'est pas concerné ; vérifier qu'il ne voit ni pastille ni compteur.

## 7. Migration des sites existants

- **Migration 18** : table `config_pending`, puis rafraîchissement des guides intégrés (`DefaultContentRefresher`, les guides parlent du mode intervention). Relancer `python3 tools/build_default_content_history.py` après `git fetch --tags`. Relever le compte des versions de schéma dans `smoke_test_database`, `article_review`, `indexnow`, `invitations`, `default_content_refresh`. Test qui part d'une base en version 17 (1.4.4) et vérifie une vraie écriture dans `config_pending`.
- Session : `$_SESSION['intervention']` est simplement ignoré. Un brouillon d'assistant en session au moment de la mise à jour est perdu (cas négligeable, documenté dans les notes de version).
- Thèmes : rien à faire, tout est dans `var/admin` (bandeau, fenêtre, script), que la mise à jour remplace.
- Journal : les anciennes entrées `intervention.*` restent lisibles ; nouvelles entrées `confirm.ok`, `confirm.failed`, `config.pending.applied`, `config.pending.discarded`.
- Modules du moteur modifiés (nouvelle version chacun) : Accueil, Contact, Affiliation, Statistiques, Protection des contenus, Articles, Partage social, Menu et Pied de page (marquage des formulaires). Aucun `desc.csv` ne change.

## 8. Étapes (une branche `feature/1.5.0`, un commit testé par étape)

Ordre choisi pour que chaque étape laisse le site cohérent et protégé.

1. **Socle de confirmation.** `Admin-confirm.html`, `requireConfirmation()`, `confirm.js` et la fenêtre, règle par défaut du moteur ; tous les appels à `requireIntervention()` convertis ; consultation libre (GET) ; mode intervention retiré (bandeau, page, entrée de menu, redirection). À ce stade, tout enregistrement de la Configuration demande le mot de passe à chaque fois : c'est déjà une version sûre. Tests : `smoke_test_confirmation.php` (nouveau, remplace `smoke_test_intervention.php`), fixture de confirmation à la place de `fixtures/open_intervention.php`.
2. **Pré-enregistrement, moteur.** Migration 18, `PendingSettings`, bandeau, récapitulatif, conflits ; pages identité, référencement, e-mail et choix du thème. Test : `smoke_test_pending_settings.php` (aucun effet avant validation, compteur, récapitulatif, conflit entre deux comptes, abandon, retrait d'une ligne, validation avec mauvais puis bon mot de passe, journal, isolement entre administrateurs, migration depuis la version 17).
3. **Pré-enregistrement, modules.** `SettingsPage::handle()`, conversion des sept pages de réglages des modules, activation et désactivation des modules en attente, contrat d'extension 1.3.
4. **Assistant sur le stockage commun.** `ConfigurationAssistant` lit et écrit `config_pending` ; récapitulatif commun. Adapter `smoke_test_config_wizard.php` et `smoke_test_assistant_walk.php`.
5. **Rangement G4.** Navigation, pastille, « À faire », liens réciproques, redirections. Adapter `smoke_test_admin_navigation.php` (administrateur, rédacteur, visiteur, module Contact actif et désactivé) et `tools/test_home_browser.cjs` (entrées de la Configuration : − mode intervention, + Composer l'accueil).
6. **Recette et documentation.** `tools/recette_back_office.php` (pages de la Configuration en 200 sans rien pour l'administrateur ; POST rejoués : « mis en attente », « confirmation demandée », puis succès avec la fixture) et captures ; `UX-BACK-OFFICE.md`, `AGENTS.md` (section « Organisation obligatoire du back-office » : place de l'accueil, mode intervention remplacé), guides intégrés, guide d'administration, `docs/configuration-par-module.md`, notes de version, ROADMAP ; versions (moteur 1.5.0 et modules).

Validation complète (`P3_DEVELOPMENT_VALIDATION=1 php tools/validate_release.php`, plus `smoke_test_home_http.php`, `smoke_test_install_routes.php` et le test navigateur) à la fin de chaque étape, puis essai de Marc sur XAMPP avant toute fusion.

## 9. Points ouverts : décisions de ce plan

| Point | Décision | Raison principale |
|---|---|---|
| Stockage des modifications en attente | Table `config_pending` (migration 18) | Survit à la déconnexion, compteur bon marché, détection des conflits |
| Plusieurs administrateurs | Brouillon par personne ; conflit signalé à la validation (trois valeurs), pas de fusion | Personne ne valide sans le savoir le travail d'un autre ; journal clair |
| Durée de vie d'une modification en attente | Jusqu'à validation ou abandon ; supprimée avec le compte | Le contrôle de conflit protège d'une valeur périmée |
| Activer ou désactiver un module | Pré-enregistré | Réversible, déjà traité ainsi par l'assistant ; installer et retirer restent sensibles |
| Pages pas encore converties, modules tiers | Mot de passe à chaque envoi (règle par défaut) | Rien ne devient moins protégé, sans toucher au code des modules |
| Contrat des modules | Contrat d'extension 1.3, compatible 1.2 ; alias dépréciés une version | Les modules existants continuent de fonctionner |
| Migration des sites | Migration 18 + guides ; rien côté thèmes | Tout le nouveau code vit dans `var/admin` et `src/` |
| Aperçu du site avec les modifications | Plus tard | Le récapitulatif suffit pour décider |
| Recette et tests du mode intervention | Remplacés par deux tests neufs et une fixture de confirmation | Voir étape 1 et 2 |
| Découpage | Six étapes sur une branche, chaque étape sûre | Section 8 |

## 10. Décision de Marc (13 décembre 2026)

**Composer l'accueil, menu et pied de page en 1.5.0 : mot de passe à chaque enregistrement.** Leur pré-enregistrement reste prévu avec le lot 4 (décision du 12 décembre). D'ici là, la règle par défaut s'applique : chaque enregistrement ouvre la fenêtre de mot de passe. Composer l'accueil, libre jusqu'à la 1.4.4, devient donc protégé dès la 1.5.0. Écartés : avancer le lot 4 dans la 1.5.0 (version plus grosse d'environ un tiers) et laisser Composer l'accueil en Administration jusqu'au lot 4.

## 11. Écarts constatés à l'étape 2

- Le choix du thème (panneau « appearance ») passe par le même chemin que les autres réglages du moteur : `includes/themes.php` inclut `includes/config.php`. L'enregistrement est donc mis en attente, tandis que les gestes en deux temps de la page (analyse puis installation d'un thème, restauration) gardent le mot de passe à chaque envoi.
- Les pages de la Configuration enregistrées en attente sont exemptées du mot de passe par `AdminNavigation::CONFIRM_EXEMPT` (champ `ux_section` = identity, seo, mail, appearance) ; le mot de passe est demandé à la validation (`settings.apply`). Retirer une ligne ou tout abandonner est exempté aussi (on revient à ce qui est déjà en vigueur).
- Une base neuve et une base migrée créent la même table `config_pending` (`createPendingSettingsSchema`). La migration 18 n'a finalement pas de guide à rafraîchir : le guide intégré ne cite pas le mode intervention.
- Le bandeau des réglages en attente est posé par `includes/engine.php` pour toutes les pages d'administration ; `includes/config.php` le met à jour après un enregistrement.

## 12. Écarts constatés à l'étape 3

- **Partage social** n'est pas converti : son formulaire range les moyens de partage dans un ordre choisi (champs de position), ce qu'un panneau déclaratif ne sait pas exprimer ; son panneau déclare `draft="password"` et garde le mot de passe à chaque enregistrement. À reprendre avec un type de réglage « liste ordonnée » si besoin.
- L'exemption du mot de passe pour un envoi qui met en attente n'est pas un champ du formulaire que le client déciderait : elle vient de l'attribut `draft` du `desc.xml` (route de la page, champ et valeur attendus), lu par le moteur. Un envoi d'une autre action de la même page garde le mot de passe.
- Activer ou désactiver : seul un module tiers est pré-enregistré ; pour un module du moteur ou de la zone de connexion, la page redemande elle-même le mot de passe (`requireConfirmation`), la route étant exemptée pour ces deux actions.
- `SettingsPage` et `ConfigurationContext` (`src/Configuration`) portent la logique commune ; le panneau de l'assistant (invitation, personnes) n'en fait pas partie avant l'étape 4.

## 13. Écarts constatés à l'étape 4

- L'assistant n'a plus de récapitulatif propre : `Admin-assistant-summary.html` renvoie (303) au récapitulatif commun. Le gabarit `assistant-summary.tpl` et ses textes `assistant_summary_*` restent dans le dépôt, inutilisés, jusqu'à un nettoyage en étape 6.
- Une réponse de l'assistant identique à la valeur en vigueur n'est plus conservée (elle quitte l'attente) : « Continuer » au lieu de « Commencer » n'apparaît donc que s'il y a une vraie modification en attente. Les écrans déjà vus restent mémorisés en session, comme avant.
- Un brouillon survit à la déconnexion (il vit en base) ; l'ancien test « session perdue » devient « réponses gardées pour la prochaine connexion ».
- L'invitation (panneau « Les personnes ») se contrôle à la saisie et à la validation (adresse déjà utilisée ou invitation déjà en attente) ; elle est envoyée à la validation, par le même adaptateur qu'avant (`ConfigurationContext::withInvitations`).

## 14. Écarts constatés à l'étape 5

- L'entrée « Lire les messages » reste dans Administration comme fonction directe (groupe `messages` d'une seule fonction) ; la pastille se calcule dans `includes/engine.php` (un seul décompte, passé à `AdminNavigation::sections()`), pas dans le gabarit.
- Les envois de Composer l'accueil (enregistrer une zone, publier l'ordre, supprimer) demandent maintenant le mot de passe, comme toute page de la Configuration ; seul l'aperçu en est exempté. Le rechargement d'une page après un tel envoi ne rejoue plus l'envoi (jeton à usage unique).
- L'entrée « Ajouter ou retirer des fonctions » est classée dans « Régler les services » ; « Entretenir le site » ne garde que la santé et les mises à jour.

## 15. Écarts constatés à l'étape 6

- La recette automatique a été rejouée sur une base neuve (jeu d'essai, pas la base de Marc) avec tous les modules livrés ; aucune page de la Configuration n'est refusée à l'administrateur. Les captures (`recette_visuel.cjs`) n'ont pas été refaites : l'essai de Marc sur XAMPP en tient lieu.
- `assistant-summary.tpl` et les textes `assistant_summary_*` ont été supprimés ; seul `assistant_summary_link` reste (lien « Passer au récapitulatif »).
