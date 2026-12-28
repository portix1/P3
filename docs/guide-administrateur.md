# Guide de l’administrateur P3

Connectez-vous à `login.html` avec votre identifiant ou votre adresse e-mail. L’accueil de l’administration demande **« Que voulez-vous faire ? »** : six tâches courantes, puis « Autres tâches » (P3 1.4.3). Un encart **À faire** signale les articles à relire et les améliorations disponibles. Une bande **État du site** indique pour P3, les fonctions et le thème s’ils sont à jour, si une mise à jour est disponible ou si la vérification n’a pas pu se faire ; le détail est dans **Santé du site** (Configuration → Entretenir le site), consultable sans le mode intervention. Les trois espaces restent accessibles par les boutons du haut ; leurs menus sont rangés par tâche : Administration (Les personnes, Organiser les articles, Préparer l’accueil, Suivre le site, Proposer des produits et des fichiers) et Configuration (Régler le site, Présenter le site, Régler les services, Protéger les contenus, Entretenir le site).

| Espace | Où intervenir |
| --- | --- |
| **Rédaction** | Créer et relire les articles et les actualités. |
| **Administration** | Inviter et gérer les personnes (rôles, mot de passe pour les gestes sensibles), traiter les messages, composer l’accueil, consulter ses résultats, gérer l’affiliation et les téléchargements. |
| **Configuration** | Régler l’identité du site et l’accueil, modifier les menus, gérer les thèmes et les modules, lancer les diagnostics et les mises à jour. |

Les fonctions proposées dépendent des modules activés. Les catégories, séries, menus et autres éléments de structure restent sous la responsabilité de l’administrateur.

## Trouver une fonction dans Configuration

Configuration affiche une seule entrée par module, dans la page et dans le menu latéral. Cliquez sur le composant à régler. S’il propose plusieurs fonctions, une page-menu permet de choisir l’action.

**Réglages de l’accueil** reste directement accessible dans Configuration. **Composer l’accueil** et **Résultats de l’accueil** sont regroupés dans Administration. **Protéger les contenus** regroupe la remise du site à une date antérieure et la durée de conservation. **Configuration du site** ouvre les fonctions du moteur, notamment l’identité, le référencement, la messagerie, les thèmes, les modules, les mises à jour et les diagnostics.

Sous chaque réglage de **Identité du site**, **Référencement et partages**, **Messagerie du site** et **Apparence**, le lien **En savoir plus** déroule une explication : à quoi sert le réglage, un exemple, et quoi faire si l’on hésite. Si une valeur est refusée, le message s’affiche sous le champ concerné et ce que vous avez saisi est conservé.

Une entrée comportant une seule fonction l’ouvre directement. Le fil d’Ariane permet de revenir à la page-menu du composant, puis à Configuration. Les modules désactivés disparaissent de ce parcours.

## Inviter quelqu’un et choisir ce qu’il peut faire

1. Dans **Administration → Les personnes**, choisissez **Inviter quelqu’un**.
2. Saisissez son prénom et son adresse e-mail, puis choisissez **Que pourra faire cette personne ?** :
   - **Rédacteur** : il écrit ses articles et vous les relisez avant publication ;
   - **Rédacteur autonome** : il écrit et publie lui-même ses articles ;
   - **Administrateur** : il peut tout faire (les personnes, les réglages, les fonctions) ; à réserver aux personnes de confiance.
3. Si besoin, **Plus d’options** permet de limiter la personne à certaines catégories. Sans case cochée, elle écrit dans toutes les catégories.
4. Choisissez **Envoyer l’invitation**. La personne reçoit un e-mail avec un lien, valable 7 jours et utilisable une seule fois : elle y choisit elle-même son identifiant et son mot de passe (saisi deux fois), puis son compte est créé et elle est connectée.

Si le site n’envoie pas encore d’e-mails (Configuration → E-mail), ou si l’envoi échoue, l’invitation existe quand même : l’écran **Invitation prête** affiche le lien à copier avec **Copier le lien**. Ce lien n’est affiché qu’une fois ; copiez-le tout de suite pour le transmettre vous-même. Dans la liste **Invitations en attente**, **Renvoyer** remplace l’ancien lien par un nouveau et **Annuler** supprime l’invitation.

La liste des personnes indique le rôle et la **dernière visite** de chacune. Pour changer un rôle, ouvrez la fiche de la personne, choisissez le rôle puis **Appliquer ce rôle** : cela remplace ses réglages détaillés. Un compte dont les droits ne correspondent à aucun des trois rôles s’affiche **Sur mesure** ; P3 ne le modifie jamais de lui-même. Pour une personne qui a oublié son mot de passe, **Lui envoyer un lien pour changer son mot de passe** produit un lien valable 7 jours, à copier si l’e-mail ne part pas.

