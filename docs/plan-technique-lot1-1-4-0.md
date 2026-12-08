# Plan technique — P3 1.4.0, lot 1 : personnes, rôles et mode intervention

État au 7 décembre 2026. Cadrage validé par Marc le même jour (audit des parcours « back-office pour bénévoles » et maquette du lot 1, six écrans). Ce document dit comment le coder ; il ne change rien tout seul.

## Décisions de Marc qui encadrent ce lot

- Public visé : un webmaster installe et règle P3, puis des personnes peu à l'aise avec l'informatique gèrent le site au quotidien. Le public de P3 est large (blogueur, club, commerce, entreprise, artisan, cabinet, association) : **le vocabulaire ne présume d'aucun type d'organisation** — jamais « association » ni « bénévole », mais « votre site », « votre organisation », « les personnes qui s'occupent du site » (règle demandée par Marc le 8 décembre 2026). Les textes du lot 1 ont été vérifiés : ils la respectent déjà.
- L'administrateur garde le contrôle total. Les actions qui peuvent casser le site passent par un « mode intervention » (principe du `sudo`), pas par un rôle de super-administrateur.
- Trois rôles tout faits ; les permissions fines restent disponibles dans « Réglages avancés ».
- E-mail obligatoire pour tout nouveau compte ; connexion possible avec l'identifiant ou l'adresse e-mail.
- Invitation par e-mail, doublée d'un lien à copier (WhatsApp, SMS). Lien valable 7 jours, une seule fois.
- Mode intervention ouvert 15 minutes.
- Les articles d'une personne dont l'accès est retiré restent en ligne, sous son nom.
- Création du mot de passe avec deux champs comparés.
- Version cible : 1.4.0 (refonte du back-office pour non-spécialistes), lot 1 en premier.

## 1. Rôles : un nom posé sur les droits existants

Aucune colonne nouvelle pour les droits. Les trois rôles sont des combinaisons de `is_admin`, `is_redactor` et `article_permissions` (`src/Domain/ArticlePermissions.php`), qui existent déjà :

