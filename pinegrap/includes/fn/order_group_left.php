<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact groups a buyer is still in after their order was cancelled, or
 * its payment taken back: which of them the order's products join, the
 * sentence staff read, and the button that takes the contact out. A contact's
 * row in a group does not say what put it there, so nobody is taken out
 * without a person asking for it.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder_access.php');

/**
 * Keeps that an order's recorded payment was taken back: its paid_at is 0
 * again, as an order's that was never paid. A config_text row, written with
 * the undo and so rolled back with it.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_payment_taken_back_keep($order_id)
{
    return pg_config_text_save('order_payment_taken_back_' . (int) $order_id, '1');
}

/**
 * The orders among these whose recorded payment was taken back once. A
 * counter sale left owed never had a paid_at, so its undone receipt is kept
 * under a name of its own (pg_order_paid_mail_counter_undone()). Whether the
 * payment is owed still is another question (pg_order_paid_access_settled_sql()).
 *
 * @param int[] $order_ids
 * @return int[]
 */
function pg_order_group_left_undone(array $order_ids)
{
    if (!$order_ids || !pg_schema_has('config_text')) {
        return array();
    }

    $names = array();

    foreach ($order_ids as $order_id) {
        $names[] = "'order_payment_taken_back_" . (int) $order_id . "'";
        $names[] = "'order_payment_undone_" . (int) $order_id . "'";
    }

    return array_values(array_unique(array_map(function ($name) {
        return (int) substr((string) strrchr((string) $name, '_'), 1);
    }, (array) db_values("SELECT name FROM config_text WHERE name IN (" . implode(', ', $names) . ")"))));
}

/**
 * The condition on order lines whose product put the buyer into its contact
 * group: a bundle's own line, never its parts. A line that waits for the
 * payment has not joined when its product waits with the group, and a
 * marketplace's order and goods sent again join none.
 *
 * @return string for a WHERE on orders, order_items and products
 */
function pg_order_group_left_joined_sql()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    return "(products.contact_group_id > 0)"
        . (pg_schema_has('orders', 'type') ? " AND NOT (orders.type <=> 'marketplace')" : '')
        . pg_order_gave_sql()
        . pg_order_item_active_sql()
        . (pg_order_paid_access_ready() ? " AND NOT ((products.access_when_paid = 1) AND " . pg_order_paid_access_waits_sql() . ")" : '');
}

/**
 * The groups the buyers of these orders are still in, though the order was
 * cancelled, or its payment was taken back and is owed. A group or a contact
 * deleted since is not named, nor a group filled by rules.
 *
 * @param int|int[] $order_ids
 * @return array rows of order_id, order_number, contact_id, group_id, group_name
 */
