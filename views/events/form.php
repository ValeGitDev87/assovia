<?php
/** Nuovo evento o modifica: cosa, dove, quando, iscrizione, a chi, pubblicazione. */
/** @var array|null $event */
/** @var array $input */
/** @var list<string> $errors */
/** @var bool $canAll */
/** @var array<int,string> $units */
/** @var array<int,string> $regions */
/** @var array $levels */
/** @var string $imageUrl */

use Assovia\Content\Publishing;
use Assovia\Core\Csrf;

$isNew = $event === null;
$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
$back = $isNew ? '/eventi' : '/eventi/' . (int) $event['id'];
$wasPublished = !$isNew && Publishing::isLive($event);
$registration = !empty($input['registration_open']);
$registered = (int) ($event['registered'] ?? 0);
?>
<p class="back"><a href="<?= e(url($back)) ?>">← <?= $isNew ? 'Eventi' : 'Torna all\'evento' ?></a></p>
<div class="page-head"><h1><?= $isNew ? 'Nuovo evento' : 'Modifica evento' ?></h1></div>

<?php if ($errors !== []) { ?>
  <div class="alert" role="alert">
    <p><strong>Controlla questi punti:</strong></p>
    <ul><?php foreach ($errors as $error) { ?><li><?= e($error) ?></li><?php } ?></ul>
  </div>
<?php } ?>

<form class="form form-wide member-form" method="post" action="<?= e(url($isNew ? '/eventi/nuovo' : '/eventi/' . (int) $event['id'] . '/modifica')) ?>" enctype="multipart/form-data" data-busy="Salvataggio…">
  <?= Csrf::field() ?>

  <fieldset class="card form-block">
    <legend>L'evento</legend>
    <label for="title">Titolo</label>
    <input id="title" name="title" type="text" maxlength="150" required value="<?= $value('title') ?>" placeholder="Es. Cena sociale di Natale"<?= $isNew ? ' autofocus' : '' ?>>
    <label for="description">Descrizione</label>
    <p class="hint">Cosa si fa, cosa portare, quanto costa se serve. Lascia una riga vuota per un nuovo paragrafo.</p>
    <textarea id="description" name="description" rows="8" required><?= $value('description') ?></textarea>
    <label for="link_url">Link <span class="optional">(facoltativo)</span></label>
    <p class="hint">Es. il programma completo o il modulo per pagare: compare come pulsante.</p>
    <input id="link_url" name="link_url" type="text" inputmode="url" maxlength="255" placeholder="www.esempio.it" value="<?= $value('link_url') ?>">
    <label for="image">Immagine <span class="optional">(facoltativa)</span></label>
    <?php if ($imageUrl !== '') { ?>
      <div class="logo-current">
        <img src="<?= e($imageUrl) ?>" alt="" width="160" height="90" class="news-thumb">
        <label class="check-line"><input type="checkbox" name="remove_image" value="1"> Togli l'immagine</label>
      </div>
    <?php } ?>
    <p class="hint">JPG, PNG o WebP fino a 8 MB. La rimpiccioliamo noi.</p>
    <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp">
  </fieldset>

  <fieldset class="card form-block">
    <legend>Quando e dove</legend>
    <div class="field-row">
      <div>
        <label for="starts_local">Inizio</label>
        <input id="starts_local" name="starts_local" type="datetime-local" required value="<?= $value('starts_local') ?>">
      </div>
      <div>
        <label for="ends_local">Fine <span class="optional">(facoltativa)</span></label>
        <input id="ends_local" name="ends_local" type="datetime-local" value="<?= $value('ends_local') ?>">
      </div>
    </div>
    <label for="place_name">Posto <span class="optional">(facoltativo)</span></label>
    <input id="place_name" name="place_name" type="text" maxlength="150" placeholder="Es. Sede Nord, Palazzetto dello sport, online" value="<?= $value('place_name') ?>">
    <label for="address">Indirizzo <span class="optional">(facoltativo)</span></label>
    <input id="address" name="address" type="text" maxlength="190" placeholder="Es. Via Roma 1" value="<?= $value('address') ?>">
    <label for="municipality_label">Comune <span class="optional">(facoltativo)</span></label>
    <div class="geo-field" data-geo-search="<?= e(url('/geo/comuni')) ?>">
      <input id="municipality_label" name="municipality_label" type="text" maxlength="120" autocomplete="off" value="<?= $value('municipality_label') ?>" role="combobox" aria-expanded="false" aria-controls="municipality_results" placeholder="Scrivi le prime lettere…">
      <input type="hidden" name="municipality_id" value="<?= $value('municipality_id') ?>">
      <ul id="municipality_results" class="geo-results" role="listbox" hidden></ul>
    </div>
  </fieldset>

  <fieldset class="card form-block">
    <legend>Iscrizione</legend>
    <label class="check-line">
      <input type="checkbox" name="registration_open" value="1"<?= $registration ? ' checked' : '' ?>>
      <span><strong>I soci si iscrivono dall'app</strong> · vedi chi viene e scarichi l'elenco in Excel</span>
    </label>
    <?php if ($registered > 0) { ?><p class="hint">Ci sono già <?= $registered ?> iscritti.</p><?php } ?>
    <div data-show-when="registration_open=1">
      <div class="field-row">
        <div>
          <label for="capacity">Posti <span class="optional">(facoltativo)</span></label>
          <p class="hint">Vuoto = senza limite. Finiti i posti compare "Posti esauriti".</p>
          <input id="capacity" name="capacity" type="number" min="1" max="100000" inputmode="numeric" value="<?= $value('capacity') ?>">
        </div>
        <div>
          <label for="deadline_local">Iscrizioni entro <span class="optional">(facoltativo)</span></label>
          <p class="hint">Vuoto = fino all'inizio. Fino ad allora ci si può anche cancellare.</p>
          <input id="deadline_local" name="deadline_local" type="datetime-local" value="<?= $value('deadline_local') ?>">
        </div>
      </div>
    </div>
  </fieldset>

  <?php $pronoun = 'lo'; $ending = 'o'; $whenTitle = 'Quando lo vedono i soci'; require __DIR__ . '/../partials/audience-fields.php'; require __DIR__ . '/../partials/when-fields.php'; ?>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary btn-auto">Salva</button>
    <a class="btn btn-quiet btn-auto" href="<?= e(url($back)) ?>">Annulla</a>
  </div>
</form>
