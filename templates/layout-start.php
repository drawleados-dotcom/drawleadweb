<!DOCTYPE html>
<html lang="<?= h($htmlLang ?? 'en') ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<?php
// Sections below the first screen are skipped until they near the screen
// (content-visibility, assets/home10.css), sized by an estimate until then. A
// visit that opens at a #section, or returns via Back / reload to a scroll
// position, must land on real heights, so for those the skip is switched off
// (html.cv-off) before the first layout.
?>
<script>(function(d){try{var n=performance.getEntriesByType('navigation')[0];if(location.hash.length>1||(n&&n.type!=='navigate'))d.classList.add('cv-off')}catch(e){}})(document.documentElement)</script>
<?php
// Every route in index.php sets $seo before including this file. This
// fallback only protects against a route that forgets to — it should
// never be the only thing that runs in practice.
$seo = $seo ?? [
    'title' => $metaTitle ?? 'Drawlead', 'description' => $metaDescription ?? '',
    'canonical' => '', 'robots_index' => 'index', 'robots_follow' => 'follow',
    'og_title' => '', 'og_description' => '', 'og_image' => '', 'og_type' => 'website', 'schema' => null,
];
// Admin → SEO → Global Settings / Schema fill in defaults, site-wide tags and JSON-LD.
$seoUri = $uri ?? rtrim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
$seoUri = $seoUri === '' ? '/' : $seoUri;
$seo = seo_apply_globals($pdo, $seo, $seoUri);
echo seo_head_tags($seo);
echo seo_extra_head_tags($pdo, $seo, $seoUri);

// Favicon set in Admin → SEO → Global Settings (served from /uploads/media/).
// Without one, the Drawlead mark built by _dev/tools/make-favicons.py is used.
// /favicon.ico is also what browsers fetch on their own, admin pages included.
// Bump ?v= whenever the icons change: browsers hold on to a cached favicon.
$siteFavicon = seo_global($pdo)['favicon'] ?? '';
if (is_string($siteFavicon) && $siteFavicon !== '') {
    $faviconUrl = h($siteFavicon);
    echo '<link rel="icon" href="' . $faviconUrl . '">' . "\n";
    echo '<link rel="apple-touch-icon" href="' . $faviconUrl . '">' . "\n";
} else {
    echo '<link rel="icon" href="/favicon.ico?v=3" sizes="16x16 32x32 48x48">' . "\n";
    echo '<link rel="icon" type="image/png" sizes="192x192" href="/assets/favicon/icon-192.png?v=3">' . "\n";
    echo '<link rel="apple-touch-icon" href="/assets/favicon/apple-touch-icon.png?v=3">' . "\n";
}
?>
<?php
// Inter and Montserrat are served from this site (assets/fonts/, Google Fonts'
// own WOFF2 files; both are SIL Open Font License). One variable-font file per
// family covers every weight. Self-hosted, they come over the page's own
// connection instead of two extra ones to Google. They are not preloaded on
// purpose: on a slow phone a preload competes with the stylesheets, and text
// showed later (measured, Nov 2026). font-display:swap shows the fallback font
// until they arrive. Latin Extended (accented letters) only downloads on pages
// that use those characters. ₹ has its own tiny file per family: the last two
// rules win for that one character, so a price no longer pulls in the 156 KB of
// Latin Extended.
// The Standins show until Inter and Montserrat arrive: Arial (Liberation Sans on
// Linux) scaled to their widths, so text keeps its line breaks and the page does
// not jump at the swap. A page uses them by naming them in its own CSS.
?>
<style>
@font-face{font-family:'Inter';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/inter-latin-ext.woff2) format('woff2');unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C4,U+2113,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:'Inter';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/inter-latin.woff2) format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:'Montserrat';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/montserrat-latin-ext.woff2) format('woff2');unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+0304,U+0308,U+0329,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+20A0-20AB,U+20AD-20C4,U+2113,U+2C60-2C7F,U+A720-A7FF}
@font-face{font-family:'Montserrat';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/montserrat-latin.woff2) format('woff2');unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:'Inter';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/inter-rupee.woff2) format('woff2');unicode-range:U+20B9}
@font-face{font-family:'Montserrat';font-style:normal;font-weight:300 900;font-display:swap;src:url(/assets/fonts/montserrat-rupee.woff2) format('woff2');unicode-range:U+20B9}
@font-face{font-family:'Inter Standin';font-weight:300 500;src:local('Arial'),local('ArialMT'),local('Liberation Sans');size-adjust:107.4%;ascent-override:90.2%;descent-override:22.5%;line-gap-override:0%}
@font-face{font-family:'Inter Standin';font-weight:600 900;src:local('Arial Bold'),local('Arial-BoldMT'),local('Liberation Sans Bold');size-adjust:101.2%;ascent-override:95.7%;descent-override:23.9%;line-gap-override:0%}
@font-face{font-family:'Montserrat Standin';font-weight:300 700;src:local('Arial Bold'),local('Arial-BoldMT'),local('Liberation Sans Bold');size-adjust:109.3%;ascent-override:88.6%;descent-override:23%;line-gap-override:0%}
@font-face{font-family:'Montserrat Standin';font-weight:800 900;src:local('Arial Bold'),local('Arial-BoldMT'),local('Liberation Sans Bold');size-adjust:111.9%;ascent-override:86.5%;descent-override:22.4%;line-gap-override:0%}
</style>
<?php
// Fast start, for pages listed here: the CSS comes inside the HTML (css_tag)
// and Tag Manager, Analytics and Clarity download once the page has loaded (or
// at the first tap, key or scroll, or after 4 s). Far from the server, as in
// Google's PageSpeed test, those files otherwise arrive before the hero and
// hold it back. Their queues exist from the start, so no event is lost.
$fastStart = in_array($page['template'] ?? '', ['digital-commerce', 'ai-automation', 'marketing-growth', 'about-us', 'eight-week-program', 'business-systems', 'home10'], true);
if ($fastStart):
?>
<script>
(function(){
    var q=[],on=false,ev=['pointerdown','keydown','scroll'];
    function go(){
        if(on)return;on=true;
        ev.forEach(function(e){removeEventListener(e,go)});
        q.forEach(function(u){var s=document.createElement('script');s.async=true;s.src=u;document.head.appendChild(s)});
    }
    window.dlTag=function(u){q.push(u)};
    ev.forEach(function(e){addEventListener(e,go,{passive:true})});
    addEventListener('load',function(){setTimeout(go,0)});
    setTimeout(go,4000);
})();
</script>
<?php endif;

