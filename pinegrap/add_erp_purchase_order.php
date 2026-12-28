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
 * The minimum stock screen posts products_fill=1 with products=<id>,<id>,…
 * and gets a line for each product: what it needs to get back to its
 * minimum, at its last purchase price (?products[]=<id> does the same from
 * an address). An order holds ERP_MANUAL_MAX_LINES lines; the products past
 * that are offered as the next order. Stock Planning's New purchase order
 * posts plan_fill=1 with the supplier and quantities[<id>]=<units>. Either
 * post only fills the form, nothing is saved until the form itself is.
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
pg_request_single_values(array('plan_fill', 'products_fill', 'products_rest', 'account_id'));
$plan_fill = (($_POST['plan_fill'] ?? '') === '1');
$plan_quantities = array();

// The minimum stock screen's press, a post that fills the form too.
$products_fill = !$plan_fill && (($_POST['products_fill'] ?? '') === '1');

if ($products_fill) {
    validate_token_field();
}

if ($plan_fill) {
    validate_token_field();
    $plan_quantities = erp_purchase_order_plan_quantities($_POST['quantities'] ?? null);
}

if (!$_POST || $plan_fill || $products_fill) {

    // Read before the prefill writes the form into the session: a form
    // already there is one sent back with an error, and keeps what was typed.
    $fresh = !$liveform->field_in_session('issue_date');

    erp_invoice_form_prefill($liveform, null, 'purchase');

    $card_options = array('purchase_order' => true, 'currency_follows' => $fresh || $plan_fill || $products_fill);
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

    // An order started from a supplier's card, or from Stock Planning,
    // opens on that supplier and in the supplier's currency.
    $card_source = $plan_fill ? $_POST : $_GET;
    $card_account_id = is_scalar($card_source['account_id'] ?? null) ? (int) $card_source['account_id'] : 0;
    $start_currency = erp_fx_account_currency($card_account_id);
    $in_base = ($start_currency === erp_base_currency());

    // Products picked on the minimum stock screen, one line each. A form
    // sent back with an error keeps the ones that were left for the next
    // order in products_rest.
    $product_ids = erp_purchase_order_product_ids(($products_fill ? $_POST : $_GET)['products'] ?? null);
    $product_rest = erp_purchase_order_product_ids($liveform->get_field_value('products_rest'));

    if ($plan_fill) {
        // The plan's lines replace a form left in the session: the press
        // asks for this supplier's order as the plan has it now.
        if (!empty($plan_quantities)) {
            $liveform->remove_form();
            erp_invoice_form_prefill($liveform, null, 'purchase');
            $card_options['lines'] = erp_invoice_form_lines($liveform, erp_purchase_order_rows_for_products(array_keys($plan_quantities), $plan_quantities, $in_base));
            $liveform->add_notice(h($in_base
                ? lang('The lines are the quantities Stock Planning suggests, at each product\'s last purchase price. Check them before saving.')
                : lang(array('string' => 'The lines are the quantities Stock Planning suggests. The supplier is kept in {var:1}: type each price in it.', 'vars' => $start_currency))));
        }
    } elseif (($copy_id === 0) && !empty($product_ids)) {
        // A press on the list asks for these products: they replace a form
        // left in the session.
        if ($products_fill) {
            $liveform->remove_form();
            erp_invoice_form_prefill($liveform, null, 'purchase');
        }

        if ($fresh || $products_fill) {
            $product_ids = erp_stock_minimum_order_ids($product_ids);
            $product_split = erp_purchase_order_product_split($product_ids);
            $product_rest = $product_split['rest'];
        }

        // Goods that are still to come on another order are not asked for twice.
        $on_order = erp_stock_minimum_on_order($product_ids);
        $card_options['lines'] = erp_invoice_form_lines($liveform, erp_purchase_order_rows_for_products($product_ids, $on_order, $in_base));

        if ($fresh || $products_fill) {
            $liveform->add_notice(h(lang('The lines are what each product needs to get back to its minimum, at its last purchase price. Pick the supplier and check them.')));

            if (!empty($on_order)) {
                $liveform->add_notice(h(lang(array(
                    'string' => 'Products already on another purchase order: {var:1}. What is still to come is taken off their quantities.',
                    'vars' => pg_format_number(count($on_order), 0),
                ))));
            }
        }
    }

    if (($card_account_id > 0) && ($plan_fill || !$liveform->field_in_session('account_id'))) {
        $liveform->assign_field_value('account_id', (string) $card_account_id);
        $liveform->assign_field_value('currency', $start_currency);
    }

    // More products than one order holds: the others are one press away, in
    // a window of their own so this order stays open.
    $output_rest = '';
    if (!empty($product_rest)) {
        $output_rest = '
    <form method="post" action="add_erp_purchase_order.php" target="_blank" class="disable_shortcut alert theme-warning d-flex flex-wrap align-items-center gap-3 my-7">
        ' . get_token_field() . '
        <input type="hidden" name="products_fill" value="1" />
        <input type="hidden" name="products" value="' . h(implode(',', $product_rest)) . '" />
        <span class="d-flex gap-3 flex-grow-1" style="flex-basis:16rem"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><span>' . h(lang(array(
            'string' => 'A purchase order holds at most {var:1} lines. Products you selected that are not on this order: {var:2}.',
            'vars' => array(pg_format_number(ERP_MANUAL_MAX_LINES, 0), pg_format_number(count($product_rest), 0)),
        ))) . '</span></span>
        <button type="submit" class="pg-button pg-button-ghost"><i class="bi bi-cart-plus" aria-hidden="true"></i>' . h(lang('Open another order for them')) . '</button>
    </form>';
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
    ' . $output_rest . '

    <form name="form" action="add_erp_purchase_order.php" method="post" autocomplete="off">
        ' . get_token_field() . pg_form_saved_once_field() . (empty($product_rest) ? '' : '
        <input type="hidden" name="products_rest" value="' . h(implode(',', $product_rest)) . '" />') . '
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
