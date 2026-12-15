<?php
/** Cornice comune a tutte le pagine. Variabili: $title, $brand, $user, $content. */
/** @var string $title */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array|null $user */
/** @var string $content */

use Assovia\Core\Auth;
use Assovia\Core\Csrf;

// Menu a sinistra, diverso per ruolo (doc 02 §6, R46). I controlli veri stanno in ogni pagina, non qui.
// Ogni voce: [percorso, nome, icona, percorsi che la accendono, numero da mostrare].
$menu = [];
$isMember = Auth::isMember($user);
if ($user && !$isMember) {
    if (Auth::isPlatformAdmin($user)) {
        $menu[] = ['title' => '', 'items' => [
            ['/admin/associazioni', 'Associazioni', 'building', ['/admin/associazioni'], 0],
            ['/admin/associazioni/nuova', 'Nuova associazione', 'plus', ['/admin/associazioni/nuova'], 0],
        ]];
    } elseif (Auth::setupPending($user)) {
        // Finché la procedura guidata non è conclusa c'è solo quella (doc 02 §4).
        $menu[] = ['title' => '', 'items' => [['/configurazione', 'Configurazione', 'grid', ['/configurazione'], 0]]];
    } else {
        $tenantId = (int) $user['tenant_id'];
        $modules = (new \Assovia\Tenant\SettingsRepository())->modules($tenantId);
        // Soci e richieste da approvare sono una voce sola: il numero dice quante richieste aspettano.
        $pending = \Assovia\Members\MemberService::needsApproval($user)
            ? (new \Assovia\Members\MemberRepository())->counts($tenantId, \Assovia\Structure\Scope::forUser($user))['pending'] : 0;
        $menu[] = ['title' => '', 'items' => [
            ['/pannello', 'Pannello', 'home', ['/pannello'], 0],
            ['/soci', 'Soci', 'users', ['/soci'], $pending],
        ]];
        $talk = [];
        if ($modules['news']) $talk[] = ['/news', 'News', 'megaphone', ['/news'], 0];
        if ($modules['events']) $talk[] = ['/eventi', 'Eventi', 'calendar', ['/eventi'], 0];
        if ($talk !== []) $menu[] = ['title' => 'Comunicazione', 'items' => $talk];
        if (Auth::isAdmin($user)) {
            $menu[] = ['title' => 'Impostazioni', 'items' => [
                ['/configurazione/associazione', 'Associazione e tessera', 'card', ['/configurazione/associazione'], 0],
                ['/configurazione/unita', 'Come è organizzata', 'tree', ['/configurazione/struttura', '/configurazione/unita', '/configurazione/soci'], 0],
                ['/configurazione/approvazione', 'Approvazione', 'check', ['/configurazione/approvazione'], 0],
                ['/configurazione/moduli', 'Moduli', 'grid', ['/configurazione/moduli'], 0],
                ['/impostazioni/amministratori', 'Amministratori', 'shield', ['/impostazioni/amministratori', '/impostazioni/password'], 0],
            ]];
        }
    }
}
$passwordPath = $user && !$isMember ? (Auth::isPlatformAdmin($user) ? '/admin/password' : '/impostazioni/password') : '';
$base = rtrim((string) Flight::request()->base, '/');
$currentPath = '/' . ltrim(substr((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), strlen($base)), '/');
$who = $user ? (Auth::isPlatformAdmin($user) ? 'Staff ASSOVIA' : (string) $user['tenant_name']) : '';
?>
<!DOCTYPE html>
<html lang="it" style="--brand: <?= e($brand->color) ?>; --on-brand: <?= e($brand->textOnColor) ?>;">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <meta name="theme-color" content="<?= e($brand->color) ?>">
  <title><?= e($title) ?> · <?= e($brand->name) ?></title>
  <link rel="icon" href="<?= e(asset('img/mark.svg')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <?= \Assovia\Controllers\InstallController::headTags($brand) ?>  <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="<?= $user ? ($isMember ? 'is-member' : 'is-app') : 'is-guest' ?>">
