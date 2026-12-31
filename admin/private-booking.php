<?php
/**
 * Admin → Private Booking: the unlisted booking page (includes/private-booking.php).
 * Three tabs: the bookings it brought in, the UTM tracker (link builder and
 * visits / bookings per link), and the page's content, address and on/off switch.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/private-booking.php';
require_once __DIR__ . '/../includes/os-leads.php'; // os_leads_booking_fields()
require_admin();

$tab = in_array($_GET['tab'] ?? '', ['utm', 'content'], true) ? $_GET['tab'] : 'bookings';
$pb = private_booking_page($pdo);
$error = '';

// ── Save the page content ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $tab = 'content';
    $savedSlug = $pb['slug'];
    $text = fn (string $k, int $max): string => mb_substr(trim(str_replace("\r\n", "\n", is_string($_POST[$k] ?? null) ? $_POST[$k] : '')), 0, $max);

    $pb = [
        'enabled' => isset($_POST['enabled']) ? 1 : 0,
        'slug' => '/' . slugify($text('slug', 100)),
        'big_number' => $text('big_number', 4),
        'big_unit' => $text('big_unit', 10),
        'panel_label' => $text('panel_label', 60),
        'panel_points' => $text('panel_points', 400),
        'title' => $text('title', 120),
        'description' => $text('description', 600),
        'points' => $text('points', 800),
        'cta_text' => $text('cta_text', 60),
        'cal_label' => $text('cal_label', 60),
        'cal_title' => $text('cal_title', 120),
        'cal_text' => $text('cal_text', 400),
        'cal_points' => $text('cal_points', 400),
    ];

    if ($pb['title'] === '' || $pb['cta_text'] === '' || $pb['cal_title'] === '') {
        $error = 'The title, the button text and the calendar heading can’t be empty.';
    } elseif ($pb['slug'] !== $savedSlug || $pb['enabled']) {
        $error = private_booking_slug_error($pdo, $pb['slug']);
    }
    if ($error === '') {
        private_booking_save($pdo, $pb);
        header('Location: private-booking.php?tab=content&saved=1');
        exit;
    }
}

$installError = '';
try {
    private_booking_ensure_tables($pdo);
} catch (Throwable $e) {
    error_log('admin/private-booking.php: ' . $e->getMessage());
    $installError = $e->getMessage();
}

// ── Filters (GET) ──
$validDate = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : '';
$from = $validDate($_GET['from'] ?? '');
$to = $validDate($_GET['to'] ?? '');
$campaign = is_string($_GET['campaign'] ?? null) ? trim(mb_substr($_GET['campaign'], 0, 190)) : '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;

/** This page's URL with the current filters, some of them changed. */
function pb_url(array $changes = []): string
{
    $q = array_merge(array_intersect_key($_GET, array_flip(['tab', 'from', 'to', 'campaign'])), $changes);
    $q = array_filter($q, fn ($v) => is_scalar($v) && (string) $v !== '');
    return 'private-booking.php' . ($q ? '?' . http_build_query($q) : '');
}

/** A booking's phone number and its other answers as [label, value] pairs. */
function pb_answers(PDO $pdo, array $b): array
{
    $bf = os_leads_booking_fields($pdo);
    $phone = '';
    $answers = [];
    foreach (json_decode((string) $b['form_data'], true) ?: [] as $key => $val) {
        $val = is_array($val) ? implode(', ', array_map('strval', $val)) : trim((string) $val);
        if ($val === '' || in_array($key, $bf['skip'], true)) {
            continue;
        }
        if ($phone === '' && in_array($key, $bf['phone'], true)) {
            $phone = $val;
        } else {
            $answers[] = [$bf['labels'][$key] ?? $key, $val];
        }
    }
    return [$phone, $answers];
}

