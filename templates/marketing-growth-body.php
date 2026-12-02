<?php
/**
 * Marketing & Growth landing page (/marketing-growth, template "marketing-growth").
 *
 * Built on the home page's components and palette: /assets/home10.css and
 * home10.js load first and the page sits in .h10, so buttons, pills, the word
 * reveal on headings, the line illustrations (.il), the paper tickets (.tk),
 * the logo marquee and the footer are shared with Home and the other service
 * pages. What is particular to this page is /assets/mgrowth.css (everything
 * under .mg) and /assets/mgrowth.js. Every section has its own layout:
 *
 *   01 hero          the statement beside a growth dashboard; the four
 *                    differentiators as ticket stubs
 *   02 challenge     a marketing audit: a score ring and six flagged checks
 *   03 engineer      a bento of the home page's 3D cards, the big ones with a
 *                    small live screen
 *   04 growth engine five funnel steps that narrow from Attract to Measure
 *   05 approach      the home page's paper tickets, climbing like a chart
 *   06 industries    six 3D cards that flip to show what we do for each
 *   07 projects      three case files with folder tabs
 *   08 final CTA     the home page's light full-width close
 *
 * All copy is server-rendered inside <section>s, so Admin → Pages → Page
 * Content can edit it. Everything reads in full without JavaScript, and stands
 * still under prefers-reduced-motion. Screens use sample data.
 */
$activePage = 'marketing-growth';
include __DIR__ . '/partials/nav.php';

$mgIc = fn (string $id, string $class = 'ic'): string => '<svg class="' . $class . '" aria-hidden="true" focusable="false"><use href="#m-' . $id . '"/></svg>';
$mgArrow = $mgIc('arrow', 'ic h10-btn__arr');
$mgN = fn (int $i): string => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
$mgIl = fn (string $id, int $x, int $y, int $s = 18, string $c = 'var(--green)'): string => '<svg x="' . $x . '" y="' . $y . '" width="' . $s . '" height="' . $s . '" style="color:' . $c . '"><use href="#m-' . $id . '"/></svg>';
$mgCase = function (string $slug) use ($pdo): string {
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM case_studies WHERE slug = ? AND status = 'published'");
        $stmt->execute([$slug]);
        return $stmt->fetchColumn() ? '/case-studies/' . $slug : '';
    } catch (PDOException $e) {
        return '';
    }
};
$mgTint = ['mint' => '#DAF1E5', 'sky' => '#DFEAF9', 'lilac' => '#E8E2F5', 'aqua' => '#DCEFF0', 'peach' => '#F8E6D6', 'peri' => '#E3E5F6', 'rose' => '#F5E1E9', 'lime' => '#EDF0D7'];

// 01 · differentiators [icon, tint, label]
$mgDiff = [['target', 'mint', 'Strategy-Driven Marketing'], ['users', 'sky', 'Qualified Lead Generation'], ['search', 'lilac', 'Search & AI Visibility'], ['chart', 'peach', 'Data-Driven Optimization']];

// 02 · challenges [title, text, severity]
$mgProblems = [
    ['Low-Quality Leads', 'Your campaigns generate enquiries, but many prospects aren\'t relevant, qualified or ready to purchase.', 'High'],
    ['Rising Advertising Costs', 'You spend more on advertising but struggle to generate consistent and profitable customer acquisition.', 'High'],
    ['Poor Search Visibility', 'Potential customers search for your products or services, but your business struggles to appear where they are looking.', 'Medium'],
    ['Website Visitors Without Conversions', 'People visit your website, explore your services and leave without submitting an enquiry or making a purchase.', 'High'],
    ['Disconnected Marketing Channels', 'Your advertising, SEO, social media, website and lead management operate separately without a unified strategy.', 'Medium'],
    ['No Clear Performance Visibility', 'You struggle to connect marketing spend, lead sources, enquiries, conversions and actual business outcomes.', 'High'],
];

// 03 · capabilities [icon, tint, tag, title, text, items, size, screen]
$mgBuild = [
    ['megaphone', 'sky', 'Paid Advertising', 'Performance Marketing & Paid Advertising', 'Reach the right audience through strategic advertising campaigns designed around your business objectives.', ['Meta Ads Management', 'Google Ads Management', 'Lead Generation Campaigns', 'Ecommerce Advertising', 'Campaign Strategy & Optimization'], 'wide', 'ads'],
    ['search', 'lilac', 'Search & AI', 'SEO, AEO & GEO', 'Improve your business visibility across traditional search engines and emerging AI-powered discovery platforms.', ['Search Engine Optimization', 'Answer Engine Optimization', 'Generative Engine Optimization', 'Technical SEO', 'Local SEO & Search Visibility', 'Content & Keyword Strategy'], 'wide', 'search'],
    ['users', 'mint', 'Lead Generation', 'Lead Generation & Customer Acquisition', 'Build structured lead generation systems that attract potential customers and move them towards meaningful business conversations.', ['Lead Generation Strategy', 'Landing Page Development', 'Lead Capture & Qualification', 'Campaign Funnel Development', 'CRM & Lead Management Integration'], 'small', ''],
    ['cursor', 'peach', 'Conversion', 'Conversion Rate Optimization', 'Turn more of your existing website traffic and enquiries into customers by identifying and improving conversion barriers.', ['Website & Landing Page Audits', 'User Experience Optimization', 'Conversion Funnel Analysis', 'A/B Testing Strategy', 'Checkout & Enquiry Optimization'], 'small', ''],
    ['share', 'rose', 'Social & Content', 'Social Media & Content Strategy', 'Build a consistent digital presence that communicates your brand, establishes credibility and connects with your audience.', ['Social Media Strategy', 'Content Planning', 'Brand Communication', 'Creative Campaign Development', 'Content Performance Analysis'], 'small', ''],
    ['chart', 'lime', 'Analytics', 'Marketing Analytics & Intelligence', 'Understand how your marketing performs and make decisions using connected, measurable data.', ['Google Analytics & GTM', 'Marketing Performance Dashboards', 'Lead Source Tracking', 'Campaign Attribution', 'Conversion & Revenue Reporting'], 'full', 'analytics'],
];

