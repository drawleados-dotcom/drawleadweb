<?php
/**
 * 8-Week Business Implementation Program (/8-week-program, template "eight-week-program").
 *
 * Built on the home page's components and palette: /assets/home10.css and
 * home10.js load first and the page sits in .h10, so buttons, pills, the word
 * reveal on headings, the line illustrations (.il) and the footer are shared
 * with Home and the service pages. What is particular to this page is
 * /assets/ewk.css (everything under .ew) and /assets/ewk.js. Each section has
 * its own layout, and the page is built to convert: one clear next step in
 * every section, a call bar that follows you down the page, a readiness check
 * and the questions people ask before they book.
 *
 *   01 hero          the promise beside an 8-week calendar ticking to go-live
 *   02 problem       the tools you already pay for, none of them connected;
 *                    the three questions; the six challenges
 *   03 program       what it covers as a checklist, the two phases as one bar
 *   04 journey       a sticky week navigator beside the eight week cards
 *   05 connected     six departments wired into one business system
 *   06 implement     seven modules as the home page's 3D cards
 *   07 who it's for  six industries beside a readiness check that scores itself
 *   08 why drawlead  a sticky statement beside six reasons
 *   09 faq           an accordion beside a "talk to us" card
 *   10 final CTA     the home page's light full-width close
 *
 * All copy is server-rendered inside <section>s, so Admin → Pages → Page
 * Content can edit it. Everything reads in full without JavaScript, and stands
 * still under prefers-reduced-motion.
 */
$activePage = 'eight-week-program';
include __DIR__ . '/partials/nav.php';

$ewIc = fn (string $id, string $class = 'ic'): string => '<svg class="' . $class . '" aria-hidden="true" focusable="false"><use href="#e-' . $id . '"/></svg>';
$ewArrow = $ewIc('arrow', 'ic h10-btn__arr');
$ewN = fn (int $i): string => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
$ewTint = ['mint' => '#DAF1E5', 'sky' => '#DFEAF9', 'lilac' => '#E8E2F5', 'aqua' => '#DCEFF0', 'peach' => '#F8E6D6', 'peri' => '#E3E5F6', 'rose' => '#F5E1E9', 'lime' => '#EDF0D7'];

// 01 · highlights [icon, label]
$ewHigh = [['calendar', '8-Week Structured Implementation'], ['target', 'Business-Specific System Engineering'], ['workflow', 'Connected Departments & Workflows'], ['users', 'Team Implementation & Training']];

// 02 · the tools a business already pays for [label, tint, x %, y %]
$ewTools = [['ERP', 'sky', 8, 14], ['CRM', 'lilac', 58, 6], ['Projects', 'peach', 74, 46], ['Accounts', 'lime', 4, 58], ['Sheets', 'mint', 40, 74], ['WhatsApp', 'aqua', 70, 82], ['Email', 'rose', 32, 30]];
$ewQs = ['But are your departments actually connected?', 'Are your employees following the same processes?', 'Can you see what\'s happening across your business without asking multiple people?'];
$ewProblems = [
    ['plug', 'Disconnected Software', 'Different departments use different applications that don\'t communicate with each other.'],
    ['db', 'Scattered Business Data', 'Important information is spread across spreadsheets, WhatsApp, emails and multiple systems.'],
    ['repeat', 'Manual & Repetitive Work', 'Employees spend valuable time updating records, preparing reports and coordinating routine activities.'],
    ['eye', 'No Real-Time Visibility', 'Management struggles to understand project progress, employee activities, sales performance and business operations.'],
    ['workflow', 'Unstructured Workflows', 'Tasks, responsibilities, approvals and departmental processes depend on individual employees.'],
    ['trend', 'Difficult to Scale Operations', 'As the business grows, managing more employees, projects, customers and departments becomes increasingly complicated.'],
];

// 03 · what the program covers
$ewCovers = ['Business Process Discovery & Audit', 'Department & Workflow Structuring', 'Custom Business System Engineering', 'Existing Software & Data Integration', 'Workflow Automation', 'Team Implementation & Training', 'Go-Live & Optimization'];

