<?php
/**
 * Private booking page (Admin → Private Booking): one unlisted page that shows
 * only the consultation popup card and opens the booking calendar from it.
 *
 * "Private" means unlisted: nothing on the site links to it, it is not in the
 * pages table (so not in the sitemap, the menu editor or Admin → Pages), and it
 * is served with noindex. Anyone who has the URL can open it.
 *
 * - The content, address and on/off switch are one JSON value in the settings
 *   table (PRIVATE_BOOKING_SETTING). index.php serves the page.
 * - Bookings go through the normal booking flow (same calendar, form fields,
 *   emails, Lead Source, Drawlead OS). booking.js also sends origin=private-page,
 *   and api/booking-submit.php then adds a private_booking_leads row, which is
 *   how the admin lists this page's bookings even after its address changes.
 * - UTM tracker: private_booking_visits has one row per browser session and
 *   link. A booking's own UTM tags are in lead_sources, like every other lead.
 *
 * The tables create themselves on first use; the same SQL is in _dev/sql/schema.sql.
 */

require_once __DIR__ . '/qr-campaigns.php'; // qr_is_bot(), qr_is_prefetch()

const PRIVATE_BOOKING_SETTING = 'private_booking_page';
/** Sent by booking.js from this page (data-origin on #booking-modal). */
const PRIVATE_BOOKING_ORIGIN = 'private-page';
const PRIVATE_BOOKING_UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

// ── Content ──

function private_booking_defaults(): array
{
    return [
        'enabled' => 1,
        'slug' => '/strategy-call',
        // the card, left side
        'big_number' => '30',
        'big_unit' => 'Min',
        'panel_label' => 'Free strategy call',
        'panel_points' => "No obligation\nResponse within 24 hours\nBuilt by Drawlead specialists",
        // the card, right side
        'title' => 'Build Your Business OS',
        'description' => 'Book a free 30-minute call with a Drawlead specialist. We map your current workflows and show you exactly what a unified ERP, ecommerce, and marketing system looks like for your business, with no obligation.',
        'points' => "Custom ERP built around your workflows\nEcommerce and marketing systems that connect\nAI automation for repetitive work\nFree, no-obligation consultation",
        'cta_text' => 'Book a Free Consultation',
        // beside the calendar, once the button is pressed
        'cal_label' => 'Free Consultation Call',
        'cal_title' => 'From scattered spreadsheets to one unified board',
        'cal_text' => 'See how Drawlead brings your leads, sales, marketing, and operations out of Excel sheets, WhatsApp chats, and sticky notes — into a single command center.',
        'cal_points' => "30-minute strategy call, 100% free\nNo obligation, no sales pressure\nWalk away with a clear next step",
    ];
}

/** The saved page, with defaults for anything not saved yet. */
function private_booking_page(PDO $pdo): array
{
    $page = private_booking_defaults();
    $saved = json_decode(get_setting($pdo, PRIVATE_BOOKING_SETTING), true);
    foreach (is_array($saved) ? $saved : [] as $k => $v) {
        if (array_key_exists($k, $page) && is_scalar($v)) {
            $page[$k] = $k === 'enabled' ? (int) $v : (string) $v;
        }
    }
    return $page;
}

