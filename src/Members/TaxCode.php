<?php
declare(strict_types=1);

namespace Assovia\Members;

/**
 * Codice fiscale delle persone (R47): pulizia di quello che si scrive e controllo completo,
 * compresa l'ultima lettera di controllo. Accetta anche i codici "omocodici" (numeri sostituiti da lettere).
 */
final class TaxCode
{
    /** Lettera o cifra in posizione dispari (1ª, 3ª, ...) => valore, come da DM 23/12/1976. */
    private const ODD = [
        '0' => 1, '1' => 0, '2' => 5, '3' => 7, '4' => 9, '5' => 13, '6' => 15, '7' => 17, '8' => 19, '9' => 21,
        'A' => 1, 'B' => 0, 'C' => 5, 'D' => 7, 'E' => 9, 'F' => 13, 'G' => 15, 'H' => 17, 'I' => 19, 'J' => 21,
        'K' => 2, 'L' => 4, 'M' => 18, 'N' => 20, 'O' => 11, 'P' => 3, 'Q' => 6, 'R' => 8, 'S' => 12, 'T' => 14,
        'U' => 16, 'V' => 10, 'W' => 22, 'X' => 25, 'Y' => 24, 'Z' => 23,
    ];
    private const SHAPE = '/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/';

    /** "rss mra 80a01-h501u" diventa "RSSMRA80A01H501U": via spazi, punti, trattini; tutto maiuscolo. */
    public static function normalize(string $value): string
    {
        return strtoupper((string) preg_replace('/[\s.\-_\/]+/u', '', $value));
    }

    /** Messaggio d'errore da mostrare, oppure '' se il codice va bene. */
    public static function problem(string $code): string
    {
        if (preg_match('/[^A-Z0-9]/', $code)) {
            return 'Il codice fiscale può contenere solo lettere e numeri.';
        }
        $length = strlen($code);
        if ($length !== 16) {
            return 'Il codice fiscale ha ' . $length . ($length === 1 ? ' carattere' : ' caratteri') . ': ne servono 16.';
        }
        if (!preg_match(self::SHAPE, $code)) {
            return 'Il codice fiscale non ha la forma giusta (6 lettere, 2 numeri, 1 lettera, 2 numeri, 1 lettera, 3 numeri, 1 lettera). Controlla di averlo copiato bene.';
        }
        if (self::checkLetter($code) !== $code[15]) {
            return 'Il codice fiscale non è corretto: l\'ultima lettera, quella di controllo, non torna. Controlla di averlo copiato bene.';
        }
        return '';
    }

    private static function checkLetter(string $code): string
    {
        $sum = 0;
        for ($i = 0; $i < 15; $i++) {
            $char = $code[$i];
            // Posizioni pari (2ª, 4ª, ...): cifre 0-9 valgono se stesse, lettere A-Z da 0 a 25.
            $sum += $i % 2 === 0 ? self::ODD[$char] : (ctype_digit($char) ? (int) $char : ord($char) - 65);
        }
        return chr(65 + $sum % 26);
    }
}
