<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what the stock count screen (erp_stock_count.php) reads and checks
 * around the count itself (includes/erp/stock_counts.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_count_value.php');

/**
 * Whether the stock history knows what a count changed: every total written
 * on a site with stock locations leaves a move, so it does from the day the
 * first location was made. Pure.
 *
 * @param int $applied_at         when the count was applied, 0 when it was not
 * @param int $first_location_at  when the first location was made, 0 without one
 * @return bool
 */
function erp_stock_count_has_moves($applied_at, $first_location_at)
{
    return ((int) $applied_at > 0) && ((int) $first_location_at > 0) && ((int) $first_location_at <= (int) $applied_at);
}

/**
 * What an apply does with the pieces of a line that orders already wait for:
 * the shelf's figure is the count, the figure on sale is what they leave. Pure.
 *
 * @param int $given  pieces the waiting orders take (pg_stock_waiting_plan())
 * @param int $stock  the stock the apply sets
 * @return string  '' when no order takes any
 */
function erp_stock_count_waiting_note($given, $stock)
{
    if ((int) $given <= 0) {
        return '';
    }

    return lang(array(
        'string' => '{var:1} of them go to orders that already wait, {var:2} go on sale',
        'vars' => array(erp_quantity_text((int) $given), erp_quantity_text(max(0, (int) $stock - (int) $given))),
    ));
}

/**
 * What an applied count changed, by the stock history. With stock locations
 * a decrease takes only what the default location holds, so a product can
 * have changed by less than its count's difference.
 *
 * @param array $count  erp_stock_counts row
 * @return array|null  product id => change (a product not in it did not
 *                     change), null when the history does not know
 */
function erp_stock_count_moved($count)
{
    if (!pg_stock_has_locations()
        || !erp_stock_count_has_moves($count['applied_at'] ?? 0, db_value("SELECT MIN(created_at) FROM stock_locations"))) {
        return null;
    }

    $moved = array();

    // Read by the day around the apply, which has an index; ref has none.
    foreach ((array) db_items("SELECT product_id, SUM(delta) AS delta FROM stock_moves
        WHERE created_at BETWEEN '" . ((int) $count['applied_at'] - 86400) . "' AND '" . ((int) $count['applied_at'] + 86400) . "'
          AND reason = 'erp' AND ref = 'erp_count:" . (int) $count['id'] . "'
        GROUP BY product_id") as $row) {
        $moved[(int) $row['product_id']] = (int) $row['delta'];
    }

    return $moved;
}

/**
 * The change an applied line shows, and the note when the stock stayed above
 * what the count asked for. Pure.
 *
 * @param array|null $moved       erp_stock_count_moved()
 * @param int        $product_id
 * @param int        $system      the stock just before the apply
 * @param int        $diff        the change the count asked for
 * @return array [change, note ('' without one)]
 */
function erp_stock_count_line_made($moved, $product_id, $system, $diff)
{
    if ($moved === null) {
        return array((int) $diff, '');
    }

    $made = isset($moved[(int) $product_id]) ? (int) $moved[(int) $product_id] : 0;

    if ($made <= (int) $diff) {
        return array($made, '');
    }

    return array($made, lang(array(
        'string' => 'The stock became {var:1}, not {var:2}: other stock locations still held pieces.',
        'vars' => array(erp_quantity_text((int) $system + $made), erp_quantity_text((int) $system + (int) $diff)),
    )));
}

/**
 * What a count's line changes (open) or changed (applied): the count moved by
 * what was sold or received since the line was counted, and on an applied
 * count what the stock history says was written. The screen and the API read
 * it here. Pure.
 *
 * @param array      $item     erp_stock_count_items() row
 * @param bool       $applied  the count has been applied
 * @param bool       $bundle   pg_bundle_ids_among() names the product
 * @param array|null $moved    erp_stock_count_moved(), null on an open count
 * @return array ['skip' (erp_stock_count_line_skip(), '' when the line counts),
 *               'system' (the stock before the change), 'diff', 'note']
 */
function erp_stock_count_line_change($item, $applied, $bundle, $moved)
{
    $product_id = (int) $item['product_id'];
    $system = $applied ? (int) $item['system_before'] : (int) $item['inventory_quantity'];

    // A product that stopped tracking stock or became a bundle while the
    // count was open is not applied: it has no difference to set. One the
    // apply did change shows it, whatever became of it since.
    $skip = isset($moved[$product_id]) ? '' : erp_stock_count_line_skip((string) $item['inventory'] === '1', $bundle);

    if ($skip !== '') {
        return array('skip' => $skip, 'system' => $system, 'diff' => 0, 'note' => '');
    }

    $scan_stock = erp_stock_count_line_scan_stock($item);
    $diff = erp_stock_count_target((int) $item['counted'], $scan_stock, $system) - $system;
    $note = '';

    if ($applied) {
        list($diff, $note) = erp_stock_count_line_made($moved, $product_id, $system, $diff);
        $note = (($note === '') && ($scan_stock !== null)) ? erp_stock_count_applied_note((int) $item['counted'], $system + $diff) : $note;
    }

    return array('skip' => '', 'system' => $system, 'diff' => $diff, 'note' => $note);
}

/**
 * The corrections that would undo somebody else's read: a box the operator
 * changed whose line no longer holds the figure the box showed. Pure.
 *
 * @param array $values  product id => typed text
 * @param array $shown   product id => the figure the box showed
 * @param array $stored  product id => the line's count now
 * @return array  product id => the count now, null when the line is gone
 */
function erp_stock_count_overtaken($values, $shown, $stored)
{
    $overtaken = array();

    foreach (erp_stock_count_changed_values($values, $shown) as $product_id => $text) {
        if (!isset($shown[$product_id]) || !is_scalar($shown[$product_id])) {
            continue;
        }

        $now = isset($stored[$product_id]) ? (string) (int) $stored[$product_id] : '';

        if (($now !== trim((string) $shown[$product_id])) && ($now !== $text)) {
            $overtaken[$product_id] = ($now === '') ? null : (int) $now;
        }
    }

    return $overtaken;
}

/**
 * Save the corrections typed on the screen, leaving out the ones that would
 * undo a read made on the same count since the screen was drawn. The rest
 * are saved, and the refusal names the lines to look at again.
 *
 * @param int   $count_id
 * @param array $values  product id => typed text
 * @param array $shown   product id => the figure the box showed
 * @return array ['success' => bool, 'error' => string]
 */
function erp_stock_count_screen_save($count_id, $values, $shown)
{
    $stored = array();

    foreach ((array) db_items("SELECT product_id, counted FROM erp_stock_count_items WHERE count_id = '" . (int) $count_id . "'") as $row) {
        $stored[(int) $row['product_id']] = (int) $row['counted'];
    }

    $overtaken = erp_stock_count_overtaken($values, $shown, $stored);
    $saved = erp_stock_count_save($count_id, array_diff_key((array) $values, $overtaken), $shown);

    if (!$saved['success'] || !$overtaken) {
        return $saved;
    }

    $lines = array();

    foreach ($overtaken as $product_id => $now) {
        $lines[] = erp_stock_count_line_label($product_id) . ' (' . (($now === null) ? lang('no longer on the count') : erp_quantity_text($now)) . ')';
    }

    return array('success' => false, 'error' => lang(array(
        'string' => 'Not saved, because the count changed after this screen was opened: {var:1}. Check these products and type the figure again if it is still right.',
        'vars' => implode(', ', $lines),
    )));
}

/**
 * A count's lines whose product has been deleted since: erp_stock_count_items()
 * reads the product with each line, so these are not among them.
 *
 * @param int $count_id
 * @return array  erp_stock_count_items rows
 */
function erp_stock_count_gone_items($count_id)
{
    return (array) db_items("SELECT i.* FROM erp_stock_count_items i
        LEFT JOIN products p ON p.id = i.product_id
        WHERE i.count_id = '" . (int) $count_id . "' AND p.id IS NULL
        ORDER BY i.product_id ASC");
}

/**
 * What the line of a deleted product shows: the figures of the apply, or
 * that applying leaves it out. Pure.
 *
 * @param array      $item     erp_stock_count_items row
 * @param string     $status   the count's status
 * @param array|null $moved    erp_stock_count_moved()
 * @return array ['name', 'system' (null without one), 'counted', 'diff', 'note']
 */
function erp_stock_count_gone_row($item, $status, $moved)
{
    $row = array(
        'name' => lang('Deleted product') . ' #' . (int) $item['product_id'],
        'system' => null,
        'counted' => (int) $item['counted'],
        'diff' => 0,
        'note' => ($status === 'open') ? lang('Deleted after it was counted: applying leaves it out.') : '',
    );

    if ($status === 'applied') {
        $row['system'] = (int) $item['system_before'];
        $diff = erp_stock_count_target($row['counted'], erp_stock_count_line_scan_stock($item), $row['system']) - $row['system'];
        list($row['diff'], $row['note']) = erp_stock_count_line_made($moved, (int) $item['product_id'], $row['system'], $diff);
    }

    return $row;
}

/**
 * Why a code read on the count is refused before it is looked up, or '': a
 * barcode of one product that is also the product code of another would be
 * counted for the first without a word. The barcode screens' rule
 * (pg_barcode_scan_product()). A GTIN or MPN several products carry is
 * refused with the barcodes switched off too.
 *
 * @param string $code
 * @return string
 */
function erp_stock_count_code_refusal($code)
{
    if (trim((string) $code) === '') {
        return '';
    }

    if (defined('BARCODE_ENABLED') && BARCODE_ENABLED) {
        $found = pg_barcode_scan_product($code);
    } else {
        $found = is_array(erp_product_by_barcode($code)) ? array('refusal' => '') : pg_whole_code_product($code);
    }

    return (string) $found['refusal'];
}

/**
 * Why an applied line's stock is not its counted figure, or '': the pieces
 * sold or received while the count was open and those that orders waiting to
 * be sent or for their payment hold were taken into account (erp_stock_count_target()). Pure.
 *
 * @param int $counted
 * @param int $became  the stock the apply left
 * @return string
 */
function erp_stock_count_applied_note($counted, $became)
{
    if ((int) $became === (int) $counted) {
        return '';
    }

    return lang(array('string' => 'The stock became {var:1}: pieces for orders waiting to be sent or for their payment, and sales and purchases after the scan, were taken into account.', 'vars' => array(erp_quantity_text((int) $became))));
}
