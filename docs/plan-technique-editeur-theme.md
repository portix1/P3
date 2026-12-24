# Éditeur de thème : personnaliser, essayer, publier

Cadrage fait avec Opus le 24 décembre 2026, à partir d'une [maquette cliquable](https://claude.ai/artifact/VcwwBVjgTHmZ4LGELeP8rK) que Marc a jugée « superbe » pour une première version le même jour, et d'un [document de cadrage](https://claude.ai/artifact/WyBjDE5yS7zrNyrtRb8q2H). La maquette fait référence pour les écrans, ce plan pour les règles. Il sert de consigne pour le code (Sonnet), sur la branche `feature/editeur-theme`. Aucun code n'est écrit à ce stade.

## 1. Ce qui est décidé

| Sujet | Règle |
| --- | --- |
| Étendue (Marc) | Aller le plus loin possible sans casser le thème |
| Accueil (Marc) | Son allure se modifie dans l'éditeur. Aucun thème n'a de gabarit d'accueil : le contenu reste dans « Composer l'accueil » |
| Textes en dur (Marc) | Modifiables, comme texte seulement |
| Export vers un autre site (Marc) | « Pourquoi pas » : le format le permet, la fonction viendra plus tard |
| Suite (Marc) | Les ajustements de la maquette se verront à l'usage |
| Enregistrement (proposition de Claude, présentée avec la maquette, sans objection de Marc) | Thème d'origine intact, différences enregistrées à part |
| Premiers thèmes (proposition de Claude) | Six Cordes UX Clair (évolution) et Carnet, les autres ensuite |

**Hors de la première version** : placement libre des blocs, saisie de HTML ou de CSS, export et import, plusieurs versions personnelles du même thème, réglages différents selon la page, adaptation des 17 autres thèmes.

## 2. Constats de départ (lus dans le code de la 1.6.6)

- `ThemeManifest::load()` tolère des clés inconnues dans `theme.json`. Le contrat reste « 1 » ; un thème préparé se protège par `p3_min`.
- `Template` arrête la page sur une variable absente et échappe toute valeur ordinaire. Une valeur contenant `{{ … }}` n'est pas réinterprétée.
- `MobileThemeAssets` remplace l'image d'en-tête sur téléphone avec `!important`. Sans correction, une image choisie dans l'éditeur n'apparaîtrait pas sur téléphone.
- `Security::sendHeaders()` interdit le cadre des deux côtés : `X-Frame-Options: DENY` et `frame-ancestors 'none'` sur la page affichée, mais aussi `frame-src` limité aux vidéos sur la page qui l'affiche.
- `style-src` accepte un bloc `<style>` ; `script-src` n'accepte que des fichiers du site.
- `requiresConfirmation()` met en file tout envoi vers une page de Configuration, sauf les gestes listés dans `CONFIRM_EXEMPT`.
- Accueil et Articles lisent `features` directement dans `theme.json` (`large-images`, `category-images`, `article-cover`).
- `MediaUsage` cherche les images dans toutes les tables : une image d'une version est protégée sans rien ajouter. `WebpMigration::assertScope()` refuse au contraire toute conversion si un PNG figure dans une table inconnue.
- Les pages publiques sont gardées cinq minutes par les navigateurs : un visiteur peut voir l'ancienne version pendant ce délai.

## 3. Ce que cela touche

| Composant | Version | Changement |
| --- | --- | --- |
| Moteur | 1.7.0 | Réglages, versions, affichage, éditeur, schéma 26 |
| Six Cordes UX Clair (évolution) | 0.1.20 | Réglages et textes déclarés, `p3_min` 1.7.0 |
| Carnet | 0.1.2 | Idem, et liens du pied de page lisibles |
| Accueil (socle) | version suivante | Dispositions, taille d'image selon la version |
| Articles (socle) | version suivante | Idem pour l'image principale et les rubriques |
| Médiathèque (socle) | version suivante | Conversion WebP étendue à `theme_versions` |

Numéros à revoir si une autre version sort avant.

## 4. Le principe : un réglage = une variable CSS ou un attribut

Chaque réglage devient **une variable CSS** (`--p3-head-bg: #1c2540`) ou **un attribut** du `<body>` (`data-p3-head-layout="center"`). La feuille du thème contient déjà toutes les dispositions possibles. Le moteur n'écrit donc jamais de règle CSS.

- L'éditeur change la variable ou l'attribut dans l'aperçu, sans recharger la page et sans second générateur à tenir à jour.
- Le serveur écrit les mêmes noms dans la page publique.
- Un thème sans version enregistrée ne reçoit rien : il s'affiche avec ses valeurs d'origine.

La maquette fait autrement (règles ajoutées par-dessus avec `!important`). Son code ne se reprend pas.

### Déclaration dans `theme.json`

Bloc facultatif `editor`. Sans lui, pas de bouton « Créer ma version ».

```json
"editor": {
  "schema": 1,
  "zones": [{"id": "header", "selector": ".site-header", "settings": ["head-bg"], "texts": ["tagline"], "content": "identity"}],
  "settings": {
    "head-bg": {"type": "color", "default": "#171719", "group": "header"},
    "head-layout": {"type": "choice", "options": ["left", "center", "right"], "default": "left"},
    "radius": {"type": "range", "min": 0, "max": 28, "step": 2, "unit": "px", "default": 8}
  },
  "texts": {"tagline": {"default": "Atelier & lutherie", "max": 80}},
  "contrast": [["head-ink", "head-bg"]]
}
```

- Types : `color` (`#rrggbb`), `choice`, `range` (nombre et unité de la liste `px`, `%`, `em` ou sans unité), `toggle`, `font` (liste du moteur), `image` (chemin de la médiathèque).
- `selector` : classes et identifiants simples seulement. Il sert à l'éditeur, jamais à la page publique.
- Les libellés viennent d'un vocabulaire commun dans `var/lang` : le même réglage porte le même nom d'un thème à l'autre. Un réglage propre à un thème fournit son libellé français et anglais.
- `ThemeManifest` contrôle ce bloc. Un bloc invalide refuse l'installation du thème. Il compte dans la limite existante de 128 Kio de `theme.json`.

## 5. Données

Migration 26, table `theme_versions` : `id`, `theme_id`, `state` (`draft`, `published`, `archived`), `settings` (JSON), `texts` (JSON), `originals` (JSON), `theme_version`, `created_by`, `created_at`, `updated_at`, `published_at`.

- Un seul brouillon et une seule version publiée par thème, garantis par deux index uniques partiels. Les dix dernières versions remplacées sont gardées.
- Seules les différences avec le thème sont enregistrées. Un réglage remis à sa valeur d'origine disparaît.
- `originals` garde la valeur d'origine de chaque texte et réglage modifié, au moment de la modification.
- La version suit le thème : changer de thème puis revenir retrouve sa version. Supprimer un thème garde ses versions.
- Le brouillon est commun aux administrateurs. L'enregistrement porte son `updated_at` ; si un autre administrateur l'a modifié entre-temps, l'éditeur le dit et n'écrase rien.
- La table fait partie de la base, donc des points de restauration.

## 6. Affichage public

Nouvelle classe `Portix\Theme\ThemeVersion`, chargée par `Application::render()` pour le thème réellement affiché.

- **Validation à chaque lecture**, pas seulement à l'enregistrement : type, bornes, liste. Une valeur invalide ou inconnue est ignorée, le reste s'affiche. Une erreur de lecture donne le thème d'origine, jamais une page en panne.
- **Réglages** : un bloc `<style id="p3-theme-version">` avec une seule règle de variables, placé en dernier avant `</head>`, et les attributs ajoutés au `<body>`. Aucun fichier écrit sur le disque.
- **Images** : chemin contrôlé comme dans Accueil (`Image::path`), dérivé WebP de 1 600 pixels, et de 800 pixels pour le téléphone. `MobileThemeAssets` n'ajoute son image que si l'en-tête garde celle d'origine. La page d'essai et la page publiée utilisent le même code.
- **Coût** : une lecture indexée par page, aucune si le thème ne déclare pas `editor`.
- **`features`** : un point commun, `ThemeVersion::features()`, remplace la lecture directe de `theme.json` dans Accueil et Articles. Une disposition à grandes images reçoit ainsi des images assez grandes.

### Textes

- **Textes du thème** : les gabarits préparés écrivent `{{ theme_text_tagline }}`. Le moteur pose toujours la valeur, d'origine ou modifiée. Comme les autres valeurs, elle est échappée.
- **Textes de P3** : liste fermée, celle de la maquette : `ui_menu`, `ui_skip_content`, `ui_home`, `search_placeholder_short`, `articles_byline_published`, `home_all`. Une seule fonction les remplace dans `$_LANG` après chaque chargement d'un fichier de langue public. Elle ne s'applique jamais au back-office ni aux e-mails.
- Certains de ces textes traversent du HTML fabriqué par un module, et `includes/lang.php` décode les entités. Avant d'ajouter une clé à la liste, vérifier chaque endroit où elle s'affiche avec `<script>`, `&lt;script&gt;`, des guillemets et `{{ title }}`.
- Texte brut, une ligne, longueur limitée. Un texte vide masque son emplacement quand le thème l'autorise, sinon la valeur d'origine revient.
- **Langue** : ces textes valent pour la langue du site. Si elle change, l'éditeur propose de les revoir.

## 7. Écran de l'éditeur

Adresse : `Admin-config-themes-editeur-<id>.html`, administrateur seulement, sous Configuration › Présenter le site. Bouton « Personnaliser » sur la carte des thèmes préparés. Écran large, sans menu latéral, avec retour visible vers les thèmes. L'adresse est découpée sur les tirets : recomposer l'identifiant du thème avant de le chercher. Les envois vont à `Admin-config-themes.html`, où s'appliquent les exemptions et la file des tâches.

- Le panneau et l'aperçu suivent la maquette : clic sur la page ou liste des parties, « Cette page », « Style général », « Textes », palettes, « Voir d'où vient chaque partie », tailles d'écran, annuler et rétablir, « Avant ».
- **Clavier et lecteurs d'écran** : toute action possible à la souris l'est depuis la liste des parties. L'aperçu porte un nom, les messages sont annoncés, les couleurs se saisissent aussi au clavier.
- **Contenus** : les mots d'un article, le menu ou l'accueil ne se modifient pas ici. Un lien ouvre la bonne fonction dans un nouvel onglet.
- **Brouillon** enregistré tout seul après une courte pause (`themes_action=draft`, réponse JSON). Sans effet sur le site, donc ajouté à `CONFIRM_EXEMPT`, comme « Essayer ».
- **Images** : le champ d'image et la médiathèque existants. SVG refusé, comme ailleurs.
- **Polices** : huit familles, livrées avec le moteur dans `var/fonts/` avec leurs licences libres, chargées seulement si elles sont choisies. Ajout à `ASSET-PROVENANCE.md`. Aucune police chargée depuis un autre site.

### Aperçu dans la page

- L'aperçu est le vrai site dans un cadre, avec `?p3_editor=<jeton>`. Le jeton est propre à la session, au thème et à l'administrateur.
- Pour cette seule requête, en GET, avec un jeton valide et un compte toujours administrateur, l'en-tête devient `frame-ancestors 'self'` et `X-Frame-Options: SAMEORIGIN`. La page de l'éditeur reçoit `frame-src 'self'` en plus des sites de vidéo. **Tout le reste du site garde l'interdiction actuelle.**
- Les en-têtes partent au tout début de `Application::run()`, avant la session. Il faut donc les remplacer une fois le jeton vérifié, et tester que la moindre erreur laisse l'interdiction en place.
- Un script du moteur, `var/admin/theme-editor-agent.js`, n'est ajouté que dans l'aperçu. Il dialogue avec l'éditeur par `postMessage`, avec contrôle de l'origine et de la fenêtre des deux côtés. Il bloque les formulaires et garde les liens internes dans l'aperçu.
- L'aperçu est privé, non indexé, sans mesure d'audience ni comptage de l'accueil.

## 8. Essayer, publier, revenir

- **Essayer** : `ThemePreview` accepte « thème » ou « thème avec brouillon ». Le bandeau dit lequel est affiché et ramène à l'éditeur.
- **Publier** : récapitulatif des changements en français, puis règle commune de la Configuration. La publication entre dans la file des tâches, et l'éditeur ouvre directement le récapitulatif où se saisit le mot de passe. La tâche contient une copie du brouillon : continuer à modifier ensuite ne change pas ce qui sera publié. Une seule publication en attente par thème.
- **Personnaliser un thème qui n'est pas celui du site** : publier demande aussi de l'utiliser ; les deux changements sont dits dans la même tâche.
- **Contraste** : rapport calculé par le serveur sur les paires déclarées. Sous 4,5, alerte et correction proposée ; sous 3, publication refusée. Les défauts d'origine du thème ne bloquent pas : seules les paires modifiées comptent. Le calcul existe aussi dans l'éditeur ; un même fichier d'exemples teste les deux.
- **Revenir à la version précédente** et **Revenir au thème d'origine** passent par la file. Rien n'est effacé : la version quittée reste dans la liste.

## 9. Mise à jour du thème

- Les différences s'appliquent à la nouvelle version du thème sans action.
- Si l'auteur a changé un texte ou un réglage que l'administrateur a modifié, celui de l'administrateur est gardé. La carte du thème et l'éditeur le signalent avec les deux valeurs : « Garder la mienne » ou « Prendre la nouvelle ».
- Un réglage disparu est ignoré et signalé une fois. Il est conservé en base, pour un retour à l'ancienne version du thème.
- Un auteur ne réutilise jamais un nom de réglage pour un autre usage. `tools/validate_theme.php` compare avec la version publiée et refuse un changement de type.
- Revenir à P3 1.6.6 : la table reste, les thèmes préparés demandent P3 1.7.0. Prévoir et tester le retour conjoint au thème précédent.

## 10. Préparer Six Cordes et Carnet

C'est la plus grosse part du travail : 117 couleurs écrites en dur pour Six Cordes, 107 pour Carnet.

- Relier chaque couleur visible à un réglage ou à une nuance calculée à partir de lui (`color-mix`), avec la couleur actuelle comme valeur de repli pour les navigateurs plus anciens.
- **Règle absolue : sans version enregistrée, le thème préparé s'affiche exactement comme avant.** Preuve par comparaison d'images avant et après, sur accueil, article, rubrique, recherche, contact, connexion et page introuvable, à 375, 768 et 1 440 pixels. Aucun pixel différent, sauf les corrections voulues et listées.
- Respecter les couleurs et images validées de Six Cordes (`docs/consignes-p3.md`) comme valeurs d'origine.
- `mobile-header-p1.css` impose aussi des couleurs à Six Cordes : les relier aux mêmes variables.
- Ajouter les emplacements vides de la maquette : bandeau d'annonce, phrase sous le nom, mention en bas de page.
- **Défaut de Carnet à corriger ici** : le menu de pied de page met des liens blancs sur fond clair, car le module impose `background: transparent !important`.

## 11. Étapes

Une branche, une demande de validation de Marc à la fin. Chaque étape se termine avec ses tests verts.

1. **Moteur** : bloc `editor`, `ThemeVersion`, migration, affichage, textes, images, `features`. Vérifiable avec un thème d'essai dans `tools/fixtures`.
2. **Carnet**, plus simple, pour éprouver la déclaration. Comparaison d'images.
3. **Éditeur** : aperçu, réglages, textes, brouillon.
4. **Publication** : essai, contraste, file, versions, mise à jour du thème.
5. **Six Cordes UX Clair (évolution)**. Comparaison d'images.
6. **Documentation**, guides intégrés, captures pour Marc.

Après l'accord de Marc : fusion, version signée du moteur, puis liste du catalogue avec les deux thèmes. L'ordre compte, car les thèmes demandent P3 1.7.0.

## 12. Tests

- **Unitaires** : déclaration valide et invalide, chaque type hors bornes, texte piégé dans chaque emplacement, contraste PHP et JavaScript sur les mêmes exemples, fusion après mise à jour du thème.
- **Base ancienne** : partir d'une base 1.6.6 et d'une base 1.5.x, vérifier la migration, une écriture et une lecture réelles.
- **Droits** : visiteur, rédacteur et administrateur sur l'éditeur, le brouillon, l'aperçu et la publication, en GET et en POST directs.
- **Cadre** : refusé partout, sans jeton, avec un jeton d'une autre session, après déconnexion et en POST ; accepté dans le seul aperçu.
- **Panne** : JSON abîmé en base, image supprimée du disque, table absente. Le site s'affiche avec le thème d'origine.
- **Navigateur** : parcours complet de la maquette, au clavier aussi, aux tailles 375, 768 et 1 440 pixels.
- **Non-régression** : les 17 autres thèmes rendent un HTML identique, octet pour octet, hors numéro de version.
- **Poids** : temps de réponse d'une page publique mesuré avant et après.

## 13. Points à surveiller

- Les thèmes modifiés à la main sur un site gardent la règle actuelle : la mise à jour est refusée et le fichier nommé. Ils n'ont pas l'éditeur tant que la version préparée n'est pas installée.
- L'essai sur un vrai téléphone et l'envoi d'une image n'ont pas été faits avec la maquette. Ils font partie de la validation.
- L'éditeur augmente la portée de l'administrateur sur l'allure du site, pas sur son code. Toute demande de champ libre (CSS, HTML, police externe) rouvre le cadrage.

## Écarts constatés pendant le code

- Accueil et Articles ne changent pas : Carnet et Six Cordes demandaient déjà la fonction dont ils avaient besoin.
- Les polices sont dans `var/editor/fonts/`, et non `var/fonts/` : le programme de mise à jour du moteur n’installe que des dossiers connus, et un site en 1.6 n’aurait pas reçu les polices.
- « Garder la mienne » ne crée pas d’envoi à part : le choix part avec l’enregistrement du brouillon.
- Une modification de texte recharge l’aperçu après l’enregistrement ; les autres réglages s’affichent sans rechargement.

