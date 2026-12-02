<?php
/**
 * Admin → Analytics → Visitor journeys: every visit, one row each — when it
 * started, where it came in, pages, time, scroll depth, clicks, calls to action
 * clicked, how far each form got (not filled / partly / fully filled / sent)
 * and the lead it became. "Journey" shows it page by page. Filters scope the
 * headline numbers, the form funnel and the list alike. CSV export of the list.
 * Data: includes/site-journeys.php (recorded by assets/pulse.js).
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/site-journeys.php';
require_admin();
site_stats_ensure_schema($pdo);

$f = journeys_filters($_GET);
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));

/** This page's URL with the current filters, some of them changed. */
function journeys_url(array $changes = []): string
{
    $keys = ['from', 'to', 'source', 'device', 'form', 'cta', 'lead', 'path', 'visitor', 'session', 'page'];
    $q = array_merge(array_intersect_key($_GET, array_flip($keys)), $changes);
    $q = array_filter($q, fn ($v) => $v !== '' && $v !== null);
    return 'visitors.php' . ($q ? '?' . http_build_query($q) : '');
}

/** Where a visit came from: "Google Search · google.com", "QR & Offline · event-december-2026". */
function journeys_source(array $entry): string
{
    $detail = (string) ($entry['utm_campaign'] ?? '') !== '' ? $entry['utm_campaign'] : (string) ($entry['referrer_host'] ?? '');
    $channel = (string) ($entry['channel'] ?? '') !== '' ? $entry['channel'] : 'Direct';
    return $channel . ($detail !== '' ? ' · ' . $detail : '');
}

/** Who a lead is, and a link to it in Lead Source. */
function journeys_lead_link(array $lead): string
{
    $w = $lead['who'] ?? null;
    $form = $lead['name'] === 'booking' ? 'Calendar booking' : 'WhatsApp chat';
    if (!$w) {
        return h($form) . ' (since deleted)';
    }
    $name = $w['name'] !== '' ? $w['name'] : ($w['phone'] !== '' ? $w['phone'] : $w['email']);
    $q = $w['email'] !== '' ? $w['email'] : ($w['phone'] !== '' ? $w['phone'] : $w['name']);
    return '<a class="row-link" href="leads.php?q=' . h(rawurlencode((string) $q)) . '">' . h((string) $name) . '</a> <span class="t-sub">' . h($form) . '</span>';
}

// ── CSV export: the visits in the filters, up to 5,000 ──
if (($_GET['export'] ?? '') === 'csv') {
    $cell = function ($v): string {
        $v = (string) $v;
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v; // no spreadsheet formulas
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="visitor-journeys-' . $f['from'] . '-to-' . $f['to'] . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Started (IST)', 'Visitor', 'New visitor', 'Entry page', 'Source', 'Device', 'Browser', 'OS', 'Country',
        'Pages', 'Pages visited', 'Time on site (s)', 'Avg scroll %', 'Clicks', 'Calls to action clicked', 'Form', 'Forms detail', 'Lead']);
    foreach (journeys_visits($pdo, $f, 5000) as $v) {
        $e = $v['entry'];
        $forms = array_map(fn ($fm) => $fm['label'] . ': ' . journeys_form_status((int) $fm['stage'], (int) $fm['filled'])[0]
            . (journeys_form_count($fm) !== '' ? ' (' . journeys_form_count($fm) . ')' : ''), $v['forms']);
        $leads = array_map(function ($l) {
            $w = $l['who'];
            return ($l['name'] === 'booking' ? 'Booking' : 'WhatsApp') . ($w ? ': ' . trim($w['name'] . ' ' . $w['email'] . ' ' . $w['phone']) : '');
        }, $v['leads']);
        fputcsv($out, array_map($cell, [
            $v['started'], $v['visitor_id'], $v['is_new'] ? 'Yes' : 'No', $e['path'] ?? '', journeys_source($e),
            $e['device'] ?? '', $e['browser'] ?? '', $e['os'] ?? '', $e['country'] ?? '',
            $v['page_count'], implode(' > ', array_map(fn ($pg) => $pg['path'], $v['pages'])), $v['seconds'], $v['scroll'] ?? '', $v['clicks'],
            implode(' | ', array_map(fn ($c) => $c['label'], $v['ctas'])),
            $v['best_form'] ? journeys_form_status((int) $v['best_form']['stage'], (int) $v['best_form']['filled'])[0] : '',
            implode(' | ', $forms), implode(' | ', $leads),
        ]));
    }
    fclose($out);
    exit;
}

