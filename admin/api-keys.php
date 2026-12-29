<?php
/** Admin → API keys: create (shown once), revoke, last use, and the log of every write. Keys are for /api/v1. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/insights.php';
require_once __DIR__ . '/includes/insights-ui.php';
require_admin();
insights_admin_ready($pdo);

$u = current_user();
$actor = ['type' => 'user', 'id' => (int) $u['id'], 'name' => $u['name']];
$newKey = $error = '';
$form = ['name' => '', 'scopes' => ['insights:read', 'insights:write']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    if (($_POST['do'] ?? '') === 'revoke') {
        $stmt = $pdo->prepare('SELECT * FROM api_keys WHERE id = ? AND revoked_at IS NULL');
        $stmt->execute([(int) ($_POST['id'] ?? 0)]);
        if ($k = $stmt->fetch()) {
            $pdo->prepare('UPDATE api_keys SET revoked_at = ? WHERE id = ?')->execute([insight_now(), $k['id']]);
            insight_log($pdo, $actor, 'revoke API key', null, null, $k['name']);
            seo_flash('“' . $k['name'] . '” is revoked. Requests with that key now fail.');
        }
        seo_back('api-keys.php');
    }
    // The key is printed in this reply only, never kept in the session. The
    // one-use number stops a page reload from making a second key.
    $nonce = (string) ($_POST['once'] ?? '');
    if ($nonce === '' || !hash_equals((string) ($_SESSION['api_key_once'] ?? ''), $nonce)) {
        seo_back('api-keys.php');
    }
    $form = ['name' => (string) ($_POST['name'] ?? ''), 'scopes' => array_filter((array) ($_POST['scopes'] ?? []), 'is_string')];
    try {
        $newKey = api_key_create($pdo, $form['name'], $form['scopes'], (int) $u['id']);
        insight_log($pdo, $actor, 'create API key', null, null, $form['name'] . ' (' . implode(', ', $form['scopes']) . ')');
        $form = ['name' => '', 'scopes' => ['insights:read', 'insights:write']];
    } catch (InsightError $e) {
        $error = $e->getMessage();
    }
}
$_SESSION['api_key_once'] = bin2hex(random_bytes(16));

$keys = $pdo->query('SELECT k.*, u.name AS creator FROM api_keys k LEFT JOIN users u ON u.id = k.created_by ORDER BY k.revoked_at IS NOT NULL, k.id DESC')->fetchAll();
$log = $pdo->query('SELECT * FROM insight_log ORDER BY id DESC LIMIT 50')->fetchAll();

$pageTitle = 'API keys';
$pageSub = 'Let other tools add and publish insights.';
$activeNav = 'api-keys';
include __DIR__ . '/includes/header.php';
insights_admin_assets();
?>
<?= seo_flash_html() ?>
<?php if ($newKey !== ''): ?>
<section class="ins-live" aria-label="New API key">
  <h2>Copy this key now</h2>
  <p>You will not see it again. Keep it like a password: anyone who has it can use the API.</p>
  <?= insights_copy_field('API key', $newKey) ?>
  <?= insights_copy_field('API address', site_base_url() . '/api/v1') ?>
  <p class="ins-live__hint">Paste both into the tool that will use them. It must send the key as <code>Authorization: Bearer &lt;key&gt;</code>, from its server and never from a web page.</p>
</section>
<?php endif; ?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= h($error) ?></div><?php endif; ?>

<div class="card">
  <div class="card-title">Create an API key</div>
  <div class="card-desc">Use one key per tool, so you can revoke one without stopping the others.</div>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="once" value="<?= h($_SESSION['api_key_once']) ?>">
    <div class="field"><label for="name">Name</label><input type="text" id="name" name="name" maxlength="120" required value="<?= h($form['name']) ?>" placeholder="Drawlead OS"></div>
    <div class="field"><span class="ins-label">This key may</span>
      <?php foreach (INSIGHT_SCOPES as $s => $label): ?>
      <label class="checkbox-row ins-scope"><input type="checkbox" name="scopes[]" value="<?= $s ?>" <?= in_array($s, $form['scopes'], true) ? 'checked' : '' ?>><?= h($label) ?> <code><?= $s ?></code></label>
      <?php endforeach; ?></div>
    <button type="submit" name="do" value="create" class="btn btn-primary">Create key</button>
  </form>
</div>

<div class="card">
  <div class="card-title">Your keys</div>
  <?php if (!$keys): ?><div class="empty-state"><p>No API keys yet.</p></div><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Key</th><th>May</th><th>Last used (India)</th><th></th></tr></thead>
    <tbody><?php foreach ($keys as $k): ?>
      <tr<?= $k['revoked_at'] ? ' class="ins-off"' : '' ?>>
        <td class="t-name"><?= h($k['name']) ?><div class="t-sub">Created <?= h(insight_ist($k['created_at'], 'M j, Y')) ?><?= $k['creator'] ? ' by ' . h($k['creator']) : '' ?></div></td>
        <td><code><?= h($k['key_hint']) ?></code></td>
        <td><?= h(str_replace(['insights:', ' '], ['', ', '], $k['scopes'])) ?></td>
        <td><?= $k['last_used_at'] ? h(insight_ist($k['last_used_at'])) : 'Never' ?></td>
        <td><?php if ($k['revoked_at']): ?>Revoked <?= h(insight_ist($k['revoked_at'], 'M j, Y')) ?><?php else: ?>
          <form method="post" data-confirm="Revoke “<?= h($k['name']) ?>”? Anything using it stops working at once, and this can't be undone."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $k['id'] ?>"><button name="do" value="revoke" class="btn btn-danger btn-sm">Revoke</button></form><?php endif; ?></td>
      </tr><?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>

<div class="card">
  <div class="card-title">Activity</div>
  <div class="card-desc">The last 50 changes, from the admin and the API.</div>
  <?php if (!$log): ?><div class="empty-state"><p>Nothing yet.</p></div><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>When (India)</th><th>Who</th><th>What</th><th>Details</th><th>Result</th></tr></thead>
    <tbody><?php foreach ($log as $l): ?>
      <tr><td class="ins-date"><?= h(insight_ist($l['created_at'])) ?></td><td><?= h($l['actor_name']) ?><div class="t-sub"><?= $l['actor_type'] === 'key' ? 'API key' : 'Admin' ?></div></td>
        <td><?= h($l['action']) ?><?= $l['insight_id'] ? ' #' . (int) $l['insight_id'] : '' ?></td><td class="ins-detail"><?= h($l['detail']) ?></td><td><?= $l['http_status'] === null || $l['http_status'] < 400 ? 'Done' : 'Refused (' . (int) $l['http_status'] . ')' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div><?php endif; ?>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
