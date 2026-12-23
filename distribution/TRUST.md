# Liste officielle des fonctions et des thèmes : chaîne de confiance

À partir de P3 1.6.0, la liste officielle est un fichier **signé** (`catalogue.json`) dans le dépôt
`portix1/P3-Extensions`. Le moteur le lit par `raw.githubusercontent.com` (sans redirection) et n'utilise
rien de son contenu avant d'avoir vérifié la signature avec la clé publique livrée avec P3 (ou la clé
locale `var/sys/core-release-public.pem`, prioritaire).

- **Message signé** : `<sha256 du contenu>  P3-catalogue-<numéro>.json` suivi d'un saut de ligne, RSA/SHA-256.
  La mention du nom empêche de faire passer une signature de moteur pour une signature de liste.
- **Anti-retour** : le numéro accepté est gardé dans `var/sys/catalogue-state.json`. Un numéro plus petit,
  ou le même avec un autre contenu, est refusé.
- **Archives** : l'adresse est construite par le moteur. Taille et empreinte SHA-256 doivent correspondre à
  la liste, puis le contenu passe les mêmes contrôles qu'un envoi à la main. La version installée est celle
  que l'administrateur a validée, sinon rien n'est installé.
- **Copie locale** : `var/private/extension-catalogue/`, revérifiée à chaque lecture. Ancienne, elle peut
  s'afficher avec sa date mais n'annonce jamais « à jour » et n'installe rien.

La clé privée reste hors de GitHub, hors de l'hébergement et hors de toute conversation avec une IA.
Un ZIP envoyé à la main qui ne figure pas dans la liste reste signalé comme non vérifié.
Une signature prouve qui publie, pas l'absence de défaut : un module PHP s'exécute avec les droits du site.

Les moteurs 1.5.x lisent encore leur liste figée dans un ancien commit : ce changement ne les touche pas.
La procédure de publication est dans [README.md](README.md).
