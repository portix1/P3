# Installer et maintenir P3

## Installer avec l’installeur autonome

C’est le chemin le plus simple, pour un dossier vide.

1. Sur l’hébergement, sélectionnez PHP 8.2 ou plus récent et vérifiez que les fichiers `.htaccess` sont pris en compte.
2. Téléchargez `p3-installer.php` depuis [P3-Installer](https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php) et déposez-le seul dans le dossier du futur site.
3. Ouvrez-le aussitôt dans le navigateur (`https://votresite/p3-installer.php`). Choisissez la langue (français ou anglais), les fonctions, le thème, puis le nom du site et le compte administrateur.

L’installeur vérifie la signature de tout ce qu’il télécharge, refuse un serveur qui laisserait lire les fichiers privés, puis s’efface. Il est réservé au premier navigateur qui l’ouvre et se ferme une heure après son dépôt : en cas de blocage, déposez à nouveau le fichier. **Dossier placé dans un autre site P3.** Si la page de l’installeur répond « erreur 500 » alors que le dossier se trouve à l’intérieur d’un autre site P3 (cas fréquent d’un sous-domaine), ce dossier hérite des règles du site parent. Créez-y un fichier `.htaccess` contenant la seule ligne `RewriteEngine On`, puis rouvrez l’installeur.

Si le serveur ne peut pas joindre GitHub, déposez à côté de lui `P3-X.Y.Z.zip`, `.sha256` et `.sig` d’une même release : ils sont vérifiés de la même façon.

## Installer à la main sur un site neuf

