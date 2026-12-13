<?php
declare(strict_types=1);

namespace Portix\Configuration;

use PDO;

/**
 * Réglages pré-enregistrés (P3 1.5.0, décision B1) : une modification d'un réglage n'est pas écrite, elle
 * attend d'être validée avec le mot de passe, avec les autres, depuis un récapitulatif. Chaque
 * administrateur a ses propres modifications en attente (table config_pending, migration 18) ; elles
 * survivent à la déconnexion. Cette classe ne lit ni n'écrit les fichiers de réglages : elle passe par
 * SettingsForm (contrôle des valeurs) et SettingsStore (écriture), comme l'assistant de configuration.
 */
final class PendingSettings
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function count(string $account): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM config_pending WHERE account = :account');
        $statement->execute(['account' => $account]);
        return (int) $statement->fetchColumn();
    }

    /** @return array<string, array<string, string>> valeurs saisies en attente, par panneau puis par nom de champ */
    public function drafts(string $account): array
    {
        $statement = $this->pdo->prepare('SELECT panel, setting_name, value FROM config_pending WHERE account = :account ORDER BY id');
        $statement->execute(['account' => $account]);
        $drafts = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $drafts[(string) $row['panel']][(string) $row['setting_name']] = (string) $row['value'];
        }
        return $drafts;
    }

    /** @return array<string, string> */
    public function draftFor(string $account, string $panelId): array
    {
        return $this->drafts($account)[$panelId] ?? [];
    }

    /** @return array<string, array<string, string>> valeur en vigueur au moment de la première saisie, par panneau puis par champ */
    public function bases(string $account): array
    {
        $statement = $this->pdo->prepare('SELECT panel, setting_name, base_value FROM config_pending WHERE account = :account');
        $statement->execute(['account' => $account]);
        $bases = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $bases[(string) $row['panel']][(string) $row['setting_name']] = (string) $row['base_value'];
        }
        return $bases;
    }

    /**
     * Contrôle les champs envoyés par la page d'un panneau et met en attente ceux qui changent ; un champ
     * remis à sa valeur actuelle quitte l'attente. Rien n'est écrit dans les réglages.
     *
     * @param array<string, mixed> $post
     * @param array<string, mixed> $config valeurs en cours du panneau, par clé de stockage
     * @return array{errors: array<string, string>, draft: array<string, string>, pending: int}
     */
    public function record(string $account, SettingsPanel $panel, SettingsForm $form, array $post, array $config): array
    {
        $result = $form->validate($panel->settings, $post, $config);
        if ($result['errors'] !== []) {
            return ['errors' => $result['errors'], 'draft' => $result['draft'], 'pending' => $this->count($account)];
        }
        $now = gmdate('Y-m-d H:i:s');
        foreach ($panel->settings as $definition) {
            if (!array_key_exists($definition->name, $result['draft'])) {
                continue;
            }
            $old = self::asText(SettingsForm::currentValue($definition, $config));
            $new = self::asText($result['values'][$definition->key]);
            if (self::same($definition, $old, $new)) {
                $this->forget($account, $panel->id, $definition->name);
                continue;
            }
            $this->pdo->prepare(
                'INSERT INTO config_pending (account, panel, setting_name, value, base_value, created_at, updated_at)
                 VALUES (:account, :panel, :name, :value, :base, :now, :now)
                 ON CONFLICT (account, panel, setting_name) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at'
            )->execute(['account' => $account, 'panel' => $panel->id, 'name' => $definition->name,
                'value' => $result['draft'][$definition->name], 'base' => $old, 'now' => $now]);
        }
        return ['errors' => [], 'draft' => [], 'pending' => $this->count($account)];
    }

    /** Retire une modification en attente (ou toutes celles d'un panneau, ou toutes). */
    public function discard(string $account, ?string $panelId = null, ?string $name = null): int
    {
        $sql = 'DELETE FROM config_pending WHERE account = :account';
        $params = ['account' => $account];
        if ($panelId !== null) {
            $sql .= ' AND panel = :panel';
            $params['panel'] = $panelId;
            if ($name !== null) {
                $sql .= ' AND setting_name = :name';
                $params['name'] = $name;
            }
        }
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->rowCount();
    }

    private function forget(string $account, string $panelId, string $name): void
    {
        $this->discard($account, $panelId, $name);
    }

    /**
     * Recalcule tout : ce qui changerait réellement, les erreurs de validation (la situation a pu changer)
     * et les conflits (un autre administrateur a modifié le réglage depuis la saisie).
     *
     * @param list<SettingsPanel> $panels
     * @param callable(SettingsPanel): array<string, mixed> $current valeurs en cours d'un panneau
     * @param (callable(SettingsPanel, array<string, mixed>): array<string, string>)|null $check contrôle propre au panneau
     * @return array{changes: list<array<string, mixed>>, errors: array<string, array<string, string>>}
     */
    public function plan(string $account, array $panels, SettingsForm $form, callable $current, ?callable $check = null): array
    {
        $session = [];
        $assistant = new ConfigurationAssistant($session);
        foreach ($this->drafts($account) as $panelId => $draft) {
            $assistant->record((string) $panelId, $draft);
        }
        $plan = $assistant->compute($panels, $form, $current, $check);
        $bases = $this->bases($account);
        foreach ($plan['changes'] as $index => $change) {
            $base = $bases[$change['panel']->id][$change['definition']->name] ?? null;
            $plan['changes'][$index]['base'] = $base;
            // Conflit : la valeur en vigueur n'est plus celle que voyait la personne en saisissant.
            $plan['changes'][$index]['conflict'] = $base !== null && !self::same($change['definition'], (string) $base, (string) $change['old']);
        }
        return $plan;
    }

    /**
     * Écrit tout ce qui est en attente et valide, puis le retire de l'attente. Un panneau en erreur reste en attente.
     *
     * @param list<array<string, mixed>> $changes changes de plan()
     * @return list<string> identifiants des panneaux écrits
     */
    public function apply(string $account, array $changes, SettingsStore $store): array
    {
        $byPanel = [];
        foreach ($changes as $change) {
            $byPanel[$change['panel']->id]['panel'] = $change['panel'];
            $byPanel[$change['panel']->id]['values'][$change['definition']->key] = $change['value'];
        }
        $written = [];
        foreach ($byPanel as $panelId => $entry) {
            $store->write($entry['panel'], $entry['values'], $entry['panel']->settings);
            $this->discard($account, (string) $panelId);
            $written[] = (string) $panelId;
        }
        return $written;
    }

    public static function asText(string|int|bool $value): string
    {
        return is_bool($value) ? ($value ? '1' : '0') : (string) $value;
    }

    /** Une page se stocke sans « .html » : on compare ce qui serait écrit. */
    private static function same(SettingDefinition $definition, string $old, string $new): bool
    {
        $comparable = $definition->type === 'page' ? (string) preg_replace('/\.html\z/', '', $old) : $old;
        return $comparable === $new;
    }
}