// 04 · the eight weeks [label, heading, text, what we do, deliverable]
$ewWeeks = [
    ['Discover & Audit', 'Understand How Your Business Really Works.', 'We work with business owners and department teams to understand how daily operations happen, where challenges exist and what needs to improve.', ['Understand Existing Workflows', 'Map Department Hierarchy', 'Identify Roles & Responsibilities', 'Review Existing Software & Tools', 'Understand Business Culture & Processes'], 'Business Discovery & Operational Assessment.'],
    ['Design & Engineer', 'Design the Right Systems Around Your Business.', 'Based on the discovery, we redesign workflows and define how departments, systems and information should work together.', ['Workflow Mapping', 'Process Redesign', 'System Architecture', 'Role-Based Access Planning', 'Implementation Planning'], 'Business Workflow & System Architecture.'],
    ['Build & Configure', 'Engineer Your Business Systems.', 'We develop and configure the required business applications, modules, dashboards and workflows based on the agreed scope.', ['Custom System Development', 'Department-Wise Modules', 'Dashboard Configuration', 'Role-Based System Development', 'Application Customization'], 'Custom Business Systems Built.'],
    ['Integrate & Prepare', 'Connect the Systems Before Going Live.', 'We prepare the systems, integrate the required applications and validate the workflows before implementation.', ['System Integration', 'Data Structuring', 'Workflow Testing', 'Application Validation', 'Implementation Readiness'], 'Business Systems Ready for Implementation.'],
    ['Live Data Integration', 'Bring Your Business Information Together.', 'We organize, migrate and integrate the required business data into the new system environment.', ['Existing Data Collection', 'Data Migration', 'Database Structuring', 'Data Synchronization', 'Data Verification & Validation'], 'Structured Business Data Integrated.'],
    ['Workflow Implementation', 'Make Your Departments Work Together.', 'We implement the agreed workflows and connect the activities, responsibilities and information flow between departments.', ['Department-Wise Implementation', 'Workflow Configuration', 'Task & Approval Automation', 'Interdepartmental Coordination', 'Process Connectivity'], 'Connected Business Workflows.'],
    ['Team Deployment & Training', 'Prepare Your Employees to Work With the New Systems.', 'We introduce the systems to your teams, explain their responsibilities and train employees to use the new workflows.', ['Employee Onboarding', 'Department-Wise Training', 'Role-Based Access', 'System Usage Guidance', 'Team Adoption Support'], 'Teams Trained & Ready to Operate.'],
    ['Go Live & Optimization', 'Take Your Connected Business Systems Live.', 'We deploy the implementation, monitor usage, address initial issues and optimize the workflows based on feedback.', ['Final System Deployment', 'Go-Live Support', 'Workflow Monitoring', 'Issue Resolution', 'Initial Optimization'], 'Live Business Systems, Connected Workflows & Trained Teams.'],
];
$ewWeekIc = ['search', 'pen', 'code', 'plug', 'db', 'workflow', 'users', 'rocket'];
$ewPhases = [['Phase 01', 'Engineer & Build', 'mint'], ['Phase 02', 'Implement & Go Live', 'sky']];

// 05 · departments [icon, tint, title, items]
$ewDepts = [
    ['megaphone', 'rose', 'Leads & Marketing', 'Lead Capture · Lead Assignment · Campaign Tracking · Follow-Ups · Lead Management'],
    ['users', 'sky', 'Sales & CRM', 'Customer Management · Sales Pipeline · Enquiries · Quotations · Customer Follow-Ups'],
    ['briefcase', 'peach', 'Project Management', 'Project Planning · Project Tracking · Task Assignment · Milestones · Project Updates'],
    ['check', 'lilac', 'Team & Task Management', 'Employee Management · Department Responsibilities · Task Tracking · Attendance · Performance'],
    ['wallet', 'lime', 'Finance & Accounts', 'Invoices · Payments · Expenses · Budget Tracking · Financial Records'],
    ['chart', 'mint', 'Reports & Profitability', 'Management Dashboards · Project-Wise Costs · Revenue Reports · Performance Analysis · Profitability'],
];
$ewSupport = ['Procurement', 'Inventory', 'Materials', 'Vendors', 'Contractors', 'HR'];

// 06 · what we implement [icon, tint, title, text]
$ewMods = [
    ['layers', 'mint', 'Custom ERP & Business Operating Systems', 'Centralize business processes, departments, responsibilities and operational information.'],
    ['users', 'sky', 'CRM & Customer Management', 'Organize leads, customers, enquiries, sales activities and follow-ups.'],
    ['briefcase', 'peach', 'Project & Operations Management', 'Manage projects, tasks, resources, procurement and day-to-day execution.'],
    ['calendar', 'lilac', 'HR & Workforce Management', 'Structure employee information, roles, attendance, responsibilities and team activities.'],
    ['wallet', 'lime', 'Finance & Business Management', 'Improve visibility into invoices, payments, expenses and business performance.'],
    ['sparkle', 'rose', 'AI & Workflow Automation', 'Reduce repetitive work through intelligent workflows, integrations and AI-powered applications.'],
    ['plug', 'aqua', 'System Integration & Data Intelligence', 'Connect existing applications, databases and business information for better visibility and decision-making.'],
];

// 07 · who it's for [icon, tint, title, text]
$ewWho = [
    ['hardhat', 'peach', 'Construction & Real Estate', 'Businesses managing multiple projects, sites, contractors, procurement activities and financial workflows.'],
    ['stetho', 'mint', 'Healthcare & Hospitals', 'Businesses managing multiple branches, employees, patient enquiries, appointments and operational processes.'],
    ['factory', 'lime', 'Manufacturing & Distribution', 'Businesses managing production, inventory, procurement, vendors, distribution and finance.'],
    ['bag', 'sky', 'Ecommerce & D2C', 'Growing businesses managing orders, inventory, customer data, marketing and multiple operational platforms.'],
    ['briefcase', 'lilac', 'Professional Services', 'Businesses managing clients, projects, employees, billing, delivery and internal workflows.'],
    ['grid', 'rose', 'Growing Multi-Department Businesses', 'Organizations where different teams operate independently and management needs better coordination and visibility.'],
];
$ewFit = ['You are managing operations through multiple spreadsheets and applications.', 'Your departments are not properly connected.', 'You depend heavily on employees for manual updates and coordination.', 'Management lacks a clear view of business activities.', 'You want to implement technology around your actual workflows.'];

