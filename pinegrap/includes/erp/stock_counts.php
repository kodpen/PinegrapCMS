<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - stock counts.
 *
 * The shelf counted by scanning: each barcode read adds one to that
 * product's count (or the quantity typed with it), the counts can be
 * corrected by hand, and applying the count sets the store's stock to what
 * was counted, moved by what was sold or received since each line's last
 * scan (scan_stock), so those sales and purchases are kept. What the store
 * had just before the apply is kept on the count line (system_before).
 *
 * A count is its own document (erp_stock_counts, 4.100) and not a stock move
 * of the invoice ledger (erp_stock_moves): a correction of the shelf is not
 * a purchase or a sale and carries no cost. Only products whose stock is
 * tracked can be counted; products not scanned are left as they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the 4.100 tables are there.
 *
 * @return bool
 */
function erp_stock_counts_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_stock_counts', 'status')
            && waf_table_has_column('erp_stock_count_items', 'counted');
    }

    return $ready;
}

/**
 * Whether count lines keep the store's stock at their last scan
 * (erp_stock_count_items.scan_stock, 2026.11.0 step 11.0.66). Before the
 * upgrade has run, scans keep nothing and the apply sets the counted figure.
 *
 * @return bool
 */
function erp_stock_count_scan_stock_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column') && waf_table_has_column('erp_stock_count_items', 'scan_stock');
    }

    return $ready;
}

/**
 * The stock a count's line leaves on its product: what was counted, moved by
 * what the store sold or received since the line's last scan or correction,
 * so a sale or purchase booked while the count is open is not undone. A line
 * that kept no stock (counted before the upgrade) sets the counted figure.
 * Below zero stops at 0, as a sale does on the unsigned stock column.
 *
 * @param int      $counted
 * @param int|null $scan_stock  The store's stock at the last scan, null when not kept
 * @param int      $stock_now
 * @return int
 */
function erp_stock_count_target($counted, $scan_stock, $stock_now)
{
    if ($scan_stock === null) {
        return max(0, (int) $counted);
    }

    return max(0, (int) $counted + (int) $stock_now - (int) $scan_stock);
}

/**
 * The note under an open count's line: what the apply will do when the
 * store's stock moved since the line was counted, or that a line with no
 * stock kept sets the counted figure. The units orders hold are on the shelf
 * and not in the stock, so they are named by what their order waits for and
 * not as gone. '' when the stock is the one kept.
 *
 * @param int      $counted
 * @param int|null $scan_stock
 * @param int      $stock_now
 * @param array    $held  pg_stock_count_held() of the product now: sending,
 *                        paying
 * @return string
 */
function erp_stock_count_line_note($counted, $scan_stock, $stock_now, array $held = array())
{
    if ($scan_stock === null) {
        return lang('Counted before the stock at the scan was kept: applying sets the counted figure.');
    }

    $moved = (int) $stock_now - (int) $scan_stock;

    if ($moved === 0) {
        return '';
    }

    // What the shelf itself lost or gained since the scan.
    $sending = max(0, (int) ($held['sending'] ?? 0));
    $paying = max(0, (int) ($held['paying'] ?? 0));
    $moved += $sending + $paying;
    $kinds = array();

    if ($sending > 0) {
        $kinds[] = lang(array('string' => '{var:1} in orders waiting to be sent', 'vars' => array(erp_quantity_text($sending))));
    }

    if ($paying > 0) {
        $kinds[] = lang(array('string' => '{var:1} in orders waiting for their payment', 'vars' => array(erp_quantity_text($paying))));
    }

    $vars = array(
        erp_quantity_text((int) $counted),
        erp_quantity_text(abs($moved)),
        erp_quantity_text(erp_stock_count_target($counted, $scan_stock, $stock_now)),
        implode(', ', $kinds),
    );

    if ($kinds) {
        if ($moved === 0) {
            return lang(array('string' => '{var:1} counted ({var:4}), stock becomes {var:3}', 'vars' => $vars));
        }

        return ($moved < 0)
            ? lang(array('string' => '{var:1} counted ({var:4}), {var:2} went out after the scan, stock becomes {var:3}', 'vars' => $vars))
            : lang(array('string' => '{var:1} counted ({var:4}), {var:2} came in after the scan, stock becomes {var:3}', 'vars' => $vars));
    }

    return ($moved < 0)
        ? lang(array('string' => '{var:1} counted, {var:2} went out after the scan, stock becomes {var:3}', 'vars' => $vars))
        : lang(array('string' => '{var:1} counted, {var:2} came in after the scan, stock becomes {var:3}', 'vars' => $vars));
}

