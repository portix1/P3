# Installeur autonome 1.0.0 et P3 1.6.2

Cadrage fait avec Opus le 23 décembre 2026 ([document](https://claude.ai/artifact/ViZnPgokviVGPj2z5PaRia)). Marc a choisi **A pour les cinq questions**. Ce plan sert de consigne pour le code (Sonnet), sur la branche `feature/1.6.2`. Une seule validation à la fin. Les packs de langues ont leur propre cadrage.

## 1. Ce qui est décidé

| Choix de Marc | Règle |
| --- | --- |
| 1A | Toujours la dernière version de P3. Une version précise : déposer son archive à côté de l'installeur |
| 2A | Contact coché d'avance ; Affiliation, Téléchargements, Statistiques et Partage social proposés, non cochés |
| 3A | Installeur réservé au premier navigateur qui l'ouvre, fermé une heure après son dépôt |
| 4A | Français et anglais ; un site anglais démarre avec un court texte d'accueil, sans les guides |
| 5A | L'archive complète reste publiée et garde son contenu ; fonctions et thème viennent de la liste signée |

Cela modifie la décision du 20 novembre sur deux points : pas de choix de version, pas d'archive du moteur seul.

## 2. Constats de départ (vérifiés sur la 1.6.1)

- Prototype jetable, trois sites neufs : moteur et socle extraits de l'archive publiée, signatures vérifiées, 1,7 s et 7 Mo de mémoire.
- `install.php` écrit `'template' => 'modern'` en dur : sans ce thème, l'accueil répond 500. Il crée toujours les liens Contact et Téléchargements. Il est en français seulement et fixe `lang` à `fr`.
- **Le `.htaccess` de P3 ne laisse exécuter que `index.php` et `install.php`.** Posé trop tôt, il coupe l'installeur.
- **`install.php` posé avant la création du site rouvre le risque du choix 3** : n'importe qui pourrait s'en servir pendant l'installation.
- Un `index.html` laissé par l'hébergeur peut passer devant `index.php`.
- `https://github.com/portix1/P3/releases/latest` répond par une redirection vers la dernière version, sans la limite de 60 requêtes par heure de l'API.
- Dans la liste, Téléchargements s'appelle `dwl` ; son dossier est `download`.
- `ModulePackageManager` et `ThemePackageManager` installent déjà une archive vérifiée sur un site : les réutiliser.
- `DefaultContentRefresher` ne crée jamais un guide absent : un site anglais sans guides le restera.

## 3. Partage des rôles

**L'installeur** sait télécharger, vérifier et poser des fichiers. **P3** sait créer un site. L'installeur ne connaît ni la base, ni les réglages, ni les textes de départ : une nouvelle version de P3 ne demande donc pas un nouvel installeur.

Le point de contact est versionné :

- `src/Installation/install-protocol.json` dans P3 : `{"protocol": 1}`. L'installeur le lit dans l'archive, après la signature. Fichier absent : « cette version de P3 est trop ancienne pour l'installeur ». Protocole inconnu : « téléchargez le nouvel installeur », avec le lien.
- `Portix\Installation\SiteInstaller::install(string $root, array $request): array`, avec `$request` : `language`, `title`, `admin_pseudo`, `admin_email`, `admin_password`, `database_name` (facultatif), `theme`, `packages` (liste de `kind`, `id`, `version`, `path` d'archives déjà vérifiées).

Le numéro de protocole remplace la « version minimale de l'installeur dans le catalogue » prévue par la feuille de route : le format de la liste ne change pas.

## 4. P3 1.6.2

- **`SiteInstaller`** : y déplacer la logique de `install.php` (contrôles, verrou, base, compte, réglages, configuration), sans changement de comportement pour l'archive complète. `install.php` devient un formulaire qui l'appelle.
  - Ordre : contrôles et `ExistingSiteDetector`, base, `migrate()`, archives de fonctions (`ModulePackageManager`), `synchronize()`, thème (`ThemePackageManager`), compte et contenu, réglages, puis `config.json` **en dernier**.
  - Thème absent ou refusé par `ThemeContract` : échec avant de créer la base quand il est déjà sur le disque.
  - Menu de départ : Accueil, puis Contact et Téléchargements seulement si la fonction est installée. Libellés dans la langue du site.
  - Échec : supprimer la base créée **et** les dossiers de fonctions et de thème ajoutés par cet appel. Sinon, un nouvel essai est refusé, car la version serait déjà en place.
  - Les réglages `contact` et `insights` restent écrits dans tous les cas : ils servent si la fonction est ajoutée plus tard.
- **Anglais** : `default-content.en.json`, avec une seule actualité (adresse propre, différente des adresses françaises) et aucune catégorie ni article. `install.php` propose aussi la langue et le thème parmi ceux présents.
- **Deux défauts de la 1.6.x** : « Rechercher les mises à jour » force aussi la version de P3 (`coreVersion(true)`, même délai d'une minute) ; après une mise à jour du moteur, oublier le cache de la liste en plus de celui de la version. `catalogue-state.json` ne doit pas être touché.
- Aucune table nouvelle, aucune migration.

## 5. L'installeur

Un seul fichier, `p3-installer.php`, sans dépendance. Source dans `installer/` du dépôt P3, à côté du moteur qui sert à le tester, et exclue de `build_distribution.py`. Publication dans `portix1/P3-Installer`, comme les fonctions dans `P3-Extensions`.

**Écriture.** Le fichier doit pouvoir être lu par PHP 5.6, pour afficher « PHP 8.2 est nécessaire » au lieu d'une page blanche : pas de types, de fonctions fléchées ni de `??` ; vérifié par `php -l` en 5.6 dans la CI. JavaScript nécessaire, avec un message sinon. Textes français et anglais embarqués, aucune ressource extérieure. Vocabulaire d'AGENTS.md : « fonction », jamais « module », « signature » ou « empreinte ».

**Dossier de travail.** `p3-install-work/`, créé par `mkdir` (un seul gagnant), avec un `.htaccess` de refus. L'état est dans `state.php`, qui commence par `<?php exit; ?>`. Le mot de passe n'y est jamais écrit : il reste dans la page et part avec le dernier envoi.

**Réservation (3A).**
- Le premier navigateur reçoit un jeton aléatoire en cookie `HttpOnly`, `SameSite=Strict`, `Secure` en HTTPS ; seule son empreinte est gardée. Un second jeton, dans la page, est exigé à chaque envoi.
- Tout autre navigateur voit : « L'installation est déjà ouverte dans un autre navigateur. Si ce n'est pas vous, supprimez les fichiers et déposez de nouveau l'installeur. »
- Fermeture une heure après le dépôt, mesurée par `filectime` : un logiciel FTP peut conserver l'ancienne date de modification. Un fichier redéposé après l'état existant remet tout à zéro.
- Dès que `var/sys/config.json` existe ou qu'une base contient des comptes : refus définitif, quel que soit le jeton.

**Dossier d'arrivée.** Acceptés : l'installeur, les archives déposées pour l'installation hors ligne, `.well-known`, `cgi-bin`, les pages d’attente (`index.html`, `index.htm`, `default.html`, `default.htm`, `default_index.html` chez LWS, `default.php`, `iisstart.htm`, favicon) et un `.htaccess`. Tout autre fichier ou dossier arrête l'installation et est nommé. Les pages d'attente sont renommées en `<nom>.avant-p3`. Un `.htaccess` existant est conservé en tête du nouveau, car il peut fixer la version de PHP ; s'il contient des règles de réécriture, arrêt et explication.

**Réseau.** HTTPS seulement, certificat vérifié, `file_get_contents` ou cURL selon ce qui existe. Redirections acceptées vers `github.com` et `*.githubusercontent.com` seulement. Tailles limitées comme dans `CoreUpdater`.

**Vérification.** Clé publique embarquée, mêmes lignes signées que `ReleaseSignature` (`P3-X.Y.Z.zip`, `P3-catalogue-N.json`). Rien de l'archive ni de la liste n'est utilisé avant ce contrôle. Mêmes refus que `CoreUpdater` : chemin dangereux, doublon, lien symbolique, racine inattendue. OpenSSL devient donc obligatoire ici.

**Étapes**, chacune dans sa propre requête, reprise sans risque si elle est relancée :

1. **Langue**, préremplie d'après le navigateur, modifiable.
2. **Contrôles** : prérequis d'`EnvironmentPreflight`, OpenSSL, dossier d'arrivée, espace libre, accès à GitHub. Puis, dans le dossier de travail, un essai du vrai `.htaccess` de P3 combiné à celui de l'hébergeur : le navigateur doit lire un fichier public, recevoir un refus sur un fichier placé dans un faux `database/`, et être routé vers `index.php`. Un refus manquant **bloque** l'installation.
3. **Choix** : fonctions, puis thème en images. Les images viennent de la liste signée. Modern est sélectionné. Les cinq thèmes Six Cordes et Univers Guitare ne sont pas proposés.
4. **Site** : nom, pseudonyme, e-mail, mot de passe saisi deux fois.
5. **Téléchargement**, puis **vérification**, puis **extraction par lots** dans le dossier de travail.
6. **Mise en place** par déplacement, chaque chemin étant noté avant. Restent de côté : le `.htaccess` racine, `web.config` et `install.php`.
7. **Protection** : le navigateur vérifie de nouveau, sur les vrais dossiers `database/` et `var/private/`, qu'un fichier témoin est refusé. Aucune donnée n'existe encore.
8. **Création** par `SiteInstaller`. Ensuite seulement, `install.php`, `web.config` et le `.htaccess`, nettoyage du dossier de travail et suppression de l'installeur, dans la même requête.
9. **Fin** : la page déjà ouverte teste `login.html`, puis propose « Ouvrir mon site » et « Me connecter ». Si l'installeur n'a pas pu s'effacer, elle demande de le supprimer ; il reste de toute façon fermé.

**Panne.** Avant l'étape 8, « Recommencer » retire uniquement les chemins notés. Rien d'autre n'est jamais supprimé.

**Sans Internet.** `P3-X.Y.Z.zip`, `.sha256` et `.sig` à côté de l'installeur : ils sont utilisés en priorité, avec les mêmes contrôles. Fonctions et thèmes viennent alors de cette archive. Même repli si GitHub répond pour P3 mais pas pour la liste.

### Écarts constatés au codage

- P3 est téléchargé et vérifié entre les contrôles et les choix, pour connaître le protocole avant de poser des questions.
- L’extraction se fait en une requête, sans lots.
- La protection est essayée une fois, après la mise en place, avec un dossier d’essai `p3-probe-*` et des témoins dans `database/` et `var/private/`.
- Le dossier d’arrivée accepte aussi `.user.ini`, `.ftpquota` et `error_log`.

## 6. Publication

- `tools/build_installer.py` : contrôle la version et la clé embarquées, produit `p3-installer.php` et `p3-installer-1.0.0.sha256`. Marc signe ce fichier avec la même commande que pour P3.
- Dépôt `portix1/P3-Installer`, public, créé par Marc : README (français et anglais), licence, source publiée. La release porte `p3-installer.php`, son `.sha256` et son `.sig`. Adresse stable : `releases/latest/download/p3-installer.php`.
- **Ordre** : release P3 1.6.2, essai de l'installeur sur cette release, puis release de l'installeur.

## 7. Tests

- **`SiteInstaller`** : archive complète inchangée ; aucune fonction facultative ; fonctions et thème par archives ; thème autre que Modern sans Modern sur le disque ; menu selon les fonctions ; site anglais sans article ; échec à chaque étape puis second essai réussi ; deux appels simultanés.
- **Installeur** (serveur HTTP local, clé et adresses de test remplacées dans une copie, jamais dans le fichier publié) : parcours complet en français et en anglais, racine et sous-dossier, hors ligne ; signature fausse, archive modifiée, liste modifiée, protocole inconnu ; GitHub injoignable ; coupure à chaque étape puis reprise ; second navigateur refusé ; délai d'une heure dépassé puis redépôt ; site existant, WordPress présent, `index.html`, `.htaccess` d'hébergeur avec et sans réécriture ; sans cURL, puis sans `allow_url_fopen`.
- **Apache** (Docker, modèle `tools/test_private_http.sh`) : vrai `.htaccess`, installeur inaccessible après la fin, base non téléchargeable, `AllowOverride None` refusé avec une explication.
- **Navigateur** : parcours complet, clavier, téléphone, captures pour Marc.
- **Windows** : tâche CI `windows-latest` pour l'extraction, les déplacements et l'effacement. Cela ne remplace pas XAMPP, à constater quand le PC de Marc remarchera.
- **Mise à jour** : un site créé par l'installeur passe à une version suivante fictive par `CoreUpdater`, et ses fonctions absentes ne reviennent pas.
- Validation complète, `smoke_test_home_http.php`, `smoke_test_install_routes.php`, test navigateur, avant tout envoi.

**Limite.** Un seul essai sur un vrai hébergement mutualisé, dans un sous-domaine vide, par Marc et avec son accord. Aucun test de charge.

## 8. Ordre de réalisation

1. `SiteInstaller`, `install.php`, contenu anglais, protocole, avec leurs tests.
2. Les deux défauts de cache.
3. Installeur : dossier de travail, réservation, contrôles, réseau et vérification.
4. Extraction, mise en place, protection, création, effacement.
5. Écrans et textes dans les deux langues.
6. Apache, Windows, navigateur, passage à une version suivante.
7. `build_installer.py`, documentation (`docs/installation-et-maintenance.md`, README, `SIGNED-RELEASES.md`, guide intégré « Installation de P3 » et son historique, notes de version, ROADMAP), captures pour la validation de Marc.

Le guide intégré modifié n'atteint les sites existants que par une migration : attendre la prochaine qui en demande une, plutôt que d'en ajouter une pour ce texte.
