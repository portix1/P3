# Règles de développement de P3

## Lecture préalable et décisions en vigueur

Avant toute modification, lire [docs/consignes-p3.md](docs/consignes-p3.md), ROADMAP.md et les contrats concernés, puis consulter l’index et les documents 03, 04 et 05 du référentiel Drive lorsqu’ils sont accessibles. Le document consolidé contient leurs liens. Signaler une source inaccessible ou une contradiction. La dernière décision explicite de Marc prévaut sur un tableau ou une note historique.

Pour une nouvelle fonctionnalité, appliquer la méthode convenue inspirée de Spec Kit. Intention, cadrage, options et brainstorming avec Marc, arbitrages, spécification courte, plan technique, implémentation, validation et gel. Une idée après gel ouvre un nouveau cadrage. Une demande d’étude ou d’ajout à la roadmap reste à ce stade. Pour une correction autorisée, reproduire le défaut et traiter sa cause dans le périmètre convenu, sans redemander l’accord à chaque étape autorisée.

P3 est universel. LWS, Windows, macOS, les serveurs locaux et les environnements automatisés sont des plateformes de validation. Séparer les mécanismes génériques des particularités observées et indiquer les environnements effectivement testés. Les règles d’Univers Guitare ou de Six Cordes ne deviennent pas des valeurs imposées aux autres sites.

P3 1.0.0 est publiée depuis le 20 novembre 2026. Les priorités en cours figurent en tête de ROADMAP.md. Préserver le cadrage ultérieur de la réécriture du seul module Téléchargements et des autres pistes inscrites à la roadmap.

## Organisation obligatoire du back-office

Cette organisation s’applique à toute création ou modification du moteur, d’un module ou d’un plugin. Une évolution ne doit pas réintroduire un écran mélangé ou une navigation indépendante.

