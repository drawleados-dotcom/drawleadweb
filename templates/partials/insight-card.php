<?php
/** One insight as a card. @var array $inCard  @var int $i its place in the grid  @var bool $inFirstScreen the grid starts near the top, so its first cover loads at once */
$inIsDemo = $inCard['type'] === 'demo';
$inCover = insight_cover_tag($pdo, $inCard, '(max-width:600px) 92vw, (max-width:900px) 46vw, 390px', $i === 0 && !empty($inFirstScreen));
?>
      <a class="journal-card" href="/insights/<?= h($inCard['slug']) ?>" lang="<?= h($inCard['language']) ?>">
        <div class="journal-card__image">
          <?= $inCover !== '' ? $inCover : '<div class="journal-image-placeholder"><span>Drawlead Insights</span></div>' ?>
          <?php if ($inIsDemo): ?><span class="in-badge" lang="en">Live page</span><?php endif; ?>
        </div>
        <div class="journal-card__body"><div class="journal-meta" lang="en"><span><?= h(insight_ist($inCard['publish_at'], 'M j, Y')) ?></span><?php if ($inCard['category'] !== ''): ?><span class="journal-meta__dot" aria-hidden="true"></span><span><?= h($inCard['category']) ?></span><?php endif; ?></div><h3><?= h($inCard['title']) ?></h3><p><?= h($inCard['summary']) ?></p><span class="journal-read" lang="en"><?= $inIsDemo ? 'See the page' : 'Read the article' ?> <span aria-hidden="true">↗</span></span></div>
      </a>
