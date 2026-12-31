<?php
/**
 * Site-wide FAQ: six questions just above the big "Drawlead" wordmark.
 * Included by partials/footer-signoff.php, so it appears on every page that
 * has a footer. Styles live in assets/site-faq.css (linked from layout-start.php).
 *
 * To leave it off a page, set $hideSiteFaq = true before the footer is
 * included (the blog list, blog posts and 404 page do this).
 *
 * $faqBand: true on the dark footers (Home 10, service pages, About, legal),
 * where the FAQ sits on the same light strip as the wordmark below it;
 * false on the white footer in partials/footer.php.
 *
 * Answers are divs, not p, so `.h10 .foot p` (home10.css) does not shrink them.
 */
$faqItems = [
    ['What does Drawlead do?',
     'Drawlead is a business systems and technology company. We build technology around the way your business works: custom ERP, CRM and business operating systems, online stores, AI and workflow automation, WhatsApp automation, data dashboards, and marketing that brings in new customers.'],
    ['How is this different from buying ready-made software?',
     'Ready-made software expects your teams to work its way. We start by learning how your departments, roles and approvals actually run, then engineer the system around them, so you are not bending your processes to fit a product or living with workarounds.'],
    ['Can you work with the software and data we already use?',
     'Yes. We review the tools you already pay for, keep what works and connect it. Your existing applications, spreadsheets and records are integrated and moved into one connected system instead of being thrown away.'],
    ['How long does a project take?',
     'It depends on the scope. A complete business system follows our 8-Week Business Implementation Program: discovery, design, build, data migration, team training and go-live. Smaller pieces of work take less time, and we give you a clear timeline once we understand what you need.'],
    ['What kinds of businesses do you work with?',
     'We have delivered 50+ projects across 20+ industries, including construction, healthcare, ecommerce, manufacturing and retail. Every business gets its own approach, whether it is a growing team or an organisation with many departments.'],
    ['How do we get started?',
     'Book a strategy call. We will talk through how your business operates, where things slow down and what you want to improve, then recommend the right approach and the next steps.'],
];
$faqClass = 'dl-faq ' . (($faqBand ?? true) ? 'dl-faq--band' : 'dl-faq--light');
$faqWrap = ($faqBand ?? true) ? ' wrap' : '';
$faqPlus = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>';
?>
<section class="<?= h($faqClass) ?>" aria-labelledby="dl-faq-title">
  <div class="dl-faq__in<?= $faqWrap ?>">
    <div class="dl-faq__side">
      <span class="dl-faq__eb">Frequently Asked Questions</span>
      <h2 class="dl-faq__h" id="dl-faq-title">Questions We Often Hear</h2>
      <div class="dl-faq__lede">Straight answers about how we work, what we build and how to get started.</div>
      <div class="dl-faq__ask">
        <b>Still have a question?</b>
        <div>Talk it through with our team on a strategy call.</div>
        <a class="dl-faq__btn" href="/book" data-book data-book-where="FAQ">Book a Strategy Call <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      </div>
    </div>
    <div class="dl-faq__list">
<?php foreach ($faqItems as $faqI => [$faqQ, $faqA]): ?>
      <details class="dl-faq__it" name="dl-faq"<?= $faqI === 0 ? ' open' : '' ?>>
        <summary><span class="dl-faq__n"><?= str_pad((string) ($faqI + 1), 2, '0', STR_PAD_LEFT) ?></span><span class="dl-faq__q"><?= h($faqQ) ?></span><span class="dl-faq__ic"><?= $faqPlus ?></span></summary>
        <div class="dl-faq__a"><?= h($faqA) ?></div>
      </details>
<?php endforeach; ?>
    </div>
  </div>
</section>
<?php unset($faqItems, $faqClass, $faqWrap, $faqPlus, $faqI, $faqQ, $faqA, $faqBand); ?>
