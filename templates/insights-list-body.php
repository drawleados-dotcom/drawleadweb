<?php
/**
 * The /insights list. Same components as the blog list (assets/home10.css and
 * blog-modern.css); what is new here is in assets/insights.css.
 *
 * @var array  $inList       ['rows', 'total', 'page', 'pages'] (includes/insights-routes.php)
 * @var array  $inCategories @var string $inCategory @var string $inQuery
 * @var Closure $inLink      this list's address with something changed
 */
$activePage = 'insights';
include __DIR__ . '/partials/nav.php';
$inFiltered = $inQuery !== '' || $inCategory !== '';
?>
<link rel="stylesheet" href="<?= asset_url('/assets/home10.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/blog-modern.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/insights.css') ?>">
<script>document.documentElement.classList.add('js')</script>
<div class="h10 blog-page insights-page">
<main>
<section class="journal-hero in-hero" id="top">
  <div class="wrap">
    <div class="journal-hero__copy">
      <span class="pill pill--mint"><span class="pill__dot" aria-hidden="true"></span>Drawlead Insights</span>
      <h1 class="h1x">Guides to read, <span class="grn">pages to try</span>.</h1>
      <p class="lede">Practical articles, and the live sample product pages from our Instagram reels.</p>
    </div>
    <form class="in-search" action="/insights" method="get" role="search">
      <?php if ($inCategory !== ''): ?><input type="hidden" name="category" value="<?= h($inCategory) ?>"><?php endif; ?>
      <label class="in-sr" for="in-q">Search insights</label>
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
      <input type="search" id="in-q" name="q" value="<?= h($inQuery) ?>" maxlength="80" placeholder="Search insights">
      <button type="submit">Search</button>
    </form>
  </div>
</section>

<section class="journal-content in-list" id="list">
  <div class="wrap">
    <?php if ($inCategories): ?>
    <nav class="journal-tabs" aria-label="Filter by category">
      <a class="journal-tab" href="<?= h($inLink(['category' => ''])) ?>"<?= $inCategory === '' ? ' aria-current="true"' : '' ?>>All</a>
      <?php foreach ($inCategories as $c): ?>
      <a class="journal-tab" href="<?= h($inLink(['category' => $c])) ?>"<?= $inCategory === $c ? ' aria-current="true"' : '' ?>><?= h($c) ?></a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <h2 class="<?= $inQuery !== '' ? 'in-results' : 'in-sr' ?>"><?= $inQuery !== '' ? (int) $inList['total'] . ' ' . ($inList['total'] === 1 ? 'result' : 'results') . ' for “' . h($inQuery) . '”' : 'All insights' ?></h2>

    <?php if (!$inList['rows']): ?>
    <div class="journal-empty"><span class="journal-empty__icon" aria-hidden="true">✳</span>
      <?php if ($inFiltered): ?><h3>Nothing matches that.</h3><p>Try another word, or <a href="/insights">see all insights</a>.</p>
      <?php else: ?><h3>The first insights are on the way.</h3><p>Until then, have a look at <a href="/blog">our blog</a>.</p><?php endif; ?>
    </div>
    <?php else: ?>
    <div class="journal-grid">
      <?php $inFirstScreen = true; foreach ($inList['rows'] as $i => $inCard) include __DIR__ . '/partials/insight-card.php'; ?>
    </div>
    <?php endif; ?>

    <?php if ($inList['pages'] > 1): ?>
    <nav class="in-pages" aria-label="Pages">
      <?php if ($inList['page'] > 1): ?><a href="<?= h($inLink(['page' => $inList['page'] - 1])) ?>" rel="prev">← Newer</a><?php endif; ?>
      <?php for ($p = 1; $p <= $inList['pages']; $p++):
        if ($p > 1 && $p < $inList['pages'] && abs($p - $inList['page']) > 1) {
            if ($p === 2 || $p === $inList['pages'] - 1) echo '<span aria-hidden="true">…</span>';
            continue;
        } ?>
      <a href="<?= h($inLink(['page' => $p])) ?>"<?= $p === $inList['page'] ? ' aria-current="page"' : '' ?>><span class="in-sr">Page </span><?= $p ?></a>
      <?php endfor; ?>
      <?php if ($inList['page'] < $inList['pages']): ?><a href="<?= h($inLink(['page' => $inList['page'] + 1])) ?>" rel="next">Older →</a><?php endif; ?>
    </nav>
    <?php endif; ?>
  </div>
</section>
</main>
<?php $hideSiteFaq = true;
include __DIR__ . '/partials/modern-footer.php'; ?>
</div>
<script src="<?= asset_url('/assets/home10.js') ?>" defer></script>
