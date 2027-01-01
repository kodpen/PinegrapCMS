<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Pick waves: the addresses waiting to be picked, a wave made from them by
 * a rule, its pick list (one line per product and location in shelf
 * order), the lines ticked on a phone, closing and deleting a wave, and the
 * cancelled orders that leave it. The rules themselves are the pure
 * functions of includes/fn/pick_pack.php; this module reads and writes the
 * pick_waves and pick_wave_orders tables around them.
 *
 * Nothing here reads a price, a total or a customer's e-mail: the screens
 * built on it are open to a user with the "Packing only" right.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
// PG_PICK_WAITING_DAYS and pg_pick_waves_ready().
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php');

/**
 * Whether a user may open the pick wave screens: Manager and up, the orders
 * right, or the "Packing only" right; the store must be on, or hold orders
 * still to be packed from before it was switched off.
 *
 * @param array $user validate_user()'s row
 * @return bool
 */
function pg_pick_user_can(array $user)
{
    return (((int) $user['role'] < 3) || !empty($user['manage_ecommerce']) || !empty($user['manage_packing'])) && pg_shop_part_open('orders');
}

/**
 * Refuses a user who may not open the pick wave screens, and a site whose
 * database has not been upgraded yet.
 *
 * @param array $user
 * @return void
 */
function pg_pick_validate_access(array $user)
{
    if (!pg_pick_user_can($user)) {
        log_activity(lang('access denied to commerce'));
        output_error(lang('Access denied') . '.');
    }

    if (!pg_pick_waves_ready()) {
        output_error(lang('The database has not been upgraded yet. Run the software update first.'));
    }
}

/**
 * Whether a user sees the orders themselves (the order screen): not one
 * with the "Packing only" right alone.
 *
 * @param array $user
 * @return bool
 */
function pg_pick_user_sees_orders(array $user)
{
    return ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);
}

/**
 * Today's start in the site's time zone.
 *
 * @return int
 */
function pg_pick_today()
{
    return (int) mktime(0, 0, 0, (int) date('n'), (int) date('j'), (int) date('Y'));
}

/**
 * The location an order's goods are picked at: the one saved on the order,
 * else the default; 0 without locations.
 *
 * @param int $stored orders.stock_location_id
 * @return int
 */
function pg_pick_location_of($stored)
{
    return pg_bin_location_key((int) $stored);
}

/**
 * The condition that an order's money does not keep it from being picked and
 * packed: it is paid, it has nothing to pay, it is cash on delivery and
 * paid at the door, or it stands on the customer's ERP account
 * (pg_order_payment_waits_sql()), and its gift cards left no part unpaid
 * (orders.gift_card_short). The waves and Pack read it, and a stock count
 * tells by it which units wait for their payment. Each argument is read from
 * the site when null.
 *
 * @param bool|null $cod_on           pg_cod_event_on()
 * @param bool|null $on_account_known orders.erp_on_account exists
 * @param bool|null $short_known      pg_order_gift_card_short_ready()
 * @return string
 */
function pg_pick_payment_ready_sql($cod_on = null, $on_account_known = null, $short_known = null)
{
    $cod_on = ($cod_on === null) ? pg_cod_event_on() : (bool) $cod_on;
    $on_account_known = ($on_account_known === null) ? pg_schema_has('orders', 'erp_on_account') : (bool) $on_account_known;
    $short_known = ($short_known === null) ? pg_order_gift_card_short_ready() : (bool) $short_known;

    return 'NOT (' . pg_order_payment_waits_sql($cod_on, $on_account_known) . ')'
        . pg_order_gift_card_short_none_sql('orders', $short_known);
}

/**
 * pg_pick_ship_by() of an address that may hold advance orders: neither its
 * own ship date nor its handling days start before the day they came out. Pure.
 *
 * @param int $ship_date     the address's ship_date, 0 when none
 * @param int $payable_from  when the order became ready by its payment
 * @param int $preorder_from pg_preorder_address_from_sql(), 0 for none
 * @param int $handling_days
 * @return int unix time of the day's start, 0 when neither is known
 */
function pg_pick_waiting_ship_by($ship_date, $payable_from, $preorder_from, $handling_days)
{
    $ship_date = ((int) $ship_date > 0) ? max((int) $ship_date, (int) $preorder_from) : 0;

    return pg_pick_ship_by($ship_date, max((int) $payable_from, (int) $preorder_from), $handling_days);
}

/**
 * Every address that could be picked now, as pg_pick_wave_rule_match()
 * reads them: of an order placed in the last PG_PICK_WAITING_DAYS days (a
 * pre-order, or an address with a requested arrival date: for a day in them or ahead) that
 * is complete or exported and paid, free, cash on delivery or on the ERP account
 * (pg_pick_payment_ready_sql()), with a unit to send. Shipped, packed
 * and in an open wave are flags the rule reads, not left out here; an
 * address with nothing but advance orders of products not out yet is.
 *
 * @param array|null $ship_to_ids only these addresses (waiting advance
 *                                orders too), null for all
 * @return array rows: order_id, ship_to_id, status, paid, shipped, packed,
 *               in_wave, carrier, marketplace, location_id, ship_by, units.
 *               proof: a line waits for the buyer to approve its proof (with
 *               ids given; else such an address is left out);
 *               shipped: nothing is left to send; units: those to send, as
 *               they are picked; packed: its pack is checked and nothing of
 *               it is left to pack now; parcel: it has a tracking number or a
 *               shipped unit; one refunded whole before it was sent is left
 *               out unless its id is given
 */
