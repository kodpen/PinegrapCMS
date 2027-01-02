<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Customer returns: a request to send back goods of a completed order, and
 * the steps it goes through until the money is back (2026.11.0, tables
 * order_returns and order_return_items).
 *
 * A return covers the lines of one delivery (one ship_tos row) and lists how
 * many of each line go back. A counter sale (orders.type 'local') has no
 * delivery: its return, recorded by staff alone, carries ship_to_id 0 and
 * starts as received, the goods being on the counter. Its status is one of pg_return_statuses(), a
 * string checked here rather than an ENUM, so a status added later needs no
 * schema step:
 *
 *   requested  the customer (or staff on their behalf) asked
 *   approved   staff accepted it; the customer may send the goods
 *   rejected   staff refused it; its goods are free to be asked for again
 *   shipped    the customer handed the parcel to the carrier
 *   received   the goods are back
 *   refunded   the money went back
 *   closed     the case is finished (a request the customer withdrew, or
 *              one settled outside these steps)
 *
 * Each status reached is stamped in its own column (pg_return_stamp_column()),
 * which is what the deadlines are read from: the return period runs from
 * delivery (includes/fn/return_period.php), and the refund is due 14 days
 * after the goods reached the carrier the seller named (Mesafeli Sözleşmeler
 * Yönetmeliği as amended on 24 May 2025).
 *
 * Nothing here checks who is asking: a screen that lets a customer request a
 * return checks first that the order is theirs, and a panel screen checks the
 * person's commerce rights. What is checked here is what the request says:
 * the order is complete, the delivery is the order's, the lines are the
 * delivery's and no more is asked for than is left on each line. A request
 * made by the customer, or by an app acting for the customer through the API
 * (customer_rules), must also come within the return period, after the
 * goods have left; staff, and an app by default, may record one at any time.
 *
 * Order totals, process_order_cancellation() and the ERP's own return
 * invoices are not touched here. A delivery that has not been sent is a
 * cancellation, not a return.
 *
 * The customer's side is the order view widget of My Account (the tokens
 * __return_form and __returns, includes/fn/widgets.php), the classic order
 * view (get_view_order_screen_content.php) and the endpoint both post to
 * (order_return.php), behind a switch of Site Settings, E-Commerce. A
 * request mails the customer and rings the staff's bell.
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

/**
 * Days the seller has to refund, counted from the day after the goods
 * reached the carrier (or the seller, when nobody said when they were sent).
 */
define('PG_RETURN_REFUND_DAYS', 14);

/**
 * Days a parcel is taken to be on its way when no delivery date is known.
 */
define('PG_RETURN_DELIVERY_DAYS', 3);

/**
 * The longest note a customer or staff member may write, in characters.
 */
define('PG_RETURN_NOTE_MAX', 2000);

/**
 * The most lines one return may list.
 */
define('PG_RETURN_MAX_LINES', 200);

/**
 * The most returns the panel list reads at once, newest first.
 */
define('PG_RETURN_PANEL_LIMIT', 1000);

/**
 * Days before a refund falls due that staff are reminded of it.
 */
define('PG_RETURN_REMIND_DAYS', 3);

/**
 * Seconds within which the same request sent again is taken as the first one
 * (pg_return_repeat_of()): long enough for a mail sent inside the request to
 * keep the first answer waiting.
 */
define('PG_RETURN_REPEAT_SECONDS', 60);

/**
 * True when both tables are in the database (2026.11.0).
 *
 * @return bool
 */
function pg_returns_ready()
{
    return pg_schema_has('order_returns', 'closed_at') && pg_schema_has('order_return_items', 'quantity');
}

/**
 * The SET part that moves a return's last-change stamp (order_returns.
 * updated_at, 11.0.168) to now, with its leading comma, for the UPDATE that
 * changes what GET /returns shows: GET /returns?modified_since= finds the
 * return again by it. Set in the same statement, never as a second UPDATE,
 * so a change is never seen without its stamp. Empty before the step adds
 * the column: the files land before the upgrade runs.
 *
 * @return string
 */
function pg_return_touch_sql()
{
    return pg_schema_has('order_returns', 'updated_at') ? ', updated_at = UNIX_TIMESTAMP()' : '';
}

/* ---------------------------------------------------------------------------
   Statuses
   --------------------------------------------------------------------------- */

/**
 * Every status a return can be in, in the order it goes through them.
 *
 * @return string[]
 */
function pg_return_statuses()
{
    return array('requested', 'approved', 'rejected', 'shipped', 'received', 'refunded', 'closed', 'given_back');
}

/**
 * A status as stored, or '' when the value is not one.
 *
 * @param mixed $value
 * @return string
 */
function pg_return_status($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = strtolower(trim($value));

    return in_array($value, pg_return_statuses(), true) ? $value : '';
}

/**
 * The name of a status as people read it.
 *
 * @param string $status
 * @return string
 */
function pg_return_status_label($status)
{
    switch ($status) {
        case 'requested': return lang('Return requested');
        case 'approved':  return lang('Return approved');
        case 'rejected':  return lang('Return rejected');
        case 'shipped':   return lang('Sent back');
        case 'received':  return lang('Goods received back');
        case 'refunded':  return lang('Money refunded');
        case 'closed':    return lang('Return closed');
        case 'given_back': return lang('Goods went back to the customer');
    }

    return '';
}

/**
 * Where a return may go from each status, for staff or for the customer.
 *
 * Staff may skip "shipped" (a parcel that arrived without the customer
 * saying so) and close a case at any open step. A rejected or closed return
 * goes nowhere: the customer asks again instead, while the goods are free to
 * be asked for (pg_return_holds_goods()). Goods that arrived may also go back
 * to the customer with no refund (a repaired piece): given_back, from
 * received, or from a return closed before anybody said so, as far as its
 * row allows it (pg_return_can_give_back()). A parcel that arrives after its
 * return was closed takes the return up again, as received
 * (pg_return_can_take_up()). An approved return goes straight to refunded only
 * when its goods are not wanted back (pg_return_can_refund()). The customer may only withdraw a request nobody
 * has answered yet and say the parcel is on its way.
 *
 * @param string $by 'customer', or anything else for staff
 * @return array status => statuses
 */
function pg_return_moves($by = 'staff')
{
    if ($by === 'customer') {
        return array(
            'requested' => array('closed'),
            'approved'  => array('shipped'),
        );
    }

    return array(
        'requested' => array('approved', 'rejected', 'closed'),
        'approved'  => array('shipped', 'received', 'refunded', 'closed'),
        'shipped'   => array('received', 'closed'),
        'received'  => array('refunded', 'closed', 'given_back'),
        'refunded'  => array('closed'),
        'closed'    => array('received', 'given_back'),
    );
}

/**
 * The statuses a return in this one may move to.
 *
 * @param string $from
 * @param string $by
 * @return string[]
 */
function pg_return_next_statuses($from, $by = 'staff')
{
    $moves = pg_return_moves($by);

    return (is_string($from) && isset($moves[$from])) ? $moves[$from] : array();
}

/**
 * May a return move from one status to another?
 *
 * @param string $from
 * @param string $to
 * @param string $by
 * @return bool
 */
function pg_return_can_move($from, $to, $by = 'staff')
{
    return in_array($to, pg_return_next_statuses($from, $by), true);
}

/**
 * Can the goods of a return go back to the customer: they were received and
 * no money was given back for them. A return closed at an earlier step has no
 * goods to give back. Pure.
 *
 * @param array $return a row of order_returns (status and the stamps)
 * @return bool
 */
function pg_return_can_give_back($return)
{
    return pg_return_can_move((string) ($return['status'] ?? ''), 'given_back')
        && ((int) ($return['received_at'] ?? 0) > 0)
        && ((int) ($return['refunded_at'] ?? 0) === 0);
}

/**
 * Was this return closed while its parcel was on its way: sent, never
 * received, never refunded? Its goods stay held (pg_return_holds_goods()), so
 * staff may still say how it ended: the parcel arrived (received) or nothing
 * was sent (pg_return_not_sent()). The one rule for both. Pure.
 *
 * @param array $return a row of order_returns (status and the stamps)
 * @return bool
 */
function pg_return_can_take_up($return)
{
    return ((string) ($return['status'] ?? '') === 'closed')
        && ((int) ($return['shipped_at'] ?? 0) > 0)
        && ((int) ($return['received_at'] ?? 0) === 0)
        && ((int) ($return['refunded_at'] ?? 0) === 0);
}

/**
 * Why the money of a return cannot go back now (pg_return_can_refund()).
 *
 * @param array $return a row of order_returns, left out for one that was not
 *                      refunded before
 * @return string
 */
function pg_return_not_refundable_text($return = array())
{
    if ((int) ($return['refunded_at'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
        $by_hand = pg_return_rest_by_hand_text($return);

        return ($by_hand !== '') ? $by_hand : lang('No more money can be given back with this return now.');
    }

    return lang('Only a return whose goods are back, or one approved without the goods, can be refunded.');
}

/**
 * Why a return cannot be taken up (pg_return_can_take_up()).
 *
 * @return string
 */
function pg_return_take_up_text()
{
    return lang('Only a closed return whose parcel was on its way and has not arrived can be changed this way.');
}

/**
 * The lines of the audit trail that say that the goods of a return are not
 * wanted back, as a condition over audit_log. Pure.
 *
 * @param string $which what entity_id is compared with ('= 12')
 * @return string
 */
function pg_return_goods_waived_sql($which)
{
    return "(entity_type = 'order_return') AND (entity_id " . $which . ") AND (after_json LIKE '%\"goods\":\"not_wanted\"%')";
}

/**
 * When staff said that the goods of these returns are not wanted back
 * (pg_return_waive_goods()): the line of the audit trail that says so, written
 * with the move in one transaction. Asked only of approved returns; once the
 * money went back, the return's own stamps say it (pg_return_without_goods()).
 *
 * @param int[] $return_ids
 * @return array return id => unix time, the ones without such a line left out
 */
function pg_return_goods_waived_at($return_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $return_ids))));
    $out = array();

    if (!$ids || !pg_audit_ready()) {
        return $out;
    }

    foreach (db_items("SELECT entity_id, MAX(created_at) AS waived_at
        FROM audit_log
        WHERE " . pg_return_goods_waived_sql('IN (' . implode(',', $ids) . ')') . "
        GROUP BY entity_id") as $row) {
        $out[(int) $row['entity_id']] = (int) $row['waived_at'];
    }

    return $out;
}

/**
 * Rows of order_returns with goods_waived_at on each (0 for none), read in one
 * query for the approved ones.
 *
 * @param array $rows
 * @return array the same rows
 */
function pg_return_rows_waived($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if ((string) ($row['status'] ?? '') === 'approved') {
            $ids[] = (int) ($row['id'] ?? 0);
        }
    }

    $waived = $ids ? pg_return_goods_waived_at($ids) : array();

    foreach ((array) $rows as $index => $row) {
        $rows[$index]['goods_waived_at'] = $waived[(int) ($row['id'] ?? 0)] ?? 0;
    }

    return $rows;
}

/**
 * Rows of order_returns with stated_at on each: when the buyer made the
 * statement of withdrawal the return was opened from, 0 for a return of its
 * own. Read in one query, and in none where no row has a statement.
 *
 * @param array $rows
 * @return array the same rows
 */
function pg_return_rows_stated($rows)
{
    $ids = array_unique(array_filter(array_map('intval', array_column((array) $rows, 'withdrawal_id'))));
    $stated = $ids ? array_column((array) db_items("SELECT id, submitted_at FROM order_withdrawals WHERE id IN (" . implode(',', $ids) . ")"), 'submitted_at', 'id') : array();

    foreach ((array) $rows as $index => $row) {
        $rows[$index]['stated_at'] = (int) ($stated[(int) ($row['withdrawal_id'] ?? 0)] ?? 0);
    }

    return $rows;
}

/**
 * When the statement of withdrawal behind a return was made.
 *
 * @param array $return a row of order_returns; stated_at
 *                      (pg_return_rows_stated()) is read when it is not there
 * @return int unix time, 0 for a return of its own
 */
function pg_return_stated_at($return)
{
    if (((int) ($return['withdrawal_id'] ?? 0) > 0) && !isset($return['stated_at'])) {
        $return = pg_return_rows_stated(array($return))[0];
    }

    return (int) ($return['stated_at'] ?? 0);
}

/**
 * Whether the shop may still hold back the money of a withdrawal: the goods
 * are neither back nor proven sent (Directive 2011/83/EU, art. 13 (3)), and it
 * did not say that it does not want them. The day of pg_return_refund_due() is
 * then told and is not overdue once it has passed.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_refund_waits($return)
{
    return in_array((string) $return['status'], array('requested', 'approved'), true)
        && (pg_return_stated_at($return) > 0) && !pg_return_without_goods($return);
}

/**
 * Is this a return whose goods are not wanted back: approved and staff said
 * so, or refunded although they never arrived. Goods that arrived all the same
 * make it a return like any other.
 *
 * @param array $return a row of order_returns; goods_waived_at
 *                      (pg_return_rows_waived()) is read when it is not there
 * @return bool
 */
function pg_return_without_goods($return)
{
    if (!is_array($return) || ((int) ($return['received_at'] ?? 0) > 0)) {
        return false;
    }

    if ((int) ($return['refunded_at'] ?? 0) > 0) {
        return true;
    }

    if ((string) ($return['status'] ?? '') !== 'approved') {
        return false;
    }

    if (!array_key_exists('goods_waived_at', $return)) {
        $return = pg_return_rows_waived(array($return))[0];
    }

    return (int) $return['goods_waived_at'] > 0;
}

/**
 * May the money of this return go back now: its goods are here, or it is
 * approved and they are not wanted back, or its refund gave back less than
 * they are worth.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_can_refund($return)
{
    $status = (string) ($return['status'] ?? '');

    return ($status === 'received') || (($status === 'approved') && pg_return_without_goods($return)) || pg_return_exchange_freed($return) || pg_return_rest_open($return);
}

/**
 * Whether a refunded return can give the rest: its refund gave back less than
 * its goods are worth and the order still holds money
 * (includes/fn/return_refund_less.php). Closed since, it can as well.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_rest_open($return)
{
    if (!in_array((string) ($return['status'] ?? ''), array('refunded', 'closed'), true) || ((int) ($return['refunded_at'] ?? 0) <= 0)
        || ((int) ($return['refund_amount'] ?? 0) <= 0) || !empty($return['refund_unclear'])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

    return pg_return_rest_left($return) > 0;
}

/**
 * Whether a refunded return is open again: it paid an exchange order that was
 * cancelled since, so what it paid is to be given back, or to pay another.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_exchange_freed($return)
{
    if (((string) ($return['status'] ?? '') !== 'refunded') || ((int) ($return['exchange_order_id'] ?? 0) <= 0) || !empty($return['refund_unclear'])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    return pg_order_return_paid_freed((int) $return['exchange_order_id'], (int) ($return['refunded_at'] ?? 0));
}

/**
 * A return as its buyer reads it while the payment service has not confirmed
 * the refund, or once it reported that the refund failed: back where it stood
 * before the refund was asked for, since the money did not arrive.
 *
 * @param array $return a row of order_returns
 * @param bool  $failed pg_refund_attempt_return_came_back()
 * @return array the row, unchanged when its refund is confirmed
 */
function pg_return_refund_unconfirmed($return, $failed = false)
{
    if (((string) ($return['status'] ?? '') !== 'refunded') || (empty($return['refund_unclear']) && !$failed)) {
        return $return;
    }

    return array('status' => pg_return_without_goods($return) ? 'approved' : 'received', 'refunded_at' => 0) + $return;
}

/**
 * May staff say that the goods of this return are not wanted back: it is still
 * a request, or approved with nothing sent yet and nobody said so before.
 *
 * @param array $return a row of order_returns
 * @return bool
 */
function pg_return_can_waive_goods($return)
{
    $status = (string) ($return['status'] ?? '');

    return ($status === 'requested') || (($status === 'approved') && !pg_return_without_goods($return));
}

/**
 * Why the goods of a return cannot be waived (pg_return_can_waive_goods()).
 *
 * @return string
 */
function pg_return_waive_text()
{
    return lang('Only a request, or an approved return whose goods were not sent yet, can go on without the goods.');
}

/**
 * What a customer reads of a return whose goods are not wanted back: in the
 * e-mail and on the order page.
 *
 * @return string
 */
function pg_return_nothing_to_send_text()
{
    return lang('You do not need to send anything back. The refund is made without the goods.');
}

/**
 * Is a return still in the status a page showed when a move was sent from it?
 *
 * A value that is not a status (a form drawn before it carried the status,
 * anything that is not text) never matches, nor does a current value that is
 * not one. A caller that compares nothing does not call this.
 *
 * @param mixed $shown   the status the page showed
 * @param mixed $current the status the return is in now
 * @return bool
 */
function pg_return_status_seen($shown, $current)
{
    $current = pg_return_status($current);

    return ($current !== '') && (pg_return_status($shown) === $current);
}

/**
 * The column that keeps when a return reached a status.
 *
 * @param string $status
 * @return string '' for a value that is not a status
 */
function pg_return_stamp_column($status)
{
    $columns = array(
        'requested' => 'requested_at',
        'approved'  => 'decided_at',
        'rejected'  => 'decided_at',
        'shipped'   => 'shipped_at',
        'received'  => 'received_at',
        'refunded'  => 'refunded_at',
        'closed'    => 'closed_at',
        // How a return ended: the stamp is the one of its end.
        'given_back' => 'closed_at',
    );

    return (is_string($status) && isset($columns[$status])) ? $columns[$status] : '';
}

/**
 * Do the goods of this return still count against their order lines?
 *
 * They do from the request on, so the same goods cannot be asked for twice.
 * A rejected return frees them; so does a closed one, unless the parcel had
 * left by then (or arrived, or was paid back), because those goods are no
 * longer with the customer. Goods that went back to the customer are free:
 * the piece may break again.
 *
 * @param array $return a row of order_returns (status and the stamps)
 * @return bool
 */
function pg_return_holds_goods($return)
{
    $status = isset($return['status']) ? (string) $return['status'] : '';

    if (in_array($status, array('requested', 'approved', 'shipped', 'received', 'refunded'), true)) {
        return true;
    }

    if ($status !== 'closed') {
        return false;
    }

    foreach (array('shipped_at', 'received_at', 'refunded_at') as $column) {
        if (isset($return[$column]) && ((int) $return[$column] > 0)) {
            return true;
        }
    }

    return false;
}

/* ---------------------------------------------------------------------------
   Reasons and text
   --------------------------------------------------------------------------- */

/**
 * The reasons a customer may give: code => its label, and whether it is the
 * shop's fault, so the shop pays for sending the goods back. The code is what
 * is stored.
 *
 * @return array code => array(string label, bool fault)
 */
function pg_return_reason_list()
{
    return array(
        'changed_mind'     => array(lang('I changed my mind'), false),
        'damaged'          => array(lang('It arrived damaged'), true),
        'faulty'           => array(lang('It is faulty'), true),
        'wrong_item'       => array(lang('I was sent the wrong item'), true),
        'not_as_described' => array(lang('It is not as described'), true),
        'size'             => array(lang('The size or fit is wrong'), false),
        'other'            => array(lang('Another reason'), false),
    );
}

/**
 * The reasons, code => label.
 *
 * @return array
 */
function pg_return_reasons()
{
    return array_map(function ($reason) { return $reason[0]; }, pg_return_reason_list());
}

/**
 * How a return's money went back (order_returns.refund_method), code =>
 * label.
 *
 * @return array
 */
function pg_return_refund_methods()
{
    return array(
        'driver' => lang('Through the payment service'),
        'manual' => lang('Recorded, made another way'),
        'credit' => lang('Store credit'),
    );
}

/**
 * Whether a reason is the shop's fault.
 *
 * @param string $code a code of pg_return_reasons(), '' when not given
 * @return bool
 */
function pg_return_reason_is_fault($code)
{
    return !empty(pg_return_reason_list()[(string) $code][1]);
}

/**
 * A reason code as stored, or '' when the value is not one.
 *
 * @param mixed $value
 * @return string
 */
function pg_return_reason($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = strtolower(trim($value));

    return array_key_exists($value, pg_return_reasons()) ? $value : '';
}

/**
 * Free text as stored: valid UTF-8, line breaks as \n, no other control
 * characters, trimmed and cut to a number of characters.
 *
 * @param mixed $value
 * @param int   $max
 * @return string
 */
function pg_return_text($value, $max)
{
    if (!is_string($value)) {
        return '';
    }

    if (!mb_check_encoding($value, 'UTF-8')) {
        $value = (string) mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    $value = str_replace(array("\r\n", "\r"), "\n", $value);
    $value = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value);

    return trim(mb_substr(trim($value), 0, max(0, (int) $max)));
}

/**
 * The carrier the goods go back with, as stored: the key of a carrier the
 * site knows (pg_shipping_carriers()) when the value is its key or, as a
 * whole, one of its names ("Yurtiçi Kargo"), in any letter case; otherwise
 * the text itself, cut to the column. A name kept as text would find neither
 * the carrier's return code nor its label service. Words inside a longer text
 * are not read: "Aras Ekspres" is a carrier the site does not know.
 *
 * @param mixed $value
 * @return string
 */
function pg_return_carrier($value)
{
    $value = pg_return_text($value, 32);

    if (($value === '') || !function_exists('pg_shipping_carriers')) {
        return $value;
    }

    $carriers = pg_shipping_carriers();
    $key = strtolower($value);

    if (array_key_exists($key, $carriers)) {
        return $key;
    }

    $name = pg_shipping_carrier_text($value);

    if ($name === '') {
        return $value;
    }

    foreach ($carriers as $key => $entry) {
        if (in_array($name, pg_shipping_carrier_names($key, $entry), true) || ($name === pg_shipping_carrier_text($entry['name']))) {
            return (string) $key;
        }
    }

    return $value;
}

/**
 * The carrier an approval names and its latest return code: the carrier as
 * stored (pg_return_carrier()) and the code of the earlier approvals for it,
 * '' for none. A carrier the site does not know is the same one in any letter
 * case; a code kept for the very spelling comes before one whose name only
 * reads the same ("Öz Kargo", "Oz Kargo"). Pure.
 *
 * @param mixed $value the carrier by its key, its name or as free text
 * @param array $codes carrier => code (pg_return_approval_codes())
 * @return array carrier, carrier_code
 */
function pg_return_carrier_with_code($value, $codes)
{
    $carrier = pg_return_carrier($value);

    // One form for both names, Turkish capitals too ("ÖZEL KARGO").
    $read = function ($name) {
        return function_exists('pg_shipping_carrier_text') ? pg_shipping_carrier_text($name) : strtolower(trim((string) $name));
    };

    $codes = is_array($codes) ? $codes : array();

    if ($carrier !== '') {
        foreach ($codes as $key => $code) {
            if (strcasecmp((string) $key, $carrier) === 0) {
                return array('carrier' => $carrier, 'carrier_code' => (string) $code);
            }
        }

        foreach ($codes as $key => $code) {
            if ($read($key) === $read($carrier)) {
                return array('carrier' => $carrier, 'carrier_code' => (string) $code);
            }
        }
    }

    return array('carrier' => $carrier, 'carrier_code' => '');
}

/**
 * The carrier as people read it: the name of a carrier the site knows, or the
 * stored text itself.
 *
 * @param string $carrier as pg_return_carrier() stores it
 * @return string
 */
function pg_return_carrier_label($carrier)
{
    $carrier = (string) $carrier;
    $carriers = function_exists('pg_shipping_carriers') ? pg_shipping_carriers() : array();

    return isset($carriers[$carrier]['name']) ? (string) $carriers[$carrier]['name'] : $carrier;
}

/* ---------------------------------------------------------------------------
   Dates and deadlines
   --------------------------------------------------------------------------- */

/**
 * A calendar date as Y-m-d, or '' when the value is not one (MySQL's
 * 0000-00-00 included).
 *
 * @param mixed $value
 * @return string
 */
function pg_return_date($value)
{
    if (!is_string($value) || (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) !== 1)) {
        return '';
    }

    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : '';
}

/**
 * A date some days later, worked out on the calendar (no clock, so no
 * daylight saving step can move it).
 *
 * @param string $date Y-m-d
 * @param int    $days
 * @return string Y-m-d, or '' when the date is not one
 */
function pg_return_add_days($date, $days)
{
    $date = pg_return_date($date);

    if ($date === '') {
        return '';
    }

    list($year, $month, $day) = array_map('intval', explode('-', $date));

    return gmdate('Y-m-d', gmmktime(0, 0, 0, $month, $day + (int) $days, $year));
}

/**
 * The return window of a delivery.
 *
 * The days (pg_return_period_days_of()) run from the day after the goods were
 * delivered. A known
 * delivery date (every parcel of the delivery arrived, pg_return_parcel_delivery())
 * opens them by itself. Without one the delivery is estimated: three days
 * after the ship date, the recipient's own expected delivery date, or the day
 * the latest parcel known to have arrived did, whichever is latest; with none
 * of them known, three days after the day the parcel was sent. The first
 * two may be dates the checkout planned rather than ones that happened, so
 * the latest is taken: an estimate that is too late gives the customer a few
 * days more, one that is too early would cut their legal period short.
 *
 * The window is open on every day up to and including the deadline, before
 * the delivery too (a customer may withdraw before the goods arrive).
 *
 * @param array  $dates delivered (known, Y-m-d), parcel_delivered (the latest
 *                      parcel that arrived while others have not), ship_date
 *                      and delivery_date (from ship_tos), parcel_sent (the
 *                      day the latest parcel left); a missing or empty date
 *                      is unknown; return_period_days (pg_return_period_kept())
 * @param string $today Y-m-d in the site's time zone
 * @return array|null delivered, estimated, deadline (the last day a buyer may
 *                    ask), open, days (0: the shop takes no goods back),
 *                    legal_deadline (the last day of the right the law gives,
 *                    '' for none), legal_open; null when no date is known or
 *                    today is not a date
 */
function pg_return_window($dates, $today)
{
    $today = pg_return_date($today);

    if (($today === '') || !is_array($dates)) {
        return null;
    }

    $delivered = pg_return_date(isset($dates['delivered']) ? $dates['delivered'] : '');
    $estimated = false;

    if ($delivered === '') {
        $candidates = array();
        $ship_date = pg_return_date(isset($dates['ship_date']) ? $dates['ship_date'] : '');
        $expected = pg_return_date(isset($dates['delivery_date']) ? $dates['delivery_date'] : '');
        $parcel = pg_return_date(isset($dates['parcel_delivered']) ? $dates['parcel_delivered'] : '');

        if ($ship_date !== '') {
            $candidates[] = pg_return_add_days($ship_date, PG_RETURN_DELIVERY_DAYS);
        }

        if ($expected !== '') {
            $candidates[] = $expected;
        }

        if ($parcel !== '') {
            $candidates[] = $parcel;
        }

        // An order whose shipping method knows no time has no planned date.
        if (empty($candidates)) {
            $sent = pg_return_date(isset($dates['parcel_sent']) ? $dates['parcel_sent'] : '');

            if ($sent === '') {
                return null;
            }

            $candidates[] = pg_return_add_days($sent, PG_RETURN_DELIVERY_DAYS);
        }

        // Y-m-d strings sort as the dates they are.
        sort($candidates, SORT_STRING);
        $delivered = end($candidates);
        $estimated = true;
    }

    $until = pg_return_period_days_of($delivered, null, $dates['return_period_days'] ?? null);

    return array(
        'delivered'      => $delivered,
        'estimated'      => $estimated,
        'deadline'       => $until['last'],
        'open'           => ($until['days'] > 0) && (strcmp($today, $until['last']) <= 0),
        'days'           => $until['days'],
        'legal_deadline' => $until['legal'],
        'legal_open'     => ($until['legal'] !== '') && (strcmp($today, $until['legal']) <= 0),
    );
}

/**
 * The dates pg_return_window() reads for an address that got a part of its
 * goods and waits for the rest: the period runs from the last part, so the
 * arrival of the first is no known delivery, and the rest cannot have come
 * before today. Pure.
 *
 * @param array  $dates pg_return_window()'s
 * @param string $today Y-m-d in the site's time zone
 * @return array
 */
function pg_return_dates_part_sent($dates, $today)
{
    $dates['delivered'] = '';
    $dates['delivery_date'] = max(pg_return_date($dates['delivery_date'] ?? ''), pg_return_date($today));

    return $dates;
}

/**
 * The dates pg_return_window() reads for an address whose advance goods are
 * not out yet, whether or not other goods were sent on it: they leave on the
 * day the product has now, whatever day the sale planned. Pure.
 *
 * @param array  $dates pg_return_window()'s
 * @param string $day   Y-m-d the last of the goods can be sent from, or ''
 * @return array
 */
function pg_return_dates_not_out($dates, $day)
{
    if (pg_return_date($day) !== '') {
        $dates['ship_date'] = max(pg_return_date($dates['ship_date'] ?? ''), pg_return_date($day));
    }

    return $dates;
}

/**
 * Whether a return came in time, as the panel's side column and the external
 * API's OrderReturn read it: the delivery's window (pg_return_window(), as the
 * delivery is known today) and the request's own day. A delivery date learned
 * later (a parcel marked delivered, a corrected date) moves the deadline and
 * can change the answer; the request's day never moves. A return opened from a
 * statement of withdrawal came in time when the statement did.
 *
 * @param array|null $window        pg_return_window() of the return's delivery
 * @param string     $requested_day Y-m-d of the request, or ''
 * @param array|null $statement     pg_return_statement_timing()
 * @return array|null delivered (Y-m-d), estimated (bool), deadline (Y-m-d,
 *                    the last day in time), in_time (bool), legal_deadline
 *                    (Y-m-d, the last day of the legal period when that ends
 *                    earlier, else ''); null when no date is known for the
 *                    delivery
 */
function pg_return_timing($window, $requested_day, $statement = null)
{
    if (!is_array($window) || !isset($window['delivered'], $window['deadline'])) {
        return null;
    }

    $requested_day = pg_return_date($requested_day);
    $legal = (string) ($window['legal_deadline'] ?? '');

    return array(
        'delivered'      => (string) $window['delivered'],
        'estimated'      => !empty($window['estimated']),
        'deadline'       => (string) $window['deadline'],
        'in_time'        => is_array($statement) ? !$statement['late']
            : ($requested_day !== '') && (($window['days'] ?? 1) > 0) && (strcmp($requested_day, (string) $window['deadline']) <= 0),
        'legal_deadline' => ($legal !== (string) $window['deadline']) ? $legal : '',
    );
}

/**
 * How the statement of withdrawal behind a return stands to the legal period,
 * as its own screen tells it: late only by a recorded day.
 *
 * @param array $return a row of order_returns
 * @return array|null pg_withdrawal_timing(); null for a return of its own, and
 *                    where the statement tells nothing: it or its order is
 *                    gone, or the order was cancelled
 */
function pg_return_statement_timing($return)
{
    if ((int) ($return['withdrawal_id'] ?? 0) <= 0) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
    $statement = pg_withdrawal_load((int) $return['withdrawal_id']);

    if (!$statement || !pg_return_refund_order_open((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $statement['order_id'] . "'"))) {
        return null;
    }

    return pg_withdrawal_timing($statement);
}

/**
 * Is a request held to the customer's timing rules: the goods have left, a
 * date is known for the delivery and its return window is open? A
 * customer's own request always is; one recorded through the external API
 * only when the app asks (customer_rules, for an app acting for the
 * customer); staff never are, they decide.
 *
 * @param string $source  customer, panel, api or withdrawal
 * @param array  $options pg_return_create()'s, customer_rules (bool)
 * @return bool
 */
function pg_return_customer_rules($source, $options)
{
    if ($source === 'customer') {
        return true;
    }

    return ($source === 'api') && is_array($options) && isset($options['customer_rules']) && ($options['customer_rules'] === true);
}

/**
 * The customer's timing rule a delivery breaks today, if any, in the order
 * pg_return_create_check() refuses a customer on them: its goods have not
 * left (that is a cancellation, not a return), no date at all is known for
 * it, or its return window has closed. Staff are not held to them; the
 * panel's form (add_return.php) shows the same rule as a warning.
 *
 * @param array|null $state pg_return_delivery_state() of the delivery
 * @return string '', not_sent, delivery_date_unknown or window_closed
 */
function pg_return_rule_breach($state)
{
    if (!is_array($state)) {
        return '';
    }

    if (empty($state['goods_left'])) {
        return 'not_sent';
    }

    if (!isset($state['window']) || !is_array($state['window'])) {
        return 'delivery_date_unknown';
    }

    return empty($state['window']['open']) ? 'window_closed' : '';
}

/**
 * When the parcels of a delivery reached the recipient, from their shipment
 * rows (shipping_tracking_numbers.delivered_at, 2026.11.0).
 *
 * The goods are delivered when the last parcel is, so a delivery date is
 * known only when every parcel with a number has one. While some have
 * arrived and others not, the latest known arrival is still a day the goods
 * were not all delivered before, which the estimate takes into account.
 *
 * @param string[] $dates one per parcel with a number: Y-m-d, or '' while unknown
 * @return array delivered (Y-m-d, or '' unless every parcel arrived), latest
 *               (the latest known arrival, or '')
 */
function pg_return_parcel_delivery($dates)
{
    $known = array();
    $all = true;

    foreach ((array) $dates as $date) {
        $date = pg_return_date(is_string($date) ? $date : '');

        if ($date === '') {
            $all = false;
        } else {
            $known[] = $date;
        }
    }

    if (empty($known)) {
        return array('delivered' => '', 'latest' => '');
    }

    sort($known, SORT_STRING);
    $latest = end($known);

    return array('delivered' => $all ? $latest : '', 'latest' => $latest);
}

/**
 * The last day the refund of a return may be paid on: 14 days after the
 * goods reached the carrier, or after they arrived when nobody said when
 * they were sent.
 *
 * @param string $shipped_date  Y-m-d
 * @param string $received_date Y-m-d
 * @return string Y-m-d, or '' when neither is known
 */
function pg_return_refund_deadline($shipped_date, $received_date)
{
    $from = pg_return_date($shipped_date);

    if ($from === '') {
        $from = pg_return_date($received_date);
    }

    return ($from === '') ? '' : pg_return_add_days($from, PG_RETURN_REFUND_DAYS);
}

/**
 * Have the goods of a delivery left the shop? Any of the signs the order
 * screens read says so: a parcel that left (pg_shipment_left_shop(): a bought
 * label alone did not), a quantity marked shipped, or a ship date that has
 * come.
 *
 * @param bool   $has_tracking     a parcel of the delivery left the shop
 * @param int    $shipped_quantity the delivery's lines' shipped quantities
 * @param string $ship_date        Y-m-d
 * @param string $today            Y-m-d
 * @return bool
 */
function pg_return_goods_left($has_tracking, $shipped_quantity, $ship_date, $today)
{
    if ($has_tracking || ((int) $shipped_quantity > 0)) {
        return true;
    }

    $ship_date = pg_return_date($ship_date);
    $today = pg_return_date($today);

    return ($ship_date !== '') && ($today !== '') && (strcmp($ship_date, $today) <= 0);
}

/* ---------------------------------------------------------------------------
   Lines and quantities
   --------------------------------------------------------------------------- */

/**
 * How many of a line may still be asked for.
 *
 * A gift card line has nothing to ask for: a shippable gift card product
 * travels with a recipient like goods, but the card it issued stays
 * spendable, so a refund of the line would pay its value out a second time.
 *
 * @param int  $quantity  the line's quantity
 * @param int  $held      the quantity open returns already hold
 * @param bool $gift_card the line is a gift card product
 * @return int
 */
function pg_return_returnable($quantity, $held, $gift_card = false)
{
    if ($gift_card) {
        return 0;
    }

    return max(0, (int) $quantity - (int) $held);
}

/**
 * The quantities a customer typed into the boxes of the return form: a whole
 * number, or one grouped the site's way ("1.250" where thousands take a
 * point), becomes that number; an empty box and anything else ("1,5") stays
 * as it was typed for pg_return_check_lines() to judge. The API does not pass
 * here: its figures follow no site's separators.
 *
 * @param mixed      $posted     order item id => text
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return mixed
 */
function pg_return_posted_quantities($posted, $separators = null)
{
    if (!is_array($posted)) {
        return $posted;
    }

    foreach ($posted as $id => $typed) {
        if (is_string($typed)) {
            $count = pg_cart_posted_quantity($typed, $separators);
            $posted[$id] = ($count !== null) ? $count : trim($typed);
        }
    }

    return $posted;
}

/**
 * What a quantity box of the return form shows, and whether it is marked: a
 * refused request brings back what was typed, and the boxes that hold no
 * whole number or more than may go back are the ones to fix.
 *
 * @param string|null $typed pg_return_form_sent()'s quantity, null when the
 *                           request named nothing for the line
 * @param int         $left  what may still go back
 * @return array value, invalid
 */
function pg_return_quantity_box($typed, $left)
{
    if (($typed === null) || ($typed === '')) {
        return array('value' => '0', 'invalid' => false);
    }

    $count = pg_cart_posted_quantity($typed);

    return array('value' => $typed, 'invalid' => ($count === null) || ($count > $left));
}

/**
 * The lines a request names, checked against the lines of the delivery.
 *
 * A line is named by its order_items id with a whole, non-negative quantity;
 * zero or an empty box leaves it out. At least one line must remain, each one
 * of the delivery's, none above what is left on it.
 *
 * @param mixed $requested order item id => quantity
 * @param array $lines     order item id => name, returnable, gift_card
 * @param array $parts     order item id => the kept parts that come back
 *                         later (pg_return_later_check()): such a line is
 *                         asked for with a quantity of 0
 * @return array ok, error, lines (order item id => quantity)
 */
function pg_return_check_lines($requested, $lines, $parts = array())
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'lines' => array());
    };

    if (!is_array($requested)) {
        return $refuse(lang('Choose at least one item to return.'));
    }

    $out = array_map(function () {
        return 0;
    }, $parts);

    foreach ($requested as $id => $quantity) {

        $not_whole = isset($lines[(int) $id]['name'])
            ? lang(array('string' => '{var:1}: enter the number of items to return as a whole number.', 'vars' => array((string) pg_tr_data_text((string) $lines[(int) $id]['name']))))
            : lang('Enter the number of items to return as a whole number.');

        if (is_int($quantity)) {
            $count = $quantity;
        } elseif (is_string($quantity) && (preg_match('/^\s*\d{1,9}\s*$/', $quantity) === 1)) {
            $count = (int) $quantity;
        } elseif (is_string($quantity) && (trim($quantity) === '')) {
            // A number box the customer cleared arrives empty: nothing asked
            // for on that line, like 0.
            $count = 0;
        } else {
            return $refuse($not_whole);
        }

        if ($count < 0) {
            return $refuse($not_whole);
        }

        if ($count === 0) {
            continue;
        }

        $id = (int) $id;

        if (!isset($lines[$id]) || !is_array($lines[$id])) {
            return $refuse(lang('An item is not part of this delivery.'));
        }

        $name = isset($lines[$id]['name']) ? (string) pg_tr_data_text((string) $lines[$id]['name']) : '#' . $id;

        if (!empty($lines[$id]['gift_card'])) {
            return $refuse(lang(array(
                'string' => '{var:1} is a gift card and cannot be returned.',
                'vars'   => array($name))));
        }

        $returnable = isset($lines[$id]['returnable']) ? (int) $lines[$id]['returnable'] : 0;

        if ($count > $returnable) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');

            $error = !empty($lines[$id]['limited'])
                ? pg_return_sent_refusal($lines[$id])
                : lang(array(
                    'string' => '{var:1}: at most {var:2} can be returned.',
                    'vars'   => array($name, $returnable)));

            return $refuse($error);
        }

        $out[$id] = $count;
    }

    if (empty($out)) {
        return $refuse(lang('Choose at least one item to return.'));
    }

    if (count($out) > PG_RETURN_MAX_LINES) {
        return $refuse(lang('Too many items for one return.'));
    }

    return array('ok' => true, 'error' => '', 'lines' => $out);
}

