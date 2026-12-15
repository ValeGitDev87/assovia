<?php
/** Una news vista da chi gestisce: come la vedono i soci, a chi arriva, azioni. */
/** @var array $post */
/** @var string $state */
/** @var string $audience */
/** @var int $recipients */
/** @var array $levels */
/** @var array|null $flash */

use Assovia\Controllers\NewsController;
use Assovia\Core\Csrf;

$base = '/news/' . (int) $post['id'];
$image = NewsController::imageUrl($post);
$stateLabel = ['pubblicate' => 'Pubblicata', 'programmate' => 'Programmata', 'bozze' => 'Bozza'][$state];
?>
<p class="back"><a href="<?= e(url('/news?vista=' . $state)) ?>">← News</a></p>
<div class="page-head">
  <h1><?= e($post['title']) ?></h1>
  <span class="status <?= $state === 'pubblicate' ? 'status-on' : ($state === 'programmate' ? 'status-warn' : 'status-off') ?>"><?= e($stateLabel) ?></span>
  <a class="btn btn-quiet btn-auto push-right" href="<?= e(url($base . '/modifica')) ?>">Modifica</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="member-layout">
  <div class="member-main">
    <section class="card">
      <h3>Come la vedono i soci</h3>
      <article class="news-article">
        <?php if ($image !== '') { ?><img class="news-image" src="<?= e($image) ?>" alt=""><?php } ?>
        <p class="news-meta"><span class="tag tag-soft"><?= e($post['target_type'] === 'all' ? 'Associazione' : NewsController::audienceLabel($post, $levels)) ?></span> <?= e(local_date($post['publish_at'] ?? $post['updated_at'], 'd/m/Y')) ?></p>
        <h2><?= e($post['title']) ?></h2>
        <div class="news-body"><?= text_html((string) $post['body']) ?></div>
        <?php if ($post['link_url']) { ?><p><a class="btn btn-quiet btn-auto" href="<?= e($post['link_url']) ?>" target="_blank" rel="noopener noreferrer">Apri il link</a></p><?php } ?>
      </article>
    </section>
  </div>
  <aside class="member-side">
    <section class="card">
      <h3>A chi arriva</h3>
      <p><strong><?= e($audience) ?></strong></p>
      <p class="hint">La vedono <?= $recipients === 1 ? '1 socio attivo' : number_it($recipients) . ' soci attivi' ?>, oggi. Chi entra dopo nello stesso gruppo la vede anche lui.</p>
      <dl class="kv">
        <dt>Stato</dt><dd><?= e($stateLabel) ?></dd>
        <?php if ($state !== 'bozze') { ?><dt><?= $state === 'programmate' ? 'Esce il' : 'Uscita il' ?></dt><dd><?= e(local_date($post['publish_at'])) ?></dd><?php } ?>
        <dt>Scritta da</dt><dd><?= e($post['author_name']) ?></dd>
      </dl>
      <div class="action-row">
        <?php if ($state !== 'pubblicate') { ?>
          <form method="post" action="<?= e(url($base . '/pubblica')) ?>" data-confirm="Pubblicarla adesso? I destinatari la vedranno subito.">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-primary btn-auto btn-small">Pubblica adesso</button>
          </form>
        <?php } ?>
        <?php if ($state !== 'bozze') { ?>
          <form method="post" action="<?= e(url($base . '/ritira')) ?>" data-confirm="Toglierla ai soci e rimetterla tra le bozze?">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn-quiet btn-auto btn-small">Ritira</button>
          </form>
        <?php } ?>
        <form method="post" action="<?= e(url($base . '/elimina')) ?>" data-confirm="Eliminare questa news? Non si torna indietro.">
          <?= Csrf::field() ?>
          <button type="submit" class="btn btn-danger btn-auto btn-small">Elimina</button>
        </form>
      </div>
    </section>
  </aside>
</div>
