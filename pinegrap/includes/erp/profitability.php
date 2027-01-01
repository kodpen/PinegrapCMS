<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Accounting > Profitability: each product's profit by channel (the web
 * store, each marketplace account) over a period, from the order profit rows
 * the general job keeps (includes/erp/order_profit.php), and the settings it
 * is built with: the typed cost rates and the target margin.
 *
 * An order's figures are split over its lines: revenue and every cost by
 * each line's share of the order's gross, except the product cost: a line
 * keeps what its own goods cost (erp_profitability_item_costs()). Every
 * split adds up to the order's figure exactly (erp_allocate()), so the
 * products of a channel add up to the channel and the channels to the
 * period.
 *
 * Only reads the order profit tables; the settings card writes erp_cost_rates
 * and the target margin (config_text), and marks the orders a changed rate
 * applies to so the general job works them out again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

/** The config_text row that keeps the target margin, a percent of revenue without tax. */
const ERP_PROFITABILITY_TARGET = 'erp_profit_target_margin';

/** The most orders one period reads; past it the screen says the figures are cut. */
const ERP_PROFITABILITY_MAX_ORDERS = 20000;

/** Orders read per query for their lines and cost rows. */
const ERP_PROFITABILITY_CHUNK = 500;

/**
 * The figures every row, group and total carries.
 *
 * @return string[]
 */
function erp_profitability_figures()
{
    return array('revenue', 'cost_product', 'cost_payment', 'cost_marketplace', 'cost_shipping', 'cost_other', 'net');
}

/**
 * An order's profit split over its lines. A gift card's line is no sale: it
 * takes no revenue and no goods' cost, and its share of the fees is on a row of
 * no product; a line paid on the customer's behalf goes the same way
 * (erp_profit_mark_on_behalf()). Pure.
 *
 * @param array $profit      erp_order_profit row: order_id, channel, state, revenue, cost_*, net
 * @param array $lines       the order's lines: id, product_id, quantity, weight (the line's gross),
 *                           worth (the line without its tax, by which the revenue is shared), gift_card, costless (erp_profit_mark_costless())
 * @param array $item_costs  order_item_id => what the line's own goods cost (erp_profitability_item_costs())
 * @return array  one row per line: order_id, product_id, channel, state, quantity, the figures
 */
function erp_profitability_split($profit, $lines, $item_costs)
{
    $lines = array_values((array) $lines);

    // An order without lines carries everything on one row of no product.
    if (empty($lines)) {
        $lines = array(array('id' => 0, 'product_id' => 0, 'quantity' => 0, 'weight' => 1));
    }

    $weights = array();
    $all_zero = true;

    foreach ($lines as $index => $line) {
        $weights[$index] = max(0, (int) ($line['weight'] ?? 0));
        $all_zero = $all_zero && ($weights[$index] === 0);
    }

    // Lines of no weight (all free) share evenly.
    if ($all_zero) {
        $weights = array_fill_keys(array_keys($weights), 1);
    }

    $shares = array();

    // A gift card is no sale: the revenue and the goods' cost are the other
    // lines', and the card bears its share of the order's fees alone, on the
    // row of no product. An order of cards alone has nobody else to bear them.
    $cards = array();

    foreach ($lines as $index => $line) {
        if (!empty($line['gift_card'])) {
            $cards[$index] = true;
            $lines[$index] = array('id' => 0, 'product_id' => 0, 'quantity' => 0) + $line;
        }
    }

    $goods = (count($cards) < count($lines)) ? array_diff_key($weights, $cards) : $weights;

    if (array_sum($goods) <= 0) {
        $goods = array_fill_keys(array_keys($goods), 1);
    }

    // The revenue holds no tax, so lines of two tax rates share it by what
    // they are worth without theirs.
    $worth = array();

    foreach ($goods as $index => $weight) {
        $worth[$index] = max(0, (int) ($lines[$index]['worth'] ?? $weight));
    }

    if (array_sum($worth) <= 0) {
        $worth = $goods;
    }

    foreach (array('revenue' => $worth, 'cost_payment' => $weights, 'cost_marketplace' => $weights, 'cost_shipping' => $weights, 'cost_other' => $weights) as $figure => $by) {
        $shares[$figure] = erp_allocate((int) ($profit[$figure] ?? 0), $by);
    }

    // Product cost: a line's own row first, the rest by weight over the lines
    // without one; when every line has its row, a difference to the order's
    // figure (a row written after the profit row) is spread over them all.
    $product_total = (int) ($profit['cost_product'] ?? 0);
    $own = array();
    $rest_weights = array();

    foreach (array_intersect_key($lines, $goods) as $index => $line) {
        $id = (int) ($line['id'] ?? 0);

        if (($id > 0) && array_key_exists($id, (array) $item_costs)) {
            $own[$index] = (int) $item_costs[$id];
        } else {
            $rest_weights[$index] = $goods[$index];
        }
    }

    $product = array_fill_keys(array_keys($weights), 0);
    $left = $product_total - array_sum($own);

    foreach ($own as $index => $amount) {
        $product[$index] = $amount;
    }

    if (!empty($rest_weights)) {
        if (array_sum($rest_weights) <= 0) {
            $rest_weights = array_fill_keys(array_keys($rest_weights), 1);
        }

        foreach (erp_allocate($left, $rest_weights) as $index => $amount) {
            $product[$index] += $amount;
        }
    } elseif ($left !== 0) {
        foreach (erp_allocate($left, $goods) as $index => $amount) {
            $product[$index] += $amount;
        }
    }

    $shares['cost_product'] = $product;
    $out = array();
    // An order is incomplete by its lines without a cost: the ones beside
    // them, with a cost row of their own or costing nothing, are not. With no
    // line but such ones, something else is missing and all of them are.
    $costless = array_filter(array_intersect_key($lines, $rest_weights), function ($line) {
        return !empty($line['costless']);
    });
    $known = $own + $costless;
    $incomplete = ((string) ($profit['state'] ?? '') === 'incomplete') && (count($rest_weights) > count($costless));

    foreach ($lines as $index => $line) {
        $row = array(
            'order_id' => (int) ($profit['order_id'] ?? 0),
            'product_id' => (int) ($line['product_id'] ?? 0),
            'channel' => (string) ($profit['channel'] ?? 'web'),
            'state' => ($incomplete && isset($known[$index])) ? 'final' : (string) ($profit['state'] ?? 'final'),
            'quantity' => $line['quantity'] ?? 0,
        );

        foreach (array('revenue', 'cost_product', 'cost_payment', 'cost_marketplace', 'cost_shipping', 'cost_other') as $figure) {
            $row[$figure] = (int) ($shares[$figure][$index] ?? 0);
        }

        // A card that bears nothing has no row.
        if (isset($cards[$index]) && !array_filter(array_intersect_key($row, $shares))) {
            continue;
        }

        $row['net'] = $row['revenue'] - $row['cost_product'] - $row['cost_payment'] - $row['cost_marketplace']
            - $row['cost_shipping'] - $row['cost_other'];
        $out[] = $row;
    }

    return $out;
}

