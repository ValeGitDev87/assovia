<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;

/** Pagina iniziale di chi gestisce (amministratori e responsabili). L'area del socio è in MemberAppController. */
final class HomeController
{
    public function panel(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;

        View::render('panel', [
            'title' => 'Pannello',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'flash' => Session::takeFlash(),
        ]);
    }
}