function pg_pick_waiting_addresses($ship_to_ids = null)
{
    $where = '';

    if ($ship_to_ids !== null) {
        $ids = array_filter(array_map('intval', (array) $ship_to_ids));

        if (!$ids) {
            return array();
        }

        $where = " AND ship_tos.id IN (" . implode(',', $ids) . ")";
    }

    $marketplace = pg_schema_has('marketplace_order_map')
        ? "(SELECT MIN(map.account_id) FROM marketplace_order_map AS map WHERE map.order_id = orders.id)"
        : "0";

    // An order with nothing to pay, an unpaid cash-on-delivery order and one on
    // the ERP account count their ship-by day from the day they were placed.
    $cod_on = pg_cod_event_on();
    $on_account_known = pg_schema_has('orders', 'erp_on_account');
    $sent_unpaid = array_merge(
        $cod_on ? array(pg_order_is_cod_sql(true, $on_account_known)) : array(),
        $on_account_known ? array(pg_order_on_account_sql(true)) : array()
    );
    $sent_unpaid_column = $sent_unpaid ? "
            (" . implode(' OR ', $sent_unpaid) . ") AS sent_unpaid," : '';

    // Advance orders: an address whose every line still waits for its
    // product's day is not picked, though a scanned order (ids given) opens;
    // once out it counts from that day, however long ago it was placed. So
    // does an address that asked for its goods on a later day.
    $now = time();
    $later = array();
    $recent = "orders.order_date >= '" . ($now - PG_PICK_WAITING_DAYS * 86400) . "'";
    $preorder_from = '0';

    if (pg_preorder_address_ready()) {
        $active = pg_order_item_active_sql();
        $today = pg_preorder_today();
        $preorder_from = pg_preorder_address_from_sql($today, $now, $active);

        if (pg_preorder_order_days(PG_PICK_WAITING_DAYS, PG_PICK_WAITING_DAYS, $now) > PG_PICK_WAITING_DAYS) {
            $later[] = $preorder_from . " >= '" . ($now - PG_PICK_WAITING_DAYS * 86400) . "'";
        }

        if ($ship_to_ids === null) {
            $where .= " AND NOT " . pg_preorder_address_waits_sql($today, $active);
        }
    }

    // The addresses of named ids are few: whether such a day is there at all
    // need not be asked first.
    if (($ship_to_ids !== null) || pg_arrival_day_lately(PG_PICK_WAITING_DAYS, $now)) {
        array_unshift($later, pg_arrival_day_recent_sql(PG_PICK_WAITING_DAYS, $now));
    }

    if ($later) {
        $recent = "orders.order_date >= '" . ($now - PG_PREORDER_ORDER_DAYS * 86400) . "'
            AND (" . $recent . " OR " . implode(' OR ', $later) . ")";
    }

    // An address with a line the buyer has not approved the proof of is
    // neither picked nor packed.
    $proof_waits = pg_order_proof_address_waits_sql();

    if ($ship_to_ids === null) {
        $where .= " AND NOT " . $proof_waits;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    $rows = db_items(
        "SELECT
            ship_tos.id AS ship_to_id,
            ship_tos.order_id,
            ship_tos.ship_date,
            " . $preorder_from . " AS preorder_from,
            orders.status,
            orders.paid_at,
            orders.order_date,
            orders.total," . $sent_unpaid_column . "
            orders.stock_location_id,
            shipping_methods.handle_days,
            shipping_methods.carrier,
            " . $marketplace . " AS marketplace,
            " . (($ship_to_ids === null) ? '0' : $proof_waits) . " AS proof,
            (SELECT COALESCE(SUM(" . pg_pick_units_sql('order_items', pg_schema_has('order_item_components')) . "), 0) FROM order_items
                WHERE order_items.ship_to_id = ship_tos.id" . pg_order_item_active_sql() . ") AS units,
            (SELECT COALESCE(SUM(order_items.shipped_quantity), 0) FROM order_items
                WHERE order_items.ship_to_id = ship_tos.id" . pg_order_item_active_sql() . ") AS shipped_units,
            EXISTS (SELECT 1 FROM shipping_tracking_numbers AS tracking WHERE tracking.ship_to_id = ship_tos.id) AS numbered,
            EXISTS (SELECT 1 FROM shipping_tracking_numbers AS tracking WHERE tracking.ship_to_id = ship_tos.id AND " . pg_shipment_left_shop_sql('tracking') . ") AS tracked,
            EXISTS (SELECT 1 FROM order_packs WHERE order_packs.ship_to_id = ship_tos.id AND order_packs.status = '" . PG_PACK_PACKED . "') AS packed,
            EXISTS (SELECT 1 FROM pick_wave_orders AS wave_row
                INNER JOIN pick_waves ON pick_waves.id = wave_row.wave_id
                WHERE wave_row.ship_to_id = ship_tos.id AND wave_row.removed_at = 0 AND pick_waves.status <> '" . PG_WAVE_CLOSED . "'
                    AND NOT EXISTS (SELECT 1 FROM order_packs WHERE order_packs.status = '" . PG_PACK_PACKED . "' AND " . pg_pack_of_wave_sql() . ")) AS in_wave
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
        WHERE
            " . $recent . "
            AND orders.status IN ('complete', 'exported')
            AND " . pg_pick_payment_ready_sql($cod_on, $on_account_known) . $where . "
        ORDER BY ship_tos.id");

    // A packed address, and one whose parcel stands for all of its lines, is
    // left out by who asks for them all: its units are not read.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
    $asked = array();
    $packed = array();

    foreach ($rows as $row) {
        if (!empty($row['packed'])) {
            $packed[] = (int) $row['ship_to_id'];
        }
    }

    // One whose packed parcel left units for a further one waits again once a
    // unit of them is in, or while that further pack is under way.
    $rest = pg_pack_rest($packed);
    $begun = array_filter(array_map('pg_pack_rows_unfinished', $rest ? pg_pack_rows(array_keys($rest)) : array()));

    foreach ($rows as $i => $row) {
        $of = $rest[(int) $row['ship_to_id']] ?? null;

        if ($of && ($of['units'] > 0) && (($of['here'] > 0) || isset($begun[(int) $row['ship_to_id']]))) {
            $rows[$i]['packed'] = $row['packed'] = 0;
        }

        if (($ship_to_ids !== null) || (empty($row['packed']) && (empty($row['tracked']) || (int) $row['shipped_units'] > 0))) {
            $asked[] = (int) $row['ship_to_id'];
        }
    }

    $address_units = pg_pack_addresses_units($asked);
    $out = array();

    foreach ($rows as $row) {
        if ((int) $row['units'] <= 0) {
            continue;
        }

        // A label nothing has moved on holds the address back from nothing
        // but a second label.
        $sent = !empty($row['tracked']) || (int) $row['shipped_units'] > 0;
        $parcel = $sent || !empty($row['numbered']);
        $to_send = $address_units[(int) $row['ship_to_id']] ?? array('want' => (int) $row['units'], 'done' => $sent);

        if (isset($rest[(int) $row['ship_to_id']]) && empty($row['packed'])) {
            $to_send['want'] = $rest[(int) $row['ship_to_id']]['units'];
        }

        if ($ship_to_ids === null && $to_send['want'] <= 0) {
            continue;
        }

        $payable_from = pg_pick_payable_from($row['paid_at'], $row['order_date'], !empty($row['sent_unpaid']), $row['total']);
        // The query lets through only orders whose payment holds nothing back:
        // a bank transfer nobody knows of counts from the day it was placed.
        if ($payable_from <= 0) {
            $payable_from = (int) $row['order_date'];
        }

        $ship_date = ((string) $row['ship_date'] !== '' && (string) $row['ship_date'] !== '0000-00-00') ? (int) strtotime((string) $row['ship_date']) : 0;

        $out[] = array(
            'order_id' => (int) $row['order_id'],
            'ship_to_id' => (int) $row['ship_to_id'],
            'status' => (string) $row['status'],
            'paid' => $payable_from > 0,
            'shipped' => $to_send['done'],
            'parcel' => $parcel,
            'packed' => !empty($row['packed']),
            'proof' => !empty($row['proof']),
            'in_wave' => !empty($row['in_wave']),
            'carrier' => (string) $row['carrier'],
            'marketplace' => ((int) $row['marketplace'] > 0) ? (string) (int) $row['marketplace'] : '',
            'location_id' => pg_pick_location_of($row['stock_location_id']),
            'ship_by' => pg_pick_waiting_ship_by($ship_date, $payable_from, (int) $row['preorder_from'], (int) $row['handle_days']),
            'units' => $to_send['want'],
        );
    }

    return $out;
}

/**
 * The addresses among these with a line that waits for the buyer to approve
 * its proof.
 *
 * @param int[] $ship_to_ids
 * @return array ship_tos.id => true
 */
function pg_pick_proof_waits(array $ship_to_ids)
{
    $ids = array_unique(array_filter(array_map('intval', $ship_to_ids)));

    if (!$ids || !pg_order_proofs_ready()) {
        return array();
    }

    return array_fill_keys(array_map('intval', (array) db_values(
        "SELECT ship_tos.id FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        WHERE ship_tos.id IN (" . implode(',', $ids) . ") AND " . pg_order_proof_address_waits_sql())), true);
}

/**
 * What a rule would put into a wave now, for the drawer's live line.
 *
 * @param array $rule pg_pick_wave_rule_clean()
 * @return array 'addresses', 'units'
 */
function pg_pick_wave_preview(array $rule)
{
    $match = pg_pick_wave_rule_filter(pg_pick_waiting_addresses(), $rule);
    $units = 0;

    foreach ($match as $row) {
        $units += $row['units'];
    }

    return array('addresses' => count($match), 'units' => $units);
}

// The name of the lock that keeps two waves from taking one address.
function pg_pick_waves_lock_name()
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_pick_waves_' . md5($database);
}

/**
 * Makes a wave of the addresses a rule matches, oldest ship-by day first,
 * at most PG_PICK_WAVE_MAX. Under one lock, so an address joins one open
 * wave at most.
 *
 * @param array      $rule        pg_pick_wave_rule_clean()
 * @param int        $user_id     who makes it
 * @param array|null $ship_to_ids only these addresses (a wave made by hand),
 *                                null for every waiting one
 * @return array 'ok', 'id' (the wave), 'error' ('busy', 'empty')
 */
function pg_pick_wave_make(array $rule, $user_id, $ship_to_ids = null)
{
    $lock = pg_pick_waves_lock_name();

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return array('ok' => false, 'id' => 0, 'error' => 'busy');
    }

    $match = pg_pick_wave_rule_filter(pg_pick_waiting_addresses($ship_to_ids), $rule);

    if (!$match) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return array('ok' => false, 'id' => 0, 'error' => 'empty');
    }

    $now = time();

    db(
        "INSERT INTO pick_waves (name, location_id, status, single_item, rule, picked, created_by, created_at, closed_at)
        VALUES ('', '" . (int) $rule['location_id'] . "', '" . PG_WAVE_OPEN . "', '" . (!empty($rule['single_item']) ? 1 : 0) . "',
            " . (($ship_to_ids === null) ? "'" . e(json_encode($rule)) . "'" : "NULL") . ", NULL, '" . (int) $user_id . "', '" . $now . "', 0)");
    $wave_id = (int) mysqli_insert_id(db::$con);
    $values = array();

    foreach ($match as $row) {
        $values[] = "('" . $wave_id . "', '" . (int) $row['ship_to_id'] . "', '" . (int) $row['order_id'] . "', '" . (int) $row['ship_by'] . "', 0)";
    }

    db("INSERT INTO pick_wave_orders (wave_id, ship_to_id, order_id, ship_by, removed_at) VALUES " . implode(', ', $values));
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return array('ok' => true, 'id' => $wave_id, 'error' => '');
}

