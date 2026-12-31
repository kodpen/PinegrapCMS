<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A counter sale's refund by lines, given from the till. No payment service
 * took the money, so none can send it back: it is given by hand and recorded
 * with the lines it stands for, on the path every refund by lines takes
 * (order_refund.php). No goods come back: units that were never handed over
 * stop waiting for the buyer.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * Whether an order's money goes back from the till: a counter sale that no
 * payment service took money for.
 *
 * @param array $order orders row
 * @return bool
 */
function pg_order_refund_till_order(array $order)
{
    return ((string) ($order['type'] ?? '') === 'local')
        && (trim((string) ($order['transaction_id'] ?? '')) === '')
        && (pg_payment_provider_known($order) === '');
}

/**
 * Whether a person may record money given back from the till: the right that
 * records money at the counter. That right is the ERP's, and so is a refund
 * by lines: with the ERP off nobody may.
 *
 * @param array $user role, manage_erp, manage_erp_readonly, manage_erp_cash
 * @return bool
 */
function pg_order_refund_till_may(array $user)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/local_sale.php');

    return isset($user['role']) && local_sale_can_cash($user);
}

/**
 * Why nothing of an order can be given back from the till by this person, or
 * null: the same question for the button, its window and the save.
 *
 * @param array $order orders row
 * @param array $user  as for pg_order_refund_till_may()
 * @return array|null code, error (plain text)
 */
function pg_order_refund_till_closed(array $order, array $user)
{
    $closed = pg_order_refund_closed($order);

    if (($closed !== null) && ($closed['code'] !== 'refund_unavailable')) {
        return $closed;
    }

    if (!pg_order_refund_till_order($order)) {
        return array('code' => 'refund_unavailable', 'error' => pg_payment_provider_refund_refusal($order));
    }

    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return array('code' => 'lines_unavailable', 'error' => pg_order_refund_till_no_lines_text());
    }

    return pg_order_refund_till_may($user) ? null
        : array('code' => 'not_allowed', 'error' => lang('Money given back at the counter is recorded in the tills, which needs the ERP cash right.'));
}

/**
 * Why a counter sale gives no single unit back while the ERP is off. A sum
 * names no lines, so the unit would go on waiting for its buyer. Plain text.
 *
 * @return string
 */
function pg_order_refund_till_no_lines_text()
{
    return lang('On this site a refund cannot pick lines: that needs the ERP. To give the money of a single unit back, the whole sale has to be cancelled.');
}

/**
 * The refund window of a counter sale while the ERP is off: why nothing can
 * be recorded here.
 *
 * @param array $order orders row
 * @param array $user  as for pg_order_refund_till_may()
 * @return string HTML, '' where the reason is another one
 */
function pg_order_refund_till_no_lines_dialog(array $order, array $user)
{
    $closed = pg_order_refund_till_closed($order, $user);

    if (($closed === null) || ($closed['code'] !== 'lines_unavailable')) {
        return '';
    }

    return '<dialog class="dialog" id="payment-refund-modal" aria-labelledby="payment-refund-modal-label" data-pg-question>
            <div class="dialog-header">
                <h5 class="dialog-title" id="payment-refund-modal-label">' . h(lang('Payment Refund')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="mb-0">' . h($closed['error']) . '</p>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Close')) . '</button>
            </div>
        </dialog>';
}

/**
 * The lines a refund from the till is chosen from.
 *
 * @param int $order_id
 * @return array|null erp_order_refund_lines()
 */
function pg_order_refund_till_source($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

    return erp_order_refund_lines((int) $order_id);
}

/**
 * How many units of the lines were given back so far. A refund of a sale
 * nobody paid gives 0 and leaves the refunded amount as it was, so this is
 * what tells that another one was recorded after the screen was opened. Pure.
 *
 * @param array $source erp_order_refund_lines()
 * @return string
 */
function pg_order_refund_till_given(array $source)
{
    return rtrim(rtrim(number_format((float) array_sum(array_map('floatval', array_column($source['lines'], 'returned_qty'))), 4, '.', ''), '0'), '.');
}

