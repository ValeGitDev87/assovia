<?php
declare(strict_types=1);

namespace Assovia\Content;

use Assovia\Core\ImageUpload;
use RuntimeException;

/**
 * Immagini di news ed eventi, in storage/uploads/<news|events>/t<associazione> (fuori dalla cartella pubblica).
 * Ridotte a 1200 pixel di larghezza al massimo, salvate come JPEG senza i dati della fotocamera.
 */
final class ContentImageStore
{
    public const NEWS = 'news';
    public const EVENTS = 'events';
    /** Cartella => iniziale del nome del file */
    private const KINDS = [self::NEWS => 'p', self::EVENTS => 'e'];
    private const MAX_WIDTH = 1200;

    /**
     * Controlla e prepara l'immagine prima di salvare news o evento, così un errore non lascia niente a metà.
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
    public static function save(\GdImage $image, string $kind, int $tenantId, int $id): string
    {
        $directory = self::directory($kind, $tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Non riesco a salvare l\'immagine. Riprova tra poco.');
        }
        $name = self::KINDS[$kind] . $id . '-' . bin2hex(random_bytes(8)) . '.jpg';
        if (!imagejpeg($image, $directory . '/' . $name, 82)) {
            throw new RuntimeException('Non riesco a salvare l\'immagine. Riprova tra poco.');
        }
        return $kind . '/t' . $tenantId . '/' . $name;
    }

    public static function remove(?string $path): void
    {
        $file = self::file($path);
        if ($file !== null) @unlink($file);
    }

    /** Cancella tutte le immagini di news ed eventi di un'associazione (quando l'associazione viene eliminata). */
    public static function removeTenant(int $tenantId): void
    {
        foreach (array_keys(self::KINDS) as $kind) {
            $directory = self::directory($kind, $tenantId);
            if (!is_dir($directory)) continue;
            foreach (glob($directory . '/*.jpg') ?: [] as $file) @unlink($file);
            @rmdir($directory);
        }
    }

    /** Percorso sul disco, solo se il nome è nel formato atteso ed esiste. */
    public static function file(?string $path): ?string
    {
        if ($path === null || !preg_match('#^(news|events)/t([0-9]+)/([pe][0-9]+-[a-f0-9]{16}\.jpg)$#', $path, $match)) return null;
        if ($match[3][0] !== self::KINDS[$match[1]]) return null;
        $file = self::directory($match[1], (int) $match[2]) . '/' . $match[3];
        return is_file($file) ? $file : null;
    }

    private static function directory(string $kind, int $tenantId): string
    {
        return ASSOVIA_ROOT . '/storage/uploads/' . $kind . '/t' . $tenantId;
    }
}