/**
 * A blank group of figures.
 *
 * @return array
 */
function erp_profitability_blank()
{
    return array_fill_keys(erp_profitability_figures(), 0) + array('orders' => 0, 'units' => 0.0, 'estimate' => 0, 'incomplete' => 0, 'margin' => null);
}

/**
 * The split rows grouped by product and channel, the most profitable first.
 * Pure.
 *
 * @param array $rows  erp_profitability_split() rows
 * @return array  list of groups: product_id, channel, orders, units, the figures,
 *                margin, estimate and incomplete (orders in that state)
 */
function erp_profitability_group($rows)
{
    $groups = array();
    $seen = array();

    foreach ((array) $rows as $row) {
        $key = (int) $row['product_id'] . '|' . (string) $row['channel'];

        if (!isset($groups[$key])) {
            $groups[$key] = array('product_id' => (int) $row['product_id'], 'channel' => (string) $row['channel']) + erp_profitability_blank();
        }

        foreach (erp_profitability_figures() as $figure) {
            $groups[$key][$figure] += (int) $row[$figure];
        }

        $groups[$key]['units'] += (float) $row['quantity'];
        $order_key = $key . '|' . (int) $row['order_id'];

        // An order with two lines of one product counts once.
        if (!isset($seen[$order_key])) {
            $seen[$order_key] = true;
            $groups[$key]['orders']++;

            if ((string) $row['state'] === 'estimate') {
                $groups[$key]['estimate']++;
            } elseif ((string) $row['state'] === 'incomplete') {
                $groups[$key]['incomplete']++;
            }
        }
    }

    foreach ($groups as $key => $group) {
        $groups[$key]['margin'] = erp_order_profit_margin($group['net'], $group['revenue']);
    }

    $groups = array_values($groups);

    usort($groups, function ($a, $b) {
        if ($a['net'] !== $b['net']) {
            return ($a['net'] < $b['net']) ? 1 : -1;
        }

        return strcmp($a['product_id'] . '|' . $a['channel'], $b['product_id'] . '|' . $b['channel']);
    });

    return $groups;
}

/**
 * The groups added up per channel and in all. Pure.
 *
 * The orders, estimate and incomplete counts are the groups' sums: an order
 * of two products counts in each. The screen prints the period's orders from
 * erp_profitability_report()'s own count.
 *
 * @param array $groups  erp_profitability_group()
 * @return array ['channels' => channel => figures (by net, highest first), 'all' => figures]
 */
function erp_profitability_totals($groups)
{
    $channels = array();
    $all = erp_profitability_blank();

    foreach ((array) $groups as $group) {
        $channel = (string) $group['channel'];

        if (!isset($channels[$channel])) {
            $channels[$channel] = erp_profitability_blank();
        }

        foreach (array_merge(erp_profitability_figures(), array('orders', 'estimate', 'incomplete')) as $figure) {
            $channels[$channel][$figure] += (int) $group[$figure];
            $all[$figure] += (int) $group[$figure];
        }

        $channels[$channel]['units'] += (float) $group['units'];
        $all['units'] += (float) $group['units'];
    }

    foreach ($channels as $channel => $figures) {
        $channels[$channel]['margin'] = erp_order_profit_margin($figures['net'], $figures['revenue']);
    }

    $all['margin'] = erp_order_profit_margin($all['net'], $all['revenue']);

    uksort($channels, function ($a, $b) use ($channels) {
        if ($channels[$a]['net'] !== $channels[$b]['net']) {
            return ($channels[$a]['net'] < $channels[$b]['net']) ? 1 : -1;
        }

        return strcmp((string) $a, (string) $b);
    });

    return array('channels' => $channels, 'all' => $all);
}

/**
 * Each row's figures as they are printed (erp_order_profit_whole()). Pure.
 *
 * @param array[] $rows  groups, or the totals by channel
 * @param int     $unit
 * @return array[]
 */
function erp_profitability_whole($rows, $unit)
{
    foreach ((array) $rows as $key => $row) {
        $rows[$key] = erp_order_profit_whole($row, $unit);
    }

    return $rows;
}

/**
 * A channel's name: the web store, or a marketplace account by its name.
 *
 * @param string $channel   web, or marketplace:<account id>
 * @param array  $accounts  account id => name
 * @return string  plain text
 */
function erp_profitability_channel_label($channel, $accounts)
{
    $channel = (string) $channel;

    if (preg_match('/^marketplace:(\d+)$/', $channel, $match)) {
        $id = (int) $match[1];
        $name = trim((string) (((array) $accounts)[$id] ?? ''));

        return ($name !== '') ? $name : lang(array('string' => 'Marketplace account #{var:1}', 'vars' => $id));
    }

    return lang('Web store');
}

/**
 * The channel filter as asked: '' (all), web or marketplace:<id>. Pure.
 *
 * @param mixed $asked
 * @return string
 */
function erp_profitability_channel_in($asked)
{
    if (!is_string($asked)) {
        return '';
    }

    return (($asked === 'web') || (preg_match('/^marketplace:[1-9]\d{0,9}$/', $asked) === 1)) ? $asked : '';
}

/**
 * The channel filter's choices: all, the web store, each marketplace account,
 * and the channel shown when it is none of them (an account removed since,
 * reached from its row in the By channel table), so the filter never reads
 * "All channels" over one channel's figures. Pure.
 *
 * @param string $channel   erp_profitability_channel_in()
 * @param array  $accounts  account id => name
 * @return array  channel key => plain-text name
 */