// 04 · the growth engine [icon, tint, title, items]
$mgEngine = [
    ['eye', 'sky', 'Attract the Right Audience', ['Audience Research', 'Search Engine Visibility', 'Paid Advertising', 'Social Media Marketing', 'Content Marketing']],
    ['filter', 'lilac', 'Capture Business Opportunities', ['Conversion-Focused Landing Pages', 'Website Enquiry Forms', 'Lead Capture Systems', 'WhatsApp Enquiry Integration', 'Campaign Funnels']],
    ['users', 'peach', 'Qualify & Manage Leads', ['Lead Qualification', 'CRM Integration', 'Lead Assignment', 'Follow-Up Automation', 'Sales Pipeline Tracking']],
    ['cursor', 'rose', 'Convert More Customers', ['Conversion Optimization', 'Customer Journey Improvement', 'Retargeting Campaigns', 'Enquiry Follow-Up', 'Checkout Optimization']],
    ['chart', 'mint', 'Measure & Improve Performance', ['Campaign Analytics', 'Lead Source Tracking', 'Conversion Reporting', 'Marketing Dashboards', 'Performance Optimization']],
];
$mgTech = [['meta-ads', 'Meta Ads'], ['google-ads', 'Google Ads'], ['google-analytics', 'Google Analytics 4'], ['tag-manager', 'Google Tag Manager'], ['search-console', 'Search Console'], ['semrush', 'Semrush'], ['ahrefs', 'Ahrefs'], ['hotjar', 'Hotjar'], ['shopify', 'Shopify']];

// 05 · approach [ticket label, title, text, tags]
$mgSteps = [
    ['Understand', 'Understand Your Business', 'Understand your business model, target audience, offerings, competitors and existing marketing performance.', 'Business Discovery · Audience Research · Competitor Analysis · Marketing Audit'],
    ['Strategise', 'Build the Growth Strategy', 'Identify the right channels, define campaign objectives, develop customer acquisition funnels and establish performance indicators.', 'Growth Strategy · Channel Planning · Funnel Design · KPI Definition'],
    ['Launch', 'Execute & Launch', 'Develop campaigns, optimize landing pages, implement tracking and launch marketing activities across selected channels.', 'Campaign Execution · SEO Implementation · Creative Development · Tracking Setup'],
    ['Optimise', 'Measure & Optimize', 'Analyse campaign performance, lead quality, customer behaviour and conversion data to continuously improve results.', 'Performance Analysis · Lead Quality Review · CRO · Campaign Optimization'],
];
$mgStepTint = ['peach', 'sky', 'lilac', 'lime'];
$mgStepArt = [
    // understand: the audience profiled, the competition looked at through a lens
    '<rect class="c" x="18" y="18" width="92" height="104" rx="12"/><circle class="gs2" cx="64" cy="50" r="16"/><rect class="k2" x="34" y="76" width="60" height="6" rx="3"/><rect class="k" x="40" y="88" width="48" height="5" rx="2.5"/><rect class="g" x="40" y="102" width="48" height="9" rx="4.5"/><g class="float" style="--d:.3s"><rect class="c" x="120" y="24" width="64" height="30" rx="9"/><rect class="k2" x="130" y="35" width="44" height="5" rx="2.5"/></g><g class="scan"><circle cx="148" cy="92" r="20" class="lens"/><path class="gl" d="M162 106L176 122" stroke-width="6"/></g>',
    // strategise: the funnel planned, channels lined up into it
    '<rect class="c" x="16" y="22" width="44" height="22" rx="7"/><rect class="g" x="24" y="30" width="28" height="6" rx="3"/><rect class="c" x="16" y="58" width="44" height="22" rx="7"/><rect class="k2" x="24" y="66" width="28" height="6" rx="3"/><rect class="c" x="16" y="94" width="44" height="22" rx="7"/><rect class="k2" x="24" y="102" width="28" height="6" rx="3"/><path class="gl flow" d="M60 33H86M60 69H86M60 105H86" stroke-dasharray="4 5"/><path class="c" d="M86 20H184L152 62V104L118 122V62Z"/><path class="ln" d="M100 38H170M112 54H158"/><circle class="g" cx="135" cy="110" r="5"/>',
    // launch: the campaign going live across ads and landing page
    '<rect class="c" x="18" y="20" width="104" height="100" rx="12"/><rect class="gs2" x="28" y="30" width="84" height="40" rx="7"/><rect class="k2" x="28" y="78" width="60" height="6" rx="3"/><rect class="g" x="28" y="92" width="44" height="12" rx="6"/><g class="float" style="--d:.2s"><circle class="g" cx="156" cy="50" r="24"/>' . $mgIl('rocket', 142, 36, 28, '#fff') . '</g><g class="float" style="--d:.7s"><rect class="c" x="132" y="88" width="52" height="28" rx="14"/><circle class="g blink" cx="146" cy="102" r="4"/><rect class="k" x="154" y="99" width="22" height="6" rx="3"/></g>',
    // optimise: results climbing, the better variant picked
    '<rect class="c" x="14" y="18" width="120" height="104" rx="12"/><path class="ln faint" d="M26 50H122M26 74H122M26 98H122"/><path class="gl draw" pathLength="1" d="M26 106L48 94 70 98 94 72 122 44"/><circle class="g pulse" cx="122" cy="44" r="5"/><circle class="g" cx="122" cy="44" r="5"/><g class="float" style="--d:.3s"><rect class="c" x="142" y="24" width="44" height="40" rx="10"/><text class="chip" x="164" y="48" text-anchor="middle">A</text></g><g class="float" style="--d:.8s"><rect class="c g-outline" x="142" y="76" width="44" height="40" rx="10"/><text class="chip" x="164" y="100" text-anchor="middle">B ✓</text></g>',
];

