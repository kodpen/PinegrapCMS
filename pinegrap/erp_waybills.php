<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - delivery notes: the register.
 *
 * Every note the store has written, with where it stands - invoiced, waiting
 * to be invoiced, cancelled - and the way in to writing one, by hand or for a
 * shipped order.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_waybill_list.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_waybills');

$filter_names = pg_erp_waybill_list_filters();
$filter = pg_erp_waybill_list_filter($_GET['filter'] ?? '');

// Orders with an address that carries no note yet, for the picker in the
// toolbar.
$open_orders_limit = 300;
$open_orders = erp_waybill_open_orders($open_orders_limit);

$output_order_options = '<option value="">' . lang('Delivery note for an order') . '</option>';
foreach ($open_orders['orders'] as $order) {
    $output_order_options .= '<option value="' . (int) $order['id'] . '">' . h(erp_waybill_open_order_label($order)) . '</option>';
}

if ($open_orders['cut']) {
    $output_order_options .= '<option value="" disabled>' . h(lang(array('string' => 'Only the newest {var:1} orders are listed; for an older one, open the order and use Issue the Delivery Note.', 'vars' => $open_orders_limit))) . '</option>';
}

// The list table driver prints the first rows; the next ones come from its
// list_table_rows action (includes/panel/lists.php) as the list scrolls.
$list_source = pg_erp_waybill_list_source($user, array('filter' => $filter));
$list_page = ($list_source === null) ? false : pg_list_table_page($list_source, array(), null);

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

$sort_columns = pg_list_table_sort_columns($list_source['columns']);

// The list named to the assistant, with its status.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_assistant_panel_view(lang('Delivery Notes'), array(lang('Status') => (string) ($filter_names[$filter] ?? '')));

echo
pg_page_shell([
        'title' => lang('Delivery Notes'),
        'extra classes' => 'erp erp_waybills pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Delivery Notes'),
        'heading_description' => lang('Delivery notes and the invoices they turn into.'),
        'cancel' => false,
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                <a class="pg-button pg-button-fill" href="add_erp_waybill.php"><i class="bi bi-plus-lg"></i>' . lang('New Delivery Note') . '</a>
                <form action="add_erp_waybill.php" method="get" class="d-flex align-items-center gap-1">
                    <select name="order_id" class="form-control form-control-sm" aria-label="' . lang('Order') . '" style="max-width:20rem">' . $output_order_options . '</select>
                    <button type="submit" class="btn btn-sm btn-outline theme-secondary text-nowrap"><i class="bi bi-cart me-1"></i>' . lang('Open it') . '</button>
                </form>
                <div class="pg-toolbar-grow"></div>
                ' . pg_list_table_search_box('erp_waybills') . '
                ' . pg_list_sort_menu('erp_waybills.php', $sort_columns, $list_source['levels'], pg_erp_waybill_list_default_sort(), ($filter !== '') ? array('filter' => $filter) : array()) . '
                ' . pg_filter_select('filter', array('' => lang('All')) + $filter_names, $filter, array('label' => lang('Status'), 'icon' => 'funnel', 'action' => 'erp_waybills.php')) . '
            </nav>
            <div class="card my-7">
                ' . pg_list_table_html($list_source, $list_page, lang('Delivery Notes')) . '
            </div>
        </div>
    </div>
</main>
' . erp_drawer_markup('waybill') . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