// 08 · why drawlead [icon, title, text]
$ewWhy = [
    ['target', 'Business-First Approach', 'We understand your business requirements and operational challenges before recommending technology.'],
    ['code', 'Custom-Engineered Systems', 'We build and configure solutions around your workflows instead of forcing your business into generic software.'],
    ['users', 'Working Alongside Your Team', 'We collaborate with business owners, managers and employees throughout discovery, development and implementation.'],
    ['plug', 'Connected Technology', 'We bring existing applications, business data, workflows and custom systems together.'],
    ['rocket', 'Implementation & Adoption', 'We focus on deployment, team training and practical adoption—not just software delivery.'],
    ['repeat', 'Continuous Improvement', 'We use implementation feedback and operational requirements to identify areas for further improvement.'],
];

// 09 · questions [question, answer]
$ewFaq = [
    ['Is this an ERP implementation program?', 'It can include ERP implementation, but the program is broader. Depending on your requirements, it may include custom Business OS development, CRM, workflow automation, system integration and operational applications.'],
    ['Do we need to replace our existing software?', 'Not necessarily. We first understand your current software environment and identify what should be retained, integrated, improved or replaced.'],
    ['Is the system custom-built for our business?', 'The solution is designed around your business requirements. The agreed scope may involve custom development, configuration of existing platforms and third-party integrations.'],
    ['Will our employees receive training?', 'Yes. Team onboarding and department-wise training are part of the implementation journey.'],
    ['Can we implement systems for multiple departments?', 'Yes, subject to the agreed scope, complexity and implementation requirements.'],
    ['What happens after eight weeks?', 'The objective is to complete the agreed implementation and go-live activities within the program. Further enhancements, additional modules, support and ongoing development can be planned separately.'],
    ['Is the eight-week timeline guaranteed for every business?', 'The program follows an eight-week structure, but actual delivery depends on project complexity, scope, data readiness, third-party dependencies and client participation. These are assessed before confirming the implementation plan.'],
    ['How do we get started?', 'Book a business strategy call. We will understand your current operations, identify challenges and discuss whether the program is suitable for your business.'],
];
?>
<link rel="stylesheet" href="<?= asset_url('/assets/home10.css') ?>">
<link rel="stylesheet" href="<?= asset_url('/assets/ewk.css') ?>">
<script>document.documentElement.classList.add('js')</script>

