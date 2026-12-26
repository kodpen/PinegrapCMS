<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact gets another phone number, name or e-mail address: what the
 * account began with the old one and has not finished takes the new one, as
 * pg_email_move_bookings() does for an e-mail address. Coming bookings take
 * the number and the name, waiting back-in-stock requests the number,
 * unfinished carts all three.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_phone_person.php');

/**
 * The numbers a save replaced by another one. A number the contact still has
 * in another box, one only taken out, and one written another way are none.
 * Pure.
 *
 * @param array $before the contacts row before
 * @param array $after  the contacts row after
 * @return array[] each the old number and the new one
 */
function pg_contact_phone_changes(array $before, array $after)
{
    $changes = array();

    foreach (pg_booking_phone_columns() as $column) {
        $old = trim((string) ($before[$column] ?? ''));
        $new = trim((string) ($after[$column] ?? ''));

        if (($old === '') || (pg_phone_call_address($new) === '')) {
            continue;
        }

        foreach (pg_booking_phone_columns() as $kept) {
            if (pg_booking_phone_same($old, $after[$kept] ?? '')) {
                continue 2;
            }
        }

        $changes[] = array($old, $new);
    }

    return $changes;
}

/**
 * The number that took the place of a stored one, '' when none did. Pure.
 *
 * @param mixed   $phone
 * @param array[] $changes pg_contact_phone_changes()
 * @return string
 */
function pg_phone_successor($phone, array $changes)
{
    foreach ($changes as $change) {
        if (pg_booking_phone_same($phone, $change[0])) {
            return $change[1];
        }
    }

    return '';
}

/**
 * The billing details of an unfinished cart that a change of the contact made
 * old, with their new value. One typed for somebody else stays, an empty one
 * is filled by the checkout, and an emptied box has no successor. The name is
 * one detail: both parts have to be the old ones. Pure.
 *
 * @param array $cart   the orders row: the billing_ columns
 * @param array $before the contacts row before
 * @param array $after  the contacts row after
 * @return array column => new value
 */
function pg_cart_billing_moved(array $cart, array $before, array $after)
{
    $text = function (array $row, $column) {
        return trim((string) ($row[$column] ?? ''));
    };
    $moved = array();
    $email = $text($after, 'email_address');

    if (
        ($email !== '')
        && !pg_email_address_matches($text($before, 'email_address'), $email)
        && pg_email_address_matches($text($cart, 'billing_email_address'), $text($before, 'email_address'))
    ) {
        $moved['billing_email_address'] = $email;
    }

    $phone = pg_phone_successor($text($cart, 'billing_phone_number'), pg_contact_phone_changes($before, $after));

    if ($phone !== '') {
        $moved['billing_phone_number'] = $phone;
    }

    $old_name = array($text($before, 'first_name'), $text($before, 'last_name'));
    $new_name = array($text($after, 'first_name'), $text($after, 'last_name'));

    if (
        (implode('', $old_name) !== '')
        && (implode('', $new_name) !== '')
        && ($old_name !== $new_name)
        && (array($text($cart, 'billing_first_name'), $text($cart, 'billing_last_name')) === $old_name)
    ) {
        $moved['billing_first_name'] = $new_name[0];
        $moved['billing_last_name'] = $new_name[1];
    }

    return $moved;
}

/**
 * The name a coming booking takes when its contact's changed, '' when it
 * keeps its own: one made for somebody else, or an emptied name. A booking
 * holds one name, as its form fills it in from the contact: both parts in the
 * order of the site's country (pg_contact_display_name()), single spaces, cut
 * to the column. Pure but for the site's country.
 *
 * @param mixed $name   bookings.name
 * @param array $before the contacts row before
 * @param array $after  the contacts row after
 * @return string
 */
function pg_booking_name_moved($name, array $before, array $after)
{
    $written = function (array $row) {
        $full = pg_contact_display_name($row['first_name'] ?? '', $row['last_name'] ?? '');

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $full)), 0, 100, 'UTF-8');
    };
    $old = $written($before);
    $new = $written($after);

    return (($old !== '') && ($new !== $old) && (trim((string) $name) === $old)) ? $new : '';
}

/**
 * Gives the unfinished carts of accounts the details that changed. The
 * checkout fills its form from the cart before the contact and writes the
 * form back to the contact, so a cart begun earlier brought the old details
 * back. A cart whose payment has started keeps its billing details. The payment
 * service is not asked what became of it (pg_order_under_payment()): that can
 * complete the order, and a change of address pays none.
 *
 * @param int[] $user_ids
 * @param array $before the details before, by contacts column
 * @param array $after  the details after
 * @return void
 */
