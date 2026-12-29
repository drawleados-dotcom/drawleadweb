<?php
/**
 * The Insights API, https://drawlead.com/api/v1 (index.php sends every
 * /api/v1 request here, without starting a session). The rules live in
 * includes/insights.php; this file is keys, limits, routing and JSON.
 * Documentation: _dev/docs/INSIGHTS_API.md
 */
require_once __DIR__ . '/insights.php';

const API_RATE_LIMIT = 60; // requests a minute

function insights_api(PDO $pdo, string $uri): never
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $path = substr($uri, strlen('/api/v1')) ?: '/';
    $key = null;
    $insightId = null;
    $idem = null;
    $detail = '';
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    try {
        if (!insights_ready($pdo)) {
            throw new InsightError('not_ready', 'The Insights database update has not been run yet (Admin → Migrations → 040).', null, 503);
        }
        // The one address that needs no key: its token is the login, and works once.
        if (preg_match('#^/uploads/([0-9a-f]{32})/file$#', $path, $m)) {
            api_rate_limit($pdo, 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? ''));
            api_method($method, ['PUT']);
            $up = insight_upload($pdo, $m[1]);
            $token = $_GET['token'] ?? '';
            if (!$up || !is_string($token)) {
                throw new InsightError('invalid_upload_url', 'This upload link is not valid. Ask for a new one with POST /uploads.', null, 403);
            }
            $actor = $up['api_key_id'] !== null
                ? ['type' => 'key', 'id' => (int) $up['api_key_id'], 'name' => api_name_of($pdo, 'api_keys', (int) $up['api_key_id'])]
                : ['type' => 'user', 'id' => (int) $up['user_id'], 'name' => api_name_of($pdo, 'users', (int) $up['user_id'])];
            try {
                $up = insight_upload_receive($pdo, $up, $token);
            } catch (Throwable $e) {
                insight_log($pdo, $actor, 'upload file', null, $e instanceof InsightError ? $e->http : 500, $up['filename'] . ': ' . ($e instanceof InsightError ? $e->errorCode : 'server_error'));
                throw $e;
            }
            insight_log($pdo, $actor, 'upload file', null, 200, $up['filename']);
            api_reply(200, api_upload_json($pdo, $up));
        }

        $key = api_authenticate($pdo);
        $body = in_array($method, ['POST', 'PATCH', 'PUT'], true) ? api_body() : [];
        if ($method === 'POST') {
            $idem = api_idempotency_begin($pdo, $key, $path, $body);
        }

        if ($path === '/ping') {
            api_method($method, ['GET']);
            api_reply(200, ['ok' => true, 'site' => (string) parse_url(site_base_url(), PHP_URL_HOST), 'key_name' => $key['name'], 'scopes' => $key['scopes']]);
        }

        if ($path === '/uploads') {
            api_method($method, ['POST']);
            api_scope($key, 'insights:write');
            foreach (['filename', 'content_type', 'size'] as $f) {
                if (!array_key_exists($f, $body)) {
                    throw new InsightError('required', "Add $f. POST /uploads needs filename, content_type and size.", $f);
                }
            }
            api_content_type_check($body['filename'], $body['content_type']);
            $out = insight_upload_create($pdo, $body['filename'], $body['size'], ['api_key_id' => $key['id']]);
            api_finish($pdo, $key, $idem, 201, $out, 'create upload', null, (string) $body['filename']);
        }

        if ($path === '/insights') {
            api_method($method, ['GET', 'POST']);
            insights_publish_due($pdo);
            if ($method === 'GET') {
                api_scope($key, 'insights:read');
                api_reply(200, api_list($pdo));
            }
            api_scope($key, 'insights:write');
            $detail = implode(', ', array_keys($body));
            $row = insight_save($pdo, null, $body, in_array('insights:publish', $key['scopes'], true));
            insights_housekeeping($pdo);
            api_finish($pdo, $key, $idem, 201, insight_json($pdo, $row, true), 'create insight', (int) $row['id'], $row['title']);
        }

        if (preg_match('#^/insights/(\d{1,9})(?:/(publish|unpublish))?$#', $path, $m)) {
            $action = $m[2] ?? '';
            api_method($method, $action !== '' ? ['POST'] : ['GET', 'PATCH', 'DELETE']);
            api_scope($key, $action !== '' ? 'insights:publish' : ($method === 'GET' ? 'insights:read' : 'insights:write'));
            $insightId = (int) $m[1];
            insights_publish_due($pdo);
            $row = insight_by_id($pdo, $insightId);
            if (!$row) {
                $insightId = null;
                throw new InsightError('not_found', "There is no insight with the ID {$m[1]}. It may be in the trash.", 'id', 404);
            }
            if ($method === 'GET') {
                api_reply(200, insight_json($pdo, $row, true));
            }
            if ($action === 'publish' || $action === 'unpublish') {
                $row = $action === 'publish' ? insight_publish($pdo, $row) : insight_unpublish($pdo, $row);
                api_finish($pdo, $key, $idem, 200, insight_json($pdo, $row, true), $action . ' insight', $insightId);
            }
            if ($method === 'DELETE') {
                if ($row['status'] !== 'draft') {
                    api_scope($key, 'insights:publish', 'This insight is live or scheduled, so deleting it takes it off the site. That needs the insights:publish scope.');
                }
                $row = insight_trash($pdo, $row);
                insights_housekeeping($pdo);
                $json = insight_json($pdo, $row, false);
                $json['trashed'] = true;
                $json['deleted_for_good_at'] = insight_ist(gmdate('Y-m-d H:i:s', strtotime($row['deleted_at'] . ' UTC') + INSIGHT_TRASH_DAYS * 86400), DATE_ATOM);
                api_finish($pdo, $key, null, 200, $json, 'trash insight', $insightId);
            }
            if (!$body) {
                throw new InsightError('required', 'Send at least one field to change.');
            }
            $detail = implode(', ', array_keys($body));
            $row = insight_save($pdo, $row, $body, in_array('insights:publish', $key['scopes'], true));
            api_finish($pdo, $key, null, 200, insight_json($pdo, $row, true), 'edit insight', $insightId, $detail);
        }

        throw new InsightError('not_found', "There is nothing at $method /api/v1" . mb_substr($path, 0, 100) . '.', null, 404);
    } catch (Throwable $e) {
        if ($idem) { // a failed request may be corrected and sent again with the same key
            $pdo->prepare('DELETE FROM api_idempotency WHERE api_key_id = ? AND idem_key = ? AND response_code IS NULL')->execute([$key['id'], $idem]);
        }
        $known = $e instanceof InsightError;
        if (!$known) {
            error_log('Insights API: ' . $e);
        }
        $http = $known ? $e->http : 500;
        if ($key && $method !== 'GET') {
            insight_log($pdo, ['type' => 'key', 'id' => $key['id'], 'name' => $key['name']], "$method $path", $insightId, $http, ($known ? $e->errorCode : 'server_error') . ($detail !== '' ? " ($detail)" : ''));
        }
        api_reply($http, ['error' => [
            'code' => $known ? $e->errorCode : 'server_error',
            'message' => $known ? $e->getMessage() : 'Something went wrong on our side. Try again in a minute.',
            'field' => $known ? $e->field : null,
        ]]);
    }
}

