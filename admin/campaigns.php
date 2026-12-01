<?php
/**
 * Admin → QR Campaigns: every campaign and how its QR codes perform. Filters
 * (dates, campaign, placement) apply to everything on the page: the headline
 * numbers, scans over time, scans by placement and device, the campaign list
 * and the per-placement report (also as CSV). See includes/qr-campaigns.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/qr-campaigns.php';
require_admin();
if (!qr_ready($pdo)) {
    qr_install($pdo);
}

$f = qr_filters($_GET);
$stats = qr_stats($pdo, $f);
$t = $stats['totals'];

/** This page's URL with the current filters, some of them changed. */
function qr_dash_url(array $changes = []): string
{
    $q = array_merge(array_intersect_key($_GET, array_flip(['campaign', 'placement', 'from', 'to'])), $changes);
    $q = array_filter($q, fn ($v) => $v !== '' && $v !== null && $v !== 0 && $v !== '0');
    return 'campaigns.php' . ($q ? '?' . http_build_query($q) : '');
}

$fmtPct = fn (?float $v): string => $v === null ? '—' : number_format($v * 100, 1) . '%';

// ── CSV export: the per-placement report, same filters ──
if (($_GET['export'] ?? '') === 'csv') {
    $cell = function ($v): string {
        $v = (string) $v;
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v; // no spreadsheet formulas
    };
    $period = ($f['from'] !== '' ? $f['from'] : 'start') . '-to-' . ($f['to'] !== '' ? $f['to'] : qr_now()->format('Y-m-d'));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="qr-campaign-report-' . $period . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it right
    fputcsv($out, ['Campaign Name', 'Placement', 'QR Scans', 'Unique Visitors', 'Leads', 'Conversion Rate (%)', 'Tracking URL', 'Status']);
    foreach ($stats['report'] as $r) {
        fputcsv($out, array_map($cell, [
            $r['campaign'], $r['placement'], $r['scans'], $r['uniques'], $r['leads'],
            $r['conversion'] === null ? '' : number_format($r['conversion'] * 100, 1, '.', ''),
            qr_short_url((string) $r['code']), $r['is_active'] && $r['campaign_active'] ? 'Active' : 'Paused',
        ]));
    }
    fclose($out);
    exit;
}

$campaignOptions = $pdo->query('SELECT id, name FROM qr_campaigns ORDER BY created_at DESC, id DESC')->fetchAll();
$placementOptions = array_column($pdo->query('SELECT DISTINCT placement FROM qr_links ORDER BY placement')->fetchAll(), 'placement');
$hasAny = (bool) $campaignOptions;
$filtered = $f['campaign'] > 0 || $f['placement'] !== '' || $f['from'] !== '' || $f['to'] !== '';
// Admin → Lead Source, showing the leads behind a number here (same dates).
$leadsUrl = fn (array $q): string => 'leads.php?' . http_build_query(array_filter($q + ['from' => $f['from'], 'to' => $f['to']], fn ($v) => $v !== ''));

$today = qr_now()->format('Y-m-d');
$daysAgo = fn (int $n): string => qr_now()->modify("-$n days")->format('Y-m-d');
$presets = [
    'Today'        => [$today, $today],
    'Yesterday'    => [$daysAgo(1), $daysAgo(1)],
    'Last 7 days'  => [$daysAgo(6), $today],
    'Last 30 days' => [$daysAgo(29), $today],
    'Last 90 days' => [$daysAgo(89), $today],
    'All time'     => ['', ''],
];
$periodText = $f['from'] === '' && $f['to'] === '' ? 'All time'
    : ($f['from'] === $f['to'] ? date('M j, Y', strtotime($f['from']))
    : ($f['from'] !== '' ? date('M j, Y', strtotime($f['from'])) : 'Start') . ' – ' . ($f['to'] !== '' ? date('M j, Y', strtotime($f['to'])) : 'today'));

$pageFlash = $_SESSION['qr_flash'] ?? null;
unset($_SESSION['qr_flash']);

$pageTitle = 'QR Campaigns';
$pageSub = 'Tracking links and QR codes for events and print, and the leads they bring in.';
$activeNav = 'qr-campaigns';
include __DIR__ . '/includes/header.php';

