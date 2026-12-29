<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whose a booking without an e-mail address is: the reception books by phone
 * for somebody who has none, so the booking holds a name and a number only.
 * A number alone is no person, as a family shares one, so the name has to be
 * the same person's too (contact_of_person.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');

/**
 * The columns of a contact that hold a phone number.
 *
 * @return string[]
 */
function pg_booking_phone_columns()
{
    return array('mobile_phone', 'home_phone', 'business_phone');
}

/**
 * Whether two phone numbers are one, however each is written ("0532 111 22
 * 33", "+90 532 111 22 33"). Fewer than seven digits are no number. Pure.
 *
 * @param mixed $one
 * @param mixed $other
 * @return bool
 */
function pg_booking_phone_same($one, $other)
{
    $one = pg_phone_search_national(is_scalar($one) ? (string) $one : '');
    $other = pg_phone_search_national(is_scalar($other) ? (string) $other : '');

    return (strlen($one) >= 7) && ($one === $other);
}

/**
 * How well a booking without an e-mail address is a contact's: the name's
 * fit (pg_contact_of_person_fit()) when the number is one of the contact's
 * and the whole name is theirs, else 0. Pure.
 *
 * @param array $booking name, email, phone
 * @param array $contact first_name, last_name, company, the phone columns
 * @return int
 */
function pg_booking_phone_fit($booking, $contact)
{
    if (trim((string) ($booking['email'] ?? '')) !== '') {
        return 0;
    }

    foreach (pg_booking_phone_columns() as $column) {
        if (pg_booking_phone_same($booking['phone'] ?? '', $contact[$column] ?? '')) {
            $fit = pg_contact_of_person_fit($booking['name'] ?? '', $contact);

            // One higher than pg_person_name_same()'s 2.
            return ($fit >= 3) ? $fit : 0;
        }
    }

    return 0;
}

/**
 * The contact of a booking without an e-mail address: the best fit, the
 * oldest of several.
 *
 * @param array $booking name, email, phone
 * @return int contact id, 0 for none
 */
function pg_booking_phone_contact_id($booking)
{
    if (trim((string) ($booking['email'] ?? '')) !== '') {
        return 0;
    }

    return pg_booking_phone_contact_pick($booking, pg_booking_phone_contacts((string) ($booking['phone'] ?? '')));
}

/**
 * The contacts with a phone number in one of their phone columns, the oldest
 * first.
 *
 * @param string $phone
 * @return array contacts rows: id, the name and the phone columns
 */
