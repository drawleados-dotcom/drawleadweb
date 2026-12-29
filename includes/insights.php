<?php
/**
 * Insights: everything Admin → Insights, the public /insights pages and the
 * API (includes/insights-api.php) share, so all three follow the same rules.
 *
 * Two types. An "article" is written in the editor (body_html). A "demo" is an
 * uploaded web page (one .html, or a .zip with index.html and its assets).
 *
 * Demos contain other people's scripts, so they never touch our origin:
 *   - the files live in uploads/insights-private/, which the web server refuses;
 *   - only insight_serve_file() sends them, always with INSIGHT_DEMO_CSP. That
 *     sandbox gives the page an origin of its own: no cookies, no admin;
 *   - insight_demo_shim() blanks a demo that is ever opened without the sandbox.
 *
 * Times are stored in UTC (PHP's clock, never MySQL's) and shown in India time.
 */

const INSIGHT_MAX_BYTES = 25 * 1024 * 1024;           // one upload
const INSIGHT_ZIP_MAX_BYTES = 80 * 1024 * 1024;       // a zip once unpacked
const INSIGHT_ZIP_MAX_FILES = 500;
const INSIGHT_ZIP_MAX_RATIO = 200;                    // unpacked size / packed size, per file over 1 MB
const INSIGHT_IMAGE_MAX_PIXELS = 25000000;
const INSIGHT_UPLOAD_TTL = 900;                       // upload_url: 15 minutes
const INSIGHT_PREVIEW_TTL = 86400;                    // preview links: 24 hours
const INSIGHT_TRASH_DAYS = 30;
const INSIGHT_PER_PAGE = 9;
const INSIGHT_DEMO_CSP = 'sandbox allow-scripts allow-forms allow-popups';
const INSIGHT_LANGUAGES = ['en' => 'English', 'ta' => 'Tamil'];
const INSIGHT_RESERVED_SLUGS = ['preview', 'feed', 'page', 'category', 'demo'];
/** What a demo may contain: extension => type it is served as. */
const INSIGHT_FILE_TYPES = [
    'html' => 'text/html; charset=UTF-8', 'css' => 'text/css; charset=UTF-8',
    'js' => 'text/javascript; charset=UTF-8', 'json' => 'application/json; charset=UTF-8',
    'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'png' => 'image/png',
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'woff2' => 'font/woff2', 'mp4' => 'video/mp4',
];

define('INSIGHT_PRIVATE_DIR', UPLOAD_DIR . 'insights-private/');
define('INSIGHT_IMAGE_DIR', UPLOAD_DIR . 'insights/');

/** A problem the person (or API client) can fix, in plain English. */
class InsightError extends RuntimeException
{
    public function __construct(public string $errorCode, string $message, public ?string $field = null, public int $http = 422)
    {
        parent::__construct($message);
    }
}

// ── Database (migration 040) ──

/** Same SQL as _dev/sql/migrations/040_insights.sql (_dev/sql/ isn't deployed). */
function insights_migration_statements(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS insight_uploads (
            id            CHAR(32)     NOT NULL PRIMARY KEY,
            kind          VARCHAR(10)  NOT NULL,
            filename      VARCHAR(190) NOT NULL,
            size          INT          NOT NULL DEFAULT 0,
            status        VARCHAR(10)  NOT NULL DEFAULT 'pending',
            token_hash    CHAR(64)     NOT NULL,
            path          VARCHAR(255) NOT NULL DEFAULT '',
            width         INT          NOT NULL DEFAULT 0,
            height        INT          NOT NULL DEFAULT 0,
            error         VARCHAR(300) NOT NULL DEFAULT '',
            api_key_id    INT          NULL,
            user_id       INT          NULL,
            created_at    DATETIME     NOT NULL,
            expires_at    DATETIME     NOT NULL,
            KEY idx_cleanup (kind, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS insights (
            id                 INT AUTO_INCREMENT PRIMARY KEY,
            type               VARCHAR(10)  NOT NULL DEFAULT 'article',
            title              VARCHAR(190) NOT NULL,
            slug               VARCHAR(160) NOT NULL,
            summary            VARCHAR(400) NOT NULL DEFAULT '',
            body_html          MEDIUMTEXT   NULL,
            file_upload_id     CHAR(32)     NULL,
            cover_upload_id    CHAR(32)     NULL,
            cover_alt          VARCHAR(190) NOT NULL DEFAULT '',
            category           VARCHAR(60)  NOT NULL DEFAULT '',
            tags               VARCHAR(500) NOT NULL DEFAULT '',
            author             VARCHAR(120) NOT NULL DEFAULT '',
            language           CHAR(2)      NOT NULL DEFAULT 'en',
            status             VARCHAR(10)  NOT NULL DEFAULT 'draft',
            publish_at         DATETIME     NULL,
            first_published_at DATETIME     NULL,
            meta_title         VARCHAR(190) NOT NULL DEFAULT '',
            meta_description   VARCHAR(320) NOT NULL DEFAULT '',
            focus_keyword      VARCHAR(190) NOT NULL DEFAULT '',
            canonical_url      VARCHAR(255) NOT NULL DEFAULT '',
            og_title           VARCHAR(190) NOT NULL DEFAULT '',
            og_description     VARCHAR(320) NOT NULL DEFAULT '',
            og_image_upload_id CHAR(32)     NULL,
            robots_index       VARCHAR(10)  NOT NULL DEFAULT 'index',
            views              INT          NOT NULL DEFAULT 0,
            demo_views         INT          NOT NULL DEFAULT 0,
            created_at         DATETIME     NOT NULL,
            updated_at         DATETIME     NOT NULL,
            deleted_at         DATETIME     NULL,
            UNIQUE KEY uniq_slug (slug),
            KEY idx_public (status, deleted_at, publish_at),
            KEY idx_file (file_upload_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS api_keys (
            id           INT AUTO_INCREMENT PRIMARY KEY,
            name         VARCHAR(120) NOT NULL,
            key_hint     VARCHAR(24)  NOT NULL,
            key_hash     CHAR(64)     NOT NULL,
            scopes       VARCHAR(190) NOT NULL,
            created_by   INT          NULL,
            created_at   DATETIME     NOT NULL,
            last_used_at DATETIME     NULL,
            revoked_at   DATETIME     NULL,
            UNIQUE KEY uniq_hash (key_hash)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS api_idempotency (
            api_key_id    INT          NOT NULL,
            idem_key      VARCHAR(190) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
            request_hash  CHAR(64)     NOT NULL,
            response_code SMALLINT     NULL,
            response_body MEDIUMTEXT   NULL,
            created_at    DATETIME     NOT NULL,
            PRIMARY KEY (api_key_id, idem_key),
            KEY idx_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS api_rate_limits (
            bucket       VARCHAR(80) NOT NULL,
            window_start INT         NOT NULL,
            hits         INT         NOT NULL DEFAULT 0,
            PRIMARY KEY (bucket, window_start)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        "CREATE TABLE IF NOT EXISTS insight_log (
            id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at  DATETIME     NOT NULL,
            actor_type  VARCHAR(10)  NOT NULL,
            actor_id    INT          NULL,
            actor_name  VARCHAR(120) NOT NULL DEFAULT '',
            action      VARCHAR(40)  NOT NULL,
            insight_id  INT          NULL,
            http_status SMALLINT     NULL,
            detail      VARCHAR(500) NOT NULL DEFAULT '',
            ip          VARCHAR(45)  NOT NULL DEFAULT '',
            KEY idx_created (created_at),
            KEY idx_insight (insight_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
}

function insights_ready(PDO $pdo): bool
{
    static $ready = null;
    if ($ready) {
        return true;
    }
    // The last table the migration creates, so a half-run migration counts as not run.
    return $ready = migration_table_exists($pdo, 'insight_log');
}

/** Put "Insights" straight after Blog in the saved header menu (the Resources sub menu) and footer. Skips a menu that already has it. */
function insights_add_menu_links(PDO $pdo): void
{
    require_once __DIR__ . '/nav-menu.php';
    $linked = nav_menu_linked_paths($pdo);
    $new = fn (string $id): array => ['id' => $id, 'label' => 'Insights', 'url' => '/insights', 'visible' => true, 'new_tab' => false, 'children' => [], 'mega' => null];
    $add = function (array $items, string $id) use (&$add, $new): array {
        $out = [];
        foreach ($items as $it) {
            $it['children'] = $add($it['children'] ?? [], $id);
            $out[] = $it;
            if (nav_menu_local_path($it['url']) === '/blog') {
                $out[] = $new($id);
            }
        }
        return $out;
    };
    if (!isset($linked['header']['/insights'])) {
        nav_menu_save($pdo, $add(nav_menu_load($pdo), 'insights'));
    }
    if (!isset($linked['footer']['/insights'])) {
        $rows = footer_menu_load($pdo);
        $rows['links'] = $add($rows['links'] ?? [], 'foot-insights');
        footer_menu_save($pdo, $rows);
    }
}

// ── Time ──

function insight_now(int $offset = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $offset);
}

/** "2027-01-05T10:30" (India time) or with an offset / Z → UTC for the database. null if it isn't a real date. */
function insight_parse_time(string $s): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/i', $s)) {
        return null;
    }
    try {
        $d = new DateTimeImmutable($s, new DateTimeZone('Asia/Kolkata'));
    } catch (Exception $e) {
        return null;
    }
    $problems = DateTimeImmutable::getLastErrors();
    if ($problems && ($problems['warning_count'] || $problems['error_count'])) {
        return null; // 31 February
    }
    return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

/** A stored UTC time in India time. */
function insight_ist(?string $utc, string $format = 'M j, Y, g:i A'): string
{
    if ((string) $utc === '') {
        return '';
    }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format($format);
}

// ── Reading ──

/** Scheduled insights whose time has come go live (no cron on shared hosting). */
function insights_publish_due(PDO $pdo): void
{
    $now = insight_now();
    $pdo->prepare(
        "UPDATE insights SET status = 'published', first_published_at = COALESCE(first_published_at, publish_at), updated_at = publish_at
         WHERE status = 'scheduled' AND publish_at <= ? AND deleted_at IS NULL"
    )->execute([$now]);
}

function insight_by_id(PDO $pdo, int $id, bool $withTrash = false): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM insights WHERE id = ?' . ($withTrash ? '' : ' AND deleted_at IS NULL'));
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function insight_public_by_slug(PDO $pdo, string $slug): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM insights WHERE slug = ? AND status = 'published' AND deleted_at IS NULL");
    $stmt->execute([$slug]);
    return $stmt->fetch() ?: null;
}

/**
 * One page of insights. $f: status, type, category, q, trash (bool), public (bool).
 * Returns ['rows', 'total', 'page', 'pages'].
 */
function insights_find(PDO $pdo, array $f, int $page, int $perPage): array
{
    $where = [!empty($f['trash']) ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL'];
    $args = [];
    foreach (['status', 'type', 'category'] as $k) {
        if (($f[$k] ?? '') !== '') {
            $where[] = "$k = ?";
            $args[] = $f[$k];
        }
    }
    if (($f['q'] ?? '') !== '') {
        $like = '%' . addcslashes($f['q'], '\\%_') . '%';
        $where[] = '(title LIKE ? OR summary LIKE ? OR tags LIKE ? OR category LIKE ?)';
        array_push($args, $like, $like, $like, $like);
    }
    $sql = ' FROM insights WHERE ' . implode(' AND ', $where);
    $stmt = $pdo->prepare('SELECT COUNT(*)' . $sql);
    $stmt->execute($args);
    $total = (int) $stmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, $page);
    $order = !empty($f['public']) ? 'publish_at DESC, id DESC' : 'updated_at DESC, id DESC';
    $stmt = $pdo->prepare("SELECT *$sql ORDER BY $order LIMIT $perPage OFFSET " . ($page - 1) * $perPage);
    $stmt->execute($args);
    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function insight_public_categories(PDO $pdo): array
{
    return $pdo->query("SELECT DISTINCT category FROM insights WHERE status = 'published' AND deleted_at IS NULL AND category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
}

function insight_tags(array $row): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) $row['tags'])), 'strlen'));
}

function insight_url(array $row): string
{
    return site_base_url() . '/insights/' . insight_live_slug($row);
}

/** A trashed insight gives its slug back by carrying "--trash-ID" (no real slug can contain "--"). */
function insight_live_slug(array $row): string
{
    return (string) preg_replace('/--trash-\d+$/', '', (string) $row['slug']);
}

function insight_count_view(PDO $pdo, int $id, string $column): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || seo_is_bot((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        return;
    }
    $column = $column === 'demo_views' ? 'demo_views' : 'views';
    $pdo->prepare("UPDATE insights SET $column = $column + 1 WHERE id = ?")->execute([$id]);
}

// ── Private preview links: signed, and valid for 24 hours ──

function insight_secret(PDO $pdo): string
{
    static $secret = null;
    if ($secret === null) {
        $read = fn () => (string) $pdo->query("SELECT `value` FROM settings WHERE `key` = 'insights_secret'")->fetchColumn();
        $secret = $read();
        if ($secret === '') {
            $pdo->prepare("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('insights_secret', ?)")->execute([bin2hex(random_bytes(32))]);
            $secret = $read();
        }
    }
    return $secret;
}

/** Path of a preview: $kind 'i' + insight id, or 'u' + upload id (a file not saved to an insight yet). */
function insight_preview_path(PDO $pdo, string $kind, string $id): string
{
    $body = $kind . $id . '-' . (time() + INSIGHT_PREVIEW_TTL);
    return '/insights/preview/' . $body . '-' . substr(hash_hmac('sha256', $body, insight_secret($pdo)), 0, 40);
}

/** [kind, id] for a valid, unexpired preview token. */
function insight_preview_check(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^(([iu])([0-9a-f]{1,32})-(\d{10}))-([0-9a-f]{40})$/', $token, $m)
        || !hash_equals(substr(hash_hmac('sha256', $m[1], insight_secret($pdo)), 0, 40), $m[5])
        || (int) $m[4] < time()) {
        return null;
    }
    return [$m[2], $m[3]];
}

