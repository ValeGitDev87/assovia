<?php
/** Super admin: nuova associazione con il suo titolare. Variabili: $input, $error. */
/** @var array $input */
/** @var string $error */

use Assovia\Core\Csrf;
?>
<p class="back"><a href="<?= e(url('/admin/associazioni')) ?>">← Associazioni</a></p>
<div class="page-head">
  <h1>Nuova associazione</h1>
</div>

<p class="lead">Il titolare è chi sottoscrive l'abbonamento. Al primo accesso troverà la procedura guidata per configurare l'associazione.</p>

<?php if ($error !== '') { ?>
  <p class="alert" role="alert"><?= e($error) ?></p>
<?php } ?>

<form class="form card" method="post" action="<?= e(url('/admin/associazioni/nuova')) ?>">
  <?= Csrf::field() ?>
  <label for="name">Nome dell'associazione</label>
  <input id="name" name="name" type="text" maxlength="150" value="<?= e($input['name']) ?>" required autofocus>

  <label for="owner_name">Titolare: nome e cognome</label>
  <input id="owner_name" name="owner_name" type="text" maxlength="150" value="<?= e($input['owner_name']) ?>" required>

  <label for="owner_email">Titolare: email</label>
  <p class="hint">Serve per entrare e per ricevere le comunicazioni.</p>
  <input id="owner_email" name="owner_email" type="email" maxlength="190" value="<?= e($input['owner_email']) ?>" required>

  <label class="check-line"><input type="checkbox" name="is_demo" value="1"<?= $input['is_demo'] === '1' ? ' checked' : '' ?>> È una demo (parte con i dati di prova)</label>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary btn-auto">Crea l'associazione</button>
  </div>
</form>
