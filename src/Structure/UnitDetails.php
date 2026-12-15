<?php
declare(strict_types=1);

namespace Assovia\Structure;

/**
 * Dati facoltativi di una sede, sezione, gruppo... (R35): fisica o virtuale, indirizzo, recapiti.
 * Stesse regole per il modulo e per il file CSV. Niente è obbligatorio.
 */
final class UnitDetails
{
    public const PHYSICAL = 'physical';
    public const VIRTUAL = 'virtual';

    /** Colonne di org_units gestite qui. */
    public const FIELDS = ['place_type', 'address', 'postal_code', 'opening_hours', 'phone', 'email', 'website'];

    /** Servono solo se c'è un posto dove andare. */
    private const PLACE_FIELDS = ['address', 'postal_code', 'opening_hours'];

    /**
     * Valori ripuliti (stringhe, vuote se mancano). Se la sede è virtuale, indirizzo, CAP e orari si tolgono;
     * se il tipo non è indicato ma c'è un indirizzo, la sede è fisica.
     * @return array<string,string>
     */
    public static function clean(array $source): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $raw = $source[$field] ?? '';
            $values[$field] = is_scalar($raw) ? trim((string) preg_replace('/\s+/u', ' ', (string) $raw)) : '';
        }
        if (!in_array($values['place_type'], [self::PHYSICAL, self::VIRTUAL], true)) $values['place_type'] = '';
        if ($values['place_type'] === self::VIRTUAL) {
            foreach (self::PLACE_FIELDS as $field) $values[$field] = '';
        } elseif ($values['place_type'] === '' && $values['address'] . $values['postal_code'] . $values['opening_hours'] !== '') {
            $values['place_type'] = self::PHYSICAL;
        }
        $values['email'] = strtolower($values['email']);
        $values['website'] = self::normalizeWebAddress($values['website']);
        return $values;
    }

    /** Messaggio da mostrare, vuoto se è tutto a posto. Riceve i valori di clean(). */
    public static function error(array $values): string
    {
        return match (true) {
            mb_strlen($values['address']) > 190 => 'L\'indirizzo può avere al massimo 190 caratteri.',
            $values['postal_code'] !== '' && !preg_match('/^[0-9]{5}$/', $values['postal_code']) => 'Il CAP deve avere 5 cifre.',
            mb_strlen($values['opening_hours']) > 190 => 'Gli orari possono avere al massimo 190 caratteri.',
            $values['phone'] !== '' && !preg_match('/^[0-9 +().\/-]{6,40}$/', $values['phone']) => 'Il telefono può contenere solo numeri, spazi e +.',
            $values['email'] !== '' && (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 190) => 'L\'email non è valida.',
            $values['website'] !== '' && !self::isWebAddress($values['website']) => 'Il sito web non è valido: scrivilo così, www.esempio.it',
            default => '',
        };
    }

    /** "Via Roma 1, 00100 Roma (RM)", con quello che c'è. */
    public static function addressLine(array $unit): string
    {
        $town = !empty($unit['municipality_name']) ? $unit['municipality_name'] . ' (' . $unit['province_code'] . ')' : '';
        return implode(', ', array_filter([(string) ($unit['address'] ?? ''), trim(($unit['postal_code'] ?? '') . ' ' . $town)], 'strlen'));
    }

    /** C'è qualcosa da mostrare (indirizzo, comune, orari o recapiti)? */
    public static function hasAny(array $unit): bool
    {
        return self::addressLine($unit) . $unit['opening_hours'] . $unit['phone'] . $unit['email'] . $unit['website'] !== '';
    }

    /** "https://www.esempio.it/" si legge "esempio.it". */
    public static function shortWebsite(string $url): string
    {
        return (string) preg_replace('#^https?://(www\.)?#i', '', rtrim($url, '/'));
    }

    /** "www.esempio.it" diventa un indirizzo completo; vuoto resta vuoto. */
    public static function normalizeWebAddress(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) $url = 'https://' . $url;
        return $url;
    }

    /** Solo http e https: l'indirizzo diventa un link nella pagina. */
    public static function isWebAddress(string $url): bool
    {
        return strlen($url) <= 255
            && preg_match('#^https?://[^/\s]+\.[^/\s]+#i', $url) === 1
            && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
}
