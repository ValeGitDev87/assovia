<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Geo\GeoRepository;
use Flight;

/** Ricerca dei comuni mentre si scrive (tabelle di base R15). Solo per chi gestisce un'associazione. */
final class GeoController
{
    public function municipalities(): void
    {
        $user = Auth::requireManagement(true);
        if ($user === null) return;
        $query = mb_substr((string) (Flight::request()->query['q'] ?? ''), 0, 60);
        Flight::json(['results' => (new GeoRepository())->searchMunicipalities($query)]);
    }
}
