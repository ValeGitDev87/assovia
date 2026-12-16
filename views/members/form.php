<?php
/** Nuovo socio o modifica: una sola pagina divisa in blocchi (R33). Obbligatori cognome, nome, email (R47), categoria e privacy. */
/** @var array|null $member */
/** @var array $input */
/** @var list<string> $errors */
/** @var array<int,string> $units */
/** @var bool $canChooseAssociation */
/** @var array $levels */
/** @var array<int,string> $categories */
/** @var array $fields */
/** @var bool $needsApproval */
/** @var bool $canApprove */

use Assovia\Core\Csrf;
use Assovia\Members\MemberRepository;

$isNew = $member === null;
$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
$fieldValue = static fn(int $id): string => (string) (($input['field'] ?? [])[$id] ?? '');
$unitId = (int) ($input['unit_id'] ?? 0);
$categoryId = (int) ($input['category_id'] ?? 0);
if ($categoryId === 0 && count($categories) === 1) $categoryId = (int) array_key_first($categories);
$action = $isNew ? '/soci/nuovo' : '/soci/' . (int) $member['id'] . '/modifica';
$back = $isNew ? '/soci' : '/soci/' . (int) $member['id'];
$geo = static function (string $name, string $label, string $hint) use ($value): void { ?>
  <label for="<?= $name ?>_label"><?= e($label) ?> <span class="optional">(facoltativo)</span></label>
  <?php if ($hint !== '') { ?><p class="hint"><?= e($hint) ?></p><?php } ?>
  <div class="geo-field" data-geo-search="<?= e(url('/geo/comuni')) ?>">
    <input id="<?= $name ?>_label" name="<?= $name ?>_label" type="text" maxlength="120" autocomplete="off" value="<?= $value($name . '_label') ?>" role="combobox" aria-expanded="false" aria-controls="<?= $name ?>_results">
    <input type="hidden" name="<?= $name ?>_id" value="<?= $value($name . '_id') ?>">
    <ul id="<?= $name ?>_results" class="geo-results" role="listbox" hidden></ul>
  </div>
<?php };
$placeWord = $levels !== [] ? mb_strtolower($levels[0]['name']) : 'sede';
?>
<p class="back"><a href="<?= e(url($back)) ?>">← <?= $isNew ? 'Soci' : 'Torna alla scheda' ?></a></p>
<div class="page-head">
  <h1><?= $isNew ? 'Nuovo socio' : 'Modifica ' . e($member['first_name'] . ' ' . $member['last_name']) ?></h1>
</div>

<?php if ($errors !== []) { ?>
  <div class="alert" role="alert">
    <p><strong>Controlla questi punti:</strong></p>
    <ul><?php foreach ($errors as $error) { ?><li><?= e($error) ?></li><?php } ?></ul>
  </div>
<?php } ?>