/**
 * Marks the addresses whose order was cancelled, and those with nothing left
 * to send (sent in full, or refunded before it was sent) or a line that waits
 * for its proof (a new version was sent), as gone from their
 * open wave (removed_at), so the wave's lists leave them out and say so. A
 * wave with units refunded has its status worked out again too: the line
 * that held it open may be gone.
 *
 * @param int $wave_id one wave, 0 for every open one
 * @return void
 */
function pg_pick_waves_sync_leavers($wave_id = 0)
{
    $rows = db_items(
        "SELECT wave_row.wave_id, wave_row.ship_to_id, wave_row.removed_at, COALESCE(orders.status, '') AS status,
            pick_waves.status AS wave_status, pick_waves.picked
        FROM pick_wave_orders AS wave_row
        INNER JOIN pick_waves ON pick_waves.id = wave_row.wave_id
        LEFT JOIN orders ON orders.id = wave_row.order_id
        WHERE wave_row.removed_at = 0 AND pick_waves.status <> '" . PG_WAVE_CLOSED . "'"
        . (((int) $wave_id > 0) ? " AND wave_row.wave_id = '" . (int) $wave_id . "'" : ""));
    $by_wave = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
    $units = pg_pack_addresses_units(array_column($rows, 'ship_to_id'));
    $proof = pg_pick_proof_waits(array_column($rows, 'ship_to_id'));
    $refunded = array();
    $sent = array();

    foreach ($rows as $row) {
        $of = $units[(int) $row['ship_to_id']] ?? null;
        $row['done'] = ($of && $of['done']) || isset($proof[(int) $row['ship_to_id']]);

        if ($of && $of['refunded'] > 0) {
            $refunded[(int) $row['wave_id']] = true;
        }

        if ($of && $of['sent_off']) {
            $sent[(int) $row['wave_id']] = true;
        }

        $by_wave[(int) $row['wave_id']][] = $row;
    }

    foreach ($by_wave as $id => $members) {
        $leavers = pg_pick_wave_leavers($members);

        if ($leavers) {
            db("UPDATE pick_wave_orders SET removed_at = '" . time() . "'
                WHERE wave_id = '" . (int) $id . "' AND removed_at = 0 AND ship_to_id IN (" . implode(',', array_map('intval', $leavers)) . ")");
        }

        // A list nobody ticked stays Open whatever was refunded; one an address
        // left is worked out under the lock, a tick may have come meanwhile.
        if ($leavers || (isset($refunded[$id]) && pg_pick_wave_status_may_move($members[0]['wave_status'], $members[0]['picked']))) {
            pg_pick_wave_status_sync($id, isset($sent[$id]));
        }
    }
}

/**
 * Works a wave's status out again from the lines left on its list, after
 * an order left it: the rest all ticked is All picked, nothing left is Open.
 * Under the lock a tick takes.
 *
 * @param int  $wave_id
 * @param bool $sent    an address left because it was sent: a wave that has
 *                      nothing left then was worked off and keeps its status
 * @return void
 */
function pg_pick_wave_status_sync($wave_id, $sent = false)
{
    $lock = pg_pick_waves_lock_name() . '_' . (int) $wave_id;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return;
    }

    $wave = pg_pick_wave($wave_id);

    if ($wave) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
        $lines = pg_pick_wave_lines_here($wave);
        $status = ($sent && !$lines) ? $wave['status'] : pg_pick_wave_status_now($wave['status'], $lines, $wave['picked']);

        if ($status !== $wave['status']) {
            db("UPDATE pick_waves SET status = '" . (int) $status . "' WHERE id = '" . (int) $wave_id . "' AND status <> '" . PG_WAVE_CLOSED . "'");
        }
    }

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
}

