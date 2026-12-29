<?php
/**
 * Admin → Insights → add / edit. Everything is checked and saved by
 * insight_save() (includes/insights.php), the same as through the API.
 * Uploads, the phone preview, the editor and the SEO checks: assets/insights.js.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/insights.php';
require_once __DIR__ . '/includes/insights-ui.php';
require_admin();
insights_admin_ready($pdo);
insights_publish_due($pdo);

$u = current_user();
$id = (int) ($_GET['id'] ?? 0);
$row = $id ? insight_by_id($pdo, $id) : null;
if ($id && !$row) {
    http_response_code(404);
    die('Insight not found. It may be in the trash.');
}

$error = '';
$errorField = '';
// The form's values: from the database, or as just typed when saving failed.
$v = $row ?? [
    'type' => ($_GET['type'] ?? '') === 'article' ? 'article' : 'demo', 'title' => '', 'slug' => '', 'summary' => '', 'body_html' => '',
    'file_upload_id' => null, 'cover_upload_id' => null, 'cover_alt' => '', 'category' => '', 'tags' => '', 'author' => $u['name'],
    'language' => 'en', 'status' => 'draft', 'publish_at' => null, 'meta_title' => '', 'meta_description' => '', 'focus_keyword' => '',
    'canonical_url' => '', 'og_title' => '', 'og_description' => '', 'og_image_upload_id' => null, 'robots_index' => 'index',
];
$publishLocal = $v['publish_at'] ? insight_ist($v['publish_at'], 'Y-m-d\TH:i') : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $p = fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $type = $p('type') === 'demo' ? 'demo' : 'article';
    $in = [
        'type' => $type, 'title' => $p('title'), 'slug' => trim($p('slug')) !== '' ? slugify($p('slug')) : '', 'summary' => $p('summary'),
        'body_html' => $p('body_html'), 'file_upload_id' => $type === 'demo' ? $p('file_upload_id') : null,
        'cover_upload_id' => $p('cover_upload_id'), 'cover_alt' => $p('cover_alt'), 'category' => $p('category'), 'tags' => $p('tags'),
        'author' => $p('author'), 'language' => $p('language'), 'status' => $p('status'), 'publish_at' => $p('publish_at'),
        'seo' => [
            'title' => $p('meta_title'), 'description' => $p('meta_description'), 'keyword' => $p('focus_keyword'), 'canonical' => $p('canonical_url'),
            'og_title' => $p('og_title'), 'og_description' => $p('og_description'), 'og_image_upload_id' => $p('og_image_upload_id'),
            'noindex' => $p('robots_index') === 'noindex',
        ],
    ];
    // An unchanged time keeps its seconds (the field only has minutes).
    if ($row && $in['publish_at'] === $publishLocal) {
        unset($in['publish_at']);
    }
    if (($_POST['do'] ?? '') === 'publish') {
        $in['status'] = 'published';
        $time = insight_parse_time($p('publish_at'));
        if ($time === null || $time > insight_now()) {
            $in['publish_at'] = null; // the button says "Publish now"
        }
    }
    try {
        $wasLive = $row && $row['status'] === 'published';
        $saved = insight_save($pdo, $row, $in, true);
        insight_log($pdo, ['type' => 'user', 'id' => (int) $u['id'], 'name' => $u['name']], $row ? 'edit insight' : 'create insight', (int) $saved['id'], null, $saved['title']);
        if ($saved['status'] === 'published' && !$wasLive) {
            $_SESSION['insight_published'] = (int) $saved['id'];
        } else {
            seo_flash(match ($saved['status']) {
                'published' => 'Saved. The changes are live.',
                'scheduled' => 'Scheduled. It goes live on ' . insight_ist($saved['publish_at']) . ', India time.',
                default => 'Draft saved. Only you can see it.',
            });
        }
        seo_back('insight-edit.php?id=' . (int) $saved['id']);
    } catch (InsightError $e) {
        $error = $e->getMessage();
        $errorField = (string) $e->field;
        $ok = fn (string $k): ?string => ($up = insight_upload($pdo, $p($k))) && $up['status'] === 'ready' ? $up['id'] : null;
        $v = array_merge($v, [
            'type' => $type, 'title' => $p('title'), 'slug' => $p('slug'), 'summary' => $p('summary'), 'body_html' => insight_clean_html(mb_scrub($p('body_html'), 'UTF-8')),
            'file_upload_id' => $ok('file_upload_id'), 'cover_upload_id' => $ok('cover_upload_id'), 'cover_alt' => $p('cover_alt'),
            'category' => $p('category'), 'tags' => $p('tags'), 'author' => $p('author'), 'language' => $p('language'), 'status' => $p('status'),
            'meta_title' => $p('meta_title'), 'meta_description' => $p('meta_description'), 'focus_keyword' => $p('focus_keyword'), 'canonical_url' => $p('canonical_url'),
            'og_title' => $p('og_title'), 'og_description' => $p('og_description'), 'og_image_upload_id' => $ok('og_image_upload_id'),
            'robots_index' => $p('robots_index') === 'noindex' ? 'noindex' : 'index',
        ]);
        $publishLocal = $p('publish_at');
    }
}

$file = $v['file_upload_id'] ? insight_upload($pdo, $v['file_upload_id']) : null;
$previewBase = $file ? insight_preview_path($pdo, 'u', $file['id']) : '';
$preview = $file ? $previewBase . '/' . insight_page_main($file) : '';
$categories = $pdo->query("SELECT DISTINCT category FROM insights WHERE category <> '' AND deleted_at IS NULL ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
$sel = fn ($a, $b): string => $a === $b ? ' selected' : '';
$bad = fn (string $f): string => $errorField === $f ? ' aria-invalid="true"' : '';
$imageField = function (string $name, ?string $uploadId, string $title) use ($pdo): void {
    $img = insight_image($pdo, $uploadId); ?>
    <div class="ins-drop" data-upload="image">
      <input type="hidden" name="<?= $name ?>" value="<?= h($img ? $uploadId : '') ?>" data-upload-id>
      <label class="dropzone"><input type="file" accept=".png,.jpg,.jpeg,.webp"><img data-upload-img src="<?= h($img['small'] ?? '') ?>" alt=""<?= $img ? '' : ' hidden' ?>>
        <span class="dropzone-title"><?= $title ?></span><span class="dropzone-sub" data-upload-msg role="status">PNG, JPG or WebP. It is converted to WebP for you.</span></label>
      <progress max="100" value="0" hidden></progress>
      <button type="button" class="link-btn link-danger" data-upload-clear<?= $img ? '' : ' hidden' ?>>Remove image</button>
    </div>
<?php };

$pageTitle = $row ? 'Edit insight' : 'Add new insight';
$pageSub = $row ? $row['title'] : 'An article, or a live sample page.';
$activeNav = 'insights';
include __DIR__ . '/includes/header.php';
insights_admin_assets();
?>
<?php if ($error): ?><div class="alert alert-error" role="alert"><?= h($error) ?></div><?php endif; ?>
<?= seo_flash_html() ?>
<?php insights_published_panel($pdo); ?>

<form method="post" id="insForm" class="ins-form" data-csrf="<?= h(csrf_token()) ?>" data-max="<?= INSIGHT_MAX_BYTES ?>" data-dirty="<?= $error ? '1' : '' ?>">
  <?= csrf_field() ?>
  <div class="ins-main">

    <div class="card">
      <div class="field">
        <span class="ins-label" id="typeLabel">Type</span>
        <div class="ins-types" role="radiogroup" aria-labelledby="typeLabel">
          <label><input type="radio" name="type" value="demo" <?= $v['type'] === 'demo' ? 'checked' : '' ?>><span><b>Demo</b>An uploaded web page people can try</span></label>
          <label><input type="radio" name="type" value="article" <?= $v['type'] === 'article' ? 'checked' : '' ?>><span><b>Article</b>Written here in the editor</span></label>
        </div>
      </div>
      <div class="field"><label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="190" required value="<?= h($v['title']) ?>"<?= $bad('title') ?>></div>
      <div class="field"><label for="slug">Slug</label>
        <input type="text" id="slug" name="slug" maxlength="120" value="<?= h($v['slug']) ?>"<?= $bad('slug') ?> data-saved="<?= $row ? '1' : '' ?>">
        <div class="field-hint">drawlead.com/insights/<b id="slugShow"><?= h($v['slug'] ?: 'your-slug') ?></b>. English letters only.<?php if ($row && $row['first_published_at']): ?> If you change it, the old link redirects to the new one.<?php endif; ?></div></div>
      <div class="field"><label for="summary">Summary</label>
        <textarea id="summary" name="summary" rows="3" maxlength="400"<?= $bad('summary') ?>><?= h($v['summary']) ?></textarea>
        <div class="field-hint">Shown under the title and on the list. Needed to publish.</div></div>
    </div>

    <div class="card" data-for="demo">
      <div class="card-title">Web page</div>
      <div class="card-desc">A .zip with the whole website (pages, images, styles, scripts), as Claude makes it, or one .html file. Up to 25 MB.</div>
      <div class="ins-drop" data-upload="page">
        <input type="hidden" name="file_upload_id" value="<?= h($file['id'] ?? '') ?>" data-upload-id>
        <label class="dropzone"><input type="file" accept=".zip,.html,application/zip,application/x-zip-compressed,text/html">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 16V4m0 0L7 9m5-5 5 5"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
          <span class="dropzone-title" data-upload-title><?= $file ? 'Drop a new file here to replace it' : 'Drop the .zip or .html here, or click to choose' ?></span>
          <span class="dropzone-sub" data-upload-msg role="status"><?= $file ? h($file['filename'] . ', ' . round($file['size'] / 1048576, 2) . ' MB') : 'The preview appears as soon as it is uploaded.' ?></span></label>
        <progress max="100" value="0" hidden></progress>
      </div>
    </div>

    <div class="card">
      <div class="card-title" data-for="article">Article</div><div class="card-title" data-for="demo">Short text</div>
      <div class="card-desc" data-for="demo">A few lines about the sample, shown on the insight page. Google reads this, so say what it is and who it is for.</div>
      <div class="ins-rte"<?= $bad('body_html') ?>>
        <div class="rte-toolbar" role="toolbar" aria-label="Formatting">
          <button type="button" data-cmd="bold" title="Bold"><b>B</b></button><button type="button" data-cmd="italic" title="Italic"><i>I</i></button>
          <button type="button" data-block="h2">Heading</button><button type="button" data-block="h3">Small heading</button><button type="button" data-block="p">Text</button>
          <button type="button" data-cmd="insertUnorderedList">Bullets</button><button type="button" data-cmd="insertOrderedList">Numbers</button><button type="button" data-block="blockquote">Quote</button>
          <button type="button" data-act="link">Link</button><button type="button" data-act="image">Image</button>
          <button type="button" data-act="table">Table</button><button type="button" data-act="row" data-in="table" hidden>+ Row</button><button type="button" data-act="col" data-in="table" hidden>+ Column</button><button type="button" data-act="deltable" data-in="table" hidden>Delete table</button>
          <button type="button" data-act="faq">FAQ</button><button type="button" data-cmd="removeFormat">Clear style</button>
        </div>
        <div class="rte-body" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Body"></div>
        <textarea name="body_html" id="body_html" hidden><?= h($v['body_html']) ?></textarea>
        <input type="file" id="bodyImage" accept=".png,.jpg,.jpeg,.webp" hidden>
        <div class="field-hint" id="rteMsg" role="status">In an FAQ block, each small heading is a question and the text under it is the answer.</div>
      </div>
    </div>

    <div class="card">
      <div class="card-title">Cover image</div>
      <?php $imageField('cover_upload_id', $v['cover_upload_id'], 'Drop a cover here, or click to choose'); ?>
      <div class="field" style="margin-top:1rem"><label for="cover_alt">Alt text (required with a cover)</label>
        <input type="text" id="cover_alt" name="cover_alt" maxlength="190" value="<?= h($v['cover_alt']) ?>"<?= $bad('cover_alt') ?> placeholder="Say what the picture shows"></div>
    </div>

    <div class="card">
      <div class="card-title">Details</div>
      <div class="seo-grid">
        <div class="field"><label for="category">Category</label><input type="text" id="category" name="category" maxlength="60" list="cats" value="<?= h($v['category']) ?>"<?= $bad('category') ?>>
          <datalist id="cats"><?php foreach ($categories as $c): ?><option value="<?= h($c) ?>"><?php endforeach; ?></datalist></div>
        <div class="field"><label for="tags">Tags</label><input type="text" id="tags" name="tags" maxlength="500" value="<?= h(str_replace(',', ', ', $v['tags'])) ?>" placeholder="sarees, product page"<?= $bad('tags') ?>></div>
        <div class="field"><label for="author">Author</label><input type="text" id="author" name="author" maxlength="120" value="<?= h($v['author']) ?>"></div>
        <div class="field"><label for="language">Language</label><select id="language" name="language"><?php foreach (INSIGHT_LANGUAGES as $k => $l): ?><option value="<?= $k ?>"<?= $sel($v['language'], $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
      </div>
    </div>

    <div class="card" id="insSeo">
      <div class="card-title">SEO</div>
      <div class="card-desc">Empty fields use the title, summary and cover.</div>
      <div class="field"><label for="focus_keyword">Focus keyword</label><input type="text" id="focus_keyword" name="focus_keyword" maxlength="190" value="<?= h($v['focus_keyword']) ?>"></div>
      <div class="field"><label for="meta_title">Meta title <span class="ins-count" data-count="meta_title" data-min="30" data-max="60"></span></label><input type="text" id="meta_title" name="meta_title" maxlength="190" value="<?= h($v['meta_title']) ?>"></div>
      <div class="field"><label for="meta_description">Meta description <span class="ins-count" data-count="meta_description" data-min="120" data-max="160"></span></label><textarea id="meta_description" name="meta_description" rows="3" maxlength="320"><?= h($v['meta_description']) ?></textarea></div>
      <div class="field"><span class="ins-label">Google preview</span>
        <div class="serp-preview"><div class="serp-url" id="gUrl"></div><div class="serp-title" id="gTitle"></div><div class="serp-desc" id="gDesc"></div></div></div>
      <div class="field"><span class="ins-label">Checklist</span><ul class="seo-checklist" id="insChecks"></ul></div>
      <div class="seo-grid">
        <div class="field"><label for="robots_index">Google</label><select id="robots_index" name="robots_index"><option value="index"<?= $sel($v['robots_index'], 'index') ?>>Index: show in search</option><option value="noindex"<?= $sel($v['robots_index'], 'noindex') ?>>No index: hide from search</option></select></div>
        <div class="field"><label for="canonical_url">Canonical URL</label><input type="url" id="canonical_url" name="canonical_url" maxlength="255" value="<?= h($v['canonical_url']) ?>" placeholder="This page's own address"<?= $bad('seo.canonical') ?>></div>
      </div>
      <div class="field"><label for="og_title">Social title</label><input type="text" id="og_title" name="og_title" maxlength="190" value="<?= h($v['og_title']) ?>"></div>
      <div class="field"><label for="og_description">Social description</label><textarea id="og_description" name="og_description" rows="2" maxlength="320"><?= h($v['og_description']) ?></textarea></div>
      <div class="field"><span class="ins-label">Social image</span><?php $imageField('og_image_upload_id', $v['og_image_upload_id'], 'Drop an image, or leave empty to use the cover'); ?></div>
    </div>
  </div>

  <aside class="ins-side">
    <div class="card">
      <div class="field"><label for="status">Status</label>
        <select id="status" name="status"><?php foreach (['draft' => 'Draft', 'scheduled' => 'Scheduled', 'published' => 'Published'] as $k => $l): ?><option value="<?= $k ?>"<?= $sel($v['status'], $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="publish_at">Publish date and time (India)</label>
        <input type="datetime-local" id="publish_at" name="publish_at" value="<?= h($publishLocal) ?>"<?= $bad('publish_at') ?>></div>
      <div class="ins-save">
        <button type="submit" name="do" value="save" class="btn <?= $row && $row['status'] === 'published' ? 'btn-primary' : 'btn-ghost' ?>">Save</button>
        <?php if (!$row || $row['status'] !== 'published'): ?><button type="submit" name="do" value="publish" class="btn btn-primary">Publish now</button><?php endif; ?>
      </div>
      <?php if ($row): ?>
      <div class="ins-links">
        <a class="row-link" href="<?= h(insight_preview_path($pdo, 'i', (string) $row['id'])) ?>" target="_blank" rel="noopener">Preview the saved page ↗</a>
        <?php if ($row['status'] === 'published'): ?>
        <?= insights_copy_field('Insight link', insight_url($row)) ?>
        <?php if ($row['type'] === 'demo') echo insights_copy_field('Demo link', insight_url($row) . '/demo'); ?>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
    <div class="ins-phone" data-for="demo" id="insPhone"<?= $preview ? '' : ' data-empty' ?>>
      <div class="ins-phone__frame"><?php // The header sent with the page already sandboxes it; the attribute is a second lock. ?>
        <iframe title="Phone preview of the uploaded page" sandbox="allow-scripts allow-forms allow-popups" <?= $preview ? 'src="' . h($preview) . '"' : '' ?>></iframe>
        <p>Your page appears here after the upload.</p>
      </div>
      <a class="row-link" id="insPhoneOpen" target="_blank" rel="noopener" href="<?= h($file ? $previewBase . '/demo' : '#') ?>">Open as visitors see it ↗</a>
    </div>
  </aside>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