function api_reply(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
    exit;
}

/** Log a finished write, remember the reply for its Idempotency-Key, and send it. */
function api_finish(PDO $pdo, array $key, ?string $idem, int $status, array $data, string $action, ?int $insightId, string $detail = ''): never
{
    if ($idem) {
        $pdo->prepare('UPDATE api_idempotency SET response_code = ?, response_body = ? WHERE api_key_id = ? AND idem_key = ?')
            ->execute([$status, json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $key['id'], $idem]);
    }
    insight_log($pdo, ['type' => 'key', 'id' => $key['id'], 'name' => $key['name']], $action, $insightId, $status, $detail);
    api_reply($status, $data);
}

function api_method(string $method, array $allowed): void
{
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        throw new InsightError('method_not_allowed', "$method does not work here. Use " . implode(' or ', $allowed) . '.', null, 405);
    }
}

function api_scope(array $key, string $scope, string $message = ''): void
{
    if (!in_array($scope, $key['scopes'], true)) {
        throw new InsightError('missing_scope', $message ?: "This API key is not allowed to do this. It needs the $scope scope.", null, 403);
    }
}

function api_name_of(PDO $pdo, string $table, int $id): string
{
    $stmt = $pdo->prepare('SELECT name FROM ' . ($table === 'users' ? 'users' : 'api_keys') . ' WHERE id = ?');
    $stmt->execute([$id]);
    return (string) $stmt->fetchColumn();
}

/** The Authorization header, wherever this server put it. */
function api_auth_header(): string
{
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'REDIRECT_REDIRECT_HTTP_AUTHORIZATION'] as $k) {
        if (!empty($_SERVER[$k])) {
            return (string) $_SERVER[$k];
        }
    }
    foreach (function_exists('getallheaders') ? getallheaders() : [] as $k => $v) {
        if (strcasecmp($k, 'Authorization') === 0) {
            return (string) $v;
        }
    }
    return '';
}