Les réglages fins (relecture obligatoire ou publication directe, catégories, autres droits) restent disponibles dans la fiche, sous **Réglages avancés : droits détaillés sur les articles**. **Créer un compte à la main (réglages avancés)** reste possible pour les cas particuliers. Retirer l’accès d’une personne supprime son compte ; ses articles restent en ligne sous son nom. P3 refuse de retirer le dernier administrateur ou votre propre compte.

Depuis la 1.4.0, on se connecte avec son identifiant **ou** son adresse e-mail (insensible à la casse). Une adresse ne peut appartenir qu’à un seul compte.

## Le mot de passe pour les gestes sensibles (P3 1.5.0)

Consulter est libre : toutes les pages de la Configuration s'ouvrent sans mot de passe, y compris Santé du site et Mettre à jour. En revanche, tout **envoi** depuis la Configuration (enregistrer l'identité du site, les e-mails, un thème, le menu, les réglages d'une fonction, installer ou retirer un module, vider la corbeille, installer une mise à jour…) ouvre une fenêtre qui demande votre mot de passe. Il est demandé **pour ce geste seulement** : rien ne reste ouvert ensuite, il n'y a plus de bandeau rouge ni de délai de 15 minutes. Si le mot de passe est faux, la fenêtre reste ouverte et ce que vous aviez saisi n'est pas perdu.

Le mot de passe est aussi demandé, à chaque fois, pour supprimer un compte, donner ou retirer le rôle d'administrateur, et inviter un administrateur. L'assistant « Me guider » le demande une seule fois, sur son récapitulatif. Chaque confirmation, réussie ou non, est inscrite dans le journal d'audit. Il n'y a pas de super-administrateur : tout administrateur peut confirmer. Un ancien lien vers « Mode intervention » ramène au tableau de bord. Cette fenêtre a besoin de JavaScript ; sans lui, un geste sensible est refusé et rien n'est modifié.

### Réglages en attente

Dans Identité du site, Référencement, E-mails, Thème, ainsi que dans les réglages de la messagerie, des statistiques, des produits recommandés, de l'accueil, des articles (menu et affichage) et de la corbeille, et pour activer ou désactiver un module ajouté, **Enregistrer** ne change rien sur le site : la modification est mise de côté pour vous seul (« En attente de validation » sous le champ) et un bandeau violet vous le rappelle. Quand vous avez fini, ouvrez **Voir et valider** : la page récapitule l'ancienne et la nouvelle valeur de chaque réglage. Vous pouvez retirer une ligne, tout abandonner (sans mot de passe) ou **tout valider d'un coup** avec votre mot de passe. Si un autre administrateur a modifié le même réglage entre-temps, la page le signale : vérifiez la valeur actuelle avant de valider. Une valeur invalide est refusée dès l'enregistrement.

Chaque utilisateur modifie ensuite ses propres informations depuis la page de son compte. Pour changer son adresse e-mail ou son mot de passe, il doit saisir son mot de passe actuel : quelqu’un qui utiliserait une session restée ouverte ne peut donc pas s’approprier le compte. Une adresse déjà utilisée par un autre compte est refusée, y compris quand l’administrateur crée ou modifie un compte : chaque compte doit avoir sa propre adresse pour pouvoir retrouver son mot de passe. Chaque changement d’adresse ou de mot de passe est inscrit dans le journal d’audit.

Avec la relecture obligatoire, le rédacteur peut demander la publication directement depuis le formulaire ou plus tard depuis la liste des brouillons. Avec la publication directe, il peut aussi corriger ses propres articles déjà publiés. Vérifiez les catégories accessibles et les autres droits accordés dans cette fiche.

## Relire un article

Dans **Rédaction → Articles**, utilisez **Voir les demandes** ou filtrez les articles sur **En attente de relecture**. Ouvrez l’article et vérifiez son aperçu si nécessaire. Dans la liste, **Accepter et publier** met en ligne la version associée à cette liste. Si l’article a changé entre-temps, P3 refuse l’action et vous invite à recharger la liste et à relire la version actuelle. Cette vérification s’applique aussi au retour pour correction. **Renvoyer pour correction** demande un commentaire et remet l’article en brouillon. Le rédacteur pourra soumettre une nouvelle version.

