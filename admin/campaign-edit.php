<?php
/**
 * Admin → QR Campaigns → one campaign. New: the campaign's details plus the
 * placements to make QR codes for. Existing: its QR codes (tracking URL to
 * copy, PNG/SVG download, scans and leads, pause, edit), a form to add more,
 * the campaign's details, and delete while nothing has been scanned yet.
 * See includes/qr-campaigns.php.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/qr-campaigns.php';
require_once __DIR__ . '/../includes/qr-code.php';
require_admin();
if (!qr_ready($pdo)) {
    qr_install($pdo);
}

$id = (int) ($_GET['id'] ?? 0);
$campaign = $id > 0 ? qr_campaign($pdo, $id) : null;
if ($id > 0 && !$campaign) {
    header('Location: campaigns.php?missing=1');
    exit;
}
$isNew = $campaign === null;

/** Campaign fields from the form. Returns [values, errors by field]. */
function qr_campaign_input(array $post): array
{
    $str = fn (string $k): string => is_string($post[$k] ?? null) ? trim($post[$k]) : '';
    $v = [
        'name' => $str('name'), 'destination' => $str('destination'),
        'utm_source' => $str('utm_source'), 'utm_medium' => $str('utm_medium'), 'utm_campaign' => $str('utm_campaign'),
        'notes' => $str('notes'),
    ];
    $e = [];
    if ($v['name'] === '') {
        $e['name'] = 'Give the campaign a name, e.g. Event December 2026.';
    } elseif (mb_strlen($v['name']) > 190) {
        $e['name'] = 'Keep the name under 190 characters.';
    }
    [$v['destination'], $destError] = qr_clean_destination($v['destination']);
    if ($destError !== '') {
        $e['destination'] = $destError;
    }
    foreach (['utm_source' => ['Source', 'Event'], 'utm_medium' => ['Medium', 'QR']] as $k => [$label, $eg]) {
        if (qr_utm_value($v[$k]) === '') {
            $e[$k] = "Enter a $label, e.g. $eg.";
        } elseif (mb_strlen($v[$k]) > 100) {
            $e[$k] = "Keep the $label under 100 characters.";
        }
    }
    if ($v['utm_campaign'] === '') {
        $v['utm_campaign'] = mb_substr($v['name'], 0, 100);
    }
    if (mb_strlen($v['utm_campaign']) > 100) {
        $e['utm_campaign'] = 'Keep the campaign tag under 100 characters.';
    } elseif ($v['name'] !== '' && qr_utm_value($v['utm_campaign']) === '') {
        $e['utm_campaign'] = 'The campaign tag needs letters or numbers.';
    }
    if (mb_strlen($v['notes']) > 2000) {
        $e['notes'] = 'Keep the notes under 2,000 characters.';
    }
    return [$v, $e];
}

/** A placement name from the form, spaces tidied. Returns [name, error]. */
function qr_placement_input($raw): array
{
    $p = trim((string) preg_replace('/\s+/u', ' ', is_string($raw) ? $raw : ''));
    if ($p === '') {
        return ['', 'Enter where this QR code will be printed or shown, e.g. Brochure.'];
    }
    if (mb_strlen($p) > 100) {
        return [$p, 'Keep the placement under 100 characters.'];
    }
    if (qr_utm_value($p) === '') {
        return [$p, 'The placement needs letters or numbers.'];
    }
    return [$p, ''];
}

/** Placements already used in this campaign, lower-cased → link id. */
function qr_used_placements(array $links): array
{
    $used = [];
    foreach ($links as $l) {
        $used[mb_strtolower((string) $l['placement'])] = (int) $l['id'];
    }
    return $used;
}

/** Real (non-bot) scans recorded for a link, or for a whole campaign. */
function qr_real_scans(PDO $pdo, string $col, int $id): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM qr_scans WHERE $col = ? AND is_bot = 0");
    $st->execute([$id]);
    return (int) $st->fetchColumn();
}