// ── Saving ──

/** Reads a text field: right type, no control characters, within $max. */
function insight_text($v, string $field, string $label, int $max): string
{
    if ($v === null) {
        return '';
    }
    if (!is_string($v)) {
        throw new InsightError('invalid_field', "$label must be text.", $field);
    }
    if (!mb_check_encoding($v, 'UTF-8')) {
        throw new InsightError('invalid_field', "$label contains characters that are not valid UTF-8.", $field);
    }
    $v = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $v)));
    if (mb_strlen($v) > $max) {
        throw new InsightError('too_long', "$label can be at most $max characters. It has " . mb_strlen($v) . '.', $field);
    }
    return $v;
}

/** An upload an insight wants to use: must exist, be finished, and be the right kind. */
function insight_upload_for(PDO $pdo, $id, string $kind, string $field): ?string
{
    if ($id === null || $id === '') {
        return null;
    }
    $row = is_string($id) ? insight_upload($pdo, $id) : null;
    if (!$row || $row['status'] === 'deleted') {
        throw new InsightError('upload_not_found', 'No upload has this ID. Upload the file again and use the new upload_id.', $field);
    }
    if ($row['status'] !== 'ready') {
        throw new InsightError('upload_not_ready', $row['status'] === 'failed'
            ? 'This upload failed: ' . $row['error']
            : 'This upload has no file yet. Send the file to its upload_url first.', $field);
    }
    if ($row['kind'] !== $kind) {
        throw new InsightError('wrong_upload_type', $kind === 'image'
            ? 'This upload is a web page. Use a PNG, JPG or WebP image here.'
            : 'This upload is an image. A demo needs an .html or .zip file.', $field);
    }
    return $row['id'];
}

function insight_slug_check(PDO $pdo, string $slug, int $ownId): void
{
    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
        throw new InsightError('invalid_slug', 'The slug can only use lowercase English letters, numbers and single hyphens, like my-first-insight.', 'slug');
    }
    if (strlen($slug) > 120) {
        throw new InsightError('too_long', 'The slug can be at most 120 characters.', 'slug');
    }
    if (in_array($slug, INSIGHT_RESERVED_SLUGS, true)) {
        throw new InsightError('slug_reserved', "The slug \"$slug\" is used by the website itself. Choose another one.", 'slug', 409);
    }
    $stmt = $pdo->prepare('SELECT id FROM insights WHERE slug = ? AND id <> ?');
    $stmt->execute([$slug, $ownId]);
    if ($stmt->fetchColumn()) {
        throw new InsightError('slug_taken', "Another insight already uses the slug \"$slug\". Choose another one.", 'slug', 409);
    }
    $old = insight_redirect_row($pdo, $slug);
    if ($old && !insight_redirect_is_own($pdo, $old, $ownId)) {
        throw new InsightError('slug_taken', "The slug \"$slug\" was used before and now redirects to {$old['target']}. Choose another one, or remove the redirect in Admin → SEO → Redirects.", 'slug', 409);
    }
}

/**
 * Create ($row null) or change an insight. $in uses the API's field names and
 * holds only what should change. $canPublish: may this person or key make an
 * insight public, or take it down? Returns the saved row.
 */
