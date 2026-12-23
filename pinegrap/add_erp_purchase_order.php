<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - write a purchase order.
 *
 * The invoice editor, on the purchase side: the supplier, the lines and the
 * day the goods are expected. Saving gives the order its number; nothing is
 * posted to the account and no stock moves. The work lives in
 * includes/erp/purchase_orders.php.
 *
 * ?copy=<id> opens the editor filled from another order (supplier, currency,
 * notes and lines), dated today; it is a new open order and takes its own
 * number when saved. ?account_id=<id> opens it on that supplier.
 * ?products[]=<id> (the minimum stock screen) opens it with a line for each
 * product: what it needs to get back to its minimum, at its last purchase
 * price. Stock Planning's New purchase order posts plan_fill=1 with the
 * supplier and quantities[<id>]=<units>: that post only fills the form,
 * nothing is saved until the form itself is.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_saved_once.php');
$liveform = new liveform('add_erp_purchase_order');

$list_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/erp_purchase_orders.php';
$self_url = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_erp_purchase_order.php';

// Stock Planning's press: a post that fills the form and saves nothing.
// Its supplier and switch are one value each; the quantities are a list
// read by erp_purchase_order_plan_quantities().
pg_request_single_values(array('plan_fill', 'account_id'));
$plan_fill = (($_POST['plan_fill'] ?? '') === '1');
$plan_quantities = array();

if ($plan_fill) {
    validate_token_field();
    $plan_quantities = erp_purchase_order_plan_quantities($_POST['quantities'] ?? null);
}

if (!$_POST || $plan_fill) {

    // Read before the prefill writes the form into the session: a form
    // already there is one sent back with an error, and keeps what was typed.
    $fresh = !$liveform->field_in_session('issue_date');

    erp_invoice_form_prefill($liveform, null, 'purchase');

    $card_options = array('purchase_order' => true);
    // The document to copy and the account card the screen was opened from
    // are one value each: an array (?copy[]=x) cast to 1 and took the first.
    $copy_id = max(0, is_scalar($_GET['copy'] ?? null) ? (int) $_GET['copy'] : 0);

    if ($copy_id > 0) {
        $source = erp_purchase_order($copy_id);

        if ($source === null) {
            $liveform->mark_error('', lang('The purchase order could not be found.'));
        } else {
            // The stored lines, without their keys: the copy is another
            // order and its lines are new ones.
            $copied = array();
            foreach (erp_purchase_order_editor_rows($source) as $line) {
                $line['source_line'] = '';
                $copied[] = $line;
            }
            $card_options['lines'] = erp_invoice_form_lines($liveform, $copied);

            if ($fresh) {
                $liveform->assign_field_value('account_id', (string) (int) $source['account_id']);
                $liveform->assign_field_value('currency', strtoupper(trim((string) $source['currency'])));
                $liveform->assign_field_value('notes', (string) $source['notes']);
                $liveform->add_notice(h(lang(array('string' => 'Copied from purchase order {var:1}', 'vars' => (string) $source['full_number']))));
            }
        }
    }

    // Products picked on the minimum stock screen, one line each. An entry
    // that is itself an array (?products[0][]=x) is no product: it cast to 1
    // and put product 1 on the order.
    $product_ids = (isset($_GET['products']) && is_array($_GET['products'])) ? array_filter($_GET['products'], 'is_scalar') : array();

    if ($plan_fill) {
        // The plan's lines replace a form left in the session: the press
        // asks for this supplier's order as the plan has it now.
        if (!empty($plan_quantities)) {
            $liveform->remove_form();
            erp_invoice_form_prefill($liveform, null, 'purchase');
            $card_options['lines'] = erp_invoice_form_lines($liveform, erp_purchase_order_rows_for_products(array_keys($plan_quantities), $plan_quantities));
            $liveform->add_notice(h(lang('The lines are the quantities Stock Planning suggests, at each product\'s last purchase price. Check them before saving.')));
        }
    } elseif (($copy_id === 0) && !empty($product_ids)) {
        $card_options['lines'] = erp_invoice_form_lines($liveform, erp_purchase_order_rows_for_products($product_ids));

        if ($fresh) {
            $liveform->add_notice(h(lang('The lines are what each product needs to get back to its minimum, at its last purchase price. Pick the supplier and check them.')));
        }
    }

    // An order started from a supplier's card, or from Stock Planning,
    // opens on that supplier.
    $card_source = $plan_fill ? $_POST : $_GET;
    $card_account_id = is_scalar($card_source['account_id'] ?? null) ? (int) $card_source['account_id'] : 0;
    if (($card_account_id > 0) && ($plan_fill || !$liveform->field_in_session('account_id'))) {
        $liveform->assign_field_value('account_id', (string) $card_account_id);
    }

    if (!erp_purchase_orders_ready()) {
        $liveform->mark_error('', lang('Purchase orders come with the software update; run the update to use them.'));
    }

    echo
    pg_page_shell([
        'title' => lang('New purchase order'),
        'extra classes' => 'erp erp_invoices pg-measure-edit',
        'icon' => 'erp',
        'heading' => lang('New purchase order'),
        'heading_description' => lang('What to ask a supplier for. It moves no money and no stock; as the goods arrive it becomes a purchase invoice.'),
        'cancel' => array('enable' => 'true', 'url' => 'erp_purchase_orders.php'),
        'breadcrumb' => array(
            array('label' => lang('Purchase orders'), 'url' => $list_url),
            array('label' => lang('New purchase order')),
        ),
    ]) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '

    <form name="form" action="add_erp_purchase_order.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . '
        ' . erp_invoice_form_cards($liveform, array_merge($card_options, array(
            'columns' => true,
            'save_bar' => '
            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                <div class="container">
                    <button type="submit" data-pg-save-shortcut class="btn my-1 btn-solid theme-success"' . (erp_purchase_orders_ready() ? '' : ' disabled') . '><i class="bi bi-cart-check me-3" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Save the purchase order') . '</span></button>
                </div>
            </nav>',
        ))) . '
    </form>
    ' . erp_account_quick_modal() . '
