<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the box of a flow that finds records of the site (kind
 * records_find): the orders, products, contacts, bookings, tasks, submitted
 * forms, cart quotes or ERP invoices that meet its conditions, found with the
 * flow owner's rights as they stand when the box runs. The kinds, their
 * fields and who may read them are those of the box that reads one record
 * (flow_record_get.php); the conditions are written and checked as those of
 * the box that reads table rows (flow_rows_get.php), over a field's key in
 * the place of a column's number. The database looks the records up: the
 * owner's reach is part of the query, so a record out of reach takes no place
 * of the list and is not counted. It gives how many met the conditions, the
 * list a For each box walks and the sum of one money field for each currency,
 * never added up across currencies.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most records counted and summed: past it the box says "more than" this
// many. The list is not touched by it.
define('WS_RECORDS_FIND_COUNT_MAX', 20000);

// The most characters of one text a listed record carries.
define('WS_RECORDS_FIND_TEXT_MAX', 500);

/* ---------------------------------------------------------------------------
   What each kind's conditions compare
   --------------------------------------------------------------------------- */

/**
 * The fields a condition may name on one kind of record, in the shape the
 * condition engine reads a table's columns in: key => id (the key), name,
 * type (text, number, date, status, checkbox), options (a status's choices)
 * and how (how the query compares it, ws_step_records_find_condition_sql()).
 * They are the fields the box that reads one record gives, money compared in
 * units (12.50); beside them each date's age in whole days of the site's
 * calendar, a product running low and an overdue invoice, each by the site's
 * own reading. A submitted form's answers are one text and no field here.
 * Pure but for lang().
 *
 * @param string $kind
 * @return array[]
 */
function ws_step_records_find_columns($kind)
{
    $out = array();
    $types = array('text' => 'text', 'number' => 'number', 'money' => 'number', 'bool' => 'checkbox', 'time' => 'date', 'day' => 'date');
    $texts = array('email' => 'email', 'order_number' => 'digits', 'follows_order_number' => 'digits', 'reference_code' => 'code', 'currency' => 'code');

    foreach ((ws_flow_record_get_fields()[(string) $kind]['fields'] ?? array()) as $key => $field) {
        if (!isset($types[$field[0]])) {
            continue;
        }

        $choices = ws_step_records_find_choices($kind, $key);
        $out[$key] = array(
            'id'      => $key,
            'name'    => (string) $field[2],
            'type'    => $choices ? 'status' : $types[$field[0]],
            'options' => $choices ? array('choices' => $choices) : array(),
            'how'     => $choices ? 'choice' : (($field[0] === 'text') ? ($texts[$key] ?? 'text') : $field[0]),
        );

        if (in_array($field[0], array('time', 'day'), true)) {
            $out[$key . '_age'] = array(
                'id' => $key . '_age', 'type' => 'number', 'options' => array(), 'how' => $field[0] . '_age', 'of' => $key,
                'name' => lang(array('string' => '{var:1}: days since', 'vars' => (string) $field[2])),
            );
        }
    }

    if ($kind === 'product') {
        $out['low_stock'] = array('id' => 'low_stock', 'name' => lang('Running low'), 'type' => 'checkbox', 'options' => array(), 'how' => 'ready');
    }

    if ($kind === 'erp_invoice') {
        $out['overdue'] = array('id' => 'overdue', 'name' => lang('Overdue'), 'type' => 'checkbox', 'options' => array(), 'how' => 'ready');
    }

    return $out;
}

/**
 * The values a field with a fixed list holds, none for every other field.
 * Pure but for lang().
 *
 * @param string $kind
 * @param string $key
 * @return array[] key, label
 */
function ws_step_records_find_choices($kind, $key)
{
    $labels = array();

    switch ($kind . '.' . $key) {
        case 'order.status':
            $labels = array('incomplete' => lang('Incomplete'), 'complete' => lang('Complete'), 'exported' => lang('Exported'), 'cancelled' => lang('Cancelled'));
            break;

        case 'order.follows_kind':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
            $labels = pg_order_follow_kind_labels();
            break;

        case 'booking.status':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

            foreach (pg_booking_agenda_status_badges() as $status => $badge) {
                // A place held for a visitor still booking is no booking yet.
                if ($status !== 'held') {
                    $labels[$status] = $badge[0];
                }
            }
            break;

        case 'task.status':
            $labels = ws_task_statuses();
            break;

        case 'task.priority':
            $labels = ws_task_priorities();
            break;

        case 'cart_quote.status':
            foreach (pg_cart_quote_statuses() as $status) {
                $labels[$status] = pg_cart_quote_state_label($status);
            }
            break;

        case 'erp_invoice.status':
            $labels = ws_flow_record_get_invoice_words('status');
            break;

        case 'erp_invoice.direction':
            $labels = ws_flow_record_get_invoice_words('direction');
            break;

        case 'erp_invoice.document':
            $labels = ws_flow_record_get_invoice_words('document');
            break;
    }

    $out = array();

    foreach ($labels as $value => $label) {
        $out[] = array('key' => (string) $value, 'label' => (string) $label);
    }

    return $out;
}

/**
 * The money fields of a kind, which a box may sum. Pure but for lang().
 *
 * @param string $kind
 * @return string[] key => label
 */
function ws_step_records_find_sums($kind)
{
    $out = array();

    foreach ((ws_flow_record_get_fields()[(string) $kind]['fields'] ?? array()) as $key => $field) {
        if ($field[0] === 'money') {
            $out[$key] = (string) $field[2];
        }
    }

    return $out;
}

