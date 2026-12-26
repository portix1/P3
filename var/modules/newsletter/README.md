# Newsletter 1.0.2

Inscription confirmée par e-mail, désinscription en un clic, lettres mises en forme avec l'éditeur de P3 et envoi par
lots, au rythme permis par l'hébergeur. Demande P3 1.7.4.

## Qui fait quoi
- L'administrateur envoie, gère les abonnés, et règle la newsletter dans **Configuration**.
- Un rédacteur en « Publication directe » écrit, modifie ses lettres et s'envoie des essais.

## Données
Elles sont dans `var/private/module-data/newsletter/`, hors des points de retour : revenir à une date antérieure ne
réinscrit personne. Une copie par jour est gardée, trois au plus. Remettre à la main une ancienne copie ramène aussi les
personnes désinscrites depuis : après une telle remise, ne relancez aucun envoi en cours.

## Faire avancer l'envoi
1. Tâche planifiée en ligne de commande : `php var/modules/newsletter/cron.php`.
2. Ou appel de l'adresse secrète affichée dans les réglages.
3. Sans cela, les visites du site (si l'hébergeur utilise PHP-FPM) et l'écran de suivi ouvert font avancer l'envoi.

## Limites
Par défaut 40 e-mails par heure et 100 par jour. Aucun suivi des ouvertures ni des clics.
