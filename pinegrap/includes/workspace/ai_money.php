<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the money in what an assistant's reading tools answer. The
 * tables and the Site API keep an amount as whole hundredths (6490 is
 * 64.90, 500000 is 5,000 yen). A model that is handed the bare figure tells
 * it now as 64.90 and now as 6,490.00, so every reading tool passes its
 * answer through here: an amount becomes text, as the site shows it, in the
 * currency it is kept in ("$64.90", "€64.90", "¥5,000").
 *
 * Where a change takes the amount, the hundredths stand beside it under a
 * name that says so ("price": "$64.90", "price_minor": 6490), so what was
 * read is written again without being worked out.
 *
 * The Site API and its MCP twin answer hundredths, as they tell outside
 * applications; only what a tool of ws_ai_step() reads is changed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What a tool that reads records says about the money in its answer; the
// second part is for who may propose a change, not for a side read.
define('WS_AI_MONEY_MINOR', '. A name ending in _minor is the same amount in minor units (hundredths, also in yen), as a change takes it');
define('WS_AI_MONEY_TOLD', 'Money is written as the site shows it, with its currency: tell it as it is written' . WS_AI_MONEY_MINOR);

/**
 * The names an amount has in what is read. A name that is money in some
 * answers and a count, a percentage or a place in others lists the answers
 * where it is money: kinds of read_site and read_module, "report:" and a
 * report of read_report. Pure.
 *
 * @return array name => true, or a list of kinds
 */
function ws_ai_money_names()
{
    static $names = null;

    if ($names !== null) {
        return $names;
    }

    $names = array_fill_keys(array(
        // Orders, products and the store's settings.
        'price', 'compare_at_price', 'extra_shipping_cost', 'subtotal', 'discount', 'tax', 'shipping', 'surcharge', 'gift_card',
        'gift_card_discount', 'installment_charges', 'refunded_amount', 'parasut_invoice_total', 'new_amount', 'old_balance', 'new_balance',
        'base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate', 'from_subtotal', 'min_subtotal', 'trigger_subtotal',
        'deposit_refunded', 'refund_suggested', 'paid_back_by_hand', 'kept_amount', 'return_paid', 'paid_by_return', 'buyer_pays', 'buyer_gets_back',
        // Accounting documents, accounts and tills.
        'amounts', 'amount_base', 'balance', 'balance_fc', 'credit_limit', 'credit_owed', 'unit_price', 'discount_amount', 'tax_total', 'tax2',
        'tax2_amount', 'withholding', 'withholding_amount', 'line_total', 'grand_total', 'grand_total_base', 'paid', 'over_allocated',
        'unallocated', 'held_deposit', 'own_debt', 'unexplained', 'deposit_left', 'cash_rounding', 'net_amount', 'tax_amount', 'total_amount', 'net_base', 'tax_base',
        'total_base', 'unit_cost', 'cost_total', 'dead_value', 'difference_value',
        // Reports.
        'base_total', 'net_sales', 'base_net_sales', 'gift_cards_sold', 'return_paid', 'returned_goods', 'order_total', 'revenue', 'first_value', 'returning_value',
        'cost', 'cost_product', 'cost_payment', 'cost_marketplace', 'cost_shipping', 'cost_other', 'net', 'profit', 'average_price',
        'target_price', 'on_behalf_invoiced', 'in', 'out', 'cash', 'opening', 'openings', 'closing', 'exchange_difference', 'today_in', 'today_out', 'today_net',
        'current', 'd1_30', 'd31_60', 'd61_90', 'd90p', 'overdue', 'due_soon', 'sales', 'order_sales', 'returns', 'cogs', 'cogs_estimated',
        'gross', 'expenses', 'goods_lost', 'goods_sent_again', 'given_up', 'purchase_costs', 'deductible_tax', 'unpaid', 'returns_in_cogs', 'without_goods',
        'without_goods_in_cogs', 'stock_counts', 'short_picks', 'invoiced', 'paid_on', 'still_to_pay_on', 'vat', 'calculated', 'deductible',
        'deductible_purchases', 'deductible_expenses', 'expense_not_deductible', 'tax2_calculated', 'tax2_deductible', 'withheld_sales',
        'withheld_purchases', 'on_behalf_tax', 'before_books_tax', 'outside_tax',
    ), true) + array(
        'total'      => array('orders', 'report:sales', 'report:aging', 'report:erp_dashboard', 'report:profit', 'report:vat', 'report:cash_forecast'),
        'value'      => array('report:customer_value'),
        'position'   => array('report:cash_forecast'),
        'open'       => array('invoices'),
        'difference' => array('report:vat'),
        'amount'     => array(
            'orders', 'returns', 'return', 'offers', 'commissions', 'commission', 'recurring_commissions', 'gift_cards', 'gift_card', 'subscription',
            'accounts', 'account_transactions', 'invoices', 'receipts', 'cheques', 'order_profit', 'report:vat', 'report:aging', 'report:cash_forecast',
        ),
    );

    return $names;
}

