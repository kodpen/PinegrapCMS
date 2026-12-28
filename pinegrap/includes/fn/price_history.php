<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product price history: a row in product_price_history (2026.11.0, 11.0.2)
 * each time the price a product sells at changes.
 *
 * The "price before the discount" a shop may show beside a reduced price is
 * the lowest price of a period before the reduction: 30 days under the
 * Turkish price label regulation and the EU Omnibus rule, the previous 10
 * days for discount advertising in Turkey from 1 August 2026. That figure can
 * only be honest if this table sees every change, wherever it was made, so
 * every code path that writes products.price calls pg_price_history_record()
 * after its write:
 *
 *   - product_builder.php: pg_pb_create_product() (the product screens, a
 *     variant set and its price rules, the API, the Workspace, design
 *     templates), pg_pb_update_product(), pg_pb_quick_update() (the product
 *     list's in-place edit);
 *   - edit_products.php (mass edit), view_folder_and_files_f.php (bulk edit
 *     and quick edit of the file manager), import_products.php,
 *     duplicate_products.php and duplicate_product();
 *   - includes/api/resources/products.php (update and bulk prices; MCP tools
 *     run the same routes), includes/workspace/changes.php (record edit).
 *
 * A new writer of products.price adds the same call. A writer that changes
 * many products in a loop queues each one after its write with
 * pg_price_history_queue() and calls pg_price_history_flush() after the loop:
 * the queue is written every PG_PRICE_HISTORY_CHUNK products and once more
 * when the request ends, so a file import stopped halfway by an error or by
 * the server's time limit still has a row for every price it changed.
 *
 * pg_pb_delete_product() removes a deleted product's rows: MySQL 5.7 may hand
 * its id to a new product after a restart, which must not inherit them.
 *
 * Writers do not say what the price was or became. They name the products
 * they may have changed; the recorder reads the price now stored, compares it
 * with the newest row a writer wrote and writes a row only where the two
 * differ. A save that left the price alone writes nothing, a writer that
 * cannot tell whether it changed the price (the product screen) can call it
 * every time, and no row can carry a price that never reached the table.
 *
 * An offer changes what a visitor pays without changing products.price, and a
 * past offer price inside the period is a price that applied. The general job
 * records those (pg_price_history_offer_pass_run(), source 'offer'): once an
 * hour, the price the open offers give a visitor with no offer code and no
 * account, for each product where it differs from the newest row, so an
 * offer's start, its end and a change of it are all rows. Read in order, the
 * newest row at or before a moment is what such a visitor paid then.
 *
 * products.price is the shop's own price, so every row written here has the
 * channel 'web'. A marketplace account with price rules sells at its own
 * price: its rows have the channel 'marketplace:<account id>', written by
 * mp_pricing_history_record() (includes/fn/marketplace_pricing.php).
 *
 * The rows are read back, oldest first, through pg_price_history_list_sql():
 * the external API lists them under GET /products/{id}/price-history
 * (includes/api/resources/products.php), and the MCP tools run the same route.
 *
 * The reference price of a product is worked out from those rows by
 * pg_price_history_reference(), over the rows pg_price_history_window_sql()
 * reads for a page of products in one statement. The storefront asks for a
 * page at once through pg_price_reference_page(): the catalog widgets'
 * __reference_price / __reference_label tokens and the legacy catalog page
 * (pg_price_reference_catalog_items()).
 *
 * A product's fixed price in a market is a price of its own as well: its rows
 * have the channel 'market:<market id>' and the market's currency, queued by
 * the one writer of market_prices (pg_price_history_market_queue()) and, for
 * offers, written by the same pass. There 'initial' says that the price
 * before the row is not in the channel.
 *
 * Once a day the general job trims the history to thirteen months
 * (pg_price_history_trim_run()): older rows go, except, in each product and
 * channel, the newest one before that point, which says what the price was
 * then, and the newest row a writer wrote, which the recorder compares with.
 *
 * Recording never stops the request that changed the price: the price is
 * already saved when it runs. A failed statement is written to the error log
 * and the next save of that product catches up, because the comparison is
 * with the newest row and not with the previous price.
 *
 * The same step added products.compare_at_price, the merchant's own "was"
 * price for an article. It is not a price the article sells at, so it never
 * reaches the history; the helpers at the end of this file say how it is read
 * and stored by every writer (the product screen and list, the import, the
 * external API, the copy paths).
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
 * The channel products.price is sold through.
 */
define('PG_PRICE_HISTORY_WEB', 'web');

/**
 * Products read and written per statement, so a bulk change of thousands of
 * products stays a handful of short queries.
 */
define('PG_PRICE_HISTORY_CHUNK', 500);

/**
 * True when the table is in the database (2026.11.0, 11.0.2).
 *
 * @return bool
 */
function pg_price_history_ready()
{
    return pg_schema_has('product_price_history', 'source');
}

/**
 * The source labels a history row can carry.
 *
 * initial: the price the product had when the history began (the upgrade; in
 * a market's channel also a price set where there was no fixed one);
 * panel: a screen of the panel, the Workspace included; import: a product
 * import file; api: the external API and the MCP tools; offer: the general
 * job's record of what the open offers made the price; erp is kept for a
 * writer that will need it; rule: a marketplace account's channel price from
 * its price rules or the shop's price (includes/fn/marketplace_pricing.php);
 * repricer: the price the marketplace repricer set; supplier: a supplier
 * feed's price rule (includes/fn/supplier_feed_sync.php).
 *
 * @return string[]
 */
function pg_price_history_sources()
{
    return array('initial', 'panel', 'import', 'api', 'offer', 'erp', 'rule', 'repricer', 'supplier');
}

/**
 * The label to store for a writer's source.
 *
 * An unknown label is stored as 'panel' rather than refused: the row matters
 * more than its label.
 *
 * @param mixed $source
 * @return string
 */
function pg_price_history_source($source)
{
    if (!is_string($source)) {
        return 'panel';
    }

    $source = strtolower(trim($source));

    return in_array($source, pg_price_history_sources(), true) ? $source : 'panel';
}

/**
 * The channel name to store, or null when it is not one: 'web', 'pos',
 * 'market:<market id>' or 'marketplace:<code>' with a lower-case code. Only names of this shape reach
 * a statement, so they are written into it without escaping.
 *
 * @param mixed $channel
 * @return string|null
 */
function pg_price_history_channel($channel)
{
    if (!is_string($channel)) {
        return null;
    }

    return (preg_match('/^(web|pos|market:[1-9][0-9]{0,9}|marketplace:[a-z0-9_-]{1,40})$/D', $channel) === 1) ? $channel : null;
}

/**
 * A currency code as stored: up to three capital letters, nothing else.
 *
 * @param mixed $code
 * @return string
 */
function pg_price_history_currency_code($code)
{
    if (!is_string($code)) {
        return '';
    }

    return substr((string) preg_replace('/[^A-Z]/', '', strtoupper($code)), 0, 3);
}

/**
 * The product ids a writer handed over: one id or a list of them, as integers
 * or as the strings a form posts. Anything that is not a whole number above
 * zero is dropped, and each id is kept once.
 *
 * @param mixed $product_ids
 * @return int[]
 */
function pg_price_history_ids($product_ids)
{
    if (!is_array($product_ids)) {
        $product_ids = array($product_ids);
    }

    $ids = array();

    foreach ($product_ids as $id) {
        if (is_int($id)) {
            $id = (string) $id;
        }

        if (!is_string($id)) {
            continue;
        }

        $id = trim($id);

        if ((preg_match('/^[0-9]{1,10}$/', $id) !== 1) || ((int) $id <= 0)) {
            continue;
        }

        $ids[(int) $id] = true;
    }

    return array_keys($ids);
}

/**
 * The products whose stored price needs a history row.
 *
 * A product with no history gets its first row. One whose newest row has the
 * same price in the same currency gets none. A change of the base currency is
 * a new price even when the number stays: 100 lira and 100 dollars are not
 * the same price. After the shop's move to another base the row before it is
 * read at the move's rate, so a price the move carried over is no change. Nor
 * is one it has not reached yet, whose number is still the row's.
 *
 * @param array      $current  product id => price now stored (minor units)
 * @param array      $newest   product id => array('price' => ..., 'currency' => ...), the newest row of each product that has one
 * @param string     $currency the base currency code
 * @param array|null $move     pg_price_history_move()
 * @return array product id => price (int), in the order of $current
 */
function pg_price_history_changes($current, $newest, $currency, $move = null)
{
    $changes = array();
    $waits = is_array($move) && !array_key_exists('catalogue', $move['done']);

    foreach ($current as $id => $price) {
        $id = (int) $id;
        $price = (int) $price;

        if (isset($newest[$id])) {
            $row = pg_price_history_rebased($newest[$id], $move, $currency);

            if (((string) $row['currency'] === (string) $currency)
                && (((int) $row['price'] === $price) || ($waits && ($row !== $newest[$id]) && ((int) $newest[$id]['price'] === $price)))) {
                continue;
            }
        }

        $changes[$id] = $price;
    }

    return $changes;
}

/**
 * A history row as it is read after the shop's move to another base currency
 * (base_move.php): one of the old base at the move's rate, with the new
 * base's code; any other as it is. No row is rewritten. Pure.
 *
 * @param array      $row      price, currency
 * @param array|null $move     pg_price_history_move()
 * @param string     $currency the base currency code now
 * @return array  $row
 */
function pg_price_history_rebased($row, $move, $currency)
{
    if (!is_array($move) || ($move['new'] !== pg_price_history_currency_code($currency))
        || (pg_price_history_currency_code($row['currency'] ?? '') !== $move['old'])) {
        return $row;
    }

    return array('price' => pg_base_move_amount($row['price'], $move['rate'], $move['new']), 'currency' => $move['new']) + $row;
}

/**
 * The record of the shop's last move to another base currency, null when it
 * never moved.
 *
 * @param bool $fresh  asks the database, not the request's first reading: for
 *                     a writer, which may have begun before the move
 * @return array|null
 */
function pg_price_history_move($fresh = false)
{
    if (!function_exists('pg_config_text') || !function_exists('pg_base_move_decode')) {
        return null;
    }

    return pg_base_move_decode($fresh ? (string) pg_base_move_read() : pg_config_text('base_currency_move'));
}

/**
 * The query for the newest history row of each of the products, in one
 * channel. The id orders the rows of a product: they are only ever appended.
 *
 * $except_source leaves the rows of one source out. The writers of
 * products.price pass 'offer': an offer row holds what visitors were shown
 * with an offer applied, not the stored price, so comparing the stored price
 * with it would write a row on every save made while an offer runs.
 *
 * @param int[]  $ids
 * @param string $channel
 * @param string $except_source '' for every source, or one of pg_price_history_sources()
 * @return string '' when the channel or the source is not one, or there is no id
 */
function pg_price_history_newest_sql($ids, $channel, $except_source = '')
{
    $channel = pg_price_history_channel($channel);
    $ids = pg_price_history_ids($ids);

    if (($channel === null) || !$ids) {
        return '';
    }

    $source_sql = '';

    if ($except_source !== '') {
        if (!in_array($except_source, pg_price_history_sources(), true)) {
            return '';
        }

        $source_sql = "
                AND (source <> '" . $except_source . "')";
    }

    return "SELECT history.product_id, history.price, history.currency
        FROM product_price_history AS history
        INNER JOIN (
            SELECT MAX(id) AS id
            FROM product_price_history
            WHERE
                (product_id IN (" . implode(',', $ids) . "))
                AND (channel = '" . $channel . "')" . $source_sql . "
            GROUP BY product_id
        ) AS newest ON newest.id = history.id";
}

/**
 * The statement that writes one row per changed product, or '' when nothing
 * changed.
 *
 * @param array  $changes  product id => price, from pg_price_history_changes()
 * @param string $channel
 * @param string $currency
 * @param string $source   one of pg_price_history_sources()
 * @param int    $now
 * @return string '' when nothing changed or a label is not one the history keeps
 */
function pg_price_history_insert_sql($changes, $channel, $currency, $source, $now)
{
    $channel = pg_price_history_channel($channel);
    $currency = pg_price_history_currency_code($currency);

    if (!$changes || ($channel === null) || !in_array($source, pg_price_history_sources(), true)) {
        return '';
    }

    $values = array();

    foreach ($changes as $id => $price) {
        $values[] = "('" . (int) $id . "', '" . $channel . "', '" . (int) $price . "', '"
            . $currency . "', '" . (int) $now . "', '" . $source . "')";
    }

    return "INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source) VALUES "
        . implode(', ', $values);
}

/**
 * The query that lists one product's history rows, oldest first: what the
 * external API answers GET /products/{id}/price-history with, and the order
 * a window's lowest price is read in.
 *
 * Rows are ordered by changed_at and then by id, and a cursor compares the
 * pair, so two rows stamped in the same second are each walked once;
 * $descending walks the same pair the other way, the latest change first. The
 * optional channel narrows the rows to one sales channel and is written into
 * the statement as it is, so only a name pg_price_history_channel() accepts
 * reaches it; $since keeps rows stamped at or after a moment.
 *
 * @param int|string $product_id
 * @param string     $channel  '' or null for every channel
 * @param int        $since    unix time, 0 for no lower bound
 * @param array|null $cursor   array('v' => changed_at, 'i' => id) of the last row read, as api_cursor_decode() gives it
 * @param int        $rows     rows to fetch (a caller fetches one more than its page to learn whether there is another)
 * @param bool       $descending  true for the latest change first
 * @return string '' when the product id is not one or the channel is not a channel
 */
function pg_price_history_list_sql($product_id, $channel = null, $since = 0, $cursor = null, $rows = 50, $descending = false)
{
    $ids = pg_price_history_ids($product_id);

    if (count($ids) !== 1) {
        return '';
    }

    $where = array("product_id = '" . $ids[0] . "'");

    if (is_string($channel) && ($channel !== '')) {
        $channel = pg_price_history_channel($channel);

        if ($channel === null) {
            return '';
        }

        $where[] = "channel = '" . $channel . "'";
    }

    if ((int) $since > 0) {
        $where[] = "changed_at >= '" . (int) $since . "'";
    }

    $past = $descending ? '<' : '>';
    $direction = $descending ? 'DESC' : 'ASC';

    if (is_array($cursor) && isset($cursor['v'], $cursor['i'])) {
        $where[] = "(changed_at " . $past . " '" . (int) $cursor['v'] . "'
                OR (changed_at = '" . (int) $cursor['v'] . "' AND id " . $past . " '" . (int) $cursor['i'] . "'))";
    }

    return "SELECT id, channel, price, currency, changed_at, source
        FROM product_price_history
        WHERE " . implode(' AND ', $where) . "
        ORDER BY changed_at " . $direction . ", id " . $direction . "
        LIMIT " . max(1, (int) $rows);
}