<div class="h10 ew">
<svg width="0" height="0" style="position:absolute" aria-hidden="true" focusable="false"><defs>
<symbol id="e-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
<symbol id="e-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></symbol>
<symbol id="e-plus" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></symbol>
<symbol id="e-calendar" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2.5"/><path d="M3 10h18M8 3v4M16 3v4"/></symbol>
<symbol id="e-target" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r=".6"/></symbol>
<symbol id="e-workflow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="14.5" y="13.5" width="6.5" height="6.5" rx="1.8"/><path d="M9.5 7.2H12a3 3 0 013 3v3.3"/></symbol>
<symbol id="e-users" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17" cy="9" r="2.5"/><path d="M17 14c2.8 0 5 2.2 5 5"/></symbol>
<symbol id="e-plug" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 01-12 0zM12 17v4"/></symbol>
<symbol id="e-db" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/></symbol>
<symbol id="e-repeat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 0113.7-5.6L20 8.7M20 4v4.7h-4.7M20 12a8 8 0 01-13.7 5.6L4 15.3M4 20v-4.7h4.7"/></symbol>
<symbol id="e-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
<symbol id="e-trend" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/></symbol>
<symbol id="e-search" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.5 4.5"/></symbol>
<symbol id="e-pen" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l4.2-1 10.6-10.6a2.1 2.1 0 00-3-3L5.2 16z"/><path d="M14 7l3 3"/></symbol>
<symbol id="e-code" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M8 8l-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14"/></symbol>
<symbol id="e-rocket" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c3 2 5 5 5 9l-2.5 3h-5L7 12c0-4 2-7 5-9z"/><circle cx="12" cy="10" r="1.6"/><path d="M9.5 15L7 19M14.5 15L17 19M12 15v5"/></symbol>
<symbol id="e-megaphone" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10v4h3l8 4V6L7 10z"/><path d="M7 14l1.5 5h2.5L10 15M18 9.5a3.5 3.5 0 010 5"/></symbol>
<symbol id="e-briefcase" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2.5"/><path d="M9 7V5.5A1.5 1.5 0 0110.5 4h3A1.5 1.5 0 0115 5.5V7M3 13h18"/></symbol>
<symbol id="e-wallet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="13" rx="3"/><path d="M3 10h18M16.5 14.5h1"/></symbol>
<symbol id="e-chart" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V4M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/></symbol>
<symbol id="e-layers" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l9 5-9 5-9-5z"/><path d="M3 12.5l9 5 9-5"/><path d="M3 17l9 5 9-5" opacity=".55"/></symbol>
<symbol id="e-sparkle" viewBox="0 0 24 24"><path fill="currentColor" d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path fill="currentColor" d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/></symbol>
<symbol id="e-hardhat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17h18v2.5H3zM5 17a7 7 0 0 1 14 0M12 10V6.5M9 11V8.2M15 11V8.2"/></symbol>
<symbol id="e-stetho" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3v6a4 4 0 0 0 8 0V3M10 13v2.5a4 4 0 0 0 8 0V14"/><circle cx="18" cy="12" r="2"/></symbol>
<symbol id="e-factory" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21V10l6 3.5V10l6 3.5V5h4v16z"/><path d="M8 17h2M13 17h2"/></symbol>
<symbol id="e-bag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8z"/><path d="M9 10V7a3 3 0 0 1 6 0v3"/></symbol>
<symbol id="e-grid" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="3.5" width="7" height="7" rx="2"/><rect x="13.5" y="3.5" width="7" height="7" rx="2"/><rect x="3.5" y="13.5" width="7" height="7" rx="2"/><rect x="13.5" y="13.5" width="7" height="7" rx="2"/></symbol>
<symbol id="e-flag" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 21V4M5 4h11l-2 4 2 4H5"/></symbol>
<symbol id="e-chat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A1.5 1.5 0 015.5 4h13A1.5 1.5 0 0120 5.5v9a1.5 1.5 0 01-1.5 1.5H10l-4.5 4v-4h0A1.5 1.5 0 014 14.5z"/><path d="M8 9h8M8 12h5"/></symbol>
<symbol id="e-broken" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9 15l-2.5 2.5a3 3 0 01-4.2-4.2L4.8 10.8M15 9l2.5-2.5a3 3 0 014.2 4.2l-2.5 2.5M8 4v2M4 8h2M16 20v-2M20 16h-2"/></symbol>
</defs></svg>
<a class="skip" href="#ew-top">Skip to content</a>
<div class="progress" aria-hidden="true"><i></i></div><main>

<!-- 01 · Hero: the promise beside an 8-week calendar ticking through to go-live -->
<section class="bsh ew-hero" id="ew-top">
  <div class="wrap ew-hero__grid">
    <div class="ew-hero__copy">
      <span class="pill reveal"><span class="pill__dot" aria-hidden="true"></span>Drawlead · 8-Week Business Implementation Program</span>
      <h1 class="ew-hero__h1">Transform the Way Your Business Works. <span class="ew-hero__em">In 8 Weeks.</span></h1>
      <p class="ew-hero__q reveal" style="--d:.12s">Your business is growing, but are your systems growing with it?</p>
      <p class="ew-hero__lede reveal" style="--d:.16s">Disconnected software, scattered data, manual processes and unstructured workflows make managing a growing business increasingly difficult.</p>
      <p class="ew-hero__sub reveal" style="--d:.2s">Our structured 8-week implementation program helps you understand your business operations, redesign workflows, engineer connected business systems and implement technology that works around your business.</p>
      <div class="ew-hero__ctas reveal" style="--d:.26s">
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Book Your Business Strategy Call</span><?= $ewArrow ?></a>
        <a class="h10-btn ew-btn-line" href="#journey"><span>Explore the 8-Week Program</span><?= $ewArrow ?></a>
      </div>
    </div>
    <figure class="ew-cal reveal" style="--d:.1s" aria-hidden="true">
      <div class="ew-cal__card">
        <div class="ew-cal__hd"><span><?= $ewIc('calendar') ?><b>Implementation plan</b></span><em><i></i>On track</em></div>
<?php foreach ($ewPhases as $p => [$pk, $pt, $ptint]): ?>
        <div class="ew-cal__phase t-<?= $ptint ?>"><small><?= $pk ?> · <?= $pt ?></small>
          <div class="ew-cal__weeks">
<?php for ($w = $p * 4; $w < $p * 4 + 4; $w++): ?>
            <span class="ew-cal__w" style="--i:<?= $w ?>"><b>W<?= $w + 1 ?></b><small><?= h(explode(' ', $ewWeeks[$w][0])[0]) ?></small><i><?= $ewIc($w === 7 ? 'flag' : 'check') ?></i></span>
<?php endfor; ?>
          </div>
        </div>
<?php endforeach; ?>
        <div class="ew-cal__bar"><span>Week 8</span><i></i><b>Go live</b></div>
      </div>
      <span class="ew-float"><i><?= $ewIc('rocket') ?></i><span><b>Live business systems</b><small>Connected workflows · trained teams</small></span></span>
    </figure>
  </div>
  <div class="wrap">
    <ul class="ew-high" role="list">
<?php foreach ($ewHigh as $i => [$icon, $label]): ?>
      <li class="reveal" style="--d:<?= $i * .06 ?>s"><i><?= $ewIc($icon) ?></i><?= h($label) ?></li>
