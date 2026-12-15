<?php
/** Chi partecipa a cosa (R45): tutte le risposte "Partecipa", per evento e per socio, scaricabili in Excel. */
/** @var list<array> $rows */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var string $when */
/** @var int $eventId */
/** @var string $search */
/** @var array<int,string> $eventOptions */

$query = static fn(array $change = []): string => http_build_query(array_filter(
    array_merge(['quando' => $when === 'passati' ? 'passati' : null, 'evento' => $eventId ?: null, 'q' => $search !== '' ? $search : null], $change),
    static fn($value) => $value !== null && $value !== '' && $value !== 0
));
$link = static fn(array $change = []): string => url('/eventi/partecipanti') . (($q = $query($change)) !== '' ? '?' . $q : '');
$lastEvent = 0;
?>
<p class="back"><a href="<?= e(url('/eventi')) ?>">← Eventi</a></p>
<div class="page-head">
  <h1>Chi partecipa</h1>
  <?php if ($total > 0) { ?><a class="btn btn-quiet btn-auto push-right" href="<?= e(url('/eventi/partecipanti.xlsx') . (($q = $query()) !== '' ? '?' . $q : '')) ?>">Scarica in Excel</a><?php } ?>
</div>

<div class="toolbar">
  <nav class="seg-control" aria-label="Quali eventi">
    <a href="<?= e($link(['quando' => null, 'evento' => null, 'pagina' => null])) ?>"<?= $when === 'prossimi' ? ' aria-current="page"' : '' ?>>Prossimi eventi</a>
    <a href="<?= e($link(['quando' => 'passati', 'evento' => null, 'pagina' => null])) ?>"<?= $when === 'passati' ? ' aria-current="page"' : '' ?>>Eventi passati</a>
  </nav>
</div>

<form class="filter-bar" method="get" action="<?= e(url('/eventi/partecipanti')) ?>">
  <?php if ($when === 'passati') { ?><input type="hidden" name="quando" value="passati"><?php } ?>
  <label class="sr-only" for="evento">Evento</label>
  <select id="evento" name="evento">
    <option value="">Tutti gli eventi</option>
    <?php foreach ($eventOptions as $id => $label) { ?>
      <option value="<?= (int) $id ?>"<?= $id === $eventId ? ' selected' : '' ?>><?= e($label) ?></option>
    <?php } ?>
  </select>
  <label class="sr-only" for="q">Socio</label>
  <input id="q" name="q" type="search" maxlength="80" placeholder="Cognome, nome o matricola" value="<?= e($search) ?>">
  <button type="submit" class="btn btn-quiet btn-auto btn-small">Cerca</button>
  <?php if ($eventId > 0 || $search !== '') { ?><a class="btn btn-quiet btn-auto btn-small" href="<?= e($link(['evento' => null, 'q' => null, 'pagina' => null])) ?>">Togli i filtri</a><?php } ?>
</form>

<?php if ($rows === []) { ?>
  <section class="empty">
    <h2><?= $eventId > 0 || $search !== '' ? 'Nessuno con questi filtri' : ($when === 'passati' ? 'Nessuna partecipazione a eventi passati' : 'Ancora nessuno partecipa ai prossimi eventi') ?></h2>
    <p>I soci rispondono dall'app con il tasto "Partecipa".</p>
  </section>
<?php } else { ?>
  <p class="muted"><?= $total === 1 ? '1 partecipazione' : number_it($total) . ' partecipazioni' ?></p>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Socio</th><th>Sede</th><th>Contatti</th><th>Ha risposto il</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row) { ?>
        <?php if ((int) $row['event_id'] !== $lastEvent) { $lastEvent = (int) $row['event_id']; ?>
          <tr class="table-group">
            <th colspan="4" scope="colgroup">
              <a href="<?= e(url('/eventi/' . $lastEvent)) ?>"><?= e($row['title']) ?></a>
              <span class="muted"> · <?= e(local_date($row['starts_at'], 'd/m/Y H:i')) ?></span>
            </th>
          </tr>
        <?php } ?>
        <tr>
          <td><a href="<?= e(url('/soci/' . (int) $row['member_id'])) ?>"><strong><?= e($row['last_name'] . ' ' . $row['first_name']) ?></strong></a><?= $row['member_number'] ? ' <span class="muted">' . e($row['member_number']) . '</span>' : '' ?></td>
          <td><?= e((string) $row['unit_name']) ?></td>
          <td><?= e((string) $row['email']) ?><?= $row['mobile'] ? '<br>' . e($row['mobile']) : '' ?></td>
          <td class="nowrap"><?= e(local_date($row['created_at'], 'd/m/Y')) ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1) { ?>
    <nav class="pager" aria-label="Pagine">
      <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e($link(['pagina' => $page - 1 > 1 ? $page - 1 : null])) ?>">← Indietro</a><?php } ?>
      <span class="muted">Pagina <?= $page ?> di <?= $pages ?></span>
      <?php if ($page < $pages) { ?><a class="btn btn-quiet btn-small" href="<?= e($link(['pagina' => $page + 1])) ?>">Avanti →</a><?php } ?>
    </nav>
  <?php } ?>
<?php } ?>
