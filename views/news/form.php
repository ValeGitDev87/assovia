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

use Assovia\Core\Csrf;

$isNew = $post === null;
$value = static fn(string $key): string => e((string) ($input[$key] ?? ''));
$back = $isNew ? '/news' : '/news/' . (int) $post['id'];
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

  <?php $pronoun = 'la'; $ending = 'a'; $whenTitle = 'Quando'; require __DIR__ . '/../partials/audience-fields.php'; require __DIR__ . '/../partials/when-fields.php'; ?>

  <div class="form-actions">
    <button type="submit" class="btn btn-primary btn-auto">Salva</button>
    <a class="btn btn-quiet btn-auto" href="<?= e(url($back)) ?>">Annulla</a>
  </div>
</form>
