<?php
/**
 * The private booking page: the consultation card, in the same look as the site
 * popup (the .site-popup styles in assets/site.css), and beside it a slow,
 * self-advancing carousel of the homepage's case studies (includes/selected-work.php,
 * ordered in Admin → Selected Work; driven by assets/private-booking.js).
 * On phones a slim strip with a Book Now button takes the card's place; the button
 * opens the same booking form.
 * The booking form opens by itself when the page loads; closing it shows the page.
 * The card's text is edited in Admin → Private Booking → Page Content.
 *
 * index.php sets $privateBookingPage (includes/private-booking.php). With it set,
 * layout-end.php leaves out the WhatsApp chat, site popup and call bar, and
 * partials/booking-modal.php uses this page's text beside the calendar.
 */
$pb = $privateBookingPage;
$pbPanelPoints = private_booking_lines($pb['panel_points'], 4);
$pbPoints = private_booking_lines($pb['points'], 6);
require_once __DIR__ . '/../includes/selected-work.php';
$pbCases = selected_work_projects($pdo)['projects'];
$pbCaseTotal = count($pbCases);
?>
<link rel="stylesheet" href="<?= asset_url('/assets/private-booking.css') ?>">
<main class="pbk<?= $pbCases ? ' pbk--cases' : '' ?>" data-book-where="Private booking page">
  <?php // The calendar opens by itself on arrival; closing it shows the page. The label is what Lead Source saves for these bookings. ?>
  <button type="button" data-book id="pbk-auto-book" class="sr-only" aria-hidden="true" tabindex="-1" aria-label="Opened on arrival"></button>
  <script>
  document.addEventListener('DOMContentLoaded', function () {
    var t = document.getElementById('pbk-auto-book');
    if (t) t.click();
  });
  </script>
  <div class="pbk-grid">
  <?php if ($pbCases): // phones: this strip instead of the card (private-booking.css shows one or the other) ?>
  <div class="pbk-strip">
    <h1 class="sr-only"><?= h($pb['title']) ?></h1>
    <?php if ($pb['big_number'] !== '' || $pb['big_unit'] !== ''): ?><p class="pbk-strip__big"><b><?= h($pb['big_number']) ?></b> <?= h($pb['big_unit']) ?></p><?php endif; ?>
    <p class="pbk-strip__k"><?= h($pb['panel_label'] !== '' ? $pb['panel_label'] : $pb['title']) ?></p>
    <button type="button" data-book class="pbk-strip__btn">Book Now</button>
  </div>
  <?php endif; ?>
  <div class="site-popup site-popup--split open">
    <div class="site-popup-dialog">
      <div class="site-popup-image site-popup-art">
        <span class="spa-ic" aria-hidden="true"><svg viewBox="0 0 24 24" width="26" height="26" focusable="false"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/><circle cx="12" cy="15.5" r="1.4"/></svg></span>
        <?php if ($pb['big_number'] !== '' || $pb['big_unit'] !== ''): ?>
        <p class="spa-big"><b><?= h($pb['big_number']) ?></b><span><?= h($pb['big_unit']) ?></span></p>
        <?php endif; ?>
        <?php if ($pb['panel_label'] !== ''): ?><p class="spa-k"><?= h($pb['panel_label']) ?></p><?php endif; ?>
        <?php if ($pbPanelPoints): ?>
        <ul class="spa-list">
          <?php foreach ($pbPanelPoints as $point): ?><li><?= h($point) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
      </div>

      <div class="site-popup-body">
        <h2 role="heading" aria-level="1"><?= h($pb['title']) ?></h2>
        <?php if ($pb['description'] !== ''): ?><p class="site-popup-desc"><?= nl2br(h($pb['description'])) ?></p><?php endif; ?>
        <?php if ($pbPoints): ?>
        <ul class="site-popup-points">
          <?php foreach ($pbPoints as $point): ?>
          <li><span class="site-popup-tick" aria-hidden="true">&#10003;</span><?= h($point) ?></li>
          <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <button type="button" data-book class="btn btn-black site-popup-cta"><?= h($pb['cta_text']) ?></button>
      </div>
    </div>
  </div>

  <?php if ($pbCases): ?>
  <section class="pbk-cases" aria-roledescription="carousel" aria-label="Case studies" data-pbk-cases>
    <header class="pbk-cases__head">
      <span class="pbk-cases__k"><span class="pbk-cases__dot" aria-hidden="true"></span>Selected work</span>
      <span class="pbk-cases__count" aria-hidden="true"><b data-pbk-cur>01</b> / <?= sprintf('%02d', $pbCaseTotal) ?></span>
    </header>
    <div class="pbk-cases__track" aria-live="off" data-pbk-track>
      <?php foreach ($pbCases as $i => $case): ?>
      <article class="pbk-case<?= $i === 0 ? ' is-active' : '' ?>" data-accent="<?= h($case['accent']) ?>" role="group" aria-roledescription="slide" aria-label="<?= ($i + 1) . ' of ' . $pbCaseTotal ?>"<?= $i === 0 ? '' : ' aria-hidden="true"' ?>>
        <div class="pbk-case__media">
          <img src="<?= h($case['photo']) ?>" alt="<?= h($case['photoAlt']) ?>" width="1000" height="1000" <?= $i === 0 ? '' : 'loading="lazy" ' ?>decoding="async">
          <span class="pbk-case__cat"><?= h($case['category']) ?></span>
        </div>
        <div class="pbk-case__body">
          <h2 class="pbk-case__h"><?= h($case['title'][0]) ?> <span><?= h($case['title'][1]) ?></span></h2>
          <p class="pbk-case__p"><?= h($case['text']) ?></p>
          <ul class="pbk-case__chips" role="list"><?php foreach (array_slice($case['chips'], 0, 4) as $chip): ?><li><?= h($chip) ?></li><?php endforeach; ?></ul>
          <a class="pbk-case__cta" href="<?= h($case['href']) ?>" target="_blank" rel="noopener"<?= $i === 0 ? '' : ' tabindex="-1"' ?>>Read case study<span aria-hidden="true">↗</span></a>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
    <?php if ($pbCaseTotal > 1): ?>
    <div class="pbk-cases__nav">
      <button type="button" class="pbk-cases__arrow" data-pbk-prev aria-label="Previous case study"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7"/></svg></button>
      <div class="pbk-cases__dots">
        <?php foreach ($pbCases as $i => $case): ?>
        <button type="button" class="pbk-cases__pip" data-pbk-go="<?= $i ?>" aria-label="Show case study <?= $i + 1 ?>: <?= h($case['category']) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>><i></i></button>
        <?php endforeach; ?>
      </div>
      <button type="button" class="pbk-cases__arrow" data-pbk-next aria-label="Next case study"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7"/></svg></button>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
  </div>
</main>
<?php if ($pbCaseTotal > 1): ?><script src="<?= asset_url('/assets/private-booking.js') ?>" defer></script><?php endif; ?>
