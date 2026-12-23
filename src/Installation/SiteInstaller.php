<?php
declare(strict_types=1);

namespace Portix\Installation;

use PDO;
use Portix\Configuration\SiteConfiguration;
use Portix\Core\Bootstrap;
use Portix\Maintenance\UpdateSafety;
use Portix\Module\BundledModuleSynchronizer;
use Portix\Module\ModulePackageManager;
use Portix\Repository\ModuleRepository;
use Portix\Theme\ThemeContract;
use Portix\Theme\ThemePackageManager;
use PortixSettings;
use RuntimeException;
use Throwable;

/**
 * Creates a new site from files already in place (P3 1.6.2). install.php and the stand-alone
 * installer both go through here, so that the installer never needs to know the database.
 *
 * Failures are reported as codes ("install_*"): the caller shows them in the person's language.
 */
final class SiteInstaller
{
    public const PROTOCOL = 1;
    public const LANGUAGES = ['fr', 'en'];

    private const MENU = [
        'fr' => [
            'home' => ['Accueil', 'Page d’accueil'],
            'contact' => ['Contact', 'Nous contacter'],
            'dwl' => ['Téléchargements', 'Fichiers disponibles'],
        ],
        'en' => [
            'home' => ['Home', 'Home page'],
            'contact' => ['Contact', 'Contact us'],
            'dwl' => ['Downloads', 'Available files'],
        ],
    ];