/**
 * The waves for the Pick waves list, newest first: each with its addresses
 * still in it, their units and how many are packed. The external API pages
 * the same list by status and wave id.
 *
 * @param int|null $status    PG_WAVE_*, null for every status
 * @param int      $before_id only waves with a lower id, 0 for no bound
 * @param int      $limit     most rows
 * @return array rows: id, name, location_id, status, single_item, created_by,
 *               created_at, created_by_name, addresses, units (those to
 *               send; a closed wave's as they were ordered), packed,
 *               has_closed_pack (a packed or short pack: no delete)
 */
function pg_pick_wave_list($status = null, $before_id = 0, $limit = 500)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

    pg_pick_waves_sync_leavers();

    $where = array();

    if ($status !== null) {
        $where[] = "pick_waves.status = '" . (int) $status . "'";
    }

    if ((int) $before_id > 0) {
        $where[] = "pick_waves.id < '" . (int) $before_id . "'";
    }

    $waves = db_items(
        "SELECT
            pick_waves.id, pick_waves.name, pick_waves.location_id, pick_waves.status, pick_waves.single_item,
            pick_waves.created_by, pick_waves.created_at,
            COALESCE(user.user_username, '') AS created_by_name,
            (SELECT COUNT(*) FROM pick_wave_orders AS wave_row WHERE wave_row.wave_id = pick_waves.id AND wave_row.removed_at = 0) AS addresses,
            (SELECT COALESCE(SUM(" . pg_pick_units_sql('order_items', pg_schema_has('order_item_components')) . "), 0) FROM pick_wave_orders AS wave_row
                INNER JOIN order_items ON order_items.ship_to_id = wave_row.ship_to_id" . pg_order_item_active_sql() . "
                WHERE wave_row.wave_id = pick_waves.id AND wave_row.removed_at = 0) AS units,
            (SELECT COUNT(*) FROM pick_wave_orders AS wave_row
                WHERE wave_row.wave_id = pick_waves.id AND wave_row.removed_at = 0
                    AND EXISTS (SELECT 1 FROM order_packs WHERE order_packs.status = '" . PG_PACK_PACKED . "' AND " . pg_pack_of_wave_sql() . ")) AS packed,
            EXISTS (SELECT 1 FROM pick_wave_orders AS wave_row
                INNER JOIN order_packs ON order_packs.ship_to_id = wave_row.ship_to_id
                -- MySQL 5.7 knows pick_waves in this WHERE, not in the ON.
                WHERE wave_row.wave_id = pick_waves.id AND order_packs.status <> '" . PG_PACK_OPEN . "' AND " . pg_pack_of_wave_sql() . ") AS has_closed_pack
        FROM pick_waves
        LEFT JOIN user ON user.user_id = pick_waves.created_by
        " . ($where ? "WHERE " . implode(' AND ', $where) : "") . "
        ORDER BY pick_waves.created_at DESC, pick_waves.id DESC
        LIMIT " . max(1, (int) $limit));
    $open = array();

    foreach ($waves as $wave) {
        if ((int) $wave['status'] !== PG_WAVE_CLOSED) {
            $open[] = (int) $wave['id'];
        }
    }

    if (!$open) {
        return $waves;
    }

    $members = db_items("SELECT wave_id, ship_to_id FROM pick_wave_orders WHERE removed_at = 0 AND wave_id IN (" . implode(',', $open) . ")");
    $units = pg_pack_addresses_units(array_column($members, 'ship_to_id'));
    $sums = array_fill_keys($open, 0);

    $parts = pg_pack_rows(array_column($members, 'ship_to_id'), true);
    $made_at = array_column($waves, 'created_at', 'id');

    foreach ($members as $member) {
        $ship_to_id = (int) $member['ship_to_id'];
        $of = $units[$ship_to_id] ?? null;
        $sums[(int) $member['wave_id']] += ($of && isset($parts[$ship_to_id]))
            ? pg_pick_wave_parcel_units($ship_to_id, $of, $parts[$ship_to_id], $member['wave_id'], $made_at[$member['wave_id']])
            : ($of['want'] ?? 0);
    }

    foreach ($waves as $i => $wave) {
        if (isset($sums[(int) $wave['id']])) {
            $waves[$i]['units'] = $sums[(int) $wave['id']];
        }
    }

    return $waves;
}

