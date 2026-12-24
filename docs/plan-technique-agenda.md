# Module Agenda 1.0.0 : annoncer des événements

Cadrage fait avec Opus le 24 décembre 2026, à partir d'une [maquette cliquable](https://claude.ai/artifact/Vv3jbhK8iVUXJAfzTrwZtE) approuvée par Marc le même jour. La maquette fait référence pour les écrans, ce plan pour les règles. Il sert de consigne pour le code (Sonnet), sur la branche `feature/agenda`. Aucun code n'est écrit à ce stade.

## 1. Ce qui est décidé

| Décision de Marc (24 décembre 2026) | Règle |
| --- | --- |
| Vente de billets | Lien vers un site externe, sans relation avec P3 |
| Réservation sans vente | Lien vers la page Contact |
| Complet | Case à cocher dans P3, par séance |
| Plusieurs dates | Un seul événement, plusieurs séances |
| Archives | Consultables par les visiteurs |
| Rythme | De quelques événements par an à 5 ou 6 par semaine |
| Encodage | Par l'administrateur, susceptible de changer |
| Accueil | Zone « Prochains événements » : place libre, nombre réglable, absente quand rien n'est prévu |
| Texte | Éditeur Quill de P3 |
| Lieu | Lien « Voir sur la carte » fabriqué à partir de l'adresse ; lien précis facultatif ; pas de carte affichée dans la page |
| Rangement | « Annoncer des événements » dans Rédaction |
| Anciens événements | Pas de reprise en 1.0.0 |

**Hors de la 1.0.0** : paiement, comptage des places, inscription en ligne, événements récurrents créés automatiquement (« tous les mardis »), import, abonnement au calendrier complet, publication programmée, versions précédentes, encodage par un rédacteur, recherche du site dans les événements.

## 2. Constats de départ (lus dans le code de la 1.6.3)

- Un module facultatif ne peut pas fournir de zone d'accueil : `HomeRepository::save()` a une liste fermée de types.
- Contact ne sait pas recevoir un sujet ou un message préparé. Après une erreur d'envoi, `contact/index.php` ne réaffiche pas non plus le sujet ni le message saisis.
- `PageMetadata::jsonLd()` ne décrit que des articles et des actualités.
- Le sélecteur de pages du menu (`PageCatalog::FUNCTIONS`) et l'accueil « Que voulez-vous faire ? » (`AdminNavigation::tasks()`) ont des listes fermées.
- **Adresses en conflit.** `Request::routeArguments()` donne au module toute adresse qui commence par son préfixe. Activer un module `agenda` rendrait introuvable un article existant nommé `agenda-2026.html`. Les nouveaux articles évitent déjà les préfixes réservés, pas les anciens.
- **Conversion WebP.** `WebpMigration::assertScope()` refuse toute conversion dès qu'une image PNG figure dans une table inconnue. Un seul événement illustré par un PNG bloquerait la conversion de tout le site.
- La corbeille commune et la recherche n'acceptent que des types de contenu fixés dans le code.
- La médiathèque cherche déjà les images utilisées dans toutes les tables : une image d'événement est protégée contre la suppression sans rien ajouter.

## 3. Ce que cela touche

| Composant | Version | Changement |
| --- | --- | --- |
| Agenda (nouveau, facultatif) | 1.0.0 | Tout le module, `MinimumP3` 1.6.4 |
| Moteur | 1.6.4 | Zone d'accueil fournie par un module, adresses en conflit, données d'événement, menus |
| Accueil (socle) | 1.3.2 | Affiche les zones fournies par un module, `MinimumP3` 1.6.4 |
| Contact | 1.1.6 | Sujet et message préparés, saisie gardée après une erreur |
| Médiathèque (socle) | 0.1.5 | Conversion WebP étendue aux images des événements |

Numéros à revoir si une autre version sort avant. Le moteur, Accueil et Contact ne nomment pas l'agenda dans leur logique : chaque évolution sert aussi aux autres modules. Seuls les libellés de menus et la liste de champs de la Médiathèque le citent, comme pour les autres modules officiels.

## 4. Données

Quatre tables, créées par `desc.csv` à l'installation. Désactiver le module garde tout ; le désinstaller suit la règle commune.

