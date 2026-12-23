# Distribution signée du moteur P3

La CI vérifie le code et construit les artefacts. Elle ne publie plus automatiquement une release et ne possède aucune clé privée. Le responsable de publication signe hors GitHub, sur un poste de confiance, après vérification indépendante du commit et de l'archive. Le checksum seul ne prouve pas la provenance.

## Initialisation (une seule fois)

Sur le poste de signature, hors de tout dépôt et dans un répertoire privé :

    umask 077
    openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 -aes-256-cbc -out p3-release-private.pem
    openssl pkey -in p3-release-private.pem -pubout -out core-release-public.pem
    openssl pkey -pubin -in core-release-public.pem -outform DER | openssl dgst -sha256

La clé privée chiffrée reste hors GitHub, hors hébergement web, hors de toute conversation IA et hors des archives. En conserver une sauvegarde chiffrée sur un support indépendant. Communiquer l'empreinte publique aux administrateurs par un canal indépendant du dépôt. Ne pas télécharger la clé de confiance à partir de la release qu'elle doit authentifier.

Depuis 0.9.4, la clé publique officielle est fournie dans src/Maintenance/core-release-public.pem. Son empreinte DER SHA-256 doit correspondre à 26aa2418c7795362ef7c258f688f0190707972466deea7631b50f9bb7586cda6, à vérifier par un canal indépendant avant la première installation. Aucun transfert FTP n’est nécessaire sur une nouvelle installation. Si une clé locale existe dans var/sys/core-release-public.pem, elle reste prioritaire ; une clé locale invalide provoque un refus, sans repli sur la clé intégrée. L’updater 0.9.4 et suivants n’écrase aucune des deux clés ; les restaurations préservent la clé locale. Si seule la clé officielle intégrée existe, elle est vérifiée puis copiée dans le fichier local avant toute restauration, y compris vers une version antérieure à 0.9.4. Une restauration ne rétablit jamais une ancienne clé locale depuis la sauvegarde. Pour une installation 0.9.3, déposer une seule fois la clé publique vérifiée dans var/sys/core-release-public.pem afin de passer à 0.9.4 par le mécanisme intégré. Vérifier que var/sys et var/private ne sont pas accessibles par HTTP. Si la clé manque ou si PHP OpenSSL n'est pas disponible, la mise à jour intégrée est refusée ; une mise à jour manuelle reste possible après vérification indépendante.

## Vérifier une distribution téléchargée

Placez le ZIP, l’empreinte et la signature dans le même dossier. Munissez-vous d’une clé publique vérifiée séparément. Dans les commandes suivantes, remplacez `X.Y.Z` par la version téléchargée et adaptez le chemin de la clé.

```sh
openssl pkey -pubin -in /chemin/verifie/core-release-public.pem -outform DER |
  openssl dgst -sha256
openssl dgst -sha256 -verify /chemin/verifie/core-release-public.pem \
  -signature P3-X.Y.Z.sig P3-X.Y.Z.sha256
sha256sum -c P3-X.Y.Z.sha256
```

Sur macOS, utilisez `shasum -a 256 -c P3-X.Y.Z.sha256` pour le dernier contrôle. L’empreinte de la clé doit correspondre à l’empreinte reçue par le canal de confiance, OpenSSL doit afficher `Verified OK` et le ZIP doit être indiqué `OK`. Si un contrôle échoue, interrompez l’installation et vérifiez les fichiers et la clé.

## Préparer et publier une version stable