/**
 * A line's kept stock at the scan as the apply and the screen read it.
 *
 * @param array $item  erp_stock_count_items row
 * @return int|null
 */
function erp_stock_count_line_scan_stock($item)
{
    return (isset($item['scan_stock']) && ($item['scan_stock'] !== '')) ? (int) $item['scan_stock'] : null;
}

/**
 * @return array  status => [label, badge colour]
 */
function erp_stock_count_statuses()
{
    return array(
        'open' => array(lang('Counting'), 'primary'),
        'applied' => array(lang('Applied'), 'success'),
        'cancelled' => array(lang('Cancelled'), 'secondary'),
    );
}

/**
 * Start a count.
 *
 * @param string $title
 * @param int    $user_id
 * @return int  The count, 0 when it could not be written
 */
function erp_stock_count_create($title, $user_id)
{
    if (!erp_stock_counts_ready()) {
        return 0;
    }

    $title = mb_substr(trim((string) $title), 0, 100);
    if ($title === '') {
        $title = lang(array('string' => 'Count of {var:1}', 'vars' => prepare_form_data_for_output(date('Y-m-d'), 'date', false)));
    }

    $ok = db("INSERT INTO erp_stock_counts SET title = '" . escape($title) . "', status = 'open',
        created_by = '" . (int) $user_id . "', created_at = UNIX_TIMESTAMP(), updated_at = UNIX_TIMESTAMP()");

    return ($ok === false) ? 0 : (int) mysqli_insert_id(db::$con);
}

/**
 * One count, or null.
 *
 * @param int $count_id
 * @return array|null
 */
function erp_stock_count($count_id)
{
    if (!erp_stock_counts_ready()) {
        return null;
    }

    $row = db_item("SELECT c.*, u.user_username AS created_by_name
        FROM erp_stock_counts c
        LEFT JOIN user u ON u.user_id = c.created_by
        WHERE c.id = '" . (int) $count_id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Every count, newest first: the screen's Summary is read from these rows,
 * and an old count is found nowhere else.
 *
 * @return array
 */
function erp_stock_count_list()
{
    if (!erp_stock_counts_ready()) {
        return array();
    }

    return (array) db_items("SELECT c.*, u.user_username AS created_by_name,
            (SELECT COUNT(*) FROM erp_stock_count_items i WHERE i.count_id = c.id) AS line_count
        FROM erp_stock_counts c
        LEFT JOIN user u ON u.user_id = c.created_by
        ORDER BY c.id DESC");
}

/**
 * A count's lines, with each product's name and its stock now.
 *
 * @param int $count_id
 * @return array
 */
function erp_stock_count_items($count_id)
{
    return (array) db_items("SELECT i.*, p.name AS product_sku, p.short_description AS product_name,
            p.inventory, p.inventory_quantity
        FROM erp_stock_count_items i
        INNER JOIN products p ON p.id = i.product_id
        WHERE i.count_id = '" . (int) $count_id . "'
        ORDER BY i.updated_at DESC, i.product_id ASC");
}

/**
 * The most pieces one product can have on a count: one read, the sum of the
 * reads and a correction typed on the line all stop here (the API takes the
 * same, includes/erp/api_stock.php).
 *
 * @return int
 */
function erp_stock_count_max()
{
    return 1000000;
}

/**
 * The quantity typed beside a barcode read, by the same rule as the counted
 * list: an empty box is one piece, otherwise up to seven digits and nothing
 * else. A grouped or decimal figure (1.200, 2,5) or text is refused rather
 * than cut to a smaller count; one above erp_stock_count_max() is passed on
 * so the add can say what the limit is.
 *
 * @param string $text
 * @return int|null  null when it is not a whole number of pieces
 */
function erp_stock_count_scan_quantity($text)
{
    $text = trim((string) $text);

    if ($text === '') {
        return 1;
    }

    return preg_match('/^\d{1,7}$/', $text) ? (int) $text : null;
}

/**
 * A barcode read: add to the product's count, or set it.
 *
 * @param int    $count_id
 * @param string $code      Barcode or SKU
 * @param int    $quantity  How many were read (1 for one scan)
 * @param bool   $set       true sets the count to $quantity instead of adding
 * @return array ['success' => bool, 'error' => string, 'product' => string, 'counted' => int]
 */
function erp_stock_count_scan($count_id, $code, $quantity = 1, $set = false)
{
    $fail = function ($message) {
        return array('success' => false, 'error' => $message, 'product' => '', 'counted' => 0);
    };

    $count = erp_stock_count($count_id);

    if (($count === null) || ((string) $count['status'] !== 'open')) {
        return $fail(lang('Only an open count can be changed.'));
    }

    $product = erp_product_by_barcode($code);

    if (!is_array($product)) {
        return $fail(lang(array('string' => 'No product carries the code {var:1}.', 'vars' => mb_substr(trim((string) $code), 0, 100))));
    }

    return erp_stock_count_add($count_id, $product, $quantity, $set);
}

/**
 * Add to a product's count, or set it: what a scan does once the code has
 * been read, for a caller that already holds the product.
 *
 * @param int   $count_id
 * @param array $product   products row: id, name, short_description, inventory
 * @param int   $quantity  How many to add, or the count to set
 * @param bool  $set       true sets the count to $quantity instead of adding
 * @return array ['success' => bool, 'error' => string, 'product' => string, 'counted' => int]
 */
function erp_stock_count_add($count_id, $product, $quantity = 1, $set = false)
{
    $fail = function ($message) {
        return array('success' => false, 'error' => $message, 'product' => '', 'counted' => 0);
    };

    $count = erp_stock_count($count_id);

    if (($count === null) || ((string) $count['status'] !== 'open')) {
        return $fail(lang('Only an open count can be changed.'));
    }

    $name = erp_stock_count_product_name($product);
    $refusal = erp_stock_count_product_refusal($product, (bool) pg_bundle_ids_among(array($product['id'])), pg_catalog_product_binned($product['id']));

    if ($refusal !== '') {
        return $fail($refusal);
    }

    $quantity = (int) $quantity;
    $max = erp_stock_count_max();

    if (($quantity < 0) || (!$set && ($quantity === 0))) {
        return $fail(lang('Enter a quantity from 1 up.'));
    }

    if ($quantity > $max) {
        return $fail(erp_stock_count_max_error());
    }

    // The count row is locked while the line is written: an apply or a
    // cancel that got there first is seen, and a read is never added to a
    // count that has already set the stock.
    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    if (!erp_stock_count_lock_open($count_id)) {
        erp_tx_rollback();
        return $fail(lang('Only an open count can be changed.'));
    }

    // The reads add up on the line, and the sum keeps to the same limit as
    // one read: a total the line's own box would refuse is never stored.
    $before = $set ? 0 : (int) db_value("SELECT counted FROM erp_stock_count_items WHERE count_id = '" . (int) $count_id . "' AND product_id = '" . (int) $product['id'] . "'");

    if (($before + $quantity) > $max) {
        erp_tx_rollback();
        return $fail(lang(array('string' => '{var:1} already has {var:2} counted; a count can be at most {var:3}.', 'vars' => array($name, erp_quantity_text($before), erp_quantity_text($max)))));
    }

    // The line keeps the store's stock at this scan: what is sold or
    // received after it moves the stock the apply leaves (erp_stock_count_target()).
    // The units that orders waiting to be sent or for their payment hold
    // left the stock but not the shelf, so they are kept with it, or they
    // would turn sellable again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');
    $keep = erp_stock_count_scan_stock_ready();
    $stock = $keep ? (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $product['id'] . "'") + pg_stock_count_held_total($product['id']) : 0;

    $ok = erp_query("INSERT INTO erp_stock_count_items (count_id, product_id, counted, " . ($keep ? "scan_stock, " : "") . "updated_at)
        VALUES ('" . (int) $count_id . "', '" . (int) $product['id'] . "', '" . $quantity . "', " . ($keep ? "'" . $stock . "', " : "") . "UNIX_TIMESTAMP())
        ON DUPLICATE KEY UPDATE counted = " . ($set ? "VALUES(counted)" : "LEAST(counted + VALUES(counted), " . $max . ")")
        . ($keep ? ", scan_stock = VALUES(scan_stock)" : "") . ", updated_at = VALUES(updated_at)");

    if (($ok === false) || (erp_query("UPDATE erp_stock_counts SET updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $count_id . "'") === false)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $counted = (int) db_value("SELECT counted FROM erp_stock_count_items WHERE count_id = '" . (int) $count_id . "' AND product_id = '" . (int) $product['id'] . "'");

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'error' => '', 'product' => $name, 'counted' => $counted);
}

/**
 * A product's name as the count names it: its title, its SKU without one.
 *
 * @param array $product  products row: name, short_description
 * @return string
 */
function erp_stock_count_product_name($product)
{
    return (trim((string) ($product['short_description'] ?? '')) !== '') ? (string) $product['short_description'] : (string) ($product['name'] ?? '');
}

/**
 * Why a product cannot be put on a count, or ''. A product that does not
 * track stock has no figure to set; a bundle's stock is its components'
 * (includes/fn/bundles.php), so they are counted and the bundle is not; a
 * product in the catalogue's Recycle Bin is left out as the ERP's product
 * search and barcode reads leave it out, or applying the count would move
 * the stock of a deleted product. Pure.
 *
 * @param array $product  products row: name, short_description, inventory
 * @param bool  $bundle   pg_bundle_ids_among() names it
 * @param bool  $binned   pg_catalog_product_binned()
 * @return string
 */
function erp_stock_count_product_refusal($product, $bundle, $binned)
{
    $name = erp_stock_count_product_name($product);

    if ($binned) {
        return lang(array('string' => '{var:1} is in the Recycle Bin, so it is not counted.', 'vars' => $name));
    }

    if ((int) ($product['inventory'] ?? 0) !== 1) {
        return lang(array('string' => '{var:1} does not track stock, so it is not counted.', 'vars' => $name));
    }

    return $bundle ? lang(array('string' => '{var:1} is a bundle: count the products in it instead.', 'vars' => $name)) : '';
}

/**
 * The refusal for a quantity above erp_stock_count_max().
 *
 * @return string
 */
function erp_stock_count_max_error()
{
    return lang(array('string' => 'A count can be at most {var:1}.', 'vars' => erp_quantity_text(erp_stock_count_max())));
}

/**
 * Corrections typed on the count's lines: a number sets the count, an empty
 * box takes the product off the count, and an entry that is not one value
 * leaves the line alone. Every figure is checked before any is written: one
 * that is refused leaves the whole count as it was, and the refusal names
 * the product whose box holds it.
 *
 * With $shown (the figure each box showed when the screen was drawn) only
 * the boxes the operator changed are written, so a read scanned on the same
 * count after the screen was opened is not set back by its stale figures.
 *
 * @param int        $count_id
 * @param array      $values  product_id => text
 * @param array|null $shown   product_id => the figure the box showed; null writes every value
 * @return array ['success' => bool, 'error' => string]
 */
function erp_stock_count_save($count_id, $values, $shown = null)
{
    $count = erp_stock_count($count_id);

    if (($count === null) || ((string) $count['status'] !== 'open')) {
        return array('success' => false, 'error' => lang('Only an open count can be changed.'));
    }

    $writes = array();

    foreach (erp_stock_count_changed_values($values, $shown) as $product_id => $text) {
        $refusal = erp_stock_count_value_refusal($text);

        if ($refusal !== '') {
            $label = erp_stock_count_line_label($product_id);

            return array('success' => false, 'error' => ($label !== '') ? $label . ': ' . $refusal : $refusal);
        }

        $writes[(int) $product_id] = $text;
    }

    if (!$writes) {
        return array('success' => true, 'error' => '');
    }

    // Written with the count row locked, as a scan is: an apply or a cancel
    // that got there first leaves the lines as they were applied.
    if (!erp_tx_begin()) {
        return array('success' => false, 'error' => erp_tx_error());
    }

    if (!erp_stock_count_lock_open($count_id)) {
        erp_tx_rollback();
        return array('success' => false, 'error' => lang('Only an open count can be changed.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');
    $held = erp_stock_count_scan_stock_ready() ? pg_stock_count_held(array_keys(array_diff($writes, array('')))) : array();

    foreach ($writes as $product_id => $text) {
        if ($text === '') {
            $ok = erp_query("DELETE FROM erp_stock_count_items WHERE count_id = '" . (int) $count_id . "' AND product_id = '" . (int) $product_id . "'");
        } else {
            // A changed figure is a new count of the line: it keeps the stock
            // now and the units held, as a scan does. An unchanged one keeps the stock of its last scan. Single-
            // table SET runs left to right, so scan_stock compares against the
            // count before it is changed.
            $ok = erp_query("UPDATE erp_stock_count_items SET "
                . (erp_stock_count_scan_stock_ready() ? "scan_stock = IF(counted = '" . (int) $text . "', scan_stock, (SELECT inventory_quantity FROM products WHERE id = '" . (int) $product_id . "') + " . array_sum($held[(int) $product_id]) . "), " : "")
                . "counted = '" . (int) $text . "', updated_at = UNIX_TIMESTAMP()
                WHERE count_id = '" . (int) $count_id . "' AND product_id = '" . (int) $product_id . "'");
        }

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return array('success' => false, 'error' => $error);
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return array('success' => false, 'error' => $error);
    }

    return array('success' => true, 'error' => '');
}

/**
 * The boxes of a count's lines to write: each one-value box, trimmed, whose
 * figure differs from what the screen showed for it (all of them without
 * $shown, or for a box with no figure shown). A box posted as an array
 * (counted[5][]=x) is not given and its line keeps what it had. Pure.
 *
 * @param array      $values  product_id => text
 * @param array|null $shown   product_id => the figure the box showed
 * @return array  product_id => trimmed text
 */
function erp_stock_count_changed_values($values, $shown = null)
{
    $changed = array();

    foreach ((array) $values as $product_id => $text) {
        if (!is_scalar($text)) {
            continue;
        }

        $text = trim((string) $text);

        if (is_array($shown) && isset($shown[$product_id]) && is_scalar($shown[$product_id]) && (trim((string) $shown[$product_id]) === $text)) {
            continue;
        }

        $changed[(int) $product_id] = $text;
    }

    return $changed;
}

/**
 * Lock the count's row in the open transaction and say whether it is still
 * open: a scan, a correction and the apply take this lock first, so of two
 * at once the second sees what the first did.
 *
 * @param int $count_id
 * @return bool
 */
function erp_stock_count_lock_open($count_id)
{
    $status = db_value("SELECT status FROM erp_stock_counts WHERE id = '" . (int) $count_id . "' LIMIT 1 FOR UPDATE");

    return ((string) $status === 'open');
}

/**
 * Why a figure typed on a count's line is refused: empty (off the count) and
 * whole numbers up to erp_stock_count_max() are taken.
 *
 * @param string $text  trimmed
 * @return string  '' when it is taken
 */
function erp_stock_count_value_refusal($text)
{
    $text = (string) $text;

    if ($text === '') {
        return '';
    }

    if (!preg_match('/^\d{1,8}$/', $text)) {
        return lang('A count is a whole number of pieces.');
    }

    return ((int) $text > erp_stock_count_max()) ? erp_stock_count_max_error() : '';
}

/**
 * The name of a product, for a refusal that points at its line on a count.
 *
 * @param int $product_id
 * @return string  '' when the product is not found
 */
function erp_stock_count_line_label($product_id)
{
    $row = db_item("SELECT name, short_description FROM products WHERE id = '" . (int) $product_id . "' LIMIT 1");

    if (!is_array($row)) {
        return '';
    }

    return (trim((string) $row['short_description']) !== '') ? (string) $row['short_description'] : (string) $row['name'];
}

/**
 * Why a counted line is not applied: its product stopped tracking stock or
 * became a bundle after it was counted. A scan refuses both, so only a
 * change made while the count was open leads here; writing such a product
 * would set the stock of an untracked product (and mark it out of stock at
 * 0, which takes it off the marketplaces) or a bundle's own stock, which is
 * its components'.
 *
 * @param bool $tracked  products.inventory = 1
 * @param bool $bundle   products.bundle = 1
 * @return string  '' when the line is applied, 'untracked' or 'bundle'
 */
function erp_stock_count_line_skip($tracked, $bundle)
{
    if (!$tracked) {
        return 'untracked';
    }

    return $bundle ? 'bundle' : '';
}

/**
 * The note a skipped line carries on the count.
 *
 * @param string $skip  erp_stock_count_line_skip()
 * @return string
 */
function erp_stock_count_line_skip_text($skip)
{
    if ($skip === 'untracked') {
        return lang('Stock not tracked');
    }

    return ($skip === 'bundle') ? lang('A bundle: its products are counted') : '';
}

/**
 * What an open count says on a site that keeps stock at several locations:
 * it sets the stock of all of them together, so a count of one shelf takes
 * the pieces of the others off. The locations closed to sale are named as
 * left out: their pieces are not in the stock a count sets. Pure.
 *
 * @param array $locations  pg_stock_locations()
 * @return string  '' with one location or none
 */
function erp_stock_count_locations_text(array $locations)
{
    if (count($locations) < 2) {
        return '';
    }

    $default_id = pg_stock_pick_default($locations);
    $default = '';
    $closed = array();

    foreach ($locations as $location) {
        if ((int) $location['id'] === $default_id) {
            $default = (string) $location['name'];
        }

        if (pg_stock_location_is_closed($location)) {
            $closed[] = (string) $location['name'];
        }
    }

    return lang(array(
        'string' => 'Count the pieces at every stock location together: pieces of a counted product that you leave out are taken off its stock. The difference is written to {var:1}. To correct one location alone, change its quantity on the product screen.',
        'vars' => array($default),
    )) . ($closed ? ' ' . lang(array(
        'string' => 'Leave out the pieces at locations closed to sale ({var:1}): they are not in this stock.',
        'vars' => array(implode(', ', $closed)),
    )) : '');
}

/**
 * Where the pieces of a counted product are, under its stock figure: each
 * location that holds some. Pure.
 *
 * @param array $locations  pg_stock_locations()
 * @param array $rows       location id => quantity (pg_stock_rows())
 * @param int   $total      the product's stock
 * @return string  '' with one location or none
 */
function erp_stock_count_places_text(array $locations, array $rows, $total)
{
    if (count($locations) < 2) {
        return '';
    }

    $quantities = pg_stock_screen_quantities($locations, $rows, $total);
    $places = array();

    foreach ($locations as $location) {
        if ($quantities[(int) $location['id']] > 0) {
            $places[] = pg_stock_location_label($location) . ': ' . erp_quantity_text($quantities[(int) $location['id']]);
        }
    }

    return implode(' · ', $places);
}

/**
 * The warning after an apply for the products whose stock stayed above the
 * count: with stock locations a decrease takes only what the default
 * location holds (pg_stock_total_delta()), so pieces kept at another
 * location are still in the store's stock.
 *
 * @param array $above  list of ['name' => string, 'counted' => int, 'left' => int]
 * @return string  '' when every product took the counted figure
 */
function erp_stock_count_above_notice($above)
{
    $names = array();

    foreach ((array) $above as $row) {
        $names[] = (string) $row['name'] . ' (' . erp_quantity_text((int) $row['counted']) . ' / ' . erp_quantity_text((int) $row['left']) . ')';
    }

    if (!$names) {
        return '';
    }

    return lang(array(
        'string' => 'The stock of these products stayed above the count (counted / stock now), because other stock locations still hold pieces of them: {var:1}. Correct the stock at those locations.',
        'vars' => implode(', ', $names),
    ));
}

/**
 * Apply the count: every product on it gets the stock that was counted,
 * moved by what was sold or received since its line was counted
 * (erp_stock_count_target()), and what it had just before is kept on the
 * line. Products not on the count are left.
 *
 * @param int $count_id
 * @param int $user_id
 * A line whose product stopped tracking stock or became a bundle while the
 * count was open is left as it is (erp_stock_count_line_skip()).
 *
 * @return array ['success' => bool, 'error' => string, 'changed' => int, 'lines' => int,
 *               'skipped' => int, 'above' => list of ['name', 'counted', 'left']]
 */
function erp_stock_count_apply($count_id, $user_id)
{
    $fail = function ($message) {
        return array('success' => false, 'error' => $message, 'changed' => 0, 'lines' => 0, 'skipped' => 0, 'above' => array());
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $count = db_item("SELECT id, status FROM erp_stock_counts WHERE id = '" . (int) $count_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($count) || ((string) $count['status'] !== 'open')) {
        erp_tx_rollback();
        return $fail(lang('Only an open count can be applied.'));
    }

    // Which locations count is held first, as every stock writer holds it
    // before a product's rows.
    if (pg_stock_closed_hold() === null) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $items = (array) db_items("SELECT i.product_id, i.counted, " . (erp_stock_count_scan_stock_ready() ? "i.scan_stock, " : "") . "p.inventory, p.inventory_quantity,
            p.name, p.short_description
        FROM erp_stock_count_items i
        INNER JOIN products p ON p.id = i.product_id
        WHERE i.count_id = '" . (int) $count_id . "'
        FOR UPDATE");

    if (empty($items)) {
        erp_tx_rollback();
        return $fail(lang('Nothing has been counted yet.'));
    }

    // Every line, as the list of counts tells it: one whose product has been
    // deleted since is on the count too and changes nothing.
    $line_count = (int) db_value("SELECT COUNT(*) FROM erp_stock_count_items WHERE count_id = '" . (int) $count_id . "'");
    $changed = 0;
    $skipped = 0;
    $touched = array();
    $above = array();
    $bundles = pg_bundle_ids_among(array_column($items, 'product_id'));

    foreach ($items as $item) {
        $before = (int) $item['inventory_quantity'];
        // The stock is read under the row lock above, so a sale booked during
        // the apply waits for it and is not lost either.
        $counted = erp_stock_count_target((int) $item['counted'], erp_stock_count_line_scan_stock($item), $before);
        $skip = erp_stock_count_line_skip((string) $item['inventory'] === '1', isset($bundles[(int) $item['product_id']]));

        $ok = erp_query("UPDATE erp_stock_count_items SET system_before = '" . $before . "'
            WHERE count_id = '" . (int) $count_id . "' AND product_id = '" . (int) $item['product_id'] . "'");

        if ($skip !== '') {
            $skipped++;
        } elseif (($ok !== false) && ($before !== $counted)) {
            // With stock locations the count sets the total through the
            // writer at the default location, inside this transaction: an
            // increase lands there, a decrease takes what it holds there.
            $written = pg_stock_total_write((int) $item['product_id'], 'set', $counted, 0, 'erp', 'erp_count:' . (int) $count_id,
                array('transaction' => false));

            if ($written === null) {
                // A count announces no webhook event, so the stamp is what lets
                // a system syncing with GET /products?updated_since= see it.
                $ok = erp_query("UPDATE products SET inventory_quantity = '" . $counted . "',
                        out_of_stock = '" . (($counted <= 0) ? 1 : 0) . "',
                        timestamp = UNIX_TIMESTAMP()"
                    . (($counted <= 0) ? ", out_of_stock_timestamp = UNIX_TIMESTAMP()" : "") . "
                    WHERE id = '" . (int) $item['product_id'] . "'");
            } else {
                $left = (int) db_value("SELECT inventory_quantity FROM products WHERE id = '" . (int) $item['product_id'] . "'");

                if ($left > $counted) {
                    $above[] = array(
                        'name' => (trim((string) $item['short_description']) !== '') ? (string) $item['short_description'] : (string) $item['name'],
                        'counted' => $counted,
                        'left' => $left,
                    );
                }

                $ok = erp_query("UPDATE products SET out_of_stock = '" . (($left <= 0) ? 1 : 0) . "',
                        timestamp = UNIX_TIMESTAMP()"
                    . (($left <= 0) ? ", out_of_stock_timestamp = UNIX_TIMESTAMP()" : "") . "
                    WHERE id = '" . (int) $item['product_id'] . "'");
            }

            $changed++;
            $touched[(int) $item['product_id']] = $before;
        }

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }
    }

    // A product deleted while the count was open has no stock to set. Its line
    // is given a stock at the scan equal to the count, which makes its change
    // nothing (erp_stock_count_gone_row()); the figure of a real scan would
    // read as pieces found.
    if (erp_stock_count_scan_stock_ready() && ($line_count > count($items))
        && (erp_query("UPDATE erp_stock_count_items i
            LEFT JOIN products p ON p.id = i.product_id
            SET i.scan_stock = i.counted
            WHERE i.count_id = '" . (int) $count_id . "' AND p.id IS NULL") === false)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (erp_query("UPDATE erp_stock_counts SET status = 'applied', applied_by = '" . (int) $user_id . "', applied_at = UNIX_TIMESTAMP(), updated_at = UNIX_TIMESTAMP()
        WHERE id = '" . (int) $count_id . "'") === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // Pieces the count found go to the orders that already wait for them
    // first, after the commit: a take holds a transaction of its own.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

    foreach ($touched as $product_id => $before) {
        pg_stock_give_waiting($product_id, $before);

        // A marketplace that lists these products hears about the new counts.
        if (function_exists('pg_marketplace_product_changed')) {
            pg_marketplace_product_changed($product_id);
        }
    }

    erp_event_stock_count((int) $count_id, $changed);

    return array('success' => true, 'error' => '', 'changed' => $changed, 'lines' => $line_count, 'skipped' => $skipped, 'above' => $above);
}

/**
 * Leave a count without applying it.
 *
 * @param int $count_id
 * @return bool
 */
function erp_stock_count_cancel($count_id)
{
    db("UPDATE erp_stock_counts SET status = 'cancelled', updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $count_id . "' AND status = 'open'");

    return (mysqli_affected_rows(db::$con) === 1);
}
