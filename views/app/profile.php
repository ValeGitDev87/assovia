<?php
/** App del socio: i suoi dati, contatti modificabili, foto, cambio password. */
/** @var array $member */
/** @var array $card */
/** @var array $input */
/** @var string $error */
/** @var string $passwordError */
/** @var bool $mustChange */
/** @var int $minPassword */
/** @var array|null $flash */
/** @var array $places sede del socio e quelle che la contengono, dalla più vicina */

use Assovia\Core\Csrf;
use Assovia\Structure\UnitDetails;

$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
?>
<h1 class="app-title">Profilo</h1>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if ($mustChange) { ?>
  <p class="alert" role="alert">Benvenuto! Stai usando una password provvisoria: scegline una tua qui sotto per continuare.</p>
<?php } else { ?>
<section class="card">
  <div class="profile-head">
    <?php if ($card['photo'] !== '') { ?>
      <img class="member-photo member-photo-small" src="<?= e($card['photo']) ?>" alt="La tua foto" width="72" height="96">
    <?php } ?>
    <div>
      <h2><?= e($card['name']) ?></h2>
      <p class="muted">Matricola <?= e($card['number']) ?> · <?= e($card['unit']) ?></p>
    </div>
  </div>
  <p class="hint">Nome, matricola e iscrizione li cambia chi gestisce i soci. Se c'è un errore, chiedi a loro.</p>
</section>

<?php if ($places !== []) { ?>
<section class="card">
  <h3>Dove sei iscritto</h3>
  <?php foreach ($places as $place) { ?>
    <div class="place">
      <p><strong><?= e($place['label']) ?></strong><?php if ($place['place_type'] === UnitDetails::VIRTUAL) { ?> <span class="tag tag-soft">Virtuale</span><?php } ?></p>
      <?php if (UnitDetails::hasAny($place)) { ?>
      <dl class="kv">
        <?php if (UnitDetails::addressLine($place) !== '') { ?><dt><?= $place['address'] ? 'Indirizzo' : 'Comune' ?></dt><dd><?= e(UnitDetails::addressLine($place)) ?></dd><?php } ?>
        <?php if ($place['opening_hours']) { ?><dt>Orari</dt><dd><?= e($place['opening_hours']) ?></dd><?php } ?>
        <?php if ($place['phone']) { ?><dt>Telefono</dt><dd><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $place['phone'])) ?>"><?= e($place['phone']) ?></a></dd><?php } ?>
        <?php if ($place['email']) { ?><dt>Email</dt><dd><a href="mailto:<?= e($place['email']) ?>"><?= e($place['email']) ?></a></dd><?php } ?>
        <?php if ($place['website']) { ?><dt>Sito</dt><dd><a href="<?= e($place['website']) ?>" target="_blank" rel="noopener noreferrer"><?= e(UnitDetails::shortWebsite($place['website'])) ?></a></dd><?php } ?>
      </dl>
      <?php } ?>
    </div>
  <?php } ?>
</section>
<?php } ?>

<section class="card">
  <h3>I tuoi contatti</h3>
  <?php if ($error !== '') { ?><p class="alert" role="alert"><?= e($error) ?></p><?php } ?>
  <form class="form" method="post" action="<?= e(url('/app/profilo')) ?>">
    <?= Csrf::field() ?>
    <label for="email">Email</label>
    <p class="hint">La usi per entrare e per recuperare la password.</p>
    <input id="email" name="email" type="email" maxlength="190" autocomplete="email" value="<?= $value('email') ?>">
    <label for="mobile">Cellulare <span class="optional">(facoltativo)</span></label>
    <input id="mobile" name="mobile" type="tel" maxlength="40" autocomplete="tel" value="<?= $value('mobile') ?>">
    <label for="address">Indirizzo <span class="optional">(facoltativo)</span></label>
    <input id="address" name="address" type="text" maxlength="190" autocomplete="street-address" value="<?= $value('address') ?>">
    <label for="municipality_label">Comune <span class="optional">(facoltativo)</span></label>
    <div class="geo-field" data-geo-search="<?= e(url('/geo/comuni')) ?>">
      <input id="municipality_label" name="municipality_label" type="text" maxlength="120" autocomplete="off" value="<?= $value('municipality_label') ?>" role="combobox" aria-expanded="false" aria-controls="municipality_results">
      <input type="hidden" name="municipality_id" value="<?= $value('municipality_id') ?>">
      <ul id="municipality_results" class="geo-results" role="listbox" hidden></ul>
    </div>
    <label for="postal_code">CAP <span class="optional">(facoltativo)</span></label>
    <input id="postal_code" name="postal_code" type="text" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" autocomplete="postal-code" value="<?= $value('postal_code') ?>">
    <div class="form-actions"><button type="submit" class="btn btn-primary">Salva i contatti</button></div>
  </form>
</section>

<section class="card">
  <h3>Foto della tessera</h3>
  <form method="post" action="<?= e(url('/app/profilo/foto')) ?>" enctype="multipart/form-data" class="form" data-busy="Carico…">
    <?= Csrf::field() ?>
    <p class="hint">La ritagliamo noi in formato tessera.</p>
    <label for="foto" class="sr-only">Foto</label>
    <input id="foto" name="foto" type="file" accept="image/*" required>
    <button type="submit" class="btn btn-quiet"><?= $card['photo'] !== '' ? 'Cambia la foto' : 'Salva la foto' ?></button>
  </form>
</section>
<?php } ?>

<section class="card" id="password">
  <h3><?= $mustChange ? 'Scegli la tua password' : 'Cambia password' ?></h3>
  <?php if ($passwordError !== '') { ?><p class="alert" role="alert"><?= e($passwordError) ?></p><?php } ?>
  <form class="form" method="post" action="<?= e(url('/app/profilo/password')) ?>">
    <?= Csrf::field() ?>
    <label for="current_password"><?= $mustChange ? 'Password provvisoria' : 'Password attuale' ?></label>
    <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
    <label for="new_password">Nuova password</label>
    <p class="hint">Almeno <?= $minPassword ?> caratteri. Una frase facile da ricordare va benissimo.</p>
    <input id="new_password" name="password" type="password" minlength="<?= $minPassword ?>" autocomplete="new-password" required>
    <label for="password_confirm">Ripeti la nuova password</label>
    <input id="password_confirm" name="password_confirm" type="password" minlength="<?= $minPassword ?>" autocomplete="new-password" required>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Salva la password</button></div>
  </form>
</section>

<?php if (!$mustChange) { $installMode = 'card'; require __DIR__ . '/../partials/install.php'; } ?>
