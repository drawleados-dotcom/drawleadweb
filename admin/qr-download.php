<?php
/**
 * Admin → QR Campaigns: download one QR code as PNG (600, 1200 or 2400 px,
 * 300 dpi) or SVG (vector, for print). The code holds the short tracking URL.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/qr-campaigns.php';
require_once __DIR__ . '/../includes/qr-code.php';
require_admin();

$link = qr_ready($pdo) ? qr_link($pdo, (int) ($_GET['id'] ?? 0)) : null;
if (!$link) {
    http_response_code(404);
    die('That QR code no longer exists.');
}
$format = ($_GET['format'] ?? '') === 'svg' ? 'svg' : 'png';
$size = in_array((int) ($_GET['size'] ?? 0), [600, 1200, 2400], true) ? (int) $_GET['size'] : 1200;

$matrix = qr_matrix(qr_short_url((string) $link['code']), 'M');
$name = 'qr-' . (slugify((string) $link['campaign_name']) ?: 'campaign') . '-' . (slugify((string) $link['placement']) ?: $link['code']);

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($format === 'svg') {
    header('Content-Type: image/svg+xml');
    header('Content-Disposition: attachment; filename="' . $name . '.svg"');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . qr_svg($matrix, 1000) . "\n";
} else {
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="' . $name . '-' . $size . 'px.png"');
    echo qr_png($matrix, $size);
}