<?php endforeach; ?>
    </ul>
  </div>
</section>

<!-- 02 · The problem: the tools you already pay for, the three questions, the six challenges -->
<section class="ew-prob" id="problem">
  <div class="wrap">
    <div class="ew-prob__top">
      <div class="ew-sprawl reveal" aria-hidden="true">
<?php foreach ($ewTools as $i => [$tool, $tint, $x, $y]): ?>
        <span class="ew-sprawl__t" style="--pt:<?= $ewTint[$tint] ?>;left:<?= $x ?>%;top:<?= $y ?>%;--i:<?= $i ?>"><?= h($tool) ?></span>
<?php endforeach; ?>
        <span class="ew-sprawl__x" style="left:36%;top:20%"><?= $ewIc('broken') ?></span>
        <span class="ew-sprawl__x" style="left:58%;top:56%"><?= $ewIc('broken') ?></span>
        <span class="ew-sprawl__x" style="left:22%;top:66%"><?= $ewIc('broken') ?></span>
        <span class="ew-sprawl__c"><b>7 tools</b><small>0 connections</small></span>
      </div>
      <div class="ew-prob__copy">
        <span class="pill ew-pill t-rose reveal"><span class="pill__dot" aria-hidden="true"></span>Growing Businesses Need More Than More Software</span>
        <h2 class="h2">How Many Tools Does Your Business Need Before Everything Finally Works Together?</h2>
        <p class="lede reveal" style="--d:.1s">You may already have ERP software, CRM tools, project management applications, accounting software and multiple spreadsheets.</p>
        <ul class="ew-qs" role="list">
<?php foreach ($ewQs as $i => $q): ?>
          <li class="reveal" style="--d:<?= .14 + $i * .06 ?>s"><span aria-hidden="true">?</span><?= h($q) ?></li>
<?php endforeach; ?>
        </ul>
        <p class="ew-prob__close reveal">Buying more software doesn't automatically solve operational problems. Without structured workflows, connected systems and proper implementation, businesses continue depending on spreadsheets, manual updates and individual employees.</p>
      </div>
    </div>
    <div class="ew-six">
      <span class="ew-kick reveal">The six common business challenges</span>
      <ol class="ew-six__list" role="list">
<?php foreach ($ewProblems as $i => [$icon, $title, $text]): ?>
        <li class="reveal" style="--d:<?= ($i % 3) * .06 ?>s"><span class="ew-six__n"><?= $ewN($i) ?></span><i><?= $ewIc($icon) ?></i><h3><?= h($title) ?></h3><p><?= h($text) ?></p></li>
<?php endforeach; ?>
      </ol>
      <div class="ew-center reveal"><a class="h10-btn h10-btn--dark" href="/book" data-book><span>Let's Fix Your Business Operations</span><?= $ewArrow ?></a></div>
    </div>
  </div>
</section>

<!-- 03 · The program: what it covers, the two phases as one bar -->
<section class="ew-prog" id="program">
  <div class="ew-prog__stage">
    <div class="wrap ew-prog__grid">
      <div class="ew-prog__copy">
        <span class="pill ew-pill t-mint reveal"><span class="pill__dot" aria-hidden="true"></span>A Structured Business Implementation Program</span>
        <h2 class="h2">Not Another Software Purchase. <span class="grn">A Structured Business Transformation.</span></h2>
        <p class="ew-prog__big reveal" style="--d:.1s">We don't begin by selling you software. We begin by understanding how your business works.</p>
        <p class="lede reveal" style="--d:.14s">Over eight weeks, our team works alongside your business to understand existing operations, identify gaps, redesign workflows, engineer the required technology and implement connected business systems.</p>
        <p class="lede lede--strong reveal" style="--d:.18s">The goal is to bring your people, processes, departments and technology into one connected business environment.</p>
        <a class="h10-btn h10-btn--dark reveal" href="/book" data-book><span>Discuss Your 8-Week Implementation</span><?= $ewArrow ?></a>
      </div>
      <div class="ew-prog__side">
        <div class="ew-covers reveal">
          <span class="ew-kick">What the program covers</span>
          <ol role="list">
<?php foreach ($ewCovers as $i => $c): ?>
            <li style="--i:<?= $i ?>"><?= $ewIc('check') ?><?= h($c) ?></li>
<?php endforeach; ?>
          </ol>
        </div>
        <div class="ew-split reveal">
          <span class="ew-kick">Program structure</span>
          <div class="ew-split__bar" aria-hidden="true"><?php for ($w = 1; $w <= 8; $w++): ?><i class="<?= $w <= 4 ? 'a' : 'b' ?>"><?= $w ?></i><?php endfor; ?></div>
          <div class="ew-split__ph">
            <div class="t-mint"><b>4 weeks</b><h3>Engineer &amp; Build</h3><p>Understand your business, design the solution, build the systems and prepare them for implementation.</p></div>
            <div class="t-sky"><b>4 weeks</b><h3>Implement &amp; Go Live</h3><p>Integrate data, implement workflows, train teams and launch the connected business systems.</p></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- 04 · The journey: a sticky week navigator beside the eight week cards -->
