# Aperçus de partage : Open Graph et cartes X — spécification courte

Statut : cadré avec Marc le 7 décembre 2026 (arbitrages ci-dessous), en cours d'implémentation. Source : ROADMAP.md, section « Aperçus de partage sur les réseaux sociaux ».

## État de départ (constaté dans le code le 7 décembre 2026)

- Le moteur (`src/Seo/PageMetadata.php`) fournit déjà titre, description, URL canonique, type, image (image de la page, sinon image par défaut `seo_default_image`) et JSON-LD.
- Les quinze thèmes livrés émettent déjà `og:title`, `og:description`, `og:url`, `og:type`, `og:site_name`, `og:image`, `twitter:card` (`summary_large_image` avec image, `summary` sinon), `twitter:title`, `twitter:description` et `twitter:image`.
- Il n'existe ni média vidéo ou audio dans la médiathèque (images, pdf et zip seulement), ni champ pour en associer un à un article ; le nettoyeur de contenu supprime `iframe`, `object` et `embed`.

## Arbitrages de Marc (7 décembre 2026)

1. Périmètre complet : balises manquantes, contrôle de l'image, `og:video` et `og:audio`.
2. Réglage « Compte X du site » facultatif, vide par défaut.
3. L'image de repli actuelle d'Univers Guitare (bandeau de touche de guitare) est conservée.
4. `og:video` et `og:audio` : champ facultatif « Média de partage » dans l'éditeur d'article ; sans lui, rien n'est publié.

## Comportement

Le moteur calcule un bloc de balises complémentaires, fourni aux thèmes par la variable `meta_social_extra` (HTML déjà échappé, une seule ligne à ajouter dans le `<head>` du thème). Les balises déjà émises par les thèmes ne sont jamais répétées, pour éviter les contradictions.

| Balise | Source | Condition |
| --- | --- | --- |
| `og:locale` | langue du site (`fr` → `fr_FR`, `en` → `en_US`) | langue connue |
| `og:image:secure_url` | URL de l'image | image en HTTPS |
| `og:image:alt`, `twitter:image:alt` | titre de la page (sinon nom du site) | image présente |
| `og:image:width`, `og:image:height` | lues dans le fichier | image locale lisible (jpg, png, webp, gif) |
| `article:published_time`, `article:modified_time` | dates de l'article, ISO 8601 UTC | type `article` et date connue |
| `author` (balise `name`) | auteur de l'article | type `article` et auteur connu |
| `twitter:site` | réglage « Compte X du site » | réglage renseigné |
| `og:video`, `og:video:secure_url`, `og:video:type` | champ « Média de partage » | adresse `http(s)` ou chemin du site vers un fichier `mp4` ou `webm` |
| `og:audio`, `og:audio:secure_url`, `og:audio:type` | idem | fichier `mp3`, `m4a`, `ogg`, `oga` ou `wav` |

Remarques : `article:author` attend l'adresse d'un profil, pas un nom : la balise `author` est donc utilisée à la place. La carte X reste `summary_large_image` ou `summary` ; la carte lecteur (`twitter:player`) demande une validation par X et n'est pas retenue.

## Sécurité et robustesse

- Toute valeur est échappée dans l'attribut ; les adresses sont validées (schéma `http` ou `https`, pas d'espace) ; une extension non prévue ne produit aucune balise.
- Les dimensions ne sont lues que sur un fichier situé sous le dossier `var/` du site ; une adresse externe n'est jamais téléchargée.
- Un thème qui n'ajoute pas la ligne `meta_social_extra` continue de fonctionner (il n'a simplement pas les balises complémentaires).

## Hors périmètre

Vérification des aperçus avec les outils de Facebook, LinkedIn et X (faite par Marc), carte lecteur X, images générées automatiquement, incorporation de vidéos YouTube.