function insight_save(PDO $pdo, ?array $row, array $in, bool $canPublish): array
{
    $known = ['type', 'title', 'slug', 'summary', 'body_html', 'file_upload_id', 'cover_upload_id', 'cover_alt', 'category', 'tags', 'author', 'language', 'seo', 'status', 'publish_at'];
    $knownSeo = ['title', 'description', 'keyword', 'canonical', 'og_title', 'og_description', 'og_image_upload_id', 'noindex'];
    foreach (array_keys($in) as $k) {
        if (!in_array($k, $known, true)) {
            throw new InsightError('unknown_field', "There is no field called \"$k\".", (string) $k);
        }
    }
    $seo = $in['seo'] ?? [];
    if (!is_array($seo) || ($seo && array_is_list($seo))) {
        throw new InsightError('invalid_field', 'seo must be an object.', 'seo');
    }
    foreach (array_keys($seo) as $k) {
        if (!in_array($k, $knownSeo, true)) {
            throw new InsightError('unknown_field', "There is no field called \"seo.$k\".", "seo.$k");
        }
    }
    $has = fn (string $k): bool => array_key_exists($k, $in);
    $isNew = $row === null;
    $old = $row;
    $id = (int) ($row['id'] ?? 0);
    $row ??= [
        'type' => 'article', 'title' => '', 'slug' => '', 'summary' => '', 'body_html' => '', 'file_upload_id' => null,
        'cover_upload_id' => null, 'cover_alt' => '', 'category' => '', 'tags' => '', 'author' => 'Drawlead', 'language' => 'en',
        'status' => 'draft', 'publish_at' => null, 'first_published_at' => null, 'meta_title' => '', 'meta_description' => '',
        'focus_keyword' => '', 'canonical_url' => '', 'og_title' => '', 'og_description' => '', 'og_image_upload_id' => null, 'robots_index' => 'index',
    ];

    if ($has('type')) {
        if (!in_array($in['type'], ['article', 'demo'], true)) {
            throw new InsightError('invalid_field', 'Type must be "article" or "demo".', 'type');
        }
        $row['type'] = $in['type'];
    } elseif ($isNew) {
        throw new InsightError('required', 'Say what this is: type must be "article" or "demo".', 'type');
    }
    foreach ([
        'title' => ['title', 'The title', 190], 'summary' => ['summary', 'The summary', 400],
        'cover_alt' => ['cover_alt', 'The cover alt text', 190], 'category' => ['category', 'The category', 60],
        'author' => ['author', 'The author', 120],
    ] as $k => [$col, $label, $max]) {
        if ($has($k)) {
            $row[$col] = insight_text($in[$k], $k, $label, $max);
        }
    }
    if ($row['title'] === '') {
        throw new InsightError('required', 'Add a title.', 'title');
    }
    if ($row['author'] === '') {
        $row['author'] = 'Drawlead';
    }
    foreach ([
        'title' => ['meta_title', 'The meta title', 190], 'description' => ['meta_description', 'The meta description', 320],
        'keyword' => ['focus_keyword', 'The focus keyword', 190], 'canonical' => ['canonical_url', 'The canonical URL', 255],
        'og_title' => ['og_title', 'The social title', 190], 'og_description' => ['og_description', 'The social description', 320],
    ] as $k => [$col, $label, $max]) {
        if (array_key_exists($k, $seo)) {
            $row[$col] = insight_text($seo[$k], "seo.$k", $label, $max);
        }
    }
    if ($row['canonical_url'] !== '' && (!preg_match('#^https?://#i', $row['canonical_url']) || !filter_var($row['canonical_url'], FILTER_VALIDATE_URL))) {
        throw new InsightError('invalid_field', 'The canonical URL must be a full address starting with https://', 'seo.canonical');
    }
    if (array_key_exists('noindex', $seo)) {
        if (!is_bool($seo['noindex'])) {
            throw new InsightError('invalid_field', 'seo.noindex must be true or false.', 'seo.noindex');
        }
        $row['robots_index'] = $seo['noindex'] ? 'noindex' : 'index';
    }
    if ($has('language')) {
        if (!is_string($in['language']) || !isset(INSIGHT_LANGUAGES[$in['language']])) {
            throw new InsightError('invalid_field', 'Language must be "en" (English) or "ta" (Tamil).', 'language');
        }
        $row['language'] = $in['language'];
    }
    if ($has('tags')) {
        $tags = is_string($in['tags']) ? explode(',', $in['tags']) : ($in['tags'] ?? []);
        if (!is_array($tags)) {
            throw new InsightError('invalid_field', 'Tags must be a list of words.', 'tags');
        }
        $clean = [];
        foreach ($tags as $t) {
            $t = str_replace(',', ' ', insight_text($t, 'tags', 'Each tag', 60));
            if ($t !== '') {
                $clean[mb_strtolower($t)] = $t;
            }
        }
        $row['tags'] = insight_text(implode(',', $clean), 'tags', 'All tags together', 500);
    }
    if ($has('body_html')) {
        if ($in['body_html'] !== null && !is_string($in['body_html'])) {
            throw new InsightError('invalid_field', 'body_html must be text.', 'body_html');
        }
        if (strlen((string) $in['body_html']) > 1024 * 1024) {
            throw new InsightError('too_long', 'The body is larger than 1 MB. Upload images instead of pasting them into the text.', 'body_html');
        }
        $row['body_html'] = insight_clean_html((string) $in['body_html']);
    }
    if ($has('file_upload_id')) {
        $row['file_upload_id'] = insight_upload_for($pdo, $in['file_upload_id'], 'page', 'file_upload_id');
        if ($row['file_upload_id'] !== null && $row['type'] !== 'demo') {
            throw new InsightError('invalid_field', 'Only a demo can have an uploaded page. Set type to "demo".', 'file_upload_id');
        }
    }
    if ($has('cover_upload_id')) {
        $row['cover_upload_id'] = insight_upload_for($pdo, $in['cover_upload_id'], 'image', 'cover_upload_id');
    }
    if (array_key_exists('og_image_upload_id', $seo)) {
        $row['og_image_upload_id'] = insight_upload_for($pdo, $seo['og_image_upload_id'], 'image', 'seo.og_image_upload_id');
    }
    if ($row['cover_upload_id'] !== null && $row['cover_alt'] === '') {
        throw new InsightError('required', 'Describe the cover image in the alt text.', 'cover_alt');
    }

    // Slug: as given, or made from the title (and then made unique).
    if ($has('slug') && $in['slug'] !== null && $in['slug'] !== '') {
        if (!is_string($in['slug'])) {
            throw new InsightError('invalid_slug', 'The slug must be text.', 'slug');
        }
        $row['slug'] = $in['slug'];
        insight_slug_check($pdo, $row['slug'], $id);
    } elseif ($isNew) {
        $base = rtrim(substr(slugify($row['title']), 0, 100), '-');
        if ($base === '') {
            throw new InsightError('required', 'Add a slug in English letters. One can\'t be made from this title.', 'slug');
        }
        for ($n = 1; ; $n++) {
            $row['slug'] = $n === 1 ? $base : "$base-$n";
            try {
                insight_slug_check($pdo, $row['slug'], $id);
                break;
            } catch (InsightError $e) {
                if ($e->http !== 409 || $n >= 200) {
                    throw $e;
                }
            }
        }
    }

    // Status and publish time.
    $now = insight_now();
    if ($has('publish_at')) {
        $row['publish_at'] = null;
        if ($in['publish_at'] !== null && $in['publish_at'] !== '') {
            $row['publish_at'] = is_string($in['publish_at']) ? insight_parse_time($in['publish_at']) : null;
            if ($row['publish_at'] === null) {
                throw new InsightError('invalid_field', 'The publish time must look like 2027-01-15T10:30 (India time) or 2027-01-15T10:30:00+05:30.', 'publish_at');
            }
        }
    }
    if ($has('status')) {
        if (!in_array($in['status'], ['draft', 'scheduled', 'published'], true)) {
            throw new InsightError('invalid_field', 'Status must be "draft", "scheduled" or "published".', 'status');
        }
        $row['status'] = $in['status'];
    }
    if ($row['status'] === 'published') {
        if ($row['publish_at'] !== null && $row['publish_at'] > $now) {
            if ($has('publish_at')) {
                $row['status'] = 'scheduled'; // "publish", but at a time still to come
            } else {
                $row['publish_at'] = $now;    // was scheduled, publish now instead
            }
        }
        $row['publish_at'] ??= $now;
    } elseif ($row['status'] === 'scheduled' && ($row['publish_at'] === null || $row['publish_at'] <= $now)) {
        throw new InsightError('invalid_field', 'Pick a publish date and time in the future to schedule this.', 'publish_at');
    }
    $wasStatus = $old['status'] ?? 'draft';
    if (!$canPublish && ($row['status'] !== $wasStatus || ($row['status'] === 'scheduled' && $row['publish_at'] !== $old['publish_at']))) {
        throw new InsightError('missing_scope', 'This API key cannot publish, schedule or unpublish. It needs the insights:publish scope.', 'status', 403);
    }
    if ($row['status'] !== 'draft') {
        insight_require_complete($row);
    }
    if ($row['status'] === 'published') {
        $row['first_published_at'] ??= $now;
    }

    unset($row['id']);
    $row['updated_at'] = $now;
    if ($isNew) {
        $row['created_at'] = $now;
    } else {
        // Never write back what other requests change on their own.
        unset($row['views'], $row['demo_views'], $row['created_at']);
    }
    $cols = array_keys($row);
    $pdo->beginTransaction();
    try {
        if ($isNew) {
            $pdo->prepare('INSERT INTO insights (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
                ->execute(array_values($row));
            $id = (int) $pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE insights SET ' . implode(', ', array_map(fn ($c) => "$c = ?", $cols)) . ' WHERE id = ?')
                ->execute([...array_values($row), $id]);
            if ($old['slug'] !== $row['slug'] && $old['first_published_at'] !== null) {
                insight_redirect_slug($pdo, $old['slug'], $row['slug']);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        if ($e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            throw new InsightError('slug_taken', "Another insight already uses the slug \"{$row['slug']}\". Choose another one.", 'slug', 409);
        }
        throw $e;
    }
    return insight_by_id($pdo, $id);
}

/** What an insight needs before anyone can see it. */
function insight_require_complete(array $row): void
{
    if ($row['summary'] === '') {
        throw new InsightError('required', 'Add a summary before publishing.', 'summary');
    }
    if ($row['type'] === 'demo' && $row['file_upload_id'] === null) {
        throw new InsightError('required', 'Upload the web page (.html or .zip) before publishing this demo.', 'file_upload_id');
    }
    if ($row['type'] === 'article' && trim(strip_tags((string) $row['body_html'], '<img>')) === '') {
        throw new InsightError('required', 'Write the article before publishing it.', 'body_html');
    }
}

/** Publish now (a draft or scheduled insight goes live this moment). */
function insight_publish(PDO $pdo, array $row): array
{
    if ($row['status'] === 'published') {
        return $row;
    }
    $in = ['status' => 'published'];
    if ($row['publish_at'] !== null && $row['publish_at'] > insight_now()) {
        $in['publish_at'] = null;
    }
    return insight_save($pdo, $row, $in, true);
}

function insight_unpublish(PDO $pdo, array $row): array
{
    return $row['status'] === 'draft' ? $row : insight_save($pdo, $row, ['status' => 'draft'], true);
}

/** To the trash, as a draft, so restoring never makes it public by itself. */
function insight_trash(PDO $pdo, array $row): array
{
    $now = insight_now();
    $pdo->prepare("UPDATE insights SET deleted_at = ?, updated_at = ?, status = 'draft', slug = ? WHERE id = ? AND deleted_at IS NULL")
        ->execute([$now, $now, $row['slug'] . '--trash-' . $row['id'], $row['id']]);
    return insight_by_id($pdo, (int) $row['id'], true);
}

function insight_restore(PDO $pdo, array $row): array
{
    $slug = insight_live_slug($row);
    for ($n = 1; ; $n++) {
        $try = $n === 1 ? $slug : "$slug-$n";
        try {
            insight_slug_check($pdo, $try, (int) $row['id']);
            break;
        } catch (InsightError $e) {
            if ($n >= 200) {
                throw $e;
            }
        }
    }
    $pdo->prepare('UPDATE insights SET deleted_at = NULL, updated_at = ?, slug = ? WHERE id = ?')->execute([insight_now(), $try, $row['id']]);
    return insight_by_id($pdo, (int) $row['id']);
}

// ── 301s for changed slugs: rows in seo_redirects, so they show in Admin → SEO → Redirects ──

function insight_redirect_row(PDO $pdo, string $slug): ?array
{
    if (!seo_table_ready($pdo, 'seo_redirects')) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM seo_redirects WHERE enabled = 1 AND source = ?');
    $stmt->execute(['/insights/' . $slug]);
    return $stmt->fetch() ?: null;
}

/** Does this redirect lead to the insight itself (it is taking an old slug of its own back)? */
function insight_redirect_is_own(PDO $pdo, array $redirect, int $ownId): bool
{
    $own = $ownId ? insight_by_id($pdo, $ownId, true) : null;
    return $own !== null && rtrim((string) $redirect['target'], '/*') === '/insights/' . insight_live_slug($own);
}

/** /insights/old and /insights/old/demo → the new slug. Earlier redirects are pointed straight at it, so there are no chains. */
function insight_redirect_slug(PDO $pdo, string $from, string $to): void
{
    if (!seo_table_ready($pdo, 'seo_redirects')) {
        throw new InsightError('not_ready', 'Run migration 031 in Admin → Migrations first: the redirect from the old slug needs it.', 'slug', 503);
    }
    $a = '/insights/' . $from;
    $b = '/insights/' . $to;
    $pdo->prepare('DELETE FROM seo_redirects WHERE source IN (?, ?)')->execute([$a, $b]);
    $pdo->prepare('UPDATE seo_redirects SET target = ? WHERE target = ?')->execute(["$b/*", "$a/*"]);
    $pdo->prepare("INSERT INTO seo_redirects (source, match_type, target, code, note) VALUES (?, 'prefix', ?, 301, 'Insight slug changed')")
        ->execute([$a, "$b/*"]);
}

// ── Cleaning article HTML ──

/** Keeps the editor's tags and nothing else. Every body goes through here, from the admin and the API alike. */
function insight_clean_html(string $html): string
{
    if (trim($html) === '') {
        return '';
    }
    if (!mb_check_encoding($html, 'UTF-8')) {
        throw new InsightError('invalid_field', 'The body contains characters that are not valid UTF-8.', 'body_html');
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }
    insight_clean_node($doc, $body);
    $out = '';
    foreach ($body->childNodes as $n) {
        $out .= $doc->saveHTML($n);
    }
    return trim((string) preg_replace('#<p>(?:\s|&nbsp;|\x{00A0}|<br>)*</p>#u', '', $out));
}

function insight_clean_node(DOMDocument $doc, DOMNode $parent): void
{
    static $allowed = [
        'p' => [], 'br' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'code' => [], 'pre' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'ul' => [], 'ol' => ['start'], 'li' => [], 'blockquote' => [], 'hr' => [],
        'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt', 'width', 'height'], 'figure' => [], 'figcaption' => [],
        'table' => [], 'caption' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'], 'div' => ['class'],
    ];
    static $dropWhole = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'svg', 'math', 'noscript', 'template', 'form', 'input',
        'button', 'textarea', 'select', 'option', 'title', 'head', 'meta', 'link', 'base', 'audio', 'video', 'canvas', 'frame', 'frameset', 'xmp', 'plaintext', 'noembed', 'noframes'];

    foreach (iterator_to_array($parent->childNodes) as $node) {
        if ($node instanceof DOMText && !$node instanceof DOMCdataSection) {
            continue;
        }
        if (!$node instanceof DOMElement) {
            $parent->removeChild($node); // comments, CDATA, processing instructions
            continue;
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, $dropWhole, true)) {
            $parent->removeChild($node);
            continue;
        }
        insight_clean_node($doc, $node);

        $isFaq = $tag === 'div' && in_array('insight-faq', preg_split('/\s+/', $node->getAttribute('class')) ?: [], true);
        $rename = '';
        if ($tag === 'h1') {
            $rename = 'h2'; // the page title is the only H1
        } elseif ($tag === 'h5' || $tag === 'h6') {
            $rename = 'h4';
        } elseif ($tag === 'div' && !$isFaq && $parent->nodeName === 'body' && !insight_has_block($node)) {
            $rename = 'p';  // browsers make a <div> per line in an editor
        }
        if ($rename !== '') {
            $new = $doc->createElement($rename);
            while ($node->firstChild) {
                $new->appendChild($node->firstChild);
            }
            $parent->replaceChild($new, $node);
            continue;
        }
        if (!isset($allowed[$tag]) || ($tag === 'div' && !$isFaq)) {
            while ($node->firstChild) {
                $parent->insertBefore($node->firstChild, $node);
            }
            $parent->removeChild($node);
            continue;
        }

        foreach (iterator_to_array($node->attributes) as $attr) {
            if (!in_array(strtolower($attr->nodeName), $allowed[$tag], true)) {
                $node->removeAttributeNode($attr);
            }
        }
        if ($isFaq) {
            $node->setAttribute('class', 'insight-faq');
        }
        foreach (['colspan', 'rowspan', 'start'] as $a) {
            if ($node->hasAttribute($a) && !preg_match('/^\d{1,3}$/', $node->getAttribute($a))) {
                $node->removeAttribute($a);
            }
        }
        if ($node->hasAttribute('scope') && !in_array($node->getAttribute('scope'), ['col', 'row'], true)) {
            $node->removeAttribute('scope');
        }
        if ($tag === 'a') {
            $href = insight_safe_url($node->getAttribute('href'), true);
            $href === '' ? $node->removeAttribute('href') : $node->setAttribute('href', $href);
            if ($node->getAttribute('target') === '_blank') {
                $node->setAttribute('rel', 'noopener');
            } else {
                $node->removeAttribute('target');
            }
        }
        if ($tag === 'img' && !insight_clean_img($node)) {
            $parent->removeChild($node);
        }
    }
}