/**
 * ws_wtable_where_fault_text() of a record's field. Pure but for lang().
 *
 * @param array  $column ws_step_records_find_columns() item
 * @param string $fault  ws_wtable_where_value_fault()
 * @param string $value  as typed
 * @return string
 */
function ws_step_records_find_fault_text($column, $fault, $value)
{
    $name = (string) ($column['name'] ?? '');
    $shown = mb_substr(trim((string) $value), 0, 60);

    switch ((string) $fault) {
        case 'operator':
            return lang(array('string' => 'The field “{var:1}” cannot be compared that way.', 'vars' => $name));

        case 'empty_value':
            return lang('Give the value it compares with.');

        case 'not_number':
            return lang(array('string' => 'The field “{var:1}” holds numbers, written as 12.5: “{var:2}” is not one.', 'vars' => array($name, $shown)));

        case 'not_date':
            return lang(array('string' => 'The field “{var:1}” holds dates, written as 2026-11-09 or 2026-11-09 14:30: “{var:2}” is not one.', 'vars' => array($name, $shown)));

        case 'not_status':
            return lang(array('string' => 'The field “{var:1}” is never “{var:2}”.', 'vars' => array($name, $shown)));

        case 'not_checkbox':
            return lang(array('string' => 'The field “{var:1}” is a yes or no: compare it with 1 (yes) or 0 (no).', 'vars' => $name));
    }

    return '';
}

/* ---------------------------------------------------------------------------
   A condition as SQL
   --------------------------------------------------------------------------- */

/**
 * Midnight that begins the day $days after today in the site's time zone,
 * counted on the calendar, so a day of 23 or 25 hours is one day.
 *
 * @param int $now
 * @param int $days
 * @return int unix time
 */
function ws_step_records_find_midnight($now, $days)
{
    return (int) mktime(0, 0, 0, (int) date('n', $now), (int) date('j', $now) + (int) $days, (int) date('Y', $now));
}

/**
 * One condition as SQL, by the rules ws_wtable_where_holds() compares a cell
 * by: "is not" holds for an empty field and a size never does, a date is
 * compared at the coarser of the two, and a value of the run that does not
 * fit the field holds for no record. The value is never put in unread: a
 * number and a date are written anew from what was read of them, a text is
 * escaped. Pure but for the time zone and the connection e() escapes for.
 *
 * @param array  $column ws_step_records_find_columns() item
 * @param string $sql    the field's column or expression, written by
 *                       ws_step_records_find_source(), never input
 * @param string $op
 * @param string $value  filled in
 * @param int    $now
 * @return string one SQL condition, in brackets
 */
function ws_step_records_find_condition_sql($column, $sql, $op, $value, $now)
{
    $never = '(0 = 1)';
    $value = trim((string) $value);

    if (!in_array($op, ws_wtable_where_type_operators($column['type']), true)
        || (ws_wtable_where_takes_value($op) && (ws_wtable_where_value_fault($column, $op, $value) !== ''))) {
        return $never;
    }

    switch ($column['how']) {
        case 'text':
        case 'code':
        case 'digits':
        case 'email':
            return ws_step_records_find_text_sql($column['how'], $sql, $op, $value);

        case 'choice':
            if (!ws_wtable_where_takes_value($op)) {
                return "(COALESCE(" . $sql . ", '') " . (($op === 'empty') ? '=' : '<>') . " '')";
            }

            return ($op === 'eq') ? "(" . $sql . " = '" . e($value) . "')" : "(COALESCE(" . $sql . ", '') <> '" . e($value) . "')";

        case 'bool':
        case 'ready':
            $yes = (((int) ws_wtable_where_value($column, $value)) === 1) === ($op === 'eq');
            $holds = ($column['how'] === 'bool') ? $sql . ' = 1' : $sql;

            return $yes ? '(' . $holds . ')' : '(NOT COALESCE((' . $holds . '), 0))';

        case 'number':
        case 'money':
            return ws_step_records_find_number_sql($sql, $op, $value, ($column['how'] === 'money') ? 100 : 1);

        case 'time':
        case 'day':
            return ws_step_records_find_date_sql($column['how'], $sql, $op, $value);

        case 'time_age':
        case 'day_age':
            return ws_step_records_find_age_sql(substr($column['how'], 0, -4), $sql, $op, $value, $now);
    }

    return $never;
}

/**
 * A condition on a text field. The collation folds case and accents; the
 * dotless and the dotted i, which it keeps apart, are folded beside it where
 * the word has one. A code, an address and digits are compared as they are,
 * so their index is read. An erased person's address is kept as a hash: it
 * counts as empty, and no condition tells anything of it.
 *
 * @param string $how   text, code, digits or email
 * @param string $sql
 * @param string $op
 * @param string $value
 * @return string
 */