/**
 * The request a new one repeats, if any: one still waiting for an answer,
 * made at most PG_RETURN_REPEAT_SECONDS before, with the same reason, note
 * and lines. That is the same form sent twice (a double click, a reload of
 * the answer page), not a second return.
 *
 * Quantities are read the way pg_return_check_lines() reads them; a value it
 * would not take is left out of the comparison, as are zeros.
 *
 * @param array  $recent    requests of the same order, delivery and person:
 *                          id, reason, customer_note, requested_at, items
 *                          (list of order_item_id, quantity, pieces)
 * @param string $reason    the new request's reason, as stored
 * @param string $note      its note, as stored
 * @param mixed  $requested order item id => quantity, as sent
 * @param int    $now       unix time of the new request
 * @param mixed  $pieces    order item id => pieces, as sent: other pieces
 *                          are another return (pg_return_pieces_differ())
 * @param mixed  $exchange  order item id => the wished product, as sent:
 *                          another wish is another return too
 * @param mixed  $parts     order item id => product id => units of a set's
 *                          kept parts, as sent
 * @return int the id of the request it repeats, or 0
 */
function pg_return_repeat_of($recent, $reason, $note, $requested, $now, $pieces = array(), $exchange = array(), $parts = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    if (!is_array($requested) || !is_array($recent)) {
        return 0;
    }

    $wanted = array();

    foreach ($requested as $id => $quantity) {
        if (is_int($quantity)) {
            $count = $quantity;
        } elseif (is_string($quantity) && (preg_match('/^\s*\d{1,9}\s*$/', $quantity) === 1)) {
            $count = (int) $quantity;
        } else {
            continue;
        }

        if ($count > 0) {
            $wanted[(int) $id] = $count;
        }
    }

    $parts = pg_return_later_asked($parts);
    $wanted += array_map(function () {
        return 0;
    }, $parts);

    if (empty($wanted)) {
        return 0;
    }

    ksort($wanted);

    foreach ($recent as $row) {
        $age = (int) $now - (int) $row['requested_at'];

        if (($age < 0) || ($age > PG_RETURN_REPEAT_SECONDS)) {
            continue;
        }

        if (((string) $row['reason'] !== (string) $reason) || ((string) $row['customer_note'] !== (string) $note)) {
            continue;
        }

        $held = array();
        $held_parts = array();

        foreach ((isset($row['items']) ? (array) $row['items'] : array()) as $item) {
            $item_id = (int) $item['order_item_id'];
            $held[$item_id] = (isset($held[$item_id]) ? $held[$item_id] : 0) + (int) $item['quantity'];

            if (!empty($item['coming'])) {
                $held_parts[$item_id] = array_column($item['coming'], 'quantity', 'product_id');
            }
        }

        ksort($held);

        if (($held === $wanted) && (pg_return_later_asked($held_parts) === $parts) && !pg_return_pieces_differ($row['items'], $pieces) && !pg_return_exchange_differ($row['items'], $exchange)) {
            return (int) $row['id'];
        }
    }

    return 0;
}

/* ---------------------------------------------------------------------------
   Reading
   --------------------------------------------------------------------------- */

/**
 * The quantities the returns of an order hold, per order line, and those the
 * buyer withdrew from online (includes/fn/withdrawals.php): a return opened
 * from such a statement is about the same pieces, so the larger of the two
 * counts. One query for an order without a statement, as its rows are asked
 * for in the same one.
 *
 * @param int   $order_id
 * @param int   $withdrawal_id the statement a return is being opened from,
 *                             whose own pieces hold nothing against it
 * @param array $withdrawn     set to the lines (order item id => true) a
 *                             statement holds pieces of and no return does
 * @return array order item id => quantity
 */
function pg_return_held($order_id, $withdrawal_id = 0, &$withdrawn = array())
{
    $held = array();
    $withdrawn = array();
    $stated = pg_schema_has('order_withdrawals') && pg_schema_has('order_returns', 'withdrawal_id');

    $rows = db_items(
        "SELECT
            order_returns.status,
            order_returns.shipped_at,
            order_returns.received_at,
            order_returns.refunded_at,
            order_return_items.order_item_id,
            order_return_items.quantity
        FROM order_returns
        JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE order_returns.order_id = '" . (int) $order_id . "'" . ($stated ? "
        UNION ALL
        SELECT 'stated', 0, 0, 0, 0, 0 FROM order_withdrawals WHERE order_withdrawals.order_id = '" . (int) $order_id . "'" : ""));

    $has_statement = in_array('stated', array_column((array) $rows, 'status'), true);

    foreach ($rows as $row) {
        if (($row['status'] !== 'stated') && pg_return_holds_goods($row)) {
            $item_id = (int) $row['order_item_id'];
            $held[$item_id] = (isset($held[$item_id]) ? $held[$item_id] : 0) + (int) $row['quantity'];
        }
    }

    if ($has_statement) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
        $taken = pg_withdrawal_taken_of_order($order_id, false, $withdrawal_id);
        $withdrawn = array_fill_keys(array_keys(array_diff_key(array_filter($taken), array_filter($held))), true);

        return $taken;
    }

    return $held;
}

/**
 * The product columns that say a product hands nothing over: a membership,
 * folder access, a subscription, an event ticket. pg_return_counter_goods()
 * and its SQL twin read them; a new kind of product is placed here.
 *
 * @return string[]
 */
function pg_return_counter_no_goods_columns()
{
    return array('membership_renewal', 'grant_private_access', 'recurring', 'gives_tickets');
}

/**
 * pg_return_counter_goods() as a SQL condition over a products row, joined
 * with LEFT JOIN: a product that is gone is goods.
 *
 * @param bool       $shipping_on ECOMMERCE_SHIPPING
 * @param string     $table       the products table's name or alias
 * @param array|null $columns     the columns of
 *                                pg_return_counter_no_goods_columns() the
 *                                table has; null asks the schema
 * @return string
 */
function pg_return_counter_goods_sql($shipping_on, $table = 'products', $columns = null)
{
    $table = (string) preg_replace('/[^a-z0-9_]/i', '', (string) $table);
    // The columns may hold NULL, which the pure rule reads as not set.
    $goods = '(COALESCE(' . $table . '.shippable, 1) = 1)';

    if (!$shipping_on) {
        $kinds = "(COALESCE(" . $table . ".selection_type, '') <> 'donation')";

        foreach (pg_return_counter_no_goods_columns() as $column) {
            if (($columns === null) ? pg_schema_has('products', $column) : in_array($column, $columns, true)) {
                $kinds .= ' AND (COALESCE(' . $table . '.' . $column . ', 0) <= 0)';
            }
        }

        $goods .= ' OR (' . $kinds . ')';
    }

    return '(' . $goods . ')';
}

/**
 * Whether a counter sale's line is goods handed over at the counter. The line
 * has no recipient to tell it, so its product does: a shippable one is goods,
 * and so is one deleted since, which only the person holding it can judge.
 * With shipping switched off the product screen does not ask whether a
 * product ships, so every product is goods but those that hand nothing over:
 * a donation, a membership, folder access, a subscription, an event ticket.
 * Pure.
 *
 * @param array $product     the product's shippable (null when it is gone),
 *                           selection_type, membership_renewal,
 *                           grant_private_access, recurring, gives_tickets
 * @param bool  $shipping_on ECOMMERCE_SHIPPING
 * @return bool
 */
function pg_return_counter_goods($product, $shipping_on)
{
    if (!isset($product['shippable']) || ((int) $product['shippable'] === 1)) {
        return true;
    }

    if ($shipping_on || (isset($product['selection_type']) && ($product['selection_type'] === 'donation'))) {
        return false;
    }

    foreach (pg_return_counter_no_goods_columns() as $column) {
        if (isset($product[$column]) && ((int) $product[$column] > 0)) {
            return false;
        }
    }

    return true;
}

/**
 * The lines of an order goods can be returned from: those sent to a
 * recipient (a line without one is not physical goods), or a counter sale's
 * goods (pg_return_counter_goods()), and not kept aside in the cart. Each
 * with what is left to ask for.
 *
 * The name is the product's own (products.short_description); the order
 * line's product_name is its code. A line is a gift card while its product
 * is one, and for good once it issued a card (gift_cards.order_item_id): the
 * card can still be spent after the product was deleted or changed.
 *
 * @param int $order_id
 * @param int  $ship_to_id one delivery only, or 0 for all
 * @param bool $staff      true: the lines without a delivery staff can take
 *                         back too (pg_return_undelivered_line())
 * @param int  $withdrawal_id the statement a return is being opened from
 *                         (pg_return_held())
 * @return array order item id => id, ship_to_id (0 without a delivery),
 *               product_id, name, code,
 *               quantity, price, shipped_quantity, held, gift_card,
 *               counter_waits (a counter pre-order not all handed over),
 *               returnable (0 on a gift card line; without $staff at most
 *               what was sent), exempt (pg_withdrawal_line_exempt(), read
 *               without $staff alone), sent, refunded, limited
 *               (pg_return_sent_lines()), kept_parts
 *               (pg_return_later_lines()), and its pieces
 *               (pg_return_pieces_lines())
 */