function insight_has_block(DOMElement $el): bool
{
    foreach ($el->childNodes as $c) {
        if ($c instanceof DOMElement && in_array(strtolower($c->nodeName), ['p', 'h2', 'h3', 'h4', 'ul', 'ol', 'blockquote', 'table', 'figure', 'div', 'pre', 'hr'], true)) {
            return true;
        }
    }
    return false;
}

/** The URL if a visitor may safely follow or load it, else ''. */
function insight_safe_url(string $url, bool $link): string
{
    $url = trim((string) preg_replace('/[\x00-\x20\x7F]+/', '', $url));
    if ($url === '' || str_starts_with($url, '//') || str_contains($url, '\\')) {
        return '';
    }
    if (preg_match('#^https?://#i', $url) || ($link && preg_match('/^(?:mailto:|tel:)/i', $url))) {
        return $url;
    }
    return preg_match('/^[^\/?#]*:/', $url) ? '' : $url; // any other scheme (javascript:, data:, …)
}

/** Safe src, our own images as WebP with their size, and lazy loading. False = remove the image. */
function insight_clean_img(DOMElement $img): bool
{
    $src = insight_safe_url($img->getAttribute('src'), false);
    if (str_starts_with($src, site_base_url() . '/')) {
        $src = substr($src, strlen(site_base_url()));
    }
    if ($src === '') {
        return false;
    }
    if (str_starts_with($src, UPLOAD_URL)) {
        [$src, $w, $h] = insight_local_webp($src);
        if ($w && $h) {
            $img->setAttribute('width', (string) $w);
            $img->setAttribute('height', (string) $h);
        }
    }
    foreach (['width', 'height'] as $a) {
        if ($img->hasAttribute($a) && !preg_match('/^\d{1,5}$/', $img->getAttribute($a))) {
            $img->removeAttribute($a);
        }
    }
    $img->setAttribute('src', $src);
    $img->setAttribute('alt', trim($img->getAttribute('alt')));
    $img->setAttribute('loading', 'lazy');
    $img->setAttribute('decoding', 'async');
    return true;
}

