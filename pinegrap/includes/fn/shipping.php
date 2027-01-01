<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shipment rows (shipping_tracking_numbers): the one way a tracking
 * number is written, removed and marked delivered.
 *
 * Three writers used to keep the table each in their own way. The order
 * screen replaced an address's list, the marketplace import inserted the
 * number it was handed, and neither wrote anything but the number, so the
 * carrier, the day the parcel left and the day it arrived were worked out
 * again at every read from the shipping method's code and checkout's
 * estimated dates. Since the 2026.11.0 schema (11.0.20) the row has columns
 * for all of that; pg_shipment_record() fills them, pg_shipment_prune() is the
 * only delete, and pg_shipment_delivered() is the only place a delivery is
 * announced, so order.delivered and the order_delivered e-mail go out once
 * per address whichever side learnt of it.
 *
 * Carrier recognition itself (pg_shipping_carriers(), pg_shipping_carrier())
 * stays in ecommerce.php beside the link and name helpers that read it.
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
 * Where a parcel stands. Kept in code rather than an ENUM so a carrier that
 * reports more stages adds a value here, not an ALTER.
 *
 * @return string[]
 */
function pg_shipment_statuses()
{
    return array('created', 'in_transit', 'out_for_delivery', 'delivered', 'returned', 'exception');
}

/**
 * A status a carrier's service reported that pg_shipment_record() writes on
 * a parcel: any of pg_shipment_statuses() but delivered, which only
 * pg_shipment_delivered() records, since an arrival is announced.
 *
 * @param  mixed $status
 * @return string '' when it is none of them
 */
function pg_shipment_status_reported($status)
{
    return (is_string($status) && ($status !== 'delivered') && in_array($status, pg_shipment_statuses(), true)) ? $status : '';
}

/**
 * Who wrote a row: the order screen (and the Workspace, which saves through
 * it), the external API, a marketplace import, a carrier's own API, a CSV
 * upload, a ShipWorks shipment update.
 *
 * @return string[]
 */
function pg_shipment_sources()
{
    return array('panel', 'api', 'marketplace', 'carrier', 'csv', 'shipworks');
}

/**
 * A source as stored: one of pg_shipment_sources(), 'panel' for anything else.
 *
 * @param  mixed $source
 * @return string
 */
function pg_shipment_source($source)
{
    $source = is_string($source) ? strtolower(trim($source)) : '';

    return in_array($source, pg_shipment_sources(), true) ? $source : 'panel';
}

/**
 * A tracking number as stored: trimmed and cut to the column (VARCHAR(100)).
 *
 * @param  mixed $number
 * @return string '' when there is no number
 */
function pg_shipment_number_clean($number)
{
    if (!is_scalar($number)) {
        return '';
    }

    return trim(mb_substr(trim((string) $number), 0, 100));
}

/**
 * The form in which two tracking numbers of one address are one parcel: lower
 * case, without spaces and hyphens, the invisible and typographic ones
 * included. Carriers print a number in groups (UPS "1Z 999 AA1 ...", Royal
 * Mail "AB 123 456 785 GB") and send it unspaced in their files. Pure.
 *
 * @param  mixed $number
 * @return string '' when there is no number
 */
function pg_shipment_number_key($number)
{
    $number = is_scalar($number) ? (string) $number : '';
    $key = preg_replace('/[\s\p{Pd}\x{2212}\x{00A0}\x{00AD}\x{2007}\x{202F}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $number);

    return mb_strtolower(is_string($key) ? $key : $number);
}

/**
 * The row of an address that is a parcel under another spelling of its
 * number: asked only when no row has the number itself.
 *
 * @param  string $where  SQL naming the address's rows
 * @param  string $number
 * @return int its id, 0 for none
 */
function pg_shipment_respelled_id($where, $number)
{
    $key = pg_shipment_number_key($number);

    if ($key !== '') {
        foreach ((array) db_items("SELECT id, number FROM shipping_tracking_numbers WHERE " . $where . " ORDER BY id") as $row) {
            if (pg_shipment_number_key($row['number']) === $key) {
                return (int) $row['id'];
            }
        }
    }

    return 0;
}

/**
 * A carrier's own tracking page for a parcel, as stored, or '' to build the
 * address from the carrier's pattern.
 *
 * The value is printed as a link on the order screens, so only an absolute
 * http(s) address passes: anything else (a javascript: address, a relative
 * path, text with spaces in it) is dropped rather than repaired.
 *
 * @param  mixed $url
 * @return string
 */
function pg_shipment_tracking_url_clean($url)
{
    if (!is_string($url)) {
        return '';
    }

    $url = trim($url);

    if (($url === '') || (strlen($url) > 500) || (preg_match('/[\s\x00-\x1F\x7F]/', $url) === 1)) {
        return '';
    }

    if (preg_match('#^https?://[^/?\#]+#i', $url) !== 1) {
        return '';
    }

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return '';
    }

    return $url;
}

/**
 * A calendar day as Y-m-d, or '' for an empty, zero or impossible date.
 *
 * ship_tos keeps its dates in DATE columns, which read back as '0000-00-00'
 * when empty, and a form may post '' for the same thing.
 *
 * @param  mixed $value
 * @return string
 */
function pg_shipment_date($value)
{
    if (!is_string($value) || (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($value), $match) !== 1)) {
        return '';
    }

    if (!checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
        return '';
    }

    return $match[1] . '-' . $match[2] . '-' . $match[3];
}

/**
 * The ship_date an order.shipped event carries: the day, or null for none.
 * A date cleared on the order screen arrives as '' and an empty DATE column
 * reads back as '0000-00-00'; the event's field list promises null for both.
 *
 * @param  mixed $value
 * @return string|null
 */
function pg_shipment_event_ship_date($value)
{
    $day = pg_shipment_date($value);

    return ($day !== '') ? $day : null;
}

/**
 * The moment written for something that happened on a calendar day.
 *
 * Today is now. An earlier day is its noon: the row keeps a unix time, the
 * screens read it back as a day in the site's time zone, and noon stays on
 * the same day under any offset within twelve hours, where midnight would
 * slip to the day before. A day after $now is never written as the future.
 *
 * @param  string $day Y-m-d
 * @param  int    $now unix time
 * @return int
 */
function pg_shipment_day_time($day, $now)
{
    $now = (int) $now;
    $day = pg_shipment_date($day);

    if (($day === '') || ($day === date('Y-m-d', $now))) {
        return $now;
    }

    $noon = strtotime($day . ' 12:00:00');

    if ($noon === false) {
        return $now;
    }

    return min($noon, $now);
}

/**
 * Whether a save records a delivery: it enters a delivery date, or changes
 * the one there was, to a day that is not after today.
 *
 * ship_tos.delivery_date starts as checkout's estimate, so "there was no date
 * before" (the rule this replaces) almost never held and the delivery of most
 * web orders was never announced, while a date typed into an empty field was
 * announced even when it lay in the future and could only be an estimate.
 * A day beyond today is still an estimate; the same date sent back unchanged,
 * which the order screen does on every save, records nothing.
 *
 * @param  string $before the date stored before the save
 * @param  string $after  the date the save writes
 * @param  string $today  Y-m-d in the site's time zone
 * @return bool
 */
function pg_shipment_delivery_entered($before, $after, $today)
{
    $after = pg_shipment_date($after);
    $today = pg_shipment_date($today);

    if (($after === '') || ($today === '') || ($after > $today)) {
        return false;
    }

    return ($after !== pg_shipment_date($before));
}

/**
 * Whether a requested arrival date lies before today, so no shipping method
 * can still meet it. An empty, zero (At once) or impossible date has not
 * passed: whether it is valid is checked on its own.
 *
 * @param  string $date  Y-m-d
 * @param  string $today Y-m-d in the site's time zone
 * @return bool
 */
function pg_arrival_date_passed($date, $today)
{
    $date = pg_shipment_date($date);
    $today = pg_shipment_date($today);

    return ($date !== '') && ($today !== '') && ($date < $today);
}

/**
 * SQL condition for the arrival dates a visitor is offered: enabled, started
 * today or earlier, not past the end of their last day, and with a fixed
 * arrival day not before today (no shipping method can meet a passed day; a
 * custom arrival date and an As soon as possible one, 0000-00-00, have no
 * fixed day). CURRENT_DATE() is the site's date: init.php sets the database
 * time zone to the site's. Every checkout list and the check of a posted id
 * use it, so an id the list never showed (disabled, not yet started, ended,
 * its day passed) is refused.
 *
 * @param  string $end_of_day_time ECOMMERCE_END_OF_DAY_TIME (H:i or H:i:s)
 * @return string
 */
function pg_arrival_dates_offered_sql($end_of_day_time)
{
    $end_of_day_time = (string) $end_of_day_time;

    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $end_of_day_time) !== 1) {
        $end_of_day_time = '23:59:59';
    }

    return "(status = 'enabled') AND (start_date <= CURRENT_DATE()) AND (concat(end_date, ' " . $end_of_day_time . "') > NOW())"
        . " AND ((custom = 1) OR (arrival_date = '0000-00-00') OR (arrival_date >= CURRENT_DATE()))";
}

/**
 * Validates the check digit of a UPU S10 item number (two letters, eight
 * digits, a check digit, two letters: PTT's international parcels and
 * registered mail, "RR123456785TR").
 *
 * @param  string $number
 * @return bool
 */
function pg_shipment_s10_valid($number)
{
    $number = strtoupper(str_replace(' ', '', trim((string) $number)));

    if (preg_match('/^[A-Z]{2}(\d{8})(\d)[A-Z]{2}$/', $number, $match) !== 1) {
        return false;
    }

    $weights = array(8, 6, 4, 2, 3, 5, 9, 7);
    $sum = 0;

    for ($i = 0; $i < 8; $i++) {
        $sum += ((int) $match[1][$i]) * $weights[$i];
    }

    $check = 11 - ($sum % 11);

    if ($check === 10) {
        $check = 0;
    } elseif ($check === 11) {
        $check = 5;
    }

    return ($check === (int) $match[2]);
}

/**
 * The number shapes known for carriers that have no recognition pattern in
 * pg_shipping_carriers(): the Turkish couriers issue plain digits (which is
 * why they cannot be told apart by shape), and PTT also uses S10 numbers for
 * international parcels. A carrier in neither list is not checked.
 *
 * @return array carrier key => 'digits' | 'digits_or_s10'
 */
function pg_shipment_number_shapes()
{
    return array(
        'yurtici' => 'digits',
        'surat'   => 'digits',
        'aras'    => 'digits',
        'mng'     => 'digits',
        'ptt'     => 'digits_or_s10',
    );
}

/**
 * Whether a tracking number looks wrong for its carrier.
 *
 * A warning only: the row is written either way and still counts as shipped
 * (pg_order_parcels_left() reads the number, never this). What is checked:
 *
 *   every number   letters, digits, spaces and hyphens, 5 to 40 of them and
 *                  starting with a letter or digit - a pasted link, a note
 *                  ("Aras: 123") or a stray character fails;
 *   UPS, FedEx,    one of the carrier's own recognition patterns, as typed
 *   USPS           or in capitals without spaces;
 *   Turkish        8 to 20 digits and nothing else (PTT: or a valid S10
 *   couriers       number).
 *
 * @param  string $number
 * @param  string $carrier a key of pg_shipping_carriers(), or '' when unknown
 * @return bool true when the number does not look like the carrier's
 */
function pg_shipment_number_warning($number, $carrier)
{
    $number = trim((string) $number);

    if ($number === '') {
        return false;
    }

    if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 \-]{4,39}$/', $number) !== 1) {
        return true;
    }

    $carriers = pg_shipping_carriers();
    $carrier = pg_shipping_carrier_text($carrier);

    if (!isset($carriers[$carrier])) {
        return false;
    }

    $shapes = pg_shipment_number_shapes();

    if (isset($shapes[$carrier])) {

        if (preg_match('/^\d{8,20}$/', $number) === 1) {
            return false;
        }

        return !(($shapes[$carrier] === 'digits_or_s10') && pg_shipment_s10_valid($number));
    }

    if (empty($carriers[$carrier]['patterns'])) {
        return false;
    }

    // The patterns are written for capitals and mostly without spaces, while
    // an operator may type the number in lower case or copy it in the groups
    // the label prints ("9400 1118 ..."); like the S10 check, both forms are
    // the same number.
    $plain = strtoupper(str_replace(' ', '', $number));

    foreach ($carriers[$carrier]['patterns'] as $pattern) {
        if ((preg_match($pattern, $number) === 1) || (preg_match($pattern, $plain) === 1)) {
            return false;
        }
    }

    return true;
}

/**
 * Whether the 11.0.20 schema step has run: every column it adds to the
 * shipment row and the carrier column of shipping_methods. Until it has, the
 * functions below write the number alone, as before.
 *
 * @return bool
 */
function pg_shipment_rows_ready()
{
    static $ready = null;

    if ($ready !== null) {
        return $ready;
    }

    if (!function_exists('pg_schema_has')) {
        return false;
    }

    foreach (array('carrier', 'tracking_url', 'status', 'status_at', 'shipped_at', 'delivered_at', 'created_at', 'source', 'format_warning') as $column) {
        if (!pg_schema_has('shipping_tracking_numbers', $column)) {
            $ready = false;

            return $ready;
        }
    }

    $ready = pg_schema_has('shipping_methods', 'carrier');

    return $ready;
}

/**
 * Records one parcel of an address: the row is added, or the one already
 * there for the same number is updated in place - never deleted and written
 * again, so its id, its source and its dates survive every later save.
 *
 * The carrier kept on the row is one somebody named, in this order: the
 * caller ($opts['carrier'], a key or a carrier's name), the row itself from
 * an earlier write, the shipping method's carrier (shipping_methods.carrier),
 * then a carrier the method's code spells out. A caller that names nothing
 * leaves the row's own carrier alone, unless it says the carrier was chosen
 * ($opts['carrier_chosen']: the order screen's per-number select, where
 * "Automatic" is a choice that drops what the row had). The site's default carrier
 * and the number's shape are not written down: they stay guesses made at
 * read time, so correcting the default corrects every parcel that relied on
 * it. The format warning is worked out against the carrier the customer is
 * shown, guessed or named.
 *
 * A new row is 'created', shipped now (or at $opts['shipped_at']). An old row
 * whose shipped_at is still 0 (older than the schema, with a ship date that
 * was in the future then) takes the address's ship date once that day has
 * come; its status, source and dates are otherwise left alone. The number is
 * found again by the column's collation (1Z… and 1z… are one parcel, as the
 * unique key says), else by the number without its spaces and hyphens
 * (pg_shipment_number_key()), and stored as written now, so a corrected spelling is
 * kept and the format warning is the stored number's. A marketplace poll
 * leaves the spelling alone: it hands the same number back on every poll and
 * would undo a correction made on the order screen.
 *
 * A carrier's service that follows a parcel (the shipment tracking job)
 * passes where it stands now ($opts['status'], pg_shipment_status_reported(),
 * at $opts['status_at']). It is written on a row that is there, only when it
 * changes, so status_at is when it last changed, and never over an arrival:
 * delivered is recorded by pg_shipment_delivered() alone, which announces it.
 * With $opts['existing_only'] no row is added, so a parcel removed from its
 * address since the caller read it stays removed.
 *
 * $ship_to_id 0 is an order imported with no address at all: the parcel
 * hangs off the order, as the import always wrote it.
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $number
 * @param array  $opts carrier, carrier_chosen (bool), tracking_url (the
 *                     carrier's own page), source (pg_shipment_sources()),
 *                     shipped_at (unix time), status (a carrier's, see
 *                     above), status_at (unix time; 0 is now),
 *                     existing_only (bool)
 * @return array ok, id, created (the row did not exist), number (as stored),
 *               carrier (as stored), format_warning
 */
