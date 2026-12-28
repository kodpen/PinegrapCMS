<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - raise an invoice from an order, or type one in.
 *
 * The invoice takes its figures from the order rather than recomputing them.
 * If the two do not come to the same money, nothing is written and no document
 * number is taken: a number spent on a refused document is a hole in the
 * series that cannot be explained afterwards.
 *
 * A store order is billed in the currency it was charged in, at its own
 * rate. An invoice typed by hand - a sale outside the shop, a supplier's
 * bill - is add_erp_manual_invoice.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
// The read-only accountant is told on arrival, not after filling the form in.
if (!validate_erp_access($user)
    || (defined('USER_ERP_READONLY') && USER_ERP_READONLY && !validate_erp_access($user, 'write'))) {
    exit();
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/invoice_order_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_openings.php');
include_once('liveform.class.php');
$liveform = new liveform('add_erp_invoice');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_invoices.php';

// If the form has not been submitted yet, then show it.
if (!$_POST) {

    // The orders still to be invoiced (erp_order_to_invoice_sql()) that belong
    // to somebody: complete, with no invoice yet, and not kept out - placed
    // before the day the books start, or invoiced outside Pinegrap. The Summary
    // says how many are kept out and leads to them.
    // A bank transfer order may be complete without being paid; the picker
    // says so on the option rather than hiding the order, because an invoice
    // is sometimes what the customer needs before they pay.
    $where = erp_order_to_invoice_sql('waiting') . ' AND ' . erp_order_has_buyer_sql();
    $limit = 500;

    $open_orders = (array) db_items("SELECT orders.id, orders.order_number, orders.total, orders.order_date,
            orders.billing_first_name, orders.billing_last_name, orders.billing_country, orders.billing_company, orders.billing_email_address,
            orders.status, orders.payment_method, orders.transaction_id, orders.paid_at, orders.type,
            orders.erp_account_id, orders.contact_id,
            " . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . ",
            " . (pg_order_charged_ready() ? 'orders.charged_currency, orders.charged_rate,' : '') . "
            contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, contacts.business_country AS contact_country,
            COALESCE(contacts.company, '') AS contact_company,
            COALESCE(erp_accounts.title, '') AS account_title
        FROM orders
        LEFT JOIN contacts ON contacts.id = orders.contact_id
        LEFT JOIN erp_accounts ON erp_accounts.id = orders.erp_account_id
        WHERE " . $where . "
        ORDER BY orders.order_date DESC
        LIMIT " . $limit);

    // A full list may leave older orders out, and the Summary counts every
    // order waiting, so the counts are read over all of them; awaiting
    // payment is pg_order_awaiting_payment() for a billable order.
    $all_counts = null;
    $unknown_transfer = pg_transfer_payment_unknown_sql();
    if (count($open_orders) >= $limit) {
        $all_counts = db_item("SELECT COUNT(*) AS orders,
                SUM(CASE WHEN (((orders.payment_method = 'Offline Payment') OR " . pg_order_payment_may_pend_sql('orders') . " OR " . pg_order_card_uncharged_sql() . ")
                    AND COALESCE(orders.paid_at, 0) = 0 AND orders.total > 0" . (($unknown_transfer !== '') ? ' AND NOT ' . $unknown_transfer : '') . ")" . (pg_order_gift_card_short_ready() ? ' OR ' . pg_order_gift_card_short_waits_sql('orders') : '') . " THEN 1 ELSE 0 END) AS awaiting
            FROM orders
            LEFT JOIN contacts ON contacts.id = orders.contact_id
            WHERE " . $where);
    }

    // An empty first choice: the list opened on the newest order, and one
    // click on Create the Invoice numbered an invoice for it.
    $order_options = array(lang('Choose an order') => '');
    $openings = erp_openings_dates();

    foreach ($open_orders as $order) {
        $name = erp_order_picker_label($order);
        if ((string) $order['type'] === 'local') {
            $name .= ' (' . lang('local sale') . ')';
        }

        // liveform prints option labels as-is and the billing name was typed by the customer.
        $label = h($name . ' - ' . erp_order_amount_out((int) $order['total'], $order));

        if (pg_order_awaiting_payment($order)) {
            $label .= h(' — ' . lang('awaiting payment'));
        }

        if (erp_opening_covers_order($order, $openings) !== '') {
            $label .= h(' — ' . lang('older than the opening balance'));
        }

        $order_options[$label] = (string) (int) $order['id'];
    }

    $order_counts = pg_invoice_order_form_counts($open_orders, $limit, is_array($all_counts) ? $all_counts : null);

    // Why some orders without an invoice are not offered here.
    $kept_out = erp_order_to_invoice_counts();
    $order_counts['before'] = $kept_out['before'];
    $order_counts['outside'] = $kept_out['outside'];
    $order_counts['books_start'] = erp_books_start_date();
    $order_counts['can_mark'] = erp_invoiced_outside_ready();

    if (empty($open_orders)) {
        $order_options = array(lang('There are no orders waiting to be invoiced.') => '');
    }

    echo
    pg_page_shell([
        'title' => lang('Invoice an Order'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('Invoice an Order'),
        'heading_description' => lang('Raise a sales invoice from a completed order that has not been invoiced yet.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_invoices.php'),
        'breadcrumb' => array(
            array('label' => lang('Invoices'), 'url' => $list_url),
            array('label' => lang('Invoice an Order')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '

            <form name="form" action="add_erp_invoice.php" method="post">
                ' . get_token_field() . '
                ' . pg_invoice_order_form_layout(
                    pg_invoice_order_form_card($liveform->output_field(array(
                        'type' => 'select', 'id' => 'order_id', 'name' => 'order_id',
                        'class' => 'form-control', 'data-pg-combobox' => '', 'options' => $order_options)))
                    . pg_invoice_order_form_status($order_counts, OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_manual_invoice.php'),
                    !empty($open_orders)) . '
            </form>
        </div>
    </div>
</main>' .
    get_date_picker_format() . pg_fields_script() .
    output_footer();

    $liveform->remove_form();

// Otherwise the form has been submitted so process it.
} else {

    validate_token_field();

    // Every field of the form is one value. One posted as an array counts as
    // not given: (int) read an array order as order 1 and invoiced that one.
    pg_request_single_values(array('order_id', 'from_order_screen'));

    $liveform->add_fields_to_session();

    $order_id = (int) $liveform->get_field_value('order_id');

    if ($order_id <= 0) {
        $liveform->mark_error('order_id', lang(array('string' => '{var:1} is required', 'vars' => lang('Order'))));
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_invoice.php');
    }

    $result = erp_invoice_from_order($order_id, array('created_by' => (int) $user['id']));

    if (!$result['success']) {
        // Asked from the order's own screen, the refusal is shown there.
        if ((string) ($_POST['from_order_screen'] ?? '') === '1') {
            $liveform->remove_form();
            $liveform_order = new liveform('view_order');
            $liveform_order->mark_error('_error', h($result['error']));
            go(PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id);
        }

        $liveform->mark_error('_error', h($result['error']));
        go(PATH . SOFTWARE_DIRECTORY . '/add_erp_invoice.php');
    }

    log_activity(lang(array('string' => 'erp invoice ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    // The notice belongs to the screen the user lands on, which is the document
    // itself rather than the register.
    $liveform->remove_form();
    $liveform_document = new liveform('edit_erp_invoice');
    $liveform_document->add_notice(lang(array('string' => 'Invoice {var:1} created.', 'vars' => h($result['full_number']))));

    // The invoice was raised from an order whose money has not arrived; its
    // payment date stays empty until the payment is recorded, and the
    // operator should hear that now rather than find it on the document.
    // The whole row: the notice reads the transaction id and erp_on_account,
    // a column of a later version.
    $order = (array) db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
    $created_notice = pg_invoice_order_form_created_notice($order);

    if ($created_notice !== '') {
        $liveform_document->add_notice(h($created_notice));
    }

    // Sold before the customer's opening balance was struck: the sale is
    // counted twice when that balance already holds it.
    $order_account_id = (int) ($order['erp_account_id'] ?? 0);
    $order_contact_id = (int) ($order['contact_id'] ?? 0);
    $opened = (($order_account_id > 0) || ($order_contact_id > 0))
        ? erp_opening_covers_order($order, erp_openings_dates($order_account_id, $order_contact_id))
        : '';

    if ($opened !== '') {
        $liveform_document->add_warning(h(lang(array(
            'string' => 'This order is older than the account\'s opening balance of {var:1}. If that balance already holds what was owed for it, the sale is now counted twice: cancel this invoice.',
            'vars' => prepare_form_data_for_output($opened, 'date', false),
        ))));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/edit_erp_invoice.php?id=' . (int) $result['invoice_id']);
}
