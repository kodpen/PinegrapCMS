<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What Import Products adds to an import that can be cut off and goes on
 * (list_import_run.php). A row writes the product, its stock, prices, form
 * values, history and audit line in one transaction, and with them its mark:
 * a config_text row that names the line and holds what the row adds to the
 * result. So the row a run was cut off in is there whole, mark included, or
 * not at all, and is done over only when it is not. The orders that wait for
 * goods get them after the commit, which may be asked twice: a line that got
 * its units waits for them no more.
 *
 * Bundles and the marketplace queue are owed to the rows until the end of the
 * file; an import that is given up, begun again or swept pays them too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run.php');

/**
 * The file's rows that hold anything, by their number among the rows read
 * (the headings are 1). A row that holds something only in columns the import
 * does not read is among them: it is named for having no product ID.
 *
 * @param resource $handle    past its headings
 * @param string   $separator
 * @return Generator number => cells
 */
function pg_product_run_rows($handle, $separator)
{
    $number = 1;

    while ($row = pg_products_import_read_row($handle, $separator)) {
        $number++;

        if (pg_products_import_row_has_text(pg_products_import_blank_cells(pg_products_import_unguard_row($row)))) {
            yield $number => $row;
        }
    }

    fclose($handle);
}

/**
 * What the figures of a file depend on beside the way numbers are written:
 * the shop's currency and the currency of each market the file prices.
 *
 * @param array $market_ids
 * @param array $markets    pg_market_list()
 * @return array
 */
function pg_product_run_money(array $market_ids, array $markets)
{
    $currencies = array();

    foreach ($market_ids as $id) {
        if (isset($markets[$id])) {
            $currencies['m' . (int) $id] = (string) $markets[$id]['currency_code'];
        }
    }

    ksort($currencies);

    return array('shop' => pg_shop_currency_code(), 'markets' => $currencies);
}

/**
 * Why an import cannot go on: its amounts are of another currency now. A
 * market that was deleted refuses nothing, its column is left out
 * (pg_product_run_columns()). Pure.
 *
 * @param array $before pg_product_run_money() as the import began
 * @param array $now
 * @return string plain text, '' when it can
 */
function pg_product_run_money_refusal(array $before, array $now)
{
    if (($before['shop'] === $now['shop']) && (array_intersect_key($before['markets'], $now['markets']) === $now['markets'])) {
        return '';
    }

    return lang('The currency of the shop or of a market in the file was changed after this import began, so the rest of its prices would be read as other amounts. Change it back to continue, or give the import up.');
}

/**
 * The cells of a row that hold more characters than their column keeps, each
 * as "heading (length)", so that the row is left out and named: the
 * non-strict session cuts a title, a barcode or a custom field without a word.
 * Columns read by a reader of their own are not asked about. Pure.
 *
 * @param array $row
 * @param array $column_names position => products column
 * @param array $columns      the headings
 * @param array $lengths      products column => characters (pg_import_column_lengths())
 * @return string[]
 */
function pg_product_run_long_cells(array $row, array $column_names, array $columns, array $lengths)
{
    $long = array();
    $own_reader = array('name', 'short_description', 'image_name', 'address_name', 'hs_code', 'origin_country', 'withdrawal_exempt', 'content_unit');

    foreach ($column_names as $position => $column) {
        if (!isset($lengths[$column], $row[$position]) || in_array($column, $own_reader, true)) {
            continue;
        }

        if (mb_strlen((string) $row[$position], 'UTF-8') > $lengths[$column]) {
            $long[] = trim((string) ($columns[$position] ?? $column)) . ' (' . $lengths[$column] . ')';
        }
    }

    return $long;
}

/**
 * The columns of an import that goes on, as it began: a location or market
 * renamed since keeps its column, and one deleted since has its column left
 * out and named in the result. Pure.
 *
 * @param array $layout    what import_products.php read in the headings
 * @param array $columns   the headings
 * @param array $locations ids there now
 * @param array $markets   ids there now
 * @return array $layout
 */
function pg_product_run_columns(array $layout, array $columns, array $locations, array $markets)
{
    foreach (array('stock_positions' => $locations, 'bin_positions' => array_merge(array(0), $locations), 'market_price_positions' => $markets) as $name => $ids) {
        foreach ($layout[$name] as $position => $id) {
            if (!in_array((int) $id, array_map('intval', $ids), true)) {
                unset($layout[$name][$position]);
                $layout['unknown_headings'][] = (string) $columns[$position];
            }
        }
    }

    return $layout;
}

