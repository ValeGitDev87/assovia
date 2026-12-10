<?php
declare(strict_types=1);

/** Rende sicuro un testo prima di scriverlo in una pagina. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Indirizzo interno all'applicazione, corretto anche se è installata in una sottocartella. */
function url(string $path = '/'): string
{
    $base = rtrim((string) Flight::request()->base, '/');
    return $base . '/' . ltrim($path, '/');
}

/** Data salvata nel database (UTC) mostrata nell'ora locale dell'applicazione. Vuota se la data manca. */
function local_date(?string $utc, string $format = 'd/m/Y H:i'): string
{
    if ($utc === null || $utc === '') return '';
    try {
        $date = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    } catch (Exception) {
        return '';
    }
    return $date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format);
}

/** Indirizzo di un file statico, con un numero di versione che cambia quando il file viene modificato. */
function asset(string $path): string
{
    $relative = 'assets/' . ltrim($path, '/');
    $file = ASSOVIA_ROOT . '/' . $relative;
    $version = is_file($file) ? (string) filemtime($file) : '0';
    return url($relative) . '?v=' . $version;
}

/** Numero scritto all'italiana: 1.234,5 */
function number_it(float|int|null $value, int $decimals = 0): string
{
    return $value === null ? '—' : number_format((float) $value, $decimals, ',', '.');
}

/** Durata in minuti scritta per esteso: "2 h 05 min" oppure "45 min". */
function duration_it(float|int|null $minutes): string
{
    if ($minutes === null || $minutes < 0) return '—';
    $minutes = (int) round($minutes);
    return $minutes < 60 ? $minutes . ' min' : sprintf('%d h %02d min', intdiv($minutes, 60), $minutes % 60);
}
