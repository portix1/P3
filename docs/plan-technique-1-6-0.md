# P3 1.6.0 : distribution découplée

Cadrage fait avec Opus le 23 décembre 2026 ([document](https://claude.ai/artifact/11KBsNd5thYUSWWhzSuwuo)). Marc a choisi **A pour les sept questions**. Ce plan sert de consigne pour le code (Sonnet), sur la branche `feature/1.6.0`. Une seule validation, une fusion et une publication à la fin. L'installeur autonome et les packs de langues ont leurs propres cadrages.

## 1. Ce qui est décidé

| Choix de Marc | Règle |
| --- | --- |
| 1A | Socle de neuf modules : Compte et connexion, Articles, Actualités, Médiathèque, Menu, Pied de page, Accueil, Recherche, Protection des contenus. Facultatifs : Affiliation, Contact, Téléchargements, Statistiques, Partage social |
| 2A | L'archive complète reste celle des sites neufs jusqu'à l'installeur ; la mise à jour d'un site n'en prend que le moteur et le socle |
| 3A | Une seule signature, sur la liste du catalogue, avec la clé actuelle |
| 4A | Second dépôt GitHub public pour le catalogue et les archives ; le code reste dans `portix1/P3` |
| 5A | L'administrateur clique et valide avec son mot de passe ; rien d'automatique ; « Tout mettre à jour » |
| 6A | Six Cordes (quatre thèmes) et Univers Guitare quittent l'archive de P3 et vont au catalogue |
| 7A | P3 1.6.0, une validation |

## 2. Constats de départ (vérifiés sur la 1.5.9)

- `CoreUpdater::isApplicationFile()` accepte tout `var/modules/`, sans comparer les versions. Essai : Accueil 1.3.0 installé à part revient en 1.2.8 après la mise à jour du moteur, et les fichiers de Partage social, retirés, reviennent.
- `var/templates/` n'est jamais remplacé, `shared` compris : une correction des ressources communes n'atteint aucun site existant.
- `ExtensionUpdates` est lié à un commit et à une empreinte inscrits dans le moteur : toute annonce exige une version de P3 (issue #50).
- Après l'envoi d'un ZIP de module, l'ancienne copie est effacée (`includes/modmgr.php`). Les thèmes ont déjà sauvegarde et restauration (`ThemePackageManager`).
- `CoreUpdater::latest()` lit `releases/latest` et refuse un tag autre que `vX.Y.Z`. **Ne jamais publier de release de module dans `portix1/P3`.**
- Le catalogue et la dernière version sont gardés en session : chaque connexion interroge GitHub de nouveau, avec une limite de 60 requêtes par heure et par adresse IP sur l'API sans compte. Un hébergement mutualisé partage cette adresse.
- Sans les cinq modules facultatifs ni Pied de page, l'installation neuve fonctionne. Sans Articles, elle échoue ; sans Actualités, l'accueil d'un site neuf est introuvable.

## 3. Protéger les modules pendant une mise à jour du moteur

À coder en premier : c'est la condition de tout le reste.

- `ModuleManifest` : `CORE_MODULES`, table **dossier → préfixe** (`UserZone` → `USR`, `footer-menu` → `footer`, les autres ont le même nom). La décision vient du moteur, jamais du `desc.xml`.
- `CoreUpdater` :
  - ignorer tout dossier de `var/modules/` hors `CORE_MODULES` ;
  - pour un module du socle, lire la version dans l'archive et sur le site ; si celle du site est **plus récente**, ignorer tout le dossier (jamais fichier par fichier) ; à version égale ou plus ancienne, remplacer ;
  - manifeste installé illisible ou version absente : remplacer, un module du socle cassé doit pouvoir être réparé ;
  - `var/templates/shared/` : remplacer les fichiers encore conformes à l'inventaire du `theme.json` installé ; si un fichier a été modifié, ne rien toucher dans `shared` et le signaler dans le résultat. Les autres thèmes restent intouchés.
- Le résultat affiché nomme les modules gardés parce que plus récents.

**Désinstaller n'est pas désactiver.** `BUNDLED_PREFIXES` porte aujourd'hui les deux interdictions. L'étendre aux neuf modules forcerait l'activation d'Actualités ou de la corbeille sur un site qui les a désactivées. Séparer : `isBundled()` (désinstallation refusée, neuf modules) et `isAlwaysEnabled()` (désactivation refusée : `articles`, `home`, `search`, `menu` et modules `AUTH`, comme aujourd'hui). Revoir chaque appel : `ConfigurationContext`, `ModuleLifecycle`, `ModuleConformity`, `FunctionDescription`, `includes/modmgr.php`.

**Piège.** `ModuleConformity::checkContract()` refuse un module du socle dont le préfixe diffère du dossier. Pied de page (`footer` / `footer-menu`) serait refusé : comparer à la table `CORE_MODULES`.

**Exception.** Compte et connexion contient un fichier `AUTH`, que `ModuleConformity` refuse dans une archive envoyée. Garder ce refus : ce module n'est mis à jour qu'avec le moteur.

## 4. Catalogue signé

**Un seul fichier**, `catalogue.json`, pour que la liste et sa signature ne puissent pas se désaccorder dans un cache :

```json
{"format": 1, "payload": "<texte JSON exact de la liste>", "signature": "<base64>"}
```

- La liste contient `schema: 2`, `serial` (entier croissant), `published_at` et `packages`. Chaque paquet : `kind`, `id`, `name`, `version`, `file`, `size`, `sha256`, `p3_min`, `p3_max` (facultatif), `php_min`, `extension_contract` (modules) ou `theme_contract` (thèmes), `notes` (une phrase pour l'administrateur), `released_at`, `source_commit`. Les versions antérieures restent dans la liste ; plusieurs entrées pour un même `id` sont donc normales. L'adresse d'une archive est construite par le moteur, jamais lue dans la liste.
- **Message signé** : `<sha256 du payload>  P3-catalogue-<serial>.json\n`, RSA/SHA-256. Même commande `openssl` que pour le moteur ; le nom empêche de faire passer une signature de moteur pour une signature de catalogue. Ajouter `ReleaseSignature::verifyCatalogue()` en partageant le contrôle existant (clé locale prioritaire, empreinte de la clé livrée).
- **Ordre des contrôles** : taille (1 Mio au plus), format, signature, puis seulement lecture de `payload`. Le `serial` signé doit être celui de la liste.
- **Anti-retour** : le plus grand `serial` accepté est gardé dans `var/sys/catalogue-state.json`. Un `serial` inférieur est refusé, un `serial` égal avec un autre contenu aussi. Ajouter `catalogue-state` à `ENGINE_SETTINGS`, et le conserver lors d'une restauration (`UpdateSafety`). Pas de date d'expiration : elle obligerait Marc à signer sans rien publier.
- **Cache sur disque** : `var/private/extension-catalogue/`, commun à tous les administrateurs, six heures ; « Vérifier maintenant » au plus une fois par minute ; après un échec, nouvel essai au bout de dix minutes. La signature est revérifiée à chaque lecture. Même principe pour la dernière version du moteur. Toujours aucun appel réseau sur les pages publiques.
- **Quatre états distincts** : à jour, mise à jour disponible, absent du catalogue, vérification impossible. Une copie ancienne peut servir à afficher, avec sa date, mais jamais à dire « à jour » (#50).
- Extension OpenSSL absente : « vérification impossible », avec la cause.

`ExtensionUpdates` perd `TRUSTED_REF` et `TRUSTED_CATALOGUE_SHA256`. Les anciens moteurs lisent leur commit figé : ils ne sont pas touchés par le nettoyage de `distribution/`.

## 5. Dépôt du catalogue et fabrication des archives

- Dépôt proposé : `portix1/P3-Extensions`, avec `catalogue.json`, `archives/P3-module-<id>-<version>.zip`, `archives/P3-theme-<id>-<version>.zip` et un README. Le moteur le lit par `raw.githubusercontent.com`, redirections refusées. Une archive publiée n'est jamais remplacée.
- **Création : au moment du premier catalogue, avec l'accord de Marc.** Claude ne peut créer qu'un dépôt privé ; Marc le rend public une fois.
- `tools/build_module.py` : nouveau nom de fichier. `tools/build_theme.py`, à créer : fichiers suivis par git seulement, inventaire de `theme.json` contrôlé, archive reproductible, `validate_theme.php` réussi.
- `tools/build_catalogue.py`, à créer : compose la liste, donne le `serial` suivant, et produit le petit fichier à signer. Puis `tools/check_catalogue.php` vérifie l'enveloppe signée avec le vrai code du moteur et compare chaque empreinte à l'archive, avant tout dépôt.
- **Même version, même contenu.** La CI reconstruit chaque module et thème dont la version est déjà publiée ; une empreinte différente est une erreur (« augmenter la version »). Une publication est refusée si une archive du catalogue est plus récente que le module livré dans l'archive complète : un site encore en 1.5.x reçoit tous les modules avec le moteur et ne doit pas reculer.
- `tools/build_distribution.py` : exclure `six-cordes`, `six-cordes-lecture`, `six-cordes-ux-clair`, `six-cordes-ux-clair-v018` et `univers-guitare`, ainsi que leurs vignettes dans `var/admin/theme-previews/`. Les sources restent dans le dépôt P3 et les tests qui s'en servent aussi. Une vignette doit donc accompagner chacun de ces thèmes (`preview` dans `theme.json`).
- Les noms à corriger au passage : « Six Cordes UX Clair — 0.1.13 » alors que la version est 0.1.16.

## 6. Installer et mettre à jour un module

Sortir de `includes/modmgr.php` la logique d'envoi vers `Portix\Module\ModulePackageManager`, sur le modèle de `ThemePackageManager`. **Un seul chemin** pour le ZIP envoyé et pour le catalogue.

- Étapes : archive contrôlée (racine unique, chemins, liens, tailles), manifeste, compatibilité, conformité, identité et version, sauvegarde, remplacement, schéma, `opcache_reset()`.
- **Sauvegarde** dans `var/private/module-packages/`, avec reçu ; trois versions gardées par module. « Revenir à la version précédente » remet les fichiers, pas la base : les colonnes ajoutées restent, ce que l'écran précise. Refuser si les fichiers installés ne sont plus ceux du reçu.
- Le dossier `var/private/module-packages/` est exclu des points de restauration, comme `module-data`, dans la copie **et** dans la restauration.
- Verrou `core-update.lock` commun avec le moteur, les thèmes et la restauration.
- Échec à n'importe quelle étape : ancienne version remise, message clair, aucune trace dans `tmp/`.

**Mise à jour du catalogue, par la file de validation existante**
- Le clic envoie `catalogue_install` avec `kind`, `id`, `version` et `sha256`. La requête est protégée et mise en file comme les autres ; la description dit « Mettre à jour Accueil (1.2.8 → 1.3.0) ».
- Rien n'est téléchargé avant la validation. Au rejeu : relire le catalogue vérifié, exiger que ce paquet exact y figure encore, télécharger, contrôler taille et empreinte, installer. Sinon, la tâche échoue avec la raison et n'installe rien d'autre à la place.
- « Tout mettre à jour » crée **une tâche par module ou thème**, sans doublon avec une tâche déjà en attente. Chacune est rejouée par sa propre requête, donc sans dépasser le temps d'exécution d'un hébergement mutualisé. Le moteur garde son bouton séparé.
- Une mise à jour qui demande un P3 plus récent est affichée sans bouton : « Demande P3 1.7.0. Mettez d'abord P3 à jour. » La version proposée est la plus récente **compatible**.
- Avant une mise à jour du moteur, avertir si un module ou un thème installé déclare un `p3_max` inférieur. Sans déclaration, ne rien prétendre.

Thèmes : même envoi, puis `ThemePackageManager::stage()` et `install()`. En cas de fichier personnalisé, rien n'est installé et l'écran donne la liste. Identifiant exact exigé : `six-cordes-ux-clair` et `six-cordes-ux-clair-v018` sont deux thèmes.

## 7. Écrans

- **Ajouter ou retirer des fonctions** : « Mettre à jour » sur la ligne concernée ; liste « Fonctions disponibles » (officielles, non installées) avec « Installer » ; l'envoi d'un ZIP passe dans une partie repliée, signalé « non vérifié ». La fiche d'une fonction montre la version précédente et le retour possible.
- **Thèmes** : « Mettre à jour » sur la carte ; « Autres thèmes disponibles » sous la galerie.
- **Santé du site › Mises à jour** : P3, puis les fonctions et thèmes à mettre à jour, avec leur phrase de nouveauté et « Tout mettre à jour ».
- **Accueil de l'administrateur** : la bande « État du site » et « À faire » utilisent les quatre états de la section 4.
- Aucun mot technique : ni catalogue signé, ni empreinte, ni manifeste. « Fonction », pas « module ». Rédacteur : aucun accès, y compris par envoi direct. Textes en français et en anglais.

## 8. Passage de la 1.5.9 à la 1.6.0

C'est l'ancien moteur qui installe la 1.6.0 : il remplace une dernière fois tous les modules et remet les fichiers d'un module supprimé (sans le réactiver, car il n'est plus enregistré). L'annoncer dans les notes de version. L'archive complète garde le nom `P3-1.6.0.zip` et ses trois fichiers, sinon les sites existants ne la trouvent pas.

Aucune table nouvelle. Une étape de migration (23) rafraîchit les guides intégrés restés tels que livrés. Les cinq thèmes déjà présents sur un site y restent.

## 9. Documentation

`distribution/TRUST.md` et `distribution/README.md` (réécrits), `SIGNED-RELEASES.md` (signature du catalogue), `docs/contrat-modules.md`, `docs/installation-et-maintenance.md`, `docs/guide-administrateur.md`, guides intégrés, `UX-BACK-OFFICE.md`, `AGENTS.md`, README, RELEASE-NOTES et ROADMAP. À la publication, fermer l'issue #50.

## 10. Tests

- **Moteur** : module du socle plus récent gardé en entier ; égal ou plus ancien remplacé ; facultatif installé non modifié ; facultatif supprimé non remis ; Actualités désactivées toujours désactivées ; `shared` intact remplacé, `shared` modifié gardé et signalé ; panne en cours de copie.
- **Catalogue** : signature fausse, liste modifiée d'un octet, signature d'un moteur réutilisée, `serial` inférieur, `serial` égal avec un autre contenu, fichier trop gros, réseau coupé, cache altéré, OpenSSL absent. Clé de test créée pendant le test, jamais la vraie.
- **Installation** : empreinte fausse, module trop récent, paquet retiré entre le clic et la validation, échec du schéma, retour à la version précédente, deux mises à jour simultanées, module et thème par « Tout mettre à jour », thème personnalisé.
- **Droits** : visiteur et rédacteur refusés en GET et en POST direct.
- **Passage réel** : site créé avec l'archive **publiée** 1.5.9, mis à jour par son propre `CoreUpdater` vers la 1.6.0, puis Accueil mis à jour par le catalogue, puis une 1.6.1 fictive : Accueil ne recule pas.
- **#50** : `six-cordes-ux-clair-v018` 0.1.16 → version suivante, sans toucher `six-cordes-ux-clair`.
- Site neuf depuis l'archive sans les cinq thèmes ; galerie sans parent de variante.
- Validation complète, `smoke_test_home_http.php`, `smoke_test_install_routes.php`, test navigateur, recette du back-office. Windows : renommage de dossier avec un fichier ouvert, à vérifier en CI ou sur un poste quand celui de Marc remarchera ; sinon le dire dans les notes.

## 11. Ordre de réalisation

1. Section 3, avec ses tests.
2. `ModulePackageManager`, sauvegarde et retour (section 6, sans catalogue).
3. Catalogue signé, cache et états (section 4).
4. Fabrication des archives et de la liste (section 5).
5. Installation depuis le catalogue, « Tout mettre à jour » et écrans (sections 6 et 7).
6. Documentation, passage réel depuis la 1.5.9, captures pour la validation de Marc.

**À la publication, dans cet ordre** : release P3 1.6.0 signée par Marc, dépôt du catalogue rendu public, premier catalogue signé, puis installation sur Univers Guitare. Tant que le catalogue n'existe pas, la 1.6.0 affiche « vérification impossible » et fonctionne normalement.
