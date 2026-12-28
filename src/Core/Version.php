<?php
declare(strict_types=1);

namespace Assovia\Core;

/** Versione di ASSOVIA (R48): sta nel file VERSION nella radice del progetto e si cambia a mano a ogni rilascio. */
final class Version
{
    public static function number(): string
    {
        $file = dirname(__DIR__, 2) . '/VERSION';
        $number = is_file($file) ? trim((string) file_get_contents($file)) : '';
        return $number !== '' ? $number : '1.0.0';
    }
}
