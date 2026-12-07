# Contrat d'extension — premier lot (P3 1.1.0 et Partage social 1.0.0)

Spécification courte du 29 novembre 2026. Cadrage proposé par Claude et validé par Marc le même jour (« 1 ok, 2 ok, 3 ok, 4 ok »). Origine : orientation 1.1.0 du 16 novembre 2026 (journal 05 du référentiel Drive, chantiers MOD-00 à MOD-11) et fiche 07 « Projet de module Partage social ».

## Intention

Permettre d'installer, de mettre à jour et de retirer un module sans modifier le moteur, et de faire cohabiter plusieurs modules sur une même page sans qu'ils s'écrasent. Le premier lot pose les fondations et les éprouve avec un module réel et simple, Partage social.

## Un contrat qui évolue

Le contrat est versionné (`ModuleManifest::EXTENSION_CONTRACT`, aujourd'hui `1`). Il n'est pas figé : chaque lot le complète, et les retours d'usage peuvent le corriger.

- Un ajout qui ne casse rien (nouvel emplacement, nouvelle déclaration facultative) complète la version en cours.
- Un changement incompatible passe par une nouvelle version du contrat, annoncée dans les notes de version, avec une période où l'ancienne reste acceptée et un message clair pour les modules concernés.
- Les modules existants (Articles, Accueil, Statistiques, Affiliation, Contact, Téléchargements, Menu, recherche) doivent continuer de fonctionner sans modification à chaque étape.

## Périmètre du premier lot

### MOD-00 — Règle écrite et vérifiée

- Un guide du contrat : ce qu'un module déclare (manifeste, routes, menus, espaces du back-office, schéma, langues), ce qu'il peut faire, ce qu'il ne doit pas faire (modifier les fichiers du moteur, écrire dans les tables d'un autre module, imprimer du HTML hors des emplacements prévus).
- Un contrôle automatique de conformité, exécuté par les tests et à l'installation d'un paquet, avec des messages compréhensibles.
- Un module d'exemple minimal, installable, servant de modèle et de test.

### MOD-01 — Emplacements partagés

- Constat : `Template::setSlot()` associe un seul gabarit à chaque emplacement ; le dernier module qui l'utilise remplace les autres. Affiliation occupe ainsi tout l'emplacement `after_main` sous les articles. Les plugins s'exécutent avant le module de la page, donc avant que le contenu et ses métadonnées soient prêts.
- Cible : plusieurs contributions par emplacement, chacune avec un ordre, rendues l'une après l'autre ; une phase d'exécution après la préparation du contenu, pour qu'un module sache quel article est affiché. Emplacements visés : `before_main`, `after_main`, `sidebar`, `head` (balises sûres seulement) et `footer`, selon ce que le thème propose.
- `setSlot()` reste disponible et garde son comportement pour la compatibilité.
- Thèmes : seuls 5 des 15 thèmes fournis contiennent `after_main` (famille Six Cordes et Univers Guitare). Le plan technique doit choisir entre ajouter les emplacements aux 10 autres thèmes (nouvelles versions) et un repli du moteur quand un thème ne les propose pas.
- Aucune contribution ne doit faire apparaître un brouillon, un aperçu ou un contenu privé sur une page publique.

### MOD-09 — Cycle de vie complet

- Tout module, pas seulement les plugins, peut être installé, mis à jour, désactivé, réactivé et désinstallé.
- Les données et réglages sont conservés par défaut. Leur suppression est une action distincte, confirmée explicitement, qui ne touche que les tables appartenant au module.
- Un module désactivé ne charge rien et ne contribue plus à aucune page, à la recherche, au plan du site ni aux exports.
- Les modules protégés par le moteur (fichier `AUTH`) restent non désinstallables.

### Partage social 1.0.0

Selon la fiche 07, sans les statistiques de partage (lot ultérieur) :

