<?php
/**
 * The call bar: a pill along the bottom of every public page that offers the
 * 8-Week Implementation Program's strategy call. It first appeared on the
 * 8-Week page alone. Included once from templates/layout-end.php, not on the
 * /book page (that page already is the booking calendar) or in the admin's
 * live page preview.
 *
 * assets/cta-bar.js shows it once the page's first section (the hero) has
 * scrolled away and hides it again over the closing call to action and the
 * footer, so it never covers either. Without JavaScript it stays hidden.
 * The button opens the booking form (booking.js, [data-book]); leads it brings
 * in show as "Call bar" in Lead Source.
 */
$ctaBarHere = ($activePage ?? '') === 'eight-week-program';
$ctaBarIc = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">';
?>
<link rel="stylesheet" href="<?= asset_url('/assets/cta-bar.css') ?>">
<div class="cta-bar" data-cta-bar data-book-where="Call bar" role="complementary" aria-label="Book a strategy call">
  <?= $ctaBarHere ? '<span class="cta-bar__t">' : '<a class="cta-bar__t" href="/8-week-program">' ?><i><?= $ctaBarIc ?><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg></i><span><b>8-Week <span class="cta-bar__long">Implementation </span>Program</b><small>Start with a business strategy call</small></span><?= $ctaBarHere ? '</span>' : '</a>' ?>
  <a class="cta-bar__btn" href="/book" data-book><span>Book My Call</span><?= $ctaBarIc ?><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
</div>
<script src="<?= asset_url('/assets/cta-bar.js') ?>" defer></script>
