<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The catalogue's part of the move to another base currency (base_move.php):
 * product prices, offers, shipping fees, bookings, an account's own prices,
 * marketplace price rules and listings, the lines of open carts that keep
 * their own figure, and the price rules of variant sets.
 *
 * These amounts name no currency, and staff may save one while the job runs:
 * then it is in the new base already and must not get the rate again. So the
 * amounts are copied when the move is opened, before the new base is
 * written, and an amount is converted only while it is what the copy says.
 * A row that is not in the copy was made since. It is asked value by value:
 * a form posts back every amount of its row, so a row's date tells nothing
 * of the amounts nobody touched.
 *
 * The copy is kept in config_text, cut into texts named
 * base_currency_move_catalogue_<number>, each with the rows of one table:
 *   {"table": "products", "rows": [[<key>, <amount>, ...], ...]}
 * the amounts in the order of pg_base_move_catalogue_tables(), then the
 * second key column when the table has one. Planning a row twice is
 * harmless: once converted it is not what the copy says any more.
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

// Bytes of one text of the copy (config_text keeps 65,535).
define('PG_BASE_MOVE_CATALOGUE_BYTES', 60000);

// Bytes of JSON the writes of one batch may take beside the rest of the
// move's record.
define('PG_BASE_MOVE_CATALOGUE_BATCH_BYTES', 48000);

/**
 * The tables, in the order they are converted.
 *   key      the key column, 'id' when not named
 *   by       a second key column, for a table without a key of one column
 *   fixed    column => value every row has: written in the statement too
 *   amounts  columns with minor units
 *   text     column => 'tiers' or 'variants', a text with amounts inside
 *   read     column => expression it is read with
 *   from, where  a join and a condition for the rows
 *   max      the highest amount its columns keep
 *   touch    a column that gets the time of the write
 *
 * @return array  table => description
 */
function pg_base_move_catalogue_tables()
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
        'erp_account_prices' => array('key' => 'product_id', 'by' => 'account_id', 'amounts' => array('price'), 'max' => 9007199254740991),
        // step_unit 0 is an amount, 1 a percentage.
        'marketplace_price_rules' => array('amounts' => array('fixed', 'step'), 'max' => 2147483647,
            'read' => pg_schema_has('marketplace_price_rules', 'step_unit') ? array('step' => 'IF(step_unit = 0, step, 0)') : array()),
        'marketplace_price_state' => array('key' => 'product_id', 'by' => 'account_id', 'amounts' => array('own_price', 'own_floor', 'robot_price', 'lost_price')),
        // Every other line is priced again when its cart is read. A cart in
        // a market's currency, or with a payment started in the old base
        // (base_move_orders.php), names its currency.
        'order_items' => array('amounts' => array('price'), 'max' => 2147483647,
            'from' => 'order_items INNER JOIN orders ON orders.id = order_items.order_id LEFT JOIN products ON products.id = order_items.product_id',
            'where' => "orders.status = 'incomplete' AND orders.charged_currency = '' AND (order_items.offer_id <> 0 OR products.selection_type = 'donation')"),
        'product_groups' => array('text' => array('variant_price_rules' => 'variants')),
    );
}

/**
 * The columns with an amount, those of one table in the copy's order. Pure.
 *
 * @param string $table
 * @return array
 */
