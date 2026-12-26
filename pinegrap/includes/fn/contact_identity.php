<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who a contact is: the fields of which one has to be filled, and what a
 * contact with none of them is refused with. The contact screens and the
 * contact list's cells (includes/forms/contact_form.php,
 * includes/fn/contact_list_edit.php), a contact made in the Workspace
 * (ws_change_types(), includes/workspace/changes.php) and POST /customers
 * (includes/api/resources/customers.php) ask it.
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
 * The contacts columns that say who a contact is: one of them filled is
 * enough. Pure.
 *
 * @return string[]
 */
function pg_contact_identity_fields()
{
    return array(
        'first_name', 'last_name', 'nickname', 'company', 'email_address',
        'business_phone', 'home_phone', 'mobile_phone',
    );
}

/**
 * Whether one of those columns is filled. Pure.
 *
 * @param array $columns contacts column => value
 * @return bool
 */
function pg_contact_identified(array $columns)
{
    foreach (pg_contact_identity_fields() as $name) {
        if (isset($columns[$name]) && is_scalar($columns[$name]) && (trim((string) $columns[$name]) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * A phone number as a new contact keeps it: as it was typed, a run of blanks
 * or a line break read as one space, as the Workspace reads its text fields
 * (ws_change_value()). Pure.
 *
 * @param mixed $number
 * @return string
 */
function pg_contact_phone_text($number)
{
    return is_scalar($number) ? trim((string) preg_replace('/\s+/u', ' ', (string) $number)) : '';
}

/**
 * What a contact with none of pg_contact_identity_fields() is refused with.
 *
 * @return string
 */
function pg_contact_identity_message()
{
    return lang('Enter a name, a company, an e-mail address or a phone number.');
}
