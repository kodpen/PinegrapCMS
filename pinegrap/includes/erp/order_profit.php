<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order's costs and net profit, in the Accounting module.
 *
 * erp_order_costs keeps an order's cost rows: product, payment, marketplace,
 * shipping and other, each with its source and a reference, so a rerun adds
 * no row. erp_order_profit keeps one row per order: revenue, the costs by
 * kind, net profit, margin and a state (final, estimate, incomplete).
 * erp_cost_rates keeps the typed rates (percent plus fixed) per payment
 * method, shipping method and marketplace account, used when no real figure
 * was recorded.
 *
 * erp_order_profit_compute() is the whole calculation and reads nothing; the
 * pass (erp_order_profit_run(), called by erp_order_profit_job.php) reads an
 * order's figures, computes, and writes the two order tables. It never writes
 * a receipt, a till or bank move, an account move, an invoice settlement or a
 * payout record: a figure becomes an order's cost row and nothing else.
 *
 * Money is integer minor units in the order's own currency (the unit of
 * orders.total); a figure read in another currency is converted before it is
 * written, and a rate is applied only with erp_apply_rate() (money.php). A
 * product's cost and a rate's fixed part are kept in the base currency, so an
 * order charged in another one (orders.charged_currency) takes them at its own
 * rate; the readers bring its figures back (erp_order_profit_in_base()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_returns.php');

/** Orders computed per database read in the pass. */
const ERP_ORDER_PROFIT_BATCH = 100;

/** The config_text row that keeps where the recheck of computed orders stands. */
const ERP_ORDER_PROFIT_CURSOR = 'erp_order_profit_cursor';

/** The config_text row that keeps up to which new cost the pass has looked: "time|product id". */
const ERP_ORDER_PROFIT_COSTS_SEEN = 'erp_order_profit_costs_seen';

/**
 * The config_text row that keeps which currencies had an exchange rate at the
 * pass's last look, as "EUR,GBP"; while the products of new ones are still
 * being gone through, "EUR,GBP|SEK|<last product id>".
 */
const ERP_ORDER_PROFIT_RATES_SEEN = 'erp_order_profit_rates_seen';

/** Products with a new cost looked at per database read. */
const ERP_ORDER_PROFIT_COST_BATCH = 500;

/**
 * Seconds before a look for new costs that the next look reads again: a
 * document writes its cost's time before its transaction is committed.
 */
const ERP_ORDER_PROFIT_COST_OVERLAP = 600;

/**
 * The source_ref of the fee a payment service kept (source gateway): one row
 * per order, as an order is paid once; a second write for it (a repeated
 * checkout) replaces the amount.
 */
const ERP_ORDER_PROFIT_GATEWAY_REF = 'gateway';

/**
 * The first character of a charged-currency order's basis, which no md5 has:
 * it tells that the order's kept product rows are in its own currency. Those
 * written before its charged currency was filled are in the base one.
 */
const ERP_ORDER_PROFIT_CHARGED_BASIS = 'c';

/**
 * The kinds of cost an order has.
 *
 * @return string[]
 */
function erp_order_profit_kinds()
{
    return array('product', 'payment', 'marketplace', 'shipping', 'other');
}

/**
 * The sources the pass itself writes; every other source (gateway, label,
 * marketplace) is recorded by the code that read the real figure and is
 * never removed by the pass.
 *
 * @return string[]
 */
function erp_order_profit_pass_sources()
{
    return array('invoice', 'average', 'bundle', 'supplier', 'rate', 'estimate');
}

/**
 * The sources of the product rows the pass keeps once written, so a later
 * figure never rewrites a line already costed.
 *
 * @return string[]
 */
function erp_order_profit_kept_sources()
{
    return array('average', 'supplier');
}

/**
 * A supplier feed's buy price in minor units of the store's base currency,
 * or 0 when it cannot be known. The buy price is kept net of VAT in the
 * feed's currency; currencies.exchange_rate is units of that currency per
 * base unit. Pure.
 *
 * @param int    $buy       minor units in $currency
 * @param string $currency  '' or the base currency for no conversion
 * @param string $base      the store's base currency
 * @param float  $per_base  units of $currency per base unit, 0 when none
 * @return int
 */
function erp_order_profit_supplier_unit($buy, $currency, $base, $per_base)
{
    $buy = (int) $buy;
    $currency = strtoupper(trim((string) $currency));

    if ($buy <= 0) {
        return 0;
    }

    if (($currency === '') || ($currency === strtoupper(trim((string) $base)))) {
        return $buy;
    }

    return ((float) $per_base > 0) ? erp_to_base($buy, 1 / (float) $per_base) : 0;
}

/**
 * An order's revenue: erp_profit_report()'s rule for an order (total plus the
 * gift card part, less tax; erp_profit_uninvoiced_orders()), less what was
 * refunded without its tax.
 *
 * refunded_amount is money paid back, tax included, while the revenue is
 * without tax: the refund is taken off at the order's own share without tax
 * (revenue / gross), so an order refunded in full comes to 0, not to its tax
 * below zero.
 *
 * The tax inside a shipping charge or a surcharge is not in orders.tax: the
 * order's invoice takes it out of the charge, and it is no revenue either.
 *
 * @param array $order       orders row
 * @param int   $charge_tax  the tax its charges hold (erp_order_profit_charge_tax())
 * @return int
 */
function erp_order_profit_revenue($order, $charge_tax = 0)
{
    $gross = (int) ($order['total'] ?? 0) + (int) ($order['gift_card_discount'] ?? 0);
    $revenue = $gross - (int) ($order['tax'] ?? 0) - (int) $charge_tax;
    $refunded = (int) ($order['refunded_amount'] ?? 0);

    if (($refunded > 0) && ($gross > 0) && ($revenue !== $gross)) {
        $refunded = (int) round(min($refunded, $gross) * $revenue / $gross);
    }

    return $revenue - $refunded;
}

/**
 * The figures of an order the profit is built from, as one hash: the pass
 * computes an order again when it changes. Whether the order holds a donation
 * or a service is one of them, as such a line needs no cost; an order without
 * one has the hash of its orders row alone. A gift card is another, as its line
 * is no sale.
 *
 * @param array $order  orders row, with has_donation and has_service
 *                      (erp_order_profit_with_costless()), has_gift_card
 *                      and on_behalf_items
 *                      (erp_order_profit_with_gift_cards()) and has_charge_tax
 *                      (erp_order_profit_with_charge_tax()), unsent
 *                      (erp_order_profit_with_unsent()) and returns
 *                      (erp_order_profit_with_returns())
 * @return string  32 hex characters
 */
function erp_order_profit_basis($order)
{
    $parts = array();

    foreach (array('status', 'total', 'gift_card_discount', 'tax', 'refunded_amount', 'shipping', 'payment_method', 'erp_invoice_id') as $key) {
        $parts[] = (string) ($order[$key] ?? '');
    }

    if (!empty($order['has_donation'])) {
        $parts[] = 'donation';
    }

    if (!empty($order['has_gift_card'])) {
        $parts[] = 'gift card';

        // Also makes the pass work out again an order from before a refund
        // told its gift card from its goods.
        if ((int) ($order['refunded_amount'] ?? 0) > 0) {
            $parts[] = 'gift card refund';
        }
    }

    // The lines paid on the customer's behalf: marking one more works the order
    // out again.
    if (!empty($order['on_behalf_items'])) {
        $parts[] = 'on behalf ' . implode(',', array_map('intval', (array) $order['on_behalf_items']));

        if ((int) ($order['refunded_amount'] ?? 0) > 0) {
            $parts[] = 'on behalf refund';
        }
    }

    // Also makes the pass work out again an order from before its charges'
    // tax came off.
    if (!empty($order['has_charge_tax'])) {
        $parts[] = 'charge tax';
    }

    if (!empty($order['has_service'])) {
        $parts[] = 'service';
    }

    foreach ((array) ($order['unsent'] ?? array()) as $line_id => $units) {
        $parts[] = 'unsent ' . (int) $line_id . '=' . (int) $units;
    }

    // Also makes the pass work out again an order from before its return
    // invoices came off.
    foreach ((array) ($order['returns'] ?? array()) as $return_id => $total) {
        $parts[] = 'return ' . (int) $return_id . '=' . (int) $total;
    }

    foreach ((array) ($order['returns_kept'] ?? array()) as $part => $units) {
        $parts[] = 'kept ' . $part . '=' . (int) $units;
    }

    $rate = pg_order_card_rate($order, erp_base_currency());

    if ($rate === 1.0) {
        return md5(implode('|', $parts));
    }

    $parts[] = (string) $order['charged_currency'];
    $parts[] = (string) $rate;

    return ERP_ORDER_PROFIT_CHARGED_BASIS . substr(md5(implode('|', $parts)), 1);
}

/**
 * A base-currency cost in the order's own currency. Pure.
 *
 * @param int        $amount  base minor units
 * @param float|null $rate    pg_order_card_rate(): base units per unit of the
 *                            order's currency, 1.0 for a base order, null when not known
 * @param int        $step    pg_currency_minor_step() of the order's currency
 * @return int|null  null when the rate is not known
 */
function erp_order_profit_from_base($amount, $rate, $step = 1)
{
    if ($rate === null) {
        return null;
    }

    return ($rate === 1.0) ? (int) $amount : erp_to_step((int) $amount, 1 / $rate, $step);
}

/**
 * A profit row's figures in the base currency: what every reader shows and
 * adds up. An order charged in another currency keeps them in its own; one
 * whose rate is not known counts 0, as its total does in the store's other
 * sums. The net profit is the converted revenue less the converted costs, so
 * the figures add up on every screen; the margin is a ratio and stays. Pure.
 *
 * @param array       $row   erp_order_profit row with charged_currency and
 *                           charged_rate (pg_order_card_rate_select_sql())
 * @param string|null $base  BASE_CURRENCY_CODE when omitted
 * @return array
 */
function erp_order_profit_in_base($row, $base = null)
{
    if (pg_order_card_rate($row, $base) === 1.0) {
        return $row;
    }

    $row['revenue'] = pg_order_base_amount((int) $row['revenue'], $row, $base);
    $row['net'] = $row['revenue'];

    foreach (erp_order_profit_kinds() as $kind) {
        $row['cost_' . $kind] = pg_order_base_amount((int) $row['cost_' . $kind], $row, $base);
        $row['net'] -= $row['cost_' . $kind];
    }

    return $row;
}

/**
 * A typed rate on an amount: the percent of it plus the fixed part.
 *
 * @param int   $base
 * @param array $rate  ['percent' => float, 'fixed' => int]
 * @return int
 */
function erp_order_profit_rate_amount($base, $rate)
{
    return (int) erp_apply_rate((int) $base, (float) ($rate['percent'] ?? 0)) + (int) ($rate['fixed'] ?? 0);
}

/**
 * A line's amount as charged, tax included: what a marketplace takes its
 * commission on. A line whose price holds its tax was charged its price.
 *
 * @param array $item  order_items row: price, quantity, tax_total and the
 *                     order's prices_include_tax (pg_line_include_tax_select_sql())
 * @return int
 */
function erp_order_profit_line_gross($item)
{
    return (int) erp_line_total((int) ($item['price'] ?? 0), (float) ($item['quantity'] ?? 0))
        + pg_order_tax_added($item['prices_include_tax'] ?? 0, (int) ($item['tax_total'] ?? 0));
}

/**
 * The product cost rows of an order.
 *
 * An invoiced order takes the cost of its invoice's sale moves, one row for
 * the invoice, when every move carries a cost (a move written before the
 * product had a cost row holds 0). Otherwise each line: a bundle by the unit
 * cost its components were sold with (order_item_components), a plain line by
 * the average cost the pass first met, kept so a later average never
 * rewrites it. A plain line with no average takes the buy price of the
 * supplier feed that carries the product (source supplier), kept the same
 * way; it makes the order an estimate. A line with no cost known adds no row
 * and the order is incomplete, but for a donation, a service or a digital
 * product (erp_profit_costless_kind()): its cost is 0, not missing, also as a
 * bundle's part. One that does carry a cost is costed as any line. The
 * costs are read in the base currency and
 * each row is written in the order's own (rate); a kept row is in it already.
 * Without the order's rate no cost can be told. A gift card is no sale and is
 * left out, with the cost its stock move may carry.
 *
 * Units given back before they were sent (order unsent) stay with the shop or
 * were never bought, so their part of the cost comes off on a row of its own
 * below zero (unsent:<order_item_id>). The line's kept row stays whole: a
 * later refund takes its part of the same figure. A line given back whole
 * needs no cost. The units a return invoice took back come off the same way
 * (returned:<order_item_id>, erp_order_profit_returned_rows()).
 *
 * @param array $input  see erp_order_profit_compute()
 * @return array ['rows' => array, 'incomplete' => bool]
 */
function erp_order_profit_product_rows($input)
{
    $unsent = array_filter(array_map('intval', (array) ($input['order']['unsent'] ?? array())), function ($units) {
        return $units > 0;
    });
    $returned = erp_order_profit_returned_units($input['returns'] ?? null, $unsent);
    $items = array();
    $cards = array();

    // A gift card is no sale, so it has no cost and makes nothing incomplete.
    foreach ((array) $input['items'] as $item) {
        if (!empty($item['gift_card'])) {
            $cards[(int) $item['product_id']] = true;
        } else {
            $items[] = $item;
        }
    }

    if (!empty($cards) && empty($items)) {
        return array('rows' => array(), 'incomplete' => false);
    }

    $rate = array_key_exists('rate', $input) ? $input['rate'] : 1.0;

    if ($rate === null) {
        return array('rows' => array(), 'incomplete' => true);
    }

    $step = (int) ($input['step'] ?? 1);
    $invoice_id = (int) ($input['order']['erp_invoice_id'] ?? 0);
    $moves = array();

    foreach ((array) ($input['invoice_moves'] ?? array()) as $move) {
        if (!isset($cards[(int) ($move['product_id'] ?? 0)])) {
            $moves[] = $move;
        }
    }

    if (($invoice_id > 0) && !empty($moves)) {
        $total = 0;
        $costed = true;

        foreach ($moves as $move) {
            if (!pg_stock_move_costed($move)) {
                $costed = false;
                break;
            }

            $total += (int) $move['cost_total'];
        }

        if ($costed) {
            $rows = array(array('kind' => 'product', 'source' => 'invoice', 'ref' => 'invoice:' . $invoice_id,
                'amount' => erp_order_profit_from_base($total, $rate, $step)));

            foreach (erp_order_profit_invoice_unsent($items, $unsent, $moves, (array) ($input['components'] ?? array())) as $line_id => $amount) {
                $rows[] = array('kind' => 'product', 'source' => 'invoice', 'ref' => 'unsent:' . $line_id,
                    'amount' => -erp_order_profit_from_base($amount, $rate, $step));
            }

            return array('rows' => array_merge($rows, erp_order_profit_returned_rows($rows, $returned, array(), $rate, $step)), 'incomplete' => false);
        }
    }

    $kept = (array) ($input['kept'] ?? array());
    $kept_sources = (array) ($input['kept_sources'] ?? array());
    $suppliers = (array) ($input['suppliers'] ?? array());
    $averages = (array) ($input['averages'] ?? array());
    $average_of = function ($product_id) use ($averages, $input) {
        return erp_price_exact(array('avg_cost' => $averages[$product_id] ?? 0, 'avg_cost_fine' => $input['averages_fine'][$product_id] ?? 0), 'avg_cost');
    };
    $components = (array) ($input['components'] ?? array());
    $costless = (array) ($input['costless'] ?? array());
    $rows = array();
    $incomplete = false;

    // What one unit of a bundle's part cost, in millionths: 0 for a part that costs
    // nothing, null when it is not known.
    $part_cost = function ($part) use ($average_of, $costless, $input) {
        // The sale kept hundredths. An average of today that still
        // rounds to them says which finer cost they were.
        $cost = erp_price_millionths(erp_price_exact(array('unit_cost' => $part['unit_cost'],
            'unit_cost_fine' => $input['averages_fine'][(int) $part['product_id']] ?? 0), 'unit_cost'));

        // A component sold before it had a cost, or at one below half
        // a hundredth: its average now.
        if ((int) $part['unit_cost'] <= 0) {
            $cost = erp_price_millionths($average_of((int) $part['product_id']));

            if (($cost <= 0) && isset($costless[(int) $part['product_id']])) {
                return 0;
            }
        }

        return ($cost > 0) ? $cost : null;
    };

    foreach ($returned as $line_id => $back) {
        if (!empty($back['kept']) && !empty($components[$line_id])) {
            $returned[$line_id]['cost_units'] = erp_order_profit_returned_by_cost($back['sets'], $back['kept'], $components[$line_id], $part_cost);
        }
    }

    foreach ($items as $item) {
        $product_id = (int) ($item['product_id'] ?? 0);
        $quantity = (float) ($item['quantity'] ?? 0);
        $ref = 'item:' . (int) $item['id'];

        if (($product_id <= 0) || ($quantity <= 0)) {
            continue;
        }

        $gone = (($unsent[(int) $item['id']] ?? 0) + ($returned[(int) $item['id']]['units'] ?? 0) >= $quantity);

        if (array_key_exists($ref, $kept)) {
            $source = (string) ($kept_sources[$ref] ?? 'average');
            $rows[] = array('kind' => 'product', 'source' => in_array($source, erp_order_profit_kept_sources(), true) ? $source : 'average',
                'ref' => $ref, 'amount' => (int) $kept[$ref]);
            continue;
        }

        $parts = (array) ($components[(int) $item['id']] ?? array());

        if (!empty($parts)) {
            $unit = 0;
            $from_snapshot = true;
            $known = true;

            foreach ($parts as $part) {
                $cost = $part_cost($part);

                if ($cost === null) {
                    $known = false;
                    break;
                }

                $from_snapshot = $from_snapshot && (($cost === 0) || ((int) $part['unit_cost'] > 0));
                $unit += $cost * (float) $part['quantity'];
            }

            if (!$known) {
                $incomplete = $incomplete || !$gone;
                continue;
            }

            // Nothing but parts that cost nothing.
            if ($unit <= 0) {
                continue;
            }

            $rows[] = array('kind' => 'product', 'source' => $from_snapshot ? 'bundle' : 'average', 'ref' => $ref,
                'amount' => erp_order_profit_from_base(erp_price_line_total(erp_price_from_units(round($unit), 6), $quantity), $rate, $step));
            continue;
        }

        $average = $average_of($product_id);

        if (erp_price_millionths($average) <= 0) {
            $buy = (int) ($suppliers[$product_id] ?? 0);

            if ($buy > 0) {
                $rows[] = array('kind' => 'product', 'source' => 'supplier', 'ref' => $ref,
                    'amount' => erp_order_profit_from_base(erp_line_total($buy, $quantity), $rate, $step));
                continue;
            }

            if (!isset($costless[$product_id]) && !$gone) {
                $incomplete = true;
            }

            continue;
        }

        $rows[] = array('kind' => 'product', 'source' => 'average', 'ref' => $ref,
            'amount' => erp_order_profit_from_base(erp_price_line_total($average, $quantity), $rate, $step));
    }

    $quantities = array_column($items, 'quantity', 'id');

    foreach ($rows as $row) {
        $line_id = (int) substr($row['ref'], strlen('item:'));

        if (isset($unsent[$line_id]) && ((int) $row['amount'] > 0)) {
            $part = min(1, $unsent[$line_id] / (float) $quantities[$line_id]);
            $rows[] = array('ref' => 'unsent:' . $line_id, 'amount' => -(int) (round($row['amount'] * $part / $step) * $step)) + $row;
        }
    }

    return array('rows' => array_merge($rows, erp_order_profit_returned_rows($rows, $returned, $quantities, $rate, $step)), 'incomplete' => $incomplete);
}

/**
 * What the units given back before they were sent cost on an order whose cost
 * is its invoice's: each product at what its sale moves say one of it cost, a
 * bundle by its parts. Pure.
 *
 * @param array $items       order_items rows: id, product_id, quantity
 * @param array $unsent      order_item_id => units
 * @param array $moves       the invoice's sale moves: product_id, quantity, cost_total
 * @param array $components  order_item_id => list of product_id, quantity (per bundle)
 * @return array  order_item_id => cost in base minor units
 */
function erp_order_profit_invoice_unsent($items, $unsent, $moves, $components)
{
    $cost = array();
    $pieces = array();

    foreach ($moves as $move) {
        $product_id = (int) $move['product_id'];
        $cost[$product_id] = ($cost[$product_id] ?? 0) + (int) $move['cost_total'];
        $pieces[$product_id] = ($pieces[$product_id] ?? 0) + (float) $move['quantity'];
    }

    $out = array();

    foreach ($items as $item) {
        $line_id = (int) $item['id'];
        $units = min((float) $item['quantity'], (float) ($unsent[$line_id] ?? 0));

        if ($units <= 0) {
            continue;
        }

        $amount = 0;

        foreach (!empty($components[$line_id]) ? $components[$line_id] : array(array('product_id' => $item['product_id'], 'quantity' => 1)) as $part) {
            $product_id = (int) $part['product_id'];

            if (($pieces[$product_id] ?? 0) > 0) {
                $amount += $cost[$product_id] * min(1, $units * (float) $part['quantity'] / $pieces[$product_id]);
            }
        }

        if ((int) round($amount) > 0) {
            $out[$line_id] = (int) round($amount);
        }
    }

    return $out;
}

/**
 * An order's margin: net × 100 / revenue, rounded to one decimal with
 * round(), or null without revenue. The only place erp_order_profit.margin
 * is worked out; nothing writes it by hand.
 *
 * @param int $net
 * @param int $revenue
 * @return float|null
 */
function erp_order_profit_margin($net, $revenue)
{
    return ((int) $revenue !== 0) ? round(((int) $net) * 100 / ((int) $revenue), 1) : null;
}

/**
 * Profit figures as they are printed and answered: in a currency without
 * decimals the revenue and each cost are rounded to the whole unit and the net
 * is what is left, so the lines add up to it. The rows kept and their sums stay
 * exact, and so does the margin. As it is for a step of 1. Pure.
 *
 * @param array $row   revenue, cost_<kind> (erp_order_profit_kinds()) and net
 * @param int   $step  the base currency's smallest unit (erp_home_unit())
 * @return array
 */
function erp_order_profit_whole($row, $step)
{
    if ((int) $step <= 1) {
        return $row;
    }

    $row['revenue'] = pg_round_to_step((int) $row['revenue'], $step);
    $row['net'] = $row['revenue'];

    foreach (erp_order_profit_kinds() as $kind) {
        $row['cost_' . $kind] = pg_round_to_step((int) $row['cost_' . $kind], $step);
        $row['net'] -= $row['cost_' . $kind];
    }

    return $row;
}

/**
 * A product's break-even price on a channel: the lowest price, without tax,
 * at which a unit made no loss on the figures of the period read (the last 90
 * days), and the price that reaches the target margin when one is set. Shown
 * only: no price is ever changed from it. Pure.
 *
 * Product cost, shipping and other costs are taken as a cost per unit; the
 * payment fees and marketplace deductions as a share of the price, as a rate
 * on the sale is. So price - share x price - unit cost = margin x price, and
 * price = unit cost / (1 - share - margin). A share and margin that take the
 * whole price leave no such price (null); no cost makes every price cover it
 * (0). A price is rounded up to the currency's smallest unit: one below it
 * would lose.
 *
 * @param array|null $group   erp_profitability_group() row: units, revenue and the costs
 * @param float|null $target  Target margin, a percent of revenue; null for none
 * @param int        $step    the currency's smallest unit in hundredths (erp_home_unit())
 * @return array ['price' => int|null, 'target_price' => int|null, 'average_price' => int|null]
 */
function erp_order_profit_break_even($group, $target = null, $step = 1)
{
    $none = array('price' => null, 'target_price' => null, 'average_price' => null);
    $units = is_array($group) ? (float) ($group['units'] ?? 0) : 0.0;

    if ($units <= 0) {
        return $none;
    }

    $revenue = (int) ($group['revenue'] ?? 0);
    $share = ($revenue > 0) ? ((int) ($group['cost_payment'] ?? 0) + (int) ($group['cost_marketplace'] ?? 0)) / $revenue : 0.0;
    $unit_cost = ((int) ($group['cost_product'] ?? 0) + (int) ($group['cost_shipping'] ?? 0) + (int) ($group['cost_other'] ?? 0)) / $units;

    $price = function ($margin) use ($share, $unit_cost, $step) {
        $left = 1 - $share - $margin;

        if ($left <= 0) {
            return null;
        }

        return ($unit_cost <= 0) ? 0 : erp_kurus_up($unit_cost / $left / $step) * $step;
    };

    return array(
        'price' => $price(0),
        'target_price' => ($target === null) ? null : $price(((float) $target) / 100),
        'average_price' => ($revenue > 0) ? (int) pg_round_to_step((int) round($revenue / $units), $step) : null,
    );
}

/**
 * Compute an order's cost rows and its profit. Reads nothing.
 *
 * @param array $input
 *   order            orders row: id, status, total, gift_card_discount, tax, refunded_amount,
 *                    shipping, payment_method, erp_invoice_id; unsent (erp_order_profit_with_unsent())
 *   items            the charged order_items rows: id, product_id, quantity, price, tax_total,
 *                    and gift_card (erp_profit_mark_gift_cards())
 *   gift_card_revenue what of the order's revenue its gift cards took, less what a refund gave
 *                    back of them (erp_profit_order_lines()), 0 when left out
 *   gift_card_charged the same before any refund, 0 when left out
 *   charge_tax       the tax the order's charges hold, 0 when left out
 *   invoice_moves    the sale moves of the order's invoice: product_id, quantity, cost_total, unit_cost
 *   kept             product rows the pass wrote before from an average or a feed, ref => amount
 *   kept_sources     ref => the kept row's source (average, supplier)
 *   averages         product_id => avg_cost today
 *   averages_fine    product_id => avg_cost_fine beside it, left out where it is 0
 *   suppliers        product_id => a supplier feed's buy price, base minor units net of VAT
 *   components       order_item_id => list of product_id, quantity (per bundle), unit_cost
 *   costless         product_id => why it costs nothing without a cost (erp_profit_costless_products())
 *   rates            kind (payment, shipping, marketplace) => key => ['percent', 'fixed']
 *   shipping_methods the shipping method ids of the order's recipients
 *   shipping_costs   shipping method id => its recipients' shipping_cost added up
 *   marketplace      null, or account_id and commission (product_id => percent or null)
 *   recorded         cost rows written by others: kind, source, ref, amount
 *   rate             pg_order_card_rate(): base units per unit of the order's currency;
 *                    1.0 when left out, null when not known
 *   step             the smallest unit of the order's currency (pg_currency_minor_step()), 1 when left out
 *   returns          what its return invoices took back (erp_order_profit_returns_read()), null when left out
 * @return array ['costs' => rows the pass writes, 'profit' => the erp_order_profit figures]
 */
function erp_order_profit_compute($input)
{
    $order = (array) $input['order'];
    $rates = (array) ($input['rates'] ?? array());
    $rate = array_key_exists('rate', $input) ? $input['rate'] : 1.0;

    // A rate's fixed part is typed in the base currency.
    if ($rate !== 1.0) {
        foreach ($rates as $kind => $by_key) {
            foreach ($by_key as $key => $typed) {
                $rates[$kind][$key]['fixed'] = (int) erp_order_profit_from_base((int) ($typed['fixed'] ?? 0), $rate, (int) ($input['step'] ?? 1));
            }
        }
    }

    $recorded = (array) ($input['recorded'] ?? array());
    $marketplace = $input['marketplace'] ?? null;

    $real = array();
    $deducted = 0;

    foreach ($recorded as $row) {
        $real[(string) $row['kind']] = true;

        if ((string) $row['kind'] === 'marketplace') {
            $deducted += (int) $row['amount'];
        }
    }

    // Deductions below zero are commission given back on a sale whose own
    // record was never read (older than the first read, or no rate on its
    // day): they come off the estimate instead of replacing it.
    $sale_unread = ($deducted < 0);

    $product = erp_order_profit_product_rows($input);
    $costs = $product['rows'];

    // A rate or estimate is one row per kind with an empty reference, so two
    // never pile up for an order (UNIQUE order_id, kind, source_ref).

    // Payment: a marketplace collects the money itself and its deductions
    // stand for the fee, so a rate per payment method is for the shop's own
    // orders.
    if (empty($real['payment']) && !is_array($marketplace)) {
        $method = (string) ($order['payment_method'] ?? '');

        if (($method !== '') && isset($rates['payment'][$method])) {
            $costs[] = array('kind' => 'payment', 'source' => 'rate', 'ref' => '',
                'amount' => erp_order_profit_rate_amount((int) ($order['total'] ?? 0), $rates['payment'][$method]));
        }
    }

    // Shipping: each recipient's method that has a rate, on the part of the
    // order's shipping charge its recipients were charged, added up. One
    // method takes the whole charge; several split it by their recipients'
    // shipping costs (erp_allocate()), so no percent is taken twice.
    if (empty($real['shipping'])) {
        $amount = 0;
        $found = false;
        $methods = array_values(array_unique(array_map('intval', (array) ($input['shipping_methods'] ?? array()))));
        $charge = (int) ($order['shipping'] ?? 0);
        $parts = array_fill_keys($methods, $charge);

        if (count($methods) > 1) {
            $weights = array();

            foreach ($methods as $method_id) {
                $weights[$method_id] = max(0, (int) ($input['shipping_costs'][$method_id] ?? 0));
            }

            // Without the recipients' costs the methods share evenly.
            if (array_sum($weights) <= 0) {
                $weights = array_fill_keys($methods, 1);
            }

            $parts = erp_allocate($charge, $weights);
        }

        foreach ($methods as $method_id) {
            $key = (string) $method_id;

            if (isset($rates['shipping'][$key])) {
                $amount += erp_order_profit_rate_amount((int) $parts[$method_id], $rates['shipping'][$key]);
                $found = true;
            }
        }

        if ($found) {
            $costs[] = array('kind' => 'shipping', 'source' => 'rate', 'ref' => '', 'amount' => $amount);
        }
    }

    // Marketplace, until its own deductions are read: the listing's
    // commission rate on each line, else the rate typed for the account,
    // added up; an estimate when any line took the listing's rate.
    if (is_array($marketplace) && (empty($real['marketplace']) || $sale_unread)) {
        $account = (string) (int) ($marketplace['account_id'] ?? 0);
        $commission = (array) ($marketplace['commission'] ?? array());
        $amount = 0;
        $found = false;
        $source = 'rate';

        foreach ((array) $input['items'] as $item) {
            $gross = erp_order_profit_line_gross($item);
            $percent = $commission[(int) ($item['product_id'] ?? 0)] ?? null;

            if (($percent !== null) && ((float) $percent > 0)) {
                $amount += erp_order_profit_rate_amount($gross, array('percent' => (float) $percent, 'fixed' => 0));
                $found = true;
                $source = 'estimate';
            } elseif (isset($rates['marketplace'][$account])) {
                $amount += erp_order_profit_rate_amount($gross, $rates['marketplace'][$account]);
                $found = true;
            }
        }

        if ($found) {
            $costs[] = array('kind' => 'marketplace', 'source' => $source, 'ref' => '', 'amount' => $amount);
        }
    }

    $by_kind = array_fill_keys(erp_order_profit_kinds(), 0);
    $estimate = $sale_unread;

    foreach (array_merge($costs, $recorded) as $row) {
        $kind = in_array($row['kind'], erp_order_profit_kinds(), true) ? $row['kind'] : 'other';
        $by_kind[$kind] += (int) $row['amount'];

        if (in_array($row['source'], array('rate', 'estimate', 'supplier'), true)) {
            $estimate = true;
        }
    }

    if ($sale_unread) {
        $by_kind['marketplace'] = max(0, $by_kind['marketplace']);
    }

    $charge_tax = (int) ($input['charge_tax'] ?? 0);

    if (empty($input['returns'])) {
        $revenue = erp_order_profit_revenue($order, $charge_tax) - (int) ($input['gift_card_revenue'] ?? 0);
    } else {
        $cards = (int) ($input['gift_card_charged'] ?? 0);
        $revenue = max(0, erp_order_profit_revenue(array('refunded_amount' => 0) + $order, $charge_tax) - $cards
            - erp_order_profit_given_back($order, $input['returns'], $charge_tax, $cards)['amount']);
    }

    $net = $revenue - array_sum($by_kind);

    if ($product['incomplete']) {
        $state = 'incomplete';
    } elseif ($estimate) {
        $state = 'estimate';
    } else {
        $state = 'final';
    }

    return array(
        'costs' => $costs,
        'profit' => array(
            'revenue' => $revenue,
            'cost_product' => $by_kind['product'],
            'cost_payment' => $by_kind['payment'],
            'cost_marketplace' => $by_kind['marketplace'],
            'cost_shipping' => $by_kind['shipping'],
            'cost_other' => $by_kind['other'],
            'net' => $net,
            'margin' => erp_order_profit_margin($net, $revenue),
            'state' => $state,
            'channel' => is_array($marketplace) ? 'marketplace:' . (int) ($marketplace['account_id'] ?? 0) : 'web',
            'basis' => erp_order_profit_basis($order),
        ),
    );
}

/**
 * Whether the three tables are there (2026.11.0, 11.0.250).
 *
 * @return bool
 */
function erp_order_profit_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has') && pg_schema_has('erp_order_costs')
            && pg_schema_has('erp_order_profit') && pg_schema_has('erp_cost_rates');
    }

    return $ready;
}