// 06 · industries [icon, tint, name, question, items, cta]
$mgInd = [
    ['hardhat', 'peach', 'Construction & Real Estate', 'Are you struggling to generate consistent, qualified property and project enquiries?', ['Performance Marketing', 'Property & Project Lead Generation', 'Local SEO & Search Visibility', 'Landing Pages & Lead Funnels'], 'Generate More Property & Project Leads'],
    ['stetho', 'mint', 'Healthcare & Hospitals', 'Are potential patients choosing competitors because they can\'t find or connect with your clinic?', ['Healthcare SEO', 'Local Search Optimization', 'Patient Lead Generation', 'Appointment Enquiry Campaigns'], 'Grow Your Patient Enquiries'],
    ['bag', 'sky', 'Ecommerce & D2C', 'Are your advertising costs increasing while your online sales remain inconsistent?', ['Ecommerce Performance Marketing', 'Shopping & Product Campaigns', 'SEO & Product Visibility', 'Conversion Rate Optimization'], 'Grow Your Ecommerce Sales'],
    ['gem', 'rose', 'Jewellery & Retail', 'Are you struggling to turn online visibility into store visits and purchases?', ['Product & Brand Campaigns', 'Local Search Visibility', 'Lead & Enquiry Generation', 'Customer Acquisition Strategy'], 'Attract More Customers'],
    ['briefcase', 'lilac', 'Professional Services', 'Are potential clients finding it difficult to discover and trust your business online?', ['Service-Based SEO', 'Lead Generation Campaigns', 'Authority & Content Strategy', 'Conversion-Focused Websites'], 'Generate More Business Enquiries'],
    ['cap', 'lime', 'Education & Coaching', 'Are you finding it difficult to consistently attract and convert the right students or learners?', ['Student Lead Generation', 'Google & Meta Ads', 'Landing Page Optimization', 'Enquiry & Follow-Up Funnels'], 'Grow Your Student Enrolments'],
];

// 07 · projects [tint, label, title, text, capabilities, from, to, case-study slug]
$mgProjects = [
    ['mint', 'Healthcare Marketing', 'Building Digital Visibility for a Multi-Branch Healthcare Business.', 'A digital growth engagement focused on improving online visibility, strengthening local search presence and generating patient enquiries across multiple clinic locations.', ['Healthcare SEO', 'Local Search Optimization', 'Meta Ads & Lead Generation', 'Multi-Location Marketing Strategy'], 'Limited digital visibility and disconnected branch-level marketing activities.', 'A more structured digital presence and patient acquisition approach.', 'healthcare-digital-marketing'],
    ['peach', 'Construction & Real Estate', 'Building a Lead Generation Engine for a Construction Business.', 'A marketing engagement designed to improve digital visibility, attract relevant prospects and create a structured approach to generating business enquiries.', ['Performance Marketing', 'Construction Lead Generation', 'SEO Strategy', 'Campaign & Lead Tracking'], 'Inconsistent online enquiries and disconnected marketing activities.', 'A structured digital lead generation approach.', 'construction-lead-generation'],
    ['sky', 'Ecommerce & D2C', 'Connecting Ecommerce Experiences with Digital Growth.', 'An integrated approach to ecommerce development and digital growth, focused on creating a better shopping experience and supporting online customer acquisition.', ['Ecommerce Development', 'SEO & Search Visibility', 'Conversion Optimization', 'Marketing Integration'], 'An online store with opportunities to improve customer experience and visibility.', 'A connected ecommerce experience built to support growth.', 'ecommerce-digital-growth'],
];

