<?php
declare(strict_types=1);

namespace Assovia\Core;

use RuntimeException;

/** Legge il file .env e le variabili d'ambiente del server. */
final class Env
{
    private static bool $loaded = false;

    public static function load(string $path): void
    {
        if (self::$loaded) return;
        self::$loaded = true;
        // Il file può mancare: in quel caso valgono solo le variabili impostate sul server.
        if (!is_file($path) || !is_readable($path)) return;

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) throw new RuntimeException('Impossibile leggere il file .env');

        foreach ($lines as $number => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            if (str_starts_with($line, 'export ')) $line = trim(substr($line, 7));

            $separator = strpos($line, '=');
            if ($separator === false) {
                throw new RuntimeException('File .env: riga ' . ($number + 1) . ' non valida');
            }
            $name = trim(substr($line, 0, $separator));
            $value = trim(substr($line, $separator + 1));
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                throw new RuntimeException('File .env: nome non valido alla riga ' . ($number + 1));
            }
            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = $value[strlen($value) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }
            // Una variabile già impostata sul server ha la precedenza sul file.
            if (getenv($name) === false) {
                putenv($name . '=' . $value);
                $_ENV[$name] = $value;
            }
        }
    }

    public static function get(string $name, string $default = ''): string
    {
        $value = getenv($name);
        return $value === false || $value === '' ? $default : $value;
    }

    public static function required(string $name): string
    {
        $value = self::get($name);
        if ($value === '') throw new RuntimeException('Configurazione obbligatoria mancante: ' . $name);
        return $value;
    }

    public static function bool(string $name, bool $default = false): bool
    {
        $value = self::get($name);
        if ($value === '') return $default;
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function int(string $name, int $default): int
    {
        $value = self::get($name);
        return filter_var($value, FILTER_VALIDATE_INT) === false ? $default : (int) $value;
    }
}
