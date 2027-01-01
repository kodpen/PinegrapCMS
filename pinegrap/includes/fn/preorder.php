<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pre-order of a product (2026.11.0, 11.0.151): products.preorder (0/1) and
 * products.preorder_date, the day the stock is expected and the order ships
 * from. A pre-order product is sold before its stock arrives on the back
 * order path: the product screen turns products.backorder on with it, so
 * every stock gate of the cart and checkout lets it through unchanged and no
 * totals code knows about pre-orders.
 *
 * A pre-order is running while the flag is set, the date is after today and
 * the product has no stock in hand (a tracked product with a quantity above
 * zero ships now). While it runs the catalog widgets, the cart line and the
 * order mails say "Pre-order, ships from <date>", or "available from" for what
 * is not shipped (pg_preorder_text()), and a requested arrival
 * date of the checkout may not fall before the date. The general job clears
 * the flag once the date has come or the stock is in; the back order switch
 * stays as it is.
 *
 * A bundle ships when its last product does: beside a pre-order of its own it
 * takes the latest pre-order date still to come among its products, read
 * live as preorder_parts_date (pg_preorder_parts_date_sql()), so a product
 * put on pre-order later moves the bundle too. A placed line keeps its date.
 *
 * products.preorder_limit (11.0.366) is how many may be pre-ordered; NULL is
 * no limit. What is sold is counted from the placed lines that keep their
 * pre-order date (pg_preorder_sold_sql()), never stored, and
 * pg_preorder_left_now() says how many are left: the catalogue, the adds, the
 * cart, the counter sale, the API and the stock hold a submit places before
 * the payment all ask it. A bundle draws on the limits of its products too.
 *
 * Every reader asks pg_product_preorder_ready() first: files land before
 * the upgrade adds the columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once __DIR__ . '/preorder_access.php';

/** Rows one pass of the general job clears at most. */
define('PG_PREORDER_END_ROWS', 500);

/** Days before its product's day an advance order may have been placed. */
define('PG_PREORDER_ORDER_DAYS', 365);

/** Seconds pg_preorder_out_lately() gives a request the answer it had. */
define('PG_PREORDER_OUT_SECONDS', 60);

/**
 * Whether the upgrade has added both columns.
 *
 * @return bool
 */
function pg_product_preorder_ready()
{
    return function_exists('pg_schema_has')
        && pg_schema_has('products', 'preorder')
        && pg_schema_has('products', 'preorder_date');
}

/**
 * Whether the upgrade has added products.preorder_limit (11.0.366) and the
 * line's own date the sold units are counted by.
 *
 * @return bool
 */
function pg_preorder_limit_ready()
{
    return pg_product_preorder_ready() && pg_order_item_preorder_ready() && pg_schema_has('products', 'preorder_limit');
}

/**
 * The columns for a SELECT on the products table (or its alias), with a
 * comma in front: the product's two, preorder_ships and, once there are
 * bundles, preorder_parts_date. Before the upgrade the same names with "no
 * pre-order", so a reader needs no second branch.
 *
 * @param  string    $table   The products table's name or alias in the query.
 * @param  bool      $ready   pg_product_preorder_ready()
 * @param  bool|null $bundles null reads pg_bundles_ready()
 * @param  bool|null $limits  null reads pg_preorder_limit_ready(); with it come
 *                            preorder_limit and preorder_product_id, which
 *                            pg_preorder_full() reads
 * @return string
 */
function pg_preorder_select_sql($table, $ready, $bundles = null, $limits = null)
{
    $table = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $table));

    if (!$ready || ($table === '')) {
        return ', 0 AS preorder, NULL AS preorder_date';
    }

    $bundles = ($bundles === null) ? pg_bundles_ready() : $bundles;
    $limits = ($limits === null) ? pg_preorder_limit_ready() : $limits;

    return ', ' . $table . '.preorder, ' . $table . '.preorder_date, ' . pg_preorder_ships_sql($table, $bundles) . ' AS preorder_ships'
        . ($bundles ? ', ' . $table . '.bundle AS preorder_set' : '') . ($limits ? ', ' . $table . '.preorder_limit, ' . $table . '.id AS preorder_product_id' : '') . ($bundles ? ', ' . pg_preorder_parts_date_sql($table) . ' AS preorder_parts_date' : '');
}

/**
 * Whether a product is shipped, 1 or 0, as an SQL expression over a products
 * row: the product itself or, for a bundle, a product in it. A part's counted
 * stock makes no goods of it here, as it does on the picking list: a course
 * sold by the seat has one too. A product that is gone counts as shipped.
 *
 * @param  string    $table   The products table's name or alias in the query.
 * @param  bool|null $bundles null reads pg_bundles_ready()
 * @return string
 */
function pg_preorder_ships_sql($table, $bundles = null)
{
    $bundles = ($bundles === null) ? pg_bundles_ready() : $bundles;

    return "CASE WHEN COALESCE(" . $table . ".shippable, 1) <> 0" . ($bundles ? "
            OR (" . $table . ".bundle = 1 AND EXISTS (SELECT 1 FROM product_bundle_items
                INNER JOIN products AS shipped_part ON shipped_part.id = product_bundle_items.product_id
                WHERE product_bundle_items.bundle_id = " . $table . ".id AND shipped_part.shippable <> 0))" : '') . " THEN 1 ELSE 0 END";
}

/**
 * The latest day a product inside a bundle ships from, as an SQL expression
 * over a products row; NULL for a plain product, and for a bundle that cannot
 * be sold now (sold out, no back orders): nobody can order it for that day.
 * A product with stock in hand ships now, as pg_preorder_active() reads it.
 * The latest date of all is still to come whenever any is, so the reader
 * compares it with today.
 *
 * @param  string $table The products table's name or alias in the query.
 * @return string
 */
function pg_preorder_parts_date_sql($table)
{
    return "IF(" . $table . ".bundle = 1 AND (" . $table . ".inventory = 0 OR " . pg_stock_web_sql($table, 'public') . " > 0 OR " . $table . ".backorder = 1),
            (SELECT MAX(bundle_part.preorder_date)
            FROM product_bundle_items
            INNER JOIN products AS bundle_part ON bundle_part.id = product_bundle_items.product_id
            WHERE product_bundle_items.bundle_id = " . $table . ".id AND bundle_part.preorder = 1
                AND NOT (bundle_part.inventory = 1 AND " . pg_stock_web_sql('bundle_part', 'public') . " > 0)), NULL)";
}

/**
 * A stored product's row for the readers below.
 *
 * @param  int $product_id
 * @return array empty before the upgrade and for no product
 */
function pg_preorder_product_row($product_id)
{
    if (((int) $product_id <= 0) || !pg_product_preorder_ready()) {
        return array();
    }

    $row = db_item("SELECT products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true) . "
        FROM products WHERE products.id = '" . (int) $product_id . "' LIMIT 1");

    return is_array($row) ? $row : array();
}

/**
 * A pre-order date as typed or stored, made ready to store: '' for none, the
 * date as YYYY-MM-DD for a real day, false for anything else. The product
 * screen's date box and the API send ISO; MySQL's zero date is none.
 *
 * @param  mixed $value
 * @return string|false
 */
function pg_preorder_date_parse($value)
{
    if ($value === null) {
        return '';
    }

    if (!is_string($value)) {
        return false;
    }

    $value = trim($value);

    if (($value === '') || ($value === '0000-00-00')) {
        return '';
    }

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $part) !== 1) {
        return false;
    }

    if (!checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return false;
    }

    return $value;
}

/**
 * What is wrong with a pre-order as posted, as an English sentence for
 * lang(), or '' when it can be stored. Turned on, it needs a date after
 * today, and its limit is empty or a whole number; turned off, neither is
 * read.
 *
 * @param  bool   $on
 * @param  mixed  $date
 * @param  string $today YYYY-MM-DD in the site's time zone.
 * @param  mixed  $limit How many may be pre-ordered; null or '' for no limit.
 * @return string
 */
function pg_preorder_problem($on, $date, $today, $limit = null)
{
    if (!$on) {
        return '';
    }

    $date = pg_preorder_date_parse($date);

    if ($date === false) {
        return 'The pre-order date is not a valid date.';
    }

    if ($date === '') {
        return 'A pre-order needs the date the stock is expected.';
    }

    if ($date <= (string) $today) {
        return 'The pre-order date must be after today.';
    }

    if (pg_preorder_limit_parse($limit) === false) {
        return 'The pre-order limit must be a whole number of at least 1; leave it empty for no limit.';
    }

    return '';
}

/**
 * A pre-order limit as typed or sent: null for none (empty), the number when
 * it is a whole number of at least 1, false for anything else.
 *
 * @param  mixed $value
 * @return int|null|false
 */
function pg_preorder_limit_parse($value)
{
    if ($value === null) {
        return null;
    }

    if (!is_string($value) && !is_int($value)) {
        return false;
    }

    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    return ((preg_match('/^[0-9]{1,9}$/', $value) === 1) && ((int) $value >= 1)) ? (int) $value : false;
}

/**
 * The columns the product screen stores from its form. Turning pre-order on
 * turns the back order on with it: that is the path that sells the product
 * before its stock arrives. A date that cannot be read is never stored;
 * pg_preorder_problem() refused the form before this runs. The limit goes
 * with the pre-order: off clears it, a form without the box leaves it alone.
 *
 * @param  array     $post
 * @param  bool|null $limits null reads pg_preorder_limit_ready()
 * @return array
 */