function ws_step_records_find_text_sql($how, $sql, $op, $value)
{
    $empty = "(" . $sql . " IS NULL OR TRIM(" . $sql . ") = '')";
    $erased = "(CHAR_LENGTH(" . $sql . ") = 64 AND " . $sql . " NOT LIKE '%@%')";

    if ($how === 'email') {
        $empty = "(" . $empty . " OR " . $erased . ")";
    }

    if ($op === 'empty') {
        return $empty;
    }

    if ($op === 'not_empty') {
        return '(NOT ' . $empty . ')';
    }

    if ($how === 'digits') {
        // A number column beside a text reads "12a" as 12.
        $is = preg_match('/^(0|[1-9]\d{0,18})$/', $value) ? "(" . $sql . " = " . $value . ")" : '(0 = 1)';
    } else {
        $is = "(" . $sql . " = '" . e($value) . "')";
    }

    if (($op === 'eq') || ($op === 'neq')) {
        if (($how === 'text') && preg_match('/[iIıİ]/u', $value)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            $is = "(" . $is . " OR " . ws_step_records_find_folded_sql($sql) . " = '" . e(ws_fold($value)) . "')";
        }

        // An address asked for by itself has an @ and matches no hash.
        if (($how === 'email') && (strpos($value, '@') === false)) {
            $is = '(0 = 1)';
        }

        return ($op === 'eq') ? $is : '(NOT COALESCE(' . $is . ', 0))';
    }

    if ($op === 'starts') {
        $like = e(escape_like($value)) . '%';
        $found = "(" . $sql . " LIKE '" . $like . "'";

        if (($how === 'text') && preg_match('/[iIıİ]/u', $value)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

            $found .= " OR " . ws_step_records_find_folded_sql($sql) . " LIKE '" . e(escape_like(ws_fold($value))) . "%'";
        }

        $found .= ')';
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');

        $found = ws_text_like_sql($sql, $value);
    }

    return ($how === 'email') ? "(" . $found . " AND NOT " . $erased . ")" : $found;
}

/**
 * A text column with its dotted and dotless i made one, as ws_text_like_sql()
 * reads it.
 *
 * @param string $sql
 * @return string
 */
function ws_step_records_find_folded_sql($sql)
{
    return "REPLACE(REPLACE(CONVERT(" . $sql . " USING utf8mb4), 'İ', 'i'), 'ı', 'i')";
}

/**
 * A condition on a number: only a missing one is empty, and 0 is a number.
 * Pure.
 *
 * @param string $sql
 * @param string $op
 * @param string $value a machine figure, read already
 * @param int    $scale 100 for money kept in minor units
 * @return string
 */
function ws_step_records_find_number_sql($sql, $op, $value, $scale)
{
    if ($op === 'empty') {
        return '(' . $sql . ' IS NULL)';
    }

    if ($op === 'not_empty') {
        return '(' . $sql . ' IS NOT NULL)';
    }

    // Past what any column holds, the sign alone decides.
    $number = max(-1e15, min(1e15, (float) $value * $scale));
    $figure = rtrim(rtrim(sprintf('%.4F', $number), '0'), '.');
    $figure = in_array($figure, array('-0', ''), true) ? '0' : $figure;

    // Every number of a record is whole. MariaDB rounds a fraction to the type
    // of an indexed column, and = 2.5 would find 3.
    if ((strpos($figure, '.') !== false) && in_array($op, array('eq', 'neq'), true)) {
        return ($op === 'eq') ? '(0 = 1)' : '(1 = 1)';
    }

    if ($op === 'neq') {
        return '(' . $sql . ' IS NULL OR ' . $sql . ' <> ' . $figure . ')';
    }

    $signs = array('eq' => '=', 'lt' => '<', 'gt' => '>', 'lte' => '<=', 'gte' => '>=');

    return '(' . $sql . ' ' . $signs[$op] . ' ' . $figure . ')';
}

/**
 * A condition on a date: a unix time, whose value names a day or a minute of
 * it on the site's clock, or a DATE column, compared by the day.
 *
 * @param string $how   time or day
 * @param string $sql
 * @param string $op
 * @param string $value YYYY-MM-DD, or with a time
 * @return string
 */
function ws_step_records_find_date_sql($how, $sql, $op, $value)
{
    $none = ($how === 'time') ? "(COALESCE(" . $sql . ", 0) = 0)" : "(" . $sql . " IS NULL OR " . $sql . " < '1000-01-01')";

    if ($op === 'empty') {
        return $none;
    }

    if ($op === 'not_empty') {
        return '(NOT ' . $none . ')';
    }

    $date = (string) ws_wtable_where_value(array('type' => 'date'), $value);

    if ($how === 'day') {
        // A year MySQL keeps no date of holds for none.
        $day = substr($date, 0, 10);
        $signs = array('eq' => '=', 'lt' => '<', 'gt' => '>', 'lte' => '<=', 'gte' => '>=');

        if ($day < '1000-01-01') {
            return '(0 = 1)';
        }

        return ($op === 'neq') ? "(" . $none . " OR " . $sql . " <> '" . $day . "')"
            : "(" . $sql . " >= '1000-01-01' AND " . $sql . " " . $signs[$op] . " '" . $day . "')";
    }

    $parts = array_map('intval', preg_split('/[- :]/', $date));
    $from = isset($parts[3]) ? mktime($parts[3], $parts[4], 0, $parts[1], $parts[2], $parts[0]) : mktime(0, 0, 0, $parts[1], $parts[2], $parts[0]);
    $to = isset($parts[3]) ? $from + 60 : mktime(0, 0, 0, $parts[1], $parts[2] + 1, $parts[0]);

    return ws_step_records_find_between_sql($sql, $op, (int) $from, (int) $to);
}

/**
 * A unix time against a stretch of time taken as one: is within it, before
 * it, after it. 0 and NULL are no time. Pure.
 *
 * @param string $sql
 * @param string $op
 * @param int    $from inclusive
 * @param int    $to   exclusive
 * @return string
 */
