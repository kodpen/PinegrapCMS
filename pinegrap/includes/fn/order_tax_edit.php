<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The tax number and tax office of a placed order put right on View Order.
 * The order keeps its own (order_tax_number.php), so a correction of the
 * contact card does not reach it: until when it may be corrected, the check
 * of what was typed, the write with its line in the trail, and the automatic
 * invoice a differing number held, asked again once.
 *
 * Open until a document was issued from the order: the paper keeps the number
 * it was written with. The contact card and the ERP account are not touched.
 *
 * Loaded by its callers (view_order.php, edit_order_tax_number.php and the
 * ERP's order_flow.php), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php');

/**
 * Why the number is closed, '' while it may be corrected. Pure.
 *
 * @param string $status   orders.status
 * @param bool   $document a document that is not cancelled was issued
 * @return string '' | status | document
 */
function pg_order_tax_edit_refusal($status, $document)
{
    if (!in_array((string) $status, array('complete', 'exported'), true)) {
        return 'status';
    }

    return $document ? 'document' : '';
}

/**
 * @param string $refusal pg_order_tax_edit_refusal(), missing or busy
 * @return string one sentence, '' for none
 */
function pg_order_tax_edit_refusal_text($refusal)
{
    switch ((string) $refusal) {
        case 'document':
            return lang('A document was issued from this order, so its tax number is closed. A wrong document is cancelled, or put right with a return.');
        case 'status':
            return lang('The tax number is corrected on a completed order that is not cancelled.');
        case 'busy':
            return lang('Somebody else is changing this order right now. Try again.');
        case 'missing':
            return lang('Order not found.');
    }

    return '';
}

/**
 * Whether a document that is not cancelled was issued from an order: a sales
 * invoice or a delivery note of the ERP, or a document written at Paraşüt
 * from the order screen, a try without an answer included.
 *
 * @param array $order orders row: id, parasut_invoice_id, parasut_shipment_id
 * @return bool
 */
function pg_order_tax_edit_document(array $order)
{
    // A row read without the two columns is completed by its id.
    if (!array_key_exists('parasut_invoice_id', $order) || !array_key_exists('parasut_shipment_id', $order)) {
        $order = (array) db_item("SELECT id, parasut_invoice_id, parasut_shipment_id FROM orders WHERE id = '" . (int) ($order['id'] ?? 0) . "' LIMIT 1");
    }

    if ((trim((string) ($order['parasut_invoice_id'] ?? '')) !== '') || (trim((string) ($order['parasut_shipment_id'] ?? '')) !== '')) {
        return true;
    }

    $order_id = (int) ($order['id'] ?? 0);

    // Its own invoice, or one it shares with other orders.
    if (pg_schema_has('erp_invoices', 'order_id')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

        if (erp_invoice_of_order($order_id) > 0) {
            return true;
        }
    }

    return pg_schema_has('erp_waybills', 'order_id')
        && ((int) db_value("SELECT id FROM erp_waybills WHERE order_id = '" . $order_id . "' AND status <> 'cancelled' LIMIT 1") > 0);
}

/**
 * What was typed, held to the checkout's checks. An emptied number takes its
 * office with it: the order then goes by the contact card. Pure but for
 * lang().
 *
 * @param array  $stored  tax_number, tax_office of the order now
 * @param array  $posted  as typed
 * @param array  $was     what the form was drawn with
 * @param string $country the billing country's two letters
 * @return array values, error ('' or a sentence), changed, conflict (somebody
 *               else changed them since the form was drawn)
 */
function pg_order_tax_edit_check(array $stored, array $posted, array $was, $country)
{
    $values = pg_order_tax_typed((string) ($posted['tax_number'] ?? ''), (string) ($posted['tax_office'] ?? ''), (string) $country);
    $error = '';

    if ($values['tax_number'] === '') {
        $values['tax_office'] = '';
    } elseif ((strtoupper(trim((string) $country)) === 'TR') && !preg_match('/^[0-9]{10,11}$/D', $values['tax_number'])) {
        $error = lang('The tax number is 10 digits, the identity number 11.');
    }

    $stored = pg_order_tax_pair($stored, null);
    $changed = ($values !== $stored);

    return array(
        'values'   => $values,
        'error'    => $error,
        'changed'  => $changed,
        'conflict' => $changed && (pg_order_tax_pair($was, null) !== $stored),
    );
}

/**
 * Whether the automatic invoice is asked for again after a correction: it was
 * held by the difference of the two numbers, they agree now, and the moment
 * the store invoices at has passed. The payment is weighed by the invoice's
 * own decision (erp_auto_invoice_decision()). Pure.
 *
 * @param string $setting ERP_AUTO_INVOICE_ON
 * @param bool   $before  the numbers differed before the correction
 * @param bool   $after   they differ now
 * @param bool   $shipped something of the order has left
 * @return bool
 */
function pg_order_tax_edit_asks_again($setting, $before, $after, $shipped)
{
    if (!$before || $after) {
        return false;
    }

    return ((string) $setting === 'order_paid') || (((string) $setting === 'order_shipped') && $shipped);
}

/**
 * Whether anything of an order has left: a tracking number or a shipped unit.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_tax_edit_shipped($order_id)
{
    return ((int) db_value("SELECT COUNT(*) FROM shipping_tracking_numbers WHERE order_id = '" . (int) $order_id . "'") > 0)
        || ((int) db_value("SELECT COALESCE(SUM(shipped_quantity), 0) FROM order_items WHERE order_id = '" . (int) $order_id . "'") > 0);
}

/**
 * Corrects the two values under the order's lock and the lock its invoice is
 * written under, so no invoice is issued with the old number meanwhile.
 *
 * @param int   $order_id
 * @param array $posted tax_number, tax_office as typed
 * @param array $was    what the form was drawn with
 * @return array refusal, error, changed, conflict, stored (the values now),
 *               invoice (erp_auto_invoice_for_order()'s answer, null when not asked)
 */