function pg_preorder_from_post($post, $limits = null)
{
    $limits = ($limits === null) ? pg_preorder_limit_ready() : $limits;
    $on = !empty($post['preorder']);
    $date = pg_preorder_date_parse(isset($post['preorder_date']) ? $post['preorder_date'] : '');

    if (!$on || ($date === false) || ($date === '')) {
        return array('preorder' => 0, 'preorder_date' => null) + ($limits ? array('preorder_limit' => null) : array());
    }

    $columns = array('preorder' => 1, 'preorder_date' => $date, 'backorder' => 1);

    if ($limits && array_key_exists('preorder_limit', $post)) {
        $limit = pg_preorder_limit_parse($post['preorder_limit']);

        if ($limit !== false) {
            $columns['preorder_limit'] = $limit;
        }
    }

    return $columns;
}

/**
 * Whether a product row is on a pre-order of its own now: the flag is set, its date is
 * after today and no stock is in hand. The row needs preorder and
 * preorder_date; inventory and inventory_quantity are read when present.
 *
 * @param  array  $product
 * @param  string $today YYYY-MM-DD in the site's time zone.
 * @return bool
 */
function pg_preorder_active($product, $today)
{
    if (!is_array($product) || empty($product['preorder'])) {
        return false;
    }

    $date = pg_preorder_date_parse(isset($product['preorder_date']) ? (string) $product['preorder_date'] : '');

    if (($date === false) || ($date === '') || ($date <= (string) $today)) {
        return false;
    }

    if (!empty($product['inventory']) && isset($product['inventory_quantity']) && ((int) $product['inventory_quantity'] > 0)) {
        return false;
    }

    return true;
}

/**
 * The day a product row ships from, or '' when it ships now: its running
 * pre-order's date or, for a bundle, the latest of its products' dates still
 * to come (preorder_parts_date) when that is later. Every reader asks here.
 *
 * @param  array  $product
 * @param  string $today
 * @return string YYYY-MM-DD or ''
 */
function pg_preorder_active_date($product, $today)
{
    $own = pg_preorder_active($product, $today) ? (string) $product['preorder_date'] : '';
    $parts = pg_preorder_date_parse(is_array($product) ? (string) ($product['preorder_parts_date'] ?? '') : '');

    return (($parts !== false) && ($parts > (string) $today)) ? max($own, $parts) : $own;
}

/**
 * The moment a pre-order's day begins, as the shopping feed's
 * availability_date and the product page's availabilityStarts give it: ISO
 * 8601 at 00:00 in the site's time zone.
 *
 * @param  string $date YYYY-MM-DD
 * @return string
 */
function pg_preorder_moment($date)
{
    return date('Y-m-d\TH:iO', (int) strtotime((string) $date));
}

/**
 * The site's today as YYYY-MM-DD (PHP runs in the site's time zone).
 *
 * @return string
 */
function pg_preorder_today()
{
    return date('Y-m-d');
}

/**
 * A pre-order date as the site, or the language of the page, prints dates.
 *
 * @param  string $date YYYY-MM-DD
 * @return string
 */
function pg_preorder_date_text($date)
{
    if (function_exists('prepare_form_data_for_output')) {
        return function_exists('pg_tr_day_text') ? pg_tr_day_text($date) : (string) prepare_form_data_for_output($date, 'date', false);
    }

    return (string) $date;
}

/**
 * Whether the product of a row is shipped, as pg_preorder_ships_sql() read it.
 * A row without the answer is a fault of its caller: no sentence is guessed.
 *
 * @param  array $row preorder_ships
 * @return bool
 */
function pg_preorder_ships($row)
{
    if (!isset($row['preorder_ships'])) {
        throw new InvalidArgumentException('A pre-order row needs preorder_ships (pg_preorder_ships_sql()).');
    }

    return (int) $row['preorder_ships'] !== 0;
}

/**
 * What every place says of a running pre-order: the day it ships from or, for
 * what is not shipped (a file, a course, a ticket, a service), the day it is
 * available. Plain text.
 *
 * @param  string   $date  YYYY-MM-DD
 * @param  bool     $ships pg_preorder_ships()
 * @param  int|null $units how many of a line wait for it; null for all
 * @return string
 */
function pg_preorder_text($date, $ships, $units = null)
{
    $day = pg_preorder_date_text($date);

    if ($units !== null) {
        return $ships
            ? (string) lang(array('string' => '{var:1} on pre-order, ships from {var:2}', 'vars' => array($units, $day)))
            : (string) lang(array('string' => '{var:1} on pre-order, available from {var:2}', 'vars' => array($units, $day)));
    }

    return $ships
        ? (string) lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array($day)))
        : (string) lang(array('string' => 'Pre-order, available from {var:1}', 'vars' => array($day)));
}

/**
 * pg_preorder_text() for a product row whose pre-order runs, else ''. Plain
 * text: escape it where it goes into HTML.
 *
 * @param  array  $product
 * @param  string $today
 * @return string
 */
function pg_preorder_label($product, $today)
{
    $date = pg_preorder_active_date($product, $today);

    return ($date === '') ? '' : pg_preorder_text($date, pg_preorder_ships($product));
}

/**
 * The catalog widgets' pre-order tokens of a product row, next to the
 * __out_of_stock family: __preorder ('1' or '0'), __preorder_date (the date
 * as the site prints it) and __preorder_label; both texts '' when none runs.
 * Once its limit is reached the label says the pre-order is full.
 *
 * @param  array  $product
 * @param  string $today
 * @return array
 */
function pg_preorder_tokens($product, $today)
{
    $date = pg_preorder_active_date($product, $today);

    return array(
        '__preorder'       => ($date !== '') ? '1' : '0',
        '__preorder_date'  => ($date !== '') ? pg_preorder_date_text($date) : '',
        '__preorder_label' => pg_preorder_full($product, $today) ? pg_preorder_full_label() : pg_preorder_label($product, $today),
    );
}

/**
 * pg_preorder_tokens() under the names a product page's bound elements read
 * (data-pg-bind drops the leading underscores): the variant chooser's
 * payload and the get_product answer carry them, so picking another variant
 * draws that variant's note, or clears the one drawn.
 *
 * @param  array  $product
 * @param  string $today
 * @return array preorder, preorder_date, preorder_label
 */
function pg_preorder_variant_fields($product, $today)
{
    $fields = array();

    foreach (pg_preorder_tokens($product, $today) as $token => $value) {
        $fields[substr($token, 2)] = $value;
    }

    return $fields;
}

/**
 * The earliest day a requested arrival date may take for an order: the
 * latest running pre-order date among its products, or '' when none of them
 * is on pre-order.
 *
 * @param  array  $products Product rows (preorder, preorder_date, inventory, inventory_quantity).
 * @param  string $today
 * @return string YYYY-MM-DD or ''
 */
function pg_preorder_earliest_arrival($products, $today)
{
    $latest = '';

    foreach ((array) $products as $product) {
        $date = pg_preorder_active_date($product, $today);

        if ($date > $latest) {
            $latest = $date;
        }
    }

    return $latest;
}

/**
 * The query of the pre-order products on an order's lines; with a recipient,
 * only that recipient's lines: the shipping methods are asked for per
 * recipient, and another recipient's pre-order does not bind their date.
 *
 * @param  int    $order_id
 * @param  int    $ship_to_id 0 for every line.
 * @param  string $active     pg_order_item_active_sql('order_items') or ''.
 * @param  bool|null $bundles null reads pg_bundles_ready()
 * @return string
 */
function pg_preorder_order_lines_sql($order_id, $ship_to_id, $active, $bundles = null)
{
    $ship_to_id = (int) $ship_to_id;
    $bundles = ($bundles === null) ? pg_bundles_ready() : $bundles;

    return "SELECT products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true, $bundles) . "
        FROM order_items
        JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . (int) $order_id . "' AND " . ($bundles ? '(products.preorder = 1 OR products.bundle = 1)' : 'products.preorder = 1')
        . (($ship_to_id > 0) ? " AND order_items.ship_to_id = '" . $ship_to_id . "'" : '')
        . $active;
}

/**
 * pg_preorder_earliest_arrival() for the products of an order's active
 * lines, read in one query; with a recipient, of that recipient's lines.
 *
 * @param  int $order_id
 * @param  int $ship_to_id 0 for every line.
 * @return string YYYY-MM-DD or ''
 */
function pg_preorder_order_earliest_arrival($order_id, $ship_to_id = 0)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_product_preorder_ready()) {
        return '';
    }

    $active = function_exists('pg_order_item_active_sql') ? pg_order_item_active_sql('order_items') : '';

    $products = db_items(pg_preorder_order_lines_sql($order_id, $ship_to_id, $active));

    return pg_preorder_earliest_arrival(is_array($products) ? $products : array(), pg_preorder_today());
}

/**
 * The days the goods of an address are there, from its lines' products: the
 * first and the last of them. '' stands for now, so an address with one line
 * that ships now has no first day. Pure.
 *
 * @param  array  $products pg_preorder_address_days() rows
 * @param  string $today
 * @return array first, last: YYYY-MM-DD or ''
 */
