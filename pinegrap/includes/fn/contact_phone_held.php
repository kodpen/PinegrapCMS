<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether the contact a record names still has a phone number. A number goes
 * from one person to another, while a WhatsApp or SMS conversation keeps the
 * contact it was opened with: what comes in from the number joins it only
 * while that contact has the number (ws_mail_phone_ingest()).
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