function ws_step_records_find_between_sql($sql, $op, $from, $to)
{
    $from = max(1, (int) $from);
    $to = max(1, (int) $to);

    switch ($op) {
        case 'eq':
            return '(' . $sql . ' >= ' . $from . ' AND ' . $sql . ' < ' . $to . ')';

        case 'neq':
            return '(' . $sql . ' IS NULL OR ' . $sql . ' < ' . $from . ' OR ' . $sql . ' >= ' . $to . ')';

        case 'lt':
            return '(' . $sql . ' > 0 AND ' . $sql . ' < ' . $from . ')';

        case 'lte':
            return '(' . $sql . ' > 0 AND ' . $sql . ' < ' . $to . ')';

        case 'gt':
            return '(' . $sql . ' >= ' . $to . ')';

        default:
            return '(' . $sql . ' >= ' . $from . ')';
    }
}

/**
 * A condition on a date's age: whole days of the site's calendar from the
 * date's day to today, below zero for a day ahead. Written as a condition on
 * the date itself, so its index is read. A record without the date has no
 * age.
 *
 * @param string $how   time or day
 * @param string $sql   the date's column
 * @param string $op
 * @param string $value a machine figure, read already
 * @param int    $now
 * @return string
 */
function ws_step_records_find_age_sql($how, $sql, $op, $value, $now)
{
    if (!ws_wtable_where_takes_value($op)) {
        return ws_step_records_find_date_sql($how, $sql, $op, '');
    }

    $days = max(-40000.0, min(40000.0, (float) $value));

    // An age is a whole number: 2.5 is none, and past it begins at 3.
    if (floor($days) !== $days) {
        if ($op === 'eq') {
            return '(0 = 1)';
        }

        if ($op === 'neq') {
            return '(1 = 1)';
        }

        $older = in_array($op, array('gt', 'gte'), true);
        $days = $older ? ceil($days) : floor($days);
        $op = $older ? 'gte' : 'lte';
    }

    // The older a record, the earlier its date.
    $turned = array('eq' => 'eq', 'neq' => 'neq', 'lt' => 'gt', 'gt' => 'lt', 'lte' => 'gte', 'gte' => 'lte');
    $from = ws_step_records_find_midnight($now, -(int) $days);

    if ($how === 'day') {
        $day = date('Y-m-d', $from);

        return ($day < '1000-01-01') ? '(0 = 1)' : ws_step_records_find_date_sql('day', $sql, $turned[$op], $day);
    }

    return ws_step_records_find_between_sql($sql, $turned[$op], $from, ws_step_records_find_midnight($now, 1 - (int) $days));
}

/* ---------------------------------------------------------------------------
   The records in the owner's reach
   --------------------------------------------------------------------------- */

/**
 * The tasks a person may read as a record, as SQL over ws_tasks t:
 * ws_can_edit_task() for the whole table at once, which is what the box that
 * reads one task asks. The channels are those the person reads; a discussion,
 * a direct message and a mailbox's or an assistant's room are asked one by
 * one, as the rule asks them.
 *
 * @param array $viewer
 * @return string
 */