function pg_preorder_days_of(array $products, $today)
{
    $days = array_map(function ($product) use ($today) {
        return pg_preorder_active_date($product, $today);
    }, $products);

    return $days ? array('first' => min($days), 'last' => max($days)) : array('first' => '', 'last' => '');
}

/**
 * pg_preorder_days_of() for an address of a cart, or of an order being placed
 * whose lines have not taken stock yet: it goes by the stock that is left, so
 * after them the buyer of the last piece would wait for the pre-order's day.
 *
 * @param  int $ship_to_id
 * @return array first, last: YYYY-MM-DD or ''
 */
function pg_preorder_address_days($ship_to_id)
{
    if (((int) $ship_to_id <= 0) || !pg_product_preorder_ready()) {
        return pg_preorder_days_of(array(), '');
    }

    return pg_preorder_days_of((array) db_items(
        "SELECT products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true) . "
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE order_items.ship_to_id = '" . (int) $ship_to_id . "'" . pg_order_item_active_sql()), pg_preorder_today());
}

/**
 * The note the arrival date check answers when a requested date falls
 * before the order's pre-order date, or '' when the date can be used.
 *
 * @param  string $date     The requested arrival date, YYYY-MM-DD.
 * @param  string $earliest pg_preorder_earliest_arrival()
 * @return string English sentence for lang(), {var:1} the date.
 */
function pg_preorder_arrival_problem($date, $earliest)
{
    $date = pg_preorder_date_parse($date);

    if (($date === false) || ($date === '') || ((string) $earliest === '')) {
        return '';
    }

    return ($date < (string) $earliest) ? 'This order holds a pre-order that ships from {var:1}; choose that day or a later one.' : '';
}

/**
 * The statement the general job runs to end pre-orders: the date has come
 * or the stock is in. The flag and the limit are cleared, the date and the
 * back order stay.
 *
 * @param  string    $today
 * @param  int       $limit  rows at most
 * @param  bool|null $limits null reads pg_preorder_limit_ready()
 * @return string
 */
function pg_preorder_end_sql($today, $limit, $limits = null)
{
    $today = pg_preorder_date_parse((string) $today);

    if (($today === false) || ($today === '')) {
        $today = '1970-01-01';
    }

    $limits = ($limits === null) ? pg_preorder_limit_ready() : $limits;

    return "UPDATE products SET preorder = 0" . ($limits ? ', preorder_limit = NULL' : '') . "
        WHERE preorder = 1
        AND (preorder_date IS NULL OR preorder_date <= '" . $today . "'
            OR (inventory = 1 AND " . pg_stock_web_sql('products', 'public') . " > 0))
        LIMIT " . max(1, (int) $limit);
}

/**
 * Once an hour from job.php: clear the flag of every pre-order whose date
 * has come or whose stock is in. Readers already stop showing an ended
 * pre-order on their own; this keeps the flag true for the API, exports and
 * the product screen. The files sold on those pre-orders open here too
 * (pg_preorder_files_open()). A tick between passes reads one small file.
 *
 * @return int Products whose pre-order ended.
 */
function pg_preorder_end_hourly()
{
    if (!pg_product_preorder_ready()) {
        return 0;
    }

    $path = PG_FUNCTIONS_DIR . '/data/temp/preorder_ended.txt';
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;
    $now = time();

    if (($now - $last) < 3600) {
        return 0;
    }

    @file_put_contents($path, (string) $now, LOCK_EX);

    db(pg_preorder_end_sql(pg_preorder_today(), PG_PREORDER_END_ROWS));

    $ended = max(0, (int) mysqli_affected_rows(db::$con));

    // The files of what is out open now.
    $after = 0;

    do {
        $after = pg_preorder_files_open(0, $after);
    } while (($after > 0) && ((time() - $now) < PG_PREORDER_OPEN_SECONDS));

    // More are left than this pass had time for: the next minute goes on.
    if ($after > 0) {
        @unlink($path);
    }

    return $ended;
}

/**
 * Whether the upgrade has added order_items.preorder_date (11.0.313), the
 * pre-order ship date an order line was sold with.
 *
 * @return bool
 */
function pg_order_item_preorder_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('order_items', 'preorder_date');
}

/**
 * The line's stored pre-order date for a SELECT on order_items (or its
 * alias), with a comma in front, as line_preorder_date; NULL before the
 * upgrade.
 *
 * @param  string $table The order_items table's name or alias in the query.
 * @param  bool   $ready pg_order_item_preorder_ready()
 * @return string
 */
function pg_preorder_line_select_sql($table, $ready)
{
    $table = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $table));

    if (!$ready || ($table === '')) {
        return ', NULL AS line_preorder_date';
    }

    return ', ' . $table . '.preorder_date AS line_preorder_date';
}

/**
 * The date an order line stores when it is placed: the day its product ships
 * from (pg_preorder_active_date()), read before the sale takes stock, or ''
 * (NULL) when the product ships from stock.
 *
 * @param  array  $product pg_preorder_product_row()
 * @param  string $today
 * @return string YYYY-MM-DD or ''
 */
function pg_preorder_line_date($product, $today)
{
    return pg_preorder_active_date($product, $today);
}

/**
 * The pre-order note of a placed order's line (pg_preorder_text()), else ''.
 * Once the line can hold its date, the note is the line's own: a line sold
 * from stock says nothing after its product goes on pre-order, and a line
 * sold on pre-order keeps its note after the stock comes in; while it waits
 * for goods put off since the sale, the note names their day of now
 * (pg_preorder_line_date_now()); a line placed
 * before the upgrade has no date and no note. Before the upgrade the note is
 * decided from today's product as before; so it is in the order's receipt
 * e-mail, which is drawn just before the line is given its date. Plain text.
 *
 * @param  array  $row        line_preorder_date, and the product's preorder,
 *                            preorder_date, preorder_ships, inventory,
 *                            inventory_quantity
 * @param  string $today
 * @param  bool   $line_ready pg_order_item_preorder_ready()
 * @param  string|null $audience null reads pg_order_receipt_audience()
 * @return string
 */
function pg_preorder_order_line_label($row, $today, $line_ready, $audience = null)
{
    $audience = ($audience === null) ? pg_order_receipt_audience() : $audience;

    if (!$line_ready || (($audience !== 'screen') && empty($row['line_preorder_date']))) {
        return pg_preorder_label($row, $today);
    }

    $date = pg_preorder_date_parse(isset($row['line_preorder_date']) ? (string) $row['line_preorder_date'] : '');

    if (($date === false) || ($date === '')) {
        return '';
    }

    return pg_preorder_text(pg_preorder_line_date_now($date, $row, $today), pg_preorder_ships($row));
}

/**
 * The day a placed order's line ships from as its buyer reads it: the
 * line's own day, which follows a move while it waits (preorder_day_move.php),
 * or its product's day of now while the line still waits for
 * goods whose day was moved since. The line's own query runs only when the
 * two days differ. A set names no day of now once it cannot be bought any
 * more, so its line is asked then too.
 *
 * @param  string        $stored YYYY-MM-DD, the line's own day
 * @param  array         $row    the product columns pg_preorder_active_date()
 *                               reads, and the line's id as order_item_id,
 *                               item_id or id
 * @param  string        $today
 * @param  callable|null $ask    line id, today => the day it waits for or '';
 *                               null reads pg_preorder_line_waits_for()
 * @return string YYYY-MM-DD
 */
function pg_preorder_line_date_now($stored, $row, $today, $ask = null)
{
    $now = pg_preorder_active_date($row, $today);
    $order_item_id = (int) ($row['order_item_id'] ?? $row['item_id'] ?? $row['id'] ?? 0);

    if ((($now === '') && empty($row['preorder_set'])) || ($now === $stored) || ($order_item_id <= 0)) {
        return $stored;
    }

    $day = pg_preorder_date_parse((string) call_user_func(($ask === null) ? 'pg_preorder_line_waits_for' : $ask, $order_item_id, $today));

    return $day ? $day : $stored;
}

/**
 * The day a line sold on pre-order still waits for, by its product's day of
 * now; '' once it has its goods, was sent or opened its access, and for an
 * order older than the readers of advance orders look back: its product may be
 * on a later run.
 *
 * @param  int    $order_item_id
 * @param  string $today
 * @return string YYYY-MM-DD or ''
 */