- **`agenda_events`** : `id`, `title`, `slug` (unique), `category_id`, `place_id`, `summary` (facultatif), `body`, `image`, `image_alt`, `mode` (`dates` ou `period`), `period_start`, `period_end`, `hours`, `price_kind` (`free`, `open`, `single`, `presale`), `price_cents`, `price_door_cents`, `price_note`, `booking` (`none`, `contact`, `external`), `booking_url`, `practical` (vide = infos communes du site), `status` (`draft`, `published`), `deleted_at`, `created_by`, `created_at`, `updated_at`, `published_at`.
- **`agenda_dates`** : `id`, `event_id` (suppression en cascade), `day`, `time`, `note`, `sold_out`, `cancelled`, `postponed_from`. Une séance, ou un rendez-vous (vernissage) quand l'événement est une période.
- **`agenda_places`** : `id`, `name`, `address`, `map_url`, `is_default`, `position`. Un lieu utilisé ne peut pas être supprimé, seulement modifié.
- **`agenda_categories`** : `id`, `name`, `slug`, `position`. Liste de départ : Concert, Théâtre, Exposition, Humour, Atelier. Modifiable ; supprimer une catégorie laisse ses événements sans catégorie.

**Dates en heure locale.** `day` (`AAAA-MM-JJ`) et `time` (`HH:MM`, facultative) sont gardées telles que saisies, sans passer en UTC : un spectacle à 20 h 30 reste à 20 h 30 même si le fuseau du site est corrigé plus tard. « Aujourd'hui » et l'export calendrier utilisent `SiteTime::zone()`. Une date impossible est refusée. Les dates techniques (`created_at`…) restent en UTC.

**À venir ou passé.** Une séance est à venir jusqu'à la fin de sa journée. Un événement est passé quand sa dernière séance, ou la fin de sa période, est passée. Tout est calculé à l'affichage, sans tâche programmée. Des séances toutes annulées restent visibles jusqu'à leur date, avec la mention « Annulé ».

**Prix** en centimes entiers, saisis avec virgule ou point, affichés selon la langue. Devise : euro en 1.0.0.

## 5. Pages publiques

| Adresse | Contenu |
| --- | --- |
| `agenda.html` | À venir, avec filtre par catégorie |
| `agenda-archives.html`, `agenda-archives-2026-12.html` | Mois passés, du plus récent au plus ancien ; recherche par titre et catégorie |
| `agenda-<nom-de-l-evenement>.html` | Fiche, conservée après l'événement |
| `agenda-calendrier-<numéro de séance>.html` | Fichier `.ics` à télécharger |

