<?php
/** App del socio: un evento, con iscrizione e "Aggiungi al calendario". */
/** @var array $event */
/** @var array $levels */
/** @var array|null $flash */

use Assovia\Controllers\EventsController;
use Assovia\Core\Csrf;
use Assovia\Events\EventFormat;
use Assovia\Events\EventRepository;
use Assovia\Structure\Audience;

$base = '/app/eventi/' . (int) $event['id'];
$image = EventsController::imageUrl($event);
$label = $event['target_type'] === 'all' ? 'Associazione' : Audience::label($event, $levels);
$place = EventFormat::place($event);
$map = EventFormat::mapQuery($event);
$registered = (int) $event['is_registered'] === 1;
$closed = EventRepository::registrationClosedReason($event);
$left = EventRepository::placesLeft($event);
$over = EventRepository::isOver($event);
?>
<p class="back"><a href="<?= e(url('/app/eventi')) ?>">← Eventi</a></p>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<article class="card news-article">
  <?php if ($image !== '') { ?><img class="news-image" src="<?= e($image) ?>" alt=""><?php } ?>
  <?php if ($event['cancelled_at'] !== null) { ?>
    <p class="alert" role="status"><strong>Evento annullato.</strong> <?= e((string) $event['cancel_reason']) ?></p>
  <?php } elseif ($over) { ?>
    <p class="notice" role="status">Questo evento è già passato.</p>
  <?php } ?>
  <p class="news-meta"><span class="tag tag-soft"><?= e($label) ?></span></p>
  <h1><?= e($event['title']) ?></h1>
  <dl class="kv event-facts">
    <dt>Quando</dt><dd><?= e(ucfirst(EventFormat::when($event))) ?></dd>
    <?php if ($place !== '') { ?><dt>Dove</dt><dd><?= e($place) ?></dd><?php } ?>
  </dl>

  <?php if ((int) $event['registration_open'] === 1 && $event['cancelled_at'] === null && !$over) { ?>
  <section class="event-signup<?= $registered ? ' is-registered' : '' ?>">
    <?php if ($registered) { ?>
      <p><strong>✓ Sei iscritto.</strong>
        <?= $closed === '' ? 'Puoi cancellarti fino al ' . e(local_date(EventRepository::deadline($event))) . '.' : '' ?></p>
      <?php if ($closed === '') { ?>
        <form method="post" action="<?= e(url($base . '/cancella-iscrizione')) ?>" data-confirm="Cancellare la tua iscrizione?">
          <?= Csrf::field() ?>
          <button type="submit" class="btn btn-quiet btn-auto">Cancella l'iscrizione</button>
        </form>
      <?php } ?>
    <?php } elseif ($closed !== '') { ?>
      <p><strong><?= e($closed) ?></strong></p>
    <?php } elseif ($left === 0) { ?>
      <p><strong>Posti esauriti.</strong> Se qualcuno si cancella, si libera un posto.</p>
    <?php } else { ?>
      <p>Iscrizioni entro il <strong><?= e(local_date(EventRepository::deadline($event))) ?></strong><?= $left !== null ? ' · ' . ($left === 1 ? 'resta 1 posto' : 'restano ' . e(number_it($left)) . ' posti') : '' ?>.</p>
      <form method="post" action="<?= e(url($base . '/iscrivimi')) ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn-primary">Iscriviti</button>
      </form>
    <?php } ?>
  </section>
  <?php } ?>

  <div class="news-body"><?= text_html((string) $event['description']) ?></div>

  <div class="action-row event-links">
    <?php if (!$over && $event['cancelled_at'] === null) { ?>
      <a class="btn btn-quiet btn-auto" href="<?= e(url($base . '/calendario.ics')) ?>">Aggiungi al calendario</a>
    <?php } ?>
    <?php if ($map !== '') { ?>
      <a class="btn btn-quiet btn-auto" href="<?= e('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($map)) ?>" target="_blank" rel="noopener noreferrer">Apri nella mappa</a>
    <?php } ?>
    <?php if ($event['link_url']) { ?>
      <a class="btn btn-quiet btn-auto" href="<?= e($event['link_url']) ?>" target="_blank" rel="noopener noreferrer">Apri il link</a>
    <?php } ?>
  </div>
</article>
