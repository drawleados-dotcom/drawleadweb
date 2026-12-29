<?php
/** Admin → Insights: the list, and the publish / unpublish / trash buttons on it. The form is insight-edit.php. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/insights.php';
require_once __DIR__ . '/includes/insights-ui.php';
require_admin();
insights_admin_ready($pdo);

$u = current_user();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $row = insight_by_id($pdo, (int) ($_POST['id'] ?? 0), true);
    $back = 'insights.php' . (preg_match('/^[a-z0-9=&%+._-]*$/i', (string) ($_POST['back'] ?? '')) && ($_POST['back'] ?? '') !== '' ? '?' . $_POST['back'] : '');
    if ($row) {
        try {
            $trashed = $row['deleted_at'] !== null;
            if ($do === 'publish' && !$trashed) {
                $row = insight_publish($pdo, $row);
                $_SESSION['insight_published'] = (int) $row['id'];
            } elseif ($do === 'unpublish' && !$trashed) {
                insight_unpublish($pdo, $row);
                seo_flash('“' . $row['title'] . '” is a draft again. Visitors can no longer open it.');
            } elseif ($do === 'trash' && !$trashed) {
                insight_trash($pdo, $row);
                seo_flash('“' . $row['title'] . '” is in the trash. You can restore it for ' . INSIGHT_TRASH_DAYS . ' days.');
            } elseif ($do === 'restore' && $trashed) {
                insight_restore($pdo, $row);
                seo_flash('“' . $row['title'] . '” is back, as a draft.');
                $back = 'insights.php';
            } else {
                seo_back($back);
            }
            insight_log($pdo, ['type' => 'user', 'id' => (int) $u['id'], 'name' => $u['name']], "$do insight", (int) $row['id'], null, $row['title']);
        } catch (InsightError $e) {
            seo_flash('“' . $row['title'] . '”: ' . $e->getMessage(), 'error');
        }
    }
    seo_back($back);
}

insights_publish_due($pdo);
insights_housekeeping($pdo);

$tabs = ['' => 'All', 'published' => 'Published', 'scheduled' => 'Scheduled', 'draft' => 'Drafts', 'trash' => 'Trash'];
$tab = is_string($_GET['tab'] ?? null) && isset($tabs[$_GET['tab']]) ? $_GET['tab'] : '';
$type = in_array($_GET['type'] ?? '', ['article', 'demo'], true) ? $_GET['type'] : '';
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
$counts = ['' => 0, 'published' => 0, 'scheduled' => 0, 'draft' => 0, 'trash' => 0];
foreach ($pdo->query("SELECT IF(deleted_at IS NULL, status, 'trash') AS s, COUNT(*) AS n FROM insights GROUP BY s") as $c) {
    $counts[$c['s']] = (int) $c['n'];
    $counts[''] += $c['s'] === 'trash' ? 0 : (int) $c['n'];
}
$list = insights_find($pdo, ['status' => $tab === 'trash' ? '' : $tab, 'type' => $type, 'q' => $q, 'trash' => $tab === 'trash'], (int) ($_GET['page'] ?? 1), 25);
$back = http_build_query(array_filter(['tab' => $tab, 'type' => $type, 'q' => $q, 'page' => $list['page'] > 1 ? $list['page'] : ''], 'strlen'));
$btn = function (array $r, string $do, string $label, string $confirm = '', string $class = '') use ($back): string {
    return '<form method="post"' . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . csrf_field()
        . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="hidden" name="back" value="' . h($back) . '">'
        . '<button type="submit" name="do" value="' . $do . '" class="link-btn ' . $class . '">' . $label . '</button></form>';
};

$pageTitle = 'Insights';
$pageSub = 'Articles and live sample pages at drawlead.com/insights.';
$activeNav = 'insights';
include __DIR__ . '/includes/header.php';
insights_admin_assets();
?>
<?= seo_flash_html() ?>
<?php insights_published_panel($pdo); ?>

<div class="toolbar">
  <form method="get" class="ins-filter">
    <?php if ($tab !== ''): ?><input type="hidden" name="tab" value="<?= h($tab) ?>"><?php endif; ?>
    <input type="search" name="q" value="<?= h($q) ?>" class="media-search" placeholder="Search title, summary, tags" aria-label="Search insights">
    <select name="type" class="media-filter" aria-label="Type" onchange="this.form.submit()">
      <option value="">Articles and demos</option>
      <option value="article" <?= $type === 'article' ? 'selected' : '' ?>>Articles</option>
      <option value="demo" <?= $type === 'demo' ? 'selected' : '' ?>>Demos</option>
    </select>
    <button class="btn btn-ghost btn-sm">Search</button>
  </form>
  <div class="ins-actions"><a href="api-keys.php" class="btn btn-ghost">API keys</a><a href="insight-edit.php" class="btn btn-primary">+ Add new insight</a></div>
</div>

<nav class="page-tabs" aria-label="Status">
  <?php foreach ($tabs as $k => $label): ?>
  <a class="page-tab<?= $tab === $k ? ' active' : '' ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?> href="insights.php<?= $k !== '' ? '?tab=' . $k : '' ?>"><?= $label ?> (<?= $counts[$k] ?>)</a>
  <?php endforeach; ?>
</nav>

<div class="card">
<?php if (!$list['rows']): ?>
  <div class="empty-state">
    <?php if ($q !== '' || $type !== '' || $tab !== ''): ?><p>Nothing here<?= $q !== '' ? ' matches “' . h($q) . '”' : '' ?>.</p>
    <?php else: ?><p>No insights yet.</p><a class="row-link" href="insight-edit.php">Add the first one →</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
  <table class="ins-table">
    <thead><tr><th>Title</th><th>Type</th><th>Status</th><th>Date (India)</th><th>Views</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($list['rows'] as $r):
      $url = insight_url($r);
      $isDemo = $r['type'] === 'demo'; ?>
      <tr>
        <td><?php if ($tab === 'trash'): ?><span class="t-name"><?= h($r['title']) ?></span><?php else: ?><a class="row-link" href="insight-edit.php?id=<?= (int) $r['id'] ?>"><?= h($r['title']) ?></a><?php endif; ?>
          <div class="t-sub">/insights/<?= h(insight_live_slug($r)) ?></div></td>
        <td><?= $isDemo ? 'Demo' : 'Article' ?></td>
        <td><span class="badge badge-<?= h($r['status']) ?>"><?= $tab === 'trash' ? 'trash' : h($r['status']) ?></span></td>
        <td class="ins-date"><?php if ($tab === 'trash'): ?>Deleted <?= h(insight_ist($r['deleted_at'])) ?>
          <?php elseif ($r['status'] !== 'draft'): ?><?= h(insight_ist($r['publish_at'])) ?>
          <?php else: ?>Edited <?= h(insight_ist($r['updated_at'])) ?><?php endif; ?></td>
        <td class="ins-date"><?= number_format((int) $r['views']) ?><?php if ($isDemo): ?><div class="t-sub"><?= number_format((int) $r['demo_views']) ?> on the demo</div><?php endif; ?></td>
        <td><div class="ins-actions">
          <?php if ($tab === 'trash'): ?>
            <?= $btn($r, 'restore', 'Restore') ?>
          <?php else: ?>
            <a class="link-btn" href="insight-edit.php?id=<?= (int) $r['id'] ?>">Edit</a>
            <a class="link-btn" href="<?= h(insight_preview_path($pdo, 'i', (string) $r['id'])) ?>" target="_blank" rel="noopener">Preview</a>
            <?php if ($r['status'] === 'published'): ?>
              <?= $btn($r, 'unpublish', 'Unpublish', 'Take “' . $r['title'] . '” off the site? Its links will stop working.') ?>
            <?php else: ?>
              <?= $btn($r, 'publish', 'Publish') ?>
            <?php endif; ?>
            <button type="button" class="link-btn" data-copy="<?= h($url) ?>">Copy link</button>
            <?php if ($isDemo): ?><button type="button" class="link-btn" data-copy="<?= h($url) ?>/demo">Copy demo link</button><?php endif; ?>
            <?= $btn($r, 'trash', 'Delete', 'Move “' . $r['title'] . '” to the trash?' . ($r['status'] === 'published' ? ' It will go off the site.' : ''), 'link-danger') ?>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= seo_pager_html($list['page'], $list['pages']) ?>
<?php endif; ?>
</div>
<?php if ($tab === 'trash'): ?><div class="access-note">Insights in the trash are deleted for good after <?= INSIGHT_TRASH_DAYS ?> days.</div><?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
