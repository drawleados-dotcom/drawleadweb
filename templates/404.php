<?php $activePage = ''; include __DIR__ . '/partials/nav.php'; ?>
<link rel="stylesheet" href="<?= asset_url('/assets/not-found.css') ?>">

<section id="not-found" class="nf">
 <svg class="nf__art" viewBox="0 0 720 300" role="img" aria-label="404">
  <defs><linearGradient id="nf-grad" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#32b46f"/><stop offset="1" stop-color="#14855a"/></linearGradient></defs>
  <text class="nf__num" x="168" y="272" text-anchor="middle">4</text>
  <text class="nf__num" x="552" y="272" text-anchor="middle">4</text>
  <rect class="nf__slot" x="285" y="82" width="150" height="190" rx="26"/>
  <path class="nf__trail" d="M360 178C360 120 392 40 452 44S528 74 584 56"/>
  <g transform="translate(596 4) rotate(12)"><g class="nf__page">
   <rect width="84" height="104" rx="13" fill="#fff" stroke="#111827" stroke-width="4"/>
   <path d="M2 24H82" stroke="#111827" stroke-width="4"/>
   <circle cx="14" cy="13" r="3" fill="#32b46f"/><circle cx="25" cy="13" r="3" fill="#111827"/>
   <g class="nf__eye"><circle cx="29" cy="54" r="5" fill="#111827"/><circle cx="55" cy="54" r="5" fill="#111827"/></g>
   <path d="M33 75q9-8 18 0" fill="none" stroke="#111827" stroke-width="4" stroke-linecap="round"/>
  </g></g>
 </svg>
 <h1 class="nf__h">This page wandered off</h1>
 <p class="nf__sub">The page you're looking for doesn't exist or may have been moved.</p>
 <div class="nf__cta">
  <a href="/" class="nf__btn nf__btn--main">Back to Home</a>
  <a href="/blog" class="nf__btn nf__btn--line">Read the Blog</a>
 </div>
 <div class="nf__links">
  <h2 class="nf__lt">Or go straight to what you need</h2>
  <ul class="nf__grid">
   <li><a class="nf__card" href="/business-management-software"><b>Business Systems</b><span>Custom ERP, CRM and operating systems</span></a></li>
   <li><a class="nf__card" href="/digital-commerce"><b>Digital Commerce</b><span>Online stores built to sell</span></a></li>
   <li><a class="nf__card" href="/ai-automation"><b>AI &amp; Automation</b><span>Workflows and WhatsApp that run themselves</span></a></li>
   <li><a class="nf__card" href="/marketing-growth"><b>Marketing &amp; Growth</b><span>Marketing that brings in new customers</span></a></li>
  </ul>
 </div>
</section>

<?php $hideSiteFaq = true; include __DIR__ . '/partials/footer.php'; ?>