<section class="ew-jour" id="journey">
  <div class="wrap">
    <div class="ew-head ew-head--center">
      <span class="pill ew-pill t-sky reveal"><span class="pill__dot" aria-hidden="true"></span>From Business Discovery to Live Implementation</span>
      <h2 class="h2">Eight Weeks. Two Phases. <span class="grn">One Connected Business.</span></h2>
      <p class="lede reveal" style="--d:.1s">A structured implementation journey that takes your business from understanding existing operational challenges to deploying connected systems and workflows.</p>
    </div>
    <div class="ew-jour__grid" data-ew-journey>
      <nav class="ew-nav" aria-label="The eight weeks">
        <div class="ew-nav__card">
          <span class="ew-nav__track" aria-hidden="true"><i data-ew-fill></i></span>
<?php foreach ($ewWeeks as $w => [$label]): ?>
<?php if ($w % 4 === 0): [$pk, $pt] = $ewPhases[intdiv($w, 4)]; ?>
          <span class="ew-nav__ph"><?= $pk ?> · <?= $pt ?></span>
<?php endif; ?>
          <a class="ew-nav__w" href="#week-<?= $w + 1 ?>" data-ew-link><i><?= $w + 1 ?></i><span><small>Week <?= $ewN($w) ?></small><?= h($label) ?></span></a>
<?php endforeach; ?>
          <a class="ew-nav__cta" href="/book" data-book><?= $ewIc('calendar') ?>Plan my 8 weeks</a>
        </div>
      </nav>
      <div class="ew-weeks">
<?php foreach ($ewWeeks as $w => [$label, $heading, $text, $items, $deliv]): ?>
<?php if ($w % 4 === 0): [$pk, $pt, $ptint] = $ewPhases[intdiv($w, 4)]; ?>
        <div class="ew-phase t-<?= $ptint ?> reveal"><b><?= $pk ?></b><span><?= $pt ?></span><small>Weeks <?= $w + 1 ?>–<?= $w + 4 ?></small></div>
<?php endif; ?>
        <article class="ew-week t-<?= $ewPhases[intdiv($w, 4)][2] ?>" id="week-<?= $w + 1 ?>" data-ew-week>
          <div class="ew-week__side"><span class="ew-week__no"><small>Week</small><?= $ewN($w) ?></span><i><?= $ewIc($ewWeekIc[$w]) ?></i></div>
          <div class="ew-week__main">
            <span class="ew-kick"><?= h($label) ?></span>
            <h3><?= h($heading) ?></h3>
            <p><?= h($text) ?></p>
            <span class="ew-week__wl">What we do</span>
            <ul role="list"><?php foreach ($items as $t): ?><li><?= $ewIc('check') ?><?= h($t) ?></li><?php endforeach; ?></ul>
            <div class="ew-week__del"><?= $ewIc('flag') ?><span><small>Deliverable</small><?= h($deliv) ?></span></div>
          </div>
        </article>
<?php endforeach; ?>
        <p class="ew-note reveal"><b>Important:</b> The eight-week timeline depends on agreed scope, data readiness, access to existing systems and timely participation from the client's team.</p>
      </div>
    </div>
  </div>
</section>

<!-- 05 · Connected operations: six departments wired into one business system -->
<section class="ew-conn" id="connected">
  <div class="ew-conn__stage">
    <div class="wrap">
      <div class="ew-head">
        <div>
          <span class="pill ew-pill t-lilac reveal"><span class="pill__dot" aria-hidden="true"></span>From Disconnected Departments to One Business Ecosystem</span>
          <h2 class="h2">Every Department. Every Process. Connected.</h2>
        </div>
        <div class="ew-head__txt reveal" style="--d:.1s">
          <p class="lede">Your business should not operate as separate departments working with separate information.</p>
          <p class="lede lede--strong">The implementation program helps connect the key functions of your business through structured workflows, centralized information and role-based systems.</p>
        </div>
      </div>
      <div class="ew-bus">
<?php foreach (array_chunk($ewDepts, 3, true) as $row => $depts): ?>
<?php if ($row === 1): ?>
        <div class="ew-bus__line reveal" aria-hidden="true"><span><?= $ewIc('layers') ?>One connected business system</span><i></i></div>
<?php endif; ?>
        <div class="ew-bus__row ew-bus__row--<?= $row ? 'b' : 'a' ?>">