/**
 * The names whose amount a change may take, and the answers they are read
 * in: there the hundredths stand beside the text. Pure.
 *
 * @param string $kind
 * @param string $name
 * @return bool
 */
function ws_ai_money_written($kind, $name)
{
    $orders = array('price', 'total', 'refunded_amount');
    $rates = array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate', 'from_subtotal', 'rate');
    $written = array(
        'products'         => array('price', 'compare_at_price', 'extra_shipping_cost'),
        'orders'           => $orders,
        'returns'          => array('amount', 'refund_suggested'),
        'return'           => array('amount', 'refund_suggested'),
        'offers'           => array('amount', 'min_subtotal', 'trigger_subtotal'),
        'gift_cards'       => array('amount', 'balance'),
        'gift_card'        => array('amount', 'balance'),
        'shipping_methods' => $rates,
        'shipping_method'  => $rates,
        'zones'            => $rates,
        'shipping_zone'    => $rates,
        'accounts'         => array('credit_limit'),
        'invoices'         => array('unit_price'),
        'quotes'           => array('unit_price'),
        'quote_templates'  => array('unit_price'),
        'purchase_orders'  => array('unit_price'),
    );

    return in_array($name, $written[$kind] ?? array(), true);
}

/**
 * Whether a figure is money. Pure.
 *
 * @param string $kind ws_ai_money_names()
 * @param string $name the figure's name
 * @param array  $node what it stands in
 * @return bool
 */
function ws_ai_money_is($kind, $name, $node = array())
{
    // A shipping price's step: from this subtotal on, this rate. Any other
    // rate is a percentage.
    if ($name === 'rate') {
        return array_key_exists('from_subtotal', $node);
    }

    $where = ws_ai_money_names()[$name] ?? false;

    return is_array($where) ? in_array($kind, $where, true) : $where;
}

/**
 * Whether an amount is in the store's own currency although what it stands
 * in names another: the worked-out *_base figures, an account's balance and
 * limit beside the account's currency, a till's movements in the cash flow.
 * Pure.
 *
 * @param string $kind
 * @param string $name
 * @return bool
 */
function ws_ai_money_in_base($kind, $name)
{
    return ($kind === 'report:cash_flow') || (substr($name, -5) === '_base') || (strncmp($name, 'base_', 5) === 0)
        || (($kind === 'accounts') && in_array($name, array('balance', 'credit_limit', 'credit_owed'), true));
}

/**
 * An amount as a model reads it: as the site shows it, in its currency.
 *
 * @param int|float  $minor    hundredths, in every currency
 * @param string     $currency ISO code, '' for the store's own
 * @param array|null $symbols  code => symbol; null reads the store's currencies
 * @return string
 */
