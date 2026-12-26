# Newsletter 1.0.0 : inscription confirmée et envoi par lots

Cadrage fait avec Opus le 26 décembre 2026 ([document](https://claude.ai/artifact/4ttBc81x7pktcNCJkqxCGm)). Ce plan sert de consigne pour le code (Sonnet), sur la branche `feature/newsletter`. Une seule validation à la fin. Aucun code n'est écrit à ce stade.

## 1. Ce qui est décidé

| Décision de Marc (26 décembre 2026) | Règle |
| --- | --- |
| 1A | Les rédacteurs en « Publication directe » préparent une lettre ; seul l'administrateur l'envoie, règle le module et voit les adresses |
| 2A | Une liste d'adresses collée envoie une demande de confirmation à chacun ; personne n'est abonné d'office |
| 3A | Une seule liste d'abonnés |
| 4A | Compteurs : envoyés, refusés, désinscrits. Aucun suivi des ouvertures ni des clics |
| 5A | Lettre écrite à la main, avec insertion d'articles, d'actualités et d'événements |
| 6A | Adresse effacée à la désinscription ; il reste une empreinte |
| Base séparée | La newsletter a son propre fichier SQLite, que les points de retour ne touchent pas |
| Demande d'origine | Confirmation par e-mail, désinscription, lots réglés selon l'hébergeur, cron facultatif, HTML écrit avec Quill |

**Hors de la 1.0.0** : SMTP et service d'envoi, pièces jointes, prénom dans le texte, traitement automatique des adresses mortes, plusieurs listes, plusieurs modèles, résumé automatique.

## 2. Constats de départ (code de la 1.7.4, `4c51326`)

- `NativeMailTransport` n'envoie que du texte brut, sans en-têtes supplémentaires.
- Un point de retour restaure la base, `var/sys` et `var/private`, **sauf** `var/private/module-data` (et les dossiers de copies). Un autre dossier de `var/private` serait effacé par la restauration.
- `ModuleLifecycle` ne gère que les fichiers `*.sqlite` placés directement dans `module-data` : un sous-dossier n'est ni compté ni purgé.
- `.htaccess` envoie toute adresse `.php` au routeur : un script du module ne s'exécute qu'en ligne de commande.
- Une action publique déclarée dans `SessionlessPostActions` accepte un POST sans ouvrir de session (forme `préfixe-action.html`).
- `PublicPageHook` s'exécute sur chaque page publique, avant l'affichage. `IndexNow` montre comment travailler après la réponse avec `fastcgi_finish_request()`.
- P3 enregistre ses images en WebP ; d'anciens Outlook ne les affichent pas.
- Le filtre « Publication directe » du menu et les tâches de « Que voulez-vous faire ? » sont des listes du moteur.

## 3. Ce que cela touche

Un module facultatif, préfixe et dossier `newsletter`, `MinimumP3` 1.7.4, `AdminAccess` `editor`. **Aucun changement du moteur n'est nécessaire** : l'entrée de menu vient de `AdminNavigation` dans `desc.xml`. Un rédacteur soumis à relecture voit l'entrée mais reçoit une explication.

Pour le prochain moteur, sans attendre : entrée dans `taskCatalog()`, filtre du menu comme pour la galerie, tâche « Écrire à vos abonnés », `newsletter.html` dans `PageCatalog::FUNCTIONS`. Aussi : un `Message-ID` au domaine du site dans `NativeMailTransport`, qui n'en envoie pas (essai de Marc du 26 décembre 2026 vers Gmail : SPF, DKIM et DMARC réussis, mais identifiant générique ajouté en route). En attendant, `public-pages.php` propose la page au menu.

## 4. Base séparée

Fichier `var/private/module-data/newsletter/newsletter.sqlite`, créé à la première utilisation (dossier 0700, fichier 0600, lien symbolique refusé). Mêmes réglages SQLite que `Portix\Infrastructure\Database`, qui est réutilisée. Le module n'a donc ni `database/` ni `SchemaFormat`. Schéma versionné par `PRAGMA user_version`, migré à l'ouverture dans une transaction.

| Table | Colonnes |
| --- | --- |
| `subscribers` | `id`, `email` (unique, minuscules), `state` (`pending`, `active`), `confirm_hash`, `unsubscribe_key`, `source` (`form`, `list`), `consent_text`, `requested_at`, `last_request_at`, `confirmed_at` |
| `suppressed` | `fingerprint` (clé primaire), `created_at` |
| `letters` | `id`, `subject`, `preheader`, `body`, `state` (`draft`, `scheduled`, `sending`, `paused`, `sent`, `stopped`), `pause_reason`, `created_by`, `created_at`, `updated_at`, `scheduled_at`, `started_at`, `finished_at`, `html_sent`, `text_sent`, `sent`, `refused`, `unsubscribed` |
| `deliveries` | `letter_id`, `subscriber_id`, `state` (`waiting`, `claimed`, `sent`, `refused`), `claimed_at` ; clé (`letter_id`, `subscriber_id`) |
| `send_log` | `sent_at` ; sert au calcul des plafonds, purgé après 48 heures |
| `state` | `name`, `value` : clé d'empreinte, clé du cron, dernier passage de chaque moteur, refus consécutifs, réglages |

- **Empreinte** : HMAC-SHA-256 de l'adresse avec une clé propre au site. Elle bloque un ajout par liste collée. Une nouvelle inscription volontaire, confirmée, l'efface.
- À la fin d'une lettre, ses lignes `deliveries` sont effacées : seuls les compteurs restent.
- **Copies** : `VACUUM INTO` avant chaque migration, puis au plus une par jour lors d'une visite de l'administration ; trois gardées. Une copie contient des adresses : elle disparaît donc en trois jours d'usage, ce que l'écran dit.
- **Restauration d'une copie de la newsletter** (geste manuel) : tout envoi revient en pause. Les désinscriptions postérieures à la copie seraient perdues : le README l'écrit.
- **Effacement** : `ModuleLifecycle` ne connaît pas ce fichier. Les réglages offrent « Effacer toutes les données de la newsletter », mot de passe exigé, et l'écran rappelle de le faire avant de désinstaller.
- Déplacement du site par FTP : le dossier `var/private` suit, rien à faire.

## 5. Pages publiques

| Adresse | Rôle |
| --- | --- |
| `newsletter.html` | Présentation et formulaire, indexable |
| `newsletter-inscription.html` | POST du formulaire, sans session |
| `newsletter-confirmer.html?c=…` | Bouton « Confirmer mon inscription » ; POST sans session |
| `newsletter-partir.html?d=…` | Bouton « Me désinscrire » ; POST sans session, y compris le POST automatique des messageries |
| `newsletter-tache.html?k=…` | Appel du cron par adresse |

- Toutes sauf la première : `noindex`, `no-store`, `Referrer-Policy: no-referrer`.
- **Un GET ne change jamais un abonnement** : des antivirus ouvrent les liens.
- Réponse identique pour une adresse inconnue, en attente ou abonnée. Une adresse déjà abonnée ne reçoit rien.
- Pièges : champ caché, contrôle de `Origin` quand il est présent, limite par adresse IP avec le limiteur du moteur (clés propres au module), un e-mail de confirmation par adresse et par 24 heures, 30 confirmations par heure pour tout le site. Au-delà, un message invite à revenir plus tard.
- Jeton de confirmation : 32 octets aléatoires, seul son condensé est gardé, valable 7 jours, usage unique. Une demande expirée est effacée.
- Clé de désinscription : 32 octets, propre à l'abonné, valable sans limite. Une clé inconnue répond « Vous n'êtes pas ou plus abonné », sans plus.
- Formulaire disponible aussi dans l'accueil (`HomeSection`) et, si le réglage est actif, au bas de toutes les pages (`PublicPageHook`, emplacement `footer`). Vérifier l'emplacement sur tous les thèmes.
- Texte de consentement réglable, avec un texte de départ qui dit quoi, à quelle fréquence, et comment partir. Lien vers la page de confidentialité du site si l'administrateur en désigne une.

## 6. L'e-mail

- Classe `NewsletterMailer` du module : `multipart/alternative`, texte puis HTML, encodage quoted-printable, lignes de moins de 998 caractères, sujet et nom encodés (RFC 2047), retours à la ligne refusés dans tout en-tête. Elle informe `MailStatus`.
- En-têtes : `From`, `Reply-To`, `Date`, `Message-ID` au domaine du site, `List-Id`, `List-Unsubscribe` (adresse HTTPS) et `List-Unsubscribe-Post: List-Unsubscribe=One-Click` (RFC 8058). Sans HTTPS, ces deux derniers sont omis.
- Un destinataire par message, jamais de copie cachée.
- **Corps** : `PortixHtmlSanitizer`, puis un convertisseur du module qui remplace les classes par des styles en ligne, rend toutes les adresses absolues à partir de `site_url`, et retire vidéos, formules et liens d'ancre. Les tableaux et encadrés sont gardés en version simple.
- **Images** : seulement celles du site. Copie JPEG, ou PNG si transparence, 1 200 pixels au plus, `width` à 600 au plus. Le dossier est `var/uploads/newsletter/`, avec `.p3-owner` et un `.htaccess` sur le modèle de la galerie. Texte de remplacement obligatoire ou vide explicite.
- **Gabarit** : tableau centré de 600 pixels, police système, couleur du site, logo ou nom, texte, pied : motif de réception, adresse du site, lien de désinscription. Lisible en mode sombre. Avertissement au-delà de 100 Kio, car Gmail coupe les messages longs.
- **Expéditeur** : `mail_sender_email` du site, bloquant s'il manque. Il doit appartenir au domaine de `site_url` ou à son domaine parent ; sinon l'envoi est refusé avec une explication.
- À l'envoi, la lettre est figée dans `html_sent` et `text_sent` ; seul le lien de désinscription change d'un abonné à l'autre.

## 7. Le moteur d'envoi

Une seule classe, `NewsletterSender::run(int $secondes, int $maximum)`, appelée par trois déclencheurs.

1. Verrou `flock` non bloquant sur un fichier du dossier : un seul envoi à la fois.
2. Une lettre programmée échue passe en `sending`. Une seule lettre s'envoie à la fois.
3. Droit restant = le plus petit entre (par heure − envois des 60 dernières minutes) et (par jour − envois des 24 dernières heures). Les confirmations et les essais comptent aussi et passent avant la lettre.
4. Pour chaque adresse : transaction courte `waiting` → `claimed`, appel de `mail()`, puis `sent` ou `refused`. Aucune transaction ouverte pendant `mail()`.
5. Une ligne restée `claimed` après une coupure n'est **jamais** renvoyée. Elle est comptée comme « incertaine ».
6. Un abonné parti entre-temps est sauté.
7. Trois refus consécutifs : les trois adresses reviennent en `waiting`, la lettre passe en pause, nouvel essai une heure plus tard. Après trois pauses de ce type, elle attend l'administrateur.
8. Plafonds de départ : 40 par heure et 100 par jour. Les réglages expliquent où trouver ceux de l'hébergeur et conseillent d'en garder la moitié. Aucun nom d'hébergeur dans l'interface.

| Déclencheur | Règle |
| --- | --- |
| `php var/modules/newsletter/cron.php` | Ligne de commande seulement. Charge `bootstrap/autoload.php`, la configuration du site et la base du module. 50 secondes au plus, sortie courte, code 0 même sans travail |
| `newsletter-tache.html?k=…` | Clé de 32 octets, comparaison à temps constant, 404 si elle est fausse, 20 secondes au plus, clé renouvelable. Réponse texte « OK, N e-mails » |
| Relais | Après la réponse d'une page publique, seulement si `fastcgi_finish_request()` existe : 5 e-mails ou 5 secondes, au plus une fois par minute. Et tant que l'écran d'envoi est ouvert, par requêtes successives |

- Le relais s'arrête quand un cron est passé depuis moins de deux heures.
- **Aucune visite ne doit être ralentie** : sans `fastcgi_finish_request()`, le relais des pages publiques reste inactif et l'écran le dit.
- Coût d'une page sans envoi en cours : ne pas ouvrir la base. Un fichier témoin `actif` existe seulement s'il reste du travail, avec la date du prochain essai.
- Désactiver le module arrête tout, cron compris.

## 8. Écrans

`Admin-newsletter.html`, Rédaction, icône d'enveloppe. Onglets selon le droit.

- **Lettres** : état, dates, compteurs, Modifier, Dupliquer, Supprimer (avec « Annuler », brouillons seulement).
- **Éditeur** : objet, phrase d'aperçu, éditeur habituel, « Ajouter depuis le site » (articles, actualités, événements à venir si l'Agenda est actif ; contenus publiés seulement), aperçu ordinateur et téléphone dans un cadre isolé, « M'envoyer un essai » à l'adresse du compte.
- **Envoyer** (administrateur) : récapitulatif avec nombre d'abonnés, durée estimée, objet et expéditeur, puis maintenant ou à une date. L'envoi est une action sans retour : confirmation avec mot de passe. À vérifier en premier : `PortixSecurity::requireConfirmation()` met l'action en file, donc l'envoi partirait à la validation de la file ; si une route de module ne peut pas l'employer sans changer le moteur, le module vérifie lui-même le mot de passe avec le limiteur de tentatives.
- **Suivi** : progression, heure de fin estimée, Pause, Reprendre, Arrêter, moteur utilisé, dernier passage.
- **Abonnés** (administrateur) : recherche, 50 par page, retirer, export CSV (cellules commençant par `=`, `+`, `-` ou `@` neutralisées), liste collée de 500 adresses au plus par fois. Les demandes de confirmation d'une liste passent par la file et les plafonds.
- **Réglages** (administrateur) : plafonds, texte de consentement, formulaire sur toutes les pages, page de confidentialité, commande et adresse du cron prêtes à copier, effacement.
- **Vérifier mes envois** (administrateur) : adresse d'expéditeur et domaine ; SPF et DMARC lus par `dns_get_record()` ; DKIM ne se devine pas sans son sélecteur, l'écran explique donc comment lire « Afficher l'original » dans Gmail après l'essai. Une lecture DNS impossible n'est jamais présentée comme une absence.

**Droits** dans `NewsletterPermissions`, seule classe à décider, contrôlés en GET et en POST. Un rédacteur en « Publication directe » modifie ses brouillons, et ceux des autres avec `edit_others`. Il ne voit aucune adresse. Textes français et anglais, sans jargon.

## 9. Tests

`tools/smoke_test_newsletter.php`, avec un faux transport et un faux `sendmail`, dans la CI.

- **Inscription** : nouvelle, en double, expirée, jeton réutilisé, réponse identique, champ piège, limites ; un GET ne confirme rien et ne désinscrit personne.
- **Désinscription** : bouton, POST automatique, clé inconnue, pendant un envoi, réinscription volontaire, liste collée avec une empreinte.
- **Envoi** : 300 abonnés avec 40 par heure et 100 par jour (horloge simulée), deux déclencheurs simultanés, arrêt brutal entre `claimed` et `sent`, trois refus, pause, reprise, arrêt, programmation. Personne ne reçoit deux fois la même lettre.
- **Retour en arrière réel** avec `UpdateSafety` : désinscription et envoi terminés après le point de retour, tous deux conservés.
- **Cron** : ligne de commande sur une copie du site, adresse avec bonne et mauvaise clé, module désactivé.
- **Message** : analyse MIME, accents, objet long, injection dans l'objet et le nom, images et liens absolus, aucune image WebP, en-têtes de désinscription, taille.
- **Droits** : administrateur, rédacteur direct, rédacteur avec relecture, visiteur ; aucune adresse d'abonné dans le HTML reçu par un rédacteur ; fichier SQLite inaccessible par le web.
- **Existant** : `check_module.php`, `smoke_test_admin_navigation.php`, installation par une liste d'essai, pages publiques sans cookie ajouté.
- **Rendu** : formulaire sur tous les thèmes, ordinateur et téléphone, clavier ; lettre à 600 et 360 pixels.

Aucun envoi réel ni test de charge depuis l'environnement d'essai. Avant de commencer, relever les tests déjà en échec sur `main`.

## 10. Ordre de réalisation

1. Base, droits, inscription, confirmation, désinscription.
2. Message : convertisseur, images, en-têtes, essai.
3. Moteur d'envoi, cron, relais, suivi.
4. Éditeur, insertion depuis le site, abonnés, réglages, vérification des envois.
5. Accueil, formulaire sur les pages, thèmes.
6. Tests, README, mode d'emploi (`sites/vitrine/manuel.md`), captures pour la validation de Marc.

Ensuite : essai réel par Marc sur son site avec quelques adresses, liste officielle n° 16, puis p3.universguitare.be.