    /**
     * @param array{language?:string,title:string,admin_pseudo:string,admin_email:string,admin_password:string,
     *     database_name?:string,theme?:string,packages?:list<array{kind:string,id:string,version:string,path:string}>} $request
     * @return array{database:string,theme:string,language:string}
     */
    public function install(string $root, array $request): array
    {
        $root = realpath($root) ?: rtrim($root, '/\\');
        $input = $this->validate($root, $request);

        $lock = @fopen($root . '/var/sys/install.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('install_lock_failed');
        }

        $application = null;
        $createdDatabase = null;
        $createdPaths = [];
        $done = false;
        try {
            if (SiteConfiguration::load($root)->isInstalled()) {
                throw new RuntimeException('install_already_configured');
            }
            if (ExistingSiteDetector::found($root)) {
                throw new RuntimeException('install_existing_site');
            }
            $this->assertLegacyDatabaseEmpty($root);

            $filename = ($input['database_name'] === '' ? 'db_' . bin2hex(random_bytes(8)) : $input['database_name']) . '.sqlite';
            $databasePath = $root . '/' . SiteConfiguration::databaseRelativePath($filename);
            $reservation = @fopen($databasePath, 'x');
            if ($reservation === false) {
                throw new RuntimeException('install_database_failed');
            }
            fclose($reservation);
            $createdDatabase = $databasePath;

            // What this call may add, so that a failure leaves the folder ready for a second attempt.
            foreach ($input['packages'] as $package) {
                if ($package['kind'] === 'theme') {
                    $createdPaths[] = $root . '/var/templates/' . $package['id'];
                }
            }
            foreach (['contact', 'insights', 'release'] as $name) {
                $createdPaths[] = $root . '/var/sys/' . ($name === 'release' ? 'release.json' : $name . '.json');
            }
            $createdPaths = array_values(array_filter($createdPaths, static fn (string $path): bool => !file_exists($path)));
            $existingModules = $this->moduleFolders($root);

            $application = Bootstrap::boot($root, $filename);
            $application->migrate();
            $modules = $application->repositories()->modules();
            try {
                $this->installPackages($root, $application, $modules, $input['packages']);
            } finally {
                foreach (array_diff($this->moduleFolders($root), $existingModules) as $folder) {
                    $createdPaths[] = $root . '/var/modules/' . $folder;
                }
            }
            (new BundledModuleSynchronizer($application->root(), $application->database()))->synchronize();

            $this->createAccountAndContent($application, $modules, $input);
            $this->writeSettings($root, $input);

            UpdateSafety::markRelease($root, $this->version($root), 'install');
            $application->configuration()->replace([
                'database_file' => $filename,
                'lang' => $input['language'],
                'template' => $input['theme'],
                'defaultpage' => 'news',
                'title' => $input['title'],
                'site_url' => '',
                'site_description' => '',
                'mail_sender_name' => $input['title'],
                'mail_sender_email' => '',
                'debug' => false,
            ]);
            $done = true;

            return ['database' => $filename, 'theme' => $input['theme'], 'language' => $input['language']];
        } finally {
            if (!$done) {
                if ($application !== null) {
                    $application->database()->close();
                }
                if ($createdDatabase !== null) {
                    foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
                        if (is_file($createdDatabase . $suffix)) {
                            @unlink($createdDatabase . $suffix);
                        }
                    }
                }
                foreach ($createdPaths as $path) {
                    $this->remove($path);
                }
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return list<string> Themes present in var/templates that satisfy the theme contract. */
    public static function availableThemes(string $root): array
    {
        $themes = [];
        foreach (glob(rtrim($root, '/\\') . '/var/templates/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $name = basename($directory);
            if ($name !== 'shared' && !is_link($directory) && is_file($directory . '/index.tpl')
                && ThemeContract::validate($root, $name) === []) {
                $themes[] = $name;
            }
        }
        // Modern first: it is the default.
        usort($themes, static fn (string $a, string $b): int => [$a !== 'modern', $a] <=> [$b !== 'modern', $b]);

        return $themes;
    }

    private function validate(string $root, array $request): array
    {
        $text = static fn (string $key): string => is_string($request[$key] ?? null) ? trim($request[$key]) : '';
        $language = $text('language') === '' ? 'fr' : $text('language');
        if (!in_array($language, self::LANGUAGES, true)) {
            throw new RuntimeException('install_language_invalid');
        }
        $title = $text('title');
        $pseudo = $text('admin_pseudo');
        if ($title === '' || strlen($title) > 150 || preg_match('/\A[A-Za-z0-9_.-]{2,64}\z/', $pseudo) !== 1) {
            throw new RuntimeException('install_identity_invalid');
        }
        $email = $text('admin_email');
        $password = is_string($request['admin_password'] ?? null) ? $request['admin_password'] : '';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
            throw new RuntimeException('install_account_invalid');
        }
        $databaseName = $text('database_name');
        if ($databaseName !== '') {
            try {
                SiteConfiguration::databaseRelativePath($databaseName . '.sqlite');
            } catch (RuntimeException) {
                throw new RuntimeException('install_database_name_invalid');
            }
        }

        $packages = [];
        foreach ((array) ($request['packages'] ?? []) as $package) {
            if (!is_array($package) || !in_array($package['kind'] ?? null, ['module', 'theme'], true)
                || preg_match('/\A[A-Za-z0-9_-]{1,63}\z/', (string) ($package['id'] ?? '')) !== 1
                || !is_string($package['version'] ?? null) || !is_string($package['path'] ?? null)
                || !is_file($package['path'])) {
                throw new RuntimeException('install_package_invalid');
            }
            $packages[] = $package;
        }

        $theme = $text('theme') === '' ? 'modern' : $text('theme');
        $provided = array_filter($packages, static fn (array $p): bool => $p['kind'] === 'theme');
        if (preg_match('/\A[a-z0-9][a-z0-9-]{0,62}\z/', $theme) !== 1 || count($provided) > 1) {
            throw new RuntimeException('install_theme_invalid');
        }
        $onDisk = is_dir($root . '/var/templates/' . $theme);
        if ($onDisk) {
            if ($provided !== [] || !in_array($theme, self::availableThemes($root), true)) {
                throw new RuntimeException('install_theme_invalid');
            }
        } elseif ($provided === [] || array_values($provided)[0]['id'] !== $theme) {
            throw new RuntimeException('install_theme_invalid');
        }

        return [
            'language' => $language, 'title' => $title, 'admin_pseudo' => $pseudo, 'admin_email' => $email,
            'admin_password' => $password, 'database_name' => $databaseName, 'theme' => $theme, 'packages' => $packages,
        ];
    }

    private function assertLegacyDatabaseEmpty(string $root): void
    {
        $legacy = $root . '/database/portix2.sqlite';
        if (is_link($legacy)) {
            throw new RuntimeException('install_database_link');
        }
        if (!is_file($legacy)) {
            return;
        }
        $pdo = new PDO('sqlite:' . $legacy, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $hasUsers = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn() !== false;
        if (!$hasUsers || (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() !== 0) {
            throw new RuntimeException('install_database_exists');
        }
    }

    private function installPackages(string $root, object $application, ModuleRepository $modules, array $packages): void
    {
        foreach ($packages as $package) {
            if ($package['kind'] === 'module') {
                (new ModulePackageManager($application->database(), $modules, $root))->install(
                    $package['path'],
                    ['prefix' => $package['id'], 'version' => $package['version']]
                );
                continue;
            }
            $themes = new ThemePackageManager($root, $this->version($root));
            $plan = $themes->stage($package['path']);
            if ($plan['id'] !== $package['id'] || $plan['version'] !== $package['version'] || $plan['conflicts'] !== []) {
                $themes->cancel($plan['token']);
                throw new RuntimeException('install_package_invalid');
            }
            $themes->install($plan['token']);
        }
    }

    private function createAccountAndContent(object $application, ModuleRepository $modules, array $input): void
    {
        $repositories = $application->repositories();
        $menu = self::MENU[$input['language']];
        $entries = [['home', 'accueil.html']];
        foreach (['contact' => 'contact.html', 'dwl' => 'dwl.html'] as $prefix => $url) {
            if ($modules->findByPrefix($prefix) !== null) {
                $entries[] = [$prefix, $url];
            }
        }
        $seeder = $input['language'] === 'fr'
            ? new DefaultContentSeeder()
            : new DefaultContentSeeder(__DIR__ . '/default-content.' . $input['language'] . '.json');

        $application->database()->transaction(function (PDO $pdo) use ($repositories, $input, $menu, $entries, $seeder): void {
            $pseudo = $input['admin_pseudo'];
            $repositories->users()->create(
                $pseudo,
                password_hash($input['admin_password'], PASSWORD_DEFAULT),
                $input['admin_email'],
                $pseudo,
                '',
                true,
                true
            );
            foreach ($entries as [$key, $url]) {
                $repositories->menu()->create($menu[$key][0], $menu[$key][1], $url);
            }
            $seeder->seed($pdo, $pseudo, gmdate('Y-m-d H:i:s'));
        });
    }

    /** Written even when the feature is absent: they apply if it is added later. */
    private function writeSettings(string $root, array $input): void
    {
        PortixSettings::write('contact', [
            'recipient_name' => $input['admin_pseudo'],
            'notification_email' => $input['admin_email'],
            'sender_name' => $input['title'],
            'sender_email' => '',
            'retention_days' => 365,
        ], $root);
        PortixSettings::write('insights', [
            'mode' => 'minimal',
            'analytics_retention_days' => 730,
            'application_retention_days' => 30,
            'audit_retention_days' => 365,
            'last_purge_day' => '',
            'secret' => bin2hex(random_bytes(32)),
        ], $root);
    }

    /** @return list<string> */
    private function moduleFolders(string $root): array
    {
        return array_map('basename', glob($root . '/var/modules/*', GLOB_ONLYDIR) ?: []);
    }

    private function version(string $root): string
    {
        return trim((string) file_get_contents($root . '/VERSION'));
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $name) {
            $this->remove($path . '/' . $name);
        }
        @rmdir($path);
    }
}
