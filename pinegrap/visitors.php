<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Visitors screen: six tabs with an address each (?tab=…), one period
 * field, and in each tab its own sections alone. The Overview is drawn by
 * includes/visitors/overview.php; the sections of the other tabs are files
 * under includes/visitors/ taken in by pg_visitors_render_sections()
 * (includes/visitors/shell.php). Which section is in which tab, and the
 * period, which comes from the query string only, are in
 * includes/fn/visitor_periods.php. The Visitors menu entry opens it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

define('PG_VISITORS_SCREEN', true);

require_once(PG_FUNCTIONS_DIR . '/includes/visitors/shell.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/frame.php');

// A part the page asks for after it is open is read as JSON, so its refusals
// are JSON as well: validate_user() would answer with the sign-in page and
// validate_visitors_access() with an error page.
$later_part = isset($_GET['later']) ? $_GET['later'] : null;

if (($later_part !== null) && (!defined('USER_LOGGED_IN') || !USER_LOGGED_IN)) {
    pg_visitors_later_refuse(lang('Your session has expired. Reload the page and sign in again.'), 401);
}

$user = validate_user();

if (($later_part !== null) && !pg_visitors_later_may($user)) {
    pg_visitors_later_refuse(lang('Access denied.'), 403);
}

validate_visitors_access($user);

// The calendar fields send the site's date order; the period reads Y-m-d.
$request = $_GET;

foreach (array('from', 'to') as $name) {
    if (isset($request[$name]) && is_string($request[$name]) && ($request[$name] !== '')) {
        $request[$name] = prepare_form_data_for_input(trim($request[$name]), 'date');
    }
}

$period = pg_visitor_period($request);

if ($later_part !== null) {
    pg_visitors_later_reply($later_part, $period, $user);
}

if (($_GET['content_export'] ?? '') === '1') {
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/content.php');
    pg_visitors_content_export($period, $user);
}

$tabs = pg_visitors_open_tabs();
$tab = pg_visitors_tab_asked($_GET, $tabs);

// A record's own view stands in the place of the tabs.
require_once(PG_FUNCTIONS_DIR . '/includes/visitors/record.php');
$record = pg_visitors_record_asked($_GET);

if ($record) {
    $record = pg_visitors_record($period, $user, $record);
    $sections = $record['body'];
} elseif ($tab === 'overview') {
    require_once(PG_FUNCTIONS_DIR . '/includes/visitors/overview.php');
    $sections = pg_visitors_overview($period, $user);
} else {
    $sections = pg_visitors_render_sections($tabs[$tab]['sections'], $period, $user, pg_visitors_later($period, $_GET, null, $tab, $tabs[$tab]['sections']));
}

$base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;

// The report named to the assistant: the overview and its period.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Visitors'), array(
    lang('Tab') => $tabs[$tab]['label'],
) + (($record && ($record['name'] !== '')) ? array(lang('Record') => $record['name']) : array()) + array(
    lang('Period') => $period['label'] . ' (' . pg_assistant_panel_view_dates($period['from'], $period['to']) . ')',
));

$head = $record ? $record['head'] : pg_screen_toolbar(array(
        'grow' => '<h2 class="pg-title-screen">' . h(lang('Visitors')) . '</h2>',
        'view' => '<a class="pg-button pg-button-quiet" href="' . h($base . '/view_visitor_reports.php') . '"><i class="bi bi-bookmark" aria-hidden="true"></i>' . h(lang('Saved reports')) . '</a>',
    ), array('class' => 'pg-report-head')) . '
    <div class="pg-report-strip pg-visitors-head">' . pg_visitors_tab_strip($tabs, $tab, $period) . pg_visitors_period_field($period, $tab, $_GET) . '
    </div>';

echo pg_page_shell(array(
    'title'               => lang('Visitors'),
    'extra classes'       => 'page',
    'icon'                => 'statistics',
    'heading'             => lang('Visitors'),
    'heading_description' => lang('How the site is doing: visits, where they come from, what they read and what they did, against the period before.'),
    'head'                => '<link rel="stylesheet" href="' . h(pg_visitors_style_url()) . '">',
)) . '
<main id="content" class="container-fluid pg-visitors" data-pg-visitors-anchors="' . h((string) json_encode(pg_visitors_anchor_map($tabs, $tab, pg_visitor_period_query($period)))) . '">
    ' . $head . '
    ' . $sections . '
</main>
' . pg_fields_script() . '
' . (((strpos($sections, 'data-pg-chart') !== false) || (strpos($sections, 'data-pg-visitors-later') !== false)) ? '<script src="' . h($base . '/assets/lib/chartjs/chart.umd.min.js') . '" defer></script>' : '') . '
' . pg_js_bundle_tags('assets/js/pg_visitors.min.js') . '
' . output_footer();