/**
 * The base currency's code, which every products.price is kept in.
 *
 * init.php defines it for every request; a caller that runs without it reads
 * the currencies table the way init.php does, and falls back to USD as
 * init.php does when no currency is marked as the base.
 *
 * @return string
 */
function pg_price_history_currency()
{
    static $code = null;

    if ($code !== null) {
        return $code;
    }

    if (defined('BASE_CURRENCY_CODE')) {
        $code = (string) BASE_CURRENCY_CODE;
    } else {
        $result = @mysqli_query(db::$con, "SELECT code FROM currencies WHERE base = '1' LIMIT 1");
        $row = $result ? mysqli_fetch_row($result) : null;
        $code = (is_array($row) && isset($row[0]) && ((string) $row[0] !== '')) ? (string) $row[0] : 'USD';
    }

    // The migration that started the history falls back to USD the same way.
    $code = pg_price_history_currency_code($code);

    if ($code === '') {
        $code = 'USD';
    }

    return $code;
}

/**
 * Write a history row for each of the products whose stored price differs
 * from the newest row of its history. Called after a write that may have
 * changed products.price.
 *
 * @param int|string|array $product_ids
 * @param string           $source one of pg_price_history_sources()
 * @param string           $currency the prices' currency; '' for the base
 * @return int the rows written
 */
function pg_price_history_record($product_ids, $source, $currency = '')
{
    $ids = pg_price_history_ids($product_ids);

    if (!$ids || !class_exists('db', false) || empty(db::$con) || !pg_price_history_ready()) {
        return 0;
    }

    $source = pg_price_history_source($source);
    $written = 0;

    if ((string) $currency === '') {
        $currency = pg_price_history_currency();
        $worked_out = function_exists('pg_base_move_catalogue_base') ? pg_base_move_catalogue_base() : $currency;

        // In a request that began before the shop's move, a set's sum is of
        // the new base already, as the prices it adds up are.
        if (($worked_out !== '') && ($worked_out !== $currency) && pg_bundles_ready()) {
            $summed = array_map('intval', (array) db_values("SELECT id FROM products
                WHERE id IN (" . implode(',', $ids) . ") AND bundle = '1' AND bundle_pricing = 'sum'"));

            if ($summed) {
                $written = pg_price_history_record($summed, $source, $worked_out);
                $ids = array_values(array_diff($ids, $summed));
            }
        }
    }

    // A failed statement costs its own chunk only: the chunks after it are
    // still recorded, so one failure in a large import does not leave out
    // the changes of every product after it.
    foreach (array_chunk($ids, PG_PRICE_HISTORY_CHUNK) as $chunk) {
        $result = @mysqli_query(db::$con, "SELECT id, price FROM products WHERE id IN (" . implode(',', $chunk) . ")");

        if (!$result) {
            pg_price_history_log_failure('reading the prices');
            continue;
        }

        $current = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $current[(int) $row['id']] = (int) $row['price'];
        }

        if (!$current) {
            continue;
        }

        // Against the newest row a writer of products.price wrote: an offer
        // row is not a stored price (pg_price_history_newest_sql()).
        $result = @mysqli_query(db::$con, pg_price_history_newest_sql(array_keys($current), PG_PRICE_HISTORY_WEB, 'offer'));

        if (!$result) {
            pg_price_history_log_failure('reading the history');
            continue;
        }

        $newest = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $newest[(int) $row['product_id']] = $row;
        }

        $move = pg_price_history_move(true);
        $changes = pg_price_history_changes($current, $newest, $currency, $move);
        $sql = pg_price_history_insert_sql($changes, PG_PRICE_HISTORY_WEB, $currency, $source, time());

        if ($sql === '') {
            continue;
        }

        if (!@mysqli_query(db::$con, $sql)) {
            pg_price_history_log_failure('writing the history');
            continue;
        }

        $written += count($changes);

        // Written in the base this request began with, which the shop has
        // left since.
        if (is_array($move) && ($move['old'] === $currency)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_catalogue.php');
            pg_base_move_catalogue_settle($changes, $currency, $move);
        }
    }

    return $written;
}

/**
 * The products queued by bulk writers and not written yet, per source label,
 * the changed prices in markets (pg_price_history_market_queue()), and whether the end-of-request flush is registered.
 *
 * @return array
 */
function &pg_price_history_queue_state()
{
    static $state = array('ids' => array(), 'markets' => array(), 'shutdown' => false);

    return $state;
}

/**
 * Queue products a bulk writer has just written, to be recorded every
 * PG_PRICE_HISTORY_CHUNK products, at pg_price_history_flush() and, whatever
 * happens, when the request ends.
 *
 * @param int|string|array $product_ids
 * @param string           $source one of pg_price_history_sources()
 * @return void
 */
function pg_price_history_queue($product_ids, $source)
{
    $source = pg_price_history_source($source);
    $state = &pg_price_history_queue_state();

    foreach (pg_price_history_ids($product_ids) as $id) {
        $state['ids'][$source][$id] = true;
    }

    pg_price_history_flush_at_end();

    if (isset($state['ids'][$source]) && (count($state['ids'][$source]) >= PG_PRICE_HISTORY_CHUNK)) {
        pg_price_history_flush();
    }
}

/**
 * Register the flush for the end of the request, once: exit() and
 * output_error() end the request inside a loop; the functions registered here
 * still run, and so does the end of a request that ran out of time.
 *
 * @return void
 */
function pg_price_history_flush_at_end()
{
    $state = &pg_price_history_queue_state();

    if (!$state['shutdown']) {
        $state['shutdown'] = true;
        register_shutdown_function('pg_price_history_flush');
    }
}

