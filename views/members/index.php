<?php
/** Elenco dei soci con schede (Attivi, Da approvare, Non in regola, Tutti), ricerca e filtro per sede. */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var array $counts */
/** @var array $views */
/** @var string $view */
/** @var array $filters */
/** @var array|null $unit */
/** @var string $unitLabel */
/** @var array $levels */
/** @var bool $canApprove */
/** @var bool $needsApproval */
/** @var array|null $flash */

use Assovia\Core\Csrf;
use Assovia\Members\MemberRepository;

$link = static function (array $change) use ($view, $filters, $unit): string {
    $params = array_filter([
        'vista' => $change['vista'] ?? $view,
        'q' => $change['q'] ?? $filters['q'],
        'sede' => array_key_exists('sede', $change) ? $change['sede'] : ($unit['id'] ?? null),
        'pagina' => $change['pagina'] ?? null,
    ], static fn($value) => $value !== null && $value !== '');
    return url('/soci') . ($params !== [] ? '?' . http_build_query($params) : '');
};
$countFor = ['attivi' => $counts['active'], 'da-approvare' => $counts['pending'], 'non-in-regola' => $counts['overdue'], 'tutti' => $counts['total']];
$selecting = $view === 'da-approvare' && $canApprove && $rows !== [];
$year = MemberRepository::currentYear();
?>
<div class="page-head">
  <h1>Soci</h1>
  <span class="count"><?= number_it($counts['active']) ?> <?= $counts['active'] === 1 ? 'attivo' : 'attivi' ?></span>
  <a class="btn btn-primary btn-auto push-right" href="<?= e(url('/soci/nuovo' . ($unit !== null ? '?sede=' . (int) $unit['id'] : ''))) ?>">+ Aggiungi socio</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="toolbar">
  <nav class="seg-control" aria-label="Quali soci">
    <?php foreach ($views as $key => $label) {
        if ($key === 'da-approvare' && !$needsApproval && $counts['pending'] === 0) continue; ?>
      <a href="<?= e($link(['vista' => $key, 'pagina' => null])) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="seg-count"><?= number_it($countFor[$key]) ?></span></a>
    <?php } ?>
  </nav>
  <form class="search-box" method="get" action="<?= e(url('/soci')) ?>" role="search">
    <input type="hidden" name="vista" value="<?= e($view) ?>">
    <?php if ($unit !== null) { ?><input type="hidden" name="sede" value="<?= (int) $unit['id'] ?>"><?php } ?>
    <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Cerca per nome, matricola o email" aria-label="Cerca un socio">
    <button type="submit" class="btn btn-quiet">Cerca</button>
  </form>
</div>

<?php if ($unit !== null) { ?>
  <p class="notice-soft">Stai vedendo solo <strong><?= e($unitLabel) ?></strong><?= count($levels) > (int) $unit['depth'] ? ', con quello che c\'è dentro' : '' ?>. <a href="<?= e($link(['sede' => null, 'pagina' => null])) ?>">Mostra tutti</a></p>
<?php } ?>

<?php if ($rows === []) { ?>
  <section class="empty">
    <h2><?= $filters['q'] !== '' ? 'Nessun socio trovato' : ($view === 'da-approvare' ? 'Nessuna richiesta da approvare' : ($view === 'non-in-regola' ? 'Tutti in regola' : 'Ancora nessun socio')) ?></h2>
    <p><?= $filters['q'] !== '' ? 'Prova con un\'altra parola.' : ($view === 'attivi' || $view === 'tutti' ? 'Inizia con "+ Aggiungi socio".' : '') ?></p>
  </section>
<?php } else { ?>
  <?php if ($selecting) { ?>
  <form method="post" action="<?= e(url('/soci/approva')) ?>" id="approve-many" data-confirm="Approvare le richieste selezionate? Riceveranno la matricola.">
    <?= Csrf::field() ?>
    <div class="bulk-bar">
      <label class="check-line"><input type="checkbox" data-check-all="ids[]"> Seleziona tutte</label>
      <button type="submit" class="btn btn-primary btn-auto btn-small">Approva selezionate</button>
    </div>
  </form>
  <?php } ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr>
        <?php if ($selecting) { ?><th><span class="sr-only">Seleziona</span></th><?php } ?>
        <th>Socio</th><th>Matricola</th><th>Iscritto a</th><th>Categoria</th><th>Stato</th><th class="num">Pagato</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $row) {
          $place = $row['unit_id'] !== null ? trim(($levels[(int) $row['unit_depth'] - 1]['name'] ?? '') . ' ' . $row['unit_name']) : 'Associazione';
          $good = MemberRepository::isInGoodStanding($row); ?>
        <tr>
          <?php if ($selecting) { ?><td><input type="checkbox" name="ids[]" value="<?= (int) $row['id'] ?>" form="approve-many" aria-label="Seleziona <?= e($row['first_name'] . ' ' . $row['last_name']) ?>"></td><?php } ?>
          <td><a href="<?= e(url('/soci/' . (int) $row['id'])) ?>"><strong><?= e($row['last_name'] . ' ' . $row['first_name']) ?></strong></a></td>
          <td><?= e((string) ($row['member_number'] ?? '—')) ?></td>
          <td><?= e($place) ?></td>
          <td><?= e((string) $row['category_name']) ?></td>
          <td>
            <?php if ($row['status'] === MemberRepository::STATUS_ACTIVE) { ?>
              <span class="status <?= $good ? 'status-on' : 'status-warn' ?>"><?= $good ? 'In regola' : 'Non in regola' ?></span>
            <?php } else { ?>
              <span class="status status-<?= e($row['status']) ?>"><?= e(MemberRepository::STATUS_LABELS[$row['status']] ?? $row['status']) ?></span>
            <?php } ?>
          </td>
          <td class="num"><?= $row['paid_year'] !== null ? (int) $row['paid_year'] : '—' ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1) { ?>
    <nav class="pager" aria-label="Pagine">
      <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e($link(['pagina' => $page - 1])) ?>">← Indietro</a><?php } ?>
      <span class="muted">Pagina <?= $page ?> di <?= $pages ?> · <?= number_it($total) ?> soci</span>
      <?php if ($page < $pages) { ?><a class="btn btn-quiet btn-small" href="<?= e($link(['pagina' => $page + 1])) ?>">Avanti →</a><?php } ?>
    </nav>
  <?php } ?>
<?php } ?>
<?php if ($view === 'non-in-regola' && $rows !== []) { ?>
  <p class="help-line">Non in regola = soci attivi che non hanno ancora la quota <?= $year ?>. Apri la scheda e premi "Segna pagato <?= $year ?>".</p>
<?php } ?>