/**
 * The name of a run's mark in config_text.
 *
 * @param string $token
 * @return string
 */
function pg_product_run_mark_name($token)
{
    return 'list_run_' . $token;
}

/**
 * Puts a change of the log into the lists and counts of the result. Pure.
 *
 * @param array $kept   name => list or count
 * @param array $change see pg_product_run_gained()
 * @return void
 */
function pg_product_run_put(array &$kept, array $change)
{
    if ($change[1] === 'counts') {
        $kept[$change[2]] = $change[3];
    } else {
        $kept[$change[1]][$change[2]] = $change[3];
    }
}

/**
 * Begins the result's lists, or fills them with what the rows done before the
 * cut added, and ends the row the run was cut off in when it was written.
 *
 * @param array $run   as pg_list_run_begin() left it
 * @param array $kept  name => reference to a list or count of the result
 * @return void
 */
function pg_product_run_begin(array &$run, array &$kept)
{
    $run['row'] = array();
    $run['known'] = array();

    foreach (array_keys($kept) as $name) {
        $before = $run['totals'][$name] ?? $run['totals']['counts'][$name] ?? null;

        if ($before !== null) {
            $kept[$name] = $before;
        }

        unset($run['totals'][$name]);
    }

    $mark = pg_product_run_mark($run);

    if ($mark) {
        foreach ($mark['row'] as $change) {
            pg_product_run_put($kept, $change);
        }

        fgets($run['rows']);
        pg_product_run_give($mark['give']);
        $run['row'] = $mark['row'];
        pg_list_run_row_done($run);
    }

    foreach ($kept as $name => $value) {
        $run['known'][$name] = is_array($value) ? count($value) : $value;
    }
}

/**
 * The mark of the row the run was cut off in, when that row was written.
 *
 * @param array $run
 * @return array|null 'row' the changes of the result, 'give'
 */
function pg_product_run_mark(array $run)
{
    if (!$run['open'] || ($run['token'] === '') || !pg_schema_has('config_text')) {
        return null;
    }

    $mark = json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(pg_product_run_mark_name($run['token'])) . "'"), true);

    return (is_array($mark) && isset($mark['row']) && ($mark['run'] === $run['head']['run']) && ($mark['line'] === $run['open'])) ? $mark : null;
}

/**
 * What the result gained since the last time, as changes of the log
 * (pg_list_run_apply()).
 *
 * @param array $run
 * @param array $kept
 * @return void they are added to $run['row']
 */
function pg_product_run_gained(array &$run, array $kept)
{
    foreach ($kept as $name => $value) {
        $size = is_array($value) ? count($value) : $value;

        if ($size === $run['known'][$name]) {
            continue;
        }

        // A list only grows, at its end.
        foreach (is_array($value) ? array_slice($value, $run['known'][$name], null, true) : array() as $key => $item) {
            $run['row'][] = array('=', $name, $key, $item);
        }

        if (!is_array($value)) {
            $run['row'][] = array('=', 'counts', $name, $value);
        }

        $run['known'][$name] = $size;
    }
}

/**
 * Ends the row at hand and gives the next one (pg_list_run_next()).
 *
 * @param array $run
 * @param array $kept
 * @return array|null 'line' and 'cells'
 */
function pg_product_run_next(array &$run, array $kept)
{
    pg_product_run_gained($run, $kept);

    return pg_list_run_next($run);
}

/**
 * Begins the transaction of a row that writes. The rows it will change are
 * locked in the order a sale locks them, so that a customer's order and the
 * import wait for each other instead of one of them failing.
 *
 * @param array $run
 * @param int   $product_id 0 for a new product
 * @return void
 */
function pg_product_run_write(array &$run, $product_id = 0)
{
    db("START TRANSACTION");

    if ((int) $product_id > 0) {
        if (pg_stock_has_locations()) {
            pg_stock_closed_hold();
            db_values("SELECT location_id FROM product_stock WHERE product_id = '" . (int) $product_id . "' FOR UPDATE");
        }

        db_value("SELECT id FROM products WHERE id = '" . (int) $product_id . "' FOR UPDATE");
    }

    $run['marked'] = ($run['token'] !== '') && pg_schema_has('config_text');

    if ($run['marked']) {
        // Without its end: what a transaction the database gave up would
        // lose, which the commit looks for.
        $run['mark'] = pg_list_run_line(array('run' => $run['head']['run'], 'began' => $run['open']));
        pg_config_text_save(pg_product_run_mark_name($run['token']), $run['mark']);
    }
}

