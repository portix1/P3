<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use RuntimeException;

/**
 * Fichiers de la galerie (var/uploads/galerie) : trois tailles WebP par image, écrites à l'envoi.
 * Aucun fichier d'origine n'est gardé ; les informations de l'appareil disparaissent au réencodage.
 */
final class GalerieFiles
{
    public const SIZES = [480, 1200, 2400];
    public const DIRECTORY = 'var/uploads/galerie';
    private const MAX_UPLOAD_BYTES = 8388608;
    private const MAX_SOURCE_PIXELS = 16000000;
    private const LOSSLESS_LIMIT = 1572864;

    private readonly string $directory;

    public function __construct(private readonly string $root)
    {
        require_once $root . '/includes/class/image_storage.class.php';
        $this->directory = $root . '/' . self::DIRECTORY;
    }

    public static function url(string $file, int $size): string
    {
        return self::DIRECTORY . '/' . $file . '-' . $size . '.webp';
    }

    public function exists(string $file): bool
    {
        return preg_match('/^[a-f0-9]{32}$/D', $file) === 1 && is_file($this->path($file, 2400));
    }

    /** @return array{file:string,width:int,height:int,size_bytes:int} */
    public function store(array $upload): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('galerie_error_too_big');
        }
        $temporary = (string) ($upload['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || $temporary === '' || !is_file($temporary)
            || (PHP_SAPI !== 'cli' && !is_uploaded_file($temporary))) {
            throw new RuntimeException('galerie_error_upload');
        }
        if ((int) filesize($temporary) > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('galerie_error_too_big');
        }
        if (!function_exists('imagewebp')) {
            throw new RuntimeException('galerie_error_webp');
        }
        $description = @getimagesize($temporary);
        $mime = is_array($description) ? strtolower((string) ($description['mime'] ?? '')) : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new RuntimeException('galerie_error_format');
        }
        if ((int) $description[0] * (int) $description[1] > self::MAX_SOURCE_PIXELS) {
            throw new RuntimeException('galerie_error_pixels');
        }
        $image = @imagecreatefromstring((string) file_get_contents($temporary));
        if ($image === false) {
            throw new RuntimeException('galerie_error_format');
        }
        if ($mime === 'image/jpeg') {
            $image = \PortixImageStorage::orient($image, \PortixImageStorage::jpegOrientation($temporary));
        }
        try {
            return $this->write($image, $mime === 'image/png');
        } finally {
            imagedestroy($image);
        }
    }

    /** Tourne d'un quart de tour vers la droite, sous un nouveau nom. */
    public function rotate(string $file): array
    {
        if (!$this->exists($file)) {
            throw new RuntimeException('galerie_error_missing_file');
        }
        $source = @imagecreatefromwebp($this->path($file, 2400));
        $rotated = $source === false ? false : imagerotate($source, -90, 0);
        if ($rotated === false) {
            throw new RuntimeException('galerie_error_upload');
        }
        imagedestroy($source);
        try {
            return $this->write($rotated, false);
        } finally {
            imagedestroy($rotated);
        }
    }

    public function delete(string $file): void
    {
        if (preg_match('/^[a-f0-9]{32}$/D', $file) !== 1) {
            return;
        }
        foreach (self::SIZES as $size) {
            if (is_file($this->path($file, $size))) {
                @unlink($this->path($file, $size));
            }
        }
    }

    /** Images présentes sur le disque mais absentes de la base (après un retour en arrière). */
    public function orphans(array $known): array
    {
        $found = [];
        foreach (glob($this->directory . '/*-2400.webp') ?: [] as $path) {
            $file = substr(basename($path), 0, -strlen('-2400.webp'));
            if (preg_match('/^[a-f0-9]{32}$/D', $file) === 1 && !isset($known[$file])) {
                $found[] = $file;
            }
        }
        return $found;
    }

    /** @return array{file:string,width:int,height:int,size_bytes:int} */
    public function describe(string $file): array
    {
        $path = $this->path($file, 2400);
        $size = @getimagesize($path);
        return ['file' => $file, 'width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0), 'size_bytes' => (int) @filesize($path)];
    }

    private function path(string $file, int $size): string
    {
        return $this->directory . '/' . $file . '-' . $size . '.webp';
    }

    /** @return array{file:string,width:int,height:int,size_bytes:int} */
    private function write(\GdImage $image, bool $keepSharp): array
    {
        $this->prepareDirectory();
        $file = bin2hex(random_bytes(16));
        $result = [];
        try {
            foreach (self::SIZES as $limit) {
                $copy = $this->fit($image, $limit);
                $path = $this->path($file, $limit);
                $written = false;
                // Une capture d'écran garde son texte net tant que le fichier reste raisonnable.
                if ($keepSharp && defined('IMG_WEBP_LOSSLESS')) {
                    $written = imagewebp($copy, $path, IMG_WEBP_LOSSLESS) && (clearstatcache() || true) && filesize($path) <= self::LOSSLESS_LIMIT;
                }
                if (!$written) {
                    $written = imagewebp($copy, $path, $limit === 480 ? 80 : 84);
                }
                if ($limit === 2400) {
                    $result = ['file' => $file, 'width' => imagesx($copy), 'height' => imagesy($copy)];
                }
                if ($copy !== $image) {
                    imagedestroy($copy);
                }
                clearstatcache();
                if (!$written || (int) @filesize($path) < 1) {
                    throw new RuntimeException('galerie_error_disk');
                }
                @chmod($path, 0644);
            }
        } catch (\Throwable $error) {
            $this->delete($file);
            throw $error;
        }
        return $result + ['size_bytes' => (int) filesize($this->path($file, 2400))];
    }

    private function fit(\GdImage $image, int $limit): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $limit / max($width, $height));
        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        if ($target === false) {
            throw new RuntimeException('galerie_error_memory');
        }
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        return $target;
    }

    private function prepareDirectory(): void
    {
        if (is_link($this->directory) || (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory))) {
            throw new RuntimeException('galerie_error_disk');
        }
        $target = $this->directory . '/.htaccess';
        $template = dirname(__DIR__) . '/assets/uploads.htaccess';
        if (is_link($target) || (!is_file($target) && !copy($template, $target)) || !is_writable($this->directory)) {
            throw new RuntimeException('galerie_error_disk');
        }
        // Marqueur : « Données conservées » peut effacer ce dossier avec les tables du module.
        if (!is_file($this->directory . '/.p3-owner') && file_put_contents($this->directory . '/.p3-owner', 'galerie') === false) {
            throw new RuntimeException('galerie_error_disk');
        }
    }
}
