<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The store's lookup lists: arrival dates with their shipping cut-offs,
 * ship date adjustments, verified shipping addresses and referral
 * sources. One write path the create and edit screens and the external
 * API (/store/arrival-dates, /store/ship-date-adjustments,
 * /store/verified-addresses, /store/referral-sources) share, so a row
 * written from either place is written the same way.
 *
 * The callers check the values first with the form helpers
 * (includes/forms/*_form.php); nothing here checks who is asking: the
 * screens gate on validate_ecommerce_access(), the API on store:write.
 * Every function returns 0/false when a query failed.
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
 * Creates (id 0) or updates an arrival date. One made the default takes
 * the switch off every other one: checkout selects one arrival date.
 *
 * @param int   $arrival_date_id 0 to create
 * @param array $values the twelve values of pg_arrival_date_form_values():
 *                      name, description, code, arrival_date, status,
 *                      start_date, end_date, default_selected, sort_order,
 *                      custom, custom_maximum_arrival_date, user
 * @return int the arrival date's id, 0 when a query failed
 */
function pg_store_arrival_date_save($arrival_date_id, $values)
{
    $arrival_date_id = (int) $arrival_date_id;
    $values = array_values($values);

    if ($arrival_date_id > 0) {
        $result = db_q("UPDATE arrival_dates SET
                name = ?,
                description = ?,
                code = ?,
                arrival_date = ?,
                status = ?,
                start_date = ?,
                end_date = ?,
                default_selected = ?,
                sort_order = ?,
                custom = ?,
                custom_maximum_arrival_date = ?,
                user = ?,
                timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", array_merge($values, array($arrival_date_id)));
    } else {
        $result = db_q("INSERT INTO arrival_dates (name, description, code, arrival_date, status, start_date, end_date, default_selected, sort_order, custom, custom_maximum_arrival_date, user, timestamp)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP())", $values);

        $arrival_date_id = $result ? (int) mysqli_insert_id(db::$con) : 0;
    }

    if (!$result || ($arrival_date_id <= 0)) {
        return 0;
    }

    if ((string) $values[7] === '1') {
        if (!db_q("UPDATE arrival_dates SET default_selected = 0 WHERE id != ?", array($arrival_date_id))) {
            return 0;
        }
    }

    return $arrival_date_id;
}

/**
 * Replaces the shipping cut-offs of an arrival date.
 *
 * @param int   $arrival_date_id
 * @param array $cutoffs list of array(shipping method id, 'Y-m-d H:i:s'),
 *                       checked by the caller (pg_arrival_date_form_cutoff())
 * @return bool
 */
function pg_store_arrival_date_cutoffs_save($arrival_date_id, $cutoffs)
{
    if (!db_q("DELETE FROM shipping_cutoffs WHERE arrival_date_id = ?", array((int) $arrival_date_id))) {
        return false;
    }

    foreach ($cutoffs as $cutoff) {
        if (!db_q("INSERT INTO shipping_cutoffs (arrival_date_id, shipping_method_id, date_and_time) VALUES (?, ?, ?)", array((int) $arrival_date_id, (int) $cutoff[0], (string) $cutoff[1]))) {
            return false;
        }
    }

    return true;
}

/**
 * Deletes an arrival date with its shipping cut-offs. Orders keep the
 * arrival date they were placed with.
 *
 * @param int $arrival_date_id
 * @return bool
 */
function pg_store_arrival_date_delete($arrival_date_id)
{
    $arrival_date_id = (int) $arrival_date_id;

    return db_q("DELETE FROM shipping_cutoffs WHERE arrival_date_id = ?", array($arrival_date_id))
        && db_q("DELETE FROM arrival_dates WHERE id = ?", array($arrival_date_id));
}

/**
 * The query for the shipping cut-off of a requested arrival day and a
 * shipping method: the latest cut-off of an arrival date on that day the
 * checkout offers (pg_arrival_dates_offered_sql()). A disabled, ended or
 * not yet started arrival date's cut-off does not count. '' when the day
 * is not a real 'Y-m-d' (At once is 0000-00-00). Pure.
 *
 * @param string $arrival_date       'Y-m-d'
 * @param mixed  $shipping_method_id
 * @param string $end_of_day_time    ECOMMERCE_END_OF_DAY_TIME
 * @return string
 */
function pg_arrival_date_cutoff_sql($arrival_date, $shipping_method_id, $end_of_day_time)
{
    $arrival_date = is_scalar($arrival_date) ? (string) $arrival_date : '';

    if (
        (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $arrival_date, $parts) !== 1)
        || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
    ) {
        return '';
    }

    return "SELECT MAX(shipping_cutoffs.date_and_time)
        FROM shipping_cutoffs
        INNER JOIN arrival_dates ON shipping_cutoffs.arrival_date_id = arrival_dates.id
        WHERE
            (arrival_dates.arrival_date = '" . $arrival_date . "')
            AND (shipping_cutoffs.shipping_method_id = '" . (int) $shipping_method_id . "')
            AND " . pg_arrival_dates_offered_sql($end_of_day_time);
}

/**
 * The shipping cut-off ('Y-m-d H:i:s') of a requested arrival day and a
 * shipping method, '' when there is none (pg_arrival_date_cutoff_sql()).
 *
 * @param string $arrival_date 'Y-m-d'
 * @param mixed  $shipping_method_id
 * @return string
 */
function pg_arrival_date_cutoff($arrival_date, $shipping_method_id)
{
    $sql = pg_arrival_date_cutoff_sql($arrival_date, $shipping_method_id, defined('ECOMMERCE_END_OF_DAY_TIME') ? ECOMMERCE_END_OF_DAY_TIME : '');

    return ($sql === '') ? '' : (string) db_value($sql);
}

/**
 * Creates (id 0) or updates a ship date adjustment.
 *
 * @param int    $adjustment_id 0 to create
 * @param string $zip_code_prefix three characters
 * @param int    $shipping_method_id
 * @param int    $adjustment signed days, negative for earlier
 * @param int    $user_id
 * @return int the adjustment's id, 0 when a query failed
 */
function pg_store_ship_date_adjustment_save($adjustment_id, $zip_code_prefix, $shipping_method_id, $adjustment, $user_id)
{
    $adjustment_id = (int) $adjustment_id;
    $row = array((string) $zip_code_prefix, (int) $shipping_method_id, (int) $adjustment, (int) $user_id);

    if ($adjustment_id > 0) {
        $row[] = $adjustment_id;

        return db_q("UPDATE ship_date_adjustments SET
                zip_code_prefix = ?,
                shipping_method_id = ?,
                adjustment = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", $row) ? $adjustment_id : 0;
    }

    $row[] = (int) $user_id;

    if (!db_q("INSERT INTO ship_date_adjustments (zip_code_prefix, shipping_method_id, adjustment, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())", $row)) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * @param int $adjustment_id
 * @return bool
 */
function pg_store_ship_date_adjustment_delete($adjustment_id)
{
    return (bool) db_q("DELETE FROM ship_date_adjustments WHERE id = ?", array((int) $adjustment_id));
}

/**
 * Creates (id 0) or updates a verified shipping address.
 *
 * @param int   $address_id 0 to create
 * @param array $values company, address_1, address_2, city, state_id,
 *                      zip_code (pg_verified_shipping_address_form_values())
 * @param int   $user_id
 * @return int the address's id, 0 when a query failed
 */
function pg_store_verified_address_save($address_id, $values, $user_id)
{
    $address_id = (int) $address_id;
    $columns = array('company', 'address_1', 'address_2', 'city', 'state_id', 'zip_code');
    $row = array();

    foreach ($columns as $column) {
        $row[] = ($column === 'state_id') ? (int) ($values[$column] ?? 0) : (string) ($values[$column] ?? '');
    }

    $row[] = (int) $user_id;

    if ($address_id > 0) {
        $row[] = $address_id;

        return db_q("UPDATE verified_shipping_addresses SET
                company = ?,
                address_1 = ?,
                address_2 = ?,
                city = ?,
                state_id = ?,
                zip_code = ?,
                last_modified_user_id = ?,
                last_modified_timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", $row) ? $address_id : 0;
    }

    $row[] = (int) $user_id;

    if (!db_q("INSERT INTO verified_shipping_addresses (company, address_1, address_2, city, state_id, zip_code, created_user_id, created_timestamp, last_modified_user_id, last_modified_timestamp)
        VALUES (?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())", $row)) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * @param int $address_id
 * @return bool
 */
function pg_store_verified_address_delete($address_id)
{
    return (bool) db_q("DELETE FROM verified_shipping_addresses WHERE id = ?", array((int) $address_id));
}

/**
 * The name and code of every referral source but one, as
 * pg_referral_source_form_error() compares them.
 *
 * @param int|null $except_id the source being edited, null on create
 * @return array|false rows with name and code, false when the query failed
 */
function pg_store_referral_source_others($except_id)
{
    $result = ($except_id === null)
        ? db_q("SELECT name, code FROM referral_sources")
        : db_q("SELECT name, code FROM referral_sources WHERE id <> ?", array((int) $except_id));

    if (!$result) {
        return false;
    }

    $others = array();

    while ($other = mysqli_fetch_assoc($result)) {
        $others[] = $other;
    }

    return $others;
}

/**
 * Creates (id 0) or updates a referral source.
 *
 * @param int   $source_id 0 to create
 * @param array $values name, code, sort_order (pg_referral_source_form_values()),
 *                      checked by pg_referral_source_form_error()
 * @param int   $user_id
 * @return int the source's id, 0 when a query failed
 */
function pg_store_referral_source_save($source_id, $values, $user_id)
{
    $source_id = (int) $source_id;
    $row = array((string) $values['name'], (string) $values['code'], (int) $values['sort_order'], (int) $user_id);

    if ($source_id > 0) {
        $row[] = $source_id;

        return db_q("UPDATE referral_sources SET
                name = ?,
                code = ?,
                sort_order = ?,
                user = ?,
                timestamp = UNIX_TIMESTAMP()
            WHERE id = ?", $row) ? $source_id : 0;
    }

    if (!db_q("INSERT INTO referral_sources (name, code, sort_order, user, timestamp) VALUES (?, ?, ?, ?, UNIX_TIMESTAMP())", $row)) {
        return 0;
    }

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Deletes a referral source. Contacts and orders keep the code they were
 * written with.
 *
 * @param int $source_id
 * @return bool
 */
function pg_store_referral_source_delete($source_id)
{
    return (bool) db_q("DELETE FROM referral_sources WHERE id = ?", array((int) $source_id));
}

/**
 * The product row of the Shipping Report an ordered line belongs to: the
 * product as it is named now, or, once it is deleted, the name the order
 * kept. The line of a deleted product still has to be made and sent. Pure.
 *
 * @param array $line product_id and product_name of order_items, and of the
 *                    products row live_product_id (null when deleted), name
 *                    and short_description
 * @return array 'key' what the lines are summed by, 'id' 0 without a product
 *               to open, 'name', 'short_description'
 */
function pg_shipping_report_line_product(array $line)
{
    $id = (int) ($line['live_product_id'] ?? 0);

    if ($id > 0) {
        return array('key' => (string) $id, 'id' => $id, 'name' => (string) $line['name'], 'short_description' => (string) $line['short_description']);
    }

    $name = (string) ($line['product_name'] ?? '');

    return array('key' => (int) ($line['product_id'] ?? 0) . ':' . $name, 'id' => 0, 'name' => $name, 'short_description' => '');
}

/**
 * The column of the Shipping Report a line's units stand in. An address
 * without a ship date (its shipping method gives none, or nobody typed one)
 * is "no_date", never "before". Pure.
 *
 * @param string|null $ship_date  the address's ship date, YYYY-MM-DD
 * @param string      $start_date the period's first day, YYYY-MM-DD
 * @param string      $end_date   the period's last day, YYYY-MM-DD
 * @return string 'no_date', 'before', the day itself or 'after'
 */
function pg_shipping_report_column($ship_date, $start_date, $end_date)
{
    $ship_date = (string) $ship_date;

    if (($ship_date === '') || ($ship_date === '0000-00-00')) {
        return 'no_date';
    }

    if ($ship_date < $start_date) {
        return 'before';
    }

    return ($ship_date > $end_date) ? 'after' : $ship_date;
}

/**
 * The first and last order date of the lines the Shipping Report counts under
 * "No date": the period its heading opens All Orders with.
 *
 * @param array $order_items rows with order_date (Unix time) and ship_date; a
 *                           row that sums several lines has the latest of
 *                           their order dates in last_order_date
 * @return string[]|null array(first, last), YYYY-MM-DD; null without one
 */
function pg_shipping_report_no_date_bounds(array $order_items)
{
    $times = array();

    foreach ($order_items as $order_item) {
        if (pg_shipping_report_column($order_item['ship_date'] ?? '', '', '') === 'no_date') {
            $times[] = (int) $order_item['order_date'];
            $times[] = (int) ($order_item['last_order_date'] ?? $order_item['order_date']);
        }
    }

    return $times ? array(date('Y-m-d', min($times)), date('Y-m-d', max($times))) : null;
}

/**
 * The Shipping Report's rows and its Grand Total row: the units of each
 * product by column (pg_shipping_report_column()) and in all. Each line
 * counts once, so the columns always add up to the total. Pure.
 *
 * @param array  $order_items rows with quantity, shipped_quantity,
 *                            units_to_send (the ordered units less those sent
 *                            when not given), ship_date and what
 *                            pg_shipping_report_line_product() reads; a row
 *                            that sums the lines of the status has their
 *                            units in place of the three
 * @param array  $dates       the period's dates (YYYY-MM-DD), in order
 * @param string $status      'unshipped' (units still to send), 'shipped'
 *                            (units sent) or 'any' (both; units refunded
 *                            before they were sent are neither)
 * @return array array(products by key, totals); no line gives two empty arrays
 */
function pg_shipping_report_count(array $order_items, array $dates, $status)
{
    if (count($order_items) == 0) {
        return array(array(), array());
    }

    $columns = array_merge(array('no_date', 'before'), array_values($dates), array('after', 'total'));
    $totals = array_fill_keys($columns, 0);
    $products = array();

    foreach ($order_items as $order_item) {
        // A deleted product's lines are counted under the name the order kept.
        $line_product = pg_shipping_report_line_product($order_item);
        $key = $line_product['key'];

        if (!isset($products[$key])) {
            $products[$key] = array(
                'name' => $line_product['name'],
                'id' => $line_product['id'],
                'short_description' => $line_product['short_description'],
            ) + array_fill_keys($columns, 0);
        }

        $shipped = $order_item['shipped_quantity'] ?? 0;
        $to_send = $order_item['units_to_send'] ?? max(0, ($order_item['quantity'] ?? 0) - $shipped);

        if (isset($order_item['units'])) {
            $quantity = (int) $order_item['units'];
        } else if ($status === 'unshipped') {
            $quantity = $to_send;
        } else if ($status === 'shipped') {
            $quantity = $shipped;
        } else {
            $quantity = $shipped + $to_send;
        }

        foreach (array(pg_shipping_report_column($order_item['ship_date'] ?? '', reset($dates), end($dates)), 'total') as $column) {
            $products[$key][$column] += $quantity;
            $totals[$column] += $quantity;
        }
    }

    return array($products, $totals);
}
