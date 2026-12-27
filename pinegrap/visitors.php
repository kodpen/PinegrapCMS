<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Visitors overview: one screen with a period bar and the sections
 * (alerts, traffic, conversions, sources, content, site search, Google
 * search, pages joined with Google, speed, AI visibility, places and
 * devices). The period comes from the query string only
 * (includes/fn/visitor_periods.php); each section is a file under
 * includes/visitors/ taken in by pg_visitors_render_sections()
 * (includes/visitors/shell.php). The Visitors menu entry opens it.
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

$sections = pg_visitors_render_sections($period, $user, pg_visitors_later($period, $_GET));

if ($sections === '') {
    $sections = '<p class="pg-visitors-coming">' . h(lang('The overview\'s sections are on their way; until then the saved reports and the screens in the Visitors menu show the figures.')) . '</p>';
}

$base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;

// The report named to the assistant: the overview and its period.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Visitors'), array(
    lang('Period') => $period['label'] . ' (' . pg_assistant_panel_view_dates($period['from'], $period['to']) . ')',
));

echo pg_page_shell(array(
    'title'               => lang('Visitors'),
    'extra classes'       => 'page',
    'icon'                => 'statistics',
    'heading'             => lang('Visitors'),
    'heading_description' => lang('How the site is doing: visits, where they come from, what they read and what they did, against the period before.'),
    'head'                => '<link rel="stylesheet" href="' . h(pg_visitors_style_url()) . '">',
)) . '
<main id="content" class="container-fluid pg-visitors">
    ' . pg_screen_toolbar(array(
        'secondary' => array(
            array('label' => lang('Saved reports'), 'url' => $base . '/view_visitor_reports.php', 'icon' => 'bi-clipboard2-data'),
        ),
        'grow'      => pg_visitors_period_text($period),
        'search'    => pg_visitors_period_bar($period),
    ), array('class' => 'my-5', 'label' => lang('Period'))) . '
    ' . $sections . '
</main>
' . pg_fields_script() . '
' . (((strpos($sections, 'data-pg-chart') !== false) || (strpos($sections, 'data-pg-visitors-later') !== false)) ? '<script src="' . h($base . '/assets/lib/chartjs/chart.umd.min.js') . '" defer></script>' : '') . '
' . pg_js_bundle_tags('assets/js/pg_visitors.min.js') . '
' . output_footer();
