# Nouvelles de GitHub

Affiche automatiquement les nouvelles versions de P3, de l’installeur, des fonctions et des thèmes : page `nouveautes.html`, zone d’accueil, et données pour les thèmes (`p3news`, `p3_latest_version`).

- Sources publiques, sans compte ni clé : l’API des releases de `portix1/P3` et `portix1/P3-Installer`, et la liste officielle de `portix1/P3-Extensions`.
- Le serveur interroge GitHub au plus une fois par quart d’heure, après l’envoi de la page. Un administrateur connecté dispose d’un bouton « Actualiser » sur la page, au plus une fois par minute pour tout le site. Le navigateur du visiteur ne contacte jamais GitHub.
- Si GitHub ne répond pas, les dernières nouvelles connues restent affichées. Une liste de départ (`seed.json`) est livrée avec le module.
- Tout ce qui vient de GitHub est affiché comme du texte. Seules les adresses `https://github.com/portix1/` deviennent des liens.
- Mémoire : `var/sys/nouveautes.json`. Aucune table, aucun cookie, aucun réglage.