/**
 * Queue a product's changed fixed price in a market, written with the queue
 * (pg_price_history_flush()) as rows of the channel 'market:<market id>'. The
 * history keeps what a visitor is charged, so a price typed with decimals in
 * a currency that has none is taken in whole units.
 *
 * @param int      $product_id
 * @param int      $market_id
 * @param int|null $old        the fixed price before, null for none
 * @param int      $price      minor units of the market's currency
 * @param string   $currency   the market's currency code
 * @param string   $source     one of pg_price_history_sources()
 * @param bool     $new        the product is being made: it had no price before
 * @return void
 */
function pg_price_history_market_queue($product_id, $market_id, $old, $price, $currency, $source, $new = false)
{
    $step = pg_currency_minor_step($currency);
    $old = ($old === null) ? null : (int) pg_round_to_step((int) $old, $step);
    $price = (int) pg_round_to_step((int) $price, $step);

    if ($old === $price) {
        return;
    }

    $state = &pg_price_history_queue_state();
    $state['markets'][] = array(
        'product_id' => (int) $product_id,
        'channel' => 'market:' . (int) $market_id,
        'old' => $old,
        'price' => $price,
        'currency' => $currency,
        'changed_at' => time(),
        'source' => pg_price_history_source($source),
        'new' => (bool) $new,
    );

    pg_price_history_flush_at_end();

    if (count($state['markets']) >= PG_PRICE_HISTORY_CHUNK) {
        pg_price_history_flush();
    }
}

/**
 * The history rows of changed fixed prices. A price that stood before its
 * channel had a row is written first, as 'initial'. So is a price set where
 * the product was sold at its converted price: what it cost before is not in
 * the channel, and no window may read over it. Only a product made with its
 * price has its whole life there. Pure.
 *
 * @param array $moves pg_price_history_market_queue() entries, in order
 * @param array $known 'product id channel' => true for a channel with rows
 * @return array  rows of product_id, channel, price, currency, changed_at, source
 */
function pg_price_history_market_rows(array $moves, array $known)
{
    $rows = array();

    foreach ($moves as $move) {
        $key = $move['product_id'] . ' ' . $move['channel'];
        $row = array_intersect_key($move, array('product_id' => 1, 'channel' => 1, 'price' => 1, 'currency' => 1, 'changed_at' => 1, 'source' => 1));

        if (($move['old'] !== null) && !isset($known[$key])) {
            $rows[] = array('price' => $move['old'], 'source' => 'initial') + $row;
        } elseif (($move['old'] === null) && !$move['new']) {
            $row['source'] = 'initial';
        }

        $rows[] = $row;
        $known[$key] = true;
    }

    return $rows;
}

/**
 * The statement that writes history rows of several channels, '' when one is
 * not a row the history keeps or there is none.
 *
 * @param array $rows pg_price_history_market_rows()
 * @return string
 */
function pg_price_history_rows_sql(array $rows)
{
    $values = array();

    foreach ($rows as $row) {
        $channel = pg_price_history_channel($row['channel']);

        if (($channel === null) || !in_array($row['source'], pg_price_history_sources(), true)) {
            return '';
        }

        $values[] = "('" . (int) $row['product_id'] . "', '" . $channel . "', '" . (int) $row['price'] . "', '"
            . pg_price_history_currency_code($row['currency']) . "', '" . (int) $row['changed_at'] . "', '" . $row['source'] . "')";
    }

    return !$values ? '' : "INSERT INTO product_price_history (product_id, channel, price, currency, changed_at, source) VALUES "
        . implode(', ', $values);
}

/**
 * Write the queued changes of fixed prices, two statements for all of them.
 *
 * @param array $moves
 * @return int  the rows written
 */