function pg_preorder_line_waits_for($order_item_id, $today)
{
    if (!pg_preorder_address_ready()) {
        return '';
    }

    return substr((string) db_value(
        "SELECT " . pg_preorder_line_day_sql() . "
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.id = '" . (int) $order_item_id . "')
            AND (order_items.shipped_quantity < order_items.quantity)
            AND (orders.order_date >= '" . (time() - PG_PREORDER_ORDER_DAYS * 86400) . "')" . pg_preorder_line_closed_sql() . "
            AND " . pg_preorder_line_waits_sql($today)), 0, 10);
}

/**
 * Stores the pre-order date on a line of an order being placed, when its
 * product's pre-order runs now; called before the line takes stock. Nothing
 * is written before the upgrade or for a line shipped from stock.
 *
 * @param  int    $order_item_id
 * @param  int    $product_id
 * @param  string $today
 * @return string The stored date, or ''.
 */
function pg_preorder_line_store($order_item_id, $product_id, $today)
{
    $order_item_id = (int) $order_item_id;
    $product_id = (int) $product_id;

    if (($order_item_id <= 0) || ($product_id <= 0) || !pg_product_preorder_ready() || !pg_order_item_preorder_ready()) {
        return '';
    }

    $date = pg_preorder_line_date(pg_preorder_product_row($product_id), $today);

    if ($date === '') {
        return '';
    }

    db_q("UPDATE order_items SET preorder_date = ? WHERE id = ?", array($date, (string) $order_item_id));
    pg_preorder_out_forget();

    return $date;
}

/**
 * Whether an address's advance orders can be read: both the product's
 * pre-order and the date a line was sold with.
 *
 * @return bool
 */
function pg_preorder_address_ready()
{
    return pg_product_preorder_ready() && pg_order_item_preorder_ready();
}

/**
 * A condition on an order line joined with its product: it was sold on
 * pre-order and the product is not out yet. The product's own date decides,
 * not the one the line was sold with: it follows a day that was moved and
 * stock that came early (pg_preorder_active()). A bundle line waits for the
 * last of the products it was sold with, whatever the bundle holds today. A
 * line that was given all of its units (stock_taken, stock_waiting.php) does
 * not wait: goods that came early and were all owed leave the stock at 0.
 * Units refunded before they were sent are not among them. Never NULL, so it
 * can be negated: a line whose product was deleted does not wait.
 *
 * @param  string    $today YYYY-MM-DD in the site's time zone.
 * @param  bool|null $parts null reads whether the sale keeps a bundle's contents
 * @param  bool|null $taken null reads whether the lines keep the units they took
 * @return string
 */
function pg_preorder_line_waits_sql($today, $parts = null, $taken = null)
{
    $line_taken = ($taken === null) ? pg_schema_has('order_items', 'stock_taken') : $taken;
    $part_taken = ($taken === null) ? pg_schema_has('order_item_components', 'stock_taken') : $taken;
    $parts = ($parts === null) ? pg_schema_has('order_item_components') : $parts;

    // Units a refund put back are not waited for; a cancel's put-back leaves
    // nothing taken, and its lines wait again once the order is restored.
    $has_all = function ($table, $asked) use ($taken) {
        $has = "IFNULL(" . $table . ".stock_taken, 0)";

        return (($taken === null) && pg_schema_has($table, 'stock_returned'))
            ? "(" . $has . " >= " . $asked . " OR (" . $has . " > 0 AND " . $has . " + IFNULL(" . $table . ".stock_returned, 0) >= " . $asked . "))"
            : $has . " >= " . $asked;
    };

    // Nor are units refunded before they came: the line has its goods once the
    // others are here. A caller that names $taken counts them itself.
    $has_rest = function ($product, $table, $asked, $each) use ($taken) {
        $rest = ($taken === null) ? pg_order_line_has_rest_sql('order_items', $table . '.stock_taken', $asked, $each) : '';

        return ($rest === '') ? '' : "
                    AND CASE WHEN " . $product . ".inventory = 1 AND " . $table . ".stock_taken > 0 THEN " . $rest . " ELSE 0 END = 0";
    };

    return "(order_items.preorder_date IS NOT NULL
                AND ((IFNULL(products.preorder, 0) = 1
                    AND IFNULL(products.preorder_date, '1970-01-01') > '" . e($today) . "'
                    AND NOT (IFNULL(products.inventory, 0) = 1 AND IFNULL(" . pg_stock_web_sql('products', 'public') . ", 0) > 0)" . ($line_taken ? "
                    AND NOT (IFNULL(products.inventory, 0) = 1 AND " . $has_all('order_items', 'order_items.quantity') . ")" . $has_rest('products', 'order_items', 'order_items.quantity', '1') : '') . ")" . ($parts ? "
                    OR EXISTS (SELECT 1 FROM order_item_components
                        INNER JOIN products AS sold_part ON sold_part.id = order_item_components.product_id
                        WHERE order_item_components.order_item_id = order_items.id
                            AND sold_part.preorder = 1 AND sold_part.preorder_date > '" . e($today) . "'
                            AND NOT (sold_part.inventory = 1 AND " . pg_stock_web_sql('sold_part', 'public') . " > 0)" . ($part_taken ? "
                            AND NOT (sold_part.inventory = 1 AND " . $has_all('order_item_components', 'order_item_components.quantity * order_items.quantity') . ")" . $has_rest('sold_part', 'order_item_components', 'order_item_components.quantity * order_items.quantity', 'order_item_components.quantity') : '') . ")" : '') . "))";
}

/**
 * The day a line sold on pre-order could be sent from, as an SQL expression
 * over order_items and products: the product's own day, which may have been
 * moved since the sale, else the line's. A bundle goes by the latest day of
 * the products it was sold with: while one of them is on pre-order by that
 * alone, so a day moved earlier counts too, afterwards by the line's own when
 * that is later (a part taken off its pre-order by hand keeps no day).
 *
 * @param  bool|null $parts as pg_preorder_line_waits_sql()
 * @return string
 */
function pg_preorder_line_day_sql($parts = null)
{
    $parts = ($parts === null) ? pg_schema_has('order_item_components') : $parts;
    $day = 'IFNULL(products.preorder_date, order_items.preorder_date)';

    if (!$parts) {
        return $day;
    }

    $latest = function ($running) {
        return "(SELECT MAX(sold_part.preorder_date) FROM order_item_components
                INNER JOIN products AS sold_part ON sold_part.id = order_item_components.product_id
                WHERE order_item_components.order_item_id = order_items.id" . ($running ? " AND sold_part.preorder = 1" : "") . ")";
    };

    return "IFNULL(CASE WHEN IFNULL(products.preorder, 0) = 1 THEN NULL ELSE " . $latest(true) . " END,
                GREATEST(" . $day . ", IFNULL(" . $latest(false) . ", '1970-01-01')))";
}

/**
 * A condition on ship_tos: every line the address still has units to send of
 * is an advance order whose product is not out yet, so there is nothing to
 * pick or to put a carrier label on. An address with one line that ships now
 * does not wait; once that line was sent or refunded, it does.
 *
 * @param  string    $today   YYYY-MM-DD in the site's time zone.
 * @param  string    $active  pg_order_item_active_sql() or ''.
 * @param  string    $address the address's id in the query, trusted SQL
 * @param  bool|null $parts   as pg_preorder_line_waits_sql()
 * @return string
 */
function pg_preorder_address_waits_sql($today, $active, $address = 'ship_tos.id', $parts = null)
{
    $lines = "SELECT 1 FROM order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.ship_to_id = " . $address . $active;
    $waits = pg_preorder_line_waits_sql($today, $parts);

    return "(EXISTS (" . $lines . " AND " . $waits . ")
            AND NOT EXISTS (" . $lines . " AND NOT " . $waits . " AND " . pg_order_line_units_left_sql('order_items') . "))";
}

/**
 * What an address still waits for: goods sold on pre-order whose product is
 * not out yet and of which units are still to send, by the day the product
 * has now. The dates kept at the sale do not follow a day that was moved, and
 * a line whose units were all refunded is neither waited for nor to be sent.
 *
 * @param int    $ship_to_id
 * @param string $today YYYY-MM-DD in the site's time zone.
 * @return array day (the latest day a waiting line can be sent from, or ''),
 *               all (bool, no line of the address can be sent before its day)
 */
function pg_preorder_address_wait($ship_to_id, $today)
{
    if (((int) $ship_to_id <= 0) || !pg_preorder_address_ready()) {
        return pg_preorder_address_wait_of(array());
    }

    $active = function_exists('pg_order_item_active_sql') ? pg_order_item_active_sql() : '';

    return pg_preorder_address_wait_of((array) db_items(
        "SELECT " . pg_preorder_line_waits_sql($today) . " AS waits, " . pg_preorder_line_day_sql() . " AS day
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.ship_to_id = '" . (int) $ship_to_id . "'
            AND " . pg_order_line_units_left_sql('order_items') . $active));
}

/**
 * pg_preorder_address_wait() of an address's lines. Pure.
 *
 * @param array $lines waits (0 or 1), day (Y-m-d) of each line
 * @return array as pg_preorder_address_wait()
 */
function pg_preorder_address_wait_of($lines)
{
    $days = array();

    foreach ($lines as $line) {
        if ((int) $line['waits'] === 1) {
            $days[] = substr((string) $line['day'], 0, 10);
        }
    }

    return array(
        'day' => $days ? max($days) : '',
        'all' => $days && (count($days) === count($lines)),
    );
}

/**
 * The moment an address's advance orders could be sent from, as an SQL
 * expression over ship_tos: the latest day among its lines sold on pre-order
 * that are out by now and still have units to send, never later than $now
 * (stock that came early, or a pre-order switched off by hand, ends the wait
 * before its day). 0 without such a line.
 *
 * @param  string $today  YYYY-MM-DD in the site's time zone.
 * @param  int    $now
 * @param  string $active pg_order_item_active_sql() or ''.
 * @param  string $address the address's id in the query, trusted SQL
 * @return string
 */
function pg_preorder_address_from_sql($today, $now, $active, $address = 'ship_tos.id')
{
    return "(SELECT IFNULL(MAX(LEAST(UNIX_TIMESTAMP(" . pg_preorder_line_day_sql() . "), " . (int) $now . ")), 0)
            FROM order_items
            LEFT JOIN products ON products.id = order_items.product_id
            WHERE order_items.ship_to_id = " . $address . "
                AND order_items.preorder_date IS NOT NULL
                AND order_items.shipped_quantity < order_items.quantity
                AND NOT " . pg_preorder_line_waits_sql($today) . $active . ")";
}

/**
 * The moment an order began to wait for its parcel, as an SQL expression over
 * orders: the day it was placed or, for an advance order, the day its first
 * address could be sent from. An address that still waits for its product is
 * not asked. The plain date while no product came out in the last $days.
 *
 * @param  int $days how far back the reader looks
 * @param  int $now
 * @return string
 */
function pg_preorder_order_waiting_since_sql($days, $now)
{
    if (!pg_preorder_address_ready() || !pg_preorder_out_lately($days, $days, $now)) {
        return 'orders.order_date';
    }

    $today = date('Y-m-d', (int) $now);
    $active = pg_order_item_active_sql('order_items');

    return "GREATEST(orders.order_date, IFNULL((SELECT MIN(" . pg_preorder_address_from_sql($today, $now, $active, 'unsent.ship_to_id') . ")
            FROM order_items AS unsent
            WHERE unsent.order_id = orders.id AND unsent.ship_to_id > 0 AND unsent.shipped_quantity < unsent.quantity
                AND NOT " . pg_preorder_address_waits_sql($today, $active, 'unsent.ship_to_id') . "), 0))";
}

