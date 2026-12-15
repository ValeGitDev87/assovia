<?php
/** Super admin: scheda di un'associazione e dei suoi amministratori. Variabili: $tenant, $admins, $secret, $flash. */
/** @var array $tenant */
/** @var array $admins */
/** @var array|null $secret */
/** @var array|null $flash */

use Assovia\Controllers\Admin\TenantsController;
use Assovia\Core\Csrf;

$base = '/admin/associazioni/' . (int) $tenant['id'];
$active = $tenant['status'] === 'active';
$loginUrl = \Assovia\Core\Config::absoluteUrl('/a/' . $tenant['slug']);
?>
<p class="back"><a href="<?= e(url('/admin/associazioni')) ?>">← Associazioni</a></p>
<div class="page-head">
  <h1><?= e($tenant['name']) ?></h1>
  <?php if (!empty($tenant['is_demo'])) { ?><span class="tag tag-soft">Demo</span><?php } ?>
  <span class="status <?= $active ? 'status-on' : 'status-off' ?>"><?= $active ? 'Attiva' : 'Disattivata' ?></span>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if ($secret) { ?>
  <section class="card notice-big">
    <h2>Associazione creata</h2>
    <p>Consegna questi dati al titolare. <strong>La password non verrà più mostrata.</strong></p>
    <dl class="kv">
      <dt>Indirizzo di accesso</dt><dd><code><?= e(\Assovia\Core\Config::absoluteUrl('/a/' . $secret['slug'])) ?></code></dd>
      <dt>Email</dt><dd><code><?= e($secret['email']) ?></code></dd>
      <dt>Password</dt><dd><code><?= e($secret['password']) ?></code></dd>
    </dl>
  </section>
<?php } ?>

<section class="card">
  <dl class="kv">
    <dt>Indirizzo di accesso</dt><dd><code><?= e($loginUrl) ?></code></dd>
    <dt>Creata il</dt><dd><?= e(local_date($tenant['created_at'])) ?></dd>
    <dt>Configurazione iniziale</dt><dd><?= $tenant['setup_completed_at'] ? 'Completata il ' . e(local_date($tenant['setup_completed_at'])) : 'Da completare (passo ' . (int) $tenant['setup_step'] . ')' ?></dd>
  </dl>
</section>

<section class="card">
  <div class="card-head"><h3>Amministratori</h3><span class="muted"><?= count($admins) ?> di 3</span></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Nome</th><th>Email</th><th>Ruolo</th><th>Ultimo accesso</th><th>Stato</th><th><span class="sr-only">Azioni</span></th></tr></thead>
      <tbody>
      <?php foreach ($admins as $admin) {
          $on = $admin['status'] === 'active';
          $action = $base . '/amministratori/' . (int) $admin['id']; ?>
        <tr>
          <td><strong><?= e($admin['full_name']) ?></strong></td>
          <td><?= e((string) $admin['email']) ?></td>
          <td><?= (int) $admin['is_owner'] === 1 ? '<span class="tag">Titolare</span>' : 'Amministratore' ?></td>
          <td><?= e(local_date($admin['last_login_at']) ?: ((int) $admin['has_password'] === 1 ? 'Mai' : 'Invito non ancora accettato')) ?></td>
          <td><span class="status <?= $on ? 'status-on' : 'status-off' ?>"><?= $on ? 'Attivo' : 'Disattivato' ?></span></td>
          <td class="actions">
            <div class="action-row">
              <?php if ($on && (int) $admin['has_password'] === 1) { ?>
              <form method="post" action="<?= e(url($action . '/password')) ?>" data-confirm="Mandare a <?= e($admin['full_name']) ?> un'email con il link per una nuova password?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet">Nuova password</button>
              </form>
              <?php } ?>
          <?php if ((int) $admin['is_owner'] === 1) { ?>
              <span class="muted">Per fermare il titolare disattiva l'associazione</span>
          <?php } else { ?>
              <form method="post" action="<?= e(url($action . ($on ? '/disattiva' : '/riattiva'))) ?>"<?= $on ? ' data-confirm="Disattivare ' . e($admin['full_name']) . '? Non potrà più entrare; i soci continuano ad accedere."' : '' ?>>
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-quiet"><?= $on ? 'Disattiva' : 'Riattiva' ?></button>
              </form>
              <form method="post" action="<?= e(url($action . '/elimina')) ?>" data-confirm="Eliminare <?= e($admin['full_name']) ?>?">
                <?= Csrf::field() ?>
                <button type="submit" class="btn btn-small btn-danger">Elimina</button>
              </form>
          <?php } ?>
            </div>
          </td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
</section>

<?php if ($tenant['setup_completed_at']) { $unlocked = (int) $tenant['structure_unlocked'] === 1; ?>
<section class="card">
  <h3>Struttura (livelli)</h3>
  <?php if ($unlocked) { ?>
    <p><strong>Riaperta</strong>: l'associazione può cambiare i livelli una volta, da "Come è organizzata". Dopo il salvataggio si richiude da sola.</p>
  <?php } else { ?>
    <p>Bloccata, come sempre dopo la configurazione. Se l'associazione chiede di cambiarla, riaprila qui: potrà salvarla una volta.</p>
  <?php } ?>
  <form method="post" action="<?= e(url($base . '/struttura')) ?>"<?= $unlocked ? '' : ' data-confirm="Riaprire la modifica della struttura per ' . e($tenant['name']) . '?"' ?>>
    <?= Csrf::field() ?>
    <input type="hidden" name="azione" value="<?= $unlocked ? 'blocca' : 'sblocca' ?>">
    <button type="submit" class="btn btn-quiet btn-auto"><?= $unlocked ? 'Blocca di nuovo' : 'Riapri la modifica della struttura' ?></button>
  </form>
</section>
<?php } ?>

<section class="card">
  <h3>Stato dell'associazione</h3>
  <?php if ($active) { ?>
    <p>Disattivando l'associazione (o il suo titolare) <strong>non entra più nessuno: amministratori, responsabili e soci</strong>. I dati restano e si può riattivare.</p>
    <form method="post" action="<?= e(url($base . '/disattiva')) ?>" data-confirm="Disattivare <?= e($tenant['name']) ?>? Nessuno potrà più entrare, soci compresi.">
      <?= Csrf::field() ?>
      <button type="submit" class="btn btn-quiet btn-auto">Disattiva l'associazione</button>
    </form>
  <?php } else { ?>
    <p>L'associazione è disattivata: nessuno può entrare.</p>
    <form method="post" action="<?= e(url($base . '/riattiva')) ?>">
      <?= Csrf::field() ?>
      <button type="submit" class="btn btn-primary btn-auto">Riattiva l'associazione</button>
    </form>
  <?php } ?>

  <h3>Elimina per sempre</h3>
  <p>Si cancellano l'associazione e tutti i suoi dati. Non si può tornare indietro.</p>
  <form class="form" method="post" action="<?= e(url($base . '/elimina')) ?>">
    <?= Csrf::field() ?>
    <label for="conferma">Per confermare scrivi <?= TenantsController::DELETE_WORD ?></label>
    <input id="conferma" name="conferma" type="text" autocomplete="off" required>
    <div class="form-actions"><button type="submit" class="btn btn-danger btn-auto">Elimina l'associazione</button></div>
  </form>
</section>