function ws_step_records_find_task_reach($viewer)
{
    if (empty($viewer['member'])) {
        return '0 = 1';
    }

    $me = (int) $viewer['id'];
    $own = "t.creator_id = '" . $me . "' OR EXISTS (SELECT 1 FROM ws_task_assignees sa WHERE sa.task_id = t.id AND sa.user_id = '" . $me . "')";
    $lead = array_filter(array_map('intval', (array) ws_lead_task_departments($me)));
    $led = $lead ? 't.department_id IN (' . implode(',', $lead) . ')' : '0 = 1';

    $channels = array_map('intval', array_keys(ws_timeline_channels($viewer)));

    foreach ((array) db_items("SELECT c.* FROM ws_channels c
        INNER JOIN ws_channel_members m ON m.channel_id = c.id AND m.user_id = '" . $me . "'
        WHERE c.kind IN ('thread', 'mailbox', 'direct', 'assistant')
            AND EXISTS (SELECT 1 FROM ws_tasks t WHERE t.channel_id = c.id AND " . ws_task_live_sql('t') . ")") as $channel) {
        if (ws_can_read_channel($viewer, $channel)) {
            $channels[] = (int) $channel['id'];
        }
    }

    $seen = ($channels ? 't.channel_id IN (' . implode(',', $channels) . ')' : '0 = 1')
        . ' OR (t.channel_id = 0 AND ' . (!empty($viewer['board']) ? '1 = 1' : $led) . ')';
    $edits = (!empty($viewer['assign']) || ((int) $viewer['role'] < 3)) ? '1 = 1' : $led;

    return '(' . $own . ' OR ((' . $seen . ') AND ' . $edits . '))';
}

/**
 * Where a kind's records are looked up: the table and what it is joined
 * with, the record's id, the condition that keeps them to what this person
 * may read, the currency its money is in and the columns each field reads.
 * What a kind may be read at all is asked before
 * (ws_step_record_get_kind_allowed()).
 *
 * @param array  $viewer the flow's owner
 * @param string $kind
 * @param int    $page_id the picked form, 0 for none
 * @param int    $now
 * @return array|null from, id, reach, currency, ready (key => SQL of a
 *                    condition of the site's own), sql (field key => SQL)
 */
function ws_step_records_find_source($viewer, $kind, $page_id, $now)
{
    $alias = array('order' => 'orders', 'product' => 'products', 'contact' => 'contacts', 'booking' => 'b', 'task' => 't',
        'form' => 'f', 'cart_quote' => 'q', 'erp_invoice' => 'i')[$kind] ?? '';

    if ($alias === '') {
        return null;
    }

    $own = array();
    $ready = array();
    $reach = '1 = 1';
    $base = "'" . e(defined('BASE_CURRENCY_CODE') ? pg_order_currency_code(BASE_CURRENCY_CODE) : '') . "'";
    $currency = $base;

    switch ($kind) {
        case 'order':
            $from = 'orders';
            // What an order's amounts are in; currency_code is what the
            // visitor was shown.
            $currency = pg_order_charged_ready() ? "IF(orders.charged_currency = '', " . $base . ", orders.charged_currency)" : $base;
            // As ws_step_record_get_order_row() gives them.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
            $follows = pg_order_send_again_ready();
            $own['own_sale'] = $follows ? substr(pg_order_own_sale_sql('orders'), strlen(' AND ')) : '1';
            $own['follows_kind'] = $follows ? 'orders.follows_kind' : "''";
            $own['follows_order_number'] = $follows ? '(SELECT followed.order_number FROM orders AS followed WHERE (orders.follows_order_id > 0) AND (followed.id = orders.follows_order_id))' : 'NULL';
            $own['return_paid'] = pg_order_return_paid_ready() ? 'orders.return_paid' : '0';
            break;

        case 'product':
            $from = 'products';
            $reach = pg_catalog_bin_ready() ? "products.recycled = '0'" : '1 = 1';
            break;

        case 'contact':
            $from = 'contacts';
            $reach = ((int) $viewer['role'] >= 3) ? pg_contact_owner_sql((int) $viewer['id'], 'contacts.id') : '1 = 1';
            break;

        case 'booking':
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
            $from = 'bookings AS b LEFT JOIN booking_services AS s ON s.id = b.service_id';
            $own['service'] = 's.name';
            $scope = pg_booking_agenda_user_scope(array('id' => (int) $viewer['id'], 'role' => (int) $viewer['role']));
            // A person without a place on the agenda (false, or a staff
            // number that is none) reaches no booking.
            $reach = "b.status <> 'held'" . (($scope === null) ? '' : (((int) $scope > 0) ? " AND b.staff_id = '" . (int) $scope . "'" : ' AND 0 = 1'));
            break;

        case 'task':
            $from = 'ws_tasks AS t';
            $reach = ws_task_live_sql('t') . ' AND ' . ws_step_records_find_task_reach($viewer);
            break;

        case 'form':
            // The folders are asked as each submission is
            // (pg_folder_edit_access()).
            $from = 'forms AS f INNER JOIN page AS p ON p.page_id = f.page_id';
            $folders = ((int) $viewer['role'] < 3) ? null : array_map('intval', get_folders_that_user_has_access_to((int) $viewer['id']));
            $reach = (($folders === null) ? '1 = 1' : 'f.page_id IN (SELECT page.page_id FROM page WHERE ' . pg_page_judged_folder_sql($folders) . ')')
                . (((int) $page_id > 0) ? " AND f.page_id = '" . (int) $page_id . "'" : '');
            break;

        case 'cart_quote':
            $from = 'cart_quotes AS q LEFT JOIN contacts AS c ON c.id = q.contact_id';
            $statuses = "'" . implode("', '", array_map('e', pg_cart_quote_statuses())) . "'";
            // pg_cart_quote_state().
            $own = array(
                'status'     => "(CASE WHEN q.status NOT IN (" . $statuses . ") THEN 'cancelled'"
                    . " WHEN q.status = 'open' AND q.valid_until > 0 AND q.valid_until < " . (int) $now . " THEN 'expired' ELSE q.status END)",
                'ordered'    => "(q.status = 'ordered')",
                'lines'      => '(SELECT COUNT(*) FROM cart_quote_items AS l WHERE l.cart_quote_id = q.id)',
                'first_name' => 'c.first_name',
                'last_name'  => 'c.last_name',
                'company'    => 'c.company',
            );
            break;

        default:
            $today = date('Y-m-d', $now);
            $from = 'erp_invoices AS i';
            $own['open_amount'] = ws_flow_record_get_invoice_open_sql($today);
            $currency = 'i.currency';
            // The returns of every invoice are joined for the overdue
            // question alone.
            $ready['overdue'] = "i.id IN (SELECT late.id FROM (SELECT i.id FROM erp_invoices AS i " . pg_erp_returns_join_sql($today)
                . " WHERE " . pg_erp_overdue_where_sql($today) . ") AS late)";
    }

    if ($kind === 'product') {
        $low = pg_product_low_stock_site_where();
        // Nothing is ever low without a threshold or a minimum.
        $ready['low_stock'] = ($low !== '') ? $low : '0 = 1';
    }

    $sql = array();

    foreach (ws_flow_record_get_fields()[$kind]['fields'] as $key => $field) {
        $sql[$key] = $own[$key] ?? $alias . '.' . $field[1];
    }

    return array('from' => $from, 'id' => $alias . '.id', 'alias' => $alias, 'reach' => $reach, 'currency' => $currency, 'ready' => $ready, 'sql' => $sql);
}

/**
 * The WHERE of the records a box looks for: the owner's reach, and the
 * conditions joined as the box joins them. A condition on a field the kind
 * does not have holds for none.
 *
 * @param array   $source     ws_step_records_find_source()
 * @param array[] $columns    ws_step_records_find_columns()
 * @param array[] $conditions ws_wtable_where_list(), filled in
 * @param string  $match      all or any
 * @param int     $now
 * @return string
 */
function ws_step_records_find_where_sql($source, $columns, $conditions, $match, $now)
{
    $parts = array();

    foreach ($conditions as $condition) {
        $column = $columns[$condition['column']] ?? null;
        $sql = $column ? ($source['ready'][$condition['column']] ?? ($source['sql'][$column['of'] ?? $condition['column']] ?? '')) : '';
        $parts[] = ($sql !== '') ? ws_step_records_find_condition_sql($column, $sql, $condition['op'], $condition['value'], $now) : '(0 = 1)';
    }

    return $source['reach'] . ($parts ? ' AND (' . implode(($match === 'any') ? ' OR ' : ' AND ', $parts) . ')' : '');
}

/* ---------------------------------------------------------------------------
   The box
   --------------------------------------------------------------------------- */

/**
 * The box's settings: the kind, the picked form, its conditions, which end
 * of the records comes first, how many its list holds at most and the money
 * field it sums. The newest record comes first where none is said. Pure.
 *
 * @param array $config
 * @return array record, page_id, match, where, dir, limit, sum
 */
function ws_step_records_find_normalize($config)
{
    $config = is_array($config) ? $config : array();
    $record = is_string($config['record'] ?? null) ? $config['record'] : '';
    $record = isset(ws_flow_record_get_fields()[$record]) ? $record : '';
    $page_id = $config['page_id'] ?? 0;
    $limit = $config['limit'] ?? 0;
    $limit = (is_bool($limit) || !is_numeric($limit)) ? 0 : (int) $limit;
    $sum = is_string($config['sum'] ?? null) ? $config['sum'] : '';

    return array(
        'record'  => $record,
        'page_id' => (($record === 'form') && is_numeric($page_id)) ? max(0, (int) $page_id) : 0,
    ) + ws_step_where_normalize($config) + array(
        'dir'     => (($config['dir'] ?? '') === 'asc') ? 'asc' : 'desc',
        'limit'   => ($limit <= 0) ? WS_FLOW_LOOP_ITEMS_MAX : min(WS_FLOW_LOOP_ITEMS_MAX, $limit),
        'sum'     => isset(ws_step_records_find_sums($record)[$sum]) ? $sum : '',
    );
}

/**
 * Checks a box that finds records with somebody's rights, the owner as they
 * publish and again each time the box runs: a kind they may read, a form
 * whose submissions they may read, and conditions that fit the kind's fields
 * (ws_step_where_refusal()).
 *
 * @param array $viewer the flow's owner
 * @param array $config ws_step_config_normalize('records_find')
 * @return array ok, error, paused, action (type, label and the box's settings)
 */
function ws_step_records_find_check($viewer, $config)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'paused' => false, 'action' => null);
    };

    $kind = (string) ($config['record'] ?? '');

    if (!ws_step_record_get_kind_allowed($viewer, $kind)) {
        return $refuse(ws_flow_list_refusal($viewer, 'reads', $kind) ?: lang('Choose a kind of record you may read.'));
    }

    if (((int) $config['page_id'] > 0) && !ws_flow_form_answer_forms($viewer, (int) $config['page_id'])) {
        return $refuse(lang('Choose a form whose submissions you may read.'));
    }

    $refusal = ws_step_where_refusal(ws_step_records_find_columns($kind), $config, false, true);

    if ($refusal !== '') {
        return $refuse($refusal);
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => array(
        'type'  => 'records_find',
        'label' => (string) ws_flow_record_get_fields()[$kind]['label'],
    ) + array_intersect_key($config, array_flip(array('record', 'page_id', 'match', 'where', 'dir', 'limit', 'sum'))));
}

