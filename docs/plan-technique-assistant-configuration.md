# P3 — Plan technique : assistant de configuration et déclaration unique des réglages

État au 8 décembre 2026. Cadrage et décisions de Marc des 7 et 8 décembre 2026. Ce document dit comment le coder ; il ne change rien tout seul. Prérequis : le lot 1 de la 1.4.0 (rôles, invitations, mode intervention), branche `feat/lot1-roles`, en attente du test du canapé.


## 0. Ce qui a été réellement codé (8 décembre 2026, validé par Marc)

Ce plan a guidé le codage ; voici où la réalisation s'en écarte ou le précise. En cas d'écart, cette section fait foi.

- **Déclaration** : `src/Configuration/` (SettingDefinition, SettingsPanel, SettingsCatalog, SettingsForm, SettingsStore, ConfigurationAssistant). Un module déclare ses panneaux dans `<SettingsPanels>` de son `desc.xml` ; le numéro du contrat d'extension ne change pas (ajout compatible), détails dans [contrat-extension-1-2.md](contrat-extension-1-2.md). Identifiants `<préfixe>_<id>` ; seule une collision de **nom** de champ avec le moteur est refusée ; textes dans `lang/settings.<langue>.php`.
- **Pages des modules conservées** : elles ne sont pas générées depuis la déclaration ; un test garde la cohérence entre les deux.
- **Types ajoutés** : `choices` (plusieurs cases, valeur « a,b ») ; attribut de panneau `store` (fichier PHP du module qui lit et écrit des réglages hors `var/sys`, par exemple en base : Accueil, Partage social).
- **Ordre de mise en route** (retour du test du canapé) : identité, apparence, modules, messagerie, réglages des modules (110 à 180), référencement, personnes, santé, mises à jour.
- **On ne quitte pas l'assistant** (retour du test) : modules à cocher, réglages de l'Accueil, du Partage social et de l'affichage des articles, invitation d'une personne, résumé de la santé du site avec vérification, état des mises à jour, tout appliqué au récapitulatif. Restent sur leur page : envoi et suppression définitive d'un module, installation d'une mise à jour, ordre fin des réseaux sociaux.
- **Mode intervention** (retour du test) : le mot de passe se tape dans le récapitulatif même ; les menus de la Configuration s'ouvrent sans le mode, leurs pages de réglages restent protégées.
- **Non fait** : vignettes d'aperçu des thèmes dans l'assistant.

## 1. Ce que Marc a demandé, et ce qu'il a tranché

