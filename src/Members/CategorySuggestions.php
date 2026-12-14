<?php
declare(strict_types=1);

namespace Assovia\Members;

use Assovia\Structure\LevelRepository;

/**
 * Esempi concreti di categorie dei soci, scelti in base alla struttura dell'associazione (R37).
 * Sono solo proposte: ogni associazione usa le categorie del suo statuto.
 */
final class CategorySuggestions
{
    private const GENERAL = [
        'Ordinario' => 'paga la quota e vota in assemblea',
        'Sostenitore' => 'versa di più per aiutare l\'associazione',
        'Familiare' => 'parente di un altro socio',
        'Onorario' => 'nominato per meriti particolari',
        'Giovane' => 'minorenne o studente',
        'Fondatore' => 'c\'era quando è nata l\'associazione',
    ];
    private const GROUPS = [
        'Ordinario' => 'paga la quota e vota in assemblea',
        'Volontario' => 'dà una mano nelle attività',
        'Sostenitore' => 'versa di più per aiutare l\'associazione',
        'Onorario' => 'nominato per meriti particolari',
        'Giovane' => 'minorenne o studente',
        'Familiare' => 'parente di un altro socio',
    ];
    private const ARMA = [
        'Effettivo' => 'ha prestato servizio nel corpo',
        'Aggregato' => 'non ha prestato servizio, ma partecipa alla vita dell\'associazione',
        'Familiare' => 'parente di un socio effettivo',
        'Onorario' => 'nominato per meriti particolari',
        'Simpatizzante' => 'condivide i valori dell\'associazione',
        'Benemerito' => 'ha aiutato molto l\'associazione',
    ];
    private const SPORT = [
        'Atleta' => 'si allena e gareggia',
        'Tecnico' => 'allena o prepara gli atleti',
        'Dirigente' => 'segue l\'organizzazione',
        'Sostenitore' => 'aiuta l\'associazione senza gareggiare',
        'Genitore' => 'genitore di un atleta minorenne',
        'Onorario' => 'nominato per meriti particolari',
    ];

    /** @return array<string,string> categoria => a chi si dà di solito */
    public static function forLevels(array $levels): array
    {
        $names = mb_strtolower(implode(' ', array_column($levels, 'name')));
        return match (true) {
            LevelRepository::presetFor($levels) === 'sezione-nucleo' || preg_match('/\bnucle[oi]\b/u', $names) === 1 => self::ARMA,
            preg_match('/\b(squadr[ae]|team|palestr[ae]|categori[ae])\b/u', $names) === 1 => self::SPORT,
            preg_match('/\bgrupp[oi]\b/u', $names) === 1 => self::GROUPS,
            default => self::GENERAL,
        };
    }

    /** Categorie già scritte quando l'associazione non ne ha ancora salvate. @return list<string> */
    public static function defaults(array $levels): array
    {
        return array_slice(array_keys(self::forLevels($levels)), 0, 4);
    }

    /**
     * Tre soci d'esempio con le categorie e i posti veri dell'associazione (o nomi inventati se l'albero è vuoto).
     * @param list<string> $categories
     * @return list<array{name:string,category:string,place:string}>
     */
    public static function examples(array $levels, array $units, array $categories): array
    {
        if ($categories === []) return [];
        $places = [];
        $labels = [];
        foreach ($units as $unit) {
            $own = trim(($levels[(int) $unit['depth'] - 1]['name'] ?? '') . ' ' . $unit['name']);
            $parent = $unit['parent_id'] !== null ? ($labels[(int) $unit['parent_id']] ?? '') : '';
            $labels[(int) $unit['id']] = $parent !== '' ? $parent . ' › ' . $own : $own;
        }
        if ($units === [] && $levels !== []) {
            $label = '';
            foreach ($levels as $index => $level) {
                $label .= ($label !== '' ? ' › ' : '') . $level['name'] . ' ' . (['Roma', 'Ostia', 'Centro', 'Uno'][$index] ?? 'Uno');
                $places[] = $label;
            }
            $places = array_reverse($places);
        } else {
            // Prima il punto più in basso dell'albero, poi uno del primo livello: si vede che il socio può stare ovunque.
            $byDepth = $units;
            usort($byDepth, static fn(array $a, array $b) => (int) $b['depth'] <=> (int) $a['depth']);
            if ($byDepth !== []) $places[] = $labels[(int) $byDepth[0]['id']];
            foreach ($units as $unit) {
                if ((int) $unit['depth'] === 1 && !in_array($labels[(int) $unit['id']], $places, true)) {
                    $places[] = $labels[(int) $unit['id']];
                    break;
                }
            }
        }
        $places = [...array_slice($places, 0, 2), 'Direttamente nell\'associazione'];
        $rows = [];
        foreach (['Mario Rossi', 'Anna Verdi', 'Luca Bianchi'] as $index => $name) {
            $rows[] = [
                'name' => $name,
                'category' => $categories[$index % count($categories)],
                'place' => $places[min($index, count($places) - 1)],
            ];
        }
        return $rows;
    }
}