function pg_return_order_lines($order_id, $ship_to_id = 0, $staff = false, $withdrawal_id = 0)
{
    $order_id = (int) $order_id;

    if ($staff) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawals.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');
    $ship_to_id = (int) $ship_to_id;

    $rows = db_items(
        "SELECT
            order_items.id,
            order_items.ship_to_id,
            order_items.product_id,
            order_items.product_name,
            order_items.quantity,
            order_items.price,
            order_items.shipped_quantity,
            " . pg_counter_line_waits_sql() . " AS counter_waits,
            " . pg_order_line_title_sql() . " AS short_description,
            products.gift_card,
            EXISTS (SELECT 1 FROM gift_cards WHERE gift_cards.order_item_id = order_items.id) AS card_issued,
            products.shippable,
            products.selection_type,
            products.membership_renewal,
            products.grant_private_access,
            products.recurring" . ((!$staff && pg_schema_has('products', 'withdrawal_exempt')) ? ",
            products.withdrawal_exempt" : "") . (pg_schema_has('products', 'gives_tickets') ? ",
            products.gives_tickets" : "") . (pg_event_tickets_ready() ? ",
            EXISTS (SELECT 1 FROM event_tickets WHERE event_tickets.order_item_id = order_items.id) AS tickets_issued" : "") . ",
            order_items.calendar_event_id,
            calendar_events.reservations
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN calendar_events ON calendar_events.id = order_items.calendar_event_id
        WHERE
            (order_items.order_id = '" . $order_id . "')
            " . ($staff ? "" : "AND ((order_items.ship_to_id > 0) OR (orders.type = 'local'))") . "
            AND (order_items.saved_for_later = 0)
            " . (($ship_to_id > 0) ? "AND (order_items.ship_to_id = '" . $ship_to_id . "')" : "") . "
        ORDER BY order_items.id");

    $held = pg_return_held($order_id, $withdrawal_id, $withdrawn);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    $apart = pg_order_line_apart_codes(array_column((array) $rows, 'id'));
    $lines = array();

    $shipping_on = defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING == true);

    foreach ($rows as $row) {
        if (((int) $row['ship_to_id'] === 0) && !($staff ? pg_return_undelivered_line($row, $shipping_on) : pg_return_counter_goods($row, $shipping_on))) {
            continue;
        }

        $id = (int) $row['id'];
        $name = trim((string) $row['short_description']);
        $line_held = isset($held[$id]) ? $held[$id] : 0;
        $gift_card = ((int) $row['gift_card'] === 1) || ((int) $row['card_issued'] === 1);

        $lines[$id] = array(
            'id'               => $id,
            'ship_to_id'       => (int) $row['ship_to_id'],
            'product_id'       => (int) $row['product_id'],
            'name'             => ($name !== '') ? $name : (string) $row['product_name'],
            'code'             => (string) $row['product_name'],
            'apart'            => $apart[$id] ?? '',
            'quantity'         => (int) $row['quantity'],
            'price'            => (int) $row['price'],
            'shipped_quantity' => (int) $row['shipped_quantity'],
            'held'             => $line_held,
            'withdrawn'        => isset($withdrawn[$id]),
            'gift_card'        => $gift_card,
            'counter_waits'    => ((int) $row['counter_waits'] === 1),
            'returnable'       => pg_return_returnable($row['quantity'], $line_held, $gift_card),
            'exempt'           => array_key_exists('withdrawal_exempt', $row) ? pg_withdrawal_line_exempt($row) : '',
        );
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    return pg_return_pieces_lines(pg_return_later_lines($order_id, pg_return_sent_lines($order_id, $lines, $staff)));
}

/**
 * Where a counter sale stands for a return, in the shape of
 * pg_return_delivery_state(): handed over on the day of the sale
 * (delivery_date), with no recipient and no parcel. There is no withdrawal
 * window: that period is a distance sale's, and taking goods back over the
 * counter is the shop's own decision. Pure.
 *
 * @param string $sold_on Y-m-d, the day of the sale
 * @return array as pg_return_delivery_state(), with counter true
 */
function pg_return_counter_state($sold_on)
{
    return array(
        'ship_to'    => array(
            'id'            => 0,
            'name'          => '',
            'ship_to_name'  => '',
            'ship_date'     => pg_return_date($sold_on),
            'delivery_date' => pg_return_date($sold_on),
            'method_code'   => '',
        ),
        'parcels'    => array(),
        'goods_left' => true,
        'window'     => null,
        'counter'    => true,
    );
}

/**
 * Where a delivery stands for a return: whether its goods have left, its
 * parcels and its return window. A parcel sent long after the goods (a
 * repaired piece, a spare part) is listed but is not the delivery of the
 * sale: it moves neither the day of the delivery nor the window
 * (pg_delivery_told(); pg_shipment_later_sale() for an older address). A counter sale is asked for with ship_to_id 0
 * (pg_return_counter_state()).
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $today Y-m-d, or '' for today in the site's time zone
 * @return array|null ship_to (id, name, ship_to_name, ship_date,
 *                    delivery_date, method_code), parcels (number, carrier, delivered),
 *                    goods_left, window (pg_return_window()), counter (true,
 *                    on a counter sale only), undelivered (true, for the
 *                    lines without a delivery of any other order); null when
 *                    the delivery is not the order's
 */
function pg_return_delivery_state($order_id, $ship_to_id, $today = '')
{
    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;

    if (($order_id <= 0) || ($ship_to_id < 0)) {
        return null;
    }

    if ($ship_to_id === 0) {
        $sale = db_item("SELECT type, order_date FROM orders WHERE id = '" . $order_id . "'");

        if ($sale && ((string) $sale['type'] !== 'local')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
            return pg_return_undelivered_state();
        }

        return $sale ? pg_return_counter_state(((int) $sale['order_date'] > 0) ? date('Y-m-d', (int) $sale['order_date']) : '') : null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');

    $ship_to = db_item(
        "SELECT id, ship_to_name, first_name, last_name, ship_date, delivery_date, shipping_method_code, " . pg_delivery_told_column() . "
        FROM ship_tos
        WHERE (id = '" . $ship_to_id . "') AND (order_id = '" . $order_id . "')");

    if (!$ship_to) {
        return null;
    }

    if (pg_return_date($today) === '') {
        $today = date('Y-m-d');
    }

    // The carrier and delivery columns of a parcel came with 2026.11.0
    // (11.0.20); before that step only the number is there.
    $rich = pg_schema_has('shipping_tracking_numbers', 'delivered_at');

    $rows = db_items(
        "SELECT id, number" . ($rich ? ", carrier, status, source, created_at, shipped_at, delivered_at" : "") . "
        FROM shipping_tracking_numbers
        WHERE (ship_to_id = '" . $ship_to_id . "') AND (TRIM(number) != '')
        ORDER BY id");

    $method_code = (string) $ship_to['shipping_method_code'];
    $method = pg_shipment_methods(array($ship_to_id))[$ship_to_id];
    $default_carrier = function_exists('pg_shipping_default_carrier') ? pg_shipping_default_carrier() : '';
    $parcels = array();
    $arrivals = array();
    $sent_at = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_later.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
    $has_left = (bool) array_filter($rows, 'pg_shipment_left_shop');
    $sale = pg_shipment_later_sale((count($rows) > 1) ? pg_shipment_later_parcels($ship_to_id) : array(), (string) $ship_to['delivery_date']);

    foreach ($rows as $row) {
        $carrier = $rich ? strtolower(trim((string) $row['carrier'])) : '';

        if (($carrier === '') || !function_exists('pg_shipping_carrier_exists') || !pg_shipping_carrier_exists($carrier)) {
            $carrier = function_exists('pg_shipping_carrier') ? pg_shipping_carrier((string) $row['number'], $method, $default_carrier) : '';
        }

        $delivered = ($rich && ((int) $row['delivered_at'] > 0)) ? date('Y-m-d', (int) $row['delivered_at']) : '';

        if (($sale === null) || !in_array((int) $row['id'], $sale['later'], true)) {
            $arrivals[] = $delivered;
            // A bought label the carrier has not reported on was not sent yet.
            $sent_at = max($sent_at, pg_shipment_later_left($row));
        }

        $parcels[] = array(
            'number'    => trim((string) $row['number']),
            'carrier'   => $carrier,
            'delivered' => $delivered,
        );
    }

    $shipped_quantity = (int) db_value(
        "SELECT COALESCE(SUM(shipped_quantity), 0)
        FROM order_items
        WHERE (order_id = '" . $order_id . "') AND (ship_to_id = '" . $ship_to_id . "')");

    $arrived = pg_return_parcel_delivery($arrivals);

    $dates = array(
        'delivered'        => $arrived['delivered'],
        'parcel_delivered' => $arrived['latest'],
        'ship_date'        => ($sale !== null) ? $sale['ship_date'] : (string) $ship_to['ship_date'],
        'delivery_date'    => ($sale !== null) ? $sale['delivery_date'] : (string) $ship_to['delivery_date'],
        'parcel_sent'      => ($sent_at > 0) ? date('Y-m-d', $sent_at) : '',
    );

    // An address announced as delivered: the period runs from its last goods,
    // whatever was sent on it since.
    $told = pg_delivery_told($ship_to);
    $dates = ($told > 0) ? array('delivered' => date('Y-m-d', $told)) : $dates;

    // Nothing was sent, or a part was, and the goods still to come are not out
    // yet: the sale's own dates are a plan the product's day has moved away
    // from.
    $not_out = array('day' => '', 'all' => false);
    $back = array('waits' => false, 'all' => false);
    $part_sent = ($told === 0) && pg_ship_to_part_sent($order_id, $ship_to_id);

    if (($told === 0) && ($part_sent || (!$has_left && ($shipped_quantity <= 0)))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
        $not_out = pg_preorder_address_wait($ship_to_id, $today);
        $dates = pg_return_dates_not_out($dates, $not_out['day']);

        // Goods on back order have no day: they cannot have come before today.
        if (pg_schema_has('order_items', 'stock_taken')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
            $back = pg_pack_back_order_wait(pg_pack_line_states(array($ship_to_id)));
            $not_out['all'] = $not_out['all'] || $back['all'];
        }
    }

    $waits = ($told === 0) && (($rich && pg_delivery_told_on_road($rows, $today)) || $part_sent || $back['waits']);
    $dates = $waits ? pg_return_dates_part_sent($dates, $today) : $dates;
    $window = pg_return_window($dates + array('return_period_days' => pg_return_period_kept($order_id)), $today);

    return array(
        'ship_to'    => array(
            'id'            => (int) $ship_to['id'],
            'name'          => pg_person_name($ship_to['first_name'], $ship_to['last_name'], $ship_to['country'] ?? ''),
            'ship_to_name'  => trim((string) $ship_to['ship_to_name']),
            'ship_date'     => pg_return_date((string) $ship_to['ship_date']),
            'delivery_date' => pg_return_date((string) $ship_to['delivery_date']),
            'method_code'   => $method_code,
        ),
        'parcels'    => $parcels,
        'goods_left' => pg_return_goods_left($has_left, $shipped_quantity, $not_out['all'] ? '' : (string) $ship_to['ship_date'], $today),
        'window'     => $window,
    );
}

/**
 * The lines of some returns, each with the order line's name.
 *
 * @param int[] $return_ids
 * @return array return id => list of order_item_id, quantity, product_id,
 *               name, fit_quantity (units fit for sale, null while nobody
 *               has said), fit_location_id (0 for none), unsent_quantity
 *               (units that had not left the shop when the money went back,
 *               null when not written down), never_left (bool: of a return not
 *               refunded yet, staff said that its units never left),
 *               exchange_product_id (the variant wished for instead, 0 for
 *               money back), exchange (what it is called, or '')
 */
function pg_return_items_of($return_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $return_ids))));
    $out = array();

    if (empty($ids)) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');

    $rows = db_items(
        "SELECT
            order_return_items.return_id,
            order_return_items.order_item_id,
            order_return_items.quantity,
            " . (pg_return_exchange_ready() ? "order_return_items.exchange_product_id" : "0 AS exchange_product_id") . ",
            " . (pg_return_pieces_ready() ? "order_return_items.pieces" : "NULL AS pieces") . ",
            order_items.product_id,
            order_items.product_name,
            " . pg_order_line_title_sql() . " AS short_description" . (pg_schema_has('order_return_items', 'fit_quantity') ? ",
            order_return_items.fit_quantity,
            order_return_items.fit_location_id" : "") . (pg_schema_has('order_return_items', 'unsent_quantity') ? ",
            order_return_items.unsent_quantity,
            (SELECT order_returns.refunded_at FROM order_returns WHERE order_returns.id = order_return_items.return_id) AS refunded_at" : "") . "
        FROM order_return_items
        LEFT JOIN order_items ON order_items.id = order_return_items.order_item_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE order_return_items.return_id IN (" . implode(',', $ids) . ")
        ORDER BY order_return_items.id");
    $wished = pg_return_exchange_names(array_column($rows, 'exchange_product_id'));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    $apart = pg_order_line_apart_codes(array_column($rows, 'order_item_id'));

    foreach ($rows as $row) {
        $name = trim((string) $row['short_description']);

        $out[(int) $row['return_id']][] = array(
            'order_item_id' => (int) $row['order_item_id'],
            'pieces'        => pg_return_pieces_list($row['pieces']),
            'quantity'      => (int) $row['quantity'],
            'product_id'    => (int) $row['product_id'],
            'name'          => ($name !== '') ? $name : (string) $row['product_name'],
            'apart'         => $apart[(int) $row['order_item_id']] ?? '',
            'fit_quantity'    => isset($row['fit_quantity']) ? (int) $row['fit_quantity'] : null,
            'fit_location_id' => isset($row['fit_location_id']) ? (int) $row['fit_location_id'] : 0,
            'unsent_quantity' => (isset($row['unsent_quantity']) && ((int) $row['refunded_at'] > 0)) ? (int) $row['unsent_quantity'] : null,
            'never_left'    => ((int) ($row['unsent_quantity'] ?? 0) > 0) && ((int) $row['refunded_at'] === 0),
            'exchange_product_id' => (int) $row['exchange_product_id'],
            'exchange'      => $wished[(int) $row['exchange_product_id']] ?? '',
        );
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    return pg_return_later_items($out);
}

/**
 * One return with its lines, or null.
 *
 * @param int $return_id
 * @return array|null the order_returns row, plus items
 */
function pg_return_load($return_id)
{
    if (((int) $return_id <= 0) || !pg_returns_ready()) {
        return null;
    }

    $return = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return_id . "'");

    if (!$return) {
        return null;
    }

    $return = pg_return_rows_stated(pg_return_rows_waived(array($return)))[0];
    $items = pg_return_items_of(array($return['id']));
    $return['items'] = isset($items[(int) $return['id']]) ? $items[(int) $return['id']] : array();

    return $return;
}

/**
 * Return rows with what their exchange orders say (pg_return_exchange_rows()),
 * unread where none of them has one, or all were asked before.
 *
 * @param array $returns order_returns rows
 * @return array the rows, their keys kept
 */
function pg_return_rows_exchanged($returns)
{
    if (!array_filter((array) $returns, function ($return) { return !empty($return['exchange_order_id']) && !array_key_exists('exchange_made', $return); })) {
        return $returns;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

    return pg_return_exchange_rows($returns);
}

/**
 * The returns of an order, newest first, each with its lines.
 *
 * @param int $order_id
 * @return array[]
 */
function pg_returns_of_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_returns_ready()) {
        return array();
    }

    $returns = db_items("SELECT * FROM order_returns WHERE order_id = '" . (int) $order_id . "' ORDER BY id DESC");

    if (empty($returns)) {
        return array();
    }

    $returns = pg_return_rows_stated(pg_return_rows_waived($returns));
    $items = pg_return_items_of(array_map(function ($row) { return (int) $row['id']; }, $returns));

    foreach ($returns as $index => $return) {
        $returns[$index]['items'] = isset($items[(int) $return['id']]) ? $items[(int) $return['id']] : array();
    }

    return $returns;
}

/* ---------------------------------------------------------------------------
   Writing
   --------------------------------------------------------------------------- */

/**
 * The name of the lock that keeps two requests for one order from both
 * passing the quantity check. GET_LOCK names belong to the whole database
 * server, so the name carries the database.
 *
 * @param int         $order_id
 * @param string|null $database database@host; null = the connection's
 * @return string
 */
function pg_return_lock_name($order_id, $database = null)
{
    if ($database === null) {
        $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");
    }

    return 'pg_return_' . md5((string) $database) . '_' . (int) $order_id;
}

/**
 * The locks a return's refund runs under, in the order it takes them: the
 * order's return lock, then its payment refund lock, which the order screen's
 * refund and a store credit refund take too. Holding both, the money left
 * (orders.total - refunded_amount) read next cannot change before the refund
 * is written. Nobody takes them the other way round, so two requests never
 * each wait for the other's lock. Pure when $database is given.
 *
 * @param int         $order_id
 * @param string|null $database database@host; null = the connection's
 * @return array lock names, the first one taken first
 */
function pg_return_refund_lock_names($order_id, $database = null)
{
    return array(pg_return_lock_name($order_id, $database), pg_payment_refund_lock_name($order_id, $database));
}

/**
 * The request a new one repeats, read from the database: one of the same
 * order and delivery, made from the same place (source) by the same person,
 * still waiting for an answer (a counter sale's: for its refund) and recent
 * enough for pg_return_repeat_of().
 *
 * @param int    $order_id
 * @param int    $ship_to_id
 * @param string $source
 * @param int    $user_id
 * @param string $reason     as stored
 * @param string $note       as stored
 * @param mixed  $quantities order item id => quantity, as sent
 * @param int    $now        unix time of the new request
 * @param mixed  $pieces     order item id => pieces, as sent
 * @param mixed  $exchange   order item id => the wished product, as sent
 * @param mixed  $parts      order item id => product id => units of a set's
 *                           kept parts, as sent
 * @param bool   $never_left its units never left the shop: a return of others
 *                           is not the same one
 * @return int the id of the request it repeats, or 0
 */
function pg_return_find_repeat($order_id, $ship_to_id, $source, $user_id, $reason, $note, $quantities, $now, $pieces = array(), $exchange = array(), $parts = array(), $never_left = false)
{
    // A statement of withdrawal lets each of its pieces into one return
    // (pg_withdrawal_return_lines()); two statements may read the same.
    if ($source === 'withdrawal') {
        return 0;
    }

    $recent = db_items(
        "SELECT id, reason, customer_note, requested_at
        FROM order_returns
        WHERE
            order_id = '" . (int) $order_id . "'
            AND ship_to_id = '" . (int) $ship_to_id . "'
            AND status = '" . (((int) $ship_to_id === 0) ? 'received' : 'requested') . "'
            AND source = '" . e($source) . "'
            AND requested_by = '" . (int) $user_id . "'
            AND requested_at >= '" . ((int) $now - PG_RETURN_REPEAT_SECONDS) . "'
        ORDER BY id DESC
        LIMIT 10");

    if (empty($recent)) {
        return 0;
    }

    $items = pg_return_items_of(array_column($recent, 'id'));

    foreach ($recent as $index => $row) {
        $recent[$index]['items'] = isset($items[(int) $row['id']]) ? $items[(int) $row['id']] : array();

        if (in_array(true, array_column($recent[$index]['items'], 'never_left'), true) !== (bool) $never_left) {
            unset($recent[$index]);
        }
    }

    return pg_return_repeat_of($recent, $reason, $note, $quantities, $now, $pieces, $exchange, $parts);
}

/**
 * Everything pg_return_create() checks before it writes, without writing or
 * taking the order's lock, in the same order and with the same refusals: the
 * reason and the note, the order and its status, the delivery, the same form
 * sent again, then a customer's timing and the lines. pg_return_create()
 * runs it first; an external API rehearsal (X-Dry-Run) stops after it.
 *
 * The repeat and the lines are read again by pg_return_create() under the
 * lock, where they are final: another request may take the last units
 * meanwhile. A repeat is looked for before the timing and the lines, because
 * the request it repeats was already accepted: its day may have ended since
 * (a retry after midnight on the deadline day) and it may have taken every
 * unit.
 *
 * A refusal names the request field it is about (ship_to_id, reason, note or
 * items; '' when it is about the order or the delivery's timing) and a code
 * a caller branches on rather than on the sentence: not_installed,
 * withdrawal_missing (source withdrawal without its statement),
 * reason_missing, note_missing, order_missing, order_not_returnable,
 * delivery_not_in_order, order_unpaid (lines without a delivery of an order
 * whose payment is not recorded), not_sent, delivery_date_unknown,
 * window_closed or lines.
 *
 * @param int    $order_id
 * @param int    $ship_to_id the delivery the goods came in
 * @param array  $quantities order item id => quantity
 * @param string $reason     a code of pg_return_reasons()
 * @param string $note       the customer's words; needed for "other"
 * @param array  $options    as pg_return_create() takes them
 * @return array ok, error, field, code, and what it worked out: source,
 *               user_id, time, today, reason and note as stored, repeat (the
 *               request this one repeats, or 0: its lines are not checked
 *               then), lines (order item id => quantity), pieces (order item
 *               id => the pieces that come back), exchange (order item id =>
 *               the variant wished for instead), parts (order item id =>
 *               product id => units of a returned set's kept parts; the line
 *               is in lines with 0), counter (a counter
 *               sale's goods or lines without a delivery, received as the
 *               return is recorded), withdrawal_id (0 for a return of its
 *               own)
 */
function pg_return_create_check($order_id, $ship_to_id, $quantities, $reason, $note, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    $now = isset($options['time']) ? (int) $options['time'] : time();
    $pieces = $options['pieces'] ?? array();
    $exchange = $options['exchange'] ?? array();
    $parts = $options['parts'] ?? array();
    $never_left = !empty($options['never_left']);
    $quantities = pg_return_pieces_quantities($quantities, $pieces);

    $result = array(
        'ok'      => false,
        'error'   => '',
        'field'   => '',
        'code'    => '',
        'source'  => (isset($options['source']) && in_array($options['source'], array('customer', 'panel', 'api', 'withdrawal'), true)) ? $options['source'] : 'panel',
        'user_id' => isset($options['user_id']) ? max(0, (int) $options['user_id']) : 0,
        'time'    => $now,
        'today'   => (isset($options['today']) && (pg_return_date($options['today']) !== '')) ? $options['today'] : date('Y-m-d', $now),
        'reason'  => '',
        'note'    => '',
        'repeat'  => 0,
        'lines'   => array(),
        'pieces'  => array(),
        'exchange' => array(),
        'parts'   => array(),
        'counter' => false,
        'withdrawal_id' => 0,
    );

    if (($result['source'] === 'withdrawal') && pg_schema_has('order_returns', 'withdrawal_id')) {
        $result['withdrawal_id'] = max(0, (int) ($options['withdrawal_id'] ?? 0));
    }

    $refuse = function ($error, $code, $field = '') use (&$result) {
        return array_merge($result, array('ok' => false, 'error' => $error, 'code' => $code, 'field' => $field));
    };

    if (!pg_returns_ready()) {
        return $refuse(lang('Returns are not installed yet: the database has to be updated first.'), 'not_installed');
    }

    if (($result['source'] === 'withdrawal') && ($result['withdrawal_id'] === 0)) {
        return $refuse(lang('The statement of withdrawal could not be found.'), 'withdrawal_missing');
    }

    $result['reason'] = pg_return_reason($reason);
    $result['note'] = pg_return_text($note, PG_RETURN_NOTE_MAX);

    if ($result['reason'] === '') {
        return $refuse(lang('Choose a reason for the return.'), 'reason_missing', 'reason');
    }

    if (($result['reason'] === 'other') && ($result['note'] === '')) {
        return $refuse(lang('Tell us why you are returning the goods.'), 'note_missing', 'note');
    }

    $order = db_item("SELECT id, status FROM orders WHERE id = '" . $order_id . "'");

    if (!$order) {
        return $refuse(lang('The order could not be found.'), 'order_missing');
    }

    if (!in_array((string) $order['status'], array('complete', 'exported'), true)) {
        return $refuse(lang('Only a completed order can be returned.'), 'order_not_returnable');
    }

    // The goods of a counter sale come back over the counter, and a line
    // without a delivery has nothing to send: staff, or an app for them,
    // record such a return, never the customer.
    $by_customer = pg_return_customer_rules($result['source'], $options);
    $state = (($ship_to_id > 0) || (!$by_customer && ($options['no_delivery'] ?? true))) ? pg_return_delivery_state($order_id, $ship_to_id, $result['today']) : null;
    $result['counter'] = pg_return_received_at_once($state);

    if ($state === null) {
        return $refuse(lang('That delivery is not part of this order.'), 'delivery_not_in_order', 'ship_to_id');
    }

    if (!empty($state['undelivered']) && pg_return_undelivered_waiting($order_id)) {
        return $refuse(pg_return_unpaid_text(), 'order_unpaid');
    }

    // The same form sent again answers with the request it repeats before
    // the timing rules: that request was already accepted, and a retry that
    // crosses midnight on the deadline day would otherwise be refused as late.
    $result['repeat'] = pg_return_find_repeat($order_id, $ship_to_id, $result['source'], $result['user_id'], $result['reason'], $result['note'], $quantities, $now, $pieces, $exchange, $parts, $never_left);

    if ($result['repeat'] > 0) {
        $result['ok'] = true;

        return $result;
    }

    if (pg_return_customer_rules($result['source'], $options)) {
        $breach = pg_return_rule_breach($state);

        if ($breach === 'not_sent') {
            // A bought label closes the customer's cancel too, and so does
            // a parcel closed for pickup.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

            if ($state['parcels'] || pg_pack_order_pickup_closed($order_id)) {
                return $refuse(lang('This delivery has not been sent yet. Please contact the shop.'), 'not_sent');
            }

            return $refuse(lang('This delivery has not been sent yet. The order can be cancelled instead.'), 'not_sent');
        }

        // No date at all is known for the delivery: the deadline cannot be
        // worked out, so staff decide rather than the code guessing one.
        if ($breach === 'delivery_date_unknown') {
            return $refuse(lang('We cannot tell when this delivery arrived. Please contact us to return it.'), 'delivery_date_unknown');
        }

        if ($breach === 'window_closed') {
            return $refuse(lang('The return period for this delivery has ended.'), 'window_closed');
        }
    }

    $order_lines = $by_customer ? pg_return_order_lines($order_id, $ship_to_id) : pg_return_staff_lines($order_id, $ship_to_id, $result['withdrawal_id']);
    $checked = pg_return_checked_lines($order_id, $order_lines, $quantities, $pieces, $exchange, $parts, $by_customer, $never_left);

    if (!$checked['ok']) {
        // The two reads above are not taken together: the request this one
        // repeats may have been committed between them, and its units then
        // count as held. Asked once more, it answers as the repeat it is,
        // as it would under the lock.
        $result['repeat'] = pg_return_find_repeat($order_id, $ship_to_id, $result['source'], $result['user_id'], $result['reason'], $result['note'], $quantities, $now, $pieces, $exchange, $parts, $never_left);

        if ($result['repeat'] > 0) {
            $result['ok'] = true;

            return $result;
        }

        return $refuse($checked['error'], 'lines', 'items');
    }

    // A product without the right of withdrawal comes back for the shop's
    // fault alone.
    if ($by_customer) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exempt.php');
        $exempt = pg_return_exempt_refusal($checked['lines'], $order_lines, $result['reason']);

        if ($exempt !== '') {
            return $refuse($exempt, 'line_exempt', 'items');
        }
    }

    $result['ok'] = true;
    $result['lines'] = $checked['lines'];
    $result['pieces'] = $checked['pieces'];
    $result['exchange'] = $checked['exchange'];
    $result['parts'] = $checked['parts'];

    return $result;
}

/**
 * Everything a request names of a delivery's lines, checked: the quantities,
 * the kept parts of returned sets, the pieces and the variants wished for.
 *
 * @param int   $order_id
 * @param array $order_lines pg_return_order_lines()
 * @param mixed $quantities  order item id => quantity
 * @param mixed $pieces      order item id => pieces
 * @param mixed $exchange    order item id => the variant wished for
 * @param mixed $parts       order item id => product id => units
 * @param bool  $by_customer the pieces have to be named
 * @param bool  $never_left  the units never left the shop
 * @return array ok, error, lines, pieces, exchange, parts
 */
function pg_return_checked_lines($order_id, array $order_lines, $quantities, $pieces, $exchange, $parts, $by_customer, $never_left = false)
{
    $later = pg_return_later_check($parts, $order_lines, $quantities);

    if (!$later['ok']) {
        return array('ok' => false, 'error' => $later['error'], 'lines' => array(), 'pieces' => array(), 'exchange' => array(), 'parts' => array());
    }

    $checked = pg_return_pieces_check(pg_return_check_lines($quantities, $order_lines, $later['parts']), $order_lines, $pieces, $by_customer);

    $checked = pg_return_exchange_check($checked, $order_lines, $exchange, $order_id) + array('parts' => $later['parts']);

    if ($never_left && $checked['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
        $refusal = pg_return_never_left_refusal($order_id, $order_lines, $checked['lines'], $checked['parts'], $by_customer);
        $checked = ($refusal !== '') ? array('ok' => false, 'error' => $refusal) + $checked : $checked;
    }

    return $checked;
}

/**
 * Records a return request.
 *
 * The caller has already checked that the person may ask for this order: a
 * customer that it is theirs, staff that they have commerce rights.
 *
 * The checks are pg_return_create_check()'s; the same form sent again and
 * the lines are checked once more under the order's lock. A new request is
 * announced as order.return.requested once it is written and the lock is
 * let go; the same form sent again is not.
 *
 * The goods of a counter sale are on the counter already, and a line without
 * a delivery has nothing to send: their return is written as received,
 * approved by the person who records it, and is announced as
 * order.return.received too.
 *
 * @param int    $order_id
 * @param int    $ship_to_id the delivery the goods came in
 * @param array  $quantities order item id => quantity
 * @param string $reason     a code of pg_return_reasons()
 * @param string $note       the customer's words; needed for "other"
 * @param array  $options    source ('customer', 'panel', 'api' or
 *                           'withdrawal'; a customer request must be in
 *                           time), withdrawal_id (with 'withdrawal': the
 *                           buyer's statement it is opened from, whose
 *                           pieces are the most it takes), customer_rules (true:
 *                           an api request is held to the customer's timing
 *                           rules too, pg_return_customer_rules()), user_id
 *                           (who asked), time (unix time, defaults to now),
 *                           today (Y-m-d, defaults to today), pieces (order
 *                           item id => the pieces ticked,
 *                           pg_return_pieces_check(): a request held to the
 *                           customer's rules has to name them), exchange
 *                           (order item id => the variant wished for
 *                           instead, pg_return_exchange_check()), parts
 *                           (order item id => product id => units: kept parts
 *                           of a set returned before, pg_return_later_check()),
 *                           never_left (true: the units never left the shop,
 *                           includes/fn/return_never_left.php)
 * @return array ok, error, id, repeat (true when the request was the same
 *               form sent again and id is the request it repeats), field and
 *               code (pg_return_create_check()'s, and busy when another
 *               return of the order was being saved)
 */
function pg_return_create($order_id, $ship_to_id, $quantities, $reason, $note, $options = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $refuse = function ($error, $code, $field = '') {
        return array('ok' => false, 'error' => $error, 'id' => 0, 'repeat' => false, 'field' => $field, 'code' => $code);
    };

    $order_id = (int) $order_id;
    $ship_to_id = (int) $ship_to_id;

    $checked = pg_return_create_check($order_id, $ship_to_id, $quantities, $reason, $note, $options);

    if (!$checked['ok']) {
        return $refuse($checked['error'], $checked['code'], $checked['field']);
    }

    $source = $checked['source'];
    $user_id = $checked['user_id'];
    $now = $checked['time'];
    $reason = $checked['reason'];
    $note = $checked['note'];
    $pieces = $options['pieces'] ?? array();
    $exchange = $options['exchange'] ?? array();
    $parts = $options['parts'] ?? array();
    $never_left = !empty($options['never_left']);
    $quantities = pg_return_pieces_quantities($quantities, $pieces);

    // A second request for the same order (a double click, the customer and
    // staff at once) waits here, then sees what the first one took.
    $lock = pg_return_lock_name($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $refuse(lang('Another return is being saved for this order. Try again in a moment.'), 'busy');
    }

    // The same form sent again while the first one was being saved answers
    // with that request, before the quantity check: the first one may have
    // taken every unit, and the page the customer ends up seeing is the
    // answer to the second.
    $repeat = pg_return_find_repeat($order_id, $ship_to_id, $source, $user_id, $reason, $note, $quantities, $now, $pieces, $exchange, $parts, $never_left);

    if ($repeat > 0) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return array('ok' => true, 'error' => '', 'id' => $repeat, 'repeat' => true, 'field' => '', 'code' => '');
    }

    $by_customer = pg_return_customer_rules($source, $options);
    $order_lines = $by_customer ? pg_return_order_lines($order_id, $ship_to_id) : pg_return_staff_lines($order_id, $ship_to_id, $checked['withdrawal_id']);
    $lines = pg_return_checked_lines($order_id, $order_lines, $quantities, $pieces, $exchange, $parts, $by_customer, $never_left);

    if (!$lines['ok']) {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

        return $refuse($lines['error'], 'lines', 'items');
    }

    // Both tables are InnoDB: a failed statement ends the request before the
    // commit, and the half-written return goes with the connection.
    db("START TRANSACTION");

    // A new return's last change is its request (pg_return_touch_sql()).
    $stamped = pg_schema_has('order_returns', 'updated_at');

    $counter = $checked['counter'];

    db("INSERT INTO order_returns (order_id, ship_to_id, status, reason, customer_note, decision_note, source, requested_by, requested_at" . ($stamped ? ", updated_at" : "") . (($checked['withdrawal_id'] > 0) ? ", withdrawal_id" : "") . ($counter ? ", decided_by, decided_at, received_at" : "") . ")
        VALUES (
            '" . $order_id . "',
            '" . $ship_to_id . "',
            '" . ($counter ? 'received' : 'requested') . "',
            '" . e($reason) . "',
            '" . e($note) . "',
            '',
            '" . e($source) . "',
            '" . $user_id . "',
            '" . $now . "'" . ($stamped ? ", '" . $now . "'" : "") . (($checked['withdrawal_id'] > 0) ? ", '" . $checked['withdrawal_id'] . "'" : "") . ($counter ? ", '" . $user_id . "', '" . $now . "', '" . $now . "'" : "") . ")");

    $return_id = (int) mysqli_insert_id(db::$con);
    $values = array();

    foreach ($lines['lines'] as $item_id => $quantity) {
        $said = pg_return_pieces_text($lines['pieces'][$item_id]);
        $values[] = "('" . $return_id . "', '" . (int) $item_id . "', '" . (int) $quantity . "'"
            . (pg_return_pieces_ready() ? ", " . (($said !== null) ? "'" . e($said) . "'" : "NULL") : "")
            . (pg_return_exchange_ready() ? ", '" . (int) ($lines['exchange'][$item_id] ?? 0) . "'" : "")
            . ($never_left ? ", '" . (int) $quantity . "'" : "") . ")";
    }

    db("INSERT INTO order_return_items (return_id, order_item_id, quantity" . (pg_return_pieces_ready() ? ", pieces" : "") . (pg_return_exchange_ready() ? ", exchange_product_id" : "") . ($never_left ? ", unsent_quantity" : "") . ") VALUES " . implode(', ', $values));
    pg_return_later_write($return_id, $lines['parts']);

    db("COMMIT");

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    // Outside the transaction and the lock: an event is queued, never sent,
    // and is never the reason a request fails.
    pg_return_announce('order.return.requested', $return_id);

    if ($counter) {
        // As pg_return_move() does for goods that arrive: their refund falls
        // due from here on.
        pg_return_reminder_job_switch_on();
        pg_return_announce('order.return.received', $return_id);
    }

    return array('ok' => true, 'error' => '', 'id' => $return_id, 'repeat' => false, 'field' => '', 'code' => '');
}

/**
 * What an order.return.* event carries. The order comes first, as in every
 * order.* event: id is the ORDER's id (the Workspace finds the record an
 * order.* event is about under id, ws_events_record_of()), then the return.
 * The lines are ids, quantities, the numbers of the pieces the return names
 * and what came back of a set; the names, and what a piece's form says, are
 * GET /orders/{id}'s.
 *
 * @param array  $return       a row of pg_return_load(), with its items
 * @param string $order_number
 * @param array  $extra        what the event adds (the refund's amount,
 *                             refund_method and unclear); never one of the
 *                             fields above
 * @return array id, order_number, return_id, ship_to_id, status (after the
 *               move), source, reason, without_goods (they are not wanted
 *               back), items (order_item_id, quantity, pieces: the units
 *               that come back, null while not said, exchange_product_id:
 *               the variant wished for instead, null for money back, parts:
 *               a set's products as GET /returns/{id} gives them, empty while
 *               not said),
 *               exchange_order_id and exchange_order_number (null for none,
 *               read from exchange_made), then $extra
 */
function pg_return_event_payload($return, $order_number, $extra = array())
{
    $items = array();

    foreach ((array) (isset($return['items']) ? $return['items'] : array()) as $item) {
        $items[] = array(
            'order_item_id' => (int) $item['order_item_id'],
            'quantity'      => (int) $item['quantity'],
            'pieces'        => !empty($item['pieces']) ? $item['pieces'] : null,
            'exchange_product_id' => !empty($item['exchange_product_id']) ? (int) $item['exchange_product_id'] : null,
            'parts'         => $item['parts'] ?? array_map(function ($part) {
                return array('product_id' => $part['product_id'], 'quantity' => $part['quantity'], 'kept_quantity' => $part['quantity'] - $part['units'], 'fit_quantity' => null, 'kept_amount' => 0);
            }, $item['coming'] ?? array()),
        );
    }

    $payload = array(
        'id'           => (int) $return['order_id'],
        'order_number' => (string) $order_number,
        'return_id'    => (int) $return['id'],
        'ship_to_id'   => (int) $return['ship_to_id'],
        'status'       => (string) $return['status'],
        'source'       => (string) $return['source'],
        'reason'       => (string) $return['reason'],
        'without_goods' => pg_return_without_goods($return),
        'items'        => $items,
        'exchange_order_id'     => !empty($return['exchange_made']) ? (int) $return['exchange_made']['id'] : null,
        'exchange_order_number' => !empty($return['exchange_made']) ? (string) $return['exchange_made']['order_number'] : null,
    );

    return $payload + (array) $extra;
}

/**
 * Announces an event of a return (order.return.*) to the webhooks and the
 * Workspace through pg_announce(), which is silent without the API and never
 * the reason a request fails. A return that cannot be read is not announced.
 *
 * @param string    $event
 * @param int|array $return the return's id, or the row pg_return_load() gave
 * @param array     $extra  what the event adds (pg_return_event_payload())
 */
function pg_return_announce($event, $return, $extra = array())
{
    if (!is_array($return)) {
        $return = pg_return_load((int) $return);
    }

    if (!is_array($return) || !function_exists('pg_announce')) {
        return;
    }

    $order_number = db_value("SELECT order_number FROM orders WHERE id = '" . (int) $return['order_id'] . "'");

    if ((int) ($return['exchange_order_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
        $return['exchange_made'] = pg_return_exchange_order($return);
    }

    // Read here: the row may be from before the goods were written.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
    $return = pg_return_rows_parts(array($return))[0];

    pg_announce($event, pg_return_event_payload($return, (string) $order_number, $extra));
}

/**
 * Moves a return to another status and stamps when.
 *
 * Approving or rejecting records who decided and the note given with it
 * (shown to the customer); approving may also say which carrier the goods go
 * back with and the code the customer gives it. Sending back may carry the
 * tracking number and the carrier. The move is made only from the status the
 * return was read in, so two people answering at once cannot both win. A
 * caller that knows which status its person saw passes it as status_was: a
 * return in any other status is refused, even when the move would be allowed
 * from there (a close sent from a page that showed refunded, after a refused
 * refund put the return back to received).
 *
 * @param int    $return_id
 * @param string $to
 * @param array  $options by ('customer' or staff), user_id, time, note,
 *                        carrier, carrier_code, tracking_number, announce
 *                        (false: the caller announces the move itself, after
 *                        letting go of a lock it holds), status_was (the
 *                        status the caller's page showed; left out, nothing
 *                        is compared)
 * @return array ok, error, return (the row as it is now)
 */
function pg_return_move($return_id, $to, $options = array())
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'return' => null);
    };

    if (!pg_returns_ready()) {
        return $refuse(lang('Returns are not installed yet: the database has to be updated first.'));
    }

    $return = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return_id . "'");

    if (!$return) {
        return $refuse(lang('The return could not be found.'));
    }

    $by = (isset($options['by']) && ($options['by'] === 'customer')) ? 'customer' : 'staff';
    $from = (string) $return['status'];
    $to = pg_return_status($to);

    // A move sent from a page that showed another status would act on a
    // state its person never saw. Compared with the row read here, which a
    // caller holding the order's return lock (pg_return_staff_move()) reads
    // under it; the conditional UPDATE below still guards the callers that
    // take no lock (the customer's moves).
    if (is_array($options) && array_key_exists('status_was', $options) && !pg_return_status_seen($options['status_was'], $from)) {
        return $refuse(lang('The return was changed in the meantime. Open it again.'));
    }

    if (($to === '') || !pg_return_can_move($from, $to, $by)) {
        return $refuse(lang(array(
            'string' => 'A return that is "{var:1}" cannot become "{var:2}".',
            'vars'   => array(pg_return_status_label($from), ($to !== '') ? pg_return_status_label($to) : '?'))));
    }

    if (($to === 'given_back') && !pg_return_can_give_back($return)) {
        return $refuse(lang('Only goods that were received and not refunded can go back to the customer.'));
    }

    if (($from === 'approved') && ($to === 'refunded') && !pg_return_can_refund($return)) {
        return $refuse(pg_return_not_refundable_text());
    }

    if ($to === 'given_back') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

        if (pg_return_later_in_the_way($return_id, pg_return_later_of_order((int) $return['order_id']))) {
            return $refuse(lang('A part the buyer kept of this return is in another return, so these goods cannot go back to them.'));
        }
    }

    // Its worth paid another order: that one is cancelled first.
    if (in_array($to, array('rejected', 'closed', 'given_back'), true) && ((int) ($return['exchange_order_id'] ?? 0) > 0) && ($from !== 'refunded')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
        $exchange_order = pg_return_exchange_order($return);

        if ($exchange_order !== null) {
            return $refuse(lang(array('string' => 'Order {var:1} was made in exchange for this return: cancel that order first.', 'vars' => array((string) $exchange_order['order_number']))));
        }
    }

    // A page opened before staff said so may still offer it.
    if (($to === 'shipped') && pg_return_without_goods($return)) {
        return $refuse(lang('Nothing has to be sent back for this return.'));
    }

    $taken_up = ($from === 'closed') && ($to === 'received');

    if ($taken_up && !pg_return_can_take_up($return)) {
        return $refuse(pg_return_take_up_text());
    }

    $now = isset($options['time']) ? (int) $options['time'] : time();
    $set = array(
        "status = '" . e($to) . "'",
        pg_return_stamp_column($to) . " = '" . $now . "'",
    );

    // The return is open again.
    if ($taken_up) {
        $set[] = "closed_at = 0";
    }

    if (in_array($to, array('approved', 'rejected'), true)) {
        $set[] = "decided_by = '" . (isset($options['user_id']) ? max(0, (int) $options['user_id']) : 0) . "'";
        $set[] = "decision_note = '" . e(pg_return_text(isset($options['note']) ? $options['note'] : '', PG_RETURN_NOTE_MAX)) . "'";
    }

    if (in_array($to, array('approved', 'shipped'), true) && isset($options['carrier'])) {
        $set[] = "carrier = '" . e(pg_return_carrier($options['carrier'])) . "'";
    }

    if (($to === 'approved') && isset($options['carrier_code'])) {
        $set[] = "carrier_code = '" . e(pg_return_text($options['carrier_code'], 64)) . "'";
    }

    if (($to === 'shipped') && isset($options['tracking_number'])) {
        $set[] = "tracking_number = '" . e(pg_return_text($options['tracking_number'], 100)) . "'";
    }

    db("UPDATE order_returns SET " . implode(', ', $set) . pg_return_touch_sql() . "
        WHERE (id = '" . (int) $return['id'] . "') AND (status = '" . e($from) . "')" . ($taken_up ? " AND (shipped_at > 0)" : "")
        // The customer's move takes no lock: asked again on the row itself.
        . ((($to === 'shipped') && pg_audit_ready()) ? " AND NOT EXISTS (SELECT 1 FROM audit_log WHERE " . pg_return_goods_waived_sql("= '" . (int) $return['id'] . "'") . ")" : ""));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return $refuse(lang('The return was changed in the meantime. Open it again.'));
    }

    // From here on a refund falls due, and the daily reminder has to run.
    if (in_array($to, array('shipped', 'received'), true)) {
        pg_return_reminder_job_switch_on();
    }

    $after = pg_return_load($return['id']);

    // Goods that are here had left the shop after all.
    if (($to === 'received') && in_array(true, array_column((array) ($after['items'] ?? array()), 'never_left'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
        pg_return_unsent_clear($return['id']);
        $after = pg_return_load($return['id']);
    }

    // Approved and received are announced here only for a caller that does
    // not announce them itself. pg_return_staff_move(), behind one return's
    // screen and a bulk approval (one event per request it approves), passes
    // announce => false and announces once it has let go of the order's
    // lock. Refunded is not: pg_return_refund() moves the return there
    // before the payment service is asked and puts it back on a refusal, so
    // it announces the refund itself once the outcome stands. A rejection,
    // the parcel sent back and a closing are not announced.
    if (in_array($to, array('approved', 'received'), true) && (!isset($options['announce']) || ($options['announce'] !== false))) {
        pg_return_announce('order.return.' . $to, $after);
    }

    return array('ok' => true, 'error' => '', 'return' => $after);
}

/**
 * Removes the returns of an order that is being deleted.
 *
 * @param int $order_id
 */
function pg_returns_delete_for_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_returns_ready()) {
        return;
    }

    // The parts of returned sets first: they are found by their line.
    if (pg_schema_has('order_return_item_parts')) {
        db("DELETE order_return_item_parts
            FROM order_return_item_parts
            JOIN order_return_items ON order_return_items.id = order_return_item_parts.return_item_id
            JOIN order_returns ON order_returns.id = order_return_items.return_id
            WHERE order_returns.order_id = '" . (int) $order_id . "'");
    }

    db("DELETE order_return_items
        FROM order_return_items
        JOIN order_returns ON order_returns.id = order_return_items.return_id
        WHERE order_returns.order_id = '" . (int) $order_id . "'");

    db("DELETE FROM order_returns WHERE order_id = '" . (int) $order_id . "'");
}

/* ---------------------------------------------------------------------------
   The customer's side: My Account's order view
   --------------------------------------------------------------------------- */

/**
 * May customers ask for returns from their account? The switch of Site
 * Settings, E-Commerce (pg_customer_returns_on()), once the tables are there;
 * staff record returns either way.
 *
 * @return bool
 */
function pg_returns_customer_enabled()
{
    return pg_customer_returns_on() && pg_returns_ready();
}

/**
 * The Bootstrap badge classes of a status.
 *
 * @param string $status
 * @return string
 */
function pg_return_badge_class($status)
{
    $classes = array(
        'requested' => 'badge text-bg-warning',
        'approved'  => 'badge text-bg-info',
        'rejected'  => 'badge text-bg-danger',
        'shipped'   => 'badge text-bg-primary',
        'received'  => 'badge text-bg-primary',
        'refunded'  => 'badge text-bg-success',
        'closed'    => 'badge text-bg-secondary',
        'given_back' => 'badge text-bg-secondary',
    );

    return (is_string($status) && isset($classes[$status])) ? $classes[$status] : 'badge text-bg-secondary';
}

/**
 * The panel's badge classes of a status: the same tone as
 * pg_return_badge_class(), written for Bootstrap 6, which has no text-bg-*.
 * pg_return_badge_class() stays for site output (Bootstrap 5).
 *
 * @param string $status
 * @return string
 */
function pg_return_panel_badge_class($status)
{
    $tones = array(
        'requested' => 'warning',
        'approved'  => 'info',
        'rejected'  => 'danger',
        'shipped'   => 'primary',
        'received'  => 'primary',
        'refunded'  => 'success',
        'closed'    => 'secondary',
        'given_back' => 'secondary',
    );

    return 'badge theme-' . ((is_string($status) && isset($tones[$status])) ? $tones[$status] : 'secondary');
}

/**
 * Whether a return marked as refunded gave no money back: a refund of 0 was
 * recorded, none was made on the order screen, and the order was put on the
 * customer's account (the return invoice is its credit) or its payment had
 * not arrived when the return was closed. Pure.
 *
 * @param array $return order_returns row
 * @param array $order  orders row: erp_on_account, refunded_amount, total,
 *                      status, payment_method, transaction_id, paid_at
 * @return bool
 */
function pg_return_without_money($return, $order)
{
    if (((string) ($return['status'] ?? '') !== 'refunded')
        || ((string) ($return['refund_method'] ?? '') !== 'manual') || ((int) ($return['refund_amount'] ?? 0) !== 0)
        || ((int) ($order['refunded_amount'] ?? 0) !== 0)
    ) {
        return false;
    }

    return ((int) ($order['erp_on_account'] ?? 0) === 1) || pg_return_closed_before_payment($return, $order);
}

/**
 * Whether an order's payment had not arrived when its return was closed. One
 * paid or cancelled since does not change what the return gave back. Pure.
 *
 * @param array $return order_returns row: refunded_at
 * @param array $order  orders row, as pg_return_without_money()'s, with type
 *                      and erp_invoice_id
 * @return bool
 */
function pg_return_closed_before_payment($return, $order)
{
    if (!isset($order['paid_at'], $order['total'])) {
        return false;
    }

    if ((int) $order['paid_at'] > 0) {
        return ((int) ($return['refunded_at'] ?? 0) > 0) && ((int) $order['paid_at'] > (int) $return['refunded_at']);
    }

    // A counter sale names no payment method. One the ERP invoiced keeps
    // paid_at 0 until its invoice is settled; without an invoice nothing
    // tells, and the sale counts as paid (pg_return_counter_received()).
    if ((string) ($order['type'] ?? '') === 'local') {
        return ((int) $order['total'] > 0) && ((int) ($order['erp_invoice_id'] ?? 0) > 0);
    }

    return pg_return_refund_payment_waiting(array('status' => 'complete') + $order);
}

/**
 * One return as the customer reads it: labels instead of codes, dates as the
 * page shows them, the carrier by its name, and what the customer may still
 * do about it.
 *
 * @param array    $return      a row of pg_returns_of_order()
 * @param bool     $enabled     pg_returns_customer_enabled()
 * @param callable $format_date Y-m-d => the text the page shows
 * @return array
 */
function pg_return_present($return, $enabled, $format_date)
{
    $format = is_callable($format_date) ? $format_date : function ($date) { return $date; };
    $day = function ($stamp) { return ((int) $stamp > 0) ? date('Y-m-d', (int) $stamp) : ''; };
    // To the customer, who has the goods, a return whose goods went back is a
    // closed one; the order page's layouts know no other end either.
    $status = ((string) $return['status'] === 'given_back') ? 'closed' : (string) $return['status'];
    $reasons = pg_return_reasons();
    $carrier = pg_return_carrier_label((string) $return['carrier']);

    // The refund is due once the goods are on their way back, until it is paid.
    // One without the goods waits for nothing but the money.
    $waived = ($status === 'approved') && pg_return_without_goods($return);
    $refund = pg_return_refund_waits($return) ? '' : pg_return_refund_due($return);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $lines = array();

    foreach ((array) (isset($return['items']) ? $return['items'] : array()) as $item) {
        // Translated here: the page prints it in one text with its quantity.
        $shown = pg_return_later_shown($item);
        $lines[] = array('name' => pg_order_line_apart_name(pg_tr_data_text((string) $shown['name']), $item['apart'] ?? ''), 'quantity' => (int) $shown['quantity']);
    }

    $requested = $day($return['requested_at']);

    // The pieces of each line and what was kept of a set, for
    // pg_return_pieces_told().
    foreach (array_values((array) ($return['items'] ?? array())) as $at => $item) {
        $lines[$at] += array_intersect_key((!empty($item['kept']) || !empty($item['coming'])) ? pg_return_kept_translated($item) : $item,
            array('forms' => 0, 'texts' => 0, 'pieces' => 0, 'tickets' => 0, 'shared' => 0, 'exchange' => 0, 'event' => '', 'kept' => 0, 'kept_whole' => 0, 'coming' => 0, 'never_left' => 0));
    }

    return array(
        'id'              => (int) $return['id'],
        'status'          => $status,
        'status_label'    => pg_return_status_label($status),
        'requested'       => ($requested !== '') ? $format($requested) : '',
        'lines'           => $lines,
        'reason_label'    => isset($reasons[(string) $return['reason']]) ? $reasons[(string) $return['reason']] : '',
        'customer_note'   => (string) $return['customer_note'],
        'decision_note'   => (string) $return['decision_note'],
        // How to send the goods is told only while they are wanted.
        'without_goods'   => $waived,
        'carrier'         => $waived ? '' : $carrier,
        'carrier_code'    => $waived ? '' : (string) $return['carrier_code'],
        'tracking_number' => (string) $return['tracking_number'],
        'refund_deadline' => ($refund !== '') ? $format($refund) : '',
        'can_withdraw'    => $enabled && pg_return_can_move($status, 'closed', 'customer'),
        'can_mark_sent'   => $enabled && !$waived && pg_return_can_move($status, 'shipped', 'customer'),
        'label_url'       => '',
    );
}

/**
 * Where the owner of an order downloads the return label of a request
 * (order_return.php), with a raw &: h() it where it is printed.
 *
 * @param int $order_id
 * @param int $return_id
 * @return string
 */
function pg_return_label_url($order_id, $return_id)
{
    return PATH . SOFTWARE_DIRECTORY . '/order_return.php?action=label&order_id=' . (int) $order_id . '&return_id=' . (int) $return_id;
}

/**
 * What an order's owner sees about returns: the returns of the order, and
 * the deliveries goods can still be asked back from with their lines. The
 * caller has checked that the viewer owns the order.
 *
 * A delivery is offered while the customer may ask (pg_return_create() with
 * source 'customer' says the same): the setting is on, the order is complete,
 * the goods have left, the window is open and something is left to ask for.
 * The returns are listed whatever the setting, so a customer can still read
 * what became of a request; the moves on them need the setting.
 *
 * @param int      $order_id
 * @param callable $format_date Y-m-d => the text the page shows
 * @param string   $today       Y-m-d, or '' for today
 * @return array enabled, deliveries (ship_to_id, label, deadline, shipping
 *               (who pays for sending the goods back, a sentence), lines of
 *               id, name, quantity, returnable, sent, held, refunded and its
 *               pieces), returns
 *               (pg_return_present()), can_request, has_returns; a line's
 *               gift_card says it is never returnable, its exchanges what it
 *               can be exchanged for (pg_return_exchange_lines())
 */
function pg_return_customer_view($order_id, $format_date = null, $today = '')
{
    $view = array('enabled' => false, 'deliveries' => array(), 'returns' => array(), 'can_request' => false, 'has_returns' => false);
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_returns_ready()) {
        return $view;
    }

    $format = is_callable($format_date) ? $format_date : function ($date) { return $date; };
    $enabled = pg_returns_customer_enabled();
    $view['enabled'] = $enabled;

    $send_address = null;

    // A request with an active carrier return label offers its download,
    // whatever the setting: staff made the label for the customer to print.
    $labelled = pg_shipment_label_labelled_returns($order_id);
    $order = (array) db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'");
    $order_open = pg_return_refund_order_open((string) ($order['status'] ?? ''));
    $payment = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

    foreach (pg_return_rows_parts(pg_return_rows_exchanged(pg_returns_of_order($order_id))) as $return) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
        $return['items'] = pg_return_tickets_lines(pg_return_pieces_lines($return['items']), 0, false);

        if (((string) $return['status'] === 'refunded') && ((int) ($return['exchange_order_id'] ?? 0) > 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
            $return = pg_return_exchange_reopened($return);
        }

        // "Money refunded" would be told to someone who never paid.
        if (pg_return_without_money($return, $order)) {
            $return['status'] = 'closed';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
        $return = pg_return_refund_unconfirmed($return, pg_refund_attempt_return_came_back($return));
        $shown = pg_return_present($return, $enabled, $format);

        // Nothing to send: the buyer never had the goods.
        $came_back = in_array($shown['status'], array('requested', 'approved'), true) && pg_return_came_back($return);

        if ($came_back) {
            $shown['came_back'] = true;
            $shown['can_mark_sent'] = false;
        }

        // Read once, and only for a return without a code.
        if (!$came_back && ($shown['status'] === 'approved') && !$shown['without_goods'] && pg_return_needs_address($shown['carrier_code'])) {
            $send_address = ($send_address === null) ? pg_return_send_address() : $send_address;
            $shown['send_to'] = $send_address;
        }

        // Who pays for sending the goods back, until they are on their way.
        if (!$came_back && in_array($shown['status'], array('requested', 'approved'), true) && !$shown['without_goods']) {
            $state = pg_return_delivery_state($order_id, $return['ship_to_id']);
            $shipping = pg_return_shipping_of($return, $state ? $state['window'] : null);
            $shown['shipping'] = pg_return_shipping_text($shipping['payer'], $shipping['carrier']);
        }

        if ((int) ($return['exchange_order_id'] ?? 0) > 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
            $shown = pg_return_exchange_shown($shown, $return, $order);
        }

        // A cancelled order's money went back with the cancellation: no
        // refund of the return falls due.
        if (!$order_open) {
            $shown['refund_deadline'] = '';
        }

        // Nor does one while no payment is recorded: nothing is said in its
        // place, since only the shop can tell whether the money came.
        if ($shown['refund_deadline'] !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');
            $payment = $payment ?? (pg_return_order_payments(array($order_id))[$order_id]['payment'] ?? '');

            if (pg_return_payment_unrecorded($return, $payment)) {
                $shown['refund_deadline'] = '';
            }
        }

        if (!$shown['without_goods'] && pg_shipment_label_customer_offered($shown['status'], in_array($shown['id'], $labelled, true))) {
            $shown['label_url'] = pg_return_label_url($order_id, $shown['id']);
        }

        $view['returns'][] = $shown;
    }

    $view['has_returns'] = !empty($view['returns']);

    if (!$enabled || !$order_open) {
        return $view;
    }

    if (pg_return_date($today) === '') {
        $today = date('Y-m-d');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');

    $by_delivery = array();

    foreach (pg_return_order_lines($order_id) as $line) {
        // A counter sale's goods are taken back at the counter, by staff.
        if ($line['ship_to_id'] > 0) {
            $by_delivery[$line['ship_to_id']][] = $line;
        }
    }

    foreach ($by_delivery as $ship_to_id => $lines) {
        $state = pg_return_delivery_state($order_id, $ship_to_id, $today);

        if (!$state || !$state['goods_left'] || ($state['window'] === null) || !$state['window']['open']) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

        $left = pg_return_later_left($lines);
        $shown = array();
        $lines = pg_return_exchange_lines($lines, $order_id);

        foreach ($lines as $line) {
            $shown[] = array('id' => $line['id'], 'name' => pg_order_line_apart_name(pg_tr_data_text((string) $line['name']), $line['apart'] ?? ''), 'quantity' => $line['quantity'], 'returnable' => $line['returnable'], 'gift_card' => !empty($line['gift_card']), 'exempt' => (string) ($line['exempt'] ?? ''));
        }

        foreach ($lines as $at => $line) {
            $shown[$at] += array_intersect_key($line, array('forms' => 0, 'texts' => 0, 'pieces_held' => 0, 'sent' => 0, 'held' => 0, 'refunded' => 0, 'kept_parts' => 0));
        }

        if ($left > 0) {
            foreach ($lines as $at => $line) {
                $shown[$at] += array_intersect_key($line, array('exchanges' => 0));
            }

            $view['deliveries'][] = array(
                'ship_to_id' => (int) $ship_to_id,
                'label'      => $state['ship_to']['name'],
                'deadline'   => $format($state['window']['deadline']),
                'shipping'   => pg_return_shipping_form_text($state['window'], $today),
                'lines'      => $shown,
            );
        }
    }

    $view['can_request'] = !empty($view['deliveries']);

    return $view;
}

/**
 * What a refused return request sent, as order_return.php keeps it in the
 * liveform 'order_receipt' (field return_request), so both order views draw
 * the form again with it and the customer only fixes what the answer names.
 *
 * @param mixed $stored   the kept value
 * @param int   $order_id the order the page shows; another order's values
 *                        are ignored
 * @return array ship_to_id, qty (order item id => what was typed, at most 20
 *               characters; '0' for an empty box), reason (a code of pg_return_reasons() or ''), note
 *               (at most PG_RETURN_NOTE_MAX characters), pieces (order item id
 *               => the pieces ticked), parts (pg_return_later_posted()),
 *               exchange (order item id => the wished
 *               product, pg_return_exchange_list()); array() when nothing was kept for this
 *               order
 */
function pg_return_form_sent($stored, $order_id)
{
    if (!is_array($stored) || !isset($stored['order_id']) || !is_scalar($stored['order_id'])
        || (int)$stored['order_id'] <= 0 || (int)$stored['order_id'] !== (int)$order_id) return array();
    $qty = array();
    foreach ((isset($stored['qty']) && is_array($stored['qty'])) ? $stored['qty'] : array() as $item => $n) {
        if ((int)$item <= 0 || (string)(int)$item !== (string)$item) continue;
        $n = is_scalar($n) ? trim((string)$n) : '';
        $qty[(int)$item] = ($n !== '') ? mb_substr($n, 0, 20, 'UTF-8') : '0';
    }
    $reason = (isset($stored['reason']) && is_string($stored['reason'])) ? $stored['reason'] : '';
    $note = (isset($stored['note']) && is_string($stored['note'])) ? $stored['note'] : '';
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    return array(
        'ship_to_id' => (isset($stored['ship_to_id']) && is_scalar($stored['ship_to_id'])) ? (int)$stored['ship_to_id'] : 0,
        'qty'        => $qty,
        'reason'     => array_key_exists($reason, pg_return_reasons()) ? $reason : '',
        'note'       => mb_substr($note, 0, PG_RETURN_NOTE_MAX, 'UTF-8'),
        'pieces'     => array_map('pg_return_pieces_list', is_array($stored['pieces'] ?? null) ? $stored['pieces'] : array()),
        'parts'      => pg_return_later_posted($stored['parts'] ?? array()),
        'exchange'   => pg_return_exchange_list($stored['exchange'] ?? array(), $stored['exchange_to'] ?? array()),
    );
}

/**
 * The form a customer asks for a return with: one per delivery that still
 * has something to give back, its lines with a box for the quantity, the
 * reason and a note. Posts to order_return.php.
 *
 * @param array $deliveries pg_return_customer_view()'s deliveries
 * @param array $form       action (the endpoint), send_to (back to this
 *                          page), token (the CSRF field), order_id, sent
 *                          (optional, pg_return_form_sent(): the delivery a
 *                          refused request named gets its values back),
 *                          classic (optional: a site's own theme need not
 *                          know is-invalid, so a marked box takes the red
 *                          border liveform draws on the classic pages)
 * @return string HTML, or '' when there is nothing to ask for
 */
function pg_return_form_html($deliveries, $form)
{
    if (!is_array($deliveries) || empty($deliveries)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exempt.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    $several = (count($deliveries) > 1);
    $sent = (isset($form['sent']) && is_array($form['sent'])) ? $form['sent'] : array();
    $sent_id = isset($sent['ship_to_id']) ? (int) $sent['ship_to_id'] : 0;
    $html = '';
    $rule = true;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');

    foreach ($deliveries as $delivery) {
        $ship_to_id = (int) $delivery['ship_to_id'];
        $mine = ($sent_id > 0) && ($sent_id === $ship_to_id);
        $chosen = $mine ? (string) $sent['reason'] : '';
        $options = '<option value="">' . h(lang('Choose a reason')) . '</option>';

        $reasons = pg_return_exempt_reasons((array) $delivery['lines']);

        foreach ($reasons as $code => $label) {
            $options .= '<option value="' . h($code) . '"' . ((($chosen !== '') && ((string) $code === $chosen)) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $rows = '';
        $any = pg_return_later_left((array) $delivery['lines']) > 0;

        foreach ((array) $delivery['lines'] as $line) {
            $id = (int) $line['id'];
            $left = max(0, (int) $line['returnable']);

            $wish = pg_return_exchange_form_html($line, $mine ? ($sent['exchange'][$id] ?? 0) : 0, false, $rule);
            $rule = $rule && ($wish === '');

            if ($left > 0) {
                $box = pg_return_quantity_box(($mine && isset($sent['qty'][$id])) ? (string) $sent['qty'][$id] : null, $left);
                $cell = '<input type="text" inputmode="numeric" autocomplete="off" class="form-control form-control-sm text-end' . ($box['invalid'] ? ' is-invalid' : '') . '" id="pg-ov-return-qty-' . $id . '"'
                    . ' name="qty[' . $id . ']" value="' . h($box['value']) . '"' . ($box['invalid'] ? ' aria-invalid="true"' . (!empty($form['classic']) ? ' style="border: red 1px solid"' : '') : '')
                    . ' aria-label="' . h(lang(array('string' => 'How many to return: {var:1}', 'vars' => array((string) pg_tr_data_text((string) $line['name']))))) . '">';
            } else {
                $cell = '<div class="small text-muted" style="white-space:normal">' . h(pg_return_none_text($line)) . '</div>';
            }

            $rows .= '<tr><td>' . h((string) $line['name']) . pg_return_sent_html($line, 'small text-muted') . pg_return_exempt_html($line, 'small text-muted') . pg_return_pieces_form_html($line, $mine ? ($sent['pieces'][$id] ?? array()) : array()) . pg_return_later_form_html($line, $mine ? ($sent['parts'][$id] ?? array()) : array()) . '</td>'
                . '<td class="text-end">' . (int) $line['quantity'] . '</td>'
                . '<td class="text-end">' . $cell . $wish . '</td></tr>';
        }

        if (!$any) {
            continue;
        }

        $label = isset($delivery['label']) ? (string) $delivery['label'] : '';
        $deadline = isset($delivery['deadline']) ? (string) $delivery['deadline'] : '';

        $html .= '<form method="post" action="' . h((string) $form['action']) . '" class="pg-ov-return-form mb-4">'
            . (string) $form['token']
            . '<input type="hidden" name="action" value="request">'
            . '<input type="hidden" name="order_id" value="' . (int) $form['order_id'] . '">'
            . '<input type="hidden" name="ship_to_id" value="' . $ship_to_id . '">'
            . '<input type="hidden" name="send_to" value="' . h((string) $form['send_to']) . '">'
            . (($several && ($label !== '')) ? '<h6 class="fw-semibold mb-2">' . h(lang(array('string' => 'Sent to {var:1}', 'vars' => array($label)))) . '</h6>' : '')
            . (($deadline !== '') ? '<p class="small text-muted mb-2">' . h(lang(array('string' => 'You can ask to return these items until {var:1}.', 'vars' => array($deadline)))) . '</p>' : '')
            . (((string) ($delivery['shipping'] ?? '') !== '') ? '<p class="small text-muted mb-2">' . h((string) $delivery['shipping']) . '</p>' : '')
            . '<div class="table-responsive"><table class="table table-sm align-middle mb-3">'
            . '<thead><tr><th scope="col">' . h(lang('Product')) . '</th>'
            . '<th scope="col" class="text-end">' . h(lang('Ordered')) . '</th>'
            . '<th scope="col" class="text-end">' . h(lang('To return')) . '</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table></div>'
            . '<div class="mb-3"><label for="pg-ov-return-reason-' . $ship_to_id . '" class="form-label small fw-semibold">' . h(lang('Reason for the return')) . '</label>'
            . '<select class="form-select" id="pg-ov-return-reason-' . $ship_to_id . '" name="reason" required>' . $options . '</select></div>'
            . '<div class="mb-3"><label for="pg-ov-return-note-' . $ship_to_id . '" class="form-label small fw-semibold">' . h(lang('Note (optional)')) . '</label>'
            . '<textarea class="form-control" id="pg-ov-return-note-' . $ship_to_id . '" name="note" rows="2" maxlength="' . PG_RETURN_NOTE_MAX . '"'
            . (isset($reasons['other']) ? ' aria-describedby="pg-ov-return-note-help-' . $ship_to_id . '"' : '') . '>' . ($mine ? h((string) $sent['note']) : '') . '</textarea>'
            . (isset($reasons['other']) ? '<div id="pg-ov-return-note-help-' . $ship_to_id . '" class="form-text">' . h(lang('Needed when the reason is "Another reason".')) . '</div>' : '') . '</div>'
            . '<button type="submit" class="btn btn-outline-primary"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>' . h(lang('Request a return')) . '</button>'
            . '</form>';
    }

    return $html;
}

/**
 * The hidden fields every customer action on a return carries.
 *
 * @param array  $form   as pg_return_form_html() takes it
 * @param string $action withdraw or shipped
 * @param int    $return_id
 * @return string
 */
function pg_return_action_fields($form, $action, $return_id)
{
    return (string) $form['token']
        . '<input type="hidden" name="action" value="' . h($action) . '">'
        . '<input type="hidden" name="order_id" value="' . (int) $form['order_id'] . '">'
        . '<input type="hidden" name="return_id" value="' . (int) $return_id . '">'
        . '<input type="hidden" name="send_to" value="' . h((string) $form['send_to']) . '">';
}

/**
 * Whether an address line is the sample an installation wrote into the
 * organization's settings and nobody has replaced: no real address. Pure.
 *
 * @param string $line organization_address_1
 * @return bool
 */
function pg_return_sample_address_line($line)
{
    return in_array(strtolower(trim((string) $line)), array('1234 any street', '1234 bir mahalle ve sokak'), true);
}

/**
 * The address a customer is told to send a return to, on one line, when the
 * approval names no return code: the default stock location's when it has one
 * (goods come back there, and the customers who pick up read it already),
 * else the organization's. An organization without a street line has no
 * address: a city or a country alone is nowhere to send a parcel, and the
 * sample line of an installation (pg_return_sample_address_line()) is none.
 * Pure.
 *
 * @param array $locations    pg_stock_locations()
 * @param array $organization pg_mail_organization()
 * @return string '' when neither has an address
 */
function pg_return_send_address_of(array $locations, array $organization)
{
    $default_id = pg_stock_pick_default($locations);

    foreach ($locations as $location) {
        if (((int) $location['id'] === $default_id) && (trim((string) $location['address']) !== '')) {
            return pg_stock_pickup_place($location);
        }
    }

    $part = function ($name) use ($organization) {
        return trim((string) ($organization[$name] ?? ''));
    };

    $street = pg_return_sample_address_line($part('address_1')) ? '' : $part('address_1');

    if (($street === '') && ($part('address_2') === '')) {
        return '';
    }

    return pg_stock_pickup_place(array(
        'name'    => $part('name'),
        'address' => implode("\n", pg_address_lines(array('name' => '', 'company' => '', 'address_1' => $street) + $organization, 'plain')),
    ));
}

/**
 * pg_return_send_address_of() with this site's locations and organization.
 *
 * @return string
 */
function pg_return_send_address()
{
    return pg_return_send_address_of((array) pg_stock_locations(), pg_mail_organization());
}

/**
 * Whether an approval leaves open where the goods go, so that the customer is
 * told the address: it gives no return code. A code sends the parcel to the
 * shop by itself; a carrier's name alone does not say where to. The one place
 * of this rule; the approval form's script in view_return.php follows it
 * while the box is edited. Pure.
 *
 * @param string $code
 * @return bool
 */
function pg_return_needs_address($code)
{
    return trim((string) $code) === '';
}

/**
 * The words that name the address after the sentence on how the goods go
 * back, with the space before them and a full stop after it (none added to
 * one the address ends with), as plain text: a sentence may follow. Pure.
 *
 * @param string $code
 * @param string $send_address pg_return_send_address()
 * @return string '' when the address is not needed or there is none
 */
function pg_return_address_text($code, $send_address)
{
    if (((string) $send_address === '') || !pg_return_needs_address($code)) {
        return '';
    }

    return ' ' . rtrim(lang(array('string' => 'Send it to: {var:1}', 'vars' => array(trim((string) $send_address)))), '.') . '.';
}

/**
 * Whether the goods of a return are with the carrier or the shop already,
 * because no parcel of their delivery was collected.
 *
 * @param array $return order_returns row
 * @return bool
 */
function pg_return_came_back($return)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_returned.php');

    return pg_shipment_address_returned((int) ($return['ship_to_id'] ?? 0));
}

/**
 * What the customer of such a return (pg_return_came_back()) reads instead of
 * how to send the goods.
 *
 * @return string
 */
function pg_return_came_back_text()
{
    return lang('The carrier is bringing the parcel back to us, so there is nothing for you to send.');
}

/**
 * Whether an approval would tell the customer nothing about how the goods go
 * back: no carrier, no return code, no note and no address to name. Pure.
 *
 * @param array  $options      note, carrier, carrier_code
 * @param string $send_address pg_return_send_address()
 * @return bool
 */
function pg_return_approval_needs_note($options, $send_address)
{
    return (trim((string) $send_address) === '')
        && (trim((string) ($options['note'] ?? '')) === '')
        && (trim((string) ($options['carrier'] ?? '')) === '')
        && (trim((string) ($options['carrier_code'] ?? '')) === '');
}

/**
 * What staff read when an approval needs a note
 * (pg_return_approval_needs_note()): on the form and in the refusal.
 *
 * @return string
 */
function pg_return_approval_note_text()
{
    return lang('This site has no address to give the customer. Write in the note where to send the goods, or name a carrier or a return code.');
}

/**
 * How an approved return's goods go back: the sentence the customer reads
 * and the return code given after it ('' for none). Without a code the
 * sentence names the address to send them to (send_to), when there is one.
 * Who pays for it (shipping) stands before the words a code follows.
 *
 * @param array $return pg_return_present() row, with send_to, shipping,
 *                      came_back (pg_return_came_back(): nothing to send)
 * @return array text, code
 */
function pg_return_how($return)
{
    if (!empty($return['without_goods'])) {
        return array('text' => pg_return_nothing_to_send_text(), 'code' => '');
    }

    if (!empty($return['came_back'])) {
        return array('text' => pg_return_came_back_text(), 'code' => '');
    }

    $carrier = (string) $return['carrier'];
    $code = (string) $return['carrier_code'];

    if (($carrier !== '') && ($code !== '')) {
        $text = lang(array('string' => 'Send the parcel with {var:1} and give them this return code:', 'vars' => array($carrier)));
    } elseif ($carrier !== '') {
        $text = lang(array('string' => 'Send the parcel with {var:1}.', 'vars' => array($carrier)));
    } elseif ($code !== '') {
        $text = lang('Give the carrier this return code:');
    } else {
        $text = lang('Your return was approved. You can send the goods back now.');
    }

    $text .= pg_return_address_text($code, $return['send_to'] ?? '');
    $shipping = (string) ($return['shipping'] ?? '');

    if ($shipping !== '') {
        $text = ($code !== '') ? $shipping . ' ' . $text : $text . ' ' . $shipping;
    }

    return array('text' => $text, 'code' => $code);
}

/**
 * The customer's own moves on one return: say the parcel is on its way,
 * withdraw the request. '' when neither is open.
 *
 * @param array $return pg_return_present() row
 * @param array $form   action, send_to, token, order_id
 * @return string HTML
 */
function pg_return_actions_html($return, $form)
{
    $id = (int) $return['id'];
    $html = '';

    if (!empty($return['can_mark_sent'])) {
        $html .= '<form method="post" action="' . h((string) $form['action']) . '" class="mt-2">'
            . pg_return_action_fields($form, 'shipped', $id)
            . '<label for="pg-ov-return-tracking-' . $id . '" class="form-label small fw-semibold">' . h(lang('Tracking number of the parcel (optional)')) . '</label>'
            . '<div class="input-group input-group-sm">'
            . '<input type="text" class="form-control" id="pg-ov-return-tracking-' . $id . '" name="tracking_number" maxlength="100" autocomplete="off">'
            . '<button type="submit" class="btn btn-primary">' . h(lang('I have sent it')) . '</button>'
            . '</div></form>';
    }

    if (!empty($return['can_withdraw'])) {
        $html .= '<form method="post" action="' . h((string) $form['action']) . '" class="mt-2">'
            . pg_return_action_fields($form, 'withdraw', $id)
            . '<button type="submit" class="btn btn-sm btn-outline-secondary">' . h(lang('Withdraw the request')) . '</button>'
            . '</form>';
    }

    return $html;
}

/**
 * The returns of an order as the customer follows them: where each stands,
 * its lines, what the shop wrote, how to send the goods once it is approved,
 * when the refund is due, the customer's own moves (withdraw a request,
 * say the parcel is on its way) and the download of a carrier return label.
 *
 * @param array $returns pg_return_present() rows
 * @param array $form    as pg_return_form_html() takes it
 * @return string HTML, or '' when the order has no returns
 */
function pg_returns_list_html($returns, $form)
{
    if (!is_array($returns) || empty($returns)) {
        return '';
    }

    $detail = function ($label, $value_html) {
        return '<div class="small mb-1"><span class="text-muted">' . h($label) . ':</span> ' . $value_html . '</div>';
    };

    $html = '<div class="pg-ov-returns">';

    foreach ($returns as $return) {
        $id = (int) $return['id'];
        $lines = '';

        foreach ((array) $return['lines'] as $line) {
            $lines .= pg_return_line_html($line);
        }

        $html .= '<div class="pg-ov-return border rounded p-3 mb-3">'
            . '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">'
            . '<div><div class="fw-semibold">' . h(lang(array('string' => 'Return request #{var:1}', 'vars' => array($id)))) . '</div>'
            . (((string) $return['requested'] !== '') ? '<div class="small text-muted">' . h(lang(array('string' => 'Asked on {var:1}', 'vars' => array((string) $return['requested'])))) . '</div>' : '')
            . '</div>'
            . '<span class="' . h(pg_return_badge_class((string) $return['status'])) . '">' . h((string) $return['status_label']) . '</span>'
            . '</div>'
            . (($lines !== '') ? '<ul class="small mb-2 ps-3">' . $lines . '</ul>' : '');

        if ((string) $return['reason_label'] !== '') {
            $html .= $detail(lang('Reason'), h((string) $return['reason_label']));
        }

        if ((string) $return['customer_note'] !== '') {
            $html .= $detail(lang('Your note'), nl2br(h((string) $return['customer_note'])));
        }

        if ((string) $return['decision_note'] !== '') {
            $html .= $detail(lang('Note from the shop'), nl2br(h((string) $return['decision_note'])));
        }

        // How the goods go back, once the shop has said yes.
        if ((string) $return['status'] === 'approved') {
            $how = pg_return_how($return);
            $html .= '<div class="alert alert-info small py-2 my-2" role="status">' . h($how['text'])
                . (($how['code'] !== '') ? ' <strong>' . h($how['code']) . '</strong>' : '') . '</div>';
        }

        if (((string) $return['status'] === 'requested') && ((string) ($return['shipping'] ?? '') !== '')) {
            $html .= '<div class="small text-muted mb-1">' . h((string) $return['shipping']) . '</div>';
        }

        if ((string) $return['tracking_number'] !== '') {
            $html .= $detail(lang('Tracking number'), h((string) $return['tracking_number']));
        }

        if ((string) ($return['exchange_html'] ?? '') !== '') {
            $html .= '<div class="small mb-1">' . $return['exchange_html'] . '</div>';
        }

        if ((string) $return['refund_deadline'] !== '') {
            $html .= $detail(lang('Refund due by'), h((string) $return['refund_deadline']));
        }

        $html .= pg_return_actions_html($return, $form);

        if (!empty($return['label_url'])) {
            $html .= '<div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="' . h((string) $return['label_url']) . '">'
                . h(lang('Download return label')) . '</a></div>';
        }

        $html .= '</div>';
    }

    return $html . '</div>';
}

/**
 * A date as the classic order view prints it: the site's long date, as plain
 * text. get_absolute_time() wraps its answer in a <time> element unless it is
 * asked for plain text, and the builders escape the dates they are given, so
 * the element would show as text.
 *
 * @param string $ymd Y-m-d
 * @return string '' when the value is not a date
 */
function pg_return_classic_date($ymd)
{
    $date = pg_return_date($ymd);

    if ($date === '') {
        return '';
    }

    return get_absolute_time(array('timestamp' => strtotime($date), 'type' => 'date', 'size' => 'long', 'format' => 'plain_text'));
}

/**
 * The returns block of the classic order view (a page of type "view order",
 * get_view_order_screen_content.php): a heading and a data area, the way that
 * page draws its billing and payment sections, around the list and the form
 * the order view widget uses. No card and no .container: a classic theme may
 * ship Bootstrap 3, which has no card, and its .container has a fixed width.
 * Bootstrap 3 has no border and spacing utilities either, so the one rule the
 * list needs to keep its requests apart comes with the block.
 *
 * @param string $list_html pg_returns_list_html()
 * @param string $form_html pg_return_form_html()
 * @return string HTML, or '' when both are empty
 */
function pg_return_classic_block_html($list_html, $form_html)
{
    if (((string) $list_html === '') && ((string) $form_html === '')) {
        return '';
    }

    return '<div class="returns heading" style="margin-top: 15px">' . h(lang('Returns')) . '</div>'
        . '<div class="returns data pg-ov-returns-classic" style="margin-bottom: 15px">'
        . '<style>.pg-ov-returns-classic .pg-ov-return { border: 1px solid rgba(128, 128, 128, .35); border-radius: 4px; padding: 15px; margin-bottom: 15px; }</style>'
        . $list_html . $form_html . '</div>';
}

/**
 * Whether the classic order view shows returns at all: only to the signed-in
 * account that owns the order, the rule order_return.php applies (USER_ID,
 * not the user name the page looks its viewer up by), and never in a page
 * drawn as an e-mail.
 *
 * @param int|string $viewer_id     USER_ID ('' when signed out)
 * @param int|string $order_user_id orders.user_id (0 for a guest order)
 * @param bool       $in_email      pg_sw_render_context()'s 'email'
 * @return bool
 */
function pg_return_classic_visible($viewer_id, $order_user_id, $in_email)
{
    $viewer_id = (int) $viewer_id;

    return ($viewer_id > 0) && ((int) $order_user_id === $viewer_id) && !$in_email;
}

/**
 * The classic order view's block from pg_return_customer_view()'s answer.
 * The returns are listed whatever the setting, so a return staff or an app
 * recorded is visible too; the form and the customer's moves (withdraw, "I
 * have sent it") only while the setting is on.
 *
 * @param array $view pg_return_customer_view()
 * @param array $form as pg_return_form_html() takes it
 * @return string HTML, or ''
 */
function pg_return_classic_view_html($view, $form)
{
    if (!is_array($view)) {
        return '';
    }

    $enabled = !empty($view['enabled']);
    $returns = array();

    foreach ((array) (isset($view['returns']) ? $view['returns'] : array()) as $return) {
        if (!$enabled) {
            $return['can_withdraw'] = false;
            $return['can_mark_sent'] = false;
        }

        $returns[] = $return;
    }

    $deliveries = ($enabled && !empty($view['can_request']) && isset($view['deliveries'])) ? $view['deliveries'] : array();

    return pg_return_classic_block_html(pg_returns_list_html($returns, $form), pg_return_form_html($deliveries, array('classic' => true) + $form));
}

/**
 * The returns block of the classic order view, read from the database. The
 * caller has checked pg_return_classic_visible().
 *
 * @param int    $order_id
 * @param string $send_to the page's own path, where order_return.php sends
 *                        the customer back with its answer
 * @param array  $sent    pg_return_form_sent(): what a refused request sent
 * @return string HTML, or ''
 */
function pg_return_classic_block($order_id, $send_to, $sent = array())
{
    if (!pg_shop_part_open('orders')) {
        return '';
    }

    $view = pg_return_customer_view($order_id, 'pg_return_classic_date');

    if (!$view['has_returns'] && !$view['can_request']) {
        return '';
    }

    // The builders escape the action and send_to, so both go in raw.
    return pg_return_classic_view_html($view, array(
        'action'   => PATH . SOFTWARE_DIRECTORY . '/order_return.php',
        'send_to'  => (string) $send_to,
        'token'    => get_token_field(),
        'order_id' => (int) $order_id,
        'sent'     => $sent,
    ));
}

/**
 * The body of the mail that tells a customer their request arrived.
 *
 * @param array $data customer, order_number, lines (name, quantity),
 *                    reason_label, customer_note, from_name
 * @return string HTML
 */
function pg_return_request_mail_body($data)
{
    $customer = isset($data['customer']) ? (string) $data['customer'] : '';
    $reason = isset($data['reason_label']) ? (string) $data['reason_label'] : '';
    $note = isset($data['customer_note']) ? (string) $data['customer_note'] : '';
    $items = '';

    foreach ((array) (isset($data['lines']) ? $data['lines'] : array()) as $line) {
        $items .= pg_return_line_html($line);
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Return request received')) . '</h2>'
        . '<p style="margin:0 0 12px;">' . h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',</p>'
        . '<p style="margin:0 0 12px;">' . h(lang(array(
            'string' => 'We received your request to return items from order #{var:1}. We will check it and let you know what happens next.',
            'vars'   => array(isset($data['order_number']) ? (string) $data['order_number'] : '')))) . '</p>'
        . (($items !== '') ? '<ul style="margin:0 0 12px;padding-left:20px;">' . $items . '</ul>' : '')
        . (($reason !== '') ? '<p style="margin:0 0 12px;"><strong>' . h(lang('Reason')) . ':</strong> ' . h($reason) . '</p>' : '')
        . (($note !== '') ? '<p style="margin:0 0 12px;"><strong>' . h(lang('Your note')) . ':</strong> ' . nl2br(h($note)) . '</p>' : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h(isset($data['from_name']) ? (string) $data['from_name'] : '') . '</p>'
        . '</div></body></html>';
}

/**
 * Tells the customer their request arrived, at pg_order_mail_address().
 * Handed to the mail queue when the general job runs, so the customer does
 * not wait on the mail server; skipped when there is no address or the
 * site has no sender.
 *
 * @param int $return_id
 * @return bool sent or queued
 */
function pg_return_send_request_mail($return_id)
{
    $context = pg_return_mail_context($return_id);

    if ($context === null) {
        return false;
    }

    $return = $context['return'];

    $build = function () use ($context, $return) {
        $reasons = pg_return_reasons();

        return array(
            'subject' => lang(array('string' => 'We received your return request for order #{var:1}', 'vars' => array($context['order_number']))),
            'body'    => pg_return_request_mail_body(array(
                'customer'      => $context['customer'],
                'order_number'  => $context['order_number'],
                'lines'         => pg_return_mail_lines($context['lines']),
                'reason_label'  => isset($reasons[(string) $return['reason']]) ? $reasons[(string) $return['reason']] : '',
                'customer_note' => (string) $return['customer_note'],
                'from_name'     => $context['from_name'],
            )),
        );
    };

    // The customer's own request on the site speaks the page they asked from;
    // one that staff or an application recorded, the language of the order.
    $mail = ((string) $return['source'] === 'customer')
        ? pg_site_lang($build, true)
        : pg_order_mail_lang($context['language'], $build);

    return (bool) email(array(
        'to'                 => $context['to'],
        'to_name'            => $context['customer'],
        'from_name'          => $context['from_name'],
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}

/**
 * What every mail about a return needs: the return, the address the order's
 * e-mails go to (pg_order_mail_address()) and the billing name, the order
 * number, the lines, and the sender's name.
 *
 * @param int $return_id
 * @return array|null return, to, customer, order_number, user_id (the
 *                    order's account, 0 for a guest), currency (the
 *                    order's charged_currency, for pg_return_money_text()),
 *                    language (the order's legal_acceptance, for
 *                    pg_order_mail_lang()), lines (name as the shop wrote
 *                    it, quantity, its pieces and what the buyer kept of a
 *                    set), from_name; null when the return is gone, there is
 *                    no address or the site has no sender
 */
function pg_return_mail_context($return_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $return = pg_return_load($return_id);

    if (!$return) {
        return null;
    }

    $order = db_item(
        "SELECT id, order_number, user_id, billing_first_name, billing_last_name, billing_country"
        . (pg_order_charged_ready() ? ', charged_currency' : '')
        . (pg_schema_has('orders', 'legal_acceptance') ? ', legal_acceptance' : '') . ", status, order_date
        FROM orders
        WHERE id = '" . (int) $return['order_id'] . "'");
    // The refund is in the old base while a move of it has not reached the order.
    $order = pg_order_in_move($order);

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $to = is_array($order) ? pg_order_mail_address((int) $order['id']) : '';

    if (($to === '') || !defined('EMAIL_ADDRESS') || (EMAIL_ADDRESS === '')) {
        return null;
    }

    $lines = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
    $told = pg_return_rows_parts(array($return))[0]['items'];

    foreach (pg_return_tickets_lines(pg_return_pieces_lines($told), 0, false) as $item) {
        $lines[] = array_intersect_key($item, array('order_item_id' => 0, 'event' => '', 'name' => '', 'apart' => '', 'quantity' => 0, 'forms' => 0, 'texts' => 0, 'pieces' => 0, 'tickets' => 0, 'shared' => 0, 'exchange' => 0, 'exchange_product_id' => 0, 'kept' => 0, 'kept_whole' => 0, 'coming' => 0, 'never_left' => 0));
    }

    return array(
        'return'       => $return,
        'to'           => $to,
        'customer'     => pg_person_name($order['billing_first_name'], $order['billing_last_name'], $order['billing_country'] ?? ''),
        'order_number' => ((string) $order['order_number'] !== '') ? (string) $order['order_number'] : (string) (int) $order['id'],
        'user_id'      => (int) $order['user_id'],
        'currency'     => array('charged_currency' => isset($order['charged_currency']) ? (string) $order['charged_currency'] : ''),
        'language'     => array('legal_acceptance' => isset($order['legal_acceptance']) ? $order['legal_acceptance'] : null),
        'lines'        => $lines,
        'from_name'    => (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== ''))
            ? ORGANIZATION_NAME
            : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : 'Pinegrap'),
    );
}

/**
 * The lines of a return's mail with each product, each part of a set the
 * buyer kept and the variant wished for instead named in the language held at
 * the moment (pg_order_mail_lang()), or as the shop wrote it when the name has
 * no translation. The event date
 * each reserved is written in it too.
 *
 * @param array $lines pg_return_mail_context()'s lines
 * @return array the same lines
 */
function pg_return_mail_lines(array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $lines = pg_return_event_lines($lines);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_apart.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    $wished = pg_return_exchange_names(array_column($lines, 'exchange_product_id'));

    foreach ($lines as $key => $line) {
        $line = pg_return_later_shown($line);
        $line = !empty($line['exchange_product_id']) ? array('exchange' => $wished[(int) $line['exchange_product_id']]) + $line : $line;
        $lines[$key] = (!empty($line['kept']) || !empty($line['coming'])) ? pg_return_kept_translated($line) : $line;
        $lines[$key]['name'] = pg_order_line_apart_name(pg_tr_data_text((string) $line['name']), $line['apart'] ?? '');
    }

    return $lines;
}

/**
 * Tells the shop's staff on the panel bell (and on their subscribed devices)
 * that a customer asked for a return or sent the goods back, or that a
 * refund falls due. The row carries the order number as its title, what
 * happened as order_total and the return as form_id; the sentence around them
 * is built by pg_notification_display().
 *
 * @param int    $return_id
 * @param string $event requested, shipped, refund_due, refund_overdue or
 *                      refund_unrecorded (either date, no payment recorded)
 * @return int|false the notification id
 */
function pg_return_notify_staff($return_id, $event)
{
    $row = db_item(
        "SELECT order_returns.id, order_returns.order_id, orders.order_number
        FROM order_returns
        JOIN orders ON orders.id = order_returns.order_id
        WHERE order_returns.id = '" . (int) $return_id . "'");

    if (!$row || !function_exists('create_notification')) {
        return false;
    }

    return create_notification(array(
        'action'      => 'order_return',
        'type'        => 'info',
        'title'       => ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : (string) (int) $row['order_id'],
        'order_id'    => (int) $row['order_id'],
        'form_id'     => (int) $row['id'],
        'order_total' => in_array($event, array('shipped', 'refund_due', 'refund_overdue', 'refund_unrecorded'), true) ? $event : 'requested',
    ));
}

/* ---------------------------------------------------------------------------
   The panel: the Returns list (view_returns.php) and one return
   (view_return.php), for whoever manages the orders
   --------------------------------------------------------------------------- */

/**
 * The statuses in which a return still waits on somebody: staff to decide,
 * the customer to send the goods, the parcel to arrive, the money to go back.
 *
 * @return string[]
 */
function pg_return_open_statuses()
{
    return array('requested', 'approved', 'shipped', 'received');
}

/**
 * The statuses a list filter stands for: "open" (the default, also for any
 * value that is not a filter), one status, or "all".
 *
 * @param mixed $filter
 * @return string[]
 */
function pg_return_filter_statuses($filter)
{
    if ($filter === 'all') {
        return pg_return_statuses();
    }

    $status = pg_return_status($filter);

    return ($status !== '') ? array($status) : pg_return_open_statuses();
}

/**
 * The choices of the list's status filter, each with how many returns it
 * holds.
 *
 * @param array $counts status => number of returns
 * @param int   $owing  how many of the refunded ones owe money again, open too
 * @return array value => label
 */
function pg_return_filter_options($counts, $owing = 0)
{
    $count = function ($status) use ($counts) {
        return (is_array($counts) && isset($counts[$status])) ? (int) $counts[$status] : 0;
    };

    $open = max(0, (int) $owing);

    foreach (pg_return_open_statuses() as $status) {
        $open += $count($status);
    }

    $options = array('open' => lang(array('string' => 'Open ({var:1})', 'vars' => array($open))));
    $all = 0;

    foreach (pg_return_statuses() as $status) {
        $all += $count($status);
        $options[$status] = lang(array('string' => '{var:1} ({var:2})', 'vars' => array(pg_return_status_label($status), $count($status))));
    }

    $options['all'] = lang(array('string' => 'All ({var:1})', 'vars' => array($all)));

    return $options;
}

/**
 * How many returns are in each status.
 *
 * @return array status => number
 */
function pg_return_status_counts()
{
    $counts = array();

    if (!pg_returns_ready()) {
        return $counts;
    }

    foreach (db_items("SELECT status, COUNT(*) AS number FROM order_returns GROUP BY status") as $row) {
        $counts[(string) $row['status']] = (int) $row['number'];
    }

    return $counts;
}

/**
 * The customer of a return as the panel names it: the billing person and the
 * company, as the order screen writes them. Pure.
 *
 * @param mixed $order billing_first_name, billing_last_name, billing_company, billing_country
 * @return string '' for an order deleted since
 */
function pg_return_customer_name($order)
{
    $text = function ($name) use ($order) {
        return (is_array($order) && isset($order[$name]) && is_scalar($order[$name])) ? trim((string) $order[$name]) : '';
    };

    return implode(' · ', array_filter(array(
        pg_person_name($text('billing_first_name'), $text('billing_last_name'), $text('billing_country')),
        $text('billing_company'),
    ), 'strlen'));
}

/**
 * The returns the list shows, newest request first, each with its order's
 * number, its customer and its lines.
 *
 * @param string[] $statuses
 * @param int      $limit
 * @param int[]    $owing    returns shown whatever their status
 *                           (pg_return_exchange_owing_ids())
 * @return array[] order_returns rows plus order_number, customer, email, items
 */
function pg_returns_panel_rows($statuses, $limit = PG_RETURN_PANEL_LIMIT, $owing = array())
{
    $statuses = array_values(array_filter(array_map('pg_return_status', (array) $statuses)));

    if (empty($statuses) || !pg_returns_ready()) {
        return array();
    }

    $in = array();

    foreach ($statuses as $status) {
        $in[] = "'" . e($status) . "'";
    }

    $rows = db_items(
        "SELECT
            order_returns.*,
            orders.order_number,
            orders.status AS order_status,
            (orders.total + orders.gift_card_discount) AS order_money,
            orders.billing_first_name,
            orders.billing_last_name,
            orders.billing_company,
            orders.billing_country,
            orders.billing_email_address
        FROM order_returns
        LEFT JOIN orders ON orders.id = order_returns.order_id
        WHERE order_returns.status IN (" . implode(', ', $in) . ")" . ($owing ? ' OR order_returns.id IN (' . implode(',', array_map('intval', $owing)) . ')' : '') . "
        ORDER BY order_returns.requested_at DESC, order_returns.id DESC
        LIMIT " . max(1, (int) $limit));

    if (empty($rows)) {
        return array();
    }

    $rows = pg_return_rows_exchanged(pg_return_rows_stated(pg_return_rows_waived($rows)));
    $items = pg_return_items_of(array_map(function ($row) { return (int) $row['id']; }, $rows));

    foreach ($rows as $index => $row) {
        $rows[$index]['customer'] = pg_return_customer_name($row);
        $rows[$index]['email'] = pg_privacy_shown_address($row['billing_email_address'], 'words');
        $rows[$index]['items'] = isset($items[(int) $row['id']]) ? $items[(int) $row['id']] : array();
    }

    return $rows;
}

/**
 * A calendar date as the panel prints it, in the site's day and month order.
 *
 * @param string $date Y-m-d
 * @return string '' when the value is not a date
 */
function pg_return_day_text($date)
{
    $date = pg_return_date($date);

    if ($date === '') {
        return '';
    }

    list($year, $month, $day) = array_map('intval', explode('-', $date));

    return (defined('DATE_FORMAT') && (DATE_FORMAT == 'month_day'))
        ? $month . '/' . $day . '/' . $year
        : $day . '/' . $month . '/' . $year;
}

/**
 * A moment as the panel prints it: the date in the site's order and the time
 * on the site's clock.
 *
 * @param int $stamp unix time
 * @return string '' for 0
 */
function pg_return_time_text($stamp)
{
    $stamp = (int) $stamp;

    if ($stamp <= 0) {
        return '';
    }

    $clock = (defined('TIME_FORMAT') && (TIME_FORMAT == 'twelve_hours')) ? 'g:i A' : 'H:i';

    return pg_return_day_text(date('Y-m-d', $stamp)) . ' ' . date($clock, $stamp);
}

/**
 * The refund due date of a return, while it is due: from the moment the
 * goods are on their way back, or staff said that they are not wanted, until
 * the money is. A return of an order that
 * is no longer complete or exported is never refunded (its money goes back
 * with the cancellation, pg_return_refund_order_open()), so nothing falls
 * due for it; neither does it for an order that took no money, nor for a
 * return whose whole worth paid its exchange order, while that stands.
 *
 * A return opened from a statement of withdrawal has the statement's day from
 * its start (pg_withdrawal_money_due()). Until the goods are back or sent the
 * shop may wait past it (pg_return_refund_waits()); where it has passed by
 * then, the money is due the day they came.
 *
 * @param array       $return       a row of order_returns
 * @param string|null $order_status orders.status ('' when the order is
 *                                  gone); null when the caller does not know it
 * @param int|null    $order_money  what the order took, orders.total and
 *                                  orders.gift_card_discount together; null
 *                                  when the caller does not know it
 * @return string Y-m-d, or ''
 */
function pg_return_refund_due($return, $order_status = null, $order_money = null)
{
    if (((string) $return['status'] === 'refunded') && ((int) ($return['exchange_order_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
        $return = pg_return_exchange_reopened($return);
    }

    $waits = pg_return_refund_waits($return);
    $waived = !$waits && ((string) $return['status'] === 'approved') && pg_return_without_goods($return);

    if (!$waits && !$waived && !in_array((string) $return['status'], array('shipped', 'received'), true)) {
        return '';
    }

    if (($order_status !== null) && !pg_return_refund_order_open($order_status)) {
        return '';
    }

    if (($order_money !== null) && ((int) $order_money <= 0)) {
        return '';
    }

    if ((int) ($return['exchange_order_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

        if (pg_return_exchange_settled($return)) {
            return '';
        }
    }

    $day = function ($stamp) { return ((int) $stamp > 0) ? date('Y-m-d', (int) $stamp) : ''; };

    $sent = $day($return['shipped_at']);
    $came = $day($waived ? ($return['goods_waived_at'] ?? 0) : $return['received_at']);
    $stated = pg_return_stated_at($return);

    if ($stated > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');

        return $waits ? pg_withdrawal_money_due($stated) : max(pg_withdrawal_money_due($stated), ($sent !== '') ? $sent : $came);
    }

    return pg_return_refund_deadline($sent, $came);
}

/**
 * What the approval form offers: the carrier the goods go back with and the
 * code the customer gives it.
 *
 * The carrier is the one the delivery came with (its parcel row, or the one
 * recognised from the shipping method), else the site's default carrier,
 * else the one of the latest earlier approval. The code is the one given with
 * the latest earlier approval for that carrier (pg_return_approval_codes()):
 * a shop's contracted return code stays the same from one return to the next.
 *
 * @param string $delivery_carrier the delivery's carrier key, or ''
 * @param string $site_default     pg_shipping_default_carrier()
 * @param array  $previous         earlier approvals, newest first: carrier, carrier_code, labelled
 * @return array carrier, carrier_code
 */
function pg_return_approval_defaults($delivery_carrier, $site_default, $previous)
{
    $previous = is_array($previous) ? array_values($previous) : array();
    $carrier = pg_return_carrier($delivery_carrier);

    if ($carrier === '') {
        $carrier = pg_return_carrier($site_default);
    }

    if (($carrier === '') && isset($previous[0]['carrier'])) {
        $carrier = pg_return_carrier($previous[0]['carrier']);
    }

    return pg_return_carrier_with_code($carrier, pg_return_approval_codes($previous));
}

/**
 * Each carrier's contracted return code: the code given with its latest
 * earlier approval. A request that got a return label carries that label's
 * barcode or tracking number (pg_return_create_label()), which belongs to
 * that one parcel and is never handed to another customer, so such a row
 * gives no code. Pure.
 *
 * @param array $previous earlier approvals, newest first: carrier, carrier_code, labelled
 * @return array carrier => code, newest carrier first
 */
function pg_return_approval_codes($previous)
{
    $codes = array();

    foreach (is_array($previous) ? $previous : array() as $row) {
        if (!is_array($row) || !empty($row['labelled'])) {
            continue;
        }

        $carrier = pg_return_carrier(isset($row['carrier']) ? $row['carrier'] : '');
        $given = pg_return_text(isset($row['carrier_code']) ? $row['carrier_code'] : '', 64);

        if (($carrier === '') || ($given === '')) {
            continue;
        }

        foreach (array_keys($codes) as $key) {
            if (strcasecmp((string) $key, $carrier) === 0) {
                continue 2;
            }
        }

        $codes[$carrier] = $given;
    }

    return $codes;
}

/**
 * The carrier and code the approval form of a return starts with
 * (pg_return_approval_defaults()), read from its delivery and the shop's
 * earlier approvals.
 *
 * @param array $return a row of order_returns
 * @param array|null $state pg_return_delivery_state() of its delivery, when already read
 * @return array carrier, carrier_code
 */
function pg_return_suggested_approval($return, $state = null)
{
    if ($state === null) {
        $state = pg_return_delivery_state($return['order_id'], $return['ship_to_id']);
    }

    $delivery_carrier = '';

    foreach ((is_array($state) && isset($state['parcels'])) ? $state['parcels'] : array() as $parcel) {
        if ((string) $parcel['carrier'] !== '') {
            $delivery_carrier = (string) $parcel['carrier'];
            break;
        }
    }

    return pg_return_approval_defaults(
        $delivery_carrier,
        function_exists('pg_shipping_default_carrier') ? pg_shipping_default_carrier() : '',
        pg_return_previous_approvals($return['id']));
}

/**
 * The shop's latest approvals before a return, newest first, for
 * pg_return_approval_defaults() and pg_return_approval_codes(): labelled is
 * 1 when the request has a return label of its own, whose code is that
 * parcel's barcode.
 *
 * @param int $return_id the return to leave out
 * @return array carrier, carrier_code, labelled
 */
function pg_return_previous_approvals($return_id)
{
    $labelled = "'0'";

    if (function_exists('pg_shipment_labels_ready') && pg_shipment_labels_ready() && pg_shipment_labels_link_returns()) {
        $labelled = "(EXISTS (SELECT 1 FROM shipment_labels WHERE (shipment_labels.order_return_id = order_returns.id) AND (shipment_labels.state IN ('active', 'cancelled'))))";
    }

    $rows = db_items(
        "SELECT carrier, carrier_code, " . $labelled . " AS labelled
        FROM order_returns
        WHERE
            (id != '" . (int) $return_id . "')
            AND (decided_at > 0)
            AND (status != 'rejected')
            AND (carrier != '')
        ORDER BY decided_at DESC, id DESC
        LIMIT 20");

    return is_array($rows) ? $rows : array();
}

/**
 * What staff may do to a return from its screen, in the order the buttons
 * come: the moves of pg_return_moves() except the refund, which has its own
 * form because it moves money first (pg_return_refund()). Giving the goods
 * back and receiving those of a closed return depend on more than the status
 * (pg_return_can_give_back(), pg_return_can_take_up()): they are among them
 * only when the row is given and allows it.
 *
 * @param string     $status
 * @param array|null $return the order_returns row, or null when it is not known
 * @return string[] target statuses
 */
function pg_return_staff_actions($status, $return = null)
{
    $left_out = array('refunded');

    if (!is_array($return) || !pg_return_can_give_back($return)) {
        $left_out[] = 'given_back';
    }

    if (($status === 'closed') && (!is_array($return) || !pg_return_can_take_up($return))) {
        $left_out[] = 'received';
    }

    // Nothing is to be sent back; a parcel that comes all the same is received.
    if (($status === 'approved') && is_array($return) && pg_return_without_goods($return)) {
        $left_out[] = 'shipped';
    }

    return array_values(array_diff(pg_return_next_statuses($status, 'staff'), $left_out));
}

/**
 * The fields of a return the audit trail compares: what a move changes,
 * without the time stamps (the trail keeps its own time).
 *
 * @param array|null $row a row of order_returns
 * @return array
 */
function pg_return_audit_fields($row)
{
    $fields = array();

    foreach (array('status', 'decision_note', 'carrier', 'carrier_code', 'tracking_number') as $field) {
        $fields[$field] = is_array($row) && isset($row[$field]) ? (string) $row[$field] : '';
    }

    return $fields;
}

/**
 * The fields of a new return the audit trail keeps: the request itself and
 * its lines, without the time stamps (the trail keeps its own time).
 *
 * @param array|null $row a row of pg_return_load(), with its items
 * @return array status, reason, customer_note, source, ship_to_id, items
 *               (order item id => quantity), exchange (order item id => the
 *               variant wished for instead, only where there is one),
 *               never_left (the lines whose units never left the shop, only
 *               where staff said so)
 */
function pg_return_audit_create_fields($row)
{
    $fields = array();

    foreach (array('status', 'reason', 'customer_note', 'source') as $field) {
        $fields[$field] = is_array($row) && isset($row[$field]) ? (string) $row[$field] : '';
    }

    $fields['ship_to_id'] = (string) (is_array($row) && isset($row['ship_to_id']) ? (int) $row['ship_to_id'] : 0);
    $fields['items'] = array();

    $items = (is_array($row) && isset($row['items'])) ? (array) $row['items'] : array();

    foreach ($items as $item) {
        $fields['items'][(int) $item['order_item_id']] = (string) (int) $item['quantity'];

        if (!empty($item['exchange_product_id'])) {
            $fields['exchange'][(int) $item['order_item_id']] = (string) (int) $item['exchange_product_id'];
        }

        if (!empty($item['never_left'])) {
            $fields['never_left'][(int) $item['order_item_id']] = (string) (int) $item['quantity'];
        }

        foreach ($item['coming'] ?? array() as $part) {
            $fields['parts'][(int) $item['order_item_id']][(int) $part['product_id']] = (string) (int) $part['quantity'];
        }
    }

    return $fields;
}

/**
 * A move made by staff, with what follows it: the audit trail line, the
 * activity log line and, when the request was approved or rejected, the
 * customer's mail. A rejection needs a note: the customer is told why. So
 * does an approval that would not say where the goods go
 * (pg_return_approval_needs_note()).
 *
 * The move is made under the order's return lock, the one pg_return_create()
 * and pg_return_refund() hold: a return cannot be closed while its refund
 * waits on the payment service, which would leave the refund unkept, or a
 * refusal unable to put the return back. A move made while the lock is busy
 * waits up to 5 seconds for it, then is refused; the lock is let go before
 * the audit line, the log and the mail.
 *
 * Waiting is not enough on its own: a close clicked during a refund that is
 * then refused gets the lock once the return is back to received, and would
 * close a return whose money never went back. A move sent with status_was
 * (the status the person's page showed) is therefore compared with the row
 * under the lock, by pg_return_move(), and refused when the two differ.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int    $return_id
 * @param string $to
 * @param array  $options note, carrier, carrier_code, tracking_number,
 *                        status_was (as pg_return_move() takes them);
 *                        stock, with received: what is said of the goods'
 *                        stock (pg_return_stock_check()), left out: nothing;
 *                        log_user, the name the activity log line carries
 *                        ('' is the signed-in person, as on the panel);
 *                        notify, false: the customer is not mailed the
 *                        decision (left out, they are)
 * @param int    $user_id the person making the move
 * The stock of received goods is written in the transaction of the move
 * (includes/fn/returns_stock.php): both stand or neither does. Goods that go
 * back to the customer leave the stock the same way.
 *
 * @return array ok, error, code (note_required, never_left, busy, changed, stock; ''
 *               when ok), return (the row as it is now), mailed (null when
 *               the option notify is false), stock (what
 *               moved: done, texts); a refusal of the stock also carries
 *               field and item (pg_return_stock_check())
 */
function pg_return_staff_move($return_id, $to, $options = array(), $user_id = 0)
{
    $options = is_array($options) ? $options : array();
    $to = pg_return_status($to);
    $log_user = isset($options['log_user']) ? (string) $options['log_user'] : '';
    $said = (isset($options['stock']) && is_array($options['stock']) && ($to === 'received')) ? $options['stock'] : array();
    $notify = !empty($options['notify'] ?? true);
    unset($options['log_user']);
    unset($options['stock']);
    unset($options['notify']);

    if (($to === 'rejected') && (pg_return_text(isset($options['note']) ? $options['note'] : '', PG_RETURN_NOTE_MAX) === '')) {
        return array('ok' => false, 'error' => lang('Tell the customer why the return is rejected.'), 'code' => 'note_required', 'return' => null, 'mailed' => false);
    }

    if ($to === 'approved') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
        $refusal = pg_return_never_left_approval_refusal((array) pg_return_load($return_id));

        if ($refusal !== '') {
            return array('ok' => false, 'error' => $refusal, 'code' => 'never_left', 'return' => null, 'mailed' => false);
        }
    }

    $before = pg_returns_ready() ? db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return_id . "'") : null;

    if (($to === 'approved') && pg_return_approval_needs_note($options, pg_return_send_address()) && !($before && pg_return_came_back($before))) {
        return array('ok' => false, 'error' => pg_return_approval_note_text(), 'code' => 'note_required', 'return' => null, 'mailed' => false);
    }

    $lock = $before ? pg_return_lock_name($before['order_id']) : '';

    if (($lock !== '') && ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1)) {
        return array('ok' => false, 'error' => lang('Another return is being saved for this order. Try again in a moment.'), 'code' => 'busy', 'return' => null, 'mailed' => false);
    }

    if ($lock !== '') {
        // Read again under the lock: a refund that held it may have moved it.
        $before = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return_id . "'");
    }

    $move = function () use ($return_id, $to, $options, $user_id) {
        return pg_return_move($return_id, $to, array_merge($options, array('by' => 'staff', 'user_id' => (int) $user_id, 'announce' => false)));
    };
    $stock = null;

    if ($before && ($said || ($to === 'given_back'))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $stock = pg_return_stock_move($return_id, $to, $said, $move, (int) $user_id);
        $moved = $stock['moved'];
    } else {
        $moved = $move();
    }

    if ($lock !== '') {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }

    if (($stock !== null) && ($stock['error'] !== '')) {
        return array('ok' => false, 'error' => $stock['error'], 'code' => $stock['code'], 'field' => $stock['field'], 'item' => $stock['item'], 'return' => null, 'mailed' => false);
    }

    if (!$moved['ok']) {
        return array('ok' => false, 'error' => $moved['error'], 'code' => 'changed', 'return' => null, 'mailed' => false);
    }

    $stocked = array('done' => array(), 'texts' => array());

    if ($stock !== null) {
        pg_return_stock_announce($stock['done']);
        $stocked = array('done' => $stock['done'], 'texts' => pg_return_stock_texts($stock['done']));
    }

    // Announced once the lock is let go, as pg_return_move() would have.
    if (in_array($to, array('approved', 'received'), true)) {
        pg_return_announce('order.return.' . $to, $moved['return']);
    }

    $after = $moved['return'];
    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $after['order_id'] . "'");

    if ($order_number === '') {
        $order_number = (string) (int) $after['order_id'];
    }

    pg_audit('update', 'order_return', (int) $after['id'], pg_return_audit_fields($before), pg_return_audit_fields($after),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $after['id'], $order_number))));

    if (($stock !== null) && ($stock['before'] !== $stock['after'])) {
        pg_return_stock_record($after, $stock['before'], $stock['after'], $log_user);
    }

    $vars = array((int) $after['id'], $order_number);

    switch ($to) {
        case 'approved':
            log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} was approved.', 'vars' => $vars)), $log_user);
            break;
        case 'rejected':
            log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} was rejected.', 'vars' => $vars)), $log_user);
            break;
        case 'shipped':
            log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} was recorded as sent back.', 'vars' => $vars)), $log_user);
            break;
        case 'received':
            log_activity(lang(array('string' => 'The goods of return request {var:1} of order {var:2} were received.', 'vars' => $vars)), $log_user);
            break;
        case 'closed':
            log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} was closed.', 'vars' => $vars)), $log_user);
            break;
        case 'given_back':
            log_activity(lang(array('string' => 'The goods of return request {var:1} of order {var:2} went back to the customer.', 'vars' => $vars)), $log_user);
            break;
    }

    // The goods of a return whose worth paid another order: nothing is left.
    if (($to === 'received') && ((int) ($after['exchange_order_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_press.php');

        if (pg_return_exchange_finish((int) $after['id'], $user_id)) {
            $after = pg_return_load($after['id']);
        }
    }

    // The move stands whatever happens to the mail.
    $mailed = $notify ? false : null;
    $mail_error = '';

    if ($notify && in_array($to, array('approved', 'rejected'), true)) {
        // Cleared first: the sender can refuse before email() runs, which
        // would leave the reason of an earlier e-mail in this request.
        pg_mail_last_error('');
        $mailed = pg_return_send_decision_mail($after['id']);
        $mail_error = $mailed ? '' : trim(pg_mail_last_error());
    }

    return array('ok' => true, 'error' => '', 'code' => '', 'return' => $after, 'mailed' => $mailed, 'mail_error' => $mail_error, 'stock' => $stocked);
}

/**
 * Says that the parcel of a closed return was never sent (the customer
 * pressed "I have sent it" and kept the goods): the return stays closed and
 * no longer holds its goods, as shipped_at goes back to 0. Made under the
 * order's return lock, where the row is read again: once the goods are free
 * they may stand in another return, so of two people the second is refused.
 * Who said it, and when, is a line of the audit trail
 * (pg_return_timeline_of()). Nobody is mailed and nothing is announced.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int   $return_id
 * @param array $options status_was, log_user (as pg_return_staff_move()
 *                       takes them)
 * @return array ok, error, code (not_installed, not_found, busy, changed; ''
 *               when ok), return (the row as it is now)
 */
function pg_return_not_sent($return_id, $options = array())
{
    $refuse = function ($error, $code) {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'return' => null);
    };

    if (!pg_returns_ready()) {
        return $refuse(lang('Returns are not installed yet: the database has to be updated first.'), 'not_installed');
    }

    $return = pg_return_load($return_id);

    if (!$return) {
        return $refuse(lang('The return could not be found.'), 'not_found');
    }

    $lock = pg_return_lock_name($return['order_id']);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $refuse(lang('Another return is being saved for this order. Try again in a moment.'), 'busy');
    }

    $return = pg_return_load($return_id);
    $error = '';

    if (!$return || (array_key_exists('status_was', $options) && !pg_return_status_seen($options['status_was'], (string) $return['status']))) {
        $error = lang('The return was changed in the meantime. Open it again.');
    } elseif (!pg_return_can_take_up($return)) {
        $error = pg_return_take_up_text();
    } else {
        db("UPDATE order_returns SET shipped_at = 0" . pg_return_touch_sql() . "
            WHERE (id = '" . (int) $return['id'] . "') AND (status = 'closed') AND (shipped_at > 0) AND (received_at = 0)");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            $error = lang('The return was changed in the meantime. Open it again.');
        }
    }

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    if ($error !== '') {
        return $refuse($error, 'changed');
    }

    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $return['order_id'] . "'");
    $vars = array((int) $return['id'], ($order_number !== '') ? $order_number : (string) (int) $return['order_id']);

    pg_audit('update', 'order_return', (int) $return['id'], array('parcel' => 'sent'), array('parcel' => 'not_sent'),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => $vars)));

    log_activity(lang(array('string' => 'Nothing was sent back with return request {var:1} of order {var:2}. It no longer holds its goods.', 'vars' => $vars)),
        isset($options['log_user']) ? (string) $options['log_user'] : '');

    return array('ok' => true, 'error' => '', 'code' => '', 'return' => pg_return_load($return['id']));
}

