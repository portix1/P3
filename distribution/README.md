# Modules et thèmes publiés à part

À partir de P3 1.6.0, la liste officielle et ses archives vivent dans un dépôt séparé,
`portix1/P3-Extensions`. Le moteur n'accepte que la liste signée avec la clé de l'éditeur.

## Publier

1. Augmenter le numéro de version de chaque module ou thème modifié, puis committer.
2. `python3 tools/build_catalogue.py compose <dossier du dépôt> module:<préfixe> theme:<identifiant> --note module:<préfixe>="Une phrase pour l'administrateur"`
3. L'éditeur signe le petit fichier produit, sur son ordinateur :
   `openssl dgst -sha256 -sign <clé privée> -out catalogue.sig to-sign.txt`
4. `python3 tools/build_catalogue.py seal <dossier du dépôt> catalogue.sig`
5. `php tools/check_catalogue.php <dossier du dépôt>` doit répondre OK.
6. Seulement alors, pousser `catalogue.json` et `archives/`.

Une archive publiée n'est jamais remplacée : un contenu modifié demande un nouveau numéro.
La clé privée ne doit jamais entrer dans un dépôt ni dans une conversation avec une IA.

Ne pas publier un module dans une version plus récente que celle livrée dans la dernière archive complète
tant qu'il reste des sites en 1.5 : leur mise à jour du moteur remplace tous leurs modules.
