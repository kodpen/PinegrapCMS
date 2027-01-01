<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The membership days an order sold, taken back when the order is cancelled
 * or a line's return is refunded, and given again when the order is
 * restored: the opposite of pg_order_complete_line_membership(). The rule is
 * the one folder access follows (pg_order_folder_access_revoked(),
 * pg_order_folder_access_left() in includes/fn/order_completion.php).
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
 * The days the lines sold: days x quantity of each, at most what a date can
 * move (pg_order_extended_until()). Pure.
 *
 * @param array $lines rows: membership_renewal (days), quantity (units)
 * @return int
 */
function pg_order_membership_back_days(array $lines)
{
    $days = 0;

    foreach ($lines as $line) {
        $days += max(0, (int) $line['membership_renewal']) * max(0, (int) $line['quantity']);
    }

    return (int) min($days, 3000000);
}

/**
 * The end a membership closed today gets: the calendar day before, as 24
 * hours back is still today late on the 25-hour day of a clock change. Pure.
 *
 * @param string $today Y-m-d
 * @return string Y-m-d
 */
function pg_order_membership_closed_end($today)
{
    return date('Y-m-d', strtotime('-1 day', strtotime($today)));
}

/**
 * What taking days back does to a membership. The days come off its end in
 * calendar days, never below what the member's other orders give. An end in
 * the past closes it as an expiry does: it ended yesterday, or on the last day
 * the orders that stay gave, and the member id stays. A membership with no end, whoever gave it, and one that has ended
 * are left alone. Pure.
 *
 * @param mixed  $member_id the contact's member id
 * @param mixed  $end       the contact's expiration date
 * @param int    $days      pg_order_membership_back_days()
 * @param string $bought    how far the orders that stay reach
 *                          (pg_order_folder_access_bought_until()), '' for none
 * @param string $today     Y-m-d
 * @return array action ('none', 'lifetime', 'update' or 'close'),
 *               expiration_date (the new end, for update and close)
 */
function pg_order_membership_back_plan($member_id, $end, $days, $bought, $today)
{
    $none = array('action' => 'none', 'expiration_date' => '');

    if (((int) $days <= 0) || (trim((string) $member_id) === '')) {
        return $none;
    }

    if (pg_order_membership_lifetime($member_id, $end)) {
        return array('action' => 'lifetime', 'expiration_date' => '');
    }

    if ((string) $end < (string) $today) {
        return $none;
    }

    $plan = pg_order_folder_access_left(
        pg_order_folder_access_revoked('1', (string) $end, (int) $days, 1, $today),
        (string) $end,
        (string) $bought,
        $today);

    if ($plan['action'] === 'delete') {
        return array('action' => 'close', 'expiration_date' => pg_order_membership_closed_end($today));
    }

    // The days that stay are over too: it closes with their last one.
    if (($plan['action'] === 'update') && ($plan['expiration_date'] < (string) $today)) {
        return array('action' => 'close', 'expiration_date' => $plan['expiration_date']);
    }

    return ($plan['action'] === 'update') ? $plan : $none;
}

/**
 * An order with the lines that sold membership days, each with the units its
 * refunded returns left, and the contact whose membership they renewed. An
 * order a marketplace sent gave no days (its import completes no lines), nor
 * did goods sent again or a line that waits for its payment. A line whose
 * recurring profile ended and expired the membership holds none any more, nor
 * does an order whose days fell away as contacts were merged
 * (pg_contact_merged_orders()).
 *
 * @param int $order_id
 * @return array|null null for no order or no days sold; else id, status,
 *                    order_number, reference_code, contact_id, lines
 */