function erp_profitability_channel_choices($channel, $accounts)
{
    $choices = array('' => lang('All channels'), 'web' => erp_profitability_channel_label('web', $accounts));

    foreach ((array) $accounts as $id => $name) {
        $choices['marketplace:' . (int) $id] = erp_profitability_channel_label('marketplace:' . (int) $id, $accounts);
    }

    $channel = (string) $channel;

    if (($channel !== '') && !isset($choices[$channel])) {
        $choices[$channel] = erp_profitability_channel_label($channel, $accounts);
    }

    return $choices;
}

/**
 * The address query of the period and channel shown, so a redirect or a
 * link keeps them: the period as dates, the channel left out for all. Pure.
 *
 * @param array  $period   erp_profit_period(): from, to
 * @param string $channel  '' for all, web or marketplace:<id>
 * @return array
 */
function erp_profitability_query($period, $channel)
{
    $query = array('range' => 'dates', 'from' => (string) $period['from'], 'to' => (string) $period['to']);

    if ((string) $channel !== '') {
        $query['channel'] = (string) $channel;
    }

    return $query;
}

/**
 * The name of a rate row on the settings card, for the message about a value
 * typed in it; a key no longer listed is named as the card names it. Pure.
 *
 * @param array  $rows  erp_profitability_rate_rows()
 * @param string $kind  payment, shipping, marketplace
 * @param string $key
 * @return string  plain text, '' for an unknown kind
 */
function erp_profitability_rate_label($rows, $kind, $key)
{
    if (!in_array($kind, array('payment', 'shipping', 'marketplace'), true)) {
        return '';
    }

    foreach ((array) ($rows[$kind] ?? array()) as $row) {
        if ((string) $row['key'] === (string) $key) {
            return (string) $row['label'];
        }
    }

    return ($kind === 'payment') ? (string) $key : '#' . $key;
}

/**
 * A typed number with a point or a comma as its decimal sign and at most
 * $places decimals, as a string with a point; null when it is not one. Pure.
 *
 * @param string $text
 * @param int    $places
 * @return string|null
 */
function erp_profitability_number_in($text, $places)
{
    $text = str_replace(',', '.', trim((string) $text));

    return (preg_match('/^\d{1,9}(\.\d{1,' . (int) $places . '})?$/', $text) === 1) ? $text : null;
}

/**
 * A typed rate as the settings card sends it: a percent (0 to 100, three
 * decimals) and a fixed amount in the base currency. Both empty removes the
 * rate. Pure.
 *
 * @param string $percent
 * @param string $fixed
 * @return array ['error' => '' or the reason, 'empty' => bool, 'percent' => float, 'fixed' => int minor units]
 */
function erp_profitability_rate_in($percent, $fixed)
{
    $percent = trim((string) $percent);
    $fixed = trim((string) $fixed);
    $out = array('error' => '', 'empty' => false, 'percent' => 0.0, 'fixed' => 0);

    if (($percent === '') && ($fixed === '')) {
        $out['empty'] = true;

        return $out;
    }

    if ($percent !== '') {
        $number = erp_profitability_number_in($percent, 3);

        if (($number === null) || ((float) $number > 100)) {
            $out['error'] = lang('Enter a percent from 0 to 100, with at most three decimals.');

            return $out;
        }

        $out['percent'] = (float) $number;
    }

    if ($fixed !== '') {
        if ((strpos($fixed, '-') !== false) || !erp_amount_text_valid($fixed)) {
            $out['error'] = lang('Enter the fixed part as an amount of 0 or more.');

            return $out;
        }

        $kurus = erp_kurus($fixed);

        if (!is_int($kurus) || ($kurus > 100000000000)) {
            $out['error'] = lang('Enter the fixed part as an amount of 0 or more.');

            return $out;
        }

        if (($refusal = pg_money_thousandth_refusal(lang('Fixed part'), $fixed, erp_base_currency())) !== '') {
            $out['error'] = $refusal;

            return $out;
        }

        $out['fixed'] = $kurus;
    }

    return $out;
}

/**
 * The target margin as typed: '' for none, else a percent from 0 to below
 * 100 with at most one decimal, written with a point. Pure.
 *
 * @param string $text
 * @return array ['error' => '' or the reason, 'value' => string]
 */
function erp_profitability_target_in($text)
{
    $text = trim((string) $text);

    if ($text === '') {
        return array('error' => '', 'value' => '');
    }

    $number = erp_profitability_number_in($text, 1);

    if (($number === null) || ((float) $number >= 100)) {
        return array('error' => lang('Enter the target margin as a percent from 0 to 99.9, with at most one decimal.'), 'value' => '');
    }

    // 30.0 is written 30, 07 is written 7.
    return array('error' => '', 'value' => (string) (0 + (float) $number));
}

/**
 * Whether a margin is under the target. Pure.
 *
 * @param float|string|null $margin
 * @param float|null        $target
 * @return bool
 */
function erp_profitability_below_target($margin, $target)
{
    return ($margin !== null) && ($target !== null) && ((float) $margin < (float) $target);
}

/**
 * The target margin set on the settings card, or null when none is.
 *
 * @return float|null
 */
function erp_profitability_target()
{
    $value = pg_config_text(ERP_PROFITABILITY_TARGET);

    return ($value === '') ? null : (float) $value;
}

/**
 * The marketplace accounts by id, for the channel names.
 *
 * @return array  id => name
 */
function erp_profitability_accounts()
{
    $accounts = array();

    if (pg_schema_has('marketplace_accounts')) {
        foreach ((array) db_items("SELECT id, provider, name FROM marketplace_accounts ORDER BY id ASC") as $row) {
            $name = trim((string) $row['name']);
            $accounts[(int) $row['id']] = ($name !== '') ? $name : ucfirst((string) $row['provider']);
        }
    }

    return $accounts;
}

/**
 * The rows of the settings card: each payment method orders were paid with,
 * each shipping method and each marketplace account, with the rate typed for
 * it. A rate kept for a method no longer listed is shown too, so it can be
 * removed.
 *
 * @return array  kind => list of ['key', 'label', 'percent', 'fixed', 'set']
 */
