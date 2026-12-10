<?php
declare(strict_types=1);

namespace Assovia\Tenant;

use RuntimeException;

/**
 * Loghi delle associazioni, in storage/uploads/logos (fuori dalla cartella pubblica).
 * Ogni logo caricato viene riletto e risalvato come PNG: così nel file non resta niente oltre all'immagine.
 */
final class LogoStore
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    private const MAX_SIDE = 512;
    private const FILE_PATTERN = '/^t[0-9]+-[a-f0-9]{16}\.png$/';

    /**
     * Salva il logo caricato e restituisce il percorso da mettere in tenants.logo_path ("logos/t12-....png").
     * @throws RuntimeException con un messaggio da mostrare all'utente
     */
    public static function store(int $tenantId, array $upload): string
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::MAX_BYTES) {
            throw new RuntimeException('Il logo è troppo grande: al massimo 2 MB.');
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
            throw new RuntimeException('Il logo non è arrivato. Riprova.');
        }
        $info = @getimagesize((string) $upload['tmp_name']);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Il logo deve essere un\'immagine PNG, JPG o WebP.');
        }
        if ($info[0] < 32 || $info[1] < 32 || $info[0] > 6000 || $info[1] > 6000) {
            throw new RuntimeException('Il logo deve essere tra 32 e 6000 pixel per lato.');
        }
        $source = @imagecreatefromstring((string) file_get_contents((string) $upload['tmp_name']));
        if ($source === false) throw new RuntimeException('Non riesco a leggere questa immagine. Prova con un altro file.');

        // Ridotto a massimo 512 pixel sul lato lungo, con la trasparenza.
        $scale = min(1, self::MAX_SIDE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $scale));
        $height = max(1, (int) round($info[1] * $scale));
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);

        $directory = self::directory();
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException('Non riesco a salvare il logo. Riprova tra poco.');
        }
        $name = 't' . $tenantId . '-' . bin2hex(random_bytes(8)) . '.png';
        if (!imagepng($image, $directory . '/' . $name, 9)) {
            throw new RuntimeException('Non riesco a salvare il logo. Riprova tra poco.');
        }
        return 'logos/' . $name;
    }

    /** Cancella il file di un logo (se è un nostro file). */
    public static function remove(?string $path): void
    {
        $file = self::file($path);
        if ($file !== null) @unlink($file);
    }

    /** Percorso sul disco di un logo salvato, solo se il nome è nel formato atteso ed esiste. */
    public static function file(?string $path): ?string
    {
        if ($path === null || !str_starts_with($path, 'logos/')) return null;
        $name = substr($path, 6);
        if (!preg_match(self::FILE_PATTERN, $name)) return null;
        $file = self::directory() . '/' . $name;
        return is_file($file) ? $file : null;
    }

    private static function directory(): string
    {
        return ASSOVIA_ROOT . '/storage/uploads/logos';
    }
}
