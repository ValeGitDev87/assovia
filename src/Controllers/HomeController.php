<?php
declare(strict_types=1);

namespace Assovia\Controllers;

use Assovia\Core\Auth;
use Assovia\Core\Session;
use Assovia\Core\View;
use Assovia\Events\EventRepository;
use Assovia\Members\MemberRepository;
use Assovia\Members\MemberService;
use Assovia\News\PostRepository;
use Assovia\Structure\Scope;
use Assovia\Tenant\Brand;
use Assovia\Tenant\SettingsRepository;

/**
 * Pagina iniziale di chi gestisce (amministratori e responsabili): i numeri che contano, cosa c'è da fare,
 * i prossimi eventi e le scorciatoie (R46). Tutto dentro l'ambito di chi guarda. L'area del socio è in MemberAppController.
 */
final class HomeController
{
    private const UPCOMING = 4;

    public function panel(): void
    {
        $user = Auth::requireManagement();
        if ($user === null) return;
        $tenantId = (int) $user['tenant_id'];
        $scope = Scope::forUser($user);
        $modules = (new SettingsRepository())->modules($tenantId);
        $events = $modules['events'] ? new EventRepository() : null;

        View::render('panel', [
            'title' => 'Pannello',
            'brand' => Brand::forUser($user),
            'user' => $user,
            'members' => (new MemberRepository())->counts($tenantId, $scope),
            'needsApproval' => MemberService::needsApproval($user),
            'canApprove' => MemberService::canApprove($user),
            'year' => MemberRepository::currentYear(),
            'news' => $modules['news'] ? (new PostRepository())->counts($tenantId, $scope) : null,
            'eventCounts' => $events?->counts($tenantId, $scope),
            'upcoming' => $events ? array_slice($events->search($tenantId, $scope, 'prossimi', 1)['rows'], 0, self::UPCOMING) : [],
            'flash' => Session::takeFlash(),
        ]);
    }
}