function pg_order_group_left_notes($order_ids)
{
    $order_ids = array_values(array_filter(array_unique(array_map('intval', (array) $order_ids))));

    if (!$order_ids) {
        return array();
    }

    $undone = pg_order_group_left_undone($order_ids);
    $ended = "(orders.status = 'cancelled')";

    if ($undone) {
        $ended = "(" . $ended . " OR ((orders.id IN (" . implode(', ', $undone) . ")) AND (orders.status IN ('complete', 'exported')) AND NOT " . pg_order_paid_access_settled_sql() . "))";
    }

    return (array) db_items(
        "SELECT DISTINCT orders.id AS order_id, orders.order_number, orders.contact_id,
            contact_groups.id AS group_id, contact_groups.name AS group_name
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        INNER JOIN contact_groups ON contact_groups.id = products.contact_group_id
        INNER JOIN contacts ON contacts.id = orders.contact_id" . pg_contact_since_sql('orders', null) . "
        INNER JOIN contacts_contact_groups_xref ON (contacts_contact_groups_xref.contact_id = contacts.id)
            AND (contacts_contact_groups_xref.contact_group_id = contact_groups.id)
        WHERE (orders.id IN (" . implode(', ', $order_ids) . ")) AND " . $ended . "
            AND " . pg_order_group_left_joined_sql() . "
            AND " . pg_audience_hand_sql('contact_groups.kind') . "
        ORDER BY contact_groups.name, contact_groups.id, orders.id");
}

/**
 * The newest other paid order of the contact whose product joins the group,
 * with units that did not come back.
 *
 * @param array $note a row of pg_order_group_left_notes()
 * @return array|null id, order_number
 */
function pg_order_group_left_other_order(array $note)
{
    $lines = (array) db_items(
        "SELECT orders.id, orders.order_number, order_items.id AS order_item_id, order_items.quantity
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE (orders.contact_id = '" . (int) $note['contact_id'] . "')" . pg_contact_since_sql('orders', $note['contact_id']) . " AND (orders.id <> '" . (int) $note['order_id'] . "')
            AND (products.contact_group_id = '" . (int) $note['group_id'] . "')
            AND (orders.status IN ('complete', 'exported')) AND " . pg_order_paid_access_settled_sql() . "
            AND " . pg_order_group_left_joined_sql() . "
        ORDER BY orders.id DESC, order_items.id");
    $returned = array();

    foreach ($lines as $line) {
        $order_id = (int) $line['id'];

        if (!isset($returned[$order_id])) {
            $returned[$order_id] = pg_credit_points_order_refunded($order_id)['returned'];
        }

        if (pg_order_folder_access_held(array($line), $returned[$order_id])[0]['quantity'] > 0) {
            return array('id' => $order_id, 'order_number' => $line['order_number']);
        }
    }

    return null;
}

/**
 * Whether a user may take the contact out of the group: they may edit both,
 * and a User keeps the contact in one of their groups, as on the contacts'
 * own screens.
 *
 * @param array $user
 * @param array $note a row of pg_order_group_left_notes()
 * @return bool
 */
function pg_order_group_left_may_take_out($user, array $note)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_list_edit.php');

    $may_edit = function ($group_id) use ($user) {
        return validate_contact_group_access($user, $group_id) == true;
    };

    return validate_contacts_access($user, true)
        && validate_contact_access($user, $note['contact_id'])
        && $may_edit($note['group_id'])
        && (pg_contact_list_organize_removals($user, pg_contact_quick_member_ids($note['contact_id']), array($note['group_id']), $may_edit) !== array());
}

/**
 * Takes the buyer of an order out of a group the order's screen names, asked
 * again as the screen asked: the sentence still holds and the user may.
 *
 * @param array $user
 * @param array $order    the orders row
 * @param int   $group_id
 * @return string '' when the contact is out, else why not (text)
 */
function pg_order_group_left_take_out($user, array $order, $group_id)
{
    $note = null;

    foreach (pg_order_group_left_notes($order['id']) as $row) {
        if ((int) $row['group_id'] === (int) $group_id) {
            $note = $row;
        }
    }

    if ($note === null) {
        return lang('The buyer is not in this contact group any more.');
    }

    if (!pg_order_group_left_may_take_out($user, $note)) {
        return lang('You may not take this contact out of this contact group.');
    }

    db_q("DELETE FROM contacts_contact_groups_xref WHERE (contact_id = ?) AND (contact_group_id = ?)",
        array((string) (int) $note['contact_id'], (string) (int) $note['group_id']));

    if (mysqli_affected_rows(db::$con) <= 0) {
        return lang('The buyer is not in this contact group any more.');
    }

    pg_announce_contact_group_members((int) $note['group_id'], array(), array((int) $note['contact_id']), $note['group_name']);

    $contact = (array) db_item("SELECT first_name, last_name FROM contacts WHERE id = '" . (int) $note['contact_id'] . "'");

    log_activity(pg_log_lang(array(
        'string' => 'contact ({var:1}) was taken out of the contact group ({var:2}) on the screen of order #{var:3}',
        'vars'   => array(trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? '')), $note['group_name'], pg_order_log_number($order)))));

    pg_audit('update', 'order', (int) $order['id'], array('contact_group' => (string) $note['group_name']), array('contact_group' => ''),
        pg_audit_label_of('orders', $order));

    return '';
}

