<?php
declare(strict_types=1);

namespace Assovia\Core;

use Throwable;

/** Registro degli eventi su file (uno al giorno). Password, token e chiavi vengono oscurati. */
final class Logger
{
    private static bool $booted = false;
    private static string $directory = '';
    private static string $requestId = '';

    public static function boot(string $directory, bool $debug = false): void
    {
        if (self::$booted) return;
        self::$booted = true;
        self::$directory = rtrim($directory, '/\\');
        self::$requestId = self::resolveRequestId();

        if (!is_dir(self::$directory)) @mkdir(self::$directory, 0775, true);

        error_reporting(E_ALL);
        ini_set('log_errors', '1');
        ini_set('display_errors', $debug && PHP_SAPI === 'cli' ? '1' : '0');
        ini_set('error_log', self::$directory . '/php-' . date('Y-m-d') . '.log');

        if (PHP_SAPI !== 'cli' && !headers_sent()) header('X-Request-ID: ' . self::$requestId);

        // Errori fatali che nessun altro gestore riesce a intercettare.
        register_shutdown_function(static function (): void {
            $last = error_get_last();
            if ($last !== null && in_array($last['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::critical('Errore fatale PHP', $last);
            }
        });

        self::removeExpiredLogs(Env::int('LOG_RETENTION_DAYS', 14));
    }

    /** Codice della richiesta: compare nei log e nella pagina di errore, per ritrovarla. */
    public static function requestId(): string { return self::$requestId; }

    public static function info(string $message, array $context = []): void { self::write('info', $message, $context); }
    public static function warning(string $message, array $context = []): void { self::write('warning', $message, $context); }
    public static function error(string $message, array $context = []): void { self::write('error', $message, $context); }
    public static function critical(string $message, array $context = []): void { self::write('critical', $message, $context); }

    private static function write(string $level, string $message, array $context): void
    {
        if (!self::$booted || self::$directory === '') {
            error_log($level . ': ' . $message);
            return;
        }

        $entry = [
            'timestamp' => gmdate('c'),
            'level' => $level,
            'request_id' => self::$requestId,
            'message' => self::sanitizeString($message),
            'method' => $_SERVER['REQUEST_METHOD'] ?? (PHP_SAPI === 'cli' ? 'CLI' : null),
            'uri' => isset($_SERVER['REQUEST_URI']) ? strtok((string) $_SERVER['REQUEST_URI'], '?') : null,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'context' => self::sanitize($context),
        ];
        $encoded = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded !== false) {
            @file_put_contents(self::$directory . '/app-' . date('Y-m-d') . '.jsonl', $encoded . PHP_EOL, FILE_APPEND | LOCK_EX);
        }
    }

    private static function sanitize(mixed $value, ?string $key = null, int $depth = 0): mixed
    {
        if ($key !== null && preg_match('/pass|pwd|secret|token|authorization|cookie|api[_-]?key|csrf/i', $key)) return '[OSCURATO]';
        if ($depth > 4) return '[TROPPO PROFONDO]';
        if (is_array($value)) {
            $clean = [];
            foreach (array_slice($value, 0, 100, true) as $k => $v) $clean[(string) $k] = self::sanitize($v, (string) $k, $depth + 1);
            return $clean;
        }
        if (is_object($value)) return ['class' => get_class($value)];
        if (is_string($value)) return self::sanitizeString($value);
        return $value;
    }

    private static function sanitizeString(string $value): string
    {
        $value = preg_replace('/((?:pass(?:word)?|pwd|secret|token|authorization|api[_-]?key)\s*[:=]\s*)[^\s,;&]+/i', '$1[OSCURATO]', $value) ?? $value;
        return strlen($value) > 4000 ? substr($value, 0, 4000) . '[TAGLIATO]' : $value;
    }

    private static function resolveRequestId(): string
    {
        try { return bin2hex(random_bytes(12)); } catch (Throwable) { return uniqid('req_', true); }
    }

    private static function removeExpiredLogs(int $days): void
    {
        if ($days < 1 || !is_dir(self::$directory)) return;
        $limit = time() - ($days * 86400);
        foreach (glob(self::$directory . '/*.{log,jsonl}', GLOB_BRACE) ?: [] as $file) {
            if (is_file($file) && filemtime($file) < $limit) @unlink($file);
        }
    }
}