function pg_price_history_market_write(array $moves)
{
    if (!$moves || !class_exists('db', false) || empty(db::$con) || !pg_price_history_ready()) {
        return 0;
    }

    $known = array();
    $ids = array();

    foreach ($moves as $move) {
        if ($move['old'] !== null) {
            $ids[$move['product_id']] = true;
        }
    }

    if ($ids) {
        $result = @mysqli_query(db::$con, "SELECT DISTINCT product_id, channel
            FROM product_price_history
            WHERE (product_id IN (" . implode(',', array_keys($ids)) . ")) AND (channel LIKE 'market:%')");

        if (!$result) {
            pg_price_history_log_failure('reading the markets\' channels');
            return 0;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $known[(int) $row['product_id'] . ' ' . $row['channel']] = true;
        }
    }

    $rows = pg_price_history_market_rows($moves, $known);
    $sql = pg_price_history_rows_sql($rows);

    if (($sql === '') || !@mysqli_query(db::$con, $sql)) {
        pg_price_history_log_failure('writing the markets\' channels');
        return 0;
    }

    return count($rows);
}

/**
 * Record every queued product and changed fixed price, and empty the queue.
 *
 * @return int the rows written
 */
function pg_price_history_flush()
{
    $state = &pg_price_history_queue_state();
    $queued = $state['ids'];
    $markets = $state['markets'];
    $state['ids'] = array();
    $state['markets'] = array();
    $written = pg_price_history_market_write($markets);

    foreach ($queued as $source => $ids) {
        $written += pg_price_history_record(array_keys($ids), $source);
    }

    return $written;
}

/**
 * Remove the history of a product that is deleted for good (not one moved to
 * the Recycle Bin, which keeps its id and its prices).
 *
 * @param int $product_id
 * @return void
 */
function pg_price_history_forget($product_id)
{
    $product_id = (int) $product_id;

    if (($product_id <= 0) || !class_exists('db', false) || empty(db::$con) || !pg_price_history_ready()) {
        return;
    }

    if (!db_q("DELETE FROM product_price_history WHERE product_id = ?", array((string) $product_id))) {
        pg_price_history_log_failure('removing the history of a deleted product');
    }
}

/**
 * Put a failed history statement in the error log without ending the request.
 *
 * @param string $step
 * @return void
 */
function pg_price_history_log_failure($step)
{
    if (!function_exists('pg_error_write') || !function_exists('pg_error_entry')) {
        return;
    }

    pg_error_write(pg_error_entry(
        'warning',
        'E_USER_WARNING',
        'Price history: ' . $step . ' failed: ' . mysqli_error(db::$con),
        __FILE__,
        __LINE__,
        array()));
}

/* ------------------------------------------------------------------ *
 * Offer prices: the general job's pass
 * ------------------------------------------------------------------ */

/**
 * How often the general job looks at the offers, in seconds. Offers start and
 * end by the day and are changed by hand, so an hour is close enough: a
 * price is recorded at most this long after it applies, and stays in the
 * history at most this long after it stopped.
 */
define('PG_PRICE_HISTORY_OFFER_EVERY', 3600);

/**
 * Seconds one tick of the general job spends on the pass; a large catalogue
 * is walked over several ticks.
 */
define('PG_PRICE_HISTORY_OFFER_BUDGET', 10);

/**
 * The price the offer pass records for each product: the stored price, or
 * the lowest price the open offers give it, in whole minor units as the cart
 * charges it (it stores the discounted figure in an INT column, rounded).
 * An offer never raises a price: a discounted figure above the stored price
 * was worked out before the price was changed, and the stored price stands.
 *
 * @param array $prices     product id => products.price
 * @param array $discounted product id => discounted price, as get_discounted_product_prices() gives it (whole minor units)
 * @return array product id => price (int), in the order of $prices
 */
function pg_price_history_offer_prices($prices, $discounted)
{
    $out = array();

    foreach ($prices as $id => $price) {
        $id = (int) $id;
        $price = (int) $price;

        if (isset($discounted[$id]) && is_numeric($discounted[$id])) {
            $offer = max(0, (int) round((float) $discounted[$id]));

            if ($offer < $price) {
                $price = $offer;
            }
        }

        $out[$id] = $price;
    }

    return $out;
}

/**
 * The file the pass keeps between ticks: where a pass under way has got to,
 * when the last one finished and whether an offer gave any product a price
 * then. A file rather than a column: losing it (the cleanup of data/temp)
 * costs one full pass, nothing more.
 *
 * @return string
 */
function pg_price_history_offer_marker()
{
    return PG_FUNCTIONS_DIR . '/data/temp/price_history_offers.json';
}

/**
 * The pass's marker as it is used: the last product id done by a pass under
 * way (0: none under way), when the last pass finished, whether an offer gave
 * a price at the end of it, and whether one has so far in the pass under way.
 * Anything unreadable is a pass that never ran, as if offers had run then, so
 * the first pass is a full one.
 *
 * @param mixed $raw the decoded marker
 * @return array('after_id' => int, 'done_at' => int, 'offers' => bool, 'seen' => bool)
 */
function pg_price_history_offer_state($raw)
{
    $raw = is_array($raw) ? $raw : array();

    return array(
        'after_id' => isset($raw['after_id']) ? max(0, (int) $raw['after_id']) : 0,
        'done_at' => isset($raw['done_at']) ? max(0, (int) $raw['done_at']) : 0,
        'offers' => array_key_exists('offers', $raw) ? (bool) $raw['offers'] : true,
        'seen' => !empty($raw['seen']),
    );
}

/**
 * Whether a pass is due at a moment: one is under way, or the last one
 * finished PG_PRICE_HISTORY_OFFER_EVERY seconds ago or more.
 *
 * @param array $state pg_price_history_offer_state()
 * @param int   $now
 * @return bool
 */
function pg_price_history_offer_pass_due_at($state, $now)
{
    return ($state['after_id'] > 0) || ($state['done_at'] <= ((int) $now - PG_PRICE_HISTORY_OFFER_EVERY));
}

/**
 * Whether a due pass has nothing to look at: no offer gives any product a
 * price now, none did at the end of the last pass, and no pass is under way.
 * The history then already holds what visitors are shown, the stored prices,
 * which their writers record themselves.
 *
 * @param array $state      pg_price_history_offer_state()
 * @param array $discounted get_discounted_product_prices() now
 * @return bool
 */
function pg_price_history_offer_pass_idle($state, $discounted)
{
    return !$discounted && !$state['offers'] && ($state['after_id'] === 0);
}

/**
 * Whether the general job should run the pass on this tick.
 *
 * @return bool
 */
function pg_price_history_offer_pass_due()
{
    if (!defined('ECOMMERCE') || (ECOMMERCE !== true) || !pg_price_history_ready()) {
        return false;
    }

    $state = pg_price_history_offer_state(@json_decode((string) @file_get_contents(pg_price_history_offer_marker()), true));

    // While the shop moves to another base currency a price not carried over
    // yet would be recorded as one that applied in the new base.
    return pg_price_history_offer_pass_due_at($state, time()) && !pg_base_move_waits();
}

/**
 * Record, for every product whose price an offer has changed since the
 * newest row of its history, the price visitors are shown now (source
 * 'offer'). Products are walked by id for as many seconds as the tick gives;
 * a pass that runs out of time goes on from the same id on the next tick.
 *
 * The offers are read as get_discounted_product_prices() reads them for a
 * visitor with no special offer code, no account and nothing in the cart,
 * the member prices left out: a price that applies to everybody. Only a run
 * with no signed-in user and no shopping session has that view, which a
 * background run of the general job is; any other run leaves the pass for
 * the next background tick.
 *
 * Written rows are compared with the newest row of any source, so the end of
 * an offer is recorded too: the stored price, as an offer row, from the hour
 * the offer stopped.
 *
 * @param int $seconds
 * @return array('state' => 'done'|'more'|'idle'|'skipped', 'written' => int)
 */
function pg_price_history_offer_pass_run($seconds)
{
    $result = array('state' => 'skipped', 'written' => 0);

    if ((defined('USER_ID') && USER_ID) || !empty($_SESSION['ecommerce'])) {
        return $result;
    }

    if (!class_exists('db', false) || empty(db::$con) || !pg_price_history_ready() || !function_exists('get_discounted_product_prices')) {
        return $result;
    }

    $lock = "LEFT(CONCAT('pg_price_history_offers.', DATABASE()), 64)";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return $result;
    }

    $marker = pg_price_history_offer_marker();
    $state = pg_price_history_offer_state(@json_decode((string) @file_get_contents($marker), true));
    $discounted = get_discounted_product_prices(false);
    $currency = pg_price_history_currency();
    $deadline = microtime(true) + max(1, (int) $seconds);

    if (pg_price_history_offer_pass_idle($state, $discounted)) {
        $state['done_at'] = time();
        $result['state'] = 'idle';
    } else {
        $state['seen'] = $state['seen'] || (bool) $discounted;
        $result['state'] = 'more';

        while (microtime(true) < $deadline) {
            $products = db_q(
                "SELECT id, price
                FROM products
                WHERE id > ?
                ORDER BY id
                LIMIT ?", array((string) (int) $state['after_id'], (int) PG_PRICE_HISTORY_CHUNK));

            if (!$products) {
                pg_price_history_log_failure('reading the prices for the offer pass');
                break;
            }

            $prices = array();

            while ($row = mysqli_fetch_assoc($products)) {
                $prices[(int) $row['id']] = (int) $row['price'];
            }

            if (!$prices) {
                $state = array('after_id' => 0, 'done_at' => time(), 'offers' => $state['seen'], 'seen' => false);
                $result['state'] = 'done';
                break;
            }

            $current = pg_price_history_offer_prices($prices, $discounted);
            $newest_result = @mysqli_query(db::$con, pg_price_history_newest_sql(array_keys($current), PG_PRICE_HISTORY_WEB));

            if (!$newest_result) {
                pg_price_history_log_failure('reading the history for the offer pass');
                break;
            }

            $newest = array();

            while ($row = mysqli_fetch_assoc($newest_result)) {
                $newest[(int) $row['product_id']] = $row;
            }

            $changes = pg_price_history_changes($current, $newest, $currency, pg_price_history_move(true));
            $sql = pg_price_history_insert_sql($changes, PG_PRICE_HISTORY_WEB, $currency, 'offer', time());

            if (($sql !== '') && !@mysqli_query(db::$con, $sql)) {
                pg_price_history_log_failure('writing the offer prices');
                break;
            }

            if ($sql !== '') {
                $result['written'] += count($changes);
            }

            $result['written'] += pg_price_history_offer_markets($prices);

            $ids = array_keys($prices);
            $state['after_id'] = (int) end($ids);
        }
    }

    @file_put_contents($marker, json_encode($state), LOCK_EX);

    db("SELECT RELEASE_LOCK(" . $lock . ")");

    return $result;
}

/**
 * The rows the offer pass owes one market's channel: the price an offer
 * leaves on each fixed price where it is not the newest row's. A fixed price
 * with no row yet is written first, as 'initial', so the offer's row is
 * never read as the first price the product had. Pure.
 *
 * @param string $channel  'market:<market id>'
 * @param string $currency the market's currency code
 * @param array  $prices   product id => array('list' => the fixed price, 'price' => with the offers)
 * @param array  $newest   product id => array('price', 'currency'), the newest row of each
 * @param int    $now
 * @return array  pg_price_history_rows_sql() rows
 */
function pg_price_history_offer_market_rows($channel, $currency, array $prices, array $newest, $now)
{
    $rows = array();
    $row = array('channel' => $channel, 'currency' => $currency, 'changed_at' => (int) $now);

    foreach ($prices as $id => $price) {
        if (!isset($newest[$id])) {
            $rows[] = array('product_id' => $id, 'price' => $price['list'], 'source' => 'initial') + $row;
            $newest[$id] = array('price' => $price['list'], 'currency' => $currency);
        }

        if (pg_price_history_changes(array($id => $price['price']), array($id => $newest[$id]), $currency)) {
            $rows[] = array('product_id' => $id, 'price' => $price['price'], 'source' => 'offer') + $row;
        }
    }

    return $rows;
}

/**
 * The offer pass for the fixed prices of one chunk of products, in every
 * market that is on: what an offer leaves there is worked out as the market's
 * pages do (pg_market_product_price_for()).
 *
 * @param array $prices product id => products.price
 * @return int  the rows written
 */
function pg_price_history_offer_markets($prices)
{
    if (!$prices || !function_exists('pg_market_prices_ready') || !pg_market_prices_ready()) {
        return 0;
    }

    $base = pg_price_history_currency();
    $offers = pg_market_visitor_offers(false);
    $markets = array();
    $written = 0;

    foreach ((array) db_items("SELECT fixed.market_id, fixed.product_id, fixed.price, markets.currency_code, markets.rounding,
            (SELECT exchange_rate FROM currencies WHERE currencies.code = markets.currency_code ORDER BY currencies.id LIMIT 1) AS exchange_rate
        FROM market_prices AS fixed
        INNER JOIN markets ON markets.id = fixed.market_id
        WHERE (markets.enabled = 1) AND (fixed.product_id IN (" . implode(',', pg_price_history_ids(array_keys($prices))) . "))") as $row) {
        $market_id = (int) $row['market_id'];
        $id = (int) $row['product_id'];

        if (!isset($markets[$market_id])) {
            $markets[$market_id] = array(
                'state' => pg_market_cart_state_for($market_id, $row['currency_code'], $row['exchange_rate'], $row['rounding'], $base),
                'currency' => pg_market_price_currency($row),
                'prices' => array(),
            );
        }

        // A currency without a rate: its market is sold in the base one.
        if ($markets[$market_id]['state'] !== null) {
            $markets[$market_id]['prices'][$id] = pg_market_product_price_for($markets[$market_id]['state'], $prices[$id], (int) $row['price'], $offers[$id] ?? array());
        }
    }

    foreach ($markets as $market_id => $market) {
        if (!$market['prices']) {
            continue;
        }

        $channel = 'market:' . $market_id;
        $result = @mysqli_query(db::$con, pg_price_history_newest_sql(array_keys($market['prices']), $channel));

        if (!$result) {
            pg_price_history_log_failure('reading a market\'s channel for the offer pass');
            continue;
        }

        $newest = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $newest[(int) $row['product_id']] = $row;
        }

        $rows = pg_price_history_offer_market_rows($channel, $market['currency'], $market['prices'], $newest, time());

        if (!$rows) {
            continue;
        }

        if (!@mysqli_query(db::$con, pg_price_history_rows_sql($rows))) {
            pg_price_history_log_failure('writing the offer prices of a market');
            continue;
        }

        $written += count($rows);
    }

    return $written;
}

/* ------------------------------------------------------------------ *
 * Retention: the general job's daily trim
 * ------------------------------------------------------------------ */

/**
 * Days a history row is kept: thirteen months (13 x 30.44 days, rounded up),
 * so the same month of last year and the 30-day window before it can still
 * be read. Older rows go, except the ones the history still needs
 * (pg_price_history_trim_keep_sql()).
 */
define('PG_PRICE_HISTORY_KEEP_DAYS', 396);

/**
 * How often the trim runs, in seconds. Rows age by the day, so a pass more
 * often than daily would find next to nothing.
 */
define('PG_PRICE_HISTORY_TRIM_EVERY', 86400);

/**
 * Seconds one tick of the general job spends on the trim; the first pass over
 * a long history goes on over several ticks.
 */
define('PG_PRICE_HISTORY_TRIM_BUDGET', 5);

/**
 * Rows removed per statement, so a product with years of offer rows goes in
 * short statements rather than one long one.
 */
define('PG_PRICE_HISTORY_TRIM_ROWS', 5000);

/**
 * The moment a row must be stamped at or after to be kept by its age alone.
 *
 * @param int $now
 * @return int
 */
function pg_price_history_trim_before($now)
{
    return (int) $now - (PG_PRICE_HISTORY_KEEP_DAYS * 86400);
}

/**
 * The file the trim keeps between ticks: the last product done by a pass
 * under way and when the last pass finished. Losing it costs one more pass.
 *
 * @return string
 */
function pg_price_history_trim_marker()
{
    return PG_FUNCTIONS_DIR . '/data/temp/price_history_trim.json';
}

/**
 * The trim's marker as it is used. Anything unreadable is a pass that never
 * ran.
 *
 * @param mixed $raw the decoded marker
 * @return array('after_id' => int, 'done_at' => int)
 */
function pg_price_history_trim_state($raw)
{
    $raw = is_array($raw) ? $raw : array();

    return array(
        'after_id' => isset($raw['after_id']) ? max(0, (int) $raw['after_id']) : 0,
        'done_at' => isset($raw['done_at']) ? max(0, (int) $raw['done_at']) : 0,
    );
}

/**
 * Whether a trim is due at a moment: one is under way, or the last one
 * finished PG_PRICE_HISTORY_TRIM_EVERY seconds ago or more.
 *
 * @param array $state pg_price_history_trim_state()
 * @param int   $now
 * @return bool
 */
function pg_price_history_trim_due_at($state, $now)
{
    return ($state['after_id'] > 0) || ($state['done_at'] <= ((int) $now - PG_PRICE_HISTORY_TRIM_EVERY));
}

/**
 * Whether the general job should run the trim on this tick.
 *
 * @return bool
 */
function pg_price_history_trim_due()
{
    if (!pg_price_history_ready()) {
        return false;
    }

    $state = pg_price_history_trim_state(@json_decode((string) @file_get_contents(pg_price_history_trim_marker()), true));

    return pg_price_history_trim_due_at($state, time());
}

/**
 * The query for the next products the trim walks: the product ids of the
 * history after the last one done, in order, read from the index the table
 * has on (product_id, channel, changed_at).
 *
 * @param int $after_id
 * @param int $rows
 * @return string
 */
function pg_price_history_trim_walk_sql($after_id, $rows)
{
    return "SELECT DISTINCT product_id
        FROM product_price_history
        WHERE product_id > '" . max(0, (int) $after_id) . "'
        ORDER BY product_id
        LIMIT " . max(1, (int) $rows);
}

/**
 * The query for the products, out of a walked chunk, that may have rows to
 * remove: two rows or more stamped before the cutoff in one channel. A
 * channel with one such row keeps it (pg_price_history_trim_keep_sql()), so
 * this one read passes over the products with nothing to remove, which on a
 * history younger than the retention period is all of them. A product with
 * two channels can be named twice.
 *
 * @param int[] $ids
 * @param int   $before pg_price_history_trim_before()
 * @return string '' when there is no product id
 */
function pg_price_history_trim_candidates_sql($ids, $before)
{
    $ids = pg_price_history_ids($ids);

    if (!$ids) {
        return '';
    }

    return "SELECT product_id
        FROM product_price_history
        WHERE
            (product_id IN (" . implode(',', $ids) . "))
            AND (changed_at < '" . (int) $before . "')
        GROUP BY product_id, channel
        HAVING COUNT(*) > 1";
}

/**
 * The query for the ids of the rows the trim leaves, in each product and
 * channel, among the rows stamped before the cutoff:
 *
 *   - the newest of them, in the order the rows are read back (changed_at,
 *     then id): the price that applied at the cutoff, where a window reaching
 *     back to it starts, and the price a product unchanged for longer than
 *     the retention period still sells at;
 *   - the newest row a writer of products.price wrote (the highest id not of
 *     source 'offer'): what pg_price_history_record() compares the stored
 *     price with. Without it the next save during an offer would write the
 *     unchanged stored price again. Mostly it is newer than the cutoff and
 *     outside the rows the trim looks at anyway.
 *
 * @param int[] $ids
 * @param int   $before pg_price_history_trim_before()
 * @return string '' when there is no product id
 */
function pg_price_history_trim_keep_sql($ids, $before)
{
    $ids = pg_price_history_ids($ids);

    if (!$ids) {
        return '';
    }

    $in = implode(',', $ids);

    return "SELECT MAX(history.id) AS id
        FROM product_price_history AS history
        INNER JOIN (
            SELECT product_id, channel, MAX(changed_at) AS changed_at
            FROM product_price_history
            WHERE
                (product_id IN (" . $in . "))
                AND (changed_at < '" . (int) $before . "')
            GROUP BY product_id, channel
        ) AS latest ON
            (latest.product_id = history.product_id)
            AND (latest.channel = history.channel)
            AND (latest.changed_at = history.changed_at)
        GROUP BY history.product_id, history.channel
        UNION
        SELECT MAX(id) AS id
        FROM product_price_history
        WHERE
            (product_id IN (" . $in . "))
            AND (source <> 'offer')
        GROUP BY product_id, channel";
}

/**
 * The statement that removes up to $limit rows of the products stamped
 * before the cutoff, leaving the rows pg_price_history_trim_keep_sql() named.
 *
 * Without a row to keep it is '': every product it is meant for has rows
 * before the cutoff and so a row to keep, and a statement without that list
 * would remove the price a long-unchanged product sells at.
 *
 * @param int[] $ids
 * @param int   $before pg_price_history_trim_before()
 * @param int[] $keep   the ids pg_price_history_trim_keep_sql() read
 * @param int   $limit
 * @return string '' when there is no product id or no row to keep
 */
function pg_price_history_trim_delete_sql($ids, $before, $keep, $limit)
{
    $ids = pg_price_history_ids($ids);
    $keep = pg_price_history_ids($keep);

    if (!$ids || !$keep) {
        return '';
    }

    return "DELETE FROM product_price_history
        WHERE
            (product_id IN (" . implode(',', $ids) . "))
            AND (changed_at < '" . (int) $before . "')
            AND (id NOT IN (" . implode(',', $keep) . "))
        LIMIT " . max(1, (int) $limit);
}

/**
 * Remove the rows older than PG_PRICE_HISTORY_KEEP_DAYS that the history no
 * longer needs. Products are walked by id for as many seconds as the tick
 * gives; a pass that runs out of time goes on from the same chunk on the next
 * tick, and a finished one waits PG_PRICE_HISTORY_TRIM_EVERY seconds.
 *
 * Rows stamped since the cutoff are never touched, nor the rows
 * pg_price_history_trim_keep_sql() names, so a writer or the offer pass
 * running meanwhile compares with the row it would have compared with
 * anyway: the newest row of any source is newer than the cutoff or the
 * newest before it, and the newest writer row is kept by its id.
 *
 * @param int $seconds
 * @return array('state' => 'done'|'more'|'skipped', 'removed' => int)
 */
function pg_price_history_trim_run($seconds)
{
    $result = array('state' => 'skipped', 'removed' => 0);

    if (!class_exists('db', false) || empty(db::$con) || !pg_price_history_ready()) {
        return $result;
    }

    $marker = pg_price_history_trim_marker();
    $state = pg_price_history_trim_state(@json_decode((string) @file_get_contents($marker), true));
    $before = pg_price_history_trim_before(time());
    $deadline = microtime(true) + max(1, (int) $seconds);
    $result['state'] = 'more';

    while (microtime(true) < $deadline) {
        $walk = @mysqli_query(db::$con, pg_price_history_trim_walk_sql($state['after_id'], PG_PRICE_HISTORY_CHUNK));

        if (!$walk) {
            pg_price_history_log_failure('reading the products for the trim');
            break;
        }

        $ids = array();

        while ($row = mysqli_fetch_row($walk)) {
            $ids[] = (int) $row[0];
        }

        if (!$ids) {
            $state = array('after_id' => 0, 'done_at' => time());
            $result['state'] = 'done';
            break;
        }

        $candidates_result = @mysqli_query(db::$con, pg_price_history_trim_candidates_sql($ids, $before));

        if (!$candidates_result) {
            pg_price_history_log_failure('reading the old rows for the trim');
            break;
        }

        $candidates = array();

        while ($row = mysqli_fetch_row($candidates_result)) {
            $candidates[] = $row[0];
        }

        $candidates = pg_price_history_ids($candidates);

        // A chunk left halfway (a failed statement, or the time is up) is
        // walked again on the next tick: the rows it keeps are the same.
        $through = true;

        if ($candidates) {
            $keep_result = @mysqli_query(db::$con, pg_price_history_trim_keep_sql($candidates, $before));

            if (!$keep_result) {
                pg_price_history_log_failure('reading the rows the trim keeps');
                break;
            }

            $keep = array();

            while ($row = mysqli_fetch_row($keep_result)) {
                $keep[] = $row[0];
            }

            $sql = pg_price_history_trim_delete_sql($candidates, $before, $keep, PG_PRICE_HISTORY_TRIM_ROWS);

            while ($sql !== '') {
                if (!@mysqli_query(db::$con, $sql)) {
                    pg_price_history_log_failure('removing old rows');
                    $through = false;
                    break;
                }

                $affected = max(0, (int) mysqli_affected_rows(db::$con));
                $result['removed'] += $affected;

                if ($affected < PG_PRICE_HISTORY_TRIM_ROWS) {
                    break;
                }

                if (microtime(true) >= $deadline) {
                    $through = false;
                    break;
                }
            }
        }

        if (!$through) {
            break;
        }

        $state['after_id'] = (int) end($ids);
    }

    @file_put_contents($marker, json_encode($state), LOCK_EX);

    return $result;
}

/* ------------------------------------------------------------------ *
 * Compare-at price (products.compare_at_price)
 * ------------------------------------------------------------------ */

/**
 * The largest compare-at price the column holds: a signed INT of minor
 * units, the same type as products.price.
 */
define('PG_COMPARE_AT_PRICE_MAX', 2147483647);

/**
 * True when products.compare_at_price is in the database (2026.11.0, 11.0.2).
 * Every reader and writer asks first: a site that took the code but not yet
 * the upgrade has no such column, and a statement naming it fails.
 *
 * @return bool
 */
function pg_compare_at_price_ready()
{
    return pg_schema_has('products', 'compare_at_price');
}

/**
 * products.compare_at_price as it is stored, from an amount already in minor
 * units: what the product screen's reader made of a typed amount
 * (pg_pb_compare_at_price_from_input()), the external API's money value, or a
 * stored value being copied.
 *
 * null means there is none. Nothing, an empty value and zero all say that: no
 * shop shows a "was" price of nothing, and an empty box or a 0 in an import
 * file is how a merchant takes one off. A whole number from 1 to
 * PG_COMPARE_AT_PRICE_MAX is kept as it is.
 *
 * false is a value that cannot be stored: negative, larger than the column,
 * or not a whole number of minor units. The caller refuses it. The session
 * is not strict, so MySQL would otherwise cut it to fit without a word.
 *
 * @param mixed $cents
 * @return int|null|false
 */
function pg_compare_at_price_value($cents)
{
    if ($cents === null) {
        return null;
    }

    if (is_string($cents)) {
        $cents = trim($cents);

        if ($cents === '') {
            return null;
        }

        if (preg_match('/^-?[0-9]{1,15}$/', $cents) !== 1) {
            return false;
        }

        $cents = (int) $cents;
    } elseif (is_float($cents)) {
        if (!is_finite($cents) || (floor($cents) != $cents) || (abs($cents) > 1e15)) {
            return false;
        }

        $cents = (int) $cents;
    } elseif (!is_int($cents)) {
        return false;
    }

    if ($cents === 0) {
        return null;
    }

    if (($cents < 0) || ($cents > PG_COMPARE_AT_PRICE_MAX)) {
        return false;
    }

    return $cents;
}

/**
 * The SQL value that writes a compare-at price: NULL for none, the quoted
 * whole number otherwise.
 *
 * It takes what pg_compare_at_price_value() accepts. A value that function
 * refuses is written as NULL, so a statement can never carry a figure the
 * column does not hold; a writer that must not clear a stored price on bad
 * input checks the value first and leaves the column out.
 *
 * @param mixed $value
 * @return string
 */
function pg_compare_at_price_sql($value)
{
    $value = pg_compare_at_price_value($value);

    return is_int($value) ? "'" . $value . "'" : 'NULL';
}

/* ------------------------------------------------------------------ *
 * Reference price ("price before the discount")
 * ------------------------------------------------------------------ */

/**
 * The reference price rules: the rule name => the days of history it reads.
 *
 *   - lowest_30d: the lowest price of the 30 days before the window's end
 *     (Turkish price label regulation, EU Omnibus rule);
 *   - lowest_10d: the same over 10 days (Turkish discount advertising from
 *     1 August 2026);
 *   - manual: the merchant's compare-at price; no history is read.
 *
 * @return array
 */
function pg_price_history_reference_rules()
{
    return array('lowest_30d' => 30, 'lowest_10d' => 10, 'manual' => 0);
}

/**
 * The rule a shop uses when none is stored: the 30-day lowest, which the
 * Turkish price label regulation and the EU Omnibus rule both ask for.
 */
define('PG_PRICE_REFERENCE_RULE_DEFAULT', 'lowest_30d');

/**
 * A stored or posted rule as one of the known rules: anything else (NULL,
 * empty, a rule a later version dropped) reads as the default.
 *
 * @param mixed $value
 * @return string
 */
function pg_price_reference_rule_from_input($value)
{
    $value = is_string($value) ? trim($value) : '';

    return array_key_exists($value, pg_price_history_reference_rules()) ? $value : PG_PRICE_REFERENCE_RULE_DEFAULT;
}

/**
 * True when config.ecommerce_reference_price_rule is in the database
 * (2026.11.0, 11.0.49).
 *
 * @return bool
 */
function pg_price_reference_rule_ready()
{
    return pg_schema_has('config', 'ecommerce_reference_price_rule');
}

/**
 * The shop's reference price rule (Settings › Ecommerce › Reference Price),
 * read once per request; the default before the upgrade has run.
 *
 * @return string a key of pg_price_history_reference_rules()
 */
function pg_price_reference_rule()
{
    static $rule = null;

    if ($rule === null) {
        $rule = pg_price_reference_rule_from_input(
            pg_price_reference_rule_ready() ? db_value("SELECT ecommerce_reference_price_rule FROM config") : null
        );
    }

    return $rule;
}

/**
 * What the bulk price change dialogs (Modify Products, the Catalog Manager's
 * Bulk Edit Products) say under the price: the change is made at once and
 * stays, so a sale for some days is better made as an offer. Under a
 * lowest-price rule the storefront puts a reference price only beside a price
 * an offer reduced (pg_price_reference_page()), so a price lowered by hand
 * stands alone; under "manual" the compare-at price may stand beside it.
 *
 * @param string $rule       pg_price_reference_rule()
 * @param string $offers_url the offers screen, or '' for a user who may not open it
 * @return string HTML
 */
function pg_bulk_price_change_hint($rule, $offers_url)
{
    $html = h(lang('Prices change at once and stay changed. For a sale of a few days, make an offer on a product group instead: it starts and ends by itself and shows the old price.'));

    if ($offers_url !== '') {
        $html .= ' <a href="' . h($offers_url) . '" target="_blank">' . h(lang('All Offers')) . '</a>';
    }

    if (pg_price_history_window_start($rule, 0) !== null) {
        $html .= '<div class="mt-3">' . h(lang('A price lowered here shows no old price beside it; only an offer does.')) . '</div>';
    }

    return $html;
}

/**
 * pg_bulk_price_change_hint() for the signed-in user: the link stands only
 * for a user the offers screen opens to (validate_ecommerce_access()).
 *
 * @return string HTML
 */
function pg_bulk_price_change_hint_html()
{
    $opens = defined('USER_ROLE') && ((USER_ROLE < 3) || (defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE));

    return pg_bulk_price_change_hint(pg_price_reference_rule(), $opens ? 'view_offers.php' : '');
}

/**
 * The moment a rule's window begins, or null for a rule that reads no
 * history (manual) or is not one.
 *
 * @param string $rule
 * @param int    $window_end unix time
 * @return int|null
 */
function pg_price_history_window_start($rule, $window_end)
{
    $rules = pg_price_history_reference_rules();

    if (!is_string($rule) || empty($rules[$rule])) {
        return null;
    }

    return (int) $window_end - $rules[$rule] * 86400;
}

/**
 * A price as whole minor units: rounded, never cut, or null when it is not a
 * number.
 *
 * @param mixed $value
 * @return int|null
 */
function pg_price_history_minor_units($value)
{
    if (is_int($value)) {
        return $value;
    }

    if (is_string($value)) {
        $value = trim($value);
    }

    if ((!is_float($value) && !is_string($value)) || !is_numeric($value)) {
        return null;
    }

    $value = round((float) $value);

    return is_finite($value) ? (int) $value : null;
}

/**
 * The query for the history rows one page of products needs for a window, in
 * one statement: the rows stamped inside it (after its start, before its end)
 * and, for each product, the rows of the newest second at or before its
 * start, which hold the price that applied when the window began. Rows of
 * every source are read: an offer price that applied is a price.
 *
 * Several rows stamped in that same second all come back;
 * pg_price_history_reference() takes the highest id of them. Rows come in
 * product order, oldest first, each with its currency: the rows written
 * before a change of the base currency hold numbers of the old one.
 *
 * @param int[]  $ids        the products of the page
 * @param string $channel
 * @param int    $start      pg_price_history_window_start()
 * @param int    $end        the window's end, not included
 * @return string '' when there is no product id, the channel is not one or the window is empty
 */
function pg_price_history_window_sql($ids, $channel, $start, $end)
{
    $channel = pg_price_history_channel($channel);
    $ids = pg_price_history_ids($ids);
    $start = (int) $start;
    $end = (int) $end;

    if (($channel === null) || !$ids || ($start >= $end)) {
        return '';
    }

    $in = implode(',', $ids);

    return "SELECT product_id, id, price, currency, changed_at, source
        FROM product_price_history
        WHERE
            (product_id IN (" . $in . "))
            AND (channel = '" . $channel . "')
            AND (changed_at > '" . $start . "')
            AND (changed_at < '" . $end . "')
        UNION ALL
        SELECT history.product_id, history.id, history.price, history.currency, history.changed_at, history.source
        FROM product_price_history AS history
        INNER JOIN (
            SELECT product_id, MAX(changed_at) AS changed_at
            FROM product_price_history
            WHERE
                (product_id IN (" . $in . "))
                AND (channel = '" . $channel . "')
                AND (changed_at <= '" . $start . "')
            GROUP BY product_id
        ) AS latest ON
            (latest.product_id = history.product_id)
            AND (latest.changed_at = history.changed_at)
        WHERE history.channel = '" . $channel . "'
        ORDER BY product_id, changed_at, id";
}

/**
 * The reference price of one product: the figure a shop may show as the price
 * before the discount, and the kind of label that goes with it.
 *
 * For a lowest_* rule it is the lowest price that applied during the window:
 * the price of the newest row at or before the window's start (highest
 * changed_at, then id) and the price of every row after the start and before
 * the end. A row stamped at the end itself is left out: the end is where the
 * price the reference stands beside began. Where the window ends is the
 * caller's choice.
 *
 * The window is covered when a row is at or before its start, or when the
 * oldest row is not the upgrade's 'initial' row: a product added later has its
 * whole life in the history, so the lowest of its rows is the lowest of the
 * window. When the oldest row is an 'initial' row younger than the window,
 * the price before it is unknown, and the current price comes back with the
 * kind 'current' rather than a lowest read from part of the window.
 *
 * With $currency given, a row in another currency (written before the base
 * currency was changed, and not of the shop's last move, whose rows arrive
 * at its rate: pg_price_history_rebased()) is no price of the window. When
 * the price at the window's start is such a row, or the oldest row left is
 * younger than the window while older rows are in another currency, the price
 * before the change is unknown as before an 'initial' row, and the current
 * price comes back with the kind 'current'. A row without a currency counts
 * as the base currency's.
 *
 * A row pg_price_history_mark_unpriced() marked is from before the product's
 * first price and is no price of the window. An 'initial' one inside the
 * window still says that the time before it is unknown.
 *
 * For manual it is the compare-at price, only when above the current price.
 *
 * @param array      $rows       the product's rows from pg_price_history_window_sql() (id, changed_at, price, currency, source), any order
 * @param int|string $current    the price the product sells at now, minor units
 * @param string     $rule       a key of pg_price_history_reference_rules()
 * @param int        $window_end unix time, not included
 * @param mixed      $compare_at products.compare_at_price, for the manual rule
 * @param string     $currency   the base currency code now; '' reads the rows of every currency
 * @return array array('price' => int|null, 'kind' => 'lowest'|'current'|'manual'|'none', 'days' => int)
 */
function pg_price_history_reference($rows, $current, $rule, $window_end, $compare_at = null, $currency = '')
{
    $none = array('price' => null, 'kind' => 'none', 'days' => 0);
    $rules = pg_price_history_reference_rules();
    $current = pg_price_history_minor_units($current);

    if (!is_string($rule) || !isset($rules[$rule]) || ($current === null)) {
        return $none;
    }

    if ($rule === 'manual') {
        $compare_at = pg_compare_at_price_value($compare_at);

        if (is_int($compare_at) && ($compare_at > $current)) {
            return array('price' => $compare_at, 'kind' => 'manual', 'days' => 0);
        }

        return $none;
    }

    $days = $rules[$rule];
    $end = (int) $window_end;
    $start = pg_price_history_window_start($rule, $end);
    $at_start = null;
    $oldest = null;
    $lowest = null;
    $other_currency = false;
    $unknown_before = false;

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['price'], $row['changed_at']) || !is_numeric($row['changed_at'])) {
            continue;
        }

        $price = pg_price_history_minor_units($row['price']);

        if ($price === null) {
            continue;
        }

        if (!empty($row['unpriced'])) {
            if (isset($row['source']) && ($row['source'] === 'initial') && ((int) $row['changed_at'] > $start) && ((int) $row['changed_at'] < $end)) {
                $unknown_before = true;
            }

            continue;
        }

        $row = array(
            'time' => (int) $row['changed_at'],
            'id' => isset($row['id']) ? (int) $row['id'] : 0,
            'price' => $price,
            'source' => isset($row['source']) ? (string) $row['source'] : '',
            'foreign' => pg_price_history_row_other_currency($row, $currency),
        );

        if ($row['time'] >= $end) {
            continue;
        }

        if ($row['foreign']) {
            $other_currency = true;
        } elseif (($oldest === null) || pg_price_history_row_before($row, $oldest)) {
            $oldest = $row;
        }

        // The price at the start is the newest row before it, whatever its
        // currency: one in another currency says the price then is unknown.
        if ($row['time'] <= $start) {
            if (($at_start === null) || pg_price_history_row_before($at_start, $row)) {
                $at_start = $row;
            }
        } elseif (!$row['foreign'] && (($lowest === null) || ($price < $lowest))) {
            $lowest = $price;
        }
    }

    if (($at_start !== null) && $at_start['foreign']) {
        $at_start = null;
    }

    if (($at_start === null) && (($oldest === null) || ($oldest['source'] === 'initial') || $other_currency || $unknown_before)) {
        return array('price' => $current, 'kind' => 'current', 'days' => $days);
    }

    if (($at_start !== null) && (($lowest === null) || ($at_start['price'] < $lowest))) {
        $lowest = $at_start['price'];
    }

    return array('price' => $lowest, 'kind' => 'lowest', 'days' => $days);
}

