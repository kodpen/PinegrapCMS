<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The bell rows (notifications) bound to a record, deleted with the record.
 * A notifications column names a record only together with the row's
 * action: form_id is a submitted form for form_submited but the return of
 * an order_return row and a goal's span for goal_reached, and reference_id
 * is a booking, a bundle, a page, a connected account, a prototype comment
 * or verdict, or a launch summary line by action, so every delete asks both. A record moved to the Recycle Bin is not deleted and keeps its
 * rows; the path that deletes it for good calls
 * pg_notification_delete_for_record(). Opening a record's own screen reads
 * its rows for the person who opened it: pg_notification_record_opened().
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The kinds of record a bell row is bound to: the notifications column that
 * holds the record's id, the actions whose rows that column binds, and the
 * table and key column of the record. The kinds named after a column keep
 * the record's id in that column; the others in reference_id. Pure.
 *
 * Not here, as no path deletes their record: content_applied,
 * content_dismissed and content_stale (an editor's design_proposals row is
 * kept), goal_reached (reference_id is 0; form_id is the span, product_id
 * the target) and workspace (its ws_inbox line is kept).
 *
 * @return array kind => array('column', 'table', 'key', 'actions' => string[])
 */
function pg_notification_record_kinds()
{
    $kinds = array(
        'form_id'           => array('table' => 'forms', 'actions' => array('form_submited')),
        'order_id'          => array('table' => 'orders', 'actions' => array('new_order', 'oversold', 'order_return', 'order_withdrawal', 'access_waits', 'gift_cards_wait', 'customer_quantity', 'order_proof', 'subscription_no_card', 'erp_auto_invoice')),
        'comment_id'        => array('table' => 'comments', 'actions' => array('new_comment')),
        'product_id'        => array('table' => 'products', 'actions' => array('out_stock')),
        'booking'           => array('column' => 'reference_id', 'table' => 'bookings', 'actions' => array('booking_refused', 'booking_customer')),
        'bundle'            => array('column' => 'reference_id', 'table' => 'page_bundle', 'actions' => array('bundle_held')),
        'page'              => array('column' => 'reference_id', 'table' => 'page', 'key' => 'page_id', 'actions' => array('content_change')),
        'prototype_comment' => array('column' => 'reference_id', 'table' => 'prototype_comments', 'actions' => array('prototype_comment')),
        'prototype_verdict' => array('column' => 'reference_id', 'table' => 'prototype_verdicts', 'actions' => array('prototype_verdict')),
        'connection'        => array('column' => 'reference_id', 'table' => 'connect_accounts', 'actions' => array('connection_stopped')),
        'membership'        => array('column' => 'reference_id', 'table' => 'contacts', 'actions' => array('membership_waits', 'membership_refused')),
        'launch_line'       => array('column' => 'reference_id', 'table' => 'launch_summary_lines', 'actions' => array('launch_answer')),
        'calendar_event'    => array('column' => 'reference_id', 'table' => 'calendar_events', 'actions' => array('event_waits')),
    );

    foreach ($kinds as $name => $kind) {
        $kinds[$name] += array('column' => $name, 'key' => 'id');
    }

    return $kinds;
}

/**
 * Positive whole ids, each once, from one id or a list. Pure.
 *
 * @param mixed $ids
 * @return int[]
 */
function pg_notification_record_ids($ids)
{
    if (!is_array($ids)) {
        $ids = array($ids);
    }

    $clean = array();

    foreach ($ids as $id) {
        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $id = (int) $id;

            if ($id > 0) {
                $clean[$id] = $id;
            }
        }
    }

    return array_values($clean);
}

/**
 * The condition on notifications that keeps the rows bound to the records
 * given: '' for an unknown kind or no id. The record columns but
 * reference_id are varchar, so their ids are compared as the strings
 * create_notification() writes; reference_id is a number. Pure.
 *
 * @param string $column a kind of pg_notification_record_kinds()
 * @param mixed  $ids
 * @return string
 */
function pg_notification_record_where($column, $ids)
{
    $kinds = pg_notification_record_kinds();
    $ids = pg_notification_record_ids($ids);

    if (!is_string($column) || !isset($kinds[$column]) || !$ids) {
        return '';
    }

    $kind = $kinds[$column];
    $actions = "'" . implode("', '", $kind['actions']) . "'";
    $values = ($kind['column'] === 'reference_id') ? implode(', ', $ids) : "'" . implode("', '", $ids) . "'";

    return "(action IN (" . $actions . ")) AND (" . $kind['column'] . " IN (" . $values . "))";
}

