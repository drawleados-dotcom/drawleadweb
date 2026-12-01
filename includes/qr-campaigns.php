<?php
/**
 * QR Campaigns: tracking links and QR codes for offline marketing (Admin → QR
 * Campaigns). Each campaign (an event, an exhibition) has one QR code per
 * placement (brochure, visiting card, banner, TV display ...).
 *
 * How a scan is tracked:
 *   1. The QR code holds a short link, https://drawlead.com/q/abc234.
 *      index.php hands /q/... to qr_serve() before doing anything else.
 *   2. qr_serve() records the scan (time, placement, device, browser, OS,
 *      referrer) and sends the visitor on with a 302 to the destination page.
 *      The destination gets UTM tags (utm_source, utm_medium, utm_campaign,
 *      utm_content = placement), so Lead Source, the built-in analytics and
 *      Google Analytics all see the campaign. Pages on this site also get
 *      dl_qr=<scan token>.
 *   3. assets/lead-source.js keeps that token in localStorage for
 *      QR_ATTRIBUTION_DAYS and removes it from the address bar. assets/pulse.js
 *      reports it once with the visitor's analytics id, which makes "unique
 *      visitors" exact for visitors who run JavaScript.
 *   4. When the visitor books a call or finishes the WhatsApp chat,
 *      lead_source_save() passes the token to qr_attribute_lead(), which links
 *      the lead to the QR code (qr_leads). Admin → Lead Source shows it.
 *
 * Privacy: no cookies of its own and no IP addresses stored. Unique visitors
 * fall back to visitor_hash, a keyed hash of IP + browser details that changes
 * every day, so it can't follow anyone from one day to the next. Bots and
 * link previews are flagged and left out of the numbers; one visitor's flood
 * of scans stops being recorded after QR_RATE_LIMIT in QR_RATE_WINDOW_MINUTES.
 * Scans are pruned after QR_KEEP_DAYS.
 *
 * The four tables create themselves the first time the admin page opens; the
 * same SQL is in _dev/sql/schema.sql.
 */

require_once __DIR__ . '/site-stats.php'; // site_stats_now(), site_stats_ua()

const QR_PATH_PREFIX = '/q/';
/** Lower case, without 0/o, 1/l/i, so a code read off a print-out can be typed. */
const QR_CODE_ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
const QR_CODE_LENGTH = 6;
const QR_TOKEN_PARAM = 'dl_qr';
/** A lead counts for a QR code when its sender scanned it at most this many days before. */
const QR_ATTRIBUTION_DAYS = 90;
const QR_RATE_WINDOW_MINUTES = 10;
/** Scans recorded per visitor (same IP and browser) in the window; the rest still redirect. */
const QR_RATE_LIMIT = 60;
const QR_KEEP_DAYS = 730;
/** Hosts that are this site, besides the one serving the request. */
const QR_SITE_HOSTS = ['drawlead.com'];

/** Suggestions in the admin forms. Placements are free text; these are one click. */
const QR_PLACEMENTS = ['Brochure', 'Visiting Card', 'Banner', 'TV Display', 'Poster', 'Standee', 'Flyer'];
const QR_SOURCES = ['Event', 'Exhibition', 'Conference', 'Trade Show'];
const QR_MEDIUMS = ['QR', 'Offline', 'Print'];

// ── Tables ──

