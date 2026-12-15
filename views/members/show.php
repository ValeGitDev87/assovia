<?php
/** Scheda del socio: dati, stato e azioni, anno pagato, accesso all'app, foto e tessera, storico. */
/** @var array $member */
/** @var string $unitLabel */
/** @var array $fields */
/** @var array<int,string> $values */
/** @var array $history */
/** @var array $levels */
/** @var bool $canApprove */
/** @var bool $isAdmin */
/** @var array|null $secret */
/** @var array|null $flash */
/** @var int $year */
/** @var array $cardSample */
/** @var list<array>|null $events */
/** @var array $user */
/** @var \Assovia\Tenant\Brand $brand */

use Assovia\Controllers\MembersController;
use Assovia\Core\Csrf;
use Assovia\Members\MemberRepository;
use Assovia\Members\MemberService;

$id = (int) $member['id'];
$base = '/soci/' . $id;
$name = $member['first_name'] . ' ' . $member['last_name'];
$status = (string) $member['status'];
$active = $status === MemberRepository::STATUS_ACTIVE;
$good = MemberRepository::isInGoodStanding($member);
$photo = MembersController::photoUrl($member);
$show = static fn(?string $text): string => $text !== null && $text !== '' ? e($text) : '<span class="muted">—</span>';
$place = static fn(?string $town, ?string $province): ?string => $town !== null ? $town . ($province ? ' (' . $province . ')' : '') : null;

// Azioni possibili nello stato attuale (MemberService::ACTIONS), con l'etichetta del pulsante.
$labels = [
    'approva' => ['Approva', 'btn-primary', ''],
    'respingi' => ['Respingi', 'btn-quiet', 'Perché la richiesta viene respinta?'],
    'rimanda' => ['Rimetti in attesa', 'btn-quiet', ''],
    'sospendi' => ['Sospendi', 'btn-quiet', 'Perché viene sospeso? Non potrà entrare nell\'app.'],
    'riattiva' => ['Riattiva', 'btn-primary', ''],
    'cessa' => ['Non è più socio', 'btn-quiet', 'Perché non è più socio? (es. dimissioni, decesso, mancato rinnovo)'],
];
$actions = [];
foreach (MemberService::ACTIONS as $action => [$from]) {
    if (!in_array($status, $from, true)) continue;
    if (in_array($action, ['approva', 'respingi'], true) && !$canApprove) continue;
    $actions[$action] = $labels[$action];
}
$historyText = static function (array $row) use ($levels): string {
    $statusName = static fn(?string $value): string => MemberRepository::STATUS_LABELS[$value ?? ''] ?? (string) $value;
    return match ($row['action']) {
        'created' => 'Inserito (' . mb_strtolower($statusName($row['to_value'])) . ')',
        'edited' => 'Scheda modificata',
        'self_edit' => 'Il socio ha aggiornato i suoi contatti',
        'transfer' => 'Spostato' . ($row['from_value'] ? ' da ' . $row['from_value'] : ''),
        'status' => $statusName($row['from_value']) . ' → ' . $statusName($row['to_value']),
        'paid' => 'Quota ' . $row['to_value'] . ' pagata',
        'invite' => 'Invito per l\'app mandato a ' . $row['to_value'],
        'temp_password' => 'Creata una password provvisoria',
        'photo' => 'Foto cambiata',
        default => (string) $row['action'],
    };
};
?>
<p class="back"><a href="<?= e(url('/soci')) ?>">← Soci</a></p>
<div class="page-head">
  <h1><?= e($name) ?></h1>
  <?php if ($active) { ?>
    <span class="status <?= $good ? 'status-on' : 'status-warn' ?>"><?= $good ? 'In regola' : 'Non in regola' ?></span>
  <?php } else { ?>
    <span class="status status-<?= e($status) ?>"><?= e(MemberRepository::STATUS_LABELS[$status] ?? $status) ?></span>
  <?php } ?>
  <a class="btn btn-quiet btn-auto push-right" href="<?= e(url($base . '/modifica')) ?>">Modifica scheda</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if ($secret) { ?>
  <section class="card notice-big">
    <?php if ($secret['kind'] === 'password') { ?>
      <h3>Password provvisoria</h3>
      <p>Consegnala al socio (a voce o su un foglio). Si vede <strong>solo adesso</strong>.</p>
      <p class="secret-value"><code><?= e($secret['value']) ?></code></p>
      <p class="hint">Il socio entra con la matricola <strong><?= e((string) $member['member_number']) ?></strong> e questa password; al primo accesso ne sceglie una sua.</p>
    <?php } else { ?>
      <h3>Invito mandato</h3>
      <p>Se l'email non arriva, puoi mandare tu questo link al socio (vale 72 ore, si vede solo adesso):</p>
      <p><code><?= e($secret['value']) ?></code></p>
    <?php } ?>
  </section>
<?php } ?>

