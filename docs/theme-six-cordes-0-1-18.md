# Six Cordes UX Clair (évolution) 0.1.18 — 23 décembre 2026

Avis demandé par Marc sur son thème, puis accord (« ok ») sur quatre points. **Fusionné (PR #120) et publié le 23 décembre, liste n° 6.**

## Ce qui change

- **Pages de rubrique** : cartes photo et titre (liste compacte sur téléphone). Sans photo, une carte dessinée par le thème. La liste « tous les articles » reste une liste de titres.
- **Menu** : brun sombre au lieu du gris, texte clair, page en cours soulignée en orange.
- **Accueil (ordinateur et tablette)** : grande photo au-dessus du premier article de chaque zone, vignettes dans leur colonne pour les suivants, titres soulignés au survol seulement, introduction moins large. Le réglage du module Accueil qui masque les images sur téléphone reste respecté.
- **En-tête** : nom du compte lisible sur la photo.

`theme.json` déclare `large-images` et `category-images` (Accueil 1.3.0 et Articles 1.6.10). Il ne déclare pas `article-cover` : les pages d’article ne changent pas.

**Articles 1.6.10** : `loading="lazy"` sur les images des listes, pour qu’un site de plusieurs centaines d’articles ne charge pas toutes ses photos d’un coup.

## Essais

Tests automatiques du thème, de l’accueil, des images, de la distribution et `tools/validate_release.php` (sans la partie HTTP, qui demande un serveur installé). Captures sur un site d’essai au contenu imité (PHP 8.3, Chromium) à 1280 et 375 px. Pas encore essayé sur Univers Guitare ni sur un vrai téléphone.

## Publication

Liste n° 6 du catalogue : `module:articles` 1.6.10 et `theme:six-cordes-ux-clair-v018` ([distribution/README.md](../distribution/README.md)).

## 0.1.19

Images d’actualités entières dans l’accueil (`object-fit: contain`, fond blanc), demandées par Marc le 23 décembre pour des logos larges. Publication par la liste n° 7.