</main>' .
    output_footer();

    $liveform->remove_form();

} else {

    validate_token_field();
    pg_form_saved_once_open('add_erp_purchase_order');

    // Every field of the form but the lines is one value. One posted as an
    // array counts as not given: (int) read an array account as account 1,
    // (string) wrote "Array" into the notes and trim() stopped the request.
    pg_request_single_values(erp_invoice_form_single_fields());

    $liveform->add_fields_to_session();

    // An empty date leaves the delivery day open; the form reader would put
    // the account's payment term there instead.
    $expected_typed = trim((string) $liveform->get_field_value('due_date'));

    $read = erp_invoice_form_read($liveform, $user);

    if (!$read['success']) {
        $liveform->mark_error($read['field'], $read['error']);
        go($self_url);
    }

    $data = $read['data'];

    if ($expected_typed === '') {
        $data['due_date'] = '';
    }

    $result = erp_purchase_order_save($data, 0, (int) $user['id']);

    if (!$result['success']) {
        $liveform->mark_error($result['field'] ?? '_error', h($result['error']));
        go($self_url);
    }

    log_activity(lang(array('string' => 'erp purchase order ({var:1}) was created', 'vars' => $result['full_number'])), $_SESSION['sessionusername']);

    $liveform->remove_form();
    $liveform_order = new liveform('edit_erp_purchase_order');
    $liveform_order->add_notice(h(lang(array('string' => 'Purchase order {var:1} saved.', 'vars' => $result['full_number']))));

    pg_form_saved_once_remember('add_erp_purchase_order', PATH . SOFTWARE_DIRECTORY . '/edit_erp_purchase_order.php?id=' . (int) $result['order_id'], 'edit_erp_purchase_order');
    go(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_erp_purchase_order.php?id=' . (int) $result['order_id']);
}
