<?php
/** Un evento visto da chi gestisce: com'è nell'app, a chi arriva, iscritti, azioni. */
/** @var array $event */
/** @var string $state */
/** @var string $audience */
/** @var int $recipients */
/** @var array $levels */
/** @var list<array> $registrations */
/** @var array|null $flash */

use Assovia\Content\Publishing;
use Assovia\Controllers\EventsController;
use Assovia\Core\Csrf;
use Assovia\Events\EventFormat;
use Assovia\Events\EventRepository;
use Assovia\Structure\Audience;

$base = '/eventi/' . (int) $event['id'];
$image = EventsController::imageUrl($event);
$scheduled = Publishing::isScheduled($event);
[$stateLabel, $stateClass] = match ($state) {
    'annullati' => ['Annullato', 'status-off'],
    'bozze' => ['Bozza', 'status-off'],
    'passati' => ['Passato', 'status-off'],
    default => $scheduled ? ['Programmato', 'status-warn'] : ['Pubblicato', 'status-on'],
};
$place = EventFormat::place($event);
$left = EventRepository::placesLeft($event);
$registered = (int) $event['registered'];
$canDelete = $registered === 0 || $state !== 'prossimi';
?>
<p class="back"><a href="<?= e(url('/eventi?vista=' . $state)) ?>">← Eventi</a></p>
<div class="page-head">
  <h1><?= e($event['title']) ?></h1>
  <span class="status <?= $stateClass ?>"><?= e($stateLabel) ?></span>
  <?php if ($state !== 'annullati') { ?><a class="btn btn-quiet btn-auto push-right" href="<?= e(url($base . '/modifica')) ?>">Modifica</a><?php } ?>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="member-layout">
  <div class="member-main">
    <section class="card">
      <h3>Come lo vedono i soci</h3>
      <article class="news-article">
        <?php if ($image !== '') { ?><img class="news-image" src="<?= e($image) ?>" alt=""><?php } ?>
        <?php if ($event['cancelled_at'] !== null) { ?>
          <p class="alert" role="status"><strong>Annullato.</strong> <?= e((string) $event['cancel_reason']) ?></p>
        <?php } ?>
        <p class="news-meta"><span class="tag tag-soft"><?= e($event['target_type'] === 'all' ? 'Associazione' : Audience::label($event, $levels)) ?></span></p>
        <h2><?= e($event['title']) ?></h2>
        <dl class="kv event-facts">
          <dt>Quando</dt><dd><?= e(ucfirst(EventFormat::when($event))) ?></dd>
          <?php if ($place !== '') { ?><dt>Dove</dt><dd><?= e($place) ?></dd><?php } ?>
        </dl>
        <div class="news-body"><?= text_html((string) $event['description']) ?></div>
        <?php if ($event['link_url']) { ?><p><a class="btn btn-quiet btn-auto" href="<?= e($event['link_url']) ?>" target="_blank" rel="noopener noreferrer">Apri il link</a></p><?php } ?>
      </article>
    </section>

    <?php if ((int) $event['registration_open'] === 1 || $registered > 0) { ?>
    <section class="card">
      <div class="card-head">
        <h3>Iscritti</h3>
        <span class="muted"><?= number_it($registered) ?><?= $event['capacity'] !== null ? ' su ' . number_it((int) $event['capacity']) . ' posti' : '' ?></span>
        <?php if ($registered > 0) { ?><a class="btn btn-quiet btn-small btn-auto push-right" href="<?= e(url($base . '/iscritti.xlsx')) ?>">Scarica in Excel</a><?php } ?>
      </div>
      <?php if ($registrations === []) { ?>
        <p class="muted">Ancora nessuno. I soci si iscrivono dall'app, nella scheda Eventi.</p>
      <?php } else { ?>
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Socio</th><th>Matricola</th><th>Contatti</th><th>Iscritto il</th></tr></thead>
            <tbody>
            <?php foreach ($registrations as $person) { ?>
              <tr>
                <td><a href="<?= e(url('/soci/' . (int) $person['member_id'])) ?>"><strong><?= e($person['last_name'] . ' ' . $person['first_name']) ?></strong></a><?= $person['unit_name'] ? '<br><span class="muted">' . e($person['unit_name']) . '</span>' : '' ?></td>
                <td><?= e((string) $person['member_number']) ?></td>
                <td><?= e((string) $person['email']) ?><?= $person['mobile'] ? '<br>' . e($person['mobile']) : '' ?></td>
                <td class="nowrap"><?= e(local_date($person['created_at'], 'd/m/Y')) ?></td>
              </tr>
            <?php } ?>
            </tbody>
          </table>
        </div>
      <?php } ?>
    </section>
    <?php } ?>
  </div>

  <aside class="member-side">
    <section class="card">
      <h3>A chi arriva</h3>
      <p><strong><?= e($audience) ?></strong></p>
      <p class="hint">Lo vedono <?= $recipients === 1 ? '1 socio attivo' : number_it($recipients) . ' soci attivi' ?>, oggi. Chi entra dopo nello stesso gruppo lo vede anche lui.</p>
      <dl class="kv">
        <dt>Stato</dt><dd><?= e($stateLabel) ?></dd>
        <?php if ($event['status'] === Publishing::PUBLISHED && $event['publish_at'] !== null) { ?><dt><?= $scheduled ? 'Visibile dal' : 'Uscito il' ?></dt><dd><?= e(local_date($event['publish_at'])) ?></dd><?php } ?>
        <dt>Iscrizione</dt><dd><?php
          if ((int) $event['registration_open'] !== 1) {
              echo 'Non serve';
          } else {
              echo e('Entro il ' . local_date(EventRepository::deadline($event)));
              if ($left !== null) echo '<br><span class="muted">' . ($left === 0 ? 'Posti esauriti' : e(number_it($left) . ' posti liberi')) . '</span>';
          }
        ?></dd>
        <dt>Creato da</dt><dd><?= e($event['author_name']) ?></dd>
      </dl>
      <div class="action-row">
        <?php if ($state === 'bozze' || ($state === 'prossimi' && $scheduled)) { ?>
          <form method="post" action="<?= e(url($base . '/pubblica')) ?>" data-confirm="Pubblicarlo adesso? I destinatari lo vedranno subito.">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary btn-auto btn-small">Pubblica adesso</button>
          </form>
        <?php } ?>
        <?php if ($state === 'prossimi' && $registered === 0) { ?>
          <form method="post" action="<?= e(url($base . '/ritira')) ?>" data-confirm="Toglierlo ai soci e rimetterlo tra le bozze?">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-quiet btn-auto btn-small">Ritira</button>
          </form>
        <?php } ?>
        <?php if ($canDelete) { ?>
          <form method="post" action="<?= e(url($base . '/elimina')) ?>" data-confirm="Eliminare questo evento<?= $registered > 0 ? ' con i suoi ' . $registered . ' iscritti' : '' ?>? Non si torna indietro.">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-danger btn-auto btn-small">Elimina</button>
          </form>
        <?php } ?>
      </div>
    </section>

    <?php if ($state === 'prossimi' && !$scheduled) { ?>
    <section class="card danger-zone">
      <h3>Annulla l'evento</h3>
      <p class="hint">Resta nell'app con la scritta "Annullato" e il motivo<?= $registered > 0 ? '; gli iscritti ricevono un\'email' : '' ?>. Non si torna indietro.</p>
      <form class="form" method="post" action="<?= e(url($base . '/annulla')) ?>" data-confirm="Annullare l'evento?<?= $registered > 0 ? ' Avviseremo ' . $registered . ' iscritti.' : '' ?>">
        <?= Csrf::field() ?>
        <label for="motivo">Motivo</label>
        <input id="motivo" name="motivo" type="text" maxlength="255" required placeholder="Es. maltempo, rinviato a gennaio">
        <div class="form-actions"><button type="submit" class="btn btn-danger btn-auto btn-small">Annulla l'evento</button></div>
      </form>
    </section>
    <?php } ?>
  </aside>
</div>
