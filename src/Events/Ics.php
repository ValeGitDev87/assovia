<?php
declare(strict_types=1);

namespace Assovia\Events;

use Assovia\Core\Config;

/** File .ics per "Aggiungi al calendario" del telefono (un solo evento, orari in UTC). */
final class Ics
{
    public static function forEvent(array $event, string $organizer, string $detailUrl): string
    {
        $start = strtotime($event['starts_at'] . ' UTC');
        $end = !empty($event['ends_at']) ? strtotime($event['ends_at'] . ' UTC') : $start + 2 * 3600;
        $host = (string) (parse_url(Config::absoluteUrl('/'), PHP_URL_HOST) ?: 'assovia.it');
        $description = trim(mb_substr((string) $event['description'], 0, 1500) . "\n\n" . $detailUrl);
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//ASSOVIA//Eventi//IT',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:evento-' . (int) $event['id'] . '@' . $host,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART:' . gmdate('Ymd\THis\Z', $start),
            'DTEND:' . gmdate('Ymd\THis\Z', $end),
            'SUMMARY:' . self::text(($event['cancelled_at'] !== null ? 'ANNULLATO - ' : '') . $event['title']),
            'DESCRIPTION:' . self::text($description),
            'URL:' . self::text($detailUrl),
            'ORGANIZER;CN=' . self::param($organizer) . ':mailto:noreply@' . $host,
        ];
        $place = EventFormat::place($event);
        if ($place !== '') $lines[] = 'LOCATION:' . self::text($place);
        if ($event['cancelled_at'] !== null) $lines[] = 'STATUS:CANCELLED';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map([self::class, 'fold'], $lines)) . "\r\n";
    }

    /** Testo con le virgole, i punti e virgola e gli a capo protetti (RFC 5545). */
    private static function text(string $value): string
    {
        $value = str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ["\\\\", '\;', '\,', '\n', '\n', ''], $value);
        return (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $value);
    }

    private static function param(string $value): string
    {
        return '"' . str_replace(['"', "\r", "\n"], '', $value) . '"';
    }

    /** Righe di al massimo 75 byte, continuate con uno spazio, senza spezzare le lettere accentate. */
    private static function fold(string $line): string
    {
        $out = '';
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > 74) {
                $out .= $current . "\r\n ";
                $current = '';
            }
            $current .= $char;
        }
        return $out . $current;
    }
}