function ws_ai_money_text($minor, $currency = '', $symbols = null)
{
    $text = ws_order_money_out(array('charged_currency' => (string) $currency), (int) round((float) $minor), $symbols);

    return $text . (((string) $currency !== '') ? ws_ai_money_code((string) $currency, $symbols) : '');
}

/**
 * The code to write after an amount whose currency has the sign of the
 * store's own ("$100.00 CAD" where the store sells in USD): alone it would be
 * told as the store's. Pure when the signs are given.
 *
 * @param string     $currency
 * @param array|null $symbols  code => symbol; null reads the store's currencies
 * @param string     $base     the store's own code, '' for this store's
 * @return string ' CAD', or '' where the sign tells it
 */
function ws_ai_money_code($currency, $symbols = null, $base = '')
{
    $currency = pg_order_currency_code($currency);
    $base = pg_order_currency_code(($base !== '') ? $base : (defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : ''));

    if (($currency === '') || ($base === '') || ($currency === $base)) {
        return '';
    }

    if ($symbols === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
        $symbols = array_map(function ($row) {
            return $row['symbol'];
        }, ws_change_currencies());
    }

    $own = trim((string) ($symbols[$currency] ?? ''));

    return (($own !== '') && ($own === trim((string) ($symbols[$base] ?? '')))) ? ' ' . $currency : '';
}

/**
 * An account's credit limit as Edit Account means it: none, or the amount.
 *
 * @param mixed $minor
 * @return mixed
 */
function ws_ai_money_limit($minor)
{
    return !is_numeric($minor) ? $minor : (((int) $minor > 0) ? ws_ai_money_text($minor) : lang('No limit'));
}

/**
 * Who owes whom by an account's balance, as Edit Account says it. Pure but
 * for lang().
 *
 * @param int $balance
 * @return string '' for a balance of nothing
 */
function ws_ai_money_side($balance)
{
    return ((int) $balance > 0) ? lang('owes you') : (((int) $balance < 0) ? lang('you owe') : '');
}

/**
 * A document line's price finer than a hundredth ("0.085"), as the ERP
 * prints it, in the document's currency.
 *
 * @param string $exact
 * @param string $currency '' for the store's own
 * @return string
 */
