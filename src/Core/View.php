<?php
declare(strict_types=1);

namespace Assovia\Core;

use Assovia\Tenant\Brand;
use Flight;

/** Compone le pagine: il contenuto (views/nome.php) dentro la cornice comune (views/layout.php). */
final class View
{
    /** Prepara la pagina come risposta di un indirizzo normale. */
    public static function render(string $template, array $data = [], int $status = 200): void
    {
        Flight::response()
            ->status($status)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->write(self::html($template, $data));
    }

    /** Invia subito la pagina: usato dalle pagine di errore, fuori dal giro normale. */
    public static function send(string $template, array $data = [], int $status = 200): void
    {
        Flight::response()
            ->clearBody()
            ->status($status)
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->write(self::html($template, $data))
            ->send();
    }

    private static function html(string $template, array $data): string
    {
        $data += [
            'title' => Config::appName(),
            'brand' => Brand::default(),
            'user' => null,
        ];
        $data['content'] = self::capture($template, $data);
        return self::capture('layout', $data);
    }

    private static function capture(string $template, array $data): string
    {
        $file = ASSOVIA_ROOT . '/views/' . $template . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        return (string) ob_get_clean();
    }
}
