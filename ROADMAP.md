# Feuille de route de P3

## État après la 1.0.0 — 27 novembre 2026

P3 1.0.0 est publiée depuis le 20 novembre 2026 (tag `v1.0.0`, archive signée) et installée sur Univers Guitare (confirmation de Marc du 26 novembre). La séquence de consolidation 0.9.3 à 0.9.11 ci-dessous est terminée et conservée comme historique. L'état de suivi détaillé est tenu dans le document 05 du référentiel Drive.

### Travaux immédiats

- [ ] **Prochaine version — allumer et éteindre les fonctions depuis la liste** (demande de Marc du 29 décembre 2026) : sur `Admin-config-modules.html`, un interrupteur par fonction, comme ceux de la 1.7.5, au lieu d’ouvrir une page par module. À cadrer avant de coder : la page de chaque module porte aussi la désinstallation, le choix de garder ou d’effacer les données et le retour à la version précédente, à replacer si elle disparaît. À conserver : la mise en attente avec validation par mot de passe, l’explication de ce que l’extinction change, et le socle livré avec P3 présenté à part. D’autres pages de Configuration mériteraient le même traitement (Marc, 29 décembre 2026) : en dresser la liste au cadrage. Étendre aussi l’interrupteur à d’autres états, comme publié ou brouillon pour les articles (Marc, 29 décembre 2026) ; tenir compte du troisième état, « en attente de relecture », et du droit de publier de chaque rédacteur.
- [x] **P3 1.7.2 — pages et site de départ** (cadrage de Marc du 25 décembre 2026, A pour les cinq choix ; [plan](docs/plan-technique-1-7-2.md)) : de vraies pages sans auteur ni date, avec des modèles, et un site neuf qui présente l’organisation au lieu de P3. Publiée le 25 décembre 2026 ([PR #147](https://github.com/portix1/P3/pull/147), release `v1.7.2`).
- [x] **P3 1.7.3 — reconnaître son site, rendez-vous réguliers, vieux messages effacés** (demandes de Marc du 25 décembre 2026) : icône et couleur du site dans le back-office ; séances répétées dans l’Agenda 1.1.0 ; Contact 1.2.0 applique `retention_days` (conversations lues sans activité depuis 365 jours, corbeille 30 jours). Publiée le 25 décembre 2026 (PR #156, release `v1.7.3`, liste officielle n° 14). Reste à constater sur un site réel et un vrai téléphone.
- [x] **P3 1.7.4 et Galerie 1.0.0 — albums d’images et FAQ repliable** (cadrage de Marc du 25 décembre 2026, A pour les cinq choix, maquette approuvée le 26 ; [plan](docs/plan-technique-1-7-4.md)) : fonction facultative avec photothèque séparée, albums aux réglages libres et légendes ; case « Réponses repliables » pour une page ; photos de téléphone redressées. Publiée le 26 décembre 2026 (PR #159, release `v1.7.4`, liste officielle n° 15), avec deux correctifs de l’éditeur de thème. Reste à constater sur un site réel et un vrai téléphone.
- [x] **Le site de P3 passe à <https://p3cms.org>** (Marc, 27 décembre 2026) : site copié et contrôlé à la nouvelle adresse le 27, ancienne adresse redirigée page par page le 28 (43 pages contrôlées). Les liens de « Aide » vers le site suivent avec le prochain moteur ([PR #170](https://github.com/portix1/P3/pull/170)).
- [ ] **Lien de mot de passe ouvert en étant déjà connecté** (signalé par Marc le 27 décembre 2026) : P3 renvoyait à l’accueil sans rien dire, comme pour un lien d’invitation. Corrigé et testé (Authentification interne 1.0.2) ; à publier avec le prochain moteur.
- [ ] **Newsletter 1.0.0** (demande de Marc du 26 décembre 2026, A pour les six choix ; [plan](docs/plan-technique-newsletter.md)) : fonction facultative avec inscription confirmée par e-mail, désinscription, envoi par lots réglé selon l’hébergeur, cron facultatif et base de données séparée. Publiée le 26 décembre (liste n° 16), corrigée en 1.0.2 (liste n° 18) ; essai d'envoi réel à faire.
- [ ] **Ensuite** (avis du 25 décembre 2026 sur les associations, clubs, cabinets et commerces) : la copie du site à télécharger n’est pas prioritaire : elle peut se faire par FTP (Marc, 25 décembre 2026). Formulaire d’inscription écarté pour l’instant. Paiement, cotisations et médical hors de P3.
- [ ] **P3 1.7.5 — interrupteurs dans le back-office** (Marc, 27 et 28 décembre 2026) : ils remplacent les cases à cocher qui allument ou éteignent quelque chose, avec la mention « Pas encore enregistré » ; la case reste pour choisir dans une liste et pour confirmer une suppression. Validée par Marc et fusionnée le 28 décembre 2026 ([PR #172](https://github.com/portix1/P3/pull/172)), à signer. À la publication : refaire les captures du mode d’emploi qui montrent des cases. Galerie et Statistiques gardent « cocher » dans quelques textes d’aide, à reprendre à leur prochaine version.
- [ ] **Plus tard : vignettes dans la liste « Toutes les actualités »** (`news.html` ; Marc, 25 décembre 2026) : y montrer l’image principale de chaque actualité, qui existe depuis la 1.6.3 et s’affiche déjà dans l’accueil. La liste n’a pas d’image aujourd’hui.
- [x] **Actualités d’autres sites 1.0.0** (Marc, 25 décembre 2026 : « ça ne mange pas de pain », exemple d’un club qui affiche les nouvelles de sa fédération) : fonction facultative, préfixe `flux`, lecture RSS et Atom sans tâche planifiée. Publiée le 25 décembre 2026 ([PR #151](https://github.com/portix1/P3/pull/151), liste officielle n° 12) ; mode d’emploi en ligne. Fonctionne dès P3 1.6.4 ; le moteur suivant ajoute la page au choix des pages du menu. Constatée par Marc avec un vrai site suivi (home.ffpjp.org). Version 1.0.1, publiée le même jour par la liste n° 13 : rangée dans Administration au lieu de Rédaction ([PR #153](https://github.com/portix1/P3/pull/153)).
- [x] **P3 1.7.0 — éditeur de thème** (demande de Marc du 24 décembre 2026) : personnaliser un thème en cliquant sur son vrai site, l’essayer, puis le publier. [Plan technique](docs/plan-technique-editeur-theme.md). Publié le 24 décembre 2026 ([PR #133](https://github.com/portix1/P3/pull/133), release `v1.7.0`, liste officielle n° 10). Reste à l’usage : clavier seul et lecteur d’écran, export d’un thème personnalisé.
- [x] **Guides du développeur livrés avec P3** (Marc, 25 décembre 2026 : « oui ») : trois guides réécrits, deux ajoutés, sites existants compris (schéma 27). Publiés avec P3 1.7.1.
- [ ] **Thèmes réglables, suite** (Marc, 24 décembre 2026) : la famille Six Cordes est faite et publiée (liste n° 11). Restent les onze autres thèmes (Univers Guitare, Brutal, Cupertino, Editorial, Lutherie, Modern, Sidebar gauche et droite, Signature, Terminal, Valve). Au prochain moteur : la palette « Origine » de l’éditeur doit montrer les couleurs d’origine et non les couleurs en cours, et une police « du thème » doit pouvoir être proposée.
- [x] **P3 1.7.1 — deux corrections et guides du développeur** (Marc, 25 décembre 2026 : « corrige »). Publiée le 25 décembre 2026 ([PR #142](https://github.com/portix1/P3/pull/142), `3f6eb7a`, release `v1.7.1`) :
  - erreur 500 sur `robots.txt`, `sitemap.xml`, `feed.xml` et `llms.txt` chez LWS : cible relative dans `.htaccess`, reproduite avec un Apache dont la racine n’est pas celle du site, à la racine et en sous-dossier. Constaté corrigé chez LWS le 25 décembre (p3.universguitare.be) ; le `.htaccess` d’un site existant se remplace à la main ;
  - tâche refusée affichée « Effectuée » : corrigée pour toutes les pages qui affichent leur erreur.
- [ ] **Éditeur de thème, onglet « Style général »** (vu le 25 décembre 2026) : il ne s’ouvre pas avec un thème réglable sans les réglages `head-bg` et `soft` (`var/admin/theme-editor.js`, palette « Origine »). Vitrine P3 1.0.2 les déclare ; à corriger dans le moteur à la prochaine version.
- [ ] **Test d’accueil instable sur GitHub** : le serveur PHP d’essai de `smoke_test_home_http.php` s’arrête parfois au tableau de bord sur `main` (23 et 24 décembre 2026), cause inconnue.
- [x] **P3 1.6.6 — mises à jour annoncées dès le tableau de bord** (Marc, 24 décembre 2026) : la bande « État du site » redemande à chaque connexion puis au quart d’heure, au lieu de garder sa réponse six heures. Publié le 24 décembre 2026 ([PR #130](https://github.com/portix1/P3/pull/130), `b963d56`, release `v1.6.6`).
- [x] **P3 1.6.5 — événements dans la recherche, « Sidebar droite » lisible** (Marc, 24 décembre 2026 : « oui fonce ») : Recherche 1.0.10, Agenda 1.0.1, thème Sidebar droite 0.1.2, guide d’administration. Publié le 24 décembre 2026 (release `v1.6.5`, liste n° 9). Restent hors de cette version : corbeille commune et plusieurs liens de billetterie, en attente d’un besoin.
- [x] **Six Cordes 0.1.19 ; Orange, Scène et Surf 0.1.1** (Marc, 23 décembre 2026 : « corrige les logos ») : images d’actualités entières dans l’accueil. Publication par la liste n° 7.
- [x] **P3 1.6.3 — image principale des actualités** (demande de Marc du 23 décembre 2026) : même champ que les articles, affichée dans la zone « Actualités » de l’accueil ; Accueil 1.3.1, Actualités 1.0.3, Médiathèque 0.1.4, schéma 24. Fusionnée dans main ([PR #121](https://github.com/portix1/P3/pull/121), `cd8e05d`), release `v1.6.3` publiée et installée sur Univers Guitare le 23 décembre 2026, images constatées dans l’accueil. Voir RELEASE-NOTES.md.
- [x] **Thèmes Six Cordes Orange, Scène et Surf** (Marc, 23 décembre 2026 : « je garde les 3 ») : thèmes de catalogue 0.1.0 ([détail](docs/theme-six-cordes-variantes.md)). Publiés le 23 décembre (liste n° 6).
- [x] **Six Cordes UX Clair (évolution) 0.1.18** (accord de Marc du 23 décembre 2026) : pages de rubrique illustrées, menu brun, accueil aéré, nom lisible ; Articles 1.6.10 ([détail](docs/theme-six-cordes-0-1-18.md)). Publié le 23 décembre (liste n° 6).
- [x] **Thème « Carnet »** (demande de Marc du 23 décembre 2026 : des thèmes nettement plus professionnels) : thème de catalogue, Accueil 1.3.0, Articles 1.6.9 ([détail](docs/theme-carnet.md)). Validé par Marc sur captures, [PR #116](https://github.com/portix1/P3/pull/116) fusionnée et listes n° 4 et n° 5 (Carnet 0.1.1) signées et publiées le 23 décembre 2026 ; essai sur un site réel à faire. Ensuite : thème « site vitrine ».
- [x] **P3 1.5.9 — fin du back-office** (cadrages de Marc du 22 décembre 2026 ; plans [lot 5](docs/plan-technique-1-5-9.md) et [suite](docs/plan-technique-fin-back-office.md)) : « Annuler », corbeille (dans Administration), versions précédentes, thèmes en galerie avec essai, fonctions décrites, écran d’article, publication programmée, relecture des actualités, e-mails et accueil. Fusionnée dans main le 22 décembre 2026 ([PR #104](https://github.com/portix1/P3/pull/104), `1b9e658`), release `v1.5.9` publiée et installée sur Univers Guitare le 23 décembre. Voir RELEASE-NOTES.md.
- [x] **P3 1.5.8 — récupérer un article depuis la corbeille** (22 décembre 2026) : « Restaurer » échouait toujours ; actualité épinglée conservée. Fusionnée dans main ([PR #102](https://github.com/portix1/P3/pull/102), `b843a00`), release `v1.5.8` publiée et installée sur Univers Guitare le même jour ; récupération à constater en production. Voir RELEASE-NOTES.md.

- [x] **P3 1.5.7 — agrandir les images des articles** (demande de Marc du 22 décembre 2026) : popup commune à tous les thèmes, loupe au-delà de 1,3 fois, taille réelle au second clic, réglage activé par défaut, refus possible image par image dans l'éditeur. Fusionnée dans main le 22 décembre 2026 ([PR #99](https://github.com/portix1/P3/pull/99), `c43ddf3`), release `v1.5.7` publiée et installée sur Univers Guitare le même jour ; reste à constater sur un vrai téléphone. Voir RELEASE-NOTES.md.

- [x] Statistiques 2.2.2 : robot réparti sur plusieurs adresses (demande de Marc du 22 décembre 2026). Codée et testée en automatique, fusionnée dans main le 22 décembre 2026 (PR #94, `77767c6`) ; publiée avec P3 1.5.6 et installée sur Univers Guitare le même jour. Reste à constater sur une vraie journée de robot réparti. [Règle](docs/statistiques-robot-reparti.md).

- [x] 1.0.1 publiée le 29 novembre 2026 (#63, #65, #67) et installée sur Univers Guitare : correctif Windows/XAMPP, Statistiques 2.1.0, lien unique « Tableau de bord », texte à gauche sur téléphone.
- [x] Statistiques 2.1.0 ([#65](https://github.com/portix1/P3/pull/65)) : provenance classée et passages des robots et des IA. [Cadrage](docs/statistiques-2-1.md). Essai local et installation sur Univers Guitare par Marc le 27 novembre ; fusion le 29 novembre.
- [x] Classement de l'accueil aligné sur le code 1.0.0 : Composer et Résultats en Administration, Réglages en Configuration (arbitrage délégué par Marc le 26 novembre). Documentation corrigée le 27 novembre.
- [x] Téléchargements et Affiliation classés en Administration dans la 1.0.0 ; mentions « classement à corriger » retirées.
- [x] Propositions dépassées #45, #54, #56, #57, #58, #7, #46, #48 et #42 : toutes fermées (vérifié le 7 décembre 2026). Les brouillons #61 (feuille de route de charge) et #64 (distribution découplée) ont été recopiés dans ce fichier puis fermés le 19 décembre 2026, avec #62 (premier jet de Téléchargements 2.0, code conservé sur la branche `feature/download-manager-2`).
- [x] Catalogue autonome : retirer Articles, livré avec le moteur seulement jusqu'à la distribution découplée (décision du 29 novembre). Réalisé dans 1.1.0 : Articles reste un module à part entière, livré avec le moteur, désactivable mais non désinstallable (`ModuleManifest::BUNDLED_PREFIXES`) ; il n'est simplement plus proposé dans le catalogue autonome des modules téléchargeables.
- [x] Diagnostics : comptes encore au format MD5 nommés, réinitialisation manuelle par l'administrateur s'ils ne se reconnectent pas (décision du 29 novembre ; 1.0.2).
- [x] 1.0.2 publiée le 30 novembre 2026 (#72) : signalements #68 (écran de connexion), #69 (liste des articles), #70 (titres d'onglets) et Articles 1.5.0 (auteur et dates sous le titre, réglables ; case « Signaler cette mise à jour aux lecteurs » cochée par défaut ; décisions de Marc du 29 novembre). Essai par Marc, archive signée ; installation sur Univers Guitare à confirmer.
- [x] 1.0.3 publiée le 30 novembre 2026 : emplacements partagés (`addSlot`), point d'accroche `PublicPageHook`, Articles 1.5.1, Actualités 1.0.2 et module Partage social 1.0.0 (premier lot du contrat 1.1). Essai de Marc en local puis en production le 30 novembre (« ça fonctionne en prod ») ; fusion autorisée par Marc le 30 novembre. Archive signée par Marc, release v1.0.3.
- [x] 1.1.1 publiée le 1er décembre 2026 (release `v1.1.1`, commit `70c136e`) : colonne `content_updated_at` absente des sites installés avant la 1.0.2, « signaler la mise à jour » faisait échouer l'enregistrement d'un article (signalé par Marc le 1er décembre 2026). Migration 12 prête. Avec, dans la même version : copies de sécurité des modules limitées à trois et exclues des points de restauration ; adresses e-mail en double refusées dans la gestion des comptes. Installée sur Univers Guitare le 1er décembre 2026 au soir ; enregistrement avec « signaler la mise à jour » confirmé par Marc, protections vérifiées en production.
- [x] 1.2.0 publiée le 2 décembre 2026 (release `v1.2.0`, commit `c56d58a`) : refonte de Composer l'accueil (`Admin-home.html`, module Accueil 1.2.0) à la demande de Marc du 2 décembre 2026 : « c'est un fouillis de fonctions, incompatible avec un CMS pour les nuls ». Cadrée par maquette validée par Marc (vue d'ensemble réordonnable + édition par zone séparée), puis codée. Mécanismes serveur inchangés (préservation du contrat HTTP testé) ; seules les pages d'administration changent. Essai local de Marc validé le 2 décembre 2026 ; fusion dans `main`, archive signée par Marc, release publiée puis installée sur Univers Guitare le même jour. Contrôle en production : protections et contrôle d'accès vérifiés.
- [x] 1.3.0 publiée le 3 décembre 2026 (release `v1.3.0`, commit `f364adb`) : refonte de Gestion des modules (`Admin-config-modules.html`), deuxième écran de l'ergonomie du back-office à la suite de Composer l'accueil. Cadrée par maquette validée par Marc le 3 décembre 2026 (« c'est bon, on fonce ») : aperçu scindé « Modules du moteur » (toujours actifs, sans bouton) et « Autres modules » (fiche séparée par module pour activer/désactiver et désinstaller), ajout d'un module replié par défaut, et nouvel écran « Données conservées » qui relie enfin `ModuleLifecycle::retainedData()`/`purgeData()` à l'interface (suppression confirmée par la saisie du nom du module, copie de sécurité automatique). Mécanismes serveur inchangés hormis un nouveau refus serveur d'activer/désactiver un module du moteur par POST direct. Avant publication, Marc a demandé de traiter aussi, dans la même version, le rattrapage des schémas de modules déjà installés (ligne suivante) et une relecture des deux autres points de l'audit finecomb (déjà traités). Essai local de Marc validé le 3 décembre 2026 (« je valide, publie »).
- [x] 1.3.1 publiée le 7 décembre 2026 (chantier #61, mesure en local) : outil `tools/load_test.php` ; mesure de Marc sur son installation locale (aucune erreur, accueil, article et recherche exacte très en deçà de la saturation) ; pire cas de la recherche approchante mesuré à 214 ms par requête (12 fois une page) ; correctif Recherche 1.0.8 (quatre mots inconnus au plus, 20 corrections par minute et par adresse). Fusionnée le 6 décembre, publiée (`v1.3.1`) et installée sur Univers Guitare le 7 décembre 2026.
- [x] Évolutions de schéma des modules livrés : un `desc.csv` modifié n'était appliqué qu'à l'installation, jamais à la mise à jour d'un site existant (seul Articles avait reçu un correctif ponctuel, migration 12, 1.1.1). Demande de Marc le 3 décembre 2026, après relecture de l'audit finecomb, intégrée à la 1.3.0 ci-dessus. `Application::migrate()` appelle désormais `BundledModuleSynchronizer::synchronizeIfNeeded()` à chaque requête : rattrape, pour tout module déjà installé, les colonnes et tables que son desc.csv déclare aujourd'hui, sans jamais installer un module encore optionnel ; gratuit tant que la version du moteur n'a pas changé (`module_sync_state`, migration de schéma 13) ; un module en défaut n'empêche plus les autres ni le site de fonctionner. Test `tools/smoke_test_bundled_module_sync.php`.
- [x] Audit finecomb — copies de sécurité et données conservées (relu le 3 décembre 2026) : les deux points étaient déjà traités (purge à trois copies depuis la 1.1.1, écran « Données conservées » de la 1.3.0 ci-dessus) ; vérifiés de nouveau à la demande de Marc, rien à corriger.
- [x] 1.1.0 publiée le 1er décembre 2026 (release `v1.1.0`, commit `77a2092`) : contrat d'extension 1.1 (MOD-00, MOD-09) et cinq correctifs de sécurité issus de l'audit finecomb. Validée en local par Marc, archive signée par Marc. Installée sur Univers Guitare le 1er décembre ; en-têtes de sécurité et protection des dossiers privés vérifiés en production le même jour.
- [x] Univers Guitare : pas de reprise des anciennes dates de mise à jour. Les sauvegardes disponibles s'arrêtent au 1er novembre et leurs dates mêlent imports et corrections en lot ; chaque article affiche sa date de publication jusqu'à sa prochaine mise à jour signalée (décision de Marc du 29 novembre).

### Chantiers décidés, développement à cadrer

- [x] **Module Agenda 1.0.0** (cadrage de Marc du 24 décembre 2026, maquette approuvée ; [plan](docs/plan-technique-agenda.md)) : module facultatif pour annoncer des événements, avec séances, archives, lien de réservation ou de billetterie, lien vers une carte et zone « Prochains événements » sur l’accueil. Demande P3 1.6.4, Accueil 1.3.2, Contact 1.1.6 et Médiathèque 0.1.5. Publié le 24 décembre 2026 (release `v1.6.4`, liste n° 8). Reste : constater sur un vrai site ; guide d’administration complété en 1.6.5.
- **P3 1.6.0 — distribution découplée** (cadrage de Marc du 23 décembre 2026, A pour les sept choix ; [plan](docs/plan-technique-1-6-0.md)) : modules et thèmes mis à jour séparément depuis l’administration, catalogue signé, socle de neuf modules jamais ramené à une version plus ancienne. **Publiée et installée sur Univers Guitare le 23 décembre 2026** (`v1.6.0`, `42ee750`, PR #108). Dépôt public `P3-Extensions` créé et première liste signée publiée le même jour ; issue #50 fermée.
- **P3 1.6.1 — thèmes** : publiée et installée le 23 décembre 2026 (PR #111). À faire ensuite : forcer aussi la recherche de la version de P3 avec « Rechercher les mises à jour » ; relire la liste après une mise à jour du moteur.
- **P3 1.6.2 et installeur autonome 1.0.0** (cadrage de Marc du 23 décembre 2026, A pour les cinq choix ; [plan](docs/plan-technique-installeur.md)) : un seul fichier à déposer, qui télécharge la dernière version de P3, la vérifie, installe les fonctions et le thème choisis, puis s’efface. La 1.6.2 apporte le point d’entrée d’installation et corrige « Rechercher les mises à jour ». Écart avec la décision du 20 novembre : pas de choix de version, et l’archive complète reste publiée. **Publiés le 23 décembre 2026** ([1.6.2](https://github.com/portix1/P3/releases/tag/v1.6.2), [installeur 1.0.0](https://github.com/portix1/P3-Installer/releases/tag/v1.0.0)), installeur essayé chez LWS ([PR #114](https://github.com/portix1/P3/pull/114)). Restes pour la version suivante : retirer de l’archive les captures `home-browser-previews/` committées par erreur ; sur un sous-domaine LWS, les règles livrées (cibles relatives) ne fonctionnent pas pour une installation manuelle, seul l’installeur les adapte.
- Distribution découplée, catalogue GitHub et installeur autonome (décision du 20 novembre ; détail dans la section « Distribution découplée et installeur autonome » ci-dessous ; mises à jour de thèmes sans noyau : issue [#50](https://github.com/portix1/P3/issues/50)).
- [x] Contrat d'extension 1.1, lot MOD-00 + MOD-09 fusionné dans main (#75, 30 novembre 2026 ; reste à publier en 1.1.0, signature par Marc). Réalisé sur la branche `feature/contrat-extension-1.1` (conformité automatique, cycle de vie complet, Articles retiré du catalogue autonome) : en attente des essais de Marc (local, puis Univers Guitare) et de sa validation avant toute fusion. Reste du contrat (MOD-02 à MOD-08, MOD-10, MOD-11) : lots ultérieurs.
- [x] Audit de sécurité finecomb du lot 1.1.0 (1er décembre 2026) : défaut bloquant de la suppression des données de modules (réglages du moteur, table des actualités) corrigé avant publication. Installeur rouvert au public en cas de perte de `var/sys/config.json` : corrigé le même jour. Audit finecomb de la connexion, des sessions, de la réinitialisation du mot de passe et de l'installeur (1er décembre 2026) : aucune faille ouverte de l'extérieur ; trois points corrigés le même jour sur accord de Marc (e-mail du compte modifiable sans mot de passe actuel, limitation des tentatives contournable par requêtes simultanées, temps de réponse révélant si un pseudo existe). Lot 2 (contact, recherche, envois de fichiers, nettoyage HTML) : liens piégés échappant au nettoyage des articles, corrigé le même jour ; coût de la recherche approchante mesuré le 6 décembre 2026 et borné en 1.3.1 (voir Travaux immédiats). Purge des copies de sécurité de `var/private/module-data` : traitée depuis la 1.1.1. L'écran des données conservées de modules retirés (`retainedData()` sans interface) est traité dans la refonte de Gestion des modules (voir Travaux immédiats).
- Contrat d'extension 1.1.0 (MOD-00 à MOD-11). Premier lot cadré et validé par Marc le 29 novembre : MOD-00 (règle écrite et vérifiée), MOD-01 (emplacements partagés), MOD-09 (cycle de vie complet), éprouvés avec Partage social 1.0.0. [Spécification](docs/contrat-extension-1-1.md). Plan technique à présenter avant implémentation. Premier cas d'usage retenu pour les contributions SEO structurées (lot ultérieur) : balisage FAQPage (27 novembre ; sans intérêt pour Google depuis le 7 mai 2026, qui ne montre plus ces résultats).
- [x] **P3 1.4.3 — lot 2 du back-office : « Que voulez-vous faire ? » et menus par tâche** (décisions de Marc du 11 décembre 2026 ; [plan](docs/plan-technique-lot2-1-4-3.md)). Testée par Marc, recette automatique et points arbitrés réglés, fusionnée dans main le 11 décembre 2026 (`c177236`, CI verte), release `v1.4.3` publiée le même jour. Prochaine étape : l'audit UI/UX de Marc. Lots suivants : 3 article simplifié et publication programmée, 4 menu par choix, 5 annuler et corbeille, 6 e-mails et notifications, 7 assistants du webmaster.
- [x] **P3 1.4.4 — première utilisation** (audit UI/UX du 11 décembre 2026) : messages de confirmation, vocabulaire de la corbeille, avis sur « Composer l'accueil », arrivée sur le tableau de bord, « Me guider » en première carte, dernière visite, compteurs, dates locales, libellés de l'éditeur. Testée par Marc sur XAMPP, fusionnée dans main le 11 décembre 2026 (publication en attente). B1 et G4 tranchés par Marc (11 au 13 décembre 2026) : P3 1.5.0, configuration pré-enregistrée et rangement des espaces, plan technique écrit le 13 décembre 2026 ([plan](docs/plan-technique-1-5-0.md)), code à faire. G3 reste à cadrer. **P3 1.5.0 codée le 13 décembre 2026** (PR #80, branche `feature/1.5.0`, six étapes ; étapes 1 à 5 testées par Marc) : mode intervention remplacé par le mot de passe à chaque geste sensible, réglages pré-enregistrés et validés d'un coup, assistant sur le même stockage, rangement G4 des espaces ; reste le dernier essai de Marc, la relecture, la fusion et la publication (ses décisions).
- [x] **P3 1.5.1 — file de validation des tâches** (demande de Marc du 15 décembre 2026, qui remplace la fenêtre de mot de passe de la 1.5.0) : toute action protégée est mise en file, bandeau rouge « N tâches en attente de validation (récapitulatif) », récapitulatif « Tâche 1 : … (supprimer) » puis « Valider les tâches restantes » (mot de passe une fois, rejeu dans l'ordre). Migration 19. Essayée par Marc, fusionnée dans main le 15 décembre 2026 avec Accueil 1.2.5 (#81) et le sélecteur de produits affiliés (#83) ; release `v1.5.1` publiée et installée en production sur Univers Guitare le 15 décembre 2026. Voir RELEASE-NOTES.md.
- [x] **P3 1.5.2 — accès aux fonctions plus court (G3)** (cadrage de Marc du 15 décembre 2026, choix 1A, 2A, 3A) : pages d'espace avec toutes les fonctions sous leur groupe, une phrase sous chaque carte (catalogue et modules tiers facultatif), groupe courant déplié dans le menu latéral, « Lire les messages » parmi les sept tâches de l'accueil. Essayée par Marc, fusionnée dans main le 15 décembre 2026 (`7463433`, CI verte), release `v1.5.2` publiée et installée sur Univers Guitare le même jour. Lot 4 (menu par choix, choix 4A) : pas de second mécanisme de brouillon, les écrans menu, pied de page et Composer l'accueil montrent la version en attente et chaque envoi remplace la tâche de l'écran ; le lot se recentre sur le choix des pages dans une liste (G14). Pas encore codé.
- [x] **P3 1.5.3 — lot 4 « menu par choix »** (cadrage de Marc du 15 décembre 2026, A pour les quatre questions ; [plan](docs/plan-technique-1-5-3.md)) : un seul sélecteur de pages (fonctions du site, catégories, articles avec recherche, autre adresse) pour le menu, le pied de page et la page d'accueil du site (G14) ; menu, pied de page et Composer l'accueil montrent la version en attente et un nouvel envoi remplace la tâche de l'écran ; titre de la page proposé comme nom du lien, description repliée ; « page introuvable » signalé sans migration. Avec la PR #86 (mise à jour de version sans case en double) et le retrait des cases de confirmation des thèmes (installation, retour arrière). Codée le 15 décembre 2026 (PR #87, avec #86), essayée par Marc sur XAMPP (« c'est mieux ») ; fusionnée dans main le 15 décembre 2026 (`ce9ec75`, CI verte), release `v1.5.3` publiée le même jour.
- [x] **P3 1.5.4 — patch du back-office** (audit des écrans restants du 15 décembre 2026, choix A de Marc) : texte de suppression d'article « corbeille » enfin visible (cause : `includes/lang.php` écrasait les textes des modules), pied de page déplaçable sans souris (flèches et liste de colonnes), nom du menu modifiable, formulaire du rédacteur allégé, langue en liste, pluriels, et le mot « fonction » partout dans l'interface. Codée le 15 décembre 2026 (PR #88), essayée par Marc sur XAMPP (« c ok »), fusionnée dans main le 15 décembre 2026 (`2002483`, CI verte), release `v1.5.4` publiée le même jour (archive signée par Marc). Suites : lot 5 (corbeille), thèmes en galerie, fonctions décrites, accueil du rédacteur.
- [x] **P3 1.5.5 — partages marqués et provenance Facebook** (demande de Marc du 16 décembre 2026) : boutons de partage marqués `utm_source=<réseau>&utm_medium=social&utm_campaign=partage` (Partage 1.0.3, canonical inchangé), fbclid et navigateur intégré Facebook vérifiés (déjà classés « Réseau social : Facebook »), aperçu de lien WhatsApp écarté des visiteurs, Telegram et Mastodon reconnus (Statistiques 2.2.1). Essayée par Marc sur XAMPP, fusionnée dans main le 16 décembre 2026 (PR #90, `381eefc`, CI verte), release `v1.5.5` publiée et installée sur Univers Guitare le même jour. Reste à constater en production : les lignes « Campagnes et liens marqués » et « Réseau social : Facebook » (cache de bord et Anubis devant le site à surveiller).
- [x] **P3 1.5.6 — titres des encadrés, robot réparti, images de l’accueil sur téléphone** (demandes de Marc des 18 et 22 décembre 2026) : l’éditeur conserve les titres personnalisés et la séparation des encadrés voisins, et permet de saisir le titre (PR #95, `3220699`) ; Statistiques 2.2.2 (PR #94) ; Accueil 1.2.8 (PR #92, `8e1aefe`). Aucune migration. Release `v1.5.6` publiée le 22 décembre 2026 (`1485f84`, CI verte, archive signée par Marc) et installée sur Univers Guitare le même jour ; contrôle public : VERSION 1.5.6, Accueil 1.2.8, Statistiques 2.2.2, éditeur identique au commit, 31 pages du plan du site sans erreur. Reste à constater : les titres d’encadrés après réenregistrement d’un des 24 articles rétablis.
- [x] **Accueil 1.2.8 — masquer les images sur téléphone** (demande de Marc du 18 décembre 2026, suggérée par un audit d'Univers Guitare) : réglage « Masquer les images sur téléphone » dans Régler le tirage de l'accueil (désactivé par défaut), vignettes ni affichées ni téléchargées sous 640 px. Livrée en ZIP de module (`P3-home-1.2.8.zip`), sans changement du moteur ; essayée par Marc sur XAMPP le 18 décembre 2026 (« ça marche parfaitement »), fusionnée dans main le 22 décembre 2026 (PR #92, `8e1aefe`), publiée avec P3 1.5.6 (réglage actif sur Univers Guitare), entrée de menu renommée « Régler le tirage et les images de l’accueil ». Voir RELEASE-NOTES.md.
- [x] **P3 1.4.2 — champs image** (demande de Marc du 10 décembre 2026) : tous les champs image du back-office se tapent, s'importent depuis l'ordinateur ou se choisissent dans la médiathèque (composant commun `var/admin/image-field.js`). Testée par Marc sur XAMPP (test Windows vert), fusionnée dans main le 10 décembre 2026 sur son accord (`08330fd`) ; release `v1.4.2` publiée et vérifiée le même jour, installée sur Univers Guitare et contrôlée publiquement le même jour. Décision de Marc du 10 décembre 2026 : pas d'images externes (politique `img-src` conservée ; les champs refusent une nouvelle adresse extérieure, une valeur déjà enregistrée reste acceptée).
- [x] **P3 1.4.1 — référencement et statistiques** (demandes de Marc du 10 décembre 2026, analyse d'Univers Guitare) : pagination des actualités (404 si module inactif), slugs sans « -html », provenance utm/réseaux sociaux/accès direct, trafic automatisé, IndexNow, image de partage par rubrique. Testée par Marc, fusionnée dans main le 10 décembre 2026 (`2f7444c`, CI verte) ; reste la signature et la release. [Plan](docs/plan-technique-1-4-1.md).
- **P3 1.4.0 — back-office pour non-spécialistes** (décidé par Marc le 7 décembre 2026) : un webmaster installe P3, des personnes peu à l'aise avec l'informatique gèrent le site. Audit des parcours et décisions dans le document « P3 — Audit des parcours du back-office » ; lots : 1 rôles, invitations et mode intervention (« sudo »), 2 écran « Que voulez-vous faire ? » et navigation par tâche, 3 article simplifié et publication programmée, 4 menu par choix, 5 annuler et corbeille, 6 e-mails et notifications, 7 assistants du webmaster. Lot 1 : maquette validée le 7 décembre 2026, [plan technique](docs/plan-technique-lot1-1-4-0.md), développement à faire. « Organisation obligatoire du back-office » d'AGENTS.md révisée avec l'accord de Marc le 8 décembre 2026 (accueil « Que voulez-vous faire ? », trois espaces gardés en arrière-plan, état technique déplacé dans « Santé du site »). **Assistant de configuration** (demandé par Marc les 7 et 8 décembre 2026, à faire avant le lot 2) : des panneaux qui se suivent, tout prérempli avec la configuration en cours, un texte didactique par réglage, reprenant chaque panneau actuel de la Configuration, thèmes et modules compris. Il ne remplace pas les pages, qui restent utilisables, et il est rejouable à tout moment pour un seul réglage. Tenu par une déclaration unique des réglages (un réglage décrit une fois, d'où se construisent la page et l'écran d'assistant) et par le contrat d'extension 1.2, qui laisse chaque module déclarer ses panneaux. Mode intervention demandé seulement à l'enregistrement. [Plan technique](docs/plan-technique-assistant-configuration.md), [maquette](https://claude.ai/artifact/5bCxuf4HVzuDbwUmnB4vLq) (13 écrans sur 19 panneaux). Lots A (socle et refonte des pages `config-*`), B (contrat 1.2), C (assistant « Me guider »), D (panneaux à page dédiée et fiche de passation) : développés sur `feat/assistant-config`, validation automatique et CI vertes, retours du test du canapé intégrés (ordre de mise en route, mot de passe dans le récapitulatif, plus de sortie de l'assistant) ; validé par Marc le 8 décembre 2026 (« tout est ok »). VERSION passée à 1.4.0, fusion dans `main` sur accord de Marc. Numérotation décidée par Marc le 8 décembre 2026 : tout dans la 1.4.0, publiée seulement quand il l'a validée à 100 %. Non fait, à reprendre si Marc le veut : vignettes d'aperçu des thèmes dans l'assistant.
- Ergonomie du back-office, priorité moyenne (demandée par Marc le 30 novembre 2026) : repenser l'administration pour des non-techniciens (« un CMS pour les nuls en administration »), en partant de ce que l'on veut faire (ajouter une fonction, en retirer une, mettre à jour) plutôt que de l'organisation interne des modules. Premier écran traité : Composer l'accueil (voir Travaux immédiats, 2 décembre 2026). Deuxième écran traité : Gestion des modules (voir Travaux immédiats, 3 décembre 2026), essai validé par Marc et publié en 1.3.0.
- Téléchargements 2.0 (premier jet du 20 novembre sur la branche `feature/download-manager-2`, proposition #62 fermée le 19 décembre 2026 car antérieure au contrat d'extension actuel) : nouveau cadrage confirmé par Marc le 26 novembre, à rattacher au référentiel. En pause jusqu'à la fin du premier lot du contrat 1.1, puis construit dessus (décision du 29 novembre).
- Capacité de charge : mesure locale faite le 6 décembre 2026 (`tools/load_test.php`, 1.3.1), sans erreur. **Pas de test de charge sur LWS** (décision de Marc du 23 décembre 2026).
- Documentation exhaustive module par module avec captures annotées.
- Pistes sans développement engagé : MCP P3, installation mutualisée, balises Open Graph et cartes X (ci-dessous), image d'affiliation, références Plausible/Matomo.
## Distribution découplée et installeur autonome — décision du 20 novembre 2026
**Statut : première partie cadrée le 23 décembre 2026 pour P3 1.6.0** ([plan](docs/plan-technique-1-6-0.md)), publiée dans P3 1.6.0 ; première liste officielle publiée. Deux précisions de Marc : l’archive complète reste celle des sites neufs jusqu’à l’installeur, et les archives vont dans un second dépôt GitHub public plutôt que dans des releases. Installeur et packs de langues : cadrages séparés, ensuite (texte repris de la proposition #64, 20 novembre 2026 ; les mises à jour de thèmes sans noyau sont suivies dans l'issue #50). Chantier structurant à mener après P3 1.0.0, avant d'étendre le catalogue des modules. La [feuille de route de référence sur Drive](https://docs.google.com/document/d/1sDjN_Deyid4oSVxJOnSA_78DdjjtayevhGm04psqwes/edit) conserve le suivi détaillé.
- [ ] **Séparer les distributions.** Une archive pour le noyau P3, sans modules ni thèmes optionnels ; une archive par module et une par thème, avec leur versionnement propre. Les mises à jour du noyau ne doivent pas écraser les extensions installées, leurs réglages ni les données. Identifier les composants indispensables au démarrage avant de les extraire du paquet.
- [ ] **Catalogue et archives officiels sur GitHub.** Un catalogue JSON versionné et des ZIP publiés dans GitHub Releases ; aucun service obligatoire sur `p3cms.org`. Documenter identifiant, version, compatibilité P3/PHP, dépendances, URL d'archive figée, SHA-256, signature et provenance. Conserver l'accès aux versions antérieures et une copie locale du dernier catalogue authentifié.
- [ ] **Installation et mises à jour individuelles dans P3.** Depuis Configuration → Gestion des modules et Gestion des thèmes, présenter le catalogue distant, les versions installées et disponibles, les contrôles de compatibilité, puis permettre l'installation et la mise à jour. Préserver l'import manuel de ZIP, en distinguant sources officielles et extensions tierces.
- [x] **Installeur PHP autonome et indépendant des versions du noyau** (1.0.0 publié le 23 décembre 2026 ; dernière version de P3 seulement, voir le [plan](docs/plan-technique-installeur.md)). Prévoir un dépôt GitHub distinct `portix1/P3-Installer` (à créer). Cet installeur minimal, sans noyau embarqué, se dépose sur un hébergement vierge, vérifie les prérequis, consulte le catalogue GitHub, laisse choisir une version compatible de P3, des modules et un thème, vérifie les archives, puis installe et configure le site et son premier administrateur.
- [ ] **Premier écran : choix de la langue.** Avant les contrôles d'hébergement, le catalogue ou le choix du noyau, afficher un sélecteur de langue. La détection de la langue du navigateur est facultative et doit toujours pouvoir être corrigée. L'interface, les erreurs et les instructions suivantes utilisent cette langue ; les traductions sont embarquées dans l'installeur, sans connexion réseau. Le choix est conservé pendant l'installation et proposé comme langue initiale du site, modifiable ensuite.
- [ ] **Packs linguistiques indépendants.** Aucun objectif arbitraire de nombre de langues. Distribuer les traductions complètes du noyau et des modules sous forme de packs versionnés dans le catalogue GitHub, téléchargeables et actualisables séparément. Le noyau ne contient que les langues de secours. Prévoir installation, suppression des packs inutilisés et repli par chaîne lorsqu'une traduction manque. Conserver strictement les clés, variables et formats ; signaler les traductions automatiques non révisées. L'installeur propose le choix de langue en premier, embarque uniquement les textes minimaux nécessaires hors ligne et télécharge si possible les traductions étendues après ce choix, sans grossir avec toutes les langues.
- [ ] **Protocole d'installation stable.** Versionner séparément l'installeur ; indiquer sa version minimale requise dans le catalogue lorsque le protocole évolue. Neutraliser ou supprimer l'installeur à la fin de la procédure.
- [ ] **Fonctionnement sans GitHub.** Prévoir l'installation hors ligne depuis des archives fournies manuellement, avec les mêmes vérifications de compatibilité, d'intégrité et d'authenticité. Un site déjà installé ne doit pas dépendre de la disponibilité du catalogue pour fonctionner.
- [ ] **Recette avant publication.** Tester une installation vierge à la racine et en sous-dossier, XAMPP/Windows et hébergements mutualisés, indisponibilité réseau, archives et signatures invalides, dépendances, sauvegarde/restauration, conservation des extensions lors d'une mise à jour du noyau et publication autonome d'un module ou d'un thème.
**Ordre de réalisation :** contrat et sécurité du catalogue → archives découplées → gestionnaires d'extensions → installeur universel → tests de bout en bout.

Le déploiement sur Univers Guitare suit son propre cycle. Aucune fusion dans `main`, publication ou intervention en production sans validation explicite.

## Capacité de charge

**Statut : clos pour l’instant** (décision de Marc du 23 décembre 2026 : aucun test de charge sur LWS, pour ne pas risquer le site ni l’hébergement). Une mesure locale a été faite le 6 décembre 2026 (`tools/load_test.php`, P3 1.3.1), sans aucune erreur. Ne publier aucun chiffre de « visites par jour supportées ». Un cache applicatif reste une piste facultative, à n’étudier que si un ralentissement réel est constaté.

## Statistiques 2.1.0 — provenance et robots (27 novembre 2026)

Demande de Marc issue du suivi d'Univers Guitare, utile à tout site P3. Statistiques réservées aux administrateurs (arbitrage du 27 novembre). [Cadrage et critères](docs/statistiques-2-1.md).

- [x] Lecteurs : tout robot reconnu exclu, y compris les IA consultant une page pour un utilisateur (Claude-User, ChatGPT-User, Perplexity-User).
- [x] Robots comptés à part par jour, type et page ; réglage pour arrêter ce comptage.
- [x] Provenance classée, utm_source, provenance par page d'entrée, export CSV détaillé.
- [x] Essai sur une copie locale puis installation sur Univers Guitare par Marc (27 novembre).
- Mesure de la charge ajoutée par le comptage des robots : écartée sur l’hébergement de production (décision de Marc du 23 décembre 2026) ; possible en local si un ralentissement est constaté.

## Archive regroupée pour tests locaux — 20 novembre 2026

P3 0.9.10 regroupe les branches des PR #52 à #56. Inclut le classement de Téléchargements en Administration, les fichiers sans catégorie et les liens courts. Le test de rendu des téléchargements est actualisé pour ces liens. La refonte complète du module demeure un chantier ultérieur à cadrer. Cette archive de test ne constitue pas une publication stable.

## Priorité actuelle — consolidation vers 1.0 (validée le 14 novembre 2026)

Cette séquence prime sur les anciens plans ci-dessous, conservés comme historique à réconcilier. Les versions indiquent des objectifs, non des dates ni des travaux déjà validés.

| Version | Objectif |
| --- | --- |
| 0.9.3 | Réduction de la dette technique |
| 0.9.4 | Audit de sécurité et permissions |
| 0.9.5 | Robustesse de l'installation, des mises à jour et de la restauration |
| 0.9.6 | Accessibilité et homogénéisation des interfaces |
| 0.9.7 | Performances et consommation des ressources |
| 0.9.8 | Consolidation et vérification de la documentation utilisateur et développeur |
| 0.9.9 | Validation par des bêta-testeurs indépendants |
| 1.0.0 | Première distribution publique stable après validation |

Marc prévoit des audits réguliers avec OpenCode et recherchera des bêta-testeurs. La documentation doit être tenue à jour dès chaque intervention ; la 0.9.8 est une étape de vérification globale, pas un report de cette obligation. Avant publication, traiter les défauts bloquants, vérifier les résultats des tests et documenter les limites connues. Aucun nouveau module sans nécessité démontrée et accord explicite. Voir AGENTS.md.

## Décisions et contrôle des consignes — 20 novembre 2026

La [revue des consignes](docs/consignes-p3.md) rapproche les décisions Drive, les échanges et le dépôt. Les travaux de consolidation ont repris sur instruction de Marc. Les tests utilisateur seront regroupés sur une version plus avancée. Les plateformes locales et hébergées sont des environnements de validation complémentaires d’un CMS universel.

- Installation et routage, correction du .htaccess incluse, préparés dans [#52](https://github.com/portix1/P3/pull/52). Validation CI réussie, sept tâches. Fusion et publication en attente.
- Approbation depuis une ancienne liste corrigée dans la candidate Articles 1.4.10, [#54](https://github.com/portix1/P3/pull/54), basée sur #52. Validation CI réussie, sept tâches. Essais utilisateur futurs sur un lot regroupé.
- Téléchargements et Affiliation doivent être accessibles depuis Administration. Le premier classement est préparé dans #53. Le second reste à corriger. Ces tâches sont distinctes de la refonte future de Téléchargements.
- Restauration signalée en erreur, hiérarchie de Configuration, recherche #47 (livrée en 0.9.9, issue fermée le 19 décembre 2026) et mises à jour de thèmes #50 conservent leur suivi avant arbitrage de la sortie 1.0.
- Préparer la documentation exhaustive module par module avec captures annotées, en décrivant les parcours validés et en relevant les scénarios restant à vérifier.
- MCP P3 pour administration et rédaction, piste à explorer. Version et périmètre à définir avant développement.
- Reprise de zéro du seul module Téléchargements, avec nouveau cadrage avant développement. Les fonctionnalités et contraintes de compatibilité précédemment proposées ne constituent pas une spécification validée.
- Installation mutualisée, piste à explorer de faible priorité, consignée dans Drive. Conserver l’installation autonome jusqu’à validation d’une architecture.
- Après stabilisation de 1.0, consolider le contrat d’extension vers 1.1.0. Les projets Partage social, FAQ, Galerie, Annuaire, Agenda et Newsletter gardent leurs cycles propres. Le plan MOD-00 à MOD-11 est dans le référentiel Drive et reste à spécifier et tester par lots.

## Aperçus de partage sur les réseaux sociaux

- [x] Générer les balises Open Graph dans le `<head>` des pages publiques. Alimenter `og:title` et `og:description` à partir du titre et de la description SEO, `og:url` à partir de l’URL canonique, `og:type` selon le type de page (`website` ou `article`), et `og:site_name` et `og:locale` à partir de la configuration du site.
- [x] Pour `og:image`, reprendre l’image principale de la page ou de l’article, puis l’image de partage par défaut configurable pour le site. Publier son URL HTTPS absolue, accessible sans connexion, ainsi que `og:image:alt`, `og:image:width` et `og:image:height` lorsque ces informations sont disponibles. Renseigner `og:video` et `og:audio` lorsqu’un média public est explicitement associé à la page pour le partage.
- [x] Pour X, générer `twitter:card` (`summary_large_image` avec une image adaptée, `summary` sinon), `twitter:title`, `twitter:description` et `twitter:image` à partir des mêmes données. Réutiliser les champs existants pour éviter une double saisie.
- [x] Vérifier l’aperçu sur Facebook, LinkedIn et X pour l’accueil et les articles avec et sans image principale. Contrôler l’image par défaut, l’accès public aux médias et l’absence de balises contradictoires entre le moteur et le thème. Vérifié par Marc le 7 décembre 2026 : les aperçus fonctionnent.

Réalisé et publié dans 1.3.2 puis 1.3.3 (7 décembre 2026 ; la 1.3.3 fait aussi apparaître les balises sur les thèmes déjà installés) avec Articles 1.6.0 : `og:video` et `og:audio` sont alimentés par le champ facultatif « Média de partage » de l'article ; compte X en réglage facultatif. La vérification sur Facebook, LinkedIn et X reste à faire par Marc après publication. Les essais sur LWS ne sont pas prévus pour l'instant.

## Configuration par module — réalisation du 20 novembre 2026

Demande validée et développement autorisé par Marc. La page Configuration et sa navigation latérale proposent une seule entrée par module. Les modules à plusieurs fonctions disposent d’une page-menu. Les fonctions du moteur sont réunies dans Configuration du site. [Cadrage et critères de validation](docs/configuration-par-module.md).

Accueil 1.1.1 présente Réglages, Composer et Résultats. La protection des contenus et les contributions de modules tiers bénéficient du même regroupement. Le fil d’Ariane permet le retour à la page-menu et les anciennes adresses restent utilisables. Tests de rôles, modules actifs et désactivés, actions directes, HTTP et navigateur prévus dans ce lot.

## Relecture — consolidation vers 1.0

- Articles 1.4.10 en préparation. Empreinte de la version affichée dans les actions de la liste. Comparaison du contenu, vérification des permissions et changement d’état dans une même transaction.
- Refus HTTP 409 d’une ancienne approbation ou d’un ancien retour pour correction après modification et nouvelle soumission. Les anciens formulaires sans empreinte doivent être rechargés.
- Tests de non-régression HTTP à la racine et en sous-dossier, y compris modification à date identique, formulaire incomplet ou altéré, validation actuelle et répétition d’une approbation. Test d’un verrou SQLite concurrent.
- Catalogue officiel Articles 1.4.9 conservé pendant les essais. Préparer la distribution 1.4.10 avant une publication stable.

## Installation et routage — consolidation vers 1.0

- Correction du `.htaccess` incluse dans la branche de la PR #52. Pages HTML dirigées vers `/index.php` à la racine et vers `index.php` en sous-dossier.
- Parcours HTTP automatisé sur une installation neuve à la racine et en sous-dossier profond, avec nom SQLite généré ou personnalisé. Vérifier ouverture du site, redirection d’accueil, connexion, refus anonyme et accès administrateur aux trois espaces.
- Routage Apache testé séparément à trois profondeurs, avec fichiers statiques, paramètres de recherche et adresses encodées.
- Windows, macOS, serveurs locaux et hébergements constituent des environnements de validation complémentaires. La validation Linux/PHP et Apache ne vaut pas validation exécutée sous IIS ou nginx.
- Fusion, archive finale et publication restent à effectuer après validation et accord.

## 0.9.9 — correctifs et bêta-test

- Rendu des articles Six Cordes UX Clair : respecter la justification enregistrée et supprimer la césure automatique. Intégrer la variante v018 0.1.13 avec les angles demandés.
- [x] [Recherche #47](https://github.com/portix1/P3/issues/47) (livrée en 0.9.9 ; issue fermée le 19 décembre 2026, sans récidive) : vérifier l’indexation sur une copie d’Univers Guitare et maintenir une recherche de compatibilité quand le fichier d’index est inutilisable. Les résultats restent affichés sur la page habituelle, avec diagnostic réservé à l’administration. Valider la récupération sur LWS.
- Statistiques 2.0.4 : intégrer les exclusions des visites d’audit et vérifier que les visites ordinaires restent comptées.
- Consigner les retours indépendants avant la première version stable 1.0.0. Si une autre version de correction s’impose, poursuivre avec 0.9.10.

## 0.9.8 — documentation

- Guides administrateur et rédacteur reliés au README. Installation, maintenance et bêta-test documentés. Les entrées embarquées ont été revues pour les parcours de mise à jour, de relecture et de diagnostic.

- Procédures de reprise hors back-office et de vérification publique de la signature détaillées. La publication distingue le titre GitHub du tag exact attendu par le moteur.

## 0.9.7 — performances et consommation des ressources

- Premier lot : une seule lecture de la liste ordonnée des modules lors du routage et du rendu. Aucun cache persistant.
- Comparaison HTTP sur une installation isolée pour quatre parcours, avec douze mesures par variante après échauffement. La seule suppression de la lecture SQLite produit des écarts inférieurs à 0,1 ms, à la précision affichée, sans gain de mémoire visible.
- Tableau de bord : lecture des manifestes sans analyse de tous les fichiers de thème pour calculer les mises à jour disponibles. Les contrôles d’intégrité restent dans l’inventaire et le gestionnaire de paquets.

- Comparaison des deux corrections sur la même installation isolée (CI 43687399373) : tableau de bord de 13,952 à 5,345 ms en médiane et de 1 034,1 à 939,2 Kio de pic PHP médian. Les pages publiques varient de moins de 0,03 ms. Mesures descriptives, avec douze requêtes par variante et sans généralisation à LWS. Rejouer avec `P3_MEASURE_RENDERING=1 php tools/smoke_test_home_http.php --browser`.

## 0.9.6 — accessibilité et homogénéisation

- Premier lot : navigation au clavier dans le formulaire d’article, accès aux aides avec lecteur d’écran, focus visible et contrôle à 320 px avec les droits du rédacteur et de l’administrateur.
- Chromium à 320 px : brouillon, demande de publication et publication directe vérifiés avec deux profils rédacteurs. Visibilité publique vérifiée en session anonyme.
- Navigation commune : le menu mobile place le focus dans le panneau à l’ouverture et Échap le rend au bouton. Vérification du tableau de bord et des trois espaces selon les droits.

- Diagnostics et thèmes : accès clavier aux zones de défilement des tableaux, avec un nom et un focus visible.

- Contrôles à 320 px sur la liste des comptes, la création et l’édition d’un compte, les modules et les mises à jour. Vérification au clavier du choix individuel de publication.

## 0.9.5 — installation, mises à jour et restauration

- Restauration sur installation isolée après interruption simulée : vérifier SQLite, médias, thème, clé publique, maintenance et règles HTTP racine. Les règles racine présentes sont préservées pendant la restauration.
- Un point de restauration à la base SQLite endommagée est refusé avant remplacement. Une restauration interrompue en cours d’écriture conserve la maintenance. La récupération passe par le panneau d’hébergement ou FTP lorsque le back-office répond 503. La reprise autonome depuis le navigateur reste à examiner.
- SQLite : migration transactionnelle vers le schéma 10, contrôle en lecture seule après migration et test à deux processus. Apache : essais distincts des règles racine et des protections locales. IIS, nginx et LWS requièrent leurs propres vérifications.

## 0.9.4 — sécurité et permissions

La 0.9.3 est publiée et déployée selon le mainteneur. Branche distincte `fix/0.9.4-security` ; aucune fusion ni publication avant autorisation.

- [x] Fournir la clé publique officielle dans la distribution initiale, contrôler son empreinte, préserver les clés configurées lors des mises à jour et restaurations. Code et tests ajoutés ; CI 43593007028 réussie (7 tâches) ; empreinte DER de la clé Drive recalculée et concordante. La clé privée reste hors dépôt.
- [ ] Auditer les contrôleurs et routes côté serveur selon les rôles visiteur, rédacteur et administrateur ; vérifier accès directs GET/POST et droits individuels de publication. Actualités : contrôles côté serveur et tests de routes interdites, publication forgée et liste des brouillons ajoutés. Articles : contrôles existants examinés ; reste des modules à inventorier.
- [ ] Vérifier CSRF, sessions, opérations structurelles et endpoints d’administration ; ajouter tests de refus pour chaque défaut reproduit. Jetons CSRF vides, mode strict de session, isolation du cache et statut 403 anonyme corrigés ; CI 43593521836 réussie (7 tâches). Contrôle des modules Menu, Accueil, Statistiques, Recherche, Téléchargements et Protection des contenus : accès administrateur constatés dans le code. Aperçus liés au compte et à la version des droits ; nettoyage lors des changements d’authentification, CI 43594016586 réussie. Restauration : persistance de la clé intégrée vérifiée dans le fichier local avant remplacement de l’application, préservation du verrou de mise à jour ; test de retour à une version sans clé validé par la CI 43594303706. Contrôle des versions unifié avec CoreUpdater ; interface distinguant erreur réseau et version à jour, tests validés (43594726137). Contact : exception historique pour l’accès rédacteur à la messagerie, conservée à ce stade ; les réglages et la purge sont refusés avant toute opération (CI 43595026216). Médiathèque : analyses globales et usages réservés aux administrateurs ; CI 43597818241 réussie, test explicite de la politique ajouté. Restauration et mise à jour : exclusion mutuelle par verrou commun, test de concurrence validé (43598210925, 7/7). Cache de vérification : entrées anciennes, expirées ou incohérentes refusées ; tests ajoutés.
- Audit OpenCode, suivi des constats 5 à 13. Les protections des répertoires privés sont validées par la CI Apache et incluses dans le ZIP. La vérification sur LWS reste à faire lors d’une intervention autorisée. Sessions, cookies par installation et rotation CSRF sont couverts par des tests. Le diagnostic signale les comptes MD5 et la protection de config.json. Le fichier existant passe en 0600 à sa prochaine écriture sur Unix. Le repli MD5 subsiste jusqu’à conversion ou réinitialisation des comptes concernés.
- CSP : chargements jsDelivr limités aux ressources KaTeX déclarées. Styles en ligne, polices et lecteurs vidéo conservés pour la compatibilité des thèmes et de l’éditeur. Migrations à chaque requête et protections HTTP racine à examiner en 0.9.5.
- Contact 1.1.2 : accès administrateur imposé même si un ancien manifeste demande un accès rédacteur. Le catalogue approuvé distribue Articles 1.4.9 et le thème Six Cordes UX Clair 0.1.7.
- Publication : version 0.9.4 préparée pour la signature locale. Vérifier le commit exact, l’archive et son empreinte. L’updater 0.9.3 exige une clé publique locale. Le test du téléchargement officiel de bout en bout dépend de la mise à disposition de la release signée.
- Les rapports OpenCode complets manquants restent à rapprocher des constats vérifiés.

## 0.9.3 — dette technique : suivi de l'audit OpenCode 0.9.2

Source : synthèse transmise par Marc le 14 novembre 2026 ; audit statique, sans exécution des tests PHP. Rapport complet AUDIT-P3-0.9.2.md non fourni à ce stade. Références auditées selon OpenCode : release v0.9.2 au commit b608a8e et main au commit 3c68ae6 (+18 commits). Vérifier l'état réel du dépôt avant intervention. Bilan initial : 5 fermés, 2 partiels (5, 13), 6 ouverts (6, 7, 9, 10, 11, 12), 1 acceptable. Récupérer les rapports complets pour qualifier les constats anciens sans les inventer.

- [x] N1 : inclure la protection var/private/.htaccess dans la distribution et les mises à jour ; vérifier le refus HTTP effectif des données privées. Fait : `var/private/.htaccess` figure dans `CoreUpdater::MANAGED_HTTP_FILES` (vérifié le 7 décembre 2026).
- [x] N2 : distinguer les protections HTTP gérées par P3 des réglages propres à l'hébergeur ; appliquer les correctifs de sécurité sans écraser les redirections ou réglages LWS ; sauvegarde, tests et rollback. Fait : seuls les fichiers de protection listés dans `MANAGED_HTTP_FILES` sont remplacés ; le routage racine et les réglages d'hébergeur ne sont jamais touchés (vérifié le 7 décembre 2026).
- [x] N3 : identifier distinctement code de développement et artefact publié ; vérifier tag, version, commit et provenance ; interdire la publication de deux contenus différents sous une même version. Fait : l'archive est construite par la CI, avec `SOURCE-COMMIT` et empreinte ; release signée et revérifiée à chaque version (procédure suivie de 1.1.0 à 1.3.3).
- [x] N4 : définir et implémenter une authentification indépendante des artefacts du cœur (signature avec clé de confiance ancrée, gestion des clés et procédure de rotation) ; valider les modalités avant activation. SHA-256 de même origine ne garantit pas l'authenticité. Fait depuis 0.9.4 : clé publique officielle dans la distribution, signature RSA vérifiée par `ReleaseSignature::verify()` contre le fichier `.sha256`.
- [x] N5 : régénérer l'empreinte du catalogue et vérifier automatiquement sa cohérence.
- [ ] N6 : réconcilier documentation, versions de modules, notes de version et état de publication ; exclure les documents préparatoires obsolètes de l'archive.
- [x] N7 : supprimer le workflow candidat 0.9.2 après vérification de son absence de dépendances.
- [x] N8 : ajouter un test de distribution des protections privées et des tests de mise à jour, refus HTTP et préservation des règles locales.

Priorité proposée : N1/N2/N3/N8 avant publication ; N4 avant de considérer la mise à jour automatique comme digne de confiance ; N5/N6/N7 dans la même consolidation. Ne pas fusionner ni publier sans accord. Audit statique : aucune preuve d'exploitation distante ni validation dynamique par OpenCode. Les constats anciens restent ouverts jusqu'à preuve de correction. La synthèse présente une incohérence de comptage des sévérités N1–N8 (table : quatre moyens et quatre faibles).

### Première intervention 0.9.3-dev

Code et tests proposés pour N1, N3, N5, N6, N7 et N8 ; N2 étendu aux six .htaccess gérés par P3 (database, sessions, tmp, var/sys, var/private, var/uploads/images) ; tests de conservation des règles racine et locales des modules. Aucun écrasement global des règles HTTP locales. N4 : vérificateur de signature, procédure de signature hors dépôt et arrêt de la publication automatique implémentés ; clé officielle créée hors dépôt le 14 novembre 2026, clé publique RSA 3072 bits vérifiée et archivée sur Drive ; signature de l’archive définitive et validation de bout en bout restent ouvertes. Protection privée et clé locale préservées par la restauration ; test Apache isolé ajouté. La vérification HTTP sur LWS reste ouverte. La première migration depuis un updater antérieur doit installer manuellement la protection privée si elle manque. Première passe validée par la CI (run 43581882348, PHP 8.2–8.5 et Chromium). Deuxième passe CI réussie (run 43582976427, signature, restauration, Apache, PHP et Chromium). Troisième passe CI réussie (43583479742) : six protections Apache, exclusion du staging, matrice PHP, navigateur et archive. VERSION passe à 0.9.3 pour valider l’archive définitive non publiée ; signature, essai sur copie et autorisation de fusion restent requis. Les cases cochées correspondent aux travaux implémentés et déjà couverts par les deux premières passes ; la validation finale demeure distincte. Aucun déploiement confirmé.


## Première distribution autonome

Le paquet de base comprend le moteur, les composants indispensables et un thème neutre par défaut. Il doit permettre d’installer P3 sur un serveur vierge.

### Acquis

- [x] Suite automatisée validée sur PHP 8.2, 8.3 et 8.4.
- [x] Premier essai d’installation neuve. Il a révélé deux points corrigés depuis.
- [x] Titre P3 proposé par l’installateur ([PR nº 2](https://github.com/portix1/P3/pull/2)).
- [x] Nom SQLite saisi ou généré à l’installation. P3 conserve le chemin historique pour les sites existants ([PR nº 4](https://github.com/portix1/P3/pull/4)).

- [x] Archive candidate 0.8.1 assemblée depuis `a9376da` et validée après extraction sous PHP 8.4.
- [x] Installation de l’archive candidate confirmée sur le serveur de test.
- [x] Restauration testée sur une copie de l’archive avec un nom SQLite personnalisé. Articles, identifiants, URL, compte et configuration ont été comparés avant et après.

- [x] Mise à jour de 0.8.01-rc1 vers 0.8.1 sur une installation de test sous PHP 8.4. Sauvegarde préalable, conservation des articles, comptes, slugs et réglages, maintien du fichier SQLite historique et intégrité SQLite contrôlés.

### Ordre des prochains travaux

1. **Préparer une archive candidate.** Définir les composants livrés et vérifier les ressources et leurs licences. Contrôler que l’archive ne contient ni base, ni configuration privée, ni médias d’une installation.
2. **Tester l’installation depuis cette archive.** Sur un serveur vierge, vérifier les prérequis, les permissions, le formulaire et les deux modes de nommage SQLite. Se connecter comme administrateur, publier un article et ouvrir sa page publique. Vérifier les guides fournis au fil de cet essai.
3. **Tester une mise à jour sur une copie existante.** Vérifier la conservation des contenus, comptes, réglages et URL. Tester la sauvegarde et la restauration, y compris avec un nom SQLite personnalisé.
4. **Préparer la publication.** Vérifier que l’archive testée correspond au code validé et consigner les conditions d’installation et de mise à jour.

## Distribution des extensions

Après validation du paquet de base :

1. Préparer le catalogue des versions et les archives vérifiées du moteur, des modules et des thèmes.
2. Préparer le lanceur PHP qui permet de choisir les composants et de les installer.
3. Ajouter la détection et l’installation des mises à jour depuis l’administration.

Le déploiement sur Univers Guitare suit son propre cycle.

## Réorganisation UX du back-office

- [x] Inventaire des fonctions par module et classement commun au menu et au tableau de bord.
- [x] Trois espaces Rédaction, Administration et Configuration, avec icônes et droits existants.
- [x] Pages séparées pour identité, apparence, référencement et messagerie.
- [x] Réglages des modules actifs accessibles dans Configuration.
- [x] Installation directe des thèmes après validation sans conflit.
- [x] Parcours HTTP vérifiés sous PHP 8.2 et 8.4 sur une installation de test.
- [x] Retours visuels sur le serveur de test de Marc. Caduc (étape 0.9.x dépassée, nombreuses versions publiées depuis).

L’inventaire et la procédure de test figurent dans [UX-BACK-OFFICE.md](UX-BACK-OFFICE.md).

## Back-office — règle validée le 4 novembre 2026

L’organisation en trois pages Rédaction, Administration et Configuration est obligatoire pour les modules et plugins à venir. Voir AGENTS.md et UX-BACK-OFFICE.md.

- [x] Tableau de bord limité à l’état du site et aux trois accès.
- [x] Menu limité à l’espace courant, couleurs bleu, orange et violet.
- [x] Thème actif affiché et liens de mise à jour conditionnels.
- [x] Actualités réintégré malgré son contrôleur fourni par le moteur.
- [x] Contrôle de toutes les entrées administrables livré avec la validation automatisée.
- [x] Retour visuel de Marc sur la nouvelle archive. Caduc (idem).

## Accueil — priorité P1, conception validée le 8 novembre 2026

- [x] Maquette à compositions variées, images par article ou zone de catégorie, nombre variable de catégories.
- [x] Première implémentation du module, tirage pondéré, cache commun, mesures facultatives de visibilité et de clic.
- [x] Validation visuelle du module intégré par Marc avant production. Fait : l'accueil est en production (refonte Composer l'accueil en 1.2.0).
- [x] Ajustement des poids : hors périmètre de P3 (décision de Marc, 7 décembre 2026) ; relève du projet Univers Guitare, qui exploite ses propres données de clics.

Voir `var/modules/home/README.md` pour les limites et les réglages. L’ajout d’images dans les fiches Affiliation reste séparé.

## Distribution modulaire — correction du découpage

Le socle 0.8.4 apporte des déclarations génériques de navigation, d’actions publiques sans session anonyme et de version minimale. Il ne connaît pas le module Accueil. Accueil 1.0.1 est distribué séparément sous forme d’un ZIP installable : styles, écrans, tirage, mesures et migration de ses anciennes tables sont contenus dans le module. La 0.8.3-rc4 doit recevoir le socle compatible une seule fois. L’archive complète de test 2713cd56 est remplacée pour les nouveaux essais par cette séparation.

## Migration production — 8 novembre 2026

Cible demandée : 0.8.4-rc4 depuis 0.8.01-beta1-preview5. Archive réelle reçue (223 articles). Reprendre impérativement les correctifs canoniques absents de la branche de développement ; préserver configuration, base et thèmes de production. Livrer une mise à niveau complète, sans installation neuve ni changement automatique de la cible d’accueil.

## Accueil 1.0.3 — disposition demandée

Zones sur deux ou trois colonnes selon la largeur disponible sur ordinateur, une seule sur mobile. Texte libre en pleine largeur ; ordre et compositions préservés. Aucun titre général au-dessus des zones. Mise à jour autonome du module, sans modification du moteur ou du thème.

## Accueil 1.0.4 — miniatures et habillage

Images compactes hautes de trois lignes de texte, alignées à gauche avec habillage réel puis retour du texte sur toute la largeur. Miniatures WebP 256 px maximum sans modifier les originaux. Format commun sur ordinateur/mobile, images d’articles/catégories et texte libre.

## Accueil 1.0.5 — miniatures refusées en production

Corriger les noms des miniatures pour respecter la liste autorisée du .htaccess des images : 32 caractères hexadécimaux et extension WebP. Ne pas assouplir les protections Apache. Régénération automatique à la consultation, sans modifier les originaux.

## Accueil 1.0.6 — hauteur prioritaire des miniatures

Corriger la boîte carrée : image haute de trois lignes de texte avec largeur automatique selon ses proportions, sans limite à 35 % de la colonne. Habillage à gauche conservé. Vérifier portrait, paysage et carré.

## Prochains travaux — décisions du 8 novembre 2026

### Demandes validées, à développer

- [x] **Bloc « Derniers articles »** : proposer les trois publications les plus récentes, titre, court extrait et miniature facultative. Ordre chronologique de publication, sans tirage aléatoire, sans inclure les brouillons ou publications futures. Aucun texte d’annonce à rédiger et aucune dépendance au module Actualités. Conserver les autres sélections semi-aléatoires ; masquer le bloc s’il ne contient rien de publiable.
- [x] **Séparation des trois espaces et des rôles (12 novembre 2026)** : Rédaction ne donne accès qu’au contenu éditorial ; Administration regroupe les opérations courantes (menus principal et de bas de page) ; Configuration les interventions rares qui définissent le site (composition de l’accueil, thèmes, modules, diagnostics). Les rédacteurs ne peuvent modifier la structure du site. Les correctifs #17 et #18 sont intégrés à main et livrés. Les tests PHP 8.2 à 8.5, HTTP et Chromium ont réussi. Marc confirme le 12 novembre la résolution du blocage de déploiement et le regroupement dans Configuration.
- [x] **Sélecteur visuel de médiathèque** : bouton de choix avec miniatures, recherche et aperçu pour les images associées aux zones ; réutiliser le média sans duplication. Livré dans Accueil 1.1.0, avec réutilisation des médias existants.

### Évolutions de l’accueil retenues le 12 novembre 2026

- [x] **Hiérarchie visuelle de l’accueil** : moins de blocs identiques ; alterner article développé, groupes de liens et zones plus larges, dans une composition stable inspirée du principe de découverte de Wikipédia. Conserver le tirage semi-aléatoire que Marc juge utile.
- [x] **Aperçu avant publication de la composition** : vérifier les zones et leur rendu ordinateur/mobile avant de modifier la page publique. Ne pas confondre consultation de l’accueil actuel et prévisualisation de changements non publiés.
- [x] **Ordre des zones par glisser-déposer**, avec commandes clavier équivalentes, pour éviter de saisir manuellement des numéros.
- [x] **Explications des zones vides dans la gestion** : distinguer zone désactivée, catégorie sans contenu publiable et module source désactivé ; conserver une page publique sans blocs vides ni messages techniques.
- [x] **Évaluation de la circulation depuis l’accueil** (hors périmètre de P3 depuis le 7 décembre 2026 : projet Univers Guitare ; P3 fournit seulement le rapport d’expositions et de clics) : utiliser le rapport d’expositions et de clics existant avant de modifier la pondération. Prévoir un volume de données suffisant ; ne pas changer le tirage sur quelques clics seulement. Ce point rejoint la phase d’ajustement déjà prévue.

Statut : séparation des espaces et fonctions de composition Accueil 1.1.0 livrées. L’évaluation des mesures et l’ajustement de la pondération relèvent du projet Univers Guitare (décision de Marc, 7 décembre 2026). Ne pas ajouter de « méta-news » pour alimenter artificiellement l’accueil.

## Regroupement dans Configuration — validation du 12 novembre 2026

- [x] Gestion des modules, Diagnostics et Protection des contenus (si active) regroupés dans Configuration par le [correctif #18](https://github.com/portix1/P3/pull/18), livré dans le patch Back-office 3.
- [x] Gestion des modules accessible par `Admin-config-modules.html`, avec compatibilité de `Admin-modmgr.html`.
- [x] Résolution confirmée par Marc sur Univers Guitare le 12 novembre 2026. Une ancienne file d’attente FileZilla réenvoyait les fichiers locaux et écrasait les fichiers corrigés. Aucun patch supplémentaire n’est nécessaire pour cet incident.

Avant tout nouvel envoi FTP, supprimer les anciens transferts en attente et vérifier que la copie locale contient les correctifs courants. La fermeture de FileZilla ne vaut pas confirmation de suppression de sa file. Cette validation concerne le regroupement dans Configuration, pas une recette exhaustive de tous les écrans du back-office.

## Accueil 1.1.0 — livraison du 12 novembre 2026

Marc demande de terminer les travaux d’accueil, y compris les propositions de composition, d’aperçu, de réorganisation des zones et d’explication des zones vides. Accueil 1.1.0 regroupe ces fonctions, les derniers articles et le sélecteur visuel de médiathèque. La validation automatisée et la livraison sont suivies dans la [proposition #19](https://github.com/portix1/P3/pull/19). L’aperçu utilise les styles du module sans l’habillage du thème. La validation visuelle sur le site de Marc reste à effectuer après import du ZIP. La pondération reste inchangée tant qu’aucune analyse des mesures réelles ne justifie un ajustement.

Marc confirme également que les en-têtes de tableaux illisibles sont corrigés. Ce point est clôturé.

## Administration : gestion des articles — 20 novembre 2026

Administration et son menu latéral présentent une entrée « Gestion des articles ». Elle ouvre une page-menu donnant accès aux catégories, aux séries et à l’ordre des articles. Les adresses et les fonctions existantes sont conservées. Le fil d’Ariane permet de revenir à cette page-menu et son entrée reste sélectionnée dans chaque fonction. Le regroupement partage le mécanisme de Configuration ; une fonction unique reste directe. Les permissions administrateur restent contrôlées côté serveur. Aucun changement de données ni de version propre au module Articles : ce parcours est fourni par le moteur candidat 0.9.10.
