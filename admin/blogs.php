<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_blogs_access($pdo);

publish_due_scheduled_posts($pdo);
blog_ensure_category_column($pdo);

$allPosts = $pdo->query(
    'SELECT b.*, u.name AS author_name FROM blogs b
     LEFT JOIN users u ON u.id = b.author_id
     ORDER BY b.updated_at DESC'
)->fetchAll();

// Category tabs, the same ones as on /blog ('none' = posts without a category).
$catFilter = $_GET['category'] ?? '';
if (!is_string($catFilter) || ($catFilter !== 'none' && !isset(BLOG_CATEGORIES[$catFilter]))) {
    $catFilter = '';
}
$catCounts = ['' => count($allPosts), 'none' => 0] + array_fill_keys(array_keys(BLOG_CATEGORIES), 0);
foreach ($allPosts as $p) {
    $key = blog_category_label($p['category'] ?? '') !== '' ? $p['category'] : 'none';
    $catCounts[$key]++;
}
$posts = array_values(array_filter($allPosts, static function (array $p) use ($catFilter): bool {
    if ($catFilter === '') {
        return true;
    }
    $key = blog_category_label($p['category'] ?? '') !== '' ? $p['category'] : 'none';
    return $key === $catFilter;
}));
$catTabs = ['' => 'All Blogs'] + BLOG_CATEGORIES + ($catCounts['none'] ? ['none' => 'No category'] : []);

$pageTitle = 'Blogs';
$pageSub = 'Write and manage blog posts — just like a WordPress blog.';
$activeNav = 'blogs';
include __DIR__ . '/includes/header.php';
?>

<div class="toolbar">
  <div class="topbar-sub"><?= count($posts) ?> post<?= count($posts) === 1 ? '' : 's' ?></div>
  <a href="blog-edit.php" class="btn btn-primary">+ New Post</a>
</div>

<div class="filter-tabs" style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px">
  <?php foreach ($catTabs as $catKey => $catLabel): $on = $catFilter === $catKey; ?>
  <a href="blogs.php<?= $catKey !== '' ? '?category=' . h($catKey) : '' ?>" class="btn <?= $on ? 'btn-primary' : 'btn-ghost' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= h($catLabel) ?> <span style="opacity:.7">(<?= (int) $catCounts[$catKey] ?>)</span></a>
  <?php endforeach; ?>
</div>

<div class="card">
  <?php if (empty($posts)): ?>
    <div class="empty-state">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
      <?php if ($catFilter !== ''): ?>
      <p>No posts in this category yet.</p>
      <a class="row-link" href="blogs.php">Show all posts →</a>
      <?php else: ?>
      <p>No blog posts yet.</p>
      <a class="row-link" href="blog-edit.php">Write your first post →</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
  <table>
    <thead><tr><th></th><th>Title</th><th>Category</th><th>Status</th><th>Author</th><th>Updated</th><th></th></tr></thead>
    <tbody>
      <?php foreach ($posts as $p): ?>
      <tr>
        <td>
          <?php if ($p['featured_image']): ?>
            <img class="thumb" src="<?= h(UPLOAD_URL . $p['featured_image']) ?>" alt="">
          <?php else: ?>
            <div class="thumb"></div>
          <?php endif; ?>
        </td>
        <td>
          <a class="row-link" href="blog-edit.php?id=<?= (int) $p['id'] ?>"><?= h($p['title']) ?></a>
          <div class="t-sub">/blog/<?= h($p['slug']) ?></div>
        </td>
        <td><?= h(blog_category_label($p['category'] ?? '') ?: '—') ?></td>
        <td>
          <span class="badge badge-<?= h($p['status']) ?>"><?= h($p['status']) ?></span>
          <?php if ($p['status'] === 'scheduled' && $p['scheduled_at']): ?>
            <div class="t-sub"><?= h(date('M j, Y g:i A', strtotime($p['scheduled_at']))) ?></div>
          <?php endif; ?>
        </td>
        <td><?= h($p['author_name'] ?? '—') ?></td>
        <td><?= h(date('M j, Y', strtotime($p['updated_at']))) ?></td>
        <td>
          <a class="row-link" href="blog-edit.php?id=<?= (int) $p['id'] ?>">Edit</a>
          &nbsp;·&nbsp;
          <form method="post" action="blog-delete.php" style="display:inline" onsubmit="return confirm('Delete this post permanently?');">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
            <button type="submit" class="row-link" style="background:none;border:none;color:#e11d48;cursor:pointer;font:inherit;padding:0">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