/** An image already on this site, as WebP: [url, width, height]. JPG and PNG get a WebP copy; the original stays. */
function insight_local_webp(string $url): array
{
    $rel = rawurldecode(substr((string) preg_replace('/[?#].*$/s', '', $url), strlen(UPLOAD_URL)));
    $root = realpath(UPLOAD_DIR);
    $file = realpath(UPLOAD_DIR . $rel);
    if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !($info = @getimagesize($file))) {
        return [$url, 0, 0];
    }
    if (!in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
        return [$url, $info[0], $info[1]];
    }
    $name = (slugify(pathinfo($file, PATHINFO_FILENAME)) ?: 'image') . '-' . substr(sha1($rel . filemtime($file)), 0, 10) . '.webp';
    try {
        if (!is_file(INSIGHT_IMAGE_DIR . $name)) {
            insight_write_images($file, $name, false);
        }
        $size = getimagesize(INSIGHT_IMAGE_DIR . $name);
        return [UPLOAD_URL . 'insights/' . $name, $size[0], $size[1]];
    } catch (InsightError $e) {
        return [$url, $info[0], $info[1]]; // too big to convert: keep the original
    }
}

// ── Showing a body ──

/** Adds heading ids and scrollable tables. Returns [html, [[id, text], …] for "On this page", reading minutes]. */
function insight_render_body(string $html): array
{
    $toc = [];
    $used = ['top' => true, 'article' => true];
    $html = (string) preg_replace_callback('#<h2>(.*?)</h2>#is', function (array $m) use (&$toc, &$used): string {
        $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($text === '') {
            return '';
        }
        $base = rtrim(substr(slugify($text), 0, 64), '-') ?: 'section';
        $id = $base;
        for ($n = 2; isset($used[$id]); $n++) {
            $id = "$base-$n";
        }
        $used[$id] = true;
        $toc[] = [$id, $text];
        return '<h2 id="' . $id . '">' . $m[1] . '</h2>';
    }, $html);
    $html = str_replace(['<table>', '</table>'], ['<div class="in-table" tabindex="0"><table>', '</table></div>'], $html);
    $words = count(preg_split('/\s+/u', trim(strip_tags($html)), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    return [$html, $toc, max(1, (int) round($words / 200))];
}

/** Questions and answers in the body's FAQ blocks, as a visitor sees them: [[question, answer], …]. */
function insight_faqs(string $html): array
{
    if (!str_contains($html, 'insight-faq')) {
        return [];
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $faqs = [];
    foreach ((new DOMXPath($doc))->query('//div[@class="insight-faq"]') as $box) {
        $q = null;
        foreach ($box->childNodes as $n) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $n->textContent));
            if (strtolower($n->nodeName) === 'h3') {
                $faqs[] = [$text, ''];
                $q = array_key_last($faqs);
            } elseif ($q !== null && $text !== '') {
                $faqs[$q][1] = trim($faqs[$q][1] . ' ' . $text);
            }
        }
    }
    return array_values(array_filter($faqs, fn ($f) => $f[0] !== '' && $f[1] !== ''));
}

// ── Uploads ──

