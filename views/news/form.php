<?php
/** Nuova news o modifica: testo, immagine, a chi, quando. */
/** @var array|null $post */
/** @var array $input */
/** @var list<string> $errors */
/** @var bool $canAll */
/** @var array<int,string> $units */
/** @var array<int,string> $regions */
/** @var array $levels */
/** @var string $imageUrl */

use Assovia\Controllers\SetupController;
use Assovia\Core\Csrf;

$isNew = $post === null;
$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
$target = (string) ($input['target'] ?? '');
$when = (string) ($input['when'] ?? 'now');
$unitId = (int) ($input['target_unit_id'] ?? 0);
$regionId = (int) ($input['target_region_id'] ?? 0);
$back = $isNew ? '/news' : '/news/' . (int) $post['id'];
$unitWords = SetupController::levelsWords($levels);
$wasPublished = !$isNew && $post['status'] === 'published' && $post['publish_at'] <= gmdate('Y-m-d H:i:s');
?>
<p class="back"><a href="<?= e(url($back)) ?>">← <?= $isNew ? 'News' : 'Torna alla news' ?></a></p>
<div class="page-head"><h1><?= $isNew ? 'Scrivi una news' : 'Modifica news' ?></h1></div>

<?php if ($errors !== []) { ?>
  <div class="alert" role="alert">
    <p><strong>Controlla questi punti:</strong></p>
    <ul><?php foreach ($errors as $error) { ?><li><?= e($error) ?></li><?php } ?></ul>
  </div>
<?php } ?>

<form class="form form-wide member-form" method="post" action="<?= e(url($isNew ? '/news/nuova' : '/news/' . (int) $post['id'] . '/modifica')) ?>" enctype="multipart/form-data" data-busy="Salvataggio…">
  <?= Csrf::field() ?>

  <fieldset class="card form-block">
    <legend>La news</legend>
    <label for="title">Titolo</label>
    <input id="title" name="title" type="text" maxlength="150" required value="<?= $value('title') ?>"<?= $isNew ? ' autofocus' : '' ?>>
    <label for="body">Testo</label>
    <p class="hint">Lascia una riga vuota per andare a capo con un nuovo paragrafo. Gli indirizzi web diventano link.</p>
    <textarea id="body" name="body" rows="10" required><?= $value('body') ?></textarea>
    <label for="link_url">Link <span class="optional">(facoltativo)</span></label>
    <p class="hint">Es. il modulo di iscrizione o una pagina con i dettagli: compare come pulsante sotto il testo.</p>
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
    <legend>A chi</legend>
    <div class="choices">
      <?php if ($canAll) { ?>
        <label class="choice">
          <input type="radio" name="target" value="all"<?= $target === 'all' ? ' checked' : '' ?> required>
          <span><strong>Tutta l'associazione</strong><small>Tutti i soci la vedono.</small></span>
        </label>
      <?php } ?>
      <?php if ($units !== []) { ?>
        <label class="choice">
          <input type="radio" name="target" value="unit"<?= $target === 'unit' ? ' checked' : '' ?> required>
          <span><strong>Solo una parte della struttura</strong><small>Scegli tra <?= e($unitWords ?: 'le sedi') ?>: la vedono i soci iscritti lì e in quello che contiene.</small></span>
        </label>
      <?php } ?>
      <?php if ($regions !== []) { ?>
        <label class="choice">
          <input type="radio" name="target" value="region"<?= $target === 'region' ? ' checked' : '' ?> required>
          <span><strong>Una regione</strong><small>La vedono i soci iscritti in una sede di quella regione (chi non ha una sede: conta dove abita).</small></span>
        </label>
      <?php } ?>
    </div>
    <?php if ($units !== []) { ?>
    <div data-show-when="target=unit">
      <label for="target_unit_id">Dove</label>
      <?php if (count($units) > 8) { ?>
        <input type="search" class="select-filter" data-filter-select="target_unit_id" placeholder="Cerca per nome…" aria-label="Cerca">
      <?php } ?>
      <select id="target_unit_id" name="target_unit_id">
        <?php if ($unitId === 0) { ?><option value="">Scegli…</option><?php } ?>
        <?php foreach ($units as $id => $label) { ?>
          <option value="<?= (int) $id ?>"<?= $id === $unitId ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select>
    </div>
    <?php } ?>
    <?php if ($regions !== []) { ?>
    <div data-show-when="target=region">
      <label for="target_region_id">Regione</label>
      <select id="target_region_id" name="target_region_id">
        <?php if (count($regions) > 1 && $regionId === 0) { ?><option value="">Scegli…</option><?php } ?>
        <?php foreach ($regions as $id => $name) { ?>
          <option value="<?= (int) $id ?>"<?= $id === $regionId ? ' selected' : '' ?>><?= e($name) ?></option>
        <?php } ?>
      </select>
    </div>
    <?php } ?>
  </fieldset>

  <fieldset class="card form-block">
    <legend>Quando</legend>
    <div class="choices choices-inline">
      <label class="choice">
        <input type="radio" name="when" value="now"<?= $when === 'now' ? ' checked' : '' ?> required>
        <span><strong><?= $wasPublished ? 'Resta pubblicata' : 'Subito' ?></strong><small><?= $wasPublished ? 'Con la data di uscita di prima.' : 'Esce appena salvi.' ?></small></span>
      </label>
      <label class="choice">
        <input type="radio" name="when" value="later"<?= $when === 'later' ? ' checked' : '' ?>>
        <span><strong>In un giorno e un'ora</strong><small>Esce da sola.</small></span>
      </label>
      <label class="choice">
        <input type="radio" name="when" value="draft"<?= $when === 'draft' ? ' checked' : '' ?>>
        <span><strong>Bozza</strong><small>La finisci dopo; i soci non la vedono.</small></span>
      </label>
    </div>
    <div data-show-when="when=later">
      <label for="publish_date">Giorno e ora</label>
      <input id="publish_date" name="publish_date" type="datetime-local" value="<?= $value('publish_date') ?>">
    </div>
  </fieldset>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary btn-auto">Salva</button>
    <a class="btn btn-quiet btn-auto" href="<?= e(url($back)) ?>">Annulla</a>
  </div>
</form>
