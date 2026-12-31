<?php
/**
 * Which database migrations this site still needs. One list, used by the
 * "Pending" notices (dashboard, sidebar) and by admin/run-migrations.php, so
 * they can't disagree.
 *
 *   applied  its change is in the database
 *   pending  needed, not run yet
 *   retired  it only added a page that has since been removed from the site
 *            (an old homepage, a /platform-* or /industry-* page). Running it
 *            would publish that page again, so it is never offered.
 *
 * 039 is not listed: the site applies it by itself (blog_ensure_category_column()).
 */

/** The migrations, in order, as ['002' => 'applied', ...]. */
function migration_statuses(PDO $pdo): array
{
    $tables = array_flip($pdo->query(
        'SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
    )->fetchAll(PDO::FETCH_COLUMN));
    $columns = $pdo->query(
        "SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), LOWER(DATA_TYPE) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('pages', 'blogs', 'case_studies', 'site_popup', 'bookings')"
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    $pages = $pdo->query('SELECT slug, template FROM pages')->fetchAll();
    $slugs = array_flip(array_column($pages, 'slug'));
    $templates = array_count_values(array_column($pages, 'template'));

    $table = fn (string ...$names): bool => !array_diff($names, array_keys($tables));
    $column = fn (string ...$names): bool => !array_diff($names, array_keys($columns));
    $slug = fn (string ...$names): bool => !array_diff($names, array_keys($slugs));
    $template = fn (string ...$names): bool => !array_diff($names, array_keys($templates));

    $done = [
        '002' => $column('blogs.scheduled_at'),
        '003' => $table('booking_availability', 'booking_form_fields', 'bookings', 'booking_notification_emails'),
        '004' => $table('whatsapp_flow_steps', 'whatsapp_leads'),
        '005' => $table('case_studies'),
        '006' => $column('pages.focus_keyword', 'blogs.focus_keyword', 'case_studies.focus_keyword'),
        '007' => $table('case_study_services'),
        '008' => $table('site_popup'),
        '009' => $column('site_popup.trigger_delay'),
        '010' => $slug('/custom-erp-solution', '/ecommerce-solutions', '/marketing-solutions'),
        // 011 added the 7th page as /platform-rd; 012 renames it to /platform-inventory.
        '011' => $slug('/platform-management', '/platform-sales', '/platform-marketing', '/platform-operations', '/platform-finance', '/platform-hr')
            && ($slug('/platform-rd') || $slug('/platform-inventory')),
        '012' => $slug('/platform-inventory'),
        '013' => count(preg_grep('#^/industry-#', array_keys($slugs))) >= 20,
        '014' => $table('site_sidebar'),
        '015' => $slug('/home-2'),
        '016' => $column('pages.status', 'pages.show_in_menu'),
        '017' => ($columns['site_popup.image'] ?? '') === 'text',
        '018' => $table('analyze_reports'),
        '019' => $slug('/analyze'),
        '020' => $slug('/ulagai'),
        '021' => $slug('/crm-solution'),
        '022' => $slug('/home-5'),
        '023' => $slug('/final-home'),
        '024' => $slug('/home-7'),
        '025' => $slug('/home-8'),
        '026' => $slug('/home-9'),
        '027' => $table('page_content'),
        '028' => $table('page_content_versions'),
        '029' => $table('popups'),
        '030' => $table('lead_sources'),
        '031' => $table('seo_redirects', 'seo_404_log', 'seo_schemas'),
        '032' => $template('home10'),
        '033' => $template('privacy-policy', 'refund-policy', 'terms-and-conditions'),
        '034' => $template('business-systems'),
        '035' => $template('digital-commerce'),
        '036' => $template('ai-automation'),
        '037' => $template('marketing-growth'),
        '038' => $template('eight-week-program'),
        '040' => $table('insight_log'),
        '041' => $column('bookings.active_slot'),
    ];

    // These only insert pages of the site as it was before Home 10 (032). Once
    // Home 10 is there, a missing one was deleted or given a new address on purpose.
    $oldPages = ['010', '011', '012', '013', '015', '019', '020', '021', '022', '023', '024', '025', '026'];

    $status = [];
    foreach ($done as $name => $applied) {
        $status[$name] = $applied ? 'applied'
            : ($done['032'] && in_array($name, $oldPages, true) ? 'retired' : 'pending');
    }
    return $status;
}

/** The numbers still to run, e.g. ['041']. */
function pending_migrations(PDO $pdo): array
{
    return array_map('strval', array_keys(migration_statuses($pdo), 'pending', true));
}

function pending_migrations_exist(PDO $pdo): bool
{
    return pending_migrations($pdo) !== [];
}
