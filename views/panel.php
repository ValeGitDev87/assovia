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

<?php if (Auth::isAdmin($user)) { ?>
  <section class="card">
    <h2>Prossimamente qui</h2>
    <p>La configurazione è fatta. Nei prossimi rilasci arrivano in questo pannello i soci, i responsabili, la tessera, le news e gli eventi<?= !empty($user['is_demo']) ? ', con i dati di prova e il percorso guidato della demo' : '' ?>.</p>
    <p class="next-links">
      <a class="btn btn-quiet btn-auto" href="<?= e(url('/configurazione/associazione')) ?>">Associazione e tessera</a>
      <a class="btn btn-quiet btn-auto" href="<?= e(url('/configurazione/unita')) ?>">Unità</a>
    </p>
  </section>
<?php } ?>

<section class="card">
  <h2><?= e((string) $user['tenant_name']) ?></h2>
  <p class="muted">
    <?= Auth::isOwner($user) ? 'Sei il titolare dell\'abbonamento.' : (Auth::isAdmin($user) ? 'Sei amministratore.' : 'Sei responsabile.') ?>
  </p>
</section>
