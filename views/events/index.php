<?php
/** Eventi per chi gestisce: In programma, Bozze, Passati, Annullati. */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var array<string,int> $counts */
/** @var string $view */
/** @var array $levels */
/** @var array|null $flash */

use Assovia\Content\Publishing;
use Assovia\Events\EventFormat;
use Assovia\Events\EventRepository;
use Assovia\Structure\Audience;

$link = static fn(string $view, int $page = 1): string => url('/eventi') . '?vista=' . rawurlencode($view) . ($page > 1 ? '&pagina=' . $page : '');
$empty = [
    'prossimi' => ['Nessun evento in programma', 'Crea il primo con "+ Nuovo evento": puoi invitare tutti o solo una sede, e chiedere l\'iscrizione.'],
    'bozze' => ['Nessuna bozza', ''],
    'passati' => ['Nessun evento passato', ''],
    'annullati' => ['Nessun evento annullato', ''],
][$view];
?>
<div class="page-head">
  <h1>Eventi</h1>
  <a class="btn btn-primary btn-auto push-right" href="<?= e(url('/eventi/nuovo')) ?>">+ Nuovo evento</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="toolbar">
  <nav class="seg-control" aria-label="Quali eventi">
    <?php foreach (EventRepository::VIEWS as $key => $label) { ?>
      <a href="<?= e($link($key)) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="seg-count"><?= number_it($counts[$key]) ?></span></a>
    <?php } ?>
  </nav>
</div>

<?php if ($rows === []) { ?>
  <section class="empty">
    <h2><?= e($empty[0]) ?></h2>
    <?php if ($empty[1] !== '') { ?><p><?= e($empty[1]) ?></p><?php } ?>
  </section>
<?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Quando</th><th>Evento</th><th>A chi</th><th>Iscritti</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row) {
          $left = EventRepository::placesLeft($row); ?>
        <tr>
          <td class="nowrap"><?= e(local_date($row['starts_at'], 'd/m/Y')) ?><br><span class="muted"><?= e(local_date($row['starts_at'], 'H:i')) ?></span></td>
          <td>
            <a href="<?= e(url('/eventi/' . (int) $row['id'])) ?>"><strong><?= e($row['title']) ?></strong></a>
            <?php if (Publishing::isScheduled($row)) { ?> <span class="tag tag-soft">Visibile dal <?= e(local_date($row['publish_at'], 'd/m')) ?></span><?php } ?>
            <?php $place = EventFormat::place($row); if ($place !== '') { ?><br><span class="muted"><?= e($place) ?></span><?php } ?>
          </td>
          <td><?= e(Audience::label($row, $levels)) ?></td>
          <td class="nowrap">
            <?php if ((int) $row['registration_open'] === 1) { ?>
              <strong><?= number_it((int) $row['registered']) ?></strong><?= $row['capacity'] !== null ? ' / ' . number_it((int) $row['capacity']) : '' ?>
              <?php if ($left === 0) { ?><br><span class="tag tag-warn">Completo</span><?php } ?>
            <?php } else { ?>
              <span class="muted">Senza iscrizione</span>
            <?php } ?>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1) { ?>
    <nav class="pager" aria-label="Pagine">
      <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e($link($view, $page - 1)) ?>">← Indietro</a><?php } ?>
      <span class="muted">Pagina <?= $page ?> di <?= $pages ?> · <?= number_it($total) ?> eventi</span>
      <?php if ($page < $pages) { ?><a class="btn btn-quiet btn-small" href="<?= e($link($view, $page + 1)) ?>">Avanti →</a><?php } ?>
    </nav>
  <?php } ?>
<?php } ?>
