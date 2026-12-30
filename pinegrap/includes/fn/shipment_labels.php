<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Shipment labels - the labels a carrier label service opened for an order's
 * address, kept beside its parcels.
 *
 * One shipment_labels row per label: the service's reference (its own id of
 * the shipment, what label(), cancel() and track() are asked with), the
 * barcode, the driver, the parcel it belongs to by (ship_to_id, number) and
 * the document's file name. The parcel row itself stays the same whichever
 * service opened it: the tracking number reaches shipping_tracking_numbers
 * only through pg_shipment_record() (includes/fn/shipping.php), and a row
 * here outlives a parcel row pruned or renumbered.
 *
 * The document is a file under data/shipping_labels/, which the server rules
 * close to the web; only shipment_label.php hands it out, to whoever may open
 * the order. It holds the recipient's address, so it is kept only as long as
 * printing needs it: the daily sweep removes it 30 days after the parcel was
 * delivered or the label cancelled and 90 days after it was made at the
 * latest, and marks the row (label_removed_at). The row stays with the order;
 * a reprint after that asks the service for the label again by reference.
 * An erasure removes the files and keeps the rows (the reference and the
 * barcode name nobody); deleting the order removes both.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

// A label's file is kept this many days after the parcel was delivered or
// the label cancelled...
define('PG_SHIPMENT_LABEL_KEEP_DAYS', 30);

// ...and never longer than this many days after it was made.
define('PG_SHIPMENT_LABEL_KEEP_DAYS_MAX', 90);

// Rows the daily sweep looks at in one run; a full batch runs again on the
// next tick of the general job.
define('PG_SHIPMENT_LABEL_SWEEP_LIMIT', 500);

/**
 * The states a label row takes. A failed row marks an address whose
 * automatic label could not be made (includes/fn/shipment_label_auto.php):
 * it has no number, no document and is never active. An asked row is written
 * before the service is asked for a label (pg_shipment_label_ask()) and
 * filled in from its answer; one that stands is a label the service did not
 * say it made, or a request cut in the middle.
 *
 * @return array
 */
function pg_shipment_label_states()
{
    return array('active', 'cancelled', 'failed', 'asked');
}

/**
 * Whether the shipment_labels table exists (files land before the upgrade).
 *
 * @return bool
 */
function pg_shipment_labels_ready()
{
    return pg_schema_has('shipment_labels', 'label_removed_at');
}

/**
 * Whether a label can name the return request it was made for (11.0.126).
 *
 * @return bool
 */
function pg_shipment_labels_link_returns()
{
    return pg_schema_has('shipment_labels', 'order_return_id');
}

/**
 * The folder the documents are kept in.
 *
 * @return string
 */
function pg_shipment_label_dir()
{
    return PG_FUNCTIONS_DIR . '/data/shipping_labels';
}

/**
 * The file name of a label's document: the order, the address, the driver
 * and a digest of the reference, so two labels never share a file and
 * nothing the service sent is written into a path. Pure.
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $driver    a valid driver key
 * @param string $reference the service's reference
 * @param string $format    pdf, zpl or svg
 * @return string '' when a part cannot be used
 */
function pg_shipment_label_file_name($order_id, $ship_to_id, $driver, $reference, $format)
{
    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;
    $reference = (string) $reference;

    if (($order_id <= 0) || ($ship_to_id < 0) || !pg_label_key_valid($driver) || ($reference === '')
        || !in_array($format, pg_label_formats(), true)) {
        return '';
    }

    return $order_id . '_' . $ship_to_id . '_' . $driver . '_' . substr(sha1($driver . "\n" . $reference), 0, 16) . '.' . $format;
}

/**
 * Whether a stored file name is one pg_shipment_label_file_name() could have
 * made: no folder, no dot but the extension's. Pure.
 *
 * @param mixed $name
 * @return bool
 */
function pg_shipment_label_file_safe($name)
{
    return is_string($name)
        && (strlen($name) <= 100)
        && (preg_match('/^[0-9]+_[0-9]+_[a-z][a-z0-9_]*_[0-9a-f]{16}\.(pdf|zpl|svg)$/', $name) === 1);
}

/**
 * The full path of a stored file name, '' for a name that is not safe.
 *
 * @param string $name
 * @return string
 */
function pg_shipment_label_path($name)
{
    return pg_shipment_label_file_safe($name) ? pg_shipment_label_dir() . '/' . $name : '';
}

/**
 * The carrier an address ships with: the one its shipping method names, else
 * the one the method code the customer chose spells. Pure.
 *
 * @param string $method_carrier shipping_methods.carrier
 * @param string $method_code    ship_tos.shipping_method_code
 * @return string carrier key, '' when neither names one
 */
function pg_shipment_label_carrier($method_carrier, $method_code)
{
    $method_carrier = trim((string) $method_carrier);

    if (pg_shipping_carrier_exists($method_carrier)) {
        return $method_carrier;
    }

    return pg_shipping_method_carrier((string) $method_code);
}

/**
 * The driver that opens the label of a carrier: the first that ships with
 * it; for an address whose carrier is not known, the first driver (the
 * service then picks the carrier). A carrier no driver ships with gets none,
 * so a parcel is never handed to another carrier than the one the customer
 * chose. Pure.
 *
 * @param string $carrier
 * @param array  $drivers key => list of carrier keys (pg_shipment_label_drivers())
 * @return string driver key, '' when none fits
 */
function pg_shipment_label_driver_pick($carrier, $drivers)
{
    $carrier = (string) $carrier;

    foreach ((array) $drivers as $key => $carriers) {
        if (($carrier === '') || in_array($carrier, (array) $carriers, true)) {
            return (string) $key;
        }
    }

    return '';
}

/**
 * The driver a label of an address is made with: the one its shipping
 * method is linked to while that driver is ready, else the one that ships
 * with the method's carrier (pg_shipment_label_driver_pick()). Pure.
 *
 * @param string $method_driver shipping_methods.label_driver
 * @param string $carrier       pg_shipment_label_carrier()
 * @param array  $drivers       pg_shipment_label_drivers()
 * @return string driver key, '' when none fits
 */
function pg_shipment_label_method_driver($method_driver, $carrier, $drivers)
{
    $method_driver = (string) $method_driver;

    if (($method_driver !== '') && array_key_exists($method_driver, (array) $drivers)) {
        return $method_driver;
    }

    return pg_shipment_label_driver_pick($carrier, $drivers);
}

/**
 * The driver a person chose in the Create Label chooser, when the chooser
 * applies: the address's method names no carrier and links no driver, and
 * the chosen driver is ready. Otherwise the pick stands. Pure.
 *
 * @param string $chosen        the posted driver key, '' for none
 * @param string $carrier       pg_shipment_label_carrier()
 * @param string $method_driver shipping_methods.label_driver
 * @param array  $drivers       pg_shipment_label_drivers()
 * @param string $pick          pg_shipment_label_method_driver()
 * @return string driver key
 */
function pg_shipment_label_chosen_driver($chosen, $carrier, $method_driver, $drivers, $pick)
{
    $chosen = (string) $chosen;

    if (($chosen === '') || ((string) $carrier !== '') || ((string) $method_driver !== '') || !array_key_exists($chosen, (array) $drivers)) {
        return (string) $pick;
    }

    return $chosen;
}

/**
 * The service a label is asked for: the linked service of the address's
 * shipping method when the label is made with the linked driver, else ''
 * (the account's service, or the cheapest offer). Pure.
 *
 * @param array  $ship_to ship_tos row with method_label_driver and method_label_service
 * @param string $driver  The driver the label is made with
 * @return string
 */
function pg_shipment_label_method_service($ship_to, $driver)
{
    if (!is_array($ship_to) || !isset($ship_to['method_label_driver'], $ship_to['method_label_service'])) {
        return '';
    }

    return ((string) $ship_to['method_label_driver'] === (string) $driver) ? trim((string) $ship_to['method_label_service']) : '';
}

/**
 * The drivers that are switched on, set up and able to open a shipment, with
 * the carriers each ships with.
 *
 * @return array key => list of carrier keys
 */
function pg_shipment_label_drivers()
{
    $drivers = array();

    foreach (array_keys(pg_label_drivers()) as $key) {
        if (pg_label_can($key, 'create') && pg_label_ready($key)) {
            $info = pg_label_info($key);
            $drivers[$key] = $info['carriers'];
        }
    }

    return $drivers;
}

/**
 * The marketplace layer (includes/api/outbound/labels.php), loaded once for a
 * request that ran init.php. The label a marketplace makes for its own
 * carrier (Trendyol's common label) is kept here like a carrier label
 * service's, and is asked for and read again through that layer.
 *
 * @return bool whether it is there
 */
function pg_shipment_label_marketplace_ready()
{
    if (!function_exists('mp_label_ship_to') && defined('PG_INIT_LOADED')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/labels.php');
    }

    return function_exists('mp_label_ship_to');
}

/**
 * Whether a marketplace account has its packages' labels made by the
 * marketplace (mp_label_accounts_offer()), so the orders list offers the bulk
 * label buttons without a carrier label service. The marketplace layer is
 * loaded only when an active account exists. Once a request.
 *
 * @return bool
 */
function pg_shipment_label_marketplace_offers()
{
    static $offers = null;

    if ($offers === null) {
        $offers = pg_shipment_labels_ready()
            && ((int) db_value("SELECT COUNT(*) FROM marketplace_accounts WHERE status = 'active'") > 0)
            && pg_shipment_label_marketplace_ready()
            && mp_label_accounts_offer(mp_accounts('', 'active'));
    }

    return $offers;
}

/**
 * The marketplace's label of an order's address (mp_label_ship_to()): offer
 * ('create' while the marketplace makes the label of this package now,
 * 'print' or '' once it has one), carried (its carrier takes the parcel
 * without that label), label_id, map_id, account_id, provider and
 * name. null for an address of an order no marketplace brought in; the
 * marketplace layer is loaded only for one that did.
 *
 * @param int $ship_to_id
 * @return array|null
 */
function pg_shipment_label_marketplace($ship_to_id)
{
    if (!pg_shipment_labels_ready()) {
        return null;
    }

    $order_id = (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . (int) $ship_to_id . "'");

    if (($order_id <= 0)
        || ((int) db_value("SELECT COUNT(*) FROM marketplace_order_map WHERE order_id = '" . $order_id . "'") === 0)
        || !pg_shipment_label_marketplace_ready()) {
        return null;
    }

    return mp_label_ship_to((int) $ship_to_id);
}

/**
 * The name a label's maker is shown by: the carrier label service's, else
 * the marketplace's whose label it is, else the key.
 *
 * @param string $key shipment_labels.driver
 * @return string
 */
function pg_shipment_label_driver_name($key)
{
    $key = (string) $key;
    $driver = pg_label_driver($key);

    if ($driver !== null) {
        return $driver['label'];
    }

    if (pg_label_key_valid($key) && pg_shipment_label_marketplace_ready() && mp_provider_is_valid($key)) {
        return mp_provider_name($key);
    }

    return $key;
}

/**
 * When a label's file is due to go: 30 days after the parcel was delivered
 * or the label cancelled, whichever came first, and 90 days after the label
 * was made at the latest. Pure.
 *
 * @param int $created_at
 * @param int $delivered_at  0 while the parcel is on its way
 * @param int $cancelled_at  0 for a label not cancelled
 * @return int unix time
 */
function pg_shipment_label_expires_at($created_at, $delivered_at, $cancelled_at)
{
    $day = 86400;
    $expires = (int) $created_at + (PG_SHIPMENT_LABEL_KEEP_DAYS_MAX * $day);

    foreach (array((int) $delivered_at, (int) $cancelled_at) as $ended) {
        if ($ended > 0) {
            $expires = min($expires, $ended + (PG_SHIPMENT_LABEL_KEEP_DAYS * $day));
        }
    }

    return $expires;
}

/**
 * The one parcel of a label or a live rate, from its lines. Weights and sizes
 * are kept in pounds and inches (products.weight, length, width, height) and
 * go to the service in kilograms and centimetres: the weight of every line,
 * the largest length, width and height of a line. A parcel with no weight
 * goes as 1 kg and a missing size as 10 cm, so the service never refuses an
 * empty parcel; the operator corrects it at the service when it matters.
 * Pure.
 *
 * @param array $items list of quantity, weight, length, width, height
 * @return array length, width, height (cm), weight (kg)
 */
function pg_shipment_label_parcel($items)
{
    $number = function ($source, $name) {
        return (is_array($source) && isset($source[$name]) && is_scalar($source[$name])) ? (float) trim((string) $source[$name]) : 0.0;
    };

    $weight = 0.0;
    $size = array('length' => 0.0, 'width' => 0.0, 'height' => 0.0);

    foreach ((array) $items as $item) {
        $quantity = max(1, (int) $number($item, 'quantity'));
        $weight += $number($item, 'weight') * $quantity;

        foreach ($size as $dimension => $largest) {
            $size[$dimension] = max($largest, $number($item, $dimension));
        }
    }

    $parcel = array();

    foreach ($size as $dimension => $inches) {
        $parcel[$dimension] = ($inches > 0) ? round($inches * 2.54, 2) : 10.0;
    }

    $parcel['weight'] = ($weight > 0) ? round($weight * 0.45359237, 3) : 1.0;

    return $parcel;
}

/**
 * The create() shipment of an address, from its rows; its parcel is
 * pg_shipment_label_parcel()'s. Pure.
 *
 * @param array $order   order_number, billing_email_address, currency (the
 *                       base one), charged_currency (orders.charged_currency,
 *                       the currency the line prices are in when not '')
 * @param array $ship_to the ship_tos row (first_name, last_name, company,
 *                       address_1, address_2, city, state, zip_code,
 *                       country, phone_number) and total (minor units)
 * @param array $items   list of product_name, quantity, weight, length, width, height,
 *                       and for a customs declaration price (minor units),
 *                       hs_code, origin_country, sku (products.name),
 *                       description (products.short_description, null
 *                       for a product deleted since)
 * @param string $state_code the province's plate number, TR-34 or 34
 * @param bool  $return
 * @return array
 */
function pg_shipment_label_shipment($order, $ship_to, $items, $state_code = '', $return = false)
{
    $text = function ($source, $name) {
        return (is_array($source) && isset($source[$name]) && is_scalar($source[$name])) ? trim((string) $source[$name]) : '';
    };

    $name = trim($text($ship_to, 'first_name') . ' ' . $text($ship_to, 'last_name'));

    $company = $text($ship_to, 'company');

    // A company with nobody named is the name itself, not written twice.
    if ($name === '') {
        $name = $company;
        $company = '';
    }

    // Nor is a company that is the person's own name, in any letter case.
    if (pg_list_search_fold($company) === pg_list_search_fold($name)) {
        $company = '';
    }

    $lines = array();
    $goods = array();

    foreach ((array) $items as $item) {
        $quantity = max(1, (int) $text($item, 'quantity'));

        if ($text($item, 'product_name') !== '') {
            $lines[] = array('title' => $text($item, 'product_name'), 'quantity' => $quantity);
        }

        // Every line, for a customs declaration (pg_label_customs_lines()):
        // the unit weight in kilograms. The goods are named by the product's
        // name (the screen's Product Name); order_items.product_name holds
        // the Product ID / SKU, which tells customs nothing. A product
        // deleted since keeps the line's own copy.
        $goods[] = array(
            'name'           => ($text($item, 'description') !== '') ? $text($item, 'description') : $text($item, 'product_name'),
            'quantity'       => $quantity,
            'price'          => (int) round((float) $text($item, 'price')),
            'weight'         => round(((float) $text($item, 'weight')) * 0.45359237, 3),
            'hs_code'        => $text($item, 'hs_code'),
            'origin_country' => strtoupper($text($item, 'origin_country')),
            'sku'            => $text($item, 'sku'),
        );
    }

    return array(
        'order_number' => $text($order, 'order_number'),
        'recipient'    => array(
            'name'       => $name,
            'company'    => $company,
            'email'      => pg_privacy_shown_address($text($order, 'billing_email_address')),
            'phone'      => $text($ship_to, 'phone_number'),
            'address_1'  => $text($ship_to, 'address_1'),
            'address_2'  => $text($ship_to, 'address_2'),
            'city'       => $text($ship_to, 'city'),
            // '' on a site without ship_tos.district or an order without one.
            'district'   => $text($ship_to, 'district'),
            'state'      => $text($ship_to, 'state'),
            'state_code' => (string) $state_code,
            'zip'        => $text($ship_to, 'zip_code'),
            'country'    => strtoupper($text($ship_to, 'country')),
        ),
        'parcel'       => pg_shipment_label_parcel($items),
        'items'        => $lines,
        'goods'        => $goods,
        'total'        => (int) $text($ship_to, 'total'),
        // The lines are stored in the currency the order was charged in.
        'currency'     => (pg_order_currency_code($text($order, 'charged_currency')) !== '')
            ? pg_order_currency_code($text($order, 'charged_currency'))
            : strtoupper($text($order, 'currency')),
        'service'      => '',
        'return'       => (bool) $return,
        // Minor units the carrier collects on delivery, set by the caller
        // (pg_shipment_label_collect()); 0 for none.
        'collect'      => 0,
    );
}

