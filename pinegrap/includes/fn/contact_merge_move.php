<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a contact merge does with the records that name a merged contact:
 * each is re-pointed to the contact that stays, by the holders of
 * pg_contact_holders() (includes/fn/contacts.php); and the SMS marketing
 * answer the contact that stays is given.
 *
 * Loaded by pg_contact_merge_write() with its own require_once: no other
 * request needs it.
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
 * The SMS marketing answer a merge writes for the contact that stays. The
 * consent log's rows stay as they are, so a merged contact's answer is read
 * for nobody once the contact is gone.
 *
 * A no of any of them is written, unless the contact that stays says no
 * itself. A no given at a checkout covers the order's billing phone, which
 * is read only from an answer of source checkout: it is written with that
 * source, also beside a no given elsewhere.
 *
 * A yes is written only when nobody said no, the contact that stays never
 * answered, and the merged contact's yes was already about every number the
 * answer is read for after the merge. Pure.
 *
 * @param int    $keep_id
 * @param array  $said         contact id => status (its latest answer),
 *                             source, created_at, checkout (whether any of
 *                             its answers was given at a checkout)
 * @param array  $mobiles      contact id => its number before the merge
 * @param array  $orders       contact id => array(order id, number) of the
 *                             latest order a checkout answer covers
 * @param string $mobile_after the number of the contact that stays after it
 * @return array|null status, source, from (the contact whose answer it is)
 */
function pg_contact_merge_sms_answer($keep_id, array $said, array $mobiles, array $orders, $mobile_after)
{
    $keep_id = (int) $keep_id;
    $own = isset($said[$keep_id]) ? $said[$keep_id] : array('status' => '', 'checkout' => false);
    $merged = array_diff_key($said, array($keep_id => true));
    $refused = null;
    $refused_at_checkout = null;

    foreach ($merged as $id => $answer) {
        if ($answer['status'] === 'refused') {
            $refused = ($refused === null) ? $id : $refused;
            $refused_at_checkout = (($refused_at_checkout === null) && $answer['checkout']) ? $id : $refused_at_checkout;
        }
    }

    if (($refused_at_checkout !== null) && (($own['status'] !== 'refused') || !$own['checkout'])) {
        return array('status' => 'refused', 'source' => 'checkout', 'from' => (int) $refused_at_checkout);
    }

    if (($refused !== null) && ($own['status'] !== 'refused')) {
        return array('status' => 'refused', 'source' => 'panel', 'from' => (int) $refused);
    }

    if (($refused !== null) || ($own['status'] !== '')) {
        return null;
    }

    $last_order = $orders ? max($orders) : array(0, '');

    foreach ($merged as $id => $answer) {
        if ($answer['status'] !== 'granted') {
            continue;
        }

        $at_checkout = ($answer['source'] === 'checkout');
        $asked = array((string) ($mobiles[$id] ?? ''), $answer['checkout'] ? (string) ($orders[$id][1] ?? '') : '');
        $covers = array_diff(array((string) $mobile_after, $at_checkout ? (string) $last_order[1] : ''), array(''));

        if ($covers && !array_diff($covers, $asked)) {
            return array('status' => 'granted', 'source' => (string) $answer['source'], 'from' => (int) $id);
        }
    }

    return null;
}

/**
 * Records the SMS marketing answer the contact that stays is given
 * (pg_contact_merge_sms_answer()), so a stop word or an unticked box holds
 * after the merge as contacts.opt_in does. A yes keeps the time, address and
 * browser it was given with; the first answer keeps its own row and proof.
 *
 * @param int   $keep_id
 * @param array $merged_ids
 * @param array $changed    the columns the merge writes to the contact
 * @return void
 */
