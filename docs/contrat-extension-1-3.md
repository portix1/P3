# Contrat d'extension 1.3 — réglages pré-enregistrés (P3 1.5.0)

Ajout de décembre 2026, compatible avec les contrats 1.1 et 1.2 : un module 1.2 continue de fonctionner, simplement avec le mot de passe demandé à chaque enregistrement de ses réglages.

## Ce qui change pour un module

Depuis P3 1.5.0, consulter la Configuration est libre et chaque envoi qui la modifie est confirmé par le mot de passe de l'administrateur (jeton à usage unique, `Admin-confirm.html`). Les réglages, eux, sont **pré-enregistrés** : enregistrer un formulaire de réglages ne change rien sur le site, la modification attend dans le récapitulatif (`Admin-config-pending.html`) et s'applique d'un seul coup, avec le mot de passe, à la validation.

### 1. Déclarer le panneau (inchangé) et son envoi (`draft`)

Le panneau reste déclaré dans `<SettingsPanels>` (contrat 1.2). Le nouvel attribut facultatif `draft="champ=valeur"` désigne l'envoi qui ne fait que mettre en attente :

```xml
<Panel id="audience" kind="settings" file="insights" page="Admin-insights-settings.html" icon="chart-bar" draft="insights_action=settings">
```

Sur la page `Admin-insights-settings.html`, un envoi dont le champ `insights_action` vaut `settings` n'est plus soumis au mot de passe par le moteur ; tout autre envoi de la même page (vider des données, par exemple) le reste. Sans `draft`, tout envoi de la page demande le mot de passe, et le contrôle de conformité l'indique par un avertissement ; `draft="password"` dit que c'est un choix du module (le mot de passe à chaque enregistrement), sans avertissement.

### 2. Ne plus écrire soi-même : `SettingsPage`

Dans sa page de réglages, le module n'appelle plus `PortixSettings::write()` : il confie l'envoi à `Portix\Configuration\SettingsPage`.

```php
$page = \Portix\Configuration\SettingsPage::open('insights_audience', $user->pseudo(), dirname(__DIR__, 3),
    $modules, $configuration, $database->connection(), $repositories->modules(), $CONFIG, $_LANG ?? []);

if ($_POST['insights_action'] === 'settings') {
    if ($page->record($_POST) !== []) { throw new RuntimeException($translator->text('insights_invalid_settings')); }
    $message = $translator->text('config_pending_saved');
}
$shown = $page->overlay($settings); // valeurs en vigueur, remplacées par ce qui est en attente
```

`record()` contrôle les champs d'après la déclaration (types, bornes, obligatoire), met en attente ceux qui changent et renvoie les erreurs par champ. Les noms des champs du formulaire sont les attributs `name` des `<Setting>`. Une case à cocher doit être précédée d'un champ caché de valeur `0`, sinon une case décochée n'est pas envoyée.

Le formulaire porte l'attribut `data-p3-draft` pour que la fenêtre de mot de passe ne s'ouvre pas à l'enregistrement.

### 3. Les autres formulaires d'une page de la Configuration

Un formulaire qui fait autre chose qu'un réglage est une action sensible : il est confirmé automatiquement (règle par défaut du moteur). Le module peut nommer l'action (`data-p3-confirm="monmodule.action"`) et la vérifier côté serveur avec `PortixSecurity::requireConfirmation($user, 'monmodule.action')`. Une requête en arrière-plan qui modifie la Configuration doit d'abord obtenir un jeton par `P3Confirm.request(action)` et l'envoyer dans `p3_confirm`.

### 4. Activer et désactiver un module

L'activation d'un module tiers est pré-enregistrée comme un réglage (panneau `modules`) ; celle d'un module livré avec le moteur garde le mot de passe pour cet envoi.

### 5. Anciennes fonctions

`PortixSecurity::requireIntervention()` et `interventionIsOpen()` restent comme alias dépréciés dans les versions 1.5.x : le premier appelle `requireConfirmation($user, 'config.post')`, le second renvoie toujours `false`. Retrait annoncé pour la 1.6.

### 6. Ajouter une section au formulaire d'article (P3 1.5.1)

Un module peut ajouter sa propre section au formulaire d'un article. Il la déclare dans son `desc.xml` :

```xml
<ArticleEditorSection>article-editor.php</ArticleEditorSection>
```

Le fichier reçoit `$pdo`, `$translator` (textes du moteur et du module) et `$moduleDirectory`, et renvoie un objet qui implémente `Portix\Module\ArticleEditorSection` : `render()` (HTML déjà échappé, saisie conservée après un envoi refusé), `validate()` (refus par une `RuntimeException` dont le message est une clé du module, avant tout enregistrement), `save()` (dans la transaction de l'article) et `message()` (texte d'une clé). La section s'affiche pour toute personne qui peut modifier l'article, rédacteur compris : un module qui réserve une partie aux administrateurs le vérifie lui-même (`$user->isAdmin()`). Un envoi qui ne contient pas la section (ancien gabarit, sauvegarde automatique) ne doit rien changer : la section envoie un champ caché qui signale sa présence. Seuls les modules activés sont chargés ; une section défaillante est journalisée et ignorée, elle n'empêche jamais d'écrire.

Premier usage : Affiliation 1.1.7, « Produits affiliés » (choisir et ordonner les produits du catalogue présentés à la fin de l'article).

## Modules livrés convertis en 1.5.0

Messagerie (Contact), Statistiques, Produits recommandés, Accueil (Réglages), Articles (menu et affichage), Corbeille et historique. **Partage social** n'est pas converti : son formulaire range les moyens de partage dans un ordre choisi, ce qu'un panneau déclaratif ne sait pas encore exprimer ; il demande le mot de passe à chaque enregistrement.