/**
 * What a label collects from the recipient on delivery, in minor units
 * (pure): a cash-on-delivery order's unpaid remainder (pg_order_is_cod(),
 * pg_order_cod_remainder()), on the order's first outbound label only. An
 * order with another active outbound label has its money collected by that
 * one; a return label collects nothing.
 *
 * @param array $order        payment_method, erp_on_account, id or hands_over,
 *                            paid_at, total, gift_card_short
 * @param bool  $event_on     pg_cod_event_on()
 * @param int   $other_labels the order's other active outbound labels
 * @param bool  $return
 * @return int
 */
function pg_shipment_label_collect($order, $event_on, $other_labels, $return)
{
    $order = is_array($order) ? $order : array();

    if ($return || ((int) $other_labels > 0)
        || !pg_order_row_is_cod($order, $event_on)) {
        return 0;
    }

    return pg_order_cod_remainder($order);
}

/**
 * The first active outbound label of an address, which has one before
 * another is made only when its parcel came back. Pure.
 *
 * @param int $ship_to_id
 * @return string a scalar subquery's SQL, NULL without a label
 */
function pg_shipment_label_own_first_sql($ship_to_id)
{
    return "SELECT MIN(own.id) FROM shipment_labels AS own
        WHERE (own.ship_to_id = '" . (int) $ship_to_id . "') AND (own.state = 'active') AND (own.is_return = '0')";
}

/**
 * pg_shipment_label_collect() for an order's address, read from the
 * database: the order's payment columns (each only where the schema has it)
 * and its other active outbound labels. The order's first label collects, so
 * a parcel sent again collects when the one that came back was to.
 *
 * @param int  $order_id
 * @param int  $ship_to_id
 * @param bool $return
 * @return int
 */
function pg_shipment_label_collect_for($order_id, $ship_to_id, $return)
{
    $event_on = pg_cod_event_on();

    if ($return || !$event_on) {
        return 0;
    }

    $columns = array('id', 'payment_method', 'total');

    foreach (array('paid_at', 'erp_on_account', 'gift_card_short') as $column) {
        if (pg_schema_has('orders', $column)) {
            $columns[] = $column;
        }
    }

    $order = db_item("SELECT " . implode(', ', $columns) . " FROM orders WHERE id = '" . (int) $order_id . "'");

    if ($order) {
        $order['received'] = pg_order_erp_received((int) $order_id);
        $order['returned'] = pg_order_erp_returned((int) $order_id);
    }

    $others = (int) db_value(
        "SELECT COUNT(*) FROM shipment_labels
        WHERE (order_id = '" . (int) $order_id . "') AND (ship_to_id <> '" . (int) $ship_to_id . "')
            AND (state = 'active') AND (is_return = '0')
            AND (id < COALESCE((" . pg_shipment_label_own_first_sql($ship_to_id) . "), id + 1))");

    return pg_shipment_label_collect($order ?: array(), $event_on, $others, false);
}

/**
 * The refusal of an outbound label that would leave a cash-on-delivery
 * order's money uncollected: an amount to collect, a driver that does not
 * collect (its info() declares no collects) and no confirmation from the
 * person who asked. Confirmed, the label is made and says it went without
 * collection. Pure.
 *
 * @param int    $collect     pg_shipment_label_collect_for(), minor units
 * @param bool   $collects    pg_label_info() collects of the driver
 * @param bool   $confirmed   the person confirmed a label without collection
 * @param string $driver_name the driver's label
 * @param string $amount_text the amount written with its currency
 * @return array code (cod_not_collected, '' when nothing refuses), error
 */
function pg_shipment_label_collect_refusal($collect, $collects, $confirmed, $driver_name, $amount_text)
{
    if (((int) $collect <= 0) || $collects || $confirmed) {
        return array('code' => '', 'error' => '');
    }

    return array('code' => 'cod_not_collected', 'error' => lang(array(
        'string' => '{var:1} does not collect cash on delivery. This package will be delivered without collecting {var:2}.',
        'vars'   => array((string) $driver_name, (string) $amount_text),
    )));
}

/**
 * orders.charged_currency for the label's order query, '' on a site that
 * has not run the upgrade that adds it.
 *
 * @return string
 */
function pg_shipment_label_order_currency_column()
{
    return pg_order_charged_ready() ? ', charged_currency' : '';
}

/**
 * The products' customs columns for the label's line query, '' on a site
 * that has not run the upgrade that adds them.
 *
 * @return string
 */
function pg_shipment_label_customs_columns()
{
    return pg_product_customs_ready() ? ',
            products.hs_code,
            products.origin_country' : '';
}

/**
 * A label's lines at the unit price paid for them: the order discount is
 * shared over the whole order's lines by their amounts
 * (pg_order_discount_shares()), so a parcel to one of several recipients
 * takes its own part only. A line the discount leaves nothing of keeps its
 * price: goods nobody paid for still have a value to declare. Pure.
 *
 * @param array $items    order_items rows: id, price, quantity (in the parcel)
 * @param int   $discount orders.discount, minor units
 * @param array $lines    the order's lines: id => amount, quantity, donation
 * @return array the rows, their price changed
 */
function pg_shipment_label_paid_items($items, $discount, $lines)
{
    $shares = pg_order_discount_shares($discount, $lines);

    foreach ($items as $index => $item) {
        $id = (int) ($item['id'] ?? 0);

        if (empty($shares[$id])) {
            continue;
        }

        $paid = (int) round(((int) $lines[$id]['amount'] - $shares[$id]) / max(1, (int) $lines[$id]['quantity']));

        if ($paid > 0) {
            $items[$index]['price'] = $paid;
        }
    }

    return $items;
}

/**
 * pg_shipment_label_paid_items() with the order's discount and lines read.
 *
 * @param array $items    order_items rows: id, price, quantity
 * @param int   $order_id
 * @return array the rows, their price changed
 */
function pg_shipment_label_items_as_paid($items, $order_id)
{
    $discount = (int) db_value("SELECT discount FROM orders WHERE id = '" . (int) $order_id . "'");

    if ($discount <= 0) {
        return $items;
    }

    $lines = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.price, order_items.quantity, products.selection_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
        ORDER BY order_items.id") as $row) {
        $lines[(int) $row['id']] = array(
            'amount'   => (int) $row['price'] * max(1, (int) $row['quantity']),
            'quantity' => max(1, (int) $row['quantity']),
            'donation' => ($row['selection_type'] === 'donation'),
        );
    }

    return pg_shipment_label_paid_items($items, $discount, pg_order_discount_order_lines($lines, (int) $order_id));
}

/**
 * The shipment_labels row of a label create() opened. Pure.
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $driver
 * @param array  $answer  pg_label_answer() of create(), a success
 * @param string $file    the stored file name, '' when none was kept
 * @param int    $user_id
 * @param int    $now
 * @param bool   $return
 * @param int    $order_return_id the return request a return label was made
 *                                for; 0 writes no such column, so a label of
 *                                the order screen is saved before 11.0.126
 * @return array column => value
 */
function pg_shipment_label_row($order_id, $ship_to_id, $driver, $answer, $file, $user_id, $now, $return = false, $order_return_id = 0)
{
    $format = (isset($answer['label_format']) && in_array($answer['label_format'], pg_label_formats(), true)) ? $answer['label_format'] : '';

    $row = array(
        'order_id'         => (int) $order_id,
        'ship_to_id'       => (int) $ship_to_id,
        'number'           => mb_substr(pg_shipment_number_clean(isset($answer['tracking_number']) ? $answer['tracking_number'] : ''), 0, 40),
        'driver'           => (string) $driver,
        'reference'        => mb_substr((string) (isset($answer['reference']) ? $answer['reference'] : ''), 0, 100),
        'barcode'          => mb_substr((string) (isset($answer['barcode']) ? $answer['barcode'] : ''), 0, 100),
        'label_format'     => $format,
        'label_file'       => pg_shipment_label_file_safe($file) ? $file : '',
        'state'            => 'active',
        'is_return'        => $return ? 1 : 0,
        'user_id'          => (int) $user_id,
        'created_at'       => (int) $now,
        'cancelled_at'     => 0,
        'label_removed_at' => 0,
    );

    if ($return && ((int) $order_return_id > 0)) {
        $row['order_return_id'] = (int) $order_return_id;
    }

    return $row;
}

/**
 * Tell Accounting what a label cost (a price) or that it was cancelled (no
 * price): its cost row is written or removed and the order's profit is
 * computed again by the pass. Nothing is loaded, read or written while
 * Accounting is off.
 *
 * @param int   $order_id
 * @param int   $label_id shipment_labels.id
 * @param array $price    pg_label_answer() price; empty for a cancelled label
 * @param int   $now      unix time the label was made or cancelled
 * @return bool whether Accounting changed a row
 */
function pg_shipment_label_profit($order_id, $label_id, $price, $now)
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED || ((int) $label_id <= 0)) {
        return false;
    }

    // The gate every file under includes/erp/ checks; the ERP bootstrap
    // defines it the same way.
    if (!defined('PG_ERP_ENTRY')) {
        define('PG_ERP_ENTRY', true);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

    return $price
        ? erp_order_profit_label_record((int) $order_id, (int) $label_id, (array) $price, (int) $now)
        : erp_order_profit_label_forget((int) $order_id, (int) $label_id);
}

/**
 * Whether a label's number becomes one of its address's parcels. A return
 * label's never does: the parcel comes back to the store, and its delivery
 * would announce the order delivered. Pure.
 *
 * @param array $row pg_shipment_label_row()
 * @return bool
 */
function pg_shipment_label_records_parcel($row)
{
    return empty($row['is_return']);
}

/**
 * The code a customer gives the carrier for a return label: its barcode,
 * else its tracking number. Pure.
 *
 * @param array $row a shipment_labels row
 * @return string
 */
function pg_shipment_label_return_code($row)
{
    $barcode = isset($row['barcode']) ? trim((string) $row['barcode']) : '';

    return ($barcode !== '') ? $barcode : (isset($row['number']) ? trim((string) $row['number']) : '');
}

/**
 * Keep a label's document. The folder is made on first use.
 *
 * @param string $name     pg_shipment_label_file_name()
 * @param string $document the bytes
 * @return bool
 */
function pg_shipment_label_store($name, $document)
{
    $path = pg_shipment_label_path($name);
    $directory = pg_shipment_label_dir();

    if (($path === '') || ((string) $document === '')) {
        return false;
    }

    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        return false;
    }

    return @file_put_contents($path, (string) $document, LOCK_EX) === strlen((string) $document);
}

/**
 * The label rows of an address, newest first; came_back is 1 on one whose
 * parcel the carrier brought back.
 *
 * @param int $ship_to_id
 * @return array
 */
