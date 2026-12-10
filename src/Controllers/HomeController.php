<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Tenant\Brand;

/** Pagine iniziali: pannello di gestione (amministratori e responsabili) e area del socio. */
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

    public function memberHome(): void
    {
        $user = Auth::requireMember();
        if ($user === null) return;

        View::render('app/home', [
            'title' => 'La mia associazione',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'flash' => Session::takeFlash(),
        ]);
    }
}