/**
 * The values the box gives. Pure but for lang().
 *
 * @return array[] key, type, label
 */
function ws_step_records_find_outputs()
{
    return array(
        array('key' => 'count', 'type' => 'number', 'label' => lang('Records found')),
        array('key' => 'more', 'type' => 'number', 'label' => lang('More than were counted (1 or 0)')),
        array('key' => 'list', 'type' => 'text', 'label' => lang('Records (JSON list)')),
        array('key' => 'sum', 'type' => 'text', 'label' => lang('Sum per currency')),
        array('key' => 'sums', 'type' => 'text', 'label' => lang('Sums (JSON list)')),
    );
}

/**
 * The records listed as the box that reads one record reads each: its id and
 * its fields as texts, a long text cut. Pure but for the site's settings.
 *
 * @param string  $kind
 * @param array[] $rows
 * @param array[] $fields the picked form's, ws_flow_form_answer_fields()
 * @return array[] record_id, then the fields, then the answers
 */
function ws_step_records_find_items($kind, $rows, $fields = array())
{
    $items = array();

    foreach ($rows as $row) {
        $item = ws_step_record_get_data($kind, $row, $fields);
        unset($item['found']);

        foreach ($item as $key => $value) {
            if (is_string($value) && (mb_strlen($value) > WS_RECORDS_FIND_TEXT_MAX)) {
                $item[$key] = mb_substr($value, 0, WS_RECORDS_FIND_TEXT_MAX - 1) . '…';
            }
        }

        $items[] = $item;
    }

    return $items;
}