/** SQL for the module's tables, also in _dev/sql/schema.sql. */
function qr_tables_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS qr_campaigns (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            name          VARCHAR(190) NOT NULL,
            destination   VARCHAR(500) NOT NULL DEFAULT '/',
            utm_source    VARCHAR(100) NOT NULL DEFAULT '',
            utm_medium    VARCHAR(100) NOT NULL DEFAULT '',
            utm_campaign  VARCHAR(100) NOT NULL DEFAULT '',
            notes         TEXT         NULL,
            is_active     TINYINT(1)   NOT NULL DEFAULT 1,
            created_by    INT          NULL,
            created_at    DATETIME     NOT NULL,
            updated_at    DATETIME     NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS qr_links (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            campaign_id   INT          NOT NULL,
            code          VARCHAR(16)  NOT NULL,
            placement     VARCHAR(100) NOT NULL,
            destination   VARCHAR(500) NOT NULL DEFAULT '',
            notes         VARCHAR(500) NOT NULL DEFAULT '',
            is_active     TINYINT(1)   NOT NULL DEFAULT 1,
            created_at    DATETIME     NOT NULL,
            updated_at    DATETIME     NOT NULL,
            UNIQUE KEY uniq_code (code),
            KEY idx_campaign (campaign_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS qr_scans (
            id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            link_id       INT          NOT NULL,
            campaign_id   INT          NOT NULL,
            token         CHAR(16)     NOT NULL,
            created_at    DATETIME     NOT NULL,
            day           DATE         NOT NULL,
            visitor_hash  CHAR(16)     NOT NULL DEFAULT '',
            visitor_id    CHAR(16)     NOT NULL DEFAULT '',
            device        VARCHAR(10)  NOT NULL DEFAULT '',
            browser       VARCHAR(30)  NOT NULL DEFAULT '',
            os            VARCHAR(30)  NOT NULL DEFAULT '',
            referrer      VARCHAR(300) NOT NULL DEFAULT '',
            is_bot        TINYINT(1)   NOT NULL DEFAULT 0,
            UNIQUE KEY uniq_token (token),
            KEY idx_link_day (link_id, day),
            KEY idx_campaign_day (campaign_id, day),
            KEY idx_day (day),
            KEY idx_visitor (visitor_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS qr_leads (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            lead_type     VARCHAR(20)  NOT NULL,
            lead_id       INT          NOT NULL,
            link_id       INT          NOT NULL,
            campaign_id   INT          NOT NULL,
            scan_id       BIGINT UNSIGNED NOT NULL,
            scanned_at    DATETIME     NOT NULL,
            created_at    DATETIME     NOT NULL,
            UNIQUE KEY uniq_lead (lead_type, lead_id),
            KEY idx_link (link_id),
            KEY idx_campaign (campaign_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

/** True once the tables exist (they are created by the admin page). */
function qr_ready(PDO $pdo): bool
{
    static $ready = null;
    return $ready ??= migration_table_exists($pdo, 'qr_leads');
}

function qr_install(PDO $pdo): void
{
    foreach (qr_tables_sql() as $sql) {
        $pdo->exec($sql);
    }
}

function qr_now(): DateTimeImmutable
{
    return site_stats_now(); // India time, like the built-in analytics
}

// ── Links and URLs ──

/**
 * A UTM value from what the admin typed: lower case, spaces and punctuation
 * as hyphens. "Event December 2026" → "event-december-2026", so one campaign
 * never splits into "Event" and "event" in reports.
 */
function qr_utm_value(string $text): string
{
    $v = mb_strtolower(trim($text));
    $v = (string) preg_replace('/[^\p{L}\p{N}._]+/u', '-', $v);
    return mb_substr(trim($v, '-'), 0, 100);
}

/** The tracking URL printed in the QR code. */
function qr_short_url(string $code): string
{
    return site_base_url() . QR_PATH_PREFIX . $code;
}

/** This site's own host names: the one serving the request, drawlead.com, and the old staging address. */
function qr_is_own_host(?string $host): bool
{
    $host = preg_replace('/^www\./', '', strtolower((string) $host));
    if ($host === '') {
        return false;
    }
    $self = preg_replace(['/:\d+$/', '/^www\./'], '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')));
    return $host === $self || in_array($host, QR_SITE_HOSTS, true) || in_array($host, LEAD_SOURCE_OWN_HOSTS, true);
}

/** True for a destination on this site (a path, or a full URL on one of its hosts). */
function qr_destination_is_own(string $url): bool
{
    if (str_starts_with($url, '/')) {
        return !str_starts_with($url, '//');
    }
    return qr_is_own_host(parse_url($url, PHP_URL_HOST));
}

/**
 * Check a destination typed in the admin. Pages on this site are stored as
 * paths (/digital-commerce), so the link keeps working on whichever address
 * serves the site; other sites must be full http(s) addresses.
 * Returns [clean value, error message or ''].
 */
function qr_clean_destination(string $input): array
{
    $v = trim($input);
    $help = 'Enter a page on this site such as / or /digital-commerce, or a full address starting with https://.';
    if ($v === '') {
        return ['', 'Enter where the QR code should take people. ' . $help];
    }
    if (preg_match('/[\s\x00-\x1F\x7F<>"\\\\]/', $v)) {
        return [$v, 'The destination can\'t contain spaces or quotes. ' . $help];
    }
    if (mb_strlen($v) > 500) {
        return [$v, 'The destination is too long (500 characters at most).'];
    }
    if (preg_match('#^(www\.)?[a-z0-9-]+(\.[a-z0-9-]+)+([/?\#]|$)#i', $v)) {
        $v = 'https://' . $v; // "drawlead.com/about-us" typed without https://
    }
    if (str_starts_with($v, '/')) {
        return str_starts_with($v, '//') ? [$v, $help] : [$v, ''];
    }
    if (!preg_match('#^https?://#i', $v) || !filter_var($v, FILTER_VALIDATE_URL)) {
        return [$v, $help];
    }
    if (qr_is_own_host(parse_url($v, PHP_URL_HOST))) {
        $rest = (string) preg_replace('#^https?://[^/?\#]+#i', '', $v);
        return [str_starts_with($rest, '/') ? $rest : '/' . $rest, ''];
    }
    return [$v, ''];
}

/** A short code nobody has yet. */
function qr_new_code(PDO $pdo): string
{
    $max = strlen(QR_CODE_ALPHABET) - 1;
    $check = $pdo->prepare('SELECT 1 FROM qr_links WHERE code = ?');
    for ($try = 0; $try < 25; $try++) {
        $code = '';
        for ($i = 0; $i < QR_CODE_LENGTH; $i++) {
            $code .= QR_CODE_ALPHABET[random_int(0, $max)];
        }
        $check->execute([$code]);
        if (!$check->fetchColumn()) {
            return $code;
        }
    }
    throw new RuntimeException('Could not find a free QR code. Please try again.');
}

/** Add one QR code (placement) to a campaign. Returns the new link id. */
function qr_add_link(PDO $pdo, int $campaignId, string $placement, string $destination = '', string $notes = ''): int
{
    $now = qr_now()->format('Y-m-d H:i:s');
    for ($try = 0; ; $try++) {
        try {
            $pdo->prepare(
                'INSERT INTO qr_links (campaign_id, code, placement, destination, notes, is_active, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, 1, ?, ?)'
            )->execute([$campaignId, qr_new_code($pdo), $placement, $destination, $notes, $now, $now]);
            return (int) $pdo->lastInsertId();
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000' || $try >= 3) { // 23000: another request took the code first
                throw $e;
            }
        }
    }
}

/** A link with its campaign's settings (campaign_* and utm_*), or null. */
function qr_link(PDO $pdo, int $id = 0, string $code = ''): ?array
{
    $st = $pdo->prepare(
        'SELECT l.*, c.name AS campaign_name, c.destination AS campaign_destination, c.utm_source, c.utm_medium,
                c.utm_campaign, c.is_active AS campaign_active
         FROM qr_links l JOIN qr_campaigns c ON c.id = l.campaign_id WHERE ' . ($code !== '' ? 'l.code = ?' : 'l.id = ?')
    );
    $st->execute([$code !== '' ? $code : $id]);
    return $st->fetch() ?: null;
}

function qr_campaign(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM qr_campaigns WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** The QR codes of one campaign, oldest first (the order they were printed in). */
function qr_campaign_links(PDO $pdo, int $campaignId): array
{
    $st = $pdo->prepare('SELECT * FROM qr_links WHERE campaign_id = ? ORDER BY id');
    $st->execute([$campaignId]);
    return $st->fetchAll();
}

/**
 * Where a scan of $link goes: its own destination or the campaign's, with
 * the UTM tags added (replacing any already in it) and, for pages on this
 * site, the scan token that lets a later lead be linked to this QR code.
 */
function qr_destination_url(array $link, string $token = ''): string
{
    $dest = trim((string) ($link['destination'] ?? '')) !== '' ? (string) $link['destination'] : (string) ($link['campaign_destination'] ?? '');
    if ($dest === '') {
        $dest = '/';
    }
    $fragment = '';
    if (($hash = strpos($dest, '#')) !== false) {
        $fragment = substr($dest, $hash);
        $dest = substr($dest, 0, $hash);
    }
    [$base, $query] = array_pad(explode('?', $dest, 2), 2, '');

    $add = [];
    foreach (['utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign', 'utm_content' => 'placement'] as $param => $field) {
        $value = qr_utm_value((string) ($link[$field] ?? ''));
        if ($value !== '') {
            $add[$param] = $value;
        }
    }
    if ($token !== '' && qr_destination_is_own($base)) {
        $add[QR_TOKEN_PARAM] = $token;
    }
    $keep = [];
    foreach ($query === '' ? [] : explode('&', $query) as $pair) {
        if ($pair !== '' && !isset($add[strtolower(rawurldecode(explode('=', $pair, 2)[0]))])) {
            $keep[] = $pair;
        }
    }
    if ($add) {
        $keep[] = http_build_query($add, '', '&', PHP_QUERY_RFC3986);
    }
    return $base . ($keep ? '?' . implode('&', $keep) : '') . $fragment;
}

// ── The scan (index.php → /q/{code}) ──

/**
 * Answer a request for /q/{code}: record the scan and redirect. Returns
 * without output for an unknown code (or before the tables exist), so
 * index.php carries on and shows its 404 page.
 *
 * 302, never cached, so every scan reaches the server and a code switched off
 * in the admin stops at once. A code switched off, or in a paused campaign,
 * sends people to the home page instead and records nothing.
 */
function qr_serve(PDO $pdo, string $code): void
{
    $code = strtolower(trim($code, '/'));
    if (!preg_match('/^[a-z0-9]{4,16}$/', $code)) {
        return;
    }
    try {
        $link = qr_link($pdo, 0, $code);
    } catch (PDOException $e) {
        return; // the tables don't exist yet, so no code does either
    }
    if (!$link) {
        return;
    }
    $isStaff = current_user() !== null; // admins and editors testing their own codes
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Cache-Control: no-store, max-age=0');
    header('X-Robots-Tag: noindex, nofollow');
    if (!(int) $link['is_active'] || !(int) $link['campaign_active']) {
        header('Location: /', true, 302);
        exit;
    }
    $token = '';
    if (!$isStaff) {
        try {
            $token = qr_record_scan($pdo, $link);
        } catch (Throwable $e) {
            error_log('qr_record_scan: ' . $e->getMessage()); // the visitor still gets where they were going
        }
    }
    header('Location: ' . qr_destination_url($link, $token), true, 302);
    exit;
}

/** Crawlers, link previews (WhatsApp, Slack, iMessage ...), uptime checkers and scripts. */
function qr_is_bot(string $ua): bool
{
    return $ua === '' || (bool) preg_match(
        '/bot|crawl|spider|slurp|preview|facebookexternalhit|meta-externalagent|whatsapp|telegram|skypeuri|embedly|'
        . 'headless|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|curl|wget|python|axios|node-fetch|okhttp|'
        . 'go-http-client|libwww|guzzle|scrapy|httpclient|java\/|php\//i',
        $ua
    );
}

/** A browser fetching the link ahead of time, not a person opening it. */
function qr_is_prefetch(): bool
{
    foreach (['HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ'] as $h) {
        if (preg_match('/prefetch|prerender|preview/i', (string) ($_SERVER[$h] ?? ''))) {
            return true;
        }
    }
    return false;
}

/**
 * "h" + 15 hex characters: a keyed hash of the visitor's IP address, browser
 * and language for today. The key is a random secret kept in settings, and the
 * date is part of the hash, so the same person gets a new value every day and
 * the IP can't be recovered from it.
 */
function qr_visitor_hash(PDO $pdo, DateTimeImmutable $now, string $ua): string
{
    $secret = get_setting($pdo, 'qr_hash_secret');
    if ($secret === '') {
        $secret = bin2hex(random_bytes(32));
        set_setting($pdo, 'qr_hash_secret', $secret);
    }
    $forwarded = trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
    $parts = [
        $now->format('Y-m-d'),
        (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $forwarded),
        $ua,
        substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 60),
    ];
    return 'h' . substr(hash_hmac('sha256', implode('|', $parts), $secret), 0, 15);
}

/** The referring page without its query string, which can hold personal data. */
function qr_clean_referrer(string $ref): string
{
    $p = parse_url($ref);
    if (!is_array($p) || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)) {
        return '';
    }
    return mb_substr(strtolower($p['scheme']) . '://' . strtolower($p['host']) . ($p['path'] ?? ''), 0, 300);
}

/**
 * Store one scan. Returns its token for the redirect, or '' when nothing
 * should be linked to it: a bot or link preview (stored, flagged, left out of
 * the numbers), a prefetch or HEAD request, or a visitor over the rate limit
 * (neither stored).
 */
function qr_record_scan(PDO $pdo, array $link): string
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET' || qr_is_prefetch()) {
        return '';
    }
    $ua = mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
    $bot = qr_is_bot($ua);
    $now = qr_now();
    $hash = qr_visitor_hash($pdo, $now, $ua);

    $since = $now->modify('-' . QR_RATE_WINDOW_MINUTES . ' minutes')->format('Y-m-d H:i:s');
    $st = $pdo->prepare('SELECT COUNT(*) FROM qr_scans WHERE visitor_hash = ? AND created_at >= ?');
    $st->execute([$hash, $since]);
    if ((int) $st->fetchColumn() >= QR_RATE_LIMIT) {
        return '';
    }

    [$device, $browser, $os] = site_stats_ua($ua);
    $token = bin2hex(random_bytes(8));
    $pdo->prepare(
        'INSERT INTO qr_scans (link_id, campaign_id, token, created_at, day, visitor_hash, device, browser, os, referrer, is_bot)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        (int) $link['id'], (int) $link['campaign_id'], $token, $now->format('Y-m-d H:i:s'), $now->format('Y-m-d'),
        $hash, $device, $browser, $os, qr_clean_referrer((string) ($_SERVER['HTTP_REFERER'] ?? '')), $bot ? 1 : 0,
    ]);

    if (random_int(1, 500) === 1) {
        try {
            $cutoff = $now->modify('-' . QR_KEEP_DAYS . ' days')->format('Y-m-d');
            $pdo->prepare('DELETE FROM qr_scans WHERE day < ? LIMIT 5000')->execute([$cutoff]);
        } catch (Throwable $e) {
            error_log('qr prune: ' . $e->getMessage());
        }
    }
    return $bot ? '' : $token;
}