/**
 * The units an address with several parcels has in one wave.
 *
 * @param int   $ship_to_id
 * @param array $units   pg_pack_address_units()
 * @param array $packs   pg_pack_rows() of the address
 * @param int   $wave_id
 * @param int   $made_at pick_waves.created_at
 * @return int
 */
function pg_pick_wave_parcel_units($ship_to_id, array $units, array $packs, $wave_id, $made_at)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');

    return (int) array_sum(array_column(pg_pack_wave_items(pg_pack_items($ship_to_id, $units['lines']), $packs, pg_pack_of_wave($packs, $wave_id, $made_at)), 'want'));
}

/**
 * One wave, or null.
 *
 * @param int $wave_id
 * @return array|null id, name, location_id, status, single_item, rule,
 *                    picked (decoded list), created_by, created_at, closed_at
 */
function pg_pick_wave($wave_id)
{
    $wave = db_item("SELECT * FROM pick_waves WHERE id = '" . (int) $wave_id . "'");

    if (!$wave) {
        return null;
    }

    $picked = json_decode((string) $wave['picked'], true);
    $wave['picked'] = is_array($picked) ? $picked : array();
    $wave['status'] = (int) $wave['status'];

    return $wave;
}

/**
 * One wave as its pick list stands now: the addresses whose order was
 * cancelled since, or which have nothing left to send, leave it first, so
 * its lines, counts and status never hold their units. Null when there is no such wave.
 *
 * @param int $wave_id
 * @return array|null as pg_pick_wave()
 */
function pg_pick_wave_fresh($wave_id)
{
    if ((int) $wave_id <= 0) {
        return null;
    }

    pg_pick_waves_sync_leavers((int) $wave_id);

    return pg_pick_wave($wave_id);
}

/**
 * A wave's name as the screens show it: its own, else its number.
 *
 * @param array $wave
 * @return string plain text
 */
function pg_pick_wave_label(array $wave)
{
    return ((string) $wave['name'] !== '') ? (string) $wave['name'] : lang(array('string' => 'Wave {var:1}', 'vars' => array((int) $wave['id'])));
}

/**
 * A wave's status as a pill: Open, Picked, Closed.
 *
 * @param int $status PG_WAVE_*
 * @return string HTML
 */
function pg_pick_wave_pill($status)
{
    $pills = array(
        PG_WAVE_OPEN => array(lang('Open'), 'pg-tone-blue'),
        PG_WAVE_PICKED => array(lang('All picked'), 'pg-tone-teal'),
        PG_WAVE_CLOSED => array(lang('Closed'), 'pg-tone-gray'),
    );
    $pill = isset($pills[(int) $status]) ? $pills[(int) $status] : $pills[PG_WAVE_OPEN];

    return '<span class="pg-pill ' . $pill[1] . '">' . h($pill[0]) . '</span>';
}

/**
 * An address's pack as a pill: Waiting, Packed, Short.
 *
 * @param int $status order_packs.status, -1 when it has no pack yet
 * @return string HTML
 */
function pg_pick_pack_pill($status)
{
    if ((int) $status === PG_PACK_PACKED) {
        return '<span class="pg-pill pg-tone-teal">' . h(lang('Packed')) . '</span>';
    }

    if ((int) $status === PG_PACK_SHORT) {
        return '<span class="pg-pill pg-tone-rose">' . h(lang('Short')) . '</span>';
    }

    return '<span class="pg-pill pg-tone-amber">' . h(lang('Waiting')) . '</span>';
}

// The columns pg_pick_recipient_name() reads: the names, and what tells in
// which order the address's country writes them.
function pg_pick_recipient_columns()
{
    return 'ship_tos.first_name, ship_tos.last_name, ship_tos.company, ship_tos.address_1, ship_tos.city, ship_tos.state, ship_tos.country, ship_tos.ship_to_name';
}

/**
 * The name an address of ship_tos is told by, on one line: the person and
 * the firm ("Ann Lee · Blue Catering Ltd") in the order the address block and
 * the packing slip write them for the address's country. Without a person the
 * name given in the cart ("Ship to") stands for them, but for the buyer's own
 * word ("myself") beside a firm. A firm that is the same name is not written
 * twice, whatever the letter case and spaces. '' without any. Pure but for
 * the site's country.
 *
 * @param array $row pg_pick_recipient_columns()
 * @return string plain text
 */
function pg_pick_recipient_name(array $row)
{
    $line = function ($text) {
        return trim((string) preg_replace('/[\s\p{Z}\p{Cc}]+/u', ' ', is_scalar($text) ? (string) $text : ''));
    };
    $name = $line(pg_person_name($row['first_name'], $row['last_name'], $row['country']));
    $firm = $line($row['company'] ?? '');

    if ($name === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');
        $name = $line($row['ship_to_name']);

        if (($firm !== '') && (pg_own_recipient_is($name) || (pg_list_search_fold($name) === pg_list_search_fold($firm)))) {
            return $firm;
        }
    }

    if (($name === '') || ($firm === '') || (pg_list_search_fold($name) === pg_list_search_fold($firm))) {
        return ($name !== '') ? $name : $firm;
    }

    $names = array();

    foreach (pg_address_rows(array('name' => $name, 'company' => $firm) + $row, 'panel') as $address_line) {
        foreach (array_intersect_key($address_line['parts'], array('N' => 1, 'O' => 1)) as $part) {
            $names[] = $part;
        }
    }

    return implode(' · ', $names);
}

