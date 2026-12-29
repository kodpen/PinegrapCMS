<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which of a contact's two address blocks its ERP account takes: Business, or
 * for a person whose business address is empty, Home. A household's address
 * stands under Home, and an invoice without one names nobody's door. The
 * account that is opened (erp_account_data_from_contact()) and the notice that
 * the contact has moved (includes/fn/erp_account_postal.php) read the same.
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
 * Whether the home block stands in for the business one. Only as a whole: a
 * card with any part of a business address keeps it, a country alone, which
 * a form fills in by itself, is no part of one. A firm's invoice never
 * carries the home of the person who works there. Pure.
 *
 * @param array $contact  company and the business_* and home_* address columns
 * @return bool
 */
function pg_contact_postal_is_home(array $contact)
{
    $filled = function ($block, array $parts) use ($contact) {
        foreach ($parts as $part) {
            if (trim((string) ($contact[$block . '_' . $part] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    };

    return (trim((string) ($contact['company'] ?? '')) === '')
        && !$filled('business', array('address_1', 'address_2', 'city', 'state', 'zip_code'))
        && $filled('home', array('address_1', 'address_2'));
}

/**
 * The contact with the address its account takes in the business_* columns.
 * Pure.
 *
 * @param array $contact  as for pg_contact_postal_is_home()
 * @return array
 */
function pg_contact_postal_block(array $contact)
{
    if (pg_contact_postal_is_home($contact)) {
        foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $part) {
            $contact['business_' . $part] = (string) ($contact['home_' . $part] ?? '');
        }
    }

    return $contact;
}