/**
 * The typed rates, kind => key => ['percent', 'fixed'].
 *
 * @return array
 */
function erp_order_profit_rates()
{
    $rates = array('payment' => array(), 'shipping' => array(), 'marketplace' => array());

    foreach ((array) db_items("SELECT kind, rate_key, percent, fixed FROM erp_cost_rates") as $row) {
        $rates[(string) $row['kind']][(string) $row['rate_key']] = array('percent' => (float) $row['percent'], 'fixed' => (int) $row['fixed']);
    }

    return $rates;
}

/**
 * Read everything erp_order_profit_compute() needs for one order.
 *
 * @param array $order  orders row
 * @param array $rates  erp_order_profit_rates()
 * @return array
 */
function erp_order_profit_input($order, $rates)
{
    $order_id = (int) $order['id'];

    $items = (array) db_items("SELECT order_items.id, order_items.order_id, order_items.product_id, order_items.quantity, order_items.price" . pg_line_include_tax_select_sql() . ",
            order_items.tax_total, order_items.recurring_payment_period, order_items.recurring_start_date,
            products.start AS product_start
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    if (function_exists('erp_order_charged_items')) {
        $items = erp_order_charged_items($order, $items);
    }

    // The part of the order's revenue its gift cards and the lines paid on the
    // customer's behalf took, as the profit and loss report leaves it out. Such
    // a line is no sale either, so it goes the whole way of a gift card's.
    $items = erp_profit_mark_on_behalf(erp_profit_mark_gift_cards($items), array($order_id => (int) $order['erp_invoice_id']), true);
    $gift_card_revenue = 0;
    $gift_card_charged = 0;

    if (in_array(true, array_column($items, 'gift_card'), true)) {
        foreach (erp_profit_order_lines('', '', array($order_id)) as $line) {
            $aside = $line['gift_card'] || $line['on_behalf'];
            $gift_card_revenue += $aside ? $line['charged_net'] : 0;
            $gift_card_charged += $aside ? $line['charged_net'] + $line['charged_refund'] : 0;
        }
    }

    $moves = array();

    if (((int) $order['erp_invoice_id'] > 0) && function_exists('erp_stock_ready') && erp_stock_ready()) {
        // An invoice of several orders holds the goods of each: the lines that
        // name another order are not this one's.
        $moves = (array) db_items("SELECT product_id, quantity, cost_total, " . pg_stock_cost_columns('unit_cost') . " FROM erp_stock_moves
            WHERE invoice_id = '" . (int) $order['erp_invoice_id'] . "' AND kind = 'sale'" . (erp_invoice_line_orders_ready() ? "
              AND NOT EXISTS (SELECT 1 FROM erp_invoice_items other_line
                WHERE other_line.id = erp_stock_moves.line_id AND other_line.order_id NOT IN (0, '" . $order_id . "'))" : ''));
    }

    $kept = array();
    $kept_sources = array();
    $recorded = array();
    $rate = pg_order_card_rate($order, erp_base_currency());
    $keep = ($rate === 1.0) || (strpos((string) db_value("SELECT basis FROM erp_order_profit
        WHERE order_id = '" . $order_id . "' LIMIT 1"), ERP_ORDER_PROFIT_CHARGED_BASIS) === 0);

    foreach ((array) db_items("SELECT kind, source, source_ref, amount FROM erp_order_costs WHERE order_id = '" . $order_id . "'") as $row) {
        if (in_array((string) $row['source'], erp_order_profit_pass_sources(), true)) {
            if ($keep && ((string) $row['kind'] === 'product') && in_array((string) $row['source'], erp_order_profit_kept_sources(), true)) {
                $kept[(string) $row['source_ref']] = (int) $row['amount'];
                $kept_sources[(string) $row['source_ref']] = (string) $row['source'];
            }
        } else {
            $recorded[] = array('kind' => (string) $row['kind'], 'source' => (string) $row['source'],
                'ref' => (string) $row['source_ref'], 'amount' => (int) $row['amount']);
        }
    }

    $product_ids = array();
    $components = array();
    $item_ids = array();

    foreach ($items as $item) {
        $product_ids[(int) $item['product_id']] = true;
        $item_ids[] = (int) $item['id'];
    }

    if (!empty($item_ids) && pg_schema_has('order_item_components')) {
        foreach ((array) db_items("SELECT order_item_id, product_id, quantity, unit_cost FROM order_item_components
            WHERE order_id = '" . $order_id . "'") as $part) {
            $components[(int) $part['order_item_id']][] = $part;
            $product_ids[(int) $part['product_id']] = true;
        }
    }

    $averages = array();
    $averages_fine = array();
    $ids = array_filter(array_map('intval', array_keys($product_ids)));

    if (!empty($ids) && pg_schema_has('erp_product_costs')) {
        // The last price paid is a hint for the next purchase, not a cost.
        foreach ((array) db_items("SELECT product_id, " . pg_stock_cost_columns('avg_cost') . " FROM erp_product_costs
            WHERE product_id IN (" . implode(',', $ids) . ")") as $row) {
            $averages[(int) $row['product_id']] = (int) $row['avg_cost'];
            $averages_fine += array_filter(array((int) $row['product_id'] => (int) ($row['avg_cost_fine'] ?? 0)));
        }
    }

    $suppliers = erp_order_profit_supplier_costs(array_diff($ids, array_keys(array_filter($averages) + $averages_fine)));

    $shipping_methods = array();
    $shipping_costs = array();

    foreach ((array) db_items("SELECT shipping_method_id, SUM(shipping_cost) AS shipping_cost FROM ship_tos
        WHERE order_id = '" . $order_id . "' AND shipping_method_id > 0
        GROUP BY shipping_method_id ORDER BY shipping_method_id") as $row) {
        $shipping_methods[] = (int) $row['shipping_method_id'];
        $shipping_costs[(int) $row['shipping_method_id']] = (int) $row['shipping_cost'];
    }

    $marketplace = null;
    $account_id = pg_schema_has('marketplace_order_map')
        ? (int) db_value("SELECT account_id FROM marketplace_order_map WHERE order_id = '" . $order_id . "' LIMIT 1")
        : 0;

    if ($account_id > 0) {
        $commission = array();

        if (!empty($ids) && function_exists('waf_table_has_column') && waf_table_has_column('marketplace_product_map', 'commission')) {
            foreach ((array) db_items("SELECT product_id, commission FROM marketplace_product_map
                WHERE account_id = '" . $account_id . "' AND product_id IN (" . implode(',', $ids) . ")") as $row) {
                $commission[(int) $row['product_id']] = ($row['commission'] === null) ? null : (float) $row['commission'];
            }
        }

        $marketplace = array('account_id' => $account_id, 'commission' => $commission);
    }

    return array(
        'order' => $order,
        'items' => $items,
        'gift_card_revenue' => $gift_card_revenue,
        'gift_card_charged' => $gift_card_charged,
        'charge_tax' => empty($order['has_charge_tax']) ? 0 : erp_order_profit_charge_tax($order_id),
        'invoice_moves' => $moves,
        'kept' => $kept,
        'kept_sources' => $kept_sources,
        'averages' => $averages,
        'averages_fine' => $averages_fine,
        'suppliers' => $suppliers,
        'components' => $components,
        'costless' => erp_profit_costless_products($ids),
        'rates' => $rates,
        'shipping_methods' => $shipping_methods,
        'shipping_costs' => $shipping_costs,
        'marketplace' => $marketplace,
        'recorded' => $recorded,
        'rate' => $rate,
        'step' => pg_currency_minor_step(pg_order_amount_currency($order, erp_base_currency())),
        'returns' => erp_order_profit_returns_read(array($order), array($order_id => $items))[$order_id] ?? null,
    );
}

/**
 * The buy prices supplier feeds keep for these products, in minor units of
 * the base currency net of VAT: the item the product follows (active) first,
 * else the newest item with a buy price. Read only: the feed's tables are
 * never written here. Empty without the feeds' tables or before the step
 * that lets erp_order_costs.source hold 'supplier' has run.
 *
 * @param int[] $product_ids
 * @return array product_id => minor units
 */
function erp_order_profit_supplier_costs($product_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $product_ids)));

    if (empty($ids) || !pg_schema_has('supplier_feed_items') || !erp_order_profit_supplier_ready()) {
        return array();
    }

    $base = function_exists('erp_base_currency') ? erp_base_currency() : (defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    $rates = array();
    $costs = array();

    foreach ((array) db_items("SELECT product_id, buy_price, currency FROM supplier_feed_items
        WHERE product_id IN (" . implode(',', $ids) . ") AND buy_price > 0 AND dismissed = 0
        ORDER BY active DESC, changed_at DESC, id DESC") as $row) {
        $product_id = (int) $row['product_id'];

        if (isset($costs[$product_id])) {
            continue;
        }

        $currency = strtoupper(trim((string) $row['currency']));

        if (($currency !== '') && !isset($rates[$currency])) {
            $rates[$currency] = (float) db_value("SELECT exchange_rate FROM currencies WHERE code = '" . escape($currency) . "' LIMIT 1");
        }

        $unit = erp_order_profit_supplier_unit((int) $row['buy_price'], $currency, $base, ($currency !== '') ? $rates[$currency] : 0);

        if ($unit > 0) {
            $costs[$product_id] = $unit;
        }
    }

    return $costs;
}

/**
 * Whether erp_order_costs.source can hold 'supplier' (2026.11.0, 11.0.272):
 * before that step a row would be stored with an empty source.
 *
 * @return bool
 */
function erp_order_profit_supplier_ready()
{
    static $ready = null;

    if ($ready === null) {
        $column = db_item("SHOW COLUMNS FROM erp_order_costs WHERE Field = 'source'");
        $ready = is_array($column) && (strpos((string) $column['Type'], "'supplier'") !== false);
    }

    return $ready;
}

/**
 * Write an order's computed rows: the pass's own cost rows replace the ones
 * it wrote before (rows other code recorded stay), then the profit row.
 *
 * @param int   $order_id
 * @param array $order    orders row
 * @param array $result   erp_order_profit_compute()
 * @return bool
 */
function erp_order_profit_save($order_id, $order, $result)
{
    $order_id = (int) $order_id;
    $now = time();
    $keep = array();

    foreach ($result['costs'] as $row) {
        $keep[] = $row['kind'] . '|' . $row['ref'];

        $ok = db_q("INSERT INTO erp_order_costs (order_id, kind, source, source_ref, amount, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE source = VALUES(source), amount = VALUES(amount), updated_at = VALUES(updated_at)",
            array($order_id, $row['kind'], $row['source'], $row['ref'], (int) $row['amount'], $now, $now));

        if ($ok === false) {
            return false;
        }
    }

    foreach ((array) db_items("SELECT id, kind, source_ref FROM erp_order_costs
        WHERE order_id = '" . $order_id . "' AND source IN ('" . implode("','", erp_order_profit_pass_sources()) . "')") as $row) {
        if (!in_array($row['kind'] . '|' . $row['source_ref'], $keep, true)) {
            db_q("DELETE FROM erp_order_costs WHERE id = ?", array((int) $row['id']));
        }
    }

    $profit = $result['profit'];

    // A margin past the column's range (a sale of a few kurus against a large
    // cost) is kept at its edge.
    if ($profit['margin'] !== null) {
        $profit['margin'] = max(-999999999.9, min(999999999.9, (float) $profit['margin']));
    }

    return db_q("INSERT INTO erp_order_profit (order_id, order_date, channel, revenue, cost_product, cost_payment,
            cost_marketplace, cost_shipping, cost_other, net, margin, state, basis, stale, computed_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
        ON DUPLICATE KEY UPDATE order_date = VALUES(order_date), channel = VALUES(channel), revenue = VALUES(revenue),
            cost_product = VALUES(cost_product), cost_payment = VALUES(cost_payment),
            cost_marketplace = VALUES(cost_marketplace), cost_shipping = VALUES(cost_shipping),
            cost_other = VALUES(cost_other), net = VALUES(net), margin = VALUES(margin), state = VALUES(state),
            basis = VALUES(basis), stale = 0, computed_at = VALUES(computed_at)",
        array($order_id, (int) ($order['order_date'] ?? 0), $profit['channel'], $profit['revenue'], $profit['cost_product'],
            $profit['cost_payment'], $profit['cost_marketplace'], $profit['cost_shipping'], $profit['cost_other'],
            $profit['net'], $profit['margin'], $profit['state'], $profit['basis'], $now)) !== false;
}

/**
 * Compute one order now and write it, or remove its rows when it is no
 * longer a finished sale.
 *
 * @param array $order  orders row
 * @param array $rates  erp_order_profit_rates()
 * @return bool
 */
function erp_order_profit_order($order, $rates)
{
    if (!in_array((string) $order['status'], erp_order_billable_statuses(), true)) {
        return erp_order_profit_forget((int) $order['id']);
    }

    return erp_order_profit_save((int) $order['id'], $order, erp_order_profit_compute(erp_order_profit_input($order, $rates)));
}

/**
 * Ask the pass to compute an order again: for the code that records a real
 * cost (a gateway's fee, a label's price, a marketplace's deduction).
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_profit_mark($order_id)
{
    if (!erp_order_profit_ready()) {
        return false;
    }

    return db_q("UPDATE erp_order_profit SET stale = 1 WHERE order_id = ?", array((int) $order_id)) !== false;
}

/**
 * The join that keeps a profit row only while its order is a finished sale
 * (erp_order_billable_statuses()). The pass removes a cancelled order's rows
 * when its recheck reaches the order; until then every screen that reads the
 * rows leaves it out through this join. Pure.
 *
 * @return string  SQL, to follow FROM erp_order_profit
 */
function erp_order_profit_counted_join()
{
    return "INNER JOIN orders AS profit_order ON profit_order.id = erp_order_profit.order_id AND "
        . erp_order_billable_sql('profit_order.status');
}

/**
 * Remove an order's cost and profit rows: the order was deleted, or it is no
 * longer a finished sale (cancelled). Real figures recorded for it go too:
 * they are kept for the order alone.
 *
 * @param int $order_id
 * @return bool
 */
function erp_order_profit_forget($order_id)
{
    if (!erp_order_profit_ready()) {
        return true;
    }

    $order_id = (int) $order_id;

    return (db_q("DELETE FROM erp_order_costs WHERE order_id = ?", array($order_id)) !== false)
        && (db_q("DELETE FROM erp_order_profit WHERE order_id = ?", array($order_id)) !== false);
}

/**
 * The orders columns the pass reads. refunded_amount is all the money that
 * went back, what gift cards had paid with it (erp_profit_given_back_sql()).
 *
 * @return string
 */
function erp_order_profit_order_columns()
{
    return "orders.id, orders.status, orders.order_date, orders.total, orders.gift_card_discount, orders.tax,
        " . erp_profit_given_back_sql() . " AS refunded_amount, orders.shipping, orders.surcharge, orders.installment_charges, orders.payment_method, orders.erp_invoice_id"
        . (pg_schema_has('orders', 'follows_kind') ? ', orders.follows_kind' : '') . pg_order_card_rate_select_sql();
}

/**
 * A batch of orders with has_donation and has_service on each: whether one of
 * its lines, or a part of its bundles, is a product that costs nothing without
 * a cost (erp_profit_costless_products()). Read for the whole batch at once;
 * every order the pass computes or compares goes through here, so the basis
 * saved and the basis compared are the same.
 *
 * @param array $orders  orders rows
 * @return array
 */
function erp_order_profit_with_costless($orders)
{
    $orders = (array) $orders;
    $ids = array_filter(array_map('intval', array_column($orders, 'id')));

    if (empty($ids)) {
        return $orders;
    }

    $in = implode(',', $ids);
    $lines = (array) db_items("SELECT order_id, product_id FROM order_items WHERE order_id IN (" . $in . ") AND saved_for_later = 0"
        . (pg_schema_has('order_item_components') ? " UNION SELECT order_id, product_id FROM order_item_components WHERE order_id IN (" . $in . ")" : ''));
    $with = array();

    foreach (erp_profit_mark_costless($lines) as $line) {
        $with[$line['costless']][(int) $line['order_id']] = true;
    }

    foreach ($orders as $key => $order) {
        $orders[$key]['has_donation'] = isset($with['donation'][(int) $order['id']]);
        $orders[$key]['has_service'] = isset($with['service'][(int) $order['id']]);
    }

    return $orders;
}

/**
 * A batch of orders with has_gift_card on each: whether one of its lines is a
 * gift card (erp_profit_gift_card_products()); and on_behalf_items, the ids of
 * its lines paid on the customer's behalf (erp_profit_mark_on_behalf()). One
 * read of the lines for the whole batch, for the basis as
 * erp_order_profit_with_costless().
 *
 * @param array $orders  orders rows
 * @return array
 */
function erp_order_profit_with_gift_cards($orders)
{
    $orders = (array) $orders;
    $ids = array_filter(array_map('intval', array_column($orders, 'id')));

    if (empty($ids)) {
        return $orders;
    }

    $with = array();
    $marked = array();

    foreach (erp_profit_mark_on_behalf(erp_profit_mark_gift_cards(db_items("SELECT id, order_id, product_id, tax_total FROM order_items
        WHERE order_id IN (" . implode(',', $ids) . ") AND saved_for_later = 0 ORDER BY id ASC")), array_column($orders, 'erp_invoice_id', 'id')) as $item) {
        if ($item['gift_card']) {
            $with[(int) $item['order_id']] = true;
        }

        if ($item['on_behalf']) {
            $marked[(int) $item['order_id']][] = (int) $item['id'];
        }
    }

    foreach ($orders as $key => $order) {
        $orders[$key]['has_gift_card'] = isset($with[(int) $order['id']]);
        $orders[$key]['on_behalf_items'] = $marked[(int) $order['id']] ?? array();
    }

    return $orders;
}

/**
 * A batch of orders with has_charge_tax on each: whether it has a shipping
 * charge, a surcharge or an instalment charge while the store's charges hold
 * tax (erp_shipping_taxed()).
 *
 * @param array     $orders  orders rows
 * @param bool|null $taxed   null asks the store
 * @return array
 */
function erp_order_profit_with_charge_tax($orders, $taxed = null)
{
    $orders = (array) $orders;

    foreach ($orders as $key => $order) {
        $charged = false;

        foreach (array('shipping', 'surcharge', 'installment_charges') as $charge) {
            $charged = $charged || ((int) ($order[$charge] ?? 0) > 0);
        }

        if ($charged && ($taxed === null)) {
            $taxed = erp_shipping_taxed();
        }

        $orders[$key]['has_charge_tax'] = $charged && $taxed;
    }

    return $orders;
}

/**
 * A batch of orders with unsent on each: the units of its lines that were
 * given back before they were sent, as pg_orders_units_to_send() counts them.
 * Only an order money went back on is asked about, and one whose goods were
 * sent again at no price: a return of it gives no money back.
 *
 * @param array         $orders  orders rows
 * @param callable|null $reader  order ids => pg_orders_units_to_send(); null for that one
 * @return array  unsent: order_item_id => units, empty for none
 */
function erp_order_profit_with_unsent($orders, $reader = null)
{
    $orders = (array) $orders;
    $ids = array();

    foreach ($orders as $order) {
        if (((int) ($order['refunded_amount'] ?? 0) > 0) || (strpos((string) ($order['follows_kind'] ?? ''), 'resend_') === 0)) {
            $ids[] = (int) $order['id'];
        }
    }

    $units = array();

    if (!empty($ids) && ($reader !== null)) {
        $units = call_user_func($reader, $ids);
    } elseif (!empty($ids)) {
        if (!function_exists('pg_orders_units_to_send')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
        }

        // Asked as of long ago, so no order is too old to be known: a profit
        // worked out in one month would otherwise change three months later.
        $units = pg_orders_units_to_send($ids, 1);
    }

    foreach ($orders as $key => $order) {
        $orders[$key]['unsent'] = array_filter(array_map(function ($line) {
            return (int) $line['refunded'];
        }, (array) ($units[(int) $order['id']] ?? array())));
    }

    return $orders;
}

/**
 * The tax an order's shipping, surcharge and instalment charge hold, as its
 * invoice takes it out of them (erp_order_lines()), in minor units of the
 * order's currency.
 *
 * @param int $order_id
 * @return int
 */
function erp_order_profit_charge_tax($order_id)
{
    $order = db_item("SELECT orders.* FROM orders WHERE orders.id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return 0;
    }

    $items = erp_order_charged_items($order, (array) db_items("SELECT order_items.*, " . pg_order_line_title_sql() . " AS short_description, products.tax_rate AS product_tax_rate,
            products.start AS product_start, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . (int) $order_id . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC"));

    return empty($items) ? 0 : erp_order_profit_lines_charge_tax(erp_order_lines($order, $items)['lines']);
}

/**
 * The tax on the invoice lines that stand for no order line: the charges.
 * Pure.
 *
 * @param array $lines  erp_order_lines()'s lines
 * @return int
 */
function erp_order_profit_lines_charge_tax($lines)
{
    $tax = 0;

    foreach ((array) $lines as $line) {
        $tax += empty($line['order_item_id']) ? (int) ($line['tax_total'] ?? 0) : 0;
    }

    return $tax;
}

/**
 * The products that were given a cost since a moment, in the order of their
 * time: an average in the ERP, or a supplier feed's buy price.
 * Pure.
 *
 * @param int  $since    unix time
 * @param int  $after    the last product already read at that very second
 * @param bool $costs    erp_product_costs is there
 * @param bool $feeds    a feed's buy price can cost a line (erp_order_profit_supplier_ready())
 * @return string  '' without either
 */
function erp_order_profit_new_costs_sql($since, $after, $costs, $feeds)
{
    $since = (int) $since;
    $reads = array();

    if ($costs) {
        $reads[] = "SELECT updated_at AS given_at, product_id FROM erp_product_costs
            WHERE updated_at >= " . $since . " AND " . pg_stock_cost_sql('avg_cost') . " > 0";
    }

    if ($feeds) {
        $reads[] = "SELECT changed_at AS given_at, product_id FROM supplier_feed_items
            WHERE changed_at >= " . $since . " AND buy_price > 0 AND product_id > 0 AND dismissed = 0";
    }

    if (empty($reads)) {
        return '';
    }

    return "SELECT DISTINCT given_at, product_id FROM (" . implode(' UNION ALL ', $reads) . ") AS given
        WHERE given_at > " . $since . " OR product_id > " . (int) $after . "
        ORDER BY given_at, product_id LIMIT " . ERP_ORDER_PROFIT_COST_BATCH;
}

/**
 * The orders with a line of these products, or with a bundle of them, that has
 * no cost row yet: an incomplete one, or one whose service or donation counted
 * as costing nothing until now, alone or in a bundle that took its other parts'
 * cost from the sale. An order costed by its invoice as a whole has no rows of
 * its lines and is not waiting. Pure.
 *
 * @param int[] $product_ids
 * @param bool  $components  order_item_components is there
 * @return string[]  one query each
 */
function erp_order_profit_waiting_sql($product_ids, $components)
{
    $in = implode(',', array_map('intval', $product_ids));
    $waiting = function ($table, $item, $where, $without) use ($in) {
        return "SELECT DISTINCT " . $table . ".order_id FROM " . $table . "
            INNER JOIN erp_order_profit ON erp_order_profit.order_id = " . $table . ".order_id
            LEFT JOIN erp_order_costs ON erp_order_costs.order_id = " . $table . ".order_id
                AND erp_order_costs.kind = 'product' AND erp_order_costs.source_ref = CONCAT('item:', " . $item . ")
            WHERE " . $table . ".product_id IN (" . $in . ") AND " . $where . "
                AND " . $without . " AND (erp_order_profit.state = 'incomplete'
                    OR NOT EXISTS (SELECT 1 FROM erp_order_costs AS whole WHERE whole.order_id = " . $table . ".order_id
                        AND whole.kind = 'product' AND whole.source = 'invoice'))";
    };

    $sql = array($waiting('order_items', 'order_items.id', 'order_items.saved_for_later = 0', 'erp_order_costs.id IS NULL'));

    if ($components) {
        $sql[] = $waiting('order_item_components', 'order_item_components.order_item_id', 'order_item_components.unit_cost <= 0',
            "(erp_order_costs.id IS NULL OR erp_order_costs.source = 'bundle')");
    }

    return $sql;
}

/**
 * Mark the orders that wait for the cost of one of these products
 * (erp_order_profit_waiting_sql()), so the pass computes them again.
 *
 * @param int[] $product_ids
 * @param bool  $components  look at the parts of bundles too
 * @return bool  false when a write failed
 */
function erp_order_profit_mark_waiting($product_ids, $components)
{
    $orders = array();

    foreach (erp_order_profit_waiting_sql($product_ids, $components) as $waiting) {
        foreach ((array) db_values($waiting) as $order_id) {
            $orders[(int) $order_id] = (int) $order_id;
        }
    }

    foreach (array_chunk($orders, 500) as $chunk) {
        if (db("UPDATE erp_order_profit SET stale = 1 WHERE order_id IN (" . implode(',', $chunk) . ")") === false) {
            return false;
        }
    }

    return true;
}

/**
 * Where the look for new exchange rates goes on. A currency counts as new
 * when it has a rate now and had none at the last look; a rate that only
 * changed is not new, one taken away is forgotten and new when it comes back.
 * Pure.
 *
 * @param string   $kept  ERP_ORDER_PROFIT_RATES_SEEN
 * @param string[] $now   the currencies with a rate now, upper case
 * @return array ['known' => string[], 'new' => string[], 'after' => int]
 */
function erp_order_profit_rates_new($kept, $now)
{
    $parts = array_pad(explode('|', (string) $kept), 3, '');
    $known = array_values(array_intersect(array_filter(explode(',', $parts[0])), $now));
    $new = array_values(array_diff($now, $known));
    sort($known);
    sort($new);

    // The place holds for the very currencies it was kept for.
    return array('known' => $known, 'new' => $new, 'after' => (implode(',', $new) === $parts[1]) ? (int) $parts[2] : 0);
}

/**
 * The products with a supplier feed's buy price in one of these currencies,
 * by id. Pure.
 *
 * @param string[] $codes  ISO codes, upper case
 * @param int      $after  the last product already read
 * @return string
 */
function erp_order_profit_rated_sql($codes, $after)
{
    $codes = array_filter($codes, function ($code) {
        return preg_match('/^[A-Z]{3}$/', (string) $code) === 1;
    });

    return "SELECT DISTINCT product_id FROM supplier_feed_items
        WHERE product_id > " . (int) $after . " AND currency IN ('" . implode("','", $codes) . "') AND buy_price > 0 AND dismissed = 0
        ORDER BY product_id LIMIT " . ERP_ORDER_PROFIT_COST_BATCH;
}

/**
 * Mark the incomplete orders whose supplier feed's price can be converted
 * since the last look: its currency had no exchange rate then. It starts from
 * the currencies that are new, so a run without one reads no order and no
 * feed. The first look takes every currency for new and so finds the orders
 * that have waited since before. A line that has its cost row is not waiting:
 * no later change of a rate rewrites it.
 *
 * @param callable $time_left  Seconds left in this run
 * @return string  done|more|error
 */
function erp_order_profit_mark_rated($time_left)
{
    if (!pg_schema_has('supplier_feed_items') || !erp_order_profit_supplier_ready()) {
        return 'done';
    }

    $now = array();

    // The base currency's own prices need no rate.
    foreach (array_merge(db_values("SELECT code FROM currencies WHERE exchange_rate > 0"), array(erp_base_currency())) as $code) {
        $code = strtoupper(trim((string) $code));

        if (preg_match('/^[A-Z]{3}$/', $code) === 1) {
            $now[$code] = $code;
        }
    }

    $kept = (string) pg_config_text(ERP_ORDER_PROFIT_RATES_SEEN);
    $look = erp_order_profit_rates_new($kept, array_values($now));
    $after = $look['after'];

    while (!empty($look['new'])) {
        $products = db_values(erp_order_profit_rated_sql($look['new'], $after));

        // A bundle's parts take no feed price.
        if (!empty($products) && !erp_order_profit_mark_waiting($products, false)) {
            return 'error';
        }

        if (count($products) < ERP_ORDER_PROFIT_COST_BATCH) {
            break;
        }

        $after = (int) end($products);

        if (call_user_func($time_left) <= 0) {
            pg_config_text_save(ERP_ORDER_PROFIT_RATES_SEEN, implode(',', $look['known']) . '|' . implode(',', $look['new']) . '|' . $after);

            return 'more';
        }
    }

    sort($now);
    $seen = implode(',', $now);

    if ($seen !== $kept) {
        pg_config_text_save(ERP_ORDER_PROFIT_RATES_SEEN, $seen);
    }

    return 'done';
}

/**
 * Mark the incomplete orders whose missing cost came since the last look, so
 * the pass computes them again. It starts from the products that were given
 * a cost, not from the incomplete orders: those with no cost to come are
 * never read. The first look goes through every known cost and so finds the
 * orders that have waited since before. A line that has its cost row is not
 * waiting, so a later average rewrites nothing.
 *
 * @param callable $time_left  Seconds left in this run
 * @return string  done|more|error
 */
function erp_order_profit_mark_costed($time_left)
{
    $costs = pg_schema_has('erp_product_costs');
    $feeds = pg_schema_has('supplier_feed_items') && erp_order_profit_supplier_ready();
    $components = pg_schema_has('order_item_components');
    $latest = time() - ERP_ORDER_PROFIT_COST_OVERLAP;
    $seen = array_pad(explode('|', (string) pg_config_text(ERP_ORDER_PROFIT_COSTS_SEEN)), 2, '0');
    $since = (int) $seen[0];
    $after = (int) $seen[1];
    $sql = erp_order_profit_new_costs_sql($since, $after, $costs, $feeds);

    while ($sql !== '') {
        $products = db_items($sql);

        if (!is_array($products) || empty($products)) {
            break;
        }

        if (!erp_order_profit_mark_waiting(array_unique(array_column($products, 'product_id')), $components)) {
            return 'error';
        }

        if (count($products) < ERP_ORDER_PROFIT_COST_BATCH) {
            break;
        }

        $last = end($products);
        $since = (int) $last['given_at'];
        $after = (int) $last['product_id'];

        if (call_user_func($time_left) <= 0) {
            pg_config_text_save(ERP_ORDER_PROFIT_COSTS_SEEN, ($since > $latest) ? $latest . '|0' : $since . '|' . $after);

            return 'more';
        }

        $sql = erp_order_profit_new_costs_sql($since, $after, $costs, $feeds);
    }

    pg_config_text_save(ERP_ORDER_PROFIT_COSTS_SEEN, $latest . '|0');

    return 'done';
}

/**
 * The read of one batch of the orders finished and never computed. A run's
 * next batch starts after its last order: read from the first order again,
 * each batch of a first fill walks past every order the fill has done.
 *
 * @param string $columns erp_order_profit_order_columns()
 * @param int    $after   the last order of the run's batch before, 0 for the first
 * @return string
 */
function erp_order_profit_new_sql($columns, $after)
{
    return "SELECT " . $columns . " FROM orders
        LEFT JOIN erp_order_profit ON erp_order_profit.order_id = orders.id
        WHERE " . erp_order_billable_sql('orders.status') . " AND erp_order_profit.order_id IS NULL
            AND orders.id > " . (int) $after . "
        ORDER BY orders.id LIMIT " . ERP_ORDER_PROFIT_BATCH;
}

/**
 * The profit pass: the orders whose missing cost, or the exchange rate their
 * supplier feed's price waited for, has come are marked, then
 * orders marked to compute again, then finished orders with
 * no profit row yet, then a rolling recheck of the computed ones (a refund,
 * an invoice, a cancellation changes the basis). Resumable: each part stops
 * when the budget runs out, and the recheck's place is kept in config_text.
 *
 * With the Accounting module off it reads and writes nothing.
 *
 * @param callable  $time_left  Seconds left in this run
 * @param bool|null $enabled    Whether the Accounting module is on; null reads ERP_ENABLED
 * @return array ['reason' => off|done|more|error, 'done' => int]
 */
function erp_order_profit_run($time_left, $enabled = null)
{
    if ($enabled === null) {
        $enabled = defined('ERP_ENABLED') && ERP_ENABLED;
    }

    if (!$enabled) {
        return array('reason' => 'off', 'done' => 0);
    }

    if (!erp_order_profit_ready() || !waf_table_has_column('orders', 'erp_invoice_id')) {
        return array('reason' => 'off', 'done' => 0);
    }

    // The costs are kept in the base: none is read while the shop's move to
    // another one is half way through them.
    if (pg_base_move_erp_refusal() !== '') {
        return array('reason' => 'more', 'done' => 0);
    }

    $rates = erp_order_profit_rates();
    $columns = erp_order_profit_order_columns();
    $done = 0;
    $marked = erp_order_profit_mark_costed($time_left);

    if ($marked === 'done') {
        $marked = erp_order_profit_mark_rated($time_left);
    }

    if ($marked !== 'done') {
        return array('reason' => $marked, 'done' => 0);
    }

    // Marked by a writer of a real cost, or because a missing cost came: a
    // batch done is marked no more, so the same read finds the next one.
    $marked_sql = "SELECT " . $columns . " FROM erp_order_profit
        INNER JOIN orders ON orders.id = erp_order_profit.order_id
        WHERE erp_order_profit.stale = 1 ORDER BY erp_order_profit.order_id LIMIT " . ERP_ORDER_PROFIT_BATCH;

    foreach (array('marked', 'new') as $part) {
        $after = 0;

        while (true) {
            $sql = ($part === 'marked') ? $marked_sql : erp_order_profit_new_sql($columns, $after);
            $orders = erp_order_profit_with_returns(erp_order_profit_with_unsent(erp_order_profit_with_charge_tax(erp_order_profit_with_gift_cards(erp_order_profit_with_costless(db_items($sql))))));

            if (empty($orders)) {
                break;
            }

            foreach ($orders as $order) {
                if (!erp_order_profit_order($order, $rates)) {
                    return array('reason' => 'error', 'done' => $done);
                }

                $done++;
                $after = (int) $order['id'];

                if (call_user_func($time_left) <= 0) {
                    return array('reason' => 'more', 'done' => $done);
                }
            }
        }
    }

    // The recheck: computed orders whose figures changed since.
    $cursor = (int) pg_config_text(ERP_ORDER_PROFIT_CURSOR);

    while (true) {
        $rows = erp_order_profit_with_returns(erp_order_profit_with_unsent(erp_order_profit_with_charge_tax(erp_order_profit_with_gift_cards(erp_order_profit_with_costless(db_items("SELECT " . $columns . ", erp_order_profit.order_id AS profit_order_id,
                erp_order_profit.basis AS profit_basis
            FROM erp_order_profit
            LEFT JOIN orders ON orders.id = erp_order_profit.order_id
            WHERE erp_order_profit.order_id > '" . $cursor . "'
            ORDER BY erp_order_profit.order_id LIMIT " . ERP_ORDER_PROFIT_BATCH))))));

        if (empty($rows)) {
            pg_config_text_save(ERP_ORDER_PROFIT_CURSOR, '0');

            return array('reason' => 'done', 'done' => $done);
        }

        foreach ($rows as $row) {
            $cursor = (int) $row['profit_order_id'];

            if ((int) $row['id'] <= 0) {
                // The order is gone (deleted outside delete_order.php).
                erp_order_profit_forget($cursor);
                continue;
            }

            if (erp_order_profit_basis($row) !== (string) $row['profit_basis']) {
                if (!erp_order_profit_order($row, $rates)) {
                    return array('reason' => 'error', 'done' => $done);
                }

                $done++;
            }
        }

        pg_config_text_save(ERP_ORDER_PROFIT_CURSOR, (string) $cursor);

        if (call_user_func($time_left) <= 0) {
            return array('reason' => 'more', 'done' => $done);
        }
    }
}

/**
 * The currency an order's figures are in and its rate.
 *
 * @param int $order_id
 * @return array ['currency' => code, 'rate' => float|null] (pg_order_card_rate())
 */
function erp_order_profit_unit($order_id)
{
    $base = erp_base_currency();
    $order = pg_order_charged_ready()
        ? db_item("SELECT charged_currency, charged_rate FROM orders WHERE id = '" . (int) $order_id . "' LIMIT 1")
        : null;
    $order = is_array($order) ? $order : array();

    return array('currency' => pg_order_amount_currency($order, $base), 'rate' => pg_order_card_rate($order, $base));
}

/**
 * Units of an order's currency per unit of another on a day, both through the
 * base currency.
 *
 * @param string     $code
 * @param string     $date        Y-m-d
 * @param float|null $order_rate  pg_order_card_rate()
 * @return float  0 when a rate is missing
 */
function erp_order_profit_day_rate($code, $date, $order_rate)
{
    if ($order_rate === null) {
        return 0.0;
    }

    $rate = erp_fx_rate_for($code, $date);

    return is_array($rate) ? ((float) $rate['rate']) / $order_rate : 0.0;
}

/**
 * A payment service's fee in the order's own currency, in minor units: as
 * answered when it is in that currency; otherwise converted with
 * erp_to_step() at the rate the service converted the payment at, else at the
 * day's rate. Null when it cannot be converted or is not a fee.
 *
 * @param array  $fee            pg_payment_answer(): fee, fee_currency, fee_rate
 * @param string $base_currency  the order's currency
 * @param float  $day_rate       units of it per unit of fee_currency on the day; 0 when none
 * @return int|null
 */
function erp_order_profit_fee_amount($fee, $base_currency, $day_rate)
{
    $amount = (is_array($fee) && isset($fee['fee'])) ? $fee['fee'] : null;

    if (!is_int($amount) || ($amount < 0)) {
        return null;
    }

    $currency = strtoupper(trim((string) ($fee['fee_currency'] ?? '')));

    if (($currency === '') || ($currency === strtoupper(trim((string) $base_currency)))) {
        return $amount;
    }

    $rate = (float) ($fee['fee_rate'] ?? 0);

    if (!($rate > 0)) {
        $rate = (float) $day_rate;
    }

    if (!($rate > 0) || ($rate > ERP_MAX_EXCHANGE_RATE) || !erp_base_amount_fits($amount, $rate)) {
        return null;
    }

    return erp_to_step($amount, $rate, pg_currency_minor_step($base_currency));
}

/**
 * Record the fee a payment service kept for an order as its payment cost
 * (source gateway, ERP_ORDER_PROFIT_GATEWAY_REF), and ask the pass to compute
 * the order again: the real fee replaces the payment method's typed rate.
 * Nothing else is written: no receipt, till, bank or account move.
 *
 * With the Accounting module off it reads and writes nothing.
 *
 * @param int       $order_id
 * @param array     $fee      pg_payment_answer(): fee, fee_currency, fee_rate
 * @param bool|null $enabled  Whether the Accounting module is on; null reads ERP_ENABLED
 * @return bool  whether a row was written
 */
function erp_order_profit_record_fee($order_id, $fee, $enabled = null)
{
    if ($enabled === null) {
        $enabled = defined('ERP_ENABLED') && ERP_ENABLED;
    }

    $order_id = (int) $order_id;

    if (!$enabled || ($order_id <= 0) || !is_array($fee) || !isset($fee['fee']) || !is_int($fee['fee']) || !erp_order_profit_ready()) {
        return false;
    }

    $unit = erp_order_profit_unit($order_id);
    $currency = strtoupper(trim((string) ($fee['fee_currency'] ?? '')));
    $day_rate = 0.0;

    if (($currency !== '') && ($currency !== $unit['currency']) && !((float) ($fee['fee_rate'] ?? 0) > 0)) {
        $day_rate = erp_order_profit_day_rate($currency, date('Y-m-d'), $unit['rate']);
    }

    $amount = erp_order_profit_fee_amount($fee, $unit['currency'], $day_rate);

    if ($amount === null) {
        log_activity(pg_log_lang(array('string' => 'The payment fee of order #{var:1} ({var:2} minor units of {var:3}) could not be converted into {var:4}: no exchange rate. The typed rate stays.',
            'vars' => array($order_id, $fee['fee'], $currency, $unit['currency']))));

        return false;
    }

    $now = time();

    $ok = db_q("INSERT INTO erp_order_costs (order_id, kind, source, source_ref, amount, created_at, updated_at)
        VALUES (?, 'payment', 'gateway', ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE source = VALUES(source), amount = VALUES(amount), updated_at = VALUES(updated_at)",
        array($order_id, ERP_ORDER_PROFIT_GATEWAY_REF, $amount, $now, $now)) !== false;

    if ($ok) {
        erp_order_profit_mark($order_id);
    }

    return $ok;
}

/* ---------------------------------------------------------------------------
   Label prices: the shipping cost a carrier label service charged
   --------------------------------------------------------------------------- */

/**
 * The source_ref of a label's cost row: 'label:' and the shipment_labels id,
 * so each label of an order (several addresses, a return label) is its own
 * row and making the same label's row again changes nothing. Pure.
 *
 * @param int $label_id shipment_labels.id
 * @return string
 */
function erp_order_profit_label_ref($label_id)
{
    return 'label:' . (int) $label_id;
}

/**
 * A label's price in minor units of the order's currency, or null when it
 * cannot be had. The service's decimal is read at two places, half away from
 * zero (erp_decimal_units()); a price in another currency is converted at
 * the rate of the label's day (erp_to_step()). Pure.
 *
 * @param array      $price    pg_label_price_normalize(): value, currency
 * @param string     $currency the order's currency (the unit of orders.total)
 * @param float|null $rate     units of the order's currency per one unit of
 *                             the price's; null or 0 when none is recorded
 * @return int|null
 */
function erp_order_profit_label_amount($price, $currency, $rate)
{
    if (!is_array($price) || !isset($price['value'], $price['currency'])
        || (preg_match('/^\d{1,12}(\.\d{1,6})?$/', (string) $price['value']) !== 1)) {
        return null;
    }

    $amount = (int) round(erp_decimal_units((string) $price['value'], 2));
    $currency = strtoupper(trim((string) $currency));

    if (($currency === '') || (strtoupper((string) $price['currency']) === $currency)) {
        return $amount;
    }

    if (($rate === null) || ((float) $rate <= 0)) {
        return null;
    }

    return erp_to_step($amount, (float) $rate, pg_currency_minor_step($currency));
}

/**
 * Record what a label cost as the order's shipping cost (kind shipping,
 * source label), replacing the rate typed for the order's shipping method,
 * and ask the pass to compute the order again. Nothing is read or written
 * while Accounting is off, and nothing beside the cost row: no receipt, till,
 * bank or account move.
 *
 * @param int   $order_id
 * @param int   $label_id shipment_labels.id
 * @param array $price    pg_label_answer() price
 * @param int   $now      unix time the label was made: the day of the rate
 * @return bool whether a row was written
 */
function erp_order_profit_label_record($order_id, $label_id, $price, $now)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !erp_order_profit_ready() || empty($price) || ((int) $label_id <= 0)) {
        return false;
    }

    $unit = erp_order_profit_unit($order_id);
    $currency = $unit['currency'];
    $code = strtoupper((string) $price['currency']);
    $rate = ($code !== $currency) ? erp_order_profit_day_rate($code, date('Y-m-d', (int) $now), $unit['rate']) : null;

    $amount = erp_order_profit_label_amount($price, $currency, $rate);

    if ($amount === null) {
        return false;
    }

    $ok = db_q("INSERT INTO erp_order_costs (order_id, kind, source, source_ref, amount, created_at, updated_at)
        VALUES (?, 'shipping', 'label', ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE source = VALUES(source), amount = VALUES(amount), updated_at = VALUES(updated_at)",
        array((int) $order_id, erp_order_profit_label_ref($label_id), $amount, (int) $now, (int) $now)) !== false;

    if ($ok) {
        erp_order_profit_mark($order_id);
    }

    return $ok;
}

/**
 * Remove a cancelled label's cost row and ask the pass to compute the order
 * again: with no label row left, the rate typed for its method comes back.
 * Nothing is read or written while Accounting is off.
 *
 * @param int $order_id
 * @param int $label_id shipment_labels.id
 * @return bool
 */
function erp_order_profit_label_forget($order_id, $label_id)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || !erp_order_profit_ready()) {
        return false;
    }

    $ok = db_q("DELETE FROM erp_order_costs WHERE order_id = ? AND kind = 'shipping' AND source = 'label' AND source_ref = ?",
        array((int) $order_id, erp_order_profit_label_ref($label_id))) !== false;

    if ($ok) {
        erp_order_profit_mark($order_id);
    }

    return $ok;
}