/** Ranked horizontal bars with a hover/focus readout. $rows: [name, value, sub text, tip rows]. */
function qr_bar_list(array $rows, int $total, string $unit): string
{
    if (!$rows) {
        return '<div class="seo-empty">No scans in this period.</div>';
    }
    $max = max(1, max(array_column($rows, 1)));
    $html = '<ol class="qc-bars">';
    foreach ($rows as [$name, $value, $sub, $tip]) {
        $share = $total > 0 ? $value / $total : 0;
        $html .= '<li class="qc-bar-row" tabindex="0" data-tip-title="' . h($name) . '" data-tip="' . h(json_encode($tip)) . '"'
            . ' aria-label="' . h($name . ': ' . number_format($value) . ' ' . $unit . ', ' . number_format($share * 100, 0) . '%') . '">'
            . '<span class="qc-bar-name"><span class="qc-bar-label">' . h($name) . '</span>'
            . ($sub !== '' ? '<span class="t-sub">' . h($sub) . '</span>' : '') . '</span>'
            . '<span class="qc-bar-track"><span class="qc-bar-fill" style="width:' . round($value / $max * 100, 2) . '%"></span></span>'
            . '<span class="qc-bar-val">' . number_format($value) . '<span class="qc-bar-share">' . number_format($share * 100, 0) . '%</span></span>'
            . '</li>';
    }
    return $html . '</ol>';
}
?>
<link rel="stylesheet" href="<?= asset_url('/admin/assets/campaigns.css') ?>">

<?php if ($pageFlash): ?><div class="alert alert-<?= $pageFlash['ok'] ? 'success' : 'error' ?>"><?= h($pageFlash['msg']) ?></div><?php endif; ?>
<?php if (isset($_GET['missing'])): ?><div class="alert alert-error">That campaign no longer exists.</div><?php endif; ?>

<?php if (!$hasAny): ?>
<section class="card qc-intro">
  <div class="qc-intro-text">
    <h2 class="card-title">Track every QR code you put out there</h2>
    <p class="card-desc">Create a campaign for an event or exhibition, pick where its QR codes will go (brochure, visiting card, banner, TV display ...) and download a separate code for each. Every scan is counted by placement, and when someone who scanned books a call or sends a WhatsApp enquiry, the lead is linked to the code they scanned.</p>
    <ol class="qc-steps">
      <li><b>Create a campaign</b> with its name, landing page and placements.</li>
      <li><b>Download the QR codes</b> as PNG or SVG and send them to print.</li>
      <li><b>Watch the scans and leads</b> come in here, per placement.</li>
    </ol>
    <a class="btn btn-primary" href="campaign-edit.php">New campaign</a>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; return; ?>
<?php endif; ?>

