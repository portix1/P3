# Catalogue officiel des extensions P3

Ce répertoire contient les archives autonomes préparées pour le canal vérifié de **P3 0.9.2**, publié le 13 novembre 2026. Il ne constitue pas une liste exhaustive des modules inclus dans la distribution complète du moteur.

| Extension autonome | Version | Compatibilité | Téléchargement |
| --- | --- | --- | --- |
| Six Cordes UX Clair (thème de référence) | 0.1.7 | P3 0.8.1 ou ultérieur, PHP 8.2+ | [ZIP](P3-six-cordes-ux-clair-0.1.7.zip?raw=true) |

**Articles** n'est plus distribué comme extension autonome : il est livré avec le moteur et se met à jour avec lui (il peut être désactivé, mais pas désinstallé). Le moteur 1.1 ne le propose donc plus dans ce catalogue.

**Choix explicite pour cette publication :** Accueil 1.1.0, Menu principal 1.0.1, Recherche 1.0.5, Statistiques 2.0.3 et les autres modules de référence restent distribués avec l'archive complète de P3. Leur packaging autonome, leur compatibilité et leur canal de mise à jour devront être testés avant de les ajouter au catalogue. Ils ne sont donc pas annoncés comme téléchargeables séparément par le canal officiel.

## Installer une mise à jour

L'administrateur peut télécharger l'archive référencée dans Configuration → Gestion des modules ou Gestion des thèmes, puis importer le ZIP dans l'interface prévue. La distribution publiée 0.9.2 ne contient pas le nouveau mécanisme de mise à jour du moteur, en consolidation pour 0.9.3.

Le [catalogue](catalogue.json) contient les versions, les prérequis, les noms de fichiers et les empreintes SHA-256. Les ZIP sont servis depuis un commit Git **figé**, dont l'identifiant complet et l'empreinte du catalogue sont inscrits dans le moteur. Voir [TRUST.md](TRUST.md).

Les catalogues des moteurs antérieurs (0.9.1, 0.9.2) restent distincts et inchangés : ils continuent de distribuer Articles 1.4.8 et 1.4.9.

Ne jamais écraser la base SQLite, les médias, les thèmes personnalisés ou le `.htaccess` spécifique au serveur lors d'une mise à jour du moteur.

[Versions complètes de P3](https://github.com/portix1/P3/releases)
