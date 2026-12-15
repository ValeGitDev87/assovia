<?php
/** News per chi gestisce: Pubblicate, Programmate, Bozze. */
/** @var array $rows */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var array<string,int> $counts */
/** @var string $view */
/** @var array $levels */
/** @var array|null $flash */

use Assovia\Controllers\NewsController;
use Assovia\News\PostRepository;

$link = static fn(string $view, int $page = 1): string => url('/news') . '?vista=' . rawurlencode($view) . ($page > 1 ? '&pagina=' . $page : '');
?>
<div class="page-head">
  <h1>News</h1>
  <a class="btn btn-primary btn-auto push-right" href="<?= e(url('/news/nuova')) ?>">+ Scrivi una news</a>
</div>

<?php if ($flash) { ?>
  <p class="<?= $flash['kind'] === 'error' ? 'alert' : 'notice' ?>" role="status"><?= e($flash['message']) ?></p>
<?php } ?>

<div class="toolbar">
  <nav class="seg-control" aria-label="Quali news">
    <?php foreach (PostRepository::VIEWS as $key => $label) { ?>
      <a href="<?= e($link($key)) ?>"<?= $key === $view ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="seg-count"><?= number_it($counts[$key]) ?></span></a>
    <?php } ?>
  </nav>
</div>

<?php if ($rows === []) { ?>
  <section class="empty">
    <h2><?= ['pubblicate' => 'Ancora nessuna news pubblicata', 'programmate' => 'Nessuna news programmata', 'bozze' => 'Nessuna bozza'][$view] ?></h2>
    <p><?= $view === 'pubblicate' ? 'Scrivi la prima con "+ Scrivi una news": puoi mandarla a tutti o solo a una sede.' : '' ?></p>
  </section>
<?php } else { ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Titolo</th><th>A chi</th><th><?= $view === 'bozze' ? 'Modificata il' : ($view === 'programmate' ? 'Esce il' : 'Uscita il') ?></th><th>Scritta da</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $row) { ?>
        <tr>
          <td><a href="<?= e(url('/news/' . (int) $row['id'])) ?>"><strong><?= e($row['title']) ?></strong></a><?= $row['image_path'] ? ' <span class="tag tag-soft">Foto</span>' : '' ?></td>
          <td><?= e(NewsController::audienceLabel($row, $levels)) ?></td>
          <td><?= e(local_date($view === 'bozze' ? $row['updated_at'] : $row['publish_at'])) ?></td>
          <td><?= e($row['author_name']) ?></td>
        </tr>
      <?php } ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1) { ?>
    <nav class="pager" aria-label="Pagine">
      <?php if ($page > 1) { ?><a class="btn btn-quiet btn-small" href="<?= e($link($view, $page - 1)) ?>">← Indietro</a><?php } ?>
      <span class="muted">Pagina <?= $page ?> di <?= $pages ?> · <?= number_it($total) ?> news</span>
      <?php if ($page < $pages) { ?><a class="btn btn-quiet btn-small" href="<?= e($link($view, $page + 1)) ?>">Avanti →</a><?php } ?>
    </nav>
  <?php } ?>
<?php } ?>