<div class="qc-top">
  <form method="get" class="qc-filters" aria-label="Filters">
    <div class="field">
      <label for="qf-from">From</label>
      <input type="date" id="qf-from" name="from" value="<?= h($f['from']) ?>" max="<?= h($today) ?>">
    </div>
    <div class="field">
      <label for="qf-to">To</label>
      <input type="date" id="qf-to" name="to" value="<?= h($f['to']) ?>" max="<?= h($today) ?>">
    </div>
    <div class="field">
      <label for="qf-campaign">Campaign</label>
      <select id="qf-campaign" name="campaign">
        <option value="">All campaigns</option>
        <?php foreach ($campaignOptions as $c): ?>
        <option value="<?= (int) $c['id'] ?>"<?= $f['campaign'] === (int) $c['id'] ? ' selected' : '' ?>><?= h((string) $c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="qf-placement">Placement</label>
      <select id="qf-placement" name="placement">
        <option value="">All placements</option>
        <?php foreach ($placementOptions as $p): ?>
        <option value="<?= h((string) $p) ?>"<?= $f['placement'] === (string) $p ? ' selected' : '' ?>><?= h((string) $p) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="qc-filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Apply</button>
      <?php if ($filtered): ?><a class="btn btn-ghost btn-sm" href="campaigns.php">Clear</a><?php endif; ?>
    </div>
  </form>
  <a class="btn btn-primary qc-new" href="campaign-edit.php">+ New campaign</a>
</div>
<div class="qc-presets" aria-label="Date range">
  <?php foreach ($presets as $label => [$pFrom, $pTo]): $on = $f['from'] === $pFrom && $f['to'] === $pTo; ?>
  <a class="qc-chip<?= $on ? ' on' : '' ?>" href="<?= h(qr_dash_url(['from' => $pFrom, 'to' => $pTo])) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= h($label) ?></a>
  <?php endforeach; ?>
</div>

<div class="qc-kpis">
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($t['campaigns']) ?></div><div class="qc-kpi-l">Campaigns</div><div class="qc-kpi-s"><?= number_format($t['campaigns_active']) ?> active</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($t['codes']) ?></div><div class="qc-kpi-l">QR codes</div><div class="qc-kpi-s"><?= number_format($t['codes_active']) ?> active</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($t['scans']) ?></div><div class="qc-kpi-l">QR scans</div><div class="qc-kpi-s"><?= h($periodText) ?></div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($t['uniques']) ?></div><div class="qc-kpi-l">Unique visitors</div><div class="qc-kpi-s"><?= $t['scans'] > 0 ? number_format($t['scans'] / max(1, $t['uniques']), 1) . ' scans each' : '&nbsp;' ?></div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($t['leads']) ?></div><div class="qc-kpi-l">Leads</div><div class="qc-kpi-s"><?= $t['leads'] > 0 ? '<a href="' . h($leadsUrl($f['placement'] !== '' ? ['qr' => $f['campaign'] ?: 'any', 'qr_placement' => $f['placement']] : ['qr' => $f['campaign'] ?: 'any'])) . '">See leads →</a>' : 'from QR scans' ?></div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $fmtPct($t['conversion']) ?></div><div class="qc-kpi-l">Conversion rate</div><div class="qc-kpi-s">leads ÷ unique visitors</div></div>
</div>

<?php
// ── Scans over time ──
$tr = $stats['trend'];
$buckets = $tr['buckets'];
$n = count($buckets);
$every = max(1, (int) ceil($n / 8));
$peakKey = null;
foreach ($buckets as $k => $b) {
    if ($b['scans'] > 0 && ($peakKey === null || $b['scans'] > $buckets[$peakKey]['scans'])) {
        $peakKey = $k;
    }
}
$unitText = ['hour' => 'By hour', 'day' => 'By day', 'week' => 'By week (Monday to Sunday)'][$tr['unit']];
?>
<section class="card" aria-labelledby="qc-trend-title">
  <div class="qc-card-head">
    <div>
      <h2 class="card-title" id="qc-trend-title">Scans over time</h2>
      <div class="card-desc" style="margin-bottom:0"><?= h($unitText) ?>, <?= h(date('M j, Y', strtotime($tr['from']))) ?><?= $tr['from'] !== $tr['to'] ? ' – ' . h(date('M j, Y', strtotime($tr['to']))) : '' ?>. Hover a bar for unique visitors and leads.</div>
    </div>
  </div>
  <div class="qc-chart" style="--n:<?= $n ?>">
    <div class="qc-chart-y" aria-hidden="true">
      <?php for ($v = $tr['max']; $v >= 0; $v -= $tr['step']): ?>
      <span style="bottom:<?= round($v / $tr['max'] * 100, 3) ?>%"><?= number_format($v) ?></span>
      <?php endfor; ?>
    </div>
    <div class="qc-chart-plot">
      <div class="qc-chart-grid" aria-hidden="true">
        <?php for ($v = $tr['max']; $v >= 0; $v -= $tr['step']): ?><span style="bottom:<?= round($v / $tr['max'] * 100, 3) ?>%"></span><?php endfor; ?>
      </div>
      <div class="qc-cols" role="group" aria-label="QR scans <?= h(strtolower($unitText)) ?>. Use the arrow keys to read each <?= $tr['unit'] ?>." data-roving>
        <?php $i = 0; foreach ($buckets as $k => $b):
          $tip = [[number_format($b['scans']), 'QR scans'], [number_format($b['uniques']), 'Unique visitors'], [number_format($b['leads']), $b['leads'] === 1 ? 'Lead' : 'Leads']];
        ?>
        <button type="button" class="qc-col" tabindex="<?= $i === 0 ? '0' : '-1' ?>"
          data-tip-title="<?= h($b['tip']) ?>" data-tip="<?= h(json_encode($tip)) ?>"
          aria-label="<?= h($b['tip'] . ': ' . $b['scans'] . ' scans, ' . $b['uniques'] . ' unique visitors, ' . $b['leads'] . ' leads') ?>">
          <span class="qc-col-bar" style="height:<?= round($b['scans'] / $tr['max'] * 100, 3) ?>%<?= $b['scans'] > 0 ? ';min-height:2px' : '' ?>">
            <?php if ($k === $peakKey): ?><span class="qc-col-peak"><?= number_format($b['scans']) ?></span><?php endif; ?>
          </span>
        </button>
        <?php $i++; endforeach; ?>
      </div>
    </div>
    <div class="qc-chart-x" aria-hidden="true">
      <?php $i = 0; foreach ($buckets as $b): // every other label hides on phones (.qc-x-alt) ?><span<?= $i % (2 * $every) === $every ? ' class="qc-x-alt"' : '' ?>><?= $i % $every === 0 ? h($b['label']) : '' ?></span><?php $i++; endforeach; ?>
    </div>
  </div>
  <details class="qc-table-view">
    <summary>Show as table</summary>
    <div class="table-wrap">
      <table class="qc-num-table">
        <thead><tr><th><?= ['hour' => 'Hour', 'day' => 'Day', 'week' => 'Week'][$tr['unit']] ?></th><th>QR scans</th><th>Unique visitors</th><th>Leads</th></tr></thead>
        <tbody>
          <?php foreach ($buckets as $b): ?>
          <tr><td><?= h($b['tip']) ?></td><td><?= number_format($b['scans']) ?></td><td><?= number_format($b['uniques']) ?></td><td><?= number_format($b['leads']) ?></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </details>
</section>

<div class="qc-two">
  <section class="card" aria-labelledby="qc-place-title">
    <h2 class="card-title" id="qc-place-title">Scans by placement</h2>
    <div class="card-desc">Which material people scanned. The same placement name in different campaigns adds up.</div>
    <?= qr_bar_list(array_map(fn ($p) => [
        $p['name'], $p['scans'],
        number_format($p['uniques']) . ' unique · ' . number_format($p['leads']) . ' lead' . ($p['leads'] === 1 ? '' : 's'),
        [[number_format($p['scans']), 'QR scans'], [number_format($p['uniques']), 'Unique visitors'], [number_format($p['leads']), 'Leads'],
         [$fmtPct(qr_conversion($p['leads'], $p['uniques'])), 'Conversion rate']],
    ], $stats['placements']), $t['scans'], 'scans') ?>
  </section>

  <section class="card" aria-labelledby="qc-device-title">
    <h2 class="card-title" id="qc-device-title">Devices</h2>
    <div class="card-desc">What people scanned with.</div>
    <?php $devTotal = array_sum($stats['devices']); ?>
    <?= qr_bar_list(array_map(fn ($name, $v) => [$name, $v, '', [[number_format($v), 'QR scans'], [$devTotal ? number_format($v / $devTotal * 100, 1) . '%' : '—', 'Share of scans']]],
        array_keys($stats['devices']), $stats['devices']), $devTotal, 'scans') ?>
    <?php if ($devTotal): ?>
    <div class="qc-mini-lists">
      <?php foreach (['Browsers' => $stats['browsers'], 'Operating systems' => $stats['os']] as $title => $rows): ?>
      <div>
        <div class="qc-h"><?= h($title) ?></div>
        <dl class="qc-mini">
          <?php foreach ($rows as $name => $v): ?><dt><?= h((string) $name) ?></dt><dd><?= number_format($v / $devTotal * 100, 0) ?>%</dd><?php endforeach; ?>
        </dl>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
</div>

<section class="card" aria-labelledby="qc-camp-title">
  <div class="qc-card-head">
    <div>
      <h2 class="card-title" id="qc-camp-title">Campaign performance</h2>
      <div class="card-desc" style="margin-bottom:0"><?= h($periodText) ?><?= $f['placement'] !== '' ? ', ' . h($f['placement']) . ' only' : '' ?>. Open a campaign to download its QR codes.</div>
    </div>
  </div>
  <div class="table-wrap">
    <table class="qc-num-table">
      <thead><tr><th>Campaign</th><th>QR codes</th><th>QR scans</th><th>Unique visitors</th><th>Leads</th><th>Conversion rate</th><th><span class="sr-only">Open</span></th></tr></thead>
      <tbody>
        <?php foreach ($stats['campaigns'] as $c): ?>
        <tr>
          <td>
            <a class="row-link" href="campaign-edit.php?id=<?= $c['id'] ?>"><?= h((string) $c['name']) ?></a>
            <span class="badge <?= $c['is_active'] ? 'badge-published' : 'badge-muted' ?>" style="margin-left:6px"><?= $c['is_active'] ? 'Active' : 'Paused' ?></span>
            <div class="t-sub"><?= h(qr_utm_value((string) $c['utm_source']) . ' / ' . qr_utm_value((string) $c['utm_medium'])) ?> · created <?= h(date('M j, Y', strtotime((string) $c['created_at']))) ?></div>
          </td>
          <td><?= number_format($c['codes']) ?></td>
          <td><?= number_format($c['scans']) ?></td>
          <td><?= number_format($c['uniques']) ?></td>
          <td><?= $c['leads'] ? '<a class="row-link" href="' . h($leadsUrl($f['placement'] !== '' ? ['qr' => $c['id'], 'qr_placement' => $f['placement']] : ['qr' => $c['id']])) . '">' . number_format($c['leads']) . '</a>' : '0' ?></td>
          <td><?= $fmtPct($c['conversion']) ?></td>
          <td><a class="row-link" href="campaign-edit.php?id=<?= $c['id'] ?>">QR codes →</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card" aria-labelledby="qc-report-title">
  <div class="qc-card-head">
    <div>
      <h2 class="card-title" id="qc-report-title">Campaign report</h2>
      <div class="card-desc" style="margin-bottom:0">Every QR code, <?= h($periodText === 'All time' ? 'all time' : $periodText) ?>.</div>
    </div>
    <?php if ($stats['report']): ?><a class="btn btn-ghost btn-sm" href="<?= h(qr_dash_url(['export' => 'csv'])) ?>">Export CSV ↓</a><?php endif; ?>
  </div>
  <?php if (!$stats['report']): ?>
    <div class="seo-empty">No QR codes match these filters.</div>
  <?php else: ?>
  <div class="table-wrap">
    <table class="qc-num-table qc-report">
      <thead><tr><th>Campaign Name</th><th>Placement</th><th>QR Scans</th><th>Unique Visitors</th><th>Leads</th><th>Conversion Rate</th></tr></thead>
      <tbody>
        <?php $prev = null; foreach ($stats['report'] as $r): $first = $prev !== $r['campaign_id']; $prev = $r['campaign_id']; ?>
        <tr class="<?= $first ? 'qc-group-start' : '' ?>">
          <td><?= $first ? '<a class="row-link" href="campaign-edit.php?id=' . $r['campaign_id'] . '">' . h((string) $r['campaign']) . '</a>' : '<span class="sr-only">' . h((string) $r['campaign']) . '</span>' ?></td>
          <td>
            <a class="row-link" href="campaign-edit.php?id=<?= $r['campaign_id'] ?>#qr-<?= $r['id'] ?>"><?= h((string) $r['placement']) ?></a>
            <?php if (!$r['is_active'] || !$r['campaign_active']): ?><span class="badge badge-muted" style="margin-left:6px">Paused</span><?php endif; ?>
          </td>
          <td><?= number_format($r['scans']) ?></td>
          <td><?= number_format($r['uniques']) ?></td>
          <td><?= $r['leads'] ? '<a class="row-link" href="' . h($leadsUrl(['qr_link' => $r['id']])) . '">' . number_format($r['leads']) . '</a>' : '0' ?></td>
          <td><?= $fmtPct($r['conversion']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr><th scope="row" colspan="2">Total</th><td><?= number_format($t['scans']) ?></td><td><?= number_format($t['uniques']) ?></td><td><?= number_format($t['leads']) ?></td><td><?= $fmtPct($t['conversion']) ?></td></tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</section>

<div class="access-note">
  <b>How it's counted.</b> A <b>scan</b> is each time a QR code is opened. <b>Unique visitors</b> counts each phone once
  (the total can be lower than the rows added up, as one person may scan two placements). A <b>lead</b> is a calendar booking or
  WhatsApp enquiry from someone who scanned the code in the <?= QR_ATTRIBUTION_DAYS ?> days before; if they scanned several, the latest counts.
  Leads are counted on the day they came in. Link previews, bots and your own visits while logged in here are not counted<?= $t['bots'] > 0 ? ' (' . number_format($t['bots']) . ' bot and preview hit' . ($t['bots'] === 1 ? '' : 's') . ' left out in this period)' : '' ?>.
  No IP addresses are stored.
</div>

<div class="qc-tip" role="tooltip" hidden></div>
<script src="<?= asset_url('/admin/assets/campaigns.js') ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