/**
 * assets/pulse.js: the first page view after a scan carries its token and the
 * visitor's analytics id, which then stands in for the daily hash in "unique
 * visitors". Only within a day of the scan, and only once per scan.
 */
function qr_link_visitor(PDO $pdo, $token, string $visitorId): void
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{16}$/', $token) || !preg_match('/^[a-f0-9]{16}$/', $visitorId)) {
        return;
    }
    try {
        $since = qr_now()->modify('-1 day')->format('Y-m-d H:i:s');
        $pdo->prepare("UPDATE qr_scans SET visitor_id = ? WHERE token = ? AND visitor_id = '' AND created_at >= ?")
            ->execute([$visitorId, $token, $since]);
    } catch (Throwable $e) {
        // no QR tables yet: nothing to link
    }
}

/**
 * Link a new lead to the QR code its sender scanned. $qr is the `qr` part of
 * the source the forms send ({t: token, ts}, from assets/lead-source.js).
 * Never throws: the lead itself is already saved.
 */
function qr_attribute_lead(PDO $pdo, string $leadType, int $leadId, $qr): void
{
    $token = is_array($qr) ? ($qr['t'] ?? '') : '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{16}$/', $token)) {
        return;
    }
    try {
        $st = $pdo->prepare('SELECT id, link_id, campaign_id, created_at FROM qr_scans WHERE token = ? AND is_bot = 0');
        $st->execute([$token]);
        $scan = $st->fetch();
        $now = qr_now();
        if (!$scan || (string) $scan['created_at'] < $now->modify('-' . QR_ATTRIBUTION_DAYS . ' days')->format('Y-m-d H:i:s')) {
            return;
        }
        $pdo->prepare(
            'INSERT INTO qr_leads (lead_type, lead_id, link_id, campaign_id, scan_id, scanned_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([$leadType, $leadId, (int) $scan['link_id'], (int) $scan['campaign_id'], (int) $scan['id'], (string) $scan['created_at'], $now->format('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        error_log('qr_attribute_lead: ' . $e->getMessage());
    }
}