function pg_contact_merge_keep_sms_answer($keep_id, array $merged_ids, array $changed)
{
    if (!pg_consent_log_ready()) {
        return;
    }

    $in = implode(',', array_map('intval', array_merge(array($keep_id), $merged_ids)));
    $rows = db_items(
        "SELECT id, created_at, contact_id, channel, purpose, status, source, ip, user_agent
        FROM consent_log
        WHERE (channel = 'sms')
            AND (contact_id IN (" . $in . "))");
    is_array($rows) or output_error(lang('Query failed.'));
    $per_contact = array();
    $said = array();

    foreach ($rows as $row) {
        $per_contact[(int) $row['contact_id']][] = $row;
    }

    foreach ($per_contact as $id => $contact_rows) {
        $current = pg_consent_log_current($contact_rows);
        $said[$id] = ($current['sms:marketing'] ?? array('status' => '', 'source' => ''))
            + array('checkout' => in_array('checkout', array_column($contact_rows, 'source'), true));
    }

    if (!$said) {
        return;
    }

    $contacts = db_items("SELECT id, mobile_phone, home_country, business_country FROM contacts WHERE id IN (" . $in . ")");
    $placed = db_items(
        "SELECT orders.id, orders.contact_id, orders.billing_phone_number, orders.billing_country
        FROM orders
        WHERE (orders.contact_id IN (" . $in . ")) AND " . pg_sms_checkout_order_sql('orders'));
    (is_array($contacts) && is_array($placed)) or output_error(lang('Query failed.'));
    $contacts = array_column($contacts, null, 'id');
    $mobiles = array();
    $orders = array();

    foreach ($contacts as $id => $contact) {
        $mobiles[(int) $id] = pg_sms_number($contact['mobile_phone'], pg_sms_contact_countries($contact));
    }

    foreach ($placed as $order) {
        $orders[(int) $order['contact_id']] = array((int) $order['id'], pg_sms_number($order['billing_phone_number'], (string) $order['billing_country']));
    }

    $after = $changed + ($contacts[$keep_id] ?? array('mobile_phone' => ''));
    $answer = pg_contact_merge_sms_answer($keep_id, $said, $mobiles, $orders, pg_sms_number($after['mobile_phone'], pg_sms_contact_countries($after)));

    if ($answer === null) {
        return;
    }

    $given = ($answer['status'] === 'granted') ? $said[$answer['from']] : array('created_at' => 0, 'ip' => '', 'user_agent' => '');

    pg_consent_log_record(array(
        'channel'    => 'sms',
        'purpose'    => 'marketing',
        'status'     => $answer['status'],
        'source'     => $answer['source'],
        'contact_id' => (int) $keep_id,
        'created_at' => (int) $given['created_at'],
        'ip'         => (string) $given['ip'],
        'user_agent' => (string) $given['user_agent'],
        'announce'   => ($answer['status'] !== 'granted'),
    )) or output_error(lang('Query failed.'));
}

/**
 * Re-points the rows of every "move" and "one" holder from the merged
 * contacts to the contact that stays. Runs before the merged contacts are
 * deleted, so a merge stopped half-way leaves no row naming a deleted
 * contact that the next merge would not move.
 *
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return void
 */
function pg_contact_holders_move($merged_ids, $keep_id)
{
    $keep_id = (int) $keep_id;
    $merged_ids = array_values(array_diff(array_unique(array_map('intval', (array) $merged_ids)), array(0, $keep_id)));

    if (($keep_id <= 0) || !$merged_ids) {
        return;
    }

    foreach (pg_contact_holders() as $key => $holder) {
        $table = isset($holder['table']) ? $holder['table'] : $key;

        if (!in_array($holder['merge'], array('move', 'one', 'cells', 'flow', 'drop'), true) || !pg_schema_has($table, $holder['column'])) {
            continue;
        }

        // One row per contact, worked out again for the contact that stays.
        // The score row is kept for it and marked for the next scoring
        // pass, which reads only contacts with something new.
        if (($holder['merge'] === 'drop') && ($table === 'contact_scores')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/lead_score.php');
            pg_lead_score_merge($merged_ids, $keep_id) or output_error(lang('Query failed.'));
            continue;
        }

        if ($holder['merge'] === 'drop') {
            db_q("DELETE FROM " . $table . " WHERE " . $holder['column'] . " IN (" . implode(',', $merged_ids) . ")") or output_error(lang('Query failed.'));
            continue;
        }

        if ($holder['merge'] === 'cells') {
            pg_contact_holders_move_wtable_cells($merged_ids, $keep_id, $table);
            continue;
        }

        if ($holder['merge'] === 'flow') {
            pg_contact_holders_move_flow($merged_ids, $keep_id, $table, $holder['column']);
            continue;
        }

        $where = $holder['column'] . " IN (" . implode(',', $merged_ids) . ")";
        $values = array((string) $keep_id);

        foreach (isset($holder['type']) ? $holder['type'] : array() as $type_column => $type_value) {
            $where .= " AND " . $type_column . " = ?";
            $values[] = $type_value;
        }

        db_q("UPDATE " . $table . " SET " . $holder['column'] . " = ? WHERE " . $where, $values) or output_error(lang('Query failed.'));

        if (isset($holder['mirror']) && pg_schema_has('contacts', $holder['mirror'])) {
            $row_id = (int) db_value("SELECT id FROM " . $table . " WHERE " . $holder['column'] . " = '" . $keep_id . "' LIMIT 1");

            if ($row_id > 0) {
                db_q("UPDATE contacts SET " . $holder['mirror'] . " = ? WHERE id = ?", array((string) $row_id, (string) $keep_id)) or output_error(lang('Query failed.'));
            }
        }
    }
}

/**
 * A workflow table row's cells with every record link to a merged contact
 * pointed at the contact that stays. Person cells and links to user or ERP
 * accounts name accounts, not contacts, and stay. A cell of a column the
 * table no longer has stays in the JSON until the row's next write, so it is
 * read as a link (as pg_privacy_wtable_cell_hits() does). Pure.
 *
 * @param array $types       column id => type, every column the table has
 * @param array $cells       column id => value, as stored
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return array|null  the cells, or null when none changed
 */
function pg_contact_wtable_cells_moved(array $types, array $cells, array $merged_ids, $keep_id)
{
    $merged_ids = array_map('intval', $merged_ids);
    $changed = false;

    foreach ($cells as $id => $value) {
        $type = isset($types[(string) $id]) ? (string) $types[(string) $id] : 'gone';

        if ((($type !== 'link') && ($type !== 'gone')) || !is_array($value) || !isset($value['kind'], $value['id']) || ($value['kind'] !== 'contact')) {
            continue;
        }

        $linked = (is_int($value['id']) || (is_string($value['id']) && ctype_digit($value['id']))) ? (int) $value['id'] : 0;

        if (($linked > 0) && in_array($linked, $merged_ids, true)) {
            $cells[$id]['id'] = (int) $keep_id;
            $changed = true;
        }
    }

    return $changed ? $cells : null;
}

/**
 * Whether an event's own id is a contact's, as ws_events_record_of() reads
 * it (tests/contact_holders_test.php lays the two against each other). The
 * contact screens merge without the Workspace's files. Pure.
 *
 * @param string $event
 * @return bool
 */
function pg_contact_event_names_contact($event)
{
    return (strpos((string) $event, 'customer.') === 0) || in_array((string) $event, array('contact_group.joined', 'affiliate.applied', 'affiliate.approved'), true);
}

/**
 * An event's payload with every id naming a merged contact pointed at the
 * contact that stays: contact_id, customer_id (store credit, subscriptions,
 * referrals), the event's own id when it is about a contact, a record named
 * by its type, and the links in a workflow table row's cells. A number kept
 * as text stays text. Pure.
 *
 * @param string $event
 * @param array  $payload
 * @param array  $merged_ids  the contacts merged away
 * @param int    $keep_id     the contact that stays
 * @return array|null  the payload, or null when nothing changed
 */
function pg_contact_flow_payload_moved($event, array $payload, array $merged_ids, $keep_id)
{
    $merged_ids = array_map('intval', $merged_ids);
    $keys = array('contact_id', 'customer_id');
    $changed = false;

    if (pg_contact_event_names_contact($event)) {
        $keys[] = 'id';
    }

    if (($payload['record_type'] ?? '') === 'contact') {
        $keys[] = 'record_id';
    }

    foreach ($keys as $key) {
        $value = $payload[$key] ?? null;

        if ((is_int($value) || (is_string($value) && ctype_digit($value))) && in_array((int) $value, $merged_ids, true)) {
            $payload[$key] = is_string($value) ? (string) (int) $keep_id : (int) $keep_id;
            $changed = true;
        }
    }

    if (is_array($payload['cells'] ?? null)) {
        $cells = pg_contact_wtable_cells_moved(array(), $payload['cells'], $merged_ids, $keep_id);

        if ($cells !== null) {
            $payload['cells'] = $cells;
            $changed = true;
        }
    }

    return $changed ? $payload : null;
}

/**
 * A flow run's context with the merged contacts pointed at the contact that
 * stays: the customer it was started for (customer) and what the event that
 * started it carried (event_payload), which a run started by another flow's
 * box holds without a subject. Pure.
 *
 * @param array $context
 * @param array $merged_ids  the contacts merged away
 * @param int   $keep_id     the contact that stays
 * @return array|null  the context, or null when nothing changed
 */
function pg_contact_flow_context_moved(array $context, array $merged_ids, $keep_id)
{
    $changed = false;

    foreach (array('customer' => '', 'event_payload' => (string) ($context['event'] ?? '')) as $part => $event) {
        $moved = is_array($context[$part] ?? null) ? pg_contact_flow_payload_moved($event, $context[$part], $merged_ids, $keep_id) : null;

        if ($moved !== null) {
            $context[$part] = $moved;
            $changed = true;
        }
    }

    return $changed ? $context : null;
}

/**
 * Re-points the contacts named inside the JSON a flow still goes on with,
 * so a run that waits finds the contact that stays. A run's context is read
 * while the run is open, or failed (its box may be tried again); a finished
 * run keeps what it was started with. The values of a box are read once it
 * is done, and a queued start or event until it is taken. Rows are narrowed
 * by the text JSON writes for an id, then decided in PHP.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_flow_runs | ws_flow_run_steps | ws_scheduled_queue | ws_events_in
 * @param string $column      its JSON column
 * @return void
 */
function pg_contact_holders_move_flow(array $merged_ids, $keep_id, $table, $column)
{
    $open = array(
        'ws_flow_runs'       => "status IN ('running', 'waiting', 'failed')",
        'ws_flow_run_steps'  => "status = 'done' AND run_id IN (SELECT id FROM ws_flow_runs WHERE status IN ('running', 'waiting', 'failed'))",
        'ws_scheduled_queue' => "status IN ('waiting', 'taken')",
        'ws_events_in'       => "taken_at = 0",
    );

    if (!isset($open[$table])) {
        return;
    }

    $where = array();
    $values = array();

    foreach ($merged_ids as $merged_id) {
        foreach (array('%:' . (int) $merged_id . ',%', '%:' . (int) $merged_id . '}%', '%:"' . (int) $merged_id . '"%') as $like) {
            $where[] = $column . " LIKE ?";
            $values[] = $like;
        }
    }

    $result = db_q("SELECT id, " . $column . " AS kept" . (($table === 'ws_events_in') ? ', event' : '') . "
        FROM " . $table . " WHERE " . $open[$table] . " AND (" . implode(' OR ', $where) . ")", $values) or output_error(lang('Query failed.'));
    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    foreach ($rows as $row) {
        $kept = json_decode((string) $row['kept'], true);

        if (!is_array($kept)) {
            continue;
        }

        if ($table === 'ws_flow_runs') {
            $kept = pg_contact_flow_context_moved($kept, $merged_ids, $keep_id);
        } elseif ($table === 'ws_events_in') {
            $kept = pg_contact_flow_payload_moved((string) $row['event'], $kept, $merged_ids, $keep_id);
        } else {
            $part = ($table === 'ws_flow_run_steps') ? 'data' : 'payload';
            $moved = is_array($kept[$part] ?? null) ? pg_contact_flow_payload_moved((string) ($kept['event'] ?? ''), $kept[$part], $merged_ids, $keep_id) : null;
            $kept = ($moved === null) ? null : array_merge($kept, array($part => $moved));
        }

        $json = ($kept === null) ? false : json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json !== false) {
            db_q("UPDATE " . $table . " SET " . $column . " = ? WHERE id = ? AND " . $open[$table], array($json, (string) $row['id'])) or output_error(lang('Query failed.'));
        }
    }
}

/**
 * Re-points the contact links in workflow table cells. The rows are narrowed
 * by the text JSON writes for an id (after a colon, before a comma or the
 * closing brace), then decided in PHP; each row is written against the
 * revision it was read at and read again, up to three times, when it changed
 * meanwhile. The bumped revision tells an open screen to reload the row.
 * The rows in the tables' bins (ws_wtable_row_bin) are re-pointed the same
 * way, so a restored row links to the contact that stays.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_wtable_rows | ws_wtable_row_bin
 * @return void
 */
function pg_contact_holders_move_wtable_cells(array $merged_ids, $keep_id, $table = 'ws_wtable_rows')
{
    $table = ($table === 'ws_wtable_row_bin') ? 'ws_wtable_row_bin' : 'ws_wtable_rows';

    if (!pg_schema_has('ws_wtable_columns', 'type') || !pg_schema_has($table, 'cells')) {
        return;
    }

    $where = array();
    $values = array();

    foreach ($merged_ids as $merged_id) {
        $where[] = "cells LIKE ?";
        $where[] = "cells LIKE ?";
        $values[] = '%:' . (int) $merged_id . ',%';
        $values[] = '%:' . (int) $merged_id . '}%';
    }

    $condition = "(" . implode(" OR ", $where) . ")";
    $pending = null;
    $types = array();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        if ($pending === array()) {
            break;
        }

        $sql = "SELECT id, table_id, revision, cells FROM " . $table . " WHERE " . $condition;
        $row_values = $values;

        if ($pending !== null) {
            $sql .= " AND id IN (" . implode(',', array_fill(0, count($pending), '?')) . ")";
            $row_values = array_merge($row_values, array_map('strval', $pending));
        }

        $result = db_q($sql, $row_values) or output_error(lang('Query failed.'));
        $rows = array();

        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = $row;
        }

        $pending = array();

        foreach ($rows as $row) {
            $table_id = (int) $row['table_id'];

            if (!isset($types[$table_id])) {
                $types[$table_id] = array();
                $columns = db_q("SELECT id, type FROM ws_wtable_columns WHERE table_id = ?", array((string) $table_id)) or output_error(lang('Query failed.'));

                while ($column = mysqli_fetch_assoc($columns)) {
                    $types[$table_id][(string) $column['id']] = (string) $column['type'];
                }
            }

            $cells = is_string($row['cells']) ? json_decode($row['cells'], true) : null;
            $cells = is_array($cells) ? pg_contact_wtable_cells_moved($types[$table_id], $cells, $merged_ids, $keep_id) : null;

            if ($cells === null) {
                continue;
            }

            $json = json_encode((object) $cells, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

            if ($json === false) {
                continue;
            }

            db_q(
                "UPDATE " . $table . " SET cells = ?, revision = revision + 1, updated_at = ? WHERE id = ? AND revision = ?",
                array($json, (string) time(), (string) $row['id'], (string) $row['revision'])
            ) or output_error(lang('Query failed.'));

            if ((int) mysqli_affected_rows(db::$con) !== 1) {
                $pending[] = (int) $row['id'];
            }
        }
    }
}
