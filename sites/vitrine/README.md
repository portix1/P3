# Site vitrine de P3

Contenu de <https://p3.universguitare.be> : le mode d'emploi, ses captures annotées, les deux paquets à installer et le script qui met tout en place. Rien de ce dossier n'entre dans l'archive de P3.

| Fichier | Rôle |
| --- | --- |
| `manuel.md` | Le texte des vingt-quatre pages du guide et des deux pages « Pour les responsables » et « Pour les hébergeurs » (rubrique `-` : aucune), à modifier ici. L’hébergeur du site n’y est jamais nommé. |
| `build.py` | Produit `content.json` et `images/` à partir du texte et d'un dossier de captures PNG. |
| `exemples/` | Le module, le routeur et le script cités par les pages pour développeurs. `build.py` les recopie dans le texte. |
| `build.py --moteur` | Recopie les pages pour développeurs, sans images, dans le contenu livré avec P3 (`src/Installation/default-content.json`). |
| `paquets/` | Le thème « Vitrine P3 » et la fonction « Nouvelles de GitHub » (sources dans `var/templates/p3-vitrine` et `var/modules/nouveautes`). |
| `deploy.js` | S'exécute dans le navigateur, sur une page du site où l'on est déjà connecté. |

`vitrine(source).everything()` envoie les images, crée les catégories, publie les articles et les trois séries, met en brouillon les pages d'origine remplacées, puis dépose les réglages dans « Tâches en attente ». Un nouvel appel met à jour ce qui existe. `vitrine(source).developers()` ne publie que les pages pour développeurs, sans aucune tâche à valider. Le script ne connaît aucun mot de passe : une personne qui administre le site valide les tâches elle-même.

Le thème se choisit après son installation, ce qui demande une seconde validation.