/**
 * A condition on an order line sold on pre-order: its product, or one of
 * those its bundle was sold with, has a day on or after $day now. The line
 * keeps the day it was sold with, so goods put off for months would else be
 * looked for by a day long past. Never NULL.
 *
 * @param  string    $day   YYYY-MM-DD
 * @param  string    $line  the line's name in the query, trusted SQL
 * @param  bool|null $parts as pg_preorder_line_waits_sql()
 * @return string
 */
function pg_preorder_line_moved_sql($day, $line = 'order_items', $parts = null)
{
    $parts = ($parts === null) ? pg_schema_has('order_item_components') : $parts;

    return "(" . $line . ".preorder_date IS NOT NULL
            AND (EXISTS (SELECT 1 FROM products AS moved
                    WHERE moved.id = " . $line . ".product_id AND moved.preorder_date >= '" . e($day) . "')" . ($parts ? "
                OR EXISTS (SELECT 1 FROM order_item_components AS moved_part
                    INNER JOIN products AS moved ON moved.id = moved_part.product_id
                    WHERE moved_part.order_item_id = " . $line . ".id AND moved.preorder_date >= '" . e($day) . "')" : '') . "))";
}

/**
 * A condition on an order line joined with its order: the order was placed
 * in the last $days, or the line was sold on pre-order for a day in them or
 * still ahead and the order is no older than PG_PREORDER_ORDER_DAYS. A day
 * moved since the sale counts as the line's (pg_preorder_line_moved_sql()),
 * and the other lines of its address wait with it. Those are looked for only
 * while a pre-order is or was lately out (pg_preorder_out_lately(), asked when
 * $ready is null). A line to an address with a requested arrival date counts
 * from that day in the same way (pg_arrival_day_recent_sql()); with both, the
 * later day decides. That is not asked first: the callers name their lines by
 * product or order, and the address is looked up by its id for the old ones
 * alone.
 *
 * @param  int       $days
 * @param  int       $now
 * @param  string    $order the order's name in the query, trusted SQL
 * @param  string    $line  the line's name in the query, trusted SQL
 * @param  bool|null $ready null reads pg_order_item_preorder_ready()
 * @param  bool|null $parts as pg_preorder_line_waits_sql()
 * @return string
 */
function pg_preorder_line_recent_sql($days, $now, $order = 'orders', $line = 'order_items', $ready = null, $parts = null)
{
    $since = (int) $now - ((int) $days * 86400);
    $recent = $order . ".order_date >= " . $since;
    $wanted = "EXISTS (SELECT 1 FROM ship_tos AS wanted
                WHERE wanted.id = " . $line . ".ship_to_id AND " . pg_arrival_day_recent_sql($days, $now, 'wanted') . ")";
    $year = $order . ".order_date >= " . ((int) $now - (PG_PREORDER_ORDER_DAYS * 86400));

    if (!(($ready === null) ? pg_order_item_preorder_ready() : $ready)) {
        return "(" . $recent . " OR (" . $year . " AND " . $wanted . "))";
    }

    $day = date('Y-m-d', $since);
    $advance = function ($name) use ($day, $parts) {
        return $name . ".preorder_date >= '" . $day . "' OR " . pg_preorder_line_moved_sql($day, $name, $parts);
    };
    $beside = (($ready === null) && !pg_preorder_out_lately($days, $days, $now)) ? '' : "
            OR (" . $line . ".ship_to_id > 0 AND EXISTS (SELECT 1 FROM order_items AS beside
                WHERE beside.ship_to_id = " . $line . ".ship_to_id AND beside.preorder_date IS NOT NULL AND (" . $advance('beside') . ")))";

    return "(" . $recent . " OR (" . $year . " AND (" . $advance($line) . $beside . "
            OR " . $wanted . ")))";
}

/**
 * The read that finds one order placed before the last $days, but within
 * PG_PREORDER_ORDER_DAYS, with a line whose own pre-order day falls in the
 * last $ready_days or is still ahead. It starts at the lines, by the index
 * on their day (11.0.432): few have one, while a year of orders has to be
 * looked up order by order.
 *
 * @param  int $days
 * @param  int $ready_days
 * @param  int $now
 * @return string
 */
function pg_preorder_lines_out_sql($days, $ready_days, $now)
{
    return "SELECT 1
        FROM order_items
        STRAIGHT_JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.preorder_date >= '" . date('Y-m-d', (int) $now - ((int) $ready_days * 86400)) . "'
            AND orders.order_date >= '" . ((int) $now - (PG_PREORDER_ORDER_DAYS * 86400)) . "'
            AND orders.order_date < '" . ((int) $now - ((int) $days * 86400)) . "'
            AND orders.status IN ('complete', 'exported')
        LIMIT 1";
}

/**
 * Whether a pre-order day falls in the last $ready_days or is still ahead.
 * A pre-order taken off by hand leaves the product no day, so the lines sold
 * on it are asked too: without them its older orders left the pick waves the
 * moment the goods were there.
 *
 * A screen asks the same several times while its clock goes on, so an answer
 * serves the request for PG_PREORDER_OUT_SECONDS; a job that runs longer
 * asks again.
 *
 * @param  int $days       how far back the reader looks by itself
 * @param  int $ready_days
 * @param  int $now
 * @return bool
 */
function pg_preorder_out_lately($days, $ready_days, $now)
{
    $kept = &pg_preorder_out_kept();
    $since = date('Y-m-d', (int) $now - ((int) $ready_days * 86400));
    $key = (int) $days . ' ' . $since;

    if (isset($kept[$key]) && (abs((int) $now - $kept[$key]['now']) <= PG_PREORDER_OUT_SECONDS)) {
        return $kept[$key]['out'];
    }

    $out = db_value("SELECT 1 FROM products WHERE preorder_date >= '" . e($since) . "' LIMIT 1")
        || db_value(pg_preorder_lines_out_sql($days, $ready_days, $now));

    $kept[$key] = array('now' => (int) $now, 'out' => $out);

    return $out;
}

/**
 * The answers pg_preorder_out_lately() and pg_arrival_day_lately() gave in
 * this request.
 *
 * @return array "days since", "arrival days since" => now, out; by reference
 */
function &pg_preorder_out_kept()
{
    static $kept = array();

    return $kept;
}

/** Forgets them: a line was sold on pre-order. */
function pg_preorder_out_forget()
{
    $kept = &pg_preorder_out_kept();
    $kept = array();
}

/**
 * How many days back an order that became ready to send within the last
 * $days may have been placed: $days itself, or PG_PREORDER_ORDER_DAYS while
 * a pre-order day falls in them, as an advance order is placed
 * long before it. The readers go by the indexed order_date.
 *
 * @param  int $days
 * @param  int $ready_days how long after the day an address is still looked for
 * @param  int $now
 * @return int
 */
function pg_preorder_order_days($days, $ready_days, $now)
{
    $days = (int) $days;

    if (!pg_preorder_address_ready()) {
        return $days;
    }

    return pg_preorder_out_lately($days, $ready_days, $now)
        ? max($days, PG_PREORDER_ORDER_DAYS) : $days;
}

/**
 * The condition that an address asked for its goods on a day in the last
 * $days or still ahead. Only a real day passes: an address that asked for
 * none, or for a choice without a day ("as soon as possible"), holds
 * 0000-00-00.
 *
 * @param  int    $days
 * @param  int    $now
 * @param  string $address the ship_tos row's name in the query, trusted SQL
 * @return string
 */
function pg_arrival_day_recent_sql($days, $now, $address = 'ship_tos')
{
    return $address . ".arrival_date >= '" . date('Y-m-d', (int) $now - ((int) $days * 86400)) . "'";
}

/**
 * The read that finds one order placed before the last $days, but within
 * PG_PREORDER_ORDER_DAYS, with an address that asked for a day in them or
 * still ahead. It starts at the addresses, as pg_preorder_lines_out_sql()
 * starts at the lines.
 *
 * @param  int $days
 * @param  int $now
 * @return string
 */