function insight_upload(PDO $pdo, string $id): ?array
{
    if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM insight_uploads WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Step 1: reserve an upload. $by = ['api_key_id' => …] or ['user_id' => …]. */
function insight_upload_create(PDO $pdo, $filename, $size, array $by): array
{
    $filename = insight_text($filename, 'filename', 'The file name', 190);
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $kinds = ['html' => 'page', 'zip' => 'page', 'png' => 'image', 'jpg' => 'image', 'jpeg' => 'image', 'webp' => 'image'];
    if (!isset($kinds[$ext])) {
        throw new InsightError('file_type_not_allowed', 'Upload an .html or .zip page, or a .png, .jpg or .webp image. Other files (css, js, fonts, svg, video) go inside the .zip.', 'filename', 415);
    }
    if (!is_int($size) || $size < 1) {
        throw new InsightError('invalid_field', 'size must be the file size in bytes.', 'size');
    }
    if ($size > INSIGHT_MAX_BYTES) {
        throw new InsightError('file_too_large', 'The file is ' . round($size / 1048576, 1) . ' MB. The limit is 25 MB.', 'size', 413);
    }
    $id = bin2hex(random_bytes(16));
    $token = bin2hex(random_bytes(24));
    $expires = time() + INSIGHT_UPLOAD_TTL;
    $pdo->prepare('INSERT INTO insight_uploads (id, kind, filename, size, token_hash, api_key_id, user_id, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$id, $kinds[$ext], $filename, $size, hash('sha256', $token), $by['api_key_id'] ?? null, $by['user_id'] ?? null, insight_now(), gmdate('Y-m-d H:i:s', $expires)]);
    return [
        'upload_id' => $id,
        'upload_url' => site_base_url() . '/api/v1/uploads/' . $id . '/file?token=' . $token,
        'expires_at' => insight_ist(gmdate('Y-m-d H:i:s', $expires), DATE_ATOM),
    ];
}

/** Step 2: the one PUT to upload_url. Reads the raw body, checks it and stores it. Returns the finished row. */
function insight_upload_receive(PDO $pdo, array $up, string $token): array
{
    if (!hash_equals($up['token_hash'], hash('sha256', $token))) {
        throw new InsightError('invalid_upload_url', 'This upload link is not valid. Ask for a new one with POST /uploads.', null, 403);
    }
    if ($up['status'] !== 'pending') {
        throw new InsightError('upload_url_used', 'This upload link was already used. Ask for a new one with POST /uploads.', null, 409);
    }
    if ($up['expires_at'] < insight_now()) {
        throw new InsightError('upload_url_expired', 'This upload link expired after 15 minutes. Ask for a new one with POST /uploads.', null, 410);
    }
    $claim = $pdo->prepare("UPDATE insight_uploads SET status = 'receiving' WHERE id = ? AND status = 'pending'");
    $claim->execute([$up['id']]);
    if ($claim->rowCount() !== 1) {
        throw new InsightError('upload_url_used', 'This upload link was already used. Ask for a new one with POST /uploads.', null, 409);
    }
    @set_time_limit(300);
    insight_prepare_dirs();
    $tmp = INSIGHT_PRIVATE_DIR . 'tmp/' . $up['id'];
    try {
        if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > INSIGHT_MAX_BYTES) {
            throw new InsightError('file_too_large', 'The file is larger than the 25 MB limit.', 'file', 413);
        }
        $in = fopen('php://input', 'rb');
        $out = fopen($tmp, 'wb');
        if (!$in || !$out) {
            throw new RuntimeException('cannot write to ' . INSIGHT_PRIVATE_DIR . 'tmp');
        }
        $got = stream_copy_to_stream($in, $out, INSIGHT_MAX_BYTES + 1);
        fclose($in);
        fclose($out);
        if ($got > INSIGHT_MAX_BYTES) {
            throw new InsightError('file_too_large', 'The file is larger than the 25 MB limit.', 'file', 413);
        }
        if ($got !== (int) $up['size']) {
            throw new InsightError('size_mismatch', "Expected {$up['size']} bytes but received $got. The file may have been cut off. Upload it again.", 'file', 400);
        }
        $path = '';
        $w = $h = 0;
        if ($up['kind'] === 'image') {
            $name = (rtrim(substr(slugify(pathinfo($up['filename'], PATHINFO_FILENAME)), 0, 60), '-') ?: 'image') . '-' . bin2hex(random_bytes(6)) . '.webp';
            [$w, $h] = insight_write_images($tmp, $name, true);
            $path = 'insights/' . $name;
        } else {
            $dir = INSIGHT_PRIVATE_DIR . 'pages/' . $up['id'];
            if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException("cannot create $dir");
            }
            try {
                strtolower(pathinfo($up['filename'], PATHINFO_EXTENSION)) === 'zip'
                    ? insight_unpack_zip($tmp, $dir)
                    : insight_store_page_file($dir, 'index.html', (string) file_get_contents($tmp));
            } catch (Throwable $e) {
                insight_remove_dir($dir);
                throw $e;
            }
        }
        $pdo->prepare("UPDATE insight_uploads SET status = 'ready', path = ?, width = ?, height = ? WHERE id = ?")->execute([$path, $w, $h, $up['id']]);
        return insight_upload($pdo, $up['id']);
    } catch (Throwable $e) {
        $msg = $e instanceof InsightError ? $e->getMessage() : 'The server could not store the file.';
        $pdo->prepare("UPDATE insight_uploads SET status = 'failed', error = ? WHERE id = ?")->execute([mb_substr($msg, 0, 300), $up['id']]);
        throw $e;
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

/** The folders, and the rule that keeps the web server out of the private one (the root .htaccess has one too). */
function insight_prepare_dirs(): void
{
    foreach ([INSIGHT_PRIVATE_DIR . 'tmp', INSIGHT_PRIVATE_DIR . 'pages', INSIGHT_IMAGE_DIR] as $d) {
        if (!is_dir($d) && !@mkdir($d, 0755, true) && !is_dir($d)) {
            throw new RuntimeException("cannot create $d");
        }
    }
    $deny = INSIGHT_PRIVATE_DIR . '.htaccess';
    if (!is_file($deny)) {
        file_put_contents($deny, "# Uploaded demo pages: only index.php may send these, with its sandbox header.\n"
            . "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
    }
}

function insight_remove_dir(string $dir): void
{
    // Only ever a folder this module made.
    if (!is_dir($dir) || !preg_match('#/insights-private/pages/[0-9a-f]{32}$#', $dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

/** Unpack a demo zip, refusing anything that could write outside $dir or fill the disk. */
function insight_unpack_zip(string $zipFile, string $dir): void
{
    $bad = fn (string $m) => new InsightError('bad_zip', $m, 'file');
    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::RDONLY) !== true) {
        throw $bad('This is not a working .zip file. Create the zip again and retry.');
    }
    try {
        $files = [];
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = $st === false ? '' : (string) $st['name'];
            if ($name === '' || preg_match('/[\x00-\x1F\\\\:]/', $name) || $name[0] === '/' || preg_match('#(?:^|/)\.\.?(?:/|$)#', $name) || strlen($name) > 240 || !mb_check_encoding($name, 'UTF-8')) {
                throw $bad('The zip contains an unsafe file path ("' . mb_substr(mb_scrub($name, 'UTF-8'), 0, 80) . '"). Zip the page\'s own folder and try again.');
            }
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX
                && !in_array(($attr >> 16) & 0170000, [0, 0100000, 0040000], true)) {
                throw $bad("The zip contains a link (\"$name\"). Replace it with the real file.");
            }
            if (str_ends_with($name, '/') || str_starts_with($name, '__MACOSX/') || in_array(basename($name), ['.DS_Store', 'Thumbs.db', 'desktop.ini'], true)) {
                continue; // folders, and what macOS and Windows add on their own
            }
            if (!empty($st['encryption_method'])) {
                throw $bad('The zip is password-protected. Create it without a password.');
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (preg_match('#(?:^|/)(?:\.|(?:readme|license|licence)$)#i', $name) || in_array($ext, ['md', 'txt', 'map', 'ico'], true)) {
                continue; // notes and leftovers AI tools and editors add; the page works without them, so they are never stored
            }
            if (!isset(INSIGHT_FILE_TYPES[$ext])) {
                throw new InsightError('file_type_not_allowed', "The zip contains \"$name\". Only html, css, js, json, webp, png, jpg, svg, woff2 and mp4 files are allowed.", 'file', 415);
            }
            $total += (int) $st['size'];
            if ($total > INSIGHT_ZIP_MAX_BYTES || ($st['size'] > 1048576 && $st['size'] > INSIGHT_ZIP_MAX_RATIO * max(1, $st['comp_size']))) {
                throw $bad('The zip unpacks to far more data than allowed (80 MB). It was rejected.');
            }
            $files[$i] = $name;
            if (count($files) > INSIGHT_ZIP_MAX_FILES) {
                throw $bad('The zip has more than ' . INSIGHT_ZIP_MAX_FILES . ' files.');
            }
        }
        // Drop the one folder everything is in, if there is one.
        $tops = array_unique(array_map(fn ($n) => strstr($n, '/', true) ?: '', $files));
        $strip = count($tops) === 1 && reset($tops) !== '' ? reset($tops) . '/' : '';
        $main = insight_pick_main(array_map(fn ($n) => substr($n, strlen($strip)), $files));
        if ($main === null) {
            throw $bad('The zip has no page to open first. Name the main page index.html and try again.');
        }
        $written = 0;
        foreach ($files as $i => $name) {
            // Counted while reading: the sizes a zip claims can be false.
            $in = $zip->getStreamIndex($i);
            $data = $in ? stream_get_contents($in, INSIGHT_ZIP_MAX_BYTES - $written + 1) : false;
            if ($in) {
                fclose($in);
            }
            if ($data === false) {
                throw $bad("\"$name\" in the zip is damaged. Create the zip again and retry.");
            }
            $written += strlen($data);
            if ($written > INSIGHT_ZIP_MAX_BYTES) {
                throw $bad('The zip unpacks to far more data than allowed (80 MB). It was rejected.');
            }
            if (strlen($data) !== (int) $zip->statIndex($i)['size']) {
                throw $bad("\"$name\" in the zip is damaged. Create the zip again and retry.");
            }
            insight_store_page_file($dir, substr($name, strlen($strip)), $data);
        }
        if ($main !== 'index.html' && file_put_contents("$dir/.main", $main) === false) {
            throw new RuntimeException("cannot write $dir/.main");
        }
    } finally {
        $zip->close();
    }
}

/** The page a zip opens with: the index.html nearest the top, else the only .html nearest the top. Null when that is not clear. */
function insight_pick_main(array $files): ?string
{
    $html = array_filter($files, fn ($n) => strtolower(pathinfo($n, PATHINFO_EXTENSION)) === 'html');
    foreach ([array_filter($html, fn ($n) => strtolower(basename($n)) === 'index.html'), $html] as $set) {
        if ($set) {
            $depth = min(array_map(fn ($n) => substr_count($n, '/'), $set));
            $set = array_values(array_filter($set, fn ($n) => substr_count($n, '/') === $depth));
            return count($set) === 1 ? $set[0] : null;
        }
    }
    return null;
}

/** That page's path, ready for a URL. Files keep their folders, so "../css/a.css" in it still works. */
function insight_page_main(array $upload): string
{
    $f = INSIGHT_PRIVATE_DIR . 'pages/' . $upload['id'] . '/.main';
    $main = is_file($f) ? (string) file_get_contents($f) : 'index.html';
    return implode('/', array_map('rawurlencode', explode('/', $main)));
}

/** Check one demo file is what its name says, and write it (plus a gzip copy of text files, so nothing is compressed per visit). */
function insight_store_page_file(string $dir, string $name, string $data): void
{
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $ok = match ($ext) {
        'png' => str_starts_with($data, "\x89PNG\r\n\x1a\n"),
        'jpg', 'jpeg' => str_starts_with($data, "\xFF\xD8\xFF"),
        'webp' => str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP',
        'woff2' => str_starts_with($data, 'wOF2'),
        'mp4' => substr($data, 4, 4) === 'ftyp',
        'html' => mb_check_encoding($data, 'UTF-8') && !str_contains($data, "\0") && preg_match('/<[a-z!]/i', $data),
        default => mb_check_encoding($data, 'UTF-8') && !str_contains($data, "\0"),
    };
    if (!$ok) {
        throw new InsightError('file_content_mismatch', in_array($ext, ['html', 'css', 'js', 'json', 'svg'], true)
            ? "\"$name\" is not a readable $ext file. Save it as UTF-8 text and try again."
            : "\"$name\" is not really a $ext file.", 'file', 415);
    }
    if ($ext === 'html') {
        $data = insight_add_shim($data);
    }
    $path = $dir . '/' . $name;
    if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true) && !is_dir(dirname($path))) {
        throw new RuntimeException('cannot create ' . dirname($path));
    }
    if (file_put_contents($path, $data) !== strlen($data)) {
        throw new RuntimeException("cannot write $path");
    }
    if (in_array($ext, ['html', 'css', 'js', 'json', 'svg'], true) && strlen($data) > 1024) {
        file_put_contents($path . '.gz', gzencode($data, 7));
    }
}

/**
 * First script in every uploaded page. Two jobs:
 *  1. If the page is ever opened WITHOUT the sandbox (say a proxy dropped the
 *     header), it would run as drawlead.com. Stop and blank it instead.
 *  2. The sandbox makes localStorage, sessionStorage and cookies throw errors,
 *     which would stop most carts dead. Give the page in-memory ones, gone
 *     when the page closes.
 */
function insight_demo_shim(): string
{
    return '<script>(function(w,d){'
        . 'if(typeof w.origin==="string"&&w.origin!=="null"){d.documentElement.innerHTML="";w.stop();throw new Error("demo opened without its sandbox")}'
        . 'function mem(){var m=Object.create(null),a={getItem:function(k){k=String(k);return k in m?m[k]:null},setItem:function(k,v){m[String(k)]=String(v)},removeItem:function(k){delete m[String(k)]},clear:function(){for(var k in m)delete m[k]},key:function(i){var k=Object.keys(m)[i];return k===undefined?null:k}};'
        . 'return new Proxy(m,{get:function(t,k){return k==="length"?Object.keys(m).length:a[k]||(typeof k==="string"?m[k]:undefined)},set:function(t,k,v){m[k]=String(v);return true}})}'
        . '["localStorage","sessionStorage"].forEach(function(n){try{w[n].length}catch(e){Object.defineProperty(w,n,{value:mem(),configurable:true})}});'
        . 'try{d.cookie}catch(e){var c={};Object.defineProperty(d,"cookie",{configurable:true,get:function(){return Object.keys(c).map(function(k){return k+"="+c[k]}).join("; ")},set:function(s){var p=String(s).split(";")[0],i=p.indexOf("=");if(i>0)c[p.slice(0,i).trim()]=p.slice(i+1).trim()}})}'
        . '})(window,document)</script>';
}

function insight_add_shim(string $html): string
{
    // Straight after <head>, else <html>, else the doctype: always before the page's own scripts.
    foreach (['/<head(?:\s[^>]*)?>/i', '/<html(?:\s[^>]*)?>/i', '/<!doctype[^>]*>/i'] as $re) {
        if (preg_match($re, $html, $m, PREG_OFFSET_CAPTURE)) {
            $before = substr($html, 0, $m[0][1]);
            if (stripos($before, '<script') === false) {
                $at = $m[0][1] + strlen($m[0][0]);
                return substr($html, 0, $at) . insight_demo_shim() . substr($html, $at);
            }
        }
    }
    return '<!DOCTYPE html>' . insight_demo_shim() . $html;
}

/** Writes uploads/insights/$name (WebP), a -800 copy for cards and, for covers, an -og.jpg for social cards. Returns [w, h]. */
function insight_write_images(string $src, string $name, bool $social): array
{
    $info = @getimagesize($src);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        throw new InsightError('file_content_mismatch', 'This is not a working PNG, JPG or WebP image.', 'file', 415);
    }
    if ($info[0] * $info[1] > INSIGHT_IMAGE_MAX_PIXELS) {
        throw new InsightError('image_too_large', "The image is {$info[0]} × {$info[1]} pixels. Make it 2000 pixels wide or less and try again.", 'file', 413);
    }
    if (!function_exists('imagewebp')) {
        throw new RuntimeException('GD has no WebP support');
    }
    insight_prepare_dirs();
    if (insight_memory_bytes() < 256 * 1048576) {
        @ini_set('memory_limit', '256M');
    }
    $im = @imagecreatefromstring((string) file_get_contents($src));
    if (!$im) {
        throw new InsightError('file_content_mismatch', 'This image could not be opened. Animated images are not supported.', 'file', 415);
    }
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $turn = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($src) ?: [])['Orientation'] ?? 0)] ?? 0;
        if ($turn && ($r = imagerotate($im, $turn, 0))) {
            $im = $r;
        }
    }
    imagepalettetotruecolor($im);
    $scale = function (GdImage $im, int $max): GdImage {
        if (imagesx($im) <= $max) {
            return $im;
        }
        imagealphablending($im, false);
        return imagescale($im, $max, -1, IMG_BICUBIC) ?: $im;
    };
    $save = function (GdImage $im, string $file): void {
        imagealphablending($im, false);
        imagesavealpha($im, true);
        if (!imagewebp($im, $file, 82)) {
            throw new RuntimeException("cannot write $file");
        }
    };
    $big = $scale($im, 1600);
    $save($big, INSIGHT_IMAGE_DIR . $name);
    if (imagesx($big) > 800) {
        $save($scale($big, 800), INSIGHT_IMAGE_DIR . substr($name, 0, -5) . '-800.webp');
    }
    if ($social) {
        // JPG, not WebP: some apps still can't show a WebP link preview.
        $og = $scale($big, 1200);
        $flat = imagecreatetruecolor(imagesx($og), imagesy($og));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $og, 0, 0, 0, 0, imagesx($og), imagesy($og));
        imagejpeg($flat, INSIGHT_IMAGE_DIR . substr($name, 0, -5) . '-og.jpg', 84);
    }
    return [imagesx($big), imagesy($big)];
}

