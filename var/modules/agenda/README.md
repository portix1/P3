# Agenda

Module facultatif de P3 (1.6.4 ou plus récent) pour annoncer des événements : concerts, spectacles, expositions, ateliers.

## Ce que fait le module

- Un événement a un titre, une catégorie, un lieu, un texte, une image, un prix et un moyen de réserver.
- Il a soit des séances (date, heure, complet, annulé, reporté), soit une période (exposition).
- Pages publiques : `agenda.html`, la fiche de chaque événement, les archives par mois, un fichier à ajouter à son propre agenda et un lien « Voir sur la carte ».
- Les événements publiés apparaissent dans la recherche du site, ceux à venir avant les anciens (P3 1.6.5).
- Zone « Prochains événements » dans « Composer l'accueil » (module Accueil 1.3.2), masquée quand rien n'est prévu.
- Le module ne vend pas de billets et n'enregistre pas de réservations : il renvoie vers une billetterie extérieure, le formulaire de contact ou une adresse e-mail.

## Dans l'administration

- Rédaction, « Annoncer des événements » : à venir, passés, brouillons, supprimés ; dupliquer, dépublier, supprimer, récupérer, effacer.
- Configuration, « Régler l'agenda » : lieux, catégories, informations pratiques communes, adresse de réservation.
- Réservé à l'administrateur.

## Bon à savoir

- Une adresse publiée ne change plus, même si le titre change.
- Le module ne peut pas être activé si une page publiée occupe déjà l'adresse `agenda`.
- Avec Médiathèque 0.1.5, la conversion des images en WebP met aussi à jour les événements.