/**
 * A recipient after an order number or "Address 1" in plain text (a heading,
 * a list's entry, a label a screen reader says): with the dot before it, and
 * set apart (U+2068, U+2069) where the directions of the letters differ, or
 * the date and the number after an Arabic name are laid out as part of it.
 *
 * @param string $recipient pg_pick_recipient_name()
 * @return string plain text, '' for no recipient
 */
function pg_pick_recipient_beside($recipient)
{
    $recipient = (string) $recipient;

    if ($recipient === '') {
        return '';
    }

    return ' · ' . (pg_rtl_apart($recipient) ? "\u{2068}" . $recipient . "\u{2069}" : $recipient);
}

/**
 * The recipients' names of these addresses, plain text: escape them where
 * they are drawn.
 *
 * @param int[] $ship_to_ids
 * @return array ship_tos.id => name
 */
function pg_pick_recipients($ship_to_ids)
{
    $ids = array_filter(array_map('intval', (array) $ship_to_ids));
    $names = array();

    if ($ids) {
        foreach (db_items("SELECT ship_tos.id, " . pg_pick_recipient_columns() . " FROM ship_tos WHERE ship_tos.id IN (" . implode(',', $ids) . ")") as $row) {
            $names[(int) $row['id']] = pg_pick_recipient_name($row);
        }
    }

    return $names;
}

/**
 * A wave's addresses by the ship-by day of now. The day is kept when the wave
 * is made; staff may move an address's ship date after that, and Pack and a
 * new wave already read the new one. A closed wave and an address that left
 * tell the day they had. Pure.
 *
 * @param array $rows ship_to_id, order_id, ship_by, removed_at, wave_status
 * @param array $days ship_to_id => pg_pick_waiting_addresses()'s ship_by
 * @return array the rows, by day; no day after the others, those that left last
 */
function pg_pick_wave_days_now(array $rows, array $days)
{
    foreach ($rows as $i => $row) {
        $id = (int) $row['ship_to_id'];

        if (isset($days[$id]) && ((int) $row['removed_at'] === 0) && ((int) $row['wave_status'] !== PG_WAVE_CLOSED)) {
            $rows[$i]['ship_by'] = (int) $days[$id];
        }
    }

    $place = function ($row) {
        return array((int) $row['removed_at'] > 0, (int) $row['ship_by'] === 0, (int) $row['ship_by'], (int) $row['order_id'], (int) $row['ship_to_id']);
    };

    usort($rows, function ($a, $b) use ($place) {
        return $place($a) <=> $place($b);
    });

    return $rows;
}

/**
 * A wave's addresses for its Addresses view: ship-by day first, those that
 * left the wave last.
 *
 * @param int $wave_id
 * @return array rows: ship_to_id, order_id, order_number, recipient, ship_by,
 *               removed_at, units (an open wave's: those to send),
 *               pack_status (of its pack in this wave, pg_pack_of_wave(); -1
 *               none), pack_missing (order_packs.missing,
 *               null none), refunded (units refunded before sending, 0 in a
 *               closed wave), left (pg_pick_wave_left_reason())
 */
