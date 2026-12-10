<?php
/** Pannello di gestione (amministratori e responsabili). Variabili: $user, $flash. */
/** @var array $user */
/** @var array|null $flash */

use Assovia\Core\Auth;
?>
<div class="page-head">
  <h1>Ciao <?= e(explode(' ', (string) $user['full_name'])[0]) ?></h1>
  <?php if (!empty($user['is_demo'])) { ?><span class="tag tag-soft">Demo</span><?php } ?>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if (Auth::isAdmin($user) && empty($user['setup_completed_at'])) { ?>
  <section class="card first-step">
    <h2>Configura la tua associazione</h2>
    <p>Qui troverai la procedura guidata: logo e grafica della tessera, come è organizzata l'associazione, i soci.</p>
    <p class="muted">In arrivo nel prossimo rilascio.</p>
  </section>
<?php } ?>

<section class="card">
  <h2><?= e((string) $user['tenant_name']) ?></h2>
  <p class="muted">
    <?= Auth::isOwner($user) ? 'Sei il titolare dell\'abbonamento.' : (Auth::isAdmin($user) ? 'Sei amministratore.' : 'Sei responsabile.') ?>
  </p>
</section>