1. Sur l’hébergement, sélectionnez PHP 8.2 ou plus récent. Le programme d’installation contrôle PDO SQLite, session, DOM, GD avec WebP, iconv, Fileinfo, mbstring et ZIP. OpenSSL sert à vérifier les mises à jour signées.
2. Téléchargez le ZIP de la [release officielle](https://github.com/portix1/P3/releases), son fichier SHA-256 et sa signature. Vérifiez-les selon la [procédure de signature](../SIGNED-RELEASES.md#vérifier-une-distribution-téléchargée).
3. Décompressez le ZIP et transférez le contenu du dossier `P3/` à la racine Web prévue, fichiers cachés compris. Sous Apache, activez la réécriture et l’application des fichiers `.htaccess`. Sous IIS ou nginx, configurez les règles équivalentes avant d’ouvrir le site au public.
4. Ouvrez `install.php` dans le navigateur sans attendre après le transfert : tant que l’installation n’est pas faite, n’importe quel visiteur pourrait la lancer à votre place. Corrigez les erreurs de précontrôle, puis choisissez le nom du site, le pseudonyme et l’e-mail de l’administrateur, ainsi qu’un mot de passe d’au moins 12 caractères. Le nom de la base est facultatif. P3 peut le générer et crée le fichier SQLite.
5. Cliquez sur **Ouvrir P3** pour accéder à la racine de votre installation. Ouvrez ensuite `login.html`, connectez-vous et vérifiez le tableau de bord. Dans **Configuration**, renseignez l’adresse publique du site et les réglages dont vous avez besoin.

Une fois le site installé, `install.php` reste fermé, même si le fichier `var/sys/config.json` venait à disparaître : dès qu’une base du dossier `database/` contient des comptes, quel que soit son nom, l’installation est bloquée et la page demande de restaurer la configuration. Pour repartir de zéro volontairement, déplacez d’abord l’ancienne base hors de ce dossier.

Les dossiers `database/`, `sessions/`, `tmp/`, `var/sys/` et `var/private/` doivent être inaccessibles directement par HTTP. Le dossier `var/uploads/images/` doit autoriser les images publiques prévues par P3. Les [règles et leurs vérifications](../SIGNED-RELEASES.md#vérification-des-protections-http) dépendent du serveur Web.

## Vérifier les adresses après installation

P3 peut être installé à la racine d’un domaine ou dans un sous-dossier. Le bouton **Ouvrir P3** utilise une adresse relative à l’installation. L’ancienne adresse `accueil.html` redirige vers cette même racine.

Sous Apache, le fichier `.htaccess` distribué déduit de l’adresse le dossier web du site, puis renvoie vers son `index.php`, à la racine d’un domaine comme dans un sous-dossier (1.7.1 ; avant, `robots.txt` et `sitemap.xml` pouvaient répondre par une erreur 500 sur un sous-domaine mutualisé). Vérifiez l’accueil, `robots.txt`, `sitemap.xml`, `login.html`, puis `Admin.html` après connexion. Vérifiez également le chargement des feuilles de style et d’un article. Les paramètres de recherche doivent parvenir au routeur.

Un serveur IIS ou nginx doit fournir le même routage vers le point d’entrée de l’installation et conserver l’adresse demandée et ses paramètres. Le fichier `.htaccess` concerne Apache. Une installation locale Windows ou macOS doit être vérifiée avec le serveur Web réellement utilisé.

Si les pages HTML échouent alors que `index.php` fonctionne, contrôlez les règles de réécriture, leur cible et leur activation. Sur un site existant, comparez le `.htaccess` avec celui de la distribution et reportez la correction en conservant les règles locales.

## Mettre à jour un site existant

Utilisez **Configuration → Mises à jour**. Avant l’opération, sauvegardez les fichiers et la base. Conservez une copie hors de l’hébergement. P3 vérifie l’archive signée avant de l’appliquer et crée un point de restauration. Ce point ne recopie pas les copies de sécurité de modules rangées dans `var/private/module-data`, qui sont déjà des sauvegardes et restent en place. Après l’opération, vérifiez le numéro de version, l’accueil, un article et la connexion au back-office.

Pour une intervention manuelle, conservez les données SQLite, les médias, les thèmes personnalisés, la configuration et les règles HTTP locales. L’installateur est réservé à un site neuf. Évitez toute synchronisation FTP qui supprime les fichiers absents de l’archive.

Depuis la 1.6.0, les fonctions et les thèmes se mettent à jour séparément. Les versions précédentes des fonctions sont gardées dans `var/private/module-packages/` (trois par fonction), et la liste officielle en cache dans `var/private/extension-catalogue/`. Le serveur doit pouvoir lire `raw.githubusercontent.com` ; sinon P3 signale que la vérification est impossible et continue de fonctionner.

## Restaurer et diagnostiquer

Le [guide administrateur](guide-administrateur.md#restaurer-après-une-mise-à-jour) décrit la restauration depuis le back-office. En cas de blocage en maintenance, suivez la procédure de secours ci-dessous.

Dans **Configuration → Diagnostics**, commencez par **Tests rapides**. Utilisez **Suite de tests complète** si vous avez besoin du rapport détaillé. Avant de transmettre le rapport, relisez-le et retirez les informations privées.


## Reprendre un site bloqué en maintenance

1. Depuis le panneau d’hébergement ou par FTP, conservez une copie de l’état actuel et récupérez le point voulu dans `var/private/update-backups/`. Un point complet contient `manifest.json`, `application/` et `database/portix2.sqlite`.
2. Ouvrez le fichier `var/sys/config.json` **du point de restauration** et relevez la valeur de `database_file`. Recopiez `database/portix2.sqlite` du point dans le dossier `database/` du site en lui donnant le nom indiqué par cette valeur.
3. Rétablissez les fichiers applicatifs à partir de `application/`. Rétablissez la configuration et les médias du même point que la base. Vérifiez aussi le contenu du dossier `download/` si le point le contient. Conservez les règles HTTP locales de la racine et la clé publique de confiance déjà configurée.
4. Vérifiez la cohérence des fichiers et de la base avant de retirer `var/sys/maintenance.lock`. Une fois le site accessible, contrôlez la version, un article avec image et l’accès au back-office.
