<?php
/**
 * The private booking page: only the consultation card, in the same look as the
 * site popup (the .site-popup styles in assets/site.css), on a plain ground.
 * Its text is edited in Admin → Private Booking → Page Content.
 *
 * index.php sets $privateBookingPage (includes/private-booking.php). With it set,
 * layout-end.php leaves out the WhatsApp chat, site popup and call bar, and
 * partials/booking-modal.php uses this page's text beside the calendar.
 */
$pb = $privateBookingPage;
$pbPanelPoints = private_booking_lines($pb['panel_points'], 4);
$pbPoints = private_booking_lines($pb['points'], 6);
?>
<link rel="stylesheet" href="<?= asset_url('/assets/private-booking.css') ?>">
<main class="pbk" data-book-where="Private booking page">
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
</main>
