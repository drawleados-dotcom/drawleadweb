<?php
/**
 * /insights/{slug}/demo: the uploaded page across the full window, on phones and
 * desktops alike, with a fixed booking bar at the bottom of the window. No site
 * header or footer. The uploaded page itself stays in its sandbox, in the iframe.
 *
 * @var ?array $inRow  null while previewing an upload that isn't saved yet
 * @var string $inPageUrl     @var bool $inPreview
 */
$inTitle = $inRow ? $inRow['title'] : 'this website';
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: ' . ($inPreview ? 'no-store, private' : 'private, no-cache'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#ffffff">
<title><?= h($inTitle) ?> | Drawlead</title>
<link rel="icon" href="/favicon.ico">
<style>
*{box-sizing:border-box;margin:0}
html,body{height:100%;overflow:hidden}
body{position:fixed;inset:0;height:100vh;height:100dvh;background:#fff;
  font:500 13px/1.35 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#0b1511}
.screen{display:flex;flex-direction:column;width:100%;height:100%}
iframe{flex:1;min-height:0;width:100%;border:0;background:#fff}
.bar{flex:none;display:flex;align-items:center;justify-content:space-between;gap:12px;
  padding:11px max(12px,env(safe-area-inset-right)) max(12px,env(safe-area-inset-bottom)) max(16px,env(safe-area-inset-left));background:#fff;border-top:1px solid #dce7e1}
.bar p{min-width:0;color:#54645c}
.bar b{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;overflow-wrap:anywhere;font-size:14px;font-weight:700;color:#0b1511}
.bar a{flex:none;padding:13px 16px;border-radius:999px;background:#0a7244;color:#fff;font-size:14px;font-weight:700;text-decoration:none;white-space:nowrap}
.bar a:hover{background:#085c37}
.bar a:focus-visible{outline:3px solid #35b56f;outline-offset:2px}
@media (min-width:600px){
  .bar{padding-inline:max(28px,env(safe-area-inset-left)) max(28px,env(safe-area-inset-right))}
}
</style>
</head>
<body>
<main class="screen">
<?php // The page's own header already sandboxes it; the attribute is a second lock. Never add allow-same-origin. ?>
<iframe src="<?= h($inPageUrl) ?>" title="<?= h($inTitle) ?>" sandbox="allow-scripts allow-forms allow-popups" allow="autoplay; fullscreen"></iframe>
<div class="bar"><p>Build a website like <b><?= h($inTitle) ?></b></p><a href="/book">Book a consultation</a></div>
</main>
<?php if (!$inPreview): // keeps "came from Instagram" with the lead when they go on to book ?>
<script src="<?= asset_url('/assets/lead-source.js') ?>" defer></script>
<?php endif; ?>
</body>
</html>