1. Fixer VERSION à X.Y.Z et actualiser la documentation. Valider le commit exact et les tests. Récupérer l'artefact CI, dont SOURCE-COMMIT identifie le code construit. Vérifier le commit attendu et reconstruire ou contrôler les fichiers de l'archive à partir de cette source de confiance ; ne pas signer aveuglément un fichier issu de GitHub.
2. Vérifier que le tag vX.Y.Z et la release n'existent pas déjà. Ne jamais remplacer un artefact publié. Dans le répertoire contenant les fichiers contrôlés, lancer (remplacer X.Y.Z par la version réelle) :

       sha256sum -c P3-X.Y.Z.sha256
       openssl dgst -sha256 -sign /chemin/prive/p3-release-private.pem -out P3-X.Y.Z.sig P3-X.Y.Z.sha256
       openssl dgst -sha256 -verify /chemin/verifie/core-release-public.pem -signature P3-X.Y.Z.sig P3-X.Y.Z.sha256

   Le fichier .sha256 doit contenir exactement 64 caractères hexadécimaux minuscules, deux espaces, P3-X.Y.Z.zip et un saut de ligne LF. La signature est binaire, RSA/SHA-256.
3. Après autorisation explicite, créez la release sur le commit contrôlé. Dans **Choose a tag**, saisissez exactement `vX.Y.Z`, avec le `v` minuscule. Le titre est un champ distinct. Joignez le ZIP, le fichier SHA-256 et la signature avec leurs noms d’origine.
4. Pour la version stable à proposer à tous les sites, publiez la release comme dernière version stable. Vérifiez que [l’API GitHub de la dernière release](https://api.github.com/repos/portix1/P3/releases/latest) renvoie le tag attendu, puis téléchargez les trois fichiers depuis cette release et répétez la vérification.

## Publier l’installeur autonome

`python3 tools/build_installer.py` contrôle `installer/p3-installer.php` (version, clé, adresses) et écrit `dist/p3-installer.php` avec `dist/p3-installer-X.Y.Z.sha256`. Sur le poste de signature, après vérification du commit :

    sha256sum -c p3-installer-X.Y.Z.sha256
    openssl dgst -sha256 -sign /chemin/prive/p3-release-private.pem -out p3-installer-X.Y.Z.sig p3-installer-X.Y.Z.sha256

La release `vX.Y.Z` du dépôt `portix1/P3-Installer` porte les trois fichiers. Le moteur correspondant se publie avant l’installeur.

## Signer la liste des fonctions et des thèmes

Même clé et même commande que pour le moteur, sur le petit fichier produit par `tools/build_catalogue.py` :

    openssl dgst -sha256 -sign /chemin/prive/p3-release-private.pem -out catalogue.sig to-sign.txt

La suite de la procédure est dans [distribution/README.md](distribution/README.md). La release du moteur
se publie avant la première liste.

## Rotation et limites

La rotation se fait hors du canal de mise à jour : communiquer la nouvelle empreinte par un canal indépendant et remplacer la clé locale après vérification. En cas de perte ou de compromission, suspendre la publication et les mises à jour jusqu'au remplacement vérifié des clés. Aucune rotation automatique ni infrastructure de révocation n'est actuellement fournie. Les versions antérieures à 0.9.3 ne vérifient pas les signatures ; le premier passage à une version signée doit être effectué manuellement à partir d'une archive vérifiée. La procédure ne protège pas un serveur déjà compromis ni un poste de signature compromis.

## Vérification des protections HTTP

Le test tools/test_private_http.sh utilise un serveur Apache isolé et des fichiers fictifs : les fichiers publics et une image au nom autorisé doivent répondre 200 ; les sondes dans database, sessions, tmp, var/sys, var/private et var/uploads/images, ainsi qu'un faux snapshot privé, doivent répondre 403. Il ne prouve pas la configuration de l'hébergeur de production. Sur nginx ou un autre serveur ignorant .htaccess, appliquer des protections équivalentes aux six répertoires (interdire les accès directs aux cinq répertoires privés et ne servir que les images raster autorisées dans le sixième). Ne jamais utiliser un snapshot réel comme sonde. Les six .htaccess sont gérés par P3 et remplacés par l’updater ; conserver les adaptations d’hébergement dans les règles racine ou la configuration du serveur, qui ne sont pas modifiées par l’updater.
