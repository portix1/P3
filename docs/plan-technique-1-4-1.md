> **Mise à jour du 10 décembre 2026** : les six points sont finalement livrés dans une seule version 1.4.1 (plus de scission 1.4.1/1.4.2). Cause réelle du point 3 : routage `news-page-N.html` actif alors que le module Actualités est désactivé ; correction dans `Request::routeArguments()`. Voir les notes de version.

# P3 1.4.1 — référencement et statistiques (plan technique)

Demande de Marc du 10 décembre 2026, issue de l'analyse Search Console et des statistiques d'Univers Guitare. Ces évolutions profitent à tout site P3 ; aucune valeur propre à Univers Guitare n'est imposée aux autres sites. Base : `main` à `7c3c0f3` (P3 1.4.0 publiée le 9 décembre 2026). Branche : `feat/seo-stats-1-4-1`.

Numérotation : patch 1.4.1 (règle de Marc : pas de saut de mineure pour un lot ordinaire). Le moteur change de `VERSION`, ce qui déclenche aussi le rattrapage des `desc.csv` des modules livrés (`BundledModuleSynchronizer`).

## Constats vérifiés en production le 10 décembre 2026 (navigateur intégré, sans connexion)

- `news.html` répond 404 (module Actualités désactivé sur Univers Guitare), mais `news-page-1.html`, `news-page-2.html`… répondent **200**, `index,follow`, sans canonical ni contenu. C'est la vraie cause du signalement Search Console : des pages vides indexables, pas un oubli de canonical. Quand le module est actif, le code pose déjà le canonical demandé (page 1 → `news.html`, pages suivantes → elles-mêmes).
- Les 60 premières adresses du sitemap ont toutes une `og:image` : l'image de partage par défaut du site (réglage `seo_default_image`, P3 1.3.2) est déjà renseignée en production. Le constat « 163 articles sans og:image » est antérieur ; seule reste à faire l'image par rubrique.
- 18 adresses du sitemap finissent en `-html.html` (conservées, décision existante).

## Point 3 — pagination des actualités (cause : routage)

`Request::routeArguments()` découpe `news-page-N` en segments même quand le module est inactif ; `Application::render()` ne passe alors plus par la résolution qui produit `__not_found`.

- `Application::render()` : si `requestedArguments[0]` vaut `news` et que `news` n'est pas dans les modules actifs, remplacer par `['__not_found']` (même chose pour `news-rss`, `news-preview-…`).
- Module actif : canonical existant gardé (page 1 → `news.html`, suivantes → elles-mêmes), conforme à la demande.
- Test : `tools/smoke_test_routing_menu.php` ou nouveau test — module désactivé : `news-page-1.html` → 404 + `noindex` ; module actif : page 1 canonical `news.html`, page 2 canonical `news-page-2.html`, page au-delà du nombre de pages → 404.

## Point 4 — slugs « -html »

Dans `Slugger`, nouvelle méthode `withoutHtmlSuffix()` (retire `-html`, `-htm` répétés en fin ; repli si vide). Appliquée **seulement** quand le slug saisi diffère du slug déjà enregistré : un article existant en `-html` garde son adresse à chaque enregistrement (le formulaire renvoie le slug actuel). Concerne articles, catégories et actualités (`NewsAdminController`, `ArticleAdminController`). Test : création → slug nettoyé ; modification d'un article existant en `-html` → inchangé.

## Point 1 — provenance (module Statistiques 2.2.0)

1a. `utm_source`, `utm_medium`, `utm_campaign` lus sur la première page vue (déjà le cas pour `utm_source` : la provenance n'est comptée qu'au premier passage du visiteur du jour). Valeur combinée « source / campagne » (ou « source / support » si pas de campagne), comptée sous `kind = 'utm'`. La page reste identifiée par son canonical : les utm ne créent pas de pages distinctes (déjà vrai, à garder sous test).

