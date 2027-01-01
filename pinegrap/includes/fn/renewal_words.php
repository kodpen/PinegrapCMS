<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a buyer reads about a subscription before paying: how much is charged
 * again, how often and until when. The product page says the schedule, the
 * cart and the checkout a sentence per line with its amount
 * (^^__renewal_notice^^), the pre-information form and the distance sales
 * contract print it under the line. A layout that places the notice nowhere
 * gets it above its checkout button while it is drawn (pg_renewal_place()),
 * so a layout saved earlier says it too.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_saved.php');

/**
 * A payment period inside a sentence: "every month". Pure but for lang().
 *
 * @param string $period the name products and order lines keep; '' is monthly
 * @return string
 */
function pg_renewal_every($period)
{
    switch (pg_subscription_period_from_legacy($period)) {
        case 'weekly':
            return lang('every week');
        case 'every_two_weeks':
            return lang('every two weeks');
        case 'twice_monthly':
            return lang('twice a month');
        case 'every_four_weeks':
            return lang('every four weeks');
        case 'quarterly':
            return lang('every three months');
        case 'twice_yearly':
            return lang('twice a year');
        case 'yearly':
            return lang('every year');
    }

    return lang('every month');
}

/**
 * The sentence of one cart line. Pure but for lang().
 *
 * @param array    $line  amount (minor units of a renewal), period, payments
 *                        (0 until cancelled), later_at (unix time of a first
 *                        charge after today, 0 when charged with the order)
 * @param callable $money amount => text
 * @param callable $date  unix time => text
 * @return string plain text, '' when nothing is charged after today
 */
function pg_renewal_line_words($line, $money, $date)
{
    $payments = (int) ($line['payments'] ?? 0);
    $later_at = (int) ($line['later_at'] ?? 0);

    if (((int) ($line['amount'] ?? 0) <= 0) || (($payments === 1) && ($later_at <= 0))) {
        return '';
    }

    $amount = call_user_func($money, (int) $line['amount']);
    $every = pg_renewal_every((string) ($line['period'] ?? ''));

    if ($later_at <= 0) {
        return ($payments > 0)
            ? lang(array('string' => 'After today\'s payment, {var:1} is charged again {var:2}, {var:3} payments in all.', 'vars' => array($amount, $every, (string) $payments)))
            : lang(array('string' => 'After today\'s payment, {var:1} is charged again {var:2} until it is cancelled.', 'vars' => array($amount, $every)));
    }

    $day = call_user_func($date, $later_at);

    if ($payments === 1) {
        return lang(array('string' => '{var:1} is charged once, on {var:2}.', 'vars' => array($amount, $day)));
    }

    return ($payments > 0)
        ? lang(array('string' => '{var:1} is charged {var:2} from {var:3}, {var:4} payments in all.', 'vars' => array($amount, $every, $day, (string) $payments)))
        : lang(array('string' => '{var:1} is charged {var:2} from {var:3} until it is cancelled.', 'vars' => array($amount, $every, $day)));
}

/**
 * The sentence of a product page. It says no amount: during an offer the
 * later charges can be the product's own price. The first charge is counted
 * in days, not dated, as a cached page is read on later days. Pure but for
 * lang().
 *
 * @param array $product recurring, price, payment_period, number_of_payments,
 *                       start, recurring_schedule_editable_by_customer
 * @return string plain text, '' when nothing is charged after the order's day
 */
function pg_renewal_product_words($product)
{
    $payments = (int) ($product['number_of_payments'] ?? 0);
    $days = max(0, (int) ($product['start'] ?? 0));

    if (empty($product['recurring'])
        || (((int) ($product['price'] ?? 0) <= 0) && ((string) ($product['selection_type'] ?? '') !== 'donation'))
        || (($payments === 1) && ($days === 0))) {
        return '';
    }

    $every = pg_renewal_every((string) ($product['payment_period'] ?? ''));

    if ($days === 0) {
        $text = ($payments > 0)
            ? lang(array('string' => 'Subscription: charged when you order, then again {var:1}, {var:2} payments in all.', 'vars' => array($every, (string) $payments)))
            : lang(array('string' => 'Subscription: charged when you order, then again {var:1} until it is cancelled.', 'vars' => array($every)));
    } elseif ($payments === 1) {
        $text = ($days === 1)
            ? lang('Charged once, one day after you order.')
            : lang(array('string' => 'Charged once, {var:1} days after you order.', 'vars' => array((string) $days)));
    } elseif ($days === 1) {
        $text = ($payments > 0)
            ? lang(array('string' => 'Subscription: charged {var:1}, first one day after you order, {var:2} payments in all.', 'vars' => array($every, (string) $payments)))
            : lang(array('string' => 'Subscription: charged {var:1}, first one day after you order, until it is cancelled.', 'vars' => array($every)));
    } else {
        $text = ($payments > 0)
            ? lang(array('string' => 'Subscription: charged {var:1}, first {var:2} days after you order, {var:3} payments in all.', 'vars' => array($every, (string) $days, (string) $payments)))
            : lang(array('string' => 'Subscription: charged {var:1}, first {var:2} days after you order, until it is cancelled.', 'vars' => array($every, (string) $days)));
    }

    return !empty($product['recurring_schedule_editable_by_customer']) ? $text . ' ' . lang('You can change this schedule in the cart.') : $text;
}

