<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact found by its phone number in the panel's search box and the
 * Workspace's (the contact entry of ws_record_kinds(), which loads this
 * file). Which contacts a reader may find is ws_record_search_scope()'s.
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
 * The contacts one of whose phone numbers is the one typed, however either
 * is written (pg_phone_search_or_sql()), for ws_record_search_where(). A text
 * that is no phone number, or fewer digits than one has, finds none here. Pure.
 *
 * @param mixed $query as typed
 * @return string parenthesised SQL condition on contacts
 */
function pg_contact_phone_search_sql($query)
{
    return '(0 = 1' . pg_phone_search_or_sql(array('contacts.mobile_phone', 'contacts.business_phone', 'contacts.home_phone'), $query) . ')';
}
