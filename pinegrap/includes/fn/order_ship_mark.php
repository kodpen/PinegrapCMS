<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Mark as shipped" for one address of an order (View Order's shipment card)
 * and whether the customer gets the shipping e-mail, which the card and the
 * confirmation of "Mark Shipped Selected" (All Orders) both say. The mark
 * writes what the bulk action writes (includes/fn/shipping_import.php), with
 * the tracking numbers typed on the card, through update_order().
 *
 * Loaded by view_order.php and view_orders.php, not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php');

/**
 * Whether create_auto_email_campaigns() sends a profile on an order's
 * shipment: enabled, for every order (action item 0), and plain text or an
 * HTML page that still exists (a profile whose page is gone is skipped
 * there). Pure.
 *
 * @param  array $profile email_campaign_profiles row: enabled,
 *                        action_item_id, format, page_name (null when the
 *                        page row is gone)
 * @return bool
 */
function pg_order_shipped_mail_profile_sends($profile)
{
    $profile = (array) $profile;

    if ((string) ($profile['enabled'] ?? '') !== '1' || (int) ($profile['action_item_id'] ?? 0) !== 0) {
        return false;
    }

    return (($profile['format'] ?? '') === 'plain_text') || (($profile['page_name'] ?? null) !== null);
}

/**
 * What a shipment mark does for the customer's e-mail: 'ready' when a
 * profile sends it, 'flow' when none does but the shipping profile became a
 * flow (the flow decides, so the screen promises nothing and warns of
 * nothing), else 'none'. Pure.
 *
 * @param  array $profiles  order_shipped profile rows: id, enabled,
 *                          action_item_id, format, page_name
 * @param  int[] $converted pg_profile_flow_converted(): profile id => flow id
 * @return string 'ready', 'flow' or 'none'
 */
function pg_order_shipped_mail_status_of($profiles, $converted)
{
    $flow = false;

    foreach ((array) $profiles as $profile) {
        if (pg_order_shipped_mail_profile_sends($profile)) {
            return 'ready';
        }

        if (isset(((array) $converted)[(int) ($profile['id'] ?? 0)])) {
            $flow = true;
        }
    }

    return $flow ? 'flow' : 'none';
}

/**
 * pg_order_shipped_mail_status_of() for this site; read once a request.
 *
 * @return string 'ready', 'flow' or 'none'
 */
function pg_order_shipped_mail_status()
{
    static $status = null;

    if ($status === null) {
        $profiles = db_items(
            "SELECT
                email_campaign_profiles.id,
                email_campaign_profiles.enabled,
                email_campaign_profiles.action_item_id,
                email_campaign_profiles.format,
                page.page_name
            FROM email_campaign_profiles
            LEFT JOIN page ON email_campaign_profiles.page_id = page.page_id
            WHERE email_campaign_profiles.action = 'order_shipped'");

        $converted = array();

        if (is_array($profiles) && $profiles) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
            $converted = pg_profile_flow_converted();
        }

        $status = pg_order_shipped_mail_status_of(is_array($profiles) ? $profiles : array(), $converted);
    }

    return $status;
}

/**
 * Whether an enabled "Order Shipped" automatic e-mail would be sent when an
 * order is marked shipped.
 *
 * @return bool
 */
function pg_order_shipped_mail_ready()
{
    return pg_order_shipped_mail_status() === 'ready';
}

/**
 * The line under "Mark as shipped": who gets the shipping e-mail, or the
 * warning with "Set it up"; '' when the screen says nothing (a flow sends
 * it, a marketplace tells its buyer, or the order has no address to mail).
 * Pure but for lang().
 *
 * @param  string $status  pg_order_shipped_mail_status()
 * @param  bool   $mails   pg_order_cancellation_mails_customer() of the order
 * @param  string $address the address the e-mail goes to
 * @return string HTML
 */
function pg_order_ship_mark_mail_line($status, $mails, $address)
{
    if (!$mails || ($status === 'flow')) {
        return '';
    }

    if ($status !== 'ready') {
        return pg_order_ship_mark_mail_warning();
    }

    $address = trim((string) $address);

    if ($address === '') {
        return '';
    }

    return '<p class="form-text fg-secondary mb-0"><i class="bi bi-envelope me-1" aria-hidden="true"></i>'
        . h(lang('The customer gets the shipping e-mail.')) . ' <span class="pg-text-meta">' . h($address) . '</span></p>';
}

/**
 * The warning that no shipping e-mail is set up, with "Set it up". Pure but
 * for lang().
 *
 * @return string HTML
 */
function pg_order_ship_mark_mail_warning()
{
    return '<p class="form-text fg-emphasis-warning mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>'
        . h(lang('No shipping e-mail is set up: the customer will not be told.'))
        . ' <a href="view_email_campaign_profiles.php">' . h(lang('Set it up')) . '</a></p>';
}

/**
 * Whether one address of an order is offered "Mark as shipped": not on a
 * cancelled or incomplete order, not on an address whose customer was told
 * of a tracking number already (a second mark would mail again), and only
 * while the address still has a line to ship. Another address marked or
 * given a number first leaves this one offered. Pure.
 *
 * @param  string $status     orders.status
 * @param  int    $addresses  the order's ship_tos rows
 * @param  bool   $has_parcel pg_order_ship_mark_has_told() of the address
 * @param  array  $items      the address's order_items rows: quantity,
 *                            shipped_quantity
 * @return bool
 */