function pg_pick_wave_addresses($wave_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    pg_pick_waves_sync_leavers($wave_id);

    $rows = db_items(
        "SELECT
            wave_row.ship_to_id, wave_row.order_id, wave_row.ship_by, wave_row.removed_at,
            COALESCE(orders.order_number, '') AS order_number, COALESCE(orders.status, '') AS order_status,
            pick_waves.status AS wave_status, pick_waves.created_at AS wave_made_at,
            " . pg_pick_recipient_columns() . ",
            (SELECT COALESCE(SUM(" . pg_pick_units_sql('order_items', pg_schema_has('order_item_components')) . "), 0) FROM order_items
                WHERE order_items.ship_to_id = wave_row.ship_to_id" . pg_order_item_active_sql() . ") AS units
        FROM pick_wave_orders AS wave_row
        INNER JOIN pick_waves ON pick_waves.id = wave_row.wave_id
        LEFT JOIN orders ON orders.id = wave_row.order_id
        LEFT JOIN ship_tos ON ship_tos.id = wave_row.ship_to_id
        WHERE wave_row.wave_id = '" . (int) $wave_id . "'");
    $open = array();
    $packs = pg_pack_rows(array_column($rows, 'ship_to_id'));

    foreach ($rows as $row) {
        if (((int) $row['removed_at'] === 0) && ((int) $row['wave_status'] !== PG_WAVE_CLOSED)) {
            $open[] = (int) $row['ship_to_id'];
        }
    }

    $rows = pg_pick_wave_days_now($rows, $open ? array_column(pg_pick_waiting_addresses($open), 'ship_by', 'ship_to_id') : array());
    $units = pg_pack_addresses_units(array_column($rows, 'ship_to_id'));
    $proof = pg_pick_proof_waits(array_column($rows, 'ship_to_id'));

    foreach ($rows as $i => $row) {
        $rows[$i]['recipient'] = pg_pick_recipient_name($row);
        $of = $units[(int) $row['ship_to_id']] ?? null;
        $in_open = $of && ((int) $row['wave_status'] !== PG_WAVE_CLOSED) && ((int) $row['removed_at'] === 0);
        $rows[$i]['units'] = $in_open ? $of['want'] : (int) $row['units'];
        $of_address = $packs[(int) $row['ship_to_id']] ?? array();
        $pack = pg_pack_of_wave($of_address, $wave_id, $row['wave_made_at']);
        $rows[$i]['pack_status'] = $pack ? $pack['status'] : -1;
        $rows[$i]['pack_missing'] = $pack ? $pack['missing'] : null;

        if ($in_open && array_filter(array_column($of_address, 'later'))) {
            $rows[$i]['units'] = pg_pick_wave_parcel_units($row['ship_to_id'], $of, $of_address, $wave_id, $row['wave_made_at']);
        }

        $rows[$i]['refunded'] = $in_open ? $of['refunded'] : 0;
        $rows[$i]['left'] = pg_pick_wave_left_reason($row['order_status'], $of, isset($proof[(int) $row['ship_to_id']]));
    }

    return $rows;
}

/**
 * The order codes a printed pick list ends with: one for each order, with
 * the recipients whose addresses are in the wave. Every address of an order
 * carries the same code. Pure.
 *
 * @param array $addresses pg_pick_wave_addresses()
 * @return array rows: order_number, recipients
 */
function pg_pick_wave_order_codes(array $addresses)
{
    $codes = array();

    foreach ($addresses as $address) {
        $number = (string) $address['order_number'];

        if ((int) $address['removed_at'] > 0 || $number === '') {
            continue;
        }

        if (!isset($codes[$number])) {
            $codes[$number] = array('order_number' => $number, 'recipients' => array());
        }

        if ((string) $address['recipient'] !== '') {
            $codes[$number]['recipients'][] = (string) $address['recipient'];
        }
    }

    return array_values($codes);
}

/**
 * The components a sold bundle line kept (order_item_components), as pick
 * and pack show them: each row shaped like an order line read with its
 * product (product_id, quantity per bundle unit, product_name, catalog_id,
 * code, short_description, image_name), with stock_taken (what the sale took,
 * null when not recorded), stock_returned, stock_tracked and shippable. short_description is the name
 * the part was sold under (pg_order_part_title_sql()), catalog_title the
 * product's of today. Lines with no rows are left out.
 *
 * @param array $item_ids order_items.id
 * @return array order_items.id => rows, in the order they were written
 */
function pg_pick_pack_bundle_components(array $item_ids)
{
    $item_ids = array_values(array_unique(array_filter(array_map('intval', $item_ids))));
    $out = array();

    if (!$item_ids || !pg_schema_has('order_item_components')) {
        return $out;
    }

    foreach (db_items(
        "SELECT order_item_components.order_item_id, order_item_components.product_id, order_item_components.quantity,
            '' AS product_name, products.id AS catalog_id, products.name AS code, " . pg_order_part_title_sql() . " AS short_description,
            products.short_description AS catalog_title, products.image_name, products.shippable,
            " . (pg_schema_has('order_item_components', 'stock_taken') ? 'order_item_components.stock_taken' : 'NULL AS stock_taken') . ",
            " . (pg_schema_has('order_item_components', 'stock_returned') ? 'order_item_components.stock_returned' : 'NULL AS stock_returned') . ", products.inventory AS stock_tracked
        FROM order_item_components
        LEFT JOIN products ON products.id = order_item_components.product_id
        WHERE order_item_components.order_item_id IN (" . implode(',', $item_ids) . ")
        ORDER BY order_item_components.id") as $row) {
        $item_id = (int) $row['order_item_id'];
        unset($row['order_item_id']);
        $out[$item_id][] = $row;
    }

    return $out;
}

/**
 * A wave's pick list: the lines of the addresses still in it, one per
 * product and location in shelf order, each with its shelf address, code,
 * name, variant options and picture.
 *
 * An open wave picks what is still to send; a closed one shows what was
 * ordered.
 *
 * @param int   $wave_id
 * @param array $refunded set to the products nothing is picked of any more:
 *                        rows of name, units (refunded before sending)
 * @return array pg_pick_list_totals() lines, each with 'image' ('' none)
 *               and 'location' (its name when the list spans more than
 *               one location, else '')
 */
function pg_pick_wave_lines($wave_id, &$refunded = null)
{
    $items = db_items(
        "SELECT
            order_items.id AS item_id, order_items.product_id, order_items.ship_to_id, order_items.quantity,
            order_items.product_name, orders.stock_location_id,
            products.id AS catalog_id, products.name AS code, " . pg_order_line_title_sql() . " AS short_description, products.image_name
        FROM pick_wave_orders AS wave_row
        INNER JOIN order_items ON order_items.ship_to_id = wave_row.ship_to_id" . pg_order_item_active_sql() . "
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE wave_row.wave_id = '" . (int) $wave_id . "' AND wave_row.removed_at = 0");
    $open = (int) db_value("SELECT status FROM pick_waves WHERE id = '" . (int) $wave_id . "'") !== PG_WAVE_CLOSED;

    if ($open) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
        $line_units = array();

        foreach (pg_pack_addresses_units(array_column($items, 'ship_to_id')) as $of) {
            $line_units += $of['lines'];
        }

        $items = pg_pack_items_with_units($items, $line_units);
    }

    $items = pg_pick_pack_expand_bundles($items, pg_pick_pack_goods(pg_pick_pack_bundle_components(array_column($items, 'item_id'))));

    if ($open) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');
        $made_at = (int) db_value("SELECT created_at FROM pick_waves WHERE id = '" . (int) $wave_id . "'");

        foreach (pg_pack_rows(array_column($items, 'ship_to_id'), true) as $ship_to_id => $packs) {
            $own = array();

            foreach ($items as $i => $item) {
                if ((int) $item['ship_to_id'] === $ship_to_id) {
                    $own[$i] = array('sold_id' => (int) $item['product_id']) + $item;
                }
            }

            $items = array_replace($items, pg_pack_wave_items($own, $packs, pg_pack_of_wave($packs, $wave_id, $made_at)));
        }
    }

    $product_ids = array();

    foreach ($items as $item) {
        $product_ids[(int) $item['product_id']] = true;
    }

    unset($product_ids[0]);
    $bins = array();
    $options = array();

    if ($product_ids) {
        $in = implode(',', array_keys($product_ids));

        if (pg_bins_ready()) {
            foreach (db_items("SELECT product_id, location_id, bin FROM product_bins WHERE product_id IN (" . $in . ")") as $row) {
                $bins[(int) $row['product_id']][(int) $row['location_id']] = (string) $row['bin'];
            }
        }

        $options = array_map('pg_product_option_texts', pg_product_several_rows(array_keys($product_ids)));
    }

    $images = array();
    $titles = array();
    $rows = array();
    $default_location_id = pg_pick_location_of(0);

    foreach ($items as $item) {
        $product_id = (int) $item['product_id'];
        $location_id = pg_pick_location_of($item['stock_location_id']);
        $bin = pg_pick_line_bin(isset($bins[$product_id]) ? $bins[$product_id] : array(), $location_id, $default_location_id);
        $shown = pg_pick_line_names($item);

        $rows[] = array(
            'product_id' => $product_id,
            'location_id' => $location_id,
            'ship_to_id' => (int) $item['ship_to_id'],
            'quantity' => (int) ($item['want'] ?? $item['quantity']),
            'refunded' => (int) ($item['refunded'] ?? 0),
            'bin' => $bin,
            'code' => $shown['code'],
            'name' => $shown['name'],
            'options' => isset($options[$product_id]) ? $options[$product_id] : array(),
        );
        $images[$product_id] = (string) $item['image_name'];
        $titles[$product_id] = $shown['name'];
    }

    $names = array();

    if (pg_stock_has_locations()) {
        foreach (pg_stock_locations() as $location) {
            $names[(int) $location['id']] = (string) $location['name'];
        }
    }

    $lines = pg_pick_list_location_names(pg_pick_list_totals($rows, $gone), $names);
    $refunded = array();

    if ($gone) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
        $titles = pg_pack_names_apart($titles, $rows);
    }

    foreach ($gone as $product_id => $units) {
        $refunded[] = array('name' => $titles[$product_id], 'units' => $units);
    }

    foreach ($lines as $i => $line) {
        $lines[$i]['image'] = isset($images[$line['product_id']]) ? $images[$line['product_id']] : '';
    }

    return $lines;
}

