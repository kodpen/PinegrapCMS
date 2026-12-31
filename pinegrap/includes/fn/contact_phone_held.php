<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the contact a record names still has a phone number. A number goes
 * from one person to another, while a WhatsApp or SMS conversation keeps the
 * contact it was opened with: what comes in from the number joins it only
 * while that contact has the number (ws_mail_phone_ingest()). And whose a
 * message from a number is that may stand on several contact cards
 * (pg_phone_number_contact()).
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
 * Whether one of a contact's phone fields is this number, read by the
 * contact's own countries as the text messages read it. Pure but for the
 * site's country (pg_sms_number()).
 *
 * @param array  $contact mobile_phone, home_phone, business_phone,
 *                        home_country, business_country
 * @param string $digits  E.164 digits
 * @return bool
 */
function pg_contact_phone_is(array $contact, $digits)
{
    foreach (array('mobile_phone', 'home_phone', 'business_phone') as $field) {
        if (((string) $digits !== '') && (pg_sms_number((string) ($contact[$field] ?? ''), pg_sms_contact_countries($contact)) === (string) $digits)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the contact a record names still has the number. A contact merged
 * into another is followed to the one that stayed; a contact that is gone, or
 * whose contact number is another person's now, has it no more.
 *
 * @param int    $contact_id the contact number on the record
 * @param int    $at         when the record was made
 * @param string $digits     E.164 digits
 * @return bool
 */
function pg_contact_phone_held($contact_id, $at, $digits)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');
    $contact_id = pg_contact_merged_into((int) $contact_id, (int) $at);
    $contact = ($contact_id > 0) ? db_item("SELECT mobile_phone, home_phone, business_phone, home_country, business_country FROM contacts WHERE id = '" . $contact_id . "'") : null;

    return is_array($contact) && pg_contact_phone_is($contact, $digits);
}

/**
 * The contacts whose mobile phone is this number, however it was typed.
 *
 * @param string $digits E.164 digits
 * @return array[] id, first_name, last_name, company, mobile_phone,
 *                 home_country, business_country; the oldest first
 */
function pg_phone_number_cards($digits)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms.php');
    $variants = ((string) $digits !== '') ? pg_sms_number_variants((string) $digits) : array();

    if (!$variants) {
        return array();
    }

    $rows = (array) db_items("SELECT id, first_name, last_name, company, mobile_phone, home_country, business_country FROM contacts
        WHERE (mobile_phone <> '') AND (" . pg_sms_number_sql('mobile_phone') . " IN ('" . implode("', '", array_map('e', $variants)) . "'))
        ORDER BY id");

    // The same digits typed the local way are another number elsewhere.
    return array_values(array_filter($rows, function ($row) use ($digits) {
        return pg_sms_number((string) $row['mobile_phone'], pg_sms_contact_countries($row)) === (string) $digits;
    }));
}

/**
 * Whose a message from a number is: the only contact with the number; with
 * several, the only one of them the sender's name fits
 * (pg_contact_of_person_fit()). Several, or none, that it fits say nothing
 * about who wrote. Pure.
 *
 * @param array[] $cards pg_phone_number_cards()
 * @param string  $name  the WhatsApp profile name, '' for an SMS
 * @return int contact id, 0 for nobody
 */
function pg_phone_cards_pick(array $cards, $name)
{
    if (count($cards) > 1) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_of_person.php');
        $cards = array_values(array_filter($cards, function ($card) use ($name) {
            return pg_contact_of_person_fit((string) $name, $card) > 0;
        }));
    }

    return (count($cards) === 1) ? (int) $cards[0]['id'] : 0;
}

/**
 * The contact a message from a number is tied to. Everything that names the
 * person of an incoming WhatsApp or SMS message asks here.
 *
 * @param string $digits E.164 digits
 * @param string $name   the WhatsApp profile name, '' for an SMS
 * @return int contact id, 0 for nobody
 */
function pg_phone_number_contact($digits, $name = '')
{
    return pg_phone_cards_pick(pg_phone_number_cards($digits), $name);
}

/**
 * The contact the row kept of a message names once the message is in a
 * conversation: the conversation's, or nobody as the conversation does. A
 * message whose sender is another contact of the number is neither one's: on
 * the conversation's card it would be read as that person's. Pure.
 *
 * @param int $sender       whose the message is by itself, 0 for nobody
 * @param int $conversation the conversation's contact, 0 for nobody
 * @return int contact id, 0 for nobody
 */
function pg_phone_row_contact($sender, $conversation)
{
    if (((int) $sender > 0) && ((int) $sender !== (int) $conversation)) {
        return 0;
    }

    return max(0, (int) $conversation);
}
