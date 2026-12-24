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
 * order mails say "Pre-order, ships from <date>", and a requested arrival
 * date of the checkout may not fall before the date. The general job clears
 * the flag once the date has come or the stock is in; the back order switch
 * stays as it is.
 *
 * A bundle ships when its last product does: beside a pre-order of its own it
 * takes the latest pre-order date still to come among its products, read
 * live as preorder_parts_date (pg_preorder_parts_date_sql()), so a product
 * put on pre-order later moves the bundle too. A placed line keeps its date.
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
 * The columns for a SELECT on the products table (or its alias), with a
 * comma in front: the product's two and, once there are bundles,
 * preorder_parts_date. Before the upgrade the same names with "no
 * pre-order", so a reader needs no second branch.
 *
 * @param  string    $table   The products table's name or alias in the query.
 * @param  bool      $ready   pg_product_preorder_ready()
 * @param  bool|null $bundles null reads pg_bundles_ready()
 * @return string
 */
function pg_preorder_select_sql($table, $ready, $bundles = null)
{
    $table = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $table));

    if (!$ready || ($table === '')) {
        return ', 0 AS preorder, NULL AS preorder_date';
    }

    $bundles = ($bundles === null) ? pg_bundles_ready() : $bundles;

    return ', ' . $table . '.preorder, ' . $table . '.preorder_date' . ($bundles ? ', ' . pg_preorder_parts_date_sql($table) . ' AS preorder_parts_date' : '');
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
    return "IF(" . $table . ".bundle = 1 AND (" . $table . ".inventory = 0 OR " . $table . ".inventory_quantity > 0 OR " . $table . ".backorder = 1),
            (SELECT MAX(bundle_part.preorder_date)
            FROM product_bundle_items
            INNER JOIN products AS bundle_part ON bundle_part.id = product_bundle_items.product_id
            WHERE product_bundle_items.bundle_id = " . $table . ".id AND bundle_part.preorder = 1
                AND NOT (bundle_part.inventory = 1 AND bundle_part.inventory_quantity > 0)), NULL)";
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

    $row = db_item("SELECT products.inventory, products.inventory_quantity" . pg_preorder_select_sql('products', true) . "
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
 * today; turned off, the date is not read.
 *
 * @param  bool   $on
 * @param  mixed  $date
 * @param  string $today YYYY-MM-DD in the site's time zone.
 * @return string
 */
function pg_preorder_problem($on, $date, $today)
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

    return '';
}

/**
 * The columns the product screen stores from its form. Turning pre-order on
 * turns the back order on with it: that is the path that sells the product
 * before its stock arrives. A date that cannot be read is never stored;
 * pg_preorder_problem() refused the form before this runs.
 *
 * @param  array $post
 * @return array
 */
function pg_preorder_from_post($post)
{
    $on = !empty($post['preorder']);
    $date = pg_preorder_date_parse(isset($post['preorder_date']) ? $post['preorder_date'] : '');

    if (!$on || ($date === false) || ($date === '')) {
        return array('preorder' => 0, 'preorder_date' => null);
    }

    return array('preorder' => 1, 'preorder_date' => $date, 'backorder' => 1);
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
 * A pre-order date as the site prints dates.
 *
 * @param  string $date YYYY-MM-DD
 * @return string
 */
function pg_preorder_date_text($date)
{
    if (function_exists('prepare_form_data_for_output')) {
        return (string) prepare_form_data_for_output($date, 'date', false);
    }

    return (string) $date;
}

/**
 * "Pre-order, ships from <date>" for a product row whose pre-order runs,
 * else ''. Plain text: escape it where it goes into HTML.
 *
 * @param  array  $product
 * @param  string $today
 * @return string
 */
function pg_preorder_label($product, $today)
{
    $date = pg_preorder_active_date($product, $today);

    if ($date === '') {
        return '';
    }

    return (string) lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array(pg_preorder_date_text($date))));
}

/**
 * The catalog widgets' pre-order tokens of a product row, next to the
 * __out_of_stock family: __preorder ('1' or '0'), __preorder_date (the date
 * as the site prints it) and __preorder_label; both texts '' when none runs.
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
        '__preorder_label' => pg_preorder_label($product, $today),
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

    return "SELECT products.inventory, products.inventory_quantity" . pg_preorder_select_sql('products', true, $bundles) . "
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
 * or the stock is in. The flag is cleared, the date and the back order stay.
 *
 * @param  string $today
 * @param  int    $limit
 * @return string
 */
