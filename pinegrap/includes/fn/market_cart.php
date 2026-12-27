<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cart in its market's currency. A visitor in a market fills an order
 * whose amounts are kept in the market's currency from the first line on:
 * a line's price is the base price converted at the market's rate and
 * rounded by its rule, an offer's amounts and thresholds and a shipping
 * rate are converted at that rate, and a tax is a rate of those amounts.
 * The order row names the market (orders.market_id), the currency
 * (orders.charged_currency, '' for the base one) and the rate
 * (orders.charged_rate, base units for one unit), so the order is written
 * with them when it is placed.
 *
 * The order row is the record: pg_market_cart_sync() points an incomplete
 * order at the visitor's market from the cart's own writers (a line added,
 * the prices refreshed), and every converting function reads the order's
 * market, never the visitor's, so a payment's return or callback works the
 * order out as the cart did. A site without a market never writes the row.
 *
 * A shop whose own currency has no decimals (JPY, KRW, ...) counts a cart in
 * no market in whole units too (pg_market_cart_own_state()).
 *
 * Loaded by markets.php.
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
 * How a cart in a market converts: null for a cart that is in no market or
 * whose currency has no usable rate (it is worked in base, as before).
 * Pure.
 *
 * @param int          $market_id     orders.market_id
 * @param string       $code          the order's currency, '' or the base code for base
 * @param float|string $exchange_rate units of the currency for one base unit (currencies.exchange_rate)
 * @param string       $rounding      the market's rule
 * @param string       $base          BASE_CURRENCY_CODE
 * @return array|null  market_id, code ('' for base), rate, rounding, step (the
 *                     currency's smallest unit in hundredths, pg_currency_minor_step())
 */
function pg_market_cart_state_for($market_id, $code, $exchange_rate, $rounding, $base)
{
    if ((int) $market_id < 1) {
        return null;
    }

    $code = pg_order_currency_code($code);

    if ($code === pg_order_currency_code($base)) {
        $code = '';
    }

    $rate = ($code === '') ? 1.0 : (is_numeric($exchange_rate) ? (float) $exchange_rate : 0.0);

    if ($rate <= 0) {
        return null;
    }

    return array(
        'market_id' => (int) $market_id,
        'code'      => $code,
        'rate'      => $rate,
        'rounding'  => pg_market_rounding_code($rounding),
        'step'      => pg_currency_minor_step(($code === '') ? $base : $code),
    );
}

/**
 * How a cart in no market is worked: null when its amounts are kept as they
 * are, a state at rate 1 in whole units when the shop's own currency has no
 * decimals. Pure.
 *
 * @param string $base  BASE_CURRENCY_CODE
 * @return array|null   as pg_market_cart_state_for(), market_id 0
 */
function pg_market_cart_own_state_for($base)
{
    $step = pg_currency_minor_step($base);

    if ($step <= 1) {
        return null;
    }

    return array('market_id' => 0, 'code' => '', 'rate' => 1.0, 'rounding' => 'none', 'step' => $step);
}

/**
 * pg_market_cart_own_state_for() of this shop: what the functions below work
 * with when they are given no market's state.
 *
 * @return array|null
 */
function pg_market_cart_own_state()
{
    return pg_market_cart_own_state_for(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
}

/**
 * A product's base price as a line of the cart charges it: converted and
 * rounded by the market's rule. Without a market as it is, in whole units
 * where the shop's own currency has no decimals.
 *
 * @param array|null $state  pg_market_cart_state_for()
 * @param int|string $base_minor
 * @return int
 */
function pg_market_cart_price_for($state, $base_minor)
{
    $state = $state ?? pg_market_cart_own_state();

    if ($state === null) {
        return (int) round(is_numeric($base_minor) ? (float) $base_minor : 0.0);
    }

    return pg_market_price_minor($base_minor, $state['rate'], $state['rounding'], $state['step'] ?? 1);
}

/**
 * A product's list price in a market, before any offer: its fixed price
 * there when it has one, in the currency's smallest unit and never rounded
 * by the market's rule, else its base price as pg_market_cart_price_for()
 * gives it. The one place that chooses between the two. Pure.
 *
 * @param array|null            $state      pg_market_cart_state_for()
 * @param int|float|string      $base_minor products.price
 * @param int|float|string|null $fixed      pg_market_fixed_price(), null for none
 * @return int
 */
function pg_market_list_price_for($state, $base_minor, $fixed = null)
{
    if (($state !== null) && ($fixed !== null)) {
        return (int) pg_round_to_step((int) $fixed, pg_market_cart_step_for($state));
    }

    return pg_market_cart_price_for($state, $base_minor);
}

/**
 * What one piece of a product costs in a market, worked out in the order
 * the cart does: the list price first (pg_market_list_price_for()), then
 * the offer that leaves the lowest price on it (an amount converted at the
 * rate, or a percentage of that list price), then a member's agreed price
 * at the rate, which only a lower offer beats. An agreed price stands
 * without an offer even above a fixed price, as the cart charges it. The
 * best offer is chosen here, on the market's figures: an amount that beats
 * a percentage on the base price can lose to it on a fixed one. Pure.
 *
 * @param array|null            $state      pg_market_cart_state_for(), null: in base
 * @param int|float|string      $base_minor products.price
 * @param int|float|string|null $fixed      the product's fixed price in the market
 * @param array                 $offers     rows with 'amount' (base minor units) and
 *                                          'percentage'; a row with an amount takes that
 * @param array|null            $member     the product's row of pg_erp_member_prices()
 * @return array  list (int), price (int), source ('list', 'offer' or 'account'),
 *                offer (the key of the winning row, null for none)
 */
function pg_market_product_price_for($state, $base_minor, $fixed = null, $offers = array(), $member = null)
{
    $list = pg_market_list_price_for($state, $base_minor, $fixed);
    $result = array('list' => $list, 'price' => $list, 'source' => 'list', 'offer' => null);

    if ($list > 0) {
        foreach ((array) $offers as $key => $offer) {
            $amount = is_numeric($offer['amount'] ?? null) ? (float) $offer['amount'] : 0.0;
            $percentage = is_numeric($offer['percentage'] ?? null) ? $offer['percentage'] : 0;

            if (($amount == 0) && ((float) $percentage == 0)) {
                continue;
            }

            $price = ($amount != 0)
                ? $list - pg_market_cart_amount_for($state, $amount)
                : pg_round_to_step(pg_percent_off($list, $percentage), pg_market_cart_step_for($state));
            $price = max(0, (int) round($price));

            if (($result['offer'] === null) || ($price < $result['price'])) {
                $result = array('list' => $list, 'price' => $price, 'source' => 'offer', 'offer' => $key);
            }
        }
    }

    if (is_array($member) && isset($member['price'])) {
        $agreed = pg_market_cart_member_prices_for($state, array($member))[0];

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        if (($result['offer'] === null)
            || (erp_storefront_price($agreed['list'] ?? $list, $agreed['terms'] ?? array('price' => $agreed['price']), $result['price'])['source'] !== 'offer')) {
            $result = array('list' => $list, 'price' => (int) $agreed['price'], 'source' => 'account', 'offer' => null);
        }
    }

    return $result;
}

/**
 * Any other base amount in the cart's currency: an offer's amount or
 * threshold, a shipping rate, a member's agreed price. Converted at the
 * rate and rounded half away from zero to the currency's smallest unit
 * (whole units of a currency without decimals), never by the market's
 * rule. Without a market as it is, in whole units where the shop's own
 * currency has no decimals.
 *
 * @param array|null $state
 * @param int|string $base_minor
 * @return int
 */
function pg_market_cart_amount_for($state, $base_minor)
{
    $state = $state ?? pg_market_cart_own_state();
    $base_minor = is_numeric($base_minor) ? (float) $base_minor : 0.0;

    if ($state === null) {
        return (int) round($base_minor);
    }

    return pg_round_to_step((int) round($base_minor * $state['rate']), $state['step'] ?? 1);
}

/**
 * The smallest unit of a cart's currency in stored hundredths: 100 for a
 * currency without decimals, 1 for any other. A cart in no market is in the
 * shop's own currency.
 *
 * @param array|null $state
 * @return int
 */
function pg_market_cart_step_for($state)
{
    $state = $state ?? pg_market_cart_own_state();

    return ($state === null) ? 1 : (int) ($state['step'] ?? 1);
}

/**
 * The smallest unit of the session's (or an order's) cart currency. An
 * order in no market that names a currency (a marketplace's, or the shop's
 * former one after a move) counts in that currency, not in the shop's own.
 *
 * @param int|null $order_id  the session's cart when omitted
 * @return int
 */
function pg_market_cart_step($order_id = null)
{
    $order_id = ($order_id === null) ? (int) ($_SESSION['ecommerce']['order_id'] ?? 0) : (int) $order_id;
    $state = pg_market_cart($order_id);
    $code = ($state === null) ? pg_market_cart_codes($order_id) : '';

    return ($code === '') ? pg_market_cart_step_for($state) : pg_currency_minor_step($code);
}

/**
 * An amount the cart works out in its own currency (a percentage taken off,
 * the card surcharge) rounded half away from zero to the currency's
 * smallest unit. As it is in a currency with decimals.
 *
 * @param int|float $minor
 * @param int|null  $order_id
 * @return int|float
 */
function pg_market_cart_round($minor, $order_id = null)
{
    return pg_round_to_step($minor, pg_market_cart_step($order_id));
}

/**
 * An amount of the cart's currency back in base minor units, to compare it
 * with a base threshold (a shipping rate's subtotal band). Pure.
 *
 * @param array|null $state
 * @param int|string $minor
 * @return int
 */
function pg_market_cart_base_for($state, $minor)
{
    $minor = is_numeric($minor) ? (float) $minor : 0.0;

    if ($state === null) {
        return (int) round($minor);
    }

    return (int) round($minor / $state['rate']);
}

/**
 * A placed order's amount carried into a cart (the order history's Reorder
 * of a donation line, which update_order_item_prices() never prices
 * again): as it is when the order was charged in the cart's currency,
 * else back to base at the order's own rate and into the cart at the
 * cart's rate. null when the order's rate is not known. Pure.
 *
 * @param array|null $state  the cart's pg_market_cart_state_for()
 * @param int|string $amount minor units of the placed order's currency
 * @param array      $order  charged_currency, charged_rate (missing = base)
 * @param string     $base   BASE_CURRENCY_CODE
 * @return int|null
 */
function pg_market_cart_carried_amount_for($state, $amount, $order, $base)
{
    $amount = (int) round(is_numeric($amount) ? (float) $amount : 0.0);
    $base = pg_order_currency_code($base);
    $from = pg_order_amount_currency((array) $order, $base);
    $to = (($state === null) || ($state['code'] === '')) ? $base : $state['code'];

    if ($from === $to) {
        return pg_round_to_step($amount, pg_market_cart_step_for($state));
    }

    $base_minor = pg_order_base_amount($amount, (array) $order, $base);

    if (($base_minor === 0) && ($amount !== 0)) {
        return null;
    }

    return pg_market_cart_amount_for($state, $base_minor);
}

/**
 * The keys of an offer row read with its products that hold a product's
 * list price (converted as a line is) and those that hold an amount or a
 * threshold (converted at the rate).
 *
 * @return array  'price' => keys, 'amount' => keys
 */
function pg_market_cart_offer_keys()
{
    return array(
        'price' => array('product_price', 'add_product_price'),
        'amount' => array(
            'discount_order_amount',
            'discount_product_amount',
            'add_product_discount_amount',
            'offer_action_add_product_discount_amount',
            'required_subtotal',
            'offer_rule_required_subtotal',
            'upsell_trigger_subtotal',
        ),
    );
}

/**
 * The keys that may name the product of each list price key of an offer
 * row, first found wins: a line's product (product_id), else the product
 * an action adds, which some rows read as product_price.
 *
 * @return array  price key => id keys
 */
function pg_market_cart_offer_product_keys()
{
    return array(
        'product_price' => array('product_id', 'add_product_product_id'),
        'add_product_price' => array('add_product_id', 'add_product_product_id'),
    );
}

/**
 * An offer row (offers, rules, actions and the products they name) with its
 * money in the cart's currency. A list price whose product has a fixed price
 * in the market takes it, as the product's line does; any other list price
 * is converted as a line is. A key that is not in the row, or is null (no
 * product joined), stays as it is. Pure but for $fixed.
 *
 * @param array|null    $state
 * @param array         $row
 * @param callable|null $fixed  (market id, product id) => minor units or null
 * @return array
 */
function pg_market_cart_offer_row_for($state, $row, $fixed = null)
{
    $state = $state ?? pg_market_cart_own_state();

    if (($state === null) || !is_array($row)) {
        return $row;
    }

    $keys = pg_market_cart_offer_keys();
    $id_keys = pg_market_cart_offer_product_keys();

    foreach ($keys['price'] as $key) {
        if (isset($row[$key]) && is_numeric($row[$key])) {
            $product_id = 0;

            foreach ($id_keys[$key] ?? array() as $id_key) {
                if (!empty($row[$id_key])) {
                    $product_id = (int) $row[$id_key];
                    break;
                }
            }

            $price = (($fixed !== null) && ($product_id > 0)) ? call_user_func($fixed, (int) $state['market_id'], $product_id) : null;
            $row[$key] = pg_market_list_price_for($state, $row[$key], $price);
        }
    }

    foreach ($keys['amount'] as $key) {
        if (isset($row[$key]) && is_numeric($row[$key])) {
            $row[$key] = pg_market_cart_amount_for($state, $row[$key]);
        }
    }

    return $row;
}

/**
 * An order discount's ladder ("<cents>:<percent>") with its thresholds in
 * the cart's currency. Pure.
 *
 * @param array|null $state
 * @param array      $tiers  pg_offer_tiers()
 * @return array
 */
function pg_market_cart_tiers_for($state, $tiers)
{
    $state = $state ?? pg_market_cart_own_state();

    if ($state === null) {
        return $tiers;
    }

    foreach ($tiers as $key => $tier) {
        $tiers[$key]['min'] = pg_market_cart_amount_for($state, $tier['min']);
    }

    return $tiers;
}

/**
 * What an incomplete order's row should say for a visitor's market: the
 * market, the currency ('' for the base one) and the rate (base units for
 * one unit, eight decimals). A visitor in no market: 0, '' and 0. Pure.
 *
 * @param int          $market_id      VISITOR_MARKET_ID
 * @param string       $code           VISITOR_CURRENCY_CODE
 * @param float|string $exchange_rate  VISITOR_CURRENCY_EXCHANGE_RATE
 * @param string       $base           BASE_CURRENCY_CODE
 * @return array  market_id, currency, rate
 */
function pg_market_cart_target($market_id, $code, $exchange_rate, $base)
{
    $market_id = max(0, (int) $market_id);
    $exchange_rate = is_numeric($exchange_rate) ? (float) $exchange_rate : 0.0;

    if (($market_id === 0) || ($exchange_rate <= 0)) {
        return array('market_id' => 0, 'currency' => '', 'rate' => '0.00000000');
    }

    $pair = pg_order_charged_pair($code, $base, 1 / $exchange_rate, 0);

    return array('market_id' => $market_id, 'currency' => $pair['currency'], 'rate' => $pair['rate']);
}

/**
 * Whether the cart's order row can name a market: the markets' and the
 * charged currency's columns are there.
 *
 * @return bool
 */
function pg_market_cart_ready()
{
    return function_exists('pg_order_charged_ready') && pg_order_charged_ready()
        && pg_markets_ready() && pg_schema_has('orders', 'market_id');
}

/**
 * The state of an order's cart (pg_market_cart_state_for()), read from the
 * order row: its market and currency, the market's rule and the currency's
 * rate. Read once a request per order; pg_market_cart_forget() drops it.
 *
 * @param int|null $order_id  the session's cart when omitted
 * @return array|null
 */
function pg_market_cart($order_id = null)
{
    $order_id = ($order_id === null) ? (int) ($_SESSION['ecommerce']['order_id'] ?? 0) : (int) $order_id;
    $states = pg_market_cart_states();

    if ($order_id < 1) {
        return null;
    }

    if (!array_key_exists($order_id, $states)) {
        $state = null;

        if (pg_market_cart_ready()) {
            $row = db_item("SELECT orders.market_id, orders.charged_currency, markets.rounding
                FROM orders
                LEFT JOIN markets ON markets.id = orders.market_id
                WHERE orders.id = '" . $order_id . "'");

            $code = empty($row) ? '' : pg_order_currency_code($row['charged_currency']);

            if (!empty($row) && ((int) $row['market_id'] < 1)) {
                pg_market_cart_codes($order_id, $code);
            } elseif (!empty($row)) {
                $rate = ($code === '') ? 1 : db_value("SELECT exchange_rate FROM currencies WHERE UPPER(code) = '" . e($code) . "' ORDER BY id LIMIT 1");
                $state = pg_market_cart_state_for($row['market_id'], $code, $rate, (string) $row['rounding'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
            }
        }

        $states = pg_market_cart_states($order_id, $state);
    }

    return $states[$order_id];
}

/**
 * The request's kept states, order id => state; a call with an order id
 * keeps (or with $forget drops) that order's.
 *
 * @param int|null   $order_id
 * @param array|null $state
 * @param bool       $forget
 * @return array
 */
function pg_market_cart_states($order_id = null, $state = null, $forget = false)
{
    static $states = array();

    if ($order_id !== null) {
        if ($forget) {
            unset($states[(int) $order_id]);
        } else {
            $states[(int) $order_id] = $state;
        }
    }

    return $states;
}

/**
 * The currency an order in no market names (orders.charged_currency, '' for
 * the shop's own), as pg_market_cart() read it; a second argument keeps it.
 *
 * @param int         $order_id
 * @param string|null $code
 * @return string
 */
function pg_market_cart_codes($order_id, $code = null)
{
    static $codes = array();

    if ($code !== null) {
        $codes[(int) $order_id] = (string) $code;
    }

    return $codes[(int) $order_id] ?? '';
}

/**
 * Drops an order's kept state, after its row changed.
 *
 * @param int $order_id
 * @return void
 */
function pg_market_cart_forget($order_id)
{
    pg_market_cart_states((int) $order_id, null, true);
    pg_market_cart_codes((int) $order_id, '');
}

/**
 * Whether an order row follows the visitor's market: an incomplete site
 * cart does. A counter sale's cart (type local) is rung up by the operator
 * in the store's base currency, whatever market the operator's own browser
 * is in, as the external API's POST /orders writes it. Pure.
 *
 * @param array|null $row  status, type
 * @return bool
 */
function pg_market_cart_follows($row)
{
    if (!is_array($row) || ((string) ($row['status'] ?? '') !== 'incomplete')) {
        return false;
    }

    return ((string) ($row['type'] ?? '') !== 'local');
}

/**
 * Points the session's incomplete order at the visitor's market, once a
 * request, from the cart's writers (add_order_item(),
 * update_order_item_prices(), a typed amount) and the cart's pages. When
 * the market or its currency changes, the lines, the recipients' shipping
 * and the offers are worked out again in the new currency. So is a cart
 * whose figures were written before the shop moved to another base currency
 * (pg_base_move_cart_behind()), once. Nothing
 * on a site whose order rows have no market, and nothing for an order that
 * never had a market on a site without one.
 *
 * @return bool  whether the order's market or currency changed
 */
function pg_market_cart_sync()
{
    static $done = array();

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);

    if (($order_id < 1) || isset($done[$order_id])) {
        return false;
    }

    $done[$order_id] = true;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $moved_at = pg_base_move_cart_behind($order_id);
    $behind = ($moved_at !== null);
    $changed = pg_market_cart_point($order_id);

    if ($behind && !$changed) {
        $row = db_item("SELECT status" . (pg_schema_has('orders', 'type') ? ", type" : "") . " FROM orders WHERE id = '" . $order_id . "'");
        $behind = pg_market_cart_follows($row);
    }

    if (!$behind && !$changed) {
        return false;
    }

    // Asked before the cart is priced: while sales are held for the move the
    // cart gets no note, and is priced again at its next reading.
    $waits = $behind && pg_base_move_part_open(pg_base_move_now(), pg_base_move_sale_part());

    pg_market_cart_rework($order_id);

    if ($behind && !$waits) {
        pg_base_move_cart_note($order_id, $moved_at, true);
    }

    return $changed;
}

/**
 * The market the request's cart is priced in: the visitor's, or the one named
 * by a storefront API call, which comes from a shop's server and not from the
 * country its shopper is in.
 *
 * @param int|false|null $set an enabled market's id (0 for none); false ends it
 * @return array market_id, code, exchange_rate
 */
function pg_market_cart_place($set = null)
{
    static $named = null;

    if ($set !== null) {
        $named = null;

        if ($set !== false) {
            $market = pg_market_site_markets()[(int) $set] ?? null;
            $currency = ($market === null) ? array() : pg_visitor_currency_row(db_item(
                "SELECT id, code, symbol, exchange_rate FROM currencies WHERE code = '" . e($market['currency_code']) . "'"));
            $named = $currency
                ? array('market_id' => $market['id'], 'code' => (string) $currency['code'], 'exchange_rate' => $currency['exchange_rate'])
                : array('market_id' => 0, 'code' => '', 'exchange_rate' => 0);
        }
    }

    return ($named !== null) ? $named : array(
        'market_id' => defined('VISITOR_MARKET_ID') ? VISITOR_MARKET_ID : 0,
        'code' => defined('VISITOR_CURRENCY_CODE') ? VISITOR_CURRENCY_CODE : '',
        'exchange_rate' => defined('VISITOR_CURRENCY_EXCHANGE_RATE') ? VISITOR_CURRENCY_EXCHANGE_RATE : 0,
    );
}

/**
 * Writes the visitor's market, its currency and rate on an incomplete order
 * that has another one (pg_market_cart_sync()).
 *
 * @param int $order_id
 * @return bool  whether the order's market or currency changed
 */
function pg_market_cart_point($order_id)
{
    if (!pg_market_cart_ready()) {
        return false;
    }

    $row = db_item("SELECT market_id, charged_currency, status" . (pg_schema_has('orders', 'type') ? ", type" : "") . " FROM orders WHERE id = '" . $order_id . "'");

    if (!pg_market_cart_follows($row)) {
        return false;
    }

    $place = pg_market_cart_place();
    $target = pg_market_cart_target($place['market_id'], $place['code'], $place['exchange_rate'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');

    if (((int) $row['market_id'] === $target['market_id'])
        && (pg_order_currency_code($row['charged_currency']) === $target['currency'])) {
        return false;
    }

    db_q("UPDATE orders SET market_id = ?, charged_currency = ?, charged_rate = ? WHERE id = ? AND status = 'incomplete'",
        array((string) $target['market_id'], $target['currency'], $target['rate'], (string) $order_id));
    $written = (mysqli_affected_rows(db::$con) === 1);

    pg_market_cart_forget($order_id);

    // A cart that waited for a payment in the shop's former base currency.
    if ($written && (pg_order_currency_code($row['charged_currency']) !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_catalogue.php');
        pg_base_move_catalogue_cart($order_id, $row['charged_currency'], $target['currency']);
    }

    return true;
}

/**
 * Works every amount of a cart out again: the lines, the recipients'
 * shipping, then the offers on both.
 *
 * @param int $order_id the session's incomplete order
 * @return void
 */
function pg_market_cart_rework($order_id)
{
    update_order_item_prices();

    if (defined('ECOMMERCE_SHIPPING') && ECOMMERCE_SHIPPING) {
        require_once(PG_FUNCTIONS_DIR . '/shipping.php');

        foreach ((array) db_values("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "' AND complete = '1'") as $ship_to_id) {
            update_shipping_cost_for_ship_to($ship_to_id);
        }
    }

    apply_offers_to_cart();
}

/**
 * Works the cart out for the account that has just signed in: its agreed
 * prices and the offers for its contact group, or for new customers only,
 * differ from the guest's. connect_user_to_order() leaves the mark, since the
 * request that signs in still runs as the guest; the first cart or checkout
 * page after it uses it up. The order preview has no pricing of its own.
 *
 * @return void
 */
function pg_cart_follow_sign_in()
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $signed_in = (int) ($_SESSION['ecommerce']['signed_in_order_id'] ?? 0);
    unset($_SESSION['ecommerce']['signed_in_order_id']);

    if (($order_id < 1) || ($signed_in !== $order_id)) {
        return;
    }

    $row = db_item("SELECT status" . (pg_schema_has('orders', 'type') ? ", type" : "") . " FROM orders WHERE id = '" . $order_id . "'");

    if (pg_market_cart_follows($row)) {
        pg_market_cart_rework($order_id);
    }
}

/**
 * A product's base price as the session's cart charges it: the product's
 * fixed price in the cart's market when it has one (market_prices), else
 * converted and rounded by the market's rule.
 *
 * @param int|string $base_minor
 * @param int        $product_id 0 when the line names no product
 * @return int
 */
function pg_market_cart_price($base_minor, $product_id = 0)
{
    $state = pg_market_cart();
    $fixed = ($state === null) ? null : pg_market_fixed_price($state['market_id'], $product_id);

    return pg_market_list_price_for($state, $base_minor, $fixed);
}

/**
 * The price a cart page prints for a line before its discount, in the
 * cart's currency: the line's own price when no offer lowered it (a market
 * price, an agreed one), else the product's price as the cart charges it.
 * products.price itself is a base figure and must never stand beside a
 * line of a market's cart. Pure.
 *
 * @param array|null       $state         pg_market_cart_state_for()
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param bool             $discounted    an offer lowered the line
 * @param int|null         $fixed         the product's fixed price in the market
 * @return int
 */
function pg_market_cart_line_list_for($state, $product_minor, $line_minor, $discounted, $fixed = null)
{
    if (!$discounted) {
        return (int) round((float) $line_minor);
    }

    return pg_market_list_price_for($state, (int) round((float) $product_minor), $fixed);
}

/**
 * pg_market_cart_line_list_for() for a line of the session's cart.
 *
 * @param int|float|string $product_minor
 * @param int|string       $product_id
 * @param int|float|string $line_minor
 * @param bool             $discounted
 * @param int|string       $order_item_id the line, whose list price is without tax where its buyer
 *                                        pays none (pg_cart_line_price())
 * @return int
 */
function pg_market_cart_line_list($product_minor, $product_id, $line_minor, $discounted, $order_item_id = 0)
{
    $state = pg_market_cart();
    $fixed = (($state === null) || !$discounted) ? null : pg_market_fixed_price($state['market_id'], $product_id);

    $list = pg_market_cart_line_list_for($state, $product_minor, $line_minor, $discounted, $fixed);

    return $discounted ? (int) pg_cart_line_price($order_item_id, $list) : $list;
}

/**
 * A base amount (offer, shipping, member price) in the session's cart
 * currency.
 *
 * @param int|string $base_minor
 * @param int|null   $order_id  the session's cart when omitted
 * @return int
 */
function pg_market_cart_amount($base_minor, $order_id = null)
{
    return pg_market_cart_amount_for(pg_market_cart($order_id), $base_minor);
}

/**
 * An amount of the cart's currency in base minor units.
 *
 * @param int|string $minor
 * @param int|null   $order_id
 * @return int
 */
function pg_market_cart_base($minor, $order_id = null)
{
    return pg_market_cart_base_for(pg_market_cart($order_id), $minor);
}

/**
 * An offer row with its money in the session's cart currency, a product
 * with a fixed price in the market at that price.
 *
 * @param array|null $row
 * @return array|null
 */
function pg_market_cart_offer_row($row)
{
    return pg_market_cart_offer_row_for(pg_market_cart(), $row, 'pg_market_fixed_price');
}

/**
 * Minor units a visitor typed into the cart (a donation) mean: in a market
 * cart, the cart's own currency, kept as typed; otherwise the visitor's
 * display currency, divided back into base, in whole units where the shop's
 * own currency has no decimals.
 *
 * @param float|int|string $typed_major
 * @param int|string|null  $current_minor the line's stored amount, null for a new line
 * @return int
 */
function pg_market_cart_typed_minor($typed_major, $current_minor = null)
{
    $typed_major = is_numeric($typed_major) ? (float) $typed_major : 0.0;

    pg_market_cart_sync();

    if (pg_market_cart() !== null) {
        return pg_round_to_step((int) round($typed_major * 100), pg_market_cart_step());
    }

    return pg_round_to_step(
        pg_cart_typed_base_minor($typed_major, defined('VISITOR_CURRENCY_EXCHANGE_RATE') ? VISITOR_CURRENCY_EXCHANGE_RATE : 1, $current_minor),
        pg_market_cart_step_for(null)
    );
}

/**
 * Base minor units of an amount typed in the visitor's display currency:
 * divided back by the rate, rounded. The box is filled with the stored
 * amount converted and rounded to cents, so that same figure posted back
 * keeps $current_minor: divided back, 0.29 USD at 0.02857 gave 10.15 TRY
 * for a 10.00 TRY donation on every cart update. A rate not above zero
 * counts as 1. Pure.
 *
 * @param float|int|string $typed_major
 * @param float|int|string $rate          units of the display currency per base unit
 * @param int|string|null  $current_minor the line's stored amount, null for a new line
 * @return int
 */
function pg_cart_typed_base_minor($typed_major, $rate, $current_minor = null)
{
    $typed_major = is_numeric($typed_major) ? (float) $typed_major : 0.0;
    $rate = (is_numeric($rate) && ((float) $rate > 0)) ? (float) $rate : 1.0;

    if (is_numeric($current_minor) && ((int) $current_minor > 0)
        && (round(round((int) $current_minor / 100 * $rate, 2) * 100) === round($typed_major * 100))) {
        return (int) $current_minor;
    }

    return (int) round($typed_major / $rate * 100);
}

/**
 * A member's agreed prices (pg_erp_member_prices(), base) in the cart's
 * currency, at its rate. The list price and the terms go with the price: the
 * cart weighs them against an offer's price, which is in the cart's currency
 * (erp_storefront_price()). The terms become the converted price itself, so
 * a discount is not taken and rounded a second time. Pure.
 *
 * @param array|null $state
 * @param array      $member_prices  product id => row with 'price', and
 *                                   'list' and 'terms' where they are known
 * @return array
 */
function pg_market_cart_member_prices_for($state, $member_prices)
{
    $state = $state ?? pg_market_cart_own_state();

    if ($state === null) {
        return $member_prices;
    }

    foreach ((array) $member_prices as $product_id => $row) {
        if (is_array($row) && isset($row['price'])) {
            $price = pg_market_cart_amount_for($state, $row['price']);
            $member_prices[$product_id]['price'] = $price;

            if (isset($row['list'])) {
                $member_prices[$product_id]['list'] = pg_market_cart_amount_for($state, $row['list']);
            }

            // A price of 0 in the terms means "none agreed": a product that
            // is free to the account keeps its whole discount.
            if (isset($row['terms'])) {
                $member_prices[$product_id]['terms'] = array('price' => $price, 'discount_rate' => ($price > 0) ? 0 : 100);
            }
        }
    }

    return $member_prices;
}

/**
 * A member's agreed prices in the session's cart currency.
 *
 * @param array $member_prices
 * @return array
 */
function pg_market_cart_member_prices($member_prices)
{
    return pg_market_cart_member_prices_for(pg_market_cart(), $member_prices);
}

/**
 * Writes the rate a market's order is placed at: base units for one unit
 * of its currency, from the rate its lines were priced at in this request.
 * Run by submit_order.php before the payment, never later, so a payment's
 * return keeps the rate the buyer was charged at. The session notes the rate
 * and the base it is for: the shop may move to another base before the order
 * completes (base_move_in_flight.php). Nothing for an order in
 * no market or in the base currency.
 *
 * @param int $order_id
 * @return void
 */
function pg_market_cart_seal($order_id)
{
    $state = pg_market_cart((int) $order_id);

    if (($state === null) || ($state['code'] === '')) {
        return;
    }

    $pair = pg_order_charged_pair($state['code'], defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', 1 / $state['rate'], 0);

    db_q("UPDATE orders SET charged_rate = ? WHERE id = ? AND status = 'incomplete'", array($pair['rate'], (string) (int) $order_id));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');

    $stored = db_item("SELECT exchange_rate, (SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1) AS base
        FROM currencies WHERE UPPER(code) = '" . e($state['code']) . "' ORDER BY id LIMIT 1");
    $stored = is_array($stored) ? $stored : array();

    $_SESSION['ecommerce']['sealed_rate'] = array(
        'order_id' => (int) $order_id,
        'base' => pg_base_move_sealed_base(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '', $stored['base'] ?? '', $state['rate'], $stored['exchange_rate'] ?? 0),
        'rate' => $pair['rate'],
    );
}

/**
 * Starts drawing the session's cart: the order follows the visitor's
 * market and a sign-in first, then (pg_order_display_begin()) the site's
 * money functions print its amounts as they are, in its own currency, while
 * it is in a market. A cart in no market prints as before.
 *
 * @return array|null  the display before, for pg_order_display_end()
 */
function pg_market_cart_display_begin()
{
    pg_market_cart_sync();
    pg_cart_follow_sign_in();

    return pg_order_display_begin((int) ($_SESSION['ecommerce']['order_id'] ?? 0));
}

/**
 * Draws a part of the cart (a cart widget) inside
 * pg_market_cart_display_begin() and pg_order_display_end().
 *
 * @param callable $draw  returns the HTML
 * @return string
 */
function pg_market_cart_drawn($draw)
{
    $display = pg_market_cart_display_begin();
    $output = (string) pg_db_keeping($draw);
    pg_order_display_end($display);

    return $output;
}