/**
 * True when a history row is in another currency than $currency: the base
 * currency was changed after it was written. A row without a currency, or no
 * currency to compare with, is not.
 *
 * @param array  $row      a history row with an optional 'currency'
 * @param string $currency the base currency code now, '' for none
 * @return bool
 */
function pg_price_history_row_other_currency($row, $currency)
{
    $currency = pg_price_history_currency_code($currency);

    if (($currency === '') || !is_array($row) || !isset($row['currency'])) {
        return false;
    }

    $code = pg_price_history_currency_code($row['currency']);

    return ($code !== '') && ($code !== $currency);
}

/**
 * True when row $a comes before row $b in the order the history is read
 * (changed_at, then id).
 *
 * @param array $a array('time' => int, 'id' => int)
 * @param array $b
 * @return bool
 */
function pg_price_history_row_before($a, $b)
{
    return ($a['time'] < $b['time']) || (($a['time'] === $b['time']) && ($a['id'] < $b['id']));
}

/**
 * Where the window of a lowest_* rule ends for a product, from its history
 * rows up to now: where the current reduced price began while one runs,
 * else now.
 *
 * The Turkish price label regulation and EU Omnibus art. 6a both name the
 * lowest price of the period before the reduction. A window ending now holds
 * the reduced price itself, so the advertised price would be its own
 * reference. The current price runs from the newest row at or before now
 * (changed_at, then id); it is a reduction when the row before it holds a
 * higher price, and then the window ends at that newest row's changed_at.
 *
 * A price shown that is not the newest row's began after it: offer rows are
 * written up to an hour late, so an offer made deeper, or a new one straight
 * after another, is not in the history yet. Its window ends now. Ending at
 * the earlier reduction's start would leave that reduction's price out and
 * show a reference above what visitors paid in the period.
 *
 * A row in another currency than $currency (pg_price_history_row_other_currency())
 * is left out: its number is no price to compare with.
 *
 * @param array    $rows     the product's history rows (id, changed_at, price, currency), any order
 * @param int      $now      unix time
 * @param int|null $current  the price shown now (minor units); null to read the rows alone
 * @param string   $currency the base currency code now; '' reads the rows of every currency
 * @return int unix time
 */