// the hero chart: leads over 30 days (sample)
$mgLine = [22, 26, 24, 31, 29, 36, 34, 41, 39, 47, 52, 50, 58, 64];
$mgPts = [];
foreach ($mgLine as $k => $v) {
    $mgPts[] = round(8 + $k * (304 / (count($mgLine) - 1)), 1) . ' ' . round(112 - $v * 1.5, 1);
}
$mgPath = 'M' . implode(' L', $mgPts);
$mgArea = $mgPath . ' L312 116 L8 116 Z';
?>
<link rel="stylesheet" href="<?= asset_url('/assets/home10.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/mgrowth.css') ?>">
<script>document.documentElement.classList.add('js')</script>

<div class="h10 mg">
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
<symbol id="m-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
<symbol id="m-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></symbol>
<symbol id="m-flip" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 0113.7-5.6L20 8.7M20 4v4.7h-4.7M20 12a8 8 0 01-13.7 5.6L4 15.3M4 20v-4.7h4.7"/></symbol>
<symbol id="m-target" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r=".6"/></symbol>
<symbol id="m-users" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c2.8 0 5 2.2 5 5"/></symbol>
<symbol id="m-search" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></symbol>
<symbol id="m-chart" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V4M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/></symbol>
<symbol id="m-trend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></symbol>
<symbol id="m-megaphone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v4h3l8 4V6L7 10z"/><path d="M7 14l1.5 5h2.5L10 15M18 9.5a3.5 3.5 0 010 5"/></symbol>
<symbol id="m-cursor" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3l14 7-6 2-2 6z"/><path d="M13 12l5 5"/></symbol>
<symbol id="m-share" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.2 10.8l7.6-4M8.2 13.2l7.6 4"/></symbol>
<symbol id="m-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
<symbol id="m-filter" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h18l-7 8.5V19l-4 2v-8.5z"/></symbol>
<symbol id="m-warn" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5L22 20H2z"/><path d="M12 10v4.5M12 17.5h.01"/></symbol>
<symbol id="m-rocket" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c3 2 5 5 5 9l-2.5 3h-5L7 12c0-4 2-7 5-9z"/><circle cx="12" cy="10" r="1.6"/><path d="M9.5 15L7 19M14.5 15L17 19M12 15v5"/></symbol>
<symbol id="m-sparkle" viewBox="0 0 24 24"><path fill="currentColor" d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path fill="currentColor" d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></symbol>
<symbol id="m-hardhat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17h18v2.5H3zM5 17a7 7 0 0 1 14 0M12 10V6.5M9 11V8.2M15 11V8.2"/></symbol>
<symbol id="m-stetho" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3v6a4 4 0 0 0 8 0V3M10 13v2.5a4 4 0 0 0 8 0V14"/><circle cx="18" cy="12" r="2"/></symbol>
<symbol id="m-bag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/></symbol>
<symbol id="m-gem" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 4h12l4 5-10 11L2 9z"/><path d="M2 9h20M9 4L7 9l5 11M15 4l2 5-5 11"/></symbol>
<symbol id="m-briefcase" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2.5"/><path d="M9 7V5.5A1.5 1.5 0 0110.5 4h3A1.5 1.5 0 0115 5.5V7M3 13h18"/></symbol>
<symbol id="m-cap" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 9l10-5 10 5-10 5z"/><path d="M6 11v5c0 1.7 2.7 3 6 3s6-1.3 6-3v-5M22 9v6"/></symbol>
<symbol id="m-folder" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6.5A1.5 1.5 0 014.5 5H9l2 2.5h8.5A1.5 1.5 0 0121 9v9.5a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 18.5z"/></symbol>
</defs></svg>
<a class="skip" href="#mg-top">Skip to content</a>
<div class="progress" aria-hidden="true"><i></i></div><main>