**Publier à une date prévue** : indiquez la date et l’heure de parution puis **Programmer**. L’heure est celle du fuseau réglé dans **Identité du site** (détecté automatiquement si rien n’est choisi). Le contenu paraît à la première visite après l’heure prévue ; aucune tâche planifiée n’est à installer. Les actualités demandées en relecture se traitent de la même façon dans **Actualités**.

## E-mails de relecture

Quand un rédacteur demande la publication, chaque administrateur qui a une adresse reçoit un e-mail avec un lien. Pour ne plus les recevoir : **Mon compte → E-mails**. L’auteur est prévenu quand son texte est publié, programmé ou renvoyé. Les liens sont construits avec l’adresse du site réglée dans **Identité du site** : sans elle, les messages n’en contiennent pas.

Dans **Configuration → E-mails**, **M’envoyer un e-mail d’essai** vérifie l’envoi vers l’adresse de votre compte. P3 sait si le serveur a accepté le message, pas s’il est arrivé. Un refus, ou un expéditeur manquant, apparaît dans **À faire** et dans **Santé du site**.

L’accueil de l’administration montre aussi les visites des 7 derniers jours et l’article le plus lu, quand les statistiques sont actives.

## Installer une mise à jour

1. Sauvegardez les fichiers du site et la base SQLite. Conservez une copie hors de l’hébergement et repérez les règles HTTP propres au site.
2. Ouvrez **Configuration → Mises à jour**. Si P3 propose une version, lancez l’installation et attendez son résultat.
3. Contrôlez la version affichée dans Santé du site, puis vérifiez l’accueil, un article et la connexion au back-office. Réouvrez les formulaires commencés avant la mise à jour.

Les fonctions et les thèmes se mettent à jour sur le même écran : **Mettre à jour** pour un seul, ou **Tout mettre à jour**. La demande attend ensuite votre validation avec votre mot de passe.