/**
 * Says that the goods of a return are not wanted back (they arrived dead or
 * broken, or are not worth the way): the refund goes on without them
 * (pg_return_can_refund()). A request is approved by it; a return approved the
 * usual way before stays approved, as long as nothing was sent. It counts for
 * every line of the return.
 *
 * No status or column keeps it: it is a line of the audit trail, written in
 * the transaction of the move, so both stand or neither does. Made under the
 * order's return lock, on the row read there. The customer is told by e-mail
 * that nothing has to be sent back; only an approval is announced.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int   $return_id
 * @param array $options note (to the customer; left out, an approved return
 *                       keeps the one it has), status_was, log_user,
 *                       notify (as pg_return_staff_move() takes them)
 * @param int   $user_id the person who says so
 * @return array ok, error, code (not_installed, not_found, order_cancelled,
 *               busy, changed; '' when ok), return (the row as it is now),
 *               mailed, mail_error
 */
function pg_return_waive_goods($return_id, $options = array(), $user_id = 0)
{
    $refuse = function ($error, $code) {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'return' => null, 'mailed' => false, 'mail_error' => '');
    };

    if (!pg_returns_ready() || !pg_audit_ready()) {
        return $refuse(lang('Returns are not installed yet: the database has to be updated first.'), 'not_installed');
    }

    $return = pg_return_load($return_id);

    if (!$return) {
        return $refuse(lang('The return could not be found.'), 'not_found');
    }

    $options = is_array($options) ? $options : array();
    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $return['order_id'] . "'");
    $vars = array((int) $return['id'], ($order_number !== '') ? $order_number : (string) (int) $return['order_id']);
    $lock = pg_return_lock_name($return['order_id']);

    // It promises a refund, and one of a cancelled order is never made here.
    if (!pg_return_refund_order_open((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $return['order_id'] . "'"))) {
        return $refuse(lang('The order was cancelled: its money goes back with the cancellation, not with the return.'), 'order_cancelled');
    }

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $refuse(lang('Another return is being saved for this order. Try again in a moment.'), 'busy');
    }

    // The customer's own moves take no lock: the row is held until the line
    // stands, so a parcel said to be sent meanwhile is either seen here or
    // refused there.
    db("START TRANSACTION");
    $before = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return['id'] . "' FOR UPDATE");
    $approves = is_array($before) && ((string) $before['status'] === 'requested');
    $error = '';

    if (!is_array($before) || (array_key_exists('status_was', $options) && !pg_return_status_seen($options['status_was'], (string) $before['status']))) {
        $error = lang('The return was changed in the meantime. Open it again.');
    } elseif (pg_return_without_goods($before)) {
        $error = lang('The return was changed in the meantime. Open it again.');
    } elseif (!pg_return_can_waive_goods($before)) {
        $error = pg_return_waive_text();
    } elseif ($approves) {
        $moved = pg_return_move($return['id'], 'approved', array(
            'by' => 'staff', 'user_id' => (int) $user_id, 'announce' => false,
            'note' => $options['note'] ?? '', 'carrier' => '', 'carrier_code' => ''));
        $error = $moved['error'];
    } else {
        db("UPDATE order_returns SET id = id" . (array_key_exists('note', $options)
                ? ", decision_note = '" . e(pg_return_text($options['note'], PG_RETURN_NOTE_MAX)) . "'" : "") . pg_return_touch_sql() . "
            WHERE id = '" . (int) $return['id'] . "'");
    }

    if ($error === '') {
        $after = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return['id'] . "'");
        $written = pg_audit('update', 'order_return', (int) $return['id'],
            pg_return_audit_fields($before) + array('goods' => 'wanted'), pg_return_audit_fields($after) + array('goods' => 'not_wanted'),
            lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => $vars)));

        if (!$written) {
            $error = lang('The change could not be saved.');
        }
    }

    db(($error === '') ? "COMMIT" : "ROLLBACK");
    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    if ($error !== '') {
        return $refuse($error, 'changed');
    }

    // The refund falls due from here on, and the daily reminder has to run.
    pg_return_reminder_job_switch_on();
    $return = pg_return_load($return['id']);

    if ($approves) {
        pg_return_announce('order.return.approved', $return);
    }

    log_activity($approves
        ? lang(array('string' => 'Return request {var:1} of order {var:2} was approved without the goods: nothing is to be sent back.', 'vars' => $vars))
        : lang(array('string' => 'The goods of return request {var:1} of order {var:2} are no longer wanted back.', 'vars' => $vars)),
        isset($options['log_user']) ? (string) $options['log_user'] : '');

    pg_mail_last_error('');
    $mailed = !empty($options['notify'] ?? true) ? pg_return_send_decision_mail($return['id'], !$approves) : null;

    return array('ok' => true, 'error' => '', 'code' => '', 'return' => $return, 'mailed' => $mailed, 'mail_error' => $mailed ? '' : trim(pg_mail_last_error()));
}