/**
 * The answers of the submissions listed, read at once for all of them. What
 * an answer points at keeps its code or id: its title takes questions of its
 * own, which the box that reads one record asks.
 *
 * @param array[] $rows forms rows
 * @return array[] the rows with __answers and __form_answers
 */
function ws_step_records_find_answers($rows)
{
    if (!$rows) {
        return array();
    }

    $fields = ws_flow_form_answer_fields_of(array_unique(array_column($rows, 'page_id')));
    $stored = array();

    foreach ((array) db_items("SELECT form_id, form_field_id, data FROM form_data
        WHERE form_id IN (" . implode(',', array_map('intval', array_column($rows, 'id'))) . ") ORDER BY id") as $answer) {
        $stored[(int) $answer['form_id']][(int) $answer['form_field_id']][] = (string) $answer['data'];
    }

    foreach ($rows as $place => $row) {
        $answers = $stored[(int) $row['id']] ?? array();
        $rows[$place]['__form_answers'] = $answers;
        $rows[$place]['__answers'] = ws_flow_form_answers_named($fields[(int) $row['page_id']] ?? array(), $answers);
    }

    return $rows;
}

/**
 * Sums as the box gives them: one text, "12.50 TRY, 3.00 EUR", and a list
 * whose items are a currency and its amount. Pure.
 *
 * @param array $sums currency => minor units
 * @return array sum, sums
 */
function ws_step_records_find_sums_said($sums)
{
    $texts = array();
    $items = array();

    ksort($sums);

    foreach ($sums as $currency => $minor) {
        $amount = ws_flow_record_get_money($minor);
        $texts[] = trim($amount . ' ' . $currency);
        $items[] = array('currency' => (string) $currency, 'amount' => $amount);
    }

    return array('sum' => implode(', ', $texts), 'sums' => (string) json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

/**
 * The query of the box's list, over the ids picked already or, where more
 * records met the conditions than were counted, over the first ones met.
 * Those are picked by their id alone and their columns read for the picked
 * ones, so a wide table is not sorted whole.
 *
 * @param string     $kind
 * @param array      $source ws_step_records_find_source()
 * @param string     $where  ws_step_records_find_where_sql()
 * @param array      $action dir, limit
 * @param int[]|null $ids    ws_step_records_find_picked()
 * @return string
 */
function ws_step_records_find_list_sql($kind, $source, $where, $action, $ids)
{
    $dir = ($action['dir'] === 'asc') ? 'ASC' : 'DESC';
    $columns = array($source['id'] . ' AS id');

    foreach (ws_flow_record_get_fields()[$kind]['fields'] as $key => $field) {
        // The answers of a form are read for all of the list at once.
        if ($field[0] !== 'answers') {
            $columns[$field[1]] = $source['sql'][$key] . ' AS ' . $field[1];
        }
    }

    // Reach is asked of the picked ids again: a right taken away between the
    // two queries is gone from both.
    $from = ($ids !== null)
        ? $source['from'] . " WHERE " . $source['id'] . " IN (" . implode(',', array_map('intval', $ids)) . ") AND " . $source['reach']
        : "(SELECT " . $source['id'] . " AS picked_id FROM " . $source['from'] . " WHERE " . $where . "
            ORDER BY " . $source['id'] . " " . $dir . " LIMIT " . (int) $action['limit'] . ") AS picked
        INNER JOIN " . $source['from'] . " ON " . $source['id'] . " = picked.picked_id";

    return "SELECT " . implode(', ', $columns) . "
        FROM " . $from . "
        ORDER BY " . $source['id'] . " " . $dir;
}

/**
 * The query that counts every record met, up to one past the most the box
 * counts, sums the money field for each currency and names the first
 * records of each. In one pass: a list ordered by id walks the whole table
 * where the records met lie far from its end, and their own index is read
 * here.
 *
 * @param array $source
 * @param string $where
 * @param array $action dir, limit, sum
 * @return string
 */
function ws_step_records_find_count_sql($source, $where, $action)
{
    $sum = (string) $action['sum'];

    return "SELECT met.currency, COUNT(*) AS records, SUM(met.amount) AS amount,
            SUBSTRING_INDEX(GROUP_CONCAT(met.id ORDER BY met.id " . (($action['dir'] === 'asc') ? 'ASC' : 'DESC') . "), ',', " . (int) $action['limit'] . ") AS ids
        FROM (SELECT " . $source['id'] . " AS id, " . (($sum !== '') ? $source['currency'] : "''") . " AS currency, "
        . (($sum !== '') ? 'COALESCE(' . $source['sql'][$sum] . ', 0)' : '0') . " AS amount
            FROM " . $source['from'] . " WHERE " . $where . " LIMIT " . (WS_RECORDS_FIND_COUNT_MAX + 1) . ") AS met
        GROUP BY met.currency";
}

/**
 * The ids of the box's list, from the first ones of each currency. Pure.
 *
 * @param array[] $met    the rows of ws_step_records_find_count_sql()
 * @param array   $action dir, limit
 * @return int[]|null null where the server cut the ids short
 *                    (group_concat_max_len)
 */
function ws_step_records_find_picked($met, $action)
{
    $ids = array();

    foreach ($met as $group) {
        $first = array_map('intval', explode(',', (string) $group['ids']));

        // The last id of a text cut short may be a part of one.
        if ((count($first) < min((int) $action['limit'], (int) $group['records'])) || (strlen((string) $group['ids']) >= 1024)) {
            return null;
        }

        $ids = array_merge($ids, $first);
    }

    if ($action['dir'] === 'asc') {
        sort($ids);
    } else {
        rsort($ids);
    }

    return array_slice($ids, 0, (int) $action['limit']);
}

/**
 * Finds the records a box asks for, with the flow owner's rights checked
 * (ws_step_records_find_check()) and its conditions filled in. One query
 * counts and sums all that met the conditions and picks the first ones, a
 * second reads those; where none met them there is no second. Past the most
 * it counts the box says so and gives no sum, which would be one of a part.
 *
 * @param array $owner  the flow's owner, checked
 * @param array $action ws_step_records_find_check(), filled
 * @return array ok, text, data
 */
function ws_step_records_find_do($owner, $action)
{
    $kind = (string) $action['record'];
    $now = time();
    $conditions = ws_wtable_where_list((string) ($action['where'] ?? ''), true);
    $source = ws_step_records_find_source($owner, $kind, (int) ($action['page_id'] ?? 0), $now);

    if (($conditions === null) || ($source === null)) {
        return array('ok' => false, 'text' => lang('The conditions are not a JSON list of conditions.'), 'data' => array());
    }

    $action['limit'] = max(1, min(WS_FLOW_LOOP_ITEMS_MAX, (int) ($action['limit'] ?? WS_FLOW_LOOP_ITEMS_MAX)));
    $where = ws_step_records_find_where_sql($source, ws_step_records_find_columns($kind), $conditions, (string) $action['match'], $now);
    $met = (array) db_items(ws_step_records_find_count_sql($source, $where, $action));
    $count = (int) array_sum(array_column($met, 'records'));
    $more = $count > WS_RECORDS_FIND_COUNT_MAX;
    $count = min($count, WS_RECORDS_FIND_COUNT_MAX);
    $ids = $more ? null : ws_step_records_find_picked($met, $action);
    $rows = $count ? (array) db_items(ws_step_records_find_list_sql($kind, $source, $where, $action, $ids)) : array();
    $sums = ($more || ($action['sum'] === '')) ? array() : array_map('intval', array_column($met, 'amount', 'currency'));
    $fields = array();

    if ($kind === 'form') {
        $rows = ws_step_records_find_answers($rows);
        $fields = ws_flow_form_answer_fields((int) ($action['page_id'] ?? 0));
    }

    $list = ws_step_rows_get_list(ws_step_records_find_items($kind, $rows, $fields), WS_FLOW_LOOP_ITEMS_BYTES);

    return array(
        'ok'   => true,
        'text' => ws_step_records_find_said((string) $action['label'], $count, $more, $list['kept'], !empty($conditions)),
        'data' => array('count' => $count, 'more' => $more ? 1 : 0, 'list' => $list['json'])
            + ws_step_records_find_sums_said($sums),
    );
}

/**
 * What the box says it found: how many records, and how many its list holds
 * when fewer. Records out of reach are never spoken of. Pure but for lang().
 *
 * @param string $label    the kind's
 * @param int    $count
 * @param bool   $more     there are more than were counted
 * @param int    $kept     the records of its list
 * @param bool   $filtered it has conditions
 * @return string
 */
function ws_step_records_find_said($label, $count, $more, $kept, $filtered)
{
    $number = $more ? lang(array('string' => 'more than {var:1}', 'vars' => (int) $count)) : (string) (int) $count;
    $said = $filtered
        ? lang(array('string' => 'Records that met the conditions ({var:1}): {var:2}.', 'vars' => array($label, $number)))
        : lang(array('string' => 'Records found ({var:1}): {var:2}.', 'vars' => array($label, $number)));

    if ((int) $kept < (int) $count) {
        $said .= ' ' . lang(array('string' => 'The list holds the first {var:1} of them.', 'vars' => (int) $kept));
    }

    return $said;
}

/**
 * What a box that finds records does, in words. Pure but for lang().
 *
 * @param array $action ws_step_records_find_check()
 * @return string
 */
function ws_step_records_find_text($action)
{
    $vars = array((string) ($action['label'] ?? ''), (int) ($action['limit'] ?? WS_FLOW_LOOP_ITEMS_MAX));

    return empty(ws_wtable_where_list((string) ($action['where'] ?? ''), true))
        ? lang(array('string' => 'Finds records ({var:1}), at most {var:2} in its list.', 'vars' => $vars))
        : lang(array('string' => 'Finds the records ({var:1}) that meet its conditions, at most {var:2} in its list.', 'vars' => $vars));
}

/**
 * What the canvas writes the box's form with, for one kind: the fields its
 * conditions take and those it may sum. Pure but for lang().
 *
 * @param string $kind
 * @return array where (id, name, type, options), sums (key, label)
 */
function ws_step_records_find_form($kind)
{
    $where = array();
    $sums = array();

    foreach (ws_step_records_find_columns($kind) as $column) {
        $where[] = array_intersect_key($column, array('id' => 1, 'name' => 1, 'type' => 1, 'options' => 1));
    }

    foreach (ws_step_records_find_sums($kind) as $key => $label) {
        $sums[] = array('key' => $key, 'label' => $label);
    }

    return array('where' => $where, 'sums' => $sums);
}