function pg_price_history_reference_window_end($rows, $now, $current = null, $currency = '')
{
    $now = (int) $now;
    $newest = null;
    $before = null;

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['price'], $row['changed_at']) || !is_numeric($row['changed_at'])) {
            continue;
        }

        $price = pg_price_history_minor_units($row['price']);

        if (($price === null) || ((int) $row['changed_at'] > $now) || pg_price_history_row_other_currency($row, $currency)) {
            continue;
        }

        $row = array(
            'time' => (int) $row['changed_at'],
            'id' => isset($row['id']) ? (int) $row['id'] : 0,
            'price' => $price,
        );

        if (($newest === null) || pg_price_history_row_before($newest, $row)) {
            $before = $newest;
            $newest = $row;
        } elseif (($before === null) || pg_price_history_row_before($before, $row)) {
            $before = $row;
        }
    }

    $current = ($current === null) ? null : pg_price_history_minor_units($current);

    if (($current !== null) && ($newest !== null) && ($newest['price'] !== $current)) {
        return $now;
    }

    if (($newest !== null) && ($before !== null) && ($newest['price'] < $before['price'])) {
        return $newest['time'];
    }

    return $now;
}

/**
 * The query for the oldest moment, among one page of products, at which the
 * current price began: the earliest of each product's newest changed_at at
 * or before now. A window that may end there starts the rule's days before
 * it, so the one window query of the page reads from that point.
 *
 * @param int[]  $ids
 * @param string $channel
 * @param int    $now
 * @return string '' when there is no product id or the channel is not one
 */
