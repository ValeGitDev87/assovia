<?php
/** Super admin: elenco delle associazioni. Mai i soci: solo il loro numero (R21). Variabili: $tenants, $flash. */
/** @var array $tenants */
/** @var array|null $flash */
?>
<div class="page-head">
  <h1>Associazioni</h1>
  <span class="count"><?= count($tenants) ?></span>
  <a class="btn btn-primary btn-auto push-right" href="<?= e(url('/admin/associazioni/nuova')) ?>">Nuova associazione</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<?php if ($tenants === []) { ?>
  <section class="empty">
    <h2>Nessuna associazione</h2>
    <p>Crea la prima associazione: riceverai la password del titolare da consegnargli.</p>
    <a class="btn btn-primary btn-auto" href="<?= e(url('/admin/associazioni/nuova')) ?>">Nuova associazione</a>
  </section>
<?php } else { ?>
<div class="table-wrap">
  <table class="table" data-autofilter>
    <thead>
      <tr>
        <th>Associazione</th>
        <th>Titolare</th>
        <th>Amministratori</th>
        <th>Responsabili</th>
        <th>Soci</th>
        <th>Configurazione</th>
        <th>Creata il</th>
        <th>Ultimo accesso</th>
        <th>Stato</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($tenants as $tenant) {
        $active = $tenant['status'] === 'active'; ?>
      <tr>
        <td>
          <a href="<?= e(url('/admin/associazioni/' . (int) $tenant['id'])) ?>"><strong><?= e($tenant['name']) ?></strong></a>
          <?php if (!empty($tenant['is_demo'])) { ?><span class="tag tag-soft">Demo</span><?php } ?>
        </td>
        <td><?= e((string) $tenant['owner_name']) ?><br><span class="muted"><?= e((string) $tenant['owner_email']) ?></span></td>
        <td><?= (int) $tenant['admins_count'] ?></td>
        <td><?= (int) $tenant['managers_count'] ?></td>
        <td><?= number_it((int) $tenant['members_count']) ?></td>
        <td><?= $tenant['setup_completed_at'] ? 'Completata' : '<span class="tag tag-soft">Da completare</span>' ?></td>
        <td><?= e(local_date($tenant['created_at'], 'd/m/Y')) ?></td>
        <td><?= e(local_date($tenant['last_login_at']) ?: 'Mai') ?></td>
        <td><span class="status <?= $active ? 'status-on' : 'status-off' ?>"><?= $active ? 'Attiva' : 'Disattivata' ?></span></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
</div>
<?php } ?>
