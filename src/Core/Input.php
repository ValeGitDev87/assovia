<?php
declare(strict_types=1);

namespace Assovia\Core;

/**
 * Pulizia di tutto quello che arriva da moduli e indirizzi, una volta sola all'inizio della richiesta (R47):
 * - testo con UTF-8 rovinato: i pezzi non validi diventano "?";
 * - caratteri invisibili di controllo (il "null" e simili) tolti; restano tabulazione e a capo;
 * - un elenco (campo[]=...) arriva solo nei campi che lo prevedono: altrove diventa testo vuoto,
 *   così il controllo del campo risponde con il suo messaggio invece di far fallire la pagina.
 */
final class Input
{
    /** Campi dei moduli che sono davvero elenchi (un livello: chiave => testo). */
    private const LIST_FIELDS = ['field', 'ids', 'level_name', 'level_plural', 'modules'];

    public static function cleanRequest(): void
    {
        $_POST = self::cleanTop($_POST);
        $_GET = self::cleanTop($_GET);
        $_REQUEST = array_merge($_GET, $_POST);
    }

    /** Testo pulito: UTF-8 valido e senza caratteri di controllo (tranne tabulazione e a capo). */
    public static function text(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) $value = mb_scrub($value, 'UTF-8');
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);
    }

    private static function cleanTop(array $data): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $key = self::text((string) $key);
            if (is_array($value)) {
                $clean[$key] = in_array($key, self::LIST_FIELDS, true) ? self::cleanList($value) : '';
            } else {
                $clean[$key] = self::text((string) $value);
            }
        }
        return $clean;
    }

    private static function cleanList(array $list): array
    {
        $clean = [];
        foreach ($list as $key => $value) {
            $clean[self::text((string) $key)] = is_array($value) ? '' : self::text((string) $value);
        }
        return $clean;
    }
}