- **Un assistant de configuration** qui prend l'administrateur par la main : des panneaux qui se suivent, tous les paramètres préremplis, des cases à cocher pour les options, et surtout un texte très didactique pour expliquer chaque paramètre.
- **Il reprend chaque panneau actuel de la Configuration**, thèmes et modules compris (décision du 8 décembre).
- **Il ne se substitue pas à la configuration classique.** Les pages restent, et l'assistant est utilisable à tout moment, pas seulement à l'installation, en préremplissant les champs avec la configuration en cours.
- **Chaque module déclare lui-même ses panneaux**, comme il déclare déjà ses entrées de menu (décision du 8 décembre).
- **Déclaration unique** : un réglage est décrit à un seul endroit, d'où se construisent la page complète et l'écran d'assistant (décision du 8 décembre). C'est ce qui garantit dans le temps que les deux ne divergent pas.
- **Mode intervention** : demandé seulement au moment d'enregistrer, à l'écran du récapitulatif, et non à l'entrée de l'assistant (décision du 8 décembre). L'assistant ne modifie rien avant, donc rien ne justifie de faire courir un compte à rebours pendant qu'on réfléchit.
- **Vocabulaire** : P3 s'adresse à tous les publics ; ni « association » ni « bénévole » (règle inscrite dans AGENTS.md le 8 décembre).
- L'assistant passe **avant le lot 2** (« Que voulez-vous faire ? »).
- Maquette validée : [Design](https://claude.ai/artifact/5bCxuf4HVzuDbwUmnB4vLq), 13 écrans sur 19 panneaux recensés.

## 2. Le problème à résoudre

Un réglage du moteur existe aujourd'hui à quatre endroits : la liste des champs et la validation dans `includes/config.php`, le champ et son aide dans un gabarit `var/admin/templates/config-*.tpl`, les libellés dans `var/lang/fr.php`, la valeur par défaut dans `SiteConfiguration::DEFAULTS`. Pour un module : son `config.php`, son `templates/settings.tpl`, son `lang/fr.php`, et ses défauts en dur.

Écrire un assistant par-dessus cet état ajouterait un cinquième endroit. Un réglage ajouté dans une page n'apparaîtrait pas dans l'assistant, et rien ne le signalerait. D'où la déclaration unique.

## 3. Une déclaration de réglage

`src/Configuration/SettingDefinition.php`, objet immuable construit depuis un tableau :

| Champ | Rôle |
| --- | --- |
| `name` | nom du champ dans le formulaire (`conftitle`, `site_url`) |
| `key` | clé de stockage, quand elle diffère du nom du champ (voir § 9) |
| `type` | `text`, `textarea`, `email`, `url`, `number`, `choice`, `toggle`, `image`, `theme` |
| `default` | valeur par défaut |
| `options` | pour `choice` : liste de valeurs, ou nom d'un fournisseur (`languages`, `pages`) |
| `min`, `max` | pour `number` |
| `pattern` | contrôle supplémentaire (le compte X : `^[A-Za-z0-9_]{1,15}$`) |
| `required` | obligatoire ou non |
| `advanced` | vrai : le réglage reste replié dans la page et absent de l'assistant |
| `panel` | identifiant du panneau auquel il appartient |
| `labels` | les quatre clés de traduction ci-dessous |

Quatre textes par réglage, et c'est là que se joue la demande de Marc :

- `label` — le libellé court du champ, dans la page comme dans l'assistant (« Adresse du site »).
- `question` — la question de l'assistant, quand elle éclaire mieux que le libellé (« Ce que voit un visiteur qui arrive » pour `defpage`). Absente : on reprend `label`.
- `help` — une phrase sous le champ, affichée dans les deux.
- `teaching` — le texte didactique : à quoi ça sert, un exemple, et quoi faire si on hésite. Affiché en entier dans l'assistant, et replié dans la page sous un « En savoir plus ».

Les textes didactiques sont longs. Les mettre dans `var/lang/fr.php` (57 ko aujourd'hui) le ferait charger sur chaque page publique pour rien : ils vont dans `var/lang/fr-settings.php`, chargé seulement par l'administration. Convention de clés : `setting_<name>_label`, `_question`, `_help`, `_teaching` ; pour un module, préfixées par son identifiant.

## 4. Un panneau

`src/Configuration/SettingsPanel.php` : `id`, `title`, `intro`, `icon`, `order`, `owner` (vide pour le moteur, sinon l'identifiant du module), et `kind` :

- `settings` — le cas général : une liste de `SettingDefinition`, rendue automatiquement.
- `theme` — le choix de l'apparence : le catalogue des thèmes avec vignettes. Le réglage derrière reste `templ`.
- `modules` — l'écran « quelles fonctions » : lit la table `modules` et écrit les activations.
- `check` — lecture seule : « le site est-il à jour », « santé du site ».
- `editor` — un éditeur de structure que l'assistant ne remplace pas (le menu du site) : l'écran explique et renvoie à la page, en attendant le lot 4.
- `action` — un écran qui agit tout de suite plutôt que d'attendre le récapitulatif (inviter les premières personnes, envoyer un e-mail d'essai).

Les panneaux `settings` ne demandent aucun code : seulement des déclarations. Les cinq autres sortes ont chacune une classe de rendu dédiée.

## 5. Où vivent les déclarations

- **Moteur** : `src/Configuration/SettingsCatalog.php`, en PHP. Typé, testable, aucun parsing.
- **Modules** : dans leur `desc.xml`, à côté de `<Item>` que lit déjà `ModuleManifest`. Un format de données, pas du PHP : le contrôle de conformité (`ModuleConformity`) peut le vérifier avant installation, et un module tiers ne décide de rien d'autre que de ses propres réglages.

`SettingsCatalog::all()` fusionne le moteur et les modules installés et activés, dans l'ordre des panneaux. C'est la seule source pour les pages, pour l'assistant, et pour la documentation.

## 6. Contrat d'extension 1.2

Ajout de `<Settings>` dans `desc.xml`, et `extension_contract` passe à 2 :

```xml
<Settings>
  <Panel id="insights" label="insights_settings" icon="chart-bar">
    <Setting name="mode" type="choice" options="daily,off" default="off" />
    <Setting name="robots" type="toggle" default="0" />
    <Setting name="analytics_days" type="number" min="30" max="1825" default="365" />
  </Panel>
</Settings>
```

Règles, vérifiées par `ModuleConformity` (refus avant installation) :

- Un module ne déclare que des réglages de son propre préfixe : un `<Setting>` dont le nom collide avec un réglage du moteur ou d'un autre module est refusé, comme pour les tables et les fichiers de réglages.
- `type` doit être l'un des types connus ; `min`/`max`/`options` cohérents avec le type.
- Au plus 40 réglages et 4 panneaux par module, pour qu'un module ne puisse pas noyer l'assistant.
- Les quatre clés de traduction doivent exister dans le `lang/<défaut>.php` du module. Manquantes, c'est un avertissement, pas un refus : le module reste installable, les textes retombent sur le nom du réglage.

Un contrat 1.1 reste accepté : un module sans `<Settings>` garde sa page de réglages actuelle, qui continue de fonctionner. La migration des sept modules livrés est progressive, module par module.

Pas de migration de base de données : les réglages de module vivent dans `var/sys/<module>.json` via `PortixSettings`, et un réglage absent prend sa valeur par défaut. La règle du projet sur les `desc.csv` et `BundledModuleSynchronizer` ne s'applique donc pas ici — les déclarations sont lues à chaud.

## 7. Le moteur de formulaire commun

`src/Configuration/SettingsForm.php`, utilisé par les pages **et** par l'assistant :

- `rows(array $definitions, array $values, string $context)` : les lignes à afficher. `$context` vaut `page` ou `wizard` et décide seulement du texte employé (`label` ou `question`) et de l'état replié ou non du `teaching`.
- `validate(array $definitions, array $post)` : renvoie les valeurs propres et les erreurs par champ, selon le type, `pattern`, `required`, `min`/`max`. La validation vit là, et plus dans `includes/config.php`.
- `apply(array $values)` : écrit, par `SiteConfiguration::update()` pour le moteur et `PortixSettings::write()` par module, en une seule passe.

Tout est dans `src/`, `includes/` et `var/admin/` : la règle permanente sur les thèmes est respectée, les sites existants reçoivent le tout par mise à jour du moteur.

## 8. L'assistant

- Adresses : `Admin-assistant.html` (écran d'accueil et sommaire) et `Admin-assistant-<panneau>.html` (un écran par panneau). L'entrée directe que Marc demande découle de ces adresses : on peut ouvrir n'importe quel écran sans parcourir les précédents.
- État : `$_SESSION['config_wizard']` = `{answers, visited, started_at}`. Rien en base, rien dans les fichiers de réglages avant le récapitulatif. Si la session expire, les réponses non enregistrées sont perdues : l'écran d'accueil le dit, et le récapitulatif affiche depuis quand l'assistant est ouvert.
- Préremplissage : chaque écran lit les valeurs en cours par `SettingsCatalog`, puis les écrase par la réponse déjà donnée dans la session, s'il y en a une. Un site déjà réglé voit donc sa configuration, un site neuf voit les valeurs par défaut.
- Récapitulatif : seuls les réglages dont la réponse diffère de la valeur en cours. Un seul réglage changé donne une seule ligne.
- Enregistrement : `PortixSecurity::requireIntervention()` au moment du POST du récapitulatif, et pas avant. Le mot de passe est demandé dans le pied de ce même écran. Le journal reçoit `config_wizard.applied` avec la liste des réglages touchés.
- Les écrans `action` (invitations, e-mail d'essai) agissent immédiatement et le disent : un e-mail envoyé ne s'annule pas. Ils ne demandent pas le mode intervention, pas plus que les mêmes actions ailleurs dans l'administration.
- Les pages de Configuration gagnent un lien « Me guider » vers l'écran d'assistant du même panneau, et chaque écran d'assistant un lien « Voir tous les réglages » (depuis 1.4.3 : une page de l'assistant qui liste tous les réglages, sans en sortir ; décision de Marc du 11 décembre 2026). Les deux sens, pour que l'assistant ne soit jamais un passage obligé.

## 9. Pièges relevés dans le code existant

- **Les clés de stockage ne sont pas les noms des champs.** `SiteConfiguration` stocke `title`, `lang`, `defaultpage`, `template`, là où les formulaires envoient `conftitle`, `langage`, `defpage`, `templ`. `includes/config.php` fait aujourd'hui la correspondance dans un tableau `$fieldConfig`. La déclaration doit porter les deux (`name` et `key`), sinon la compatibilité casse à la première écriture. Test à écrire en premier.
- **Les gabarits ont des particularités** que le gabarit unique ne doit pas écraser : le sélecteur de thème avec ses vignettes, le bouton d'e-mail d'essai, l'aperçu des résultats de recherche. Un panneau peut donc déclarer un gabarit partiel additionnel, inséré avant ou après ses champs.
- **La réécriture des quatre pages `config-*` est le vrai coût.** Elles deviennent un seul `config-panel.tpl` qui boucle sur les lignes produites. À iso-fonctionnalité visible, plus les textes didactiques.
- **`includes/config.php` maigrit** : plus de `$sectionFields` ni de validation en dur, mais un appel au catalogue et au formulaire.

## 10. Les lots et l'ordre

| Lot | Contenu | Livrable seul |
| --- | --- | --- |
| A | `SettingDefinition`, `SettingsPanel`, `SettingsCatalog` pour le moteur, `SettingsForm`, refonte des quatre pages `config-*` sur ce socle, textes didactiques dans les pages | oui, sans aucun assistant |
| B | Contrat d'extension 1.2, `<Settings>` dans `desc.xml`, contrôle de conformité, migration des sept modules livrés | oui |
| C | L'assistant : parcours, sommaire, entrée directe, session, récapitulatif, mode intervention à l'enregistrement | oui |
| D | Panneaux `theme`, `modules`, `check`, `editor`, `action`, et la fiche de passation | oui |

Le lot A est le socle : il améliore déjà les pages existantes sans assistant, ce qui permet de le publier et de le faire tester avant d'aller plus loin. Le lot B rend l'assistant extensible. Les lots C et D le livrent.

**À décider par Marc** : la numérotation. Trois possibilités. Publier la 1.4.0 dès le lot 1 testé, puis l'assistant en 1.5.0 : la plus sobre et la plus rapide à mettre entre les mains des utilisateurs. Garder tout dans une 1.4.0 qui attend les lots A à D : cohérent, mais la publication s'éloigne de plusieurs semaines. Ou publier le lot A dans la 1.4.0 avec le lot 1, puisqu'il améliore les pages actuelles, et l'assistant en 1.5.0.

## 11. Tests

- `tools/smoke_test_settings_catalog.php` : correspondance `name` ↔ `key` dans les deux sens sur les quatorze réglages du moteur ; une écriture par le formulaire produit exactement le même fichier `var/sys/config.json` qu'une écriture par l'ancienne page ; un réglage déclaré sans traduction retombe sur son nom.
- `tools/smoke_test_settings_form.php` : validation par type, `pattern`, `required`, bornes ; un champ absent du POST n'écrase pas la valeur en cours ; une erreur sur un champ n'enregistre rien du panneau.
- `tools/smoke_test_module_settings_declaration.php` : un module qui déclare un réglage du moteur est refusé ; un réglage d'un autre module est refusé ; au-delà de 40 réglages, refus ; un module en contrat 1.1 reste installable et garde sa page.
- `tools/smoke_test_config_wizard.php` (HTTP) : l'assistant est accessible sans le mode intervention ; aucun fichier de réglages n'est touché avant le récapitulatif ; le POST du récapitulatif sans le mode renvoie à l'écran du mot de passe ; avec le mode, il écrit exactement les réglages annoncés et rien d'autre ; l'entrée directe à un écran isolé ne touche que son réglage ; une session expirée ne perd rien de la configuration en cours.
- `tools/test_home_browser.cjs` : les quatre pages `config-*` refondues, à 1280, 375 et 320 px, et le parcours de l'assistant du premier écran au récapitulatif.
- Test du canapé par Marc avant chaque fusion : un administrateur qui n'a jamais vu P3 règle le site de bout en bout, puis revient changer un seul réglage.

## 12. Ce qui reste ouvert

- Les six panneaux de la maquette non dessinés : Articles, Contact, Partage social, Affiliation, le menu du site. Mêmes gabarits ; à dessiner sous Sonnet avant de coder le lot D.
- Le panneau du menu du site dépend du lot 4 (« menu par choix ») : d'ici là, panneau `editor`.
- `AGENTS.md` et son « Organisation obligatoire du back-office » restent à réviser avec Marc avant le lot 2, point déjà ouvert depuis le 7 décembre.
