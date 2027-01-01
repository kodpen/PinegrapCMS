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
 * What the Send an e-mail boxes of a flow send the person an event is about:
 * the boxes to the record's person, or to an address read from the run, of a
 * flow that starts on that event. A box to an address typed out writes to
 * the shop's own people. Pure.
 *
 * @param  array|null $graph a flow's published graph
 * @param  string     $event e.g. order.shipped
 * @param  bool       $surely only the boxes that mail at every run
 *                            (pg_event_flow_box_sure())
 * @return int[] a page id for each box, 0 for one that sends a text
 */
function pg_event_flow_mail_pages($graph, $event, $surely = false)
{
    $starts = false;
    $pages = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $kind = (string) ($node['kind'] ?? '');
        $config = (array) ($node['config'] ?? array());

        if (($kind === 'event') && ((string) ($config['event'] ?? '') === (string) $event)) {
            $starts = true;
        }

        if (($kind === 'email') && (((string) ($config['recipient'] ?? '') === 'record_person') || (strpos((string) ($config['to'] ?? ''), '{{') !== false))
            && (!$surely || pg_event_flow_box_sure($graph, $event, $node))) {
            $pages[] = max(0, (int) ($config['page_id'] ?? 0));
        }
    }

    return $starts ? $pages : array();
}

/**
 * Whether an e-mail box mails the person at every run of the event: arrows
 * lead to it from the start alone, so that no box before it chooses a way,
 * waits or fails; the start has no filter and no event ends the run early;
 * the box goes to the record's person, not as marketing, which asks for
 * consent, and keeps no sending hours. An address read from the run may be
 * empty or somebody else's, so it is not sure. A Wait is none either: the
 * run can be stopped meanwhile. Pure.
 *
 * @param  array  $graph a flow's published graph
 * @param  string $event e.g. subscription.updated
 * @param  array  $box   the e-mail box, a node of the graph
 * @return bool
 */
function pg_event_flow_box_sure($graph, $event, $box)
{
    $config = (array) ($box['config'] ?? array());

    if (!empty($graph['leave']) || ((string) ($config['recipient'] ?? '') !== 'record_person')
        || ((string) ($config['purpose'] ?? '') === 'marketing') || !empty($config['hours']['on'])) {
        return false;
    }

    $starts = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $start = (array) ($node['config'] ?? array());

        if (((string) ($node['kind'] ?? '') === 'event') && ((string) ($start['event'] ?? '') === (string) $event)
            && empty($start['page_id']) && ((string) ($start['status'] ?? '') === '') && empty($start['channel_id'])) {
            $starts[(string) ($node['id'] ?? '')] = true;
        }
    }

    $led = false;

    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        // A return arrow is walked at the next pass, after the first mail.
        if (((string) ($edge['to'] ?? '') !== (string) ($box['id'] ?? '')) || isset($edge['back'])) {
            continue;
        }

        if (!isset($starts[(string) ($edge['from'] ?? '')])) {
            return false;
        }

        $led = true;
    }

    return $led;
}

/**
 * Whether a flow mails the person an event is about: one of its boxes to
 * them (pg_event_flow_mail_pages()) can send, a text or a page that is
 * there. A box whose page was deleted fails at every run. Pure.
 *
 * @param  array|null $graph a flow's published graph
 * @param  string     $event e.g. order.shipped
 * @param  array      $there ids of the boxes' pages that are there
 * @param  bool       $surely at every run (pg_event_flow_box_sure())
 * @return bool
 */
function pg_event_flow_mails_of($graph, $event, $there = array(), $surely = false)
{
    return (bool) array_intersect(pg_event_flow_mail_pages($graph, $event, $surely), array_merge(array(0), array_map('intval', $there)));
}

/**
 * Whether a live flow of this site mails the person an event is about
 * (pg_event_flow_mails_of()). A paused or deleted flow mails nobody, the one
 * a campaign profile became included; nor does a live one whose owner is
 * disabled or no longer on the staff, as its boxes do not run
 * (ws_flow_step_run()). The pages of all the flows are asked
 * for in one query, and only when no box sends a text.
 *
 * @param  string $event
 * @param  bool   $surely only a flow that mails at every run, for a caller
 *                        that sends its own mail where no flow does
 * @param  callable|null $of takes a flow's graph and returns the graph to
 *                        ask, null to leave the flow out; for a caller that
 *                        asks about one record of the event, such as a form
 * @return bool
 */