function pg_arrival_day_lately_sql($days, $now)
{
    return "SELECT 1
        FROM ship_tos
        STRAIGHT_JOIN orders ON orders.id = ship_tos.order_id
        WHERE " . pg_arrival_day_recent_sql($days, $now) . "
            AND orders.order_date >= '" . ((int) $now - (PG_PREORDER_ORDER_DAYS * 86400)) . "'
            AND orders.order_date < '" . ((int) $now - ((int) $days * 86400)) . "'
            AND orders.status IN ('complete', 'exported')
        LIMIT 1";
}

/**
 * Whether an order older than $days may still wait for the day its address
 * asked for: only then is the year looked through. An answer serves the
 * request as pg_preorder_out_lately()'s does.
 *
 * @param  int $days
 * @param  int $now
 * @return bool
 */
function pg_arrival_day_lately($days, $now)
{
    $kept = &pg_preorder_out_kept();
    $key = 'arrival ' . (int) $days . ' ' . date('Y-m-d', (int) $now - ((int) $days * 86400));

    if (!isset($kept[$key]) || (abs((int) $now - $kept[$key]['now']) > PG_PREORDER_OUT_SECONDS)) {
        $kept[$key] = array('now' => (int) $now, 'out' => (bool) db_value(pg_arrival_day_lately_sql($days, $now)));
    }

    return $kept[$key]['out'];
}

/**
 * The pre-order notes of products by their ids, for the classic shop pages
 * (catalog, catalog detail, order form, cart, express order, order preview):
 * product id => pg_preorder_label(), only the products whose pre-order runs.
 * One query for a whole list, none before the upgrade. Plain text. A product
 * for sale whose limit is reached says so; a line already in the cart keeps
 * its day ($for_sale false).
 *
 * @param  array $product_ids
 * @param  bool  $for_sale
 * @return array
 */
function pg_preorder_labels($product_ids, $for_sale = true)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids || !pg_product_preorder_ready()) {
        return array();
    }

    $rows = db_items(pg_preorder_labels_sql($ids, pg_bundles_ready()));
    $rows = is_array($rows) ? $rows : array();
    $labels = pg_preorder_labels_of($rows, pg_preorder_today());

    if ($for_sale) {
        foreach ($rows as $row) {
            if (pg_preorder_full($row, pg_preorder_today())) {
                $labels[(int) $row['id']] = pg_preorder_full_label();
            }
        }
    }

    return $labels;
}

/**
 * The day of each product's pre-order, as the site prints dates, for a text
 * that names the day apart from pg_preorder_labels()' note: product id => day
 * and ships (pg_preorder_ships()), only the products whose pre-order runs.
 *
 * @param  array $product_ids
 * @return array
 */
function pg_preorder_days_text($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids))));

    if (!$ids || !pg_product_preorder_ready()) {
        return array();
    }

    $days = array();

    foreach ((array) db_items(pg_preorder_labels_sql($ids, pg_bundles_ready())) as $row) {
        $day = pg_preorder_active_date($row, pg_preorder_today());

        if ($day !== '') {
            $days[(int) $row['id']] = array('day' => pg_preorder_date_text($day), 'ships' => pg_preorder_ships($row));
        }
    }

    return $days;
}

/**
 * The query of pg_preorder_labels(): the products that can be a pre-order.
 *
 * @param  array $ids     Whole numbers above 0.
 * @param  bool  $bundles pg_bundles_ready()
 * @return string
 */
function pg_preorder_labels_sql($ids, $bundles)
{
    return "SELECT products.id, products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity" . pg_preorder_select_sql('products', true, $bundles) . "
        FROM products
        WHERE products.id IN (" . implode(', ', array_map('intval', (array) $ids)) . ")
            AND " . ($bundles ? '(products.preorder = 1 OR products.bundle = 1)' : 'products.preorder = 1');
}

/**
 * Product rows as product id => note, the rows without a running pre-order
 * left out. Pure.
 *
 * @param  array  $rows  id beside the columns pg_preorder_label() reads
 * @param  string $today
 * @return array
 */
function pg_preorder_labels_of($rows, $today)
{
    $labels = array();

    foreach ((array) $rows as $row) {
        $label = pg_preorder_label($row, $today);

        if ($label !== '') {
            $labels[(int) $row['id']] = $label;
        }
    }

    return $labels;
}

/**
 * The pre-order notes of a placed order's lines for the classic receipt and
 * order page: order item id => pg_preorder_order_line_label(), only the lines
 * that have one, so each line keeps its own day. A gift card
 * that waits for the order's payment says so in the same place.
 *
 * @param  int $order_id
 * @return array
 */
function pg_preorder_order_labels($order_id)
{
    $order_id = (int) $order_id;

    // "Sent when your payment arrives", under the line of a gift card.
    $cards = pg_order_gift_card_waiting_labels($order_id);

    if (($order_id <= 0) || !pg_product_preorder_ready()) {
        return $cards;
    }

    $line_ready = pg_order_item_preorder_ready();

    $rows = db_items("SELECT order_items.id AS order_item_id, products.inventory, " . pg_stock_web_sql('products', 'public') . " AS inventory_quantity"
        . pg_preorder_select_sql('products', true) . pg_preorder_line_select_sql('order_items', $line_ready) . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_items.order_id = '" . $order_id . "'");

    $labels = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $label = pg_preorder_order_line_label($row, pg_preorder_today(), $line_ready);

        if ($label !== '') {
            $labels[(int) $row['order_item_id']] = $label;
        }
    }

    foreach ($cards as $order_item_id => $text) {
        $labels[$order_item_id] = pg_order_gift_card_label_with($labels[$order_item_id] ?? '', $cards, $order_item_id);
    }

    return $labels;
}

/**
 * The note as the classic pages print it, a line of its own; '' without one.
 * The class is the one the attribute script of a product page fills when a
 * variant is chosen (frontend.src.js), $always prints it empty for that.
 *
 * @param  string $label  pg_preorder_label(), plain text
 * @param  bool   $always
 * @return string
 */
function pg_preorder_note_html($label, $always = false)
{
    if (((string) $label === '') && !$always) {
        return '';
    }

    return '<div class="preorder_label" style="font-weight: bold">' . h((string) $label) . '</div>';
}

/**
 * The note behind a product's name in a pick list or a line of text:
 * " - " and the note, or ''. Plain text.
 *
 * @param  string $label pg_preorder_label()
 * @return string
 */
function pg_preorder_list_text($label)
{
    return ((string) $label === '') ? '' : ' - ' . $label;
}

/**
 * A list's rows with preorder_label added: the note of the row's product, ''
 * for a product that ships now and for a product group (a catalog lists both,
 * their ids are not each other's).
 *
 * @param  array  $rows
 * @param  string $id_key the row's product id: 'id', or 'product_id' on an order line
 * @return array
 */
function pg_preorder_label_rows($rows, $id_key = 'id')
{
    $rows = (array) $rows;
    $ids = array();

    foreach ($rows as $row) {
        if (($row['type'] ?? 'product') === 'product') {
            $ids[] = (int) ($row[$id_key] ?? 0);
        }
    }

    return pg_preorder_rows_labelled($rows, $id_key, pg_preorder_labels($ids, $id_key !== 'product_id'));
}

/**
 * pg_preorder_label_rows() with the notes read. Pure.
 *
 * @param  array  $rows
 * @param  string $id_key
 * @param  array  $labels pg_preorder_labels()
 * @return array
 */
function pg_preorder_rows_labelled($rows, $id_key, $labels)
{
    foreach ($rows as $key => $row) {
        $is_product = (($row['type'] ?? 'product') === 'product');
        $rows[$key]['preorder_label'] = $is_product ? (string) ($labels[(int) ($row[$id_key] ?? 0)] ?? '') : '';
    }

    return $rows;
}

/**
 * The condition that a line sold on pre-order was handed over by its access,
 * for a query on order_items once access_from is there. A line that waits for
 * its order's payment holds a mark in that column, not a day. A line to be
 * sent to an address whose product gives no access takes the day too when
 * the product is out (pg_preorder_access_none_close()): its parcel decides,
 * as the hand-over does for goods sold at the counter.
 *
 * @return string
 */
function pg_preorder_line_opened_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

    return "(order_items.access_from IS NOT NULL
                    AND NOT " . pg_order_paid_access_waits_sql() . "
                    AND ((order_items.ship_to_id = 0 AND NOT " . pg_counter_line_waits_sql('order_items', 'orders', true) . ")
                        OR EXISTS (SELECT 1 FROM products AS opened
                            WHERE opened.id = order_items.product_id
                                AND opened.grant_private_access = 1
                                AND (opened.private_folder > 0 OR opened.send_to_page > 0))))";
}

/**
 * That a line has not been handed over by its access yet, to add to a query on
 * order_items and orders: the buyer of a file that opened does not wait for
 * the product's next pre-order.
 *
 * @return string " AND NOT (...)", or '' before the upgrade
 */
function pg_preorder_line_closed_sql()
{
    return pg_preorder_access_ready() ? "
            AND NOT " . pg_preorder_line_opened_sql() : '';
}