function pg_carts_take_details(array $user_ids, array $before, array $after)
{
    $user_ids = array_filter(array_map('intval', $user_ids));

    if (!$user_ids) {
        return;
    }

    foreach ((array) db_items(
        "SELECT id, billing_first_name, billing_last_name, billing_email_address, billing_phone_number
        FROM orders
        WHERE
            (user_id IN (" . implode(', ', $user_ids) . "))
            AND (status = 'incomplete')") as $cart) {
        $set = array();

        foreach (pg_cart_billing_moved($cart, $before, $after) as $column => $value) {
            $set[] = $column . " = '" . e($value) . "'";
        }

        if (!$set) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');

        // Held while another request starts a payment of this cart.
        if (!pg_payment_order_lock((int) $cart['id'], 3)) {
            continue;
        }

        $order = db_item("SELECT status, transaction_id, payment_method FROM orders WHERE id = '" . (int) $cart['id'] . "'");

        if (is_array($order) && ($order['status'] === 'incomplete') && (pg_payment_earlier_driver($order) === '')) {
            db("UPDATE orders SET " . implode(', ', $set) . " WHERE (id = '" . (int) $cart['id'] . "') AND (status = 'incomplete')");
        }

        pg_payment_order_unlock((int) $cart['id']);
    }
}

/**
 * Gives what a contact's account has not finished the contact's new details:
 * its carts, its coming bookings and its waiting back-in-stock requests. One
 * made with other details keeps them. Call it after the contact is written.
 *
 * @param int      $contact_id
 * @param array    $before the contacts row read before the write
 * @param int|null $now
 * @return void
 */
function pg_contact_details_moved($contact_id, array $before, $now = null)
{
    $contact_id = (int) $contact_id;
    $after = (($contact_id > 0) && $before)
        ? db_item("SELECT first_name, last_name, email_address, " . implode(', ', pg_booking_phone_columns()) . " FROM contacts WHERE id = '" . $contact_id . "'")
        : null;

    if (!is_array($after)) {
        return;
    }

    $same = true;

    foreach (array_keys($after) as $column) {
        $same = $same && (trim((string) ($before[$column] ?? '')) === trim((string) $after[$column]));
    }

    if ($same) {
        return;
    }

    $user_ids = array_filter(array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_contact = '" . $contact_id . "'")));

    if (!$user_ids) {
        return;
    }

    pg_carts_take_details($user_ids, $before, $after);
    $changes = pg_contact_phone_changes($before, $after);

    // The booking's link stays as it is: it is drawn from the stored hash.
    if (pg_booking_ready()) {
        foreach ((array) db_items(
            "SELECT id, name, phone
            FROM bookings
            WHERE
                (user_id IN (" . implode(', ', $user_ids) . "))
                AND (end_at > '" . (($now === null) ? time() : (int) $now) . "')
                AND (status IN ('held', 'requested', 'confirmed'))") as $booking) {
            $set = array();
            $name = pg_booking_name_moved($booking['name'], $before, $after);
            $phone = mb_substr(pg_phone_successor($booking['phone'], $changes), 0, 40, 'UTF-8');

            if ($name !== '') {
                $set[] = "name = '" . e($name) . "'";
            }

            if ($phone !== '') {
                $set[] = "phone = '" . e($phone) . "'";
            }

            if ($set) {
                db("UPDATE bookings SET " . implode(', ', $set) . " WHERE id = '" . (int) $booking['id'] . "'");
            }
        }
    }

    if (!$changes) {
        return;
    }

    // A request holds the number in digits. One the provider cannot text is
    // kept as none, and the notice goes by e-mail.
    if (pg_stock_notify_ready() && pg_schema_has('stock_notify', 'phone')) {
        foreach ((array) db_items(
            "SELECT id, phone
            FROM stock_notify
            WHERE
                (user_id IN (" . implode(', ', $user_ids) . "))
                AND (phone != '')
                AND (sent_at = 0)") as $request) {
            $phone = pg_phone_successor(pg_sms_dial((string) $request['phone']), $changes);

            if ($phone !== '') {
                db("UPDATE stock_notify SET phone = '" . e(pg_stock_notify_phone($phone)) . "' WHERE id = '" . (int) $request['id'] . "'");
            }
        }
    }
}
