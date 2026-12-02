<?php
/**
 * Visitor journeys (Admin → Analytics → Visitor journeys, admin/visitors.php):
 * every visit to the site, one row each, with when it started, where it came
 * in, every page it went through (time on page, scroll depth, clicks), the
 * calls to action clicked, how far each form got, and the lead if one was sent.
 *
 * Built from site_hits (one row per page view) and site_events (calls to
 * action, form progress, leads), both recorded by includes/site-stats.php from
 * assets/pulse.js. A visit is pulse.js's session: it ends after 30 minutes
 * without a page view. A visitor is one browser (its random id in localStorage).
 */

require_once __DIR__ . '/site-stats.php';

/** The "Form" filter: key => label. Each visit counts under its furthest form. */
const JOURNEY_FORM_FILTERS = [
    'any'     => 'Used a form',
    'sent'    => 'Sent',
    'filled'  => 'Fully filled, not sent',
    'partial' => 'Partly filled',
    'empty'   => 'Opened or clicked, not filled',
    'none'    => 'No form',
];
const JOURNEY_DEVICES = ['Mobile', 'Desktop', 'Tablet'];

/**
 * Filters from the query string. With no dates, the last 7 days; for one
 * visitor or one visit with no dates, everything kept (400 days).
 */
function journeys_filters(array $get): array
{
    $date = fn ($d): string => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : '';
    $id = fn ($v): string => is_string($v) && preg_match('/^[a-f0-9]{16}$/', $v) ? $v : '';
    $str = fn (string $k, int $max): string => is_string($get[$k] ?? null) ? trim(mb_substr($get[$k], 0, $max)) : '';
    $now = site_stats_now();
    $today = $now->format('Y-m-d');
    $visitor = $id($get['visitor'] ?? null);
    $session = $id($get['session'] ?? null);
    $from = $date($get['from'] ?? '');
    $to = $date($get['to'] ?? '');
    $dated = $from !== '' || $to !== '';
    if (!$dated) {
        $from = $now->modify(($visitor !== '' || $session !== '' ? -SITE_STATS_KEEP_DAYS : -6) . ' days')->format('Y-m-d');
    }
    $from = $from !== '' ? $from : '2000-01-01';
    $to = $to !== '' ? $to : $today;
    if ($from > $to) {
        [$from, $to] = [$to, $from];
    }
    $form = $str('form', 10);
    $device = $str('device', 10);
    return [
        'from' => $from, 'to' => $to, 'dated' => $dated,
        'source' => $str('source', 60),
        'device' => in_array($device, JOURNEY_DEVICES, true) ? $device : '',
        'form' => isset(JOURNEY_FORM_FILTERS[$form]) ? $form : '',
        'cta' => in_array($get['cta'] ?? '', ['yes', 'no'], true) ? $get['cta'] : '',
        'lead' => ($get['lead'] ?? '') === 'yes' ? 'yes' : '',
        'path' => $str('path', 100),
        'visitor' => $visitor, 'session' => $session,
    ];
}

