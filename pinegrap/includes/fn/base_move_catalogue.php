<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The catalogue's part of the move to another base currency (base_move.php):
 * product prices, offers, shipping fees, bookings, an account's own prices,
 * marketplace price rules and listings, the lines of open carts that keep
 * their own figure, and the price rules of variant sets.
 *
 * These amounts name no currency and staff may save one while the job runs,
 * so they are told by the copy taken when the move is opened
 * (base_move_copy.php).
 *
 * What keeps a currency of its own is not touched: market prices, supplier
 * feeds, a marketplace's buybox. Nor is the price history; its rows are read
 * at the move's rate (pg_price_history_rebased()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_copy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_orders.php');

/**
 * The tables, in the order they are converted, described as
 * base_move_copy.php says; a text is 'tiers' or 'variants', and max is the
 * highest amount the columns keep.
 *
 * @param int $at  the moment of the move
 * @return array  table => description
 */
function pg_base_move_catalogue_tables($at = 0)
{
    return array(
        'products' => array('amounts' => array('price', 'compare_at_price', 'extra_shipping_cost'), 'max' => 2147483647, 'touch' => 'timestamp'),
        'offer_actions' => array('amounts' => array('discount_order_amount', 'discount_product_amount', 'add_product_discount_amount')),
        'offer_rules' => array('amounts' => array('required_subtotal')),
        'offers' => array('amounts' => array('upsell_trigger_subtotal')),
        // Every save of an offer writes its conditions anew, so a ladder is
        // found by its offer; an offer has one.
        'offer_conditions' => array('key' => 'offer_id', 'fixed' => array('type' => 'tiers'), 'text' => array('text_value' => 'tiers')),
        'shipping_methods' => array('amounts' => array('base_rate', 'base_rate_2', 'base_rate_3', 'base_rate_4', 'base_rate_2_subtotal', 'base_rate_3_subtotal',
            'base_rate_4_subtotal', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate')),
        'zones' => array('amounts' => array('base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate')),
        'containers' => array('amounts' => array('cost')),
        'shipping_rates' => array('amounts' => array('rate')),
        'booking_services' => array('amounts' => array('price', 'deposit')),
        // price_fine is the same price in millionths (erp_price_pair()): it
        // is moved with price, never as an amount of its own.
        'erp_account_prices' => array('key' => 'product_id', 'by' => 'account_id', 'max' => 9007199254740991,
            'amounts' => pg_schema_has('erp_account_prices', 'price_fine') ? array('price', 'price_fine') : array('price'), 'fine' => array('price' => 'price_fine')),
        // step_unit 0 is an amount, 1 a percentage.
        'marketplace_price_rules' => array('amounts' => array('fixed', 'step'), 'max' => 2147483647,
            'read' => pg_schema_has('marketplace_price_rules', 'step_unit') ? array('step' => 'IF(step_unit = 0, step, 0)') : array()),
        'marketplace_price_state' => array('key' => 'product_id', 'by' => 'account_id', 'amounts' => array('own_price', 'own_floor', 'robot_price', 'lost_price')),
        // Every other line is priced again when its cart is read. A cart in
        // a market's currency names it, and one with a payment started stays
        // in the old base: the orders' part gives it the code.
        'order_items' => array('amounts' => array('price'), 'max' => pg_order_amount_max(),
            'from' => 'order_items INNER JOIN orders ON orders.id = order_items.order_id LEFT JOIN products ON products.id = order_items.product_id',
            'where' => "orders.status = 'incomplete' AND orders.charged_currency = '' AND (order_items.offer_id <> 0 OR products.selection_type = 'donation')
                AND NOT (orders.type <> 'local' AND " . pg_base_move_orders_paying_sql((int) $at) . ")"),
        'product_groups' => array('text' => array('variant_price_rules' => 'variants'), 'digest' => array('variant_price_rules')),
    );
}

/**
 * The rungs of an offer's ladder (offer_conditions.text_value,
 * "min:percent,min:percent"), null for a text that is not one. Pure.
 *
 * @param string $text
 * @return array|null  each min and percent as written
 */
function pg_base_move_catalogue_rungs($text)
{
    $rungs = array();

    foreach (explode(',', (string) $text) as $pair) {
        if (preg_match('/^([0-9]{1,15}):([0-9]{1,3})$/D', $pair, $parts) !== 1) {
            return null;
        }

        $rungs[] = array($parts[1], $parts[2]);
    }

    return $rungs;
}

/**
 * A ladder in the new base: the lower bounds the copy has are converted, the
 * percentages and a bound typed since stay. Pure.
 *
 * @param string       $text  as it is now
 * @param string       $copy  as it was when the move was opened
 * @param float|string $rate
 * @param string       $code  the new base's code
 * @return string|null  null for a text that is no ladder
 */
function pg_base_move_catalogue_tiers($text, $copy, $rate, $code)
{
    $rungs = pg_base_move_catalogue_rungs($text);

    if ($rungs === null) {
        return null;
    }

    $old = array_map('intval', array_column((array) pg_base_move_catalogue_rungs($copy), 0));

    foreach ($rungs as $key => $rung) {
        $rungs[$key] = (in_array((int) $rung[0], $old, true) ? pg_base_move_amount($rung[0], $rate, $code) : $rung[0]) . ':' . $rung[1];
    }

    return implode(',', $rungs);
}

/**
 * A variant set's price rules (product_groups.variant_price_rules) in the new
 * base: the base and every option's amount. A factor, a percentage and what
 * is not known stay. Pure.
 *
 * @param string       $text
 * @param float|string $rate
 * @param string       $code
 * @return string|null  null for a text that is no rule set
 */
function pg_base_move_catalogue_variants($text, $rate, $code)
{
    $rules = json_decode((string) $text, true);

    if (!is_array($rules) || !is_int($rules['base'] ?? null) || !is_array($rules['attributes'] ?? null)) {
        return null;
    }

    $rules['base'] = pg_base_move_amount($rules['base'], $rate, $code);

    foreach ($rules['attributes'] as $key => $attribute) {
        if (!is_array($attribute) || !is_array($attribute['options'] ?? null)) {
            return null;
        }

        foreach ($attribute['options'] as $number => $option) {
            if (!is_array($option)) {
                return null;
            }

            if (!array_key_exists('amount', $option)) {
                continue;
            }

            if (!is_int($option['amount'])) {
                return null;
            }

            $rules['attributes'][$key]['options'][$number]['amount'] = pg_base_move_amount($option['amount'], $rate, $code);
        }
    }

    return (string) encode_json($rules);
}

/**
 * What a row had and what it gets. Pure.
 *
 * @param string $table
 * @param array  $row   its columns now
 * @param array  $copy  the same columns in the copy; a rule set's as its MD5
 * @param array  $move  new, rate
 * @return array  was, set; kept (an amount was saved since the opening);
 *                broken (a text could not be read and stays)
 */
function pg_base_move_catalogue_values($table, array $row, array $copy, array $move)
{
    $about = pg_base_move_catalogue_tables()[$table];
    $values = array('was' => array(), 'set' => array(), 'kept' => false, 'broken' => false);

    $pairs = array_filter($about['fine'] ?? array(), function ($fine) use ($row) {
        return array_key_exists($fine, $row);
    });

    foreach ($pairs as $column => $fine) {
        $same = true;

        foreach (array($column, $fine) as $half) {
            $same = $same && ((string) $row[$half] === (string) $copy[$half]);
        }

        $was = array($column => (int) $row[$column], $fine => (int) $row[$fine]);
        $set = $same ? array_combine(array($column, $fine), pg_base_move_catalogue_pair($was[$column], $was[$fine], $move['rate'], $move['new'])) : $was;
        $values['kept'] = $values['kept'] || !$same;

        // Both halves or neither: a price saved between the plan and its
        // write is then missed by the write, and never ends as half of each.
        if ($set !== $was) {
            $values['was'] += $was;
            $values['set'] += $set;
        }
    }

    foreach (array_diff($about['amounts'] ?? array(), array_keys($pairs), $pairs) as $column) {
        if ((string) $row[$column] !== (string) $copy[$column]) {
            $values['kept'] = true;
        } elseif ((int) $row[$column] !== 0) {
            $values['was'][$column] = (int) $row[$column];
            $values['set'][$column] = pg_base_move_amount($row[$column], $move['rate'], $move['new']);
        }
    }

    foreach ($about['text'] ?? array() as $column => $kind) {
        $text = (string) $row[$column];

        if ($text === '') {
            continue;
        }

        if (($kind === 'variants') && (md5($text) !== (string) $copy[$column])) {
            // Written when a set is made, never changed in place.
            $values['kept'] = true;
            continue;
        }

        $moved = ($kind === 'tiers')
            ? pg_base_move_catalogue_tiers($text, (string) $copy[$column], $move['rate'], $move['new'])
            : pg_base_move_catalogue_variants($text, $move['rate'], $move['new']);

        // Both texts of a write are kept in the move's record.
        if (($moved === null) || (strlen((string) json_encode(array($text, $moved))) > PG_BASE_MOVE_COPY_BATCH_BYTES / 2)) {
            $values['broken'] = true;
            continue;
        }

        $values['kept'] = $values['kept'] || ($text !== (string) $copy[$column] && ($kind === 'tiers'));
        $values['was'][$column] = $text;
        $values['set'][$column] = $moved;
    }

    foreach (array_diff_key($values['set'], $pairs, array_flip($pairs)) as $column => $value) {
        if ((string) $value === (string) $values['was'][$column]) {
            unset($values['was'][$column], $values['set'][$column]);
        }
    }

    return $values;
}

/**
 * A price kept in two columns (erp_price_pair()), in the new base. One of
 * whole hundredths moves as any amount does; a finer one keeps the four
 * decimals a price box takes, and is never less than the smallest of them. A
 * currency without decimals gets a whole unit. Pure.
 *
 * @param int          $price  hundredths
 * @param int          $fine   millionths, 0 for a price of whole hundredths
 * @param float|string $rate
 * @param string       $code   the new base's code
 * @return array  the two columns: hundredths, millionths
 */
function pg_base_move_catalogue_pair($price, $fine, $rate, $code)
{
    if ((int) $fine !== 0) {
        // The gate every file under includes/erp/ checks; the ERP bootstrap
        // defines it the same way.
        if (!defined('PG_ERP_ENTRY')) {
            define('PG_ERP_ENTRY', true);
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

        $exact = erp_price_exact(array('price' => $price, 'price_fine' => $fine), 'price');

        // A fine price the other column no longer agrees with is out of date.
        if (strlen((string) substr((string) strrchr($exact, '.'), 1)) > 2) {
            $step = pg_currency_minor_step($code);

            if ($step > 1) {
                $units = (int) round((int) $fine * (float) $rate / (10000 * $step)) * $step;

                return array(($units === 0) ? (((int) $fine < 0) ? -$step : $step) : $units, 0);
            }

            $units = round((int) $fine * (float) $rate / 100);
            $units = ($units == 0) ? (((int) $fine < 0) ? -1 : 1) : $units;

            return array_values(erp_price_pair(erp_price_from_units($units, ERP_PRICE_DECIMALS)));
        }
    }

    return array(((int) $price !== 0) ? pg_base_move_amount($price, $rate, $code) : 0, 0);
}

/**
 * Whether an amount would not fit its column in the new base. Pure.
 *
 * @param string       $table
 * @param array        $amounts
 * @param float|string $rate
 * @return bool
 */
function pg_base_move_catalogue_too_large($table, array $amounts, $rate)
{
    $max = pg_base_move_catalogue_tables()[$table]['max'] ?? 4294967295;

    foreach ($amounts as $amount) {
        if (abs((float) $amount) * (float) $rate > $max) {
            return true;
        }
    }

    return false;
}

/**
 * Whether every amount of a row can be kept in the new base. Pure.
 *
 * @param string $table
 * @param array  $row
 * @param array  $move  new, rate
 * @return bool
 */
function pg_base_move_catalogue_fits($table, array $row, array $move)
{
    $about = pg_base_move_catalogue_tables()[$table];

    $fine = $about['fine'] ?? array();

    if (pg_base_move_catalogue_too_large($table, array_intersect_key($row, array_flip(array_diff($about['amounts'] ?? array(), $fine))), $move['rate'])) {
        return false;
    }

    // Millionths reach a signed BIGINT's end long before hundredths do.
    foreach ($fine as $column) {
        if (abs((float) ($row[$column] ?? 0)) * (float) $move['rate'] >= 9.0e18) {
            return false;
        }
    }

    if (!in_array('tiers', $about['text'] ?? array(), true) || (($rungs = pg_base_move_catalogue_rungs($row['text_value'])) === null)) {
        return true;
    }

    return (strlen((string) pg_base_move_catalogue_tiers($row['text_value'], $row['text_value'], $move['rate'], $move['new'])) <= 255)
        && !pg_base_move_catalogue_too_large('offer_rules', array_column($rungs, 0), $move['rate']);
}

/**
 * Takes the copy when the move is opened.
 *
 * @param array $move  new, rate, at
 * @return array|string|null  the first place: pg_base_move_copy_take(), and
 *                            history (price history rows from this id on are
 *                            later); a text when an amount would not fit;
 *                            null when a query failed
 */
function pg_base_move_catalogue_start(array $move)
{
    $place = pg_base_move_copy_take('catalogue', pg_base_move_catalogue_tables($move['at']), function ($table, $row) use ($move) {
        return pg_base_move_catalogue_fits($table, $row, $move);
    });

    if (is_string($place)) {
        return lang(array(
            'string' => 'The shop cannot move to {var:1}: at this rate an amount would be higher than what can be stored. Look at: {var:2}.',
            'vars' => array($move['new'], pg_base_move_catalogue_names()[$place]),
        ));
    }

    if (($place !== null) && pg_price_history_ready()) {
        $place['history'] = (int) db_value("SELECT COALESCE(MAX(id), 0) + 1 FROM product_price_history");
    }

    return $place;
}

/**
 * The next batch (base_move.php).
 *
 * @param array $move
 * @param array $place  pg_base_move_catalogue_start()
 * @param array $again  keys of rows changed between a plan and its write
 * @param int   $limit
 * @return array|null
 */
function pg_base_move_catalogue_plan(array $move, array $place, array $again, $limit)
{
    $batch = array('writes' => array(), 'place' => $place, 'done' => false, 'counts' => array());

    if ($place === array()) {
        // The part joined the move after it was opened.
        $batch['place'] = pg_base_move_catalogue_start($move);

        return is_array($batch['place']) ? $batch : null;
    }

    if ($place['n'] > $place['of']) {
        return pg_base_move_catalogue_end($move, $batch);
    }

    return pg_base_move_copy_plan('catalogue', pg_base_move_catalogue_tables($move['at']), $place, $again, $limit, function ($table, $row, $copy) use ($move) {
        return pg_base_move_catalogue_values($table, $row, $copy, $move);
    });
}

/**
 * The writes for products a request that began before the change of the base
 * saved after the opening: they are not what the copy says, or not in it, but
 * their newest history row is of the old base and has the price they still
 * have. Pure.
 *
 * @param array $rows  the newest history rows: product_id, price, currency;
 *                     price_now (products.price)
 * @param array $move
 * @param int   $time
 * @return array
 */
function pg_base_move_catalogue_late_writes(array $rows, array $move, $time)
{
    $writes = array();

    foreach ($rows as $row) {
        $price = pg_base_move_amount($row['price'], $move['rate'], $move['new']);

        if ((pg_order_currency_code($row['currency']) !== $move['old']) || ((int) $row['price_now'] !== (int) $row['price']) || ($price === (int) $row['price'])) {
            continue;
        }

        $writes[] = array('table' => 'products', 'ids' => array((int) $row['product_id']), 'was' => array('price' => (int) $row['price']),
            'set' => array('price' => $price, 'timestamp' => (int) $time));
    }

    return $writes;
}

/**
 * Converts prices a request of the old base has just saved: an import that
 * began before the change may run for minutes after it, and after the end of
 * this part. Between the opening and the change of the base nothing is
 * converted yet; those the job finds (pg_base_move_catalogue_end()).
 *
 * @param array      $prices    product id => price just recorded
 * @param string     $currency  the base this request counts in
 * @param array|null $move      the record as it is now
 * @return int  the products converted
 */
function pg_base_move_catalogue_settle(array $prices, $currency, $move)
{
    if (!is_array($move) || (pg_order_currency_code($currency) !== $move['old'])
        || (pg_order_currency_code(db_value("SELECT code FROM currencies WHERE base = 1 ORDER BY id LIMIT 1")) !== $move['new'])) {
        return 0;
    }

    $moved = 0;

    foreach ($prices as $id => $price) {
        db_q("UPDATE products SET price = ? WHERE id = ? AND price = ?", array(pg_base_move_amount($price, $move['rate'], $move['new']), (int) $id, (int) $price));
        $moved += max(0, (int) mysqli_affected_rows(db::$con));
    }

    return $moved;
}

/**
 * Whether the donation lines of a cart leaving a currency are still figures
 * of the old base: a cart begun before the move, whose payment was started in
 * it (the orders' part gave it the old code), goes back to be priced in the
 * new one. The job left such a line alone. Pure.
 *
 * @param string     $from     the cart's charged currency until now
 * @param string     $to       the one it gets, '' for the base
 * @param int        $started  orders.order_date of the cart
 * @param string     $base     the base this request counts in
 * @param array|null $move     the move's record
 * @return bool
 */
function pg_base_move_catalogue_cart_due($from, $to, $started, $base, $move)
{
    return is_array($move) && (pg_order_currency_code($from) === $move['old']) && (pg_order_currency_code($to) !== $move['old'])
        && (pg_order_currency_code($base) === $move['new']) && ((int) $started <= (int) $move['at']);
}

/**
 * Converts the donation lines of such a cart, whose price nobody works out
 * again. Called once, by the request whose write took the old code off the
 * cart.
 *
 * @param int    $order_id
 * @param string $from
 * @param string $to
 * @return int  the lines converted
 */
function pg_base_move_catalogue_cart($order_id, $from, $to)
{
    return pg_db_not_keeping(function () use ($order_id, $from, $to) {
        $move = pg_base_move_decode((string) pg_base_move_read());
        $base = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
        $converted = 0;

        if (($move === null) || (pg_order_currency_code($from) !== $move['old'])
            || !pg_base_move_catalogue_cart_due($from, $to, (int) db_value("SELECT order_date FROM orders WHERE id = '" . (int) $order_id . "'"), $base, $move)) {
            return 0;
        }

        foreach ((array) db_items("SELECT order_items.id, order_items.price
            FROM order_items INNER JOIN products ON products.id = order_items.product_id
            WHERE order_items.order_id = '" . (int) $order_id . "' AND products.selection_type = 'donation' AND order_items.price <> 0") as $line) {
            $price = pg_market_cart_amount(pg_base_move_amount($line['price'], $move['rate'], $move['new']), (int) $order_id);
            db_q("UPDATE order_items SET price = ? WHERE id = ? AND price = ?", array((string) $price, (string) $line['id'], (string) $line['price']));
            $converted += max(0, (int) mysqli_affected_rows(db::$con));
        }

        return $converted;
    });
}

/**
 * The last batches: the late prices, then what is worked out from the
 * catalogue is renewed and the copy goes. Every step may be made twice.
 *
 * @param array $move
 * @param array $batch  an empty batch of this place
 * @return array|null
 */
function pg_base_move_catalogue_end(array $move, array $batch)
{
    if (!empty($batch['place']['history'])) {
        $result = db_q("SELECT history.product_id, history.price, history.currency, products.price AS price_now
            FROM product_price_history AS history
            INNER JOIN (
                SELECT product_id, MAX(id) AS id
                FROM product_price_history
                WHERE id >= ? AND channel = 'web' AND source <> 'offer'
                GROUP BY product_id
            ) AS newest ON newest.id = history.id
            INNER JOIN products ON products.id = history.product_id
            WHERE history.currency = ? AND products.price = history.price AND products.price <> 0
            LIMIT " . PG_BASE_MOVE_BATCH, array((int) $batch['place']['history'], $move['old']));

        if (!($result instanceof mysqli_result)) {
            return null;
        }

        $rows = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        $batch['writes'] = pg_base_move_catalogue_late_writes($rows, $move, time());

        if ($batch['writes'] !== array()) {
            $batch['counts'] = array('products' => count($batch['writes']));

            return $batch;
        }
    }

    // The late prices are asked for once more afterwards, as this may take a
    // while.
    if (empty($batch['place']['renewed'])) {
        pg_base_move_catalogue_renew($move);
        $batch['place']['renewed'] = 1;

        return $batch;
    }

    return pg_base_move_copy_drop('catalogue') ? array('done' => true) + $batch : null;
}

/**
 * What follows a change of every price, as after a product import: bundles
 * priced as the sum of their products, the marketplaces, supplier feeds, the
 * stored pages, the search index and the product feeds.
 *
 * @param array $move
 * @return void
 */
function pg_base_move_catalogue_renew(array $move)
{
    // The change of the base may have been made by this very request, which
    // still counts in the old one: a set's sum is of the new.
    pg_base_move_catalogue_base(true);
    pg_bundle_refresh_all();

    if (pg_schema_has('marketplace_accounts')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketplace_pricing_settings.php');

        foreach ((array) db_values("SELECT id FROM marketplace_accounts WHERE status = 'active'") as $account_id) {
            mp_pricing_requeue_request((int) $account_id);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/supplier_feed_choice.php');
    pg_supplier_feed_rates_note_all($move['new']);

    pg_page_cache_bump();
    pg_search_index_refresh_soon();

    if (pg_schema_has('cron_runs')) {
        $jobs = pg_cron_jobs();
        db_q("UPDATE cron_runs SET last_run_at = LEAST(last_run_at, UNIX_TIMESTAMP() - ?) WHERE job_name = 'product_feed_job'",
            array((int) ($jobs['product_feed_job']['interval'] ?? 86400)));
    }
}

/**
 * The tables as the Site Log and a refusal name them.
 *
 * @return array  table => name
 */
function pg_base_move_catalogue_names()
{
    return array(
        'products' => lang('Products'),
        'offer_actions' => lang('Offers'),
        'offer_rules' => lang('Offers'),
        'offers' => lang('Offers'),
        'offer_conditions' => lang('Offers'),
        'shipping_methods' => lang('Shipping methods'),
        'zones' => lang('Shipping zones'),
        'containers' => lang('Packages'),
        'shipping_rates' => lang('Stored carrier rates'),
        'booking_services' => lang('Booking services'),
        'erp_account_prices' => lang('Account prices'),
        'marketplace_price_rules' => lang('Marketplace price rules'),
        'marketplace_price_state' => lang('Marketplace listings'),
        'order_items' => lang('Lines of open carts'),
        'product_groups' => lang('Variant sets'),
    );
}

/**
 * The part's line of the Site Log.
 *
 * @param array $move
 * @param array $counts  table => rows; kept: rows with an amount saved since
 *                       the opening; broken: texts that stayed as they were
 * @return string
 */
function pg_base_move_catalogue_log(array $move, array $counts)
{
    $told = array();

    foreach (pg_base_move_catalogue_names() as $table => $name) {
        if (!empty($counts[$table])) {
            $told[$name] = ($told[$name] ?? 0) + (int) $counts[$table];
        }
    }

    foreach ($told as $name => $count) {
        $told[$name] = $name . ' ' . $count;
    }

    $text = pg_log_lang(array(
        'string' => 'Move from {var:1} to {var:2}, prices and fees expressed in {var:2} at the rate {var:3}: {var:4}.',
        'vars' => array($move['old'], $move['new'], $move['rate'], ($told === array()) ? '0' : implode(', ', $told)),
    ));

    if (!empty($counts['kept'])) {
        $text .= ' ' . pg_log_lang(array(
            'string' => '{var:1} records had an amount saved after the change; that amount is in {var:2} and stayed.',
            'vars' => array((int) $counts['kept'], $move['new']),
        ));
    }

    if (!empty($counts['broken'])) {
        $text .= ' ' . pg_log_lang(array(
            'string' => '{var:1} price rules could not be read and stayed as they were: look at the order discounts of offers and at variant sets.',
            'vars' => array((int) $counts['broken']),
        ));
    }

    return $text;
}