<!-- 01 · Hero: the statement beside a growth dashboard; differentiators as ticket stubs -->
<section class="bsh mg-hero" id="mg-top">
  <div class="wrap mg-hero__grid">
    <div class="mg-hero__copy">
      <span class="pill reveal"><span class="pill__dot" aria-hidden="true"></span>Digital Marketing · Lead Generation · Growth Strategy</span>
      <h1 class="mg-hero__h1">More Visibility. Better Leads. <span class="mg-hero__em">Stronger Business Growth.</span></h1>
      <p class="mg-hero__lede reveal" style="--d:.15s">Getting attention online is only the beginning. Your marketing needs to attract the right audience, generate qualified opportunities and turn interest into actual business.</p>
      <p class="mg-hero__sub reveal" style="--d:.2s">We combine performance marketing, search optimization, lead generation and conversion strategies to build a connected growth engine around your business goals.</p>
      <div class="mg-hero__ctas reveal" style="--d:.26s">
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Build My Growth Engine</span><?= $mgArrow ?></a>
        <a class="h10-btn mg-btn-line" href="#solutions"><span>Explore Our Growth Solutions</span><?= $mgArrow ?></a>
      </div>
    </div>
    <figure class="mg-dash reveal" style="--d:.1s" aria-hidden="true">
      <div class="mg-dash__win">
        <div class="mg-dash__bar"><b>Growth dashboard</b><span class="mg-dash__tabs"><i>7d</i><i class="on">30d</i><i>90d</i></span></div>
        <div class="mg-dash__kpis">
          <span><small>Qualified leads</small><b>1,284</b><em>+18%</em></span>
          <span><small>Cost per lead</small><b>₹212</b><em>−22%</em></span>
          <span><small>Conversion rate</small><b>4.6%</b><em>+0.9 pt</em></span>
        </div>
        <div class="mg-dash__chart">
          <svg viewBox="0 0 320 120" preserveAspectRatio="none" focusable="false"><path d="M8 34H312M8 62H312M8 90H312" stroke="#eef1ef"/><path d="<?= $mgArea ?>" fill="#DAF1E5" opacity=".7"/><path class="mg-dash__line" d="<?= $mgPath ?>" fill="none" stroke="#1d7a49" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" pathLength="1"/></svg>
        </div>
        <ul class="mg-dash__ch">
          <li><img src="/assets/home10/tech/meta-ads.webp" alt="" width="20" height="20"><span>Meta Ads</span><i style="--w:72%"></i><b>412</b></li>
          <li><img src="/assets/home10/tech/google-ads.webp" alt="" width="20" height="20"><span>Google Ads</span><i style="--w:58%"></i><b>296</b></li>
          <li><img src="/assets/home10/tech/search-console.webp" alt="" width="20" height="20"><span>Organic search</span><i style="--w:46%"></i><b>238</b></li>
        </ul>
      </div>
      <span class="mg-float mg-float--a"><i><?= $mgIc('sparkle') ?></i><span><b>Cited in AI answers</b><small>“best clinic near me”</small></span></span>
      <span class="mg-float mg-float--b"><i><?= $mgIc('users') ?></i><span><b>New qualified lead</b><small>Google Ads · just now</small></span></span>
    </figure>
  </div>
  <div class="wrap">
    <ul class="mg-stubs" role="list">
<?php foreach ($mgDiff as $i => [$icon, $tint, $label]): ?>
      <li class="mg-stub reveal" style="--pt:<?= $mgTint[$tint] ?>;--d:<?= $i * .07 ?>s"><i><?= $mgIc($icon) ?></i><span><?= h($label) ?></span><em aria-hidden="true"><?= $mgN($i) ?></em></li>
<?php endforeach; ?>
    </ul>
  </div>
</section>

<!-- 02 · The challenge: a marketing audit, a score ring and six flagged checks -->
<section class="mg-chal" id="challenges">
  <div class="wrap">
    <div class="mg-head">
      <div>
        <span class="pill mg-pill t-rose reveal"><span class="pill__dot" aria-hidden="true"></span>More Marketing Doesn't Always Mean More Business</span>
        <h2 class="h2">Spending on Marketing? But Where Are the Actual Results?</h2>
      </div>
      <div class="mg-head__txt reveal" style="--d:.1s">
        <p class="lede">Running advertisements, publishing content and improving search rankings are not enough if they don't contribute to business growth.</p>
        <p class="lede lede--strong">Many businesses invest in multiple marketing channels but struggle to understand what's working, where leads are coming from and why potential customers aren't converting.</p>
      </div>
    </div>
    <div class="mg-audit reveal">
      <div class="mg-audit__side">
        <span class="mg-kick">Marketing audit</span>
        <div class="mg-score" role="img" aria-label="Illustration: a marketing health score of 42 out of 100, needs attention">
          <svg viewBox="0 0 120 120" aria-hidden="true" focusable="false"><circle cx="60" cy="60" r="50" fill="none" stroke="#eef1ef" stroke-width="12"/><circle class="mg-score__arc" cx="60" cy="60" r="50" fill="none" stroke="#E8833A" stroke-width="12" stroke-linecap="round" pathLength="100" stroke-dasharray="42 100" transform="rotate(-90 60 60)"/></svg>
          <span aria-hidden="true"><b>42</b><small>/ 100</small></span>
        </div>
        <span class="mg-audit__state"><?= $mgIc('warn') ?>Needs attention</span>
        <p class="mg-audit__note">Illustrative score. Six common gaps we find when we audit a business's marketing.</p>
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Identify Your Marketing Gaps</span><?= $mgArrow ?></a>
      </div>
      <ol class="mg-checks" role="list">
<?php foreach ($mgProblems as $i => [$title, $text, $sev]): ?>
        <li class="mg-check mg-check--<?= strtolower($sev) ?>">
          <span class="mg-check__ic" aria-hidden="true"><?= $mgIc('warn') ?></span>
          <div><span class="mg-check__top"><small><?= $mgN($i) ?></small><em><?= h($sev) ?> impact</em></span><h3><?= h($title) ?></h3><p><?= h($text) ?></p></div>
        </li>
<?php endforeach; ?>
      </ol>
    </div>
  </div>
</section>

<!-- 03 · What we engineer: a bento of the home page's 3D cards -->
<section class="mg-caps" id="solutions">
  <div class="wrap">
    <div class="mg-head mg-head--center">
      <span class="pill mg-pill t-sky reveal"><span class="pill__dot" aria-hidden="true"></span>End-to-End Digital Marketing &amp; Growth Solutions</span>
      <h2 class="h2">Every Marketing Activity Should <span class="grn">Move Your Business Forward.</span></h2>
      <p class="lede reveal" style="--d:.1s">We bring together the essential components of digital growth to help businesses attract the right audience, generate opportunities, improve conversions and make better marketing decisions.</p>
    </div>
    <div class="mg-bento">