function pg_event_flow_mails($event, $surely = false, $of = null)
{
    if (!function_exists('pg_flows_enabled') || !pg_flows_enabled()) {
        return false;
    }

    $profiles = pg_schema_has('ws_profiles');
    $rows = db_items("SELECT v.graph FROM ws_flows f INNER JOIN ws_flow_versions v ON v.id = f.version_id
        INNER JOIN user u ON u.user_id = f.owner_id" . ($profiles ? " LEFT JOIN ws_profiles p ON p.user_id = u.user_id" : '') . "
        WHERE f.status = 'live' AND u.user_role < 3" . pg_user_enabled_sql('u') . ($profiles ? ' AND COALESCE(p.excluded, 0) = 0' : '') . "
            AND v.graph LIKE '%\"" . e($event) . "\"%'");

    $pages = array();

    foreach (is_array($rows) ? $rows : array() as $row) {
        $graph = json_decode((string) $row['graph'], true);
        $graph = ($of !== null) ? $of($graph) : $graph;

        if (pg_event_flow_mails_of($graph, $event, array(), $surely)) {
            return true;
        }

        $pages = array_merge($pages, pg_event_flow_mail_pages($graph, $event, $surely));
    }

    return $pages && db_values("SELECT page_id FROM page WHERE page_id IN (" . implode(', ', array_unique($pages)) . ")");
}

/**
 * What a shipment mark does for the customer's e-mail: 'ready' when a
 * profile sends it, 'flow' when none does but a live flow mails the
 * customer (the flow decides, so the screen promises nothing and warns of
 * nothing), else 'none'. Pure.
 *
 * @param  array $profiles   order_shipped profile rows: enabled,
 *                           action_item_id, format, page_name
 * @param  bool  $flow_mails pg_event_flow_mails()
 * @return string 'ready', 'flow' or 'none'
 */
function pg_order_shipped_mail_status_of($profiles, $flow_mails)
{
    foreach ((array) $profiles as $profile) {
        if (pg_order_shipped_mail_profile_sends($profile)) {
            return 'ready';
        }
    }

    return $flow_mails ? 'flow' : 'none';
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
                email_campaign_profiles.enabled,
                email_campaign_profiles.action_item_id,
                email_campaign_profiles.format,
                page.page_name
            FROM email_campaign_profiles
            LEFT JOIN page ON email_campaign_profiles.page_id = page.page_id
            WHERE email_campaign_profiles.action = 'order_shipped'");

        $status = pg_order_shipped_mail_status_of(is_array($profiles) ? $profiles : array(), pg_event_flow_mails('order.shipped'));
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
 * The address the shipping e-mail of an order goes to, as
 * create_auto_email_campaigns() picks it: the contact's, else the order's
 * billing address; '' for a customer without one, who gets no e-mail.
 *
 * @param  array $order orders row: id, contact_id, billing_email_address
 * @return string
 */
function pg_order_ship_mail_address($order)
{
    $contact_id = pg_contact_since_of('orders', (int) ($order['id'] ?? 0), (int) ($order['contact_id'] ?? 0));
    $address = ($contact_id > 0) ? (string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "'") : '';

    return ($address !== '') ? $address : pg_privacy_shown_address($order['billing_email_address'] ?? '');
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
 * @param  string $door    pg_mail_setup_door(), where "Set it up" leads
 * @return string HTML
 */
function pg_order_ship_mark_mail_line($status, $mails, $address, $door = 'view_email_campaign_profiles.php')
{
    if (!$mails || ($status === 'flow')) {
        return '';
    }

    if ($status !== 'ready') {
        return pg_order_ship_mark_mail_warning($door);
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
 * @param  string $door pg_mail_setup_door()
 * @return string HTML
 */
function pg_order_ship_mark_mail_warning($door)
{
    return '<p class="form-text fg-emphasis-warning mb-0"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>'
        . h(lang('No shipping e-mail is set up: the customer will not be told.'))
        . ' <a href="' . h($door) . '">' . h(lang('Set it up')) . '</a></p>';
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
 * Whether an address is not offered the mark only because all that is left of
 * it is not in the shop yet. Pure.
 *
 * @param  string $status     as pg_order_ship_mark_offered() takes them
 * @param  int    $addresses
 * @param  bool   $has_parcel
 * @param  array  $items
 * @return bool
 */
function pg_order_ship_mark_not_in($status, $addresses, $has_parcel, $items)
{
    $skip = pg_shipping_bulk_mark_skip((string) $status, (int) $addresses, (bool) $has_parcel, pg_shipping_bulk_mark_left($items));

    return pg_order_bulk_ship_refunded($skip, array($items), array()) === 'not_in';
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
 * pg_order_ship_mark_told() over parcels already read; also when every one of
 * them came back: they leave nothing to mark, the number they had is not told
 * as one on its way. Pure.
 *
 * @param  array $parcels rows of shipping_tracking_numbers: number, source, status
 * @return bool
 */
function pg_order_ship_mark_rows_told(array $parcels)
{
    return pg_order_ship_mark_told($parcels) || pg_shipment_parcels_returned($parcels);
}

/**
 * pg_order_ship_mark_told() over an order's parcels, or over one address's;
 * also when every one of them came back.
 *
 * @param  int $order_id
 * @param  int $ship_to_id 0 for every address of the order
 * @return bool
 */
function pg_order_ship_mark_has_told($order_id, $ship_to_id = 0)
{
    $source = pg_shipment_rows_ready() ? 'source, status' : "'' AS source";

    $rows = db_items(
        "SELECT number, " . $source . " FROM shipping_tracking_numbers
        WHERE order_id = '" . (int) $order_id . "'"
        . (((int) $ship_to_id > 0) ? " AND ship_to_id = '" . (int) $ship_to_id . "'" : ''));

    return pg_order_ship_mark_rows_told(is_array($rows) ? $rows : array());
}

/**
 * Whether a shipment reported for an address tells the store something it did
 * not have, the only report that mails the customer: a number the address
 * lacks, another carrier for one it has, or a bought label (told to nobody)
 * whose box counts lines only now. An address with no number at all has its
 * date and its carrier slot instead. Numbers compare as the tracking number
 * file's do. Pure.
 *
 * @param  array $entries         the numbers reported, plain or as rows of
 *                                number, carrier
 * @param  array $stored          the address's parcels before the report:
 *                                number, source, carrier (null where the
 *                                store keeps none)
 * @param  bool  $counts_more     the report raises a line's shipped quantity
 * @param  bool  $address_changed it changes the ship date, or names the
 *                                carrier of an address without one
 * @return bool
 */
function pg_order_ship_report_new($entries, $stored, $counts_more, $address_changed)
{
    $by_key = array();

    foreach ((array) $stored as $row) {
        $by_key[pg_shipment_number_key($row['number'] ?? '')] = $row;
    }

    unset($by_key['']);

    foreach ((array) $entries as $entry) {
        $key = pg_shipment_number_key(is_array($entry) ? $entry['number'] : $entry);

        if ($key === '') {
            continue;
        }

        if (!isset($by_key[$key])) {
            return true;
        }

        $row = $by_key[$key];

        if (is_array($entry) && isset($row['carrier'])
            && (mb_strtolower((string) $entry['carrier']) !== mb_strtolower((string) $row['carrier']))) {
            return true;
        }

        if ($counts_more && !pg_order_ship_mark_told(array($row))) {
            return true;
        }
    }

    return !$entries && $address_changed && !pg_order_ship_mark_told($stored);
}

/**
 * What an address has sent already, for the packer who opens it again: the
 * numbers the customer was told of (a label's own number is not one: it is
 * bought before the box is packed, pg_order_ship_mark_told()), and whether
 * every line still wanted is marked shipped. Null when nothing has left. Pure.
 *
 * @param  array $parcels shipping_tracking_numbers rows: number, source
 * @param  array $items   the address's order_items rows: quantity,
 *                        shipped_quantity, refunded (before sending)
 * @return array|null 'numbers' string[], 'full' bool
 */
function pg_order_sent_already($parcels, $items)
{
    $numbers = array();

    foreach ((array) $parcels as $row) {
        if (pg_order_ship_mark_told(array($row))) {
            $numbers[] = trim((string) $row['number']);
        }
    }

    $full = $items && !pg_shipping_bulk_mark_left($items) && (array_sum(array_column((array) $items, 'shipped_quantity')) > 0);

    return ($numbers || $full) ? array('numbers' => $numbers, 'full' => (bool) $full) : null;
}

/**
 * pg_order_sent_already() of one address, read from the database.
 *
 * @param  int $ship_to_id
 * @return array|null
 */
function pg_order_sent_already_read($ship_to_id)
{
    $source = pg_shipment_rows_ready() ? 'source' : "'' AS source";
    $parcels = db_items("SELECT number, " . $source . " FROM shipping_tracking_numbers WHERE ship_to_id = '" . (int) $ship_to_id . "' ORDER BY id");
    $items = db_items("SELECT id, quantity, shipped_quantity FROM order_items WHERE ship_to_id = '" . (int) $ship_to_id . "'" . pg_order_item_active_sql());

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');

    return pg_order_sent_already(is_array($parcels) ? $parcels : array(), pg_pack_items_refunded(is_array($items) ? $items : array(), $ship_to_id));
}

/**
 * The card Pack shows over an address that has already sent something; ''
 * when nothing has left. A warning, not a refusal: an order may leave in two
 * parcels. Pure but for lang().
 *
 * @param  array|null $sent pg_order_sent_already()
 * @return string HTML
 */
function pg_order_sent_already_html($sent)
{
    if (!$sent) {
        return '';
    }

    return '
        <section class="pg-kind-card pg-tone-rose mb-4" id="pack_sent" aria-labelledby="pack_sent_title">
            <div class="pg-kind-head">
                <span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-truck"></span></span>
                <h2 class="pg-kind-label mb-0" id="pack_sent_title">' . h($sent['full'] ? lang('This order was already sent') : lang('A parcel of this order was already sent')) . '</h2>
            </div>
            <div class="pg-kind-body text-break">
                ' . ($sent['numbers'] ? '<p class="pg-text-2 mb-1">' . h(lang('Tracking Number')) . ': ' . h(implode(', ', $sent['numbers'])) . '</p>' : '') . '
                <p class="pg-text-meta mb-0">' . h(lang('Pack it only if something is still to be sent.')) . '</p>
            </div>
        </section>';
}

/**
 * The update_order() recipient a mark sends: today's ship date and every
 * line shipped as far as it is in the shop, as the bulk action sends, plus
 * the typed numbers. A line whose shipped quantity was changed on the screen
 * is sent as typed: the rest of it is not in the box. Pure.
 *
 * @param  array    $recipient ship_tos row: id, delivery_date
 * @param  array    $items     its order_items rows: id, quantity
 * @param  string   $today     Y-m-d
 * @param  array    $numbers   tracking_numbers of pg_order_opened_tracking_request()
 * @param  array    $typed     items of pg_order_opened_shipped_request()
 * @return array
 */
function pg_order_ship_mark_request($recipient, $items, $today, $numbers, $typed = array())
{
    $request = pg_shipping_bulk_mark_recipient($recipient, $items, $today);
    // An emptied box names no quantity.
    $typed = array_filter(array_column($typed, 'shipped_quantity', 'id'), 'strlen');

    foreach ($request['items'] as $index => $item) {
        if (isset($typed[$item['id']])) {
            $request['items'][$index]['shipped_quantity'] = (int) $typed[$item['id']];
            unset($request['items'][$index]['waits']);
        }
    }

    if ($numbers) {
        $request['tracking_numbers'] = array_values($numbers);
    }

    return $request;
}

/**
 * What a mark reads of an order, for all of its addresses or for one.
 *
 * @param  int        $order_id
 * @param  int        $ship_to_id 0 for every address of the order
 * @param  array|null $units      the order's lines (pg_orders_units_to_send()),
 *                                for a screen that read them; null reads now
 * @return array|null status, addresses (how many the order has), recipients,
 *                    items and parcels (all three by ship_to id), packed
 *                    (ship_to id => true, those with a pack), units; null
 *                    when there is no such order
 */
function pg_order_ship_marks_read($order_id, $ship_to_id = 0, $units = null)
{
    $order_id = (int) $order_id;
    $status = db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");

    if (($status === null) || ($status === false)) {
        return null;
    }

    $of = ((int) $ship_to_id > 0) ? " AND ship_to_id = '" . (int) $ship_to_id . "'" : '';
    $read = array('status' => (string) $status, 'addresses' => 0, 'recipients' => array(), 'items' => array(), 'parcels' => array(), 'packed' => array(), 'units' => $units);

    foreach ((array) db_items("SELECT id, ship_date, delivery_date FROM ship_tos WHERE order_id = '" . $order_id . "'") as $recipient) {
        $read['recipients'][(int) $recipient['id']] = $recipient;
        $read['addresses']++;
    }

    foreach ((array) db_items(
        "SELECT id, quantity, shipped_quantity, show_shipped_quantity, ship_to_id FROM order_items
        WHERE order_id = '" . $order_id . "'" . $of) as $item) {
        $address = (int) $item['ship_to_id'];
        unset($item['ship_to_id']);
        $read['items'][$address][] = $item;
    }

    $source = pg_shipment_rows_ready() ? 'source, status' : "'' AS source";

    foreach ((array) db_items(
        "SELECT number, " . $source . ", ship_to_id FROM shipping_tracking_numbers
        WHERE order_id = '" . $order_id . "'" . $of) as $parcel) {
        $read['parcels'][(int) $parcel['ship_to_id']][] = $parcel;
    }

    if ($read['recipients'] && pg_schema_has('order_packs')) {
        foreach ((array) db_values("SELECT ship_to_id FROM order_packs WHERE ship_to_id IN (" . implode(',', array_keys($read['recipients'])) . ")") as $packed) {
            $read['packed'][(int) $packed] = true;
        }
    }

    return $read;
}

/**
 * What a mark needs of one address, read from the database: the address,
 * its lines (with what was refunded before it was sent), whether it is
 * offered, and the sentence to ask about first when refunded units stand in
 * its packed box. Null when the address is not the
 * order's.
 *
 * @param  int        $order_id
 * @param  int        $ship_to_id
 * @param  array|null $read       pg_order_ship_marks_read() of a screen that
 *                                draws every address; null reads it now, as a
 *                                mark that is written has to
 * @return array|null recipient (with its pack), items, offered, rest
 *                    (pg_shipping_mark_rest()), ask ('' for nothing to ask),
 *                    not_in (it is not offered because all that is left of
 *                    it is not in the shop yet), waits (units that are not in
 *                    the shop yet and stay uncounted, 0 when it is neither)
 */
function pg_order_ship_mark_read($order_id, $ship_to_id, $read = null)
{
    $ship_to_id = (int) $ship_to_id;
    $read = is_array($read) ? $read : pg_order_ship_marks_read($order_id, $ship_to_id);

    if (!$read || !isset($read['recipients'][$ship_to_id])) {
        return null;
    }

    $recipient = $read['recipients'][$ship_to_id];
    $recipient['pack'] = isset($read['packed'][$ship_to_id]) ? pg_shipping_sent_pack($ship_to_id) : null;
    $items = pg_shipping_mark_lines($read['items'][$ship_to_id] ?? array(), $ship_to_id, $recipient['pack'], $read['units']);

    $told = pg_order_ship_mark_rows_told($read['parcels'][$ship_to_id] ?? array());
    $offered = pg_order_ship_mark_offered($read['status'], $read['addresses'], $told, $items);
    $not_in = pg_order_ship_mark_not_in($read['status'], $read['addresses'], $told, $items);

    // Nothing refunded before it was sent: no box holds any of it.
    $refunded = array_sum(array_column($items, 'refunded')) > 0;

    return array(
        'recipient' => $recipient,
        'items'     => $items,
        'offered'   => $offered,
        'rest'      => $offered && pg_shipping_mark_rest($items, $recipient['pack']),
        'not_in'    => $not_in,
        'waits'     => ($offered || $not_in) ? pg_units_waiting(pg_shipping_mark_items($items, $recipient['pack'])) : 0,
        'ask'       => ($offered && $refunded) ? pg_pack_box_refunded_text(pg_pack_box_refunded($ship_to_id)) : '',
    );
}

/**
 * Why an address cannot be marked shipped, with the units it waits for where
 * that is the reason. Plain text, pure but for lang().
 *
 * @param  array|null $mark pg_order_ship_mark_read()
 * @return string
 */
function pg_order_ship_mark_refused_text($mark)
{
    $text = lang('This shipment can no longer be marked shipped.');

    return !empty($mark['not_in']) ? $text . ' ' . pg_units_waiting_text($mark['waits']) : $text;
}

/**
 * Whether the order screen a mark was pressed on showed the shipped
 * quantities as they are stored now. Pure.
 *
 * @param  array $items  the address's order_items rows: id, shipped_quantity
 * @param  array $posted the screen's form
 * @return bool false also when the form does not carry them
 */
function pg_order_ship_mark_seen($items, $posted)
{
    foreach ((array) $items as $item) {
        $was = $posted['order_item_id_' . (int) $item['id'] . '_shipped_quantity_was'] ?? null;

        if (!is_string($was) || ((int) $was !== (int) $item['shipped_quantity'])) {
            return false;
        }
    }

    return true;
}

/**
 * The attribute that makes the "Mark as shipped" button ask first, '' when
 * nothing is to be asked. Pure but for lang().
 *
 * @param  string $ask pg_order_ship_mark_read()'s
 * @return string HTML attribute with a space before it
 */
function pg_order_ship_mark_ask_attribute($ask)
{
    return ((string) $ask === '') ? '' : ' data-confirm-content="' . h($ask . ' ' . lang('Mark it as shipped anyway?')) . '"';
}

/**
 * Why the list's "mark shipped" passes an order over for what was refunded
 * before it was sent, or its first reason: nothing of it was sent because
 * all of it was refunded, or refunded units stand in a packed box, which a
 * person is asked about on the order. Pure.
 *
 * Also an order that only waits for goods: all the shop holds of it was sent.
 *
 * @param  string $skip  pg_shipping_bulk_mark_skip()
 * @param  array  $items ship_tos id => its lines (pg_shipping_mark_lines())
 * @param  array  $boxes ship_tos id => refunded units in its box
 * @return string $skip, 'not_in', 'refunded' or 'refunded_in_box'
 */
function pg_order_bulk_ship_refunded($skip, $items, $boxes)
{
    $lines = $items ? array_merge(...array_values(array_map('array_values', $items))) : array();

    if ($skip === 'shipped_in_full') {
        if (array_filter($lines, 'pg_shipping_mark_waits')) {
            return 'not_in';
        }

        $refunded = array_sum(array_column($lines, 'refunded')) > 0;

        return ($refunded && (array_sum(array_column($lines, 'shipped_quantity')) <= 0)) ? 'refunded' : $skip;
    }

    if ($skip === '') {
        foreach ($items as $ship_to_id => $rows) {
            if (!empty($boxes[$ship_to_id]) && pg_shipping_bulk_mark_left($rows)) {
                return 'refunded_in_box';
            }
        }
    }

    return $skip;
}

/** Seconds a mark waits for another mark of the same order to end. */
const PG_ORDER_SHIP_MARK_LOCK_WAIT = 30;

/**
 * The name of an order's ship mark lock. GET_LOCK names belong to the whole
 * database server, so the name carries the database. Pure.
 *
 * @param  string $database
 * @param  int    $order_id
 * @return string at most 64 characters
 */
function pg_order_ship_mark_lock_name($database, $order_id)
{
    return 'pg_ship_mark_' . md5((string) $database . ':' . (int) $order_id);
}

/**
 * Waits for the order's ship mark lock. Whether a shipment is still to be
 * marked is read, written and mailed under it: update_order() mails the
 * customer whenever it is told "shipped", so of two marks in the same second
 * only the first may reach it. Let go with pg_order_ship_mark_unlock(); a
 * request that ends lets it go as well.
 *
 * A request may take it again while it holds it (update_order() takes it for
 * the callers that do not): each take has its own unlock, and the last one
 * lets it go.
 *
 * @param  int $order_id
 * @return bool false when another mark still held it after the wait
 */
function pg_order_ship_mark_lock($order_id)
{
    $name = pg_order_ship_mark_lock_name(DB_DATABASE, $order_id);
    $held = &pg_order_ship_mark_held();

    if (!pg_order_ship_mark_lock_step($held, $name, 1)) {
        return true;
    }

    if ((int) db_value("SELECT GET_LOCK('" . e($name) . "', " . PG_ORDER_SHIP_MARK_LOCK_WAIT . ")") === 1) {
        return true;
    }

    unset($held[$name]);

    return false;
}

/**
 * The ship mark locks this request holds: lock name => times taken.
 *
 * @return array by reference
 */
function &pg_order_ship_mark_held()
{
    static $held = array();

    return $held;
}

/**
 * Counts one take (1) or one unlock (-1) of a lock, and says whether the
 * database is to be asked: only for the first take and the last unlock. Pure
 * but for $held.
 *
 * @param  array  $held lock name => times taken
 * @param  string $name
 * @param  int    $step 1 or -1
 * @return bool
 */
function pg_order_ship_mark_lock_step(&$held, $name, $step)
{
    $times = ($held[$name] ?? 0) + $step;

    if ($times > 0) {
        $held[$name] = $times;
    } else {
        unset($held[$name]);
    }

    return ($step > 0) ? ($times === 1) : ($times <= 0);
}

/**
 * Whether an update_order() request writes anything of a shipment: a date, a
 * tracking number, a shipped quantity or the mark itself. One that writes
 * none has nothing to cross, and does not wait for the lock. Pure.
 *
 * @param  mixed $recipients the request's recipients
 * @return bool
 */
function pg_order_ship_request_writes($recipients)
{
    foreach (is_array($recipients) ? $recipients : array() as $recipient) {
        if (is_array($recipient) && (!empty($recipient['items'])
            || isset($recipient['ship_date']) || isset($recipient['delivery_date'])
            || isset($recipient['tracking_numbers']) || !empty($recipient['shipped']))) {
            return true;
        }
    }

    return false;
}

/**
 * What a save answers when another shipment of the order held the lock for
 * the whole wait.
 *
 * @return string
 */
function pg_order_ship_mark_busy_text()
{
    return lang('This order is being shipped by somebody else at this moment. Nothing was saved, press Save again.');
}

/**
 * Lets the order's ship mark lock go.
 *
 * @param  int $order_id
 * @return void
 */
function pg_order_ship_mark_unlock($order_id)
{
    $name = pg_order_ship_mark_lock_name(DB_DATABASE, $order_id);
    $held = &pg_order_ship_mark_held();

    if (pg_order_ship_mark_lock_step($held, $name, -1)) {
        db_value("SELECT RELEASE_LOCK('" . e($name) . "')");
    }
}

/**
 * Is an address update_order() just saved told to the flows alone: marked
 * shipped with no new tracking number, by a save that lets the customer be
 * told? A new number is announced to everybody instead, once. Pure.
 *
 * @param array $recipient      shipped, new_tracking_number
 * @param bool  $mails_customer whether the save lets the customer be mailed
 * @return bool
 */
function pg_order_ship_flows_only($recipient, $mails_customer)
{
    return $mails_customer && !empty($recipient['shipped']) && empty($recipient['new_tracking_number']);
}

/**
 * Was this address's new number recorded with the shipping e-mail kept back?
 * The event's kept copy then says so (untold), and a flow an "Order Shipped"
 * e-mail profile became does not start for it (ws_events_untold()). Pure.
 *
 * @param  array $recipient      update_order()'s recipient: shipped
 * @param  bool  $mails_customer false for an order whose marketplace tells its buyer
 * @return bool
 */
function pg_order_ship_untold($recipient, $mails_customer)
{
    return !$mails_customer || empty($recipient['shipped']);
}
