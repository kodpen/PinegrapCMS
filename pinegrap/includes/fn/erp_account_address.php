<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail address of an ERP account beside the one of the contact it is
 * linked to. An account keeps an address of its own, so a contact whose
 * address changes goes on being written to at the old one. Nothing is
 * changed by itself: every place that shows or sends to the account asks
 * pg_erp_address_offered() here whether the two differ, says so, and offers
 * the contact's address with one press.
 *
 * erp_accounts.contact_id says who is linked, never the contact's mirror
 * column. The account's separate invoice address is not read or written.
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
 * The contact's address when the account does not have it, '' when there is
 * nothing to offer: the same address in other letter case or in the other
 * spelling of its domain, and a contact whose address is empty, erased or
 * not an address. Pure.
 *
 * @param mixed $account_email  erp_accounts.email
 * @param mixed $contact_email  contacts.email_address
 * @return string  as it would be written on the account
 */
function pg_erp_address_offered($account_email, $contact_email)
{
    $offered = pg_email_one_spelling(trim((string) $contact_email));

    if (($offered === '') || !filter_var($offered, FILTER_VALIDATE_EMAIL)) {
        return '';
    }

    return (pg_email_fold(pg_email_one_spelling(trim((string) $account_email))) === pg_email_fold($offered)) ? '' : $offered;
}
