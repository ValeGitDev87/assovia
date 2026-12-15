<?php
declare(strict_types=1);

namespace Assovia\Events;

/** Date e luogo degli eventi scritti per le persone: "sabato 20 dicembre 2026, 10:00–13:00". */
final class EventFormat
{
    private const DAYS = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
    private const MONTHS = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];

    /** Giorno e ora, con la fine se c'è (stesso giorno: solo l'ora; altrimenti anche la data). */
    public static function when(array $event): string
    {
        $text = self::day((string) $event['starts_at']) . ', ' . local_date($event['starts_at'], 'H:i');
        if (!empty($event['ends_at'])) {
            $sameDay = local_date($event['starts_at'], 'Y-m-d') === local_date($event['ends_at'], 'Y-m-d');
            $text .= $sameDay ? '–' . local_date($event['ends_at'], 'H:i') : ' – ' . self::day((string) $event['ends_at']) . ', ' . local_date($event['ends_at'], 'H:i');
        }
        return $text;
    }

    /** "sabato 20 dicembre 2026" */
    public static function day(string $utc): string
    {
        return self::DAYS[(int) local_date($utc, 'w')] . ' ' . local_date($utc, 'j') . ' ' . self::MONTHS[(int) local_date($utc, 'n') - 1] . ' ' . local_date($utc, 'Y');
    }

    /** Per il riquadro con la data: ['20', 'dic'] */
    public static function badge(string $utc): array
    {
        return [local_date($utc, 'j'), mb_substr(self::MONTHS[(int) local_date($utc, 'n') - 1], 0, 3)];
    }

    /** "Palazzetto · Via Roma 1, Milano (MI)", vuoto se non c'è niente. */
    public static function place(array $event): string
    {
        $town = !empty($event['municipality_name'])
            ? $event['municipality_name'] . (!empty($event['province_code']) ? ' (' . $event['province_code'] . ')' : '')
            : '';
        $street = implode(', ', array_filter([(string) ($event['address'] ?? ''), $town]));
        return implode(' · ', array_filter([(string) ($event['place_name'] ?? ''), $street]));
    }

    /** Indirizzo per la mappa: senza il nome del posto, che spesso le mappe non conoscono. */
    public static function mapQuery(array $event): string
    {
        $town = (string) ($event['municipality_name'] ?? '');
        $query = implode(', ', array_filter([(string) ($event['address'] ?? ''), $town]));
        return $query !== '' ? $query : (string) ($event['place_name'] ?? '');
    }
}
