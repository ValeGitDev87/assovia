<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Tenant\LogoStore;
use Assovia\Tenant\TenantRepository;
use Flight;

/**
 * Logo di un'associazione, mostrato anche nella pagina di accesso (prima del login).
 * Il nome del file cambia a ogni caricamento: il browser può tenerlo in memoria a lungo.
 */
final class LogoController
{
    public function show(string $slug, string $file): void
    {
        $tenant = (new TenantRepository())->findBySlug($slug);
        $path = $tenant !== null && $tenant['status'] === TenantRepository::STATUS_ACTIVE ? ($tenant['logo_path'] ?? null) : null;
        $disk = $path !== null && basename((string) $path) === $file ? LogoStore::file((string) $path) : null;
        if ($disk === null) {
            Flight::notFound();
            return;
        }
        Flight::response()
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'public, max-age=31536000, immutable')
            ->header('Content-Length', (string) filesize($disk))
            ->write((string) file_get_contents($disk));
    }
}
