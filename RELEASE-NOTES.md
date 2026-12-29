# P3 1.7.5 — des interrupteurs dans l’administration

**État** : publiée le 29 décembre 2026 (PR #171 et #172, `6702d93`).

- **Interrupteurs** : ce qui s’allume ou s’éteint (réglages, fonctions, options d’un article, d’un album ou d’une date) se présente comme un interrupteur, sur ordinateur et sur téléphone. Les cases à cocher restent pour choisir dans une liste et pour confirmer une suppression.
- **Pas encore enregistré** : cette mention apparaît à côté d’un interrupteur que l’on vient de changer, jusqu’à l’enregistrement.
- **Un lien de mot de passe ou d’invitation ouvert en étant déjà connecté** ne renvoie plus à l’accueil sans explication : P3 indique le nom du compte ouvert et propose de se déconnecter pour ouvrir le lien. Celui-ci n’est pas consommé.
- Les liens de l’aide vers les pages pour développeurs mènent à <https://p3cms.org>, la nouvelle adresse du site de P3.

## À savoir pour ce passage

- Aucune donnée ne change. Les fonctions déjà installées reçoivent les interrupteurs sans mise à jour.
- Articles 1.6.13 et Protection des contenus 1.0.5 : textes d’aide seulement. Authentification interne 1.0.2.

# Newsletter 1.0.2 — liste collée envoyée tout de suite

**État** : publiée le 26 décembre 2026 (PR #166, `531b877` ; liste officielle n° 18).

- Les adresses ajoutées dans **Abonnés** reçoivent leur confirmation immédiatement (dans la limite des plafonds d’envoi) ; le message indique ce qui reste à envoyer.

# Newsletter 1.0.1 — confirmation immédiate

**État** : publiée le 26 décembre 2026 (PR #164, `f80e97e` ; liste officielle n° 17).

- L’e-mail de confirmation part dès l’inscription. S’il est refusé, **Abonnés** le dit et la personne peut redemander (un quart d’heure après un envoi réussi).
- Les réglages et « Vérifier mes envois » sont dans **Configuration** ; les changements attendent la validation.
- Écriture réservée aux administrateurs et aux rédacteurs en publication directe.

# Newsletter 1.0.0 — écrire à ses abonnés

**État** : publiée le 26 décembre 2026 (PR #162, `5b9dca0` ; liste officielle n° 16). Essai d'envoi réel à faire.

- **Inscription confirmée par e-mail** (page `newsletter.html`, formulaire facultatif au bas des pages) et désinscription en un clic.
- **Lettres** écrites avec l’éditeur de P3, avec insertion d’articles, d’actualités et d’événements, aperçu et essai à soi-même.
- **Envoi par lots** dans les limites de l’hébergeur, par tâche planifiée facultative ou pendant que l’écran de suivi est ouvert.
- Base de données séparée : un retour à une date antérieure ne réinscrit personne. Aucun suivi des ouvertures ni des clics.
- Fonction facultative ; demande P3 1.7.4.

# P3 1.7.4 et Galerie 1.0.0 — albums d’images et réponses repliables

**État** : publiée le 26 décembre 2026 ([v1.7.4](https://github.com/portix1/P3/releases/tag/v1.7.4)) ; la Galerie est dans la liste officielle n° 15.

- **Galerie** (fonction facultative) : des albums d’images avec titre et texte pour chacune, une photothèque séparée, une page « Galerie », des albums affichés sous une page ou un article, une visionneuse au clavier et au doigt, une zone « Derniers albums » sur l’accueil et la recherche.
- **Réponses repliables** : une case sur les pages ; chaque grand titre devient une question que l’on ouvre. Cochée d’office avec le modèle « Questions fréquentes ».
- **Images redressées** : une photo marquée « à tourner » ne s’affiche plus couchée, et une très grande image est réduite par le navigateur avant l’envoi.
- **Éditeur de thème** : l’onglet « Style général » s’ouvre avec tous les thèmes et la palette « Origine » montre les couleurs d’origine.

## À savoir pour ce passage

- Schéma 29 (colonne `folded` des articles). Les pages existantes ne changent pas.
- Les images de la galerie (`var/uploads/galerie`) ne sont pas copiées dans les points de retour : les copier par FTP.
- Articles 1.6.12, Accueil 1.3.4, Médiathèque 0.1.7, Protection des contenus 1.0.4. Galerie 1.0.0 demande P3 1.7.4.

# Actualités d’autres sites 1.0.1 — rangée dans Administration

**État** : publiée le 25 décembre 2026 (choix de Marc, PR #153, `b089bb2` ; liste officielle n° 13).

- « Afficher les actualités d’autres sites » passe du menu Rédaction au menu Administration : choisir les sites suivis relève de la gestion du site, pas de l’écriture. L’adresse, les sites déjà ajoutés et la page publique ne changent pas.
- Fonctionne dès P3 1.6.4 ; aucune nouvelle version de P3 n’est nécessaire.

# P3 1.7.3 — reconnaître son site, rendez-vous réguliers, vieux messages effacés

**État** : publiée le 25 décembre 2026 (release `v1.7.3`, `f7cedc8` ; Contact 1.2.0 et Agenda 1.1.0 aussi dans la liste officielle n° 14).

- **Reconnaître son site** : le back-office affiche le nom du site en grand, avec sa couleur et son icône, aussi sur l’onglet du navigateur. L’icône se choisit dans « Identité du site » ; sans elle, P3 reprend `favicon.ico`, sinon l’initiale du site.
- **Des rendez-vous qui reviennent** (Agenda 1.1.0) : chaque semaine, toutes les deux semaines ou chaque mois, les séances s’ajoutent d’un coup.
- **Les vieux messages de contact s’effacent** (Contact 1.2.0) : voir ci-dessous.

## À savoir pour ce passage

- **Des messages disparaissent sur les sites existants.** À la première ouverture de « Lire les messages », toute conversation **lue** sans activité depuis **365 jours** (boîte de réception, archives et clôturées) passe dans la corbeille. Elle reste récupérable **30 jours**, puis elle est effacée pour de bon à une ouverture suivante. Les conversations non lues restent. La durée se règle dans « Régler le formulaire de contact » ; 0 garde tout. Pour une autre durée, réglez-la et validez la tâche avant d’ouvrir les messages : la page des réglages, elle, ne déclenche rien.
- Aucune migration de schéma. Contact 1.2.0 demande P3 1.7.3.

# Actualités d’autres sites 1.0.0 — les nouvelles des sites que vous suivez

**État** : publiée le 25 décembre 2026 (PR #151, `c0fc804` ; liste officielle n° 12). Constaté par Marc avec un vrai site suivi le même jour.

- Donnez l’adresse d’un site : P3 trouve ses actualités, vous les montre, puis les affiche dans une page et, si vous voulez, sur l’accueil. Titre, date, début du texte et lien vers l’original.
- La liste se met à jour seule, au plus une fois par heure, quand quelqu’un visite la page ou l’accueil. Si l’autre site est en panne, les dernières nouvelles lues restent.
- Fonction facultative, dix sites au plus. Demande P3 1.6.4 et l’extension PHP cURL.
- Avec le prochain P3, la page est proposée dans le choix des pages du menu ; d’ici là, son adresse `flux.html` se tape.

# P3 1.7.2 — des pages et un site de départ

**État** : publiée le 25 décembre 2026 (release `v1.7.2`, `118e04b`).

- **De vraies pages**, sans auteur, date ni catégorie, avec des modèles (équipe, horaires, tarifs, questions fréquentes, mentions légales, vie privée). Les passages à compléter sont signalés avant publication. Un article peut être transformé en page. Menu et pied de page les proposent ; un lien vers une page non publiée reste caché.
- **Un site de départ** : à la première connexion d’un site neuf, P3 demande ce que vous voulez présenter et prépare pages en brouillon, menu, pied de page et accueil. Les installations neuves ne reçoivent plus les guides ni les actualités d’exemple.
- **Pied de page sur téléphone** : il ne déborde plus à droite quand il contient des liens.
- **Aide** : les guides de P3 se lisent dans l’administration ; ceux restés tels que livrés peuvent être retirés du site.

## À savoir pour ce passage

- Schéma 28 (colonne « kind » des articles). Les sites existants gardent leur contenu et ne voient pas le site de départ.
- Articles 1.6.11, Accueil 1.3.3, Menu 1.0.4, Bas de page 1.0.3.

# P3 1.7.1 — deux corrections et guides du développeur à jour

**État** : publiée le 25 décembre 2026 (release `v1.7.1`, `3f6eb7a`). Le nouveau `.htaccess` a été posé sur p3.universguitare.be le même jour : les quatre adresses y répondent, l’erreur 500 a disparu.

- **`robots.txt`, `sitemap.xml`, `feed.xml` et `llms.txt` en erreur 500** sur certains hébergements mutualisés (sous-domaines LWS), quand P3 est installé à la main : le fichier `.htaccess` trouve maintenant le dossier web du site au lieu d’utiliser une adresse relative. Les pages d’un site placé dans un sous-dossier sont corrigées aussi.
  **Site déjà installé** : une mise à jour ne remplace jamais le `.htaccess` de la racine, car il peut contenir des réglages de l’hébergeur. Si `robots.txt` répond par une erreur, remplacer ce fichier par celui de l’archive 1.7.1, en gardant ses propres lignes. Un site créé par l’installeur autonome n’est pas concerné.
- **Une tâche refusée n’est plus annoncée « Effectuée »** : quand la page refuse la tâche (ZIP de thème ou de fonction refusé, confirmation fausse…), la liste affiche « Non effectuée » et la raison.

## Guides du développeur

- Les trois guides « Guide du développeur » livrés avec P3 décrivaient les versions 0.7 et 0.8. Ils décrivent maintenant la 1.7 : structure et fonctionnement, développer un module (tutoriel complet avec un module essayé), avec l’aide d’une IA.
- Deux guides nouveaux : **Référence d’un module** et **Créer un thème**.
- Sites existants (schéma en version 27) : un guide resté tel que livré est remplacé ; un guide modifié par le site n’est pas touché. Les deux nouveaux sont ajoutés seulement si le site a gardé au moins un des trois anciens tel quel, et ils en reprennent l’état, publié ou brouillon.
- Un site créé en anglais ne reçoit toujours pas de guides.
- Les textes viennent d’une seule source, `sites/vitrine/manuel.md` (`python3 sites/vitrine/build.py --moteur`).

# Nouvelles de GitHub 1.1.0 — bouton « Actualiser »

Fonction propre au site <https://p3.universguitare.be>, absente de l’archive de P3.

- La page des nouveautés interroge GitHub au plus une fois par quart d’heure, au lieu d’une fois par heure.
- Un administrateur connecté y trouve un bouton « Actualiser », au plus une fois par minute pour tout le site. Les visiteurs ne le voient pas.

# Vitrine P3 1.1.1 — les pages et le site de départ

Thème du site <https://p3.universguitare.be>. L’accueil annonce les nouveautés de P3 1.7.2 : les pages parmi ce qui est toujours là, « Écrire des pages » dans l’espace Rédaction, et le site de départ après l’installation.

# Vitrine P3 1.1.0 — pour les responsables et les hébergeurs

Demande de Marc du 25 décembre 2026 : convaincre aussi la personne qui choisit pour un club, une association ou un cabinet, et les hébergeurs.

- Accueil : une partie « à chacun son P3 » montre les mêmes fonctions, allumées ou éteintes selon l’activité.
- Deux pages nouvelles, liées depuis le pied de page : « Choisir P3 pour votre organisation » et « Proposer P3 à vos clients ».
- Aucun hébergeur n’est nommé sur le site.

# Vitrine P3 1.0.3 — accueil sans « Fait à deux »

Retour de Marc du 25 décembre 2026 : la partie « Fait à deux » est retirée de l’accueil. Le lien vers le code source reste dans le pied de page.

# Vitrine P3 1.0.2 — en-tête bleu partout

Retour de Marc du 25 décembre 2026 sur p3.universguitare.be : l’en-tête n’était bleu que sur l’accueil.

- L’en-tête prend la couleur principale sur toutes les pages, et son fond et son texte se règlent dans l’éditeur.
- Nouveau réglage « Fond des encadrés » ; l’onglet « Style général » s’ouvre de nouveau avec ce thème.
- Le pied de page reste lisible quand ses colonnes de liens sont remplies.

# Thèmes Six Cordes réglables (liste officielle n° 11)

**État** : publiée le 24 décembre 2026 (thèmes fusionnés par la PR #135, `aaf77b9`). Les sept thèmes ont été installés depuis la liste en ligne sur un site d’essai.

Demande de Marc du 24 décembre 2026. Toute la famille Six Cordes peut maintenant être personnalisée avec l’éditeur de thème de P3 1.7.0 ; le moteur ne change pas.

- **Six Cordes Orange, Scène et Surf 0.1.2**, **UX Clair 0.1.11**, **Six Cordes 0.1.4** et **Lecture 0.1.14** deviennent réglables. Ils demandent P3 1.7.0.
- **UX Clair (évolution) 0.1.21** : la police des titres choisie s’applique aussi aux titres dans les articles.
- Sans réglage, leur affichage ne change pas (7 pages comparées à 375, 768 et 1440 px).
- Six Cordes et Lecture gardent leurs polices : elles ne sont pas encore réglables.

# P3 1.7.0 — personnaliser son thème

**État** : publiée le 24 décembre 2026 (release `v1.7.0`, `7701a01`). Liste officielle n° 10 en ligne avec Carnet 0.1.2 et Six Cordes UX Clair (évolution) 0.1.20.

- Dans la galerie des thèmes, « Personnaliser » ouvre un éditeur sur le vrai site : clic sur une partie ou liste des parties, couleurs, polices, dispositions, images, textes du thème et quelques mots de P3, tailles ordinateur, tablette et téléphone, annuler et rétablir, « Avant ».
- Brouillon enregistré tout seul et visible du seul administrateur, « Essayer » sur tout le site, publication avec le mot de passe par la file des tâches, retour à la version précédente ou au thème d’origine.
- Seules les différences sont enregistrées : les thèmes restent mis à jour, et un réglage changé des deux côtés est signalé. Un texte illisible (contraste sous 3) n’est pas publié.
- Thèmes réglables : **Carnet 0.1.2** et **Six Cordes UX Clair (évolution) 0.1.20**. Sans réglage, leur affichage est identique, à une exception voulue : avec « Carnet », le menu de pied de page était illisible (liens blancs sur fond clair), c’est corrigé.
- **Médiathèque 0.1.6** (la conversion WebP met aussi à jour les images des thèmes personnalisés).
- Schéma en version 26 (table des versions de thème, guide d’administration complété s’il était resté tel que livré). Polices SIL OFL livrées dans `var/editor/fonts/`.
- [Rendre un thème réglable](docs/theme-editeur.md), [plan technique](docs/plan-technique-editeur-theme.md).

# P3 1.6.6 — les mises à jour annoncées dès le tableau de bord

**État au 24 décembre 2026** : **publiée** (release `v1.6.6`, code `b963d56`, CI verte ; [PR #130](https://github.com/portix1/P3/pull/130) ; archive signée par Marc, empreinte et signature vérifiées).

- Le tableau de bord pouvait annoncer « À jour » pendant six heures après la publication d’une version : il réutilisait la dernière réponse. Il redemande maintenant à la première visite après chaque connexion, puis quand la réponse a plus d’un quart d’heure.
- Une vérification qui échoue s’affiche « Vérification impossible pour le moment », jamais « À jour ». La page s’affiche quand même ; pendant une panne, un nouvel essai a lieu au plus toutes les dix minutes, ainsi qu’à chaque connexion.
- L’installation reste manuelle, avec le mot de passe. Aucun changement de schéma ni de module.

# P3 1.6.5 — les événements dans la recherche

**État au 24 décembre 2026** : **publié** (release `v1.6.5`, liste officielle n° 9).

- Les événements publiés apparaissent dans la recherche du site, ceux à venir avant les anciens, avec un choix « Événements » dans le filtre (**Recherche 1.0.10**, **Agenda 1.0.1**).
- Un module peut fournir des contenus à la recherche ([contrat 1.4](docs/contrat-extension-1-4.md)).
- Thème **Sidebar droite 0.1.2** : un accueil composé n’est plus réduit à une colonne d’une lettre sur ordinateur.
- Schéma en version 25 : guide d’administration complété pour l’agenda, s’il était resté tel que livré.

# P3 1.6.4 — module Agenda

**État au 24 décembre 2026** : **publié**. Release `v1.6.4` (code `19a0b68`, CI verte, [PR #126](https://github.com/portix1/P3/pull/126)), archive signée par Marc, empreinte et signature vérifiées. Agenda 1.0.0 et Contact 1.1.6 sont en ligne par la liste officielle n° 8 (P3-Extensions `5fa1070`), installation essayée depuis cette liste sur un site neuf.

- Nouveau module facultatif **Agenda 1.0.0** : événements avec séances ou période, archives, fichier d’agenda, lien vers une carte, lien de billetterie ou de contact ([détail](var/modules/agenda/README.md)).
- Un module peut fournir une zone à l’accueil composé ([contrat 1.4](docs/contrat-extension-1-4.md)).
- Une page publiée garde son adresse face au préfixe d’un module facultatif.
- **Accueil 1.3.2** (zones de module), **Contact 1.1.6** (sujet et message préparés par un lien, saisie gardée après une erreur), **Médiathèque 0.1.5** (la conversion WebP met aussi à jour les images des événements).

# Thèmes Six Cordes — images d’actualités entières

**23 décembre 2026** : Six Cordes UX Clair (évolution) 0.1.19 ; Orange, Scène et Surf 0.1.1. Publication par la liste officielle n° 7. Le moteur reste en 1.6.3.

- Dans l’accueil, l’image d’une actualité s’affiche en entier, sur fond blanc si elle n’a pas le format de la vignette : les logos larges ne sont plus coupés. Les photos des articles restent recadrées.
- Six Cordes UX Clair (évolution), sur téléphone : un logo large laisse la place au titre.

# P3 1.6.3 — image principale des actualités

**État au 23 décembre 2026** : **publiée** (release `v1.6.3`, code `cd8e05d`, CI verte ; [PR #121](https://github.com/portix1/P3/pull/121) ; archive signée par Marc, empreinte et signature vérifiées) et installée sur Univers Guitare le même jour, images visibles dans l’accueil.

- Le formulaire d’une actualité propose « Image principale (Google et partages) », comme celui d’un article : import depuis l’ordinateur, médiathèque ou chemin. Sans image choisie, Google et les partages reprennent la première image de l’actualité, comme avant.
- **Accueil 1.3.1** : cette image s’affiche à côté de l’actualité dans la zone « Actualités » de l’accueil composé, sauf avec la disposition « texte seul ».
- L’image suit l’aperçu, les versions précédentes et la corbeille. Seules les images du site sont acceptées.
- Actualités 1.0.3 ; Médiathèque 0.1.4 (la conversion des PNG en WebP met aussi à jour cette image).
- Schéma en version 24 : colonne ajoutée à la mise à jour, actualités existantes conservées sans image ; guides restés tels que livrés mis à jour.

# Thèmes Six Cordes Orange, Scène et Surf 0.1.0

**État au 23 décembre 2026** : **publiés** (liste officielle n° 6, P3-Extensions `c0d6306`, signée par Marc ; [PR #120](https://github.com/portix1/P3/pull/120)). [Détail](docs/theme-six-cordes-variantes.md). Le moteur reste en 1.6.2.

- Trois nouveaux thèmes de catalogue : **Orange** (chaud), **Scène** (sombre) et **Surf** (bleu), avec un accueil composé et les pages de rubrique illustrées.
- La grande image et les cartes de rubriques de l’accueil demandent Accueil 1.3.0.

# Thème Carnet 0.1.1 — beau aussi sans photos (liste n° 5)

**État au 23 décembre 2026** : **publié** dans la liste officielle n° 5. Motifs dessinés à la place des images manquantes et bandeau d’accueil par défaut. Aucun changement de module, de schéma ni de contenu.

# Thème Six Cordes UX Clair (évolution) 0.1.18

**État au 23 décembre 2026** : **publié** (liste officielle n° 6, P3-Extensions `c0d6306`, signée par Marc ; [PR #120](https://github.com/portix1/P3/pull/120)). [Détail](docs/theme-six-cordes-0-1-18.md). Le moteur reste en 1.6.2.

- Pages de rubrique illustrées, barre de menu brun sombre, accueil aéré sur ordinateur, nom du compte lisible dans l’en-tête.
- **Articles 1.6.10** : les images des listes d’articles ne se chargent qu’à l’approche de l’écran.

# Modules et thèmes — thème « Carnet » (liste n° 4)

**État au 23 décembre 2026** : **publié** dans la liste officielle n° 4 ([détail](docs/theme-carnet.md)). Le moteur reste en 1.6.2.

- Nouveau thème **Carnet** 0.1.0 (catalogue), pour un site d’articles.
- **Accueil 1.3.0** : grande image d’entrée, cartes de rubriques, série d’articles.
- **Articles 1.6.9** : image en tête d’article et pages de rubrique illustrées avec les thèmes qui le demandent ; rien ne change avec les autres.

# P3 1.6.2 — installer un site avec un seul fichier

**État au 23 décembre 2026** : **publiée** (release `v1.6.2`, `ab6c775` ; [PR #113](https://github.com/portix1/P3/pull/113) ; archive signée par Marc, empreinte et signature vérifiées). L’installeur autonome 1.0.0 est publié dans [P3-Installer](https://github.com/portix1/P3-Installer/releases/tag/v1.0.0) : [télécharger p3-installer.php](https://github.com/portix1/P3-Installer/releases/latest/download/p3-installer.php). Il a été essayé chez LWS sur un sous-domaine, ce qui a demandé les corrections de la [PR #114](https://github.com/portix1/P3/pull/114).

- **Installeur autonome 1.0.0** (`p3-installer.php`, publié à part) : un fichier à déposer dans un dossier vide. Il télécharge la dernière version de P3, vérifie sa signature, installe les fonctions et le thème choisis, crée le site puis s’efface. En français ou en anglais. Des barres montrent l’avancement des téléchargements et de l’installation.
- `install.php` existe désormais en français et en anglais et propose le thème.
- Un site neuf sans le thème Modern n’affiche plus une erreur à l’accueil.
- « Rechercher les mises à jour » relit aussi la dernière version de P3, et la liste des fonctions et des thèmes est relue après une mise à jour du moteur.
- Pas de changement de schéma ni de version des modules.

# P3 1.6.1 — choisir, supprimer et retrouver les thèmes

**État au 23 décembre 2026** : **publiée** (release `v1.6.1`, `b7e28b7`, CI verte ; [PR #111](https://github.com/portix1/P3/pull/111) ; archive signée par Marc, empreinte et signature vérifiées) et installée sur Univers Guitare le même jour.

- Les thèmes pas encore installés sont montrés avec une image, à côté du bouton **Installer** (l’image vient de la liste officielle, en ligne depuis la n° 3).
- Un thème inutilisé peut être **supprimé** depuis l’écran du choix ; la demande attend le mot de passe et une copie permet de le récupérer. Le thème utilisé ne peut pas être supprimé.
- Quand une mise à jour de thème est refusée, le message nomme le fichier en cause.
- Pas de changement de schéma ni de version des modules.
- **Connu** : « Rechercher les mises à jour » relit la liste des fonctions et des thèmes mais pas la dernière version de P3, gardée six heures. Correction prévue.

# P3 1.6.0 — fonctions et thèmes mis à jour séparément

**État au 23 décembre 2026** : **publiée** (release `v1.6.0`, `42ee750`, CI verte ; [PR #108](https://github.com/portix1/P3/pull/108) ; archive signée par Marc, empreinte et signature vérifiées) et installée sur Univers Guitare le même jour. La première liste officielle des fonctions et des thèmes (n° 1) est en ligne dans [P3-Extensions](https://github.com/portix1/P3-Extensions).

- **Versions** : P3 1.6.0, modules inchangés par rapport à la 1.5.9. Schéma 23 (guide des mises à jour). Cinq thèmes reçoivent une vignette et un nouveau numéro de version (catalogue).

## Pour les personnes qui s’occupent du site

- **Mettre à jour** ou **Installer** une fonction ou un thème en un clic, puis **Tout mettre à jour** ; la demande attend votre validation par mot de passe.
- Une fonction mise à jour peut **revenir à la version précédente** (les fichiers, pas la base).
- Une mise à jour de P3 ne fait plus reculer un module plus récent et ne remet plus les fichiers d’un module supprimé.
- Les sites neufs ne reçoivent plus les thèmes Six Cordes et Univers Guitare : ils s’installent depuis la liste officielle. Les sites existants les gardent.
- Tant que la liste officielle n’est pas publiée, P3 affiche « La vérification a échoué » pour les fonctions et les thèmes, et fonctionne normalement.

## À savoir pour ce passage

C’est l’ancien moteur 1.5.9 qui installe la 1.6.0 : il remplace une dernière fois tous les modules et remet les fichiers d’un module supprimé (sans le réactiver).

## Technique

- Liste signée (`catalogue.json`, RSA, même clé que le moteur) lue dans `portix1/P3-Extensions`, avec anti-retour (`var/sys/catalogue-state.json`) et cache `var/private/extension-catalogue/`.
- Sauvegardes de modules dans `var/private/module-packages/` (trois par module), exclues des points de restauration. Verrou de mise à jour commun au moteur, aux modules et aux thèmes.
- Outils : `tools/build_catalogue.py`, `tools/build_theme.py`, `tools/check_catalogue.php`.
- **Limites** : le renommage de dossier sous Windows avec un fichier ouvert n’a pas été vérifié sur un poste. L’installation réelle depuis le dépôt public sera vérifiée après la publication du premier catalogue.

# P3 1.5.9 — fin du back-office

**État au 23 décembre 2026** : **publiée** (release `v1.5.9`, `1b9e658`, CI verte ; [PR #104](https://github.com/portix1/P3/pull/104) et #103 ; archive signée par Marc, empreinte et signature vérifiées) et installée sur Univers Guitare le même jour ; Marc confirme « tout est ok ». Testée automatiquement et au navigateur sur un site neuf.

- **Versions** : P3 1.5.9, Articles 1.6.8, Protection des contenus 1.0.3, Affiliation 1.1.9, Contact 1.1.5, Comptes 1.0.1. Schéma 22 (depuis 19) : guides restés tels que livrés (20), relecture et programmation des actualités (21), case d’e-mail de relecture (22). La publication programmée des articles ajoute une colonne à la mise à jour du module Articles.

## Pour les personnes qui s’occupent du site

- **Administration → Récupérer un contenu supprimé** (articles, actualités, catégories, séries), sans mot de passe ; vider la corbeille en demande un. Un rédacteur qui peut supprimer ses articles retrouve les siens dans Rédaction. Ce qu’un administrateur a supprimé, seul un administrateur le récupère.
- **« Annuler »** juste après une suppression, et **Versions précédentes** dans chaque article et actualité.
- « Points de restauration » devient **Remettre le site à une date antérieure**.
- **Thèmes en galerie**, avec **Essayer sur mon site** (visible de vous seul).
- **Gérer les fonctions** dit ce que chaque fonction apporte et ce que change sa désactivation.
- **Écran d’article** recentré sur titre, catégorie, texte et image ; le reste sous **Plus d’options**.
- **Publication programmée** des articles et actualités, dans le **fuseau du site** (nouveau réglage, automatique par défaut).
- **Relecture des actualités** : demander la publication, publier ou renvoyer avec une explication.
- **E-mails** : demande de relecture aux administrateurs (désactivable dans Mon compte), publication, programmation ou renvoi à l’auteur ; e-mail d’essai ; alerte si l’envoi est refusé.
- **Accueil** : « En relecture » et « Programmés » pour le rédacteur ; visites de la semaine et article le plus lu pour l’administrateur.

## Technique

- Route `Admin-trash.html` ; `Admin-safety.html` et `Admin-safety-revisions.html` redirigent. Les tâches déjà en file restent rejouables.
- Interface facultative `Portix\Module\ArticleTrashParticipant` pour les données de module rattachées à un article.
- `var/sys/mail_status.json` (dates seulement) réservé au moteur.
- **Limites** : la parution programmée se fait à la première visite après l’heure. P3 sait si le serveur a accepté un e-mail, pas s’il est arrivé. Si Affiliation est désactivée entre suppression et récupération, les produits de l’article ne reviennent pas.

# P3 1.5.8 — récupérer un article depuis la corbeille

**État au 22 décembre 2026** : **publiée** (release `v1.5.8`, `b843a00`, CI verte ; archive signée par Marc) et installée sur Univers Guitare le même jour. Contrôle public : VERSION 1.5.8, 24 pages du plan du site sans erreur. La récupération est testée automatiquement sur une base neuve ; elle reste à constater en production.

- **Versions** : P3 1.5.8. Versions des modules inchangées. Aucune migration (schéma 19).

## Corrections

- **Défaut.** « Restaurer » un article supprimé échouait toujours, et l'article restait dans la corbeille (présent depuis le 13 novembre 2026). Avec l'effacement automatique, il pouvait ensuite être perdu.
- **Correction.** L'article revient, avec sa note de relecture et la date de sa dernière mise à jour signalée. Les articles déjà dans la corbeille sont récupérables ; ceux que la corbeille a effacés ne le sont pas par ce correctif.
- Une actualité épinglée récupérée depuis la corbeille reste épinglée.
- **Limites inchangées** : la série, les articles liés et le sommaire d'un article supprimé ne reviennent pas encore.
- **Tests** : `tools/smoke_test_content_safety.php` compare toutes les colonnes avant suppression et après récupération.

# P3 1.5.7 — agrandir les images des articles

**État au 22 décembre 2026** : **publiée** (release `v1.5.7`, `c43ddf3`, CI verte ; archive signée par Marc) et installée sur Univers Guitare le même jour. Contrôle public : VERSION 1.5.7, fichiers de l'agrandissement et de l'éditeur identiques au commit, sur « Le truss rod » en largeur téléphone une seule popup par clic (malgré l'ancien script du thème installé), original demandé à l'ouverture seulement, taille réelle au second clic ; 24 pages du plan du site sans erreur. Restent à constater : le toucher et le pincement sur un vrai téléphone, et la case par image dans l'éditeur en production.

- **Versions** : P3 1.5.7. Versions des modules inchangées. Aucune migration (schéma 19).

## Images en grand, pour tous les thèmes (demande de Marc du 22 décembre 2026)

- Dans les articles et les actualités, une petite loupe signale une image dont l'original est au moins 1,3 fois plus grand que l'affichage. Un clic, un toucher ou Entrée l'ouvre presque en plein écran ; un second clic montre la taille réelle, à déplacer à la souris ou au doigt. Légende, Échap, fermeture à côté, « Ouvrir l'image », Ctrl/Cmd + clic conservés.
- L'original n'est demandé qu'à l'ouverture. Le contenu enregistré n'est pas modifié. Sans JavaScript, l'article reste inchangé.
- Une image placée dans un lien vers une page garde son lien. Une image liée à un autre fichier image a toujours la loupe (sa taille n'est pas connue sans le télécharger).
- **Par image** (demande de Marc du 22 décembre 2026) : dans l'éditeur, propriétés de l'image, la case « Permettre d'ouvrir en grand (popup) » est cochée par défaut. Décochée, l'image n'a ni loupe ni popup ; seules ces images portent une marque dans le HTML enregistré (`data-zoom="off"` sur la figure). Le réglage du site, désactivé, l'emporte.
- **Réglage** « Agrandir les images au clic » (Identité du site et assistant), activé par défaut. Aucune migration.
- **Thèmes** : la popup est retirée de Six Cordes Lecture (0.1.12), UX Clair (0.1.9) et UX Clair v018 (0.1.16). Les thèmes déjà installés ne sont pas remplacés par la mise à jour : le moteur neutralise leur ancienne popup.
- **Tests** : `tools/smoke_test_image_zoom.php` ; essais navigateur (ordinateur, téléphone portrait et paysage, clavier, rotation, sans JavaScript, thèmes anciens et nouveaux), à refaire sur un vrai téléphone.

# P3 1.5.6 — titres des encadrés, robot réparti, images de l'accueil sur téléphone

**État au 22 décembre 2026** : **publiée** (release `v1.5.6`, `1485f84`, CI verte ; archive signée par Marc) et installée sur Univers Guitare le même jour ; contrôle public : VERSION 1.5.6, Accueil 1.2.8, Statistiques 2.2.2, éditeur identique au commit, 31 pages du plan du site sans erreur. Les images de l'accueil sur téléphone ont été essayées par Marc sur XAMPP ; les encadrés et le robot réparti sont testés automatiquement ; leur effet reste à constater en production (réenregistrement d'un article à encadrés, prochaine journée de robot réparti).

- **Versions** : P3 1.5.6, Accueil 1.2.8, Statistiques 2.2.2. Aucune migration (schéma 19).

## Titres des encadrés conservés par l'éditeur (demande de Marc du 22 décembre 2026, PR #95)

- **Défaut.** À l'ouverture puis à l'enregistrement d'un article, le titre personnalisé d'un encadré (« En bref »…) était remplacé par le titre standard du type, et deux encadrés voisins du même type étaient fusionnés.
- **Correction.** L'éditeur garde sur chaque ligne le repère de son encadré et son titre. Ces repères ne sont pas enregistrés : le format HTML des articles ne change pas. Aucune migration.
- **Saisie.** L'outil « Insérer ou modifier un encadré » a un champ « Titre (facultatif) » ; vide, le titre standard est utilisé. L'aperçu dans l'éditeur affiche le titre réel.
- **Comportement modifié.** Appliquer un encadré à un paragraphe libre crée un encadré distinct, même à côté d'un encadré du même type ; pour allonger un encadré, sélectionner aussi une de ses lignes, ou appuyer sur Entrée à l'intérieur.
- **Articles déjà abîmés.** La correction ne restaure pas un titre déjà remplacé.
- **Tests** : `tools/test_editor_callouts_browser.cjs` (ajouté à la CI).

## Statistiques 2.2.2 — robot réparti sur plusieurs adresses (demande de Marc du 22 décembre 2026, PR #94)

- Le 20 décembre, environ 150 faux visiteurs sur 368 sont entrés par un lien interne sur 145 pages, une ou deux pages par adresse : la règle par visiteur ne voyait rien.
- À la clôture de chaque journée, une hausse anormale et dispersée des entrées par lien interne fait passer les visites d'une ou deux pages ainsi entrées dans « trafic automatisé probable », articles et accueil compris. Règle et limites : [docs/statistiques-robot-reparti.md](docs/statistiques-robot-reparti.md).
- **Tests** : `var/modules/insights/tests/smoke_test_distributed_traffic.php`.

## Accueil 1.2.8 — images masquées sur téléphone (demande de Marc du 18 décembre 2026, PR #92)

Suggestion issue d'un audit d'Univers Guitare. Essayée par Marc sur XAMPP le 18 décembre 2026 (« ça marche parfaitement »).

- **Nouveau réglage** « Masquer les images sur téléphone » (Configuration › Présenter le site › Régler le tirage et les images de l'accueil, et assistant « Me guider »), désactivé par défaut : rien ne change sur les sites existants tant qu'on ne le coche pas. Il suit la file de validation comme les autres réglages du panneau (déclaré dans `<SettingsPanels>`, clé `hide_mobile_images`).
- **Effet** : sur un écran de 640 px ou moins (même seuil que la grille de l'accueil), les vignettes des zones et l'image de zone ne s'affichent plus ; ordinateurs et tablettes les gardent. Les images étant en chargement différé, le téléphone ne les télécharge pas. Les pages des articles ne changent pas. L'aperçu de Composer l'accueil applique la même règle.
- **Menu** : l'entrée devient « Régler le tirage et les images de l'accueil ».
- **Tests** : `smoke_test_home_http.php` (images présentes par défaut, règle téléphone ajoutée quand le réglage est actif), `smoke_test_config_wizard.php`, `smoke_test_module_settings_declaration.php`, `check_module.php`.

# P3 1.5.5 — partages marqués et provenance Facebook (demande de Marc du 16 décembre 2026)

**État au 16 décembre 2026** : **publiée** (PR #90, `381eefc`, CI verte ; archive signée par Marc) et installée sur Univers Guitare le même jour ; contrôle public : VERSION 1.5.5, Partage 1.0.3, Statistiques 2.2.1, bouton Facebook marqué, canonical sans paramètre. Essayée par Marc sur XAMPP avant fusion. À vérifier dans les jours qui viennent : « Campagnes et liens marqués » et « Réseau social : Facebook » se remplissent ; sinon, le cache ou l'hébergeur retire les paramètres. Constat de Marc sur Univers Guitare : sur 30 jours, « Campagnes et liens marqués » vide et « Réseau social » à un seul visiteur (WhatsApp), alors que des articles sont régulièrement partagés sur Facebook.

- **Boutons de partage marqués (Partage social 1.0.3).** Chaque moyen partage l'adresse canonique suivie de `utm_source=<moyen>&utm_medium=social&utm_campaign=partage` (`facebook`, `whatsapp`, `x`, `linkedin`, `bluesky`, `telegram`, `mastodon` ; copie du lien : `lien-copie` ; partage natif du téléphone : `partage-natif` ; courriel : `utm_medium=email`). Les moyens qui passent par JavaScript (copie, partage natif, Mastodon) reçoivent leur adresse marquée par des attributs `data-share-url-<moyen>`. La balise canonique de la page reste sans paramètre et les Statistiques comptent déjà la page sous son adresse canonique : aucune page distincte par article (vérifié par `smoke_test_home_http.php`).
- **fbclid et navigateur intégré (vérification, Statistiques 2.2.1).** Le code 1.5.4 classait déjà correctement « Réseau social : Facebook » une première page vue avec `fbclid` sans référent ni utm, et avec la signature `FBAN/FBAV/FB_IAB` : vérifié en réel sur une installation de test (requêtes HTTP, comptage en base). Le test HTTP de bout en bout le garde désormais. Si la production n'en montre pas, la cause n'est donc pas la classification : voir la section suivante.
- **Aperçu de lien WhatsApp.** L'agent « WhatsApp/2.x » est le robot qui télécharge la page pour construire l'aperçu dans une conversation ; il comptait comme un visiteur « Réseau social : WhatsApp ». Il est maintenant rangé parmi les robots (le navigateur ouvert depuis WhatsApp n'a pas cette signature).
- **Telegram et Mastodon** reconnus comme réseaux sociaux (référent `t.me`, `utm_source=telegram|mastodon`).
- **Versions** : P3 1.5.5, Partage 1.0.3, Statistiques 2.2.1. Aucune migration.
- **Tests** : `smoke_test_share.php`, `var/modules/insights/tests/smoke_test_sources_and_robots.php`, `smoke_test_home_http.php`.

# P3 1.5.4 — patch du back-office (audit des écrans restants du 15 décembre 2026)

**État au 15 décembre 2026** : **publiée** (release `v1.5.4`, `2002483`, CI verte, PR #88) ; essayée par Marc sur XAMPP, archive signée par Marc. Contenu : « Lots proposés », point 1, du rapport d'audit ; choix A de Marc (« fonction » partout dans l'interface).

- **Suppression d'un article (Y1/R1).** La fenêtre dit enfin « Il est mis à la corbeille » et propose « Mettre à la corbeille » : le correctif B4 de la 1.4.4 n'était jamais visible parce que `includes/lang.php` (chargé après les modules) réécrivait toutes les clés de langue. Cause traitée : un texte déjà posé par un module ou un contrôleur n'est plus écrasé. Test de non-régression dans `smoke_test_home_http.php`.
- **Récapitulatif des tâches (Y2).** Il n'est plus titré ni relié comme « Changer l'identité du site ».
- **Pied de page (R2, R7, Y4).** Chaque lien a des flèches ↑ ↓ et une liste « Colonne » : l'ordre et la colonne se changent au clavier et sur téléphone (le glisser-déposer reste). Vocabulaire unifié : « Pied de page », « Nom », « Page », « Enregistrer le pied de page » ; aides réécrites ; le bouton « + Ajouter un lien » ne déborde plus de sa colonne.
- **Menu (R4, R5, R6).** Le nom d'une entrée existante se modifie (la page et la place sont gardées) ; une entrée cochée « Supprimer » se voit tout de suite ; textes alignés sur la file de validation (plus de « immédiatement repris ») ; le sélecteur propose « Page d'accueil » et « Accueil composé ».
- **Formulaire du rédacteur (R10).** Plus de liste « Visibilité » à une seule option, introduction sans « ou publiez l'article » quand il ne peut pas publier, plus de bloc « Produits affiliés » vide ; le titre de l'article prend la largeur du formulaire.
- **Langue (R11).** La liste de l'identité du site affiche « Français », « English » ; l'aide de « Page par défaut » et le texte de Composer l'accueil n'imposent plus d'adresse technique (`home.html`).
- **Administration (R12).** « Gestion des utilisateurs » devient « Inviter et gérer les personnes ».
- **Pluriels.** Les compteurs des listes d'articles et d'actualités ne disent plus « article(s) » ni « publié(s) » (« Articles : 12 »).
- **Vocabulaire « fonction ».** « Module » et « extension » ne servent plus dans l'interface française et anglaise (« feature ») : gérer, ajouter, activer, retirer une fonction, données conservées, tâches en attente, réglages. « Module » reste pour le fichier ZIP et les messages techniques de conformité.
- **Non reproduit (Y3).** Le champ « Titre » est enveloppé dans son `<label>` : son nom accessible est « Titre » ; à confirmer au lecteur d'écran.
- **Versions** : P3 1.5.4, Articles 1.6.7, Affiliation 1.1.8, Menu de bas de page → Pied de page 1.0.2, Menu 1.0.3, Accueil 1.2.7, Partage 1.0.2.
- **Tests** : `smoke_test_backoffice_154.php` (nouveau), `smoke_test_home_http.php`, `smoke_test_confirmation.php`, `smoke_test_admin_navigation.php` ; `validate_release.php` vert.
- **Limites** : les écrans du pied de page et du menu n'ont pas de test navigateur automatique ; l'essai visuel (ordre par flèches, changement de colonne, mobile) reste à faire par Marc. Suites décidées : lot 5 (corbeille dans Rédaction, révisions, points de restauration), thèmes en galerie, fonctions décrites (contrat d'extension), accueil du rédacteur.

# P3 1.5.3 — menu par choix (lot 4) et une seule validation par geste

**État au 15 décembre 2026** : **publiée** (release `v1.5.3`, `ce9ec75`, CI verte ; archive signée par Marc, signature, empreinte et contenu de l'archive vérifiés : 787 fichiers identiques au commit), à l'issue du lot 4 et du correctif ci-dessous. Correctif d'un défaut signalé par Marc en production : la mise à jour de P3 demandait encore l'ancienne case « Je confirme la mise à jour… » en plus de la file de validation. La case disparaît ; la validation du récapitulatif (mot de passe) est la seule confirmation. Le rejeu de la tâche ne change pas (champ `confirm_core_update` envoyé automatiquement). Test : `smoke_test_confirmation.php`. Même retrait pour les cases des thèmes (installation d'un paquet analysé, retour à une version précédente), à la demande de Marc : le serveur exige toujours `themes_confirm`, envoyé automatiquement.

**Lot 4 « menu par choix »** (cadrage de Marc du 15 décembre 2026, [plan](docs/plan-technique-1-5-3.md)) :

- **Une seule version en attente par écran.** Après un envoi, l'écran du menu, celui du pied de page et le classement de Composer l'accueil montrent la version qui attend la validation (avec un avis), pas l'ancienne ; un nouvel envoi remplace le précédent au lieu de s'empiler. L'enregistrement d'une zone de l'accueil reste une tâche à part (écart au plan, à reprendre si besoin).
- **Sélecteur de pages** (`var/admin/page-picker.js`, `Portix\Navigation\PageCatalog`) : un bouton « Choisir une page » à côté de l'adresse d'un lien du menu, d'un lien du pied de page et de la page d'accueil du site (G14). La liste propose les fonctions des modules actifs, les catégories d'articles et les 2 000 derniers articles publiés (les 8 plus récents seulement tant qu'on ne cherche rien), avec une recherche ; le titre de la page remplit le nom du lien s'il est vide. Une autre adresse (autre site) se tape toujours dans le champ ; sans JavaScript, le champ reste un champ texte. Aucune migration.
- **Page introuvable.** Un lien du menu ou du pied de page vers une catégorie ou un article qui n'existe plus ou n'est plus publié est signalé sur sa ligne. Le site public ne change pas ; le signalement est volontairement prudent (une adresse inconnue n'est pas signalée).
- **Menu simplifié.** Le champ « Description » passe dans « Plus d'options » (replié tant qu'il est vide). Un nouveau lien exige son adresse (choisie dans la liste ou tapée) : le menu ne fabrique plus d'adresse à partir du nom ; les liens existants sans adresse gardent le comportement ancien.
- **Tests** : `smoke_test_confirmation.php` (une tâche par écran, version en attente affichée, sélecteur présent sur le menu, le pied de page et l'identité, page introuvable signalée).

# P3 1.5.2 — accès aux fonctions plus court (G3 de l'audit UI/UX)

**État au 15 décembre 2026** : fusionnée dans main (`7463433`, CI verte, PR #85) ; essayée par Marc sur XAMPP (« c'est beaucoup mieux ») ; release `v1.5.2` publiée le 15 décembre 2026 (archive signée par Marc, signature et contenu vérifiés : 784 fichiers identiques à `7463433`) et installée en production sur Univers Guitare le même jour. Cadrage et phrases validés par Marc le 15 décembre 2026. Schéma de base inchangé (19). Les libellés « Espace personnel » et « Gérer les fonctions » (#84) partent avec cette version.

- **Une page d'espace qui montre tout.** Administration et Configuration affichent directement toutes leurs fonctions, rangées sous le titre de leur groupe (« Les personnes », « Présenter le site »…) : un clic de moins pour atteindre un outil. Le titre de groupe mène toujours à la page du groupe ; un groupe d'une seule fonction n'a pas de titre.
- **Une phrase sous chaque carte.** Toutes les fonctions du catalogue ont une phrase d'explication (`nav_*_help`, français et anglais). Un module tiers peut en déclarer une avec la clé `<libellé>_help` de sa langue ; sans elle, la carte garde son titre seul.
- **Menu latéral.** Le groupe où l'on se trouve se déplie et liste ses fonctions.
- **Accueil.** « Lire les messages reçus » prend la place d'« Inviter quelqu'un » parmi les sept tâches visibles ; inviter passe dans « Autres tâches ».
- **Tests** : `smoke_test_admin_navigation.php` (phrase de chaque fonction du catalogue, en français et en anglais), `smoke_test_home_http.php` (fonctions listées sous leur groupe, phrase présente), test navigateur (cartes de la Configuration, accueil, groupes).
- **Documentation** : guides intégrés (`default-content.json`) non modifiés : aucun ne décrit la page de groupe comme étape obligatoire ; à vérifier lors de la recette.

# P3 1.5.1 — file de validation des tâches (remplace la fenêtre de mot de passe de la 1.5.0)

**État au 15 décembre 2026** : fusionnée dans main avec le correctif de l'Accueil (PR #81) et le sélecteur de produits affiliés (PR #83) ; essayée par Marc sur XAMPP ; validation complète, tests HTTP et CI vertes ; release `v1.5.1` publiée le 15 décembre 2026 (archive signée par Marc, signature et contenu vérifiés : 784 fichiers identiques à `32f2ceb`) et installée en production sur Univers Guitare le même jour. Versions : moteur 1.5.1, Accueil 1.2.5, Articles 1.6.6, Affiliation 1.1.7. Schéma SQLite en version 19.

**Aussi dans la 1.5.1**

- **Accueil 1.2.5** : le titre de la zone « Derniers articles » de l'accueil public reprend le format des titres des autres zones (règle CSS `.home-kind-latest>h2`).
- **Produits affiliés depuis l'éditeur d'article** (Articles 1.6.6, Affiliation 1.1.7) : section repliable « Produits affiliés » dans l'éditeur (chercher, ajouter, retirer, ordonner) ; administrateurs et rédacteurs choisissent parmi les produits existants, la création de produits, liens et partenaires reste réservée aux administrateurs ; nouveau point d'extension `ArticleEditorSection` (`desc.xml`), sans migration ; affichage public inchangé. Test : `tools/smoke_test_affiliation_article_section.php`. Demande de Marc du 15 décembre 2026 : « le mode super-utilisateur ne correspond pas à ma demande ». Décision de Marc le même jour : les vérifications sans effet (vérifier les mises à jour, contrôle de santé) restent immédiates, sans mot de passe.

- **Plus de fenêtre au moment du geste.** Toute action protégée (installer ou retirer un module, envoyer un thème, supprimer un compte, changer un rôle d'administrateur, inviter un administrateur, enregistrer le menu, le pied de page, Composer l'accueil, vider la corbeille, lancer une mise à jour, réglages d'un module tiers…) est **mise en file** : la requête est gardée telle quelle, fichiers envoyés compris (`var/private/pending-tasks`), sans aucun effet sur le site. La page revient avec un message « Tâche mise en attente de validation ».
- **Bandeau rouge** en haut de chaque page d'administration : « 23 tâches en attente de validation (récapitulatif) », avec « Dont N sur cette page ». Il compte les tâches en file et les réglages pré-enregistrés de la 1.5.0.
- **Récapitulatif** (`Admin-config-pending.html`) : « Tâche 1 : description (supprimer) », « Tâche 2 : … », puis **« Valider les tâches restantes »**. Supprimer une tâche ne demande rien (rien ne devient moins protégé). La validation demande le mot de passe **une seule fois** (fenêtre intégrée), applique les réglages pré-enregistrés, puis rejoue chaque tâche **dans l'ordre**, par la page qui l'aurait traitée (`var/admin/pending-tasks.js`) ; chaque ligne affiche « Effectuée » ou « Non effectuée : motif ». Une tâche refusée n'arrête pas les suivantes.
- **Sécurité** : le rejeu n'est accepté que pour le lot autorisé par le mot de passe saisi (session, compte, version d'authentification, 15 minutes, une fois par tâche, seulement sur la page d'origine) ; chaque administrateur a sa propre file (table `pending_tasks`, **migration 19**, atteint les sites existants) ; le journal enregistre `task.queued` et `task.applied` (description, sans valeurs saisies). Les contrôles de rôle et de formulaire de chaque page s'appliquent au rejeu. Un script peut encore joindre `p3_confirm_password` à un envoi : il agit alors tout de suite (recette automatique).
- **Resté immédiat** : consulter, vérifier les mises à jour, contrôle de santé, aperçu de Composer l'accueil, annuler un thème analysé, choisir ce qui est déjà pré-enregistré (identité, référencement, e-mail, thème, modules tiers).
- **Compatibilité** : modules et thèmes inchangés (`requireConfirmation()` met en file à la place de refuser ; `requireIntervention()` reste un alias déprécié). Les messages de validation d'une page qui échoue au rejeu sont lus dans le même emplacement que d'habitude.
- **Tests** : `smoke_test_confirmation.php` (mise en file de chaque geste, récapitulatif, suppression, validation unique, rejeu dans l'ordre, rejeu refusé sans validation, fichier gardé puis rendu, compte propriétaire), `smoke_test_pending_settings.php` (migration 19 depuis la version 17), test navigateur de Composer l'accueil (file, bandeau, validation, rejeu, enregistrement invalide signalé « Non effectuée »), versions de schéma relevées à 19.
- **Limites** : les erreurs de saisie d'un formulaire mis en file n'apparaissent qu'au rejeu (« Non effectuée : … ») ; un fichier envoyé est gardé jusqu'à validation ou suppression de la tâche (64 Mo au plus).

# P3 1.5.0 — configuration pré-enregistrée (prête à tester, non publiée)

**État au 13 décembre 2026** : les six étapes du [plan technique](docs/plan-technique-1-5-0.md) sont codées sur la branche `feature/1.5.0` (PR #80) ; étapes 1 à 5 testées par Marc sur XAMPP ; rien n'est publié ni fusionné. Versions : moteur 1.5.0, Accueil 1.2.4. Schéma SQLite en version 18 (table `config_pending`).

- **Mode intervention supprimé** : plus de fenêtre de 15 minutes, plus de bandeau rouge, plus de page ni d'entrée de menu (l'ancienne adresse `Admin-intervention.html` revient au tableau de bord).
- **Consulter est libre** : toutes les pages de la Configuration s'ouvrent sans mot de passe (décision B1 de Marc, 11 décembre 2026).
- **Mot de passe pour chaque geste sensible** : tout envoi vers une page de la Configuration ouvre une fenêtre intégrée (`var/admin/confirm.js`) ; le mot de passe est vérifié en arrière-plan (`Admin-confirm.html`, jeton CSRF, limiteur de tentatives de la connexion), puis le formulaire part tel quel, fichiers compris : plus de double saisie. Mot de passe faux : la fenêtre reste ouverte, la saisie est intacte. Le jeton est à usage unique, valable deux minutes, lié au compte, à la session et à l'action. Journal : `confirm.ok`, `confirm.failed`.
- **Règle par défaut** : tout formulaire d'une page de la Configuration, y compris d'un module tiers, est protégé sans rien changer à son code. Sans effet donc libres : l'aperçu de Composer l'accueil, l'écran de confirmation du retrait d'un module, l'annulation d'une analyse de thème. L'installation d'un thème reçoit le mot de passe de l'analyse (une seule saisie).
- **Hors Configuration** : supprimer un compte, donner ou retirer le rôle d'administrateur et inviter un administrateur demandent le mot de passe à chaque fois (fenêtre sur les formulaires concernés). Compatibilité : `PortixSecurity::requireIntervention()` reste un alias déprécié de `requireConfirmation()`.
- **Assistant « Me guider »** : le mot de passe du récapitulatif ne « ouvre » plus rien, il confirme cet enregistrement.
- **Tests** : `smoke_test_confirmation.php` remplace `smoke_test_intervention.php` ; `tools/fixtures/confirm_password.php` remplace la fixture d'ouverture du mode ; test navigateur de la fenêtre (mauvais mot de passe puis bon) ; recette automatique adaptée.
- **Étape 2, réglages pré-enregistrés** : enregistrer l'identité du site, le référencement, les e-mails ou le choix du thème ne change plus rien sur le site et ne demande aucun mot de passe ; la modification est mise en attente (table `config_pending`, migration 18, un brouillon par administrateur). Un bandeau violet « n'importe où dans l'administration » annonce les réglages en attente ; la page `Admin-config-pending.html` les récapitule (valeur actuelle, nouvelle valeur), permet de retirer une ligne ou tout abandonner (sans mot de passe) et de **tout valider d'un coup avec le mot de passe** (action `settings.apply`, jeton à usage unique). Si un autre administrateur a changé le même réglage entre-temps, le conflit est signalé et rien n'est fusionné automatiquement. Une valeur invalide est refusée dès l'enregistrement. Le journal garde `config.pending.applied` et `config.pending.discarded`.
- **Étape 2, tests** : `smoke_test_pending_settings.php` (rien avant validation, isolation entre administrateurs, conflit, retrait, validation avec jeton, journal, migration depuis la version 17) ; les tests qui enregistraient directement passent par `tools/fixtures/pending_harness.php`. Le test navigateur couvre maintenant : enregistrer sans fenêtre, bandeau, puis fenêtre de mot de passe à la validation.
- **Étape 3, réglages des modules** : les pages de réglages de la messagerie (Contact), des statistiques, des produits recommandés, de l'accueil (Réglages), des articles (menu et affichage) et de la corbeille et de l'historique mettent aussi leurs modifications en attente (classe `SettingsPage`, `ConfigurationContext` pour les panneaux du moteur et des modules). Activer ou désactiver un module tiers est pré-enregistré ; celui d'un module du moteur garde le mot de passe. Le récapitulatif liste désormais tous ces réglages.
- **Étape 3, contrat d'extension 1.3** (`docs/contrat-extension-1-3.md`) : attribut `draft` d'un panneau (l'envoi qui ne fait que mettre en attente), `draft="password"` pour un choix contraire, avertissement de conformité si un panneau avec page ne dit rien. Partage social n'est pas converti (formulaire à moyens de partage ordonnés) : mot de passe à chaque enregistrement.
- **Étape 4, assistant « Me guider »** : ses réponses sont des réglages en attente comme ceux des pages (même table `config_pending`) ; elles survivent donc à une déconnexion et se retrouvent sur les pages de la Configuration (bandeau, champs marqués). Son ancien récapitulatif est remplacé par le récapitulatif commun (`Admin-config-pending.html`, mot de passe à la validation) : l'ancienne adresse `Admin-assistant-summary.html` y renvoie. Invitation et activation des modules passent aussi par ce récapitulatif. `ConfigurationAssistant` garde son mode session (utilisé pour calculer le plan) ; `ConfigurationContext` regroupe panneaux, textes, formulaire et écriture pour l'assistant, les pages et le récapitulatif.
- **Étape 5, rangement des espaces (G4)** : plus de groupe « Préparer l'accueil » dans Administration. *Composer l'accueil* rejoint Configuration › Présenter le site (avant « Régler le tirage de l'accueil ») ; *Voir les résultats de l'accueil* rejoint Administration › Suivre le site ; les deux pages se renvoient l'une à l'autre ; l'ancienne adresse `Admin-management-home.html` renvoie (303) vers « Présenter le site ». *Ajouter ou retirer des fonctions* (modules) passe de « Entretenir le site » à « Régler les services ». *Messages reçus* devient une entrée directe d'Administration ; une pastille (lecture d'écran comprise) et une ligne dans « À faire » annoncent les conversations non lues (administrateur seulement, module Contact actif ; `ContactRepository::countUnread()`, aucune migration). Composer l'accueil étant maintenant une page de la Configuration, chaque enregistrement demande le mot de passe (décision de Marc, 13 décembre 2026). Accueil 1.2.4. Tests : `smoke_test_unread_messages.php`, navigation, accueil HTTP et navigateur adaptés.
- **Étape 6, finitions** : version du moteur 1.5.0 ; ancien récapitulatif de l'assistant retiré (`assistant-summary.tpl`, textes `assistant_summary_*` sauf le lien) ; recette automatique rejouée sur une base neuve avec tous les modules livrés : aucune page de la Configuration refusée à l'administrateur, aucun accès indu, aucune page en erreur (restent les constats déjà connus sur une base neuve : réglages de lecture des articles et ordre des catégories écrits à la première visite ou au premier enregistrement).

# P3 1.4.4 — première utilisation : correctifs issus de l'audit du back-office

**État au 11 décembre 2026** : testée par Marc sur XAMPP et fusionnée dans main ; publication en attente. Origine : audit UI/UX du back-office par un néophyte (11 décembre 2026). Versions : moteur 1.4.4, Articles 1.6.5, Accueil 1.2.3. Aucune table ni colonne ajoutée ; schéma en version 17 (mise à jour des guides).

- **Messages de confirmation** : après l'enregistrement, la publication, le renvoi en brouillon, la relecture demandée ou la mise à la corbeille d'un article ou d'une actualité, un bandeau vert l'annonce en haut de la page suivante (`Flash`).
- **Corbeille** : la confirmation de suppression des actualités et des articles (quand la protection des contenus est active) dit « Mettre à la corbeille », plus « définitivement ».
- **Composer l'accueil** : un avis dit si la composition est réellement l'accueil du site ; sinon, un avertissement orange renvoie vers l'identité du site.
- **Connexion** : les administrateurs et rédacteurs arrivent directement sur le tableau de bord.
- **Accueil de l'administration** : « Régler le site pas à pas » devient la première carte ; sept cartes visibles au lieu de six.
- **Liste des personnes** : la dernière visite s'affiche enfin (la colonne disait « Jamais » pour tout le monde) ; un administrateur n'est plus compté parmi les rédacteurs.
- **Dates** : les listes d'articles et d'actualités et la dernière visite sont affichées à l'heure locale.
- **Assistant « Me guider »** : « Ouvrir » (et non « Régler ») sur les cartes qui n'ont rien à régler ; phrase d'introduction qui ne cite plus un bouton absent.
- **Éditeur** : infobulles françaises pour sens d'écriture, code, bloc de code, vidéo et formule.
- **Formulaires** : la bulle de validation n'est plus cachée sous l'en-tête fixe.
- **Guides intégrés** : le guide d'administration annonce « Régler le site pas à pas » en premier et l'arrivée sur l'accueil après connexion ; migration 17 (`DefaultContentRefresher`) pour les sites existants, seuls les guides restés tels que livrés sont remplacés.
- **Reporté** : mode intervention pour les gestes courants (menu) et rangement des espaces, à décider avec Marc.

Tests : `tools/smoke_test_first_use_144.php` (nouveau), navigation, invitation et connexion adaptés.

---

# P3 1.4.3 — lot 2 du back-office : « Que voulez-vous faire ? » et menus par tâche

**État au 11 décembre 2026** : testée par Marc sur XAMPP, recette automatique du back-office et points arbitrés réglés ; fusionnée dans `main` sur son accord (commit `c177236`, CI verte, run 48789290494) ; release `v1.4.3` publiée le 11 décembre 2026 (archive signée par Marc ; signature, empreinte et contenu de l'archive vérifiés par Claude). L'audit UI/UX planifié par Marc sera traité dans une version suivante. Décisions de Marc du 11 décembre 2026 : même accueil pour tous (version courte pour le rédacteur), six tâches dans un ordre fixe plus « Autres tâches », menus regroupés par tâche et renommés en verbes, plan court puis code. Plan : `docs/plan-technique-lot2-1-4-3.md`. Versions : moteur 1.4.3, Articles 1.6.4, Médiathèque 0.1.3, Recherche 1.0.9, Protection des contenus 1.0.2, Formulaire de contact 1.1.4, Affiliation 1.1.6. Aucune table ni colonne ajoutée ; la migration 16 met à jour les guides intégrés restés tels que livrés.

- **Accueil de l'administration** : il demande « Que voulez-vous faire ? ». Un encart **À faire** n'apparaît que si une action est attendue : articles à relire et « Une amélioration de votre site est disponible » pour l'administrateur, articles renvoyés pour correction pour le rédacteur. Les brouillons du rédacteur (5 au plus, renvoyés d'abord) viennent ensuite. Six cartes en verbes, dans un ordre fixe, puis « Autres tâches » replié ; chaque carte porte la couleur de l'espace de sa fonction. Une tâche n'apparaît que si sa fonction est active et autorisée (`AdminNavigation::tasks()`). Les cartes des trois espaces quittent l'accueil (les espaces restent dans la barre du haut).
- **Santé du site** : nouveau nom de « Diagnostics » (même adresse) ; la version, les modules, le thème et leurs mises à jour y passent. Le lien de mise à jour n'apparaît que si une version plus récente existe ; une vérification qui n'a pas abouti n'est jamais présentée comme « à jour ».
- **Menus regroupés par tâche, libellés en verbes** : Administration (Les personnes, Organiser les articles, Préparer l'accueil, Suivre le site, Proposer des produits et des fichiers) et Configuration (Régler le site, Présenter le site, Régler les services, Protéger les contenus, Entretenir le site) ; Rédaction (Écrire des articles, Écrire des actualités, Ranger les images et fichiers). Table centrale `AdminNavigation::taskCatalog()`. Les adresses des fonctions ne changent pas ; les pages-menus deviennent `Admin-<espace>-<groupe>.html`. Une fonction d'un module tiers inconnu garde son libellé et son regroupement par module. Le mode intervention reste exigé par toute page de Configuration.
- **Libellés** : « Accueil » dans le menu, l'onglet et le fil d'Ariane de l'administration (`ui_admin_home`) ; le lien public des thèmes garde « Tableau de bord ».
- **Règles et documentation** : AGENTS.md (« Menus regroupés par tâche » remplace le regroupement par module du 20 novembre 2026), UX-BACK-OFFICE.md, guides de l'administrateur et du rédacteur, guides intégrés au site (`default-content.json`).
- **Tests** : `smoke_test_admin_navigation.php` réécrit pour les groupes par tâche et les tâches par rôle (administrateur, rédacteur, visiteur, module désactivé) ; nouveau `smoke_test_admin_home.php` (brouillons et renvois du rédacteur, gabarits, Santé du site, textes fr/en) ; `smoke_test_home_http.php`, `smoke_test_install_routes.php`, `smoke_test_intervention.php`, `smoke_test_routing_menu.php`, `smoke_test_accessibility.php` et `test_home_browser.cjs` adaptés (accueil administrateur et rédacteur, pages-menus à 1280, 375 et 320 px).
- **Correction : connexion sans tenir compte des majuscules** (incident du 11 décembre 2026 sur XAMPP) : la connexion par identifiant refusait « Marc » pour le compte `marc`, alors que la limitation des tentatives et la recherche des comptes ignoraient déjà les majuscules. L'identifiant exact est cherché d'abord, puis sans tenir compte des majuscules. Nouveau test `smoke_test_profile_password.php` : changement du mot de passe dans « Mon compte » (dont un mot de passe accentué avec espaces et symboles), déconnexion, ancien mot de passe refusé, reconnexion avec le nouveau, identifiant en majuscules.
- **Assistant « Me guider » : « Voir tous les réglages »** (signalé par Marc le 11 décembre 2026) : le lien ouvrait la page complète du panneau en cours (la page des thèmes depuis l'écran Apparence) et faisait sortir de l'assistant. Il ouvre désormais une page de l'assistant, `Admin-assistant-all.html`, qui liste tous les réglages de tous les écrans avec leur valeur, signale une réponse saisie mais pas encore enregistrée, propose « Modifier » pour chaque écran et « Revenir à l'écran en cours ». Les écrans d'information (personnes, santé, mises à jour) gardent leur bouton vers leur page. Nouveau test `smoke_test_assistant_walk.php` : parcours de tous les écrans, de chaque lien, de chaque formulaire avec les valeurs présentes, de l'enchaînement Suivant / Précédent, de la page « tous les réglages », du récapitulatif et de la fiche de passation.
- **Titres alignés sur le menu** (demande de Marc du 11 décembre 2026) : la page principale de chaque fonction du menu prend le libellé du menu comme titre (`AdminNavigation::withPageHeading()`, appliqué au rendu de l'administration ; les sous-pages, comme « Nouvel article », gardent leur titre). Les écrans de l'assistant dont la page figure au menu portent le même nom (« Changer de thème », « Ajouter ou retirer des fonctions », « Gestion des utilisateurs », « Voir la santé du site »…). Vérifié sur toutes les pages du menu.
- **Correction : module du moteur désactivé sans moyen de le réactiver** (signalé par Marc le 11 décembre 2026 sur XAMPP, module Accueil) : depuis la 1.3.0, les modules du moteur (Articles, Accueil, Recherche, Menu principal) n'ont plus de bouton, puisqu'ils doivent rester actifs ; mais un module trouvé désactivé (copie de données, site ancien) restait bloqué. L'aperçu de « Ajouter ou retirer des fonctions » propose désormais « Activer » sur un module du moteur désactivé ; le serveur accepte sa réactivation et refuse toujours sa désactivation. Test ajouté dans `smoke_test_module_manager_http.php`.
- **Recette automatique du back-office** (demandée par Marc le 11 décembre 2026) : nouvel outil `tools/recette_back_office.php`, qui travaille sur une copie d'un site existant (ici la base de test de Marc) et vérifie, pour l'administrateur avec et sans mode intervention, le rédacteur, le rédacteur autonome et le visiteur : chaque page (code, erreurs PHP, balises de gabarit, titre identique au menu, liens et images), chaque formulaire d'enregistrement soumis sans changement (aucune donnée ne doit bouger), les refus d'accès par adresse et par formulaire, la règle du mode intervention, et chaque module désactivé à tour de rôle ; `tools/recette_visuel.cjs` capture chaque écran à 1280 et 320 px (débordements, erreurs JavaScript). Résultat sur 107 pages et 42 formulaires : aucun accès indu, aucune page en erreur, aucun lien cassé. Défauts trouvés et corrigés dans cette version : « Enregistrer » les permissions d'une personne sans rien changer la déconnectait ; « Mon compte » sans être connecté affichait une page vide (renvoi vers la connexion) ; l'option « Image décorative » de l'éditeur n'était pas enregistrée par Quill (format non déclaré) ; les pages « Nouvelle catégorie » et « Modifier la catégorie » se rangeaient dans Rédaction au lieu de « Organiser les articles » ; plusieurs textes renvoyaient à d'anciens noms ou chemins (assistant, accueil, catégories) ; l'aide de la composition de l'accueil s'affichait aussi sur ses réglages et ses résultats ; la page « Mettre à jour » portait l'étiquette « Administration » ; double ligne d'aide sous les champs image.
- **Points de la recette réglés** (accord de Marc du 11 décembre 2026, « ils me semblent justifiés ») :
  - vocabulaire : formulaires d'article et d'actualité sans « slug » (l'adresse passe dans une rubrique repliée « Adresse de la page (facultatif) », la liste « État » devient « Visibilité » : « Brouillon (non visible) » ou « Publié sur le site ») ; outils de la Médiathèque regroupés sous « Entretenir la médiathèque » et renommés (« Retrouver les fichiers déjà présents », « Vérifier les descriptions des images », « Chercher les fichiers inutilisés », « Alléger les images PNG », « Terminer une opération interrompue ») ; « header » remplacé par « menu en haut du site » ; « SQLite FTS5 » devient « Recherche rapide » ; « Rollback » devient « Points de restauration » et la colonne « Date UTC » devient « Date » ; bouton « Soumettre » remplacé par « Enregistrer » (Mon compte) et « Se connecter » (connexion) ; textes anglais de la Protection des contenus complétés ;
  - dates lisibles (« 11 décembre 2026 à 11:43 », nouveau `Portix\Support\HumanDate`, fuseau de PHP ou Europe/Brussels) dans Santé du site, Voir les recherches et Protection des contenus ; le dernier diagnostic s'affiche « … — tests rapides : 16 contrôle(s) réussi(s) sur 16 » au lieu de « QUICK — 16/16 OK » ;
  - présentation : sur téléphone (600 px et moins), l'en-tête de l'administration passe de 227 à 95 px à 320 px de large et ne reste plus collé en haut de l'écran ; « Mon compte » ne déborde plus à 320 px (feuille commune `var/editor/mobile-header-p1.css`, personne connectée) ; chaque page de groupe a une phrase d'introduction ; les réglages du formulaire de contact et de l'affiliation n'affichent plus d'onglets menant à Administration ; « Nouvelle série » et « Modifier la série » ont leur propre titre ;
  - guides intégrés : migration 16 (`Portix\Installation\DefaultContentRefresher`) ; un article ou une actualité du contenu initial dont le titre et le texte sont identiques à ceux d'une version publiée (empreintes de v0.8.1 à v1.4.2 dans `src/Installation/default-content-history.json`, produites par `tools/build_default_content_history.py`) reçoit le texte actuel ; un guide modifié ou supprimé n'est jamais touché. Nouveau test `smoke_test_default_content_refresh.php`.
- **Hors lot** : e-mails en panne (lot 6 : P3 ne garde aujourd'hui aucune trace d'un envoi échoué) ; visites en chiffres sur l'accueil (lot 5).
- **À faire par Marc** : installation sur Univers Guitare (la migration 16 s'applique au premier chargement).

# P3 1.4.2 — champs image : adresse, import depuis l'ordinateur ou médiathèque

**État au 10 décembre 2026** : testée par Marc sur XAMPP (import d'une image depuis le PC enregistrée comme image de partage de rubrique ; `smoke_test_image_fields` vert sous Windows), fusionnée dans `main` sur son accord (commit `aeb97a1`, CI de la branche verte, run 48563695446) ; release `v1.4.2` publiée le 10 décembre 2026 (archive signée par Marc ; signature, empreinte et contenu de l'archive vérifiés par Claude : 751 fichiers identiques au commit `08330fd`). Demande de Marc du 10 décembre 2026 : « TOUS les champs images du backoffice » doivent permettre de taper l'adresse de l'image, de l'importer depuis son PC ou de la choisir dans la bibliothèque. Versions : moteur 1.4.2, Articles 1.6.3, Affiliation 1.1.5, Accueil 1.2.2. Aucun changement de base de données.

- **Composant commun** `var/admin/image-field.js`, chargé par toute l'administration : un `<input data-p3-image-field>` reste un champ texte (chemin d'une image du site) et reçoit, sous lui, un aperçu (images du site seulement), « Importer depuis mon ordinateur », « Choisir dans la médiathèque » et « Retirer l'image ». L'import et la liste passent par l'API existante de la Médiathèque (`Admin-media-api.html`, opérations `upload` et `list`, jeton CSRF, mêmes contrôles serveur que l'éditeur) : une image importée entre donc dans la médiathèque. Médiathèque désactivée : seuls la saisie et « Retirer » restent. Sans JavaScript : saisie libre, comme avant.
- **Champs couverts** : logo de l'éditeur et image de partage par défaut (Configuration › Référencement, et l'assistant « Me guider », par le type de réglage `image`, donc aussi tout réglage `image` qu'un module déclarerait) ; image à la une d'un article ; image de partage d'une rubrique ; image d'un produit affilié ; image d'une zone de l'accueil. Pour l'accueil, l'ancienne liste déroulante, le bouton « Choisir » et le champ d'envoi séparé sont remplacés par le même composant ; la zone n'accepte toujours que les images du site (vignette générée), et l'aide le dit. Le « Média de partage » des articles (son, vidéo) n'est pas une image : inchangé.
- **Textes** : 17 textes en français et en anglais (`image_field_*`), icône « upload » ajoutée ; aides du logo, de l'image de partage, de la rubrique et de l'affiliation mises à jour (plus besoin de « copier le chemin »).
- **Pas d'images externes (décision de Marc du 10 décembre 2026)** : la politique de sécurité (`img-src 'self' data:`) est conservée ; elle n'affiche aucune image hébergée sur un autre site. En conséquence, les champs image refusent désormais une nouvelle adresse extérieure (`Portix\Media\LocalImage` : chemin d'une image du site, sans schéma, sans `//`, sans `..`) : réglages de type `image`, image à la une, image de partage d'une rubrique, produit affilié (l'accueil l'imposait déjà). Une valeur extérieure déjà enregistrée reste acceptée tant qu'elle n'est pas modifiée, pour ne bloquer aucun site existant. Messages d'erreur et aides en français et en anglais.
- **Tests** : nouveau `tools/smoke_test_image_fields.php` (marqueur sur chaque champ image connu, garde-fou sur tout nouveau champ nommé « image/logo/photo… » dans les gabarits, rendu d'un réglage `image`, script, icône et textes fr/en), enregistré dans `validate_release.php` ; `tools/test_home_browser.cjs` adapté (médiathèque, retrait, saisie libre dans une zone de l'accueil). Validation complète, `smoke_test_install_routes` et `smoke_test_home_http --browser` verts.
- **Production** : installée sur Univers Guitare le 10 décembre 2026 avec la 1.4.1 ; contrôle public par Claude le même jour : `image-field.js` servi, `news-page-1.html` en 404 `noindex`, image de partage présente sur 40 pages échantillonnées (article sans image : repli sur la rubrique ou le site), politique `img-src` inchangée.

# P3 1.4.1 — référencement et statistiques : demandes issues de l'analyse d'Univers Guitare

**État au 10 décembre 2026** : testée par Marc sur XAMPP (tests Windows verts), fusionnée dans `main` sur son accord (commit `2f7444c`, CI verte, run 48552701625) ; release en préparation (signature par Marc). Demandes de Marc du 10 décembre 2026 (analyse SEO et statistiques d'Univers Guitare), six points livrés ensemble. [Plan technique](docs/plan-technique-1-4-1.md). Versions : moteur 1.4.1 (migration 15), Statistiques 2.2.0, Articles 1.6.2.

- **Pagination des actualités (point 3)** : cause réelle du signalement « Page en double sans URL canonique » : sur Univers Guitare le module Actualités est désactivé, mais `news-page-N.html` répondait quand même 200 (`index,follow`, vide, sans canonique). Les adresses d'actualités ne sont désormais reconnues que si le module est actif ; sinon page 404 avec `noindex`. Module actif : inchangé (page 1 → canonique `news.html`, pages suivantes → elles-mêmes). Aucun slug existant ne change.
- **Slugs « -html.html » (point 4)** : `Slugger::editorial()` retire les « -html » finaux d'un nouveau slug (article, rubrique, actualité) ; un slug déjà enregistré n'est jamais modifié, donc aucune URL existante ne bouge.
- **Provenance (point 1)** : `utm_source / utm_medium / utm_campaign` de la première page vue s'affichent dans « Provenance » (ex. « facebook / glossaire ») sans créer de pages distinctes dans les statistiques par article ; les clics Facebook sans utm sont reconnus (`fbclid`, `FBAN`/`FBAV`/`FB_IAB`…) et comptés dans « Réseaux sociaux » ; l'accès direct est scindé en « Application ou réseau social probable » et « Inconnu (aucune origine transmise) ».
- **Trafic automatisé (point 2)** : un visiteur qui dépasse le seuil de pages par jour (réglage `automated_pages`, 50 par défaut, de 10 à 5000) ou une rafale (au moins 10 pages à moins de 5 s d'intervalle en moyenne) est retiré des totaux et affiché à part (« Trafic automatisé probable »). Pour ces seuls visiteurs, les 20 premières pages suivant le signalement sont conservées dans l'ordre (aucune IP, aucun agent). Limite connue : les compteurs d'articles et la provenance comptés avant le signalement ne sont pas retirés.
- **IndexNow (point 5)** : réglage « Prévenir les moteurs de recherche à chaque publication » (désactivé par défaut) dans Référencement. Fichier clé `<clé>.txt` à la racine, adresses mises en file (table `indexnow_queue`, migration 15) à chaque création, modification, suppression ou changement de statut d'un article ou d'une actualité, envoi en arrière-plan après la réponse (3 s maximum, 3 essais, journal `seo.indexnow.sent|failed`), sans ralentir l'éditeur.
- **Image par défaut par rubrique (point 6)** : champ « Image de partage » sur la rubrique (colonne `share_image`, héritée de la rubrique parente) ; ordre pour `og:image` / `twitter:image` : image de l'article, première image du texte, image de la rubrique, image par défaut du site (déjà existante).
- **Tests** : `smoke_test_routing_menu` (points 3 et 4), `smoke_test_sources_and_robots`, `smoke_test_automated_traffic`, `smoke_test_category_share_image`, `smoke_test_indexnow` (sans réseau), enregistrés dans `validate_release.php` ; validation complète verte.
- **À faire par Marc** : test sur l'installation locale, puis accord explicite avant fusion et publication. Après installation sur Univers Guitare : `news-page-1.html` doit répondre 404 ; activer IndexNow dans Référencement si souhaité ; vérifier `og:image` d'un article sans image.

# P3 1.4.0 — back-office pour non-spécialistes : lot 1 (personnes, invitations, mode intervention) et assistant de configuration

**État au 8 décembre 2026** : validée par Marc au test du canapé (« tout est ok ») ; branche `feat/assistant-config` (lot 1 et assistant, lots A à D et retours du test). Cadrage : audit des parcours du back-office pour non-spécialistes, maquette du lot 1 validée par Marc le 7 décembre 2026, [plan technique du lot 1](docs/plan-technique-lot1-1-4-0.md), [plan de l'assistant](docs/plan-technique-assistant-configuration.md), [contrat d'extension 1.2](docs/contrat-extension-1-2.md).

- **Trois rôles** : Rédacteur (relecture obligatoire), Rédacteur autonome (publication directe) et Administrateur, posés sur les droits existants sans migration des droits ; un compte aux droits atypiques s'affiche « Sur mesure » et n'est jamais modifié sans action explicite.
- **Invitations** : « Administration › Les personnes › Inviter quelqu'un » ; lien valable 7 jours et à usage unique (stocké haché), envoyé par e-mail et affiché une fois pour être copié, page publique où la personne choisit son identifiant et son mot de passe (saisi deux fois) ; renvoi et annulation. Nouvelle table `user_invitations` et colonne `users.last_login_at` (« Dernière visite »), migration 14 testée depuis une base ancienne.
- **Connexion** par identifiant ou adresse e-mail, avec le même message et la même limitation pour un compte inexistant ; une adresse partagée par deux comptes est refusée.
- **Mode intervention** (principe du « sudo ») : mot de passe redemandé, 15 minutes, bandeau rouge, journal d'audit ; **toutes les pages de réglages de la Configuration** sont fermées sans le mode, ses menus (simples listes de liens) restent ouverts pour donner accès à l'assistant, qui ne demande le mot de passe qu'au récapitulatif (décisions de Marc du 8 décembre 2026 ; la liste vient du même inventaire que les menus, donc les pages ajoutées par des modules sont couvertes), plus la suppression d'une personne et le retrait du rôle d'administrateur ; garde côté serveur conservée sur chaque action sensible (désinstallation, envoi d'un module ou d'un thème, retour à la version précédente, corbeille, e-mails). L'écran du mode lui-même reste accessible.
- **Affichage** : le formulaire « Créer un compte à la main » ne dépasse plus de l'écran à 320 px.
- **Correctif Windows** (trouvé lors de l'essai sur XAMPP) : le contrôle de conformité des modules compare désormais des chemins normalisés ; sous Windows, le dossier `tests/` d'un module n'était plus ignoré et l'installation d'un module livré avec P3 était refusée (`modules_conformity_refused`). Linux n'était pas concerné.
- **Tests** : `smoke_test_user_roles`, `smoke_test_invitations`, `smoke_test_login_email`, `smoke_test_intervention` et `smoke_test_invitation_flow` (parcours complet par HTTP), enregistrés dans `validate_release.php` ; verts sous Linux et sous Windows/XAMPP (7 décembre 2026).
- **Assistant de configuration, lot A (socle)** : un réglage du moteur se déclare une seule fois (`SettingDefinition`, `SettingsPanel`, `SettingsCatalog`) avec ses quatre textes (libellé, question de l'assistant, aide, texte didactique) dans `var/lang/settings/fr.php` et `en.php`, chargés par l'administration seulement. Un moteur de formulaire commun (`SettingsForm`) construit les champs, valide et prépare l'écriture : les quatre pages de Configuration (identité, référencement et partages, messagerie, apparence) sont désormais générées depuis la déclaration, avec un « En savoir plus » didactique sous chaque champ, le message d'erreur sous le champ concerné et le brouillon conservé en cas d'erreur. Un champ absent de la requête n'écrase plus la valeur en cours. Aucun changement de base de données. Tests : `smoke_test_settings_catalog` (correspondance `name`/`key`, défauts, textes fr/en, repli, écriture) et `smoke_test_settings_form` (validation par type, bornes, motifs, thème, lignes).
- **Assistant de configuration, lot B (contrat d'extension)** : un module déclare ses réglages dans son `desc.xml` (élément `<SettingsPanels>`, [spécification](docs/contrat-extension-1-2.md)) avec leurs textes dans `lang/settings.<langue>.php`. Ajout facultatif : le numéro du contrat reste 1, un module sans déclaration fonctionne comme avant et un moteur plus ancien l'ignore. `ModuleConformity` refuse avant installation une déclaration invalide, un fichier de réglages que le module ne possède pas, un nom de champ du moteur, plus de 4 panneaux ou 40 réglages. Sept modules livrés déclarent leurs panneaux (patch de version chacun) : Contact 1.1.3, Statistiques 2.1.2, Protection des contenus 1.0.1 et Affiliation 1.1.4 (réglages générés), Accueil 1.2.1, Partage social 1.0.1 et Articles 1.6.1 (panneau « editor » : leur écran propre est expliqué et lié). Les pages de réglages des modules ne sont pas remplacées. Test : `smoke_test_module_settings_declaration` (déclaration, conformité, textes fr/en, correspondance avec la page du module, catalogue, écriture qui conserve les clés du module).
- **Assistant de configuration, lot C (assistant « Me guider »)** : `Admin-assistant.html` propose un sommaire des panneaux (moteur et modules), puis un écran par panneau, prérempli avec les valeurs actuelles, avec la question, l'aide et le texte « En savoir plus » visibles. Les réponses restent en session : rien n'est écrit avant le récapitulatif, qui liste exactement les réglages qui changent (avant / après) ; le mode intervention n'est demandé qu'à l'enregistrement et les réponses survivent à l'ouverture. On peut ne régler qu'un seul écran, passer des écrans, tout abandonner. Un événement `config_wizard.applied` est journalisé (panneaux et noms de réglages, jamais les valeurs). Les pages classiques sont conservées et liées (« Voir tous les réglages », « Me guider »). Test : `smoke_test_config_wizard`.
- **Assistant de configuration, lot D (panneaux à page dédiée, fiche de passation)** : le sommaire de l'assistant présente aussi, avec une explication, les panneaux sans réglage à saisir (Les personnes, Les modules, Les mises à jour, L'état de santé du site) et renvoie vers leur page. La « Fiche de passation » (`Admin-assistant-handover.html`) récapitule en lecture seule les réglages en cours, sans mot de passe, pour qu'une autre personne reprenne le site. Test : `smoke_test_config_wizard` (sections 9).
- **Assistant de configuration, retours du test du canapé (8 décembre)** : ordre de mise en route (identité, apparence, modules, messagerie, réglages des modules, référencement, personnes, santé, mises à jour) ; le mot de passe se tape dans le récapitulatif même, et les menus de la Configuration s'ouvrent sans le mode intervention (leurs pages restent protégées) ; plus besoin de quitter l'assistant : modules à activer par cases à cocher (appliqués au récapitulatif, leurs réglages apparaissent dès le choix), réglages de l'Accueil (tirage) et du Partage social générés, invitation d'une personne (envoyée au récapitulatif, lien affiché), résumé de la santé du site avec vérification, état des mises à jour. Restent sur leur page : envoi et suppression définitive d'un module, installation d'une mise à jour, ordre fin des réseaux sociaux ; l'affichage des articles (menu, liens précédent et suivant, auteur et dates) se règle aussi dans l'assistant. Contrat 1.2 : type `choices` et attribut `store`.
- **À faire par Marc avant fusion** : test du canapé (inviter quelqu'un, accepter l'invitation dans un autre navigateur, retirer un accès).

# P3 1.3.3 — aperçus de partage : balises aussi pour les thèmes déjà installés (publiée)

**Publiée le 7 décembre 2026** (release `v1.3.3`, commit `93ed868`), après fusion dans `main` sur accord de Marc ; archive construite par la CI (run 47846605340), signée par Marc. Empreinte SHA-256 de `P3-1.3.3.zip` : `4c95293b1ecbe68320d506484e03d4331e1d8848711d6a3cff1e5ce466c28172`. Signature et empreinte revérifiées après téléchargement ; 688 fichiers de l'archive identiques au commit testé. Installée sur Univers Guitare le 7 décembre 2026 ; contrôle public du même jour : `og:locale`, `og:image:secure_url`, `og:image:alt`, `og:image:width` et `og:image:height` sur l'accueil, et en plus `article:published_time`, `article:modified_time` et `author` sur un article.

Constat de Marc le 7 décembre 2026 après l'installation de la 1.3.2 : les nouvelles balises n'apparaissaient pas sur universguitare.be. Cause : une mise à jour du moteur ne remplace jamais `var/templates/` (les thèmes appartiennent au site), donc le thème installé n'avait pas reçu la ligne `meta_social_extra` ajoutée à son `index.tpl`. Le moteur insère maintenant lui-même le bloc avant `</head>` lorsque le thème actif ne l'affiche pas (`PageMetadata::withSocialTags()`), sans doublon pour les thèmes qui l'affichent. Aucune action sur les thèmes n'est nécessaire. Test ajouté dans `tools/smoke_test_social_tags.php`.

# P3 1.3.2 — aperçus de partage : Open Graph et cartes X complétés (publiée)

**Publiée le 7 décembre 2026** (release `v1.3.2`, commit `7c281ac`), après fusion dans `main` sur accord de Marc ; archive construite par la CI (run 47835904723), signée par Marc. Empreinte SHA-256 de `P3-1.3.2.zip` : `b557db0ccd0b0fa9932b5b6fcaca19452cc2d0ca7a0aeab4d0162c91c99d12d7`. Signature (clé officielle) et empreinte revérifiées après téléchargement depuis la release ; 688 fichiers de l'archive identiques, octet par octet, au commit testé.

Demande de Marc du 7 décembre 2026 (item « Aperçus de partage » de la feuille de route). Le moteur produisait déjà les balises de base ; ce lot comble les manques. [Spécification](docs/specification-apercus-partage.md).

- **Moteur** : `og:locale`, `og:image:secure_url`, `og:image:alt` et `twitter:image:alt`, `og:image:width` et `og:image:height` (images locales uniquement), `article:published_time`, `article:modified_time` et `author` pour les articles, `twitter:site`. Tout est échappé ; une image ou un média hors http(s) ou hors du site est ignoré. Les 15 thèmes affichent le bloc par une seule ligne (`meta_social_extra`).
- **Réglage** facultatif « Compte X du site » (Configuration › Référencement et partages), vide par défaut ; l'image par défaut reste l'en-tête actuel.
- **Articles 1.6.0** : champ facultatif « Média de partage » (colonne `share_media`, migrée automatiquement ; incluse dans l'historique et la corbeille) qui alimente `og:video` / `og:audio` avec `:secure_url` et `:type`.
- **Tests** : `tools/smoke_test_social_tags.php` et `var/modules/articles/tests/smoke_test_share_media.php`, enregistrés dans `validate_release.php`.
- **À faire par Marc** : vérifier l'aperçu sur Facebook, LinkedIn et X (accueil, article avec et sans image) après publication.

# P3 1.3.1 — recherche approchante bornée et outil de mesure de charge (publiée)

**Publiée le 7 décembre 2026** (release `v1.3.1`, commit `7fea000`), après fusion dans `main` le 6 décembre sur demande de Marc (chantier #61, mesure de la charge en local) ; archive construite par la CI (run 47668943966), signée par Marc. Empreinte SHA-256 de `P3-1.3.1.zip` : `292fd313e7c4ffde69c46850a3ba1a0ff759af698f256cbf07e2376a887c75c4`. Signature (clé officielle `26aa2418…`) et empreinte revérifiées après téléchargement depuis la release ; 685 fichiers de l'archive identiques, octet par octet, au commit testé. Installée sur Univers Guitare le 7 décembre 2026 (confirmation de Marc) ; contrôle public du même jour : la recherche d'un mot avec faute (« fendar ») renvoie bien les résultats approchants de « fender ».

Mesure faite par Marc sur son installation locale (XAMPP) avec le nouvel outil `tools/load_test.php`, environ 47 000 requêtes, aucune erreur : accueil, article, recherche exacte et recherche avec une faute de frappe tiennent largement la charge (environ 300 pages par seconde à 10 visiteurs simultanés, 0,2 s de réponse à 50). Le pire cas de la recherche approchante (120 caractères de mots inexistants, 12 comparaisons au vocabulaire entier) coûtait 214 ms par requête, environ 12 fois une page normale, soit 30 requêtes par seconde au plus et plus de 5 s de réponse à 50 clients : le point laissé ouvert par l'audit finecomb du 1er décembre.

- **Recherche 1.0.8** : au-delà de quatre mots inconnus dans une même recherche, la correction approchante est abandonnée (ce n'est plus une faute de frappe) ; la correction approchante est limitée à 20 par minute et par adresse (`RateLimiter::consumeMany`), au-delà de quoi seuls les résultats exacts sont renvoyés, sans message d'erreur. La recherche exacte n'est jamais limitée. Les fautes de frappe courantes (un ou deux mots) sont corrigées comme avant.
- **Outil de mesure** `tools/load_test.php` : requêtes GET simultanées (1 à 50 clients) sur l'accueil, un article et trois recherches ; refuse toute adresse qui n'est pas locale ; résultats en tableau et en CSV. Il ne fait pas partie de la distribution.
- **Tests** : `var/modules/search/tests/smoke_test_typos.php` étendu (plafond de quatre mots, limiteur refusé, vrai `RateLimiter` : vingt corrections puis refus, autre adresse non touchée, recherche exacte toujours servie). `tools/validate_release.php`, `smoke_test_home_http.php` et `smoke_test_install_routes.php` : OK.
- **Limites** : mesures faites sur un PC, pas sur un hébergement mutualisé ; elles servent à comparer, pas à annoncer une capacité. Les essais sur LWS (par exemple sur un sous-domaine de test) et l'éventuel cache applicatif restent à décider.

# P3 1.3.0 — refonte de Gestion des modules (publiée)

**Publiée le 3 décembre 2026** (release `v1.3.0`, commit `f364adb`), archive construite et signée par Marc.

Demande de Marc du 3 décembre 2026 : poursuivre l'ergonomie du back-office après Composer l'accueil, cette fois sur l'écran « Gestion des modules » (`Admin-config-modules.html`). Maquette validée par Marc le 3 décembre 2026 (« c'est bon, on fonce »).

- **Vue d'ensemble** scindée en deux groupes : « Modules du moteur » (toujours actifs, sans bouton) et « Autres modules », dont chaque ligne ouvre une fiche dédiée pour activer, désactiver ou désinstaller le module (garder les données ou tout supprimer, comme avant).
- **Ajout d'un module** replié par défaut dans un volet repliable, pour alléger la page d'accueil de l'écran.
- **Données conservées** : nouvel écran listant les données laissées par d'anciens modules désinstallés, avec suppression définitive confirmée par la saisie du nom du module et copie de sécurité automatique avant suppression. Relie enfin à l'interface les méthodes `ModuleLifecycle::retainedData()` et `purgeData()`, en place côté moteur mais jusqu'ici sans écran.
- **Sécurité** : nouveau refus serveur d'activer ou de désactiver un module du moteur par requête POST directe, cohérent avec le refus déjà en place pour sa désinstallation.
- Mécanismes serveur de sauvegarde, de désinstallation et de conservation des données inchangés ; seules les pages d'administration changent.
- Documentation (`UX-BACK-OFFICE.md`, aide intégrée) et feuille de route mises à jour.
- **Tests** : `smoke_test_module_manager_http.php` et `smoke_test_module_manager_ui.php` étendus aux nouvelles fiches, au nouvel écran de données conservées et au refus serveur ; ensemble des tests `tools/smoke_test_*.php` et `tools/validate_release.php` repassés sans régression nouvelle.

Essai de Marc en local, validé le 3 décembre 2026 (« test ok. la suite »).

- **Rattrapage des schémas de modules déjà installés (3 décembre 2026)** : demande de Marc avant publication, après relecture de l'audit finecomb. Un `desc.csv` modifié dans un module n'était appliqué qu'à l'installation de ce module, jamais relu lors d'une mise à jour du moteur sur un site déjà en place — seul Articles avait reçu un correctif ponctuel (migration 12, 1.1.1). `Application::migrate()` appelle désormais `BundledModuleSynchronizer::synchronizeIfNeeded()` à chaque requête : pour tout module déjà installé (livré avec le moteur ou tiers), il complète les colonnes ou tables que son desc.csv déclare aujourd'hui, sans jamais installer un module qui ne l'est pas encore (`home` et les autres modules optionnels restent inactifs tant que l'administrateur ne les installe pas). Gratuit tant que la version du moteur n'a pas changé depuis le dernier rattrapage (`module_sync_state`, migration de schéma 13). Un module en défaut ne bloque plus les autres ni le site : chaque module est traité isolément, les erreurs sont journalisées (`error_log`) et retentées à la requête suivante. Test de non-régression dans `tools/smoke_test_bundled_module_sync.php`, reproduisant le scénario généralisé de la 1.1.1.
- **Copies de sécurité et données conservées (audit finecomb, relu le 3 décembre 2026)** : vérifiés à cette occasion. La purge des copies de `var/private/module-data` au-delà des trois dernières (`ModuleLifecycle::KEPT_BACKUPS`) était déjà en place depuis la 1.1.1 et reste testée dans `smoke_test_module_lifecycle.php`. L'écran « Données conservées » de cette version relie désormais `retainedData()`/`purgeData()` à l'interface (voir plus haut) ; les deux points de l'audit sont clos.

Essai de Marc en local validé le 3 décembre 2026 (« je valide, publie »).

# P3 1.2.0 — refonte de Composer l'accueil (publiée)

**Publiée le 2 décembre 2026** (release `v1.2.0`, commit `c56d58a`), archive de la CI signée par Marc ; SHA-256 de `P3-1.2.0.zip` : `1704938ea5086de885155265cf223efa454c1fd4b630d4ebb4fe177e268cc10c`. Signature et empreinte revérifiées après téléchargement depuis la release ; contenu identique, fichier par fichier, à l'archive testée localement.

Demande de Marc du 2 décembre 2026 : l'écran « Composer l'accueil » (`Admin-home.html`, Rédaction et contrôles mélangés dans un formulaire dense) était « un fouillis de fonctions. Impossible de s'y retrouver facilement. Incompatible avec un CMS pour les nuls. » Réglages de l'accueil et Résultats de l'accueil ne changent pas.

- **Vue d'ensemble** : la page liste les zones de l'accueil, permet de les réorganiser (glisser ou boutons haut/bas) et de les activer ou désactiver en un clic, sans ouvrir de formulaire.
- **Édition par zone** (`Admin-home-edit-<id>.html`, `Admin-home-new.html`) : un écran séparé par zone pour son type, sa mise en page, son image et son texte, avec une aide qui change selon le type choisi (articles, derniers articles, actualité, affiliation, texte).
- Mécanismes serveur de sauvegarde et de suppression inchangés ; seules les pages d'administration changent. Deux bugs réels trouvés et corrigés en testant dans un vrai navigateur (Playwright/Chromium), avant même l'essai de Marc : la réorganisation affichait du JSON brut au lieu de la page, et le bouton « Enregistrer » d'une zone était bloqué en silence par la case de confirmation de suppression cachée.
- Ancienne prévisualisation de la composition complète (fenêtre JS) retirée, remplacée par le même principe que Menu et Articles (un lien « Aperçu » vers le site).
- Accueil 1.2.0. Documentation (`UX-BACK-OFFICE.md`, aide intégrée), notes de version et feuille de route mises à jour.
- **Tests** : `smoke_test_home_http.php`, `smoke_test_home.php`, `smoke_test_home_metadata.php`, `smoke_test_admin_navigation.php`, `smoke_test_localization.php`, `smoke_test_module_conformity.php`, `smoke_test_documentation.php`, et un passage complet en navigateur réel (réorganisation, édition avec image, erreur de validation avec formulaire conservé, ajout de zone, largeurs responsives).

Essai de Marc en local, validé le 2 décembre 2026.

# P3 1.1.1 — correctifs : date de mise à jour des articles, copies de sécurité, adresses en double (publiée)

**Publiée le 1er décembre 2026** (release `v1.1.1`, commit `70c136e`), archive de la CI signée par Marc ; SHA-256 de `P3-1.1.1.zip` : `1df41f7c8d274609e163baa57627b61a08b3898aefa9c6bffebe8f5581ed0d73`. Signature et empreinte revérifiées après téléchargement depuis la release ; contenu identique, fichier par fichier, à l'archive construite et testée localement.

Défaut signalé par Marc le 1er décembre 2026 sur un site existant : enregistrer un article avec la case « signaler la mise à jour aux lecteurs » cochée échouait avec `SQLSTATE[HY000]: General error: 1 no such column: content_updated_at`, et l’enregistrement entier était annulé.

- **Cause** : Articles 1.5.1 (P3 1.0.2) a ajouté la colonne `content_updated_at` dans son `desc.csv`. Ce fichier n’est appliqué qu’à l’installation du module ; aucune mise à jour du moteur ne l’applique à un site existant. Les tests partaient tous d’une installation neuve. C’est la seule colonne concernée depuis la 1.0.0 (vérifié sur tous les `desc.csv`).
- **Correctif** : migration 12 (schéma 12), qui ajoute la colonne si elle manque, sans reconstruire la table ni toucher aux données. Une base passée en schéma 12 ne s’ouvre plus avec P3 1.1.0 : en cas de retour arrière, restaurer aussi la base du point de restauration.
- **Contournement avant mise à jour** : décocher la case « signaler la mise à jour » ; l’enregistrement fonctionne.
- **Tests** : `smoke_test_article_review.php` simule un site en schéma 11 sans la colonne (échoue sans le correctif) ; `smoke_test_database.php` attend le schéma 12.
- **Copies de sécurité des modules** : chaque « Désinstaller et tout supprimer » laissait une copie complète de la base dans `var/private/module-data`, jamais nettoyée, et chaque mise à jour du moteur recopiait toutes ces copies dans son point de restauration. Seules les trois dernières copies sont désormais gardées (avec leurs réglages) ; ce dossier est exclu des points de restauration et laissé en place lors d’un retour arrière. Tests dans `smoke_test_module_lifecycle.php` et `smoke_test_core_updater.php`.
- **Adresses e-mail en double** : la gestion des comptes acceptait de donner à un compte l’adresse d’un autre ; « mot de passe oublié » refusait alors de fonctionner pour les deux. La création et la modification d’un compte refusent désormais une adresse déjà utilisée, avec un message en français. Test HTTP dans `smoke_test_install_routes.php`.
- **Règle de développement** (AGENTS.md) : toute évolution de la base doit atteindre les sites existants, avec migration et test partant d’une base ancienne.
- **Reste à traiter** (feuille de route) : appliquer automatiquement aux sites existants les évolutions de schéma des modules livrés avec le moteur, pour que ce cas ne se reproduise pas.

# P3 1.1.0 — contrat d'extension 1.1, cycle de vie des modules, correctifs de sécurité (publiée)

**Publiée le 1er décembre 2026** (release `v1.1.0`, commit `77a2092`), après validation de Marc en local ; archive construite par la CI, signée par Marc. Empreinte SHA-256 de `P3-1.1.0.zip` : `a9a444ac4121f0971466752b372b3211c1d27a00f74a543c37a45f26ac1a6fad`. Signature et empreinte revérifiées après téléchargement depuis la release ; contenu identique, fichier par fichier, à l'archive testée en local. Deuxième lot du contrat d'extension 1.1 ([spécification](docs/contrat-extension-1-1.md), [guide](docs/contrat-modules.md), [plan technique](docs/plan-technique-mod-00-mod-09.md)) : MOD-00 (règle écrite et contrôle automatique) et MOD-09 (cycle de vie complet).

- **Conformité (MOD-00)** : tout module est contrôlé avant installation, depuis le catalogue comme depuis un ZIP manuel. Fautes graves refusées (manifeste, fichiers interdits, syntaxe PHP, tables du moteur, etc.), le reste signalé. Outil en ligne de commande `php tools/check_module.php <dossier|zip>` ; module d'exemple complet dans `tools/fixtures/modules/exemple/`. Nouvelles balises facultatives de `desc.xml` : `ExtensionContract`, `Bundled`, `OwnedTables`, `Settings`.
- **Cycle de vie (MOD-09)** : désinstallation en un seul écran (garder les données ou tout supprimer, copie de sécurité automatique, rien à saisir), registre de propriété des tables. Les modules livrés avec le moteur (Articles, Accueil, Recherche, Menu) se désactivent mais ne se désinstallent pas.
- **Correctif de sécurité (audit finecomb du 1er décembre 2026)** : « Désinstaller et tout supprimer » croyait `desc.xml` sur parole. Un module déclarant `<Settings>config</Settings>` (ou portant le préfixe `config`) et `<OwnedTables>news</OwnedTables>` passait la conformité, puis sa suppression effaçait `var/sys/config.json` (le site se croyait non installé et rouvrait `install.php`), les réglages d'autres modules et la table des actualités. Désormais : la conformité refuse les réglages réservés au moteur ou à un autre module et les tables du moteur ou des modules livrés ; la suppression ne retire que ce qui appartient vraiment au module, même pour un module installé avant ce contrôle ; les réglages supprimés sont copiés avec la base. Tests de non-régression dans `smoke_test_module_conformity.php` et `smoke_test_module_lifecycle.php`.
- **Correctif de sécurité : installeur (audit du 1er décembre 2026)** : si `var/sys/config.json` disparaissait (transfert FTP, mise à jour interrompue, erreur de manipulation), `install.php` se rouvrait au public et n’importe qui pouvait réinstaller le site et en créer l’administrateur ; seule une base nommée `portix2.sqlite` bloquait l’opération, alors qu’une installation neuve crée une base au nom aléatoire. Reproduit à la racine et en sous-dossier. Désormais, toute base du dossier `database/` contenant des comptes (ou illisible) bloque l’installeur, à l’affichage comme à l’envoi du formulaire, sans révéler le nom de la base. Test HTTP de non-régression dans `smoke_test_install_routes.php`.
- **Connexion et compte (audit du 1er décembre 2026)** : changer l’adresse e-mail du compte exige désormais le mot de passe actuel (une session volée ne suffit plus à s’approprier le compte par « mot de passe oublié ») ; une adresse déjà utilisée par un autre compte est refusée ; changements d’adresse et de mot de passe inscrits au journal d’audit (`user.email_changed`, `user.password_changed`) ; essais du mot de passe actuel limités comme à la connexion. La limitation des tentatives de connexion réserve désormais chaque essai dans la même transaction (`RateLimiter::reserve`) : des requêtes simultanées ne passent plus toutes la vérification. Un pseudo inconnu ou un ancien compte MD5 demandent le même travail de calcul qu’un compte récent : le temps de réponse ne révèle plus si un pseudo existe (mesuré : 57 ms contre 59 ms, contre 0 ms avant). Libellé « Ancien mot de passe » renommé « Mot de passe actuel ». Tests de non-régression dans `smoke_test_rate_limiter.php` et `smoke_test_install_routes.php`.
- **Nettoyage HTML des articles et actualités (audit du 1er décembre 2026)** : un lien écrit `javascript:///%0a…` ou `data:///…` échappait au contrôle des liens, car `parse_url()` n’y trouve pas de schéma ; il était conservé comme un lien relatif. Un rédacteur pouvait ainsi piéger un lien visant l’administrateur ; l’exécution restait bloquée par la politique de sécurité (CSP) des navigateurs récents. Le schéma est désormais lu comme le fait un navigateur : seuls les liens relatifs, `http`, `https` et `mailto` sont conservés. Le nettoyage s’appliquant aussi à l’affichage, les liens déjà enregistrés sont neutralisés sans modifier la base. Test de non-régression dans `smoke_test_html_sanitizer.php`.
- **Migration 11 (schéma 11)** : les journaux `audit_logs` et `application_logs` passent sous la propriété du moteur (`core`) ; les anciens descripteurs de Statistiques sont retirés. Aucune donnée n'est modifiée. Statistiques 2.1.1.
- **Module désactivé = module muet** : la recherche n'indexe plus Articles ni Actualités désactivés, et une actualité n'est plus servie à son adresse quand son module est désactivé (deux fuites trouvées et corrigées). Test HTTP dédié.
- **Catalogue** : Articles n'est plus proposé comme extension autonome (livré avec le moteur) ; ZIP et empreinte retirés, ancrage de confiance déplacé sur le commit `72d476e`, qui fait partie de l'historique de `main` ; le catalogue n'a pas changé depuis, aucun réancrage n'est nécessaire.

Versions des modules livrés : Statistiques 2.1.1, Recherche 1.0.7 (Articles et Actualités désactivés exclus de l'index). Installée sur Univers Guitare le 1er décembre 2026 (confirmation de Marc). Vérifié le même jour en production : en-têtes de sécurité présents (CSP sans `unsafe-inline` pour les scripts, `X-Frame-Options`, `nosniff`, HSTS) ; `var/sys/config.json`, `database/`, `var/private/` et `sessions/` refusés (403) ; `install.php` fermé.

# P3 1.0.3 — emplacements partagés et point d'accroche des pages publiques (publiée)

Première étape du contrat d'extension 1.1 ([spécification](docs/contrat-extension-1-1.md)), préparée pour accueillir le module Partage social 1.0.0. Aucune migration de données ; aucun module existant n'est modifié dans son comportement.

- Gabarits : un emplacement peut désormais recevoir plusieurs contributions (`Template::addSlot()`), rendues l'une après l'autre. `setSlot()` garde son comportement. Nouveau `Template::get()` pour lire une valeur déjà définie.
- Manifeste : nouveau champ facultatif `PublicPageHook`, un fichier PHP du module exécuté sur les pages publiques une fois le contenu et ses métadonnées prêts (URL canonique, robots, titre). Il est isolé : une erreur dans le module est journalisée et la page s'affiche quand même. Jamais appelé dans l'administration.
- Articles 1.5.1 et Actualités 1.0.2 : trois emplacements sur la page d'un contenu, `heading_actions` (dans l'en-tête, à côté du titre et du lien d'édition), `content_before` et `content_after`. Sans module qui les utilise, la page est inchangée.
- Partage social 1.0.0 (module, fourni désactivé) : voir `var/modules/share/README.md`.
- Back-office : icône « partager » pour l'entrée de Configuration du module.

Limites : emplacements ajoutés seulement sous le contenu des articles et des actualités ; pas encore de « colonne » latérale ni d'emplacement pour les 15 thèmes (les emplacements sont dans les gabarits des modules, pas dans les thèmes). Partage social n'a pas été validé visuellement sur les thèmes ni sur un vrai réseau. Retour arrière : réinstaller les fichiers 1.0.2.

Essai de Marc en local, puis en production sur Univers Guitare le 30 novembre 2026.

**Publiée le 30 novembre 2026** (release `v1.0.3`, commit `a2ac758`), archive signée par Marc ; signature et empreinte revérifiées après téléchargement depuis la release.

# P3 1.0.2 — signalements de bêta-test et auteur et dates des articles

Correctif de la 1.0.1. Une colonne est ajoutée automatiquement à la table des articles ; aucune donnée existante n'est modifiée.

- Écran « Connexion requise » ([#68](https://github.com/portix1/P3/issues/68)) : sans menu latéral, la page passe sur une seule colonne ; la carte n'est plus comprimée.
- Titres d'onglets du back-office ([#70](https://github.com/portix1/P3/issues/70)) : chaque page porte son nom (Tableau de bord, Rédaction, Administration, Configuration, page ouverte), suivi du nom du site.
- Articles 1.5.0 :
  - liste des articles ([#69](https://github.com/portix1/P3/issues/69)) : les actions passent sous le titre, toutes visibles ; les titres gardent toute la largeur ;
  - auteur, date de publication et date de mise à jour affichés sous le titre, chacun réglable dans Configuration › Menu et affichage des articles ; repli sur l'auteur par défaut du référencement puis sur le nom du site ;
  - case « Signaler cette mise à jour aux lecteurs », cochée par défaut sur un article publié ; la date de mise à jour visible et la date transmise aux moteurs (dateModified) suivent ce signalement, plus la date technique de chaque enregistrement.
- Diagnostics : les comptes encore au format MD5 sont nommés, avec la marche à suivre.

Signalements #68 à #70 : merci au bêta-testeur qui les a reproduits sur la 1.0.0.

Limites : les articles existants n'ont pas encore de date de mise à jour signalée ; seule leur date de publication s'affiche jusqu'à leur prochaine mise à jour signalée. Retour arrière : réinstaller la 1.0.1 ; la colonne ajoutée est ignorée.

**Publication conditionnée à l'accord de Marc, à la signature hors dépôt du ZIP final et à la vérification de sa provenance.**

# P3 1.0.1 — correctifs Windows / XAMPP et lien vers le tableau de bord, Statistiques 2.1.0

Correctif de la 1.0.0, sans migration de données.

- Sauvegardes et points de restauration : le verrou de mise à jour `var/sys/core-update.lock` n'est plus copié. Sous Windows (constaté sur XAMPP avec une installation 0.9.11), ce fichier reste ouvert par le moteur et sa copie faisait échouer l'opération avec le message « Point de restauration incomplet ». Le verrou lui-même reste en place ; la restauration l'ignorait déjà.
- Site public : pour le personnel connecté, les deux liens « Gestion de contenu » et « Configurer », qui ouvraient tous deux le tableau de bord, sont remplacés par un lien unique « Tableau de bord » dans les 15 thèmes fournis (versions de correctif, empreintes à jour). Les libellés anciens restent disponibles pour les thèmes tiers. Demande de Marc du 29 novembre.
- Lecture des articles (Six Cordes UX Clair) : le texte justifié reste justifié sur tablette et ordinateur, mais s'aligne à gauche sur téléphone (640 px et moins). La règle de justification ajoutée le 15 novembre s'appliquait aussi aux téléphones et étirait les espaces entre les mots. Décision de Marc du 29 novembre ; test de lecture mobile adapté. Le thème Six Cordes UX Clair v018 0.1.15 apporte la même correction aux sites encore en 1.0.0.
- Statistiques 2.1.0 : les robots et les IA consultant une page pour un utilisateur ne sont plus comptés comme lecteurs ; ils sont comptés à part, par type et par page. Provenance des visiteurs classée, utm_source, export CSV détaillé.
- Tests : la sauvegarde automatique et le point de restauration manuel sont vérifiés avec ce verrou ouvert. Les contrôles de distribution acceptent désormais toute version stable à partir de 1.0.0, et plus seulement 1.0.0.

Mise à jour depuis 1.0.0 sous Windows (XAMPP) : pendant la mise à jour, c'est encore le code 1.0.0 qui crée la sauvegarde, avec le défaut corrigé ici ; le bouton de mise à jour risque donc d'échouer. Installer la 1.0.1 à la main sur ces postes (copie des fichiers en conservant base de données, médias, configuration et thèmes personnalisés). Sous Linux, dont LWS, la mise à jour par le bouton fonctionne normalement.

Limites : les tests automatisés tournent sous Linux, où un fichier ouvert reste copiable ; ils vérifient l'exclusion du fichier, pas le refus de Windows lui-même. L'essai sous XAMPP Windows reste à faire par Marc. Modules intégrés : Articles 1.4.12, Accueil 1.1.2 et Téléchargements 1.0.1, inchangés ; Statistiques passe de 2.0.4 à 2.1.0 (provenance classée, passages des robots et des IA comptés à part, voir docs/statistiques-2-1.md), déjà installé sur Univers Guitare le 27 novembre. Retour arrière : réinstaller les fichiers 1.0.0 ; aucune migration n'est à annuler.

**Publication conditionnée à l'accord de Marc, à la signature hors dépôt du ZIP final et à la vérification de sa provenance.**

# P3 1.0.0 — première version stable, publication après signature

Version construite à partir de la candidate 0.9.11 validée. Les corrections suivantes sont incluses :

- Back-office séparé en trois espaces : Rédaction, Administration, Configuration ; fonctions regroupées par module.
- Rédaction : publication directe selon les droits individuels ou soumission à relecture depuis le formulaire. Le tableau de bord administrateur signale les articles à valider, avec compteur et lien filtré.
- Relecture : protection des actions d'approbation depuis une liste périmée.
- Installation : correction des chemins en racine et sous-dossier, protections Apache et parcours de connexion.
- Téléchargements : fichiers sans catégorie et liens courts.
- Sécurité, permissions, restauration, performances et accessibilité : améliorations consolidées sur la série 0.9.
- Modules intégrés : Articles 1.4.12, Accueil 1.1.2, Téléchargements 1.0.1.

La distribution du module Articles 1.4.12 est incluse dans le noyau 1.0.0. Le catalogue autonome figé annonce encore Articles 1.4.9, qui reste inchangé jusqu'à sa publication autonome vérifiée.

**Publication stable conditionnée à la signature hors dépôt du ZIP final et à la vérification de sa provenance.** Les essais réels sur d'autres hébergements et le parcours LWS demeurent des limites connues.

# P3 0.9.11 — candidate de validation avant 1.0.0

Candidate complète construite sur la 0.9.10 consolidée. Elle préserve les correctifs d'installation, de routage et de protection des validations d'articles obsolètes.

- Administration : Affiliation, Téléchargements, composition de l'accueil et résultats ; réglages de l'accueil en Configuration.
- Rédaction : possibilité pour un rédacteur soumis à relecture d'enregistrer un article et de demander sa publication directement depuis le formulaire, sans autorisation de publication directe.
- Articles 1.4.11 et Accueil 1.1.2 ; versions de candidate incluses dans le paquet complet.
- Corrections d'accessibilité, tests de navigation, notices et guides actualisés.

**Statut : candidate non publiée.** Cette version ne devient 1.0.0 qu'après validation explicite de la candidate et nouvelle vérification de l'archive et de sa signature. Ne pas utiliser sur un site en production sans sauvegarde préalable et essai sur une copie.

# P3 0.9.10 — archive regroupée pour essais locaux

Archive complète de test. Inclut les correctifs d’installation et du .htaccess, la protection des actions de relecture, le regroupement de Configuration par module, les consignes consolidées et le correctif Téléchargements 1.0.1 en Administration, avec catégories facultatives et liens courts. Articles 1.4.10 et Accueil 1.1.1 sont inclus.

Le test de sécurité des téléchargements utilise désormais la nouvelle adresse attendue par le template. Le code publié et les versions de test restent distingués. La refonte complète de Téléchargements conserve son cadrage ultérieur.

# En préparation — Configuration par module

- Une seule entrée par composant dans Configuration et son menu latéral. Les composants à plusieurs fonctions ouvrent une page-menu, les fonctions uniques restent directement accessibles.
- Accueil 1.1.1 fournit les intitulés Configuration de l’accueil, Réglages, Composer et Résultats. La protection des contenus est regroupée et les fonctions du moteur figurent dans Configuration du site.
- Regroupement générique des contributions des modules, fil d’Ariane avec retour au composant, contrôle des rôles et disparition des modules désactivés. Les adresses existantes restent utilisables.

# En préparation — Articles 1.4.10

- Relecture depuis la liste des articles. Si le contenu ou l’état enregistré diffère depuis l’affichage, l’approbation et le retour pour correction sont refusés. P3 invite à recharger la liste et à relire la version actuelle.
- La comparaison et le changement d’état sont effectués dans une même transaction. Une action en double ou un verrou SQLite concurrent ne publie pas de version imprévue.
- Les listes ouvertes avant cette mise à jour doivent être rechargées. Le catalogue de module publié reste en 1.4.9 pendant la validation de cette candidate.

# P3 0.9.9

- Installation neuve : le bouton « Ouvrir P3 » mène directement à la racine. La réécriture Apache des pages HTML utilise une cible absolue à la racine du domaine et une cible relative en sous-dossier. Tests du routage Apache et du parcours complet installation, connexion et administration aux deux emplacements.
- Six Cordes UX Clair : respect de la justification des articles, sans césure automatique. Variante v018 0.1.13 avec en-tête et menu principal à angles droits et sans arrondis du côté droit des panneaux concernés. Sur un site existant, installer le thème séparément depuis Configuration → Thèmes.
- Recherche : reconstruction automatique d’un index corrompu. Si la reconstruction est bloquée, les résultats restent accessibles sur la page habituelle. Le diagnostic est affiché en administration.
- Statistiques 2.0.4 : exclusion des visites portant un marqueur d’audit d’Univers Guitare.

# P3 0.9.8 — documentation

- Deux guides distincts pour l’administration et la rédaction, accessibles depuis le README. Les guides d’installation, de maintenance et de bêta-test complètent la documentation. Les articles livrés à l’installation reprennent les parcours actuels de mise à jour, de relecture et de diagnostic.

# P3 0.9.7 — performances

- Le routage et le rendu partagent la liste ordonnée des modules chargée pour la requête. Les pages rendues évitent ainsi une requête SQLite redondante.

- Le tableau de bord lit les manifestes des thèmes pour signaler les mises à jour. L’inventaire et les opérations sur les paquets conservent leurs contrôles de fichiers.

# P3 0.9.6 — accessibilité du back-office

- Dans la fiche de compte, le lecteur d’écran peut lire les aides du pseudonyme et de l’adresse e-mail après le nom du champ.

- Les tableaux des diagnostics et de l’inventaire des thèmes ont une zone de défilement nommée, accessible avec Tab et signalée par un contour visible.

- Le menu mobile place le focus sur son premier lien à l’ouverture. Échap ferme le menu et redonne le focus au bouton. Le tableau de bord courant est annoncé dans le menu.
- Tab permet de quitter l’éditeur d’article. Dans un tableau, Échap puis Tab passe au champ suivant. Le focus de l’éditeur est visible et son texte d’aide est associé au champ de contenu.

# P3 0.9.5 — installation, mise à jour et restauration

- La restauration préserve les règles Apache ou IIS présentes à la racine du site. Un test reproduit l’état laissé par une interruption et vérifie le rétablissement des données et la levée de la maintenance.

- Une sauvegarde SQLite endommagée est refusée avant le remplacement des fichiers. Si une restauration échoue après avoir commencé, le site reste en maintenance.

- Le schéma SQLite 10 s’installe une seule fois sous verrou SQLite. Les requêtes suivantes vérifient sa version en lecture seule.
- P3 conserve la maintenance si le retour arrière automatique échoue. Les protections racine et les protections des dossiers sont testées séparément sous Apache.

# P3 0.9.4 — sécurité et permissions

Version publiée le 14 novembre 2026. La version stable 0.9.3 est publiée et installée en production selon le mainteneur.

- Clé publique officielle intégrée au moteur : aucune opération FTP pour les nouvelles installations ; contrôle de son empreinte SHA-256. Une clé locale existante reste prioritaire et ne peut pas être remplacée par le nouvel updater. Une clé locale invalide provoque un refus. La clé privée reste exclusivement hors dépôt.
- Distribution : exclusion des fichiers de clés usuels, sauf la clé publique officielle à son chemin exact ; tests de régression ajoutés. Les installations 0.9.3 nécessitent encore une installation ponctuelle de la clé locale pour effectuer leur première mise à jour signée.
- Actualités : contrôle des droits individuels de création, modification et publication ; filtrage des brouillons inaccessibles ; épinglage réservé aux administrateurs. Les brouillons sont publiés par l’administrateur si le rédacteur n’a pas la publication directe.
- Sessions et formulaires : jetons vides refusés, identifiants de session stricts, réponses avec session non mises en cache, Vary: Cookie et réinitialisation sans référent ; accès anonyme à l’administration renvoie 403.
- Aperçus privés : association au compte authentifié et à la version de ses droits ; suppression lors des changements d’authentification. Les anciens liens d’aperçu deviennent invalides, sans modification des articles ou actualités enregistrés.
- Restauration : préservation de la clé officielle vérifiée dans le fichier local lorsque la version restaurée ne la fournit pas ; conservation de la clé locale et du verrou de mise à jour existants.
- Vérification de version unifiée avec CoreUpdater ; message distinct lorsque la vérification est indisponible. Tests des trois états validés ; cache ancien, expiré, absent ou incohérent refusé, tests de régression ajoutés.
- Contact 1.1.2 : messagerie et réglages réservés aux administrateurs. Un ancien manifeste qui accordait l’accès aux rédacteurs ne peut plus rétablir ce droit.
- Médiathèque : consultation des usages réservée aux administrateurs pour protéger les références aux brouillons et les chemins internes. Ajout, sélection et description des images toujours accessibles aux rédacteurs.
- Restauration et mise à jour ne peuvent plus modifier simultanément l’installation ; verrou partagé et test de refus concurrent.
- Suivi de l’audit OpenCode : rotation des jetons CSRF après connexion et réinitialisation, refus des anciens jetons ; écriture atomique privée de config.json (0600 sur Unix). Un fichier déjà présent passe en 0600 à sa prochaine écriture.

- Cookies de session Secure si HTTPS direct ou URL HTTPS configurée, y compris derrière un proxy ; aucune confiance dans X-Forwarded-Proto pour cette décision. Le serveur doit rediriger HTTP vers HTTPS ; l’environnement local HTTP reste compatible.

- Anciens mots de passe MD5 : détection centralisée et comptage agrégé sans divulgation des empreintes ; conversion au premier login conservée et testée. Compatibilité transitoire maintenue pour éviter de bloquer les comptes anciens ; suppression prévue après migration ou réinitialisation.

- Diagnostics : contrôle des comptes MD5 sans affichage des empreintes et de la protection de config.json sur Unix.

- Sessions isolées par installation, y compris lorsque plusieurs sites partagent un domaine. Une reconnexion est nécessaire après la mise à jour.
- CSP : seuls les fichiers KaTeX utilisés sont autorisés sur jsDelivr. Les styles en ligne restent nécessaires à l’éditeur et aux contenus existants. Les sources vidéo et les polices des thèmes sont conservées.

## Historique 0.9.3

Publiée le 14 novembre 2026 et installation confirmée par le mainteneur. Validation automatisée finale : run 43589468620.

- Six protections Apache obligatoires dans les nouvelles archives : `database`, `sessions`, `tmp`, `var/sys`, `var/private` et `var/uploads/images`. Le nouvel updater les installe ; il conserve `.htaccess` et `web.config` racine et les règles locales des modules. Les règles personnalisées dans les six fichiers gérés doivent être reportées dans la configuration propre à l’hébergeur. Pour migrer depuis un ancien updater, installer manuellement les protections manquantes avant toute sauvegarde. Sur nginx, appliquer les protections équivalentes dans la configuration du serveur.
- Empreinte du catalogue réconciliée avec l'ancrage existant ; contrôle automatique ajouté. Aucun changement de catalogue ni de ZIP de module.
- Numéro de développement distinct, garde de publication stable et suppression de l'ancien workflow candidat.
- Deux premières passes CI réussies : PHP 8.2–8.5, distribution, Chromium et premier test Apache (runs 43581882348 et 43582976427). Troisième passe réussie (43583479742), incluant les six protections Apache et la construction de l’archive. La fixation de VERSION à 0.9.3 exige une ultime validation du commit exact.
- Vérification RSA/SHA-256 des mises à jour intégrée : toute signature absente ou invalide et toute clé de confiance manquante entraînent un refus. La CI ne publie plus automatiquement. Procédure de signature hors dépôt et initialisation de la confiance : SIGNED-RELEASES.md. La clé officielle RSA 3072 bits a été générée hors dépôt et sa clé publique contrôlée ; empreinte DER SHA-256 : `26aa2418c7795362ef7c258f688f0190707972466deea7631b50f9bb7586cda6`. La signature de l’archive définitive a été effectuée hors dépôt par le mainteneur.
- La restauration conserve les protections système, privées et des images ainsi que la clé publique locale. Les fichiers temporaires de mise à jour sont exclus des sauvegardes. Le test Apache isolé couvre les six protections et vérifie le maintien de l’accès aux fichiers publics autorisés. LWS reste à vérifier sur une installation réelle.

## Historique 0.9.2 (publiée le 13 novembre 2026)

- Espaces **Rédaction**, **Administration** et **Configuration** strictement distincts : la rédaction reste limitée au contenu ; la configuration et la structure du site sont réservées aux administrateurs.
- Choix individuel des droits : **relecture obligatoire** ou **publication directe** pour chaque rédacteur. Le choix de publication directe autorise aussi la correction de ses articles publiés.
- Circuit de relecture : demande de publication, validation par l'administrateur, retour motivé en brouillon, visibilité de la demande de correction.
- Recherche et filtres d'articles, pagination à 25 éléments, conservation du contexte de liste après modification.
- Formulaire simplifié, sauvegarde automatique privée toutes les 30 secondes et proposition de récupération d'un brouillon. La sauvegarde automatique **ne change jamais le statut de publication**.
- Migration SQLite de schéma **8 vers 9**, non destructive : ajout du champ `articles.review_note`. La sauvegarde automatique crée sa table privée `article_autosaves` au premier usage.

Le module Articles 1.4.9 est distribué avec le catalogue 0.9.2. La release publiée ne contient pas le CoreUpdater ajouté ultérieurement dans main. Avant toute mise à jour : sauvegarder fichiers et base, préserver les réglages LWS, les thèmes personnalisés et les médias ; ne pas relancer l'installateur. Voir README.md et ROADMAP.md.

## Administration : gestion des articles — 20 novembre 2026

Administration et son menu latéral présentent une entrée « Gestion des articles ». Elle ouvre une page-menu donnant accès aux catégories, aux séries et à l’ordre des articles. Les adresses et les fonctions existantes sont conservées. Le fil d’Ariane permet de revenir à cette page-menu et son entrée reste sélectionnée dans chaque fonction. Le regroupement partage le mécanisme de Configuration ; une fonction unique reste directe. Les permissions administrateur restent contrôlées côté serveur. Aucun changement de données ni de version propre au module Articles : ce parcours est fourni par le moteur candidat 0.9.10.
