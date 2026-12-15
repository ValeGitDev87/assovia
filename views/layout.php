<?php
/** Cornice comune a tutte le pagine. Variabili: $title, $brand, $user, $content. */
/** @var string $title */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array|null $user */
/** @var string $content */

use Assovia\Core\Auth;
use Assovia\Core\Csrf;

// Menu a sinistra, diverso per ruolo (doc 02 §6). I controlli veri stanno in ogni pagina, non qui.
$menu = [];
$isMember = Auth::isMember($user);
if ($user && !$isMember) {
    if (Auth::isPlatformAdmin($user)) {
        $menu[] = ['title' => '', 'items' => [['/admin/associazioni', 'Associazioni'], ['/admin/associazioni/nuova', 'Nuova associazione']]];
    } else {
        if (Auth::setupPending($user)) {
            // Finché la procedura guidata non è conclusa c'è solo quella (doc 02 §4).
            $menu[] = ['title' => '', 'items' => [['/configurazione', 'Configurazione']]];
        } else {
            $modules = (new \Assovia\Tenant\SettingsRepository())->modules((int) $user['tenant_id']);
            $mainItems = [['/pannello', 'Pannello'], ['/soci', 'Soci']];
            if (\Assovia\Members\MemberService::needsApproval($user)) {
                // Le richieste in attesa si vedono subito nel menu, con il numero.
                $pending = (new \Assovia\Members\MemberRepository())->counts((int) $user['tenant_id'], \Assovia\Structure\Scope::forUser($user))['pending'];
                $mainItems[] = ['/soci?vista=da-approvare', 'Da approvare' . ($pending > 0 ? ' (' . $pending . ')' : '')];
            }
            if ($modules['news']) $mainItems[] = ['/news', 'News'];
            if ($modules['events']) $mainItems[] = ['/eventi', 'Eventi'];
            $menu[] = ['title' => '', 'items' => $mainItems];
            if (Auth::isAdmin($user)) {
                $settingsItems = [];
                // I nomi seguono i livelli scelti dall'associazione (es. "Sedi e gruppi").
                $levels = (new \Assovia\Structure\LevelRepository())->forTenant((int) $user['tenant_id']);
                foreach (\Assovia\Controllers\SetupController::steps($levels) as $step) {
                    $settingsItems[] = ['/configurazione/' . $step['slug'], $step['menu']];
                }
                $settingsItems[] = ['/impostazioni/amministratori', 'Amministratori'];
                $menu[] = ['title' => 'Impostazioni', 'items' => $settingsItems];
            }
        }
    }
    $menu[] = ['title' => 'Il mio accesso', 'items' => [[Auth::isPlatformAdmin($user) ? '/admin/password' : '/impostazioni/password', 'La mia password']]];
}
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
      <?php foreach ($menu as $group) { ?>
        <?php if ($group['title'] !== '') { ?><p class="nav-group"><?= e($group['title']) ?></p><?php } ?>
        <?php foreach ($group['items'] as [$path, $label]) {
            $current = $path === $currentPath || ($path !== '/' && str_starts_with($currentPath, $path . '/') && !in_array($currentPath, array_column($group['items'], 0), true)); ?>
          <a class="nav-item<?= $group['title'] !== '' ? ' nav-sub' : '' ?>" href="<?= e(url($path)) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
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