function api_authenticate(PDO $pdo): array
{
    $fail = function (string $code, string $message) use ($pdo): never {
        api_rate_limit($pdo, 'ip:' . ($_SERVER['REMOTE_ADDR'] ?? '')); // slows down guessing
        header('WWW-Authenticate: Bearer');
        throw new InsightError($code, $message, null, 401);
    };
    $header = api_auth_header();
    if ($header === '') {
        $fail('missing_key', 'Add your API key in the header: Authorization: Bearer <key>');
    }
    if (!preg_match('/^Bearer\s+(dl_live_[0-9a-f]{48})\s*$/i', $header, $m)) {
        $fail('invalid_key', 'This API key is not valid. Check that you copied all of it.');
    }
    $stmt = $pdo->prepare('SELECT * FROM api_keys WHERE key_hash = ?');
    $stmt->execute([hash('sha256', $m[1])]);
    $row = $stmt->fetch();
    if (!$row) {
        $fail('invalid_key', 'This API key is not valid. Check that you copied all of it.');
    }
    if ($row['revoked_at'] !== null) {
        $fail('revoked_key', 'This API key was revoked. Create a new one in Admin → API keys.');
    }
    api_rate_limit($pdo, 'key:' . $row['id']);
    $pdo->prepare('UPDATE api_keys SET last_used_at = ? WHERE id = ?')->execute([insight_now(), $row['id']]);
    return ['id' => (int) $row['id'], 'name' => $row['name'], 'scopes' => explode(' ', $row['scopes'])];
}