$flash = function (bool $ok, string $msg): void {
    $_SESSION['qr_flash'] = ['ok' => $ok, 'msg' => $msg];
};
$links = $isNew ? [] : qr_campaign_links($pdo, $id);
$form = $campaign ?: ['name' => '', 'destination' => '/', 'utm_source' => 'Event', 'utm_medium' => 'QR', 'utm_campaign' => '', 'notes' => ''];
$errors = [];
$checked = ['Brochure', 'Visiting Card', 'Banner', 'TV Display', 'Poster'];
$otherPlacements = '';
$addForm = ['placement' => '', 'destination' => '', 'notes' => ''];
$addError = '';
$editErrors = []; // link id => message, shown in that card's edit form

// ── Actions (POST) ──
$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? (string) ($_POST['action'] ?? '') : '';
if ($action !== '') {
    csrf_verify();
    $now = qr_now()->format('Y-m-d H:i:s');
    $linkId = (int) ($_POST['link_id'] ?? 0);
    $link = null;
    foreach ($links as $l) {
        if ((int) $l['id'] === $linkId) {
            $link = $l;
        }
    }

    if ($action === 'save_campaign') {
        [$form, $errors] = qr_campaign_input($_POST);
        $placements = [];
        if ($isNew) {
            $checked = array_values(array_filter((array) ($_POST['placements'] ?? []), 'is_string'));
            $otherPlacements = is_string($_POST['other_placements'] ?? null) ? $_POST['other_placements'] : '';
            // Split byte-wise (no /u): text that isn't valid UTF-8 then fails the check below with
            // a message, instead of making the split fail and the lines vanish.
            foreach (array_merge($checked, preg_split('/\R/', $otherPlacements) ?: []) as $raw) {
                if (trim((string) $raw) === '') {
                    continue;
                }
                [$p, $pError] = qr_placement_input($raw);
                if ($pError !== '') {
                    $errors['placements'] = '"' . mb_substr($p, 0, 40) . '": ' . $pError;
                }
                $placements[mb_strtolower($p)] ??= $p;
            }
            if (!$placements && !isset($errors['placements'])) {
                $errors['placements'] = 'Pick at least one placement. Each one gets its own QR code.';
            }
            if (count($placements) > 50) {
                $errors['placements'] = 'Add up to 50 placements at a time.';
            }
        }
        if (!$errors) {
            $values = [$form['name'], $form['destination'], $form['utm_source'], $form['utm_medium'], $form['utm_campaign'], $form['notes']];
            if ($isNew) {
                $pdo->beginTransaction();
                try {
                    $pdo->prepare(
                        'INSERT INTO qr_campaigns (name, destination, utm_source, utm_medium, utm_campaign, notes, is_active, created_by, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, ?)'
                    )->execute(array_merge($values, [(int) (current_user()['id'] ?? 0) ?: null, $now, $now]));
                    $newId = (int) $pdo->lastInsertId();
                    foreach ($placements as $p) {
                        qr_add_link($pdo, $newId, $p);
                    }
                    $pdo->commit();
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    throw $e;
                }
                $flash(true, 'Campaign created with ' . count($placements) . ' QR code' . (count($placements) === 1 ? '' : 's') . '. Download each one below and send it to print.');
                header('Location: campaign-edit.php?id=' . $newId);
                exit;
            }
            $pdo->prepare(
                'UPDATE qr_campaigns SET name = ?, destination = ?, utm_source = ?, utm_medium = ?, utm_campaign = ?, notes = ?, updated_at = ? WHERE id = ?'
            )->execute(array_merge($values, [$now, $id]));
            $flash(true, 'Campaign saved. The QR codes stay the same; new scans use the new details.');
            header('Location: campaign-edit.php?id=' . $id);
            exit;
        }
    } elseif (!$isNew && $action === 'add_link') {
        [$p, $addError] = qr_placement_input($_POST['placement'] ?? '');
        $addForm = ['placement' => $p, 'destination' => trim((string) ($_POST['destination'] ?? '')), 'notes' => trim((string) ($_POST['notes'] ?? ''))];
        if ($addError === '' && isset(qr_used_placements($links)[mb_strtolower($p)])) {
            $addError = 'This campaign already has a QR code for "' . $p . '". Give this one a more specific name, e.g. "' . $p . ' – Stall".';
        }
        if ($addError === '' && $addForm['destination'] !== '') {
            [$addForm['destination'], $addError] = qr_clean_destination($addForm['destination']);
        }
        if ($addError === '' && mb_strlen($addForm['notes']) > 500) {
            $addError = 'Keep the notes under 500 characters.';
        }
        if ($addError === '') {
            $newLink = qr_add_link($pdo, $id, $p, $addForm['destination'], $addForm['notes']);
            $flash(true, 'QR code for "' . $p . '" added.');
            header('Location: campaign-edit.php?id=' . $id . '#qr-' . $newLink);
            exit;
        }
    } elseif ($link && $action === 'update_link') {
        [$p, $err] = qr_placement_input($_POST['placement'] ?? '');
        $dest = trim((string) ($_POST['destination'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $used = qr_used_placements($links);
        if ($err === '' && isset($used[mb_strtolower($p)]) && $used[mb_strtolower($p)] !== $linkId) {
            $err = 'Another QR code in this campaign is already called "' . $p . '".';
        }
        if ($err === '' && $dest !== '') {
            [$dest, $err] = qr_clean_destination($dest);
        }
        if ($err === '' && mb_strlen($notes) > 500) {
            $err = 'Keep the notes under 500 characters.';
        }
        if ($err === '') {
            $pdo->prepare('UPDATE qr_links SET placement = ?, destination = ?, notes = ?, updated_at = ? WHERE id = ?')
                ->execute([$p, $dest, $notes, $now, $linkId]);
            $flash(true, 'Saved "' . $p . '". The printed QR code still works and now opens the new details.');
            header('Location: campaign-edit.php?id=' . $id . '#qr-' . $linkId);
            exit;
        }
        $editErrors[$linkId] = $err;
    } elseif ($link && $action === 'toggle_link') {
        $on = (int) $link['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE qr_links SET is_active = ?, updated_at = ? WHERE id = ?')->execute([$on, $now, $linkId]);
        $flash(true, $on
            ? '"' . $link['placement'] . '" is active again: scans are counted and go to the destination.'
            : '"' . $link['placement'] . '" is paused: scans are no longer counted and go to the home page.');
        header('Location: campaign-edit.php?id=' . $id . '#qr-' . $linkId);
        exit;
    } elseif ($link && $action === 'delete_link') {
        if (qr_real_scans($pdo, 'link_id', $linkId) > 0) {
            $flash(false, '"' . $link['placement'] . '" has been scanned, so it can\'t be deleted. Pause it instead to stop counting.');
        } else {
            $pdo->prepare('DELETE FROM qr_scans WHERE link_id = ?')->execute([$linkId]);
            $pdo->prepare('DELETE FROM qr_links WHERE id = ?')->execute([$linkId]);
            $flash(true, 'QR code "' . $link['placement'] . '" deleted. If it was printed, it now leads to a "page not found".');
        }
        header('Location: campaign-edit.php?id=' . $id);
        exit;
    } elseif (!$isNew && $action === 'toggle_campaign') {
        $on = (int) $campaign['is_active'] ? 0 : 1;
        $pdo->prepare('UPDATE qr_campaigns SET is_active = ?, updated_at = ? WHERE id = ?')->execute([$on, $now, $id]);
        $flash(true, $on
            ? 'Campaign resumed: its active QR codes count scans again.'
            : 'Campaign paused: none of its QR codes count scans, and they all go to the home page.');
        header('Location: campaign-edit.php?id=' . $id);
        exit;
    } elseif (!$isNew && $action === 'delete_campaign') {
        if (qr_real_scans($pdo, 'campaign_id', $id) > 0) {
            $flash(false, 'This campaign\'s QR codes have been scanned, so it can\'t be deleted. Pause it instead.');
            header('Location: campaign-edit.php?id=' . $id);
            exit;
        }
        $pdo->prepare('DELETE FROM qr_scans WHERE campaign_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM qr_links WHERE campaign_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM qr_campaigns WHERE id = ?')->execute([$id]);
        $_SESSION['qr_flash'] = ['ok' => true, 'msg' => 'Campaign "' . $campaign['name'] . '" deleted.'];
        header('Location: campaigns.php');
        exit;
    }
}

$pageFlash = $_SESSION['qr_flash'] ?? null;
unset($_SESSION['qr_flash']);

$stats = null;
$byLink = [];
if (!$isNew) {
    $stats = qr_stats($pdo, ['campaign' => $id, 'placement' => '', 'from' => '', 'to' => '']);
    foreach ($stats['report'] as $r) {
        $byLink[$r['id']] = $r;
    }
}
$usedPlacements = qr_used_placements($links);
$fmtPct = fn (?float $v): string => $v === null ? '—' : number_format($v * 100, 1) . '%';
$siteHost = preg_replace('#^https?://#', '', site_base_url());
$showUrl = fn (string $url): string => str_starts_with($url, '/') ? $siteHost . $url : (string) preg_replace('#^https?://#', '', $url);

$pageTitle = $isNew ? 'New QR campaign' : (string) $campaign['name'];
$pageSub = $isNew
    ? 'Name the campaign, choose where people should land, and pick the placements to make QR codes for.'
    : 'QR campaign · created ' . date('M j, Y', strtotime((string) $campaign['created_at']));
$activeNav = 'qr-campaigns';
include __DIR__ . '/includes/header.php';
$field = function (string $name, string $label, string $hint = '', array $attrs = []) use ($form, $errors): string {
    $id = 'qc-' . $name;
    $extra = '';
    foreach ($attrs as $k => $v) {
        $extra .= ' ' . $k . '="' . h((string) $v) . '"';
    }
    return '<div class="field' . (isset($errors[$name]) ? ' has-error' : '') . '">'
        . '<label for="' . $id . '">' . h($label) . '</label>'
        . '<input type="text" id="' . $id . '" name="' . $name . '" value="' . h((string) ($form[$name] ?? '')) . '"' . $extra . '>'
        . (isset($errors[$name]) ? '<div class="field-error">' . h($errors[$name]) . '</div>' : '')
        . ($hint !== '' ? '<div class="field-hint">' . $hint . '</div>' : '')
        . '</div>';
};
?>
<link rel="stylesheet" href="<?= asset_url('/admin/assets/campaigns.css') ?>">

<a class="qc-back" href="campaigns.php">← All QR campaigns</a>

<?php if ($pageFlash): ?><div class="alert alert-<?= $pageFlash['ok'] ? 'success' : 'error' ?>"><?= h($pageFlash['msg']) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-error">Please fix the highlighted field<?= count($errors) === 1 ? '' : 's' ?> below.</div><?php endif; ?>

<?php if (!$isNew): ?>
<div class="qc-campaign-bar">
  <div class="qc-campaign-state">
    <span class="badge <?= (int) $campaign['is_active'] ? 'badge-published' : 'badge-muted' ?>"><?= (int) $campaign['is_active'] ? 'Active' : 'Paused' ?></span>
    <span class="t-sub"><?= count($links) ?> QR code<?= count($links) === 1 ? '' : 's' ?> · tagged
      <code><?= h(qr_utm_value((string) $campaign['utm_source'])) ?></code> / <code><?= h(qr_utm_value((string) $campaign['utm_medium'])) ?></code> / <code><?= h(qr_utm_value((string) $campaign['utm_campaign'])) ?></code></span>
  </div>
  <div class="qc-campaign-actions">
    <a class="btn btn-ghost btn-sm" href="campaigns.php?campaign=<?= (int) $id ?>">View analytics</a>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="toggle_campaign">
      <button type="submit" class="btn btn-ghost btn-sm"><?= (int) $campaign['is_active'] ? 'Pause campaign' : 'Resume campaign' ?></button>
    </form>
  </div>
</div>

<div class="qc-kpis qc-kpis-4">
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($stats['totals']['scans']) ?></div><div class="qc-kpi-l">QR scans</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($stats['totals']['uniques']) ?></div><div class="qc-kpi-l">Unique visitors</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= number_format($stats['totals']['leads']) ?></div><div class="qc-kpi-l">Leads</div></div>
  <div class="qc-kpi"><div class="qc-kpi-v"><?= $fmtPct($stats['totals']['conversion']) ?></div><div class="qc-kpi-l">Conversion rate</div></div>
</div>

<section class="card" aria-labelledby="qc-codes-title">
  <div class="toolbar" style="margin-bottom:1rem">
    <div>
      <h2 class="card-title" id="qc-codes-title">QR codes</h2>
      <div class="card-desc" style="margin-bottom:0">One per placement. Each opens the destination below with its own tracking tags. Download PNG for screens and quick prints, SVG for designers and large prints.</div>
    </div>
  </div>

  <?php if (!$links): ?>
    <div class="seo-empty">This campaign has no QR codes yet. Add one below.</div>
  <?php else: ?>
  <div class="qr-grid">
    <?php foreach ($links as $l):
      $lid = (int) $l['id'];
      $url = qr_short_url((string) $l['code']);
      $full = $l + ['campaign_destination' => $campaign['destination'], 'utm_source' => $campaign['utm_source'], 'utm_medium' => $campaign['utm_medium'], 'utm_campaign' => $campaign['utm_campaign']];
      $goes = qr_destination_url($full);
      $s = $byLink[$lid] ?? ['scans' => 0, 'uniques' => 0, 'leads' => 0];
      $on = (int) $l['is_active'] && (int) $campaign['is_active'];
      $editOpen = isset($editErrors[$lid]);
    ?>
    <article class="qr-card<?= $on ? '' : ' is-off' ?>" id="qr-<?= $lid ?>">
      <div class="qr-card-code"><?= qr_svg(qr_matrix($url, 'M'), 0, 'QR code for ' . $l['placement']) ?></div>
      <div class="qr-card-body">
        <div class="qr-card-head">
          <h3 class="qr-card-title"><?= h((string) $l['placement']) ?></h3>
          <span class="badge <?= (int) $l['is_active'] ? 'badge-published' : 'badge-muted' ?>"><?= (int) $l['is_active'] ? 'Active' : 'Paused' ?></span>
        </div>
        <div class="media-url">
          <input type="text" readonly value="<?= h($url) ?>" aria-label="Tracking URL for <?= h((string) $l['placement']) ?>">
          <button type="button" class="btn btn-ghost" data-copy="<?= h($url) ?>">Copy</button>
        </div>
        <div class="qr-card-stats">
          <span><b><?= number_format($s['scans']) ?></b> scan<?= $s['scans'] === 1 ? '' : 's' ?></span>
          <span><b><?= number_format($s['uniques']) ?></b> unique</span>
          <span><b><?= number_format($s['leads']) ?></b> lead<?= $s['leads'] === 1 ? '' : 's' ?></span>
        </div>
        <form class="qr-dl" method="get" action="qr-download.php">
          <input type="hidden" name="id" value="<?= $lid ?>">
          <label class="sr-only" for="qr-size-<?= $lid ?>">PNG size</label>
          <select id="qr-size-<?= $lid ?>" name="size">
            <option value="600">600 px</option>
            <option value="1200" selected>1200 px</option>
            <option value="2400">2400 px</option>
          </select>
          <button type="submit" class="btn btn-primary btn-sm" name="format" value="png">PNG ↓</button>
          <button type="submit" class="btn btn-ghost btn-sm" name="format" value="svg">SVG ↓</button>
        </form>
        <details class="qr-more"<?= $editOpen ? ' open' : '' ?>>
          <summary>Destination, edit, pause</summary>
          <div class="qr-more-body">
            <div class="qc-h">Opens</div>
            <div class="qr-goes"><a href="<?= h($goes) ?>" target="_blank" rel="noopener"><?= h($showUrl($goes)) ?></a></div>
            <?php if ($l['notes'] !== ''): ?><p class="t-sub" style="margin-top:.5rem"><?= nl2br(h((string) $l['notes'])) ?></p><?php endif; ?>
            <form method="post" class="qr-edit" action="campaign-edit.php?id=<?= (int) $id ?>#qr-<?= $lid ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="update_link"><input type="hidden" name="link_id" value="<?= $lid ?>">
              <?php if ($editOpen): ?><div class="alert alert-error"><?= h($editErrors[$lid]) ?></div><?php endif; ?>
              <div class="field">
                <label for="qr-p-<?= $lid ?>">Placement</label>
                <input type="text" id="qr-p-<?= $lid ?>" name="placement" maxlength="100" value="<?= h($editOpen ? (string) ($_POST['placement'] ?? '') : (string) $l['placement']) ?>" list="qc-placement-list" required>
              </div>
              <div class="field">
                <label for="qr-d-<?= $lid ?>">Destination for this code only</label>
                <input type="text" id="qr-d-<?= $lid ?>" name="destination" maxlength="500" value="<?= h($editOpen ? (string) ($_POST['destination'] ?? '') : (string) $l['destination']) ?>" placeholder="Campaign’s: <?= h((string) $campaign['destination']) ?>">
              </div>
              <div class="field">
                <label for="qr-n-<?= $lid ?>">Notes</label>
                <input type="text" id="qr-n-<?= $lid ?>" name="notes" maxlength="500" value="<?= h($editOpen ? (string) ($_POST['notes'] ?? '') : (string) $l['notes']) ?>" placeholder="e.g. 500 copies, back cover">
              </div>
              <button type="submit" class="btn btn-primary btn-sm">Save</button>
            </form>
            <div class="qr-more-actions">
              <form method="post" action="campaign-edit.php?id=<?= (int) $id ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_link"><input type="hidden" name="link_id" value="<?= $lid ?>">
                <button type="submit" class="link-btn"><?= (int) $l['is_active'] ? 'Pause this QR code' : 'Activate this QR code' ?></button>
              </form>
              <?php if ($s['scans'] === 0): // all-time scans, bots left out ?>
              <form method="post" action="campaign-edit.php?id=<?= (int) $id ?>" data-confirm="<?= h('Delete the QR code for "' . $l['placement'] . '"? If it was already printed, scanning it will show "page not found".') ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_link"><input type="hidden" name="link_id" value="<?= $lid ?>">
                <button type="submit" class="link-btn link-danger">Delete</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
        </details>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if (!(int) $campaign['is_active']): ?>
  <div class="access-note">This campaign is paused: none of its QR codes count scans, and they all send people to the home page.</div>
  <?php endif; ?>
</section>

<section class="card" id="add" aria-labelledby="qc-add-title">
  <h2 class="card-title" id="qc-add-title">Add a QR code</h2>
  <div class="card-desc">For another placement in this campaign, such as a second banner. It gets its own tracking URL and its own numbers.</div>
  <?php $unused = array_values(array_filter(QR_PLACEMENTS, fn ($p) => !isset($usedPlacements[mb_strtolower($p)]))); ?>
  <?php if ($unused): ?>
  <div class="qc-quick">
    <span class="t-sub">Quick add:</span>
    <?php foreach ($unused as $p): ?>
    <form method="post" action="campaign-edit.php?id=<?= (int) $id ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_link"><input type="hidden" name="placement" value="<?= h($p) ?>">
      <button type="submit" class="qc-chip">+ <?= h($p) ?></button>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
  <?php if ($addError): ?><div class="alert alert-error"><?= h($addError) ?></div><?php endif; ?>
  <form method="post" action="campaign-edit.php?id=<?= (int) $id ?>#add" class="qc-add-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_link">
    <div class="field">
      <label for="qc-add-p">Placement</label>
      <input type="text" id="qc-add-p" name="placement" maxlength="100" value="<?= h($addForm['placement']) ?>" list="qc-placement-list" placeholder="e.g. Banner – Hall B" required>
    </div>
    <div class="field">
      <label for="qc-add-d">Destination <span class="qc-opt">optional</span></label>
      <input type="text" id="qc-add-d" name="destination" maxlength="500" value="<?= h($addForm['destination']) ?>" placeholder="Campaign’s: <?= h((string) $campaign['destination']) ?>">
    </div>
    <div class="field">
      <label for="qc-add-n">Notes <span class="qc-opt">optional</span></label>
      <input type="text" id="qc-add-n" name="notes" maxlength="500" value="<?= h($addForm['notes']) ?>" placeholder="e.g. 2 × 6 ft, entrance">
    </div>
    <button type="submit" class="btn btn-primary">Add QR code</button>
  </form>
</section>
<?php endif; ?>

<form method="post" class="card" id="details" aria-labelledby="qc-details-title" data-utm-form>
  <?= csrf_field() ?><input type="hidden" name="action" value="save_campaign">
  <h2 class="card-title" id="qc-details-title"><?= $isNew ? 'Campaign' : 'Campaign details' ?></h2>
  <div class="card-desc"><?= $isNew
      ? 'Source, Medium and Campaign become the UTM tags on every scan, so this campaign shows up by name in Lead Source and Analytics.'
      : 'Changes apply to new scans. The QR codes themselves never change, so anything already printed keeps working.' ?></div>

  <div class="qc-form-grid">
    <?= $field('name', 'Campaign name', '', ['maxlength' => 190, 'placeholder' => 'Event December 2026', 'required' => 'required', 'data-utm-name' => '']) ?>
    <?= $field('destination', 'Destination URL', 'Where people land after scanning: a page on this site like <code>/</code> or <code>/digital-commerce</code>, or a full https:// address.', ['maxlength' => 500, 'placeholder' => '/', 'required' => 'required']) ?>
    <?= $field('utm_source', 'Source', 'Where the visitor met you, e.g. Event or Exhibition.', ['maxlength' => 100, 'list' => 'qc-source-list', 'required' => 'required', 'data-utm' => 'utm_source']) ?>
    <?= $field('utm_medium', 'Medium', 'The kind of material, e.g. QR, Offline or Print.', ['maxlength' => 100, 'list' => 'qc-medium-list', 'required' => 'required', 'data-utm' => 'utm_medium']) ?>
    <?= $field('utm_campaign', 'Campaign', 'The campaign tag. Left blank, the campaign name is used.', ['maxlength' => 100, 'placeholder' => 'Same as the campaign name', 'data-utm' => 'utm_campaign']) ?>
    <div class="field<?= isset($errors['notes']) ? ' has-error' : '' ?>">
      <label for="qc-notes">Notes <span class="qc-opt">optional</span></label>
      <textarea id="qc-notes" name="notes" rows="2" maxlength="2000" placeholder="e.g. Stall 14, Chennai Trade Centre, 12–14 Dec"><?= h((string) ($form['notes'] ?? '')) ?></textarea>
      <?php if (isset($errors['notes'])): ?><div class="field-error"><?= h($errors['notes']) ?></div><?php endif; ?>
    </div>
  </div>

  <?php if ($isNew): ?>
  <fieldset class="qc-placements<?= isset($errors['placements']) ? ' has-error' : '' ?>">
    <legend>Placements <span class="t-sub">One QR code is made for each.</span></legend>
    <div class="qc-placement-grid">
      <?php foreach (QR_PLACEMENTS as $p): ?>
      <label class="checkbox-row"><input type="checkbox" name="placements[]" value="<?= h($p) ?>"<?= in_array($p, $checked, true) ? ' checked' : '' ?>> <?= h($p) ?></label>
      <?php endforeach; ?>
    </div>
    <div class="field" style="margin-top:.9rem">
      <label for="qc-other">Other placements <span class="qc-opt">one per line</span></label>
      <textarea id="qc-other" name="other_placements" rows="2" placeholder="Banner – Entrance&#10;Table Tent"><?= h($otherPlacements) ?></textarea>
    </div>
    <?php if (isset($errors['placements'])): ?><div class="field-error"><?= h($errors['placements']) ?></div><?php endif; ?>
  </fieldset>
  <?php endif; ?>

  <div class="qc-utm-preview" aria-live="polite">
    <span class="t-sub">Each scan opens the destination with</span>
    <code data-utm-preview><?= h('?' . http_build_query(array_filter([
        'utm_source' => qr_utm_value((string) $form['utm_source']),
        'utm_medium' => qr_utm_value((string) $form['utm_medium']),
        'utm_campaign' => qr_utm_value((string) ($form['utm_campaign'] !== '' ? $form['utm_campaign'] : $form['name'])),
    ], 'strlen'), '', '&', PHP_QUERY_RFC3986) . '&utm_content=<placement>') ?></code>
  </div>

  <div class="qc-form-foot">
    <button type="submit" class="btn btn-primary"><?= $isNew ? 'Create campaign and QR codes' : 'Save details' ?></button>
    <?php if ($isNew): ?><a class="btn btn-ghost" href="campaigns.php">Cancel</a><?php endif; ?>
  </div>
</form>

<?php if (!$isNew): ?>
<section class="card qc-danger" aria-labelledby="qc-delete-title">
  <h2 class="card-title" id="qc-delete-title">Delete campaign</h2>
  <?php if ($stats['totals']['scans'] > 0): ?>
    <p class="card-desc" style="margin-bottom:0">This campaign's QR codes have been scanned, so it can't be deleted and its numbers stay in the reports. To stop it, use <b>Pause campaign</b> at the top.</p>
  <?php else: ?>
    <p class="card-desc">Nothing has been scanned yet. Deleting removes the campaign and its <?= count($links) ?> QR code<?= count($links) === 1 ? '' : 's' ?>; any already printed will show "page not found".</p>
    <form method="post" data-confirm="<?= h('Delete "' . $campaign['name'] . '" and its QR codes? This can’t be undone.') ?>">
      <?= csrf_field() ?><input type="hidden" name="action" value="delete_campaign">
      <button type="submit" class="btn btn-danger">Delete campaign</button>
    </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<datalist id="qc-placement-list"><?php foreach (QR_PLACEMENTS as $p): ?><option value="<?= h($p) ?>"><?php endforeach; ?></datalist>
<datalist id="qc-source-list"><?php foreach (QR_SOURCES as $p): ?><option value="<?= h($p) ?>"><?php endforeach; ?></datalist>
<datalist id="qc-medium-list"><?php foreach (QR_MEDIUMS as $p): ?><option value="<?= h($p) ?>"><?php endforeach; ?></datalist>

<script src="<?= asset_url('/admin/assets/campaigns.js') ?>" defer></script>
<?php include __DIR__ . '/includes/footer.php'; ?>