Si la vérification des mises à jour est indisponible, notez le message exact. En cas de refus lié à la signature ou à la clé, vérifiez la distribution avec la [procédure de signature](../SIGNED-RELEASES.md#vérifier-une-distribution-téléchargée).

## Récupérer un contenu supprimé

Un article, une actualité, une catégorie ou une série que l’on supprime va à la corbeille. Juste après, le message propose **Annuler**. Plus tard, ouvrez **Administration → Récupérer un contenu supprimé** (un rédacteur qui peut supprimer ses articles retrouve les siens dans Rédaction) : chaque ligne indique qui a supprimé, quand le contenu sera effacé et s’il reviendra en ligne ou en brouillon. Un article retrouve sa série, ses articles liés, son sommaire et ses produits affiliés. Si son ancienne adresse a été reprise, il en reçoit une nouvelle, annoncée à l’écran. **Effacer définitivement** et **Vider la corbeille** demandent votre mot de passe. La durée de conservation se règle dans **Configuration → Protéger les contenus**.

Un rédacteur qui peut supprimer ses articles y retrouve ceux qu’il a lui-même supprimés.

## Revenir à une version précédente

Dans un article ou une actualité, **Versions précédentes** liste les enregistrements passés. **Lire** les montre sans rien changer ; **Restaurer cette version** reprend le texte et les images. L’état, l’adresse, la catégorie et les dates de publication ne changent pas ; la version remplacée reste dans la liste.

## Remettre le site à une date antérieure

Dans **Configuration → Protéger les contenus → Remettre le site à une date antérieure**, choisissez le point voulu et cliquez sur **Revenir à cette date**. Tout ce qui a été écrit ou reçu depuis cette date disparaît du site : articles, messages, comptes. L’état actuel est d’abord gardé comme point de retour.

Si un écran 503 empêche l’accès au back-office après une interruption, utilisez la [procédure de reprise par FTP ou depuis le panneau de l’hébergeur](installation-et-maintenance.md#reprendre-un-site-bloqué-en-maintenance).

## Aider les rédacteurs

Transmettez le [guide du rédacteur](guide-redacteur.md) avec l’adresse de connexion et indiquez si leur compte publie directement ou passe par une relecture.


## Gérer les téléchargements

Dans **Administration → Téléchargements**, vous pouvez déposer un fichier
et le publier directement sur la page Téléchargements. Choisissez
**Sans catégorie** dans le formulaire pour l’afficher sur cette page.
Un fichier associé à une catégorie apparaît sur la page de cette catégorie.

## Auteur et dates sous le titre des articles

Dans Configuration, ouvrir **Menu et affichage des articles**, rubrique **Auteur et dates sous le titre**. Trois interrupteurs règlent séparément l’affichage de l’auteur, de la date de publication et de la date de mise à jour. Si le champ Auteur d’un article est vide, P3 affiche l’auteur par défaut de Configuration › Référencement et partages, ou à défaut le nom du site. La date de mise à jour n’apparaît que si un rédacteur l’a signalée en enregistrant un article déjà publié ; les corrections ordinaires ne la changent pas si la case est décochée.

## Compte X du site

Dans Configuration › Référencement et partages, le champ **Compte X du site** est facultatif. Saisissez le nom du compte (par exemple `UniversGuitare`, avec ou sans @, 15 caractères au plus : lettres, chiffres et tiret bas). Il alimente la balise `twitter:site` des cartes X ; laissé vide, la balise n’est pas émise. P3 ajoute aussi, sans réglage, la langue du site (`og:locale`), le texte alternatif et les dimensions de l’image de partage, ainsi que les dates de publication et de mise à jour des articles. L’image par défaut reste celle déjà configurée.

## Organiser les articles

Dans Administration, ouvrir **Organiser les articles**. Cette page-menu donne accès aux catégories, aux séries et à l’ordre des articles. Le menu latéral conserve une seule entrée pour ces fonctions ; le fil d’Ariane permet de revenir à leur page-menu. Les anciennes adresses restent utilisables. La rédaction et la relecture restent accessibles depuis Rédaction selon les droits existants.

## Site de départ et pages (1.7.2)

Un site neuf propose à la première connexion des pages en brouillon, un menu, un pied de page et un accueil selon l’activité ; « Plus tard » et « Je construis mon site moi-même » restent possibles. Les pages se gèrent dans Rédaction → Pages. Les guides de P3 sont dans **Aide** ; l’administrateur peut retirer du site ceux restés tels que livrés.

## Gérer les modules

**Configuration → Régler les services → Gérer les fonctions** liste les fonctions installées, avec pour chacune ce qu’elle apporte et ce que change sa désactivation. Les termes « fonction » et « module » désignent la même chose.

Les thèmes se choisissent en galerie, avec une image de chaque. **Essayer sur mon site** montre votre site avec un autre thème à vous seul ; les visiteurs continuent de voir le thème actuel jusqu’à ce que vous validiez le changement. En dessous, **Autres thèmes disponibles** montre les thèmes officiels que vous n’avez pas, avec un bouton **Installer**. **Supprimer** retire un thème inutilisé (pas celui du site) après votre mot de passe ; une copie est gardée et se récupère dans la partie webmaster de l’écran des thèmes.

La liste donne les modules installés. Chaque module peut être activé ou désactivé ; un module désactivé ne contribue plus à rien : ses pages publiques, son administration, la recherche, le plan du site, `llms.txt` et les flux ne le montrent plus. Ses données et ses réglages restent intacts.

- **Installer** : sous **Fonctions disponibles**, ou importez le ZIP du module. Avant toute installation, P3 contrôle automatiquement le module. Les fautes graves (manifeste invalide, fichier exécutable interdit, erreur de syntaxe PHP, table du moteur réutilisée, etc.) le **refusent**, avec le nom du fichier en cause ; les points douteux (appel risqué, écriture hors du dossier du module, texte non traduit…) sont **signalés** sans bloquer l'installation. Les mêmes règles valent pour un ZIP manuel et pour le catalogue.
- **Mettre à jour** : bouton **Mettre à jour** sur la ligne, ou réimport du ZIP d'une version plus récente. La fiche de la fonction permet ensuite de **revenir à la version précédente** (les fichiers, pas vos contenus). La version ne peut pas reculer et le contrôle de conformité s'applique de la même façon.
- **Désactiver** : l'interrupteur de la liste. Réversible à tout moment.
- **Désinstaller** : un seul écran vous demande ce que deviennent les données du module : **« Désinstaller et garder mes données »** (elles reviennent si vous réinstallez le module) ou **« Désinstaller et tout supprimer »** (une copie de sécurité de la base et des réglages du module est faite juste avant, dans `var/private/module-data` ; seules les trois dernières copies sont gardées). Rien n'est à saisir. Seul ce qui appartient au module est supprimé : la configuration du site et les données des autres modules ne sont jamais touchées.

Les modules livrés avec le moteur (Articles, Accueil, Recherche, Menu) se désactivent mais ne se désinstallent pas. Les journaux d'audit et d'application appartiennent au moteur : aucun module ne les supprime. Voir le [contrat des modules](contrat-modules.md).