// ── CSV export: the bookings, same filters ──
if ($installError === '' && $tab === 'bookings' && ($_GET['export'] ?? '') === 'csv') {
    $cell = function ($v): string {
        $v = (string) $v;
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v; // no spreadsheet formulas
    };
    $rows = private_booking_rows($pdo, $from, $to, $campaign)['rows'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="private-bookings-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads it right
    $put = fn (array $cells) => fputcsv($out, array_map($cell, $cells), ',', '"', '\\');
    $put(['Received', 'Name', 'Email', 'Phone', 'Call date', 'Call time', 'Status', 'Source',
        'UTM source', 'UTM medium', 'UTM campaign', 'UTM term', 'UTM content', 'Referrer', 'Device', 'Other answers']);
    foreach ($rows as $b) {
        [$phone, $answers] = pb_answers($pdo, $b);
        $put([
            $b['created_at'], $b['name'], $b['email'], $phone, $b['booking_date'], date('g:i A', strtotime($b['booking_time'])), $b['status'],
            $b['channel'], $b['utm_source'], $b['utm_medium'], $b['utm_campaign'], $b['utm_term'], $b['utm_content'], $b['referrer'], $b['device'],
            implode(' | ', array_map(fn ($a) => $a[0] . ': ' . $a[1], $answers)),
        ]);
    }
    fclose($out);
    exit;
}

$publicUrl = site_base_url() . private_booking_page($pdo)['slug']; // the saved address, also while a rejected edit is on screen
$isLive = (bool) private_booking_page($pdo)['enabled'];

$rangeEnd = (string) (get_booking_availability($pdo)['range_end'] ?? '');
$calendarEnded = $rangeEnd !== '' && $rangeEnd < booking_date();

$today = date('Y-m-d');
$presets = [
    'Today'        => [$today, $today],
    'Last 7 days'  => [date('Y-m-d', strtotime('-6 days')), $today],
    'Last 30 days' => [date('Y-m-d', strtotime('-29 days')), $today],
    'Last 90 days' => [date('Y-m-d', strtotime('-89 days')), $today],
    'All time'     => ['', ''],
];

$pageTitle = 'Private Booking';
$pageSub = 'A booking page that only people with its link can find.';
$activeNav = 'private-booking';
include __DIR__ . '/includes/header.php';

/** The date filter shared by the Bookings and UTM Tracker tabs. */
$periodChips = function () use ($presets, $from, $to): void {
    ?>
    <div class="pb-chips">
      <?php foreach ($presets as $label => [$f, $t]): ?>
      <a class="pb-chip<?= $from === $f && $to === $t ? ' on' : '' ?>" href="<?= h(pb_url(['from' => $f, 'to' => $t])) ?>"><?= h($label) ?></a>
      <?php endforeach; ?>
    </div>
    <?php
};
$field = function (string $key, string $label, int $max, string $hint = '', int $rows = 0) use (&$pb): void {
    ?>
    <div class="field">
      <label for="pb-<?= h($key) ?>"><?= h($label) ?></label>
      <?php if ($rows): ?>
      <textarea id="pb-<?= h($key) ?>" name="<?= h($key) ?>" rows="<?= $rows ?>" maxlength="<?= $max ?>"><?= h($pb[$key]) ?></textarea>
      <?php else: ?>
      <input type="text" id="pb-<?= h($key) ?>" name="<?= h($key) ?>" maxlength="<?= $max ?>" value="<?= h($pb[$key]) ?>">
      <?php endif; ?>
      <?php if ($hint !== ''): ?><div class="field-hint"><?= h($hint) ?></div><?php endif; ?>
    </div>
    <?php
};
?>
<link rel="stylesheet" href="<?= asset_url('/admin/assets/private-booking.css') ?>">

<?php if ($error !== ''): ?><div class="alert alert-error"><?= h($error) ?></div><?php endif; ?>
<?php if (isset($_GET['saved']) && $error === ''): ?><div class="alert alert-success">Saved. The page now shows this content.</div><?php endif; ?>
<?php if ($installError !== ''): ?><div class="alert alert-error">The database tables for this page could not be created: <?= h($installError) ?></div><?php endif; ?>
<?php if ($calendarEnded): ?>
<div class="alert alert-error">The booking calendar ended on <?= h(date('M j, Y', strtotime($rangeEnd))) ?>, so visitors can’t pick a date. Extend it in <a href="calendar.php?tab=availability">Calendar → Availability</a>.</div>
<?php endif; ?>

<div class="card pb-link">
  <div class="pb-link-text">
    <div class="card-title">Page link <span class="badge <?= $isLive ? 'badge-published' : 'badge-draft' ?>"><?= $isLive ? 'On' : 'Off' ?></span></div>
    <div class="pb-url"><?= h($publicUrl) ?></div>
    <div class="t-sub"><?= $isLive
        ? 'Not in the menu, the sitemap or search engines. Anyone you send the link to can open it.'
        : 'Switched off: visitors get the “page not found” page. Turn it on under Page Content.' ?></div>
  </div>
  <?php if ($isLive): ?>
  <div class="pb-link-actions">
    <button type="button" class="btn btn-ghost btn-sm" data-pb-copy="<?= h($publicUrl) ?>">Copy link</button>
    <a class="btn btn-ghost btn-sm" href="<?= h($publicUrl) ?>" target="_blank" rel="noopener">Open ↗</a>
  </div>
  <?php endif; ?>
</div>

<nav class="page-tabs pb-tabs" aria-label="Private Booking sections">
  <?php foreach (['bookings' => 'Bookings', 'utm' => 'UTM Tracker', 'content' => 'Page Content'] as $key => $label): ?>
  <a class="page-tab<?= $tab === $key ? ' active' : '' ?>" href="private-booking.php?tab=<?= $key ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($tab === 'bookings' && $installError === ''):
    $result = private_booking_rows($pdo, $from, $to, $campaign, $perPage, ($page - 1) * $perPage);
    $campaigns = private_booking_campaigns($pdo);
    $pages = max(1, (int) ceil($result['total'] / $perPage));
?>
<div class="card">
  <div class="toolbar">
    <div>
      <div class="card-title">Bookings from this page</div>
      <div class="t-sub"><?= $result['total'] ?> booking<?= $result['total'] === 1 ? '' : 's' ?>, newest first. To cancel one, use <a href="calendar.php">Calendar</a>.</div>
    </div>
    <?php if ($result['total']): ?><a class="btn btn-ghost btn-sm" href="<?= h(pb_url(['export' => 'csv'])) ?>">Export CSV ↓</a><?php endif; ?>
  </div>

  <form method="get" class="pb-filters">
    <div class="field"><label for="pb-from">From</label><input type="date" id="pb-from" name="from" value="<?= h($from) ?>"></div>
    <div class="field"><label for="pb-to">To</label><input type="date" id="pb-to" name="to" value="<?= h($to) ?>"></div>
    <div class="field">
      <label for="pb-campaign">UTM campaign</label>
      <select id="pb-campaign" name="campaign">
        <option value="">All campaigns</option>
        <?php foreach ($campaigns as $c): ?>
        <option value="<?= h($c) ?>"<?= mb_strtolower($c) === mb_strtolower($campaign) ? ' selected' : '' ?>><?= h($c) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="pb-filter-actions">
      <button type="submit" class="btn btn-primary btn-sm">Apply</button>
      <?php if ($from || $to || $campaign): ?><a class="btn btn-ghost btn-sm" href="private-booking.php">Clear</a><?php endif; ?>
    </div>
  </form>
  <?php $periodChips(); ?>

  <?php if (!$result['rows']): ?>
  <div class="empty-state"><p><?= $from || $to || $campaign ? 'No bookings match these filters.' : 'No bookings yet. They show up here when someone books from the link above.' ?></p></div>
  <?php else: ?>
  <div class="pb-table-wrap">
  <table class="pb-table">
    <thead><tr><th>Received</th><th>Person</th><th>Call</th><th>Answers</th><th>Came from</th></tr></thead>
    <tbody>
      <?php foreach ($result['rows'] as $b):
        [$phone, $answers] = pb_answers($pdo, $b); ?>
      <tr>
        <td class="pb-nowrap"><?= h(date('M j, Y', strtotime($b['created_at']))) ?><div class="t-sub"><?= h(date('g:i A', strtotime($b['created_at']))) ?></div></td>
        <td>
          <div class="t-name"><?= h($b['name'] ?: '—') ?></div>
          <?php if ($b['email']): ?><div class="t-sub"><a href="mailto:<?= h($b['email']) ?>"><?= h($b['email']) ?></a></div><?php endif; ?>
          <?php if ($phone !== ''): ?><div class="t-sub"><a href="tel:<?= h(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= h($phone) ?></a></div><?php endif; ?>
        </td>
        <td class="pb-nowrap">
          <?= h(date('M j, Y', strtotime($b['booking_date']))) ?>
          <div class="t-sub"><?= h(date('g:i A', strtotime($b['booking_time']))) ?> IST</div>
          <?php if ($b['status'] === 'cancelled'): ?><span class="badge badge-draft">Cancelled</span><?php endif; ?>
        </td>
        <td>
          <?php if (!$answers): ?><span class="t-sub">—</span><?php endif; ?>
          <?php foreach ($answers as [$q, $a]): ?><div class="t-sub"><b><?= h($q) ?>:</b> <?= h($a) ?></div><?php endforeach; ?>
        </td>
        <td>
          <div class="t-name"><?= h($b['channel'] ?: 'Direct') ?></div>
          <?php foreach (PRIVATE_BOOKING_UTM as $k): if ((string) $b[$k] === '') continue; ?>
          <div class="t-sub"><b><?= h(substr($k, 4)) ?>:</b> <?= h($b[$k]) ?></div>
          <?php endforeach; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php if ($pages > 1): ?>
  <div class="pb-pager">
    <?php if ($page > 1): ?><a class="btn btn-ghost btn-sm" href="<?= h(pb_url(['page' => $page - 1])) ?>">← Newer</a><?php endif; ?>
    <span class="t-sub">Page <?= $page ?> of <?= $pages ?></span>
    <?php if ($page < $pages): ?><a class="btn btn-ghost btn-sm" href="<?= h(pb_url(['page' => $page + 1])) ?>">Older →</a><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<?php elseif ($tab === 'utm' && $installError === ''):
    $report = private_booking_utm_report($pdo, $from, $to);
    $rate = fn (int $visits, int $bookings): string => $visits > 0 ? number_format($bookings / $visits * 100, 1) . '%' : '—';
?>
<div class="card" data-pb-builder data-base="<?= h($publicUrl) ?>">
  <div class="card-title">Make a tracking link</div>
  <div class="card-desc">Use a different link for each ad, post or message. Every visit and booking is then counted under its tags below.</div>
  <div class="pb-builder">
    <div class="field">
      <label for="utm-source">Source</label>
      <input type="text" id="utm-source" data-utm="utm_source" list="utm-source-list" maxlength="100" placeholder="instagram">
      <div class="field-hint">Where you share it.</div>
    </div>
    <div class="field">
      <label for="utm-medium">Medium</label>
      <input type="text" id="utm-medium" data-utm="utm_medium" list="utm-medium-list" maxlength="100" placeholder="cpc">
      <div class="field-hint">Use cpc for paid ads.</div>
    </div>
    <div class="field">
      <label for="utm-campaign">Campaign</label>
      <input type="text" id="utm-campaign" data-utm="utm_campaign" maxlength="100" placeholder="january-erp-offer">
      <div class="field-hint">Your name for the campaign.</div>
    </div>
    <div class="field">
      <label for="utm-content">Content (optional)</label>
      <input type="text" id="utm-content" data-utm="utm_content" maxlength="100" placeholder="video-ad-1">
      <div class="field-hint">To tell two ads apart.</div>
    </div>
    <div class="field">
      <label for="utm-term">Term (optional)</label>
      <input type="text" id="utm-term" data-utm="utm_term" maxlength="100" placeholder="erp-software">
      <div class="field-hint">The keyword, for search ads.</div>
    </div>
  </div>
  <datalist id="utm-source-list"><?php foreach (['google', 'facebook', 'instagram', 'linkedin', 'youtube', 'whatsapp', 'newsletter'] as $o): ?><option value="<?= $o ?>"></option><?php endforeach; ?></datalist>
  <datalist id="utm-medium-list"><?php foreach (['cpc', 'social', 'email', 'message', 'referral'] as $o): ?><option value="<?= $o ?>"></option><?php endforeach; ?></datalist>
  <div class="pb-built">
    <label class="sr-only" for="pb-built-url">Tracking link</label>
    <input type="text" id="pb-built-url" readonly value="<?= h($publicUrl) ?>" data-pb-built>
    <button type="button" class="btn btn-primary" data-pb-copy-built>Copy link</button>
  </div>
</div>

<div class="stat-grid pb-stats">
  <div class="stat-card"><div class="stat-v"><?= number_format($report['visits']) ?></div><div class="stat-l">Visits</div></div>
  <div class="stat-card"><div class="stat-v"><?= number_format($report['bookings']) ?></div><div class="stat-l">Bookings</div></div>
  <div class="stat-card"><div class="stat-v"><?= h($rate($report['visits'], $report['bookings'])) ?></div><div class="stat-l">Bookings per visit</div></div>
</div>

<div class="card">
  <div class="card-title">Results by link</div>
  <?php $periodChips(); ?>
  <?php if (!$report['rows']): ?>
  <div class="empty-state"><p><?= $from || $to ? 'No visits in this period.' : 'No visits yet. Share a tracking link and its results show up here.' ?></p></div>
  <?php else: ?>
  <div class="pb-table-wrap">
  <table class="pb-table">
    <thead><tr><th>Source</th><th>Medium</th><th>Campaign</th><th>Content / term</th><th class="pb-num">Visits</th><th class="pb-num">Bookings</th><th class="pb-num">Rate</th></tr></thead>
    <tbody>
      <?php foreach ($report['rows'] as $r): ?>
      <tr>
        <?php if ($r['tagged']): ?>
        <td class="t-name"><?= h($r['utm_source'] ?: '—') ?></td>
        <td><?= h($r['utm_medium'] ?: '—') ?></td>
        <td><?php if ($r['utm_campaign'] !== ''): ?><a class="row-link" href="<?= h(pb_url(['tab' => 'bookings', 'campaign' => $r['utm_campaign']])) ?>" title="See this campaign’s bookings"><?= h($r['utm_campaign']) ?></a><?php else: ?>—<?php endif; ?></td>
        <td><?= h(implode(' / ', array_filter([$r['utm_content'], $r['utm_term']], fn ($v) => $v !== '')) ?: '—') ?></td>
        <?php else: ?>
        <td class="t-name"><?= h($r['channel']) ?></td>
        <td colspan="3" class="t-sub">No UTM tags on the link</td>
        <?php endif; ?>
        <td class="pb-num"><?= number_format($r['visits']) ?></td>
        <td class="pb-num"><?= number_format($r['bookings']) ?></td>
        <td class="pb-num"><?= h($rate($r['visits'], $r['bookings'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
  <div class="access-note">A visit is counted once per browser session for each link. Bots, link previews and your own visits while logged in here aren’t counted. Someone who opens a tagged link and comes back later to book still counts for that link, for 90 days.</div>
</div>

<?php elseif ($tab === 'content'): ?>
<form method="post" action="private-booking.php?tab=content">
  <?= csrf_field() ?>

  <div class="card">
    <div class="card-title">Page</div>
    <label class="checkbox-row pb-toggle">
      <input type="checkbox" name="enabled" <?= $pb['enabled'] ? 'checked' : '' ?>>
      Page is on
    </label>
    <div class="field">
      <label for="pb-slug">Page address</label>
      <div class="pb-slug"><span><?= h(site_base_url()) ?>/</span><input type="text" id="pb-slug" name="slug" maxlength="100" required value="<?= h(ltrim($pb['slug'], '/')) ?>"></div>
      <div class="field-hint">If you change this, links you have already shared stop working.</div>
    </div>
  </div>

  <div class="card">
    <div class="card-title">Card: right side</div>
    <div class="card-desc">The main message and the button.</div>
    <?php
    $field('title', 'Title', 120, 'Also the browser tab title and the link preview in WhatsApp.');
    $field('description', 'Description', 600, '', 4);
    $field('points', 'Points (one per line, up to 6)', 800, '', 5);
    $field('cta_text', 'Button text', 60);
    ?>
  </div>

  <div class="card">
    <div class="card-title">Card: left side</div>
    <div class="card-desc">The green panel with the big number.</div>
    <div class="pb-two">
      <?php
      $field('big_number', 'Big number', 4);
      $field('big_unit', 'Unit next to it', 10);
      ?>
    </div>
    <?php
    $field('panel_label', 'Small heading', 60);
    $field('panel_points', 'Points (one per line, up to 4)', 400, 'Hidden on phones to keep the card short.', 4);
    ?>
  </div>

  <div class="card">
    <div class="card-title">Calendar step</div>
    <div class="card-desc">The text beside the calendar after someone presses the button. The dates, times and form questions are the same as everywhere else on the site and are set in <a href="calendar.php?tab=availability">Calendar</a>.</div>
    <?php
    $field('cal_label', 'Label', 60);
    $field('cal_title', 'Heading', 120);
    $field('cal_text', 'Text', 400, '', 3);
    $field('cal_points', 'Points (one per line, up to 4)', 400, '', 4);
    ?>
  </div>

  <div class="card">
    <button type="submit" class="btn btn-primary">Save page</button>
  </div>
</form>
<?php endif; ?>

<script src="<?= asset_url('/admin/assets/private-booking.js') ?>"></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