function pg_order_tax_edit_save($order_id, array $posted, array $was)
{
    $order_id = (int) $order_id;
    $result = array('refusal' => '', 'error' => '', 'changed' => false, 'conflict' => false, 'stored' => array(), 'invoice' => null);

    if (!pg_order_ship_mark_lock($order_id)) {
        return array('refusal' => 'busy') + $result;
    }

    $erp = defined('ERP_ENABLED') && ERP_ENABLED;
    $erp_lock = -1;

    if ($erp) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        $erp_lock = erp_order_invoice_lock($order_id);
    }

    $release = function () use ($order_id, $erp_lock) {
        if ($erp_lock === 1) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            erp_order_invoice_lock($order_id, false);
        }

        pg_order_ship_mark_unlock($order_id);
    };

    if ($erp_lock === 0) {
        $release();

        return array('refusal' => 'busy') + $result;
    }

    $order = pg_order_tax_ready() ? db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1") : null;
    $result['refusal'] = is_array($order) ? pg_order_tax_edit_refusal($order['status'], pg_order_tax_edit_document($order)) : 'missing';

    if ($result['refusal'] !== '') {
        $release();

        return $result;
    }

    $result['stored'] = pg_order_tax_pair($order, null);
    $check = pg_order_tax_edit_check($order, $posted, $was, pg_order_tax_edit_country($order));
    $result['error'] = $check['error'];
    $result['conflict'] = $check['conflict'];

    if (($check['error'] !== '') || $check['conflict'] || !$check['changed']) {
        $release();

        return $result;
    }

    $differed = $erp && !empty(erp_order_tax_number_difference($order));

    if (!pg_order_tax_write($order_id, $check['values'])) {
        $release();
        $result['error'] = lang('The tax number could not be saved. Please try again.');

        return $result;
    }

    db_q("UPDATE orders SET last_modified_timestamp = UNIX_TIMESTAMP() WHERE id = ?", array($order_id));
    pg_audit('update', 'order', $order_id, $result['stored'], $check['values'], (string) $order['order_number']);
    log_activity(lang(array('string' => 'The tax number of order ({var:1}) was corrected.', 'vars' => array($order['order_number']))));

    $result['changed'] = true;
    $result['stored'] = $check['values'];
    $release();

    // After the locks: the invoice takes its own.
    if ($differed && defined('ERP_AUTO_INVOICE_ON')) {
        $differs = !empty(erp_order_tax_number_difference($check['values'] + $order));

        if (pg_order_tax_edit_asks_again((string) ERP_AUTO_INVOICE_ON, true, $differs, pg_order_tax_edit_shipped($order_id))) {
            $result['invoice'] = pg_erp_auto_invoice($order_id, (string) ERP_AUTO_INVOICE_ON);
        }
    }

    return $result;
}

/**
 * The country whose form the number is held to: the order's billing country,
 * else the store's (a counter sale asks no address).
 *
 * @param array $order
 * @return string two letters
 */
function pg_order_tax_edit_country(array $order)
{
    $country = strtoupper(trim((string) ($order['billing_country'] ?? '')));

    return ($country !== '') ? $country : strtoupper((string) pg_erp_store_country());
}

/**
 * The address of the screen that corrects the number. It carries where View
 * Order goes back to. Not escaped.
 *
 * @param int $order_id
 * @return string
 */
function pg_order_tax_edit_url($order_id)
{
    return 'edit_order_tax_number.php?order_id=' . (int) $order_id . '&send_to=' . urlencode(pg_send_to_url(''));
}

/**
 * The tax rows of View Order's billing block: the number and the office the
 * order goes by, whose they are, and the way to correct them or why it is
 * closed.
 *
 * @param array $order orders row
 * @param array $card  tax_number, tax_office, first_name, last_name of the contact card
 * @return string HTML
 */
function pg_order_tax_view_rows(array $order, array $card)
{
    $tax = pg_order_tax_of($order, $card);
    $note = '';
    $link = '';

    if (pg_order_tax_ready()) {
        $refusal = pg_order_tax_edit_refusal((string) ($order['status'] ?? ''), pg_order_tax_edit_document($order));

        if ($refusal === '') {
            $link = '<a class="pg-link-secondary pg-print-none" href="' . h(pg_order_tax_edit_url((int) $order['id'])) . '">'
                . h(($tax['tax_number'] === '') ? lang('Add a tax number') : lang('Correct the tax number')) . '</a>';
        } elseif (($refusal === 'document') && ($tax['tax_number'] !== '')) {
            $note = pg_order_tax_edit_refusal_text($refusal);
        }

        if (($tax['tax_number'] !== '') && (trim((string) ($order['tax_number'] ?? '')) === '')) {
            $note = trim(lang('From the contact card.') . ' ' . $note);
        } elseif (($tax['tax_number'] === '') && (trim((string) ($card['tax_number'] ?? '')) !== '')) {
            $note = lang('The order names another person than the contact card, so it does not take the card\'s tax number.');
        }
    }

    $value = h($tax['tax_number'])
        . (($note !== '') ? '<span class="pg-kv-note">' . h($note) . '</span>' : '')
        . (($link !== '') ? '<span class="pg-kv-note">' . $link . '</span>' : '');

    return pg_order_view_kv((pg_erp_store_country() === 'TR') ? lang('VKN / TCKN') : lang('Tax number'), $value)
        . pg_order_view_kv(lang('Tax Office'), h($tax['tax_office']));
}
