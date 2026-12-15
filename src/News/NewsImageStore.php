<?php
declare(strict_types=1);

namespace Assovia\News;

use Assovia\Core\ImageUpload;
use RuntimeException;

/**
 * Immagini delle news, in storage/uploads/news/t<associazione> (fuori dalla cartella pubblica).
 * Ridotte a 1200 pixel di larghezza al massimo, salvate come JPEG senza i dati della fotocamera.
 */
final class NewsImageStore
{
    private const MAX_WIDTH = 1200;
    private const FILE_PATTERN = '/^p[0-9]+-[a-f0-9]{16}\.jpg$/';

    /**
     * Controlla e prepara l'immagine prima di salvare la news, così un errore non lascia niente a metà.
     * @throws RuntimeException con un messaggio da mostrare
     */
    public static function prepare(array $upload): \GdImage
    {
        $source = ImageUpload::load($upload, 'L\'immagine', 200);
        $width = imagesx($source);
        $height = imagesy($source);
        if ($width <= self::MAX_WIDTH) {
            $image = imagecreatetruecolor($width, $height);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            imagecopy($image, $source, 0, 0, 0, 0, $width, $height);
            return $image;
        }
        $newHeight = (int) round($height * self::MAX_WIDTH / $width);
        $image = imagecreatetruecolor(self::MAX_WIDTH, $newHeight);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, self::MAX_WIDTH, $newHeight, $width, $height);
        return $image;
    }

    /** @throws RuntimeException */
    public static function save(\GdImage $image, int $tenantId, int $postId): string
    {
        $directory = self::directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Non riesco a salvare l\'immagine. Riprova tra poco.');
        }
        $name = 'p' . $postId . '-' . bin2hex(random_bytes(8)) . '.jpg';
        if (!imagejpeg($image, $directory . '/' . $name, 82)) {
            throw new RuntimeException('Non riesco a salvare l\'immagine. Riprova tra poco.');
        }
        return 'news/t' . $tenantId . '/' . $name;
    }

    public static function remove(?string $path): void
    {
        $file = self::file($path);
        if ($file !== null) @unlink($file);
    }

    /** Cancella tutte le immagini delle news di un'associazione (quando l'associazione viene eliminata). */
    public static function removeTenant(int $tenantId): void
    {
        $directory = self::directory($tenantId);
        if (!is_dir($directory)) return;
        foreach (glob($directory . '/*.jpg') ?: [] as $file) @unlink($file);
        @rmdir($directory);
    }

    /** Percorso sul disco, solo se il nome è nel formato atteso ed esiste. */
    public static function file(?string $path): ?string
    {
        if ($path === null || !preg_match('#^news/t([0-9]+)/([^/]+)$#', $path, $match)) return null;
        if (!preg_match(self::FILE_PATTERN, $match[2])) return null;
        $file = self::directory((int) $match[1]) . '/' . $match[2];
        return is_file($file) ? $file : null;
    }

    private static function directory(int $tenantId): string
    {
        return ASSOVIA_ROOT . '/storage/uploads/news/t' . $tenantId;
    }
}