/**
 * What the audit trail of a return says that its stamps do not: when a
 * return taken up again had been closed and who took it up, when somebody
 * said that nothing was sent, and when that the goods are not wanted. Pure.
 *
 * @param array $rows the return's audit_log rows, oldest first: created_at,
 *                    user_id, username, before_json, after_json
 * @return array closed_before, taken_up, not_sent, waived: each at, user_id
 *               and username, or null
 */
function pg_return_timeline_of($rows)
{
    $facts = array('closed_before' => null, 'taken_up' => null, 'not_sent' => null, 'waived' => null);
    $closed = null;

    foreach ((array) $rows as $row) {
        $before = json_decode((string) ($row['before_json'] ?? ''), true);
        $after = json_decode((string) ($row['after_json'] ?? ''), true);
        $said = array('at' => (int) ($row['created_at'] ?? 0), 'user_id' => (int) ($row['user_id'] ?? 0), 'username' => (string) ($row['username'] ?? ''));

        if (($after['parcel'] ?? '') === 'not_sent') {
            $facts['not_sent'] = $said;
        }

        if (($after['goods'] ?? '') === 'not_wanted') {
            $facts['waived'] = $said;
        }

        if ((($before['status'] ?? '') === 'closed') && (($after['status'] ?? '') === 'received')) {
            $facts['closed_before'] = $closed;
            $facts['taken_up'] = $said;
        } elseif (($after['status'] ?? '') === 'closed') {
            $closed = $said;
        }
    }

    return $facts;
}

/**
 * pg_return_timeline_of() of a return, from the audit trail.
 *
 * @param int $return_id
 * @return array
 */
function pg_return_timeline($return_id)
{
    return pg_return_timeline_of(!pg_audit_ready() ? array() : db_items(
        "SELECT created_at, user_id, username, before_json, after_json
        FROM audit_log
        WHERE (entity_type = 'order_return') AND (entity_id = '" . (int) $return_id . "')
        ORDER BY created_at, id"));
}

/**
 * Approves several requests at once, each with the carrier and code its own
 * screen would offer (pg_return_suggested_approval()) and no note. A return
 * that is no longer a request is left as it is, and so is one that needs a
 * note first (pg_return_approval_needs_note()), which the errors name.
 *
 * @param int[] $return_ids
 * @param int   $user_id
 * @return array approved, mailed, skipped (counts), errors (list of text)
 */
function pg_returns_bulk_approve($return_ids, $user_id = 0)
{
    $result = array('approved' => 0, 'mailed' => 0, 'skipped' => 0, 'errors' => array());
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $return_ids))));

    foreach ($ids as $id) {
        $return = pg_returns_ready() ? db_item("SELECT * FROM order_returns WHERE id = '" . $id . "'") : null;

        if (!$return || ((string) $return['status'] !== 'requested')) {
            $result['skipped']++;
            continue;
        }

        $moved = pg_return_staff_move($id, 'approved', pg_return_suggested_approval($return), $user_id);

        if ($moved['ok']) {
            $result['approved']++;
            $result['mailed'] += $moved['mailed'] ? 1 : 0;
        } else {
            $result['errors'][] = lang(array('string' => 'Return request #{var:1}: {var:2}', 'vars' => array($id, $moved['error'])));
        }
    }

    return $result;
}

/**
 * The body of the mail that tells a customer what the shop decided.
 *
 * @param array $data status (approved or rejected), customer, order_number,
 *                    lines (name, quantity), carrier (its name), carrier_code,
 *                    send_to (pg_return_send_address(), told when there is
 *                    no code), shipping (the sentence on who pays
 *                    for sending them: pg_return_shipping_text()),
 *                    decision_note, came_back (pg_return_came_back(): there
 *                    is nothing to send),
 *                    can_mark_sent (the customer may say on the order page
 *                    that the parcel left), without_goods (nothing is to be
 *                    sent back), changed (said after the approval went out),
 *                    from_name
 * @return string HTML
 */
function pg_return_decision_mail_body($data)
{
    $approved = (isset($data['status']) && ($data['status'] === 'approved'));
    $customer = isset($data['customer']) ? (string) $data['customer'] : '';
    $order_number = isset($data['order_number']) ? (string) $data['order_number'] : '';
    $carrier = isset($data['carrier']) ? (string) $data['carrier'] : '';
    $code = isset($data['carrier_code']) ? (string) $data['carrier_code'] : '';
    $note = isset($data['decision_note']) ? (string) $data['decision_note'] : '';
    $items = '';

    foreach ((array) (isset($data['lines']) ? $data['lines'] : array()) as $line) {
        $items .= pg_return_line_html($line);
    }

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    if ($approved) {
        $title = !empty($data['changed']) ? lang('Nothing to send back') : lang('Your return was approved');
        $intro = lang(array('string' => 'Your request to return items from order #{var:1} was approved.', 'vars' => array($order_number)));

        if (!empty($data['without_goods'])) {
            $how = h(pg_return_nothing_to_send_text());
        } elseif (($carrier !== '') && ($code !== '')) {
            $how = h(lang(array('string' => 'Send the parcel with {var:1} and give them this return code:', 'vars' => array($carrier)))) . ' <strong>' . h($code) . '</strong>';
        } elseif ($carrier !== '') {
            $how = h(lang(array('string' => 'Send the parcel with {var:1}.', 'vars' => array($carrier))));
        } elseif ($code !== '') {
            $how = h(lang('Give the carrier this return code:')) . ' <strong>' . h($code) . '</strong>';
        } else {
            $how = h(lang('You can send the goods back now.'));
        }

        // Nobody pays for a way back that is not made.
        $how .= empty($data['without_goods']) ? h(pg_return_address_text($code, $data['send_to'] ?? '')) : '';
        $shipping = empty($data['without_goods']) ? (string) ($data['shipping'] ?? '') : '';
        $how .= ($shipping !== '') ? '<br>' . h($shipping) : '';

        if (!empty($data['came_back'])) {
            $how = h(pg_return_came_back_text());
        }
    } else {
        $title = lang('About your return request');
        $intro = lang(array('string' => 'We could not accept your request to return items from order #{var:1}.', 'vars' => array($order_number)));
        $how = '';
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h($title) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h($intro))
        . (($items !== '') ? '<ul style="margin:0 0 12px;padding-left:20px;">' . $items . '</ul>' : '')
        . (($note !== '') ? $paragraph('<strong>' . h(lang('Note from the shop')) . ':</strong> ' . nl2br(h($note))) : '')
        . (($how !== '') ? '<p style="margin:0 0 12px;padding:12px;background:#eef6fb;border-radius:4px;">' . $how . '</p>' : '')
        . (($approved && !empty($data['can_mark_sent']) && empty($data['without_goods']) && empty($data['came_back'])) ? $paragraph(h(lang('Once the parcel is on its way, you can tell us so on your order page.'))) : '')
        . (!$approved ? $paragraph(h(lang('Please contact us if you have any questions.'))) : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h(isset($data['from_name']) ? (string) $data['from_name'] : '') . '</p>'
        . '</div></body></html>';
}

/**
 * Can the customer who gets a return's mail say on their order page that the
 * parcel left: customers may act on returns (pg_returns_customer_enabled())
 * and the order belongs to an account. A guest order has no order page to
 * sign in to; order_return.php answers only the signed-in owner. Pure.
 *
 * @param bool  $enabled       pg_returns_customer_enabled()
 * @param mixed $order_user_id orders.user_id (0 for a guest)
 * @return bool
 */
function pg_return_mail_can_mark_sent($enabled, $order_user_id)
{
    return (bool) $enabled && ((int) $order_user_id > 0);
}

/**
 * Tells the customer what the shop decided about a request, at
 * pg_order_mail_address(), through the mail queue when the general job runs.
 *
 * @param int  $return_id
 * @param bool $changed   the approval went out before, and the goods are not
 *                        wanted any more
 * @return bool sent or queued; false when the return is neither approved nor
 *              rejected, there is no address or the site has no sender
 */
function pg_return_send_decision_mail($return_id, $changed = false)
{
    $context = pg_return_mail_context($return_id);

    if ($context === null) {
        return false;
    }

    $return = $context['return'];
    $status = (string) $return['status'];

    if (!in_array($status, array('approved', 'rejected'), true)) {
        return false;
    }

    $state = ($status === 'approved') ? pg_return_delivery_state($return['order_id'], $return['ship_to_id']) : null;
    $shipping = pg_return_shipping_of($return, $state ? $state['window'] : null);

    // Staff or an application may be sending: the mail speaks the customer's
    // language, not theirs.
    $without_goods = pg_return_without_goods($return);
    $changed = $changed && $without_goods;
    $mail = pg_order_mail_lang($context['language'], function () use ($context, $return, $status, $shipping, $without_goods, $changed) {
        return array(
            'subject' => $changed
                ? lang(array('string' => 'Nothing to send back for order #{var:1}', 'vars' => array($context['order_number'])))
                : (($status === 'approved')
                ? lang(array('string' => 'Your return request for order #{var:1} was approved', 'vars' => array($context['order_number'])))
                : lang(array('string' => 'About your return request for order #{var:1}', 'vars' => array($context['order_number'])))),
            'body'    => pg_return_decision_mail_body(array(
                'status'        => $status,
                'customer'      => $context['customer'],
                'order_number'  => $context['order_number'],
                'lines'         => pg_return_mail_lines($context['lines']),
                'carrier'       => pg_return_carrier_label((string) $return['carrier']),
                'carrier_code'  => (string) $return['carrier_code'],
                'send_to'       => pg_return_send_address(),
                'shipping'      => pg_return_shipping_text($shipping['payer'], $shipping['carrier']),
                'decision_note' => (string) $return['decision_note'],
                'without_goods' => $without_goods,
                'changed'       => $changed,
                'came_back'     => pg_return_came_back($return),
                'can_mark_sent' => pg_return_mail_can_mark_sent(pg_returns_customer_enabled(), $context['user_id']),
                'from_name'     => $context['from_name'],
            )),
        );
    });

    return (bool) email(array(
        'to'                 => $context['to'],
        'to_name'            => $context['customer'],
        'from_name'          => $context['from_name'],
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}

/**
 * What a return label writes into its request: the label's code as the
 * return code, and the service's carrier only when the approval named none
 * and the carrier is a known one. Pure.
 *
 * @param array  $return  carrier, carrier_code of the order_returns row
 * @param string $code    pg_shipment_label_return_code()
 * @param string $carrier the carrier key the service gave, or ''
 * @return array column => value
 */
function pg_return_label_code_change($return, $code, $carrier)
{
    $change = array('carrier_code' => pg_return_text($code, 64));
    $carrier = pg_return_carrier($carrier);

    if (((string) (isset($return['carrier']) ? $return['carrier'] : '') === '') && ($carrier !== '') && function_exists('pg_shipping_carrier_exists') && pg_shipping_carrier_exists($carrier)) {
        $change['carrier'] = $carrier;
    }

    return $change;
}

/**
 * The body of the short mail that gives the customer the code of a return
 * label made after the approval mail went out.
 *
 * @param array $data customer, order_number, carrier (its name), carrier_code,
 *                    from_name
 * @return string HTML
 */
function pg_return_label_mail_body($data)
{
    $customer = isset($data['customer']) ? (string) $data['customer'] : '';
    $carrier = isset($data['carrier']) ? (string) $data['carrier'] : '';
    $code = isset($data['carrier_code']) ? (string) $data['carrier_code'] : '';

    $how = ($carrier !== '')
        ? h(lang(array('string' => 'Send the parcel with {var:1} and give them this return code:', 'vars' => array($carrier))))
        : h(lang('Give the carrier this return code:'));

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h(lang('Your return code')) . '</h2>'
        . '<p style="margin:0 0 12px;">' . h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',</p>'
        . '<p style="margin:0 0 12px;">' . h(lang(array('string' => 'Here is the return code for your return from order #{var:1}.', 'vars' => array(isset($data['order_number']) ? (string) $data['order_number'] : '')))) . '</p>'
        . '<p style="margin:0 0 12px;padding:12px;background:#eef6fb;border-radius:4px;">' . $how . ' <strong>' . h($code) . '</strong></p>'
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h(isset($data['from_name']) ? (string) $data['from_name'] : '') . '</p>'
        . '</div></body></html>';
}

/**
 * Sends the customer the return code of a label made for their request, at
 * pg_order_mail_address(), through the mail queue when the general job runs.
 *
 * @param int $return_id
 * @return bool sent or queued
 */
function pg_return_send_label_mail($return_id)
{
    $context = pg_return_mail_context($return_id);

    if (($context === null) || ((string) $context['return']['carrier_code'] === '')) {
        return false;
    }

    $return = $context['return'];

    // Staff or an application may be sending: the mail speaks the customer's
    // language, not theirs.
    $mail = pg_order_mail_lang($context['language'], function () use ($context, $return) {
        return array(
            'subject' => lang(array('string' => 'The return code for order #{var:1}', 'vars' => array($context['order_number']))),
            'body'    => pg_return_label_mail_body(array(
                'customer'     => $context['customer'],
                'order_number' => $context['order_number'],
                'carrier'      => ((string) $return['carrier'] !== '') ? pg_return_carrier_label((string) $return['carrier']) : '',
                'carrier_code' => (string) $return['carrier_code'],
                'from_name'    => $context['from_name'],
            )),
        );
    });

    return (bool) email(array(
        'to'                 => $context['to'],
        'to_name'            => $context['customer'],
        'from_name'          => $context['from_name'],
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}

/**
 * "Create Return Label" on an approved request: the label from the carrier
 * label service that ships with the approval's carrier, its code written
 * into the request's return code (in the audit trail) and mailed to the
 * customer, who also reads it on their order page. The approval mail went
 * out before, so this mail carries only the code. The label row and the
 * paid call are guarded by pg_shipment_label_create_for_return(); a mail
 * that cannot be sent leaves the label and the code in place.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int  $return_id
 * @param int  $user_id
 * @param bool $confirm_unclear the person looked at the service for the
 *                              label it did not say it made
 * @return array ok, error, code, mailed
 */
function pg_return_create_label($return_id, $user_id = 0, $confirm_unclear = false)
{
    $out = array('ok' => false, 'error' => '', 'id' => 0, 'code' => '', 'mailed' => false, 'mail_error' => '');
    $before = pg_return_load($return_id);

    if (!$before) {
        $out['error'] = lang('The return could not be found.');
        return $out;
    }

    if (pg_return_without_goods($before)) {
        $out['error'] = lang('Nothing has to be sent back for this return.');
        return $out;
    }

    $label = pg_shipment_label_create_for_return($before, $user_id, $confirm_unclear);

    if (!$label['ok']) {
        $out['error'] = $label['error'];
        return $out;
    }

    $out['ok'] = true;
    $out['id'] = (int) $label['id'];
    $out['code'] = $label['code'];

    if ($label['code'] === '') {
        return $out;
    }

    $set = array();

    foreach (pg_return_label_code_change($before, $label['code'], $label['carrier']) as $column => $value) {
        $set[] = "`" . $column . "` = '" . e($value) . "'";
    }

    db("UPDATE order_returns SET " . implode(', ', $set) . pg_return_touch_sql() . " WHERE id = '" . (int) $before['id'] . "'");

    $after = pg_return_load($before['id']);
    $order_number = (string) db_value("SELECT order_number FROM orders WHERE id = '" . (int) $before['order_id'] . "'");

    if ($order_number === '') {
        $order_number = (string) (int) $before['order_id'];
    }

    pg_audit('update', 'order_return', (int) $before['id'], pg_return_audit_fields($before), pg_return_audit_fields($after),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $before['id'], $order_number))));

    log_activity(lang(array('string' => 'A return label was created for return request {var:1} of order {var:2}: {var:3}', 'vars' => array((int) $before['id'], $order_number, $label['code']))));

    pg_mail_last_error('');
    $out['mailed'] = pg_return_send_label_mail($before['id']);
    $out['mail_error'] = $out['mailed'] ? '' : trim(pg_mail_last_error());

    return $out;
}

/**
 * The user names of some people, by id.
 *
 * @param int[] $user_ids
 * @return array user id => name
 */
function pg_return_user_names($user_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids))));
    $names = array();

    if (empty($ids)) {
        return $names;
    }

    foreach (db_items("SELECT user_id, user_username FROM user WHERE user_id IN (" . implode(',', $ids) . ")") as $row) {
        $names[(int) $row['user_id']] = (string) $row['user_username'];
    }

    return $names;
}

/**
 * The returns of an order as the panel's order screen lists them: each with
 * its status, when it was asked and how many items, linked to its screen.
 * When staff may record a request for the order, the card links to the form
 * (add_return.php), before the order has any return too. Links only: the card
 * sits inside the order screen's own form.
 *
 * @param array  $rows    each: id, status, requested_at, items (pg_returns_of_order())
 * @param string $add_url the staff form for this order, or '' when it cannot
 *                        take a return
 * @param string $waiting HTML, the order's statements of withdrawal that
 *                        wait for an answer, above its returns
 * @return string HTML, or '' when the order has none and cannot take one
 */
function pg_returns_panel_card_html($rows, $add_url = '', $waiting = '')
{
    $rows = is_array($rows) ? $rows : array();
    $add_url = (string) $add_url;

    if (empty($rows) && ($add_url === '') && ($waiting === '')) {
        return '';
    }

    $lines = $waiting . ((empty($rows) && ($waiting === '')) ? '<p class="small fg-secondary mb-0">' . h(lang('No returns yet.')) . '</p>' : '');

    foreach ($rows as $row) {
        $quantity = 0;

        foreach ((array) (isset($row['items']) ? $row['items'] : array()) as $item) {
            $quantity += (int) $item['quantity'] + array_sum(array_column($item['coming'] ?? array(), 'quantity'));
        }

        $status = (string) $row['status'];

        $lines .= '<div class="row align-items-center mb-1">
                        <span class="col"><a class="pg-link-secondary" href="view_return.php?id=' . (int) $row['id'] . '">' . h(lang(array('string' => 'Return request #{var:1}', 'vars' => array((int) $row['id'])))) . '</a>'
                        . '<span class="d-block small fg-secondary">' . h(pg_return_time_text($row['requested_at'])) . ' · ' . h(lang(array('string' => '{var:1} item(s)', 'vars' => array($quantity)))) . '</span></span>
                        <span class="col-auto text-end"><span class="' . h(pg_return_panel_badge_class($status)) . '">' . h(pg_return_status_label($status)) . '</span>'
                        . (pg_return_without_goods($row) ? '<span class="d-block small fg-secondary">' . h(lang('Without the goods')) . '</span>' : '') . '</span>
                    </div>';
    }

    return '<div class="card pg-card mt-5">
                <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                    <h2 class="pg-title-section mb-0">' . h(lang('Returns')) . '</h2>
                    <a class="btn btn-sm btn-outline theme-secondary" href="view_returns.php?status=all">' . h(lang('All Returns')) . '</a>
                </div>
                <div class="card-body">
                    ' . $lines . '
                    ' . (($add_url !== '') ? '<a class="btn btn-sm btn-outline theme-secondary mt-3" href="' . h($add_url) . '"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>' . h(lang('Record a Return')) . '</a>' : '') . '
                </div>
            </div>';
}

/**
 * The Returns card of the panel's order screen (view_order.php).
 *
 * @param int $order_id
 * @return string HTML, or '' when the order has no returns and cannot take one
 */