function pg_booking_phone_contacts($phone)
{
    $where = pg_phone_search_or_sql(pg_booking_phone_columns(), $phone);

    return ($where === '') ? array() : (array) db_items(
        "SELECT id, first_name, last_name, company, " . implode(', ', pg_booking_phone_columns()) . "
        FROM contacts
        WHERE (1 = 0)" . $where . "
        ORDER BY id
        LIMIT 200");
}

/**
 * pg_booking_phone_contacts() of several numbers. A few are asked one by one;
 * for more every contact with a number is read once, as each question reads
 * the whole table.
 *
 * @param string[] $phones
 * @return array the number as pg_phone_search_national() writes it => contacts rows
 */
function pg_booking_phone_contacts_of(array $phones)
{
    $found = array();
    // The last seven digits, however the number is written: a quick look
    // before the exact comparison.
    $ends = array();

    foreach ($phones as $phone) {
        $national = pg_phone_search_national((string) $phone);

        if ($national !== '') {
            $found[$national] = array();
            $ends[substr($national, -7)] = true;
        }
    }

    if (count($found) <= 5) {
        foreach (array_keys($found) as $national) {
            $found[$national] = pg_booking_phone_contacts((string) $national);
        }

        return $found;
    }

    $columns = pg_booking_phone_columns();
    $after = 0;

    do {
        $rows = (array) db_items(
            "SELECT id, first_name, last_name, company, " . implode(', ', $columns) . "
            FROM contacts
            WHERE (id > " . $after . ") AND ((" . implode(" <> '') OR (", $columns) . " <> ''))
            ORDER BY id
            LIMIT 5000");

        foreach ($rows as $row) {
            $after = (int) $row['id'];
            $numbers = array();

            foreach ($columns as $column) {
                if (isset($ends[substr((string) preg_replace('/\D/', '', (string) $row[$column]), -7)])) {
                    $numbers[pg_phone_search_national((string) $row[$column])] = true;
                }
            }

            foreach (array_keys($numbers) as $national) {
                // As many as pg_booking_phone_contacts() reads.
                if (isset($found[$national]) && (count($found[$national]) < 200)) {
                    $found[$national][] = $row;
                }
            }
        }
    } while (count($rows) === 5000);

    return $found;
}

/**
 * The best fit of these contacts for a booking, the oldest of several. Pure.
 *
 * @param array $booking  name, email, phone
 * @param array $contacts pg_booking_phone_contacts()
 * @return int contact id, 0 for none
 */
function pg_booking_phone_contact_pick($booking, array $contacts)
{
    $best = 0;
    $best_fit = 0;

    foreach ($contacts as $contact) {
        $fit = pg_booking_phone_fit($booking, $contact);

        if ($fit > $best_fit) {
            $best = (int) $contact['id'];
            $best_fit = $fit;
        }
    }

    return $best;
}

/**
 * The bookings without an e-mail address that are one of the contacts'.
 *
 * @param array $contacts contacts rows
 * @return int[] booking ids
 */
function pg_booking_ids_by_phone(array $contacts)
{
    if (!pg_booking_ready()) {
        return array();
    }

    $ids = array();

    foreach ($contacts as $contact) {
        $where = '';

        foreach (pg_booking_phone_columns() as $column) {
            $where .= pg_phone_search_or_sql(array('phone'), (string) ($contact[$column] ?? ''));
        }

        if ($where === '') {
            continue;
        }

        foreach ((array) db_items("SELECT id, name, email, phone FROM bookings WHERE (email = '') AND ((1 = 0)" . $where . ")") as $booking) {
            if (pg_booking_phone_fit($booking, $contact) > 0) {
                $ids[(int) $booking['id']] = (int) $booking['id'];
            }
        }
    }

    return array_values($ids);
}

/**
 * Whether a booking a person's account made is somebody else's: it carries
 * another e-mail address and a name none of the person's contacts has. The
 * first name has to differ, as a family shares the last one and a marriage
 * changes it. One in the name of somebody known to share the address is that
 * one's, whatever address it carries. Pure.
 *
 * @param array    $booking  name, email
 * @param array[]  $contacts the person's contacts: first_name, last_name
 * @param string[] $emails   the person's addresses
 * @param string[] $others   pg_privacy_people_other_names()
 * @return bool
 */
function pg_booking_is_anothers(array $booking, array $contacts, array $emails, array $others = array())
{
    if ($others && in_array(pg_privacy_name_fold($booking['name'] ?? ''), $others, true)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposits.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');

    $email = trim((string) ($booking['email'] ?? ''));

    if (($email === '') || !$contacts || array_intersect(pg_email_spellings(array($email)), pg_email_spellings($emails))) {
        return false;
    }

    $first = pg_booking_name_split($booking['name'] ?? '')['first_name'];

    foreach ($contacts as $contact) {
        $name = trim(($contact['first_name'] ?? '') . ' ' . ($contact['last_name'] ?? ''));

        if (!pg_person_told_apart($first, $contact['first_name'] ?? '') || !pg_booking_names_differ($booking['name'] ?? '', $name)) {
            return false;
        }
    }

    return true;
}

/**
 * The bookings these accounts made for somebody else
 * (pg_booking_is_anothers()).
 *
 * @param int[]    $user_ids
 * @param array[]  $contacts
 * @param string[] $emails
 * @param string[] $others   pg_privacy_people_other_names()
 * @return int[] booking ids
 */
function pg_booking_ids_of_others(array $user_ids, array $contacts, array $emails, array $others = array())
{
    $user_ids = array_filter(array_map('intval', $user_ids));

    if (!$user_ids || (!$contacts && !$others) || !pg_booking_ready()) {
        return array();
    }

    return array_map('intval', array_column(array_filter(
        (array) db_items("SELECT id, name, email FROM bookings WHERE (user_id IN (" . implode(', ', $user_ids) . "))" . ($others ? "" : " AND (email <> '')")),
        function ($booking) use ($contacts, $emails, $others) {
            return pg_booking_is_anothers($booking, $contacts, $emails, $others);
        }
    ), 'id'));
}

/**
 * The text messages queued or sent about bookings, found by their reference
 * (pg_booking_sms_reference()): a guest who gave a number with the booking
 * only has it on no contact.
 *
 * @param int[] $booking_ids
 * @return int[] sms_outbox ids
 */
function pg_booking_sms_ids(array $booking_ids)
{
    $booking_ids = array_filter(array_map('intval', $booking_ids));

    if (!$booking_ids || !pg_schema_has('sms_outbox', 'reference')) {
        return array();
    }

    $ids = array();

    foreach (array_chunk($booking_ids, 200) as $chunk) {
        $ids = array_merge($ids, (array) db_values("SELECT id FROM sms_outbox WHERE reference REGEXP '^booking:(" . implode('|', $chunk) . "):'"));
    }

    return array_map('intval', $ids);
}