function pg_shipment_label_rows($ship_to_id)
{
    if (!pg_shipment_labels_ready()) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    return db_items(
        "SELECT shipment_labels.*, " . pg_shipment_label_returned_sql() . " AS came_back FROM shipment_labels
        WHERE ship_to_id = '" . (int) $ship_to_id . "'
        ORDER BY created_at DESC, id DESC");
}

/**
 * Why a label cannot be created for an address, or '' when it can. Pure:
 * pg_shipment_label_create_check() reads what it weighs.
 *
 * An address that already has an active label of the kind asked for gets no
 * second one: a second create() would buy a second shipment. Nor does a
 * package whose marketplace makes its label for its own carrier now
 * (pg_shipment_label_marketplace()): its parcel goes with that carrier. Nor
 * does one the marketplace's carrier takes without that label (another
 * carrier, or a package no longer open): it travels on the marketplace's
 * account already.
 *
 * @param bool       $ready   pg_shipment_labels_ready()
 * @param array|null $order   status of the address's order, null when none
 * @param int        $active  active labels of the kind on the address, those
 *                            whose parcel came back left out
 * @param string     $driver  pg_shipment_label_driver_pick()
 * @param bool       $return
 * @param string     $marketplace the name of the marketplace that makes the
 *                                label, '' for none
 * @param string     $carried     the name of the marketplace whose carrier
 *                                takes the parcel without its label, '' for none
 * @return array code (not_ready, not_found, not_completed, label_exists,
 *               marketplace_label, marketplace_carried, no_driver; '' when
 *               nothing refuses), error
 */
function pg_shipment_label_create_refusal($ready, $order, $active, $driver, $return = false, $marketplace = '', $carried = '')
{
    if (!$ready) {
        return array('code' => 'not_ready', 'error' => lang('Run the software update first: the table for shipping labels is missing.'));
    }

    if (!$order) {
        return array('code' => 'not_found', 'error' => lang('The order could not be found.'));
    }

    if (in_array((string) $order['status'], array('incomplete', 'cancelled'), true)) {
        return array('code' => 'not_completed', 'error' => lang('A label is created only for a completed order.'));
    }

    if ((int) $active > 0) {
        return array('code' => 'label_exists', 'error' => $return
            ? lang('This address already has a return label. Print it again, or cancel it before creating another.')
            : lang('This address already has a label. Print it again, or cancel it before creating another.'));
    }

    if ((string) $marketplace !== '') {
        return array('code' => 'marketplace_label', 'error' => lang(array(
            'string' => '{var:1} makes the label of this parcel for its own carrier: get it with Get {var:1} label. A carrier label service\'s label would be a second shipment.',
            'vars'   => array((string) $marketplace),
        )));
    }

    if ((string) $carried !== '') {
        return array('code' => 'marketplace_carried', 'error' => lang(array(
            'string' => '{var:1}\'s contracted carrier takes this parcel, but its common label does not cover it. A carrier label service\'s label would be a second shipment: handle it in the {var:1} seller panel.',
            'vars'   => array((string) $carried),
        )));
    }

    if ((string) $driver === '') {
        return array('code' => 'no_driver', 'error' => lang('No carrier label service that ships with this address\'s carrier is switched on.'));
    }

    return array('code' => '', 'error' => '');
}

/**
 * Everything pg_shipment_label_create() checks before it calls a service,
 * with the same refusals and messages; it reads and writes nothing else, so
 * an API dry run stops after it. A label made from a return request is that
 * request's (pg_shipment_label_create_for_return()) and is not counted.
 *
 * @param int    $ship_to_id
 * @param bool   $return
 * @param string $chosen the driver chosen in the Create Label chooser
 *                       (pg_shipment_label_chosen_driver()), '' for none
 * @param bool   $confirm_no_collection the person confirmed that a
 *                       cash-on-delivery order goes with a driver that does
 *                       not collect (the order screen's question, the API's
 *                       confirm_no_collection); never given by a bulk or
 *                       automatic run
 * @param bool   $confirm_refunded the person confirmed the label of an
 *                       address with units refunded before they were sent in
 *                       its box, or with nothing left to send (asked and
 *                       given as the one before)
 * @param bool   $confirm_unclear the person looked at the service for the
 *                       label it did not say it made (asked as the two
 *                       before, for a return label too); a create is told so
 *                       with pg_shipment_label_asked_looked()
 * @return array ok, code, error (pg_shipment_label_create_refusal(),
 *               proof_waits from pg_order_proof_ship_refusal(),
 *               not_packed from pg_shipment_label_pack_refusal(),
 *               cod_not_collected from pg_shipment_label_collect_refusal(),
 *               asked_before from pg_shipment_label_asked_refusal(),
 *               or refunded_before_sending),
 *               ship_to (with method_carrier), order, driver, uncollected
 *               (minor units the label goes without collecting, 0 for none),
 *               pack_id (the pack an outbound label is for, 0 for none)
 */
function pg_shipment_label_create_check($ship_to_id, $return = false, $chosen = '', $confirm_no_collection = false, $confirm_refunded = false, $confirm_unclear = false)
{
    $out = array('ok' => false, 'code' => '', 'error' => '', 'ship_to' => null, 'order' => null, 'driver' => '', 'uncollected' => 0, 'pack_id' => 0);
    $ready = pg_shipment_labels_ready();
    $ship_to = null;
    $order = null;
    $active = 0;
    $driver = '';
    $marketplace_name = '';
    $carried_name = '';
    $pack = array('id' => 0, 'status' => null, 'free' => false);

    if ($ready) {
        // The link columns come with the 11.0.177 step; files land first.
        $link = pg_schema_has('shipping_methods', 'label_driver') && pg_schema_has('shipping_methods', 'label_service');

        $ship_to = db_item(
            "SELECT
                ship_tos.*,
                shipping_methods.carrier AS method_carrier" . ($link ? ",
                shipping_methods.label_driver AS method_label_driver,
                shipping_methods.label_service AS method_label_service" : "") . "
            FROM ship_tos
            LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
            WHERE ship_tos.id = '" . (int) $ship_to_id . "'");

        $order = $ship_to ? db_item(
            "SELECT id, order_number, status, billing_email_address" . pg_shipment_label_order_currency_column() . "
            FROM orders
            WHERE id = '" . (int) $ship_to['order_id'] . "'") : null;
    }

    if ($order) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
        $active = (int) db_value(
            "SELECT COUNT(*) FROM shipment_labels
            WHERE (ship_to_id = '" . (int) $ship_to['id'] . "') AND (state = 'active') AND (is_return = '" . ($return ? 1 : 0) . "') AND NOT " . pg_shipment_label_returned_sql()
            . (pg_shipment_labels_link_returns() ? " AND (order_return_id = '0')" : ""));

        // A label is one parcel's: that of another does not stand in its way.
        if (!$return) {
            $pack = pg_shipment_label_pack((int) $ship_to['id'], pg_shipment_label_pack_required());
            $active = $pack['free'] ? 0 : $active;
        }

        $carrier = pg_shipment_label_carrier(isset($ship_to['method_carrier']) ? $ship_to['method_carrier'] : '', $ship_to['shipping_method_code']);
        $method_driver = isset($ship_to['method_label_driver']) ? $ship_to['method_label_driver'] : '';
        $drivers = pg_shipment_label_drivers();
        $driver = pg_shipment_label_method_driver($method_driver, $carrier, $drivers);

        if (!$return) {
            $driver = pg_shipment_label_chosen_driver($chosen, $carrier, $method_driver, $drivers, $driver);
        }

        $marketplace = $return ? null : pg_shipment_label_marketplace((int) $ship_to['id']);
        $marketplace_name = ($marketplace && ($marketplace['offer'] === 'create')) ? $marketplace['name'] : '';
        $carried_name = ($marketplace && !empty($marketplace['carried'])) ? $marketplace['name'] : '';
    }

    $refusal = pg_shipment_label_create_refusal($ready, $order, $active, $driver, $return, $marketplace_name, $carried_name);

    // Goods whose proof the buyer has not approved are not sent. A person's
    // reason lets them go, past the Pack screen too, which does not open them.
    $proof_lines = array();

    if (($refusal['code'] === '') && !$return) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');
        $proof_lines = pg_order_proof_ship_lines((int) $order['id'], (int) $ship_to['id']);
        $proof_refusal = pg_order_proof_ship_refusal($proof_lines);

        if ($proof_refusal !== '') {
            $refusal = array('code' => 'proof_waits', 'error' => $proof_refusal);
        }
    }

    // Asked last, so an address no service would label is still told so.
    if (($refusal['code'] === '') && !$proof_lines && !$return && pg_shipment_label_pack_required()) {
        $refusal = pg_shipment_label_pack_refusal(true, $pack['status']);
    }

    // Asked after every other refusal, so a confirmation is never asked for
    // a label that would be refused anyway. A return label collects nothing.
    if (($refusal['code'] === '') && !$return) {
        $collect = pg_shipment_label_collect_for((int) $order['id'], (int) $ship_to['id'], false);
        $collects = ($collect <= 0) || pg_label_info($driver)['collects'];

        $refusal = pg_shipment_label_collect_refusal($collect, $collects, $confirm_no_collection, pg_shipment_label_driver_name($driver), $collects ? '' : pg_order_money($order, $collect));
        $out['uncollected'] = (!$collects && ($refusal['code'] === '')) ? $collect : 0;
    }

    // A label the service was asked for and did not say it made: only a
    // person who looked there asks for another.
    if (($refusal['code'] === '') && !$confirm_unclear) {
        $refusal = pg_shipment_label_asked_refusal(pg_shipment_label_asked_row((int) $ship_to['id'], $return));
    }

    // What was refunded since the box was packed is asked about last.
    if (($refusal['code'] === '') && !$return && !$confirm_refunded) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
        $refunded = pg_pack_box_refunded_text(pg_pack_box_refunded((int) $ship_to['id']));

        if ($refunded !== '') {
            $refusal = array('code' => 'refunded_before_sending', 'error' => $refunded);
        }
    }

    $out['code'] = $refusal['code'];
    $out['error'] = $refusal['error'];
    $out['ok'] = ($refusal['code'] === '');

    if ($out['ok']) {
        $out['ship_to'] = $ship_to;
        $out['order'] = $order;
        $out['driver'] = $driver;
        $out['pack_id'] = $return ? 0 : $pack['id'];
    }

    return $out;
}

/**
 * A label's lines with the units its parcel holds: a line refunded before it
 * was sent is left out, one refunded in part counts for what is left. An
 * address with nothing left keeps its lines as ordered: a person confirmed
 * its label. Pure.
 *
 * @param array $items order_items rows: id, quantity
 * @param array $lines line id => units (pg_pack_address_units()'s lines)
 * @return array
 */
function pg_shipment_label_items_to_send($items, $lines)
{
    $out = array();

    foreach ((array) $items as $item) {
        $item['quantity'] = $lines[(int) $item['id']]['want'] ?? $item['quantity'];

        if ((int) $item['quantity'] > 0) {
            $out[] = $item;
        }
    }

    return $out ? $out : (array) $items;
}

/**
 * Whether the site wants a checked pack before an address's outbound label
 * (Site Settings > Shipping, "Create a label only after the pack is
 * checked"): the config_text row pack_before_label, '1' on. Off when the row
 * is missing or the pick and pack tables are not there yet.
 *
 * @return bool
 */
function pg_shipment_label_pack_required()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');

    return (pg_config_text('pack_before_label') === '1') && pg_schema_has('order_packs');
}

/**
 * The pack an address's next outbound label is for (pg_pack_label_pack()).
 *
 * @param int  $ship_to_id
 * @param bool $required pg_shipment_label_pack_required(): goods that wait for
 *                       a pack are then told so, not that a label exists
 * @return array id (0 for none), status (order_packs.status, null without a
 *               pack), free (the labels the address has are on other parcels)
 */
function pg_shipment_label_pack($ship_to_id, $required = false)
{
    $out = array('id' => 0, 'status' => null, 'free' => false);

    if (!pg_schema_has('order_packs', 'parcel_no') || !pg_schema_has('shipment_labels', 'pack_id')) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
    $ship_to_id = (int) $ship_to_id;
    $packs = pg_pack_rows(array($ship_to_id))[$ship_to_id] ?? array();

    if (!$packs) {
        return $out;
    }

    // Where the first label collects the money, or a marketplace takes the
    // package whole, the address has one label whatever its packs say.
    if (!pg_pack_parts_allowed($ship_to_id)) {
        $pack = end($packs);

        return array('id' => (int) $pack['id'], 'status' => $pack['status']) + $out;
    }

    $labels = (array) db_items("SELECT pack_id, created_at FROM shipment_labels
        WHERE (ship_to_id = '" . $ship_to_id . "') AND (state = 'active') AND (is_return = '0') AND NOT " . pg_shipment_label_returned_sql() . "
        ORDER BY id");
    $pack = pg_pack_label_pack($packs, $labels);

    if ($pack) {
        return array('id' => (int) $pack['id'], 'status' => $pack['status'], 'free' => true);
    }

    // The rest is in and nobody packed it yet.
    if ($required && pg_pack_rows_rest($packs) && ((pg_pack_rest(array($ship_to_id))[$ship_to_id]['here'] ?? 0) > 0)) {
        return array('free' => true) + $out;
    }

    return array('status' => end($packs)['status']) + $out;
}

/**
 * Whether an address that has a label can be given one for another parcel.
 *
 * @param int $ship_to_id
 * @return bool
 */
function pg_shipment_label_another($ship_to_id)
{
    $pack = pg_shipment_label_pack($ship_to_id);

    return $pack['free'] && (pg_shipment_label_pack_refusal(pg_shipment_label_pack_required(), $pack['status'])['code'] === '');
}

/**
 * A label's lines with what the pack it is for counted, where its address
 * leaves in several parcels; null for any other address, and for a pack that
 * is not packed.
 *
 * @param int   $ship_to_id
 * @param int   $pack_id
 * @param array $lines line id => units (pg_pack_address_units()'s lines)
 * @return array|null
 */
function pg_shipment_label_pack_lines($ship_to_id, $pack_id, array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
    $counted = ((int) $pack_id > 0) ? (pg_pack_parcels($ship_to_id)['packs'][(int) $pack_id] ?? null) : null;

    if ($counted === null) {
        return null;
    }

    foreach ($lines as $id => $line) {
        $lines[$id]['want'] = (int) ($counted[$id] ?? 0);
    }

    return $lines;
}

/**
 * The refusal of an outbound label while the site wants a checked pack
 * first and the address's pack is not closed as packed: not begun, still
 * open, or short. Pure.
 *
 * @param bool     $required pg_shipment_label_pack_required()
 * @param int|null $status   pg_shipment_label_pack()'s
 * @return array code (not_packed, '' when nothing refuses), error
 */
function pg_shipment_label_pack_refusal($required, $status)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');

    if (!$required || (($status !== null) && ((int) $status === PG_PACK_PACKED))) {
        return array('code' => '', 'error' => '');
    }

    return array('code' => 'not_packed', 'error' => lang('This store creates a label only after the pack is checked. Check this address on the Pack screen first.'));
}

/**
 * Open a label for an order's address with the driver its carrier takes,
 * keep the document and the row, and record the tracking number on the
 * address through the shipment write path.
 *
 * What may be created is pg_shipment_label_create_check()'s. An unclear
 * answer is reported as such, so the operator looks at the service before
 * trying again. A return label (collected from the recipient, delivered to
 * the store) is kept as a row only: its number is not one of the address's
 * parcels, whose delivery would announce the order delivered. While
 * another create of the same address runs, the call is refused with code
 * busy and nothing is asked of the service.
 *
 * @param int    $ship_to_id
 * @param int    $user_id
 * @param bool   $return
 * @param string $chosen the driver chosen in the Create Label chooser, ''
 *                       for the method's pick (the bulk run, the automatic
 *                       label, the API)
 * @param bool   $confirm_no_collection as pg_shipment_label_create_check()
 * @param bool   $confirm_refunded as pg_shipment_label_create_check()
 * @return array ok, error, code (the check's, busy or
 *               pg_shipment_label_open()'s, '' for the service's own), unclear,
 *               id (the label row), number, row; past the check also
 *               uncollected and uncollected_text (the amount a confirmed
 *               label goes without collecting, 0 and '' for none)
 */
function pg_shipment_label_create($ship_to_id, $user_id, $return = false, $chosen = '', $confirm_no_collection = false, $confirm_refunded = false)
{
    $lock = pg_shipment_label_lock_name($ship_to_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return pg_shipment_label_busy_refusal();
    }

    $result = pg_shipment_label_create_locked($ship_to_id, $user_id, $return, $chosen, $confirm_no_collection, $confirm_refunded);

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $result;
}

/**
 * The name of the lock that lets one label be made for an address at a
 * time, outbound and return alike.
 *
 * @param int $ship_to_id
 * @return string
 */
function pg_shipment_label_lock_name($ship_to_id)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_label_ship_to_' . md5($database) . '_' . (int) $ship_to_id;
}

/**
 * The refusal of a create that finds another create of the same address
 * running, in the full shape of pg_shipment_label_create()'s result. Pure.
 *
 * @return array ok, error, code (busy), unclear, id, number, row
 */
function pg_shipment_label_busy_refusal()
{
    return array(
        'ok'      => false,
        'error'   => lang('A label is being created for this address. Wait a moment, then open the order again.'),
        'code'    => 'busy',
        'unclear' => false,
        'id'      => 0,
        'number'  => '',
        'row'     => array(),
    );
}

/**
 * pg_shipment_label_create() under the address's lock: the check for an
 * active label and the service call run inside it, so two presses, a bulk
 * run and an API call at once never buy two labels for one address.
 *
 * @param int    $ship_to_id
 * @param int    $user_id
 * @param bool   $return
 * @param string $chosen as pg_shipment_label_create()
 * @param bool   $confirm_no_collection as pg_shipment_label_create()
 * @param bool   $confirm_refunded as pg_shipment_label_create()
 * @return array as pg_shipment_label_create()
 */
function pg_shipment_label_create_locked($ship_to_id, $user_id, $return = false, $chosen = '', $confirm_no_collection = false, $confirm_refunded = false)
{
    $out = array('ok' => false, 'error' => '', 'code' => '', 'unclear' => false, 'id' => 0, 'number' => '', 'row' => array());
    $check = pg_shipment_label_create_check($ship_to_id, $return, $chosen, $confirm_no_collection, $confirm_refunded);

    if (!$check['ok']) {
        $out['error'] = $check['error'];
        $out['code'] = $check['code'];
        return $out;
    }

    $ship_to = $check['ship_to'];
    $order = $check['order'];
    $driver = $check['driver'];

    $items = db_items(
        "SELECT
            order_items.id,
            order_items.product_name,
            order_items.quantity,
            order_items.price,
            products.name AS sku,
            " . pg_order_line_title_sql() . " AS description,
            products.weight,
            products.length,
            products.width,
            products.height" . pg_shipment_label_customs_columns() . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.ship_to_id = '" . (int) $ship_to['id'] . "')" . pg_order_item_active_sql());
    $items = pg_shipment_label_items_as_paid($items, (int) $order['id']);

    // The parcel holds what is still to send; a return brings back what the
    // customer has.
    if (!$return) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');
        $lines = pg_pack_addresses_units(array((int) $ship_to['id']))[(int) $ship_to['id']]['lines'] ?? array();
        $items = pg_shipment_label_items_to_send($items, pg_shipment_label_pack_lines($ship_to['id'], $check['pack_id'], $lines)
            ?? pg_units_parcel_label_lines($lines, pg_units_parcel_short($ship_to['id'])));
    }

    $ship_to['total'] = 0;

    foreach ($items as $item) {
        $ship_to['total'] += (int) $item['price'] * (int) $item['quantity'];
    }

    $state_code = '';

    if (strtoupper(trim((string) $ship_to['country'])) === 'TR') {
        require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
        $state_code = pg_sales_map_match_region('TR', (string) $ship_to['state']);
    }

    $order['currency'] = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';

    $shipment = pg_shipment_label_shipment($order, $ship_to, $items, $state_code, $return);
    $shipment['service'] = pg_shipment_label_method_service($ship_to, $driver);
    // A driver that does not collect is never handed an amount: a label the
    // person confirmed goes without collection.
    $shipment['collect'] = ($check['uncollected'] > 0) ? 0 : pg_shipment_label_collect_for((int) $order['id'], (int) $ship_to['id'], $return);

    $result = pg_shipment_label_open($driver, $order, $ship_to, $shipment, $user_id, $return, 0, $check['pack_id']);
    $result['uncollected'] = 0;
    $result['uncollected_text'] = '';

    if (!empty($result['ok']) && ($check['uncollected'] > 0)) {
        $result['uncollected'] = (int) $check['uncollected'];
        $result['uncollected_text'] = pg_order_money($order, $result['uncollected']);

        log_activity(lang(array(
            'string' => 'The shipping label {var:1} of order {var:2} was issued without collection: {var:3} will not be collected on delivery.',
            'vars'   => array($result['number'], $order['order_number'], $result['uncollected_text']),
        )));
    }

    return $result;
}

