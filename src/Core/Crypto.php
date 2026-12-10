<?php
declare(strict_types=1);

namespace Assovia\Core;

use RuntimeException;

/**
 * Cifratura dei dati riservati salvati nel database (es. codici degli inviti, credenziali di servizi esterni).
 * La chiave sta nel file .env (APP_KEY), mai nel database: chi legge solo il database non legge le credenziali.
 */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1:';

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipherText = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipherText === false) throw new RuntimeException('Cifratura non riuscita.');
        return self::PREFIX . base64_encode($iv . $tag . $cipherText);
    }

    public static function decrypt(string $payload): string
    {
        $raw = str_starts_with($payload, self::PREFIX) ? base64_decode(substr($payload, strlen(self::PREFIX)), true) : false;
        if ($raw === false || strlen($raw) < 28) throw new RuntimeException('Dato cifrato non valido.');

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) throw new RuntimeException('Decifratura non riuscita: la chiave APP_KEY è cambiata?');
        return $plain;
    }

    /** Nuova chiave da mettere in APP_KEY. */
    public static function generateKey(): string
    {
        return base64_encode(random_bytes(32));
    }

    private static function key(): string
    {
        $key = base64_decode(Env::required('APP_KEY'), true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('APP_KEY non valida: deve essere una chiave di 32 byte in base64.');
        }
        return $key;
    }
}