$sum = journeys_summary($pdo, $f);
$pages = max(1, (int) ceil($sum['visits'] / $perPage));
$page = min($page, $pages);
$visits = journeys_visits($pdo, $f, $perPage, ($page - 1) * $perPage);

$now = site_stats_now();
$today = $now->format('Y-m-d');
$ago = fn (int $n): string => $now->modify("-$n days")->format('Y-m-d');
$presets = [
    'Today' => [$today, $today], 'Yesterday' => [$ago(1), $ago(1)], 'Last 7 days' => [$ago(6), $today],
    'Last 30 days' => [$ago(29), $today], 'Last 90 days' => [$ago(89), $today],
];
$filtered = $f['source'] !== '' || $f['device'] !== '' || $f['form'] !== '' || $f['cta'] !== '' || $f['lead'] !== '' || $f['path'] !== '';
$pct = fn (int $n, int $of): string => $of > 0 ? number_format($n / $of * 100, 0) . '%' : '—';

$pageTitle = 'Visitor journeys';
$pageSub = 'Every visit: where it came in, the pages it went through, what was clicked, and how far each form got.';
$activeNav = 'analytics';
include __DIR__ . '/includes/header.php';

/** Bars in a fixed order (the funnel) or ranked (calls to action), each with a hover readout. */
function journeys_bars(array $rows, int $of): string
{
    if (!$rows) {
        return '<div class="seo-empty">Nothing yet in this period.</div>';
    }
    $max = max(1, max(array_column($rows, 1)));
    $html = '<ol class="qc-bars">';
    foreach ($rows as [$name, $value, $sub, $tip]) {
        $html .= '<li class="qc-bar-row" tabindex="0" data-tip-title="' . h($name) . '" data-tip="' . h(json_encode($tip)) . '"'
            . ' aria-label="' . h($name . ': ' . number_format($value)) . '">'
            . '<span class="qc-bar-name"><span class="qc-bar-label">' . h($name) . '</span>' . ($sub !== '' ? '<span class="t-sub">' . h($sub) . '</span>' : '') . '</span>'
            . '<span class="qc-bar-track"><span class="qc-bar-fill" style="width:' . round($value / $max * 100, 2) . '%' . ($value > 0 ? '' : ';min-width:0') . '"></span></span>'
            . '<span class="qc-bar-val">' . number_format($value) . '<span class="qc-bar-share">' . ($of > 0 ? number_format($value / $of * 100, 0) . '%' : '') . '</span></span>'
            . '</li>';
    }
    return $html . '</ol>';
}
?>
<link rel="stylesheet" href="<?= asset_url('/admin/assets/campaigns.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/admin/assets/visitors.css') ?>">

<a class="qc-back" href="analytics.php">← Analytics</a>

<?php if ($f['visitor'] !== '' || $f['session'] !== ''): ?>
<div class="vj-focus">
  <?= $f['session'] !== '' ? 'One visit.' : 'Every visit by visitor <b>' . h(substr($f['visitor'], 0, 6)) . '</b> (' . number_format($sum['visits']) . ').' ?>
  <a href="<?= h(journeys_url(['visitor' => null, 'session' => null, 'page' => null])) ?>">Show all visitors</a>
</div>
<?php endif; ?>

