<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the list of makes: goods used, and the goods that came out of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
if (!validate_erp_access($user)) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_make_list.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_makes');

$stock_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_stock.php';

if (!erp_make_ready()) {
    output_error(lang('Makes are not ready yet: run the software update first.') . ' <a href="erp_stock.php">' . lang('Stock and cost') . '</a>');
}

$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$filter_names = pg_erp_make_list_states();
$filter = pg_erp_make_list_filter($_GET['filter'] ?? '');

// The list table driver prints the first rows; the next ones come from its
// list_table_rows action (includes/panel/lists.php) as the list scrolls.
$list_source = pg_erp_make_list_source($user, array('filter' => $filter));
$list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

$sort_columns = pg_list_table_sort_columns($list_source['columns']);

// The list named to the assistant, with its status.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Make entries'), array(lang('Status') => (string) ($filter_names[$filter] ?? '')));

echo
pg_page_shell([
        'title' => lang('Make entries'),
        'extra classes' => 'erp erp_stock pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Make entries'),
        'heading_description' => lang('Goods that were used and the goods made from them: the cost of what went in passes to what came out.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_stock.php'),
        'breadcrumb' => array(
            array('label' => lang('Stock and cost'), 'url' => $stock_url),
            array('label' => lang('Make entries')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (!$readonly ? '<a class="pg-button pg-button-fill" href="add_erp_make.php"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . lang('New make') . '</a>' : '') . '
                <div class="pg-toolbar-grow"></div>
                ' . pg_list_table_search_box('erp_makes') . '
                ' . pg_list_sort_menu('erp_makes.php', $sort_columns, $list_source['levels'], pg_erp_make_list_default_sort(), ($filter !== '') ? array('filter' => $filter) : array()) . '
                ' . pg_filter_select('filter', array('' => lang('All')) + $filter_names, $filter, array('label' => lang('Status'), 'icon' => 'funnel', 'action' => 'erp_makes.php')) . '
            </nav>
            <div class="card my-7">
                ' . pg_list_table_html($list_source, $list_page, lang('Make entries')) . '
            </div>
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