function pg_order_membership_sold($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $order_id = (int) $order_id;

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            " . (pg_order_paid_access_ready() ? "IF(order_items.preorder_date IS NULL, order_items.access_from, NULL)" : 'NULL') . " AS access_from,
            products.membership_renewal
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '$order_id')
            AND (products.membership_renewal > 0)
            AND NOT ((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.recurring_profile_disabled_expire_membership = '1'))" . pg_order_paid_access_open_sql() . pg_order_item_active_sql() . "
        ORDER BY order_items.id ASC");

    if (!$lines) {
        return null;
    }

    $typed = pg_schema_has('orders', 'type');

    $order = db_item(
        "SELECT id, status, user_id, contact_id, order_number, reference_code, order_date, " . ($typed ? "type" : "'' AS type") . "
        FROM orders
        WHERE (id = '$order_id')" . pg_order_gave_sql() . ($typed ? " AND NOT (type <=> 'marketplace')" : ""));

    if (!is_array($order)) {
        return null;
    }

    $user_id = pg_order_rights_user_id($order);
    $order['contact_id'] = pg_order_rights_contact_id($user_id, $order['contact_id']);

    // The days of a site order with an account went to the account's contact,
    // which no merge takes away, but it may take on another membership.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $merged = pg_order_came_with_merge($order_id);

    $moved = ($merged !== null) && ($merged['local'] || (pg_order_rights_contact_id($user_id, 0) === 0));
    $day = $moved ? ($merged['membership'] ? '' : $merged['dropped'])
        : pg_order_membership_dropped_day(pg_contact_membership_dropped($order['contact_id']), $order_id, $order['order_date']);

    if ($day !== '') {
        $lines = pg_order_merged_lines_given($lines, array('day' => $day));
    }

    $order['lines'] = pg_order_folder_access_held($lines, pg_credit_points_order_refunded($order_id)['returned']);

    return ($lines && ($order['contact_id'] > 0)) ? $order : null;
}

/**
 * The membership days sold to these contacts by orders that are not
 * cancelled, incomplete or goods sent again, by the day they were given (the sale, or the
 * payment a line waited for), each line with the units its
 * refunded returns left, in the form pg_order_folder_access_bought_until()
 * adds up. An order belongs to the contact pg_order_rights_contact_id()
 * names. A line whose recurring profile ended and expired the membership
 * gives nothing any more, nor does an order whose days fell away as contacts
 * were merged.
 *
 * @param int[] $contact_ids     every contact with the member id: they are
 *                               renewed together
 * @param int   $except_order_id an order left out, 0 for none
 * @return array rows: day, private_days, quantity
 */
