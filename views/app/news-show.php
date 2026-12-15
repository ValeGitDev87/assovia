<?php
/** App del socio: una news. */
/** @var array $post */
/** @var array $levels */

use Assovia\Controllers\NewsController;

$image = NewsController::imageUrl($post);
$label = $post['target_type'] === 'all' ? 'Associazione' : NewsController::audienceLabel($post, $levels);
?>
<p class="back"><a href="<?= e(url('/app/news')) ?>">← News</a></p>
<article class="card news-article">
  <?php if ($image !== '') { ?><img class="news-image" src="<?= e($image) ?>" alt=""><?php } ?>
  <p class="news-meta"><span class="tag tag-soft"><?= e($label) ?></span> <?= e(local_date($post['publish_at'], 'd/m/Y')) ?></p>
  <h1><?= e($post['title']) ?></h1>
  <div class="news-body"><?= text_html((string) $post['body']) ?></div>
  <?php if ($post['link_url']) { ?><p><a class="btn btn-primary" href="<?= e($post['link_url']) ?>" target="_blank" rel="noopener noreferrer">Apri il link</a></p><?php } ?>
</article>