/**
 * The queries that count the units of a product sold on pre-order, one
 * number each: the placed lines of the product that keep a pre-order date,
 * and the units of it inside the bundles sold that way. Goods that came in for
 * a bundle give no place back: stock_taken holds them and what came from the
 * stock at the sale alike, so it is not subtracted, and fewer are sold rather
 * than too many. A cancelled order, a returned unit and one refunded by lines
 * before it was sent give their place back; a unit named by a return and by a
 * refund counts once. A line whose day has come and that was sent, or whose access opened, belongs
 * to an earlier pre-order and is left out (pg_preorder_line_opened_sql()).
 *
 * @param  int    $product_id
 * @param  string $today YYYY-MM-DD in the site's time zone.
 * @param  array  $has   array(returns, refunds, parts, access => bool): what the
 *                       database has
 * @param  int    $order_id 0 for every placed order, else this order alone,
 *                       whatever its status: what it counts once restored
 * @return array SQL strings
 */
function pg_preorder_sold_sql($product_id, $today, array $has, $order_id = 0)
{
    $product_id = (int) $product_id;
    $today = pg_preorder_date_parse((string) $today);
    $today = $today ? $today : '1970-01-01';

    $units = 'CAST(order_items.quantity AS SIGNED)';

    $back = array();

    if (!empty($has['returns'])) {
        $back[] = "IFNULL((SELECT SUM(order_return_items.quantity)
                FROM order_return_items
                INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
                WHERE order_return_items.order_item_id = order_items.id
                    AND (order_returns.received_at > 0 OR order_returns.refunded_at > 0)
                    AND order_returns.status <> 'given_back'), 0)";
    }

    if (!empty($has['refunds'])) {
        $back[] = "LEAST(" . pg_order_line_refunded_sql('order_items') . ", " . $units . " - CAST(order_items.shipped_quantity AS SIGNED))";
    }

    if ($back) {
        $units = "GREATEST(0, " . $units . " - " . ((count($back) > 1) ? "GREATEST(" . implode(", ", $back) . ")" : $back[0]) . ")";
    }

    $where = "order_items.preorder_date IS NOT NULL
            AND " . (((int) $order_id > 0) ? "orders.id = '" . (int) $order_id . "'" : "orders.status IN ('complete', 'exported')") . "
            AND NOT (order_items.preorder_date <= '" . $today . "'
                AND (order_items.shipped_quantity >= order_items.quantity" . (empty($has['access']) ? '' : ' OR ' . pg_preorder_line_opened_sql()) . "))";

    $sql = array("SELECT IFNULL(SUM(" . $units . "), 0)
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE order_items.product_id = '" . $product_id . "'
            AND " . $where);

    // Through the bundles' lines, which have an index on the product;
    // order_item_components has none.
    if (!empty($has['parts'])) {
        $sql[] = "SELECT IFNULL(SUM(CAST(order_item_components.quantity AS SIGNED) * " . $units . "), 0)
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN order_item_components ON order_item_components.order_item_id = order_items.id
        WHERE order_items.product_id IN (SELECT id FROM products WHERE bundle = 1)
            AND order_item_components.product_id = '" . $product_id . "'
            AND " . $where;
    }

    return $sql;
}

/**
 * Units of a product sold on the pre-order that runs now.
 *
 * @param  int $product_id
 * @return int
 */
function pg_preorder_sold($product_id)
{
    return array_sum(pg_preorder_sold_counts($product_id));
}

/**
 * pg_preorder_sold() in its two parts: the units sold alone and those inside
 * bundles.
 *
 * @param  int $product_id
 * @param  int $order_id   as pg_preorder_sold_sql()
 * @return array array(alone => int, bundles => int)
 */
function pg_preorder_sold_counts($product_id, $order_id = 0)
{
    $counts = array('alone' => 0, 'bundles' => 0);

    if (((int) $product_id <= 0) || !pg_preorder_limit_ready()) {
        return $counts;
    }

    $queries = pg_preorder_sold_sql($product_id, pg_preorder_today(), array(
        'returns' => pg_returns_ready(),
        'refunds' => pg_schema_has('order_refunds', 'notes'),
        'parts'   => pg_bundles_ready(),
        'access'  => pg_preorder_access_ready(),
    ), $order_id);

    $counts['alone'] = (int) db_value($queries[0]);
    $counts['bundles'] = isset($queries[1]) ? (int) db_value($queries[1]) : 0;

    return $counts;
}

/**
 * How many of a limit are left once what is sold and what other checkouts
 * are paying for came off, never below 0. Pure.
 *
 * @param  int $limit
 * @param  int $sold
 * @param  int $claimed
 * @return int
 */
function pg_preorder_units_left($limit, $sold, $claimed)
{
    return max(0, (int) $limit - max(0, (int) $sold) - max(0, (int) $claimed));
}

/**
 * How many units of a product can still be pre-ordered by an order, or null
 * when nothing limits it: no limit set, no pre-order running, before the
 * upgrade. Read afresh on every call: the checkout asks under the product's
 * lock (pg_stock_hold_place()).
 *
 * @param  int $product_id
 * @param  int $order_id   the order asking, whose own claim is not counted
 * @return int|null
 */
function pg_preorder_left_now($product_id, $order_id = 0)
{
    $product_id = (int) $product_id;

    if (($product_id <= 0) || !pg_preorder_limit_ready()) {
        return null;
    }

    $row = pg_preorder_product_row($product_id);

    if (!isset($row['preorder_limit']) || !pg_preorder_active($row, pg_preorder_today())) {
        return null;
    }

    return pg_preorder_units_left($row['preorder_limit'], pg_preorder_sold($product_id), pg_preorder_claimed($product_id, $order_id));
}

/**
 * Units other checkouts claim while their payment runs: the rows without a
 * stock location, which pg_stock_hold_place() writes for a limited pre-order.
 *
 * @param  int $product_id
 * @param  int $order_id
 * @return int
 */
function pg_preorder_claimed($product_id, $order_id)
{
    $held = pg_stock_hold_held_for(array((int) $product_id), 0, (int) $order_id);

    return isset($held[(int) $product_id]) ? (int) $held[(int) $product_id] : 0;
}

/**
 * The limits each product draws on: product id => (limited product id =>
 * units a piece takes). A product with a limit draws on its own, a bundle on
 * those of its products too. A product nothing limits is left out.
 *
 * @param  array $product_ids
 * @return array
 */
