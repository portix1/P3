# Contrat d'extension — panneaux de réglages (P3 1.4.0)

Ajout du 8 décembre 2026 au contrat d'extension, demandé par Marc : un module déclare lui-même ses réglages, et l'**assistant de configuration** les reprend. C'est un ajout facultatif qui ne casse rien : le numéro du contrat reste `1` (`ModuleManifest::EXTENSION_CONTRACT`), un module sans déclaration fonctionne comme avant, et un moteur plus ancien qui rencontre l'élément `<SettingsPanels>` l'ignore.

## Ce qu'un module déclare

Un élément `<SettingsPanels>` dans `desc.xml`, à côté de `<AdminNavigation>` :

```xml
<SettingsPanels>
    <Panel id="audience" kind="settings" file="insights" page="Admin-insights-settings.html" icon="chart-bar">
        <Setting name="mode" type="choice" options="daily,off" default="off" />
        <Setting name="robots" type="toggle" storage="int" default="1" />
        <Setting name="analytics_days" key="analytics_retention_days" type="number" min="30" max="3650" default="730" />
    </Panel>
</SettingsPanels>
```

Ne pas confondre avec l'élément `<Settings>` déjà existant, qui liste les **fichiers** de réglages (`var/sys/*.json`) que le module possède.

### Le panneau (`<Panel>`)

| Attribut | Rôle |
| --- | --- |
| `id` | identifiant local (`a-z`, chiffres, tiret bas). L'identifiant complet est `<préfixe>_<id>` (par exemple `insights_audience`) |
| `kind` | `settings` (des champs que P3 génère, c'est le défaut) ou `editor` (un écran propre au module, que l'assistant ne remplace pas : il l'explique et y renvoie) |
| `file` | fichier de réglages où écrire (`settings` seulement). Par défaut le préfixe du module ; il doit faire partie des fichiers que le module possède |
| `page` | page complète du module (`Admin-….html`), vers laquelle renvoie le bouton « Ouvrir la page » d'un écran d'information ; obligatoire pour `editor` (depuis 1.4.3, « Voir tous les réglages » reste dans l'assistant) |
| `store` | facultatif : fichier PHP du module (`src/….php`) qui lit et écrit les réglages quand ils ne sont pas dans un fichier `var/sys/*.json` (base de données…). Il retourne `['read' => fn (PDO $pdo, string $root): array, 'write' => fn (PDO $pdo, string $root, array $valeurs): void, 'validate' => fn (array $valeurs): array]` ; `validate`, facultatif, rend les erreurs par nom de champ (clés de message) avant toute écriture. Exemples : Accueil et Partage social |
| `icon`, `order` | icône ; ordre de l'assistant. Ordre de mise en route : identité 10, apparence 20, modules 30, messagerie 40, modules livrés 110 à 170, autres modules 180 et suivants (défaut), référencement 190, personnes 300, santé 400, mises à jour 410 |

### Le réglage (`<Setting>`)

`name` (nom du champ de formulaire), `key` (clé de stockage, si elle diffère du nom), `type` (`text`, `textarea`, `email`, `url`, `number`, `choice`, `choices` (plusieurs cases à cocher, valeur « a,b »), `toggle`, `image`), `default`, `options` (pour `choice` et `choices`, valeurs séparées par des virgules), `min`, `max`, `maxlength`, `pattern`, `required`, `advanced` (reste replié, absent de l'assistant), `filters` (`striptags`, `rtrim_slash`, `ltrim_at`), `wide`, `rows`, `placeholder`, `storage` (`int` : une case à cocher s'enregistre en 0/1 au lieu de vrai/faux), `defaultlabel` (clé d'un texte traduit qui sert de valeur par défaut).

## Les textes

Quatre textes par réglage et deux par panneau, dans `lang/settings.<langue>.php` du module (un fichier qui renvoie un tableau ; jamais chargé par le site public) :

- `setting_<préfixe>_<nom>_label` : libellé du champ ;
- `setting_<préfixe>_<nom>_question` : la question posée par l'assistant ;
- `setting_<préfixe>_<nom>_help` : une phrase d'aide ;
- `setting_<préfixe>_<nom>_teaching` : le texte didactique (à quoi ça sert, un exemple, quoi faire si l'on hésite), en paragraphes séparés par une ligne vide ;
- `setting_<préfixe>_<nom>_option_<valeur>` : libellé d'une option de `choice` ;
- `setting_panel_<id complet>_title` et `_intro` : titre et introduction du panneau.

Le vocabulaire reste neutre (règle d'AGENTS.md) : ni « association » ni « bénévole ».

## Ce que le contrôle de conformité refuse

Avant installation (`ModuleConformity`) : une déclaration invalide (identifiant, genre de panneau, type, motif, page hors administration, réglage déclaré deux fois, panneau `editor` qui porte des réglages) ; un panneau qui écrit dans un fichier que le module ne possède pas ou dans un fichier du moteur ; un réglage qui porte le nom d'un champ du moteur ; plus de 4 panneaux ou plus de 40 réglages. Des textes absents ne refusent rien : un avertissement, et les libellés retombent sur le nom du réglage.

## Ce que cela ne change pas

Un module garde sa page de réglages : P3 ne la remplace pas. La déclaration sert à l'assistant et à la documentation. Pour qu'elles ne divergent pas, `tools/smoke_test_module_settings_declaration.php` vérifie, pour chaque module livré qui déclare des panneaux, que les champs et les clés de stockage déclarés sont ceux que sa page lit et écrit. L'assistant n'écrit que dans le fichier de réglages du module, en conservant les clés que le module garde pour lui.

## Modules livrés qui déclarent des panneaux

Contact, Statistiques, Protection des contenus, Affiliation (réglages générés, fichier `var/sys`) ; Accueil (tirage), Partage social et Articles (menu et affichage) : réglages générés, attribut `store`. Aucun module livré n'utilise plus `editor`. L'ordre des réseaux du Partage social se règle sur sa page ; l'assistant garde l'ordre existant et ajoute les nouveaux réseaux à la suite.
