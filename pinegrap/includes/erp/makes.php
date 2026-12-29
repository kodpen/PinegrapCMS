<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - makes: goods used, other goods made, without a recipe.
 *
 * What went in leaves the stock at its average cost and the sum of those costs
 * is shared over what came out, by weight or by quantity. erp_makes is the
 * entry and erp_make_items its products; the stock and the average cost are
 * moved by erp_stock_record() (stock.php), whose line_id is the item's row.
 *
 * A make is checked here for the panel, the API and the assistant alike. It is
 * never edited: it is undone with a reason and entered again. Amounts are in
 * the base currency's minor units.
 *
 * One make is saved or undone at a time (erp_make_alone()): the counts change
 * after the commit, so the next one has to wait until they have, or both would
 * use the same goods.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

// The products a make can name, both sides together.
if (!defined('ERP_MAKE_MAX_LINES')) {
    define('ERP_MAKE_MAX_LINES', 200);
}

// Seconds a make waits for the one before it.
if (!defined('ERP_MAKE_WAIT')) {
    define('ERP_MAKE_WAIT', 10);
}

/**
 * Whether the tables of a make are there.
 *
 * @return bool
 */
function erp_make_ready()
{
    return erp_stock_ready() && pg_schema_has('erp_makes') && pg_schema_has('erp_make_items');
}

/**
 * Why a typed quantity cannot be used, or ''. Pure but for lang().
 *
 * @param mixed  $typed
 * @param string $name  the product
 * @return string
 */
function erp_make_quantity_refusal($typed, $name)
{
    if ((is_scalar($typed) && (strpos((string) $typed, '%') !== false)) || !erp_typed_number_ok($typed) || (erp_make_quantity($typed) <= 0)) {
        return lang(array('string' => 'Enter a quantity greater than 0 for {var:1}.', 'vars' => $name));
    }

    return (erp_make_quantity($typed) >= ERP_MAX_QUANTITY)
        ? lang(array('string' => 'The quantity of {var:1} is too large.', 'vars' => $name)) : '';
}

/**
 * A quantity as it is stored, with four decimals. Pure.
 *
 * @param string|int|float $typed
 * @return float
 */
function erp_make_quantity($typed)
{
    return erp_quantity_round((is_int($typed) || is_float($typed)) ? $typed : erp_quantity_in($typed));
}

/**
 * The lines of one side: rows left empty are dropped. Pure.
 *
 * @param mixed $posted  list of array(product_id, quantity)
 * @return array  list of array(product_id, quantity as typed)
 */
function erp_make_lines($posted)
{
    $lines = array();

    foreach (is_array($posted) ? $posted : array() as $row) {
        $row = is_array($row) ? $row : array();
        $quantity = $row['quantity'] ?? '';
        $product_id = is_scalar($row['product_id'] ?? 0) ? max(0, (int) ($row['product_id'] ?? 0)) : 0;

        if (($product_id > 0) || !is_scalar($quantity) || (trim((string) $quantity) !== '')) {
            $lines[] = array('product_id' => $product_id, 'quantity' => $quantity);
        }
    }

    return $lines;
}

/**
 * The products of a make with what the rules ask of them.
 *
 * What is there to use is counted where a document takes its goods from, the
 * default stock location on a site that has locations, less what committed
 * documents have still to take out of it.
 *
 * @param int[] $ids
 * @param bool  $hold  inside the save's transaction: the rows are locked and
 *                     read as they are now
 * @return array|false  product id => array(name, tracked, bundle, binned,
 *                      weight, available), an id without a product is left
 *                      out; false when the rows could not be locked
 */