/**
 * The refusal of a refund whose lines moved after its window was drawn. Pure.
 *
 * @param mixed $was    pg_order_refund_till_given() as the window carried it;
 *                      null when the caller says none
 * @param array $source erp_order_refund_lines() now
 * @return string '' when nothing moved
 */
function pg_order_refund_till_moved($was, array $source)
{
    return (!is_scalar($was) || ((string) $was === pg_order_refund_till_given($source))) ? ''
        : lang('Lines of this order were given back after you opened this screen, so nothing was recorded. Check what is left and record the refund again if it is still due.');
}

/**
 * What the chosen lines come to with everything that was given back before:
 * the rest of the order is what its buyer keeps.
 *
 * @param int   $order_id
 * @param array $source     erp_order_refund_lines()
 * @param array $quantities refund line id => quantity
 * @param int   $amount     what the chosen lines come to
 * @param int   $returned   what the return invoices took off already
 * @return int minor units
 */
function pg_order_refund_till_value($order_id, array $source, array $quantities, $amount, $returned)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');

    if ($source['source'] !== 'invoice') {
        $before = array_map('floatval', array_column($source['lines'], 'returned_qty', 'id'));
        $all = erp_order_refund_amount(erp_order_refund_before($source, array(), false), erp_order_refund_add_quantities($before, $quantities));

        return ($all['error'] === '') ? (int) $all['amount'] : (int) $returned + (int) $amount;
    }

    $order_id = (int) $order_id;
    $map = pg_return_erp_line_map(array_map('intval', array_column(pg_credit_points_order_lines($order_id), 'product_id', 'order_item_id')), $source);
    $units = pg_credit_points_erp_quantities($order_id, $source, $quantities);

    // Only whole units of the order's own lines can be followed on the invoice.
    if (($map !== null) && $units && (abs(array_sum($units) - array_sum($quantities)) < 0.00001)) {
        $back = pg_credit_points_units_back(pg_credit_points_lines_counted($order_id));
        $value = erp_order_refund_value($source, $map, erp_order_refund_add_quantities($back, $units), pg_return_kept_pieces($order_id));

        if ($value !== null) {
            return (int) $value;
        }
    }

    return (int) $returned + (int) $amount;
}

/**
 * What of the chosen lines' amount is given from the till: never more than
 * was collected on the sale's invoice, less what the goods that are kept
 * come to, as a return gives (pg_return_refund_most()). A sale with nothing
 * collected gives 0: its lines come off what is owed.
 *
 * @param array $order      orders row
 * @param array $source     erp_order_refund_lines()
 * @param array $quantities refund line id => quantity, empty for the most
 *                          that is left
 * @param int   $amount     what the chosen lines come to
 * @return array cents (what is given), remaining (the most that could be),
 *               part (pg_return_refund_most() of a sale not paid in full,
 *               else null)
 */
function pg_order_refund_till_money(array $order, array $source, array $quantities, $amount)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    $order_id = (int) $order['id'];
    $remaining = max(0, pg_order_refund_remaining($order));
    $money = pg_return_part_received($order);

    if ($money === null) {
        return array('cents' => min(max(0, (int) $amount), $remaining), 'remaining' => $remaining, 'part' => null);
    }

    $money += array(
        'gift_card'      => (int) db_value('SELECT ' . pg_order_gift_card_redeemed_sql("'" . $order_id . "'")),
        'gift_card_owed' => pg_order_gift_card_owed($order_id),
    );
    $value = $quantities ? pg_order_refund_till_value($order_id, $source, $quantities, $amount, $money['returned']) : PHP_INT_MAX;
    $part = pg_return_refund_most($order, $money, max($value, (int) $money['returned']));
    $remaining = min($remaining, pg_order_money_kept($part['remaining'], 0, pg_order_exchanged_away($order))[0]);

    return array('cents' => min(max(0, (int) $amount), $remaining), 'remaining' => $remaining, 'part' => $part);
}

/**
 * What the window says of the sum under the chosen lines: why less than they
 * come to is given, and the cash that is handed over where the currency's
 * cash is rounded. Plain text.
 *
 * @param array $order orders row
 * @param array $money pg_order_refund_till_money()
 * @param int   $amount what the chosen lines come to
 * @return string[] one sentence each, none when there is nothing to say
 */
