<?php
/**
 * The public /insights routes. index.php includes this for any path under
 * /insights, after redirects; every branch either sends a page and exits or
 * falls through to index.php's normal 404.
 *
 *   /insights                        the list (?q=, ?category=, ?page=)
 *   /insights/feed.xml               RSS
 *   /insights/{slug}                 one insight
 *   /insights/{slug}/demo            the uploaded page across the full window, with a booking bar
 *   /insights/{slug}/{file}          the uploaded page (index.html) and its files, in their sandbox
 *   /insights/preview/{token}[/…]    the same for a draft, by private link
 */
require_once __DIR__ . '/insights.php';

if (!insights_ready($pdo)) {
    return;
}
insights_publish_due($pdo);

$inPreview = false;
$inRow = null;
$inUpload = null;
$inRest = null;

if ($uri === '/insights/feed.xml') {
    header('Content-Type: application/rss+xml; charset=UTF-8');
    header('Cache-Control: public, max-age=900');
    header_remove('Pragma');
    header_remove('Expires');
    echo insights_rss($pdo);
    exit;
}

if ($uri === '/insights') {
    $str = fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $inQuery = mb_substr($str('q'), 0, 80);
    $inQuery = mb_check_encoding($inQuery, 'UTF-8') ? $inQuery : '';
    $inCategories = insight_public_categories($pdo);
    $inCategory = in_array($str('category'), $inCategories, true) ? $str('category') : '';
    $inPage = max(1, min(100000, (int) ($str('page') ?: 1)));
    $inList = insights_find($pdo, ['status' => 'published', 'category' => $inCategory, 'q' => $inQuery, 'public' => true], $inPage, INSIGHT_PER_PAGE);
    if ($inPage > $inList['pages']) {
        return; // ?page=99: a real 404
    }
    $inLink = function (array $change) use ($inQuery, $inCategory): string {
        $q = array_filter(array_merge(['q' => $inQuery, 'category' => $inCategory, 'page' => ''], $change), fn ($v) => $v !== '' && $v !== 1);
        return '/insights' . ($q ? '?' . http_build_query($q) : '');
    };
    $seo = [
        'title' => ($inCategory !== '' ? $inCategory . ' Insights' : 'Insights: Guides and Live Sample Pages') . ($inPage > 1 ? " (Page $inPage)" : '') . ' | Drawlead',
        'description' => 'Practical articles and live sample product pages from Drawlead, for businesses that want to sell more and run better.',
        'canonical' => site_base_url() . $inLink(['q' => '', 'page' => $inPage]),
        'robots_index' => $inQuery !== '' ? 'noindex' : 'index', 'robots_follow' => 'follow',
        'og_title' => '', 'og_description' => '', 'og_image' => '', 'og_type' => 'website', 'schema' => null,
        'feed' => '/insights/feed.xml',
    ];
    include __DIR__ . '/../templates/layout-start.php';
    include __DIR__ . '/../templates/insights-list-body.php';
    include __DIR__ . '/../templates/layout-end.php';
    exit;
}

if (preg_match('#^/insights/preview/([^/]+)(?:/(.+))?$#', $uri, $m)) {
    $inPreview = true;
    $inRest = $m[2] ?? null;
    $ok = insight_preview_check($pdo, $m[1]);
    if ($ok && $ok[0] === 'i') {
        $inRow = insight_by_id($pdo, (int) $ok[1], true);
    } elseif ($ok) {
        $inUpload = insight_upload($pdo, $ok[1]);
    }
    $inBase = '/insights/preview/' . $m[1];
} elseif (preg_match('#^/insights/([^/]+)(?:/(.+))?$#', $uri, $m)) {
    $inRest = $m[2] ?? null;
    $inRow = insight_public_by_slug($pdo, $m[1]);
    $inBase = '/insights/' . ($inRow['slug'] ?? '');
}

// The uploaded page and its files.
if ($inRest !== null) {
    if ($inRow && $inRow['type'] === 'demo' && $inRow['file_upload_id'] !== null) {
        $inUpload = insight_upload($pdo, $inRow['file_upload_id']);
    }
    if (!$inUpload) {
        dl_start_session(); // index.php skipped it for a file, but this is the normal 404 page, with its booking form
        return;
    }
    if ($inRest === 'demo') {
        if ($inRow && !$inPreview) {
            insight_count_view($pdo, (int) $inRow['id'], 'demo_views');
        }
        $inPageUrl = $inBase . '/' . insight_page_main($inUpload);
        include __DIR__ . '/../templates/insight-demo-frame.php';
        exit;
    }
    insight_serve_file($inUpload, $inRest, $inPreview);
}

if (!$inRow) {
    return;
}

$seo = insight_seo($pdo, $inRow);
$htmlLang = $inRow['language'];
if ($inPreview) {
    $pcPreview = true; // no analytics, popups or view counts, as in the page editor's preview
    $seo['robots_index'] = 'noindex';
    $seo['schema'] = null;
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, private');
} else {
    insight_count_view($pdo, (int) $inRow['id'], 'views');
}
$inMore = $pdo->prepare("SELECT * FROM insights WHERE status = 'published' AND deleted_at IS NULL AND id <> ? ORDER BY (category = ? AND category <> '') DESC, publish_at DESC LIMIT 3");
$inMore->execute([$inRow['id'], $inRow['category']]);
$inMore = $inMore->fetchAll();
include __DIR__ . '/../templates/layout-start.php';
include __DIR__ . '/../templates/insight-body.php';
include __DIR__ . '/../templates/layout-end.php';
exit;
