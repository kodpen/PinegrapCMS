<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name Pinegrap.
 * The final LiveSite update (2019) has been integrated into Pinegrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_list.php');

// The product choice's search (data-pg-source), here and in the File Manager's
// short link window, answers in JSON to whoever may open this screen.
if (($_GET['request'] ?? '') === 'products') {
    pg_product_choice_answer(defined('USER_ROLE') && pg_short_link_visible(array('role' => USER_ROLE)), 'pg_product_choice_results');
}

$user = validate_user();
validate_area_access($user, 'manager');

include_once('liveform.class.php');

$quick_edit = pg_short_link_quick_edit_columns(pg_short_link_quick_choices(), pg_short_link_redirects_ready(), pg_short_link_name_max(), pg_short_link_url_max(), !pg_shop_off());

// A value changed in place on the list (pg_list_edit_request() in
// includes/fn/output.php), answered in JSON before the screen is drawn.
if (pg_list_edit_requested()) {
    $edit = pg_list_edit_request($quick_edit, function ($user) {
        return ((int) $user['role'] < 3);
    });

    $saved = pg_short_link_quick_update($edit['id'], $edit['field'], $edit['value'], $edit['user'], $quick_edit);

    pg_list_edit_reply($saved, $saved['ok'] ? 200 : 422);
}

$liveform = new liveform('view_short_links');

// pg_list_state() keeps the choice in the session as a code, so it survives
// a language change, and falls back to the default for anything else.
$sort_columns = pg_short_link_list_sort_columns();
$sort_default = pg_short_link_list_sort_default();

$list_state = pg_list_state('view_short_links', $sort_columns, $sort_default);
$sort_levels = $list_state['sorts'];

// The named links as a CSV file (from,to,code,note,mode,expiry), the form
// import_short_links.php reads back. Links in the Recycle Bin are left out:
// they are restored or deleted for good in the File Manager. A one-time link
// has no name to list (its address is a token kept only as a hash);
// pg_short_link_csv() leaves out an expired timed link and writes an open one
// with its expiry.
if (($_GET['export'] ?? '') === 'csv') {
    $export_links = pg_short_link_csv_links(ltrim(pg_short_link_live_filter()));

    pg_list_excel_capture(array('code' => 'number'), lang('Short Links'));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="short-links-' . date('Y-m-d') . '.csv"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, private');

    echo pg_short_link_csv($export_links, PATH);
    exit();
}

// The list table driver prints the first rows; the next ones, a search and a
// sort come from its list_table_rows action (includes/panel/lists.php), which
// reads the links through the same source.
$list_source = pg_short_link_list_source($user, array(), $quick_edit);
$list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

print
pg_page_shell(
    array(
        'title'=> lang('Short Links'),
        'extra classes'=>'page pg-measure-list',
        'icon'=>'page', 
        'heading'=>lang('Short Links'),
        'heading_description' => lang('Short addresses for pages, product groups, products, files and URLs.'),
        
    )
) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . pg_screen_toolbar(array(
                'primary'   => array('label' => lang('Create'), 'url' => 'add_short_link.php', 'icon' => 'bi-plus-circle'),
                'secondary' => array(
                    (pg_short_link_redirects_ready() ? array('label' => lang('Import'), 'url' => 'import_short_links.php', 'icon' => 'bi-upload') : ''),
                    array('label' => lang('Export'), 'url' => 'view_short_links.php?export=csv', 'icon' => 'bi-download'),
                    pg_list_excel_action('view_short_links.php?export=csv'),
                ),
                'search'    => array(pg_list_table_search_box('view_short_links'), pg_list_sort_menu('view_short_links.php', $sort_columns, $sort_levels, $sort_default)),
                'view'      => (pg_not_found_log_ready() ? '<div class="btn-group btn-group-sm" role="group" aria-label="' . h(lang('View')) . '">
                    <a class="btn btn-text theme-secondary active" href="view_short_links.php" aria-current="page">' . h(lang('Short Links')) . '</a>
                    <a class="btn btn-text theme-secondary" href="view_not_found_log.php">' . h(lang('404 Log')) . '</a>
                </div>' : ''),
            )) . '
            ' . pg_list_table_html($list_source, $list_page, lang('Short Links')) . '
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . '
' . pg_fields_script() . '
' .
output_footer();

$liveform->remove_form();