function pg_base_move_catalogue_columns($table)
{
    $about = pg_base_move_catalogue_tables()[$table];

    return array_merge($about['amounts'] ?? array(), array_keys($about['text'] ?? array()));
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
 * @param array  $copy  the same columns when the move was opened; a rule
 *                      set's as its MD5
 * @param array  $move  new, rate
 * @return array  was, set; kept (an amount was saved since the opening);
 *                broken (a text could not be read and stays)
 */
function pg_base_move_catalogue_values($table, array $row, array $copy, array $move)
{
    $about = pg_base_move_catalogue_tables()[$table];
    $values = array('was' => array(), 'set' => array(), 'kept' => false, 'broken' => false);

    foreach ($about['amounts'] ?? array() as $column) {
        if ((int) $row[$column] !== (int) $copy[$column]) {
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
        if (($moved === null) || (strlen((string) json_encode(array($text, $moved))) > PG_BASE_MOVE_CATALOGUE_BATCH_BYTES / 2)) {
            $values['broken'] = true;
            continue;
        }

        $values['kept'] = $values['kept'] || ($text !== (string) $copy[$column] && ($kind === 'tiers'));
        $values['was'][$column] = $text;
        $values['set'][$column] = $moved;
    }

    foreach ($values['set'] as $column => $value) {
        if ((string) $value === (string) $values['was'][$column]) {
            unset($values['was'][$column], $values['set'][$column]);
        }
    }

    return $values;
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
 * The rows of a table as the texts of the copy. Pure.
 *
 * @param string $table
 * @param array  $rows   lists: key, amounts, second key
 * @return array  texts
 */
function pg_base_move_catalogue_copy($table, array $rows)
{
    $head = '{"table":"' . $table . '","rows":[';
    $texts = array();
    $text = '';

    foreach ($rows as $row) {
        $row = (string) json_encode($row);

        if (($text !== '') && (strlen($head) + strlen($text) + strlen($row) + 3 > PG_BASE_MOVE_CATALOGUE_BYTES)) {
            $texts[] = $head . $text . ']}';
            $text = '';
        }

        $text .= (($text === '') ? '' : ',') . $row;
    }

    if ($text !== '') {
        $texts[] = $head . $text . ']}';
    }

    return $texts;
}

/**
 * Reads rows of a table with an amount.
 *
 * @param string     $table
 * @param array|null $keys  only these keys; null for all, the empty ones left
 *                          out
 * @return mysqli_result|null  each: the key as pg_key, the second as pg_by
 *                             ('' without one), the columns
 */
function pg_base_move_catalogue_read($table, $keys = null)
{
    $about = pg_base_move_catalogue_tables()[$table];
    $select = array($table . "." . ($about['key'] ?? 'id') . " AS pg_key", (isset($about['by']) ? $table . "." . $about['by'] : "''") . " AS pg_by");
    $where = isset($about['where']) ? array($about['where']) : array();
    $any = array();

    foreach (pg_base_move_catalogue_columns($table) as $column) {
        $select[] = ($about['read'][$column] ?? $table . "." . $column) . " AS " . $column;
        $any[] = $table . "." . $column . (isset($about['text'][$column]) ? " <> ''" : " <> 0");
    }

    foreach ($about['fixed'] ?? array() as $column => $value) {
        $where[] = $table . "." . $column . " = '" . e($value) . "'";
    }

    $where[] = ($keys === null)
        ? "(" . implode(" OR ", $any) . ")"
        : $table . "." . ($about['key'] ?? 'id') . " IN (" . implode(', ', array_map('intval', $keys)) . ")";

    $result = db_q("SELECT " . implode(', ', $select) . " FROM " . ($about['from'] ?? $table) . " WHERE " . implode(' AND ', $where)
        . (($keys === null) ? " ORDER BY pg_by, pg_key" : ""));

    return ($result instanceof mysqli_result) ? $result : null;
}

/**
 * Copies the amounts there are when the move is opened.
 *
 * @param array $move  new, rate
 * @return array|string|null  the first place: n (the text), at (the row in
 *                            it), of (how many texts), history (price
 *                            history rows from this id on are later); a text
 *                            when an amount would not fit; null when a query
 *                            failed
 */
function pg_base_move_catalogue_start(array $move)
{
    $texts = array();

    foreach (pg_base_move_catalogue_tables() as $table => $about) {
        if (!pg_schema_has($table)) {
            continue;
        }

        $result = pg_base_move_catalogue_read($table);

        if ($result === null) {
            return null;
        }

        $rows = array();

        while ($read = mysqli_fetch_assoc($result)) {
            $row = array((int) $read['pg_key']);
            $amounts = array();

            foreach ($about['amounts'] ?? array() as $column) {
                $amounts[] = ($read[$column] === null) ? null : (int) $read[$column];
            }

            $fits = !pg_base_move_catalogue_too_large($table, $amounts, $move['rate']);
            $row = array_merge($row, $amounts);

            foreach ($about['text'] ?? array() as $column => $kind) {
                $row[] = ($kind === 'variants') ? md5((string) $read[$column]) : (string) $read[$column];

                if ($kind === 'tiers') {
                    $moved = (string) pg_base_move_catalogue_tiers($read[$column], $read[$column], $move['rate'], $move['new']);
                    $fits = (strlen($moved) <= 255)
                        && !pg_base_move_catalogue_too_large('products', array_column((array) pg_base_move_catalogue_rungs($read[$column]), 0), $move['rate']);
                }
            }

            if (!$fits) {
                return lang(array(
                    'string' => 'The shop cannot move to {var:1}: at this rate an amount would be higher than what can be stored. Look at: {var:2}.',
                    'vars' => array($move['new'], pg_base_move_catalogue_names()[$table]),
                ));
            }

            if (isset($about['by'])) {
                $row[] = (int) $read['pg_by'];
            }

            $rows[] = $row;
        }

        $texts = array_merge($texts, pg_base_move_catalogue_copy($table, $rows));
    }

    // One a move given up left behind.
    if (!pg_base_move_texts_forget()) {
        return null;
    }

    foreach ($texts as $key => $text) {
        if (!pg_config_text_save('base_currency_move_catalogue_' . ($key + 1), $text)) {
            return null;
        }
    }

    return array(
        'n' => 1,
        'at' => 0,
        'of' => count($texts),
        'history' => pg_schema_has('product_price_history') ? (int) db_value("SELECT COALESCE(MAX(id), 0) + 1 FROM product_price_history") : 0,
    );
}

/**
 * The writes of rows of the copy, rows with the same values in one, as many
 * as fit the record. Pure.
 *
 * @param string $table
 * @param array  $rows   of the copy
 * @param array  $now    "key|second key" => the row's columns as they are; a
 *                       row deleted since is missing
 * @param array  $move
 * @param int    $time   the time of the write
 * @param int    $bytes  JSON the writes may take
 * @return array  writes, counts, taken (how many of the rows)
 */
function pg_base_move_catalogue_writes($table, array $rows, array $now, array $move, $time, $bytes = PG_BASE_MOVE_CATALOGUE_BATCH_BYTES)
{
    $about = pg_base_move_catalogue_tables()[$table];
    $columns = pg_base_move_catalogue_columns($table);
    $writes = array();
    $counts = array();
    $size = 2;
    $taken = 0;

    foreach ($rows as $row) {
        $id = (int) array_shift($row);
        $by = isset($about['by']) ? array_pop($row) : '';

        if (!isset($now[$id . '|' . $by])) {
            $taken++;
            continue;
        }

        $values = pg_base_move_catalogue_values($table, $now[$id . '|' . $by], array_combine($columns, $row), $move);

        if ($values['set'] !== array()) {
            $write = array('table' => $table, 'ids' => array(), 'was' => $values['was'], 'set' => $values['set']);

            if (isset($about['key'])) {
                $write['key'] = $about['key'];
            }

            if (isset($about['by']) || isset($about['fixed'])) {
                $write['where'] = isset($about['by']) ? array($about['by'] => (int) $by) : $about['fixed'];
            }

            if (isset($about['touch'])) {
                $write['set'][$about['touch']] = (int) $time;
            }

            $same = (string) json_encode($write);
            $size += strlen((string) $id) + 1 + (isset($writes[$same]) ? 0 : strlen($same) + 1);

            // The first row always goes in, or the place would never move.
            if (($size > (int) $bytes) && ($taken > 0)) {
                break;
            }

            $writes[$same] = $writes[$same] ?? $write;
            $writes[$same]['ids'][] = $id;
            $counts[$table] = ($counts[$table] ?? 0) + 1;
        }

        foreach (array('kept', 'broken') as $name) {
            if ($values[$name]) {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        $taken++;
    }

    return array('writes' => array_values($writes), 'counts' => $counts, 'taken' => $taken);
}

/**
 * The next batch (base_move.php). A text of the copy is left only by a batch
 * that read nothing and had no row to try again: until then the record's
 * "again" is of that text's table.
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

    $copy = json_decode((string) db_value("SELECT value FROM config_text WHERE name = 'base_currency_move_catalogue_" . (int) $place['n'] . "'"), true);

    if (!is_array($copy)) {
        return null;
    }

    // A key without its second one may name rows already converted too; those
    // are not what the copy says any more. Rows not reached yet keep their turn.
    $rows = ($again === array())
        ? array_slice($copy['rows'], (int) $place['at'], max(1, (int) $limit))
        : array_values(array_filter(array_slice($copy['rows'], 0, (int) $place['at']), function ($row) use ($again) {
            return in_array((int) $row[0], $again, true);
        }));

    if ($rows === array()) {
        $batch['place'] = array('n' => $place['n'] + 1, 'at' => 0) + $place;

        return $batch;
    }

    $result = pg_base_move_catalogue_read($copy['table'], array_unique(array_column($rows, 0)));

    if ($result === null) {
        return null;
    }

    $now = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $now[$row['pg_key'] . '|' . $row['pg_by']] = $row;
    }

    // Rows tried again come alone and are not cut: they fitted before.
    $built = pg_base_move_catalogue_writes($copy['table'], $rows, $now, $move, time(), ($again === array()) ? PG_BASE_MOVE_CATALOGUE_BATCH_BYTES : PHP_INT_MAX);

    if ($again === array()) {
        $batch['place']['at'] = (int) $place['at'] + $built['taken'];
        $batch['counts'] = $built['counts'];
    }

    return array('writes' => $built['writes']) + $batch;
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

    return pg_base_move_texts_forget() ? array('done' => true) + $batch : null;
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