function ws_ai_money_exact_text($exact, $currency = '')
{
    ws_erp_money_out(0, $currency);

    return html_entity_decode(erp_price_out((string) $exact, ($currency !== '') ? $currency : (defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * The currency an order is kept in, for a record that names its order and
 * not the currency (a return, a booking's deposit).
 *
 * @param int $order_id
 * @return string '' for the store's own
 */
function ws_ai_money_order_currency($order_id)
{
    static $known = array();

    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_order_charged_ready()) {
        return '';
    }

    if (!isset($known[$order_id])) {
        $known[$order_id] = pg_order_amount_currency((array) db_item("SELECT id, status, order_date, charged_currency FROM orders WHERE id = '" . $order_id . "'"), defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    }

    return $known[$order_id];
}

/**
 * A product's own prices by market, each in its market's currency.
 *
 * @param array $prices market id => hundredths
 * @return array market id => text
 */
function ws_ai_money_markets($prices)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/price_history.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/markets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/market_prices.php');

    $markets = pg_market_prices_markets(array_keys($prices));
    $out = array();

    foreach ($prices as $id => $minor) {
        $out[$id] = is_numeric($minor) ? ws_ai_money_text($minor, isset($markets[$id]) ? pg_market_price_currency($markets[$id]) : '') : $minor;
    }

    return $out;
}

/**
 * The steps of a shipping price as a change takes them ("50000: 0"), with
 * their two amounts written.
 *
 * @param array $lines
 * @return string[]
 */
function ws_ai_money_steps($lines)
{
    return array_map(function ($line) {
        $pair = array_map('trim', explode(':', (string) $line, 2));

        return ((count($pair) === 2) && is_numeric($pair[0]) && is_numeric($pair[1]))
            ? 'from ' . ws_ai_money_text($pair[0]) . ': ' . ws_ai_money_text($pair[1]) : (string) $line;
    }, $lines);
}

/**
 * What was read, its amounts written with their currency
 * (ws_ai_money_text()): that of the nearest part that names one, else of the
 * record's order, else the store's own.
 *
 * @param array    $node
 * @param string   $kind     a kind of read_site or read_module, "report:"
 *                           and a report, or a record's type
 * @param string   $currency of what this part stands in
 * @param callable $text     function ($minor, $currency): string
 * @param callable $order    function ($order_id): string, the order's currency
 * @return array
 */
function ws_ai_money_tell($node, $kind, $currency = '', $text = 'ws_ai_money_text', $order = 'ws_ai_money_order_currency')
{
    foreach (array('currency', 'currency_code') as $name) {
        if (isset($node[$name]) && is_string($node[$name]) && preg_match('/^[A-Za-z]{3}$/D', $node[$name])) {
            $currency = strtoupper($node[$name]);
        }
    }

    // An order's currency is asked for once an amount is met.
    if (in_array($kind, array('returns', 'return', 'bookings'), true) && !empty($node['order_id'])) {
        $currency = (int) $node['order_id'];
    }

    $out = array();

    foreach ($node as $name => $value) {
        $figure = is_int($value) || is_float($value);

        if (($name === 'market_prices') && is_array($value) && $value) {
            $out[$name] = ws_ai_money_markets($value);
            $out[$name . '_minor'] = $value;
        } elseif (($name === 'base_rates') && is_array($value) && is_string(reset($value))) {
            $out[$name] = ws_ai_money_steps($value);
            $out[$name . '_minor'] = $value;
        } elseif (($name === 'amounts') && is_array($value)) {
            $out[$name] = array_map(function ($minor) use ($text, $currency) {
                return is_int($minor) ? call_user_func($text, $minor, $currency) : $minor;
            }, $value);
        } elseif (is_array($value)) {
            $out[$name] = ws_ai_money_tell($value, $kind, $currency, $text, $order);
        } elseif (!$figure || is_int($name) || !ws_ai_money_is($kind, $name, $node)) {
            $out[$name] = $value;
        } else {
            $currency = is_int($currency) ? (string) call_user_func($order, $currency) : $currency;
            $in = ws_ai_money_in_base($kind, $name) ? '' : $currency;
            $exact = is_string($node[$name . '_exact'] ?? null) ? $node[$name . '_exact'] : '';

            // A price finer than a hundredth: its rounded twin is no price
            // to tell or to write again.
            if (preg_match('/\.\d{3,}$/D', $exact)) {
                $out[$name] = ws_ai_money_exact_text($exact, $in);
                continue;
            }

            $out[$name] = (($kind === 'accounts') && ($name === 'credit_limit') && ((int) $value === 0)) ? ws_ai_money_limit(0) : call_user_func($text, $value, $in);

            // A minus alone does not tell who owes whom.
            if (($kind === 'accounts') && in_array($name, array('balance', 'balance_fc'), true) && (ws_ai_money_side($value) !== '')) {
                $out[$name . '_side'] = ws_ai_money_side($value);
            }

            if (ws_ai_money_written($kind, $name)) {
                $out[$name . '_minor'] = $value;
            }
        }
    }

    return $out;
}

/**
 * A route's answer (ws_report_ai_route_run()) with its amounts written; a
 * refusal as it is.
 *
 * @param array  $done status, body
 * @param string $kind a kind of read_site or read_module
 * @param bool   $sums whether a side read is to add up its rows
 * @return array status, body
 */
function ws_ai_money_run($done, $kind, $sums = false)
{
    if (((int) ($done['status'] ?? 0) === 200) && is_array($done['body'] ?? null)) {
        $body = $done['body'];
        $done['body'] = ws_ai_money_tell($body, $kind);

        if ($sums) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_side_read_sum.php');
            $done['body'] = ws_side_read_amounts_put($done['body'], $body, $kind);
        }
    }

    return $done;
}

/**
 * A record's fields as read_record gives them, by the kinds of value a
 * change takes (ws_change_types()).
 *
 * @param string $type   a kind of change
 * @param array  $fields ws_ai_record_present()'s fields
 * @param array|null $types ws_change_types(), read here when left out
 * @return array
 */
function ws_ai_money_fields($type, $fields, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $known = $types[$type]['fields'] ?? array();
    $currency = is_string($fields['currency'] ?? null) ? $fields['currency'] : '';
    $out = array();

    foreach ($fields as $name => $value) {
        $kind = $known[$name][0] ?? '';
        $of = (substr((string) $name, -6) === '_shown') ? substr($name, 0, -6) : '';

        if (($of !== '') && (($known[$of][0] ?? '') === 'money')) {
            continue;
        }

        if (($kind === 'money') && is_numeric($value)) {
            $out[$name] = (($type === 'erp_account') && ($name === 'credit_limit')) ? ws_ai_money_limit($value) : ws_ai_money_text($value);
            $out[$name . '_minor'] = (int) $value;
        } elseif (($kind === 'market_prices') && is_array($value) && $value) {
            $out[$name] = ws_ai_money_markets($value);
            $out[$name . '_minor'] = $value;
        } elseif (($kind === 'erp_lines') && is_array($value)) {
            $out[$name] = ws_ai_money_tell($value, 'quotes', $currency);
        } else {
            $out[$name] = $value;
        }
    }

    return $out;
}

/**
 * The stored amounts of an order that read_record tells: those that make up
 * its total, as the Site API's order carries them
 * (api_order_money_fields()), the total and what was given back. Pure.
 *
 * @return string[] columns of orders
 */
function ws_ai_money_order_columns()
{
    return array('subtotal', 'discount', 'shipping', 'tax', 'surcharge', 'gift_card_discount', 'installment_charges', 'total', 'refunded_amount');
}

/**
 * An order's amounts as View Order's Payment card shows them. A fee or a
 * gift card the order does not have is left out; a discount, a shipping
 * price or a tax of nothing is told as nothing, or it would be taken for one
 * the order does not keep. Pure but for the money's text.
 *
 * @param array    $order    ws_ai_money_order_columns(), and prices_include_tax and refund_status where the site has them
 * @param string   $currency '' for the store's own
 * @param callable $text     function ($minor, $currency): string
 * @return array
 */
function ws_ai_money_order_amounts($order, $currency, $text = 'ws_ai_money_text')
{
    $amounts = array();

    foreach (ws_ai_money_order_columns() as $name) {
        $minor = (int) round((float) ($order[$name] ?? 0));

        if (($minor !== 0) || !in_array($name, array('surcharge', 'gift_card_discount', 'installment_charges'), true)) {
            $amounts[$name] = $minor;
        }
    }

    // A void and "Mark refund as processed" write no amount.
    $unnamed = ((string) ($order['refund_status'] ?? '') === 'refunded') && ($amounts['refunded_amount'] <= 0);

    if ($unnamed) {
        unset($amounts['refunded_amount']);
    }

    $out = ws_ai_money_tell($amounts, 'orders', $currency, $text);

    if ($unnamed) {
        $out['refund'] = 'refunded in full; the order keeps no amount of it';
    }

    if (array_key_exists('prices_include_tax', $order)) {
        $out['tax'] = pg_order_tax_words($order['prices_include_tax'], $amounts['tax'], $out['tax']);
        $out['prices_include_tax'] = !empty($order['prices_include_tax']);
    }

    return $out;
}

/**
 * read_record's answer about a record a change may be proposed for
 * (ws_ai_record_present()).
 *
 * @param string $type    the kind asked for, or its tag
 * @param array  $present
 * @return array
 */
function ws_ai_money_record($type, $present)
{
    if (empty($present['fields']) || !is_array($present['fields'])) {
        return $present;
    }

    $types = ws_change_types();

    if (!isset($types[$type])) {
        foreach ($types as $key => $info) {
            if ((string) $info['tag'] === $type) {
                $type = $key;
                break;
            }
        }
    }

    $present['fields'] = ws_ai_money_fields($type, $present['fields'], $types);

    if (($type === 'order') && preg_match('/:(\d+)>$/D', (string) ($present['tag'] ?? ''), $tag)) {
        $order = db_item("SELECT " . implode(', ', ws_ai_money_order_columns()) . (pg_schema_has('orders', 'prices_include_tax') ? ', prices_include_tax' : '')
            . (pg_schema_has('orders', 'refund_status') ? ', refund_status' : '')
            . " FROM orders WHERE id = '" . (int) $tag[1] . "'");

        if (is_array($order)) {
            $present += ws_ai_money_order_amounts($order, ws_ai_money_order_currency((int) $tag[1]));
        }
    }

    return $present;
}

/**
 * What search_records and read_record answer about the store's kinds that
 * keep their own reader (record_ai_site.php, ai_store_kinds.php): a row
 * names its kind.
 *
 * @param array $answer
 * @return array
 */
function ws_ai_money_rows($answer)
{
    if (isset($answer['results']) && is_array($answer['results'])) {
        $answer['results'] = array_map('ws_ai_money_rows', $answer['results']);

        return $answer;
    }

    // A note's words and a table row's cells carry their own reading.
    $kinds = array('return', 'subscription', 'gift_card', 'commission', 'shipping_method', 'shipping_zone');
    $type = is_string($answer['type'] ?? null) ? $answer['type'] : '';

    return in_array($type, $kinds, true) ? ws_ai_money_tell($answer, $type) : $answer;
}

/**
 * The fields a change card holds (ws_ai_changes.fields), its amounts
 * written: what was proposed is told in a later turn, to a further request
 * or to a second reader.
 *
 * @param string $type
 * @param array  $fields   {name, from, to} rows, field => value, or a bulk rule
 * @param array|null $types ws_change_types(), read here when left out
 * @param int    $record_id the record it is about, for the currency of its
 *                          amounts
 * @return array
 */
function ws_ai_money_card($type, $fields, $types = null, $record_id = 0)
{
    // A payment by the rows of its card (change_erp_payment.php).
    if (in_array($type, array('erp_invoice', 'order'), true) && in_array('cash_account_id', array_column($fields, 'name'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

        return ws_erp_payment_told($fields);
    }

    $types = ($types === null) ? ws_change_types() : $types;
    $known = ($types[$type]['fields'] ?? array()) + ($types[$type]['create'] ?? array());
    $money = function ($name) use ($known) {
        return is_scalar($name) && (($known[(string) $name][0] ?? '') === 'money');
    };
    $say = function ($value, $currency) {
        return is_numeric($value) ? ws_ai_money_text($value, $currency) : $value;
    };

    // A return's refund goes back in its order's currency, which the card
    // does not name; its figure is told without one, never with a wrong one.
    if ($type === 'return') {
        $say = function ($value, $currency) {
            return is_numeric($value) ? ws_ai_store_refund_text(null, $value) : $value;
        };
    }

    // One rule for many records: "set price to 6490".
    if (isset($fields['operation']) && $money($fields['field'] ?? '')) {
        if (in_array($fields['operation'], array('set', 'add'), true) && isset($fields['value'])) {
            $fields['value'] = $say($fields['value'], '');
        }

        if (isset($fields['values']) && is_array($fields['values'])) {
            foreach ($fields['values'] as $id => $value) {
                $fields['values'][$id] = $say($value, '');
            }
        }

        return $fields;
    }

    $lines_currency = '';

    foreach ($fields as $row) {
        if (is_array($row) && (($row['name'] ?? '') === 'currency') && is_string($row['to'] ?? null)) {
            $lines_currency = $row['to'];
        }
    }

    foreach ($fields as $key => $row) {
        $name = is_array($row) ? ($row['name'] ?? $key) : $key;
        $kind = $known[is_scalar($name) ? (string) $name : ''][0] ?? '';

        if (!is_array($row)) {
            $fields[$key] = $money($name) ? $say($row, '') : $row;
            continue;
        }

        // The fields of one action, as an order's payment, have a list of
        // their own.
        $field = $known[is_scalar($name) ? (string) $name : ''] ?? (ws_change_field($types[$type] ?? array('fields' => array()), (string) $name) ?? array());

        foreach (array('from', 'to') as $side) {
            if (!isset($row[$side])) {
                continue;
            }

            if (($type === 'order') && ($field[0] ?? '') === 'money') {
                $fields[$key][$side] = is_numeric($row[$side]) ? ws_change_show('order', (string) $name, $row[$side], 300, (int) $record_id) : $row[$side];
            } elseif (($name === 'base_rates') && is_array($row[$side])) {
                $fields[$key][$side] = ws_ai_money_steps($row[$side]);
            } elseif (is_array($row[$side]) && ((($type === 'offer') && ($kind === 'objects')) || ($kind === 'price_rules'))) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
                $fields[$key][$side] = ws_change_currency_walk($type, (string) $name, $field, $row[$side], function ($minor) {
                    return ws_ai_money_text($minor);
                });
            } elseif (($type === 'erp_account') && ($name === 'credit_limit')) {
                $fields[$key][$side] = ws_ai_money_limit($row[$side]);
            } elseif ($money($name)) {
                $fields[$key][$side] = $say($row[$side], '');
            } elseif (is_array($row[$side]) && $row[$side] && ($kind === 'market_prices')) {
                $fields[$key][$side] = ws_ai_money_markets($row[$side]);
            } elseif (is_array($row[$side]) && in_array($kind, array('erp_lines', 'variants'), true)) {
                $fields[$key][$side] = ws_ai_money_tell($row[$side], ($kind === 'erp_lines') ? 'quotes' : 'products', ($kind === 'erp_lines') ? $lines_currency : '');
            }
        }
    }

    return $fields;
}

/**
 * What a field of a stored card is told with: the value it proposes, of a
 * deletion the one the record had, a choice and a yes or no by the word the card writes, a list of plain values
 * one after the other, anything else as it is kept.
 *
 * @param mixed  $value a {name, from, to} row, or a value
 * @param string $type  the card's kind
 * @param string $name  the field
 * @return string
 */
function ws_ai_money_card_value($value, $type = '', $name = '')
{
    if (is_array($value) && array_key_exists('to', $value)) {
        $value = $value['to'] ?? ($value['from'] ?? '');
    }

    $kind = ws_change_types()[$type] ?? null;
    $field = ($kind !== null) ? ws_change_field($kind, $name) : null;

    if (is_scalar($value) && in_array($field[0] ?? '', array('enum', 'bool'), true) && ((string) $value !== '')) {
        return (string) ws_change_show($type, $name, $value);
    }

    if (is_array($value) && $value && (array_keys($value) === range(0, count($value) - 1)) && (array_filter($value, 'is_scalar') === $value)) {
        return implode(', ', array_map('strval', $value));
    }

    return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * ws_ai_money_card() for a card's stored text; what is no JSON is left as it
 * is.
 *
 * @param string $type
 * @param string $stored ws_ai_changes.fields
 * @return string
 */
function ws_ai_money_card_text($type, $stored)
{
    $fields = json_decode((string) $stored, true);

    return is_array($fields) ? (string) json_encode(ws_ai_money_card($type, $fields), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : (string) $stored;
}
