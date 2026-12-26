<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * 404 log: the addresses visitors asked for that no page, file or short link
 * answers (includes/fn/not_found_log.php), most asked first, each with a way
 * to make it a redirect: the short link screen opened with the address as
 * the name and the answer 301 (pg_not_found_log_redirect_url()). A redirect
 * is a short link, so this screen sits beside the short link list and has
 * its gate: managers and up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/not_found_log_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_clear.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/log_notices.php');
$user = validate_user();
validate_area_access($user, 'manager');

include_once('liveform.class.php');
$liveform = new liveform('view_not_found_log');

$ready = pg_not_found_log_ready();

// ---- Filters --------------------------------------------------------------

$filters = pg_not_found_log_list_filters($_GET);
$who_options = pg_not_found_log_list_who();
$who = $filters['who'];
$search = $filters['q'];
$kept = array_filter($filters, 'strlen');
$log_url = pg_not_found_log_list_url($filters);

// ---- Actions ---------------------------------------------------------------

// One address out of the log, or all of them: POST with the token, then back
// to the list, so a stray GET cannot empty it. Emptying the whole log follows
// the rule of the other logs (pg_log_clear_allowed()).
$can_clear = pg_log_clear_allowed(MASS_DELETION, defined('USER_ROLE') ? USER_ROLE : null);

if (isset($_POST['submit_delete']) || isset($_POST['submit_clear'])) {
    validate_token_field();

    if (isset($_POST['submit_clear'])) {
        pg_log_clear_require($can_clear);
    }

    if ($ready && isset($_POST['submit_clear'])) {
        db("DELETE FROM not_found_log");
        log_activity(lang('cleared the 404 log'), $_SESSION['sessionusername']);
        $liveform->add_notice(lang('The 404 log has been cleared.'));
    } elseif ($ready) {
        $delete_id = (isset($_POST['id']) && is_scalar($_POST['id'])) ? (int) $_POST['id'] : 0;
        $delete_path = ($delete_id > 0) ? db_value("SELECT path FROM not_found_log WHERE id = '" . $delete_id . "'") : null;

        if ($delete_path !== null) {
            db("DELETE FROM not_found_log WHERE id = '" . $delete_id . "'");
            log_activity(lang(array('string' => 'address ({var:1}) was removed from the 404 log', 'vars' => array((string) $delete_path))), $_SESSION['sessionusername']);
            $liveform->add_notice(lang('The address has been removed from the 404 log.'));
        }
    }

    go($log_url);
}

// The list named to the assistant; it has no filter.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('404 Log'));

$shell = array(
    'title'               => lang('404 Log'),
    'extra classes'       => 'page pg-measure-list',
    'icon'                => 'page',
    'heading'             => lang('404 Log'),
    'heading_description' => lang('Addresses visitors asked for that no page, file or short link answers, kept for 90 days after they were last asked for. Bots are not counted; search engine crawlers the firewall verified are counted on their own.'),
    'breadcrumb'          => array(
        array('label' => lang('Short Links'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_short_links.php'),
        array('label' => lang('404 Log')),
    ),
);

// The short link list and this one, as one view switcher.
$view_switcher =
    '<div class="btn-group btn-group-sm" role="group" aria-label="' . h(lang('View')) . '">
        <a class="btn btn-text theme-secondary" href="view_short_links.php">' . h(lang('Short Links')) . '</a>
        <a class="btn btn-text theme-secondary active" href="view_not_found_log.php" aria-current="page">' . h(lang('404 Log')) . '</a>
    </div>';

if (!$ready) {
    echo pg_page_shell($shell) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'view' => $view_switcher,
    ), array('class' => 'my-3')) . '
    ' . pg_log_missing_table_notice(lang('The 404 log table does not exist yet. Please run the software upgrade to create it.')) . '
</main>' . output_footer();

    $liveform->remove_form();
    exit();
}

// ---- Sort ------------------------------------------------------------------

$list_sort = pg_not_found_log_list_sort();
$sort_columns = $list_sort['sort_columns'];
$sort_default = $list_sort['sort_default'];
$sort_levels = $list_sort['sort_levels'];