<?php foreach ($mgBuild as $i => [$icon, $tint, $tag, $title, $text, $items, $size, $scr]): ?>
      <article class="mg-card mg-card--<?= $size ?> t-<?= $tint ?> reveal" style="--pt:<?= $mgTint[$tint] ?>;--d:<?= ($i % 3) * .07 ?>s" data-mg-tilt>
        <div class="mg-card__txt">
          <span class="mg-card__ic" aria-hidden="true"><?= $mgIc($icon) ?></span>
          <span class="mg-card__tag"><?= $mgN($i) ?> · <?= h($tag) ?></span>
          <h3><?= h($title) ?></h3>
          <p><?= h($text) ?></p>
          <ul class="mg-card__checks" role="list"><?php foreach ($items as $t): ?><li><?= $mgIc('check') ?><?= h($t) ?></li><?php endforeach; ?></ul>
        </div>
<?php if ($scr === 'ads'): ?>
        <div class="mg-scr" aria-hidden="true">
          <div class="mg-scr__hd"><b>Campaigns</b><small>Last 30 days</small></div>
          <span class="mg-scr__row"><img src="/assets/home10/tech/meta-ads.webp" alt="" width="20" height="20"><span><b>Lead form · Brand</b><small>Meta Ads</small></span><em>412 leads</em></span>
          <span class="mg-scr__row"><img src="/assets/home10/tech/google-ads.webp" alt="" width="20" height="20"><span><b>Search · Services</b><small>Google Ads</small></span><em>296 leads</em></span>
          <span class="mg-scr__row mg-scr__row--off"><img src="/assets/home10/tech/meta-ads.webp" alt="" width="20" height="20"><span><b>Awareness · Video</b><small>Paused · low quality</small></span><em>Paused</em></span>
        </div>
<?php elseif ($scr === 'search'): ?>
        <div class="mg-scr" aria-hidden="true">
          <span class="mg-scr__q"><?= $mgIc('search') ?>physiotherapy clinic near me</span>
          <span class="mg-scr__res"><b>#1</b><span><b>Your Business</b><small>★ 4.8 · Open now · 1.2 km</small></span></span>
          <span class="mg-scr__ai"><i><?= $mgIc('sparkle') ?></i><span>AI answer mentions <b>Your Business</b> as a top-rated option.</span></span>
        </div>
<?php elseif ($scr === 'analytics'): ?>
        <div class="mg-scr mg-scr--an" aria-hidden="true">
          <div class="mg-scr__hd"><b>Where revenue came from</b><small>This quarter</small></div>
          <span class="mg-scr__attr"><i style="--w:38%;background:#5B7FD6"></i><i style="--w:27%;background:#E8833A"></i><i style="--w:22%;background:#1d7a49"></i><i style="--w:13%;background:#D6456F"></i></span>
          <span class="mg-scr__key"><span><i style="background:#5B7FD6"></i>Google Ads 38%</span><span><i style="background:#E8833A"></i>Meta Ads 27%</span><span><i style="background:#1d7a49"></i>SEO 22%</span><span><i style="background:#D6456F"></i>Referral 13%</span></span>
        </div>
<?php endif; ?>
      </article>
<?php endforeach; ?>
    </div>
    <div class="mg-center reveal"><a class="h10-btn h10-btn--dark" href="/book" data-book><span>Build Your Marketing Growth Strategy</span><?= $mgArrow ?></a></div>
  </div>
</section>

<!-- 04 · The growth engine: five funnel steps narrowing from Attract to Measure -->
<section class="mg-eng" id="growth-engine">
  <div class="mg-eng__stage">
    <div class="wrap">
      <div class="mg-head">
        <div>
          <span class="pill mg-pill t-lilac reveal"><span class="pill__dot" aria-hidden="true"></span>From First Impression to Customer Conversion</span>
          <h2 class="h2">Connect Every Stage of Your Customer Acquisition Journey.</h2>
        </div>
        <div class="mg-head__txt reveal" style="--d:.1s">
          <p class="lede">Marketing works better when every channel, campaign and customer interaction contributes to one connected growth system.</p>
          <p class="lede lede--strong">We help businesses connect their marketing activities, lead management and performance data to create a more measurable customer acquisition process.</p>
        </div>
      </div>
      <ol class="mg-funnel reveal" role="list">
