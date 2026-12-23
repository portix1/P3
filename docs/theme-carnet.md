# Thème « Carnet » (catalogue) — 23 décembre 2026

Premier des nouveaux thèmes : un magazine chaleureux pour un site d'articles. Marc a choisi la maquette puis validé le cadrage ; **la validation visuelle du résultat reste à faire**. Ni fusionné, ni publié.

## Ce qui change

| Élément | Version | Contenu |
|---|---|---|
| Module Accueil | 1.3.0 | zones « Grande image d'entrée » (photo, titre, phrase, bouton), « Cartes de rubriques », « Série d'articles » ; colonnes `button_label`, `button_url`, `series_id` ajoutées aussi aux sites existants |
| Module Articles | 1.6.9 | image principale en haut de l'article et pages de rubrique illustrées, pour les thèmes qui le demandent |
| Thème Carnet | 0.1.0 | au catalogue seulement, comme les thèmes Six Cordes |

## Comment un thème demande des images

`theme.json`, clé facultative `features` : `large-images` (accueil), `article-cover`, `category-images`. Un thème sans cette clé reçoit exactement les mêmes pages qu'avant. Le moteur n'est pas modifié.

## Règles

- Images : uniquement celles envoyées sur le site, aucune adresse distante.
- Bouton de la grande image : page du site (`articles.html`) ou adresse `https://`.
- Une image déjà placée dans le texte d'un article n'est pas répétée en tête.
- Cartes de rubriques : image de partage de la rubrique, sinon celle de son dernier article illustré ; sans image, carte unie.

## Limites de cette version

Pas de choix de couleurs, pas de temps de lecture ni de marque « Lu ». Le guide livré avec le moteur n'est pas modifié : il le sera avec la prochaine version du moteur qui embarquera ces modules.

## Publication (après accord de Marc)

Liste n° 4 du catalogue : `module:home`, `module:articles`, `theme:carnet` ([distribution/README.md](../distribution/README.md)). Voir la réserve de ce document sur les sites encore en 1.5.

## 0.1.1 — sans photos ni réglages (proposée, non publiée)

Remarque de Marc : sans son contenu, le thème est laid. Le thème dessine désormais ses propres motifs : bandeau d’accueil (nom du site) quand aucune grande image n’est réglée, et motifs à la place des images manquantes (cartes, listes, pages de rubrique). Aucun contenu du site n’est créé ni modifié ; dès qu’une vraie image existe, elle remplace le motif.
