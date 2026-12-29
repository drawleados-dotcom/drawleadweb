<?php
/**
 * One insight (/insights/{slug}, and its private preview). Looks like a blog
 * post (assets/blog-modern.css, .jp-*). A demo shows its summary, cover, short
 * text and a button to the uploaded page.
 *
 * @var array  $inRow     @var array $inMore  up to three others
 * @var string $inBase    this page's path     @var bool $inPreview
 */
$activePage = 'insights';
include __DIR__ . '/partials/nav.php';
$inIsDemo = $inRow['type'] === 'demo';
[$inBody, $inToc, $inMinutes] = insight_render_body((string) $inRow['body_html']);
$inCover = insight_cover_tag($pdo, $inRow, '(max-width:1020px) 92vw, 980px', true);
$inArrow = '<svg class="ic h10-btn__arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
$inDemoBtn = $inIsDemo && $inRow['file_upload_id'] !== null
    ? '<a class="h10-btn h10-btn--dark in-demo-btn" href="' . h($inBase) . '/demo" target="_blank" rel="noopener" lang="en"><span>View the live page</span>' . $inArrow . '</a>' : '';
$inCta = get_site_sidebar($pdo);
$inTags = insight_tags($inRow);
?>
<link rel="stylesheet" href="<?= asset_url('/assets/home10.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/blog-modern.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/insights.css') ?>">
<script>document.documentElement.classList.add('js')</script>
<div class="h10 blog-page insights-page">
<?php if ($inPreview): ?><div class="in-preview" role="status">Private preview (<?= h($inRow['status']) ?>). This link works for 24 hours.</div><?php endif; ?>
<div class="progress" aria-hidden="true"><i></i></div><main>
<section class="journal-post-hero" id="top">
  <div class="wrap journal-post-hero__in">
    <nav class="in-crumbs" aria-label="Breadcrumb"><a href="/">Home</a><span aria-hidden="true">/</span><a href="/insights">Insights</a><?php if ($inRow['category'] !== ''): ?><span aria-hidden="true">/</span><a href="/insights?<?= h(http_build_query(['category' => $inRow['category']])) ?>"><?= h($inRow['category']) ?></a><?php endif; ?></nav>
    <h1><?= h($inRow['title']) ?></h1>
    <?php if ($inRow['summary'] !== ''): ?><p class="in-summary"><?= h($inRow['summary']) ?></p><?php endif; ?>
    <div class="journal-post-meta" lang="en"><?= h(insight_ist($inRow['publish_at'] ?? $inRow['created_at'], 'F j, Y')) ?> &nbsp;·&nbsp; By <?= h($inRow['author']) ?><?php if (!$inIsDemo): ?> &nbsp;·&nbsp; <?= $inMinutes ?> min read<?php endif; ?></div>
    <?php if ($inDemoBtn !== ''): ?><p class="in-demo-cta"><?= $inDemoBtn ?></p><?php endif; ?>
    <?php if ($inCover !== ''): ?><div class="journal-post-image"><?= $inCover ?></div><?php endif; ?>
  </div>
</section>

<section class="jp-body">
  <div class="wrap jp-layout">
    <article class="jp-article" id="article">
      <div class="jp-prose">
<?= $inBody /* cleaned on save by insight_clean_html() */ ?>
      </div>
      <?php if ($inIsDemo): ?><div class="in-note" lang="en"><p>This is a sample page made by Drawlead. Nothing on it is really for sale, and no payment is taken.</p><?= $inDemoBtn ?></div><?php endif; ?>
      <?php if ($inTags): ?><ul class="in-tags" aria-label="Tags"><?php foreach ($inTags as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ul><?php endif; ?>
      <a class="jp-back" href="/insights" lang="en"><span aria-hidden="true">←</span> Back to all insights</a>
    </article>

    <aside class="jp-aside" aria-label="About this insight" data-book-where="Insights sidebar" lang="en">
      <div class="jp-aside__in">
<?php if (count($inToc) >= 2): ?>
        <nav class="jp-toc" aria-labelledby="jp-toc-h" data-jp-toc>
          <button type="button" class="jp-toc__head" aria-expanded="true" aria-controls="jp-toc-list" data-jp-toggle><span class="jp-kick" id="jp-toc-h">On this page</span><span class="jp-toc__n"><?= count($inToc) ?> sections</span><i class="jp-toc__chev" aria-hidden="true"></i></button>
          <div class="jp-toc__scroll" id="jp-toc-list" data-jp-scroll>
            <ol class="jp-toc__list" data-jp-list>
<?php foreach ($inToc as $i => [$id, $text]): ?>
              <li><a href="#<?= h($id) ?>" data-jp-link><i><?= $i + 1 ?></i><span lang="<?= h($inRow['language']) ?>"><?= h($text) ?></span></a></li>
<?php endforeach; ?>
            </ol>
          </div>
        </nav>
<?php endif; ?>
<?php if (!empty($inCta['enabled'])): ?>
        <div class="jp-cta">
          <?php if (!empty($inCta['image'])): ?><img class="jp-cta__img" src="<?= h(UPLOAD_URL . $inCta['image']) ?>" alt="<?= h($inCta['image_alt'] ?: $inCta['title']) ?>" loading="lazy"><?php endif; ?>
          <span class="pill pill--mint jp-cta__pill"><span class="pill__dot" aria-hidden="true"></span>Free strategy call</span>
          <?php if (!empty($inCta['title'])): ?><h2 class="jp-cta__h"><?= h($inCta['title']) ?></h2><?php endif; ?>
          <?php if (!empty($inCta['text'])): ?><p><?= h($inCta['text']) ?></p><?php endif; ?>
          <?php if (!empty($inCta['cta_text'])): ?><a class="h10-btn h10-btn--dark" <?= !empty($inCta['cta_use_booking']) ? 'href="/book" data-book' : 'href="' . h($inCta['cta_link'] ?: '/book') . '"' ?>><span><?= h($inCta['cta_text']) ?></span><?= $inArrow ?></a><?php endif; ?>
        </div>
<?php endif; ?>
      </div>
    </aside>
  </div>
</section>

<?php if ($inMore): ?>
<section class="jp-more" aria-labelledby="jp-more-h">
  <div class="wrap">
    <div class="journal-section-head"><div><span class="journal-kicker">Insights</span><h2 id="jp-more-h">See more</h2></div><a class="journal-count" href="/insights">All insights</a></div>
    <div class="journal-grid">
      <?php foreach ($inMore as $i => $inCard) include __DIR__ . '/partials/insight-card.php'; ?>
    </div>
  </div>
</section>
<?php endif; ?>
</main>
<?php $hideSiteFaq = true;
include __DIR__ . '/partials/modern-footer.php'; ?>
</div>
<script src="<?= asset_url('/assets/home10.js') ?>" defer></script>
<script src="<?= asset_url('/assets/journal.js') ?>" defer></script>