function pg_returns_panel_card($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $order_id = (int) $order_id;
    $add_url = '';

    // The lines are read only for a completed order.
    if (($order_id > 0) && pg_returns_ready()) {
        $status = (string) db_value("SELECT status FROM orders WHERE id = '" . $order_id . "'");

        if (in_array($status, array('complete', 'exported'), true) && pg_return_recordable($status, pg_return_staff_lines($order_id))) {
            $add_url = 'add_return.php?order_id=' . $order_id;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');

    return pg_returns_panel_card_html(pg_returns_of_order($order_id), $add_url, pg_withdrawals_order_lines_html($order_id));
}

/* ---------------------------------------------------------------------------
   A request staff record on the panel (add_return.php) for a customer who
   asked by phone, by e-mail or in the shop: source panel, not held to the
   customer's timing rules
   --------------------------------------------------------------------------- */

/**
 * Can staff record a return for an order: it is complete or exported and a
 * line still has something left to return.
 *
 * @param string $status orders.status
 * @param array  $lines  pg_return_staff_lines() of the order
 * @return bool
 */
function pg_return_recordable($status, $lines)
{
    if (!in_array((string) $status, array('complete', 'exported'), true)) {
        return false;
    }

    foreach ((array) $lines as $line) {
        if (isset($line['returnable']) && ((int) $line['returnable'] > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The closed returns that still hold their goods and what to record on each,
 * for Record a Return: the goods went back to the customer
 * (pg_return_can_give_back()), or the parcel arrived or was never sent
 * (pg_return_can_take_up()).
 *
 * @param array $returns pg_returns_of_order()
 * @return string '' when none is in the way
 */
function pg_return_kept_hint($returns)
{
    $back = array();
    $parcel = array();

    foreach ((array) $returns as $row) {
        if (pg_return_can_take_up($row)) {
            $parcel[] = '#' . (int) $row['id'];
        } elseif (((string) $row['status'] === 'closed') && pg_return_can_give_back($row)) {
            $back[] = '#' . (int) $row['id'];
        }
    }

    return implode(' ', array_filter(array(
        $back ? lang(array('string' => 'If the goods of a closed return went back to the customer, open that return and record it: {var:1}.', 'vars' => array(implode(', ', $back)))) : '',
        $parcel ? lang(array('string' => 'If the parcel of a closed return has arrived, or was never sent, open that return and record it: {var:1}.', 'vars' => array(implode(', ', $parcel)))) : '',
    )));
}

/**
 * The deliveries of an order the staff form lists: those with something left
 * to return, each with its lines in order, the customer's timing rule it
 * breaks today (shown as a warning, pg_return_rule_breach()) and when its
 * return period ends against today (pg_return_timing()). A line of a delivery
 * that is not the order's (no state) is left out.
 *
 * Each delivery is labelled by its recipient's name, else by the name the
 * delivery was saved under (ship_tos.ship_to_name, which the order screen
 * shows and an imported marketplace order fills instead), else by its number
 * in the order. Two deliveries with the same name carry their numbers too, so
 * the toolbar switch never offers the same text twice. A counter sale's goods
 * are listed under 0 as "Sold at the counter", the lines without a delivery
 * of another order as "Not sent to an address" after its deliveries: they
 * have no withdrawal period, so they break no timing rule and have no timing.
 *
 * @param array  $lines  pg_return_staff_lines() of the order
 * @param array  $states ship_to_id => pg_return_delivery_state()
 * @param string $today  Y-m-d
 * @return array ship_to_id => ship_to_id, number (the delivery's place among
 *               the order's deliveries, from 1), label (text, not yet
 *               escaped), lines, left (what its lines have left), breach,
 *               timing, state
 */
function pg_return_staff_deliveries($lines, $states, $today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    $deliveries = array();

    foreach ((array) $lines as $line) {
        $ship_to_id = isset($line['ship_to_id']) ? (int) $line['ship_to_id'] : 0;

        if (($ship_to_id < 0) || !isset($states[$ship_to_id]) || !is_array($states[$ship_to_id])) {
            continue;
        }

        if (!isset($deliveries[$ship_to_id])) {
            $state = $states[$ship_to_id];
            $name = isset($state['ship_to']['name']) ? trim((string) $state['ship_to']['name']) : '';

            if ($name === '') {
                $name = isset($state['ship_to']['ship_to_name']) ? trim((string) $state['ship_to']['ship_to_name']) : '';
            }

            $deliveries[$ship_to_id] = array(
                'ship_to_id' => $ship_to_id,
                'number'     => 0,
                'name'       => $name,
                'label'      => '',
                'lines'      => array(),
                'left'       => 0,
                'breach'     => pg_return_received_at_once($state) ? '' : pg_return_rule_breach($state),
                'timing'     => pg_return_timing(isset($state['window']) ? $state['window'] : null, $today),
                'state'      => $state,
            );
        }

        $deliveries[$ship_to_id]['lines'][] = $line;
        $deliveries[$ship_to_id]['left'] += pg_return_later_left(array(array('returnable' => max(0, (int) $line['returnable'])) + $line));
    }

    // Numbered in the order the deliveries were made, the ones with nothing
    // left included, so a delivery keeps its number.
    ksort($deliveries);

    if (isset($deliveries[0])) {
        $bare = $deliveries[0];
        unset($deliveries[0]);
        $deliveries[0] = $bare;
    }

    $number = 0;
    $names = array();

    foreach ($deliveries as $ship_to_id => $delivery) {
        $deliveries[$ship_to_id]['number'] = ++$number;

        if (($delivery['left'] > 0) && ($delivery['name'] !== '')) {
            $names[] = $delivery['name'];
        }
    }

    $shared = array_count_values($names);

    foreach ($deliveries as $ship_to_id => $delivery) {
        if ($delivery['left'] <= 0) {
            unset($deliveries[$ship_to_id]);
            continue;
        }

        $name = $delivery['name'];

        if (!empty($delivery['state']['counter'])) {
            $label = lang('Sold at the counter');
        } elseif (!empty($delivery['state']['undelivered'])) {
            $label = lang('Not sent to an address');
        } elseif ($name === '') {
            $label = lang(array('string' => 'Delivery {var:1}', 'vars' => array($delivery['number'])));
        } elseif ($shared[$name] > 1) {
            $label = lang(array('string' => 'Sent to {var:1} (delivery {var:2})', 'vars' => array($name, $delivery['number'])));
        } else {
            $label = lang(array('string' => 'Sent to {var:1}', 'vars' => array($name)));
        }

        $deliveries[$ship_to_id]['label'] = $label;
        unset($deliveries[$ship_to_id]['name']);
    }

    return $deliveries;
}

/**
 * The quantities the staff form posted for the lines of one delivery. Each
 * line has its own box, qty_<order item id>: liveform refills a flat name
 * after a refusal, never qty[<id>]. Only the delivery's own lines are read; a
 * box that is missing or not one value counts as empty, which
 * pg_return_check_lines() takes as 0. A figure grouped the site's way is one
 * number (pg_cart_posted_quantity()); "1,5" stays as typed and is refused.
 *
 * @param array      $lines      pg_return_order_lines() of the delivery
 * @param array      $posted     the posted fields
 * @param array|null $separators pg_number_separators() (null: the site's)
 * @return array order item id => quantity (text)
 */
function pg_return_staff_quantities($lines, $posted, $separators = null)
{
    $quantities = array();
    $posted = is_array($posted) ? $posted : array();

    foreach ((array) $lines as $line) {
        $id = (int) $line['id'];
        $value = isset($posted['qty_' . $id]) ? $posted['qty_' . $id] : null;
        $value = is_scalar($value) ? trim((string) $value) : '';
        $count = pg_cart_posted_quantity($value, $separators);
        $quantities[$id] = ($count !== null) ? (string) $count : $value;
    }

    return $quantities;
}

/**
 * The boxes of the staff form that hold no whole number, each with the
 * sentence that names its product. Pure.
 *
 * @param array $lines      pg_return_order_lines() of the delivery
 * @param array $quantities pg_return_staff_quantities()
 * @return array field (qty_<order item id>) => text, not yet escaped
 */
function pg_return_staff_quantity_errors($lines, $quantities)
{
    $errors = array();

    foreach ((array) $lines as $line) {
        $typed = (string) ($quantities[(int) $line['id']] ?? '');

        if (($typed !== '') && !ctype_digit($typed)) {
            $errors['qty_' . (int) $line['id']] = lang(array('string' => '{var:1}: enter the number of items to return as a whole number.', 'vars' => array((string) $line['name'])));
        }
    }

    return $errors;
}

/**
 * What staff can record a return of on an order now, read once for the staff
 * form and for whoever records a return without it: the deliveries with
 * something left to return, whether lines wait for the order's payment, and
 * the sentence that says why there is nothing.
 *
 * @param int    $order_id
 * @param string $type     orders.type
 * @param string $today    Y-m-d
 * @return array deliveries (pg_return_staff_deliveries()), unpaid (bool),
 *               empty (text, not yet escaped; '' with a delivery)
 */
function pg_return_staff_open($order_id, $type, $today)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $order_id = (int) $order_id;
    $lines = pg_return_staff_lines($order_id);
    $states = array();

    foreach ($lines as $line) {
        if (!array_key_exists($line['ship_to_id'], $states)) {
            $states[$line['ship_to_id']] = pg_return_delivery_state($order_id, $line['ship_to_id'], $today);
        }
    }

    $deliveries = pg_return_staff_deliveries($lines, $states, $today);

    // Lines without a delivery left out until the payment is recorded.
    $unpaid = pg_return_undelivered_waiting($order_id)
        && array_filter(pg_return_order_lines($order_id, 0, true), function ($line) { return ($line['ship_to_id'] === 0) && ($line['returnable'] > 0); });

    $empty = '';

    if (!$deliveries && $unpaid) {
        $empty = pg_return_unpaid_text();
    } elseif (!$deliveries) {
        // The closed returns that may be what is in the way.
        $kept = pg_return_kept_hint(pg_returns_of_order($order_id));
        $empty = (((string) $type === 'local')
                ? lang('Nothing on this counter sale can be returned: every item is already in a return or is not goods handed over at the counter.')
                : lang('Nothing on this order can be returned: every item is already in a return or is not something that can be given back.'))
            . (($kept !== '') ? ' ' . $kept : '');
    }

    return array('deliveries' => $deliveries, 'unpaid' => (bool) $unpaid, 'empty' => $empty);
}

/**
 * The customer's timing rule a delivery breaks, in words: a customer could
 * not ask for the return from their account, staff may still record it.
 *
 * @param string $breach pg_return_rule_breach()
 * @return string text, not yet escaped; '' when none is broken
 */
function pg_return_staff_breach_text($breach)
{
    $texts = array(
        'not_sent'              => lang('This delivery has not been sent yet. The order can be cancelled instead.'),
        'delivery_date_unknown' => lang('No delivery date is known for this delivery, so the return period cannot be worked out.'),
        'window_closed'         => lang('The return period for this delivery has ended.'),
    );

    return isset($texts[$breach]) ? $texts[$breach] : '';
}

/**
 * Where the request-received e-mail of an order's return would go, '' when
 * it cannot be sent: the order has no address or the site no sender
 * (pg_return_mail_context()).
 *
 * @param int $order_id
 * @return string
 */
function pg_return_staff_mail_to($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');

    return (defined('EMAIL_ADDRESS') && (EMAIL_ADDRESS !== '')) ? pg_order_mail_address((int) $order_id) : '';
}

/**
 * The quantities asked for on the lines of one delivery, checked: the one
 * reading of the staff form and of whoever records a return without it.
 *
 * @param array $lines  pg_return_order_lines() of the delivery
 * @param array $posted qty_<order item id> => quantity
 * @return array quantities (order item id => text), errors (field => text,
 *               not yet escaped)
 */
function pg_return_staff_asked($lines, $posted)
{
    $quantities = pg_return_staff_quantities($lines, $posted);

    return array('quantities' => $quantities, 'errors' => pg_return_staff_quantity_errors($lines, $quantities));
}

/**
 * The reasons as the options of a liveform select. Such a select takes its
 * options as label => value and prints both as they are, so each label is
 * escaped here and the reason's code is the value that is posted.
 *
 * @param string $empty_label the first option, which posts ''
 * @return array escaped label => code
 */
function pg_return_reason_options($empty_label)
{
    $options = array(h((string) $empty_label) => '');

    foreach (pg_return_reasons() as $code => $label) {
        $options[h($label)] = $code;
    }

    return $options;
}

/**
 * How the staff form answers a refusal of pg_return_create(), by its code
 * (never by the sentence, which may be worded for the customer): what the
 * form can fix goes back to it with the field marked; an order that is gone
 * goes to the list, one that cannot take a return or tables that are not
 * there yet to the order screen.
 *
 * @param string $code  pg_return_create()'s code
 * @param string $error its sentence
 * @return array to (form, order or list), field (reason, note or _error),
 *               message (text, not yet escaped)
 */
function pg_return_staff_refusal($code, $error)
{
    switch ((string) $code) {
        case 'order_missing':
            return array('to' => 'list', 'field' => '_error', 'message' => (string) $error);
        case 'order_not_returnable':
        case 'order_unpaid':
        case 'not_installed':
            return array('to' => 'order', 'field' => '_error', 'message' => (string) $error);
        case 'reason_missing':
            return array('to' => 'form', 'field' => 'reason', 'message' => lang('Choose a reason for the return.'));
        case 'note_missing':
            return array('to' => 'form', 'field' => 'note', 'message' => lang('Write the customer\'s reason when it is "Another reason".'));
    }

    // The lines, a busy order, a delivery that is not the order's, and
    // anything else: back to the form with what was typed.
    return array('to' => 'form', 'field' => '_error', 'message' => (string) $error);
}

/**
 * The notice staff land on the new request with.
 *
 * @param array $recorded pg_return_staff_record()'s answer: repeat, mailed
 *                        (null when no e-mail was asked for), mail_error,
 *                        counter (received as it was recorded),
 *                        undelivered (lines without a delivery), stock
 * @return string text, not yet escaped
 */
function pg_return_staff_notice($recorded)
{
    if (!empty($recorded['repeat'])) {
        return lang('This request was already recorded a moment ago. Nothing else was done, and no e-mail was sent.');
    }

    if (!empty($recorded['counter'])) {
        $stock = isset($recorded['stock']) ? $recorded['stock'] : null;

        return trim((!empty($recorded['undelivered'])
                ? lang('The return was recorded and marked as received. Give the money back next.')
                : lang('The return was recorded and its goods marked as received. Give the money back next.'))
            . ($stock ? ' ' . ($stock['ok'] ? implode(' ', $stock['texts']) : lang('The goods are not in stock yet:') . ' ' . $stock['error']) : ''));
    }

    if (!isset($recorded['mailed'])) {
        return lang('The return request was recorded.');
    }

    if ($recorded['mailed']) {
        return lang('The return request was recorded. The customer was told by e-mail.');
    }

    return pg_return_mail_failure_text(lang('The return request was recorded, but the e-mail to the customer could not be sent.'),
        isset($recorded['mail_error']) ? $recorded['mail_error'] : '');
}

/**
 * A return screen's "the e-mail could not be sent" sentence with the mail
 * server's reason after it, when the staff function caught one (its
 * 'mail_error'). A queued e-mail never has one: email() reports it sent.
 *
 * @param string $sentence the screen's own sentence
 * @param string $reason   pg_mail_last_error() read after the failed send
 * @return string text, not yet escaped
 */
function pg_return_mail_failure_text($sentence, $reason)
{
    $reason = trim((string) $reason);

    if ($reason === '') {
        return (string) $sentence;
    }

    return $sentence . ' ' . lang(array('string' => 'The mail server said: {var:1}', 'vars' => array($reason)));
}

/**
 * The order number staff typed to find an order: its digits, with a leading
 * # and spaces allowed, as the order screens print it.
 *
 * @param mixed $value
 * @return string the number without leading zeros, or '' when it is not one
 */
function pg_return_order_number_input($value)
{
    if (!is_string($value)) {
        return '';
    }

    $value = trim(ltrim(trim($value), '#'));

    if (preg_match('/^\d{1,18}$/', $value) !== 1) {
        return '';
    }

    return ltrim($value, '0');
}

/**
 * Records a return request for a customer, made by staff on the panel, with
 * what follows it: the audit trail line, the activity log line and, only when
 * asked, the request-received e-mail to the customer. A failed e-mail never
 * undoes the request.
 *
 * The request is pg_return_create()'s with source panel: staff are not held
 * to the customer's timing rules, and the same form sent again by the same
 * person within PG_RETURN_REPEAT_SECONDS answers with the request it repeats
 * and nothing else follows (whatever the e-mail box said). pg_return_create()
 * announces order.return.requested itself. No bell rings: the person who
 * would be told is the one who recorded it. The return of a counter sale, or
 * of lines without a delivery (ship_to_id 0), is received as it is recorded, so the request-received e-mail, which promises
 * an answer, is never sent for one.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int    $order_id
 * @param int    $ship_to_id the delivery the goods came in
 * @param array  $quantities order item id => quantity
 * @param string $reason     a code of pg_return_reasons()
 * @param string $note       the customer's words; needed for "other"
 * @param array  $options    user_id (who recorded it), pieces (order item id
 *                           => the pieces ticked), exchange (order item id
 *                           => the variant wished for instead), parts
 *                           (order item id => product id => units: kept parts
 *                           of a set returned before), notify
 *                           (true: e-mail the customer), stock (a counter sale: what is
 *                           said of the goods' stock, the posted fields
 *                           pg_return_stock_short() reads), never_left
 *                           (true: the units never left the shop)
 * @return array pg_return_create()'s answer (ok, error, id, repeat, field,
 *               code) and mailed (true or false when the e-mail was asked
 *               for, else null), counter (received as it was recorded),
 *               undelivered (lines without a delivery), stock (what moved into stock:
 *               pg_return_stock_save()'s answer, null when nothing was said)
 */
function pg_return_staff_record($order_id, $ship_to_id, $quantities, $reason, $note, $options = array())
{
    $options = is_array($options) ? $options : array();
    $user_id = isset($options['user_id']) ? max(0, (int) $options['user_id']) : 0;

    // Ticked pieces are the quantity where none was typed, for the stock too.
    $quantities = pg_return_pieces_quantities($quantities, $options['pieces'] ?? array());
    $said = array();

    // Asked before the return is written, so that a wrong figure goes back
    // to the form with nothing recorded.
    if (!empty($options['stock']) && ((int) $ship_to_id === 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $asked = pg_return_stock_short($order_id, $quantities, $reason, (array) $options['stock']);

        if (!$asked['ok']) {
            return array('ok' => false, 'error' => $asked['error'], 'id' => 0, 'repeat' => false, 'field' => $asked['field'], 'code' => 'stock', 'mailed' => null);
        }

        $said = $asked['said'];
    }

    $created = pg_return_create($order_id, $ship_to_id, $quantities, $reason, $note, array('source' => 'panel', 'user_id' => $user_id) + array('pieces' => $options['pieces'] ?? array(), 'exchange' => $options['exchange'] ?? array(), 'parts' => $options['parts'] ?? array(), 'never_left' => !empty($options['never_left'])));

    if (!$created['ok']) {
        return array_merge($created, array('mailed' => null));
    }

    if ($created['repeat']) {
        return array_merge($created, array('mailed' => null));
    }

    $id = (int) $created['id'];
    $row = pg_return_load($id);
    $counter = ((int) $ship_to_id === 0);
    $order = (array) db_item("SELECT order_number, type FROM orders WHERE id = '" . (int) $order_id . "'");
    $order_number = (string) ($order['order_number'] ?? '');
    $undelivered = $counter && ((string) ($order['type'] ?? '') !== 'local');
    $into = $options['stock']['fit_into'] ?? '';

    // The kept parts of a set go where the form puts what is fit for sale.
    if ($counter && is_scalar($into)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $said += pg_return_later_stock_said(pg_return_stock_lines($row), trim((string) $into));
    }

    if ($order_number === '') {
        $order_number = (string) (int) $order_id;
    }

    pg_audit('create', 'order_return', $id, array(), pg_return_audit_create_fields($row),
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array($id, $order_number))));

    log_activity(lang(array('string' => 'Return request {var:1} was recorded for order {var:2} from the panel.', 'vars' => array($id, $order_number))));

    if ($counter) {
        log_activity(lang(array('string' => 'The goods of return request {var:1} of order {var:2} were received.', 'vars' => array($id, $order_number))));
    }

    // The return stands whatever the stock answers: what was refused can be
    // said on its screen. The same form sent again never gets here.
    $stock = ($counter && $said) ? pg_return_stock_save($id, $said, $user_id) : null;

    // The request stands whatever happens to the e-mail.
    $mailed = null;
    $mail_error = '';

    if (!empty($options['notify']) && !$counter) {
        pg_mail_last_error('');
        $mailed = pg_return_send_request_mail($id);
        $mail_error = $mailed ? '' : trim(pg_mail_last_error());
    }

    return array_merge($created, array('mailed' => $mailed, 'mail_error' => $mail_error, 'counter' => $counter, 'undelivered' => $undelivered, 'stock' => $stock));
}

/* ---------------------------------------------------------------------------
   The refund of a return whose goods are back, and the reminders of refunds
   falling due
   --------------------------------------------------------------------------- */

/**
 * An amount of money as typed ("120", "120.5", "120,50") in minor units. In a
 * currency counted in thousandths three digits after the site's decimal mark
 * are read too ("1.250"); a third one other than 0 is rounded here, and
 * refused by pg_money_fraction_refusal() with the text as it was typed.
 *
 * @param mixed  $value
 * @param string $currency the currency it is in
 * @return int -1 when the value is not an amount
 */
function pg_return_amount_cents($value, $currency = '')
{
    if (is_int($value)) {
        return ($value >= 0) ? $value * 100 : -1;
    }

    if (is_string($value) && pg_currency_thousandths($currency) && (preg_match('/^\s*\d{1,9}[.,]\d{3,}\s*$/', $value) === 1)
        && (strpos(pg_amount_typed_figure($value), '.') !== false)) {
        return (int) round(pg_parse_amount($value) * 100);
    }

    if (!is_string($value) || (preg_match('/^\s*(\d{1,9})(?:[.,](\d{1,2}))?\s*$/', $value, $parts) !== 1)) {
        return -1;
    }

    return ((int) $parts[1] * 100) + (isset($parts[2]) ? (int) str_pad($parts[2], 2, '0') : 0);
}

/**
 * What the goods of a return cost the customer, from the order's own lines:
 * each unit's price and its share of the line's tax, less the line's share of
 * the order discount with the tax taken again on what is left, the way the
 * ERP spreads the discount (erp_order_lines()); a line marked 'donation'
 * takes no share of it. Shipping is not included.
 *
 * A line below zero (a product priced below zero) lowers what the goods cost
 * the way the discount does: left out of the return, it comes back with the
 * goods in proportion to their price, as the ERP brings it back
 * (erp_return_credit_quantities()).
 *
 * The pieces that go back take the difference between what all pieces given
 * back so far come to with them and without them, so the refunds of an order
 * add up to what its goods cost however the pieces are split.
 *
 * An order in a currency without decimals ($step 100) is given back in whole
 * units: pg_return_refund_estimate_whole().
 *
 * @param array    $lines      order item id => price (a unit, minor units),
 *                             quantity, tax_total (the line's), donation (bool,
 *                             pg_order_discount_order_lines(), as own_discount),
 *                             tax_rate
 * @param array    $quantities order item id => how many go back
 * @param int      $discount   orders.discount
 * @param int      $step       pg_order_money_step() of the order
 * @param int|null $order_tax  orders.tax; null when it is not known
 * @param array    $earlier    order item id => how many earlier refunds gave back
 * @param mixed    $include    orders.prices_include_tax: the prices hold the tax
 * @return int minor units, never below zero
 */
function pg_return_refund_estimate($lines, $quantities, $discount, $step = 1, $order_tax = null, $earlier = array(), $include = 0)
{
    $lines = is_array($lines) ? $lines : array();

    // Prices that hold their tax are what was paid: no tax comes back on top.
    if (!empty($include)) {
        $order_tax = 0;
        $lines = array_map(function ($line) {
            return array('tax_total' => 0, 'tax_rate' => null) + $line;
        }, $lines);
    }

    $quantities = (array) $quantities;
    $earlier = (array) $earlier;
    $discount = max(0, (int) $discount);

    if ((int) $step > 1) {
        $step = pg_money_step_kept($step, array_merge(array($discount, (int) $order_tax), array_column($lines, 'price'), array_column($lines, 'tax_total')));

        if ($step > 1) {
            return pg_return_refund_estimate_whole($lines, $quantities, $discount, $step, $order_tax, $earlier);
        }
    }

    $subtotal = 0;
    $own = pg_order_discount_own($lines);
    $charged = (int) $order_tax - $discount;

    foreach ($lines as $line) {
        $charged += (int) $line['price'] * max(1, (int) $line['quantity']);

        if (empty($line['donation'])) {
            $subtotal += (int) $line['price'] * max(0, (int) $line['quantity']);
        }
    }

    // What a number of a line comes to.
    $worth = function ($line, $count) use ($discount, $subtotal, $own) {
        $sold = max(1, (int) $line['quantity']);
        $base = (int) $line['price'] * $count;
        $tax = (int) round((int) $line['tax_total'] * $count / $sold);

        // A marketplace's line: its own discount, already off its tax.
        if ($own) {
            return $base - (($discount > 0) ? (int) round($line['own_discount'] * $count / $sold) : 0) + $tax;
        }

        $share = (($discount > 0) && ($subtotal > 0) && empty($line['donation'])) ? (int) round($discount * $base / $subtotal) : 0;

        // Never more off than the line: a line below zero takes its share
        // below zero too, and no further down than the line itself.
        $share = ($base < 0) ? max($base, $share) : min($base, $share);

        if (($share !== 0) && ($base !== 0)) {
            $tax = (int) round($tax * ($base - $share) / $base);
        }

        return $base - $share + $tax;
    };

    // What the pieces given back so far come to, $counts of each line.
    $upto = function ($counts) use ($lines, $worth, $charged, $order_tax) {
        $amount = 0;
        $goods = 0;
        $back = 0;
        $whole = true;

        foreach ($lines as $id => $line) {
            if ($counts[$id] > 0) {
                $amount += $worth($line, $counts[$id]);
            }

            if ((int) $line['price'] > 0) {
                $goods += (int) $line['price'] * max(0, (int) $line['quantity']);
                $back += (int) $line['price'] * $counts[$id];
            }

            // A line below zero left out comes back with the goods.
            if (($counts[$id] < max(1, (int) $line['quantity'])) && (((int) $line['price'] >= 0) || ($counts[$id] > 0))) {
                $whole = false;
            }
        }

        if (($back > 0) && ($goods > 0)) {
            foreach ($lines as $id => $line) {
                if (((int) $line['price'] < 0) && ($counts[$id] === 0)) {
                    $amount += (int) round($worth($line, max(1, (int) $line['quantity'])) * $back / $goods);
                }
            }
        }

        // Everything back is what the order charged for it: each line rounds
        // its share of the discount and of the tax, the order rounded once.
        if ($whole && ($order_tax !== null) && (abs($charged - $amount) <= count($lines))) {
            $amount = $charged;
        }

        // A return of credit lines alone gives nothing back, never a refund
        // below zero.
        return max(0, $amount);
    };

    $before = array();
    $after = array();

    foreach ($lines as $id => $line) {
        $sold = max(1, (int) $line['quantity']);
        $before[$id] = min($sold, max(0, (int) ($earlier[$id] ?? 0)));
        $after[$id] = $before[$id] + min($sold - $before[$id], max(0, (int) ($quantities[$id] ?? 0)));
    }

    // Pieces rounded each on its own would come to a cent or two more or
    // less than the order charged once they are all back.
    return max(0, $upto($after) - $upto($before));
}

/**
 * pg_return_refund_estimate() in whole units of the currency. Each line's
 * discount and tax are the whole figures the order charged on it
 * (pg_order_discount_shares(), pg_order_line_charged_taxes()), and the pieces
 * that go back take the difference between what all pieces given back so far
 * come to with them and without them, so the refunds of an order add up to
 * what its goods cost however the pieces are split. Pure.
 *
 * @param array    $lines      as pg_return_refund_estimate() takes them
 * @param array    $quantities order item id => how many go back
 * @param int      $discount   orders.discount, whole
 * @param int      $step       the currency's smallest unit in hundredths, above 1
 * @param int|null $order_tax  orders.tax
 * @param array    $earlier    order item id => how many earlier refunds gave back
 * @return int minor units, never below zero
 */
function pg_return_refund_estimate_whole($lines, $quantities, $discount, $step, $order_tax, $earlier)
{
    $charged = array();

    foreach ($lines as $id => $line) {
        $charged[$id] = array(
            'amount'   => (int) $line['price'] * max(1, (int) $line['quantity']),
            'rate'     => isset($line['tax_rate']) ? $line['tax_rate'] : null,
            'tax'      => (int) $line['tax_total'],
            'donation' => !empty($line['donation']),
        ) + array_intersect_key($line, array('own_discount' => true));
    }

    $taxes = pg_order_line_charged_taxes($charged, $discount, $order_tax, $step);
    $shares = pg_order_discount_shares($discount, $charged, $step);

    // The whole units of a figure that $part of its $whole stand for.
    $upto = function ($figure, $part, $whole) use ($step) {
        return (int) pg_round_to_step((int) round($figure * $part / max(1, $whole)), $step);
    };

    $amount = 0;
    $chosen = array();
    $goods = 0;
    $before = 0;
    $after = 0;

    foreach ($lines as $id => $line) {
        $sold = max(1, (int) $line['quantity']);
        $given = min($sold, max(0, (int) (isset($earlier[$id]) ? $earlier[$id] : 0)));
        $count = min($sold - $given, max(0, (int) (isset($quantities[$id]) ? $quantities[$id] : 0)));
        $extra = $taxes[$id] - $shares[$id];

        if ($count > 0) {
            $chosen[$id] = true;
            $amount += (int) $line['price'] * $count + $upto($extra, $given + $count, $sold) - $upto($extra, $given, $sold);
        }

        if ((int) $line['price'] > 0) {
            $goods += (int) $line['price'] * $sold;
            $before += (int) $line['price'] * $given;
            $after += (int) $line['price'] * ($given + $count);
        }
    }

    // A line below zero left out comes back with the goods.
    if ($after > $before) {
        foreach ($lines as $id => $line) {
            if (((int) $line['price'] < 0) && !isset($chosen[$id]) && empty($earlier[$id])) {
                $worth = $charged[$id]['amount'] - $shares[$id] + $taxes[$id];
                $amount += $upto($worth, $after, $goods) - $upto($worth, $before, $goods);
            }
        }
    }

    return max(0, $amount);
}

/**
 * What the other returns of an order whose refund was made gave back.
 *
 * @param int  $order_id
 * @param int  $return_id  the return left out, 0 for none
 * @param bool $paid       only the returns that paid money or an exchange
 *                         order: another marked refunded with 0 was paid back on the order screen,
 *                         which keeps its own note of the lines
 * @return array order item id => quantity
 */
function pg_return_refunded_quantities($order_id, $return_id, $paid = false)
{
    $given = array();

    if (!pg_returns_ready() || ($paid && !pg_schema_has('order_returns', 'refund_amount'))) {
        return $given;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    foreach ((array) db_items(
        "SELECT order_return_items.order_item_id, SUM(order_return_items.quantity) AS quantity
        FROM order_returns
        JOIN order_return_items ON order_return_items.return_id = order_returns.id
        WHERE (order_returns.order_id = '" . (int) $order_id . "')
            AND (order_returns.id != '" . (int) $return_id . "')
            AND (order_returns.refunded_at > 0)" . ($paid ? " AND NOT " . pg_return_only_recorded_sql() : "") . "
        GROUP BY order_return_items.order_item_id") as $row) {
        $given[(int) $row['order_item_id']] = (int) $row['quantity'];
    }

    return $given;
}

/**
 * Which line of the ERP's refund lines (erp_order_refund_lines()) each order
 * line is.
 *
 * On the order's own lines a goods line carries its order line's id. An
 * invoice made from the order lists the goods first and in the order's line
 * order (erp_order_lines()), so its n-th line is the n-th order line; each
 * pair is checked by product, and an invoice that does not line up (made or
 * changed by hand) gives no map.
 *
 * A line the order did not charge (a recurring line starting after the order
 * day, erp_order_charged_items()) is not among the refund lines; the source
 * names it in left_out and it gets no entry, so the lines that were charged
 * still map. On the order's own lines it is always skipped. On an invoice it
 * is skipped only when the invoice line at its position is not its product:
 * an invoice issued while such lines were still put on it carries the line
 * and keeps mapping it. The invoice source works left_out out from today's
 * order_items rows and gateway setting, not from what the invoice was built
 * from.
 *
 * @param array $items  order item id => product id, in the order's line order
 *                      (lines kept for later left out)
 * @param array $source erp_order_refund_lines(): source, lines (id, product_id),
 *                      left_out (order item ids)
 * @return array|null order item id => refund line id
 */
function pg_return_erp_line_map($items, $source)
{
    if (!is_array($items) || !is_array($source) || !isset($source['lines']) || !is_array($source['lines'])) {
        return null;
    }

    $lines = array_values($source['lines']);
    $map = array();
    $left_out = array();
    $left_out_ids = (isset($source['left_out']) && is_array($source['left_out'])) ? $source['left_out'] : array();

    foreach ($left_out_ids as $left_out_id) {
        $left_out[(int) $left_out_id] = true;
    }

    if ((isset($source['source']) ? $source['source'] : '') === 'order') {
        $ids = array();

        foreach ($lines as $line) {
            $ids[(int) $line['id']] = true;
        }

        foreach ($items as $item_id => $product_id) {
            if (isset($left_out[(int) $item_id])) {
                continue;
            }

            if (!isset($ids[(int) $item_id])) {
                return null;
            }

            $map[(int) $item_id] = (int) $item_id;
        }

        return $map;
    }

    $position = 0;

    foreach ($items as $item_id => $product_id) {
        $matches = isset($lines[$position]) && ((int) $lines[$position]['product_id'] === (int) $product_id);

        // Not on this invoice: the next line is the next charged item's.
        if (!$matches && isset($left_out[(int) $item_id])) {
            continue;
        }

        if (!$matches) {
            return null;
        }

        $map[(int) $item_id] = (int) $lines[$position]['id'];
        $position++;
    }

    return $map;
}

/**
 * Money as plain text, for logs and mails: in the currency the order was
 * charged in when its row is given (a market's order is refunded in that
 * currency, pg_order_money()), else in the site's currency. Store credit is
 * kept in base and is named without the order.
 *
 * @param int        $cents
 * @param array|null $order charged_currency
 * @return string
 */
function pg_return_money_text($cents, $order = null)
{
    if (is_array($order)) {
        return pg_order_money($order, (int) $cents);
    }

    $symbol = defined('BASE_CURRENCY_SYMBOL') ? BASE_CURRENCY_SYMBOL : '';

    return html_entity_decode(strip_tags(pg_format_money((int) $cents / 100, $symbol)), ENT_QUOTES, 'UTF-8');
}

/**
 * Whether a person goes on to the ERP return invoice after a refund: the ERP
 * must be on and they must be allowed to write in it, as the ERP's own gate
 * asks when the form is saved (validate_erp_access()): the accountant's right
 * reads the form and is refused the save, after the money has gone back.
 * The redirect after a refund and the note in the refund window both ask
 * this, so the screen promises the invoice only to whoever can issue it.
 *
 * @param array     $user   validate_user() row (role, manage_erp,
 *                          manage_erp_readonly)
 * @param bool|null $erp_on null reads ERP_ENABLED
 * @return bool
 */
function pg_return_erp_hand_off($user, $erp_on = null)
{
    if ($erp_on === null) {
        $erp_on = defined('ERP_ENABLED') && ERP_ENABLED;
    }

    if (!$erp_on || !is_array($user)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_invoice_kept.php');

    return pg_order_invoice_writer($user);
}

/**
 * Whether a return's refund finds the order still waiting for its payment:
 * only the part already paid can be refunded then, as
 * pg_order_cancel_refund_owed() counts it. An offline payment covers cash on
 * delivery and an order written to an account. What gift cards left short
 * (gift_card_short) is not read: the gift card part is counted from what the
 * cards gave, and a payment that arrived stays refundable. A site without
 * paid_at counts as paid. Pure.
 *
 * @param array $order orders row
 * @return bool
 */
function pg_return_refund_payment_waiting(array $order)
{
    return ((int) $order['total'] > 0) && array_key_exists('paid_at', $order) && pg_order_payment_not_arrived($order);
}

/**
 * The payment money an order still has to give back, in minor units: its
 * total less what was refunded, never below 0, and nothing while the payment
 * has not arrived. Pure.
 *
 * @param int  $total    orders.total
 * @param int  $refunded orders.refunded_amount
 * @param bool $waiting  pg_return_refund_payment_waiting()
 * @return int
 */
function pg_return_refund_payment_left($total, $refunded, $waiting)
{
    return $waiting ? 0 : max(0, (int) $total - max(0, (int) $refunded));
}

/**
 * Whether an order had an invoice that was cancelled in the ERP since. Pure.
 *
 * @param int $order_id
 * @return string SQL
 */
function pg_return_counter_invoice_cancelled_sql($order_id)
{
    return "SELECT COUNT(*) FROM erp_invoices WHERE (order_id = '" . (int) $order_id . "') AND (direction = 'sales') AND (doc_type = 'invoice') AND (status = 'cancelled')";
}

/**
 * Whether the receipts tied to a counter sale say what it took: its invoice
 * was cancelled in the ERP. A sale that never had one, and one paid in full
 * at the till, whose receipt may never have been written, count as paid.
 *
 * @param array $order orders row
 * @return bool
 */
function pg_return_counter_invoice_cancelled(array $order)
{
    if (((int) ($order['erp_invoice_id'] ?? 0) > 0) || ((int) ($order['paid_at'] ?? 0) > 0) || !pg_order_cancel_received_ready()) {
        return false;
    }

    return (int) db_value(pg_return_counter_invoice_cancelled_sql((int) $order['id'])) > 0;
}

/**
 * What a counter sale took, when the books tell it: the receipts settled on
 * its ERP invoice, or tied to the order once that invoice was cancelled. A
 * sale marked Collect later has none yet, and one paid in part only that
 * part, so no more than it can be given back.
 *
 * @param array $order orders row
 * @return int|null minor units; null when nothing records it (no counter
 *                  sale, the ERP off, never an invoice): the sale counts as
 *                  paid
 */
function pg_return_counter_received(array $order)
{
    if (((string) ($order['type'] ?? '') !== 'local') || !defined('ERP_ENABLED') || !ERP_ENABLED
        || (((int) ($order['erp_invoice_id'] ?? 0) <= 0) && !pg_return_counter_invoice_cancelled($order))) {
        return null;
    }

    return pg_return_received($order)['received'];
}

/**
 * What came in for an order by its ERP invoice, in minor units of the order's
 * currency. A remainder the shop closed is no money: it is told apart. Money
 * a return left on the invoice that was put on another one since came for
 * this order all the same, so it is counted, up to what the returns took off.
 * A counter sale without its invoice has the receipts tied to the order.
 *
 * @param array $order orders row
 * @return array received, closed (the remainder), returned (its return
 *               invoices' total)
 */
function pg_return_received(array $order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $order_id = (int) $order['id'];
    $invoice_id = (int) ($order['erp_invoice_id'] ?? 0);

    if (($invoice_id <= 0) && ((string) ($order['type'] ?? '') === 'local')) {
        return array('received' => (int) pg_order_cancel_received($order), 'closed' => 0, 'returned' => 0);
    }

    $settled = pg_order_erp_received($order_id);

    if (($invoice_id <= 0) || ($settled === 0 && !pg_order_erp_received_ready())) {
        return array('received' => 0, 'closed' => 0, 'returned' => 0);
    }

    $closed = (int) db_value("SELECT " . pg_erp_settled_sql("e.invoice_id = '" . $invoice_id . "'
        AND EXISTS (SELECT 1 FROM erp_account_transactions t WHERE t.id = e.account_txn_id AND t.doc_type = 'remainder')"));
    $returned = pg_order_erp_returned($order_id);
    $moved = (($returned > 0) && ($settled < (int) $order['total']) && pg_schema_has('erp_cash_transactions', 'order_id'))
        ? (int) db_value(pg_return_moved_money_sql($order_id, $invoice_id, pg_schema_has('erp_account_transactions', 'held_deposit'))) : 0;

    // The customer's payment in the gift cards' place is counted with theirs.
    $rest = ((int) ($order['paid_at'] ?? 0) === 0) ? pg_order_gift_card_rest($order_id) : 0;

    return array('received' => max(0, $settled - $closed + min($returned, max(0, $moved)) - $rest), 'closed' => $closed, 'returned' => $returned);
}

/**
 * The part of an order's receipts that no longer stands on its invoice: a
 * receipt's amount less what is on this invoice and less what paid another
 * one before the first return, which was never this order's money. A deposit
 * that is to be given back (includes/erp/held_deposit.php) is the order's only
 * for what stands on the invoice. Pure.
 *
 * @param int  $order_id
 * @param int  $invoice_id
 * @param bool $marks      whether the ledger keeps the deposit's mark
 * @return string SQL
 */
function pg_return_moved_money_sql($order_id, $invoice_id, $marks = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

    $order_id = (int) $order_id;
    $invoice_id = (int) $invoice_id;

    return "SELECT COALESCE(SUM(cash.amount - " . pg_erp_settled_sql("(e.account_txn_id = entry.id)
                AND ((e.invoice_id = '" . $invoice_id . "') OR (" . pg_erp_settled_since_sql() . " < (
                    SELECT MIN(back.created_at) FROM erp_invoices back
                    WHERE (back.parent_invoice_id = '" . $invoice_id . "') AND (back.doc_type = 'return') AND (back.status <> 'cancelled'))))") . "), 0)
        FROM erp_cash_transactions cash
        INNER JOIN erp_account_transactions entry ON (entry.doc_type = 'collection') AND (entry.doc_id = cash.id)
        WHERE (cash.direction = 'in') AND (cash.doc_type = 'collection')" . ($marks ? ' AND (entry.held_deposit = 0)' : '') . "
            AND (cash.currency = (SELECT own.currency FROM erp_invoices own WHERE own.id = '" . $invoice_id . "'))
            AND ((cash.order_id = '" . $order_id . "')
                OR ((cash.order_id = 0) AND (" . pg_erp_settled_sql("(e.account_txn_id = entry.id) AND (e.invoice_id = '" . $invoice_id . "')") . " <> 0)))
            AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions undone WHERE (undone.doc_type = 'cancel') AND (undone.doc_id = cash.id))";
}

/**
 * Whether gift cards or store credit are all that came in for an order: they
 * paid a part of it and its payment has not arrived. Pure.
 *
 * @param array $order     orders row
 * @param int   $gift_card what the cards gave, in minor units
 * @return bool
 */
function pg_return_gift_card_alone(array $order, $gift_card)
{
    return ((int) $gift_card > 0) && pg_return_refund_payment_waiting($order);
}

/**
 * What came in for an order that is paid in part, or null when a return of it
 * is not held to that: an order paid in full, one with no receipt in the
 * books (the ERP off, no invoice, a transfer that has not arrived and of
 * which gift cards and store credit paid nothing either), one on
 * the customer's account, whose return invoice is its credit, and a payment
 * that is no transfer. A counter sale is held to it with no receipt too.
 *
 * @param array $order orders row
 * @return array|null pg_return_received()
 */
function pg_return_part_received(array $order)
{
    $counter = pg_return_counter_received($order) !== null;

    if (!defined('ERP_ENABLED') || !ERP_ENABLED || (!$counter && ((int) ($order['erp_invoice_id'] ?? 0) <= 0)) || ((int) $order['total'] <= 0)
        || (!$counter && (((string) $order['payment_method'] !== 'Offline Payment') || ((int) ($order['erp_on_account'] ?? 0) === 1)))) {
        return null;
    }

    $money = pg_return_received($order);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    // What a return paid came in with the order, though no receipt says so.
    $money['received'] += pg_order_return_paid($order);
    // Marked paid, the receipts are that payment and not the part the gift
    // cards left short (pg_order_cod_remainder()).
    $asked = (int) $order['total'] + ((!$counter && ((int) ($order['paid_at'] ?? 0) === 0)) ? pg_order_short_beside_total($order) : 0);

    return (($money['received'] < $asked) && ($counter || ($money['received'] > 0)
        || pg_return_gift_card_alone($order, (int) db_value('SELECT ' . pg_order_gift_card_came_sql("'" . (int) $order['id'] . "'"))))) ? $money : null;
}

/**
 * The most a return of a partly paid order can give back: what was received,
 * less what went back already and less what the goods kept come to. Payment
 * money comes first, then what gift cards and store credit gave. Pure.
 *
 * @param array $order total, refunded_amount, gift_card_short
 * @param array $money pg_return_received(), with gift_card (what gift cards
 *                     and store credit gave) and gift_card_owed (what of it
 *                     has not gone back)
 * @param int   $value what the lines of this return and of the refunded ones
 *                     before it come to, with what return invoices took off
 * @return array remaining (payment money), gift_card_owed (what of it can go
 *               back), gift_card_left (all of it that has not), received (gift
 *               cards included), kept (what the goods kept come to), open
 *               (what the invoice still asks for)
 */
function pg_return_refund_most(array $order, array $money, $value)
{
    $gift_card = max(0, (int) $money['gift_card']);
    $gift_card_owed = max(0, (int) $money['gift_card_owed']);
    $received = max(0, (int) $money['received']);
    $closed = max(0, (int) $money['closed']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $asked = (int) $order['total'] + pg_order_short_beside_total($order);
    $kept = max(0, $asked + $gift_card - $closed - max(0, (int) $value));
    $payment = max(0, $received - max(0, (int) ($order['refunded_amount'] ?? 0)));
    $most = max(0, $payment + $gift_card_owed - $kept);
    $remaining = min($payment, $most);

    return array(
        'remaining'      => $remaining,
        'gift_card_owed' => min($gift_card_owed, $most - $remaining),
        'gift_card_left' => $gift_card_owed,
        'received'       => $received + $gift_card,
        'kept'           => $kept,
        'open'           => max(0, $asked - $closed - $received - max(0, (int) $money['returned'])),
    );
}

/**
 * The sentence for an order still waiting for its payment, or paid in part:
 * on the return's refund card, and the answer to a refund above the part
 * already paid.
 *
 * @param array $plan pg_return_refund_plan()'s; its counter says the order is
 *                    a counter sale, which has no Payment Received button,
 *                    its on_account that it was put on the customer's
 *                    account, where a return invoice is the credit; its
 *                    part names what was received and what is kept
 * @return string plain text
 */
function pg_return_refund_waiting_text($plan = array())
{
    if (!empty($plan['part']) && ((int) $plan['part']['received'] > 0)) {
        $most = (int) $plan['remaining'] + (int) $plan['gift_card_owed'];
        $names = array(pg_return_money_text((int) $plan['part']['received'], $plan['order']), pg_return_money_text((int) $plan['part']['kept'], $plan['order']));

        return (($most > 0)
            ? lang(array('string' => '{var:1} was received for this order, and what the customer keeps of it comes to {var:2}, shipping and fees included: at most {var:3} can be given back.', 'vars' => array_merge($names, array(pg_return_money_text($most, $plan['order'])))))
            : lang(array('string' => '{var:1} was received for this order, and what the customer keeps of it comes to {var:2}, shipping and fees included: there is no money to give back, so enter 0. The return invoice takes the goods off what is owed.', 'vars' => $names)))
            . (((int) $plan['part']['open'] > 0) ? ' ' . lang('If the rest of the payment has arrived, record its receipt first.') : '');
    }

    if (!empty($plan['on_account'])) {
        return ((int) ($plan['erp']['invoice_id'] ?? 0) > 0)
            ? lang(array('string' => 'This order stands on the customer\'s account and is not paid yet, so there is no money to give back: enter 0. The return invoice for {var:1} then takes the goods off the account.', 'vars' => array((string) $plan['erp']['invoice_number'])))
            : lang('This order stands on the customer\'s account and is not paid yet, so there is no money to give back. Issue its invoice first, then enter 0 here: the return invoice takes the goods off the account.');
    }

    // Its invoice was cancelled: there is none to record a receipt on.
    if (!empty($plan['counter']) && isset($plan['part']['invoice_id']) && ((int) $plan['part']['invoice_id'] <= 0)) {
        return lang('No payment is recorded for this counter sale, so there is no money to give back: enter 0.');
    }

    if (!empty($plan['counter'])) {
        return lang('No payment is recorded for this counter sale, so there is no money to give back: enter 0. If the customer has paid, record the receipt on its invoice first.');
    }

    return lang('The payment of this order is not recorded as received, so there is no payment to give back. If the money has arrived, press Payment Received on the order first.');
}

/**
 * The units of a return whose money has not gone back yet. The order screen's
 * refund by lines names units too; only those that cannot be other pieces of
 * the same line are left out, so a line refunded in part keeps its suggestion
 * as long as enough of it is left. Pure.
 *
 * @param array $quantities pg_return_refund_quantities()
 * @param array $sold       order item id => quantity of the line
 * @param array $counts     pg_credit_points_lines_counted(), the return left out
 * @return array order item id => quantity, as $quantities or less
 */
function pg_return_units_open(array $quantities, array $sold, array $counts)
{
    foreach ($quantities as $item_id => $count) {
        if (((int) ($counts[$item_id]['screen'] ?? 0) > 0) && isset($sold[$item_id])) {
            $quantities[$item_id] = min((int) $count,
                max(0, (int) $sold[$item_id] - pg_credit_points_units_taken($sold[$item_id], $counts[$item_id])));
        }
    }

    return $quantities;
}

/**
 * What a refund of a return would be: what is left to give back on the order,
 * whether the payment's driver can give it back, and the amount the goods
 * come to. With the ERP on, the amount is the ERP's own figure for the same
 * lines (erp_order_refund_amount()), and an issued invoice names the lines a
 * return invoice will carry.
 *
 * @param array $return pg_return_load()
 * @return array|null order (id, order_number, status, payment_method,
 *                    charged_currency),
 *                    refunded, remaining (payment money not refunded yet,
 *                    0 while the payment has not arrived), payment_waiting,
 *                    counter (a counter sale), on_account (put on the
 *                    customer's account, with the ERP on),
 *                    gift_card_owed (what gift cards and store credit paid
 *                    that is not given back yet), credit_remaining (the two
 *                    together: what store credit or a recorded refund can
 *                    give back), driver (key, '' when the money cannot be
 *                    sent back from here), driver_label, elsewhere (the
 *                    provider whose keys are gone, ''), estimate (what the
 *                    goods come to, less the parts of a set the buyer kept),
 *                    kept (pg_return_kept_of_return()), exchanged (what of it
 *                    paid the order the return was exchanged into), given
 *                    (what a refund of this return gave back already), rest
 *                    (the estimate less the three), second (bool: the
 *                    refund would be the rest of one that gave less), paid_back (what the
 *                    order's ERP card paid back, taken off remaining for
 *                    such a refund alone), went (what of the
 *                    estimate the order screen's refunds by lines gave back
 *                    already), suggested, part (null, or
 *                    for an order paid in part
 *                    received, kept and open of pg_return_refund_most(),
 *                    with invoice_id), erp (invoice_id, invoice_number,
 *                    quantities); null when the order is gone
 */
function pg_return_refund_plan($return)
{
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'");

    if (!$order) {
        return null;
    }

    // An order a move of the base currency has not reached yet is refunded in
    // the old one, and the plan's amounts name it.
    $order = pg_order_in_move($order);
    $status = (string) $order['status'];
    $refunded = max(0, (int) (isset($order['refunded_amount']) ? $order['refunded_amount'] : 0));
    $waiting = pg_return_refund_payment_waiting($order);
    $counter_received = pg_return_counter_received($order);

    if ($counter_received !== null) {
        $waiting = ((int) $order['total'] > 0) && ($counter_received <= 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    // What a return paid of this order goes back by hand with a return of its
    // lines; what its buyer still owes has not come in.
    $return_paid = pg_order_return_paid($order);
    // Goods credited on a return invoice before the payment were never paid for.
    $total = pg_order_money_asked($order) + $return_paid - pg_order_credited_unpaid($order);
    $remaining = pg_return_refund_payment_left(($counter_received === null) ? $total : min($total, $counter_received), $refunded, $waiting && ($return_paid <= 0));
    // orders.total has the gift card part taken off already: what the cards
    // and store credit gave, less what a return gave back of it, can still
    // come back as store credit or a recorded refund, never through the
    // payment service.
    $gift_card_owed = pg_order_gift_card_owed((int) $order['id']);
    $driver = function_exists('pg_payment_refund_driver') ? pg_payment_refund_driver($order) : '';

    // What this order's returns paid other orders with is not on it any more.
    $away = pg_order_exchanged_away($order);
    list($remaining, $gift_card_owed) = pg_order_money_kept($remaining, $gift_card_owed, $away);

    if ($return_paid > 0) {
        $driver = '';
    }

    // The same conditions the order screen offers its refund on.
    if (($driver !== '') && ((trim((string) $order['transaction_id']) === '') || in_array($status, array('cancelled', 'incomplete'), true) || ($remaining <= 0))) {
        $driver = '';
    }

    $definition = ($driver !== '') ? pg_payment_driver($driver) : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    $quantities = pg_return_refund_quantities($return);
    $kept = pg_return_kept_of_return((int) $order['id'], (int) $return['id']);
    // A set of which nothing came back gives nothing back and stands on no
    // return invoice; the others give what they come to, less their kept parts.
    $figures = pg_return_refund_figures((int) $return['id'], $order, array_diff_key($quantities, $kept['whole']));
    // Parts kept of an earlier return give back the share they took off it.
    $later = pg_return_later_of_return((int) $order['id'], (int) $return['id'], $figures['step']);
    $estimate = $figures['credited'] ?? max(0, $figures['estimate'] - $kept['amount'] + array_sum($kept['whole'])) + $later['amount'];
    // Pieces the order screen's refund by lines gave the money of already: a
    // refund of this return would give it a second time.
    $went = 0;
    $freed = pg_order_return_freed_worth($return);
    $open = ($freed !== null) ? $quantities : pg_return_units_open($quantities, array_column($figures['lines'], 'quantity', 'id'),
        pg_credit_points_lines_counted((int) $order['id'], (int) $return['id']));

    if ($open !== $quantities) {
        $still = pg_return_refund_figures((int) $return['id'], $order, array_filter(array_diff_key($open, $kept['whole'])));
        $went = $estimate - min($estimate, max(0, $still['estimate'] - $kept['amount'] + array_sum($kept['whole'])) + $later['amount']);
    }

    $lines = $figures['lines'];
    $step = $figures['step'];
    $source = $figures['source'];
    $map = $figures['map'];
    $erp = pg_return_later_hand_off($figures, $later['lines']);
    $part = null;

    if (defined('ERP_ENABLED') && ERP_ENABLED) {
        // Paid in part: no more than came in beyond the goods that are kept.
        $money = pg_return_part_received($order);

        if ($money !== null) {
            // What was given back before, the units of refunds by lines too,
            // and of this return what none of those gave.
            $back = pg_credit_points_units_back(pg_credit_points_lines_counted((int) $order['id'], (int) $return['id']));

            foreach ($open as $item_id => $count) {
                $back[$item_id] = ($back[$item_id] ?? 0) + $count;
            }

            // The kept parts of the returned sets are goods the customer keeps.
            $pieces = pg_return_kept_pieces((int) $order['id']);

            foreach (((int) ($return['refunded_at'] ?? 0) > 0) ? array() : pg_return_kept_pieces((int) $order['id'], (int) $return['id']) as $item_id => $own) {
                $pieces[$item_id] = array_merge($pieces[$item_id] ?? array(), $own);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            $value = erp_order_refund_value($source, $map, $back, $pieces);

            if ($value === null) {
                $value = pg_return_refund_estimate($lines, $back, isset($order['discount']) ? (int) $order['discount'] : 0, $step,
                    (int) ($order['tax'] ?? 0), array(), $order['prices_include_tax'] ?? 0);

                foreach ($pieces as $of_line) {
                    $value -= array_sum(array_column($of_line, 'amount'));
                }

                $source = null;
            }

            // The kept parts that came back since are not kept any more.
            $value += pg_return_later_uncredited((int) $order['id'], $source, $step, (int) $return['id']);

            $money += array(
                'gift_card'      => (int) db_value('SELECT ' . pg_order_gift_card_came_sql("'" . (int) $order['id'] . "'")),
                'gift_card_owed' => pg_order_gift_card_owed((int) $order['id']),
            );
            $part = pg_return_refund_most($order, $money, max($value, $money['returned']));
            list($remaining, $gift_card_owed) = pg_order_money_kept($part['remaining'], $part['gift_card_owed'], $away);
            $part = array('invoice_id' => (int) $order['erp_invoice_id']) + $part;
            $waiting = $waiting && ($money['received'] <= 0);
            $driver = ($remaining > 0) ? $driver : '';
            $definition = ($driver !== '') ? $definition : null;
        }
    }

    // The rest of a refund that gave less: what the order's ERP card paid back
    // meanwhile is not on the order any more.
    $given = ((int) ($return['refunded_at'] ?? 0) > 0) ? max(0, (int) ($return['refund_amount'] ?? 0)) : 0;
    $second = ($given > 0) && !pg_return_exchange_freed($return);
    $paid_back = 0;

    if ($second) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
        $left = pg_order_refund_left($order, $remaining);
        $remaining = $left['left'];
        $paid_back = $left['paid_back'];
        $driver = ($remaining > 0) ? $driver : '';
        $definition = ($driver !== '') ? $definition : null;
    }

    // A first refund through the payment service gives no more than that
    // either. One recorded here sends nothing: a payment by hand written
    // before it is its counterpart.
    $service_left = $remaining;
    $paid_by_hand = $second ? $paid_back : null;
    // Store credit gives no more than that whoever took the payment: no
    // payment by hand can be its record.
    $credit_left = $remaining;
    $credit_by_hand = $paid_back;

    if (!$second) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_paid_back.php');
        $left = pg_order_refund_left($order, $remaining);
        $credit_left = $left['left'];
        $credit_by_hand = $left['paid_back'];
    }

    if (!$second && ($driver !== '')) {
        $service_left = $credit_left;
        $paid_by_hand = $credit_by_hand;
    }

    // What the order it was exchanged into took of the return's worth, and
    // what an earlier refund of it gave already.
    $exchanged = pg_order_return_paid_now((int) ($return['exchange_order_id'] ?? 0));
    $went = ($freed !== null) ? max(0, (int) $estimate - $freed - $given) : $went;
    $rest = max(0, (int) $estimate - $went - $exchanged - $given);

    if ($second) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
        $rest = pg_return_rest_counted($rest, count($quantities), $step);

        // A document that may be this return's: no other is offered.
        if (((int) $erp['invoice_id'] > 0) && is_array($source) && (pg_return_invoice_found($return, $source)['state'] !== 'none')) {
            $erp = array('invoice_id' => 0, 'invoice_number' => '', 'quantities' => array());
        }
    }

    return array(
        'order'        => array(
            'id'             => (int) $order['id'],
            'order_number'   => ((string) $order['order_number'] !== '') ? (string) $order['order_number'] : (string) (int) $order['id'],
            'status'         => $status,
            'payment_method' => (string) $order['payment_method'],
            // What the refund's amounts are named in (pg_return_money_text()).
            'charged_currency' => isset($order['charged_currency']) ? (string) $order['charged_currency'] : '',
        ),
        'refunded'     => $refunded,
        'remaining'        => $remaining,
        'payment_waiting'  => $waiting,
        'counter'          => ((string) ($order['type'] ?? '') === 'local'),
        'on_account'       => ((int) ($order['erp_on_account'] ?? 0) === 1) && defined('ERP_ENABLED') && ERP_ENABLED,
        'gift_card_owed'   => $gift_card_owed,
        'credit_remaining' => $remaining + $gift_card_owed,
        'driver'           => $driver,
        'driver_label'     => is_array($definition) ? (string) $definition['label'] : '',
        // The provider that took the payment, when the store has no keys for it.
        'elsewhere'        => pg_payment_provider_without_keys($order),
        'estimate'         => $estimate,
        // What the parts the buyer kept take off it, already taken off.
        'kept'             => $kept,
        'exchanged'        => $exchanged,
        'given'            => $given,
        'went'             => $went,
        // What the return is still worth, whatever is left on the order.
        'rest'             => $rest,
        'second'           => $second,
        'paid_back'        => $paid_back,
        // The most the payment service can give back, and what the order's
        // ERP card paid back beyond the refunds the order counts (null where
        // no refund through a service asks it).
        'service_left'     => $service_left,
        'paid_by_hand'     => $paid_by_hand,
        // The payment money store credit can give back, and what the order's
        // ERP card paid back, of any order.
        'credit_left'      => $credit_left,
        'credit_by_hand'   => $credit_by_hand,
        // The form opens on the driver when there is one, which can give
        // back payment money alone, unless nothing is left for it to give.
        'suggested'        => min($rest, (($driver !== '') && ($service_left > 0)) ? $service_left : $remaining + $gift_card_owed),
        'part'             => $part,
        'erp'          => $erp,
    );
}

/**
 * The customer account a return's store credit goes to: the order's buyer. A
 * counter sale's orders.user_id is the operator who rang it up, never the
 * buyer (pg_order_rights_user_id()).
 *
 * @param int $order_id
 * @return int 0 for a guest, a walk-in customer or an order that is gone
 */
function pg_return_customer_id($order_id)
{
    $order = db_item("SELECT id, type, user_id, contact_id FROM orders WHERE id = '" . (int) $order_id . "'");

    return is_array($order) ? pg_order_rights_user_id($order) : 0;
}

/**
 * Can a return of an order in this status be refunded: only while the order
 * is complete or exported, the statuses a return is created on
 * (pg_return_create_check()). A cancelled order's money goes back with the
 * cancellation (the payment's void, pg_order_cancel_refund_owed()), and
 * orders.refunded_amount does not show it: a refund of its return would pay
 * the same money a second time.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_return_refund_order_open($status)
{
    return in_array((string) $status, array('complete', 'exported'), true);
}

/**
 * What the Payment Refund card's button and its two questions say of a way to
 * give the money back: through the payment service, given another way and only
 * recorded here, or as store credit. Pure.
 *
 * @param string $method driver, credit, or anything else for manual
 * @return array button, question, and again: the title of the question asked
 *               when part of the money already pays another invoice
 */
function pg_return_refund_words($method)
{
    if ($method === 'driver') {
        return array(
            'button'   => lang('Refund the Money'),
            'question' => lang('The refund will be made and the return marked as refunded.'),
            'again'    => lang('Refund it all the same?'),
        );
    }

    if ($method === 'credit') {
        return array(
            'button'   => lang('Refund as store credit'),
            'question' => lang('The store credit will be given now and the return marked as refunded. The customer can spend it at once.'),
            'again'    => lang('Refund as store credit all the same?'),
        );
    }

    return array(
        'button'   => lang('Record the refund'),
        'question' => lang('This only records that you processed the refund; it does not move any money.'),
        'again'    => lang('Record the refund all the same?'),
    );
}

/**
 * The Payment Refund card's button. With several ways it is drawn with words
 * that are true of each, and its script puts the picked way's in their place;
 * the panel's dialog reads them when the button is pressed. Pure.
 *
 * @param array  $methods the ways the card offers
 * @param string $picked  the way drawn as chosen
 * @param string $warning what the question of a refund through the payment
 *                        service says first (pg_return_service_warning())
 * @return string HTML
 */
function pg_return_refund_button_html(array $methods, $picked, $warning = '')
{
    $words = array();

    foreach ($methods as $method) {
        $words[$method] = pg_return_refund_words($method);

        if (($method === 'driver') && ((string) $warning !== '')) {
            $words[$method]['question'] = $warning . ' ' . $words[$method]['question'];
        }
    }

    $several = (count($words) > 1);

    return '
                        <button type="submit" name="action" value="refund" id="refund_button" class="pg-button pg-button-fill mt-5" data-confirm-content="' . h($words[$picked]['question']) . '"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i><span>' . h($several ? lang('Payment Refund') : $words[$picked]['button']) . '</span></button>' . ($several ? '
                        <script>
                            (function () {
                                var words = ' . json_encode($words, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';
                                var button = document.getElementById("refund_button");
                                var say = function () {
                                    var way = words[button.form.querySelector("[name=refund_method]:checked").value];
                                    button.querySelector("span").textContent = way.button;
                                    button.setAttribute("data-confirm-content", way.question);
                                };

                                button.form.addEventListener("change", say);
                                say();
                            })();
                        </script>' : '');
}

/**
 * How a refund of a return splits between payment money and the gift card
 * part (what gift cards and store credit paid). A payment service ('driver')
 * gives back at most the payment money left; store credit and a recorded
 * refund ('credit', 'manual') also give back the gift card part still owed,
 * payment money first. Pure.
 *
 * @param string $method         driver, credit or manual (anything else is
 *                               held to the payment money, as a driver)
 * @param int    $amount         minor units
 * @param int    $remaining      payment money not refunded yet
 * @param int    $gift_card_owed gift card part not given back yet
 * @return array|null payment, gift_card (minor units); null when the amount
 *                    is below 0 or above what the method can give back
 */
function pg_return_refund_split($method, $amount, $remaining, $gift_card_owed)
{
    $amount = (int) $amount;
    $remaining = max(0, (int) $remaining);
    $owed = in_array((string) $method, array('credit', 'manual'), true) ? max(0, (int) $gift_card_owed) : 0;

    if (($amount < 0) || ($amount > $remaining + $owed)) {
        return null;
    }

    $payment = min($amount, $remaining);

    return array('payment' => $payment, 'gift_card' => $amount - $payment);
}

/**
 * Whether a refund gives back the last of an order's money: all the payment
 * money left and all of the gift card part still owed, so shipping or a fee
 * the shop keeps leaves the order open, and so do goods kept of an order paid
 * in part, whose price stays out of what is left. Never while the payment has not
 * arrived: the plan shows none of it as left then, and the sale stands. A
 * refund of 0 gives nothing back and completes nothing. Pure.
 *
 * @param array $plan  pg_return_refund_plan(), read before the refund:
 *                     remaining, gift_card_owed, payment_waiting, part
 * @param array $split pg_return_refund_split() of the refund
 * @return bool
 */
function pg_return_refund_completes_order($plan, $split)
{
    $given = (int) $split['payment'] + (int) $split['gift_card'];

    return empty($plan['payment_waiting'])
        && empty($plan['part']['kept'])
        && ($given > 0)
        && ($given >= (int) $plan['remaining'] + (int) $plan['gift_card_owed']);
}

/**
 * The site log line of the commissions voided by a refund that gave an order
 * back in full.
 *
 * @param string $order_number
 * @param int    $voided  commissions set to ineligible
 * @param int    $stopped recurring commission profiles stopped
 * @return string '' when nothing changed
 */
function pg_return_commission_line($order_number, $voided, $stopped)
{
    $voided = max(0, (int) $voided);
    $stopped = max(0, (int) $stopped);

    if (($voided === 0) && ($stopped === 0)) {
        return '';
    }

    return pg_log_lang(array(
        'string' => 'Order #{var:1} given back in full: {var:2} affiliate commission(s) set to Ineligible, {var:3} recurring commission profile(s) stopped.',
        'vars'   => array((string) $order_number, $voided, $stopped)));
}

/**
 * Gives the money of a received return back and marks it refunded, or of an
 * approved one whose goods are not wanted (pg_return_can_refund()).
 *
 * Through the payment's driver ('driver': the one that took the order's
 * payment, pg_payment_refund_driver()), or as a record of a refund made
 * another way ('manual': a bank transfer, cash; 0 when the money already went
 * back from the order screen). The return is marked refunded before the
 * driver is asked, under the order's lock, so a second click or a second
 * person cannot pay it twice; a refusal puts it back. An unclear answer (no
 * answer in time, one that cannot be read: the money may have gone back)
 * does not: the return stays refunded, unconfirmed, and its attempt holds
 * back every other refund of the order until it is settled
 * (includes/fn/order_refund_attempts.php); the money and what follows it are
 * booked then, or the return goes back. What was paid back is added to the order's refunded amount with an
 * order_refunds row; the order's status and totals stay as they are (a
 * return is not a cancellation). Store credit and a recorded refund may go
 * beyond the payment money up to the gift card part still owed
 * (pg_return_refund_split()): that part is a second order_refunds row of
 * type return_gift_card and adds nothing to the refunded amount, which is
 * payment money alone.
 * Through the payment service no more goes back than is left once the money
 * the order's ERP card paid back is taken off (pg_return_service_refusal()),
 * nor as store credit, beside the gift card part (pg_return_credit_refusal()).
 * The refund that gives back the last of the order's money also voids its
 * affiliate commissions, as a cancellation does
 * (pg_return_refund_completes_order(), pg_order_cancel_commissions()).
 * A return whose refund gave back less than its goods are worth is refunded
 * again for the rest (pg_return_rest_open()): only the money is booked, what
 * the lines gave went back the first time.
 *
 * The caller has checked the person's commerce rights.
 *
 * @param int   $return_id
 * @param array $options amount (minor units), method (driver, manual or credit),
 *                       reference (of a manual refund), log_user (the name
 *                       the activity log lines carry; '' is the signed-in
 *                       person, as on the panel), refunded_was (the
 *                       order's refunded amount the screen showed: the
 *                       refund is refused when it moved; left out, nothing
 *                       is compared), money_elsewhere (the confirmation that
 *                       money of this refund already pays another invoice:
 *                       true, or the amount the screen asked about,
 *                       pg_refund_elsewhere_asks()), notify (false: the
 *                       customer is not mailed; left out, they are),
 *                       money_to_buyer (of a manual refund, false: the mail
 *                       names no amount; left out, as
 *                       pg_return_refund_to_buyer() has it), put_stock_back
 *                       (false: the units that had not left the shop are not
 *                       put back into stock; left out, they are)
 * @param int   $user_id
 * @return array ok, error, code (why it was refused: not_installed,
 *               not_found, busy, not_received, order_cancelled (the
 *               order is no longer complete or exported), no_driver, amount,
 *               amount_exceeds, changed, refused, unclear, no_customer
 *               (no account for store credit), credit (no card written),
 *               money_elsewhere (part of it pays another invoice and nobody
 *               confirmed: 'elsewhere' holds pg_refund_elsewhere()),
 *               refund_unclear (an attempt of the order waits for a clear
 *               answer: 'attempt' is its id), not_written; '' when ok),
 *               amount (what went back, less than was asked for when the
 *               payment service gave less), amount_text (the amount in the
 *               order's currency, when ok), short (then the sentence about
 *               the rest, else '', when ok), method, mailed (null when notify was false),
 *               erp (pg_return_refund_plan()'s),
 *               unclear (the driver's answer did not say; ok is false),
 *               credit (what the store credit card holds, minor units),
 *               stock_put_back (units, when ok), gone (when ok: what is said of
 *               units that left after staff said they never did, or '')
 */
function pg_return_refund($return_id, $options, $user_id = 0)
{
    $fail = function ($error, $code) {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'amount' => 0, 'method' => '', 'mailed' => false, 'erp' => null, 'unclear' => false);
    };
    $log_user = (is_array($options) && isset($options['log_user'])) ? (string) $options['log_user'] : '';

    if (!pg_returns_ready() || !pg_schema_has('order_refunds', 'notes') || !pg_schema_has('orders', 'refunded_amount')) {
        return $fail(lang('Returns are not installed yet: the database has to be updated first.'), 'not_installed');
    }

    $return = pg_return_load($return_id);

    if (!$return) {
        return $fail(lang('The return could not be found.'), 'not_found');
    }

    $options = is_array($options) ? $options : array();
    $method = (isset($options['method']) && in_array($options['method'], array('driver', 'credit'), true)) ? (string) $options['method'] : 'manual';
    $amount = isset($options['amount']) ? (int) $options['amount'] : -1;
    list($lock, $payment_lock) = pg_return_refund_lock_names($return['order_id']);
    $erp_lock = 0;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('Another return is being saved for this order. Try again in a moment.'), 'busy');
    }

    // The order screen's refund and a store credit refund write
    // refunded_amount under the payment refund lock: waiting for it here
    // means the money left read below already counts them, and none of them
    // passes its own check while this refund is under way.
    if (!pg_payment_refund_locks_take(array($payment_lock), pg_payment_refund_lock_wait())) {
        pg_payment_refund_locks_release(array($lock));

        return $fail(lang('A refund is being sent for this order. Try again in a moment.'), 'busy');
    }

    $unlock_rights = function () {};
    $release = function () use ($lock, $payment_lock, $return, &$erp_lock, &$unlock_rights) {
        $unlock_rights();

        if ($erp_lock === 1) {
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            erp_order_invoice_lock((int) $return['order_id'], false);
        }

        pg_payment_refund_locks_release(array($lock, $payment_lock));
    };

    // Read again under the locks: what the page showed may be gone, and the
    // money left is read by pg_return_refund_plan() below.
    $return = pg_return_load($return['id']);

    if (!$return || !pg_return_can_refund($return)) {
        $release();

        return $fail(pg_return_not_refundable_text((array) $return), 'not_received');
    }

    // A refused refund puts the return back where it was.
    $status_before = (string) $return['status'];

    $plan = pg_return_refund_plan($return);

    if ($plan === null) {
        $release();

        return $fail(lang('The order could not be found.'), 'not_found');
    }

    if (!pg_return_refund_order_open($plan['order']['status'])) {
        $release();

        return $fail(lang('The order was cancelled: its money goes back with the cancellation, not with the return.'), 'order_cancelled');
    }

    // An attempt nobody knows the end of may have sent this money already,
    // whichever way it would go back now. An amount of 0 gives nothing.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    $held = ($amount !== 0) ? pg_refund_attempt_open((int) $return['order_id']) : null;

    if ($held !== null) {
        $release();

        return array('attempt' => (int) $held['id']) + $fail(pg_refund_attempt_held_text($plan['order'], $held), 'refund_unclear');
    }

    if (($method === 'driver') && ($plan['driver'] === '')) {
        $release();

        return $fail(lang('The payment of this order cannot be refunded from here. Refund it another way and record it.'), 'no_driver');
    }

    $customer_id = pg_return_customer_id($return['order_id']);

    if (($method === 'credit') && !pg_credit_refund_possible($customer_id)) {
        $release();

        return $fail(lang('This order has no customer account to give store credit to.'), 'no_customer');
    }

    // Store credit is kept in the base currency, at the order's own rate;
    // an order in another currency without a known rate gives none.
    $credit_rate = pg_order_card_rate_for((int) $return['order_id']);

    if (($method === 'credit') && ($credit_rate === null)) {
        $release();

        return $fail(pg_credit_refund_rate_error(), 'credit_rate');
    }

    // The screen offered its amount from the refunded total it showed. An
    // amount of 0 gives nothing back, so it only marks the return.
    $moved_error = ($amount > 0)
        ? pg_order_refund_moved_error($options['refunded_was'] ?? null, array('refunded_amount' => $plan['refunded']) + $plan['order'])
        : '';

    if ($moved_error !== '') {
        $release();

        return $fail($moved_error, 'changed');
    }

    if (($amount < 0) || ((($method !== 'manual') || !empty($plan['second'])) && ($amount === 0))) {
        $release();

        return $fail(lang('The refund amount must be greater than 0.'), 'amount');
    }

    $refusal = pg_return_refund_fraction_refusal($plan, $amount);

    if ($refusal !== '') {
        $release();

        return $fail($refusal, 'amount');
    }

    // What paid the exchange order, or went back already, is not given twice.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
    $refusal = pg_return_rest_refusal($plan, $amount, $method);

    if ($refusal !== '') {
        $release();

        return $fail($refusal, 'amount_exceeds');
    }

    // What is left for this way of giving it back.
    $by_method = pg_return_refund_plan_for($plan, $method);

    $split = pg_return_refund_split($method, $amount, $by_method['remaining'], $plan['gift_card_owed']);

    if ($split === null) {
        $release();

        // A payment service cannot give back what gift cards or store credit
        // paid: say so when the amount would fit as store credit.
        if (($method === 'driver') && ($amount <= (int) $by_method['credit_remaining'])) {
            return $fail(lang(array('string' => 'The payment service can give back at most {var:1}; the rest was paid with gift cards or store credit. Give it as store credit or record it.', 'vars' => array(pg_return_money_text((int) $by_method['remaining'], $plan['order'])))), 'amount_exceeds');
        }

        return $fail(($plan['payment_waiting'] || ($plan['part'] !== null)) ? pg_return_refund_waiting_text($plan) : lang('The refund amount exceeds the remaining refundable amount.'), 'amount_exceeds');
    }

    // Money a return freed can pay a later invoice by now: given back as
    // well, it would be used twice.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $elsewhere = pg_refund_elsewhere((int) $return['order_id'], (int) $split['payment']);

    if (pg_refund_elsewhere_asks($elsewhere, $options['money_elsewhere'] ?? null)) {
        $release();

        return array('elsewhere' => $elsewhere) + $fail(pg_refund_elsewhere_text($elsewhere), 'money_elsewhere');
    }

    // With the ERP on, store credit goes on the customer's account as well.
    // The order's invoicing lock is held until the refund is written: an
    // invoice written meanwhile is either found below or finds the refund.
    $erp_on = ($method === 'credit') && defined('ERP_ENABLED') && ERP_ENABLED;

    if ($erp_on) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        $erp_lock = erp_order_invoice_lock((int) $return['order_id']);

        if ($erp_lock === 0) {
            $release();

            return $fail(erp_notice_text(erp_notice_key('order_busy')), 'busy');
        }
    }

    $before = db_item("SELECT * FROM order_returns WHERE id = '" . (int) $return['id'] . "'");
    // A return whose exchange order was cancelled, or whose refund gave less
    // than its goods are worth, is refunded for the rest: it stands as
    // refunded already, and its goods were counted back then.
    $second = !empty($plan['second']);
    $freed = $second || pg_return_exchange_freed($return);
    $given = $freed ? (int) ($before['refund_amount'] ?? 0) : 0;
    $moved = array('ok' => true, 'error' => '', 'return' => $return);
    $never_left = array();
    $gone = '';

    // A cancellation at this moment finds the return either not marked yet,
    // or with its refund written down or booked.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $unlock_rights = pg_order_rights_lock((int) $return['order_id']);

    // One that held the lock until now took everything back, this return's
    // units with it, and no money was asked for yet.
    if (!pg_return_refund_order_open(db_value("SELECT status FROM orders WHERE id = '" . (int) $return['order_id'] . "'"))) {
        $release();

        return $fail(lang('The order was cancelled: its money goes back with the cancellation, not with the return.'), 'order_cancelled');
    }

    if (!$freed) {
        // Counted before the return itself counts as refunded.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
        $unsent = pg_return_unsent_count($return);
        $never_left = pg_return_never_left_lines($return);
        $gone = pg_return_never_left_gone_text($return, $unsent);
        $moved = pg_return_move($return['id'], 'refunded', array('by' => 'staff', 'user_id' => (int) $user_id));
    }

    if (!$moved['ok']) {
        $release();

        return $fail($moved['error'], 'changed');
    }

    if (!$freed) {
        pg_return_unsent_keep($return['id'], $unsent);
    }

    // The first money that goes back settles which kept units it is for.
    if (!$freed || ($given <= 0)) {
        pg_return_later_paid_keep($return['id']);
    }

    $reference = pg_return_text(isset($options['reference']) ? $options['reference'] : '', 255);
    $unclear = null;
    $kept = pg_schema_has('order_returns', 'refund_method');
    $credit = 0;

    $unmove = function () use ($return, $status_before, $freed, $never_left) {
        if ($freed) {
            return;
        }

        db("UPDATE order_returns SET status = '" . e($status_before) . "', refunded_at = 0" . pg_return_touch_sql() . "
            WHERE (id = '" . (int) $return['id'] . "') AND (status = 'refunded')");
        pg_return_unsent_clear($return['id'], $never_left);
        pg_return_later_paid_clear($return['id']);
    };

    if ($method === 'credit') {
        // The account's entries come first and are committed with the card
        // and the refund rows: books that refuse them leave no card behind.
        if ($erp_on) {
            $erp_invoice_id = erp_invoice_for_order((int) $return['order_id']);
            $erp_account_id = ($erp_invoice_id > 0) ? (int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $erp_invoice_id . "' LIMIT 1") : 0;

            // The account is locked before the transaction's first plain
            // read, which fixes what the later ones see: a receipt committed
            // during the wait has to be counted.
            if (!erp_tx_begin() || (($erp_invoice_id > 0) && (!erp_lock_rows('erp_accounts', array($erp_account_id)) || !erp_store_credit_given(array(
                'invoice_id' => $erp_invoice_id,
                'order_id'   => (int) $return['order_id'],
                'gift_card'  => $split['gift_card'],
                'payment'    => $split['payment'],
                'created_by' => (int) $user_id,
            ))))) {
                $erp_error = erp_db_error();
                erp_tx_rollback();
                $unmove();
                $release();

                return $fail(trim(lang('The store credit could not be written.') . ' ' . $erp_error), 'credit');
            }
        }

        // The card is the refund: its id is the reference, the bonus is on
        // the card only and only on its payment money part, never on what
        // gift cards or store credit paid. No card written puts the return
        // back to received.
        $issued = pg_credit_refund_issue($customer_id, $amount,
            pg_credit_refund_reason($plan['order']['order_number'], (int) $return['id']), (int) $user_id,
            $split['payment'], $credit_rate, pg_order_money_step((int) $return['order_id']));

        if ($issued['card_id'] <= 0) {
            if ($erp_on) {
                erp_tx_rollback();
            }

            $unmove();
            $release();

            return $fail(lang('The store credit could not be written.'), 'credit');
        }

        $reference = (string) $issued['card_id'];
        $credit = $issued['credit'];
    }

    $attempt = null;
    $asked = $amount;

    if ($method === 'driver') {
        // A driver refund keeps only the service's own id of the refund: the
        // form's reference belongs to a refund made another way.
        $reference = '';

        // Written down before the service is asked. The return names the lines.
        if (pg_refund_attempts_ready()) {
            $attempt = pg_refund_attempt_start($plan['order'], $plan['driver'], $amount, 'return', (int) $user_id,
                array('tell' => !empty($options['notify'] ?? true), 'put_stock_back' => $options['put_stock_back'] ?? null, 'never_left' => $never_left, 'freed' => $freed ? pg_return_refund_stood((array) $before, $second) : array(), 'ceiling' => true),
                array('return_id' => (int) $return['id']));

            if ($attempt === null) {
                $unmove();
                $release();

                return $fail(pg_refund_attempt_unwritten_text(), 'not_written');
            }
        }

        // Nobody waits for the service's answer.
        $unlock_rights();

        // While the service is asked, the return reads as a driver refund of
        // this amount that is not confirmed yet: a reader in between, or a
        // request that dies during the call, sees an unclear refund rather
        // than a clear one of 0. The answer below overwrites it.
        if ($kept) {
            db("UPDATE order_returns
                SET refund_amount = '" . ($given + (int) $amount) . "',
                    refund_method = 'driver',
                    refund_reference = '',
                    refund_unclear = 1" . pg_return_touch_sql() . "
                WHERE (id = '" . (int) $return['id'] . "') AND (refunded_at > 0)");
        }

        $order_row = db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'");
        $order_lines = db_items(
            "SELECT * FROM order_items
            WHERE (order_id = '" . (int) $return['order_id'] . "') AND (saved_for_later = 0)
            ORDER BY id ASC");

        $answer = pg_payment_call($plan['driver'], 'refund', array(pg_refund_attempt_order($order_row, $attempt), $amount, $order_lines));

        foreach ($answer['log'] as $line) {
            log_activity($line, $log_user);
        }

        list($service_words, $service_detail) = pg_return_refund_service_words($answer);

        if (!$answer['success'] && $answer['unclear'] && is_array($attempt)) {
            // The return stays refunded and unconfirmed. Nothing is booked,
            // mailed or announced before the attempt is settled.
            pg_refund_attempt_unclear($attempt, $answer, $plan['order'], $log_user);
            $release();

            return array('unclear' => true, 'attempt' => (int) $attempt['id'], 'amount' => $amount, 'method' => $method)
                + $fail(pg_return_refund_waits_text($plan['order'], $amount, $plan['driver_label'], $service_words), 'unclear');
        }

        if (!$answer['success'] && $answer['unclear']) {
            // A site whose upgrade has not run yet keeps no attempts: the
            // money is booked unconfirmed, so a second click does not send a
            // second refund.
            $unclear = pg_return_refund_unclear_lines($return['id'], $plan['order'], $amount, $plan['driver_label'], $service_words, $service_detail);

            log_activity($unclear['log'], $log_user);
        } elseif (!$answer['success']) {
            // A cancellation under way takes its steps first.
            $unlock_rights = pg_order_rights_lock((int) $return['order_id']);

            db($freed ? "UPDATE order_returns SET refund_amount = '" . $given . "', refund_method = '" . e($before['refund_method']) . "',
                    refund_reference = '" . e($before['refund_reference']) . "', refund_unclear = 0" . pg_return_touch_sql() . "
                WHERE (id = '" . (int) $return['id'] . "') AND (refunded_at > 0)"
                : "UPDATE order_returns SET status = '" . e($status_before) . "', refunded_at = 0"
                . ($kept ? ", refund_amount = 0, refund_method = '', refund_reference = '', refund_unclear = 0" : "") . pg_return_touch_sql() . "
                WHERE (id = '" . (int) $return['id'] . "') AND (status = 'refunded')");

            if (!$freed) {
                pg_return_unsent_clear($return['id'], $never_left);
                pg_return_later_paid_clear($return['id']);

                // An order cancelled while the service was asked.
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points_undone.php');
                pg_credit_points_return_undone($order_row, $return['id']);
            }

            if (is_array($attempt)) {
                pg_refund_attempt_close($attempt, 'refused', array('message' => pg_refund_attempt_words($answer)));
            }

            $release();

            log_activity(pg_return_refund_refused_line($return['id'], $plan['order'], $amount, $plan['driver_label'], ($service_detail !== '') ? $service_detail : (string) $answer['error'], $status_before === 'approved'), $log_user);

            return $fail(((string) $answer['error'] !== '') ? (string) $answer['error'] : lang('The refund could not be made.'), 'refused');
        } else {
            $reference = pg_return_text((string) $answer['refund_reference'], 255);

            // The money that went back is what is booked and told; the rest
            // of what was asked for stays on the order.
            $amount = pg_order_refund_given($asked, $answer['amount'] ?? null, pg_order_money_step((int) $return['order_id']));

            if ($amount < $asked) {
                $split = pg_return_refund_split($method, $amount, $by_method['remaining'], $plan['gift_card_owed']);
                $elsewhere = pg_refund_elsewhere((int) $return['order_id'], (int) $split['payment']);
            }

            if (is_array($attempt)) {
                $attempt = pg_refund_attempt_given($attempt, $amount);
            }
        }
    }

    return pg_return_refund_book(array(
        'return'    => $return,
        'moved'     => $moved['return'],
        'before'    => $before,
        'plan'      => $by_method,
        'split'     => $split,
        'amount'    => $amount,
        'asked'     => $asked,
        'freed'     => $freed,
        'second'    => $second,
        'given'     => $given,
        'method'    => $method,
        'reference' => $reference,
        'credit'    => $credit,
        'unclear'   => $unclear,
        'attempt'   => $attempt,
        'how'       => array('by' => '', 'user_id' => 0, 'message' => ''),
        'erp_on'    => $erp_on,
        'unmove'    => $unmove,
        'gone'      => $gone,
        'release'   => $release,
        'elsewhere' => $elsewhere,
        'options'   => $options,
        'user_id'   => (int) $user_id,
        'log_user'  => $log_user,
    ));
}

/**
 * What a return's earlier refund wrote on it, for an attempt to give back the
 * rest: put back when that one did not go out. Pure.
 *
 * @param array $row    an order_returns row, before the new refund
 * @param bool  $second the new refund is the rest of one that gave less
 * @return array given (minor units), method, reference, second
 */
function pg_return_refund_stood(array $row, $second = false)
{
    return array(
        'given'     => max(0, (int) ($row['refund_amount'] ?? 0)),
        'method'    => (string) ($row['refund_method'] ?? ''),
        'reference' => (string) ($row['refund_reference'] ?? ''),
        'second'    => (bool) $second,
    );
}

/**
 * Books the refund of a return that is marked refunded, once its money is
 * back or recorded: the order's refunded amount and its rows, what the
 * returned lines gave, the return's own record, the event and the e-mail.
 * Under the locks of pg_return_refund(), which it lets go before it announces
 * and mails.
 *
 * @param array $c what pg_return_refund() worked out: return (as read before
 *                 it moved), moved (after), before (the row, for the audit
 *                 trail), plan, split, amount, asked (what the payment
 *                 service was asked for; left out, the amount), freed (it was
 *                 refunded before: its exchange order was cancelled since, or
 *                 it gave less than its goods are worth), second (bool: the
 *                 latter), given (what that refund gave), method, reference, credit,
 *                 unclear (pg_return_refund_unclear_lines() or null), attempt
 *                 (its row or null), how (pg_order_refund_book()'s), erp_on,
 *                 unmove, gone (pg_return_never_left_gone_text()), release,
 *                 elsewhere, options (pg_return_refund()'s),
 *                 user_id, log_user
 * @return array as pg_return_refund()
 */
function pg_return_refund_book(array $c)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

    $return = $c['return'];
    $plan = $c['plan'];
    $split = $c['split'];
    $amount = (int) $c['amount'];
    $freed = !empty($c['freed']);
    $second = !empty($c['second']);
    $given = (int) ($c['given'] ?? 0);
    $method = $c['method'];
    $reference = $c['reference'];
    $credit = $c['credit'];
    $unclear = $c['unclear'];
    $attempt = $c['attempt'];
    $erp_on = $c['erp_on'];
    $unmove = $c['unmove'];
    $log_user = $c['log_user'];
    $user_id = (int) $c['user_id'];
    $kept = pg_schema_has('order_returns', 'refund_method');
    $fail = function ($error, $code) {
        return array('ok' => false, 'error' => $error, 'code' => $code, 'amount' => 0, 'method' => '', 'mailed' => false, 'erp' => null, 'unclear' => false);
    };

    // Whether the order stands is read under the lock of its access: a
    // cancellation that came first took what these lines gave.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_rights_waiting.php');
    $unlock_rights = pg_order_rights_lock((int) $return['order_id']);
    $release = function () use ($c, $unlock_rights) {
        $unlock_rights();
        call_user_func($c['release']);
    };
    $rights_stay = ((string) db_value("SELECT status FROM orders WHERE id = '" . (int) $return['order_id'] . "'") !== 'cancelled');

    // Payment money grows refunded_amount and keeps the method's row; the
    // gift card part is its own row of type return_gift_card, which
    // pg_order_gift_card_owed() subtracts, so a later cancellation or return
    // does not give it a second time.
    $refund_note = 'Return request #' . (int) $return['id'] . (($unclear !== null) ? ' (unconfirmed: no clear answer from ' . $plan['driver_label'] . ')' : '');
    $refund_rows = array(
        array($split['payment'], ($method === 'driver') ? 'return' : (($method === 'credit') ? 'return_credit' : 'return_manual')),
        array($split['gift_card'], 'return_gift_card'),
    );

    // With an attempt the money, its row and the attempt's end are one write.
    if (is_array($attempt)) {
        db('START TRANSACTION');
    }

    $written = true;
    $payment_row = 0;

    if ($split['payment'] > 0) {
        $written = false !== db("UPDATE orders SET refunded_amount = " . pg_order_refunded_add_expr($split['payment']) . ", " . pg_order_touch_sql() . " WHERE id = '" . (int) $return['order_id'] . "'");
    }

    foreach ($refund_rows as $refund_row) {
        if ($refund_row[0] <= 0) {
            continue;
        }

        $inserted = db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id, notes, created_at)
            VALUES (
                '" . (int) $return['order_id'] . "',
                '" . (int) $refund_row[0] . "',
                '" . e($refund_row[1]) . "',
                '" . e($reference) . "',
                '" . e($refund_note) . "',
                NOW())");
        $written = $written && ($inserted !== false);
        $payment_row = ($payment_row > 0) ? $payment_row : (int) mysqli_insert_id(db::$con);
    }

    if (is_array($attempt)) {
        $written = $written && pg_refund_attempt_close($attempt, pg_refund_attempt_settled_status(true, $c['how']),
            array('order_refund_id' => $payment_row, 'reference' => $reference) + pg_refund_attempt_settled_fields(array('reference' => '') + $c['how']));
        db($written ? 'COMMIT' : 'ROLLBACK');

        if (!$written) {
            $release();

            return array('unclear' => true, 'attempt' => (int) $attempt['id']) + $fail(lang('The refund was made, but it could not be recorded.') . ' ' . pg_refund_attempt_held_text($plan['order'], $attempt), 'unclear');
        }
    }

    if ($erp_on) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    }

    if ($erp_on && !erp_tx_commit()) {
        erp_tx_rollback();
        $unmove();
        $release();

        return $fail(lang('The store credit could not be written.'), 'credit');
    }

    // The refund is kept on the return (11.0.34): what order.return.refunded
    // carries, for the panel and GET /orders/{id}/returns. Written under the
    // order's lock, which staff moves take too (pg_return_staff_move()), so
    // nobody closed the return meanwhile; refunded_at > 0 rather than the
    // status, so a return closed after its refund keeps it all the same. A
    // refusal went back to received above with nothing kept. Before the step
    // adds the columns the refund works as it did.
    if ($kept) {
        // A cancelled exchange order the return still named would read its
        // money as owed again, though this refund gave it. One that was never
        // refunded names it as well: its order had left a part to give back.
        $unnamed = ($plan['exchanged'] <= 0)
            && (($freed && !$second) || (((int) ($return['exchange_order_id'] ?? 0) > 0) && pg_order_return_paid_freed((int) $return['exchange_order_id'], time())));

        db("UPDATE order_returns
            SET refund_amount = '" . ($given + (int) $amount) . "',
                " . (($freed && !$second) ? "refunded_at = '" . time() . "'," : "") . ($unnamed ? " exchange_order_id = 0," : "") . "
                refund_method = '" . e($method) . "',
                refund_reference = '" . e($reference) . "',
                refund_unclear = '" . (($unclear !== null) ? 1 : 0) . "'" . pg_return_touch_sql() . "
            WHERE (id = '" . (int) $return['id'] . "') AND (refunded_at > 0)");
    }

    // The returned lines' reward points go back with the refund, once: only
    // the request that moved the return to refunded, or the one that settled
    // its attempt, gets here. An order cancelled meanwhile gave the rest back
    // with the cancellation, which left this return's points to its refund.
    $stays = ((string) $plan['order']['status'] !== 'cancelled');
    $returned_quantities = array();

    foreach ($freed ? array() : (array) $return['items'] as $item) {
        $returned_quantities[(int) $item['order_item_id']] = ($returned_quantities[(int) $item['order_item_id']] ?? 0) + (int) $item['quantity'];
    }

    if (!$freed) {
        pg_credit_points_lines_refunded($return['order_id'], $returned_quantities, array('id' => (int) $return['id'], 'amount' => (int) $amount));
    }

    if (!$stays) {
        pg_refund_attempt_order_paid_back($return['order_id'], $reference);
    }

    // A referral's reward, when what is left of the order no longer counts.
    if ($stays) {
        pg_referral_order_refunded($return['order_id']);
    }

    // An order refunded in full waits for no part of it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php');
    pg_delivery_told_order($return['order_id']);

    // The affiliate commissions, once nothing of the order's money is left.
    if ($stays && pg_return_refund_completes_order($plan, $split)) {
        $cancelled_commissions = pg_order_cancel_commissions($return['order_id'], $user_id);
        $commission_line = pg_return_commission_line($plan['order']['order_number'], $cancelled_commissions['voided'], $cancelled_commissions['stopped']);

        if ($commission_line !== '') {
            log_activity($commission_line, $log_user);
        }

        // The staff of a booking whose deposit the order was.
        pg_booking_deposit_order_refunded($return['order_id']);
    }

    // And the folder access and the membership days those lines gave.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_rights.php');
    if ($rights_stay && !$freed) {
        pg_order_refund_rights_back($return['order_id'], $returned_quantities, array('id' => (int) $return['id'], 'amount' => (int) $amount));
    }

    // The returned units' event tickets become void and their places come
    // back; a return reopened later does not give them back.
    if ($rights_stay && !$freed) {
        pg_event_tickets_return_refunded($return['order_id'], $returned_quantities, array('id' => (int) $return['id'], 'amount' => (int) $amount));
    }

    // The ratings, the review request and the delivery survey.
    if (!$freed) {
        pg_review_order_refunded($return['order_id']);
    }

    // The payment money alone: what gift cards paid is not in the order's
    // refunded amount. Under the lock, which keeps that amount this refund's.
    if ($written) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_event.php');
        pg_order_refund_announce((int) $return['order_id'], (int) $split['payment'], pg_order_refund_return_units($return), (int) $return['id']);
    }

    $release();

    // The order was cancelled while this refund was on its way.
    if ($unclear === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_settled.php');
        pg_order_cancelled_paid_back($return['order_id'], $reference);
    }

    // The units that never left go back on sale.
    $stock_put_back = 0;

    if ($stays && !$freed && (($c['options']['put_stock_back'] ?? null) !== false)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
        $stock_put_back = pg_return_unsent_stock_back($return['id'], $plan['order'], $log_user);
    }

    pg_refund_elsewhere_log($plan['order']['order_number'], $c['elsewhere'], $log_user);

    $after = pg_return_audit_fields($c['moved']);
    $after['refund_amount'] = (string) $amount;
    $after['refund_method'] = $method;
    $after['refund_reference'] = $reference;

    $old = pg_return_audit_fields($c['before']);
    $old['refund_amount'] = '';
    $old['refund_method'] = '';
    $old['refund_reference'] = '';

    pg_audit('update', 'order_return', (int) $return['id'], $old, $after,
        lang(array('string' => 'Return {var:1} of order {var:2}', 'vars' => array((int) $return['id'], $plan['order']['order_number']))));

    // The till an automatic receipt came into gives the money back.
    pg_order_auto_receipt_back((int) $return['order_id']);

    // Announced once the outcome stands and the lock is let go: a refund the
    // service made or that was recorded. A refusal announces nothing, and
    // one without a clear answer only once its attempt is settled as paid.
    // The row is the one read right after the move, so the event says
    // refunded even if somebody closes the return meanwhile.
    pg_return_announce('order.return.refunded', $c['moved'], array(
        'amount'        => (int) $amount,
        'refund_method' => $method,
        'unclear'       => ($unclear !== null),
    ));

    if ($unclear !== null) {
        // Nothing is mailed and the ERP hand-off is not offered: whether the
        // money went back is not known; staff confirm it on the service's
        // screen, then tell the customer and issue the return invoice by hand.
        return array(
            'ok'      => false,
            'error'   => $unclear['error'],
            'code'    => 'unclear',
            'amount'  => $amount,
            'method'  => $method,
            'mailed'  => false,
            'erp'     => null,
            'unclear' => true,
        );
    }

    $vars = array((int) $return['id'], $plan['order']['order_number'], pg_return_money_text($amount, $plan['order']));

    if (($amount === 0) && ((int) $plan['exchanged'] > 0)) {
        log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} is finished: its worth paid the exchange order.', 'vars' => $vars)), $log_user);
    } elseif ($method === 'credit') {
        log_activity(lang(array('string' => 'Return request {var:1} of order {var:2} was refunded as store credit: {var:3}, the card holds {var:4}.', 'vars' => array_merge($vars, array(pg_return_money_text($credit))))), $log_user);
    } else {
        log_activity(($method === 'driver')
            ? lang(array('string' => 'Return request {var:1} of order {var:2} was refunded: {var:3}.', 'vars' => $vars))
            : lang(array('string' => 'Return request {var:1} of order {var:2} was recorded as refunded another way: {var:3}.', 'vars' => $vars)), $log_user);
    }

    $short = pg_order_refund_short_text(array('order' => $plan['order'], 'cents' => $amount, 'asked' => (int) ($c['asked'] ?? $amount)));

    if (($short !== '') && pg_return_rest_open((array) pg_return_load($return['id']))) {
        $short = lang(array(
            'string' => 'The payment service gave back {var:1} of the {var:2} asked for. The rest can be given back with another refund on the return\'s screen.',
            'vars'   => array(pg_return_money_text($amount, $plan['order']), pg_return_money_text((int) $c['asked'], $plan['order']))));
    }

    if ($short !== '') {
        log_activity(lang(array('string' => 'Order #{var:1}', 'vars' => array(pg_order_log_number($plan['order'])))) . ': ' . $short, $log_user);
    }

    $gone = (string) ($c['gone'] ?? '');

    if ($gone !== '') {
        log_activity(lang(array('string' => 'Return request #{var:1}: {var:2}', 'vars' => array((int) $return['id'], $gone))), $log_user);
    }

    $options = $c['options'];
    $notify = !empty($options['notify'] ?? true);
    $mailed = $notify ? false : null;
    $mail_error = '';

    if ($notify && ($amount > 0)) {
        pg_mail_last_error('');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_mail_tick.php');
        $mailed = pg_return_send_refund_mail($return['id'], $amount, $method, $credit,
            pg_return_refund_to_buyer($method, $options['money_to_buyer'] ?? null, $return), $reference);
        $mail_error = $mailed ? '' : trim(pg_mail_last_error());
    }

    return array(
        'ok'     => true,
        'error'  => '',
        'code'   => '',
        'amount' => $amount,
        'amount_text' => pg_return_money_text($amount, $plan['order']),
        'short'  => $short,
        'method' => $method,
        'mailed' => $mailed,
        'mail_error' => $mail_error,
        'erp'    => $plan['erp'],
        'unclear' => false,
        'credit' => $credit,
        'stock_put_back' => $stock_put_back,
        'gone'   => $gone,
    );
}

/**
 * Whether refunds gave back every unit of an order: each line's quantity is
 * covered by what was refunded of it. A line nothing refunded (a download no
 * return can reach) keeps the purchase. Pure.
 *
 * @param array $lines each: quantity, refunded (units)
 * @return bool false for an order without lines
 */
function pg_return_order_refunded_whole($lines)
{
    $any = false;

    foreach ((array) $lines as $line) {
        $quantity = isset($line['quantity']) ? (int) $line['quantity'] : 0;

        if ($quantity <= 0) {
            continue;
        }

        $any = true;

        if ((isset($line['refunded']) ? (int) $line['refunded'] : 0) < $quantity) {
            return false;
        }
    }

    return $any;
}

/**
 * Whether refunds, of returns and by lines, gave back every unit of an order
 * (pg_return_order_refunded_whole()), read from its lines; the review rating
 * reads a purchase the same way (pg_review_purchase_stands_sql()).
 *
 * @param int $order_id
 * @return bool
 */
function pg_return_order_fully_refunded($order_id)
{
    $refunded = pg_order_line_given_back_sql('order_items');

    if ($refunded === '') {
        return false;
    }

    $lines = db_items(
        "SELECT
            order_items.quantity,
            " . $refunded . " AS refunded
        FROM order_items
        WHERE (order_items.order_id = '" . (int) $order_id . "') AND (order_items.saved_for_later = 0)");

    return pg_return_order_refunded_whole(is_array($lines) ? $lines : array());
}

/**
 * What a failed refund answer says, split by who may read it. The screen
 * words are the service's own (raw.message) and are '' when the driver threw:
 * raw.exception set means raw.message is PHP's exception text, which can name
 * classes and server paths, so it goes to the activity log only. The log
 * detail is raw.message whatever it holds. Neither falls back to the answer's
 * error sentence, which the caller has already.
 *
 * @param array $answer a pg_payment_answer() shape
 * @return array screen words, log detail
 */
function pg_return_refund_service_words($answer)
{
    $raw = (is_array($answer) && isset($answer['raw']) && is_array($answer['raw'])) ? $answer['raw'] : array();
    $detail = (isset($raw['message']) && is_scalar($raw['message'])) ? (string) $raw['message'] : '';
    $words = (isset($raw['exception']) && ((string) $raw['exception'] !== '')) ? '' : $detail;

    return array($words, $detail);
}

/**
 * What an unclear refund answer of a return leaves: the activity log line
 * (the return, the order, the amount, the service and what came back) and the
 * sentence the operator reads.
 *
 * @param int         $return_id
 * @param array       $order      order_number, charged_currency
 * @param int         $amount     minor units of the order's currency asked back
 * @param string      $service    the driver's label
 * @param string      $message    the service's own words, for the screen
 * @param string|null $log_detail what came back, for the log (exception text
 *                                included); null: the same as $message
 * @return array log, error
 */
function pg_return_refund_unclear_lines($return_id, $order, $amount, $service, $message, $log_detail = null)
{
    $message = (string) $message;
    $log_detail = ($log_detail === null) ? $message : (string) $log_detail;

    $vars = array((int) $return_id, (string) $order['order_number'], pg_return_money_text($amount, $order), (string) $service);

    return array(
        'log'   => lang(array(
            'string' => 'Return request {var:1} of order {var:2}: {var:4} gave no clear answer to the refund of {var:3} ({var:5}). The return stays refunded and the amount was recorded as refunded. Check the refund on the {var:4} screen; if it is not there, make it there.',
            'vars'   => array_merge($vars, array(($log_detail !== '') ? $log_detail : lang('no answer'))))),
        'error' => lang(array(
            'string' => 'No clear answer came from {var:4} ({var:5}): the refund of {var:3} may have been made. The return stays refunded and the amount was recorded. Check the payment on the {var:4} screen before doing anything else; if the refund is not there, make it there. Do not send it again from here.',
            'vars'   => array_merge($vars, array(($message !== '') ? $message : lang('no answer'))))),
    );
}

/**
 * The activity log line of a refund the service refused for a return.
 *
 * @param int    $return_id
 * @param array  $order   order_number, charged_currency
 * @param int    $amount  minor units of the order's currency asked back
 * @param string $service the driver's label
 * @param string $message the service's words
 * @param bool   $without_goods the return is one without the goods, which is
 *                              approved again
 * @return string
 */
function pg_return_refund_refused_line($return_id, $order, $amount, $service, $message, $without_goods = false)
{
    $vars = array((int) $return_id, (string) $order['order_number'], pg_return_money_text($amount, $order), (string) $service, ((string) $message !== '') ? (string) $message : lang('no message'));

    return $without_goods
        ? lang(array('string' => 'Return request {var:1} of order {var:2}: {var:4} refused the refund of {var:3} ({var:5}). The return is still approved.', 'vars' => $vars))
        : lang(array('string' => 'Return request {var:1} of order {var:2}: {var:4} refused the refund of {var:3} ({var:5}). The return is back to received.', 'vars' => $vars));
}

/**
 * The refund of a return refunded before order_returns kept it (step
 * 11.0.34), worked out from what pg_return_refund() wrote at the time.
 *
 * The audit line is exact for the amount and the method. Its reference is
 * taken only when it is text: the line holds only what changed (a reference
 * left empty is not in it), and the trail keeps a text that reads as JSON
 * ("[12345]") decoded; otherwise the order_refunds row's own text, else ''.
 * Whether the payment service gave a clear answer is only in the
 * order_refunds note ("Return request #<id> (unconfirmed: ..."), written when
 * money moved. With no audit line the order_refunds row gives the amount, the
 * method (by its type) and the reference. A row belongs to the return only by
 * its exact note: "Return request #1" must not take the refund of #12.
 *
 * @param array|null $audit_after the after-values of the return's refund
 *                                audit line, decoded, or null
 * @param array      $refund_rows order_refunds rows of the return's order
 *                                (refund_type, amount_cents, transaction_id,
 *                                notes)
 * @param int        $return_id
 * @return array|null amount, method (driver or manual), reference, unclear
 *                    (0 or 1); null when neither source has it
 */
function pg_return_refund_backfill_values($audit_after, $refund_rows, $return_id)
{
    $note = 'Return request #' . (int) $return_id;
    $row = null;
    $unclear = 0;

    foreach (is_array($refund_rows) ? $refund_rows : array() as $candidate) {
        if (!is_array($candidate) || !isset($candidate['notes']) || !in_array((string) (isset($candidate['refund_type']) ? $candidate['refund_type'] : ''), array('return', 'return_manual'), true)) {
            continue;
        }

        $notes = (string) $candidate['notes'];

        if ($notes === $note) {
            $row = $candidate;
            break;
        }

        if (strpos($notes, $note . ' (unconfirmed') === 0) {
            $row = $candidate;
            $unclear = 1;
            break;
        }
    }

    $row_reference = (($row !== null) && isset($row['transaction_id'])) ? (string) $row['transaction_id'] : '';

    if (is_array($audit_after) && isset($audit_after['refund_method']) && in_array((string) $audit_after['refund_method'], array('driver', 'manual'), true)) {
        return array(
            'amount'    => max(0, (int) (isset($audit_after['refund_amount']) ? $audit_after['refund_amount'] : 0)),
            'method'    => (string) $audit_after['refund_method'],
            'reference' => (isset($audit_after['refund_reference']) && is_string($audit_after['refund_reference'])) ? $audit_after['refund_reference'] : $row_reference,
            'unclear'   => $unclear,
        );
    }

    if ($row === null) {
        return null;
    }

    return array(
        'amount'    => max(0, (int) $row['amount_cents']),
        'method'    => ((string) $row['refund_type'] === 'return') ? 'driver' : 'manual',
        'reference' => $row_reference,
        'unclear'   => $unclear,
    );
}

/**
 * The body of the mail that tells a customer their money was given back. Of
 * money that did not go to the buyer it names neither the amount nor the
 * reference, only that the return was settled.
 *
 * @param array $data customer, order_number, lines (name, quantity), amount
 *                    (plain text), by_payment (the money went back the way it
 *                    was paid), credit (what the store credit card holds,
 *                    plain text), by_hand (the shop gave it back another way),
 *                    reference (of a refund by hand, plain text), settled (the
 *                    money did not go to the buyer), without_goods (nothing
 *                    was sent back), from_name
 * @return string HTML
 */
function pg_return_refund_mail_body($data)
{
    $customer = isset($data['customer']) ? (string) $data['customer'] : '';
    $items = '';

    foreach ((array) (isset($data['lines']) ? $data['lines'] : array()) as $line) {
        $items .= pg_return_line_html($line);
    }

    $paragraph = function ($html) {
        return '<p style="margin:0 0 12px;">' . $html . '</p>';
    };

    $vars = array(isset($data['order_number']) ? (string) $data['order_number'] : '', isset($data['amount']) ? (string) $data['amount'] : '');
    $to_buyer = empty($data['settled']);
    $by_hand = $to_buyer && !empty($data['by_hand']);
    $reference = $by_hand ? trim((string) ($data['reference'] ?? '')) : '';

    if (!$to_buyer) {
        $intro = !empty($data['without_goods'])
            ? lang(array('string' => 'Your return of these items from order #{var:1} is settled. You do not need to send anything back.', 'vars' => array($vars[0])))
            : lang(array('string' => 'We received the items returned from order #{var:1}. The return is settled.', 'vars' => array($vars[0])));
    } else {
        $intro = !empty($data['without_goods'])
            ? lang(array('string' => 'We refunded {var:2} for these items from order #{var:1}. You do not need to send anything back.', 'vars' => $vars))
            : lang(array('string' => 'We received the items you returned from order #{var:1} and refunded {var:2}.', 'vars' => $vars));
    }

    return '<!doctype html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;background:#f7f7f7;padding:20px;">'
        . '<div style="max-width:560px;margin:0 auto;background:#fff;padding:24px;border-radius:6px;border:1px solid #e5e5e5;">'
        . '<h2 style="margin:0 0 16px;font-size:18px;">' . h($to_buyer ? lang('Your refund was made') : lang('Your return was settled')) . '</h2>'
        . $paragraph(h(lang('Hello')) . (($customer !== '') ? ' ' . h($customer) : '') . ',')
        . $paragraph(h($intro))
        . (($items !== '') ? '<ul style="margin:0 0 12px;padding-left:20px;">' . $items . '</ul>' : '')
        . (!empty($data['by_payment']) ? $paragraph(h(lang('The money goes back the way you paid. Your bank may take a few days to show it.'))) : '')
        . ((isset($data['credit']) && ((string) $data['credit'] !== '')) ? $paragraph(h(lang(array(
            'string' => 'The refund was added to your account as store credit of {var:1}. It is used at checkout when you are signed in.',
            'vars'   => array((string) $data['credit']))))) : '')
        . ($by_hand ? $paragraph(h(lang('We gave the money back ourselves, for example by bank transfer.'))) : '')
        . (($reference !== '') ? $paragraph('<strong>' . h(lang('Refund reference')) . ':</strong> ' . h($reference)) : '')
        . (!$to_buyer ? $paragraph(h(lang('Please contact us if you have any questions.'))) : '')
        . '<p style="margin:16px 0 0;color:#666;font-size:12px;">' . h(isset($data['from_name']) ? (string) $data['from_name'] : '') . '</p>'
        . '</div></body></html>';
}

/**
 * Tells the customer their money was given back, at the order's billing
 * address, through the mail queue when the general job runs.
 *
 * @param int    $return_id
 * @param int    $amount minor units
 * @param string $method driver, manual or credit
 * @param int    $credit what the store credit card holds (method credit)
 * @param bool   $to_buyer pg_return_refund_to_buyer()
 * @param string $reference typed with a refund by hand (method manual)
 * @return bool sent or queued
 */
function pg_return_send_refund_mail($return_id, $amount, $method, $credit = 0, $to_buyer = true, $reference = '')
{
    $context = pg_return_mail_context($return_id);

    if ($context === null) {
        return false;
    }

    // Tickets sent to no address are written as received when their return is
    // recorded, but the buyer sent nothing back.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
    $without_goods = pg_return_without_goods($context['return'])
        || pg_return_tickets_alone(pg_return_delivery_state($context['return']['order_id'], $context['return']['ship_to_id']), $context['lines']);

    // Staff or an application may be sending: the mail speaks the customer's
    // language, not theirs.
    $mail = pg_order_mail_lang($context['language'], function () use ($context, $amount, $method, $credit, $to_buyer, $reference, $without_goods) {
        return array(
            'subject' => $to_buyer
                ? lang(array('string' => 'Your refund for order #{var:1}', 'vars' => array($context['order_number'])))
                : lang(array('string' => 'Your return for order #{var:1} is settled', 'vars' => array($context['order_number']))),
            'body'    => pg_return_refund_mail_body(array(
                'customer'     => $context['customer'],
                'order_number' => $context['order_number'],
                'lines'        => pg_return_mail_lines($context['lines']),
                // In the order's currency; the store credit stays in base.
                'amount'       => pg_return_money_text($amount, $context['currency']),
                'by_payment'   => ($method === 'driver'),
                'by_hand'      => ($method === 'manual'),
                'reference'    => $reference,
                'settled'      => !$to_buyer,
                'without_goods' => $without_goods,
                'credit'       => ($method === 'credit') ? pg_return_money_text($credit) : '',
                'from_name'    => $context['from_name'],
            )),
        );
    });

    return (bool) email(array(
        'to'                 => $context['to'],
        'to_name'            => $context['customer'],
        'from_name'          => $context['from_name'],
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'html',
        'body'               => $mail['body'],
        'type'               => 'system',
        'queue'              => true,
    ));
}

/**
 * Where a refund stands against its deadline: 'due' from PG_RETURN_REMIND_DAYS
 * days before it up to the day itself, 'overdue' after it, '' otherwise.
 *
 * @param string $deadline Y-m-d (pg_return_refund_due())
 * @param string $today    Y-m-d
 * @return string
 */
function pg_return_reminder_stage($deadline, $today)
{
    $deadline = pg_return_date($deadline);
    $today = pg_return_date($today);

    if (($deadline === '') || ($today === '')) {
        return '';
    }

    if (strcmp($today, $deadline) > 0) {
        return 'overdue';
    }

    return (strcmp($deadline, pg_return_add_days($today, PG_RETURN_REMIND_DAYS)) <= 0) ? 'due' : '';
}

/**
 * The order_returns column that records when a reminder stage was given.
 *
 * @param string $stage pg_return_reminder_stage(): 'due' or 'overdue'
 * @return string column name, '' for anything else
 */
function pg_return_reminder_stamp_column($stage)
{
    if ($stage === 'due') {
        return 'refund_due_notified_at';
    }

    if ($stage === 'overdue') {
        return 'refund_overdue_notified_at';
    }

    return '';
}

/**
 * Rings the staff's bell for each return whose refund is due within
 * PG_RETURN_REMIND_DAYS days, and again once it is overdue: once per return
 * and stage; none while the money of a withdrawal may wait for the goods.
 * While the order's payment is not recorded the bell asks for that
 * to be checked instead. The stage is stamped on the return itself (step 11.0.25) before
 * the bell rings, and only the run whose UPDATE claimed the row rings it: a
 * notification row that staff delete from the bell ("Delete all") is gone
 * for everyone and cannot be the memory of what was already said. A bell
 * that could not be written gives the stamp back, so the next run tries
 * again.
 *
 * @param string $today Y-m-d, or '' for today
 * @return array due, overdue (how many were rung)
 */
function pg_return_remind_refunds($today = '')
{
    $result = array('due' => 0, 'overdue' => 0);

    if (!pg_returns_ready() || !pg_schema_has('order_returns', 'refund_overdue_notified_at')) {
        return $result;
    }

    if (pg_return_date($today) === '') {
        $today = date('Y-m-d');
    }

    // The order's status too: a return of a cancelled order is never refunded,
    // so no reminder rings for it. Nor for one that took no money.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
    $owing = pg_return_exchange_owing_ids();
    $rows = db_items(
        "SELECT order_returns.*, orders.status AS order_status, (orders.total + orders.gift_card_discount) AS order_money
        FROM order_returns
        LEFT JOIN orders ON orders.id = order_returns.order_id
        WHERE order_returns.status IN ('approved', 'shipped', 'received')" . ($owing ? ' OR order_returns.id IN (' . implode(',', $owing) . ')' : ''));

    foreach (pg_return_rows_exchanged(pg_return_rows_stated(pg_return_rows_waived($rows))) as $row) {
        if (pg_return_refund_waits($row)) {
            continue;
        }

        $stage = pg_return_reminder_stage(pg_return_refund_due($row, (string) $row['order_status'], $row['order_money']), $today);
        $column = pg_return_reminder_stamp_column($stage);

        if (($column === '') || ((int) $row[$column] > 0)) {
            continue;
        }

        // A reminder stamp is not part of what GET /returns shows, so these
        // two statements leave updated_at (pg_return_touch_sql()) alone.
        db("UPDATE order_returns SET " . $column . " = UNIX_TIMESTAMP()
            WHERE (id = '" . (int) $row['id'] . "') AND (" . $column . " = 0)");

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');
        $order_id = (int) $row['order_id'];
        $unrecorded = pg_return_payment_unrecorded($row, pg_return_order_payments(array($order_id))[$order_id]['payment'] ?? '');

        if (pg_return_notify_staff($row['id'], $unrecorded ? 'refund_unrecorded' : 'refund_' . $stage)) {
            $result[$stage]++;
        } else {
            db("UPDATE order_returns SET " . $column . " = 0 WHERE id = '" . (int) $row['id'] . "'");
        }
    }

    return $result;
}

/**
 * Adds the daily refund reminder to the jobs the general job runs, when the
 * general job is the one running them; a site that schedules each job on its
 * own keeps its own schedule. Called when a refund starts to fall due.
 *
 * @return bool the job is (now) in the list
 */
function pg_return_reminder_job_switch_on()
{
    // Once the job has run it was in the list: gone from it, a person switched
    // it off, and the next return does not bring it back.
    return pg_cron_job_join('return_reminder_job', pg_cron_job_ran('return_reminder_job'));
}