function insight_memory_bytes(): int
{
    $v = trim((string) ini_get('memory_limit'));
    if ($v === '' || $v === '-1') {
        return PHP_INT_MAX;
    }
    return (int) $v * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($v, -1))] ?? 1);
}

/** ['src', 'srcset', 'w', 'h', 'og'] for an image upload, or null. */
function insight_image(PDO $pdo, ?string $uploadId): ?array
{
    $up = $uploadId ? insight_upload($pdo, $uploadId) : null;
    if (!$up || $up['kind'] !== 'image' || $up['status'] !== 'ready') {
        return null;
    }
    $src = UPLOAD_URL . $up['path'];
    $stem = substr($up['path'], 0, -5);
    $small = is_file(UPLOAD_DIR . $stem . '-800.webp') ? UPLOAD_URL . $stem . '-800.webp' : '';
    return [
        'src' => $src, 'small' => $small ?: $src, 'w' => (int) $up['width'], 'h' => (int) $up['height'],
        'srcset' => $small ? "$small 800w, $src {$up['width']}w" : '',
        'og' => is_file(UPLOAD_DIR . $stem . '-og.jpg') ? UPLOAD_URL . $stem . '-og.jpg' : $src,
    ];
}

/** A cover as <img>, with its size. $eager for the one on the first screen. */
function insight_cover_tag(PDO $pdo, array $row, string $sizes, bool $eager): string
{
    $img = insight_image($pdo, $row['cover_upload_id']);
    if (!$img) {
        return '';
    }
    return '<img src="' . h($img['small']) . '"' . ($img['srcset'] ? ' srcset="' . h($img['srcset']) . '" sizes="' . h($sizes) . '"' : '')
        . ' alt="' . h($row['cover_alt']) . '" width="' . $img['w'] . '" height="' . $img['h'] . '"'
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">';
}

// ── Sending a demo ──

/**
 * Send one file of an uploaded page and stop. The sandbox header goes on every
 * response, errors included. $private: a preview, never stored by any cache.
 */