/** WHERE clause and params on site_hits h for the visits in the filters. */
function journeys_where(array $f): array
{
    $w = ['h.day BETWEEN ? AND ?'];
    $p = [$f['from'], $f['to']];
    $add = function (string $sql, array $params = []) use (&$w, &$p): void {
        $w[] = $sql;
        array_push($p, ...$params);
    };
    if ($f['session'] !== '') {
        $add('h.session_id = ?', [$f['session']]);
    }
    if ($f['visitor'] !== '') {
        $add('h.visitor_id = ?', [$f['visitor']]);
    }
    if ($f['device'] !== '') {
        $add('h.device = ?', [$f['device']]);
    }
    if ($f['source'] !== '') {
        $add('h.session_id IN (SELECT session_id FROM site_hits WHERE is_entry = 1 AND channel = ?)', [$f['source']]);
    }
    if ($f['path'] !== '') {
        $add('h.session_id IN (SELECT session_id FROM site_hits WHERE path LIKE ?)', ['%' . addcslashes($f['path'], '%_\\') . '%']);
    }
    if ($f['cta'] !== '') {
        $add('h.session_id ' . ($f['cta'] === 'no' ? 'NOT IN' : 'IN') . " (SELECT session_id FROM site_events WHERE kind = 'cta')");
    }
    if ($f['lead'] === 'yes') {
        $add("h.session_id IN (SELECT session_id FROM site_events WHERE kind = 'lead')");
    }
    $forms = "SELECT session_id FROM site_events WHERE kind = 'form'";
    $having = [
        'sent'    => 'MAX(stage) = 4',
        'filled'  => 'MAX(stage) = 3',
        'partial' => 'MAX(stage) = 2 AND MAX(filled) > 0',
        'empty'   => 'MAX(stage) <= 2 AND MAX(filled) = 0',
    ];
    if ($f['form'] === 'any') {
        $add("h.session_id IN ($forms)");
    } elseif ($f['form'] === 'none') {
        $add("h.session_id NOT IN ($forms)");
    } elseif (isset($having[$f['form']])) {
        $add("h.session_id IN ($forms GROUP BY session_id HAVING " . $having[$f['form']] . ')');
    }
    return [implode(' AND ', $w), $p];
}

/** "Partly filled", "Sent" ... and a badge class, for a form's furthest stage on a visit. */
function journeys_form_status(int $stage, int $filled): array
{
    return match (true) {
        $stage >= 4 => ['Sent', 'badge-published'],
        $stage === 3 => ['Fully filled, not sent', 'badge-draft'],
        $filled > 0 => ['Partly filled', 'badge-draft'],
        $stage === 2 => ['Clicked in, not filled', 'badge-info'],
        default => ['Opened, not filled', 'badge-muted'],
    };
}

/** "2 of 3 fields", "4 answers" (the chat has no fixed number of fields), or ''. */
function journeys_form_count(array $f): string
{
    if ((int) $f['total'] > 0) {
        return (int) $f['filled'] . ' of ' . (int) $f['total'] . ' field' . ((int) $f['total'] === 1 ? '' : 's');
    }
    return (int) $f['filled'] > 0 ? (int) $f['filled'] . ' answer' . ((int) $f['filled'] === 1 ? '' : 's') : '';
}

function journeys_duration(int $s): string
{
    if ($s < 60) {
        return $s . 's';
    }
    if ($s < 3600) {
        return intdiv($s, 60) . 'm ' . ($s % 60) . 's';
    }
    return intdiv($s, 3600) . 'h ' . intdiv($s % 3600, 60) . 'm';
}

function journeys_rows(PDO $pdo, string $sql, array $params): array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/**
 * Visits in the filters, newest first, each with everything the journey shows:
 * pages (in order, with their calls to action, forms and leads), the entry
 * page, totals, the furthest form state and the lead. A visit's pages are all
 * listed even if some fall outside the dates.
 */