function pg_order_refund_till_texts(array $order, array $money, $amount)
{
    $texts = array();
    $cents = (int) $money['cents'];

    if (($money['part'] !== null) && ((int) $money['part']['received'] <= 0)) {
        $texts[] = lang('No payment is recorded for this sale, so no money is given back: the lines come off what is owed. If it was paid, record its receipt first.');
    } elseif (($money['part'] !== null) && ($cents < (int) $amount)) {
        $texts[] = lang(array(
            'string' => '{var:1} was collected for this sale and what the buyer keeps comes to {var:2}, so {var:3} is given back. The rest of the lines comes off what is owed.',
            'vars'   => array(pg_order_money($order, (int) $money['part']['received']), pg_order_money($order, (int) $money['part']['kept']), pg_order_money($order, $cents))));
    } elseif ($cents < (int) $amount) {
        $texts[] = lang('The lines come to more than is left to give back on this order; the refund stops at what is left.');
    }

    $cash = pg_order_refund_till_cash($order, $cents);

    if ($cash !== $cents) {
        $texts[] = lang(array('string' => 'Given in cash: {var:1}, rounded to the smallest coin.', 'vars' => array(pg_order_money($order, $cash))));
    }

    return $texts;
}

/**
 * The cash handed over for a refund (pg_cash_rounding()). The order and its
 * books keep the exact amount.
 *
 * @param array $order orders row
 * @param int   $cents
 * @return int minor units
 */
function pg_order_refund_till_cash(array $order, $cents)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_rounding.php');

    return pg_cash_rounding((int) $cents, pg_order_amount_currency($order, BASE_CURRENCY_CODE), true);
}

/**
 * What is said once the refund is recorded: how much to give, or that the
 * lines came off what is owed. Plain text.
 *
 * @param array $done pg_order_refund_send(), ok
 * @return string
 */
function pg_order_refund_till_done_text(array $done)
{
    $cents = (int) $done['cents'];

    if ($cents <= 0) {
        return lang('The lines were taken off the order. No money is given back.');
    }

    $cash = pg_order_refund_till_cash($done['order'], $cents);

    return lang(array('string' => 'The refund of {var:1} was recorded as given at the counter.', 'vars' => array(pg_order_money($done['order'], $cents))))
        . (($cash !== $cents) ? ' ' . lang(array('string' => 'Given in cash: {var:1}, rounded to the smallest coin.', 'vars' => array(pg_order_money($done['order'], $cash)))) : '');
}

/**
 * The activity line of a refund given from the till.
 *
 * @param array $done pg_order_refund_send(), ok
 * @return string
 */
function pg_order_refund_till_log_text(array $done)
{
    $cash = pg_order_refund_till_cash($done['order'], (int) $done['cents']);

    return lang(array(
        'string' => 'Recorded {var:1} as given back at the counter for order #{var:2}. Nothing was sent to a payment service.',
        'vars'   => array(pg_order_money($done['order'], (int) $done['cents']), pg_order_log_number($done['order']))))
        . (($cash !== (int) $done['cents']) ? ' ' . lang(array('string' => 'Given in cash: {var:1}, rounded to the smallest coin.', 'vars' => array(pg_order_money($done['order'], $cash)))) : '');
}

/**
 * Whether View Order offers the refund from the till, and what its window
 * starts from.
 *
 * @param array $order orders row
 * @param array $user  as for pg_order_refund_till_may()
 * @return array|null source (erp_order_refund_lines()), remaining (the most
 *                    that can be given back); null when nothing is offered
 */
function pg_order_refund_till_offer(array $order, array $user)
{
    if (!pg_order_refund_till_order($order) || (pg_order_refund_till_closed($order, $user) !== null)) {
        return null;
    }

    $source = pg_order_refund_till_source((int) $order['id']);
    $left = is_array($source) ? array_filter($source['lines'], function ($line) { return (float) $line['remaining_qty'] > 0.00001; }) : array();

    return $left ? array('source' => $source, 'remaining' => pg_order_refund_till_money($order, $source, array(), 0)['remaining']) : null;
}
