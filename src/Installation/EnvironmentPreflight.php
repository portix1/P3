<?php
declare(strict_types=1);

namespace Portix\Installation;

use Throwable;

final class EnvironmentPreflight
{
    /** @var list<string> */
    private const REQUIRED_EXTENSIONS = [
        'pdo',
        'pdo_sqlite',
        'session',
        'dom',
        'gd',
        'iconv',
        'fileinfo',
        'mbstring',
        'zip',
    ];

    /** @var list<string> */
    private const WRITABLE_DIRECTORIES = [
        'database',
        'sessions',
        'tmp',
        'var/sys',
        'var/private',
        'var/private/downloads',
        'var/uploads/images',
    ];

    /** French texts are the keys; English is the only translation. */
    private const ENGLISH = [
        'PHP 8.2 ou plus récent' => 'PHP 8.2 or newer',
        'Version détectée : ' => 'Detected version: ',
        'Extension PHP ' => 'PHP extension ',
        'Disponible' => 'Available',
        'Extension manquante' => 'Missing extension',
        'Support WebP de PHP GD' => 'WebP support in PHP GD',
        'Fonction imagewebp() absente' => 'Function imagewebp() is missing',
        'Impossible de créer le dossier.' => 'The folder could not be created.',
        ' Une correction des permissions a été tentée.' => ' A permission fix was attempted.',
        'Dossier créé' => 'Folder created',
        'Dossier présent' => 'Folder present',
        'permissions préparées' => 'permissions prepared',
        'écriture et suppression vérifiées' => 'writing and deleting checked',
        'Échec du contrôle : ' => 'Check failed: ',
        'PHP ne peut pas écrire dans ce dossier.' => 'PHP cannot write in this folder.',
        'Le fichier de contrôle a été écrit mais ne peut pas être relu correctement.' => 'The test file was written but cannot be read back.',
        'PHP peut écrire mais ne peut pas supprimer un fichier dans ce dossier.' => 'PHP can write but cannot delete a file in this folder.',
    ];

    public function __construct(private readonly string $root, private readonly string $language = 'fr')
    {
    }

    private function t(string $french): string
    {
        return $this->language === 'en' ? (self::ENGLISH[$french] ?? $french) : $french;
    }

    /**
     * @return array{
     *     ok: bool,
     *     checks: list<array{label:string, ok:bool, detail:string}>,
     *     directories: list<array{label:string, ok:bool, detail:string}>
     * }
     */
    public function run(): array
    {
        $checks = [];
        $phpOk = PHP_VERSION_ID >= 80200;
        $checks[] = [
            'label' => $this->t('PHP 8.2 ou plus récent'),
            'ok' => $phpOk,
            'detail' => $this->t('Version détectée : ') . PHP_VERSION,
        ];

        foreach (self::REQUIRED_EXTENSIONS as $extension) {
            $loaded = extension_loaded($extension);
            $checks[] = [
                'label' => $this->t('Extension PHP ') . $extension,
                'ok' => $loaded,
                'detail' => $this->t($loaded ? 'Disponible' : 'Extension manquante'),
            ];
        }

        $webp = function_exists('imagewebp');
        $checks[] = [
            'label' => $this->t('Support WebP de PHP GD'),
            'ok' => $webp,
            'detail' => $this->t($webp ? 'Disponible' : 'Fonction imagewebp() absente'),
        ];

        $directories = [];
        foreach (self::WRITABLE_DIRECTORIES as $relative) {
            $directories[] = $this->prepareDirectory($relative);
        }

        $ok = true;
        foreach (array_merge($checks, $directories) as $check) {
            if (!$check['ok']) {
                $ok = false;
                break;
            }
        }

        return [
            'ok' => $ok,
            'checks' => $checks,
            'directories' => $directories,
        ];
    }

    /** @return list<string> */
    public static function writableDirectories(): array
    {
        return self::WRITABLE_DIRECTORIES;
    }

    /** @return array{label:string, ok:bool, detail:string} */
    private function prepareDirectory(string $relative): array
    {
        $directory = $this->root . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        $created = false;
        $chmodAttempted = false;

        try {
            if (!is_dir($directory)) {
                if (!@mkdir($directory, 0770, true) && !is_dir($directory)) {
                    return [
                        'label' => $relative . '/',
                        'ok' => false,
                        'detail' => $this->t('Impossible de créer le dossier.'),
                    ];
                }
                $created = true;
            }

            if (DIRECTORY_SEPARATOR !== '\\') {
                if ($created) {
                    @chmod($directory, 0770);
                    $chmodAttempted = true;
                } elseif (!is_writable($directory)) {
                    @chmod($directory, 0770);
                    $chmodAttempted = true;
                }
            }

            clearstatcache(true, $directory);
            $writeTest = $this->testWriteAndDelete($directory);
            if (!$writeTest['ok']) {
                return [
                    'label' => $relative . '/',
                    'ok' => false,
                    'detail' => $writeTest['detail']
                        . ($chmodAttempted ? $this->t(' Une correction des permissions a été tentée.') : ''),
                ];
            }

            $detailParts = [];
            $detailParts[] = $this->t($created ? 'Dossier créé' : 'Dossier présent');
            if ($chmodAttempted && DIRECTORY_SEPARATOR !== '\\') {
                $detailParts[] = $this->t('permissions préparées');
            }
            $detailParts[] = $this->t('écriture et suppression vérifiées');

            return [
                'label' => $relative . '/',
                'ok' => true,
                'detail' => implode(', ', $detailParts) . '.',
            ];
        } catch (Throwable $error) {
            return [
                'label' => $relative . '/',
                'ok' => false,
                'detail' => $this->t('Échec du contrôle : ') . $error->getMessage(),
            ];
        }
    }

    /** @return array{ok:bool, detail:string} */
    private function testWriteAndDelete(string $directory): array
    {
        $probe = $directory . DIRECTORY_SEPARATOR . '.portix-write-test-' . bin2hex(random_bytes(6));
        $payload = 'portix-' . bin2hex(random_bytes(8));

        $written = @file_put_contents($probe, $payload, LOCK_EX);
        if ($written === false) {
            return [
                'ok' => false,
                'detail' => $this->t('PHP ne peut pas écrire dans ce dossier.'),
            ];
        }

        $read = @file_get_contents($probe);
        if ($read !== $payload) {
            @unlink($probe);
            return [
                'ok' => false,
                'detail' => $this->t('Le fichier de contrôle a été écrit mais ne peut pas être relu correctement.'),
            ];
        }

        if (!@unlink($probe)) {
            return [
                'ok' => false,
                'detail' => $this->t('PHP peut écrire mais ne peut pas supprimer un fichier dans ce dossier.'),
            ];
        }

        return ['ok' => true, 'detail' => 'OK'];
    }
}
