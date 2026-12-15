<?php
/**
 * Riquadro "Quando" dei moduli di news ed eventi.
 * Variabili: $input, $pronoun ('la' o 'lo'), $ending ('a' o 'o'), $whenTitle, $wasPublished.
 */
?>
<?php
$when = (string) ($input['when'] ?? 'now');
$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
?>
  <fieldset class="card form-block">
    <legend><?= e($whenTitle) ?></legend>
    <div class="choices choices-inline">
      <label class="choice">
        <input type="radio" name="when" value="now"<?= $when === 'now' ? ' checked' : '' ?> required>
        <span><strong><?= $wasPublished ? 'Resta pubblicat' . $ending : 'Subito' ?></strong><small><?= $wasPublished ? 'Con la data di uscita di prima.' : 'Esce appena salvi.' ?></small></span>
      </label>
      <label class="choice">
        <input type="radio" name="when" value="later"<?= $when === 'later' ? ' checked' : '' ?>>
        <span><strong>In un giorno e un'ora</strong><small>Esce da sola.</small></span>
      </label>
      <label class="choice">
        <input type="radio" name="when" value="draft"<?= $when === 'draft' ? ' checked' : '' ?>>
        <span><strong>Bozza</strong><small><?= ucfirst($pronoun) ?> finisci dopo; i soci non <?= $pronoun ?> vedono.</small></span>
      </label>
    </div>
    <div data-show-when="when=later">
      <label for="publish_date">Giorno e ora</label>
      <input id="publish_date" name="publish_date" type="datetime-local" value="<?= $value('publish_date') ?>">
    </div>
  </fieldset>

