<?php
declare(strict_types=1);

namespace Assovia\Tenant;

use Assovia\Core\Config;

/**
 * Marchio mostrato nelle pagine (white label): nome, colore e logo dell'associazione.
 * Senza associazione (pagina iniziale, area super admin) vale il marchio ASSOVIA.
 */
final class Brand
{
    /** Colori del logo ASSOVIA: verde acqua e blu notte. */
    public const DEFAULT_COLOR = '#16A085';
    public const NAVY = '#0B1E3A';

    private function __construct(
        public readonly string $name,
        public readonly string $color,
        public readonly string $textOnColor,
        public readonly bool $custom,
        public readonly string $slug,
        public readonly bool $hasLogo,
        /** Indirizzo del logo dell'associazione, vuoto se non c'è */
        public readonly string $logoUrl = '',
    ) {
    }

    public static function default(): self
    {
        return new self(Config::appName(), self::DEFAULT_COLOR, self::readableTextOn(self::DEFAULT_COLOR), false, '', false);
    }

    /** Marchio dell'associazione dell'utente collegato; ASSOVIA per lo staff della piattaforma. */
    public static function forUser(array $user): self
    {
        if (!empty($user['is_platform_admin'])) return self::default();
        return self::fromRow([
            'name' => $user['tenant_name'] ?? '',
            'slug' => $user['tenant_slug'] ?? '',
            'brand_color' => $user['brand_color'] ?? null,
            'logo_path' => $user['logo_path'] ?? null,
        ]);
    }

    /** Marchio da una riga di tenants (name, slug, brand_color, logo_path). */
    public static function fromRow(array $row): self
    {
        $name = trim((string) ($row['name'] ?? ''));
        $color = (string) ($row['brand_color'] ?? '');
        // Il colore finisce dentro la pagina: si accetta solo il formato #RRGGBB.
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) $color = self::DEFAULT_COLOR;
        return new self(
            $name !== '' ? $name : Config::appName(),
            $color,
            self::readableTextOn($color),
            $name !== '',
            (string) ($row['slug'] ?? ''),
            !empty($row['logo_path']),
            self::logoUrl((string) ($row['slug'] ?? ''), $row['logo_path'] ?? null),
        );
    }

    /** Indirizzo pubblico del logo: /logo/<slug>/<file>. Il nome del file cambia a ogni caricamento. */
    public static function logoUrl(string $slug, ?string $logoPath): string
    {
        if ($slug === '' || $logoPath === null || $logoPath === '') return '';
        return url('/logo/' . $slug . '/' . basename($logoPath));
    }

    /** Testo scuro o chiaro, a seconda di quale si legge meglio sopra il colore dato. */
    public static function readableTextOn(string $color): string
    {
        [$r, $g, $b] = array_map('hexdec', str_split(substr($color, 1), 2));
        $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
        return $luminance > 0.6 ? self::NAVY : '#FFFFFF';
    }
}
