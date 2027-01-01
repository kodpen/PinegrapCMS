<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the orders without an invoice here: the ones still to be invoiced,
 * and the ones kept out because they were placed before the day the books
 * start or were invoiced outside Pinegrap.
 *
 * Several orders are marked "Invoiced outside Pinegrap" at once here, and the
 * mark is taken back the same way. Several orders of one account get one
 * invoice here (includes/fn/erp_orders_one_invoice.php); one order is
 * invoiced from its own screen or from Invoice an Order (add_erp_invoice.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_order_invoice_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_orders_one_invoice.php');
include_once('liveform.class.php');
$liveform = new liveform('erp_orders_to_invoice');
$self_url = PATH . SOFTWARE_DIRECTORY . '/erp_orders_to_invoice.php';

if ($_POST) {

    // Marking and invoicing write; the read-only accountant only reads the list.
    if (!validate_erp_access($user, 'write')) {
        exit();
    }

    validate_token_field();
    pg_request_single_values(array('erp_action', 'selection', 'list_params', 'show', 'orders'));

    $back_url = $self_url . '?show=' . pg_erp_order_invoice_list_group($_POST['show'] ?? '');
    $action = (string) ($_POST['erp_action'] ?? '');

    // One invoice for the orders the window showed. The writer reads them
    // again and names each one that can no longer stand on it.
    if ($action === 'one_invoice') {
        $order_ids = pg_erp_one_invoice_posted_ids($_POST['orders'] ?? null);

        if ($order_ids === null) {
            $liveform->add_error(h(lang('The selected orders could not be read.') . ' ' . lang('No invoice was written.')));
            go($back_url);
        }

        // A closed window does not end the run half way through its messages.
        pg_ignore_user_abort(true);
        $result = erp_invoice_from_orders($order_ids, array('created_by' => (int) ($user['id'] ?? 0)));

        if ($result['success']) {
            log_activity(lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => array($result['full_number']))), $_SESSION['sessionusername']);
        }

        foreach (pg_erp_one_invoice_result($result) as $said) {
            $liveform->{'add_' . $said['type']}($said['html']);
        }

        go($back_url);
    }

    if (!in_array($action, array('outside', 'outside_undo', 'one_invoice_review'), true)) {
        go($back_url);
    }

    $order_ids = pg_erp_order_invoice_list_selected_ids($user, $_POST['selection'] ?? '', $_POST['list_params'] ?? '');

    if ($order_ids === false) {
        output_error(lang('Query failed.'));
    }

    // The body of the window, asked with the selection. Nothing is written.
    if ($action === 'one_invoice_review') {
        echo pg_erp_one_invoice_dialog_body(
            pg_erp_one_invoice_review($order_ids),
            date('Y-m-d'),
            defined('ERP_DEFAULT_SERIES') ? trim((string) ERP_DEFAULT_SERIES) : 'PGF'
        );
        exit();
    }

    if ($order_ids === null) {
        $liveform->add_error(h(lang(array('string' => 'Too many orders are selected. Select at most {var:1} at a time.', 'vars' => array(pg_format_number(10000, 0))))));
        go($back_url);
    }

    // Rows picked that the list no longer holds are counted aloud.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    $gone_text = pg_bulk_result_gone_text($_POST['selection'] ?? '', $order_ids);

    if ($gone_text !== '') {
        $liveform->add_warning(h($gone_text));
    }

    $result = erp_orders_mark_outside($order_ids, $action === 'outside');
    $changed = pg_format_number(count($result['changed']), 0);

    if (!$result['success']) {
        $liveform->add_error(h($result['error']));
    }

    if (!empty($result['changed'])) {
        $liveform->add_notice(h(($action === 'outside')
            ? lang(array('string' => '{var:1} order(s) marked as invoiced outside Pinegrap.', 'vars' => array($changed)))
            : lang(array('string' => 'The mark was taken back from {var:1} order(s).', 'vars' => array($changed)))));
    }

    go($back_url);
}

$list_source = pg_erp_order_invoice_list_source($user, array('show' => $_GET['show'] ?? ''));

if ($list_source === null) {
    exit();
}

$show = $list_source['params_out']['show'];
$list_page = pg_list_table_page($list_source, array());

if ($list_page === false) {
    output_error(lang('Query failed.'));
}

$groups = pg_erp_order_invoice_list_groups();
$counts = erp_order_to_invoice_counts();
$books_start = erp_books_start_date();
$filter_options = array();