/**
 * The row written before a label service is asked. Its reference is its own:
 * the table allows a driver's reference once, and no service gives one of
 * this shape. Pure.
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $driver
 * @param int    $user_id
 * @param int    $now
 * @param bool   $return
 * @param int    $order_return_id
 * @param string $token random, of this request
 * @return array column => value
 */
function pg_shipment_label_asked_values($order_id, $ship_to_id, $driver, $user_id, $now, $return, $order_return_id, $token)
{
    return array('state' => 'asked') + pg_shipment_label_row($order_id, $ship_to_id, $driver, array('reference' => 'asked-' . $token), '', $user_id, $now, $return, $order_return_id);
}

/**
 * Writes that row.
 *
 * @param array $values pg_shipment_label_asked_values()
 * @return int its id, 0 when it could not be written: the service is then
 *             not asked
 */
function pg_shipment_label_ask($values)
{
    $saved = db_q("INSERT INTO shipment_labels (`" . implode('`, `', array_keys($values)) . "`)
        VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ")", array_values($values));

    return $saved ? (int) mysqli_insert_id(db::$con) : 0;
}

/**
 * Fills the asked row in with the label the service made.
 *
 * @param int   $id
 * @param array $row pg_shipment_label_row()
 * @return bool false when the label is not recorded
 */
