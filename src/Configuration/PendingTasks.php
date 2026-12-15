<?php
declare(strict_types=1);

namespace Portix\Configuration;

use PDO;
use RuntimeException;

/**
 * File des tâches en attente de validation (P3 1.5.1, demande de Marc du 15 décembre 2026).
 *
 * Une action protégée (installer un module, envoyer un thème, supprimer un compte, enregistrer le menu…)
 * n'est plus exécutée au moment du geste : la requête est gardée telle quelle (adresse, champs, fichiers
 * envoyés) avec une description lisible, sans aucun effet sur le site. Le récapitulatif liste les tâches ;
 * « Valider les tâches restantes » demande le mot de passe une fois, puis chaque tâche est rejouée dans
 * l'ordre, par la page qui l'aurait traitée : le code des pages et des modules ne change pas.
 *
 * Chaque administrateur a sa propre file (table pending_tasks, migration 19) ; elle survit à la déconnexion.
 * Les fichiers envoyés sont gardés dans var/private/pending-tasks, fermé au public.
 */
final class PendingTasks
{
    public const MAX_FILE_BYTES = 64 * 1024 * 1024;

    /** Fichiers rejoués pendant cette requête : ils remplacent les fichiers envoyés par le navigateur. */
    private static array $replayFiles = [];

    public function __construct(private readonly PDO $pdo, private readonly string $root)
    {
    }

    public function directory(): string
    {
        return $this->root . '/var/private/pending-tasks';
    }