- `archives` et `calendrier` sont des noms réservés. Le numéro du fichier calendrier doit appartenir à un événement publié et non supprimé, sinon 404. Une période a son fichier sous `agenda-calendrier-periode-<numéro>.html`, en journées entières.
- **Liste** : regroupée par semaine quand un mois compte 8 dates ou plus, par mois sinon. Une période en cours est placée sous « En ce moment ». Un événement à plusieurs séances apparaît à chacune de ses dates.
- **Archives** : une page par mois et une liste des mois non vides. 6 événements par semaine pendant dix ans font environ 3 000 séances : index sur `day`, `event_id` et `period_end`, jamais de chargement complet.
- **Fiche** : image, dates, prix, texte, lieu, infos pratiques. Une date passée n'a plus de bouton. « Complet » et « Annulé » remplacent le bouton, « Reporté » montre la date initiale.
- **Réservation** : `external` ouvre `booking_url` (adresse `http` ou `https` seulement). `contact` ouvre la page Contact avec le sujet et le message préparés pour la séance choisie. Si Contact est désactivé, le lien devient un e-mail vers l'adresse de réservation des réglages ; sans cette adresse, l'écran d'encodage le signale et refuse la publication avec ce choix. Si Contact est désactivé plus tard, le bouton disparaît et la liste de l'administration le signale.
- **Voir sur la carte** : `https://www.google.com/maps/search/?api=1&query=<nom, adresse>`, encodé, 2 048 caractères au plus ([format documenté par Google](https://developers.google.com/maps/documentation/urls/get-started), sans clé). `map_url` le remplace s'il est rempli (`https` seulement, tout service de cartes accepté). Le lien porte `rel="noopener noreferrer"`. Pas d'adresse ni de lien : pas de « Voir sur la carte ». Rien n'est envoyé à Google avant le clic, et la politique de sécurité des pages ne change pas.
- **Calendrier** : heure convertie en UTC, texte échappé, lignes repliées à 75 octets, identifiant stable par séance, adresse de la fiche. Sans heure : journée entière. Avec heure mais sans durée connue : pas d'heure de fin inventée.
- **Moteurs de recherche** : titre, description et image par `PageMetadata` ; données `Event` par séance à venir, avec lieu, prix et état (prévu, annulé, reporté). Relire la documentation de Google au moment du code. Plan du site par `PublicSitemap` ; IndexNow par `PublishedContentEvents::announce()` à la publication, à la modification et au retrait.
- **Présentation** : feuille de style propre au module, limitée à ses blocs, qui hérite des couleurs et polices du thème. À vérifier sur tous les thèmes du catalogue, à 390 pixels comme à 1 280.

## 6. Écrans d'administration

**Rédaction › Annoncer des événements** (`Admin-agenda.html`), réservé à l'administrateur en 1.0.0.

- Onglets « À venir », « Passés », « Brouillons » et, s'il y en a, « Supprimés ». Recherche par titre. Sur chaque ligne : Modifier, Dupliquer, Voir, Supprimer.
- **Formulaire** dans l'ordre de la maquette : événement, dates, image, lieu, prix, réservation, présentation, infos pratiques. Boutons « Enregistrer le brouillon », « Voir l'aperçu », « Publier » ; pour un événement en ligne, « Enregistrer » et « Retirer du site ».
- **Publier** exige un titre, au moins une date (ou un début et une fin dans le bon ordre), un lieu, et l'adresse de la billetterie si ce choix est fait. Un brouillon n'exige que le titre. En cas de refus, toute la saisie est gardée et le message nomme ce qui manque.
- **Dupliquer** ouvre une copie en brouillon, sans date, avec l'heure de la première séance.
- **Nouveau lieu** ajouté dans le formulaire, enregistré avec l'événement et réutilisable ensuite.
- **Modification simultanée** : si l'événement a changé depuis l'ouverture du formulaire, l'enregistrement est refusé avec un message, sans perdre la saisie.
- **Supprimer** retire l'événement du site et le place dans « Supprimés », avec « Annuler » dans le message (mécanisme 1.5.9). « Récupérer » le remet en brouillon. « Effacer définitivement » passe par `PortixSecurity::requireConfirmation()`, donc par la file de validation.
- **Éditeur** : balisage `data-portix-editor`, route `Admin-agenda-upload-image.html`, nettoyage par `PortixHtmlSanitizer`. Image principale par le champ commun (`data-p3-image-field`). Aucun changement du moteur.
- **Aperçu** par `SessionPreviewStore`, non indexé, sans enregistrement.

**Configuration › Régler les services › Régler l'agenda** (`Admin-agenda-settings.html`) : infos pratiques communes, adresse e-mail de réservation, lieux (dont le lieu par défaut) et catégories. Infos et e-mail sont déclarés en `SettingsPanels`, avec préenregistrement ; tout envoi passe par la file de validation.

**Ouverture future aux rédacteurs** : `created_by` est rempli dès la 1.0.0 et toute vérification de droit passe par une seule classe (`AgendaPermissions`). L'ouverture demandera une décision de Marc sur la publication directe ou la relecture.

**Vocabulaire** : « événement », « séance », « lieu », « votre site ». Ne jamais supposer une association. Textes français et anglais.

## 7. Moteur 1.6.4

- **Zone d'accueil fournie par un module.** `<HomeSection>home-section.php</HomeSection>` dans `desc.xml`, sur le modèle d'`ArticleEditorSections`. Le fichier renvoie un objet qui implémente `Portix\Module\HomeSection` : `label()`, `help()`, `icon()` et `items(int $limit): array` (`title`, `url`, `summary`, `image`, `meta`, `badge`), plus le lien « Tout voir ». Le module fournit des données, Accueil les échappe et les affiche. Un module en erreur est journalisé et sa zone absente, la page reste intacte. Contrôles dans `ModuleManifest` et `ModuleConformity`, contrat 1.4 documenté.
- **Adresses en conflit.** Quand une adresse commence par le préfixe d'un module facultatif, un article ou une actualité **déjà publié** à cette adresse exacte garde la priorité. L'activation est refusée si un contenu occupe l'adresse principale du module (`agenda.html`), avec un message qui nomme ce contenu.
- **Données structurées.** `PageMetadata` accepte des blocs supplémentaires fournis par la page, encodés comme les autres.
- **Menus.** « Annoncer des événements » dans Rédaction et dans « Que voulez-vous faire ? », « Régler l'agenda » dans Régler les services, « Agenda » dans le sélecteur de pages. Rien n'apparaît si le module est absent ou désactivé.

*Solution écartée* : écrire l'agenda en dur dans Accueil. Plus rapide pour cette fois, mais chaque futur module demanderait une nouvelle version d'Accueil.

## 8. Accueil, Contact et Médiathèque

**Accueil 1.3.2**
- Type de zone `module:<préfixe>`, proposé dans « Composer l'accueil » seulement si le module est actif. Nombre de 1 à 6, comme les autres zones.
- Un événement compte une fois, à sa prochaine date non annulée, avec « et N autres dates ». Une période en cours passe après les événements datés.
- Zone lue à chaque affichage, hors du tirage et des statistiques, comme « Rubriques ». Vide, module désactivé ou désinstallé : zone absente, réglage conservé.
- Retour à Accueil 1.3.1 : le type inconnu ne s'affiche pas. À prouver par un test.

**Contact 1.1.6**
- `contact.html?sujet=…&message=…`, en lecture seule : texte brut, UTF-8 valide, 200 et 1 000 caractères au plus, échappé. Rien n'est envoyé sans le clic du visiteur ; jeton et limite d'envoi inchangés. L'adresse canonique reste `contact.html`.
- Après une erreur, nom, e-mail, sujet et message saisis sont réaffichés.

**Médiathèque 0.1.5** : `agenda_events` (`body`, `image`) ajouté aux champs que la conversion WebP sait mettre à jour, si la table existe.

## 9. Sécurité

- Chaque route `Admin-agenda-*` vérifie le rôle côté serveur, en GET comme en POST, avec jeton. Rédacteur et visiteur : refus, même par adresse directe.
- Un brouillon ou un événement supprimé répond 404 partout : fiche, calendrier, liste, archives, accueil, plan du site.
- Requêtes préparées, texte nettoyé, champs simples échappés, adresses externes limitées à `http` et `https`. Caractères de contrôle retirés du `.ics`.
- Aucun script ni cookie ajouté, aucun appel externe par le serveur.

## 10. Tests

- **Dates** : passage de minuit, changement d'heure, 29 février, période à cheval sur deux années, séance sans heure, annulation, report, regroupement à 7 puis 8 dates.
- **Parcours** : créer, publier, refuser une publication incomplète sans perdre la saisie, dupliquer, retirer, supprimer, annuler, récupérer, effacer, deux modifications simultanées.
- **Droits** : administrateur, rédacteur, visiteur ; module actif et désactivé ; GET et POST directs (`smoke_test_admin_navigation.php` étendu).
- **Accueil** : zone remplie, vide, module désactivé, module en erreur, retour à 1.3.1 ; zones existantes inchangées.
- **Adresses** : article `agenda-2026` antérieur au module toujours lisible ; activation refusée quand un article s'appelle `agenda`.
- **Contact** : préremplissage échappé, limites, saisie gardée après une erreur, page sans paramètre inchangée.
- **Autres** : `.ics` relu par un analyseur, données `Event` valides, conversion WebP avec un événement illustré, contrôle `check_module.php`, archives avec 3 000 séances en local.
- **Mise à jour** : site 1.6.3 réel vers 1.6.4, puis installation d'Agenda par le catalogue. Aucun contenu existant modifié.
- **Rendu** : tous les thèmes du catalogue, ordinateur et téléphone, clavier et contraste. Aucun test de charge chez l'hébergeur.

## 11. Ordre de réalisation

1. Moteur 1.6.4 : adresses en conflit, zone d'accueil, données structurées, avec leurs tests.
2. Module : tables, droits, lieux, catégories, liste et formulaire.
3. Pages publiques : liste, fiche, archives, calendrier, carte.
4. Accueil 1.3.2, Contact 1.1.6, Médiathèque 0.1.5, menus.
5. Tests, thèmes, documentation (README du module, UX-BACK-OFFICE, contrat 1.4, guides), captures pour la validation de Marc.

Une seule validation de Marc à la fin. Rien n'est fusionné ni publié avant son accord. **À la publication** : release P3 1.6.4 signée par Marc (Accueil et Médiathèque compris), puis liste du catalogue suivante signée par Marc (Agenda et Contact), puis installation.

## 12. Choix proposés, modifiables avant le code

| Choix proposé | Autre possibilité |
| --- | --- |
| Zone d'accueil ouverte à tous les modules | Agenda écrit en dur dans Accueil |
| « Supprimés » propre à l'agenda | Ouvrir la corbeille commune aux modules : chantier plus large, à cadrer à part |
| Événements absents de la recherche du site | Même remarque, pour le module Recherche |
| Un seul lien de billetterie par événement | Un lien par séance |
| Catégories modifiables dans les réglages (absent de la maquette) | Liste fixe |
| Prix en euros | Devise réglable |
