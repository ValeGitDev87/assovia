<?php
declare(strict_types=1);

namespace Assovia\Tenant;

use RuntimeException;

/**
 * Icona dell'app sul telefono: il logo dell'associazione (o il marchio ASSOVIA) al centro di un quadrato bianco.
 * "maskable" lascia più margine, perché Android può ritagliare l'icona a cerchio o a goccia.
 */
final class AppIcon
{
    public const SIZES = [180, 192, 512];

    /** Quanto spazio occupa il logo: 80% di norma, 56% nella zona sicura delle icone ritagliabili. */
    private const FILL = 0.80;
    private const FILL_MASKABLE = 0.56;

    /** PNG dell'icona. $logoFile = percorso del logo sul disco, null per il marchio ASSOVIA. */
    public static function png(?string $logoFile, int $size, bool $maskable): string
    {
        if (!in_array($size, self::SIZES, true)) throw new RuntimeException('Misura non prevista');
        $source = @imagecreatefrompng($logoFile ?? self::defaultFile());
        if ($source === false) $source = imagecreatefrompng(self::defaultFile());
        // Via i bordi vuoti del logo (dello stesso colore degli angoli, anche trasparenti), così riempie bene l'icona.
        $cropped = @imagecropauto($source, IMG_CROP_SIDES);
        if ($cropped instanceof \GdImage) $source = $cropped;

        $icon = imagecreatetruecolor($size, $size);
        imagefill($icon, 0, 0, imagecolorallocate($icon, 255, 255, 255));
        imagealphablending($icon, true);

        $box = $size * ($maskable ? self::FILL_MASKABLE : self::FILL);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = $box / max($width, $height);
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        imagecopyresampled(
            $icon, $source,
            intdiv($size - $newWidth, 2), intdiv($size - $newHeight, 2), 0, 0,
            $newWidth, $newHeight, $width, $height,
        );

        ob_start();
        imagepng($icon, null, 9);
        return (string) ob_get_clean();
    }

    private static function defaultFile(): string
    {
        return dirname(__DIR__, 2) . '/assets/img/app-icon.png';
    }
}
