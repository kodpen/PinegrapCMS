<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a contact merge does with the records that name a merged contact:
 * each is re-pointed to the contact that stays, by the holders of
 * pg_contact_holders() (includes/fn/contacts.php); and the SMS marketing
 * answer the contact that stays is given.
 *
 * A record somebody else made while the merged number was theirs is not the
 * merged person's (includes/fn/contact_number_since.php): it stays where it
 * is, tied to nobody. pg_contact_merge_left() finds those records for the
 * move and for the question asked before it, which says how many they are.
 *
 * Loaded by the merge and its question with their own require_once: no
 * other request needs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php');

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

    $ids = array_map('intval', array_merge(array($keep_id), $merged_ids));
    $in = implode(',', $ids);
    // Neither a yes nor an order of an earlier holder of a number is the
    // person's; a no of one still counts, as for every reader of the log.
    $rows = db_items(
        "SELECT id, created_at, contact_id, channel, purpose, status, source, ip, user_agent
        FROM consent_log
        WHERE (channel = 'sms')
            AND (contact_id IN (" . $in . "))" . pg_contact_since_sql('consent_log', $ids, '', "consent_log.status = 'refused'"));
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
        "SELECT orders.id, orders.contact_id, orders.order_date, orders.billing_phone_number, orders.billing_country
        FROM orders
        WHERE (orders.contact_id IN (" . $in . ")) AND " . pg_sms_checkout_order_sql('orders'));
    (is_array($contacts) && is_array($placed)) or output_error(lang('Query failed.'));
    $contacts = array_column($contacts, null, 'id');
    $mobiles = array();
    $orders = array();

    foreach ($contacts as $id => $contact) {
        $mobiles[(int) $id] = pg_sms_number($contact['mobile_phone'], pg_sms_contact_countries($contact));
    }

    foreach (pg_contact_since_rows('orders', $placed) as $order) {
        if ((int) $order['contact_id'] === 0) {
            continue;
        }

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
 * The column that says when a holder's rows were made: '' when the table
 * has none, null for rows a nightly pass works out again, which are today's
 * holder's whenever they were made. Pure.
 *
 * @param string $table
 * @param array  $holder one of pg_contact_holders()
 * @return string|null
 */
function pg_contact_holder_day($table, array $holder)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
    $old = pg_privacy_old_tables()[$table] ?? null;

    if ($old === null) {
        return (string) ($holder['day'] ?? '');
    }

    return $old[2] ? $old[1] : null;
}

/**
 * The rows of one holder with a column for the contact that stay where they
 * are: made before their number was today's holder's.
 *
 * @param string $table
 * @param array  $holder one of pg_contact_holders()
 * @param array  $since  number => day (pg_contact_since_list())
 * @return int[] ids of the rows
 */
function pg_contact_holder_left($table, array $holder, array $since)
{
    $day = pg_contact_holder_day($table, $holder);

    if (!$since || ($day === null)) {
        return array();
    }

    if ($table === 'erp_accounts') {
        $numbers = array_keys($since);

        return array_values(array_diff(
            array_map('intval', (array) db_values("SELECT id FROM erp_accounts WHERE contact_id IN (" . implode(',', $numbers) . ")")),
            array_keys(pg_contact_account_held($numbers)),
            ...array_map('pg_contact_account_all', $numbers)
        ));
    }

    $where = pg_contact_since_older($holder['column'], $day, $since);

    foreach (isset($holder['type']) ? $holder['type'] : array() as $type_column => $type_value) {
        $where .= " AND (" . $type_column . " = '" . e($type_value) . "')";
    }

    if ($table !== 'orders') {
        return array_map('intval', (array) db_values("SELECT id FROM " . $table . " WHERE " . $where));
    }

    // The order of a fee not paid yet has no day of its own.
    $rows = pg_contact_since_rows('orders', (array) db_items("SELECT id, contact_id, order_date FROM orders WHERE " . $where));

    return array_map('intval', array_column(array_filter($rows, function ($row) {
        return (int) $row['contact_id'] === 0;
    }), 'id'));
}

/**
 * Of the merged contacts, those that had their number when a record was
 * made: only their ids in it are re-pointed.
 *
 * @param int[] $merged_ids
 * @param int   $at
 * @return int[]
 */
function pg_contact_merge_holding(array $merged_ids, $at)
{
    return array_values(array_filter($merged_ids, function ($id) use ($at) {
        return pg_contact_since_holds($id, $at);
    }));
}

/**
 * The rows that stay where they are, once those with a tie go by its day: a
 * channel tied to the merged contact by hand, and the browsers and visits of
 * the visitor journey.
 *
 * @param string $table
 * @param int[]  $ids   pg_contact_holder_left()
 * @param array  $since number => day (pg_contact_since_list())
 * @return int[]
 */
function pg_contact_merge_left_tied($table, array $ids, array $since)
{
    if ($table === 'ws_channels') {
        return array_values(array_diff($ids, array_keys(pg_contact_since_channels_tied($since, $ids))));
    }

    $sides = pg_contact_since_browser_sides($since, pg_contact_since_browser_days($table, array_keys($since)));

    return array_values(array_unique(array_merge(array_diff($ids, $sides['theirs']), $sides['earlier'])));
}

/**
 * Every record a merge leaves where it is, because an earlier holder of the
 * merged number made it. Asked before the merged contacts are deleted.
 *
 * @param array $merged_ids the contacts merged away
 * @return array holder key => table and ids of the records; the result of a
 *               flow's box is counted as its run
 */
function pg_contact_merge_left(array $merged_ids)
{
    $since = pg_contact_since_list($merged_ids);
    $left = array();

    foreach ($since ? pg_contact_holders() : array() as $key => $holder) {
        $table = isset($holder['table']) ? $holder['table'] : $key;

        if (!in_array($holder['merge'], array('move', 'one', 'cells', 'flow'), true) || !pg_schema_has($table, $holder['column'])) {
            continue;
        }

        $ids = array();

        if ($holder['merge'] === 'cells') {
            foreach (pg_contact_holders_wtable_rows(array_keys($since), $table) as $row) {
                $stay = array_diff(array_keys($since), pg_contact_merge_holding(array_keys($since), $row['made']));

                if (pg_contact_wtable_cells_moved($row['types'], $row['cells'], $stay, 0) !== null) {
                    $ids[] = (int) $row['id'];
                }
            }
        } elseif ($holder['merge'] === 'flow') {
            foreach (pg_contact_holders_flow_rows(array_keys($since), $table, $holder['column'], $holder['day']) as $row) {
                $stay = array_diff(array_keys($since), pg_contact_merge_holding(array_keys($since), $row['made']));

                if (pg_contact_flow_row_moved($table, $row, $stay, 0) !== null) {
                    $ids[] = (int) $row['record'];
                }
            }
        } else {
            $ids = pg_contact_merge_left_tied($table, pg_contact_holder_left($table, $holder, $since), $since);
        }

        if ($ids) {
            $left[$key] = array('table' => ($table === 'ws_flow_run_steps') ? 'ws_flow_runs' : $table, 'ids' => array_values(array_unique($ids)));
        }
    }

    return $left;
}

/**
 * How many records pg_contact_merge_left() names, each once. Pure.
 *
 * @param array $left
 * @return int
 */
function pg_contact_merge_left_records(array $left)
{
    $records = array();

    foreach ($left as $entry) {
        foreach ($entry['ids'] as $id) {
            $records[$entry['table'] . ' ' . $id] = true;
        }
    }

    return count($records);
}

/**
 * Re-points the rows of every "move" and "one" holder from the merged
 * contacts to the contact that stays, but for the records an earlier holder
 * of a merged number made (pg_contact_merge_left()). Runs before the merged contacts are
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

    $left = pg_contact_merge_left($merged_ids);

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
            pg_contact_holders_move_flow($merged_ids, $keep_id, $table, $holder['column'], $holder['day']);
            continue;
        }

        $where = $holder['column'] . " IN (" . implode(',', $merged_ids) . ")"
            . (isset($left[$key]) ? " AND id NOT IN (" . implode(',', $left[$key]['ids']) . ")" : '');
        $values = array((string) $keep_id);

        foreach (isset($holder['type']) ? $holder['type'] : array() as $type_column => $type_value) {
            $where .= " AND " . $type_column . " = ?";
            $values[] = $type_value;
        }

        // The card that stays names the account the merged contact's card
        // named, however many move with it, and never one found under its
        // own number, which may be an earlier holder's. Written first: a
        // merge that stops here still finds the row to move.
        if (isset($holder['mirror']) && pg_schema_has('contacts', $holder['mirror'])) {
            $row_id = (int) key(pg_contact_account_held($merged_ids, true));

            if ($row_id > 0) {
                db_q("UPDATE contacts SET " . $holder['mirror'] . " = ? WHERE id = ?", array((string) $row_id, (string) $keep_id)) or output_error(lang('Query failed.'));
            }
        }

        // The order's answer in the API names the contact that stays now.
        $stamp = ($table === 'orders') ? ', ' . pg_order_touch_placed_sql() : '';

        db_q("UPDATE " . $table . " SET " . $holder['column'] . " = ?" . $stamp . " WHERE " . $where, $values) or output_error(lang('Query failed.'));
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
 * so a run that waits finds the contact that stays; the ids of an earlier
 * holder of a merged number stay.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_flow_runs | ws_flow_run_steps | ws_scheduled_queue | ws_events_in
 * @param string $column      its JSON column
 * @param string $day         the holder's day
 * @return void
 */
function pg_contact_holders_move_flow(array $merged_ids, $keep_id, $table, $column, $day)
{
    foreach (pg_contact_holders_flow_rows($merged_ids, $table, $column, $day) as $row) {
        $kept = pg_contact_flow_row_moved($table, $row, pg_contact_merge_holding($merged_ids, $row['made']), $keep_id);
        $json = ($kept === null) ? false : json_encode($kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json !== false) {
            db_q("UPDATE " . $table . " SET " . $column . " = ? WHERE id = ? AND " . pg_contact_flow_open_sql($table), array($json, (string) $row['id'])) or output_error(lang('Query failed.'));
        }
    }
}

/**
 * Which rows a flow still goes on with. A run's context is read while the
 * run is open, or failed (its box may be tried again); a finished run keeps
 * what it was started with. The values of a box are read once it is done,
 * and a queued start or event until it is taken. Pure.
 *
 * @param string $table
 * @return string condition, '' for another table
 */
function pg_contact_flow_open_sql($table)
{
    $open = array(
        'ws_flow_runs'       => "status IN ('running', 'waiting', 'failed')",
        'ws_flow_run_steps'  => "status = 'done' AND run_id IN (SELECT id FROM ws_flow_runs WHERE status IN ('running', 'waiting', 'failed'))",
        'ws_scheduled_queue' => "status IN ('waiting', 'taken')",
        'ws_events_in'       => "taken_at = 0",
    );

    return $open[$table] ?? '';
}

/**
 * The JSON of one row of pg_contact_holders_flow_rows() with the contacts
 * pointed at another one. Pure.
 *
 * @param string $table
 * @param array  $row   kept (the decoded JSON), event
 * @param int[]  $ids   the contacts to re-point
 * @param int    $to
 * @return array|null null when nothing changed
 */
function pg_contact_flow_row_moved($table, array $row, array $ids, $to)
{
    $kept = $row['kept'];

    if ($table === 'ws_flow_runs') {
        return pg_contact_flow_context_moved($kept, $ids, $to);
    }

    if ($table === 'ws_events_in') {
        return pg_contact_flow_payload_moved((string) $row['event'], $kept, $ids, $to);
    }

    $part = ($table === 'ws_flow_run_steps') ? 'data' : 'payload';
    $moved = is_array($kept[$part] ?? null) ? pg_contact_flow_payload_moved((string) ($kept['event'] ?? ''), $kept[$part], $ids, $to) : null;

    return ($moved === null) ? null : array_merge($kept, array($part => $moved));
}

/**
 * The rows a flow still goes on with whose JSON may name one of the
 * contacts, narrowed by the text JSON writes for an id and decoded.
 *
 * @param int[]  $ids
 * @param string $table
 * @param string $column its JSON column
 * @param string $day    the holder's day; a box's result has its run's
 * @return array[] id, kept (array), event, made, record (the row, or the run
 *                 of a box's result)
 */
function pg_contact_holders_flow_rows(array $ids, $table, $column, $day)
{
    $open = pg_contact_flow_open_sql($table);

    if ($open === '') {
        return array();
    }

    $where = array();

    foreach ($ids as $id) {
        foreach (array(':' . (int) $id . ',', ':' . (int) $id . '}', ':"' . (int) $id . '"') as $written) {
            $where[] = $column . " LIKE '%" . $written . "%'";
        }
    }

    $step = ($table === 'ws_flow_run_steps');
    $rows = array();

    foreach ((array) db_items("SELECT id, " . $column . " AS kept, "
        . (($table === 'ws_events_in') ? 'event' : "''") . " AS event, "
        . ($step ? "run_id" : "id") . " AS record, "
        . ($step ? "(SELECT ws_flow_runs." . $day . " FROM ws_flow_runs WHERE ws_flow_runs.id = ws_flow_run_steps.run_id)" : $day) . " AS made
        FROM " . $table . " WHERE " . $open . " AND (" . implode(' OR ', $where) . ")") as $row) {
        $row['kept'] = json_decode((string) $row['kept'], true);

        if (is_array($row['kept'])) {
            $rows[] = $row;
        }
    }

    return $rows;
}

/**
 * Re-points the contact links in workflow table cells; each row is written
 * against the revision it was read at and read again, up to three times,
 * when it changed meanwhile. The bumped revision tells an open screen to
 * reload the row. The rows in the tables' bins (ws_wtable_row_bin) are
 * re-pointed the same way, so a restored row links to the contact that
 * stays. A link of an earlier holder of a merged number stays.
 *
 * @param int[]  $merged_ids  the contacts merged away, none of them the one that stays
 * @param int    $keep_id     the contact that stays
 * @param string $table       ws_wtable_rows | ws_wtable_row_bin
 * @return void
 */
function pg_contact_holders_move_wtable_cells(array $merged_ids, $keep_id, $table = 'ws_wtable_rows')
{
    $pending = null;

    for ($attempt = 0; ($attempt < 3) && ($pending !== array()); $attempt++) {
        $rows = pg_contact_holders_wtable_rows($merged_ids, $table, $pending);
        $pending = array();

        foreach ($rows as $row) {
            $cells = pg_contact_wtable_cells_moved($row['types'], $row['cells'], pg_contact_merge_holding($merged_ids, $row['made']), $keep_id);
            $json = ($cells === null) ? false : json_encode((object) $cells, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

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

/**
 * The workflow table rows whose cells may link to one of the contacts,
 * narrowed by the text JSON writes for an id (after a colon, before a comma
 * or the closing brace) and decoded.
 *
 * @param int[]      $ids
 * @param string     $table ws_wtable_rows | ws_wtable_row_bin
 * @param int[]|null $only  ids of the rows to read again
 * @return array[] id, revision, cells (array), types (column id => type), made
 */
function pg_contact_holders_wtable_rows(array $ids, $table, $only = null)
{
    if (!in_array($table, array('ws_wtable_rows', 'ws_wtable_row_bin'), true) || !pg_schema_has('ws_wtable_columns', 'type') || !pg_schema_has($table, 'cells')) {
        return array();
    }

    $where = array();

    foreach ($ids as $id) {
        $where[] = "cells LIKE '%:" . (int) $id . ",%'";
        $where[] = "cells LIKE '%:" . (int) $id . "}%'";
    }

    $rows = array();
    $types = array();

    foreach ((array) db_items("SELECT id, table_id, revision, cells, created_at AS made FROM " . $table . " WHERE (" . implode(' OR ', $where) . ")"
        . ($only ? " AND id IN (" . implode(',', array_map('intval', $only)) . ")" : '')) as $row) {
        $table_id = (int) $row['table_id'];
        $row['cells'] = json_decode((string) $row['cells'], true);

        if (!is_array($row['cells'])) {
            continue;
        }

        if (!isset($types[$table_id])) {
            $types[$table_id] = array_column((array) db_items("SELECT id, type FROM ws_wtable_columns WHERE table_id = '" . $table_id . "'"), 'type', 'id');
        }

        $row['types'] = $types[$table_id];
        $rows[] = $row;
    }

    return $rows;
}