/**
 * Ticks or unticks a line of a wave's pick list, and moves the wave to
 * Picked when every line that asks for a tick is ticked (back to Open when
 * one is unticked).
 *
 * @param int    $wave_id
 * @param string $key   pg_pick_line_key()
 * @param bool   $on
 * @param array  $drawn keys of the lines the screen drew without a box:
 *                      goods that came in since do not hold the wave
 * @return array|null 'done', 'total', 'status'; null for a closed or
 *                    missing wave
 */
function pg_pick_wave_tick($wave_id, $key, $on, array $drawn = array())
{
    $lock = pg_pick_waves_lock_name() . '_' . (int) $wave_id;
    db_value("SELECT GET_LOCK('" . e($lock) . "', 5)");

    $wave = pg_pick_wave($wave_id);

    if (!$wave || $wave['status'] === PG_WAVE_CLOSED) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return null;
    }

    $picked = pg_pick_picked_toggle($wave['picked'], $key, $on);
    // An untick opens the wave again, so its lines are asked for anew.
    $before = $on ? $wave['status'] : PG_WAVE_OPEN;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
    $lines = pg_pick_wave_lines_here($wave);
    $list = pg_pick_list_ticked($lines, $picked, $before, $drawn);
    $status = pg_pick_wave_status_now($before, $lines, $picked, $drawn);

    // Close takes no lock: a wave closed since it was read stays closed.
    db("UPDATE pick_waves SET picked = '" . e(json_encode($picked)) . "', status = '" . (int) $status . "'
        WHERE id = '" . (int) $wave_id . "' AND status <> '" . PG_WAVE_CLOSED . "'");
    $written = mysqli_affected_rows(db::$con) > 0;
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    if (!$written && ((int) db_value("SELECT status FROM pick_waves WHERE id = '" . (int) $wave_id . "'") === PG_WAVE_CLOSED)) {
        return null;
    }

    return array('done' => $list['done'], 'total' => $list['total'], 'status' => $status);
}

/**
 * Closes a wave: its addresses not packed wait again, free for a new wave.
 *
 * @param int $wave_id
 * @return bool whether it was open
 */
function pg_pick_wave_close($wave_id)
{
    db("UPDATE pick_waves SET status = '" . PG_WAVE_CLOSED . "', closed_at = '" . time() . "'
        WHERE id = '" . (int) $wave_id . "' AND status <> '" . PG_WAVE_CLOSED . "'");

    return mysqli_affected_rows(db::$con) > 0;
}

/**
 * Whether a wave may be deleted: none of its addresses has a closed pack
 * (packed or short).
 *
 * @param int $wave_id
 * @return bool
 */
function pg_pick_wave_deletable($wave_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    return !db_value(
        "SELECT 1 FROM pick_wave_orders AS wave_row
        INNER JOIN pick_waves ON pick_waves.id = wave_row.wave_id
        INNER JOIN order_packs ON order_packs.status <> '" . PG_PACK_OPEN . "' AND " . pg_pack_of_wave_sql() . "
        WHERE wave_row.wave_id = '" . (int) $wave_id . "' LIMIT 1");
}

/**
 * Deletes a wave whose addresses are not packed: they go back to waiting,
 * and an open pack started in it belongs to no wave.
 *
 * @param int $wave_id
 * @return bool false when an address is packed
 */
function pg_pick_wave_delete($wave_id)
{
    if (!pg_pick_wave_deletable($wave_id)) {
        return false;
    }

    db("DELETE FROM pick_wave_orders WHERE wave_id = '" . (int) $wave_id . "'");
    db("UPDATE order_packs SET wave_id = 0 WHERE wave_id = '" . (int) $wave_id . "'");
    db("DELETE FROM pick_waves WHERE id = '" . (int) $wave_id . "'");

    return true;
}

/**
 * The choices of the Make a wave drawer: the carriers of the shipping
 * methods, the marketplace accounts and the enabled stock locations.
 *
 * @return array 'carriers' (key => name), 'marketplaces' (id => name),
 *               'locations' (id => name, empty without locations)
 */
function pg_pick_wave_choices()
{
    $carriers = array();
    $known = pg_shipping_carriers();

    foreach (db_values("SELECT DISTINCT carrier FROM shipping_methods WHERE carrier <> '' ORDER BY carrier") as $carrier) {
        $carriers[(string) $carrier] = isset($known[$carrier]['name']) ? (string) $known[$carrier]['name'] : (string) $carrier;
    }

    $marketplaces = array();

    if (pg_schema_has('marketplace_accounts')) {
        foreach (db_items("SELECT id, name, provider FROM marketplace_accounts ORDER BY name, id") as $row) {
            $marketplaces[(int) $row['id']] = ((string) $row['name'] !== '') ? (string) $row['name'] : ucfirst((string) $row['provider']);
        }
    }

    $locations = array();

    if (pg_stock_has_locations()) {
        foreach (pg_stock_locations(true) as $row) {
            $locations[(int) $row['id']] = (string) $row['name'];
        }
    }

    return array('carriers' => $carriers, 'marketplaces' => $marketplaces, 'locations' => $locations);
}