| Rôle affiché | `is_admin` | `is_redactor` | `article_permissions` |
| --- | --- | --- | --- |
| Rédacteur | 0 | 1 | `DEFAULTS` (créer, modifier les siens, toutes catégories, pas de publication directe) |
| Rédacteur autonome | 0 | 1 | `DEFAULTS` + `publish` et `edit_published` (choix `direct` de `withPublicationChoice`) |
| Administrateur | 1 | 0 ou 1 | ignoré (l'administrateur peut tout) |
| Sur mesure | 0 | 1 | toute autre combinaison |

- Nouvelle classe `src/Domain/UserRole.php` : `UserRole::of(UserAccount): string` (`redactor`, `autonomous`, `admin`, `custom`) et `UserRole::apply(string $role): array` qui renvoie les trois valeurs à enregistrer.
- Reprise des comptes existants : rien à migrer. Le rôle se lit à la volée ; un compte dont les droits ne correspondent à aucun rôle s'affiche « Sur mesure » et garde exactement ses droits.
- Choisir un rôle sur la fiche remplace les réglages fins (message d'avertissement sur la maquette, écran 5).

## 2. Invitations

Nouvelle table du moteur (règle permanente : migration dans `src/Infrastructure/Migrator.php` et test partant d'une base ancienne) :

```
user_invitations (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  token_hash TEXT NOT NULL UNIQUE,      -- SHA-256 du jeton, jamais le jeton
  email TEXT NOT NULL, first_name TEXT NOT NULL DEFAULT '',
  role TEXT NOT NULL CHECK (role IN ('redactor','autonomous','admin')),
  categories TEXT NOT NULL DEFAULT '[]',  -- option « limiter à certaines catégories »
  invited_by TEXT NOT NULL, created_at TEXT NOT NULL, expires_at TEXT NOT NULL,
  accepted_at TEXT, accepted_pseudo TEXT, revoked_at TEXT
)
```

- `src/Repository/InvitationRepository.php` sur le modèle de `PasswordResetRepository` (module UserZone) : `issue()`, `pending()`, `findValid(hash)`, `accept()`, `revoke()`, `purgeExpired()`.
- Jeton : `random_bytes(32)` en base64url ; seul son SHA-256 est stocké. Le lien complet n'est affiché qu'une fois, juste après l'envoi (écran 3). « Renvoyer » et « Copier le lien » plus tard créent un nouveau jeton et révoquent l'ancien.
- Durée : 7 jours ; usage unique (`accepted_at` posé dans la même transaction que la création du compte).
- Refus à l'émission : adresse invalide, adresse déjà utilisée par un compte (`emailBelongsToAnother`), invitation en attente pour la même adresse (on propose « Renvoyer »).
- Envoi : `NativeMailTransport` et l'expéditeur de Configuration, comme le mot de passe oublié. Si l'envoi échoue ou si l'expéditeur n'est pas réglé, l'invitation est quand même créée et l'écran 3 le dit clairement, lien à copier en avant.
- Page publique `invitation.html?t=<jeton>` (écran 4), ajoutée aux routes autonomes comme `reset-password` : `Application.php` (`knownStandaloneRoutes`, `Referrer-Policy: no-referrer`, réponse privée), `Http/Request.php`, `Core/Bootstrap.php`, `includes/engine.php`, `robots.txt` et `SitemapGenerator` (exclue).
- Acceptation : identifiant proposé à partir du prénom (mêmes règles que la création actuelle, unicité vérifiée), mot de passe et confirmation comparés (12 à 4 096 caractères, `hash_equals`, comme `UserAdminController` ligne 399). Contrôle en direct côté navigateur, vérification refaite côté serveur. Création du compte avec le rôle de l'invitation, puis connexion directe (`session_regenerate_id`, rotation du jeton CSRF, comme la connexion).
- Limitation : `RateLimiter` sur les essais de jetons par adresse IP (même principe que `consumePasswordResetRateLimit`).
- Journal : `user.invite`, `user.invite_resend`, `user.invite_revoke`, `user.invite_accept`.

## 3. Connexion avec l'identifiant ou l'e-mail

- Formulaire de connexion (`var/modules/UserZone/index.php`) : le champ accepte les deux. S'il contient `@`, recherche par `findUniqueByEmail` (déjà insensible à la casse, et nulle si deux comptes partagent l'adresse), sinon par `find`.
- Même coût de calcul que le compte existe ou non (`equalizePasswordWork`), même limitation d'essais (`reserveLoginAttempt` sur la valeur saisie, normalisée en minuscules pour une adresse).
- Libellé : « Identifiant ou adresse e-mail ».

## 4. E-mail obligatoire

- Création de compte : l'e-mail devient obligatoire, et l'administrateur crée désormais un compte par invitation. Le formulaire actuel de création reste accessible dans « Réglages avancés » pour le webmaster, avec e-mail obligatoire.
- Comptes existants sans e-mail : pas de blocage. La liste des personnes signale « Pas d'adresse e-mail : impossible de récupérer son mot de passe » avec un lien pour la compléter.

## 5. Mode intervention

- État en session : `$_SESSION['intervention']` = `{pseudo, auth_version, until}`. Valable 15 minutes, sans prolongation automatique ; invalide dès que le pseudo ou `auth_version` change (déconnexion, changement de mot de passe).
- Ouverture (écran 6) : mot de passe redemandé (`verifyPassword`), soumis à `reserveLoginAttempt` ; puis `session_regenerate_id(true)` et rotation du jeton CSRF ; journal `intervention.open`. Fermeture manuelle (« Quitter maintenant ») : `intervention.close`.
- Garde serveur : `PortixSecurity::requireIntervention($user, $returnUrl)`. Si le mode n'est pas ouvert, l'action n'est pas exécutée : redirection vers l'écran d'ouverture, avec retour vers une adresse relative du back-office (contrôlée, jamais une adresse externe). La garde est dans chaque traitement, pas seulement dans l'affichage.
- Bandeau rouge dans `var/admin/index.tpl` tant que le mode est ouvert, avec le temps restant.
- Actions protégées (vérifiées dans le code le 7 décembre 2026) :

| Écran | Action | Fichier |
| --- | --- | --- |
| Gestion des modules | désinstaller (`uninstall`, `uninstall_confirm`), effacer les données conservées (`purge`, `erase`), envoyer un module (`upload`) | `includes/modmgr.php` |
| Thèmes | envoyer un thème (`themes_action` = `analyse` et suite) | `includes/themes.php` |
| Mises à jour | revenir à la version précédente (`rollback`) | `includes/updates.php` |
| Protection des contenus | vider la corbeille (`delete_trash`), supprimer ou restaurer un point de restauration (`delete_point`, `restore_point`, `rollback`) | `var/modules/safety/config.php` |
| Configuration | enregistrer les réglages d'e-mail (section `mail`) | `includes/config.php` |
| Personnes | supprimer un compte ; retirer le rôle d'administrateur | `src/Controller/Admin/UserAdminController.php` |

- **Décision de Marc du 8 décembre 2026 : toutes les pages de la Configuration exigent le mode** (`AdminNavigation::requiresIntervention()`, appelée dans `includes/engine.php` avant le routage, d'après l'inventaire « configuration » des menus et les pages-menus `Admin-configuration*`), l'écran `Admin-intervention.html` étant exclu. Les gardes par action du tableau ci-dessus restent en place. Activer ou désactiver une fonction, la mise à jour de P3 et le retour à une version dans Gestion des modules ou Mises à jour sont donc couverts par la page. Restent hors mode : Rédaction, Administration, tableau de bord, restaurer un article depuis la corbeille.
- Retirer l'accès d'une personne : le compte est supprimé, ses articles restent en ligne sous son nom (`created_by` inchangé). Garde-fou existant conservé : impossible de retirer le dernier administrateur ou soi-même.

## 6. Écrans à refaire

| Écran de la maquette | Fichier actuel | Changement |
| --- | --- | --- |
| 1. Les personnes | `var/admin/templates/users-list.tpl` | Liste avec rôle en clair, dernière visite, invitations en attente, bouton « Inviter quelqu'un » |
| 2. Inviter quelqu'un | nouveau | Prénom, e-mail, trois cartes de rôle, « Plus d'options » (catégories) |
| 3. Invitation envoyée | nouveau | Confirmation, lien à copier, état de l'envoi d'e-mail |
| 4. Accepter l'invitation | nouveau, public | Identifiant, mot de passe et confirmation comparés en direct |
| 5. Fiche d'une personne | `var/admin/templates/users-form.tpl` | Rôle en pastilles, réglages fins dans « Réglages avancés », lien de changement de mot de passe, zone « Retirer l'accès » |
| 6. Mode intervention | nouveau | Ouverture, bandeau, confirmation de l'action |

- « Dernière visite » : nouvelle colonne `users.last_login_at`, posée à la connexion (migration dans `Migrator.php`, test depuis une base ancienne). Vide = « Jamais ».
- « Lui envoyer un lien pour changer son mot de passe » : réutilise `PasswordResetRepository::issue()` avec une durée de 7 jours, et le même lien à copier si l'e-mail ne part pas.
- Vocabulaire du menu : « Comptes et droits » devient « Les personnes ».

## 7. Tests

- `tools/smoke_test_user_roles.php` : correspondance rôle ↔ droits dans les deux sens ; un compte existant aux droits atypiques reste « Sur mesure » et n'est jamais modifié sans action explicite.
- `tools/smoke_test_invitations.php` : base ancienne → migration ; jeton stocké haché ; expiration à 7 jours ; usage unique ; révocation au renvoi ; refus d'une adresse déjà utilisée ; mots de passe différents refusés côté serveur ; compte créé avec le bon rôle ; envoi d'e-mail en échec sans perte de l'invitation.
- `tools/smoke_test_login_email.php` : connexion par identifiant et par e-mail ; adresse partagée par deux comptes refusée ; même réponse et même limitation pour un compte inexistant.
- `tools/smoke_test_intervention.php` : chaque action du tableau du point 5 refusée sans le mode, acceptée avec ; expiration à 15 minutes ; invalidation à la déconnexion et au changement de mot de passe ; adresse de retour externe refusée ; journal écrit.
- Mise à jour des tests existants touchés (comptes, routes autonomes, localisation, plan du site) ; `validate_release.php`, `smoke_test_home_http.php`, `smoke_test_install_routes.php`.
- Test du canapé par Marc avant fusion : une personne qui ne connaît pas P3 invite quelqu'un, accepte l'invitation sur un autre navigateur, retire un accès.

## 9. Cohérence avec AGENTS.md

- Le lot 1 respecte l'« Organisation obligatoire du back-office » : « Les personnes » reste dans Administration (orange, réservée aux administrateurs) ; la page d'invitation est publique comme `reset-password`. Les deux niveaux de confiance prévus par AGENTS.md (« Relecture obligatoire », « Publication directe ») deviennent les rôles « Rédacteur » et « Rédacteur autonome », sans changer les permissions internes.
- `UX-BACK-OFFICE.md` et `src/Installation/default-content.json` sont mis à jour avec le lot.
- Contradiction à trancher avant le lot 2 : AGENTS.md impose un tableau de bord qui « présente l'état du moteur, des modules et du thème actif », trois espaces Rédaction, Administration et Configuration, et la règle « une entrée par module ». La refonte décidée le 7 décembre 2026 (écran « Que voulez-vous faire ? », menus rangés par tâche) les remet en cause. AGENTS.md devra être révisé avec l'accord de Marc avant de coder le lot 2 ; rien n'est changé dans ce lot.

## 8. Ordre de réalisation (sous Sonnet)

1. `UserRole` et ses tests.
2. Migration (`user_invitations`, `users.last_login_at`) et dépôt des invitations, avec tests.
3. Connexion par e-mail.
4. Mode intervention et gardes serveur.
5. Écrans 1 à 6.
6. Documentation (guides administrateur et rédacteur), notes de version, feuille de route.

Le lot est livré sur une branche, validé par Marc en local puis fusionné avec son accord ; la 1.4.0 n'est publiée qu'avec les lots suivants ou sur décision de Marc.