function pg_preorder_draws($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids || !pg_preorder_limit_ready()) {
        return array();
    }

    $today = pg_preorder_today();
    $columns = "limited.inventory, " . pg_stock_web_sql('limited', 'public') . " AS inventory_quantity, limited.preorder, limited.preorder_date";
    $limited = "limited.preorder = 1 AND limited.preorder_limit IS NOT NULL AND limited.preorder_date > '" . e($today) . "'";

    $rows = db_items("SELECT limited.id AS product_id, limited.id AS limited_id, 1 AS units, " . $columns . "
        FROM products AS limited
        WHERE limited.id IN (" . implode(', ', $ids) . ") AND " . $limited);
    $rows = is_array($rows) ? $rows : array();

    if (pg_bundles_ready()) {
        $parts = db_items("SELECT product_bundle_items.bundle_id AS product_id, limited.id AS limited_id, product_bundle_items.quantity AS units, " . $columns . "
            FROM product_bundle_items
            INNER JOIN products AS bundle ON bundle.id = product_bundle_items.bundle_id AND bundle.bundle = 1
            INNER JOIN products AS limited ON limited.id = product_bundle_items.product_id
            WHERE product_bundle_items.bundle_id IN (" . implode(', ', $ids) . ") AND " . $limited);
        $rows = array_merge($rows, is_array($parts) ? $parts : array());
    }

    $draws = array();

    foreach ($rows as $row) {
        if (pg_preorder_active($row, $today)) {
            $product_id = (int) $row['product_id'];
            $limited_id = (int) $row['limited_id'];
            $draws[$product_id][$limited_id] = ($draws[$product_id][$limited_id] ?? 0) + max(1, (int) $row['units']);
        }
    }

    return $draws;
}

/**
 * What is left of every limit the products draw on, limited product id =>
 * units.
 *
 * @param  array $draws    pg_preorder_draws()
 * @param  int   $order_id
 * @return array
 */
function pg_preorder_draws_left(array $draws, $order_id)
{
    $left = array();

    foreach ($draws as $units) {
        foreach (array_keys($units) as $limited_id) {
            if (!array_key_exists($limited_id, $left)) {
                $left[$limited_id] = pg_preorder_left_now($limited_id, $order_id);
            }
        }
    }

    return array_filter($left, 'is_int');
}

/**
 * The most pieces of a product the limits allow, null when none limits it.
 * Pure.
 *
 * @param  array $units limited product id => units a piece takes
 * @param  array $left  limited product id => units left
 * @return int|null
 */
function pg_preorder_most(array $units, array $left)
{
    $most = null;

    foreach ($units as $limited_id => $per_piece) {
        if (isset($left[$limited_id])) {
            $pieces = (int) floor(max(0, (int) $left[$limited_id]) / max(1, (int) $per_piece));
            $most = ($most === null) ? $pieces : min($most, $pieces);
        }
    }

    return $most;
}

/**
 * How many each line of a cart may have: the lines share what is left in
 * their order. A line left with fewer than its product's minimum quantity
 * gets none. Pure.
 *
 * @param  array $lines rows with id, quantity, minimum and units (limited
 *                      product id => units a piece takes)
 * @param  array $left  limited product id => units left
 * @return array line id => pieces
 */
function pg_preorder_cart_allowance(array $lines, array $left)
{
    $allowance = array();

    foreach ($lines as $line) {
        $quantity = (int) $line['quantity'];
        $most = pg_preorder_most($line['units'], $left);
        $allowed = ($most === null) ? $quantity : min($quantity, $most);

        if (($allowed < $quantity) && ($allowed < (int) $line['minimum'])) {
            $allowed = 0;
        }

        foreach ($line['units'] as $limited_id => $per_piece) {
            if (isset($left[$limited_id])) {
                $left[$limited_id] -= $allowed * max(1, (int) $per_piece);
            }
        }

        $allowance[$line['id']] = $allowed;
    }

    return $allowance;
}

/**
 * Whether nobody can pre-order a product any more: it is on pre-order and a
 * limit it draws on is reached. The row comes with pg_preorder_select_sql();
 * one without its preorder_product_id is never full. Each product is counted
 * once a request, and only when its row can have a limit.
 *
 * @param  array  $product
 * @param  string $today
 * @return bool
 */
function pg_preorder_full($product, $today)
{
    static $full = array();

    $product_id = is_array($product) ? (int) ($product['preorder_product_id'] ?? 0) : 0;

    if (($product_id <= 0)
        || (!isset($product['preorder_limit']) && empty($product['preorder_parts_date']))
        || (pg_preorder_active_date($product, $today) === '')) {
        return false;
    }

    if (!isset($full[$product_id])) {
        $draws = pg_preorder_draws(array($product_id));
        $left = pg_preorder_draws_left($draws, (int) ($_SESSION['ecommerce']['order_id'] ?? 0));
        $full[$product_id] = (pg_preorder_most($draws[$product_id] ?? array(), $left) === 0);
    }

    return $full[$product_id];
}

/**
 * What a product whose pre-order is full says in place of its day. Plain text.
 *
 * @return string
 */
function pg_preorder_full_label()
{
    return (string) lang('The pre-order is full');
}

/**
 * Why a quantity cannot be pre-ordered, '' when it can. Plain text.
 *
 * @param  int|null $most    the most the limits allow, the cart's included
 * @param  int      $wanted  pieces asked for now
 * @param  int      $in_cart pieces of the product already in the cart
 * @return string
 */
function pg_preorder_wanted_text($most, $wanted, $in_cart)
{
    if (($most === null) || (((int) $wanted + (int) $in_cart) <= (int) $most)) {
        return '';
    }

    if ((int) $most <= 0) {
        return (string) lang('The pre-order of this product is full.');
    }

    if ((int) $in_cart > 0) {
        return (string) lang(array('string' => 'Only {var:1} can still be pre-ordered, and your cart holds {var:2}.', 'vars' => array((int) $most, (int) $in_cart)));
    }

    return (string) lang(array('string' => 'Only {var:1} can still be pre-ordered; please lower the quantity.', 'vars' => array((int) $most)));
}

/**
 * pg_preorder_wanted_text() for a quantity of a product outside a cart (the
 * counter sale).
 *
 * @param  int $product_id
 * @param  int $wanted
 * @return string
 */
function pg_preorder_wanted_refusal($product_id, $wanted)
{
    $draws = pg_preorder_draws(array($product_id));

    return $draws ? pg_preorder_wanted_text(pg_preorder_most($draws[(int) $product_id], pg_preorder_draws_left($draws, 0)), $wanted, 0) : '';
}

/**
 * An order's active lines that draw on a limit, for the cart check and the
 * claim before the payment.
 *
 * @param  int $order_id
 * @return array array(lines => rows with units, draws)
 */
function pg_preorder_order_lines($order_id)
{
    if (((int) $order_id <= 0) || !pg_preorder_limit_ready()) {
        return array('lines' => array(), 'draws' => array());
    }

    $rows = db_items("SELECT order_items.id, order_items.product_id, order_items.quantity,
            products.name, products.short_description, products.minimum_quantity AS minimum,
            ship_tos.id AS ship_to_id, ship_tos.complete AS ship_to_complete
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");
    $rows = is_array($rows) ? $rows : array();
    $draws = pg_preorder_draws(array_column($rows, 'product_id'));
    $lines = array();

    foreach ($rows as $row) {
        if (isset($draws[(int) $row['product_id']])) {
            $lines[] = array('units' => $draws[(int) $row['product_id']]) + $row;
        }
    }

    return array('lines' => $lines, 'draws' => $draws);
}

/**
 * The units an order takes of each limited pre-order, limited product id =>
 * units: what pg_stock_hold_place() claims.
 *
 * @param  int $order_id
 * @return array
 */
function pg_preorder_order_needs($order_id)
{
    $needs = array();
    $order = pg_preorder_order_lines($order_id);

    foreach ($order['lines'] as $line) {
        foreach ($line['units'] as $limited_id => $per_piece) {
            $needs[$limited_id] = ($needs[$limited_id] ?? 0) + max(0, (int) $line['quantity']) * (int) $per_piece;
        }
    }

    return array_filter($needs);
}

/**
 * Why a quantity of a product cannot join the visitor's cart, '' when it can:
 * the cart's other lines draw on the same limits first.
 *
 * @param  int $product_id
 * @param  int $quantity
 * @return string
 */
function pg_preorder_add_refusal($product_id, $quantity)
{
    $product_id = (int) $product_id;
    $draws = pg_preorder_draws(array($product_id));

    if (!$draws) {
        return '';
    }

    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $left = pg_preorder_draws_left($draws, $order_id);
    $in_cart = 0;
    $order = pg_preorder_order_lines($order_id);

    foreach ($order['lines'] as $line) {
        if ((int) $line['product_id'] === $product_id) {
            $in_cart += (int) $line['quantity'];
            continue;
        }

        foreach ($line['units'] as $limited_id => $per_piece) {
            if (isset($left[$limited_id])) {
                $left[$limited_id] -= (int) $line['quantity'] * (int) $per_piece;
            }
        }
    }

    return pg_preorder_wanted_text(pg_preorder_most($draws[$product_id], $left), $quantity, $in_cart);
}

/**
 * The refusals of a counter sale's or an API order's lines, line id =>
 * sentence: the lines share what is left.
 *
 * @param  array $lines rows with id, product_id, quantity
 * @return array
 */
function pg_preorder_line_errors(array $lines)
{
    $draws = pg_preorder_draws(array_column($lines, 'product_id'));

    if (!$draws) {
        return array();
    }

    $asked = array();

    foreach ($lines as $line) {
        if (isset($draws[(int) $line['product_id']])) {
            $asked[] = array('id' => $line['id'], 'quantity' => (int) $line['quantity'], 'minimum' => 0, 'units' => $draws[(int) $line['product_id']]);
        }
    }

    $allowance = pg_preorder_cart_allowance($asked, pg_preorder_draws_left($draws, 0));
    $errors = array();

    foreach ($asked as $line) {
        $text = pg_preorder_wanted_text($allowance[$line['id']], $line['quantity'], 0);

        if ($text !== '') {
            $errors[$line['id']] = $text;
        }
    }

    return $errors;
}

/**
 * The cart's lines against the limits, for check_inventory(): a line past
 * what is left is shortened, or removed when none is left for it, with a
 * notice that says how many can still be had.
 *
 * @param  object $liveform
 * @return void
 */
function pg_preorder_cart_check($liveform)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $order = pg_preorder_order_lines($order_id);

    if (!$order['lines']) {
        return;
    }

    $left = pg_preorder_draws_left($order['draws'], $order_id);
    $allowance = pg_preorder_cart_allowance($order['lines'], $left);

    foreach ($order['lines'] as $line) {
        $allowed = $allowance[$line['id']];

        if ($allowed >= (int) $line['quantity']) {
            continue;
        }

        $name = h(pg_tr_data_text(pg_product_store_name($line['short_description'], $line['name'])));
        $claimed = false;

        foreach (array_keys($line['units']) as $limited_id) {
            $claimed = $claimed || (pg_preorder_claimed($limited_id, $order_id) > 0);
        }

        $held_words = pg_stock_hold_notice_words($claimed);

        if ($allowed <= 0) {
            $most = (int) pg_preorder_most($line['units'], $left);
            remove_order_item($line['id']);
            $liveform->add_notice((($most > 0)
                ? lang(array('string' => '{var:1} has been removed from your order: only {var:2} can still be pre-ordered.', 'vars' => array($name, $most)))
                : lang(array('string' => '{var:1} has been removed from your order because its pre-order is full.', 'vars' => array($name)))) . $held_words);
            continue;
        }

        db("UPDATE order_items SET quantity = '" . (int) $allowed . "' WHERE id = '" . (int) $line['id'] . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
        pg_pfu_quantity_lowered($line['id'], $line['quantity'], $allowed);

        if (($line['ship_to_id'] != '') && ($line['ship_to_complete'] == 1)) {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            update_shipping_cost_for_ship_to($line['ship_to_id']);
        }

        $liveform->add_notice(lang(array('string' => 'The quantity of {var:1} has been lowered to {var:2}: no more can be pre-ordered.', 'vars' => array($name, (int) $allowed))) . $held_words);
    }
}
