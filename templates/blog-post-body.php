<?php
/**
 * One blog post (/blog/{slug}).
 *
 * Built on the home page's components (assets/home10.css and home10.js, the
 * page sits in .h10); the post's own look is the second half of
 * assets/blog-modern.css (.jp-*), and assets/journal.js lights the contents.
 *
 *   hero         the title, date, author, reading time and featured image
 *   article      the post, beside a sticky column (the right side, like the
 *                sticky panels on the service pages):
 *                  · On this page: one numbered step per <h2>, the section
 *                    being read lit and the ones read ticked, like the 8-Week
 *                    page's week navigator
 *                  · the consultation card from Admin → Sidebar
 *                On phones the column breaks up: the contents fold up above
 *                the article and the card follows it.
 *   keep reading three recent posts as the blog list's cards
 *
 * @var array $post        set by index.php before including this template
 * @var array $recentPosts set by index.php before including this template
 */
$activePage = 'blog';
include __DIR__ . '/partials/nav.php';

// Give every <h2> in the post an id (keeping one the editor set) and list
// them for "On this page". The ids come from the heading text, so a link to a
// section survives edits elsewhere in the post.
$jpToc = [];
$jpUsed = ['top' => true, 'article' => true];
$jpBody = preg_replace_callback('#<h2\b([^>]*)>(.*?)</h2>#is', function (array $m) use (&$jpToc, &$jpUsed): string {
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($text === '') {
        return $m[0];
    }
    $attrs = $m[1];
    if (preg_match('#\bid\s*=\s*(["\'])(.*?)\1#i', $attrs, $idm) && $idm[2] !== '') {
        $id = $idm[2];
    } else {
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
        $base = $base === '' ? 'section' : rtrim(substr($base, 0, 64), '-');
        $id = $base;
        for ($n = 2; isset($jpUsed[$id]); $n++) {
            $id = $base . '-' . $n;
        }
        $attrs .= ' id="' . h($id) . '"';
    }
    $jpUsed[$id] = true;
    $jpToc[] = [$id, $text];
    return '<h2' . $attrs . '>' . $m[2] . '</h2>';
}, (string) $post['content']);
$jpMinutes = max(1, (int) round(str_word_count(strip_tags((string) $post['content'])) / 200));

$jpCta = get_site_sidebar($pdo);
$jpMore = array_slice($recentPosts ?? [], 0, 3);
$jpArrow = '<svg class="ic h10-btn__arr" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
?>
<link rel="stylesheet" href="<?= asset_url('/assets/home10.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/blog-modern.css') ?>">
<script>document.documentElement.classList.add('js')</script>
<div class="h10 blog-page">
<div class="progress" aria-hidden="true"><i></i></div><main>
<section class="journal-post-hero" id="top">
  <div class="wrap journal-post-hero__in">
    <span class="pill pill--mint"><span class="pill__dot" aria-hidden="true"></span>Drawlead Journal</span>
    <h1><?= h($post['title']) ?></h1>
    <div class="journal-post-meta"><?= h(date('F j, Y', strtotime($post['created_at']))) ?> &nbsp;·&nbsp; <?php if (!empty($post['author_name'])): ?>By <?= h($post['author_name']) ?><?php else: ?>Drawlead team<?php endif; ?> &nbsp;·&nbsp; <?= $jpMinutes ?> min read</div>
    <?php if (!empty($post['featured_image'])): ?>
    <div class="journal-post-image"><img <?= upload_img_attrs($post['featured_image'], '(max-width:1100px) 92vw, 1100px') ?> fetchpriority="high" alt="<?= h($post['featured_image_alt'] ?: $post['title']) ?>"></div>
    <?php endif; ?>
  </div>
</section>

<section class="jp-body">
  <div class="wrap jp-layout">
    <article class="jp-article" id="article">
      <div class="jp-prose">
<?= $jpBody /* sanitized HTML from the admin editor, see sanitize_blog_html() */ ?>
      </div>
      <a class="jp-back" href="/blog"><span aria-hidden="true">←</span> Back to all insights</a>
    </article>

    <aside class="jp-aside" aria-label="About this article" data-book-where="Blog sidebar">
      <div class="jp-aside__in">
