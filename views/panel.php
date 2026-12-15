<?php
/**
 * Pannello di chi gestisce (R46): numeri, cose da fare, prossimi eventi, scorciatoie.
 * Variabili: $user, $members, $needsApproval, $canApprove, $year, $news (null = modulo spento), $eventCounts, $upcoming, $flash.
 */
/** @var array $user */
/** @var array{active:int,pending:int,overdue:int,total:int} $members */
/** @var bool $needsApproval */
/** @var bool $canApprove */
/** @var int $year */
/** @var array<string,int>|null $news */
/** @var array<string,int>|null $eventCounts */
/** @var list<array> $upcoming */
/** @var array|null $flash */

use Assovia\Core\Auth;
use Assovia\Core\Icons;
use Assovia\Events\EventFormat;
use Assovia\Events\EventRepository;

$firstName = explode(' ', (string) $user['full_name'])[0];
$role = Auth::isOwner($user) ? 'titolare' : (Auth::isAdmin($user) ? 'amministratore' : 'responsabile');
$todo = [];
if ($needsApproval && $members['pending'] > 0) {
    $todo[] = [
        '/soci?vista=da-approvare',
        $members['pending'] === 1 ? '1 nuovo socio aspetta l\'approvazione' : number_it($members['pending']) . ' nuovi soci aspettano l\'approvazione',
        $canApprove ? 'Approva' : 'Vedi',
    ];
}
if ($members['overdue'] > 0) {
    $todo[] = ['/soci?vista=non-in-regola', ($members['overdue'] === 1 ? '1 socio non ha' : number_it($members['overdue']) . ' soci non hanno') . ' ancora pagato il ' . $year, 'Vedi chi'];
}
if ($news !== null && $news['bozze'] > 0) {
    $todo[] = ['/news?vista=bozze', $news['bozze'] === 1 ? '1 news è ancora in bozza' : number_it($news['bozze']) . ' news sono ancora in bozza', 'Apri'];
}
if ($eventCounts !== null && $eventCounts['bozze'] > 0) {
    $todo[] = ['/eventi?vista=bozze', $eventCounts['bozze'] === 1 ? '1 evento è ancora in bozza' : number_it($eventCounts['bozze']) . ' eventi sono ancora in bozza', 'Apri'];
}
?>
<div class="page-head panel-head">
  <div>
    <h1>Ciao <?= e($firstName) ?></h1>
    <p class="lead"><?= e((string) $user['tenant_name']) ?> · sei <?= $role ?></p>
  </div>
  <?php if (!empty($user['is_demo'])) { ?><span class="tag tag-soft">Demo</span><?php } ?>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="quick-actions">
  <a class="quick-action" href="<?= e(url('/soci/nuovo')) ?>"><?= Icons::svg('users', 20) ?><span>Aggiungi socio</span></a>
  <?php if ($news !== null) { ?><a class="quick-action" href="<?= e(url('/news/nuova')) ?>"><?= Icons::svg('megaphone', 20) ?><span>Scrivi una news</span></a><?php } ?>
  <?php if ($eventCounts !== null) { ?><a class="quick-action" href="<?= e(url('/eventi/nuovo')) ?>"><?= Icons::svg('calendar', 20) ?><span>Nuovo evento</span></a><?php } ?>
</div>

<div class="kpis panel-kpis">
  <a class="kpi-card" href="<?= e(url('/soci')) ?>"><span>Soci attivi</span><strong><?= number_it($members['active']) ?></strong></a>
  <?php if ($needsApproval) { ?>
    <a class="kpi-card<?= $members['pending'] > 0 ? ' is-attention' : '' ?>" href="<?= e(url('/soci?vista=da-approvare')) ?>"><span>Da approvare</span><strong><?= number_it($members['pending']) ?></strong></a>
  <?php } ?>
  <a class="kpi-card" href="<?= e(url('/soci?vista=non-in-regola')) ?>"><span>Non in regola <?= $year ?></span><strong><?= number_it($members['overdue']) ?></strong></a>
  <?php if ($eventCounts !== null) { ?>
    <a class="kpi-card" href="<?= e(url('/eventi')) ?>"><span>Eventi in programma</span><strong><?= number_it($eventCounts['prossimi']) ?></strong></a>
  <?php } ?>
  <?php if ($news !== null) { ?>
    <a class="kpi-card" href="<?= e(url('/news')) ?>"><span>News pubblicate</span><strong><?= number_it($news['pubblicate']) ?></strong></a>
  <?php } ?>
</div>

<div class="panel-grid">
  <section class="card">
    <h2>Da fare</h2>
    <?php if ($todo === []) { ?>
      <p class="panel-empty"><?= Icons::svg('check', 20) ?> Tutto in ordine, non c'è niente che aspetta.</p>
    <?php } else { ?>
      <ul class="todo-list">
        <?php foreach ($todo as [$path, $text, $action]) { ?>
          <li><a href="<?= e(url($path)) ?>"><span><?= e($text) ?></span><span class="todo-action"><?= e($action) ?> <?= Icons::svg('arrow', 16) ?></span></a></li>
        <?php } ?>
      </ul>
    <?php } ?>
  </section>

  <?php if ($eventCounts !== null) { ?>
  <section class="card">
    <div class="card-head">
      <h2>Prossimi eventi</h2>
      <?php if ($upcoming !== []) { ?><a class="btn btn-quiet btn-small btn-auto" href="<?= e(url('/eventi/partecipanti')) ?>">Chi partecipa</a><?php } ?>
    </div>
    <?php if ($upcoming === []) { ?>
      <p class="panel-empty">Nessun evento in programma. <a href="<?= e(url('/eventi/nuovo')) ?>">Creane uno</a></p>
    <?php } else { ?>
      <ul class="panel-events">
        <?php foreach ($upcoming as $event) {
            [$day, $month] = EventFormat::badge((string) $event['starts_at']);
            $left = EventRepository::placesLeft($event); ?>
          <li>
            <a href="<?= e(url('/eventi/' . (int) $event['id'])) ?>">
              <span class="date-badge" aria-hidden="true"><strong><?= e($day) ?></strong><?= e($month) ?></span>
              <span class="panel-event-body">
                <strong><?= e($event['title']) ?></strong>
                <span class="muted"><?= e(ucfirst(EventFormat::when($event))) ?></span>
              </span>
              <span class="panel-event-count"><strong><?= number_it((int) $event['registered']) ?></strong><?= $event['capacity'] !== null ? '/' . number_it((int) $event['capacity']) : '' ?><small><?= (int) $event['registered'] === 1 ? 'partecipa' : 'partecipano' ?><?= $left === 0 ? ' · pieno' : '' ?></small></span>
            </a>
          </li>
        <?php } ?>
      </ul>
    <?php } ?>
  </section>
  <?php } ?>
</div>
