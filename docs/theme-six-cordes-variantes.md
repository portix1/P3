# Six Cordes Orange, Scène et Surf 0.1.0 — 23 décembre 2026

Après la 0.1.18, Marc a jugé le résultat trop sage (« ça manque de peps ») ; trois directions lui ont été montrées, puis il les a essayées en thèmes et les garde toutes les trois (« je garde les 3 »). **Fusionnés (PR #120) et publiés le 23 décembre, liste n° 6.**

| Thème | Dossier | Allure |
| --- | --- | --- |
| Orange | `six-cordes-ux-clair-v019` | menu orange, grande image, bande brune |
| Scène | `six-cordes-ux-clair-v020` | fond noir, titres en capitales, rouge |
| Surf | `six-cordes-ux-clair-v021` | bleu et jaune, photo en biais, formes rondes |

Mêmes gabarits que Six Cordes UX Clair (évolution) 0.1.18 ; le style propre est ajouté en fin de `style.css`, sous la classe `theme-sc-a`, `-b` ou `-c`. Les identifiants gardent la forme `six-cordes-ux-clair-vNNN` pour profiter des images adaptées et du comportement sur téléphone.

La grande image et les cartes de rubriques de l'accueil viennent des zones du même nom d'Accueil 1.3.0 ; sans elles, le thème s'affiche avec les zones existantes. Comme la 0.1.18, ils déclarent `large-images` et `category-images`, pas `article-cover`.

## Essais

Validation et paquet des trois thèmes, installation des trois ZIP, tests des thèmes, de l'accueil, des images et de la distribution. Rendu sur un site d'essai au contenu imité (PHP 8.3, Chromium) à 1280 et 375 px. Pas encore essayés sur un vrai téléphone.

## Publication

Liste n° 6 : `theme:six-cordes-ux-clair-v019`, `-v020`, `-v021` ([distribution/README.md](../distribution/README.md)).

## 0.1.1

Images d’actualités entières dans l’accueil (`object-fit: contain`, fond blanc), demandées par Marc le 23 décembre pour des logos larges. Publication par la liste n° 7.