function private_booking_save(PDO $pdo, array $page): void
{
    $page = array_intersect_key($page, private_booking_defaults());
    set_setting($pdo, PRIVATE_BOOKING_SETTING, json_encode($page, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

/** A textarea's lines as a list, without empty ones. */
function private_booking_lines(string $text, int $max): array
{
    return array_slice(array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== '')), 0, $max);
}

/** Why this address can't be used, or '' when it can. $slug is "/something". */
function private_booking_slug_error(PDO $pdo, string $slug): string
{
    if (strlen($slug) < 2) {
        return 'Enter a page address, e.g. strategy-call.';
    }
    $st = $pdo->prepare('SELECT 1 FROM pages WHERE slug = ?'); // drafts too
    $st->execute([$slug]);
    if ($st->fetchColumn() || seo_path_exists($pdo, $slug) || file_exists(__DIR__ . '/..' . $slug)) {
        return 'The address ' . $slug . ' is already used on this site. Pick another one.';
    }
    if (seo_find_redirect($pdo, $slug)) {
        return 'A redirect in SEO → Redirects already uses ' . $slug . '. Pick another address or remove that redirect.';
    }
    return '';
}

// ── Tables ──

function private_booking_tables_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS private_booking_visits (
            id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            channel        VARCHAR(60)  NOT NULL DEFAULT '',
            utm_source     VARCHAR(190) NOT NULL DEFAULT '',
            utm_medium     VARCHAR(190) NOT NULL DEFAULT '',
            utm_campaign   VARCHAR(190) NOT NULL DEFAULT '',
            utm_term       VARCHAR(190) NOT NULL DEFAULT '',
            utm_content    VARCHAR(190) NOT NULL DEFAULT '',
            click_id       VARCHAR(20)  NOT NULL DEFAULT '',
            referrer       VARCHAR(500) NOT NULL DEFAULT '',
            device         VARCHAR(20)  NOT NULL DEFAULT '',
            KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS private_booking_leads (
            booking_id     INT          NOT NULL PRIMARY KEY,
            created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_private_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

/** Create whatever is missing. Also lead_sources (migration 030), which holds each booking's UTM tags. */
function private_booking_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    if (!migration_table_exists($pdo, 'private_booking_leads') || !migration_table_exists($pdo, 'private_booking_visits')) {
        foreach (private_booking_tables_sql() as $sql) {
            $pdo->exec($sql);
        }
    }
    if (!migration_table_exists($pdo, 'lead_sources')) {
        $pdo->exec(lead_source_table_sql());
    }
    $done = true;
}

// ── Recording ──

/**
 * Count this page view for the UTM tracker: once per browser session for the
 * same link, so a refresh isn't a second visit. Bots, link previews and the
 * site's own logged-in users don't count. Never throws.
 */
function private_booking_record_visit(PDO $pdo): void
{
    if (current_user() !== null || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || qr_is_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) || qr_is_prefetch()) {
        return;
    }
    try {
        $raw = [
            'landing' => (string) ($_SERVER['REQUEST_URI'] ?? '/'),
            'referrer' => $_SERVER['HTTP_REFERER'] ?? '',
        ];
        foreach (PRIVATE_BOOKING_UTM as $k) {
            $raw[$k] = $_GET[$k] ?? '';
        }
        foreach (['gclid', 'gbraid', 'wbraid', 'fbclid', 'msclkid', 'li_fat_id', 'ttclid'] as $k) {
            if (!empty($_GET[$k])) {
                $raw['click_id'] = $k;
                break;
            }
        }
        $t = lead_source_clean_touch($raw);
        $tags = array_map(fn ($k) => $t[$k], PRIVATE_BOOKING_UTM);

        $seen = md5(implode('|', [...$tags, $t['click_id']]));
        if (isset($_SESSION['private_booking_seen'][$seen])) {
            return;
        }
        private_booking_ensure_tables($pdo);
        [$channel] = lead_source_classify($t);
        $pdo->prepare(
            'INSERT INTO private_booking_visits (channel, utm_source, utm_medium, utm_campaign, utm_term, utm_content, click_id, referrer, device)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$channel, ...$tags, $t['click_id'], $t['referrer'], lead_source_device()]);
        $_SESSION['private_booking_seen'][$seen] = 1;
    } catch (Throwable $e) {
        error_log('private_booking_record_visit: ' . $e->getMessage());
    }
}

/** Mark a booking that has just been saved as sent from this page. Never throws: the booking must stand. */
function private_booking_save_lead(PDO $pdo, int $bookingId): void
{
    try {
        private_booking_ensure_tables($pdo);
        $pdo->prepare('INSERT IGNORE INTO private_booking_leads (booking_id) VALUES (?)')->execute([$bookingId]);
    } catch (Throwable $e) {
        error_log('private_booking_save_lead: ' . $e->getMessage());
    }
}

// ── Reports (admin/private-booking.php) ──

/** [conditions, params] limiting $column to the days $from..$to ('' = open). */
function private_booking_period(string $column, string $from, string $to): array
{
    $where = [];
    $params = [];
    if ($from !== '') {
        $where[] = "$column >= ?";
        $params[] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $where[] = "$column < ?";
        $params[] = date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00';
    }
    return [$where, $params];
}

/**
 * This page's bookings with their UTM tags, newest first.
 * Returns ['total' => int, 'rows' => array]. $limit 0 = all of them.
 */
function private_booking_rows(PDO $pdo, string $from, string $to, string $campaign = '', int $limit = 0, int $offset = 0): array
{
    [$where, $params] = private_booking_period('b.created_at', $from, $to);
    if ($campaign !== '') {
        $where[] = 'ls.utm_campaign = ?';
        $params[] = $campaign;
    }
    $sql = "FROM private_booking_leads p
            JOIN bookings b ON b.id = p.booking_id
            LEFT JOIN lead_sources ls ON ls.lead_type = 'booking' AND ls.lead_id = b.id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '');

    $st = $pdo->prepare("SELECT COUNT(*) $sql");
    $st->execute($params);
    $total = (int) $st->fetchColumn();

    $st = $pdo->prepare(
        "SELECT b.id, b.created_at, b.booking_date, b.booking_time, b.name, b.email, b.form_data, b.status,
                ls.channel, ls.utm_source, ls.utm_medium, ls.utm_campaign, ls.utm_term, ls.utm_content,
                ls.referrer, ls.landing_page, ls.device
         $sql ORDER BY b.created_at DESC, b.id DESC" . ($limit > 0 ? ' LIMIT ' . $limit . ' OFFSET ' . max(0, $offset) : '')
    );
    $st->execute($params);
    return ['total' => $total, 'rows' => $st->fetchAll()];
}

/** Campaign names seen on this page's bookings, for the filter. */
function private_booking_campaigns(PDO $pdo): array
{
    return $pdo->query(
        "SELECT DISTINCT ls.utm_campaign FROM private_booking_leads p
         JOIN lead_sources ls ON ls.lead_type = 'booking' AND ls.lead_id = p.booking_id
         WHERE ls.utm_campaign <> '' ORDER BY ls.utm_campaign"
    )->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Visits and bookings for each combination of UTM tags. Traffic without tags
 * is grouped by channel (Direct, Google Search, ...). Most bookings first.
 * Returns ['visits' => int, 'bookings' => int, 'rows' => array].
 */
function private_booking_utm_report(PDO $pdo, string $from, string $to): array
{
    $rows = [];
    $totals = ['visits' => 0, 'bookings' => 0];
    $add = function (array $r, string $what) use (&$rows, &$totals): void {
        $tags = array_map(fn ($k) => (string) ($r[$k] ?? ''), PRIVATE_BOOKING_UTM);
        $tagged = implode('', $tags) !== '';
        $channel = (string) ($r['channel'] ?? '') !== '' ? (string) $r['channel'] : 'Direct';
        $key = mb_strtolower($tagged ? implode("\n", $tags) : 'channel:' . $channel);
        $rows[$key] ??= array_combine(PRIVATE_BOOKING_UTM, $tags) + ['tagged' => $tagged, 'channel' => $channel, 'visits' => 0, 'bookings' => 0];
        $rows[$key][$what] += (int) $r['n'];
        $totals[$what] += (int) $r['n'];
    };
    $cols = fn (string $a) => "$a.channel, $a." . implode(", $a.", PRIVATE_BOOKING_UTM);

    [$where, $params] = private_booking_period('v.created_at', $from, $to);
    $st = $pdo->prepare('SELECT ' . $cols('v') . ', COUNT(*) AS n FROM private_booking_visits v'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY ' . $cols('v'));
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $add($r, 'visits');
    }

    [$where, $params] = private_booking_period('b.created_at', $from, $to);
    $st = $pdo->prepare('SELECT ' . $cols('ls') . ", COUNT(*) AS n FROM private_booking_leads p
        JOIN bookings b ON b.id = p.booking_id
        LEFT JOIN lead_sources ls ON ls.lead_type = 'booking' AND ls.lead_id = b.id"
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY ' . $cols('ls'));
    $st->execute($params);
    foreach ($st->fetchAll() as $r) {
        $add($r, 'bookings');
    }

    $rows = array_values($rows);
    usort($rows, fn ($a, $b) => [$b['bookings'], $b['visits']] <=> [$a['bookings'], $a['visits']]);
    return $totals + ['rows' => $rows];
}