/**
 * Commits the row with its mark, then gives the orders that wait their units
 * of the goods that came in.
 *
 * @param array    $run
 * @param array    $kept
 * @param int      $product_id
 * @param int|null $before the stock before the row, null when none came in
 *                         or the product was not tracked
 * @param bool     $changed whether the row changed the product
 * @param bool     $raised  whether one of its locations got units
 *                          (pg_stock_import_write())
 * @return void
 */
function pg_product_run_commit(array &$run, array $kept, $product_id, $before = null, $changed = true, $raised = false)
{
    // The history of the row's prices is part of the row. One that changed
    // nothing owes none and is looked at with the others, many at a time.
    if ($changed) {
        pg_price_history_flush();
    }

    pg_product_run_gained($run, $kept);
    $give = ($before === null) ? null : array((int) $product_id, (int) $before, $raised ? 1 : 0);

    if ($run['marked']) {
        $name = pg_product_run_mark_name($run['token']);

        // The transaction the row began in is gone with its mark.
        if ((string) db_value("SELECT value FROM config_text WHERE name = '" . e($name) . "'") !== $run['mark']) {
            db("ROLLBACK");
            pg_list_run_stop($run, lang('The database did not take a row of the file, so the import stopped at that row. Continue it from the import screen.'));
        }

        pg_config_text_save($name, pg_list_run_line(array('run' => $run['head']['run'], 'line' => $run['open'], 'row' => $run['row'], 'give' => $give)));
    }

    db("COMMIT");
    pg_product_run_give($give);
}

/**
 * @param array|null $give product id, its stock before the goods came in, and
 *                         1 when one of its locations got units
 * @return void
 */
function pg_product_run_give($give)
{
    if ($give) {
        if (!function_exists('pg_stock_give_waiting')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
        }

        pg_stock_give_waiting($give[0], $give[1], !empty($give[2]));
    }
}

/**
 * What the rows are owed once no more of them comes: the bundles recomputed
 * and the changed products queued for the marketplaces. Asked again it
 * changes nothing: a product that waits in the queue is not queued twice.
 *
 * @param array $marketplace_product_ids
 * @param bool  $again the import was cut off, maybe in here: a bundle that had
 *                     its new price or stock by then is no longer an old one,
 *                     so its history and its place in the queue are looked
 *                     after apart
 * @return void
 */
function pg_product_run_pay(array $marketplace_product_ids, $again = false)
{
    pg_price_history_flush();
    pg_bundle_refresh_all();

    if ($again && pg_bundles_ready()) {
        $bundle_ids = array_map('intval', db_values("SELECT id FROM products WHERE bundle = '1'"));

        // Writes a price that is not the newest one of its history.
        pg_price_history_record($bundle_ids, 'panel');

        if ($bundle_ids && $marketplace_product_ids) {
            $marketplace_product_ids = array_merge($marketplace_product_ids, db_values(
                "SELECT DISTINCT bundle_id FROM product_bundle_items
                WHERE product_id IN (" . implode(',', array_map('intval', $marketplace_product_ids)) . ")"));
        }
    }

    pg_marketplace_products_changed($marketplace_product_ids);
}

/**
 * Ends an import that does not go on (pg_list_run_leave()): the row it was
 * cut off in, when that was written, and what its rows are owed.
 *
 * @param array $run 'token'
 * @return void
 */
function pg_product_run_leave(array $run)
{
    $read = pg_list_run_read(pg_list_run_path($run['token'], 'log'));
    // The head on the disk: the one at hand may be of the file sent again.
    $mark = pg_product_run_mark(array('open' => $read['open'], 'token' => $run['token'], 'head' => pg_list_run_head($run['token'])));

    foreach ($mark ? $mark['row'] : array() as $change) {
        pg_list_run_apply($read['totals'], $change);
    }

    if ($mark) {
        pg_product_run_give($mark['give']);
    }

    if (!empty($read['totals']['product_rows'])) {
        pg_product_run_pay($read['totals']['marketplace_product_ids'] ?? array(), true);
    }
}

/**
 * Removes a run's mark, with its files (pg_list_run_delete()).
 *
 * @param string $token
 * @return void
 */
function pg_product_run_forget($token)
{
    pg_config_text_save(pg_product_run_mark_name($token), '');
}