<form class="form form-wide member-form" method="post" action="<?= e(url($action)) ?>">
  <?= Csrf::field() ?>
  <p class="hint">Servono solo i campi senza "(facoltativo)". Il resto si può completare dopo.</p>

  <fieldset class="card form-block">
    <legend>Dati personali</legend>
    <div class="grid-2">
      <div>
        <label for="last_name">Cognome</label>
        <input id="last_name" name="last_name" type="text" maxlength="80" required autocomplete="off" value="<?= $value('last_name') ?>"<?= $isNew ? ' autofocus' : '' ?>>
      </div>
      <div>
        <label for="first_name">Nome</label>
        <input id="first_name" name="first_name" type="text" maxlength="80" required autocomplete="off" value="<?= $value('first_name') ?>">
      </div>
    </div>
    <div class="grid-2">
      <div>
        <label for="gender">Sesso <span class="optional">(facoltativo)</span></label>
        <select id="gender" name="gender">
          <option value="">—</option>
          <option value="M"<?= ($input['gender'] ?? '') === 'M' ? ' selected' : '' ?>>Maschio</option>
          <option value="F"<?= ($input['gender'] ?? '') === 'F' ? ' selected' : '' ?>>Femmina</option>
        </select>
      </div>
      <div>
        <label for="birth_date">Data di nascita <span class="optional">(facoltativo)</span></label>
        <input id="birth_date" name="birth_date" type="date" min="1900-01-01" max="<?= e(gmdate('Y-m-d')) ?>" value="<?= $value('birth_date') ?>">
      </div>
    </div>
    <?php $geo('birth_municipality', 'Comune di nascita', ''); ?>
    <label for="birth_abroad">Nato all'estero? Scrivi dove <span class="optional">(facoltativo)</span></label>
    <input id="birth_abroad" name="birth_abroad" type="text" maxlength="80" value="<?= $value('birth_abroad') ?>" placeholder="Es. Buenos Aires, Argentina">
    <label for="tax_code">Codice fiscale <span class="optional">(facoltativo)</span></label>
    <input id="tax_code" name="tax_code" type="text" maxlength="24" autocomplete="off" spellcheck="false" class="upper" placeholder="Es. RSSMRA80A01H501U" value="<?= $value('tax_code') ?>">
  </fieldset>

  <fieldset class="card form-block">
    <legend>Contatti</legend>
    <label for="email">Email</label>
    <p class="hint">Qui il socio riceve il link per entrare nell'app e scegliere la sua password. Se la dimentica, la recupera da solo.</p>
    <input id="email" name="email" type="email" maxlength="190" required autocomplete="off" value="<?= $value('email') ?>">
    <label for="mobile">Cellulare <span class="optional">(facoltativo)</span></label>
    <input id="mobile" name="mobile" type="tel" maxlength="40" autocomplete="off" value="<?= $value('mobile') ?>">
  </fieldset>

  <fieldset class="card form-block">
    <legend>Residenza</legend>
    <label for="address">Indirizzo <span class="optional">(facoltativo)</span></label>
    <input id="address" name="address" type="text" maxlength="190" value="<?= $value('address') ?>" placeholder="Via, numero civico">
    <div class="grid-2 grid-wide-first">
      <div><?php $geo('municipality', 'Comune', ''); ?></div>
      <div>
        <label for="postal_code">CAP <span class="optional">(facoltativo)</span></label>
        <input id="postal_code" name="postal_code" type="text" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" value="<?= $value('postal_code') ?>">
      </div>
    </div>
  </fieldset>

  <fieldset class="card form-block">
    <legend>Iscrizione</legend>
    <?php if ($units === [] && $canChooseAssociation) { ?>
      <input type="hidden" name="unit_id" value="0">
      <p class="hint">Il socio è iscritto direttamente all'associazione.</p>
    <?php } else { ?>
      <label for="unit_id">Dove è iscritto</label>
      <?php if (count($units) > 8) { ?>
        <input type="search" class="select-filter" data-filter-select="unit_id" placeholder="Cerca la <?= e($placeWord) ?> per nome…" aria-label="Cerca dove è iscritto">
      <?php } ?>
      <select id="unit_id" name="unit_id" required>
        <?php if ($canChooseAssociation) { ?>
          <option value="0"<?= $unitId === 0 ? ' selected' : '' ?>>Direttamente nell'associazione</option>
        <?php } elseif ($unitId === 0) { ?>
          <option value="" selected disabled>Scegli…</option>
        <?php } ?>
        <?php foreach ($units as $id => $label) { ?>
          <option value="<?= (int) $id ?>"<?= $id === $unitId ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php } ?>
      </select>
    <?php } ?>
    <div class="grid-2">
      <div>
        <label for="category_id">Categoria</label>
        <select id="category_id" name="category_id" required>
          <?php if ($categoryId === 0) { ?><option value="" selected disabled>Scegli…</option><?php } ?>
          <?php foreach ($categories as $id => $name) { ?>
            <option value="<?= (int) $id ?>"<?= $id === $categoryId ? ' selected' : '' ?>><?= e($name) ?></option>
          <?php } ?>
        </select>
      </div>
      <div>
        <label for="joined_year">Anno di iscrizione <span class="optional">(facoltativo)</span></label>
        <input id="joined_year" name="joined_year" type="number" min="1900" max="<?= MemberRepository::currentYear() + 1 ?>" value="<?= $value('joined_year') ?>">
      </div>
    </div>
  </fieldset>

  <?php if ($fields !== []) { ?>
  <fieldset class="card form-block">
    <legend>Altri dati</legend>
    <?php foreach ($fields as $field) {
        $id = (int) $field['id'];
        $name = 'field[' . $id . ']';
        $required = (int) $field['is_required'] === 1;
        $current = $fieldValue($id); ?>
      <label for="field_<?= $id ?>"><?= e($field['label']) ?><?= $required ? '' : ' <span class="optional">(facoltativo)</span>' ?></label>
      <?php if ($field['field_type'] === 'choice') { ?>
        <select id="field_<?= $id ?>" name="<?= e($name) ?>"<?= $required ? ' required' : '' ?>>
          <option value="">—</option>
          <?php foreach (explode("\n", (string) $field['options']) as $option) { ?>
            <option<?= $option === $current ? ' selected' : '' ?>><?= e($option) ?></option>
          <?php } ?>
        </select>
      <?php } else { ?>
        <input id="field_<?= $id ?>" name="<?= e($name) ?>" type="<?= $field['field_type'] === 'date' ? 'date' : 'text' ?>"<?= $field['field_type'] === 'number' ? ' inputmode="decimal"' : '' ?> maxlength="500" value="<?= e($current) ?>"<?= $required ? ' required' : '' ?>>
      <?php } ?>
    <?php } ?>
  </fieldset>
  <?php } ?>

  <fieldset class="card form-block">
    <legend>Note e privacy</legend>
    <label for="notes">Note interne <span class="optional">(facoltative, il socio non le vede)</span></label>
    <textarea id="notes" name="notes" rows="3" maxlength="2000"><?= $value('notes') ?></textarea>
    <label class="check-line">
      <input type="checkbox" name="privacy_consent" value="1" required<?= !empty($input['privacy_consent']) ? ' checked' : '' ?>>
      Il socio ha dato il consenso al trattamento dei dati personali
    </label>
    <?php if ($isNew) { ?>
      <label class="check-line">
        <input type="checkbox" name="send_invite" value="1"<?= !empty($input['send_invite']) ? ' checked' : '' ?>>
        Quando è attivo, manda l'invito per l'app all'email del socio
      </label>
    <?php } ?>
  </fieldset>

  <div class="form-actions">
    <?php if ($isNew && $needsApproval && $canApprove) { ?>
      <button type="submit" name="azione" value="approva" class="btn btn-primary btn-auto">Salva e approva</button>
      <button type="submit" name="azione" value="salva" class="btn btn-quiet btn-auto">Salva in attesa di approvazione</button>
    <?php } else { ?>
      <button type="submit" class="btn btn-primary btn-auto"><?= $isNew ? ($needsApproval ? 'Salva e manda in approvazione' : 'Salva il socio') : 'Salva le modifiche' ?></button>
    <?php } ?>
    <a class="btn btn-quiet btn-auto" href="<?= e(url($back)) ?>">Annulla</a>
  </div>
</form>