$gscTag = get_setting($pdo, 'gsc_verification_tag', '');
if ($gscTag !== '') {
    echo $gscTag . "\n";
}

// Google Tag Manager (Admin → Analytics). The <noscript> half is printed
// right after <body> below. Not in the admin's live page preview either.
$gtmId = get_setting($pdo, 'gtm_container_id', '');
if ($gtmId !== '' && empty($pcPreview)):
?>
<?php if ($fastStart): ?>
<script>window.dataLayer=window.dataLayer||[];dataLayer.push({'gtm.start':new Date().getTime(),event:'gtm.js'});dlTag('https://www.googletagmanager.com/gtm.js?id=<?= h($gtmId) ?>');</script>
<?php else: ?>
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','<?= h($gtmId) ?>');</script>
<?php endif; ?>
<?php endif;

$gaId = get_setting($pdo, 'ga_measurement_id', '');
// The admin's live page preview ($pcPreview, index.php) isn't a real visit.
if ($gaId !== '' && empty($pcPreview)):
?>
<?php if ($fastStart): ?>
<script>dlTag('https://www.googletagmanager.com/gtag/js?id=<?= h($gaId) ?>');</script>
<?php else: ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= h($gaId) ?>"></script>
<?php endif; ?>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', '<?= h($gaId) ?>');
</script>
<?php endif; ?>
<?php
$clarityId = get_setting($pdo, 'clarity_project_id', '');
// Same guard as GA — the admin's live page preview ($pcPreview) isn't a real visit.
if ($clarityId !== '' && empty($pcPreview)):
?>
<?php if ($fastStart): ?>
<script>window.clarity=window.clarity||function(){(clarity.q=clarity.q||[]).push(arguments)};dlTag('https://www.clarity.ms/tag/<?= h($clarityId) ?>');</script>
<?php else: ?>
<script type="text/javascript">
(function(c,l,a,r,i,t,y){
    c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
    t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
    y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);
})(window, document, "clarity", "script", "<?= h($clarityId) ?>");
</script>
<?php endif; ?>
<?php endif; ?>
<?php // Site-wide base styles (it used to be inline, from templates/partials/style.php): a cached file keeps 120 KB out of every page's HTML. ?>
<?= css_tag('/assets/site.css', $fastStart) ?>
<?= css_tag('/assets/palette.css', $fastStart) ?>
<?= css_tag('/assets/site-header.css', $fastStart) ?>
<?= css_tag('/assets/footer-signoff.css', $fastStart) ?>
<?= css_tag('/assets/site-faq.css', $fastStart) ?>
</head>
<body>
<?php if ($gtmId !== '' && empty($pcPreview)): ?>
<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=<?= h($gtmId) ?>" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
<?php endif; ?>
