<?php
/**
 * Tessera del socio, fronte e retro, in uno dei 3 modelli (R11, doc 04 §1).
 * Variabili: $template (classic|modern|essential), $brand (Brand), $sample (name, number, unit, category, year,
 * e facoltativi photo = indirizzo della foto, overdue = non in regola),
 * $faces ('both' | 'front').
 */
/** @var string $template */
/** @var \Assovia\Tenant\Brand $brand */
/** @var array $sample */

$faces ??= 'both';
$words = preg_split('/\s+/u', trim($brand->name)) ?: [];
$initials = mb_strtoupper(implode('', array_map(static fn(string $word) => mb_substr($word, 0, 1), array_slice(array_filter($words, static fn(string $word) => mb_strlen($word) > 2), 0, 3))));
$logo = static function () use ($brand, $initials): string {
    $img = '<img class="t-logo-img" src="' . e($brand->logoUrl) . '" alt=""' . ($brand->logoUrl === '' ? ' hidden' : '') . '>';
    $text = '<span class="t-initials"' . ($brand->logoUrl !== '' ? ' hidden' : '') . '>' . e($initials !== '' ? $initials : 'A') . '</span>';
    return '<span class="t-logo">' . $img . $text . '</span>';
};
?>
<div class="tessera tessera-<?= e($template) ?>" data-tessera>
  <div class="tessera-face tessera-front" aria-label="Fronte della tessera"><div class="t-inner">
    <div class="t-band">
      <?= $logo() ?>
      <span class="t-org" data-preview-name><?= e($brand->name) ?></span>
    </div>
    <div class="t-mark" aria-hidden="true"><?= $logo() ?></div>
    <div class="t-body">
      <div class="t-data">
        <span class="t-label">Socio</span>
        <strong class="t-name"><?= e($sample['name']) ?></strong>
        <span class="t-label">Matricola</span>
        <strong class="t-number"><?= e($sample['number']) ?></strong>
        <span class="t-meta"><?= e($sample['unit']) ?> · <?= e($sample['category']) ?></span>
      </div>
      <?php if (!empty($sample['photo'])) { ?>
        <img class="t-photo t-photo-img" src="<?= e($sample['photo']) ?>" alt="">
      <?php } else { ?>
        <div class="t-photo" aria-hidden="true"><span></span></div>
      <?php } ?>
    </div>
    <div class="t-valid"><?= (int) $sample['year'] > 0 ? 'Valida per l\'anno ' . (int) $sample['year'] : 'Quota non ancora registrata' ?></div>
    <?php if (!empty($sample['overdue'])) { ?><div class="t-overdue">Rinnovo da fare</div><?php } ?>
  </div></div>
  <?php if ($faces === 'both') { ?>
  <div class="tessera-face tessera-back" aria-label="Retro della tessera"><div class="t-inner">
    <div class="t-back-head">
      <?= $logo() ?>
      <span class="t-org" data-preview-name><?= e($brand->name) ?></span>
    </div>
    <p class="t-motto">Qui il testo dell'associazione: motto, contatti, sito.</p>
    <div class="t-back-foot">
      <span class="t-stamp"><small>Anno</small><?= (int) $sample['year'] > 0 ? (int) $sample['year'] : '—' ?></span>
      <span class="t-sign">Il Presidente</span>
    </div>
  </div></div>
  <?php } ?>
</div>