function erp_profitability_rate_rows()
{
    $rates = erp_order_profit_rates();
    $rows = array('payment' => array(), 'shipping' => array(), 'marketplace' => array());

    $payment = array();

    foreach ((array) db_values("SELECT DISTINCT payment_method FROM orders WHERE payment_method <> '' ORDER BY payment_method ASC LIMIT 50") as $method) {
        $payment[(string) $method] = (string) $method;
    }

    $shipping = array();

    if (pg_schema_has('shipping_methods')) {
        foreach ((array) db_items("SELECT id, name FROM shipping_methods ORDER BY name ASC, id ASC") as $method) {
            $shipping[(string) (int) $method['id']] = (string) $method['name'];
        }
    }

    $marketplace = array();

    foreach (erp_profitability_accounts() as $id => $name) {
        $marketplace[(string) $id] = $name;
    }

    foreach (array('payment' => $payment, 'shipping' => $shipping, 'marketplace' => $marketplace) as $kind => $labels) {
        foreach ((array) $rates[$kind] as $key => $rate) {
            if (!isset($labels[(string) $key])) {
                $labels[(string) $key] = ($kind === 'payment') ? (string) $key : '#' . $key;
            }
        }

        foreach ($labels as $key => $label) {
            $rate = $rates[$kind][(string) $key] ?? null;
            $rows[$kind][] = array(
                'key' => (string) $key,
                'label' => $label,
                'percent' => ($rate === null) ? '' : erp_decimal_text((float) $rate['percent']),
                'fixed' => (($rate === null) || ((int) $rate['fixed'] === 0)) ? '' : erp_money_input((int) $rate['fixed'], erp_base_currency()),
                'set' => ($rate !== null),
            );
        }
    }

    return $rows;
}

/**
 * Whether a rate as sent differs from the one kept. Pure.
 *
 * @param array|null $before  erp_order_profit_rates() entry: percent, fixed; null for none
 * @param array      $sent    erp_profitability_rate_in()
 * @return bool
 */
function erp_profitability_rate_changed($before, $sent)
{
    if ($before === null) {
        return empty($sent['empty']);
    }

    return !empty($sent['empty'])
        || (round((float) $before['percent'], 3) !== round((float) $sent['percent'], 3))
        || ((int) $before['fixed'] !== (int) $sent['fixed']);
}

/**
 * Mark the computed orders a rate applies to, so the general job works them
 * out again: its recheck compares only the order's own figures, never the
 * rates. A shop order paid with the method, an order with a recipient on the
 * shipping method, an order of the marketplace account.
 *
 * @param string $kind  payment, shipping, marketplace
 * @param string $key   the rate's key
 * @return bool
 */