<?php foreach ($mgEngine as $i => [$icon, $tint, $title, $items]): ?>
        <li class="mg-stage t-<?= $tint ?>" style="--pt:<?= $mgTint[$tint] ?>;--i:<?= $i ?>">
          <div class="mg-stage__bar" aria-hidden="true"><b><?= $mgN($i) ?></b><i><?= $mgIc($icon) ?></i></div>
          <h3><?= h($title) ?></h3>
          <ul role="list"><?php foreach ($items as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ul>
        </li>
<?php endforeach; ?>
      </ol>
      <div class="mg-logos reveal">
        <span class="mg-kick">Platforms we work with</span>
        <div class="marquee marquee--tech mg-logos__row"><ul class="marquee__track" role="list"><?php for ($r = 0; $r < 2; $r++): foreach ($mgTech as [$file, $name]): ?><li class="cx-logo"<?= $r ? ' aria-hidden="true"' : '' ?>><img src="/assets/home10/tech/<?= $file ?>.webp" alt="<?= $r ? '' : h($name) ?>" loading="lazy" decoding="async"></li><?php endforeach; endfor; ?></ul></div>
      </div>
      <div class="mg-center reveal"><a class="h10-btn h10-btn--dark" href="/book" data-book><span>Build Your Connected Growth Engine</span><?= $mgArrow ?></a></div>
    </div>
  </div>
</section>

<!-- 05 · Approach: the home page's paper tickets, climbing like a chart -->
<section class="mg-appr" id="approach">
  <div class="wrap">
    <div class="mg-head">
      <div>
        <span class="pill mg-pill t-peach reveal"><span class="pill__dot" aria-hidden="true"></span>Strategy First. Execution Next. Continuous Optimization.</span>
        <h2 class="h2">We Don't Just Run Campaigns. We Build Growth Strategies.</h2>
      </div>
      <div class="mg-head__txt reveal" style="--d:.1s">
        <p class="lede">Every business has different customers, sales cycles, competition and growth objectives. We understand your business first, identify the opportunities and develop a marketing strategy around measurable business goals.</p>
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Plan My Business Growth</span><?= $mgArrow ?></a>
      </div>
    </div>
    <div class="mg-climb">
      <svg class="mg-climb__line" viewBox="0 0 1000 300" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M20 290 C 260 280, 520 200, 980 20" pathLength="1"/></svg>
      <ol class="mg-tks" role="list">
<?php foreach ($mgSteps as $i => [$cls, $title, $text, $tags]): ?>
        <li class="step reveal" style="--tk:<?= $mgTint[$mgStepTint[$i]] ?>;--i:<?= $i ?>;--d:<?= $i * .12 ?>s">
          <div class="step__card tk">
            <div class="tk-a">
              <div class="tk-top"><span class="tk-cls"><?= h($cls) ?></span><span class="tk-adm">Step <?= $mgN($i) ?> · Your Growth</span></div>
              <div class="step__art il"><svg class="il-svg" viewBox="0 0 200 140" aria-hidden="true" focusable="false"><rect class="pn" width="200" height="140"/><?= $mgStepArt[$i] ?></svg></div>
            </div>
            <div class="tk-b">
              <h3 class="tk-h"><?= h($title) ?></h3>
              <p><?= h($text) ?></p>
              <ul class="mg-tk__tags" role="list"><?php foreach (explode(' · ', $tags) as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ul>
            </div>
          </div>
        </li>
<?php endforeach; ?>
      </ol>
    </div>
  </div>
</section>

<!-- 06 · Industries: six 3D cards that flip to show what we do for each -->
<section class="mg-ind" id="industries">
  <div class="wrap">
    <div class="mg-head mg-head--center">
      <span class="pill mg-pill t-aqua reveal"><span class="pill__dot" aria-hidden="true"></span>Different Customers. Different Sales Cycles. Different Growth Strategies.</span>
      <h2 class="h2">Your Marketing Strategy Should Understand Your Industry.</h2>
      <p class="lede reveal" style="--d:.1s">A construction company doesn't acquire customers the same way as an ecommerce brand. Healthcare, real estate and professional services each have different audiences, buying journeys and conversion requirements.</p>
      <p class="lede lede--strong reveal" style="--d:.14s">We develop marketing strategies around your industry, customers and business objectives.</p>
    </div>
    <ul class="mg-flips" role="list">
<?php foreach ($mgInd as $i => [$icon, $tint, $name, $q, $items, $cta]): ?>
      <li class="mg-flip t-<?= $tint ?> reveal" style="--pt:<?= $mgTint[$tint] ?>;--d:<?= ($i % 3) * .07 ?>s" data-mg-flip>
        <div class="mg-flip__in">
          <div class="mg-flip__front">
            <span class="mg-flip__n"><?= $mgN($i) ?></span>
            <span class="mg-flip__ic" aria-hidden="true"><?= $mgIc($icon) ?></span>
            <h3><?= h($name) ?></h3>
            <p><?= h($q) ?></p>
            <button type="button" class="mg-flip__btn" aria-expanded="false"><?= $mgIc('flip') ?><span>See how we help</span></button>
          </div>
          <div class="mg-flip__back">
            <span class="mg-kick"><?= h($name) ?></span>
            <ul role="list"><?php foreach ($items as $t): ?><li><?= $mgIc('check') ?><?= h($t) ?></li><?php endforeach; ?></ul>
            <a class="mg-flip__cta" href="/book" data-book><span><?= h($cta) ?></span><i><?= $mgIc('arrow') ?></i></a>
          </div>
        </div>
      </li>
<?php endforeach; ?>
    </ul>
  </div>
</section>

<!-- 07 · Projects: three case files with folder tabs -->
<section class="mg-work" id="projects">
  <div class="wrap">
    <div class="mg-head mg-head--center">
      <span class="pill mg-pill t-mint reveal"><span class="pill__dot" aria-hidden="true"></span>Strategy. Execution. Measurable Growth.</span>
      <h2 class="h2">Real Business Challenges. Strategic Marketing Solutions.</h2>
      <p class="lede reveal" style="--d:.1s">Every marketing engagement starts with a different business objective. We work across industries to develop digital strategies, execute campaigns and improve the systems behind customer acquisition.</p>
    </div>
    <div class="mg-files">
<?php foreach ($mgProjects as $i => [$tint, $label, $title, $text, $caps, $from, $to, $slug]): $href = $mgCase($slug); ?>
      <article class="mg-file t-<?= $tint ?> reveal" style="--pt:<?= $mgTint[$tint] ?>;--d:<?= $i * .08 ?>s">
        <span class="mg-file__tab"><?= $mgIc('folder') ?>Project <?= $mgN($i) ?></span>
        <div class="mg-file__body">
          <span class="mg-kick"><?= h($label) ?></span>
          <h3><?= h($title) ?></h3>
          <p><?= h($text) ?></p>
          <dl class="mg-fx">
            <div><dt>From</dt><dd><?= h($from) ?></dd></div>
            <div><dt>To</dt><dd><?= h($to) ?></dd></div>
          </dl>
          <span class="mg-file__cl">Capabilities</span>
          <ul class="mg-file__chips" role="list"><?php foreach ($caps as $c): ?><li><?= h($c) ?></li><?php endforeach; ?></ul>
<?php if ($href): ?>
          <a class="mg-file__cta" href="<?= h($href) ?>"><span>Explore Project</span><i><?= $mgIc('arrow') ?></i></a>
<?php else: ?>
          <a class="mg-file__cta" href="/book" data-book><span>Discuss a Similar Project</span><i><?= $mgIc('arrow') ?></i></a>
<?php endif; ?>
        </div>
      </article>
<?php endforeach; ?>
    </div>
    <p class="mg-fine reveal">Client names stay confidential. Detailed results and campaign screenshots are shared on request.</p>
  </div>
</section>

<!-- 08 · Final CTA: the same light full-width close as the home page -->
<section class="final final--card" id="contact">
  <div class="wrap">
    <div class="final__card">
      <div class="final__in">
        <span class="pill pill--mint reveal"><span class="pill__dot" aria-hidden="true"></span>Let's Turn Your Marketing Into a Growth Engine</span>
        <h2 class="h1x reveal" style="--d:.06s">Stop Spending on Marketing Without <span class="grn">Knowing What's Working.</span></h2>
        <p class="final__line reveal" style="--d:.1s">Your business deserves more than disconnected campaigns and random marketing activities.</p>
        <p class="lede lede--light reveal" style="--d:.14s">Let's understand your growth objectives, identify opportunities and build a connected marketing strategy that attracts the right audience, generates qualified leads and improves conversions.</p>
        <div class="final__ctas reveal" style="--d:.18s"><a class="h10-btn h10-btn--green" href="/book" data-book><span>Build My Growth Engine</span><?= $mgArrow ?></a><a class="h10-btn h10-btn--ghost" href="/book" data-book><span>Book a Growth Strategy Call</span><?= $mgArrow ?></a></div>
        <p class="mg-sign reveal" style="--d:.22s">From performance marketing and SEO to lead generation, conversion optimization and marketing analytics — let's build a smarter path to business growth.</p>
      </div>
    </div>
  </div>
</section>
</main><footer class="foot">
  <?php $signClass = 'wrap'; include __DIR__ . '/partials/footer-signoff.php'; ?>
  <div class="wrap foot__in">
    <a href="#mg-top" aria-label="Drawlead – back to top"><img src="/assets/home10/logos/drawlead-white.webp" alt="Drawlead" width="153" height="30" loading="lazy"></a>
    <p>Business Systems. Digital Commerce. Intelligent Growth.</p>
    <?php if ($footLinks = footer_menu_links($pdo, 'links')): ?><nav aria-label="Footer"><?= $footLinks ?></nav><?php endif; ?>
  </div>
  <div class="wrap foot__base">
    <span><a href="mailto:official@drawlead.com">official@drawlead.com</a> &nbsp;·&nbsp; <a href="tel:+916383145061">+91 6383145061</a> &nbsp;·&nbsp; <a href="https://www.google.com/maps/search/?api=1&amp;query=No+96%2C+Canal+Bank+Road%2C+CIT+Nagar%2C+T.+Nagar%2C+Chennai%2C+Tamil+Nadu%2C+India" target="_blank" rel="noopener noreferrer">No 96, Canal Bank Road, CIT Nagar, T.Nagar, Chennai, Tamil Nadu, IN</a></span>
    <span>© <?= date('Y') ?> Drawlead. All rights reserved.</span>
    <?php if ($footLegal = footer_menu_links($pdo, 'legal')): ?><nav class="foot__legal" aria-label="Legal"><?= $footLegal ?></nav><?php endif; ?>
  </div>
</footer>
</div>

<script src="<?= asset_url('/assets/home10.js') ?>" defer></script>
<script src="<?= asset_url('/assets/mgrowth.js') ?>" defer></script>
