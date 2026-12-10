<?php
declare(strict_types=1);

namespace Assovia\Members;

use RuntimeException;

/**
 * Foto tessera dei soci, in storage/uploads/photos/t<associazione> (fuori dalla cartella pubblica).
 * Ritaglio automatico al centro in formato tessera 3:4 (R34), salvata come JPEG 600x800:
 * nel file resta solo l'immagine, senza dati della fotocamera (posizione, data).
 */
final class PhotoStore
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const WIDTH = 600;
    private const HEIGHT = 800;
    private const FILE_PATTERN = '/^m[0-9]+-[a-f0-9]{16}\.jpg$/';

    /** @throws RuntimeException con un messaggio da mostrare */
    public static function store(int $tenantId, int $memberId, array $upload): string
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Scegli la foto da caricare.');
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::MAX_BYTES) {
            throw new RuntimeException('La foto è troppo grande: al massimo 8 MB.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException('La foto non è arrivata. Riprova.');
        }
        $file = (string) $upload['tmp_name'];
        $info = @getimagesize($file);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('La foto deve essere un\'immagine JPG, PNG o WebP.');
        }
        if ($info[0] < 150 || $info[1] < 150 || $info[0] > 12000 || $info[1] > 12000) {
            throw new RuntimeException('La foto è troppo piccola: serve almeno 150 pixel per lato.');
        }
        $source = @imagecreatefromstring((string) file_get_contents($file));
        if ($source === false) throw new RuntimeException('Non riesco a leggere questa foto. Prova con un\'altra.');
        $source = self::rotateByExif($source, $file, $info[2]);

        // Ritaglio al centro nelle proporzioni 3:4, poi riduzione a 600x800.
        $width = imagesx($source);
        $height = imagesy($source);
        $cropWidth = min($width, (int) round($height * self::WIDTH / self::HEIGHT));
        $cropHeight = min($height, (int) round($cropWidth * self::HEIGHT / self::WIDTH));
        $x = (int) (($width - $cropWidth) / 2);
        $y = (int) max(0, ($height - $cropHeight) / 3); // un po' più in alto del centro: di solito il viso è lì
        $photo = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        imagecopyresampled($photo, $source, 0, 0, $x, $y, self::WIDTH, self::HEIGHT, $cropWidth, $cropHeight);

        $directory = self::directory($tenantId);
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Non riesco a salvare la foto. Riprova tra poco.');
        }
        $name = 'm' . $memberId . '-' . bin2hex(random_bytes(8)) . '.jpg';
        if (!imagejpeg($photo, $directory . '/' . $name, 85)) {
            throw new RuntimeException('Non riesco a salvare la foto. Riprova tra poco.');
        }
        return 'photos/t' . $tenantId . '/' . $name;
    }

    public static function remove(?string $path): void
    {
        $file = self::file($path);
        if ($file !== null) @unlink($file);
    }

    /** Cancella tutte le foto di un'associazione (quando l'associazione viene eliminata). */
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
        if ($path === null || !preg_match('#^photos/t([0-9]+)/([^/]+)$#', $path, $match)) return null;
        if (!preg_match(self::FILE_PATTERN, $match[2])) return null;
        $file = self::directory((int) $match[1]) . '/' . $match[2];
        return is_file($file) ? $file : null;
    }

    private static function directory(int $tenantId): string
    {
        return ASSOVIA_ROOT . '/storage/uploads/photos/t' . $tenantId;
    }

    /** Le foto fatte col telefono spesso sono "girate": si raddrizzano come le mostra il telefono. */
    private static function rotateByExif(\GdImage $image, string $file, int $type): \GdImage
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($file);
        $angle = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle === 0) return $image;
        $rotated = imagerotate($image, $angle, 0);
        return $rotated === false ? $image : $rotated;
    }
}