1b. Nouvelle catégorie `social` (« Réseau social ») dans `TrafficSources` : hôtes facebook.com, l.facebook.com, m.facebook.com, lm.facebook.com, instagram.com, l.instagram.com, t.co, x.com, twitter.com, linkedin.com, lnkd.in, pinterest.*, reddit.com, youtube.com, tiktok.com, threads.net, bsky.app (Mastodon écarté : trop d'instances). Sans référent : `fbclid` dans l'adresse, ou signature `FBAN|FBAV|FB_IAB|FBIOS|Instagram` → `social` avec réseau « Facebook » / « Instagram ». Le réseau est compté sous `kind = 'social'`. Ne pas conserver la valeur de `fbclid`.

1c. L'accès direct se scinde : `direct-app` (« Application ou réseau social probable ») quand la signature trahit un navigateur intégré sans réseau identifié (`; wv)` Android, `Line/`, `WhatsApp`, `Snapchat`, `Pinterest`, `LinkedInApp`, `Twitter`, `GSA/` iOS) ; sinon `direct` (« Inconnu »). Les anciennes données `direct` restent affichées sous « Inconnu ».

Écran : `templates/dashboard.tpl` — ajouter les lignes, libellés dans `lang/fr.php` et `lang/en.php`. Export CSV : nouvelles valeurs `kind` documentées. Tests : `tests/smoke_test_sources_and_robots.php` étendu.

## Point 2 — trafic automatisé probable (module Statistiques 2.2.0)

- `analytics_v2_seen` reçoit les colonnes `views` (numeric, 0), `first_at`, `last_at` (text) et `flagged` (0/1) : `desc.csv` modifié, rattrapé par `BundledModuleSynchronizer` grâce au changement de `VERSION`. Test partant d'une base 1.4.0.
- À chaque page vue d'un « lecteur », incrémenter le compteur de son empreinte du jour. Seuils (réglages du module, panneau `insights` du `desc.xml`) : 50 pages par jour, ou 20 pages à moins de 5 s d'intervalle moyen. Au franchissement : retirer de `analytics_v2_daily` ses pages vues déjà comptées et le visiteur, les reporter dans `kind = 'automated'` ; les pages suivantes vont directement là. Les compteurs par article (`analytics_pages`, qui alimentent l'Accueil) sont décrémentés de la même façon pour ce visiteur si c'est simple ; sinon, les pages suivantes au seuil cessent d'y être comptées (à décider au code, documenter).
- Écran : ligne « Trafic automatisé probable » par jour, à part des totaux.
- Journal technique (`application_logs`, déjà purgé selon sa durée) : pour une empreinte signalée, une entrée à la fermeture du jour ou au franchissement : heure de début, heure de fin, nombre de pages, les 20 premières pages dans l'ordre. Pas d'adresse IP, pas de signature complète (catégorie seulement). **Point de vigilance** : l'ordre de parcours n'est gardé que pour les empreintes signalées ; ce stockage doit être limité (20 pages) et cité dans le README du module.

## Point 5 — IndexNow (moteur)

- `src/Seo/IndexNow.php` : clé de 32 caractères hexadécimaux, générée à l'activation, stockée dans la configuration (`seo_indexnow_key`) et écrite dans `<clé>.txt` à la racine du site. Si la racine n'est pas inscriptible : message clair dans le panneau, IndexNow reste inactif.
- Réglage `seo_indexnow` (non par défaut sur une installation neuve) dans le panneau Référencement de `SettingsCatalog` (page et assistant), avec texte d'aide pour tous publics.
- Déclenchement : publication, modification d'un contenu publié, dépublication (l'URL renvoie alors 404, ce qui est attendu par IndexNow) — articles et actualités. Un point d'accroche commun, pas d'appel dans chaque contrôleur si l'évitement est possible.
- Ne pas ralentir l'éditeur : l'URL est mise en file (table `indexnow_queue`, migration 15 dans `Migrator`), puis envoyée après la réponse (`fastcgi_finish_request()` quand disponible, sinon à la requête d'administration suivante), délai réseau 3 s, une seule tentative par passage, trois au total. Regroupement : une URL n'est envoyée qu'une fois par 10 minutes.
- Point d'envoi : `https://api.indexnow.org/indexnow` (partagé entre Bing, Yandex, Seznam, Naver…). Journal : table ou `application_logs` (date, URL, code HTTP) visible dans « Santé du site » ou le panneau Référencement (20 derniers envois).
- Tests : file, regroupement, écriture de la clé, absence d'envoi si réglage désactivé, aucune requête réseau réelle en test (client HTTP injectable).

## Point 6 — image par défaut par rubrique (module Articles)

- Le niveau « site » existe (P3 1.3.2) et est rempli sur Univers Guitare.
- `article_categories` reçoit `share_image` (text, null) : `desc.csv` + rattrapage. Formulaire de catégorie : champ image (même sélecteur que l'image du site). Ordre de repli dans `PageMetadata` : image propre de l'article → média de partage → première image du texte → image de la rubrique (puis de la rubrique parente) → image du site. Même repli pour `twitter:image` (déjà dérivé de la même valeur).
- Test : article sans image dans une rubrique illustrée → og:image de la rubrique ; rubrique sans image → image du site.

## Ordre de réalisation

3, 4, 1a, 1b, 1c, puis 5, 6, 2. Chaque point : test, notes de version, documentation de l'administrateur (`default-content.json` si un parcours change), ROADMAP.

## Validation

`P3_DEVELOPMENT_VALIDATION=1 php tools/validate_release.php` (code de retour vérifié), `php tools/smoke_test_home_http.php`, `php tools/smoke_test_install_routes.php`, CI de la branche par `workflow_dispatch`, puis test du canapé de Marc sur XAMPP. Contrôle public après installation : `news-page-1.html` en 404, og:image d'un article sans image.