function journeys_visits(PDO $pdo, array $f, int $limit, int $offset = 0): array
{
    [$w, $p] = journeys_where($f);
    $limit = max(1, $limit);
    $offset = max(0, $offset);
    $ids = journeys_rows($pdo, "SELECT h.session_id, MIN(h.created_at) AS started FROM site_hits h WHERE $w
                                GROUP BY h.session_id ORDER BY started DESC LIMIT $limit OFFSET $offset", $p);
    if (!$ids) {
        return [];
    }
    $sessions = array_column($ids, 'session_id');
    $in = implode(',', array_fill(0, count($sessions), '?'));

    $visits = [];
    foreach ($sessions as $s) {
        $visits[$s] = ['session_id' => $s, 'pages' => [], 'events' => [], 'forms' => [], 'ctas' => [], 'leads' => []];
    }
    foreach (journeys_rows($pdo, "SELECT pv_id, session_id, visitor_id, is_new_visitor, is_entry, created_at, path, title, seconds, scroll_pct,
                                         clicks, channel, referrer_host, utm_source, utm_medium, utm_campaign, device, browser, os, country
                                  FROM site_hits WHERE session_id IN ($in) ORDER BY created_at, id", $sessions) as $r) {
        $r['events'] = [];
        $visits[$r['session_id']]['pages'][$r['pv_id']] = $r;
    }
    $leadIds = ['booking' => [], 'whatsapp' => []];
    foreach (journeys_rows($pdo, "SELECT pv_id, session_id, created_at, kind, name, label, target, stage, filled, total
                                  FROM site_events WHERE session_id IN ($in)
                                  ORDER BY created_at, CASE kind WHEN 'cta' THEN 0 WHEN 'form' THEN 1 ELSE 2 END, id", $sessions) as $e) {
        $v = &$visits[$e['session_id']];
        if (isset($v['pages'][$e['pv_id']])) {
            $v['pages'][$e['pv_id']]['events'][] = $e;
        }
        if ($e['kind'] === 'cta') {
            $v['ctas'][] = $e;
        } elseif ($e['kind'] === 'form') {
            $old = $v['forms'][$e['name']] ?? null; // the furthest this visit got with each form
            if (!$old || [(int) $e['stage'], (int) $e['filled']] > [(int) $old['stage'], (int) $old['filled']]) {
                $v['forms'][$e['name']] = $e;
            }
        } elseif ($e['kind'] === 'lead' && isset($leadIds[$e['name']])) {
            $leadIds[$e['name']][] = (int) $e['label'];
            $v['leads'][] = $e;
        }
        unset($v);
    }

    // who the leads are: a name or email for a booking, the phone for a chat
    $who = [];
    foreach (['booking' => 'SELECT id, name, email, \'\' AS phone FROM bookings', 'whatsapp' => 'SELECT id, \'\' AS name, \'\' AS email, phone FROM whatsapp_leads'] as $type => $sql) {
        if ($leadIds[$type] && migration_table_exists($pdo, $type === 'booking' ? 'bookings' : 'whatsapp_leads')) {
            foreach (journeys_rows($pdo, "$sql WHERE id IN (" . implode(',', array_fill(0, count($leadIds[$type]), '?')) . ')', $leadIds[$type]) as $l) {
                $who[$type . ':' . $l['id']] = $l;
            }
        }
    }

    foreach ($visits as &$v) {
        $pages = array_values($v['pages']);
        $v['pages'] = $pages;
        $first = $pages[0] ?? [];
        $entry = $first;
        foreach ($pages as $pg) {
            if ((int) $pg['is_entry'] === 1) {
                $entry = $pg;
                break;
            }
        }
        $scrolls = array_filter(array_map(fn ($pg) => (int) $pg['scroll_pct'], $pages));
        $v += [
            'visitor_id' => (string) ($first['visitor_id'] ?? ''),
            'is_new' => (int) ($first['is_new_visitor'] ?? 0) === 1,
            'started' => (string) ($first['created_at'] ?? ''),
            'entry' => $entry,
            'page_count' => count($pages),
            'seconds' => array_sum(array_map(fn ($pg) => (int) $pg['seconds'], $pages)),
            'scroll' => $scrolls ? (int) round(array_sum($scrolls) / count($scrolls)) : null,
            'clicks' => array_sum(array_map(fn ($pg) => (int) $pg['clicks'], $pages)),
        ];
        $best = null;
        foreach ($v['forms'] as $fm) {
            if (!$best || [(int) $fm['stage'], (int) $fm['filled']] > [(int) $best['stage'], (int) $best['filled']]) {
                $best = $fm;
            }
        }
        $v['best_form'] = $best;
        foreach ($v['leads'] as &$l) {
            $l['who'] = $who[$l['name'] . ':' . (int) $l['label']] ?? null;
        }
        unset($l);
    }
    unset($v);
    return array_values($visits);
}

/**
 * The numbers over all visits in the filters: totals and averages, the form
 * funnel (visits reaching each step), each form's outcomes, and the calls to
 * action clicked most.
 */
function journeys_summary(PDO $pdo, array $f): array
{
    [$w, $p] = journeys_where($f);
    $t = journeys_rows($pdo,
        "SELECT COUNT(*) AS visits, COUNT(DISTINCT x.visitor_id) AS visitors, AVG(x.pages) AS pages, AVG(x.secs) AS secs,
                AVG(x.scroll) AS scroll, AVG(x.clicks) AS clicks
         FROM (SELECT h.session_id, MIN(h.visitor_id) AS visitor_id, COUNT(*) AS pages, SUM(h.seconds) AS secs,
                      AVG(NULLIF(h.scroll_pct, 0)) AS scroll, SUM(h.clicks) AS clicks
               FROM site_hits h WHERE $w GROUP BY h.session_id) x", $p)[0];

    $inVisits = "SELECT h.session_id FROM site_hits h WHERE $w";
    $perVisit = [];
    $forms = [];
    $leadCount = 0;
    foreach (journeys_rows($pdo,
        "SELECT e.session_id, e.kind, e.name, MAX(e.label) AS label, MAX(e.stage) AS stage, MAX(e.filled) AS filled, COUNT(*) AS n
         FROM site_events e WHERE e.session_id IN ($inVisits) GROUP BY e.session_id, e.kind, e.name", $p) as $r) {
        $s = &$perVisit[$r['session_id']];
        $s ??= ['cta' => false, 'lead' => false, 'stage' => 0, 'filled' => 0];
        if ($r['kind'] === 'cta') {
            $s['cta'] = true;
        } elseif ($r['kind'] === 'lead') {
            $s['lead'] = true;
            $leadCount += (int) $r['n'];
        } elseif ($r['kind'] === 'form') {
            $stage = (int) $r['stage'];
            $filled = (int) $r['filled'];
            $s['stage'] = max($s['stage'], $stage);
            $s['filled'] = max($s['filled'], $filled);
            $fm = &$forms[$r['name']];
            $fm ??= ['name' => $r['name'], 'label' => (string) $r['label'], 'visits' => 0, 'empty' => 0, 'partial' => 0, 'filled' => 0, 'sent' => 0];
            $fm['visits']++;
            $fm[$stage >= 4 ? 'sent' : ($stage === 3 ? 'filled' : ($filled > 0 ? 'partial' : 'empty'))]++;
            unset($fm);
        }
        unset($s);
    }
    $count = fn (callable $test): int => count(array_filter($perVisit, $test));
    $funnel = [
        ['Visits', (int) $t['visits']],
        ['Clicked a call to action', $count(fn ($s) => $s['cta'])],
        ['Opened a form', $count(fn ($s) => $s['stage'] >= 1)],
        ['Clicked into a form', $count(fn ($s) => $s['stage'] >= 2)],
        ['Filled in part of a form', $count(fn ($s) => $s['filled'] > 0 || $s['stage'] >= 3)],
        ['Filled in a whole form', $count(fn ($s) => $s['stage'] >= 3)],
        ['Sent a form', $count(fn ($s) => $s['stage'] >= 4)],
    ];
    uasort($forms, fn ($a, $b) => $b['visits'] <=> $a['visits']);

    $ctas = journeys_rows($pdo,
        "SELECT e.name, e.label, COUNT(*) AS clicks, COUNT(DISTINCT e.session_id) AS visits
         FROM site_events e WHERE e.kind = 'cta' AND e.session_id IN ($inVisits)
         GROUP BY e.name, e.label ORDER BY clicks DESC, visits DESC LIMIT 10", $p);
    $since = (string) ($pdo->query('SELECT MIN(day) FROM site_events')->fetchColumn() ?: '');

    return [
        'visits' => (int) $t['visits'], 'visitors' => (int) $t['visitors'],
        'pages' => $t['pages'] !== null ? (float) $t['pages'] : null,
        'seconds' => $t['secs'] !== null ? (float) $t['secs'] : null,
        'scroll' => $t['scroll'] !== null ? (float) $t['scroll'] : null,
        'clicks' => $t['clicks'] !== null ? (float) $t['clicks'] : null,
        'cta_visits' => $count(fn ($s) => $s['cta']),
        'leads' => $count(fn ($s) => $s['lead']), 'lead_count' => $leadCount,
        'funnel' => $funnel, 'forms' => array_values($forms), 'ctas' => $ctas, 'since' => $since,
    ];
}