<form method="get" class="vj-filters" aria-label="Filters">
  <?php foreach (['visitor', 'session'] as $k): if ($f[$k] !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= h($f[$k]) ?>"><?php endif; endforeach; ?>
  <div class="field"><label for="vf-from">From</label><input type="date" id="vf-from" name="from" value="<?= h($f['from']) ?>" max="<?= h($today) ?>"></div>
  <div class="field"><label for="vf-to">To</label><input type="date" id="vf-to" name="to" value="<?= h($f['to']) ?>" max="<?= h($today) ?>"></div>
  <div class="field">
    <label for="vf-source">Came from</label>
    <select id="vf-source" name="source">
      <option value="">All sources</option>
      <?php foreach (LEAD_SOURCE_CHANNELS as $c): ?><option<?= $f['source'] === $c ? ' selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="vf-device">Device</label>
    <select id="vf-device" name="device">
      <option value="">All devices</option>
      <?php foreach (JOURNEY_DEVICES as $d): ?><option<?= $f['device'] === $d ? ' selected' : '' ?>><?= h($d) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="vf-form">Form</label>
    <select id="vf-form" name="form">
      <option value="">Any</option>
      <?php foreach (JOURNEY_FORM_FILTERS as $k => $label): ?><option value="<?= h($k) ?>"<?= $f['form'] === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="vf-cta">Call to action</label>
    <select id="vf-cta" name="cta">
      <option value="">Any</option>
      <option value="yes"<?= $f['cta'] === 'yes' ? ' selected' : '' ?>>Clicked one</option>
      <option value="no"<?= $f['cta'] === 'no' ? ' selected' : '' ?>>Clicked none</option>
    </select>
  </div>
  <div class="field">
    <label for="vf-path">Visited page</label>
    <input type="search" id="vf-path" name="path" value="<?= h($f['path']) ?>" placeholder="/digital-commerce">
  </div>
  <label class="vj-check"><input type="checkbox" name="lead" value="yes"<?= $f['lead'] === 'yes' ? ' checked' : '' ?>> Became a lead</label>
  <div class="qc-filter-actions">
    <button type="submit" class="btn btn-primary btn-sm">Apply</button>
    <?php if ($filtered || $f['dated']): ?><a class="btn btn-ghost btn-sm" href="<?= h('visitors.php' . ($f['visitor'] !== '' ? '?visitor=' . $f['visitor'] : '')) ?>">Clear</a><?php endif; ?>
  </div>
</form>
<div class="qc-presets" aria-label="Date range">
  <?php foreach ($presets as $label => [$pFrom, $pTo]): $on = $f['from'] === $pFrom && $f['to'] === $pTo; ?>
  <a class="qc-chip<?= $on ? ' on' : '' ?>" href="<?= h(journeys_url(['from' => $pFrom, 'to' => $pTo, 'page' => null])) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= h($label) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($sum['since'] === '' || $sum['since'] > $f['from']): ?>
<div class="access-note vj-note">
  Scroll depth, clicks, calls to action and forms are recorded <?= $sum['since'] !== '' ? 'from ' . h(date('M j, Y', strtotime($sum['since']))) : 'from the next visit on' ?>.
  Earlier visits show their pages and time only.
</div>
<?php endif; ?>

<div class="qc-kpis">
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($sum['visits']) ?></div><div class="qc-kpi-l">Visits</div><div class="qc-kpi-s"><?= number_format($sum['visitors']) ?> visitor<?= $sum['visitors'] === 1 ? '' : 's' ?></div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $sum['pages'] !== null ? number_format($sum['pages'], 1) : '—' ?></div><div class="qc-kpi-l">Pages per visit</div><div class="qc-kpi-s">&nbsp;</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $sum['seconds'] !== null ? h(journeys_duration((int) round($sum['seconds']))) : '—' ?></div><div class="qc-kpi-l">Time per visit</div><div class="qc-kpi-s">page in view</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $sum['scroll'] !== null ? round($sum['scroll']) . '%' : '—' ?></div><div class="qc-kpi-l">Scroll depth</div><div class="qc-kpi-s">average per page</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $pct($sum['cta_visits'], $sum['visits']) ?></div><div class="qc-kpi-l">Clicked a CTA</div><div class="qc-kpi-s"><?= number_format($sum['cta_visits']) ?> visit<?= $sum['cta_visits'] === 1 ? '' : 's' ?></div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($sum['lead_count']) ?></div><div class="qc-kpi-l">Leads</div><div class="qc-kpi-s">from <?= number_format($sum['leads']) ?> visit<?= $sum['leads'] === 1 ? '' : 's' ?> (<?= $pct($sum['leads'], $sum['visits']) ?>)</div></div>
</div>

<div class="qc-two vj-two">
  <section class="card" aria-labelledby="vj-funnel-title">
    <h2 class="card-title" id="vj-funnel-title">From visit to sent form</h2>
    <div class="card-desc">How many visits got to each step. A visit counts once, at the furthest step of any form.</div>
    <?= journeys_bars(array_map(fn ($r) => [$r[0], $r[1], '', [[number_format($r[1]), 'visits'], [$pct($r[1], $sum['visits']), 'of all visits']]], $sum['funnel']), $sum['visits']) ?>
  </section>
  <section class="card" aria-labelledby="vj-cta-title">
    <h2 class="card-title" id="vj-cta-title">Calls to action clicked</h2>
    <div class="card-desc">Buttons that open the booking form or the chat, call and email links, and other buttons, by where they sit.</div>
    <?= journeys_bars(array_map(fn ($c) => [
        $c['label'] !== '' ? $c['label'] : SITE_CTA_KINDS[$c['name']] ?? $c['name'], (int) $c['clicks'],
        (SITE_CTA_KINDS[$c['name']] ?? $c['name']) . ' · ' . number_format((int) $c['visits']) . ' visit' . ((int) $c['visits'] === 1 ? '' : 's'),
        [[number_format((int) $c['clicks']), 'clicks'], [number_format((int) $c['visits']), 'visits'], [$pct((int) $c['visits'], $sum['visits']), 'of all visits']],
    ], $sum['ctas']), $sum['visits']) ?>
  </section>
</div>

<?php if ($sum['forms']): ?>
<section class="card" aria-labelledby="vj-forms-title">
  <h2 class="card-title" id="vj-forms-title">Forms</h2>
  <div class="card-desc">Visits that opened each form, by how far they got. "Fully filled" means every required field had something in it.</div>
  <div class="table-wrap">
    <table class="qc-num-table">
      <thead><tr><th>Form</th><th>Visits</th><th>Not filled</th><th>Partly filled</th><th>Fully filled, not sent</th><th>Sent</th><th>Sent rate</th></tr></thead>
      <tbody>
        <?php foreach ($sum['forms'] as $fm): ?>
        <tr>
          <td class="t-name"><?= h($fm['label'] !== '' ? $fm['label'] : $fm['name']) ?></td>
          <td><?= number_format($fm['visits']) ?></td>
          <td><a class="row-link" href="<?= h(journeys_url(['form' => 'empty', 'page' => null])) ?>"><?= number_format($fm['empty']) ?></a></td>
          <td><a class="row-link" href="<?= h(journeys_url(['form' => 'partial', 'page' => null])) ?>"><?= number_format($fm['partial']) ?></a></td>
          <td><a class="row-link" href="<?= h(journeys_url(['form' => 'filled', 'page' => null])) ?>"><?= number_format($fm['filled']) ?></a></td>
          <td><a class="row-link" href="<?= h(journeys_url(['form' => 'sent', 'page' => null])) ?>"><?= number_format($fm['sent']) ?></a></td>
          <td><?= $pct($fm['sent'], $fm['visits']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<section class="card" aria-labelledby="vj-list-title">
  <div class="qc-card-head">
    <div>
      <h2 class="card-title" id="vj-list-title">Visits</h2>
      <div class="card-desc" style="margin-bottom:0"><?= number_format($sum['visits']) ?> visit<?= $sum['visits'] === 1 ? '' : 's' ?>, newest first. Times are India time. Open a journey to see it page by page.</div>
    </div>
    <?php if ($visits): ?><a class="btn btn-ghost btn-sm" href="<?= h(journeys_url(['export' => 'csv', 'page' => null])) ?>">Export CSV ↓</a><?php endif; ?>
  </div>

  <?php if (!$visits): ?>
    <div class="seo-empty">No visits match these filters. Visits appear a few seconds after someone opens the site (your own visits while logged in here are not counted).</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="vj-table">
      <thead><tr><th>Started</th><th>Visitor</th><th>Came in on</th><th class="vj-n">Pages</th><th class="vj-n">Time</th><th class="vj-n">Scroll</th><th class="vj-n">Clicks</th><th>Calls to action</th><th>Form</th><th><span class="sr-only">Journey</span></th></tr></thead>
      <tbody>
      <?php foreach ($visits as $i => $v):
        $e = $v['entry'];
        $tpl = 'vj-t-' . $i;
        $best = $v['best_form'];
      ?>
        <tr>
          <td class="vj-nowrap"><?= h(date('M j', strtotime($v['started']))) ?><div class="t-sub"><?= h(date('g:i A', strtotime($v['started']))) ?></div></td>
          <td class="vj-nowrap">
            <span class="badge <?= $v['is_new'] ? 'badge-info' : 'badge-muted' ?>"><?= $v['is_new'] ? 'New' : 'Returning' ?></span>
            <div class="t-sub"><a class="vj-link" href="<?= h(journeys_url(['visitor' => $v['visitor_id'], 'session' => null, 'from' => null, 'to' => null, 'page' => null])) ?>" title="Every visit by this visitor"><?= h(substr($v['visitor_id'], 0, 6)) ?> · <?= h((string) ($e['device'] ?? '')) ?></a></div>
          </td>
          <td class="vj-entry">
            <div class="vj-clip" title="<?= h((string) ($e['path'] ?? '')) ?>"><?= h((string) (($e['title'] ?? '') !== '' ? $e['title'] : ($e['path'] ?? ''))) ?></div>
            <div class="t-sub vj-clip"><?= h((string) ($e['path'] ?? '')) ?> · <?= h(journeys_source($e)) ?></div>
          </td>
          <td class="vj-n"><?= number_format($v['page_count']) ?></td>
          <td class="vj-n"><?= h(journeys_duration($v['seconds'])) ?></td>
          <td class="vj-n"><?= $v['scroll'] !== null ? $v['scroll'] . '%' : '—' ?></td>
          <td class="vj-n"><?= number_format($v['clicks']) ?></td>
          <td>
            <?php if ($v['ctas']): ?>
              <div class="vj-clip vj-cta" title="<?= h(implode("\n", array_map(fn ($c) => $c['label'], $v['ctas']))) ?>"><b><?= count($v['ctas']) ?></b> · <?= h($v['ctas'][0]['label']) ?></div>
            <?php else: ?><span class="t-sub">—</span><?php endif; ?>
          </td>
          <td>
            <?php if ($best): [$label, $class] = journeys_form_status((int) $best['stage'], (int) $best['filled']); ?>
              <span class="badge <?= $class ?>"><?= h($label) ?></span>
              <div class="t-sub vj-clip"><?= h($best['label'] . (journeys_form_count($best) !== '' ? ' · ' . journeys_form_count($best) : '')) ?></div>
            <?php else: ?><span class="t-sub">—</span><?php endif; ?>
            <?php foreach ($v['leads'] as $l): ?><div class="vj-lead">Lead: <?= journeys_lead_link($l) ?></div><?php endforeach; ?>
          </td>
          <td class="vj-nowrap"><button type="button" class="ls-more vj-open" data-vj-open="<?= $tpl ?>" aria-haspopup="dialog">Journey</button>
            <template id="<?= $tpl ?>" data-title="<?= h(date('D, M j, Y · g:i A', strtotime($v['started']))) ?>"
              data-sub="<?= h(($v['is_new'] ? 'New visitor' : 'Returning visitor') . ' ' . substr($v['visitor_id'], 0, 6) . ' · ' . implode(' · ', array_filter([$e['device'] ?? '', $e['browser'] ?? '', $e['os'] ?? '', $e['country'] ?? '']))) ?>">
              <div class="vj-sum">
                <span><b><?= h(journeys_source($e)) ?></b> came in on <?= h((string) ($e['path'] ?? '')) ?></span>
                <span><?= number_format($v['page_count']) ?> page<?= $v['page_count'] === 1 ? '' : 's' ?> · <?= h(journeys_duration($v['seconds'])) ?> · <?= number_format($v['clicks']) ?> click<?= $v['clicks'] === 1 ? '' : 's' ?></span>
                <?php if (($e['utm_source'] ?? '') !== ''): ?><span class="t-sub">utm_source=<?= h($e['utm_source']) ?><?= ($e['utm_medium'] ?? '') !== '' ? ' · utm_medium=' . h($e['utm_medium']) : '' ?></span><?php endif; ?>
              </div>
              <ol class="vj-steps">
                <?php foreach ($v['pages'] as $pg): ?>
                <li class="vj-step">
                  <div class="vj-when"><?= h(date('g:i:s A', strtotime($pg['created_at']))) ?></div>
                  <div class="vj-page">
                    <b><?= h((string) ($pg['title'] !== '' ? $pg['title'] : $pg['path'])) ?></b>
                    <?php if ((int) $pg['is_entry'] === 1): ?><span class="badge badge-info">Entry</span><?php endif; ?>
                    <div class="t-sub vj-path"><?= h((string) $pg['path']) ?></div>
                    <div class="vj-meta"><?= h(journeys_duration((int) $pg['seconds'])) ?> on page · <?= (int) $pg['scroll_pct'] > 0 ? 'scrolled ' . (int) $pg['scroll_pct'] . '%' : 'scroll not recorded' ?> · <?= number_format((int) $pg['clicks']) ?> click<?= (int) $pg['clicks'] === 1 ? '' : 's' ?></div>
                    <?php if ($pg['events']): ?>
                    <ul class="vj-acts">
                      <?php foreach ($pg['events'] as $ev): ?>
                        <?php if ($ev['kind'] === 'cta'): ?>
                          <li class="vj-act vj-act-cta"><span class="vj-tag"><?= h(SITE_CTA_KINDS[$ev['name']] ?? $ev['name']) ?></span> Clicked <b><?= h($ev['label'] !== '' ? $ev['label'] : '(no text)') ?></b><?= $ev['target'] !== '' ? ' <span class="t-sub">→ ' . h($ev['target']) . '</span>' : '' ?></li>
                        <?php elseif ($ev['kind'] === 'form'): [$fl, $fc] = journeys_form_status((int) $ev['stage'], (int) $ev['filled']); ?>
                          <li class="vj-act"><span class="vj-tag">Form</span> <?= h($ev['label'] !== '' ? $ev['label'] : $ev['name']) ?>: <span class="badge <?= $fc ?>"><?= h($fl) ?></span><?= journeys_form_count($ev) !== '' ? ' <span class="t-sub">' . h(journeys_form_count($ev)) . '</span>' : '' ?></li>
                        <?php elseif ($ev['kind'] === 'lead'): $lead = current(array_filter($v['leads'], fn ($l) => $l['label'] === $ev['label'] && $l['name'] === $ev['name'])) ?: $ev + ['who' => null]; ?>
                          <li class="vj-act vj-act-lead"><span class="vj-tag">Lead</span> <?= journeys_lead_link($lead) ?></li>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                  </div>
                </li>
                <?php endforeach; ?>
              </ol>
              <div class="vj-foot-links"><a href="<?= h(journeys_url(['visitor' => $v['visitor_id'], 'session' => null, 'from' => null, 'to' => null, 'page' => null])) ?>">Every visit by this visitor →</a></div>
            </template>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="vj-pager">
    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= h(journeys_url(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
    <span class="t-sub">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= h(journeys_url(['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</section>

<div class="access-note">
  <b>How it's recorded.</b> A <b>visit</b> ends after 30 minutes without a page view; a <b>visitor</b> is one browser. <b>Time</b> counts only while
  the page is on screen. <b>Scroll</b> is how far down each page got. A <b>call to action</b> is a button that opens the booking form or the chat,
  a call or email link, or anything styled as a button. A form is <b>opened</b> when the popup or chat opens (or the form comes on screen),
  <b>clicked in</b> when someone clicks or types in it, <b>partly</b> or <b>fully filled</b> by how many of its required fields have something in them,
  and <b>sent</b> when it goes through. What people type is never recorded, only how many fields are filled. No cookies, no IP addresses,
  and your own visits while logged in here are not counted.
</div>

<?php if ($visits): ?>
<dialog class="media-dialog vj-dialog" id="vjDialog" aria-labelledby="vjDialogTitle">
  <div class="media-dialog-form">
    <div class="media-dialog-head">
      <div><h2 id="vjDialogTitle"></h2><div class="t-sub" data-vj-sub></div></div>
      <button type="button" class="media-dialog-x" data-vj-close aria-label="Close">×</button>
    </div>
    <div class="vj-dialog-body" data-vj-body></div>
  </div>
</dialog>
<?php endif; ?>

<div class="qc-tip" role="tooltip" hidden></div>
<script src="<?= asset_url('/admin/assets/campaigns.js') ?>" defer></script>
<script>
(function () {
  var dialog = document.getElementById('vjDialog');
  if (!dialog) return;
  var body = dialog.querySelector('[data-vj-body]');
  var close = function () { if (typeof dialog.close === 'function') dialog.close(); else dialog.removeAttribute('open'); };
  document.querySelectorAll('[data-vj-open]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tpl = document.getElementById(btn.getAttribute('data-vj-open'));
      if (!tpl) return;
      document.getElementById('vjDialogTitle').textContent = tpl.getAttribute('data-title');
      dialog.querySelector('[data-vj-sub]').textContent = tpl.getAttribute('data-sub');
      body.replaceChildren(tpl.content.cloneNode(true));
      body.scrollTop = 0;
      if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', '');
    });
  });
  dialog.querySelectorAll('[data-vj-close]').forEach(function (b) { b.addEventListener('click', close); });
  dialog.addEventListener('click', function (e) { if (e.target === dialog) close(); });
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
