<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day of a running pre-order is moved: the order lines that wait for the
 * product take the new day (order_items.preorder_date), so a line carries the
 * day the seller promised last, also once its goods are in or the pre-order
 * was taken off. Every writer of an existing product's pre-order day writes
 * the product through pg_preorder_day_save().
 *
 * Loaded by its caller.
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
 * Whether a save moves the day of a pre-order that runs: its day is ahead and
 * it gets another one. Turned on, or taken off, nothing is moved: the lines
 * of an earlier pre-order keep their day. Pure.
 *
 * @param array|false $stored preorder, preorder_date of the product now
 * @param array|null  $change pg_preorder_from_post()'s columns, null or
 *                            without preorder_date when the save leaves them
 * @param string      $today  YYYY-MM-DD in the site's time zone
 * @return bool
 */
function pg_preorder_day_moves($stored, $change, $today)
{
    $was = is_array($stored) ? (string) ($stored['preorder_date'] ?? '') : '';
    $day = is_array($change) ? (string) ($change['preorder_date'] ?? '') : '';

    return ($day !== '') && !empty($change['preorder']) && !empty($stored['preorder']) && ($was > (string) $today) && ($day !== $was);
}

/**
 * The lines that wait for a product at this moment, alone or in a set, of
 * orders no older than the readers of advance orders look back. A line of an
 * earlier pre-order, whose goods were never recorded as sent, has another day
 * than the one that runs. A set's line has the day of its latest part, so it
 * need only be ahead.
 *
 * @param int    $product_id
 * @param string $day   Y-m-d, the product's day before the save
 * @param string $today YYYY-MM-DD in the site's time zone
 * @return string
 */
function pg_preorder_day_lines_sql($product_id, $day, $today)
{
    $product_id = (int) $product_id;
    $sets = pg_schema_has('order_item_components');
    $ahead = "order_items.preorder_date > '" . e($today) . "'";
    $lines = function ($from, $own) use ($today) {
        return "SELECT order_items.id
            FROM " . $from . "
            INNER JOIN orders ON orders.id = order_items.order_id
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE " . $own . "
                AND (order_items.shipped_quantity < order_items.quantity)
                AND (orders.order_date >= '" . (time() - (PG_PREORDER_ORDER_DAYS * 86400)) . "')" . pg_preorder_line_closed_sql() . "
                AND " . pg_preorder_line_waits_sql($today);
    };

    return $lines("order_items", "(order_items.product_id = '" . $product_id . "') AND ((order_items.preorder_date = '" . e($day) . "')"
            . (pg_schema_has('products', 'bundle') ? " OR ((products.bundle = 1) AND (" . $ahead . "))" : '') . ")")
        . ($sets ? "
            UNION " . $lines("order_item_components AS held
            INNER JOIN order_items ON order_items.id = held.order_item_id", "(held.product_id = '" . $product_id . "') AND (" . $ahead . ")") : '');
}

/**
 * Writes a product through $save and, when that moves its pre-order's day,
 * the day of the lines that wait for it: both or neither. A set's line takes
 * the latest day of its parts still on pre-order (pg_preorder_line_day_sql()).
 *
 * @param int        $product_id
 * @param array|null $change as pg_preorder_day_moves()
 * @param callable   $save   writes the products row; begins no transaction
 * @return int|false the lines that took another day, false when they could
 *                   not be written and nothing was
 */
function pg_preorder_day_save($product_id, $change, $save)
{
    $product_id = (int) $product_id;
    $today = pg_preorder_today();
    $moves = function ($lock) use ($product_id, $change, $today) {
        $stored = db_item("SELECT preorder, preorder_date FROM products WHERE id = '" . $product_id . "'" . $lock);

        return pg_preorder_day_moves($stored, $change, $today) ? (string) $stored['preorder_date'] : '';
    };

    if (empty($change['preorder_date']) || !pg_preorder_address_ready() || ($moves('') === '')) {
        $save();

        return 0;
    }

    $written = 0;
    $failed = false;
    db("START TRANSACTION");

    try {
        // Goods that come in wait for this lock, or were given before it.
        $was = $moves(' FOR UPDATE');
        $ids = ($was === '') ? array() : (array) db_values(pg_preorder_day_lines_sql($product_id, $was, $today));
        $save();
        $day = pg_preorder_line_day_sql();

        foreach (array_chunk(array_filter(array_map('intval', $ids)), 1000) as $chunk) {
            if (!db_q("UPDATE order_items
                LEFT JOIN products ON products.id = order_items.product_id
                SET order_items.preorder_date = " . $day . "
                WHERE order_items.id IN (" . implode(',', $chunk) . ") AND order_items.preorder_date <> " . $day)) {
                $failed = true;
                break;
            }

            $written += max(0, (int) mysqli_affected_rows(db::$con));
        }

        if ($failed || !db_q("COMMIT")) {
            db_q("ROLLBACK");

            return false;
        }
    } catch (Throwable $error) {
        db_q("ROLLBACK");

        throw $error;
    }

    pg_preorder_out_forget();
    pg_preorder_day_written($written);

    return $written;
}

/**
 * The lines written in this request, and what is said of them.
 *
 * @param int|null $lines null only asks
 * @return string plain text, '' when none was written
 */
function pg_preorder_day_written($lines = null)
{
    static $written = 0;

    $written += (int) $lines;

    return ($written < 1) ? '' : (string) lang(array(
        'string' => 'Order lines that wait for this product and now carry the new pre-order day: {var:1}.',
        'vars' => array(pg_format_number($written, 0))));
}

/** Why a save was refused. */
function pg_preorder_day_refused_text()
{
    return (string) lang('The new pre-order day could not be written to the orders that wait, so the new day was not saved. Please try again.');
}
