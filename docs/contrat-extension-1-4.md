# Contrat d'extension 1.4 (P3 1.6.4)

Complète le [contrat 1.3](contrat-extension-1-3.md). Un module existant reste valable sans changement.

## Zone d'accueil fournie par un module

```xml
<HomeSection>home-section.php</HomeSection>
```

Le fichier reçoit `$pdo`, `$translator`, `$__language` et `$moduleDirectory`, et renvoie un objet qui implémente `Portix\Module\HomeSection` :

- `label()` et `help()` : nom et explication de la zone dans « Composer l'accueil » ;
- `items(int $limit)` : liste de `title`, `url`, `summary`, `image`, `meta`, `badge`, en texte brut ;
- `more()` : lien « Tout voir » (`label`, `url`) ou `null`.

Le module fournit les données, Accueil les échappe et les affiche. Sans éléments, la zone n'apparaît pas. Module désactivé ou en erreur : la zone est absente et le reste de la page s'affiche. Demande Accueil 1.3.2.

## Contenus dans la recherche (P3 1.6.5)

```xml
<SearchSource>search-source.php</SearchSource>
```

Le fichier reçoit les mêmes variables que la zone d'accueil et renvoie un objet qui implémente `Portix\Module\SearchSource` :

- `label()` et `kindLabel()` : nom du filtre et nature d'un résultat ;
- `state()` : nombre de contenus et empreinte, pour savoir si l'index est à jour ;
- `documents()` : les contenus publiés (`id`, `title`, `summary`, `category`, `body`, `url`) ;
- `arrange(array $ids)` : ordre d'affichage de ses propres résultats, sans déplacer les articles ni les actualités.

Module désactivé : ses contenus sortent de l'index. Demande Recherche 1.0.10.

## Adresses publiques

Une page publiée (article ou actualité) garde la priorité sur le préfixe d'un module facultatif. Un module facultatif dont le préfixe est déjà occupé ne peut pas être activé, et s'installe désactivé.
