<?php
/** App del socio: le news che lo riguardano, dalla più recente. */
/** @var array $posts */
/** @var bool $more */
/** @var int $page */
/** @var array $levels */

use Assovia\Controllers\NewsController;
?>
<h1 class="app-title">News</h1>
<?php if ($posts === []) { ?>
  <section class="card empty">
    <h2>Ancora nessuna news</h2>
    <p>Qui troverai le notizie della tua associazione e della tua sede.</p>
  </section>
<?php } ?>
<div class="news-list">
<?php foreach ($posts as $post) {
    $image = NewsController::imageUrl($post);
    $label = $post['target_type'] === 'all' ? 'Associazione' : NewsController::audienceLabel($post, $levels);
    $excerpt = mb_substr((string) preg_replace('/\s+/u', ' ', $post['body']), 0, 160); ?>
  <a class="card news-card" href="<?= e(url('/app/news/' . (int) $post['id'])) ?>">
    <?php if ($image !== '') { ?><img class="news-card-image" src="<?= e($image) ?>" alt="" loading="lazy"><?php } ?>
    <span class="news-meta"><span class="tag tag-soft"><?= e($label) ?></span> <?= e(local_date($post['publish_at'], 'd/m/Y')) ?></span>
    <strong class="news-card-title"><?= e($post['title']) ?></strong>
    <span class="news-card-text"><?= e($excerpt) ?><?= mb_strlen($post['body']) > 160 ? '…' : '' ?></span>
  </a>
<?php } ?>
</div>
<?php if ($page > 1 || $more) { ?>
  <nav class="pager" aria-label="Pagine">
    <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e(url('/app/news' . ($page > 2 ? '?pagina=' . ($page - 1) : ''))) ?>">← Più recenti</a><?php } ?>
    <?php if ($more) { ?><a class="btn btn-quiet btn-small" href="<?= e(url('/app/news?pagina=' . ($page + 1))) ?>">Meno recenti →</a><?php } ?>
  </nav>
<?php } ?>