<?php foreach ($depts as $i => [$icon, $tint, $title, $items]): ?>
          <article class="ew-dept t-<?= $tint ?> reveal" style="--pt:<?= $ewTint[$tint] ?>;--d:<?= ($i % 3) * .07 ?>s">
            <div class="ew-dept__hd"><i><?= $ewIc($icon) ?></i><span><small><?= $ewN($i) ?></small><h3><?= h($title) ?></h3></span></div>
            <ul role="list"><?php foreach (explode(' · ', $items) as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ul>
          </article>
<?php endforeach; ?>
        </div>
<?php endforeach; ?>
      </div>
      <div class="ew-supp reveal">
        <span class="ew-kick">Supporting business operations</span>
        <p>Depending on the agreed scope, systems may also connect procurement, inventory, materials, vendors, contractors, HR and other operational functions.</p>
        <ul role="list"><?php foreach ($ewSupport as $s): ?><li><?= h($s) ?></li><?php endforeach; ?></ul>
      </div>
      <div class="ew-center reveal"><a class="h10-btn h10-btn--dark" href="/book" data-book><span>Build Your Connected Business System</span><?= $ewArrow ?></a></div>
    </div>
  </div>
</section>

<!-- 06 · What we implement: seven modules as the home page's 3D cards -->
<section class="ew-mods" id="implement">
  <div class="wrap">
    <div class="ew-head ew-head--center">
      <span class="pill ew-pill t-peach reveal"><span class="pill__dot" aria-hidden="true"></span>Business-Specific Technology. Engineered for Your Operations.</span>
      <h2 class="h2">Not Every Business Needs the Same Software. <span class="grn">Every Business Needs the Right System.</span></h2>
      <p class="lede reveal" style="--d:.1s">We don't force businesses into a predefined software package. We understand your requirements and engineer the appropriate combination of applications, integrations and workflows.</p>
    </div>
    <ul class="ew-mod-grid" role="list">
<?php foreach ($ewMods as $i => [$icon, $tint, $title, $text]): ?>
      <li class="ew-mod t-<?= $tint ?> reveal" style="--pt:<?= $ewTint[$tint] ?>;--d:<?= ($i % 4) * .06 ?>s" data-ew-tilt>
        <span class="ew-mod__ic" aria-hidden="true"><?= $ewIc($icon) ?></span>
        <span class="ew-mod__n"><?= $ewN($i) ?></span>
        <h3><?= h($title) ?></h3>
        <p><?= h($text) ?></p>
      </li>
<?php endforeach; ?>
      <li class="ew-mod ew-mod--cta reveal" style="--d:.18s">
        <span class="ew-kick">Not sure what you need?</span>
        <h3>We'll map the right combination on a strategy call.</h3>
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Book a Strategy Call</span><?= $ewArrow ?></a>
      </li>
    </ul>
  </div>
</section>

<!-- 07 · Who it's for: six industries beside a readiness check that scores itself -->
<section class="ew-who" id="who">
  <div class="wrap">
    <div class="ew-head">
      <div>
        <span class="pill ew-pill t-aqua reveal"><span class="pill__dot" aria-hidden="true"></span>Built for Businesses Ready to Structure Their Operations</span>
        <h2 class="h2">Is Your Business Ready to Move Beyond Manual Operations?</h2>
      </div>
      <p class="lede ew-head__txt reveal" style="--d:.1s">This program is designed for growing businesses that want to improve how their teams, departments, systems and workflows operate together.</p>
    </div>
    <div class="ew-who__grid">
      <ul class="ew-inds" role="list">
<?php foreach ($ewWho as $i => [$icon, $tint, $title, $text]): ?>
        <li class="ew-ind t-<?= $tint ?> reveal" style="--pt:<?= $ewTint[$tint] ?>;--d:<?= ($i % 2) * .06 ?>s"><i><?= $ewIc($icon) ?></i><div><h3><?= h($title) ?></h3><p><?= h($text) ?></p></div></li>
<?php endforeach; ?>
      </ul>
      <form class="ew-ready reveal" data-ew-ready onsubmit="return false">
        <span class="ew-kick">This program may be right for you if:</span>
        <fieldset>
          <legend class="sr-only">Tick everything that sounds like your business</legend>
<?php foreach ($ewFit as $i => $f): ?>
          <label class="ew-ready__it"><input type="checkbox" name="fit" value="<?= $i ?>"><span class="ew-ready__box" aria-hidden="true"><?= $ewIc('check') ?></span><span><?= h($f) ?></span></label>
<?php endforeach; ?>
        </fieldset>
        <div class="ew-ready__meter" aria-live="polite"><span class="ew-ready__bar"><i data-ew-meter></i></span><b data-ew-score>Tick what sounds like your business</b></div>
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span data-ew-cta>Check If Your Business Is Ready</span><?= $ewArrow ?></a>
      </form>
    </div>
  </div>
</section>

<!-- 08 · Why Drawlead: a sticky statement beside six reasons -->
<section class="ew-why" id="why">
  <div class="wrap ew-why__grid">
    <div class="ew-why__stick">
      <span class="pill ew-pill t-mint reveal"><span class="pill__dot" aria-hidden="true"></span>Your Technology Implementation Partner</span>
      <h2 class="h2">We Work With Your Team. We Engineer Around Your Business.</h2>
      <blockquote class="ew-why__quote reveal" style="--d:.1s"><p>Implementing software is not the same as implementing a business system.</p></blockquote>
      <p class="lede reveal" style="--d:.14s">Technology must fit the way your people work, your departments operate and your business processes function.</p>
    </div>
    <ol class="ew-why__list" role="list">
<?php foreach ($ewWhy as $i => [$icon, $title, $text]): ?>
      <li class="reveal"><span class="ew-why__n"><?= $ewN($i) ?></span><i><?= $ewIc($icon) ?></i><div><h3><?= h($title) ?></h3><p><?= h($text) ?></p></div></li>
<?php endforeach; ?>
    </ol>
  </div>
</section>

<!-- 09 · Questions: an accordion beside a "talk to us" card -->
<section class="ew-faq" id="faq">
  <div class="wrap ew-faq__grid">
    <aside class="ew-faq__side">
      <span class="pill ew-pill t-lilac reveal"><span class="pill__dot" aria-hidden="true"></span>Frequently Asked Questions</span>
      <h2 class="h2">Questions Before You Start?</h2>
      <div class="ew-ask reveal">
        <span class="ew-ask__ic" aria-hidden="true"><?= $ewIc('chat') ?></span>
        <h3>Still have a question?</h3>
        <p>Talk it through on a business strategy call. We'll look at your operations and tell you honestly whether the program fits.</p>
        <a class="h10-btn h10-btn--dark" href="/book" data-book><span>Book a Strategy Call</span><?= $ewArrow ?></a>
      </div>
    </aside>
    <div class="ew-qa">
<?php foreach ($ewFaq as $i => [$q, $a]): ?>
      <details class="ew-qa__it reveal" name="ew-faq"<?= $i === 0 ? ' open' : '' ?>>
        <summary><span class="ew-qa__n"><?= $ewN($i) ?></span><span class="ew-qa__q"><?= h($q) ?></span><i aria-hidden="true"><?= $ewIc('plus') ?></i></summary>
        <p><?= h($a) ?></p>
      </details>
<?php endforeach; ?>
    </div>
  </div>
</section>

<!-- 10 · Final CTA: the same light full-width close as the home page -->
<section class="final final--card" id="contact">
  <div class="wrap">
    <div class="final__card">
      <div class="final__in">
        <span class="pill pill--mint reveal"><span class="pill__dot" aria-hidden="true"></span>Your Business Is Ready for a Better Way of Working</span>
        <h2 class="h1x reveal" style="--d:.06s">Stop Managing Disconnected Operations. <span class="grn">Start Building One Connected Business.</span></h2>
        <p class="final__line reveal" style="--d:.1s">You don't need another collection of software tools. You need systems, workflows and technology that work together.</p>
        <p class="lede lede--light reveal" style="--d:.14s">Let's understand your business, identify operational gaps and build a structured implementation roadmap.</p>
        <div class="final__ctas reveal" style="--d:.18s"><a class="h10-btn h10-btn--green" href="/book" data-book><span>Book My Business Strategy Call</span><?= $ewArrow ?></a><a class="h10-btn h10-btn--ghost" href="/book" data-book><span>Start My 8-Week Transformation</span><?= $ewArrow ?></a></div>
        <p class="ew-sign reveal" style="--d:.22s">Eight weeks to engineer, implement and connect the business systems your organization needs to operate more effectively.</p>
        <p class="ew-sign ew-sign--b">Drawlead — Business Systems &amp; Technology.</p>
      </div>
    </div>
  </div>
</section>
</main>

<!-- a call bar that follows you down the page, hidden over the hero and the close -->
<div class="ew-bar" data-ew-bar role="complementary" aria-label="Book a strategy call">
  <span class="ew-bar__t"><i><?= $ewIc('calendar') ?></i><span><b>8-Week Implementation Program</b><small>Start with a business strategy call</small></span></span>
  <a class="ew-bar__btn" href="/book" data-book><span>Book My Call</span><?= $ewIc('arrow') ?></a>
</div>

<footer class="foot">
  <?php $signClass = 'wrap'; include __DIR__ . '/partials/footer-signoff.php'; ?>
  <div class="wrap foot__in">
    <a href="#ew-top" aria-label="Drawlead – back to top"><img src="/assets/home10/logos/drawlead-white.webp" alt="Drawlead" width="153" height="30" loading="lazy"></a>
    <p>Business Systems. Digital Commerce. Intelligent Growth.</p>
    <?php if ($footLinks = footer_menu_links($pdo, 'links')): ?><nav aria-label="Footer"><?= $footLinks ?></nav><?php endif; ?>
  </div>
  <div class="wrap foot__base">
    <span>official@drawlead.co.in &nbsp;·&nbsp; www.drawlead.co.in &nbsp;·&nbsp; Chennai, Tamil Nadu, IN</span>
    <span>© <?= date('Y') ?> Drawlead. All rights reserved.</span>
    <?php if ($footLegal = footer_menu_links($pdo, 'legal')): ?><nav class="foot__legal" aria-label="Legal"><?= $footLegal ?></nav><?php endif; ?>
  </div>
</footer>
</div>

<script src="<?= asset_url('/assets/home10.js') ?>" defer></script>
<script src="<?= asset_url('/assets/ewk.js') ?>" defer></script>