function insight_serve_file(?array $upload, string $rel, bool $private): never
{
    while (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Security-Policy: ' . INSIGHT_DEMO_CSP);
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Sandboxed pages have no origin, so their fonts, modules and fetch() calls
    // count as cross-site. These files are public and never use cookies.
    header('Access-Control-Allow-Origin: *');

    $rel = $rel === '' ? 'index.html' : $rel;
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $file = false;
    if ($upload && $upload['kind'] === 'page' && $upload['status'] === 'ready' && isset(INSIGHT_FILE_TYPES[$ext]) && !str_contains($rel, "\0")) {
        $root = realpath(INSIGHT_PRIVATE_DIR . 'pages/' . $upload['id']);
        $file = $root ? realpath($root . '/' . $rel) : false;
        if ($file !== false && (!str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file))) {
            $file = false;
        }
    }
    if ($file === false) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        exit("Not found.\n");
    }

    header('Content-Type: ' . INSIGHT_FILE_TYPES[$ext]);
    // "private": only the visitor's own browser keeps a copy, so unpublishing works at once everywhere else.
    header('Cache-Control: ' . ($private ? 'no-store, private' : ($ext === 'html' ? 'private, no-cache' : 'private, max-age=600')));
    if (is_file($file . '.gz')) {
        header('Vary: Accept-Encoding');
        if (preg_match('/\bgzip\b(?!\s*;\s*q=0(?:\.0*)?(?:,|$))/i', (string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''))) {
            @ini_set('zlib.output_compression', '0');
            header('Content-Encoding: gzip');
            $file .= '.gz';
        }
    }
    $size = (int) filesize($file);
    $etag = '"' . substr($upload['id'], 0, 12) . '-' . dechex($size) . '"';
    if (!$private) {
        header('ETag: ' . $etag);
        if (str_contains((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), $etag)) {
            header_remove('Content-Encoding');
            http_response_code(304);
            exit;
        }
    }
    $start = 0;
    $end = $size - 1;
    if ($ext === 'mp4') { // iPhones only play video from servers that support ranges
        header('Accept-Ranges: bytes');
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
            $start = $m[1] === '' ? max(0, $size - (int) $m[2]) : (int) $m[1];
            $end = $m[1] !== '' && $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
            if ($start > $end) {
                http_response_code(416);
                header("Content-Range: bytes */$size");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$size");
        }
    }
    header('Content-Length: ' . ($end - $start + 1));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
        $fh = fopen($file, 'rb');
        fseek($fh, $start);
        for ($left = $end - $start + 1; $left > 0 && !feof($fh) && !connection_aborted();) {
            $chunk = fread($fh, min(262144, $left));
            echo $chunk;
            flush();
            $left -= strlen($chunk);
        }
        fclose($fh);
    }
    exit;
}

// ── API keys ──

const INSIGHT_SCOPES = [
    'insights:read' => 'Read insights',
    'insights:write' => 'Upload files, create, edit and delete insights',
    'insights:publish' => 'Publish, schedule and unpublish',
];

/** Returns the new key. This is the only time it exists in readable form: the database keeps a hash. */
function api_key_create(PDO $pdo, string $name, array $scopes, int $userId): string
{
    $name = insight_text($name, 'name', 'The name', 120);
    $scopes = array_values(array_intersect(array_keys(INSIGHT_SCOPES), $scopes));
    if ($name === '') {
        throw new InsightError('required', 'Give the key a name, so you know later what uses it.', 'name');
    }
    if (!$scopes) {
        throw new InsightError('required', 'Tick at least one thing this key may do.', 'scopes');
    }
    $key = 'dl_live_' . bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO api_keys (name, key_hint, key_hash, scopes, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$name, 'dl_live_…' . substr($key, -4), hash('sha256', $key), implode(' ', $scopes), $userId, insight_now()]);
    return $key;
}

// ── Log and housekeeping ──

/** $actor = ['type' => 'user'|'key', 'id' => …, 'name' => …]. Never throws: a full log must not undo a finished write. */
function insight_log(PDO $pdo, array $actor, string $action, ?int $insightId, ?int $http = null, string $detail = ''): void
{
    try {
        $pdo->prepare('INSERT INTO insight_log (created_at, actor_type, actor_id, actor_name, action, insight_id, http_status, detail, ip) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([insight_now(), $actor['type'], $actor['id'], mb_substr($actor['name'], 0, 120), $action, $insightId, $http, mb_substr($detail, 0, 500), (string) ($_SERVER['REMOTE_ADDR'] ?? '')]);
    } catch (Throwable $e) {
        error_log('insight_log: ' . $e->getMessage());
    }
}

/** Empty the 30-day trash, and delete uploaded pages no insight uses any more. Runs from the admin list and API writes. */
function insights_housekeeping(PDO $pdo): void
{
    try {
        $pdo->prepare('DELETE FROM insights WHERE deleted_at < ?')->execute([insight_now(-INSIGHT_TRASH_DAYS * 86400)]);
        $stmt = $pdo->prepare(
            "SELECT u.id FROM insight_uploads u LEFT JOIN insights i ON i.file_upload_id = u.id
             WHERE u.kind = 'page' AND u.status <> 'deleted' AND u.created_at < ? AND i.id IS NULL LIMIT 20"
        );
        $stmt->execute([insight_now(-2 * 86400)]); // a form may still be open with a fresh upload
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            insight_remove_dir(INSIGHT_PRIVATE_DIR . 'pages/' . $id);
            $pdo->prepare("UPDATE insight_uploads SET status = 'deleted' WHERE id = ?")->execute([$id]);
        }
        $pdo->prepare('DELETE FROM api_idempotency WHERE created_at < ?')->execute([insight_now(-86400)]);
        $pdo->prepare('DELETE FROM api_rate_limits WHERE window_start < ?')->execute([time() - 3600]);
    } catch (Throwable $e) {
        error_log('insights_housekeeping: ' . $e->getMessage());
    }
}

// ── Sitemap and RSS ──

/** Published insights Google may index, newest first. */
function insights_indexable(PDO $pdo, int $limit = 5000): array
{
    if (!insights_ready($pdo)) {
        return [];
    }
    insights_publish_due($pdo);
    return $pdo->query("SELECT * FROM insights WHERE status = 'published' AND deleted_at IS NULL AND robots_index <> 'noindex' ORDER BY publish_at DESC, id DESC LIMIT $limit")->fetchAll();
}

function insights_rss(PDO $pdo): string
{
    $base = site_base_url();
    $x = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    $rows = insights_indexable($pdo, 30);
    $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel>'
        . '<title>Drawlead Insights</title><link>' . $x("$base/insights") . '</link>'
        . '<description>Articles and live sample pages from Drawlead.</description>'
        . '<atom:link href="' . $x("$base/insights/feed.xml") . '" rel="self" type="application/rss+xml"/>';
    foreach ($rows as $r) {
        $out .= "\n<item><title>" . $x($r['title']) . '</title><link>' . $x(insight_url($r)) . '</link>'
            . '<guid isPermaLink="false">drawlead-insight-' . (int) $r['id'] . '</guid>'
            . '<pubDate>' . insight_ist($r['publish_at'], DATE_RSS) . '</pubDate><dc:creator>' . $x($r['author']) . '</dc:creator>'
            . ($r['category'] !== '' ? '<category>' . $x($r['category']) . '</category>' : '')
            . '<description>' . $x($r['summary']) . '</description></item>';
    }
    return $out . "\n</channel></rss>\n";
}

/** The $seo array (seo_head_tags()) of one insight, JSON-LD included. */
function insight_seo(PDO $pdo, array $row): array
{
    $url = insight_url($row);
    $cover = insight_image($pdo, $row['cover_upload_id']);
    $social = insight_image($pdo, $row['og_image_upload_id']) ?? $cover;
    $row['og_image'] = $social ? site_base_url() . $social['og'] : '';
    $row['robots_follow'] = 'follow';
    $seo = build_seo_from_row($row, '/insights/' . insight_live_slug($row), $row['title'], $row['summary'], 'article');

    $article = [
        '@type' => 'Article', 'headline' => $row['title'], 'description' => $seo['description'],
        'inLanguage' => $row['language'], 'author' => ['@type' => $row['author'] === 'Drawlead' ? 'Organization' : 'Person', 'name' => $row['author']],
        'publisher' => ['@type' => 'Organization', 'name' => 'Drawlead', 'url' => site_base_url() . '/'],
        'datePublished' => insight_ist($row['publish_at'] ?? $row['created_at'], DATE_ATOM),
        'dateModified' => insight_ist(max($row['updated_at'], (string) $row['publish_at']), DATE_ATOM),
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
    ];
    if ($cover) {
        $article['image'] = ['@type' => 'ImageObject', 'url' => site_base_url() . $cover['src'], 'width' => $cover['w'], 'height' => $cover['h']];
    }
    if ($row['category'] !== '') {
        $article['articleSection'] = $row['category'];
    }
    if ($tags = insight_tags($row)) {
        $article['keywords'] = implode(', ', $tags);
    }
    $graph = [$article];
    // Admin → SEO → Schema can print breadcrumbs on every page; only add ours when it doesn't.
    if (!seo_schema_settings($pdo)['breadcrumbs_enabled']) {
        $crumbs = [['Home', site_base_url() . '/'], ['Insights', site_base_url() . '/insights'], [$row['title'], $url]];
        $graph[] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(
            fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]], $crumbs, array_keys($crumbs)
        )];
    }
    if ($faqs = insight_faqs((string) $row['body_html'])) {
        $graph[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(
            fn ($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs
        )];
    }
    $seo['schema'] = ['@context' => 'https://schema.org', '@graph' => $graph];
    $seo['feed'] = '/insights/feed.xml';
    return $seo;
}
