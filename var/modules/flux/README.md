# Actualités d'autres sites

Module facultatif de P3 (1.6.4 ou plus récent) : affiche les dernières actualités d'autres sites, lues dans leur flux RSS ou Atom.

## Ce que fait le module

- L'administrateur donne l'adresse d'un site ; P3 trouve son flux, montre un aperçu, puis l'affiche. Dix sites au plus.
- Page publique `flux.html` (30 actualités les plus récentes) et zone de « Composer l'accueil », avec le nom du site et la date.
- Seuls le titre, le début du texte (240 caractères) et le lien vers l'original sont repris. Jamais d'image, de HTML ni de script.
- La page demande aux moteurs de recherche de ne pas l'indexer : ces textes appartiennent aux autres sites.

## Mise à jour

Sans tâche planifiée : quand un visiteur ouvre la page ou l'accueil, un site lu depuis plus d'une heure est relu après l'envoi de la page, un seul par visite. En cas d'échec, les dernières actualités lues restent et les essais s'espacent jusqu'à un par jour. Sur un hébergement sans PHP-FPM ni LiteSpeed, la page s'affiche en entier mais le navigateur peut sembler charger quelques secondes de plus, une fois par heure au plus et par site suivi.

## Sécurité

- HTTPS et port 443 seulement, certificat contrôlé, adresses IP publiques seulement. L'adresse IP contrôlée est celle utilisée, et chaque redirection est contrôlée de nouveau : le module ne peut pas servir à atteindre le réseau de l'hébergeur.
- 3 Mo au plus après décompression, 8 secondes par lecture. Ni DTD externe, ni entités XML.
- Demande l'extension PHP cURL. Le module ne passe pas par un serveur mandataire (« proxy »).
- Les visiteurs ne sont jamais mis en relation avec les autres sites avant d'avoir cliqué sur un titre.