function pg_order_membership_bought_lines(array $contact_ids, $except_order_id = 0)
{
    $ids = implode(', ', array_filter(array_map('intval', $contact_ids)));

    if ($ids === '') {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');
    $typed = pg_schema_has('orders', 'type');
    $site = $typed ? "(NOT (orders.type <=> 'local'))" : "(1 = 1)";
    $account = "SELECT user.user_id FROM user INNER JOIN contacts ON contacts.id = user.user_contact";

    $lines = db_items(
        "SELECT
            order_items.order_id,
            order_items.id AS order_item_id,
            order_items.quantity,
            products.membership_renewal AS private_days,
            " . (pg_order_paid_access_ready() ? "IF(order_items.preorder_date IS NULL, order_items.access_from, NULL)" : 'NULL') . " AS access_from,
            orders.order_date,
            orders.contact_id,
            (SELECT user.user_contact FROM user WHERE user.user_id = orders.user_id) AS account_contact_id,
            ($site AND (orders.user_id IN ($account))) AS of_account
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (
                ($site AND (orders.user_id IN ($account WHERE contacts.id IN ($ids))))
                OR ((orders.contact_id IN ($ids))" . pg_contact_since_sql('orders', $contact_ids) . " AND NOT ($site AND (orders.user_id IN ($account))))
            )
            AND (orders.id <> '" . (int) $except_order_id . "')
            AND (orders.status NOT IN ('incomplete', 'cancelled'))" . pg_order_gave_sql() . ($typed ? "
            AND NOT (orders.type <=> 'marketplace')" : "") . "
            AND (products.membership_renewal > 0)
            AND NOT ((order_items.recurring_profile_id <> '')
                AND (order_items.recurring_profile_enabled = '0')
                AND (products.recurring_profile_disabled_perform_actions = '1')
                AND (products.recurring_profile_disabled_expire_membership = '1'))" . pg_order_paid_access_open_sql() . pg_order_item_active_sql() . "
        ORDER BY orders.order_date ASC, order_items.id ASC");
    $returned = array();
    $bought = array();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_orders.php');
    $merged = $lines ? pg_contact_merged_orders($contact_ids) : array();
    $dropped = array();

    foreach ($lines as $line) {
        $id = (int) $line['order_id'];

        if (isset($merged[$id]) && empty($line['of_account'])) {
            $day = $merged[$id]['membership'] ? '' : $merged[$id]['dropped'];
        } else {
            $owner = (int) (empty($line['of_account']) ? $line['contact_id'] : $line['account_contact_id']);
            $dropped[$owner] = $dropped[$owner] ?? pg_contact_membership_dropped($owner);
            $day = pg_order_membership_dropped_day($dropped[$owner], $id, $line['order_date']);
        }

        if (($day !== '') && !pg_order_merged_lines_given(array($line), array('day' => $day))) {
            continue;
        }

        if (!isset($returned[$id])) {
            $returned[$id] = pg_credit_points_order_refunded($id)['returned'];
        }

        $held = pg_order_folder_access_held(array($line), $returned[$id]);
        $bought[] = array('day' => pg_preorder_access_day($line)) + $held[0];
    }

    return pg_order_folder_access_by_day($bought);
}

/**
 * What cancelling an order, or refunding units of it, does to the membership
 * it renewed. Writes nothing: the order screen's cancel box says what
 * pg_order_membership_take_back() will do.
 *
 * @param int        $order_id
 * @param array|null $quantities order item id => units a return refunded
 *                               (already counted as refunded), null for the
 *                               whole order
 * @return array action and expiration_date (pg_order_membership_back_plan()),
 *               and with an action: end (the end now), member_id, order
 */
function pg_order_membership_back($order_id, $quantities = null)
{
    $none = array('action' => 'none', 'expiration_date' => '');
    $order = pg_order_membership_sold($order_id);

    if ($order === null) {
        return $none;
    }

    // A cancelled order's days went with the cancellation.
    if (($quantities !== null) && in_array((string) $order['status'], array('incomplete', 'cancelled'), true)) {
        return $none;
    }

    $days = pg_order_membership_back_days(($quantities === null) ? $order['lines'] : pg_order_folder_access_return_lines($order['lines'], $quantities));
    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $order['contact_id'] . "'");

    if (($days <= 0) || !is_array($contact)) {
        return $none;
    }

    $plan = pg_order_membership_back_plan($contact['member_id'], $contact['expiration_date'], $days, '', date('Y-m-d'));

    if (in_array($plan['action'], array('update', 'close'), true)) {
        $member_ids = db_values("SELECT id FROM contacts WHERE member_id = '" . e($contact['member_id']) . "'");
        // What the order keeps after a return counts beside the other orders.
        $bought = pg_order_folder_access_bought_until(pg_order_membership_bought_lines($member_ids, ($quantities === null) ? $order['id'] : 0));
        $plan = pg_order_membership_back_plan($contact['member_id'], $contact['expiration_date'], $days, $bought, date('Y-m-d'));
    }

    return $plan + array('end' => (string) $contact['expiration_date'], 'member_id' => (string) $contact['member_id'], 'order' => $order);
}

/**
 * Writes a new end to these contacts of a member id. A membership that
 * closes leaves the membership contact group at once, as membership_job.php
 * takes an expired one out.
 *
 * @param int[]  $contact_ids
 * @param string $member_id   the member id they share
 * @param string $end         the new end, Y-m-d
 * @param bool   $closes      the membership closes with it
 * @return void
 */
function pg_order_membership_write_end(array $contact_ids, $member_id, $end, $closes)
{
    $ids = implode(', ', array_filter(array_map('intval', $contact_ids)));

    if ($ids === '') {
        return;
    }

    $audit_before = pg_audit_fetch_by('contacts', 'member_id', $member_id);

    db("UPDATE contacts SET expiration_date = '" . e($end) . "' WHERE id IN ($ids)");
    pg_audit_record_many('update', 'contacts', $audit_before);

    if ($closes && ((int) MEMBERSHIP_CONTACT_GROUP_ID > 0)) {
        // A group filled by rules is changed by its rules alone.
        db("DELETE FROM contacts_contact_groups_xref
            WHERE
                (contact_id IN ($ids))
                AND (contact_group_id = '" . (int) MEMBERSHIP_CONTACT_GROUP_ID . "')"
                . (pg_audience_ready() ? " AND (source <> 'rule')" : ''));
    }
}

/**
 * Whose membership closes when the recurring payment of a member ended: every
 * contact on the member id whose end is today or later, and the buyer's own
 * also with no end. Another contact with no end, and one that has already
 * ended, are left alone. Pure.
 *
 * @param int    $buyer_id the contact of the account that bought
 * @param array  $contacts id and expiration_date of the contacts on the member id
 * @param string $today    Y-m-d
 * @return int[]
 */
function pg_order_membership_payment_ended_contacts($buyer_id, array $contacts, $today)
{
    $closing = array();

    foreach ($contacts as $contact) {
        $end = trim((string) $contact['expiration_date']);
        $endless = ($end === '') || ($end === '0000-00-00');

        if ($endless ? ((int) $contact['id'] === (int) $buyer_id) : ($end >= (string) $today)) {
            $closing[] = (int) $contact['id'];
        }
    }

    return $closing;
}

/**
 * Closes the membership of a member whose recurring payment ended
 * (pg_order_membership_payment_ended_contacts() names the contacts).
 *
 * @param int|string $buyer_id  the contact of the account that bought, 0 or '' for none
 * @param mixed      $member_id its member id, '' for no member
 * @return int the contacts closed
 */
function pg_order_membership_payment_ended($buyer_id, $member_id)
{
    if (((int) $buyer_id <= 0) || (trim((string) $member_id) === '')) {
        return 0;
    }

    $today = date('Y-m-d');
    $contacts = db_items("SELECT id, expiration_date FROM contacts WHERE member_id = '" . e($member_id) . "'");
    $contact_ids = pg_order_membership_payment_ended_contacts($buyer_id, is_array($contacts) ? $contacts : array(), $today);

    pg_order_membership_write_end($contact_ids, $member_id, pg_order_membership_closed_end($today), true);

    return count($contact_ids);
}

/**
 * Takes back the membership days an order sold: all its lines still hold
 * when it is cancelled, or the units of a refunded return. The contacts of
 * the same member id that share the end moved with it when it was renewed,
 * so they move back with it (pg_order_membership_write_end()).
 *
 * @param int        $order_id
 * @param array|null $quantities pg_order_membership_back()
 * @return string the action taken: 'none', 'lifetime', 'update' or 'close'
 */
function pg_order_membership_take_back($order_id, $quantities = null)
{
    $plan = pg_order_membership_back($order_id, $quantities);

    if (!in_array($plan['action'], array('update', 'close'), true)) {
        return $plan['action'];
    }

    return pg_order_access_in_turn('member', $plan['member_id'], function () use ($order_id, $quantities) {
        return pg_order_membership_take_back_in_turn($order_id, $quantities);
    });
}

// pg_order_membership_take_back()'s work, once there is something to take:
// planned again, as another order of the member may have moved the end.
function pg_order_membership_take_back_in_turn($order_id, $quantities)
{
    $plan = pg_order_membership_back($order_id, $quantities);

    if (!in_array($plan['action'], array('update', 'close'), true)) {
        return $plan['action'];
    }

    $contact_ids = db_values("SELECT id FROM contacts WHERE (member_id = '" . e($plan['member_id']) . "') AND (expiration_date = '" . e($plan['end']) . "')");

    pg_order_membership_write_end($contact_ids, $plan['member_id'], $plan['expiration_date'], $plan['action'] === 'close');

    log_activity(pg_log_lang(($plan['action'] === 'close')
        ? array(
            'string' => 'Membership days sold by order #{var:1} taken back: the membership ended.',
            'vars'   => array(pg_order_log_number($plan['order'])))
        : array(
            'string' => 'Membership days sold by order #{var:1} taken back: the membership now ends on {var:2}.',
            'vars'   => array(pg_order_log_number($plan['order']), pg_staff_lang(function () use ($plan) {
                return prepare_form_data_for_output($plan['expiration_date'], 'date');
            })))));

    return $plan['action'];
}

/**
 * The contacts a membership given again puts back into the membership contact
 * group: the member's own and those with the same member id and the same end,
 * which the renewal moved together. One with another end is left alone. Pure.
 *
 * @param int    $contact_id the contact whose membership was renewed
 * @param string $end        its end after the renewal
 * @param array  $contacts   id and expiration_date of the contacts with its member id
 * @return int[]
 */
function pg_order_membership_joining($contact_id, $end, array $contacts)
{
    $joining = array((int) $contact_id);

    foreach ($contacts as $contact) {
        if ((string) $contact['expiration_date'] === (string) $end) {
            $joining[] = (int) $contact['id'];
        }
    }

    return array_values(array_unique($joining));
}

/**
 * A restored order gives its membership days again, through the completion's
 * own function, for the units its refunded returns did not take back, and
 * puts the member, with every contact on the same member id that moved along,
 * into the membership contact group. A membership with no end lost nothing to
 * the cancellation and gets nothing.
 *
 * @param int $order_id
 * @return int the lines given again
 */
function pg_order_membership_give_again($order_id)
{
    $order = pg_order_membership_sold($order_id);
    $contact = ($order === null) ? null : db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $order['contact_id'] . "'");

    if (!is_array($contact) || pg_order_membership_lifetime($contact['member_id'], $contact['expiration_date'])) {
        return 0;
    }

    $given = 0;

    foreach ($order['lines'] as $line) {
        if (((int) $line['quantity'] > 0) && pg_order_complete_line_membership($line, $order['contact_id'], $order['reference_code'])) {
            $given++;
        }
    }

    if ($given > 0) {
        // The cancellation took every contact that moved with the member out of
        // the group, so each of them joins again, at once: there is no order
        // contact to collect groups for. Read again: a contact without a member
        // id got one just now.
        $member = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $order['contact_id'] . "'");
        $contacts = db_items("SELECT id, expiration_date FROM contacts WHERE member_id = '" . e($member['member_id']) . "'");

        foreach (pg_order_membership_joining($order['contact_id'], $member['expiration_date'], $contacts) as $contact_id) {
            pg_order_membership_group_join($contact_id, 0, array());
        }

        log_activity(pg_log_lang(array(
            'string' => 'Membership days sold by order #{var:1} given again.',
            'vars'   => array(pg_order_log_number($order)))));
    }

    return $given;
}