function pg_order_ship_mark_offered($status, $addresses, $has_parcel, $items)
{
    return pg_shipping_bulk_mark_skip((string) $status, (int) $addresses, (bool) $has_parcel, pg_shipping_bulk_mark_left($items)) === '';
}

/**
 * The tracking numbers typed in the card's field (comma separated, as the
 * chips field posts them), trimmed, blanks left out. Pure.
 *
 * @param  string $value
 * @return string[]
 */
function pg_order_ship_mark_numbers($value)
{
    $numbers = array();

    foreach (explode(',', (string) $value) as $number) {
        $number = trim($number);

        // Once each: the table's unique key reads case as the same parcel,
        // and a number listed twice was named twice in the shipped event
        // and the text message.
        if (($number !== '') && !isset($numbers[mb_strtolower($number)])) {
            $numbers[mb_strtolower($number)] = $number;
        }
    }

    return array_values($numbers);
}

/**
 * The numbers as update_order() takes them: a number already on the card
 * goes with the carrier chosen in its select (array number, carrier), as
 * Save sends it; a new one alone, so it takes the automatic carrier. Pure.
 *
 * @param  string[] $numbers pg_order_ship_mark_numbers()
 * @param  array    $chosen  lower-cased number => the select's value
 * @return array
 */
function pg_order_ship_mark_entries($numbers, $chosen)
{
    $entries = array();

    foreach ((array) $numbers as $number) {
        $key = mb_strtolower((string) $number);

        $entries[] = array_key_exists($key, (array) $chosen)
            ? array('number' => (string) $number, 'carrier' => (string) $chosen[$key])
            : (string) $number;
    }

    return $entries;
}

/**
 * Whether any of the parcels told the customer: a number that a carrier
 * label did not put there. A label is bought without a word to the
 * customer, so its address is still marked (and mailed) when it leaves. A
 * row with no source (before the column) counts as told. Pure.
 *
 * @param  array $rows shipping_tracking_numbers rows: number, source
 * @return bool
 */
function pg_order_ship_mark_told($rows)
{
    foreach ((array) $rows as $row) {
        if (trim((string) ($row['number'] ?? '')) === '') {
            continue;
        }

        if ((string) ($row['source'] ?? '') !== 'carrier') {
            return true;
        }
    }

    return false;
}

/**
 * pg_order_ship_mark_told() over an order's parcels, or over one address's.
 *
 * @param  int $order_id
 * @param  int $ship_to_id 0 for every address of the order
 * @return bool
 */
function pg_order_ship_mark_has_told($order_id, $ship_to_id = 0)
{
    $source = pg_shipment_rows_ready() ? 'source' : "'' AS source";

    $rows = db_items(
        "SELECT number, " . $source . " FROM shipping_tracking_numbers
        WHERE order_id = '" . (int) $order_id . "'"
        . (((int) $ship_to_id > 0) ? " AND ship_to_id = '" . (int) $ship_to_id . "'" : ''));

    return pg_order_ship_mark_told(is_array($rows) ? $rows : array());
}

/**
 * The update_order() recipient a mark sends: today's ship date and every
 * line shipped in full, as the bulk action sends, plus the typed numbers.
 * Pure.
 *
 * @param  array    $recipient ship_tos row: id, delivery_date
 * @param  array    $items     its order_items rows: id, quantity
 * @param  string   $today     Y-m-d
 * @param  string[] $numbers   pg_order_ship_mark_numbers()
 * @return array
 */
function pg_order_ship_mark_request($recipient, $items, $today, $numbers)
{
    $request = pg_shipping_bulk_mark_recipient($recipient, $items, $today);

    if ($numbers) {
        $request['tracking_numbers'] = array_values($numbers);
    }

    return $request;
}

/**
 * What a mark needs of one address, read from the database: the address,
 * its lines and whether it is offered. Null when the address is not the
 * order's.
 *
 * @param  int $order_id
 * @param  int $ship_to_id
 * @return array|null recipient, items, offered
 */
function pg_order_ship_mark_read($order_id, $ship_to_id)
{
    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;

    $status = db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");
    $recipient = db_item("SELECT id, ship_date, delivery_date FROM ship_tos WHERE id = '" . $ship_to_id . "' AND order_id = '" . $order_id . "'");

    if (($status === null) || ($status === false) || !is_array($recipient)) {
        return null;
    }

    $items = db_items(
        "SELECT id, quantity, shipped_quantity FROM order_items
        WHERE ship_to_id = '" . $ship_to_id . "' AND order_id = '" . $order_id . "'");
    $items = is_array($items) ? $items : array();
    $addresses = (int) db_value("SELECT COUNT(*) FROM ship_tos WHERE order_id = '" . $order_id . "'");

    return array(
        'recipient' => $recipient,
        'items'     => $items,
        'offered'   => pg_order_ship_mark_offered((string) $status, $addresses, pg_order_ship_mark_has_told($order_id, $ship_to_id), $items),
    );
}