<?php if (count($jpToc) >= 2): ?>
        <nav class="jp-toc" aria-labelledby="jp-toc-h" data-jp-toc>
          <button type="button" class="jp-toc__head" aria-expanded="true" aria-controls="jp-toc-list" data-jp-toggle><span class="jp-kick" id="jp-toc-h">On this page</span><span class="jp-toc__n"><?= count($jpToc) ?> sections</span><i class="jp-toc__chev" aria-hidden="true"></i></button>
          <div class="jp-toc__scroll" id="jp-toc-list" data-jp-scroll>
            <ol class="jp-toc__list" data-jp-list>
<?php foreach ($jpToc as $i => [$id, $text]): ?>
              <li><a href="#<?= h($id) ?>" data-jp-link><i><?= $i + 1 ?></i><span><?= h($text) ?></span></a></li>
<?php endforeach; ?>
            </ol>
          </div>
        </nav>
<?php endif; ?>
<?php if (!empty($jpCta['enabled'])): ?>
        <div class="jp-cta">
          <?php if (!empty($jpCta['image'])): ?><img class="jp-cta__img" src="<?= h(UPLOAD_URL . $jpCta['image']) ?>" alt="<?= h($jpCta['image_alt'] ?: $jpCta['title']) ?>" loading="lazy"><?php endif; ?>
          <span class="pill pill--mint jp-cta__pill"><span class="pill__dot" aria-hidden="true"></span>Free strategy call</span>
          <?php if (!empty($jpCta['title'])): ?><h2 class="jp-cta__h"><?= h($jpCta['title']) ?></h2><?php endif; ?>
          <?php if (!empty($jpCta['text'])): ?><p><?= h($jpCta['text']) ?></p><?php endif; ?>
          <?php if (!empty($jpCta['cta_text'])): ?>
            <?php if (!empty($jpCta['cta_use_booking'])): ?>
          <a class="h10-btn h10-btn--dark" href="/book" data-book><span><?= h($jpCta['cta_text']) ?></span><?= $jpArrow ?></a>
            <?php else: ?>
          <a class="h10-btn h10-btn--dark" href="<?= h($jpCta['cta_link'] ?: '/book') ?>"><span><?= h($jpCta['cta_text']) ?></span><?= $jpArrow ?></a>
            <?php endif; ?>
          <?php endif; ?>
        </div>
<?php endif; ?>
      </div>
    </aside>
  </div>
</section>

<?php if ($jpMore): ?>
<section class="jp-more" aria-labelledby="jp-more-h">
  <div class="wrap">
    <div class="journal-section-head"><div><span class="journal-kicker">From the journal</span><h2 id="jp-more-h">Keep reading</h2></div><a class="journal-count" href="/blog">All articles</a></div>
    <div class="journal-grid">
      <?php foreach ($jpMore as $rp): ?>
      <a class="journal-card" href="/blog/<?= h($rp['slug']) ?>">
        <div class="journal-card__image">
          <?php if (!empty($rp['featured_image'])): ?><img <?= upload_img_attrs($rp['featured_image'], '(max-width:600px) 92vw, (max-width:900px) 46vw, 390px') ?> alt="<?= h(($rp['featured_image_alt'] ?? '') ?: $rp['title']) ?>" loading="lazy">
          <?php else: ?><div class="journal-image-placeholder"><span>Drawlead Journal</span></div><?php endif; ?>
        </div>
        <div class="journal-card__body"><?php if (!empty($rp['created_at'])): ?><div class="journal-meta"><span><?= h(date('M j, Y', strtotime($rp['created_at']))) ?></span></div><?php endif; ?><h3><?= h($rp['title']) ?></h3><?php if (!empty($rp['excerpt'])): ?><p><?= h($rp['excerpt']) ?></p><?php endif; ?><span class="journal-read">Read the article <span aria-hidden="true">↗</span></span></div>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
</main>
<?php $hideSiteFaq = true; // no FAQ above the blog's footer
include __DIR__ . '/partials/modern-footer.php'; ?>
</div>
<script src="<?= asset_url('/assets/home10.js') ?>" defer></script>
<script src="<?= asset_url('/assets/journal.js') ?>" defer></script>
