<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Tenant\AppIcon;
use Assovia\Tenant\Brand;
use Assovia\Tenant\LogoStore;
use Assovia\Tenant\TenantRepository;
use Flight;

/**
 * App installabile sul telefono (R43): ogni associazione ha il suo nome, colore e icona.
 * Manifest e icone sono pubblici come il logo, perché servono già nella pagina di accesso.
 * Il service worker non salva mai pagine con dati: solo la pagina "sei offline".
 */
final class InstallController
{
    public const OFFLINE_PATH = '/offline';
    private const OFFLINE_CACHE = 'assovia-offline-v1';

    /** Tag da mettere nell'<head> delle pagine di un'associazione. */
    public static function headTags(Brand $brand): string
    {
        if ($brand->slug === '') return '';
        $base = '/a/' . $brand->slug;
        $version = '?v=' . self::version($brand);
        return '<link rel="manifest" href="' . e(url($base . '/manifest.webmanifest') . $version) . '" data-sw="' . e(url('/sw.js')) . '">' . "\n"
            . '  <link rel="apple-touch-icon" href="' . e(url($base . '/icona/180') . $version) . '">' . "\n"
            . '  <meta name="mobile-web-app-capable" content="yes">' . "\n"
            . '  <meta name="apple-mobile-web-app-capable" content="yes">' . "\n"
            . '  <meta name="apple-mobile-web-app-title" content="' . e(self::shortName($brand->name)) . '">' . "\n";
    }

    public function manifest(string $slug): void
    {
        $tenant = $this->tenant($slug);
        if ($tenant === null) return;
        $brand = Brand::fromRow($tenant);
        $base = '/a/' . $brand->slug;
        $version = '?v=' . self::version($brand);
        $icons = [];
        foreach ([192, 512] as $size) {
            $icons[] = ['src' => url($base . '/icona/' . $size) . $version, 'sizes' => $size . 'x' . $size, 'type' => 'image/png', 'purpose' => 'any'];
        }
        $icons[] = ['src' => url($base . '/icona/512/ritagliabile') . $version, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];

        $manifest = [
            'id' => url($base),
            'name' => $brand->name,
            'short_name' => self::shortName($brand->name),
            'description' => 'Tessera, news ed eventi di ' . $brand->name,
            'lang' => 'it',
            'start_url' => url($base),
            'scope' => url('/'),
            'display' => 'standalone',
            'background_color' => '#FFFFFF',
            'theme_color' => $brand->color,
            'icons' => $icons,
        ];
        Flight::response()
            ->header('Content-Type', 'application/manifest+json; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=86400')
            ->write((string) json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    public function icon(string $slug, int $size, bool $maskable): void
    {
        $tenant = $this->tenant($slug);
        if ($tenant === null) return;
        if (!in_array($size, AppIcon::SIZES, true)) {
            Flight::notFound();
            return;
        }
        $logo = !empty($tenant['logo_path']) ? LogoStore::file((string) $tenant['logo_path']) : null;
        Flight::response()
            ->header('Content-Type', 'image/png')
            ->header('Cache-Control', 'public, max-age=86400')
            ->write(AppIcon::png($logo, $size, $maskable));
    }

    /** Service worker: alla pagina che non si carica per mancanza di rete risponde con "sei offline". */
    public function serviceWorker(): void
    {
        $offline = json_encode(url(self::OFFLINE_PATH), JSON_UNESCAPED_SLASHES);
        $cache = json_encode(self::OFFLINE_CACHE);
        $script = <<<JS
'use strict';
// Salva solo la pagina "sei offline": le pagine con i dati dei soci non finiscono mai nella memoria del telefono.
const OFFLINE_URL = {$offline};
const CACHE = {$cache};

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE)
      .then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' })))
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.mode !== 'navigate' || request.method !== 'GET') return;
  event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
});

JS;
        Flight::response()
            ->header('Content-Type', 'text/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache')
            ->write($script);
    }

    /** Pagina mostrata dall'app quando manca la rete. Non contiene dati: uguale per tutti. */
    public function offline(): void
    {
        $html = <<<'HTML'
<!DOCTYPE html>
<html lang="it">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Nessuna connessione</title>
  <style>
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#F4F6F9;color:#0B1E3A}
    main{max-width:22rem;margin:1.5rem;padding:2rem 1.5rem;background:#fff;border:1px solid #E2E6EC;border-radius:12px;text-align:center}
    h1{font-size:1.3rem;margin:0 0 .75rem}
    p{margin:0 0 1.5rem;line-height:1.5;color:#4A5568}
    a{display:inline-block;padding:.7rem 1.4rem;border-radius:8px;background:#0B1E3A;color:#fff;text-decoration:none;font-weight:600}
  </style>
</head>
<body>
  <main>
    <h1>Nessuna connessione</h1>
    <p>Per aprire l'app serve internet. Controlla il Wi-Fi o i dati del telefono e riprova.</p>
    <a href="">Riprova</a>
  </main>
</body>
</html>
HTML;
        Flight::response()
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('Cache-Control', 'public, max-age=3600')
            ->write($html);
    }

    /** Nome breve sotto l'icona: le prime parole che stanno in 12 caratteri. */
    public static function shortName(string $name): string
    {
        $name = trim($name);
        if (mb_strlen($name) <= 12) return $name;
        $short = '';
        foreach (preg_split('/\s+/u', $name) ?: [] as $word) {
            $next = $short === '' ? $word : $short . ' ' . $word;
            if (mb_strlen($next) > 12) break;
            $short = $next;
        }
        return $short !== '' ? $short : mb_substr($name, 0, 12);
    }

    /** Cambia quando cambiano nome, colore o logo: così il telefono riprende icona e manifest nuovi. */
    private static function version(Brand $brand): string
    {
        return substr(hash('sha256', $brand->name . '|' . $brand->color . '|' . $brand->logoUrl), 0, 10);
    }

    private function tenant(string $slug): ?array
    {
        $tenant = (new TenantRepository())->findBySlug($slug);
        if ($tenant === null || $tenant['status'] !== TenantRepository::STATUS_ACTIVE || !empty($tenant['is_platform'])) {
            Flight::notFound();
            return null;
        }
        return $tenant;
    }
}