function pg_shipment_record($order_id, $ship_to_id, $number, $opts = array())
{
    $opts = (array) $opts + array(
        'carrier'        => '',
        'carrier_chosen' => false,
        'tracking_url'   => '',
        'source'         => 'panel',
        'shipped_at'     => 0,
        'status'         => '',
        'status_at'      => 0,
        'existing_only'  => false,
    );

    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;
    $number = pg_shipment_number_clean($number);

    $out = array(
        'ok'             => false,
        'id'             => 0,
        'created'        => false,
        'number'         => $number,
        'carrier'        => '',
        'format_warning' => false,
    );

    if (($order_id <= 0) || ($ship_to_id < 0) || ($number === '')) {
        return $out;
    }

    if ($ship_to_id > 0) {
        $owner = (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . $ship_to_id . "'");
    } else {
        $owner = (int) db_value("SELECT id FROM orders WHERE id = '" . $order_id . "'");
    }

    if ($owner !== $order_id) {
        return $out;
    }

    // Recipient 0 is shared by every order without an address, so the order
    // is part of what makes the number the same parcel there.
    $address_rows = "(ship_to_id = '" . $ship_to_id . "')"
        . (($ship_to_id === 0) ? " AND (order_id = '" . $order_id . "')" : '');
    $same_parcel = $address_rows . " AND (number = '" . e($number) . "')";

    // No row has the number as it is written: one that has it with other
    // spaces or hyphens is the parcel.
    if (!db_value("SELECT id FROM shipping_tracking_numbers WHERE " . $same_parcel . " LIMIT 1")) {
        $respelled_id = pg_shipment_respelled_id($address_rows, $number);

        if ($respelled_id > 0) {
            $same_parcel = "id = '" . $respelled_id . "'";
        }
    }

    $respell = (pg_shipment_source($opts['source']) !== 'marketplace');

    if (!pg_shipment_rows_ready()) {

        $found = db_item("SELECT id, number FROM shipping_tracking_numbers WHERE " . $same_parcel . " LIMIT 1");
        $id = $found ? (int) $found['id'] : 0;

        if (($id > 0) && ((string) $found['number'] !== $number)) {
            if ($respell) {
                db("UPDATE shipping_tracking_numbers SET number = '" . e($number) . "' WHERE id = '" . $id . "'");
            } else {
                $out['number'] = (string) $found['number'];
            }
        }

        if ($id <= 0) {
            if (!empty($opts['existing_only'])) {
                return $out;
            }

            db("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number)
                VALUES ('" . $order_id . "', '" . $ship_to_id . "', '" . e($number) . "')");

            $id = (int) mysqli_insert_id(db::$con);
            $out['created'] = true;
        }

        $out['ok'] = true;
        $out['id'] = $id;

        return $out;
    }

    $ship_to = array('ship_date' => '', 'shipping_method_code' => '', 'method_carrier' => '');

    if ($ship_to_id > 0) {
        $ship_to = (array) db_item(
            "SELECT
                ship_tos.ship_date,
                ship_tos.shipping_method_code,
                shipping_methods.carrier AS method_carrier
            FROM ship_tos
            LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
            WHERE ship_tos.id = '" . $ship_to_id . "'") + $ship_to;
    }

    $existing = db_item(
        "SELECT id, number, carrier, tracking_url, shipped_at
        FROM shipping_tracking_numbers
        WHERE " . $same_parcel . "
        LIMIT 1");

    if (!$existing && !empty($opts['existing_only'])) {
        return $out;
    }

    // A carrier someone chose (the order screen's select, the API's carrier)
    // is kept as typed when the store does not know it; a carrier another
    // writer passes along (a marketplace's or a label service's text) only
    // when it is known, so those rows keep the recognised one.
    $carrier = empty($opts['carrier_chosen'])
        ? pg_shipping_method_carrier($opts['carrier'])
        : pg_shipment_carrier_value($opts['carrier']);

    if (($carrier === '') && empty($opts['carrier_chosen']) && $existing && (trim((string) $existing['carrier']) !== '')) {
        $carrier = (string) $existing['carrier'];
    }

    if (($carrier === '') && pg_shipping_carrier_exists($ship_to['method_carrier'])) {
        $carrier = trim((string) $ship_to['method_carrier']);
    }

    if ($carrier === '') {
        $carrier = pg_shipping_method_carrier($ship_to['shipping_method_code']);
    }

    $tracking_url = pg_shipment_tracking_url_clean($opts['tracking_url']);

    if (($tracking_url === '') && $existing) {
        $tracking_url = (string) $existing['tracking_url'];
    }

    // The spelling the row keeps, which the carrier guess and the warning read.
    if ($existing && !$respell) {
        $out['number'] = (string) $existing['number'];
    }

    $shown = ($carrier !== '')
        ? $carrier
        : pg_shipping_carrier($out['number'], (string) $ship_to['shipping_method_code'], pg_shipping_default_carrier());

    $warning = pg_shipment_number_warning($out['number'], $shown) ? 1 : 0;

    $now = time();

    $out['carrier'] = $carrier;
    $out['format_warning'] = ($warning === 1);

    if ($existing) {

        $set = "number = '" . e($out['number']) . "',
            carrier = '" . e($carrier) . "',
            tracking_url = '" . e($tracking_url) . "',
            format_warning = '" . $warning . "'";

        if ((int) $existing['shipped_at'] === 0) {

            $ship_date = pg_shipment_date((string) $ship_to['ship_date']);

            if (($ship_date !== '') && ($ship_date <= date('Y-m-d', $now))) {
                $set .= ", shipped_at = '" . pg_shipment_day_time($ship_date, $now) . "'";
            }

        }

        db("UPDATE shipping_tracking_numbers SET " . $set . " WHERE id = '" . (int) $existing['id'] . "'");
        $changed = (mysqli_affected_rows(db::$con) > 0);

        // A status of its own statement, so its guard holds against a
        // delivery pg_shipment_delivered() recorded since the row was read.
        $status = pg_shipment_status_reported($opts['status']);

        if ($status !== '') {
            $status_at = ((int) $opts['status_at'] > 0) ? min((int) $opts['status_at'], $now) : $now;

            db("UPDATE shipping_tracking_numbers
                SET " . pg_shipment_status_set_sql($status, $status_at) . "
                WHERE (id = '" . (int) $existing['id'] . "') AND (delivered_at = 0) AND (status != '" . e($status) . "')");
            $changed = (mysqli_affected_rows(db::$con) > 0) || $changed;
        }

        // The same answer again, as a tracking job brings it, is no change.
        if ($changed) {
            pg_shipment_order_touch($order_id);
        }

        $out['ok'] = true;
        $out['id'] = (int) $existing['id'];

        return $out;
    }

    $shipped_at = ((int) $opts['shipped_at'] > 0) ? min((int) $opts['shipped_at'], $now) : $now;

    $values = "'" . $order_id . "', '" . $ship_to_id . "', '" . e($number) . "', '" . e($carrier) . "',
        '" . e($tracking_url) . "', 'created', '" . $now . "', '" . $shipped_at . "', '" . $now . "',
        '" . e(pg_shipment_source($opts['source'])) . "', '" . $warning . "'";

    $columns = "order_id, ship_to_id, number, carrier, tracking_url, status, status_at, shipped_at, created_at, source, format_warning";

    // Two writers can reach here for the same parcel at once (the order
    // screen and a marketplace poll). The unique key (ship_to_id, number)
    // settles it: the second insert becomes a no-op that hands back the
    // first one's id. Recipient 0 is not unique per order, so there a
    // collision is skipped instead of touching another order's row.
    if ($ship_to_id > 0) {
        db("INSERT INTO shipping_tracking_numbers (" . $columns . ") VALUES (" . $values . ")
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
    } else {
        db("INSERT IGNORE INTO shipping_tracking_numbers (" . $columns . ") VALUES (" . $values . ")");
    }

    $out['created'] = (mysqli_affected_rows(db::$con) === 1);
    $out['id'] = (int) mysqli_insert_id(db::$con);
    $out['ok'] = ($out['id'] > 0);

    if ($out['created']) {
        pg_shipment_order_touch($order_id);
    }

    return $out;
}

/**
 * Moves the last change of an order whose parcels changed: the order's answer
 * in the API shows them, so GET /orders?modified_since= lists it again, and
 * the ShipWorks feed reads by the same stamp.
 *
 * @param  int $order_id
 * @return void
 */
function pg_shipment_order_touch($order_id)
{
    if ((int) $order_id > 0) {
        db("UPDATE orders SET " . pg_order_touch_sql() . " WHERE id = '" . (int) $order_id . "'");
    }
}

/**
 * The columns a carrier's report writes on a parcel. A label bought here
 * records its parcel at the purchase, while the box is still in the shop: the
 * first report that it moved says when it left, so shipped_at takes that time.
 * A time somebody stated, or an earlier report wrote, is no longer the moment
 * the row was made and stays. shipped_at is set first: MySQL assigns from left
 * to right, so it reads the status the parcel had. Pure.
 *
 * @param  string $status    pg_shipment_status_reported()
 * @param  int    $status_at unix time
 * @return string the assignments of an UPDATE of shipping_tracking_numbers
 */
function pg_shipment_status_set_sql($status, $status_at)
{
    $status_at = (int) $status_at;
    $left = '';

    // A return reported first says nothing of the day it left.
    if (!in_array($status, array('created', 'returned'), true)) {
        $left = "shipped_at = IF((source = 'carrier') AND (status IN ('', 'created')) AND (shipped_at = created_at),
                    GREATEST(created_at, '" . $status_at . "'), shipped_at), ";
    }

    return $left . "status = '" . e($status) . "', status_at = '" . $status_at . "'";
}

/**
 * Records that parcels a bought label put on an address were reported as
 * sent: from now on they read as numbers the reporter typed at this moment
 * (pg_order_ship_mark_told()), so the same report made again is no news. The
 * moment the parcel left is this one, unless the carrier has moved it: its
 * own time stays then. A number that is no unreported label is left alone.
 *
 * @param  int      $ship_to_id
 * @param  string[] $numbers as the address has them
 * @param  string   $source  pg_shipment_sources()
 * @return void
 */
function pg_shipment_label_reported($ship_to_id, $numbers, $source)
{
    if (!$numbers || !pg_shipment_rows_ready()) {
        return;
    }

    $named = array_fill_keys($numbers, true);
    $now = time();

    foreach (pg_shipment_rows($ship_to_id) as $parcel) {
        if (((string) $parcel['source'] === 'carrier') && isset($named[$parcel['number']])) {
            db("UPDATE shipping_tracking_numbers
                SET source = '" . e(pg_shipment_source($source)) . "', created_at = '" . $now . "',
                    shipped_at = IF((status IN ('', 'created')) OR (shipped_at = 0), '" . $now . "', shipped_at)
                WHERE id = '" . (int) $parcel['id'] . "'");
        }
    }
}

/**
 * Removes the parcels of an address that are not in a list: how the order
 * screen and the external API replace what an address has. The rows that are
 * in the list are not touched here (pg_shipment_record() updates them).
 *
 * Numbers compare the way the table's unique key does (its collation), so
 * "ABC123" in the list keeps a row stored as "abc123", and by
 * pg_shipment_number_key(), so "1Z 999" keeps one stored as "1Z999".
 *
 * @param  int      $ship_to_id
 * @param  string[] $numbers the numbers to keep
 * @param  string[]|null $shown the numbers the caller's screen had shown:
 *                          only these may be removed, so a parcel recorded
 *                          since stays; null for every number
 * @return int rows removed
 */
function pg_shipment_prune($ship_to_id, $numbers, $shown = null)
{
    $ship_to_id = (int) $ship_to_id;

    if ($ship_to_id <= 0) {
        return 0;
    }

    $clean = function ($list) {
        return array_values(array_filter(array_map('pg_shipment_number_clean', (array) $list), 'strlen'));
    };
    $listed = function ($list) {
        return $list ? "(number IN ('" . implode("', '", array_map('e', $list)) . "'))" : '0';
    };

    $numbers = $clean($numbers);
    $shown = ($shown === null) ? null : $clean($shown);

    if ($shown === array()) {
        return 0;
    }

    $rows = db_items(
        "SELECT id, number, " . $listed($numbers) . " AS kept, " . $listed((array) $shown) . " AS shown
        FROM shipping_tracking_numbers
        WHERE ship_to_id = '" . $ship_to_id . "'");

    $ids = pg_shipment_prune_ids((array) $rows, $numbers, $shown);

    if (!$ids) {
        return 0;
    }

    db("DELETE FROM shipping_tracking_numbers WHERE (ship_to_id = '" . $ship_to_id . "') AND (id IN (" . implode(', ', $ids) . "))");
    $removed = max(0, (int) mysqli_affected_rows(db::$con));

    if ($removed > 0) {
        pg_shipment_order_touch(db_value("SELECT order_id FROM ship_tos WHERE id = '" . $ship_to_id . "'"));
    }

    return $removed;
}

/**
 * The rows pg_shipment_prune() removes. A row whose number is listed in
 * another spelling is the listed parcel and stays, unless the listed spelling
 * has a row of its own: then it is a second record of the parcel, and the
 * list left it out. Pure.
 *
 * @param  array         $rows    id, number, kept and shown (the number is in
 *                                the list, by the column's collation)
 * @param  string[]      $numbers the numbers to keep
 * @param  string[]|null $shown   as pg_shipment_prune() takes it
 * @return int[]
 */
function pg_shipment_prune_ids($rows, $numbers, $shown)
{
    $keep = array_fill_keys(array_map('pg_shipment_number_key', (array) $numbers), true);
    $removable = array_fill_keys(array_map('pg_shipment_number_key', (array) $shown), true);

    foreach ($rows as $row) {
        $key = pg_shipment_number_key($row['number']);

        if (!empty($row['kept'])) {
            unset($keep[$key]);
        }

        if (!empty($row['shown'])) {
            unset($removable[$key]);
        }
    }

    $ids = array();

    foreach ($rows as $row) {
        $key = pg_shipment_number_key($row['number']);

        if (!empty($row['kept']) || isset($keep[$key])) {
            continue;
        }

        if (($shown === null) || !empty($row['shown']) || isset($removable[$key])) {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * An address's goods arrived: its parcels are marked delivered, and once
 * nothing of the address is waited for any more order.delivered is announced
 * and the order_delivered automatic e-mail starts.
 *
 * Once per address: ship_tos.delivered_told_at keeps the time its last goods
 * arrived, and the write that sets it announces (pg_delivery_told_settle()).
 * So the order screen saved again, a marketplace that re-sends a delivered
 * package on every poll and two of those at the same moment all end in one
 * event. A first part announces nothing, a parcel sent after the address was
 * announced is stamped in silence, and a parcel's first arrival time is never
 * moved.
 *
 * On an address not announced, a parcel sent long after the goods
 * (pg_shipment_later_ids(): a repaired piece going back) arrives alone: the
 * goods' own parcels keep that nobody recorded their arrival, and nothing is
 * announced, since the order was delivered in its day.
 *
 * An address with no parcel number (sent without tracking) has no row to say
 * that something arrived; there the caller does ($opts['first']: the
 * delivery date it has just written was not there before).
 *
 * @param int   $ship_to_id
 * @param int   $time unix time the goods arrived; 0 is now
 * @param array $opts notify (default true: start the customer e-mail; false
 *                    for an import whose buyer the marketplace tells), first,
 *                    parcel (the row a carrier's answer is about: it alone
 *                    arrived, the address's other parcels are still on their
 *                    way; 0 is all of them, as a date staff enter says)
 * @return bool true when this call announced the delivery
 */
function pg_shipment_delivered($ship_to_id, $time, $opts = array())
{
    $opts = (array) $opts + array(
        'notify' => true,
        'first'  => false,
        'parcel' => 0,
    );

    $ship_to_id = (int) $ship_to_id;
    $now = time();
    $time = ((int) $time > 0) ? min((int) $time, $now) : $now;

    if ($ship_to_id <= 0) {
        return false;
    }

    $order_id = (int) db_value(
        "SELECT ship_tos.order_id
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE ship_tos.id = '" . $ship_to_id . "'");

    if ($order_id <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

    $kept = pg_delivery_told_ready();
    $announce = !empty($opts['first']);
    $changed = false;
    $parcels = pg_delivery_told_parcels($ship_to_id);

    if ($parcels) {
        $later = (pg_delivery_told($ship_to_id) > 0) ? array() : pg_shipment_later_ids($parcels);

        db("UPDATE shipping_tracking_numbers
            SET
                status = 'delivered',
                status_at = '" . $now . "',
                delivered_at = '" . $time . "'
            WHERE
                (ship_to_id = '" . $ship_to_id . "')
                AND (TRIM(number) != '')
                AND (delivered_at = 0)"
                . (((int) $opts['parcel'] > 0)
                    ? " AND (id = '" . (int) $opts['parcel'] . "')"
                    : ($later ? " AND (id IN (" . implode(',', $later) . "))" : '')));

        $changed = (mysqli_affected_rows(db::$con) > 0);

        // Before the upgrade adds the column the rows are the record: the
        // call that stamps the first arrival announces.
        $announce = !$later && ($kept ? ($announce || $changed) : ($changed && (pg_delivery_told_time($parcels) === 0)));
    }

    if ($changed || $announce) {
        pg_shipment_order_touch($order_id);
    }

    if (!$announce) {
        return false;
    }

    // A carrier speaks for its parcel, whose row holds the time; a date typed
    // for the address speaks for goods without a number too.
    if ($kept) {
        return pg_delivery_told_settle($order_id, $ship_to_id, (((int) $opts['parcel'] > 0) && empty($opts['first'])) ? 0 : $time, !empty($opts['notify']));
    }

    pg_shipment_delivered_announce($ship_to_id, $time, !empty($opts['notify']));

    return true;
}

/**
 * Tells of an address's delivery: the order.delivered event, and with
 * $notify the customer's e-mail, text message, WhatsApp message and
 * notification. Called once per address, by the write that recorded it.
 *
 * @param int  $ship_to_id
 * @param int  $time   unix time the last goods arrived
 * @param bool $notify
 * @return void
 */
function pg_shipment_delivered_announce($ship_to_id, $time, $notify)
{
    $ship_to_id = (int) $ship_to_id;
    $recipient = db_item(
        "SELECT
            ship_tos.id,
            ship_tos.order_id,
            orders.order_number,
            orders.contact_id,
            orders.billing_email_address
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE ship_tos.id = '" . $ship_to_id . "'");

    if (!$recipient) {
        return;
    }

    // The day the goods arrived. The address's delivery_date is not read:
    // the tracking job and a marketplace poll leave checkout's estimate
    // there, and the order screen's save passes the day it entered as $time.
    $day = date('Y-m-d', $time);

    pg_announce('order.delivered', array(
        'id'            => (int) $recipient['order_id'],
        'order_number'  => $recipient['order_number'],
        'ship_to_id'    => $ship_to_id,
        'delivery_date' => $day,
        'parcels'       => pg_shipment_api_parcels($ship_to_id),
    ) + pg_shipment_event_values(pg_shipment_mail_fields(array($ship_to_id))), array('kept' => !$notify ? array('untold' => 1) : array()));

    if ($notify) {

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_links.php');

        create_auto_email_campaigns(array(
            'action'        => 'order_delivered',
            'order_id'      => (int) $recipient['order_id'],
            'ending'        => pg_withdrawal_shipping_mail_ending((int) $recipient['order_id']),
            'contact_id'    => $recipient['contact_id'],
            'record'        => array('orders', (int) $recipient['order_id']),
            'email_address' => $recipient['billing_email_address'],
            'fields'        => function () use ($recipient, $ship_to_id) {
                return array_merge(
                    array(array('name' => 'order_number', 'data' => $recipient['order_number'])),
                    pg_shipment_mail_fields(array($ship_to_id)));
            },
            'data'          => array('order' => array(
                'id'                    => (int) $recipient['order_id'],
                'order_number'          => $recipient['order_number'],
                'contact_id'            => $recipient['contact_id'],
                'billing_email_address' => $recipient['billing_email_address'],
                'recipients'            => array(array(
                    'id'            => $ship_to_id,
                    'delivery_date' => $day,
                )),
            )),
        ));

        pg_sms_order_delivered((int) $recipient['order_id'], $ship_to_id);
        pg_whatsapp_order_delivered((int) $recipient['order_id'], $ship_to_id);
        pg_site_push_order_moment((int) $recipient['order_id'], $ship_to_id, 'delivered');

    }
}

/**
 * The parcels of an address as the order screen lists them, oldest first.
 *
 * Before the 11.0.20 step the row is only a number; the other keys are filled
 * with what a new row would hold, so a reader needs no second code path.
 *
 * @param  int $ship_to_id
 * @return array list of id, number, carrier, tracking_url, status, status_at,
 *               shipped_at, delivered_at, source, format_warning
 */
function pg_shipment_rows($ship_to_id)
{
    $ship_to_id = (int) $ship_to_id;

    if ($ship_to_id <= 0) {
        return array();
    }

    $columns = pg_shipment_rows_ready()
        ? 'id, number, carrier, tracking_url, status, status_at, shipped_at, delivered_at, source, format_warning'
        : 'id, number';

    $rows = array();

    foreach (db_items("SELECT " . $columns . " FROM shipping_tracking_numbers WHERE ship_to_id = '" . $ship_to_id . "' ORDER BY id ASC") as $row) {
        $rows[] = $row + array(
            'carrier'        => '',
            'tracking_url'   => '',
            'status'         => 'created',
            'status_at'      => 0,
            'shipped_at'     => 0,
            'delivered_at'   => 0,
            'source'         => 'panel',
            'format_warning' => 0,
        );
    }

    return $rows;
}

/**
 * pg_shipment_rows() for a buyer or an app: a parcel that has not left the
 * shop (pg_shipment_left_shop()) says no ship time, since its shipped_at is
 * the moment its label was bought. On an address with units marked as shipped
 * the time stays: somebody said that the goods went.
 *
 * @param  int   $ship_to_id
 * @return array as pg_shipment_rows()
 */
function pg_shipment_rows_told($ship_to_id)
{
    $rows = pg_shipment_rows($ship_to_id);

    if (!in_array('carrier', array_column($rows, 'source'), true)) {
        return $rows;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $waiting = array_filter($rows, function ($row) { return !pg_shipment_left_shop($row); });

    if (!$waiting || ((int) db_value("SELECT COALESCE(SUM(shipped_quantity), 0) FROM order_items WHERE ship_to_id = '" . (int) $ship_to_id . "'") > 0)) {
        return $rows;
    }

    foreach (array_keys($waiting) as $key) {
        $rows[$key]['shipped_at'] = 0;
    }

    return $rows;
}

/**
 * What an address's shipping method says about its carrier, as
 * pg_shipment_view() reads it: the carrier chosen on the method when the store
 * knows it, else the method's code, which may spell one. Pure.
 *
 * @param  string|null $carrier shipping_methods.carrier, null when the method
 *                              was deleted since
 * @param  string|null $code    ship_tos.shipping_method_code
 * @return string a carrier key or the method's code
 */
function pg_shipment_method($carrier, $code)
{
    $carrier = trim((string) $carrier);

    return pg_shipping_carrier_exists($carrier) ? $carrier : trim((string) $code);
}

/**
 * The methods of the given addresses for pg_shipment_view(), read with one
 * query for all of them. Every place that shows a parcel's carrier or link
 * reads the method here, so all name the same carrier. The marketplace link
 * (mp_sync_shipment_link()) is the exception and reads the code alone.
 *
 * @param  int[] $ship_to_ids
 * @return array ship_to id => pg_shipment_method(), in the order asked; ''
 *               for an address without a method or one that is gone. 0 (the
 *               goods that are not shipped) has no entry.
 */
function pg_shipment_methods($ship_to_ids)
{
    $methods = array();

    foreach ((array) $ship_to_ids as $ship_to_id) {
        if ((int) $ship_to_id > 0) {
            $methods[(int) $ship_to_id] = '';
        }
    }

    if (!$methods) {
        return $methods;
    }

    // The method's carrier came with the parcel columns; before them only the
    // code is there. By the method's id: two methods may share a code.
    $sql = pg_shipment_rows_ready()
        ? "SELECT ship_tos.id, ship_tos.shipping_method_code, shipping_methods.carrier AS method_carrier
            FROM ship_tos
            LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id"
        : "SELECT ship_tos.id, ship_tos.shipping_method_code, '' AS method_carrier
            FROM ship_tos";

    foreach ((array) db_items($sql . " WHERE ship_tos.id IN (" . implode(', ', array_keys($methods)) . ")") as $row) {
        $methods[(int) $row['id']] = pg_shipment_method($row['method_carrier'], $row['shipping_method_code']);
    }

    return $methods;
}

/**
 * What a parcel row looks like to the people reading it: the carrier and the
 * link the row names, or else the ones worked out from the shipping method,
 * the site's default and the number's shape, the way every screen has always
 * worked them out.
 *
 * A row may hold a carrier the store does not know, kept as it was typed
 * (pg_shipment_carrier_value()): it is named, with no key and no link but the
 * row's own, and nothing is guessed in its place, since the guess would name
 * a carrier that never had the parcel.
 *
 * @param  array  $row     a row of pg_shipment_rows()
 * @param  string $method  the address's method (pg_shipment_methods())
 * @param  string $default the site's default carrier (pg_shipping_default_carrier())
 * @return array number, carrier (key or ''), named (the row holds the carrier),
 *               carrier_name, url, status, warning (bool)
 */
function pg_shipment_view($row, $method, $default)
{
    $row = (array) $row;
    $number = isset($row['number']) ? trim((string) $row['number']) : '';
    $carriers = pg_shipping_carriers();

    $typed = isset($row['carrier']) ? trim((string) $row['carrier']) : '';
    $carrier = pg_shipping_carrier_text($typed);
    $named = isset($carriers[$carrier]);
    $name = $named ? $carriers[$carrier]['name'] : '';

    if (!$named && ($typed !== '')) {
        $carrier = '';
        $named = true;
        $name = $typed;
    } elseif (!$named) {
        $carrier = pg_shipping_carrier($number, (string) $method, (string) $default);
        $name = ($carrier !== '') ? $carriers[$carrier]['name'] : '';
    }

    $url = isset($row['tracking_url']) ? pg_shipment_tracking_url_clean($row['tracking_url']) : '';

    if (($url === '') && ($carrier !== '') && ($number !== '')) {
        $url = str_replace('{code}', rawurlencode($number), $carriers[$carrier]['url']);
    }

    $status = (isset($row['status']) && in_array($row['status'], pg_shipment_statuses(), true)) ? $row['status'] : 'created';

    return array(
        'number'       => $number,
        'carrier'      => $carrier,
        'named'        => $named,
        'carrier_name' => $name,
        'url'          => $url,
        'status'       => $status,
        'warning'      => !empty($row['format_warning']),
    );
}

/**
 * The carrier a list or a report counts a parcel under: the one
 * pg_shipment_view() names for it, as its key, or the name as typed when the
 * store does not know it.
 *
 * What a method spells is kept for the request, so a walk over many parcels
 * reads each method once.
 *
 * @param  array  $row     number, carrier, and the address's method_carrier
 *                         (shipping_methods.carrier, by the method's id) and
 *                         shipping_method_code
 * @param  string $default the site's default carrier (pg_shipping_default_carrier())
 * @return string '' when nothing names one
 */
function pg_shipment_carrier_shown($row, $default)
{
    static $spelled = array();

    $typed = isset($row['carrier']) ? trim((string) $row['carrier']) : '';

    if ($typed !== '') {
        $key = pg_shipping_carrier_text($typed);

        return pg_shipping_carrier_exists($key) ? $key : $typed;
    }

    $number = isset($row['number']) ? trim((string) $row['number']) : '';

    if ($number === '') {
        return '';
    }

    $method = pg_shipment_method($row['method_carrier'] ?? '', $row['shipping_method_code'] ?? '');

    if (!isset($spelled[$method])) {
        $spelled[$method] = pg_shipping_method_carrier($method);
    }

    return ($spelled[$method] !== '') ? $spelled[$method] : pg_shipping_carrier($number, '', $default);
}

/**
 * Parcel rows with the carrier pg_shipment_carrier_shown() reads in place of
 * the row's own.
 *
 * @param  array $rows
 * @return array the rows under their own keys
 */
function pg_shipment_carriers_shown($rows)
{
    $default = pg_shipping_default_carrier();

    foreach ((array) $rows as $key => $row) {
        $rows[$key]['carrier'] = pg_shipment_carrier_shown($row, $default);
    }

    return (array) $rows;
}

/**
 * pg_shipment_carrier_shown() as an SQL expression, so a list can filter and
 * page by the carrier its rows print. The query holds
 * shipping_tracking_numbers and ship_tos under their own names.
 *
 * The methods and the codes are read by the PHP rule and written into the
 * expression as ids and codes; only the shape of a number is read in SQL
 * (pg_shipping_carrier_sql_pattern()), and only on a site without a default
 * carrier.
 *
 * @param  string $from the FROM part of the parcels asked about, with both
 *                      tables: the codes their addresses kept are read there
 * @return string
 */
function pg_shipment_carrier_sql($from)
{
    $row = "TRIM(shipping_tracking_numbers.carrier)";
    $methods = array();
    $codes = array();

    foreach ((array) db_items("SELECT id, carrier FROM shipping_methods WHERE carrier <> '' ORDER BY id") as $method) {
        $carrier = trim((string) $method['carrier']);

        if (pg_shipping_carrier_exists($carrier)) {
            $methods[$carrier][] = (int) $method['id'];
        }
    }

    foreach ((array) db_values("SELECT DISTINCT ship_tos.shipping_method_code " . $from . "
        WHERE (shipping_tracking_numbers.carrier = '') AND (ship_tos.shipping_method_code <> '')") as $code) {
        $carrier = pg_shipping_method_carrier($code);

        if ($carrier !== '') {
            // In hexadecimal: db_q() reads a question mark as a placeholder
            // also inside quotes.
            $codes[$carrier][] = '_utf8mb4 0x' . bin2hex((string) $code);
        }
    }

    return pg_shipment_carrier_sql_case($row, $methods, $codes, pg_shipping_default_carrier());
}

/**
 * The expression of pg_shipment_carrier_sql() from what was read. Pure.
 *
 * @param  string $row     the row's own carrier as SQL
 * @param  array  $methods carrier key => shipping method ids
 * @param  array  $codes   carrier key => method codes that spell it, as SQL literals
 * @param  string $default the site's default carrier, or ''
 * @return string
 */
function pg_shipment_carrier_sql_case($row, $methods, $codes, $default)
{
    $number = "TRIM(shipping_tracking_numbers.number)";
    $sql = "(CASE";

    // A known carrier written another way ("DHL") is its key.
    foreach (array_keys(pg_shipping_carriers()) as $carrier) {
        $sql .= " WHEN " . $row . " = '" . $carrier . "' THEN '" . $carrier . "'";
    }

    $sql .= "
        WHEN COALESCE(" . $row . ", '') <> '' THEN " . $row . "
        WHEN COALESCE(" . $number . ", '') = '' THEN ''";

    foreach ($methods as $carrier => $ids) {
        $sql .= "
        WHEN ship_tos.shipping_method_id IN (" . implode(', ', array_map('intval', $ids)) . ") THEN '" . $carrier . "'";
    }

    foreach ($codes as $carrier => $literals) {
        $sql .= "
        WHEN ship_tos.shipping_method_code IN (" . implode(', ', $literals) . ") THEN '" . $carrier . "'";
    }

    if ($default !== '') {
        return $sql . " ELSE '" . $default . "' END)";
    }

    // The number as it was typed against every carrier, then in capitals
    // without spaces, as pg_shipping_carrier() reads it.
    foreach (array($number, "UPPER(REPLACE(" . $number . ", ' ', ''))") as $form) {
        foreach (pg_shipping_carriers() as $carrier => $entry) {
            $shapes = array();

            foreach ($entry['patterns'] as $pattern) {
                $shapes[] = "CONVERT(" . $form . " USING utf8mb4) COLLATE utf8mb4_bin REGEXP '" . pg_shipping_carrier_sql_pattern($pattern) . "'";
            }

            if ($shapes) {
                $sql .= "
        WHEN " . implode(' OR ', $shapes) . " THEN '" . $carrier . "'";
            }
        }
    }

    return $sql . " ELSE '' END)";
}

/**
 * A carrier's number pattern (pg_shipping_carriers()) in the part of the
 * regular expression language every MySQL and MariaDB reads: digits and word
 * edges as classes, no backslash, and no question mark, which db_q() reads as
 * a placeholder. Pure.
 *
 * @param  string $pattern with its slashes
 * @return string
 */
function pg_shipping_carrier_sql_pattern($pattern)
{
    $pattern = str_replace('[\dT]', '[0-9T]', trim($pattern, '/'));
    $pattern = str_replace(array('\d', '\D', '?'), array('[0-9]', '[^0-9]', '{0,1}'), $pattern);
    $pattern = preg_replace('/(^|\()\\\\b/', '$1(^|[^0-9A-Za-z_])', $pattern);

    return str_replace('\b', '([^0-9A-Za-z_]|$)', $pattern);
}

/**
 * One parcel as the external API's shipments and the order.shipped and
 * order.delivered webhooks give it: the carrier and the link the order screen
 * shows (pg_shipment_view()), the status and the two dates as UTC times. What
 * is not known is null, not an empty string.
 *
 * @param  array  $row     a row of pg_shipment_rows()
 * @param  string $method  the address's method (pg_shipment_methods())
 * @param  string $default the site's default carrier (pg_shipping_default_carrier())
 * @return array number, carrier (key), carrier_name, tracking_url, status,
 *               shipped_at, delivered_at
 */
function pg_shipment_api_parcel($row, $method, $default)
{
    $row = (array) $row;
    $view = pg_shipment_view($row, $method, $default);

    $time = function ($key) use ($row) {
        $unix = isset($row[$key]) ? (int) $row[$key] : 0;

        return ($unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', $unix) : null;
    };

    return array(
        'number'       => $view['number'],
        'carrier'      => ($view['carrier'] !== '') ? $view['carrier'] : null,
        'carrier_name' => ($view['carrier_name'] !== '') ? $view['carrier_name'] : null,
        'tracking_url' => ($view['url'] !== '') ? $view['url'] : null,
        'status'       => $view['status'],
        'shipped_at'   => $time('shipped_at'),
        'delivered_at' => $time('delivered_at'),
    );
}

/**
 * The numbered parcels of an address, each as pg_shipment_api_parcel() gives
 * it, oldest first.
 *
 * @param  int         $ship_to_id
 * @param  string|null $method the address's method (pg_shipment_methods())
 *                             when the caller has it; null reads it
 * @param  string|null $number only the parcel with this number
 * @return array
 */
function pg_shipment_api_parcels($ship_to_id, $method = null, $number = null)
{
    $ship_to_id = (int) $ship_to_id;

    if ($ship_to_id <= 0) {
        return array();
    }

    if ($method === null) {
        $method = pg_shipment_methods(array($ship_to_id))[$ship_to_id];
    }

    $default = pg_shipping_default_carrier();
    $parcels = array();

    foreach (pg_shipment_rows_told($ship_to_id) as $row) {
        $parcel = pg_shipment_api_parcel($row, (string) $method, $default);

        if (($parcel['number'] === '') || (($number !== null) && (strcasecmp($parcel['number'], (string) $number) !== 0))) {
            continue;
        }

        $parcels[] = $parcel;
    }

    return $parcels;
}

/**
 * What a parcel row keeps for a carrier someone chose: the key of a carrier
 * the store knows (pg_shipping_method_carrier()), else the name as typed, cut
 * to the 20 characters of shipping_tracking_numbers.carrier.
 *
 * @param  mixed $carrier a carrier key or name
 * @return string key, typed name or ''
 */
function pg_shipment_carrier_value($carrier)
{
    $carrier = trim((string) $carrier);
    $key = pg_shipping_method_carrier($carrier);

    return ($key !== '') ? $key : trim(mb_substr($carrier, 0, 20, 'UTF-8'));
}

/**
 * The carrier part of the POST /orders/{id}/shipment answer. A carrier the
 * store knows gives its key and name; any other is accepted and kept as typed
 * (a local courier, a marketplace's own code), so the answer gives no key,
 * the name and a warning that it brings no tracking link. Nothing sent gives
 * three nulls.
 *
 * @param  mixed $carrier the carrier the call sent
 * @return array carrier (key or null), carrier_name, warning (string or null)
 */
function pg_shipment_api_carrier($carrier)
{
    $carrier = trim((string) $carrier);

    if ($carrier === '') {
        return array('carrier' => null, 'carrier_name' => null, 'warning' => null);
    }

    $key = pg_shipping_method_carrier($carrier);

    if ($key !== '') {
        $carriers = pg_shipping_carriers();

        return array('carrier' => $key, 'carrier_name' => $carriers[$key]['name'], 'warning' => null);
    }

    return array(
        'carrier'      => null,
        'carrier_name' => pg_shipment_carrier_value($carrier),
        'warning'      => lang(array(
            'string' => 'The carrier {var:1} is not one this store recognises: it was kept as sent, and its tracking numbers get no tracking link.',
            'vars'   => array($carrier),
        )),
    );
}

/**
 * The tracking numbers of a POST /orders/{id}/shipment call as update_order()
 * takes them, with the carrier the call names on each one: the key of a
 * carrier the store knows, else the name as typed (pg_shipment_carrier_value()),
 * which the parcel keeps without a link. No carrier sends the numbers plain,
 * so each row keeps the carrier it had.
 *
 * @param  string[] $numbers
 * @param  string   $carrier a carrier key or name, or ''
 * @return array numbers, or list of number, carrier
 */
function pg_shipment_numbers_with_carrier($numbers, $carrier)
{
    $numbers = array_values((array) $numbers);
    $carrier = pg_shipment_carrier_value($carrier);

    if ($carrier === '') {
        return $numbers;
    }

    $entries = array();

    foreach ($numbers as $number) {
        $entries[] = array('number' => $number, 'carrier' => $carrier);
    }

    return $entries;
}

/**
 * The mail-merge fields the order_shipped and order_delivered e-mails offer:
 * ^^tracking_numbers^^ (every number), ^^carrier_name^^ (each carrier once),
 * ^^tracking_url^^ (one link is what an href can hold: the first parcel that
 * has one, or, when the message is about new numbers, the first of those: the
 * others were told before), ^^recipient_names^^ and ^^still_to_come^^. Always
 * all five, empty when nothing is known, so a [[...||...]] conditional falls
 * to its else part.
 *
 * @param  array  $views           rows of pg_shipment_view()
 * @param  string $recipient_names pg_shipment_recipient_names()
 * @param  array  $new_numbers     the numbers this message tells about, if any
 * @param  string $still_to_come   pg_shipment_still_to_come()
 * @return array list of name, data
 */
function pg_shipment_merge_fields($views, $recipient_names = '', $new_numbers = array(), $still_to_come = '')
{
    $new_numbers = array_map(function ($number) {
        return strtolower(trim((string) $number));
    }, (array) $new_numbers);
    $numbers = array();
    $carriers = array();
    $url = '';

    foreach ((array) $views as $view) {
        $number = isset($view['number']) ? trim((string) $view['number']) : '';

        if ($number === '') {
            continue;
        }

        $numbers[] = $number;
        $carrier = isset($view['carrier_name']) ? (string) $view['carrier_name'] : '';

        if (($carrier !== '') && !in_array($carrier, $carriers, true)) {
            $carriers[] = $carrier;
        }

        if (($url === '') && !empty($view['url']) && (!$new_numbers || in_array(strtolower($number), $new_numbers, true))) {
            $url = (string) $view['url'];
        }
    }

    return array(
        array('name' => 'tracking_numbers', 'data' => implode(', ', $numbers)),
        array('name' => 'carrier_name', 'data' => implode(', ', $carriers)),
        array('name' => 'tracking_url', 'data' => $url),
        array('name' => 'recipient_names', 'data' => (string) $recipient_names),
        array('name' => 'still_to_come', 'data' => (string) $still_to_come),
    );
}

/**
 * The name an address's recipient goes by in an e-mail, as the buyer typed
 * it: the person, else the company, else what the buyer called the address
 * ("Mum"). On one line, whatever was pasted into the field: the name may
 * stand in a subject. Pure.
 *
 * @param  array $address ship_tos row: first_name, last_name, company, ship_to_name
 * @return string '' when nothing was typed
 */
function pg_shipment_recipient_name($address)
{
    $typed = array();

    foreach (array('first_name', 'last_name', 'company', 'ship_to_name') as $column) {
        $typed[$column] = trim((string) preg_replace('/[\s\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', (string) ($address[$column] ?? '')));
    }

    foreach (array(trim($typed['first_name'] . ' ' . $typed['last_name']), $typed['company'], $typed['ship_to_name']) as $name) {
        if ($name !== '') {
            return $name;
        }
    }

    return '';
}

/**
 * The addresses of an order something was or will be sent to, from its
 * lines: those with a unit that was not given back before it was sent. A
 * line without units (saved for later) and one on no address count for
 * none. Pure.
 *
 * @param  array $lines rows of id, ship_to_id
 * @param  array $units pg_units_to_send() of the order
 * @return int[] ship_tos ids
 */
function pg_shipment_sent_addresses($lines, $units)
{
    $ids = array();

    foreach ((array) $lines as $line) {
        $unit = $units[(int) $line['id']] ?? null;

        if (($unit !== null) && ((int) $line['ship_to_id'] > 0) && ($unit['ordered'] > $unit['refunded'])) {
            $ids[(int) $line['ship_to_id']] = true;
        }
    }

    return array_keys($ids);
}

/**
 * The recipients of the addresses an e-mail is about, joined with commas in
 * the order of the order page; two of one name stay two. Empty when the
 * order goes to one address: there is nobody to tell apart. Pure.
 *
 * @param  array $addresses   every ship_tos row of the order, by id
 * @param  int[] $ship_to_ids the addresses the e-mail is about
 * @param  int[] $sent_ids    pg_shipment_sent_addresses(); the e-mail's own
 *                            addresses count without being in it
 * @return string
 */
function pg_shipment_recipient_names_text($addresses, $ship_to_ids, $sent_ids)
{
    $ship_to_ids = array_map('intval', (array) $ship_to_ids);

    if (count(array_unique(array_merge($ship_to_ids, array_map('intval', (array) $sent_ids)))) < 2) {
        return '';
    }

    $names = array();

    foreach ((array) $addresses as $address) {
        $name = in_array((int) $address['id'], $ship_to_ids, true) ? pg_shipment_recipient_name($address) : '';

        if ($name !== '') {
            $names[] = $name;
        }
    }

    return implode(', ', $names);
}

/**
 * Every address of the order one of them belongs to, in the order of the
 * order page, with the names pg_shipment_recipient_name() reads.
 *
 * @param  int $ship_to_id
 * @return array list of ship_tos rows
 */
function pg_shipment_order_addresses($ship_to_id)
{
    return (array) db_items(
        "SELECT ship_tos.id, ship_tos.order_id, ship_tos.ship_to_name, ship_tos.first_name, ship_tos.last_name, ship_tos.company
        FROM ship_tos
        INNER JOIN ship_tos AS sent ON sent.order_id = ship_tos.order_id
        WHERE sent.id = '" . (int) $ship_to_id . "'
        ORDER BY ship_tos.id");
}

/**
 * ^^recipient_names^^ of the given addresses of one order
 * (pg_shipment_recipient_names_text()).
 *
 * @param  int[] $ship_to_ids
 * @return string
 */
function pg_shipment_recipient_names($ship_to_ids)
{
    $ship_to_ids = array_values(array_unique(array_filter(array_map('intval', (array) $ship_to_ids))));

    if (!$ship_to_ids) {
        return '';
    }

    $addresses = pg_shipment_order_addresses($ship_to_ids[0]);

    if (count($addresses) < 2) {
        return '';
    }

    // Several addresses in one e-mail are an order to several; of one, the
    // order's other addresses tell.
    $sent_ids = array();

    if (count($ship_to_ids) === 1) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

        $order_id = (int) $addresses[0]['order_id'];
        $units = pg_orders_units_to_send(array($order_id));
        $sent_ids = pg_shipment_sent_addresses(
            (array) db_items("SELECT id, ship_to_id FROM order_items WHERE order_id = '" . $order_id . "'"),
            $units[$order_id] ?? array());
    }

    return pg_shipment_recipient_names_text($addresses, $ship_to_ids, $sent_ids);
}

/**
 * The pieces of an order that have not left, on one line: "6 × Red wine
 * (Pre-order, ships from May 1, 2027), 1 × Corkscrew". An order to several
 * addresses says whose they are: "Ava Miller: 1 × Corkscrew; Ben Clark: 2 ×
 * Red wine". Lines of one address that read the same are added up. Pure but
 * for lang().
 *
 * @param  array $lines     rows of ship_to_id, units (still to send), name,
 *                          day (Y-m-d a pre-order that waits can be sent
 *                          from, '' for any other line), preorder_ships
 * @param  array $addresses pg_shipment_order_addresses()
 * @param  bool  $several   the order sends to more than one address
 * @return string plain text, '' when nothing is left to send
 */
function pg_shipment_still_to_come_text($lines, $addresses, $several)
{
    $of_address = array();

    foreach ((array) $lines as $line) {
        if ((int) $line['units'] <= 0) {
            continue;
        }

        $name = trim((string) preg_replace('/[\s\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', (string) $line['name']));
        $name .= ((string) $line['day'] !== '')
            ? ' (' . pg_preorder_text($line['day'], pg_preorder_ships($line)) . ')'
            : '';
        $units = &$of_address[(int) $line['ship_to_id']][$name];
        $units = (int) $units + (int) $line['units'];
        unset($units);
    }

    $texts = array();

    foreach ((array) $addresses as $address) {
        $pieces = array();

        foreach ($of_address[(int) $address['id']] ?? array() as $name => $units) {
            $pieces[] = $units . ' × ' . $name;
        }

        if ($pieces) {
            $recipient = $several ? pg_shipment_recipient_name($address) : '';
            $texts[] = (($recipient !== '') ? $recipient . ': ' : '') . implode(', ', $pieces);
        }
    }

    return implode('; ', $texts);
}

/**
 * ^^still_to_come^^ of an e-mail about the given addresses of one order: what
 * of the whole order has not left yet (pg_shipment_still_to_come_text()), in
 * the language the customer ordered in. A line on no address (a gift card, a
 * download) is never on its way, and an order that was cancelled sends
 * nothing more.
 *
 * @param  int[] $ship_to_ids
 * @return string
 */
function pg_shipment_still_to_come($ship_to_ids)
{
    $ship_to_ids = array_values(array_unique(array_filter(array_map('intval', (array) $ship_to_ids))));

    if (!$ship_to_ids) {
        return '';
    }

    $order = db_item(
        "SELECT orders.id, orders.status
        FROM orders
        INNER JOIN ship_tos ON ship_tos.order_id = orders.id
        WHERE ship_tos.id = '" . $ship_to_ids[0] . "'");

    if (!is_array($order) || !in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $order_id = (int) $order['id'];
    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();

    if (array_sum(array_column($units, 'to_send')) === 0) {
        return '';
    }

    $day = pg_preorder_address_ready()
        ? "IF(" . pg_preorder_line_waits_sql(pg_preorder_today()) . ", " . pg_preorder_line_day_sql() . ", '')"
        : "''";
    $lines = array();

    foreach ((array) db_items(
        "SELECT order_items.id, order_items.ship_to_id, " . $day . " AS day, " . pg_preorder_ships_sql('products') . " AS preorder_ships
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.ship_to_id > 0)
        ORDER BY order_items.id") as $line) {
        $line['units'] = (int) ($units[(int) $line['id']]['to_send'] ?? 0);
        $lines[(int) $line['id']] = $line;
    }

    $several = count(array_unique(array_merge($ship_to_ids, pg_shipment_sent_addresses($lines, $units)))) > 1;
    $lines = array_filter($lines, function ($line) {
        return $line['units'] > 0;
    });

    if (!$lines) {
        return '';
    }

    return (string) pg_auto_campaign_lang($order_id, function () use ($lines, $ship_to_ids, $several) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_receipt.php');

        $names = pg_withdrawal_line_names(array_keys($lines), true);

        foreach ($lines as $id => $line) {
            $lines[$id]['name'] = $names[$id] ?? '';
        }

        return pg_shipment_still_to_come_text($lines, pg_shipment_order_addresses($ship_to_ids[0]), $several);
    });
}

/**
 * The mail-merge fields of the given addresses of one order: their parcels,
 * read from the rows the way the order screen shows them, their names and
 * what of the order is still to come. A parcel that came back is not named
 * beside the one sent in its place.
 *
 * @param  int[] $ship_to_ids
 * @return array list of name, data (pg_shipment_merge_fields())
 */
function pg_shipment_mail_fields($ship_to_ids, $new_numbers = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    $default = pg_shipping_default_carrier();
    $views = array();

    foreach (pg_shipment_methods($ship_to_ids) as $ship_to_id => $method) {
        foreach (pg_shipment_without_returned(pg_shipment_rows($ship_to_id)) as $row) {
            $views[] = pg_shipment_view($row, $method, $default);
        }
    }

    return pg_shipment_merge_fields($views, pg_shipment_recipient_names($ship_to_ids), $new_numbers, pg_shipment_still_to_come($ship_to_ids));
}

/**
 * The single values an order.shipped or order.delivered event carries for a
 * flow's start box, from the tracking mail-merge fields of its address
 * (pg_shipment_merge_fields()): tracking_numbers_text (the numbers joined,
 * beside the list tracking_numbers), carrier_name and tracking_url. Pure.
 *
 * @param  array $fields list of name, data
 * @return array tracking_numbers_text, carrier_name, tracking_url
 */
function pg_shipment_event_values($fields)
{
    $out = array('tracking_numbers_text' => '', 'carrier_name' => '', 'tracking_url' => '');

    foreach ((array) $fields as $field) {
        $name = (string) ($field['name'] ?? '');
        $key = ($name === 'tracking_numbers') ? 'tracking_numbers_text' : $name;

        if (array_key_exists($key, $out)) {
            $out[$key] = (string) ($field['data'] ?? '');
        }
    }

    return $out;
}

/**
 * The name of a parcel's status, for a badge.
 *
 * @param  string $status
 * @return string
 */
function pg_shipment_status_label($status)
{
    switch ((string) $status) {
        case 'in_transit':
            return lang('In transit');
        case 'out_for_delivery':
            return lang('Out for delivery');
        case 'delivered':
            return lang('Delivered');
        case 'returned':
            return lang('Returned to sender');
        case 'exception':
            return lang('Delivery problem');
        default:
            return lang('Recorded');
    }
}

/**
 * The badge colour of a parcel's status.
 *
 * @param  string $status
 * @return string Bootstrap classes
 */
function pg_shipment_status_class($status)
{
    switch ((string) $status) {
        case 'in_transit':
        case 'out_for_delivery':
            return 'theme-primary';
        case 'delivered':
            return 'theme-success';
        case 'returned':
            return 'theme-warning';
        case 'exception':
            return 'theme-danger';
        default:
            return 'theme-secondary';
    }
}

/**
 * The options of a parcel's carrier select: "Automatic" first, naming the
 * carrier it currently resolves to when there is one, then every carrier.
 * Labels are escaped here, because the select prints them as they are.
 *
 * A carrier the row keeps as typed (one the store does not know) is offered
 * too, so saving the screen keeps it; its value stays raw, because the
 * select escapes values itself.
 *
 * @param  string $automatic the carrier name "Automatic" resolves to, or ''
 * @param  string $typed     the row's carrier when it is no key, or ''
 * @return array label => value, as liveform::output_field() takes them
 */
function pg_shipment_carrier_options($automatic, $typed = '')
{
    $automatic = trim((string) $automatic);
    $typed = trim((string) $typed);

    $options = array(
        h(($automatic !== '') ? lang(array('string' => 'Automatic ({var:1})', 'vars' => array($automatic))) : lang('Automatic')) => '',
    );

    $carriers = pg_shipping_carriers();

    foreach ($carriers as $carrier => $entry) {
        $options[h($entry['name'])] = $carrier;
    }

    if (($typed !== '') && !isset($carriers[$typed])) {
        $options[h($typed)] = $typed;
    }

    return $options;
}

/**
 * The note beside a number whose shape does not fit its carrier.
 *
 * @param  string $carrier_name the carrier the number was checked against, or ''
 * @return string
 */
function pg_shipment_warning_text($carrier_name)
{
    $carrier_name = trim((string) $carrier_name);

    if ($carrier_name === '') {
        return lang('This does not look like a tracking number. It was saved anyway.');
    }

    return lang(array('string' => 'This does not look like a {var:1} tracking number. It was saved anyway.', 'vars' => array($carrier_name)));
}

/**
 * The province a Turkish postcode points to, when it is not the address's
 * own province; '' when they agree or the address cannot be checked.
 *
 * A Turkish postcode starts with the province's plate number (34xxx is
 * İstanbul, 06xxx Ankara), so the first two digits are compared with the
 * plate number of the province in the state field (since #2004 an n11 import
 * writes the province there too). Only a TR address with a five-digit postcode
 * and a state the sales map recognises, old spellings included, is checked:
 * older n11 imports kept the district in the state field, and those, other
 * countries and empty or malformed postcodes give ''. The answer is only
 * shown as a note; nothing is blocked or changed.
 *
 * @param  string $country  the stored country code
 * @param  string $state    the stored state (province)
 * @param  string $postcode the stored postcode
 * @return string the province name the postcode belongs to, or ''
 */
function pg_shipping_postcode_province($country, $state, $postcode)
{
    $country = is_scalar($country) ? strtoupper(trim((string) $country)) : '';
    $state = is_scalar($state) ? trim((string) $state) : '';
    $postcode = is_scalar($postcode) ? trim((string) $postcode) : '';

    if (($country !== 'TR') || ($state === '') || !preg_match('/^[0-9]{5}$/', $postcode)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $code = pg_sales_map_match_region('TR', $state);
    $regions = pg_sales_map_tr_regions();
    $postcode_code = 'TR-' . substr($postcode, 0, 2);

    if (($code === '') || !isset($regions[$postcode_code]) || ($postcode_code === $code)) {
        return '';
    }

    return $regions[$postcode_code];
}

/**
 * Whether step 11.0.134 has run: ship_tos.district exists. Until it has, an
 * address is written and copied without its district, as before.
 *
 * @return bool
 */
function pg_ship_to_district_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('ship_tos', 'district');
}

/**
 * Whether a country, as a code or a name ('TR', 'Turkey', 'Türkiye'), is
 * Turkey. Pure.
 *
 * @param  string $country countries.code or countries.name
 * @param  string $name    countries.name when $country is the code
 * @return bool
 */
function pg_ship_to_district_country_is_tr($country, $name = '')
{
    $country = is_scalar($country) ? trim((string) $country) : '';
    $name = is_scalar($name) ? trim((string) $name) : '';

    if (($country === '') && ($name === '')) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    return pg_sales_map_canonical_country($country, ($name !== '') ? $name : $country) === 'TR';
}

/**
 * The codes of the shop's countries rows that stand for Turkey, for the
 * script that shows the box when one of them is picked.
 *
 * @return array list of countries.code
 */
function pg_ship_to_district_tr_codes()
{
    static $codes = null;

    if ($codes !== null) {
        return $codes;
    }

    $codes = array();

    foreach ((array) db_items("SELECT code, name FROM countries") as $row) {
        if (((string) $row['code'] !== '') && pg_ship_to_district_country_is_tr((string) $row['code'], (string) $row['name'])) {
            $codes[] = (string) $row['code'];
        }
    }

    return $codes;
}

/**
 * Whether a carrier's label driver asks for the recipient's district. A
 * driver says so by defining pg_label_<key>_needs_district() that answers
 * true (Aras, Kargonomi). pg_label_info() loads the driver first, so the
 * hook is seen on a request that has not loaded it yet.
 *
 * @param  string $carrier a pg_shipping_carriers() key, '' when not known
 * @return bool
 */
function pg_ship_to_district_carrier_asks($carrier)
{
    $carrier = (string) $carrier;

    if (($carrier === '') || !function_exists('pg_label_drivers') || !function_exists('pg_label_info')) {
        return false;
    }

    foreach (array_keys(pg_label_drivers()) as $key) {
        $ask = 'pg_label_' . $key . '_needs_district';

        if (in_array($carrier, (array) pg_label_info($key)['carriers'], true) && function_exists($ask) && $ask()) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the optional district box is drawn for an address: only once
 * ship_tos.district exists, then for an address abroad whose carrier's driver
 * asks for it. A Turkish address never gets it: its city box is the district
 * (İlçe) and its state box the province (İl), see pg_address_labels().
 *
 * @param  string    $country countries.code or countries.name of the address
 * @param  bool      $carrier_asks pg_ship_to_district_carrier_asks()
 * @param  bool|null $ready pg_ship_to_district_ready(), asked when null
 * @return bool
 */
function pg_ship_to_district_shown($country, $carrier_asks = false, $ready = null)
{
    if ($ready === null) {
        $ready = pg_ship_to_district_ready();
    }

    if (!$ready) {
        return false;
    }

    return $carrier_asks && !pg_ship_to_district_country_is_tr($country);
}

/**
 * The district stored for a recipient: a Turkish recipient's city box, which
 * is asked as İlçe; abroad the typed box while the carrier asks for it, else
 * ''. Pure.
 *
 * @param  mixed  $value        the posted district box
 * @param  mixed  $city         the posted city box
 * @param  string $country      countries.code or countries.name of the address
 * @param  bool   $carrier_asks pg_ship_to_district_carrier_asks()
 * @return string pg_ship_to_district_clean()
 */
function pg_ship_to_district_value($value, $city, $country, $carrier_asks)
{
    if (pg_ship_to_district_country_is_tr($country)) {
        return pg_ship_to_district_clean($city);
    }

    return $carrier_asks ? pg_ship_to_district_clean($value) : '';
}

/**
 * A typed district as it is stored: one line, trimmed, at most 50
 * characters (cut by character, so a Turkish letter is never split). Empty
 * is allowed: the box is never required. Pure.
 *
 * @param  mixed  $value
 * @return string
 */
function pg_ship_to_district_clean($value)
{
    $value = is_scalar($value) ? (string) $value : '';
    // Line breaks and control characters become one space; a value that is
    // not UTF-8 is dropped rather than stored broken.
    $value = preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $value);
    $value = ($value === null) ? '' : trim($value);

    if ($value === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return trim(mb_substr($value, 0, 50, 'UTF-8'));
    }

    return trim(substr($value, 0, 50));
}

/**
 * The ", district = '…'" part of an UPDATE or INSERT … SET of ship_tos, or ''
 * while the column is missing, so a save before step 11.0.134 writes the
 * address without it, as before.
 *
 * @param  mixed     $value the typed district
 * @param  bool|null $ready pg_ship_to_district_ready(), asked when null
 * @return string
 */
function pg_ship_to_district_set_sql($value, $ready = null)
{
    if ($ready === null) {
        $ready = pg_ship_to_district_ready();
    }

    if (!$ready) {
        return '';
    }

    return ", district = '" . escape(pg_ship_to_district_clean($value)) . "'";
}

/**
 * Whether the carrier of a shipping method asks for the district
 * (pg_ship_to_district_carrier_asks()); no for a method without a carrier or
 * before the carrier column exists.
 *
 * @param  int  $method_id shipping_methods.id
 * @return bool
 */
function pg_ship_to_district_method_asks($method_id)
{
    $method_id = (int) $method_id;

    if (($method_id <= 0) || !pg_shipment_rows_ready()) {
        return false;
    }

    return pg_ship_to_district_carrier_asks((string) db_value("SELECT carrier FROM shipping_methods WHERE id = '" . $method_id . "'"));
}

/**
 * The district part of a ship_tos UPDATE for a posted address
 * (pg_ship_to_district_value()): the city box for a Turkish address, the
 * typed value while the box applies to an address abroad, '' when it does
 * not (a box left over from another country is not kept), nothing at all
 * while the column is missing.
 *
 * @param  mixed  $value     the posted district
 * @param  string $country   the posted country code
 * @param  int    $method_id the address's shipping method, 0 when not chosen yet
 * @param  mixed  $city      the posted city
 * @return string pg_ship_to_district_set_sql()
 */
function pg_ship_to_district_address_sql($value, $country, $method_id = 0, $city = '')
{
    if (!pg_ship_to_district_ready()) {
        return '';
    }

    $asks = !pg_ship_to_district_country_is_tr($country) && pg_ship_to_district_method_asks($method_id);

    return pg_ship_to_district_set_sql(pg_ship_to_district_value($value, $city, $country, $asks), true);
}

/**
 * Writes the district of a posted address on its recipient
 * (pg_ship_to_district_address_sql(), with the recipient's own shipping
 * method); nothing while the column is missing.
 *
 * @param  int    $ship_to_id
 * @param  mixed  $value   the posted district
 * @param  string $country the posted country code
 * @param  mixed  $city    the posted city
 * @return void
 */
function pg_ship_to_district_save($ship_to_id, $value, $country, $city = '')
{
    $ship_to_id = (int) $ship_to_id;

    if (($ship_to_id <= 0) || !pg_ship_to_district_ready()) {
        return;
    }

    $method_id = (int) db_value("SELECT shipping_method_id FROM ship_tos WHERE id = '" . $ship_to_id . "'");
    $set = pg_ship_to_district_address_sql($value, $country, $method_id, $city);

    if ($set !== '') {
        db("UPDATE ship_tos SET " . substr($set, 2) . " WHERE id = '" . $ship_to_id . "'");
    }
}

/**
 * The path (child indexes) to the first node of a designer tree $match says
 * yes to, or null. Pure.
 *
 * @param  array    $tree
 * @param  callable $match receives a node
 * @return array|null
 */
function pg_ship_to_district_tree_path($tree, $match)
{
    if (!is_array($tree)) {
        return null;
    }

    if ($match($tree)) {
        return array();
    }

    if (!empty($tree['children']) && is_array($tree['children'])) {
        foreach ($tree['children'] as $i => $child) {
            $path = pg_ship_to_district_tree_path($child, $match);

            if ($path !== null) {
                return array_merge(array($i), $path);
            }
        }
    }

    return null;
}

/**
 * Whether a node only wraps its control and labels (a field's column), so it
 * goes and is hidden with the control. Pure.
 *
 * @param  array $node
 * @return bool
 */
function pg_ship_to_district_tree_is_wrap($node)
{
    if (!is_array($node) || empty($node['children']) || !is_array($node['children']) || (count($node['children']) > 3)) {
        return false;
    }

    $controls = 0;

    foreach ($node['children'] as $child) {
        $tag = isset($child['props']['tag']) ? strtolower((string) $child['props']['tag']) : '';

        if (in_array($tag, array('input', 'select', 'textarea'), true)) {
            $controls++;
        } elseif (!in_array($tag, array('label', 'small', 'span'), true)) {
            return false;
        }
    }

    return $controls === 1;
}

/**
 * Fits the district box into a widget's designer tree. While the column is
 * missing a district control (and the column that wraps it) is removed. Once
 * it exists, a tree designed before the box gets $node right after the City
 * control's column, so every saved checkout page draws it; a tree that has
 * the control keeps it where the designer put it. Pure.
 *
 * @param  array    $tree
 * @param  callable $is_city     receives a node: the City control
 * @param  callable $is_district receives a node: the district control
 * @param  array    $node        the field to add (a column with a label and the control)
 * @param  bool     $ready       pg_ship_to_district_ready()
 * @return void
 */
function pg_ship_to_district_tree_fit(&$tree, $is_city, $is_district, $node, $ready)
{
    $path = pg_ship_to_district_tree_path($tree, $is_district);

    if (!$ready) {
        if (($path === null) || (count($path) === 0)) {
            return;
        }

        $parent_path = array_slice($path, 0, -1);
        $parent = pg_ship_to_district_tree_node($tree, $parent_path);

        if ((count($parent_path) > 0) && pg_ship_to_district_tree_is_wrap($parent)) {
            $path = $parent_path;
        }

        pg_ship_to_district_tree_splice($tree, $path, null);

        return;
    }

    if ($path !== null) {
        return;
    }

    $path = pg_ship_to_district_tree_path($tree, $is_city);

    if (($path === null) || (count($path) === 0)) {
        return;
    }

    $parent_path = array_slice($path, 0, -1);

    if ((count($parent_path) > 0) && pg_ship_to_district_tree_is_wrap(pg_ship_to_district_tree_node($tree, $parent_path))) {
        $path = $parent_path;
    }

    pg_ship_to_district_tree_splice($tree, $path, $node);
}

// The node at $path of a tree, null when there is none.
function pg_ship_to_district_tree_node($tree, $path)
{
    foreach ($path as $i) {
        if (!isset($tree['children'][$i])) {
            return null;
        }

        $tree = $tree['children'][$i];
    }

    return $tree;
}

// Removes the node at $path ($add null) or puts $add right after it.
function pg_ship_to_district_tree_splice(&$tree, $path, $add)
{
    $last = array_pop($path);
    $parent = &$tree;

    foreach ($path as $i) {
        $parent = &$parent['children'][$i];
    }

    $children = array_values($parent['children']);
    array_splice($children, $last + (($add === null) ? 0 : 1), ($add === null) ? 1 : 0, ($add === null) ? array() : array($add));
    $parent['children'] = $children;
    unset($parent);
}

/**
 * Gives the district control its attributes for the show script
 * (pg_ship_to_district_script()): the name of the country control it
 * follows, the codes that stand for Turkey, whether the carrier asks for it
 * anyway, at most 50 characters; its column is marked as what is hidden.
 * Pure.
 *
 * @param  array    $tree
 * @param  callable $is_district receives a node: the district control
 * @param  string   $country_name name of the country control
 * @param  array    $tr_codes     pg_ship_to_district_tr_codes()
 * @param  bool     $asks         the carrier asks for the district
 * @return void
 */
function pg_ship_to_district_tree_mark(&$tree, $is_district, $country_name, $tr_codes, $asks)
{
    $path = pg_ship_to_district_tree_path($tree, $is_district);

    if ($path === null) {
        return;
    }

    $attrs = array(
        'data-pg-district' => (string) $country_name,
        'data-pg-district-codes' => implode(',', (array) $tr_codes),
        'maxlength' => '50',
    );

    if ($asks) {
        $attrs['data-pg-district-asks'] = '1';
    }

    $last = array_pop($path);
    $node = &$tree;

    foreach ($path as $i) {
        $node = &$node['children'][$i];
    }

    if ((count($path) > 0) && pg_ship_to_district_tree_is_wrap($node)) {
        pg_ship_to_district_node_attrs($node, array('data-pg-district-wrap' => ''));
    }

    pg_ship_to_district_node_attrs($node['children'][$last], $attrs);
    unset($node);
}

// Sets attributes on a node (props._attrs), replacing ones of the same name.
function pg_ship_to_district_node_attrs(&$node, $attrs)
{
    $list = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
    $list = array_values(array_filter($list, function ($a) use ($attrs) {
        return !(is_array($a) && isset($a['name']) && array_key_exists((string) $a['name'], $attrs));
    }));

    foreach ($attrs as $name => $value) {
        $list[] = array('name' => $name, 'value' => (string) $value);
    }

    $node['props']['_attrs'] = $list;
}

/**
 * The script that follows each country control as the visitor changes it:
 * a district box shows only while its carrier asks and the country is not
 * Turkey; a stamped city or state label (pg_address_labels_tree_stamp())
 * takes its Turkish or other words and keeps the space before its required
 * mark. Once per page.
 *
 * @return string
 */
function pg_ship_to_district_script()
{
    static $done = false;

    if ($done) {
        return '';
    }

    $done = true;

    return '<script>(function(){'
        . 'function tr(c,codes){return !!c&&(codes||"").split(",").indexOf(c.value)!==-1;}'
        . 'function sync(i){var f=i.form,c=f?f.elements[i.getAttribute("data-pg-district")]:null;'
        .   'var w=i.closest("[data-pg-district-wrap]")||i;'
        .   'var on=i.hasAttribute("data-pg-district-asks")&&!tr(c,i.getAttribute("data-pg-district-codes"));w.hidden=!on;}'
        . 'function lab(l){var f=l.closest("form"),c=f?f.elements[l.getAttribute("data-pg-addr-label")]:null;if(!c)return;'
        .   'var t=l.getAttribute(tr(c,l.getAttribute("data-pg-addr-codes"))?"data-pg-addr-tr":(/^(GB|JE|GG|IM)$/.test(c.value)&&l.hasAttribute("data-pg-addr-gb")?"data-pg-addr-gb":"data-pg-addr-other")),n=l.firstChild;'
        .   'if(n&&n.nodeType===3)n.nodeValue=t+(/\s$/.test(n.nodeValue)?" ":"");else l.insertBefore(document.createTextNode(t),n);}'
        . 'function all(){document.querySelectorAll("[data-pg-district]").forEach(sync);document.querySelectorAll("[data-pg-addr-label]").forEach(lab);}'
        . 'document.addEventListener("change",function(e){var t=e.target;if(!t||!t.name||!t.form)return;'
        .   't.form.querySelectorAll("[data-pg-district]").forEach(function(i){if(i.getAttribute("data-pg-district")===t.name)sync(i);});'
        .   't.form.querySelectorAll("[data-pg-addr-label]").forEach(function(l){if(l.getAttribute("data-pg-addr-label")===t.name)lab(l);});});'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",all);else all();'
        . '})();</script>'
        . (function_exists('pg_addr_suggest_script') ? pg_addr_suggest_script() : '')
        . (function_exists('pg_places_suggest_script') ? pg_places_suggest_script() : '');
}

/**
 * The words of an address's city and state labels, as English language keys:
 * a Turkish address is asked as İlçe ('District') in the city box and İl
 * ('Province') in the state box, a British one as County, any other as City
 * and State / Province. 'zip' is there only where the country has a word of
 * its own for the code; elsewhere each form keeps the words it has. Pure.
 *
 * @param  string $country countries.code or countries.name
 * @return array  'city' => key, 'state' => key[, 'zip' => key]
 */
function pg_address_labels($country)
{
    if (pg_ship_to_district_country_is_tr($country)) {
        return array('city' => 'District', 'state' => 'Province');
    }

    if (pg_address_country_is_gb($country)) {
        return array('city' => 'City', 'state' => 'County', 'zip' => 'Postcode');
    }

    return array('city' => 'City', 'state' => 'State / Province');
}

/**
 * The word for one part of the shop's country and for several, as English
 * language keys, where a list or a report names them. Pure when a country is
 * given.
 *
 * @param  string|null $country countries.code; null for the shop's own
 * @return array  one, several
 */
function pg_address_state_words($country = null)
{
    $one = pg_address_labels(($country === null) ? pg_address_default_country() : $country)['state'];

    return array($one, ($one === 'Province') ? 'Provinces' : 'States / Provinces');
}

/**
 * Whether an address is written the way the United Kingdom writes one, with
 * a county and a British postcode: the United Kingdom itself, Jersey,
 * Guernsey and the Isle of Man. Pure.
 *
 * @param  mixed $country countries.code or countries.name
 * @return bool
 */
function pg_address_country_is_gb($country)
{
    return is_scalar($country) && in_array(strtolower(trim((string) $country)), array('gb', 'united kingdom', 'je', 'jersey', 'gg', 'guernsey', 'im', 'isle of man'), true);
}

/**
 * What a form says when its city, state or zip box was left empty, with the
 * word the box's label has for the country that was sent. In the page's
 * language.
 *
 * @param  string $slot    'city', 'state' or 'zip'
 * @param  string $country countries.code or countries.name, '' for none
 * @return string
 */
function pg_address_required_error($slot, $country)
{
    $labels = pg_address_labels($country);

    if (($slot === 'zip') && !isset($labels['zip'])) {
        return lang('Zip/Postal Code is required.');
    }

    return lang(array('string' => '{var:1} is required.', 'vars' => array(lang($labels[$slot]))));
}

/**
 * Per label slot ('city', 'state', 'zip'): the Turkish, the British and the
 * other words in the page's language, and the default words a label may hold
 * to be swapped (English and translated; a label a designer or a layout
 * reworded keeps its words). '' keeps the words the label has.
 *
 * @return array slot => array('tr' => …, 'gb' => …, 'other' => …, 'defaults' => list)
 */
function pg_address_label_words()
{
    $tr = pg_address_labels('TR');
    $gb = pg_address_labels('GB');
    $other = pg_address_labels('');
    $extra = array('city' => array(), 'state' => array('State'));
    $words = array();

    foreach (array('city', 'state') as $slot) {
        $defaults = array();

        foreach (array_merge(array($tr[$slot], $other[$slot]), $extra[$slot]) as $key) {
            $defaults[] = $key;
            $defaults[] = lang($key);
        }

        $words[$slot] = array(
            'tr' => lang($tr[$slot]),
            'gb' => lang($gb[$slot]),
            'other' => lang($other[$slot]),
            'defaults' => array_values(array_unique($defaults)),
        );
    }

    $words['zip'] = array(
        'tr' => '',
        'gb' => lang($gb['zip']),
        'other' => '',
        'defaults' => array_values(array_unique(array('Zip Code', lang('Zip Code'), 'Zip / Postal Code', lang('Zip / Postal Code')))),
    );

    return $words;
}

/**
 * A label's words as they are compared: no asterisk or colon, single
 * spaces, none around a slash, lower case. Pure.
 *
 * @param  string $text
 * @return string
 */
function pg_address_label_key($text)
{
    $text = str_replace(array('*', ':'), '', (string) $text);
    $text = preg_replace('~\s*/\s*~u', '/', $text);
    $text = trim((string) preg_replace('~\s+~u', ' ', (string) $text));

    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

/**
 * Which of a slot's words an address of $country takes. Pure.
 *
 * @param  mixed $country countries.code or countries.name
 * @return string 'tr', 'gb' or 'other'
 */
function pg_address_label_form($country)
{
    if (pg_ship_to_district_country_is_tr($country)) {
        return 'tr';
    }

    return pg_address_country_is_gb($country) ? 'gb' : 'other';
}

/**
 * A label's text with its words swapped for those of one form of address,
 * keeping the spacing, asterisk and colon around them; null when the label
 * does not hold one of the slot's default words. Pure.
 *
 * @param  string $text  the label's text
 * @param  array  $words one slot of pg_address_label_words()
 * @param  string $form  pg_address_label_form(); a form without words of its own takes the other ones
 * @return string|null
 */
function pg_address_label_swap($text, $words, $form)
{
    if (!preg_match('~^(\s*)(.*?)(\s*\*?\s*:?\s*)$~su', (string) $text, $m) || ($m[2] === '')) {
        return null;
    }

    $key = pg_address_label_key($m[2]);
    $found = false;

    foreach ((array) $words['defaults'] as $default) {
        if (pg_address_label_key($default) === $key) {
            $found = true;
            break;
        }
    }

    if (!$found) {
        return null;
    }

    $word = isset($words[$form]) ? $words[$form] : $words['other'];

    return $m[1] . (($word !== '') ? $word : $m[2]) . $m[3];
}

/**
 * Writes the country's words on the city, state and zip labels of an address
 * form's designer tree (the labels beside the matched controls) and stamps
 * every text for pg_ship_to_district_script(), which swaps them as the
 * visitor changes the country. A label holding words of its own is left as
 * it is. Saved trees are not rewritten: the render applies it. Pure.
 *
 * @param  array    $tree
 * @param  callable $is_city      receives a node: the city control
 * @param  callable $is_state     receives a node: the state control
 * @param  string   $country_name name of the country control
 * @param  string   $country      the country the form holds now
 * @param  array    $tr_codes     pg_ship_to_district_tr_codes()
 * @param  array    $words        pg_address_label_words()
 * @param  callable|null $is_zip  receives a node: the zip control
 * @return void
 */
function pg_address_labels_tree_stamp(&$tree, $is_city, $is_state, $country_name, $country, $tr_codes, $words, $is_zip = null)
{
    $form = pg_address_label_form($country);

    foreach (array('city' => $is_city, 'state' => $is_state, 'zip' => $is_zip) as $slot => $match) {
        if (($match === null) || !isset($words[$slot])) {
            continue;
        }

        $path = pg_ship_to_district_tree_path($tree, $match);

        if (($path === null) || (count($path) === 0)) {
            continue;
        }

        array_pop($path);
        $parent = &$tree;

        foreach ($path as $i) {
            $parent = &$parent['children'][$i];
        }

        foreach ($parent['children'] as $k => $child) {
            if (!is_array($child) || (strtolower((string) ($child['props']['tag'] ?? '')) !== 'label')) {
                continue;
            }

            $text = (string) ($child['props']['text'] ?? '');
            $tr = pg_address_label_swap($text, $words[$slot], 'tr');

            if ($tr === null) {
                continue;
            }

            $gb = (string) pg_address_label_swap($text, $words[$slot], 'gb');
            $other = (string) pg_address_label_swap($text, $words[$slot], 'other');
            $parent['children'][$k]['props']['text'] = (string) pg_address_label_swap($text, $words[$slot], $form);
            pg_ship_to_district_node_attrs($parent['children'][$k], array(
                'data-pg-addr-label' => (string) $country_name,
                'data-pg-addr-codes' => implode(',', (array) $tr_codes),
                'data-pg-addr-tr' => $tr,
                'data-pg-addr-gb' => $gb,
                'data-pg-addr-other' => $other,
            ));
        }

        unset($parent);
    }
}

/**
 * The attributes of a server-drawn label that follows the country (the
 * express order's per-recipient form): its text now and every text for
 * pg_ship_to_district_script(). Null text when $text is not a default word.
 *
 * The control it follows may be another than the country: the verified
 * address form follows its state pick list, with the ids of the Turkish
 * states as $codes.
 *
 * @param  string     $text         the label's default text ('City*')
 * @param  string     $slot         'city', 'state' or 'zip'
 * @param  string     $country_name name of the control the label follows
 * @param  string     $country      the value that control holds now
 * @param  array|null $codes        values that stand for Turkey; null: pg_ship_to_district_tr_codes(), and $country read as a country
 * @return array  'text' => escaped text, 'attrs' => escaped attributes (leading space)
 */
function pg_address_labels_html($text, $slot, $country_name, $country, $codes = null)
{
    $words = pg_address_label_words();
    $form = ($codes === null) ? pg_address_label_form($country) : (in_array((string) $country, array_map('strval', (array) $codes), true) ? 'tr' : 'other');
    $codes = ($codes === null) ? pg_ship_to_district_tr_codes() : (array) $codes;
    $tr = pg_address_label_swap($text, $words[$slot], 'tr');

    if ($tr === null) {
        return array('text' => h($text), 'attrs' => '');
    }

    $gb = (string) pg_address_label_swap($text, $words[$slot], 'gb');
    $other = (string) pg_address_label_swap($text, $words[$slot], 'other');

    return array(
        'text' => h((string) pg_address_label_swap($text, $words[$slot], $form)),
        'attrs' => ' data-pg-addr-label="' . h($country_name) . '" data-pg-addr-codes="' . h(implode(',', $codes)) . '"'
            . ' data-pg-addr-tr="' . h($tr) . '" data-pg-addr-gb="' . h($gb) . '" data-pg-addr-other="' . h($other) . '"',
    );
}

/**
 * The properties a classic page adds to its software.init_country() call so
 * the default words of its city, state and zip labels follow the country
 * (software.address_labels() in frontend.src.js): the city control's id, the
 * codes that stand for Turkey and the words. Starts with ", ".
 *
 * @param  string     $city_id
 * @param  array|null $tr_codes pg_ship_to_district_tr_codes(), asked when null
 * @param  array|null $words    pg_address_label_words(), asked when null
 * @return string
 */
function pg_address_labels_init_props($city_id, $tr_codes = null, $words = null)
{
    $config = array(
        'codes' => array_values(($tr_codes === null) ? pg_ship_to_district_tr_codes() : (array) $tr_codes),
        'words' => ($words === null) ? pg_address_label_words() : $words,
    );

    return ', city_id: ' . encode_json((string) $city_id) . ', address_labels: ' . str_replace('</', '<\/', encode_json($config));
}

/**
 * What the visual editor needs to draw address labels as the site does: the
 * words of pg_address_label_words() and whether the store's default country
 * (countries.default_selected) is Turkey or writes British addresses. Its starters write those words
 * and its canvas shows a default-word city or state label in them. Pure.
 *
 * @param  string     $country the store's default country code ('' for none)
 * @param  array|null $words   pg_address_label_words(), asked when null
 * @return array 'tr' => bool, 'gb' => bool, 'words' => pg_address_label_words()
 */
function pg_address_labels_editor_config($country, $words = null)
{
    return array(
        'tr' => pg_ship_to_district_country_is_tr($country),
        'gb' => pg_address_country_is_gb($country),
        'words' => ($words === null) ? pg_address_label_words() : $words,
    );
}

/**
 * The store's default country code (countries.default_selected), '' when
 * none is set or the table is not there yet (the installer connected to a
 * database that is still empty); that answer is not remembered, as the same
 * request may create the table.
 *
 * @return string
 */
function pg_address_default_country()
{
    static $code = null;

    if ($code === null) {
        if (!pg_schema_has('countries', 'default_selected')) {
            return '';
        }

        $code = (string) db_value("SELECT code FROM countries WHERE default_selected = 1 ORDER BY id ASC LIMIT 1");
    }

    return $code;
}

/**
 * A Turkish province's licence plate number from its name ('İstanbul' ->
 * '34'), or '' for a name no province carries. Accents, case and spacing are
 * folded the way the sales map folds them, so 'IĞDIR', 'Iğdır' and the older
 * spellings the states table ships ('Afyon', 'Hakkari') all match.
 *
 * @param  string $name a states.name value
 * @return string two digits or ''
 */
function pg_state_plate_code($name)
{
    $name = is_scalar($name) ? trim((string) $name) : '';

    if ($name === '') {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $code = pg_sales_map_match_region('TR', $name);

    return ($code === '') ? '' : substr($code, 3);
}

/**
 * The plate codes to write into Turkish states rows: id => plate number for
 * each row whose plate_code is empty and whose name is a province. A row
 * that already has a plate code, whoever wrote it, is left out.
 *
 * @param  array $rows each: id, name, plate_code (missing reads as empty)
 * @return array int id => string plate number
 */
function pg_state_plate_codes($rows)
{
    $codes = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['id'])) {
            continue;
        }

        if (isset($row['plate_code']) && (trim((string) $row['plate_code']) !== '')) {
            continue;
        }

        $plate = pg_state_plate_code(isset($row['name']) ? $row['name'] : '');

        if ($plate !== '') {
            $codes[(int) $row['id']] = $plate;
        }
    }

    return $codes;
}

/**
 * The ids of the countries rows that stand for Turkey, read the way the sales
 * map reads a row: its code when that is a country code, else its name, else
 * its code as a name (a row whose code is 'TÜRKİYE').
 *
 * @param  array $rows each: id, name, code
 * @return array int ids
 */
function pg_state_plate_country_ids($rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    $ids = array();

    foreach ((array) $rows as $row) {
        if (!is_array($row) || !isset($row['id'])) {
            continue;
        }

        $code = isset($row['code']) ? $row['code'] : '';
        $name = isset($row['name']) ? $row['name'] : '';

        if (pg_sales_map_canonical_country($code, $name) === 'TR') {
            $ids[] = (int) $row['id'];
        }
    }

    return $ids;
}

/**
 * The checkout's order for a Turkish ship_tos row stored the other way round
 * (province in city, town in state), as n11 imports kept it before #2004:
 * city, state and district to write, or an empty array when the row is not
 * reversed. A row counts as reversed when its country is Turkey (empty, a
 * code or a name the sales map reads as TR), its city names a province and
 * its state names none, so a row already in the checkout's order, or one an
 * earlier run swapped, never matches. The district takes the town only when
 * it is empty.
 *
 * @param  array $row city, state, district, country (missing reads as empty)
 * @return array city, state, district, or array()
 */
function pg_ship_to_reversed_tr_swap($row)
{
    if (!is_array($row)) {
        return array();
    }

    $read = function ($key) use ($row) {
        return (isset($row[$key]) && is_scalar($row[$key])) ? (string) $row[$key] : '';
    };

    $country = trim($read('country'));
    $city = $read('city');
    $state = $read('state');
    $district = $read('district');

    require_once(PG_FUNCTIONS_DIR . '/includes/sales_map.php');

    if (($country !== '') && (pg_sales_map_canonical_country($country, $country) !== 'TR')) {
        return array();
    }

    if ((pg_sales_map_match_region('TR', $city) === '') || (pg_sales_map_match_region('TR', $state) !== '')) {
        return array();
    }

    return array(
        'city'     => $state,
        'state'    => $city,
        'district' => (trim($district) === '') ? $state : $district);
}

/**
 * The note under an address whose postcode belongs to another province.
 *
 * @param  string $province the province the postcode points to
 * @return string
 */
function pg_shipping_postcode_province_text($province)
{
    return lang(array('string' => 'This postcode belongs to {var:1}, not to the province given. Check the address before shipping.', 'vars' => array($province)));
}

/**
 * The Shipped and Delivered steps of the order view timeline. A step is a
 * fact only when a record says so; otherwise it is the checkout estimate,
 * even after the estimated day has passed.
 *
 * An address counts as shipped when it has a numbered parcel that left the
 * shop (pg_shipment_left_shop()) or a shipped quantity ("Mark Shipped" writes
 * the quantity and no parcel). Its day is the earliest shipped_at of the
 * parcels that left, else its ship_date, and a label's own time, the moment
 * it was bought, only with neither. The earliest shipped address wins; with
 * none shipped, the earliest ship_date of all is the estimate.
 *
 * What is still on its way or left to ship speaks for Delivered
 * (pg_shipment_address_progress()): the step is the earliest delivery_date
 * of the addresses that wait for something, as an estimate. With nothing on
 * its way it is a fact, on the day of the last parcel that arrived; a parcel
 * returned to the sender is neither.
 *
 * An address whose every parcel is returned to the sender waits for nothing:
 * its delivery_date is no estimate, and it is a returned step instead, the
 * rule of View Order and All Orders (pg_order_view_address_shipping()). The
 * other addresses speak for Delivered; with none, there is no such step.
 *
 * @param  array $addresses each: ship_date, delivery_date (Y-m-d, '' or
 *                          '0000-00-00'), shipped_quantity (int), parcels
 *                          (rows with shipped_at, delivered_at, status_at
 *                          unix ints, 0 when unknown, status, and left,
 *                          pg_shipment_left_shop(); absent: true), lines
 *                          (rows with quantity, shipped_quantity,
 *                          show_shipped_quantity), name (the recipient's),
 *                          told (pg_delivery_told(), absent: 0), waits_to
 *                          and waits_all (pg_sw_order_addresses_wait(),
 *                          absent: waits for no pre-order)
 * @return array shipped => {ts, estimate}, delivered => {ts, estimate,
 *               arrived, parcels} (how many of the order's parcels arrived);
 *               ts 0 is no step; returned => a list of {ts, name}, one for
 *               each returned address, or one without a name when no other
 *               address is left
 */
function pg_shipment_timeline_steps($addresses)
{
    $day = function ($date) {
        $date = trim((string) $date);
        if ($date === '' || $date === '0000-00-00') {
            return 0;
        }
        $ts = strtotime($date);

        return ($ts > 0) ? $ts : 0;
    };
    $earliest = function ($current, $ts) {
        return ($ts > 0 && ($current === 0 || $ts < $current)) ? $ts : $current;
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    $shipped_real = 0;
    $shipped_estimate = 0;
    $delivered_last = 0;
    $delivered_estimate = 0;
    $parcel_count = 0;
    $arrived = 0;
    $held_back = false;
    $returned = array();
    $others = false;

    foreach ((array) $addresses as $address) {
        if (!is_array($address)) {
            continue;
        }
        $parcels = isset($address['parcels']) ? (array) $address['parcels'] : array();
        $lines = isset($address['lines']) ? (array) $address['lines'] : array();
        $is_returned = pg_shipment_parcels_returned($parcels);
        $parcels = pg_shipment_without_made_good($parcels);
        $address['parcels'] = $parcels;
        $progress = pg_shipment_address_progress($address);
        $ship_day = $day(isset($address['ship_date']) ? $address['ship_date'] : '');
        // Goods on back order have no day: the address gives no estimate.
        $has_estimate = empty($address['back_order']);
        // Nor does a day before the one the goods can leave, or left.
        $ships_early = !empty($address['waits_all']) && pg_shipment_estimate_too_early($address['ship_date'] ?? '', $address);
        $shipped_estimate = $earliest($shipped_estimate, ($has_estimate && !$ships_early) ? $ship_day : 0);
        if ($progress['waits'] && $has_estimate && !pg_shipment_estimate_too_early($address['delivery_date'] ?? '', $address)) {
            $delivered_estimate = $earliest($delivered_estimate, $day(isset($address['delivery_date']) ? $address['delivery_date'] : ''));
        }

        $parcel_shipped = 0;
        $label_bought = 0;
        foreach ($parcels as $parcel) {
            $parcel_time = isset($parcel['shipped_at']) ? (int) $parcel['shipped_at'] : 0;
            if ($parcel['left'] ?? true) {
                $parcel_shipped = $earliest($parcel_shipped, $parcel_time);
            } else {
                $label_bought = $earliest($label_bought, $parcel_time);
            }
        }
        $parcel_count += count($parcels);
        $arrived += $progress['arrived'];
        $delivered_last = max($delivered_last, $progress['last']);

        if ($progress['shipped']) {
            $shipped_real = $earliest($shipped_real, $parcel_shipped ?: ($ship_day ?: $label_bought));
        }

        if ($is_returned) {
            $returned[] = array(
                'ts'   => max(array_map(function ($parcel) { return (int) ($parcel['status_at'] ?? 0); }, $parcels)),
                'name' => (string) ($address['name'] ?? ''),
            );
            continue;
        }
        if (!empty($parcels) || !empty($lines)) {
            $others = true;
        }
        if ($progress['held_back']) {
            $held_back = true;
        }
    }

    $delivered = (($arrived > 0) || ($delivered_last > 0)) && !$held_back;

    if (!empty($returned) && !$others) {
        $delivered_estimate = 0;
        $returned = array(array('ts' => max(array_column($returned, 'ts')), 'name' => ''));
    }

    return array(
        'shipped'   => ($shipped_real > 0)
            ? array('ts' => $shipped_real, 'estimate' => false)
            : array('ts' => $shipped_estimate, 'estimate' => true),
        'delivered' => array(
            'ts'       => $delivered ? $delivered_last : $delivered_estimate,
            'estimate' => !$delivered,
            'arrived'  => $arrived,
            'parcels'  => $parcel_count,
        ),
        'returned'  => $returned,
    );
}

/**
 * Whether an estimated day falls before the day the address's goods can
 * leave, or left: its pre-order was put off, or it was sent late, after the
 * day was worked out. The day of a parcel's number is not asked: a parcel
 * that follows late keeps the estimate. Pure.
 *
 * @param  mixed $date    Y-m-d, '' or '0000-00-00'
 * @param  array $address waits_to (Y-m-d, '' when nothing waits) and
 *                        ship_date, each may be absent
 * @return bool
 */
function pg_shipment_estimate_too_early($date, $address)
{
    $date = substr((string) $date, 0, 10);

    if (($date === '') || ($date === '0000-00-00')) {
        return false;
    }

    $first = max((string) ($address['waits_to'] ?? ''), substr((string) ($address['ship_date'] ?? ''), 0, 10));

    return strcmp($date, $first) < 0;
}

/**
 * How far the delivery to one address has come. A parcel returned to the
 * sender neither arrived nor is on its way to the buyer. Left to ship is a
 * line that keeps a shipped quantity below its own, and an address with lines
 * that has not been shipped at all; a line that keeps no shipped quantity
 * went with its address's parcel. A label bought for a parcel that has not
 * left ships nothing, and is waited for. Pure.
 *
 * @param  array $address as pg_shipment_timeline_steps() takes one
 * @return array shipped (bool); arrived (parcels) and last, the unix time of
 *               the last of them; held_back: a parcel is on its way or
 *               something is left to ship; waits: the checkout's estimate
 *               still speaks, held back or with no parcel recorded. An address
 *               whose every parcel is returned waits for nothing.
 */
function pg_shipment_address_progress($address)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    $parcels = isset($address['parcels']) ? (array) $address['parcels'] : array();
    $lines = isset($address['lines']) ? (array) $address['lines'] : array();
    $left = array_filter($parcels, function ($parcel) { return $parcel['left'] ?? true; });
    $shipped = !empty($left) || (isset($address['shipped_quantity']) && (int) $address['shipped_quantity'] > 0);
    $arrived = 0;
    $last = 0;
    $held_back = !$shipped && !empty($lines);

    foreach ($parcels as $parcel) {
        if (($parcel['status'] ?? '') === 'returned') {
            continue;
        }

        $delivered_at = isset($parcel['delivered_at']) ? (int) $parcel['delivered_at'] : 0;

        if ($delivered_at > 0) {
            $arrived++;
            $last = max($last, $delivered_at);
        } else {
            $held_back = true;
        }
    }

    foreach ($lines as $line) {
        if (!empty($line['show_shipped_quantity']) && (int) $line['quantity'] > (int) $line['shipped_quantity']) {
            $held_back = true;
        }
    }

    if (pg_shipment_parcels_returned($parcels)) {
        $held_back = false;
    }

    // Announced as delivered: a parcel sent since is not waited for.
    if ((int) ($address['told'] ?? 0) > 0) {
        return array(
            'shipped'   => true,
            'arrived'   => $arrived,
            'last'      => (int) $address['told'],
            'held_back' => false,
            'waits'     => false,
        );
    }

    return array(
        'shipped'   => $shipped,
        'arrived'   => $arrived,
        'last'      => $last,
        'held_back' => $held_back,
        'waits'     => ($held_back || empty($parcels))
            && !pg_shipment_estimate_passed((string) ($address['delivery_date'] ?? ''), $parcels),
    );
}

/**
 * Whether the carrier is bringing back, or brought back, every parcel of an
 * address. Pure.
 *
 * @param  array $parcels rows with status
 * @return bool false without a parcel
 */
function pg_shipment_parcels_returned($parcels)
{
    foreach ((array) $parcels as $parcel) {
        if (($parcel['status'] ?? '') !== 'returned') {
            return false;
        }
    }

    return !empty($parcels);
}

/**
 * The line under the order view timeline's Estimated delivery step once a
 * part of the order has arrived: how many of its parcels did. The Delivered
 * step says it too when the others went back to the sender.
 *
 * @param  array  $delivered pg_shipment_timeline_steps()['delivered']
 * @return string '' before the first parcel arrives and once all of them did
 */
function pg_shipment_delivered_note($delivered)
{
    $arrived = isset($delivered['arrived']) ? (int) $delivered['arrived'] : 0;
    $parcels = isset($delivered['parcels']) ? (int) $delivered['parcels'] : 0;

    if ($arrived < 1 || (empty($delivered['estimate']) && $arrived >= $parcels)) {
        return '';
    }
    if ($arrived >= $parcels) {
        return lang(array('string' => '{var:1} of {var:2} parcels delivered, the rest is still to be shipped', 'vars' => array($arrived, $parcels)));
    }

    return lang(array('string' => '{var:1} of {var:2} parcels delivered', 'vars' => array($arrived, $parcels)));
}

/**
 * The shipping addresses on the customer's printed invoice
 * (order_invoice_print.php). An order sent to one address prints it under
 * "Shipping Address", and its parcel numbers below the totals. With several,
 * every address is printed under its own number with its own parcels, and
 * line_label is what a line prints to say where it goes: the number tells two
 * people with one name apart. Pure.
 *
 * @param array $ship_tos rows with id, first_name, last_name, company,
 *                        address_1, address_2, district, city, state,
 *                        zip_code, country, phone_number
 * @param array $parcels  rows with ship_to_id, number
 * @return array addresses => id => {heading, line_label, lines, parcels};
 *               parcels => the numbers printed with no address
 */
function pg_order_print_addresses(array $ship_tos, array $parcels)
{
    $several = (count($ship_tos) > 1);
    $addresses = array();
    $loose = array();

    foreach (array_values($ship_tos) as $index => $ship_to) {
        $name = pg_person_name($ship_to['first_name'] ?? '', $ship_to['last_name'] ?? '', $ship_to['country'] ?? '');
        $heading = lang('Shipping Address') . ($several ? ' ' . ($index + 1) : '');

        $addresses[(int) $ship_to['id']] = array(
            'heading'    => $heading,
            'line_label' => $several ? $heading . (($name !== '') ? ': ' . $name : '') : '',
            'lines'      => array_merge(
                pg_address_lines(array('name' => $name, 'country_label' => pg_order_view_country($ship_to['country'] ?? '')) + $ship_to),
                array_filter(array((string) ($ship_to['phone_number'] ?? '')), 'strlen')
            ),
            'parcels'    => array(),
        );
    }

    foreach ($parcels as $parcel) {
        $number = trim((string) ($parcel['number'] ?? ''));
        $ship_to_id = (int) ($parcel['ship_to_id'] ?? 0);

        if ($number === '') {
            continue;
        }

        if ($several && isset($addresses[$ship_to_id])) {
            $addresses[$ship_to_id]['parcels'][] = $number;
        } else {
            $loose[] = $number;
        }
    }

    return array('addresses' => $addresses, 'parcels' => $loose);
}

/**
 * Why a tracking number cannot be stored, as far as its text goes, or ''.
 * The order screen keeps an address's numbers in one comma-separated field
 * and splits it again on save, so a number with a comma in it would show as
 * two parcels there and be replaced by them on the next save.
 *
 * @param  string $number trimmed
 * @return string
 */
function pg_tracking_number_refusal($number)
{
    if (strpos((string) $number, ',') !== false) {
        return lang('A tracking number cannot contain a comma.');
    }

    return '';
}

// The longest period the shipping report draws, in days: one column a day.
if (!defined('PG_SHIPPING_REPORT_MAX_DAYS')) {
    define('PG_SHIPPING_REPORT_MAX_DAYS', 93);
}

/**
 * The period the shipping report shows. The address's dates are taken as a
 * pair (a date it leaves out comes from the session): an impossible date or
 * an end before the start leaves the session's period as it is, so a
 * hand-typed or shared address cannot store a period the report cannot draw.
 * A broken stored period, or none, gives two weeks from today; a period
 * longer than PG_SHIPPING_REPORT_MAX_DAYS is cut at that length.
 *
 * @param  string|null $given_start  YYYY-MM-DD from the address, null if absent
 * @param  string|null $given_end
 * @param  string|null $stored_start the session's period
 * @param  string|null $stored_end
 * @param  string      $today        YYYY-MM-DD
 * @return string[] array(start, end)
 */
function pg_shipping_report_period($given_start, $given_end, $stored_start, $stored_end, $today)
{
    $valid = function ($date) {
        return is_string($date)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    };

    $fit = function ($start, $end) use ($valid) {
        if (!$valid($start) || !$valid($end) || ($end < $start)) {
            return null;
        }

        $last = gmdate('Y-m-d', strtotime($start . ' 00:00:00 UTC') + (PG_SHIPPING_REPORT_MAX_DAYS - 1) * 86400);

        return array($start, ($end > $last) ? $last : $end);
    };

    if (($given_start !== null) || ($given_end !== null)) {
        $period = $fit(($given_start !== null) ? $given_start : $stored_start, ($given_end !== null) ? $given_end : $stored_end);

        if ($period !== null) {
            return $period;
        }
    }

    $period = $fit($stored_start, $stored_end);

    if ($period !== null) {
        return $period;
    }

    return array($today, gmdate('Y-m-d', strtotime($today . ' 00:00:00 UTC') + 13 * 86400));
}

/**
 * The first and last day the shipping report's "Before", "After" and "Total"
 * heading links open in the orders list: the earliest and latest ship date
 * the report counted, and at least the day before the period and the day
 * after it, so each link's range runs forward. Bound at fixed years (2000 and
 * 2030), a line shipping later was counted under "After" and "Total" while
 * the list the heading opened left its order out. Pure.
 *
 * @param array  $order_items rows with 'ship_date' (YYYY-MM-DD)
 * @param string $start_date  the period's first day, YYYY-MM-DD
 * @param string $end_date    the period's last day, YYYY-MM-DD
 * @return string[] array(first, last), YYYY-MM-DD
 */
function pg_shipping_report_link_bounds(array $order_items, $start_date, $end_date)
{
    $first = gmdate('Y-m-d', strtotime($start_date . ' 00:00:00 UTC') - 86400);
    $last = gmdate('Y-m-d', strtotime($end_date . ' 00:00:00 UTC') + 86400);

    foreach ($order_items as $order_item) {
        $date = (string) ($order_item['ship_date'] ?? '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ($date === '0000-00-00')) {
            continue;
        }

        if ($date < $first) {
            $first = $date;
        }

        if ($date > $last) {
            $last = $date;
        }
    }

    return array($first, $last);
}

/**
 * The shipping report's product rows in the order the table lists them:
 * most units first, equal totals in the order they came (the query reads
 * them by product name). rsort() on the rows compared them field by field,
 * so equal totals fell to the name and came Z to A. Pure; the sort holds
 * ties on PHP 7, whose usort() is not stable.
 *
 * @param array $products rows with 'total'
 * @return array the rows, re-keyed from 0
 */
function pg_shipping_report_sort_products(array $products)
{
    $rows = array();
    $index = 0;

    foreach ($products as $product) {
        $rows[] = array('index' => $index++, 'product' => $product);
    }

    usort($rows, function ($a, $b) {
        $difference = (float) ($b['product']['total'] ?? 0) - (float) ($a['product']['total'] ?? 0);

        if ($difference != 0) {
            return ($difference > 0) ? 1 : -1;
        }

        return $a['index'] - $b['index'];
    });

    $sorted = array();

    foreach ($rows as $row) {
        $sorted[] = $row['product'];
    }

    return $sorted;
}

/**
 * A day of the shipping report as its column heading and chart name show
 * it, from the site's date pattern without the year (pg_date_pattern()), so
 * the order and the language's punctuation match the period text beside the
 * table: "Fri" / "13 Nov" (month-day "Nov 13"), German "Fr." / "18. Dez.".
 *
 * @param string      $date      YYYY-MM-DD
 * @param bool        $month_day the site writes the month before the day
 * @param string|null $language  a software language code; the active one when null
 * @return string[] array(weekday, day and month, both as one name), plain text
 */
function pg_shipping_report_day_name($date, $month_day, $language = null)
{
    $time = strtotime($date . ' 12:00:00');
    $date_format = $month_day ? 'month_day' : 'day_month';
    $full_pattern = pg_date_pattern('short', $date_format, false, $language);
    $day_pattern = pg_date_pattern('plain', $date_format, false, $language);

    // The weekday is what the short pattern writes before the day and
    // month, without the comma that joins them ("D., " gives "D.").
    $weekday_pattern = rtrim(substr($full_pattern, 0, strlen($full_pattern) - strlen($day_pattern)), ', ');

    $names = array(
        'D' => lang(date('D', $time)),
        'M' => pg_short_month_names()[date('M', $time)],
        'j' => date('j', $time),
    );

    return array(
        strtr($weekday_pattern, $names),
        strtr($day_pattern, $names),
        strtr($full_pattern, $names),
    );
}

/**
 * Whether a recipient's address typed on a shipping step may be copied into
 * the signed-in customer's address book: the fields the address book screen
 * requires (update_address_book.php) are all filled, the state and the zip
 * code when the country asks for them. A refused or half-typed step (the
 * express order saves its recipients on every update, before any field is
 * required) then never overwrites a saved address with a broken one, nor
 * with one whose end would be cut (pg_address_text_field()). Pure.
 *
 * @param array $values         first_name, last_name, address_1, city, state,
 *                              zip_code, country as posted
 * @param bool  $state_required the country has states
 * @param bool  $zip_required   the country requires a zip code
 * @return bool
 */
function pg_address_book_writable(array $values, $state_required, $zip_required)
{
    $required = array('first_name', 'last_name', 'address_1', 'city', 'country');

    if ($state_required) {
        $required[] = 'state';
    }

    if ($zip_required) {
        $required[] = 'zip_code';
    }

    foreach ($required as $field) {
        $value = $values[$field] ?? '';

        if (!is_scalar($value) || (trim((string) $value) === '')) {
            return false;
        }

        $length = pg_address_text_field($field);

        if (($length !== null) && (mb_strlen((string) $value) > $length[0])) {
            return false;
        }
    }

    return true;
}

/**
 * Whether the address book is left as it is after a shipping step: the
 * customer's own recipient ("myself" in some language) carries the name of
 * somebody else, that is a present sent without choosing a recipient, whose
 * address must not become the customer's own. The name is compared with the
 * saved entry's, or, when there is no entry yet, with the account's own. A
 * part the entry leaves empty differs from nothing, and an account without a
 * full name decides nothing. Case, blanks at the ends and the Turkish İ, I
 * and ı do not count. An entry under another recipient's name is always
 * written. Pure.
 *
 * @param string     $ship_to_name the order's recipient
 * @param array      $typed        first_name, last_name as posted
 * @param array|null $entry        first_name, last_name of the saved entry; null when none
 * @param array|null $account      first_name, last_name of the account's contact
 * @return bool
 */
function pg_address_book_own_left($ship_to_name, $typed, $entry, $account)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

    if (!pg_own_recipient_is($ship_to_name)) {
        return false;
    }

    $has_entry = is_array($entry);
    $known = $has_entry ? $entry : $account;
    $differs = false;

    foreach (array('first_name', 'last_name') as $field) {
        $own = pg_list_search_fold(trim((string) ($known[$field] ?? '')));
        $given = pg_list_search_fold(trim((string) ($typed[$field] ?? '')));

        if ($own === '') {
            if (!$has_entry) {
                return false;
            }

            continue;
        }

        if (($given !== '') && ($given !== $own)) {
            $differs = true;
        }
    }

    return $differs;
}

/**
 * Whether an order's own recipient carries a present's address, so its
 * shipping form shows that address again and not the customer's saved one:
 * posted a second time, the saved one would send the present to the
 * customer's own home. An address that came with a cart opened through its
 * link was typed by whoever built the cart and does not count. Pure.
 *
 * @param array      $cart    $_SESSION['ecommerce']: order_id, link_addresses
 * @param array|null $ship_to ship_tos row
 * @param array      $saved   address_book row of the same recipient
 * @return bool
 */
function pg_ship_to_present_stands($cart, $ship_to, $saved)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

    $print = pg_guest_address_print($ship_to);

    if ($print === '') {
        return false;
    }

    $link = $cart['link_addresses'] ?? null;

    if (
        is_array($link)
        && ((int) ($link['order_id'] ?? 0) === (int) $ship_to['order_id'])
        && ($print === (string) ($link['recipients'][(int) $ship_to['id']] ?? ''))
    ) {
        return false;
    }

    return pg_address_book_own_left((string) $ship_to['ship_to_name'], $ship_to, $saved, null);
}

/**
 * The first and last name of the signed-in customer's contact, null when the
 * account has none.
 *
 * @return array|null
 */
function pg_address_book_account_name()
{
    $contact_id = defined('USER_CONTACT_ID') ? (int) USER_CONTACT_ID : 0;
    $name = ($contact_id > 0) ? db_item("SELECT first_name, last_name FROM contacts WHERE id = '" . $contact_id . "'") : null;

    return is_array($name) ? $name : null;
}
