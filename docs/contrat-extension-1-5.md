# Contrat d'extension 1.5 (P3 1.7.4)

Complète le [contrat 1.4](contrat-extension-1-4.md). Un module existant reste valable sans changement.

## Pages d'un module dans le sélecteur de pages

```xml
<PublicPages>public-pages.php</PublicPages>
```

Le fichier renvoie une fonction qui reçoit `PDO $pdo` et `Translator $translator` (textes du module) et rend `['label' => …, 'pages' => [['title' => …, 'url' => …]]]`. Les adresses sont de la forme `nom.html` ; les autres sont ignorées. Le menu, le pied de page et la page d'accueil les proposent après les pages du site. Un module en erreur est ignoré et journalisé.

## Fichiers envoyés d'un module

Un module qui écrit ses fichiers dans `var/uploads/<préfixe en minuscules>/` y dépose un fichier `.p3-owner` contenant ce préfixe. « Données conservées » efface alors aussi ses fichiers, avec les tables. Sans ce marqueur, et pour `images` et `media`, rien n'est touché. Un dossier de ce type n'est pas copié dans les points de retour : le module le protège lui-même par son `.htaccess`.