/**
 * The cancel box's line about the membership, in the form
 * pg_order_cancel_effects() gives its lines. Pure.
 *
 * @param string $action pg_order_membership_back()'s action
 * @param string $end    the end now, as it is printed, escaped
 * @param string $until  the end after the cancel, as it is printed, escaped
 * @return array|null null when the cancel leaves the membership as it is
 */
function pg_order_membership_cancel_effect($action, $end, $until)
{
    $lines = array(
        'update'   => array('string' => 'The membership days this order sold are taken back: the membership ends on {var:2} instead of {var:1}.', 'vars' => array((string) $end, (string) $until)),
        'close'    => array('string' => 'The membership this order sold ends now.'),
        'lifetime' => array('string' => 'The member has no end date, so no membership days are taken back.'),
    );

    if (!isset($lines[$action])) {
        return null;
    }

    return array('key' => 'membership', 'tone' => 'secondary', 'icon' => 'bi-person-badge', 'text' => $lines[$action]);
}

/**
 * The cancel box's lines with the membership's where the cancel takes its
 * step: before the event places and the invoice. Pure.
 *
 * @param array      $effects pg_order_cancel_effects()
 * @param array|null $line    pg_order_membership_cancel_effect()
 * @return array
 */
function pg_order_membership_cancel_effects_with(array $effects, $line)
{
    if ($line === null) {
        return $effects;
    }

    $at = count($effects);

    foreach (array_values($effects) as $index => $effect) {
        if (in_array($effect['key'], array('event_places', 'invoice'), true)) {
            $at = $index;
            break;
        }
    }

    array_splice($effects, $at, 0, array($line));

    return $effects;
}
