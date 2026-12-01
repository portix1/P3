<?php
declare(strict_types=1);

namespace Portix\Installation;

use PDO;
use Throwable;

/**
 * Finds a site that is already installed even when its configuration (var/sys/config.json) is gone.
 *
 * Without this check, a lost configuration file (FTP transfer, failed update, manual mistake) reopened
 * install.php to anyone, who could then create a new administrator. A database holding accounts, or a
 * database that cannot be read, blocks the installer whatever its file name.
 */
final class ExistingSiteDetector
{
    /** True when the database folder holds a site the installer must not replace. */
    public static function found(string $root): bool
    {
        foreach (glob(rtrim($root, '/\\') . '/database/*.sqlite') ?: [] as $file) {
            if (self::holdsSite($file)) {
                return true;
            }
        }
        return false;
    }

    private static function holdsSite(string $file): bool
    {
        if (is_link($file)) {
            return true; // Unexpected: never install over it.
        }
        if (!is_file($file) || filesize($file) === 0) {
            return false; // Name reserved by an interrupted installation, nothing inside.
        }
        try {
            $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];
            if (defined('PDO::SQLITE_ATTR_OPEN_FLAGS')) {
                $options[PDO::SQLITE_ATTR_OPEN_FLAGS] = PDO::SQLITE_OPEN_READONLY;
            }
            $pdo = new PDO('sqlite:' . $file, null, null, $options);
            $hasUsers = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn() !== false;
            return $hasUsers && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
        } catch (Throwable) {
            return true; // Unreadable or locked: assume a real site rather than overwrite it.
        }
    }
}