/**
 * The sentence, with the group's name as it is given. Pure.
 *
 * @param string $group_name escaped where the sentence is printed as HTML
 * @return string
 */
function pg_order_group_left_text($group_name)
{
    return lang(array('string' => 'The buyer is still in the contact group {var:1}, which a product of this order joins.', 'vars' => array((string) $group_name)));
}

/**
 * The sentences as notices of the screen that cancelled the orders or took
 * the payment back: one a group. The orders are named when there may be
 * several of them.
 *
 * @param object    $liveform
 * @param int|int[] $order_ids a list of ids names the orders
 * @return void
 */
function pg_order_group_left_tell($liveform, $order_ids)
{
    $groups = array();

    foreach (pg_order_group_left_notes($order_ids) as $note) {
        $groups[(int) $note['group_id']]['name'] = $note['group_name'];
        $groups[(int) $note['group_id']]['orders'][] = '#' . pg_order_log_number(array('id' => $note['order_id'], 'order_number' => $note['order_number']));
    }

    foreach ($groups as $group) {
        $text = pg_order_group_left_text(h($group['name']));

        $liveform->add_notice(is_array($order_ids)
            ? lang(array('string' => 'Order(s) {var:1}: {var:2}', 'vars' => array(h(implode(', ', $group['orders'])), $text)))
            : $text);
    }
}

/**
 * The notes of View Order: the sentence, the other paid order that joins the
 * group, and the button for staff who may use it.
 *
 * @param int    $order_id
 * @param array  $user
 * @param string $send_to where the order screen goes back to
 * @return string HTML, '' when there is nothing to say
 */
function pg_order_group_left_html($order_id, $user, $send_to = '')
{
    $html = '';

    foreach (pg_order_group_left_notes($order_id) as $note) {
        $other = pg_order_group_left_other_order($note);
        $other_text = '';

        if ($other !== null) {
            $other_text = '<div class="small">' . lang(array(
                'string' => 'The same contact\'s paid order {var:1} joins this group too.',
                'vars'   => array('<a href="view_order.php?id=' . (int) $other['id'] . '">#' . h(pg_order_log_number($other)) . '</a>'))) . '</div>';
        }

        $button = '';

        if (pg_order_group_left_may_take_out($user, $note)) {
            $question = lang(array('string' => 'Take the buyer out of the contact group {var:1}?', 'vars' => array($note['group_name'])));

            if ($other !== null) {
                $question .= ' ' . lang(array('string' => 'The same contact\'s paid order {var:1} joins this group too.', 'vars' => array('#' . pg_order_log_number($other))));
            }

            $button = '<form method="post" class="d-contents disable_shortcut">
                ' . get_token_field() . '
                <input type="hidden" name="id" value="' . (int) $order_id . '">
                <input type="hidden" name="send_to" value="' . h($send_to) . '">
                <button type="submit" name="submit_leave_group" value="' . (int) $note['group_id'] . '" class="pg-button pg-button-quiet" data-confirm-content="' . h($question) . '"><i class="bi bi-person-dash" aria-hidden="true"></i>' . h(lang('Take out of the group')) . '</button>
            </form>';
        }

        $html .= '<div class="alert theme-warning d-flex align-items-center gap-3 pg-print-none" role="alert">
            <i class="bi bi-people" aria-hidden="true"></i>
            <div class="flex-grow-1 d-flex flex-column md:flex-row align-items-start md:align-items-center gap-3">
                <div class="flex-grow-1">
                    <div>' . pg_order_group_left_text(h($note['group_name'])) . '</div>' . $other_text . '
                </div>' . $button . '
            </div>
        </div>';
    }

    return $html;
}