function pg_preorder_end_sql($today, $limit)
{
    $today = pg_preorder_date_parse((string) $today);

    if (($today === false) || ($today === '')) {
        $today = '1970-01-01';
    }

    return "UPDATE products SET preorder = 0
        WHERE preorder = 1
        AND (preorder_date IS NULL OR preorder_date <= '" . $today . "'
            OR (inventory = 1 AND inventory_quantity > 0))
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
 * The "Pre-order, ships from <date>" note of a placed order's line, else ''.
 * Once the line can hold its date, the note is the line's own: a line sold
 * from stock says nothing after its product goes on pre-order, and a line
 * sold on pre-order keeps its note after the stock comes in; a line placed
 * before the upgrade has no date and no note. Before the upgrade the note is
 * decided from today's product as before; so it is in the order's receipt
 * e-mail, which is drawn just before the line is given its date. Plain text.
 *
 * @param  array  $row        line_preorder_date, and the product's preorder,
 *                            preorder_date, inventory, inventory_quantity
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

    return (string) lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array(pg_preorder_date_text($date))));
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
 * last of the products it was sold with, whatever the bundle holds today.
 * Never NULL, so it can be negated: a line whose product was deleted does not
 * wait.
 *
 * @param  string    $today YYYY-MM-DD in the site's time zone.
 * @param  bool|null $parts null reads whether the sale keeps a bundle's contents
 * @return string
 */
function pg_preorder_line_waits_sql($today, $parts = null)
{
    $parts = ($parts === null) ? pg_schema_has('order_item_components') : $parts;

    return "(order_items.preorder_date IS NOT NULL
                AND ((IFNULL(products.preorder, 0) = 1
                    AND IFNULL(products.preorder_date, '1970-01-01') > '" . e($today) . "'
                    AND NOT (IFNULL(products.inventory, 0) = 1 AND IFNULL(products.inventory_quantity, 0) > 0))" . ($parts ? "
                    OR EXISTS (SELECT 1 FROM order_item_components
                        INNER JOIN products AS sold_part ON sold_part.id = order_item_components.product_id
                        WHERE order_item_components.order_item_id = order_items.id
                            AND sold_part.preorder = 1 AND sold_part.preorder_date > '" . e($today) . "'
                            AND NOT (sold_part.inventory = 1 AND sold_part.inventory_quantity > 0))" : '') . "))";
}

/**
 * The day a line sold on pre-order could be sent from, as an SQL expression
 * over order_items and products: the product's own day, which may have been
 * moved since the sale, else the line's; for a bundle the latest day of the
 * products it was sold with when that is later.
 *
 * @param  bool|null $parts as pg_preorder_line_waits_sql()
 * @return string
 */
function pg_preorder_line_day_sql($parts = null)
{
    $parts = ($parts === null) ? pg_schema_has('order_item_components') : $parts;
    $day = 'IFNULL(products.preorder_date, order_items.preorder_date)';

    return $parts ? "GREATEST(" . $day . ", IFNULL((SELECT MAX(sold_part.preorder_date) FROM order_item_components
                INNER JOIN products AS sold_part ON sold_part.id = order_item_components.product_id
                WHERE order_item_components.order_item_id = order_items.id), '1970-01-01'))" : $day;
}

/**
 * A condition on ship_tos: every line the address has is an advance order
 * whose product is not out yet, so there is nothing to pick or to put a
 * carrier label on. An address with one line that ships now does not wait.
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
            AND NOT EXISTS (" . $lines . " AND NOT " . $waits . "))";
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
    if (!pg_preorder_address_ready()
        || !db_value("SELECT 1 FROM products WHERE preorder_date >= '" . e(date('Y-m-d', (int) $now - ((int) $days * 86400))) . "' LIMIT 1")
    ) {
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
 * How many days back an order that became ready to send within the last
 * $days may have been placed: $days itself, or PG_PREORDER_ORDER_DAYS while
 * a product's pre-order day falls in them, as an advance order is placed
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

    $since = date('Y-m-d', (int) $now - ((int) $ready_days * 86400));

    return db_value("SELECT 1 FROM products WHERE preorder_date >= '" . e($since) . "' LIMIT 1")
        ? max($days, PG_PREORDER_ORDER_DAYS) : $days;
}

/**
 * The pre-order notes of products by their ids, for the classic shop pages
 * (catalog, catalog detail, order form, cart, express order, order preview):
 * product id => pg_preorder_label(), only the products whose pre-order runs.
 * One query for a whole list, none before the upgrade. Plain text.
 *
 * @param  array $product_ids
 * @return array
 */
function pg_preorder_labels($product_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $product_ids), function ($id) {
        return $id > 0;
    })));

    if (!$ids || !pg_product_preorder_ready()) {
        return array();
    }

    $rows = db_items(pg_preorder_labels_sql($ids, pg_bundles_ready()));

    return pg_preorder_labels_of(is_array($rows) ? $rows : array(), pg_preorder_today());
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
    return "SELECT products.id, products.inventory, products.inventory_quantity" . pg_preorder_select_sql('products', true, $bundles) . "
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
 * that have one, so each line keeps the date it was sold with.
 *
 * @param  int $order_id
 * @return array
 */
function pg_preorder_order_labels($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_product_preorder_ready()) {
        return array();
    }

    $line_ready = pg_order_item_preorder_ready();

    $rows = db_items("SELECT order_items.id AS order_item_id, products.inventory, products.inventory_quantity"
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
 * " - Pre-order, ships from <date>", or ''. Plain text.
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

    return pg_preorder_rows_labelled($rows, $id_key, pg_preorder_labels($ids));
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