/**
 * The products columns pg_renewal_product_words() reads, for a SELECT list
 * that goes on after them.
 *
 * @param string $table the products table's name or alias in the query
 * @return string
 */
function pg_renewal_product_select_sql($table)
{
    $columns = array('recurring', 'payment_period', 'number_of_payments', 'start', 'recurring_schedule_editable_by_customer', 'selection_type');

    return ', ' . $table . '.' . implode(', ' . $table . '.', $columns);
}

/**
 * The lines of an open order that charge again after it, each with its
 * sentence.
 *
 * Where the site renews from the stored card, the amount is that of the
 * first renewal, a price change on the way included; a gateway that keeps
 * its own recurring profile charges the line's amount.
 *
 * @param int   $order_id
 * @param array $taxes order item id => tax (minor units) and rate, where the
 *                     page shows an estimate instead of the stored tax
 * @return array list of item, product, words, amount (minor units)
 */
function pg_renewal_order_lines($order_id, $taxes = array())
{
    if ((int) $order_id <= 0) {
        return array();
    }

    $lines = pg_subscription_card_saved_scheduled(
        pg_subscription_checkout_priced_lines(pg_subscription_card_saved_lines($order_id)), true, date('Y-m-d'));

    if ($lines === array()) {
        return array();
    }

    foreach ($lines as $key => $line) {
        if (isset($taxes[(int) $line['order_item_id']])) {
            $lines[$key]['tax_total'] = (int) $taxes[(int) $line['order_item_id']]['tax'];
            $lines[$key]['tax_rate'] = (float) $taxes[(int) $line['order_item_id']]['rate'];
        }
    }

    $now = time();
    $driver = pg_payment_order_driver('Credit/Debit Card');
    $renewals = (($driver !== '') && pg_subscriptions_ready() && (pg_payment_recurring_mode($driver) === 'store'))
        ? array_column(pg_subscription_card_saved_renewals($order_id, $lines, array(), $now), 'amount', 'item') : array();
    list($money, $date) = pg_subscription_card_saved_formats($order_id);
    $said = array();

    foreach (pg_subscription_lines_by_rule($lines, pg_order_include_tax($order_id)) as $line) {
        $item = (int) $line['order_item_id'];
        $charge = pg_subscription_first_charge($line, pg_subscription_period_from_legacy($line['recurring_payment_period']), $now);
        $amount = (int) ($renewals[$item] ?? $charge['amount']);
        $words = pg_renewal_line_words(array(
            'amount'   => $amount,
            'period'   => (string) $line['recurring_payment_period'],
            'payments' => (int) $line['recurring_number_of_payments'],
            'later_at' => pg_subscription_later_start_at($line['recurring_start_date'], $now),
        ), $money, $date);

        if ($words !== '') {
            $said[] = array('item' => $item, 'product' => (string) $line['product'], 'words' => $words, 'amount' => $amount);
        }
    }

    return $said;
}

/**
 * The notice of the cart and the checkout. Pure.
 *
 * @param array $lines pg_renewal_order_lines()
 * @return string HTML, '' without a line
 */
function pg_renewal_notice_html($lines)
{
    $html = '';

    foreach ($lines as $line) {
        $html .= '<div class="pg-renewal-line"><strong>' . h($line['product']) . '</strong>: ' . h($line['words']) . '</div>';
    }

    return ($html === '') ? '' : '<div class="pg-renewal-notice alert alert-info small mb-3">' . $html . '</div>';
}