<?php if ($status === MemberRepository::STATUS_PENDING && !$canApprove) { ?>
  <p class="notice-soft">In attesa: la richiesta la approva un amministratore.</p>
<?php } ?>
<?php if (!empty($member['status_reason']) && !$active) { ?>
  <p class="notice-soft">Motivo: <?= e($member['status_reason']) ?></p>
<?php } ?>

<div class="member-layout">
  <div class="member-main">
    <section class="card">
      <h3>Iscrizione</h3>
      <dl class="kv">
        <dt>Matricola</dt><dd><?= $show($member['member_number']) ?></dd>
        <dt>Iscritto a</dt><dd><?= e($unitLabel) ?> <a class="link-quiet" href="<?= e(url('/soci' . ($member['unit_id'] !== null ? '?sede=' . (int) $member['unit_id'] : ''))) ?>">vedi gli altri</a></dd>
        <dt>Categoria</dt><dd><?= $show($member['category_name']) ?></dd>
        <dt>Iscritto dal</dt><dd><?= $show($member['joined_year'] !== null ? (string) $member['joined_year'] : null) ?></dd>
        <dt>Ultima quota pagata</dt><dd><?= $member['paid_year'] !== null ? (int) $member['paid_year'] : '<span class="muted">nessuna ancora</span>' ?></dd>
      </dl>
      <?php if ($active) { ?>
        <form method="post" action="<?= e(url($base . '/pagato')) ?>" class="inline-form">
          <?= Csrf::field() ?>
          <?php if ((int) ($member['paid_year'] ?? 0) < $year) { ?>
            <input type="hidden" name="anno" value="<?= $year ?>">
            <button type="submit" class="btn btn-primary btn-auto">Segna pagato <?= $year ?></button>
          <?php } else { ?>
            <label for="anno" class="sr-only">Anno</label>
            <select id="anno" name="anno">
              <?php for ($y = $year + 1; $y >= $year - 5; $y--) { ?><option value="<?= $y ?>"<?= $y === (int) $member['paid_year'] ? ' selected' : '' ?>><?= $y ?></option><?php } ?>
            </select>
            <button type="submit" class="btn btn-quiet btn-auto btn-small">Correggi l'anno pagato</button>
          <?php } ?>
        </form>
      <?php } ?>
    </section>

    <?php if ($actions !== []) { ?>
    <section class="card">
      <h3>Stato</h3>
      <div class="status-actions">
        <?php foreach ($actions as $action => [$label, $class, $question]) { ?>
          <?php if ($question === '') { ?>
            <form method="post" action="<?= e(url($base . '/stato')) ?>">
              <?= Csrf::field() ?>
              <input type="hidden" name="azione" value="<?= e($action) ?>">
              <button type="submit" class="btn <?= $class ?> btn-auto"><?= e($label) ?></button>
            </form>
          <?php } else { ?>
            <details class="reason-box">
              <summary class="btn <?= $class ?> btn-auto"><?= e($label) ?>…</summary>
              <form method="post" action="<?= e(url($base . '/stato')) ?>" class="form">
                <?= Csrf::field() ?>
                <input type="hidden" name="azione" value="<?= e($action) ?>">
                <label for="motivo-<?= e($action) ?>"><?= e($question) ?></label>
                <input id="motivo-<?= e($action) ?>" name="motivo" type="text" maxlength="255" required>
                <button type="submit" class="btn btn-danger btn-auto btn-small">Conferma: <?= e(mb_strtolower($label)) ?></button>
              </form>
            </details>
          <?php } ?>
        <?php } ?>
      </div>
    </section>
    <?php } ?>

    <section class="card">
      <h3>Dati personali</h3>
      <dl class="kv">
        <dt>Sesso</dt><dd><?= $show(['M' => 'Maschio', 'F' => 'Femmina'][$member['gender'] ?? ''] ?? null) ?></dd>
        <dt>Nato il</dt><dd><?= $show($member['birth_date'] !== null ? local_date($member['birth_date'] . ' 12:00:00', 'd/m/Y') : null) ?></dd>
        <dt>Nato a</dt><dd><?= $show($place($member['birth_municipality_name'], $member['birth_province_code']) ?? $member['birth_abroad']) ?></dd>
        <dt>Codice fiscale</dt><dd><?= $show($member['tax_code']) ?></dd>
        <dt>Email</dt><dd><?= $member['email'] ? '<a href="mailto:' . e($member['email']) . '">' . e($member['email']) . '</a>' : '<span class="muted">—</span>' ?></dd>
        <dt>Cellulare</dt><dd><?= $member['mobile'] ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string) $member['mobile'])) . '">' . e($member['mobile']) . '</a>' : '<span class="muted">—</span>' ?></dd>
        <dt>Residenza</dt><dd><?= $show(trim(implode(', ', array_filter([$member['address'], trim(($member['postal_code'] ?? '') . ' ' . ($place($member['municipality_name'], $member['province_code']) ?? ''))]))) ?: null) ?></dd>
        <?php foreach ($fields as $field) { ?>
          <dt><?= e($field['label']) ?></dt><dd><?= $show($values[(int) $field['id']] ?? null) ?></dd>
        <?php } ?>
        <dt>Privacy</dt><dd><?= (int) $member['privacy_consent'] === 1 ? 'Consenso dato' . ($member['privacy_consent_at'] ? ' il ' . e(local_date($member['privacy_consent_at'], 'd/m/Y')) : '') : '<span class="muted">Manca il consenso</span>' ?></dd>
      </dl>
      <?php if (!empty($member['notes'])) { ?>
        <h4>Note interne</h4>
        <p class="pre-line"><?= e($member['notes']) ?></p>
      <?php } ?>
    </section>

    <section class="card">
      <h3>Accesso all'app</h3>
      <?php if (!$active) { ?>
        <p class="muted">L'app è per i soci attivi. <?= !empty($member['user_id']) ? 'Finché non torna attivo non può entrare.' : '' ?></p>
      <?php } else {
          $hasAccess = !empty($member['user_id']);
          $hasPassword = $hasAccess && (int) $member['has_password'] === 1; ?>
        <p>
          <?php if (!$hasAccess) { ?>
            Non ha ancora l'accesso.
          <?php } elseif (!$hasPassword) { ?>
            Invito mandato, non ancora accettato.
          <?php } elseif ((int) $member['must_change_password'] === 1) { ?>
            Ha una password provvisoria: la cambierà al primo accesso.
          <?php } else { ?>
            Entra nell'app<?= $member['last_login_at'] ? ': ultimo accesso il ' . e(local_date($member['last_login_at'])) : ', ma non è ancora entrato' ?>.
          <?php } ?>
        </p>
        <p class="hint">Entra con <?= $member['email'] ? 'l\'email o ' : '' ?>la matricola <strong><?= e((string) $member['member_number']) ?></strong>.</p>
        <div class="action-row">
          <?php if ($member['email'] && !$hasPassword) { ?>
            <form method="post" action="<?= e(url($base . '/invito')) ?>">
              <?= Csrf::field() ?>
              <button type="submit" class="btn btn-primary btn-auto btn-small"><?= $hasAccess ? 'Rimanda l\'invito' : 'Manda l\'invito via email' ?></button>
            </form>
          <?php } ?>
          <form method="post" action="<?= e(url($base . '/password-provvisoria')) ?>"<?= $hasPassword ? ' data-confirm="La password attuale del socio smetterà di funzionare. Continuare?"' : '' ?>>
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-quiet btn-auto btn-small">Crea una password provvisoria</button>
          </form>
        </div>
        <p class="hint">La password provvisoria serve a chi non ha l'email: la vedi una volta e la consegni tu. Chi ha l'email, se la dimentica, la recupera da solo.</p>
      <?php } ?>
    </section>

    <?php if ($events !== null) { ?>
    <section class="card">
      <h3>Eventi</h3>
      <?php if ($events === []) { ?>
        <p class="muted">Non partecipa a nessun evento.</p>
      <?php } else { ?>
        <ul class="timeline member-events">
          <?php foreach ($events as $event) { ?>
            <li>
              <span class="muted"><?= e(local_date($event['starts_at'], 'd/m/Y')) ?></span>
              <a href="<?= e(url('/eventi/' . (int) $event['id'])) ?>"><?= e($event['title']) ?></a>
              <?php if ($event['cancelled_at'] !== null) { ?><span class="tag tag-danger">Annullato</span>
              <?php } elseif ((int) $event['is_over'] === 1) { ?><span class="tag">Passato</span>
              <?php } else { ?><span class="tag tag-ok">Partecipa</span><?php } ?>
            </li>
          <?php } ?>
        </ul>
        <p class="hint">Gli eventi a cui ha detto "Partecipa" dall'app.</p>
      <?php } ?>
    </section>
    <?php } ?>

    <section class="card">
      <h3>Storico</h3>
      <?php if ($history === []) { ?>
        <p class="muted">Nessun movimento.</p>
      <?php } else { ?>
        <ul class="timeline">
          <?php foreach ($history as $row) { ?>
            <li>
              <span class="muted"><?= e(local_date($row['created_at'])) ?></span>
              <?= e($historyText($row)) ?><?= $row['reason'] ? ' — ' . e($row['reason']) : '' ?>
              <?php if ($row['by_user_name']) { ?><span class="muted">· <?= e($row['by_user_name']) ?></span><?php } ?>
            </li>
          <?php } ?>
        </ul>
      <?php } ?>
    </section>

    <?php if ($isAdmin) { ?>
    <section class="card danger-zone">
      <h3>Elimina definitivamente</h3>
      <p>Cancella la scheda, la foto e l'accesso all'app. Non si torna indietro. Se il socio è solo uscito, usa "Non è più socio": resta nello storico.</p>
      <form method="post" action="<?= e(url($base . '/elimina')) ?>" data-prompt="Per eliminare <?= e($name) ?> scrivi ELIMINA" data-prompt-word="ELIMINA">
        <?= Csrf::field() ?>
        <input type="hidden" name="conferma" value="">
        <button type="submit" class="btn btn-danger btn-auto btn-small">Elimina il socio</button>
      </form>
    </section>
    <?php } ?>
  </div>

  <aside class="member-side">
    <section class="card">
      <h3>Tessera</h3>
      <?php $template = (string) ($user['card_template'] ?? 'classic'); $sample = $cardSample; $faces = 'front';
      require __DIR__ . '/../partials/tessera.php'; ?>
      <?php if ($member['member_number'] === null) { ?><p class="hint">La matricola arriva quando il socio è approvato.</p><?php } ?>
    </section>
    <section class="card">
      <h3>Foto</h3>
      <?php if ($photo !== '') { ?>
        <img class="member-photo" src="<?= e($photo) ?>" alt="Foto di <?= e($name) ?>" width="150" height="200">
      <?php } else { ?>
        <p class="muted">Nessuna foto.</p>
      <?php } ?>
      <form method="post" action="<?= e(url($base . '/foto')) ?>" enctype="multipart/form-data" class="form" data-busy="Carico…">
        <?= Csrf::field() ?>
        <label for="foto"><?= $photo !== '' ? 'Cambia foto' : 'Carica una foto' ?></label>
        <p class="hint">JPG o PNG. La ritagliamo noi in formato tessera.</p>
        <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" required>
        <button type="submit" class="btn btn-quiet btn-auto btn-small">Salva la foto</button>
      </form>
    </section>
  </aside>
</div>