function pg_price_history_page_since_sql($ids, $channel, $now)
{
    $channel = pg_price_history_channel($channel);
    $ids = pg_price_history_ids($ids);

    if (($channel === null) || !$ids) {
        return '';
    }

    return "SELECT MIN(latest.changed_at)
        FROM (
            SELECT MAX(changed_at) AS changed_at
            FROM product_price_history
            WHERE
                (product_id IN (" . implode(',', $ids) . "))
                AND (channel = '" . $channel . "')
                AND (changed_at <= '" . (int) $now . "')
            GROUP BY product_id
        ) AS latest";
}

/**
 * The reference price of each product of one page, for the shop's rule:
 * product id => pg_price_history_reference() result, only for products with
 * something to show.
 *
 * Under a lowest_* rule only a product shown at a reduced price gets one:
 * the rules ask for the price before the discount where a discount is
 * advertised, and a reference beside a regular price says nothing. Under
 * manual a product gets its compare-at price when above the price shown.
 *
 * Two statements per page, never one per product: the moment the oldest
 * current price began, then the window rows of every product, which are
 * grouped by product here. A third asks, for the products whose first row
 * read is 0, whether they had a price before it.
 *
 * For a visitor in a market an item's 'list' (products.price) tells what the
 * page shows there. A product with a fixed price there has its history on the
 * market's own channel, in the market's currency; a compare-at price is a
 * base figure and is left out beside it. The others keep the base figures
 * (pg_market_reference_for()).
 *
 * @param array    $items product id => array('price' => minor units shown, 'reduced' => bool, 'list' => minor units before the offer)
 * @param int|null $now   unix time; null for the request's time
 * @return array
 */
function pg_price_reference_page($items, $now = null)
{
    if (!is_array($items) || !$items) {
        return array();
    }

    if (!pg_market_pricing()) {
        return pg_price_reference_as_charged(pg_price_reference_page_base($items, $now), $items);
    }

    $market = array();
    $fixed = array();

    pg_market_prices_read(array_keys($items));

    foreach ($items as $id => $item) {
        if (isset($item['list'])) {
            $market[$id] = pg_product_price_shown($id, $item['list']);
            $items[$id]['reduced'] = $market[$id]['price'] < $market[$id]['list'];

            if (pg_market_fixed_price(VISITOR_MARKET_ID, $id) !== null) {
                $fixed[$id] = array('price' => $market[$id]['price']) + $items[$id];
                unset($items[$id]);
            }
        }
    }

    $out = array();

    foreach (pg_price_reference_page_base($items, $now) as $id => $reference) {
        if (isset($market[$id])) {
            $reference = pg_market_reference_for($reference, $market[$id]['price']);
        }

        $out[$id] = $reference;
    }

    if ($fixed && (pg_price_reference_rule() !== 'manual')) {
        $state = pg_market_visitor_state();
        $currency = ($state['code'] !== '') ? $state['code'] : pg_price_history_currency();

        foreach (pg_price_reference_lowest($fixed, pg_price_reference_rule(), $now, 'market:' . (int) VISITOR_MARKET_ID, $currency) as $id => $reference) {
            $out[$id] = $reference + array('market' => true);
        }
    }

    return $out;
}

/**
 * Reference prices in the base currency as the shop charges its prices
 * (pg_market_own_minor()): whole units in a currency without decimals. A
 * compare-at price that is then no higher than the price shown is left out;
 * a lowest price is told whether it is higher or not.
 *
 * @param array $references product id => pg_price_history_reference()
 * @param array $items      product id => array('price' => the price shown)
 * @return array
 */
function pg_price_reference_as_charged($references, $items)
{
    foreach ($references as $id => $reference) {
        $references[$id]['price'] = pg_market_own_minor($reference['price']);

        if (($reference['kind'] === 'manual') && ($references[$id]['price'] <= pg_market_own_minor($items[$id]['price']))) {
            unset($references[$id]);
        }
    }

    return $references;
}

/**
 * pg_price_reference_page() in the base currency.
 *
 * @param array    $items
 * @param int|null $now
 * @return array
 */
function pg_price_reference_page_base($items, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;
    $rule = pg_price_reference_rule();
    $out = array();

    if (!is_array($items) || !$items) {
        return $out;
    }

    if ($rule === 'manual') {
        if (!pg_compare_at_price_ready()) {
            return $out;
        }

        $ids = pg_price_history_ids(array_keys($items));

        if (!$ids) {
            return $out;
        }

        $rows = db_items("SELECT id, compare_at_price FROM products WHERE id IN (" . implode(',', $ids) . ") AND compare_at_price IS NOT NULL");

        foreach ((array) $rows as $row) {
            $id = (int) $row['id'];
            $reference = pg_price_history_reference(array(), $items[$id]['price'], $rule, $now, $row['compare_at_price']);

            if ($reference['kind'] !== 'none') {
                $out[$id] = $reference;
            }
        }

        return $out;
    }

    return pg_price_reference_lowest($items, $rule, $now, PG_PRICE_HISTORY_WEB, pg_price_history_currency());
}