/**
 * The notice inside the element the checkout's script writes it into again
 * after an address changed the tax. Pure.
 *
 * @param string $html pg_renewal_notice_html()
 * @return string
 */
function pg_renewal_live_html($html)
{
    return ((string) $html === '') ? '' : '<div data-pg-renewal>' . $html . '</div>';
}

/**
 * Whether a node draws the button a buyer goes on with: Add to Cart, the
 * cart's Checkout or Complete Order, by its action, the checkout's button
 * section, or the cart's older button and address tokens. Pure.
 *
 * @param array $node
 * @return bool
 */
function _pg_renewal_is_button($node)
{
    $props = $node['props'] ?? array();
    $bindings = (isset($props['_bindings']) && is_array($props['_bindings'])) ? $props['_bindings'] : array();

    if (in_array($bindings['action'] ?? '', array('add_to_cart', 'cart_checkout', 'eo_submit_purchase'), true)
        || (($bindings['section'] ?? '') === 'eo_submit_button')) {
        return true;
    }

    unset($node['children']);

    return pg_sw_placed($node, array('__checkout_button', '__checkout_url'));
}

/**
 * Put the notice right above every checkout button of a layout that places
 * it nowhere; without a button it goes under the messages. Pure.
 *
 * @param array $tree the copy being drawn, never the saved one
 */
function pg_renewal_place(&$tree)
{
    if (!is_array($tree) || pg_sw_placed($tree, '__renewal_notice')) {
        return;
    }

    if (!_pg_renewal_put($tree, array(
        'type'     => 'content',
        'props'    => array('contentType' => 'custom_html', 'html' => '^^__renewal_notice^^', 'cssClass' => ''),
        'children' => array(),
    ))) {
        _pg_inject_html_after_messages($tree, '^^__renewal_notice^^');
    }
}

/**
 * The same for a product page: its sentence above Add to Cart, bound like
 * any value of the product, so that picking another variant writes that
 * variant's. Pure.
 *
 * @param array $tree the copy being drawn, never the saved one
 */
function pg_renewal_place_product(&$tree)
{
    if (is_array($tree) && !pg_sw_placed($tree, '__renewal_words')) {
        _pg_renewal_put($tree, array(
            'type'     => 'semantic',
            'props'    => array('tag' => 'p', 'text' => '', 'cssClass' => 'pg-renewal-words pg-hide-if-empty small mb-3', '_bindings' => array('text' => '__renewal_words')),
            'children' => array(),
        ));
    }
}

/**
 * Puts a node right above every button of _pg_renewal_is_button(). A button
 * in a row of buttons, a paragraph or a table takes it above the whole of
 * it. Pure.
 *
 * @param array $tree
 * @param array $notice the node
 * @return bool false when the layout has no such button
 */
function _pg_renewal_put(&$tree, $notice)
{
    $spots = array();
    // $spot: the place above the innermost part the notice can stand in.
    $walk = function ($node, $path, $spot) use (&$walk, &$spots) {
        $props = $node['props'] ?? array();
        $tight = in_array(strtolower((string) ($props['tag'] ?? '')), array('p', 'span', 'a', 'button', 'label', 'ul', 'ol', 'dl', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'strong', 'em', 'small'), true)
            || in_array((string) ($node['type'] ?? ''), array('row', 'btn_group', 'button_group'), true)
            || (preg_match('/(?:^|\s)(?:d-(?:[a-z]+-)?(?:inline-)?(?:flex|grid)|row|hstack|btn-group|btn-toolbar|input-group|nav)(?:\s|$)/', (string) ($props['cssClass'] ?? '')) === 1);

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            if (!is_array($child)) {
                continue;
            }

            $here = ($tight && ($spot !== null)) ? $spot : array_merge($path, array($i));

            if (_pg_renewal_is_button($child)) {
                $spots[implode('.', $here)] = $here;
            } else {
                $walk($child, array_merge($path, array($i)), $here);
            }
        }
    };
    $walk($tree, array(), null);

    // Last first, so that a place put in moves none of those still to come.
    foreach (array_reverse($spots) as $path) {
        $at = array_pop($path);
        $parent = &$tree;

        foreach ($path as $i) {
            $parent = &$parent['children'][$i];
        }

        array_splice($parent['children'], $at, 0, array($notice));
        unset($parent);
    }

    return $spots !== array();
}
