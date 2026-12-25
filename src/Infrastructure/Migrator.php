<?php
declare(strict_types=1);

namespace Portix\Infrastructure;

use PDO;
use Portix\Support\Slugger;
use RuntimeException;

final class Migrator
{
    private const VERSION = 29;

    public function __construct(private readonly Database $database, private readonly ?string $root = null)
    {
    }

    public function migrate(): void
    {
        $pdo = $this->database->connection();
        if ($this->currentVersion($pdo) === self::VERSION) {
            return;
        }

        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $this->migrateLocked($pdo);
            $pdo->exec('COMMIT');
        } catch (\Throwable $error) {
            $pdo->exec('ROLLBACK');
            throw $error;
        }
    }

    private function currentVersion(PDO $pdo): ?int
    {
        return $this->tableExists($pdo, 'schema_migrations')
            ? (int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM schema_migrations')->fetchColumn()
            : null;
    }

    private function migrateLocked(PDO $pdo): void
    {
        // Another request may have completed the migration while we waited.
        $current = $this->currentVersion($pdo);
        if ($current === self::VERSION) {
            return;
        }
        if ($current === null) {
            if ($this->hasApplicationTables($pdo)) {
                throw new RuntimeException(
                    'Cette base précède le socle SQLite natif de P3 0.7.x et n’est plus prise en charge.'
                );
            }
            $this->createMigrationTable($pdo);
            $this->createCurrentSchema($pdo);
            $this->createEventLogSchema($pdo);
            $this->createPendingSettingsSchema($pdo);
            $this->createPendingTasksSchema($pdo);
            $this->addNewsScheduling($pdo);
            $this->addUserReviewNotice($pdo);
            $this->addNewsFeaturedImage($pdo);
            $this->createThemeVersionsSchema($pdo);
            $this->recordVersion($pdo, self::VERSION);
            return;
        }
        if ($current < 2 || $current > self::VERSION) {
            throw new RuntimeException('Version de schéma SQLite non prise en charge : ' . $current . '.');
        }

        for ($next = $current + 1; $next <= self::VERSION; $next++) {
            switch ($next) {
                case 3: $this->migrateDownloadsToModuleSchema($pdo); break;
                case 4: $this->addUserAuthenticationVersion($pdo); break;
                case 5: $this->removeRetiredAgendaAndGroups($pdo); break;
                case 6: $this->createRateLimitSchema($pdo); break;
                case 7: $this->createContentSafetySchema($pdo); break;
                case 8:
                    if ($this->tableExists($pdo, 'users')) {
                        $pdo->exec("ALTER TABLE users ADD COLUMN article_permissions TEXT NOT NULL DEFAULT '{}'");
                    }
                    break;
                case 9: $this->addArticleReviewNote($pdo); break;
                case 10: $this->createCurrentSchema($pdo); break;
                case 11: $this->moveEventLogsToEngine($pdo); break;
                case 12: $this->addArticleContentUpdatedAt($pdo); break;
                case 13: $this->createModuleSyncStateSchema($pdo); break;
                case 14: $this->createInvitationSchema($pdo); $this->addUserLastLogin($pdo); break;
                case 15: $this->createIndexNowSchema($pdo); break;
                // Guides intégrés restés tels que livrés : textes mis à jour (P3 1.4.3).
                case 16:
                case 17: (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break; // 17 : guide d'administration (P3 1.4.4)
                // 18 (P3 1.5.0) : réglages pré-enregistrés ; les guides ne parlent plus du mode intervention.
                case 18: $this->createPendingSettingsSchema($pdo); (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                case 19: $this->createPendingTasksSchema($pdo); break; // 19 : file des tâches en attente de validation (P3 1.5.1)
                // 20 (P3 1.5.9) : corbeille, versions et remise à une date antérieure dans les guides restés tels que livrés.
                case 20: (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                case 21: $this->addNewsScheduling($pdo); break; // 21 (P3 1.5.9) : actualités à relire et programmées
                case 22: $this->addUserReviewNotice($pdo); break; // 22 (P3 1.5.9) : e-mail quand un contenu attend une relecture
                case 23: (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break; // 23 (P3 1.6.0) : guide des mises à jour
                // 24 (P3 1.6.3) : image principale des actualités, et sa mention dans les guides.
                case 24: $this->addNewsFeaturedImage($pdo); (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                // 25 (P3 1.6.5) : l'agenda dans le guide d'administration.
                case 25: (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                case 26: $this->createThemeVersionsSchema($pdo); (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break; // 26 (P3 1.7.0) : versions personnelles des thèmes et leur mode d’emploi
                // 27 : guides du développeur réécrits, deux guides ajoutés.
                case 27: (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                // 28 (P3 1.7.2) : les pages, second type de contenu d'Articles.
                case 28: $this->addArticleKind($pdo); (new \Portix\Installation\DefaultContentRefresher())->refresh($pdo, gmdate('Y-m-d H:i:s')); break;
                // 29 (P3 1.7.4) : réponses repliables des pages.
                case 29: $this->addArticleFolded($pdo); break;
            }
            $this->recordVersion($pdo, $next);
        }
    }

    private function addUserReviewNotice(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if ($columns !== [] && !in_array('notify_review', $columns, true)) {
            $pdo->exec('ALTER TABLE users ADD COLUMN notify_review INTEGER NOT NULL DEFAULT 1');
        }
    }

    private function addNewsFeaturedImage(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(news)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if ($columns !== [] && !in_array('featured_image', $columns, true)) {
            $pdo->exec("ALTER TABLE news ADD COLUMN featured_image TEXT NOT NULL DEFAULT ''");
        }
    }

    private function addNewsScheduling(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(news)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if ($columns === []) {
            return;
        }
        foreach (['review_requested_at', 'review_note', 'publish_at'] as $column) {
            if (!in_array($column, $columns, true)) {
                $pdo->exec('ALTER TABLE news ADD COLUMN ' . $column . ' TEXT');
            }
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_news_schedule ON news (publish_at)');
    }

    /** Modifications de la Configuration en attente de validation, par administrateur (P3 1.5.0). */
    private function createPendingSettingsSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS config_pending (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account TEXT NOT NULL,
            panel TEXT NOT NULL,
            setting_name TEXT NOT NULL,
            value TEXT NOT NULL,
            base_value TEXT NOT NULL,
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            UNIQUE (account, panel, setting_name)
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS config_pending_account ON config_pending (account)');
    }

    /** P3 1.5.1 : actions protégées gardées jusqu'à leur validation (une file par administrateur). */
    private function createPendingTasksSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS pending_tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account TEXT NOT NULL,
            route TEXT NOT NULL,
            url TEXT NOT NULL,
            action TEXT NOT NULL,
            description TEXT NOT NULL,
            fields TEXT NOT NULL,
            files TEXT NOT NULL,
            created_at TEXT NOT NULL
        )');
        $pdo->exec('CREATE INDEX IF NOT EXISTS pending_tasks_account ON pending_tasks (account, id)');
    }

    private function createThemeVersionsSchema(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS theme_versions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            theme_id TEXT NOT NULL,
            state TEXT NOT NULL CHECK (state IN (\'draft\', \'published\', \'archived\')),
            settings TEXT NOT NULL DEFAULT \'{}\',
            texts TEXT NOT NULL DEFAULT \'{}\',
            originals TEXT NOT NULL DEFAULT \'{}\',
            theme_version TEXT NOT NULL DEFAULT \'\',
            created_by TEXT NOT NULL DEFAULT \'\',
            created_at TEXT NOT NULL,
            updated_at TEXT NOT NULL,
            published_at TEXT
        )');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS theme_versions_draft ON theme_versions (theme_id) WHERE state = \'draft\'');
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS theme_versions_published ON theme_versions (theme_id) WHERE state = \'published\'');
    }

    private function addArticleReviewNote(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'articles')) { return; }
        foreach ($pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if ((string) $column['name'] === 'review_note') { return; }
        }
        $pdo->exec('ALTER TABLE articles ADD COLUMN review_note TEXT');
    }

    /**
     * Articles 1.5.1 (P3 1.0.2) added the reader-facing update date to its desc.csv, which is
     * applied when the module is installed but never on an existing site. Saving an article with
     * "signal the update" ticked then failed with "no such column: content_updated_at".
     */
    private function addArticleKind(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if ($columns !== [] && !in_array('kind', $columns, true)) {
            $pdo->exec('ALTER TABLE articles ADD COLUMN kind TEXT');
        }
    }

    private function addArticleFolded(PDO $pdo): void
    {
        $columns = array_column($pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC), 'name');
        if ($columns !== [] && !in_array('folded', $columns, true)) {
            $pdo->exec('ALTER TABLE articles ADD COLUMN folded NUMERIC');
        }
    }

    private function addArticleContentUpdatedAt(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'articles')) { return; }
        foreach ($pdo->query('PRAGMA table_info(articles)')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            if (strcasecmp((string) $column['name'], 'content_updated_at') === 0) { return; }
        }
        $pdo->exec('ALTER TABLE articles ADD COLUMN content_updated_at TEXT');
    }

    /**
     * A desc.csv shipped with a module is applied at the module's own installation, but never
     * re-read on an existing site (defect generalisé constaté le 3 décembre 2026, après le correctif
     * ponctuel de la 1.1.1 sur Articles : chaque évolution de schéma d'un module livré exigeait sa
     * propre migration). Ce compteur retient la dernière version du moteur pour laquelle
     * BundledModuleSynchronizer::synchronizeIfNeeded() a déjà rattrapé les modules livrés, afin que ce
     * rattrapage ne s'exécute qu'une fois par mise à jour réelle, et non à chaque requête.
     */
    private function createModuleSyncStateSchema(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS module_sync_state ('
            . 'id INTEGER PRIMARY KEY CHECK (id = 1), engine_version TEXT NOT NULL DEFAULT \'\')'
        );
    }

    private function createCurrentSchema(PDO $pdo): void
    {
        $this->createModuleSyncStateSchema($pdo);
        $statements = [
            'CREATE TABLE IF NOT EXISTS users ('
                . 'pseudo TEXT PRIMARY KEY, password_hash TEXT NOT NULL, email TEXT, '
                . 'last_name TEXT, first_name TEXT NOT NULL DEFAULT \'\', '
                . 'is_admin INTEGER NOT NULL DEFAULT 0 CHECK (is_admin IN (0, 1)), '
                . 'is_redactor INTEGER NOT NULL DEFAULT 0 CHECK (is_redactor IN (0, 1)), '
                . 'auth_version INTEGER NOT NULL DEFAULT 1, '
                . "article_permissions TEXT NOT NULL DEFAULT '{}', "
                . 'CHECK (is_admin = 1 OR is_redactor = 1))',
            'CREATE INDEX IF NOT EXISTS idx_users_email ON users (email)',
            'CREATE INDEX IF NOT EXISTS idx_users_last_name ON users (last_name)',

            'CREATE TABLE IF NOT EXISTS modules ('
                . 'name TEXT PRIMARY KEY, prefix TEXT NOT NULL UNIQUE, '
                . 'type TEXT NOT NULL CHECK (type IN (\'module\', \'plugin\')), '
                . 'priority INTEGER NOT NULL DEFAULT 100, default_language TEXT NOT NULL DEFAULT \'fr\', '
                . 'enabled INTEGER NOT NULL DEFAULT 0 CHECK (enabled IN (0, 1)), path TEXT NOT NULL)',
            'CREATE INDEX IF NOT EXISTS idx_modules_order ON modules (priority, name)',

            'CREATE TABLE IF NOT EXISTS menu_items ('
                . 'id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, '
                . 'description TEXT NOT NULL DEFAULT \'\', url TEXT NOT NULL, '
                . 'position INTEGER NOT NULL DEFAULT 0)',
            'CREATE INDEX IF NOT EXISTS idx_menu_items_position ON menu_items (position, id)',

            'CREATE TABLE IF NOT EXISTS news ('
                . 'id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, '
                . 'created_by TEXT NOT NULL, intro TEXT NOT NULL DEFAULT \'\', body TEXT NOT NULL DEFAULT \'\', '
                . 'status TEXT NOT NULL DEFAULT \'draft\' CHECK (status IN (\'draft\', \'published\')), '
                . 'published_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)',
            'CREATE INDEX IF NOT EXISTS idx_news_publication ON news (status, published_at DESC, id DESC)',
            'CREATE INDEX IF NOT EXISTS idx_news_updated ON news (updated_at DESC, id DESC)',

        ];

        foreach ($statements as $statement) {
            $pdo->exec($statement);
        }
        $this->addUserAuthenticationVersion($pdo);
        $this->createRateLimitSchema($pdo);
        $this->createContentSafetySchema($pdo);
        $this->createInvitationSchema($pdo);
        $this->addUserLastLogin($pdo);
        $this->createIndexNowSchema($pdo);
    }

    /**
     * The application and audit journals belong to the site, not to the Statistics module:
     * they must survive its removal and any deletion of its data (extension contract 1.1).
     */
    private function moveEventLogsToEngine(PDO $pdo): void
    {
        if ($this->tableExists($pdo, 'module_schema_tables')) {
            $pdo->exec(
                "UPDATE module_schema_tables SET module_prefix = 'core' "
                . "WHERE table_name IN ('audit_logs', 'application_logs')"
            );
        }
        $this->createEventLogSchema($pdo);
        // The core updater only copies files: the retired Statistics descriptors would otherwise
        // stay behind and claim tables the engine now owns. Best effort, never fatal.
        $root = $this->root ?? dirname(__DIR__, 2);
        foreach (['audit_logs', 'application_logs'] as $table) {
            $directory = $root . '/var/modules/insights/database/' . $table;
            if (is_file($directory . '/desc.csv') && !is_link($directory . '/desc.csv')) {
                @unlink($directory . '/desc.csv');
                @rmdir($directory);
            }
        }
    }

    private function createEventLogSchema(PDO $pdo): void
    {
        (new \Portix\Module\ModuleSchemaInstaller($this->database))->installInOpenTransaction($pdo, 'core', __DIR__ . '/schema');
    }


    private function createContentSafetySchema(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS content_revisions ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, content_type TEXT NOT NULL, content_id INTEGER NOT NULL, '
            . "title TEXT NOT NULL DEFAULT '', snapshot_json TEXT NOT NULL, created_by TEXT NOT NULL DEFAULT '', "
            . 'created_at TEXT NOT NULL)'
        );
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_content_revisions_target '
            . 'ON content_revisions (content_type, content_id, id DESC)'
        );
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS content_trash ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, content_type TEXT NOT NULL, original_id INTEGER NOT NULL, '
            . "title TEXT NOT NULL DEFAULT '', snapshot_json TEXT NOT NULL, deleted_by TEXT NOT NULL DEFAULT '', "
            . 'deleted_at TEXT NOT NULL)'
        );
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_content_trash_deleted ON content_trash (deleted_at, id)'
        );
    }

    private function createRateLimitSchema(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS rate_limits ('
            . 'rate_key TEXT PRIMARY KEY, failures INTEGER NOT NULL DEFAULT 0 CHECK (failures >= 0), '
            . 'blocked_until INTEGER NOT NULL DEFAULT 0, updated_at INTEGER NOT NULL)'
        );
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_rate_limits_updated ON rate_limits (updated_at)'
        );
    }

    private function createMigrationTable(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE schema_migrations (version INTEGER PRIMARY KEY, applied_at TEXT NOT NULL)'
        );
    }

    private function recordVersion(PDO $pdo, int $version): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO schema_migrations (version, applied_at) VALUES (:version, :applied_at)'
        );
        $statement->execute(['version' => $version, 'applied_at' => gmdate('Y-m-d H:i:s')]);
        $pdo->exec('PRAGMA user_version = ' . $version);
    }

    private function migrateDownloadsToModuleSchema(PDO $pdo): void
    {
        $this->ensureOwnershipTable($pdo);
        if (!$this->tableExists($pdo, 'download_categories') || !$this->tableExists($pdo, 'downloads')) {
            return;
        }

        $pdo->exec(
            'CREATE TABLE download_categories_portix3 ('
            . 'id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, '
            . 'description TEXT NOT NULL DEFAULT \'\', position INTEGER NOT NULL DEFAULT 0)'
        );
        $categoryInsert = $pdo->prepare(
            'INSERT INTO download_categories_portix3 (id, name, slug, description, position) '
            . 'VALUES (:id, :name, :slug, :description, :position)'
        );
        $usedSlugs = [];
        foreach ($pdo->query('SELECT id, name, description FROM download_categories ORDER BY id')->fetchAll() as $row) {
            $base = $this->slug((string) $row['name']);
            $slug = $base;
            $suffix = 2;
            while (isset($usedSlugs[$slug])) {
                $slug = $base . '-' . $suffix++;
            }
            $usedSlugs[$slug] = true;
            $categoryInsert->execute([
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'slug' => $slug,
                'description' => (string) ($row['description'] ?? ''),
                'position' => (int) $row['id'],
            ]);
        }

        $pdo->exec(
            'CREATE TABLE downloads_portix3 ('
            . 'id INTEGER PRIMARY KEY, category_id INTEGER, title TEXT NOT NULL, '
            . 'original_name TEXT NOT NULL DEFAULT \'\', stored_name TEXT NOT NULL, '
            . 'mime_type TEXT NOT NULL DEFAULT \'application/octet-stream\', '
            . 'size_bytes INTEGER NOT NULL DEFAULT 0, sha256 TEXT NOT NULL DEFAULT \'\', '
            . 'description TEXT NOT NULL DEFAULT \'\', '
            . 'status TEXT NOT NULL DEFAULT \'published\', position INTEGER NOT NULL DEFAULT 0, '
            . 'download_count INTEGER NOT NULL DEFAULT 0, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, '
            . 'FOREIGN KEY (category_id) REFERENCES download_categories_portix3(id) ON DELETE SET NULL)'
        );
        $now = gmdate('Y-m-d H:i:s');
        $downloadInsert = $pdo->prepare(
            'INSERT INTO downloads_portix3 '
            . '(id, category_id, title, original_name, stored_name, mime_type, size_bytes, sha256, '
            . 'description, status, position, download_count, created_at, updated_at) '
            . 'VALUES (:id, :category_id, :title, :original_name, :stored_name, :mime_type, 0, \'\', '
            . ':description, \'published\', :position, :download_count, :created_at, :updated_at)'
        );
        foreach ($pdo->query('SELECT * FROM downloads ORDER BY id')->fetchAll() as $row) {
            $downloadInsert->execute([
                'id' => (int) $row['id'],
                'category_id' => $row['category_id'] === null ? null : (int) $row['category_id'],
                'title' => (string) $row['title'],
                'original_name' => (string) $row['title'],
                'stored_name' => (string) $row['stored_name'],
                'mime_type' => 'application/octet-stream',
                'description' => (string) ($row['description'] ?? ''),
                'position' => (int) $row['id'],
                'download_count' => max(0, (int) ($row['download_count'] ?? 0)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $pdo->exec('DROP TABLE downloads');
        $pdo->exec('DROP TABLE download_categories');
        $pdo->exec('ALTER TABLE download_categories_portix3 RENAME TO download_categories');
        $pdo->exec('ALTER TABLE downloads_portix3 RENAME TO downloads');
        $pdo->exec('CREATE INDEX idx_download_categories_position ON download_categories (position, id)');
        $pdo->exec('CREATE INDEX idx_downloads_category ON downloads (category_id, status, position, id)');
        $this->registerOwnership($pdo, 'dwl', 'download_categories');
        $this->registerOwnership($pdo, 'dwl', 'downloads');
    }

    /**
     * P3 1.4.0: invitations to join the site. Only the SHA-256 of the token is stored; the
     * link itself is shown once to the person who invites.
     */
    /** File d'attente et journal des notifications IndexNow : une ligne par adresse. */
    private function createIndexNowSchema(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS indexnow_queue ('
            . 'url TEXT PRIMARY KEY, state TEXT NOT NULL DEFAULT \'pending\' CHECK (state IN (\'pending\', \'sent\', \'failed\')), '
            . 'queued_at INTEGER NOT NULL, attempts INTEGER NOT NULL DEFAULT 0, '
            . 'last_status INTEGER, last_at INTEGER)'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_indexnow_queue_state ON indexnow_queue (state, last_at)');
    }

    private function createInvitationSchema(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS user_invitations ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, token_hash TEXT NOT NULL UNIQUE, '
            . 'email TEXT NOT NULL, first_name TEXT NOT NULL DEFAULT \'\', '
            . 'role TEXT NOT NULL CHECK (role IN (\'redactor\', \'autonomous\', \'admin\')), '
            . 'categories TEXT NOT NULL DEFAULT \'[]\', invited_by TEXT NOT NULL, '
            . 'created_at TEXT NOT NULL, expires_at TEXT NOT NULL, '
            . 'accepted_at TEXT, accepted_pseudo TEXT, revoked_at TEXT)'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_user_invitations_email ON user_invitations (email)');
    }

    private function addUserLastLogin(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'users')) {
            return;
        }
        foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $column) {
            if ((string) ($column['name'] ?? '') === 'last_login_at') {
                return;
            }
        }
        $pdo->exec('ALTER TABLE users ADD COLUMN last_login_at TEXT');
    }

    private function addUserAuthenticationVersion(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'users')) {
            return;
        }
        foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $column) {
            if ((string) ($column['name'] ?? '') === 'auth_version') {
                return;
            }
        }
        $pdo->exec('ALTER TABLE users ADD COLUMN auth_version INTEGER NOT NULL DEFAULT 1');
    }

    private function removeRetiredAgendaAndGroups(PDO $pdo): void
    {
        $pdo->exec('DROP TABLE IF EXISTS group_memberships');
        $pdo->exec('DROP TABLE IF EXISTS groups');
        $pdo->exec('DROP TABLE IF EXISTS agenda_items');
        if ($this->tableExists($pdo, 'modules')) {
            $pdo->exec(
                "DELETE FROM modules WHERE lower(prefix) IN ('agd', 'grp') "
                . "OR lower(path) IN ('agenda', 'group')"
            );
        }
        if ($this->tableExists($pdo, 'menu_items')) {
            $pdo->exec(
                "DELETE FROM menu_items WHERE lower(trim(url)) "
                . "IN ('agd', 'agd.html', 'agenda', 'agenda.html')"
            );
        }
    }

    private function ensureOwnershipTable(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS module_schema_tables ('
            . 'module_prefix TEXT NOT NULL, table_name TEXT PRIMARY KEY, installed_at TEXT NOT NULL)'
        );
        $pdo->exec(
            'CREATE INDEX IF NOT EXISTS idx_module_schema_owner '
            . 'ON module_schema_tables (module_prefix, table_name)'
        );
    }

    private function registerOwnership(PDO $pdo, string $prefix, string $table): void
    {
        $statement = $pdo->prepare(
            'INSERT INTO module_schema_tables (module_prefix, table_name, installed_at) '
            . 'VALUES (:prefix, :table_name, :installed_at) '
            . 'ON CONFLICT(table_name) DO UPDATE SET module_prefix = excluded.module_prefix, '
            . 'installed_at = excluded.installed_at'
        );
        $statement->execute([
            'prefix' => $prefix,
            'table_name' => $table,
            'installed_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function slug(string $value): string
    {
        return Slugger::fromText($value, 'categorie');
    }

    private function hasApplicationTables(PDO $pdo): bool
    {
        return (int) $pdo->query(
            "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        )->fetchColumn() > 0;
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $statement = $pdo->prepare(
            'SELECT 1 FROM sqlite_master WHERE type = \'table\' AND name = :name'
        );
        $statement->execute(['name' => $table]);
        return $statement->fetchColumn() !== false;
    }
}