/** The QR code a lead came through: campaign, placement, scanned_at ... or null. */
function qr_lead_info(PDO $pdo, string $leadType, int $leadId): ?array
{
    try {
        if (!qr_ready($pdo)) {
            return null;
        }
        $st = $pdo->prepare(
            'SELECT c.id AS campaign_id, c.name AS campaign, l.id AS link_id, l.placement, l.code, q.scanned_at
             FROM qr_leads q JOIN qr_links l ON l.id = q.link_id JOIN qr_campaigns c ON c.id = q.campaign_id
             WHERE q.lead_type = ? AND q.lead_id = ?'
        );
        $st->execute([$leadType, $leadId]);
        return $st->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

// ── Reports (admin/campaigns.php, admin/campaign-edit.php) ──

/** Filters from the query string: campaign id, placement name, from/to dates (Y-m-d). */
function qr_filters(array $get): array
{
    $date = fn ($d): string => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : '';
    $from = $date($get['from'] ?? '');
    $to = $date($get['to'] ?? '');
    if ($from !== '' && $to !== '' && $from > $to) {
        [$from, $to] = [$to, $from];
    }
    $placement = is_string($get['placement'] ?? null) ? trim(mb_substr($get['placement'], 0, 100)) : '';
    return ['campaign' => max(0, (int) ($get['campaign'] ?? 0)), 'placement' => $placement, 'from' => $from, 'to' => $to];
}

/** One id per visitor: the analytics id when the landing page reported it, else the daily hash. */
function qr_visitor_key_sql(string $alias = 's'): string
{
    return "CASE WHEN $alias.visitor_id <> '' THEN $alias.visitor_id ELSE $alias.visitor_hash END";
}

/** WHERE clause and params for the scans in the filters. */
function qr_scan_where(array $f, bool $bots = false): array
{
    $w = ['s.is_bot = ' . ($bots ? 1 : 0)];
    $p = [];
    if ($f['from'] !== '') {
        $w[] = 's.day >= ?';
        $p[] = $f['from'];
    }
    if ($f['to'] !== '') {
        $w[] = 's.day <= ?';
        $p[] = $f['to'];
    }
    if ($f['campaign'] > 0) {
        $w[] = 's.campaign_id = ?';
        $p[] = $f['campaign'];
    }
    if ($f['placement'] !== '') {
        $w[] = 's.link_id IN (SELECT id FROM qr_links WHERE placement = ?)';
        $p[] = $f['placement'];
    }
    return [implode(' AND ', $w), $p];
}

/** WHERE clause and params for the leads in the filters (by the day the lead came in). */
function qr_lead_where(array $f): array
{
    $w = ['1 = 1'];
    $p = [];
    if ($f['from'] !== '') {
        $w[] = 'q.created_at >= ?';
        $p[] = $f['from'] . ' 00:00:00';
    }
    if ($f['to'] !== '') {
        $w[] = 'q.created_at < ?';
        $p[] = date('Y-m-d', strtotime($f['to'] . ' +1 day')) . ' 00:00:00';
    }
    if ($f['campaign'] > 0) {
        $w[] = 'q.campaign_id = ?';
        $p[] = $f['campaign'];
    }
    if ($f['placement'] !== '') {
        $w[] = 'q.link_id IN (SELECT id FROM qr_links WHERE placement = ?)';
        $p[] = $f['placement'];
    }
    return [implode(' AND ', $w), $p];
}

function qr_rows(PDO $pdo, string $sql, array $params): array
{
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Leads ÷ unique visitors, as a fraction; null when nobody scanned. */
function qr_conversion(int $leads, int $uniques): ?float
{
    return $uniques > 0 ? $leads / $uniques : null;
}

/**
 * Everything the dashboard shows for the filters: totals, the trend, scans by
 * placement and device, one row per campaign, and one row per QR code (the
 * report). Every part uses the same filters, so the numbers agree.
 */
function qr_stats(PDO $pdo, array $f): array
{
    $vk = qr_visitor_key_sql('s');
    [$sw, $sp] = qr_scan_where($f);
    [$lw, $lp] = qr_lead_where($f);

    // Headline numbers
    $t = qr_rows($pdo, "SELECT COUNT(*) AS scans, COUNT(DISTINCT $vk) AS uniques FROM qr_scans s WHERE $sw", $sp)[0];
    $leads = (int) qr_rows($pdo, "SELECT COUNT(*) AS n FROM qr_leads q WHERE $lw", $lp)[0]['n'];
    [$bw, $bp] = qr_scan_where($f, true);
    $bots = (int) qr_rows($pdo, "SELECT COUNT(*) AS n FROM qr_scans s WHERE $bw", $bp)[0]['n'];

    $cw = $f['campaign'] > 0 ? ' WHERE id = ?' : '';
    $cp = $f['campaign'] > 0 ? [$f['campaign']] : [];
    $c = qr_rows($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(is_active), 0) AS active FROM qr_campaigns$cw", $cp)[0];

    $linkWhere = ['1 = 1'];
    $linkParams = [];
    if ($f['campaign'] > 0) {
        $linkWhere[] = 'l.campaign_id = ?';
        $linkParams[] = $f['campaign'];
    }
    if ($f['placement'] !== '') {
        $linkWhere[] = 'l.placement = ?';
        $linkParams[] = $f['placement'];
    }
    $linkWhere = implode(' AND ', $linkWhere);
    $l = qr_rows($pdo, "SELECT COUNT(*) AS n, COALESCE(SUM(l.is_active), 0) AS active FROM qr_links l WHERE $linkWhere", $linkParams)[0];

    $totals = [
        'campaigns' => (int) $c['n'], 'campaigns_active' => (int) $c['active'],
        'codes' => (int) $l['n'], 'codes_active' => (int) $l['active'],
        'scans' => (int) $t['scans'], 'uniques' => (int) $t['uniques'], 'leads' => $leads,
        'conversion' => qr_conversion($leads, (int) $t['uniques']), 'bots' => $bots,
    ];

    // One row per QR code: the campaign report
    $report = qr_rows($pdo,
        "SELECT l.id, l.code, l.placement, l.is_active, l.campaign_id, c.name AS campaign, c.is_active AS campaign_active,
                COALESCE(sc.scans, 0) AS scans, COALESCE(sc.uniques, 0) AS uniques, COALESCE(ld.leads, 0) AS leads
         FROM qr_links l
         JOIN qr_campaigns c ON c.id = l.campaign_id
         LEFT JOIN (SELECT s.link_id, COUNT(*) AS scans, COUNT(DISTINCT $vk) AS uniques FROM qr_scans s WHERE $sw GROUP BY s.link_id) sc ON sc.link_id = l.id
         LEFT JOIN (SELECT q.link_id, COUNT(*) AS leads FROM qr_leads q WHERE $lw GROUP BY q.link_id) ld ON ld.link_id = l.id
         WHERE $linkWhere
         ORDER BY c.created_at DESC, c.id DESC, scans DESC, l.id",
        array_merge($sp, $lp, $linkParams));
    foreach ($report as &$r) {
        foreach (['id', 'is_active', 'campaign_id', 'campaign_active', 'scans', 'uniques', 'leads'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['conversion'] = qr_conversion($r['leads'], $r['uniques']);
    }
    unset($r);

    // One row per campaign
    $codes = [];
    foreach (qr_rows($pdo, "SELECT l.campaign_id, COUNT(*) AS n FROM qr_links l WHERE $linkWhere GROUP BY l.campaign_id", $linkParams) as $r) {
        $codes[(int) $r['campaign_id']] = (int) $r['n'];
    }
    $campaigns = qr_rows($pdo,
        "SELECT c.id, c.name, c.is_active, c.created_at, c.utm_source, c.utm_medium, c.utm_campaign,
                COALESCE(sc.scans, 0) AS scans, COALESCE(sc.uniques, 0) AS uniques, COALESCE(ld.leads, 0) AS leads
         FROM qr_campaigns c
         LEFT JOIN (SELECT s.campaign_id, COUNT(*) AS scans, COUNT(DISTINCT $vk) AS uniques FROM qr_scans s WHERE $sw GROUP BY s.campaign_id) sc ON sc.campaign_id = c.id
         LEFT JOIN (SELECT q.campaign_id, COUNT(*) AS leads FROM qr_leads q WHERE $lw GROUP BY q.campaign_id) ld ON ld.campaign_id = c.id
         $cw
         ORDER BY c.created_at DESC, c.id DESC",
        array_merge($sp, $lp, $cp));
    foreach ($campaigns as &$r) {
        foreach (['id', 'is_active', 'scans', 'uniques', 'leads'] as $k) {
            $r[$k] = (int) $r[$k];
        }
        $r['codes'] = $codes[$r['id']] ?? 0;
        $r['conversion'] = qr_conversion($r['leads'], $r['uniques']);
    }
    unset($r);

    // Scans by placement (the same placement name across campaigns adds up)
    $placements = [];
    foreach (qr_rows($pdo,
        "SELECT l.placement, COUNT(*) AS scans, COUNT(DISTINCT $vk) AS uniques
         FROM qr_scans s JOIN qr_links l ON l.id = s.link_id WHERE $sw GROUP BY l.placement ORDER BY scans DESC, l.placement", $sp) as $r) {
        $placements[$r['placement']] = ['name' => $r['placement'], 'scans' => (int) $r['scans'], 'uniques' => (int) $r['uniques'], 'leads' => 0];
    }
    foreach (qr_rows($pdo, "SELECT l.placement, COUNT(*) AS n FROM qr_leads q JOIN qr_links l ON l.id = q.link_id WHERE $lw GROUP BY l.placement", $lp) as $r) {
        $placements[$r['placement']] ??= ['name' => $r['placement'], 'scans' => 0, 'uniques' => 0, 'leads' => 0];
        $placements[$r['placement']]['leads'] = (int) $r['n'];
    }

    $breakdown = function (string $col, int $limit) use ($pdo, $sw, $sp): array {
        $rows = [];
        foreach (qr_rows($pdo, "SELECT s.$col AS name, COUNT(*) AS n FROM qr_scans s WHERE $sw GROUP BY s.$col ORDER BY n DESC, s.$col", $sp) as $i => $r) {
            $name = (string) $r['name'] !== '' ? (string) $r['name'] : 'Unknown';
            if ($i >= $limit) {
                $rows['Other'] = ($rows['Other'] ?? 0) + (int) $r['n'];
            } else {
                $rows[$name] = ($rows[$name] ?? 0) + (int) $r['n'];
            }
        }
        return $rows;
    };

    return [
        'totals' => $totals,
        'trend' => qr_trend($pdo, $f),
        'placements' => array_values($placements),
        'devices' => $breakdown('device', 4),
        'browsers' => $breakdown('browser', 5),
        'os' => $breakdown('os', 5),
        'campaigns' => $campaigns,
        'report' => $report,
    ];
}

/**
 * Scans over time for the chart: by hour for a single day, by day for up to
 * 92 days, by week beyond that. With no start date the chart starts at the
 * first scan, showing at least the last 14 days.
 */
function qr_trend(PDO $pdo, array $f): array
{
    $vk = qr_visitor_key_sql('s');
    [$sw, $sp] = qr_scan_where($f);
    [$lw, $lp] = qr_lead_where($f);
    $today = qr_now()->format('Y-m-d');

    $to = $f['to'] !== '' ? $f['to'] : $today;
    $from = $f['from'];
    if ($from === '') {
        $first = (string) (qr_rows($pdo, "SELECT MIN(s.day) AS d FROM qr_scans s WHERE $sw", $sp)[0]['d'] ?? '');
        $floor = date('Y-m-d', strtotime($to . ' -13 days'));
        $from = $first !== '' && substr($first, 0, 10) < $floor ? substr($first, 0, 10) : $floor;
    }
    $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    $unit = $from === $to ? 'hour' : ($days <= 92 ? 'day' : 'week');

    $bucket = function (string $day) use ($unit): string {
        if ($unit !== 'week') {
            return $day;
        }
        $ts = strtotime($day);
        return date('Y-m-d', strtotime('-' . ((int) date('N', $ts) - 1) . ' days', $ts));
    };

    // Every bucket in the range, so quiet days show as zero.
    $buckets = [];
    if ($unit === 'hour') {
        for ($h = 0; $h < 24; $h++) {
            $buckets[sprintf('%02d', $h)] = ['label' => date('g A', mktime($h, 0, 0)), 'tip' => date('g A', mktime($h, 0, 0)) . ' – ' . date('g A', mktime($h + 1, 0, 0)) . ', ' . date('M j', strtotime($from))];
        }
    } else {
        for ($ts = strtotime($from); $ts <= strtotime($to); $ts = strtotime('+1 day', $ts)) {
            $key = $bucket(date('Y-m-d', $ts));
            $buckets[$key] ??= $unit === 'week'
                ? ['label' => date('M j', strtotime($key)), 'tip' => 'Week of ' . date('M j, Y', strtotime($key))]
                : ['label' => date('M j', $ts), 'tip' => date('D, M j, Y', $ts)];
        }
    }
    foreach ($buckets as &$b) {
        $b += ['scans' => 0, 'uniques' => 0, 'leads' => 0, 'v' => []];
    }
    unset($b);

    // (By hour only happens when from = to were picked, so the filters already hold one day.)
    $keyExpr = $unit === 'hour' ? 'SUBSTR(s.created_at, 12, 2)' : 's.day';
    foreach (qr_rows($pdo, "SELECT $keyExpr AS k, $vk AS vk, COUNT(*) AS n FROM qr_scans s WHERE $sw GROUP BY $keyExpr, $vk", $sp) as $r) {
        $key = $unit === 'hour' ? (string) $r['k'] : $bucket(substr((string) $r['k'], 0, 10));
        if (isset($buckets[$key])) {
            $buckets[$key]['scans'] += (int) $r['n'];
            $buckets[$key]['v'][(string) $r['vk']] = true;
        }
    }
    $leadKey = $unit === 'hour' ? 'SUBSTR(q.created_at, 12, 2)' : 'SUBSTR(q.created_at, 1, 10)';
    foreach (qr_rows($pdo, "SELECT $leadKey AS k, COUNT(*) AS n FROM qr_leads q WHERE $lw GROUP BY $leadKey", $lp) as $r) {
        $key = $unit === 'hour' ? (string) $r['k'] : $bucket((string) $r['k']);
        if (isset($buckets[$key])) {
            $buckets[$key]['leads'] += (int) $r['n'];
        }
    }
    $max = 0;
    foreach ($buckets as &$b) {
        $b['uniques'] = count($b['v']);
        unset($b['v']);
        $max = max($max, $b['scans']);
    }
    unset($b);

    // A clean axis: at most four steps of 1, 2 or 5 × a power of ten.
    $raw = max(1, $max) / 4;
    $mag = 10 ** floor(log10($raw));
    $frac = $raw / $mag;
    $step = (int) max(1, round(($frac <= 1 ? 1 : ($frac <= 2 ? 2 : ($frac <= 5 ? 5 : 10))) * $mag));
    $top = $step * max(1, (int) ceil($max / $step));

    return ['unit' => $unit, 'from' => $from, 'to' => $to, 'buckets' => $buckets, 'max' => $top, 'step' => $step];
}