// One row per address, so the counts are sums and the rows are counted.
$summary_result = db_q(
    "SELECT
        COUNT(*) AS addresses,
        COALESCE(SUM(hit_count), 0) AS hits,
        COALESCE(SUM(crawler_hits), 0) AS crawler_hits
    FROM not_found_log
    WHERE " . pg_not_found_log_where(pg_not_found_log_list_asked($filters)));

// The query always answers one row; null means that the database did not
// finish it.
$summary = $summary_result ? mysqli_fetch_assoc($summary_result) : null;

// The list table driver prints the first addresses; the next ones come from
// its list_table_rows action as the list scrolls, sorted by the kept sort.
$list_source = pg_not_found_log_list_source($user, array('filters' => $filters));
$list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);
$unread_notice = pg_log_unread_notice(($summary === null) || ($list_page === false), false);

$figure = function ($key) use ($summary) {
    return ($summary === null) ? '—' : pg_format_number((int) $summary[$key], 0);
};

$output_summary = h(lang(array(
    'string' => '{var:1} address(es), {var:2} request(s), {var:3} of them from search engines.',
    'vars'   => array($figure('addresses'), $figure('hits'), $figure('crawler_hits')),
)));

// ---- Screen ----------------------------------------------------------------

if ($list_page === false) {
    $output_table = pg_log_unread_list();
} elseif ($list_page['rows'] === array()) {
    $output_table = '<div class="card my-7"><p class="fg-secondary m-7">' . h(($search !== '' || $who !== '') ? lang('No address in the log matches.') : lang('No missing addresses were recorded in the last 90 days.')) . '</p></div>';
} else {
    $output_table = pg_list_table_html($list_source, $list_page, lang('404 Log'));
}

echo pg_page_shell($shell) . '
<main id="content" class="container-fluid">
    ' . pg_screen_toolbar(array(
        'grow'     => '<span class="small fg-secondary">' . $output_summary . '</span>',
        'search'   => array(
            '<form method="get" action="view_not_found_log.php" class="pg-toolbar-search disable_shortcut" role="search">
                ' . (($who !== '') ? '<input type="hidden" name="who" value="' . h($who) . '">' : '') . '
                <label class="form-control form-control-sm form-adorn rounded-pill">
                    <span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>
                    <input type="search" class="form-ghost" id="pg_404_search" name="q" value="' . h($search) . '" maxlength="' . (int) PG_NOT_FOUND_LOG_SEARCH_INPUT_MAX . '" placeholder="' . h(lang('Search addresses')) . '" aria-label="' . h(lang('Search')) . '">
                </label>
            </form>',
            pg_filter_select('who', $who_options, $who, array('keep' => array('q'), 'label' => lang('Who asked'), 'icon' => 'person', 'action' => 'view_not_found_log.php')),
            pg_list_sort_menu('view_not_found_log.php', $sort_columns, $sort_levels, $sort_default, $kept),
        ),
        'view'     => $view_switcher,
        'overflow' => pg_log_clear_menu($can_clear ? pg_log_clear_item('view_not_found_log.php', lang('Clear the whole 404 log?') . ' ' . lang('This cannot be undone.')) : ''),
    ), array('class' => 'my-3')) . '
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . $unread_notice . '
            ' . $output_table . '
        </div>
    </div>
    <form id="pg-404-delete-form" method="post" action="' . h($log_url) . '" class="d-none">
        ' . get_token_field() . '
        <input type="hidden" name="id" value="">
        <input type="hidden" name="submit_delete" value="1">
    </form>
    <script>
    // Delete one address: confirmed, then the hidden form outside the list is
    // posted. Delegated from document, since the list table driver draws its
    // rows again on a sort.
    (function () {
        function ask(question, title, done) {
            if (typeof window.pgConfirm !== "function") {
                if (window.confirm(question)) done();
                return;
            }
            window.pgConfirm({ title: title, message: question, confirmText: ' . json_encode(lang('Delete')) . ', cancelText: ' . json_encode(lang('Cancel')) . ', variant: "danger" })
                .then(function (ok) { if (ok) done(); });
        }

        document.addEventListener("click", function (ev) {
            var target = ev.target && ev.target.closest ? ev.target : null;
            if (!target) return;

            var row = target.closest(".pg-404-delete");
            if (row) {
                ev.preventDefault();
                var form = document.getElementById("pg-404-delete-form");
                ask(' . json_encode(lang('Remove this address from the 404 log?')) . ' + " " + (row.getAttribute("data-path") || ""), ' . json_encode(lang('Delete')) . ', function () {
                    form.elements["id"].value = row.getAttribute("data-id") || "";
                    form.submit();
                });
            }
        });
    })();
    </script>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();

$liveform->remove_form();
