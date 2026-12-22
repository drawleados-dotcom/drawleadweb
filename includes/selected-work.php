<?php
/**
 * The case studies in the homepage's "Selected Work" section, shared with the
 * strategy-call page's carousel (templates/private-booking-body.php).
 * Edit the copy here: one entry per case study. Their order, and which one the
 * homepage opens first, are set in Admin → Selected Work.
 *
 * 'accent' is the panel's colour, one of the site tints mint, sky, lilac or aqua.
 * 'photo' is a greyscale picture the panel tints (the files in assets/home10/work
 * are Unsplash stock). 'mock' picks the dashboard the homepage draws over it;
 * its sample numbers are in templates/home10-body.php.
 */

/** A case study's address if it is still published, else $fallback, so a card
 * never links to a 404 after a case study is renamed or unpublished in admin. */
function selected_work_case_href(PDO $pdo, string $slug, string $fallback): string
{
    try {
        $stmt = $pdo->prepare("SELECT 1 FROM case_studies WHERE slug = ? AND status = 'published'");
        $stmt->execute([$slug]);
        return $stmt->fetchColumn() ? '/case-studies/' . $slug : $fallback;
    } catch (PDOException $e) {
        return $fallback;
    }
}

/**
 * The case studies in the order saved in Admin → Selected Work.
 * Returns ['projects' => [...], 'expanded' => id of the one the homepage opens first].
 */
function selected_work_projects(PDO $pdo): array
{
    $projects = [
        [
            'id' => 'construction',
            'accent' => 'mint',
            'icon' => 'i-building',
            'photo' => '/assets/home10/work/construction.webp',
            'photoAlt' => 'Site crew working among steel reinforcement, seen from above',
            'category' => 'Construction & Real Estate',
            'title' => ['Multiple Construction Operations.', 'One Connected Business System'],
            'text' => 'A custom-engineered Construction Business OS connecting project management, site operations, procurement, materials, contractors and finance, bringing greater visibility and control across everyday construction workflows.',
            'chips' => ['Project Management', 'Site Operations', 'Procurement', 'Material Management', 'Contractor Management', 'Finance (Profit Per Project)'],
            'href' => selected_work_case_href($pdo, 'from-manual-construction-operations-to-a-fully-integrated-erp-ecosystem', '/case-studies'),
            'mock' => 'profit',
            'mockLabel' => 'Sample dashboard: project profitability across four construction projects',
        ],
        [
            'id' => 'ecommerce',
            'accent' => 'sky',
            'icon' => 'i-cart',
            'photo' => '/assets/home10/work/ecommerce.webp',
            'photoAlt' => 'Rail of plain t-shirts on hangers',
            'category' => 'Ecommerce Solutions',
            'title' => ['Beyond Standard Shopify.', '100+ Custom Product Pages Built to Convert.'],
            'text' => 'A custom-developed Shopify ecommerce experience featuring 100+ uniquely designed product pages, intuitive navigation and tailored functionality. Engineered to simplify product discovery, create a seamless shopping journey and support higher conversion rates.',
            'chips' => ['Custom Shopify Development', '100+ Unique Product Pages', 'Custom Functionality', 'User Experience Design', 'Conversion Rate Optimization'],
            'href' => '/case-studies?service=Ecommerce+Solutions',
            'mock' => 'store',
            'mockLabel' => 'Sample dashboard: store revenue, conversion and top product pages',
        ],
        [
            'id' => 'healthcare',
            'accent' => 'lilac',
            'icon' => 'i-heart',
            'photo' => '/assets/home10/work/healthcare.webp',
            'photoAlt' => 'Clinician fitting a wrist brace for a patient',
            'category' => 'Healthcare',
            'title' => ['Connected Digital Solutions for', 'Multi-Branch Healthcare Operations'],
            'text' => 'Digital solutions supporting a multi-branch physiotherapy business through its online presence, digital marketing and operational technology initiatives. Bringing together patient-focused digital experiences and business growth solutions.',
            'chips' => ['Healthcare Digital Solutions', 'SEO', 'Performance Marketing', 'Business Systems', 'Digital Growth'],
            'href' => selected_work_case_href($pdo, 'from-fragmented-clinic-operations-to-a-unified-multi-branch-physiotherapy-management-system', '/case-studies'),
            'mock' => 'branches',
            'mockLabel' => 'Sample dashboard: enquiries and bookings across four branches',
        ],
        [
            'id' => 'automation',
            'accent' => 'aqua',
            'icon' => 'i-chat',
            'photo' => '/assets/home10/work/automation.webp',
            'photoAlt' => 'Paper speech bubble with three dots',
            'category' => 'AI & Business Automation',
            'title' => ['Smarter Customer Communication', 'Through WhatsApp Automation'],
            'text' => 'A business communication automation solution designed to streamline customer interactions and connect WhatsApp communication with structured business workflows, helping businesses manage conversations more efficiently.',
            'chips' => ['WhatsApp Automation', 'Business Communication', 'Workflow Automation', 'System Integration'],
            'href' => '/case-studies',
            'mock' => 'chat',
            'mockLabel' => 'Sample chat: an enquiry answered automatically, booked, and added to the CRM',
        ],
    ];

    $order = [];
    $expanded = '';
    try {
        $savedRaw = $pdo->query("SELECT `value` FROM settings WHERE `key`='home10_selected_work'")->fetchColumn();
        $saved = is_string($savedRaw) ? json_decode($savedRaw, true) : null;
        if (is_array($saved)) {
            $order = isset($saved['order']) && is_array($saved['order']) ? $saved['order'] : [];
            $expanded = isset($saved['expanded']) && is_string($saved['expanded']) ? $saved['expanded'] : '';
        }
    } catch (PDOException $e) {
        // Keep the default order and first card if settings are unavailable.
    }
    $byId = [];
    foreach ($projects as $project) {
        $byId[$project['id']] = $project;
    }
    $ordered = [];
    foreach ($order as $projectId) {
        if (is_string($projectId) && isset($byId[$projectId])) {
            $ordered[] = $byId[$projectId];
            unset($byId[$projectId]);
        }
    }
    $projects = array_merge($ordered, array_values($byId));
    if (!in_array($expanded, array_column($projects, 'id'), true)) {
        $expanded = $projects[0]['id'] ?? '';
    }
    return ['projects' => $projects, 'expanded' => $expanded];
}
