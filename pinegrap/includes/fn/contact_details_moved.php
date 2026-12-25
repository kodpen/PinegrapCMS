<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact gets another phone number: the account's coming bookings and its
 * waiting back-in-stock requests made with the old one take the new one, as
 * pg_email_move_bookings() does for an e-mail address. Otherwise the reminder
 * went to a number the person has no more.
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
 * Gives the coming bookings and the waiting back-in-stock requests of a
 * contact's account the contact's new number. One made with another number
 * keeps that. Call it after the contact is written.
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
        ? db_item("SELECT " . implode(', ', pg_booking_phone_columns()) . " FROM contacts WHERE id = '" . $contact_id . "'")
        : null;
    $changes = is_array($after) ? pg_contact_phone_changes($before, $after) : array();

    if (!$changes) {
        return;
    }

    $user_ids = array_filter(array_map('intval', (array) db_values("SELECT user_id FROM user WHERE user_contact = '" . $contact_id . "'")));

    if (!$user_ids) {
        return;
    }

    if (pg_booking_ready()) {
        foreach ((array) db_items(
            "SELECT id, phone
            FROM bookings
            WHERE
                (user_id IN (" . implode(', ', $user_ids) . "))
                AND (phone != '')
                AND (end_at > '" . (($now === null) ? time() : (int) $now) . "')
                AND (status IN ('held', 'requested', 'confirmed'))") as $booking) {
            $phone = mb_substr(pg_phone_successor($booking['phone'], $changes), 0, 40, 'UTF-8');

            if ($phone !== '') {
                db("UPDATE bookings SET phone = '" . e($phone) . "' WHERE id = '" . (int) $booking['id'] . "'");
            }
        }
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
