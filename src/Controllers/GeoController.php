<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Geo\GeoRepository;
use Flight;

/** Ricerca dei comuni mentre si scrive (tabelle di base R15): per chi gestisce e per il socio nel suo profilo. */
final class GeoController
{
    public function municipalities(): void
    {
        $user = Auth::requireUser();
        if ($user === null) return;
        if (Auth::isPlatformAdmin($user)) {
            Flight::json(['results' => []]);
            return;
        }
        $query = mb_substr((string) (Flight::request()->query['q'] ?? ''), 0, 60);
        Flight::json(['results' => (new GeoRepository())->searchMunicipalities($query)]);
    }
}
