<?php
/** Small pieces shared by the Insights and API keys screens. */

/** Before migration 040 there is nothing to show: send the admin to run it. */
function insights_admin_ready(PDO $pdo): void
{
    if (!insights_ready($pdo)) {
        $_SESSION['seo_flash'] = [];
        header('Location: run-migrations.php');
        exit;
    }
}

function insights_admin_assets(): void
{
    echo '<link rel="stylesheet" href="' . asset_url('/admin/assets/insights.css') . '">';
    echo '<script src="' . asset_url('/admin/assets/insights.js') . '" defer></script>';
}

/** A read-only address with its Copy button. */
function insights_copy_field(string $label, string $value): string
{
    static $n = 0;
    $id = 'copy-' . ++$n;
    return '<div class="ins-copy"><label for="' . $id . '">' . h($label) . '</label><div class="media-url"><input id="' . $id . '" readonly value="' . h($value) . '">'
        . '<button type="button" class="btn btn-primary" data-copy="' . h($value) . '">Copy</button></div></div>';
}

/** Straight after publishing: the links, ready to copy. */
function insights_published_panel(PDO $pdo): void
{
    $id = (int) ($_SESSION['insight_published'] ?? 0);
    unset($_SESSION['insight_published']);
    $row = $id ? insight_by_id($pdo, $id) : null;
    if (!$row || $row['status'] !== 'published') {
        return;
    }
    $url = insight_url($row);
    echo '<section class="ins-live" aria-label="Published"><h2>“' . h($row['title']) . '” is live</h2>',
        insights_copy_field('Insight link', $url),
        $row['type'] === 'demo' ? insights_copy_field('Demo link, for Instagram messages', $url . '/demo') : '',
        '</section>';
}