/**
 * Deletes the bell rows bound to records whose rows are deleted, with every
 * person's read marks of them (pg_notification_delete()), and drops the
 * counts kept in the session so the main menu reads them afresh; the bell's
 * own count is read on its next poll. Called by every path that deletes
 * such a record for good, before or after its row goes: the rows are found
 * by their own columns, not through the record.
 *
 * @param string $column a kind of pg_notification_record_kinds()
 * @param mixed  $ids    one record id or a list
 * @return bool false for an unknown column, no id or no database
 */
function pg_notification_delete_for_record($column, $ids)
{
    $ids = pg_notification_record_ids($ids);

    if ((pg_notification_record_where($column, $ids) === '') || !class_exists('db') || !isset(db::$con) || !db::$con) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    foreach (array_chunk($ids, 500) as $chunk) {
        $notification_ids = db_values("SELECT id FROM notifications WHERE " . pg_notification_record_where($column, $chunk));

        if ($notification_ids) {
            pg_notification_delete($notification_ids);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
    pg_form_unread_forget();

    return true;
}

/**
 * The condition on notifications that keeps the rows of one kind whose
 * record no longer exists. A row with no record id (empty or 0) is left: it
 * never named a record. '' for an unknown kind. Pure.
 *
 * @param string $kind a kind of pg_notification_record_kinds()
 * @return string
 */
function pg_notification_record_gone_where($kind)
{
    $kinds = pg_notification_record_kinds();

    if (!is_string($kind) || !isset($kinds[$kind])) {
        return '';
    }

    $k = $kinds[$kind];
    $named = ($k['column'] === 'reference_id')
        ? "(reference_id > 0)"
        : "(" . $k['column'] . " <> '') AND (" . $k['column'] . " <> '0')";

    return "(action IN ('" . implode("', '", $k['actions']) . "'))
            AND " . $named . "
            AND NOT EXISTS (SELECT 1 FROM " . $k['table'] . " WHERE " . $k['table'] . "." . $k['key'] . " = notifications." . $k['column'] . ")";
}

/**
 * Deletes the bell rows of one kind whose record no longer exists, with
 * every person's read marks of them. Called after a delete that removes
 * records by a condition (a design's prototype comments, the bookings past
 * their days), where the ids are not read first.
 *
 * @param string $kind a kind of pg_notification_record_kinds()
 * @return bool false for an unknown kind or no database
 */
function pg_notification_delete_record_gone($kind)
{
    $where = pg_notification_record_gone_where($kind);

    if (($where === '') || !class_exists('db') || !isset(db::$con) || !db::$con) {
        return false;
    }

    $notification_ids = db_values("SELECT id FROM notifications WHERE " . $where);

    if ($notification_ids) {
        require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
        pg_notification_delete($notification_ids);
    }

    return true;
}

/**
 * The statements that delete the bell rows whose record no longer exists,
 * then the read marks of rows that no longer exist. Only for the kinds given
 * whose table is in $tables, the ones the database has. Pure.
 *
 * @param string[] $tables the record tables that exist
 * @param bool     $reads  whether notification_reads exists
 * @param string[] $only   the kinds to clear; null for every kind
 * @return string[]
 */
function pg_notification_record_orphan_sql($tables, $reads, $only = null)
{
    $statements = array();

    foreach (pg_notification_record_kinds() as $name => $kind) {
        if ((($only !== null) && !in_array($name, (array) $only, true)) || !in_array($kind['table'], (array) $tables, true)) {
            continue;
        }

        $statements[] = "DELETE FROM notifications
            WHERE " . pg_notification_record_gone_where($name);
    }

    if ($reads) {
        $statements[] = "DELETE FROM notification_reads
            WHERE NOT EXISTS (SELECT 1 FROM notifications WHERE notifications.id = notification_reads.notification_id)";
    }

    return $statements;
}

/**
 * The condition that keeps the bell rows a record's own screen answers: the
 * rows of pg_notification_record_where(), but a return's row goes with the
 * return. An order_return row names its order in order_id and its return in
 * form_id and opens the return, so the order's screen leaves it unread (a
 * refund's reminder is not answered by a look at the order) and the kind
 * 'return' keeps it. An order_withdrawal row is kept by 'withdrawal' in the
 * same way. '' for an unknown kind or no id. Pure.
 *
 * @param string $kind 'return', 'withdrawal' or a kind of pg_notification_record_kinds()
 * @param mixed  $ids
 * @return string
 */
function pg_notification_record_opened_where($kind, $ids)
{
    if (in_array($kind, array('return', 'withdrawal'), true)) {
        $ids = pg_notification_record_ids($ids);

        return $ids ? "(action = 'order_" . $kind . "') AND (form_id IN ('" . implode("', '", $ids) . "'))" : '';
    }

    $where = pg_notification_record_where($kind, $ids);

    if (($where !== '') && ($kind === 'order_id')) {
        $where .= " AND NOT ((action IN ('order_return', 'order_withdrawal')) AND (COALESCE(form_id, '') NOT IN ('', '0')))";
    }

    return $where;
}

/**
 * The statement that reads the rows of a condition one person has not read,
 * with the columns pg_notification_visible() asks for. A row addressed to
 * somebody else is left out. Pure.
 *
 * @param string $where
 * @param int    $user_id
 * @param bool   $reads   whether notification_reads exists; without it the
 *                        shared flag is all there is
 * @param bool   $targets whether notifications has target_user_id
 * @return string
 */
function pg_notification_record_unread_sql($where, $user_id, $reads, $targets)
{
    $user_id = (int) $user_id;

    return "SELECT id, action, comment_id, form_id, order_total" . ($targets ? ", target_user_id, reference_id" : "") . "
        FROM notifications
        WHERE " . $where
        . ($targets ? "
            AND (target_user_id IN (0, " . $user_id . "))" : "") . "
            AND " . ($reads
                ? "NOT EXISTS (SELECT 1 FROM notification_reads WHERE (notification_reads.notification_id = notifications.id) AND (notification_reads.user_id = " . $user_id . "))"
                : "(readed = 0)");
}

/**
 * Whether a request is a person opening a screen: a GET the browser did not
 * make ahead of a click, or a request the panel sends when it opens a drawer
 * or a tab ($drawer). An operator logged in as somebody else opens records
 * with their own eyes, so that person's rows stay unread. Pure.
 *
 * @param array $server  $_SERVER
 * @param bool  $as_other whether the session is a "log in as" one
 * @param bool  $drawer
 * @return bool
 */
function pg_notification_record_opening($server, $as_other, $drawer = false)
{
    if ($as_other || pg_request_is_prefetch($server)) {
        return false;
    }

    return $drawer || (($server['REQUEST_METHOD'] ?? '') === 'GET');
}

/**
 * Reads the bell rows of a record for the person who opened its screen.
 * Called once the screen has loaded the record and proven the access. Costs
 * one query while the person has no unread row of the record; only the rows
 * they may see are marked. The bell counts afresh when the page has loaded.
 *
 * @param string $kind   'return' or a kind of pg_notification_record_kinds()
 * @param mixed  $ids    one record id or a list
 * @param array  $user   validate_user()
 * @param bool   $drawer the panel's request that opens a drawer or a tab
 * @return int how many rows were read
 */
function pg_notification_record_opened($kind, $ids, $user, $drawer = false)
{
    $where = pg_notification_record_opened_where($kind, $ids);

    if (($where === '') || !class_exists('db') || !isset(db::$con) || !db::$con
        || !pg_notification_record_opening($_SERVER, !empty($_SESSION['software']['logged_in_as_different_user']), $drawer)) {
        return 0;
    }

    // The Forms count kept in the session may be older than a read made in
    // another tab.
    if ($kind === 'form_id') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_unread.php');
        pg_form_unread_forget();
    }

    $rows = db_items(pg_notification_record_unread_sql($where, (int) $user['id'],
        pg_schema_has('notification_reads'), pg_schema_has('notifications', 'target_user_id')));

    if (!$rows) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    $ids = pg_notification_readable_ids($rows, function ($row) use ($user) {
        return pg_notification_visible_to($row, $user);
    });

    if ($ids) {
        pg_notification_mark_read($ids, (int) $user['id']);
    }

    return count($ids);
}