function erp_make_products(array $ids, $hold = false)
{
    $ids = array_unique(array_filter(array_map('intval', $ids)));

    if (!$ids) {
        return array();
    }

    sort($ids);
    $in = implode(',', $ids);
    $closed = array();
    $places = pg_stock_has_locations();

    if ($hold) {
        // The cost rows first, by product id, then which locations are
        // closed, then the counts: the order every stock writer keeps.
        if ((erp_query("SELECT product_id FROM erp_product_costs WHERE product_id IN (" . $in . ") ORDER BY product_id FOR UPDATE") === false)
            || ($places && (($closed = pg_stock_closed_hold()) === null))
            || (erp_query("SELECT id FROM products WHERE id IN (" . $in . ") ORDER BY id FOR UPDATE") === false)
            || ($places && (erp_query("SELECT product_id FROM product_stock WHERE product_id IN (" . $in . ") ORDER BY product_id, location_id FOR UPDATE") === false))) {
            return false;
        }
    } elseif ($places) {
        $closed = pg_stock_closed_ids(pg_stock_locations());
    }

    $default = $places ? pg_stock_default_location() : 0;
    $stock = $places ? pg_stock_rows_by_product($ids) : array();
    $waiting = array_column((array) db_items("SELECT product_id, SUM(quantity) AS units FROM erp_stock_moves
        WHERE product_id IN (" . $in . ") AND direction = 'out' AND stock_wanted = 1 AND stock_applied = 0
        GROUP BY product_id"), 'units', 'product_id');
    $products = array();

    foreach ((array) db_items("SELECT id, name, short_description, inventory, inventory_quantity, weight"
        . (pg_bundles_ready() ? ', bundle' : '') . (pg_catalog_bin_ready() ? ', recycled' : '') . "
        FROM products WHERE id IN (" . $in . ") ORDER BY id") as $product) {
        $id = (int) $product['id'];
        $here = (int) $product['inventory_quantity'];

        if ($places) {
            $here = in_array($default, $closed, true) ? 0 : pg_stock_available_at($stock[$id] ?? array(), $default, $default, $here);
        }

        $products[$id] = array(
            'name' => erp_stock_count_product_name($product),
            'code' => (string) $product['name'],
            'tracked' => ((int) $product['inventory'] === 1),
            'bundle' => ((int) ($product['bundle'] ?? 0) === 1),
            'binned' => ((int) ($product['recycled'] ?? 0) === 1),
            'weight' => (float) $product['weight'],
            'available' => max(0, $here - (int) round((float) ($waiting[$id] ?? 0))),
        );
    }

    return $products;
}

/**
 * Why the lines cannot be made, the first reason with where it is. Pure but
 * for lang().
 *
 * @param array  $out       erp_make_lines() of what went in
 * @param array  $in        of what came out
 * @param array  $products  erp_make_products()
 * @param string $place     the stock location the goods are taken from, '' without locations
 * @return array|null  array(error, field: 'out' or 'in', product_id)
 */
function erp_make_lines_refusal(array $out, array $in, array $products, $place = '')
{
    $refuse = function ($field, $message, $product_id = 0) {
        return array('error' => $message, 'field' => $field, 'product_id' => $product_id);
    };

    if (!$out) {
        return $refuse('out', lang('Enter at least one product that went in.'));
    }
    if (!$in) {
        return $refuse('in', lang('Enter at least one product that came out.'));
    }
    if (count($out) + count($in) > ERP_MAKE_MAX_LINES) {
        return $refuse((count($out) > ERP_MAKE_MAX_LINES) ? 'out' : 'in',
            lang(array('string' => 'A make can carry at most {var:1} products.', 'vars' => ERP_MAKE_MAX_LINES)));
    }

    $side = array();

    foreach (array('out' => $out, 'in' => $in) as $field => $lines) {
        foreach ($lines as $line) {
            $id = (int) $line['product_id'];
            $product = $products[$id] ?? null;

            if ($product === null) {
                return $refuse($field, ($id > 0) ? lang('A product on this make could not be found.') : lang('Choose a product for every quantity.'), $id);
            }

            $name = $product['name'];

            if ($product['binned']) {
                return $refuse($field, lang(array('string' => '{var:1} is in the Recycle Bin, so it cannot be on a make.', 'vars' => $name)), $id);
            }
            if ($product['bundle']) {
                return $refuse($field, lang(array('string' => '{var:1} is a bundle: enter the products in it instead.', 'vars' => $name)), $id);
            }
            if (isset($side[$id])) {
                return $refuse($field, ($side[$id] === $field)
                    ? lang(array('string' => '{var:1} is entered twice: enter it once with the whole quantity.', 'vars' => $name))
                    : lang(array('string' => '{var:1} cannot both go in and come out of the same make.', 'vars' => $name)), $id);
            }

            $side[$id] = $field;

            if (($refusal = erp_make_quantity_refusal($line['quantity'], $name)) !== '') {
                return $refuse($field, $refusal, $id);
            }

            $quantity = erp_make_quantity($line['quantity']);

            if ($product['tracked'] && !erp_stock_whole($quantity)) {
                return $refuse($field, lang(array('string' => 'The stock of {var:1} is counted in whole units, so its quantity must be a whole number.', 'vars' => $name)), $id);
            }
            if (($field === 'out') && $product['tracked'] && ($quantity > $product['available'])) {
                $vars = array($name, erp_quantity_text($quantity), erp_quantity_text($product['available']), $place);

                return $refuse($field, ($place !== '')
                    ? lang(array('string' => 'There is not enough stock of {var:1} at {var:4}: {var:2} needed, {var:3} there.', 'vars' => $vars))
                    : lang(array('string' => 'There is not enough stock of {var:1}: {var:2} needed, {var:3} there.', 'vars' => array_slice($vars, 0, 3))), $id);
            }
        }
    }

    return null;
}

/**
 * What the cost is shared by: the saver's choice, and without one the weight
 * when every made product has one, else the quantity. Pure.
 *
 * @param string $chosen    'weight', 'quantity' or ''
 * @param array  $in        lines of what came out
 * @param array  $products  erp_make_products()
 * @return string  'weight', 'quantity', or '' for a weight that is not there
 */
function erp_make_share_by($chosen, array $in, array $products)
{
    if ($chosen === 'quantity') {
        return 'quantity';
    }

    foreach ($in as $line) {
        if ($products[(int) $line['product_id']]['weight'] <= 0) {
            return ($chosen === 'weight') ? '' : 'quantity';
        }
    }

    return 'weight';
}

/**
 * The cost shared over what came out, adding up to it exactly. Pure.
 *
 * @param int    $total
 * @param array  $in        lines with their quantity read
 * @param array  $products  erp_make_products()
 * @param string $by        erp_make_share_by()
 * @return array  the lines' keys => cost
 */
function erp_make_shares($total, array $in, array $products, $by)
{
    $weights = array();

    foreach ($in as $key => $line) {
        $weights[$key] = erp_decimal_units($line['quantity'], 4)
            * (($by === 'weight') ? erp_decimal_units($products[(int) $line['product_id']]['weight'], 4) : 1);
    }

    // erp_allocate() reads whole numbers: large ones are brought down
    // together, and none to nothing.
    $scale = max(1, ($weights ? max($weights) : 0) / 1000000000000);

    foreach ($weights as $key => $weight) {
        $weights[$key] = max(1, (int) round($weight / $scale));
    }

    return erp_allocate($total, $weights);
}

/**
 * Check a make as it was typed, and work out what it would cost.
 *
 * @param array $input  make_date (Y-m-d, today when left out), share_by
 *                      ('weight', 'quantity' or '' for the rule), note,
 *                      currency (left out, or the base one), out and in: lists
 *                      of array(product_id, quantity as typed or a number)
 * @param bool  $hold   inside the save's transaction (erp_make_products())
 * @return array  error ('' when it can be saved), field ('make_date',
 *                'share_by', 'currency', 'out', 'in' or ''), product_id, and
 *                make: make_date, share_by, note, cost_total, uncosted (names of
 *                the products used that have no cost and count as 0), out and in
 *                with product_id, product_name, quantity, cost_total, tracked,
 *                and products (erp_make_products()); null when it is refused
 */
function erp_make_check(array $input, $hold = false)
{
    $refuse = function ($field, $message, $product_id = 0) {
        return array('error' => $message, 'field' => $field, 'product_id' => $product_id, 'make' => null);
    };
    $text = function ($key) use ($input) {
        return is_scalar($input[$key] ?? '') ? trim((string) ($input[$key] ?? '')) : '?';
    };

    if (!erp_make_ready()) {
        return $refuse('', lang('Makes are not ready yet: run the software update first.'));
    }

    $date = ($text('make_date') === '') ? date('Y-m-d') : $text('make_date');

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return $refuse('make_date', lang('Please enter a valid date.'));
    }
    if (strcmp($date, date('Y-m-d')) > 0) {
        return $refuse('make_date', lang('A make cannot be dated after today.'));
    }
    if (($refusal = erp_lock_refusal($date)) !== '') {
        return $refuse('make_date', $refusal);
    }
    if (($text('currency') !== '') && (strtoupper($text('currency')) !== erp_base_currency())) {
        return $refuse('currency', lang(array('string' => 'A make is kept in {var:1} only.', 'vars' => erp_base_currency())));
    }
    if (!in_array($text('share_by'), array('', 'weight', 'quantity'), true)) {
        return $refuse('share_by', lang('Choose whether the cost is shared by weight or by quantity.'));
    }

    $sides = array('out' => erp_make_lines($input['out'] ?? array()), 'in' => erp_make_lines($input['in'] ?? array()));

    // A list past the limit is refused below without its products being read.
    $products = (count($sides['out']) + count($sides['in']) > ERP_MAKE_MAX_LINES) ? array()
        : erp_make_products(array_merge(array_column($sides['out'], 'product_id'), array_column($sides['in'], 'product_id')), $hold);

    if ($products === false) {
        return $refuse('', erp_make_db_error());
    }

    $place = pg_stock_has_locations() ? (string) pg_stock_location_name(pg_stock_default_location()) : '';

    if (($refusal = erp_make_lines_refusal($sides['out'], $sides['in'], $products, $place)) !== null) {
        return $refuse($refusal['field'], $refusal['error'], $refusal['product_id']);
    }

    $by = erp_make_share_by($text('share_by'), $sides['in'], $products);

    if ($by === '') {
        return $refuse('share_by', lang('The cost cannot be shared by weight: a product that came out has no weight. Enter its weight, or share by quantity.'));
    }

    foreach ($sides as $side => $lines) {
        foreach ($lines as $key => $line) {
            $sides[$side][$key] = array(
                'product_id' => $line['product_id'],
                'product_name' => $products[$line['product_id']]['name'],
                'product_code' => $products[$line['product_id']]['code'] ?? '',
                'quantity' => erp_make_quantity($line['quantity']),
                'cost_total' => 0,
                'tracked' => $products[$line['product_id']]['tracked'],
            );
        }
    }

    $total = 0;
    $uncosted = array();

    foreach ($sides['out'] as $key => $line) {
        // Read past erp_stock_cost(), which keeps its answer for the request.
        $average = erp_stock_cost_millionths(db_item("SELECT " . pg_stock_cost_columns('avg_cost') . "
            FROM erp_product_costs WHERE product_id = '" . (int) $line['product_id'] . "' LIMIT 1"), 'avg_cost');

        if (!erp_line_amount_fits($average / 10000, $line['quantity'])) {
            return $refuse('out', lang('The amount is too large.'), $line['product_id']);
        }
        if ($average <= 0) {
            $uncosted[] = $line['product_name'];
        }

        $sides['out'][$key]['cost_total'] = erp_stock_sale_cost($line['product_id'], $average, $line['quantity']);
        $total += $sides['out'][$key]['cost_total'];
    }

    if ($total > ERP_MAX_LINE_AMOUNT) {
        return $refuse('out', lang('The amount is too large.'));
    }

    foreach (erp_make_shares($total, $sides['in'], $products, $by) as $key => $cost) {
        $sides['in'][$key]['cost_total'] = $cost;
    }

    return array('error' => '', 'field' => '', 'product_id' => 0, 'make' => array(
        'make_date' => $date,
        'share_by' => $by,
        'note' => mb_substr(is_scalar($input['note'] ?? '') ? trim((string) ($input['note'] ?? '')) : '', 0, 255),
        'cost_total' => $total,
        'uncosted' => $uncosted,
        'out' => $sides['out'],
        'in' => $sides['in'],
        'products' => $products,
    ));
}

/**
 * Why a write failed, in words an operator can act on.
 *
 * @return string
 */
function erp_make_db_error()
{
    // 1205: the wait for a lock ran out. 1213: chosen to end a circle of waits.
    if (in_array(mysqli_errno(db::$con), array(1205, 1213), true)) {
        return erp_make_busy_text();
    }

    $error = erp_db_error();

    return ($error !== '') ? $error : lang('The make could not be saved.');
}

/**
 * The answer when another entry holds the products for too long.
 *
 * @return string
 */
function erp_make_busy_text()
{
    return lang('Another entry for the same products is still being saved; try again in a moment.');
}

/**
 * Run one make's work while no other make is being saved or undone, until its
 * stock counts have changed too.
 *
 * GET_LOCK names belong to the whole database server, hence the database.
 *
 * @param callable $work  returns array(success, error, …)
 * @return array  what $work returned
 */
function erp_make_alone($work)
{
    $lock = "CONCAT('pg_erp_make_', MD5(DATABASE()))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", " . (int) ERP_MAKE_WAIT . ")") !== 1) {
        return array('success' => false, 'error' => erp_make_busy_text());
    }

    try {
        erp_make_apply_counts();
        $done = call_user_func($work);

        if ($done['success']) {
            erp_make_apply_counts();
        }

        return $done;
    } finally {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * Change the counts of every committed move; one pass takes a limited number.
 *
 * @return void
 */
function erp_make_apply_counts()
{
    while (erp_stock_apply_pending() > 0) {
        continue;
    }
}

/**
 * Write an item and its move.
 *
 * @param int    $make_id
 * @param string $side     'out' or 'in'
 * @param array  $line     product_id, product_name, quantity, cost_total, tracked
 * @param int    $sort
 * @param string $date
 * @param int    $user_id
 * @return array|false  the move: id, cost_total; false when it was not written
 */
function erp_make_item_write($make_id, $side, array $line, $sort, $date, $user_id)
{
    if (erp_query("INSERT INTO erp_make_items SET
            make_id = '" . (int) $make_id . "',
            product_id = '" . (int) $line['product_id'] . "',
            direction = '" . (($side === 'in') ? 'in' : 'out') . "',
            product_name = '" . escape(mb_substr((string) $line['product_name'], 0, 255)) . "',
            quantity = '" . number_format($line['quantity'], 4, '.', '') . "',
            cost_total = '" . (int) $line['cost_total'] . "',
            sort = '" . (int) $sort . "'") === false) {
        return false;
    }

    $item_id = (int) mysqli_insert_id(db::$con);

    if (!erp_stock_record(array(
        'product_id' => (int) $line['product_id'],
        'invoice_id' => 0,
        'line_id' => $item_id,
        'kind' => ($side === 'in') ? 'make_in' : 'make_out',
        'direction' => ($side === 'in') ? 'in' : 'out',
        'quantity' => $line['quantity'],
        // What goes in leaves at the average the ledger holds now.
        'cost_total' => ($side === 'in') ? (int) $line['cost_total'] : null,
        'stock_wanted' => $line['tracked'] && erp_stock_documents_on(),
        'doc_date' => $date,
        'created_by' => (int) $user_id,
    ))) {
        return false;
    }

    // erp_stock_record() also says true for a move it left out.
    $move = db_item("SELECT id, cost_total FROM erp_stock_moves
        WHERE kind = 'make_" . (($side === 'in') ? 'in' : 'out') . "' AND line_id = '" . $item_id . "' AND product_id = '" . (int) $line['product_id'] . "' LIMIT 1");

    if (!is_array($move) || (((int) $move['cost_total'] !== (int) $line['cost_total'])
        && (erp_query("UPDATE erp_make_items SET cost_total = '" . (int) $move['cost_total'] . "' WHERE id = '" . $item_id . "'") === false))) {
        return false;
    }

    return array('id' => (int) $move['id'], 'cost_total' => (int) $move['cost_total']);
}

/**
 * Save a make. Not called inside another ERP transaction: the counts change
 * after the commit.
 *
 * @param array $input    erp_make_check()
 * @param int   $user_id
 * @return array  success, error, field, product_id, id, and short: products the
 *                stock gave fewer units of than the make used, because they were
 *                sold in the same moment (erp_stock_shortage_rows())
 */
function erp_make_save(array $input, $user_id = 0)
{
    $answer = function ($error, $field = '', $product_id = 0) {
        return array('success' => false, 'error' => $error, 'field' => $field, 'product_id' => $product_id, 'id' => 0, 'short' => array());
    };
    $checked = erp_make_check($input);

    if ($checked['error'] !== '') {
        return $answer($checked['error'], $checked['field'], $checked['product_id']);
    }

    $used = array();
    $saved = erp_make_alone(function () use ($input, $user_id, $answer, &$used) {
        if (!erp_tx_begin()) {
            return $answer(erp_tx_error());
        }

        // Read again under the locks: another entry may have used the goods.
        $checked = erp_make_check($input, true);
        $make = $checked['make'];

        if ($make === null) {
            erp_tx_rollback();

            return $answer($checked['error'], $checked['field'], $checked['product_id']);
        }

        $fail = function () use ($answer) {
            $error = erp_make_db_error();
            erp_tx_rollback();

            return $answer($error);
        };

        if (erp_query("INSERT INTO erp_makes SET
                make_date = '" . escape($make['make_date']) . "',
                share_by = '" . escape($make['share_by']) . "',
                note = '" . escape($make['note']) . "',
                created_by = '" . (int) $user_id . "',
                created_at = '" . time() . "'") === false) {
            return $fail();
        }

        $make_id = (int) mysqli_insert_id(db::$con);
        $sort = 0;
        $total = 0;

        foreach ($make['out'] as $line) {
            if (($move = erp_make_item_write($make_id, 'out', $line, ++$sort, $make['make_date'], $user_id)) === false) {
                return $fail();
            }

            $total += $move['cost_total'];
            $used[] = array('id' => $move['id'], 'product_id' => $line['product_id'], 'product_name' => $line['product_name'], 'product_sku' => '');
        }

        // The sum is what the moves took, not what the check worked out.
        $shares = erp_make_shares($total, $make['in'], $make['products'], $make['share_by']);

        foreach ($make['in'] as $key => $line) {
            if (erp_make_item_write($make_id, 'in', array('cost_total' => $shares[$key]) + $line, ++$sort, $make['make_date'], $user_id) === false) {
                return $fail();
            }
        }

        erp_event_make($make_id, 'erp.make.created');

        if (!erp_tx_commit()) {
            return $fail();
        }

        return array('success' => true, 'id' => $make_id) + $answer('');
    }) + $answer('');

    if ($saved['success']) {
        $saved['short'] = erp_stock_shortage_rows($used, erp_stock_changed(array_column($used, 'id')));
    }

    return $saved;
}

/**
 * What one unit of a make's product cost. Pure.
 *
 * @param int   $cost_total
 * @param float $quantity
 * @return string  an exact price
 */
function erp_make_unit_cost($cost_total, $quantity)
{
    return erp_price_from_units(($quantity > 0) ? erp_stock_cost_kept((int) $cost_total * 10000 / $quantity) : 0, 6);
}

/**
 * The makes that stock movements belong to.
 *
 * An invoice line can have the number of a make's item, so the caller hands
 * in the line_id of moves of the kinds make_out, make_in and make_undo only.
 *
 * @param int[] $item_ids  erp_stock_moves.line_id
 * @return array  item id => array(id, number ("Make 12"))
 */
function erp_makes_of_items(array $item_ids)
{
    $item_ids = array_unique(array_filter(array_map('intval', $item_ids)));
    $makes = array();

    if (!$item_ids || !erp_make_ready()) {
        return $makes;
    }

    foreach ((array) db_items("SELECT id, make_id FROM erp_make_items WHERE id IN (" . implode(',', $item_ids) . ")") as $item) {
        $makes[(int) $item['id']] = array('id' => (int) $item['make_id'], 'number' => erp_make_number($item['make_id']));
    }

    return $makes;
}

/**
 * The name of a make.
 *
 * @param int $id
 * @return string
 */
function erp_make_number($id)
{
    return lang(array('string' => 'Make {var:1}', 'vars' => (int) $id));
}

/**
 * Makes with their products, which are read once for all of them.
 *
 * @param array $makes  erp_makes rows
 * @return array  as erp_make() gives each, in the same order
 */
function erp_makes_filled(array $makes)
{
    $filled = array();

    foreach ($makes as $make) {
        $filled[(int) $make['id']] = array('id' => (int) $make['id'], 'number' => erp_make_number($make['id']), 'currency' => erp_base_currency(),
            'cost_total' => 0, 'out' => array(), 'in' => array()) + $make;
    }

    foreach ($filled ? (array) db_items("SELECT i.id, i.make_id, i.product_id, i.direction, i.product_name, p.name AS product_code, i.quantity, i.cost_total
        FROM erp_make_items i LEFT JOIN products p ON p.id = i.product_id
        WHERE i.make_id IN (" . implode(',', array_keys($filled)) . ") ORDER BY i.make_id, i.sort, i.id") : array() as $item) {
        $side = ((string) $item['direction'] === 'in') ? 'in' : 'out';
        $cost = (int) $item['cost_total'];
        $quantity = (float) $item['quantity'];
        $filled[(int) $item['make_id']][$side][] = array(
            'id' => (int) $item['id'],
            'product_id' => (int) $item['product_id'],
            'product_name' => (string) $item['product_name'],
            'product_code' => (string) $item['product_code'],
            'quantity' => $quantity,
            'cost_total' => $cost,
            'unit_cost' => erp_make_unit_cost($cost, $quantity),
        );
        $filled[(int) $item['make_id']]['cost_total'] += ($side === 'in') ? $cost : 0;
    }

    return array_values($filled);
}

/**
 * A make with its products.
 *
 * @param int $id
 * @return array|null  the erp_makes row and number ("Make 12"), currency,
 *                     cost_total (what the made goods cost together), out and
 *                     in: erp_make_items rows with quantity as a number and
 *                     unit_cost, an exact price
 */
function erp_make($id)
{
    if (!erp_make_ready() || !is_array($make = db_item("SELECT * FROM erp_makes WHERE id = '" . (int) $id . "' LIMIT 1"))) {
        return null;
    }

    return erp_makes_filled(array($make))[0];
}

/**
 * Why a make cannot be undone, or ''. It is judged by its own date.
 *
 * @param array|null $make    erp_makes row
 * @param string     $reason  what was typed; null leaves it out, for a screen
 *                            that has not asked for it yet
 * @return string
 */
function erp_make_undo_refusal($make, $reason = null)
{
    if (!is_array($make)) {
        return lang('The make could not be found.');
    }
    if ((string) $make['status'] === 'cancelled') {
        return lang('That make has already been undone.');
    }
    if (($refusal = erp_lock_refusal((string) $make['make_date'])) !== '') {
        return $refusal;
    }

    return (($reason !== null) && (trim((string) $reason) === '')) ? lang('The reason is required.') : '';
}

/**
 * Undo a make: every move is turned round at its own cost, and the count gets
 * back no more than each one changed. Goods sold since keep the cost they
 * took. Not called inside another ERP transaction.
 *
 * @param int    $id
 * @param string $reason
 * @param int    $user_id
 * @return array  success, error and short: the made goods the stock no longer
 *                held all of (erp_stock_shortage_rows())
 */
function erp_make_undo($id, $reason, $user_id = 0)
{
    $reason = trim((string) $reason);

    if (($refusal = erp_make_undo_refusal(erp_make($id), $reason)) !== '') {
        return array('success' => false, 'error' => $refusal, 'short' => array());
    }

    $undone = erp_make_alone(function () use ($id, $reason, $user_id) {
        if (!erp_tx_begin()) {
            return array('success' => false, 'error' => erp_tx_error());
        }

        $fail = function ($error = '') {
            $error = ($error !== '') ? $error : erp_make_db_error();
            erp_tx_rollback();

            return array('success' => false, 'error' => $error);
        };

        // The answer '' of a missing row is no array, so it reads as not found.
        $make = db_item("SELECT id, make_date, status FROM erp_makes WHERE id = '" . (int) $id . "' LIMIT 1 FOR UPDATE");

        if (($refusal = erp_make_undo_refusal($make, $reason)) !== '') {
            return $fail($refusal);
        }

        if (erp_make_products((array) db_values("SELECT product_id FROM erp_make_items WHERE make_id = '" . (int) $make['id'] . "'"), true) === false) {
            return $fail();
        }

        foreach ((array) db_items("SELECT m.* FROM erp_stock_moves m
            INNER JOIN erp_make_items i ON i.id = m.line_id AND i.make_id = '" . (int) $make['id'] . "'
            WHERE m.kind IN ('make_out', 'make_in')
              AND NOT EXISTS (SELECT 1 FROM erp_stock_moves r WHERE r.reverses_id = m.id)
            ORDER BY m.id") as $move) {
            if (!erp_stock_record(array(
                'product_id' => (int) $move['product_id'],
                'invoice_id' => 0,
                'line_id' => (int) $move['line_id'],
                'kind' => 'make_undo',
                'direction' => ((string) $move['direction'] === 'in') ? 'out' : 'in',
                'quantity' => (float) $move['quantity'],
                'cost_total' => (int) $move['cost_total'],
                'unit_cost' => erp_price_exact($move, 'unit_cost'),
                'stock_wanted' => ((int) $move['stock_wanted'] === 1),
                'reverses_id' => (int) $move['id'],
                'doc_date' => date('Y-m-d'),
                'created_by' => (int) $user_id,
            ))) {
                return $fail();
            }
        }

        if (erp_query("UPDATE erp_makes SET
                status = 'cancelled',
                cancel_reason = '" . escape(mb_substr($reason, 0, 255)) . "',
                cancelled_by = '" . (int) $user_id . "',
                cancelled_at = '" . time() . "'
            WHERE id = '" . (int) $make['id'] . "'") === false) {
            return $fail();
        }

        erp_event_make((int) $make['id'], 'erp.make.cancelled');

        if (!erp_tx_commit()) {
            return $fail();
        }

        return array('success' => true, 'error' => '');
    }) + array('short' => array());

    if ($undone['success']) {
        $taken = (array) db_items("SELECT m.id, m.product_id, i.product_name, '' AS product_sku
            FROM erp_stock_moves m
            INNER JOIN erp_make_items i ON i.id = m.line_id AND i.make_id = '" . (int) $id . "'
            WHERE m.kind = 'make_undo' AND m.direction = 'out'
            ORDER BY m.id");
        $undone['short'] = erp_stock_shortage_rows($taken, erp_stock_changed(array_column($taken, 'id')));
    }

    return $undone;
}