/**
 * The reference prices of a page under a lowest_* rule, from one channel's
 * rows: product id => pg_price_history_reference(), only for the products
 * shown at a reduced price.
 *
 * @param array    $items    product id => array('price' => the price shown, in $currency, 'reduced' => bool)
 * @param string   $rule
 * @param int|null $now
 * @param string   $channel  'web' or 'market:<market id>'
 * @param string   $currency the currency the channel's prices are in now
 * @return array
 */
function pg_price_reference_lowest($items, $rule, $now, $channel, $currency)
{
    $now = ($now === null) ? time() : (int) $now;
    $out = array();
    $reduced = array();

    foreach ($items as $id => $item) {
        if (!empty($item['reduced'])) {
            $reduced[] = $id;
        }
    }

    $reduced = pg_price_history_ids($reduced);

    if (!$reduced || !pg_price_history_ready()) {
        return $out;
    }

    $days = pg_price_history_reference_rules();
    $since = db_value(pg_price_history_page_since_sql($reduced, $channel, $now));
    $start = min(is_numeric($since) ? (int) $since : $now, $now) - $days[$rule] * 86400;
    $by_product = array();
    // The shop's move to another base currency carried products.price over; a
    // market's prices stayed in its own.
    $move = ($channel === PG_PRICE_HISTORY_WEB) ? pg_price_history_move() : null;

    foreach ((array) db_items(pg_price_history_window_sql($reduced, $channel, $start, $now + 1)) as $row) {
        $by_product[(int) $row['product_id']][] = pg_price_history_rebased($row, $move, $currency);
    }

    $priced_before = array();
    $zero_first = pg_price_history_zero_first($by_product);

    if ($zero_first) {
        foreach ((array) db_items(pg_price_history_priced_before_sql($zero_first, $channel, $start)) as $row) {
            $priced_before[(int) $row['product_id']] = true;
        }
    }

    foreach ($reduced as $id) {
        $rows = isset($by_product[$id]) ? $by_product[$id] : array();

        if ($channel !== PG_PRICE_HISTORY_WEB) {
            $rows = pg_price_history_since_initial($rows);
        }

        $rows = pg_price_history_mark_unpriced($rows, isset($priced_before[$id]));
        $end = pg_price_history_reference_window_end($rows, $now, $items[$id]['price'], $currency);
        $reference = pg_price_history_reference($rows, $items[$id]['price'], $rule, $end, null, $currency);

        if ($reference['kind'] !== 'none') {
            $out[$id] = $reference;
        }
    }

    return $out;
}

/**
 * The products whose first row read is a price of 0: only for these it
 * matters whether a price above 0 lies before the rows read. Pure.
 *
 * @param array $by_product product id => rows (id, changed_at, price), any order
 * @return int[]
 */
function pg_price_history_zero_first(array $by_product)
{
    $ids = array();

    foreach ($by_product as $id => $rows) {
        $first = null;

        foreach ($rows as $row) {
            $at = array('time' => (int) $row['changed_at'], 'id' => (int) $row['id'], 'price' => pg_price_history_minor_units($row['price']));

            if (($first === null) || pg_price_history_row_before($at, $first)) {
                $first = $at;
            }
        }

        if (($first !== null) && ($first['price'] === 0)) {
            $ids[] = (int) $id;
        }
    }

    return $ids;
}

/**
 * The query for the products that had a price above 0 at or before a moment.
 *
 * @param int[]  $ids
 * @param string $channel
 * @param int    $before unix time, included
 * @return string '' when there is no product id or the channel is not one
 */
function pg_price_history_priced_before_sql($ids, $channel, $before)
{
    $channel = pg_price_history_channel($channel);
    $ids = pg_price_history_ids($ids);

    if (($channel === null) || !$ids) {
        return '';
    }

    return "SELECT DISTINCT product_id
        FROM product_price_history
        WHERE
            (product_id IN (" . implode(',', $ids) . "))
            AND (channel = '" . $channel . "')
            AND (changed_at <= '" . (int) $before . "')
            AND (price > 0)";
}

/**
 * A product's rows with 'unpriced' => true on those of price 0 from before
 * its first price above 0. A product may be saved before it has a price (a
 * bundle priced by its parts always is), and it was never offered at that 0.
 * A 0 after a real price is a price like any other. Pure.
 *
 * @param array $rows          id, changed_at, price, any order
 * @param bool  $priced_before a price above 0 lies before these rows
 * @return array
 */
function pg_price_history_mark_unpriced(array $rows, $priced_before)
{
    if ($priced_before) {
        return $rows;
    }

    $first = null;

    foreach ($rows as $row) {
        $at = array('time' => (int) $row['changed_at'], 'id' => (int) $row['id']);

        if ((pg_price_history_minor_units($row['price']) > 0) && (($first === null) || pg_price_history_row_before($at, $first))) {
            $first = $at;
        }
    }

    foreach ($rows as $key => $row) {
        $at = array('time' => (int) $row['changed_at'], 'id' => (int) $row['id']);

        if ((pg_price_history_minor_units($row['price']) === 0) && (($first === null) || pg_price_history_row_before($at, $first))) {
            $rows[$key]['unpriced'] = true;
        }
    }

    return $rows;
}

/**
 * A product's rows on a market's channel from the newest 'initial' one on. A
 * fixed price taken off leaves no row, and one set again begins with an
 * 'initial' row: the product sold at its converted price in between, so the
 * rows before it say nothing about a window that reaches over the gap. Pure.
 *
 * @param array $rows id, changed_at, source, any order
 * @return array
 */
function pg_price_history_since_initial(array $rows)
{
    $from = null;

    foreach ($rows as $row) {
        $at = array('time' => (int) $row['changed_at'], 'id' => (int) $row['id']);

        if (($row['source'] === 'initial') && (($from === null) || pg_price_history_row_before($from, $at))) {
            $from = $at;
        }
    }

    return ($from === null) ? $rows : array_values(array_filter($rows, function ($row) use ($from) {
        return !pg_price_history_row_before(array('time' => (int) $row['changed_at'], 'id' => (int) $row['id']), $from);
    }));
}

/**
 * The words shown before a reference price, by its kind.
 *
 * @param array|null $reference a pg_price_history_reference() result
 * @return string '' when there is nothing to show
 */
function pg_price_reference_label($reference)
{
    if (!is_array($reference) || !isset($reference['kind']) || !isset($reference['price'])) {
        return '';
    }

    switch ($reference['kind']) {
        case 'lowest':
            return lang(array('string' => 'Lowest price of the last {var:1} days', 'vars' => array((int) $reference['days'])));
        case 'current':
            return lang('Current price');
        case 'manual':
            return lang('Regular price');
    }

    return '';
}

/**
 * The catalog widget tokens of a reference price: __reference_price (the
 * amount with the visitor's currency) and __reference_label, both empty when
 * there is nothing to show, so a bound element collapses. Both are text,
 * escaped with the card's other values: the symbol stored as an entity
 * (&#8378;) is its character.
 *
 * @param array|null $reference a pg_price_history_reference() result
 * @param string     $symbol    the currency symbol the card prints
 * @return array
 */
function pg_price_reference_tokens($reference, $symbol)
{
    $label = pg_price_reference_label($reference);

    if ($label === '') {
        return array('__reference_price' => '', '__reference_label' => '');
    }

    return array(
        '__reference_price' => empty($reference['market']) ? pg_visitor_money_text($reference['price'] / 100, $symbol) : pg_shown_money_text($reference['price'], $symbol),
        '__reference_label' => $label,
    );
}

/**
 * The reference price line the legacy catalog page prints under a product's
 * price, or '' when there is nothing to show.
 *
 * @param array|null $reference a pg_price_history_reference() result
 * @return string HTML
 */
function pg_price_reference_html($reference)
{
    $label = pg_price_reference_label($reference);

    if ($label === '') {
        return '';
    }

    return '<div class="reference_price"><span class="reference_price_label">' . h($label) . ':</span> '
        . '<span class="reference_price_amount">' . pg_price_reference_amount($reference, 'html') . '</span></div>';
}

/**
 * The amount of a reference price with the visitor's currency, '' when there
 * is nothing to show.
 *
 * @param array|null $reference a pg_price_reference_page() entry
 * @param string     $format    html, or plain_text with the symbol as it is stored
 * @return string
 */
function pg_price_reference_amount($reference, $format = 'plain_text')
{
    if (pg_price_reference_label($reference) === '') {
        return '';
    }

    $entity = ($format === 'html');

    return empty($reference['market'])
        ? prepare_price_for_output($reference['price'], false, '', $format, true, $entity)
        : pg_shown_price_output($reference['price'], false, '', $format, true, $entity);
}

/**
 * The reference prices of the products in a legacy catalog item list
 * (get_catalog.php): product id => pg_price_history_reference() result. Product
 * groups and donations have none.
 *
 * @param array $items                     catalog items (type, id, price, selection_type)
 * @param array $discounted_product_prices get_discounted_product_prices()
 * @return array
 */
function pg_price_reference_catalog_items($items, $discounted_product_prices)
{
    return pg_price_reference_page(pg_price_reference_page_items($items, $discounted_product_prices));
}

/**
 * The pg_price_reference_page() items of a list of product rows: id =>
 * array('price' => minor units shown, 'reduced' => bool, 'list' => minor units).
 * A row of another
 * type (a product group) and a donation are left out; a row with no type
 * is a product (an order form's products).
 *
 * @param array $items                     rows with id, price (minor units), optional type and selection_type
 * @param array $discounted_product_prices get_discounted_product_prices()
 * @return array
 */
function pg_price_reference_page_items($items, $discounted_product_prices)
{
    $page = array();

    foreach ((array) $items as $item) {
        if (!is_array($item) || !isset($item['id'], $item['price'])
            || (isset($item['type']) && ($item['type'] !== 'product'))
            || (isset($item['selection_type']) && ($item['selection_type'] === 'donation'))) {
            continue;
        }

        $id = (int) $item['id'];
        $price = (int) round((float) $item['price']);
        $shown = isset($discounted_product_prices[$id]) ? (int) round((float) $discounted_product_prices[$id]) : $price;
        $page[$id] = array('price' => $shown, 'reduced' => $shown < $price, 'list' => $price);
    }

    return $page;
}
