<?php
/**
 * Il tasto unico dell'evento (R45): "Partecipa" oppure, se partecipi già, "Annulla".
 * Variabili: $event (con is_registered e registered), $answerBack ('lista', 'miei' o '' per la pagina dell'evento).
 */
/** @var array $event */
/** @var string $answerBack */

use Assovia\Core\Csrf;
use Assovia\Events\EventRepository;

$joined = (int) $event['is_registered'] === 1;
$closed = EventRepository::registrationClosedReason($event);
$left = EventRepository::placesLeft($event);
$action = url('/app/eventi/' . (int) $event['id'] . '/partecipazione');
if ($event['cancelled_at'] !== null || EventRepository::isOver($event)) return;
?>
<div class="event-answer<?= $joined ? ' is-joined' : '' ?>">
  <?php if ($joined) { ?>
    <span class="event-answer-state">✓ Partecipi</span>
  <?php } elseif ($closed !== '') { ?>
    <span class="event-answer-state muted"><?= e($closed) ?></span>
  <?php } elseif ($left === 0) { ?>
    <span class="event-answer-state muted">Posti esauriti</span>
  <?php } elseif ($left !== null) { ?>
    <span class="event-answer-state muted"><?= $left === 1 ? 'Resta 1 posto' : 'Restano ' . e(number_it($left)) . ' posti' ?></span>
  <?php } else { ?>
    <span class="event-answer-state muted">Rispondi entro il <?= e(local_date(EventRepository::deadline($event), 'd/m')) ?></span>
  <?php } ?>
  <?php if ($closed === '' && ($joined || $left !== 0)) { ?>
    <form method="post" action="<?= e($action) ?>"<?= $joined ? ' data-confirm="Annullare la tua partecipazione?"' : '' ?>>
      <?= Csrf::field() ?>
      <input type="hidden" name="azione" value="<?= $joined ? 'annulla' : 'partecipa' ?>">
      <input type="hidden" name="ritorno" value="<?= e($answerBack) ?>">
      <button type="submit" class="btn <?= $joined ? 'btn-quiet' : 'btn-primary' ?> btn-auto"><?= $joined ? 'Annulla' : 'Partecipa' ?></button>
    </form>
  <?php } ?>
</div>
