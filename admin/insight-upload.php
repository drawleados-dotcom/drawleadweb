<?php
/**
 * JSON behind the file and image fields in insight-edit.php. Reserves an upload
 * exactly as POST /api/v1/uploads does; the browser then PUTs the file to the
 * upload_url it gets back, so the admin and the API share one upload path.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/insights.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
$reply = function (int $status, array $data): never {
    http_response_code($status);
    exit(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
};
$u = current_user();
if (!$u || $u['role'] !== 'admin') {
    $reply(401, ['error' => ['message' => 'Your session has ended. Log in again in another tab, then retry.']]);
}
$token = $_POST['csrf_token'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
    $reply(403, ['error' => ['message' => 'Your session expired. Save your text somewhere, reload the page and try again.']]);
}
try {
    $reply(201, insight_upload_create($pdo, $_POST['filename'] ?? '', (int) ($_POST['size'] ?? 0), ['user_id' => (int) $u['id']]));
} catch (InsightError $e) {
    $reply($e->http, ['error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'field' => $e->field]]);
}
