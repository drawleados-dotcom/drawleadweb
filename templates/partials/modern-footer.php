<?php
// The footer's links are Admin → Menu → Footer (includes/nav-menu.php).
require_once __DIR__ . '/../../includes/nav-menu.php';
?>
<footer class="foot">
  <?php $signClass = 'wrap'; include __DIR__ . '/footer-signoff.php'; ?>
  <div class="wrap foot__in">
    <a href="<?= h($homeUrl ?? '/') ?>" aria-label="Drawlead home"><img src="/assets/home10/logos/drawlead-white.webp" alt="Drawlead" width="153" height="30" loading="lazy"></a>
    <p>Business Systems. Digital Commerce. Intelligent Growth.</p>
    <?php if ($footLinks = footer_menu_links($pdo, 'links')): ?><nav aria-label="Footer navigation"><?= $footLinks ?></nav><?php endif; ?>
  </div>
  <div class="wrap foot__base">
    <span><a href="mailto:official@drawlead.com">official@drawlead.com</a> &nbsp;·&nbsp; <a href="tel:+916383145061">+91 6383145061</a> &nbsp;·&nbsp; <a href="https://www.google.com/maps/search/?api=1&amp;query=No+96%2C+Canal+Bank+Road%2C+CIT+Nagar%2C+T.+Nagar%2C+Chennai%2C+Tamil+Nadu%2C+India" target="_blank" rel="noopener noreferrer">No 96, Canal Bank Road, CIT Nagar, T.Nagar, Chennai, Tamil Nadu, IN</a></span>
    <span>© <?= date('Y') ?> Drawlead. All rights reserved.</span>
    <?php if ($footLegal = footer_menu_links($pdo, 'legal')): ?><nav class="foot__legal" aria-label="Legal"><?= $footLegal ?></nav><?php endif; ?>
  </div>
</footer>
