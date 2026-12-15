<?php
/** App del socio: eventi in arrivo che lo riguardano, oppure solo quelli a cui partecipa. Su ognuno il tasto Partecipa/Annulla. */
/** @var list<array> $events */
/** @var bool $more */
/** @var int $page */
/** @var bool $mine */
/** @var array $levels */
/** @var array|null $flash */

use Assovia\Controllers\EventsController;
use Assovia\Events\EventFormat;

$list = static fn(bool $mine, int $page = 1): string => url('/app/eventi') . ($mine || $page > 1 ? '?' . http_build_query(array_filter(['vista' => $mine ? 'miei' : null, 'pagina' => $page > 1 ? $page : null])) : '');
$answerBack = $mine ? 'miei' : 'lista';
?>
<h1 class="app-title">Eventi</h1>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<nav class="seg-control app-seg" aria-label="Quali eventi">
  <a href="<?= e($list(false)) ?>"<?= !$mine ? ' aria-current="page"' : '' ?>>In arrivo</a>
  <a href="<?= e($list(true)) ?>"<?= $mine ? ' aria-current="page"' : '' ?>>Partecipo</a>
</nav>

<?php if ($events === []) { ?>
  <section class="card empty">
    <h2><?= $mine ? 'Non partecipi ancora a nessun evento' : 'Nessun evento in arrivo' ?></h2>
    <p><?= $mine ? 'Tocca "Partecipa" su un evento e lo trovi qui.' : 'Qui troverai gli eventi della tua associazione e della tua sede.' ?></p>
  </section>
<?php } ?>
<div class="news-list">
<?php foreach ($events as $event) {
    [$day, $month] = EventFormat::badge((string) $event['starts_at']);
    $image = EventsController::imageUrl($event);
    $place = EventFormat::place($event); ?>
  <article class="card event-card">
    <a class="news-card event-card-link" href="<?= e(url('/app/eventi/' . (int) $event['id'])) ?>">
      <?php if ($image !== '') { ?><img class="news-card-image" src="<?= e($image) ?>" alt="" loading="lazy"><?php } ?>
      <span class="event-card-row">
        <span class="date-badge" aria-hidden="true"><strong><?= e($day) ?></strong><?= e($month) ?></span>
        <span class="event-card-body">
          <strong class="news-card-title"><?= e($event['title']) ?></strong>
          <span class="news-card-text"><?= e(ucfirst(EventFormat::when($event))) ?></span>
          <?php if ($place !== '') { ?><span class="news-card-text"><?= e($place) ?></span><?php } ?>
          <?php if ($event['cancelled_at'] !== null) { ?><span class="event-card-tags"><span class="tag tag-danger">Annullato</span></span><?php } ?>
        </span>
      </span>
    </a>
    <?php require __DIR__ . '/../partials/event-answer.php'; ?>
  </article>
<?php } ?>
</div>
<?php if ($page > 1 || $more) { ?>
  <nav class="pager" aria-label="Pagine">
    <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e($list($mine, $page - 1)) ?>">← Prima</a><?php } ?>
    <?php if ($more) { ?><a class="btn btn-quiet btn-small" href="<?= e($list($mine, $page + 1)) ?>">Dopo →</a><?php } ?>
  </nav>
<?php } ?>
