# P3 1.7.4 et Galerie 1.0.0 : albums d'images et FAQ repliable

Cadrage fait avec Opus le 25 décembre 2026 ([document](https://claude.ai/artifact/WyPW75nWdKUbxLYeuR1fuN)), puis [maquette cliquable](https://claude.ai/artifact/ECW6zJ9fXv1zqzCJCW6QtA) approuvée par Marc le 26 décembre. La maquette fait référence pour les écrans, ce plan pour les règles. Il sert de consigne pour le code (Sonnet), sur la branche `feature/1.7.4`. Une seule validation à la fin. Aucun code n'est écrit à ce stade.

## 1. Ce qui est décidé

| Décision de Marc (25 décembre 2026) | Règle |
| --- | --- |
| 1A | Une fonction facultative avec une page « Galerie » et des albums ; un album peut aussi s'afficher sous le texte d'une page ou d'un article |
| 2A | L'administrateur et les rédacteurs en « Publication directe » publient des albums |
| 3A | Les images de la galerie ne sont pas copiées dans les points de retour, et un retour en arrière n'y touche pas |
| 4A | Case « Des personnes sont reconnaissables » (rappel, lien de retrait) et case « Cacher des moteurs de recherche », par album |
| 5A | La FAQ est une case « Réponses repliables » dans les options d'une page, pas une fonction |
| Médiathèque séparée | La galerie a sa propre photothèque ; une image peut servir dans plusieurs albums |
| Usage universel | Aucun type d'album ni liste d'usages : des réglages libres, valables pour toutes les images |
| Légendes | Un titre et un texte par image, sans champ imposé |

**Hors de la 1.0.0** : albums protégés par mot de passe, vidéos, téléchargement d'un album, commentaires, envoi par les visiteurs, import depuis un autre service, sous-albums.

## 2. Constats de départ (lus dans le code de la 1.7.3, `b57de38`)

- **Orientation ignorée.** `PortixImageStorage` ne lit pas l'indication d'orientation : une image marquée « à tourner » garde ses dimensions d'origine et s'affiche couchée (reproduit). Le défaut touche tous les envois d'images de P3.
- `PortixImageStorage` refuse plus de 8 Mio ou 16 mégapixels et réduit à 2 560 pixels.
- `MediaManager::listing()` rend 300 lignes au plus : d'où la photothèque séparée.
- `UpdateSafety` copie tout `var/uploads/images` à chaque point de retour. Un autre dossier de `var/uploads` n'est ni copié ni remplacé.
- `CoreUpdater` refuse les fichiers d'un dossier `uploads` : le `.htaccess` du nouveau dossier doit être écrit par le module, comme le fait Médiathèque pour ses documents.
- `Home\Image::path()` n'accepte que `var/uploads/images/`.
- `ImageZoom` ne s'active que sur le texte des articles et des actualités, une image à la fois.
- `PageCatalog::FUNCTIONS` et `AdminNavigation::tasks()` sont des listes fermées. Le sélecteur ne sait pas proposer les contenus d'un module.
- `ArticleEditorSection` (contrat 1.3) et `PublicPageHook` (emplacement `content_after`, déjà employé par Partage) suffisent pour rattacher un album à une page.
- `ArticlePermissions` porte `publish`, inséparable de `edit_published`, et `edit_others`.
- PHP limite d'ordinaire un formulaire à 1 000 champs (`max_input_vars`) : un album de 200 images dépasserait cette limite avec un champ par légende.

## 3. Ce que cela touche

| Composant | Version | Changement |
| --- | --- | --- |
| Moteur | 1.7.4 | Orientation, réduction dans le navigateur, visionneuse avec suivante et précédente, pages d'un module dans le sélecteur, menus, FAQ, migration 29 |
| Articles (socle) | 1.6.12 | Case « Réponses repliables » |
| Accueil (socle) | 1.3.4 | Images de la galerie acceptées dans la zone d'un module |
| Médiathèque (socle) | 0.1.7 | Réduction dans le navigateur avant l'envoi |
| Galerie (nouveau, facultatif) | 1.0.0 | Tout le module, `MinimumP3` 1.7.4 |

Deux corrections déjà promises « au prochain moteur » (ROADMAP) sont incluses : l'onglet « Style général » de l'éditeur de thème sans `head-bg` ni `soft`, et la palette « Origine ». Numéros à revoir si une autre version sort avant.

## 4. Images : moteur

- **Orientation.** `PortixImageStorage` applique l'orientation (valeurs 1 à 8) avant la réduction. Lecture par `exif_read_data()` si l'extension existe, sinon par une petite lecture de l'en-tête JPEG. Une indication absente ou invalide ne change rien. Les images déjà envoyées ne sont pas modifiées.
- **Réduction dans le navigateur.** Un seul fichier commun, `var/admin/image-prepare.js`, employé par le champ image, l'éditeur, la Médiathèque et la Galerie. Au-delà de 2 560 pixels ou de 6 Mio, l'image est redessinée droite et réduite avant l'envoi. Si le navigateur ne sait pas la lire, le fichier part tel quel et le serveur répond comme aujourd'hui.
- Les limites et contrôles du serveur ne changent pas : le navigateur aide, il ne protège pas.
- **Visionneuse.** `image-zoom.js` accepte un groupe (`data-p3-gallery`) : précédent, suivant, flèches, glissement au doigt, « 3 sur 24 », légende. Elle ne charge que l'image affichée et ses deux voisines. Dans les articles, rien ne change. Le réglage « Agrandir les images » ne concerne que les articles : la galerie garde sa visionneuse s'il est décoché.

## 5. Données de la galerie

Préfixe et dossier `galerie`. Quatre tables, créées par `desc.csv`.

- **`galerie_images`** : `id`, `file` (32 caractères, unique), `original_name`, `width`, `height`, `size_bytes`, `title`, `text`, `alt`, `created_by`, `created_at`, `updated_at`, `deleted_at`.
- **`galerie_albums`** : `id`, `title`, `slug` (unique), `intro`, `day` (facultative, telle que saisie), `cover_id`, `crop` (`whole`, `square`, `portrait`, `landscape`), `size` (`small`, `medium`, `large`), `captions` (`below`, `zoom`, `none`), `sort` (`manual`, `added`, `title`), `in_gallery`, `people`, `hidden`, `position`, `status` (`draft`, `published`), `created_by`, `created_at`, `updated_at`, `published_at`, `deleted_at`.
- **`galerie_items`** : `id`, `album_id` (cascade), `image_id` (cascade), `position`, `focus_x`, `focus_y` (0 à 100), `title`, `text`. Titre et texte `NULL` = légende de la photothèque ; vide = pas de légende dans cet album. Une image figure une seule fois par album.
- **`galerie_pages`** : `id`, `article_id`, `album_id` (cascade), `position`. Albums affichés sous une page ou un article.

**Limites** : 300 images par album, titre de 150 caractères, texte de 2 000 caractères. Au-delà, un message le dit avant l'envoi.

**Fichiers** dans `var/uploads/galerie/` : trois tailles écrites à l'envoi (480, 1 200 et 2 400 pixels au plus long côté), en WebP, sans agrandir une petite image. Aucune image n'est fabriquée pendant la visite. Une image PNG est gardée sans perte tant que la grande taille reste sous 1,5 Mio, pour que le texte des captures reste net. Le nom du fichier est aléatoire ; position GPS et autres informations de l'appareil disparaissent au réencodage.

**Dossier** : créé à la première utilisation, avec un `.htaccess` sur le modèle de `var/uploads/images` (noms attendus seulement, aucun script). Lien symbolique refusé.

## 6. Pages publiques

| Adresse | Contenu |
| --- | --- |
| `galerie.html`, `galerie-page-2.html` | Albums publiés et montrés dans la galerie, 24 par page |
| `galerie-<nom>.html` | Un album, montré ou non dans la galerie |

- `page-<n>` est réservé. Un album en brouillon ou supprimé répond 404 partout.
- **Affichage** : les quatre réglages de la maquette, sans type d'album. Le nombre d'images par ligne s'adapte à la largeur. `srcset`, dimensions et chargement différé pour toutes les images sauf les premières.
- **Sans JavaScript**, un clic ouvre la grande image.
- **Description** : `alt` de l'image, sinon titre et texte de la légende, sinon « Image N de l'album X ».
- **Sous une page** : titre de l'album et images, avant les boutons de partage. Un album retiré disparaît de la page sans erreur. Deux albums sur une page forment deux groupes dans la visionneuse.
- **Retrait** : avec `people`, lien vers `contact.html` avec sujet et message préparés (Contact 1.1.6). Si Contact est absent ou désactivé, pas de lien, et l'éditeur le signale.
- **Moteurs de recherche** : `PageMetadata`, image de partage = couverture, plan du site, IndexNow à la publication et au retrait. Un album `hidden` porte `noindex`, sort du plan du site, de `llms.txt` et d'IndexNow, et reste dans la recherche du site. L'aide précise que ce n'est pas une protection : l'adresse reste publique. Rattaché à une page visible, il s'y affiche : l'éditeur prévient.
- **Accueil** : zone « Derniers albums » par `HomeSection`, du plus récent au plus ancien, absente si vide.
- **Recherche** : `SearchSource` sur le titre, la présentation et les légendes ; un résultat par album.
- **Présentation** : feuille de style propre au module, qui hérite du thème. À vérifier sur tous les thèmes, à 390 et 1 280 pixels.

## 7. Écrans

**Rédaction › Publier des images** (`Admin-galerie.html`) et **Rédaction › Photothèque** (`Admin-galerie-phototheque.html`), plus une tâche dans « Que voulez-vous faire ? ».

- **Liste** : couverture, état, nombre d'images, Modifier, Voir, Supprimer. L'administrateur range les albums à la main ; sinon le plus récent d'abord.
- **Éditeur** : titre, présentation, date, images, affichage avec aperçu, emplacement, personnes. « Mosaïque », « Images entières » et « Fiches » remplissent les réglages, rien de plus.
- **Envoi** : plusieurs fichiers ou glisser-déposer, une requête par image, progression, échecs nommés et « Réessayer ». Une image envoyée entre dans la photothèque aussitôt : fermer la page ne la perd pas.
- **Enregistrement** : l'album part en un seul champ JSON, contrôlé côté serveur, pour échapper à `max_input_vars`. Avertissement avant de quitter une page modifiée. Si quelqu'un d'autre a enregistré entre-temps, refus sans perte de la saisie.
- **Ordre** : poignée à glisser, flèches au clavier et au doigt.
- **Tourner** réécrit les trois tailles sous un nouveau nom ; l'éditeur nomme les autres albums concernés.
- **Légende** : modifiée dans la photothèque ou dans l'album. Si l'image sert ailleurs, case « Légende propre à cet album ».
- **Publier** exige un titre et une image. Avec `people`, le rappel s'affiche à côté du bouton, sans bloquer.
- **Menu** : après la publication, « Ajouter au menu » ouvre `Admin-menu.html` prérempli (mécanisme de la 1.7.2), pour l'administrateur. La maquette montre une case ; ce bouton la remplace, car le menu passe par la file de validation.
- **Sous une page** : le choix se fait dans le formulaire de la page ou de l'article, section « Albums » (`ArticleEditorSection`). La maquette le montre dans l'album : l'éditeur d'album y affiche seulement où il est déjà employé.
- **Photothèque** : recherche, filtre par album ou « Dans aucun album », 60 images par page.
- **Supprimer un album** garde ses images. **Supprimer une image** nomme les albums touchés. Les deux ont « Annuler » et restent récupérables 30 jours, puis les fichiers sont effacés lors d'une visite de l'administration.
- **Réglage** : le nom public de la galerie, en `SettingsPanels`.

**Droits** (`GaleriePermissions`, seule classe à décider). Administrateur : tout. Rédacteur avec `publish` : crée, modifie et publie ses albums, ceux des autres avec `edit_others`, ajoute des images et supprime les siennes si aucun album ne les emploie. Rédacteur soumis à relecture : aucun accès à ces écrans, mais il peut rattacher un album publié à sa page. Contrôle en GET et en POST.

**Vocabulaire** : « image », « album », « votre site ». Exemples variés. Textes français et anglais.

## 8. Points de retour et effacement

- Le dossier de la galerie reste hors des points de retour. L'écran « Protection des contenus » le dit et rappelle de copier `var/uploads/galerie` par FTP.
- Un retour en arrière ramène les tables, pas les fichiers. Deux cas à traiter : fichier absent, l'image est cachée au public et signalée dans la photothèque ; fichier sans ligne, la photothèque propose « Retrouver N images ».
- Désinstaller garde tables et fichiers. « Données conservées » efface aussi le dossier : `ModuleLifecycle` ne connaît que les tables, il faut lui ajouter les dossiers déclarés par le module, limités à `var/uploads/<préfixe>`.

## 9. Pages d'un module dans le sélecteur

`<PublicPages>public-pages.php</PublicPages>` dans `desc.xml` (contrat d'extension 1.5) : le fichier renvoie un nom de groupe et une liste de titres et d'adresses. `PageCatalog` les propose après les pages. Un module en erreur est ignoré et journalisé. La galerie y met ses albums publiés ; `galerie.html` rejoint `FUNCTIONS`.

## 10. FAQ : réponses repliables

- Colonne `articles.folded` (`numeric`, facultative), dans `desc.csv` et par la **migration 29**. Lue pour une page seulement.
- Case « Réponses repliables » dans les options d'une page, cochée d'office avec le modèle « Questions fréquentes ». Aperçu, enregistrement automatique, versions, corbeille et conversion la conservent ; un article l'ignore.
- **Affichage** : après le nettoyage, chaque titre du plus haut niveau présent devient `<details><summary>`, avec ce qui suit jusqu'au titre suivant. Le texte avant le premier titre reste visible. Sans titre, rien ne change. Le contenu enregistré n'est jamais modifié, et `PortixHtmlSanitizer` n'accepte aucune balise de plus.
- Les titres gardent leur niveau et leur identifiant. Un lien direct ouvre la réponse. Impression : toutes les réponses ouvertes.
- Recherche, `llms.txt` et flux lisent le texte complet, comme avant.
- Pas de balisage `FAQPage` : [Google n'affiche plus ces résultats depuis le 7 mai 2026](https://searchengineland.com/google-to-no-longer-support-faq-rich-results-476957).

## 11. Sécurité

- Envoi : jeton, droit, `is_uploaded_file()`, type réel, dimensions, réencodage systématique. Aucun fichier d'origine conservé.
- JSON de l'album : taille bornée, champs connus seulement, identifiants vérifiés en base, réglages dans une liste fermée.
- Titres et textes en texte brut, échappés partout, y compris dans la visionneuse (`textContent`).
- Aucun appel externe, aucun cookie, aucune image d'un autre site.

## 12. Tests

- **Orientation** : les huit valeurs, avec et sans l'extension `exif`, en-tête abîmé, PNG et WebP.
- **Envoi** : 40 images, une refusée au milieu, réessai, image de 24 mégapixels réduite, serveur sans WebP, disque plein.
- **Album** : créer, publier, refuser sans perdre la saisie, 300 images, deux modifications simultanées, ordre, partie visible, rotation, couverture supprimée.
- **Légendes** : partagée, propre à un album, vide, caractères spéciaux, recherche.
- **Droits** : administrateur, rédacteur direct, rédacteur avec relecture, visiteur ; module actif et désactivé (`smoke_test_admin_navigation.php` étendu).
- **Présence et absence** : galerie, accueil, recherche, plan du site, `llms.txt`, sélecteur, page rattachée, pour un album publié, brouillon, caché et supprimé.
- **Retour en arrière** : image ajoutée ou effacée après le point de retour ; désinstallation, réinstallation, effacement des données.
- **Adresses** : article `galerie-2026` antérieur toujours lisible, activation refusée si une page s'appelle `galerie`.
- **FAQ** : vraie base 1.7.3 vers 1.7.4 avec écriture dans `folded`, page sans titre, niveaux mêlés, image et tableau dans une réponse, conversion, version précédente, clavier.
- **Existant** : agrandissement des articles inchangé, points de retour inchangés, `check_module.php`, installation par le catalogue.
- **Rendu** : tous les thèmes, ordinateur et téléphone, clavier, contraste, sans JavaScript.

Aucun test de charge chez l'hébergeur, ni essai sur le PC de Marc. Avant de commencer, relever les tests déjà en échec sur `main` dans le conteneur.

## 13. Ordre de réalisation

1. Moteur : orientation, réduction, visionneuse, corrections de l'éditeur de thème.
2. FAQ : colonne, migration, case, affichage.
3. Galerie : tables, droits, envoi, photothèque.
4. Éditeur d'album et aperçu, puis pages publiques.
5. Accueil, recherche, sélecteur, rattachement à une page, points de retour et effacement.
6. Tests, thèmes, guides, contrat 1.5, mode d'emploi du site, captures pour la validation de Marc.

Publication ensuite : release 1.7.4 signée par Marc, puis liste officielle n° 15 (Galerie), puis p3.universguitare.be.

**À vérifier avant d'écrire le rappel** : la règle belge sur le droit à l'image, auprès de l'Autorité de protection des données. Le cadrage ne cite que la [CNIL](https://cnil.fr/fr/cnil-direct/question/le-droit-limage-sapplique-t-il-sur-internet).
