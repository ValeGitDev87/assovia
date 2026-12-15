<?php
declare(strict_types=1);

namespace Assovia\Core;

use RuntimeException;

/**
 * Immagine caricata da un modulo: controlli comuni (dimensione, tipo, pixel) e raddrizzamento
 * delle foto fatte col telefono. Chi la usa decide come ritagliarla e dove salvarla.
 */
final class ImageUpload
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    /**
     * @param string $what come chiamarla nei messaggi, es. "La foto" o "L'immagine"
     * @throws RuntimeException con un messaggio da mostrare
     */
    public static function load(array $upload, string $what, int $minSide): \GdImage
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) throw new RuntimeException("$what: scegli il file da caricare.");
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::MAX_BYTES) {
            throw new RuntimeException("$what è troppo grande: al massimo 8 MB.");
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException("$what non è arrivata. Riprova.");
        }
        $file = (string) $upload['tmp_name'];
        $info = @getimagesize($file);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException("$what deve essere un'immagine JPG, PNG o WebP.");
        }
        if ($info[0] < $minSide || $info[1] < $minSide || $info[0] > 12000 || $info[1] > 12000) {
            throw new RuntimeException("$what è troppo piccola: serve almeno $minSide pixel per lato.");
        }
        $image = @imagecreatefromstring((string) file_get_contents($file));
        if ($image === false) throw new RuntimeException("Non riesco a leggere questa immagine. Prova con un'altra.");
        return self::rotateByExif($image, $file, $info[2]);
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