foreach ($groups as $group => $label) {
    // A group nothing can be in is not offered, unless it is the one shown.
    if (($group === 'waiting') || ($counts[$group] > 0) || ($group === $show)) {
        $filter_options[$group] = $label . ' (' . pg_format_number($counts[$group], 0) . ')';
    }
}

// What the group shown means, in one line above the list.
$group_line = '';

if ($show === 'before') {
    $group_line = ($books_start !== '')
        ? lang(array('string' => 'Placed before {var:1}, the day the books start. They are not offered in Invoice an Order and are not invoiced on their own; one of them can still be invoiced from its own screen.', 'vars' => array(prepare_form_data_for_output($books_start, 'date', false))))
        : lang('No day is set for the books to start, so no order is kept out by its date.');
} elseif ($show === 'outside') {
    $group_line = lang('Marked by hand: their invoices were written outside Pinegrap. Take the mark back to have an order wait for its invoice again.');
} elseif ($books_start === '') {
    $group_line = lang('If you started accounting here after you had been selling for a while, set the day the books start in Site Settings › Accounting › Web orders: older orders then leave this list.');
}

// The read-only accountant sees the list without the mark's buttons.
$readonly = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
$output_bulk_buttons = '';
$one_invoice = !$readonly && ($show !== 'outside');

if (!$readonly && erp_invoiced_outside_ready()) {
    $output_bulk_buttons = ($show === 'outside')
        ? '<button type="submit" name="erp_action" value="outside_undo" class="pg-button pg-button-quiet" data-confirm-content="' . h(lang('Take the mark back? The selected orders wait for an invoice again.')) . '"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Take the mark back')) . '</button>'
        : '<button type="submit" name="erp_action" value="outside" class="pg-button pg-button-quiet" data-confirm-content="' . h(lang('Mark the selected orders as invoiced outside Pinegrap? No invoice is issued; the mark can be taken back.')) . '"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('Invoiced outside Pinegrap')) . '</button>';
}

if ($one_invoice) {
    $output_bulk_buttons = pg_erp_one_invoice_button() . $output_bulk_buttons;
}

echo
pg_page_shell([
        'title' => lang('Orders without an Invoice'),
        'extra classes' => 'erp erp_invoices pg-measure-list',
        'icon' => 'erp',
        'heading' => lang('Orders without an Invoice'),
        'heading_description' => lang('Completed orders that have no invoice here, and why some of them do not wait for one.'),
        'cancel' => array('enable' => 'true', 'url' => 'add_erp_invoice.php'),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php'),
            array('label' => lang('Invoice an Order'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_invoice.php'),
            array('label' => lang('Orders without an Invoice')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . lang('Button Bar') . '">
                ' . (!$readonly ? '<a class="pg-button pg-button-quiet" href="add_erp_invoice.php"><i class="bi bi-receipt" aria-hidden="true"></i>' . lang('Invoice an Order') . '</a>' : '') . '
                <div class="pg-toolbar-grow"></div>
                ' . pg_list_table_search_box('erp_orders_to_invoice') . '
                ' . pg_list_sort_menu('erp_orders_to_invoice.php', pg_list_table_sort_columns($list_source['columns']), $list_source['levels'], pg_erp_order_invoice_list_default_sort(), array('show' => $show)) . '
                ' . pg_filter_select('show', $filter_options, $show, array('label' => lang('Show'), 'icon' => 'funnel', 'action' => 'erp_orders_to_invoice.php')) . '
            </nav>
            ' . (($group_line !== '') ? '<p class="pg-text-2 mt-5 mb-0">' . h($group_line) . '</p>' : '') . '
            <form name="form" action="erp_orders_to_invoice.php" method="post" class="disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="selection" />
                <input type="hidden" name="show" value="' . h($show) . '" />
                <input type="hidden" name="list_params" value="' . h(encode_json(array('show' => $show))) . '" />
                <div class="my-5">
                    ' . pg_list_table_html($list_source, $list_page, lang('Orders without an Invoice'), $output_bulk_buttons) . '
                </div>
            </form>
            ' . ($one_invoice ? pg_erp_one_invoice_dialog($show) : '') . '
        </div>
    </div>
</main>
<script>
    // The mark is put on what the list has selected; the server reads the
    // selection with the list\'s own query and the user\'s rights.
    (function () {
        var root = document.querySelector(\'.pg-list-table[data-pg-list-table="erp_orders_to_invoice"]\');

        if (root) {
            root.addEventListener(\'pg-list-table:selection\', function (event) {
                document.form.selection.value = JSON.stringify(event.detail.payload);
            });
        }
    }());
</script>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') .
output_footer();

$liveform->remove_form();