- L’écran d’accueil de l’administration demande « Que voulez-vous faire ? » et propose des tâches formulées en verbes (« Écrire un article », « Changer l’accueil », « Inviter quelqu’un »), filtrées selon le rôle. Les tâches les plus courantes passent en premier.
- Les trois espaces restent l’organisation de fond : Rédaction (bleu) regroupe uniquement les fonctions éditoriales, et le rôle Rédacteur n’y voit que les contenus autorisés ; Administration (orange) regroupe la gestion courante du site, dont les personnes et leurs rôles, la composition de l’accueil et ses résultats ; Configuration (violet) regroupe les interventions rares qui définissent le site : réglages du tirage de l’accueil, menus, identité, thèmes, modules, santé du site et réglages techniques. Administration et Configuration sont réservées aux administrateurs. On accède aux espaces par le menu, mais ils ne sont plus la porte d’entrée.
- Les thèmes, leur choix et leur installation appartiennent à Configuration.
- Le menu latéral est limité à l’espace ouvert. Les trois accès d’espace restent disponibles selon les droits.
- Chaque entrée possède un libellé et une icône. La couleur accompagne les libellés, elle ne les remplace pas.
- L’état détaillé du moteur, des modules, du thème et des mises à jour est dans « Santé du site », consultable librement (ses actions demandent le mot de passe). L’accueil de l’administrateur garde une bande « État du site » (P3, fonctions, thème : à jour, mise à jour disponible ou vérification impossible), décision de Marc du 11 décembre 2026 ; l’encart « À faire » ne signale que ce qui demande une action. Les cartes d’état utilisent une présentation commune ; un lien de mise à jour apparaît uniquement lorsqu’une version plus récente existe. Une erreur de vérification ne doit jamais être assimilée à une absence de mise à jour.
- Une fonction se classe selon ce qu’elle fait, pas selon le module qui la fournit : les fonctions d’un même module peuvent appartenir à des espaces différents. Un module déclare ses tâches et ses panneaux de réglages ; il ne crée pas sa propre navigation.
- Consulter la Configuration est libre ; tout envoi protégé vers une de ses pages (ou une action sensible de l'Administration) est **mis en file** (P3 1.5.1, `PortixSecurity::requireConfirmation()` → `Portix\Configuration\PendingTasks`), sans effet sur le site ; un bandeau rouge « N tâches en attente de validation (récapitulatif) » mène à `Admin-config-pending.html`, où l'administrateur supprime des tâches puis les valide ensemble avec son mot de passe (une seule fois). Seules les vérifications sans effet (mises à jour, contrôle de santé) restent immédiates. Le mode intervention n'existe plus depuis la 1.5.0. Les réglages sont décrits une seule fois (`src/Configuration/`, `<SettingsPanels>` du `desc.xml` d’un module) : la page et l’écran d’assistant en sont tirés.
- Les textes s’adressent à tous les publics (règle de vocabulaire) et nomment l’action concrète.
- Les contributions sont centralisées dans src/Navigation/AdminNavigation.php et réutilisées par les pages d’espace et le menu. Un contrôleur fourni par le moteur, comme Actualités, doit rester visible même sans config.php dans son module.
- Le rôle Rédacteur ne peut jamais modifier la structure du site : menus, accueil, catégories et arborescence, séries et ordre, modules ou thèmes. Les contrôles de rôle et de formulaire doivent interdire les opérations structurelles côté serveur, y compris par URL directe, POST ou API.

## Vérification et documentation

Toute modification de navigation doit vérifier administrateur, rédacteur et visiteur, module actif et désactivé, ainsi que les refus d’accès direct GET/POST/API aux opérations structurelles pour le rédacteur. Exécuter tools/smoke_test_admin_navigation.php et les tests touchés.

Actualiser UX-BACK-OFFICE.md et la documentation fonctionnelle concernée dans src/Installation/default-content.json lorsqu’un parcours change. Pour que les sites existants reçoivent ces guides, relancer `python3 tools/build_default_content_history.py` après la publication précédente et ajouter une étape de migration appelant `DefaultContentRefresher` (seuls les guides restés tels que livrés sont remplacés). Le guide de développement des modules doit conserver ces règles pour les nouveaux composants. Les guides du développeur s’écrivent dans `sites/vitrine/manuel.md`, puis `python3 sites/vitrine/build.py --moteur` les recopie dans le contenu livré.

Le code fait référence sur GitHub. Les décisions et l’état d’avancement sont reportés dans le référentiel Google Drive lorsque cet accès est disponible. Distinguer décision validée, code testé et validation visuelle par Marc.

## Publication des articles selon le rédacteur

L’administrateur fixe individuellement le niveau de confiance de chaque rédacteur. Deux options sont présentées en français : « Relecture obligatoire » (par défaut) et « Publication directe ». La seconde active ensemble les permissions internes `publish` et `edit_published`, afin que le rédacteur puisse aussi corriger un article qu’il a publié. La première les désactive ensemble.

Les états possibles d’un article sont brouillon (`draft`), en attente de relecture (`pending`) et publié (`published`). Un rédacteur sans permission de publication ne peut demander la relecture que pour un article qu’il est autorisé à modifier. L’administrateur peut approuver et publier, ou renvoyer en brouillon avec une explication. Modifier un article en attente le replace en brouillon ; il faut soumettre à nouveau. Les permissions sont impérativement vérifiées côté serveur pour chaque transition, y compris si l’utilisateur modifie les valeurs envoyées par son navigateur. Les images et les articles existants ne sont pas modifiés automatiquement par cette évolution.

Une fonctionnalité destinée au rédacteur ne doit pas exiger qu’il comprenne les termes PHP, SEO, slug ou droits binaires. Les messages doivent nommer l’action concrète (« Enregistrer le brouillon », « Demander la publication », « Accepter et publier »), sans jargon inexpliqué.

Ce travail est soumis à un accord explicite de Marc avant toute fusion dans `main` et avant une mise à jour de production. Les branches de test ne sont pas des versions publiées.

## Discipline de développement — consolidation vers 1.0

- Avant toute intervention, consulter ROADMAP.md, les décisions existantes, les contrats entre composants et le code concerné. Vérifier la branche et la version réellement déployée ; ne pas supposer leur identité.
- Identifier la cause des défauts, préférer une correction localisée et réutiliser les composants existants. Éviter les doublons, contournements permanents et refontes hors périmètre. Retirer le code devenu inutile après vérification des compatibilités et migrations.
- Toute évolution de la base (colonne ou table ajoutée au moteur ou au `desc.csv` d'un module livré) doit atteindre les sites existants, pas seulement les installations neuves : prévoir la migration correspondante et un test qui part d'une base ancienne (au minimum la version publiée précédente) puis vérifie l'écriture réelle dans la nouvelle colonne. Un `desc.csv` n'est appliqué qu'à l'installation du module (défaut `content_updated_at`, corrigé en 1.1.1).
- Chaque changement fonctionnel ou technique doit inclure, dans la même intervention, les tests pertinents, la mise à jour de la documentation utilisateur et développeur concernée, des notes de version et de la feuille de route si leur état change. Si une documentation n'est pas affectée, le signaler. Aucun travail ne peut être déclaré terminé si ces éléments restent à faire.
- Depuis la 1.6.0, tout changement d'un module ou d'un thème publié à part augmente son numéro de version ; une archive publiée n'est jamais remplacée ([distribution/README.md](distribution/README.md)).
- Ajouter un test de non-régression pour chaque défaut reproductible. Vérifier les impacts sur le moteur, les modules, les thèmes, les permissions, les installations existantes et la distribution selon le périmètre. Consigner les tests exécutés, leurs résultats et les limites de validation.
- GitHub est la référence du code et des règles ; synchroniser les documents de suivi sur Drive lorsque possible. Les décisions validées, les travaux en cours, les tests automatisés et les confirmations en production doivent rester distincts. Les audits OpenCode et les retours des bêta-testeurs alimentent une liste de défauts priorisés, sans déclencher de modifications concurrentes non coordonnées.
- Jusqu'à 1.0, privilégier la consolidation. Pas de nouveau module sauf nécessité démontrée et accord explicite. Ne pas fusionner dans main ni publier ou déployer sans autorisation explicite.
- En cas de contexte incomplet, consulter le dépôt et signaler les contradictions ; ne pas inventer d'état, de résultats de tests ni de décisions. Les règles doivent s'appliquer quel que soit l'assistant chargé du travail.

## Menus regroupés par tâche — 11 décembre 2026 (remplace le regroupement par module du 20 novembre)

Décision de Marc du 11 décembre 2026 (P3 1.4.3, lot 2) : Administration et Configuration sont rangées par **groupes de tâche** aux libellés en verbes, déclarés une seule fois dans `AdminNavigation::taskCatalog()` et `AdminNavigation::GROUPS`. Administration : Les personnes, Organiser les articles, Suivre le site, Proposer des produits et des fichiers (et, directement, Lire les messages). Depuis la 1.5.0, composer l’accueil est dans Configuration › Présenter le site, les modules sont dans Régler les services, et les messages non lus sont annoncés par une pastille et dans « À faire ». Configuration : Régler le site, Présenter le site, Régler les services, Protéger les contenus, Entretenir le site. Un groupe de plus d’une fonction ouvre une page-menu (`Admin-<espace>-<groupe>.html`, lecture seule) ; une fonction seule reste directe. Les adresses des fonctions ne changent pas, le fil d’Ariane relie chaque fonction à son groupe et l’entrée reste sélectionnée. Une fonction d’un module tiers absente de la table garde son libellé et son regroupement par module (`Admin-<espace>-module-<préfixe>.html`). Une nouvelle fonction d’un module livré doit être ajoutée à la table, avec son groupe et son libellé en verbe. L’accueil « Que voulez-vous faire ? » tire ses tâches de `AdminNavigation::tasks()` : une tâche n’apparaît que si sa fonction figure dans l’inventaire de la personne. Les accès administrateur restent contrôlés côté serveur.

## Administration : gestion des articles — 20 novembre 2026

Administration et son menu latéral présentent une entrée « Organiser les articles » (« Gestion des articles » avant 1.4.3). Elle ouvre une page-menu donnant accès aux catégories, aux séries et à l’ordre des articles. Les adresses et les fonctions existantes sont conservées. Le fil d’Ariane permet de revenir à cette page-menu et son entrée reste sélectionnée dans chaque fonction. Le regroupement partage le mécanisme de Configuration ; une fonction unique reste directe. Les permissions administrateur restent contrôlées côté serveur. Aucun changement de données ni de version propre au module Articles : ce parcours est fourni par le moteur candidat 0.9.10.

## Vocabulaire de l'interface et de la documentation (règle demandée par Marc le 8 décembre 2026)

P3 s'adresse à tous les publics : blogueur, club sportif, commerce, entreprise, artisan, cabinet, association. Les textes ne doivent présumer d'aucun d'entre eux. N'écrire ni « association » ni « bénévole » pour désigner le public ou les personnes qui tiennent le site : employer « votre site », « votre organisation » quand un mot est nécessaire, « les personnes qui s'occupent du site », ou le rôle (« rédacteur », « administrateur »). Le menu « Les personnes » est le modèle à suivre. Dans les textes d'aide, varier les exemples (un atelier, un cabinet, un blog) plutôt que d'en privilégier un seul.