function pg_shipment_label_fill($id, $row)
{
    $saved = db_q("UPDATE shipment_labels SET `" . implode('` = ?, `', array_keys($row)) . "` = ? WHERE id = ? AND state = 'asked'",
        array_merge(array_values($row), array((int) $id)));

    return $saved && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * The newest label of an address, or of one return request, that a service
 * was asked for and did not say it made.
 *
 * @param int  $ship_to_id
 * @param bool $return
 * @param int  $order_return_id 0 for a label of the order screen
 * @return array|null
 */
function pg_shipment_label_asked_row($ship_to_id, $return, $order_return_id = 0)
{
    $row = db_item("SELECT * FROM shipment_labels WHERE " . pg_shipment_label_asked_where($ship_to_id, $return, $order_return_id) . " ORDER BY id DESC LIMIT 1");

    return $row ? $row : null;
}

/**
 * The rows pg_shipment_label_asked_row() reads.
 *
 * @param int  $ship_to_id
 * @param bool $return
 * @param int  $order_return_id
 * @return string SQL
 */
function pg_shipment_label_asked_where($ship_to_id, $return, $order_return_id = 0)
{
    return "(ship_to_id = '" . (int) $ship_to_id . "') AND (state = 'asked') AND (is_return = '" . ($return ? 1 : 0) . "')"
        . (pg_shipment_labels_link_returns() ? " AND (order_return_id = '" . (int) $order_return_id . "')" : "");
}

/**
 * The refusal of another label while one asked for stands. Pure but for the
 * driver's name.
 *
 * @param array|null $asked pg_shipment_label_asked_row()
 * @return array code (asked_before, '' when nothing refuses), error
 */
function pg_shipment_label_asked_refusal($asked)
{
    if (!$asked) {
        return array('code' => '', 'error' => '');
    }

    return array('code' => 'asked_before', 'error' => lang(array(
        'string' => '{var:1} was asked for this label before and did not say whether it was created. Check the shipment there first: a second label may be charged.',
        'vars'   => array(pg_shipment_label_driver_name($asked['driver'])),
    )));
}

/**
 * A person looked at the service: the asked rows stay as history and no
 * longer stand in the way of another label.
 *
 * @param int  $ship_to_id
 * @param bool $return
 * @param int  $order_return_id
 * @return void
 */
function pg_shipment_label_asked_settle($ship_to_id, $return, $order_return_id = 0)
{
    db_q("UPDATE shipment_labels SET state = 'failed' WHERE " . pg_shipment_label_asked_where($ship_to_id, $return, $order_return_id));
}

/**
 * pg_shipment_label_asked_settle() for an address, before a person's create.
 * It takes the address's lock, so the row of a create that runs right now is
 * never touched; that create then answers this one as busy.
 *
 * @param int  $ship_to_id
 * @param bool $return
 * @return void
 */
function pg_shipment_label_asked_looked($ship_to_id, $return)
{
    $lock = pg_shipment_label_lock_name($ship_to_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") === 1) {
        pg_shipment_label_asked_settle($ship_to_id, $return);
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Open the shipment with the driver, keep the document and the row, and for
 * an outbound label record the tracking number on the address through the
 * shipment write path. The caller has checked that no active label of the
 * same kind exists.
 *
 * The row is written before the service is asked and filled in from the
 * answer, so a request cut in the middle, or an answer that did not say,
 * leaves a row the next run finds. A refusal takes the row away. When the
 * row cannot be written the service is not asked.
 *
 * @param string $driver
 * @param array  $order    id, order_number
 * @param array  $ship_to  id
 * @param array  $shipment pg_shipment_label_shipment()
 * @param int    $user_id
 * @param bool   $return
 * @param int    $order_return_id the return request, 0 for the order screen
 * @param int    $pack_id  the pack the label is for, 0 for none
 * @return array ok, error, code (not_recorded: the service was not asked;
 *               not_filled: it made the label and the row does not say so;
 *               '' for its own answer), unclear (the service did not say),
 *               id (the label row), number, row, carrier (the service's carrier key, or ''),
 *               collect (minor units collected on delivery, 0 for none),
 *               collect_text (that amount written with its currency)
 */
function pg_shipment_label_open($driver, $order, $ship_to, $shipment, $user_id, $return = false, $order_return_id = 0, $pack_id = 0)
{
    $out = array('ok' => false, 'error' => '', 'code' => '', 'unclear' => false, 'id' => 0, 'number' => '', 'row' => array(), 'carrier' => '', 'collect' => 0, 'collect_text' => '');
    $asked_id = pg_shipment_label_ask(pg_shipment_label_asked_values($order['id'], $ship_to['id'], $driver, $user_id, time(), $return, $order_return_id, bin2hex(random_bytes(8)))
        + (((int) $pack_id > 0) ? array('pack_id' => (int) $pack_id) : array()));

    if ($asked_id === 0) {
        $out['code'] = 'not_recorded';
        $out['error'] = lang('No label was asked for, because its record could not be written. Nothing was charged. Try again later.');

        return $out;
    }

    $account = pg_label_account(pg_label_fields($driver), pg_label_settings($driver));
    $answer = pg_label_call($driver, 'create', array($shipment, $account));
    $driver_name = pg_label_driver($driver)['label'];

    // A database restarted while the service answered would leave the label
    // unrecorded.
    if (function_exists('pg_db_guard_wait_back')) {
        pg_db_guard_wait_back((PHP_SAPI === 'cli') ? 120 : 20);
    }

    if (!$answer['success']) {
        $out['unclear'] = !empty($answer['unclear']);

        // Refused: there is no label to look for.
        if (!$out['unclear']) {
            db_q("DELETE FROM shipment_labels WHERE id = ? AND state = 'asked'", array($asked_id));
        }

        $out['error'] = $answer['unclear']
            ? lang(array('string' => '{var:1} did not say whether the label was created. Check the shipment there before trying again.', 'vars' => array($driver_name)))
            : lang(array('string' => '{var:1} refused the label: {var:2}', 'vars' => array($driver_name, $answer['error'])));

        log_activity(lang(array('string' => 'A shipping label for order {var:1} could not be created: {var:2}', 'vars' => array($order['order_number'], $answer['error']))));

        return $out;
    }

    // The label exists from here on: it is recorded before anything else is
    // asked or stored.
    $row = pg_shipment_label_row($order['id'], $ship_to['id'], $driver, $answer, '', $user_id, time(), $return, $order_return_id);

    if (!pg_shipment_label_fill($asked_id, $row)) {
        $out['code'] = 'not_filled';
        $out['unclear'] = true;
        $out['error'] = lang(array(
            'string' => '{var:1} created a label that could not be recorded here. Do not create another: its tracking number is {var:2}, its reference there {var:3}.',
            'vars'   => array($driver_name, $answer['tracking_number'], $answer['reference']),
        ));

        $line = lang(array('string' => 'The shipping label of order {var:1} is not recorded: {var:2}', 'vars' => array($order['order_number'], $out['error'])));

        // The log is in the same database.
        error_log('Pinegrap: ' . $line);
        log_activity($line);

        return $out;
    }

    // A service that sends the document separately is asked for it once;
    // without it the label is still kept and the reprint asks again.
    $document = $answer['label'];
    $format = $answer['label_format'];

    if (($document === '') && pg_label_can($driver, 'label')) {
        $again = pg_label_call($driver, 'label', array($answer['reference'], pg_label_fetch_format(pg_label_info($driver), $account), $account));

        if ($again['success']) {
            $document = $again['label'];
            $format = $again['label_format'];
        }
    }

    $file = '';

    if ($document !== '') {
        $name = pg_shipment_label_file_name($order['id'], $ship_to['id'], $driver, $answer['reference'], $format);

        if (pg_shipment_label_store($name, $document)) {
            $file = $name;
        }
    }

    $answer['label_format'] = $format;
    $kept = pg_shipment_label_row($order['id'], $ship_to['id'], $driver, $answer, $file, $user_id, $row['created_at'], $return, $order_return_id);

    // A file no row names would never be swept; the reprint asks the service.
    if (($kept !== $row) && !db_q("UPDATE shipment_labels SET label_file = ?, label_format = ? WHERE id = ?", array($kept['label_file'], $kept['label_format'], $asked_id))) {
        if ($file !== '') {
            @unlink(pg_shipment_label_path($file));
        }
    } else {
        $row = $kept;
    }

    $out['id'] = $asked_id;

    // What the service charged becomes the order's shipping cost in
    // Accounting.
    pg_shipment_label_profit($order['id'], $out['id'], $answer['price'], (int) $row['created_at']);

    $out['ok'] = true;
    $out['number'] = $row['number'];
    $out['row'] = $row;
    $out['carrier'] = isset($answer['carrier']) ? (string) $answer['carrier'] : '';
    // What the carrier collects on delivery, written for the result line.
    $out['collect'] = (int) $answer['collect'];
    $out['collect_text'] = ($out['collect'] > 0) ? pg_order_money($order, $out['collect']) : '';

    if (pg_shipment_label_records_parcel($row)) {
        $recorded = pg_shipment_record($order['id'], $ship_to['id'], $answer['tracking_number'], pg_label_shipment_options($answer));
        $out['number'] = $recorded['ok'] ? $recorded['number'] : $row['number'];
    }

    log_activity(lang(array('string' => 'A shipping label was created with {var:1} for order {var:2}: {var:3}', 'vars' => array($driver_name, $order['order_number'], $out['number']))));

    return $out;
}

/**
 * What "Create Return Label" on a return request may do. Only an approved
 * request gets a label, and only one active label: a second press, a form
 * sent again or a page left open finds it and the service is not called
 * again. A label of another request on the same address, or one made on the
 * order screen, does not count. The driver is the one that ships with the
 * approval's carrier (pg_shipment_label_driver_pick()); when none does, the
 * approval goes on with the carrier and code given by hand. Pure.
 *
 * @param array $return  id, status, carrier of the order_returns row
 * @param array $labels  shipment_labels rows of the request's address
 * @param array $drivers pg_shipment_label_drivers()
 * @param bool  $confirm_unclear as pg_shipment_label_create_check()
 * @return array driver ('' when no label is to be made), error, label_id
 *               (the request's active label, when it has one)
 */
function pg_shipment_label_return_plan($return, $labels, $drivers, $confirm_unclear = false)
{
    $out = array('driver' => '', 'error' => '', 'label_id' => 0);

    if ((string) $return['status'] !== 'approved') {
        $out['error'] = lang('A return label is created only for an approved request.');
        return $out;
    }

    foreach ((array) $labels as $label) {
        if (((int) $label['order_return_id'] === (int) $return['id']) && !empty($label['is_return']) && ((string) $label['state'] === 'active')) {
            $out['label_id'] = (int) $label['id'];
            $out['error'] = lang('This request already has a return label. Print it again, or cancel it on the order before creating another.');
            return $out;
        }
    }

    $asked = $confirm_unclear ? null : pg_shipment_label_asked_pick($labels, $return['id']);

    if ($asked) {
        $out['error'] = pg_shipment_label_asked_refusal($asked)['error'];
        return $out;
    }

    $carrier = (string) $return['carrier'];
    $out['driver'] = pg_shipment_label_driver_pick($carrier, $drivers);

    if ($out['driver'] !== '') {
        return $out;
    }

    $out['error'] = ($carrier === '' || empty($drivers))
        ? lang('No carrier label service is switched on. Give the customer the return carrier and code by hand.')
        : lang(array('string' => 'No carrier label service that ships with {var:1} is switched on. Give the customer the return code by hand.', 'vars' => array(pg_return_carrier_label($carrier))));

    return $out;
}

/**
 * The label of a return request that the service was asked for and did not
 * say it made. Pure.
 *
 * @param array $labels    shipment_labels rows, newest first
 * @param int   $return_id
 * @return array|null
 */
function pg_shipment_label_asked_pick($labels, $return_id)
{
    foreach ((array) $labels as $label) {
        if (((int) $label['order_return_id'] === (int) $return_id) && !empty($label['is_return']) && ((string) $label['state'] === 'asked')) {
            return $label;
        }
    }

    return null;
}

/**
 * The name of the lock that lets one return label be made for a request at
 * a time.
 *
 * @param int $return_id
 * @return string
 */
function pg_shipment_label_return_lock_name($return_id)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_label_return_' . md5($database) . '_' . (int) $return_id;
}

/**
 * Open the return label of a return request: the shipment carries the
 * request's lines, is collected from the delivery's address and comes back
 * to the store. Its row names the request (order_return_id); its number is
 * never recorded as one of the address's parcels.
 *
 * The check for the request's active label and the service call run under a
 * lock of the request, so two presses at once never buy two labels; a press
 * while another runs is told to wait.
 *
 * @param array $return  pg_return_load()
 * @param int   $user_id
 * @param bool  $confirm_unclear as pg_shipment_label_create_check()
 * @return array ok, error, id (the label row), code (what the customer gives
 *               the carrier), carrier (the service's carrier key, or '')
 */
function pg_shipment_label_create_for_return($return, $user_id, $confirm_unclear = false)
{
    $out = array('ok' => false, 'error' => '', 'id' => 0, 'code' => '', 'carrier' => '');

    if (!pg_shipment_labels_ready() || !pg_shipment_labels_link_returns()) {
        $out['error'] = lang('Run the software update first: the table for shipping labels is missing.');
        return $out;
    }

    $lock = pg_shipment_label_return_lock_name($return['id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        $out['error'] = lang('A return label is being created for this request. Wait a moment, then open the request again.');
        return $out;
    }

    $result = pg_shipment_label_return_open($return, $user_id, $confirm_unclear);

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $result;
}

/**
 * pg_shipment_label_create_for_return() under the request's lock.
 *
 * @param array $return
 * @param int   $user_id
 * @param bool  $confirm_unclear
 * @return array as pg_shipment_label_create_for_return()
 */
function pg_shipment_label_return_open($return, $user_id, $confirm_unclear = false)
{
    $out = array('ok' => false, 'error' => '', 'id' => 0, 'code' => '', 'carrier' => '');
    $ship_to_id = (int) $return['ship_to_id'];

    // Read again: the status may have moved since the page was drawn.
    $current = db_item("SELECT id, status, carrier FROM order_returns WHERE id = '" . (int) $return['id'] . "'");

    if (!$current) {
        $out['error'] = lang('The return could not be found.');
        return $out;
    }

    $plan = pg_shipment_label_return_plan($current, pg_shipment_label_rows($ship_to_id), pg_shipment_label_drivers(), $confirm_unclear);

    if ($plan['driver'] === '') {
        $out['error'] = $plan['error'];
        return $out;
    }

    $ship_to = db_item("SELECT * FROM ship_tos WHERE id = '" . $ship_to_id . "'");
    $order = $ship_to ? db_item(
        "SELECT id, order_number, status, billing_email_address" . pg_shipment_label_order_currency_column() . "
        FROM orders
        WHERE id = '" . (int) $ship_to['order_id'] . "'") : null;

    if (!$order || ((int) $order['id'] !== (int) $return['order_id'])) {
        $out['error'] = lang('The order could not be found.');
        return $out;
    }

    // The request's lines, each with the quantity coming back.
    $items = db_items(
        "SELECT
            order_items.id,
            order_items.product_name,
            order_return_items.quantity,
            order_items.price,
            products.name AS sku,
            " . pg_order_line_title_sql() . " AS description,
            products.weight,
            products.length,
            products.width,
            products.height" . pg_shipment_label_customs_columns() . "
        FROM order_return_items
        LEFT JOIN order_items ON order_items.id = order_return_items.order_item_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_return_items.return_id = '" . (int) $return['id'] . "'");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $items = pg_return_later_label_items(pg_shipment_label_items_as_paid($items, (int) $order['id']), (int) $order['id'], (int) $return['id']);

    $ship_to['total'] = 0;

    foreach ($items as $item) {
        $ship_to['total'] += (int) $item['price'] * (int) $item['quantity'];
    }

    $state_code = '';

    if (strtoupper(trim((string) $ship_to['country'])) === 'TR') {
        require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');
        $state_code = pg_sales_map_match_region('TR', (string) $ship_to['state']);
    }

    $order['currency'] = defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '';
    $shipment = pg_shipment_label_shipment($order, $ship_to, $items, $state_code, true);

    if ($confirm_unclear) {
        pg_shipment_label_asked_settle($ship_to_id, true, (int) $return['id']);
    }

    $opened = pg_shipment_label_open($plan['driver'], $order, $ship_to, $shipment, $user_id, true, (int) $return['id']);

    if (!$opened['ok']) {
        $out['error'] = $opened['error'];
        return $out;
    }

    $out['ok'] = true;
    $out['id'] = $opened['id'];
    $out['code'] = pg_shipment_label_return_code($opened['row']);
    $out['carrier'] = isset($opened['carrier']) ? (string) $opened['carrier'] : '';

    return $out;
}

/**
 * The return labels made for one return request, newest first.
 *
 * @param int $return_id
 * @return array
 */
function pg_shipment_label_return_rows($return_id)
{
    if (!pg_shipment_labels_ready() || !pg_shipment_labels_link_returns()) {
        return array();
    }

    return db_items(
        "SELECT * FROM shipment_labels
        WHERE order_return_id = '" . (int) $return_id . "'
        ORDER BY created_at DESC, id DESC");
}

/**
 * The ids of an order's return requests that have an active return label.
 *
 * @param int $order_id
 * @return int[]
 */
function pg_shipment_label_labelled_returns($order_id)
{
    if (!pg_shipment_labels_ready() || !pg_shipment_labels_link_returns()) {
        return array();
    }

    return array_map('intval', db_values(
        "SELECT DISTINCT order_return_id FROM shipment_labels
        WHERE order_id = '" . (int) $order_id . "' AND order_return_id > 0 AND state = 'active'"));
}

/**
 * The return label a customer is handed for their request: the newest
 * active one. A cancelled label is never handed out. Pure.
 *
 * @param array $rows pg_shipment_label_return_rows(), newest first
 * @return array|null the row
 */
function pg_shipment_label_customer_pick($rows)
{
    foreach (is_array($rows) ? $rows : array() as $row) {
        if (is_array($row) && ((string) $row['state'] === 'active')) {
            return $row;
        }
    }

    return null;
}

/**
 * Whether a customer is offered the return label of a request: while the
 * goods are to go back (approved) or on their way (shipped, printed again
 * for the carrier), and only when the request has an active label. Pure.
 *
 * @param string $status    order_returns.status
 * @param bool   $has_label an active label names the request
 * @return bool
 */
function pg_shipment_label_customer_offered($status, $has_label)
{
    return $has_label && in_array((string) $status, array('approved', 'shipped'), true);
}

/**
 * Why a customer's download of a return label is refused, or null. Order
 * ids are sequential, so anybody but the signed-in owner of the order hears
 * one answer whether or not it exists (order_return.php's rule on
 * orders.user_id); then the returns' rate limit, then the request and its
 * label. Pure.
 *
 * @param int        $user_id  the signed-in customer, 0 for none
 * @param array|null $order    id, user_id
 * @param array|null $return   id, order_id, status
 * @param array|null $label    pg_shipment_label_customer_pick()
 * @param bool       $rate_hit the returns' rate limit refused the owner
 * @return array|null status (HTTP), message
 */
function pg_shipment_label_customer_refusal($user_id, $order, $return, $label, $rate_hit)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || !is_array($order) || ((int) $order['user_id'] !== $user_id)) {
        return array('status' => 403, 'message' => lang('You are not allowed to download labels of this order.'));
    }

    if ($rate_hit) {
        return array('status' => 429, 'message' => lang('Too many return requests in a short time. Please try again later.'));
    }

    if (!is_array($return) || ((int) $return['order_id'] !== (int) $order['id'])) {
        return array('status' => 404, 'message' => lang('The return could not be found.'));
    }

    $active = is_array($label) && ((string) $label['state'] === 'active') && ((int) $label['order_return_id'] === (int) $return['id']);

    if (!pg_shipment_label_customer_offered((string) $return['status'], $active)) {
        return array('status' => 404, 'message' => lang('This return has no label to download.'));
    }

    return null;
}

/**
 * The headers a customer's return label is handed out with: a PDF opens in
 * the browser, a ZPL file is saved, and an SVG is only ever an attachment
 * the browser sandboxes (the print page is the panel's). Pure.
 *
 * @param string $format    pdf, zpl or svg
 * @param string $file_name without the extension, [A-Za-z0-9-] only
 * @return string[]
 */
function pg_shipment_label_customer_headers($format, $file_name)
{
    return pg_shipment_label_headers($format, $file_name, $format === 'svg');
}

/**
 * A label's document for printing: the kept file, else the service's copy
 * asked for by reference (a file the sweep removed, a create() that sent
 * none), the marketplace's for a label a marketplace made. The copy is not
 * written back: it would restart the time the address is kept.
 *
 * @param array $row a shipment_labels row
 * @return array ok, error, document, format
 */
function pg_shipment_label_document($row)
{
    $out = array('ok' => false, 'error' => '', 'document' => '', 'format' => '');

    // An automatic label that could not be made has no document anywhere.
    if ((string) $row['state'] === 'failed') {
        $out['error'] = lang('The automatic label could not be created, so there is no label to print.');
        return $out;
    }

    if ((string) $row['state'] === 'asked') {
        $out['error'] = lang('The service did not say whether this label was created, so there is no label to print. Check the shipment there.');
        return $out;
    }

    $path = ((int) $row['label_removed_at'] === 0) ? pg_shipment_label_path((string) $row['label_file']) : '';

    if (($path !== '') && is_file($path)) {
        $document = @file_get_contents($path);

        if (is_string($document) && ($document !== '')) {
            return array('ok' => true, 'error' => '', 'document' => $document, 'format' => (string) $row['label_format']);
        }
    }

    $driver = (string) $row['driver'];

    // A marketplace's own label has no driver: the marketplace gives it again
    // by its cargo number (mp_label_document()).
    if ((pg_label_driver($driver) === null) && pg_label_key_valid($driver) && pg_shipment_label_marketplace_ready()) {
        $copy = mp_label_document($row);

        if ($copy !== null) {
            return $copy;
        }
    }

    if (!pg_label_can($driver, 'label') || !pg_label_ready($driver)) {
        $out['error'] = lang('The label is no longer kept and its carrier label service is not switched on.');
        return $out;
    }

    $account = pg_label_account(pg_label_fields($driver), pg_label_settings($driver));
    $format = pg_label_fetch_format(pg_label_info($driver), $account, (string) $row['label_format']);
    $answer = pg_label_call($driver, 'label', array((string) $row['reference'], $format, $account));

    if (!$answer['success']) {
        $out['error'] = $answer['error'];
        return $out;
    }

    return array('ok' => true, 'error' => '', 'document' => $answer['label'], 'format' => $answer['label_format']);
}

/**
 * The headers a label's document is handed out with. A PDF opens in the
 * browser, a ZPL file is saved for the label printer. An SVG is never sent
 * as a document the panel's origin would run: it is shown on a print page
 * that holds it only as an image (pg_shipment_label_svg_page()), or saved
 * as an attachment the browser sandboxes. Pure.
 *
 * @param string $format    pdf, zpl or svg
 * @param string $file_name without the extension, [A-Za-z0-9-] only
 * @param bool   $download  true for the SVG file itself
 * @return string[]
 */
function pg_shipment_label_headers($format, $file_name, $download)
{
    $headers = array('Cache-Control: private, no-store', 'X-Content-Type-Options: nosniff');

    if ($format === 'svg') {
        if ($download) {
            return array_merge($headers, array(
                'Content-Type: image/svg+xml',
                'Content-Disposition: attachment; filename="' . $file_name . '.svg"',
                'Content-Security-Policy: sandbox',
            ));
        }

        return array_merge($headers, array(
            'Content-Type: text/html; charset=utf-8',
            "Content-Security-Policy: default-src 'none'; img-src data:; style-src 'unsafe-inline'; script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
        ));
    }

    if ($format === 'zpl') {
        return array_merge($headers, array(
            'Content-Type: application/octet-stream',
            'Content-Disposition: attachment; filename="' . $file_name . '.zpl"',
        ));
    }

    return array_merge($headers, array(
        'Content-Type: application/pdf',
        'Content-Disposition: inline; filename="' . $file_name . '.pdf"',
    ));
}

/**
 * The print page of an SVG label: the label as a data URL image sized to
 * its own page, a Print button and the link to the SVG file. Pure.
 *
 * @param string $svg      a document pg_label_svg_valid() accepted
 * @param string $title
 * @param string $download the address of the SVG attachment
 * @return string HTML
 */
function pg_shipment_label_svg_page($svg, $title, $download)
{
    $size = pg_shipment_label_svg_size($svg);

    return '<!DOCTYPE html><html lang="' . h(defined('SOFTWARE_LANGUAGE') ? SOFTWARE_LANGUAGE : 'tr') . '"><head><meta charset="utf-8"><title>' . h($title) . '</title>'
        . '<style>@page{size:' . $size[0] . 'pt ' . $size[1] . 'pt;margin:0}body{margin:0;font-family:sans-serif}'
        . '.bar{padding:8px;display:flex;gap:12px;align-items:center}img{display:block;width:' . $size[0] . 'pt;height:' . $size[1] . 'pt}'
        . '@media print{.bar{display:none}}</style></head><body>'
        . '<div class="bar"><button type="button" onclick="window.print()">' . h(lang('Print')) . '</button>'
        . '<a href="' . h($download) . '">' . h(lang('Download SVG')) . '</a></div>'
        . '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '" alt="' . h($title) . '">'
        . '</body></html>';
}

/**
 * The page size of an SVG label in points: its root's width and height
 * (mm, cm, in, pt, px or bare numbers), else its view box at 100 mm wide,
 * else A6. Pure.
 *
 * @param string $svg
 * @return float[] width, height
 */
function pg_shipment_label_svg_size($svg)
{
    $root = preg_match('/<svg\b[^>]*>/i', (string) $svg, $match) ? $match[0] : '';
    $points = array('mm' => 72 / 25.4, 'cm' => 72 / 2.54, 'in' => 72.0, 'pt' => 1.0, 'px' => 0.75, '' => 0.75);
    $length = function ($name) use ($root, $points) {
        if (!preg_match('/\s' . $name . '\s*=\s*["\']\s*([0-9]+(?:\.[0-9]+)?)\s*(mm|cm|in|pt|px|)\s*["\']/i', $root, $value)) {
            return 0.0;
        }

        return (float) $value[1] * $points[strtolower($value[2])];
    };

    $width = $length('width');
    $height = $length('height');

    if (($width > 0) && ($height > 0)) {
        return array(round($width, 2), round($height, 2));
    }

    if (preg_match('/\sviewBox\s*=\s*["\']\s*[-0-9.]+[\s,]+[-0-9.]+[\s,]+([0-9.]+)[\s,]+([0-9.]+)/i', $root, $box) && ((float) $box[1] > 0)) {
        $width = round(100 * 72 / 25.4, 2);

        return array($width, round($width * (float) $box[2] / (float) $box[1], 2));
    }

    return array(round(105 * 72 / 25.4, 2), round(148 * 72 / 25.4, 2));
}

/**
 * An SVG label with its fonts named as the bundled DejaVu files, for the
 * PDF copy only. php-svg-lib draws text in the core PDF fonts, which have
 * no ı, ş, ğ or İ; a font named by its file stem is loaded as a Unicode
 * font instead. Monospace becomes DejaVu Sans Mono, serif DejaVu Serif,
 * any other family DejaVu Sans; the root gets DejaVu Sans when it names
 * none. Pure.
 *
 * @param string $svg
 * @param string $directory the folder of the DejaVu .ufm files
 * @return string
 */
function pg_shipment_label_svg_fonts($svg, $directory)
{
    $font = function ($family) use ($directory) {
        $family = strtolower($family);
        $stem = (strpos($family, 'mono') !== false) || (strpos($family, 'courier') !== false) ? 'DejaVuSansMono'
            : (((strpos($family, 'serif') !== false) && (strpos($family, 'sans') === false)) || (strpos($family, 'times') !== false) ? 'DejaVuSerif' : 'DejaVuSans');

        return htmlspecialchars($directory . '/' . $stem, ENT_QUOTES | ENT_XML1, 'UTF-8');
    };

    $svg = preg_replace_callback('/(font-family\s*=\s*)(["\'])(.*?)\2/i', function ($match) use ($font) {
        return $match[1] . '"' . $font($match[3]) . '"';
    }, (string) $svg);

    // A CSS value is a list of families, each a bare name or a quoted one:
    // a quote counts only at the start of an item, so the quote that closes
    // a style attribute ends a bare name instead of opening a family.
    $item = '\s*(?:"[^"<>]*"|\'[^\'<>]*\'|[^;"\'}<>,]+)';

    $svg = preg_replace_callback('/(font-family\s*:\s*)(' . $item . '(?:\s*,' . $item . ')*)/i', function ($match) use ($font) {
        return $match[1] . $font($match[2]);
    }, $svg);

    return preg_replace_callback('/<svg\b[^>]*>/i', function ($match) use ($font) {
        return (stripos($match[0], 'font-family') !== false) ? $match[0] : substr($match[0], 0, 4) . ' font-family="' . $font('sans-serif') . '"' . substr($match[0], 4);
    }, $svg, 1);
}

/**
 * An SVG label drawn into a one-page PDF of its own size by the bundled
 * dompdf (php-svg-lib), for the bulk PDF.
 *
 * @param string $svg
 * @return string the PDF, '' when it cannot be drawn
 */
function pg_shipment_label_svg_pdf($svg)
{
    $size = pg_shipment_label_svg_size($svg);
    // The picture goes in as base64, so an emoji in a name is left out here
    // and not by the writer's own pass over its HTML.
    $svg = pg_shipment_label_svg_fonts(pg_pdf_rtl_svg(pg_pdf_drawable_text($svg)), PG_FUNCTIONS_DIR . '/includes/dompdf/vendor/dompdf/dompdf/lib/fonts');
    $html = '<html><head><meta charset="utf-8"><style>@page{margin:0}body{margin:0}img{display:block;width:' . $size[0] . 'pt;height:' . $size[1] . 'pt}</style></head><body>'
        . '<img src="data:image/svg+xml;base64,' . base64_encode($svg) . '"></body></html>';

    try {
        $pdf = pg_privacy_export_pdf($html, array(0, 0, $size[0], $size[1]));
    } catch (\Throwable $exception) {
        $pdf = false;
    }

    return (is_string($pdf) && pg_label_document_valid($pdf, 'pdf')) ? $pdf : '';
}

/**
 * Remove the kept files of the rows a condition finds and mark the rows.
 *
 * @param string $where SQL condition on shipment_labels
 * @return int files removed
 */
function pg_shipment_label_remove_files($where)
{
    if (!pg_shipment_labels_ready() || ((string) $where === '')) {
        return 0;
    }

    $removed = 0;
    $rows = db_items("SELECT id, label_file FROM shipment_labels WHERE (label_removed_at = '0') AND (" . $where . ")");

    foreach ($rows as $row) {
        $path = pg_shipment_label_path((string) $row['label_file']);

        if (($path !== '') && is_file($path) && @unlink($path)) {
            $removed++;
        }

        db("UPDATE shipment_labels SET label_removed_at = '" . time() . "' WHERE id = '" . (int) $row['id'] . "'");
    }

    return $removed;
}

/**
 * Delete an order's labels: the files and the rows (delete_order()).
 *
 * @param int $order_id
 */
function pg_shipment_labels_delete_for_order($order_id)
{
    if (!pg_shipment_labels_ready()) {
        return;
    }

    $where = "order_id = '" . (int) $order_id . "'";

    pg_shipment_label_remove_files($where);
    db("DELETE FROM shipment_labels WHERE " . $where);
}

/**
 * The rows whose file is due to go (pg_shipment_label_expires_at()). The
 * delivery is the parcel's (shipping_tracking_numbers.delivered_at of the
 * same address and number).
 *
 * @param int $now
 * @param int $limit
 * @return array ids
 */
function pg_shipment_label_expired_ids($now, $limit)
{
    $delivered = pg_shipment_rows_ready()
        ? "(SELECT MAX(stn.delivered_at) FROM shipping_tracking_numbers AS stn
            WHERE (stn.ship_to_id = shipment_labels.ship_to_id) AND (stn.number = shipment_labels.number))"
        : "0";

    $keep = (int) $now - (PG_SHIPMENT_LABEL_KEEP_DAYS * 86400);
    $rows = db_items(
        "SELECT id, created_at, cancelled_at, " . $delivered . " AS delivered_at
        FROM shipment_labels
        WHERE
            (label_removed_at = '0')
            AND (
                (created_at <= '" . ((int) $now - (PG_SHIPMENT_LABEL_KEEP_DAYS_MAX * 86400)) . "')
                OR ((cancelled_at > '0') AND (cancelled_at <= '" . $keep . "'))
                OR ((" . $delivered . ") BETWEEN 1 AND '" . $keep . "')
            )
        ORDER BY id
        LIMIT " . (int) $limit);

    $ids = array();

    foreach ($rows as $row) {
        if (pg_shipment_label_expires_at($row['created_at'], (int) $row['delivered_at'], $row['cancelled_at']) <= (int) $now) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * @return string
 */
function pg_shipment_label_sweep_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/shipment_label_sweep.txt';
}

/**
 * The time a sweep run writes as its last: now, or a day back when it found
 * a full batch, so the next tick of the general job goes on with the rest
 * instead of waiting a day. Pure.
 *
 * @param int $now
 * @param int $due   rows the run found due
 * @param int $limit rows a run takes
 * @return int unix time
 */
function pg_shipment_label_sweep_stamp($now, $due, $limit)
{
    return ((int) $due >= (int) $limit) ? (int) $now - 86400 : (int) $now;
}

/**
 * The daily sweep of the general job: once a day, the files whose time is up
 * are removed and their rows marked, a batch a tick until none is left. A
 * tick between runs reads one small file.
 *
 * @return int files removed
 */
function pg_shipment_label_sweep_daily()
{
    if (!pg_shipment_labels_ready()) {
        return 0;
    }

    $path = pg_shipment_label_sweep_state_path();
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;
    $now = time();

    if (($now - $last) < 86400) {
        return 0;
    }

    @file_put_contents($path, (string) $now, LOCK_EX);

    $ids = pg_shipment_label_expired_ids($now, PG_SHIPMENT_LABEL_SWEEP_LIMIT);
    $stamp = pg_shipment_label_sweep_stamp($now, count($ids), PG_SHIPMENT_LABEL_SWEEP_LIMIT);

    if ($stamp !== $now) {
        @file_put_contents($path, (string) $stamp, LOCK_EX);
    }

    if (!$ids) {
        return 0;
    }

    return pg_shipment_label_remove_files("id IN ('" . implode("','", $ids) . "')");
}

/**
 * What a cancel() answer writes on the label row: only a success cancels;
 * a refusal or an unclear answer leaves the label as it was. Pure.
 *
 * @param array $answer pg_label_answer() of cancel()
 * @param int   $now
 * @return array column => value, empty when nothing is written
 */
function pg_shipment_label_cancel_update($answer, $now)
{
    return empty($answer['success']) ? array() : array('state' => 'cancelled', 'cancelled_at' => (int) $now);
}

/**
 * The address's tracking numbers once a cancelled label's number is taken
 * out, compared the way the parcel's unique key compares them. Pure.
 *
 * @param array  $numbers the address's numbers
 * @param string $number  the cancelled label's
 * @return array
 */
function pg_shipment_label_numbers_after_cancel($numbers, $number)
{
    $number = mb_strtolower(trim((string) $number));
    $kept = array();

    foreach ((array) $numbers as $existing) {
        if (($number === '') || (mb_strtolower(trim((string) $existing)) !== $number)) {
            $kept[] = trim((string) $existing);
        }
    }

    return $kept;
}

/**
 * Why a label is not cancelled from here, from its row and its driver alone:
 * no service is asked.
 *
 * @param array $row shipment_labels row
 * @return array code ('' when it can be cancelled; asked, cancelled or
 *               no_service), error
 */
function pg_shipment_label_cancel_check($row)
{
    if ($row['state'] === 'asked') {
        return array('code' => 'asked', 'error' => lang('The service did not say whether this label was created. If the shipment is there, cancel it there.'));
    }

    if ($row['state'] !== 'active') {
        return array('code' => 'cancelled', 'error' => lang('This label is already cancelled.'));
    }

    $driver = (string) $row['driver'];

    if (!pg_label_can($driver, 'cancel') || !pg_label_ready($driver)) {
        return array('code' => 'no_service', 'error' => lang('Its carrier label service is not switched on or cannot cancel a label. Cancel it at the service.'));
    }

    return array('code' => '', 'error' => '');
}

/**
 * Cancel a label at its service, one label of an address at a time: under
 * the lock a create takes too, so a second press never sends the
 * cancellation again.
 *
 * @param int $id shipment_labels.id
 * @return array ok, code (not_found, busy, or as pg_shipment_label_cancel_check();
 *               '' when the service itself refused), unclear (the service did
 *               not say whether it cancelled), error, order_id
 */
function pg_shipment_label_cancel($id)
{
    $ship_to_id = pg_shipment_labels_ready() ? (int) db_value("SELECT ship_to_id FROM shipment_labels WHERE id = '" . (int) $id . "'") : 0;
    $lock = pg_shipment_label_lock_name($ship_to_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return array('ok' => false, 'code' => 'busy', 'unclear' => false, 'error' => lang('A label of this address is being created or cancelled. Wait a moment, then open the order again.'), 'order_id' => 0);
    }

    $result = pg_shipment_label_cancel_locked($id);

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $result;
}

/**
 * pg_shipment_label_cancel() under the address's lock: calls the service,
 * then marks the row and takes its number off the address's parcels through
 * the shipment write path. A return label has no parcel row.
 *
 * @param int $id shipment_labels.id
 * @return array as pg_shipment_label_cancel()
 */
function pg_shipment_label_cancel_locked($id)
{
    $out = array('ok' => false, 'code' => '', 'unclear' => false, 'error' => '', 'order_id' => 0);
    $row = pg_shipment_labels_ready() ? db_item("SELECT * FROM shipment_labels WHERE id = '" . (int) $id . "'") : null;

    if (!$row) {
        $out['code'] = 'not_found';
        $out['error'] = lang('Record not found.');
        return $out;
    }

    $out['order_id'] = (int) $row['order_id'];
    $driver = (string) $row['driver'];
    $check = pg_shipment_label_cancel_check($row);

    if ($check['code'] !== '') {
        return $check + $out;
    }

    $account = pg_label_account(pg_label_fields($driver), pg_label_settings($driver));
    $answer = pg_label_call($driver, 'cancel', array((string) $row['reference'], $account));
    $update = pg_shipment_label_cancel_update($answer, time());

    if (!$update) {
        $out['unclear'] = !empty($answer['unclear']);
        $out['error'] = $out['unclear']
            ? lang('The service did not say whether the label was cancelled. Check the shipment there.')
            : lang(array('string' => 'The service refused to cancel the label: {var:1}', 'vars' => array($answer['error'])));
        return $out;
    }

    db("UPDATE shipment_labels SET state = '" . e($update['state']) . "', cancelled_at = '" . (int) $update['cancelled_at'] . "' WHERE id = '" . (int) $row['id'] . "'");

    // The cancelled label costs nothing: its cost row goes.
    pg_shipment_label_profit((int) $row['order_id'], (int) $row['id'], array(), (int) $update['cancelled_at']);

    if (!(int) $row['is_return'] && ((string) $row['number'] !== '')) {
        $numbers = array();

        foreach (pg_shipment_rows((int) $row['ship_to_id']) as $parcel) {
            $numbers[] = $parcel['number'];
        }

        pg_shipment_prune((int) $row['ship_to_id'], pg_shipment_label_numbers_after_cancel($numbers, $row['number']));
    }

    log_activity(lang(array('string' => 'A shipping label of order {var:1} was cancelled: {var:2}', 'vars' => array((string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $row['order_id'] . "'"), $row['number']))));

    $out['ok'] = true;

    return $out;
}

/**
 * The labels a bulk print takes: the active outbound ones of the selected
 * orders, in the order the orders were selected, then by address and age.
 * Pure.
 *
 * @param array $rows      shipment_labels rows
 * @param array $order_ids in the order selected
 * @return array
 */
function pg_shipment_label_print_selection($rows, $order_ids)
{
    $position = array_flip(array_map('intval', array_values((array) $order_ids)));
    $selection = array();

    foreach ((array) $rows as $row) {
        if (($row['state'] === 'active') && !(int) $row['is_return'] && isset($position[(int) $row['order_id']])) {
            $selection[] = $row;
        }
    }

    usort($selection, function ($a, $b) use ($position) {
        $order = array(
            array($position[(int) $a['order_id']], (int) $a['ship_to_id'], (int) $a['id']),
            array($position[(int) $b['order_id']], (int) $b['ship_to_id'], (int) $b['id']),
        );

        return ($order[0] < $order[1]) ? -1 : (($order[0] > $order[1]) ? 1 : 0);
    });

    return $selection;
}

/**
 * Open labels for the addresses of the selected orders that have no active
 * one, at most $limit service calls a run. A package whose marketplace
 * makes its label now gets that one, for one box, read once without
 * waiting (mp_label_create_for_ship_to()); a carrier label service's would
 * be a second shipment of the parcel. An order not completed is not
 * selected; an address pg_shipment_label_create_check() refuses, or one
 * with a tracking number already, is reported and passed over
 * (pg_shipment_label_bulk_run()).
 *
 * @param array $order_ids
 * @param int   $user_id
 * @param int   $limit
 * @return array created, failed (list of sentences), left (addresses not reached)
 */
function pg_shipment_label_bulk_create($order_ids, $user_id, $limit = 20)
{
    $out = array('created' => 0, 'failed' => array(), 'left' => 0, 'refused' => array());
    $order_ids = array_values(array_filter(array_map('intval', (array) $order_ids)));

    if (!$order_ids || !pg_shipment_labels_ready()) {
        return $out;
    }

    $addresses = db_values(
        "SELECT DISTINCT order_items.ship_to_id
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.order_id IN ('" . implode("','", $order_ids) . "'))
            AND (orders.status NOT IN ('incomplete', 'cancelled'))
            AND (order_items.ship_to_id > 0)" . pg_order_item_active_sql() . "
            AND NOT EXISTS (
                SELECT 1 FROM shipment_labels
                WHERE (shipment_labels.ship_to_id = order_items.ship_to_id) AND (shipment_labels.state = 'active') AND (shipment_labels.is_return = '0'))
        ORDER BY order_items.ship_to_id");

    if (function_exists('set_time_limit')) {
        pg_time_limit(300);
    }

    $marketplaces = array();

    // A marketplace's own label goes to the marketplace; anything else is
    // checked here without a call, so a refusal does not use the cap.
    $check = function ($ship_to_id) use (&$marketplaces) {
        $marketplace = pg_shipment_label_marketplace((int) $ship_to_id);
        $marketplaces[$ship_to_id] = ($marketplace && ($marketplace['offer'] === 'create'));

        if ($marketplaces[$ship_to_id]) {
            return '';
        }

        $check = pg_shipment_label_create_check((int) $ship_to_id);

        if (!$check['ok']) {
            return (string) $check['error'];
        }

        return pg_shipment_label_bulk_numbered_refusal((int) db_value(
            "SELECT COUNT(*) FROM shipping_tracking_numbers WHERE ship_to_id = '" . (int) $ship_to_id . "'"));
    };

    $create = function ($ship_to_id) use (&$marketplaces, $user_id) {
        if (!empty($marketplaces[$ship_to_id])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/labels.php');
        }

        return !empty($marketplaces[$ship_to_id])
            ? mp_label_create_for_ship_to((int) $ship_to_id, 1, $user_id, false)
            : pg_shipment_label_create((int) $ship_to_id, $user_id);
    };

    return pg_shipment_label_bulk_run($addresses, $limit, $check, $create);
}

/**
 * The refusal of Create Labels for an address that has a tracking number
 * already (entered by hand, a CSV upload, an import): its parcel has gone,
 * and a label would buy a second shipment. The automatic label and the Pack
 * screen pass over the same addresses; Create Label on the order stays for
 * a person who means it. Pure.
 *
 * @param int $numbers the address's shipping_tracking_numbers rows
 * @return string '' when the address may go to a service
 */
function pg_shipment_label_bulk_numbered_refusal($numbers)
{
    return ((int) $numbers > 0)
        ? lang('An address that has a tracking number already gets no label from Create Labels. Create it from its order if the parcel is to be sent again.')
        : '';
}

/**
 * The loop of a bulk label run. $check answers '' for an address that may
 * go to a service, else the refusal; a refusal is reported on every run but
 * uses no place of the $limit calls and is not left, as a rerun would only
 * refuse it again. Past the cap, the addresses that pass the check are left.
 *
 * @param array    $addresses ship_to ids
 * @param int      $limit     service calls a run
 * @param callable $check     function ($ship_to_id): string
 * @param callable $create    function ($ship_to_id): array ok, error
 * @return array created, failed (list of sentences), left, refused (sentence
 *               => the ship_to ids it is about)
 */
function pg_shipment_label_bulk_run($addresses, $limit, $check, $create)
{
    $out = array('created' => 0, 'failed' => array(), 'left' => 0, 'refused' => array());
    $calls = 0;

    foreach ($addresses as $ship_to_id) {
        $refusal = (string) $check($ship_to_id);

        if ($refusal !== '') {
            $out['failed'][] = $refusal;
            $out['refused'][$refusal][] = $ship_to_id;
            continue;
        }

        if ($calls >= (int) $limit) {
            $out['left']++;
            continue;
        }

        $calls++;
        $result = $create($ship_to_id);

        if (!empty($result['ok'])) {
            $out['created']++;
        } else {
            $out['failed'][] = (string) $result['error'];
            $out['refused'][(string) $result['error']][] = $ship_to_id;
        }
    }

    return $out;
}

/**
 * The refusals of a bulk run, each sentence once with the orders it is
 * about: "The order is not paid. (#1003, #1007)".
 *
 * @param array $run pg_shipment_label_bulk_run()
 * @return array plain sentences
 */
function pg_shipment_label_bulk_refusals($run)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

    $texts = array();

    foreach ((array) ($run['refused'] ?? array()) as $refusal => $ship_to_ids) {
        $numbers = array();

        foreach ((array) db_items(
            "SELECT DISTINCT orders.id, orders.order_number
            FROM ship_tos
            INNER JOIN orders ON orders.id = ship_tos.order_id
            WHERE ship_tos.id IN ('" . implode("','", array_map('intval', $ship_to_ids)) . "')
            ORDER BY orders.id") as $order) {
            $numbers[] = '#' . pg_order_log_number($order);
        }

        $texts[] = $refusal . ($numbers ? ' (' . pg_bulk_result_names($numbers) . ')' : '');
    }

    return $texts;
}

/**
 * The labels of the selected orders as one PDF, merged now and never kept.
 * One whose parcel came back is not printed again.
 * An SVG label is drawn into a page of its own. A readable ZPL label (for a
 * thermal printer) is counted on a last page as part of the .zpl download
 * (pg_shipment_label_bulk_zpl()); a label that cannot be read or drawn is
 * listed there instead, to be printed from its order.
 *
 * @param array $order_ids in the order selected
 * @return array ok, error, document, count (labels in the PDF)
 */
function pg_shipment_label_bulk_pdf($order_ids)
{
    $out = array('ok' => false, 'error' => '', 'document' => '', 'count' => 0);
    $order_ids = array_values(array_filter(array_map('intval', (array) $order_ids)));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
    $rows = ($order_ids && pg_shipment_labels_ready())
        ? db_items(
            "SELECT shipment_labels.*, orders.order_number
            FROM shipment_labels
            LEFT JOIN orders ON orders.id = shipment_labels.order_id
            WHERE shipment_labels.order_id IN ('" . implode("','", $order_ids) . "') AND NOT " . pg_shipment_label_returned_sql())
        : array();

    $documents = array();
    $labels = array();
    $left_out = array();
    $zpl_count = 0;

    foreach (pg_shipment_label_print_selection($rows, $order_ids) as $row) {
        $document = pg_shipment_label_document($row);

        // A readable ZPL label goes into the .zpl download instead.
        if (pg_shipment_label_bulk_zpl_readable($document)) {
            $zpl_count++;
            continue;
        }

        // An SVG joins as a page dompdf draws; one it cannot draw is listed.
        $pdf = ($document['ok'] && ($document['format'] === 'svg')) ? pg_shipment_label_svg_pdf($document['document']) : '';

        if ($document['ok'] && (($document['format'] === 'pdf') || ($pdf !== ''))) {
            $documents[] = ($pdf !== '') ? $pdf : $document['document'];
            $labels[] = $row;
        } else {
            $left_out[] = $row;
        }
    }

    $skipped = array();
    $merged = pg_pdf_merge($documents, $skipped);

    foreach ($skipped as $position) {
        $left_out[] = $labels[$position];
    }

    $out['count'] = count($documents) - count($skipped);

    $note = pg_shipment_label_bulk_note($left_out, $zpl_count);

    if ($note !== '') {
        $page = pg_privacy_export_pdf($note);
        $merged = is_string($page) ? pg_pdf_merge(array_merge($merged !== '' ? array($merged) : array(), array($page))) : $merged;
    }

    if (($merged === '') || (($out['count'] === 0) && ($note === ''))) {
        $out['error'] = lang('The selected orders have no active shipping label.');
        return $out;
    }

    $out['ok'] = true;
    $out['document'] = $merged;

    return $out;
}

/**
 * The last page of a bulk PDF: how many ZPL labels are in the .zpl
 * download, and the labels in neither file, to be printed from their
 * orders. Empty when there is nothing to say. Pure.
 *
 * @param array $left_out  shipment_labels rows with order_number
 * @param int   $zpl_count readable ZPL labels of the same run
 * @return string HTML for pg_privacy_export_pdf(), or ''
 */
function pg_shipment_label_bulk_note($left_out, $zpl_count)
{
    if (!$left_out && ($zpl_count < 1)) {
        return '';
    }

    $mirror = pg_pdf_rtl_mirror_attr(lang(array('info' => '')));
    $note = (($mirror !== '') ? '<html' . $mirror . '>' : '') . '<meta charset="utf-8">';

    if ($zpl_count > 0) {
        $note .= '<p>' . h(lang(array('string' => '{var:1} ZPL label(s) are in the Download ZPL Labels file.', 'vars' => array(pg_format_number($zpl_count, 0))))) . '</p>';
    }

    if ($left_out) {
        $note .= '<h3>' . h(lang('Labels not in this PDF')) . '</h3><p>' . h(lang('Print these from their orders.')) . '</p><ul>';

        foreach ($left_out as $row) {
            $note .= '<li>' . h(lang(array('string' => 'Order {var:1}: {var:2} ({var:3})', 'vars' => array($row['order_number'], $row['number'], strtoupper($row['label_format']))))) . '</li>';
        }

        $note .= '</ul>';
    }

    return $note;
}

/**
 * Whether a label's document (pg_shipment_label_document()) goes into the
 * bulk .zpl: read, ZPL, and holding a label. Pure.
 *
 * @param array $document ok, document, format
 * @return bool
 */
function pg_shipment_label_bulk_zpl_readable($document)
{
    return !empty($document['ok']) && (($document['format'] ?? '') === 'zpl') && pg_label_document_valid($document['document'] ?? '', 'zpl');
}

/**
 * ZPL documents as one file for a thermal printer: in the given order,
 * trailing whitespace trimmed, one newline between and after them. A
 * document with several labels (one per box or piece) stays whole. Pure.
 *
 * @param string[] $documents
 * @return string
 */
function pg_shipment_label_zpl_join($documents)
{
    $documents = array_map('rtrim', array_map('strval', (array) $documents));

    return $documents ? implode("\n", $documents) . "\n" : '';
}

/**
 * The ZPL labels of the selected orders as one .zpl file, joined now and
 * never kept: the same labels and order as the bulk PDF, only the readable
 * ZPL ones. Labels whose document could not be read are returned for the
 * caller; a PDF or SVG label is the bulk PDF's.
 *
 * @param array $order_ids in the order selected
 * @return array ok, error, document, count, unreadable (shipment_labels rows)
 */
function pg_shipment_label_bulk_zpl($order_ids)
{
    $out = array('ok' => false, 'error' => '', 'document' => '', 'count' => 0, 'unreadable' => array());
    $order_ids = array_values(array_filter(array_map('intval', (array) $order_ids)));

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');
    $rows = ($order_ids && pg_shipment_labels_ready())
        ? db_items(
            "SELECT shipment_labels.*, orders.order_number
            FROM shipment_labels
            LEFT JOIN orders ON orders.id = shipment_labels.order_id
            WHERE shipment_labels.order_id IN ('" . implode("','", $order_ids) . "') AND NOT " . pg_shipment_label_returned_sql())
        : array();

    $documents = array();

    foreach (pg_shipment_label_print_selection($rows, $order_ids) as $row) {
        $document = pg_shipment_label_document($row);

        if (pg_shipment_label_bulk_zpl_readable($document)) {
            $documents[] = $document['document'];
        } elseif (!$document['ok'] || ($document['format'] === 'zpl')) {
            $out['unreadable'][] = $row;
        }
    }

    if (!$documents) {
        $out['error'] = lang('The selected orders have no active ZPL label.');
        return $out;
    }

    $out['ok'] = true;
    $out['count'] = count($documents);
    $out['document'] = pg_shipment_label_zpl_join($documents);

    return $out;
}


/* ---------------------------------------------------------------------------
   Pickup requests
   --------------------------------------------------------------------------- */

/**
 * Whether a label can keep its pickup confirmation (pickup_ref, pickup_at).
 *
 * @return bool
 */
function pg_shipment_labels_pickup_ready()
{
    return pg_shipment_labels_ready()
        && pg_schema_has('shipment_labels', 'pickup_ref')
        && pg_schema_has('shipment_labels', 'pickup_at');
}

/**
 * The label services that are on and can book a pickup.
 *
 * @return string[] driver keys
 */
function pg_shipment_label_pickup_drivers()
{
    $drivers = array();

    if (!pg_shipment_labels_pickup_ready()) {
        return $drivers;
    }

    foreach (array_keys(pg_label_drivers()) as $key) {
        if (pg_label_can($key, 'pickup') && pg_label_ready($key)) {
            $drivers[] = $key;
        }
    }

    return $drivers;
}

/**
 * The window a pickup is asked for, from the date and times the operator
 * picked in the site's time zone. Pure but for the time zone.
 *
 * @param string $date Y-m-d
 * @param string $from H:i
 * @param string $to   H:i
 * @param int    $now
 * @return array start, end (unix time), error ('' when the window is usable)
 */
function pg_shipment_label_pickup_window($date, $from, $to, $now)
{
    $out = array('start' => 0, 'end' => 0, 'error' => '');
    $date = is_scalar($date) ? trim((string) $date) : '';
    $from = is_scalar($from) ? trim((string) $from) : '';
    $to = is_scalar($to) ? trim((string) $to) : '';

    if ((preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $day) !== 1) || !checkdate((int) $day[2], (int) $day[3], (int) $day[1])
        || (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $from, $start) !== 1)
        || (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $to, $end) !== 1)) {
        $out['error'] = lang('Choose the date and the time window of the pickup.');
        return $out;
    }

    $out['start'] = mktime((int) $start[1], (int) $start[2], 0, (int) $day[2], (int) $day[3], (int) $day[1]);
    $out['end'] = mktime((int) $end[1], (int) $end[2], 0, (int) $day[2], (int) $day[3], (int) $day[1]);

    if ($out['end'] <= $out['start']) {
        $out['error'] = lang('The end of the pickup window must come after its start.');
    } elseif ($out['end'] <= (int) $now) {
        $out['error'] = lang('The pickup window has already passed.');
    }

    return $out;
}

/**
 * The labels a pickup can take, one request each per label service and
 * carrier: active outbound labels of a service that books pickups whose
 * parcel the carrier does not have yet. A parcel scanned, on its way,
 * delivered or sent back has left the store; a label stays active after
 * that, and the carrier would be sent for it again. Pure.
 *
 * @param array    $rows    shipment_labels rows with carrier, parcel_status
 *                          and parcel_delivered_at (the parcel's)
 * @param string[] $drivers pg_shipment_label_pickup_drivers()
 * @return array "driver carrier" => rows, in the order given
 */
function pg_shipment_label_pickup_groups($rows, $drivers)
{
    $groups = array();
    $handed_over = array('in_transit', 'out_for_delivery', 'delivered', 'returned');

    foreach ((array) $rows as $row) {
        if (($row['state'] !== 'active') || (int) $row['is_return'] || ((string) $row['reference'] === '')
            || !in_array((string) $row['driver'], (array) $drivers, true)) {
            continue;
        }

        if (in_array(isset($row['parcel_status']) ? (string) $row['parcel_status'] : '', $handed_over, true)
            || (isset($row['parcel_delivered_at']) && ((int) $row['parcel_delivered_at'] > 0))) {
            continue;
        }

        $groups[$row['driver'] . ' ' . (isset($row['carrier']) ? (string) $row['carrier'] : '')][] = $row;
    }

    return $groups;
}

/**
 * The labels of a request that have a pickup booked already. Pure.
 *
 * @param array $groups pg_shipment_label_pickup_groups()
 * @return array rows
 */
function pg_shipment_label_pickup_booked($groups)
{
    $booked = array();

    foreach ((array) $groups as $rows) {
        foreach ($rows as $row) {
            if (isset($row['pickup_ref']) && ((string) $row['pickup_ref'] !== '')) {
                $booked[] = $row;
            }
        }
    }

    return $booked;
}

/**
 * The warning a request on booked labels stops with: a second pickup may be
 * charged again. Pure.
 *
 * @param array $booked pg_shipment_label_pickup_booked()
 * @return string '' when none is booked
 */
function pg_shipment_label_pickup_warning($booked)
{
    if (!$booked) {
        return '';
    }

    $references = array();

    foreach ($booked as $row) {
        $references[(string) $row['pickup_ref']] = true;
    }

    return lang(array(
        'string' => '{var:1} label(s) already have a pickup booked ({var:2}). A second request may be charged again: tick "Book another pickup" to send it anyway.',
        'vars'   => array(pg_format_number(count($booked), 0), implode(', ', array_slice(array_keys($references), 0, 5))),
    ));
}

/**
 * What a label with a booked pickup shows: the confirmation and the start
 * of the window, in the panel's date and time format and in the site's time
 * zone the window was asked in.
 *
 * @param array $label a shipment_labels row
 * @return string HTML (the times are get_absolute_time()'s <time>), '' when
 *                no pickup is booked
 */
function pg_shipment_label_pickup_badge($label)
{
    $reference = isset($label['pickup_ref']) ? (string) $label['pickup_ref'] : '';

    if ($reference === '') {
        return '';
    }

    $at = isset($label['pickup_at']) ? (int) $label['pickup_at'] : 0;
    $when = ($at > 0)
        ? get_absolute_time(array('timestamp' => $at, 'type' => 'date')) . ' ' . get_absolute_time(array('timestamp' => $at, 'type' => 'time', 'timezone_type' => 'site'))
        : '';

    return lang(array('string' => 'Pickup booked: {var:1}, {var:2}', 'vars' => array(h($reference), $when)));
}

/**
 * Active outbound labels of orders or of one address, with the parcel's
 * carrier and status. A cancelled or incomplete order's labels are left out, as the
 * order screen offers them no pickup and Create Labels skips such orders.
 *
 * @param array $order_ids
 * @param int   $ship_to_id 0 for the orders' labels
 * @return array rows
 */
function pg_shipment_label_pickup_rows($order_ids, $ship_to_id = 0)
{
    if (!pg_shipment_labels_pickup_ready()) {
        return array();
    }

    if ($ship_to_id > 0) {
        $where = "sl.ship_to_id = '" . (int) $ship_to_id . "'";
    } else {
        $order_ids = array_values(array_filter(array_map('intval', (array) $order_ids)));

        if (!$order_ids) {
            return array();
        }

        $where = 'sl.order_id IN (' . implode(',', $order_ids) . ')';
    }

    // A parcel is unique by (ship_to_id, number): one carrier and one
    // status a label.
    $parcel = pg_shipment_rows_ready()
        ? 'stn.carrier AS carrier, stn.status AS parcel_status, stn.delivered_at AS parcel_delivered_at'
        : "'' AS carrier, '' AS parcel_status, 0 AS parcel_delivered_at";

    return db_items(
        "SELECT sl.*, " . $parcel . "
        FROM shipment_labels AS sl
        JOIN orders AS o ON o.id = sl.order_id
        LEFT JOIN shipping_tracking_numbers AS stn ON stn.ship_to_id = sl.ship_to_id AND stn.number = sl.number AND sl.number <> ''
        WHERE " . $where . " AND sl.state = 'active' AND sl.is_return = 0
            AND o.status NOT IN ('incomplete', 'cancelled')
        ORDER BY sl.order_id, sl.ship_to_id, sl.id");
}

/**
 * What a pickup answer that booked nothing says, with the service's name:
 * the driver's own reason (a whole sentence, said once), or that the
 * service did not say whether it booked one. Pure but for the names.
 *
 * @param string $driver
 * @param array  $answer pg_label_answer() of pickup()
 * @return string '' for a booking with a confirmation that can be kept
 */
function pg_shipment_label_pickup_failure($driver, $answer)
{
    $reference = isset($answer['reference']) ? (string) $answer['reference'] : '';

    if (!empty($answer['success']) && ($reference !== '') && (strlen($reference) <= 64)) {
        return '';
    }

    $error = isset($answer['error']) ? trim((string) $answer['error']) : '';

    if (!empty($answer['success']) || !empty($answer['unclear'])) {
        $text = lang('The service did not say whether the pickup was booked. Check it there before asking again.');
    } else {
        $text = ($error !== '') ? $error : lang('The carrier refused the pickup request.');
    }

    return pg_shipment_label_driver_name($driver) . ': ' . $text;
}

/**
 * Books a pickup for the labels: one request per label service and carrier
 * for the chosen date and window; each confirmation is written on every
 * label its request took. Labels with a pickup booked stop the whole
 * request unless $again.
 *
 * One request at a time a site: the look for a booked pickup and the calls
 * run under one lock, so a second press never books the courier twice.
 *
 * @param array  $rows   pg_shipment_label_pickup_rows()
 * @param string $date   Y-m-d
 * @param string $from   H:i
 * @param string $to     H:i
 * @param bool   $again  book even where a pickup is booked
 * @return array booked (labels), requests, failed (sentences), warning
 */
function pg_shipment_label_pickup_request($rows, $date, $from, $to, $again)
{
    $lock = str_replace('pg_label_ship_to_', 'pg_label_pickup_', pg_shipment_label_lock_name(0));

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 0)") !== 1) {
        return array('booked' => 0, 'requests' => 0, 'failed' => array(lang('A pickup is being booked right now. Wait a moment, then look at the labels again.')), 'warning' => '');
    }

    $result = pg_shipment_label_pickup_request_locked(pg_shipment_label_pickup_rows_now($rows), $date, $from, $to, $again);

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return $result;
}

/**
 * The rows of a pickup request as they are now: a label cancelled since they
 * were read is left out, and a pickup booked since shows.
 *
 * @param array $rows pg_shipment_label_pickup_rows()
 * @return array
 */
function pg_shipment_label_pickup_rows_now($rows)
{
    $ids = array_map('intval', array_column((array) $rows, 'id'));
    $now = array();

    if ($ids) {
        foreach ((array) db_items("SELECT id, pickup_ref FROM shipment_labels WHERE id IN (" . implode(',', $ids) . ") AND state = 'active'") as $label) {
            $now[(int) $label['id']] = (string) $label['pickup_ref'];
        }
    }

    $kept = array();

    foreach ((array) $rows as $row) {
        if (isset($now[(int) $row['id']])) {
            $kept[] = array_merge($row, array('pickup_ref' => $now[(int) $row['id']]));
        }
    }

    return $kept;
}

/**
 * pg_shipment_label_pickup_request() under its lock.
 *
 * @return array as pg_shipment_label_pickup_request()
 */
function pg_shipment_label_pickup_request_locked($rows, $date, $from, $to, $again)
{
    $out = array('booked' => 0, 'requests' => 0, 'failed' => array(), 'warning' => '');
    $groups = pg_shipment_label_pickup_groups($rows, pg_shipment_label_pickup_drivers());

    if (!$groups) {
        $out['failed'][] = lang('None of these orders has an active label of a carrier label service that books pickups.');
        return $out;
    }

    $window = pg_shipment_label_pickup_window($date, $from, $to, time());

    if ($window['error'] !== '') {
        $out['failed'][] = $window['error'];
        return $out;
    }

    if (!$again) {
        $out['warning'] = pg_shipment_label_pickup_warning(pg_shipment_label_pickup_booked($groups));

        if ($out['warning'] !== '') {
            return $out;
        }
    }

    foreach ($groups as $labels) {
        $driver = (string) $labels[0]['driver'];
        $references = array();
        $ids = array();

        foreach ($labels as $label) {
            $references[] = (string) $label['reference'];
            $ids[] = (int) $label['id'];
        }

        $account = pg_label_account(pg_label_fields($driver), pg_label_settings($driver));
        $answer = pg_label_call($driver, 'pickup', array(array('references' => $references, 'start' => $window['start'], 'end' => $window['end']), $account));

        $failure = pg_shipment_label_pickup_failure($driver, $answer);

        if ($failure !== '') {
            $out['failed'][] = $failure;
            continue;
        }

        db("UPDATE shipment_labels SET pickup_ref = '" . e($answer['reference']) . "', pickup_at = '" . (int) $window['start'] . "' WHERE id IN (" . implode(',', $ids) . ")");

        $out['booked'] += count($ids);
        $out['requests']++;

        log_activity(lang(array('string' => 'A carrier pickup was booked for {var:1} label(s): {var:2}', 'vars' => array(count($ids), $answer['reference']))));
    }

    return $out;
}

/**
 * The end of the pickup fields' names for a request: '' for the orders
 * list's one dialog, "_<ship_to_id>" for an address on the order screen,
 * whose dialogs all post with shipment-label-form and would otherwise send
 * the last address's date and window. Pure.
 *
 * @param string $request bulk_pickup or pickup-<ship_to_id>
 * @return string
 */
function pg_shipment_label_pickup_suffix($request)
{
    return (preg_match('/^pickup-([1-9][0-9]*)$/', (string) $request, $match) === 1) ? '_' . $match[1] : '';
}

/**
 * The date, window and "book another" box a request posted, read from its
 * own dialog's fields. Pure.
 *
 * @param array  $post    the posted fields
 * @param string $request bulk_pickup or pickup-<ship_to_id>
 * @return array date, from, to (text, '' when missing), again (bool)
 */
function pg_shipment_label_pickup_input($post, $request)
{
    $suffix = pg_shipment_label_pickup_suffix($request);
    $out = array();

    foreach (array('date', 'from', 'to') as $name) {
        $value = isset($post['pickup_' . $name . $suffix]) ? $post['pickup_' . $name . $suffix] : '';
        $out[$name] = is_scalar($value) ? (string) $value : '';
    }

    $out['again'] = !empty($post['pickup_again' . $suffix]);

    return $out;
}

/**
 * The pickup dialog: date, window, the "book another" box and the send
 * button, its fields posted with the form named (the orders list's own, or
 * the order screen's shipment-label-form). It prints the date order and the
 * field script its date and times are drawn with: the orders list prints
 * them only with its advanced filters open.
 *
 * @param string $id      the dialog's id
 * @param string $form    the form id the fields belong to, '' for the
 *                        form the dialog sits in
 * @param string $request the label_request value sent
 * @param string $note    a warning shown above the fields, '' for none
 * @return string HTML
 */
function pg_shipment_label_pickup_dialog($id, $form, $request, $note = '')
{
    $owner = ($form !== '') ? ' form="' . h($form) . '"' : '';
    $suffix = pg_shipment_label_pickup_suffix($request);
    $tomorrow = date('Y-m-d', strtotime('+1 day'));

    // Enter in a field sends this dialog's request: the drawn date and time
    // boxes carry no form attribute, so Enter there submitted the form around
    // the dialog (on the order screen, the order form, which saved the order).
    // A change goes first, so a typed date or time reaches its posted field.
    $enter = "if (event.key === 'Enter' && event.target.tagName === 'INPUT') { event.preventDefault(); event.target.dispatchEvent(new Event('change', { bubbles: true })); this.querySelector('button[name=label_request]').click(); }";

    return '<dialog id="' . h($id) . '" class="dialog" aria-labelledby="' . h($id) . '_title" onkeydown="' . h($enter) . '">
            <div class="dialog-header">
                <h5 class="dialog-title" id="' . h($id) . '_title">' . lang('Request Pickup') . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="small fg-secondary">' . lang('The carrier collects the active labels at the sender address of the label service. One request is sent for each carrier.') . '</p>
                ' . (($note !== '') ? '<div class="alert theme-warning small">' . h($note) . '</div>' : '') . '
                <div class="row g-5">
                    <div class="col-12 sm:col-4">
                        <label class="form-label" for="' . h($id) . '_date">' . lang('Date') . '</label>
                        <input type="date" data-pg-date class="form-control" id="' . h($id) . '_date" name="pickup_date' . $suffix . '" value="' . h($tomorrow) . '" min="' . h(date('Y-m-d')) . '"' . $owner . '>
                    </div>
                    <div class="col-6 sm:col-4">
                        <label class="form-label" for="' . h($id) . '_from">' . lang('Earliest time') . '</label>
                        <input type="time" data-pg-time class="form-control" id="' . h($id) . '_from" name="pickup_from' . $suffix . '" value="09:00"' . $owner . '>
                    </div>
                    <div class="col-6 sm:col-4">
                        <label class="form-label" for="' . h($id) . '_to">' . lang('Latest time') . '</label>
                        <input type="time" data-pg-time class="form-control" id="' . h($id) . '_to" name="pickup_to' . $suffix . '" value="17:00"' . $owner . '>' . get_date_picker_format() . pg_fields_script() . '
                    </div>
                    <div class="col-12">
                        <div class="form-field">
                            <input class="check" type="checkbox" id="' . h($id) . '_again" name="pickup_again' . $suffix . '" value="1"' . $owner . '>
                            <label for="' . h($id) . '_again">' . lang('Book another pickup') . '</label>
                            <div class="form-text">' . lang('Needed only for labels that already have a pickup booked: a second pickup may be charged again.') . '</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="dialog-footer">
                <button type="button" class="no-submit btn btn-solid theme-secondary" data-bs-dismiss="dialog">' . lang('Close') . '</button>
                <button type="submit" formaction="shipment_label.php" name="label_request" value="' . h($request) . '"' . $owner . ' class="btn btn-solid theme-primary"><i class="bi bi-truck me-3" aria-hidden="true"></i>' . lang('Request Pickup') . '</button>
            </div>
        </dialog>';
}

/**
 * Keeps, for the order screen's next load, the Create Label request that
 * was refused with a question (pg_shipment_label_confirm_names()), so the
 * screen asks whether to create the label anyway. One per session; a later
 * refusal replaces it.
 *
 * @param int    $order_id
 * @param string $request  create-<ship_to_id> or return-<ship_to_id>
 * @param string $chosen   the carrier chooser's driver, '' for none
 * @param string $question the refusal's sentence
 * @param array  $confirm  the confirmations a yes sends: those given
 *                         already and the one asked now
 * @return void
 */
function pg_shipment_label_confirm_keep($order_id, $request, $chosen, $question, $confirm = array('confirm_no_collection'))
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

    $_SESSION['software']['shipment_label_confirm'] = array(
        'order_id' => (int) $order_id,
        'request'  => (string) $request,
        'driver'   => (string) $chosen,
        'question' => (string) $question,
        'confirm'  => array_values((array) $confirm),
        // The reason that let goods go before their proof is approved goes
        // along with the yes.
        'proof_reason' => pg_order_proof_ship_release((int) substr((string) $request, strlen('create-'))),
    );
}

/**
 * The refusals of Create Label a person may confirm, each with the field of
 * the yes. Pure.
 *
 * @return array refusal code => field name
 */
function pg_shipment_label_confirm_names()
{
    return array('cod_not_collected' => 'confirm_no_collection', 'asked_before' => 'confirm_unclear', 'refunded_before_sending' => 'confirm_refunded');
}

/**
 * The kept Create Label request of an order, taken out of the session so
 * the question is asked once; null when none was kept for this order.
 *
 * @param int $order_id
 * @return array|null order_id, request, driver, question, confirm
 */
function pg_shipment_label_confirm_take($order_id)
{
    $kept = $_SESSION['software']['shipment_label_confirm'] ?? null;

    if (!is_array($kept) || ((int) ($kept['order_id'] ?? 0) !== (int) $order_id)) {
        return null;
    }

    unset($_SESSION['software']['shipment_label_confirm']);

    return $kept;
}

/**
 * The order screen's question for a kept Create Label request: a hidden
 * form that sends the same request with its confirmations, and the
 * script that asks in the panel's confirm dialog and sends it on a yes. ''
 * for no request or one of another shape. Pure but for the token field.
 *
 * @param array|null $kept  pg_shipment_label_confirm_take()
 * @param string     $token get_token_field()
 * @param string     $send_to
 * @return string
 */
function pg_shipment_label_confirm_markup($kept, $token, $send_to)
{
    if (!is_array($kept) || !preg_match('/^(create|return)-[1-9][0-9]*$/', (string) ($kept['request'] ?? ''), $match)) {
        return '';
    }

    // A return label is asked about for one reason only.
    if (($match[1] === 'return') && !in_array('confirm_unclear', (array) ($kept['confirm'] ?? array()), true)) {
        return '';
    }

    $ask = array(
        'title'       => lang('Create the label anyway?'),
        'message'     => (string) ($kept['question'] ?? ''),
        'confirmText' => lang('Create Label'),
        'variant'     => 'warning',
        'look'        => 'a',
        'afterClose'  => true,
    );

    $confirm = '';

    foreach (array_intersect(pg_shipment_label_confirm_names(), (array) ($kept['confirm'] ?? array('confirm_no_collection'))) as $name) {
        $confirm .= '
            <input type="hidden" name="' . $name . '" value="1">';
    }

    if ((string) ($kept['proof_reason'] ?? '') !== '') {
        $confirm .= '
            <input type="hidden" name="proof_reason" value="' . h($kept['proof_reason']) . '">';
    }

    return '<form method="post" action="shipment_label.php" id="shipment-label-confirm-form" class="d-none">
            ' . $token . '
            <input type="hidden" name="send_to" value="' . h($send_to) . '">
            <input type="hidden" name="label_request" value="' . h($kept['request']) . '">
            <input type="hidden" name="label_driver" value="' . h((string) ($kept['driver'] ?? '')) . '">' . $confirm . '
        </form>
        <script>
        (function () {
            // A cash-on-delivery order whose carrier does not collect, a box
            // with refunded units, or a label asked for before without a clear
            // answer: the label is created only after a yes.
            var ask = ' . json_encode($ask, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
            function run() {
                var form = document.getElementById("shipment-label-confirm-form");
                if (!form) { return; }
                var answer = (typeof window.pgConfirm === "function")
                    ? window.pgConfirm(ask)
                    : Promise.resolve(window.confirm(ask.message + "\n\n" + ask.title));
                answer.then(function (ok) {
                    if (ok) { form.submit(); }
                });
            }
            if (document.readyState === "loading") {
                document.addEventListener("DOMContentLoaded", run);
            } else {
                run();
            }
        })();
        </script>';
}
