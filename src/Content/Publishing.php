<?php
declare(strict_types=1);

namespace Assovia\Content;

use Assovia\Core\Database;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Quando i soci vedono una news o un evento (D32): subito, da un giorno e un'ora, oppure bozza.
 * Una riga "published" con publish_at nel futuro è programmata. Le date sono salvate in UTC.
 */
final class Publishing
{
    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';

    /**
     * Legge la scelta "Quando" dal modulo. Una riga già uscita tiene la sua data se resta pubblicata.
     * @return array{status:string,publish_at:?string,errors:list<string>}
     */
    public static function fromInput(array $input, ?array $existing): array
    {
        $when = (string) ($input['when'] ?? '');
        $status = self::PUBLISHED;
        $publishAt = null;
        $errors = [];
        if ($when === 'draft') {
            $status = self::DRAFT;
        } elseif ($when === 'later') {
            $publishAt = self::toUtc((string) ($input['publish_date'] ?? ''));
            if ($publishAt === null) {
                $errors[] = 'Scrivi giorno e ora della pubblicazione.';
            } elseif ($publishAt <= Database::now()) {
                $errors[] = 'La data di pubblicazione deve essere nel futuro. Per pubblicare adesso scegli "Subito".';
            } elseif ($publishAt > gmdate('Y-m-d H:i:s', strtotime('+1 year'))) {
                $errors[] = 'Si può programmare al massimo un anno avanti.';
            }
        } elseif ($when === 'now') {
            $keep = $existing !== null && $existing['status'] === self::PUBLISHED && $existing['publish_at'] !== null
                && $existing['publish_at'] <= Database::now();
            $publishAt = $keep ? $existing['publish_at'] : Database::now();
        } else {
            $errors[] = 'Scegli quando pubblicare.';
        }
        return ['status' => $status, 'publish_at' => $publishAt, 'errors' => $errors];
    }

    /** Valori del modulo "Quando" per una riga salvata. */
    public static function editInput(array $row): array
    {
        $scheduled = self::isScheduled($row);
        return [
            'when' => $row['status'] === self::DRAFT ? 'draft' : ($scheduled ? 'later' : 'now'),
            'publish_date' => $scheduled ? local_date($row['publish_at'], 'Y-m-d\TH:i') : '',
        ];
    }

    /** Già visibile ai soci? */
    public static function isLive(array $row): bool
    {
        return $row['status'] === self::PUBLISHED && $row['publish_at'] !== null && $row['publish_at'] <= Database::now();
    }

    public static function isScheduled(array $row): bool
    {
        return $row['status'] === self::PUBLISHED && $row['publish_at'] !== null && $row['publish_at'] > Database::now();
    }

    /** Data e ora scritte in un campo datetime-local (ora italiana) in UTC, oppure null se non valide. */
    public static function toUtc(string $local): ?string
    {
        $local = trim($local);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, new DateTimeZone(date_default_timezone_get()));
        if ($date === false || $date->format('Y-m-d\TH:i') !== $local) return null;
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
