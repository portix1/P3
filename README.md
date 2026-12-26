# P3 — CMS PHP modulaire

**Installer un site :** [télécharger p3-installer.php](https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php), le déposer seul dans un dossier vide et l’ouvrir.  
**Dernière version publiée :** `1.7.4` (26 décembre 2026), voir [GitHub Releases](https://github.com/portix1/P3/releases/latest)  
**Licence :** `GPL-3.0-or-later`

P3 est un CMS PHP modulaire avec des espaces distincts pour la Rédaction, l'Administration courante et la Configuration du site.

## Versions

La version de référence est toujours la dernière de [GitHub Releases](https://github.com/portix1/P3/releases/latest), qui fait foi si ce fichier est en retard. Le détail de chaque version est dans [RELEASE-NOTES.md](RELEASE-NOTES.md). Depuis la 1.0.0 (20 novembre 2026), les versions ont notamment apporté les rôles et les invitations (1.4.0), un assistant de configuration, l'accueil « Que voulez-vous faire ? » et des menus classés par tâche (1.4.3), la configuration pré-enregistrée et validée en une fois (1.5.0 et 1.5.1), le menu du site composé par choix (1.5.3), les aperçus de partage (1.3.2, 1.5.5), ainsi que les titres d'encadrés conservés par l'éditeur et les images de l'accueil masquables sur téléphone (1.5.6), puis les images des articles agrandissables d'un clic (1.5.7) la récupération des articles depuis la corbeille, réparée (1.5.8), la fin du back-office : corbeille et « Annuler », thèmes en galerie, publication programmée, relecture et e-mails (1.5.9), la mise à jour séparée des fonctions et des thèmes (1.6.0), les images, la suppression et la récupération des thèmes (1.6.1), l’installation avec un seul fichier (1.6.2), l’image principale des actualités (1.6.3) le module Agenda, facultatif (1.6.4) ses événements dans la recherche du site (1.6.5) et les mises à jour annoncées dès le tableau de bord (1.6.6), la personnalisation d’un thème sur le vrai site (1.7.0), les pages et le site de départ (1.7.2), le repère du site et les rendez-vous réguliers (1.7.3), et la galerie d’images avec les réponses repliables (1.7.4).

Un site déjà installé, même en 1.0.x, se met à jour en suivant le [guide de maintenance](docs/installation-et-maintenance.md) : les migrations de la base sont appliquées automatiquement aux sites existants. Pour une installation neuve, le plus simple est de déposer le seul fichier p3-installer.php de [P3-Installer](https://github.com/portix1/P3-Installer) dans un dossier vide et de l’ouvrir (voir le [guide d’installation](docs/installation-et-maintenance.md#installer-avec-linstalleur-autonome)). Sinon, extraire le dossier P3 dans le répertoire Web et ouvrir install.php. Le ZIP inclut les fichiers cachés de protection et de routage, dont le .htaccess. Pour tester une installation existante, travailler sur une copie sauvegardée en conservant configuration, base, médias et personnalisations.

## Signaler un problème

Les signalements se font dans les [issues du dépôt](https://github.com/portix1/P3/issues) : version, navigateur, écran concerné, étapes, résultat attendu et obtenu (voir le [guide du bêta-testeur](docs/guide-beta-testeur.md)). Une issue est fermée, avec un commentaire qui nomme la version corrigée, dès que cette version est publiée ; les notes de version citent le numéro de l'issue. Une faille de sécurité se signale [en privé](https://github.com/portix1/P3/security/advisories/new), jamais dans une issue publique.

## Documentation

- [Guide de l’administrateur](docs/guide-administrateur.md)
- [Guide du rédacteur](docs/guide-redacteur.md)
- [Installation et maintenance](docs/installation-et-maintenance.md)
- [Guide du bêta-testeur](docs/guide-beta-testeur.md)

## Distribution

Les versions complètes sont publiées dans [GitHub Releases](https://github.com/portix1/P3/releases). Voir [RELEASE-NOTES.md](RELEASE-NOTES.md) pour les modifications de la branche de consolidation, la procédure de mise à jour et les limites connues.

L'archive complète inclut le moteur, les modules et les thèmes de référence. Elle exclut les bases SQLite d'exploitation, les sessions, sauvegardes, médias importés, configurations privées et données générées. Depuis la 1.6.0, les fonctions et les thèmes facultatifs se publient à part, dans une liste signée : voir [distribution/](distribution/README.md).

## Prérequis

PHP 8.2 ou ultérieur ; PDO SQLite et les extensions requises par P3, notamment `mbstring`, `dom`, `gd` avec WebP, `fileinfo` et `zip`. Les mises à jour signées nécessitent également PHP OpenSSL et une clé publique de confiance. Depuis 0.9.4, la clé officielle est fournie avec le moteur ; une clé locale déjà configurée reste prioritaire. Vérifier l’empreinte de la clé et la provenance du premier paquet par un canal indépendant. La vérification précise est réalisée par `src/Installation/EnvironmentPreflight.php`.

## Publication et tests

```sh
php tools/validate_release.php
python3 tools/test_distribution.py
python3 tools/test_catalogue_distribution.py
python3 tools/build_distribution.py
```

La CI exécute les contrôles sous PHP 8.2 à 8.5 et les tests HTTP/Chromium. Une publication stable exige la réussite de ces contrôles. La CI construit une archive et son SHA-256 après validation, sans publication automatique. La publication stable exige une signature hors dépôt et une autorisation explicite : voir [SIGNED-RELEASES.md](SIGNED-RELEASES.md).

**GitHub ne déploie pas la production automatiquement.** Pour mettre à jour un site existant, réaliser une sauvegarde, vérifier les différences, conserver le `.htaccess` propre à l'hébergeur, le thème personnalisé, la configuration, les médias et la base SQLite. Ne pas relancer l'installateur et ne pas synchroniser des fichiers FTP avec suppression des fichiers absents du ZIP.

Les sessions sont isolées par installation. Après la mise à jour vers 0.9.4, reconnectez-vous au back-office et rouvrez les formulaires ou aperçus restés ouverts.

Lors d’une restauration, les fichiers `.htaccess` et `web.config` déjà présents à la racine sont conservés. Si l’un d’eux manque, P3 le récupère depuis le point de restauration lorsqu’il y figure.

Si une mise à jour ou une restauration laisse le site en maintenance, suivez la [procédure de reprise](docs/installation-et-maintenance.md#reprendre-un-site-bloqué-en-maintenance).

## Licence

P3 est distribué sous les termes de la GNU General Public License, version 3 ou ultérieure (`GPL-3.0-or-later`). Les licences et notices tierces doivent être conservées.
