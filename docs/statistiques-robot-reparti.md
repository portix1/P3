# Statistiques — robot réparti sur plusieurs adresses

Cadrage du 22 décembre 2026, demande de Marc (point 2 des demandes du 22/12). Règle codée dans Statistiques 2.2.2 ; le numéro du moteur sera fixé à la publication.

## Constat

Le 20 décembre, sur Univers Guitare, 166 visiteurs sont entrés par un lien interne (13 à 29 les autres jours), sur 145 pages, `login.html` compris : environ 150 faux visiteurs sur 368. La règle par visiteur (2.2.0) ne voit rien, car chaque adresse ne lit qu'une ou deux pages. Seule la journée entière révèle le robot.

## Règle

La journée est jugée **à sa clôture**, une seule fois, au premier passage mesuré du jour suivant (heure UTC, comme les autres mesures).

Notations : N = visiteurs du jour entrés par un lien interne ; V = visiteurs du jour ; référence = les 14 derniers jours mesurés et non signalés, dans la limite de 60 jours.

La journée est signalée si **toutes** ces conditions sont vraies :

| Condition | Seuil | Rôle | 20 décembre |
|---|---|---|---|
| Volume | N ≥ 40 | ne pas juger un petit site sur quelques visites | 166 |
| Hausse | N ≥ 3 × médiane de N | écart à l'habitude du site | environ 8 fois (médiane supposée de 20) |
| Part | N / V ≥ 2 × médiane de N / V | une vraie affluence augmente aussi les autres provenances | 45 %, contre 9 % environ |
| Pages | au moins 20 pages d'entrée différentes | robot qui parcourt le site | 145 |
| Dispersion | aucune page au-delà de 20 % de N | écarter un article très partagé | 13 % au plus |

Moins de 7 jours de référence : aucune décision. La référence vient des compteurs `entry_source` déjà conservés, donc la règle fonctionne dès la mise à jour. La médiane empêche une journée polluée non signalée, comme le 20 décembre, de fausser la référence.

Les seuils sont des constantes de `DailyAudience`, sans nouveau réglage : personne ne saurait les régler utilement.

## Visites écartées

Tous les visiteurs du jour entrés par un lien interne, sans paramètre utm, qui ont lu **une ou deux pages** et ne sont pas déjà signalés par la règle par visiteur.

Les quelques vrais lecteurs dans ce cas (téléphone qui change de réseau, lecture à cheval sur minuit UTC) sont écartés aussi : rien ne les distingue du robot. Le 20 décembre, cela représente environ 20 lecteurs sur 218, contre environ 150 faux visiteurs gardés sinon. Les autres jours, rien ne change.

## Réalisation

1. **Pendant la journée.** Pour un candidat seulement (entrée interne, sans utm), garder ses deux premières pages dans la colonne existante `analytics_v2_seen.path`, avec `flagged = 0`. À la troisième page, remettre `path` à NULL. Aucune colonne ni table nouvelle, donc aucune migration.
2. **À la clôture.** Dans `purge()`, avant `DELETE FROM analytics_v2_seen WHERE day < ?`, évaluer chaque jour encore présent. La purge manuelle passe ainsi par la même règle. Tout se fait dans la transaction de `openDay()`.
3. **Si la journée est signalée**, retirer pour chaque visite écartée :
   - ses pages et son visiteur de `analytics_v2_daily` ;
   - ses pages de `analytics_pages` (popularité utilisée par l'accueil) et du compteur `article` ;
   - son entrée des compteurs `entry`, `referrer`, `source` et `entry_source`.
   Aucun total ne descend sous zéro ; un compteur arrivé à zéro est supprimé.
4. **Report.** Ajouter les mêmes nombres à `automated|visitors` et `automated|pages`, déjà lus par le tableau « Trafic automatisé probable » et l'export CSV. Ajouter `automated|distributed` (visiteurs écartés par cette règle), qui sert aussi à exclure la journée de la référence.
5. **Journal technique.** Un événement `insights.distributed_traffic` : jour, N, médiane, part, nombre de pages, visiteurs et pages écartés. Ni adresse IP, ni empreinte, ni parcours.
6. **Textes.** Compléter `insights_automated_help` (fr et en) et le README du module.

## Vie privée

Le module ne gardait aucun parcours pour les lecteurs ordinaires. Il garde désormais, jusqu'à la clôture, une ou deux pages pour les seuls visiteurs entrés par un lien interne, liées à l'empreinte du jour. Elles sont effacées avec elle. À écrire dans le README.

## Limites

- Les chiffres du jour en cours restent gonflés jusqu'à la clôture.
- Un robot de moins de 40 adresses environ passe inaperçu sur un site comparable à Univers Guitare.
- Un site de moins de 20 pages n'est pas couvert.
- Un robot réparti qui n'envoie pas d'origine interne (accès direct) n'est pas couvert.
- Le 20 décembre ne peut pas être corrigé : le détail par visiteur a été effacé à la fin de la journée.

## Vérification de la règle

Simulation du 22 décembre 2026, 3 000 journées par cas. Hypothèses : 20 entrées internes par jour en moyenne pour 218 visiteurs et 200 pages, sauf mention. Ce sont des journées simulées, pas les données de production.

| Cas | Journées signalées |
|---|---|
| Jour normal | 0 % |
| Vraie affluence, cinq fois plus de visiteurs | 0 % |
| Article viral, 150 entrées internes sur une page | 0 % |
| Petit site (2 entrées internes, 25 visiteurs), jour normal | 0 % |
| Robot de 40 / 50 / 60 / 80 adresses | 23 / 67 / 91 / 99 % |
| Robot de 146 adresses (cas du 20 décembre) | 100 % |
| Robot de 600 adresses sur 145 pages | 100 % |
| Petit site, robot de 60 adresses | 100 % |
| Site de 10 pages, robot de 100 adresses | 0 % |

## Tests (`tests/smoke_test_distributed_traffic.php`)

- Journée du type 20 décembre : signalée, totaux et chaque compteur revenus exactement à ceux des autres visiteurs.
- Jour normal, vraie affluence, article viral, moins de 7 jours de référence : rien ne change.
- Entrée interne de trois pages ou plus, entrée avec utm, visiteur déjà signalé : jamais écartés une seconde fois.
- `path` vidé à la troisième page, lignes du jour effacées après la clôture.
- Clôture exécutée une seule fois ; purge manuelle équivalente ; journée signalée exclue de la référence.
- Base de la version publiée précédente, avec des lignes `seen` sans `path` : aucune erreur.
- Tests existants du module et `validate_release.php`.