<?php if ($user) { ?>
  <header class="topbar">
    <a class="brandmark" href="<?= e(url(Auth::homePath($user))) ?>">
      <img src="<?= e($brand->logoUrl !== '' ? $brand->logoUrl : asset('img/mark.svg')) ?>" alt="" width="28" height="28">
      <span><?= e($brand->name) ?></span>
    </a>
    <div class="topbar-user">
      <div class="who">
        <strong><?= e($user['full_name']) ?></strong>
        <span><?= e($who) ?></span>
      </div>
      <?php if ($passwordPath !== '') { ?>
        <a class="btn btn-quiet btn-icon" href="<?= e(url($passwordPath)) ?>" title="La mia password" aria-label="La mia password"<?= $currentPath === $passwordPath ? ' aria-current="page"' : '' ?>><?= \Assovia\Core\Icons::svg('key') ?></a>
      <?php } ?>
      <form method="post" action="<?= e(url('/esci')) ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-quiet">Esci</button>
      </form>
    </div>
  </header>
  <?php if ($isMember) { ?>
    <main class="page page-member">
      <?= $content ?>
    </main>
    <?php if (empty($user['must_change_password'])) {
        $appModules = (new \Assovia\Tenant\SettingsRepository())->modules((int) $user['tenant_id']);
        $tabs = array_values(array_filter([
            ['/app', 'Tessera', '▭'],
            $appModules['news'] ? ['/app/news', 'News', '✉'] : null,
            $appModules['events'] ? ['/app/eventi', 'Eventi', '◷'] : null,
            ['/app/profilo', 'Profilo', '◉'],
        ])); ?>
    <nav class="app-nav" aria-label="Menu dell'app" style="--tabs: <?= count($tabs) ?>">
      <?php foreach ($tabs as [$path, $label, $icon]) { ?>
        <a href="<?= e(url($path)) ?>"<?= $path === $currentPath || ($path !== '/app' && str_starts_with($currentPath, $path . '/')) ? ' aria-current="page"' : '' ?>><span class="app-nav-icon" aria-hidden="true"><?= $icon ?></span><?= e($label) ?></a>
      <?php } ?>
    </nav>
    <?php } ?>
  <?php } else { ?>
  <div class="shell">
    <aside class="sidenav">
      <nav aria-label="Menu principale">
      <?php
      // Si accende la voce con il percorso più lungo che combacia (così "Nuova associazione" non accende anche "Associazioni").
      $best = ''; $bestLength = 0;
      foreach ($menu as $group) foreach ($group['items'] as $item) foreach ($item[3] as $prefix) {
          if (($currentPath === $prefix || str_starts_with($currentPath, $prefix . '/')) && strlen($prefix) > $bestLength) { $best = $item[0]; $bestLength = strlen($prefix); }
      }
      foreach ($menu as $group) { ?>
        <?php if ($group['title'] !== '') { ?><p class="nav-group"><?= e($group['title']) ?></p><?php } ?>
        <?php foreach ($group['items'] as [$path, $label, $icon, , $badge]) { ?>
          <a class="nav-item" href="<?= e(url($path)) ?>"<?= $path === $best ? ' aria-current="page"' : '' ?>>
            <?= \Assovia\Core\Icons::svg($icon) ?><span class="nav-label"><?= e($label) ?></span>
            <?php if ($badge > 0) { ?><span class="nav-badge" title="<?= $badge === 1 ? '1 richiesta da approvare' : $badge . ' richieste da approvare' ?>"><?= $badge ?><span class="sr-only"> da approvare</span></span><?php } ?>
          </a>
        <?php } ?>
      <?php } ?>
      </nav>
    </aside>
    <main class="page">
      <?= $content ?>
    </main>
  </div>
  <?php } ?>
<?php } else { ?>
  <main class="page">
    <?= $content ?>
  </main>
<?php } ?>
</body>
</html>