    public function count(string $account): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM pending_tasks WHERE account = :account');
        $statement->execute(['account' => $account]);
        return (int) $statement->fetchColumn();
    }

    public function countForRoute(string $account, string $route): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM pending_tasks WHERE account = :account AND route = :route');
        $statement->execute(['account' => $account, 'route' => $route]);
        return (int) $statement->fetchColumn();
    }

    /** @return list<array{id:int, route:string, url:string, action:string, description:string, created_at:string}> */
    public function all(string $account): array
    {
        $statement = $this->pdo->prepare('SELECT id, route, url, action, description, created_at FROM pending_tasks WHERE account = :account ORDER BY id');
        $statement->execute(['account' => $account]);
        $tasks = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $tasks[] = [
                'id' => (int) $row['id'], 'route' => (string) $row['route'], 'url' => (string) $row['url'],
                'action' => (string) $row['action'], 'description' => (string) $row['description'],
                'created_at' => (string) $row['created_at'],
            ];
        }
        return $tasks;
    }

    /** @return array<string, mixed>|null */
    public function find(string $account, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM pending_tasks WHERE account = :account AND id = :id');
        $statement->execute(['account' => $account, 'id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        $row['fields'] = json_decode((string) $row['fields'], true) ?: [];
        $row['files'] = json_decode((string) $row['files'], true) ?: [];
        return $row;
    }

    /**
     * Garde une requête protégée sans l'exécuter.
     *
     * @param array<string, mixed> $post champs envoyés ($_POST)
     * @param array<string, mixed> $files fichiers envoyés ($_FILES)
     */
    public function capture(string $account, string $route, string $url, string $action, string $description, array $post, array $files): int
    {
        unset($post['csrf_token'], $post['p3_confirm'], $post['p3_confirm_password'], $post['p3_task']);
        $stored = [];
        foreach ($files as $field => $file) {
            if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $source = (string) $file['tmp_name'];
            if ((PHP_SAPI !== 'cli' && !is_uploaded_file($source)) || !is_file($source) || filesize($source) > self::MAX_FILE_BYTES) {
                throw new RuntimeException('tasks_file_refused');
            }
            $directory = $this->directory();
            if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
                throw new RuntimeException('tasks_file_refused');
            }
            $name = bin2hex(random_bytes(16)) . '.bin';
            $copied = PHP_SAPI !== 'cli' ? move_uploaded_file($source, $directory . '/' . $name) : copy($source, $directory . '/' . $name);
            if (!$copied) {
                throw new RuntimeException('tasks_file_refused');
            }
            $stored[(string) $field] = [
                'name' => basename((string) ($file['name'] ?? 'fichier')), 'type' => (string) ($file['type'] ?? ''),
                'size' => (int) filesize($directory . '/' . $name), 'stored' => $name,
            ];
        }
        $this->pdo->prepare(
            'INSERT INTO pending_tasks (account, route, url, action, description, fields, files, created_at)
             VALUES (:account, :route, :url, :action, :description, :fields, :files, :now)'
        )->execute([
            'account' => $account, 'route' => $route, 'url' => $url, 'action' => $action,
            'description' => mb_substr($description, 0, 500), 'fields' => json_encode($post, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'files' => json_encode($stored, JSON_THROW_ON_ERROR), 'now' => gmdate('Y-m-d H:i:s'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** Routes dont un nouvel envoi remplace la tâche précédente de l'écran (une seule version en attente). */
    public const SINGLE_VERSION_ROUTES = ['Admin-menu', 'Admin-footer'];

    public static function isSingleVersionRoute(string $route): bool
    {
        foreach (self::SINGLE_VERSION_ROUTES as $single) {
            if ($route === $single || str_starts_with($route, $single . '-')) {
                return true;
            }
        }
        return false;
    }

    /** Dernière tâche en attente de cet écran (champs compris), ou null. */
    public function latestForRoute(string $account, string $route): ?array
    {
        $statement = $this->pdo->prepare('SELECT id FROM pending_tasks WHERE account = :account AND route = :route ORDER BY id DESC LIMIT 1');
        $statement->execute(['account' => $account, 'route' => $route]);
        $id = $statement->fetchColumn();
        return $id === false ? null : $this->find($account, (int) $id);
    }

    /** Retire (avec leurs fichiers) toutes les tâches en attente de cet écran. */
    public function removeForRoute(string $account, string $route): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM pending_tasks WHERE account = :account AND route = :route');
        $statement->execute(['account' => $account, 'route' => $route]);
        $removed = 0;
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $removed += $this->remove($account, (int) $id) ? 1 : 0;
        }
        return $removed;
    }

    /** Tâches en attente de cet écran (plus ancienne d'abord), champs compris. */
    public function allForRoute(string $account, string $route): array
    {
        $statement = $this->pdo->prepare('SELECT id FROM pending_tasks WHERE account = :account AND route = :route ORDER BY id');
        $statement->execute(['account' => $account, 'route' => $route]);
        $tasks = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $task = $this->find($account, (int) $id);
            if ($task !== null) {
                $tasks[] = $task;
            }
        }
        return $tasks;
    }

    /** Retire les tâches de cet écran dont les champs répondent à $filter (un nouvel envoi remplace le précédent). */
    public function removeForRouteWhere(string $account, string $route, callable $filter): int
    {
        $removed = 0;
        foreach ($this->allForRoute($account, $route) as $task) {
            if ($filter((array) $task['fields'])) {
                $removed += $this->remove($account, (int) $task['id']) ? 1 : 0;
            }
        }
        return $removed;
    }

    /** Retire une tâche (et ses fichiers) sans l'exécuter. */
    public function remove(string $account, int $id): bool
    {
        $task = $this->find($account, $id);
        if ($task === null) {
            return false;
        }
        foreach ($task['files'] as $file) {
            $path = $this->directory() . '/' . basename((string) ($file['stored'] ?? ''));
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->pdo->prepare('DELETE FROM pending_tasks WHERE account = :account AND id = :id')->execute(['account' => $account, 'id' => $id]);
        return true;
    }

    /** Supprime toutes les tâches d'un compte (compte supprimé). */
    public function removeAll(string $account): int
    {
        $removed = 0;
        foreach ($this->all($account) as $task) {
            $removed += $this->remove($account, $task['id']) ? 1 : 0;
        }
        return $removed;
    }

    /**
     * Sort une tâche de la file pour la rejouer pendant cette requête : renvoie les champs à remettre dans
     * $_POST et les fichiers à remettre dans $_FILES (copies temporaires, reconnues par isReplayUpload()).
     *
     * @return array{route:string, action:string, description:string, post:array<string, mixed>, files:array<string, array<string, mixed>>}|null
     */
    public function takeForReplay(string $account, int $id): ?array
    {
        $task = $this->find($account, $id);
        if ($task === null) {
            return null;
        }
        $files = [];
        foreach ($task['files'] as $field => $file) {
            $stored = $this->directory() . '/' . basename((string) ($file['stored'] ?? ''));
            if (!is_file($stored)) {
                continue;
            }
            $temporary = $stored . '.replay';
            if (!@rename($stored, $temporary)) {
                continue;
            }
            self::$replayFiles[$temporary] = true;
            $files[(string) $field] = [
                'name' => (string) $file['name'], 'type' => (string) $file['type'], 'tmp_name' => $temporary,
                'error' => UPLOAD_ERR_OK, 'size' => (int) $file['size'],
            ];
        }
        $this->pdo->prepare('DELETE FROM pending_tasks WHERE account = :account AND id = :id')->execute(['account' => $account, 'id' => $id]);
        register_shutdown_function(static function () use ($files): void {
            foreach ($files as $file) {
                if (is_file($file['tmp_name'])) {
                    @unlink($file['tmp_name']);
                }
            }
        });
        return [
            'route' => (string) $task['route'], 'action' => (string) $task['action'], 'description' => (string) $task['description'],
            'post' => (array) $task['fields'], 'files' => $files,
        ];
    }

    /** Un fichier rejoué depuis la file vaut un fichier envoyé par le navigateur. */
    public static function isReplayUpload(string $path): bool
    {
        return isset(self::$replayFiles[$path]);
    }

    /** move_uploaded_file() qui accepte aussi un fichier rejoué depuis la file. */
    public static function moveUpload(string $source, string $destination): bool
    {
        if (self::isReplayUpload($source)) {
            unset(self::$replayFiles[$source]);
            return @rename($source, $destination) || (@copy($source, $destination) && @unlink($source));
        }
        return move_uploaded_file($source, $destination);
    }

    /** is_uploaded_file() qui accepte aussi un fichier rejoué depuis la file. */
    public static function isUpload(string $path): bool
    {
        return self::isReplayUpload($path) || is_uploaded_file($path);
    }
}