function api_rate_limit(PDO $pdo, string $bucket): void
{
    $window = intdiv(time(), 60) * 60;
    // LAST_INSERT_ID() hands back this request's own number, even with many at once.
    $pdo->prepare('INSERT INTO api_rate_limits (bucket, window_start, hits) VALUES (?, ?, LAST_INSERT_ID(1)) ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)')->execute([$bucket, $window]);
    $hits = (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    header('X-RateLimit-Limit: ' . API_RATE_LIMIT);
    header('X-RateLimit-Remaining: ' . max(0, API_RATE_LIMIT - $hits));
    if ($hits > API_RATE_LIMIT) {
        $wait = max(1, $window + 60 - time());
        header('Retry-After: ' . $wait);
        throw new InsightError('rate_limited', 'Too many requests. The limit is ' . API_RATE_LIMIT . " a minute. Try again in $wait seconds.", null, 429);
    }
}

function api_body(): array
{
    $raw = (string) file_get_contents('php://input', false, null, 0, 4 * 1024 * 1024 + 1);
    if (strlen($raw) > 4 * 1024 * 1024) {
        throw new InsightError('too_long', 'The request is larger than 4 MB. Send files with POST /uploads.', null, 413);
    }
    if (trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true, 32);
    if (!is_array($data) || ($data && array_is_list($data))) {
        throw new InsightError('invalid_json', 'The request body must be a JSON object.' . (json_last_error() ? ' ' . json_last_error_msg() . '.' : ''), null, 400);
    }
    return $data;
}

/**
 * Idempotency-Key: the same key and request again gets the first reply back,
 * for 24 hours. Returns the key to finish with, or null if none was sent.
 */
function api_idempotency_begin(PDO $pdo, array $key, string $path, array $body): ?string
{
    $idem = trim((string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''));
    if ($idem === '') {
        return null;
    }
    if (!preg_match('/^[\x21-\x7E]{1,190}$/', $idem)) {
        throw new InsightError('invalid_idempotency_key', 'The Idempotency-Key can be up to 190 letters, numbers and symbols, without spaces.', null, 400);
    }
    $hash = hash('sha256', $path . "\n" . json_encode($body));
    // Older than a day, or left behind by a request that crashed.
    $pdo->prepare('DELETE FROM api_idempotency WHERE api_key_id = ? AND idem_key = ? AND (created_at < ? OR (response_code IS NULL AND created_at < ?))')
        ->execute([$key['id'], $idem, insight_now(-86400), insight_now(-120)]);
    $ins = $pdo->prepare('INSERT IGNORE INTO api_idempotency (api_key_id, idem_key, request_hash, created_at) VALUES (?, ?, ?, ?)');
    $ins->execute([$key['id'], $idem, $hash, insight_now()]);
    if ($ins->rowCount() === 1) {
        return $idem;
    }
    $stmt = $pdo->prepare('SELECT * FROM api_idempotency WHERE api_key_id = ? AND idem_key = ?');
    $stmt->execute([$key['id'], $idem]);
    $row = $stmt->fetch();
    if ($row && $row['request_hash'] !== $hash) {
        throw new InsightError('idempotency_key_reused', 'This Idempotency-Key was already used for a different request. Use a new one.', null, 409);
    }
    if (!$row || $row['response_code'] === null) {
        throw new InsightError('in_progress', 'The first request with this Idempotency-Key is still running. Try again in a moment.', null, 409);
    }
    header('Idempotency-Replayed: true');
    http_response_code((int) $row['response_code']);
    header('Content-Type: application/json; charset=UTF-8');
    exit($row['response_body'] . "\n");
}

function api_content_type_check($filename, $type): void
{
    $types = [
        'html' => ['text/html'], 'zip' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
        'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'webp' => ['image/webp'],
    ];
    $ext = is_string($filename) ? strtolower(pathinfo($filename, PATHINFO_EXTENSION)) : '';
    $type = is_string($type) ? strtolower(trim(explode(';', $type)[0])) : '';
    if (isset($types[$ext]) && !in_array($type, $types[$ext], true)) {
        throw new InsightError('content_type_mismatch', "content_type for a .$ext file must be {$types[$ext][0]}.", 'content_type');
    }
}

function api_list(PDO $pdo): array
{
    $get = function (string $k) : string {
        $v = $_GET[$k] ?? '';
        return is_string($v) ? trim($v) : '';
    };
    $f = ['status' => $get('status'), 'type' => $get('type'), 'q' => mb_substr($get('q'), 0, 100)];
    if ($f['status'] !== '' && !in_array($f['status'], ['draft', 'scheduled', 'published'], true)) {
        throw new InsightError('invalid_field', 'status must be draft, scheduled or published.', 'status');
    }
    if ($f['type'] !== '' && !in_array($f['type'], ['article', 'demo'], true)) {
        throw new InsightError('invalid_field', 'type must be article or demo.', 'type');
    }
    $page = $get('page') === '' ? 1 : (int) $get('page');
    if ($page < 1 || $page > 100000) {
        throw new InsightError('invalid_field', 'page must be a number from 1.', 'page');
    }
    $r = insights_find($pdo, $f, $page, 20);
    return [
        'insights' => array_map(fn ($row) => insight_json($pdo, $row, false), $r['rows']),
        'page' => $r['page'], 'pages' => $r['pages'], 'total' => $r['total'], 'per_page' => 20,
    ];
}

function api_upload_json(PDO $pdo, array $up): array
{
    $out = ['upload_id' => $up['id'], 'status' => $up['status'], 'filename' => $up['filename'], 'size' => (int) $up['size']];
    if ($up['kind'] === 'image') {
        $img = insight_image($pdo, $up['id']);
        return $out + ['url' => site_base_url() . $img['src'], 'width' => $img['w'], 'height' => $img['h']];
    }
    $base = site_base_url() . insight_preview_path($pdo, 'u', $up['id']);
    return $out + ['preview_url' => $base . '/demo', 'page_url' => $base . '/' . insight_page_main($up)];
}

/** One insight as the API returns it. $full adds the body. */
function insight_json(PDO $pdo, array $r, bool $full): array
{
    $isDemo = $r['type'] === 'demo';
    $preview = site_base_url() . insight_preview_path($pdo, 'i', (string) $r['id']);
    $cover = insight_image($pdo, $r['cover_upload_id']);
    $time = fn (?string $t) => $t === null ? null : insight_ist($t, DATE_ATOM);
    $out = [
        'id' => (int) $r['id'], 'slug' => insight_live_slug($r), 'type' => $r['type'], 'status' => $r['status'],
        'url' => insight_url($r), 'demo_url' => $isDemo ? insight_url($r) . '/demo' : null,
        'preview_url' => $preview, 'demo_preview_url' => $isDemo && $r['file_upload_id'] !== null ? $preview . '/demo' : null,
        'updated_at' => $time($r['updated_at']), 'publish_at' => $time($r['publish_at']), 'created_at' => $time($r['created_at']),
        'title' => $r['title'], 'summary' => $r['summary'], 'category' => $r['category'], 'tags' => insight_tags($r),
        'author' => $r['author'], 'language' => $r['language'],
        'cover_url' => $cover ? site_base_url() . $cover['src'] : null, 'cover_alt' => $r['cover_alt'],
        'views' => (int) $r['views'], 'demo_views' => (int) $r['demo_views'],
    ];
    if ($full) {
        $out += [
            'body_html' => (string) $r['body_html'],
            'file_upload_id' => $r['file_upload_id'], 'cover_upload_id' => $r['cover_upload_id'],
            'seo' => [
                'title' => $r['meta_title'], 'description' => $r['meta_description'], 'keyword' => $r['focus_keyword'],
                'canonical' => $r['canonical_url'], 'og_title' => $r['og_title'], 'og_description' => $r['og_description'],
                'og_image_upload_id' => $r['og_image_upload_id'], 'noindex' => $r['robots_index'] === 'noindex',
            ],
        ];
    }
    return $out;
}
