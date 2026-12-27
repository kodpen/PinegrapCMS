<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The second item a product has at QuickBooks and at Xero: the one of its
 * lines that go as one instead of their quantity. It tracks no stock, so an
 * item the shop tracks there is not moved by 1. Its names, which line is on
 * it and what a returned line was sold as are the same for both services;
 * how a line is split, and finding and making the item, is each driver's.
 *
 * Loaded by the two drivers alone (includes/fn/accounting_sync_quickbooks.php
 * and includes/fn/accounting_sync_xero.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The local_table of the second item's pairing (accounting_sync, kind item).
define('PG_ACCOUNTING_ONE_PIECE', 'products_one_piece');

/**
 * The names of a product's second item in the order they are tried:
 * "<name> (pg-<id>-sum)", and "… (pg-<id>-sum-2)" for when the first is held
 * by an item that is not to be used. A long name is cut before the product's
 * id, so two products never come to one name. Pure.
 *
 * @param string $name       what stands before the id, as the service takes it
 * @param int    $product_id
 * @param int    $limit      the service's longest name, in characters
 * @return string[] two names
 */
function pg_accounting_one_piece_names($name, $product_id, $limit)
{
    $names = array();

    foreach (array('-sum', '-sum-2') as $end) {
        $suffix = ' (pg-' . (int) $product_id . $end . ')';
        $names[] = rtrim(mb_substr((string) $name, 0, (int) $limit - mb_strlen($suffix))) . $suffix;
    }

    return $names;
}

/**
 * Whether a line is on its product's second item: it goes as one instead of
 * its quantity. A line that gives back one sold (sale_line) is on the item
 * that one was sold on, whatever its own quantity. Pure.
 *
 * @param array    $line  product_id, sale_line (the sold line, when known), and
 *                        what $split reads
 * @param callable $split the service's split of a line (one_piece: it goes as
 *                        one though its quantity is another); its second
 *                        argument is true for the sold line
 * @return bool
 */
function pg_accounting_one_piece_line(array $line, $split)
{
    if ((int) ($line['product_id'] ?? 0) <= 0) {
        return false;
    }

    $went = isset($line['sale_line']) ? $split($line['sale_line'], true) : $split($line, false);

    return $went['one_piece'];
}

/**
 * An ERP return's lines, each with the line it was sold on as its sale_line,
 * null when it names none.
 *
 * @param array $lines erp_invoice_items rows
 * @return array
 */
function pg_accounting_one_piece_sold(array $lines)
{
    $ids = array_filter(array_map('intval', array_column($lines, 'parent_line_id')));
    $sold = $ids ? array_column((array) db_items("SELECT * FROM erp_invoice_items WHERE id IN (" . implode(',', $ids) . ")"), null, 'id') : array();

    foreach ($lines as $index => $line) {
        $lines[$index]['sale_line'] = $sold[(int) ($line['parent_line_id'] ?? 0)] ?? null;
    }

    return $lines;
}

/**
 * The first line of a sale that sold a product, null for none. Pure.
 *
 * @param array $lines
 * @param int   $product_id
 * @return array|null
 */
function pg_accounting_one_piece_first(array $lines, $product_id)
{
    foreach ($lines as $line) {
        if ((int) ($line['product_id'] ?? 0) === (int) $product_id) {
            return $line;
        }
    }

    return null;
}
