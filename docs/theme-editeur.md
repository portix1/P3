# Rendre un thème réglable (P3 1.7.0)

Un thème apparaît avec le bouton « Personnaliser » lorsque son `theme.json` déclare un bloc `editor`. Sans ce bloc, rien ne change. Exemples complets : `var/templates/carnet/theme.json` et `var/templates/six-cordes-ux-clair-v018/theme.json`.

## Le bloc `editor`

```json
"editor": { "schema": 1, "settings": {}, "texts": {}, "zones": [], "contrast": [] }
```

| Clé | Contenu |
|---|---|
| `settings` | nom → `type` (`color`, `choice`, `range`, `toggle`, `font`, `image`), `default` (la valeur d’origine du thème), `group`, `label_fr`, `label_en` ; `min`, `max`, `step`, `unit` (vide, `px`, `%`, `em`) pour `range` ; `options` pour `choice` |
| `texts` | nom → `default`, `max` (400 au plus), `optional`, libellés |
| `zones` | `id`, `selector` CSS simple, libellés, `settings`, `texts`, `content` (`home`, `identity`, `menu`, `footmenu`, `content` ou vide), `page` |
| `contrast` | paires `[couleur du texte, couleur du fond]` |

## Ce que le moteur écrit

Seulement les différences enregistrées, jamais de règle CSS :

- `color`, `range`, `font`, `image` : variable `--p3-<nom>` sur `:root` ;
- `choice`, `toggle` : attribut `data-p3-<nom>` sur `<body>` ; `image` : `data-p3-<nom>="custom"` ;
- textes : variable de gabarit `{{ theme_text_<nom> }}` (tirets remplacés par `_`), valeur d’origine si rien n’est changé.

La feuille de style lit donc `var(--p3-ink, #28251f)` avec la couleur d’origine en repli, et n’ajoute des règles que sous `[data-p3-…]`. **Sans version enregistrée, la page doit rester identique au pixel près** : le vérifier par des captures avant et après.

## Règles

- Un réglage publié ne change pas de type (`tools/validate_theme.php` le refuse) : lui donner un autre nom.
- Un réglage supprimé est ignoré et signalé à l’administrateur.
- Tout changement d’un thème publié augmente sa version ; `p3_min` vaut au moins `1.7.0` si le gabarit utilise `theme_text_…`.
- Polices proposées : celles de `var/editor/fonts/`, et Georgia.