- boutons Facebook, LinkedIn, X, Bluesky, Mastodon (instance au choix), WhatsApp, Telegram, courriel, copie du lien et partage natif du téléphone, chacun activable ;
- emplacements avant le contenu, après le contenu ou en colonne selon le thème ; trois présentations ; ordre réglable ;
- tous les réglages dans Configuration ; activation par type de contenu ;
- aucun cookie, aucun script ni police externes, aucun appel à une plateforme avant le clic, aucune clé ni inscription ; l'adresse partagée est l'URL canonique publique, sans paramètre de suivi ;
- les métadonnées Open Graph restent l'affaire du moteur, qui les produit déjà. Depuis 1.3.2, les balises complémentaires (langue, image, dates, compte X, média) sont réunies dans la variable de thème `meta_social_extra` ; un thème l'affiche avec `{% if meta_has_social_extra == "1" %}{{ meta_social_extra }}{% endif %}` après `twitter:image`, sans dupliquer ces balises.

Partage social est livré comme module indépendant, avec sa propre version.

## Hors périmètre de ce lot

Recherche extensible (MOD-02), blocs d'accueil (MOD-03), droits éditoriaux génériques (MOD-04), contributions SEO structurées dont FAQPage (MOD-05), migrations versionnées (MOD-06), messagerie (MOD-07), insertion dans l'éditeur (MOD-08), réponses HTTP spécifiques (MOD-10), références médias (MOD-11). Ils viendront par lots avec FAQ, Galerie, Annuaire et Agenda ; Newsletter plus tard, à part.

## Décisions associées du 29 novembre 2026

- Téléchargements 2.0 (proposition #62) attend la fin de ce lot, puis sera construit sur le contrat.
- Comptes à l'ancien format de mot de passe (MD5) : ils sont convertis à la connexion suivante ; les Diagnostics les listent, et l'administrateur réinitialise à la main ceux qui ne se reconnectent pas. Pas de réinitialisation forcée générale.
- Catalogue autonome : Articles en est retiré ; il est livré avec le moteur jusqu'à la distribution découplée.

## Contraintes permanentes

PHP 8.2 ou plus, SQLite, hébergement mutualisé, aucune dépendance ni service externe obligatoire, ni processus permanent ni CRON, faible empreinte. Organisation du back-office en trois espaces respectée ; aucun accès du rédacteur à la structure du site.

## Critères de validation

- Modules existants inchangés et fonctionnels ; Affiliation et Partage social affichés ensemble sous un article, dans l'ordre réglé.
- Module d'exemple et Partage social installés, mis à jour, désactivés, réactivés et désinstallés depuis un ZIP, sans modifier le moteur ; données conservées puis purgées sur confirmation.
- Contrôle de conformité : un module valide passe, des modules volontairement fautifs sont refusés avec un message clair.
- Aucune fuite de contenu non publié via les contributions ; aucune requête externe avant action du visiteur.
- Tests PHP 8.2 à 8.5, Apache, navigateur (320 px, clavier), installation vierge et mise à jour depuis 1.0.1, thèmes de référence.
- Essai par Marc sur sa copie locale, puis sur Univers Guitare avec son accord.

## Suite

Plan technique (fichiers touchés, ordre des étapes, choix pour les thèmes sans emplacement), présenté à Marc avant l'implémentation. Fusion, publication et installation en production selon la procédure habituelle.

## Mise en œuvre dans la 1.0.3 (candidate)

- MOD-01 : `Template::addSlot()` (plusieurs fichiers par emplacement), `Template::get()`, champ de manifeste `PublicPageHook` et `Application::runPublicPageHooks()`, appelé après les métadonnées et jamais dans l'administration. Le crochet reçoit `$template`, `$pageMetadata`, `$translator`, `$database`, `$route`, `$argument`, `$user`, `$request`, `$moduleDirectory` ; une exception est journalisée sans empêcher l'affichage.
- Emplacements ajoutés : `heading_actions` (en-tête, à côté du titre), `content_before` et `content_after` dans Articles 1.5.1 et Actualités 1.0.2. Les emplacements `before_main`, `sidebar`, `head` et `footer` et le choix pour les thèmes sans `after_main` restent à faire.
- Partage social 1.0.0 : bouton à côté du titre (par défaut), avant et/ou après le contenu ; l'emplacement « en colonne » prévu à la spécification n'est pas encore réalisé. MOD-00 (contrôle de conformité, module d'exemple) et MOD-09 (cycle de vie complet) ne font pas partie de cette étape.