function erp_profitability_mark_rate($kind, $key)
{
    if ($kind === 'payment') {
        $result = db_q("UPDATE erp_order_profit INNER JOIN orders ON orders.id = erp_order_profit.order_id
            SET erp_order_profit.stale = 1
            WHERE orders.payment_method = ? AND erp_order_profit.channel = 'web'", array((string) $key));
    } elseif ($kind === 'shipping') {
        $result = db_q("UPDATE erp_order_profit SET stale = 1
            WHERE order_id IN (SELECT order_id FROM ship_tos WHERE shipping_method_id = ?)", array((int) $key));
    } else {
        $result = db_q("UPDATE erp_order_profit SET stale = 1 WHERE channel = ?", array('marketplace:' . (int) $key));
    }

    return $result !== false;
}

/**
 * Save the settings card: every rate it sent and the target margin. Nothing
 * is written when one field is refused.
 *
 * @param array $post     rate[<kind>][<n>][key|percent|fixed], target_margin
 * @param int   $user_id
 * @return array ['success' => bool, 'error' => string, 'field' => string]
 */
function erp_profitability_settings_save($post, $user_id)
{
    $writes = array();

    foreach (array('payment', 'shipping', 'marketplace') as $kind) {
        $sent = $post['rate'][$kind] ?? array();

        if (!is_array($sent)) {
            continue;
        }

        foreach ($sent as $index => $row) {
            if (!is_array($row) || !is_string($row['key'] ?? null)) {
                continue;
            }

            $key = (string) $row['key'];

            if (($key === '') || (mb_strlen($key) > 100) || (($kind !== 'payment') && (preg_match('/^[1-9]\d{0,9}$/', $key) !== 1))) {
                continue;
            }

            $rate = erp_profitability_rate_in(is_string($row['percent'] ?? null) ? $row['percent'] : '', is_string($row['fixed'] ?? null) ? $row['fixed'] : '');

            if ($rate['error'] !== '') {
                return array('success' => false, 'error' => $rate['error'], 'field' => 'rate_' . $kind . '_' . (int) $index,
                    'kind' => $kind, 'key' => $key);
            }

            $writes[] = array('kind' => $kind, 'key' => $key) + $rate;
        }
    }

    $target = erp_profitability_target_in(is_string($post['target_margin'] ?? null) ? $post['target_margin'] : '');

    if ($target['error'] !== '') {
        return array('success' => false, 'error' => $target['error'], 'field' => 'target_margin');
    }

    $now = time();
    $old = erp_order_profit_rates();

    foreach ($writes as $write) {
        $before = $old[$write['kind']][$write['key']] ?? null;

        if (!erp_profitability_rate_changed($before, $write)) {
            continue;
        }

        $ok = $write['empty']
            ? db_q("DELETE FROM erp_cost_rates WHERE kind = ? AND rate_key = ?", array($write['kind'], $write['key']))
            : db_q("INSERT INTO erp_cost_rates (kind, rate_key, percent, fixed, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE percent = VALUES(percent), fixed = VALUES(fixed), updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)",
                array($write['kind'], $write['key'], number_format($write['percent'], 3, '.', ''), (int) $write['fixed'], (int) $user_id, $now));

        if (($ok === false) || !erp_profitability_mark_rate($write['kind'], $write['key'])) {
            return array('success' => false, 'error' => lang('The settings could not be saved.'), 'field' => '');
        }
    }

    if (!pg_config_text_save(ERP_PROFITABILITY_TARGET, $target['value']) && ($target['value'] !== '')) {
        return array('success' => false, 'error' => lang('The settings could not be saved.'), 'field' => 'target_margin');
    }

    return array('success' => true, 'error' => '', 'field' => '');
}

/**
 * Counts an order in its channel. One of gift cards alone has no row and is no
 * sale to count. Pure.
 *
 * @param array $channel_orders  channel => orders so far
 * @param array $order_rows      the order's rows, erp_profitability_split()
 * @return array  channel => orders
 */
function erp_profitability_count_order(array $channel_orders, array $order_rows)
{
    if ($order_rows) {
        $channel = (string) reset($order_rows)['channel'];
        $channel_orders[$channel] = ($channel_orders[$channel] ?? 0) + 1;
    }

    return $channel_orders;
}

/**
 * The period's profit by product and channel, read from the order profit
 * rows of the orders placed in it, in the base currency.
 *
 * @param string $from     Y-m-d
 * @param string $to       Y-m-d
 * @param string   $channel  '' for all, web or marketplace:<id>
 * @param int|null $unit     what the figures are rounded to, 1 for exact ones;
 *                           the base currency's smallest unit when null
 * @return array ['groups', 'totals', 'orders', 'channel_orders' => channel => orders, 'on_behalf' => the orders with a line paid on the customer's
 *                behalf (count) and what they took for such lines (invoiced), 'capped', 'products' => id => [title, sku],
 *                'uncomputed' => finished orders of the period with no profit row yet]
 */
function erp_profitability_report($from, $to, $channel = '', $unit = null)
{
    $unit = ($unit === null) ? erp_home_unit() : (int) $unit;
    $start = (int) strtotime($from . ' 00:00:00');
    $end = (int) strtotime($to . ' 00:00:00 +1 day');

    $profits = (array) db_items("SELECT erp_order_profit.order_id, erp_order_profit.order_date, erp_order_profit.channel,
            erp_order_profit.state,
            erp_order_profit.revenue, erp_order_profit.cost_product, erp_order_profit.cost_payment,
            erp_order_profit.cost_marketplace, erp_order_profit.cost_shipping, erp_order_profit.cost_other,
            erp_order_profit.net" . pg_order_card_rate_select_sql('profit_order') . "
        " . erp_profitability_profit_from($start, $end, $channel) . "
        ORDER BY erp_order_profit.order_date ASC, erp_order_profit.order_id ASC
        LIMIT " . (ERP_PROFITABILITY_MAX_ORDERS + 1));

    $capped = count($profits) > ERP_PROFITABILITY_MAX_ORDERS;

    if ($capped) {
        array_pop($profits);
    }

    $rows = array();
    $product_ids = array();
    $paid_on = array();
    $channel_orders = array();

    foreach (array_chunk($profits, ERP_PROFITABILITY_CHUNK) as $chunk) {
        $ids = array();
        $dates = array();
        $orders = array_column($chunk, null, 'order_id');

        foreach ($chunk as $profit) {
            $ids[] = (int) $profit['order_id'];
            $dates[(int) $profit['order_id']] = (int) $profit['order_date'];
        }

        $items = array();

        foreach (erp_profit_mark_costless(erp_profit_mark_on_behalf(erp_profit_mark_gift_cards(db_items("SELECT order_items.id, order_items.order_id, order_items.product_id, order_items.quantity,
                order_items.price, order_items.tax_total, order_items.recurring_payment_period,
                order_items.recurring_start_date, products.start AS product_start" . pg_line_include_tax_select_sql() . "
            FROM order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id IN (" . implode(',', $ids) . ") AND order_items.saved_for_later = 0
            ORDER BY order_items.id ASC")), null, true)) as $item) {
            $items[(int) $item['order_id']][] = $item;

            if ($item['on_behalf']) {
                $paid_on[(int) $item['order_id']] = true;
            }
        }

        $lines = array();

        foreach ($items as $order_id => $order_items) {
            $lines[$order_id] = erp_profitability_lines($dates[$order_id] ?? 0, $order_items);

            foreach ($lines[$order_id] as $line) {
                $product_ids[$line['product_id']] = true;
            }
        }

        $item_costs = erp_profitability_item_costs($orders, $lines);
        $lines = erp_profitability_orders_sold_lines($lines);

        foreach ($chunk as $profit) {
            $order_id = (int) $profit['order_id'];

            $order_rows = erp_profitability_split(erp_order_profit_in_base($profit), $lines[$order_id] ?? array(), $item_costs[$order_id] ?? array());

            $channel_orders = erp_profitability_count_order($channel_orders, $order_rows);

            foreach ($order_rows as $row) {
                $rows[] = $row;
            }
        }
    }

    $groups = erp_profitability_group($rows);
    $totals = erp_profitability_totals($groups);
    unset($rows);

    $products = array();
    $ids = array_filter(array_map('intval', array_keys($product_ids)));

    foreach (array_chunk($ids, ERP_PROFITABILITY_CHUNK) as $chunk) {
        foreach ((array) db_items("SELECT id, name, short_description FROM products WHERE id IN (" . implode(',', $chunk) . ")") as $product) {
            $title = trim((string) $product['short_description']);
            $sku = trim((string) $product['name']);
            $products[(int) $product['id']] = array('title' => ($title !== '') ? $title : $sku, 'sku' => $sku);
        }
    }

    $uncomputed = (int) db_value("SELECT COUNT(*) FROM orders
        LEFT JOIN erp_order_profit ON erp_order_profit.order_id = orders.id
        WHERE erp_order_profit.order_id IS NULL
            AND orders.status IN ('" . implode("','", array_map('e', erp_order_billable_statuses())) . "')
            AND orders.order_date >= '" . $start . "' AND orders.order_date < '" . $end . "'");

    return array(
        'from' => $from,
        'to' => $to,
        'channel' => $channel,
        'groups' => erp_profitability_whole($groups, $unit),
        'totals' => array(
            'channels' => erp_profitability_whole($totals['channels'], $unit),
            'all' => erp_order_profit_whole($totals['all'], $unit),
        ),
        'orders' => array_sum($channel_orders),
        'channel_orders' => $channel_orders,
        'on_behalf' => array('count' => count($paid_on),
            'invoiced' => erp_order_profit_whole(array('revenue' => $paid_on ? erp_profit_on_behalf_orders(array_keys($paid_on)) : 0), $unit)['revenue']),
        'capped' => $capped,
        'products' => $products,
        'uncomputed' => ($channel === '') ? $uncomputed : 0,
    );
}

/**
 * An order's lines as erp_profitability_split() takes them: only the lines
 * charged with the order (erp_order_charged_items()), as the pass costs
 * them, so a recurring line that starts later takes no share of the revenue.
 * Pure.
 *
 * @param int       $order_date     Unix time the order was placed
 * @param array     $items          order_items rows: id, product_id, quantity, price, tax_total,
 *                                  recurring_payment_period, recurring_start_date, product_start, gift_card,
 *                                  costless
 * @param bool|null $clearcommerce  See erp_order_charged_items()
 * @return array  list of id, product_id, quantity, weight (the line's gross), worth (the same without its tax) on a
 *                line that bears tax, gift_card on a gift card's line,
 *                costless on the line of a product that costs nothing without a cost
 */
function erp_profitability_lines($order_date, $items, $clearcommerce = null)
{
    $lines = array();

    foreach (erp_order_charged_items(array('order_date' => (int) $order_date), (array) $items, $clearcommerce) as $item) {
        $gross = erp_order_profit_line_gross($item);
        $tax = (int) ($item['tax_total'] ?? 0);
        $lines[] = array(
            'id' => (int) $item['id'],
            'product_id' => (int) $item['product_id'],
            'quantity' => (float) $item['quantity'],
            'weight' => $gross,
        ) + (($tax !== 0) ? array('worth' => max(0, $gross - $tax)) : array())
            + (!empty($item['gift_card']) ? array('gift_card' => true) : array())
            + (!empty($item['costless']) ? array('costless' => true) : array());
    }

    return $lines;
}

/**
 * Lines worth what their own share of the order discount leaves of them. Pure.
 *
 * @param array $lines      erp_profitability_lines()
 * @param int[] $amounts    order_item_id => the line as it was priced
 * @param int[] $discounts  order_item_id => what came off it (pg_order_discount_shares())
 * @return array  the lines, worth on each that has an amount
 */
function erp_profitability_lines_discounted($lines, $amounts, $discounts)
{
    foreach ($lines as $index => $line) {
        $id = (int) $line['id'];

        if (isset($amounts[$id])) {
            $worth = (int) ($line['worth'] ?? $line['weight']);
            $lines[$index]['worth'] = ($amounts[$id] > 0)
                ? (int) round($worth * max(0, $amounts[$id] - (int) ($discounts[$id] ?? 0)) / $amounts[$id]) : 0;
        }
    }

    return $lines;
}

/**
 * The orders' lines after the order discount, where it does not take the same
 * part off each: a donation is left whole, and a marketplace says which line
 * its discount is for. Shared as the order's invoice shares it
 * (erp_order_lines()); any other order's lines stay as they are, since a part
 * equal on all changes no share.
 *
 * @param array $lines  order_id => erp_profitability_lines()
 * @return array
 */
function erp_profitability_orders_discounted($lines)
{
    $ids = array_filter(array_map('intval', array_keys((array) $lines)));
    $discounts = empty($ids) ? array() : array_column((array) db_items("SELECT id, discount FROM orders
        WHERE id IN (" . implode(',', $ids) . ") AND discount > 0"), 'discount', 'id');

    if (!$discounts) {
        return $lines;
    }

    $held = pg_order_line_discounts(array_keys($discounts));
    $priced = array();
    $uneven = $held;

    foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.price, order_items.quantity, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id IN (" . implode(',', array_keys($discounts)) . ")
        ORDER BY order_items.id ASC") as $item) {
        $donation = ((string) $item['selection_type'] === 'donation');
        $priced[(int) $item['order_id']][(int) $item['id']] = array('amount' => (int) $item['price'] * max(1, (int) $item['quantity']), 'donation' => $donation);

        if ($donation) {
            $uneven[(int) $item['order_id']] = true;
        }
    }

    foreach (array_keys($uneven) as $order_id) {
        // The lines charged with the order alone bear its discount.
        $shared = pg_order_discount_order_lines(array_intersect_key($priced[$order_id] ?? array(), array_flip(array_column($lines[$order_id], 'id'))),
            $order_id, $held[$order_id] ?? array());
        $lines[$order_id] = erp_profitability_lines_discounted($lines[$order_id], array_map(function ($line) {
            return $line['amount'];
        }, $shared), pg_order_discount_shares((int) $discounts[$order_id], $shared));
    }

    return $lines;
}

/**
 * What each line's goods cost on an order whose product cost is its invoice's:
 * the invoice's cost by product goes to the lines of that product, by their
 * pieces when it stands on several. A line without goods is left out, and so
 * is a gift card, which is no sale. Pure.
 *
 * @param array $lines  erp_profitability_lines()
 * @param array $costs  product_id => what the invoice's goods of it cost
 * @return array  order_item_id => cost
 */
function erp_profitability_invoice_costs($lines, $costs)
{
    $pieces = array();

    foreach ((array) $lines as $line) {
        if (empty($line['gift_card']) && isset($costs[(int) $line['product_id']])) {
            $pieces[(int) $line['product_id']][(int) $line['id']] = max(0, (int) round((float) $line['quantity'] * 1000));
        }
    }

    $out = array();

    foreach ($pieces as $product_id => $weights) {
        if (array_sum($weights) <= 0) {
            $weights = array_fill_keys(array_keys($weights), 1);
        }

        $out += erp_allocate((int) $costs[$product_id], $weights);
    }

    ksort($out);

    return $out;
}

/**
 * The lines' costs less what their units given back before they were sent, and
 * those a return invoice took back, cost (the unsent:<order_item_id> and
 * returned:<order_item_id> rows, below zero). Pure.
 *
 * @param array $costs   order_item_id => cost
 * @param array $unsent  order_item_id => amount below zero
 * @return array  order_item_id => cost
 */
function erp_profitability_unsent_costs($costs, $unsent)
{
    foreach (array_intersect_key((array) $unsent, (array) $costs) as $id => $amount) {
        $costs[$id] = max(0, $costs[$id] + $amount);
    }

    return $costs;
}

/**
 * An order's lines without the units given back before they were sent or taken
 * back by a return invoice: they were no sale, so they take no revenue, bear no
 * fee and are not counted. When nothing of the order is left its lines stay
 * with no unit, to carry its fees. Pure.
 *
 * @param array $lines   erp_profitability_lines()
 * @param array $unsent  order_item_id => units
 * @return array
 */
function erp_profitability_sold_lines($lines, $unsent)
{
    $left = array();

    foreach ((array) $lines as $line) {
        $quantity = (float) $line['quantity'];
        $sold = $quantity - (float) ($unsent[(int) $line['id']] ?? 0);

        if (!isset($unsent[(int) $line['id']]) || ($quantity <= 0)) {
            $left[] = $line;
        } elseif ($sold > 0) {
            $left[] = array('quantity' => $sold, 'weight' => (int) round($line['weight'] * $sold / $quantity))
                + (isset($line['worth']) ? array('worth' => (int) round($line['worth'] * $sold / $quantity)) : array()) + $line;
        }
    }

    if (empty($left)) {
        foreach ((array) $lines as $line) {
            $left[] = array('quantity' => 0.0) + $line;
        }
    }

    return $left;
}

/**
 * erp_profitability_sold_lines() of stored orders, each line after its share
 * of the order discount (erp_profitability_orders_discounted()).
 *
 * @param array $lines  order_id => erp_profitability_lines()
 * @return array  the same, without the units that were no sale
 */
function erp_profitability_orders_sold_lines($lines)
{
    $ids = array_filter(array_map('intval', array_keys((array) $lines)));

    if (empty($ids)) {
        return $lines;
    }

    $lines = erp_profitability_orders_discounted($lines);
    $orders = erp_order_profit_with_returns(erp_order_profit_with_unsent(db_items("SELECT id, " . erp_profit_given_back_sql() . " AS refunded_amount, erp_invoice_id"
        . (pg_schema_has('orders', 'follows_kind') ? ', follows_kind' : '') . pg_order_card_rate_select_sql() . " FROM orders
        WHERE id IN (" . implode(',', $ids) . ") AND (" . erp_profit_given_back_sql() . " > 0 OR erp_invoice_id > 0 OR " . erp_order_sent_again_sql('orders') . ")")));
    $returns = erp_order_profit_returns_read($orders, $lines);

    foreach ($orders as $order) {
        $order_id = (int) $order['id'];
        $gone = $order['unsent'];

        foreach (erp_order_profit_returned_units($returns[$order_id] ?? null, $gone) as $line_id => $back) {
            $gone[$line_id] = ($gone[$line_id] ?? 0) + $back['units'];
        }

        $lines[$order_id] = erp_profitability_sold_lines($lines[$order_id], $gone);
    }

    return $lines;
}

/**
 * What the goods of each order line cost, in the base currency: the line's
 * own cost row (item:<order_item_id>), or on an invoiced order, whose product
 * cost is one row (invoice:<id>), the stock moves of the invoice's lines. The
 * moves of a bundle are its parts', so the invoice line says what was sold, and
 * of an invoice of several orders whose it was: one that names no order is its
 * only order's.
 *
 * @param array $orders  order_id => the row its rate is read from (pg_order_card_rate_select_sql())
 * @param array $lines   order_id => erp_profitability_lines()
 * @return array  order_id => order_item_id => cost
 */
function erp_profitability_item_costs($orders, $lines)
{
    $ids = array_filter(array_map('intval', array_keys((array) $orders)));

    if (empty($ids)) {
        return array();
    }

    $item_costs = array();
    $invoices = array();
    $unsent = array();

    foreach ((array) db_items("SELECT order_id, source_ref, amount FROM erp_order_costs
        WHERE order_id IN (" . implode(',', $ids) . ") AND kind = 'product'
            AND (source_ref LIKE 'item:%' OR source_ref LIKE 'invoice:%' OR source_ref LIKE 'unsent:%'
                OR source_ref LIKE 'returned:%')") as $cost) {
        $order_id = (int) $cost['order_id'];
        list($of, $id) = explode(':', (string) $cost['source_ref'], 2);

        if ($of === 'invoice') {
            $invoices[$order_id] = (int) $id;
        } elseif (($of === 'unsent') || ($of === 'returned')) {
            $unsent[$order_id][(int) $id] = ($unsent[$order_id][(int) $id] ?? 0) + pg_order_base_amount((int) $cost['amount'], $orders[$order_id]);
        } else {
            $item_costs[$order_id][(int) $id] = pg_order_base_amount((int) $cost['amount'], $orders[$order_id]);
        }
    }

    foreach (array_diff_key($unsent, $invoices) as $order_id => $costs) {
        $item_costs[$order_id] = erp_profitability_unsent_costs($item_costs[$order_id] ?? array(), $costs);
    }

    if (empty($invoices)) {
        return $item_costs;
    }

    $goods = array();
    $line_order = erp_invoice_line_orders_ready() ? 'erp_invoice_items.order_id' : '0';

    foreach ((array) db_items("SELECT erp_stock_moves.invoice_id, " . $line_order . " AS line_order, erp_invoice_items.product_id, SUM(erp_stock_moves.cost_total) AS cost
        FROM erp_stock_moves
        INNER JOIN erp_invoice_items ON erp_invoice_items.id = erp_stock_moves.line_id
        WHERE erp_stock_moves.invoice_id IN (" . implode(',', array_unique($invoices)) . ") AND erp_stock_moves.kind = 'sale'
        GROUP BY erp_stock_moves.invoice_id, line_order, erp_invoice_items.product_id") as $row) {
        $goods[(int) $row['invoice_id']][(int) $row['line_order']][(int) $row['product_id']] = (int) $row['cost'];
    }

    foreach ($invoices as $order_id => $invoice_id) {
        $sold = $goods[$invoice_id][$order_id] ?? array();

        foreach ($goods[$invoice_id][0] ?? array() as $product_id => $cost) {
            $sold[$product_id] = ($sold[$product_id] ?? 0) + $cost;
        }

        $item_costs[$order_id] = erp_profitability_unsent_costs(($item_costs[$order_id] ?? array())
            + erp_profitability_invoice_costs($lines[$order_id] ?? array(), $sold), $unsent[$order_id] ?? array());
    }

    return $item_costs;
}

/**
 * The FROM and WHERE of the profit rows a period reads: orders placed in it
 * that are still finished sales (erp_order_profit_counted_join()), on one
 * channel or all. Pure.
 *
 * @param int    $start    Unix time the period starts
 * @param int    $end      Unix time after its last day
 * @param string $channel  '' for all, web or marketplace:<id>
 * @return string  SQL
 */
function erp_profitability_profit_from($start, $end, $channel)
{
    return "FROM erp_order_profit " . erp_order_profit_counted_join() . "
        WHERE erp_order_profit.order_date >= '" . (int) $start . "' AND erp_order_profit.order_date < '" . (int) $end . "'"
        . (((string) $channel !== '') ? " AND erp_order_profit.channel = '" . e((string) $channel) . "'" : '');
}

/**
 * The key of a product on a channel, as the break-even list and the loss
 * notice keep it. Pure.
 *
 * @param int    $product_id
 * @param string $channel
 * @return string
 */
function erp_profitability_key($product_id, $channel)
{
    return (int) $product_id . '|' . (string) $channel;
}

/**
 * The report narrowed to one product: its groups and their totals. Pure.
 *
 * @param array $report      erp_profitability_report()
 * @param int   $product_id  0 for every product
 * @return array
 */
function erp_profitability_for_product($report, $product_id)
{
    if ((int) $product_id <= 0) {
        return $report;
    }

    $groups = array();

    foreach ((array) $report['groups'] as $group) {
        if ((int) $group['product_id'] === (int) $product_id) {
            $groups[] = $group;
        }
    }

    $report['groups'] = $groups;
    $report['totals'] = erp_profitability_totals($groups);

    return $report;
}

/**
 * Each product's break-even price on each channel it sold on over the last 90
 * days (erp_order_profit_break_even()), at the target margin when one is set.
 *
 * @param string     $today   Y-m-d, the period's last day
 * @param float|null $target  erp_profitability_target()
 * @return array  erp_profitability_key() => erp_order_profit_break_even()
 */
function erp_profitability_break_evens($today, $target)
{
    $report = erp_profitability_report(date('Y-m-d', strtotime($today . ' -89 days')), $today, '', 1);
    $evens = array();

    foreach ($report['groups'] as $group) {
        // Sold while its cost was not known, or a service without one: a cost
        // of 0 would make any price a gain, so it has none.
        if (((int) $group['incomplete'] > 0) || ((int) $group['cost_product'] === 0)) {
            continue;
        }

        $evens[erp_profitability_key($group['product_id'], $group['channel'])] = erp_order_profit_break_even($group, $target, erp_home_unit());
    }

    return $evens;
}

/**
 * A group's product as the screen and the workbook name it.
 *
 * @param array $group     erp_profitability_group() row
 * @param array $products  id => [title, sku]
 * @return array ['title', 'sku']
 */
function erp_profitability_product_name($group, $products)
{
    $id = (int) $group['product_id'];

    if ($id <= 0) {
        return array('title' => lang('Lines without a product'), 'sku' => '');
    }

    return $products[$id] ?? array('title' => lang(array('string' => 'Product #{var:1}', 'vars' => $id)), 'sku' => '');
}

/**
 * The report as a workbook: the channels and the products by channel.
 *
 * @param array  $report    erp_profitability_report()
 * @param array  $accounts  erp_profitability_accounts()
 * @param string $path      Where to write the .xlsx
 * @return bool
 */
function erp_profitability_workbook($report, $accounts, $path)
{
    $base = erp_base_currency();
    $money = function ($label) use ($base) {
        return array('label' => $label . ' (' . $base . ')', 'type' => 'money', 'width' => 16);
    };
    $cost_columns = array(
        $money(lang('Net sales')),
        $money(lang('Product cost')),
        $money(lang('Payment fees')),
        $money(lang('Marketplace deductions')),
        $money(lang('Shipping cost')),
        $money(lang('Other costs')),
        $money(lang('Net profit')),
        array('label' => lang('Margin (%)'), 'type' => 'number', 'width' => 10),
    );
    $figures = function ($row) {
        return array($row['revenue'], $row['cost_product'], $row['cost_payment'], $row['cost_marketplace'],
            $row['cost_shipping'], $row['cost_other'], $row['net'], ($row['margin'] !== null) ? (float) $row['margin'] : '');
    };

    $channel_rows = array();

    foreach ($report['totals']['channels'] as $channel => $row) {
        $channel_rows[] = array_merge(array(erp_profitability_channel_label($channel, $accounts), (float) $row['units']), $figures($row));
    }

    $channel_rows[] = array_merge(array(lang('Total'), (float) $report['totals']['all']['units']), $figures($report['totals']['all']));

    if ((int) ($report['on_behalf']['count'] ?? 0) > 0) {
        $channel_rows[] = array(lang('Paid on the customer\'s behalf') . ' (' . lang('not in net sales') . ')', '', $report['on_behalf']['invoiced']);
    }

    $sheets = array();
    $sheets['channels'] = array('title' => lang('By channel'), 'columns' => array_merge(array(
        array('label' => lang('Channel'), 'type' => 'text', 'width' => 28),
        array('label' => lang('Units'), 'type' => 'number', 'width' => 10),
    ), $cost_columns), 'rows' => $channel_rows);

    $product_rows = array();

    foreach ($report['groups'] as $group) {
        $name = erp_profitability_product_name($group, $report['products']);
        $state = ((int) $group['incomplete'] > 0) ? lang('Incomplete') : (((int) $group['estimate'] > 0) ? lang('Estimated') : '');
        $product_rows[] = array_merge(array(
            (string) $name['sku'],
            (string) $name['title'],
            erp_profitability_channel_label($group['channel'], $accounts),
            (int) $group['orders'],
            (float) $group['units'],
        ), $figures($group), array($state));
    }

    $sheets['products'] = array('title' => lang('By product and channel'), 'columns' => array_merge(array(
        array('label' => lang('Code'), 'type' => 'text', 'width' => 16),
        array('label' => lang('Product'), 'type' => 'text', 'width' => 40),
        array('label' => lang('Channel'), 'type' => 'text', 'width' => 24),
        array('label' => lang('Orders'), 'type' => 'int', 'width' => 8),
        array('label' => lang('Units'), 'type' => 'number', 'width' => 10),
    ), $cost_columns, array(
        array('label' => lang('State'), 'type' => 'text', 'width' => 12),
    )), 'rows' => $product_rows);

    return erp_accountant_write_workbook($sheets, $path);
}
